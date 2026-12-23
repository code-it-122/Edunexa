<?php
/**
 * tests/consistency.php
 * Whole-application database consistency audit (Module F).
 * Exits 0 only when ZERO violations are found.
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__));
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/finance.php';

$pdo = db();
$violations = 0;

function audit(int $count, string $label, &$violations): void
{
    if ($count === 0) {
        echo "[PASS] {$label}: 0 violations\n";
    } else {
        $violations += $count;
        echo "[FAIL] {$label}: {$count} violation(s)\n";
    }
}

// 1. Duplicate attendance rows
$dupAtt = (int) $pdo->query('
    SELECT COUNT(*) FROM (
        SELECT student_id, attendance_date, session, COUNT(*) AS c
        FROM student_attendance
        GROUP BY student_id, attendance_date, session
        HAVING c > 1
    ) t
')->fetchColumn();
audit($dupAtt, 'Duplicate student_attendance (student+date+session)', $violations);

// 2. Attendance on non-working days
$nonWorking = (int) $pdo->query("
    SELECT COUNT(*)
    FROM student_attendance sa
    LEFT JOIN school_calendar sc ON sc.calendar_date = sa.attendance_date
    WHERE sc.id IS NULL OR sc.day_type NOT IN ('working', 'exam')
")->fetchColumn();
audit($nonWorking, 'Attendance on non-working / unconfigured calendar days', $violations);

// 3. Payments above payable & finance identity per invoice
$invIds = $pdo->query('SELECT id FROM student_invoices WHERE status <> "void"')->fetchAll(PDO::FETCH_COLUMN);
$overPay = 0;
$idBad   = 0;
foreach ($invIds as $iid) {
    $bal = finance_invoice_balance($pdo, (int) $iid);
    if ($bal['pending'] < -0.009) {
        $overPay++;
    }
    if (!$bal['identity_ok']) {
        $idBad++;
    }
}
audit($overPay, 'Payments exceeding net payable', $violations);
audit($idBad, 'Finance identity (gross = collected + pending + concessions + scholarships)', $violations);

// 4. Institution-wide summary identity
$sum = finance_summary($pdo);
audit($sum['identity_ok'] ? 0 : 1, 'Institution-wide finance summary identity', $violations);

// 5. Salary slip net = basic + allowances - deductions
$badSlips = (int) $pdo->query('
    SELECT COUNT(*) FROM salary_slips
    WHERE ABS(net_amount - (basic_amount + total_allowances - total_deductions)) >= 0.01
')->fetchColumn();
audit($badSlips, 'Salary slip net = basic + allowances - deductions', $violations);

// 6. Orphan rows (students without users, attendance without students)
$orphanStu = (int) $pdo->query('SELECT COUNT(*) FROM students s LEFT JOIN users u ON u.id = s.user_id WHERE u.id IS NULL')->fetchColumn();
$orphanAtt = (int) $pdo->query('SELECT COUNT(*) FROM student_attendance sa LEFT JOIN students s ON s.id = sa.student_id WHERE s.id IS NULL')->fetchColumn();
audit($orphanStu + $orphanAtt, 'Orphan rows (students/users, attendance/students)', $violations);

// 7. Duplicate certificate numbers
$dupCerts = (int) $pdo->query('
    SELECT COUNT(*) FROM (
        SELECT certificate_no, COUNT(*) AS c FROM certificates GROUP BY certificate_no HAVING c > 1
    ) t
')->fetchColumn();
audit($dupCerts, 'Duplicate certificate numbers', $violations);

echo "\nconsistency.php total violations: {$violations}\n";
exit($violations > 0 ? 1 : 0);
