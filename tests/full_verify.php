<?php
/**
 * Comprehensive verification suite for Follow-up items 1-7.
 * Tests HTTP status codes for all 5 roles, Module A/C/D/E/F rules, and staff history validation.
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/staff_queries.php';

$pdo = db();
$pass = 0;
$fail = 0;

function t(bool $cond, string $label, string $evidence = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "[PASS] {$label}" . ($evidence !== '' ? " ({$evidence})" : '') . "\n";
    } else {
        $fail++;
        echo "[FAIL] {$label}" . ($evidence !== '' ? " ({$evidence})" : '') . "\n";
    }
}

// 1. Verify demo counts: 5 canonical demo students per active class, 14 flagged extras
$overCanonical = (int) $pdo->query("
    SELECT COUNT(*) FROM (
        SELECT class_id, COUNT(*) AS cnt FROM students
        WHERE is_demo = 1 AND is_demo_extra = 0
        GROUP BY class_id HAVING cnt > 5
    ) x
")->fetchColumn();
$canonicalTotal = (int) $pdo->query("SELECT COUNT(*) FROM students WHERE is_demo = 1 AND is_demo_extra = 0")->fetchColumn();
$extraTotal     = (int) $pdo->query("SELECT COUNT(*) FROM students WHERE is_demo = 1 AND is_demo_extra = 1")->fetchColumn();
t($overCanonical === 0 && $canonicalTotal === 65 && $extraTotal === 14,
    'Demo data: 5 canonical students/class, 14 flagged extras',
    "canonical={$canonicalTotal}, extras={$extraTotal}, classes_over_5={$overCanonical}");

// 2. Verify staff work history validation rejects to_date < from_date, future dates, and overlaps
$staffId = (int) $pdo->query('SELECT id FROM staff_profiles ORDER BY id ASC LIMIT 1')->fetchColumn();
$pdo->beginTransaction();
try {
    $err1 = validate_work_history_dates($pdo, $staffId, '2022-05-01', '2022-04-01', null);
    t($err1 !== null, 'Staff validation rejects to_date < from_date', (string)$err1);

    $future = date('Y-m-d', strtotime('+10 days'));
    $err2 = validate_work_history_dates($pdo, $staffId, $future, null, null);
    t($err2 !== null, 'Staff validation rejects future from_date', (string)$err2);

    $pdo->prepare('INSERT INTO staff_work_history (staff_id, organisation, position, from_date, to_date) VALUES (:s, "Test School A", "Teacher", "2020-01-01", "2021-12-31")')
        ->execute([':s' => $staffId]);
    $err3 = validate_work_history_dates($pdo, $staffId, '2021-06-01', '2022-06-01', null);
    t($err3 !== null, 'Staff validation rejects overlapping work history', (string)$err3);

    $err4 = validate_work_history_dates($pdo, $staffId, '2022-01-01', '2022-12-31', null);
    t($err4 === null, 'Staff validation allows adjacent non-overlapping work history');
} finally {
    $pdo->rollBack();
}

// 3. Verify Dompdf hex colors match app.css :root tokens
$appCss = file_get_contents(ROOT . '/assets/css/app.css');
$pdfPhp = file_get_contents(ROOT . '/includes/pdf_generator.php');
$expectedTokens = ['#1B2289', '#1F2937', '#6B7280', '#E3E8F2', '#F5F7FB', '#DC2626', '#FFFFFF'];
$missingInCss = array_filter($expectedTokens, fn($h) => stripos($appCss, $h) === false);
$missingInPdf = array_filter(['#1B2289', '#1F2937', '#6B7280', '#E3E8F2', '#F5F7FB', '#DC2626'], fn($h) => stripos($pdfPhp, $h) === false);
t(empty($missingInCss) && empty($missingInPdf),
    'Dompdf hex colours match app.css :root tokens',
    empty($missingInCss) && empty($missingInPdf) ? 'all matched' : 'mismatch');

// 4. Verify live HTTP endpoints & RBAC via curl to localhost/Edunexa
function http_req(string $url, ?string $cookieFile = null, ?array $post = null): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    if ($cookieFile) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body];
}

$base = APP_URL;
$roles = [
    'principal' => 'principal@demo.caspa',
    'admin'     => 'admin@demo.caspa',
    'teacher'   => 'teacher1@demo.caspa',
    'student'   => 'student1@demo.caspa',
    'parent'    => 'parent1@demo.caspa',
];

$dashMap = [
    'principal' => '/pages/principal/dashboard.php',
    'admin'     => '/pages/admin/dashboard.php',
    'teacher'   => '/pages/teacher/dashboard.php',
    'student'   => '/pages/student/dashboard.php',
    'parent'    => '/pages/parent/dashboard.php',
];

$cookies = [];
foreach ($roles as $role => $email) {
    $ck = sys_get_temp_dir() . '/edn_ck_' . $role . '.txt';
    @unlink($ck);
    $cookies[$role] = $ck;
    $login = http_req($base . '/api/auth/login.php', $ck, ['email' => $email, 'password' => 'demo123']);
    t($login['code'] === 200 && str_contains($login['body'], '"ok":true'),
        "Login {$role} ({$email})", "HTTP {$login['code']}");

    $dash = http_req($base . $dashMap[$role], $ck);
    $hasPhpErr = preg_match('/(Fatal error|Warning:|Notice:|Parse error)/i', $dash['body']);
    t($dash['code'] === 200 && !$hasPhpErr,
        "Dashboard {$role} loads cleanly (HTTP 200, no PHP warnings)", "HTTP {$dash['code']}");
}

// RBAC checks
$pClassesPage = http_req($base . '/pages/admin/classes.php', $cookies['principal']);
t($pClassesPage['code'] === 403 || $pClassesPage['code'] === 302,
    'Principal blocked from pages/admin/classes.php', "HTTP {$pClassesPage['code']}");

$pSubjectsPage = http_req($base . '/pages/admin/subjects.php', $cookies['principal']);
t($pSubjectsPage['code'] === 403 || $pSubjectsPage['code'] === 302,
    'Principal blocked from pages/admin/subjects.php', "HTTP {$pSubjectsPage['code']}");

$pClassesApi = http_req($base . '/api/classes.php', $cookies['principal']);
t($pClassesApi['code'] === 200, 'Principal GET /api/classes.php still works', "HTTP {$pClassesApi['code']}");

$tStaffApi = http_req($base . '/api/staff.php', $cookies['teacher']);
t($tStaffApi['code'] === 403, 'Teacher GET /api/staff.php returns 403', "HTTP {$tStaffApi['code']}");

$tStaffMemberApi = http_req($base . '/api/staff_member.php?id=1', $cookies['teacher']);
t($tStaffMemberApi['code'] === 403, 'Teacher GET /api/staff_member.php returns 403', "HTTP {$tStaffMemberApi['code']}");

$csrfMissing = http_req($base . '/api/finance/manage.php', $cookies['admin'], ['action' => 'create_expense_category', 'name' => 'NoCSRF']);
t($csrfMissing['code'] === 403, 'POST without CSRF token returns 403', "HTTP {$csrfMissing['code']}");

// Verify Principal/Teacher dashboards & reports APIs return 200 without PHP warnings
foreach ([
    ['principal', '/api/dashboard_principal.php'],
    ['principal', '/api/attendance/reports.php'],
    ['principal', '/api/finance/summary.php'],
    ['teacher',   '/api/dashboard_teacher.php'],
    ['student',   '/api/dashboard_student.php'],
    ['student',   '/api/my_attendance.php'],
    ['parent',    '/api/dashboard_parent.php'],
    ['parent',    '/api/dashboard_family.php'],
] as [$role, $ep]) {
    $res = http_req($base . $ep, $cookies[$role]);
    $okJson = $res['code'] === 200 && str_contains($res['body'], '"ok":true');
    t($okJson, "API {$role} GET {$ep}", "HTTP {$res['code']}");
}

foreach ($cookies as $ck) {
    @unlink($ck);
}

echo "\nfull_verify.php: {$pass} passed, {$fail} failed.\n";
exit($fail > 0 ? 1 : 0);
