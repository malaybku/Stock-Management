<?php
defined( 'ABSPATH' ) || exit;

/** Enqueues assets and renders the Bootstrap app shell around each module view. */
class PSM_Admin_Pages {

	private const ICONS = array(
		'psm-dashboard'      => 'bi-speedometer2',
		'psm-products'       => 'bi-box-seam',
		'psm-categories'     => 'bi-tags',
		'psm-stock-entry'    => 'bi-box-arrow-in-down',
		'psm-stock-release'  => 'bi-box-arrow-up',
		'psm-bulk'           => 'bi-layers',
		'psm-reports'        => 'bi-graph-up-arrow',
		'psm-history'        => 'bi-clock-history',
		'psm-labels'         => 'bi-upc-scan',
		'psm-import-export'  => 'bi-arrow-left-right',
		'psm-shop-settings'  => 'bi-gear',
		'psm-email-settings' => 'bi-envelope',
		'psm-users'          => 'bi-people',
		'psm-user-add'       => 'bi-person-plus',
		'psm-reset'          => 'bi-exclamation-triangle',
		'psm-activity-logs'  => 'bi-clock-history',
		'psm-docs'           => 'bi-book',
	);

	public function hooks(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
	}

	private static function current_slug(): string {
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	}

	public function body_class( string $classes ): string {
		if ( 0 === strpos( self::current_slug(), 'psm-' ) ) {
			$classes .= ' psm-page';
			if ( PSM_Roles::is_restricted_user() ) {
				$classes .= ' psm-restricted';
			}
		}
		return $classes;
	}

	/** Version = file modification time, so a changed file is never served from a stale browser cache. */
	private static function ver( string $rel ): string {
		$file = PSM_PATH . $rel;
		return file_exists( $file ) ? (string) filemtime( $file ) : PSM_VERSION;
	}

	public function enqueue(): void {
		$slug = self::current_slug();
		if ( 0 !== strpos( $slug, 'psm-' ) ) {
			return;
		}
		$v = PSM_URL . 'assets/vendor/';
		wp_enqueue_style( 'psm-bootstrap', $v . 'psm-bootstrap.css', array(), self::ver( 'assets/vendor/psm-bootstrap.css' ) );
		wp_enqueue_style( 'psm-icons', $v . 'bootstrap-icons/bootstrap-icons.min.css', array(), '1.11.3' );
		wp_enqueue_style( 'psm-admin', PSM_URL . 'assets/css/admin.css', array( 'psm-bootstrap' ), self::ver( 'assets/css/admin.css' ) );
		wp_enqueue_style( 'psm-print', PSM_URL . 'assets/css/print.css', array( 'psm-admin' ), self::ver( 'assets/css/print.css' ), 'print' );

		wp_enqueue_media();
		wp_enqueue_script( 'psm-bootstrap', $v . 'bootstrap.bundle.min.js', array(), '5.3.3', true );
		wp_enqueue_script( 'psm-admin', PSM_URL . 'assets/js/admin.js', array( 'jquery', 'psm-bootstrap' ), self::ver( 'assets/js/admin.js' ), true );
		wp_enqueue_script( 'psm-stock', PSM_URL . 'assets/js/stock-management.js', array( 'jquery', 'psm-admin' ), self::ver( 'assets/js/stock-management.js' ), true );
		wp_localize_script( 'psm-admin', 'PSM', array(
			'ajax_url'     => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( 'psm_ajax' ),
			'currency'     => PSM_Settings::get( 'currency_symbol' ),
			'products_url' => admin_url( 'admin.php?page=psm-products' ),
			'users_url'    => admin_url( 'admin.php?page=psm-users' ),
			'units'        => PSM_Helpers::units(),
		) );

		if ( 'psm-labels' === $slug ) {
			wp_enqueue_style( 'psm-labels', PSM_URL . 'assets/css/labels.css', array( 'psm-admin' ), self::ver( 'assets/css/labels.css' ) );
			wp_enqueue_script( 'psm-jsbarcode', $v . 'jsbarcode.min.js', array(), '3.11', true );
			wp_enqueue_script( 'psm-qrcode', $v . 'qrcode.js', array(), '1.4', true );
			wp_enqueue_script( 'psm-labels', PSM_URL . 'assets/js/labels.js', array( 'jquery', 'psm-stock', 'psm-jsbarcode', 'psm-qrcode' ), self::ver( 'assets/js/labels.js' ), true );
			$logo = PSM_Settings::get( 'shop_logo_id' ) ? (string) wp_get_attachment_image_url( (int) PSM_Settings::get( 'shop_logo_id' ), 'medium' ) : '';
			wp_localize_script( 'psm-labels', 'PSM_LABELS', array( 'logo' => $logo, 'shop' => (string) PSM_Settings::get( 'shop_name' ) ) );
		}

		if ( in_array( $slug, array( 'psm-shop-settings', 'psm-email-settings' ), true ) ) {
			wp_enqueue_script( 'psm-settings', PSM_URL . 'assets/js/settings.js', array( 'jquery', 'psm-stock' ), self::ver( 'assets/js/settings.js' ), true );
		}
		if ( in_array( $slug, array( 'psm-users', 'psm-user-add' ), true ) ) {
			wp_enqueue_script( 'psm-users', PSM_URL . 'assets/js/users.js', array( 'jquery', 'psm-stock' ), self::ver( 'assets/js/users.js' ), true );
		}
		if ( 'psm-categories' === $slug ) {
			wp_enqueue_script( 'psm-categories', PSM_URL . 'assets/js/categories.js', array( 'jquery', 'psm-stock' ), self::ver( 'assets/js/categories.js' ), true );
		}
		if ( 'psm-reset' === $slug ) {
			wp_enqueue_script( 'psm-reset', PSM_URL . 'assets/js/reset.js', array( 'jquery', 'psm-stock' ), self::ver( 'assets/js/reset.js' ), true );
		}

		if ( 'psm-import-export' === $slug ) {
			wp_enqueue_script( 'psm-import', PSM_URL . 'assets/js/import-export.js', array( 'jquery', 'psm-stock' ), self::ver( 'assets/js/import-export.js' ), true );
		}

		if ( 'psm-dashboard' === $slug ) {
			wp_enqueue_script( 'psm-chartjs', $v . 'chart.umd.js', array(), '4.4.4', true );
			wp_enqueue_script( 'psm-dashboard', PSM_URL . 'assets/js/dashboard.js', array( 'jquery', 'psm-chartjs', 'psm-admin' ), self::ver( 'assets/js/dashboard.js' ), true );
		}
	}

	public static function render(): void {
		$slug  = self::current_slug();
		$pages = PSM_Admin_Menu::pages();
		if ( ! isset( $pages[ $slug ] ) ) {
			wp_die( esc_html__( 'Unknown page.', 'product-stock-management' ), '', array( 'response' => 404 ) );
		}
		PSM_Permissions::require_cap( $pages[ $slug ][1] );

		$map  = array(
			'psm-bulk' => 'bulk-operations.php', 'psm-reset' => 'reset-inventory.php',
			'psm-docs' => 'documentation.php', 'psm-activity-logs' => 'activity-logs.php',
			'psm-history' => 'history-page.php',
		);
		$file = PSM_PATH . 'admin/' . ( $map[ $slug ] ?? str_replace( 'psm-', '', $slug ) . '.php' );
		$user = wp_get_current_user();
		$shop = (string) PSM_Settings::get( 'shop_name' );

		echo '<div class="psm-app">';

		// Mobile / tablet top bar.
		echo '<nav class="navbar psm-topbar px-3 psm-noprint"><span class="navbar-brand mb-0 h6 text-white text-truncate">' . esc_html( $shop ) . '</span>';
		echo '<button class="btn btn-sm btn-outline-light" type="button" data-bs-toggle="collapse" data-bs-target="#psm-nav" aria-controls="psm-nav" aria-expanded="false" aria-label="' . esc_attr__( 'Toggle menu', 'product-stock-management' ) . '"><i class="bi bi-list fs-5"></i></button></nav>';

		echo '<div class="psm-shell"><aside id="psm-nav" class="psm-sidebar collapse psm-noprint">';
		echo '<div class="psm-brand"><i class="bi bi-boxes"></i><span>' . esc_html( $shop ) . '</span></div>';
		echo '<nav class="nav flex-column psm-menu">';
		foreach ( $pages as $s => $p ) {
			if ( ! current_user_can( $p[1] ) ) {
				continue;
			}
			printf(
				'<a href="%s" class="nav-link %s"><i class="bi %s"></i><span>%s</span></a>',
				esc_url( admin_url( 'admin.php?page=' . $s ) ),
				$s === $slug ? 'active' : '',
				esc_attr( self::ICONS[ $s ] ?? 'bi-circle' ),
				esc_html( $p[0] )
			);
		}
		echo '</nav></aside>';

		echo '<main class="psm-main">';
		if ( ! class_exists( 'PSM_BK_Plugin' ) && current_user_can( 'manage_options' ) ) {
			echo '<div class="alert alert-warning psm-noprint"><i class="bi bi-cloud-arrow-down"></i> ' .
				esc_html__( 'The "Product Stock Management - Data Backup" add-on is not active: Backup & Restore is unavailable. Activate or reinstall it on the Plugins screen.', 'product-stock-management' ) .
				' <a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Open Plugins', 'product-stock-management' ) . '</a></div>';
		}
		$title = $pages[ $slug ][0];
		if ( 'psm-products' === $slug ) { // the products screen has several sub-pages, each with its own title.
			$act   = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			$title = array(
				'add'  => __( 'Add New Product', 'product-stock-management' ),
				'edit' => __( 'Edit Product', 'product-stock-management' ),
				'view' => __( 'Product Details', 'product-stock-management' ),
			)[ $act ] ?? $title;
		}
		if ( 'psm-user-add' === $slug ) {
			$title = __( 'Add New User', 'product-stock-management' );
		} elseif ( 'psm-users' === $slug && isset( $_GET['action'] ) && 'edit' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$title = __( 'Edit User', 'product-stock-management' );
		}
		echo '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 psm-noprint"><h1 class="h4 mb-0 fw-semibold">' . esc_html( $title ) . '</h1>';
		echo '<div class="d-flex align-items-center gap-2"><span class="text-muted small"><i class="bi bi-person-circle"></i> ' . esc_html( PSM_Helpers::user_label( $user->ID ) ) . '</span><a class="btn btn-sm btn-outline-secondary" href="' . esc_url( wp_logout_url( (string) PSM_Settings::get( 'frontend_logout_redirect' ) ) ) . '"><i class="bi bi-box-arrow-right"></i> ' . esc_html__( 'Logout', 'product-stock-management' ) . '</a></div></div>';

		if ( file_exists( $file ) ) {
			require $file;
		} else {
			echo '<div class="alert alert-info"><i class="bi bi-hammer"></i> ' . esc_html__( 'This module is built in a later phase.', 'product-stock-management' ) . '</div>';
		}
		echo '</main></div></div>';
	}
}
