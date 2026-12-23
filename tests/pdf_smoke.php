<?php
require __DIR__ . '/../includes/pdf_generator.php';

$h1 = build_certificate_html(
    ['certificate_no' => 'EDN-CERT-2026-000001', 'issue_date' => '2026-12-22', 'title' => 'Service Certificate', 'body_text' => 'Smoke test.', 'status' => 'issued'],
    ['school' => ['school_name' => 'Demo School', 'school_address' => 'Demo Addr', 'signatory_name' => 'Principal', 'signatory_designation' => 'Head'], 'staff' => ['name' => 'Teacher One', 'employee_id' => 'EMP-001', 'designation' => 'Teacher', 'department' => 'Math']]
);
$p1 = render_a4_pdf_bytes($h1);
echo 'CERT_PDF_BYTES=' . strlen($p1) . ' HDR=' . substr($p1, 0, 5) . "\n";

$h2 = build_salary_slip_html(
    ['slip_no' => 'SLP-202612-0001', 'pay_month' => '2026-12', 'basic_amount' => 30000, 'total_allowances' => 5000, 'total_deductions' => 2000, 'net_amount' => 33000, 'status' => 'paid', 'payment_date' => '2026-12-22', 'payment_mode' => 'bank_transfer'],
    [['item_type' => 'allowance', 'label' => 'HRA', 'amount' => 5000], ['item_type' => 'deduction', 'label' => 'PF', 'amount' => 2000]],
    ['school_name' => 'Demo School', 'school_address' => 'Demo Addr'],
    ['name' => 'Teacher One', 'employee_id' => 'EMP-001', 'designation' => 'Teacher', 'department' => 'Math'],
    ['bank_name' => 'State Bank', 'account_last4' => '1234', 'ifsc_or_routing' => 'SBIN0001'],
    true
);
$p2 = render_a4_pdf_bytes($h2);
echo 'SLIP_PDF_BYTES=' . strlen($p2) . ' HDR=' . substr($p2, 0, 5) . "\n";
