<?php
defined( 'ABSPATH' ) || exit;

/** Registers the plugin menu and locks plugin roles to the plugin UI. */
class PSM_Admin_Menu {

	public static function pages(): array {
		return array(
			'psm-dashboard'      => array( __( 'Dashboard', 'product-stock-management' ), 'psm_view_dashboard', 'dashicons-chart-area' ),
			'psm-products'       => array( __( 'Products', 'product-stock-management' ), 'psm_view_products' ),
			'psm-categories'     => array( __( 'Categories', 'product-stock-management' ), 'psm_view_products' ),
			'psm-stock-entry'    => array( __( 'Stock Entry', 'product-stock-management' ), 'psm_stock_entry' ),
			'psm-stock-release'  => array( __( 'Stock Release', 'product-stock-management' ), 'psm_stock_release' ),
			'psm-bulk'           => array( __( 'Bulk Operations', 'product-stock-management' ), 'psm_bulk_operations' ),
			'psm-reports'        => array( __( 'Reports', 'product-stock-management' ), 'psm_view_reports' ),
			'psm-history'        => array( __( 'Daily activity history', 'product-stock-management' ), 'psm_view_dashboard' ),
			'psm-labels'         => array( __( 'Labels', 'product-stock-management' ), 'psm_print' ),
			'psm-import-export'  => array( __( 'Import / Export', 'product-stock-management' ), 'psm_import_export' ),
			'psm-shop-settings'  => array( __( 'Shop Settings', 'product-stock-management' ), 'psm_manage_settings' ),
			'psm-email-settings' => array( __( 'Email Settings', 'product-stock-management' ), 'psm_manage_email' ),
			'psm-users'          => array( __( 'Users', 'product-stock-management' ), 'psm_manage_users' ),
			'psm-user-add'       => array( __( 'Add User', 'product-stock-management' ), 'psm_manage_users' ),
			'psm-reset'          => array( __( 'Reset Inventory', 'product-stock-management' ), 'psm_reset_inventory' ),
			'psm-activity-logs'  => array( __( 'Activity Logs', 'product-stock-management' ), 'psm_view_audit_log' ),
			'psm-docs'           => array( __( 'Documentation', 'product-stock-management' ), 'psm_view_docs' ),
		);
	}

	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_menu', array( $this, 'hide_other_menus' ), 9999 );
		add_action( 'admin_init', array( $this, 'block_other_screens' ) );
		add_action( 'admin_bar_menu', array( $this, 'trim_admin_bar' ), 9999 );
		add_action( 'wp_dashboard_setup', array( $this, 'remove_dashboard_widgets' ), 9999 );
		add_filter( 'login_redirect', array( $this, 'login_redirect' ), 10, 3 );
		add_filter( 'admin_footer_text', array( $this, 'footer_text' ) );
		add_action( 'admin_head', array( $this, 'hide_notices_for_restricted' ) );
		// WordPress 7+: fires when an admin page no plugin registered is requested.
		add_action( 'wp_admin_page_not_found', array( $this, 'page_not_found' ) );
	}

	/**
	 * When a psm page is requested that nothing registered, the most common
	 * cause is a missing or inactive add-on (WordPress then only shows a bare
	 * "The requested page does not exist."). Replace it with instructions.
	 */
	public function page_not_found(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'psm-backup' !== $page || class_exists( 'PSM_BK_Plugin' ) ) {
			return;
		}
		$plugins = admin_url( 'plugins.php' );
		wp_die(
			'<h1>' . esc_html__( 'Backup &amp; Restore is not available.', 'product-stock-management' ) . '</h1>' .
			'<p>' . esc_html__( 'This screen is provided by the "Product Stock Management - Data Backup" add-on, which is not active on this site (or its files could not be found).', 'product-stock-management' ) . '</p>' .
			'<p><a class="button button-primary" href="' . esc_url( $plugins ) . '">' . esc_html__( 'Open the Plugins screen', 'product-stock-management' ) . '</a></p>' .
			'<p>' . esc_html__( 'There: activate the Data Backup add-on, or reinstall it if it is missing. If it is listed as active but you still see this message, deactivate and activate it again, or delete its folder and upload it fresh.', 'product-stock-management' ) . '</p>',
			404
		);
	}

	public function register_menu(): void {
		$pages = self::pages();
		$first = true;
		foreach ( $pages as $slug => $page ) {
			if ( $first ) {
				add_menu_page(
					__( 'Stock Management', 'product-stock-management' ),
					__( 'Stock Management', 'product-stock-management' ),
					$page[1],
					$slug,
					array( 'PSM_Admin_Pages', 'render' ),
					$page[2] ?? 'dashicons-products',
					25
				);
				$first = false;
			}
			add_submenu_page( 'psm-dashboard', $page[0], $page[0], $page[1], $slug, array( 'PSM_Admin_Pages', 'render' ) );
		}
	}

	/** Remove every non-plugin menu for plugin-role users. Capability checks still apply server-side. */
	public function hide_other_menus(): void {
		if ( ! PSM_Roles::is_restricted_user() ) {
			return;
		}
		global $menu;
		foreach ( (array) $menu as $item ) {
			$slug = $item[2] ?? '';
			if ( 0 === strpos( $slug, 'psm-' ) || 'profile.php' === $slug ) {
				continue;
			}
			remove_menu_page( $slug );
		}
	}

	/** Stop restricted users from opening other wp-admin screens by URL. */
	public function block_other_screens(): void {
		if ( ! PSM_Roles::is_restricted_user() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		global $pagenow;
		$always_ok = array( 'admin-ajax.php', 'admin-post.php', 'async-upload.php', 'profile.php', 'media-upload.php' );
		if ( in_array( $pagenow, $always_ok, true ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'admin.php' === $pagenow && 0 === strpos( $page, 'psm-' ) ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=psm-dashboard' ) );
		exit;
	}

	public function trim_admin_bar( WP_Admin_Bar $bar ): void {
		if ( ! PSM_Roles::is_restricted_user() ) {
			return;
		}
		$keep = array( 'top-secondary', 'my-account', 'user-actions', 'user-info', 'edit-profile', 'logout' );
		foreach ( $bar->get_nodes() as $node ) {
			if ( ! in_array( $node->id, $keep, true ) ) {
				$bar->remove_node( $node->id );
			}
		}
	}

	public function remove_dashboard_widgets(): void {
		if ( PSM_Roles::is_restricted_user() ) {
			global $wp_meta_boxes;
			$wp_meta_boxes['dashboard'] = array();
		}
	}

	public function login_redirect( $redirect_to, $requested, $user ) {
		if ( $user instanceof WP_User && PSM_Roles::is_restricted_user( $user ) ) {
			return admin_url( 'admin.php?page=psm-dashboard' );
		}
		return $redirect_to;
	}

	public function footer_text( $text ) {
		return PSM_Roles::is_restricted_user() ? '' : $text;
	}

	public function hide_notices_for_restricted(): void {
		if ( PSM_Roles::is_restricted_user() ) {
			echo '<style>#wpfooter{display:none}.update-nag,.notice:not(.psm-notice){display:none!important}</style>';
		}
	}
}
