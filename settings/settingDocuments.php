<?php
/**
 * Settings — Documents & numbering tab (/settings/documents).
 * Document prefixes, the validity/due-date defaults and the standard terms that
 * drop into a new quotation or invoice. See settingPage.php for how the tabs fit
 * together; the fields and their live preview are rendered from the registry by
 * settingSection.php.
 */
require_once __DIR__ . '/../includes/setting.php';

$values      = setting_values($conn);
$lastChange  = setting_last_change($conn);
$editable    = can('settings.update');
$section_key = 'documents';

$page_title   = 'Documents & numbering';
$active_menu  = 'settings';
$setting_tab  = 'documents';
$page_scripts = [asset('js/settings.js')];
require_once __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/settingTabs.php';
require __DIR__ . '/../includes/layout/settingSection.php';
require_once __DIR__ . '/../includes/layout/footer.php';
