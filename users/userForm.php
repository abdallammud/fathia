<?php
/**
 * Shared add/update modal for a user, plus the reset-password modal. Included
 * by userPage.php's table and userShow.php's detail view.
 *
 * The behaviour lives in assets/js/users.js — any page including this partial
 * must therefore also list asset('js/users.js') in $page_scripts.
 *
 * One form handles create and update: the script toggles the hidden `action` +
 * `id` fields, the title, and the password block. EDIT NEVER SHOWS PASSWORD
 * FIELDS — a password is set at creation or reset separately, never edited in
 * place (includes/user.php's `update` branch ignores them entirely).
 *
 * To open it in edit mode, give a trigger class `js-edit-user` plus the user's
 * data-* attributes (see user_edit_attrs()); `js-add-user` opens it blank and
 * `js-reset-password` drives the reset modal. Submits via AJAX to
 * includes/user.php.
 */
$formRoles   = $formRoles ?? role_options($conn);
// The staff member's usual payment channel. Optional — somebody who never takes
// money simply has none, and the payment form then opens on nothing in
// particular. Only active methods are offered: defaulting to a retired one
// would point them at an option the payment form does not carry.
$formMethods = $formMethods ?? payment_method_options($conn);
?>
<div id="userModal" class="modal-overlay hidden">
    <div class="modal">
        <div class="modal-header">
            <h3 class="modal-title">Add user</h3>
            <button class="modal-close" data-close aria-label="Close">&times;</button>
        </div>

        <form id="userForm" action="<?= BASE_URL ?>/includes/user.php" method="post" data-ajax>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="id" value="">

            <div class="modal-body">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="form-group sm:col-span-2">
                        <label class="form-label" for="uf_name">Full name <span class="text-red-500">*</span></label>
                        <input id="uf_name" name="name" type="text" class="form-input" required autofocus placeholder="e.g. Amina Hassan">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="uf_email">Email <span class="text-red-500">*</span></label>
                        <input id="uf_email" name="email" type="email" class="form-input" required placeholder="name@fathiaevents.com">
                        <p class="form-hint">This is what they sign in with.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="uf_phone">Phone</label>
                        <input id="uf_phone" name="phone" type="text" class="form-input" placeholder="+254 7…">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="uf_role">Role <span class="text-red-500">*</span></label>
                        <select id="uf_role" name="role_id" class="form-select" required>
                            <option value="">Choose a role…</option>
                            <?php foreach ($formRoles as $r): ?>
                                <?php if (!empty($r['is_super']) && !is_super()) continue; ?>
                                <option value="<?= (int)$r['id'] ?>"><?= e($r['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="form-hint">Fine-tune single actions afterwards from the padlock icon.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="uf_default_method">Default payment method</label>
                        <select id="uf_default_method" name="default_method_id" class="form-select">
                            <option value="">No default</option>
                            <?php foreach ($formMethods as $m): ?>
                                <option value="<?= (int)$m['id'] ?>"><?= e($m['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="uf_status">Status</label>
                        <select id="uf_status" name="status" class="form-select">
                            <option value="active">Active</option>
                            <option value="inactive">Suspended</option>
                        </select>
                        <p class="form-hint">A suspended user cannot sign in.</p>
                    </div>

                    <!-- Create mode only -->
                    <div class="form-group js-password-block">
                        <label class="form-label" for="uf_password">Temporary password <span class="text-red-500">*</span></label>
                        <input id="uf_password" name="password" type="text" class="form-input" required
                               placeholder="at least <?= PASSWORD_MIN_LENGTH ?> characters">
                        <p class="form-hint">Shown in plain text so you can pass it on.</p>
                    </div>
                    <div class="form-group js-password-block">
                        <label class="form-label" for="uf_password_confirm">Confirm password <span class="text-red-500">*</span></label>
                        <input id="uf_password_confirm" name="password_confirm" type="text" class="form-input" required>
                    </div>
                    <div class="form-group sm:col-span-2 js-password-block">
                        <label class="flex items-start gap-2 text-sm text-brand-800">
                            <input type="checkbox" name="must_change_password" value="1" checked class="mt-0.5">
                            <span>Ask them to choose their own password at first sign-in <span class="text-muted">(recommended)</span></span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-close>Cancel</button>
                <button type="submit" class="btn btn-primary"><span class="js-save-label">Create user</span></button>
            </div>
        </form>
    </div>
</div>

<?php if (can('users.reset_password')): ?>
<div id="resetPasswordModal" class="modal-overlay hidden">
    <div class="modal">
        <div class="modal-header">
            <h3 class="modal-title">Reset password</h3>
            <button class="modal-close" data-close aria-label="Close">&times;</button>
        </div>

        <form id="resetPasswordForm" action="<?= BASE_URL ?>/includes/user.php" method="post" data-ajax>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="id" value="">

            <div class="modal-body space-y-4">
                <p class="text-sm text-muted">
                    Set a new password for <span class="js-target-name font-medium text-brand-800">this user</span>,
                    then pass it on to them. Their old password stops working immediately.
                </p>
                <div class="form-group">
                    <label class="form-label" for="rp_password">New password</label>
                    <input id="rp_password" name="password" type="text" class="form-input" required
                           placeholder="at least <?= PASSWORD_MIN_LENGTH ?> characters">
                </div>
                <div class="form-group">
                    <label class="form-label" for="rp_password_confirm">Confirm password</label>
                    <input id="rp_password_confirm" name="password_confirm" type="text" class="form-input" required>
                </div>
                <label class="flex items-start gap-2 text-sm text-brand-800">
                    <input type="checkbox" name="must_change_password" value="1" checked class="mt-0.5">
                    <span>Ask them to choose their own password at next sign-in</span>
                </label>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Reset password</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
