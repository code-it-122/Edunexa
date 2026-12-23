<?php
/**
 * CASPA School OS – pages/principal/accounts.php
 *
 * Accounts & Financial Ledger.
 * Directly routes to Fees & Accounts oversight.
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/config/config.php';
require_once ROOT . '/includes/auth.php';

session_boot();
require_login();
require_role(['principal', 'admin']);

header('Location: ' . APP_URL . '/pages/principal/fees.php');
exit;
