<?php
defined( 'ABSPATH' ) || exit;

/** E-mail sending (through wp_mail, so any SMTP plugin applies) and the daily report content. */
class PSM_Email {

	/** @var string last wp_mail failure text */
	private static string $last_error = '';

	public static function hooks(): void {
		add_action( 'wp_ajax_psm_email_test', array( __CLASS__, 'ajax_test' ) );
		add_action( 'wp_ajax_psm_email_report_now', array( __CLASS__, 'ajax_report_now' ) );
	}

	public static function recipient(): string {
		$to = (string) PSM_Settings::get( 'shop_email' );
		return is_email( $to ) ? $to : '';
	}

	/**
	 * @param string[] $attachments absolute file paths
	 * @return array{ok:bool,message:string}
	 */
	public static function send( string $type, string $to, string $subject, string $html, array $attachments = array(), ?string $report_date = null ): array {
		global $wpdb;
		$s       = PSM_Settings::all();
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( is_email( $s['email_sender_address'] ) ) {
			$name      = trim( str_replace( array( '"', "\r", "\n", '<', '>' ), '', (string) $s['email_sender_name'] ) );
			$headers[] = 'From: ' . ( '' !== $name ? '"' . $name . '" ' : '' ) . '<' . $s['email_sender_address'] . '>';
		}

		self::$last_error = '';
		$catch            = static function ( $err ) {
			self::$last_error = is_wp_error( $err ) ? $err->get_error_message() : 'Unknown mail error';
		};
		add_action( 'wp_mail_failed', $catch );
		$ok = wp_mail( $to, $subject, $html, $headers, $attachments );
		remove_action( 'wp_mail_failed', $catch );

		$message = $ok ? 'Sent' : ( self::$last_error ?: 'wp_mail() returned false. Check your mail/SMTP setup.' );
		$wpdb->insert(
			PSM_Database::table( 'email_logs' ),
			array(
				'email_type'  => sanitize_key( $type ),
				'recipient'   => $to,
				'subject'     => mb_substr( $subject, 0, 250 ),
				'report_date' => $report_date,
				'status'      => $ok ? 'sent' : 'failed',
				'message'     => mb_substr( $message, 0, 500 ),
				'created_at'  => current_time( 'mysql' ),
			)
		);
		return array( 'ok' => (bool) $ok, 'message' => $message );
	}

	/* ---------- Daily report ---------- */

	/** Figures for one day (site time). */
	public static function daily_data( string $date ): array {
		global $wpdb;
		$t     = PSM_Database::table( 'stock_transactions' );
		$stats = PSM_Dashboard::stats();

		$day = $wpdb->get_row( $wpdb->prepare( "SELECT
			COALESCE(SUM(type='entry'),0) AS in_cnt, COALESCE(SUM(CASE WHEN type='entry' THEN quantity END),0) AS in_qty,
			COALESCE(SUM(type='release'),0) AS out_cnt, COALESCE(SUM(CASE WHEN type='release' THEN quantity END),0) AS out_qty,
			COALESCE(SUM(CASE WHEN type='release' AND release_type='sale' THEN total_amount END),0) AS sales
			FROM $t WHERE txn_date = %s AND type IN ('entry','release')", $date ) ); // phpcs:ignore WordPress.DB.PreparedSQL

		$by_user = static function ( string $type ) use ( $wpdb, $t, $date ) {
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT x.user_id AS uid, MAX(u.display_name) AS name, COUNT(*) AS cnt, SUM(x.quantity) AS qty, SUM(x.total_amount) AS amount
				FROM $t x LEFT JOIN {$wpdb->users} u ON u.ID = x.user_id WHERE x.type = %s AND x.txn_date = %s GROUP BY x.user_id ORDER BY cnt DESC", // phpcs:ignore WordPress.DB.PreparedSQL
				$type,
				$date
			), ARRAY_A );
			return array_map( static function ( $r ) {
				$r['name'] = PSM_Helpers::user_label( $r['uid'], (string) $r['name'] ); // "Name (Role)"
				return $r;
			}, (array) $rows );
		};

		return array(
			'shop'         => (string) PSM_Settings::get( 'shop_name' ),
			'date'         => $date,
			'products'     => (int) $stats['products'],
			'today_in'     => (float) $day->in_qty,
			'today_out'    => (float) $day->out_qty,
			'today_sales'  => (float) $day->sales,
			'transactions' => (int) $day->in_cnt + (int) $day->out_cnt,
			'low'          => (int) $stats['low'],
			'out'          => (int) $stats['out'],
			'users_in'     => $by_user( 'entry' ),
			'users_out'    => $by_user( 'release' ),
		);
	}

	/** Label => value pairs shown in the e-mail and the PDF summary. */
	public static function summary_pairs( array $d ): array {
		return array(
			__( 'Total products', 'product-stock-management' )      => (string) $d['products'],
			__( "Today's stock entry (qty)", 'product-stock-management' )   => PSM_Helpers::qty( $d['today_in'] ),
			__( "Today's stock release (qty)", 'product-stock-management' ) => PSM_Helpers::qty( $d['today_out'] ),
			__( "Today's total sales", 'product-stock-management' ) => PSM_Helpers::money( $d['today_sales'] ),
			__( 'Total transactions', 'product-stock-management' )  => (string) $d['transactions'],
			__( 'Low stock products', 'product-stock-management' )  => (string) $d['low'],
			__( 'Out of stock products', 'product-stock-management' ) => (string) $d['out'],
		);
	}

	public static function daily_html( array $d ): string {
		$e    = static fn( $v ) => esc_html( (string) $v );
		$row  = static fn( $a, $b ) => '<tr><td style="padding:6px 10px;border-bottom:1px solid #eee;">' . $a . '</td><td style="padding:6px 10px;border-bottom:1px solid #eee;text-align:right;font-weight:bold;">' . $b . '</td></tr>';
		$html = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:620px;margin:0 auto;color:#222;">';
		$html .= '<h2 style="margin:0 0 4px;">' . $e( $d['shop'] ) . '</h2><p style="margin:0 0 16px;color:#666;">' . $e( sprintf( __( 'Daily stock report — %s', 'product-stock-management' ), PSM_Helpers::date( $d['date'] ) ) ) . '</p>';
		$html .= '<table style="width:100%;border-collapse:collapse;border:1px solid #eee;">';
		foreach ( self::summary_pairs( $d ) as $k => $v ) {
			$html .= $row( $e( $k ), $e( $v ) );
		}
		$html .= '</table>';
		foreach ( array( 'users_in' => __( 'User-wise stock entry', 'product-stock-management' ), 'users_out' => __( 'User-wise stock release', 'product-stock-management' ) ) as $key => $title ) {
			$html .= '<h3 style="margin:20px 0 6px;font-size:15px;">' . $e( $title ) . '</h3>';
			if ( ! $d[ $key ] ) {
				$html .= '<p style="color:#888;margin:0;">' . $e( __( 'No activity.', 'product-stock-management' ) ) . '</p>';
				continue;
			}
			$html .= '<table style="width:100%;border-collapse:collapse;border:1px solid #eee;"><tr style="background:#f6f7fb;"><th style="padding:6px 10px;text-align:left;">' . $e( __( 'User', 'product-stock-management' ) ) . '</th><th style="padding:6px 10px;text-align:right;">' . $e( __( 'Transactions', 'product-stock-management' ) ) . '</th><th style="padding:6px 10px;text-align:right;">' . $e( __( 'Qty', 'product-stock-management' ) ) . '</th><th style="padding:6px 10px;text-align:right;">' . $e( __( 'Value', 'product-stock-management' ) ) . '</th></tr>';
			foreach ( $d[ $key ] as $u ) {
				$html .= '<tr><td style="padding:6px 10px;border-top:1px solid #eee;">' . $e( $u['name'] ) . '</td><td style="padding:6px 10px;border-top:1px solid #eee;text-align:right;">' . (int) $u['cnt'] . '</td><td style="padding:6px 10px;border-top:1px solid #eee;text-align:right;">' . $e( PSM_Helpers::qty( $u['qty'] ) ) . '</td><td style="padding:6px 10px;border-top:1px solid #eee;text-align:right;">' . $e( PSM_Helpers::money( $u['amount'] ) ) . '</td></tr>';
			}
			$html .= '</table>';
		}
		$html .= '<p style="margin-top:22px;color:#888;font-size:12px;">' . $e( __( 'The full report is attached as a PDF.', 'product-stock-management' ) ) . '</p></div>';
		return $html;
	}

	/** Build the PDF into a temp file named like the report. @return string|false path */
	public static function daily_pdf_file( array $d ) {
		$col = static fn( $k, $l, $t = 'text', $s = false ) => array( 'key' => $k, 'label' => $l, 'type' => $t, 'sum' => $s );
		$usr = static fn( $rows ) => array(
			'columns' => array( $col( 'name', 'User' ), $col( 'cnt', 'Transactions', 'int', true ), $col( 'qty', 'Qty', 'qty', true ), $col( 'amount', 'Value', 'money', true ) ),
			'rows'    => array_map( static fn( $r ) => array( 'name' => $r['name'], 'cnt' => (int) $r['cnt'], 'qty' => (float) $r['qty'], 'amount' => (float) $r['amount'] ), $rows ),
			'totals'  => array( 'cnt' => array_sum( array_column( $rows, 'cnt' ) ), 'qty' => array_sum( array_column( $rows, 'qty' ) ), 'amount' => array_sum( array_column( $rows, 'amount' ) ) ),
			'note'    => '',
		);
		$f = array( 'from' => $d['date'], 'to' => $d['date'], 'product' => '', 'category' => 0, 'user' => 0, 'type' => '', 'customer' => '', 'supplier' => '' );

		$blocks = array(
			array( 'title' => sprintf( 'Daily stock report — %s', PSM_Helpers::date( $d['date'] ) ), 'kv' => self::summary_pairs( $d ) ),
			array( 'title' => 'User-wise stock entry', 'result' => $usr( $d['users_in'] ) ),
			array( 'title' => 'User-wise stock release', 'result' => $usr( $d['users_out'] ) ),
			array( 'title' => 'Transactions of the day', 'result' => PSM_Reports::run( 'movement', $f, 500 ) ),
		);
		$pdf  = PSM_PDF::sections( array( 'shop' => $d['shop'], 'sub' => PSM_Helpers::date( $d['date'] ), 'footer' => 'Generated ' . PSM_Helpers::datetime( current_time( 'mysql' ) ) ), $blocks, false );
		$path = trailingslashit( get_temp_dir() ) . 'daily-stock-report-' . $d['date'] . '-' . wp_generate_password( 6, false ) . '.pdf';
		return false === file_put_contents( $path, $pdf ) ? false : $path; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/** @return array{ok:bool,message:string} */
	public static function send_daily_report( string $date, bool $is_test = false ): array {
		$to = self::recipient();
		if ( '' === $to ) {
			return array( 'ok' => false, 'message' => __( 'Set a valid shop e-mail address first.', 'product-stock-management' ) );
		}
		$d    = self::daily_data( $date );
		$file = self::daily_pdf_file( $d );
		$subj = trim( (string) PSM_Settings::get( 'email_subject' ) ) ?: 'Daily Stock Report';
		$subj = $subj . ' — ' . $d['shop'] . ' — ' . PSM_Helpers::date( $date ) . ( $is_test ? ' (test)' : '' );
		$res  = self::send( $is_test ? 'daily_report_test' : 'daily_report', $to, $subj, self::daily_html( $d ), $file ? array( $file ) : array(), $date );
		if ( $file ) {
			wp_delete_file( $file );
		}
		PSM_Audit_Log::log( 'email_report', sprintf( 'Daily report for %s %s (%s).', $date, $res['ok'] ? 'sent to ' . $to : 'FAILED', $is_test ? 'manual test' : 'scheduled' ) );
		return $res;
	}

	/* ---------- AJAX ---------- */

	public static function ajax_test(): void {
		PSM_Permissions::verify_ajax( 'psm_manage_email' );
		$to = self::recipient();
		if ( '' === $to ) {
			PSM_Helpers::json_error( __( 'Save a valid shop e-mail address first.', 'product-stock-management' ) );
		}
		$res = self::send( 'test', $to, __( 'Test e-mail', 'product-stock-management' ) . ' — ' . PSM_Settings::get( 'shop_name' ), '<p>' . esc_html__( 'This is a test e-mail from the Product Stock Management System. If you can read it, e-mail delivery works.', 'product-stock-management' ) . '</p>' );
		if ( ! $res['ok'] ) {
			PSM_Helpers::json_error( __( 'The test e-mail could not be sent.', 'product-stock-management' ), array( $res['message'] ) );
		}
		PSM_Helpers::json_success( array( 'message' => sprintf( __( 'Test e-mail sent to %s.', 'product-stock-management' ), $to ) ) );
	}

	public static function ajax_report_now(): void {
		PSM_Permissions::verify_ajax( 'psm_manage_email' );
		$res = self::send_daily_report( current_time( 'Y-m-d' ), true );
		if ( ! $res['ok'] ) {
			PSM_Helpers::json_error( __( 'The test report could not be sent.', 'product-stock-management' ), array( $res['message'] ) );
		}
		PSM_Helpers::json_success( array( 'message' => sprintf( __( 'Test report for today sent to %s.', 'product-stock-management' ), self::recipient() ) ) );
	}
}
