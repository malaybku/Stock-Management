<?php
defined( 'ABSPATH' ) || exit;

/** Append-only audit trail. No update/delete API is exposed. */
class PSM_Audit_Log {

	public static function hooks(): void {
		add_action( 'wp_login', array( __CLASS__, 'on_login' ), 10, 2 );
	}

	public static function on_login( string $user_login, WP_User $user ): void {
		if ( array_intersect( (array) $user->roles, PSM_Roles::plugin_roles() ) ) {
			self::log( 'user_login', sprintf( 'User %s logged in.', $user_login ), $user->ID );
		}
	}

	public static function log( string $type, string $description, ?int $user_id = null ): int {
		global $wpdb;
		$wpdb->insert(
			PSM_Database::table( 'audit_logs' ),
			array(
				'user_id'       => $user_id ?? get_current_user_id(),
				'activity_type' => sanitize_key( $type ),
				'description'   => sanitize_text_field( $description ),
				'ip_address'    => self::ip(),
				'created_at'    => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	private static function ip(): ?string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : null;
	}
}
