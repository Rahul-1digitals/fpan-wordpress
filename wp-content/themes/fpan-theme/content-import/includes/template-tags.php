<?php
/**
 * Template tags for importable CPTs (classic PHP templates or patterns).
 *
 * @package FPAN_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return array<string, array{meta_display: string[], css: string, template: string}>
 */
function fpan_content_import_types(): array {
	static $types = null;

	if ( null === $types ) {
		$types = require dirname( __DIR__ ) . '/includes/types-registry.php';
	}

	return apply_filters( 'fpan_content_import_types', $types );
}

/**
 * Position meta for the current (or given) bio post.
 */
function fpan_bio_get_position( int $post_id = 0 ): string {
	if ( $post_id <= 0 ) {
		$post_id = (int) get_queried_object_id();
	}

	if ( $post_id <= 0 ) {
		return '';
	}

	return (string) get_post_meta( $post_id, 'position', true );
}

/**
 * Renders bio position in the hero (works for draft + published).
 *
 * @return string
 */
function fpan_bio_position_shortcode(): string {
	if ( ! is_singular( 'bio' ) ) {
		return '';
	}

	$position = fpan_bio_get_position();

	if ( '' === $position ) {
		return '';
	}

	return sprintf(
		'<p class="bio-hero__role has-white-color has-text-color">%s</p>',
		esc_html( $position )
	);
}

add_shortcode( 'fpan_bio_position', 'fpan_bio_position_shortcode' );
