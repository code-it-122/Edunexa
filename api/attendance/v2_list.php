<?php
/**
 * GET /api/attendance/v2_list.php?class_id=&date=&session=morning
 * Returns students in a class with their real `student_attendance` status (present/absent/leave).
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';
require_once ROOT . '/includes/attendance_helper.php';

require_role(['teacher', 'admin', 'principal']);
$user = current_user();
$pdo  = db();

$classId = (int) ($_GET['class_id'] ?? 0);
$date    = trim((string) ($_GET['date'] ?? date('Y-m-d')));
$session = trim((string) ($_GET['session'] ?? 'morning'));
if (!in_array($session, ['morning', 'afternoon'], true)) {
    $session = 'morning';
}

if ($classId <= 0) {
    json_fail('class_id is required.', 422);
}

$allowed = allowed_class_ids($user);
if (!in_array($classId, $allowed, true)) {
    json_fail('Forbidden: you do not have access to this class.', 403);
}

$cal = att_check_calendar_day($pdo, $date);

$st = $pdo->prepare('
    SELECT
        s.id AS student_id,
        s.admission_number,
        u.name AS student_name,
        u.email AS student_email,
        sa.status AS attendance_status,
        sa.remarks
    FROM students s
    JOIN users u ON u.id = s.user_id
    LEFT JOIN student_attendance sa
           ON sa.student_id = s.id
          AND sa.attendance_date = :dt
          AND sa.session = :sess
    WHERE s.class_id = :cid
      AND (s.status IS NULL OR s.status = "active")
    ORDER BY u.name ASC
');
$st->execute([':dt' => $date, ':sess' => $session, ':cid' => $classId]);
$students = $st->fetchAll();

$counts = ['total' => count($students), 'present' => 0, 'absent' => 0, 'leave' => 0, 'unmarked' => 0];
foreach ($students as $r) {
    $s = $r['attendance_status'] ?? '';
    if (isset($counts[$s])) {
        $counts[$s]++;
    } else {
        $counts['unmarked']++;
    }
}

json_ok([
    'class_id' => $classId,
    'date'     => $date,
    'session'  => $session,
    'calendar' => $cal,
    'students' => $students,
    'counts'   => $counts,
    'edit_window_days' => att_edit_window_days($pdo),
]);
