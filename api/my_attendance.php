<?php
/**
 * CASPA School OS – api/my_attendance.php
 *
 * GET [?student_id=]   student + parent only.
 *   student → always their own record
 *   parent  → one of their linked children (defaults to the first); any other id → 403
 *
 * Returns the child's attendance: overall summary, a per-subject breakdown,
 * and the 60 most recent records. Rate = present / all records.
 */

declare(strict_types=1);

header('Content-Type: application/json');

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__));
}

require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';

session_boot();
require_login();
require_role(['student', 'parent']);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_fail('Method not allowed.', 405);
}

$user = current_user();
$pdo  = db();

$allowedIds = restricted_student_ids($user) ?? [];
if (!$allowedIds) {
    json_ok(['children' => [], 'selected' => null, 'summary' => null, 'by_subject' => [], 'records' => []]);
}

$in = implode(',', array_fill(0, count($allowedIds), '?'));
$st = $pdo->prepare("
    SELECT s.id, s.admission_number, u.name,
           c.name AS class_name, c.section AS class_section
    FROM students s
    JOIN users u ON u.id = s.user_id
    LEFT JOIN classes c ON c.id = s.class_id
    WHERE s.id IN ($in)
    ORDER BY u.name ASC
");
$st->execute($allowedIds);
$kids = $st->fetchAll();

$requested = isset($_GET['student_id']) && $_GET['student_id'] !== '' ? (int) $_GET['student_id'] : null;
if ($requested !== null && !in_array($requested, $allowedIds, true)) {
    json_fail('Forbidden: you do not have permission to view this student.', 403);
}
$selected = $kids[0];
if ($requested !== null) {
    foreach ($kids as $k) {
        if ((int) $k['id'] === $requested) { $selected = $k; break; }
    }
}
$sid = (int) $selected['id'];

require_once ROOT . '/includes/attendance_helper.php';

// Authoritative summary from student_attendance
$sum       = att_student_summary($pdo, $sid);
$total     = $sum['marked'];
$bySubject = att_student_by_session($pdo, $sid);
$recent    = att_student_recent($pdo, $sid, 60);

json_ok([
    'children' => array_map(fn($k) => [
        'id'   => (int) $k['id'],
        'name' => $k['name'],
        'class_name' => trim(($k['class_name'] ?? '') . ' - ' . ($k['class_section'] ?? ''), ' -'),
    ], $kids),
    'selected' => [
        'id'               => $sid,
        'name'             => $selected['name'],
        'admission_number' => $selected['admission_number'],
        'class_name'       => trim(($selected['class_name'] ?? '') . ' - ' . ($selected['class_section'] ?? ''), ' -'),
    ],
    'summary' => [
        'total'        => $total,
        'present'      => $sum['present'],
        'absent'       => $sum['absent'],
        'late'         => 0,
        'excused'      => $sum['leave'],
        'leave'        => $sum['leave'],
        'working_days' => $sum['working_days'],
        'unmarked'     => $sum['unmarked'],
        'calendar_set' => $sum['calendar_set'],
        'rate'         => $sum['rate'],
    ],
    'by_subject' => $bySubject,
    'records'    => $recent,
]);
