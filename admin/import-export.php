<?php
defined( 'ABSPATH' ) || exit;

$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'import'; // phpcs:ignore WordPress.Security.NonceVerification
$tab = in_array( $tab, array( 'import', 'export', 'history' ), true ) ? $tab : 'import';
$tabs = array( 'import' => array( __( 'Import', 'product-stock-management' ), 'bi-box-arrow-in-down' ), 'export' => array( __( 'Export', 'product-stock-management' ), 'bi-box-arrow-up' ), 'history' => array( __( 'Import history', 'product-stock-management' ), 'bi-clock-history' ) );
?>
<ul class="nav nav-pills mb-3 flex-wrap gap-1">
	<?php foreach ( $tabs as $k => $t ) : ?>
		<li class="nav-item"><a class="nav-link <?php echo $k === $tab ? 'active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=psm-import-export&tab=' . $k ) ); ?>"><i class="bi <?php echo esc_attr( $t[1] ); ?>"></i> <?php echo esc_html( $t[0] ); ?></a></li>
	<?php endforeach; ?>
</ul>
<div class="psm-notices"></div>

<?php if ( 'import' === $tab ) : ?>
	<div class="card border-0 shadow-sm" id="psm-import"
		data-template-url="<?php echo esc_url( PSM_Helpers::nonce_url( admin_url( 'admin-post.php?action=psm_import_template' ), 'psm_import_template' ) ); ?>"
		data-history-url="<?php echo esc_url( admin_url( 'admin.php?page=psm-import-export&tab=history' ) ); ?>">
		<div class="card-body">
			<div class="alert alert-warning small"><i class="bi bi-exclamation-triangle"></i> <?php esc_html_e( 'Take a backup (export) before large imports. Every import is validated first and logged in the history.', 'product-stock-management' ); ?></div>

			<!-- Step 1 -->
			<div class="psmi-step" data-step="1">
				<h2 class="h6"><?php esc_html_e( 'Step 1 — Choose what to import and upload the file', 'product-stock-management' ); ?></h2>
				<div class="row g-3">
					<div class="col-12 col-lg-6"><label class="form-label"><?php esc_html_e( 'Import type', 'product-stock-management' ); ?></label>
						<select id="psmi-type" class="form-select"><?php foreach ( PSM_Import_Export::types() as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></div>
					<div class="col-12 col-lg-6"><label class="form-label"><?php esc_html_e( 'File (.csv or .xlsx, max 10 MB, 20,000 rows)', 'product-stock-management' ); ?></label>
						<input type="file" id="psmi-file" class="form-control" accept=".csv,.xlsx"></div>
					<div class="col-12 small text-muted"><?php esc_html_e( 'Sample template:', 'product-stock-management' ); ?>
						<a href="#" class="psmi-tpl" data-format="csv">CSV</a> · <a href="#" class="psmi-tpl" data-format="xlsx">Excel</a></div>
				</div>
				<div class="mt-3"><button type="button" class="btn btn-primary" id="psmi-upload"><i class="bi bi-upload"></i> <?php esc_html_e( 'Upload & continue', 'product-stock-management' ); ?></button></div>
			</div>

			<!-- Step 2 -->
			<div class="psmi-step d-none" data-step="2">
				<h2 class="h6"><?php esc_html_e( 'Step 2 — Match your columns', 'product-stock-management' ); ?> <small class="text-muted fw-normal" id="psmi-fileinfo"></small></h2>
				<div class="table-responsive"><table class="table table-sm align-middle"><thead class="table-light"><tr><th><?php esc_html_e( 'Plugin field', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'Column in your file', 'product-stock-management' ); ?></th></tr></thead><tbody id="psmi-map"></tbody></table></div>
				<div class="row g-3" id="psmi-modebox">
					<div class="col-12 col-lg-6"><label class="form-label"><?php esc_html_e( 'If a SKU already exists', 'product-stock-management' ); ?></label>
						<select id="psmi-mode" class="form-select"><option value="skip"><?php esc_html_e( 'Skip the row (keep existing product)', 'product-stock-management' ); ?></option><option value="update"><?php esc_html_e( 'Update the product details (stock is never changed)', 'product-stock-management' ); ?></option></select></div>
				</div>
				<div class="mt-3 d-flex gap-2"><button type="button" class="btn btn-outline-secondary psmi-back" data-to="1"><?php esc_html_e( 'Back', 'product-stock-management' ); ?></button><button type="button" class="btn btn-primary" id="psmi-validate"><i class="bi bi-check2-square"></i> <?php esc_html_e( 'Validate file', 'product-stock-management' ); ?></button></div>
			</div>

			<!-- Step 3 -->
			<div class="psmi-step d-none" data-step="3">
				<h2 class="h6"><?php esc_html_e( 'Step 3 — Review', 'product-stock-management' ); ?></h2>
				<div id="psmi-summary" class="d-flex flex-wrap gap-2 mb-3"></div>
				<div id="psmi-errors" class="mb-3"></div>
				<div id="psmi-preview" class="mb-3"></div>
				<div class="d-flex gap-2"><button type="button" class="btn btn-outline-secondary psmi-back" data-to="2"><?php esc_html_e( 'Back', 'product-stock-management' ); ?></button><button type="button" class="btn btn-success" id="psmi-start"><i class="bi bi-play-fill"></i> <?php esc_html_e( 'Start import', 'product-stock-management' ); ?></button></div>
			</div>

			<!-- Step 4 -->
			<div class="psmi-step d-none" data-step="4">
				<h2 class="h6"><?php esc_html_e( 'Step 4 — Importing', 'product-stock-management' ); ?></h2>
				<div class="progress mb-3" style="height:1.4rem"><div id="psmi-bar" class="progress-bar progress-bar-striped progress-bar-animated" style="width:0%">0%</div></div>
				<div id="psmi-result"></div>
			</div>
		</div>
	</div>

<?php elseif ( 'export' === $tab ) : ?>
	<div class="card border-0 shadow-sm"><div class="card-body">
		<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="row g-3">
			<input type="hidden" name="action" value="psm_export">
			<?php wp_nonce_field( 'psm_export', '_wpnonce', false ); ?>
			<div class="col-12 col-lg-6"><label class="form-label"><?php esc_html_e( 'What to export', 'product-stock-management' ); ?></label>
				<select name="dataset" class="form-select"><?php foreach ( PSM_Exporter::datasets() as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></div>
			<div class="col-12 col-lg-6"><label class="form-label"><?php esc_html_e( 'Format', 'product-stock-management' ); ?></label>
				<div class="d-flex gap-3 pt-1">
					<div class="form-check"><input class="form-check-input" type="radio" name="format" id="psmx-csv" value="csv" checked><label class="form-check-label" for="psmx-csv">CSV</label></div>
					<div class="form-check"><input class="form-check-input" type="radio" name="format" id="psmx-xlsx" value="xlsx"><label class="form-check-label" for="psmx-xlsx">Excel (.xlsx)</label></div>
					<div class="form-check"><input class="form-check-input" type="radio" name="format" id="psmx-pdf" value="pdf"><label class="form-check-label" for="psmx-pdf">PDF</label></div>
				</div></div>
			<div class="col-6 col-lg-3"><label class="form-label"><?php esc_html_e( 'From date (optional)', 'product-stock-management' ); ?></label><input type="date" name="from" class="form-control"></div>
			<div class="col-6 col-lg-3"><label class="form-label"><?php esc_html_e( 'To date (optional)', 'product-stock-management' ); ?></label><input type="date" name="to" class="form-control"></div>
			<div class="col-12"><p class="small text-muted mb-0"><?php esc_html_e( 'Dates apply to stock entries, releases, sales, transactions and the activity log. PDF exports show the first 3,000 rows; use CSV or Excel for everything.', 'product-stock-management' ); ?></p></div>
			<div class="col-12"><button class="btn btn-primary"><i class="bi bi-download"></i> <?php esc_html_e( 'Download export', 'product-stock-management' ); ?></button></div>
		</form>
	</div></div>

<?php else : ?>
	<?php
	global $wpdb;
	$logs = $wpdb->get_results( 'SELECT l.*, u.display_name FROM ' . PSM_Database::table( 'import_logs' ) . " l LEFT JOIN {$wpdb->users} u ON u.ID = l.user_id ORDER BY l.id DESC LIMIT 50" ); // phpcs:ignore WordPress.DB.PreparedSQL
	?>
	<div class="card border-0 shadow-sm"><div class="card-body">
		<div class="table-responsive"><table class="table table-hover align-middle mb-0">
			<thead class="table-light"><tr><th><?php esc_html_e( 'Date', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'Type', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'File', 'product-stock-management' ); ?></th><th class="text-end"><?php esc_html_e( 'Rows', 'product-stock-management' ); ?></th><th class="text-end"><?php esc_html_e( 'Imported', 'product-stock-management' ); ?></th><th class="text-end"><?php esc_html_e( 'Failed', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'By', 'product-stock-management' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php if ( ! $logs ) : ?><tr><td colspan="8" class="text-center text-muted py-4"><?php esc_html_e( 'No imports yet.', 'product-stock-management' ); ?></td></tr><?php endif; ?>
			<?php
			foreach ( (array) $logs as $l ) :
				$det = json_decode( (string) $l->error_details, true );
				?>
				<tr>
					<td class="text-nowrap"><?php echo esc_html( PSM_Helpers::datetime( $l->created_at ) ); ?></td>
					<td><?php echo esc_html( PSM_Import_Export::types()[ $l->import_type ] ?? $l->import_type ); ?></td>
					<td class="text-break"><?php echo esc_html( (string) $l->file_name ); ?></td>
					<td class="text-end"><?php echo esc_html( (string) $l->total_rows ); ?></td>
					<td class="text-end"><span class="badge text-bg-success"><?php echo esc_html( (string) $l->success_rows ); ?></span></td>
					<td class="text-end"><span class="badge text-bg-<?php echo (int) $l->failed_rows ? 'danger' : 'secondary'; ?>"><?php echo esc_html( (string) $l->failed_rows ); ?></span></td>
					<td><?php echo esc_html( PSM_Helpers::user_label( $l->user_id, (string) $l->display_name ) ); ?></td>
					<td>
						<?php if ( ! empty( $det['errors'] ) || ! empty( $det['skipped_duplicates'] ) ) : ?>
							<details><summary class="small"><?php esc_html_e( 'Details', 'product-stock-management' ); ?></summary>
								<?php if ( ! empty( $det['skipped_duplicates'] ) ) : ?><div class="small text-muted"><?php echo esc_html( sprintf( __( '%d duplicate rows skipped', 'product-stock-management' ), (int) $det['skipped_duplicates'] ) ); ?></div><?php endif; ?>
								<ul class="small mb-0 ps-3">
									<?php foreach ( array_slice( (array) ( $det['errors'] ?? array() ), 0, 50 ) as $e ) : ?>
										<li><?php echo esc_html( sprintf( __( 'Row %d: %s', 'product-stock-management' ), (int) $e['row'], implode( '; ', (array) $e['messages'] ) ) ); ?></li>
									<?php endforeach; ?>
								</ul></details>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
	</div></div>
<?php endif; ?>
