<?php
defined( 'ABSPATH' ) || exit;

/**
 * E-mail one-time codes. Only a hash is stored; codes expire after 5 minutes, allow 5 attempts,
 * have a 60 second resend cooldown, and a new code invalidates every older one.
 * All timestamps in the table are UTC.
 */
class PSM_OTP {

	const TTL          = 300;
	const MAX_ATTEMPTS = 5;
	const COOLDOWN     = 60;

	private static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	private static function ts( string $utc ): int {
		return (int) strtotime( $utc . ' UTC' );
	}

	/**
	 * Create and e-mail a code.
	 *
	 * @param string $subject_line e-mail subject
	 * @param string $purpose      sentence shown in the e-mail body ("reset all inventory data")
	 * @return array{expires:int,cooldown:int}|WP_Error
	 */
	public static function issue( int $user_id, string $action, string $to, string $subject_line, string $purpose ) {
		global $wpdb;
		$t = PSM_Database::table( 'otp_verifications' );

		$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL

		$last = $wpdb->get_var( $wpdb->prepare( "SELECT created_at FROM $t WHERE user_id = %d AND action = %s ORDER BY id DESC LIMIT 1", $user_id, $action ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $last ) {
			$wait = self::COOLDOWN - ( time() - self::ts( $last ) );
			if ( $wait > 0 ) {
				return new WP_Error( 'psm_cooldown', sprintf( __( 'Please wait %d seconds before requesting another code.', 'product-stock-management' ), $wait ), array( 'wait' => $wait ) );
			}
		}

		// Any older, still-open code for this user and action stops working.
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET status = 'replaced' WHERE user_id = %d AND action = %s AND status = 'pending'", $user_id, $action ) ); // phpcs:ignore WordPress.DB.PreparedSQL

		$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
		$ok   = $wpdb->insert(
			$t,
			array(
				'user_id'    => $user_id,
				'action'     => $action,
				'otp_hash'   => wp_hash_password( $code ),
				'attempts'   => 0,
				'status'     => 'pending',
				'expires_at' => gmdate( 'Y-m-d H:i:s', time() + self::TTL ),
				'created_at' => self::now(),
			)
		);
		if ( ! $ok ) {
			return new WP_Error( 'psm_db', __( 'Could not create a verification code.', 'product-stock-management' ) );
		}
		$id = (int) $wpdb->insert_id;

		$body = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:520px;">'
			. '<p>' . esc_html( sprintf( __( 'A request was made to %s.', 'product-stock-management' ), $purpose ) ) . '</p>'
			. '<p style="font-size:30px;letter-spacing:6px;font-weight:bold;margin:18px 0;">' . esc_html( $code ) . '</p>'
			. '<p>' . esc_html( sprintf( __( 'This code is valid for %d minutes and can be used once. If you did not request it, ignore this e-mail and do not share the code.', 'product-stock-management' ), self::TTL / 60 ) ) . '</p></div>';
		$res = PSM_Email::send( 'otp', $to, $subject_line, $body );
		if ( ! $res['ok'] ) {
			$wpdb->update( $t, array( 'status' => 'failed' ), array( 'id' => $id ) );
			return new WP_Error( 'psm_mail', __( 'The verification e-mail could not be sent: ', 'product-stock-management' ) . $res['message'] );
		}
		return array( 'expires' => self::TTL, 'cooldown' => self::COOLDOWN );
	}

	/** @return true|WP_Error */
	public static function verify( int $user_id, string $action, string $code ) {
		global $wpdb;
		$t = PSM_Database::table( 'otp_verifications' );

		if ( ! preg_match( '/^\d{6}$/', $code ) ) {
			return new WP_Error( 'psm_otp', __( 'Enter the 6-digit code from the e-mail.', 'product-stock-management' ) );
		}
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE user_id = %d AND action = %s AND status = 'pending' ORDER BY id DESC LIMIT 1", $user_id, $action ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $row ) {
			return new WP_Error( 'psm_otp', __( 'There is no active code. Request a new one.', 'product-stock-management' ) );
		}
		if ( self::ts( $row->expires_at ) < time() ) {
			$wpdb->update( $t, array( 'status' => 'expired' ), array( 'id' => $row->id ) );
			return new WP_Error( 'psm_otp', __( 'This code has expired. Request a new one.', 'product-stock-management' ) );
		}
		// Count the attempt before checking, so parallel guesses cannot exceed the limit.
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET attempts = attempts + 1 WHERE id = %d", $row->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$attempts = (int) $row->attempts + 1;
		if ( $attempts > self::MAX_ATTEMPTS ) {
			$wpdb->update( $t, array( 'status' => 'locked' ), array( 'id' => $row->id ) );
			return new WP_Error( 'psm_otp', __( 'Too many wrong attempts. Request a new code.', 'product-stock-management' ) );
		}
		if ( ! wp_check_password( $code, $row->otp_hash ) ) {
			if ( $attempts >= self::MAX_ATTEMPTS ) {
				$wpdb->update( $t, array( 'status' => 'locked' ), array( 'id' => $row->id ) );
				return new WP_Error( 'psm_otp', __( 'Too many wrong attempts. Request a new code.', 'product-stock-management' ) );
			}
			return new WP_Error( 'psm_otp', sprintf( __( 'Incorrect code. %d attempts left.', 'product-stock-management' ), self::MAX_ATTEMPTS - $attempts ) );
		}
		// One use only: flip the status with a guard so two requests cannot both succeed.
		$used = $wpdb->query( $wpdb->prepare( "UPDATE $t SET status = 'used' WHERE id = %d AND status = 'pending'", $row->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $used ? true : new WP_Error( 'psm_otp', __( 'This code was already used.', 'product-stock-management' ) );
	}
}
