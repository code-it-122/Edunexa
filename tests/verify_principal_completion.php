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

function chk(bool $cond, string $label, string $ev = ''): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "[PASS] {$label}" . ($ev ? " ({$ev})" : '') . "\n"; }
    else       { $fail++; echo "[FAIL] {$label}" . ($ev ? " ({$ev})" : '') . "\n"; }
}

function http_call(string $url, ?string $ck = null, ?array $post = null): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 12);
    if ($ck) { curl_setopt($ch, CURLOPT_COOKIEJAR, $ck); curl_setopt($ch, CURLOPT_COOKIEFILE, $ck); }
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body, 'json' => json_decode($body, true)];
}

$roles = ['principal' => 'principal@demo.caspa', 'teacher' => 'teacher1@demo.caspa', 'student' => 'student1@demo.caspa', 'parent' => 'parent1@demo.caspa'];
$cks = [];
foreach ($roles as $r => $em) {
    $cks[$r] = sys_get_temp_dir() . "/edn_pc_{$r}.txt";
    @unlink($cks[$r]);
    $lg = http_call($base . '/api/auth/login.php', $cks[$r], ['email' => $em, 'password' => 'demo123']);
    chk($lg['code'] === 200 && ($lg['json']['ok'] ?? false) === true, "Login {$r}", "HTTP {$lg['code']}");
}

// 1. Principal pages load cleanly (200, no PHP warnings, no 'UI ready')
$pPages = [
    '/pages/shared/payroll.php',
    '/pages/shared/certificates.php',
    '/pages/principal/fees.php',
    '/pages/principal/reports.php',
    '/pages/principal/attendance.php',
    '/pages/principal/dashboard.php',
];
foreach ($pPages as $pg) {
    $res = http_call($base . $pg, $cks['principal']);
    $phpErr = (bool) preg_match('/(Fatal error|Warning:|Notice:|Parse error)/i', $res['body']);
    $hasPlaceholder = stripos($res['body'], 'UI ready') !== false;
    chk($res['code'] === 200 && !$phpErr && !$hasPlaceholder, "Principal page {$pg}", "HTTP {$res['code']}");
}

// 2. Principal sidebar check vs Teacher sidebar check
$pDash = http_call($base . '/pages/principal/dashboard.php', $cks['principal']);
$noAsgnLink = !str_contains($pDash['body'], 'assignments.php');
$noClsLink  = !str_contains($pDash['body'], 'classes.php');
$noSubLink  = !str_contains($pDash['body'], 'subjects.php');
chk($noAsgnLink && $noClsLink && $noSubLink, 'Principal sidebar/dashboard has no Assignments, Classes, or Subjects links');

$tDash = http_call($base . '/pages/teacher/dashboard.php', $cks['teacher']);
chk(str_contains($tDash['body'], 'teacher/assignments.php'), 'Teacher sidebar still has Assignments');

// 3. Direct URL to pages/admin/assignments.php blocked for Principal
$pAsgn = http_call($base . '/pages/admin/assignments.php', $cks['principal']);
chk($pAsgn['code'] === 302 || $pAsgn['code'] === 403, 'Principal blocked from pages/admin/assignments.php', "HTTP {$pAsgn['code']}");

// 4. SQL vs API cross-checks (Finance, Attendance %, Reports)
$sqlFin = finance_summary($pdo);
$apiFin = http_call($base . '/api/finance/summary.php', $cks['principal']);
$apiCollected = (float) ($apiFin['json']['data']['summary']['collected'] ?? -1);
chk($apiFin['code'] === 200 && abs($apiCollected - $sqlFin['collected']) < 0.01,
    'Finance API collected matches SQL finance_summary()', "API={$apiCollected} SQL={$sqlFin['collected']}");

$sqlAtt = att_period_summary($pdo, date('Y-m-d', strtotime('-30 days')), date('Y-m-d'));
$apiRep = http_call($base . '/api/principal/reports.php', $cks['principal']);
$apiRate = $apiRep['json']['data']['kpis']['attendance_rate'] ?? null;
chk($apiRep['code'] === 200 && $apiRate === $sqlAtt['rate'],
    'Reports API 30d attendance_rate matches SQL att_period_summary()', 'API=' . json_encode($apiRate) . ' SQL=' . json_encode($sqlAtt['rate']));

$apiOv = http_call($base . '/api/attendance/overview.php?from=' . date('Y-m-d', strtotime('-30 days')) . '&to=' . date('Y-m-d'), $cks['principal']);
$ovRate = $apiOv['json']['data']['totals']['rate'] ?? null;
chk($apiOv['code'] === 200 && $ovRate === $sqlAtt['rate'],
    'Attendance Overview API rate matches SQL att_period_summary()', 'API=' . json_encode($ovRate) . ' SQL=' . json_encode($sqlAtt['rate']));

// 5. RBAC 403 checks for Teacher / Student / Parent on Principal Finance, Payroll, Certificate APIs
foreach (['teacher', 'student', 'parent'] as $r) {
    $rFin = http_call($base . '/api/finance/summary.php', $cks[$r]);
    chk($rFin['code'] === 403, "{$r} blocked (403) on /api/finance/summary.php", "HTTP {$rFin['code']}");
}
foreach (['student', 'parent'] as $r) {
    $rPay = http_call($base . '/api/payroll/index.php', $cks[$r]);
    $rCer = http_call($base . '/api/certificates/index.php', $cks[$r]);
    chk($rPay['code'] === 403 && $rCer['code'] === 403, "{$r} blocked (403) on payroll & certificates APIs", "pay={$rPay['code']} cert={$rCer['code']}");
}
$tBatch = http_call($base . '/api/payroll/batch_pdf.php?month=' . date('Y-m'), $cks['teacher']);
chk($tBatch['code'] === 403 || $tBatch['code'] === 302, 'Teacher blocked on payroll batch_pdf.php', "HTTP {$tBatch['code']}");

foreach ($cks as $ck) @unlink($ck);
echo "\nverify_principal_completion.php: {$pass} passed, {$fail} failed.\n";
exit($fail > 0 ? 1 : 0);
