<?php
defined( 'ABSPATH' ) || exit;

class PSM_Helpers {

	public static function units(): array {
		return array( 'Piece', 'Box', 'Kg', 'Gram', 'Liter', 'Millilitre', 'Packet', 'Dozen', 'Meter', 'Strip', 'Bottle', 'Carton' );
	}

	public static function release_types(): array {
		return array(
			'sale'         => __( 'Sale', 'product-stock-management' ),
			'internal_use' => __( 'Internal Use', 'product-stock-management' ),
			'damage'       => __( 'Damage', 'product-stock-management' ),
			'other'        => __( 'Other', 'product-stock-management' ),
		);
	}

	public static function payment_methods(): array {
		return array(
			'cash'          => __( 'Cash', 'product-stock-management' ),
			'upi'           => __( 'UPI', 'product-stock-management' ),
			'card'          => __( 'Card', 'product-stock-management' ),
			'bank_transfer' => __( 'Bank Transfer', 'product-stock-management' ),
			'credit'        => __( 'Credit', 'product-stock-management' ),
			'other'         => __( 'Other', 'product-stock-management' ),
		);
	}

	public static function money( $n ): string {
		return (string) PSM_Settings::get( 'currency_symbol', '₹' ) . number_format( (float) $n, 2 );
	}

	public static function qty( $n ): string {
		$s = number_format( (float) $n, 3, '.', '' );
		return rtrim( rtrim( $s, '0' ), '.' );
	}

	public static function datetime( string $mysql ): string {
		return mysql2date( PSM_Settings::get( 'date_format', 'd-m-Y' ) . ' ' . PSM_Settings::get( 'time_format', 'h:i A' ), $mysql );
	}

	public static function date( string $ymd ): string {
		return mysql2date( PSM_Settings::get( 'date_format', 'd-m-Y' ), $ymd );
	}

	/**
	 * Add a nonce to a URL. Unlike wp_nonce_url() the result is NOT HTML-escaped, so it can safely travel through JSON;
	 * escape it once with esc_url()/esc_attr() where it is printed.
	 */
	public static function nonce_url( string $url, string $action ): string {
		return add_query_arg( '_wpnonce', wp_create_nonce( $action ), $url );
	}

	/** Role name shown next to a user's name, for a list of role slugs. */
	public static function role_label( array $roles ): string {
		$known = PSM_Roles::labels() + array( 'administrator' => __( 'Administrator', 'product-stock-management' ) );
		foreach ( array_keys( $known ) as $slug ) {
			if ( in_array( $slug, $roles, true ) ) {
				return $known[ $slug ];
			}
		}
		$first = reset( $roles );
		$names = function_exists( 'wp_roles' ) ? wp_roles()->get_names() : array();
		return $first ? translate_user_role( $names[ $first ] ?? ucfirst( (string) $first ) ) : '';
	}

	/** @var array<int,string> per-request cache of labels for users that exist */
	private static array $label_cache = array();

	/** Forget cached labels (a user was added, renamed or changed role). */
	public static function flush_user_labels(): void {
		self::$label_cache = array();
	}

	/** "Malay Karmakar (Shop Keeper)" for a user id. */
	public static function user_label( $user_id, string $fallback = '' ): string {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return '' !== $fallback ? $fallback : '—';
		}
		if ( isset( self::$label_cache[ $user_id ] ) ) {
			return self::$label_cache[ $user_id ];
		}
		$u = get_userdata( $user_id );
		if ( ! $u ) { // not cached: the caller's fallback name may differ per row.
			return '' !== $fallback ? $fallback : __( '(deleted user)', 'product-stock-management' );
		}
		$role = self::role_label( (array) $u->roles );
		return self::$label_cache[ $user_id ] = ( '' !== $role ? $u->display_name . ' (' . $role . ')' : (string) $u->display_name );
	}

	/** Parse a numeric input. Returns null when not numeric. */
	public static function num( $v, int $dec = 3 ): ?float {
		if ( is_string( $v ) ) {
			$v = trim( $v );
		}
		if ( '' === $v || null === $v || ! is_numeric( $v ) ) {
			return null;
		}
		return round( (float) $v, $dec );
	}

	public static function valid_date( $d ): bool {
		if ( ! is_string( $d ) ) {
			return false;
		}
		$dt = DateTime::createFromFormat( '!Y-m-d', $d );
		return $dt && $dt->format( 'Y-m-d' ) === $d;
	}

	private static ?int $ob_level = null;

	/** Start an AJAX request: buffer output so stray PHP notices can never corrupt the JSON reply. */
	public static function begin_ajax(): void {
		global $wpdb;
		if ( null === self::$ob_level ) {
			self::$ob_level = ob_get_level();
			ob_start();
		}
		$wpdb->hide_errors();
	}

	private static function clean_output(): void {
		if ( null === self::$ob_level ) {
			return;
		}
		while ( ob_get_level() > self::$ob_level + 1 ) {
			ob_end_clean();
		}
		if ( ob_get_level() > self::$ob_level ) {
			ob_clean();
		}
	}

	public static function json_success( array $data = array() ): void {
		self::clean_output();
		wp_send_json_success( $data );
	}

	public static function json_error( string $message, array $errors = array(), int $status = 200 ): void {
		self::clean_output();
		wp_send_json_error( array( 'message' => $message, 'errors' => array_values( $errors ) ), $status );
	}
}
