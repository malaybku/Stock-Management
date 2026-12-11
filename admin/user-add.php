<?php
defined( 'ABSPATH' ) || exit;

$roles = PSM_Users::creatable_roles();
echo '<div class="psm-notices"></div>';
if ( ! $roles ) {
	echo '<div class="alert alert-warning">' . esc_html__( 'You are not allowed to add users.', 'product-stock-management' ) . '</div>';
	return;
}
?>
<form id="psm-user-form" class="card border-0 shadow-sm" data-id="0" autocomplete="off" novalidate>
	<div class="card-body">
		<div class="row g-3">
			<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'Full name *', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="name" maxlength="100" autocomplete="off"></div>
			<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'Username *', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="username" maxlength="60" autocomplete="off" autocapitalize="none"><div class="form-text"><?php esc_html_e( 'Used to log in. Cannot be changed later.', 'product-stock-management' ); ?></div></div>
			<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'E-mail *', 'product-stock-management' ); ?></label><input type="email" class="form-control" name="email" autocomplete="off"></div>
			<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'Password * (min. 8 characters)', 'product-stock-management' ); ?></label>
				<div class="input-group">
					<input type="password" class="form-control" name="password" id="psmu-pass" autocomplete="new-password">
					<button type="button" class="btn btn-outline-secondary psmu-show" title="<?php esc_attr_e( 'Show / hide', 'product-stock-management' ); ?>"><i class="bi bi-eye"></i></button>
					<button type="button" class="btn btn-outline-secondary psmu-gen"><i class="bi bi-magic"></i> <?php esc_html_e( 'Generate', 'product-stock-management' ); ?></button>
				</div></div>
			<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'Role *', 'product-stock-management' ); ?></label>
				<select class="form-select" name="role"><?php foreach ( $roles as $slug => $label ) : ?><option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select>
				<?php if ( 1 === count( $roles ) ) : ?><div class="form-text"><?php esc_html_e( 'Managers can add Shop Keepers.', 'product-stock-management' ); ?></div><?php endif; ?></div>
			<div class="col-12 col-md-6 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" id="psmu-notify" name="notify" value="1"><label class="form-check-label" for="psmu-notify"><?php esc_html_e( 'E-mail the user a link to set their own password', 'product-stock-management' ); ?></label></div></div>
		</div>
		<p class="small text-muted mt-3 mb-0"><i class="bi bi-person-check"></i> <?php esc_html_e( 'This user will appear in your Users list.', 'product-stock-management' ); ?></p>
	</div>
	<div class="card-footer bg-transparent d-flex gap-2 justify-content-end">
		<a class="btn btn-outline-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=psm-users' ) ); ?>"><?php esc_html_e( 'Cancel', 'product-stock-management' ); ?></a>
		<button type="submit" class="btn btn-primary"><i class="bi bi-person-plus"></i> <?php esc_html_e( 'Add user', 'product-stock-management' ); ?></button>
	</div>
</form>
