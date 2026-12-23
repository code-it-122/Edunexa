<?php
/**
 * CASPA School OS – api/students.php
 *
 * GET ?class_id=&section=&status=&gender=&admission_year=&q=&sort=&dir=&page=
 *   Scoped by allowed_class_ids($user) and restricted_student_ids($user).
 *   Supports multi-filter search, whitelisted ORDER BY sorting, and pagination (10/page).
 *
 * POST (admin only, CSRF required):
 *   Create student user + student profile + initial admission class history record.
 *   Generates a random one-time temporary password (returned once; only hash stored).
 */

declare(strict_types=1);

header('Content-Type: application/json');

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__));
}

require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';

session_boot();
require_login();

$user = current_user();
$pdo  = db();

/**
 * Generate a readable random one-time password using CSPRNG.
 */
function generate_one_time_password(int $length = 12): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789!@#$';
    $maxIdx   = strlen($alphabet) - 1;
    $out      = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, $maxIdx)];
    }
    return $out;
}

// ── GET: Paginated students search / filter / sort ──────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $allowed = allowed_class_ids($user);
    if (empty($allowed)) {
        json_ok([
            'students'     => [],
            'total'        => 0,
            'page'         => 1,
            'per_page'     => 10,
            'total_pages'  => 0,
            'can_create'   => ($user['role'] === 'admin'),
            'filters_meta' => ['sections' => [], 'admission_years' => []],
        ]);
    }

    $classId       = isset($_GET['class_id']) && $_GET['class_id'] !== '' ? (int) $_GET['class_id'] : null;
    $section       = trim((string) ($_GET['section'] ?? ''));
    $status        = trim((string) ($_GET['status'] ?? ''));
    $gender        = trim((string) ($_GET['gender'] ?? ''));
    $admissionYear = isset($_GET['admission_year']) && $_GET['admission_year'] !== '' ? (int) $_GET['admission_year'] : null;
    $q             = trim((string) ($_GET['q'] ?? ''));
    $page          = max(1, (int) ($_GET['page'] ?? 1));
    $perPage       = 10;
    $offset        = ($page - 1) * $perPage;

    // Whitelisted sorting
    $sortKey = trim((string) ($_GET['sort'] ?? 'default'));
    $dirRaw  = strtolower(trim((string) ($_GET['dir'] ?? 'asc')));
    $dir     = $dirRaw === 'desc' ? 'DESC' : 'ASC';

    $orderMap = [
        'admission_number' => "s.admission_number {$dir}, s.id {$dir}",
        'name'             => "u.name {$dir}, s.id {$dir}",
        'class'            => "c.name {$dir}, c.section {$dir}, s.admission_number ASC",
        'gender'           => "s.gender {$dir}, u.name ASC",
        'date_of_birth'    => "s.date_of_birth {$dir}, u.name ASC",
        'admission_date'   => "COALESCE(s.admission_date, DATE(s.created_at)) {$dir}, s.id {$dir}",
        'status'           => "s.status {$dir}, u.name ASC",
        'default'          => 'c.name ASC, c.section ASC, s.admission_number ASC',
    ];
    $orderSql = $orderMap[$sortKey] ?? $orderMap['default'];

    // Class scope validation
    if ($classId !== null) {
        if (!in_array($classId, $allowed, true)) {
            json_fail('Forbidden: you do not have permission to view this class.', 403);
        }
        $targetClassIds = [$classId];
    } else {
        $targetClassIds = $allowed;
    }

    // Build WHERE conditions
    $conditions = [];
    $params     = [];

    $placeholders = implode(',', array_fill(0, count($targetClassIds), '?'));
    $conditions[] = "s.class_id IN ($placeholders)";
    foreach ($targetClassIds as $cid) {
        $params[] = $cid;
    }

    // Strict per-student restriction for student/parent roles
    $restrictedIds = restricted_student_ids($user);
    if ($restrictedIds !== null) {
        if (empty($restrictedIds)) {
            json_ok([
                'students'     => [],
                'total'        => 0,
                'page'         => 1,
                'per_page'     => $perPage,
                'total_pages'  => 0,
                'can_create'   => false,
                'filters_meta' => ['sections' => [], 'admission_years' => []],
            ]);
        }
        $conditions[] = 's.id IN (' . implode(',', array_fill(0, count($restrictedIds), '?')) . ')';
        foreach ($restrictedIds as $sid) {
            $params[] = $sid;
        }
    }

    if ($section !== '') {
        $conditions[] = 'c.section = ?';
        $params[]     = $section;
    }

    if ($status !== '' && in_array($status, ['active', 'transferred', 'graduated', 'withdrawn'], true)) {
        $conditions[] = 's.status = ?';
        $params[]     = $status;
    }

    if ($gender !== '' && in_array($gender, ['male', 'female', 'other'], true)) {
        $conditions[] = 's.gender = ?';
        $params[]     = $gender;
    }

    if ($admissionYear !== null && $admissionYear >= 1900 && $admissionYear <= 2100) {
        $conditions[] = 'YEAR(COALESCE(s.admission_date, s.created_at)) = ?';
        $params[]     = $admissionYear;
    }

    if ($q !== '') {
        $conditions[] = '(u.name LIKE ? OR s.admission_number LIKE ? OR u.email LIKE ? OR COALESCE(s.phone, "") LIKE ?)';
        $searchTerm   = '%' . $q . '%';
        $params[]     = $searchTerm;
        $params[]     = $searchTerm;
        $params[]     = $searchTerm;
        $params[]     = $searchTerm;
    }

    // Exclude flagged demo extras from default lists & counts unless requested
    $includeExtras = isset($_GET['include_demo_extras']) && $_GET['include_demo_extras'] === '1';
    if (!$includeExtras) {
        $conditions[] = 's.is_demo_extra = 0';
    }

    $whereSql = implode(' AND ', $conditions);

    // Count total
    $countSql = "
        SELECT COUNT(DISTINCT s.id)
        FROM students s
        JOIN users u ON u.id = s.user_id
        LEFT JOIN classes c ON c.id = s.class_id
        WHERE {$whereSql}
    ";
    $countSt = $pdo->prepare($countSql);
    $countSt->execute($params);
    $total = (int) $countSt->fetchColumn();

    $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 0;

    // Fetch page records
    $dataSql = "
        SELECT s.id, s.user_id, s.class_id, s.admission_number,
               s.admission_date, s.admission_type, s.date_of_birth,
               s.gender, s.phone, s.address, s.status, s.is_demo, s.is_demo_extra, s.created_at,
               u.name, u.email, u.is_active,
               c.name AS class_name, c.section AS class_section
        FROM students s
        JOIN users u ON u.id = s.user_id
        LEFT JOIN classes c ON c.id = s.class_id
        WHERE {$whereSql}
        ORDER BY {$orderSql}
        LIMIT {$perPage} OFFSET {$offset}
    ";
    $dataSt = $pdo->prepare($dataSql);
    $dataSt->execute($params);
    $students = $dataSt->fetchAll();

    // Filter dropdown metadata scoped to user's accessible classes
    $allowedPh = implode(',', array_fill(0, count($allowed), '?'));
    $secSt     = $pdo->prepare("SELECT DISTINCT section FROM classes WHERE id IN ({$allowedPh}) ORDER BY section ASC");
    $secSt->execute($allowed);
    $sections = $secSt->fetchAll(PDO::FETCH_COLUMN);

    $yrSql    = "SELECT DISTINCT YEAR(COALESCE(s.admission_date, s.created_at)) AS adm_yr FROM students s WHERE s.class_id IN ({$allowedPh})";
    $yrParams = $allowed;
    if ($restrictedIds !== null) {
        if (empty($restrictedIds)) {
            $yrSql .= ' AND 1=0';
        } else {
            $yrSql   .= ' AND s.id IN (' . implode(',', array_fill(0, count($restrictedIds), '?')) . ')';
            $yrParams = array_merge($yrParams, $restrictedIds);
        }
    }
    $yrSql .= ' ORDER BY adm_yr DESC';
    $yrSt   = $pdo->prepare($yrSql);
    $yrSt->execute($yrParams);
    $admissionYears = array_values(array_filter(array_map('intval', $yrSt->fetchAll(PDO::FETCH_COLUMN))));

    json_ok([
        'students'     => $students,
        'total'        => $total,
        'page'         => $page,
        'per_page'     => $perPage,
        'total_pages'  => $totalPages,
        'can_create'   => ($user['role'] === 'admin'),
        'filters_meta' => [
            'sections'        => $sections,
            'admission_years' => $admissionYears,
        ],
    ]);
}

// ── POST: Create student (Admin only, CSRF protected) ────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role('admin');
    require_csrf();

    $fields = validate_input([
        'name'             => 'required|min:2|max:120',
        'email'            => 'required|email|max:180',
        'admission_number' => 'required|min:2|max:40',
        'class_id'         => 'required|int|exists:classes.id',
        'gender'           => 'in:male,female,other',
        'date_of_birth'    => 'past_date',
        'phone'            => 'phone',
        'admission_date'   => 'date',
        'admission_type'   => 'in:new,transfer,readmission',
        'status'           => 'in:active,transferred,graduated,withdrawn',
    ]);

    $name          = $fields['name'];
    $email         = strtolower($fields['email']);
    $admNo         = strtoupper($fields['admission_number']);
    $classId       = (int) $fields['class_id'];
    $gender        = $fields['gender'] !== '' ? $fields['gender'] : null;
    $dob           = $fields['date_of_birth'] !== '' ? $fields['date_of_birth'] : null;
    $phone         = $fields['phone'] !== '' ? $fields['phone'] : null;
    $admissionDate = $fields['admission_date'] !== '' ? $fields['admission_date'] : date('Y-m-d');
    $admissionType = $fields['admission_type'] !== '' ? $fields['admission_type'] : 'new';
    $status        = $fields['status'] !== '' ? $fields['status'] : 'active';
    $address       = !empty($_POST['address']) ? trim((string) $_POST['address']) : null;

    // Unique email check
    $st = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $st->execute([':email' => $email]);
    if ($st->fetch()) {
        json_fail('A user with this email address already exists.', 422);
    }

    // Unique admission number check
    $st = $pdo->prepare('SELECT id FROM students WHERE admission_number = :adm LIMIT 1');
    $st->execute([':adm' => $admNo]);
    if ($st->fetch()) {
        json_fail("A student with admission number '{$admNo}' already exists.", 422);
    }

    // Class metadata for history & response
    $st = $pdo->prepare('SELECT id, name, section, academic_year_id FROM classes WHERE id = :cid LIMIT 1');
    $st->execute([':cid' => $classId]);
    $classRow = $st->fetch();
    if (!$classRow) {
        json_fail('Selected class does not exist.', 422);
    }

    $tempPassword = generate_one_time_password(12);
    $hash         = password_hash($tempPassword, PASSWORD_DEFAULT);

    $pdo->beginTransaction();

    try {
        $userSt = $pdo->prepare("
            INSERT INTO users (name, email, password_hash, role, is_active, is_demo)
            VALUES (:name, :email, :hash, 'student', 1, 0)
        ");
        $userSt->execute([
            ':name'  => $name,
            ':email' => $email,
            ':hash'  => $hash,
        ]);
        $newUserId = (int) $pdo->lastInsertId();

        $studentSt = $pdo->prepare('
            INSERT INTO students (
                user_id, class_id, admission_number, admission_date, admission_type,
                date_of_birth, gender, phone, address, status, is_demo
            ) VALUES (
                :uid, :cid, :adm, :adm_date, :adm_type,
                :dob, :gender, :phone, :addr, :status, 0
            )
        ');
        $studentSt->execute([
            ':uid'      => $newUserId,
            ':cid'      => $classId,
            ':adm'      => $admNo,
            ':adm_date' => $admissionDate,
            ':adm_type' => $admissionType,
            ':dob'      => $dob,
            ':gender'   => $gender,
            ':phone'    => $phone,
            ':addr'     => $address,
            ':status'   => $status,
        ]);
        $newStudentId = (int) $pdo->lastInsertId();

        $histSt = $pdo->prepare("
            INSERT INTO student_class_history (student_id, class_id, academic_year_id, event, effective_on, notes)
            VALUES (:sid, :cid, :ay, 'admission', :eff, :notes)
        ");
        $histSt->execute([
            ':sid'   => $newStudentId,
            ':cid'   => $classId,
            ':ay'    => (int) $classRow['academic_year_id'],
            ':eff'   => $admissionDate,
            ':notes' => 'Initial admission (' . $admissionType . ')',
        ]);

        $pdo->commit();

        json_ok([
            'id'                 => $newStudentId,
            'user_id'            => $newUserId,
            'name'               => $name,
            'email'              => $email,
            'admission_number'   => $admNo,
            'class_id'           => $classId,
            'class_label'        => $classRow['name'] . ' - ' . $classRow['section'],
            'temporary_password' => $tempPassword,
            'message'            => "Student '{$name}' created successfully.",
        ], 201);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        json_fail('Database error: failed to create student.', 500);
    }
}

json_fail('Method not allowed.', 405);
