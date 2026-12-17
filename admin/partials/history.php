<?php
/**
 * Transaction history with filters.
 * Expects: $htype ('entry'|'release' = fixed, '' = selectable), $hbase (hidden query args), $htitle.
 */
defined( 'ABSPATH' ) || exit;

$g     = static fn( $k ) => isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
$fixed = in_array( $htype, array( 'entry', 'release' ), true );
$type  = $fixed ? $htype : ( in_array( $g( 'type' ), array( 'entry', 'release' ), true ) ? $g( 'type' ) : '' );
$from  = $g( 'from' );
$to    = $g( 'to' );
$q     = $g( 'q' );
$uid   = absint( $g( 'user' ) );
$paged = max( 1, absint( $g( 'paged' ) ) );
$scope = PSM_Permissions::scope_user_ids();   // null = everyone
$all   = null === $scope;
$team  = ! $all && count( $scope ) > 1;      // a Manager sees their team; a Shop Keeper only themselves
$can_print = current_user_can( 'psm_print' );

$res   = PSM_Transactions::query( array( 'type' => $type, 'date_from' => $from, 'date_to' => $to, 'search' => $q, 'page' => $paged, 'user_id' => $uid ) );
$pages = (int) ceil( $res['total'] / max( 1, (int) PSM_Settings::get( 'per_page', 20 ) ) );
$users = ( $all || $team ) ? PSM_Users::filter_users() : array();
$rel   = ( 'release' === $type );
?>
<div class="card border-0 shadow-sm mb-3" id="psm-history">
	<div class="card-body">
		<h2 class="h6 mb-3"><?php echo esc_html( $htitle ); ?>
			<?php if ( ! $all ) : ?><small class="text-muted fw-normal">— <?php echo $team ? esc_html__( "your team's transactions", 'product-stock-management' ) : esc_html__( 'your transactions', 'product-stock-management' ); ?></small><?php endif; ?></h2>
		<form method="get" class="row g-2 mb-3">
			<?php foreach ( $hbase as $k => $v ) : ?><input type="hidden" name="<?php echo esc_attr( ! is_admin() && 'page' === $k ? 'psm_page' : $k ); ?>" value="<?php echo esc_attr( $v ); ?>"><?php endforeach; ?>
			<div class="col-12 col-md-6 col-xl-3"><input type="search" class="form-control" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Product, SKU, transaction, invoice', 'product-stock-management' ); ?>"></div>
			<div class="col-6 col-md-3 col-xl-2"><input type="date" class="form-control" name="from" value="<?php echo esc_attr( $from ); ?>" aria-label="<?php esc_attr_e( 'From date', 'product-stock-management' ); ?>"></div>
			<div class="col-6 col-md-3 col-xl-2"><input type="date" class="form-control" name="to" value="<?php echo esc_attr( $to ); ?>" aria-label="<?php esc_attr_e( 'To date', 'product-stock-management' ); ?>"></div>
			<?php if ( ! $fixed ) : ?>
				<div class="col-6 col-md-4 col-xl-2"><select class="form-select" name="type">
					<option value=""><?php esc_html_e( 'All types', 'product-stock-management' ); ?></option>
					<option value="entry" <?php selected( $type, 'entry' ); ?>><?php esc_html_e( 'Stock Entry', 'product-stock-management' ); ?></option>
					<option value="release" <?php selected( $type, 'release' ); ?>><?php esc_html_e( 'Stock Release', 'product-stock-management' ); ?></option></select></div>
			<?php endif; ?>
			<?php if ( $all || $team ) : ?>
				<div class="col-6 col-md-4 col-xl-2"><select class="form-select" name="user">
					<option value="0"><?php esc_html_e( 'All users', 'product-stock-management' ); ?></option>
					<?php foreach ( $users as $u ) : ?><option value="<?php echo esc_attr( $u->ID ); ?>" <?php selected( $uid, (int) $u->ID ); ?>><?php echo esc_html( $u->label ); ?></option><?php endforeach; ?></select></div>
			<?php endif; ?>
			<div class="col-12 col-md-auto d-flex gap-2">
				<button class="btn btn-primary"><i class="bi bi-funnel"></i> <?php esc_html_e( 'Filter', 'product-stock-management' ); ?></button>
				<a class="btn btn-outline-secondary" href="<?php echo esc_url( admin_url( add_query_arg( $hbase, 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Reset', 'product-stock-management' ); ?></a>
			</div>
		</form>

		<div class="table-responsive">
			<table class="table table-hover table-sm align-middle mb-0">
				<thead class="table-light"><tr>
					<th><?php esc_html_e( 'Date & time', 'product-stock-management' ); ?></th>
					<th class="d-none d-md-table-cell"><?php esc_html_e( 'Transaction', 'product-stock-management' ); ?></th>
					<th><?php esc_html_e( 'Product', 'product-stock-management' ); ?></th>
					<?php if ( ! $fixed ) : ?><th><?php esc_html_e( 'Type', 'product-stock-management' ); ?></th><?php endif; ?>
					<th class="text-end"><?php esc_html_e( 'Qty', 'product-stock-management' ); ?></th>
					<th class="d-none d-lg-table-cell text-end"><?php esc_html_e( 'Previous', 'product-stock-management' ); ?></th>
					<th class="d-none d-lg-table-cell text-end"><?php esc_html_e( 'Updated', 'product-stock-management' ); ?></th>
					<th class="text-end d-none d-sm-table-cell"><?php esc_html_e( 'Total', 'product-stock-management' ); ?></th>
					<th class="d-none d-xl-table-cell"><?php esc_html_e( 'Invoice / Ref', 'product-stock-management' ); ?></th>
					<th><?php esc_html_e( 'User', 'product-stock-management' ); ?></th>
					<th class="d-none d-xl-table-cell"><?php esc_html_e( 'Notes', 'product-stock-management' ); ?></th>
					<?php if ( $can_print ) : ?><th class="text-end"><?php esc_html_e( 'Print', 'product-stock-management' ); ?></th><?php endif; ?>
				</tr></thead>
				<tbody>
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
				</tbody>
			</table>
		</div>
		<?php
		if ( $pages > 1 ) {
			$links = paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $pages, 'type' => 'array', 'prev_text' => '&laquo;', 'next_text' => '&raquo;' ) );
			echo '<nav class="mt-3"><ul class="pagination pagination-sm flex-wrap mb-0">';
			foreach ( (array) $links as $l ) {
				$active = false !== strpos( $l, 'current' );
				echo '<li class="page-item' . ( $active ? ' active' : '' ) . '">' . str_replace( array( 'page-numbers', 'current' ), array( 'page-link', '' ), wp_kses_post( $l ) ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</ul></nav>';
		}
		?>
	</div>
</div>
