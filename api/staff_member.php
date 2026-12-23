<?php
/**
 * CASPA School OS – api/staff_member.php
 *
 * GET ?id= (staff_profiles.id)
 *   Access: principal, admin (teachers/students/parents receive 403).
 *   Returns profile, qualifications, work history, teaching assignments, computed experience.
 *
 * POST (admin only, CSRF required):
 *   action=update_profile | add_qualification | update_qualification | add_work_history | update_work_history
 */

declare(strict_types=1);

header('Content-Type: application/json');

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__));
}

require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';
require_once ROOT . '/includes/staff_queries.php';

session_boot();
require_login();
require_role(['admin', 'principal']);

$user = current_user();
$pdo  = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $staffId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    if ($staffId <= 0) {
        json_fail('A valid staff ID is required.', 422);
    }

    $staff = fetch_staff_base($pdo, $staffId);
    if (!$staff) {
        json_fail('Staff member not found.', 404);
    }

    $bundle = fetch_staff_member_bundle($pdo, $staff);
    $bundle['can_edit'] = ($user['role'] === 'admin');

    json_ok($bundle);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role('admin');
    require_csrf();

    $staffId = (int) ($_POST['staff_id'] ?? 0);
    if ($staffId <= 0) {
        json_fail('A valid staff_id is required.', 422);
    }

    $staff = fetch_staff_base($pdo, $staffId);
    if (!$staff) {
        json_fail('Staff member not found.', 404);
    }

    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'update_profile') {
        $fields = validate_input([
            'employee_id'     => 'required|min:2|max:40',
            'designation'     => 'max:100',
            'department'      => 'max:100',
            'employment_type' => 'required|in:full_time,part_time,contract,visiting',
            'joining_date'    => 'past_date',
            'phone'           => 'phone',
            'status'          => 'required|in:active,on_leave,resigned,retired,inactive',
            'needs_review'    => 'in:0,1',
        ]);

        $employeeId  = strtoupper($fields['employee_id']);
        $designation = $fields['designation'] !== '' ? $fields['designation'] : null;
        $department  = $fields['department'] !== '' ? $fields['department'] : null;
        $joiningDate = $fields['joining_date'] !== '' ? $fields['joining_date'] : null;
        $phone       = $fields['phone'] !== '' ? $fields['phone'] : null;
        $address     = isset($_POST['address']) && trim((string) $_POST['address']) !== ''
            ? trim((string) $_POST['address'])
            : null;
        $needsReview = $fields['needs_review'] !== '' ? (int) $fields['needs_review'] : 0;
        $isActive    = in_array($fields['status'], ['active', 'on_leave'], true) ? 1 : 0;

        // Check unique employee_id excluding self
        $chk = $pdo->prepare('SELECT id FROM staff_profiles WHERE employee_id = :emp AND id <> :id LIMIT 1');
        $chk->execute([':emp' => $employeeId, ':id' => $staffId]);
        if ($chk->fetch()) {
            json_fail("Employee ID '{$employeeId}' is already used by another staff member.", 422);
        }

        $pdo->beginTransaction();
        try {
            $up = $pdo->prepare('
                UPDATE staff_profiles
                SET employee_id = :emp,
                    designation = :desig,
                    department = :dept,
                    employment_type = :etype,
                    joining_date = :jdate,
                    phone = :phone,
                    address = :addr,
                    status = :st,
                    needs_review = :nr
                WHERE id = :id
            ');
            $up->execute([
                ':emp'   => $employeeId,
                ':desig' => $designation,
                ':dept'  => $department,
                ':etype' => $fields['employment_type'],
                ':jdate' => $joiningDate,
                ':phone' => $phone,
                ':addr'  => $address,
                ':st'    => $fields['status'],
                ':nr'    => $needsReview,
                ':id'    => $staffId,
            ]);

            $pdo->prepare('UPDATE users SET is_active = :act WHERE id = :uid')
                ->execute([':act' => $isActive, ':uid' => (int) $staff['user_id']]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            json_fail('Failed to update staff profile.', 500);
        }

        $updated = fetch_staff_base($pdo, $staffId);
        json_ok(fetch_staff_member_bundle($pdo, $updated));
    }

    if ($action === 'add_qualification' || $action === 'update_qualification') {
        $fields = validate_input([
            'degree'         => 'required|min:2|max:150',
            'institution'    => 'required|min:2|max:180',
            'year_completed' => 'int',
        ]);

        $year = $fields['year_completed'] !== '' ? (int) $fields['year_completed'] : null;
        if ($year !== null && ($year < 1940 || $year > (int) date('Y'))) {
            json_fail('Year completed must be between 1940 and ' . date('Y') . '.', 422);
        }

        if ($action === 'add_qualification') {
            $ins = $pdo->prepare('
                INSERT INTO staff_qualifications (staff_id, degree, institution, year_completed)
                VALUES (:sid, :deg, :inst, :yr)
            ');
            $ins->execute([
                ':sid'  => $staffId,
                ':deg'  => $fields['degree'],
                ':inst' => $fields['institution'],
                ':yr'   => $year,
            ]);
        } else {
            $qualId = (int) ($_POST['qualification_id'] ?? 0);
            if ($qualId <= 0) {
                json_fail('A valid qualification_id is required.', 422);
            }
            $chk = $pdo->prepare('SELECT id FROM staff_qualifications WHERE id = :id AND staff_id = :sid LIMIT 1');
            $chk->execute([':id' => $qualId, ':sid' => $staffId]);
            if (!$chk->fetch()) {
                json_fail('Qualification record not found for this staff member.', 404);
            }

            $up = $pdo->prepare('
                UPDATE staff_qualifications
                SET degree = :deg, institution = :inst, year_completed = :yr
                WHERE id = :id AND staff_id = :sid
            ');
            $up->execute([
                ':deg'  => $fields['degree'],
                ':inst' => $fields['institution'],
                ':yr'   => $year,
                ':id'   => $qualId,
                ':sid'  => $staffId,
            ]);
        }

        $updated = fetch_staff_base($pdo, $staffId);
        json_ok(fetch_staff_member_bundle($pdo, $updated));
    }

    if ($action === 'add_work_history' || $action === 'update_work_history') {
        $fields = validate_input([
            'organisation' => 'required|min:2|max:180',
            'position'     => 'required|min:2|max:120',
            'from_date'    => 'required|past_date',
            'to_date'      => 'past_date',
        ]);

        $fromDate  = $fields['from_date'];
        $toDate    = $fields['to_date'] !== '' ? $fields['to_date'] : null;
        $notes     = isset($_POST['notes']) && trim((string) $_POST['notes']) !== '' ? trim((string) $_POST['notes']) : null;
        $excludeId = ($action === 'update_work_history') ? (int) ($_POST['work_id'] ?? 0) : null;

        if ($action === 'update_work_history') {
            if (!$excludeId || $excludeId <= 0) {
                json_fail('A valid work_id is required.', 422);
            }
            $chk = $pdo->prepare('SELECT id FROM staff_work_history WHERE id = :id AND staff_id = :sid LIMIT 1');
            $chk->execute([':id' => $excludeId, ':sid' => $staffId]);
            if (!$chk->fetch()) {
                json_fail('Work history record not found for this staff member.', 404);
            }
        }

        $dateErr = validate_work_history_dates($pdo, $staffId, $fromDate, $toDate, $excludeId);
        if ($dateErr !== null) {
            json_fail($dateErr, 422);
        }

        if ($action === 'add_work_history') {
            $ins = $pdo->prepare('
                INSERT INTO staff_work_history (staff_id, organisation, position, from_date, to_date, notes)
                VALUES (:sid, :org, :pos, :from_d, :to_d, :notes)
            ');
            $ins->execute([
                ':sid'    => $staffId,
                ':org'    => $fields['organisation'],
                ':pos'    => $fields['position'],
                ':from_d' => $fromDate,
                ':to_d'   => $toDate,
                ':notes'  => $notes,
            ]);
        } else {
            $up = $pdo->prepare('
                UPDATE staff_work_history
                SET organisation = :org,
                    position = :pos,
                    from_date = :from_d,
                    to_date = :to_d,
                    notes = :notes
                WHERE id = :id AND staff_id = :sid
            ');
            $up->execute([
                ':org'    => $fields['organisation'],
                ':pos'    => $fields['position'],
                ':from_d' => $fromDate,
                ':to_d'   => $toDate,
                ':notes'  => $notes,
                ':id'     => $excludeId,
                ':sid'    => $staffId,
            ]);
        }

        $updated = fetch_staff_base($pdo, $staffId);
        json_ok(fetch_staff_member_bundle($pdo, $updated));
    }

    json_fail('Unknown action.', 400);
}

json_fail('Method not allowed.', 405);
