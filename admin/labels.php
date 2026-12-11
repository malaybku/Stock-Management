<?php
defined( 'ABSPATH' ) || exit;
?>
<div class="psm-notices"></div>
<div class="row g-3">
	<div class="col-12 col-xl-5">
		<div class="card border-0 shadow-sm h-100"><div class="card-body">
			<h2 class="h6"><?php esc_html_e( '1. Choose products', 'product-stock-management' ); ?></h2>
			<div class="position-relative mb-2">
				<input type="search" id="psml-search" class="form-control" placeholder="<?php esc_attr_e( 'Search name, SKU or barcode…', 'product-stock-management' ); ?>" autocomplete="off">
				<div id="psml-results" class="psm-suggest list-group shadow" hidden></div>
			</div>
			<div class="d-flex align-items-center gap-2 mb-2 small">
				<span class="text-muted"><?php esc_html_e( 'Copies for all:', 'product-stock-management' ); ?></span>
				<input type="number" id="psml-copies-all" class="form-control form-control-sm" style="width:5rem" min="1" max="500" value="1">
				<button type="button" class="btn btn-sm btn-outline-secondary" id="psml-apply-all"><?php esc_html_e( 'Apply', 'product-stock-management' ); ?></button>
				<button type="button" class="btn btn-sm btn-outline-secondary ms-auto" id="psml-clear"><?php esc_html_e( 'Clear', 'product-stock-management' ); ?></button>
			</div>
			<div class="table-responsive"><table class="table table-sm align-middle mb-0">
				<thead class="table-light"><tr><th><?php esc_html_e( 'Product', 'product-stock-management' ); ?></th><th style="width:6rem"><?php esc_html_e( 'Copies', 'product-stock-management' ); ?></th><th></th></tr></thead>
				<tbody id="psml-items"><tr><td colspan="3" class="text-muted text-center py-3"><?php esc_html_e( 'No products selected yet.', 'product-stock-management' ); ?></td></tr></tbody>
			</table></div>
			<div class="small text-muted mt-2"><?php esc_html_e( 'Total labels:', 'product-stock-management' ); ?> <strong id="psml-total">0</strong></div>
		</div></div>
	</div>
	<div class="col-12 col-xl-7">
		<div class="card border-0 shadow-sm h-100"><div class="card-body">
			<h2 class="h6"><?php esc_html_e( '2. Label size & content', 'product-stock-management' ); ?></h2>
			<div class="row g-2">
				<div class="col-12"><label class="form-label"><?php esc_html_e( 'Label size / paper', 'product-stock-management' ); ?></label><select id="psml-preset" class="form-select"></select></div>
				<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Width (mm)', 'product-stock-management' ); ?></label><input type="number" id="psml-w" class="form-control" min="15" max="210" step="0.1"></div>
				<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Height (mm)', 'product-stock-management' ); ?></label><input type="number" id="psml-h" class="form-control" min="10" max="297" step="0.1"></div>
				<div class="col-6 col-md-3 psml-sheet"><label class="form-label"><?php esc_html_e( 'Columns', 'product-stock-management' ); ?></label><input type="number" id="psml-cols" class="form-control" min="1" max="12"></div>
				<div class="col-6 col-md-3 psml-sheet"><label class="form-label"><?php esc_html_e( 'Rows', 'product-stock-management' ); ?></label><input type="number" id="psml-rows" class="form-control" min="1" max="30"></div>
				<div class="col-6 col-md-3 psml-sheet"><label class="form-label"><?php esc_html_e( 'Top margin', 'product-stock-management' ); ?></label><input type="number" id="psml-mt" class="form-control" min="0" step="0.1"></div>
				<div class="col-6 col-md-3 psml-sheet"><label class="form-label"><?php esc_html_e( 'Left margin', 'product-stock-management' ); ?></label><input type="number" id="psml-ml" class="form-control" min="0" step="0.1"></div>
				<div class="col-6 col-md-3 psml-sheet"><label class="form-label"><?php esc_html_e( 'Column gap', 'product-stock-management' ); ?></label><input type="number" id="psml-gx" class="form-control" min="0" step="0.1"></div>
				<div class="col-6 col-md-3 psml-sheet"><label class="form-label"><?php esc_html_e( 'Row gap', 'product-stock-management' ); ?></label><input type="number" id="psml-gy" class="form-control" min="0" step="0.1"></div>
				<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'Code', 'product-stock-management' ); ?></label>
					<select id="psml-code" class="form-select"><option value="code128">Barcode (Code 128)</option><option value="qr">QR code</option><option value="none"><?php esc_html_e( 'No code', 'product-stock-management' ); ?></option></select></div>
				<div class="col-12 col-md-6 d-flex flex-wrap align-items-end gap-3 pb-1">
					<div class="form-check"><input class="form-check-input" type="checkbox" id="psml-f-logo" checked><label class="form-check-label" for="psml-f-logo"><?php esc_html_e( 'Logo', 'product-stock-management' ); ?></label></div>
					<div class="form-check"><input class="form-check-input" type="checkbox" id="psml-f-name" checked><label class="form-check-label" for="psml-f-name"><?php esc_html_e( 'Name', 'product-stock-management' ); ?></label></div>
					<div class="form-check"><input class="form-check-input" type="checkbox" id="psml-f-price" checked><label class="form-check-label" for="psml-f-price"><?php esc_html_e( 'Price', 'product-stock-management' ); ?></label></div>
					<div class="form-check"><input class="form-check-input" type="checkbox" id="psml-f-unit" checked><label class="form-check-label" for="psml-f-unit"><?php esc_html_e( 'Unit', 'product-stock-management' ); ?></label></div>
					<div class="form-check"><input class="form-check-input" type="checkbox" id="psml-f-sku" checked><label class="form-check-label" for="psml-f-sku">SKU</label></div>
				</div>
			</div>
			<div class="d-grid d-md-flex justify-content-md-end mt-3"><button type="button" class="btn btn-primary btn-lg" id="psml-print"><i class="bi bi-printer"></i> <?php esc_html_e( 'Print labels', 'product-stock-management' ); ?></button></div>
			<p class="small text-muted mt-2 mb-0"><?php esc_html_e( 'In the print dialog set margins to "None" and scale to 100%. Roll printers: choose the label size as paper size.', 'product-stock-management' ); ?></p>
		</div></div>
	</div>
	<div class="col-12">
		<div class="card border-0 shadow-sm"><div class="card-body">
			<h2 class="h6"><?php esc_html_e( 'Preview', 'product-stock-management' ); ?></h2>
			<div id="psml-preview" class="psml-preview"><p class="text-muted mb-0"><?php esc_html_e( 'Select products to see the labels.', 'product-stock-management' ); ?></p></div>
		</div></div>
	</div>
</div>
