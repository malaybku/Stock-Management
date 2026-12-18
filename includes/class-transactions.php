<?php
defined( 'ABSPATH' ) || exit;

/**
 * The stock ledger. All stock movement goes through record_batch(), which:
 *  - runs inside one DB transaction (all lines succeed or none do),
 *  - locks product rows (SELECT ... FOR UPDATE) so concurrent requests cannot oversell,
 *  - refuses negative stock,
 *  - rejects a repeated submission token (double-click / resubmit protection),
 *  - writes immutable ledger rows with previous/updated stock and the acting user.
 */
class PSM_Transactions {

	public static function hooks(): void {
		add_action( 'wp_ajax_psm_history_page', array( __CLASS__, 'ajax_page' ) );
	}

	/** Pagination bar whose links are paged in via AJAX (Daily activity history page). */
	public static function pager_html( int $paged, int $pages ): string {
		if ( $pages <= 1 ) {
			return '';
		}
		$paged = max( 1, min( $pages, $paged ) );
		$items = range( 1, $pages );
		if ( $pages > 7 ) {
			$items = array( 1 );
			$start = max( 2, $paged - 1 );
			$end   = min( $pages - 1, $paged + 1 );
			if ( $start > 2 ) {
				$items[] = 0;
			}
			for ( $i = $start; $i <= $end; $i++ ) {
				$items[] = $i;
			}
			if ( $end < $pages - 1 ) {
				$items[] = 0;
			}
			$items[] = $pages;
		}
		$out = '<ul class="pagination pagination-sm flex-wrap mb-0">';
		$out .= '<li class="page-item' . ( $paged <= 1 ? ' disabled' : '' ) . '"><a class="page-link" href="#" data-psm-page="' . (string) max( 1, $paged - 1 ) . '">&laquo;</a></li>';
		foreach ( $items as $n ) {
			if ( 0 === $n ) {
				$out .= '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
				continue;
			}
			$out .= '<li class="page-item' . ( $n === $paged ? ' active' : '' ) . '"><a class="page-link" href="#" data-psm-page="' . (string) $n . '">' . (string) $n . '</a></li>';
		}
		$out .= '<li class="page-item' . ( $paged >= $pages ? ' disabled' : '' ) . '"><a class="page-link" href="#" data-psm-page="' . (string) min( $pages, $paged + 1 ) . '">&raquo;</a></li>';
		return $out . '</ul>';
	}

	/** AJAX: one page of the transaction history table (Daily activity history page, wp-admin and front end). */
	public static function ajax_page(): void {
		PSM_Permissions::verify_ajax( 'psm_view_dashboard' );
		$type  = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$paged = max( 1, absint( $_POST['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$res   = self::query( array(
			'type'      => in_array( $type, array( 'entry', 'release' ), true ) ? $type : '',
			'date_from' => sanitize_text_field( wp_unslash( $_POST['from'] ?? '' ) ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'date_to'   => sanitize_text_field( wp_unslash( $_POST['to'] ?? '' ) ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'search'    => sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'user_id'   => absint( $_POST['user'] ?? 0 ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'page'      => $paged,
		) );
		$pages     = (int) ceil( $res['total'] / max( 1, (int) PSM_Settings::get( 'per_page', 20 ) ) );
		$fixed     = false;
		$can_print = current_user_can( 'psm_print' );
		ob_start();
		include PSM_PATH . 'admin/partials/history-rows.php';
		$tbody = (string) ob_get_clean();
		PSM_Helpers::json_success( array(
			'pages' => $pages,
			'tbody' => $tbody,
			'pager' => self::pager_html( $paged, $pages ),
		) );
	}

	public static function generate_id(): string {
		return (string) PSM_Settings::get( 'transaction_prefix', 'TXN-' ) . wp_date( 'ymd' ) . '-' . strtoupper( wp_generate_password( 7, false, false ) );
	}

	private static function generate_invoice_no(): string {
		global $wpdb;
		$t = PSM_Database::table( 'stock_transactions' );
		for ( $i = 0; $i < 5; $i++ ) {
			$no = (string) PSM_Settings::get( 'invoice_prefix', 'INV-' ) . wp_date( 'ymd' ) . '-' . wp_rand( 100000, 999999 );
			if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE invoice_no = %s LIMIT 1", $no ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL
				return $no;
			}
		}
		return $no . '-' . wp_rand( 10, 99 );
	}

	/** Find or create a customer/supplier by name (+phone for customers). Returns id or null. */
	public static function resolve_party( string $table, string $name, string $phone = '' ): ?int {
		global $wpdb;
		$name = trim( $name );
		if ( '' === $name ) {
			return null;
		}
		$tbl = PSM_Database::table( $table );
		if ( 'customers' === $table && '' !== $phone ) {
			$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $tbl WHERE name = %s AND phone = %s LIMIT 1", $name, $phone ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		} else {
			$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $tbl WHERE name = %s LIMIT 1", $name ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		if ( $id ) {
			return (int) $id;
		}
		$row = array( 'name' => $name, 'created_at' => current_time( 'mysql' ) );
		if ( '' !== $phone ) {
			$row['phone'] = $phone;
		}
		$wpdb->insert( $tbl, $row );
		return $wpdb->insert_id ? (int) $wpdb->insert_id : null;
	}

	/**
	 * Validate and normalise submitted line items.
	 *
	 * @return array|WP_Error  list of [product_id, quantity, unit_price|null]
	 */
	public static function parse_items( $raw, string $type ) {
		if ( ! is_array( $raw ) || empty( $raw ) ) {
			return new WP_Error( 'psm_items', __( 'Add at least one product.', 'product-stock-management' ) );
		}
		if ( count( $raw ) > 500 ) {
			return new WP_Error( 'psm_items', __( 'Too many rows in one submission (max 500).', 'product-stock-management' ) );
		}
		$out    = array();
		$errors = array();
		$n      = 0;
		foreach ( $raw as $row ) {
			++$n;
			if ( ! is_array( $row ) ) {
				continue;
			}
			$pid   = absint( $row['product_id'] ?? 0 );
			$qty   = PSM_Helpers::num( $row['quantity'] ?? null, 3 );
			$price = PSM_Helpers::num( $row['unit_price'] ?? null, 2 );
			if ( ! $pid ) {
				$errors[] = sprintf( __( 'Row %d: choose a product from the list.', 'product-stock-management' ), $n );
				continue;
			}
			if ( null === $qty || $qty <= 0 ) {
				$errors[] = sprintf( __( 'Row %d: quantity must be greater than zero.', 'product-stock-management' ), $n );
				continue;
			}
			if ( null !== $price && $price < 0 ) {
				$errors[] = sprintf( __( 'Row %d: price cannot be negative.', 'product-stock-management' ), $n );
				continue;
			}
			$out[] = array( 'product_id' => $pid, 'quantity' => $qty, 'unit_price' => $price, 'row' => $n );
		}
		if ( $errors ) {
			return new WP_Error( 'psm_items', __( 'Please fix the highlighted problems.', 'product-stock-management' ), $errors );
		}
		return $out;
	}

	/**
	 * Record a batch of entries or releases atomically.
	 *
	 * $common keys: txn_date, supplier_id, customer_id, reference_no, notes, release_type, payment_method
	 *
	 * @return array|WP_Error
	 */
	public static function record_batch( string $type, array $lines, array $common, string $token ) {
		global $wpdb;

		if ( ! in_array( $type, array( 'entry', 'release' ), true ) ) {
			return new WP_Error( 'psm_type', __( 'Invalid transaction type.', 'product-stock-management' ) );
		}
		$token = preg_replace( '/[^A-Za-z0-9]/', '', $token );
		if ( strlen( $token ) < 12 ) {
			return new WP_Error( 'psm_token', __( 'Your session form has expired. Please reload the page and try again.', 'product-stock-management' ) );
		}
		$batch_id = 'B-' . substr( $token, 0, 32 );
		$user_id  = get_current_user_id();
		$p        = PSM_Database::table( 'products' );
		$t        = PSM_Database::table( 'stock_transactions' );
		$now      = current_time( 'mysql' );
		$date     = $common['txn_date'] ?? current_time( 'Y-m-d' );
		$invoice  = ( 'release' === $type ) ? self::generate_invoice_no() : null;

		// Lock rows in a consistent order to avoid deadlocks; keep original row numbers for messages.
		usort( $lines, static fn( $a, $b ) => $a['product_id'] <=> $b['product_id'] );

		$wpdb->query( 'START TRANSACTION' );

		$errors = array();
		$saved  = array();
		$grand  = 0.0;
		$first  = true;

		foreach ( $lines as $line ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, name, sku, unit, current_stock, status, purchase_price, selling_price FROM $p WHERE id = %d FOR UPDATE", $line['product_id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL

			if ( $first ) {
				$first = false;
				$dup   = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE batch_id = %s LIMIT 1", $batch_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
				if ( $dup ) {
					$wpdb->query( 'ROLLBACK' );
					return new WP_Error( 'psm_duplicate', __( 'This form was already submitted. Reload the page to start a new one.', 'product-stock-management' ) );
				}
			}

			if ( ! $row ) {
				$errors[] = sprintf( __( 'Row %d: product not found.', 'product-stock-management' ), $line['row'] );
				continue;
			}
			if ( 'active' !== $row->status ) {
				$errors[] = sprintf( __( 'Row %1$d: %2$s is not active.', 'product-stock-management' ), $line['row'], $row->name );
				continue;
			}

			$prev = round( (float) $row->current_stock, 3 );
			$qty  = (float) $line['quantity'];

			if ( 'release' === $type ) {
				if ( $qty - $prev > 0.0004 ) {
					$errors[] = sprintf( __( 'Row %1$d: only %2$s %3$s of %4$s available.', 'product-stock-management' ), $line['row'], PSM_Helpers::qty( $prev ), $row->unit, $row->name );
					continue;
				}
				$new   = round( $prev - $qty, 3 );
				$price = null !== $line['unit_price'] ? $line['unit_price'] : (float) $row->selling_price;
			} else {
				$new   = round( $prev + $qty, 3 );
				$price = null !== $line['unit_price'] ? $line['unit_price'] : (float) $row->purchase_price;
			}
			if ( $new < 0 ) { // Final guard: never negative.
				$errors[] = sprintf( __( 'Row %d: stock cannot go below zero.', 'product-stock-management' ), $line['row'] );
				continue;
			}

			$total = round( $qty * $price, 2 );
			$grand += $total;

			$update = array( 'current_stock' => $new, 'updated_at' => $now );
			if ( 'entry' === $type && null !== $line['unit_price'] ) {
				$update['purchase_price'] = $price; // keep latest purchase price on the product.
			}
			if ( false === $wpdb->update( $p, $update, array( 'id' => $row->id ) ) ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'psm_db', __( 'Database error while updating stock. Nothing was saved.', 'product-stock-management' ) );
			}

			$txn_id = self::generate_id();
			$ok     = $wpdb->insert(
				$t,
				array(
					'transaction_id' => $txn_id,
					'batch_id'       => $batch_id,
					'type'           => $type,
					'product_id'     => $row->id,
					'quantity'       => $qty,
					'previous_stock' => $prev,
					'updated_stock'  => $new,
					'unit_price'     => $price,
					'total_amount'   => $total,
					'release_type'   => 'release' === $type ? ( $common['release_type'] ?? 'sale' ) : null,
					'payment_method' => 'release' === $type ? ( $common['payment_method'] ?? null ) : null,
					'invoice_no'     => $invoice,
					'reference_no'   => $common['reference_no'] ?? null,
					'customer_id'    => $common['customer_id'] ?? null,
					'supplier_id'    => $common['supplier_id'] ?? null,
					'notes'          => $common['notes'] ?? null,
					'user_id'        => $user_id,
					'txn_date'       => $date,
					'created_at'     => $now,
				)
			);
			if ( ! $ok ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'psm_db', __( 'Database error while saving the transaction. Nothing was saved.', 'product-stock-management' ) );
			}
			$saved[] = $txn_id;
		}

		if ( $errors ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'psm_validation', __( 'Nothing was saved. Please fix these problems:', 'product-stock-management' ), $errors );
		}

		$wpdb->query( 'COMMIT' );

		return array(
			'batch_id'     => $batch_id,
			'invoice_no'   => $invoice,
			'transactions' => $saved,
			'grand_total'  => round( $grand, 2 ),
		);
	}

	/**
	 * Ledger query for history tables. Users without psm_view_all_users only see their own rows.
	 *
	 * @return array{items:array,total:int}
	 */
	public static function query( array $a = array() ): array {
		global $wpdb;
		$t = PSM_Database::table( 'stock_transactions' );
		$p = PSM_Database::table( 'products' );

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $a['type'] ) && in_array( $a['type'], array( 'entry', 'release', 'opening', 'adjustment' ), true ) ) {
			$where[]  = 't.type = %s';
			$params[] = $a['type'];
		} elseif ( empty( $a['include_opening'] ) ) {
			$where[] = "t.type <> 'opening'";
		}
		$scope = PSM_Permissions::scope_user_ids(); // null = everyone; otherwise this user's own records (+ their team for a Manager).
		$want  = absint( $a['user_id'] ?? 0 );
		if ( null === $scope ) {
			if ( $want ) {
				$where[]  = 't.user_id = %d';
				$params[] = $want;
			}
		} elseif ( $want && ! in_array( $want, $scope, true ) ) {
			$where[] = '1 = 0'; // asking for someone outside the allowed scope returns nothing.
		} elseif ( $want ) {
			$where[]  = 't.user_id = %d';
			$params[] = $want;
		} else {
			$where[] = PSM_Permissions::scope_clause( 't.user_id', $params );
		}
		if ( ! empty( $a['date_from'] ) && PSM_Helpers::valid_date( $a['date_from'] ) ) {
			$where[]  = 't.txn_date >= %s';
			$params[] = $a['date_from'];
		}
		if ( ! empty( $a['date_to'] ) && PSM_Helpers::valid_date( $a['date_to'] ) ) {
			$where[]  = 't.txn_date <= %s';
			$params[] = $a['date_to'];
		}
		if ( ! empty( $a['product_id'] ) ) {
			$where[]  = 't.product_id = %d';
			$params[] = absint( $a['product_id'] );
		}
		if ( ! empty( $a['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $a['search'] ) . '%';
			$where[]  = '(p.name LIKE %s OR p.sku LIKE %s OR t.transaction_id LIKE %s OR t.invoice_no LIKE %s)';
			array_push( $params, $like, $like, $like, $like );
		}

		$w        = implode( ' AND ', $where );
		$per_page = max( 1, min( 200, (int) ( $a['per_page'] ?? PSM_Settings::get( 'per_page', 20 ) ) ) );
		$page     = max( 1, (int) ( $a['page'] ?? 1 ) );
		$offset   = ( $page - 1 ) * $per_page;

		$count_sql = "SELECT COUNT(*) FROM $t t JOIN $p p ON p.id = t.product_id WHERE $w"; // phpcs:ignore WordPress.DB.PreparedSQL
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL

		$sql = "SELECT t.*, p.name AS product_name, p.sku AS product_sku, p.unit AS product_unit, u.display_name AS user_name
			FROM $t t JOIN $p p ON p.id = t.product_id
			LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id
			WHERE $w ORDER BY t.id DESC LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL
		$items = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $params, array( $per_page, $offset ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL

		return array( 'items' => $items ?: array(), 'total' => $total );
	}
}
