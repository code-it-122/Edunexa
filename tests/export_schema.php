<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/includes/db.php';

$pdo = db();
$tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
sort($tables);

$out = "-- ============================================================\n";
$out .= "-- EduNexa / CASPA School OS — Complete Database Schema\n";
$out .= "-- Generated from live MySQL schema (migrations 001 through 012)\n";
$out .= "-- Contains schema + required reference data ONLY (NO demo data).\n";
$out .= "-- ============================================================\n\n";
$out .= "SET NAMES utf8mb4;\n";
$out .= "SET FOREIGN_KEY_CHECKS = 0;\n\n";

foreach ($tables as $tbl) {
    $row = $pdo->query("SHOW CREATE TABLE `{$tbl}`")->fetch(PDO::FETCH_NUM);
    $ddl = (string) $row[1];
    $ddl = preg_replace('/^CREATE TABLE /', 'CREATE TABLE IF NOT EXISTS ', $ddl);
    $ddl = preg_replace('/\s+AUTO_INCREMENT=\d+/', '', $ddl);
    $out .= $ddl . ";\n\n";
}

$out .= "-- Required reference data\n";
$out .= "INSERT IGNORE INTO `expense_categories` (`id`, `name`, `slug`, `is_system`, `is_active`) VALUES (1, 'Salaries', 'salaries', 1, 1);\n";
$out .= "INSERT IGNORE INTO `school_settings` (`id`, `attendance_edit_window_days`) VALUES (1, 2);\n\n";

// Include schema_migrations rows so migrate.php skips already-included migrations
$migs = $pdo->query("SELECT migration FROM schema_migrations ORDER BY migration ASC")->fetchAll(PDO::FETCH_COLUMN);
foreach ($migs as $ver) {
    $v = addslashes((string) $ver);
    $out .= "INSERT IGNORE INTO `schema_migrations` (`migration`) VALUES ('{$v}');\n";
}

$out .= "\nSET FOREIGN_KEY_CHECKS = 1;\n";

$dest = ROOT . '/database/edunexa_schema.sql';
file_put_contents($dest, $out);
echo "Generated {$dest} (" . count($tables) . " tables, " . count($migs) . " migration records, " . strlen($out) . " bytes)\n";

// Verify fresh import into temporary empty DB
$host = DB_HOST; $user = DB_USER; $pass = DB_PASS;
$rootPdo = new PDO("mysql:host={$host};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$rootPdo->exec("DROP DATABASE IF EXISTS `edunexa_fresh_test`");
$rootPdo->exec("CREATE DATABASE `edunexa_fresh_test` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$rootPdo->exec("USE `edunexa_fresh_test`");
$rootPdo->exec($out);

$freshTables = (int) $rootPdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'edunexa_fresh_test'")->fetchColumn();
$freshMigs   = (int) $rootPdo->query("SELECT COUNT(*) FROM `edunexa_fresh_test`.`schema_migrations`")->fetchColumn();
$freshSal    = (int) $rootPdo->query("SELECT COUNT(*) FROM `edunexa_fresh_test`.`expense_categories` WHERE slug = 'salaries'")->fetchColumn();
$rootPdo->exec("DROP DATABASE `edunexa_fresh_test`");

echo "Fresh DB import verified: tables={$freshTables}, migrations={$freshMigs}, salaries_cat={$freshSal}\n";
