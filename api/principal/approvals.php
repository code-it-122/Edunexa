<?php
/**
 * CASPA School OS – api/principal/approvals.php
 *
 * Principal & Admin review of teacher lesson plans and academic submissions.
 * Supports listing submissions, filtering by status, and approving/rejecting.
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
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $statusFilter = trim((string)($_GET['status'] ?? 'all'));

    $where = [];
    $params = [];

    if ($statusFilter !== 'all' && in_array($statusFilter, ['draft', 'submitted', 'approved', 'rejected'], true)) {
        $where[] = 'lp.status = ?';
        $params[] = $statusFilter;
    }

    $whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    $stmt = $conn->prepare("
        SELECT lp.id, lp.title, lp.planned_date, lp.status, lp.objectives, lp.content, lp.materials,
               lp.review_notes, lp.reviewed_at, lp.created_at,
               u.name as teacher_name, u.email as teacher_email,
               sub.name as subject_name, sub.code as subject_code,
               c.name as class_name, c.section as class_section,
               rev.name as reviewer_name
        FROM lesson_plans lp
        JOIN class_subjects cs ON lp.class_subject_id = cs.id
        JOIN users u ON lp.created_by = u.id
        JOIN subjects sub ON cs.subject_id = sub.id
        JOIN classes c ON cs.class_id = c.id
        LEFT JOIN users rev ON lp.reviewed_by = rev.id
        {$whereSql}
        ORDER BY 
            CASE lp.status 
                WHEN 'submitted' THEN 1 
                WHEN 'draft' THEN 2 
                WHEN 'rejected' THEN 3 
                WHEN 'approved' THEN 4 
            END,
            lp.planned_date DESC, lp.id DESC
    ");
    $stmt->execute($params);
    $plans = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get summary counts
    $countsStmt = $conn->query("
        SELECT 
            SUM(CASE WHEN status = 'submitted' THEN 1 ELSE 0 END) as pending_count,
            SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_count,
            SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected_count,
            COUNT(*) as total_count
        FROM lesson_plans
    ");
    $counts = $countsStmt->fetch(PDO::FETCH_ASSOC);

    json_ok([
        'plans' => $plans,
        'summary' => [
            'pending'  => (int)($counts['pending_count'] ?? 0),
            'approved' => (int)($counts['approved_count'] ?? 0),
            'rejected' => (int)($counts['rejected_count'] ?? 0),
            'total'    => (int)($counts['total_count'] ?? 0),
        ]
    ]);
}

if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?? $_POST;

    $id     = (int)($input['id'] ?? 0);
    $action = trim((string)($input['action'] ?? ''));
    $notes  = trim((string)($input['notes'] ?? ''));

    if ($id <= 0) {
        json_fail('Valid lesson plan ID is required.', 400);
    }

    if (!in_array($action, ['approve', 'reject'], true)) {
        json_fail('Action must be either "approve" or "reject".', 400);
    }

    // Check existence
    $chk = $conn->prepare("SELECT id, status, title FROM lesson_plans WHERE id = ?");
    $chk->execute([$id]);
    $existing = $chk->fetch(PDO::FETCH_ASSOC);
    if (!$existing) {
        json_fail('Lesson plan not found.', 404);
    }

    $newStatus = ($action === 'approve') ? 'approved' : 'rejected';

    $update = $conn->prepare("
        UPDATE lesson_plans 
        SET status = ?, 
            reviewed_by = ?, 
            reviewed_at = NOW(), 
            review_notes = ? 
        WHERE id = ?
    ");
    $update->execute([$newStatus, $user['id'], $notes ?: null, $id]);

    json_ok([
        'id'        => $id,
        'status'    => $newStatus,
        'message'   => "Lesson plan '{$existing['title']}' has been " . ($action === 'approve' ? 'approved' : 'rejected') . "."
    ]);
}

json_fail('Method not allowed.', 405);
