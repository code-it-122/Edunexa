<?php
if (!defined('ROOT')) { define('ROOT', dirname(__DIR__, 2)); }
/**
 * Teacher "My Students" page.
 * Reuses pages/admin/students.php which is already role-scoped by
 * allowed_class_ids() / can_view_student() in the shared APIs.
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT . '/includes/auth.php';
require_role('teacher');

$pageTitle  = 'My Students';
$activeMenu = 'My Students';

require_once ROOT . '/pages/admin/students.php';
