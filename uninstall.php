<?php
/**
 * Uninstall: removes plugin data only when the site owner asked for it.
 *
 * @package Cokama\SiteAssistant
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$cokama_sai_settings = get_option( 'cokama_sai_settings', array() );
$cokama_sai_remove   = is_array( $cokama_sai_settings ) && ! empty( $cokama_sai_settings['remove_on_uninstall'] );

if ( ! $cokama_sai_remove ) {
	return;
}

global $wpdb;

$cokama_sai_log     = $wpdb->prefix . 'cokama_sai_log';
$cokama_sai_reports = $wpdb->prefix . 'cokama_sai_reports';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall drops only this plugin's own tables.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $cokama_sai_log ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall drops only this plugin's own tables.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $cokama_sai_reports ) );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of this plugin's own options and caches.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( 'cokama_sai_' ) . '%',
		$wpdb->esc_like( '_transient_cokama_sai_' ) . '%'
	)
);
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of this plugin's own transients.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( '_transient_timeout_cokama_sai_' ) . '%'
	)
);
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of this plugin's own user meta.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->usermeta} WHERE meta_key IN (%s, %s)",
		'cokama_sai_disclaimer',
		'cokama_sai_pro_dismissed'
	)
);
