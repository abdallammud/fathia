<?php
/**
 * Change password — also the FORCED change screen.
 * ---------------------------------------------------------------------------
 * A user created by an administrator carries must_change_password = 1, and
 * require_login() sends them here before any other page will load. The constant
 * below exempts this screen from that redirect, otherwise it would bounce
 * against itself.
 *
 * Deliberately a plain (non-AJAX) form so it works even if JavaScript is off —
 * nobody should be locked out of their own account by a script error.
 */
define('AUTH_PASSWORD_SCREEN', true);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/utilities.php';

require_login();

$user   = current_user();
$forced = !empty($user['must_change_password']);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = input('current_password');
    $new     = input('password');
    $confirm = input('password_confirm');

    if (!csrf_verify(input('csrf'))) {
        $errors['form'] = 'Your session expired. Please try again.';
    } else {
        $row = auth_user_row($conn, (int) $user['id']);

        if (!$row || !password_verify($current, $row['password_hash'])) {
            $errors['current_password'] = 'That is not your current password.';
        } elseif ($current === $new) {
            $errors['password'] = 'Choose a password different from your current one.';
        } else {
            $errors = password_validate($new, $confirm);
        }

        if (!$errors) {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn,
                'UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'si', $hash, $user['id']);
            mysqli_stmt_execute($stmt);

            audit_log($conn, 'Changed own password', [
                'permission' => 'auth.change_password',
                'entity'     => 'user',
                'entity_id'  => (int) $user['id'],
            ]);

            auth_refresh_user($conn);
            set_flash('success', 'Your password has been updated.');
            redirect(url('dashboard'));
        }
    }
}

$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $forced ? 'Set a new password' : 'Change password' ?> · <?= e(APP_NAME) ?></title>
    <!-- This screen sits outside the app shell, so it loads the vendor CSS/JS
         itself — all of it from assets/plugins, never a CDN. The brand theme is
         the same file the shell uses. -->
    <script src="<?= e(asset('plugins/tailwind/tailwind.js')) ?>"></script>
    <script src="<?= e(asset('js/theme.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset('plugins/poppins/poppins.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="h-full font-sans bg-cream">
<div class="min-h-full flex items-center justify-center p-6">
    <div class="w-full max-w-md">
        <div class="flex items-center gap-2 mb-6 justify-center">
            <span class="grid place-items-center w-10 h-10 rounded-xl bg-brand-700 text-white font-bold">F</span>
            <span class="font-semibold text-brand-800"><?= e(APP_NAME) ?></span>
        </div>

        <div class="card card-pad">
            <h2 class="text-lg font-semibold text-brand-800">
                <?= $forced ? 'Set a new password' : 'Change your password' ?>
            </h2>
            <p class="text-sm text-muted mb-5">
                <?= $forced
                    ? 'Your account was created with a temporary password. Choose your own before you continue.'
                    : 'Pick something only you know — at least ' . PASSWORD_MIN_LENGTH . ' characters, with letters and numbers.' ?>
            </p>

            <?php foreach ($flashes as $f): ?>
                <div class="flash flash-<?= e($f['type']) ?> mb-4"><span><?= e($f['message']) ?></span></div>
            <?php endforeach; ?>
            <?php if (!empty($errors['form'])): ?>
                <div class="flash flash-error mb-4"><span><?= e($errors['form']) ?></span></div>
            <?php endif; ?>

            <form method="post" class="space-y-1">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label class="form-label" for="current_password">Current password</label>
                    <input id="current_password" name="current_password" type="password" required autofocus
                           class="form-input <?= isset($errors['current_password']) ? 'is-invalid' : '' ?>">
                    <?php if (isset($errors['current_password'])): ?><p class="form-error"><?= e($errors['current_password']) ?></p><?php endif; ?>
                </div>
                <div class="form-group">
                    <label class="form-label" for="password">New password</label>
                    <input id="password" name="password" type="password" required
                           class="form-input <?= isset($errors['password']) ? 'is-invalid' : '' ?>">
                    <?php if (isset($errors['password'])): ?><p class="form-error"><?= e($errors['password']) ?></p>
                    <?php else: ?><p class="form-hint">At least <?= PASSWORD_MIN_LENGTH ?> characters, mixing letters and numbers.</p><?php endif; ?>
                </div>
                <div class="form-group">
                    <label class="form-label" for="password_confirm">Confirm new password</label>
                    <input id="password_confirm" name="password_confirm" type="password" required
                           class="form-input <?= isset($errors['password_confirm']) ? 'is-invalid' : '' ?>">
                    <?php if (isset($errors['password_confirm'])): ?><p class="form-error"><?= e($errors['password_confirm']) ?></p><?php endif; ?>
                </div>

                <div class="flex items-center gap-3 pt-2">
                    <button class="btn btn-primary flex-1 justify-center">Save password</button>
                    <?php if (!$forced): ?>
                        <a href="<?= url('profile') ?>" class="btn btn-secondary">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <p class="text-center mt-4">
            <a href="<?= BASE_URL ?>/auth/logout.php" class="text-xs text-muted hover:text-brand-700">Sign out instead</a>
        </p>
    </div>
</div>
</body>
</html>
