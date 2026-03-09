<?php
/**
 * Plugin Settings Page for Kit API Keys.
 */

if (!defined('ABSPATH')) exit;

function swl_audit_add_settings_page() {
    add_menu_page(
        'Consistency Audit Settings',
        'Consistency Audit',
        'manage_options',
        'swl-audit-settings',
        'swl_audit_render_settings_page',
        'dashicons-chart-pie',
        30
    );
}
add_action('admin_menu', 'swl_audit_add_settings_page');

/**
 * Handle Clear Logs action
 */
function swl_audit_handle_clear_logs() {
    if (!current_user_can('manage_options')) wp_die('Access Denied');
    check_admin_referer('swl_clear_logs_nonce');

    update_option('swl_audit_activity_logs', []);
    wp_redirect(admin_url('admin.php?page=swl-audit-settings&tab=logs&swl_msg=logs_cleared'));
    exit;
}
add_action('admin_post_swl_clear_logs', 'swl_audit_handle_clear_logs');

function swl_audit_render_settings_page() {
    ?>
    <div class="wrap">
        <h1>Consistency Audit Settings</h1>
        
        <?php
        if (isset($_GET['swl_msg'])) {
            $type = strpos($_GET['swl_msg'], 'success') !== false ? 'updated' : 'error';
            $msg = 'Something went wrong.';
            
            switch ($_GET['swl_msg']) {
                case 'import_success': $msg = 'Successfully imported ' . intval($_GET['count']) . ' blocks.'; break;
                case 'import_error_no_file': $msg = 'Please upload a JSON file.'; break;
                case 'import_error_invalid_json': $msg = 'Invalid JSON file format.'; break;
                case 'logs_cleared': $msg = 'Activity logs have been cleared.'; break;
            }
            echo '<div class="' . $type . ' notice is-dismissible"><p>' . esc_html($msg) . '</p></div>';
        }
        ?>

        <h2 class="nav-tab-wrapper">
            <a href="?page=swl-audit-settings&tab=general" class="nav-tab <?php echo !isset($_GET['tab']) || $_GET['tab'] == 'general' ? 'nav-tab-active' : ''; ?>">General Settings</a>
            <a href="?page=swl-audit-settings&tab=layout" class="nav-tab <?php echo isset($_GET['tab']) && $_GET['tab'] == 'layout' ? 'nav-tab-active' : ''; ?>">Report Layout</a>
            <a href="?page=swl-audit-settings&tab=tools" class="nav-tab <?php echo isset($_GET['tab']) && $_GET['tab'] == 'tools' ? 'nav-tab-active' : ''; ?>">Tools (Import/Export)</a>
            <a href="?page=swl-audit-settings&tab=logs" class="nav-tab <?php echo isset($_GET['tab']) && $_GET['tab'] == 'logs' ? 'nav-tab-active' : ''; ?>">Activity Logs</a>
            <a href="?page=swl-audit-settings&tab=about" class="nav-tab <?php echo isset($_GET['tab']) && $_GET['tab'] == 'about' ? 'nav-tab-active' : ''; ?>">About & Tutorial</a>
        </h2>

        <div class="tab-content" style="margin-top: 20px;">
            <?php if (!isset($_GET['tab']) || $_GET['tab'] == 'general') : ?>
                <form method="post" action="options.php">
                    <?php
                    settings_fields('swl_audit_settings_group');
                    do_settings_sections('swl-audit-settings');
                    submit_button();
                    ?>
                </form>
            <?php elseif (isset($_GET['tab']) && $_GET['tab'] == 'layout') : ?>
                <div class="swl-layout-section">
                    <h3>Report Layout Builder</h3>
                    <p>Drag and drop blocks to reorder them in the generated report. Add new blocks from the available list or remove existing ones.</p>
                    
                    <div class="swl-layout-builder-container" style="display: flex; gap: 30px; margin-top: 20px;">
                        <div class="swl-layout-active" style="flex: 1; border: 1px solid #ccc; padding: 15px; background: #fff;">
                            <h4>Active Report Blocks</h4>
                            <ul id="swl-active-blocks-list" class="swl-sortable-list" style="min-height: 100px; list-style: none; padding: 0; margin: 0;">
                                <?php
                                $layout = get_option('swl_report_layout');
                                if (empty($layout)) {
                                    // Default layout
                                    $layout = [
                                        ['id' => 'slug:report-intro', 'label' => 'Introduction', 'type' => 'static'],
                                        ['id' => 'dynamic:x_blocks', 'label' => 'Behavioral Barriers (Dynamic)', 'type' => 'dynamic'],
                                        ['id' => 'slug:connecting-text', 'label' => 'Connecting Text', 'type' => 'static'],
                                        ['id' => 'dynamic:s_blocks', 'label' => 'Stories Section (Dynamic)', 'type' => 'dynamic'],
                                        ['id' => 'slug:concluding-text', 'label' => 'Concluding Text', 'type' => 'static'],
                                        ['id' => 'slug:report-outro', 'label' => 'Final Outro', 'type' => 'static'],
                                        ['id' => 'slug:call-to-action', 'label' => 'Call to Action', 'type' => 'static'],
                                    ];
                                }

                                foreach ($layout as $block) {
                                    $icon = $block['type'] === 'dynamic' ? 'dashicons-performance' : 'dashicons-layout';
                                    $conditions = isset($block['conditions']) ? json_encode($block['conditions']) : '[]';
                                    echo '<li class="swl-layout-item" data-id="' . esc_attr($block['id']) . '" data-label="' . esc_attr($block['label']) . '" data-type="' . esc_attr($block['type']) . '" data-conditions=\'' . esc_attr($conditions) . '\'>';
                                    echo '<span><span class="dashicons ' . $icon . '" style="margin-right: 8px;"></span>' . esc_html($block['label']) . '</span>';
                                    echo '<div class="swl-item-actions">';
                                    echo '<button type="button" class="swl-edit-conditions-btn" title="Edit Conditions" style="background:none; border:none; color:#555; cursor:pointer;"><span class="dashicons dashicons-admin-generic"></span></button>';
                                    echo '<button type="button" class="swl-remove-block-btn" title="Remove Block" style="background:none; border:none; color:#a00; cursor:pointer;"><span class="dashicons dashicons-no-alt"></span></button>';
                                    echo '</div>';
                                    echo '</li>';
                                }
                                ?>
                            </ul>
                            <div style="margin-top: 20px;">
                                <button type="button" id="swl-save-layout" class="button button-primary">Save Report Layout</button>
                                <span id="swl-layout-status" style="margin-left: 10px;"></span>
                            </div>
                        </div>

                        <div class="swl-layout-available" style="width: 300px; border: 1px solid #ccc; padding: 15px; background: #fff;">
                            <h4>Available Blocks</h4>
                            <p class="description">Drag blocks from here to the active list.</p>
                            
                            <h5  style="display:none;">Special Blocks</h5>
                            <ul class="swl-available-special" style="display:none;list-style: none; padding: 0; margin: 0;">
                                <li class="swl-layout-item" data-id="dynamic:x_blocks" data-label="Behavioral Barriers (Dynamic)" data-type="dynamic" style="background: #eef6ff; border: 1px solid #cce0ff; margin-bottom: 8px; padding: 10px; cursor: move;">
                                    <span class="dashicons dashicons-performance" style="margin-right: 8px;"></span> Behavioral Barriers (Dynamic)
                                </li>
                                <li class="swl-layout-item" data-id="dynamic:s_blocks" data-label="Stories Section (Dynamic)" data-type="dynamic" style="background: #eef6ff; border: 1px solid #cce0ff; margin-bottom: 8px; padding: 10px; cursor: move;">
                                    <span class="dashicons dashicons-performance" style="margin-right: 8px;"></span> Stories Section (Dynamic)
                                </li>
                            </ul>

                            <hr>
                            <h5>Content Blocks</h5>
                            
                            <div class="swl-bulk-actions" style="margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; background: #f0f0f1; padding: 8px; border-radius: 4px; position: sticky; top: 60px; z-index: 10;">
                                <label style="font-size: 13px; cursor: pointer;"><input type="checkbox" id="swl-select-all-blocks"> Select All</label>
                                <button type="button" id="swl-bulk-add-blocks" class="button button-small">Add to Layout</button>
                            </div>

                            <ul id="swl-available-content-blocks" style="position:sticky;top:110px;list-style: none; padding: 0; margin: 0; max-height: 400px; overflow-y: auto;">
                                <?php
                                $content_blocks = get_posts([
                                    'post_type' => 'content_block',
                                    'posts_per_page' => -1,
                                    'orderby' => 'title',
                                    'order' => 'ASC'
                                ]);

                                foreach ($content_blocks as $cb) {
                                    echo '<li class="swl-layout-item" data-id="slug:' . esc_attr($cb->post_name) . '" data-label="' . esc_attr($cb->post_title) . '" data-type="static" style="display: flex; align-items: center; gap: 8px; padding: 10px;">';
                                    echo '<input type="checkbox" class="swl-block-select" style="margin: 0;">';
                                    echo '<span><span class="dashicons dashicons-layout" style="margin-right: 8px;"></span>' . esc_html($cb->post_title) . '</span>';
                                    echo '</li>';
                                }
                                ?>
                            </ul>
                        </div>
                    </div>
                </div>
            <?php elseif ($_GET['tab'] == 'tools') : ?>
                <div class="swl-tools-section">
                    <h3>Export Content Blocks</h3>
                    <p>Download all your Behavioural Traps (X Blocks) and Story Blocks (S Blocks) into a single JSON file.</p>
                    <form action="<?php echo admin_url('admin-post.php'); ?>" method="post">
                        <?php wp_nonce_field('swl_export_nonce'); ?>
                        <input type="hidden" name="action" value="swl_export_blocks">
                        <?php submit_button('Export All Content Blocks', 'secondary'); ?>
                    </form>

                    <hr>

                    <h3>Import Content Blocks</h3>
                    <p>Upload a <code>.json</code> file generated by this plugin to restore or migrate your content blocks.</p>
                    <form action="<?php echo admin_url('admin-post.php'); ?>" method="post" enctype="multipart/form-data">
                        <?php wp_nonce_field('swl_import_nonce'); ?>
                        <input type="hidden" name="action" value="swl_import_blocks">
                        <p><input type="file" name="swl_import_file" accept=".json"></p>
                        <p>
                            <label>
                                <input type="checkbox" name="swl_import_overwrite" value="1"> 
                                Overwrite existing blocks if slugs match
                            </label>
                        </p>
                        <?php submit_button('Import blocks', 'primary'); ?>
                    </form>
                </div>
            <?php elseif ($_GET['tab'] == 'logs') : ?>
                <div class="swl-logs-section">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <h3>Email Activity Logs</h3>
                        <form action="<?php echo admin_url('admin-post.php'); ?>" method="post">
                            <?php wp_nonce_field('swl_clear_logs_nonce'); ?>
                            <input type="hidden" name="action" value="swl_clear_logs">
                            <?php submit_button('Clear Activity Logs', 'delete', 'submit', false); ?>
                        </form>
                    </div>
                    <p>Tracking last 50 email attempts (Direct Email and Kit Sync).</p>
                    
                    <table class="widefat fixed striped">
                        <thead>
                            <tr>
                                <th style="width: 20%;">Time</th>
                                <th style="width: 25%;">Recipient</th>
                                <th style="width: 15%;">Status</th>
                                <th>Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $logs = get_option('swl_audit_activity_logs', []);
                            if (empty($logs)) {
                                echo '<tr><td colspan="4">No logs recorded yet.</td></tr>';
                            } else {
                                foreach ($logs as $log) {
                                    $status_color = $log['status'] === 'Success' ? 'green' : 'red';
                                    echo '<tr>';
                                    echo '<td>' . esc_html($log['time']) . '</td>';
                                    echo '<td>' . esc_html($log['email']) . '</td>';
                                    echo '<td style="color:' . $status_color . '; font-weight:bold;">' . esc_html($log['status']) . '</td>';
                                    echo '<td>' . esc_html($log['message']) . '</td>';
                                    echo '</tr>';
                                }
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            <?php elseif ($_GET['tab'] == 'about') : ?>
                <div class="swl-about-section" style="background: #fff; border: 1px solid #ccc; padding: 30px; border-radius: 4px; max-width: 900px;">
                    <style>
                        .swl-readme-content h1 { font-size: 28px; border-bottom: 2px solid #eee; padding-bottom: 10px; margin-bottom: 20px; }
                        .swl-readme-content h2 { font-size: 22px; margin-top: 30px; color: #0073aa; }
                        .swl-readme-content h3 { font-size: 18px; margin-top: 25px; }
                        .swl-readme-content p { font-size: 15px; line-height: 1.6; }
                        .swl-readme-content blockquote { background: #f9f9f9; border-left: 4px solid #0073aa; padding: 15px; margin: 20px 0; }
                        .swl-readme-content code { background: #eee; padding: 2px 5px; border-radius: 3px; font-family: monospace; }
                        .swl-readme-content ul { list-style: disc; margin-left: 20px; }
                        .swl-readme-content li { margin-bottom: 10px; }
                        .swl-readme-content hr { border: none; border-top: 1px solid #eee; margin: 30px 0; }
                    </style>
                    <div class="swl-readme-content">
                        <?php
                        $readme_path = plugin_dir_path(__FILE__) . '../README.md';
                        if (file_exists($readme_path)) {
                            $content = file_get_contents($readme_path);
                            // Basic Markdown to HTML conversion
                            $content = wp_kses_post($content);
                            $content = preg_replace('/^# (.*)$/m', '<h1>$1</h1>', $content);
                            $content = preg_replace('/^## (.*)$/m', '<h2>$1</h2>', $content);
                            $content = preg_replace('/^### (.*)$/m', '<h3>$1</h3>', $content);
                            $content = preg_replace('/^---$/m', '<hr>', $content);
                            $content = preg_replace('/> \[!IMPORTANT\]\n> (.*)$/m', '<blockquote><strong>IMPORTANT:</strong> $1</blockquote>', $content);
                            $content = preg_replace('/\* (.*)$/m', '<li>$1</li>', $content);
                            $content = preg_replace('/^\d\. (.*)$/m', '<li>$1</li>', $content);
                            
                            echo wpautop($content);
                        } else {
                            echo '<p>Documentation not found.</p>';
                        }
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Condition Builder Modal/Overlay -->
    <div id="swl-condition-builder-overlay" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:99999;">
        <div class="swl-condition-modal" style="position:absolute; top:50%; left:50%; transform:translate(-50%, -50%); background:#fff; padding:25px; min-width:500px; max-width:800px; max-height: 90vh; display: flex; flex-direction: column; border-radius:5px; box-shadow:0 5px 15px rgba(0,0,0,0.3);">
            <h3>Block Visibility Conditions</h3>
            <p>Show this block only if the following rules match the form submission.</p>
            
            <div id="swl-condition-meta" style="margin-bottom:15px; display:flex; align-items:center; gap:10px; background:#f0f0f1; padding:10px; border-radius:3px; flex-shrink: 0;">
                <span>Match</span>
                <select id="swl-condition-relation" style="width:120px;">
                    <option value="all">All (AND)</option>
                    <option value="any">Any (OR)</option>
                </select>
                <span>of the following rules:</span>
            </div>
            
            <div id="swl-conditions-list" style="margin-bottom:20px; overflow-y: auto; flex-grow: 1; padding-right: 10px;">
                <!-- Conditions will be injected here -->
            </div>
            
            <div style="flex-shrink: 0;">            
                <button type="button" id="swl-add-condition-rule" class="button">Add Rule</button>
                
                <div style="margin-top:30px; display:flex; justify-content:flex-end; gap:10px;">
                    <button type="button" id="swl-cancel-conditions" class="button">Cancel</button>
                    <button type="button" id="swl-apply-conditions" class="button button-primary">Apply Conditions</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Rule Template -->
    <script type="text/template" id="swl-condition-rule-template">
        <div class="swl-condition-rule" style="display:flex; gap:10px; margin-bottom:10px; align-items:center;">
            <select class="swl-rule-field" style="flex:1;">
                <option value="">-- Select Field --</option>
            </select>
            <select class="swl-rule-operator" style="width:120px;">
                <option value="equals">Equals</option>
                <option value="not_equals">Does Not Equal</option>
                <option value="contains">Contains</option>
                <option value="is_empty">Is Empty</option>
                <option value="is_not_empty">Is Not Empty</option>
            </select>
            <div class="swl-rule-value-container" style="flex:1;">
                <input type="text" class="swl-rule-value regular-text" style="width:100%;">
            </div>
            <button type="button" class="swl-remove-rule" style="background:none; border:none; color:#a00; cursor:pointer;"><span class="dashicons dashicons-no-alt"></span></button>
        </div>
    </script>
    <?php
}

function swl_audit_register_settings() {
    register_setting('swl_audit_settings_group', 'swl_kit_consent_slug');
    register_setting('swl_audit_settings_group', 'swl_trigger_form');
    register_setting('swl_audit_settings_group', 'swl_report_layout');

    // Direct Email Settings
    register_setting('swl_audit_settings_group', 'swl_direct_email_enabled');
    register_setting('swl_audit_settings_group', 'swl_direct_email_subject');
    register_setting('swl_audit_settings_group', 'swl_direct_email_sender_name');
    register_setting('swl_audit_settings_group', 'swl_direct_email_sender_email');

    add_settings_section(
        'swl_general_settings_section',
        'General Integration Settings',
        null,
        'swl-audit-settings'
    );

    add_settings_field(
        'swl_trigger_form',
        'Trigger Form',
        function() {
            $val = get_option('swl_trigger_form');
            $forms = [];
            
            if (class_exists('Forminator_API')) {
                $forminator_forms = Forminator_API::get_forms();
                if (!empty($forminator_forms)) {
                    foreach ($forminator_forms as $f) {
                        $forms['forminator:' . $f->id] = '[Forminator] ' . $f->name;
                    }
                }
            }
            
            echo '<select name="swl_trigger_form" class="regular-text">';
            echo '<option value="">-- Select a Form --</option>';
            foreach ($forms as $id => $label) {
                echo '<option value="' . esc_attr($id) . '" ' . selected($val, $id, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select>';
            echo '<p class="description">Select the form that will trigger the Consistency Audit report generation. Reports will only be created for submissions from this specific form.</p>';
        },
        'swl-audit-settings',
        'swl_general_settings_section'
    );

    add_settings_section(
        'swl_kit_settings_section',
        'Kit (ConvertKit) API Credentials',
        null,
        'swl-audit-settings'
    );

    add_settings_field(
        'swl_kit_api_key',
        'API Key',
        function() {
            $val = get_option('swl_kit_api_key');
            echo '<input type="text" name="swl_kit_api_key" value="' . esc_attr($val) . '" class="regular-text">';
        },
        'swl-audit-settings',
        'swl_kit_settings_section'
    );

    add_settings_field(
        'swl_kit_api_secret',
        'API Secret',
        function() {
            $val = get_option('swl_kit_api_secret');
            echo '<input type="password" name="swl_kit_api_secret" value="' . esc_attr($val) . '" class="regular-text">';
        },
        'swl-audit-settings',
        'swl_kit_settings_section'
    );

    add_settings_field(
        'swl_kit_field_slug',
        'Kit Custom Field Slug',
        function() {
            $val = get_option('swl_kit_field_slug', 'consistency_report');
            echo '<input type="text" name="swl_kit_field_slug" value="' . esc_attr($val) . '" class="regular-text">';
            echo '<p class="description">The slug of the custom field in Kit where the report content will be saved (e.g., <code>consistency_report</code>).</p>';
        },
        'swl-audit-settings',
        'swl_kit_settings_section'
    );

    add_settings_field(
        'swl_kit_form_id',
        'Kit Form ID (Optional)',
        function() {
            $val = get_option('swl_kit_form_id');
            echo '<input type="text" name="swl_kit_form_id" value="' . esc_attr($val) . '" class="regular-text">';
            echo '<p class="description">If provided, users who are not yet in Kit will be automatically subscribed to this form. Find the ID in your Kit Form URLs.</p>';
        },
        'swl-audit-settings',
        'swl_kit_settings_section'
    );

    add_settings_field(
        'swl_kit_tag_id',
        'Kit Tag ID (Optional)',
        function() {
            $val = get_option('swl_kit_tag_id');
            echo '<input type="text" name="swl_kit_tag_id" value="' . esc_attr($val) . '" class="regular-text">';
            echo '<p class="description">If provided, the user will be tagged in Kit when the report is sent. Use this to trigger Visual Automations in Kit.</p>';
        },
        'swl-audit-settings',
        'swl_kit_settings_section'
    );

    add_settings_field(
        'swl_kit_consent_slug',
        'Kit Consent Field Slug (Optional)',
        function() {
            $val = get_option('swl_kit_consent_slug');
            echo '<input type="text" name="swl_kit_consent_slug" value="' . esc_attr($val) . '" class="regular-text">';
            echo '<p class="description">Mapping for the <code>consent-1</code> field. Example: <code>gdpr_consent</code>.</p>';
        },
        'swl-audit-settings',
        'swl_kit_settings_section'
    );

    // Direct Email Section
    add_settings_section(
        'swl_direct_email_section',
        'Direct Email Delivery (Recommended)',
        function() {
            echo '<p>Use this to send the report directly from WordPress. This is the most reliable way to ensure the user gets the content immediately without waiting for Kit confirmation emails.</p>';
        },
        'swl-audit-settings'
    );

    add_settings_field(
        'swl_direct_email_enabled',
        'Enable Direct Email',
        function() {
            $val = get_option('swl_direct_email_enabled');
            echo '<input type="checkbox" name="swl_direct_email_enabled" value="1" ' . checked(1, $val, false) . '> Send report directly from WordPress';
        },
        'swl-audit-settings',
        'swl_direct_email_section'
    );

    add_settings_field(
        'swl_direct_email_sender_name',
        'Sender Name',
        function() {
            $val = get_option('swl_direct_email_sender_name', get_bloginfo('name'));
            echo '<input type="text" name="swl_direct_email_sender_name" value="' . esc_attr($val) . '" class="regular-text">';
        },
        'swl-audit-settings',
        'swl_direct_email_section'
    );

    add_settings_field(
        'swl_direct_email_sender_email',
        'Sender Email Address',
        function() {
            $val = get_option('swl_direct_email_sender_email', get_bloginfo('admin_email'));
            echo '<input type="email" name="swl_direct_email_sender_email" value="' . esc_attr($val) . '" class="regular-text">';
            echo '<p class="description"><strong>Tip:</strong> Use <code>noreply@firmly50.com.au</code> to match Forminator\'s successful configuration.</p>';
        },
        'swl-audit-settings',
        'swl_direct_email_section'
    );

    add_settings_field(
        'swl_direct_email_subject',
        'Email Subject',
        function() {
            $val = get_option('swl_direct_email_subject', 'Your Consistency Audit Report');
            echo '<input type="text" name="swl_direct_email_subject" value="' . esc_attr($val) . '" class="regular-text">';
        },
        'swl-audit-settings',
        'swl_direct_email_section'
    );
}
add_action('admin_init', 'swl_audit_register_settings');
