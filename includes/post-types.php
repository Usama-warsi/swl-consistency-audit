<?php
/**
 * Register Custom Post Types for the Audit system.
 */

if (!defined('ABSPATH')) exit;

function swl_register_post_types() {
    // 1. Audit Reports
    register_post_type('audit_report', [
        'labels' => [
            'name'          => 'Audit Reports',
            'singular_name' => 'Audit Report',
            'add_new_item'  => 'Add New Report',
            'edit_item'     => 'Edit Report',
        ],
        'public'             => false,
        'publicly_queryable' => false,
        'show_ui'            => true,
        'show_in_menu'       => true,
        'query_var'          => false,
        'rewrite'            => false,
        'has_archive'        => false,
        'exclude_from_search' => true,
        'supports'           => ['title', 'editor', 'custom-fields'],
        'menu_icon'          => 'dashicons-clipboard',
        'show_in_rest'       => false, // Force Classic Editor if Gutenberg is on
    ]);

    // 2. Content Blocks (Reusable snippets)
    register_post_type('content_block', [
        'labels' => [
            'name'          => 'Content Blocks',
            'singular_name' => 'Content Block',
        ],
        'public'             => false,
        'publicly_queryable' => false,
        'show_ui'            => true,
        'show_in_menu'       => true,
        'query_var'          => false,
        'rewrite'            => false,
        'has_archive'        => false,
        'exclude_from_search' => true,
        'supports'           => ['title', 'editor'],
        'menu_icon'          => 'dashicons-layout',
        'show_in_rest'       => false,
    ]);
}
add_action('init', 'swl_register_post_types');

/**
 * Force Classic Editor for our CPTs.
 */
add_filter('use_block_editor_for_post_type', function($use_block_editor, $post_type) {
    if (in_array($post_type, ['audit_report', 'content_block'])) {
        return false;
    }
    return $use_block_editor;
}, 10, 2);
