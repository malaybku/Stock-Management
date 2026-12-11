<?php
defined( 'ABSPATH' ) || exit;

$cats       = PSM_Categories::all_with_counts();
$can_edit   = current_user_can( 'psm_manage_products' );
$can_delete = current_user_can( 'psm_delete_products' );
?>
<div class="psm-notices"></div>
<div class="row g-3">
	<?php if ( $can_edit ) : ?>
		<div class="col-12 col-lg-4">
			<div class="card border-0 shadow-sm"><div class="card-body">
				<h2 class="h6"><i class="bi bi-tag"></i> <?php esc_html_e( 'Add a category', 'product-stock-management' ); ?></h2>
				<form id="psmc-add" class="d-flex gap-2" novalidate>
					<input type="text" name="name" class="form-control" maxlength="190" placeholder="<?php esc_attr_e( 'Category name', 'product-stock-management' ); ?>" aria-label="<?php esc_attr_e( 'Category name', 'product-stock-management' ); ?>">
					<button class="btn btn-primary text-nowrap" type="submit"><i class="bi bi-plus-lg"></i> <?php esc_html_e( 'Add', 'product-stock-management' ); ?></button>
				</form>
				<p class="small text-muted mt-2 mb-0"><?php esc_html_e( 'Categories group products in the product list, filters and reports. You can also create one while adding a product.', 'product-stock-management' ); ?></p>
			</div></div>
		</div>
	<?php endif; ?>
	<div class="col-12 <?php echo $can_edit ? 'col-lg-8' : ''; ?>">
		<div class="card border-0 shadow-sm"><div class="card-body">
			<div class="table-responsive"><table class="table table-hover align-middle mb-0" id="psmc-table">
				<thead class="table-light"><tr><th><?php esc_html_e( 'Category', 'product-stock-management' ); ?></th><th class="text-end"><?php esc_html_e( 'Products', 'product-stock-management' ); ?></th><th class="text-end"></th></tr></thead>
				<tbody>
				<?php if ( ! $cats ) : ?><tr><td colspan="3" class="text-center text-muted py-4"><?php esc_html_e( 'No categories yet.', 'product-stock-management' ); ?></td></tr><?php endif; ?>
				<?php foreach ( $cats as $c ) : ?>
					<tr data-id="<?php echo esc_attr( $c->id ); ?>" data-count="<?php echo esc_attr( $c->cnt ); ?>">
						<td><span class="psmc-name fw-semibold"><?php echo esc_html( $c->name ); ?></span></td>
						<td class="text-end"><a class="badge text-bg-secondary text-decoration-none" href="<?php echo esc_url( admin_url( 'admin.php?page=psm-products&cat=' . (int) $c->id ) ); ?>"><?php echo esc_html( (string) $c->cnt ); ?></a></td>
						<td class="text-end text-nowrap">
							<?php if ( $can_edit ) : ?><button type="button" class="btn btn-sm btn-outline-primary psmc-edit" title="<?php esc_attr_e( 'Rename', 'product-stock-management' ); ?>"><i class="bi bi-pencil"></i></button><?php endif; ?>
							<?php if ( $can_delete ) : ?><button type="button" class="btn btn-sm btn-outline-danger psmc-del" title="<?php esc_attr_e( 'Delete', 'product-stock-management' ); ?>"><i class="bi bi-trash"></i></button><?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
			<?php if ( ! $can_delete ) : ?><p class="small text-muted mt-3 mb-0"><?php esc_html_e( 'Only the Super Admin can delete categories.', 'product-stock-management' ); ?></p><?php endif; ?>
		</div></div>
	</div>
</div>
