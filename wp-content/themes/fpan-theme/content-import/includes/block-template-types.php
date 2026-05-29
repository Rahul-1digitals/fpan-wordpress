<?php
/**
 * Site Editor labels for block templates (title + description in template list).
 *
 * @package FPAN_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'default_template_types',
	static function ( array $types ): array {
		$types['single-bio'] = array(
			'title'       => _x( 'Single Staff Bio', 'Template name', 'fpan-theme' ),
			'description' => __(
				'Displays an individual staff biography: navy hero with name and job title, plus block-based body content (photo, experience, and any additional sections).',
				'fpan-theme'
			),
		);

		return $types;
	}
);
