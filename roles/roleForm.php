<?php
/**
 * Role — create / edit with the permission matrix.
 * ---------------------------------------------------------------------------
 * A full page rather than a modal: 54 grouped checkboxes with per-group
 * "select all" and a live count. Reached at /roles/add and /roles/edit/{id}
 * ('roles' is listed in form_page_modules()).
 *
 * A super role is shown read-only — it holds everything by definition, and
 * making it editable would be a way to lock every administrator out.
 */
require_once __DIR__ . '/../includes/role.php';

$id   = (int) input('id', 0, 'GET');
$role = $id ? role_find($conn, $id) : null;

if ($id && !$role) {
    set_flash('error', 'Role not found.');
    redirect(url('roles'));
}

// Opening an existing role only needs roles.view (already asserted by the route
// guard) — it renders read-only without roles.update. Creating one needs its
// own permission.
if (!$role) require_permission('roles.create');

$isSuperRole = $role && $role['is_super'];
$readOnly    = $isSuperRole || ($role && !can('roles.update'));
if ($isSuperRole && !is_super()) {
    render_forbidden('Only a super administrator can open this role.');
}

$groups   = permission_groups($conn);
$granted  = $role ? array_flip(role_permission_ids($conn, (int) $role['id'])) : [];
$allPerms = permission_all($conn);

$page_title   = $role ? 'Edit role · ' . $role['name'] : 'New role';
$active_menu  = 'users';         // one sidebar entry covers users/roles/audit
$page_scripts = [asset('js/roles.js')];
require_once __DIR__ . '/../includes/layout/header.php';
?>

<nav class="text-sm text-muted mb-4">
    <a href="<?= url('roles') ?>" class="hover:text-brand-700">Roles</a>
    <span class="mx-1">/</span>
    <span class="text-brand-800"><?= e($role ? $role['name'] : 'New role') ?></span>
</nav>

<form id="roleForm" action="<?= BASE_URL ?>/includes/role.php" method="post" data-ajax>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= $role ? 'update' : 'create' ?>">
    <input type="hidden" name="id" value="<?= $role ? (int)$role['id'] : '' ?>">

    <!-- Identity -->
    <div class="card mb-5">
        <div class="card-pad grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="form-group mb-0">
                <label class="form-label" for="rf_name">Role name <span class="text-red-500">*</span></label>
                <input id="rf_name" name="name" type="text" class="form-input" required
                       value="<?= e($role['name'] ?? '') ?>"
                       placeholder="e.g. Front desk"
                       <?= ($role && $role['is_system']) ? 'readonly' : '' ?>>
                <?php if ($role && $role['is_system']): ?>
                    <p class="form-hint">Built-in roles keep their name; their permissions can still be tuned.</p>
                <?php endif; ?>
            </div>
            <div class="form-group mb-0 sm:col-span-2">
                <label class="form-label" for="rf_description">Description</label>
                <input id="rf_description" name="description" type="text" class="form-input"
                       value="<?= e($role['description'] ?? '') ?>"
                       placeholder="What this role is for">
            </div>
        </div>
    </div>

    <?php if ($isSuperRole): ?>
        <div class="flash flash-info mb-5">
            <span>
                <strong><?= e($role['name']) ?></strong> is a super role: it bypasses every permission check and always
                holds all <?= count($allPerms) ?> permissions. That is what guarantees somebody can always get back in,
                so its matrix is read-only.
            </span>
        </div>
    <?php endif; ?>

    <!-- Permission matrix -->
    <div class="card mb-5">
        <div class="card-header">
            <h3 class="card-title">Permissions</h3>
            <span class="badge badge-muted ml-2"><span id="grantCount">0</span> of <?= count($allPerms) ?></span>
            <?php if (!$readOnly): ?>
                <div class="ml-auto flex items-center gap-1">
                    <button type="button" class="btn btn-ghost btn-sm" id="btnSelectAll">Select all</button>
                    <button type="button" class="btn btn-ghost btn-sm" id="btnClearAll">Clear all</button>
                </div>
            <?php endif; ?>
        </div>

        <div class="card-pad space-y-6">
            <?php foreach ($groups as $groupLabel => $perms): ?>
                <div data-group="<?= e($groupLabel) ?>">
                    <div class="flex items-center gap-3 mb-3 pb-2 border-b border-brand-100">
                        <h4 class="text-sm font-semibold text-brand-800"><?= e($groupLabel) ?></h4>
                        <?php if (!$readOnly): ?>
                            <label class="ml-auto flex items-center gap-2 text-xs text-muted cursor-pointer">
                                <input type="checkbox" class="js-group-toggle" data-group="<?= e($groupLabel) ?>">
                                Select all in group
                            </label>
                        <?php endif; ?>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-2">
                        <?php foreach ($perms as $p):
                            $on = $isSuperRole || isset($granted[(int)$p['id']]);
                        ?>
                            <label class="flex items-start gap-3 p-2 rounded-lg hover:bg-brand-50 cursor-pointer">
                                <input type="checkbox" name="permissions[]" value="<?= (int)$p['id'] ?>"
                                       class="js-perm mt-1" data-group="<?= e($groupLabel) ?>"
                                       <?= $on ? 'checked' : '' ?> <?= $readOnly ? 'disabled' : '' ?>>
                                <span class="min-w-0">
                                    <span class="block text-sm font-medium text-brand-900"><?= e($p['label']) ?></span>
                                    <span class="block text-xs text-muted"><?= e($p['description']) ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="flex items-center gap-3">
        <?php if (!$readOnly): ?>
            <button type="submit" class="btn btn-primary">Save role</button>
        <?php endif; ?>
        <a href="<?= url('roles') ?>" class="btn btn-secondary">Back to roles</a>
        <?php if (!$readOnly): ?>
            <p class="text-xs text-muted ml-auto">Everyone holding this role picks the change up on their next request.</p>
        <?php endif; ?>
    </div>
</form>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
