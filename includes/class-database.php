<?php
defined( 'ABSPATH' ) || exit;

/**
 * Custom tables. Stock is ledger-based: psm_stock_transactions is append-only;
 * psm_products.current_stock is a cached value maintained atomically.
 */
class PSM_Database {

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'psm_' . $name;
	}

	public static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$p = $wpdb->prefix . 'psm_';

		$sql   = array();
		$sql[] = "CREATE TABLE {$p}categories (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(190) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  parent_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$p}products (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(255) NOT NULL,
  sku VARCHAR(100) NOT NULL,
  barcode VARCHAR(100) DEFAULT NULL,
  category_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  description TEXT,
  unit VARCHAR(40) NOT NULL DEFAULT 'Piece',
  purchase_price DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  selling_price DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  opening_stock DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  current_stock DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  min_stock DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  image_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY sku (sku),
  KEY category_id (category_id),
  KEY status (status),
  KEY name (name(100))
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$p}customers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(190) NOT NULL,
  phone VARCHAR(40) DEFAULT NULL,
  email VARCHAR(190) DEFAULT NULL,
  address TEXT,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY name (name),
  KEY phone (phone)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$p}suppliers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(190) NOT NULL,
  phone VARCHAR(40) DEFAULT NULL,
  email VARCHAR(190) DEFAULT NULL,
  address TEXT,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY name (name)
) ENGINE=InnoDB $c;";

		// type: entry | release | adjustment. Rows are never updated or deleted in normal operation.
		$sql[] = "CREATE TABLE {$p}stock_transactions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  transaction_id VARCHAR(40) NOT NULL,
  batch_id VARCHAR(40) DEFAULT NULL,
  type VARCHAR(20) NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(14,3) NOT NULL,
  previous_stock DECIMAL(14,3) NOT NULL,
  updated_stock DECIMAL(14,3) NOT NULL,
  unit_price DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  total_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  release_type VARCHAR(30) DEFAULT NULL,
  payment_method VARCHAR(40) DEFAULT NULL,
  invoice_no VARCHAR(40) DEFAULT NULL,
  reference_no VARCHAR(100) DEFAULT NULL,
  customer_id BIGINT UNSIGNED DEFAULT NULL,
  supplier_id BIGINT UNSIGNED DEFAULT NULL,
  adjusts_transaction_id VARCHAR(40) DEFAULT NULL,
  notes TEXT,
  user_id BIGINT UNSIGNED NOT NULL,
  txn_date DATE NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY transaction_id (transaction_id),
  KEY product_id (product_id),
  KEY type_date (type,txn_date),
  KEY user_id (user_id),
  KEY batch_id (batch_id),
  KEY invoice_no (invoice_no),
  KEY customer_id (customer_id),
  KEY supplier_id (supplier_id)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$p}audit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  activity_type VARCHAR(60) NOT NULL,
  description TEXT,
  ip_address VARCHAR(64) DEFAULT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY user_id (user_id),
  KEY activity_type (activity_type),
  KEY created_at (created_at)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$p}email_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  email_type VARCHAR(40) NOT NULL,
  recipient VARCHAR(190) NOT NULL,
  subject VARCHAR(255) DEFAULT NULL,
  report_date DATE DEFAULT NULL,
  status VARCHAR(20) NOT NULL,
  message TEXT,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY email_type (email_type),
  KEY report_date (report_date)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$p}otp_verifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  action VARCHAR(40) NOT NULL,
  otp_hash VARCHAR(255) NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY user_action (user_id,action,status)
) ENGINE=InnoDB $c;";

		$sql[] = "CREATE TABLE {$p}import_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  import_type VARCHAR(40) NOT NULL,
  file_name VARCHAR(255) DEFAULT NULL,
  total_rows INT UNSIGNED NOT NULL DEFAULT 0,
  success_rows INT UNSIGNED NOT NULL DEFAULT 0,
  failed_rows INT UNSIGNED NOT NULL DEFAULT 0,
  error_details LONGTEXT,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY user_id (user_id)
) ENGINE=InnoDB $c;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}
}
