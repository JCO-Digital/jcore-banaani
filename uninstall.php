<?php
/**
 * Removes everything the plugin stored when it is deleted.
 *
 * @package Jcore\Banaani
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Deletes the plugin's options and drafts on the current site.
 *
 * The backup meta on replaced images goes too, but not the files: the copies of
 * the originals may be the only ones left.
 *
 * Names are spelled out rather than read from the classes so this file stands
 * alone, as uninstall.php runs without the plugin loaded. Add every option,
 * transient, table and meta key the plugin creates.
 *
 * @return void
 */
function jcore_banaani_uninstall_site(): void {
	delete_option( 'jcore_banaani_settings' );
	delete_option( 'jcore_banaani_usage' );
	delete_post_meta_by_key( '_jcore_banaani_backup' );
	delete_post_meta_by_key( '_jcore_banaani_files' );
	wp_clear_scheduled_hook( 'jcore_banaani_cleanup' );

	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( WP_Filesystem() ) {
		global $wp_filesystem;
		$wp_filesystem->delete( wp_upload_dir( null, false )['basedir'] . '/jcore-banaani', true );
	}
}

if ( is_multisite() ) {
	$jcore_banaani_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $jcore_banaani_site_ids as $jcore_banaani_site_id ) {
		switch_to_blog( (int) $jcore_banaani_site_id );
		jcore_banaani_uninstall_site();
		restore_current_blog();
	}
} else {
	jcore_banaani_uninstall_site();
}
