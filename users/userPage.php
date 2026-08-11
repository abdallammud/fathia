<?php
/**
 * Users — list page (the module landing page).
 * Toolbar (search + role/status filters + Add), the staff table, and the shared
 * add/update modal (userForm.php). Every button is wrapped in can(), so people
 * are never offered an action the server would refuse.
 */
require_once __DIR__ . '/../includes/user.php';

$search = input('q', '', 'GET');
$roleId = input('role', '', 'GET');
$status = input('status', '', 'GET');

$page = page_number();
[$rows, $total] = user_list($conn, $search, $roleId, $status, PER_PAGE, page_offset($page));
$roles = role_options($conn);

$page_title   = 'Users';
$active_menu  = 'users';
$admin_tab    = 'users';
$page_scripts = [asset('js/users.js')];
require_once __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/adminTabs.php';
?>

<!-- Toolbar -->
<div class="card mb-5">
    <div class="card-pad flex flex-col sm:flex-row sm:items-center gap-3">
        <form method="get" class="flex flex-1 flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[12rem] max-w-md">
                <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
                <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search name, email, phone…" class="form-input pl-9">
            </div>
            <select name="role" class="form-select w-44" data-autosubmit>
                <option value="">All roles</option>
                <?php foreach ($roles as $r): ?>
                    <option value="<?= (int)$r['id'] ?>" <?= (string)$roleId === (string)$r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="form-select w-40" data-autosubmit>
                <option value="">All statuses</option>
                <option value="active"   <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Suspended</option>
            </select>
            <button class="btn btn-secondary btn-sm">Filter</button>
        </form>

        <?php if (can('users.create')): ?>
            <button class="btn btn-primary ml-auto js-add-user" data-modal="userModal">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add user
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Table -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Staff accounts</h3>
        <span class="badge badge-muted ml-2"><?= number_format($total) ?></span>
        <!-- Roles live one tab across, so no "Manage roles" shortcut here. -->
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Name</th><th>Role</th><th>Phone</th><th>Last sign-in</th>
                    <th>Status</th><th class="text-right align-right">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($rows): foreach ($rows as $u):
                $isMe   = (int)$u['id'] === auth_id();
                $locked = !empty($u['role_is_super']) && !is_super();   // only a super admin edits a super admin
            ?>
                <tr>
                    <td>
                        <a href="<?= url('users', 'view', (int)$u['id']) ?>" class="font-medium text-brand-700 hover:underline"><?= e($u['name']) ?></a>
                        <?php if ($isMe): ?><span class="badge badge-info ml-1">You</span><?php endif; ?>
                        <div class="text-xs text-muted"><?= e($u['email']) ?></div>
                    </td>
                    <td>
                        <?php if ($u['role_name']): ?>
                            <span class="badge <?= !empty($u['role_is_super']) ? 'badge-info' : 'badge-muted' ?>"><?= e($u['role_name']) ?></span>
                        <?php else: ?>
                            <span class="text-muted">No role</span>
                        <?php endif; ?>
                        <?php if ((int)$u['override_count'] > 0): ?>
                            <div class="text-[11px] text-brand-400 mt-1"><?= (int)$u['override_count'] ?> override<?= (int)$u['override_count'] === 1 ? '' : 's' ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?= e($u['phone']) ?: '<span class="text-muted">—</span>' ?></td>
                    <td class="text-muted"><?= $u['last_login_at'] ? fdate($u['last_login_at'], DATETIME_FMT) : 'Never' ?></td>
                    <td>
                        <?= status_badge($u['status']) ?>
                        <?php if ((int)$u['must_change_password'] === 1): ?>
                            <div class="text-[11px] text-muted mt-1">Password change pending</div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <a href="<?= url('users', 'view', (int)$u['id']) ?>" class="btn btn-ghost btn-icon" title="View">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </a>

                           

                            <?php if (can('users.update') && !$locked): ?>
                                <button class="btn btn-ghost btn-icon js-edit-user" title="Edit"<?= user_edit_attrs($u) ?>>
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                </button>
                            <?php endif; ?>

                            <?php if (can('users.reset_password') && !$locked): ?>
                                <button class="btn btn-ghost btn-icon js-reset-password" title="Reset password"
                                    data-modal="resetPasswordModal"
                                    data-id="<?= (int)$u['id'] ?>"
                                    data-name="<?= e($u['name']) ?>">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                                </button>
                            <?php endif; ?>

                            <?php if (can('users.toggle_status') && !$isMe && !$locked): ?>
                                <form action="<?= BASE_URL ?>/includes/user.php" method="post" class="inline" data-ajax>
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                    <?php $suspend = $u['status'] === 'active'; ?>
                                    <button class="btn btn-ghost btn-icon <?= $suspend ? 'text-amber-600' : 'text-emerald-600' ?>"
                                            title="<?= $suspend ? 'Suspend' : 'Reactivate' ?>"
                                            data-confirm-title="<?= $suspend ? 'Suspend ' . e($u['name']) . '?' : 'Reactivate ' . e($u['name']) . '?' ?>"
                                            data-confirm="<?= $suspend
                                                ? 'They will be signed out immediately and blocked from signing in. Their history is kept.'
                                                : 'They will be able to sign in again with their existing password.' ?>"
                                            data-confirm-ok="<?= $suspend ? 'Suspend' : 'Reactivate' ?>"
                                            data-confirm-style="<?= $suspend ? 'danger' : 'primary' ?>"
                                            data-confirm-icon="<?= $suspend ? 'warning' : 'question' ?>">
                                        <?php if ($suspend): ?>
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                        <?php else: ?>
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        <?php endif; ?>
                                    </button>
                                </form>
                            <?php endif; ?>

                            <?php if (can('users.delete') && !$isMe && !$locked): ?>
                                <form action="<?= BASE_URL ?>/includes/user.php" method="post" class="inline" data-ajax>
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                    <button class="btn btn-ghost btn-icon text-red-600" title="Delete"
                                            data-confirm-title="Delete <?= e($u['name']) ?>?"
                                            data-confirm="This cannot be undone. Suspending keeps their history and is usually the better choice."
                                            data-confirm-ok="Delete user">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M1 7h22M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3"/></svg>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; else: ?>
                <tr><td colspan="6">
                    <div class="empty">
                        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM6 21v-1a6 6 0 0112 0v1"/></svg>
                        <p class="mb-3">No users found<?= $search ? ' for “' . e($search) . '”' : '' ?>.</p>
                        <?php if (can('users.create')): ?>
                            <button class="btn btn-primary btn-sm js-add-user" data-modal="userModal">Add a user</button>
                        <?php endif; ?>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php $pg = ['total' => $total, 'page' => $page, 'label' => 'users'];
          require __DIR__ . '/../includes/layout/pagination.php'; ?>
</div>

<?php require __DIR__ . '/userForm.php'; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
