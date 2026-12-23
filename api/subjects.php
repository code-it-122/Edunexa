<?php
/**
 * CASPA School OS – api/subjects.php
 *
 * GET: Lists all subjects and class allocations.
 * POST (admin only): Adds a new subject.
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

// ── GET: List Subjects ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $sql = "
        SELECT s.id, s.name, s.code, s.created_at,
               COUNT(DISTINCT cs.class_id) AS class_count,
               COUNT(DISTINCT cs.teacher_id) AS teacher_count,
               GROUP_CONCAT(DISTINCT CONCAT(c.name, ' ', c.section) ORDER BY c.name SEPARATOR ', ') AS classes_offered
        FROM   subjects s
        LEFT JOIN class_subjects cs ON cs.subject_id = s.id
        LEFT JOIN classes c ON c.id = cs.class_id
        GROUP  BY s.id
        ORDER  BY s.name ASC
    ";
    $subjects = $pdo->query($sql)->fetchAll();

    json_ok([
        'subjects'   => $subjects,
        'can_manage' => ($user['role'] === 'admin'),
    ]);
    exit;
}

// ── POST: Add Subject ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($user['role'] !== 'admin') {
        json_fail('Only administrators can manage subjects.', 403);
        exit;
    }

    $name = trim((string) ($_POST['name'] ?? ''));
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));

    if ($name === '') {
        json_fail('Subject title is required.', 422);
        exit;
    }
    if ($code === '') {
        json_fail('Subject code is required.', 422);
        exit;
    }
    if (mb_strlen($name) > 100) {
        json_fail('Subject title cannot exceed 100 characters.', 422);
        exit;
    }
    if (mb_strlen($code) > 20) {
        json_fail('Subject code cannot exceed 20 characters.', 422);
        exit;
    }

    // Check code uniqueness
    $st = $pdo->prepare('SELECT id FROM subjects WHERE code = :code LIMIT 1');
    $st->execute([':code' => $code]);
    if ($st->fetch()) {
        json_fail('A subject with code "' . $code . '" already exists.', 409);
        exit;
    }

    $ins = $pdo->prepare('INSERT INTO subjects (name, code) VALUES (:name, :code)');
    $ins->execute([':name' => $name, ':code' => $code]);

    json_ok([
        'id'   => (int) $pdo->lastInsertId(),
        'name' => $name,
        'code' => $code,
    ]);
    exit;
}

json_fail('Method not allowed.', 405);
