<?php
defined( 'ABSPATH' ) || exit;

/**
 * Frontend app: the same Stock Management pages, menu and assets that wp-admin
 * shows, rendered inside the active theme via shortcodes.
 *
 *   [psm_frontend]  full app (role-based menu, logout button, login wall)
 *   [psm_login]     frontend login / logout card (attr: redirect="URL")
 *
 * Every page re-uses the wp-admin view files, and the same capability checks
 * apply server-side, so nothing can be reached from the frontend that the role
 * could not reach in wp-admin. Admin links inside the views are rewritten to
 * frontend URLs while rendering.
 */
class PSM_Frontend {

	const PAGE_VAR = 'psm_page';
	const HOOK_APP = 'psm_frontend';
	const HOOK_LOGIN = 'psm_login';

	/** @var string|null permalink of the page holding [psm_frontend] */
	private static ?string $app_url = null;

	/** @var string error message from a failed front-end login on this request */
	private static string $login_error = '';

	public static function hooks(): void {
		add_shortcode( self::HOOK_APP, array( __CLASS__, 'shortcode_app' ) );
		add_shortcode( self::HOOK_LOGIN, array( __CLASS__, 'shortcode_login' ) );
		add_action( 'init', array( __CLASS__, 'handle_login' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_rewrite_admin_urls' ) );
	}

	/** Pages shown in the frontend menu (add-ons can extend via the filter). */
	public static function all_pages(): array {
		return apply_filters( 'psm_frontend_pages', PSM_Admin_Menu::pages() );
	}

	/** Permalink of the page that contains the [psm_frontend] shortcode, or '' when none exists. */
	public static function app_url(): string {
		if ( null !== self::$app_url ) {
			return self::$app_url;
		}
		$cached = get_transient( 'psm_frontend_app_url' );
		if ( is_string( $cached ) && '' !== $cached ) {
			return self::$app_url = $cached;
		}
		$ids = get_posts( array(
			'post_type'      => 'page',
			's'              => '[' . self::HOOK_APP . ']',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );
		$url = $ids ? (string) get_permalink( (int) $ids[0] ) : '';
		set_transient( 'psm_frontend_app_url', $url, 10 * MINUTE_IN_SECONDS );
		return self::$app_url = $url;
	}

	/** Forgets the cached app page (call after moving or renaming the page). */
	public static function flush_app_url(): void {
		delete_transient( 'psm_frontend_app_url' );
		self::$app_url = null;
	}

	/* ---------- [psm_frontend] ---------- */

	public static function shortcode_app(): string {
		if ( ! is_user_logged_in() ) {
			return self::logged_out_notice();
		}

		$all   = self::all_pages();
		$asked = isset( $_GET[ self::PAGE_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ self::PAGE_VAR ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$slug  = isset( $all[ $asked ] ) ? $asked : 'psm-dashboard';

		self::$app_url = get_permalink();
		add_filter( 'admin_url', array( __CLASS__, 'rewrite_admin_url' ), 10, 2 );

		$html = self::shell( $slug, $all );

		remove_filter( 'admin_url', array( __CLASS__, 'rewrite_admin_url' ), 10 );
		return $html;
	}

	private static function logged_out_notice(): string {
		$app   = self::app_url();
		$login = $app ? self::login_page_url( $app ) : wp_login_url( get_permalink() );
		$shop  = class_exists( 'PSM_Settings' ) ? (string) PSM_Settings::get( 'shop_name' ) : get_bloginfo( 'name' );
		$html  = '<div class="psm-app" style="max-width:420px;margin:2rem auto">';
		$html .= '<div class="card border-0 shadow text-center" style="border-radius:16px"><div class="card-body p-4 p-sm-5">';
		$html .= '<span class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width:60px;height:60px;background:#64748b;color:#fff;font-size:1.6rem"><i class="bi bi-lock-fill"></i></span>';
		$html .= '<h1 class="h5 fw-bold mb-1">' . esc_html( $shop ) . '</h1>';
		$html .= '<p class="text-muted small mb-4">' . esc_html__( 'Please log in to view this page.', 'product-stock-management' ) . '</p>';
		$html .= '<a class="btn btn-primary px-4" href="' . esc_url( $login ) . '"><i class="bi bi-box-arrow-in-right me-1"></i>' . esc_html__( 'Log in', 'product-stock-management' ) . '</a>';
		$html .= '</div></div></div>';
		return $html;
	}

	private static function shell( string $slug, array $all ): string {
		$user  = wp_get_current_user();
		$shop  = (string) PSM_Settings::get( 'shop_name' );
		$icons = self::icons();

		$html = '<div class="psm-app">';
		$html .= '<nav class="navbar psm-topbar px-3 psm-noprint"><span class="navbar-brand mb-0 h6 text-white text-truncate">' . esc_html( $shop ) . '</span>';
		$html .= '<div class="d-flex align-items-center gap-2 ms-auto"><span class="text-white-50 small"><i class="bi bi-person-circle"></i> ' . esc_html( PSM_Helpers::user_label( $user->ID ) ) . '</span>';
		$html .= '<a class="btn btn-sm btn-outline-light" href="' . esc_url( wp_logout_url( self::logout_target() ) ) . '"><i class="bi bi-box-arrow-right"></i> ' . esc_html__( 'Logout', 'product-stock-management' ) . '</a>';
		$html .= '<button class="btn btn-sm btn-outline-light d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#psm-nav" aria-controls="psm-nav" aria-expanded="false" aria-label="' . esc_attr__( 'Toggle menu', 'product-stock-management' ) . '"><i class="bi bi-list fs-5"></i></button></div></nav>';

		$html .= '<div class="psm-shell"><aside id="psm-nav" class="psm-sidebar collapse psm-noprint">';
		$html .= '<div class="psm-brand"><i class="bi bi-boxes"></i><span>' . esc_html( $shop ) . '</span></div>';
		$html .= '<nav class="nav flex-column psm-menu">';
		foreach ( $all as $s => $page ) {
			if ( ! current_user_can( $page[1] ) ) {
				continue;
			}
			$html .= '<a href="' . esc_url( add_query_arg( self::PAGE_VAR, $s, self::$app_url ) ) . '" class="nav-link ' . ( $s === $slug ? 'active' : '' ) . '"><i class="bi ' . esc_attr( $icons[ $s ] ?? 'bi-circle' ) . '"></i><span>' . esc_html( $page[0] ) . '</span></a>';
		}
		$html .= '</nav></aside><main class="psm-main">';

		$html .= '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 psm-noprint"><h1 class="h4 mb-0 fw-semibold">' . esc_html( $all[ $slug ][0] ) . '</h1>';
		$html .= '<div class="d-flex align-items-center gap-2"><span class="text-muted small"><i class="bi bi-person-circle"></i> ' . esc_html( PSM_Helpers::user_label( $user->ID ) ) . '</span><a class="btn btn-sm btn-outline-secondary" href="' . esc_url( wp_logout_url( self::logout_target() ) ) . '"><i class="bi bi-box-arrow-right"></i> ' . esc_html__( 'Logout', 'product-stock-management' ) . '</a></div></div>';

		if ( ! current_user_can( $all[ $slug ][1] ) ) {
			$html .= '<div class="alert alert-warning">' . esc_html__( 'You do not have permission to access this page.', 'product-stock-management' ) . '</div>';
		} else {
			$html .= self::view( $slug, $all );
		}

		$html .= '</main></div></div>';
		return $html;
	}

	/**
	 * Renders one wp-admin view inside the frontend page. Add-on pages may point
	 * at their own view with a third element in the psm_frontend_pages entry:
	 * an absolute view-file path or a callable that echoes the content.
	 */
	private static function view( string $slug, array $all ): string {
		$custom = $all[ $slug ][2] ?? null;
		ob_start();
		if ( is_callable( $custom ) ) {
			call_user_func( $custom );
		} elseif ( is_string( $custom ) && '' !== $custom && is_file( $custom ) ) {
			include $custom;
		} else {
			$map = array(
				'psm-bulk'          => 'bulk-operations.php',
				'psm-reset'         => 'reset-inventory.php',
				'psm-docs'          => 'documentation.php',
				'psm-activity-logs' => 'activity-logs.php',
				'psm-history'       => 'history-page.php',
			);
			$file = PSM_PATH . 'admin/' . ( $map[ $slug ] ?? str_replace( 'psm-', '', $slug ) . '.php' );
			if ( file_exists( $file ) ) {
				include $file;
			} else {
				echo '<div class="alert alert-info">' . esc_html__( 'This page is not available.', 'product-stock-management' ) . '</div>';
			}
		}
		return (string) ob_get_clean();
	}

	private static function icons(): array {
		return array(
			'psm-dashboard'      => 'bi-speedometer2',
			'psm-products'       => 'bi-box-seam',
			'psm-categories'     => 'bi-tags',
			'psm-stock-entry'    => 'bi-box-arrow-in-down',
			'psm-stock-release'  => 'bi-box-arrow-up',
			'psm-bulk'           => 'bi-layers',
			'psm-reports'        => 'bi-graph-up-arrow',
			'psm-labels'         => 'bi-upc-scan',
			'psm-import-export'  => 'bi-arrow-left-right',
			'psm-shop-settings'  => 'bi-gear',
			'psm-email-settings' => 'bi-envelope',
			'psm-users'          => 'bi-people',
			'psm-user-add'       => 'bi-person-plus',
			'psm-reset'          => 'bi-exclamation-triangle',
			'psm-activity-logs'  => 'bi-clock-history',
			'psm-history'        => 'bi-clock-history',
			'psm-docs'           => 'bi-book',
			'psm-backup'         => 'bi-cloud-arrow-down',
		);
	}

	/* ---------- [psm_login] ---------- */

	public static function shortcode_login( $atts = array() ): string {
		$atts    = shortcode_atts( array( 'redirect' => '', 'logout_redirect' => '' ), (array) $atts, self::HOOK_LOGIN );
		$here    = get_permalink();
		$app     = self::app_url();
		$target  = '' !== $atts['redirect'] ? $atts['redirect'] : self::login_target();
		$shop    = class_exists( 'PSM_Settings' ) ? (string) PSM_Settings::get( 'shop_name' ) : get_bloginfo( 'name' );
		$classes = 'psm-app';

		if ( is_user_logged_in() ) {
			$u        = wp_get_current_user();
			$roles    = implode( ', ', array_map( static fn( $r ) => ucwords( str_replace( array( 'psm_', '_' ), array( '', ' ' ), $r ) ), (array) $u->roles ) );
			$logout   = '' !== $atts['logout_redirect'] ? $atts['logout_redirect'] : self::logout_target();
			$can_open = $app && current_user_can( 'psm_view_dashboard' );
			$html     = '<div class="' . esc_attr( $classes ) . '" style="max-width:460px;margin:2rem auto">';
			$html    .= '<div class="card border-0 shadow text-center" style="border-radius:16px"><div class="card-body p-4 p-sm-5">';
			$html    .= '<span class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width:60px;height:60px;background:#16a34a;color:#fff;font-size:1.6rem"><i class="bi bi-check-lg"></i></span>';
			$html    .= '<h1 class="h5 fw-bold mb-1">' . esc_html__( 'You are logged in', 'product-stock-management' ) . '</h1>';
			$html    .= '<p class="text-muted small mb-4">' . esc_html( $u->display_name ) . ( $roles ? ' <span class="badge text-bg-secondary align-middle">' . esc_html( $roles ) . '</span>' : '' ) . '</p>';
			$html    .= '<div class="d-grid gap-2">';
			if ( $can_open ) {
				$html .= '<a class="btn btn-primary" href="' . esc_url( $app ) . '"><i class="bi bi-boxes me-1"></i>' . esc_html__( 'Open Stock Management', 'product-stock-management' ) . '</a>';
			}
			$html .= '<a class="btn btn-outline-secondary" href="' . esc_url( wp_logout_url( $logout ?: $target ) ) . '"><i class="bi bi-box-arrow-right me-1"></i>' . esc_html__( 'Logout', 'product-stock-management' ) . '</a>';
			$html .= '</div></div></div></div>';
			return $html;
		}

		$failed = isset( $_GET['psm_login'] ) && 'failed' === sanitize_key( wp_unslash( $_GET['psm_login'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$error  = '' !== self::$login_error ? self::$login_error : ( $failed ? __( 'Invalid username or password.', 'product-stock-management' ) : '' );
		$user_filled = '' !== self::$login_error ? sanitize_user( wp_unslash( $_POST['log'] ?? '' ), true ) : '';
		if ( '' !== self::$login_error && isset( $_POST['redirect_to'] ) ) {
			$target = wp_unslash( $_POST['redirect_to'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$logo_id = class_exists( 'PSM_Settings' ) ? (int) PSM_Settings::get( 'shop_logo_id' ) : 0;
		$logo    = $logo_id ? wp_get_attachment_image( $logo_id, array( 96, 96 ), false, array( 'class' => 'psm-login-logo', 'alt' => $shop ) ) : '';
		$html    = '<div class="psm-app psm-login"><style>'
			. '.psm-login-card{max-width:400px;margin:2.5rem auto;background:#fff;border-radius:12px;box-shadow:0 12px 32px rgba(15,23,42,.10);padding:2.5rem 2.25rem;font-size:15px}'
			. '.psm-login-brand{text-align:center;margin-bottom:1.25rem}'
			. '.psm-login-logo{width:72px;height:72px;border-radius:50%;object-fit:cover;display:inline-block}'
			. '.psm-login-logo-fallback{width:72px;height:72px;border-radius:50%;background:#0f7f8b;color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:1.75rem;font-weight:700}'
			. '.psm-login-shop{margin-top:.75rem;font-weight:600;color:#1f2937;line-height:1.3}'
			. '.psm-login-title{font-size:1.6rem;font-weight:700;color:#111827;margin:0 0 1.25rem}'
			. '.psm-login-field{display:block;width:100%;border:0;border-bottom:1px solid #cfd8dc;border-radius:0;background:transparent;padding:.65rem 2px .5rem;font-size:15px;color:#111827;outline:none;box-shadow:none;margin-bottom:.35rem}'
			. '.psm-login-field::placeholder{color:#90a4ae;opacity:1}'
			. '.psm-login-field:focus{border-bottom-color:#0f7f8b;box-shadow:none}'
			. '.psm-login-row{display:flex;align-items:center;justify-content:space-between;margin:.5rem 0 1.5rem;font-size:.875rem;color:#374151}'
			. '.psm-login-row label{display:flex;align-items:center;gap:.45rem;margin:0;cursor:pointer}'
			. '.psm-login-row input[type=checkbox]{width:16px;height:16px;margin:0;accent-color:#0f7f8b;cursor:pointer}'
			. '.psm-login-forgot{color:#0f7f8b;font-weight:600;text-decoration:none}'
			. '.psm-login-forgot:hover,.psm-login-forgot:focus{color:#0b6169;text-decoration:underline}'
			. '.psm-login-submit{display:block;width:100%;background:#0f7f8b;color:#fff;border:0;border-radius:8px;padding:.8rem 1rem;font-size:1rem;font-weight:600;cursor:pointer}'
			. '.psm-login-submit:hover,.psm-login-submit:focus{background:#0c6a74;color:#fff}'
			. '.psm-login-error{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;border-radius:8px;padding:.6rem .75rem;font-size:.875rem;margin:0 0 1.25rem}'
			. '</style>';
		$html .= '<div class="psm-login-card">';
		$html .= '<div class="psm-login-brand">';
		if ( $logo ) {
			$html .= $logo;
		} else {
			$html .= '<span class="psm-login-logo-fallback">' . esc_html( mb_substr( $shop, 0, 1 ) !== '' ? mb_strtoupper( mb_substr( $shop, 0, 1 ) ) : 'S' ) . '</span>';
		}
		$html .= '<div class="psm-login-shop">' . esc_html( $shop ) . '</div>';
		$html .= '</div>';
		$html .= '<h1 class="psm-login-title">' . esc_html__( 'Log in', 'product-stock-management' ) . '</h1>';
		if ( '' !== $error ) {
			$html .= '<p class="psm-login-error">' . esc_html( $error ) . '</p>';
		}
		$html  .= '<form method="post" action="' . esc_url( $here ) . '">';
		$html  .= '<input type="hidden" name="psm_login" value="1">';
		$html  .= '<input type="hidden" name="redirect_to" value="' . esc_attr( $target ) . '">';
		$html  .= wp_nonce_field( 'psm_frontend_login', 'psm_login_nonce', true, false );
		$html  .= '<input type="text" class="psm-login-field" id="psm-login-user" name="log" value="' . esc_attr( $user_filled ) . '" placeholder="' . esc_attr__( 'Username or email', 'product-stock-management' ) . '" required autocomplete="username">';
		$html  .= '<input type="password" class="psm-login-field" id="psm-login-pass" name="pwd" placeholder="' . esc_attr__( 'Password', 'product-stock-management' ) . '" required autocomplete="current-password">';
		$html  .= '<div class="psm-login-row"><label for="psm-remember"><input type="checkbox" id="psm-remember" name="rememberme" value="1">' . esc_html__( 'Remember me', 'product-stock-management' ) . '</label>';
		if ( class_exists( 'PSM_Settings' ) ? (int) PSM_Settings::get( 'login_show_forgot', 1 ) : 1 ) {
			$html .= '<a class="psm-login-forgot" href="' . esc_url( wp_lostpassword_url( $here ) ) . '">' . esc_html__( 'Forgot?', 'product-stock-management' ) . '</a>';
		}
		$html  .= '</div>';
		$html  .= '<button type="submit" class="psm-login-submit">' . esc_html__( 'Log in', 'product-stock-management' ) . '</button>';
		$html  .= '</form></div></div>';
		return $html;
	}

	/** Where a front-end login should land: shortcode attribute → Shop Settings → the app page → home. */
	private static function login_target( string $attr = '' ): string {
		$to = '' !== $attr ? $attr : (string) PSM_Settings::get( 'frontend_login_redirect' );
		if ( '' === $to ) {
			$to = self::app_url();
		}
		return wp_validate_redirect( $to, home_url( '/' ) );
	}

	/** Where a logout should land: Shop Settings → the app page (may be empty; wp_logout_url then uses its default). */
	public static function logout_target(): string {
		$to = (string) PSM_Settings::get( 'frontend_logout_redirect' );
		if ( '' === $to ) {
			$to = self::$app_url ?: self::app_url();
		}
		return wp_validate_redirect( $to, '' );
	}

	private static function login_page_url( string $redirect ): string {
		$ids = get_posts( array(
			'post_type'      => 'page',
			's'              => '[' . self::HOOK_LOGIN . ']',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );
		if ( $ids ) {
			return add_query_arg( 'redirect_to', rawurlencode( $redirect ), get_permalink( (int) $ids[0] ) );
		}
		return wp_login_url( $redirect );
	}

	/** Processes the frontend login form (POST → sign on → redirect). */
	public static function handle_login(): void {
		if ( empty( $_POST['psm_login'] ) || is_admin() ) {
			return;
		}
		if ( ! check_admin_referer( 'psm_frontend_login', 'psm_login_nonce' ) ) {
			return;
		}
		$creds = array(
			'user_login'    => sanitize_user( wp_unslash( $_POST['log'] ?? '' ), true ),
			'user_password' => (string) ( $_POST['pwd'] ?? '' ),
			'remember'      => ! empty( $_POST['rememberme'] ),
		);
		$user     = wp_signon( $creds, '' );
		$redirect = isset( $_POST['redirect_to'] ) ? wp_unslash( $_POST['redirect_to'] ) : '';
		if ( is_wp_error( $user ) ) {
			self::$login_error = wp_strip_all_tags( trim( preg_replace( '/<a\s[^>]*>.*?<\/a>/i', '', $user->get_error_message() ) ) );
			return;
		}
		$to = $redirect ? wp_validate_redirect( $redirect, home_url( '/' ) ) : self::login_target();
		wp_safe_redirect( $to );
		exit;
	}

	/* ---------- assets ---------- */

	private static function ver( string $rel ): string {
		$file = PSM_PATH . $rel;
		return file_exists( $file ) ? (string) filemtime( $file ) : PSM_VERSION;
	}

	public static function enqueue(): void {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}
		$post = get_post();
		if ( ! $post instanceof WP_Post || ! has_shortcode( (string) $post->post_content, self::HOOK_APP ) ) {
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

		$base = self::app_url() ?: get_permalink( $post );
		wp_localize_script( 'psm-admin', 'PSM', array(
			'ajax_url'     => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( 'psm_ajax' ),
			'currency'     => PSM_Settings::get( 'currency_symbol' ),
			'products_url' => $base ? add_query_arg( self::PAGE_VAR, 'psm-products', $base ) : '',
			'users_url'    => $base ? add_query_arg( self::PAGE_VAR, 'psm-users', $base ) : '',
			'units'        => PSM_Helpers::units(),
		) );

		$slug = isset( $_GET[ self::PAGE_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ self::PAGE_VAR ] ) ) : 'psm-dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'psm-labels' === $slug ) {
			wp_enqueue_style( 'psm-labels', PSM_URL . 'assets/css/labels.css', array( 'psm-admin' ), self::ver( 'assets/css/labels.css' ) );
			wp_enqueue_script( 'psm-jsbarcode', $v . 'jsbarcode.min.js', array(), '3.11', true );
			wp_enqueue_script( 'psm-qrcode', $v . 'qrcode.js', array(), '3.11', true );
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

	/* ---------- admin URL rewriting ---------- */

	/**
	 * While a frontend request or a frontend-originated admin-post / admin-ajax
	 * request is being handled, links like admin.php?page=psm-products point at
	 * the frontend app instead of wp-admin.
	 */
	public static function maybe_rewrite_admin_urls(): void {
		if ( wp_doing_cron() ) {
			return;
		}
		$action = (string) ( $_REQUEST['action'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_post_handler = 'admin-post.php' === ( $GLOBALS['pagenow'] ?? '' );
		if ( '' === $action || 0 !== strpos( $action, 'psm_' ) || ( ! wp_doing_ajax() && ! $is_post_handler ) ) {
			return;
		}
		$referer = wp_get_raw_referer();
		if ( $referer && false !== strpos( $referer, '/wp-admin/' ) ) {
			return;
		}
		if ( ! self::app_url() ) {
			return;
		}
		add_filter( 'admin_url', array( __CLASS__, 'rewrite_admin_url' ), 10, 2 );
	}

	public static function rewrite_admin_url( string $url ): string {
		if ( false === strpos( $url, 'admin.php?page=psm-' ) ) {
			return $url;
		}
		$base = self::$app_url ?: self::app_url();
		if ( ! $base ) {
			return $url;
		}
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $vars );
		$page = (string) ( $vars['page'] ?? '' );
		unset( $vars['page'] );
		return add_query_arg( array_merge( array( self::PAGE_VAR => $page ), $vars ), $base );
	}
}
