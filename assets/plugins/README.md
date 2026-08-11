# Third-party libraries

Everything the app depends on is vendored here. **No page loads anything from a
CDN** — no `cdn.tailwindcss.com`, no `fonts.googleapis.com`, no jsDelivr. The
app runs with the network unplugged, and no third party can see who uses it or
change what ships to the browser.

Each library lives in its own folder, at the exact version listed below.

| Folder | Version | What it does | Loaded by |
|---|---|---|---|
| `tailwind/` | 3.4.16 | Utility CSS engine (browser build) | `includes/layout/header.php`, `auth/login.php`, `auth/password.php` |
| `poppins/` | — | The brand typeface, self-hosted | same three files |
| `jquery/` | 3.7.1 | Everything in `assets/js` is written against it | `header.php` |
| `sweetalert2/` | 11.14.5 | Every confirmation dialog (`confirmDialog()`) | `header.php` |
| `select2/` | 4.1.0-rc.0 | Searchable `<select>` — `[data-search]` | `header.php` |
| `pikaday/` | 1.8.2 | Date picker — `[data-datepicker]` | `header.php` |
| `chartjs/` | 4.4.7 | Canvas charts — `[data-chart]` | pages that set `$page_charts` |
| `tcpdf/` | 6.7.5 | PDF generation (PHP) | not yet wired up |
| `fpdf/` | 1.86 | PDF generation (PHP), lighter than TCPDF | not yet wired up |

Static files are referenced through `asset()`, which appends a cache-busting
`?v={mtime}` stamp:

```php
<script src="<?= e(asset('plugins/jquery/jquery.min.js')) ?>"></script>
```

## The PHP libraries

TCPDF and FPDF are *not* browser assets — they are `require`d from PHP:

```php
require_once BASE_PATH . '/assets/plugins/fpdf/fpdf.php';
// or
require_once BASE_PATH . '/assets/plugins/tcpdf/tcpdf.php';
```

Because they sit inside a web-served directory, `.htaccess` in this folder
denies HTTP access to `.php`, `.inc`, `.txt` and the font data files. They stay
loadable from disk; they are simply not reachable from a browser. **Keep that
file** — without it, the vendored PHP is directly executable over the web.

The bundled demos (`tcpdf/examples/`, `fpdf/tutorial/`, `fpdf/doc/`) were
removed for the same reason: runnable sample scripts do not belong in a web
root. Re-download if you want them for reference.

## Refreshing a library

Replace the file in place, keeping the folder layout, then bump the version in
the table above. `asset()` picks up the new modification time automatically, so
browsers will not serve a stale copy.

```sh
cd assets/plugins
curl -fL -o jquery/jquery.min.js       https://code.jquery.com/jquery-3.7.1.min.js
curl -fL -o tailwind/tailwind.js       https://cdn.tailwindcss.com/3.4.16
curl -fL -o sweetalert2/sweetalert2.all.min.js \
    https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js
curl -fL -o select2/css/select2.min.css \
    https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css
curl -fL -o select2/js/select2.min.js \
    https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js
curl -fL -o pikaday/css/pikaday.min.css \
    https://cdn.jsdelivr.net/npm/pikaday@1.8.2/css/pikaday.min.css
curl -fL -o pikaday/js/pikaday.js      https://cdn.jsdelivr.net/npm/pikaday@1.8.2/pikaday.js
curl -fL -o chartjs/chart.umd.js       https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.js
```

Chart.js is **not** loaded on every screen — only the pages that draw something
ask for it, by setting `$page_charts = true` before including the header. The
time scale is never used, so no date adapter is needed.

`poppins/poppins.css` was generated from the Google Fonts css2 API with the
`.woff2` files downloaded next to it and the URLs rewritten to relative paths.
The devanagari subset was dropped; latin + latin-ext cover the app. Weights
300–700.

## A note on Tailwind

`tailwind/tailwind.js` is the **browser build** (what `cdn.tailwindcss.com`
serves), saved to disk. It compiles classes in the page at runtime, which is why
`assets/js/theme.js` can hand it the brand palette as a plain config object.

It is a faithful, zero-risk replacement for the CDN script — but it is 440 KB
and does its work on every page load. The lighter option is a compiled
stylesheet built with the Tailwind CLI, which would cut that to a few tens of KB
and remove the runtime step entirely. That is a build-tooling change (Node, a
content-scanning config, `theme.js` folded into it), so it was left alone here.
