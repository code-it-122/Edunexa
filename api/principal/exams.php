<?php
/**
 * CASPA School OS – api/principal/exams.php
 *
 * Principal & Admin Examination Analytics & Management:
 *   - GET : lists exams and performance distribution for selected exam
 *   - POST : create new exam
 */

declare(strict_types=1);

header('Content-Type: application/json');

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/response.php';

session_boot();
require_login();
require_role(['principal', 'admin']);

$user = current_user();
$pdo  = db();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    // 1. All Exams
    $exams = $pdo->query('
        SELECT e.id, e.name, e.term, e.exam_type, e.is_published, e.created_at,
               ay.label AS academic_year,
               COUNT(DISTINCT es.id) AS subject_count
        FROM exams e
        JOIN academic_years ay ON ay.id = e.academic_year_id
        LEFT JOIN exam_subjects es ON es.exam_id = e.id
        GROUP BY e.id
        ORDER BY e.created_at DESC
    ')->fetchAll();

    $examId = isset($_GET['exam_id']) && $_GET['exam_id'] !== '' ? (int) $_GET['exam_id'] : ($exams[0]['id'] ?? 0);

    if (!$examId) {
        json_ok([
            'exams'              => [],
            'selected_exam'      => null,
            'subjects'           => [],
            'summary'            => null,
            'grade_distribution' => [],
            'student_results'    => [],
        ]);
        exit;
    }

    // Selected exam detail
    $stExam = $pdo->prepare('
        SELECT e.id, e.name, e.term, e.exam_type, e.is_published, ay.label AS academic_year
        FROM exams e
        JOIN academic_years ay ON ay.id = e.academic_year_id
        WHERE e.id = :id
        LIMIT 1
    ');
    $stExam->execute([':id' => $examId]);
    $selectedExam = $stExam->fetch();

    // Exam subjects
    $stSubjects = $pdo->prepare('
        SELECT es.id AS exam_subject_id, es.max_marks, es.exam_date,
               s.name AS subject_name, s.code AS subject_code,
               c.name AS class_name, c.section AS class_section
        FROM exam_subjects es
        JOIN class_subjects cs ON cs.id = es.class_subject_id
        JOIN subjects s ON s.id = cs.subject_id
        JOIN classes c ON c.id = cs.class_id
        WHERE es.exam_id = :eid
        ORDER BY es.exam_date ASC, s.name ASC
    ');
    $stSubjects->execute([':eid' => $examId]);
    $subjects = $stSubjects->fetchAll();

    // Student performance aggregation
    $stMarks = $pdo->prepare('
        SELECT em.student_id, u.name AS student_name, s.admission_number,
               c.name AS class_name, c.section AS class_section,
               sub.name AS subject_name, em.marks, es.max_marks
        FROM exam_marks em
        JOIN exam_subjects es ON es.id = em.exam_subject_id
        JOIN class_subjects cs ON cs.id = es.class_subject_id
        JOIN subjects sub ON sub.id = cs.subject_id
        JOIN classes c ON c.id = cs.class_id
        JOIN students s ON s.id = em.student_id
        JOIN users u ON u.id = s.user_id
        WHERE es.exam_id = :eid
        ORDER BY c.name, s.admission_number
    ');
    $stMarks->execute([':eid' => $examId]);
    $rawMarks = $stMarks->fetchAll();

    // Group by student
    $studentsMap = [];
    foreach ($rawMarks as $row) {
        $sid = (int) $row['student_id'];
        if (!isset($studentsMap[$sid])) {
            $studentsMap[$sid] = [
                'student_id'       => $sid,
                'name'             => $row['student_name'],
                'admission_number' => $row['admission_number'],
                'class_name'       => $row['class_name'] . ' ' . $row['class_section'],
                'marks_earned'     => 0.0,
                'max_possible'     => 0.0,
                'subjects'         => [],
            ];
        }
        $m = (float) $row['marks'];
        $max = (float) $row['max_marks'];
        $studentsMap[$sid]['marks_earned'] += $m;
        $studentsMap[$sid]['max_possible'] += $max;
        $studentsMap[$sid]['subjects'][] = [
            'subject' => $row['subject_name'],
            'marks'   => $m,
            'max'     => $max
        ];
    }

    // Grade bands lookup
    $bands = $pdo->query('SELECT min_pct, max_pct, grade_letter FROM grade_bands ORDER BY min_pct DESC')->fetchAll();

    function computeGrade(float $pct, array $bands): string {
        foreach ($bands as $b) {
            if ($pct >= (float)$b['min_pct']) return $b['grade_letter'];
        }
        return 'F';
    }

    $gradeDist = ['A+' => 0, 'A' => 0, 'B+' => 0, 'B' => 0, 'C' => 0, 'D' => 0, 'F' => 0];
    $studentResults = [];
    $percentages = [];

    foreach ($studentsMap as $s) {
        $pct = $s['max_possible'] > 0 ? round(($s['marks_earned'] / $s['max_possible']) * 100, 1) : 0.0;
        $grade = computeGrade($pct, $bands);
        if (isset($gradeDist[$grade])) {
            $gradeDist[$grade]++;
        } else {
            $gradeDist['F']++;
        }
        $percentages[] = $pct;
        $studentResults[] = [
            'student_id'       => $s['student_id'],
            'name'             => $s['name'],
            'admission_number' => $s['admission_number'],
            'class_name'       => $s['class_name'],
            'marks_earned'     => $s['marks_earned'],
            'max_possible'     => $s['max_possible'],
            'percent'          => $pct,
            'grade'            => $grade,
        ];
    }

    $totalStudents = count($studentResults);
    $passedCount = count(array_filter($percentages, fn($p) => $p >= 40.0));
    $summary = [
        'total_students' => $totalStudents,
        'average_pct'    => $totalStudents > 0 ? round(array_sum($percentages) / $totalStudents, 1) : null,
        'highest_pct'    => !empty($percentages) ? max($percentages) : null,
        'lowest_pct'     => !empty($percentages) ? min($percentages) : null,
        'pass_rate'      => $totalStudents > 0 ? round(($passedCount / $totalStudents) * 100, 1) : 0,
    ];

    json_ok([
        'exams'              => $exams,
        'selected_exam'      => $selectedExam,
        'subjects'           => $subjects,
        'summary'            => $summary,
        'grade_distribution' => $gradeDist,
        'student_results'    => $studentResults,
    ]);
    exit;
}

if ($method === 'POST') {
    $rawInput  = file_get_contents('php://input');
    $jsonInput = json_decode($rawInput, true);
    $input     = is_array($jsonInput) ? array_merge($_POST, $jsonInput) : $_POST;

    // A. Submit or Update an Exam Mark
    if (($input['action'] ?? '') === 'update_mark' || isset($input['exam_subject_id'])) {
        $esId    = (int) ($input['exam_subject_id'] ?? 0);
        $sId     = (int) ($input['student_id'] ?? 0);
        $marks   = isset($input['marks']) && $input['marks'] !== '' ? round((float) $input['marks'], 2) : null;
        $remarks = trim((string) ($input['remarks'] ?? ''));

        if ($esId <= 0 || $sId <= 0) {
            json_fail('exam_subject_id and student_id are required.', 422);
            exit;
        }

        $st = $pdo->prepare('
            INSERT INTO exam_marks (exam_subject_id, student_id, marks, remarks, entered_by, entered_at)
            VALUES (?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE marks = VALUES(marks), remarks = VALUES(remarks), entered_by = VALUES(entered_by), entered_at = NOW()
        ');
        $st->execute([$esId, $sId, $marks, $remarks ?: null, $user['id']]);

        json_ok([
            'exam_subject_id' => $esId,
            'student_id'      => $sId,
            'marks'           => $marks,
            'updated'         => true,
        ]);
        exit;
    }

    // B. Create New Exam
    $name = trim((string) ($input['name'] ?? ''));
    $term = trim((string) ($input['term'] ?? 'Term 1'));
    $type = (string) ($input['exam_type'] ?? 'midterm');
    $ayId = (int) ($input['academic_year_id'] ?? 1);

    if ($name === '') {
        json_fail('Exam name is required.', 422);
        exit;
    }

    $ins = $pdo->prepare('INSERT INTO exams (academic_year_id, name, term, exam_type, is_published, created_by) VALUES (?, ?, ?, ?, 1, ?)');
    $ins->execute([$ayId, $name, $term, $type, $user['id']]);

    json_ok(['id' => (int) $pdo->lastInsertId(), 'name' => $name]);
    exit;
}

json_fail('Method not allowed.', 405);
