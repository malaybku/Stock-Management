<?php
defined( 'ABSPATH' ) || exit;

/**
 * Plugin users. A Super Admin can add Managers and Shop Keepers; a Manager can add Shop Keepers only.
 * Each user remembers who added them (usermeta psm_created_by); a Manager only ever sees and manages their own team.
 * Users are deactivated, not deleted, so stock history keeps pointing at a real person.
 */
class PSM_Users {

	const CREATED_BY = 'psm_created_by';
	const DISABLED   = 'psm_disabled';

	public static function hooks(): void {
		add_action( 'wp_ajax_psm_user_save', array( __CLASS__, 'ajax_save' ) );
		add_action( 'wp_ajax_psm_user_toggle', array( __CLASS__, 'ajax_toggle' ) );
		add_filter( 'wp_authenticate_user', array( __CLASS__, 'block_disabled' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'logout_disabled' ), 1 );
	}

	/* ---------- Who is who ---------- */

	/** @return int[] ids of the users added by this manager */
	public static function team_ids( int $manager_id ): array {
		return array_map( 'intval', (array) get_users( array( 'meta_key' => self::CREATED_BY, 'meta_value' => $manager_id, 'fields' => 'ID' ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	}

	/** Roles the current user may give to a new user (slug => label). */
	public static function creatable_roles(): array {
		$labels = PSM_Roles::labels();
		if ( PSM_Permissions::can( 'psm_view_all_users' ) && PSM_Permissions::can( 'psm_manage_users' ) ) {
			return array( PSM_Roles::MANAGER => $labels[ PSM_Roles::MANAGER ], PSM_Roles::SHOP_KEEPER => $labels[ PSM_Roles::SHOP_KEEPER ] );
		}
		if ( PSM_Permissions::can( 'psm_manage_users' ) ) {
			return array( PSM_Roles::SHOP_KEEPER => $labels[ PSM_Roles::SHOP_KEEPER ] );
		}
		return array();
	}

	public static function is_disabled( int $user_id ): bool {
		return (bool) get_user_meta( $user_id, self::DISABLED, true );
	}

	/** May the current user edit / (de)activate this user? */
	public static function can_manage( int $target_id ): bool {
		$u = $target_id ? get_userdata( $target_id ) : false;
		if ( ! $u || ! array_intersect( (array) $u->roles, PSM_Roles::plugin_roles() ) ) {
			return false; // WordPress administrators and other roles are never managed from here.
		}
		if ( PSM_Permissions::can( 'psm_view_all_users' ) && PSM_Permissions::can( 'psm_manage_users' ) ) {
			return true;
		}
		return PSM_Permissions::can( 'psm_manage_users' )
			&& (int) get_user_meta( $target_id, self::CREATED_BY, true ) === get_current_user_id()
			&& in_array( PSM_Roles::SHOP_KEEPER, (array) $u->roles, true ); // a manager never edits another manager.
	}

	/** Users shown on the Users screen. @return WP_User[] */
	public static function screen_users(): array {
		$me = get_current_user_id();
		if ( PSM_Permissions::can( 'psm_view_all_users' ) ) {
			$users = get_users( array( 'role__in' => PSM_Roles::plugin_roles() ) );
		} else {
			$team  = self::team_ids( $me );
			$users = $team ? get_users( array( 'include' => $team ) ) : array();
			$users = array_filter( (array) $users, static fn( $u ) => in_array( PSM_Roles::SHOP_KEEPER, (array) $u->roles, true ) );
		}
		usort( $users, static fn( $a, $b ) => strcasecmp( $a->display_name, $b->display_name ) );
		return array_values( $users );
	}

	/** Options for the "User" filters: everyone the current user may see, labelled "Name (Role)". */
	public static function filter_users(): array {
		$scope = PSM_Permissions::scope_user_ids();
		$args  = array();
		if ( null === $scope ) {
			$args['role__in'] = array_merge( PSM_Roles::plugin_roles(), array( 'administrator' ) );
		} else {
			$args['include'] = $scope ?: array( 0 );
		}
		$out = array();
		foreach ( (array) get_users( $args ) as $u ) {
			$out[] = (object) array( 'ID' => (int) $u->ID, 'label' => PSM_Helpers::user_label( $u->ID ) );
		}
		usort( $out, static fn( $a, $b ) => strcasecmp( $a->label, $b->label ) );
		return $out;
	}

	/* ---------- Deactivated accounts cannot log in ---------- */

	public static function block_disabled( $user, $password ) {
		if ( $user instanceof WP_User && self::is_disabled( (int) $user->ID ) ) {
			return new WP_Error( 'psm_disabled', __( '<strong>Error:</strong> this account has been deactivated. Please contact your manager.', 'product-stock-management' ) );
		}
		return $user;
	}

	/** A session that was open when the account was deactivated ends on its next admin request. */
	public static function logout_disabled(): void {
		if ( is_user_logged_in() && self::is_disabled( get_current_user_id() ) ) {
			wp_logout();
			wp_safe_redirect( wp_login_url() );
			exit;
		}
	}

	/* ---------- AJAX ---------- */

	public static function ajax_save(): void {
		PSM_Permissions::verify_ajax( 'psm_manage_users' );

		$id    = absint( $_POST['id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		$name  = mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ), 0, 100 ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$pass  = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- passwords are never altered.

		$errors = array();
		if ( '' === $name ) {
			$errors[] = __( 'Full name is required.', 'product-stock-management' );
		}
		if ( ! is_email( $email ) ) {
			$errors[] = __( 'Enter a valid e-mail address.', 'product-stock-management' );
		}
		if ( ( ! $id || '' !== $pass ) && strlen( $pass ) < 8 ) {
			$errors[] = __( 'The password must be at least 8 characters.', 'product-stock-management' );
		}

		if ( $id ) {
			if ( ! self::can_manage( $id ) ) {
				PSM_Helpers::json_error( __( 'You cannot manage this user.', 'product-stock-management' ), array(), 403 );
			}
			$other = email_exists( $email );
			if ( $email && $other && (int) $other !== $id ) {
				$errors[] = __( 'That e-mail address is already used by another account.', 'product-stock-management' );
			}
			if ( $errors ) {
				PSM_Helpers::json_error( __( 'Please fix the following:', 'product-stock-management' ), $errors );
			}
			$data = array( 'ID' => $id, 'display_name' => $name, 'nickname' => $name, 'user_email' => $email );
			if ( '' !== $pass ) {
				$data['user_pass'] = $pass;
			}
			$res = wp_update_user( $data );
			if ( is_wp_error( $res ) ) {
				PSM_Helpers::json_error( $res->get_error_message() );
			}
			PSM_Helpers::flush_user_labels();
			PSM_Audit_Log::log( 'user_edited', sprintf( 'User updated: %s%s.', PSM_Helpers::user_label( $id ), '' !== $pass ? ' (password changed)' : '' ) );
			PSM_Helpers::json_success( array( 'message' => __( 'User updated.', 'product-stock-management' ), 'id' => $id ) );
		}

		// ----- create -----
		$role = isset( $_POST['role'] ) ? sanitize_key( wp_unslash( $_POST['role'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( self::creatable_roles()[ $role ] ) ) {
			PSM_Helpers::json_error( __( 'You are not allowed to create a user with that role.', 'product-stock-management' ), array(), 403 ); // blocks privilege escalation by a forged request.
		}
		$login = sanitize_user( wp_unslash( $_POST['username'] ?? '' ), true ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		if ( strlen( $login ) < 3 || strlen( $login ) > 60 ) {
			$errors[] = __( 'The username must be 3 to 60 characters (letters, numbers, . _ - @).', 'product-stock-management' );
		} elseif ( username_exists( $login ) ) {
			$errors[] = __( 'That username is already taken.', 'product-stock-management' );
		}
		if ( is_email( $email ) && email_exists( $email ) ) {
			$errors[] = __( 'That e-mail address is already used by another account.', 'product-stock-management' );
		}
		if ( '' !== $pass && strtolower( $pass ) === strtolower( $login ) ) {
			$errors[] = __( 'The password must not be the same as the username.', 'product-stock-management' );
		}
		if ( $errors ) {
			PSM_Helpers::json_error( __( 'Please fix the following:', 'product-stock-management' ), $errors );
		}

		$uid = wp_insert_user( array( 'user_login' => $login, 'user_pass' => $pass, 'user_email' => $email, 'display_name' => $name, 'nickname' => $name, 'role' => $role ) );
		if ( is_wp_error( $uid ) ) {
			PSM_Helpers::json_error( $uid->get_error_message() );
		}
		update_user_meta( $uid, self::CREATED_BY, get_current_user_id() );
		PSM_Permissions::flush_scope();
		PSM_Helpers::flush_user_labels();
		if ( ! empty( $_POST['notify'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_new_user_notification( $uid, null, 'user' ); // sends WordPress's "set your password" e-mail; the password itself is never e-mailed.
		}
		PSM_Audit_Log::log( 'user_added', sprintf( 'User added: %s (login %s).', PSM_Helpers::user_label( $uid ), $login ) );
		PSM_Helpers::json_success( array( 'message' => sprintf( __( 'User %s added.', 'product-stock-management' ), PSM_Helpers::user_label( $uid ) ), 'id' => (int) $uid ) );
	}

	public static function ajax_toggle(): void {
		PSM_Permissions::verify_ajax( 'psm_manage_users' );
		$id     = absint( $_POST['id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		$active = ! empty( $_POST['active'] ); // phpcs:ignore WordPress.Security.NonceVerification

		if ( ! self::can_manage( $id ) ) {
			PSM_Helpers::json_error( __( 'You cannot manage this user.', 'product-stock-management' ), array(), 403 );
		}
		if ( $id === get_current_user_id() ) {
			PSM_Helpers::json_error( __( 'You cannot deactivate your own account.', 'product-stock-management' ) );
		}
		if ( $active ) {
			delete_user_meta( $id, self::DISABLED );
		} else {
			update_user_meta( $id, self::DISABLED, 1 );
			if ( class_exists( 'WP_Session_Tokens' ) ) {
				WP_Session_Tokens::get_instance( $id )->destroy_all(); // log them out everywhere right now.
			}
		}
		PSM_Audit_Log::log( $active ? 'user_activated' : 'user_deactivated', sprintf( 'User %s: %s.', $active ? 'activated' : 'deactivated', PSM_Helpers::user_label( $id ) ) );
		PSM_Helpers::json_success( array( 'message' => $active ? __( 'User activated.', 'product-stock-management' ) : __( 'User deactivated. They can no longer log in.', 'product-stock-management' ) ) );
	}
}
