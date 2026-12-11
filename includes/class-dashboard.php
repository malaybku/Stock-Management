<?php
defined( 'ABSPATH' ) || exit;

class PSM_Dashboard {

	public static function hooks(): void {
		add_action( 'wp_ajax_psm_dashboard_charts', array( __CLASS__, 'ajax_charts' ) );
	}

	/** The 10 dashboard cards. Shop-wide figures. */
	public static function stats(): array {
		global $wpdb;
		$p     = PSM_Database::table( 'products' );
		$t     = PSM_Database::table( 'stock_transactions' );
		$today = current_time( 'Y-m-d' );
		$thr   = (float) PSM_Settings::get( 'low_stock_threshold', 10 );

		$prod = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total, COALESCE(SUM(current_stock),0) AS stock,
			COALESCE(SUM(status='active' AND current_stock<=0),0) AS out_cnt,
			COALESCE(SUM(status='active' AND current_stock>0 AND current_stock<=IF(min_stock>0,min_stock,%f)),0) AS low_cnt FROM $p", $thr ) ); // phpcs:ignore WordPress.DB.PreparedSQL

		$tx = $wpdb->get_row( $wpdb->prepare( "SELECT
			COALESCE(SUM(CASE WHEN type='entry' THEN quantity END),0) AS in_qty,
			COALESCE(SUM(type='entry'),0) AS in_cnt,
			COALESCE(SUM(CASE WHEN type='release' THEN quantity END),0) AS out_qty,
			COALESCE(SUM(type='release'),0) AS out_cnt,
			COALESCE(SUM(CASE WHEN type='entry' AND txn_date=%s THEN quantity END),0) AS today_in,
			COALESCE(SUM(CASE WHEN type='release' AND txn_date=%s THEN quantity END),0) AS today_out,
			COALESCE(SUM(CASE WHEN type='release' AND release_type='sale' AND txn_date=%s THEN total_amount END),0) AS today_sales,
			COALESCE(SUM(CASE WHEN type='release' AND release_type='sale' THEN total_amount END),0) AS sales
			FROM $t", $today, $today, $today ) ); // phpcs:ignore WordPress.DB.PreparedSQL

		return array(
			'products'    => (int) $prod->total,
			'stock'       => (float) $prod->stock,
			'in_qty'      => (float) $tx->in_qty,
			'in_cnt'      => (int) $tx->in_cnt,
			'out_qty'     => (float) $tx->out_qty,
			'out_cnt'     => (int) $tx->out_cnt,
			'today_in'    => (float) $tx->today_in,
			'today_out'   => (float) $tx->today_out,
			'today_sales' => (float) $tx->today_sales,
			'sales'       => (float) $tx->sales,
			'low'         => (int) $prod->low_cnt,
			'out'         => (int) $prod->out_cnt,
		);
	}

	public static function ajax_charts(): void {
		PSM_Permissions::verify_ajax( 'psm_view_dashboard' );
		global $wpdb;

		$t   = PSM_Database::table( 'stock_transactions' );
		$p   = PSM_Database::table( 'products' );
		$tz  = wp_timezone();
		$now = new DateTimeImmutable( 'now', $tz );
		$from_m = $now->modify( 'first day of this month' )->modify( '-11 months' );

		// One daily aggregate for the last 12 months feeds the daily, weekly and monthly charts.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT txn_date AS d,
				SUM(CASE WHEN type='entry' THEN quantity ELSE 0 END) AS ins,
				SUM(CASE WHEN type='release' THEN quantity ELSE 0 END) AS outs,
				SUM(CASE WHEN type='release' AND release_type='sale' THEN total_amount ELSE 0 END) AS sales
			FROM $t WHERE type IN ('entry','release') AND txn_date >= %s GROUP BY txn_date", // phpcs:ignore WordPress.DB.PreparedSQL
			$from_m->format( 'Y-m-d' )
		) );
		$by_day = array();
		foreach ( (array) $rows as $r ) {
			$by_day[ $r->d ] = array( (float) $r->ins, (float) $r->outs, (float) $r->sales );
		}

		// Daily: last 14 days.
		$daily = array( 'labels' => array(), 'in' => array(), 'out' => array() );
		for ( $i = 13; $i >= 0; $i-- ) {
			$d                = $now->modify( "-$i days" );
			$k                = $d->format( 'Y-m-d' );
			$daily['labels'][] = $d->format( 'd M' );
			$daily['in'][]     = $by_day[ $k ][0] ?? 0;
			$daily['out'][]    = $by_day[ $k ][1] ?? 0;
		}

		// Weekly: last 8 weeks (Monday start).
		$weekly = array( 'labels' => array(), 'in' => array(), 'out' => array() );
		$monday = $now->modify( 'monday this week' );
		for ( $w = 7; $w >= 0; $w-- ) {
			$start = $monday->modify( "-$w weeks" );
			$in    = 0;
			$out   = 0;
			for ( $d = 0; $d < 7; $d++ ) {
				$k    = $start->modify( "+$d days" )->format( 'Y-m-d' );
				$in  += $by_day[ $k ][0] ?? 0;
				$out += $by_day[ $k ][1] ?? 0;
			}
			$weekly['labels'][] = $start->format( 'd M' );
			$weekly['in'][]     = $in;
			$weekly['out'][]    = $out;
		}

		// Monthly: last 12 months, activity + sales.
		$monthly = array( 'labels' => array(), 'in' => array(), 'out' => array(), 'sales' => array() );
		$sums    = array();
		foreach ( $by_day as $k => $v ) {
			$m = substr( $k, 0, 7 );
			$sums[ $m ][0] = ( $sums[ $m ][0] ?? 0 ) + $v[0];
			$sums[ $m ][1] = ( $sums[ $m ][1] ?? 0 ) + $v[1];
			$sums[ $m ][2] = ( $sums[ $m ][2] ?? 0 ) + $v[2];
		}
		for ( $i = 0; $i < 12; $i++ ) {
			$m                    = $from_m->modify( "+$i months" );
			$k                    = $m->format( 'Y-m' );
			$monthly['labels'][]  = $m->format( 'M y' );
			$monthly['in'][]      = $sums[ $k ][0] ?? 0;
			$monthly['out'][]     = $sums[ $k ][1] ?? 0;
			$monthly['sales'][]   = round( $sums[ $k ][2] ?? 0, 2 );
		}

		// Product-wise stock distribution: top 8 + others.
		$top   = $wpdb->get_results( "SELECT name, current_stock FROM $p WHERE status='active' AND current_stock>0 ORDER BY current_stock DESC LIMIT 8" ); // phpcs:ignore WordPress.DB.PreparedSQL
		$other = (float) $wpdb->get_var( "SELECT COALESCE(SUM(current_stock),0) FROM $p WHERE status='active' AND current_stock>0" ) - array_sum( wp_list_pluck( (array) $top, 'current_stock' ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$dist  = array( 'labels' => array(), 'values' => array() );
		foreach ( (array) $top as $r ) {
			$dist['labels'][] = $r->name;
			$dist['values'][] = (float) $r->current_stock;
		}
		if ( $other > 0.0004 ) {
			$dist['labels'][] = __( 'Others', 'product-stock-management' );
			$dist['values'][] = round( $other, 3 );
		}

		// User-wise activity (last 30 days) — only for users allowed to see everyone.
		$users = null;
		if ( PSM_Permissions::can_team_reports() ) {
			$uparams = array( $now->modify( '-29 days' )->format( 'Y-m-d' ) );
			$clause  = PSM_Permissions::scope_clause( 't.user_id', $uparams );
			$u_rows  = $wpdb->get_results( $wpdb->prepare(
				"SELECT t.user_id AS uid, MAX(u.display_name) AS name,
					SUM(CASE WHEN t.type='entry' THEN t.quantity ELSE 0 END) AS ins,
					SUM(CASE WHEN t.type='release' THEN t.quantity ELSE 0 END) AS outs
				FROM $t t LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id
				WHERE t.type IN ('entry','release') AND t.txn_date >= %s" . ( $clause ? ' AND ' . $clause : '' ) . ' GROUP BY t.user_id ORDER BY (ins+outs) DESC LIMIT 10', // phpcs:ignore WordPress.DB.PreparedSQL
				$uparams
			) );
			$users = array( 'labels' => array(), 'in' => array(), 'out' => array() );
			foreach ( (array) $u_rows as $r ) {
				$users['labels'][] = PSM_Helpers::user_label( $r->uid, (string) $r->name );
				$users['in'][]     = (float) $r->ins;
				$users['out'][]    = (float) $r->outs;
			}
		}

		PSM_Helpers::json_success( compact( 'daily', 'weekly', 'monthly', 'dist', 'users' ) );
	}
}
