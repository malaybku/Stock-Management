<?php
defined( 'ABSPATH' ) || exit;

$s   = PSM_Settings::all();
$img = static fn( $id ) => $id ? wp_get_attachment_image( (int) $id, array( 64, 64 ), false, array( 'class' => 'rounded border bg-white p-1' ) ) : '';
$f   = static fn( $k ) => esc_attr( (string) $s[ $k ] );
?>
<div class="psm-notices"></div>

<form class="psm-settings-form card border-0 shadow-sm mb-3" data-group="shop" novalidate>
	<div class="card-body">
		<h2 class="h6 mb-3"><i class="bi bi-shop"></i> <?php esc_html_e( 'Shop information', 'product-stock-management' ); ?></h2>
		<input type="hidden" name="shop_logo_id" id="psm-logo-id" value="<?php echo $f( 'shop_logo_id' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>">
		<div class="row g-3">
			<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'Shop name *', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="shop_name" value="<?php echo $f( 'shop_name' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" maxlength="190"></div>
			<div class="col-12 col-md-6">
				<label class="form-label"><?php esc_html_e( 'Shop logo', 'product-stock-management' ); ?></label>
				<div class="d-flex align-items-center gap-3">
					<button type="button" class="btn btn-outline-secondary psm-pick-image" data-target="psm-logo-id" data-preview="psm-logo-preview"><i class="bi bi-image"></i> <?php esc_html_e( 'Choose logo', 'product-stock-management' ); ?></button>
					<button type="button" class="btn btn-sm btn-link text-danger psm-clear-image" data-target="psm-logo-id" data-preview="psm-logo-preview"><?php esc_html_e( 'Remove', 'product-stock-management' ); ?></button>
					<span id="psm-logo-preview"><?php echo $img( $s['shop_logo_id'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				</div>
			</div>
			<div class="col-12"><label class="form-label"><?php esc_html_e( 'Address', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="shop_address" value="<?php echo $f( 'shop_address' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" maxlength="255"></div>
			<div class="col-6 col-md-4"><label class="form-label"><?php esc_html_e( 'City', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="shop_city" value="<?php echo $f( 'shop_city' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>"></div>
			<div class="col-6 col-md-4"><label class="form-label"><?php esc_html_e( 'State', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="shop_state" value="<?php echo $f( 'shop_state' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>"></div>
			<div class="col-6 col-md-4"><label class="form-label"><?php esc_html_e( 'PIN code', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="shop_pin" value="<?php echo $f( 'shop_pin' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" inputmode="numeric"></div>
			<div class="col-6 col-md-4"><label class="form-label"><?php esc_html_e( 'Contact number', 'product-stock-management' ); ?></label><input type="tel" class="form-control" name="shop_phone" value="<?php echo $f( 'shop_phone' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>"></div>
			<div class="col-6 col-md-4"><label class="form-label"><?php esc_html_e( 'Alternative contact', 'product-stock-management' ); ?></label><input type="tel" class="form-control" name="shop_phone_alt" value="<?php echo $f( 'shop_phone_alt' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>"></div>
			<div class="col-12 col-md-4"><label class="form-label"><?php esc_html_e( 'Shop e-mail', 'product-stock-management' ); ?></label><input type="email" class="form-control" name="shop_email" value="<?php echo $f( 'shop_email' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>"><div class="form-text"><?php esc_html_e( 'Receives the daily report and reset verification codes.', 'product-stock-management' ); ?></div></div>
			<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'Website (optional)', 'product-stock-management' ); ?></label><input type="url" class="form-control" name="shop_website" value="<?php echo $f( 'shop_website' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" placeholder="https://"></div>
			<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'GST number (optional)', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="shop_gst" value="<?php echo $f( 'shop_gst' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" maxlength="20"></div>
		</div>
	</div>
	<div class="card-footer bg-transparent text-end"><button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> <?php esc_html_e( 'Save shop information', 'product-stock-management' ); ?></button></div>
</form>

<form class="psm-settings-form card border-0 shadow-sm mb-3" data-group="signature" novalidate>
	<div class="card-body">
		<h2 class="h6 mb-3"><i class="bi bi-vector-pen"></i> <?php esc_html_e( 'Authorized signature', 'product-stock-management' ); ?></h2>
		<input type="hidden" name="signature_id" id="psm-sig-id" value="<?php echo $f( 'signature_id' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>">
		<div class="row g-3">
			<div class="col-12 col-md-6">
				<label class="form-label"><?php esc_html_e( 'Signature image', 'product-stock-management' ); ?></label>
				<div class="d-flex align-items-center gap-3">
					<button type="button" class="btn btn-outline-secondary psm-pick-image" data-target="psm-sig-id" data-preview="psm-sig-preview"><i class="bi bi-image"></i> <?php esc_html_e( 'Choose image', 'product-stock-management' ); ?></button>
					<button type="button" class="btn btn-sm btn-link text-danger psm-clear-image" data-target="psm-sig-id" data-preview="psm-sig-preview"><?php esc_html_e( 'Remove', 'product-stock-management' ); ?></button>
					<span id="psm-sig-preview"><?php echo $img( $s['signature_id'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				</div>
			</div>
			<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Signatory name', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="signature_name" value="<?php echo $f( 'signature_name' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>"></div>
			<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Designation', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="signature_designation" value="<?php echo $f( 'signature_designation' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>"></div>
			<div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="sig-on" name="signature_enabled" value="1" <?php checked( (int) $s['signature_enabled'], 1 ); ?>><label class="form-check-label" for="sig-on"><?php esc_html_e( 'Show the signature on invoices, receipts and reports', 'product-stock-management' ); ?></label></div></div>
		</div>
	</div>
	<div class="card-footer bg-transparent text-end"><button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> <?php esc_html_e( 'Save signature', 'product-stock-management' ); ?></button></div>
</form>

<form class="psm-settings-form card border-0 shadow-sm mb-3" data-group="general" novalidate>
	<div class="card-body">
		<h2 class="h6 mb-3"><i class="bi bi-sliders"></i> <?php esc_html_e( 'General settings', 'product-stock-management' ); ?></h2>
		<div class="row g-3">
			<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Currency symbol', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="currency_symbol" value="<?php echo $f( 'currency_symbol' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" maxlength="5"></div>
			<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Currency code', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="currency_code" value="<?php echo $f( 'currency_code' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" maxlength="3"></div>
			<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Date format', 'product-stock-management' ); ?></label>
				<select class="form-select" name="date_format"><?php foreach ( PSM_Settings::date_formats() as $k => $ex ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['date_format'], $k ); ?>><?php echo esc_html( $ex ); ?></option><?php endforeach; ?></select></div>
			<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Time format', 'product-stock-management' ); ?></label>
				<select class="form-select" name="time_format"><?php foreach ( PSM_Settings::time_formats() as $k => $ex ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['time_format'], $k ); ?>><?php echo esc_html( $ex ); ?></option><?php endforeach; ?></select></div>
			<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Default product unit', 'product-stock-management' ); ?></label>
				<select class="form-select" name="default_unit"><?php foreach ( array_unique( array_merge( PSM_Helpers::units(), array( $s['default_unit'] ) ) ) as $u ) : ?><option <?php selected( $s['default_unit'], $u ); ?>><?php echo esc_html( $u ); ?></option><?php endforeach; ?></select></div>
			<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'SKU prefix (auto-generated codes)', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="sku_prefix" value="<?php echo $f( 'sku_prefix' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" maxlength="10"></div>
			<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Invoice prefix', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="invoice_prefix" value="<?php echo $f( 'invoice_prefix' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" maxlength="10"></div>
			<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Transaction ID prefix', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="transaction_prefix" value="<?php echo $f( 'transaction_prefix' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" maxlength="10"></div>
			<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Low stock threshold', 'product-stock-management' ); ?></label><input type="number" class="form-control" name="low_stock_threshold" value="<?php echo $f( 'low_stock_threshold' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" min="0" step="any"><div class="form-text"><?php esc_html_e( 'Used when a product has no own minimum.', 'product-stock-management' ); ?></div></div>
			<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Default tax % (invoices)', 'product-stock-management' ); ?></label><input type="number" class="form-control" name="default_tax_percent" value="<?php echo $f( 'default_tax_percent' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" min="0" max="100" step="0.01"></div>
			<div class="col-6 col-md-3"><label class="form-label"><?php esc_html_e( 'Records per page', 'product-stock-management' ); ?></label><input type="number" class="form-control" name="per_page" value="<?php echo $f( 'per_page' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" min="5" max="100"></div>
			<div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="del-on-uninstall" name="delete_data_on_uninstall" value="1" <?php checked( (int) $s['delete_data_on_uninstall'], 1 ); ?>><label class="form-check-label" for="del-on-uninstall"><?php esc_html_e( 'Delete ALL plugin data (tables and settings) when the plugin is deleted', 'product-stock-management' ); ?></label><div class="form-text text-danger"><?php esc_html_e( 'Leave off to keep your inventory if the plugin is removed.', 'product-stock-management' ); ?></div></div></div>
		</div>
	</div>
	<div class="card-footer bg-transparent text-end"><button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> <?php esc_html_e( 'Save general settings', 'product-stock-management' ); ?></button></div>
</form>

<form class="psm-settings-form card border-0 shadow-sm mb-3" data-group="frontend" novalidate>
	<div class="card-body">
		<h2 class="h6 mb-3"><i class="bi bi-phone"></i> <?php esc_html_e( 'Frontend app', 'product-stock-management' ); ?></h2>
		<div class="row g-3">
			<div class="col-12 col-md-6">
				<label class="form-label" for="psm-set-login-redirect"><?php esc_html_e( 'After login redirect URL', 'product-stock-management' ); ?></label>
				<input type="text" class="form-control" id="psm-set-login-redirect" name="frontend_login_redirect" value="<?php echo esc_attr( $f( 'frontend_login_redirect' ) ); ?>" placeholder="/stock">
				<div class="form-text"><?php esc_html_e( 'Where users land after logging in on the front-end login page. A path starting with / or a full http(s) address. Leave empty to open the Stock Management app page.', 'product-stock-management' ); ?></div>
			</div>
			<div class="col-12 col-md-6">
				<label class="form-label" for="psm-set-logout-redirect"><?php esc_html_e( 'After logout redirect URL', 'product-stock-management' ); ?></label>
				<input type="text" class="form-control" id="psm-set-logout-redirect" name="frontend_logout_redirect" value="<?php echo esc_attr( $f( 'frontend_logout_redirect' ) ); ?>" placeholder="/">
				<div class="form-text"><?php esc_html_e( 'Where users land after logging out. Leave empty to return to the app page.', 'product-stock-management' ); ?></div>
			</div>
			<div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="psm-set-login-forgot" name="login_show_forgot" value="1" <?php checked( (int) $f( 'login_show_forgot' ), 1 ); ?>><label class="form-check-label" for="psm-set-login-forgot"><?php esc_html_e( 'Show the "Forgot?" link on the front-end login form', 'product-stock-management' ); ?></label></div></div>
		</div>
	</div>
	<div class="card-footer bg-transparent text-end"><button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> <?php esc_html_e( 'Save frontend settings', 'product-stock-management' ); ?></button></div>
</form>
