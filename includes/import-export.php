<?php
if (!defined('ABSPATH')) exit;

/**
 * Handle Export and Import of Content Blocks
 */
class SWL_Audit_Import_Export {

    public function __construct() {
        add_action('admin_post_swl_export_blocks', [$this, 'handle_export']);
        add_action('admin_post_swl_import_blocks', [$this, 'handle_import']);
    }

    /**
     * Export all content blocks to a JSON file
     */
    public function handle_export() {
        if (!current_user_can('manage_options')) wp_die('Access Denied');
        check_admin_referer('swl_export_nonce');

        $blocks = get_posts([
            'post_type'      => 'content_block',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
        ]);

        $export_data = [];
        foreach ($blocks as $block) {
            $export_data[] = [
                'title'   => $block->post_title,
                'content' => $block->post_content,
                'slug'    => $block->post_name,
            ];
        }

        $filename = 'swl-content-blocks-' . date('Y-m-d') . '.json';
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename=' . $filename);
        header('Pragma: no-cache');
        header('Expires: 0');

        echo json_encode($export_data, JSON_PRETTY_PRINT);
        exit;
    }

    /**
     * Import content blocks from a JSON file
     */
    public function handle_import() {
        if (!current_user_can('manage_options')) wp_die('Access Denied');
        check_admin_referer('swl_import_nonce');

        if (empty($_FILES['swl_import_file']['tmp_name'])) {
            $this->redirect_with_message('import_error_no_file');
        }

        $file_content = file_get_contents($_FILES['swl_import_file']['tmp_name']);
        $data = json_decode($file_content, true);

        if (!$data || !is_array($data)) {
            $this->redirect_with_message('import_error_invalid_json');
        }

        $overwrite = isset($_POST['swl_import_overwrite']) && $_POST['swl_import_overwrite'] == '1';
        $count = 0;

        foreach ($data as $item) {
            if (empty($item['slug']) || empty($item['title'])) continue;

            $existing = get_posts([
                'post_type'   => 'content_block',
                'name'        => $item['slug'],
                'post_status' => 'any',
                'posts_per_page' => 1
            ]);

            if ($existing) {
                if ($overwrite) {
                    wp_update_post([
                        'ID'           => $existing[0]->ID,
                        'post_content' => $item['content'],
                        'post_title'   => $item['title'],
                    ]);
                    $count++;
                }
            } else {
                wp_insert_post([
                    'post_type'    => 'content_block',
                    'post_title'   => $item['title'],
                    'post_content' => $item['content'],
                    'post_name'    => $item['slug'],
                    'post_status'  => 'publish',
                ]);
                $count++;
            }
        }

        $this->redirect_with_message('import_success', $count);
    }

    private function redirect_with_message($msg, $count = 0) {
        wp_redirect(admin_url('admin.php?page=swl-audit-settings&swl_msg=' . $msg . '&count=' . $count));
        exit;
    }
}

new SWL_Audit_Import_Export();
