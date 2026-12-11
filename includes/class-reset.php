<?php
defined( 'ABSPATH' ) || exit;

/**
 * Inventory reset (Super Admin only). Every operation needs: capability + nonce + typed confirmation + e-mail OTP,
 * runs in one database transaction, and is written to the audit log.
 *
 * The stock ledger keeps its invariant (current stock = sum of ledger rows) after every operation:
 * when history rows are deleted, a signed "balance carried forward" adjustment row is added per product.
 */
class PSM_Reset {

	const PHRASE = 'RESET';

	public static function hooks(): void {
		add_action( 'wp_ajax_psm_reset_request', array( __CLASS__, 'ajax_request' ) );
		add_action( 'wp_ajax_psm_reset_verify', array( __CLASS__, 'ajax_verify' ) );
	}

	public static function ops(): array {
		return array(
			'quantities' => array( __( 'Reset stock quantities', 'product-stock-management' ), __( 'Sets the stock of every product to zero. Each change is recorded as an adjustment, so history stays intact.', 'product-stock-management' ) ),
			'entries'    => array( __( 'Reset stock entry history', 'product-stock-management' ), __( 'Permanently deletes all stock entry records. Current stock levels do not change.', 'product-stock-management' ) ),
			'releases'   => array( __( 'Reset stock release history', 'product-stock-management' ), __( 'Permanently deletes all stock release records, including sales and invoices. Current stock levels do not change.', 'product-stock-management' ) ),
			'sales'      => array( __( 'Reset sales records', 'product-stock-management' ), __( 'Permanently deletes releases of type "Sale" (and their invoices). Other releases and stock levels are kept.', 'product-stock-management' ) ),
			'all'        => array( __( 'Reset ALL inventory data', 'product-stock-management' ), __( 'Permanently deletes every product, category, customer, supplier, stock transaction and import log. Settings, users and the audit log are kept.', 'product-stock-management' ) ),
		);
	}

	private static function read_op(): string {
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( self::ops()[ $op ] ) ) {
			PSM_Helpers::json_error( __( 'Choose a reset operation.', 'product-stock-management' ) );
		}
		return $op;
	}

	public static function ajax_request(): void {
		PSM_Permissions::verify_ajax( 'psm_reset_inventory' );
		$op = self::read_op();

		$phrase = isset( $_POST['phrase'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['phrase'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( self::PHRASE !== $phrase || empty( $_POST['backup'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			PSM_Helpers::json_error( __( 'Tick the backup box and type RESET to continue.', 'product-stock-management' ) );
		}
		$to = PSM_Email::recipient();
		if ( '' === $to ) {
			PSM_Helpers::json_error( __( 'Set a valid shop e-mail address in Email Settings first. The code is sent there.', 'product-stock-management' ) );
		}
		$res = PSM_OTP::issue( get_current_user_id(), 'reset_' . $op, $to, __( 'Inventory reset verification code', 'product-stock-management' ) . ' — ' . PSM_Settings::get( 'shop_name' ), strtolower( self::ops()[ $op ][0] ) );
		if ( is_wp_error( $res ) ) {
			PSM_Helpers::json_error( $res->get_error_message(), array(), 200 );
		}
		PSM_Audit_Log::log( 'inventory_reset_requested', sprintf( 'Verification code requested for "%s".', self::ops()[ $op ][0] ) );
		PSM_Helpers::json_success( array(
			'message'  => sprintf( __( 'A 6-digit code was sent to %s. It is valid for 5 minutes.', 'product-stock-management' ), self::mask( $to ) ),
			'cooldown' => $res['cooldown'],
		) );
	}

	public static function ajax_verify(): void {
		PSM_Permissions::verify_ajax( 'psm_reset_inventory' );
		$op   = self::read_op();
		$code = isset( $_POST['otp'] ) ? preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_POST['otp'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		$ok = PSM_OTP::verify( get_current_user_id(), 'reset_' . $op, (string) $code );
		if ( is_wp_error( $ok ) ) {
			PSM_Audit_Log::log( 'inventory_reset_denied', sprintf( 'Reset "%s" refused: %s', $op, $ok->get_error_message() ) );
			PSM_Helpers::json_error( $ok->get_error_message() );
		}

		$res = self::perform( $op );
		if ( is_wp_error( $res ) ) {
			PSM_Audit_Log::log( 'inventory_reset_failed', sprintf( 'Reset "%s" FAILED: %s', $op, $res->get_error_message() ) );
			PSM_Helpers::json_error( $res->get_error_message() );
		}
		PSM_Audit_Log::log( 'inventory_reset', sprintf( 'Reset "%s" completed. %s', self::ops()[ $op ][0], $res ) );
		PSM_Helpers::json_success( array( 'message' => self::ops()[ $op ][0] . ': ' . $res ) );
	}

	private static function mask( string $email ): string {
		list( $u, $d ) = explode( '@', $email ) + array( '', '' );
		return mb_substr( $u, 0, 2 ) . str_repeat( '*', max( 2, mb_strlen( $u ) - 2 ) ) . '@' . $d;
	}

	/** @return string|WP_Error summary */
	private static function perform( string $op ) {
		global $wpdb;
		$p = PSM_Database::table( 'products' );
		$t = PSM_Database::table( 'stock_transactions' );

		$wpdb->query( 'START TRANSACTION' );
		try {
			self::q( "SELECT id FROM $p FOR UPDATE" ); // block stock movements while resetting.

			switch ( $op ) {
				case 'quantities':
					$n = self::zero_stock();
					break;
				case 'entries':
					$n = self::q( "DELETE FROM $t WHERE type = 'entry'" ) . ' entry records deleted; ' . self::carry_forward() . ' products rebalanced.';
					break;
				case 'releases':
					$n = self::q( "DELETE FROM $t WHERE type = 'release'" ) . ' release records deleted; ' . self::carry_forward() . ' products rebalanced.';
					break;
				case 'sales':
					$n = self::q( "DELETE FROM $t WHERE type = 'release' AND release_type = 'sale'" ) . ' sale records deleted; ' . self::carry_forward() . ' products rebalanced.';
					break;
				case 'all':
					$counts = array();
					foreach ( array( 'stock_transactions', 'products', 'categories', 'customers', 'suppliers', 'import_logs' ) as $tbl ) {
						$counts[] = self::q( 'DELETE FROM ' . PSM_Database::table( $tbl ) ) . ' ' . str_replace( '_', ' ', $tbl );
					}
					$n = 'Deleted: ' . implode( ', ', $counts ) . '.';
					break;
				default:
					throw new RuntimeException( 'Unknown operation.' );
			}
			$wpdb->query( 'COMMIT' );
			return (string) $n;
		} catch ( Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'psm_db', __( 'Nothing was changed because of a database error: ', 'product-stock-management' ) . $e->getMessage() );
		}
	}

	/** Run a statement; any failure aborts the whole reset. */
	private static function q( string $sql ): int {
		global $wpdb;
		$r = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( false === $r ) {
			throw new RuntimeException( $wpdb->last_error ?: 'Database error' );
		}
		return (int) $r;
	}

	private static function ins( string $table, array $row ): void {
		global $wpdb;
		if ( ! $wpdb->insert( $table, $row ) ) {
			throw new RuntimeException( $wpdb->last_error ?: 'Insert failed' );
		}
	}

	private static function upd( string $table, array $row, array $where ): void {
		global $wpdb;
		if ( false === $wpdb->update( $table, $row, $where ) ) {
			throw new RuntimeException( $wpdb->last_error ?: 'Update failed' );
		}
	}

	private static function new_id( string $tag, int $product_id, string $salt ): string {
		return PSM_Settings::get( 'transaction_prefix', 'TXN-' ) . $tag . '-' . $salt . '-' . $product_id;
	}

	/** Stock of every product to zero, recorded as signed adjustments. */
	private static function zero_stock(): string {
		global $wpdb;
		$p    = PSM_Database::table( 'products' );
		$t    = PSM_Database::table( 'stock_transactions' );
		$now  = current_time( 'mysql' );
		$salt = strtoupper( wp_generate_password( 5, false, false ) );
		$n    = 0;
		foreach ( (array) $wpdb->get_results( "SELECT id, current_stock, purchase_price FROM $p WHERE current_stock <> 0" ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$cur = (float) $r->current_stock;
			self::ins( $t, array(
				'transaction_id' => self::new_id( 'RST', (int) $r->id, $salt ), 'type' => 'adjustment', 'product_id' => $r->id, 'quantity' => -$cur, 'previous_stock' => $cur, 'updated_stock' => 0,
				'unit_price' => $r->purchase_price, 'total_amount' => round( -$cur * (float) $r->purchase_price, 2 ), 'notes' => 'Inventory reset: stock quantity set to zero',
				'user_id' => get_current_user_id(), 'txn_date' => current_time( 'Y-m-d' ), 'created_at' => $now,
			) );
			self::upd( $p, array( 'current_stock' => 0, 'updated_at' => $now ), array( 'id' => $r->id ) );
			++$n;
		}
		return sprintf( '%d products set to zero stock.', $n );
	}

	/** After deleting ledger rows: add one adjustment per product so ledger sum equals current stock again. */
	private static function carry_forward(): int {
		global $wpdb;
		$p    = PSM_Database::table( 'products' );
		$t    = PSM_Database::table( 'stock_transactions' );
		$now  = current_time( 'mysql' );
		$salt = strtoupper( wp_generate_password( 5, false, false ) );

		$net = array();
		foreach ( (array) $wpdb->get_results( "SELECT product_id, SUM(IF(type = 'release', -quantity, quantity)) AS net FROM $t GROUP BY product_id" ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$net[ (int) $r->product_id ] = (float) $r->net;
		}
		$n = 0;
		foreach ( (array) $wpdb->get_results( "SELECT id, current_stock FROM $p" ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$left = $net[ (int) $r->id ] ?? 0.0;
			$diff = round( (float) $r->current_stock - $left, 3 );
			if ( abs( $diff ) < 0.0004 ) {
				continue;
			}
			self::ins( $t, array(
				'transaction_id' => self::new_id( 'CF', (int) $r->id, $salt ), 'type' => 'adjustment', 'product_id' => $r->id, 'quantity' => $diff, 'previous_stock' => $left,
				'updated_stock' => (float) $r->current_stock, 'unit_price' => 0, 'total_amount' => 0, 'notes' => 'Balance carried forward after history reset',
				'user_id' => get_current_user_id(), 'txn_date' => current_time( 'Y-m-d' ), 'created_at' => $now,
			) );
			++$n;
		}
		return $n;
	}
}
