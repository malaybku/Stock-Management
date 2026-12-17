<?php
defined( 'ABSPATH' ) || exit;

$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list'; // phpcs:ignore WordPress.Security.NonceVerification
$id     = absint( $_GET['id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
$base   = admin_url( 'admin.php?page=psm-products' );
$cats   = PSM_Products::categories();

echo '<div class="psm-notices"></div>';

/* ---------- Add / edit ---------- */
if ( in_array( $action, array( 'add', 'edit' ), true ) ) :
	$prod = ( 'edit' === $action && $id ) ? PSM_Products::get( $id ) : null;
	if ( 'edit' === $action && ! $prod ) {
		echo '<div class="alert alert-warning">' . esc_html__( 'Product not found.', 'product-stock-management' ) . '</div>';
		return;
	}
	$v = static fn( $k, $d = '' ) => $prod ? ( $prod->$k ?? $d ) : $d;
	?>
	<form id="psm-product-form" class="card border-0 shadow-sm" autocomplete="off" novalidate>
		<div class="card-body">
			<input type="hidden" name="id" value="<?php echo esc_attr( $prod ? $prod->id : 0 ); ?>">
			<input type="hidden" name="image_id" id="psm-image-id" value="<?php echo esc_attr( $v( 'image_id', 0 ) ); ?>">
			<div class="row g-3">
				<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'Product name *', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="name" value="<?php echo esc_attr( $v( 'name' ) ); ?>" maxlength="255"></div>
				<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'SKU / code *', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="sku" value="<?php echo esc_attr( $prod ? $v( 'sku' ) : PSM_Products::next_sku() ); ?>" maxlength="100"><?php if ( ! $prod ) : ?><div class="form-text"><?php esc_html_e( 'Generated for you; change it if you like.', 'product-stock-management' ); ?></div><?php endif; ?></div>
				<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Barcode', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="barcode" value="<?php echo esc_attr( $v( 'barcode' ) ); ?>" maxlength="100"></div>
				<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Category', 'product-stock-management' ); ?></label>
					<select class="form-select" name="category_id"><option value="0">—</option>
						<?php foreach ( $cats as $c ) : ?><option value="<?php echo esc_attr( $c->id ); ?>" <?php selected( (int) $v( 'category_id', 0 ), (int) $c->id ); ?>><?php echo esc_html( $c->name ); ?></option><?php endforeach; ?></select></div>
				<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Or new category', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="new_category" maxlength="190"><div class="form-text"><a href="<?php echo esc_url( admin_url( 'admin.php?page=psm-categories' ) ); ?>"><?php esc_html_e( 'Manage categories', 'product-stock-management' ); ?></a></div></div>
				<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Unit', 'product-stock-management' ); ?></label>
					<select class="form-select" name="unit">
						<?php
						$cur = $v( 'unit', PSM_Settings::get( 'default_unit', 'Piece' ) );
						foreach ( array_unique( array_merge( PSM_Helpers::units(), array( $cur ) ) ) as $u ) :
							?>
							<option value="<?php echo esc_attr( $u ); ?>" <?php selected( $cur, $u ); ?>><?php echo esc_html( $u ); ?></option>
						<?php endforeach; ?></select></div>
				<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Status', 'product-stock-management' ); ?></label>
					<select class="form-select" name="status">
						<option value="active" <?php selected( $v( 'status', 'active' ), 'active' ); ?>><?php esc_html_e( 'Active', 'product-stock-management' ); ?></option>
						<option value="inactive" <?php selected( $v( 'status', 'active' ), 'inactive' ); ?>><?php esc_html_e( 'Inactive', 'product-stock-management' ); ?></option></select></div>
				<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Purchase price', 'product-stock-management' ); ?></label><input type="number" inputmode="decimal" step="0.01" min="0" class="form-control" name="purchase_price" value="<?php echo esc_attr( $v( 'purchase_price', '0' ) ); ?>"></div>
				<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Selling price', 'product-stock-management' ); ?></label><input type="number" inputmode="decimal" step="0.01" min="0" class="form-control" name="selling_price" value="<?php echo esc_attr( $v( 'selling_price', '0' ) ); ?>"></div>
				<?php if ( ! $prod ) : ?>
					<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Opening stock', 'product-stock-management' ); ?></label><input type="number" inputmode="decimal" step="any" min="0" class="form-control" name="opening_stock" value="0"></div>
				<?php else : ?>
					<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Current stock', 'product-stock-management' ); ?></label><input type="text" class="form-control" value="<?php echo esc_attr( PSM_Helpers::qty( $prod->current_stock ) ); ?>" disabled><div class="form-text"><?php esc_html_e( 'Changes via stock entry / release only.', 'product-stock-management' ); ?></div></div>
				<?php endif; ?>
				<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Minimum stock alert', 'product-stock-management' ); ?></label><input type="number" inputmode="decimal" step="any" min="0" class="form-control" name="min_stock" value="<?php echo esc_attr( PSM_Helpers::qty( $v( 'min_stock', 0 ) ) ); ?>"></div>
				<div class="col-12"><label class="form-label"><?php esc_html_e( 'Description', 'product-stock-management' ); ?></label><textarea class="form-control" name="description" rows="3"><?php echo esc_textarea( $v( 'description' ) ); ?></textarea></div>
				<div class="col-12 d-flex align-items-center gap-3">
					<button type="button" class="btn btn-outline-secondary psm-pick-image"><i class="bi bi-image"></i> <?php esc_html_e( 'Choose image', 'product-stock-management' ); ?></button>
					<span id="psm-image-preview"><?php echo ( $v( 'image_id', 0 ) ) ? wp_get_attachment_image( (int) $v( 'image_id', 0 ), array( 60, 60 ), false, array( 'class' => 'rounded' ) ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				</div>
			</div>
		</div>
		<div class="card-footer bg-transparent d-flex gap-2 justify-content-end">
			<a class="btn btn-outline-secondary" href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Cancel', 'product-stock-management' ); ?></a>
			<button type="submit" class="btn btn-primary"><?php echo $prod ? esc_html__( 'Update product', 'product-stock-management' ) : esc_html__( 'Add product', 'product-stock-management' ); ?></button>
		</div>
	</form>
	<?php
	return;
endif;

/* ---------- Details ---------- */
if ( 'view' === $action && $id ) :
	$prod = PSM_Products::get( $id );
	if ( ! $prod ) {
		echo '<div class="alert alert-warning">' . esc_html__( 'Product not found.', 'product-stock-management' ) . '</div>';
		return;
	}
	$hist = PSM_Transactions::query( array( 'product_id' => $id, 'per_page' => 20 ) );
	?>
	<a class="btn btn-sm btn-outline-secondary mb-3" href="<?php echo esc_url( $base ); ?>"><i class="bi bi-arrow-left"></i> <?php esc_html_e( 'All products', 'product-stock-management' ); ?></a>
	<div class="card border-0 shadow-sm mb-3"><div class="card-body">
		<div class="d-flex gap-3 align-items-start">
			<?php if ( $prod->image_id ) { echo wp_get_attachment_image( (int) $prod->image_id, array( 96, 96 ), false, array( 'class' => 'rounded' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<div><h2 class="h5 mb-1"><?php echo esc_html( $prod->name ); ?></h2><span class="badge text-bg-secondary"><?php echo esc_html( $prod->sku ); ?></span>
				<span class="badge text-bg-<?php echo 'active' === $prod->status ? 'success' : 'secondary'; ?>"><?php echo esc_html( ucfirst( $prod->status ) ); ?></span></div>
		</div>
		<div class="row g-3 mt-1">
			<?php
			$avg  = PSM_Products::average_cost( (int) $prod->id );
			$sub  = array( // small grey line under a value
				__( 'Average purchase price', 'product-stock-management' ) => sprintf( __( 'Latest purchase: %s', 'product-stock-management' ), PSM_Helpers::money( $prod->purchase_price ) ),
			);
			$info = array(
				__( 'Current stock', 'product-stock-management' ) => PSM_Helpers::qty( $prod->current_stock ) . ' ' . $prod->unit,
				__( 'Opening stock', 'product-stock-management' ) => PSM_Helpers::qty( $prod->opening_stock ),
				__( 'Category', 'product-stock-management' )      => (string) $prod->category_name ?: '—',
				__( 'Barcode', 'product-stock-management' )       => (string) $prod->barcode ?: '—',
				__( 'Average purchase price', 'product-stock-management' ) => null === $avg ? PSM_Helpers::money( $prod->purchase_price ) : PSM_Helpers::money( $avg ),
				__( 'Selling price', 'product-stock-management' ) => PSM_Helpers::money( $prod->selling_price ),
				__( 'Minimum stock alert', 'product-stock-management' ) => PSM_Helpers::qty( $prod->min_stock ),
				__( 'Last updated', 'product-stock-management' )  => PSM_Helpers::datetime( $prod->updated_at ),
			);
			foreach ( $info as $k => $val ) :
				?>
				<div class="col-6 col-md-3"><div class="small text-muted"><?php echo esc_html( $k ); ?></div><div class="fw-semibold"><?php echo esc_html( $val ); ?></div><?php if ( isset( $sub[ $k ] ) ) : ?><div class="small text-muted"><?php echo esc_html( $sub[ $k ] ); ?></div><?php endif; ?></div>
			<?php endforeach; ?>
		</div>
		<?php if ( $prod->description ) : ?><p class="mt-3 mb-0"><?php echo esc_html( $prod->description ); ?></p><?php endif; ?>
	</div></div>
	<div class="card border-0 shadow-sm"><div class="card-body">
		<h2 class="h6"><?php esc_html_e( 'Recent transactions', 'product-stock-management' ); ?></h2>
		<div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0"><thead class="table-light"><tr>
			<th><?php esc_html_e( 'Date', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'Type', 'product-stock-management' ); ?></th><th class="text-end"><?php esc_html_e( 'Qty', 'product-stock-management' ); ?></th><th class="text-end"><?php esc_html_e( 'Purchase / selling price', 'product-stock-management' ); ?></th><th class="text-end"><?php esc_html_e( 'Previous → Updated', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'User', 'product-stock-management' ); ?></th></tr></thead><tbody>
			<?php foreach ( $hist['items'] as $r ) : ?>
				<tr><td class="text-nowrap"><?php echo esc_html( PSM_Helpers::datetime( $r->created_at ) ); ?></td><td><?php echo esc_html( ucfirst( $r->type ) ); ?></td><td class="text-end"><?php echo esc_html( PSM_Helpers::qty( $r->quantity ) ); ?></td>
					<td class="text-end text-nowrap">
						<?php if ( (float) $r->unit_price > 0 ) : ?>
							<?php echo esc_html( PSM_Helpers::money( $r->unit_price ) ); ?> <span class="badge text-bg-<?php echo 'release' === $r->type ? 'warning' : 'success'; ?>"><?php echo esc_html( 'release' === $r->type ? __( 'selling', 'product-stock-management' ) : __( 'purchase', 'product-stock-management' ) ); ?></span>
						<?php else : ?>—<?php endif; ?>
					</td>
					<td class="text-end text-nowrap"><?php echo esc_html( PSM_Helpers::qty( $r->previous_stock ) . ' → ' . PSM_Helpers::qty( $r->updated_stock ) ); ?></td><td><?php echo esc_html( PSM_Helpers::user_label( $r->user_id, (string) $r->user_name ) ); ?></td></tr>
			<?php endforeach; ?>
			<?php if ( ! $hist['items'] ) : ?><tr><td colspan="6" class="text-center text-muted py-3"><?php esc_html_e( 'No transactions yet.', 'product-stock-management' ); ?></td></tr><?php endif; ?>
		</tbody></table></div>
	</div></div>
	<?php
	return;
endif;

/* ---------- List ---------- */
$g = static fn( $k ) => isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
$paged = max( 1, absint( $g( 'paged' ) ) );
$args  = array(
	'search' => $g( 's' ), 'category_id' => absint( $g( 'cat' ) ), 'status' => sanitize_key( $g( 'status' ) ), 'stock' => sanitize_key( $g( 'stock' ) ),
	'orderby' => sanitize_key( $g( 'orderby' ) ) ?: 'id', 'order' => sanitize_key( $g( 'order' ) ) ?: 'desc', 'page' => $paged,
);
$res   = PSM_Products::query( $args );
$pages = (int) ceil( $res['total'] / max( 1, (int) PSM_Settings::get( 'per_page', 20 ) ) );
$thr   = (float) PSM_Settings::get( 'low_stock_threshold', 10 );
?>
<div class="card border-0 shadow-sm"><div class="card-body">
	<form method="get" class="row g-2 mb-3">
		<?php if ( is_admin() ) : ?><input type="hidden" name="page" value="psm-products"><?php else : ?><input type="hidden" name="psm_page" value="psm-products"><?php endif; ?>
		<div class="col-12 col-md-6 col-xl-3"><input type="search" class="form-control" name="s" value="<?php echo esc_attr( $args['search'] ); ?>" placeholder="<?php esc_attr_e( 'Search name, SKU, barcode', 'product-stock-management' ); ?>"></div>
		<div class="col-6 col-md-3 col-xl-2"><select class="form-select" name="cat"><option value="0"><?php esc_html_e( 'All categories', 'product-stock-management' ); ?></option>
			<?php foreach ( $cats as $c ) : ?><option value="<?php echo esc_attr( $c->id ); ?>" <?php selected( $args['category_id'], (int) $c->id ); ?>><?php echo esc_html( $c->name ); ?></option><?php endforeach; ?></select></div>
		<div class="col-6 col-md-3 col-xl-2"><select class="form-select" name="status"><option value=""><?php esc_html_e( 'Any status', 'product-stock-management' ); ?></option>
			<option value="active" <?php selected( $args['status'], 'active' ); ?>><?php esc_html_e( 'Active', 'product-stock-management' ); ?></option>
			<option value="inactive" <?php selected( $args['status'], 'inactive' ); ?>><?php esc_html_e( 'Inactive', 'product-stock-management' ); ?></option></select></div>
		<div class="col-6 col-md-3 col-xl-2"><select class="form-select" name="stock"><option value=""><?php esc_html_e( 'Any stock', 'product-stock-management' ); ?></option>
			<option value="low" <?php selected( $args['stock'], 'low' ); ?>><?php esc_html_e( 'Low stock', 'product-stock-management' ); ?></option>
			<option value="out" <?php selected( $args['stock'], 'out' ); ?>><?php esc_html_e( 'Out of stock', 'product-stock-management' ); ?></option></select></div>
		<div class="col-6 col-md-3 col-xl-2"><select class="form-select" name="orderby" aria-label="<?php esc_attr_e( 'Sort by', 'product-stock-management' ); ?>">
			<?php foreach ( array( 'id' => __( 'Newest', 'product-stock-management' ), 'name' => __( 'Name', 'product-stock-management' ), 'sku' => 'SKU', 'stock' => __( 'Stock', 'product-stock-management' ), 'price' => __( 'Price', 'product-stock-management' ) ) as $k => $l ) : ?>
				<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $args['orderby'], $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select></div>
		<div class="col-6 col-md-3 col-xl-1"><select class="form-select" name="order" aria-label="<?php esc_attr_e( 'Order', 'product-stock-management' ); ?>"><option value="desc" <?php selected( strtolower( $args['order'] ), 'desc' ); ?>>↓</option><option value="asc" <?php selected( strtolower( $args['order'] ), 'asc' ); ?>>↑</option></select></div>
		<div class="col-12 col-xl d-flex gap-2">
			<button class="btn btn-outline-primary"><i class="bi bi-funnel"></i> <?php esc_html_e( 'Filter', 'product-stock-management' ); ?></button>
			<a class="btn btn-primary ms-auto" href="<?php echo esc_url( $base . '&action=add' ); ?>"><i class="bi bi-plus-lg"></i> <?php esc_html_e( 'Add product', 'product-stock-management' ); ?></a>
		</div>
	</form>

	<div class="table-responsive"><table class="table table-hover align-middle mb-0">
		<thead class="table-light"><tr>
			<th><?php esc_html_e( 'Product', 'product-stock-management' ); ?></th>
			<th class="d-none d-md-table-cell">SKU</th><th class="d-none d-lg-table-cell"><?php esc_html_e( 'Category', 'product-stock-management' ); ?></th>
			<th><?php esc_html_e( 'Stock', 'product-stock-management' ); ?></th>
			<th class="d-none d-lg-table-cell text-end"><?php esc_html_e( 'Purchase', 'product-stock-management' ); ?></th><th class="d-none d-sm-table-cell text-end"><?php esc_html_e( 'Selling', 'product-stock-management' ); ?></th>
			<th class="d-none d-md-table-cell"><?php esc_html_e( 'Status', 'product-stock-management' ); ?></th><th class="text-end"></th>
		</tr></thead>
		<tbody>
		<?php if ( ! $res['items'] ) : ?><tr><td colspan="8" class="text-center text-muted py-4"><?php esc_html_e( 'No products found.', 'product-stock-management' ); ?></td></tr><?php endif; ?>
		<?php
		foreach ( $res['items'] as $p ) :
			$stock = (float) $p->current_stock;
			$limit = (float) $p->min_stock > 0 ? (float) $p->min_stock : $thr;
			$badge = $stock <= 0 ? array( 'danger', __( 'Out of stock', 'product-stock-management' ) ) : ( $stock <= $limit ? array( 'warning', __( 'Low', 'product-stock-management' ) ) : array( 'success', __( 'In stock', 'product-stock-management' ) ) );
			?>
			<tr>
				<td><strong><?php echo esc_html( $p->name ); ?></strong><div class="small text-muted d-md-none"><?php echo esc_html( $p->sku ); ?></div></td>
				<td class="d-none d-md-table-cell"><?php echo esc_html( $p->sku ); ?></td>
				<td class="d-none d-lg-table-cell"><?php echo esc_html( (string) $p->category_name ); ?></td>
				<td class="text-nowrap"><?php echo esc_html( PSM_Helpers::qty( $stock ) . ' ' . $p->unit ); ?> <span class="badge text-bg-<?php echo esc_attr( $badge[0] ); ?>"><?php echo esc_html( $badge[1] ); ?></span></td>
				<td class="d-none d-lg-table-cell text-end"><?php echo esc_html( PSM_Helpers::money( $p->purchase_price ) ); ?></td>
				<td class="d-none d-sm-table-cell text-end"><?php echo esc_html( PSM_Helpers::money( $p->selling_price ) ); ?></td>
				<td class="d-none d-md-table-cell"><?php echo esc_html( ucfirst( $p->status ) ); ?></td>
				<td class="text-end text-nowrap">
					<a class="btn btn-sm btn-outline-secondary" href="<?php echo esc_url( $base . '&action=view&id=' . $p->id ); ?>" title="<?php esc_attr_e( 'View', 'product-stock-management' ); ?>"><i class="bi bi-eye"></i></a>
					<a class="btn btn-sm btn-outline-primary" href="<?php echo esc_url( $base . '&action=edit&id=' . $p->id ); ?>" title="<?php esc_attr_e( 'Edit', 'product-stock-management' ); ?>"><i class="bi bi-pencil"></i></a>
					<?php if ( current_user_can( 'psm_delete_products' ) ) : ?>
						<button type="button" class="btn btn-sm btn-outline-danger psm-delete-product" data-id="<?php echo esc_attr( $p->id ); ?>" title="<?php esc_attr_e( 'Delete', 'product-stock-management' ); ?>"><i class="bi bi-trash"></i></button>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table></div>
	<?php
	if ( $pages > 1 ) {
		$links = paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $pages, 'type' => 'array', 'prev_text' => '&laquo;', 'next_text' => '&raquo;' ) );
		echo '<nav class="mt-3"><ul class="pagination pagination-sm flex-wrap mb-0">';
		foreach ( (array) $links as $l ) {
			echo '<li class="page-item' . ( false !== strpos( $l, 'current' ) ? ' active' : '' ) . '">' . str_replace( array( 'page-numbers', 'current' ), array( 'page-link', '' ), wp_kses_post( $l ) ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul></nav>';
	}
	?>
</div></div>
