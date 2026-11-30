=== COA Vault — Lab Certificates for WooCommerce ===
Contributors: beenacle
Tags: woocommerce, certificate of analysis, coa, lab results, certificate
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.3.7
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage Certificates of Analysis (COA / lab results) for WooCommerce products — custom-table storage, simple + variable products, and a REST API.

== Description ==

COA Vault gives WooCommerce a proper home for Certificate of Analysis (lab result)
data. Instead of stuffing certificates into ad-hoc custom fields, it stores them in
dedicated database tables and renders them on the storefront — with first-class
support for **per-size / per-variation** certificates.

**What it does**

* Stores COAs in custom tables (records + characteristics + size aliases), not postmeta.
* Supports simple **and** variable products: attach a COA to the whole product, to a
  size, or to a specific variation. The storefront resolves the right COA as the
  shopper picks a size.
* Each COA holds a report file/image, an optional lab verification link, batch,
  analysis date, lab, purity/mass, and free-form characteristics.
* Displays COAs via a block, the `[coa_vault]` shortcode (including
  `[coa_vault all="true"]` for a catalog-wide archive), or automatic placement on the
  product page — or hand all of that off to your own theme/page builder while still
  reading from the same records.
* Exposes a REST API under `coa-vault/v1` for headless / custom displays.
* Admin: a per-product COA editor and a catalog-wide COA list, plus a COA-coverage
  column and a "No COA" filter on the Products screen so you can spot gaps at a glance.
* Settings page (COA → Settings) for the display and data options.
* Scan / import: drop a certificate image or PDF on a product to read its QR verify link
  and pre-fill a new COA for review — optionally reading the figures off the document with
  AI (see the FAQ).
* HPOS (High-Performance Order Storage) compatible.

**Requirements**

* WooCommerce 8.0+ (the plugin will not run without WooCommerce active).
* PHP 8.1+.

**Updates**

COA Vault delivers its own updates from GitHub Releases (no WordPress.org dependency)
via the `Update URI` header — new versions appear under Dashboard → Updates like any
other plugin.

== Installation ==

1. Upload the `coa-vault` folder to `/wp-content/plugins/`, or install the zip via
   Plugins → Add New → Upload Plugin.
2. Activate **COA Vault** through the Plugins screen. WooCommerce must be active.
3. The COA tables are created automatically on activation. Manage certificates from a
   product's edit screen or from the **COA Vault** admin menu.

== Frequently Asked Questions ==

= Does it support variable products? =

Yes. A COA can apply to the whole product, to a size, or to a specific variation. On
the storefront the matching COA resolves as the shopper selects a size.

= Can I use my own design instead of the bundled display? =

Yes. Set the `coa_vault_frontend` option to `0` (or use the `coa_vault_frontend`
filter) to disable the bundled renderers and supply your own markup. The REST API
stays available so your template can still resolve COAs.

= What happens to my data when I uninstall? =

Your COA records stay, by default — they are hard to rebuild, so the tables and settings
are preserved on delete. They are only dropped if you explicitly opt in via the
`coa_vault_drop_data_on_uninstall` option. An API key saved in Settings is always removed;
a key defined in `wp-config.php` is untouched.

= How do I import existing certificates? =

A separate, optional **COA Vault — Migration** companion handles one-time imports from
legacy schemas. The core plugin has no dependency on it.

= How does "Scan / import certificate" work? =

On a product's COA box, click **Scan / import certificate** and choose the lab's
certificate (image or PDF). The QR code is read in your browser to fill the lab and
verification link, the file is added to the Media Library, and a new COA is pre-filled for
you to review and save — nothing is saved automatically. If an Anthropic API key is set
(COA → Settings, or the `COA_VAULT_ANTHROPIC_KEY` constant), it also reads the batch,
purity, mass and analysis date off the document; without a key you fill those in yourself.

= Is the AI reading required, and is my data sent anywhere? =

It is optional and off until you add a key. When enabled, the certificate is sent to the
Anthropic API to extract the fields (around a cent or less per certificate with the default
model). Only the
certificate file you scan is sent, with a fixed instruction, and nothing else from your store;
the file itself can contain anything printed on it, so review your certificates before
enabling the feature. Defining `COA_VAULT_ANTHROPIC_KEY` in
`wp-config.php` keeps the key out of the database.

== Changelog ==

= 0.3.7 =
* Fix: sizes listed in weight order (500mcg, 2.5mg, 10mg, 1g).
* Security: password-protected products' COAs are no longer public in the REST API or archive.
* Fix: the automatic panel isn't skipped because another product's panel is on the page.
* Fix (REST): `size` accepts labels; `?latest=1` works without a size; PATCH can detach a file.
* Fix: the "Applies to" list shows size names; small admin display fixes.
* New: remove a saved Anthropic key in Settings; AI reads get two minutes and say why they fail.
* Fix: a failed table install retries hourly and shows an admin notice.

= 0.3.6 =
* Fix: a variable product's decimal sizes (2.5 mg) no longer share a certificate with the
  whole-number size (2 mg); µg reads as mcg, and a multi-pack keeps its own certificate.
* Fix: choosing a size lists all of that size's batches, not only the ones tied to the
  variation; another variation's batches never show.
* Fix: a text purity ("Conforms") or a mass in another unit is shown on the storefront again.
* Fix: an over-long value no longer makes a save fail; a refused save now says so.
* Fix: purity / mass that isn't a number is rejected instead of stored as 0%.
* Security: editing, deleting, scanning and backfilling a COA require permission to edit
  its product, not just "edit products" in general.
* Fix: the bulk AI read keeps an ambiguous date as printed; clearing the size while a
  certificate loads no longer shows the old size's; the COA Panel block can be inserted;
  05/05/2026-style dates are read.

= 0.3.5 =
* Fix: certificates that print no analysis date (AccuMark prints only Received and Published) now
  get a date from the AI read: the published / reported / issued date, never a received, sampled,
  manufacture or expiry date.

= 0.3.4 =
* Fix (data correctness): the AI read no longer guesses an ambiguous certificate date such as
  06/04/2026. It asked the model for an ISO date, so the model picked June 4 or 6 April itself and
  skipped the 0.3.0 check. The model now copies the date as printed, and COA -> Settings ->
  Certificate date order decides it, as for a typed date. Applies to scan / import, Re-read data and
  the bulk Read data with AI. Batches already saved are not changed.
* New: dates with the month written out (8 Jan 2026, Jan 8, 2026, 08-JAN-2026) and year-first
  dates (2026/03/25) now parse, and a two-digit year at the end is read as 20YY (Chromate prints
  06/30/25). Month and day order is still decided by Certificate date order.

= 0.3.3 =
* Fix: Dashboard -> Updates said "Compatibility with WordPress 7.1.3: Not tested". Now declared
  tested up to WordPress 7.1, reported as the newest 7.1.x the site knows of.
* Fix: updates are described with the release's own PHP / WordPress requirements instead of the
  installed copy's, so WordPress keeps an update off a PHP it can't run on; automatic updates are
  also held back on a WordPress older than the release supports.
* Change: Dashboard -> Updates -> Check again picks up a new release immediately.

= 0.3.2 =
* Change: certificates are read with Claude Haiku 5.5 instead of Claude Haiku 4.5. Better reads at
  about a tenth of Haiku 4.5's per-token price for a normal certificate ($0.10 / $0.50 per million
  input / output tokens for prompts up to 100,000 tokens; $0.50 / $2.50 above that).
* Change: the read request leaves room for the model's thinking (output cap 16,000 tokens) and asks
  for low effort, so dense certificates aren't cut off mid-read. New filter coa_vault_claude_effort
  overrides the effort level; a level the chosen model doesn't offer falls back to high. To stay on Haiku 4.5, define COA_VAULT_CLAUDE_MODEL as
  claude-haiku-4-5 in wp-config.php.

= 0.3.1 =
* Fix (storefront): a batch row for a specific size now shows that size, named as in the size picker (25 g · Lab · date), so per-size "Latest" tags on the archive, or before a size is picked, are no longer ambiguous.
* Fix (storefront): the COA archive lists each product's sizes in the same order as the product page, shorter sizes first (5 g before 25 g).
* Fix (storefront): a COA saved for a specific size is no longer labelled "All sizes" when an old whole-product flag was left on it.
* Privacy: the AI reading request now sends its own user agent instead of WordPress's default, which includes your site address.
* Docs: clearer description of the optional AI reading. Only the scanned certificate file is sent, with a fixed instruction, and it can contain anything printed on it; the "public lab documents" assurance is removed.
* Docs: the uninstall FAQ now says an API key saved in Settings is always removed.

= 0.3.0 =
* Fix (data correctness): an ambiguous certificate date such as 06/04/2026 is no longer guessed as
  day-first. It is left unset with the certificate's own text kept and shown in the product's COA
  list, so a batch can't be silently mis-dated or wrongly flagged "Latest". Set your labs' convention
  under COA -> Settings -> Certificate date order to have such dates read automatically.
* New: unambiguous US dates (03/25/2026) and "-"/"." separators now parse. ISO dates and dates picked
  in the editor are unaffected.
* New: characteristics can record the certificate's stated limit and pass/fail verdict, so a
  full-panel COA keeps its reference column (Purity >98%, Endotoxin <5 EU/vial, pH 6.0-8.0).
* Fix: a result or limit beginning with "<" (such as <0.05 or <5 EU/vial) was stored HTML-encoded
  and shown literally as &lt;0.05 on the storefront. Now stored and displayed as printed; existing
  records are corrected on read.
* New: Kovera Labs and Horizon Analytical added to the built-in lab list.

= 0.2.4 =
* New: bulk "Read data with AI" on the All COAs screen — select records whose attached certificate
  still has empty figures, and each file is read in turn with progress, ending in ONE review table
  of proposed values you tick and apply. Strictly fill-blanks-only (re-checked server-side), so a
  bad read can never overwrite good data. A per-row "Read data" link runs the same flow for one
  record; a notice counts records still missing figures. Needs an Anthropic key.
* Change: a "Purity"/"Mass" repeater row (in the column's own unit) now folds into the headline
  Purity/Mass field on save instead of being stored twice.
* Fix: storefront variation swap now survives full-page caches (stale-token recovery) and aborts
  stale requests on fast size-switching.
* Fix: product editor — failed saves/deletes show the real error instead of failing silently;
  Replace updates the record being edited instead of creating a duplicate (with a visible
  "Editing batch #N" line); Remove actually detaches the file; double-click can't save twice;
  editing no longer discards stored textual purity/mass characteristics.
* Fix: hand-edited records are owned by the store — a migration re-run no longer reverts or hides
  admin corrections.
* Fix: size-specific COAs show on first load of a variable product; deleted media falls back to the
  report URL; sizes sort numerically; REST PATCH no longer blanks omitted fields; pagination
  headers; correct "Latest" flag on filtered reads; dense certificates no longer read as empty.

= 0.2.3 =
* New: "Re-read data" on an attached certificate in the product COA editor — runs the AI reader over the file
  again and shows a review/diff of the figures (batch, lab, date, purity, mass) that differ from what's saved,
  so you can backfill a blank or fix a wrong value without retyping. You tick what to apply; nothing changes
  otherwise, and it never touches the size, file or verify link. Needs an Anthropic key (off without one).
* New: the catalog-wide "All COAs" screen is now sortable by Product, Lab, Date and Purity.
* New: smarter scan / import — prefers the lab's real verification link and ignores compound-
  reference links (PubChem, NCBI, Wikipedia, etc.); a file holding more than one certificate is
  flagged with a warning instead of silently reading only the first.
* New: in-box scan progress — the upload zone shows a native spinner and locks during a read, so a
  second click or drop can't fire a duplicate import.
* Change: expanded, curated built-in lab suggestions (Janoshik, Chromate, Krause, BT Labs,
  TrustPointe, Freedom Diagnostics, MZ Biolabs, AccuMark) with better host inference; any other lab
  still works as free text.

= 0.2.2 =
* New: a PDF certificate shows a "View full report (PDF)" link beneath its preview, so a multi-page
  COA is fully reachable (the preview shows page 1; the link opens the complete file).
* Change: editors previewing a draft product now see its certificates by default; the public still
  only sees COAs on published products. Filterable via coa_vault_published_only_default.
* Change: the Settings page's storefront-display options are now one clear 3-way choice (automatic /
  manual / off) instead of two coupled checkboxes. No behaviour change.

= 0.2.1 =
* New: a plugin icon, shown on the Plugins screen and the update / "View details" modal.
* New: the Anthropic API key field (COA → Settings) shows a masked preview when a key is saved.
* Change: the catalog archive ([coa_vault all="true"]) is now a native single-open accordion
  (collapsed by default), with a cleaner, lighter default style. No JavaScript.
* Fix: whole-number purity/mass rendered incorrectly on the storefront (a 10 mg mass showed as
  "1 mg", 100% as "1%"). Now shown correctly.
* Fix: size normalization handles thousands separators ("1,000mg") and leading-dot decimals
  (".5mg" = "0.5mg"), so a certificate resolves to the right size / variation.
* Fix: on multisite, uninstall now cleans every site's tables, options and stored API key.
* Fix: the changelog modal now shows the release notes instead of a bare compare link.

= 0.2.0 =
* New: a **Settings** page (COA → Settings) for the display and data options — storefront
  display, automatic product-page placement, and whether to delete COA data on uninstall.
* New: **Scan / import certificate** on the product COA box — one media zone where you drag a
  certificate, upload, or pick from the Media Library; it attaches the file and reads it in a
  single step, then shows a thumbnail with Replace / Remove. The QR fills the lab and verify link;
  with an optional Anthropic API key it also reads the batch, purity, mass and date (blends pre-fill
  each component's mass; triplicate results are averaged to one figure). Without a key it attaches
  the file and reads the QR, and you enter the figures. A new COA is always pre-filled for review,
  never saved automatically.
* Admin: the first COA submenu is now "All COAs", and the Settings wording is clearer about the
  storefront display master switch.

= 0.1.6 =
* Security: public REST reads now return certificates only for published products; signed-in
  editors still see drafts. Previously a draft product's COA data could be read anonymously.
* Fix: size-token normalization no longer warns (and defaults to mg) for a number followed by
  an unrecognized unit such as "30 caps".
* Fix: auto-injected product-page panel no longer duplicates one already placed by the
  `[coa_vault]` shortcode or the COA Panel block.
* Fix: the COA Panel block loads its styles/script wherever it is used, not only on product pages.
* Fix: choosing "Whole product (all sizes)" now shows the "All sizes" label consistently.
* Hardening: admin characteristic fields are escaped on edit; REST create validates the product id.

= 0.1.5 =
* Change: one display shortcode — `[coa_vault]` (the `[coa]` and `[cf_coa]` aliases were removed).
* New: `[coa_vault all="true"]` renders a catalog archive of every published product's COAs.
* Native rendering: images and PDFs both render via `wp_get_attachment_image()` (PDFs show their
  generated first-page preview); semantic, theme-styled markup with structure-only CSS.
* Frontend assets now load wherever `[coa_vault]` is used, not only on product pages.

= 0.1.4 =
* New: `coa_vault_frontend` opt-out switch — disable all bundled on-storefront COA
  renderers and supply your own markup. The REST API stays available either way.
* New: COA-coverage column and a "No COA" filter on the Products admin screen, to find
  products that are missing a certificate.
* Fix: REST write endpoints (`POST/PUT/PATCH /coa-vault/v1/coas`) no longer return
  internal migration metadata — they now match the public read shape.
* Fix: uninstall now also removes the `coa_vault_frontend` and `coa_vault_autoinject`
  options.
* Tidy: well-formed admin lab datalist; removed an unused legacy option. Tested up to
  WordPress 7.0.

= 0.1.3 =
* Fix: admin COA list pagination reported a fake, growing total instead of the real
  row count. The total is now correct and constant across pages.

= 0.1.2 =
* Labs: added AccuMark Labs and BT Lab Testing; dropped MZ Biolabs; shortened
  "TrustPointe Analytics" to "TrustPointe".
* Reports: image-vs-file is decided by the attachment's real MIME type.
* Admin: the COA list shows the lab verify link; removed the low-value Source column.

= 0.1.1 =
* First public release of the distribution-oriented core, with a GitHub Releases
  self-updater. Legacy import lives in a separate companion plugin.

== Upgrade Notice ==

= 0.3.7 =
Keeps password-protected products' certificates private, orders sizes by weight, and makes AI read failures visible.

= 0.3.6 =
Fixes stores with decimal or microgram sizes showing the wrong size's certificate, and limits
COA edits to users who can edit the product. Recommended for all sites.

= 0.3.4 =
The AI reading no longer guesses ambiguous certificate dates (06/04/2026); they are kept as text
for you to confirm, as for typed dates. If your labs print month first (US labs such as Chromate),
set COA -> Settings -> Certificate date order to Month first.

= 0.3.0 =
Ambiguous certificate dates (06/04/2026) are no longer guessed — they are kept as text for you to
confirm. If your labs print US month-first dates, set COA -> Settings -> Certificate date order.

= 0.2.2 =
Adds a "View full report (PDF)" link so multi-page PDF certificates are fully viewable, and lets
editors preview a draft product's COAs. No action needed; public visibility is unchanged.

= 0.2.1 =
Fixes a storefront display bug where whole-number purity/mass values showed incorrectly (e.g. a
10 mg mass as "1 mg"); adds a plugin icon and a native accordion for the COA archive. Recommended.

= 0.2.0 =
Adds a Settings page and an optional "Scan / import certificate" tool (QR + AI reading). No
action needed — existing certificates and behaviour are unchanged, and the AI reading stays
off until you add an API key.

= 0.1.6 =
Security fix: public REST endpoints no longer expose certificates for unpublished products.
Recommended for all sites that use the REST API or have draft products.

= 0.1.5 =
The display shortcode is now just `[coa_vault]` — update any `[coa]` or `[cf_coa]` references.
Certificates (including PDFs) now render as native, theme-styled content.

= 0.1.4 =
Security: REST write responses no longer expose internal migration metadata. Adds a
"supply your own display" switch and a COA-coverage view on the Products screen.
