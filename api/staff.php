<?php
/**
 * CASPA School OS – api/staff.php
 *
 * GET ?q=&designation=&department=&status=&role=&sort=&dir=
 *   Access: principal, admin (teachers/students/parents receive 403).
 *   Returns staff directory with computed experience and filter dropdown metadata.
 *
 * POST (admin only, CSRF required):
 *   Creates a user (principal/admin/teacher) + staff_profiles row in a transaction.
 *   Generates a random one-time password (returned once; hash stored only).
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

function generate_staff_temp_password(int $length = 12): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789!@#$';
    $maxIdx   = strlen($alphabet) - 1;
    $out      = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, $maxIdx)];
    }
    return $out;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $q           = trim((string) ($_GET['q'] ?? ''));
    $designation = trim((string) ($_GET['designation'] ?? ''));
    $department  = trim((string) ($_GET['department'] ?? ''));
    $status      = trim((string) ($_GET['status'] ?? ''));
    $roleFilter  = trim((string) ($_GET['role'] ?? ''));

    $sortKey = trim((string) ($_GET['sort'] ?? 'name'));
    $dirRaw  = strtolower(trim((string) ($_GET['dir'] ?? 'asc')));
    $dir     = $dirRaw === 'desc' ? 'DESC' : 'ASC';

    $orderMap = [
        'employee_id'  => "sp.employee_id {$dir}",
        'name'         => "u.name {$dir}",
        'role'         => "u.role {$dir}, u.name ASC",
        'designation'  => "COALESCE(sp.designation, '') {$dir}, u.name ASC",
        'department'   => "COALESCE(sp.department, '') {$dir}, u.name ASC",
        'joining_date' => "sp.joining_date {$dir}, u.name ASC",
        'status'       => "sp.status {$dir}, u.name ASC",
    ];
    $orderSql = $orderMap[$sortKey] ?? $orderMap['name'];

    $conditions = ["u.role IN ('principal', 'admin', 'teacher')"];
    $params     = [];

    if ($roleFilter !== '' && in_array($roleFilter, ['principal', 'admin', 'teacher'], true)) {
        $conditions[] = 'u.role = ?';
        $params[]     = $roleFilter;
    }

    if ($designation !== '') {
        if ($designation === '__unassigned__') {
            $conditions[] = "(sp.designation IS NULL OR sp.designation = '')";
        } else {
            $conditions[] = 'sp.designation = ?';
            $params[]     = $designation;
        }
    }

    if ($department !== '') {
        if ($department === '__unassigned__') {
            $conditions[] = "(sp.department IS NULL OR sp.department = '')";
        } else {
            $conditions[] = 'sp.department = ?';
            $params[]     = $department;
        }
    }

    if ($status !== '' && in_array($status, ['active', 'on_leave', 'resigned', 'retired', 'inactive'], true)) {
        $conditions[] = 'sp.status = ?';
        $params[]     = $status;
    }

    if ($q !== '') {
        $conditions[] = "(u.name LIKE ? OR u.email LIKE ? OR sp.employee_id LIKE ? OR COALESCE(sp.designation, '') LIKE ? OR COALESCE(sp.department, '') LIKE ?)";
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }

    $whereSql = implode(' AND ', $conditions);

    $sql = "
        SELECT sp.id, sp.user_id, sp.employee_id, sp.designation, sp.department,
               sp.employment_type, sp.joining_date, sp.phone, sp.status,
               sp.needs_review, sp.is_demo,
               u.name, u.email, u.role, u.is_active,
               COUNT(DISTINCT cs.id) AS teaching_assignments_count
        FROM staff_profiles sp
        JOIN users u ON u.id = sp.user_id
        LEFT JOIN class_subjects cs ON cs.teacher_id = u.id
        WHERE {$whereSql}
        GROUP BY sp.id
        ORDER BY {$orderSql}
    ";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();

    // Preload work history for listed staff in one query (avoid N+1)
    $workByStaff = [];
    if (!empty($rows)) {
        $staffIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $ph       = implode(',', array_fill(0, count($staffIds), '?'));
        $wSt      = $pdo->prepare("SELECT staff_id, from_date, to_date FROM staff_work_history WHERE staff_id IN ({$ph})");
        $wSt->execute($staffIds);
        foreach ($wSt->fetchAll() as $w) {
            $workByStaff[(int) $w['staff_id']][] = $w;
        }
    }

    foreach ($rows as &$r) {
        $exp = compute_staff_experience($r['joining_date'] ?? null, $workByStaff[(int) $r['id']] ?? []);
        $r['experience_label']    = $exp['total']['label'];
        $r['experience_days']     = $exp['total']['total_days'];
        $r['previous_exp_label']  = $exp['previous_jobs']['label'];
        $r['tenure_label']        = $exp['current_tenure']['label'];
    }
    unset($r);

    // Filter metadata
    $designations = $pdo->query("
        SELECT DISTINCT designation
        FROM staff_profiles
        WHERE designation IS NOT NULL AND designation <> ''
        ORDER BY designation ASC
    ")->fetchAll(PDO::FETCH_COLUMN);

    $departments = $pdo->query("
        SELECT DISTINCT department
        FROM staff_profiles
        WHERE department IS NOT NULL AND department <> ''
        ORDER BY department ASC
    ")->fetchAll(PDO::FETCH_COLUMN);

    json_ok([
        'staff'        => $rows,
        'can_manage'   => ($user['role'] === 'admin'),
        'filters_meta' => [
            'designations' => $designations,
            'departments'  => $departments,
        ],
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role('admin');
    require_csrf();

    $fields = validate_input([
        'name'            => 'required|min:2|max:120',
        'email'           => 'required|email|max:180',
        'role'            => 'required|in:principal,admin,teacher',
        'employee_id'     => 'required|min:2|max:40',
        'designation'     => 'max:100',
        'department'      => 'max:100',
        'employment_type' => 'in:full_time,part_time,contract,visiting',
        'joining_date'    => 'past_date',
        'phone'           => 'phone',
        'status'          => 'in:active,on_leave,resigned,retired,inactive',
    ]);

    $name           = $fields['name'];
    $email          = strtolower($fields['email']);
    $role           = $fields['role'];
    $employeeId     = strtoupper($fields['employee_id']);
    $designation    = $fields['designation'] !== '' ? $fields['designation'] : null;
    $department     = $fields['department'] !== '' ? $fields['department'] : null;
    $employmentType = $fields['employment_type'] !== '' ? $fields['employment_type'] : 'full_time';
    $joiningDate    = $fields['joining_date'] !== '' ? $fields['joining_date'] : date('Y-m-d');
    $phone          = $fields['phone'] !== '' ? $fields['phone'] : null;
    $status         = $fields['status'] !== '' ? $fields['status'] : 'active';
    $address        = isset($_POST['address']) && trim((string) $_POST['address']) !== ''
        ? trim((string) $_POST['address'])
        : null;

    // Uniqueness checks
    $st = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $st->execute([':email' => $email]);
    if ($st->fetch()) {
        json_fail('A user with this email address already exists.', 422);
    }

    $st = $pdo->prepare('SELECT id FROM staff_profiles WHERE employee_id = :emp LIMIT 1');
    $st->execute([':emp' => $employeeId]);
    if ($st->fetch()) {
        json_fail("Employee ID '{$employeeId}' is already assigned.", 422);
    }

    $tempPassword = generate_staff_temp_password(12);
    $hash         = password_hash($tempPassword, PASSWORD_DEFAULT);
    $isActive     = in_array($status, ['active', 'on_leave'], true) ? 1 : 0;

    $pdo->beginTransaction();
    try {
        $uSt = $pdo->prepare('
            INSERT INTO users (name, email, password_hash, role, is_active, is_demo)
            VALUES (:n, :e, :h, :r, :act, 0)
        ');
        $uSt->execute([
            ':n'   => $name,
            ':e'   => $email,
            ':h'   => $hash,
            ':r'   => $role,
            ':act' => $isActive,
        ]);
        $userId = (int) $pdo->lastInsertId();

        $sSt = $pdo->prepare('
            INSERT INTO staff_profiles (
                user_id, employee_id, designation, department, employment_type,
                joining_date, phone, address, status, needs_review, is_demo
            ) VALUES (
                :uid, :emp, :desig, :dept, :etype,
                :jdate, :phone, :addr, :st, 0, 0
            )
        ');
        $sSt->execute([
            ':uid'   => $userId,
            ':emp'   => $employeeId,
            ':desig' => $designation,
            ':dept'  => $department,
            ':etype' => $employmentType,
            ':jdate' => $joiningDate,
            ':phone' => $phone,
            ':addr'  => $address,
            ':st'    => $status,
        ]);
        $staffId = (int) $pdo->lastInsertId();

        $pdo->commit();

        json_ok([
            'id'                 => $staffId,
            'user_id'            => $userId,
            'name'               => $name,
            'email'              => $email,
            'employee_id'        => $employeeId,
            'temporary_password' => $tempPassword,
            'message'            => "Staff member '{$name}' created successfully.",
        ], 201);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        json_fail('Database error: failed to create staff member.', 500);
    }
}

json_fail('Method not allowed.', 405);
