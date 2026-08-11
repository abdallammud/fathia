<?php
/**
 * Sign in.
 * ---------------------------------------------------------------------------
 * Authentication itself lives in includes/auth.php (auth_attempt): throttling,
 * password verification, session regeneration and permission resolution. This
 * file is the screen around it.
 *
 * After a successful sign-in the user goes to the page they originally asked
 * for ($_SESSION['intended']), or the dashboard — unless a password change is
 * being forced, which wins over everything.
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/utilities.php';

// Already signed in? Nothing to do here.
if (current_user()) {
    redirect(url('dashboard'));
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = input('email');
    $pass  = input('password');

    if (!csrf_verify(input('csrf'))) {
        $error = 'Your session expired. Please try again.';
    } else {
        try {
            $result = auth_attempt($conn, $email, $pass);
            if ($result['ok']) {
                set_flash('success', $result['message']);

                if (!empty($_SESSION['user']['must_change_password'])) {
                    redirect('auth/password.php');
                }
                $intended = $_SESSION['intended'] ?? '';
                unset($_SESSION['intended']);
                redirect($intended !== '' ? $intended : url('dashboard'));
            }
            $error = $result['message'];
        } catch (mysqli_sql_exception $e) {
            $error = APP_ENV === 'development'
                ? 'Login is unavailable: ' . $e->getMessage()
                : 'Sign-in is unavailable right now. Please try again later.';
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
    <title>Sign in · <?= e(APP_NAME) ?></title>
    <!-- This screen sits outside the app shell, so it loads the vendor CSS/JS
         itself — all of it from assets/plugins, never a CDN. The brand theme is
         the same file the shell uses. -->
    <script src="<?= e(asset('plugins/tailwind/tailwind.js')) ?>"></script>
    <script src="<?= e(asset('js/theme.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset('plugins/poppins/poppins.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="h-full font-sans bg-brand-800">
<div class="min-h-full grid lg:grid-cols-2">
    <!-- Brand panel -->
    <div class="hidden lg:flex flex-col justify-between p-12 text-white"
         style="background:linear-gradient(160deg,#51105E 0%,#392258 60%,#262329 100%)">
        <div class="flex items-center gap-3">
            <span class="grid place-items-center w-11 h-11 rounded-xl bg-white text-brand-700 font-bold text-lg">F</span>
            <span class="text-lg font-semibold"><?= e(APP_NAME) ?></span>
        </div>
        <div>
            <h1 class="text-3xl font-semibold leading-tight">Manage every event,<br>from quote to payment.</h1>
            <p class="mt-3 text-white/70 max-w-sm">Customers, quotations, invoices, payments, expenses and reports — all in one place.</p>
        </div>
        <p class="text-xs text-white/50">&copy; <?= date('Y') ?> <?= e(APP_NAME) ?> · Built by BARTEK ICT</p>
    </div>

    <!-- Form -->
    <div class="flex items-center justify-center p-6 bg-cream">
        <div class="w-full max-w-sm">
            <div class="lg:hidden flex items-center gap-2 mb-8 justify-center">
                <span class="grid place-items-center w-10 h-10 rounded-xl bg-brand-700 text-white font-bold">F</span>
                <span class="font-semibold text-brand-800"><?= e(APP_NAME) ?></span>
            </div>
            <h2 class="text-xl font-semibold text-brand-800">Welcome back</h2>
            <p class="text-sm text-muted mb-6">Sign in to continue to your dashboard.</p>

            <?php foreach ($flashes as $f): ?>
                <div class="flash flash-<?= e($f['type']) ?> mb-4"><span><?= e($f['message']) ?></span></div>
            <?php endforeach; ?>
            <?php if ($error): ?><div class="flash flash-error mb-4"><span><?= e($error) ?></span></div><?php endif; ?>

            <form method="post" class="space-y-4">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label class="form-label" for="email">Email</label>
                    <input id="email" name="email" type="email" class="form-input" required autofocus
                           value="<?= e($email) ?>" placeholder="you@fathiaevents.com">
                </div>
                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <input id="password" name="password" type="password" class="form-input" required placeholder="••••••••">
                </div>
                <button class="btn btn-primary w-full justify-center">Sign in</button>
            </form>

            <p class="text-xs text-muted mt-6 text-center">
                Forgotten your password? Ask an administrator to reset it for you.
            </p>
        </div>
    </div>
</div>
</body>
</html>
