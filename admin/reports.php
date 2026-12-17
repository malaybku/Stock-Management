<?php
defined( 'ABSPATH' ) || exit;

$catalog = PSM_Reports::available();
$key     = isset( $_GET['report'] ) ? sanitize_key( wp_unslash( $_GET['report'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
$key     = isset( $catalog[ $key ] ) ? $key : '';
$scope   = PSM_Permissions::scope_user_ids();
$all     = null === $scope || count( $scope ) > 1;   // show the user filter to Super Admin and Managers
$f       = $key ? PSM_Reports::filters( $_GET, $key ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
$cats    = PSM_Products::categories();
$users   = $all ? PSM_Users::filter_users() : array();
$val     = static fn( $k ) => $f[ $k ] ?? '';
?>
<div class="card border-0 shadow-sm mb-3 psm-noprint"><div class="card-body">
	<form method="get" class="row g-2 align-items-end">
		<?php if ( is_admin() ) : ?><input type="hidden" name="page" value="psm-reports"><?php else : ?><input type="hidden" name="psm_page" value="psm-reports"><?php endif; ?>
		<div class="col-12 col-lg-4"><label class="form-label"><?php esc_html_e( 'Report', 'product-stock-management' ); ?></label>
			<select class="form-select" name="report" id="psm-report-select" required>
				<option value=""><?php esc_html_e( 'Choose a report…', 'product-stock-management' ); ?></option>
				<?php foreach ( $catalog as $k => $c ) : ?><option value="<?php echo esc_attr( $k ); ?>" data-uses="<?php echo esc_attr( implode( ',', $c[3] ) ); ?>" <?php selected( $key, $k ); ?>><?php echo esc_html( $c[0] ); ?></option><?php endforeach; ?></select></div>
		<div class="col-6 col-lg-2" data-filter="date"><label class="form-label"><?php esc_html_e( 'Start date', 'product-stock-management' ); ?></label><input type="date" class="form-control" name="from" value="<?php echo esc_attr( $val( 'from' ) ); ?>"></div>
		<div class="col-6 col-lg-2" data-filter="date"><label class="form-label"><?php esc_html_e( 'End date', 'product-stock-management' ); ?></label><input type="date" class="form-control" name="to" value="<?php echo esc_attr( $val( 'to' ) ); ?>"></div>
		<div class="col-12 col-lg-4" data-filter="product"><label class="form-label"><?php esc_html_e( 'Product (name / SKU)', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="product" value="<?php echo esc_attr( $val( 'product' ) ); ?>"></div>
		<div class="col-6 col-lg-3" data-filter="category"><label class="form-label"><?php esc_html_e( 'Category', 'product-stock-management' ); ?></label>
			<select class="form-select" name="category"><option value="0"><?php esc_html_e( 'All', 'product-stock-management' ); ?></option>
				<?php foreach ( $cats as $c ) : ?><option value="<?php echo esc_attr( $c->id ); ?>" <?php selected( (int) $val( 'category' ), (int) $c->id ); ?>><?php echo esc_html( $c->name ); ?></option><?php endforeach; ?></select></div>
		<?php if ( $all ) : ?>
			<div class="col-6 col-lg-3" data-filter="user"><label class="form-label"><?php esc_html_e( 'User', 'product-stock-management' ); ?></label>
				<select class="form-select" name="user"><option value="0"><?php esc_html_e( 'All users', 'product-stock-management' ); ?></option>
					<?php foreach ( $users as $u ) : ?><option value="<?php echo esc_attr( $u->ID ); ?>" <?php selected( (int) $val( 'user' ), (int) $u->ID ); ?>><?php echo esc_html( $u->label ); ?></option><?php endforeach; ?></select></div>
		<?php endif; ?>
		<div class="col-6 col-lg-3" data-filter="type"><label class="form-label"><?php esc_html_e( 'Transaction type', 'product-stock-management' ); ?></label>
			<select class="form-select" name="type"><option value=""><?php esc_html_e( 'All', 'product-stock-management' ); ?></option>
				<option value="entry" <?php selected( $val( 'type' ), 'entry' ); ?>><?php esc_html_e( 'Stock entry', 'product-stock-management' ); ?></option>
				<option value="release" <?php selected( $val( 'type' ), 'release' ); ?>><?php esc_html_e( 'Stock release', 'product-stock-management' ); ?></option>
				<option value="opening" <?php selected( $val( 'type' ), 'opening' ); ?>><?php esc_html_e( 'Opening stock', 'product-stock-management' ); ?></option></select></div>
		<div class="col-6 col-lg-3" data-filter="customer"><label class="form-label"><?php esc_html_e( 'Customer', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="customer" value="<?php echo esc_attr( $val( 'customer' ) ); ?>"></div>
		<div class="col-6 col-lg-3" data-filter="supplier"><label class="form-label"><?php esc_html_e( 'Supplier', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="supplier" value="<?php echo esc_attr( $val( 'supplier' ) ); ?>"></div>
		<div class="col-12 col-lg-auto"><button class="btn btn-primary w-100"><i class="bi bi-play-fill"></i> <?php esc_html_e( 'View report', 'product-stock-management' ); ?></button></div>
	</form>
</div></div>

<?php if ( ! $key ) : ?>
	<div class="row g-3 row-cols-1 row-cols-md-2 row-cols-xl-3">
		<?php foreach ( $catalog as $k => $c ) : ?>
			<div class="col"><a class="card border-0 shadow-sm h-100 text-decoration-none psm-tile" href="<?php echo esc_url( admin_url( 'admin.php?page=psm-reports&report=' . $k ) ); ?>">
				<div class="card-body d-flex align-items-center gap-3"><span class="psm-icon bg-primary-subtle text-primary-emphasis"><i class="bi bi-file-earmark-bar-graph"></i></span><span class="fw-semibold text-body"><?php echo esc_html( $c[0] ); ?></span></div></a></div>
		<?php endforeach; ?>
	</div>
	<?php
	return;
endif;

$res  = PSM_Reports::run( $key, $f );
$s    = PSM_Settings::all();
$logo = $s['shop_logo_id'] ? wp_get_attachment_image_url( (int) $s['shop_logo_id'], 'medium' ) : '';
$sig  = $s['signature_id'] ? wp_get_attachment_image_url( (int) $s['signature_id'], 'medium' ) : '';
$exp  = static fn( $fmt ) => PSM_Helpers::nonce_url( add_query_arg( array_merge( array( 'action' => 'psm_report_export', 'format' => $fmt ), PSM_Reports::query_args_from_filters( $key, $f ) ), admin_url( 'admin-post.php' ) ), 'psm_report_export' );
$addr = trim( implode( ', ', array_filter( array( $s['shop_address'], $s['shop_city'], $s['shop_state'], $s['shop_pin'] ) ) ) );
$contact = trim( implode( ' | ', array_filter( array( $s['shop_phone'], $s['shop_email'], $s['shop_gst'] ? 'GST: ' . $s['shop_gst'] : '' ) ) ) );
?>
<div class="d-flex flex-wrap gap-2 mb-3 psm-noprint">
	<button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer"></i> <?php esc_html_e( 'Print', 'product-stock-management' ); ?></button>
	<a class="btn btn-outline-success" href="<?php echo esc_url( $exp( 'csv' ) ); ?>"><i class="bi bi-filetype-csv"></i> CSV</a>
	<a class="btn btn-outline-success" href="<?php echo esc_url( $exp( 'xlsx' ) ); ?>"><i class="bi bi-file-earmark-excel"></i> Excel</a>
	<a class="btn btn-outline-danger" href="<?php echo esc_url( $exp( 'pdf' ) ); ?>"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
</div>

<div class="card border-0 shadow-sm psm-report-print"><div class="card-body">
	<div class="d-flex align-items-center gap-3 mb-3 pb-3 border-bottom">
		<?php if ( $logo ) : ?><img src="<?php echo esc_url( $logo ); ?>" alt="" style="max-height:64px;width:auto"><?php endif; ?>
		<div class="flex-grow-1"><div class="h5 mb-0"><?php echo esc_html( $s['shop_name'] ); ?></div>
			<?php if ( $addr ) : ?><div class="small text-muted"><?php echo esc_html( $addr ); ?></div><?php endif; ?>
			<?php if ( $contact ) : ?><div class="small text-muted"><?php echo esc_html( $contact ); ?></div><?php endif; ?></div>
		<div class="text-end small text-muted"><?php esc_html_e( 'Generated', 'product-stock-management' ); ?><br><?php echo esc_html( PSM_Helpers::datetime( current_time( 'mysql' ) ) ); ?></div>
	</div>
	<h2 class="h5 mb-1"><?php echo esc_html( $res['title'] ); ?></h2>
	<p class="text-muted small mb-3">
		<?php
		if ( $f['from'] || $f['to'] ) {
			echo esc_html( ( $f['from'] ? PSM_Helpers::date( $f['from'] ) : '…' ) . ' – ' . ( $f['to'] ? PSM_Helpers::date( $f['to'] ) : '…' ) );
		} else {
			esc_html_e( 'All dates', 'product-stock-management' );
		}
		?>
		· <?php echo esc_html( sprintf( _n( '%d row', '%d rows', count( $res['rows'] ), 'product-stock-management' ), count( $res['rows'] ) ) ); ?></p>

	<div class="table-responsive">
		<table class="table table-sm table-striped align-middle psm-report-table mb-0">
			<thead class="table-light"><tr>
				<?php foreach ( $res['columns'] as $c ) : ?><th class="<?php echo in_array( $c['type'], array( 'qty', 'money', 'int', 'pct' ), true ) ? 'text-end' : ''; ?> text-nowrap"><?php echo esc_html( $c['label'] ); ?></th><?php endforeach; ?>
			</tr></thead>
			<tbody>
			<?php if ( ! $res['rows'] ) : ?><tr><td colspan="<?php echo esc_attr( max( 1, count( $res['columns'] ) ) ); ?>" class="text-center text-muted py-4"><?php esc_html_e( 'No data for these filters.', 'product-stock-management' ); ?></td></tr><?php endif; ?>
			<?php foreach ( $res['rows'] as $row ) : ?>
				<tr><?php foreach ( $res['columns'] as $c ) : ?><td class="<?php echo in_array( $c['type'], array( 'qty', 'money', 'int', 'pct' ), true ) ? 'text-end' : ''; ?>"><?php echo esc_html( PSM_Reports::format( $row[ $c['key'] ] ?? '', $c['type'] ) ); ?></td><?php endforeach; ?></tr>
			<?php endforeach; ?>
			</tbody>
			<?php if ( $res['rows'] && $res['totals'] ) : ?>
				<tfoot class="table-group-divider"><tr class="fw-bold">
					<?php foreach ( $res['columns'] as $i => $c ) : ?>
						<td class="<?php echo in_array( $c['type'], array( 'qty', 'money', 'int', 'pct' ), true ) ? 'text-end' : ''; ?>">
							<?php echo isset( $res['totals'][ $c['key'] ] ) ? esc_html( PSM_Reports::format( $res['totals'][ $c['key'] ], $c['type'] ) ) : ( 0 === $i ? esc_html__( 'Total', 'product-stock-management' ) : '' ); ?></td>
					<?php endforeach; ?>
				</tr></tfoot>
			<?php endif; ?>
		</table>
	</div>
	<?php if ( $res['note'] ) : ?><p class="small text-muted mt-3 mb-0"><i class="bi bi-info-circle"></i> <?php echo esc_html( $res['note'] ); ?></p><?php endif; ?>
	<?php if ( $res['truncated'] ) : ?><p class="small text-warning-emphasis mt-2 mb-0"><?php esc_html_e( 'Showing the first 2,000 rows. Use CSV export for the full report.', 'product-stock-management' ); ?></p><?php endif; ?>

	<div class="row mt-5 pt-4 psm-signatures">
		<div class="col-6"><div class="border-top pt-1 small"><?php esc_html_e( 'Prepared by:', 'product-stock-management' ); ?> <?php echo esc_html( PSM_Helpers::user_label( get_current_user_id() ) ); ?></div></div>
		<div class="col-6 text-end">
			<?php if ( $s['signature_enabled'] && $sig ) : ?><img src="<?php echo esc_url( $sig ); ?>" alt="" style="max-height:48px;width:auto"><br><?php endif; ?>
			<span class="d-inline-block border-top pt-1 small px-3"><?php echo esc_html( $s['signature_name'] ?: __( 'Authorized signature', 'product-stock-management' ) ); ?><?php echo $s['signature_designation'] ? ' — ' . esc_html( $s['signature_designation'] ) : ''; ?></span>
		</div>
	</div>
</div></div>
