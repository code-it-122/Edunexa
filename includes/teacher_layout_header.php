<?php
/**
 * CASPA School OS – includes/teacher_layout_header.php
 *
 * Adapter for teacher pages to include the standard layout_header.php.
 */

declare(strict_types=1);

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__));
}

$pageRole = 'teacher';
require_once ROOT . '/includes/layout_header.php';
