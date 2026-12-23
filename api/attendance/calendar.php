<?php
/**
 * GET/POST /api/attendance/calendar.php
 * Manages `school_calendar` working days, holidays, weekends, exams, events.
 * Admin writes; all authenticated staff can read.
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';

require_role(['principal', 'admin', 'teacher']);
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $month = trim((string) ($_GET['month'] ?? date('Y-m')));
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        $month = date('Y-m');
    }
    $st = $pdo->prepare('SELECT * FROM school_calendar WHERE calendar_date LIKE :m ORDER BY calendar_date ASC');
    $st->execute([':m' => $month . '%']);
    json_ok(['month' => $month, 'days' => $st->fetchAll()]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('Method not allowed.', 405);
}

require_role('admin');
require_csrf();
$user = current_user();
$body = $_POST ?: (json_decode((string) file_get_contents('php://input'), true) ?: []);
$action = trim((string) ($body['action'] ?? 'save_day'));

if ($action === 'mark_weekends') {
    $month = trim((string) ($body['month'] ?? date('Y-m')));
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        json_fail('Valid YYYY-MM month required.', 422);
    }
    $daysInMonth = (int) date('t', strtotime($month . '-01'));
    $ins = $pdo->prepare('
        INSERT INTO school_calendar (calendar_date, day_type, label, created_by)
        VALUES (:dt, "holiday", "Weekend Holiday", :u)
        ON DUPLICATE KEY UPDATE day_type = "holiday", label = "Weekend Holiday"
    ');
    $marked = 0;
    $pdo->beginTransaction();
    for ($d = 1; $d <= $daysInMonth; $d++) {
        $dt  = sprintf('%s-%02d', $month, $d);
        $dow = (int) date('N', strtotime($dt));
        if ($dow >= 6) {
            $ins->execute([':dt' => $dt, ':u' => (int) $user['id']]);
            $marked++;
        }
    }
    $pdo->commit();
    json_ok(['marked' => $marked, 'month' => $month]);
}

$date  = trim((string) ($body['calendar_date'] ?? ''));
$type  = trim((string) ($body['day_type'] ?? 'working'));
$label = trim((string) ($body['label'] ?? ''));

$d = DateTime::createFromFormat('Y-m-d', $date);
if (!$d || $d->format('Y-m-d') !== $date) {
    json_fail('Valid YYYY-MM-DD date required.', 422);
}
if (!in_array($type, ['working', 'holiday', 'weekend', 'exam', 'event'], true)) {
    json_fail('Invalid day type.', 422);
}

$pdo->prepare('
    INSERT INTO school_calendar (calendar_date, day_type, label, created_by)
    VALUES (:dt, :t, :l, :u)
    ON DUPLICATE KEY UPDATE day_type = VALUES(day_type), label = VALUES(label)
')->execute([':dt' => $date, ':t' => $type, ':l' => $label ?: null, ':u' => (int) $user['id']]);

json_ok(['saved' => true, 'calendar_date' => $date, 'day_type' => $type]);
