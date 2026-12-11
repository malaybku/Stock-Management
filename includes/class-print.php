<?php
defined( 'ABSPATH' ) || exit;

/** Printable documents: sales invoice, stock entry receipt, stock release receipt (A4 or 80mm thermal). */
class PSM_Print {

	const DOCS = array(
		'invoice' => array( 'invoice.php', 'release', 'invoice_no' ),
		'release' => array( 'stock-release-receipt.php', 'release', 'batch_id' ),
		'entry'   => array( 'stock-entry-receipt.php', 'entry', 'batch_id' ),
	);

	public static function hooks(): void {
		add_action( 'admin_post_psm_print', array( __CLASS__, 'render' ) );
	}

	public static function url( string $doc, string $ref, string $paper = 'a4' ): string {
		return PSM_Helpers::nonce_url(
			add_query_arg( array( 'action' => 'psm_print', 'doc' => $doc, 'ref' => $ref, 'paper' => $paper ), admin_url( 'admin-post.php' ) ),
			'psm_print'
		);
	}

	/** Buttons offered right after a successful save. @return array<int,array{0:string,1:string}> */
	public static function links( string $type, array $result ): array {
		if ( ! current_user_can( 'psm_print' ) ) {
			return array();
		}
		if ( 'release' === $type ) {
			return array(
				array( __( 'Print invoice (A4)', 'product-stock-management' ), self::url( 'invoice', (string) $result['invoice_no'], 'a4' ) ),
				array( __( 'Print invoice (thermal)', 'product-stock-management' ), self::url( 'invoice', (string) $result['invoice_no'], 'thermal' ) ),
				array( __( 'Release receipt', 'product-stock-management' ), self::url( 'release', (string) $result['batch_id'], 'a4' ) ),
			);
		}
		return array( array( __( 'Print entry receipt', 'product-stock-management' ), self::url( 'entry', (string) $result['batch_id'], 'a4' ) ) );
	}

	/** Shop details used on every document. */
	public static function shop(): array {
		$s = PSM_Settings::all();
		return array(
			'name'      => (string) $s['shop_name'],
			'address'   => trim( implode( ', ', array_filter( array( $s['shop_address'], $s['shop_city'], $s['shop_state'], $s['shop_pin'] ) ) ) ),
			'phones'    => trim( implode( ' / ', array_filter( array( $s['shop_phone'], $s['shop_phone_alt'] ) ) ) ),
			'email'     => (string) $s['shop_email'],
			'website'   => (string) $s['shop_website'],
			'gst'       => (string) $s['shop_gst'],
			'logo'      => $s['shop_logo_id'] ? (string) wp_get_attachment_image_url( (int) $s['shop_logo_id'], 'medium' ) : '',
			'sig'       => ( $s['signature_enabled'] && $s['signature_id'] ) ? (string) wp_get_attachment_image_url( (int) $s['signature_id'], 'medium' ) : '',
			'sig_on'    => (bool) $s['signature_enabled'],
			'sig_name'  => (string) $s['signature_name'],
			'sig_title' => (string) $s['signature_designation'],
			'tax'       => (float) $s['default_tax_percent'],
		);
	}

	/** @return array<int,object> ledger rows of one document; empty if missing or not permitted. */
	private static function lines( string $doc, string $ref ): array {
		global $wpdb;
		if ( ! isset( self::DOCS[ $doc ] ) || '' === $ref ) {
			return array();
		}
		list( , $type, $col ) = self::DOCS[ $doc ];
		$t      = PSM_Database::table( 'stock_transactions' );
		$p      = PSM_Database::table( 'products' );
		$params = array( $type, $ref );
		$own    = '';
		$scoped = array();
		$clause = PSM_Permissions::scope_clause( 't.user_id', $scoped ); // own documents (+ the team's for a Manager)
		if ( '' !== $clause ) {
			$own    = ' AND ' . $clause;
			$params = array_merge( $params, $scoped );
		}
		$col = 'invoice_no' === $col ? 'invoice_no' : 'batch_id'; // whitelist
		$sql = "SELECT t.*, p.name AS product_name, p.sku AS product_sku, p.unit AS product_unit,
				c.name AS customer_name, c.phone AS customer_phone, s.name AS supplier_name, u.display_name AS user_name, t.user_id
			FROM $t t JOIN $p p ON p.id = t.product_id
			LEFT JOIN " . PSM_Database::table( 'customers' ) . ' c ON c.id = t.customer_id
			LEFT JOIN ' . PSM_Database::table( 'suppliers' ) . " s ON s.id = t.supplier_id
			LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id
			WHERE t.type = %s AND t.$col = %s$own ORDER BY t.id ASC"; // phpcs:ignore WordPress.DB.PreparedSQL
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function render(): void {
		PSM_Permissions::require_cap( 'psm_print' );
		check_admin_referer( 'psm_print' );

		$doc   = isset( $_GET['doc'] ) ? sanitize_key( wp_unslash( $_GET['doc'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$ref   = isset( $_GET['ref'] ) ? sanitize_text_field( wp_unslash( $_GET['ref'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$paper = ( isset( $_GET['paper'] ) && 'thermal' === $_GET['paper'] ) ? 'thermal' : 'a4'; // phpcs:ignore WordPress.Security.NonceVerification

		$lines = self::lines( $doc, $ref );
		if ( ! $lines ) {
			wp_die( esc_html__( 'Document not found, or it belongs to another user.', 'product-stock-management' ), '', array( 'response' => 404 ) );
		}
		$shop  = self::shop();
		$first = $lines[0];
		$total = 0.0;
		foreach ( $lines as $l ) {
			$total += (float) $l->total_amount;
		}
		$total = round( $total, 2 );

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		include PSM_PATH . 'templates/' . self::DOCS[ $doc ][0];
		exit;
	}

	/* ---------- Shared template pieces ---------- */

	public static function open( string $title, string $paper, string $doc, string $ref ): void {
		$ver   = (string) filemtime( PSM_PATH . 'assets/css/print-doc.css' );
		$other = 'thermal' === $paper ? 'a4' : 'thermal';
		?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo esc_html( $title ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( PSM_URL . 'assets/css/print-doc.css?ver=' . $ver ); ?>">
<style><?php echo 'thermal' === $paper ? '@page{size:80mm auto;margin:2mm}' : '@page{size:A4;margin:10mm}'; ?></style></head>
<body class="paper-<?php echo esc_attr( $paper ); ?>">
<div class="toolbar noprint">
	<button type="button" onclick="window.print()"><?php esc_html_e( 'Print', 'product-stock-management' ); ?></button>
	<a href="<?php echo esc_url( self::url( $doc, $ref, $other ) ); ?>"><?php echo 'thermal' === $paper ? esc_html__( 'Switch to A4', 'product-stock-management' ) : esc_html__( 'Switch to thermal (80mm)', 'product-stock-management' ); ?></a>
	<button type="button" onclick="window.close()"><?php esc_html_e( 'Close', 'product-stock-management' ); ?></button>
</div>
<div class="sheet">
		<?php
	}

	public static function close(): void {
		echo '</div></body></html>';
	}

	public static function header( array $shop, string $title ): void {
		?>
<header class="doc-head">
	<?php if ( $shop['logo'] ) : ?><img class="logo" src="<?php echo esc_url( $shop['logo'] ); ?>" alt=""><?php endif; ?>
	<div class="shop">
		<div class="shop-name"><?php echo esc_html( $shop['name'] ); ?></div>
		<?php if ( $shop['address'] ) : ?><div><?php echo esc_html( $shop['address'] ); ?></div><?php endif; ?>
		<?php
		$bits = array_filter( array( $shop['phones'], $shop['email'], $shop['website'] ) );
		if ( $bits ) :
			?>
			<div><?php echo esc_html( implode( ' | ', $bits ) ); ?></div><?php endif; ?>
		<?php if ( $shop['gst'] ) : ?><div>GSTIN: <?php echo esc_html( $shop['gst'] ); ?></div><?php endif; ?>
	</div>
	<h1 class="doc-title"><?php echo esc_html( $title ); ?></h1>
</header>
		<?php
	}

	public static function footer( array $shop, string $role_label, string $by ): void {
		?>
<footer class="doc-foot">
	<div class="sign-row">
		<div class="sign"><div class="sign-space"></div><div class="sign-line"><?php echo esc_html( $role_label . ': ' . $by ); ?></div></div>
		<?php if ( $shop['sig_on'] ) : ?>
			<div class="sign">
				<div class="sign-space"><?php if ( $shop['sig'] ) : ?><img src="<?php echo esc_url( $shop['sig'] ); ?>" alt=""><?php endif; ?></div>
				<div class="sign-line"><?php echo esc_html( $shop['sig_name'] ?: __( 'Authorized signature', 'product-stock-management' ) ); ?><?php echo $shop['sig_title'] ? ' — ' . esc_html( $shop['sig_title'] ) : ''; ?></div>
			</div>
		<?php endif; ?>
	</div>
	<div class="printed"><?php echo esc_html( sprintf( __( 'Printed %s', 'product-stock-management' ), PSM_Helpers::datetime( current_time( 'mysql' ) ) ) ); ?></div>
</footer>
		<?php
	}
}
