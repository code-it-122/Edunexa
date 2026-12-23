<?php
/**
 * GET/POST /api/settings/school.php
 * Single-row school settings + safe image uploads (logo, signature, stamp).
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';
require_once ROOT . '/includes/settings.php';

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    require_role(['principal', 'admin', 'teacher']);
    $settings = get_school_settings($pdo);
    json_ok([
        'settings' => $settings,
        'missing'  => school_settings_missing($settings),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('Method not allowed.', 405);
}

require_role('admin');
require_csrf();
$user = current_user();

try {
    $current = get_school_settings($pdo);
    $logoPath  = $current['logo_path'] ?? null;
    $sigPath   = $current['signature_image_path'] ?? null;
    $stampPath = $current['stamp_image_path'] ?? null;

    if (!empty($_FILES['logo_image']['name'])) {
        $logoPath = save_school_image_upload($_FILES['logo_image'], 'logo');
    }
    if (!empty($_FILES['signature_image']['name'])) {
        $sigPath = save_school_image_upload($_FILES['signature_image'], 'signature');
    }
    if (!empty($_FILES['stamp_image']['name'])) {
        $stampPath = save_school_image_upload($_FILES['stamp_image'], 'stamp');
    }

    $window = isset($_POST['attendance_edit_window_days'])
        ? max(0, min(30, (int) $_POST['attendance_edit_window_days']))
        : (int) ($current['attendance_edit_window_days'] ?? 2);

    $pdo->prepare('
        UPDATE school_settings SET
            school_name = :name,
            school_address = :addr,
            school_phone = :phone,
            school_email = :email,
            school_website = :web,
            logo_path = :logo,
            signatory_name = :sname,
            signatory_designation = :sdesig,
            signature_image_path = :sig,
            stamp_image_path = :stamp,
            attendance_edit_window_days = :win,
            updated_by = :uid
        WHERE id = 1
    ')->execute([
        ':name'   => trim((string) ($_POST['school_name'] ?? '')),
        ':addr'   => trim((string) ($_POST['school_address'] ?? '')),
        ':phone'  => trim((string) ($_POST['school_phone'] ?? '')),
        ':email'  => trim((string) ($_POST['school_email'] ?? '')),
        ':web'    => trim((string) ($_POST['school_website'] ?? '')),
        ':logo'   => $logoPath,
        ':sname'  => trim((string) ($_POST['signatory_name'] ?? '')),
        ':sdesig' => trim((string) ($_POST['signatory_designation'] ?? '')),
        ':sig'    => $sigPath,
        ':stamp'  => $stampPath,
        ':win'    => $window,
        ':uid'    => (int) $user['id'],
    ]);

    $updated = get_school_settings($pdo);
    json_ok([
        'settings' => $updated,
        'missing'  => school_settings_missing($updated),
    ]);
} catch (InvalidArgumentException $e) {
    json_fail($e->getMessage(), 422);
} catch (Throwable $e) {
    json_fail(APP_DEBUG ? $e->getMessage() : 'Unable to save school settings.', 500);
}
