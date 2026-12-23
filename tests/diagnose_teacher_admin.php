<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/includes/db.php';

function diag_call(string $url, ?string $ck = null, ?array $post = null): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 12]);
    if ($ck) { curl_setopt($ch, CURLOPT_COOKIEJAR, $ck); curl_setopt($ch, CURLOPT_COOKIEFILE, $ck); }
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body];
}

$base = APP_URL;
$tck = sys_get_temp_dir() . '/edn_dt.txt'; @unlink($tck);
$ack = sys_get_temp_dir() . '/edn_da.txt'; @unlink($ack);

diag_call($base . '/api/auth/login.php', $tck, ['email' => 'teacher1@demo.caspa', 'password' => 'demo123']);
diag_call($base . '/api/auth/login.php', $ack, ['email' => 'admin@demo.caspa', 'password' => 'demo123']);

echo "=== TEACHER PAGES ===\n";
foreach (['/pages/teacher/dashboard.php', '/pages/teacher/profile.php', '/pages/teacher/attendance.php', '/pages/shared/payroll.php'] as $p) {
    $r = diag_call($base . $p, $tck);
    $len = strlen(trim($r['body']));
    $err = preg_match('/(Fatal error|Warning:|Notice:|Parse error)/i', $r['body'], $m) ? $m[0] : 'none';
    echo "{$p} => HTTP {$r['code']}, len={$len}, php_err={$err}\n";
}

echo "\n=== TEACHER APIS ===\n";
foreach (['/api/dashboard_teacher.php', '/api/classes.php', '/api/payroll/index.php'] as $a) {
    $r = diag_call($base . $a, $tck);
    echo "{$a} => HTTP {$r['code']} | " . substr($r['body'], 0, 260) . "\n";
}

echo "\n=== ADMIN PAGES ===\n";
foreach (['/pages/admin/finance.php', '/pages/admin/calendar.php', '/pages/shared/payroll.php'] as $p) {
    $r = diag_call($base . $p, $ack);
    $len = strlen(trim($r['body']));
    $err = preg_match('/(Fatal error|Warning:|Notice:|Parse error)/i', $r['body'], $m) ? $m[0] : 'none';
    echo "{$p} => HTTP {$r['code']}, len={$len}, php_err={$err}\n";
}

echo "\n=== ADMIN APIS ===\n";
foreach (['/api/finance/summary.php', '/api/attendance/calendar.php', '/api/payroll/index.php'] as $a) {
    $r = diag_call($base . $a, $ack);
    echo "{$a} => HTTP {$r['code']} | " . substr($r['body'], 0, 260) . "\n";
}

@unlink($tck); @unlink($ack);
