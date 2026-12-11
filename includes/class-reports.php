<?php
defined( 'ABSPATH' ) || exit;

/**
 * The 14 reports. Every figure is computed from the products table and the stock ledger.
 * Ledger-based reports are limited to the user's own transactions unless they hold psm_view_all_users.
 */
class PSM_Reports {

	public static function hooks(): void {
		add_action( 'admin_post_psm_report_export', array( __CLASS__, 'download' ) );
	}

	/** key => [label, default range, needs_all_users, filters used] */
	public static function catalog(): array {
		$d = array( 'date', 'product', 'category', 'user', 'customer', 'supplier' );
		return array(
			'daily_entry'   => array( __( 'Daily Stock Entry Report', 'product-stock-management' ), 'today', false, array( 'date', 'product', 'category', 'user', 'supplier' ) ),
			'daily_release' => array( __( 'Daily Stock Release Report', 'product-stock-management' ), 'today', false, array( 'date', 'product', 'category', 'user', 'customer' ) ),
			'daily_sales'   => array( __( 'Daily Sales Report', 'product-stock-management' ), 'today', false, array( 'date', 'product', 'category', 'user', 'customer' ) ),
			'weekly'        => array( __( 'Weekly Stock Report', 'product-stock-management' ), 'week', false, array( 'date', 'product', 'category' ) ),
			'monthly'       => array( __( 'Monthly Stock Report', 'product-stock-management' ), 'month', false, array( 'date', 'product', 'category' ) ),
			'yearly'        => array( __( 'Yearly Stock Report', 'product-stock-management' ), 'year', false, array( 'date', 'product', 'category' ) ),
			'product_wise'  => array( __( 'Product-wise Stock Report', 'product-stock-management' ), 'none', false, array( 'date', 'product', 'category' ) ),
			'low_stock'     => array( __( 'Low Stock Report', 'product-stock-management' ), 'none', false, array( 'product', 'category' ) ),
			'out_of_stock'  => array( __( 'Out of Stock Report', 'product-stock-management' ), 'none', false, array( 'product', 'category' ) ),
			'user_wise'     => array( __( 'User-wise Activity Report', 'product-stock-management' ), 'month', true, array( 'date', 'product', 'category', 'user' ) ),
			'purchase'      => array( __( 'Purchase Report', 'product-stock-management' ), 'month', false, array( 'date', 'product', 'category', 'user', 'supplier' ) ),
			'sales'         => array( __( 'Sales Report', 'product-stock-management' ), 'month', false, array( 'date', 'product', 'category', 'user', 'customer' ) ),
			'movement'      => array( __( 'Stock Movement Report', 'product-stock-management' ), 'month', false, $d + array( 6 => 'type' ) ),
			'profit'        => array( __( 'Profit Summary Report', 'product-stock-management' ), 'month', true, array( 'date', 'product', 'category' ) ),
		);
	}

	public static function available(): array {
		return array_filter(
			self::catalog(),
			static fn( $r ) => ! $r[2] || PSM_Permissions::can_team_reports()
		);
	}

	public static function default_range( string $mode ): array {
		$today = current_time( 'Y-m-d' );
		switch ( $mode ) {
			case 'today':
				return array( $today, $today );
			case 'week':
				return array( wp_date( 'Y-m-d', time() - 6 * DAY_IN_SECONDS ), $today ); // real timestamp: wp_date() applies the site timezone itself.
			case 'month':
				return array( wp_date( 'Y-m-01' ), $today );
			case 'year':
				return array( wp_date( 'Y-01-01' ), $today );
		}
		return array( '', '' );
	}

	public static function filters( array $src, string $key ): array {
		$cat = self::catalog()[ $key ];
		list( $df, $dt ) = self::default_range( $cat[1] );
		$g = static fn( $k ) => isset( $src[ $k ] ) ? sanitize_text_field( wp_unslash( $src[ $k ] ) ) : '';

		$from = $g( 'from' );
		$to   = $g( 'to' );
		$f    = array(
			'from'     => PSM_Helpers::valid_date( $from ) ? $from : ( isset( $src['from'] ) ? '' : $df ),
			'to'       => PSM_Helpers::valid_date( $to ) ? $to : ( isset( $src['to'] ) ? '' : $dt ),
			'product'  => mb_substr( $g( 'product' ), 0, 100 ),
			'category' => absint( $g( 'category' ) ),
			'user'     => absint( $g( 'user' ) ),
			'type'     => in_array( $g( 'type' ), array( 'entry', 'release', 'opening' ), true ) ? $g( 'type' ) : '',
			'customer' => mb_substr( $g( 'customer' ), 0, 100 ),
			'supplier' => mb_substr( $g( 'supplier' ), 0, 100 ),
		);
		if ( $f['from'] && $f['to'] && $f['from'] > $f['to'] ) {
			list( $f['from'], $f['to'] ) = array( $f['to'], $f['from'] );
		}
		// Visibility: null = everyone; otherwise only the user's own records (+ their team for a Manager).
		$f['scope'] = PSM_Permissions::scope_user_ids();
		if ( null !== $f['scope'] && $f['user'] && ! in_array( $f['user'], $f['scope'], true ) ) {
			$f['user'] = 0;
		}
		return $f;
	}

	/* ---------- Query helpers ---------- */

	private static function ledger_from(): string {
		global $wpdb;
		return PSM_Database::table( 'stock_transactions' ) . ' t JOIN ' . PSM_Database::table( 'products' ) . ' p ON p.id = t.product_id'
			. " LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id"
			. ' LEFT JOIN ' . PSM_Database::table( 'customers' ) . ' c ON c.id = t.customer_id'
			. ' LEFT JOIN ' . PSM_Database::table( 'suppliers' ) . ' s ON s.id = t.supplier_id';
	}

	/** Shared WHERE for ledger reports. */
	private static function ledger_where( array $f, string $base, array &$params ): string {
		global $wpdb;
		$w = array( $base );
		if ( $f['from'] ) {
			$w[]      = 't.txn_date >= %s';
			$params[] = $f['from'];
		}
		if ( $f['to'] ) {
			$w[]      = 't.txn_date <= %s';
			$params[] = $f['to'];
		}
		if ( $f['product'] ) {
			$like     = '%' . $wpdb->esc_like( $f['product'] ) . '%';
			$w[]      = '(p.name LIKE %s OR p.sku LIKE %s)';
			array_push( $params, $like, $like );
		}
		if ( $f['category'] ) {
			$w[]      = 'p.category_id = %d';
			$params[] = $f['category'];
		}
		if ( $f['user'] ) {
			$w[]      = 't.user_id = %d';
			$params[] = $f['user'];
		}
		if ( isset( $f['scope'] ) && is_array( $f['scope'] ) ) {
			$ids = $f['scope'] ?: array( 0 );
			$w[] = 't.user_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
			foreach ( $ids as $id ) {
				$params[] = (int) $id;
			}
		}
		if ( $f['customer'] ) {
			$w[]      = 'c.name LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $f['customer'] ) . '%';
		}
		if ( $f['supplier'] ) {
			$w[]      = 's.name LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $f['supplier'] ) . '%';
		}
		return implode( ' AND ', $w );
	}

	private static function q( string $sql, array $params ): array {
		global $wpdb;
		$res = $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $res ?: array();
	}

	private static function col( string $key, string $label, string $type = 'text', bool $sum = false ): array {
		return array( 'key' => $key, 'label' => $label, 'type' => $type, 'sum' => $sum );
	}

	/* ---------- Runner ---------- */

	/** @return array{title:string,columns:array,rows:array,totals:array,note:string,truncated:bool} */
	public static function run( string $key, array $f, int $limit = 2000 ): array {
		$cat = self::catalog()[ $key ] ?? null;
		if ( ! $cat || ( $cat[2] && ! PSM_Permissions::can_team_reports() ) ) {
			return array( 'title' => '', 'columns' => array(), 'rows' => array(), 'totals' => array(), 'note' => '', 'truncated' => false );
		}
		$out = array( 'title' => $cat[0], 'columns' => array(), 'rows' => array(), 'totals' => array(), 'note' => '', 'truncated' => false );

		switch ( $key ) {
			case 'daily_entry':
			case 'daily_release':
			case 'daily_sales':
			case 'movement':
				$out = array_merge( $out, self::ledger_list( $key, $f, $limit ) );
				break;
			case 'weekly':
			case 'monthly':
			case 'yearly':
				$out = array_merge( $out, self::period_summary( $f, $limit ) );
				break;
			case 'product_wise':
				$out = array_merge( $out, self::product_wise( $f, $limit ) );
				break;
			case 'low_stock':
			case 'out_of_stock':
				$out = array_merge( $out, self::stock_alert( 'low_stock' === $key, $f, $limit ) );
				break;
			case 'user_wise':
				$out = array_merge( $out, self::user_wise( $f, $limit ) );
				break;
			case 'purchase':
			case 'sales':
			case 'profit':
				$out = array_merge( $out, self::grouped( $key, $f, $limit ) );
				break;
		}
		if ( count( $out['rows'] ) > $limit ) {
			$out['rows']      = array_slice( $out['rows'], 0, $limit );
			$out['truncated'] = true;
		}
		// Column totals.
		foreach ( $out['columns'] as $c ) {
			if ( $c['sum'] ) {
				$out['totals'][ $c['key'] ] = array_sum( array_map( static fn( $r ) => (float) ( $r[ $c['key'] ] ?? 0 ), $out['rows'] ) );
			}
		}
		return $out;
	}

	private static function ledger_list( string $key, array $f, int $limit ): array {
		$params = array();
		$base   = array(
			'daily_entry'   => "t.type = 'entry'",
			'daily_release' => "t.type = 'release'",
			'daily_sales'   => "t.type = 'release' AND t.release_type = 'sale'",
			'movement'      => $f['type'] ? 't.type = %s' : "t.type IN ('opening','entry','release','adjustment')",
		)[ $key ];
		if ( 'movement' === $key && $f['type'] ) {
			$params[] = $f['type'];
		}
		$where = self::ledger_where( $f, $base, $params );
		$sql   = 'SELECT t.txn_date, t.created_at, t.transaction_id, t.type, p.name AS product_name, p.sku, t.quantity, t.previous_stock, t.updated_stock,
			t.unit_price, t.total_amount, t.release_type, t.invoice_no, t.reference_no, t.payment_method, t.notes,
			s.name AS supplier, c.name AS customer, u.display_name AS user_name, t.user_id
			FROM ' . self::ledger_from() . " WHERE $where ORDER BY t.id DESC LIMIT " . (int) ( $limit + 1 ); // phpcs:ignore WordPress.DB.PreparedSQL
		$rows = array_map( static function ( $r ) {
			$a                 = (array) $r;
			$a['release_type'] = PSM_Helpers::release_types()[ $r->release_type ] ?? (string) $r->release_type;
			$a['payment_method'] = PSM_Helpers::payment_methods()[ $r->payment_method ] ?? (string) $r->payment_method;
			$a['type']         = ucfirst( (string) $r->type );
			$a['user_name']    = PSM_Helpers::user_label( $r->user_id, (string) $r->user_name );
			return $a;
		}, self::q( $sql, $params ) );

		$cols = array(
			'daily_entry'   => array(
				self::col( 'txn_date', __( 'Date', 'product-stock-management' ), 'date' ), self::col( 'transaction_id', __( 'Transaction', 'product-stock-management' ) ),
				self::col( 'product_name', __( 'Product', 'product-stock-management' ) ), self::col( 'sku', 'SKU' ),
				self::col( 'quantity', __( 'Qty', 'product-stock-management' ), 'qty', true ), self::col( 'unit_price', __( 'Purchase price', 'product-stock-management' ), 'money' ),
				self::col( 'total_amount', __( 'Total', 'product-stock-management' ), 'money', true ), self::col( 'supplier', __( 'Supplier', 'product-stock-management' ) ),
				self::col( 'reference_no', __( 'Reference', 'product-stock-management' ) ), self::col( 'user_name', __( 'User', 'product-stock-management' ) ),
			),
			'daily_release' => array(
				self::col( 'txn_date', __( 'Date', 'product-stock-management' ), 'date' ), self::col( 'transaction_id', __( 'Transaction', 'product-stock-management' ) ),
				self::col( 'product_name', __( 'Product', 'product-stock-management' ) ), self::col( 'sku', 'SKU' ),
				self::col( 'quantity', __( 'Qty', 'product-stock-management' ), 'qty', true ), self::col( 'unit_price', __( 'Price', 'product-stock-management' ), 'money' ),
				self::col( 'total_amount', __( 'Total', 'product-stock-management' ), 'money', true ), self::col( 'release_type', __( 'Type', 'product-stock-management' ) ),
				self::col( 'invoice_no', __( 'Invoice', 'product-stock-management' ) ), self::col( 'customer', __( 'Customer', 'product-stock-management' ) ), self::col( 'user_name', __( 'User', 'product-stock-management' ) ),
			),
			'daily_sales'   => array(
				self::col( 'txn_date', __( 'Date', 'product-stock-management' ), 'date' ), self::col( 'invoice_no', __( 'Invoice', 'product-stock-management' ) ),
				self::col( 'product_name', __( 'Product', 'product-stock-management' ) ), self::col( 'sku', 'SKU' ),
				self::col( 'quantity', __( 'Qty', 'product-stock-management' ), 'qty', true ), self::col( 'unit_price', __( 'Price', 'product-stock-management' ), 'money' ),
				self::col( 'total_amount', __( 'Total', 'product-stock-management' ), 'money', true ), self::col( 'customer', __( 'Customer', 'product-stock-management' ) ),
				self::col( 'payment_method', __( 'Payment', 'product-stock-management' ) ), self::col( 'user_name', __( 'User', 'product-stock-management' ) ),
			),
			'movement'      => array(
				self::col( 'created_at', __( 'Date & time', 'product-stock-management' ), 'datetime' ), self::col( 'transaction_id', __( 'Transaction', 'product-stock-management' ) ),
				self::col( 'type', __( 'Type', 'product-stock-management' ) ), self::col( 'product_name', __( 'Product', 'product-stock-management' ) ), self::col( 'sku', 'SKU' ),
				self::col( 'quantity', __( 'Qty', 'product-stock-management' ), 'qty' ), self::col( 'previous_stock', __( 'Previous', 'product-stock-management' ), 'qty' ),
				self::col( 'updated_stock', __( 'Updated', 'product-stock-management' ), 'qty' ), self::col( 'user_name', __( 'User', 'product-stock-management' ) ), self::col( 'notes', __( 'Notes', 'product-stock-management' ) ),
			),
		);
		return array( 'columns' => $cols[ $key ], 'rows' => $rows );
	}

	/** Opening / stock in / stock out / closing per product for the period (ledger based). */
	private static function summary_rows( array $f ): array {
		global $wpdb;
		$p  = PSM_Database::table( 'products' );
		$t  = PSM_Database::table( 'stock_transactions' );
		$c  = PSM_Database::table( 'categories' );
		$from = $f['from'] ?: '1970-01-01';
		$to   = $f['to'] ?: current_time( 'Y-m-d' );

		$params = array( $from, $from, $from, $to );
		$w      = array( '1=1' );
		if ( $f['product'] ) {
			$like = '%' . $wpdb->esc_like( $f['product'] ) . '%';
			$w[]  = '(p.name LIKE %s OR p.sku LIKE %s)';
			array_push( $params, $like, $like );
		}
		if ( $f['category'] ) {
			$w[]      = 'p.category_id = %d';
			$params[] = $f['category'];
		}
		$sql = "SELECT p.id, p.name, p.sku, p.unit, p.current_stock, p.min_stock, p.purchase_price, p.selling_price, MAX(cat.name) AS category,
			COALESCE(SUM(CASE WHEN t.txn_date < %s THEN IF(t.type='release', -t.quantity, t.quantity) ELSE 0 END),0) AS opening,
			COALESCE(SUM(CASE WHEN t.txn_date >= %s AND t.type <> 'release' THEN t.quantity ELSE 0 END),0) AS ins,
			COALESCE(SUM(CASE WHEN t.txn_date >= %s AND t.type = 'release' THEN t.quantity ELSE 0 END),0) AS outs
			FROM $p p LEFT JOIN $c cat ON cat.id = p.category_id LEFT JOIN $t t ON t.product_id = p.id AND t.txn_date <= %s
			WHERE " . implode( ' AND ', $w ) . ' GROUP BY p.id ORDER BY p.name ASC'; // phpcs:ignore WordPress.DB.PreparedSQL
		return self::q( $sql, $params );
	}

	private static function period_summary( array $f, int $limit ): array {
		$rows = array();
		foreach ( self::summary_rows( $f ) as $r ) {
			$closing = round( (float) $r->opening + (float) $r->ins - (float) $r->outs, 3 );
			$rows[]  = array(
				'name' => $r->name, 'sku' => $r->sku, 'category' => (string) $r->category, 'unit' => $r->unit,
				'opening' => (float) $r->opening, 'ins' => (float) $r->ins, 'outs' => (float) $r->outs, 'closing' => $closing,
				'value' => round( $closing * (float) $r->purchase_price, 2 ),
			);
		}
		return array(
			'rows'    => $rows,
			'note'    => __( '"Stock in" includes opening stock added to new products during the period. Value is closing stock × current purchase price.', 'product-stock-management' ),
			'columns' => array(
				self::col( 'name', __( 'Product', 'product-stock-management' ) ), self::col( 'sku', 'SKU' ), self::col( 'category', __( 'Category', 'product-stock-management' ) ), self::col( 'unit', __( 'Unit', 'product-stock-management' ) ),
				self::col( 'opening', __( 'Opening', 'product-stock-management' ), 'qty', true ), self::col( 'ins', __( 'Stock in', 'product-stock-management' ), 'qty', true ),
				self::col( 'outs', __( 'Stock out', 'product-stock-management' ), 'qty', true ), self::col( 'closing', __( 'Closing', 'product-stock-management' ), 'qty', true ),
				self::col( 'value', __( 'Value (cost)', 'product-stock-management' ), 'money', true ),
			),
		);
	}

	private static function product_wise( array $f, int $limit ): array {
		$rows = array();
		foreach ( self::summary_rows( $f ) as $r ) {
			$rows[] = array(
				'name' => $r->name, 'sku' => $r->sku, 'category' => (string) $r->category, 'unit' => $r->unit,
				'current' => (float) $r->current_stock, 'min' => (float) $r->min_stock,
				'purchase' => (float) $r->purchase_price, 'selling' => (float) $r->selling_price,
				'cost_value' => round( (float) $r->current_stock * (float) $r->purchase_price, 2 ),
				'retail_value' => round( (float) $r->current_stock * (float) $r->selling_price, 2 ),
				'ins' => (float) $r->ins, 'outs' => (float) $r->outs,
			);
		}
		return array(
			'rows'    => $rows,
			'note'    => $f['from'] || $f['to'] ? '' : __( 'Stock in/out cover the full history (no date range set).', 'product-stock-management' ),
			'columns' => array(
				self::col( 'name', __( 'Product', 'product-stock-management' ) ), self::col( 'sku', 'SKU' ), self::col( 'category', __( 'Category', 'product-stock-management' ) ),
				self::col( 'current', __( 'Current stock', 'product-stock-management' ), 'qty', true ), self::col( 'unit', __( 'Unit', 'product-stock-management' ) ),
				self::col( 'purchase', __( 'Purchase', 'product-stock-management' ), 'money' ), self::col( 'selling', __( 'Selling', 'product-stock-management' ), 'money' ),
				self::col( 'cost_value', __( 'Stock value (cost)', 'product-stock-management' ), 'money', true ), self::col( 'retail_value', __( 'Stock value (retail)', 'product-stock-management' ), 'money', true ),
				self::col( 'ins', __( 'Stock in', 'product-stock-management' ), 'qty', true ), self::col( 'outs', __( 'Stock out', 'product-stock-management' ), 'qty', true ),
			),
		);
	}

	private static function stock_alert( bool $low, array $f, int $limit ): array {
		global $wpdb;
		$p      = PSM_Database::table( 'products' );
		$c      = PSM_Database::table( 'categories' );
		$thr    = (float) PSM_Settings::get( 'low_stock_threshold', 10 );
		$params = array();
		$w      = array( "p.status = 'active'" );
		if ( $low ) {
			$w[]      = 'p.current_stock > 0 AND p.current_stock <= IF(p.min_stock > 0, p.min_stock, %f)';
			$params[] = $thr;
		} else {
			$w[] = 'p.current_stock <= 0';
		}
		if ( $f['product'] ) {
			$like = '%' . $wpdb->esc_like( $f['product'] ) . '%';
			$w[]  = '(p.name LIKE %s OR p.sku LIKE %s)';
			array_push( $params, $like, $like );
		}
		if ( $f['category'] ) {
			$w[]      = 'p.category_id = %d';
			$params[] = $f['category'];
		}
		$sql  = "SELECT p.name, p.sku, p.unit, p.current_stock, p.min_stock, p.purchase_price, cat.name AS category FROM $p p LEFT JOIN $c cat ON cat.id = p.category_id WHERE " . implode( ' AND ', $w ) . ' ORDER BY p.current_stock ASC, p.name ASC'; // phpcs:ignore WordPress.DB.PreparedSQL
		$rows = array();
		foreach ( self::q( $sql, $params ) as $r ) {
			$level  = (float) $r->min_stock > 0 ? (float) $r->min_stock : $thr;
			$rows[] = array(
				'name' => $r->name, 'sku' => $r->sku, 'category' => (string) $r->category, 'unit' => $r->unit,
				'current' => (float) $r->current_stock, 'level' => $level, 'reorder' => max( 0, round( $level - (float) $r->current_stock, 3 ) ),
				'purchase' => (float) $r->purchase_price,
			);
		}
		$cols = array(
			self::col( 'name', __( 'Product', 'product-stock-management' ) ), self::col( 'sku', 'SKU' ), self::col( 'category', __( 'Category', 'product-stock-management' ) ),
			self::col( 'current', __( 'Current stock', 'product-stock-management' ), 'qty' ), self::col( 'unit', __( 'Unit', 'product-stock-management' ) ),
			self::col( 'level', __( 'Alert level', 'product-stock-management' ), 'qty' ), self::col( 'reorder', __( 'Shortfall', 'product-stock-management' ), 'qty', true ),
			self::col( 'purchase', __( 'Last purchase price', 'product-stock-management' ), 'money' ),
		);
		return array( 'rows' => $rows, 'columns' => $cols );
	}

	private static function user_wise( array $f, int $limit ): array {
		$params = array();
		$where  = self::ledger_where( $f, "t.type IN ('entry','release')", $params );
		$sql    = "SELECT t.user_id, MAX(u.display_name) AS user_name,
			SUM(t.type='entry') AS e_cnt, COALESCE(SUM(CASE WHEN t.type='entry' THEN t.quantity END),0) AS e_qty, COALESCE(SUM(CASE WHEN t.type='entry' THEN t.total_amount END),0) AS e_val,
			SUM(t.type='release') AS r_cnt, COALESCE(SUM(CASE WHEN t.type='release' THEN t.quantity END),0) AS r_qty, COALESCE(SUM(CASE WHEN t.type='release' THEN t.total_amount END),0) AS r_val
			FROM " . self::ledger_from() . " WHERE $where GROUP BY t.user_id ORDER BY (e_cnt + r_cnt) DESC"; // phpcs:ignore WordPress.DB.PreparedSQL
		$rows = array();
		foreach ( self::q( $sql, $params ) as $r ) {
			$rows[] = array( 'user_name' => PSM_Helpers::user_label( $r->user_id, (string) $r->user_name ), 'e_cnt' => (int) $r->e_cnt, 'e_qty' => (float) $r->e_qty, 'e_val' => (float) $r->e_val, 'r_cnt' => (int) $r->r_cnt, 'r_qty' => (float) $r->r_qty, 'r_val' => (float) $r->r_val );
		}
		return array(
			'rows'    => $rows,
			'columns' => array(
				self::col( 'user_name', __( 'User', 'product-stock-management' ) ),
				self::col( 'e_cnt', __( 'Entries', 'product-stock-management' ), 'int', true ), self::col( 'e_qty', __( 'Qty in', 'product-stock-management' ), 'qty', true ), self::col( 'e_val', __( 'Purchase value', 'product-stock-management' ), 'money', true ),
				self::col( 'r_cnt', __( 'Releases', 'product-stock-management' ), 'int', true ), self::col( 'r_qty', __( 'Qty out', 'product-stock-management' ), 'qty', true ), self::col( 'r_val', __( 'Release value', 'product-stock-management' ), 'money', true ),
			),
		);
	}

	/** Purchase / Sales / Profit: aggregated per product. */
	private static function grouped( string $key, array $f, int $limit ): array {
		global $wpdb;
		$params = array();
		$t      = PSM_Database::table( 'stock_transactions' );

		if ( 'purchase' === $key ) {
			$where = self::ledger_where( $f, "t.type = 'entry'", $params );
			$sql   = 'SELECT p.name, p.sku, COUNT(*) AS cnt, SUM(t.quantity) AS qty, SUM(t.total_amount) AS amount FROM ' . self::ledger_from() . " WHERE $where GROUP BY p.id ORDER BY amount DESC"; // phpcs:ignore WordPress.DB.PreparedSQL
			$rows  = array();
			foreach ( self::q( $sql, $params ) as $r ) {
				$rows[] = array( 'name' => $r->name, 'sku' => $r->sku, 'cnt' => (int) $r->cnt, 'qty' => (float) $r->qty, 'amount' => (float) $r->amount, 'avg' => (float) $r->qty > 0 ? round( (float) $r->amount / (float) $r->qty, 2 ) : 0 );
			}
			return array( 'rows' => $rows, 'columns' => array(
				self::col( 'name', __( 'Product', 'product-stock-management' ) ), self::col( 'sku', 'SKU' ), self::col( 'cnt', __( 'Entries', 'product-stock-management' ), 'int', true ),
				self::col( 'qty', __( 'Qty purchased', 'product-stock-management' ), 'qty', true ), self::col( 'amount', __( 'Total cost', 'product-stock-management' ), 'money', true ), self::col( 'avg', __( 'Avg cost', 'product-stock-management' ), 'money' ),
			) );
		}

		$where = self::ledger_where( $f, "t.type = 'release' AND t.release_type = 'sale'", $params );
		$sql   = 'SELECT p.id AS pid, p.name, p.sku, p.purchase_price, COUNT(DISTINCT t.invoice_no) AS invoices, SUM(t.quantity) AS qty, SUM(t.total_amount) AS revenue,
			(SELECT SUM(x.total_amount) / NULLIF(SUM(x.quantity), 0) FROM ' . $t . " x WHERE x.product_id = p.id AND x.type IN ('entry','opening') AND x.unit_price > 0) AS avg_cost
			FROM " . self::ledger_from() . " WHERE $where GROUP BY p.id ORDER BY revenue DESC"; // phpcs:ignore WordPress.DB.PreparedSQL
		$res = self::q( $sql, $params );

		if ( 'sales' === $key ) {
			$rows = array();
			foreach ( $res as $r ) {
				$rows[] = array( 'name' => $r->name, 'sku' => $r->sku, 'invoices' => (int) $r->invoices, 'qty' => (float) $r->qty, 'revenue' => (float) $r->revenue, 'avg' => (float) $r->qty > 0 ? round( (float) $r->revenue / (float) $r->qty, 2 ) : 0 );
			}
			return array( 'rows' => $rows, 'columns' => array(
				self::col( 'name', __( 'Product', 'product-stock-management' ) ), self::col( 'sku', 'SKU' ), self::col( 'invoices', __( 'Invoices', 'product-stock-management' ), 'int' ),
				self::col( 'qty', __( 'Qty sold', 'product-stock-management' ), 'qty', true ), self::col( 'revenue', __( 'Revenue', 'product-stock-management' ), 'money', true ), self::col( 'avg', __( 'Avg price', 'product-stock-management' ), 'money' ),
			) );
		}

		// Profit: sale-type releases only; cost = average purchase cost from the ledger (falls back to product purchase price).
		$rows    = array();
		$skipped = 0;
		foreach ( $res as $r ) {
			$cost_each = null !== $r->avg_cost ? (float) $r->avg_cost : (float) $r->purchase_price;
			if ( $cost_each <= 0 || (float) $r->revenue <= 0 ) {
				++$skipped;
				continue;
			}
			$cost     = round( (float) $r->qty * $cost_each, 2 );
			$profit   = round( (float) $r->revenue - $cost, 2 );
			$rows[]   = array( 'name' => $r->name, 'sku' => $r->sku, 'qty' => (float) $r->qty, 'revenue' => (float) $r->revenue, 'cost' => $cost, 'profit' => $profit, 'margin' => round( $profit / (float) $r->revenue * 100, 1 ) );
		}
		$note = __( 'Cost uses the average purchase price from stock entries. Sale-type releases only.', 'product-stock-management' );
		if ( $skipped ) {
			$note .= ' ' . sprintf( _n( '%d product was left out because its purchase or selling price is not available.', '%d products were left out because their purchase or selling price is not available.', $skipped, 'product-stock-management' ), $skipped );
		}
		return array( 'rows' => $rows, 'note' => $note, 'columns' => array(
			self::col( 'name', __( 'Product', 'product-stock-management' ) ), self::col( 'sku', 'SKU' ), self::col( 'qty', __( 'Qty sold', 'product-stock-management' ), 'qty', true ),
			self::col( 'revenue', __( 'Revenue', 'product-stock-management' ), 'money', true ), self::col( 'cost', __( 'Cost', 'product-stock-management' ), 'money', true ),
			self::col( 'profit', __( 'Profit', 'product-stock-management' ), 'money', true ), self::col( 'margin', __( 'Margin %', 'product-stock-management' ), 'pct' ),
		) );
	}

	/* ---------- Output ---------- */

	public static function format( $v, string $type ): string {
		switch ( $type ) {
			case 'qty':
				return PSM_Helpers::qty( $v );
			case 'money':
				return PSM_Helpers::money( $v );
			case 'int':
				return (string) (int) $v;
			case 'pct':
				return number_format( (float) $v, 1 ) . '%';
			case 'date':
				return $v ? PSM_Helpers::date( (string) $v ) : '';
			case 'datetime':
				return $v ? PSM_Helpers::datetime( (string) $v ) : '';
		}
		return (string) $v;
	}

	public static function query_args_from_filters( string $key, array $f ): array {
		$args         = array_filter( $f, static fn( $v ) => '' !== $v && 0 !== $v );
		$args['from'] = $f['from']; // keep empty dates so "all dates" survives the round trip.
		$args['to']   = $f['to'];
		return array_merge( array( 'page' => 'psm-reports', 'report' => $key ), $args );
	}

	/** admin-post handler: stream the current report as CSV, XLSX or PDF. */
	public static function download(): void {
		PSM_Permissions::require_cap( 'psm_view_reports' );
		check_admin_referer( 'psm_report_export' );

		$key = isset( $_GET['report'] ) ? sanitize_key( wp_unslash( $_GET['report'] ) ) : '';
		$fmt = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : 'csv';
		$cat = self::catalog();
		if ( ! isset( $cat[ $key ] ) || ( $cat[ $key ][2] && ! PSM_Permissions::can_team_reports() ) ) {
			wp_die( esc_html__( 'Unknown report.', 'product-stock-management' ) );
		}
		$f      = self::filters( $_GET, $key ); // phpcs:ignore WordPress.Security.NonceVerification
		$result = self::run( $key, $f, 50000 );
		$range  = ( $f['from'] || $f['to'] ) ? ( $f['from'] ?: '…' ) . ' – ' . ( $f['to'] ?: '…' ) : __( 'All dates', 'product-stock-management' );
		PSM_Exporter::send( $fmt, $result, array( 'range' => $range ), 'report-' . $key );
	}
}
