# Users & Granular Access Control — Plan

How Fathia Events staff accounts work, and how **every single action** in the
system is tied to a named permission an administrator can grant or block.

Companion to [`BUILD_PLAN.md`](BUILD_PLAN.md). Schema lives in
[`database/schema.sql`](database/schema.sql) (already imported).

---

## 1. The model in one paragraph

A **user** has one **role**. A role holds a set of **permissions**. On top of
that, a user can carry **per-user overrides** that allow or *deny* individual
permissions. The resolution rule is:

```
effective(user) = is_super ? EVERY permission
                : (role grants  ∪  user "allow" overrides)  −  user "deny" overrides
```

**Deny always wins.** That is the "block this one action for this one person"
switch the client asked for: Amina is an Accountant, but the admin ticks
*Block* on `invoices.delete`, and from that moment the delete button disappears
from her screen and the server refuses the request even if she forges it.

The `Administrator` role is `is_super = 1` and bypasses all checks. This is
deliberate: it makes it impossible to lock every administrator out of the
system by mis-clicking the permission matrix.

### Tables

| Table | Holds |
|---|---|
| `permissions` | The registry — one row per protectable action (56 seeded). |
| `roles` | Named permission bundles. `is_system` = undeletable, `is_super` = bypass. |
| `role_permissions` | Which permissions each role grants. |
| `users` | Accounts: name, email, phone, hash, `role_id`, status, `must_change_password`, `last_login_at/ip`. |
| `user_permissions` | Per-user `allow` / `deny` overrides, with a `note` for *why*. |
| `activity_log` | Audit trail: who did what, when, from which IP — including **denied** attempts. |
| `login_attempts` | Failed-login throttling / lockout. |
| `password_resets` | Hashed, single-use, expiring reset tokens. |

Every business table also carries `created_by → users.id`, so each record
answers "who entered this?" and a future *own-records-only* scope is a `WHERE`
clause away.

---

## 2. The permission registry

Codes are `module.action` — the same `module` slug the router already uses in
`app_modules()`, so a permission maps 1:1 onto a screen or an AJAX action.

| Group | Codes |
|---|---|
| **Dashboard** | `dashboard.view`, `dashboard.view_financials` |
| **Customers** | `customers.view` · `.create` · `.update` · `.delete` · `.export` |
| **Items** | `items.view` · `.create` · `.update` · `.delete` |
| **Quotes** | `quotes.view` · `.create` · `.update` · `.delete` · `.change_status` · `.print` · `.convert` |
| **Invoices** | `invoices.view` · `.create` · `.update` · `.delete` · `.print` · `.record_payment` |
| **Payments** | `payments.view` · `.create` · `.update` · `.delete` |
| **Expenses** | `expenses.view` · `.create` · `.update` · `.delete` · `.manage_accounts` · `.print` |
| **Reports** | `reports.view` · `.sales` · `.payments` · `.expenses` · `.profit_loss` · `.customer_statement` · `.export` |
| **Users & access** | `users.view` · `.create` · `.update` · `.delete` · `.toggle_status` · `.reset_password` · `.assign_permissions` · `roles.view` · `.create` · `.update` · `.delete` |
| **System** | `settings.view` · `settings.update` · `audit.view` |

Two of these are finer than plain CRUD and worth calling out:

- `dashboard.view_financials` — a user can open the dashboard without seeing
  revenue, profit or outstanding balances. Useful for front-desk staff.
- `invoices.record_payment` — the "Receive payment" shortcut on the invoice
  screen, separate from full access to the Payments module.

**Rule for new features:** a new button is not finished until it has a row in
`permissions`, a `can()` check on the server, and a `can()` wrapper in the view.

### Seeded roles

| Role | Grants | Intent |
|---|---:|---|
| Administrator | 55 (super) | Owner / IT. Everything, always. |
| Manager | 44 | All operations + all reports; no user, role or settings admin. |
| Accountant | 26 | Invoices, payments, expenses, reports. No deletes of financial documents. |
| Staff | 17 | Customers, items, quotes. Can see invoices, cannot raise or delete them. |
| Viewer | 8 | Read-only across business data. |

Roles are a starting point, not a straitjacket — the admin can edit any
non-super role's permissions, create new ones, or override per user.

---

## 3. Enforcement — three layers, one source of truth

The **server check is the only one that provides security**; the other two
exist so the UI does not offer people buttons that will fail.

### Layer 1 — Session bootstrap (`includes/auth.php`)

On successful login, resolve the user's effective permission set once and cache
it in the session as a flat `code => true` map (~50 keys, cheap). Re-resolve on
role/permission change and on a periodic version check — a `permissions_version`
counter bumped whenever any role or override changes forces live sessions to
recompute, so a block takes effect without waiting for logout.

```php
can('invoices.delete')            // bool — for view logic
require_permission('invoices.delete')  // page guard: 403 page + audit log
guard('invoices.delete')          // AJAX guard: JSON {ok:false} + 403 + audit log
```

### Layer 2 — Page guards (front controller)

`autoloader()` maps a route to a module; before including the view it asserts
the module's `view` permission. Deep links (`/invoices/view/7`) are covered by
the same check, so URL-typing gets a proper 403 page rather than data.

`require_login()` in `includes/layout/header.php` — currently a permissive stub
— starts enforcing: no session → `auth/login.php`; inactive user → forced sign
out; `must_change_password` → redirect to the change-password screen.

### Layer 3 — Action guards (AJAX routers)

Each module backend (`includes/customer.php` and its siblings) already switches
on `action`. Every branch gets one line at the top:

```php
case 'delete':
    guard('customers.delete');
    ...
```

This is the line that actually blocks a determined user, since the AJAX
endpoints are directly reachable files. **No branch ships without it.**

### View gating

Buttons, table action columns and sidebar entries wrap in `can()`:

```php
<?php if (can('customers.create')): ?>
    <button class="btn btn-primary" data-modal="customerModal">Add customer</button>
<?php endif; ?>
```

The sidebar filters itself to modules the user can view, so a blocked module
simply is not there. `window.APP.can` exposes the same map to `app.js` for
client-side niceties — never for security.

---

## 4. Screens to build

| Screen | File | Notes |
|---|---|---|
| Users list | `users/userPage.php` | Search, role filter, status toggle, "Permissions" action per row. |
| Add/edit user | `users/userForm.php` | Modal, following the customers pattern: name, email, phone, role, status, password (create only). |
| User detail | `users/userShow.php` | Profile, role, effective permissions, recent activity from `activity_log`. |
| **Permission overrides** | `users/userPermissions.php` | The core screen — see below. |
| Roles list | `roles/rolePage.php` | Role cards with grant counts; system roles marked. |
| Role permission matrix | `roles/roleForm.php` | Grouped checkboxes, "select all in group", live count. |
| My profile | `users/profilePage.php` | Own name/phone/password. Needs no permission. |
| Activity log | `audit/auditPage.php` | Filter by user, module, outcome, date. Gated by `audit.view`. |
| Settings | `settings/settingPage.php` | Organization details, tax & currency, document numbering (drives `settings`). Gated by `settings.view`; read-only without `settings.update`. |

Backends: `includes/user.php`, `includes/role.php`, `includes/permission.php`,
`includes/auth.php`, `includes/audit.php`, `includes/setting.php` — same shape
as `includes/customer.php` (data functions + POST action router returning JSON).

### The permission-override screen

The screen that makes the feature tangible. For the selected user, list every
permission grouped by module, each row showing three states:

```
Customers
  View customers      [ Inherit (Allowed) ▾ ]   from role: Staff
  Add customers       [ Inherit (Allowed) ▾ ]
  Edit customers      [ Allow            ▾ ]   ← extra grant
  Delete customers    [ Block            ▾ ]   ← deny override, reason: "trial period"
```

- **Inherit** — no row in `user_permissions`; whatever the role says, with the
  resolved outcome shown in grey so the admin is never guessing.
- **Allow** — `effect = 'allow'`; grants an action the role lacks.
- **Block** — `effect = 'deny'`; wins over the role. Optional `note`.

A **Block everything / Reset to role** pair at the top handles the common cases
fast. Changes bump `permissions_version` so the target user's live session picks
them up immediately.

---

## 5. Authentication hardening (same phase) — ✅ built

All of the following are live in `includes/auth.php` + `includes/config.php`:

- Enforce `require_login()`; regenerate the session id on login
  (`session_regenerate_id(true)`) to close session-fixation.
- Session cookie flags: `HttpOnly`, `SameSite=Lax`, `Secure` whenever the
  request is over HTTPS; a named cookie scoped to `BASE_URL`.
- Idle timeout (`SESSION_IDLE_TIMEOUT`, 30 min) and absolute lifetime
  (`SESSION_MAX_LIFETIME`, 12 h) — both configurable, 0 disables.
- Throttle via `login_attempts`: 5 failures against an email, or 5 from an IP,
  inside 15 minutes → locked until the window clears (the two counts are kept
  separate). Login errors stay generic ("Invalid email or password").
- `must_change_password` forces a change before anything else loads.
- Password rules: minimum 8 characters with letters and numbers,
  `password_hash()` bcrypt, `password_needs_rehash()` upgrade on login.
- CSRF token verified on every write, in every new router.
- Self-protection guards: a user cannot delete or suspend their own account, and
  the last active super-admin cannot be deleted, suspended, or demoted.

---

## 6. Build order

| Step | Work | Depends on |
|---|---|---|
| **1** ✅ | Schema + permission registry + roles + seeded admin — **imported** | — |
| **2** ✅ | `includes/permission.php` + `includes/auth.php`: resolution, `can()`, `require_permission()`, `guard()`, session bootstrap | 1 |
| **3** ✅ | Enforce login: `require_login()`, session hardening, throttling, forced password change (`auth/password.php`) | 2 |
| **4** ✅ | Route + sidebar gating in `autoloader()` / `sidebar.php`; 403 page | 2 |
| **5** ✅ | Users module (`users/userPage · userForm · userShow · profilePage`) | 2–4 |
| **6** ✅ | Roles module + permission matrix (`roles/rolePage · roleForm`) | 5 |
| **7** ✅ | Per-user override screen (`users/userPermissions.php`) — *the granular switch* | 5–6 |
| **8** ◐ | `guard()` into every existing AJAX router branch + `can()` around every button — **done for Customers + Dashboard**; a checklist item on each module still to be built | 2 |
| **9** ✅ | Audit log writing (`includes/audit.php`) + viewer (`audit/auditPage.php`) | 2 |
| **10** ✅ | Settings screen (`settings/settingPage.php` + `includes/setting.php`, drives the `settings` table) | 2 |

Steps 2–4 are the foundation; 5–7 are the visible feature; 8 is the sweep that
makes the promise true everywhere. Step 8 also applies to every module built
after this — it is a checklist item on each of them, not a one-off.

**Where the version counter lives:** `settings.permissions_version`, bumped by
`bump_permissions_version()` on every role/override/user-role change.
`auth_sync()` compares it against the session copy on each request, so a change
lands in an open session without a re-login. It shares a table with the settings
the admin edits, but not a code path: `setting_definitions()` is the whitelist
the save action works from, and `permissions_version` is deliberately not in it,
so the Settings screen can neither show it nor write it.

Estimated **5–6 working days**, which extends the PDF's 15-day development
window to roughly 20; worth flagging to the client as scope added beyond the
signed-off scope document, which did not mention user management.

---

## 7. Test checklist

Ticked items were verified end-to-end against the customers module with a Staff
account; the rest need the remaining modules (or a second admin) to exercise.

- [ ] Each of the 55 permissions blocks its action when denied — server side, by
      POSTing directly to `includes/<module>.php` with the button hidden.
      *(Verified for `customers.create`/`.delete`; repeat per module as they land.)*
- [x] Deny beats a role grant; allow supplements a role that lacks it.
- [x] Sidebar and buttons match effective permissions exactly (nothing shown
      that would 403, nothing hidden that would work).
- [x] Blocking a permission takes effect in an already-open session.
- [x] Suspended user is signed out and cannot log back in.
- [x] Last super-admin cannot be deleted, suspended, or demoted.
- [ ] Deleting a role reassigns or blocks while users still hold it.
      *(Server refuses with a count; needs a UI pass for reassignment.)*
- [x] Denied attempts land in `activity_log` with `outcome = 'denied'`.
- [x] Lockout triggers after 5 failed logins and clears after the window.
- [x] Direct URL access to a blocked module returns 403, not data.

---

## 8. Deliberate non-goals (v1)

- **Record-level scoping** ("only quotes I created") — `created_by` is in place,
  but no scope column on permissions yet. Add when the client asks.
- **Multiple roles per user** — one role plus overrides covers the observed need
  and keeps the matrix comprehensible. `user_permissions` absorbs the exceptions.
- **Field-level permissions** — beyond `dashboard.view_financials`, no per-field
  masking.
- **Time-boxed permissions** — an expiry column on `user_permissions` would
  handle "block until the audit finishes"; skipped for now.

---

## 9. Open questions for the client

1. Do the seeded roles match how the team actually works, or should we name
   them after real positions before training?
2. Should `Manager` be able to delete invoices and payments, or only void them?
   (Deleting financial records is normally restricted.)
3. Do we need self-service password reset by email, or is admin reset enough?
   Email reset needs SMTP credentials from the host.
4. Who are the initial staff accounts (name, email, role)? Needed for go-live.
