<?php
/**
 * Uninstall: keeps all data (the consent log is legal proof) unless the site owner chose
 * "Remove all CookieSure data when the plugin is deleted" in Settings.
 *
 * @package CookieSure
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'cookiesure_fonts_download', 'cookiesure_thumbs_download', 'cookiesure_daily' ) as $cookiesure_hook ) {
	wp_clear_scheduled_hook( $cookiesure_hook );
}

$cookiesure_settings = get_option( 'cookiesure_settings', array() );
if ( empty( $cookiesure_settings['remove_on_uninstall'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'log', 'stats', 'seen', 'dims' ) as $cookiesure_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'cookiesure_' . $cookiesure_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- own tables, uninstall only.
}

foreach ( array( 'cookiesure_settings', 'cookiesure_scan', 'cookiesure_scan_marks', 'cookiesure_db_error', 'cookiesure_fonts', 'cookiesure_fonts_pending', 'cookiesure_thumbs_pending', 'cookiesure_embeds_held', 'cookiesure_db_version', 'cookiesure_stats_salt' ) as $cookiesure_option ) {
	delete_option( $cookiesure_option );
}

$cookiesure_uploads = wp_upload_dir( null, false );
if ( ! empty( $cookiesure_uploads['basedir'] ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( WP_Filesystem() ) {
		global $wp_filesystem;
		$wp_filesystem->delete( trailingslashit( $cookiesure_uploads['basedir'] ) . 'cookiesure', true );
	}
}
