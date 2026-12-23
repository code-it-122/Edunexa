<?php
/**
 * CASPA School OS / EduNexa – Finance Domain Engine (Module B)
 *
 * Single source of truth used by Principal/Admin pages, APIs, payroll sync,
 * and consistency tests.
 *
 * Core accounting identity (always holds for every non-void invoice):
 *   net_payable = MAX(0, gross - active_concessions - active_scholarships)
 *   collected   = SUM(posted payments)   (never > net_payable)
 *   pending     = net_payable - collected
 *   gross       = collected + pending + concessions + scholarships
 *
 * Money is DECIMAL(12,2) summed in SQL. Never delete records; void with reason.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';

/** Return the system-managed Salaries expense_categories.id */
function finance_salaries_category_id(PDO $pdo): int
{
    $id = $pdo->query("SELECT id FROM expense_categories WHERE slug = 'salaries' LIMIT 1")->fetchColumn();
    if ($id !== false) {
        return (int) $id;
    }
    $pdo->prepare("INSERT INTO expense_categories (name, slug, is_system, is_active) VALUES ('Salaries', 'salaries', 1, 1)")->execute();
    return (int) $pdo->lastInsertId();
}

/** Generate a unique sequential-like invoice number: INV-YYYY-XXXXXX */
function finance_next_invoice_no(PDO $pdo): string
{
    $year = date('Y');
    $rand = strtoupper(bin2hex(random_bytes(3)));
    $count = (int) $pdo->query('SELECT COUNT(*) FROM student_invoices')->fetchColumn() + 1;
    return sprintf('INV-%s-%05d-%s', $year, $count, $rand);
}

/** Generate a unique receipt number: RCP-YYYY-XXXXXX */
function finance_next_receipt_no(PDO $pdo): string
{
    $year = date('Y');
    $rand = strtoupper(bin2hex(random_bytes(3)));
    $count = (int) $pdo->query('SELECT COUNT(*) FROM fee_payments')->fetchColumn() + 1;
    return sprintf('RCP-%s-%05d-%s', $year, $count, $rand);
}

/**
 * Compute authoritative balances for a single invoice directly in SQL.
 *
 * @return array{
 *   id:int, invoice_no:string, student_id:int, status:string,
 *   gross:float, concessions:float, scholarships:float,
 *   net_payable:float, collected:float, pending:float, identity_ok:bool
 * }|null
 */
function finance_invoice_balance(PDO $pdo, int $invoiceId): ?array
{
    $st = $pdo->prepare("
        SELECT
            i.id,
            i.invoice_no,
            i.student_id,
            i.status,
            CAST(i.gross_amount AS DECIMAL(12,2)) AS gross,
            COALESCE((SELECT SUM(c.amount) FROM fee_concessions c
                      WHERE c.invoice_id = i.id AND c.status = 'active'), 0.00) AS concessions,
            COALESCE((SELECT SUM(sa.amount) FROM scholarship_applications sa
                      WHERE sa.invoice_id = i.id AND sa.status = 'active'), 0.00) AS scholarships,
            COALESCE((SELECT SUM(p.amount) FROM fee_payments p
                      WHERE p.invoice_id = i.id AND p.status = 'posted'), 0.00) AS collected
        FROM student_invoices i
        WHERE i.id = :id
        LIMIT 1
    ");
    $st->execute([':id' => $invoiceId]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }

    $gross        = round((float) $row['gross'], 2);
    $concessions  = round((float) $row['concessions'], 2);
    $scholarships = round((float) $row['scholarships'], 2);
    $collected    = round((float) $row['collected'], 2);
    $netPayable   = max(0.0, round($gross - $concessions - $scholarships, 2));
    $pending      = round($netPayable - $collected, 2);
    $identityOk   = abs($gross - ($collected + $pending + $concessions + $scholarships)) < 0.01;

    return [
        'id'           => (int) $row['id'],
        'invoice_no'   => (string) $row['invoice_no'],
        'student_id'   => (int) $row['student_id'],
        'status'       => (string) $row['status'],
        'gross'        => $gross,
        'concessions'  => $concessions,
        'scholarships' => $scholarships,
        'net_payable'  => $netPayable,
        'collected'    => $collected,
        'pending'      => $pending,
        'identity_ok'  => $identityOk,
    ];
}

/** Sync invoice status (open / partial / paid) from its current balance. */
function finance_sync_invoice_status(PDO $pdo, int $invoiceId): void
{
    $bal = finance_invoice_balance($pdo, $invoiceId);
    if (!$bal || $bal['status'] === 'void') {
        return;
    }
    if ($bal['pending'] <= 0.009) {
        $newStatus = 'paid';
    } elseif ($bal['collected'] > 0.0) {
        $newStatus = 'partial';
    } else {
        $newStatus = 'open';
    }
    if ($newStatus !== $bal['status']) {
        $pdo->prepare('UPDATE student_invoices SET status = :st WHERE id = :id')
            ->execute([':st' => $newStatus, ':id' => $invoiceId]);
    }
}

/**
 * Record a payment against an invoice inside a transaction.
 * Rejects over-payment (amount > pending).
 */
function finance_record_payment(
    PDO $pdo,
    int $invoiceId,
    float $amount,
    string $paymentDate,
    string $paymentMode,
    ?string $referenceNo,
    ?string $notes,
    int $userId,
    int $isDemo = 0
): array {
    $amount = round($amount, 2);
    if ($amount <= 0) {
        throw new InvalidArgumentException('Payment amount must be greater than zero.');
    }

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        // Lock invoice row for consistent balance check
        $lock = $pdo->prepare('SELECT id, student_id, status FROM student_invoices WHERE id = :id FOR UPDATE');
        $lock->execute([':id' => $invoiceId]);
        $inv = $lock->fetch();
        if (!$inv) {
            throw new InvalidArgumentException('Invoice not found.');
        }
        if ($inv['status'] === 'void') {
            throw new InvalidArgumentException('Cannot pay a voided invoice.');
        }

        $bal = finance_invoice_balance($pdo, $invoiceId);
        if ($amount > $bal['pending'] + 0.001) {
            throw new InvalidArgumentException(
                sprintf('Payment (%.2f) exceeds pending payable balance (%.2f).', $amount, $bal['pending'])
            );
        }

        $receiptNo = finance_next_receipt_no($pdo);
        $pdo->prepare('
            INSERT INTO fee_payments
                (receipt_no, invoice_id, student_id, payment_date, amount, payment_mode, reference_no, status, notes, is_demo, recorded_by)
            VALUES
                (:rcp, :inv, :stu, :dt, :amt, :mode, :ref, "posted", :notes, :demo, :uid)
        ')->execute([
            ':rcp'   => $receiptNo,
            ':inv'   => $invoiceId,
            ':stu'   => (int) $inv['student_id'],
            ':dt'    => $paymentDate,
            ':amt'   => number_format($amount, 2, '.', ''),
            ':mode'  => $paymentMode,
            ':ref'   => $referenceNo,
            ':notes' => $notes,
            ':demo'  => $isDemo,
            ':uid'   => $userId,
        ]);
        $paymentId = (int) $pdo->lastInsertId();

        finance_sync_invoice_status($pdo, $invoiceId);
        if ($ownTx) {
            $pdo->commit();
        }

        return [
            'id'         => $paymentId,
            'receipt_no' => $receiptNo,
            'balance'    => finance_invoice_balance($pdo, $invoiceId),
        ];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Apply a concession waiver. Rejects over-waive (total waivers > gross - collected).
 */
function finance_apply_concession(
    PDO $pdo,
    int $invoiceId,
    float $amount,
    string $reason,
    int $userId,
    int $isDemo = 0
): array {
    $amount = round($amount, 2);
    if ($amount <= 0) {
        throw new InvalidArgumentException('Concession amount must be greater than zero.');
    }

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $lock = $pdo->prepare('SELECT id, student_id, status FROM student_invoices WHERE id = :id FOR UPDATE');
        $lock->execute([':id' => $invoiceId]);
        $inv = $lock->fetch();
        if (!$inv || $inv['status'] === 'void') {
            throw new InvalidArgumentException('Invoice not found or is voided.');
        }

        $bal = finance_invoice_balance($pdo, $invoiceId);
        if ($amount > $bal['pending'] + 0.001) {
            throw new InvalidArgumentException(
                sprintf('Concession (%.2f) exceeds remaining payable amount (%.2f).', $amount, $bal['pending'])
            );
        }

        $pdo->prepare('
            INSERT INTO fee_concessions (invoice_id, student_id, reason, amount, status, approved_by, is_demo, created_by)
            VALUES (:inv, :stu, :reason, :amt, "active", :uid1, :demo, :uid2)
        ')->execute([
            ':inv'    => $invoiceId,
            ':stu'    => (int) $inv['student_id'],
            ':reason' => $reason,
            ':amt'    => number_format($amount, 2, '.', ''),
            ':uid1'   => $userId,
            ':demo'   => $isDemo,
            ':uid2'   => $userId,
        ]);
        $id = (int) $pdo->lastInsertId();

        finance_sync_invoice_status($pdo, $invoiceId);
        if ($ownTx) {
            $pdo->commit();
        }
        return ['id' => $id, 'balance' => finance_invoice_balance($pdo, $invoiceId)];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Apply a scholarship waiver against an invoice. Rejects over-waive.
 */
function finance_apply_scholarship(
    PDO $pdo,
    int $scholarshipId,
    int $invoiceId,
    float $amount,
    ?string $reason,
    int $userId,
    int $isDemo = 0
): array {
    $amount = round($amount, 2);
    if ($amount <= 0) {
        throw new InvalidArgumentException('Scholarship amount must be greater than zero.');
    }

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $lock = $pdo->prepare('SELECT id, student_id, status FROM student_invoices WHERE id = :id FOR UPDATE');
        $lock->execute([':id' => $invoiceId]);
        $inv = $lock->fetch();
        if (!$inv || $inv['status'] === 'void') {
            throw new InvalidArgumentException('Invoice not found or is voided.');
        }

        $schSt = $pdo->prepare('SELECT id, max_amount, is_active FROM scholarships WHERE id = :id LIMIT 1');
        $schSt->execute([':id' => $scholarshipId]);
        $sch = $schSt->fetch();
        if (!$sch || !(bool) $sch['is_active']) {
            throw new InvalidArgumentException('Scholarship not found or inactive.');
        }
        if ($sch['max_amount'] !== null && $amount > (float) $sch['max_amount'] + 0.001) {
            throw new InvalidArgumentException('Scholarship amount exceeds scholarship maximum.');
        }

        $bal = finance_invoice_balance($pdo, $invoiceId);
        if ($amount > $bal['pending'] + 0.001) {
            throw new InvalidArgumentException(
                sprintf('Scholarship (%.2f) exceeds remaining payable amount (%.2f).', $amount, $bal['pending'])
            );
        }

        $pdo->prepare('
            INSERT INTO scholarship_applications
                (scholarship_id, invoice_id, student_id, amount, status, reason, approved_by, is_demo, created_by)
            VALUES
                (:sch, :inv, :stu, :amt, "active", :reason, :uid1, :demo, :uid2)
        ')->execute([
            ':sch'    => $scholarshipId,
            ':inv'    => $invoiceId,
            ':stu'    => (int) $inv['student_id'],
            ':amt'    => number_format($amount, 2, '.', ''),
            ':reason' => $reason,
            ':uid1'   => $userId,
            ':demo'   => $isDemo,
            ':uid2'   => $userId,
        ]);
        $id = (int) $pdo->lastInsertId();

        finance_sync_invoice_status($pdo, $invoiceId);
        if ($ownTx) {
            $pdo->commit();
        }
        return ['id' => $id, 'balance' => finance_invoice_balance($pdo, $invoiceId)];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Sync a paid salary slip into the system-managed Salaries expense category
 * exactly once (enforced by UNIQUE(source_type, source_id)).
 */
function finance_sync_payroll_expense(PDO $pdo, array $slip, int $userId): void
{
    $catId = finance_salaries_category_id($pdo);
    $desc  = sprintf('Salary slip %s (%s)', $slip['slip_no'], $slip['pay_month']);
    $mode  = in_array($slip['payment_mode'] ?? '', ['cash','bank_transfer','card','cheque','online','other'], true)
        ? $slip['payment_mode']
        : 'bank_transfer';

    $pdo->prepare('
        INSERT INTO expenses
            (category_id, expense_date, description, vendor, amount, payment_mode, reference_no, source_type, source_id, status, is_demo, recorded_by)
        VALUES
            (:cat, :dt, :desc, NULL, :amt, :mode, :ref, "salary_slip", :sid, "posted", :demo, :uid)
        ON DUPLICATE KEY UPDATE
            amount = VALUES(amount),
            expense_date = VALUES(expense_date),
            status = "posted"
    ')->execute([
        ':cat'  => $catId,
        ':dt'   => $slip['payment_date'] ?: date('Y-m-d'),
        ':desc' => $desc,
        ':amt'  => number_format((float) $slip['net_amount'], 2, '.', ''),
        ':mode' => $mode,
        ':ref'  => $slip['payment_ref'] ?? null,
        ':sid'  => (int) $slip['id'],
        ':demo' => (int) ($slip['is_demo'] ?? 0),
        ':uid'  => $userId,
    ]);
}

/** Void the expense created from a salary slip (if the slip is voided). */
function finance_void_payroll_expense(PDO $pdo, int $slipId, string $reason, int $userId): void
{
    $pdo->prepare('
        UPDATE expenses
        SET status = "void", void_reason = :reason, voided_by = :uid, voided_at = NOW()
        WHERE source_type = "salary_slip" AND source_id = :sid AND status = "posted"
    ')->execute([':reason' => $reason, ':uid' => $userId, ':sid' => $slipId]);
}

/**
 * Authoritative institution-wide finance summary summed in SQL.
 * Always obeys: gross = collected + pending + concessions + scholarships
 */
function finance_summary(PDO $pdo, ?string $dateFrom = null, ?string $dateTo = null): array
{
    $invAgg = $pdo->query("
        SELECT
            COALESCE(SUM(CAST(i.gross_amount AS DECIMAL(12,2))), 0.00) AS gross,
            COALESCE(SUM(COALESCE(c.total_c, 0.00)), 0.00)             AS concessions,
            COALESCE(SUM(COALESCE(sa.total_s, 0.00)), 0.00)            AS scholarships,
            COALESCE(SUM(COALESCE(p.total_p, 0.00)), 0.00)             AS collected,
            COUNT(*)                                                   AS invoice_count
        FROM student_invoices i
        LEFT JOIN (
            SELECT invoice_id, SUM(amount) AS total_c
            FROM fee_concessions WHERE status = 'active' GROUP BY invoice_id
        ) c ON c.invoice_id = i.id
        LEFT JOIN (
            SELECT invoice_id, SUM(amount) AS total_s
            FROM scholarship_applications WHERE status = 'active' GROUP BY invoice_id
        ) sa ON sa.invoice_id = i.id
        LEFT JOIN (
            SELECT invoice_id, SUM(amount) AS total_p
            FROM fee_payments WHERE status = 'posted' GROUP BY invoice_id
        ) p ON p.invoice_id = i.id
        WHERE i.status <> 'void'
    ")->fetch();

    $gross        = round((float) ($invAgg['gross'] ?? 0), 2);
    $concessions  = round((float) ($invAgg['concessions'] ?? 0), 2);
    $scholarships = round((float) ($invAgg['scholarships'] ?? 0), 2);
    $collected    = round((float) ($invAgg['collected'] ?? 0), 2);
    $netPayable   = max(0.0, round($gross - $concessions - $scholarships, 2));
    $pending      = round($netPayable - $collected, 2);

    $otherIncome = (float) $pdo->query("
        SELECT COALESCE(SUM(amount), 0.00) FROM other_income WHERE status = 'posted'
    ")->fetchColumn();

    $expenditure = (float) $pdo->query("
        SELECT COALESCE(SUM(amount), 0.00) FROM expenses WHERE status = 'posted'
    ")->fetchColumn();

    $totalBudget = (float) $pdo->query("
        SELECT COALESCE(SUM(allocated_amount), 0.00) FROM budgets WHERE status = 'active'
    ")->fetchColumn();

    return [
        'invoice_count' => (int) ($invAgg['invoice_count'] ?? 0),
        'gross'         => $gross,
        'concessions'   => $concessions,
        'scholarships'  => $scholarships,
        'net_payable'   => $netPayable,
        'collected'     => $collected,
        'pending'       => $pending,
        'other_income'  => round($otherIncome, 2),
        'total_income'  => round($collected + $otherIncome, 2),
        'expenditure'   => round($expenditure, 2),
        'total_budget'  => round($totalBudget, 2),
        'remaining'     => round($totalBudget - $expenditure, 2),
        'identity_ok'   => abs($gross - ($collected + $pending + $concessions + $scholarships)) < 0.01,
    ];
}
