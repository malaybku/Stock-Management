<?php
defined( 'ABSPATH' ) || exit;

/**
 * CSV / XLSX import: upload -> map columns -> validate -> import in chunks.
 * Parsed rows live in a private temp file between steps (never in the database).
 */
class PSM_Import_Export {

	const MAX_BYTES = 10485760; // 10 MB.
	const MAX_ROWS  = 20000;
	const CHUNK     = 200;

	public static function hooks(): void {
		add_action( 'wp_ajax_psm_import_upload', array( __CLASS__, 'ajax_upload' ) );
		add_action( 'wp_ajax_psm_import_validate', array( __CLASS__, 'ajax_validate' ) );
		add_action( 'wp_ajax_psm_import_commit', array( __CLASS__, 'ajax_commit' ) );
		add_action( 'admin_post_psm_import_template', array( __CLASS__, 'download_template' ) );
	}

	/* ---------- Definitions ---------- */

	public static function types(): array {
		return array(
			'products'      => __( 'Products (with opening stock for new products)', 'product-stock-management' ),
			'categories'    => __( 'Product categories', 'product-stock-management' ),
			'opening_stock' => __( 'Opening stock for existing products', 'product-stock-management' ),
			'stock_entries' => __( 'Stock entries (incoming stock)', 'product-stock-management' ),
			'stock_releases' => __( 'Stock releases (sales, internal use, damage)', 'product-stock-management' ),
			'shop_settings' => __( 'Shop settings (Setting / Value rows)', 'product-stock-management' ),
		);
	}

	/** @return array<string,array{0:string,1:bool,2:array}> key => [label, required, header synonyms] */
	public static function fields( string $type ): array {
		switch ( $type ) {
			case 'products':
				return array(
					'name'           => array( 'Product name', true, array( 'name', 'product', 'productname', 'item', 'itemname', 'title' ) ),
					'sku'            => array( 'SKU / code', true, array( 'sku', 'code', 'productcode', 'itemcode', 'productid' ) ),
					'barcode'        => array( 'Barcode', false, array( 'barcode', 'ean', 'upc' ) ),
					'category'       => array( 'Category', false, array( 'category', 'productcategory', 'group' ) ),
					'unit'           => array( 'Unit', false, array( 'unit', 'uom' ) ),
					'purchase_price' => array( 'Purchase price', false, array( 'purchaseprice', 'cost', 'costprice', 'buyingprice', 'purchase' ) ),
					'selling_price'  => array( 'Selling price', false, array( 'sellingprice', 'price', 'mrp', 'saleprice', 'selling', 'rate' ) ),
					'opening_stock'  => array( 'Opening stock', false, array( 'openingstock', 'stock', 'qty', 'quantity', 'openingqty', 'currentstock' ) ),
					'min_stock'      => array( 'Minimum stock', false, array( 'minstock', 'minimumstock', 'reorderlevel', 'alertlevel', 'minimumstockalertlevel' ) ),
					'description'    => array( 'Description', false, array( 'description', 'details', 'notes' ) ),
					'status'         => array( 'Status', false, array( 'status', 'active' ) ),
				);
			case 'opening_stock':
				return array(
					'sku'      => array( 'SKU / code', true, array( 'sku', 'code', 'productcode', 'itemcode' ) ),
					'quantity' => array( 'Opening stock quantity', true, array( 'quantity', 'qty', 'openingstock', 'openingqty', 'stock' ) ),
				);
			case 'stock_entries':
				return array(
					'sku'            => array( 'SKU / code', true, array( 'sku', 'code', 'productcode', 'itemcode' ) ),
					'quantity'       => array( 'Quantity received', true, array( 'quantity', 'qty', 'quantityreceived', 'received' ) ),
					'purchase_price' => array( 'Purchase price', false, array( 'purchaseprice', 'price', 'cost', 'rate' ) ),
					'entry_date'     => array( 'Entry date', false, array( 'entrydate', 'date', 'receiveddate' ) ),
					'supplier'       => array( 'Supplier', false, array( 'supplier', 'suppliername', 'vendor' ) ),
					'reference_no'   => array( 'Reference / challan no.', false, array( 'reference', 'referenceno', 'challan', 'challanno', 'invoice' ) ),
					'notes'          => array( 'Notes', false, array( 'notes', 'remarks', 'note' ) ),
				);
			case 'categories':
				return array(
					'name' => array( 'Category name', true, array( 'name', 'category', 'categoryname', 'title', 'group' ) ),
				);
			case 'stock_releases':
				return array(
					'sku'           => array( 'SKU / code', true, array( 'sku', 'code', 'productcode', 'itemcode' ) ),
					'quantity'      => array( 'Quantity released', true, array( 'quantity', 'qty', 'quantityreleased', 'released' ) ),
					'release_type'  => array( 'Release type (sale / internal use / damage / other)', false, array( 'releasetype', 'type', 'reason', 'purpose' ) ),
					'selling_price' => array( 'Selling price (unit)', false, array( 'sellingprice', 'price', 'unitprice', 'rate', 'saleprice' ) ),
					'release_date'  => array( 'Release date', false, array( 'releasedate', 'date', 'saledate' ) ),
					'customer'      => array( 'Customer', false, array( 'customer', 'customername', 'buyer', 'client' ) ),
					'payment_method' => array( 'Payment method (cash / upi / card / bank transfer / credit / other)', false, array( 'paymentmethod', 'payment', 'paidby', 'paidvia' ) ),
					'reference_no'  => array( 'Reference / bill no.', false, array( 'reference', 'referenceno', 'billno', 'bill' ) ),
					'notes'         => array( 'Notes', false, array( 'notes', 'remarks', 'note' ) ),
				);
			case 'shop_settings':
				return array(
					'setting' => array( 'Setting', true, array( 'setting', 'key', 'option', 'name', 'settingname' ) ),
					'value'   => array( 'Value', true, array( 'value', 'val', 'data', 'settingvalue' ) ),
				);
		}
		return array();
	}

	private static function norm( string $s ): string {
		return preg_replace( '/[^a-z0-9]/', '', strtolower( $s ) );
	}

	/** Guess which file column feeds which field. @return array<string,int|string> field => column index or ''. */
	public static function detect_mapping( string $type, array $headers ): array {
		$map  = array();
		$used = array();
		foreach ( self::fields( $type ) as $key => $def ) {
			$map[ $key ] = '';
			$want        = array_merge( array( self::norm( $key ) ), $def[2] );
			foreach ( $headers as $i => $h ) {
				if ( isset( $used[ $i ] ) ) {
					continue;
				}
				if ( in_array( self::norm( (string) $h ), $want, true ) ) {
					$map[ $key ] = $i;
					$used[ $i ]  = true;
					break;
				}
			}
		}
		return $map;
	}

	/**
	 * Files exported from this plugin start with a title (and possibly a date-range)
	 * row before the real header row, and may end with a totals row. Locate the real
	 * header row so such files can be imported straight back; -1 when none matches.
	 */
	public static function locate_header( string $type, array $rows ): int {
		$required = 0;
		foreach ( self::fields( $type ) as $def ) {
			if ( $def[1] ) {
				++$required;
			}
		}
		$limit = min( 5, count( $rows ) - 1 );
		for ( $i = 0; $i < $limit; $i++ ) {
			$map     = self::detect_mapping( $type, $rows[ $i ] );
			$matched = count( array_filter( $map, static fn( $v ) => '' !== $v ) );
			if ( $matched >= 2 || ( $required && $matched >= $required ) ) {
				return $i;
			}
		}
		return -1;
	}

	/** Known setting keys for the shop-settings import: norm(key) => key. */
	public static function setting_keys(): array {
		static $keys = null;
		if ( null === $keys ) {
			$keys = array();
			foreach ( array_keys( PSM_Settings::defaults() ) as $k ) {
				$keys[ self::norm( $k ) ] = $k;
			}
		}
		return $keys;
	}

	/** Cast an imported settings value to the type the key expects; null when invalid. */
	public static function setting_value( string $key, string $value ) {
		$int_keys  = array( 'shop_logo_id', 'signature_id', 'low_stock_threshold', 'default_tax_percent', 'per_page' );
		$bool_keys = array( 'signature_enabled', 'email_enabled', 'daily_report_enabled', 'delete_data_on_uninstall' );
		if ( in_array( $key, $int_keys, true ) ) {
			$n = self::to_num( $value );
			return ( null === $n || $n < 0 ) ? null : (string) (int) $n;
		}
		if ( in_array( $key, $bool_keys, true ) ) {
			return in_array( strtolower( trim( $value ) ), array( '1', 'on', 'yes', 'true', 'enabled' ), true ) ? '1' : '0';
		}
		if ( 'date_format' === $key ) {
			return isset( PSM_Settings::date_formats()[ trim( $value ) ] ) ? trim( $value ) : null;
		}
		if ( 'daily_report_time' === $key || 'time_format' === $key ) {
			return preg_match( '/^\d{1,2}:\d{2}$/', trim( $value ) ) ? trim( $value ) : null;
		}
		return trim( $value );
	}

	/* ---------- File reading ---------- */

	/** @return array<int,array<int,string>>|WP_Error */
	public static function read_file( string $path, string $ext ) {
		if ( 'xlsx' === $ext ) {
			require_once PSM_PATH . 'includes/vendor/simplexlsx/SimpleXLSX.php';
			$x = \Shuchkin\SimpleXLSX::parse( $path );
			if ( ! $x ) {
				return new WP_Error( 'psm_file', __( 'Could not read the Excel file: ', 'product-stock-management' ) . \Shuchkin\SimpleXLSX::parseError() );
			}
			$rows = array();
			foreach ( $x->rows( 0 ) as $r ) {
				$rows[] = array_map( static fn( $v ) => is_scalar( $v ) ? trim( (string) $v ) : '', $r );
				if ( count( $rows ) > self::MAX_ROWS + 1 ) {
					break;
				}
			}
			return $rows;
		}

		$raw = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === $raw || '' === $raw ) {
			return new WP_Error( 'psm_file', __( 'The file is empty or unreadable.', 'product-stock-management' ) );
		}
		if ( false !== strpos( substr( $raw, 0, 4096 ), "\0" ) ) {
			return new WP_Error( 'psm_file', __( 'This does not look like a text CSV file.', 'product-stock-management' ) );
		}
		if ( "\xEF\xBB\xBF" === substr( $raw, 0, 3 ) ) {
			$raw = substr( $raw, 3 );
		} elseif ( ! mb_check_encoding( $raw, 'UTF-8' ) ) {
			$raw = mb_convert_encoding( $raw, 'UTF-8', 'Windows-1252' ); // typical Excel "CSV" export.
		}
		$first = strtok( $raw, "\n" );
		$best  = ',';
		$max   = -1;
		foreach ( array( ',', ';', "\t", '|' ) as $d ) {
			$n = substr_count( (string) $first, $d );
			if ( $n > $max ) {
				$max  = $n;
				$best = $d;
			}
		}
		$fh = fopen( 'php://temp', 'r+' );
		fwrite( $fh, $raw );
		rewind( $fh );
		$rows = array();
		while ( false !== ( $r = fgetcsv( $fh, 0, $best, '"', '' ) ) ) {
			if ( array( null ) === $r ) {
				continue;
			}
			$rows[] = array_map( static fn( $v ) => trim( (string) $v ), $r );
			if ( count( $rows ) > self::MAX_ROWS + 1 ) {
				break;
			}
		}
		fclose( $fh );
		return $rows;
	}

	/* ---------- Value parsing ---------- */

	/** "₹1,200.50" / "Rs. 45" -> number; anything else -> null. */
	public static function to_num( string $v ): ?float {
		$v = preg_replace( '/(rs\.?|inr|usd|eur|₹|\$|€|£)/iu', '', trim( $v ) );
		$v = str_replace( array( ',', ' ', "\xC2\xA0" ), '', (string) $v );
		return preg_match( '/^-?(\d+(\.\d+)?|\.\d+)$/', $v ) ? (float) $v : null;
	}

	/** Several common date layouts + Excel serials -> Y-m-d, or null. */
	public static function parse_date( string $v ): ?string {
		$v = trim( $v );
		if ( '' === $v ) {
			return null;
		}
		if ( is_numeric( $v ) && (float) $v > 20000 && (float) $v < 80000 ) {
			return gmdate( 'Y-m-d', (int) round( ( (float) $v - 25569 ) * 86400 ) );
		}
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2})(?:[ T]|$)/', $v, $m ) ) {
			$v = $m[1];
		}
		foreach ( array( 'Y-m-d', 'd-m-Y', 'd/m/Y', 'Y/m/d', 'd.m.Y', 'j-n-Y', 'j/n/Y' ) as $fmt ) {
			$dt = DateTime::createFromFormat( '!' . $fmt, $v );
			$er = DateTime::getLastErrors();
			if ( $dt && ( ! $er || ( 0 === $er['warning_count'] && 0 === $er['error_count'] ) ) ) {
				return $dt->format( 'Y-m-d' );
			}
		}
		return null;
	}

	/* ---------- Row preparation (no writes) ---------- */

	/**
	 * Context needed to check rows: existing SKUs, products with stock history.
	 */
	public static function context( string $type, string $mode ): array {
		global $wpdb;
		$p   = PSM_Database::table( 'products' );
		$ctx = array( 'skus' => array(), 'history' => array(), 'seen' => array(), 'mode' => $mode );
		foreach ( (array) $wpdb->get_results( "SELECT id, sku, status, purchase_price FROM $p" ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$ctx['skus'][ strtolower( $r->sku ) ] = array( 'id' => (int) $r->id, 'status' => $r->status, 'price' => (float) $r->purchase_price );
		}
		if ( 'opening_stock' === $type ) {
			$ids = $wpdb->get_col( 'SELECT DISTINCT product_id FROM ' . PSM_Database::table( 'stock_transactions' ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			$ctx['history'] = array_fill_keys( array_map( 'intval', (array) $ids ), true );
		}
		if ( 'categories' === $type ) {
			foreach ( (array) $wpdb->get_results( 'SELECT id, slug FROM ' . PSM_Database::table( 'categories' ) ) as $c ) { // phpcs:ignore WordPress.DB.PreparedSQL
				$ctx['slugs'][ strtolower( $c->slug ) ] = (int) $c->id;
			}
		}
		return $ctx;
	}

	/**
	 * @param array $map  field => column index ('' = not mapped)
	 * @return array{status:string,data:array,errors:string[]} status: new|update|duplicate|error
	 */
	public static function prepare( string $type, array $row, array $map, array &$ctx ): array {
		$get = static function ( string $f ) use ( $row, $map ): string {
			return ( isset( $map[ $f ] ) && '' !== $map[ $f ] ) ? trim( (string) ( $row[ (int) $map[ $f ] ] ?? '' ) ) : '';
		};
		$out = array( 'status' => 'error', 'data' => array(), 'errors' => array() );

		if ( 'products' === $type ) {
			$raw = array();
			foreach ( array_keys( self::fields( 'products' ) ) as $f ) {
				$raw[ $f ] = $get( $f );
			}
			foreach ( array( 'purchase_price', 'selling_price', 'opening_stock', 'min_stock' ) as $k ) {
				if ( '' !== $raw[ $k ] ) {
					$n = self::to_num( $raw[ $k ] );
					if ( null === $n || $n < 0 ) {
						$out['errors'][] = sprintf( '%s "%s" is not a valid number', self::fields( 'products' )[ $k ][0], $raw[ $k ] );
					} else {
						$raw[ $k ] = (string) $n;
					}
				}
			}
			$raw['status']       = in_array( strtolower( $raw['status'] ), array( 'inactive', 'disabled', 'no', '0', 'false' ), true ) ? 'inactive' : 'active';
			$raw['new_category'] = $raw['category'];
			$clean               = PSM_Products::sanitize( $raw, 0, false );
			if ( is_wp_error( $clean ) ) {
				$out['errors'] = array_merge( $out['errors'], array_map( 'strval', (array) $clean->get_error_data() ) );
			}
			if ( $out['errors'] ) {
				return $out;
			}
			$key = strtolower( $clean['sku'] );
			if ( isset( $ctx['seen'][ $key ] ) ) { // checked first: a repeat of a row added earlier in this file is an error, even in a later chunk.
				$out['errors'][] = sprintf( 'SKU "%s" is repeated in the file (first on row %d)', $clean['sku'], $ctx['seen'][ $key ] );
				return $out;
			}
			if ( isset( $ctx['skus'][ $key ] ) ) {
				if ( 'update' === $ctx['mode'] ) {
					$out['status'] = 'update';
					$out['data']   = $clean + array( 'id' => $ctx['skus'][ $key ]['id'] );
				} else {
					$out['status']   = 'duplicate';
					$out['errors'][] = 'SKU already exists';
				}
				return $out;
			}
			$ctx['seen'][ $key ] = (int) ( $ctx['row'] ?? 0 );
			$out['status']       = 'new';
			$out['data']         = $clean;
			return $out;
		}

		if ( 'categories' === $type ) {
			$name = $get( 'name' );
			if ( '' === $name ) {
				$out['errors'][] = 'Category name is required';
				return $out;
			}
			$slug = sanitize_title( $name );
			if ( '' === $slug ) {
				$out['errors'][] = sprintf( 'Category name "%s" has no usable slug', $name );
				return $out;
			}
			if ( isset( $ctx['slugs'][ $slug ] ) || isset( $ctx['seen'][ $slug ] ) ) {
				$out['status']   = 'duplicate';
				$out['errors'][] = 'Category already exists';
				return $out;
			}
			$ctx['seen'][ $slug ] = true;
			$out['status']        = 'new';
			$out['data']          = array( 'name' => $name, 'slug' => $slug );
			return $out;
		}

		if ( 'shop_settings' === $type ) {
			$raw_key   = $get( 'setting' );
			$known     = self::setting_keys();
			$key       = $known[ self::norm( $raw_key ) ] ?? '';
			if ( '' === $key ) {
				$out['errors'][] = sprintf( 'Unknown setting "%s"', $raw_key );
				return $out;
			}
			$value = self::setting_value( $key, $get( 'value' ) );
			if ( null === $value ) {
				$out['errors'][] = sprintf( 'Value "%s" is not valid for "%s"', $get( 'value' ), $key );
				return $out;
			}
			if ( isset( $ctx['seen'][ $key ] ) ) {
				$out['errors'][] = sprintf( 'Setting "%s" is repeated in the file (first on row %d)', $key, $ctx['seen'][ $key ] );
				return $out;
			}
			$ctx['seen'][ $key ] = (int) ( $ctx['row'] ?? 0 );
			$out['status']       = 'new';
			$out['data']         = array( $key => $value );
			return $out;
		}

		// Both remaining types identify the product by SKU.
		$sku = $get( 'sku' );
		if ( '' === $sku ) {
			$out['errors'][] = 'SKU is required';
			return $out;
		}
		$prod = $ctx['skus'][ strtolower( $sku ) ] ?? null;
		if ( ! $prod ) {
			$out['errors'][] = sprintf( 'No product with SKU "%s"', $sku );
			return $out;
		}
		$qty = self::to_num( $get( 'quantity' ) );
		if ( null === $qty || $qty <= 0 ) {
			$out['errors'][] = 'Quantity must be a number greater than zero';
			return $out;
		}
		$qty = round( $qty, 3 );

		if ( 'opening_stock' === $type ) {
			if ( ! empty( $ctx['history'][ $prod['id'] ] ) || isset( $ctx['seen'][ $prod['id'] ] ) ) {
				$out['errors'][] = sprintf( 'Product "%s" already has stock history; use a stock entry instead', $sku );
				return $out;
			}
			$ctx['seen'][ $prod['id'] ] = true;
			return array( 'status' => 'new', 'data' => array( 'id' => $prod['id'], 'quantity' => $qty ), 'errors' => array() );
		}

		if ( 'stock_releases' === $type ) {
			if ( 'active' !== $prod['status'] ) {
				$out['errors'][] = sprintf( 'Product "%s" is inactive', $sku );
			}
			$price = null;
			if ( '' !== $get( 'selling_price' ) ) {
				$price = self::to_num( $get( 'selling_price' ) );
				if ( null === $price || $price < 0 ) {
					$out['errors'][] = 'Selling price is not a valid number';
				}
			}
			$norm = static fn( string $v ): string => preg_replace( '/[^a-z0-9]/', '', strtolower( $v ) );
			$type_map = array( 'sale' => 'sale', 'internaluse' => 'internal_use', 'damage' => 'damage', 'other' => 'other' );
			$r_type   = 'sale';
			if ( '' !== $get( 'release_type' ) ) {
				$r_type = $type_map[ $norm( $get( 'release_type' ) ) ] ?? '';
				if ( '' === $r_type ) {
					$out['errors'][] = sprintf( 'Release type "%s" is not recognised (use sale, internal use, damage or other)', $get( 'release_type' ) );
				}
			}
			$pay_map  = array( 'cash' => 'cash', 'upi' => 'upi', 'card' => 'card', 'banktransfer' => 'bank_transfer', 'credit' => 'credit', 'other' => 'other' );
			$pay      = null;
			if ( '' !== $get( 'payment_method' ) ) {
				$pay = $pay_map[ $norm( $get( 'payment_method' ) ) ] ?? '';
				if ( '' === $pay ) {
					$out['errors'][] = sprintf( 'Payment method "%s" is not recognised', $get( 'payment_method' ) );
				}
			}
			$date = current_time( 'Y-m-d' );
			if ( '' !== $get( 'release_date' ) ) {
				$date = self::parse_date( $get( 'release_date' ) );
				if ( null === $date ) {
					$out['errors'][] = sprintf( 'Release date "%s" is not a recognised date', $get( 'release_date' ) );
				} elseif ( $date > current_time( 'Y-m-d' ) ) {
					$out['errors'][] = 'Release date is in the future';
				}
			}
			if ( $out['errors'] ) {
				return $out;
			}
			return array(
				'status' => 'new',
				'errors' => array(),
				'data'   => array(
					'product_id' => $prod['id'], 'quantity' => $qty, 'unit_price' => null === $price ? null : round( $price, 2 ), 'date' => $date,
					'release_type' => $r_type, 'payment_method' => $pay, 'customer' => mb_substr( $get( 'customer' ), 0, 190 ),
					'reference' => mb_substr( $get( 'reference_no' ), 0, 100 ), 'notes' => sanitize_textarea_field( $get( 'notes' ) ),
				),
			);
		}

		// stock_entries.
		if ( 'active' !== $prod['status'] ) {
			$out['errors'][] = sprintf( 'Product "%s" is inactive', $sku );
		}
		$price = null;
		if ( '' !== $get( 'purchase_price' ) ) {
			$price = self::to_num( $get( 'purchase_price' ) );
			if ( null === $price || $price < 0 ) {
				$out['errors'][] = 'Purchase price is not a valid number';
			}
		}
		$date = current_time( 'Y-m-d' );
		if ( '' !== $get( 'entry_date' ) ) {
			$date = self::parse_date( $get( 'entry_date' ) );
			if ( null === $date ) {
				$out['errors'][] = sprintf( 'Entry date "%s" is not a recognised date', $get( 'entry_date' ) );
			} elseif ( $date > current_time( 'Y-m-d' ) ) {
				$out['errors'][] = 'Entry date is in the future';
			}
		}
		if ( $out['errors'] ) {
			return $out;
		}
		return array(
			'status' => 'new',
			'errors' => array(),
			'data'   => array(
				'product_id' => $prod['id'], 'quantity' => $qty, 'unit_price' => null === $price ? null : round( $price, 2 ), 'date' => $date,
				'supplier' => mb_substr( $get( 'supplier' ), 0, 190 ), 'reference' => mb_substr( $get( 'reference_no' ), 0, 100 ), 'notes' => sanitize_textarea_field( $get( 'notes' ) ),
			),
		);
	}

	/* ---------- Temp storage ---------- */

	private static function dir(): string {
		$u   = wp_upload_dir();
		$dir = trailingslashit( $u['basedir'] ) . 'psm-import/';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			file_put_contents( $dir . 'index.php', "<?php // Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			file_put_contents( $dir . '.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $dir;
	}

	private static function load( string $token ): ?array {
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return null;
		}
		$file = self::dir() . $token . '.json';
		if ( ! is_file( $file ) ) {
			return null;
		}
		$st = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return ( is_array( $st ) && (int) ( $st['user'] ?? 0 ) === get_current_user_id() ) ? $st : null;
	}

	private static function save( string $token, array $st ): void {
		file_put_contents( self::dir() . $token . '.json', wp_json_encode( $st ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	private static function purge_old(): void {
		foreach ( (array) glob( self::dir() . '*.json' ) as $f ) {
			if ( filemtime( $f ) < time() - DAY_IN_SECONDS ) {
				wp_delete_file( $f );
			}
		}
	}

	private static function state_for_request( string $type_of_error = '' ): array {
		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$st    = self::load( $token );
		if ( ! $st ) {
			PSM_Helpers::json_error( __( 'This import session has expired. Please upload the file again.', 'product-stock-management' ) );
		}
		return array( $token, $st );
	}

	private static function request_mapping( array $st ): array {
		$raw = isset( $_POST['map'] ) && is_array( $_POST['map'] ) ? wp_unslash( $_POST['map'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$map = array();
		$max = count( $st['headers'] ) - 1;
		foreach ( array_keys( self::fields( $st['type'] ) ) as $f ) {
			$v         = $raw[ $f ] ?? '';
			$map[ $f ] = ( '' !== $v && is_numeric( $v ) && (int) $v >= 0 && (int) $v <= $max ) ? (int) $v : '';
		}
		return $map;
	}

	/* ---------- AJAX ---------- */

	public static function ajax_upload(): void {
		PSM_Permissions::verify_ajax( 'psm_import_export' );

		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		if ( ! isset( self::types()[ $type ] ) ) {
			PSM_Helpers::json_error( __( 'Choose what you want to import.', 'product-stock-management' ) );
		}
		$f = $_FILES['file'] ?? null; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $f || UPLOAD_ERR_OK !== (int) $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) ) {
			PSM_Helpers::json_error( __( 'No file received. Check the file and try again.', 'product-stock-management' ) );
		}
		if ( (int) $f['size'] > self::MAX_BYTES ) {
			PSM_Helpers::json_error( __( 'The file is larger than 10 MB. Split it and import in parts.', 'product-stock-management' ) );
		}
		$name = sanitize_file_name( $f['name'] );
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'csv', 'xlsx' ), true ) ) {
			PSM_Helpers::json_error( __( 'Only .csv and .xlsx files can be imported.', 'product-stock-management' ) );
		}
		if ( 'xlsx' === $ext && 'PK' !== substr( (string) file_get_contents( $f['tmp_name'], false, null, 0, 2 ), 0, 2 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			PSM_Helpers::json_error( __( 'This is not a valid .xlsx file.', 'product-stock-management' ) );
		}

		$rows = self::read_file( $f['tmp_name'], $ext );
		if ( is_wp_error( $rows ) ) {
			PSM_Helpers::json_error( $rows->get_error_message() );
		}
		$rows = array_values( array_filter( $rows, static fn( $r ) => '' !== implode( '', $r ) ) ); // drop blank lines.
		if ( count( $rows ) < 2 ) {
			PSM_Helpers::json_error( __( 'The file needs a header row and at least one data row.', 'product-stock-management' ) );
		}

		// Tolerate files exported from this plugin: skip the title / date-range rows
		// above the real header row and a trailing totals row.
		$h = self::locate_header( $type, $rows );
		if ( $h > 0 ) {
			$rows = array_slice( $rows, $h );
			$last = count( $rows ) - 1;
			if ( isset( $rows[ $last ][0] ) && 'total' === self::norm( (string) $rows[ $last ][0] ) ) {
				array_pop( $rows );
			}
		}

		$headers = array_slice( array_shift( $rows ), 0, 60 );
		if ( count( $rows ) > self::MAX_ROWS ) {
			PSM_Helpers::json_error( sprintf( __( 'Too many rows (limit %s). Split the file.', 'product-stock-management' ), number_format_i18n( self::MAX_ROWS ) ) );
		}

		self::purge_old();
		$token = bin2hex( random_bytes( 16 ) );
		self::save( $token, array( 'user' => get_current_user_id(), 'type' => $type, 'file' => $name, 'headers' => $headers, 'rows' => $rows, 'validated' => false ) );

		$fields = array();
		foreach ( self::fields( $type ) as $k => $d ) {
			$fields[] = array( 'key' => $k, 'label' => $d[0], 'required' => $d[1] );
		}
		PSM_Helpers::json_success( array(
			'token'   => $token,
			'headers' => $headers,
			'sample'  => array_slice( $rows, 0, 3 ),
			'total'   => count( $rows ),
			'fields'  => $fields,
			'suggest' => self::detect_mapping( $type, $headers ),
		) );
	}

	public static function ajax_validate(): void {
		PSM_Permissions::verify_ajax( 'psm_import_export' );
		list( $token, $st ) = self::state_for_request();

		$map  = self::request_mapping( $st );
		$mode = ( isset( $_POST['mode'] ) && 'update' === $_POST['mode'] ) ? 'update' : 'skip'; // phpcs:ignore WordPress.Security.NonceVerification
		foreach ( self::fields( $st['type'] ) as $k => $d ) {
			if ( $d[1] && '' === $map[ $k ] ) {
				PSM_Helpers::json_error( sprintf( __( 'Map a column to "%s".', 'product-stock-management' ), $d[0] ) );
			}
		}

		$ctx    = self::context( $st['type'], $mode );
		$count  = array( 'new' => 0, 'update' => 0, 'duplicate' => 0, 'error' => 0 );
		$errors = array();
		$preview = array();
		foreach ( $st['rows'] as $i => $row ) {
			$ctx['row'] = $i + 2;
			$r          = self::prepare( $st['type'], $row, $map, $ctx );
			++$count[ $r['status'] ];
			if ( 'error' === $r['status'] && count( $errors ) < 100 ) {
				$errors[] = array( 'row' => $i + 2, 'messages' => $r['errors'] );
			}
			if ( 'new' === $r['status'] && count( $preview ) < 8 ) {
				$preview[] = array_map( static fn( $v ) => is_scalar( $v ) || null === $v ? (string) $v : '', array_diff_key( $r['data'], array( 'new_category' => 1, 'image_id' => 1, 'description' => 1, 'category_id' => 1 ) ) );
			}
		}

		$st['map']       = $map;
		$st['mode']      = $mode;
		$st['validated'] = true;
		self::save( $token, $st );
		@unlink( self::dir() . $token . '.p.json' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions

		PSM_Helpers::json_success( array( 'total' => count( $st['rows'] ), 'counts' => $count, 'errors' => $errors, 'preview' => $preview, 'type' => $st['type'] ) );
	}

	public static function ajax_commit(): void {
		PSM_Permissions::verify_ajax( 'psm_import_export' );
		list( $token, $st ) = self::state_for_request();
		if ( empty( $st['validated'] ) ) {
			PSM_Helpers::json_error( __( 'Validate the file before importing.', 'product-stock-management' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		$pfile = self::dir() . $token . '.p.json';
		$prog  = is_file( $pfile ) ? json_decode( (string) file_get_contents( $pfile ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! is_array( $prog ) ) {
			$prog = array( 'next' => 0, 'ok' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => array(), 'done' => false );
		}
		$total  = count( $st['rows'] );
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $prog['done'] || $offset !== (int) $prog['next'] ) { // retry / double click: report where we are, never re-apply.
			PSM_Helpers::json_success( self::progress_payload( $prog, $total ) );
		}

		$slice        = array_slice( $st['rows'], $offset, self::CHUNK, true );
		$ctx          = self::context( $st['type'], $st['mode'] );
		$ctx['seen']  = (array) ( $prog['seen'] ?? array() ); // rows added by earlier chunks of this file.
		$res          = self::process_chunk( $st['type'], $slice, $offset, $st['map'], $ctx, $token );
		$prog['seen'] = $ctx['seen'];

		$prog['ok']      += $res['ok'];
		$prog['updated'] += $res['updated'];
		$prog['skipped'] += $res['skipped'];
		$prog['failed']  += $res['failed'];
		foreach ( $res['errors'] as $e ) {
			if ( count( $prog['errors'] ) < 300 ) {
				$prog['errors'][] = $e;
			}
		}
		$prog['next'] = min( $total, $offset + self::CHUNK );

		if ( $prog['next'] >= $total ) {
			$prog['done'] = true;
			global $wpdb;
			$wpdb->insert( PSM_Database::table( 'import_logs' ), array(
				'user_id' => get_current_user_id(), 'import_type' => $st['type'], 'file_name' => $st['file'], 'total_rows' => $total,
				'success_rows' => $prog['ok'] + $prog['updated'], 'failed_rows' => $prog['failed'],
				'error_details' => wp_json_encode( array( 'skipped_duplicates' => $prog['skipped'], 'errors' => $prog['errors'] ) ), 'created_at' => current_time( 'mysql' ),
			) );
			PSM_Audit_Log::log( 'import', sprintf( 'Import "%s" (%s): %d rows, %d added, %d updated, %d skipped, %d failed.', $st['file'], $st['type'], $total, $prog['ok'], $prog['updated'], $prog['skipped'], $prog['failed'] ) );
			wp_delete_file( self::dir() . $token . '.json' );
		}
		file_put_contents( $pfile, wp_json_encode( $prog ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( $prog['done'] ) {
			wp_delete_file( $pfile );
		}
		PSM_Helpers::json_success( self::progress_payload( $prog, $total ) );
	}

	private static function progress_payload( array $p, int $total ): array {
		return array(
			'done' => (bool) $p['done'], 'next' => (int) $p['next'], 'total' => $total, 'ok' => $p['ok'], 'updated' => $p['updated'],
			'skipped' => $p['skipped'], 'failed' => $p['failed'], 'errors' => array_slice( $p['errors'], 0, 100 ),
		);
	}

	/** @return array{ok:int,updated:int,skipped:int,failed:int,errors:array} */
	private static function process_chunk( string $type, array $slice, int $offset, array $map, array &$ctx, string $token ): array {
		global $wpdb;
		$r      = array( 'ok' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => array() );
		$ready  = array();
		foreach ( $slice as $i => $row ) {
			$ctx['row'] = $i + 2;
			$p          = self::prepare( $type, $row, $map, $ctx );
			if ( 'error' === $p['status'] ) {
				++$r['failed'];
				$r['errors'][] = array( 'row' => $i + 2, 'messages' => $p['errors'] );
			} elseif ( 'duplicate' === $p['status'] ) {
				++$r['skipped'];
			} else {
				$ready[ $i + 2 ] = $p;
			}
		}
		if ( ! $ready ) {
			return $r;
		}

		if ( 'shop_settings' === $type ) {
			$values = array();
			foreach ( $ready as $p ) {
				$values += $p['data'];
			}
			if ( $values && ! PSM_Settings::update( $values ) ) {
				$r['failed'] += count( $ready );
				$r['errors'][] = array( 'row' => $offset + 2, 'messages' => array( __( 'Database error while saving settings.', 'product-stock-management' ) ) );
				return $r;
			}
			$r['ok'] = count( $ready );
			return $r;
		}

		if ( 'stock_releases' === $type ) {
			$groups = array();
			foreach ( $ready as $rowno => $p ) {
				$d = $p['data'];
				$groups[ $d['date'] . '|' . $d['release_type'] . '|' . $d['customer'] . '|' . ( $d['payment_method'] ?? '' ) . '|' . $d['reference'] ][] = array( 'row' => $rowno, 'p' => $p );
			}
			foreach ( $groups as $gkey => $items ) {
				$d0     = $items[0]['p']['data'];
				$lines  = array_map( static fn( $it ) => array( 'product_id' => $it['p']['data']['product_id'], 'quantity' => $it['p']['data']['quantity'], 'unit_price' => $it['p']['data']['unit_price'], 'row' => $it['row'] ), $items );
				$common = array(
					'txn_date' => $d0['date'], 'release_type' => $d0['release_type'], 'payment_method' => $d0['payment_method'],
					'customer_id' => PSM_Transactions::resolve_party( 'customers', $d0['customer'] ),
					'reference_no' => $d0['reference'], 'notes' => $d0['notes'] ?: 'Imported from ' . $token,
				);
				$res = PSM_Transactions::record_batch( 'release', $lines, $common, substr( hash( 'sha256', $token . '|' . $offset . '|' . $gkey ), 0, 24 ) );
				if ( is_wp_error( $res ) ) {
					$r['failed'] += count( $items );
					$r['errors'][] = array( 'row' => $items[0]['row'], 'messages' => array_merge( array( $res->get_error_message() ), array_map( 'strval', (array) $res->get_error_data() ) ) );
				} else {
					$r['ok'] += count( $items );
				}
			}
			return $r;
		}

		if ( 'stock_entries' === $type ) {
			$groups = array();
			foreach ( $ready as $rowno => $p ) {
				$d = $p['data'];
				$groups[ $d['date'] . '|' . $d['supplier'] . '|' . $d['reference'] ][] = array( 'row' => $rowno, 'p' => $p );
			}
			foreach ( $groups as $gkey => $items ) {
				$d0     = $items[0]['p']['data'];
				$lines  = array_map( static fn( $it ) => array( 'product_id' => $it['p']['data']['product_id'], 'quantity' => $it['p']['data']['quantity'], 'unit_price' => $it['p']['data']['unit_price'], 'row' => $it['row'] ), $items );
				$common = array(
					'txn_date' => $d0['date'], 'supplier_id' => PSM_Transactions::resolve_party( 'suppliers', $d0['supplier'] ),
					'reference_no' => $d0['reference'], 'notes' => $d0['notes'] ?: 'Imported from ' . $token,
				);
				$res = PSM_Transactions::record_batch( 'entry', $lines, $common, substr( hash( 'sha256', $token . '|' . $offset . '|' . $gkey ), 0, 24 ) );
				if ( is_wp_error( $res ) ) {
					$r['failed'] += count( $items );
					$r['errors'][] = array( 'row' => $items[0]['row'], 'messages' => array_merge( array( $res->get_error_message() ), array_map( 'strval', (array) $res->get_error_data() ) ) );
				} else {
					$r['ok'] += count( $items );
				}
			}
			return $r;
		}

		$wpdb->query( 'START TRANSACTION' );
		foreach ( $ready as $rowno => $p ) {
			if ( 'opening_stock' === $type ) {
				$ok = self::set_opening_stock( (int) $p['data']['id'], (float) $p['data']['quantity'] );
			} elseif ( 'categories' === $type ) {
				$ok = PSM_Products::get_or_create_category( (string) $p['data']['name'] );
			} elseif ( 'update' === $p['status'] ) {
				$ok = self::update_product( $p['data'] );
			} else {
				$ok = PSM_Products::insert_product( $p['data'] );
			}
			if ( is_wp_error( $ok ) ) {
				++$r['failed'];
				$r['errors'][] = array( 'row' => $rowno, 'messages' => array( $ok->get_error_message() ) );
			} elseif ( 'update' === $p['status'] ) {
				++$r['updated'];
			} else {
				++$r['ok'];
			}
		}
		$wpdb->query( 'COMMIT' );
		return $r;
	}

	/** Update catalogue fields of an existing product. Stock quantities are never touched. */
	private static function update_product( array $d ) {
		global $wpdb;
		$id = (int) $d['id'];
		if ( '' !== $d['new_category'] ) {
			$d['category_id'] = PSM_Products::get_or_create_category( $d['new_category'] );
		}
		$row = array_diff_key( $d, array_flip( array( 'id', 'new_category', 'opening_stock', 'sku', 'image_id' ) ) );
		if ( '' === (string) $d['barcode'] ) {
			unset( $row['barcode'] ); // blank cell = leave as is.
		}
		$row['updated_at'] = current_time( 'mysql' );
		return false === $wpdb->update( PSM_Database::table( 'products' ), $row, array( 'id' => $id ) ) ? new WP_Error( 'psm_db', __( 'Database error while updating a product.', 'product-stock-management' ) ) : true;
	}

	private static function set_opening_stock( int $id, float $qty ) {
		global $wpdb;
		$p   = PSM_Database::table( 'products' );
		$t   = PSM_Database::table( 'stock_transactions' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, purchase_price FROM $p WHERE id = %d FOR UPDATE", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $row || (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE product_id = %d", $id ) ) > 0 ) { // phpcs:ignore WordPress.DB.PreparedSQL
			return new WP_Error( 'psm_hist', __( 'Product already has stock history.', 'product-stock-management' ) );
		}
		$now = current_time( 'mysql' );
		$ok  = $wpdb->update( $p, array( 'opening_stock' => $qty, 'current_stock' => $qty, 'updated_at' => $now ), array( 'id' => $id ) );
		$ok2 = $wpdb->insert( $t, array(
			'transaction_id' => PSM_Transactions::generate_id(), 'type' => 'opening', 'product_id' => $id, 'quantity' => $qty, 'previous_stock' => 0, 'updated_stock' => $qty,
			'unit_price' => $row->purchase_price, 'total_amount' => round( $qty * (float) $row->purchase_price, 2 ), 'notes' => 'Opening stock (import)',
			'user_id' => get_current_user_id(), 'txn_date' => current_time( 'Y-m-d' ), 'created_at' => $now,
		) );
		return ( false === $ok || ! $ok2 ) ? new WP_Error( 'psm_db', __( 'Database error while saving opening stock.', 'product-stock-management' ) ) : true;
	}

	/* ---------- Sample templates ---------- */

	public static function download_template(): void {
		PSM_Permissions::require_cap( 'psm_import_export' );
		check_admin_referer( 'psm_import_template' );
		$type   = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$format = ( isset( $_GET['format'] ) && 'xlsx' === $_GET['format'] ) ? 'xlsx' : 'csv'; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( self::types()[ $type ] ) ) {
			wp_die( esc_html__( 'Unknown template.', 'product-stock-management' ) );
		}
		$samples = array(
			'products'      => array( array( 'Name', 'SKU', 'Barcode', 'Category', 'Unit', 'Purchase price', 'Selling price', 'Opening stock', 'Minimum stock', 'Description', 'Status' ), array( 'Cold drink 600ml', 'CD-600', '8901234567890', 'Beverages', 'Bottle', '32', '45', '100', '20', 'Chilled soft drink', 'active' ), array( 'Mango juice 200ml', 'MJ-200', '', 'Beverages', 'Packet', '14', '20', '60', '10', '', 'active' ) ),
			'categories'    => array( array( 'Category name' ), array( 'Beverages' ), array( 'Dairy' ) ),
			'opening_stock' => array( array( 'SKU', 'Quantity' ), array( 'CD-600', '100' ), array( 'MJ-200', '60' ) ),
			'stock_entries' => array( array( 'SKU', 'Quantity', 'Purchase price', 'Entry date', 'Supplier', 'Reference', 'Notes' ), array( 'CD-600', '50', '32', current_time( 'Y-m-d' ), 'ABC Traders', 'CH-1001', '' ), array( 'MJ-200', '24', '14', current_time( 'Y-m-d' ), 'ABC Traders', 'CH-1001', '' ) ),
			'stock_releases' => array( array( 'SKU', 'Quantity', 'Release type', 'Selling price', 'Release date', 'Customer', 'Payment method', 'Reference', 'Notes' ), array( 'CD-600', '2', 'Sale', '45', current_time( 'Y-m-d' ), 'Walk-in customer', 'Cash', '', '' ), array( 'MJ-200', '1', 'Sale', '20', current_time( 'Y-m-d' ), 'Rahul', 'UPI', '', '' ) ),
			'shop_settings' => array( array( 'Setting', 'Value' ), array( 'shop_name', 'My Shop' ), array( 'shop_phone', '9876543210' ), array( 'currency_symbol', '₹' ), array( 'date_format', 'd-m-Y' ), array( 'low_stock_threshold', '10' ) ),
		);
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		$file = 'sample-' . $type . '.' . $format;
		if ( 'xlsx' === $format ) {
			require_once PSM_PATH . 'includes/vendor/simplexlsx/SimpleXLSXGen.php';
			$tmp  = wp_tempnam( 'psm-tpl' );
			$rows = $samples[ $type ];
			$rows[0] = array_map( static fn( $h ) => '<b>' . $h . '</b>', $rows[0] );
			\Shuchkin\SimpleXLSXGen::fromArray( $rows, 'Import' )->saveAs( $tmp );
			header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
			header( 'Content-Disposition: attachment; filename="' . $file . '"' );
			readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			wp_delete_file( $tmp );
		} else {
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $file . '"' );
			$o = fopen( 'php://output', 'w' );
			fwrite( $o, "\xEF\xBB\xBF" );
			foreach ( $samples[ $type ] as $r ) {
				fputcsv( $o, $r, ',', '"', '' );
			}
			fclose( $o );
		}
		exit;
	}
}
