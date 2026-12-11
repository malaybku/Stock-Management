<?php
defined( 'ABSPATH' ) || exit;

class PSM_Stock_Release {

	public static function hooks(): void {
		add_action( 'wp_ajax_psm_release_save', array( __CLASS__, 'ajax_save' ) );
	}

	public static function ajax_save(): void {
		PSM_Permissions::verify_ajax( 'psm_stock_release' );

		$bulk = ! empty( $_POST['bulk'] );
		if ( $bulk && ! PSM_Permissions::can( 'psm_bulk_operations' ) ) {
			PSM_Helpers::json_error( __( 'Permission denied.', 'product-stock-management' ), array(), 403 );
		}

		$items = PSM_Transactions::parse_items( wp_unslash( $_POST['items'] ?? array() ), 'release' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( is_wp_error( $items ) ) {
			PSM_Helpers::json_error( $items->get_error_message(), (array) $items->get_error_data() );
		}

		$date = isset( $_POST['txn_date'] ) ? sanitize_text_field( wp_unslash( $_POST['txn_date'] ) ) : current_time( 'Y-m-d' );
		if ( ! PSM_Helpers::valid_date( $date ) || $date > current_time( 'Y-m-d' ) ) {
			PSM_Helpers::json_error( __( 'Release date is invalid or in the future.', 'product-stock-management' ) );
		}

		$type = isset( $_POST['release_type'] ) ? sanitize_key( wp_unslash( $_POST['release_type'] ) ) : 'sale';
		if ( ! isset( PSM_Helpers::release_types()[ $type ] ) ) {
			PSM_Helpers::json_error( __( 'Invalid release type.', 'product-stock-management' ) );
		}
		$pay = isset( $_POST['payment_method'] ) ? sanitize_key( wp_unslash( $_POST['payment_method'] ) ) : '';
		if ( '' !== $pay && ! isset( PSM_Helpers::payment_methods()[ $pay ] ) ) {
			PSM_Helpers::json_error( __( 'Invalid payment method.', 'product-stock-management' ) );
		}

		$cname  = isset( $_POST['customer_name'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['customer_name'] ) ), 0, 190 ) : '';
		$cphone = isset( $_POST['customer_phone'] ) ? preg_replace( '/[^0-9+\-\s()]/', '', sanitize_text_field( wp_unslash( $_POST['customer_phone'] ) ) ) : '';
		$common = array(
			'txn_date'       => $date,
			'release_type'   => $type,
			'payment_method' => '' !== $pay ? $pay : null,
			'customer_id'    => PSM_Transactions::resolve_party( 'customers', $cname, mb_substr( $cphone, 0, 40 ) ),
			'reference_no'   => '',
			'notes'          => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
		);
		$token  = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$result = PSM_Transactions::record_batch( 'release', $items, $common, $token );

		if ( is_wp_error( $result ) ) {
			PSM_Helpers::json_error( $result->get_error_message(), (array) $result->get_error_data() );
		}

		PSM_Audit_Log::log(
			$bulk ? 'bulk_stock_release' : 'stock_release',
			sprintf( 'Invoice %s (%s): %d product(s), total %s.', $result['invoice_no'], $type, count( $result['transactions'] ), PSM_Helpers::money( $result['grand_total'] ) )
		);

		PSM_Helpers::json_success(
			array(
				'message'      => sprintf( __( 'Stock released. Invoice %1$s — total %2$s.', 'product-stock-management' ), $result['invoice_no'], PSM_Helpers::money( $result['grand_total'] ) ),
				'invoice_no'   => $result['invoice_no'],
				'transactions' => $result['transactions'],
				'print'        => PSM_Print::links( 'release', $result ),
			)
		);
	}
}
