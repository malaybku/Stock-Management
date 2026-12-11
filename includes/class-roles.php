<?php
defined( 'ABSPATH' ) || exit;

class PSM_Roles {

	const SUPER_ADMIN = 'psm_super_admin';
	const SHOP_KEEPER = 'psm_shop_keeper';
	const MANAGER     = 'psm_manager';

	/** Capabilities shared by both roles. */
	public static function keeper_caps(): array {
		return array(
			'read'                => true,
			'upload_files'        => true, // product images
			'psm_access'          => true,
			'psm_view_dashboard'  => true,
			'psm_view_products'   => true,
			'psm_manage_products' => true, // add + edit (no delete)
			'psm_stock_entry'     => true,
			'psm_stock_release'   => true,
			'psm_bulk_operations' => true,
			'psm_view_reports'    => true,
			'psm_print'           => true,
			'psm_view_docs'       => true,
		);
	}

	/** Everything a Manager gets on top of the Shop Keeper caps: all plugin menus, plus creating Shop Keepers. */
	public static function manager_only_caps(): array {
		return array(
			'psm_delete_products'  => true,
			'psm_manage_stock_tx'  => true, // auditable adjustments
			'psm_import_export'    => true,
			'psm_manage_settings'  => true,
			'psm_manage_email'     => true,
			'psm_reset_inventory'  => true,
			'psm_view_audit_log'   => true,
			'psm_manage_users'     => true,
		);
	}

	/** Capabilities of the Super Admin: the Manager's, plus visibility of every user's data. */
	public static function admin_only_caps(): array {
		return array_merge( self::manager_only_caps(), array( 'psm_view_all_users' => true ) );
	}

	public static function manager_caps(): array {
		return array_merge( self::keeper_caps(), self::manager_only_caps() );
	}

	public static function all_caps(): array {
		return array_keys( array_merge( self::keeper_caps(), self::admin_only_caps() ) );
	}

	/** Plugin roles in display order (slug => label shown next to a user's name). */
	public static function labels(): array {
		return array(
			self::SUPER_ADMIN => __( 'Super Admin', 'product-stock-management' ),
			self::MANAGER     => __( 'Manager', 'product-stock-management' ),
			self::SHOP_KEEPER => __( 'Shop Keeper', 'product-stock-management' ),
		);
	}

	public static function plugin_roles(): array {
		return array_keys( self::labels() );
	}

	public static function register(): void {
		foreach ( self::plugin_roles() as $role ) {
			remove_role( $role );
		}
		add_role( self::SUPER_ADMIN, __( 'Stock Super Admin', 'product-stock-management' ), array_merge( self::keeper_caps(), self::admin_only_caps() ) );
		add_role( self::MANAGER, __( 'Manager', 'product-stock-management' ), self::manager_caps() );
		add_role( self::SHOP_KEEPER, __( 'Shop Keeper', 'product-stock-management' ), self::keeper_caps() );

		// WordPress administrators keep full access to the plugin.
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::all_caps() as $cap ) {
				if ( 'read' !== $cap && 'upload_files' !== $cap ) {
					$admin->add_cap( $cap );
				}
			}
		}
	}

	public static function remove(): void {
		foreach ( self::plugin_roles() as $role ) {
			remove_role( $role );
		}
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::all_caps() as $cap ) {
				if ( 'read' !== $cap && 'upload_files' !== $cap ) {
					$admin->remove_cap( $cap );
				}
			}
		}
	}

	/** True for users limited to the plugin UI (plugin roles, and not a WP administrator). */
	public static function is_restricted_user( $user = null ): bool {
		$user = $user ?: wp_get_current_user();
		if ( ! $user || ! $user->exists() ) {
			return false;
		}
		$roles = (array) $user->roles;
		if ( in_array( 'administrator', $roles, true ) || is_super_admin( $user->ID ) ) {
			return false;
		}
		return (bool) array_intersect( $roles, self::plugin_roles() );
	}

	public static function hooks(): void {
		add_filter( 'ajax_query_attachments_args', array( __CLASS__, 'scope_media_query' ) );
	}

	/** Managers and Shop Keepers only see their own uploads in the media picker; Super Admins and administrators see everything. */
	public static function scope_media_query( array $args ): array {
		if ( ! self::is_restricted_user() || PSM_Permissions::can_view_all_users() ) {
			return $args;
		}
		$args['author'] = get_current_user_id();
		return $args;
	}
}
