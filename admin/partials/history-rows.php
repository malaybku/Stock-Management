<?php
/**
 * The transaction rows of the history table.
 * Expects: $res (PSM_Transactions::query() result), $fixed (bool), $can_print (bool).
 */
defined( 'ABSPATH' ) || exit;
?>
<?php if ( ! $res['items'] ) : ?>
	<tr><td colspan="12" class="text-center text-muted py-4"><?php esc_html_e( 'No transactions found.', 'product-stock-management' ); ?></td></tr>
<?php endif; ?>
<?php foreach ( $res['items'] as $r ) : ?>
	<tr>
		<td class="text-nowrap"><?php echo esc_html( PSM_Helpers::datetime( $r->created_at ) ); ?></td>
		<td class="d-none d-md-table-cell"><code><?php echo esc_html( $r->transaction_id ); ?></code></td>
		<td><?php echo esc_html( $r->product_name ); ?><div class="small text-muted"><?php echo esc_html( $r->product_sku ); ?></div></td>
		<?php if ( ! $fixed ) : ?>
			<td><span class="badge text-bg-<?php echo 'release' === $r->type ? 'warning' : 'success'; ?>"><?php echo esc_html( 'release' === $r->type ? __( 'Release', 'product-stock-management' ) : __( 'Entry', 'product-stock-management' ) ); ?></span></td>
		<?php endif; ?>
		<td class="text-end text-nowrap"><?php echo esc_html( PSM_Helpers::qty( $r->quantity ) . ' ' . $r->product_unit ); ?></td>
		<td class="d-none d-lg-table-cell text-end"><?php echo esc_html( PSM_Helpers::qty( $r->previous_stock ) ); ?></td>
		<td class="d-none d-lg-table-cell text-end"><?php echo esc_html( PSM_Helpers::qty( $r->updated_stock ) ); ?></td>
		<td class="text-end d-none d-sm-table-cell"><?php echo esc_html( PSM_Helpers::money( $r->total_amount ) ); ?></td>
		<td class="d-none d-xl-table-cell"><?php echo esc_html( 'release' === $r->type ? (string) $r->invoice_no : (string) $r->reference_no ); ?>
			<?php if ( 'release' === $r->type ) : ?><div class="small text-muted"><?php echo esc_html( PSM_Helpers::release_types()[ $r->release_type ] ?? '' ); ?></div><?php endif; ?></td>
		<td><?php echo esc_html( PSM_Helpers::user_label( $r->user_id, (string) $r->user_name ) ); ?></td>
		<td class="d-none d-xl-table-cell small"><?php echo esc_html( (string) $r->notes ); ?></td>
		<?php if ( $can_print ) : ?>
			<td class="text-end text-nowrap">
				<?php if ( 'release' === $r->type && $r->invoice_no ) : ?>
					<a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="<?php echo esc_url( PSM_Print::url( 'invoice', $r->invoice_no ) ); ?>" title="<?php esc_attr_e( 'Invoice', 'product-stock-management' ); ?>"><i class="bi bi-receipt"></i></a>
				<?php endif; ?>
				<?php if ( $r->batch_id ) : ?>
					<a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="<?php echo esc_url( PSM_Print::url( 'release' === $r->type ? 'release' : 'entry', $r->batch_id ) ); ?>" title="<?php esc_attr_e( 'Receipt', 'product-stock-management' ); ?>"><i class="bi bi-printer"></i></a>
				<?php endif; ?>
			</td>
		<?php endif; ?>
	</tr>
<?php endforeach; ?>
