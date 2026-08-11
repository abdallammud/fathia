<?php
/**
 * Front controller — the single entry point for the whole app.
 * ---------------------------------------------------------------------------
 * Every page request comes through here. The URL carries a module + action:
 *
 *   Clean path (via .htaccess):   /customers/view/2
 *   Query string (fallback):      /index.php?menu=customers&action=view&id=2
 *
 * autoloader() (in includes/utilities.php) maps that to the right file inside
 * the module's folder and includes it. Requiring db + utilities here at global
 * scope keeps $conn and the helpers available to every view that gets loaded.
 */

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/utilities.php';

autoloader();
