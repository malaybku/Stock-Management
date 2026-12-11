<?php
defined( 'ABSPATH' ) || exit;

class PSM_Stock_Entry {

	public static function hooks(): void {
		add_action( 'wp_ajax_psm_entry_save', array( __CLASS__, 'ajax_save' ) );
	}

	public static function ajax_save(): void {
		PSM_Permissions::verify_ajax( 'psm_stock_entry' );

		$bulk = ! empty( $_POST['bulk'] );
		if ( $bulk && ! PSM_Permissions::can( 'psm_bulk_operations' ) ) {
			PSM_Helpers::json_error( __( 'Permission denied.', 'product-stock-management' ), array(), 403 );
		}

		$items = PSM_Transactions::parse_items( wp_unslash( $_POST['items'] ?? array() ), 'entry' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( is_wp_error( $items ) ) {
			PSM_Helpers::json_error( $items->get_error_message(), (array) $items->get_error_data() );
		}

		$date = isset( $_POST['txn_date'] ) ? sanitize_text_field( wp_unslash( $_POST['txn_date'] ) ) : current_time( 'Y-m-d' );
		if ( ! PSM_Helpers::valid_date( $date ) || $date > current_time( 'Y-m-d' ) ) {
			PSM_Helpers::json_error( __( 'Entry date is invalid or in the future.', 'product-stock-management' ) );
		}

		$supplier = isset( $_POST['supplier_name'] ) ? sanitize_text_field( wp_unslash( $_POST['supplier_name'] ) ) : '';
		$common   = array(
			'txn_date'     => $date,
			'supplier_id'  => PSM_Transactions::resolve_party( 'suppliers', mb_substr( $supplier, 0, 190 ) ),
			'reference_no' => isset( $_POST['reference_no'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['reference_no'] ) ), 0, 100 ) : '',
			'notes'        => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
		);
		$token  = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$result = PSM_Transactions::record_batch( 'entry', $items, $common, $token );

		if ( is_wp_error( $result ) ) {
			PSM_Helpers::json_error( $result->get_error_message(), (array) $result->get_error_data() );
		}

		PSM_Audit_Log::log(
			$bulk ? 'bulk_stock_entry' : 'stock_entry',
			sprintf( '%s: %d product(s) received, total %s. Ref: %s', implode( ', ', array_slice( $result['transactions'], 0, 5 ) ), count( $result['transactions'] ), PSM_Helpers::money( $result['grand_total'] ), $common['reference_no'] ?: '-' )
		);

		PSM_Helpers::json_success(
			array(
				'message'      => sprintf( _n( 'Stock entry saved (%d product).', 'Stock entry saved (%d products).', count( $result['transactions'] ), 'product-stock-management' ), count( $result['transactions'] ) ) . ' ' . implode( ', ', $result['transactions'] ),
				'transactions' => $result['transactions'],
				'print'        => PSM_Print::links( 'entry', $result ),
			)
		);
	}
}
