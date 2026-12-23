<?php
/**
 * CASPA School OS – api/principal/reports.php
 *
 * Executive Reports & Analytics (Principal & Admin)
 * School-wide KPIs, attendance trends, faculty ratios, and subject performance indices.
 */

declare(strict_types=1);

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/response.php';

session_boot();
$user = current_user();
if (!$user) {
    json_fail('Authentication required.', 401);
}

if (!in_array($user['role'], ['principal', 'admin'], true)) {
    json_fail('Forbidden: Principal or Admin access required.', 403);
}

$conn = db();

// 1. Basic Counts & Faculty Ratio
$studentCount = (int)$conn->query("SELECT COUNT(*) FROM students WHERE (status IS NULL OR status = 'active') AND is_demo_extra = 0")->fetchColumn();
$teacherCount = (int)$conn->query("SELECT COUNT(*) FROM staff_profiles WHERE status = 'active'")->fetchColumn();
$classCount   = (int)$conn->query("SELECT COUNT(*) FROM classes")->fetchColumn();

$ratio = $teacherCount > 0 ? round($studentCount / $teacherCount, 1) : null;

// 2. Attendance Overview & 7-Day Trend (authoritative student_attendance helper)
require_once ROOT . '/includes/attendance_helper.php';
$attPeriod = att_period_summary($conn, date('Y-m-d', strtotime('-30 days')), date('Y-m-d'));
$totalAttRecords   = $attPeriod['marked'];
$presentAttRecords = $attPeriod['present'];
$schoolAttRate     = $attPeriod['rate']; // null when no data (never hardcoded)

$rawTrend = att_daily_trend($conn, date('Y-m-d', strtotime('-6 days')), date('Y-m-d'));
$attendanceTrend = array_map(function($t) {
    return [
        'date'           => $t['date'],
        'day_name'       => date('D, M j', strtotime($t['date'])),
        'attendance_pct' => $t['rate'],
        'present_count'  => $t['present'],
        'total_logged'   => $t['records'],
    ];
}, $rawTrend);

// 3. Academic Subject Performance Indices
$subjectStmt = $conn->query("
    SELECT sub.id, sub.name, sub.code,
           COUNT(em.id) as marks_count,
           AVG(em.marks) as avg_marks,
           AVG(es.max_marks) as avg_max,
           SUM(CASE WHEN (em.marks / es.max_marks) >= 0.5 THEN 1 ELSE 0 END) as pass_count
    FROM subjects sub
    JOIN class_subjects cs ON sub.id = cs.subject_id
    JOIN exam_subjects es ON cs.id = es.class_subject_id
    JOIN exam_marks em ON es.id = em.exam_subject_id
    GROUP BY sub.id
    ORDER BY avg_marks DESC
");
$subjects = $subjectStmt->fetchAll(PDO::FETCH_ASSOC);

$subjectIndices = array_map(function($s) {
    $avgMarks = (float)$s['avg_marks'];
    $avgMax   = (float)$s['avg_max'];
    $total    = (int)$s['marks_count'];
    $pass     = (int)$s['pass_count'];
    $pct      = $avgMax > 0 ? round(($avgMarks / $avgMax) * 100, 1) : 0;
    return [
        'subject_id'   => (int)$s['id'],
        'subject_name' => $s['name'],
        'subject_code' => $s['code'],
        'candidates'   => $total,
        'average_pct'  => $pct,
        'pass_rate'    => $total > 0 ? round(($pass / $total) * 100, 1) : null,
    ];
}, $subjects);

// 4. Curriculum & Lesson Plan Submission Health
$lpStmt = $conn->query("
    SELECT 
        COUNT(*) as total_plans,
        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_plans,
        SUM(CASE WHEN status = 'submitted' THEN 1 ELSE 0 END) as pending_plans
    FROM lesson_plans
");
$lpStats = $lpStmt->fetch(PDO::FETCH_ASSOC);
$totalPlans    = (int)($lpStats['total_plans'] ?? 0);
$approvedPlans = (int)($lpStats['approved_plans'] ?? 0);
$planHealth    = $totalPlans > 0 ? round(($approvedPlans / $totalPlans) * 100, 1) : null;

// 5. Real Finance Summary
require_once ROOT . '/includes/finance.php';
$fin = finance_summary($conn);

json_ok([
    'kpis' => [
        'student_count'        => $studentCount,
        'teacher_count'        => $teacherCount,
        'class_count'          => $classCount,
        'student_teacher_ratio'=> $ratio !== null ? "{$ratio}:1" : null,
        'attendance_rate'      => $schoolAttRate,
        'curriculum_health'    => $planHealth,
        'fees_collected'       => $fin['collected'],
        'fees_pending'         => $fin['pending'],
        'expenditure'          => $fin['expenditure'],
        'total_budget'         => $fin['total_budget'],
    ],
    'attendance_trend' => $attendanceTrend,
    'subject_indices'  => $subjectIndices,
]);
