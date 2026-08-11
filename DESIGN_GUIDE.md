# Fathia Events — Design & Style Guide

The visual language for the management system, derived from the Fathia Events
brand at **fathiaevents.com**. The identity is a **deep, elegant purple** with an
orchid accent on warm, off-white surfaces — refined and events-appropriate.

---

## 1. Colour palette

Sourced directly from the live site. Defined in **two places, kept in sync**:
`includes/layout/header.php` (Tailwind `theme.extend.colors`) and
`assets/css/app.css` (`:root` CSS variables).

### Brand scale
| Token | Hex | Use |
|-------|-----|-----|
| `brand-50`  | `#F9F3FC` | Page tints, hover backgrounds, soft fills |
| `brand-100` | `#F1E4F5` | Borders, dividers |
| `brand-200` | `#E0C8EA` | Muted illustration/empty-state icons |
| `brand-300` | `#C79ED8` | — |
| `brand-400` | `#A9519C` | **Accent** (orchid) — focus rings, highlights, links-on-dark |
| `brand-500` | `#7E2A86` | — |
| `brand-600` | `#5A347D` | Hover on accent |
| `brand-700` | `#51105E` | **Primary** — buttons, active nav, brand mark |
| `brand-800` | `#392258` | **Dark** — sidebar, headings, button hover |
| `brand-900` | `#262329` | **Ink** — body text |

### Surface & neutrals
| Token | Hex | Use |
|-------|-----|-----|
| `cream` | `#FBF6F5` | App background (warm off-white) |
| `white` | `#FFFFFF` | Cards, tables, top bar |
| `muted` | `#A6A7A7` | Secondary text, placeholders, labels |

### Semantic (status)
| Meaning | Text | Background |
|---------|------|-----------|
| Success / Paid | `#1F9D55` | `#E4F5EC` |
| Warning / Partial | `#C77700` | `#FBF0DD` |
| Danger / Unpaid | `#C0341D` | `#FBE6E1` |
| Info / Sent | `#2B6CB0` | `#E5EEF8` |
| Muted / Draft | `#6B6570` | `#EFECF1` |

**Signature gradient** (login hero, print headers):
`linear-gradient(160deg, #51105E 0%, #392258 60%, #262329 100%)`

---

## 2. Typography

- **Typeface:** **Poppins** (Google Fonts) — geometric, friendly, professional. Fallback: system sans.
- **Weights:** 300/400 body · 500 UI labels · 600 headings/emphasis · 700 brand & big numbers.

| Role | Size | Weight | Colour |
|------|------|--------|--------|
| Page title (top bar) | `text-lg` (18px) | 600 | `brand-800` |
| Section / card title | 16px | 600 | `brand-800` |
| Stat value | `~26px` | 700 | `brand-800` |
| Body | 14px | 400 | `brand-900` |
| Label / uppercase table head | 12px | 600 | `muted` |
| Hint / meta | 12px | 400 | `muted` |

---

## 3. Layout

- **Shell:** fixed **256px sidebar** (`brand-800`) + fluid content on `cream`.
  Sidebar collapses to an off-canvas drawer under `lg` (1024px).
- **Top bar:** sticky, white, 64px, with page title + account menu (avatar → My profile / Sign out).
- **Content padding:** `p-4` mobile → `p-6` desktop.
- **Grid:** responsive `grid` — stat tiles `1 → 2 → 4` columns; content `1 → 3` (2:1 split).
- **Radius:** cards `1rem`, buttons/inputs `0.625rem`, pills `full`.
- **Shadow:** soft, purple-tinted — `0 8px 24px rgba(81,16,94,.05)`. Never harsh black.

---

## 4. Components (in `assets/css/app.css`)

| Class | What it is |
|-------|-----------|
| `.btn` + `.btn-primary` / `.btn-secondary` / `.btn-ghost` / `.btn-danger` / `.btn-sm` / `.btn-icon` | Buttons |
| `.card` / `.card-pad` / `.card-header` / `.card-title` | Content containers |
| `.kpi` / `.kpi-icon` (`-violet/-emerald/-amber/-rose/-sky/-indigo/-slate`) / `.kpi-label` / `.kpi-value` / `.kpi-note` | **KPI cards** — the figure row on the dashboard, the three registers and every report. Render them through `includes/layout/statCards.php`, never by hand |
| `.stat` / `.stat-value` / `.stat-label` / `.stat-icon` | The older flat tile. Superseded by `.kpi`; kept for anything not yet moved |
| `.pagination` / `.page-link` (`.is-current`, `.is-disabled`) / `.page-gap` | Table paging — render through `includes/layout/pagination.php` |
| `.page-head` / `.page-head-title` / `.page-head-meta` | The gradient band a report opens on: its title and the span it covers |
| `.chart-box` (`.chart-box-tall`) / `.chart-empty` | Chart.js canvas wrapper — print it with `chart_canvas()` |
| `.needs-filter` | The prompt a report shows in place of itself when a required filter is missing |
| `.form-label` / `.form-input` / `.form-select` / `.form-textarea` / `.form-hint` / `.form-error` / `.is-invalid` | Forms |
| `.table` (+ `.table-wrap`) | Data tables (uppercase heads, hover rows) |
| `.badge` + `.badge-success/-warning/-danger/-info/-muted` | Status pills — use `status_badge()` helper |
| `.flash` + variants / `toast()` | Session flash & JS toasts |
| `.swal-brand` (+ `confirmDialog()`) | SweetAlert2 confirmations, styled with our `.btn` classes |
| `.modal-overlay` / `.modal` (`.modal-lg`) / `-header/-body/-footer` | Modals |
| `.tabs` / `.tab` / `.tab-active` | Sub-navigation for screens sharing one sidebar entry |
| `.dropdown` / `.dropdown-menu` / `.dropdown-heading` / `.dropdown-item` (`-danger`) | Pop-over menus — `data-dropdown-toggle` on the trigger |
| `.empty` | Empty states (icon + message + CTA) |

### Interaction patterns
- **Add / Edit = modal**, never a separate page (per project spec). One form serves both;
  JS sets `action=create|update` and pre-fills for edit.
- **Every list pages.** A table is rendered through its module's `*_list()` with
  `PER_PAGE` + `page_offset()`, and `includes/layout/pagination.php` goes inside the
  card under it. Page links come from `page_url()`, which carries the current search
  and filters — paging must never silently widen the set being read. Two lists on one
  screen take separate `param` keys. (Lookup tables in Settings are bounded by design
  and stay unpaged.)
- **Charts are declarative.** A view prints `chart_canvas($id, $spec)` and sets
  `$page_charts = true`; `assets/js/charts.js` draws it. No view file holds JavaScript,
  and Chart.js only loads on screens that draw something.
- **Say it once.** The badge, the figure and the date are the state — don't restate
  them in a sentence beside them. Prose earns its place only when it tells the user
  something no other element on the screen does.
- **Focus ring:** `0 0 0 3px rgba(169,81,156,.15)` (orchid glow) on all inputs.
- **Destructive actions** confirm through **SweetAlert2** before firing — never `window.confirm`.
  Declarative: `data-confirm="…"` on the button/link, plus optional `data-confirm-title`,
  `data-confirm-ok`, `data-confirm-style="danger|primary"`, `data-confirm-icon`.
  From script: `confirmDialog({title, text, confirmText}).then(ok => …)`.
  Title asks the question (*Suspend Amina Hassan?*), text explains the consequence,
  the confirm button is the verb (*Suspend*). Falls back to `window.confirm` if the CDN is unreachable.
- **Feedback:** success → green toast + auto-dismiss; errors highlight fields inline (`.is-invalid` + `.form-error`).

---

## 5. Iconography & imagery
- **Icons:** inline SVG, stroke style, `1.8` stroke width, `currentColor` (Heroicons-style outline).
  No icon-font dependency.
- **Avatars:** initial on a `brand-700` circle.
- **Empty states:** large muted (`brand-200`) outline icon + one sentence + a CTA.

---

## 6. Voice & microcopy
- Warm, plain, professional. Sentence case. No jargon.
- Buttons are verbs: *Save customer*, *Record payment*, *Convert to invoice*.
- Confirmations name the object: *"Delete 'Amina Hassan'? This cannot be undone."*
- Money always via `money()` → `$12,500.00`; dates via `fdate()` → `29 Jul 2026`.

---

## 7. Accessibility
- Body text (`brand-900` on `cream`/white) and buttons (white on `brand-700`) meet **WCAG AA**.
- Every input has a `<label>`; icon-only buttons carry `title`/`aria-label`.
- Modals close on **Esc**, overlay click, and an explicit close button; focus moves into the modal on open.
- Interactive targets ≥ 36px; visible focus states on all controls.

---

## 8. Production note
Development uses the **Tailwind Play CDN** for speed. Before go-live, compile Tailwind to a
static CSS file (CLI or PostCSS) and replace the CDN `<script>` in `header.php`/`login.php` —
this removes the runtime dependency and shrinks payload.
