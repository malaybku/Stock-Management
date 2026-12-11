<?php
/** Sales invoice. Vars: $lines, $first, $shop, $paper, $total, $doc, $ref. */
defined( 'ABSPATH' ) || exit;

$tax_pct = (float) $shop['tax'];
$tax     = $tax_pct > 0 ? round( $total * $tax_pct / 100, 2 ) : 0.0;
$grand   = round( $total + $tax, 2 );
$pay     = PSM_Helpers::payment_methods()[ $first->payment_method ] ?? '';

PSM_Print::open( sprintf( 'Invoice %s', $first->invoice_no ), $paper, $doc, $ref );
PSM_Print::header( $shop, __( 'Sales Invoice', 'product-stock-management' ) );
?>
<section class="meta">
	<div><b><?php esc_html_e( 'Invoice No:', 'product-stock-management' ); ?></b> <?php echo esc_html( $first->invoice_no ); ?></div>
	<div><b><?php esc_html_e( 'Date:', 'product-stock-management' ); ?></b> <?php echo esc_html( PSM_Helpers::date( $first->txn_date ) ); ?></div>
	<?php if ( $first->customer_name ) : ?>
		<div><b><?php esc_html_e( 'Customer:', 'product-stock-management' ); ?></b> <?php echo esc_html( $first->customer_name ); ?><?php echo $first->customer_phone ? ' (' . esc_html( $first->customer_phone ) . ')' : ''; ?></div>
	<?php endif; ?>
	<?php if ( $pay ) : ?><div><b><?php esc_html_e( 'Payment:', 'product-stock-management' ); ?></b> <?php echo esc_html( $pay ); ?></div><?php endif; ?>
</section>

<table class="items">
	<thead><tr>
		<?php if ( 'thermal' === $paper ) : ?>
			<th><?php esc_html_e( 'Item', 'product-stock-management' ); ?></th><th class="r"><?php esc_html_e( 'Qty', 'product-stock-management' ); ?></th><th class="r"><?php esc_html_e( 'Total', 'product-stock-management' ); ?></th>
		<?php else : ?>
			<th>#</th><th><?php esc_html_e( 'Product', 'product-stock-management' ); ?></th><th>SKU</th><th class="r"><?php esc_html_e( 'Qty', 'product-stock-management' ); ?></th><th class="r"><?php esc_html_e( 'Unit price', 'product-stock-management' ); ?></th><th class="r"><?php esc_html_e( 'Total', 'product-stock-management' ); ?></th>
		<?php endif; ?>
	</tr></thead>
	<tbody>
	<?php foreach ( $lines as $i => $l ) : ?>
		<?php if ( 'thermal' === $paper ) : ?>
			<tr><td><?php echo esc_html( $l->product_name ); ?><div class="small"><?php echo esc_html( PSM_Helpers::money( $l->unit_price ) . ' × ' . PSM_Helpers::qty( $l->quantity ) ); ?></div></td>
				<td class="r"><?php echo esc_html( PSM_Helpers::qty( $l->quantity ) ); ?></td><td class="r"><?php echo esc_html( PSM_Helpers::money( $l->total_amount ) ); ?></td></tr>
		<?php else : ?>
			<tr><td><?php echo (int) $i + 1; ?></td><td><?php echo esc_html( $l->product_name ); ?></td><td><?php echo esc_html( $l->product_sku ); ?></td>
				<td class="r"><?php echo esc_html( PSM_Helpers::qty( $l->quantity ) . ' ' . $l->product_unit ); ?></td>
				<td class="r"><?php echo esc_html( PSM_Helpers::money( $l->unit_price ) ); ?></td><td class="r"><?php echo esc_html( PSM_Helpers::money( $l->total_amount ) ); ?></td></tr>
		<?php endif; ?>
	<?php endforeach; ?>
	</tbody>
</table>

<table class="totals">
	<?php if ( $tax > 0 ) : ?>
		<tr><td><?php esc_html_e( 'Subtotal', 'product-stock-management' ); ?></td><td class="r"><?php echo esc_html( PSM_Helpers::money( $total ) ); ?></td></tr>
		<tr><td><?php echo esc_html( sprintf( __( 'Tax (%s%%)', 'product-stock-management' ), rtrim( rtrim( number_format( $tax_pct, 2 ), '0' ), '.' ) ) ); ?></td><td class="r"><?php echo esc_html( PSM_Helpers::money( $tax ) ); ?></td></tr>
	<?php endif; ?>
	<tr class="grand"><td><?php esc_html_e( 'Grand total', 'product-stock-management' ); ?></td><td class="r"><?php echo esc_html( PSM_Helpers::money( $grand ) ); ?></td></tr>
</table>
<?php if ( $first->notes ) : ?><p class="notes"><b><?php esc_html_e( 'Notes:', 'product-stock-management' ); ?></b> <?php echo esc_html( $first->notes ); ?></p><?php endif; ?>
<?php
PSM_Print::footer( $shop, __( 'Issued by', 'product-stock-management' ), PSM_Helpers::user_label( $first->user_id, (string) $first->user_name ) );
PSM_Print::close();
