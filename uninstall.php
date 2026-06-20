<?php
/**
 * Fired when the plugin is uninstalled. Removes every option the plugin
 * created so no orphaned data is left behind.
 *
 * @package Esraw
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete all plugin data for the current site — but only if the user opted in
 * via the "Delete data on uninstall" checkbox in the plugin settings. By
 * default everything is kept, so an accidental uninstall loses nothing.
 *
 * The plugin classes are not loaded during uninstall (and require WooCommerce),
 * so the 'esraw' method id and option keys are hardcoded here — they mirror
 * Esraw_Shipping_Easy_Rate::METHOD_ID and ::CONFIG_REMOVE_DATA.
 */
function esraw_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'woocommerce_esraw_settings', array() );
	if ( ! is_array( $settings ) || ! isset( $settings['config_remove_data_on_uninstall'] ) || 'yes' !== $settings['config_remove_data_on_uninstall'] ) {
		return;
	}

	// Direct queries are unavoidable here: there is no WP API to delete options
	// by pattern, and caching is irrelevant during uninstall.

	// Condition rules: one 'esraw{instance_id}' option per method instance.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name REGEXP '^esraw[0-9]+$'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	// Instance settings ('woocommerce_esraw_{instance_id}_settings') and global settings.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'woocommerce\\_esraw\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	delete_option( 'woocommerce_esraw_settings' );
	delete_option( 'esraw_review_snooze_until' );
	delete_option( 'esraw_review_done' );
	delete_option( 'esraw_inline_delete_uses' );
	delete_option( 'esraw_usage_consent' );
	delete_option( 'esraw_notify_pending' );
	delete_option( 'esraw_notify_installed_sent' );
	delete_option( 'esraw_consent_snooze_until' );
	delete_option( 'esraw_consent_declines' );

	// Remove our method rows from WooCommerce zones, so zones don't keep a
	// broken "missing method" entry. The table may be gone if WooCommerce was
	// uninstalled first, hence the existence check.
	$table = $wpdb->prefix . 'woocommerce_shipping_zone_methods';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $table, array( 'method_id' => 'esraw' ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	wp_cache_flush();
}

if ( is_multisite() ) {
	$esraw_site_ids = get_sites( array( 'fields' => 'ids' ) );
	foreach ( $esraw_site_ids as $esraw_site_id ) {
		switch_to_blog( $esraw_site_id );
		esraw_uninstall_site();
		restore_current_blog();
	}
} else {
	esraw_uninstall_site();
}
