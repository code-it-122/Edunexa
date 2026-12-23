<?php
/**
 * CASPA School OS / EduNexa – School Settings & Safe Image Upload Helper (Module D)
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';

/** Fetch the single school_settings row (id = 1) with config/school.php fallback. */
function get_school_settings(PDO $pdo): array
{
    $row = $pdo->query('SELECT * FROM school_settings WHERE id = 1 LIMIT 1')->fetch();
    if (!$row) {
        $pdo->exec('INSERT IGNORE INTO school_settings (id, attendance_edit_window_days) VALUES (1, 2)');
        $row = $pdo->query('SELECT * FROM school_settings WHERE id = 1 LIMIT 1')->fetch();
    }
    $row = $row ?: [];
    $fallbackFile = dirname(__DIR__) . '/config/school.php';
    $fallback = is_file($fallbackFile) ? (array) require $fallbackFile : [];
    foreach ($fallback as $k => $v) {
        if (trim((string) ($row[$k] ?? '')) === '' && trim((string) $v) !== '') {
            $row[$k] = (string) $v;
        }
    }
    return $row;
}

/**
 * Returns list of missing required fields before issuing certificates/slips.
 *
 * @return string[]
 */
function school_settings_missing(array $settings): array
{
    $required = [
        'school_name'           => 'School Name',
        'school_address'        => 'School Address',
        'signatory_name'        => 'Signatory Name',
        'signatory_designation' => 'Signatory Designation',
    ];
    $missing = [];
    foreach ($required as $key => $label) {
        if (trim((string) ($settings[$key] ?? '')) === '') {
            $missing[] = $label;
        }
    }
    return $missing;
}

/**
 * Validate and store an uploaded image (logo/signature/stamp) in a non-executable directory.
 * Checks MIME type via finfo, getimagesize(), file size <= 2MB, and assigns a random filename.
 */
function save_school_image_upload(array $file, string $prefix): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('Image upload failed.');
    }
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        throw new InvalidArgumentException('Image must be 2 MB or smaller.');
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new InvalidArgumentException('Invalid upload source.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = (string) $finfo->file($tmp);
    $allowed = [
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        throw new InvalidArgumentException('Only PNG, JPG, or WEBP images are allowed.');
    }

    $info = @getimagesize($tmp);
    if ($info === false || $info[0] < 1 || $info[1] < 1) {
        throw new InvalidArgumentException('Uploaded file is not a valid image.');
    }

    $dir = dirname(__DIR__) . '/assets/uploads/school';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    // Ensure directory cannot execute PHP scripts
    $htaccess = $dir . '/.htaccess';
    if (!file_exists($htaccess)) {
        file_put_contents($htaccess, "Options -Indexes -ExecCGI\n<FilesMatch \"\\.(php|phtml|php5|php7|php8)$\">\n  Deny from all\n</FilesMatch>\n");
    }

    $ext      = $allowed[$mime];
    $filename = $prefix . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
    $dest     = $dir . '/' . $filename;
    if (!move_uploaded_file($tmp, $dest)) {
        throw new RuntimeException('Unable to save uploaded image.');
    }

    return 'assets/uploads/school/' . $filename;
}
