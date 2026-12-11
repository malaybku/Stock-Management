<?php
defined( 'ABSPATH' ) || exit;

$tabs = array(
	'products' => array( __( 'Bulk product add', 'product-stock-management' ), 'psm_manage_products', 'bi-box-seam' ),
	'entry'    => array( __( 'Bulk stock entry', 'product-stock-management' ), 'psm_stock_entry', 'bi-box-arrow-in-down' ),
	'release'  => array( __( 'Bulk stock release', 'product-stock-management' ), 'psm_stock_release', 'bi-box-arrow-up' ),
);
$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'products'; // phpcs:ignore WordPress.Security.NonceVerification
if ( ! isset( $tabs[ $tab ] ) || ! current_user_can( $tabs[ $tab ][1] ) ) {
	$tab = 'products';
}
?>
<ul class="nav nav-pills mb-3 flex-wrap gap-1">
	<?php foreach ( $tabs as $k => $t ) : ?>
		<?php if ( current_user_can( $t[1] ) ) : ?>
			<li class="nav-item"><a class="nav-link <?php echo $k === $tab ? 'active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=psm-bulk&tab=' . $k ) ); ?>"><i class="bi <?php echo esc_attr( $t[2] ); ?>"></i> <?php echo esc_html( $t[0] ); ?></a></li>
		<?php endif; ?>
	<?php endforeach; ?>
</ul>
<div class="psm-notices"></div>
<?php if ( 'products' === $tab ) : ?>
	<div class="card border-0 shadow-sm" id="psm-bulk-products"><div class="card-body">
		<p class="text-muted"><?php esc_html_e( 'One product per row. Valid rows are saved together; rows with problems stay on screen with the reason.', 'product-stock-management' ); ?></p>
		<div class="table-responsive">
			<table class="table table-sm align-middle mb-0" style="min-width:980px">
				<thead class="table-light"><tr>
					<th>#</th><th><?php esc_html_e( 'Name *', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'SKU *', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'Barcode', 'product-stock-management' ); ?></th>
					<th><?php esc_html_e( 'Category', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'Unit', 'product-stock-management' ); ?></th>
					<th><?php esc_html_e( 'Purchase', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'Selling', 'product-stock-management' ); ?></th>
					<th><?php esc_html_e( 'Opening', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'Min', 'product-stock-management' ); ?></th><th></th>
				</tr></thead>
				<tbody></tbody>
			</table>
		</div>
		<div class="d-flex flex-wrap gap-2 mt-3">
			<button type="button" class="btn btn-outline-primary psm-bp-add"><i class="bi bi-plus-lg"></i> <?php esc_html_e( 'Add row', 'product-stock-management' ); ?></button>
			<button type="button" class="btn btn-primary ms-auto psm-bp-save"><i class="bi bi-check2-circle"></i> <?php esc_html_e( 'Save products', 'product-stock-management' ); ?></button>
		</div>
	</div></div>
	<?php
else :
	$mode = $tab;
	$bulk = true;
	require PSM_PATH . 'admin/partials/stock-form.php';
endif;
