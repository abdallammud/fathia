<?php
/**
 * One section of the settings registry, rendered as its own AJAX form.
 * ---------------------------------------------------------------------------
 * The three field tabs (Organization, Tax & currency, Documents & numbering)
 * are the same screen with a different section of setting_definitions() in it,
 * so the markup lives here once and each tab view includes it. The fields are
 * never written out by hand: the registry decides what appears, in what order
 * and with what validation, so adding a setting still means editing only
 * includes/setting.php.
 *
 * Set before including:
 *   $section_key  the registry key ('tax') — posted as `section`, which is what
 *                 scopes the save to this form's fields and nothing else
 *   $values       setting_values($conn)
 *   $editable     can('settings.update')
 *
 * A layout partial rather than a file under settings/, deliberately: anything
 * named settings/settingX.php is a routable screen, and a bare form fragment
 * served without the page shell is not something to leave reachable.
 */
$sec      = setting_definitions()[$section_key];
$editable = (bool) ($editable ?? false);
?>
<form id="settingsForm" action="<?= BASE_URL ?>/includes/setting.php" method="post" data-ajax>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="section" value="<?= e($section_key) ?>">

    <div class="card">
        <div class="card-header">
            <span class="grid place-items-center w-9 h-9 rounded-lg bg-brand-50 text-brand-700 shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"
                     stroke-linecap="round" stroke-linejoin="round"><?= $sec['icon'] ?></svg>
            </span>
            <div class="min-w-0">
                <h3 class="card-title"><?= e($sec['label']) ?></h3>
                <p class="text-xs text-muted"><?= e($sec['hint']) ?></p>
            </div>
            <?php if (!$editable): ?>
                <span class="badge badge-muted ml-auto shrink-0">Read only</span>
            <?php endif; ?>
        </div>

        <div class="card-pad grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4">
            <?php foreach ($sec['fields'] as $key => $field):
                $type  = $field['type'] ?? 'text';
                $full  = ($field['width'] ?? 'half') === 'full';
                $id    = 'set_' . $key;
                $value = $values[$key];
            ?>
                <div class="form-group mb-0 <?= $full ? 'md:col-span-2' : '' ?>">
                    <label class="form-label" for="<?= e($id) ?>">
                        <?= e($field['label']) ?>
                        <?php if (!empty($field['required'])): ?><span class="text-red-500">*</span><?php endif; ?>
                    </label>

                    <?php if ($type === 'textarea'): ?>
                        <textarea id="<?= e($id) ?>" name="<?= e($key) ?>" class="form-textarea"
                                  rows="<?= (int) ($field['rows'] ?? 3) ?>"
                                  maxlength="<?= (int) ($field['maxlength'] ?? 2000) ?>"
                                  placeholder="<?= e($field['placeholder'] ?? '') ?>"
                                  <?= $editable ? '' : 'readonly' ?>><?= e($value) ?></textarea>
                    <?php else: ?>
                        <input id="<?= e($id) ?>" name="<?= e($key) ?>"
                               type="<?= $type === 'number' ? 'number' : 'text' ?>"
                               class="form-input <?= !empty($field['uppercase']) ? 'js-upper' : '' ?>"
                               value="<?= e($value) ?>"
                               <?php if ($type === 'number'): ?>
                                   min="<?= e((string) ($field['min'] ?? '')) ?>"
                                   max="<?= e((string) ($field['max'] ?? '')) ?>"
                                   step="<?= e((string) ($field['step'] ?? 'any')) ?>"
                               <?php else: ?>
                                   maxlength="<?= (int) ($field['maxlength'] ?? 255) ?>"
                                   <?php if ($type === 'email' || $type === 'tel' || $type === 'url'): ?>
                                       inputmode="<?= $type === 'tel' ? 'tel' : ($type === 'email' ? 'email' : 'url') ?>"
                                   <?php endif; ?>
                               <?php endif; ?>
                               placeholder="<?= e($field['placeholder'] ?? '') ?>"
                               <?= $editable ? '' : 'readonly' ?>>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Live preview of what this section's values actually produce.
             assets/js/settings.js keeps these in step as you type; the
             server-rendered text is what they read with JS off. -->
        <?php if ($section_key === 'tax'): ?>
            <div class="px-6 pb-5 -mt-1 text-xs text-muted">
                A line taxed at the default rate reads
                <span class="font-medium text-brand-800" id="taxPreview"><?= e(setting_preview_tax($values)) ?></span>
                on the document, and figures print as
                <span class="font-medium text-brand-800" id="moneyPreview"><?= e(setting_preview_money($values)) ?></span>.
            </div>
        <?php elseif ($section_key === 'documents'): ?>
            <div class="px-6 pb-5 -mt-1 text-xs text-muted">
                Documents are numbered like
                <span class="font-medium text-brand-800" id="numberPreview"><?= e(setting_preview_numbers($values)) ?></span>
                — the sequence restarts each January.
            </div>
        <?php endif; ?>
    </div>

    <div class="flex flex-wrap items-center gap-3 mt-5">
        <?php if ($editable): ?>
            <button type="submit" class="btn btn-primary">Save <?= e(strtolower($sec['label'])) ?></button>
            <a href="<?= e(url('settings', $section_key === 'organization' ? '' : $section_key)) ?>" class="btn btn-secondary">Discard changes</a>
        <?php else: ?>
            <p class="text-xs text-muted">
                You can see these settings but not change them. Ask an administrator for the
                <strong class="text-brand-800">Change settings</strong> permission.
            </p>
        <?php endif; ?>
        <?php if (!empty($lastChange)): ?>
            <p class="text-xs text-muted sm:ml-auto">
                Last changed by <?= e($lastChange['name'] ?? 'a deleted user') ?>
                on <?= e(fdate($lastChange['updated_at'], DATETIME_FMT)) ?>.
            </p>
        <?php endif; ?>
    </div>
</form>
