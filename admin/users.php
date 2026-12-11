<?php
defined( 'ABSPATH' ) || exit;

$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list'; // phpcs:ignore WordPress.Security.NonceVerification
$id     = absint( $_GET['id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
$base   = admin_url( 'admin.php?page=psm-users' );
$all    = PSM_Permissions::can_view_all_users();
echo '<div class="psm-notices"></div>';

/* ---------- Edit ---------- */
if ( 'edit' === $action ) :
	if ( ! PSM_Users::can_manage( $id ) ) {
		echo '<div class="alert alert-warning">' . esc_html__( 'User not found, or you are not allowed to manage this user.', 'product-stock-management' ) . '</div><a class="btn btn-outline-secondary" href="' . esc_url( $base ) . '">&larr; ' . esc_html__( 'Back to users', 'product-stock-management' ) . '</a>';
		return;
	}
	$u = get_userdata( $id );
	?>
	<form id="psm-user-form" class="card border-0 shadow-sm" data-id="<?php echo esc_attr( $id ); ?>" autocomplete="off" novalidate>
		<div class="card-body">
			<div class="row g-3">
				<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'Full name *', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="name" maxlength="100" value="<?php echo esc_attr( $u->display_name ); ?>"></div>
				<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'Username', 'product-stock-management' ); ?></label><input type="text" class="form-control" value="<?php echo esc_attr( $u->user_login ); ?>" disabled></div>
				<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'E-mail *', 'product-stock-management' ); ?></label><input type="email" class="form-control" name="email" value="<?php echo esc_attr( $u->user_email ); ?>"></div>
				<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'New password (leave empty to keep the current one)', 'product-stock-management' ); ?></label>
					<div class="input-group"><input type="password" class="form-control" name="password" id="psmu-pass" autocomplete="new-password"><button type="button" class="btn btn-outline-secondary psmu-show"><i class="bi bi-eye"></i></button><button type="button" class="btn btn-outline-secondary psmu-gen"><i class="bi bi-magic"></i> <?php esc_html_e( 'Generate', 'product-stock-management' ); ?></button></div></div>
				<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'Role', 'product-stock-management' ); ?></label><input type="text" class="form-control" value="<?php echo esc_attr( PSM_Helpers::role_label( (array) $u->roles ) ); ?>" disabled></div>
			</div>
		</div>
		<div class="card-footer bg-transparent d-flex gap-2 justify-content-end">
			<a class="btn btn-outline-secondary" href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Cancel', 'product-stock-management' ); ?></a>
			<button type="submit" class="btn btn-primary"><?php esc_html_e( 'Save changes', 'product-stock-management' ); ?></button>
		</div>
	</form>
	<?php
	return;
endif;

/* ---------- List ---------- */
$users = PSM_Users::screen_users();
$me    = get_current_user_id();
?>
<div class="card border-0 shadow-sm"><div class="card-body">
	<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
		<div class="text-muted small">
			<?php echo $all ? esc_html__( 'All plugin users.', 'product-stock-management' ) : esc_html__( 'Users you added.', 'product-stock-management' ); ?>
			<?php echo esc_html( sprintf( _n( '%d user', '%d users', count( $users ), 'product-stock-management' ), count( $users ) ) ); ?>
		</div>
		<?php if ( PSM_Users::creatable_roles() ) : ?><a class="btn btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=psm-user-add' ) ); ?>"><i class="bi bi-person-plus"></i> <?php esc_html_e( 'Add New User', 'product-stock-management' ); ?></a><?php endif; ?>
	</div>
	<div class="table-responsive"><table class="table table-hover align-middle mb-0">
		<thead class="table-light"><tr>
			<th><?php esc_html_e( 'Name', 'product-stock-management' ); ?></th>
			<th class="d-none d-md-table-cell"><?php esc_html_e( 'Username', 'product-stock-management' ); ?></th>
			<th class="d-none d-lg-table-cell"><?php esc_html_e( 'E-mail', 'product-stock-management' ); ?></th>
			<?php if ( $all ) : ?><th class="d-none d-lg-table-cell"><?php esc_html_e( 'Added by', 'product-stock-management' ); ?></th><?php endif; ?>
			<th><?php esc_html_e( 'Status', 'product-stock-management' ); ?></th>
			<th class="d-none d-xl-table-cell"><?php esc_html_e( 'Added on', 'product-stock-management' ); ?></th>
			<th class="text-end"></th>
		</tr></thead>
		<tbody>
		<?php if ( ! $users ) : ?>
			<tr><td colspan="7" class="text-center text-muted py-4"><?php esc_html_e( 'No users yet.', 'product-stock-management' ); ?></td></tr>
		<?php endif; ?>
		<?php
		foreach ( $users as $u ) :
			$off   = PSM_Users::is_disabled( (int) $u->ID );
			$by    = (int) get_user_meta( $u->ID, PSM_Users::CREATED_BY, true );
			$manage = PSM_Users::can_manage( (int) $u->ID );
			?>
			<tr class="<?php echo $off ? 'text-muted' : ''; ?>">
				<td><strong><?php echo esc_html( PSM_Helpers::user_label( $u->ID ) ); ?></strong><div class="small text-muted d-md-none"><?php echo esc_html( $u->user_login ); ?></div></td>
				<td class="d-none d-md-table-cell"><?php echo esc_html( $u->user_login ); ?></td>
				<td class="d-none d-lg-table-cell text-break"><?php echo esc_html( $u->user_email ); ?></td>
				<?php if ( $all ) : ?><td class="d-none d-lg-table-cell"><?php echo $by ? esc_html( PSM_Helpers::user_label( $by ) ) : '<span class="text-muted">—</span>'; // phpcs:ignore WordPress.Security.EscapeOutput ?></td><?php endif; ?>
				<td><span class="badge text-bg-<?php echo $off ? 'secondary' : 'success'; ?>"><?php echo $off ? esc_html__( 'Deactivated', 'product-stock-management' ) : esc_html__( 'Active', 'product-stock-management' ); ?></span></td>
				<td class="d-none d-xl-table-cell text-nowrap"><?php echo esc_html( PSM_Helpers::date( substr( (string) $u->user_registered, 0, 10 ) ) ); ?></td>
				<td class="text-end text-nowrap">
					<?php if ( $manage ) : ?>
						<a class="btn btn-sm btn-outline-primary" href="<?php echo esc_url( $base . '&action=edit&id=' . (int) $u->ID ); ?>" title="<?php esc_attr_e( 'Edit', 'product-stock-management' ); ?>"><i class="bi bi-pencil"></i></a>
						<?php if ( (int) $u->ID !== $me ) : ?>
							<button type="button" class="btn btn-sm btn-outline-<?php echo $off ? 'success' : 'danger'; ?> psmu-toggle" data-id="<?php echo esc_attr( $u->ID ); ?>" data-active="<?php echo $off ? '1' : '0'; ?>" data-name="<?php echo esc_attr( $u->display_name ); ?>" title="<?php echo $off ? esc_attr__( 'Activate', 'product-stock-management' ) : esc_attr__( 'Deactivate', 'product-stock-management' ); ?>"><i class="bi bi-<?php echo $off ? 'person-check' : 'person-slash'; ?>"></i></button>
						<?php endif; ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table></div>
	<p class="small text-muted mt-3 mb-0"><i class="bi bi-info-circle"></i> <?php esc_html_e( 'Users are deactivated rather than deleted, so their stock history stays intact.', 'product-stock-management' ); ?></p>
</div></div>
