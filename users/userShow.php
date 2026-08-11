<?php
/**
 * User — detail view.
 * Profile, role, the RESOLVED permission set (role grants ± overrides, exactly
 * what the server will enforce) and recent activity from the audit trail.
 */
require_once __DIR__ . '/../includes/user.php';

$id   = (int) input('id', 0, 'GET');
$user_row = $id ? user_find($conn, $id) : null;

if (!$user_row) {
    set_flash('error', 'User not found.');
    redirect(url('users'));
}

$isSuperUser = !empty($user_row['role_is_super']);
$manageable  = user_is_manageable($user_row);   // only a super admin edits a super admin
$effective   = resolve_permissions($conn, $id);
$overrides   = user_overrides($conn, $id);
$groups      = permission_groups($conn);
$roleGrants  = $user_row['role_id'] ? role_permission_codes($conn, (int) $user_row['role_id']) : [];
$activity    = can('audit.view') ? audit_for_user($conn, $id, 12) : [];

$page_title   = $user_row['name'];
$active_menu  = 'users';
$page_scripts = [asset('js/users.js')];   // drives the modals in userForm.php
require_once __DIR__ . '/../includes/layout/header.php';
?>

<!-- Breadcrumb -->
<nav class="text-sm text-muted mb-4">
    <a href="<?= url('users') ?>" class="hover:text-brand-700">Users</a>
    <span class="mx-1">/</span>
    <span class="text-brand-800"><?= e($user_row['name']) ?></span>
</nav>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">

    <!-- Profile card -->
    <div class="card card-pad">
        <div class="flex items-center gap-3 mb-4">
            <div class="w-14 h-14 rounded-full bg-brand-700 text-white grid place-items-center text-xl font-semibold">
                <?= e(strtoupper(substr($user_row['name'], 0, 1))) ?>
            </div>
            <div>
                <h2 class="text-lg font-semibold text-brand-800"><?= e($user_row['name']) ?></h2>
                <p class="text-sm text-muted"><?= e($user_row['role_name'] ?? 'No role') ?></p>
                <div class="mt-1"><?= status_badge($user_row['status']) ?></div>
            </div>
        </div>

        <dl class="space-y-3 text-sm">
            <div class="flex gap-3"><dt class="w-28 text-muted shrink-0">Email</dt><dd class="text-brand-900 break-all"><?= e($user_row['email']) ?></dd></div>
            <div class="flex gap-3"><dt class="w-28 text-muted shrink-0">Phone</dt><dd class="text-brand-900"><?= e($user_row['phone']) ?: '—' ?></dd></div>
            <?php // The method their payment form opens on. A since-retired one
                  // is shown as such: it no longer applies, and "why does it not
                  // pre-fill any more" should be answerable from this screen. ?>
            <div class="flex gap-3">
                <dt class="w-28 text-muted shrink-0">Pays by</dt>
                <dd class="text-brand-900">
                    <?= e($user_row['default_method_name'] ?? '') ?: '<span class="text-muted">No default</span>' ?>
                    <?php if (!empty($user_row['default_method_name']) && ($user_row['default_method_status'] ?? '') !== 'active'): ?>
                        <span class="text-muted">(retired)</span>
                    <?php endif; ?>
                </dd>
            </div>
            <?php // No "Last IP" row: it is still recorded on the user and on
                  // every audit entry, but an address is not something anyone
                  // manages a staff account by — the Activity log is where it
                  // belongs, and that is where it stayed. ?>
            <div class="flex gap-3"><dt class="w-28 text-muted shrink-0">Last sign-in</dt><dd class="text-brand-900"><?= $user_row['last_login_at'] ? fdate($user_row['last_login_at'], DATETIME_FMT) : 'Never' ?></dd></div>
            <div class="flex gap-3"><dt class="w-28 text-muted shrink-0">Added</dt><dd class="text-brand-900"><?= fdate($user_row['created_at']) ?></dd></div>
            <?php if ($user_row['created_by_name']): ?>
                <div class="flex gap-3"><dt class="w-28 text-muted shrink-0">Added by</dt><dd class="text-brand-900"><?= e($user_row['created_by_name']) ?></dd></div>
            <?php endif; ?>
        </dl>

        <?php if ((int) $user_row['must_change_password'] === 1): ?>
            <div class="mt-4"><span class="badge badge-warning">Password change pending</span></div>
        <?php endif; ?>

        <!-- Same modal as the user list — userForm.php is included below and
             user_edit_attrs() supplies the payload it fills itself from. -->
        <div class="mt-5 space-y-2">
            <?php if (can('users.update') && $manageable): ?>
                <button class="btn btn-primary btn-sm w-full justify-center js-edit-user"<?= user_edit_attrs($user_row) ?>>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    Edit user
                </button>
            <?php endif; ?>

            <?php if (can('users.reset_password') && $manageable): ?>
                <button class="btn btn-secondary btn-sm w-full justify-center js-reset-password"
                        data-modal="resetPasswordModal"
                        data-id="<?= $id ?>"
                        data-name="<?= e($user_row['name']) ?>">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                    Reset password
                </button>
            <?php endif; ?>

            <!-- <?php if (can('users.assign_permissions') && !$isSuperUser): ?>
                <a href="<?= url('users', 'permissions', $id) ?>" class="btn btn-ghost btn-sm w-full justify-center">
                    Allow / block single actions
                </a>
            <?php endif; ?> -->

            <a href="<?= url('users') ?>" class="btn btn-secondary btn-sm w-full justify-center">Back to list</a>
        </div>
    </div>

    <div class="lg:col-span-2 space-y-4">

        <!-- Effective permissions -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Effective permissions</h3>
                <span class="badge badge-muted ml-2"><?= $isSuperUser ? 'All' : count($effective) ?></span>
                <?php if ($overrides): ?>
                    <span class="badge badge-warning ml-2"><?= count($overrides) ?> override<?= count($overrides) === 1 ? '' : 's' ?></span>
                <?php endif; ?>
            </div>

            <?php if ($isSuperUser): ?>
                <div class="card-pad text-sm text-muted">
                    Holds <strong class="text-brand-800"><?= e($user_row['role_name']) ?></strong> — every permission.
                </div>
            <?php else: ?>
                <div class="card-pad space-y-5">
                    <?php foreach ($groups as $groupLabel => $perms): ?>
                        <div>
                            <h4 class="text-xs font-semibold uppercase tracking-wider text-muted mb-2"><?= e($groupLabel) ?></h4>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1.5">
                                <?php foreach ($perms as $p):
                                    $has      = isset($effective[$p['code']]);
                                    $override = $overrides[$p['code']] ?? null;
                                ?>
                                    <div class="flex items-start gap-2 text-sm">
                                        <?php if ($has): ?>
                                            <svg class="w-4 h-4 mt-0.5 shrink-0 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                        <?php else: ?>
                                            <svg class="w-4 h-4 mt-0.5 shrink-0 text-brand-200" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                        <?php endif; ?>
                                        <span class="<?= $has ? 'text-brand-900' : 'text-muted' ?>">
                                            <?= e($p['label']) ?>
                                            <?php if ($override && $override['effect'] === 'deny'): ?>
                                                <span class="badge badge-danger ml-1">Blocked</span>
                                            <?php elseif ($override && $override['effect'] === 'allow'): ?>
                                                <span class="badge badge-success ml-1">Extra</span>
                                            <?php endif; ?>
                                            <?php if ($override && $override['note']): ?>
                                                <span class="block text-[11px] text-muted"><?= e($override['note']) ?></span>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>

                   
                </div>
            <?php endif; ?>
        </div>

        <!-- Recent activity -->
        <?php if (can('audit.view')): ?>
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Recent activity</h3>
                    <?php // url_query(), NOT url('audit') . '?user=…' — without pretty
                          // URLs url() already ends in a query string, and the second
                          // '?' turned the filter into part of the menu value, so this
                          // link opened the log on EVERYBODY's activity. ?>
                    <a href="<?= e(url_query('audit', '', null, ['user' => $id])) ?>" class="btn btn-ghost btn-sm ml-auto">View all</a>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>When</th><th>Action</th><th>Permission</th><th>Outcome</th></tr></thead>
                        <tbody>
                        <?php if ($activity): foreach ($activity as $a): ?>
                            <tr class="<?= $a['outcome'] === 'denied' ? 'bg-red-50/40' : '' ?>">
                                <td class="text-muted whitespace-nowrap"><?= fdate($a['created_at'], DATETIME_FMT) ?></td>
                                <td><?= e($a['description']) ?></td>
                                <td><code class="text-xs text-brand-400"><?= e($a['permission']) ?: '—' ?></code></td>
                                <td><?= audit_outcome_badge($a['outcome']) ?></td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="4"><div class="empty"><p>Nothing recorded for <?= e($user_row['name']) ?> yet.</p></div></td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/userForm.php'; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
