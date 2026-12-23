<?php
/**
 * CASPA School OS – pages/teacher/grades.php
 *
 * Redirects to pages/teacher/marks.php
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/config/config.php';

header('Location: ' . APP_URL . '/pages/teacher/marks.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
exit;
