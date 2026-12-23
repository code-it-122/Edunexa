<?php
/**
 * CASPA School OS – api/attendance/overview.php
 *
 * GET ?from=YYYY-MM-DD&to=YYYY-MM-DD&session=all|morning|afternoon (or ?date=YYYY-MM-DD)
 * Admin & Principal only.
 * Reads from `student_attendance` + `school_calendar` via includes/attendance_helper.php.
 */

declare(strict_types=1);

header('Content-Type: application/json');

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';
require_once ROOT . '/includes/attendance_helper.php';

session_boot();
require_login();
require_role(['admin', 'principal']);

$pdo = db();
$rangeRow = $pdo->query('SELECT MIN(attendance_date) AS min_date, MAX(attendance_date) AS max_date FROM student_attendance')->fetch();
$minAvail = $rangeRow['min_date'] ?? null;
$maxAvail = $rangeRow['max_date'] ?? null;

$singleDate = trim((string) ($_GET['date'] ?? ''));
if (empty($_GET['from']) && empty($_GET['to']) && $singleDate === '' && $maxAvail !== null) {
    $to   = (string) $maxAvail;
    $from = date('Y-m-d', strtotime($to . ' -29 days'));
} else {
    $from = trim((string) ($_GET['from'] ?? ($singleDate !== '' ? $singleDate : date('Y-m-d'))));
    $to   = trim((string) ($_GET['to']   ?? ($singleDate !== '' ? $singleDate : date('Y-m-d'))));
}
$session = trim((string) ($_GET['session'] ?? 'all'));
if (!in_array($session, ['all', 'morning', 'afternoon'], true)) {
    $session = 'all';
}

foreach ([$from, $to] as $dt) {
    $d = DateTime::createFromFormat('Y-m-d', $dt);
    if (!$d || $d->format('Y-m-d') !== $dt) {
        json_fail('Invalid date format (expected YYYY-MM-DD).', 422);
    }
}
if ($from > $to) {
    [$from, $to] = [$to, $from];
}
$workingDays = att_working_days_count($pdo, $from, $to);
$sessionsPerDay = $session === 'all' ? 2 : 1;

$sessJoin = $session === 'all' ? '' : ' AND sa.session = :sess';
$params = [':from' => $from, ':to' => $to];
if ($session !== 'all') {
    $params[':sess'] = $session;
}

$st = $pdo->prepare("
    SELECT c.id AS class_id,
           c.name AS class_name,
           c.section AS class_section,
           COALESCE(u.name, 'Unassigned') AS teacher_name,
           (SELECT COUNT(*) FROM students s WHERE s.class_id = c.id AND (s.status IS NULL OR s.status = 'active') AND s.is_demo_extra = 0) AS active_students,
           COUNT(sa.id) AS records,
           COALESCE(SUM(sa.status = 'present'), 0) AS present,
           COALESCE(SUM(sa.status = 'absent'),  0) AS absent,
           COALESCE(SUM(sa.status = 'leave'),   0) AS leave_cnt
    FROM classes c
    LEFT JOIN users u ON u.id = c.class_teacher_id
    LEFT JOIN student_attendance sa
           ON sa.class_id = c.id
          AND sa.attendance_date BETWEEN :from AND :to
          {$sessJoin}
    GROUP BY c.id, c.name, c.section, u.name
    ORDER BY c.name, c.section
");
$st->execute($params);
$rows = $st->fetchAll();

$totals = ['records' => 0, 'present' => 0, 'absent' => 0, 'leave' => 0, 'unmarked' => 0, 'marked' => 0, 'pending' => 0];
$byGrade = [];

foreach ($rows as &$r) {
    $r['class_id']        = (int) $r['class_id'];
    $r['active_students'] = (int) $r['active_students'];
    $r['records']         = (int) $r['records'];
    $r['present']         = (int) $r['present'];
    $r['absent']          = (int) $r['absent'];
    $r['leave']           = (int) $r['leave_cnt'];
    $r['excused']         = $r['leave'];
    $r['late']            = 0;

    $expected = $r['active_students'] * $workingDays * $sessionsPerDay;
    $r['expected'] = $expected;
    $r['unmarked'] = max(0, $expected - $r['records']);
    $r['marked']   = $r['records'] > 0;
    $r['rate']     = att_pct($r['present'], $r['absent'], $r['leave']);

    $totals['records']  += $r['records'];
    $totals['present']  += $r['present'];
    $totals['absent']   += $r['absent'];
    $totals['leave']    += $r['leave'];
    $totals['unmarked'] += $r['unmarked'];
    $totals[$r['marked'] ? 'marked' : 'pending']++;

    $g = $r['class_name'];
    if (!isset($byGrade[$g])) {
        $byGrade[$g] = ['grade' => $g, 'sections' => 0, 'present' => 0, 'absent' => 0, 'leave' => 0, 'unmarked' => 0, 'records' => 0];
    }
    $byGrade[$g]['sections']++;
    $byGrade[$g]['present']  += $r['present'];
    $byGrade[$g]['absent']   += $r['absent'];
    $byGrade[$g]['leave']    += $r['leave'];
    $byGrade[$g]['unmarked'] += $r['unmarked'];
    $byGrade[$g]['records']  += $r['records'];
}
unset($r);

$gradeSummary = [];
foreach ($byGrade as $gRow) {
    $gRow['rate'] = att_pct($gRow['present'], $gRow['absent'], $gRow['leave']);
    $gradeSummary[] = $gRow;
}

$totals['rate'] = att_pct($totals['present'], $totals['absent'], $totals['leave']);
$trend = att_daily_trend($pdo, $from, $to);

json_ok([
    'from'            => $from,
    'to'              => $to,
    'session'         => $session,
    'available_range' => ['min_date' => $minAvail, 'max_date' => $maxAvail],
    'calendar_set'    => $workingDays > 0,
    'working_days'    => $workingDays,
    'grade_summary'   => $gradeSummary,
    'periods'         => $rows,
    'totals'          => $totals,
    'trend'           => $trend,
]);
