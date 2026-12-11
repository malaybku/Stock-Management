<?php
defined( 'ABSPATH' ) || exit;

class PSM_Products {

	public static function hooks(): void {
		add_action( 'wp_ajax_psm_product_save', array( __CLASS__, 'ajax_save' ) );
		add_action( 'wp_ajax_psm_product_delete', array( __CLASS__, 'ajax_delete' ) );
		add_action( 'wp_ajax_psm_products_bulk_save', array( __CLASS__, 'ajax_bulk_save' ) );
		add_action( 'wp_ajax_psm_product_search', array( __CLASS__, 'ajax_search' ) );
	}

	/* ---------- Reads ---------- */

	public static function get( int $id ) {
		global $wpdb;
		$p = PSM_Database::table( 'products' );
		$c = PSM_Database::table( 'categories' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT p.*, c.name AS category_name FROM $p p LEFT JOIN $c c ON c.id = p.category_id WHERE p.id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Next free auto-generated SKU: prefix + 6-digit counter (SKU-000042). Always editable by the user.
	 *
	 * @param string[] $reserved SKUs already handed out in the current batch.
	 */
	public static function next_sku( array $reserved = array() ): string {
		global $wpdb;
		$p      = PSM_Database::table( 'products' );
		$prefix = (string) PSM_Settings::get( 'sku_prefix', 'SKU-' );
		$taken  = array_fill_keys( array_map( 'strtolower', $reserved ), true );

		$n = 0;
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT sku FROM $p WHERE sku LIKE %s ORDER BY id DESC LIMIT 200", $wpdb->esc_like( $prefix ) . '%' ) ) as $sku ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$tail = substr( (string) $sku, strlen( $prefix ) );
			if ( '' !== $tail && ctype_digit( $tail ) ) {
				$n = max( $n, (int) $tail );
			}
		}
		for ( $i = 0; $i < 10000; $i++ ) {
			++$n;
			$candidate = $prefix . str_pad( (string) $n, 6, '0', STR_PAD_LEFT );
			if ( isset( $taken[ strtolower( $candidate ) ] ) ) {
				continue;
			}
			if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $p WHERE sku = %s LIMIT 1", $candidate ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL
				return $candidate;
			}
		}
		return $prefix . strtoupper( wp_generate_password( 8, false, false ) );
	}

	/**
	 * Average purchase price = total cost of everything bought / total quantity bought
	 * (stock entries and opening stock, weighted by quantity). Rows with no price are ignored because their cost is unknown.
	 *
	 * @return float|null null when the product has no priced purchases yet.
	 */
	public static function average_cost( int $product_id ): ?float {
		global $wpdb;
		$t   = PSM_Database::table( 'stock_transactions' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(quantity * unit_price) AS cost, SUM(quantity) AS qty FROM $t WHERE product_id = %d AND type IN ('entry','opening') AND unit_price > 0 AND quantity > 0", $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $row || (float) $row->qty <= 0 ) {
			return null;
		}
		return round( (float) $row->cost / (float) $row->qty, 2 );
	}

	public static function categories(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT id, name FROM ' . PSM_Database::table( 'categories' ) . ' ORDER BY name ASC' ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/** @return array{items:array,total:int} */
	public static function query( array $a = array() ): array {
		global $wpdb;
		$p = PSM_Database::table( 'products' );
		$c = PSM_Database::table( 'categories' );

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $a['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $a['search'] ) . '%';
			$where[]  = '(p.name LIKE %s OR p.sku LIKE %s OR p.barcode LIKE %s)';
			array_push( $params, $like, $like, $like );
		}
		if ( ! empty( $a['category_id'] ) ) {
			$where[]  = 'p.category_id = %d';
			$params[] = absint( $a['category_id'] );
		}
		if ( ! empty( $a['status'] ) && in_array( $a['status'], array( 'active', 'inactive' ), true ) ) {
			$where[]  = 'p.status = %s';
			$params[] = $a['status'];
		}
		if ( 'out' === ( $a['stock'] ?? '' ) ) {
			$where[] = 'p.current_stock <= 0';
		} elseif ( 'low' === ( $a['stock'] ?? '' ) ) {
			$thr      = (float) PSM_Settings::get( 'low_stock_threshold', 10 );
			$where[]  = 'p.current_stock > 0 AND p.current_stock <= IF(p.min_stock > 0, p.min_stock, %f)';
			$params[] = $thr;
		}

		$cols    = array( 'name' => 'p.name', 'sku' => 'p.sku', 'stock' => 'p.current_stock', 'price' => 'p.selling_price', 'created' => 'p.created_at', 'id' => 'p.id' );
		$orderby = $cols[ $a['orderby'] ?? 'id' ] ?? 'p.id';
		$order   = 'ASC' === strtoupper( $a['order'] ?? 'DESC' ) ? 'ASC' : 'DESC';

		$per_page = max( 1, min( 200, (int) ( $a['per_page'] ?? PSM_Settings::get( 'per_page', 20 ) ) ) );
		$page     = max( 1, (int) ( $a['page'] ?? 1 ) );
		$w        = implode( ' AND ', $where );

		$count = "SELECT COUNT(*) FROM $p p WHERE $w"; // phpcs:ignore WordPress.DB.PreparedSQL
		$total = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count, $params ) ) : $wpdb->get_var( $count ) ); // phpcs:ignore WordPress.DB.PreparedSQL

		$sql   = "SELECT p.*, c.name AS category_name FROM $p p LEFT JOIN $c c ON c.id = p.category_id WHERE $w ORDER BY $orderby $order LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL
		$items = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $params, array( $per_page, ( $page - 1 ) * $per_page ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL

		return array( 'items' => $items ?: array(), 'total' => $total );
	}

	/* ---------- Validation ---------- */

	/**
	 * @return array|WP_Error clean data, or WP_Error whose data is a list of messages.
	 */
	public static function sanitize( array $raw, int $id = 0, bool $check_sku = true ) {
		global $wpdb;
		$errors = array();
		$p      = PSM_Database::table( 'products' );

		$name = mb_substr( sanitize_text_field( $raw['name'] ?? '' ), 0, 255 );
		$sku  = mb_substr( trim( sanitize_text_field( $raw['sku'] ?? '' ) ), 0, 100 );
		if ( '' === $name ) {
			$errors[] = __( 'Product name is required.', 'product-stock-management' );
		}
		if ( '' === $sku ) {
			$errors[] = __( 'SKU / product code is required.', 'product-stock-management' );
		} elseif ( $check_sku && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $p WHERE sku = %s AND id <> %d LIMIT 1", $sku, $id ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$errors[] = sprintf( __( 'SKU "%s" already exists.', 'product-stock-management' ), $sku );
		}

		$num = static function ( $key, $dec, $label ) use ( $raw, &$errors ) {
			$v = PSM_Helpers::num( $raw[ $key ] ?? 0, $dec );
			if ( ( '' !== ( $raw[ $key ] ?? '' ) ) && ( null === $v || $v < 0 ) ) {
				$errors[] = sprintf( __( '%s must be a number of zero or more.', 'product-stock-management' ), $label );
				return 0.0;
			}
			return (float) $v;
		};

		$status = sanitize_key( $raw['status'] ?? 'active' );
		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			$status = 'active';
		}

		$data = array(
			'name'           => $name,
			'sku'            => $sku,
			'barcode'        => mb_substr( sanitize_text_field( $raw['barcode'] ?? '' ), 0, 100 ) ?: null,
			'description'    => sanitize_textarea_field( $raw['description'] ?? '' ),
			'unit'           => mb_substr( sanitize_text_field( $raw['unit'] ?? '' ), 0, 40 ) ?: (string) PSM_Settings::get( 'default_unit', 'Piece' ),
			'purchase_price' => $num( 'purchase_price', 2, __( 'Purchase price', 'product-stock-management' ) ),
			'selling_price'  => $num( 'selling_price', 2, __( 'Selling price', 'product-stock-management' ) ),
			'opening_stock'  => $num( 'opening_stock', 3, __( 'Opening stock', 'product-stock-management' ) ),
			'min_stock'      => $num( 'min_stock', 3, __( 'Minimum stock level', 'product-stock-management' ) ),
			'image_id'       => absint( $raw['image_id'] ?? 0 ),
			'status'         => $status,
			'category_id'    => absint( $raw['category_id'] ?? 0 ),
			'new_category'   => mb_substr( sanitize_text_field( $raw['new_category'] ?? '' ), 0, 190 ),
		);

		if ( $data['image_id'] && 'attachment' !== get_post_type( $data['image_id'] ) ) {
			$data['image_id'] = 0;
		}
		return $errors ? new WP_Error( 'psm_product', implode( ' ', $errors ), $errors ) : $data;
	}

	public static function get_or_create_category( string $name ): int {
		global $wpdb;
		$t    = PSM_Database::table( 'categories' );
		$slug = sanitize_title( $name );
		if ( '' === $slug ) {
			return 0;
		}
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE slug = %s", $slug ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $id ) {
			return (int) $id;
		}
		$wpdb->insert( $t, array( 'name' => $name, 'slug' => $slug, 'created_at' => current_time( 'mysql' ) ) );
		return (int) $wpdb->insert_id;
	}

	/* ---------- Writes ---------- */

	/** Insert product (+ opening ledger row). Caller manages the DB transaction. Returns id or WP_Error. */
	public static function insert_product( array $d ) {
		global $wpdb;
		$now = current_time( 'mysql' );

		if ( '' !== $d['new_category'] ) {
			$d['category_id'] = self::get_or_create_category( $d['new_category'] );
		}
		unset( $d['new_category'] );

		$row = array_merge(
			$d,
			array(
				'current_stock' => $d['opening_stock'],
				'created_by'    => get_current_user_id(),
				'created_at'    => $now,
				'updated_at'    => $now,
			)
		);
		if ( ! $wpdb->insert( PSM_Database::table( 'products' ), $row ) ) {
			return new WP_Error( 'psm_db', sprintf( __( 'Could not save "%s" (duplicate SKU or database error).', 'product-stock-management' ), $d['sku'] ) );
		}
		$pid = (int) $wpdb->insert_id;

		if ( $d['opening_stock'] > 0 ) {
			$ok = $wpdb->insert(
				PSM_Database::table( 'stock_transactions' ),
				array(
					'transaction_id' => PSM_Transactions::generate_id(),
					'type'           => 'opening',
					'product_id'     => $pid,
					'quantity'       => $d['opening_stock'],
					'previous_stock' => 0,
					'updated_stock'  => $d['opening_stock'],
					'unit_price'     => $d['purchase_price'],
					'total_amount'   => round( $d['opening_stock'] * $d['purchase_price'], 2 ),
					'notes'          => 'Opening stock',
					'user_id'        => get_current_user_id(),
					'txn_date'       => current_time( 'Y-m-d' ),
					'created_at'     => $now,
				)
			);
			if ( ! $ok ) {
				return new WP_Error( 'psm_db', __( 'Could not record opening stock.', 'product-stock-management' ) );
			}
		}
		return $pid;
	}

	/* ---------- AJAX ---------- */

	public static function ajax_save(): void {
		PSM_Permissions::verify_ajax( 'psm_manage_products' );
		global $wpdb;

		$id   = absint( $_POST['id'] ?? 0 );
		$raw  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		if ( 0 === $id && '' === trim( (string) ( $raw['sku'] ?? '' ) ) ) {
			$raw['sku'] = self::next_sku(); // blank code on a new product: generate one.
		}
		$data = self::sanitize( $raw, $id );
		if ( is_wp_error( $data ) ) {
			PSM_Helpers::json_error( __( 'Please fix the following:', 'product-stock-management' ), (array) $data->get_error_data() );
		}

		if ( 0 === $id ) {
			$wpdb->query( 'START TRANSACTION' );
			$pid = self::insert_product( $data );
			if ( is_wp_error( $pid ) ) {
				$wpdb->query( 'ROLLBACK' );
				PSM_Helpers::json_error( $pid->get_error_message() );
			}
			$wpdb->query( 'COMMIT' );
			PSM_Audit_Log::log( 'product_added', sprintf( 'Product added: %s (SKU %s), opening stock %s.', $data['name'], $data['sku'], PSM_Helpers::qty( $data['opening_stock'] ) ) );
			PSM_Helpers::json_success( array( 'message' => __( 'Product added.', 'product-stock-management' ), 'id' => $pid ) );
		}

		if ( ! self::get( $id ) ) {
			PSM_Helpers::json_error( __( 'Product not found.', 'product-stock-management' ) );
		}
		if ( '' !== $data['new_category'] ) {
			$data['category_id'] = self::get_or_create_category( $data['new_category'] );
		}
		// Stock figures are never edited directly: they only change through the ledger.
		unset( $data['new_category'], $data['opening_stock'] );
		$data['updated_at'] = current_time( 'mysql' );

		if ( false === $wpdb->update( PSM_Database::table( 'products' ), $data, array( 'id' => $id ) ) ) {
			PSM_Helpers::json_error( __( 'Database error. Product was not updated.', 'product-stock-management' ) );
		}
		PSM_Audit_Log::log( 'product_edited', sprintf( 'Product edited: %s (SKU %s).', $data['name'], $data['sku'] ) );
		PSM_Helpers::json_success( array( 'message' => __( 'Product updated.', 'product-stock-management' ), 'id' => $id ) );
	}

	public static function ajax_delete(): void {
		PSM_Permissions::verify_ajax( 'psm_delete_products' );
		global $wpdb;

		$id      = absint( $_POST['id'] ?? 0 );
		$product = self::get( $id );
		if ( ! $product ) {
			PSM_Helpers::json_error( __( 'Product not found.', 'product-stock-management' ) );
		}
		$t = PSM_Database::table( 'stock_transactions' );

		$wpdb->query( 'START TRANSACTION' );
		$wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . PSM_Database::table( 'products' ) . ' WHERE id = %d FOR UPDATE', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$history = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE product_id = %d AND type <> 'opening'", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $history > 0 ) {
			$wpdb->query( 'ROLLBACK' );
			PSM_Helpers::json_error( __( 'This product has stock history, which must be kept. Set its status to Inactive instead.', 'product-stock-management' ) );
		}
		$wpdb->delete( $t, array( 'product_id' => $id, 'type' => 'opening' ) );
		if ( ! $wpdb->delete( PSM_Database::table( 'products' ), array( 'id' => $id ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			PSM_Helpers::json_error( __( 'Database error. Product was not deleted.', 'product-stock-management' ) );
		}
		$wpdb->query( 'COMMIT' );

		PSM_Audit_Log::log( 'product_deleted', sprintf( 'Product deleted: %s (SKU %s).', $product->name, $product->sku ) );
		PSM_Helpers::json_success( array( 'message' => __( 'Product deleted.', 'product-stock-management' ) ) );
	}

	/** Spreadsheet-style bulk add. Valid rows are saved together; invalid rows are reported back. */
	public static function ajax_bulk_save(): void {
		PSM_Permissions::verify_ajax( 'psm_bulk_operations' );
		PSM_Permissions::require_cap( 'psm_manage_products' );
		global $wpdb;

		$rows = wp_unslash( $_POST['rows'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! is_array( $rows ) || empty( $rows ) ) {
			PSM_Helpers::json_error( __( 'No product rows submitted.', 'product-stock-management' ) );
		}
		if ( count( $rows ) > 300 ) {
			PSM_Helpers::json_error( __( 'Maximum 300 rows per bulk submission.', 'product-stock-management' ) );
		}

		$errors = array();
		$valid  = array();
		$seen   = array();
		$typed  = array(); // every code typed anywhere in the batch: generated codes must never collide with these.
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && '' !== trim( (string) ( $row['sku'] ?? '' ) ) ) {
				$typed[] = trim( (string) $row['sku'] );
			}
		}
		$generated = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$idx   = absint( $row['idx'] ?? 0 );
			$label = sprintf( __( 'Row %d', 'product-stock-management' ), $idx + 1 );
			if ( '' === trim( (string) ( $row['sku'] ?? '' ) ) && '' !== trim( (string) ( $row['name'] ?? '' ) ) ) {
				$row['sku']  = self::next_sku( array_merge( $typed, $generated, array_keys( $seen ) ) ); // blank code: generate one not used anywhere in this batch.
				$generated[] = $row['sku'];
			}
			$d     = self::sanitize( $row );
			if ( is_wp_error( $d ) ) {
				foreach ( (array) $d->get_error_data() as $m ) {
					$errors[] = $label . ': ' . $m;
				}
				continue;
			}
			$key = strtolower( $d['sku'] );
			if ( isset( $seen[ $key ] ) ) {
				$errors[] = $label . ': ' . sprintf( __( 'SKU "%s" is repeated in this batch.', 'product-stock-management' ), $d['sku'] );
				continue;
			}
			$seen[ $key ]  = true;
			$valid[ $idx ] = $d;
		}

		$saved = array();
		if ( $valid ) {
			$wpdb->query( 'START TRANSACTION' );
			foreach ( $valid as $idx => $d ) {
				$pid = self::insert_product( $d );
				if ( is_wp_error( $pid ) ) {
					$wpdb->query( 'ROLLBACK' );
					PSM_Helpers::json_error( $pid->get_error_message() . ' ' . __( 'No products from this batch were saved.', 'product-stock-management' ), $errors );
				}
				$saved[] = $idx;
			}
			$wpdb->query( 'COMMIT' );
			PSM_Audit_Log::log( 'bulk_product_add', sprintf( 'Bulk product add: %d saved, %d rejected.', count( $saved ), count( $errors ) ) );
		}

		PSM_Helpers::json_success(
			array(
				'message' => sprintf( __( '%1$d product(s) saved, %2$d row problem(s).', 'product-stock-management' ), count( $saved ), count( $errors ) ),
				'saved'   => $saved,
				'errors'  => $errors,
			)
		);
	}

	public static function ajax_search(): void {
		PSM_Permissions::verify_ajax( 'psm_view_products' );
		global $wpdb;

		$term  = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
		$limit = max( 1, min( 50, absint( $_POST['limit'] ?? 15 ) ) );
		$p     = PSM_Database::table( 'products' );
		$like  = '%' . $wpdb->esc_like( $term ) . '%';

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, name, sku, barcode, unit, current_stock, purchase_price, selling_price FROM $p WHERE status = 'active' AND (name LIKE %s OR sku LIKE %s OR barcode = %s) ORDER BY name ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL
				$like,
				$like,
				$term,
				$limit
			)
		);
		PSM_Helpers::json_success( array( 'products' => $rows ?: array() ) );
	}
}
