<?php
/**
 * Settings — Tax & currency tab (/settings/tax).
 * The default tax on a new quotation or invoice, and how money is displayed
 * everywhere. See settingPage.php for how the tabs fit together; the fields and
 * their live preview are rendered from the registry by settingSection.php.
 */
require_once __DIR__ . '/../includes/setting.php';

$values      = setting_values($conn);
$lastChange  = setting_last_change($conn);
$editable    = can('settings.update');
$section_key = 'tax';

$page_title   = 'Tax & currency';
$active_menu  = 'settings';
$setting_tab  = 'tax';
$page_scripts = [asset('js/settings.js')];
require_once __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/settingTabs.php';
require __DIR__ . '/../includes/layout/settingSection.php';
require_once __DIR__ . '/../includes/layout/footer.php';
