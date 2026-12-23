<?php
/**
 * CASPA School OS – OPTIONAL demo attendance
 * -----------------------------------------------
 * Fills the last 14 weekdays with realistic, varied attendance for DEMO
 * students only so the dashboards, charts and attendance pages have sample data.
 *
 * GUARD: CLI or localhost only.
 * ABORTS if any non-demo students exist (students.is_demo = 0).
 */

declare(strict_types=1);

$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!in_array($remote, ['127.0.0.1', '::1'], true)) {
        http_response_code(403);
        die('403 Forbidden - seed_attendance.php may only run from localhost or the CLI.');
    }
}

define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/includes/db.php';

if (defined('APP_ENV') && strtolower(APP_ENV) === 'production') {
    http_response_code(403);
    die('ABORTED: seed_attendance.php refuses to run when APP_ENV=production.');
}

$pdo = db();

function out(string $msg): void
{
    global $isCli;
    echo $isCli ? $msg . PHP_EOL : '<p style="font-family:monospace;margin:2px 0">' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</p>';
}

// Verify is_demo column exists
$colCheck = $pdo->query("
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'students'
      AND column_name = 'is_demo'
")->fetchColumn();

if ((int) $colCheck === 0) {
    out('ERROR: is_demo columns are missing. Run database/migrate.php first.');
    exit(1);
}

// Safety abort if any non-demo students exist
$nonDemoStudents = (int) $pdo->query('SELECT COUNT(*) FROM students WHERE is_demo = 0')->fetchColumn();
if ($nonDemoStudents > 0) {
    out("ABORTED: Found {$nonDemoStudents} non-demo student record(s). seed_attendance.php will not modify a live database.");
    exit(1);
}

mt_srand(2026); // deterministic demo numbers

// Last 14 weekdays up to and including today
$dates = [];
$day   = new DateTime('today');
while (count($dates) < 14) {
    if ((int) $day->format('N') <= 5) {
        $dates[] = $day->format('Y-m-d');
    }
    $day->modify('-1 day');
}
$dates = array_reverse($dates);

$periods = $pdo->query('
    SELECT cs.id, cs.class_id, cs.teacher_id
    FROM class_subjects cs
    JOIN classes c ON c.id = cs.class_id
    JOIN users   u ON u.id = cs.teacher_id
    WHERE cs.teacher_id IS NOT NULL
      AND c.is_demo = 1
      AND u.is_demo = 1
')->fetchAll();

if (!$periods) {
    out('No demo class+subject assignments with a demo teacher found. Run database/seed.php first.');
    exit(1);
}

$studentsByClass = [];
foreach ($pdo->query('SELECT id, class_id FROM students WHERE class_id IS NOT NULL AND is_demo = 1')->fetchAll() as $s) {
    $studentsByClass[(int) $s['class_id']][] = (int) $s['id'];
}

$ins = $pdo->prepare('
    INSERT INTO attendance (student_id, class_subject_id, date, status, recorded_by)
    VALUES (:sid, :cs, :d, :st, :by)
    ON DUPLICATE KEY UPDATE status = VALUES(status), recorded_by = VALUES(recorded_by)
');

$pdo->beginTransaction();
try {
    $count = 0;
    foreach ($periods as $p) {
        foreach ($studentsByClass[(int) $p['class_id']] ?? [] as $sid) {
            foreach ($dates as $d) {
                $r      = mt_rand(1, 100);
                $status = $r <= 90 ? 'present' : ($r <= 95 ? 'late' : ($r <= 99 ? 'absent' : 'excused'));
                $ins->execute([
                    ':sid' => $sid,
                    ':cs'  => (int) $p['id'],
                    ':d'   => $d,
                    ':st'  => $status,
                    ':by'  => (int) $p['teacher_id'],
                ]);
                $count++;
            }
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    out('ERROR: Failed writing demo attendance — ' . $e->getMessage());
    exit(1);
}

out("Demo attendance written: {$count} rows across " . count($periods) . ' demo class+subject periods and ' . count($dates) . ' weekdays (' . $dates[0] . ' to ' . end($dates) . ').');
out('These rows are fake demo data.');
