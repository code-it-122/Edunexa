<?php
/**
 * GET /api/payroll/batch_pdf.php?month=YYYY-MM
 * Generates a combined multi-page A4 PDF of all non-void salary slips for a month.
 * Principal & Admin only.
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/settings.php';
require_once ROOT . '/includes/pdf_generator.php';

require_role(['principal', 'admin']);
$month = substr(trim((string) ($_GET['month'] ?? date('Y-m'))), 0, 7);
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    http_response_code(422);
    echo 'Invalid month format (expected YYYY-MM).';
    exit;
}

$pdo = db();
$st  = $pdo->prepare('
    SELECT s.*, u.name AS staff_name, sp.employee_id, sp.designation, sp.department,
           b.bank_name, b.account_last4, b.ifsc_or_routing
    FROM salary_slips s
    JOIN staff_profiles sp ON sp.id = s.staff_id
    JOIN users u ON u.id = s.user_id
    LEFT JOIN staff_bank_details b ON b.staff_id = s.staff_id
    WHERE s.pay_month = :m AND s.status <> "void"
    ORDER BY u.name ASC
');
$st->execute([':m' => $month]);
$slips = $st->fetchAll();

if (empty($slips)) {
    http_response_code(404);
    echo "No non-void salary slips found for {$month}.";
    exit;
}

$school = get_school_settings($pdo);
$itSt   = $pdo->prepare('SELECT * FROM salary_slip_items WHERE slip_id = :id ORDER BY id ASC');

$pages = [];
foreach ($slips as $slip) {
    $itSt->execute([':id' => (int) $slip['id']]);
    $items = $itSt->fetchAll();
    $staff = [
        'name'        => $slip['staff_name'],
        'employee_id' => $slip['employee_id'],
        'designation' => $slip['designation'],
        'department'  => $slip['department'],
    ];
    $bank = [
        'bank_name'       => $slip['bank_name'],
        'account_last4'   => $slip['account_last4'],
        'ifsc_or_routing' => $slip['ifsc_or_routing'],
    ];
    $full = build_salary_slip_html($slip, $items, $school, $staff, $bank, true);
    if (preg_match('/<body[^>]*>(.*)<\/body>/is', $full, $m)) {
        $pages[] = '<div style="page-break-after:always;">' . $m[1] . '</div>';
    }
}

$last = array_pop($pages);
$last = str_replace('page-break-after:always;', '', (string) $last);
$pages[] = $last;

$combined = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
    body { font-family: DejaVu Sans, sans-serif; color: #1F2937; font-size: 11px; margin: 0; padding: 18px; }
    .sheet { border: 1.5px solid #1B2289; padding: 24px 28px; }
    table.grid { width: 100%; border-collapse: collapse; margin-top: 12px; }
    table.grid th { background: #1B2289; color: #FFFFFF; padding: 6px 8px; text-align: left; }
    table.grid td { border: 1px solid #E3E8F2; padding: 6px 8px; }
    .net-box { border: 2px solid #1B2289; background: #F5F7FB; padding: 10px 14px; margin-top: 16px; font-size: 14px; font-weight: bold; }
    .sig-box { border: 1.5px dashed #6B7280; height: 64px; text-align: center; vertical-align: middle; color: #6B7280; font-size: 10px; }
</style></head><body>' . implode("\n", $pages) . '</body></html>';

$pdf = render_a4_pdf_bytes($combined);
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="Payroll_' . $month . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
