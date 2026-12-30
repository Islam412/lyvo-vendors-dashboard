# AI CRUD Creation Guide

## Purpose
Each CRUD must include:
- Migration
- Permission entry (in `global.php`)
- Controller
- Views
- Route
- Sidebar entry
- add translation in lang file
---

## Steps to Create a New CRUD

### 1. Migration
- Create a new migration file inside `database/migrations/`.

### 2. Permission
- in `config/global.php`.

### 3. Controller
- Create a new controller inside `App\Http\Controllers\Dashboard`.
- like this file `App\Http\Controllers\Dashboard\UserController.php`.

### 4. Views
- Create (`create`, `edit`, `index`, `filter`) files following `resources/views/Dashboard/users`.

### 5. Route
- add crud routes in `routes/admin.php` (or the matching admin route file).

### 6. Sidebar entry
- add the module to the sidebar in `resources/views/Dashboard/includes/aside.blade.php`.
- also add it to the footer links in `resources/views/Dashboard/includes/footer.blade.php` when relevant, guarded by the same permission.

Example:
```bash
php artisan make:migration create_users_table
```

---

# Lyvo Design System & Dashboard UI

This project uses a custom, dependency-light design system layered on top of the existing AdminLTE-style markup. The approved visual reference lives in `public/design-preview/` and the production styles/behaviors live in:

- `public/assets/admin/css/theme.css` — base/reset, grid/utilities, components, shell, appearance styles, animations, responsive rules (the `Lyvo redesign layer` section is the modern source of truth).
- `public/assets/admin/js/theme.js` — shell interactions, DataTables init, reveal motion, stat count-up, submit loading states, logo preview, and the live appearance customizer.

## Brand
- Brand name: **Lyvo**.
- Default mark: `public/assets/admin/img/lyvo-mark.svg` (bolt SVG); favicon: `public/favicon.svg`.
- `getSiteLogoUrl()` falls back to the SVG when the uploaded `settings.logo` file is missing. Settings logo upload is an optional override only.
- Never reuse the old unrelated blue "W" logo or hardcode legacy brand names.

## Design Tokens
Use CSS variables from `App\Support\Appearance::cssVariables()` and `theme.css` instead of raw colors:
- Primary scale: `--color-primary`, `--color-primary-dark`, `--color-primary-light`, `--color-primary-rgb`.
- Surfaces/text: `--color-bg`, `--color-surface`, `--color-surface-2`, `--color-text`, `--color-text-soft`, `--color-muted`, `--color-border`, `--color-border-strong`.
- Status: `--color-success`, `--color-danger`, `--color-warning`, `--color-info` and their soft `*-bg` / `*-text` pairs.
- Shape/motion: `--radius-sm/md/lg/xl`, `--shadow-sm/md/lg`, `--ring`, `--header-h`, `--sidebar-w`, `--sidebar-w-collapsed`, `--dur-1/2/3`, `--ease`.
- Fonts: `--font-en` (dashboard/Latin) and `--font-ar` (Arabic, applied via `html[lang="ar"] body`); use `.num` for tabular numeric values.

## RTL / LTR Rules
- Use logical properties everywhere: `margin-inline-start/end`, `padding-inline`, `inset-inline-start/end`, `border-inline-*`, `text-align: start/end`.
- Use `[dir="rtl"]` selectors only when a logical property is not enough (e.g. mobile sidebar transform, toast padding).
- Do not use hardcoded `left`/`right` for layout. Keep Bootstrap float utilities (`float-sm-right`) as they are mapped to `float: inline-end`.
- Verify every change in both `/en/...` (LTR) and `/ar/...` (RTL).

## Shared Shell & Components
Views extend `layouts.admin`; the shell is assembled from:
`Dashboard/includes/header.blade.php`, `aside.blade.php`, `navbar.blade.php`, `footer.blade.php`.

Reusable classes:
- Layout: `.content-header`, `section.content`, `.main-header.navbar`, `.topbar-search`, `.main-sidebar`, `.nav-section-label`, `.sidebar-card`, `.main-footer.modern-footer`, `.footer-grid`, `.footer-bottom`.
- Surfaces: `.card`, `.card-header`, `.card-body`, `.card-head-icon`, `.hover-lift`, `.elevation-2/4`, `.welcome-banner`, `.quick-action`, `.section-title`.
- Stats: `.small-box`, `.icon-chip`, `.chip-primary/info/success/warning/danger`, `.product-stat-card`, `.product-stat-value`.
- Forms: `.form-control`, `.form-group`, `.form-label`, `.form-hint`, `.input-group`, buttons `.btn` + `.btn-primary/secondary/success/danger/warning/info/outline-secondary/sm` with light sweep on primary.
- Feedback: `.badge`, `.badge-*`, `.alert`, `.callout`, `.toast`, `.skeleton`, `.empty-state`, `.progress`.
- Data: `.table`, `.table-responsive` (always wrap wide tables), `.dataTables_wrapper`, `.pagination`, `.page-item/.page-link`, `.breadcrumb`, `.modal`, `.list-row`.
- Motion: `.reveal`, `.stagger`, `.reveal-delay`; animations must stay subtle and limited to `transform`/`opacity` with durations under 400ms (ambient login glow excepted), and respect `prefers-reduced-motion`.

### Adding a new dashboard page
1. Extend `layouts.admin`, set `@section('title', trans('admin....'))`, put page-specific CSS in `@section('style')` (loaded after `theme.css`).
2. Reuse the tokens/components above; avoid introducing new libraries or inline `<style>` for things that belong in `theme.css`.
3. Keep all existing field names, IDs, classes, data attributes, CSRF tokens, routes and permissions unchanged.
4. Add every new label to both `resources/lang/en/admin.php` and `resources/lang/ar/admin.php`.
5. Wrap wide tables in `.table-responsive`; let pagination wrap (`.pagination` already does); avoid fixed widths that can overflow at 375px.
6. Verify at 375 / 768 / 1440 in English and Arabic with no horizontal overflow and no console errors.

## Appearance Customizer
Global appearance settings are stored on the `settings` table:
`appearance_preset`, `appearance_primary`, `appearance_sidebar`, `appearance_style`, `appearance_font_en`, `appearance_font_ar`.

- Options/defaults: `config/appearance.php`.
- Resolution, validation helpers, font stacks, Google Fonts URL, CSS variables and body classes: `app/Support/Appearance.php`.
- Persistence: `Dashboard/SettingController` validates and saves appearance fields, preserves values when absent from other setting updates, and calls `Appearance::flush()`.
- Injection: `Dashboard/includes/header.blade.php` and the standalone `Dashboard/login.blade.php` output `#appearanceVars`, the dynamic Google Fonts link, and body classes `sidebar-style-*` / `ui-style-*`.
- UI: `Dashboard/settings/edit.blade.php` (appearance card with color presets, custom hex color picker, sidebar style cards, UI style cards, EN/AR font selects with samples, sticky live preview, reset to defaults, sticky save bar).
- Live preview/reset logic: `initAppearance()` in `public/assets/admin/js/theme.js`.

Supported values:
- Presets: `indigo`, `ocean`, `emerald`, `violet`, `rose`, `amber`, `slate`, `custom` + custom `#rrggbb` primary.
- Sidebar: `dark`, `light`, `brand`.
- UI style: `modern`, `soft`, `flat`, `compact` (body classes `ui-style-*`).
- EN fonts: `inter`, `plus-jakarta`, `poppins`, `dm-sans`.
- AR fonts: `cairo`, `tajawal`, `almarai`, `ibm-plex-sans-arabic`.

When adding an appearance option:
1. Add it to `config/appearance.php` + translations in both lang files.
2. Add its font stack/variable/body class handling in `App\Support\Appearance`.
3. Add the form control in `settings/edit.blade.php` and wire it into `initAppearance()` + reset defaults in `theme.js`.
4. Add validation/persistence in `SettingController`.
5. Test saving, reloading dashboard, and reloading the login page in both locales.

## System Tools (Selective Reset & Dummy Data)
`Dashboard/settings/edit.blade.php` contains a `#system-tools` card (shown only when the user has `update-settings`) with two server-backed tools:
- **Selective reset**: choose one or more data groups (`products`, `taxonomy`, `vendors`, `imports`, `activity`, `users`), type `RESET`, then confirm. Handled by `App\Services\SystemResetService` via `POST /dashboard/settings/system-tools/reset` (`dashboard.settings.system-tools.reset`).
- **Dummy / demo data**: generates the built-in dataset (5 vendors with login users, 40 products with local placeholder images, and the taxonomy tree) via `App\Services\DummyDataService`; the optional `replace_existing` flag wipes all selectable groups first. Handled by `POST /dashboard/settings/system-tools/dummy-data` (`dashboard.settings.system-tools.dummy-data`).
- Both actions require `update-settings`. Superadmin accounts (flag `super=1` or `superadmin` role), the current user, settings, roles, permissions and superadmin tokens/media are always preserved. Reset aborts when no superadmin exists.
- CLI equivalent: `php artisan system:reset` keeps the same wipe-all behavior while supporting `--only=`, `--keep=`, `--dry-run` and `--force`.
- Group metadata/labels live in `SystemResetService::groups()` and `resources/lang/{en,ar}/admin.php` under `system_tools`; last-operation summaries are flashed as `system_tool_report`.
- `DummyDataService` runs `MultivendorSeeder(false)` (local GD placeholder images, no remote picsum downloads) followed by `TaxonomySeeder`; `MultivendorSeeder` keeps its default `downloadRemoteImages = true` for CLI seeding.

## Footer & Credits
`resources/views/Dashboard/includes/footer.blade.php` contains:
- Brand mark/name, tagline and copyright `© Lyvo`.
- Permission-aware internal links (Dashboard, Products, Categories, Collections, Parent Collections, Vendors, Import History, Sync, Users, Roles, Profile, Notifications, Settings, Customize Appearance).
- Developer credits that must be preserved:
  - Eng. Islam Hamdy -> `https://islam-portfolio-phi.vercel.app/`
  - Eng. Ahmed Elsayed -> `https://github.com/AhmedElsayed271`
  (Arabic labels live in the lang files.)

## Import & External Sync Rules
- Taxonomy import order is `category.xlsx` -> `categories`, `parentcollection.xlsx` -> `parent_collections`, `collection.xlsx` -> `collections`. Each row stores `external_id` and `external_nuid`; re-imports update names, status and parent by `external_id`.
- Taxonomy external IDs are read-only in CRUD forms and changed only by import. Rows with missing/unknown parents are skipped with per-row errors; taxonomy rows are never auto-created or matched by name.
- Each taxonomy section (Categories, Parent Collections, Collections) has its own import page and index import button (`/dashboard/{categories,parent-collections,collections}/import`) guarded by the section `create-*` permission and posting to the matching `/dashboard/sync/taxonomy/*` endpoint.
- Product import and external product sync store `refcollectionid` in `products.external_collection_id` and link the leaf `collections` row by `external_id` only. Unmatched references add a warning and import the product without linking; do not reintroduce name/keyword guessing.
- Standard product import persists the sheet `productid` in `products.external_id` and the sheet `sku` in `products.external_sku` (same as external product sync); it matches existing products by `external_id` first, then SKU, and keeps Lyvo's own `sku` stable on linked products. Vendor import stores `vendorid` in `vendors.external_id`. Identifier conflicts fail the row instead of overwriting another product's link.
- `products.vendor_sku` stores the product SKU known by the vendor/client. It is populated from the optional sheet `vendor_sku` column on standard and external product imports (falling back to the product/local SKU for new products and when exporting), and mirrors `sku` on product create/update. The external upload XLSX now includes a `vendor_sku` column filled with this value for both locally-created and externally-synced products while `sku` keeps the external system SKU (`external_sku ?: sku`).
- External sync endpoints live in `ExternalSyncController` (`/dashboard/sync/taxonomy/*`, `/vendors/*`, `/products/start`) and the sync UI is `resources/views/Dashboard/sync/index.blade.php`.
- Vendor changes are tracked for manual external upload in `products.external_upload_*` via `ProductExternalUploadService`: vendor-created products are `external_upload_action = create`; vendor edits/imports/image uploads are `update` with changed field keys stored in `external_upload_changes` (no-op edits are not flagged). Admin product changes are not flagged.
- Admin products index filters by `external_upload=create|update|pending`, shows badges/change details, exports pending or selected products as the external template XLSX (`dashboard.products.external-upload.export`), and can mark products uploaded (`dashboard.products.external-upload.complete`, admin + `update-products` only). Inbound external product sync clears pending tracking automatically; later vendor edits flag the product again as an update.
- Product import image downloads are asynchronous for Standard and External product imports (the manual `Upload product images` page stays synchronous/separate). Each URL from `image_url` / `MainImageLink`, extra image columns (`image_url_2`, `image_2`, `gallery_image_*` ...) or comma/semicolon/newline separated values is tracked in `product_image_imports` and downloaded by `DownloadProductImageJob` via `ProductImageImportService` with the existing public-URL, 4 MB and jpeg/png/gif/bmp/webp rules. Automatic retries run after 1m, 5m, 15m, 1h and 6h (6 attempts total), then the record becomes `failed`; manual retry resets attempts and re-dispatches. URL position 0 replaces the primary image when it succeeds, later URLs become gallery images, and out-of-order completions demote a same-import primary instead of deleting it. Completed downloads refresh `product_import_changes.after_hash` so import rollback is not falsely blocked. Follow-up page: `dashboard.products.image-imports.index` (`/dashboard/products/image-imports`, `read-products` to view; `create-products`/`update-products` to retry, vendor-scoped). Product index/show expose pending/failed indicators, per-image/product retry actions, `image_import=pending|failed` and `missing=failed_image` filters.

## Verification Checklist
- `php -l` on changed PHP files (including both lang files).
- `node --check public/assets/admin/js/theme.js`.
- `php artisan test` (full suite must pass).
- Visual QA: EN + AR at 375 / 768 / 1440 for login, dashboard, settings/appearance, products, vendors, profile, sync; check RTL, overflow, console errors, appearance save/reset/persist, and that login/dashboard pick up saved appearance.
