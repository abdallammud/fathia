<?php
/**
 * Roles — list page. One card per role with its grant count and how many
 * people hold it. The permission matrix itself lives in roleForm.php
 * (/roles/edit/{id}), which is a full page rather than a modal because 54
 * checkboxes do not fit in one.
 */
require_once __DIR__ . '/../includes/role.php';

$roles      = role_list($conn);
$totalPerms = count(permission_all($conn));

$page_title  = 'Roles & access';
$active_menu = 'users';          // one sidebar entry covers users/roles/audit
$admin_tab   = 'roles';
require_once __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/adminTabs.php';
?>

<div class="card mb-5">
    <div class="card-pad flex flex-col sm:flex-row sm:items-center gap-3">
        <div>
            <h2 class="text-lg font-semibold text-brand-800">Roles</h2>
        </div>
        <?php if (can('roles.create')): ?>
            <a href="<?= url('roles', 'add') ?>" class="btn btn-primary sm:ml-auto shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                New role
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
    <?php foreach ($roles as $r):
        $pct = $totalPerms ? round(($r['is_super'] ? $totalPerms : (int)$r['grant_count']) / $totalPerms * 100) : 0;
    ?>
        <div class="card card-pad flex flex-col">
            <div class="flex items-start gap-3">
                <span class="grid place-items-center w-10 h-10 rounded-lg bg-brand-50 text-brand-700 shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 4v5c0 4.42-3.13 8.42-8 9-4.87-.58-8-4.58-8-9V7l8-4z"/></svg>
                </span>
                <div class="min-w-0">
                    <h3 class="font-semibold text-brand-800"><?= e($r['name']) ?></h3>
                    <div class="flex flex-wrap gap-1 mt-1">
                        <?php if ($r['is_super']): ?><span class="badge badge-info">Bypasses all checks</span><?php endif; ?>
                        <?php if ($r['is_system']): ?><span class="badge badge-muted">Built-in</span><?php endif; ?>
                    </div>
                </div>
            </div>

            <p class="text-sm text-muted mt-3 flex-1"><?= e($r['description']) ?: 'No description.' ?></p>

            <div class="mt-4">
                <div class="flex items-center justify-between text-xs text-muted mb-1">
                    <span><?= $r['is_super'] ? $totalPerms : (int)$r['grant_count'] ?> of <?= $totalPerms ?> permissions</span>
                    <span><?= (int)$r['user_count'] ?> user<?= (int)$r['user_count'] === 1 ? '' : 's' ?></span>
                </div>
                <div class="h-1.5 rounded-full bg-brand-100 overflow-hidden">
                    <div class="h-full bg-brand-400" style="width: <?= $pct ?>%"></div>
                </div>
            </div>

            <div class="flex items-center gap-2 mt-4 pt-4 border-t border-brand-100">
                <?php if (can('roles.update') && (!$r['is_super'] || is_super())): ?>
                    <a href="<?= url('roles', 'edit', (int)$r['id']) ?>" class="btn btn-secondary btn-sm">
                        <?= $r['is_super'] ? 'View permissions' : 'Edit permissions' ?>
                    </a>
                <?php elseif (can('roles.view')): ?>
                    <a href="<?= url('roles', 'edit', (int)$r['id']) ?>" class="btn btn-secondary btn-sm">View permissions</a>
                <?php endif; ?>

                <?php // url_query(), not url() . '?…' — without pretty URLs the
                      // second '?' would swallow the filter and list everybody. ?>
                <?php if (can('users.view')): ?>
                    <a href="<?= e(url_query('users', '', null, ['role' => (int)$r['id']])) ?>" class="btn btn-ghost btn-sm">Users</a>
                <?php endif; ?>

                <?php if (can('roles.delete') && !$r['is_system'] && !$r['is_super']): ?>
                    <form action="<?= BASE_URL ?>/includes/role.php" method="post" class="ml-auto" data-ajax>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                        <button class="btn btn-ghost btn-icon text-red-600" title="Delete role"
                                data-confirm-title="Delete the <?= e($r['name']) ?> role?"
                                data-confirm="Anyone still holding it must be moved to another role first. This cannot be undone."
                                data-confirm-ok="Delete role">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M1 7h22M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3"/></svg>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
