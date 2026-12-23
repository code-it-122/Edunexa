<?php
/**
 * CLI-only Demo Seeder for Finance, Payroll, and 3-Month Attendance (Step 2)
 * - Refuses to run when APP_ENV=production.
 * - Idempotent: safe to run twice without duplicating or touching is_demo=0 rows.
 * - Enforces includes/finance.php rules so gross = collected + pending + concessions + scholarships.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/finance.php';

if (defined('APP_ENV') && strtolower(APP_ENV) === 'production') {
    fwrite(STDERR, "ABORT: Seeds refuse to run when APP_ENV=production.\n");
    exit(1);
}

$pdo     = db();
$adminId = (int) ($pdo->query("SELECT id FROM users WHERE role IN ('admin','principal') ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);

// ── 1. Extend Attendance & Calendar to cover Current Month + Last 3 Months ──
$pdo->beginTransaction();
try {
    $insCal = $pdo->prepare('
        INSERT INTO school_calendar (calendar_date, day_type, label, is_demo, created_by)
        VALUES (:dt, :t, :l, 1, :u)
        ON DUPLICATE KEY UPDATE day_type = day_type
    ');
    $workingDates = [];
    for ($offset = 95; $offset >= 0; $offset--) {
        $ts  = strtotime("-{$offset} days");
        $dt  = date('Y-m-d', $ts);
        $dow = (int) date('N', $ts);
        if ($dow >= 6) {
            $insCal->execute([':dt' => $dt, ':t' => 'weekend', ':l' => 'DEMO Weekend', ':u' => $adminId]);
        } else {
            $insCal->execute([':dt' => $dt, ':t' => 'working', ':l' => 'DEMO Working Day', ':u' => $adminId]);
            $workingDates[] = $dt;
        }
    }

    $demoStudents = $pdo->query('SELECT id, class_id FROM students WHERE is_demo = 1 AND is_demo_extra = 0 AND class_id IS NOT NULL ORDER BY id ASC')->fetchAll();
    $insAtt = $pdo->prepare('
        INSERT INTO student_attendance (student_id, class_id, attendance_date, session, status, marked_by, is_demo)
        VALUES (:sid, :cid, :dt, :sess, :st, :u, 1)
        ON DUPLICATE KEY UPDATE status = status
    ');
    $attInserted = 0;
    foreach ($workingDates as $dt) {
        foreach ($demoStudents as $stu) {
            foreach (['morning', 'afternoon'] as $sess) {
                $hash   = abs(crc32($stu['id'] . '|' . $dt . '|' . $sess)) % 100;
                $status = $hash < 84 ? 'present' : ($hash < 94 ? 'absent' : 'leave');
                $insAtt->execute([
                    ':sid' => (int) $stu['id'], ':cid' => (int) $stu['class_id'],
                    ':dt' => $dt, ':sess' => $sess, ':st' => $status, ':u' => $adminId,
                ]);
                $attInserted++;
            }
        }
    }
    $pdo->commit();
    echo "[OK] Attendance/Calendar extended: " . count($workingDates) . " working days, {$attInserted} upsert checks.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "Attendance seed failed: " . $e->getMessage() . "\n");
    exit(1);
}

// ── 2. Finance Demo Seed (Idempotent) ───────────────────────────────────────
$existingDemoInv = (int) $pdo->query('SELECT COUNT(*) FROM student_invoices WHERE is_demo = 1')->fetchColumn();
if ($existingDemoInv > 0) {
    echo "[SKIP] Demo finance rows already present ({$existingDemoInv} demo invoices).\n";
} else {
    $pdo->beginTransaction();
    try {
        // Expense categories & Budgets for current fiscal year
        $salCatId = finance_salaries_category_id($pdo);
        $cats = [
            ['Utilities', 'utilities', 18000.00],
            ['Maintenance & Repairs', 'maintenance', 25000.00],
            ['Academic Supplies', 'supplies', 15000.00],
            ['Transport', 'transport', 22000.00],
        ];
        $catIds = ['salaries' => $salCatId];
        $fy = date('Y');
        $pdo->prepare('INSERT INTO budgets (fiscal_year, category_id, allocated_amount, notes, status) VALUES (:fy, :cid, :amt, "DEMO Annual Budget", "active") ON DUPLICATE KEY UPDATE allocated_amount = VALUES(allocated_amount)')
            ->execute([':fy' => $fy, ':cid' => $salCatId, ':amt' => 300000.00]);

        foreach ($cats as [$cname, $cslug, $budgetAmt]) {
            $pdo->prepare('INSERT IGNORE INTO expense_categories (name, slug, is_system, is_active) VALUES (:n, :s, 0, 1)')
                ->execute([':n' => $cname, ':s' => $cslug]);
            $cid = (int) $pdo->query("SELECT id FROM expense_categories WHERE slug = '{$cslug}' LIMIT 1")->fetchColumn();
            $catIds[$cslug] = $cid;
            $pdo->prepare('INSERT INTO budgets (fiscal_year, category_id, allocated_amount, notes, status) VALUES (:fy, :cid, :amt, "DEMO Annual Budget", "active") ON DUPLICATE KEY UPDATE allocated_amount = VALUES(allocated_amount)')
                ->execute([':fy' => $fy, ':cid' => $cid, ':amt' => $budgetAmt]);
        }

        // 6 months of demo expenses
        $expIns = $pdo->prepare('
            INSERT INTO expenses (category_id, expense_date, description, vendor, amount, payment_mode, status, is_demo, recorded_by)
            VALUES (:cat, :dt, :desc, :vendor, :amt, "bank_transfer", "posted", 1, :uid)
        ');
        for ($m = 5; $m >= 0; $m--) {
            $dt = date('Y-m-15', strtotime("-{$m} months"));
            $expIns->execute([':cat' => $catIds['utilities'],   ':dt' => $dt, ':desc' => '[DEMO] Electricity & Water', ':vendor' => 'DEMO Utility Co',   ':amt' => 1450.00 + ($m * 40), ':uid' => $adminId]);
            $expIns->execute([':cat' => $catIds['maintenance'], ':dt' => $dt, ':desc' => '[DEMO] Campus Upkeep',       ':vendor' => 'DEMO Facility Ltd', ':amt' => 2100.00 + ($m * 75), ':uid' => $adminId]);
            $expIns->execute([':cat' => $catIds['supplies'],    ':dt' => $dt, ':desc' => '[DEMO] Lab & Stationery',    ':vendor' => 'DEMO Supply House', ':amt' => 980.00  + ($m * 30), ':uid' => $adminId]);
            $expIns->execute([':cat' => $catIds['transport'],   ':dt' => $dt, ':desc' => '[DEMO] Bus Fuel & Service',  ':vendor' => 'DEMO Fleet Co',     ':amt' => 1800.00 + ($m * 50), ':uid' => $adminId]);
        }

        // Demo other_income over last 4 months
        $oiIns = $pdo->prepare('
            INSERT INTO other_income (income_date, source, description, amount, payment_mode, status, is_demo, recorded_by)
            VALUES (:dt, :src, :desc, :amt, "bank_transfer", "posted", 1, :uid)
        ');
        for ($m = 3; $m >= 0; $m--) {
            $dt = date('Y-m-20', strtotime("-{$m} months"));
            $oiIns->execute([':dt' => $dt, ':src' => 'DEMO Book & Uniform Stall', ':desc' => '[DEMO] Monthly stall receipts', ':amt' => 2400.00 + ($m * 150), ':uid' => $adminId]);
        }

        // Fee structures for demo classes
        $demoClasses = $pdo->query('SELECT id, name, section FROM classes WHERE is_demo = 1 ORDER BY id ASC')->fetchAll();
        $fsIns = $pdo->prepare('INSERT INTO fee_structures (class_id, name, category, amount, is_active, is_demo, created_by) VALUES (:cid, :n, "tuition", :amt, 1, 1, :u)');
        foreach ($demoClasses as $cl) {
            $fsIns->execute([':cid' => (int) $cl['id'], ':n' => "[DEMO] Tuition — {$cl['name']} {$cl['section']}", ':amt' => 1200.00, ':u' => $adminId]);
        }

        // Scholarship definitions
        $pdo->prepare('INSERT INTO scholarships (name, description, max_amount, is_active, is_demo, created_by) VALUES ("[DEMO] Merit Scholarship", "Academic excellence waiver", 400.00, 1, 1, :u)')
            ->execute([':u' => $adminId]);
        $meritSchId = (int) $pdo->lastInsertId();

        // Invoices for canonical demo students spread over last 6 months (paid, partial, unpaid)
        $invIns  = $pdo->prepare('INSERT INTO student_invoices (invoice_no, student_id, class_id, billing_month, issue_date, due_date, gross_amount, status, is_demo, created_by) VALUES (:no, :sid, :cid, :mo, :idt, :ddt, :gross, "open", 1, :u)');
        $itemIns = $pdo->prepare('INSERT INTO invoice_items (invoice_id, description, amount) VALUES (:inv, :desc, :amt)');

        foreach ($demoStudents as $idx => $stu) {
            $mOffset = $idx % 6;
            $month   = date('Y-m', strtotime("-{$mOffset} months"));
            $idt     = $month . '-05';
            $ddt     = $month . '-25';
            $gross   = 1200.00;
            $invNo   = sprintf('DEMO-INV-%s-%04d', str_replace('-', '', $month), $idx + 1);

            $invIns->execute([':no' => $invNo, ':sid' => (int) $stu['id'], ':cid' => (int) $stu['class_id'], ':mo' => $month, ':idt' => $idt, ':ddt' => $ddt, ':gross' => $gross, ':u' => $adminId]);
            $invId = (int) $pdo->lastInsertId();
            $itemIns->execute([':inv' => $invId, ':desc' => '[DEMO] Tuition Fee (' . $month . ')', ':amt' => $gross]);

            // Apply concession on every 7th student
            if ($idx % 7 === 0) {
                finance_apply_concession($pdo, $invId, 150.00, '[DEMO] Sibling concession', $adminId, 1);
            }
            // Apply scholarship on every 9th student
            if ($idx % 9 === 0) {
                finance_apply_scholarship($pdo, $meritSchId, $invId, 200.00, '[DEMO] Merit award', $adminId, 1);
            }

            $bal = finance_invoice_balance($pdo, $invId);
            $payable = $bal['pending'];
            $payDate = $month . '-12';

            if ($idx % 3 === 0 && $payable > 0) {
                // Fully paid
                finance_record_payment($pdo, $invId, $payable, $payDate, 'bank_transfer', null, '[DEMO] Full payment', $adminId, 1);
            } elseif ($idx % 3 === 1 && $payable > 200) {
                // Partially paid
                finance_record_payment($pdo, $invId, round($payable * 0.5, 2), $payDate, 'cash', null, '[DEMO] Partial payment', $adminId, 1);
            }
            // idx % 3 === 2 stays open (unpaid)
        }

        $pdo->commit();
        echo "[OK] Demo finance seeded (" . count($demoStudents) . " invoices + payments, concessions, scholarships, expenses, budgets, other_income).\n";
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        fwrite(STDERR, "Finance seed failed: " . $e->getMessage() . "\n");
        exit(1);
    }
}

// ── 3. Payroll Demo Seed (Last 3 Months: draft, approved, paid) ─────────────
$existingDemoSlips = (int) $pdo->query('SELECT COUNT(*) FROM salary_slips WHERE is_demo = 1')->fetchColumn();
if ($existingDemoSlips > 0) {
    echo "[SKIP] Demo payroll rows already present ({$existingDemoSlips} demo slips).\n";
} else {
    $pdo->beginTransaction();
    try {
        $demoStaff = $pdo->query("
            SELECT sp.id AS staff_id, sp.user_id, sp.designation, u.role
            FROM staff_profiles sp
            JOIN users u ON u.id = sp.user_id
            WHERE sp.is_demo = 1 AND sp.status = 'active'
            ORDER BY sp.id ASC
        ")->fetchAll();

        $ssIns = $pdo->prepare('INSERT INTO salary_structures (staff_id, basic_salary, effective_from, is_active, notes, created_by) VALUES (:sid, :b, :e, 1, "[DEMO] Structure", :u)');
        $siIns = $pdo->prepare('INSERT INTO salary_structure_items (structure_id, item_type, label, amount) VALUES (:st, :t, :l, :a)');

        $staffStructs = [];
        foreach ($demoStaff as $stf) {
            $sid = (int) $stf['staff_id'];
            $has = $pdo->prepare('SELECT id FROM salary_structures WHERE staff_id = :sid AND is_active = 1 LIMIT 1');
            $has->execute([':sid' => $sid]);
            $structId = $has->fetchColumn();
            if (!$structId) {
                $basic = $stf['role'] === 'principal' ? 6500.00 : ($stf['role'] === 'admin' ? 4500.00 : 3500.00);
                $allow = round($basic * 0.20, 2);
                $ded   = round($basic * 0.08, 2);
                $ssIns->execute([':sid' => $sid, ':b' => $basic, ':e' => date('Y-m-01', strtotime('-4 months')), ':u' => $adminId]);
                $structId = (int) $pdo->lastInsertId();
                $siIns->execute([':st' => $structId, ':t' => 'allowance', ':l' => 'HRA Allowance', ':a' => $allow]);
                $siIns->execute([':st' => $structId, ':t' => 'deduction', ':l' => 'Provident Fund', ':a' => $ded]);
                $staffStructs[$sid] = ['basic' => $basic, 'allow' => $allow, 'ded' => $ded, 'user_id' => (int)$stf['user_id']];
            }
        }

        // Create slips for last 3 months (month-2: paid, month-1: paid/approved mix, current month: approved/draft mix)
        $slpIns  = $pdo->prepare('
            INSERT INTO salary_slips
                (slip_no, staff_id, user_id, pay_month, basic_amount, total_allowances, total_deductions, net_amount, status, payment_date, payment_mode, payment_ref, is_demo, created_by)
            VALUES
                (:no, :sid, :uid, :m, :b, :a, :d, :n, :st, :pdt, :pmode, NULL, 1, :by)
        ');
        $sliIns  = $pdo->prepare('INSERT INTO salary_slip_items (slip_id, item_type, label, amount) VALUES (:s, :t, :l, :a)');

        $slipCount = 0;
        for ($m = 2; $m >= 0; $m--) {
            $month = date('Y-m', strtotime("-{$m} months"));
            foreach ($staffStructs as $sid => $info) {
                $net = round($info['basic'] + $info['allow'] - $info['ded'], 2);
                if ($m === 2) {
                    $status = 'paid';
                } elseif ($m === 1) {
                    $status = ($sid % 2 === 0) ? 'paid' : 'approved';
                } else {
                    $status = ($sid % 2 === 0) ? 'approved' : 'draft';
                }
                $pdt   = $status === 'paid' ? ($month . '-28') : null;
                $pmode = $status === 'paid' ? 'bank_transfer' : null;
                $slipNo = sprintf('DEMO-SLP-%s-%04d', str_replace('-', '', $month), $sid);

                $slpIns->execute([
                    ':no' => $slipNo, ':sid' => $sid, ':uid' => $info['user_id'], ':m' => $month,
                    ':b' => $info['basic'], ':a' => $info['allow'], ':d' => $info['ded'], ':n' => $net,
                    ':st' => $status, ':pdt' => $pdt, ':pmode' => $pmode, ':by' => $adminId,
                ]);
                $slipId = (int) $pdo->lastInsertId();
                $sliIns->execute([':s' => $slipId, ':t' => 'allowance', ':l' => 'HRA Allowance', ':a' => $info['allow']]);
                $sliIns->execute([':s' => $slipId, ':t' => 'deduction', ':l' => 'Provident Fund', ':a' => $info['ded']]);

                if ($status === 'paid') {
                    finance_sync_payroll_expense($pdo, [
                        'id'           => $slipId,
                        'slip_no'      => $slipNo,
                        'pay_month'    => $month,
                        'net_amount'   => $net,
                        'payment_date' => $pdt,
                        'payment_mode' => $pmode,
                        'payment_ref'  => null,
                        'is_demo'      => 1,
                    ], $adminId);
                }
                $slipCount++;
            }
        }

        $pdo->commit();
        echo "[OK] Demo payroll seeded ({$slipCount} slips across 3 months; paid slips synced to Finance Salaries).\n";
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        fwrite(STDERR, "Payroll seed failed: " . $e->getMessage() . "\n");
        exit(1);
    }
}

// ── 4. Demo Staff Qualifications & Work History (Idempotent) ────────────────
$existingQuals = (int) $pdo->query('SELECT COUNT(*) FROM staff_qualifications')->fetchColumn();
if ($existingQuals > 0) {
    echo "[SKIP] Staff qualifications already present ({$existingQuals}).\n";
} else {
    $demoStaffIds = $pdo->query("SELECT id, designation FROM staff_profiles WHERE is_demo = 1 ORDER BY id ASC")->fetchAll();
    $qIns = $pdo->prepare('INSERT INTO staff_qualifications (staff_id, degree, institution, year_completed) VALUES (:s, :d, :i, :y)');
    $wIns = $pdo->prepare('INSERT INTO staff_work_history (staff_id, organisation, position, from_date, to_date, notes) VALUES (:s, :o, :p, :f, :t, "[DEMO] Prior service")');
    $qCnt = 0; $wCnt = 0;
    foreach ($demoStaffIds as $idx => $stf) {
        $sid = (int) $stf['id'];
        $qIns->execute([':s' => $sid, ':d' => $idx === 0 ? 'M.Ed. Educational Leadership' : 'B.Ed. / M.Sc.', ':i' => '[DEMO] State University', ':y' => 2016 + ($idx % 4)]);
        $qCnt++;
        $wIns->execute([':s' => $sid, ':o' => '[DEMO] Horizon Public School', ':p' => $stf['designation'] ?: 'Educator', ':f' => '2019-06-01', ':t' => '2023-03-31']);
        $wCnt++;
    }
    echo "[OK] Demo staff qualifications ({$qCnt}) and work history ({$wCnt}) seeded.\n";
}

