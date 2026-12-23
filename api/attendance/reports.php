<?php
/**
 * GET /api/attendance/reports.php
 * Authoritative attendance reports from `student_attendance` + `school_calendar`.
 * Supports: monthly, yearly, grade_wise, section_wise, student.
 * Percentage = present / (present + absent + leave); null when no data.
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';
require_once ROOT . '/includes/attendance_helper.php';

require_role(['principal', 'admin', 'teacher']);
$user = current_user();
$pdo  = db();

$allowed = allowed_class_ids($user);
$year    = (int) ($_GET['year'] ?? date('Y'));
if ($year < 2000 || $year > 2100) {
    $year = (int) date('Y');
}
$month = trim((string) ($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}
$from = $month . '-01';
$to   = date('Y-m-t', strtotime($from));

$calCountYear  = att_working_days_count($pdo, "{$year}-01-01", "{$year}-12-31");
$calCountMonth = att_working_days_count($pdo, $from, $to);

$classFilterSql = '';
$classParams = [];
if ($user['role'] === 'teacher') {
    if (empty($allowed)) {
        json_ok([
            'calendar_set_month' => $calCountMonth > 0,
            'calendar_set_year'  => $calCountYear > 0,
            'monthly' => [], 'yearly' => [], 'grade_wise' => [], 'section_wise' => [],
        ]);
    }
    $phs = [];
    foreach ($allowed as $i => $cid) {
        $phs[] = ':ac' . $i;
        $classParams[':ac' . $i] = $cid;
    }
    $classFilterSql = ' AND sa.class_id IN (' . implode(',', $phs) . ')';
}

// Monthly daily breakdown (real data from student_attendance)
$mSt = $pdo->prepare("
    SELECT
        sa.attendance_date AS date,
        COALESCE(SUM(sa.status = 'present'), 0) AS present_cnt,
        COALESCE(SUM(sa.status = 'absent'), 0)  AS absent_cnt,
        COALESCE(SUM(sa.status = 'leave'), 0)   AS leave_cnt
    FROM student_attendance sa
    WHERE sa.attendance_date BETWEEN :from AND :to {$classFilterSql}
    GROUP BY sa.attendance_date
    ORDER BY sa.attendance_date ASC
");
$mSt->execute(array_merge([':from' => $from, ':to' => $to], $classParams));
$monthly = [];
foreach ($mSt->fetchAll() as $r) {
    $p = (int) $r['present_cnt'];
    $a = (int) $r['absent_cnt'];
    $l = (int) $r['leave_cnt'];
    $monthly[] = [
        'date' => $r['date'], 'present' => $p, 'absent' => $a, 'leave' => $l,
        'total' => $p + $a + $l, 'rate' => att_pct($p, $a, $l),
    ];
}

// Yearly monthly breakdown (summed counts, NOT averaged percentages)
$ySt = $pdo->prepare("
    SELECT
        DATE_FORMAT(sa.attendance_date, '%Y-%m') AS ym,
        COALESCE(SUM(sa.status = 'present'), 0) AS present_cnt,
        COALESCE(SUM(sa.status = 'absent'), 0)  AS absent_cnt,
        COALESCE(SUM(sa.status = 'leave'), 0)   AS leave_cnt
    FROM student_attendance sa
    WHERE sa.attendance_date BETWEEN :yfrom AND :yto {$classFilterSql}
    GROUP BY ym
    ORDER BY ym ASC
");
$ySt->execute(array_merge([':yfrom' => "{$year}-01-01", ':yto' => "{$year}-12-31"], $classParams));
$yearly = [];
foreach ($ySt->fetchAll() as $r) {
    $p = (int) $r['present_cnt'];
    $a = (int) $r['absent_cnt'];
    $l = (int) $r['leave_cnt'];
    $yearly[] = [
        'month' => $r['ym'], 'present' => $p, 'absent' => $a, 'leave' => $l,
        'total' => $p + $a + $l, 'rate' => att_pct($p, $a, $l),
    ];
}

// Grade-wise summed counts
$gSt = $pdo->prepare("
    SELECT
        c.name AS grade,
        COALESCE(SUM(sa.status = 'present'), 0) AS present_cnt,
        COALESCE(SUM(sa.status = 'absent'), 0)  AS absent_cnt,
        COALESCE(SUM(sa.status = 'leave'), 0)   AS leave_cnt
    FROM student_attendance sa
    JOIN classes c ON c.id = sa.class_id
    WHERE sa.attendance_date BETWEEN :from AND :to {$classFilterSql}
    GROUP BY c.name
    ORDER BY c.name ASC
");
$gSt->execute(array_merge([':from' => $from, ':to' => $to], $classParams));
$gradeWise = [];
foreach ($gSt->fetchAll() as $r) {
    $p = (int) $r['present_cnt'];
    $a = (int) $r['absent_cnt'];
    $l = (int) $r['leave_cnt'];
    $gradeWise[] = [
        'grade' => $r['grade'], 'present' => $p, 'absent' => $a, 'leave' => $l,
        'total' => $p + $a + $l, 'rate' => att_pct($p, $a, $l),
    ];
}

// Section-wise summed counts
$sSt = $pdo->prepare("
    SELECT
        c.id AS class_id, c.name AS grade, c.section,
        COALESCE(SUM(sa.status = 'present'), 0) AS present_cnt,
        COALESCE(SUM(sa.status = 'absent'), 0)  AS absent_cnt,
        COALESCE(SUM(sa.status = 'leave'), 0)   AS leave_cnt
    FROM student_attendance sa
    JOIN classes c ON c.id = sa.class_id
    WHERE sa.attendance_date BETWEEN :from AND :to {$classFilterSql}
    GROUP BY c.id, c.name, c.section
    ORDER BY c.name ASC, c.section ASC
");
$sSt->execute(array_merge([':from' => $from, ':to' => $to], $classParams));
$sectionWise = [];
foreach ($sSt->fetchAll() as $r) {
    $p = (int) $r['present_cnt'];
    $a = (int) $r['absent_cnt'];
    $l = (int) $r['leave_cnt'];
    $sectionWise[] = [
        'class_id' => (int) $r['class_id'], 'grade' => $r['grade'], 'section' => $r['section'],
        'present' => $p, 'absent' => $a, 'leave' => $l,
        'total' => $p + $a + $l, 'rate' => att_pct($p, $a, $l),
    ];
}

json_ok([
    'month'              => $month,
    'year'               => $year,
    'calendar_set_month' => $calCountMonth > 0,
    'calendar_set_year'  => $calCountYear > 0,
    'working_days_month' => $calCountMonth,
    'working_days_year'  => $calCountYear,
    'monthly'            => $monthly,
    'yearly'             => $yearly,
    'grade_wise'         => $gradeWise,
    'section_wise'       => $sectionWise,
]);
