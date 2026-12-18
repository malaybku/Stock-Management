# Product Stock Management System

A complete inventory plugin for WordPress: products, a tamper-proof stock ledger, stock entry and release (sales), bulk operations, dashboard with charts, 14 reports, invoices / receipts / labels, CSV-Excel-PDF import and export, daily e-mailed PDF reports and an OTP-protected inventory reset. Built around three roles: **Super Admin**, **Manager** and **Shop Keeper**.

- **Version:** 1.3.0 · **Author:** Malay Karmakar · **Text domain / slug:** `product-stock-management`
- **Requires:** WordPress 6.5+, PHP 8.1+, MySQL 5.7+ / MariaDB 10.3+ (InnoDB)

## Installation
1. Upload `product-stock-management.zip` in *Plugins → Add New → Upload Plugin* (or unzip into `wp-content/plugins/`), then **Activate**.
2. Open **Stock Management → Shop Settings**: shop name, logo, address, GST number, signature.
3. Open **Email Settings**: shop e-mail, **Send test e-mail**, then switch on the daily report if wanted.
4. Add products (or use **Import / Export**). Create users with the role **Shop Keeper** (Users → Add New).

Activation creates 9 tables (`{prefix}psm_*`), two roles and default settings. Deactivation deletes nothing. Uninstall keeps all data unless *Delete all plugin data when the plugin is deleted* is switched on in Shop Settings.

## Features
| Area | What it does |
|---|---|
| Products | Add/edit/view/search/filter/sort, unique SKU (auto-generated, editable), barcode, category, unit, prices, opening stock, min-stock alert, image, active/inactive. Delete (Super Admin) only when a product has no stock history. |
| Categories | Add, rename, delete (Super Admin); products keep working when a category is deleted. |
| Stock entry | Single / multiple / bulk, live product search with stock, supplier + challan, back-dating, receipt print. |
| Stock release | Sale / internal use / damage / other, customer, payment method, auto invoice number, total = qty × price, never negative stock, invoice + receipt print (A4 and 80 mm thermal). |
| Bulk | Spreadsheet-style product add (300 rows), multi-pick bulk entry/release (all-or-nothing). |
| Dashboard | 10 KPI cards, 6 Chart.js graphs, filterable daily activity history. |
| Reports | 14 reports, filters (dates, product, category, user, type, customer, supplier), print, CSV, Excel, PDF. |
| Labels | Code 128 / QR, roll or A4-sheet layouts, custom size, copies. |
| Import / export | CSV import wizard (map → validate → chunked import → history) for **products, product categories, opening stock, stock entries, stock releases and shop settings** — all in one plain CSV format (Excel files are accepted too). Export of every dataset — products, categories, inventory, entries, releases, sales, shop settings, activity log, full history — as **CSV** (plus Excel and PDF where useful). Exported CSVs import straight back: title and totals rows are skipped automatically. |
| E-mail | `wp_mail()`; test button; delivery log; daily PDF report on WP-Cron (site timezone, no duplicates, retries). |
| Reset | 5 operations, each needs capability + nonce + typed `RESET` + e-mailed one-time code; single DB transaction; audited. |
| Audit log | Append-only; every important action; IP shown masked. |
| UI | Bootstrap 5.3 (scoped, bundled), responsive from phones up, full-width layout. |
| Frontend app | The whole plugin runs on the site's front end too: a `[psm_frontend]` page shows the same screens inside the theme with a role-based menu, and `[psm_login]` gives shop users a login form and logout — no wp-admin access needed. |

## Roles
| | Shop Keeper | Manager | Super Admin |
|---|:--:|:--:|:--:|
| Dashboard, products (add/edit), stock entry/release, bulk, reports, printing, labels, categories | ✔ | ✔ | ✔ |
| Delete products, import/export, shop + e-mail settings, reset inventory, activity log | ✘ | ✔ | ✔ |
| Users menu: add / edit / deactivate users | ✘ | Shop Keepers only | Managers + Shop Keepers |
| Whose transactions, reports and activity they see | own | own + the users they added | everyone |

Every plugin role sees only this plugin in wp-admin; WordPress administrators receive all capabilities. A user's name is shown with their role everywhere ("Malay Karmakar (Shop Keeper)"). Each user remembers who added them; a Manager's Users list shows only their own team. Users are deactivated, never deleted, so stock history stays intact. Every page, form and AJAX request checks capabilities, nonces and the team scope on the server.

## How stock stays correct
`current stock = opening + entries − releases`, kept by an append-only ledger (`psm_stock_transactions`). Every entry/release goes through one function that, inside one DB transaction: locks the product rows (`SELECT … FOR UPDATE`), refuses negative stock, ignores a repeated form submission (per-form token), and writes previous/updated stock, user and time. Product stock fields are never edited directly. Resets that delete history add a signed "balance carried forward" adjustment so the formula still holds.

## Frontend usage (shortcodes)

Shop staff can work entirely on the front end:

1. Create a normal WordPress page (e.g. *Stock*) containing `[psm_frontend]` and another (e.g. *Stock Login*) containing `[psm_login]`. Both are restricted to logged-in plugin users by capability — a visitor only sees the login prompt.
2. The app page renders the familiar sidebar menu (Dashboard, Products, Stock Entry/Release, Reports, …) filtered by the visitor's role, inside a topbar showing the shop name and a **Logout** button. Add-on pages (such as the Data Backup add-on's *Backup & Restore*) appear here automatically.
3. `[psm_login]` shows a login form for visitors and a "You are logged in" card with **Logout** (plus *Open Stock Management* when the app page exists) for signed-in users. Optional attribute: `[psm_login redirect="/stock"]`.
4. Every link the screens generate is rewritten to the app page, so forms and pagination stay on the front end; admin-post and admin-ajax submissions coming from the app are recognized by their referer.

## Technical notes
- Custom tables via `dbDelta()`: products, categories, customers, suppliers, stock_transactions, audit_logs, email_logs, otp_verifications, import_logs.
- Security: nonces, capability checks, prepared statements, output escaping, upload validation (extension + signature, size and row limits, private temp folder), CSV/Excel formula-injection guard on exports, OTP stored as a hash only.
- Asset URLs are versioned by file modification time (no stale browser cache).
- Folder layout: `includes/` (classes), `admin/` (screens + `partials/`), `templates/` (printable documents), `assets/` (css, js, vendor), `includes/vendor/` (TCPDF, SimpleXLSX).

## Bundled libraries
Bootstrap 5.3 & Bootstrap Icons (MIT) · Chart.js 4.4 (MIT) · TCPDF 6.7 (LGPL-3.0) · SimpleXLSX / SimpleXLSXGen (MIT) · JsBarcode (MIT) · qrcode-generator (MIT).

## Testing
`psm-tests.zip` holds 8 suites (408 checks) that run the plugin's real PHP against a SQLite stand-in for the database: ledger, OTP + reset, permissions (every handler × every role), end-to-end flows, import/export, parsing, reports + e-mail + cron, settings. See its README. SQLite is not MySQL, so also test once on a staging site.

## Known limits
- Single-site installs (not tested on multisite). Strings are translation-ready but no `.pot` file is shipped yet.
- PDF exports show the first 3,000 rows (CSV/Excel have everything). Import limit: 10 MB / 20,000 rows per file.
- Tax is a single default percentage added on invoices; it is not stored per line.
- Scheduled reports rely on WP-Cron (see Email Settings for the real-cron setup).

## Changelog
**1.4.10**
- **Dashboard clean-ups:** the filter form is gone from the dashboard's "Daily activity history" card (filters live on the dedicated Daily activity history page), the dashboard footer now shows the software version, and the "Visit plugin site" link on the Plugins screen now points to https://malayphotography.in/.

**1.4.9**
- **New "Daily activity history" page:** a dedicated page (wp-admin menu + front-end app menu) that shows the full activity history with the filter options (search, from/to dates, type, user) and **AJAX pagination** — changing pages no longer reloads the site. The dashboard card now shows the latest transactions without a pager and gets a **"View all history"** button that opens the new page (menu location: *Daily activity history*, front-end URL `stock/?psm_page=psm-history`). Stock-entry and stock-release pages keep their existing pagination.

**1.4.8**
- **Login errors stay on the form:** a wrong username or password no longer redirects to another page. The error message (for example *"The password you entered for the username … is incorrect"*) appears inside the login card, the typed username is kept filled in, and the user can retry immediately.

**1.4.7**
- New switch under **Shop Settings → Frontend app**: *Show the "Forgot?" link on the front-end login form*. When on (default), the `[psm_login]` form shows the "Forgot?" link next to "Remember me"; when off, the link is hidden. wp-admin login is unaffected.

**1.4.6**
- **Front-end app fixes:** the Reports filter form, the Products and Activity Logs filter forms and the "Daily activity history" filter form now submit with the front-end page variable (`psm_page`), so a report search keeps you on the Reports page (`stock/?psm_page=psm-reports&report=…`) instead of falling back to the dashboard. The history **Reset** button now links back to the front-end app page instead of wp-admin, and history pagination keeps its front-end context. wp-admin behaviour is unchanged.

**1.4.5**
- **Dashboard spacing/alignment fix:** WordPress 7.x ships its own `.card` style in wp-admin (`margin-top: 20px`, extra padding, `max-width` caps), which leaked into every plugin card. Cards sat 20px low inside their columns with double padding, the gap before "Daily activity history" was double the other gaps, and card widths were capped. The plugin now neutralises the collided properties inside its UI, so all dashboard cards align with their columns and every section gap is an even 16px — in wp-admin and the front-end app.

**1.4.4**
- **Dashboard fix:** the chart panels ("Monthly sales overview", "User-wise entry and release", etc.) no longer overlap the "Daily activity history" section in wp-admin. The chart wrapper now has a fixed height (280px, 240px on small phones) in both wp-admin and the front-end app, so Chart.js canvases can no longer grow over the sections below.

**1.4.3**
- **Reports print fix, part 2:** a pure-CSS fallback now hides *everything* except the report card at print time — the page title row (with user name and Logout), the Print/CSV/Excel/PDF buttons and all wp-admin/theme chrome can no longer appear in the printout even if the print script did not run (cached script, JavaScript off, or a browser that skips `beforeprint`).

**1.4.2**
- **Reports: printing now outputs only the report itself** (shop header, title, table and signatures) — not the whole page. The report card is isolated into a dedicated print root at print time, so wp-admin chrome, theme wrappers and the filter/export buttons can never appear in the printout, in both wp-admin and the front-end app.

**1.4.1**
- The `[psm_login]` form is redesigned to a clean minimal card: the **shop logo** from Shop Settings (with an initial-letter fallback) and the **shop title** at the top, a bold "Log in" heading, underline-style inputs, "Remember me" with a "Forgot?" link and a full-width teal button. The card is self-contained (no theme or Bootstrap dependency), so it looks the same on any theme.

**1.4.0**
- New **Frontend app settings** under *Shop Settings*: "After login redirect URL" and "After logout redirect URL" control where users land after using the front-end login page and the Logout button. `[psm_login]` gains matching `redirect` and `logout_redirect` attributes that override the site-wide settings. Empty values keep the previous behavior (login → app page, logout → app page).
- The front-end **login, logged-in and access-denied cards are redesigned**: centered cards with a brand icon, icon inputs, properly spaced "Remember me", full-width buttons and rounded corners.

**1.3.2**
- The page header now shows the **Logout** button after the user's name ("admin (Administrator) → Logout") on every Stock Management screen, in wp-admin and in the front-end app. In the app, logging out returns to the app page.

**1.3.1**
- wp-admin now explains clearly when a psm page was opened that no active plugin provides (for example `admin.php?page=psm-backup` without the Data Backup add-on) instead of WordPress's bare "The requested page does not exist.", and the Stock Management screens show a notice while the add-on is missing.
- The in-plugin **Documentation** page now documents the front-end shortcodes (`[psm_frontend]`, `[psm_login]`) in a dedicated "Frontend app (shortcodes)" section.

**1.3.0**
- **Import / Export completed.** Every core dataset now moves in and out in one single CSV format:
  - Import: new types **Product categories**, **Stock releases** (sale / internal use / damage / other, with selling price, customer, payment method) and **Shop settings** (Setting / Value rows), beside the existing products, opening-stock and stock-entries imports. Each type ships a downloadable sample template.
  - Export: new datasets **Product categories** and **Shop settings**, beside the existing product list, inventory, stock entries, stock releases, sales, activity log and full transaction history.
  - Fixed: a CSV exported from this plugin (it starts with a title row and may end with a totals row) previously failed on import. The importer now locates the real header row automatically, so exports import straight back.
  - Shop-settings imports validate every value (numbers, on/off switches, date formats) and reject unknown setting names; duplicate keys in one file are refused.

**1.2.0**
- New **frontend app**: put `[psm_frontend]` on a page to run every Stock Management screen on the site's front end with a role-based menu, a topbar and **Logout** — staff no longer need wp-admin access.
- New `[psm_login]` shortcode: a front-end login form for visitors and a logged-in card with **Logout** for shop users.
- Links generated by the screens are rewritten to the app page on the front end, and frontend-originated form/AJAX submissions keep working without wp-admin.
- Add-on pages can join the frontend menu through the new `psm_frontend_pages` filter (the Data Backup add-on's *Backup & Restore* does).

**1.1.0**
- New role **Manager**: access to every plugin menu; sees only their own team's transactions, reports, documents and activity.
- New **Users** and **Add User** menus. Super Admin adds Managers and Shop Keepers; a Manager adds Shop Keepers. Edit, reset password, activate / deactivate (no deletion). Each user records who added them; a Manager sees only their own users, the Super Admin sees all and who added each.
- User names now show their role everywhere: "Malay Karmakar (Shop Keeper)".
- Fixed: default report date ranges ("today", "last 7 days", "this month") could point at tomorrow in the evening in timezones ahead of UTC (e.g. India after ~6:30 PM), making daily reports look empty.
- Upgrading re-registers roles automatically (database version 1.1.0).

**1.0.2**
- Product details page now shows the **average purchase price** (quantity-weighted over all priced stock entries and opening stock) with the latest purchase price beneath it.

**1.0.1**
- Fixed: "Print entry receipt / invoice" buttons on the confirmation screen failed with "The link you followed has expired" (the security token was lost because the URL was HTML-escaped twice).
- Fixed: after saving a stock entry or release the history table now updates immediately (no reload needed); same for the e-mail log after a test send, and the shop name in the sidebar after saving Shop Settings.
- New: product details page shows the purchase / selling price of every transaction.
- New: SKU is generated automatically (prefix + counter, editable); blank SKUs are generated in bulk add; SKU prefix setting.
- New: page titles "Add New Product", "Edit Product", "Product Details".
- New: Categories screen (add / rename / delete) in the menu; link from the product form.
- Fixed: new category ID returned by the server was the audit-log row's ID.
- Fixed: Stock inventory export was missing its value columns; import now treats a repeated SKU in a later 200-row chunk as an error, exactly as validation reports.

**1.0.0** — Foundation, inventory, dashboard and reports, printing, labels, import/export, settings, e-mail, daily reports, OTP reset, audit log, documentation.
