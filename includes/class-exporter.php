<?php
defined( 'ABSPATH' ) || exit;

/**
 * Sends a tabular result ({title, columns, rows, totals, note}) as CSV, XLSX or PDF,
 * and builds the datasets of the Import / Export screen.
 */
class PSM_Exporter {

	public static function hooks(): void {
		add_action( 'admin_post_psm_export', array( __CLASS__, 'handle_export' ) );
	}

	public static function datasets(): array {
		return array(
			'products'      => __( 'Product list', 'product-stock-management' ),
			'categories'    => __( 'Product categories', 'product-stock-management' ),
			'inventory'     => __( 'Stock inventory', 'product-stock-management' ),
			'entries'       => __( 'Stock entries', 'product-stock-management' ),
			'releases'      => __( 'Stock releases', 'product-stock-management' ),
			'sales'         => __( 'Sales', 'product-stock-management' ),
			'shop_settings' => __( 'Shop settings', 'product-stock-management' ),
			'user_activity' => __( 'User-wise activities (audit log)', 'product-stock-management' ),
			'transactions'  => __( 'Complete transaction history', 'product-stock-management' ),
		);
	}

	/* ---------- Sending ---------- */

	/** Stream the result and exit. */
	public static function send( string $format, array $result, array $meta, string $basename ): void {
		$format = in_array( $format, array( 'csv', 'xlsx', 'pdf' ), true ) ? $format : 'csv';
		$file   = sanitize_file_name( $basename . '-' . current_time( 'Ymd-His' ) . '.' . $format );

		PSM_Audit_Log::log( 'export', sprintf( 'Exported "%s" as %s (%d rows).', $result['title'], strtoupper( $format ), count( $result['rows'] ) ) );

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();

		if ( 'xlsx' === $format ) {
			self::send_xlsx( $result, $meta, $file );
		} elseif ( 'pdf' === $format ) {
			$shop = PSM_Settings::get( 'shop_name' );
			$pdf  = PSM_PDF::table( $result, array(
				'shop'   => (string) $shop,
				'sub'    => (string) ( $meta['sub'] ?? '' ),
				'footer' => sprintf( 'Generated %s by %s', PSM_Helpers::datetime( current_time( 'mysql' ) ), PSM_Helpers::user_label( get_current_user_id() ) ),
				'range'  => (string) ( $meta['range'] ?? '' ),
			) );
			header( 'Content-Type: application/pdf' );
			header( 'Content-Disposition: attachment; filename="' . $file . '"' );
			header( 'Content-Length: ' . strlen( $pdf ) );
			echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput
		} else {
			self::send_csv( $result, $meta, $file );
		}
		exit;
	}

	/** Raw cell value for CSV/XLSX; text that could be read as a spreadsheet formula is neutralised. */
	private static function cell( $v, string $type, bool $xlsx ) {
		if ( in_array( $type, array( 'qty', 'money', 'int', 'pct' ), true ) && is_numeric( $v ) ) {
			return $xlsx ? (float) $v : $v;
		}
		$v = is_scalar( $v ) ? (string) $v : '';
		if ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $v ) ) {
			return $xlsx ? "\0" . $v : "'" . $v;
		}
		return $v;
	}

	private static function send_csv( array $result, array $meta, string $file ): void {
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $file . '"' );
		$o = fopen( 'php://output', 'w' );
		fwrite( $o, "\xEF\xBB\xBF" ); // UTF-8 BOM so Excel opens it correctly.
		fputcsv( $o, array( $result['title'] ), ',', '"', '' );
		if ( ! empty( $meta['range'] ) ) {
			fputcsv( $o, array( $meta['range'] ), ',', '"', '' );
		}
		fputcsv( $o, array_map( static fn( $c ) => $c['label'], $result['columns'] ), ',', '"', '' );
		foreach ( $result['rows'] as $row ) {
			fputcsv( $o, array_map( fn( $c ) => self::cell( $row[ $c['key'] ] ?? '', $c['type'], false ), $result['columns'] ), ',', '"', '' );
		}
		if ( $result['rows'] && ! empty( $result['totals'] ) ) {
			$tot = array();
			foreach ( $result['columns'] as $i => $c ) {
				$tot[] = $result['totals'][ $c['key'] ] ?? ( 0 === $i ? 'Total' : '' );
			}
			fputcsv( $o, $tot, ',', '"', '' );
		}
		fclose( $o );
	}

	/** Build the XLSX sheet rows (separate from sending so it can be unit tested). */
	public static function xlsx_rows( array $result, array $meta ): array {
		$rows   = array();
		$rows[] = array( '<b>' . $result['title'] . '</b>' );
		if ( ! empty( $meta['range'] ) ) {
			$rows[] = array( (string) $meta['range'] );
		}
		$rows[] = array();
		$rows[] = array_map( static fn( $c ) => '<b>' . $c['label'] . '</b>', $result['columns'] );
		foreach ( $result['rows'] as $row ) {
			$rows[] = array_map( fn( $c ) => self::cell( $row[ $c['key'] ] ?? '', $c['type'], true ), $result['columns'] );
		}
		if ( $result['rows'] && ! empty( $result['totals'] ) ) {
			$tot = array();
			foreach ( $result['columns'] as $i => $c ) {
				$tot[] = isset( $result['totals'][ $c['key'] ] ) ? (float) $result['totals'][ $c['key'] ] : ( 0 === $i ? '<b>Total</b>' : '' );
			}
			$rows[] = $tot;
		}
		return $rows;
	}

	private static function send_xlsx( array $result, array $meta, string $file ): void {
		require_once PSM_PATH . 'includes/vendor/simplexlsx/SimpleXLSXGen.php';
		$sheet = mb_substr( preg_replace( '/[\\\\\/\?\*\[\]:]/', ' ', (string) $result['title'] ), 0, 31 );
		$tmp   = wp_tempnam( 'psm-xlsx' );
		\Shuchkin\SimpleXLSXGen::fromArray( self::xlsx_rows( $result, $meta ), $sheet ?: 'Report' )->saveAs( $tmp );
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		header( 'Content-Disposition: attachment; filename="' . $file . '"' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $tmp );
	}

	/* ---------- Export screen ---------- */

	public static function handle_export(): void {
		PSM_Permissions::require_cap( 'psm_import_export' );
		check_admin_referer( 'psm_export' );

		$ds     = isset( $_GET['dataset'] ) ? sanitize_key( wp_unslash( $_GET['dataset'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : 'csv'; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( self::datasets()[ $ds ] ) ) {
			wp_die( esc_html__( 'Unknown dataset.', 'product-stock-management' ) );
		}
		if ( 'user_activity' === $ds ) {
			PSM_Permissions::require_cap( 'psm_view_audit_log' );
		}
		$f      = PSM_Reports::filters( $_GET, 'movement' ); // phpcs:ignore WordPress.Security.NonceVerification
		$result = self::dataset( $ds, $f );
		$range  = ( $f['from'] || $f['to'] ) ? ( $f['from'] ?: '…' ) . ' – ' . ( $f['to'] ?: '…' ) : __( 'All dates', 'product-stock-management' );
		self::send( $format, $result, array( 'range' => $range ), 'psm-' . $ds );
	}

	public static function dataset( string $key, array $f ): array {
		global $wpdb;
		$title = self::datasets()[ $key ] ?? $key;

		if ( in_array( $key, array( 'entries', 'releases', 'sales', 'transactions' ), true ) ) {
			$map = array( 'entries' => 'daily_entry', 'releases' => 'daily_release', 'sales' => 'daily_sales', 'transactions' => 'movement' );
			$res = PSM_Reports::run( $map[ $key ], $f, 50000 );
			if ( 'transactions' === $key ) {
				$f['type'] = '';
			}
			$res['title'] = $title;
			return $res;
		}

		$col = static fn( $k, $l, $t = 'text', $s = false ) => array( 'key' => $k, 'label' => $l, 'type' => $t, 'sum' => $s );
		$out = array( 'title' => $title, 'columns' => array(), 'rows' => array(), 'totals' => array(), 'note' => '', 'truncated' => false );

		if ( 'products' === $key || 'inventory' === $key ) {
			$p    = PSM_Database::table( 'products' );
			$c    = PSM_Database::table( 'categories' );
			$rows = $wpdb->get_results( "SELECT p.*, c.name AS category FROM $p p LEFT JOIN $c c ON c.id = p.category_id ORDER BY p.name ASC LIMIT 50000", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
			$rows = (array) $rows;
			foreach ( $rows as &$r ) {
				$r['cost_value']   = round( (float) $r['current_stock'] * (float) $r['purchase_price'], 2 );
				$r['retail_value'] = round( (float) $r['current_stock'] * (float) $r['selling_price'], 2 );
			}
			unset( $r );
			$out['rows'] = $rows;
			if ( 'products' === $key ) {
				$out['columns'] = array(
					$col( 'id', 'ID', 'int' ), $col( 'name', 'Name' ), $col( 'sku', 'SKU' ), $col( 'barcode', 'Barcode' ), $col( 'category', 'Category' ), $col( 'unit', 'Unit' ),
					$col( 'purchase_price', 'Purchase price', 'money' ), $col( 'selling_price', 'Selling price', 'money' ), $col( 'opening_stock', 'Opening stock', 'qty' ),
					$col( 'current_stock', 'Current stock', 'qty' ), $col( 'min_stock', 'Min stock', 'qty' ), $col( 'status', 'Status' ), $col( 'created_at', 'Created', 'datetime' ), $col( 'updated_at', 'Updated', 'datetime' ),
				);
			} else {
				$out['columns'] = array(
					$col( 'name', 'Product' ), $col( 'sku', 'SKU' ), $col( 'category', 'Category' ), $col( 'unit', 'Unit' ), $col( 'current_stock', 'Stock', 'qty', true ), $col( 'min_stock', 'Min', 'qty' ),
					$col( 'purchase_price', 'Purchase', 'money' ), $col( 'selling_price', 'Selling', 'money' ), $col( 'cost_value', 'Value (cost)', 'money', true ), $col( 'retail_value', 'Value (retail)', 'money', true ), $col( 'status', 'Status' ),
				);
				foreach ( $out['columns'] as $cdef ) {
					if ( $cdef['sum'] ) {
						$out['totals'][ $cdef['key'] ] = array_sum( array_map( static fn( $r ) => (float) $r[ $cdef['key'] ], $out['rows'] ) );
					}
				}
			}
			return $out;
		}

		if ( 'categories' === $key ) {
			$c    = PSM_Database::table( 'categories' );
			$p    = PSM_Database::table( 'products' );
			$rows = $wpdb->get_results( "SELECT c.id, c.name, c.slug, c.created_at, COUNT(p.id) AS product_count FROM $c c LEFT JOIN $p p ON p.category_id = c.id GROUP BY c.id, c.name, c.slug, c.created_at ORDER BY c.name ASC LIMIT 50000", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
			$out['rows']    = array_map( static fn( $r ) => array( 'id' => (int) $r['id'], 'name' => $r['name'], 'slug' => $r['slug'], 'product_count' => (int) $r['product_count'], 'created_at' => $r['created_at'] ), (array) $rows );
			$out['columns'] = array( $col( 'id', 'ID', 'int' ), $col( 'name', 'Category name' ), $col( 'slug', 'Slug' ), $col( 'product_count', 'Products', 'int', true ), $col( 'created_at', 'Created', 'datetime' ) );
			return $out;
		}

		if ( 'shop_settings' === $key ) {
			$rows = array();
			foreach ( PSM_Settings::all() as $k => $v ) {
				$rows[] = array( 'setting' => $k, 'value' => is_scalar( $v ) ? (string) $v : wp_json_encode( $v ) );
			}
			$out['rows']    = $rows;
			$out['columns'] = array( $col( 'setting', 'Setting' ), $col( 'value', 'Value' ) );
			return $out;
		}

		// user_activity: audit log.
		$a      = PSM_Database::table( 'audit_logs' );
		$w      = array( '1=1' );
		$params = array();
		if ( $f['from'] ) {
			$w[]      = 'a.created_at >= %s';
			$params[] = $f['from'] . ' 00:00:00';
		}
		if ( $f['to'] ) {
			$w[]      = 'a.created_at <= %s';
			$params[] = $f['to'] . ' 23:59:59';
		}
		$clause = PSM_Permissions::scope_clause( 'a.user_id', $params ); // a Manager exports only their team's activity
		if ( '' !== $clause ) {
			$w[] = $clause;
		}
		$sql  = "SELECT a.id, a.user_id, u.display_name AS user_name, a.activity_type, a.description, a.created_at FROM $a a LEFT JOIN {$wpdb->users} u ON u.ID = a.user_id WHERE " . implode( ' AND ', $w ) . ' ORDER BY a.id DESC LIMIT 50000'; // phpcs:ignore WordPress.DB.PreparedSQL
		$rows = $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$rows = array_map( static function ( $r ) {
			$r['user_name'] = PSM_Helpers::user_label( $r['user_id'], (string) $r['user_name'] );
			return $r;
		}, (array) $rows );
		$out['rows']    = (array) $rows;
		$out['columns'] = array( $col( 'id', 'Activity ID', 'int' ), $col( 'user_name', 'User' ), $col( 'activity_type', 'Activity' ), $col( 'description', 'Description' ), $col( 'created_at', 'Date & time', 'datetime' ) );
		return $out;
	}
}
