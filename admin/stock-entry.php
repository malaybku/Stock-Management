<?php
defined( 'ABSPATH' ) || exit;
$mode = 'entry';
$bulk = false;
echo '<div class="psm-notices"></div>';
require PSM_PATH . 'admin/partials/stock-form.php';
$htype  = 'entry';
$hbase  = array( 'page' => 'psm-stock-entry' );
$htitle = 'entry' === 'entry' ? __( 'Entry history', 'product-stock-management' ) : __( 'Release history', 'product-stock-management' );
require PSM_PATH . 'admin/partials/history.php';
