<?php
/**
 * GET /api/certificates/pdf.php?id=123
 * Generates a real A4 PDF certificate using Dompdf.
 * Teachers may download ONLY their own certificates.
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/pdf_generator.php';

require_role(['principal', 'admin', 'teacher']);
$user = current_user();
$id   = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {
    http_response_code(400);
    echo 'Invalid certificate ID.';
    exit;
}

$pdo = db();
$st  = $pdo->prepare('SELECT * FROM certificates WHERE id = :id LIMIT 1');
$st->execute([':id' => $id]);
$cert = $st->fetch();

if (!$cert) {
    http_response_code(404);
    echo 'Certificate not found.';
    exit;
}
if ($user['role'] === 'teacher' && (int) $cert['user_id'] !== (int) $user['id']) {
    http_response_code(403);
    echo 'Forbidden.';
    exit;
}

$snapshot = json_decode((string) $cert['snapshot_json'], true) ?: [];
$html     = build_certificate_html($cert, $snapshot);
$pdf      = render_a4_pdf_bytes($html);

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9_-]/', '_', $cert['certificate_no']) . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
