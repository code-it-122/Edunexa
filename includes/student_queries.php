<?php
/**
 * CASPA School OS – includes/student_queries.php
 *
 * Shared student profile queries used by BOTH api/student.php and
 * pages/shared/student_profile.php so there is a single source of truth.
 */

declare(strict_types=1);

/**
 * Fetch the core student record joined with user, class, academic year, and class teacher.
 *
 * @return array<string, mixed>|null
 */
function fetch_student_base(PDO $pdo, int $studentId): ?array
{
    if ($studentId <= 0) {
        return null;
    }

    $sql = '
        SELECT s.id, s.user_id, s.class_id, s.admission_number,
               s.admission_date, s.admission_type, s.date_of_birth,
               s.gender, s.phone, s.address, s.status, s.is_demo, s.created_at,
               u.name, u.email, u.is_active,
               c.name AS class_name, c.section AS class_section,
               c.academic_year_id AS academic_year_id,
               ay.label AS academic_year,
               ct.name AS class_teacher_name
        FROM students s
        JOIN users u ON u.id = s.user_id
        LEFT JOIN classes c ON c.id = s.class_id
        LEFT JOIN academic_years ay ON ay.id = c.academic_year_id
        LEFT JOIN users ct ON ct.id = c.class_teacher_id
        WHERE s.id = :id
        LIMIT 1
    ';
    $st = $pdo->prepare($sql);
    $st->execute([':id' => $studentId]);
    $row = $st->fetch();

    return $row ?: null;
}

/**
 * Fetch complete profile bundle (parents, education history, class history,
 * attendance summary + recent sessions, and academic performance from grades)
 * for an already-authorized student row.
 *
 * @param array<string, mixed> $student
 * @return array<string, mixed>
 */
function fetch_student_profile_bundle(PDO $pdo, array $student): array
{
    $studentId = (int) $student['id'];

    // 1. Linked parents
    $parentSt = $pdo->prepare('
        SELECT p.id, p.phone, p.occupation, u.name, u.email, ps.relation
        FROM parent_student ps
        JOIN parents p ON p.id = ps.parent_id
        JOIN users u ON u.id = p.user_id
        WHERE ps.student_id = :id
        ORDER BY u.name ASC
    ');
    $parentSt->execute([':id' => $studentId]);
    $parents = $parentSt->fetchAll();

    // 2. Previous education background
    $eduSt = $pdo->prepare('
        SELECT id, student_id, institution, previous_grade, academic_year,
               board, result_summary, leaving_date, tc_number, notes, created_at
        FROM student_education_history
        WHERE student_id = :id
        ORDER BY COALESCE(leaving_date, "1900-01-01") DESC, id DESC
    ');
    $eduSt->execute([':id' => $studentId]);
    $educationHistory = $eduSt->fetchAll();

    // 3. Admission / class history
    $histSt = $pdo->prepare('
        SELECT sch.id, sch.student_id, sch.class_id, sch.academic_year_id,
               sch.event, sch.effective_on, sch.notes, sch.created_at,
               c.name AS class_name, c.section AS class_section,
               ay.label AS academic_year
        FROM student_class_history sch
        LEFT JOIN classes c ON c.id = sch.class_id
        LEFT JOIN academic_years ay ON ay.id = sch.academic_year_id
        WHERE sch.student_id = :id
        ORDER BY sch.effective_on DESC, sch.id DESC
    ');
    $histSt->execute([':id' => $studentId]);
    $classHistory = $histSt->fetchAll();

    // 4. Attendance summary & recent sessions (authoritative student_attendance helper)
    require_once __DIR__ . '/attendance_helper.php';
    $attSum = att_student_summary($pdo, $studentId);
    $attSummary = [
        'total_days'   => $attSum['marked'],
        'present_days' => $attSum['present'],
        'absent_days'  => $attSum['absent'],
        'late_days'    => 0,
        'excused_days' => $attSum['leave'],
        'leave_days'   => $attSum['leave'],
        'working_days' => $attSum['working_days'],
        'unmarked'     => $attSum['unmarked'],
    ];
    $totalDays     = $attSum['marked'];
    $presentDays   = $attSum['present'];
    $rate          = $attSum['rate']; // null if no sessions
    $recentRecords = att_student_recent($pdo, $studentId, 10);

    // 5. Academic performance from grades table (average % & marks; null if none)
    $gradeSt = $pdo->prepare('
        SELECT g.id, g.assignment_id, g.marks, g.feedback, g.graded_at,
               a.title AS assignment_title, a.max_marks, a.due_date,
               sub.name AS subject_name, sub.code AS subject_code,
               gu.name AS graded_by_name
        FROM grades g
        JOIN assignments a ON a.id = g.assignment_id
        JOIN class_subjects cs ON cs.id = a.class_subject_id
        JOIN subjects sub ON sub.id = cs.subject_id
        LEFT JOIN users gu ON gu.id = g.graded_by
        WHERE g.student_id = :id
          AND g.marks IS NOT NULL
        ORDER BY g.graded_at DESC, g.id DESC
    ');
    $gradeSt->execute([':id' => $studentId]);
    $gradedItems = $gradeSt->fetchAll();

    $pctList   = [];
    $marksList = [];
    foreach ($gradedItems as &$item) {
        $marks    = (float) $item['marks'];
        $maxMarks = (float) $item['max_marks'];
        $pct      = $maxMarks > 0 ? round(($marks / $maxMarks) * 100, 1) : null;
        $item['percentage'] = $pct;
        $marksList[] = $marks;
        if ($pct !== null) {
            $pctList[] = $pct;
        }
    }
    unset($item);

    $gradedCount  = count($gradedItems);
    $averagePct   = !empty($pctList) ? round(array_sum($pctList) / count($pctList), 1) : null;
    $averageMarks = !empty($marksList) ? round(array_sum($marksList) / count($marksList), 2) : null;

    return [
        'student'           => $student,
        'parents'           => $parents,
        'education_history' => $educationHistory,
        'class_history'     => $classHistory,
        'attendance'        => [
            'total_days'   => $totalDays,
            'present_days' => $presentDays,
            'absent_days'  => (int) ($attSummary['absent_days'] ?? 0),
            'late_days'    => (int) ($attSummary['late_days'] ?? 0),
            'excused_days' => (int) ($attSummary['excused_days'] ?? 0),
            'rate'         => $rate,
            'recent'       => $recentRecords,
        ],
        'performance'       => [
            'graded_count'  => $gradedCount,
            'average_pct'   => $averagePct,
            'average_marks' => $averageMarks,
            'items'         => $gradedItems,
        ],
    ];
}
