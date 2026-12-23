<?php
/**
 * CASPA School OS – pages/student/notices.php
 *
 * Student Notices page: role-guard then the shared announcements partial.
 * The shared partial (pages/shared/announcements.php) renders read-only for students.
 * Data: api/announcements.php filters announcements whose audience includes 'student'.
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_role('student');

$pageTitle  = 'Notices';
$activeMenu = 'Notices';

require_once ROOT . '/pages/shared/announcements.php';