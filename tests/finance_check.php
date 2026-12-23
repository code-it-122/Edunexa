<?php
/**
 * tests/finance_check.php
 * Verifies Module B accounting identity and over-pay / over-waive rejections.
 * Runs inside a rolled-back transaction so no test garbage stays in MySQL.
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__));
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/finance.php';

$pdo = db();
$pass = 0;
$fail = 0;

function check(bool $cond, string $label, &$pass, &$fail): void
{
    if ($cond) {
        $pass++;
        echo "[PASS] {$label}\n";
    } else {
        $fail++;
        echo "[FAIL] {$label}\n";
    }
}

$studentId = (int) $pdo->query('SELECT id FROM students ORDER BY id ASC LIMIT 1')->fetchColumn();
$userId    = (int) ($pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);

if ($studentId <= 0) {
    fwrite(STDERR, "No student found to run finance_check.\n");
    exit(1);
}

$pdo->beginTransaction();
try {
    // Create invoice gross = 1000.00
    $invNo = 'TEST-FIN-' . bin2hex(random_bytes(4));
    $pdo->prepare('
        INSERT INTO student_invoices (invoice_no, student_id, billing_month, issue_date, gross_amount, status, is_demo, created_by)
        VALUES (:no, :sid, "2026-12", "2026-12-01", 1000.00, "open", 1, :uid)
    ')->execute([':no' => $invNo, ':sid' => $studentId, ':uid' => $userId]);
    $invId = (int) $pdo->lastInsertId();

    // Concession = 150.00
    finance_apply_concession($pdo, $invId, 150.00, 'Sibling concession test', $userId, 1);

    // Scholarship = 200.00
    $pdo->prepare('INSERT INTO scholarships (name, max_amount, is_active, is_demo) VALUES ("TEST Merit", 500.00, 1, 1)')->execute();
    $schId = (int) $pdo->lastInsertId();
    finance_apply_scholarship($pdo, $schId, $invId, 200.00, 'Merit test', $userId, 1);

    // Payment = 400.00
    finance_record_payment($pdo, $invId, 400.00, '2026-12-05', 'cash', 'TESTREF', 'Partial test', $userId, 1);

    $bal = finance_invoice_balance($pdo, $invId);
    check(abs($bal['gross'] - 1000.00) < 0.01, 'gross == 1000.00', $pass, $fail);
    check(abs($bal['concessions'] - 150.00) < 0.01, 'concessions == 150.00', $pass, $fail);
    check(abs($bal['scholarships'] - 200.00) < 0.01, 'scholarships == 200.00', $pass, $fail);
    check(abs($bal['net_payable'] - 650.00) < 0.01, 'net_payable == 650.00', $pass, $fail);
    check(abs($bal['collected'] - 400.00) < 0.01, 'collected == 400.00', $pass, $fail);
    check(abs($bal['pending'] - 250.00) < 0.01, 'pending == 250.00', $pass, $fail);
    check($bal['identity_ok'] === true, 'identity: gross = collected + pending + concessions + scholarships', $pass, $fail);

    // Over-pay rejection (trying to pay 250.01 when pending is 250.00)
    $overPayRejected = false;
    try {
        finance_record_payment($pdo, $invId, 250.01, '2026-12-06', 'cash', null, null, $userId, 1);
    } catch (InvalidArgumentException $e) {
        $overPayRejected = true;
    }
    check($overPayRejected, 'Over-payment (250.01 > 250.00) rejected', $pass, $fail);

    // Over-waive rejection (concession 300.00 when pending is 250.00)
    $overWaiveRejected = false;
    try {
        finance_apply_concession($pdo, $invId, 300.00, 'Too large', $userId, 1);
    } catch (InvalidArgumentException $e) {
        $overWaiveRejected = true;
    }
    check($overWaiveRejected, 'Over-waive concession (300.00 > 250.00) rejected', $pass, $fail);

    // Exact payoff succeeds
    $paid = finance_record_payment($pdo, $invId, 250.00, '2026-12-07', 'bank_transfer', null, 'Final', $userId, 1);
    check($paid['balance']['pending'] == 0.0 && $paid['balance']['status'] === 'paid', 'Exact final payment sets status=paid & pending=0.00', $pass, $fail);
} finally {
    $pdo->rollBack();
}

echo "\nfinance_check.php: {$pass} passed, {$fail} failed.\n";
exit($fail > 0 ? 1 : 0);
