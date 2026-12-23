<?php
/**
 * CASPA School OS – pages/messages.php
 *
 * Universal messages router. Redirects each role to their respective communication page:
 *   - parent  → pages/parent/messages.php
 *   - student → pages/student/communication.php
 *   - teacher → pages/teacher/communication.php
 *   - admin/principal → dashboard
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__));

require_once ROOT . '/includes/auth.php';

session_boot();
require_login();

$user = current_user();
$role = $user['role'] ?? 'guest';

switch ($role) {
    case 'parent':
        header('Location: ' . APP_URL . '/pages/parent/messages.php');
        exit;
    case 'student':
        header('Location: ' . APP_URL . '/pages/student/communication.php');
        exit;
    case 'teacher':
        header('Location: ' . APP_URL . '/pages/teacher/communication.php');
        exit;
    default:
        header('Location: ' . APP_URL . '/index.php');
        exit;
}
