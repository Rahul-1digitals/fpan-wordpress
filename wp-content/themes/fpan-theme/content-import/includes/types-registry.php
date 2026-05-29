<?php
/**
 * Theme-side registry for importable CPT presentation.
 *
 * Keys must match plugin content-types/{type}.php post_type values.
 * Used for asset loading and documentation; CPT registration stays in the plugin.
 *
 * @return array<string, array{meta_display: string[], css: string, template: string}>
 */
return [
	'bio' => [
		'meta_display' => [ 'position' ],
		'css'          => 'bio.css',
		'template'     => 'single-bio.html',
	],
];
