<?php
defined( 'ABSPATH' ) || exit;
$export = admin_url( 'admin.php?page=psm-import-export&tab=export' );
?>
<div class="psm-notices"></div>
<div class="alert alert-danger"><i class="bi bi-exclamation-octagon"></i> <strong><?php esc_html_e( 'Danger zone.', 'product-stock-management' ); ?></strong> <?php esc_html_e( 'Resets cannot be undone. Every reset needs your confirmation and a code e-mailed to the shop address, and is written to the activity log.', 'product-stock-management' ); ?></div>

<div class="card border-0 shadow-sm" id="psm-reset">
	<div class="card-body">
		<div class="psmr-step" data-step="1">
			<h2 class="h6"><?php esc_html_e( '1. Choose what to reset', 'product-stock-management' ); ?></h2>
			<div class="list-group mb-3">
				<?php foreach ( PSM_Reset::ops() as $k => $op ) : ?>
					<label class="list-group-item d-flex gap-3 align-items-start">
						<input class="form-check-input mt-1" type="radio" name="psmr-op" value="<?php echo esc_attr( $k ); ?>" data-warn="<?php echo esc_attr( $op[1] ); ?>" data-label="<?php echo esc_attr( $op[0] ); ?>">
						<span><strong class="<?php echo 'all' === $k ? 'text-danger' : ''; ?>"><?php echo esc_html( $op[0] ); ?></strong><span class="d-block small text-muted"><?php echo esc_html( $op[1] ); ?></span></span>
					</label>
				<?php endforeach; ?>
			</div>

			<div id="psmr-confirm" class="d-none">
				<div class="alert alert-warning">
					<strong id="psmr-warn-title"></strong>
					<div id="psmr-warn-text" class="small"></div>
					<div class="small mt-2"><i class="bi bi-download"></i> <?php esc_html_e( 'Backup reminder: export your data first.', 'product-stock-management' ); ?>
						<a href="<?php echo esc_url( $export ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the export page', 'product-stock-management' ); ?></a></div>
				</div>
				<div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="psmr-backup"><label class="form-check-label" for="psmr-backup"><?php esc_html_e( 'I have exported a backup, or I accept that this data will be lost.', 'product-stock-management' ); ?></label></div>
				<div class="mb-3" style="max-width:22rem"><label class="form-label"><?php esc_html_e( 'Type RESET to confirm', 'product-stock-management' ); ?></label><input type="text" id="psmr-phrase" class="form-control" autocomplete="off" placeholder="RESET"></div>
				<button type="button" class="btn btn-danger" id="psmr-send"><i class="bi bi-envelope"></i> <?php esc_html_e( 'Send verification code', 'product-stock-management' ); ?></button>
			</div>
		</div>

		<div class="psmr-step d-none" data-step="2">
			<h2 class="h6"><?php esc_html_e( '2. Enter the verification code', 'product-stock-management' ); ?></h2>
			<p id="psmr-sent" class="text-muted"></p>
			<div class="d-flex flex-wrap gap-2 align-items-end mb-3">
				<div><label class="form-label"><?php esc_html_e( '6-digit code', 'product-stock-management' ); ?></label><input type="text" id="psmr-otp" class="form-control form-control-lg text-center" inputmode="numeric" maxlength="6" autocomplete="one-time-code" style="width:12rem;letter-spacing:.4rem"></div>
				<button type="button" class="btn btn-danger btn-lg" id="psmr-do"><i class="bi bi-trash3"></i> <?php esc_html_e( 'Reset now', 'product-stock-management' ); ?></button>
				<button type="button" class="btn btn-outline-secondary" id="psmr-resend" disabled><?php esc_html_e( 'Resend code', 'product-stock-management' ); ?></button>
			</div>
			<button type="button" class="btn btn-link p-0" id="psmr-cancel"><?php esc_html_e( 'Cancel', 'product-stock-management' ); ?></button>
		</div>

		<div class="psmr-step d-none" data-step="3"><div id="psmr-done"></div></div>
	</div>
</div>
