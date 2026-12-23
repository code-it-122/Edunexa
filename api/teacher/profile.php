<?php
/**
 * GET/POST /api/teacher/profile.php
 * Teacher's own staff profile (employee_id, designation, department, joining_date,
 * qualifications, work_history, teaching_assignments, contact).
 * POST (CSRF required): allows updating permitted fields only (phone, password).
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';
require_once ROOT . '/includes/staff_queries.php';

require_role('teacher');
$user = current_user();
$uid  = (int) $user['id'];
$pdo  = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $body   = $_POST ?: (json_decode((string) file_get_contents('php://input'), true) ?: []);
    $action = trim((string) ($body['action'] ?? 'update_contact'));

    if ($action === 'update_contact') {
        $phone = trim((string) ($body['phone'] ?? ''));
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{6,25}$/', $phone)) {
            json_fail('Please enter a valid phone number.', 422);
        }
        $pdo->prepare('UPDATE staff_profiles SET phone = :p WHERE user_id = :uid')
            ->execute([':p' => $phone !== '' ? $phone : null, ':uid' => $uid]);
        json_ok(['updated' => true, 'phone' => $phone]);
    }

    if ($action === 'change_password') {
        $cur = (string) ($body['current_password'] ?? '');
        $new = (string) ($body['new_password'] ?? '');
        if ($cur === '' || strlen($new) < 6) {
            json_fail('Current password and a new password (min 6 chars) are required.', 422);
        }
        $st = $pdo->prepare('SELECT password_hash FROM users WHERE id = :uid LIMIT 1');
        $st->execute([':uid' => $uid]);
        $hash = (string) $st->fetchColumn();
        if (!$hash || !password_verify($cur, $hash)) {
            json_fail('Current password is incorrect.', 422);
        }
        $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :uid')
            ->execute([':h' => password_hash($new, PASSWORD_DEFAULT), ':uid' => $uid]);
        json_ok(['password_changed' => true]);
    }

    json_fail('Unknown action.', 422);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_fail('Method not allowed.', 405);
}

$uSt = $pdo->prepare('SELECT id, name, email, role, created_at FROM users WHERE id = :uid LIMIT 1');
$uSt->execute([':uid' => $uid]);
$uRow = $uSt->fetch();

$spSt = $pdo->prepare('SELECT * FROM staff_profiles WHERE user_id = :uid LIMIT 1');
$spSt->execute([':uid' => $uid]);
$staffProfile = $spSt->fetch();

$qualifications = [];
$workHistory    = [];
$experience     = null;
if ($staffProfile) {
    $qSt = $pdo->prepare('SELECT * FROM staff_qualifications WHERE staff_id = :sid ORDER BY year_completed DESC, id DESC');
    $qSt->execute([':sid' => (int) $staffProfile['id']]);
    $qualifications = $qSt->fetchAll();

    $wSt = $pdo->prepare('SELECT * FROM staff_work_history WHERE staff_id = :sid ORDER BY from_date DESC, id DESC');
    $wSt->execute([':sid' => (int) $staffProfile['id']]);
    $workHistory = $wSt->fetchAll();

    if (function_exists('compute_staff_experience')) {
        $experience = compute_staff_experience($staffProfile['joining_date'] ?? null, $workHistory);
    }
}

$assignedSt = $pdo->prepare('
    SELECT cs.id AS class_subject_id, c.id AS class_id, c.name AS class_name, c.section AS class_section,
           s.name AS subject_name, s.code AS subject_code,
           (SELECT COUNT(*) FROM students st WHERE st.class_id = c.id AND (st.status IS NULL OR st.status = "active") AND st.is_demo_extra = 0) AS student_count
    FROM class_subjects cs
    JOIN classes c ON c.id = cs.class_id
    JOIN subjects s ON s.id = cs.subject_id
    WHERE cs.teacher_id = :uid
    ORDER BY c.name, c.section, s.name
');
$assignedSt->execute([':uid' => $uid]);
$assigned = $assignedSt->fetchAll();

$ctSt = $pdo->prepare('SELECT id, name, section FROM classes WHERE class_teacher_id = :uid ORDER BY name, section');
$ctSt->execute([':uid' => $uid]);
$classTeacherOf = $ctSt->fetchAll();

$allowed = allowed_class_ids($user);
$totalStudents = 0;
if (!empty($allowed)) {
    $phs = implode(',', array_fill(0, count($allowed), '?'));
    $sSt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE class_id IN ({$phs}) AND (status IS NULL OR status = 'active') AND is_demo_extra = 0");
    $sSt->execute($allowed);
    $totalStudents = (int) $sSt->fetchColumn();
}

$ayLabel  = $pdo->query('SELECT label FROM academic_years WHERE is_current = 1 ORDER BY id DESC LIMIT 1')->fetchColumn() ?: null;
$subjects = array_values(array_unique(array_map(static fn($r) => (string) $r['subject_name'], $assigned)));

json_ok([
    'user'             => $uRow,
    'staff_profile'    => $staffProfile ?: null,
    'qualifications'   => $qualifications,
    'work_history'     => $workHistory,
    'experience'       => $experience,
    'assigned'         => $assigned,
    'class_teacher_of' => $classTeacherOf,
    'subjects'         => $subjects,
    'total_students'   => $totalStudents,
    'academic_year'    => $ayLabel,
]);
