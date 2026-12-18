<?php
defined( 'ABSPATH' ) || exit;

/** In-plugin documentation. Static help text; the roles table is generated from the real capability lists. */
$sections = array(
	'overview'      => 'Plugin overview',
	'install'       => 'Installation',
	'activation'    => 'Plugin activation',
	'roles'         => 'Roles and permissions',
	'dashboard'     => 'Dashboard',
	'products'      => 'Product management',
	'entry'         => 'Stock entry',
	'release'       => 'Stock release',
	'bulk'          => 'Bulk operations',
	'reports'       => 'Reports and filters',
	'invoices'      => 'Invoice and receipt printing',
	'labels'        => 'Product label printing',
	'importexport'  => 'Import and export',
	'settings'      => 'Shop settings',
	'email'         => 'Email configuration',
	'daily'         => 'Daily automated reports',
	'reset'         => 'OTP reset process',
	'logs'          => 'User activity logs',
	'frontend'      => 'Frontend app (shortcodes)',
	'troubleshoot'  => 'Troubleshooting',
	'faq'           => 'Frequently asked questions',
);
$keeper  = PSM_Roles::keeper_caps();
$manager = PSM_Roles::manager_caps();
$admin  = array_merge( $keeper, PSM_Roles::admin_only_caps() );
$matrix = array(
	'View dashboard, products and stock'          => 'psm_view_dashboard',
	'Add and edit products'                       => 'psm_manage_products',
	'Delete products'                             => 'psm_delete_products',
	'Add users (Users menu)'                      => 'psm_manage_users',
	'Stock entry'                                 => 'psm_stock_entry',
	'Stock release / sales'                       => 'psm_stock_release',
	'Bulk operations'                             => 'psm_bulk_operations',
	'Reports'                                     => 'psm_view_reports',
	'Print invoices, receipts and labels'         => 'psm_print',
	'See other users\' transactions'              => 'psm_view_all_users',
	'Import and export data'                      => 'psm_import_export',
	'Shop and signature settings'                 => 'psm_manage_settings',
	'Email and daily report settings'             => 'psm_manage_email',
	'Reset inventory (with email OTP)'            => 'psm_reset_inventory',
	'Activity log'                                => 'psm_view_audit_log',
);
$tick = static fn( $on ) => $on ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<i class="bi bi-dash-circle text-muted"></i>';
?>
<div class="row g-3">
	<div class="col-12 col-lg-3">
		<div class="card border-0 shadow-sm position-sticky" style="top:48px">
			<div class="card-body">
				<input type="search" id="psmd-filter" class="form-control form-control-sm mb-2" placeholder="<?php esc_attr_e( 'Search the documentation…', 'product-stock-management' ); ?>">
				<div class="list-group list-group-flush small" id="psmd-toc">
					<?php $i = 0; foreach ( $sections as $id => $title ) : ++$i; ?>
						<a class="list-group-item list-group-item-action px-1 py-1 border-0" href="#psmd-<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $i . '. ' . $title ); ?></a>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
	</div>
	<div class="col-12 col-lg-9" id="psmd-body">

		<section class="card border-0 shadow-sm mb-3" id="psmd-overview"><div class="card-body">
			<h2 class="h5">1. Plugin overview</h2>
			<p>Product Stock Management System is a stand-alone inventory application inside the WordPress dashboard. It keeps a product catalogue, records every incoming and outgoing stock movement in a ledger, and produces dashboards, reports, invoices, labels and e-mailed daily summaries.</p>
			<p class="mb-0"><strong>The one rule to remember:</strong> <code>current stock = opening stock + stock entries − stock releases</code>. Stock is never typed in directly; it only changes through a stock entry, a stock release, or an audited reset. Every movement stores the previous stock, the new stock, the user and the time, and cannot be edited afterwards.</p>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-install"><div class="card-body">
			<h2 class="h5">2. Installation</h2>
			<ol class="mb-2">
				<li>Requirements: WordPress 6.5+, PHP 8.1+, MySQL 5.7+/MariaDB 10.3+ with InnoDB tables (the default).</li>
				<li>In <em>Plugins → Add New → Upload Plugin</em>, upload <code>product-stock-management.zip</code> and click <em>Install Now</em>. Or unzip it into <code>wp-content/plugins/</code>.</li>
				<li>Click <em>Activate</em>.</li>
			</ol>
			<p class="mb-0 small text-muted">The plugin includes everything it needs (Bootstrap, Chart.js, PDF and Excel libraries). It makes no calls to external services.</p>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-activation"><div class="card-body">
			<h2 class="h5">3. Plugin activation</h2>
			<p>On activation the plugin creates its database tables (products, categories, customers, suppliers, stock transactions, audit logs, email logs, OTP codes and import logs), registers the two roles, and stores default settings. Deactivating the plugin never deletes data. Deleting it keeps the data too, unless you switched on <em>Delete all plugin data when the plugin is deleted</em> in Shop Settings.</p>
			<p class="mb-0"><strong>First steps:</strong> open <em>Shop Settings</em> (name, logo, address, signature) → <em>Email Settings</em> (shop e-mail, send a test) → add products → create Shop Keeper users in <em>Users → Add New</em> with the role <em>Shop Keeper</em>.</p>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-roles"><div class="card-body">
			<h2 class="h5">4. Roles and permissions</h2>
			<p>Three plugin roles exist: <strong>Super Admin</strong> (full control, sees everything), <strong>Manager</strong> (access to every plugin menu, but sees only their own team) and <strong>Shop Keeper</strong> (day-to-day stock work). WordPress administrators also get full plugin access. Users with a plugin role see only this plugin in the WordPress menu; any other admin page redirects back here. Permissions are enforced on the server for every page, form and AJAX request, not just by hiding menus. A user's name is shown with their role everywhere, for example <em>Malay Karmakar (Shop Keeper)</em>.</p>
			<div class="table-responsive"><table class="table table-sm align-middle mb-2">
				<thead class="table-light"><tr><th>Ability</th><th class="text-center">Shop Keeper</th><th class="text-center">Manager</th><th class="text-center">Super Admin</th></tr></thead>
				<tbody>
				<?php foreach ( $matrix as $label => $cap ) : ?>
					<tr><td><?php echo esc_html( $label ); ?></td><td class="text-center"><?php echo $tick( isset( $keeper[ $cap ] ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td><td class="text-center"><?php echo $tick( isset( $manager[ $cap ] ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td><td class="text-center"><?php echo $tick( isset( $admin[ $cap ] ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
			<p class="small mb-1"><strong>Adding users.</strong> Open <em>Users</em> (list) or <em>Add User</em>. A Super Admin can add Managers and Shop Keepers; a Manager can add Shop Keepers only. Each user records who added them. A Manager's Users list shows only the users they added; the Super Admin sees everyone and who added each person. Users are <em>deactivated</em>, not deleted: they are logged out and cannot log in, and their stock history is kept.</p>
			<p class="small mb-1"><strong>Whose records you see.</strong> Shop Keepers see their own transactions. Managers see their own and their team's transactions, reports, printed documents, charts and activity. The Super Admin sees everything. Products, stock levels and the dashboard totals are shared by everyone.</p>
			<p class="small text-muted mb-0">Shop Keepers cannot open the user-wise or profit reports.</p>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-dashboard"><div class="card-body">
			<h2 class="h5">5. Dashboard</h2>
			<p>Ten cards: total products, available stock, total entries and releases (with counts), today's entry, release and sales, total sales, low-stock and out-of-stock products. <em>Sales</em> counts only releases of type <em>Sale</em>; damage and internal use are not revenue.</p>
			<p class="mb-0">Charts: daily entry vs release (14 days), weekly (8 weeks), monthly (12 months), monthly sales, product-wise stock distribution and, for the Super Admin, user-wise activity (30 days). Below them, the activity history table can be filtered by date, user, type and search text, and shows previous and updated stock for every movement.</p>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-products"><div class="card-body">
			<h2 class="h5">6. Product management</h2>
			<ul>
				<li><strong>Add / edit:</strong> name and SKU are required; SKUs must be unique (not case-sensitive). The SKU is <strong>generated for you</strong> (prefix + counter, for example <code>SKU-000042</code>) and you can type your own instead; the prefix is set in Shop Settings. Optional: barcode, category, unit, prices, minimum-stock alert, image, description, status.</li>
				<li><strong>Categories:</strong> use the <em>Categories</em> menu to add and rename categories (Shop Keepers can too); only the Super Admin can delete one, and its products are kept (they become uncategorised). To move a product to another category, edit the product and change its Category.</li>
				<li><strong>Opening stock</strong> can be set only when the product is created. It is saved as the first ledger row. Afterwards the stock changes only through entries and releases.</li>
				<li><strong>Average purchase price</strong> (product details page) = total cost of everything bought ÷ total quantity bought, weighted by quantity, counting stock entries and opening stock. Entries with no price are ignored. The latest purchase price is shown beneath it and is the price suggested on new stock entries.</li>
				<li><strong>Low stock</strong> means stock at or below the product's minimum alert level, or the general threshold in Shop Settings when no minimum is set.</li>
				<li><strong>Delete</strong> (Super Admin only) works only for products with no stock history. Otherwise set the product to <em>Inactive</em>: it disappears from stock forms but its history is kept.</li>
				<li>Search by name, SKU or barcode; filter by category, status or stock level; sort by name, SKU, stock, price or date.</li>
			</ul>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-entry"><div class="card-body">
			<h2 class="h5">7. Stock entry</h2>
			<ol>
				<li>Pick the date (not in the future), optional supplier and challan/reference number.</li>
				<li>In each row start typing a product name, SKU or scan a barcode, then choose it from the list. The current stock and purchase price are shown. Use the arrow keys and Enter if you prefer the keyboard.</li>
				<li>Enter the quantity (and change the purchase price if needed). Add rows for more products.</li>
				<li>Click <em>Save stock entry</em>. All rows are saved together or not at all.</li>
			</ol>
			<p class="mb-0">After saving you can print an entry receipt. The product's purchase price is updated to the price you entered. Clicking Save twice cannot create duplicates.</p>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-release"><div class="card-body">
			<h2 class="h5">8. Stock release</h2>
			<p>Same layout as stock entry, plus customer name and contact (optional), release type (Sale, Internal use, Damage, Other) and payment method. <strong>Total = quantity × selling price</strong>, per row and for the whole invoice. One invoice number is created per submission.</p>
			<p class="mb-0"><strong>Stock can never go negative.</strong> A release larger than the available stock is refused with a message naming the row; if any row is refused, nothing in that submission is saved. Rows that exceed the available stock are highlighted in red while you type.</p>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-bulk"><div class="card-body">
			<h2 class="h5">9. Bulk operations</h2>
			<ul class="mb-0">
				<li><strong>Bulk product add:</strong> a spreadsheet-style grid (up to 300 rows). Valid rows are saved together; rows with problems (missing name, duplicate SKU, bad number) stay on screen with the reason.</li>
				<li><strong>Bulk stock entry / release:</strong> the normal form plus <em>Pick multiple products</em>, which lets you tick many products at once. These are all-or-nothing: if one line fails, nothing is saved.</li>
			</ul>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-reports"><div class="card-body">
			<h2 class="h5">10. Reports and filters</h2>
			<p>Daily stock entry, daily stock release, daily sales, weekly, monthly and yearly stock, product-wise stock, low stock, out of stock, user-wise activity, purchase, sales, stock movement and profit summary. Filters: start and end date, product, category, user, transaction type, customer and supplier (only the filters that make sense for the chosen report are shown).</p>
			<p class="mb-0">Every report can be viewed, printed (A4, with shop header and signature area) and exported to CSV, Excel and PDF. The <em>profit</em> report uses the average purchase cost from your stock entries and leaves out products with no purchase or selling price. PDF exports show the first 3,000 rows; CSV and Excel contain everything.</p>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-invoices"><div class="card-body">
			<h2 class="h5">11. Invoice and receipt printing</h2>
			<p>After a stock entry or release, use the print buttons on the confirmation screen, or the <i class="bi bi-receipt"></i> / <i class="bi bi-printer"></i> buttons in the history tables. Documents: sales invoice, stock entry receipt, stock release receipt. Each opens in a new tab with a <em>Print</em> button and a switch between <strong>A4</strong> and <strong>80&nbsp;mm thermal</strong> layouts. They include the shop logo, address, GST number, signature and print time. A default tax percentage (Shop Settings) adds a tax line to invoices.</p>
			<p class="mb-0 small text-muted">Tip: in the browser print dialog turn off "Headers and footers".</p>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-labels"><div class="card-body">
			<h2 class="h5">12. Product label printing</h2>
			<p>Open <em>Labels</em>, search and add products, set the number of copies, choose a label size (roll labels, common A4 sheet layouts, or custom dimensions and margins) and what to show (logo, name, price, unit, SKU) and the code: <strong>Code 128 barcode</strong> or <strong>QR code</strong>. The code uses the product's barcode, or its SKU when none is set. Click <em>Print labels</em>; in the print dialog set margins to <em>None</em> and scale to <em>100%</em>.</p>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-importexport"><div class="card-body">
			<h2 class="h5">13. Import and export (Super Admin)</h2>
			<p><strong>Export</strong> products, inventory, stock entries, releases, sales, user activities or the complete transaction history as CSV, Excel or PDF, optionally for a date range.</p>
			<p><strong>Import</strong> CSV or Excel (.xlsx, up to 10&nbsp;MB / 20,000 rows) in four steps: upload → match columns → validate (nothing is written yet) → import with a progress bar. Download a sample template first.</p>
			<ul class="mb-2">
				<li><strong>Products:</strong> Name and SKU required; barcode, category, unit, prices, opening stock (for new products only), minimum stock, description, status. For SKUs that already exist choose <em>skip</em> or <em>update details</em>; stock is never changed by this import.</li>
				<li><strong>Opening stock:</strong> SKU and quantity, only for products that have no stock history yet.</li>
				<li><strong>Stock entries:</strong> SKU and quantity required; purchase price, date, supplier, reference optional.</li>
			</ul>
			<p class="mb-0">Rows with errors are skipped and listed with the reason; everything is recorded in the <em>Import history</em> tab. Import in 200-row chunks is safe to retry.</p>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-settings"><div class="card-body">
			<h2 class="h5">14. Shop settings (Super Admin)</h2>
			<p class="mb-0">Shop name, logo, address, phone numbers, e-mail, website and GST number appear on every printed document and report. The authorized signature (image, name, designation) can be switched on or off. General settings: currency symbol and code, date and time format, default unit, SKU, invoice and transaction ID prefixes, low-stock threshold, default tax %, records per page and the "delete data on uninstall" option.</p>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-email"><div class="card-body">
			<h2 class="h5">15. Email configuration (Super Admin)</h2>
			<p>Set the <strong>shop e-mail</strong> (receives daily reports and reset codes), sender name and address, subject, and switch notifications on. Use <em>Send test e-mail</em> to check delivery. Mail is sent through WordPress (<code>wp_mail()</code>), so for reliable delivery use an SMTP plugin such as WP Mail SMTP. SMTP passwords belong to that plugin; this plugin never stores them. Every attempt and its result is listed under <em>Recent e-mail attempts</em>.</p>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-daily"><div class="card-body">
			<h2 class="h5">16. Daily automated reports</h2>
			<p>Switch on <em>Send a daily report</em> and choose the time (in your WordPress timezone). Each day the shop e-mail receives the shop name and date, total products, today's entry, release and sales, total transactions, low and out-of-stock counts and user-wise entry and release summaries, with a PDF attached. <em>Send test report now</em> sends today's report immediately.</p>
			<p class="mb-0"><strong>About WP-Cron:</strong> WordPress runs scheduled jobs when someone visits the site, so on a quiet site the report can be late. A late report still covers the day it was scheduled for and is never sent twice; failed sends retry twice, 15 minutes apart. For exact timing add <code>define( 'DISABLE_WP_CRON', true );</code> to wp-config.php and create a server cron job that opens <code>wp-cron.php</code> every 5 minutes (the exact command is shown on the Email Settings page).</p>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-reset"><div class="card-body">
			<h2 class="h5">17. OTP reset process (Super Admin)</h2>
			<ol>
				<li>Choose the operation: stock quantities to zero; delete entry history; delete release history; delete sales records; or everything.</li>
				<li>Read the warning, export a backup, tick the box and type <code>RESET</code>.</li>
				<li>A 6-digit code is e-mailed to the shop address. It is valid for 5 minutes, works once, only for the operation you chose, and allows 5 attempts. A new code cancels the old one (resend available after 60 seconds).</li>
				<li>Enter the code and confirm. The reset runs as a single transaction: if anything fails, nothing changes.</li>
			</ol>
			<p class="mb-0">Resets that delete history keep stock levels correct by adding a "balance carried forward" adjustment per product. Settings, users and the activity log are never reset. Every request, refusal and completed reset is logged.</p>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-logs"><div class="card-body">
			<h2 class="h5">18. User activity logs (Super Admin)</h2>
			<p class="mb-0">Logins, product changes, stock entries and releases, bulk operations, imports, exports, settings changes, reports sent and resets are recorded with the user, date and time. The log is read-only: nobody can edit or delete entries. IP addresses are shown only as the network part (for example 192.168.1.x). Filter by user, activity, dates or text.</p>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-frontend"><div class="card-body">
			<h2 class="h5">19. Frontend app (shortcodes)</h2>
			<p>The whole plugin can run on the site's front end, so staff never need wp-admin access. Create a normal WordPress page (for example <em>Stock</em>) containing the <code>[psm_frontend]</code> shortcode and publish it: the page shows the same screens as the dashboard inside your theme, with the plugin's topbar, role-based sidebar and a <strong>Logout</strong> button.</p>
			<dl>
				<dt><code>[psm_frontend]</code></dt><dd>The full application. Visitors who are not logged in see a login prompt instead. Every signed-in user sees only the menu items their role allows — the same capability checks as in wp-admin run on the server, so nothing can be opened from the front end that the role could not open in the dashboard. Links inside the pages stay on the front end, and add-on pages (such as the Data Backup add-on's <em>Backup &amp; Restore</em>) appear in the same menu.</dd>
				<dt><code>[psm_login]</code></dt><dd>A login/logout card for a second page (for example <em>Stock Login</em>): visitors get a clean minimal login form with the shop logo and shop title from <em>Shop Settings</em> at the top, underline-style inputs, "Remember me" with a "Forgot?" link and a full-width button; whether the "Forgot?" link appears is set by the <em>Show the "Forgot?" link on the front-end login form</em> switch under <em>Shop Settings → Frontend app</em>; signed-in users get a "You are logged in" card with <strong>Logout</strong> and a button that opens the <code>[psm_frontend]</code> page. Optional attributes: <code>[psm_login redirect="/stock"]</code> sends users to that address after logging in, <code>[psm_login logout_redirect="/"]</code> sets the address after logging out. The same destinations can be set once for the whole site under <em>Shop Settings → Frontend app</em> ("After login redirect URL" and "After logout redirect URL"); the shortcode attributes override them.</dd>
				<dt>Tips</dt><dd>Use each shortcode on its own page. After renaming or moving the app page, menus pick up the new address automatically within a few minutes.</dd>
			</dl>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-troubleshoot"><div class="card-body">
			<h2 class="h5">20. Troubleshooting</h2>
			<dl class="mb-0">
				<dt>A print button says "The link you followed has expired"</dt><dd>Your login session or page is older than WordPress's security window (about 12 hours). Refresh the page and print again. Updated plugin files fix a bug where the button on the "saved" screen lost its security token.</dd>
				<dt>The product list in stock entry/release is empty</dt><dd>Only <em>active</em> products appear. Check the product's status, and that you typed at least part of the name or SKU. Clear the box to see the first products.</dd>
				<dt>"The server returned an unexpected response"</dt><dd>Open the <em>Technical details</em> under the message. A PHP error or a security plugin blocking <code>admin-ajax.php</code> is the usual cause.</dd>
				<dt>"Only X available"</dt><dd>You tried to release more than the stock in hand. Record a stock entry first if goods arrived.</dd>
				<dt>The layout looks old or broken after an update</dt><dd>Hard-refresh the page (Ctrl/Cmd + Shift + R). Updated files normally load automatically.</dd>
				<dt>No e-mails arrive</dt><dd>Use <em>Send test e-mail</em> and read the result in <em>Recent e-mail attempts</em>. Install and configure an SMTP plugin; check spam folders.</dd>
				<dt>The daily report is late or missing</dt><dd>See "About WP-Cron" above; confirm the report is switched on and notifications are enabled.</dd>
				<dt>Import says "No product with SKU"</dt><dd>Stock-entry and opening-stock imports need the products to exist first. Import products first.</dd>
				<dt>PDF export fails on a very large report</dt><dd>Use CSV or Excel, or narrow the date range. PDF export needs enough PHP memory.</dd>
				<dt>I deleted the plugin and lost data</dt><dd>Data is kept unless "Delete all plugin data when the plugin is deleted" was switched on.</dd>
			</dl>
		</div></section>

		<section class="card border-0 shadow-sm mb-3" id="psmd-faq"><div class="card-body">
			<h2 class="h5">21. Frequently asked questions</h2>
			<dl class="mb-0">
				<dt>Can I correct a wrong stock entry?</dt><dd>History is never edited. Record the opposite movement (for example a release of type <em>Other</em> with a note) so the audit trail stays intact.</dd>
				<dt>Why can't I edit a product's stock?</dt><dd>So that stock always equals the ledger. Use stock entry or release.</dd>
				<dt>Why can't I delete a product?</dt><dd>Only the Super Admin can, and only if it never had stock movements. Otherwise set it to Inactive.</dd>
				<dt>Do damage or internal-use releases count as sales?</dt><dd>No. They reduce stock but are excluded from sales totals and profit.</dd>
				<dt>Can Shop Keepers see each other's work?</dt><dd>No, they see their own transactions only. A Manager sees their own team's; the Super Admin sees everyone's.</dd>
				<dt>Can a Manager reset the inventory or change settings?</dt><dd>Yes: a Manager can open every plugin menu. Only the Super Admin can see other managers' teams.</dd>
				<dt>How do I give a Shop Keeper to a different Manager?</dt><dd>Each user stays with the person who added them. Add the user again under the right Manager and deactivate the old account.</dd>
				<dt>Which currency is used?</dt><dd>₹ (INR) by default; change it in Shop Settings.</dd>
				<dt>Does the plugin work with multisite?</dt><dd>It is designed for single-site installs.</dd>
				<dt>Where is my data stored?</dt><dd>In custom tables in your own WordPress database (prefix <code>psm_</code>). Nothing is sent to outside services.</dd>
			</dl>
		</div></section>
	</div>
</div>
