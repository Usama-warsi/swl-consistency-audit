<?php
/**
 * Plugin Name: SWL Consistency Audit
 * Description: Core logic for the Sustainable Weight Loss Consistency Audit system, including report assembly and Kit integration.
 * Version: 1.4
 * Author: FlyWebSolutions
 */

if (!defined('ABSPATH')) exit;

define('SWL_AUDIT_PATH', plugin_dir_path(__FILE__));
define('SWL_AUDIT_URL', plugin_dir_url(__FILE__));

// Include necessary files
require_once SWL_AUDIT_PATH . 'includes/post-types.php';
require_once SWL_AUDIT_PATH . 'includes/settings.php';
require_once SWL_AUDIT_PATH . 'includes/audit-engine.php';
require_once SWL_AUDIT_PATH . 'includes/import-export.php';

// Check for mandatory Forminator dependency
add_action('admin_notices', function() {
    if (!class_exists('Forminator_API')) {
        echo '<div class="notice notice-error"><p><strong>SWL Consistency Audit:</strong> This plugin requires the <strong>Forminator</strong> plugin to be installed and active.</p></div>';
    }
});
