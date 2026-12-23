<?php
declare(strict_types=1);

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/response.php';

session_boot();
require_login();
require_role('teacher');

$user = current_user();
$uid  = (int)$user['id'];
$pdo  = db();

if (!function_exists('teacher_read_body')) {
    function teacher_read_body(): array
    {
        $raw = file_get_contents('php://input');
        if (is_string($raw) && $raw !== '' && in_array(ltrim($raw)[0], ['{', '['], true)) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return $_POST;
    }
}

/** Returns the assignment only if it belongs to a class_subject taught by this teacher. */
function teacher_owned_assignment(PDO $pdo, int $assignmentId, int $uid): ?array
{
    $st = $pdo->prepare(
        'SELECT a.id, a.title, a.due_date, a.max_marks,
                cs.id AS class_subject_id, cs.class_id,
                c.name AS class_name, c.section,
                s.name AS subject_name
           FROM assignments a
           JOIN class_subjects cs ON cs.id = a.class_subject_id
           JOIN classes c         ON c.id  = cs.class_id
           JOIN subjects s        ON s.id  = cs.subject_id
          WHERE a.id = :aid AND cs.teacher_id = :uid
          LIMIT 1'
    );
    $st->execute([':aid' => $assignmentId, ':uid' => $uid]);
    $row = $st->fetch();
    return $row ?: null;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET') {
        $assignmentId = isset($_GET['assignment_id']) ? (int)$_GET['assignment_id'] : 0;

        // List mode: all assignments this teacher can enter marks for.
        if ($assignmentId <= 0) {
            $st = $pdo->prepare(
                'SELECT a.id, a.title, a.due_date, a.max_marks,
                        c.name AS class_name, c.section, s.name AS subject_name,
                        (SELECT COUNT(*) FROM students st WHERE st.class_id = cs.class_id) AS total_students,
                        (SELECT COUNT(*) FROM grades g WHERE g.assignment_id = a.id)      AS graded_count
                   FROM assignments a
                   JOIN class_subjects cs ON cs.id = a.class_subject_id
                   JOIN classes c         ON c.id  = cs.class_id
                   JOIN subjects s        ON s.id  = cs.subject_id
                  WHERE cs.teacher_id = :uid
                  ORDER BY a.due_date DESC, a.id DESC'
            );
            $st->execute([':uid' => $uid]);
            $rows = $st->fetchAll();
            foreach ($rows as &$r) {
                $r['id']             = (int)$r['id'];
                $r['max_marks']      = (float)$r['max_marks'];
                $r['total_students'] = (int)$r['total_students'];
                $r['graded_count']   = (int)$r['graded_count'];
            }
            unset($r);
            json_ok(['assignments' => $rows]);
            exit;
        }

        // Detail mode: roster plus existing marks.
        $assignment = teacher_owned_assignment($pdo, $assignmentId, $uid);
        if ($assignment === null) {
            json_fail('Assignment not found or not assigned to you.', 403);
            exit;
        }

        $st = $pdo->prepare(
            'SELECT s.id AS student_id, s.admission_number, u.name,
                    g.marks, g.feedback, g.graded_at
               FROM students s
               JOIN users u ON u.id = s.user_id
          LEFT JOIN grades g ON g.student_id = s.id AND g.assignment_id = :aid
              WHERE s.class_id = :cid
              ORDER BY u.name ASC'
        );
        $st->execute([':aid' => $assignmentId, ':cid' => (int)$assignment['class_id']]);
        $students = $st->fetchAll();

        $max   = (float)$assignment['max_marks'];
        $vals  = [];
        foreach ($students as &$stu) {
            $stu['student_id'] = (int)$stu['student_id'];
            if ($stu['marks'] !== null) {
                $stu['marks'] = (float)$stu['marks'];
                $vals[] = $stu['marks'];
            }
        }
        unset($stu);

        $summary = [
            'total'   => count($students),
            'graded'  => count($vals),
            'average' => $vals ? round(array_sum($vals) / count($vals), 2) : null,
            'highest' => $vals ? max($vals) : null,
            'lowest'  => $vals ? min($vals) : null,
            'average_percent' => ($vals && $max > 0) ? round((array_sum($vals) / count($vals)) / $max * 100, 1) : null,
        ];

        $assignment['id']              = (int)$assignment['id'];
        $assignment['class_subject_id'] = (int)$assignment['class_subject_id'];
        $assignment['max_marks']       = $max;
        unset($assignment['class_id']);

        json_ok(['assignment' => $assignment, 'students' => $students, 'summary' => $summary]);
        exit;
    }

    if ($method === 'POST') {
        $body         = teacher_read_body();
        $assignmentId = (int)($body['assignment_id'] ?? 0);
        $records      = $body['records'] ?? null;

        if ($assignmentId <= 0 || !is_array($records) || count($records) === 0) {
            json_fail('assignment_id and a non-empty records list are required.', 422);
            exit;
        }
        if (count($records) > 500) {
            json_fail('Too many records in one request.', 422);
            exit;
        }

        $assignment = teacher_owned_assignment($pdo, $assignmentId, $uid);
        if ($assignment === null) {
            json_fail('Assignment not found or not assigned to you.', 403);
            exit;
        }
        $max = (float)$assignment['max_marks'];

        // Authoritative roster for this class; client-supplied student_ids are checked against it.
        $st = $pdo->prepare('SELECT id FROM students WHERE class_id = :cid');
        $st->execute([':cid' => (int)$assignment['class_id']]);
        $roster = array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));

        $toSave   = [];
        $toDelete = [];
        $seen     = [];

        foreach ($records as $i => $rec) {
            if (!is_array($rec)) {
                json_fail('Invalid record at position ' . ($i + 1) . '.', 422);
                exit;
            }
            $sid = (int)($rec['student_id'] ?? 0);
            if ($sid <= 0 || !isset($roster[$sid])) {
                json_fail('Student ' . $sid . ' does not belong to this class.', 403);
                exit;
            }
            if (isset($seen[$sid])) {
                json_fail('Duplicate student in request.', 422);
                exit;
            }
            $seen[$sid] = true;

            $rawMarks = $rec['marks'] ?? null;
            if ($rawMarks === null || (is_string($rawMarks) && trim($rawMarks) === '')) {
                $toDelete[] = $sid;   // blank marks clears the grade
                continue;
            }
            if (!is_numeric($rawMarks)) {
                json_fail('Marks must be a number (student ' . $sid . ').', 422);
                exit;
            }
            $marks = round((float)$rawMarks, 2);
            if ($marks < 0 || $marks > $max) {
                json_fail('Marks must be between 0 and ' . rtrim(rtrim(number_format($max, 2, '.', ''), '0'), '.') . '.', 422);
                exit;
            }
            $feedback = trim((string)($rec['feedback'] ?? ''));
            if (mb_strlen($feedback) > 1000) {
                $feedback = mb_substr($feedback, 0, 1000);
            }
            $toSave[] = ['sid' => $sid, 'marks' => $marks, 'feedback' => $feedback !== '' ? $feedback : null];
        }

        $pdo->beginTransaction();
        try {
            $up = $pdo->prepare(
                'INSERT INTO grades (assignment_id, student_id, marks, feedback, graded_by, graded_at)
                 VALUES (:aid, :sid, :marks, :fb, :uid, NOW())
                 ON DUPLICATE KEY UPDATE marks = VALUES(marks), feedback = VALUES(feedback),
                                         graded_by = VALUES(graded_by), graded_at = NOW()'
            );
            foreach ($toSave as $r) {
                $up->execute([
                    ':aid' => $assignmentId, ':sid' => $r['sid'],
                    ':marks' => $r['marks'], ':fb' => $r['feedback'], ':uid' => $uid,
                ]);
            }
            $del = $pdo->prepare('DELETE FROM grades WHERE assignment_id = :aid AND student_id = :sid');
            foreach ($toDelete as $sid) {
                $del->execute([':aid' => $assignmentId, ':sid' => $sid]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        json_ok(['saved' => count($toSave), 'cleared' => count($toDelete)]);
        exit;
    }

    json_fail('Method not allowed.', 405);
    exit;
} catch (Throwable $e) {
    error_log('[teacher/marks] ' . $e->getMessage());
    json_fail('Could not process marks request.', 500);
    exit;
}