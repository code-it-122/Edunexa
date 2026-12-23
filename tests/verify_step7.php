<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/finance.php';
require_once ROOT . '/includes/attendance_helper.php';

$pdo  = db();
$base = APP_URL;
$pass = 0; $fail = 0;

function t7(bool $c, string $lbl, string $ev = ''): void {
    global $pass, $fail;
    if ($c) { $pass++; echo "[PASS] {$lbl}" . ($ev ? " ({$ev})" : '') . "\n"; }
    else    { $fail++; echo "[FAIL] {$lbl}" . ($ev ? " ({$ev})" : '') . "\n"; }
}

function call7(string $url, ?string $ck = null, ?array $post = null): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 15]);
    if ($ck) { curl_setopt($ch, CURLOPT_COOKIEJAR, $ck); curl_setopt($ch, CURLOPT_COOKIEFILE, $ck); }
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body, 'json' => json_decode($body, true)];
}

// 1. Login page redesign check
$loginHtml = call7($base . '/pages/login.php');
t7($loginHtml['code'] === 200
    && str_contains($loginHtml['body'], 'One platform. Every school.')
    && str_contains($loginHtml['body'], 'Academics')
    && str_contains($loginHtml['body'], 'HRMS')
    && str_contains($loginHtml['body'], 'autofocus')
    && !str_contains($loginHtml['body'], 'Forgot password?'),
    'Login page redesign verified (tagline, modules, autofocus, no dead Forgot password)', "HTTP {$loginHtml['code']}");

$cks = [];
foreach (['principal' => 'principal@demo.caspa', 'admin' => 'admin@demo.caspa', 'teacher' => 'teacher1@demo.caspa', 'student' => 'student1@demo.caspa', 'parent' => 'parent1@demo.caspa'] as $r => $em) {
    $cks[$r] = sys_get_temp_dir() . "/edn_s7_{$r}.txt";
    @unlink($cks[$r]);
    $lg = call7($base . '/api/auth/login.php', $cks[$r], ['email' => $em, 'password' => 'demo123']);
    t7($lg['code'] === 200 && ($lg['json']['ok'] ?? false) === true, "Login {$r}", "HTTP {$lg['code']}");
}

// 2. Teacher checks
foreach (['/pages/teacher/dashboard.php', '/pages/teacher/profile.php', '/pages/teacher/attendance.php', '/pages/shared/payroll.php', '/pages/teacher/assignments.php'] as $pg) {
    $r = call7($base . $pg, $cks['teacher']);
    $err = (bool) preg_match('/(Fatal error|Warning:|Notice:|Parse error)/i', $r['body']);
    t7($r['code'] === 200 && !$err, "Teacher {$pg} loads cleanly", "HTTP {$r['code']}");
}
$tProf = call7($base . '/api/teacher/profile.php', $cks['teacher']);
t7($tProf['code'] === 200 && !empty($tProf['json']['data']['staff_profile']['employee_id']),
    'Teacher /api/teacher/profile.php returns staff_profile',
    'emp_id=' . ($tProf['json']['data']['staff_profile']['employee_id'] ?? 'missing'));

$tPay = call7($base . '/api/payroll/index.php', $cks['teacher']);
$tSlips = $tPay['json']['data']['slips'] ?? [];
$onlyAppPaid = true;
foreach ($tSlips as $s) {
    if (!in_array($s['status'], ['approved', 'paid'], true)) $onlyAppPaid = false;
}
t7($tPay['code'] === 200 && count($tSlips) > 0 && $onlyAppPaid, 'Teacher payroll API returns own approved/paid slips only', 'count=' . count($tSlips));

$otherSlipId = (int) $pdo->query("SELECT id FROM salary_slips WHERE user_id <> 3 LIMIT 1")->fetchColumn();
if ($otherSlipId > 0) {
    $otherPdf = call7($base . '/api/payroll/pdf.php?id=' . $otherSlipId, $cks['teacher']);
    t7($otherPdf['code'] === 403, 'Teacher gets 403 on another staff slip PDF', "HTTP {$otherPdf['code']}");
}

// 3. Admin checks
foreach (['/pages/admin/finance.php', '/pages/admin/calendar.php', '/pages/shared/payroll.php'] as $pg) {
    $r = call7($base . $pg, $cks['admin']);
    $err = (bool) preg_match('/(Fatal error|Warning:|Notice:|Parse error)/i', $r['body']);
    t7($r['code'] === 200 && !$err, "Admin {$pg} loads cleanly", "HTTP {$r['code']}");
}
$aDash = call7($base . '/pages/admin/dashboard.php', $cks['admin']);
t7(!str_contains($aDash['body'], 'assignments.php') && !str_contains($aDash['body'], 'school_settings.php'),
    'Admin sidebar has no Assignments or School Settings links');

$aAsgn = call7($base . '/pages/admin/assignments.php', $cks['admin']);
$aSet  = call7($base . '/pages/admin/school_settings.php', $cks['admin']);
t7($aAsgn['code'] === 403 && $aSet['code'] === 403, 'Direct URLs to admin/assignments.php and admin/school_settings.php return 403', "asgn={$aAsgn['code']} set={$aSet['code']}");

// 4. Student & Parent Assignments still work
$sAsgn = call7($base . '/pages/student/assignments.php', $cks['student']);
$pAsgn = call7($base . '/pages/parent/assignments.php', $cks['parent']);
t7($sAsgn['code'] === 200 && $pAsgn['code'] === 200, 'Student & Parent assignments pages still work', "stu={$sAsgn['code']} par={$pAsgn['code']}");

// 5. SQL cross-checks (3 numbers)
$sqlFin = finance_summary($pdo);
$apiFin = call7($base . '/api/finance/summary.php', $cks['principal']);
t7(abs((float)($apiFin['json']['data']['summary']['collected'] ?? -1) - $sqlFin['collected']) < 0.01,
    'SQL cross-check: Finance collected', "SQL={$sqlFin['collected']}");

$sqlAtt = att_period_summary($pdo, date('Y-m-01'), date('Y-m-d'));
$apiOv  = call7($base . '/api/attendance/overview.php', $cks['principal']);
t7(($apiOv['json']['data']['totals']['rate'] ?? null) === $sqlAtt['rate'],
    'SQL cross-check: Attendance %', 'SQL=' . json_encode($sqlAtt['rate']));

$pPay = call7($base . '/api/payroll/index.php', $cks['principal']);
$lm = (string) ($pPay['json']['data']['latest_month'] ?? '');
$sqlNetSt = $pdo->prepare("SELECT COALESCE(SUM(net_amount),0) FROM salary_slips WHERE pay_month = :m AND status <> 'void'");
$sqlNetSt->execute([':m' => $lm]);
$sqlNet = round((float) $sqlNetSt->fetchColumn(), 2);
$apiNet = 0.0;
foreach (($pPay['json']['data']['slips'] ?? []) as $s) {
    if ($s['pay_month'] === $lm && $s['status'] !== 'void') $apiNet += (float) $s['net_amount'];
}
t7(abs(round($apiNet, 2) - $sqlNet) < 0.01, 'SQL cross-check: Payroll latest month net', "SQL={$sqlNet}");

foreach ($cks as $ck) @unlink($ck);
echo "\nverify_step7.php: {$pass} passed, {$fail} failed.\n";
exit($fail > 0 ? 1 : 0);
