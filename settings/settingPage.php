<?php
/**
 * Settings — Organization tab (and the module's landing screen, /settings).
 * ---------------------------------------------------------------------------
 * Settings is a set of TABS, not one long form: Organization · Tax & currency ·
 * Documents & numbering · Payment methods. Each is its own route and its own
 * save, so pressing Save here cannot touch a document prefix, and a validation
 * error on one tab does not hold the others hostage. The strip itself comes
 * from setting_tabs() via includes/layout/settingTabs.php.
 *
 * The fields are rendered by includes/layout/settingSection.php from the
 * registry in includes/setting.php, so this file holds only what is specific to
 * this tab — which, for a registry section, is its key.
 *
 * `settings.view` opens it (asserted by the route guard in autoloader());
 * `settings.update` is what makes it editable — without it the same screen
 * renders read-only, which is exactly what the Manager role holds.
 */
require_once __DIR__ . '/../includes/setting.php';

$values      = setting_values($conn);
$lastChange  = setting_last_change($conn);
$editable    = can('settings.update');
$section_key = 'organization';

$page_title   = 'Settings';
$active_menu  = 'settings';
$setting_tab  = '';
$page_scripts = [asset('js/settings.js')];
require_once __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/settingTabs.php';
require __DIR__ . '/../includes/layout/settingSection.php';
require_once __DIR__ . '/../includes/layout/footer.php';
