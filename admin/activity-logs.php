<?php
defined( 'ABSPATH' ) || exit;

global $wpdb;
$a     = PSM_Database::table( 'audit_logs' );
$g     = static fn( $k ) => isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
$user  = absint( $g( 'user' ) );
$type  = sanitize_key( $g( 'type' ) );
$from  = PSM_Helpers::valid_date( $g( 'from' ) ) ? $g( 'from' ) : '';
$to    = PSM_Helpers::valid_date( $g( 'to' ) ) ? $g( 'to' ) : '';
$q     = $g( 'q' );
$paged = max( 1, absint( $g( 'paged' ) ) );
$per   = 50;

$w = array( '1=1' );
$p = array();
if ( $user ) { $w[] = 'a.user_id = %d'; $p[] = $user; }
if ( $type ) { $w[] = 'a.activity_type = %s'; $p[] = $type; }
if ( $from ) { $w[] = 'a.created_at >= %s'; $p[] = $from . ' 00:00:00'; }
if ( $to ) { $w[] = 'a.created_at <= %s'; $p[] = $to . ' 23:59:59'; }
if ( $q ) { $w[] = 'a.description LIKE %s'; $p[] = '%' . $wpdb->esc_like( $q ) . '%'; }
$clause = PSM_Permissions::scope_clause( 'a.user_id', $p ); // a Manager sees their team's activity only
if ( '' !== $clause ) {
	$w[] = $clause;
}
$where = implode( ' AND ', $w );

$total = (int) ( $p ? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $a a WHERE $where", $p ) ) : $wpdb->get_var( "SELECT COUNT(*) FROM $a a" ) ); // phpcs:ignore WordPress.DB.PreparedSQL
$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT a.*, u.display_name FROM $a a LEFT JOIN {$wpdb->users} u ON u.ID = a.user_id WHERE $where ORDER BY a.id DESC LIMIT %d OFFSET %d", array_merge( $p, array( $per, ( $paged - 1 ) * $per ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
$types = $wpdb->get_col( "SELECT DISTINCT activity_type FROM $a ORDER BY activity_type" ); // phpcs:ignore WordPress.DB.PreparedSQL
$users = PSM_Users::filter_users();

/** Privacy: show the network part of an address only (192.168.1.x). */
$mask = static function ( $ip ) {
	if ( ! $ip ) { return '—'; }
	if ( false !== strpos( $ip, ':' ) ) { return implode( ':', array_slice( explode( ':', $ip ), 0, 3 ) ) . ':…'; }
	$o = explode( '.', $ip );
	return count( $o ) === 4 ? $o[0] . '.' . $o[1] . '.' . $o[2] . '.x' : '—';
};
$pages = (int) ceil( $total / $per );
?>
<div class="card border-0 shadow-sm"><div class="card-body">
	<form method="get" class="row g-2 mb-3">
		<?php if ( is_admin() ) : ?><input type="hidden" name="page" value="psm-activity-logs"><?php else : ?><input type="hidden" name="psm_page" value="psm-activity-logs"><?php endif; ?>
		<div class="col-12 col-md-6 col-xl-3"><input type="search" class="form-control" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Search description', 'product-stock-management' ); ?>"></div>
		<div class="col-6 col-md-3 col-xl-2"><select class="form-select" name="user"><option value="0"><?php esc_html_e( 'All users', 'product-stock-management' ); ?></option><?php foreach ( $users as $u ) : ?><option value="<?php echo esc_attr( $u->ID ); ?>" <?php selected( $user, (int) $u->ID ); ?>><?php echo esc_html( $u->label ); ?></option><?php endforeach; ?></select></div>
		<div class="col-6 col-md-3 col-xl-2"><select class="form-select" name="type"><option value=""><?php esc_html_e( 'All activities', 'product-stock-management' ); ?></option><?php foreach ( $types as $t ) : ?><option value="<?php echo esc_attr( $t ); ?>" <?php selected( $type, $t ); ?>><?php echo esc_html( str_replace( '_', ' ', $t ) ); ?></option><?php endforeach; ?></select></div>
		<div class="col-6 col-md-3 col-xl-2"><input type="date" class="form-control" name="from" value="<?php echo esc_attr( $from ); ?>"></div>
		<div class="col-6 col-md-3 col-xl-2"><input type="date" class="form-control" name="to" value="<?php echo esc_attr( $to ); ?>"></div>
		<div class="col-12 col-xl-auto d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-funnel"></i> <?php esc_html_e( 'Filter', 'product-stock-management' ); ?></button><a class="btn btn-outline-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=psm-activity-logs' ) ); ?>"><?php esc_html_e( 'Reset', 'product-stock-management' ); ?></a></div>
	</form>
	<p class="small text-muted"><i class="bi bi-lock"></i> <?php esc_html_e( 'The activity log is read-only: entries cannot be edited or deleted, not even by an inventory reset.', 'product-stock-management' ); ?> <?php echo esc_html( sprintf( _n( '%d entry', '%d entries', $total, 'product-stock-management' ), $total ) ); ?></p>
	<div class="table-responsive"><table class="table table-hover table-sm align-middle mb-0">
		<thead class="table-light"><tr><th>ID</th><th><?php esc_html_e( 'User', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'Activity', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'Description', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'Date', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'Time', 'product-stock-management' ); ?></th><th class="d-none d-lg-table-cell"><?php esc_html_e( 'IP (network)', 'product-stock-management' ); ?></th></tr></thead>
		<tbody>
		<?php if ( ! $rows ) : ?><tr><td colspan="7" class="text-center text-muted py-4"><?php esc_html_e( 'No activity found.', 'product-stock-management' ); ?></td></tr><?php endif; ?>
		<?php foreach ( (array) $rows as $r ) : ?>
			<tr><td><?php echo (int) $r->id; ?></td><td><?php echo esc_html( PSM_Helpers::user_label( $r->user_id, (string) $r->display_name ) ); ?></td>
				<td><span class="badge text-bg-<?php echo false !== strpos( $r->activity_type, 'reset' ) ? 'danger' : 'secondary'; ?>"><?php echo esc_html( str_replace( '_', ' ', $r->activity_type ) ); ?></span></td>
				<td class="text-break"><?php echo esc_html( (string) $r->description ); ?></td>
				<td class="text-nowrap"><?php echo esc_html( PSM_Helpers::date( substr( $r->created_at, 0, 10 ) ) ); ?></td><td class="text-nowrap"><?php echo esc_html( mysql2date( (string) PSM_Settings::get( 'time_format', 'h:i A' ), $r->created_at ) ); ?></td>
				<td class="d-none d-lg-table-cell small text-muted"><?php echo esc_html( $mask( $r->ip_address ) ); ?></td></tr>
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
