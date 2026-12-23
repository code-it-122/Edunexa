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

function t5(bool $c, string $lbl, string $ev = ''): void {
    global $pass, $fail;
    if ($c) { $pass++; echo "[PASS] {$lbl}" . ($ev ? " ({$ev})" : '') . "\n"; }
    else    { $fail++; echo "[FAIL] {$lbl}" . ($ev ? " ({$ev})" : '') . "\n"; }
}

function call5(string $url, ?string $ck = null, ?array $post = null): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    if ($ck) { curl_setopt($ch, CURLOPT_COOKIEJAR, $ck); curl_setopt($ch, CURLOPT_COOKIEFILE, $ck); }
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body, 'json' => json_decode($body, true)];
}

$cks = [];
foreach (['principal' => 'principal@demo.caspa', 'admin' => 'admin@demo.caspa', 'teacher' => 'teacher1@demo.caspa', 'student' => 'student1@demo.caspa', 'parent' => 'parent1@demo.caspa'] as $r => $em) {
    $cks[$r] = sys_get_temp_dir() . "/edn_s5_{$r}.txt";
    @unlink($cks[$r]);
    $lg = call5($base . '/api/auth/login.php', $cks[$r], ['email' => $em, 'password' => 'demo123']);
    t5($lg['code'] === 200 && ($lg['json']['ok'] ?? false) === true, "Login {$r}", "HTTP {$lg['code']}");
}

// 1. Principal pages load cleanly & have no certificates nav link
foreach (['/pages/principal/attendance.php', '/pages/principal/fees.php', '/pages/shared/payroll.php', '/pages/principal/dashboard.php'] as $pg) {
    $r = call5($base . $pg, $cks['principal']);
    $err = (bool) preg_match('/(Fatal error|Warning:|Notice:|Parse error)/i', $r['body']);
    $hasCertNav = str_contains($r['body'], 'certificates.php') || str_contains($r['body'], 'certificate_template.php');
    t5($r['code'] === 200 && !$err && !$hasCertNav, "Principal {$pg} loads cleanly & no certificates nav", "HTTP {$r['code']}");
}

// 2. Certificates pages return 403 for all roles
foreach (['principal', 'admin', 'teacher', 'student', 'parent'] as $r) {
    $c1 = call5($base . '/pages/shared/certificates.php', $cks[$r]);
    $c2 = call5($base . '/pages/shared/certificate_template.php', $cks[$r]);
    t5($c1['code'] === 403 && $c2['code'] === 403, "Certificates pages return 403 for {$r}", "c1={$c1['code']} c2={$c2['code']}");
}

// 3. Default API data & SQL cross-checks
// 3a. Attendance overview (default range = latest month with data)
$ov = call5($base . '/api/attendance/overview.php', $cks['principal']);
$ovData = $ov['json']['data'] ?? [];
$sqlAtt = att_period_summary($pdo, (string)($ovData['from'] ?? date('Y-m-01')), (string)($ovData['to'] ?? date('Y-m-d')));
t5($ov['code'] === 200 && ($ovData['totals']['records'] ?? 0) > 0 && ($ovData['totals']['rate'] ?? null) === $sqlAtt['rate'],
    'Attendance default range has data & rate matches SQL',
    sprintf('from=%s to=%s records=%d rate=%s sql=%s', $ovData['from']??'', $ovData['to']??'', $ovData['totals']['records']??0, json_encode($ovData['totals']['rate']??null), json_encode($sqlAtt['rate'])));

// 3b. Finance summary (collected, pending, expenditure, scholarships, concessions, transactions)
$fin = call5($base . '/api/finance/summary.php', $cks['principal']);
$fd  = $fin['json']['data'] ?? [];
$sqlFin = finance_summary($pdo);
t5($fin['code'] === 200 && ($fd['summary']['collected'] ?? 0) > 0 && abs(($fd['summary']['collected'] ?? -1) - $sqlFin['collected']) < 0.01 && count($fd['transactions'] ?? []) > 0 && count($fd['concessions'] ?? []) > 0 && count($fd['scholarship_applications'] ?? []) > 0,
    'Finance API has real non-zero data & matches SQL finance_summary()',
    sprintf('collected=%.2f sql=%.2f tx=%d conc=%d sch=%d', (float)($fd['summary']['collected']??0), $sqlFin['collected'], count($fd['transactions']??[]), count($fd['concessions']??[]), count($fd['scholarship_applications']??[])));

// 3c. Payroll API (slips, latest_month, monthly_trend, SQL net cross-check)
$pay = call5($base . '/api/payroll/index.php', $cks['principal']);
$pd  = $pay['json']['data'] ?? [];
$lm  = (string) ($pd['latest_month'] ?? '');
$sqlNetSt = $pdo->prepare("SELECT COALESCE(SUM(net_amount), 0) FROM salary_slips WHERE pay_month = :m AND status <> 'void'");
$sqlNetSt->execute([':m' => $lm]);
$sqlNet = round((float) $sqlNetSt->fetchColumn(), 2);
$apiNet = 0.0;
foreach (($pd['slips'] ?? []) as $s) {
    if ($s['pay_month'] === $lm && $s['status'] !== 'void') $apiNet += (float) $s['net_amount'];
}
$apiNet = round($apiNet, 2);
t5($pay['code'] === 200 && count($pd['slips'] ?? []) > 0 && $sqlNet > 0 && abs($apiNet - $sqlNet) < 0.01 && count($pd['monthly_trend'] ?? []) >= 3,
    'Payroll API has real slips, trend & latest month net matches SQL',
    sprintf('month=%s apiNet=%.2f sqlNet=%.2f trend=%d', $lm, $apiNet, $sqlNet, count($pd['monthly_trend']??[])));

// 3d. Batch Payroll PDF works for Principal (valid %PDF-) & 403 for Teacher
$bPdf = call5($base . '/api/payroll/batch_pdf.php?month=' . urlencode($lm), $cks['principal']);
t5($bPdf['code'] === 200 && str_starts_with($bPdf['body'], '%PDF-'), 'Payroll batch PDF generates valid %PDF- for Principal', strlen($bPdf['body']) . ' bytes');

$bPdfT = call5($base . '/api/payroll/batch_pdf.php?month=' . urlencode($lm), $cks['teacher']);
t5($bPdfT['code'] === 403, 'Teacher gets 403 on Payroll batch PDF', "HTTP {$bPdfT['code']}");

// 4. Role 403 checks on Finance & Payroll APIs
foreach (['teacher', 'student', 'parent'] as $r) {
    $rf = call5($base . '/api/finance/summary.php', $cks[$r]);
    t5($rf['code'] === 403, "{$r} gets 403 on /api/finance/summary.php", "HTTP {$rf['code']}");
}
foreach (['student', 'parent'] as $r) {
    $rp = call5($base . '/api/payroll/index.php', $cks[$r]);
    t5($rp['code'] === 403, "{$r} gets 403 on /api/payroll/index.php", "HTTP {$rp['code']}");
}

foreach ($cks as $ck) @unlink($ck);
echo "\nverify_step5.php: {$pass} passed, {$fail} failed.\n";
exit($fail > 0 ? 1 : 0);
