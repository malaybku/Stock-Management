<?php
defined( 'ABSPATH' ) || exit;
$mode = 'release';
$bulk = false;
echo '<div class="psm-notices"></div>';
require PSM_PATH . 'admin/partials/stock-form.php';
$htype  = 'release';
$hbase  = array( 'page' => 'psm-stock-release' );
$htitle = 'release' === 'entry' ? __( 'Entry history', 'product-stock-management' ) : __( 'Release history', 'product-stock-management' );
require PSM_PATH . 'admin/partials/history.php';
