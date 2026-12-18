<?php
defined( 'ABSPATH' ) || exit;

$htitle    = __( 'Daily activity history', 'product-stock-management' );
$htype     = '';
$hbase     = array( 'page' => 'psm-history' );
$hist_mode = 'ajax';
require PSM_PATH . 'admin/partials/history.php';
