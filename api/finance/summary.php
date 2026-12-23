<?php
/**
 * GET /api/finance/summary.php
 * Principal (read-only) & Admin authoritative finance summary and reports.
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';
require_once ROOT . '/includes/finance.php';

require_role(['principal', 'admin']);

$pdo = db();
$summary = finance_summary($pdo);

// Expense breakdown by category
$categories = $pdo->query("
    SELECT
        ec.id, ec.name, ec.slug, ec.is_system,
        COALESCE(SUM(CASE WHEN e.status = 'posted' THEN e.amount ELSE 0 END), 0.00) AS total_spent,
        COALESCE((SELECT SUM(b.allocated_amount) FROM budgets b WHERE b.category_id = ec.id AND b.status = 'active'), 0.00) AS budgeted
    FROM expense_categories ec
    LEFT JOIN expenses e ON e.category_id = ec.id
    WHERE ec.is_active = 1
    GROUP BY ec.id, ec.name, ec.slug, ec.is_system
    ORDER BY ec.is_system DESC, ec.name ASC
")->fetchAll();

// Monthly Income vs Expenditure (last 12 months that have activity)
$monthlyIncome = $pdo->query("
    SELECT ym, SUM(amt) AS total FROM (
        SELECT DATE_FORMAT(payment_date, '%Y-%m') AS ym, amount AS amt FROM fee_payments WHERE status = 'posted'
        UNION ALL
        SELECT DATE_FORMAT(income_date, '%Y-%m') AS ym, amount AS amt FROM other_income WHERE status = 'posted'
    ) t GROUP BY ym ORDER BY ym ASC
")->fetchAll(PDO::FETCH_KEY_PAIR);

$monthlyExp = $pdo->query("
    SELECT DATE_FORMAT(expense_date, '%Y-%m') AS ym, SUM(amount) AS total
    FROM expenses WHERE status = 'posted' GROUP BY ym ORDER BY ym ASC
")->fetchAll(PDO::FETCH_KEY_PAIR);

$months = array_unique(array_merge(array_keys($monthlyIncome), array_keys($monthlyExp)));
sort($months);
$monthlySeries = [];
foreach ($months as $m) {
    $monthlySeries[] = [
        'month'       => $m,
        'income'      => round((float) ($monthlyIncome[$m] ?? 0), 2),
        'expenditure' => round((float) ($monthlyExp[$m] ?? 0), 2),
        'net'         => round((float) ($monthlyIncome[$m] ?? 0) - (float) ($monthlyExp[$m] ?? 0), 2),
    ];
}

// Yearly aggregates
$yearly = [];
foreach ($monthlySeries as $ms) {
    $yr = substr($ms['month'], 0, 4);
    if (!isset($yearly[$yr])) {
        $yearly[$yr] = ['year' => $yr, 'income' => 0.0, 'expenditure' => 0.0, 'net' => 0.0];
    }
    $yearly[$yr]['income']      = round($yearly[$yr]['income'] + $ms['income'], 2);
    $yearly[$yr]['expenditure'] = round($yearly[$yr]['expenditure'] + $ms['expenditure'], 2);
    $yearly[$yr]['net']         = round($yearly[$yr]['income'] - $yearly[$yr]['expenditure'], 2);
}

// Recent invoices with authoritative SQL balance
$invRows = $pdo->query("
    SELECT i.id, i.invoice_no, i.student_id, i.issue_date, i.due_date, i.status, i.gross_amount, i.is_demo,
           u.name AS student_name, s.admission_number, c.name AS class_name, c.section AS class_section
    FROM student_invoices i
    JOIN students s ON s.id = i.student_id
    JOIN users u ON u.id = s.user_id
    LEFT JOIN classes c ON c.id = i.class_id
    ORDER BY i.id DESC
    LIMIT 100
")->fetchAll();

$invoices = [];
foreach ($invRows as $r) {
    $bal = finance_invoice_balance($pdo, (int) $r['id']);
    $invoices[] = array_merge($r, $bal ?: []);
}

// Lists for Admin UI
$structures = $pdo->query("
    SELECT fs.*, c.name AS class_name, c.section AS class_section
    FROM fee_structures fs
    LEFT JOIN classes c ON c.id = fs.class_id
    ORDER BY fs.id DESC
")->fetchAll();

$scholarships = $pdo->query('SELECT * FROM scholarships ORDER BY id DESC')->fetchAll();

$expenses = $pdo->query("
    SELECT e.*, ec.name AS category_name, ec.is_system
    FROM expenses e
    JOIN expense_categories ec ON ec.id = e.category_id
    ORDER BY e.expense_date DESC, e.id DESC
    LIMIT 100
")->fetchAll();

$otherIncome = $pdo->query('SELECT * FROM other_income ORDER BY income_date DESC, id DESC LIMIT 100')->fetchAll();

$concessions = $pdo->query("
    SELECT fc.id, fc.invoice_id, fc.student_id, fc.amount, fc.reason, fc.status, fc.created_at,
           u.name AS student_name, s.admission_number, si.invoice_no
    FROM fee_concessions fc
    JOIN students s ON s.id = fc.student_id
    JOIN users u ON u.id = s.user_id
    JOIN student_invoices si ON si.id = fc.invoice_id
    ORDER BY fc.id DESC
    LIMIT 200
")->fetchAll();

$scholarshipApps = $pdo->query("
    SELECT sa.id, sa.scholarship_id, sa.invoice_id, sa.student_id, sa.amount, sa.reason, sa.status, sa.created_at,
           sc.name AS scholarship_name, u.name AS student_name, s.admission_number, si.invoice_no
    FROM scholarship_applications sa
    JOIN scholarships sc ON sc.id = sa.scholarship_id
    JOIN students s ON s.id = sa.student_id
    JOIN users u ON u.id = s.user_id
    JOIN student_invoices si ON si.id = sa.invoice_id
    ORDER BY sa.id DESC
    LIMIT 200
")->fetchAll();

$transactions = $pdo->query("
    SELECT * FROM (
        SELECT 'income' AS tx_type, 'Fee Payment' AS category, p.payment_date AS tx_date,
               CONCAT(p.receipt_no, ' — ', u.name) AS description, p.amount, p.payment_mode, p.status
        FROM fee_payments p
        JOIN students s ON s.id = p.student_id
        JOIN users u ON u.id = s.user_id
        UNION ALL
        SELECT 'income' AS tx_type, oi.source AS category, oi.income_date AS tx_date,
               COALESCE(oi.description, oi.source) AS description, oi.amount, oi.payment_mode, oi.status
        FROM other_income oi
        UNION ALL
        SELECT 'expense' AS tx_type, ec.name AS category, e.expense_date AS tx_date,
               e.description, e.amount, e.payment_mode, e.status
        FROM expenses e
        JOIN expense_categories ec ON ec.id = e.category_id
    ) t
    ORDER BY tx_date DESC
    LIMIT 300
")->fetchAll();

json_ok([
    'summary'                  => $summary,
    'categories'               => $categories,
    'monthly'                  => $monthlySeries,
    'yearly'                   => array_values($yearly),
    'invoices'                 => $invoices,
    'structures'               => $structures,
    'scholarships'             => $scholarships,
    'scholarship_applications' => $scholarshipApps,
    'concessions'              => $concessions,
    'transactions'             => $transactions,
    'expenses'                 => $expenses,
    'other_income'             => $otherIncome,
]);
