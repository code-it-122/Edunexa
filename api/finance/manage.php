<?php
/**
 * POST /api/finance/manage.php
 * Admin-only finance writes with CSRF, transactions, and void-never-delete.
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';
require_once ROOT . '/includes/finance.php';

require_role('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('Method not allowed.', 405);
}
require_csrf();

$user = current_user();
$uid  = (int) $user['id'];
$pdo  = db();

$body = $_POST;
if (empty($body)) {
    $raw = file_get_contents('php://input');
    $decoded = json_decode((string) $raw, true);
    if (is_array($decoded)) {
        $body = $decoded;
    }
}

$action = trim((string) ($body['action'] ?? ''));

try {
    switch ($action) {
        case 'create_structure':
            $name   = trim((string) ($body['name'] ?? ''));
            $cat    = trim((string) ($body['category'] ?? 'tuition'));
            $amount = round((float) ($body['amount'] ?? 0), 2);
            $classId = !empty($body['class_id']) ? (int) $body['class_id'] : null;
            $due    = !empty($body['due_date']) ? trim((string) $body['due_date']) : null;
            if ($name === '' || $amount <= 0) {
                json_fail('Name and positive amount are required.', 422);
            }
            $pdo->prepare('
                INSERT INTO fee_structures (class_id, name, category, amount, due_date, is_active, created_by)
                VALUES (:cid, :name, :cat, :amt, :due, 1, :uid)
            ')->execute([':cid' => $classId, ':name' => $name, ':cat' => $cat, ':amt' => number_format($amount, 2, '.', ''), ':due' => $due, ':uid' => $uid]);
            json_ok(['id' => (int) $pdo->lastInsertId()]);

        case 'create_invoice':
            $studentId = (int) ($body['student_id'] ?? 0);
            $amount    = round((float) ($body['amount'] ?? 0), 2);
            $desc      = trim((string) ($body['description'] ?? 'School Fee'));
            $issueDate = trim((string) ($body['issue_date'] ?? date('Y-m-d')));
            $dueDate   = !empty($body['due_date']) ? trim((string) $body['due_date']) : null;
            $month     = !empty($body['billing_month']) ? substr(trim((string) $body['billing_month']), 0, 7) : date('Y-m');
            if ($studentId <= 0 || $amount <= 0) {
                json_fail('Valid student and positive amount are required.', 422);
            }
            $stu = $pdo->prepare('SELECT id, class_id FROM students WHERE id = :id LIMIT 1');
            $stu->execute([':id' => $studentId]);
            $sRow = $stu->fetch();
            if (!$sRow) {
                json_fail('Student not found.', 404);
            }
            $pdo->beginTransaction();
            $invNo = finance_next_invoice_no($pdo);
            $pdo->prepare('
                INSERT INTO student_invoices (invoice_no, student_id, class_id, billing_month, issue_date, due_date, gross_amount, status, created_by)
                VALUES (:ino, :sid, :cid, :mo, :idt, :ddt, :gross, "open", :uid)
            ')->execute([
                ':ino' => $invNo, ':sid' => $studentId, ':cid' => $sRow['class_id'],
                ':mo' => $month, ':idt' => $issueDate, ':ddt' => $dueDate,
                ':gross' => number_format($amount, 2, '.', ''), ':uid' => $uid,
            ]);
            $invId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO invoice_items (invoice_id, description, amount) VALUES (:inv, :desc, :amt)')
                ->execute([':inv' => $invId, ':desc' => $desc, ':amt' => number_format($amount, 2, '.', '')]);
            $pdo->commit();
            json_ok(['id' => $invId, 'invoice_no' => $invNo, 'balance' => finance_invoice_balance($pdo, $invId)]);

        case 'record_payment':
            $invId = (int) ($body['invoice_id'] ?? 0);
            $amt   = (float) ($body['amount'] ?? 0);
            $dt    = trim((string) ($body['payment_date'] ?? date('Y-m-d')));
            $mode  = trim((string) ($body['payment_mode'] ?? 'cash'));
            if (!in_array($mode, ['cash','bank_transfer','card','cheque','online','other'], true)) {
                $mode = 'cash';
            }
            $res = finance_record_payment($pdo, $invId, $amt, $dt, $mode, $body['reference_no'] ?? null, $body['notes'] ?? null, $uid);
            json_ok($res);

        case 'apply_concession':
            $invId  = (int) ($body['invoice_id'] ?? 0);
            $amt    = (float) ($body['amount'] ?? 0);
            $reason = trim((string) ($body['reason'] ?? ''));
            if ($reason === '') {
                json_fail('Reason is required for concessions.', 422);
            }
            json_ok(finance_apply_concession($pdo, $invId, $amt, $reason, $uid));

        case 'create_scholarship':
            $name = trim((string) ($body['name'] ?? ''));
            $max  = isset($body['max_amount']) && $body['max_amount'] !== '' ? round((float) $body['max_amount'], 2) : null;
            if ($name === '') {
                json_fail('Scholarship name is required.', 422);
            }
            $pdo->prepare('INSERT INTO scholarships (name, description, max_amount, is_active, created_by) VALUES (:n, :d, :m, 1, :u)')
                ->execute([':n' => $name, ':d' => $body['description'] ?? null, ':m' => $max, ':u' => $uid]);
            json_ok(['id' => (int) $pdo->lastInsertId()]);

        case 'apply_scholarship':
            $schId = (int) ($body['scholarship_id'] ?? 0);
            $invId = (int) ($body['invoice_id'] ?? 0);
            $amt   = (float) ($body['amount'] ?? 0);
            json_ok(finance_apply_scholarship($pdo, $schId, $invId, $amt, $body['reason'] ?? null, $uid));

        case 'create_expense_category':
            $name = trim((string) ($body['name'] ?? ''));
            if ($name === '') {
                json_fail('Category name is required.', 422);
            }
            $slug = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
            if ($slug === 'salaries') {
                json_fail('Salaries is a system-managed category.', 422);
            }
            $pdo->prepare('INSERT INTO expense_categories (name, slug, is_system, is_active) VALUES (:n, :s, 0, 1)')
                ->execute([':n' => $name, ':s' => $slug]);
            json_ok(['id' => (int) $pdo->lastInsertId()]);

        case 'create_expense':
            $catId = (int) ($body['category_id'] ?? 0);
            $amt   = round((float) ($body['amount'] ?? 0), 2);
            $desc  = trim((string) ($body['description'] ?? ''));
            $dt    = trim((string) ($body['expense_date'] ?? date('Y-m-d')));
            if ($catId <= 0 || $amt <= 0 || $desc === '') {
                json_fail('Category, description, and positive amount are required.', 422);
            }
            $cat = $pdo->prepare('SELECT is_system FROM expense_categories WHERE id = :id LIMIT 1');
            $cat->execute([':id' => $catId]);
            $isSys = $cat->fetchColumn();
            if ($isSys === false) {
                json_fail('Expense category not found.', 404);
            }
            if ((int) $isSys === 1) {
                json_fail('Salaries category is system-managed and fed only by paid payroll slips.', 422);
            }
            $pdo->prepare('
                INSERT INTO expenses (category_id, expense_date, description, vendor, amount, payment_mode, reference_no, status, recorded_by)
                VALUES (:cat, :dt, :desc, :vendor, :amt, :mode, :ref, "posted", :uid)
            ')->execute([
                ':cat' => $catId, ':dt' => $dt, ':desc' => $desc,
                ':vendor' => $body['vendor'] ?? null,
                ':amt' => number_format($amt, 2, '.', ''),
                ':mode' => in_array($body['payment_mode'] ?? '', ['cash','bank_transfer','card','cheque','online','other'], true) ? $body['payment_mode'] : 'bank_transfer',
                ':ref' => $body['reference_no'] ?? null,
                ':uid' => $uid,
            ]);
            json_ok(['id' => (int) $pdo->lastInsertId()]);

        case 'create_other_income':
            $src = trim((string) ($body['source'] ?? ''));
            $amt = round((float) ($body['amount'] ?? 0), 2);
            $dt  = trim((string) ($body['income_date'] ?? date('Y-m-d')));
            if ($src === '' || $amt <= 0) {
                json_fail('Source and positive amount are required.', 422);
            }
            $pdo->prepare('
                INSERT INTO other_income (income_date, source, description, amount, payment_mode, reference_no, status, recorded_by)
                VALUES (:dt, :src, :desc, :amt, :mode, :ref, "posted", :uid)
            ')->execute([
                ':dt' => $dt, ':src' => $src, ':desc' => $body['description'] ?? null,
                ':amt' => number_format($amt, 2, '.', ''),
                ':mode' => in_array($body['payment_mode'] ?? '', ['cash','bank_transfer','card','cheque','online','other'], true) ? $body['payment_mode'] : 'bank_transfer',
                ':ref' => $body['reference_no'] ?? null,
                ':uid' => $uid,
            ]);
            json_ok(['id' => (int) $pdo->lastInsertId()]);

        case 'save_budget':
            $fy    = trim((string) ($body['fiscal_year'] ?? date('Y')));
            $catId = (int) ($body['category_id'] ?? 0);
            $amt   = round((float) ($body['allocated_amount'] ?? 0), 2);
            if ($catId <= 0 || $amt < 0 || $fy === '') {
                json_fail('Fiscal year, category, and non-negative amount are required.', 422);
            }
            $pdo->prepare('
                INSERT INTO budgets (fiscal_year, category_id, allocated_amount, notes, status, created_by)
                VALUES (:fy, :cat, :amt, :notes, "active", :uid)
                ON DUPLICATE KEY UPDATE allocated_amount = VALUES(allocated_amount), notes = VALUES(notes), status = "active"
            ')->execute([':fy' => $fy, ':cat' => $catId, ':amt' => number_format($amt, 2, '.', ''), ':notes' => $body['notes'] ?? null, ':uid' => $uid]);
            json_ok(['saved' => true]);

        case 'void_record':
            $type   = trim((string) ($body['entity'] ?? ''));
            $id     = (int) ($body['id'] ?? 0);
            $reason = trim((string) ($body['reason'] ?? ''));
            if ($id <= 0 || $reason === '') {
                json_fail('Record ID and void reason are required.', 422);
            }
            $tableMap = [
                'invoice'     => 'student_invoices',
                'payment'     => 'fee_payments',
                'concession'  => 'fee_concessions',
                'scholarship' => 'scholarship_applications',
                'expense'     => 'expenses',
                'income'      => 'other_income',
            ];
            if (!isset($tableMap[$type])) {
                json_fail('Invalid entity type.', 422);
            }
            $tbl = $tableMap[$type];
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE {$tbl} SET status = 'void', void_reason = :r, voided_by = :u, voided_at = NOW() WHERE id = :id")
                ->execute([':r' => $reason, ':u' => $uid, ':id' => $id]);

            // Re-sync parent invoice status if child changed
            if (in_array($type, ['payment', 'concession', 'scholarship'], true)) {
                $invId = (int) $pdo->query("SELECT invoice_id FROM {$tbl} WHERE id = {$id}")->fetchColumn();
                if ($invId > 0) {
                    finance_sync_invoice_status($pdo, $invId);
                }
            }
            $pdo->commit();
            json_ok(['voided' => true]);

        default:
            json_fail('Unknown finance action.', 422);
    }
} catch (InvalidArgumentException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_fail($e->getMessage(), 422);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_fail(APP_DEBUG ? $e->getMessage() : 'Finance operation failed.', 500);
}
