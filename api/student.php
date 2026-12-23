<?php
/**
 * CASPA School OS – api/student.php
 *
 * GET ?id=
 *   Returns detailed student profile, parents, education history, class history,
 *   attendance summary, and academic performance (average from grades).
 *   Enforces scope via can_view_student(); returns 403 otherwise.
 *
 * POST (admin only, CSRF required):
 *   action=update_admission | add_education | update_education | add_class_history
 */

declare(strict_types=1);

header('Content-Type: application/json');

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__));
}

require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';
require_once ROOT . '/includes/student_queries.php';

session_boot();
require_login();

$user = current_user();
$pdo  = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $studentId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    if ($studentId <= 0) {
        json_fail('A valid student ID is required.', 422);
    }

    $student = fetch_student_base($pdo, $studentId);
    if (!$student) {
        json_fail('Student not found.', 404);
    }

    if (!can_view_student($user, $student)) {
        json_fail('Forbidden: you do not have permission to view this student.', 403);
    }

    $bundle = fetch_student_profile_bundle($pdo, $student);
    $bundle['can_edit'] = ($user['role'] === 'admin');

    json_ok($bundle);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role('admin');
    require_csrf();

    $studentId = (int) ($_POST['student_id'] ?? 0);
    if ($studentId <= 0) {
        json_fail('A valid student_id is required.', 422);
    }

    $student = fetch_student_base($pdo, $studentId);
    if (!$student) {
        json_fail('Student not found.', 404);
    }

    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'update_admission') {
        $fields = validate_input([
            'class_id'       => 'required|int|exists:classes.id',
            'admission_date' => 'date',
            'admission_type' => 'required|in:new,transfer,readmission',
            'status'         => 'required|in:active,transferred,graduated,withdrawn',
            'date_of_birth'  => 'past_date',
            'gender'         => 'in:male,female,other',
            'phone'          => 'phone',
        ]);

        $classId       = (int) $fields['class_id'];
        $admissionDate = $fields['admission_date'] !== '' ? $fields['admission_date'] : null;
        $admissionType = $fields['admission_type'];
        $status        = $fields['status'];
        $dob           = $fields['date_of_birth'] !== '' ? $fields['date_of_birth'] : null;
        $gender        = $fields['gender'] !== '' ? $fields['gender'] : null;
        $phone         = $fields['phone'] !== '' ? $fields['phone'] : null;
        $address       = isset($_POST['address']) ? trim((string) $_POST['address']) : null;
        if ($address === '') {
            $address = null;
        }

        $pdo->beginTransaction();
        try {
            $up = $pdo->prepare('
                UPDATE students
                SET class_id = :cid,
                    admission_date = :adm_date,
                    admission_type = :adm_type,
                    status = :status,
                    date_of_birth = :dob,
                    gender = :gender,
                    phone = :phone,
                    address = :addr
                WHERE id = :id
            ');
            $up->execute([
                ':cid'      => $classId,
                ':adm_date' => $admissionDate,
                ':adm_type' => $admissionType,
                ':status'   => $status,
                ':dob'      => $dob,
                ':gender'   => $gender,
                ':phone'    => $phone,
                ':addr'     => $address,
                ':id'       => $studentId,
            ]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            json_fail('Failed to update admission details.', 500);
        }

        $updated = fetch_student_base($pdo, $studentId);
        json_ok(fetch_student_profile_bundle($pdo, $updated));
    }

    if ($action === 'add_education' || $action === 'update_education') {
        $fields = validate_input([
            'institution'    => 'required|min:2|max:180',
            'previous_grade' => 'required|min:1|max:60',
            'academic_year'  => 'max:20',
            'board'          => 'max:80',
            'result_summary' => 'max:150',
            'leaving_date'   => 'date',
            'tc_number'      => 'max:60',
        ]);

        $notes = trim((string) ($_POST['notes'] ?? ''));

        if ($action === 'add_education') {
            $ins = $pdo->prepare('
                INSERT INTO student_education_history (
                    student_id, institution, previous_grade, academic_year,
                    board, result_summary, leaving_date, tc_number, notes
                ) VALUES (
                    :sid, :inst, :grade, :ay,
                    :board, :res, :leaving, :tc, :notes
                )
            ');
            $ins->execute([
                ':sid'     => $studentId,
                ':inst'    => $fields['institution'],
                ':grade'   => $fields['previous_grade'],
                ':ay'      => $fields['academic_year'] !== '' ? $fields['academic_year'] : null,
                ':board'   => $fields['board'] !== '' ? $fields['board'] : null,
                ':res'     => $fields['result_summary'] !== '' ? $fields['result_summary'] : null,
                ':leaving' => $fields['leaving_date'] !== '' ? $fields['leaving_date'] : null,
                ':tc'      => $fields['tc_number'] !== '' ? $fields['tc_number'] : null,
                ':notes'   => $notes !== '' ? $notes : null,
            ]);
        } else {
            $eduId = (int) ($_POST['education_id'] ?? 0);
            if ($eduId <= 0) {
                json_fail('A valid education_id is required.', 422);
            }
            $chk = $pdo->prepare('SELECT id FROM student_education_history WHERE id = :id AND student_id = :sid LIMIT 1');
            $chk->execute([':id' => $eduId, ':sid' => $studentId]);
            if (!$chk->fetch()) {
                json_fail('Education record not found for this student.', 404);
            }

            $up = $pdo->prepare('
                UPDATE student_education_history
                SET institution = :inst,
                    previous_grade = :grade,
                    academic_year = :ay,
                    board = :board,
                    result_summary = :res,
                    leaving_date = :leaving,
                    tc_number = :tc,
                    notes = :notes
                WHERE id = :id AND student_id = :sid
            ');
            $up->execute([
                ':inst'    => $fields['institution'],
                ':grade'   => $fields['previous_grade'],
                ':ay'      => $fields['academic_year'] !== '' ? $fields['academic_year'] : null,
                ':board'   => $fields['board'] !== '' ? $fields['board'] : null,
                ':res'     => $fields['result_summary'] !== '' ? $fields['result_summary'] : null,
                ':leaving' => $fields['leaving_date'] !== '' ? $fields['leaving_date'] : null,
                ':tc'      => $fields['tc_number'] !== '' ? $fields['tc_number'] : null,
                ':notes'   => $notes !== '' ? $notes : null,
                ':id'      => $eduId,
                ':sid'     => $studentId,
            ]);
        }

        $updated = fetch_student_base($pdo, $studentId);
        json_ok(fetch_student_profile_bundle($pdo, $updated));
    }

    if ($action === 'add_class_history') {
        $fields = validate_input([
            'class_id'         => 'required|int|exists:classes.id',
            'academic_year_id' => 'int|exists:academic_years.id',
            'event'            => 'required|in:admission,promotion,transfer_in_school,repeat',
            'effective_on'     => 'required|date',
        ]);

        $classId = (int) $fields['class_id'];
        $ayId    = $fields['academic_year_id'] !== '' ? (int) $fields['academic_year_id'] : null;
        $notes   = trim((string) ($_POST['notes'] ?? ''));
        $updateCurrent = (($_POST['update_current_class'] ?? '0') === '1');

        if ($ayId === null) {
            $clsSt = $pdo->prepare('SELECT academic_year_id FROM classes WHERE id = :cid LIMIT 1');
            $clsSt->execute([':cid' => $classId]);
            $ayId = (int) ($clsSt->fetchColumn() ?: 0) ?: null;
        }

        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare('
                INSERT INTO student_class_history (student_id, class_id, academic_year_id, event, effective_on, notes)
                VALUES (:sid, :cid, :ay, :ev, :eff, :notes)
            ');
            $ins->execute([
                ':sid'   => $studentId,
                ':cid'   => $classId,
                ':ay'    => $ayId,
                ':ev'    => $fields['event'],
                ':eff'   => $fields['effective_on'],
                ':notes' => $notes !== '' ? $notes : null,
            ]);

            if ($updateCurrent) {
                $pdo->prepare('UPDATE students SET class_id = :cid WHERE id = :sid')
                    ->execute([':cid' => $classId, ':sid' => $studentId]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            json_fail('Failed to add class history entry.', 500);
        }

        $updated = fetch_student_base($pdo, $studentId);
        json_ok(fetch_student_profile_bundle($pdo, $updated));
    }

    json_fail('Unknown action.', 400);
}

json_fail('Method not allowed.', 405);
