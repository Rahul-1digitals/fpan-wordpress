<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('enqueue_block_editor_assets', static function (): void {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;

    if (!$screen || 'bio' !== $screen->post_type) {
        return;
    }

    wp_enqueue_script(
        'fpan-bio-editor',
        FPAN_CONTENT_URL . 'assets/bio-editor.js',
        ['wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data'],
        '0.5.1',
        true
    );
});

add_filter('block_editor_settings_all', static function (array $settings, WP_Block_Editor_Context $context): array {
    $post = $context->post ?? null;

    if (!$post instanceof WP_Post || 'bio' !== $post->post_type) {
        return $settings;
    }

    $settings['templateLock'] = false;

    return $settings;
}, 10, 2);

/**
 * Block editor saves via REST; ensure position meta persists on classic saves too.
 */
add_action('save_post_bio', static function (int $post_id): void {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    if (wp_is_serving_rest_request()) {
        return;
    }

    if (!isset($_POST['fpan_bio_position'])) {
        return;
    }

    $position = sanitize_text_field(wp_unslash($_POST['fpan_bio_position']));
    update_post_meta($post_id, 'position', $position);
});
