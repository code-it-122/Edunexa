<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/includes/db.php';

$pdo = db();
echo "=== STEP 1: DATABASE ROW COUNTS & DATE RANGES ===\n";

$queries = [
    'student_attendance'      => 'SELECT COUNT(*) AS cnt, MIN(attendance_date) AS min_dt, MAX(attendance_date) AS max_dt FROM student_attendance',
    'school_calendar'         => 'SELECT COUNT(*) AS cnt, MIN(calendar_date) AS min_dt, MAX(calendar_date) AS max_dt FROM school_calendar',
    'student_invoices'        => 'SELECT COUNT(*) AS cnt, MIN(issue_date) AS min_dt, MAX(issue_date) AS max_dt FROM student_invoices',
    'fee_payments'            => 'SELECT COUNT(*) AS cnt, MIN(payment_date) AS min_dt, MAX(payment_date) AS max_dt FROM fee_payments',
    'expenses'                => 'SELECT COUNT(*) AS cnt, MIN(expense_date) AS min_dt, MAX(expense_date) AS max_dt FROM expenses',
    'budgets'                 => 'SELECT COUNT(*) AS cnt, MIN(fiscal_year) AS min_dt, MAX(fiscal_year) AS max_dt FROM budgets',
    'other_income'            => 'SELECT COUNT(*) AS cnt, MIN(income_date) AS min_dt, MAX(income_date) AS max_dt FROM other_income',
    'fee_concessions'         => 'SELECT COUNT(*) AS cnt, MIN(created_at) AS min_dt, MAX(created_at) AS max_dt FROM fee_concessions',
    'scholarship_applications'=> 'SELECT COUNT(*) AS cnt, MIN(created_at) AS min_dt, MAX(created_at) AS max_dt FROM scholarship_applications',
    'salary_structures'       => 'SELECT COUNT(*) AS cnt, MIN(effective_from) AS min_dt, MAX(effective_from) AS max_dt FROM salary_structures',
    'salary_slips'            => 'SELECT COUNT(*) AS cnt, MIN(pay_month) AS min_dt, MAX(pay_month) AS max_dt FROM salary_slips',
];

foreach ($queries as $tbl => $sql) {
    $r = $pdo->query($sql)->fetch(PDO::FETCH_ASSOC);
    printf("%-25s | count=%-5d | min=%-19s | max=%s\n", $tbl, (int)$r['cnt'], (string)($r['min_dt'] ?? 'NULL'), (string)($r['max_dt'] ?? 'NULL'));
}

echo "\n=== SALARY SLIPS BY MONTH & STATUS ===\n";
$ss = $pdo->query('SELECT pay_month, status, COUNT(*) AS cnt FROM salary_slips GROUP BY pay_month, status')->fetchAll(PDO::FETCH_ASSOC);
echo empty($ss) ? "(none)\n" : json_encode($ss) . "\n";

echo "\n=== API RESPONSES AS PRINCIPAL (DEFAULT FILTERS) ===\n";
$ck = sys_get_temp_dir() . '/edn_diag_p.txt'; @unlink($ck);
$ch = curl_init(APP_URL . '/api/auth/login.php');
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $ck, CURLOPT_COOKIEFILE => $ck, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['email' => 'principal@demo.caspa', 'password' => 'demo123'])]);
curl_exec($ch); curl_close($ch);

foreach ([
    '/api/attendance/overview.php?from=' . date('Y-m-d') . '&to=' . date('Y-m-d') . '&session=all',
    '/api/finance/summary.php',
    '/api/payroll/index.php',
] as $ep) {
    $ch = curl_init(APP_URL . $ep);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $ck, CURLOPT_COOKIEFILE => $ck]);
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    echo "--- GET {$ep} (HTTP {$code}) ---\n" . substr($body, 0, 500) . "\n";
}
@unlink($ck);
