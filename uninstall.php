<?php
/** Plugin data removal is opt-in; ordinary posts and their metadata are always retained. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
wp_clear_scheduled_hook( 'sce_tick' );
wp_clear_scheduled_hook( 'sce_manual_tick' );
wp_clear_scheduled_hook( 'sce_link_tick' );
// API credentials are never retained after uninstall.
delete_option( 'sce_api_key' );
delete_option( 'sce_anthropic_api_key' );
if ( ! get_option( 'sce_delete_on_uninstall' ) ) {
	return; }
global $wpdb;
foreach ( array( 'content_inventory', 'content_plan', 'generation_jobs', 'usage', 'logs', 'gsc_metrics' ) as $name ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'sce_' . $name ) );
}
foreach ( array( 'settings', 'profile', 'db_version', 'worker_lock', 'scan_cursor', 'scan_active', 'scan_complete', 'delete_on_uninstall', 'link_pending', 'index_version', 'runtime_blocked', 'voice' ) as $name ) {
	delete_option( 'sce_' . $name ); }
