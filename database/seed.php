<?php
/**
 * CASPA School OS – Demo seed data  (v3)
 * -----------------------------------------------
 * Safe to run multiple times ONLY when no non-demo students exist:
 * aborts immediately if any row in students has is_demo = 0.
 * Deletes ONLY is_demo = 1 rows (never unscoped parent_student/class_subjects).
 *
 * GUARD: only runs from CLI or localhost (127.0.0.1 / ::1).
 *
 * CLI:     php database/seed.php
 * Browser: http://localhost/Edunexa/database/seed.php
 *
 * All data is fictional and labelled [DEMO].
 * All passwords: demo123
 */

declare(strict_types=1);

// ── Access guard ─────────────────────────────────────────────────────────────
$isCli = PHP_SAPI === 'cli';

if (!$isCli) {
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!in_array($remote, ['127.0.0.1', '::1'], true)) {
        http_response_code(403);
        die('403 Forbidden – seed.php may only run from localhost or the CLI.');
    }
}

// ── Bootstrap ─────────────────────────────────────────────────────────────────
define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/includes/db.php';

if (defined('APP_ENV') && strtolower(APP_ENV) === 'production') {
    http_response_code(403);
    die('ABORTED: seed.php refuses to run when APP_ENV=production.');
}

$pdo = db();

// Helper: print a line
function out(string $msg): void
{
    global $isCli;
    echo $isCli ? $msg . PHP_EOL : '<p style="font-family:monospace;margin:2px 0">' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</p>';
}

function seed_table_exists(PDO $pdo, string $table): bool
{
    $st = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t LIMIT 1');
    $st->execute([':t' => $table]);
    return (bool) $st->fetchColumn();
}

function seed_column_exists(PDO $pdo, string $table, string $column): bool
{
    $st = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c LIMIT 1');
    $st->execute([':t' => $table, ':c' => $column]);
    return (bool) $st->fetchColumn();
}

out('=== CASPA School OS — Seeder v3 ===');

if (!seed_column_exists($pdo, 'students', 'is_demo')
    || !seed_column_exists($pdo, 'users', 'is_demo')
    || !seed_column_exists($pdo, 'classes', 'is_demo')) {
    out('ERROR: is_demo columns are missing. Run database/migrate.php first.');
    exit(1);
}

// ── Safety Abort Guard: never delete or re-seed if real students exist ───────
$nonDemoStudents = (int) $pdo->query('SELECT COUNT(*) FROM students WHERE is_demo = 0')->fetchColumn();
if ($nonDemoStudents > 0) {
    out("ABORTED: Found {$nonDemoStudents} non-demo student record(s). Seeder will not modify a live database.");
    exit(1);
}

out('Clearing previous demo data (is_demo = 1 rows only)…');

$hasEduHist   = seed_table_exists($pdo, 'student_education_history');
$hasClassHist = seed_table_exists($pdo, 'student_class_history');
$hasStaffProf = seed_table_exists($pdo, 'staff_profiles');
$hasStaffQual = seed_table_exists($pdo, 'staff_qualifications');
$hasStaffWork = seed_table_exists($pdo, 'staff_work_history');

$pdo->beginTransaction();

try {
    // ── Wipe demo rows ONLY (scoped strictly to is_demo = 1) ─────────────────
    $pdo->exec('DELETE FROM grades WHERE student_id IN (SELECT id FROM students WHERE is_demo = 1)');
    $pdo->exec('DELETE FROM attendance WHERE student_id IN (SELECT id FROM students WHERE is_demo = 1)');

    if ($hasEduHist) {
        $pdo->exec('DELETE FROM student_education_history WHERE student_id IN (SELECT id FROM students WHERE is_demo = 1)');
    }
    if ($hasClassHist) {
        $pdo->exec('DELETE FROM student_class_history WHERE student_id IN (SELECT id FROM students WHERE is_demo = 1)');
    }

    $pdo->exec('
        DELETE ps FROM parent_student ps
        LEFT JOIN students s ON s.id = ps.student_id
        LEFT JOIN parents  p ON p.id = ps.parent_id
        LEFT JOIN users    u ON u.id = p.user_id
        WHERE s.is_demo = 1 OR u.is_demo = 1
    ');

    $pdo->exec('DELETE FROM parents WHERE user_id IN (SELECT id FROM users WHERE is_demo = 1)');
    $pdo->exec('DELETE FROM students WHERE is_demo = 1');

    $pdo->exec('
        DELETE cs FROM class_subjects cs
        JOIN classes c ON c.id = cs.class_id
        WHERE c.is_demo = 1
    ');

    $pdo->exec('DELETE FROM assignments WHERE created_by IN (SELECT id FROM users WHERE is_demo = 1)');
    $pdo->exec('DELETE FROM announcements WHERE created_by IN (SELECT id FROM users WHERE is_demo = 1)');

    if ($hasStaffQual) {
        $pdo->exec('DELETE FROM staff_qualifications WHERE staff_id IN (SELECT id FROM staff_profiles WHERE is_demo = 1)');
    }
    if ($hasStaffWork) {
        $pdo->exec('DELETE FROM staff_work_history WHERE staff_id IN (SELECT id FROM staff_profiles WHERE is_demo = 1)');
    }
    if ($hasStaffProf) {
        $pdo->exec('DELETE FROM staff_profiles WHERE is_demo = 1');
    }

    $pdo->exec('DELETE FROM classes WHERE is_demo = 1');
    $pdo->exec("DELETE FROM academic_years WHERE label = '2025-2026' AND id NOT IN (SELECT academic_year_id FROM classes)");
    $pdo->exec("DELETE FROM subjects WHERE code LIKE 'DEMO-%' AND id NOT IN (SELECT subject_id FROM class_subjects)");
    $pdo->exec('DELETE FROM users WHERE is_demo = 1');

    out('Done clearing demo rows.');

    // ── Password ─────────────────────────────────────────────────────────────
    $hash = password_hash('demo123', PASSWORD_BCRYPT);

    // ── Helper: insert a demo user, return id ────────────────────────────────
    $stUserIns = $pdo->prepare('INSERT INTO users (name, email, password_hash, role, is_active, is_demo) VALUES (:n, :e, :h, :r, 1, 1)');
    $insertDemoUser = static function (string $name, string $email, string $role) use ($pdo, $stUserIns, $hash): int {
        $stUserIns->execute([':n' => $name, ':e' => $email, ':h' => $hash, ':r' => $role]);
        return (int) $pdo->lastInsertId();
    };

    // ── 1. Staff ─────────────────────────────────────────────────────────────
    $principalId = $insertDemoUser('Dr. Priya Nair',   'principal@demo.caspa', 'principal');
    $adminId     = $insertDemoUser('Ravi Menon',       'admin@demo.caspa',     'admin');
    $t1Id        = $insertDemoUser('Ms. Ananya Sharma','teacher1@demo.caspa',  'teacher');
    $t2Id        = $insertDemoUser('Mr. Kiran Bose',   'teacher2@demo.caspa',  'teacher');
    $t3Id        = $insertDemoUser('Ms. Divya Pillai', 'teacher3@demo.caspa',  'teacher');
    out('Users inserted: 1 principal, 1 admin, 3 teachers (is_demo = 1)');

    if ($hasStaffProf) {
        $stStaff = $pdo->prepare('
            INSERT INTO staff_profiles (user_id, employee_id, joining_date, status, needs_review, is_demo)
            VALUES (:uid, :emp, CURDATE(), "active", 1, 1)
        ');
        foreach ([$principalId, $adminId, $t1Id, $t2Id, $t3Id] as $uid) {
            $stStaff->execute([
                ':uid' => $uid,
                ':emp' => 'EMP-' . str_pad((string) $uid, 4, '0', STR_PAD_LEFT),
            ]);
        }
    }

    // ── 2. Academic year ─────────────────────────────────────────────────────
    $stAy = $pdo->prepare("SELECT id FROM academic_years WHERE label = '2025-2026' LIMIT 1");
    $stAy->execute();
    $ayId = (int) ($stAy->fetchColumn() ?: 0);
    if ($ayId === 0) {
        $pdo->exec("INSERT INTO academic_years (label, is_current, starts_on, ends_on) VALUES ('2025-2026', 1, '2025-06-01', '2026-03-31')");
        $ayId = (int) $pdo->lastInsertId();
    }
    out("Academic year 2025-2026 → id={$ayId}");

    // ── 3. Classes ───────────────────────────────────────────────────────────
    $stCls = $pdo->prepare("INSERT INTO classes (academic_year_id, name, section, class_teacher_id, is_demo) VALUES (:ay, :n, :s, :t, 1)");
    $stCls->execute([':ay' => $ayId, ':n' => 'Grade 8', ':s' => 'A', ':t' => $t1Id]);
    $class8A = (int) $pdo->lastInsertId();

    $stCls->execute([':ay' => $ayId, ':n' => 'Grade 9', ':s' => 'A', ':t' => $t2Id]);
    $class9A = (int) $pdo->lastInsertId();
    out("Classes: Grade 8-A (id={$class8A}), Grade 9-A (id={$class9A})");

    // ── 4. Subjects ──────────────────────────────────────────────────────────
    $subjectDefs = [
        ['Mathematics',      'DEMO-MATH'],
        ['English Language', 'DEMO-ENG'],
        ['Science',          'DEMO-SCI'],
        ['Social Studies',   'DEMO-SOC'],
        ['Computer Science', 'DEMO-CS'],
    ];
    $subjectIds = [];
    $stSub = $pdo->prepare("
        INSERT INTO subjects (name, code) VALUES (:n, :c)
        ON DUPLICATE KEY UPDATE name = VALUES(name)
    ");
    $stSubLookup = $pdo->prepare('SELECT id FROM subjects WHERE code = :c LIMIT 1');
    foreach ($subjectDefs as [$name, $code]) {
        $stSub->execute([':n' => $name, ':c' => $code]);
        $stSubLookup->execute([':c' => $code]);
        $subjectIds[$code] = (int) $stSubLookup->fetchColumn();
    }
    out('Subjects inserted: ' . implode(', ', array_column($subjectDefs, 1)));

    // ── 5. class_subjects ────────────────────────────────────────────────────
    $csAssignments = [
        [$class8A, 'DEMO-MATH', $t1Id],
        [$class8A, 'DEMO-ENG',  $t1Id],
        [$class8A, 'DEMO-SCI',  $t1Id],
        [$class8A, 'DEMO-SOC',  $t3Id],
        [$class8A, 'DEMO-CS',   null],
        [$class9A, 'DEMO-MATH', $t2Id],
        [$class9A, 'DEMO-SCI',  $t2Id],
        [$class9A, 'DEMO-CS',   $t2Id],
        [$class9A, 'DEMO-ENG',  $t1Id],
        [$class9A, 'DEMO-SOC',  null],
    ];
    $stCS = $pdo->prepare('INSERT INTO class_subjects (class_id, subject_id, teacher_id) VALUES (:c, :s, :t)');
    foreach ($csAssignments as [$cid, $scode, $tid]) {
        $stCS->execute([':c' => $cid, ':s' => $subjectIds[$scode], ':t' => $tid]);
    }
    out('class_subjects inserted: ' . count($csAssignments) . ' rows');

    // ── 6. Student login accounts (2) ────────────────────────────────────────
    $stu1UserId = $insertDemoUser('Aarav Mehta',  'student1@demo.caspa', 'student');
    $stu2UserId = $insertDemoUser('Sanya Kapoor', 'student2@demo.caspa', 'student');

    // ── 7. Parent login accounts (2) ─────────────────────────────────────────
    $par1UserId = $insertDemoUser('Raj Mehta',     'parent1@demo.caspa', 'parent');
    $par2UserId = $insertDemoUser('Sunita Kapoor', 'parent2@demo.caspa', 'parent');

    // ── 8. 20 demo students ──────────────────────────────────────────────────
    $studentNames8A = [
        ['Aarav Mehta',   $stu1UserId],
        ['Arjun Singh',   null],
        ['Pooja Desai',   null],
        ['Rohan Verma',   null],
        ['Meera Iyer',    null],
        ['Siddharth Rao', null],
        ['Ananya Gupta',  null],
        ['Kabir Joshi',   null],
        ['Priya Kumar',   null],
        ['Riya Shah',     null],
    ];
    $studentNames9A = [
        ['Sanya Kapoor',  $stu2UserId],
        ['Dev Malhotra',  null],
        ['Tanya Bose',    null],
        ['Ishaan Nair',   null],
        ['Kavya Pillai',  null],
        ['Aditya Sharma', null],
        ['Nisha Patel',   null],
        ['Vikram Menon',  null],
        ['Lavanya Das',   null],
        ['Rahul Tiwari',  null],
    ];

    $stStuProf = $pdo->prepare('INSERT INTO students (user_id, class_id, admission_number, gender, is_demo) VALUES (:u, :c, :a, :g, 1)');
    $stSch     = $hasClassHist
        ? $pdo->prepare("INSERT INTO student_class_history (student_id, class_id, academic_year_id, event, effective_on, notes) VALUES (:sid, :cid, :ay, 'admission', CURDATE(), 'Demo seed admission')")
        : null;

    $studentProfileIds = [];
    $admCounter        = 1;

    $seedGroup = static function (array $names, int $classId) use (
        $pdo, $ayId, $insertDemoUser, $stStuProf, $stSch, &$studentProfileIds, &$admCounter
    ): void {
        $genders = ['male', 'female', 'male', 'male', 'female', 'male', 'female', 'male', 'female', 'female'];
        $i = 0;
        foreach ($names as [$name, $existingUserId]) {
            $gender = $genders[$i % count($genders)];
            $admNo  = 'DEMO-' . str_pad((string) $admCounter, 4, '0', STR_PAD_LEFT);
            $admCounter++;

            if ($existingUserId !== null) {
                $userId = $existingUserId;
            } else {
                $demoEmail = 'stu_' . strtolower(str_replace(' ', '_', $name)) . '@demo.caspa';
                $userId    = $insertDemoUser($name, $demoEmail, 'student');
            }
            $stStuProf->execute([':u' => $userId, ':c' => $classId, ':a' => $admNo, ':g' => $gender]);
            $sid = (int) $pdo->lastInsertId();
            $studentProfileIds[$userId] = $sid;

            if ($stSch !== null) {
                $stSch->execute([':sid' => $sid, ':cid' => $classId, ':ay' => $ayId]);
            }
            $i++;
        }
    };

    $seedGroup($studentNames8A, $class8A);
    $seedGroup($studentNames9A, $class9A);
    out('20 demo students inserted (DEMO-0001 … DEMO-0020)');

    // ── 9. Parent profiles + parent_student links ────────────────────────────
    $pdo->prepare("INSERT INTO parents (user_id, phone, occupation) VALUES (:u, '+91-9800000001', 'Engineer')")
        ->execute([':u' => $par1UserId]);
    $par1ProfId = (int) $pdo->lastInsertId();

    $pdo->prepare("INSERT INTO parents (user_id, phone, occupation) VALUES (:u, '+91-9800000002', 'Doctor')")
        ->execute([':u' => $par2UserId]);
    $par2ProfId = (int) $pdo->lastInsertId();

    $pdo->prepare("INSERT INTO parent_student (parent_id, student_id, relation) VALUES (:p, :s, 'father')")
        ->execute([':p' => $par1ProfId, ':s' => $studentProfileIds[$stu1UserId]]);
    $pdo->prepare("INSERT INTO parent_student (parent_id, student_id, relation) VALUES (:p, :s, 'mother')")
        ->execute([':p' => $par2ProfId, ':s' => $studentProfileIds[$stu2UserId]]);
    out('Parent profiles + parent_student links inserted');

    // ── 10. Announcements (3) ────────────────────────────────────────────────
    $stAnn = $pdo->prepare('
        INSERT INTO announcements (title, body, audience, created_by, published_at)
        VALUES (:t, :b, :a, :c, NOW())
    ');
    $stAnn->execute([
        ':t' => '[DEMO] Welcome to CASPA School OS 2025-2026',
        ':b' => 'The academic year 2025-2026 has begun. All students and parents please check the timetable.',
        ':a' => 'principal,admin,teacher,student,parent',
        ':c' => $principalId,
    ]);
    $stAnn->execute([
        ':t' => '[DEMO] PTM Scheduled – 25 October 2025',
        ':b' => 'Parent-Teacher Meetings will be held on 25 October 2025 between 10 AM and 1 PM. Parents must bring ID.',
        ':a' => 'student,parent',
        ':c' => $adminId,
    ]);
    $stAnn->execute([
        ':t' => '[DEMO] Mid-Term Examination Timetable',
        ':b' => 'Mid-term exams start 5 November 2025. Mathematics on Day 1, Science on Day 2, English on Day 3.',
        ':a' => 'teacher,student,parent',
        ':c' => $principalId,
    ]);
    out('3 announcements inserted');

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    out('ERROR: Seeding failed — ' . $e->getMessage());
    exit(1);
}

out('');
out('=== Seeding complete ===');
out('Demo login accounts (all passwords: demo123)');
