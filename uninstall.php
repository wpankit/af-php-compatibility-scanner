<?php
/**
 * Removes everything the plugin stored.
 *
 * @package ApplyFilters_PHP_Upgrade_Readiness
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup of this plugin's own options.
$afpcs_options = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( 'afpcs_' ) . '%'
	)
);

foreach ( $afpcs_options as $afpcs_option ) {
	delete_option( $afpcs_option );
}

delete_transient( 'afpcs_lock' );
wp_clear_scheduled_hook( 'afpcs_background_scan' );
