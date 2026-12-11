<?php
/** Stock entry receipt. Vars: $lines, $first, $shop, $paper, $total, $doc, $ref. */
defined( 'ABSPATH' ) || exit;

PSM_Print::open( __( 'Stock Entry Receipt', 'product-stock-management' ), $paper, $doc, $ref );
PSM_Print::header( $shop, __( 'Stock Entry Receipt', 'product-stock-management' ) );
?>
<section class="meta">
	<div><b><?php esc_html_e( 'Entry date:', 'product-stock-management' ); ?></b> <?php echo esc_html( PSM_Helpers::date( $first->txn_date ) ); ?></div>
	<?php if ( $first->supplier_name ) : ?><div><b><?php esc_html_e( 'Supplier:', 'product-stock-management' ); ?></b> <?php echo esc_html( $first->supplier_name ); ?></div><?php endif; ?>
	<?php if ( $first->reference_no ) : ?><div><b><?php esc_html_e( 'Reference / challan:', 'product-stock-management' ); ?></b> <?php echo esc_html( $first->reference_no ); ?></div><?php endif; ?>
</section>
<table class="items">
	<thead><tr>
		<th>#</th><th><?php esc_html_e( 'Entry ID', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'Product', 'product-stock-management' ); ?></th>
		<?php if ( 'a4' === $paper ) : ?><th>SKU</th><?php endif; ?>
		<th class="r"><?php esc_html_e( 'Qty received', 'product-stock-management' ); ?></th><th class="r"><?php esc_html_e( 'Purchase price', 'product-stock-management' ); ?></th><th class="r"><?php esc_html_e( 'Total', 'product-stock-management' ); ?></th>
	</tr></thead>
	<tbody>
	<?php foreach ( $lines as $i => $l ) : ?>
		<tr><td><?php echo (int) $i + 1; ?></td><td><code><?php echo esc_html( $l->transaction_id ); ?></code></td><td><?php echo esc_html( $l->product_name ); ?></td>
			<?php if ( 'a4' === $paper ) : ?><td><?php echo esc_html( $l->product_sku ); ?></td><?php endif; ?>
			<td class="r"><?php echo esc_html( PSM_Helpers::qty( $l->quantity ) . ' ' . $l->product_unit ); ?></td>
			<td class="r"><?php echo esc_html( PSM_Helpers::money( $l->unit_price ) ); ?></td><td class="r"><?php echo esc_html( PSM_Helpers::money( $l->total_amount ) ); ?></td></tr>
	<?php endforeach; ?>
	</tbody>
</table>
<table class="totals"><tr class="grand"><td><?php esc_html_e( 'Total value', 'product-stock-management' ); ?></td><td class="r"><?php echo esc_html( PSM_Helpers::money( $total ) ); ?></td></tr></table>
<?php if ( $first->notes ) : ?><p class="notes"><b><?php esc_html_e( 'Notes:', 'product-stock-management' ); ?></b> <?php echo esc_html( $first->notes ); ?></p><?php endif; ?>
<?php
PSM_Print::footer( $shop, __( 'Added by', 'product-stock-management' ), PSM_Helpers::user_label( $first->user_id, (string) $first->user_name ) );
PSM_Print::close();
