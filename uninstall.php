<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$settings = get_option( 'psm_settings', array() );

// Data is preserved unless the Super Admin explicitly enabled cleanup in Shop Settings.
if ( empty( $settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'import_logs', 'otp_verifications', 'email_logs', 'audit_logs', 'stock_transactions', 'suppliers', 'customers', 'products', 'categories' ) as $table ) {
	$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}psm_{$table}`" ); // phpcs:ignore
}

foreach ( array( 'psm_settings', 'psm_db_version', 'psm_next_report_ts', 'psm_last_report_date', 'psm_last_report_sent', 'psm_report_retry' ) as $opt ) {
	delete_option( $opt );
}
delete_transient( 'psm_report_lock' );
wp_clear_scheduled_hook( 'psm_daily_report_event' );

// Temporary import files.
$psm_upload = wp_upload_dir();
$psm_dir    = trailingslashit( $psm_upload['basedir'] ) . 'psm-import/';
if ( is_dir( $psm_dir ) ) {
	foreach ( (array) glob( $psm_dir . '{,.}*', GLOB_BRACE ) as $psm_file ) {
		if ( is_file( $psm_file ) ) {
			wp_delete_file( $psm_file );
		}
	}
	@rmdir( $psm_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
}

remove_role( 'psm_super_admin' );
remove_role( 'psm_shop_keeper' );
