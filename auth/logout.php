<?php
/**
 * Sign out — records the event, clears the session and returns to the login
 * screen. The session itself is kept alive (with a fresh id) so the goodbye
 * flash message survives the redirect.
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/utilities.php';

auth_logout($conn, 'You have been signed out.', 'success');
redirect('auth/login.php');
