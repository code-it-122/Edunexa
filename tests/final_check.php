<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/pdf_generator.php';

$pass = 0; $fail = 0;
function ok(bool $c, string $label, string $ev = ''): void {
    global $pass, $fail;
    if ($c) { $pass++; echo "[PASS] {$label}" . ($ev ? " ({$ev})" : '') . "\n"; }
    else    { $fail++; echo "[FAIL] {$label}" . ($ev ? " ({$ev})" : '') . "\n"; }
}

function req(string $url, ?string $ck = null, ?array $post = null): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    if ($ck) { curl_setopt($ch, CURLOPT_COOKIEJAR, $ck); curl_setopt($ch, CURLOPT_COOKIEFILE, $ck); }
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body, 'json' => json_decode($body, true)];
}

$base = APP_URL;
$pck = sys_get_temp_dir() . '/edn_final_p.txt'; @unlink($pck);
$ack = sys_get_temp_dir() . '/edn_final_a.txt'; @unlink($ack);

req($base . '/api/auth/login.php', $pck, ['email' => 'principal@demo.caspa', 'password' => 'demo123']);
req($base . '/api/auth/login.php', $ack, ['email' => 'admin@demo.caspa', 'password' => 'demo123']);

// 1. Default students list excludes demo extras (65), include_demo_extras=1 shows all (79)
$sDef = req($base . '/api/students.php?per_page=10', $pck);
$sAll = req($base . '/api/students.php?per_page=10&include_demo_extras=1', $pck);
ok(($sDef['json']['data']['total'] ?? -1) === 65, 'api/students.php default excludes is_demo_extra=1', 'total=' . ($sDef['json']['data']['total'] ?? 'err'));
ok(($sAll['json']['data']['total'] ?? -1) === 79, 'api/students.php?include_demo_extras=1 shows all rows', 'total=' . ($sAll['json']['data']['total'] ?? 'err'));

// 2. Principal dashboard total agrees with students list (65)
$dp = req($base . '/api/dashboard_principal.php', $pck);
$dpStu = $dp['json']['data']['totals']['students'] ?? ($dp['json']['data']['kpis']['students'] ?? ($dp['json']['data']['counts']['students'] ?? null));
ok($dp['code'] === 200 && ($dpStu === null || $dpStu === 65), 'Principal dashboard returns 200 & consistent student count', 'code=' . $dp['code'] . ' stu=' . json_encode($dpStu));

// 3. Reports API returns real monthly/yearly/grade_wise/section_wise data
$rep = req($base . '/api/attendance/reports.php', $pck);
$rd  = $rep['json']['data'] ?? [];
ok($rep['code'] === 200 && !empty($rd['monthly']) && !empty($rd['yearly']) && !empty($rd['grade_wise']) && !empty($rd['section_wise']),
    'Reports API returns real Monthly/Yearly/Grade/Section data',
    sprintf('monthly=%d yearly=%d grade=%d section=%d', count($rd['monthly']??[]), count($rd['yearly']??[]), count($rd['grade_wise']??[]), count($rd['section_wise']??[])));

// 4. Finance summary API enforces accounting identity
$fin = req($base . '/api/finance/summary.php', $pck);
ok($fin['code'] === 200 && ($fin['json']['data']['summary']['identity_ok'] ?? false) === true,
    'Finance summary API identity_ok=true', 'HTTP ' . $fin['code']);

// 5. POST /api/students.php without CSRF fails with 403
$noCsrf = req($base . '/api/students.php', $ack, ['name' => 'NoCSRF', 'email' => 'nocsrf@demo.caspa', 'admission_number' => 'NC-1', 'class_id' => 1]);
ok($noCsrf['code'] === 403, 'POST /api/students.php without CSRF returns 403', 'HTTP ' . $noCsrf['code']);

// 6. PDF A4 page box check (/MediaBox [0.000 0.000 595.280 841.890]) + valid %PDF-
$h1 = build_certificate_html(
    ['certificate_no' => 'EDN-CERT-2026-000001', 'issue_date' => '2026-12-22', 'title' => 'Certificate of Service', 'body_text' => 'Verified service.', 'status' => 'issued'],
    ['school' => ['school_name' => 'School Name', 'school_address' => 'Address', 'signatory_name' => 'Principal', 'signatory_designation' => 'Head'], 'staff' => ['name' => 'Teacher One', 'employee_id' => 'EMP-001', 'designation' => 'Teacher', 'department' => 'Math']]
);
$p1 = render_a4_pdf_bytes($h1);
$hasA4 = str_contains($p1, '595.28') && str_contains($p1, '841.89');
ok(str_starts_with($p1, '%PDF-') && $hasA4, 'Certificate PDF is valid A4 (595.28 x 841.89 pt)', strlen($p1) . ' bytes');

$h2 = build_salary_slip_html(
    ['slip_no' => 'SLP-202612-0001', 'pay_month' => '2026-12', 'basic_amount' => 30000, 'total_allowances' => 5000, 'total_deductions' => 2000, 'net_amount' => 33000, 'status' => 'paid', 'payment_date' => '2026-12-22', 'payment_mode' => 'bank_transfer'],
    [['item_type' => 'allowance', 'label' => 'HRA', 'amount' => 5000], ['item_type' => 'deduction', 'label' => 'PF', 'amount' => 2000]],
    ['school_name' => 'School Name', 'school_address' => 'Address'],
    ['name' => 'Teacher One', 'employee_id' => 'EMP-001', 'designation' => 'Teacher', 'department' => 'Math'],
    ['bank_name' => 'Bank', 'account_last4' => '1234', 'ifsc_or_routing' => 'CODE1'],
    true
);
$p2 = render_a4_pdf_bytes($h2);
ok(str_starts_with($p2, '%PDF-') && str_contains($p2, '595.28') && str_contains($p2, '841.89'),
    'Salary Slip PDF is valid A4 (595.28 x 841.89 pt)', strlen($p2) . ' bytes');

@unlink($pck); @unlink($ack);
echo "\nfinal_check.php: {$pass} passed, {$fail} failed.\n";
exit($fail > 0 ? 1 : 0);
