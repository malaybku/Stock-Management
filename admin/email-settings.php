<?php
defined( 'ABSPATH' ) || exit;

global $wpdb;
$s    = PSM_Settings::all();
$f    = static fn( $k ) => esc_attr( (string) $s[ $k ] );
$logs = $wpdb->get_results( 'SELECT * FROM ' . PSM_Database::table( 'email_logs' ) . ' ORDER BY id DESC LIMIT 15' ); // phpcs:ignore WordPress.DB.PreparedSQL
?>
<div class="psm-notices"></div>
<div class="row g-3">
	<div class="col-12 col-lg-7">
		<form class="psm-settings-form card border-0 shadow-sm" data-group="email" novalidate>
			<div class="card-body">
				<h2 class="h6 mb-3"><i class="bi bi-envelope-at"></i> <?php esc_html_e( 'E-mail configuration', 'product-stock-management' ); ?></h2>
				<div class="row g-3">
					<div class="col-12"><label class="form-label"><?php esc_html_e( 'Shop e-mail address (receives reports and codes)', 'product-stock-management' ); ?></label><input type="email" class="form-control" name="shop_email" value="<?php echo $f( 'shop_email' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>"></div>
					<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'Sender name', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="email_sender_name" value="<?php echo $f( 'email_sender_name' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>"></div>
					<div class="col-12 col-md-6"><label class="form-label"><?php esc_html_e( 'Sender e-mail address', 'product-stock-management' ); ?></label><input type="email" class="form-control" name="email_sender_address" value="<?php echo $f( 'email_sender_address' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>"></div>
					<div class="col-12"><label class="form-label"><?php esc_html_e( 'E-mail subject (the shop name and date are added)', 'product-stock-management' ); ?></label><input type="text" class="form-control" name="email_subject" value="<?php echo $f( 'email_subject' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>"></div>
					<div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="mail-on" name="email_enabled" value="1" <?php checked( (int) $s['email_enabled'], 1 ); ?>><label class="form-check-label" for="mail-on"><?php esc_html_e( 'E-mail notifications enabled', 'product-stock-management' ); ?></label></div></div>
				</div>
				<hr>
				<h2 class="h6 mb-3"><i class="bi bi-alarm"></i> <?php esc_html_e( 'Daily automated report', 'product-stock-management' ); ?></h2>
				<div class="row g-3">
					<div class="col-12 col-md-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="daily-on" name="daily_report_enabled" value="1" <?php checked( (int) $s['daily_report_enabled'], 1 ); ?>><label class="form-check-label" for="daily-on"><?php esc_html_e( 'Send a daily report (PDF attached)', 'product-stock-management' ); ?></label></div></div>
					<div class="col-12 col-md-6"><label class="form-label"><?php echo esc_html( sprintf( __( 'Send at (%s time)', 'product-stock-management' ), wp_timezone_string() ) ); ?></label><input type="time" class="form-control" name="daily_report_time" value="<?php echo $f( 'daily_report_time' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>"></div>
				</div>
				<p class="small text-muted mt-3 mb-0"><i class="bi bi-shield-lock"></i> <?php esc_html_e( 'Mail is sent through WordPress wp_mail(). SMTP logins are managed by your mail plugin (for example WP Mail SMTP); this plugin never stores SMTP passwords.', 'product-stock-management' ); ?></p>
			</div>
			<div class="card-footer bg-transparent d-flex flex-wrap gap-2 justify-content-end">
				<button type="button" class="btn btn-outline-secondary psm-mail-test" data-action="psm_email_test"><i class="bi bi-send"></i> <?php esc_html_e( 'Send test e-mail', 'product-stock-management' ); ?></button>
				<button type="button" class="btn btn-outline-secondary psm-mail-test" data-action="psm_email_report_now"><i class="bi bi-file-earmark-pdf"></i> <?php esc_html_e( 'Send test report now', 'product-stock-management' ); ?></button>
				<button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> <?php esc_html_e( 'Save', 'product-stock-management' ); ?></button>
			</div>
		</form>
	</div>
	<div class="col-12 col-lg-5">
		<div class="card border-0 shadow-sm mb-3"><div class="card-body">
			<h2 class="h6 mb-3"><?php esc_html_e( 'Schedule status', 'product-stock-management' ); ?></h2>
			<dl class="row mb-0 small">
				<dt class="col-5"><?php esc_html_e( 'Next report', 'product-stock-management' ); ?></dt><dd class="col-7" id="psm-next-run"><?php echo esc_html( PSM_Cron::next_label() ); ?></dd>
				<dt class="col-5"><?php esc_html_e( 'Last sent', 'product-stock-management' ); ?></dt><dd class="col-7" id="psm-last-sent"><?php echo esc_html( PSM_Cron::last_label() ); ?></dd>
				<dt class="col-5"><?php esc_html_e( 'Timezone', 'product-stock-management' ); ?></dt><dd class="col-7"><?php echo esc_html( wp_timezone_string() ); ?></dd>
			</dl>
		</div></div>
		<div class="card border-0 shadow-sm"><div class="card-body">
			<h2 class="h6"><i class="bi bi-info-circle"></i> <?php esc_html_e( 'About WP-Cron', 'product-stock-management' ); ?></h2>
			<p class="small mb-2"><?php esc_html_e( 'WordPress runs scheduled jobs only when someone visits the site. On a quiet site the report may arrive late. If a run is late it still reports the day it was scheduled for, and it is never sent twice.', 'product-stock-management' ); ?></p>
			<p class="small mb-1"><?php esc_html_e( 'For exact timing, use a real server cron: add this line to wp-config.php, then create a cron job (every 5 minutes):', 'product-stock-management' ); ?></p>
			<pre class="small bg-light p-2 rounded mb-1"><code>define( 'DISABLE_WP_CRON', true );</code></pre>
			<pre class="small bg-light p-2 rounded mb-0" style="white-space:pre-wrap"><code>*/5 * * * * wget -q -O - <?php echo esc_html( site_url( 'wp-cron.php?doing_wp_cron' ) ); ?> &gt;/dev/null 2&gt;&amp;1</code></pre>
		</div></div>
	</div>
	<div class="col-12" id="psm-email-log">
		<div class="card border-0 shadow-sm"><div class="card-body">
			<h2 class="h6"><?php esc_html_e( 'Recent e-mail attempts', 'product-stock-management' ); ?></h2>
			<div class="table-responsive"><table class="table table-sm align-middle mb-0">
				<thead class="table-light"><tr><th><?php esc_html_e( 'Time', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'Type', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'To', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'Result', 'product-stock-management' ); ?></th><th><?php esc_html_e( 'Details', 'product-stock-management' ); ?></th></tr></thead>
				<tbody>
				<?php if ( ! $logs ) : ?><tr><td colspan="5" class="text-center text-muted py-3"><?php esc_html_e( 'Nothing sent yet.', 'product-stock-management' ); ?></td></tr><?php endif; ?>
				<?php foreach ( (array) $logs as $l ) : ?>
					<tr><td class="text-nowrap"><?php echo esc_html( PSM_Helpers::datetime( $l->created_at ) ); ?></td><td><?php echo esc_html( str_replace( '_', ' ', $l->email_type ) ); ?></td><td class="text-break"><?php echo esc_html( $l->recipient ); ?></td>
						<td><span class="badge text-bg-<?php echo 'sent' === $l->status ? 'success' : 'danger'; ?>"><?php echo esc_html( $l->status ); ?></span></td><td class="small text-break"><?php echo esc_html( (string) $l->message ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
		</div></div>
	</div>
</div>
