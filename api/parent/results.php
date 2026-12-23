<?php
/**
 * CASPA School OS – api/parent/results.php
 *
 * GET [?student_id=]   parent only.
 *
 * Marks and teacher feedback for ONE linked child (from the `grades` table,
 * joined to assignments / class_subjects / subjects).
 *   - A student_id that is not linked to the logged-in parent → 403.
 *   - No student_id → the child last selected in the session, else the first child.
 *
 * Returns:
 *   children, selected
 *   summary     { graded_count, total_marks, total_max, percent|null, awaiting_count }
 *   by_subject  [{ subject_name, graded_count, total_marks, total_max, percent|null }]
 *   records     [{ id, title, subject_name, due_date, marks, max_marks, percent|null,
 *                  feedback, graded_at, graded_by_name }]
 *
 * percent = sum(marks) / sum(max_marks) * 100 (marks-weighted). No pass/fail
 * bands or letter grades are invented: the schema has no grading scale.
 * Only rows with marks or feedback are shown; ungraded work is only counted
 * (awaiting_count = past-due assignments for the child's class with no marks yet).
 */

declare(strict_types=1);

header('Content-Type: application/json');

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/parent_scope.php';

$user = parent_require();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_fail('Method not allowed.', 405);
}

$pdo = db();

[$children, $selected] = parent_resolve_child($user, parent_requested_child_id());

if ($selected === null) {
    json_ok([
        'children'   => [],
        'selected'   => null,
        'summary'    => null,
        'by_subject' => [],
        'records'    => [],
    ]);
}

$sid = (int) $selected['id'];

// ── Graded work for this child only ──────────────────────────────────────────
$st = $pdo->prepare('
    SELECT g.id, g.marks, g.feedback, g.graded_at,
           a.title, a.due_date, a.max_marks,
           sub.id AS subject_id, sub.name AS subject_name,
           gu.name AS graded_by_name
    FROM   grades g
    JOIN   assignments    a   ON a.id   = g.assignment_id
    JOIN   class_subjects cs  ON cs.id  = a.class_subject_id
    JOIN   subjects       sub ON sub.id = cs.subject_id
    JOIN   users          gu  ON gu.id  = g.graded_by
    WHERE  g.student_id = :sid
      AND  (g.marks IS NOT NULL OR (g.feedback IS NOT NULL AND g.feedback <> \'\'))
    ORDER  BY g.graded_at DESC, g.id DESC
');
$st->execute([':sid' => $sid]);

$records   = [];
$subjects  = [];   // subject_id => running totals
$allMarks  = 0.0;
$allMax    = 0.0;
$gradedCnt = 0;

foreach ($st->fetchAll() as $r) {
    $max   = (float) $r['max_marks'];
    $marks = $r['marks'] !== null ? (float) $r['marks'] : null;

    $records[] = [
        'id'             => (int) $r['id'],
        'title'          => (string) $r['title'],
        'subject_name'   => (string) $r['subject_name'],
        'due_date'       => (string) $r['due_date'],
        'marks'          => $marks,
        'max_marks'      => $max,
        'percent'        => ($marks !== null && $max > 0) ? round($marks / $max * 100, 1) : null,
        'feedback'       => ($r['feedback'] !== null && $r['feedback'] !== '') ? (string) $r['feedback'] : null,
        'graded_at'      => (string) $r['graded_at'],
        'graded_by_name' => (string) $r['graded_by_name'],
    ];

    if ($marks === null || $max <= 0) {
        continue;   // feedback-only row: shown, but not part of the marks totals
    }

    $subId = (int) $r['subject_id'];
    if (!isset($subjects[$subId])) {
        $subjects[$subId] = [
            'subject_name' => (string) $r['subject_name'],
            'graded_count' => 0,
            'total_marks'  => 0.0,
            'total_max'    => 0.0,
        ];
    }
    $subjects[$subId]['graded_count']++;
    $subjects[$subId]['total_marks'] += $marks;
    $subjects[$subId]['total_max']   += $max;

    $gradedCnt++;
    $allMarks += $marks;
    $allMax   += $max;
}

$bySubject = [];
foreach ($subjects as $s) {
    $bySubject[] = [
        'subject_name' => $s['subject_name'],
        'graded_count' => $s['graded_count'],
        'total_marks'  => round($s['total_marks'], 2),
        'total_max'    => round($s['total_max'], 2),
        'percent'      => $s['total_max'] > 0 ? round($s['total_marks'] / $s['total_max'] * 100, 1) : null,
    ];
}
usort($bySubject, static fn(array $a, array $b): int => strcasecmp($a['subject_name'], $b['subject_name']));

// ── Past-due work with no marks yet ──────────────────────────────────────────
$awaiting = 0;
if ($selected['class_id'] !== null) {
    $st = $pdo->prepare('
        SELECT COUNT(*)
        FROM   assignments a
        JOIN   class_subjects cs ON cs.id = a.class_subject_id
        LEFT JOIN grades g ON g.assignment_id = a.id AND g.student_id = :sid
        WHERE  cs.class_id = :cid
          AND  a.due_date < :today
          AND  (g.id IS NULL OR g.marks IS NULL)
    ');
    $st->execute([
        ':sid'   => $sid,
        ':cid'   => (int) $selected['class_id'],
        ':today' => date('Y-m-d'),
    ]);
    $awaiting = (int) $st->fetchColumn();
}

json_ok([
    'children' => array_map(static fn(array $c): array => [
        'id'         => $c['id'],
        'name'       => $c['name'],
        'class_name' => $c['class_name'],
    ], $children),
    'selected' => [
        'id'               => $sid,
        'name'             => $selected['name'],
        'admission_number' => $selected['admission_number'],
        'class_name'       => $selected['class_name'],
    ],
    'summary' => [
        'graded_count'   => $gradedCnt,
        'total_marks'    => round($allMarks, 2),
        'total_max'      => round($allMax, 2),
        'percent'        => $allMax > 0 ? round($allMarks / $allMax * 100, 1) : null,
        'awaiting_count' => $awaiting,
    ],
    'by_subject' => $bySubject,
    'records'    => $records,
]);