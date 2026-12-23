<?php
/**
 * CASPA School OS – api/teacher/my_classes.php
 *
 * Teacher Classes & Roster API:
 *   - GET /api/teacher/my_classes.php                     : lists assigned classes & subjects for logged-in teacher
 *   - GET /api/teacher/my_classes.php?roster=1&class_id=N : roster for a class the teacher teaches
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
require_role('teacher');

$user = current_user();
$uid  = (int) $user['id'];
$pdo  = db();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_fail('Method not allowed.', 405);
    exit;
}

// ── 1. Roster Mode ───────────────────────────────────────────────────────────
if (isset($_GET['roster']) && isset($_GET['class_id'])) {
    $classId = (int) $_GET['class_id'];
    if ($classId <= 0) {
        json_fail('Invalid class ID.', 422);
        exit;
    }

    // Verify teacher teaches this class or is class teacher using distinct parameters
    $stCheck = $pdo->prepare('
        SELECT 1 FROM class_subjects WHERE class_id = ? AND teacher_id = ?
        UNION
        SELECT 1 FROM classes WHERE id = ? AND class_teacher_id = ?
        LIMIT 1
    ');
    $stCheck->execute([$classId, $uid, $classId, $uid]);
    if (!$stCheck->fetch()) {
        json_fail('Forbidden: You do not teach this class.', 403);
        exit;
    }

    $stStudents = $pdo->prepare('
        SELECT s.id, u.name, s.admission_number, s.gender
        FROM students s
        JOIN users u ON u.id = s.user_id
        WHERE s.class_id = ? AND u.is_active = 1
        ORDER BY u.name ASC
    ');
    $stStudents->execute([$classId]);
    $students = $stStudents->fetchAll();

    json_ok([
        'class_id' => $classId,
        'students' => $students
    ]);
    exit;
}

// ── 2. Classes List Mode ─────────────────────────────────────────────────────
try {
    $sql = '
        SELECT cs.id AS class_subject_id,
               c.id  AS class_id,
               c.name AS class_name,
               c.section AS class_section,
               s.name AS subject_name,
               s.code AS subject_code,
               (c.class_teacher_id = ?) AS is_class_teacher,
               (SELECT COUNT(*) FROM students st WHERE st.class_id = c.id) AS student_count
        FROM class_subjects cs
        JOIN classes c  ON c.id  = cs.class_id
        JOIN subjects s ON s.id = cs.subject_id
        WHERE cs.teacher_id = ?
        ORDER BY c.name ASC, c.section ASC, s.name ASC
    ';
    $st = $pdo->prepare($sql);
    $st->execute([$uid, $uid]);
    $classes = $st->fetchAll();

    // Calculate 30-day attendance rate for each class (from student_attendance)
    require_once ROOT . '/includes/attendance_helper.php';
    $thirtyDaysAgo = date('Y-m-d', strtotime('-30 days'));
    $todayStr      = date('Y-m-d');

    foreach ($classes as $i => $row) {
        $csid = (int) $row['class_subject_id'];
        $cid  = (int) $row['class_id'];
        $sum  = att_period_summary($pdo, $thirtyDaysAgo, $todayStr, [$cid]);

        $classes[$i]['class_id']         = $cid;
        $classes[$i]['class_subject_id'] = $csid;
        $classes[$i]['student_count']    = (int) $row['student_count'];
        $classes[$i]['is_class_teacher'] = (bool) $row['is_class_teacher'];
        $classes[$i]['attendance_rate']  = $sum['rate'];
    }

    json_ok(['classes' => $classes]);
} catch (Throwable $e) {
    error_log('[teacher/my_classes] ' . $e->getMessage());
    json_fail('Could not load classes: ' . $e->getMessage(), 500);
}
