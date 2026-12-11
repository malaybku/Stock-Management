<?php
defined( 'ABSPATH' ) || exit;

class PSM_Activator {

	public static function activate(): void {
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
			deactivate_plugins( plugin_basename( PSM_FILE ) );
			wp_die( esc_html__( 'Product Stock Management System requires PHP 8.1 or higher.', 'product-stock-management' ) );
		}
		PSM_Database::create_tables();
		PSM_Roles::register();

		if ( false === get_option( PSM_Settings::OPTION ) ) {
			add_option( PSM_Settings::OPTION, PSM_Settings::defaults(), '', false );
		}
		update_option( 'psm_db_version', PSM_DB_VERSION );
		PSM_Audit_Log::log( 'plugin_activated', 'Plugin activated (v' . PSM_VERSION . ').' );
	}
}
