<?php
/**
 * CASPA School OS – logout.php
 *
 * Root entry point for signing out.
 * Destroys user session and redirects to login / index.php.
 */

declare(strict_types=1);

define('ROOT', __DIR__);

require_once ROOT . '/includes/auth.php';

session_boot();
logout_user();

header('Location: ' . APP_URL . '/index.php');
exit;
