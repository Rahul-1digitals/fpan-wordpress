<?php
/**
 * Backfill bio meta (position, external_id) from tools/wordpress-import-automation/data/manifest.csv
 *
 * Run from site root:
 *   php wp-content/themes/fpan-theme/content-import/scripts/sync-bio-meta-from-manifest.php
 */

define( 'WP_USE_THEMES', false );

$root = dirname( __DIR__, 5 );
if ( ! is_file( $root . '/wp-load.php' ) ) {
	fwrite( STDERR, "Could not find wp-load.php\n" );
	exit( 1 );
}

require $root . '/wp-load.php';

$manifest = $root . '/tools/wordpress-import-automation/data/manifest.csv';

if ( ! is_readable( $manifest ) ) {
	fwrite( STDERR, "Manifest not found: {$manifest}\n" );
	exit( 1 );
}

/**
 * @return array<string, string>
 */
function fpan_parse_fields_column( string $raw ): array {
	$parsed = array();
	foreach ( explode( '|', $raw ) as $part ) {
		$part = trim( $part );
		if ( '' === $part || ! str_contains( $part, '=' ) ) {
			continue;
		}
		list( $key, $value ) = explode( '=', $part, 2 );
		$parsed[ trim( $key ) ] = trim( $value );
	}
	return $parsed;
}

$handle = fopen( $manifest, 'r' );
$header = fgetcsv( $handle );
$updated = 0;

while ( ( $row = fgetcsv( $handle ) ) !== false ) {
	$data = array_combine( $header, $row );
	if ( ( $data['resource_type'] ?? '' ) !== 'bio' ) {
		continue;
	}

	$slug = trim( $data['slug'] ?? '' );
	if ( '' === $slug ) {
		continue;
	}

	$post = get_page_by_path( $slug, OBJECT, 'bio' );

	if ( ! $post ) {
		echo "skip (no post): {$slug}\n";
		continue;
	}

	$post_id = $post->ID;
	$fields  = fpan_parse_fields_column( $data['fields'] ?? '' );

	update_post_meta( $post_id, 'external_id', trim( $data['external_id'] ?? '' ) );

	if ( isset( $fields['position'] ) ) {
		update_post_meta( $post_id, 'position', $fields['position'] );
	}

	if ( isset( $fields['department'] ) ) {
		update_post_meta( $post_id, 'department', $fields['department'] );
	}

	echo "updated #{$post_id} {$slug} position=" . ( $fields['position'] ?? '' ) . "\n";
	++$updated;
}

fclose( $handle );
echo "Done. {$updated} bios updated.\n";
