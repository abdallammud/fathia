# Fathia Events Management System — Build Plan

A custom web system for Fathia Events to manage **customers, quotations, invoices,
payments, expenses and reports** from one platform.

**Stack:** Procedural PHP · MySQLi · MySQL · HTML · Tailwind CSS · vanilla CSS · JS + jQuery
**No framework, no ORM, no Composer** — plain PHP that runs on standard LAMP/shared hosting.

---

## 1. Architecture & conventions

### Folder structure
```
fathia_sys/
├── index.php                 # FRONT CONTROLLER — the only entry point
├── .htaccess                 # clean-URL rewrites -> index.php
├── dashboard/                # dashboardPage.php (the landing view)
├── assets/
│   ├── css/app.css           # Component styles + brand tokens
│   ├── js/app.js             # Modals, AJAX forms, flash, sidebar (jQuery)
│   ├── js/document.js        # SHARED line-item editor: quote + invoice forms
│   └── img/
├── includes/                 # ← all shared + backend code
│   ├── config.php            # DB creds, URLs, currency, env
│   ├── db.php                # mysqli connection ($conn)
│   ├── utilities.php         # helper functions (e, money, csrf, flash, json…)
│   ├── auth.php              # login/logout, session guard, current_user()
│   ├── permission.php        # can() / require_permission() / guard() + resolution
│   ├── user.php              # Users backend (data fns + AJAX router)
│   ├── role.php              # Roles + permission-matrix backend
│   ├── audit.php             # activity_log writer + queries
│   ├── customer.php          # Customers backend (data fns + AJAX router)
│   ├── item.php              # Items backend
│   ├── document.php          # SHARED by quotes+invoices: totals, lines, numbering
│   ├── quote.php             # Quotes backend    (status flow, validity date)
│   ├── invoice.php           # Invoices backend  (derived status, paid floor, convert)
│   ├── payment.php           # Payments backend
│   ├── paymentMethod.php     # Payment methods lookup (managed in Settings)
│   ├── expense.php           # Expenses backend
│   ├── expenseAccount.php    # Expense accounts lookup (managed in Settings)
│   ├── report.php            # Reports registry + queries + filters
│   ├── reportPdf.php         # The five report layouts (on pdf.php's table engine)
│   ├── setting.php           # Settings registry + backend (drives /settings)
│   └── layout/
│       ├── header.php        # <head>, Tailwind config, top bar, flash
│       ├── sidebar.php       # left nav (active-menu aware, permission-filtered)
│       ├── footer.php        # closing markup + script includes
│       └── placeholder.php   # "coming soon" scaffold for pending modules
├── customers/                # ← one folder per menu item
│   ├── customerPage.php      # list + toolbar + embedded modal
│   ├── customerForm.php      # shared add/update modal (create + edit in one)
│   └── customerShow.php      # detail view
├── items/        · itemPage.php    / itemForm.php    / itemShow.php
├── quotes/       · quotePage.php   / quoteForm.php   / quoteShow.php   / quotePdf.php
├── invoices/     · invoicePage.php / invoiceForm.php / invoiceShow.php / invoicePdf.php
├── payments/     · paymentPage.php / paymentForm.php / paymentPdf.php
├── expenses/     · expensePage.php / expenseForm.php / expensePdf.php
├── reports/      · reportPage.php (hub) / reportSales.php / reportPayments.php
│                 reportExpenses.php / reportProfit.php / reportStatement.php
│                 reportPdf.php (PDF route) / reportCsv.php (CSV route)
├── users/        · userPage.php / userForm.php / userShow.php
│                   userPermissions.php  (per-user allow/block screen)
│                   profilePage.php      (own profile & password)
├── roles/        · rolePage.php / roleForm.php   (permission matrix)
├── audit/        · auditPage.php   (activity log viewer)
├── settings/     · TABBED — one route + one save per tab (see Phase 5)
│                   settingPage.php      (Organization — the landing tab)
│                   settingTax.php       (Tax & currency)
│                   settingDocuments.php (Documents & numbering)
│                   settingMethods.php   (Payment methods — a managed list)
│                   settingAccounts.php  (Expense accounts — a managed list)
├── auth/         · login.php / logout.php / password.php (forced change + reset)
└── database/
    ├── schema.sql            # full DDL + seed data (safe to re-run)
    └── reset.sql             # DESTRUCTIVE drop, for a clean dev rebuild
```

### Routing (single entry point)
The app is a **front controller**: every request goes through `index.php`, which
requires `db` + `utilities` then calls **`autoloader()`**. The URL carries a
module (`menu`) plus an optional `action` and `id`:

| Clean URL (via `.htaccess`) | Query-string equivalent | Loads |
|------|------|------|
| `/dashboard` (or `/`) | `?menu=dashboard` | `dashboard/dashboardPage.php` |
| `/customers` | `?menu=customers` | `customers/customerPage.php` |
| `/customers/view/2` | `?menu=customers&action=view&id=2` | `customers/customerShow.php` |
| `/customers/add` | `?menu=customers&action=add` | list page, modal auto-opens |
| `/invoices/view/7` | `?menu=invoices&action=view&id=7` | `invoices/invoiceShow.php` |
| `/users` | `?menu=users` | `users/userPage.php` |
| `/users/permissions/4` | `?menu=users&action=permissions&id=4` | `users/userPermissions.php` |

**How it resolves** (`resolve_view()`): `view`/`show` → `…Show.php`,
`add`/`edit` → `…Form.php` *only for modules listed in
`form_page_modules()`* (roles/quotes/invoices; everything else keeps add/edit as
a modal inside the list page), anything else → `…Page.php`. Unknown module → 404.
Singular aliases (`/invoice`, `/customer`) map to the plural canonical slug.

- Build links with **`url($menu, $action, $id)`** (PHP) or **`window.url(...)`** (JS) —
  never hard-code paths, so switching `CLEAN_URLS` on/off just works.
- `CLEAN_URLS` (config): `true` = pretty paths (needs Apache mod_rewrite);
  `false` = `index.php?menu=…` (works anywhere, e.g. `php -S`).
- Real files still serve directly, so AJAX backends (`includes/customer.php`) and
  assets are untouched by routing. **This is why permission checks must live in
  the backends too** — see §2.
- Before including a view, `autoloader()` asserts the module's `view` permission,
  so typing a URL for a blocked module gets a 403 page, not data.

### Naming pattern (every module follows this)
| File | Role |
|------|------|
| `xxxPage.php`  | List/table + toolbar (search, filter, add button). The menu landing page. |
| `xxxForm.php`  | **Combined add + update modal.** One form; JS toggles create/update. |
| `xxxShow.php`  | Read-only detail view. |
| `includes/xxx.php` | Backend: data-access functions **and** an AJAX action router (create/update/delete → JSON). |

### How a module works (the Customers reference implementation)
1. `customerPage.php` requires `includes/customer.php` → calls `customer_list()` to render the table.
2. The **Add** button opens `#customerModal` (from `customerForm.php`) in create mode.
   Each row's **Edit** button opens the *same* modal, pre-filled from `data-*` attributes, in update mode.
3. The form posts via AJAX (`data-ajax`) to `includes/customer.php`, whose router validates,
   runs a prepared statement, and returns `{ok, message, errors}` JSON.
4. `app.js` shows a toast, closes the modal, and refreshes the list.

**Conventions:** prepared statements everywhere · CSRF token on every form · `htmlspecialchars`
on every output (`e()`) · flash messages via session · money/date via `money()`/`fdate()` ·
**`guard()` at the top of every router branch, `can()` around every button** (§2).

---

## 2. Users & access control

> The mechanism, the screens and the build order in full:
> [`ACCESS_CONTROL_PLAN.md`](ACCESS_CONTROL_PLAN.md). This section is the summary
> a developer needs before touching any module.

### The rule

Each staff member is a **user** with exactly one **role**. A role is a bundle of
**permissions**. On top of that, a user can carry **per-user overrides** that
add or remove single permissions:

```
effective(user) = is_super ? EVERY permission
                : (role grants ∪ user "allow" overrides) − user "deny" overrides
```

**Deny always wins.** That is the client's core requirement: every action in the
system has its own permission code, and the admin can block any one of them for
any one person without inventing a new role. Amina stays an Accountant, but
`invoices.delete` is blocked for her — the button vanishes from her screen and
the server rejects the request even if she posts to the backend directly.

The `Administrator` role is `is_super = 1` and bypasses every check, so no
combination of clicks on the permission matrix can lock all admins out.

### Permission codes

One code per protectable action, named `module.action` — the same module slug the
router uses, so a permission maps 1:1 onto a screen or an AJAX action. 55 are
seeded in `database/schema.sql`:

| Group | Codes |
|---|---|
| Dashboard | `dashboard.view` · `.view_financials` |
| Customers | `customers.view` · `.create` · `.update` · `.delete` · `.export` |
| Items | `items.view` · `.create` · `.update` · `.delete` |
| Quotes | `quotes.view` · `.create` · `.update` · `.delete` · `.change_status` · `.print` · `.convert` |
| Invoices | `invoices.view` · `.create` · `.update` · `.delete` · `.print` · `.record_payment` |
| Payments | `payments.view` · `.create` · `.update` · `.delete` · `.print` |
| Expenses | `expenses.view` · `.create` · `.update` · `.delete` · `.manage_accounts` · `.print` |
| Reports | `reports.view` · `.sales` · `.payments` · `.expenses` · `.profit_loss` · `.customer_statement` · `.export` |
| Users & access | `users.view` · `.create` · `.update` · `.delete` · `.toggle_status` · `.reset_password` · `.assign_permissions` · `roles.*` |
| System | `settings.view` · `.update` · `audit.view` |

Two are finer than plain CRUD and easy to miss: `dashboard.view_financials`
(open the dashboard *without* seeing revenue/profit figures) and
`invoices.record_payment` (the receive-payment shortcut on the invoice screen,
separate from the Payments module).

**Rule for new features:** a button is not finished until it has a row in
`permissions`, a `guard()` on the server, and a `can()` wrapper in the view.

### Seeded roles

| Role | Grants | Intended for |
|---|---:|---|
| Administrator | 55 (super) | Owner / IT — everything, always |
| Manager | 44 | All operations + reports; no user, role or settings admin |
| Accountant | 26 | Invoices, payments, expenses, reports; no financial deletes |
| Staff | 17 | Customers, items, quotes; can see invoices, cannot raise them |
| Viewer | 8 | Read-only across business data |

Any non-super role can be edited, and new roles created, from `/roles`.

### The life of a user account

1. **Created** by someone with `users.create` — name, email, phone, role, and a
   temporary password. `must_change_password = 1` is set.
2. **First sign-in** forces a new password before any page loads.
3. **Working** — on login the effective permission set is resolved once and
   cached in the session as a flat `code => true` map. The sidebar shows only
   modules they can view; buttons they lack are not rendered.
4. **Tuned** — an admin opens `/users/permissions/{id}` and flips individual
   actions to *Allow* or *Block* (with an optional note recording why).
   Changes bump a `permissions_version` counter, so the target's **live session
   picks them up without waiting for logout**.
5. **Suspended** — `status = 'inactive'` blocks sign-in and ends the session;
   the account and its history stay intact.
6. **Deleted** — a hard delete, but `created_by` on their records is
   `ON DELETE SET NULL`, so invoices and payments they entered survive.
   Prefer suspending over deleting.

Guard rails: a user cannot delete or suspend their own account, and the last
active super-admin cannot be deleted, suspended, or demoted.

### Enforcement — three layers

Only the server check is security; the other two stop the UI offering buttons
that would fail.

```php
can('invoices.delete')                 // bool — view logic
require_permission('invoices.delete')  // page guard  → 403 page + audit entry
guard('invoices.delete')               // AJAX guard  → JSON {ok:false} 403 + audit entry
```

1. **Route guard** — `autoloader()` checks the module's `view` permission before
   including any view file.
2. **Action guard** — every branch of every module's AJAX router opens with
   `guard()`. The backends under `includes/` are directly reachable files, so
   **this is the line that actually blocks a determined user**:

   ```php
   case 'delete':
       guard('customers.delete');
       ...
   ```
3. **View gating** — buttons and nav items wrap in `can()`:

   ```php
   <?php if (can('customers.create')): ?>
       <button class="btn btn-primary" data-modal="customerModal">Add customer</button>
   <?php endif; ?>
   ```

`window.APP.can` exposes the same map to `app.js` for client-side convenience —
never for security.

### Audit trail

`activity_log` records every state-changing action **and every denied attempt**
(`outcome = 'denied'`), with user, permission code, entity, IP and user agent.
Readable at `/audit` by anyone holding `audit.view`.

---

## 3. Data model (see `database/schema.sql`)

**Access control:** `users` · `roles` · `permissions` · `role_permissions` ·
`user_permissions` · `activity_log` · `login_attempts` · `password_resets`
**Business data:** `customers` · `items` · `quotations` + `quotation_items` ·
`invoices` + `invoice_items` · `payments` · `expense_accounts` + `expenses`
**Lookups:** `payment_methods` — **how** money moves, in or out (Cash, EVC,
Bank - Dahabshiil). `payments` and `expenses` both point at it, so a "by method"
report totals one set of names across the two; each user carries a default one.
Maintained on `/settings/methods`. Distinct from `expense_accounts`, which is
what an expense was **for** (Rent, Internet) — an expense carries both.
**System:** `settings`

Every action in the app maps to one permission code (`invoices.delete`,
`reports.profit_loss`, …) that an admin can grant per role or block per user —
see [`ACCESS_CONTROL_PLAN.md`](ACCESS_CONTROL_PLAN.md). Every business table
carries `created_by → users.id`.

Key relationships:
- A **quotation** has many `quotation_items`; can be **converted** to an invoice (`invoices.quotation_id`).
- An **invoice** has many `invoice_items` and many `payments`; `status` (unpaid/partial/paid) is
  derived from `amount_paid` vs `total`.
- **Payments** reduce an invoice's outstanding balance and roll up into dashboard revenue.
- **Expenses** feed the profit & loss report.

Quotes and invoices share an identical **multi-line-item form** (add/remove rows, live
subtotal → tax → total) — built once and reused: `includes/document.php` on the
server, `assets/js/document.js` in the browser. `quotation_items` and
`invoice_items` carry the same columns, per-line `discount` included, so a
converted quotation reconciles against its invoice line for line.

---

## 4. Delivery phases

> Mirrors the PDF timeline (Requirements 3d · Design 4d · Development 15d · Testing 6d · Deploy 2d).

### ✅ Phase 0 — Setup & Design system *(done)*
- Folder structure, `config`/`db`/`utilities`, shared layout (header/sidebar/footer).
- Brand palette + Tailwind tokens, component CSS, `app.js` (modals/AJAX/flash).
- **Database imported** — 18 tables including the full access-control layer:
  55 permissions, 5 roles, seeded administrator.
- Dashboard shell. **Customers module fully built** as the reference.
- Login screen + placeholders for remaining modules.

### ✅ Phase 1 — Foundational modules *(done)*
- ✅ **Items** — CRUD (service/product, unit, unit price) in `includes/item.php`
  + `items/itemPage.php` / `itemForm.php`. Search + type/status filters.
  `item_options()` feeds the quote/invoice line pickers.
- **Customers** — already complete. ⏭ The quotation/invoice history panels on
  `customerShow.php` are still the empty placeholders; wire them up next.

### ✅ Phase 2 — Quotes & Invoices (the core) *(done)*
- ✅ **Quotes** — list/create/edit/show/PDF, status flow
  (draft→sent→accepted/declined→converted). `includes/quote.php` +
  `quotes/quote{Page,Form,Show,Pdf}.php`.
- ✅ **Invoices** — the same document, so the same shape: `includes/invoice.php`
  + `invoices/invoice{Page,Form,Show,Pdf}.php`, add/edit a **full page**
  ('invoices' is in `form_page_modules()`). Two things differ from a quotation
  and they drive the module:
  1. **Status is derived, never chosen.** unpaid/partial/paid is a consequence
     of `amount_paid` vs `total` — `invoice_status()` decides it,
     `invoice_sync_status()` is the only writer, and there is deliberately no
     change_status action. *Overdue* is not stored at all: it is a view of an
     unpaid invoice past its due date (`invoice_is_overdue()`).
  2. **Money already received is a floor.** The total cannot be edited below
     `amount_paid`, and an invoice with payments cannot be deleted.
- ✅ **Convert quote → invoice** (`quotes.convert`, seeded since Phase 0). Only
  an *accepted* quotation converts; the invoice inherits the quotation's lines
  and figures verbatim — rate included — so the two reconcile to the cent, and
  the quotation is closed. Deleting the invoice reopens it.

**The shared core.** Both documents are a header plus discounted lines under one
tax rate, so that arithmetic lives once, in **`includes/document.php`**
(`document_totals()` · `document_clean_lines()` · `document_validate_lines()` ·
`document_next_number()`), with **`assets/js/document.js`** as its browser-side
twin driving the line-item editor on all four form/print screens. A money
formula copied into two modules is a formula that will eventually disagree with
itself. Module files hold only what genuinely differs.

### ✅ Phase 3 — Payments & Expenses *(done)*
- ✅ **Payments** — the receipts register: `includes/payment.php` +
  `payments/payment{Page,Form,Pdf}.php`, add/edit in a modal (a payment is six
  fields). Two rules shape the module:
  1. **`invoices.amount_paid` is a cache of `SUM(payments.amount)`, not a running
     total.** Every write ends in **`payment_sync_invoice()`**, which re-derives
     the sum from the payments table and hands over to **`invoice_sync_status()`**
     — still the only writer of `invoices.status`. Nothing ever does
     `amount_paid = amount_paid + x`. That is what makes recording, correcting,
     reversing and *moving a payment between invoices* the same operation, and
     why a failed half-write cannot leave an invoice disagreeing with its
     receipts.
  2. **A payment cannot exceed what is owed.** `payment_allowance()` is the
     balance, plus the payment's own amount when it is already against that
     invoice — so editing a receipt on a settled invoice is not refused for the
     money it is itself replacing. An overpayment is a credit, and this module
     has nowhere to hold one; refusing it is honest.

     **The amount field is that rule made visible.** It is *readonly until an
     invoice is chosen* — there is no meaningful amount before there is
     something to pay it against — and choosing one *fills in the whole
     balance*, because settling an invoice outright is what nearly every payment
     is. Type over it for a part payment, but **not past the ceiling**: the
     keystroke that would exceed it is rolled back to the last figure that
     fitted, so an impossible amount never appears in the box. An EDIT opens on
     the amount actually recorded, never refilled from the balance — only
     changing the invoice refills it. All of that is `assets/js/payments.js`
     reading `data-balance` off the picker; `payment_validate()` re-derives the
     allowance and is the check that counts.

     **The pickers offer only what is usable:** `invoice_payable_options()`
     returns invoices that still owe something and nothing else, and
     `payment_method_options()` only active methods. The one exception is
     correcting a receipt written against an invoice since settled, or on a
     method since retired — that is a single option belonging to one row, so
     payments.js injects it from the edit button's `data-invoice_*` /
     `data-method_name` attributes and drops it again on the next add. Widening
     the query instead would have put settled invoices in front of everyone
     recording a *new* payment.

  Receipts are numbered `PAY-2026-0001` off the `payment_prefix` setting through
  the shared `document_next_number()`, and **`paymentPdf.php`** prints one on
  `payments.print`, a permission this phase added (55 seeded, up from 54).
  `invoiceShow.php` now carries the receipts panel and opens the payment modal
  in place, so money is taken without leaving the invoice it settles.

  **The receipt is a voucher, not a shrunken invoice** — its own house style,
  and the one document that does not follow quotePdf/invoicePdf: an angled
  RECEIPT ribbon with the receipt's details beneath it, letterhead and payer
  facing it across a rule, **the invoice's line items under a dark header bar**,
  then PAYMENT INFO (method, reference, who took it, the amount in words) facing
  a totals stack that runs Sub Total → Tax → Invoice Total → *Amount received* →
  Balance Due, a signature line, and a full-bleed contact band. Showing what was
  billed is the point: a receipt that only says "$40.00 received" answers
  nothing six months later. Those line figures are read from the invoice LIVE,
  so a reprint always matches the invoice as it now stands.

  `FathiaPdf` grew a `$footerStyle` for it — `'line'` is the hairline the
  quotation and invoice keep, `'band'` the receipt's contact strip. One class,
  because nothing else about the page geometry differs.
- ✅ **Payment methods are data, not an ENUM.** Cash / EVC / Bank - Salaam /
  Bank - Dahabshiil — **how** money moved — were a hard-coded ENUM shared by
  `payments.method` and `expenses.method`, so adding one meant an ALTER TABLE.
  They are now the `payment_methods` table, maintained by the office on the
  **Payment methods** tab of `/settings` (`includes/paymentMethod.php`), which
  **both** payments and expenses point at by id: money leaves by the channels it
  arrives by, and a "by method" report wants one set of names across the two.

  > Not to be confused with **expense accounts** (Rent, Internet, Fuel), which
  > are what an expense was **for**. An expense carries both — the account it is
  > booked to, and the method the money left by.

  **A method is just a name.** No code, no key, no ordering: the list reads
  alphabetically, and the seeded six are a starting point to rename and retire,
  not a fixture. **Retire, don't delete** — `status` takes a method off new
  entries while every payment already on it still reads correctly and stays
  filterable; the foreign keys on the money tables are `RESTRICT`, so the
  database refuses the rest. Renaming is always safe: the name is stored in one
  place, so every document and report follows at once.
- ✅ **Each user has a default payment method** (`users.default_method_id`, set
  on the add/edit user form). Whoever takes money at the counter takes it the
  same way nearly every time, so their payment form opens on **their** method —
  which is why there is no ordering on the list itself: "which one comes first"
  is a question about the person, not about the list. Optional, and
  `ON DELETE SET NULL` — a preference is not history the way a receipt is.
- ✅ **Expenses** — the register: `includes/expense.php` +
  `expenses/expense{Page,Form}.php`, add/edit in a modal. It is the payments
  module read backwards, and the three differences are the module:
  1. **An expense answers to nobody.** A payment settles an invoice, which
     belongs to a customer; an expense settles nothing. Rent, internet,
     electricity, fuel — none of it has a customer behind it, so there is no
     `customer_id` on the table and no picker for one on the form. Nothing here
     touches an invoice's figures either, so there is no equivalent of
     `payment_sync_invoice()` and no transaction around a plain insert.
  2. **Who was paid is TYPED; what it was for is CHOSEN.** `payee` is free text
     — the landlord and the power company are not customers, and making somebody
     create a customer record before logging a fuel receipt is how a register
     ends up empty. `account_id` is a picker, because it is what every report
     groups by and typed reasons would give "Electricty", "electricity bill" and
     "Power" as three lines of the profit & loss.
  3. **No ceiling.** A payment cannot exceed what an invoice owes; nothing caps
     what a business can spend. There is no allowance to work out, server-side
     or in the browser.

  Vouchers are numbered `EXP-2026-0001` off a new `expense_prefix` setting
  through the shared `document_next_number()`. The register carries a **by
  account** breakdown under the table — the one question a list of receipts can
  never be read for.

  **`expensePdf.php`** prints the voucher on `expenses.print` (a permission of
  its own, mirroring `payments.print`), in the same house style as the receipt
  and with the amount in words for the same reason. What differs is what a
  voucher is *for*: a receipt is given to a customer as proof money came in, a
  voucher is the business's own sheet that the shop's receipt gets stapled to.
  So it is addressed to nobody, there is no balance to report — an expense
  settles nothing — and it ends in **two** signature lines: who paid it out
  (named, because the system knows) and who took it (blank, because only the
  person holding the pen can answer that).
- ✅ **Expense accounts** — the chart of reasons money goes out (Rent,
  Electricity, Internet & Airtime, Transport): `includes/expenseAccount.php` +
  the **Expense accounts** tab of `/settings`. An optional `code` for whoever
  keeps the books, a description, and a status. **Retire, don't delete** — the
  foreign key is `RESTRICT` and the backend counts usage first, so an account
  with spending behind it can only be set inactive. It is the second `list` tab,
  and the first to carry its own `perm`: `expenses.manage_accounts`, which also
  opens the route on its own (`action_perms` in `app_modules()`) so an
  Accountant reaches it without being let into the rest of Settings.

### Phase 4 — Dashboard & Reports
- Dashboard: real revenue/expense/outstanding tiles + charts (monthly trend).
- ✅ **Reports** — five of them, on the five permissions already seeded:
  **Sales** (`/reports/sales`), **Payments**, **Expenses**, **Profit & loss**
  and **Customer statement**, behind a hub at `/reports` that shows a card per
  report the user may open and a snapshot of the month.

  **One registry, five surfaces.** `report_definitions()` in
  `includes/report.php` names each report, its permission and which filters it
  takes; the hub cards, the tab strip, the toolbar, the PDF dispatcher and the
  CSV export are all driven from that one array. Adding a sixth report is a row
  there plus a view, a query function and a renderer.

  **One query, three renderings.** The screen, the PDF and the CSV call the
  same `report_*()` function with the same filters, so a printed report is by
  construction what was on screen; `report_columns()` gives the PDF and the CSV
  one column list. The HTML tables are hand-written — only they carry links to
  the invoice and status pills — and that is the one duplication kept.

  **Every report carries a period**, defaulting to this month: named presets
  (this/last month, this quarter, this/last year, all time) plus a custom
  range, resolved server-side in `report_period()` so the screen is right with
  JavaScript off. `assets/js/reports.js` only keeps the preset and the two date
  boxes from disagreeing.

  **Downloads.** `/reports/pdf/{slug}` and `/reports/csv/{slug}` take the same
  query string the screen was showing. Both are gated on `reports.export` **and**
  the individual report's permission **and** `dashboard.view_financials` — a
  report is the one thing that leaves the building in bulk, so both exports are
  written to the activity log. The PDFs share one table engine at the bottom of
  `includes/pdf.php` (letterhead, KPI boxes, a header row that repeats on every
  page, totals band); layouts live in `includes/reportPdf.php`. Landscape for
  the three wide registers, portrait for the profit & loss and the statement —
  which is the only customer-facing one, so it is addressed to them and ends on
  the receipt's contact band.

  **The two decisions worth knowing:**
  - **Sales is invoice-date basis, payments is receipt-date.** "What did we
    sell in March" and "what did we collect in March" are different questions,
    and the two disagreeing is why both reports exist.
  - **Profit & loss defaults to CASH** — income is money received — with an
    accrual toggle on the toolbar that counts what was invoiced instead. The
    screen says which is in force in words, because it changes what every
    figure on the page means.
- **Reports are NOT in `action_perms`.** Each report's view asserts its own
  permission as its first statement instead: `includes/utilities.php` cannot
  require `includes/report.php` (that one requires utilities), and these views
  are real paths on disk that a typed URL reaches without passing through
  `index.php`, so the check has to live in the file either way.

### ✅ Phase 5 — Users & granular access control *(done)*
How it works: §2. Screens, build order and test checklist:
[`ACCESS_CONTROL_PLAN.md`](ACCESS_CONTROL_PLAN.md).
- ✅ Auth hardening: `require_login()` enforced, session regeneration, idle +
  absolute timeouts, login throttling, forced password change (`auth/password.php`).
- ✅ `can()` / `require_permission()` / `guard()` (`includes/permission.php`);
  route gating in `autoloader()`, permission-filtered sidebar, 403 page.
- ✅ **Users** module — list, add/edit modal, detail, reset password,
  activate/suspend, and the per-user allow/block matrix (`/users/permissions/{id}`).
- ✅ **Roles** module — role cards + full-page permission matrix (`/roles/edit/{id}`).
- ✅ Activity log (`includes/audit.php` + `/audit`), including denied attempts.
- ✅ `guard()` + `can()` swept through the Customers module and the dashboard;
  **every module built from here on carries the same two lines** (§2).
- ✅ **Settings** (`/settings`) — organization details, tax & currency, document
  numbering and defaults. Its own sidebar entry in Administration, above Users,
  on the `settings.view` / `settings.update` pair that was already seeded:
  Manager sees the screen read-only, only Administrator can save.
  `setting_definitions()` in `includes/setting.php` is the registry that drives
  the field screens **and doubles as the whitelist** — the save action writes a
  key only when the registry knows it, so internal rows in the same table
  (`permissions_version`) can never be reached from the form.

  **Settings is TABBED, not one long form** — `setting_tabs()` is the registry,
  `includes/layout/settingTabs.php` the strip, and each tab is its own route and
  its **own save**: the save action is told which `section` it is writing, so
  pressing Save on Tax cannot touch a document prefix and a validation error on
  one tab does not hold the others hostage. Two kinds of tab:
  - **fields** — a section of `setting_definitions()`, rendered by the shared
    `includes/layout/settingSection.php` (`/settings`, `/settings/tax`,
    `/settings/documents`). **No explanatory text under a field** — label,
    input, and that is all; `placeholder` is the only hint left.
  - **list** — a managed lookup TABLE with its own add/edit/delete backend, not
    key/value settings at all: **Payment methods** (`/settings/methods`) and
    **Expense accounts** (`/settings/accounts`). Adding one is a row in
    `setting_tabs()` plus a view and a backend — and a tab may carry its own
    `perm`, which Expense accounts does: `expenses.manage_accounts`, because the
    chart of accounts belongs to whoever runs expenses rather than to whoever
    sets the tax rate. A tab's `perm` also opens its route on its own, through
    `action_perms` in `app_modules()`; without that, a permission an Accountant
    is explicitly granted would sit behind a `settings.view` they do not hold.

> **Scope note:** the signed-off PDF lists 8 modules and never mentions user
> management, so this phase is added scope — roughly 20 development days rather
> than the quoted 15. Confirm with the client.

### Phase 6 — Testing & Deploy
- Cross-browser/device testing, validation & edge cases, bug fixes.
- Permission test sweep (checklist in `ACCESS_CONTROL_PLAN.md` §7).
- Compile Tailwind for production (replace CDN), deploy, staff training, 30-day support.

---

## 5. Local setup

```bash
# 1. Create the database + tables + seed data (safe to re-run; adds only what's missing)
mysql -u root -p < database/schema.sql
# …to rebuild from scratch instead (DESTRUCTIVE — dump first):
# mysql -u root -p < database/reset.sql && mysql -u root -p < database/schema.sql

# 2. Point config at your DB (includes/config.php: DB_* and BASE_URL)

# 3. Serve (built-in server for dev, or drop into htdocs on XAMPP/MAMP)
php -S localhost:8000
```
Then open `http://localhost:8000` (adjust `BASE_URL` to `''` when using the built-in server at the web root).

Default sign-in: **admin@fathiaevents.com / Admin@123** — a new password is
forced before any page loads on first sign-in.

### Which MySQL? (the phpMyAdmin gotcha)

This machine can run **two** database servers, and they do not share data:

| Server | Port | Data directory | Managed by |
|---|---|---|---|
| XAMPP MySQL | **3306** | `xamppfiles/var/mysql` | **phpMyAdmin** ← the default |
| Private MariaDB (`./start.sh`) | 3307 | `~/.local/share/fathia-mysql` | CLI only |

`DB_PORT` in `includes/config.php` is **3306**, so the app and phpMyAdmin see the
same database. If a database imported from the terminal does not appear in
phpMyAdmin, it went into the 3307 instance — re-import against `-P 3306`.
`./start.sh` still launches the private server for `php -S` work; only switch
`DB_PORT` to 3307 if you deliberately want that isolated copy.

---

## 6. Open decisions (confirm with client)
- **Currency** — `$`/USD. Now changed on **/settings**, not in code: `money()`
  reads the `currency` row through `app_currency()`, and `CURRENCY` in
  `config.php` is only the fallback for screens with no database (login, CLI).
- **Tax** — default VAT 16%, set on **/settings** (`DEFAULT_TAX_RATE` is the
  fallback); should it be per-line or per-document? (currently per-document).
- **Numbering** — `INV-2026-0001` / `QUO-2026-0001` format; the prefixes are on
  **/settings**, the yearly reset is in code (`quote_next_number()`) — confirm
  the cadence.
- **Print/PDF** — settled: TCPDF only. There is no HTML print view; the PDF
  opens in the browser's viewer and is printed or saved from there.
