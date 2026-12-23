<?php
/**
 * CASPA School OS – api/my_grades.php
 *
 * GET  /api/my_grades.php
 *
 * Returns grades grouped by subject for the authenticated student.
 * Students can only see their own grades.
 *
 * Response data shape:
 * {
 *   student_id: int,
 *   class_name: string,
 *   subjects: [
 *     {
 *       subject_id, subject_name, subject_code,
 *       total_assignments: int,
 *       graded_count: int,
 *       total_marks_earned: float,
 *       total_marks_possible: float,
 *       average_percent: float|null,
 *       grades: [
 *         { assignment_id, title, due_date, max_marks,
 *           marks_earned, feedback, graded_at }
 *       ]
 *     }
 *   ]
 * }
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__));

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/response.php';

ob_start();

try {
    session_boot();
    require_role('student');

    $user = current_user();
    $pdo  = db();
    $uid  = (int) $user['id'];

    // Resolve student row
    $stStudent = $pdo->prepare("
        SELECT s.id AS student_id, s.class_id,
               c.name AS class_name, c.section
        FROM   students s
        JOIN   classes c ON c.id = s.class_id
        WHERE  s.user_id = :uid
        LIMIT  1
    ");
    $stStudent->execute([':uid' => $uid]);
    $studentRow = $stStudent->fetch();

    if (!$studentRow) {
        ob_end_clean();
        json_fail('Student record not found.', 404);
    }

    $studentId = (int) $studentRow['student_id'];
    $classId   = (int) $studentRow['class_id'];

    // Fetch all assignments for this class, with grade data (LEFT JOIN – ungraded also appears)
    $stGrades = $pdo->prepare("
        SELECT
            sub.id            AS subject_id,
            sub.name          AS subject_name,
            sub.code          AS subject_code,
            a.id              AS assignment_id,
            a.title           AS assignment_title,
            a.due_date,
            a.max_marks,
            g.marks           AS marks_earned,
            g.feedback,
            g.graded_at
        FROM   class_subjects cs
        JOIN   subjects sub   ON sub.id = cs.subject_id
        JOIN   assignments a  ON a.class_subject_id = cs.id
        LEFT JOIN grades g    ON g.assignment_id = a.id AND g.student_id = :sid
        WHERE  cs.class_id = :cid
        ORDER  BY sub.name ASC, a.due_date ASC
    ");
    $stGrades->execute([':sid' => $studentId, ':cid' => $classId]);
    $rows = $stGrades->fetchAll();

    // Group by subject
    $subjectMap = [];
    foreach ($rows as $row) {
        $sid = (int) $row['subject_id'];
        if (!isset($subjectMap[$sid])) {
            $subjectMap[$sid] = [
                'subject_id'            => $sid,
                'subject_name'          => $row['subject_name'],
                'subject_code'          => $row['subject_code'],
                'total_assignments'     => 0,
                'graded_count'          => 0,
                'total_marks_earned'    => 0.0,
                'total_marks_possible'  => 0.0,
                'average_percent'       => null,
                'grades'                => [],
            ];
        }

        $subjectMap[$sid]['total_assignments']++;
        $subjectMap[$sid]['total_marks_possible'] += (float) $row['max_marks'];

        $gradeEntry = [
            'assignment_id' => (int) $row['assignment_id'],
            'title'         => $row['assignment_title'],
            'due_date'      => $row['due_date'],
            'max_marks'     => (float) $row['max_marks'],
            'marks_earned'  => $row['marks_earned'] !== null ? (float) $row['marks_earned'] : null,
            'feedback'      => $row['feedback'],
            'graded_at'     => $row['graded_at'],
        ];

        if ($row['marks_earned'] !== null) {
            $subjectMap[$sid]['graded_count']++;
            $subjectMap[$sid]['total_marks_earned'] += (float) $row['marks_earned'];
        }

        $subjectMap[$sid]['grades'][] = $gradeEntry;
    }

    // Compute average_percent per subject
    foreach ($subjectMap as &$s) {
        if ($s['graded_count'] > 0 && $s['total_marks_possible'] > 0) {
            // Average only over graded assignments
            $gradedPossible = 0.0;
            foreach ($s['grades'] as $g) {
                if ($g['marks_earned'] !== null) {
                    $gradedPossible += $g['max_marks'];
                }
            }
            $s['average_percent'] = $gradedPossible > 0
                ? round(($s['total_marks_earned'] / $gradedPossible) * 100, 1)
                : null;
        }
    }
    unset($s);

    ob_end_clean();
    json_ok([
        'student_id' => $studentId,
        'class_name' => $studentRow['class_name'] . ' – ' . $studentRow['section'],
        'subjects'   => array_values($subjectMap),
    ]);

} catch (\Throwable $e) {
    ob_end_clean();
    error_log('[my_grades] ' . $e->getMessage());
    json_fail('Could not load grades. Please try again.', 500);
}