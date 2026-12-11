<?php
/**
 * Removes plugin data on uninstall.
 *
 * @package Login_Attempt_Limiter
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove data for the current site.
 *
 * @return void
 */
function lalim_uninstall_site() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}lalim_attempts" );
	delete_option( 'lalim_settings' );
	delete_option( 'lalim_db_version' );
	wp_clear_scheduled_hook( 'lalim_purge_expired' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $lalim_site_id ) {
		switch_to_blog( $lalim_site_id );
		lalim_uninstall_site();
		restore_current_blog();
	}
} else {
	lalim_uninstall_site();
}
