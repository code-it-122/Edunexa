<?php
/**
 * CASPA School OS – api/principal/timetable.php
 *
 * Principal & Admin Master Timetable API:
 * Filter master timetable by class_id or teacher_id.
 */

declare(strict_types=1);

header('Content-Type: application/json');

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/response.php';

session_boot();
require_login();
require_role(['principal', 'admin']);

$pdo = db();

try {
    $classId   = isset($_GET['class_id']) && $_GET['class_id'] !== '' ? (int) $_GET['class_id'] : null;
    $teacherId = isset($_GET['teacher_id']) && $_GET['teacher_id'] !== '' ? (int) $_GET['teacher_id'] : null;

    // Filter dropdown helpers
    $classes  = $pdo->query('SELECT id, name, section FROM classes ORDER BY name, section')->fetchAll();
    $teachers = $pdo->query('SELECT id, name FROM users WHERE role = "teacher" AND is_active = 1 ORDER BY name')->fetchAll();
    $periods  = $pdo->query('SELECT id, period_number, label, start_time, end_time, is_break FROM periods ORDER BY period_number')->fetchAll();

    // Query slots
    $where = [];
    $params = [];

    if ($classId !== null) {
        $where[] = 'ts.class_id = ?';
        $params[] = $classId;
    }
    if ($teacherId !== null) {
        $where[] = 'cs.teacher_id = ?';
        $params[] = $teacherId;
    }

    $whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    $sql = "
        SELECT ts.id, ts.day_of_week, ts.period_id, ts.room,
               p.period_number, p.label AS period_label, p.start_time, p.end_time, p.is_break,
               c.id AS class_id, c.name AS class_name, c.section AS class_section,
               s.name AS subject_name, s.code AS subject_code,
               u.name AS teacher_name
        FROM timetable_slots ts
        JOIN periods p ON p.id = ts.period_id
        LEFT JOIN class_subjects cs ON cs.id = ts.class_subject_id
        LEFT JOIN classes c ON c.id = ts.class_id
        LEFT JOIN subjects s ON s.id = cs.subject_id
        LEFT JOIN users u ON u.id = cs.teacher_id
        $whereSql
        ORDER BY ts.day_of_week ASC, p.period_number ASC
    ";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $slots = $st->fetchAll();

    json_ok([
        'classes'  => $classes,
        'teachers' => $teachers,
        'periods'  => $periods,
        'slots'    => $slots,
    ]);
} catch (Throwable $e) {
    error_log('[principal/timetable] ' . $e->getMessage());
    json_fail('Could not load school timetable.', 500);
}
