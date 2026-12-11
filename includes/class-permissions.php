<?php
defined( 'ABSPATH' ) || exit;

/** Central server-side permission helpers. Never rely on hidden menus alone. */
class PSM_Permissions {

	/** @var array<string,?array> per-request cache of scope_user_ids() */
	private static array $scope_cache = array();

	public static function can( string $cap ): bool {
		return is_user_logged_in() && current_user_can( $cap );
	}

	/** Gate for page renderers and admin-post handlers. */
	public static function require_cap( string $cap ): void {
		if ( ! self::can( $cap ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'product-stock-management' ), '', array( 'response' => 403 ) );
		}
	}

	/** Gate for AJAX handlers: nonce + capability, JSON error on failure. */
	public static function verify_ajax( string $cap, string $nonce_action = 'psm_ajax', string $nonce_field = 'nonce' ): void {
		PSM_Helpers::begin_ajax();
		if ( ! check_ajax_referer( $nonce_action, $nonce_field, false ) ) {
			PSM_Helpers::json_error( __( 'Security check failed. Please refresh the page and try again.', 'product-stock-management' ), array(), 403 );
		}
		if ( ! self::can( $cap ) ) {
			PSM_Helpers::json_error( __( 'Permission denied.', 'product-stock-management' ), array(), 403 );
		}
	}

	/** Whether the current user may see every user's records (Super Admin / WordPress administrator). */
	public static function can_view_all_users(): bool {
		return self::can( 'psm_view_all_users' );
	}

	/**
	 * Which users' records the current user may see.
	 *  - null  : everyone (Super Admin, WordPress administrators)
	 *  - int[] : a Manager sees themselves + the users they added; a Shop Keeper sees only themselves.
	 */
	public static function scope_user_ids(): ?array {
		$uid = get_current_user_id();
		$key = $uid . '|' . (int) self::can( 'psm_view_all_users' ) . (int) self::can( 'psm_manage_users' );
		if ( array_key_exists( $key, self::$scope_cache ) ) {
			return self::$scope_cache[ $key ];
		}
		if ( self::can( 'psm_view_all_users' ) ) {
			return self::$scope_cache[ $key ] = null;
		}
		$ids = array( $uid );
		if ( self::can( 'psm_manage_users' ) ) {
			$ids = array_merge( $ids, PSM_Users::team_ids( $uid ) );
		}
		return self::$scope_cache[ $key ] = array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/** Forget cached scopes (a team just changed). */
	public static function flush_scope(): void {
		self::$scope_cache = array();
	}

	/** Managers and the Super Admin may open the user-wise and profit reports (each limited to their scope). */
	public static function can_team_reports(): bool {
		return self::can( 'psm_view_all_users' ) || self::can( 'psm_manage_users' );
	}

	/**
	 * SQL fragment limiting $column to the current user's scope; appends placeholders' values to $params.
	 * Returns '' when the user may see everyone.
	 */
	public static function scope_clause( string $column, array &$params ): string {
		$ids = self::scope_user_ids();
		if ( null === $ids ) {
			return '';
		}
		$ids = $ids ?: array( 0 );
		foreach ( $ids as $id ) {
			$params[] = (int) $id;
		}
		return $column . ' IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
	}

	/** May the current user see records of this user? */
	public static function in_scope( int $user_id ): bool {
		$ids = self::scope_user_ids();
		return null === $ids || in_array( $user_id, $ids, true );
	}
}
