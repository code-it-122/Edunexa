<?php
/**
 * CASPA School OS / EduNexa – Real A4 PDF Generator via Dompdf (Module D)
 *
 * Uses Composer package dompdf/dompdf.
 * Never invents names, signatures, stamps, bank numbers, or school details.
 * Missing values render as labelled blanks.
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

/** Convert a local image path to a base64 data URI for reliable Dompdf embedding. */
function pdf_image_data_uri(?string $absPath): ?string
{
    if (!$absPath || !is_file($absPath)) {
        return null;
    }
    $mime = @mime_content_type($absPath) ?: 'image/png';
    // Dompdf requires PHP GD to decode PNG images with alpha channels; skip gracefully if GD is missing.
    if ($mime === 'image/png' && !extension_loaded('gd')) {
        return null;
    }
    $data = @file_get_contents($absPath);
    if ($data === false) {
        return null;
    }
    return 'data:' . $mime . ';base64,' . base64_encode($data);
}

/** Generate raw PDF bytes for an HTML string (A4 portrait). */
function render_a4_pdf_bytes(string $html): string
{
    $options = new Options();
    $options->set('isRemoteEnabled', false);
    $options->set('isHtml5ParserEnabled', true);
    $options->set('defaultFont', 'DejaVu Sans');

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    return $dompdf->output();
}

/** Build A4 Certificate HTML from a certificate snapshot. */
function build_certificate_html(array $cert, array $snapshot): string
{
    $root = dirname(__DIR__);
    $esc = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    $blank = static fn($v, string $label): string => trim((string) ($v ?? '')) !== ''
        ? $esc($v)
        : '<span style="color:#6B7280;">________________ (' . $esc($label) . ')</span>';

    $logoRel = $snapshot['school']['logo_path'] ?? 'assets/images/edunexa-logo.png';
    $logoUri = pdf_image_data_uri($root . '/' . ltrim((string) $logoRel, '/'))
        ?: pdf_image_data_uri($root . '/assets/images/edunexa-logo.png');

    $sigUri   = !empty($snapshot['school']['signature_image_path'])
        ? pdf_image_data_uri($root . '/' . ltrim((string) $snapshot['school']['signature_image_path'], '/'))
        : null;
    $stampUri = !empty($snapshot['school']['stamp_image_path'])
        ? pdf_image_data_uri($root . '/' . ltrim((string) $snapshot['school']['stamp_image_path'], '/'))
        : null;

    $sch = $snapshot['school'] ?? [];
    $stf = $snapshot['staff']  ?? [];

    $revokedBanner = ($cert['status'] ?? '') === 'revoked'
        ? '<div style="border:2px solid #DC2626;color:#DC2626;text-align:center;padding:6px;margin-bottom:16px;font-weight:bold;">REVOKED CERTIFICATE'
          . (!empty($cert['revoke_reason']) ? ' &mdash; ' . $esc($cert['revoke_reason']) : '')
          . '</div><div style="position:fixed;top:38%;left:18%;font-size:78px;color:rgba(220,38,38,0.16);font-weight:bold;transform:rotate(-28deg);letter-spacing:6px;">REVOKED</div>'
        : '';

    return '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
        body { font-family: DejaVu Sans, sans-serif; color: #1F2937; font-size: 12px; margin: 0; padding: 18px; }
        .frame { border: 3px double #1B2289; padding: 28px 34px; min-height: 920px; position: relative; }
        .hdr { text-align: center; border-bottom: 2px solid #E3E8F2; padding-bottom: 14px; margin-bottom: 18px; }
        .school-name { font-size: 20px; font-weight: bold; color: #1B2289; margin: 6px 0 4px; }
        .meta { width: 100%; font-size: 11px; margin-bottom: 26px; }
        .title { text-align: center; font-size: 22px; font-weight: bold; color: #1B2289; margin: 18px 0 24px; letter-spacing: 0.5px; }
        .recipient { text-align: center; font-size: 18px; font-weight: bold; border-bottom: 1px solid #1B2289; display: inline-block; padding: 0 24px 4px; margin: 10px 0 12px; }
        .body-text { text-align: center; line-height: 1.8; margin: 22px 16px 36px; font-size: 13px; }
        .sig-tbl { width: 100%; margin-top: 80px; }
        .box { border: 1.5px dashed #6B7280; height: 82px; text-align: center; vertical-align: middle; color: #6B7280; font-size: 10px; }
    </style></head><body><div class="frame">'
    . $revokedBanner
    . '<div class="hdr">'
    . ($logoUri ? '<img src="' . $logoUri . '" style="max-height:60px;" alt="Logo"><br>' : '')
    . '<div class="school-name">' . $blank($sch['school_name'] ?? '', 'School Name') . '</div>'
    . '<div style="font-size:10px;color:#6B7280;">' . $blank($sch['school_address'] ?? '', 'School Address')
    . ' &nbsp;|&nbsp; ' . $blank($sch['school_phone'] ?? ($sch['school_email'] ?? ''), 'Contact') . '</div>'
    . '</div>'
    . '<table class="meta"><tr>'
    . '<td><strong>Certificate No:</strong> ' . $esc($cert['certificate_no']) . '</td>'
    . '<td style="text-align:right;"><strong>Issue Date:</strong> ' . $esc($cert['issue_date'])
    . (!empty($cert['through_date']) ? '<br><strong>Through Date:</strong> ' . $esc($cert['through_date']) : '') . '</td>'
    . '</tr></table>'
    . '<div style="text-align:center;font-size:10px;text-transform:uppercase;color:#6B7280;letter-spacing:1.5px;">Official Certificate</div>'
    . '<div class="title">' . $esc($cert['title']) . '</div>'
    . '<div style="text-align:center;">This is to certify that<br><div class="recipient">' . $blank($stf['name'] ?? '', 'Staff Name') . '</div>'
    . '<div style="font-size:11px;color:#6B7280;margin-top:6px;">'
    . '<strong>Employee ID:</strong> ' . $blank($stf['employee_id'] ?? '', 'ID')
    . ' &nbsp;&middot;&nbsp; <strong>Designation:</strong> ' . $blank($stf['designation'] ?? '', 'Designation')
    . ' &nbsp;&middot;&nbsp; <strong>Department:</strong> ' . $blank($stf['department'] ?? '', 'Department')
    . '</div></div>'
    . '<div class="body-text">' . nl2br($esc($cert['body_text'] ?? '')) . '</div>'
    . '<table class="sig-tbl" cellspacing="16"><tr>'
    . '<td width="46%" class="box">' . ($stampUri ? '<img src="' . $stampUri . '" style="max-height:70px;">' : 'School Stamp') . '</td>'
    . '<td width="8%"></td>'
    . '<td width="46%" style="text-align:center;vertical-align:bottom;">'
    . '<div class="box" style="margin-bottom:6px;">' . ($sigUri ? '<img src="' . $sigUri . '" style="max-height:70px;">' : 'Signature') . '</div>'
    . '<div style="font-weight:bold;">' . $blank($sch['signatory_name'] ?? '', 'Signatory Name') . '</div>'
    . '<div style="font-size:10px;color:#6B7280;">' . $blank($sch['signatory_designation'] ?? '', 'Designation') . '</div>'
    . '</td></tr></table>'
    . '</div></body></html>';
}

/** Build A4 Salary Slip HTML. Bank block shown strictly when $showBankBlock is true (principal/admin only). */
function build_salary_slip_html(array $slip, array $items, array $school, array $staff, ?array $bank, bool $showBankBlock): string
{
    $root = dirname(__DIR__);
    $esc = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    $blank = static fn($v, string $label): string => trim((string) ($v ?? '')) !== ''
        ? $esc($v)
        : '<span style="color:#6B7280;">__________ (' . $esc($label) . ')</span>';

    $logoRel = $school['logo_path'] ?? 'assets/images/edunexa-logo.png';
    $logoUri = pdf_image_data_uri($root . '/' . ltrim((string) $logoRel, '/'))
        ?: pdf_image_data_uri($root . '/assets/images/edunexa-logo.png');

    $allowances = array_values(array_filter($items, static fn($i) => $i['item_type'] === 'allowance'));
    $deductions = array_values(array_filter($items, static fn($i) => $i['item_type'] === 'deduction'));

    $earnRows = '<tr><td>Basic Salary</td><td style="text-align:right;">' . number_format((float) $slip['basic_amount'], 2) . '</td></tr>';
    foreach ($allowances as $a) {
        $earnRows .= '<tr><td>' . $esc($a['label']) . '</td><td style="text-align:right;">' . number_format((float) $a['amount'], 2) . '</td></tr>';
    }
    $earnTotal = (float) $slip['basic_amount'] + (float) $slip['total_allowances'];
    $earnRows .= '<tr style="font-weight:bold;background:#F5F7FB;"><td>Total Earnings</td><td style="text-align:right;">' . number_format($earnTotal, 2) . '</td></tr>';

    $dedRows = '';
    if (empty($deductions)) {
        $dedRows .= '<tr><td style="color:#6B7280;">No deductions</td><td style="text-align:right;">0.00</td></tr>';
    } else {
        foreach ($deductions as $d) {
            $dedRows .= '<tr><td>' . $esc($d['label']) . '</td><td style="text-align:right;">' . number_format((float) $d['amount'], 2) . '</td></tr>';
        }
    }
    $dedRows .= '<tr style="font-weight:bold;background:#F5F7FB;"><td>Total Deductions</td><td style="text-align:right;">' . number_format((float) $slip['total_deductions'], 2) . '</td></tr>';

    $bankHtml = '';
    if ($showBankBlock) {
        $masked = !empty($bank['account_last4']) ? 'XXXX-XXXX-' . $esc($bank['account_last4']) : '________ (Not set)';
        $bankHtml = '<div style="border:1px solid #E3E8F2;padding:10px 14px;margin-top:18px;font-size:11px;">'
            . '<strong style="color:#1B2289;">Bank Details (Principal / Admin Only)</strong><br>'
            . 'Bank: ' . $blank($bank['bank_name'] ?? '', 'Bank Name')
            . ' &nbsp;|&nbsp; Account: ' . $masked
            . ' &nbsp;|&nbsp; IFSC/Routing: ' . $blank($bank['ifsc_or_routing'] ?? '', 'Code')
            . '</div>';
    }

    return '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
        body { font-family: DejaVu Sans, sans-serif; color: #1F2937; font-size: 11px; margin: 0; padding: 18px; }
        .sheet { border: 1.5px solid #1B2289; padding: 24px 28px; }
        table.grid { width: 100%; border-collapse: collapse; margin-top: 12px; }
        table.grid th { background: #1B2289; color: #FFFFFF; padding: 6px 8px; text-align: left; }
        table.grid td { border: 1px solid #E3E8F2; padding: 6px 8px; }
        .net-box { border: 2px solid #1B2289; background: #F5F7FB; padding: 10px 14px; margin-top: 16px; font-size: 14px; font-weight: bold; }
        .sig-box { border: 1.5px dashed #6B7280; height: 64px; text-align: center; vertical-align: middle; color: #6B7280; font-size: 10px; }
    </style></head><body><div class="sheet">'
    . '<table style="width:100%;border-bottom:2px solid #E3E8F2;padding-bottom:10px;"><tr>'
    . '<td>' . ($logoUri ? '<img src="' . $logoUri . '" style="max-height:48px;">' : '') . '</td>'
    . '<td style="padding-left:10px;"><strong style="font-size:15px;color:#1B2289;">' . $blank($school['school_name'] ?? '', 'School Name') . '</strong><br>'
    . '<span style="color:#6B7280;font-size:10px;">' . $blank($school['school_address'] ?? '', 'Address') . '</span></td>'
    . '<td style="text-align:right;"><strong style="color:#1B2289;">SALARY SLIP</strong><br>Slip No: ' . $esc($slip['slip_no']) . '<br>Month: ' . $esc($slip['pay_month']) . '</td>'
    . '</tr></table>'
    . '<table style="width:100%;margin-top:14px;font-size:11px;">'
    . '<tr><td><strong>Employee:</strong> ' . $blank($staff['name'] ?? '', 'Name') . '</td><td><strong>Employee ID:</strong> ' . $blank($staff['employee_id'] ?? '', 'ID') . '</td></tr>'
    . '<tr><td><strong>Designation:</strong> ' . $blank($staff['designation'] ?? '', 'Designation') . '</td><td><strong>Department:</strong> ' . $blank($staff['department'] ?? '', 'Department') . '</td></tr>'
    . '<tr><td><strong>Status:</strong> ' . strtoupper($esc($slip['status'])) . '</td><td><strong>Payment Date:</strong> ' . $blank($slip['payment_date'] ?? '', 'Date') . ' &nbsp;|&nbsp; <strong>Mode:</strong> ' . $blank($slip['payment_mode'] ?? '', 'Mode') . '</td></tr>'
    . '</table>'
    . '<table style="width:100%;margin-top:12px;" cellspacing="8"><tr>'
    . '<td width="50%" valign="top"><table class="grid"><thead><tr><th>Earnings</th><th style="text-align:right;">Amount</th></tr></thead><tbody>' . $earnRows . '</tbody></table></td>'
    . '<td width="50%" valign="top"><table class="grid"><thead><tr><th>Deductions</th><th style="text-align:right;">Amount</th></tr></thead><tbody>' . $dedRows . '</tbody></table></td>'
    . '</tr></table>'
    . '<div class="net-box"><table style="width:100%;"><tr><td>NET SALARY PAYABLE</td><td style="text-align:right;">' . number_format((float) $slip['net_amount'], 2) . '</td></tr></table></div>'
    . $bankHtml
    . '<table style="width:100%;margin-top:34px;" cellspacing="16"><tr>'
    . '<td width="50%" class="sig-box">Employee Signature</td>'
    . '<td width="50%" class="sig-box">Authorized Signatory &amp; Stamp</td>'
    . '</tr></table>'
    . '</div></body></html>';
}
