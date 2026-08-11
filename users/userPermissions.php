<?php
/**
 * Per-user permission overrides — the screen that makes the feature tangible.
 * ---------------------------------------------------------------------------
 * Every permission in the system, grouped by module, each on a three-state
 * switch:
 *
 *   Inherit — no override; whatever the role says (the outcome is spelled out
 *             in grey so the administrator is never guessing).
 *   Allow   — grant an action the role does not include.
 *   Block   — deny it even though the role grants it. BLOCK ALWAYS WINS.
 *
 * Saving bumps permissions_version, so the change reaches the target's open
 * session on their very next request — no waiting for a logout.
 */
require_once __DIR__ . '/../includes/user.php';

require_permission('users.assign_permissions');

$id       = (int) input('id', 0, 'GET');
$user_row = $id ? user_find($conn, $id) : null;

if (!$user_row) {
    set_flash('error', 'User not found.');
    redirect(url('users'));
}
if (!user_is_manageable($user_row)) {
    render_forbidden('Only a super administrator can change an administrator account.');
}
if (!empty($user_row['role_is_super'])) {
    set_flash('info', $user_row['name'] . ' holds a super-administrator role, which bypasses every permission check. Overrides would have no effect.');
    redirect(url('users', 'view', $id));
}

$groups     = permission_groups($conn);
$roleGrants = $user_row['role_id'] ? role_permission_codes($conn, (int) $user_row['role_id']) : [];
$overrides  = user_overrides($conn, $id);

$page_title   = 'Permissions · ' . $user_row['name'];
$active_menu  = 'users';
$page_scripts = [asset('js/users.js')];
require_once __DIR__ . '/../includes/layout/header.php';
?>

<!-- Breadcrumb -->
<nav class="text-sm text-muted mb-4">
    <a href="<?= url('users') ?>" class="hover:text-brand-700">Users</a>
    <span class="mx-1">/</span>
    <a href="<?= url('users', 'view', $id) ?>" class="hover:text-brand-700"><?= e($user_row['name']) ?></a>
    <span class="mx-1">/</span>
    <span class="text-brand-800">Permissions</span>
</nav>

<form id="permissionsForm" action="<?= BASE_URL ?>/includes/user.php" method="post" data-ajax>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_permissions">
    <input type="hidden" name="id" value="<?= $id ?>">

    <!-- Header / bulk actions -->
    <div class="card mb-5">
        <div class="card-pad flex flex-col lg:flex-row lg:items-center gap-4">
            <div class="min-w-0">
                <h2 class="text-lg font-semibold text-brand-800"><?= e($user_row['name']) ?></h2>
                <p class="text-sm text-muted">
                    Role: <span class="badge badge-muted"><?= e($user_row['role_name'] ?? 'No role') ?></span>
                    <span class="mx-1">·</span><?= count($roleGrants) ?> permissions from the role
                    <span class="mx-1">·</span><span id="overrideCount"><?= count($overrides) ?></span> override(s)
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 lg:ml-auto">
                <button type="button" class="btn btn-secondary btn-sm" id="btnInheritAll">Reset to role</button>
                <button type="button" class="btn btn-secondary btn-sm" id="btnBlockAll">Block everything</button>
                <button type="submit" class="btn btn-primary btn-sm">Save changes</button>
            </div>
        </div>
        <div class="px-6 pb-5 -mt-1">
            <p class="text-xs text-muted">
                <strong class="text-brand-800">Block</strong> always beats the role — the button disappears from their
                screen and the server refuses the request even if they post to it directly.
                <strong class="text-brand-800">Allow</strong> grants a single extra action without inventing a new role.
                Changes take effect immediately, even on an open session.
            </p>
        </div>
    </div>

    <!-- The matrix -->
    <div class="space-y-4">
        <?php foreach ($groups as $groupLabel => $perms): ?>
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><?= e($groupLabel) ?></h3>
                    <div class="ml-auto flex items-center gap-1">
                        <button type="button" class="btn btn-ghost btn-sm js-group-set" data-value="inherit" data-group="<?= e($groupLabel) ?>">Inherit all</button>
                        <button type="button" class="btn btn-ghost btn-sm js-group-set" data-value="allow"   data-group="<?= e($groupLabel) ?>">Allow all</button>
                        <button type="button" class="btn btn-ghost btn-sm js-group-set text-red-600" data-value="deny" data-group="<?= e($groupLabel) ?>">Block all</button>
                    </div>
                </div>

                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th class="w-1/2">Action</th>
                                <th class="w-40">Setting</th>
                                <th>Result</th>
                                <th class="w-1/4">Reason (optional)</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($perms as $p):
                            $pid      = (int) $p['id'];
                            $fromRole = isset($roleGrants[$p['code']]);
                            $override = $overrides[$p['code']] ?? null;
                            $current  = $override['effect'] ?? 'inherit';
                        ?>
                            <tr data-group="<?= e($groupLabel) ?>">
                                <td>
                                    <div class="font-medium text-brand-900"><?= e($p['label']) ?></div>
                                    <div class="text-xs text-muted"><?= e($p['description']) ?></div>
                                    <code class="text-[11px] text-brand-400"><?= e($p['code']) ?></code>
                                </td>
                                <td>
                                    <select name="effect[<?= $pid ?>]" class="form-select js-effect" data-from-role="<?= $fromRole ? 1 : 0 ?>">
                                        <option value="inherit" <?= $current === 'inherit' ? 'selected' : '' ?>>Inherit</option>
                                        <option value="allow"   <?= $current === 'allow'   ? 'selected' : '' ?>>Allow</option>
                                        <option value="deny"    <?= $current === 'deny'    ? 'selected' : '' ?>>Block</option>
                                    </select>
                                </td>
                                <td class="js-result whitespace-nowrap"></td>
                                <td>
                                    <input type="text" name="note[<?= $pid ?>]" class="form-input js-note"
                                           value="<?= e($override['note'] ?? '') ?>"
                                           placeholder="e.g. during probation">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="flex items-center gap-3 mt-5">
        <button type="submit" class="btn btn-primary">Save changes</button>
        <a href="<?= url('users', 'view', $id) ?>" class="btn btn-secondary">Cancel</a>
    </div>
</form>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
