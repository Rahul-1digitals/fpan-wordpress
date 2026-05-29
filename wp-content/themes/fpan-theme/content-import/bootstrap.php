<?php
/**
 * Content import module bootstrap (portable; single require from functions.php).
 *
 * @package FPAN_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FPAN_CONTENT_IMPORT_PATH', get_template_directory() . '/content-import/' );
define( 'FPAN_CONTENT_IMPORT_URI', get_template_directory_uri() . '/content-import/' );

require FPAN_CONTENT_IMPORT_PATH . 'includes/template-tags.php';
require FPAN_CONTENT_IMPORT_PATH . 'includes/block-template-types.php';

/**
 * Admin notice when the companion plugin is inactive.
 */
function fpan_content_import_plugin_notice(): void {
	if ( class_exists( 'FPAN_Content_Type_Registry' ) ) {
		return;
	}

	echo '<div class="notice notice-warning"><p>';
	echo esc_html__(
		'FPAN Content Import theme module is active but the FPAN Content plugin is not. Activate wp-content/plugins/fpan-content for CPT registration and REST import.',
		'fpan-theme'
	);
	echo '</p></div>';
}
add_action( 'admin_notices', 'fpan_content_import_plugin_notice' );

/**
 * Enqueue content-import/assets/css/{post_type}.css on singular CPT views.
 */
function fpan_content_import_enqueue_styles(): void {
	if ( ! is_singular() ) {
		return;
	}

	$post_type = get_post_type();
	$types     = fpan_content_import_types();

	if ( ! is_string( $post_type ) || ! isset( $types[ $post_type ]['css'] ) ) {
		return;
	}

	$css_file = FPAN_CONTENT_IMPORT_PATH . 'assets/css/' . $types[ $post_type ]['css'];

	if ( ! is_readable( $css_file ) ) {
		return;
	}

	wp_enqueue_style(
		'fpan-content-import-' . $post_type,
		FPAN_CONTENT_IMPORT_URI . 'assets/css/' . $types[ $post_type ]['css'],
		array( 'fpan-theme-main', 'wp-block-library' ),
		(string) filemtime( $css_file )
	);
}
add_action( 'wp_enqueue_scripts', 'fpan_content_import_enqueue_styles', 100 );
