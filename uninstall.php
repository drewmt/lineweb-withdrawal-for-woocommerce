<?php
/**
 * Optional destructive uninstall routine.
 *
 * Receipt records are preserved by default. A site owner must explicitly define
 * LWFW_REMOVE_DATA_ON_UNINSTALL as true before uninstalling to remove them.
 *
 * @package LinewebWithdrawal
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! defined( 'LWFW_REMOVE_DATA_ON_UNINSTALL' ) || true !== LWFW_REMOVE_DATA_ON_UNINSTALL ) {
	return;
}

global $wpdb;

$lwfw_table_name = $wpdb->prefix . 'lwfw_withdrawals';

$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $lwfw_table_name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit destructive opt-in during uninstall; WordPress 6.2+ identifier placeholder.
delete_option( 'lwfw_schema_version' );
delete_option( 'lwfw_withdrawal_page_id' );
delete_option( 'lwfw_shortcode_version' );
