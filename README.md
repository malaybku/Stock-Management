# Product Stock Management System

A complete inventory plugin for WordPress: products, a tamper-proof stock ledger, stock entry and release (sales), bulk operations, dashboard with charts, 14 reports, invoices / receipts / labels, CSV-Excel-PDF import and export, daily e-mailed PDF reports and an OTP-protected inventory reset. Built around three roles: **Super Admin**, **Manager** and **Shop Keeper**.

- **Version:** 1.1.0 · **Author:** Malay Karmakar · **Text domain / slug:** `product-stock-management`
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
| Import / export | CSV + XLSX import wizard (map → validate → chunked import → history); export of 7 datasets as CSV / XLSX / PDF. |
| E-mail | `wp_mail()`; test button; delivery log; daily PDF report on WP-Cron (site timezone, no duplicates, retries). |
| Reset | 5 operations, each needs capability + nonce + typed `RESET` + e-mailed one-time code; single DB transaction; audited. |
| Audit log | Append-only; every important action; IP shown masked. |
| UI | Bootstrap 5.3 (scoped, bundled), responsive from phones up, full-width layout. |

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
**1.1.0**
- New role **Manager**: access to every plugin menu; sees only their own team's transactions, reports, documents and activity.
- New **Users** and **Add User** menus. Super Admin adds Managers and Shop Keepers; a Manager adds Shop Keepers. Edit, reset password, activate / deactivate (no deletion). Each user records who added them; a Manager sees only their own users, the Super Admin sees all and who added each.
- User names now show their role everywhere: "Malay Karmakar (Shop Keeper)".
- Fixed: Managers and Shop Keepers saw every image on the site in the product-image picker; the media picker now shows them only the images they uploaded themselves (Super Admins still see all images).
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
