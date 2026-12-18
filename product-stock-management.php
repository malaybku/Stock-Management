<?php
/**
 * Plugin Name:       Product Stock Management System
 * Plugin URI:        https://malayphotography.in/
 * Description:       Complete inventory management: products, stock entry/release ledger, reports, invoices, labels, import/export, daily email reports and OTP-protected reset.
 * Version:           1.4.10
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Malay Karmakar
 * Text Domain:       product-stock-management
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'PSM_VERSION', '1.4.10' );
define( 'PSM_DB_VERSION', '1.1.0' );
define( 'PSM_FILE', __FILE__ );
define( 'PSM_PATH', plugin_dir_path( __FILE__ ) );
define( 'PSM_URL', plugin_dir_url( __FILE__ ) );
define( 'PSM_SLUG', 'product-stock-management' );

$psm_includes = array(
	'class-database', 'class-roles', 'class-permissions', 'class-settings',
	'class-audit-log', 'class-activator', 'class-deactivator',
	'class-helpers', 'class-transactions', 'class-products', 'class-categories', 'class-users', 'class-stock-entry', 'class-stock-release', 'class-dashboard', 'class-reports', 'class-pdf', 'class-exporter', 'class-print', 'class-import-export', 'class-email', 'class-cron', 'class-otp', 'class-reset', 'class-frontend',
);
foreach ( $psm_includes as $psm_file ) {
	require_once PSM_PATH . 'includes/' . $psm_file . '.php';
}
require_once PSM_PATH . 'admin/class-admin-menu.php';
require_once PSM_PATH . 'admin/class-admin-pages.php';

register_activation_hook( __FILE__, array( 'PSM_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'PSM_Deactivator', 'deactivate' ) );

final class PSM_Plugin {

	public static function init(): void {
		load_plugin_textdomain( 'product-stock-management', false, dirname( plugin_basename( PSM_FILE ) ) . '/languages' );

		// Upgrade path: re-run table creation when schema version changes.
		if ( get_option( 'psm_db_version' ) !== PSM_DB_VERSION ) {
			PSM_Database::create_tables();
			PSM_Roles::register();
			update_option( 'psm_db_version', PSM_DB_VERSION );
		}

		if ( is_admin() ) {
			( new PSM_Admin_Menu() )->hooks();
			( new PSM_Admin_Pages() )->hooks();
		}
		PSM_Frontend::hooks();
		PSM_Audit_Log::hooks();
		PSM_Products::hooks();
		PSM_Categories::hooks();
		PSM_Users::hooks();
		PSM_Stock_Entry::hooks();
		PSM_Stock_Release::hooks();
		PSM_Transactions::hooks();
		PSM_Dashboard::hooks();
		PSM_Reports::hooks();
		PSM_Exporter::hooks();
		PSM_Print::hooks();
		PSM_Import_Export::hooks();
		PSM_Settings::hooks();
		PSM_Email::hooks();
		PSM_Cron::hooks();
		PSM_Reset::hooks();
	}
}
add_action( 'plugins_loaded', array( 'PSM_Plugin', 'init' ) );
