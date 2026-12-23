<?php
/**
 * CASPA School OS – api/student/timetable.php
 *
 * GET /api/student/timetable.php
 * Returns the weekly timetable schedule for the logged-in student's class.
 */

declare(strict_types=1);

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/response.php';

session_boot();
require_login();
require_role('student');

$user = current_user();
$uid  = (int) $user['id'];
$pdo  = db();

try {
    // 1. Resolve student and class
    $stStudent = $pdo->prepare("
        SELECT s.id AS student_id, s.class_id, c.name AS class_name, c.section
        FROM   students s
        JOIN   classes c ON c.id = s.class_id
        WHERE  s.user_id = :uid
        LIMIT  1
    ");
    $stStudent->execute([':uid' => $uid]);
    $student = $stStudent->fetch();

    if (!$student || !$student['class_id']) {
        json_fail('No active class enrollment found for this student account.', 404);
        exit;
    }

    $classId = (int) $student['class_id'];

    // 2. Fetch all periods
    $periods = $pdo->query("SELECT id, period_number, label, start_time, end_time, is_break FROM periods ORDER BY period_number ASC")->fetchAll();

    // 3. Fetch timetable slots for this class
    $stSlots = $pdo->prepare("
        SELECT ts.id, ts.day_of_week, ts.period_id, ts.room,
               p.period_number, p.label AS period_label, p.start_time, p.end_time, p.is_break,
               s.name AS subject_name, s.code AS subject_code,
               u.name AS teacher_name
        FROM   timetable_slots ts
        JOIN   periods p ON p.id = ts.period_id
        LEFT JOIN class_subjects cs ON cs.id = ts.class_subject_id
        LEFT JOIN subjects s ON s.id = cs.subject_id
        LEFT JOIN users u ON u.id = cs.teacher_id
        WHERE  ts.class_id = :cid
        ORDER  BY ts.day_of_week ASC, p.period_number ASC
    ");
    $stSlots->execute([':cid' => $classId]);
    $slots = $stSlots->fetchAll();

    $todayDay = (int) date('N'); // 1=Mon ... 7=Sun

    json_ok([
        'class_name' => $student['class_name'] . ' - ' . $student['section'],
        'today_day'  => $todayDay,
        'periods'    => $periods,
        'slots'      => $slots,
    ]);
} catch (Throwable $e) {
    error_log('[student/timetable] ' . $e->getMessage());
    json_fail('Could not load timetable.', 500);
}
