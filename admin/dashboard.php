<?php
defined( 'ABSPATH' ) || exit;

$s  = PSM_Dashboard::stats();
$qt = static fn( $n ) => PSM_Helpers::qty( $n );
$cards = array(
	array( __( 'Total Products', 'product-stock-management' ), (string) $s['products'], 'bi-box-seam', 'primary', '' ),
	array( __( 'Available Stock', 'product-stock-management' ), $qt( $s['stock'] ), 'bi-archive', 'info', __( 'units in hand', 'product-stock-management' ) ),
	array( __( 'Total Stock Entries', 'product-stock-management' ), $qt( $s['in_qty'] ), 'bi-box-arrow-in-down', 'success', sprintf( _n( '%d entry', '%d entries', $s['in_cnt'], 'product-stock-management' ), $s['in_cnt'] ) ),
	array( __( 'Total Stock Released', 'product-stock-management' ), $qt( $s['out_qty'] ), 'bi-box-arrow-up', 'warning', sprintf( _n( '%d release', '%d releases', $s['out_cnt'], 'product-stock-management' ), $s['out_cnt'] ) ),
	array( __( "Today's Stock Entry", 'product-stock-management' ), $qt( $s['today_in'] ), 'bi-calendar-plus', 'success', '' ),
	array( __( "Today's Stock Release", 'product-stock-management' ), $qt( $s['today_out'] ), 'bi-calendar-minus', 'warning', '' ),
	array( __( "Today's Total Sales", 'product-stock-management' ), PSM_Helpers::money( $s['today_sales'] ), 'bi-cash-coin', 'primary', '' ),
	array( __( 'Total Sales', 'product-stock-management' ), PSM_Helpers::money( $s['sales'] ), 'bi-currency-rupee', 'primary', __( 'sale-type releases', 'product-stock-management' ) ),
	array( __( 'Low Stock Products', 'product-stock-management' ), (string) $s['low'], 'bi-exclamation-circle', 'warning', '' ),
	array( __( 'Out of Stock', 'product-stock-management' ), (string) $s['out'], 'bi-x-octagon', 'danger', '' ),
);
?>
<div class="row g-3 row-cols-2 row-cols-md-3 row-cols-lg-5 mb-3">
	<?php foreach ( $cards as $c ) : ?>
		<div class="col">
			<div class="card psm-stat h-100 border-0 shadow-sm">
				<div class="card-body p-3">
					<div class="d-flex align-items-center gap-2 mb-2">
						<span class="psm-icon bg-<?php echo esc_attr( $c[3] ); ?>-subtle text-<?php echo esc_attr( $c[3] ); ?>-emphasis"><i class="bi <?php echo esc_attr( $c[2] ); ?>"></i></span>
						<span class="small text-muted lh-sm"><?php echo esc_html( $c[0] ); ?></span>
					</div>
					<div class="fs-4 fw-bold text-break"><?php echo esc_html( $c[1] ); ?></div>
					<?php if ( $c[4] ) : ?><div class="small text-muted"><?php echo esc_html( $c[4] ); ?></div><?php endif; ?>
				</div>
			</div>
		</div>
	<?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
	<div class="col-12 col-lg-8"><div class="card border-0 shadow-sm h-100"><div class="card-body">
		<h2 class="h6 mb-3"><?php esc_html_e( 'Daily stock entry vs release (last 14 days)', 'product-stock-management' ); ?></h2>
		<div class="psm-chart"><canvas id="psm-ch-daily"></canvas></div></div></div></div>
	<div class="col-12 col-lg-4"><div class="card border-0 shadow-sm h-100"><div class="card-body">
		<h2 class="h6 mb-3"><?php esc_html_e( 'Product-wise stock distribution', 'product-stock-management' ); ?></h2>
		<div class="psm-chart"><canvas id="psm-ch-dist"></canvas></div></div></div></div>
	<div class="col-12 col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
		<h2 class="h6 mb-3"><?php esc_html_e( 'Weekly stock activity (last 8 weeks)', 'product-stock-management' ); ?></h2>
		<div class="psm-chart"><canvas id="psm-ch-weekly"></canvas></div></div></div></div>
	<div class="col-12 col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
		<h2 class="h6 mb-3"><?php esc_html_e( 'Monthly stock activity (last 12 months)', 'product-stock-management' ); ?></h2>
		<div class="psm-chart"><canvas id="psm-ch-monthly"></canvas></div></div></div></div>
	<div class="col-12 col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
		<h2 class="h6 mb-3"><?php esc_html_e( 'Monthly sales overview', 'product-stock-management' ); ?></h2>
		<div class="psm-chart"><canvas id="psm-ch-sales"></canvas></div></div></div></div>
	<?php if ( PSM_Permissions::can_team_reports() ) : ?>
		<div class="col-12 col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
			<h2 class="h6 mb-3"><?php esc_html_e( 'User-wise entry and release (last 30 days)', 'product-stock-management' ); ?></h2>
			<div class="psm-chart"><canvas id="psm-ch-users"></canvas></div></div></div></div>
	<?php endif; ?>
</div>

<?php
$htype  = '';
$hbase  = array( 'page' => 'psm-dashboard' );
$htitle = __( 'Daily activity history', 'product-stock-management' );
$hist_mode = 'dash';
require PSM_PATH . 'admin/partials/history.php';
?>
<p class="text-muted small mb-0 mt-1"><i class="bi bi-boxes"></i> <?php esc_html_e( 'Product Stock Management', 'product-stock-management' ); ?> v<?php echo esc_html( PSM_VERSION ); ?></p>
