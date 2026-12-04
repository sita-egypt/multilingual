<?php
/**
 * Uninstall: remove data only when the user asked for it in Settings.
 *
 * @package MultiLingual
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$mlg_settings = get_option( 'mlg_settings', array() );

if ( ! empty( $mlg_settings['delete_on_uninstall'] ) ) {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mlg_translations" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mlg_strings" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_mlg\\_page\\_%' OR option_name LIKE '\\_transient\\_timeout\\_mlg\\_page\\_%'" );
	delete_option( 'mlg_settings' );
	delete_option( 'mlg_db_version' );
}
