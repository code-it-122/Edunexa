<?php
require __DIR__ . '/../includes/db.php';
$pdo = db();
$tables = [
    'announcements', 'assignments', 'grades', 'exams', 'exam_subjects', 'exam_marks',
    'timetable_slots', 'periods', 'messages', 'staff_profiles', 'staff_qualifications',
    'staff_work_history', 'class_subjects', 'student_attendance', 'student_invoices',
    'fee_payments', 'expenses', 'budgets', 'salary_structures', 'salary_slips'
];
foreach ($tables as $t) {
    $c = (int) $pdo->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
    printf("%-24s : %d\n", $t, $c);
}
