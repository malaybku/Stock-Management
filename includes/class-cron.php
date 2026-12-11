<?php
defined( 'ABSPATH' ) || exit;

/**
 * Daily report scheduling on WP-Cron. One single event is always queued for the next run time
 * (computed in the site timezone); after it fires the next one is queued. Changing the time re-queues it.
 */
class PSM_Cron {

	const HOOK = 'psm_daily_report_event';

	public static function hooks(): void {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_scheduled' ) );
	}

	/** Next occurrence of HH:MM in the site timezone strictly after $now. */
	public static function next_run_ts( string $hhmm, ?int $now = null ): int {
		$now = $now ?? time();
		$tz  = wp_timezone();
		list( $h, $m ) = array_map( 'intval', explode( ':', $hhmm ) + array( 0, 0 ) );
		$d = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->setTime( $h, $m, 0 );
		if ( $d->getTimestamp() <= $now ) {
			$d = $d->modify( '+1 day' )->setTime( $h, $m, 0 ); // setTime again: stays correct across DST changes.
		}
		return $d->getTimestamp();
	}

	private static function enabled(): bool {
		return (bool) PSM_Settings::get( 'email_enabled' ) && (bool) PSM_Settings::get( 'daily_report_enabled' );
	}

	/** (Re)create the queued event from the current settings. */
	public static function schedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
		delete_option( 'psm_report_retry' );
		if ( ! self::enabled() ) {
			delete_option( 'psm_next_report_ts' );
			return;
		}
		$ts = self::next_run_ts( (string) PSM_Settings::get( 'daily_report_time', '20:00' ) );
		wp_schedule_single_event( $ts, self::HOOK );
		update_option( 'psm_next_report_ts', $ts, false );
	}

	public static function ensure_scheduled(): void {
		if ( self::enabled() && ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule();
		}
	}

	public static function run(): void {
		if ( ! self::enabled() ) {
			return;
		}
		$target = (int) get_option( 'psm_next_report_ts', time() );
		$date   = wp_date( 'Y-m-d', $target ); // a late-firing event still reports the day it was scheduled for.

		if ( get_option( 'psm_last_report_date' ) === $date ) { // already sent: never send twice.
			self::schedule();
			return;
		}
		if ( get_transient( 'psm_report_lock' ) ) { // another request is sending right now.
			return;
		}
		set_transient( 'psm_report_lock', 1, 10 * MINUTE_IN_SECONDS );
		$res = PSM_Email::send_daily_report( $date );
		delete_transient( 'psm_report_lock' );

		if ( $res['ok'] ) {
			update_option( 'psm_last_report_date', $date, false );
			update_option( 'psm_last_report_sent', time(), false );
			self::schedule();
			return;
		}
		// Failed: retry up to twice, 15 minutes apart, then wait for tomorrow.
		$tries = (int) get_option( 'psm_report_retry', 0 );
		if ( $tries < 2 ) {
			update_option( 'psm_report_retry', $tries + 1, false );
			wp_schedule_single_event( time() + 15 * MINUTE_IN_SECONDS, self::HOOK );
			return;
		}
		self::schedule();
	}

	/** Human readable next run, in the site timezone. */
	public static function next_label(): string {
		$ts = wp_next_scheduled( self::HOOK );
		if ( ! $ts || ! self::enabled() ) {
			return __( 'Not scheduled', 'product-stock-management' );
		}
		return wp_date( PSM_Settings::get( 'date_format', 'd-m-Y' ) . ' ' . PSM_Settings::get( 'time_format', 'h:i A' ), $ts );
	}

	public static function last_label(): string {
		$ts = (int) get_option( 'psm_last_report_sent', 0 );
		return $ts ? wp_date( PSM_Settings::get( 'date_format', 'd-m-Y' ) . ' ' . PSM_Settings::get( 'time_format', 'h:i A' ), $ts ) : __( 'Never', 'product-stock-management' );
	}
}
