<?php
/**
 * My profile — own details, password link and a read-only list of what this
 * account is allowed to do. Needs no permission: it is your own account.
 */
require_once __DIR__ . '/../includes/user.php';

$me = user_find($conn, auth_id());
if (!$me) {
    auth_logout($conn, 'Your account is no longer available.', 'warning');
    redirect('auth/login.php');
}

$isSuperUser = !empty($me['role_is_super']);
$effective   = my_permissions();
$groups      = permission_groups($conn);

$page_title  = 'My profile';
$active_menu = 'profile';
require_once __DIR__ . '/../includes/layout/header.php';
?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">

    <!-- Details -->
    <div class="card card-pad lg:col-span-1">
        <div class="flex items-center gap-3 mb-5">
            <div class="w-14 h-14 rounded-full bg-brand-700 text-white grid place-items-center text-xl font-semibold">
                <?= e(strtoupper(substr($me['name'], 0, 1))) ?>
            </div>
            <div>
                <h2 class="text-lg font-semibold text-brand-800"><?= e($me['name']) ?></h2>
                <p class="text-sm text-muted"><?= e($me['role_name'] ?? 'No role') ?></p>
            </div>
        </div>

        <form action="<?= BASE_URL ?>/includes/user.php" method="post" data-ajax>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_profile">

            <div class="form-group">
                <label class="form-label" for="pf_name">Full name</label>
                <input id="pf_name" name="name" type="text" class="form-input" required value="<?= e($me['name']) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="pf_email">Email</label>
                <input id="pf_email" name="email" type="email" class="form-input" required value="<?= e($me['email']) ?>">
                <p class="form-hint">You sign in with this address.</p>
            </div>
            <div class="form-group">
                <label class="form-label" for="pf_phone">Phone</label>
                <input id="pf_phone" name="phone" type="text" class="form-input" value="<?= e($me['phone']) ?>">
            </div>

            <button class="btn btn-primary w-full justify-center">Save changes</button>
        </form>

        <div class="mt-5 pt-5 border-t border-brand-100 space-y-3">
            <a href="<?= BASE_URL ?>/auth/password.php" class="btn btn-secondary w-full justify-center">Change password</a>
            <dl class="space-y-2 text-sm">
                <div class="flex gap-3"><dt class="w-28 text-muted shrink-0">Last sign-in</dt><dd class="text-brand-900"><?= $me['last_login_at'] ? fdate($me['last_login_at'], DATETIME_FMT) : '—' ?></dd></div>
                <div class="flex gap-3"><dt class="w-28 text-muted shrink-0">From</dt><dd class="text-brand-900"><?= e($me['last_login_ip']) ?: '—' ?></dd></div>
                <div class="flex gap-3"><dt class="w-28 text-muted shrink-0">Member since</dt><dd class="text-brand-900"><?= fdate($me['created_at']) ?></dd></div>
            </dl>
        </div>
    </div>

    <!-- What I can do -->
    <div class="lg:col-span-2 card">
        <div class="card-header">
            <h3 class="card-title">What this account can do</h3>
            <span class="badge badge-muted ml-2"><?= $isSuperUser ? 'Everything' : count($effective) . ' permissions' ?></span>
        </div>

        <?php if ($isSuperUser): ?>
            <div class="card-pad text-sm text-muted">
                You hold the <strong class="text-brand-800"><?= e($me['role_name']) ?></strong> role, which bypasses
                every permission check in the system.
            </div>
        <?php else: ?>
            <div class="card-pad space-y-5">
                <p class="text-sm text-muted">
                    Set by your <strong class="text-brand-800"><?= e($me['role_name'] ?? 'assigned') ?></strong> role and
                    any personal adjustments an administrator has made. Ask an administrator if you need something added.
                </p>
                <?php foreach ($groups as $groupLabel => $perms):
                    $granted = array_values(array_filter($perms, fn($p) => isset($effective[$p['code']])));
                    if (!$granted) continue;
                ?>
                    <div>
                        <h4 class="text-xs font-semibold uppercase tracking-wider text-muted mb-2"><?= e($groupLabel) ?></h4>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1.5">
                            <?php foreach ($granted as $p): ?>
                                <div class="flex items-start gap-2 text-sm">
                                    <svg class="w-4 h-4 mt-0.5 shrink-0 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    <span class="text-brand-900"><?= e($p['label']) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php if (!$effective): ?>
                    <div class="empty"><p>No permissions have been granted to this account yet.</p></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
