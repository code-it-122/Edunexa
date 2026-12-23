<?php
/**
 * CLI-only Demo Seeder v2 (Module E)
 * Refuses to run in production (APP_ENV === 'production').
 * Only creates/updates is_demo = 1 rows. Never deletes non-demo rows!
 *
 * Seeds:
 * - Grades 1-10 (sections A and B for Grades 8-10 = 13 classes) with is_demo=1
 * - Exactly 5 demo students per demo class
 * - Labelled DEMO school_calendar (~30 working days ending today)
 * - Demo student_attendance (morning + afternoon) for all working days
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/includes/db.php';

if (defined('APP_ENV') && strtolower(APP_ENV) === 'production') {
    fwrite(STDERR, "ABORT: Seeds refuse to run when APP_ENV=production.\n");
    exit(1);
}

$pdo = db();
$pdo->beginTransaction();

try {
    $yearId = $pdo->query('SELECT id FROM academic_years ORDER BY id ASC LIMIT 1')->fetchColumn();
    if (!$yearId) {
        $pdo->exec("INSERT INTO academic_years (name, start_date, end_date, is_current) VALUES ('2026-2027', '2026-04-01', '2027-03-31', 1)");
        $yearId = (int) $pdo->lastInsertId();
    } else {
        $yearId = (int) $yearId;
    }

    $teacherId = $pdo->query("SELECT id FROM users WHERE role = 'teacher' ORDER BY id ASC LIMIT 1")->fetchColumn();
    $adminId   = (int) ($pdo->query("SELECT id FROM users WHERE role IN ('admin','principal') ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);

    // 1. Grades 1-10 (sections A and B for Grades 8-10)
    $specs = [];
    for ($g = 1; $g <= 7; $g++) {
        $specs[] = ["Grade {$g}", 'A'];
    }
    for ($g = 8; $g <= 10; $g++) {
        $specs[] = ["Grade {$g}", 'A'];
        $specs[] = ["Grade {$g}", 'B'];
    }

    $classIds = [];
    $findCls = $pdo->prepare('SELECT id FROM classes WHERE name = :n AND section = :s LIMIT 1');
    $insCls  = $pdo->prepare('INSERT INTO classes (name, section, academic_year_id, class_teacher_id, is_demo) VALUES (:n, :s, :y, :t, 1)');
    foreach ($specs as [$name, $sec]) {
        $findCls->execute([':n' => $name, ':s' => $sec]);
        $cid = $findCls->fetchColumn();
        if (!$cid) {
            $insCls->execute([':n' => $name, ':s' => $sec, ':y' => $yearId, ':t' => $teacherId ?: null]);
            $cid = (int) $pdo->lastInsertId();
        }
        $classIds[] = ['id' => (int) $cid, 'name' => $name, 'section' => $sec];
    }

    // 2. Ensure exactly 5 demo students per class
    $demoPw = password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
    $cntStu = $pdo->prepare('SELECT id FROM students WHERE class_id = :cid AND is_demo = 1 ORDER BY id ASC');
    $findU  = $pdo->prepare('SELECT id FROM users WHERE email = :e LIMIT 1');
    $insU   = $pdo->prepare('INSERT INTO users (name, email, password_hash, role, is_active, is_demo) VALUES (:n, :e, :p, "student", 1, 1)');
    $insS   = $pdo->prepare('INSERT INTO students (user_id, class_id, admission_number, admission_date, admission_type, status, is_demo) VALUES (:u, :c, :a, :d, "new", "active", 1)');

    $allDemoStudents = [];
    foreach ($classIds as $cl) {
        $cntStu->execute([':cid' => $cl['id']]);
        $existingIds = array_map('intval', $cntStu->fetchAll(PDO::FETCH_COLUMN));
        $needed = max(0, 5 - count($existingIds));
        foreach ($existingIds as $eid) {
            $allDemoStudents[] = ['id' => $eid, 'class_id' => $cl['id']];
        }
        for ($i = 1; $i <= $needed; $i++) {
            $idx   = count($existingIds) + $i;
            $tag   = strtolower(str_replace(' ', '', $cl['name']) . $cl['section']) . '_' . $idx;
            $email = "student_{$tag}@demo.caspa";
            $adm   = 'DEMO-' . strtoupper(str_replace(' ', '', $cl['name']) . $cl['section']) . '-' . str_pad((string) $idx, 2, '0', STR_PAD_LEFT);
            $findU->execute([':e' => $email]);
            $uid = $findU->fetchColumn();
            if (!$uid) {
                $insU->execute([':n' => "DEMO Student {$cl['name']} {$cl['section']} #{$idx}", ':e' => $email, ':p' => $demoPw]);
                $uid = (int) $pdo->lastInsertId();
            }
            $insS->execute([':u' => (int) $uid, ':c' => $cl['id'], ':a' => $adm, ':d' => date('Y-m-d', strtotime('-120 days'))]);
            $allDemoStudents[] = ['id' => (int) $pdo->lastInsertId(), 'class_id' => $cl['id']];
        }
    }

    // 3. Labelled DEMO school_calendar (~30 working days ending today)
    $insCal = $pdo->prepare('
        INSERT INTO school_calendar (calendar_date, day_type, label, is_demo, created_by)
        VALUES (:dt, :t, :l, 1, :u)
        ON DUPLICATE KEY UPDATE day_type = day_type
    ');
    $workingDates = [];
    for ($offset = 44; $offset >= 0; $offset--) {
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

    // 4. Demo student_attendance (morning + afternoon)
    $insAtt = $pdo->prepare('
        INSERT INTO student_attendance (student_id, class_id, attendance_date, session, status, marked_by, is_demo)
        VALUES (:sid, :cid, :dt, :sess, :st, :u, 1)
        ON DUPLICATE KEY UPDATE status = status
    ');
    $attRows = 0;
    foreach ($workingDates as $dt) {
        foreach ($allDemoStudents as $stu) {
            foreach (['morning', 'afternoon'] as $sess) {
                $hash = crc32($stu['id'] . '|' . $dt . '|' . $sess) % 100;
                $status = $hash < 84 ? 'present' : ($hash < 94 ? 'absent' : 'leave');
                $insAtt->execute([
                    ':sid' => $stu['id'], ':cid' => $stu['class_id'],
                    ':dt' => $dt, ':sess' => $sess, ':st' => $status, ':u' => $adminId,
                ]);
                $attRows++;
            }
        }
    }

    $pdo->commit();
    echo "=== DEMO Seed v2 Complete (is_demo=1) ===\n";
    echo "Classes ensured : " . count($classIds) . "\n";
    echo "Demo students   : " . count($allDemoStudents) . "\n";
    echo "Working days    : " . count($workingDates) . "\n";
    echo "Attendance rows : {$attRows} (upsert-safe)\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Seed failed: ' . $e->getMessage() . "\n");
    exit(1);
}
