<?php
/**
 * Shared row-based form for stock entry / release (single, multiple and bulk).
 * Expects: $mode ('entry'|'release'), $bulk (bool).
 */
defined( 'ABSPATH' ) || exit;
$is_entry = ( 'entry' === $mode );
?>
<form class="psm-stock-form card border-0 shadow-sm mb-3" data-mode="<?php echo esc_attr( $mode ); ?>" data-bulk="<?php echo $bulk ? '1' : '0'; ?>" data-token="<?php echo esc_attr( wp_generate_password( 24, false, false ) ); ?>" autocomplete="off" novalidate>
	<div class="card-body">
		<div class="row g-3 psm-common mb-3">
			<div class="col-12 col-md-6 col-xl-3">
				<label class="form-label"><?php echo $is_entry ? esc_html__( 'Entry date', 'product-stock-management' ) : esc_html__( 'Release date', 'product-stock-management' ); ?></label>
				<input type="date" class="form-control" name="txn_date" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" max="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
			</div>
			<?php if ( $is_entry ) : ?>
				<div class="col-12 col-md-6 col-xl-3"><label class="form-label"><?php esc_html_e( 'Supplier (optional)', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="supplier_name" maxlength="190"></div>
				<div class="col-12 col-md-6 col-xl-3"><label class="form-label"><?php esc_html_e( 'Reference / challan no.', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="reference_no" maxlength="100"></div>
			<?php else : ?>
				<div class="col-12 col-md-6 col-xl-3"><label class="form-label"><?php esc_html_e( 'Customer name (optional)', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="customer_name" maxlength="190"></div>
				<div class="col-12 col-md-6 col-xl-3"><label class="form-label"><?php esc_html_e( 'Customer contact (optional)', 'product-stock-management' ); ?></label><input type="tel" class="form-control" name="customer_phone" maxlength="40"></div>
				<div class="col-6 col-xl-3"><label class="form-label"><?php esc_html_e( 'Release type', 'product-stock-management' ); ?></label>
					<select class="form-select" name="release_type"><?php foreach ( PSM_Helpers::release_types() as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></div>
				<div class="col-6 col-xl-3"><label class="form-label"><?php esc_html_e( 'Payment method', 'product-stock-management' ); ?></label>
					<select class="form-select" name="payment_method"><option value="">—</option><?php foreach ( PSM_Helpers::payment_methods() as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></div>
			<?php endif; ?>
			<div class="col-12"><label class="form-label"><?php esc_html_e( 'Notes', 'product-stock-management' ); ?></label><textarea class="form-control" name="notes" rows="2"></textarea></div>
		</div>

		<h2 class="h6"><?php esc_html_e( 'Products', 'product-stock-management' ); ?></h2>
		<div class="psm-lines"></div>

		<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
			<div class="d-flex flex-wrap gap-2">
				<button type="button" class="btn btn-outline-primary psm-add-row"><i class="bi bi-plus-lg"></i> <?php esc_html_e( 'Add row', 'product-stock-management' ); ?></button>
				<?php if ( $bulk ) : ?>
					<button type="button" class="btn btn-outline-secondary psm-add-many"><i class="bi bi-list-check"></i> <?php esc_html_e( 'Pick multiple products', 'product-stock-management' ); ?></button>
				<?php endif; ?>
			</div>
			<div class="fs-6"><?php esc_html_e( 'Grand total:', 'product-stock-management' ); ?> <strong class="psm-grand">–</strong></div>
		</div>

		<?php if ( $bulk ) : ?>
			<div class="psm-many border rounded p-3 mt-3" hidden>
				<input type="search" class="form-control mb-2 psm-many-search" placeholder="<?php esc_attr_e( 'Search products…', 'product-stock-management' ); ?>">
				<div class="psm-many-list list-group mb-2"></div>
				<button type="button" class="btn btn-primary btn-sm psm-many-add"><?php esc_html_e( 'Add selected', 'product-stock-management' ); ?></button>
			</div>
		<?php endif; ?>
	</div>
	<div class="card-footer bg-transparent d-grid d-md-flex justify-content-md-end">
		<button type="submit" class="btn btn-primary btn-lg px-4"><i class="bi <?php echo $is_entry ? 'bi-box-arrow-in-down' : 'bi-box-arrow-up'; ?>"></i>
			<?php echo $is_entry ? esc_html__( 'Save stock entry', 'product-stock-management' ) : esc_html__( 'Release stock', 'product-stock-management' ); ?></button>
	</div>
</form>
