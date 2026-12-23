<?php
/**
 * POST /api/attendance/v2_save.php
 * Saves attendance into `student_attendance` (real `leave` status, morning/afternoon session).
 * Validates CSRF, role, class scope, working day, edit window, no future date, student belongs to class.
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';
require_once ROOT . '/includes/attendance_helper.php';

require_role(['teacher', 'admin']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('Method not allowed.', 405);
}
require_csrf();

$user = current_user();
$body = $_POST ?: (json_decode((string) file_get_contents('php://input'), true) ?: []);

$classId = (int) ($body['class_id'] ?? 0);
$date    = trim((string) ($body['date'] ?? ''));
$session = trim((string) ($body['session'] ?? 'morning'));
$records = $body['records'] ?? [];

if ($classId <= 0 || !is_array($records) || empty($records)) {
    json_fail('class_id and non-empty records array are required.', 422);
}

$allowed = allowed_class_ids($user);
if (!in_array($classId, $allowed, true)) {
    json_fail('Forbidden: you do not have access to this class.', 403);
}

try {
    $res = att_save_batch(db(), $classId, $date, $session, $records, (int) $user['id'], $user['role']);
    json_ok($res);
} catch (InvalidArgumentException $e) {
    json_fail($e->getMessage(), 422);
} catch (Throwable $e) {
    json_fail(APP_DEBUG ? $e->getMessage() : 'Failed to save attendance.', 500);
}
