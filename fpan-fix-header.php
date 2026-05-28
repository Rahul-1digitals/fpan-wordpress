<?php
/**
 * FPAN: Reset Header Template Part
 * Run once as admin at http://localhost/fpan/fpan-fix-header.php
 * DELETE THIS FILE after running.
 */
require_once __DIR__ . '/wp-load.php';

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'Access denied. Log in as admin first.' );
}

global $wpdb;

$deleted = [];
$errors  = [];

if ( isset( $_POST['fix'] ) && check_admin_referer( 'fpan_fix_header' ) ) {
	// Find all wp_template_part posts whose post_name contains "header"
	$rows = $wpdb->get_results(
		"SELECT ID, post_name, post_title
		 FROM {$wpdb->posts}
		 WHERE post_type = 'wp_template_part'
		   AND post_status != 'trash'
		   AND post_name LIKE '%header%'"
	);

	if ( empty( $rows ) ) {
		$errors[] = 'No header template part found in the database.';
	} else {
		foreach ( $rows as $row ) {
			$result = wp_delete_post( $row->ID, true );
			if ( $result ) {
				$deleted[] = "ID {$row->ID}: {$row->post_name}";
			} else {
				$errors[] = "Failed to delete ID {$row->ID}: {$row->post_name}";
			}
		}
	}
}

// List all template parts currently in DB for reference
$all_parts = $wpdb->get_results(
	"SELECT ID, post_name, post_title, LEFT(post_content, 200) AS preview
	 FROM {$wpdb->posts}
	 WHERE post_type = 'wp_template_part'
	   AND post_status != 'trash'
	 ORDER BY post_name"
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>FPAN Fix Header</title>
<style>
  body { font-family: -apple-system, sans-serif; max-width: 900px; margin: 2rem auto; padding: 0 1.5rem; }
  h2   { color: #0d2b55; }
  .ok  { color: green; font-weight: 600; }
  .err { color: red;   font-weight: 600; }
  table{ border-collapse: collapse; width: 100%; margin-top: 1.5rem; }
  td,th{ border: 1px solid #ccc; padding: 8px; text-align: left; vertical-align: top; }
  pre  { white-space: pre-wrap; font-size: 11px; margin: 0; }
  .btn { background: #0d2b55; color: #fff; padding: 0.75rem 1.5rem; border: none; border-radius: 6px; cursor: pointer; font-size: 1rem; }
</style>
</head>
<body>

<h2>FPAN: Reset Header Template to Theme File</h2>

<p>WordPress stores template-part edits in the database. When a DB copy exists it
overrides the theme file. This script deletes the DB copy so WordPress reads
<code>parts/header.html</code> directly from the theme.</p>

<?php if ( $deleted ) : ?>
  <p class="ok">✅ Deleted: <?php echo implode( ', ', array_map( 'esc_html', $deleted ) ); ?></p>
  <p class="ok">WordPress will now use <strong>parts/header.html</strong> from the theme. Reload the site to verify. Then delete this file.</p>
<?php endif; ?>

<?php if ( $errors ) : ?>
  <?php foreach ( $errors as $e ) : ?>
    <p class="err">⚠ <?php echo esc_html( $e ); ?></p>
  <?php endforeach; ?>
<?php endif; ?>

<form method="post">
  <?php wp_nonce_field( 'fpan_fix_header' ); ?>
  <input type="hidden" name="fix" value="1">
  <button type="submit" class="btn">Delete Header DB Override → Use Theme File</button>
</form>

<h3>All template parts in DB (<?php echo count( $all_parts ); ?> found):</h3>
<?php if ( $all_parts ) : ?>
<table>
  <tr><th>ID</th><th>post_name</th><th>Title</th><th>Content (first 200 chars)</th></tr>
  <?php foreach ( $all_parts as $p ) : ?>
  <tr>
    <td><?php echo (int) $p->ID; ?></td>
    <td><?php echo esc_html( $p->post_name ); ?></td>
    <td><?php echo esc_html( $p->post_title ); ?></td>
    <td><pre><?php echo esc_html( $p->preview ); ?></pre></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php else : ?>
  <p>No template parts in DB — theme files are already being used.</p>
<?php endif; ?>

</body>
</html>
