<?php
/**
 * Core logic for the Consistency Audit system.
 */

if (!defined('ABSPATH')) exit;

class SWL_Audit_Engine {
    

    public function __construct() {
        add_action('forminator_custom_form_submit_before_set_fields', [$this, 'handle_form_submission'], 10, 3);
        add_action('add_meta_boxes', [$this, 'add_report_meta_boxes']);
        add_action('save_post', [$this, 'save_custom_editor_content']);
        add_action('wp_ajax_swl_send_to_kit', [$this, 'ajax_send_to_kit']);
        add_action('wp_ajax_swl_preview_email', [$this, 'ajax_preview_email']);
        add_action('wp_ajax_swl_send_test_email', [$this, 'ajax_send_test_email']);
        add_action('wp_ajax_swl_save_report_layout', [$this, 'ajax_save_report_layout']);
        add_action('wp_ajax_swl_get_form_fields', [$this, 'ajax_get_form_fields']);
        add_action('wp_ajax_swl_regenerate_report', [$this, 'ajax_regenerate_report']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
        
        // Debugging: Capture email failures
        add_action('wp_mail_failed', [$this, 'handle_mail_failure']);
    }

    /**
     * Log activity to WordPress Options
     */
    public function log_activity($email, $status, $message = '') {
        $logs = get_option('swl_audit_activity_logs', []);
        
        $new_log = [
            'time'    => current_time('mysql'),
            'email'   => $email,
            'status'  => $status, // 'Success' or 'Error'
            'message' => $message
        ];

        // Keep only last 50 logs
        array_unshift($logs, $new_log);
        $logs = array_slice($logs, 0, 50);

        update_option('swl_audit_activity_logs', $logs);
    }

    /**
     * Log wp_mail failures to debug.log and activity log
     */
    public function handle_mail_failure($error) {
        $msg = is_wp_error($error) ? $error->get_error_message() : print_r($error, true);
        error_log('SWL Audit Email Failed: ' . $msg);
        
        $to = isset($error->error_data['to']) ? (is_array($error->error_data['to']) ? implode(', ', $error->error_data['to']) : $error->error_data['to']) : 'Unknown';
        $this->log_activity($to, 'Error', $msg);
    }

    /**
     * Handle Forminator submission and create a draft report.
     */
    public function handle_form_submission($entry, $form_id, $field_data_array) {
        // Enforce Trigger Form check if configured
        $trigger_form_full = get_option('swl_trigger_form');
        if (!empty($trigger_form_full)) {
            $parts = explode(':', $trigger_form_full);
            $trigger_id = isset($parts[1]) ? $parts[1] : '';
            if ($form_id != $trigger_id) {
                return; // Not the trigger form
            }
        }

        $submission_data = [];
        foreach ($field_data_array as $field) {
            $submission_data[$field['name']] = $field['value'];
        }

        $user_name = isset($submission_data['name-1']) ? $submission_data['name-1'] : 'User';
        $user_email = isset($submission_data['email-1']) ? $submission_data['email-1'] : '';

        $report_content = $this->assemble_report($submission_data);

        $post_id = wp_insert_post([
            'post_title'   => 'Consistency Audit Report for ' . $user_name,
            'post_content' => $report_content,
            'post_status'  => 'draft',
            'post_type'    => 'audit_report',
            'meta_input'   => [
                '_swl_user_email'      => $user_email,
                '_swl_submission_data' => $submission_data,
            ],
        ]);
    }

    /**
     * Assemble report content based on logic rules defined in the PDF specification.
     */
    private function assemble_report($data) {
        $content = '';

        $layout = get_option('swl_report_layout');
        
        if (empty($layout)) {
            // Default fallback if no layout is saved
            $layout = [
                ['id' => 'slug:report-intro', 'type' => 'static'],
                ['id' => 'dynamic:x_blocks', 'type' => 'dynamic'],
                ['id' => 'slug:connecting-text', 'type' => 'static'],
                ['id' => 'dynamic:s_blocks', 'type' => 'dynamic'],
                ['id' => 'slug:concluding-text', 'type' => 'static'],
                ['id' => 'slug:report-outro', 'type' => 'static'],
                ['id' => 'slug:call-to-action', 'type' => 'static'],
            ];
        }

        foreach ($layout as $block) {
            $id = $block['id'];
            $type = $block['type'];
            $conditions = isset($block['conditions']) ? $block['conditions'] : [];

            // Skip if conditions are defined but not met
            if (!$this->evaluate_conditions($conditions, $data)) {
                continue;
            }

            if ($type === 'static') {
                $slug = str_replace('slug:', '', $id);
                $content .= $this->get_content_block_by_slug($slug);
            } elseif ($type === 'dynamic') {
                if ($id === 'dynamic:x_blocks') {
                    $x_blocks = $this->get_x_blocks($data);
                    if (!empty($x_blocks)) {
                        $content .= '<h2>Your Behavioural Barriers</h2>';
                        foreach ($x_blocks as $x_block) {
                            $content .= $this->get_content_block_by_slug($x_block) . '<br>';
                        }
                    }
                } elseif ($id === 'dynamic:s_blocks') {
                    $s_blocks = $this->get_s_blocks($data);
                    if (!empty($s_blocks)) {
                        $content .= $this->get_content_block_by_slug('story-intro') . '<br>';
                        foreach ($s_blocks as $s_block) {
                            $content .= $this->get_content_block_by_slug($s_block) . '<br>';
                        }
                        $content .= $this->get_content_block_by_slug('story-summary') . '<br>';
                    }
                }
            }
        }
        
        // Final Dynamic Placeholder Replacement
        $content = $this->replace_placeholders($content, $data);

        return $content;
    }

    /**
     * Evaluate block visibility conditions against submission data.
     */
    private function evaluate_conditions($conditions, $data) {
        if (empty($conditions)) return true;

        // Extract relation and rules from new structure, or migrate from old array structure
        $relation = 'all';
        $rules = [];

        if (isset($conditions['rules'])) {
            $rules = $conditions['rules'];
            $relation = isset($conditions['relation']) ? $conditions['relation'] : 'all';
        } else {
            // Backward compatibility for old array-only format
            $rules = $conditions;
        }

        if (empty($rules)) return true;

        $matches_count = 0;
        $total_rules = count($rules);

        foreach ($rules as $rule) {
            $field = isset($rule['field']) ? $rule['field'] : '';
            $operator = isset($rule['operator']) ? $rule['operator'] : 'equals';
            $value = isset($rule['value']) ? $rule['value'] : '';
            $submission_value = isset($data[$field]) ? $data[$field] : '';

            $match = false;
            switch ($operator) {
                case 'equals':
                    if (is_array($value)) {
                        $match = in_array($submission_value, $value);
                        if (!$match && is_array($submission_value)) {
                            $match = !empty(array_intersect($submission_value, $value));
                        }
                    } else {
                        $match = ($submission_value == $value);
                    }
                    break;
                case 'not_equals':
                    if (is_array($value)) {
                        $match = !in_array($submission_value, $value);
                    } else {
                        $match = ($submission_value != $value);
                    }
                    break;
                case 'contains':
                    $match = (stripos((string)$submission_value, (string)$value) !== false);
                    break;
                case 'is_empty':
                    $match = empty($submission_value);
                    break;
                case 'is_not_empty':
                    $match = !empty($submission_value);
                    break;
            }

            if ($match) {
                $matches_count++;
                if ($relation === 'any') return true; // Found one match, OR logic met
            } else {
                if ($relation === 'all') return false; // Found one fail, AND logic failed
            }
        }

        return ($relation === 'all') ? ($matches_count === $total_rules) : ($matches_count > 0);
    }

    /**
     * Replace placeholders like {{field-name}} with actual values from submission data.
     */
    private function replace_placeholders($content, $data) {
        if (empty($data)) return $content;

        foreach ($data as $key => $value) {
            $placeholder = '{{' . $key . '}}';
            
            // Handle array values (like checkboxes)
            if (is_array($value)) {
                $value = implode(', ', $value);
            }

            $content = str_replace($placeholder, (string)$value, $content);
        }

        return $content;
    }

    /**
     * Get field labels for summary
     */
    private function get_field_label($key) {
        $labels = [
            'name-1' => 'Name',
            'email-1' => 'Email',
            'select-1' => 'Age range',
            'select-2' => 'Current Activity level',
            'radio-1' => '1. How often do you weigh yourself?',
            'radio-2' => '2. How do you track your weight?',
            'radio-3' => '3. When you do weigh yourself, how do you usually respond?',
            'radio-4' => '4. When you begin a new attempt to lose weight, what’s your usual approach?',
            'radio-5' => '5. How long does your typical attempt last?',
            'checkbox-1' => '6. What usually triggers a lapse?',
            'checkbox-3' => '7. Which statement reflects your dieting history?',
            'radio-6' => '8. What clothes do you typically wear?',
            'radio-7' => '9. How quickly do you notice body changes?',
            'radio-8' => '10. How often do you eat in front of a screen?',
            'radio-9' => '11. How often do you eat in social or work-related situations (meetings, gatherings, social catch-ups)?',
            'radio-10' => '12. Where do most of your meals happen?',
            'radio-11' => '13. Have you ever banned certain foods (chocolate, bread, wine, sugar, etc.)?',
            'radio-12' => '14. What typically happens when you ban a food?',
            'radio-13' => '15. When you eat something “not allowed,” how do you feel?',
            'radio-14' => '16. When you struggle, what do you tell yourself?',
            'radio-15' => '17. Which feels MOST true to you?',
            'checkbox-2' => '18. Which pattern feels most like you?',
            'checkbox-4' => '19. What do you think truly breaks your consistency?',
            'radio-16' => '20. What would you MOST like help with next?',
            'checkbox-5' => 'Stories',
        ];
        return isset($labels[$key]) ? $labels[$key] : $key;
    }

    /**
     * Logic for Behavioral Blocks (X1-X6) based on PDF pages 5-6.
     * UPDATED: Now monitors matches and only returns the block(s) with the HIGHEST count.
     */
    private function get_x_blocks($data) {
        $scores = [
            'x-behavioral-barriers'   => 0, // X1
            'x-environment-situational' => 0, // X2
            'x-cognitive-emotional'    => 0, // X3
            'x-feedback-loops'        => 0, // X4
            'x-psychological-mindset'  => 0, // X5
            'x-scale-response'       => 0, // X6
        ];
        
        //question 1 block trigger
        if ($this->val_is_in($data, 'radio-1', [
            'Once a week',
            'Once a month',
            'Never',
            'Rarely'
        ])) $scores['x-feedback-loops']++;

        //question 2 block trigger
        if ($this->val_is_in($data, 'radio-2', [
            'I record my weight inconsistently, or only when the number is lower',
            'I don’t keep a record of my weight'
        ])) $scores['x-feedback-loops']++;

        //question 3 block trigger
        if ($this->val_is_in($data, 'radio-3', [
            'It motivates me',
            'It discourages me',
            'It triggers restriction/dieting behaviour',
            'It makes me want to eat more'
        ])) $scores['x-scale-response']++;

        //question 4 block trigger
        if ($this->val_is_in($data, 'radio-4', [
            'I follow a strict diet plan (ie., defined calorie or macro targets, specific food choices, planned eating)',
            'I significantly reduce my calorie intake.',
            'I aim to “eat healthier” without particular structure'
        ])) $scores['x-behavioral-barriers']++;

        //question 5 block trigger
        if ($this->val_is_in($data, 'radio-5', [
            'Days',
            '1–2 weeks',
            '6 weeks at most'
        ])) $scores['x-behavioral-barriers']++;

        //question 6 block trigger
        if ($this->check_any_selected($data, 'checkbox-1', [
            'Hunger or cravings',
            'Fatigue',
            'A social event',
            'Stress/emotional eating',
            'Loss of motivation',
            'Feeling deprived'
        ])) $scores['x-behavioral-barriers']++;

        //question 7 block trigger
        if ($this->check_any_selected($data, 'checkbox-3', [
            'I start strong, then crash',
            'I used to succeed with diets, but can’t anymore',
            'I drift in/out of diets all the time',
            'I avoid the word “diet,” but still diet mentally'
        ])) $scores['x-behavioral-barriers']++;

        //question 8 block trigger
        if ($this->val_is_in($data, 'radio-6', [
            'Loose/oversized or comfortable clothing'
        ])) $scores['x-feedback-loops']++;

        //question 9 block trigger
        if ($this->val_is_in($data, 'radio-7', [
            'After weeks or months',
            'I often don’t notice until I step on the scale',
            'Rarely notice'
        ])) $scores['x-feedback-loops']++;

        //question 10 block trigger
        if ($this->val_is_in($data, 'radio-8', [
            'Daily',
            'Several times/week'
        ])) $scores['x-cognitive-emotional']++;

        //question 11 block trigger
        if ($this->val_is_in($data, 'radio-9', [
            'Daily',
            'Once or twice a week'
        ])) $scores['x-cognitive-emotional']++;

        //question 12 block trigger
        if ($this->val_is_in($data, 'radio-10', [
            'At home but in front of the TV / phone',
            'In the car/on the go',
            'At work or during meetings',
            'Restaurants/cafés',
            'Takeaway at home'
        ])) $scores['x-cognitive-emotional']++;

        //question 13 block trigger
        if ($this->val_is_in($data, 'radio-11', [
            'yes, often',
            'Occasionally'
        ])) $scores['x-environment-situational']++;

        //question 14 block trigger
        if ($this->check_any_selected($data, 'checkbox-6', [
            'I crave it more',
            'I feel I need to really fight intrusive cravings',
            'It works for a while, but not long. I eventually give in.',
            'Once I “break” the rule, I binge'
        ])) $scores['x-environment-situational']++;

        //question 15 block trigger
        if ($this->val_is_in($data, 'radio-13', [
            'Guilty'
        ])) $scores['x-behavioral-barriers']++;

        if ($this->val_is_in($data, 'radio-13', [
            'Guilty',
            'Weak or lacking discipline',
            'Out of control',
            'I’ve blown it — I’ll restart tomorrow'
        ])) $scores['x-environment-situational']++;

        if ($this->val_is_in($data, 'radio-13', [
            'Weak or lacking discipline',
            'Out of control',
        ])) $scores['x-psychological-mindset']++;

        //question 16 block trigger
        if ($this->val_is_in($data, 'radio-14', [
            '“I have no willpower”',
            '“I’m too inconsistent” or “just flakey”',
            '“Stress got in the way”',
            '“My environment / situation makes it hard”'
        ])) $scores['x-psychological-mindset']++;

        //question 17 block trigger
        if ($this->val_is_in($data, 'radio-15', [
            'Weight issues are mainly about discipline. I’m just not disciplined enough to stick with it.',
            'It’s mainly about practising the right choices',
            'It’s heavily influenced by stress, fatigue, and life load',
            'I need to learn how to exercise more willpower'
        ])) $scores['x-psychological-mindset']++;

        //question 18 block trigger
        if ($this->check_any_selected($data, 'checkbox-2', [
            'I try to follow highly structured or tightly defined diet plans',
            'I tend to use diet approaches that exclude or tightly limit certain foods'
        ])) $scores['x-behavioral-barriers']++;

        if ($this->check_any_selected($data, 'checkbox-2', [
            'I think my problem is my willpower and motivation are dropping'
        ])) $scores['x-psychological-mindset']++;

        // if ($this->val_is_in($data, 'radio-12', [
        //     'It genuinely helps me, I just avoid eating it for years'
        // ])) {
        //     $scores['x-environment-situational'] = 0;
        // }

        
        // if ($this->val_is_in($data, 'radio-5', [
        //     'Days',
        //     '1–2 weeks',
        //     '6 weeks at most'
        // ])) $scores['x-behavioral-barriers']++;
        
        // if ($this->check_any_selected($data, 'checkbox-1', [
        //     'Hunger or cravings',
        //     'Fatigue',
        //     'A social event',
        //     'Stress/emotional eating',
        //     'Feeling deprived',
        //     'Loss of motivation'
        // ])) $scores['x-behavioral-barriers']++;

        // // New for X1 (from checkbox-3 mapping):
        // if ($this->check_any_selected($data, 'checkbox-3', [
        //     'I start strong, then crash',
        //     'I used to succeed with diets, but can’t anymore',
        //     'I drift in/out of diets all the time',
        //     'I avoid the word “diet,” but still diet mentally'
        // ])) $scores['x-behavioral-barriers']++;

        // // X2: Q11(a,b), Q12(a,b,c,d), Q13(a,b,c,d)
        // if ($this->val_is_in($data, 'radio-11', ['yes, often', 'Occasionally'])) $scores['x-environment-situational']++;
        // if ($this->val_is_in($data, 'radio-12', [
        //     'I crave it more',
        //     'I feel I need to really fight intrusive cravings',
        //     'It works for a while, but not long. I eventually give in.',
        //     'Once I “break” the rule, I binge'
        // ])) $scores['x-environment-situational']++;
        // if ($this->val_is_in($data, 'radio-13', [
        //     'Guilty',
        //     'Weak or lacking discipline',
        //     'Out of control',
        //     'I’ve blown it — I’ll restart tomorrow'
        // ])) $scores['x-environment-situational']++;

        // // X3: Q13(b,c), Q14(a,b,c,d), Q15(a,b,c,e), checkbox-2(c)
        // if ($this->val_is_in($data, 'radio-13', ['Weak or lacking discipline', 'Out of control'])) $scores['x-cognitive-emotional']++;
        // if ($this->val_is_in($data, 'radio-14', [
        //     '“I have no willpower”',
        //     '“I’m too inconsistent” or “just flakey”',
        //     '“Stress got in the way”',
        //     '“My environment / situation makes it hard”'
        // ])) $scores['x-cognitive-emotional']++;
        // if ($this->val_is_in($data, 'radio-15', [
        //     'Weight issues are mainly about discipline. I’m just not disciplined enough to stick with it.',
        //     'It’s mainly about practising the right choices',
        //     'It’s heavily influenced by stress, fatigue, and life load',
        //     'I need to learn how to exercise more willpower'
        // ])) $scores['x-cognitive-emotional']++;
        // if ($this->check_any_selected($data, 'checkbox-2', ['I think my problem is my willpower and motivation are dropping'])) $scores['x-cognitive-emotional']++;

        // // X4: Q1(b,c,d,e), Q2(b,c), Q6, Q7, Q8(a,b), Q9(a,b), Q10(b,c,d,e,f)
        // if ($this->val_is_in($data, 'radio-1', ['Once a week', 'Once a month', 'Rarely', 'Never'])) $scores['x-feedback-loops']++;
        // if ($this->val_is_in($data, 'radio-2', [
        //     'I record my weight inconsistently, or only when the number is lower',
        //     'I don’t keep a record of my weight'
        // ])) $scores['x-feedback-loops']++;
        // if ($this->val_is_in($data, 'radio-6', ['Loose/oversized or comfortable clothing'])) $scores['x-feedback-loops']++;
        // if ($this->val_is_in($data, 'radio-7', ['After weeks or months', 'I often don’t notice until I step on the scale', 'Rarely notice'])) $scores['x-feedback-loops']++;
        // if ($this->val_is_in($data, 'radio-8', ['Daily', 'Several times/week'])) $scores['x-feedback-loops']++;
        // if ($this->val_is_in($data, 'radio-9', ['Daily', 'Once or twice a week'])) $scores['x-feedback-loops']++;
        // if ($this->val_is_in($data, 'radio-10', [
        //     'At home but in front of the TV / phone',
        //     'In the car/on the go',
        //     'At work or during meetings',
        //     'Restaurants/cafés',
        //     'Takeaway at home'
        // ])) $scores['x-feedback-loops']++;

        // // X5: Q14, Q15, checkbox-2(c)
        // if ($this->val_is_in($data, 'radio-14', [
        //     '“I have no willpower”',
        //     '“I’m too inconsistent” or “just flakey”',
        //     '“Stress got in the way”',
        //     '“My environment / situation makes it hard”'
        // ])) $scores['x-psychological-mindset']++;
        // if ($this->val_is_in($data, 'radio-15', [
        //     'Weight issues are mainly about discipline. I’m just not disciplined enough to stick with it.',
        //     'It’s mainly about practising the right choices',
        //     'It’s heavily influenced by stress, fatigue, and life load',
        //     'I need to learn how to exercise more willpower'
        // ])) $scores['x-psychological-mindset']++;
        // if ($this->check_any_selected($data, 'checkbox-2', ['I think my problem is my willpower and motivation are dropping'])) $scores['x-psychological-mindset']++;

        // // X6: Q3(b,c,d,e)
        // if ($this->val_is_in($data, 'radio-3', [
        //     'It motivates me',
        //     'It discourages me',
        //     'It triggers restriction/dieting behaviour',
        //     'It makes me want to eat more'
        // ])) $scores['x-scale-response']++;

        $triggered_x = [];
        foreach ($scores as $slug => $score) {
            // Include all blocks that have been triggered (score > 0)
            if ($score > 0) {
                $triggered_x[] = $slug;
            }
        }
       
        return array_unique($triggered_x);
    }

    /**
     * Helper to check value in array
     */
    private function val_is_in($data, $field, $values) {
        return isset($data[$field]) && in_array($data[$field], $values);
    }

    /**
     * Helper to check if any of selected values match
     */
    private function check_any_selected($data, $field, $match_values) {
        if (!isset($data[$field]) || !is_array($data[$field])) return false;
        return !empty(array_intersect($data[$field], $match_values));
    }

    /**
     * Logic for S Blocks (Stories) - 1:1 Mapping from PDF page 7
     */
    private function get_s_blocks($data) {
        $blocks = [];
        if (isset($data['checkbox-5']) && is_array($data['checkbox-5'])) {
            $stories = $data['checkbox-5'];
            
            // Map the exact story text to S1-S11 based on field.csv
            $mapping = [
                '‘I have earned it’' => 's1',
                'The Tomorrow Story' => 's2',
                'False Choice' => 's3',
                'Lack of Control Story' => 's4',
                'Illusion of Progress' => 's5',
                '“This Doesn’t Count”' => 's6',
                'The Made-up Rules Trap' => 's7',
                'The Just-this-time Fallacy' => 's8',
                'The Other-focused Story' => 's9',
                'The Stereotype Shortcut' => 's10',
                '‘All or Nothing’ Story' => 's11',
            ];

            foreach ($stories as $story_val) {
                foreach ($mapping as $key => $slug) {
                    // Using case-insensitive and partial match to be robust to minor text changes
                    if (stripos($story_val, $key) !== false) {
                        $blocks[] = $slug;
                        break;
                    }
                }
            }
        }
        return array_unique($blocks);
    }

    /**
     * Helper to fetch content from the 'content_block' post type.
     */
    private function get_content_block_by_slug($slug) {
        $query = new WP_Query([
            'post_type'      => 'content_block',
            'name'           => $slug,
            'posts_per_page' => 1,
        ]);

        if ($query->have_posts()) {
            return $query->posts[0]->post_content;
        }

        return "<!-- Block not found: $slug -->";
    }

    /**
     * Editorial Layer: Add Meta Boxes
     */
    public function add_report_meta_boxes() {
        // Summary of Responses (Above content)
        add_meta_box('swl_summary_of_responses', __('Summary of Responses', 'twentytwentyone-child'), [$this, 'render_summary_of_responses_meta_box'], 'audit_report', 'normal', 'high');

        // Report Actions (Sidebar)
        add_meta_box('swl_report_actions', __('Report Actions', 'twentytwentyone-child'), [$this, 'render_report_actions_meta_box'], 'audit_report', 'side', 'high');

        // Content Block Actions (Sidebar)
        add_meta_box('swl_block_actions', __('Block Actions', 'twentytwentyone-child'), [$this, 'render_block_actions_meta_box'], 'content_block', 'side', 'high');

        // Available Field Variables (Sidebar for Content Blocks)
        add_meta_box('swl_content_block_variables', 'Available Field Variables', [$this, 'render_content_block_variables_meta_box'], 'content_block', 'side', 'high');

        // Custom HTML Editor (Main area)
        foreach (['audit_report', 'content_block'] as $cpt) {
            add_meta_box(
                'swl_custom_editor',
                __('HTML Content Editor', 'twentytwentyone-child'),
                [$this, 'render_custom_editor_meta_box'],
                $cpt,
                'normal',
                'high'
            );
        }
    }

    /**
     * Render the Summary of Responses meta box
     */
    public function render_summary_of_responses_meta_box($post) {
        $data = get_post_meta($post->ID, '_swl_submission_data', true);
        if (!$data) {
            echo '<p>No submission data found for this report.</p>';
            return;
        }

        echo '<table class="widefat fixed striped" style="border: none;">';
        echo '<thead><tr><th>Question</th><th>User Selection</th></tr></thead>';
        echo '<tbody>';
        foreach ($data as $key => $value) {
            if (strpos($key, 'html-') !== false || strpos($key, 'page-break-') !== false || strpos($key, '_forminator') !== false) continue;
            
            $label = $this->get_field_label($key);
            $val_display = is_array($value) ? implode(', ', $value) : $value;
            echo "<tr><td><strong>" . esc_html($label) . "</strong></td><td>" . esc_html($val_display) . "</td></tr>";
        }
        echo '</tbody></table>';
        echo '<p style="font-style: italic; color: #666; margin-top: 10px;">Note: This data is read-only and provided for your reference during editing.</p>';
    }

    public function render_report_actions_meta_box($post) {
        $email = get_post_meta($post->ID, '_swl_user_email', true);
        $sent_date = get_post_meta($post->ID, '_swl_sent_to_kit', true);
        ?>
        <div class="swl-meta-box">
            <p><strong>User Email:</strong> <?php echo esc_html($email); ?></p>
            <?php if ($sent_date) : ?>
                <p style="color: green; font-weight: bold;">
                    <span class="dashicons dashicons-yes"></span> 
                    Sent to Kit on: <?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($sent_date))); ?>
                </p>
                <p>You can send it again if you have made major edits.</p>
            <?php else : ?>
                <p>Once you are done editing the report, click the button below to send it to the user via Kit.</p>
            <?php endif; ?>
            
            <div style="display: flex; flex-direction: column; gap: 10px;">
                <button type="button" id="swl-send-to-kit" class="button button-primary" data-post-id="<?php echo $post->ID; ?>">
                    <?php echo $sent_date ? 'Resend to Kit' : 'Approve & Send to Kit'; ?>
                </button>
                <button type="button" id="swl-preview-email" class="button button-secondary" data-post-id="<?php echo $post->ID; ?>">
                    <span class="dashicons dashicons-visibility" style="vertical-align: middle; font-size: 16px; margin-right: 4px;"></span> Preview Email
                </button>
                <hr style="margin: 10px 0; border: none; border-top: 1px solid #eee;">
                <p class="description">This will re-assemble the report with the latest content blocks and layout settings. <strong>Warning:</strong> Any manual edits to the content below will be overwritten.</p>
                <button type="button" id="swl-regenerate-report" class="button button-secondary full-width" data-post-id="<?php echo $post->ID; ?>">
                    <span class="dashicons dashicons-update"></span> Regenerate Report Content
                </button>
            </div>
            <span id="swl-status-msg" style="display:block; margin-top:10px;"></span>
        </div>
        <?php
    }

    public function render_block_actions_meta_box($post) {
        ?>
        <div class="swl-meta-box">
            <p><strong>Send Test Email</strong></p>
            <p class="description">Send this block to a specific email for testing.</p>
            <div class="swl-action-group">
                <input type="email" id="swl-test-email-address" class="widefat" placeholder="Enter email address..." style="margin-bottom: 8px;">
                <button type="button" id="swl-send-test-email" class="button button-primary full-width" data-post-id="<?php echo $post->ID; ?>">
                    <span class="dashicons dashicons-email-alt"></span> Send Test Email
                </button>
            </div>
            <span id="swl-test-status-msg" style="display:block; margin-top:10px;"></span>
        </div>
        <?php
    }

    /**
     * Render the Available Field Variables metabox for Content Blocks
     */
    public function render_content_block_variables_meta_box($post) {
        $trigger_form = get_option('swl_trigger_form');
        
        echo '<p class="description">Use these placeholders in your content. They will be replaced with actual user data when the report is assembled.</p>';
        echo '<hr>';

        if (!$trigger_form) {
            echo '<p style="color:#d63638;"><strong>Note:</strong> No Trigger Form selected in settings. Go to <a href="' . admin_url('admin.php?page=swl-audit-settings') . '">General Settings</a> to select one.</p>';
            return;
        }

        $form_id = str_replace('forminator:', '', $trigger_form);
        if (class_exists('Forminator_API')) {
            $fields = Forminator_API::get_form_fields($form_id);
            if (!empty($fields)) {
                echo '<ul style="margin-top:10px; max-height:300px; overflow-y:auto; padding-right:5px; list-style:none; margin-left:0; padding-left:0;">';
                foreach ($fields as $field) {
                    $slug = $field->slug;
                    
                    // Correct label retrieval
                    $label = isset($field->title) ? $field->title : '';
                    if (empty($label) && isset($field->raw['field_label'])) {
                        $label = $field->raw['field_label'];
                    }
                    if (empty($label)) {
                        $label = $field->slug;
                    }

                    echo '<li style="margin-bottom:8px; padding-bottom:8px; border-bottom:1px solid #eee;">';
                    echo '<code style="display:block; margin-bottom:4px; font-weight:bold; cursor:pointer; background:#f0f0f1; padding:2px 4px; border-radius:3px;" onclick="navigator.clipboard.writeText(\'{{' . esc_attr($slug) . '}}\'); alert(\'Copied: {{' . esc_attr($slug) . '}}\');" title="Click to copy">{{' . esc_html($slug) . '}}</code>';
                    echo '<span class="description" style="font-size:11px;">' . esc_html($label) . '</span>';
                    echo '</li>';
                }
                echo '</ul>';
                echo '<p class="description" style="font-size:10px; margin-top:15px;">Click a code block to copy the variable.</p>';
            } else {
                echo '<p>No fields found for the selected form.</p>';
            }
        } else {
            echo '<p>Forminator API not found.</p>';
        }
    }

    public function render_custom_editor_meta_box($post) {
        // Output the specific HTML structure requested by the user
        ?>
        <div class="swl-editor-wrapper">
            <textarea id="html-editor" style="width:100%; height:600px;"><?php echo esc_textarea($post->post_content); ?></textarea>
            <input type="hidden" name="swl_post_content" id="content-editor" value="<?php echo esc_attr($post->post_content); ?>">
            <div style="margin-top: 10px;">
                <button type="button" id="saveToFile" class="button button-secondary">
                    <span class="dashicons dashicons-download"></span> Download as HTML File
                </button>
            </div>
        </div>
        <?php
    }

    /**
     * Save the content from the custom editor
     */
    public function save_custom_editor_content($post_id) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post', $post_id)) return;
        if (!isset($_POST['swl_post_content'])) return;

        // Update the post content with the value from our custom field
        // We remove the action first to prevent infinite loop
        remove_action('save_post', [$this, 'save_custom_editor_content']);
        
        wp_update_post([
            'ID'           => $post_id,
            'post_content' => $_POST['swl_post_content']
        ]);

        add_action('save_post', [$this, 'save_custom_editor_content']);
    }

    /**
     * Enqueue Admin Scripts for AJAX and Custom Editor
     */
    public function enqueue_admin_scripts($hook) {
        global $typenow;
        
        if ('post.php' != $hook && 'post-new.php' != $hook && 'toplevel_page_swl-audit-settings' != $hook) return;
        
        if (in_array($typenow, ['audit_report', 'content_block']) || $hook === 'toplevel_page_swl-audit-settings') {
            wp_enqueue_style('swl-admin-css', SWL_AUDIT_URL . 'assets/admin.css', [], time());
            wp_enqueue_script('swl-admin-js', SWL_AUDIT_URL . 'assets/admin.js', ['jquery'], time(), true);
            
            wp_localize_script('swl-admin-js', 'swl_ajax', [
                'ajax_url'     => wp_make_link_relative(admin_url('admin-ajax.php')),
                'nonce'        => wp_create_nonce('swl-audit-nonce'),
                'trigger_form' => get_option('swl_trigger_form')
            ]);
        }

        // Load layout JS for the report layout tab AND for the individual report editor (for regeneration)
        if (($hook === 'toplevel_page_swl-audit-settings' && isset($_GET['tab']) && $_GET['tab'] === 'layout') || ($typenow === 'audit_report' && ($hook === 'post.php' || $hook === 'post-new.php'))) {
            wp_enqueue_script('jquery-ui-sortable');
            wp_enqueue_script('swl-layout-js', SWL_AUDIT_URL . 'assets/admin-layout.js', ['jquery', 'jquery-ui-sortable'], time(), true);
        }

        if (in_array($typenow, ['audit_report', 'content_block'])) {
            // TinyMCE 7 CDN
            wp_enqueue_script('tinymce-7', 'https://cdn.tiny.cloud/1/hu0n7ybti9zfjdl7a22ehiyxjguhn0dpr8gtjxy5iejbbm76/tinymce/7/tinymce.min.js', [], null, false);
            // Custom Editor Initialization
            wp_enqueue_script('swl-editor-js', SWL_AUDIT_URL . 'assets/swl-editor.js', ['tinymce-7'], time(), true);
        }
    }

    /**
     * AJAX handler for sending to Kit
     */
    public function ajax_send_to_kit() {
        check_ajax_referer('swl-audit-nonce', 'nonce');

        $post_id = intval($_POST['post_id']);
        if (!$post_id) wp_send_json_error('Invalid Post ID');

        $post = get_post($post_id);
        $user_email = get_post_meta($post_id, '_swl_user_email', true);

        // Fetch stored credentials
        $api_key = get_option('swl_kit_api_key');
        $api_secret = get_option('swl_kit_api_secret');

        $status_parts = [];

        if (get_option('swl_direct_email_enabled')) {
            $email_success = $this->send_report_email_direct($user_email, $post->post_content);
            if ($email_success) {
                $status_parts[] = '✅ Direct email sent.';
                $this->log_activity($user_email, 'Success', 'Direct HTML email delivered.');
            } else {
                $status_parts[] = '❌ Direct email failed (check Logs tab).';
            }
        }

        // 2. TRIGGER KIT API CALL 
        $kit_result = $this->trigger_kit_delivery($user_email, $post->post_content, $api_key, $api_secret);

        if ($kit_result === true) {
            $status_parts[] = 'Synced to Kit.';
            update_post_meta($post_id, '_swl_sent_to_kit', current_time('mysql'));
            wp_send_json_success(implode(' ', $status_parts));
        } else {
            $status_parts[] = 'Kit sync failed: ' . $kit_result;
            wp_send_json_error(implode(' ', $status_parts));
        }
    }

    /**
     * AJAX handler for Email Preview
     */
    public function ajax_preview_email() {
        check_ajax_referer('swl-audit-nonce', 'nonce');

        $post_id = intval($_POST['post_id']);
        if (!$post_id) wp_die('Invalid Post ID');

        $post = get_post($post_id);
        if (!$post || !in_array($post->post_type, ['audit_report', 'content_block'])) wp_die('Post not found');

        $content = $post->post_content;

        // Apply placeholder replacement
        if ($post->post_type === 'audit_report') {
            $data = get_post_meta($post_id, '_swl_submission_data', true);
            if ($data) {
                $content = $this->replace_placeholders($content, $data);
            }
        } else {
            // Sample data for Content Block preview
            $sample_data = [
                'name-1'  => 'Tester Name',
                'email-1' => 'tester@example.com',
            ];
            $content = $this->replace_placeholders($content, $sample_data);
        }

        $html = $this->get_report_email_html($content);
        
        echo $html;
        exit;
    }

    /**
     * AJAX handler for sending test emails
     */
    public function ajax_send_test_email() {
        check_ajax_referer('swl-audit-nonce', 'nonce');

        $post_id = intval($_POST['post_id']);
        $to = sanitize_email($_POST['email']);

        if (!$post_id || !$to) wp_send_json_error('Invalid data provided.');

        $post = get_post($post_id);
        if (!$post) wp_send_json_error('Post not found.');

        $subject = "[TEST] " . $post->post_title;
        $content = $post->post_content;

        // Apply placeholder replacement
        if ($post->post_type === 'audit_report') {
            $data = get_post_meta($post_id, '_swl_submission_data', true);
            if ($data) {
                $content = $this->replace_placeholders($content, $data);
            }
        } else {
            // Sample data for Content Block preview
            $sample_data = [
                'name-1'  => 'Tester Name',
                'email-1' => 'tester@example.com',
            ];
            $content = $this->replace_placeholders($content, $sample_data);
        }

        $html = $this->get_report_email_html($content);

        // Fetch sender settings
        $name = get_option('swl_direct_email_sender_name', get_bloginfo('name'));
        $from = get_option('swl_direct_email_sender_email', get_bloginfo('admin_email'));

        add_filter('wp_mail_from', function() use ($from) { return $from; });
        add_filter('wp_mail_from_name', function() use ($name) { return $name; });

        $headers = [
            'Content-Type: text/html; charset=UTF-8',
            "From: $name <$from>"
        ];

        $result = wp_mail($to, $subject, $html, $headers);

        remove_all_filters('wp_mail_from');
        remove_all_filters('wp_mail_from_name');

        if ($result) {
            wp_send_json_success('Test email sent to ' . $to);
        } else {
            wp_send_json_error('Failed to send test email. Check your server mail configuration.');
        }
    }

    /**
     * AJAX handler for saving report layout
     */
    public function ajax_save_report_layout() {
        if (!check_ajax_referer('swl-audit-nonce', 'nonce', false)) {
            error_log('SWL Layout Save: Nonce check failed.');
            wp_send_json_error('Security check failed (Invalid nonce). Please refresh the page.');
        }

        if (!current_user_can('manage_options')) {
            error_log('SWL Layout Save: Unauthorized access attempt.');
            wp_send_json_error('Unauthorized');
        }

        $layout_raw = isset($_POST['layout']) ? $_POST['layout'] : '';
        $layout = json_decode(stripslashes($layout_raw), true);
        
        if (!is_array($layout)) {
            error_log('SWL Layout Save: Invalid layout data format. Raw: ' . $layout_raw);
            wp_send_json_error('Invalid layout data format.');
        }
        
        // Basic validation and sanitization
        $sanitized_layout = [];
        foreach ($layout as $block) {
            $sanitized_layout[] = [
                'id'         => sanitize_text_field($block['id']),
                'label'      => sanitize_text_field($block['label']),
                'type'       => sanitize_text_field($block['type']),
                'conditions' => isset($block['conditions']) ? $block['conditions'] : []
            ];
        }

        $updated = update_option('swl_report_layout', $sanitized_layout);
        
        // update_option returns false if value is the same, so we don't necessarily error if false
        wp_send_json_success('Layout saved.');
    }

    /**
     * AJAX handler to get form fields for the condition builder
     */
    public function ajax_get_form_fields() {
        check_ajax_referer('swl-audit-nonce', 'nonce');
        
        $form_id_full = isset($_POST['form_id']) ? sanitize_text_field($_POST['form_id']) : '';
        if (empty($form_id_full)) wp_send_json_error('No form selected');

        $parts = explode(':', $form_id_full);
        $type = $parts[0];
        $id = isset($parts[1]) ? $parts[1] : '';
        
        if ($type !== 'forminator') wp_send_json_error('Unsupported form type');
        if (!class_exists('Forminator_API')) wp_send_json_error('Forminator not active');

        $fields = Forminator_API::get_form_fields($id);
        $result = [];

        if (!empty($fields)) {
            foreach ($fields as $field) {
                $title = isset($field->title) ? $field->title : '';
                if (empty($title) && isset($field->raw['field_label'])) {
                    $title = $field->raw['field_label'];
                }
                if (empty($title)) {
                    $title = $field->slug;
                }

                $field_data = [
                    'slug'  => $field->slug,
                    'title' => $title,
                    'type'  => $field->type,
                    'options' => []
                ];

                if (isset($field->raw['options'])) {
                    foreach ($field->raw['options'] as $opt) {
                        $field_data['options'][] = [
                            'label' => $opt['label'],
                            'value' => $opt['value']
                        ];
                    }
                }

                $result[] = $field_data;
            }
        }

        wp_send_json_success($result);
    }

    /**
     * Send report directly from WordPress via wp_mail()
     */
    private function send_report_email_direct($to, $content) {
        $subject = get_option('swl_direct_email_subject', 'Your Consistency Audit Report');
        $name    = get_option('swl_direct_email_sender_name', get_bloginfo('name'));
        $from    = get_option('swl_direct_email_sender_email', get_bloginfo('admin_email'));

        // Add filters to force headers (Sometimes $headers array is ignored by strict servers)
        add_filter('wp_mail_from', function() use ($from) { return $from; });
        add_filter('wp_mail_from_name', function() use ($name) { return $name; });

        $headers = [
            'Content-Type: text/html; charset=UTF-8',
            "From: $name <$from>"
        ];

        $html_content = $this->get_report_email_html($content);

        $result = wp_mail($to, $subject, $html_content, $headers);

        // Remove filters after sending to avoid affecting other emails
        remove_all_filters('wp_mail_from');
        remove_all_filters('wp_mail_from_name');

        return $result;
    }

    /**
     * Generate the full HTML for the report email
     */
    private function get_report_email_html($content) {
        $subject = get_option('swl_direct_email_subject', 'Your Consistency Audit Report');
        
        // Preheader for better inbox preview
        $preheader = wp_trim_words(strip_tags($content), 20);

        // Logic to fetch Global Colors from WordPress (Block Editor / Global Styles)
        $palette = function_exists('wp_get_global_settings') ? wp_get_global_settings(['color', 'palette']) : [];
        $theme_palette = isset($palette['theme']) ? $palette['theme'] : [];
        $custom_palette = isset($palette['custom']) ? $palette['custom'] : [];
        $all_colors = array_merge($theme_palette, $custom_palette);

        // Helper to find color by slug
        $find_color = function($slug, $fallback) use ($all_colors) {
            foreach ($all_colors as $color) {
                if (isset($color['slug']) && $color['slug'] === $slug) return $color['color'];
            }
            return $fallback;
        };

        // Standard WordPress admin color palette as fallback
        $primary_color   = $find_color('primary', '#2271b1'); // Try 'primary' slug else WP Blue
        $bg_color       = '#f0f0f1'; // WP Background
        $header_bg      = '#fff'; // User requested light background for dark logo
        $container_bg   = '#ffffff';
        $text_color      = '#1d2327'; // WP Text
        $muted_color     = '#646970'; // WP Muted Text
        $border_color    = '#dcdcde'; // WP Border

        // Fetch Site Logo
        $logo_id = get_theme_mod('custom_logo');
        $logo_url = $logo_id ? wp_get_attachment_image_url($logo_id, 'full') : '';
        $site_name = get_bloginfo('name');

        // Wrap content in a premium HTML structure
        return "
<!DOCTYPE html>
<html lang='en'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>$subject</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;600&display=swap');
        body { margin: 0; padding: 0; background-color: $bg_color; font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; -webkit-font-smoothing: antialiased; }
        .email-wrapper { width: 100%; table-layout: fixed; background-color: $bg_color; padding-bottom: 40px; }
        .email-container { max-width: 600px; margin: 0 auto; background-color: $container_bg; border-radius: 12px; overflow: hidden; margin-top: 40px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        .email-header { background-color: $header_bg; padding: 45px 30px; text-align: center; color: $text_color; border-bottom: 1px solid $border_color; }
        .email-header img { max-width: 200px; height: auto; margin-bottom: 25px; }
        .email-header h1 { margin: 0; font-size: 24px; font-weight: 600; letter-spacing: -0.5px; }
        .email-body { padding: 40px 35px; line-height: 1.7; color: $text_color; font-size: 16px; }
        .email-body h2 { color: $primary_color; font-size: 20px; margin-top: 30px; margin-bottom: 15px; border-bottom: 2px solid $bg_color; padding-bottom: 8px; }
        .email-footer { text-align: center; padding: 30px; font-size: 13px; color: $muted_color; }
        .email-footer p { margin: 5px 0; }
        .preheader { display: none; max-height: 0px; overflow: hidden; mso-hide: all; }
        a { color: $primary_color; text-decoration: none; font-weight: 600; }
        .button { display: inline-block; padding: 14px 28px; background-color: $primary_color; color: #ffffff !important; border-radius: 8px; font-weight: 600; margin-top: 25px; }
        @media only screen and (max-width: 600px) {
            .email-container { margin-top: 0; border-radius: 0; }
            .email-body { padding: 30px 20px; }
        }
    </style>
</head>
<body>
    <span class='preheader'>$preheader</span>
    <div class='email-wrapper'>
        <div class='email-container'>
            <div class='email-header'>
                " . ($logo_url ? "<img src='".esc_url($logo_url)."' alt='".esc_attr($site_name)."'>" : "<h1>".esc_html($site_name)."</h1>") . "
                <p style='margin: 0; font-size: 16px; line-height: 1.5;'>
                    <span style='font-weight: 400;'>Thank you for completing </span><b>The Sustainable Weight Loss and Fitness Consistency Audit</b>
                </p>
            </div>
            <div class='email-body'>
                $content
            </div>
            <div class='email-footer'>
                <p>&copy; ".date('Y')." ".esc_html($site_name).". All rights reserved.</p>
                <p>This report was generated based on your recent audit submission.</p>
                <p><a href='".home_url()."'>Visit our Website</a></p>
            </div>
        </div>
    </div>
</body>
</html>";
    }

    /**
     * Real Kit (ConvertKit) API V3 Integration
     * Optimized: Searches first, then updates. Subscribes to form if not found.
     */
    private function trigger_kit_delivery($email, $content, $api_key, $api_secret) {
        if (empty($api_secret)) return 'API Secret is missing in settings.';
        
        $field_slug = get_option('swl_kit_field_slug', 'consistency_report');
        $form_id = get_option('swl_kit_form_id');
        $consent_slug = get_option('swl_kit_consent_slug');
        
        // Prepare custom fields payload
        $fields = [ $field_slug => $content ];
        
        // Handle Consent field if mapped
        $submission_data = get_post_meta(get_the_ID(), '_swl_submission_data', true);
        if ($consent_slug && isset($submission_data['consent-1'])) {
            $fields[$consent_slug] = $submission_data['consent-1'];
        }

        // 1. Search for subscriber ID by email
        $search_url = add_query_arg([
            'api_secret'    => $api_secret,
            'email_address' => $email
        ], 'https://api.convertkit.com/v3/subscribers');

        $search_response = wp_remote_get($search_url);
        $subscriber_id = null;

        if (!is_wp_error($search_response)) {
            $search_data = json_decode(wp_remote_retrieve_body($search_response), true);
            if (!empty($search_data['subscribers'][0]['id'])) {
                $subscriber_id = $search_data['subscribers'][0]['id'];
            }
        }

        // 2. If subscriber found, update directly (Fastest)
        if ($subscriber_id) {
            $update_url = "https://api.convertkit.com/v3/subscribers/{$subscriber_id}";
            $update_body = [
                'api_secret' => $api_secret,
                'fields'     => $fields
            ];

            $update_response = wp_remote_post($update_url, [
                'method'    => 'PUT',
                'timeout'   => 30,
                'headers'   => [ 'Content-Type' => 'application/json; charset=utf-8' ],
                'body'      => json_encode($update_body),
                'data_format' => 'body'
            ]);

            if (!is_wp_error($update_response) && wp_remote_retrieve_response_code($update_response) < 300) {
                $this->apply_kit_tag($email, $api_secret);
                return true;
            }
        }

        // 3. Fallback: Subscribe to Form (Handles new users + updates existing)
        if ($form_id) {
            $subscribe_url = "https://api.convertkit.com/v3/forms/{$form_id}/subscribe";
            $subscribe_body = [
                'api_key'    => $api_key, 
                'api_secret' => $api_secret,
                'email'      => $email,
                'fields'     => $fields
            ];

            $sub_response = wp_remote_post($subscribe_url, [
                'method'    => 'POST',
                'timeout'   => 30,
                'headers'   => [ 'Content-Type' => 'application/json; charset=utf-8' ],
                'body'      => json_encode($subscribe_body),
                'data_format' => 'body'
            ]);

            if (is_wp_error($sub_response)) return 'Subscribe Error: ' . $sub_response->get_error_message();
            
            $code = wp_remote_retrieve_response_code($sub_response);
            if ($code >= 200 && $code < 300) {
                $this->apply_kit_tag($email, $api_secret);
                return true;
            }

            $res_body = json_decode(wp_remote_retrieve_body($sub_response), true);
            return isset($res_body['message']) ? $res_body['message'] : 'HTTP Error ' . $code;
        }

        return 'Subscriber not found and no Form ID provided to create one.';
    }

    /**
     * Apply a Tag to a subscriber in Kit
     */
    private function apply_kit_tag($email, $api_secret) {
        $tag_id = get_option('swl_kit_tag_id');
        if (empty($tag_id)) return;

        $tag_url = "https://api.convertkit.com/v3/tags/{$tag_id}/subscribe";
        wp_remote_post($tag_url, [
            'method'    => 'POST',
            'headers'   => [ 'Content-Type' => 'application/json; charset=utf-8' ],
            'body'      => json_encode([
                'api_secret' => $api_secret,
                'email'      => $email
            ]),
            'data_format' => 'body'
        ]);
    }

    /**
     * AJAX: Regenerate report content for an existing report.
     */
    public function ajax_regenerate_report() {
        check_ajax_referer('swl-audit-nonce', 'nonce');
        
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$post_id) wp_send_json_error('Invalid post ID');

        $submission_data = get_post_meta($post_id, '_swl_submission_data', true);
        if (!$submission_data) {
            wp_send_json_error('No submission data found for this report. Cannot regenerate.');
        }

        // Re-assemble the report using the original submission data and current layout/blocks
        $new_content = $this->assemble_report($submission_data);

        // Update the post content
        $updated = wp_update_post([
            'ID'           => $post_id,
            'post_content' => $new_content
        ]);

        if (is_wp_error($updated)) {
            wp_send_json_error('Failed to update report content: ' . $updated->get_error_message());
        }

        wp_send_json_success([
            'message' => 'Report content regenerated successfully.',
            'content' => $new_content
        ]);
    }
}

// Initialize the engine
new SWL_Audit_Engine();
