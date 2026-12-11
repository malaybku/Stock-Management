<?php
defined( 'ABSPATH' ) || exit;

/** Deactivation never deletes inventory data, roles or settings. */
class PSM_Deactivator {

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'psm_daily_report_event' );
		wp_clear_scheduled_hook( 'psm_cleanup_otp_event' );
	}
}
