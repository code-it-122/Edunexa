<?php
if (!defined('ROOT')) { define('ROOT', dirname(__DIR__, 2)); }
/**
 * Print-ready A4 Salary Slip Template.
 * Bank block is strictly restricted to principal & admin roles.
 * Fields populate from query/preview parameters or remain labelled blanks.
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT . '/includes/auth.php';
require_role(['principal', 'admin', 'teacher']);

$user       = current_user();
$isMgmt     = in_array($user['role'], ['principal', 'admin'], true);
$pageTitle  = 'Salary Slip Template';
$pageRole   = $user['role'];
$activeMenu = 'Salary Slips';

$val = function (string $key): string {
    return htmlspecialchars(trim((string) ($_GET[$key] ?? '')), ENT_QUOTES, 'UTF-8');
};

$schoolName    = $val('school_name');
$schoolAddress = $val('school_address');
$empName       = $val('employee_name');
$empId         = $val('employee_id');
$designation   = $val('designation');
$department    = $val('department');
$payMonth      = $val('month');
$payDate       = $val('payment_date');
$payMode       = $val('payment_mode');
$netSalary     = $val('net_salary');
$bankName      = $val('bank_name');
$bankAccount   = $val('bank_account');
$bankIfsc      = $val('bank_ifsc');

require_once ROOT . '/includes/layout_header.php';
?>

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3 no-print">
  <div>
    <h1 class="h4 fw-bold mb-1">Salary Slip Template (A4)</h1>
    <div class="text-muted small">Fields use URL preview parameters or remain labelled blanks. Bank details are visible only to Principal &amp; Admin.</div>
  </div>
  <div class="d-flex align-items-center gap-2">
    <span class="badge badge-awaiting">UI ready &ndash; awaiting data</span>
    <button type="button" class="btn btn-sm btn-primary" onclick="window.print()" aria-label="Print or Save as PDF">
      <i class="bi bi-printer me-1" aria-hidden="true"></i>Print / Save as PDF
    </button>
  </div>
</div>

<div class="a4-sheet mx-auto">
  <div class="a4-border p-4 p-md-5">
    <!-- Header -->
    <div class="d-flex align-items-center justify-content-between border-bottom pb-3 mb-4">
      <div class="d-flex align-items-center gap-3">
        <img src="<?= APP_URL ?>/assets/images/edunexa-logo.png" alt="EduNexa Logo" style="max-height:54px;">
        <div>
          <h2 class="h5 fw-bold mb-0"><?= $schoolName !== '' ? $schoolName : '_______________________ (School Name)' ?></h2>
          <div class="small text-muted"><?= $schoolAddress !== '' ? $schoolAddress : '___________________________ (School Address)' ?></div>
        </div>
      </div>
      <div class="text-end">
        <div class="fw-bold text-uppercase small">Salary Slip</div>
        <div class="small text-muted">Month: <?= $payMonth !== '' ? $payMonth : '___________' ?></div>
      </div>
    </div>

    <!-- Employee Details -->
    <div class="row g-2 small mb-4">
      <div class="col-6"><strong>Employee Name:</strong> <?= $empName !== '' ? $empName : '________________________' ?></div>
      <div class="col-6"><strong>Employee ID:</strong> <?= $empId !== '' ? $empId : '________________' ?></div>
      <div class="col-6"><strong>Designation:</strong> <?= $designation !== '' ? $designation : '________________________' ?></div>
      <div class="col-6"><strong>Department:</strong> <?= $department !== '' ? $department : '________________' ?></div>
      <div class="col-6"><strong>Payment Date:</strong> <?= $payDate !== '' ? $payDate : '____ / ____ / ________' ?></div>
      <div class="col-6"><strong>Payment Mode:</strong> <?= $payMode !== '' ? $payMode : '________________' ?></div>
    </div>

    <!-- Earnings & Deductions -->
    <div class="row g-3 mb-4">
      <div class="col-md-6">
        <table class="table table-bordered table-sm mb-0">
          <thead><tr><th>Earnings</th><th class="text-end">Amount</th></tr></thead>
          <tbody>
            <tr><td>Basic Pay</td><td class="text-end text-muted">__________</td></tr>
            <tr><td>HRA</td><td class="text-end text-muted">__________</td></tr>
            <tr><td>Allowances</td><td class="text-end text-muted">__________</td></tr>
            <tr class="fw-bold"><td>Total Earnings</td><td class="text-end text-muted">__________</td></tr>
          </tbody>
        </table>
      </div>
      <div class="col-md-6">
        <table class="table table-bordered table-sm mb-0">
          <thead><tr><th>Deductions</th><th class="text-end">Amount</th></tr></thead>
          <tbody>
            <tr><td>Provident Fund</td><td class="text-end text-muted">__________</td></tr>
            <tr><td>Tax (TDS)</td><td class="text-end text-muted">__________</td></tr>
            <tr><td>Other Deductions</td><td class="text-end text-muted">__________</td></tr>
            <tr class="fw-bold"><td>Total Deductions</td><td class="text-end text-muted">__________</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Net Salary -->
    <div class="border rounded p-3 d-flex justify-content-between align-items-center mb-4">
      <span class="fw-bold">Net Salary Payable</span>
      <span class="h5 fw-bold mb-0"><?= $netSalary !== '' ? $netSalary : '______________________' ?></span>
    </div>

    <?php if ($isMgmt): ?>
    <!-- Bank Details Block (Principal / Admin only) -->
    <div class="border rounded p-3 mb-4 small" id="salaryBankBlock">
      <div class="fw-bold mb-2">Bank Details <span class="text-muted fw-normal">(Principal / Admin only)</span></div>
      <div class="row g-2">
        <div class="col-md-4"><strong>Bank Name:</strong> <?= $bankName !== '' ? $bankName : '________________' ?></div>
        <div class="col-md-4"><strong>Account No.:</strong> <?= $bankAccount !== '' ? $bankAccount : '________________' ?></div>
        <div class="col-md-4"><strong>IFSC / Code:</strong> <?= $bankIfsc !== '' ? $bankIfsc : '____________' ?></div>
      </div>
    </div>
    <?php endif; ?>

    <!-- Signature Box -->
    <div class="row g-4 mt-4 pt-3">
      <div class="col-6 text-center">
        <div class="border border-2 rounded p-3 small text-muted mb-1" style="border-style:dashed !important; min-height:76px;">
          <div class="mt-3">Employee Signature</div>
        </div>
      </div>
      <div class="col-6 text-center">
        <div class="border border-2 rounded p-3 small text-muted mb-1" style="border-style:dashed !important; min-height:76px;">
          <div class="mt-3">Authorized Signatory &amp; Stamp</div>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
