<?php
defined( 'ABSPATH' ) || exit;

class PSM_Settings {

	const OPTION = 'psm_settings';

	public static function defaults(): array {
		return array(
			// Shop info.
			'shop_name' => get_bloginfo( 'name' ), 'shop_logo_id' => 0, 'shop_address' => '', 'shop_city' => '',
			'shop_state' => '', 'shop_pin' => '', 'shop_phone' => '', 'shop_phone_alt' => '',
			'shop_email' => get_option( 'admin_email' ), 'shop_website' => '', 'shop_gst' => '',
			// Signature.
			'signature_id' => 0, 'signature_name' => '', 'signature_designation' => '', 'signature_enabled' => 1,
			// General.
			'currency_symbol' => '₹', 'currency_code' => 'INR', 'date_format' => 'd-m-Y', 'time_format' => 'h:i A',
			'default_unit' => 'Piece', 'sku_prefix' => 'SKU-', 'invoice_prefix' => 'INV-', 'transaction_prefix' => 'TXN-',
			'low_stock_threshold' => 10, 'default_tax_percent' => 0, 'per_page' => 20,
			// Email.
			'email_sender_name' => get_bloginfo( 'name' ), 'email_sender_address' => get_option( 'admin_email' ),
			'email_subject' => 'Daily Stock Report', 'email_enabled' => 0,
			'daily_report_enabled' => 0, 'daily_report_time' => '20:00',
			// Frontend app.
			'frontend_login_redirect' => '', 'frontend_logout_redirect' => '', 'login_show_forgot' => 1,
			// Data retention.
			'delete_data_on_uninstall' => 0,
		);
	}

	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( string $key, $default = null ) {
		$all = self::all();
		return $all[ $key ] ?? $default;
	}

	public static function update( array $values ): bool {
		$clean = array_intersect_key( $values, self::defaults() );
		return update_option( self::OPTION, array_merge( self::all(), $clean ), false );
	}

	/* ---------- Validation of the settings screens ---------- */

	public static function date_formats(): array {
		return array( 'd-m-Y' => '31-12-2026', 'd/m/Y' => '31/12/2026', 'Y-m-d' => '2026-12-31', 'm/d/Y' => '12/31/2026', 'j M Y' => '31 Dec 2026', 'd F Y' => '31 December 2026' );
	}

	public static function time_formats(): array {
		return array( 'h:i A' => '08:30 PM', 'H:i' => '20:30' );
	}

	/** group => key => [type, max/min/...]. */
	private static function rules(): array {
		return array(
			'shop'      => array(
				'shop_name' => array( 'text', 190, true ), 'shop_logo_id' => array( 'attach' ), 'shop_address' => array( 'text', 255 ), 'shop_city' => array( 'text', 100 ),
				'shop_state' => array( 'text', 100 ), 'shop_pin' => array( 'pin' ), 'shop_phone' => array( 'phone' ), 'shop_phone_alt' => array( 'phone' ),
				'shop_email' => array( 'email' ), 'shop_website' => array( 'url' ), 'shop_gst' => array( 'gst' ),
			),
			'signature' => array( 'signature_id' => array( 'attach' ), 'signature_name' => array( 'text', 100 ), 'signature_designation' => array( 'text', 100 ), 'signature_enabled' => array( 'bool' ) ),
			'general'   => array(
				'currency_symbol' => array( 'text', 5, true ), 'currency_code' => array( 'currency' ), 'date_format' => array( 'enum', array_keys( self::date_formats() ) ),
				'time_format' => array( 'enum', array_keys( self::time_formats() ) ), 'default_unit' => array( 'text', 40, true ), 'sku_prefix' => array( 'prefix' ), 'invoice_prefix' => array( 'prefix' ),
				'transaction_prefix' => array( 'prefix' ), 'low_stock_threshold' => array( 'float', 0, 1000000 ), 'default_tax_percent' => array( 'float', 0, 100 ),
				'per_page' => array( 'int', 5, 100 ), 'delete_data_on_uninstall' => array( 'bool' ),
			),
			'email'     => array(
				'shop_email' => array( 'email', true ), 'email_sender_name' => array( 'text', 100 ), 'email_sender_address' => array( 'email' ), 'email_subject' => array( 'text', 150, true ),
				'email_enabled' => array( 'bool' ), 'daily_report_enabled' => array( 'bool' ), 'daily_report_time' => array( 'time' ),
			),
			'frontend'  => array(
				'frontend_login_redirect' => array( 'path' ), 'frontend_logout_redirect' => array( 'path' ), 'login_show_forgot' => array( 'bool' ),
			),
		);
	}

	/**
	 * Validate one settings group.
	 *
	 * @return array{0:array,1:string[]} [clean values, error messages]
	 */
	public static function sanitize_group( string $group, array $in ): array {
		$rules = self::rules()[ $group ] ?? array();
		$clean = array();
		$errs  = array();
		$label = static fn( $k ) => ucfirst( str_replace( '_', ' ', preg_replace( '/^(shop|signature|email)_/', '', $k ) ) );

		foreach ( $rules as $key => $r ) {
			$raw = isset( $in[ $key ] ) ? ( is_array( $in[ $key ] ) ? '' : trim( (string) $in[ $key ] ) ) : '';
			switch ( $r[0] ) {
				case 'text':
					$v = mb_substr( sanitize_text_field( $raw ), 0, (int) $r[1] );
					if ( ! empty( $r[2] ) && '' === $v ) {
						$errs[] = sprintf( '%s is required.', $label( $key ) );
					}
					break;
				case 'email':
					$v = '' === $raw ? '' : sanitize_email( $raw );
					if ( '' !== $raw && ! is_email( $v ) ) {
						$errs[] = sprintf( '%s is not a valid email address.', $label( $key ) );
						$v      = '';
					}
					if ( ! empty( $r[1] ) && '' === $v && '' === $raw ) {
						$errs[] = sprintf( '%s is required.', $label( $key ) );
					}
					break;
				case 'url':
					$v = '' === $raw ? '' : esc_url_raw( $raw, array( 'http', 'https' ) );
					if ( '' !== $raw && '' === $v ) {
						$errs[] = 'Website must be a valid http(s) address.';
					}
					break;
				case 'path':
					$raw = trim( (string) $raw );
					if ( '' === $raw ) {
						$v = '';
					} elseif ( '/' === $raw[0] ) {
						$v = sanitize_text_field( $raw );
					} else {
						$v = esc_url_raw( $raw, array( 'http', 'https' ) );
						if ( '' === $v ) {
							$errs[] = 'Redirect must be a path starting with / or a valid http(s) address.';
						}
					}
					break;
				case 'phone':
					$v = mb_substr( preg_replace( '/[^0-9+\-\s()]/', '', $raw ), 0, 30 );
					break;
				case 'pin':
					$v = mb_substr( preg_replace( '/[^A-Za-z0-9\- ]/', '', $raw ), 0, 12 );
					break;
				case 'gst':
					$v = strtoupper( mb_substr( preg_replace( '/[^A-Za-z0-9]/', '', $raw ), 0, 20 ) );
					break;
				case 'currency':
					$v = strtoupper( preg_replace( '/[^A-Za-z]/', '', $raw ) );
					if ( 3 !== strlen( $v ) ) {
						$errs[] = 'Currency code must be 3 letters (for example INR).';
						$v      = 'INR';
					}
					break;
				case 'prefix':
					$v = mb_substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', $raw ), 0, 10 );
					break;
				case 'enum':
					$v = in_array( $raw, $r[1], true ) ? $raw : $r[1][0];
					break;
				case 'bool':
					$v = in_array( strtolower( $raw ), array( '1', 'on', 'yes', 'true' ), true ) ? 1 : 0;
					break;
				case 'int':
				case 'float':
					if ( ! is_numeric( $raw ) || (float) $raw < $r[1] || (float) $raw > $r[2] ) {
						$errs[] = sprintf( '%s must be a number between %s and %s.', $label( $key ), $r[1], $r[2] );
						$v      = $r[1];
					} else {
						$v = 'int' === $r[0] ? (int) $raw : round( (float) $raw, 2 );
					}
					break;
				case 'time':
					if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $raw ) ) {
						$errs[] = 'Daily report time must look like 20:00.';
						$v      = '20:00';
					} else {
						$v = $raw;
					}
					break;
				case 'attach':
					$id = absint( $raw );
					$v  = ( $id && 'attachment' === get_post_type( $id ) && wp_attachment_is_image( $id ) ) ? $id : 0;
					break;
				default:
					$v = '';
			}
			$clean[ $key ] = $v;
		}
		return array( $clean, $errs );
	}

	public static function hooks(): void {
		add_action( 'wp_ajax_psm_settings_save', array( __CLASS__, 'ajax_save' ) );
	}

	public static function ajax_save(): void {
		$group = isset( $_POST['group'] ) ? sanitize_key( wp_unslash( $_POST['group'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$cap   = 'email' === $group ? 'psm_manage_email' : 'psm_manage_settings';
		PSM_Permissions::verify_ajax( $cap );
		if ( ! isset( self::rules()[ $group ] ) ) {
			PSM_Helpers::json_error( __( 'Unknown settings group.', 'product-stock-management' ) );
		}
		list( $clean, $errs ) = self::sanitize_group( $group, wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( $errs ) {
			PSM_Helpers::json_error( __( 'Please fix the following:', 'product-stock-management' ), $errs );
		}

		$before  = self::all();
		$changed = array_keys( array_filter( $clean, static fn( $v, $k ) => (string) ( $before[ $k ] ?? '' ) !== (string) $v, ARRAY_FILTER_USE_BOTH ) );
		self::update( $clean );
		if ( 'email' === $group ) {
			PSM_Cron::schedule();
		}
		if ( $changed ) {
			PSM_Audit_Log::log( 'settings_changed', sprintf( 'Settings (%s) changed: %s.', $group, implode( ', ', $changed ) ) );
		}
		PSM_Helpers::json_success( array( 'message' => __( 'Settings saved.', 'product-stock-management' ), 'next' => 'email' === $group ? PSM_Cron::next_label() : '' ) );
	}
}
