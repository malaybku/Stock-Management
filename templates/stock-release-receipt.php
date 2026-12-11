<?php
/** Stock release receipt. Vars: $lines, $first, $shop, $paper, $total, $doc, $ref. */
defined( 'ABSPATH' ) || exit;

PSM_Print::open( __( 'Stock Release Receipt', 'product-stock-management' ), $paper, $doc, $ref );
PSM_Print::header( $shop, __( 'Stock Release Receipt', 'product-stock-management' ) );
?>
<section class="meta">
	<div><b><?php esc_html_e( 'Release date:', 'product-stock-management' ); ?></b> <?php echo esc_html( PSM_Helpers::date( $first->txn_date ) ); ?></div>
	<div><b><?php esc_html_e( 'Release type:', 'product-stock-management' ); ?></b> <?php echo esc_html( PSM_Helpers::release_types()[ $first->release_type ] ?? (string) $first->release_type ); ?></div>
	<div><b><?php esc_html_e( 'Invoice:', 'product-stock-management' ); ?></b> <?php echo esc_html( $first->invoice_no ); ?></div>
	<?php if ( $first->customer_name ) : ?><div><b><?php esc_html_e( 'Customer:', 'product-stock-management' ); ?></b> <?php echo esc_html( $first->customer_name ); ?></div><?php endif; ?>
</section>
<table class="items">
	<thead><tr>
		<th>#</th><th><?php esc_html_e( 'Release ID', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'Product', 'product-stock-management' ); ?></th>
		<?php if ( 'a4' === $paper ) : ?><th>SKU</th><?php endif; ?>
		<th class="r"><?php esc_html_e( 'Qty released', 'product-stock-management' ); ?></th>
	</tr></thead>
	<tbody>
	<?php foreach ( $lines as $i => $l ) : ?>
		<tr><td><?php echo (int) $i + 1; ?></td><td><code><?php echo esc_html( $l->transaction_id ); ?></code></td><td><?php echo esc_html( $l->product_name ); ?></td>
			<?php if ( 'a4' === $paper ) : ?><td><?php echo esc_html( $l->product_sku ); ?></td><?php endif; ?>
			<td class="r"><?php echo esc_html( PSM_Helpers::qty( $l->quantity ) . ' ' . $l->product_unit ); ?></td></tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php if ( $first->notes ) : ?><p class="notes"><b><?php esc_html_e( 'Notes:', 'product-stock-management' ); ?></b> <?php echo esc_html( $first->notes ); ?></p><?php endif; ?>
<?php
PSM_Print::footer( $shop, __( 'Released by', 'product-stock-management' ), PSM_Helpers::user_label( $first->user_id, (string) $first->user_name ) );
PSM_Print::close();
