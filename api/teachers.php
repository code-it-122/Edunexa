<?php
/**
 * CASPA School OS – api/teachers.php
 *
 * GET: Lists all teachers and their assigned classes/subjects.
 * POST (admin only):
 *   - action=create: add new teacher
 *   - action=toggle_status: activate/deactivate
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
require_role(['admin', 'principal']);

$user = current_user();
$pdo  = db();

// ── GET: List Teachers ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $sql = "
        SELECT u.id, u.name, u.email, u.is_active, u.created_at,
               COUNT(DISTINCT cs.id) AS assigned_subjects_count,
               COUNT(DISTINCT cs.class_id) AS assigned_classes_count,
               GROUP_CONCAT(DISTINCT CONCAT(c.name, ' ', c.section, ': ', s.name) ORDER BY c.name SEPARATOR '; ') AS teaching_summary
        FROM   users u
        LEFT JOIN class_subjects cs ON cs.teacher_id = u.id
        LEFT JOIN classes c ON c.id = cs.class_id
        LEFT JOIN subjects s ON s.id = cs.subject_id
        WHERE  u.role = 'teacher'
        GROUP  BY u.id
        ORDER  BY u.name ASC
    ";
    $teachers = $pdo->query($sql)->fetchAll();

    json_ok([
        'teachers'   => $teachers,
        'can_manage' => ($user['role'] === 'admin'),
    ]);
    exit;
}

// ── POST: Admin Only ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if ($user['role'] !== 'admin') {
        json_fail('Only administrators can modify teacher records.', 403);
        exit;
    }

    $action = $_POST['action'] ?? 'create';

    if ($action === 'create') {
        $name     = trim((string) ($_POST['name'] ?? ''));
        $email    = trim((string) ($_POST['email'] ?? ''));
        $rawPass  = trim((string) ($_POST['password'] ?? ''));
        $generated = false;
        if ($rawPass === '') {
            $rawPass   = 'Edn-' . bin2hex(random_bytes(5));
            $generated = true;
        }
        $password = $rawPass;

        if ($name === '') {
            json_fail('Teacher full name is required.', 422);
            exit;
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_fail('A valid email address is required.', 422);
            exit;
        }

        // Check if email already registered
        $st = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $st->execute([':email' => $email]);
        if ($st->fetch()) {
            json_fail('An account with this email address already exists.', 409);
            exit;
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $ins = $pdo->prepare('INSERT INTO users (name, email, password_hash, role, is_active) VALUES (:name, :email, :pw, "teacher", 1)');
        $ins->execute([
            ':name'  => $name,
            ':email' => $email,
            ':pw'    => $hash,
        ]);

        json_ok(['id' => (int) $pdo->lastInsertId(), 'name' => $name]);
        exit;
    }

    if ($action === 'toggle_status') {
        $id = (int) ($_POST['id'] ?? 0);
        if (!$id) {
            json_fail('Missing teacher ID.', 422);
            exit;
        }

        $st = $pdo->prepare('SELECT id, is_active FROM users WHERE id = :id AND role = "teacher" LIMIT 1');
        $st->execute([':id' => $id]);
        $target = $st->fetch();

        if (!$target) {
            json_fail('Teacher not found.', 404);
            exit;
        }

        $newStatus = $target['is_active'] ? 0 : 1;
        $up = $pdo->prepare('UPDATE users SET is_active = :st WHERE id = :id');
        $up->execute([':st' => $newStatus, ':id' => $id]);

        json_ok(['id' => $id, 'is_active' => $newStatus]);
        exit;
    }

    json_fail('Unknown action.', 400);
    exit;
}

json_fail('Method not allowed.', 405);
