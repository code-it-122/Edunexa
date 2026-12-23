<?php
/**
 * GET/POST /api/certificates/index.php
 * - GET: principal/admin see all; teacher sees ONLY own certificates.
 * - POST (admin only, CSRF): issue (blocks if school_settings incomplete) or revoke.
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';
require_once ROOT . '/includes/settings.php';

require_role(['principal', 'admin', 'teacher']);
$user = current_user();
$pdo  = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($user['role'] === 'teacher') {
        $st = $pdo->prepare('
            SELECT c.id, c.certificate_no, c.staff_id, c.user_id, c.cert_type, c.title,
                   c.body_text, c.issue_date, c.through_date, c.status, c.revoke_reason, c.is_demo,
                   u.name AS staff_name, sp.employee_id, sp.designation
            FROM certificates c
            JOIN users u ON u.id = c.user_id
            JOIN staff_profiles sp ON sp.id = c.staff_id
            WHERE c.user_id = :uid
            ORDER BY c.id DESC
        ');
        $st->execute([':uid' => (int) $user['id']]);
        $rows = $st->fetchAll();
    } else {
        $rows = $pdo->query('
            SELECT c.id, c.certificate_no, c.staff_id, c.user_id, c.cert_type, c.title,
                   c.body_text, c.issue_date, c.through_date, c.status, c.revoke_reason, c.is_demo,
                   u.name AS staff_name, sp.employee_id, sp.designation
            FROM certificates c
            JOIN users u ON u.id = c.user_id
            JOIN staff_profiles sp ON sp.id = c.staff_id
            ORDER BY c.id DESC
        ')->fetchAll();
    }

    $settings = get_school_settings($pdo);
    json_ok([
        'certificates' => $rows,
        'missing_settings' => school_settings_missing($settings),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('Method not allowed.', 405);
}

require_role(['admin', 'principal']);
require_csrf();

$body = $_POST ?: (json_decode((string) file_get_contents('php://input'), true) ?: []);
$action = trim((string) ($body['action'] ?? 'issue'));

try {
    if ($action === 'revoke') {
        $id = (int) ($body['id'] ?? 0);
        $reason = trim((string) ($body['reason'] ?? ''));
        if ($id <= 0 || $reason === '') {
            json_fail('Certificate ID and revoke reason are required.', 422);
        }
        $pdo->prepare('
            UPDATE certificates SET status = "revoked", revoke_reason = :r, revoked_by = :u, revoked_at = NOW()
            WHERE id = :id
        ')->execute([':r' => $reason, ':u' => (int) $user['id'], ':id' => $id]);
        json_ok(['revoked' => true]);
    }

    // Issue certificate – block if school_settings are incomplete
    $settings = get_school_settings($pdo);
    $missing = school_settings_missing($settings);
    if (!empty($missing)) {
        json_fail('School settings incomplete. Please configure: ' . implode(', ', $missing), 422);
    }

    $staffId     = (int) ($body['staff_id'] ?? 0);
    $certType    = trim((string) ($body['cert_type'] ?? 'service'));
    $title       = trim((string) ($body['title'] ?? 'Certificate of Service'));
    $bodyText    = trim((string) ($body['body_text'] ?? ''));
    $issueDate   = trim((string) ($body['issue_date'] ?? date('Y-m-d')));
    $throughDate = trim((string) ($body['through_date'] ?? ''));
    if ($throughDate !== '') {
        $td = DateTime::createFromFormat('Y-m-d', $throughDate);
        if (!$td || $td->format('Y-m-d') !== $throughDate) {
            json_fail('Through-date must be a valid YYYY-MM-DD date.', 422);
        }
    } else {
        $throughDate = null;
    }

    $sSt = $pdo->prepare('
        SELECT sp.id, sp.user_id, sp.employee_id, sp.designation, sp.department, sp.joining_date, u.name
        FROM staff_profiles sp JOIN users u ON u.id = sp.user_id WHERE sp.id = :id LIMIT 1
    ');
    $sSt->execute([':id' => $staffId]);
    $staff = $sSt->fetch();
    if (!$staff) {
        json_fail('Staff member not found.', 404);
    }

    $pdo->beginTransaction();
    $year = (int) date('Y', strtotime($issueDate) ?: time());
    $pdo->prepare('INSERT INTO certificate_counters (year_num, last_seq) VALUES (:y, 1) ON DUPLICATE KEY UPDATE last_seq = last_seq + 1')
        ->execute([':y' => $year]);
    $seq = (int) $pdo->query("SELECT last_seq FROM certificate_counters WHERE year_num = {$year} FOR UPDATE")->fetchColumn();
    $certNo = sprintf('EDN-CERT-%04d-%06d', $year, $seq);

    $snapshot = [
        'school' => [
            'school_name'           => $settings['school_name'],
            'school_address'        => $settings['school_address'],
            'school_phone'          => $settings['school_phone'],
            'school_email'          => $settings['school_email'],
            'logo_path'             => $settings['logo_path'],
            'signatory_name'        => $settings['signatory_name'],
            'signatory_designation' => $settings['signatory_designation'],
            'signature_image_path'  => $settings['signature_image_path'],
            'stamp_image_path'      => $settings['stamp_image_path'],
        ],
        'staff' => $staff,
    ];

    $pdo->prepare('
        INSERT INTO certificates (certificate_no, staff_id, user_id, cert_type, title, body_text, issue_date, through_date, snapshot_json, status, issued_by)
        VALUES (:no, :sid, :uid, :type, :title, :body, :idt, :tdt, :snap, "issued", :by)
    ')->execute([
        ':no'    => $certNo,
        ':sid'   => (int) $staff['id'],
        ':uid'   => (int) $staff['user_id'],
        ':type'  => $certType,
        ':title' => $title,
        ':body'  => $bodyText,
        ':idt'   => $issueDate,
        ':tdt'   => $throughDate,
        ':snap'  => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
        ':by'    => (int) $user['id'],
    ]);
    $id = (int) $pdo->lastInsertId();
    $pdo->commit();

    json_ok(['id' => $id, 'certificate_no' => $certNo]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_fail(APP_DEBUG ? $e->getMessage() : 'Certificate operation failed.', 500);
}
