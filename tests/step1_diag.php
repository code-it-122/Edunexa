<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/includes/db.php';

$pdo = db();
echo "DB_NAME: " . DB_NAME . "\n\n";

echo "=== STEP 1a: ROW COUNTS & MIN/MAX DATES ===\n";
$tables = [
    ['student_attendance', 'attendance_date'],
    ['school_calendar',    'calendar_date'],
    ['student_invoices',   'issue_date'],
    ['fee_payments',       'payment_date'],
    ['expenses',           'expense_date'],
    ['budgets',            'fiscal_year'],
    ['salary_slips',       'pay_month'],
    ['students',           'created_at'],
    ['staff_profiles',     'joining_date'],
];
foreach ($tables as [$t, $col]) {
    $r = $pdo->query("SELECT COUNT(*) AS cnt, MIN(`{$col}`) AS mn, MAX(`{$col}`) AS mx FROM `{$t}`")->fetch(PDO::FETCH_ASSOC);
    printf("%-20s | cnt=%-5d | min=%-19s | max=%s\n", $t, (int)$r['cnt'], (string)($r['mn'] ?? 'NULL'), (string)($r['mx'] ?? 'NULL'));
}

echo "\n=== STEP 1b: PRINCIPAL / ADMIN USERS & CAMPUS COLUMNS ===\n";
$users = $pdo->query("SELECT id, name, email, role, is_active, is_demo FROM users WHERE role IN ('principal','admin') ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
foreach ($users as $u) {
    echo json_encode($u) . "\n";
}

$campusCols = $pdo->query("SELECT table_name, column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND column_name LIKE '%campus%'")->fetchAll(PDO::FETCH_ASSOC);
echo "Campus columns in DB: " . (empty($campusCols) ? 'NONE' : json_encode($campusCols)) . "\n";
