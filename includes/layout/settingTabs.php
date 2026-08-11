<?php
/**
 * Tab strip for Settings (Organization · Tax & currency · Documents & numbering
 * · Payment methods). Each tab is its own route under /settings and its own
 * save, so every one of those screens renders this bar to move between them.
 *
 * Set $setting_tab to the current slug before including ('' is the landing tab):
 *   $setting_tab = 'tax';
 *   require __DIR__ . '/../includes/layout/settingTabs.php';
 *
 * The list comes from setting_tabs() in includes/setting.php — adding a tab
 * there puts it here with nothing to change in this file. Unlike adminTabs.php
 * there is no permission filtering: `settings.view` opens the whole screen, and
 * `settings.update` decides whether each tab is editable, not whether it shows.
 */
$settingTabs = setting_tabs();
$setting_tab = (string) ($setting_tab ?? '');
?>
<nav class="tabs mb-5" aria-label="Settings">
    <?php foreach ($settingTabs as $t): $on = $setting_tab === $t['slug']; ?>
        <a href="<?= e(url('settings', $t['slug'])) ?>"
           class="tab<?= $on ? ' tab-active' : '' ?>"
           <?= $on ? 'aria-current="page"' : '' ?>><?= e($t['label']) ?></a>
    <?php endforeach; ?>
</nav>
