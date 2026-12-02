# Upgrading to v3.0 (AdminLTE 4 / Bootstrap 5.3)

v3.0 moves the user interface from AdminLTE 3 / Bootstrap 4.6 to **AdminLTE 4 / Bootstrap 5.3**.
Business features, data and URLs are unchanged, but the HTML of every screen has changed.

If you run an unmodified copy of WEM, follow [Upgrade steps](#upgrade-steps) and you are done.
If you customised views, scripts or `config/adminlte.php`, read
[What changed](#what-changed) first.

## Before you start

- v2.2 or later already installed: PHP 8.4 and Laravel 13 are required since v2.2.0. Upgrade
  from an older release to v2.2 first.
- Node.js and npm on the server, to rebuild the front-end bundle.
- A fresh backup: `php artisan backup:run`.

## Upgrade steps

```bash
php artisan down
php artisan backup:run
git pull && composer install --no-dev -o && npm ci && npm run build
php artisan migrate --pretend    # one additive migration: users.ui_preset, users.ui_primary
php artisan migrate
php artisan optimize:clear && php artisan config:cache && php artisan view:cache
# never run php artisan route:cache (it breaks the localised routes)
php artisan queue:restart
php artisan up
```

Then ask users to reload the application once with **Ctrl+F5**: browsers may keep the
AdminLTE 3 stylesheets in cache.

If you deploy by copying files instead of using git, delete these folders first, as they are
no longer shipped: `public/vendor/adminlte`, `public/vendor/bootstrap`, `public/vendor/popper`,
`public/vendor/overlayScrollbars`, `public/vendor/chart.js`, `public/vendor/flag-icon-css`,
`public/vendor/select2-bootstrap4-theme`, `public/vendor/summernote`. On Windows,
`overlayScrollbars` (old) and `overlayscrollbars` (new) are the same folder: remove the old one
before copying the new one.

### Rolling back

Restore the backup taken above and check out your previous v2.x tag. The migration is
reversible on its own:

```bash
php artisan migrate:rollback --path=database/migrations/2026_10_13_000001_add_ui_appearance_to_users_table.php
```

## What changed

### Packages and assets

| | v2.x | v3.0 |
|---|---|---|
| `jeroennoten/laravel-adminlte` | 3.x | 4.x |
| AdminLTE / Bootstrap | 3.2 / 4.6 | 4 / 5.3 |
| Bootstrap on a page | twice (AdminLTE's 4.6 + Vite's 5.3) | once (AdminLTE's 5.3) |
| jQuery | loaded by AdminLTE and by the Vite bundle | loaded once, by the `JQuery` plugin of `config/adminlte.php`, for Select2 only |
| Icons | Font Awesome | Font Awesome (unchanged); Bootstrap Icons for the AdminLTE views |
| Colour palette | AdminLTE 3 (`purple`, `lightblue`…) | AdminLTE 4 (`violet`, `sky`…) |

- `resources/sass/app.scss` no longer compiles Bootstrap: AdminLTE pages get it from AdminLTE.
  Pages outside the AdminLTE layout (public quote/order/delivery links, customer portal,
  setup wizard, site visit, attendance) load the new `resources/sass/standalone.scss`.
- The Vite bundle no longer imports `bootstrap` nor `jquery`. Use `window.bootstrap`
  (provided by AdminLTE) in your scripts, and do not bundle a second copy of Bootstrap: it
  would register its event listeners twice (dropdowns opening and closing at once).
- The open-source logo moved from `public/vendor/adminlte/dist/img/` to `public/img/`.

### Customised views and components

Every Blade view and React component of WEM has been converted. If you added or modified
your own, convert them too:

```bash
node tools/bs5-codemod.cjs           # dry run: what would change, per rule
node tools/bs5-codemod.cjs --write   # apply
```

The script renames whole class names only (`ml-2` → `ms-2`, `float-right` → `float-end`,
`badge-success` → `text-bg-success`, `form-group` → `mb-3`, `custom-select` → `form-select`,
`btn-default` → `btn-outline-secondary`, `bg-light` → `bg-body-tertiary`, AdminLTE 3 colour
names…). It leaves PDF and e-mail views alone (they have their own CSS), as well as `<style>`
blocks and stylesheets. Review the diff, then check the following by hand:

| AdminLTE 3 / Bootstrap 4 | AdminLTE 4 / Bootstrap 5 |
|---|---|
| `data-toggle`, `data-target`, `data-dismiss` | `data-bs-toggle`, `data-bs-target`, `data-bs-dismiss` |
| `data-widget="pushmenu"`, `data-card-widget="collapse"` | `data-lte-toggle="sidebar"`, `data-lte-toggle="card-collapse"` |
| `.main-header`, `.main-sidebar`, `.content-wrapper`, `.main-footer`, `.nav-sidebar` | `.app-header`, `.app-sidebar`, `.app-main`, `.app-footer`, `.sidebar-menu` |
| `body.dark-mode` | `[data-bs-theme="dark"]` (on `<html>`) |
| `<button class="close">&times;</button>` | `<button class="btn-close"></button>` |
| `.input-group-prepend` / `.input-group-append` wrappers | removed: `.input-group-text` and buttons go straight into `.input-group` |
| `<div class="custom-file">…</div>` | `<input type="file" class="form-control">` |
| `<select class="form-control">` | `<select class="form-select">` |
| `btn bg-teal` | `btn-teal` |
| `small-box` with `<div class="icon"><i …></i></div>` | `<i class="small-box-icon …"></i>` |
| `.card` has a 1 rem bottom margin | no default margin: add `mb-3` (`<x-adminlte-card>` adds `mb-4` itself) |
| `$('#modal').modal('show')` | `bootstrap.Modal.getOrCreateInstance(el).show()` |

`print/custom/*` views (customised PDF layouts) are not concerned: PDFs keep their own CSS.

If you overrode AdminLTE views in `resources/views/vendor/adminlte`, compare them with the v4
originals (`vendor/jeroennoten/laravel-adminlte/resources/views`) and reapply your changes on
top of those: the v3 markup no longer matches the layout.

### `config/adminlte.php`

The file was rebuilt from the v4 package configuration, keeping the WEM menu and plugins. If
you customised it, port your changes onto the new file rather than keeping the old one
(several keys were renamed or removed by the package: `layout_dark_mode`, `sidebar_mini`,
`enabled_laravel_mix`, sidebar skin classes, logo paths). See the package's
[upgrade guide](https://jeroennoten.github.io/Laravel-AdminLTE/sections/overview/upgrading_from_3x.html).

### Appearance

Each user can now pick a theme (sidebar and top bar colours) and a primary colour in
**Profile → Appearance**. The default stays the current look (the Nest2Prod theme, as long as
`WEBERP_COLOR_THEME=nest2prod`). Light / dark / pro mode is still switched from the top bar.

## After v3.0.0 (next release)

Changes made on the `WEM-2.0` branch after the v3.0.0 tag, to check when upgrading from
v3.0.0 (state on 2026-12-02):

- **jQuery is no longer loaded at all**: the `JQuery` and `Select2` plugins were removed from
  `config/adminlte.php`, and `public/vendor/jquery` and `public/vendor/select2` are no longer
  shipped. Searchable drop-down lists are `<x-adminlte-select-bs>` components, powered by
  **Tom Select** (`TomSelect` plugin, `public/vendor/tom-select`). A customised view or script
  that still calls `$(...)` or `.select2()` must be rewritten.
- `<x-adminlte-text-editor>` fields use **Quill 2** (`Quill` plugin, `public/vendor/quill`),
  enabled per view with `@section('plugins.Quill', true)`.
- If you deploy by copying files, also delete `public/vendor/jquery` and
  `public/vendor/select2`.

### Integrator API (2026-12-02)

The Sanctum API was reworked. Integrations keep working, but check the following points
(integrator guide: `docs/API.md`, in French).

- **Two additive migrations**: `quotes.external_system` / `quotes.external_id` (nullable, unique
  pair: reference of a quote in the software that sent it) and `integration_deliveries.attempts`
  (default 0). Run `php artisan migrate --pretend` then `php artisan migrate` as usual.
- **API tokens now have capabilities.** The **Your company → Tokens API** screen creates a token for a chosen
  user (preferably a dedicated technical account), with only the capabilities it needs and an
  expiry date (1 year by default). The token never has more rights than its user: each route
  also checks the user's permission.
- **Old tokens** (created with every capability, `*`) still work on the routes that existed
  before (`GET /api/clients`, `POST`/`PUT` `quote` and `product`, `leads/inbound`,
  `n2p/sheet-lots`), even without the user's permission, and are flagged on the screen.
  Replace each of them with a restricted token, then revoke the old one. On every other route
  the permission is checked for them too.
- **Read routes moved to Sanctum** (`companies`, `product`, `quote`, `order`,
  `exports/sales-orders`, `tasks`, `deliveries`, `invoices`, `stock`, `energy-consumptions`):
  they were behind the old `api` guard, which never worked. The `api` guard, `GET /api/user`
  and `POST /api/companies` are gone (use `POST /api/prospects`). The Qonto / PDP routes under
  `/api/integrations/{qonto,pdp}` now require an administration-only capability; the
  application screens do not use them.
- **Rate limit**: 60 requests per minute **per token** (it was per user).
- **Quotes written by the API**: a won, lost, closed or obsolete quote, or a template, is
  refused with `409`; `statu` only accepts 1 (open) or 2 (sent); `"lines": []` needs
  `"replace_lines": true`.
- **CORS** (breaking for browser calls): every origin used to be allowed (`*`). A web page of
  another site that calls the API from the browser must now have its origin in
  `CORS_ALLOWED_ORIGINS` (comma-separated, empty = none, the default). For the online quoting
  application: `CORS_ALLOWED_ORIGINS=https://nest4quote.com`. Then `php artisan config:cache`.
- **Outgoing webhooks** (quotes, orders, delivery notes, invoices) are sent by the queue: keep
  the queue worker running, and restart it after the update (`php artisan queue:restart`).
  The Nest2Prod MES endpoint never receives them.
- **Scheduler**: `sanctum:prune-expired` now runs daily at 03:30 and deletes tokens expired for
  more than a week; `wem:integrations:prune-deliveries` runs daily at 03:40 and deletes integration
  exchange log rows (MES events, webhooks) older than 30 days (`integrations.delivery_retention_days`). The `schedule:run` cron (or Windows task) must be in place.
- **OpenAPI**: `docs/openapi.json` is generated by `dedoc/scramble`, a development dependency
  (not installed by `composer install --no-dev`). After any API change, regenerate it on a
  development machine with `php artisan scramble:export` and commit it.
