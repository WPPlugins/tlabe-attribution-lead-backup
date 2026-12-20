<?php
/**
 * Uninstall routine for Tlabe Attribution and Lead Backup.
 *
 * Removes plugin options, scheduled hooks, and the dedicated custom database table
 * when the plugin is deleted via wp-admin.
 *
 * @package Tlabe_LeadVault
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$tlabe_leadvault_table = $wpdb->prefix . 'tlabe_leadvault_entries';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $tlabe_leadvault_table ) );

delete_option( 'tlabe_leadvault_settings' );
delete_option( 'tlabe_leadvault_db_version' );
delete_option( 'tlabe_leadvault_last_health_check' );

wp_clear_scheduled_hook( 'tlabe_leadvault_daily_purge_event' );
