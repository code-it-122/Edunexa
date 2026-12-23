<?php
/**
 * GET /api/payroll/pdf.php?id=123
 * Generates a real A4 PDF salary slip using Dompdf.
 * Bank block is shown STRICTLY for principal & admin only.
 * Teachers may download ONLY their own slips.
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/settings.php';
require_once ROOT . '/includes/pdf_generator.php';

require_role(['principal', 'admin', 'teacher']);
$user = current_user();
$id   = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {
    http_response_code(400);
    echo 'Invalid salary slip ID.';
    exit;
}

$pdo = db();
$st  = $pdo->prepare('SELECT * FROM salary_slips WHERE id = :id LIMIT 1');
$st->execute([':id' => $id]);
$slip = $st->fetch();
if (!$slip) {
    http_response_code(404);
    echo 'Salary slip not found.';
    exit;
}

$isMgmt = in_array($user['role'], ['principal', 'admin'], true);
if (!$isMgmt && (int) $slip['user_id'] !== (int) $user['id']) {
    http_response_code(403);
    echo 'Forbidden.';
    exit;
}

$itSt = $pdo->prepare('SELECT * FROM salary_slip_items WHERE slip_id = :id ORDER BY id ASC');
$itSt->execute([':id' => $id]);
$items = $itSt->fetchAll();

$sp = $pdo->prepare('SELECT sp.*, u.name FROM staff_profiles sp JOIN users u ON u.id = sp.user_id WHERE sp.id = :id LIMIT 1');
$sp->execute([':id' => (int) $slip['staff_id']]);
$staff = $sp->fetch() ?: [];

$bank = null;
if ($isMgmt) {
    $bSt = $pdo->prepare('SELECT * FROM staff_bank_details WHERE staff_id = :id LIMIT 1');
    $bSt->execute([':id' => (int) $slip['staff_id']]);
    $bank = $bSt->fetch() ?: null;
}

$school = get_school_settings($pdo);
$html   = build_salary_slip_html($slip, $items, $school, $staff, $bank, $isMgmt);
$pdf    = render_a4_pdf_bytes($html);

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9_-]/', '_', $slip['slip_no']) . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
