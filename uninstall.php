<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Removes the plugin's settings and caches only. Orders, customers, cancellation requests and
 * privacy request records belong to the store and are left in place.
 *
 * @package Eshkolit
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->esc_like( 'eshkolit_' ) . '%',
		$wpdb->esc_like( '_transient_eshkolit_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_eshkolit_' ) . '%'
	)
);
// phpcs:enable

wp_clear_scheduled_hook( 'eshkolit_mgr_expire' );
