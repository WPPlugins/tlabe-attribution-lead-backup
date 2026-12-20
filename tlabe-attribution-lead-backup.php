<?php
/**
 * Plugin Name:       Tlabe Attribution and Lead Backup
 * Plugin URI:        https://tlabe.com/attribution-lead-backup
 * Description:       First-party UTM, GCLID, and FBCLID form attribution without breaking GA4 sessions, plus local Lead Backup backup and failure alerts.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            TechGrid Labs
 * Author URI:        https://tlabe.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tlabe-attribution-lead-backup
 *
 * @package Tlabe_LeadVault
 */

defined( 'ABSPATH' ) || exit;

define( 'TLABE_LEADVAULT_VERSION', '1.1.0' );
define( 'TLABE_LEADVAULT_PLUGIN_FILE', __FILE__ );
define( 'TLABE_LEADVAULT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TLABE_LEADVAULT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'TLABE_LEADVAULT_DB_VERSION', '1.1.0' );
define( 'TLABE_LEADVAULT_OPTION_KEY', 'tlabe_leadvault_settings' );

require_once TLABE_LEADVAULT_PLUGIN_DIR . 'includes/class-tlabe-leadvault-vault.php';
require_once TLABE_LEADVAULT_PLUGIN_DIR . 'includes/class-tlabe-leadvault-attribution.php';
require_once TLABE_LEADVAULT_PLUGIN_DIR . 'includes/class-tlabe-leadvault-admin.php';

/**
 * Retrieve plugin settings merged with safe defaults.
 *
 * @return array<string, mixed>
 */
function tlabe_leadvault_get_settings() {
	$defaults = array(
		'cookie_retention_days' => 90,
		'vault_retention_days'  => 60,
		'gdpr_metadata_only'    => false,
		'exclude_logged_in'     => false,
		'alert_on_failures'     => false,
		'alert_webhook_url'     => '',
		'gads_conversion_name'  => 'Qualified Lead',
		'gads_currency'         => 'USD',
	);

	$saved = get_option( TLABE_LEADVAULT_OPTION_KEY, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}

	return wp_parse_args( $saved, $defaults );
}

/**
 * Plugin activation callback: creates/updates indexed custom table and schedules cron events.
 *
 * @return void
 */
function tlabe_leadvault_activate_plugin() {
	Tlabe_LeadVault_Vault::create_table();

	if ( ! wp_next_scheduled( 'tlabe_leadvault_daily_purge_event' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'tlabe_leadvault_daily_purge_event' );
	}

	update_option( 'tlabe_leadvault_db_version', TLABE_LEADVAULT_DB_VERSION );
}
register_activation_hook( __FILE__, 'tlabe_leadvault_activate_plugin' );

/**
 * Plugin deactivation callback: clears scheduled WP-Cron hooks.
 *
 * @return void
 */
function tlabe_leadvault_deactivate_plugin() {
	wp_clear_scheduled_hook( 'tlabe_leadvault_daily_purge_event' );
}
register_deactivation_hook( __FILE__, 'tlabe_leadvault_deactivate_plugin' );

/**
 * Declare WooCommerce High-Performance Order Storage (HPOS) compatibility.
 *
 * @return void
 */
function tlabe_leadvault_declare_wc_hpos_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'tlabe_leadvault_declare_wc_hpos_compatibility' );

/**
 * Ensure custom database schema stays up to date across plugin upgrades.
 *
 * @return void
 */
function tlabe_leadvault_maybe_upgrade_db() {
	if ( get_option( 'tlabe_leadvault_db_version' ) !== TLABE_LEADVAULT_DB_VERSION ) {
		Tlabe_LeadVault_Vault::create_table();
		update_option( 'tlabe_leadvault_db_version', TLABE_LEADVAULT_DB_VERSION );
	}
}

/**
 * Bootstrap plugin components on plugins_loaded.
 *
 * @return void
 */
function tlabe_leadvault_bootstrap() {
	tlabe_leadvault_maybe_upgrade_db();

	$vault = new Tlabe_LeadVault_Vault();
	$attr  = new Tlabe_LeadVault_Attribution( $vault );

	$vault->register_hooks();
	$attr->register_hooks();

	if ( is_admin() ) {
		$admin = new Tlabe_LeadVault_Admin( $vault );
		$admin->register_hooks();
	}
}
add_action( 'plugins_loaded', 'tlabe_leadvault_bootstrap' );
