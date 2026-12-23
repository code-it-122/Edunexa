<?php
/**
 * GET/POST /api/payroll/index.php
 * - GET: principal/admin see all slips + structures + masked bank last4.
 *        teacher sees ONLY own slips (NO bank block).
 * - POST (admin only, CSRF): save_structure, save_bank, generate_slip, approve_slip, mark_paid, void_slip.
 *   mark_paid feeds finance Salaries category EXACTLY ONCE via finance_sync_payroll_expense().
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';
require_once ROOT . '/includes/finance.php';

require_role(['principal', 'admin', 'teacher']);
$user = current_user();
$pdo  = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $isMgmt = in_array($user['role'], ['principal', 'admin'], true);
    if ($isMgmt) {
        $slips = $pdo->query('
            SELECT s.*, u.name AS staff_name, sp.employee_id, sp.designation, sp.department,
                   b.bank_name, b.account_last4, b.ifsc_or_routing
            FROM salary_slips s
            JOIN staff_profiles sp ON sp.id = s.staff_id
            JOIN users u ON u.id = s.user_id
            LEFT JOIN staff_bank_details b ON b.staff_id = s.staff_id
            ORDER BY s.pay_month DESC, s.id DESC
        ')->fetchAll();

        $structures = $pdo->query('
            SELECT ss.*, u.name AS staff_name, sp.employee_id, sp.designation
            FROM salary_structures ss
            JOIN staff_profiles sp ON sp.id = ss.staff_id
            JOIN users u ON u.id = sp.user_id
            WHERE ss.is_active = 1
            ORDER BY u.name ASC
        ')->fetchAll();
    } else {
        $st = $pdo->prepare('
            SELECT s.id, s.slip_no, s.staff_id, s.user_id, s.pay_month,
                   s.basic_amount, s.total_allowances, s.total_deductions, s.net_amount,
                   s.status, s.payment_date, s.payment_mode, s.is_demo,
                   u.name AS staff_name, sp.employee_id, sp.designation, sp.department
            FROM salary_slips s
            JOIN staff_profiles sp ON sp.id = s.staff_id
            JOIN users u ON u.id = s.user_id
            WHERE s.user_id = :uid AND s.status IN ("approved", "paid")
            ORDER BY s.pay_month DESC, s.id DESC
        ');
        $st->execute([':uid' => (int) $user['id']]);
        $slips = $st->fetchAll();
        $structures = [];
    }

    $latestMonth = $pdo->query("SELECT MAX(pay_month) FROM salary_slips")->fetchColumn() ?: date('Y-m');
    $trendSql = $isMgmt
        ? "SELECT pay_month, COUNT(*) AS slip_count, COALESCE(SUM(net_amount), 0.00) AS net_total FROM salary_slips WHERE status <> 'void' GROUP BY pay_month ORDER BY pay_month DESC LIMIT 6"
        : "SELECT pay_month, COUNT(*) AS slip_count, COALESCE(SUM(net_amount), 0.00) AS net_total FROM salary_slips WHERE status <> 'void' AND user_id = :uid GROUP BY pay_month ORDER BY pay_month DESC LIMIT 6";
    if ($isMgmt) {
        $trend = array_reverse($pdo->query($trendSql)->fetchAll());
    } else {
        $tSt = $pdo->prepare($trendSql);
        $tSt->execute([':uid' => (int) $user['id']]);
        $trend = array_reverse($tSt->fetchAll());
    }

    json_ok([
        'slips'         => $slips,
        'structures'    => $structures,
        'is_mgmt'       => $isMgmt,
        'latest_month'  => $latestMonth,
        'monthly_trend' => $trend,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('Method not allowed.', 405);
}

require_csrf();
$body   = $_POST ?: (json_decode((string) file_get_contents('php://input'), true) ?: []);
$action = trim((string) ($body['action'] ?? ''));

// Principal & Admin may approve draft slips; all other writes are Admin-only
if ($action === 'approve_slip') {
    require_role(['admin', 'principal']);
} else {
    require_role('admin');
}

$uid = (int) $user['id'];

try {
    switch ($action) {
        case 'save_structure':
            $staffId = (int) ($body['staff_id'] ?? 0);
            $basic   = round((float) ($body['basic_salary'] ?? 0), 2);
            $eff     = trim((string) ($body['effective_from'] ?? date('Y-m-d')));
            $items   = is_array($body['items'] ?? null) ? $body['items'] : [];
            if ($staffId <= 0 || $basic < 0) {
                json_fail('Valid staff member and non-negative basic salary are required.', 422);
            }
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE salary_structures SET is_active = 0 WHERE staff_id = :sid')->execute([':sid' => $staffId]);
            $pdo->prepare('INSERT INTO salary_structures (staff_id, basic_salary, effective_from, is_active, notes, created_by) VALUES (:sid, :b, :e, 1, :n, :u)')
                ->execute([':sid' => $staffId, ':b' => number_format($basic, 2, '.', ''), ':e' => $eff, ':n' => $body['notes'] ?? null, ':u' => $uid]);
            $structId = (int) $pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT INTO salary_structure_items (structure_id, item_type, label, amount) VALUES (:st, :t, :l, :a)');
            foreach ($items as $it) {
                $t = ($it['item_type'] ?? '') === 'deduction' ? 'deduction' : 'allowance';
                $l = trim((string) ($it['label'] ?? ''));
                $a = round((float) ($it['amount'] ?? 0), 2);
                if ($l !== '' && $a > 0) {
                    $ins->execute([':st' => $structId, ':t' => $t, ':l' => $l, ':a' => number_format($a, 2, '.', '')]);
                }
            }
            $pdo->commit();
            json_ok(['id' => $structId]);

        case 'save_bank':
            $staffId = (int) ($body['staff_id'] ?? 0);
            $rawAcct = preg_replace('/\D/', '', (string) ($body['account_number'] ?? ''));
            $last4   = $rawAcct !== '' ? substr($rawAcct, -4) : null;
            if ($staffId <= 0) {
                json_fail('Staff ID is required.', 422);
            }
            $pdo->prepare('
                INSERT INTO staff_bank_details (staff_id, bank_name, account_holder, account_last4, ifsc_or_routing, updated_by)
                VALUES (:sid, :bn, :ah, :l4, :ifsc, :uid)
                ON DUPLICATE KEY UPDATE
                    bank_name = VALUES(bank_name),
                    account_holder = VALUES(account_holder),
                    account_last4 = COALESCE(VALUES(account_last4), account_last4),
                    ifsc_or_routing = VALUES(ifsc_or_routing),
                    updated_by = VALUES(updated_by)
            ')->execute([
                ':sid' => $staffId,
                ':bn'  => trim((string) ($body['bank_name'] ?? '')),
                ':ah'  => trim((string) ($body['account_holder'] ?? '')),
                ':l4'  => $last4,
                ':ifsc' => trim((string) ($body['ifsc_or_routing'] ?? '')),
                ':uid' => $uid,
            ]);
            json_ok(['saved' => true, 'account_last4' => $last4]);

        case 'generate_slip':
            $staffId = (int) ($body['staff_id'] ?? 0);
            $month   = substr(trim((string) ($body['pay_month'] ?? date('Y-m'))), 0, 7);
            if ($staffId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $month)) {
                json_fail('Valid staff member and YYYY-MM month are required.', 422);
            }
            $sp = $pdo->prepare('SELECT id, user_id, employee_id, designation, department FROM staff_profiles WHERE id = :id LIMIT 1');
            $sp->execute([':id' => $staffId]);
            $staff = $sp->fetch();
            if (!$staff) {
                json_fail('Staff profile not found.', 404);
            }
            $ss = $pdo->prepare('SELECT * FROM salary_structures WHERE staff_id = :sid AND is_active = 1 ORDER BY id DESC LIMIT 1');
            $ss->execute([':sid' => $staffId]);
            $struct = $ss->fetch();
            if (!$struct) {
                json_fail('No active salary structure found for this staff member.', 422);
            }

            $itSt = $pdo->prepare('SELECT item_type, label, amount FROM salary_structure_items WHERE structure_id = :sid');
            $itSt->execute([':sid' => (int) $struct['id']]);
            $items = $itSt->fetchAll();

            $basic = round((float) $struct['basic_salary'], 2);
            $allow = 0.0;
            $ded   = 0.0;
            foreach ($items as $it) {
                if ($it['item_type'] === 'allowance') {
                    $allow += (float) $it['amount'];
                } else {
                    $ded += (float) $it['amount'];
                }
            }
            $allow = round($allow, 2);
            $ded   = round($ded, 2);
            $net   = round($basic + $allow - $ded, 2);
            $slipNo = sprintf('SLP-%s-%04d-%s', str_replace('-', '', $month), $staffId, strtoupper(bin2hex(random_bytes(2))));

            $pdo->beginTransaction();
            $pdo->prepare('
                INSERT INTO salary_slips
                    (slip_no, staff_id, user_id, pay_month, basic_amount, total_allowances, total_deductions, net_amount, status, created_by)
                VALUES
                    (:no, :sid, :uid, :m, :b, :a, :d, :n, "draft", :by)
            ')->execute([
                ':no' => $slipNo, ':sid' => $staffId, ':uid' => (int) $staff['user_id'], ':m' => $month,
                ':b' => number_format($basic, 2, '.', ''), ':a' => number_format($allow, 2, '.', ''),
                ':d' => number_format($ded, 2, '.', ''), ':n' => number_format($net, 2, '.', ''), ':by' => $uid,
            ]);
            $slipId = (int) $pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT INTO salary_slip_items (slip_id, item_type, label, amount) VALUES (:s, :t, :l, :a)');
            foreach ($items as $it) {
                $ins->execute([':s' => $slipId, ':t' => $it['item_type'], ':l' => $it['label'], ':a' => $it['amount']]);
            }
            $pdo->commit();
            json_ok(['id' => $slipId, 'slip_no' => $slipNo, 'net_amount' => $net]);

        case 'approve_slip':
            $id = (int) ($body['id'] ?? 0);
            $pdo->prepare('UPDATE salary_slips SET status = "approved", approved_by = :u, approved_at = NOW() WHERE id = :id AND status = "draft"')
                ->execute([':u' => $uid, ':id' => $id]);
            json_ok(['approved' => true]);

        case 'mark_paid':
            $id   = (int) ($body['id'] ?? 0);
            $date = trim((string) ($body['payment_date'] ?? date('Y-m-d')));
            $mode = in_array($body['payment_mode'] ?? '', ['bank_transfer','cash','cheque','other'], true) ? $body['payment_mode'] : 'bank_transfer';
            $ref  = trim((string) ($body['payment_ref'] ?? ''));

            $pdo->beginTransaction();
            $st = $pdo->prepare('SELECT * FROM salary_slips WHERE id = :id FOR UPDATE');
            $st->execute([':id' => $id]);
            $slip = $st->fetch();
            if (!$slip || !in_array($slip['status'], ['approved', 'draft'], true)) {
                $pdo->rollBack();
                json_fail('Slip not found or cannot be marked paid.', 422);
            }
            $pdo->prepare('UPDATE salary_slips SET status = "paid", payment_date = :dt, payment_mode = :mode, payment_ref = :ref, paid_by = :u, paid_at = NOW() WHERE id = :id')
                ->execute([':dt' => $date, ':mode' => $mode, ':ref' => $ref ?: null, ':u' => $uid, ':id' => $id]);
            $slip['status']       = 'paid';
            $slip['payment_date'] = $date;
            $slip['payment_mode'] = $mode;
            $slip['payment_ref']  = $ref ?: null;
            finance_sync_payroll_expense($pdo, $slip, $uid);
            $pdo->commit();
            json_ok(['paid' => true]);

        case 'void_slip':
            $id     = (int) ($body['id'] ?? 0);
            $reason = trim((string) ($body['reason'] ?? ''));
            if ($id <= 0 || $reason === '') {
                json_fail('Slip ID and void reason are required.', 422);
            }
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE salary_slips SET status = "void", void_reason = :r, voided_by = :u, voided_at = NOW() WHERE id = :id')
                ->execute([':r' => $reason, ':u' => $uid, ':id' => $id]);
            finance_void_payroll_expense($pdo, $id, $reason, $uid);
            $pdo->commit();
            json_ok(['voided' => true]);

        default:
            json_fail('Unknown payroll action.', 422);
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
        json_fail('A salary slip already exists for this staff member and month.', 422);
    }
    json_fail(APP_DEBUG ? $e->getMessage() : 'Payroll database error.', 500);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_fail(APP_DEBUG ? $e->getMessage() : 'Payroll error.', 500);
}
