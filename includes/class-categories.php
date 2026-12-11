<?php
defined( 'ABSPATH' ) || exit;

/** Product categories: add, rename, delete. Deleting a category keeps its products (they become uncategorised). */
class PSM_Categories {

	public static function hooks(): void {
		add_action( 'wp_ajax_psm_category_save', array( __CLASS__, 'ajax_save' ) );
		add_action( 'wp_ajax_psm_category_delete', array( __CLASS__, 'ajax_delete' ) );
	}

	/** @return array<int,object> id, name, slug, cnt */
	public static function all_with_counts(): array {
		global $wpdb;
		$c = PSM_Database::table( 'categories' );
		$p = PSM_Database::table( 'products' );
		return (array) $wpdb->get_results( "SELECT c.id, c.name, c.slug, COUNT(p.id) AS cnt FROM $c c LEFT JOIN $p p ON p.category_id = c.id GROUP BY c.id, c.name, c.slug ORDER BY c.name ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function ajax_save(): void {
		PSM_Permissions::verify_ajax( 'psm_manage_products' );
		global $wpdb;
		$c    = PSM_Database::table( 'categories' );
		$id   = absint( $_POST['id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		$name = mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ), 0, 190 ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$slug = sanitize_title( $name );

		if ( '' === $name || '' === $slug ) {
			PSM_Helpers::json_error( __( 'Enter a category name.', 'product-stock-management' ) );
		}
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $c WHERE slug = %s AND id <> %d LIMIT 1", $slug, $id ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL
			PSM_Helpers::json_error( sprintf( __( 'A category named "%s" already exists.', 'product-stock-management' ), $name ) );
		}

		if ( $id ) {
			$old = $wpdb->get_var( $wpdb->prepare( "SELECT name FROM $c WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			if ( null === $old ) {
				PSM_Helpers::json_error( __( 'Category not found.', 'product-stock-management' ) );
			}
			if ( false === $wpdb->update( $c, array( 'name' => $name, 'slug' => $slug ), array( 'id' => $id ) ) ) {
				PSM_Helpers::json_error( __( 'Database error. The category was not changed.', 'product-stock-management' ) );
			}
			PSM_Audit_Log::log( 'category_edited', sprintf( 'Category renamed: "%s" → "%s".', $old, $name ) );
			PSM_Helpers::json_success( array( 'message' => __( 'Category updated.', 'product-stock-management' ), 'id' => $id, 'name' => $name ) );
		}

		if ( ! $wpdb->insert( $c, array( 'name' => $name, 'slug' => $slug, 'created_at' => current_time( 'mysql' ) ) ) ) {
			PSM_Helpers::json_error( __( 'Database error. The category was not added.', 'product-stock-management' ) );
		}
		$new_id = (int) $wpdb->insert_id; // read it now: logging below runs another INSERT.
		PSM_Audit_Log::log( 'category_added', sprintf( 'Category added: "%s".', $name ) );
		PSM_Helpers::json_success( array( 'message' => __( 'Category added.', 'product-stock-management' ), 'id' => $new_id, 'name' => $name ) );
	}

	public static function ajax_delete(): void {
		PSM_Permissions::verify_ajax( 'psm_delete_products' );
		global $wpdb;
		$c  = PSM_Database::table( 'categories' );
		$p  = PSM_Database::table( 'products' );
		$id = absint( $_POST['id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification

		$name = $wpdb->get_var( $wpdb->prepare( "SELECT name FROM $c WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( null === $name ) {
			PSM_Helpers::json_error( __( 'Category not found.', 'product-stock-management' ) );
		}
		$wpdb->query( 'START TRANSACTION' );
		$moved = $wpdb->query( $wpdb->prepare( "UPDATE $p SET category_id = 0 WHERE category_id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$gone  = $wpdb->delete( $c, array( 'id' => $id ) );
		if ( false === $moved || ! $gone ) {
			$wpdb->query( 'ROLLBACK' );
			PSM_Helpers::json_error( __( 'Database error. The category was not deleted.', 'product-stock-management' ) );
		}
		$wpdb->query( 'COMMIT' );
		PSM_Audit_Log::log( 'category_deleted', sprintf( 'Category deleted: "%s" (%d products left uncategorised).', $name, (int) $moved ) );
		PSM_Helpers::json_success( array( 'message' => sprintf( __( 'Category "%s" deleted.', 'product-stock-management' ), $name ) ) );
	}
}
