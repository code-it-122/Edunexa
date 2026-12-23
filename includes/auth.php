<?php
/**
 * CASPA School OS – Authentication helpers
 *
 * Functions
 *   session_boot()           – start session with secure settings
 *   csrf_token()             – get or generate per-session CSRF token
 *   require_csrf()           – verify X-CSRF-Token / csrf_token on non-GET requests
 *   current_user()           – return session user array or null
 *   require_login()          – redirect/abort if not logged in
 *   require_role($roles)     – redirect/abort if role not allowed
 *   login_user($user)        – write session, regenerate ID
 *   logout_user()            – destroy session
 *   allowed_class_ids($user) – return int[] of class IDs the user may access
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/error_handler.php';

// ---------------------------------------------------------------------------
// Session bootstrap
// ---------------------------------------------------------------------------

function session_boot(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_name(SESSION_NAME);
        $secure = defined('APP_SECURE_COOKIE')
            ? (bool) APP_SECURE_COOKIE
            : str_starts_with(strtolower(APP_URL), 'https://');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

// ---------------------------------------------------------------------------
// Current user
// ---------------------------------------------------------------------------

/**
 * Returns the authenticated user array from session, or null.
 *
 * @return array{id:int,name:string,email:string,role:string}|null
 */
function current_user(): ?array
{
    session_boot();
    return $_SESSION['user'] ?? null;
}

// ---------------------------------------------------------------------------
// Guards
// ---------------------------------------------------------------------------

/**
 * Abort with 401 JSON if the request comes from an API endpoint,
 * otherwise redirect to login page.
 */
function require_login(): void
{
    if (current_user() === null) {
        _auth_fail(401, 'Not authenticated.');
    }
}

/**
 * @param string|string[] $roles  Allowed role(s).
 */
function require_role(string|array $roles): void
{
    require_login();

    $roles = (array) $roles;
    $user  = current_user();

    if (!in_array($user['role'], $roles, true)) {
        _auth_fail(403, 'Forbidden.');
    }
}

/** Internal – respond appropriately based on whether it's an API call. */
function _auth_fail(int $status, string $message): never
{
    http_response_code($status);

    $is_api = str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')
        || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/');

    if ($is_api) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => $message]);
    } else {
        header('Location: ' . APP_URL . '/index.php?error=' . urlencode($message));
    }

    exit;
}

// ---------------------------------------------------------------------------
// CSRF protection
// ---------------------------------------------------------------------------

/**
 * Return the per-session CSRF token, creating one if needed.
 */
function csrf_token(): string
{
    session_boot();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Reject non-GET/HEAD/OPTIONS requests unless a valid CSRF token is supplied
 * via the X-CSRF-Token header or csrf_token POST field.
 */
function require_csrf(): void
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
        return;
    }

    session_boot();
    $sent  = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? ''));
    $known = $_SESSION['csrf_token'] ?? '';

    if (!is_string($sent) || $sent === '' || !is_string($known) || $known === '' || !hash_equals($known, $sent)) {
        _auth_fail(403, 'Invalid or missing CSRF token.');
    }
}

// ---------------------------------------------------------------------------
// Login / logout
// ---------------------------------------------------------------------------

/**
 * Write user data into session and regenerate the session ID.
 *
 * @param array{id:int,name:string,email:string,role:string} $user
 */
function login_user(array $user): void
{
    session_boot();
    session_regenerate_id(true);   // prevent session fixation
    $_SESSION['user'] = [
        'id'    => (int)    $user['id'],
        'name'  => (string) $user['name'],
        'email' => (string) $user['email'],
        'role'  => (string) $user['role'],
    ];
}

/** Destroy the current session completely. */
function logout_user(): void
{
    session_boot();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// ---------------------------------------------------------------------------
// Data-scope helper
// ---------------------------------------------------------------------------

/**
 * Return the class IDs that the given user is permitted to access.
 *
 * Rules (server-side; hiding menus is NOT security):
 *   principal / admin → every class in the system
 *   teacher           → classes where they appear in class_subjects.teacher_id
 *   student           → the single class from their students row
 *   parent            → classes of all students linked via parent_student
 *
 * @param array{id:int,role:string,...} $user  Session user array from current_user()
 * @return int[]  Sorted, deduplicated list of class IDs (may be empty)
 */
function allowed_class_ids(array $user): array
{
    require_once __DIR__ . '/db.php';

    $pdo  = db();
    $role = $user['role'];
    $uid  = (int) $user['id'];
    $ids  = [];

    switch ($role) {
        case 'principal':
        case 'admin':
            $rows = $pdo->query('SELECT id FROM classes')->fetchAll(PDO::FETCH_COLUMN);
            $ids  = array_map('intval', $rows);
            break;

        case 'teacher':
            $st = $pdo->prepare('
                SELECT DISTINCT class_id
                FROM   class_subjects
                WHERE  teacher_id = :uid1
                UNION
                SELECT id AS class_id
                FROM   classes
                WHERE  class_teacher_id = :uid2
            ');
            $st->execute([':uid1' => $uid, ':uid2' => $uid]);
            $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
            break;

        case 'student':
            $st = $pdo->prepare('
                SELECT class_id
                FROM   students
                WHERE  user_id = :uid
                LIMIT  1
            ');
            $st->execute([':uid' => $uid]);
            $classId = $st->fetchColumn();
            $ids = $classId !== false ? [(int) $classId] : [];
            break;

        case 'parent':
            $st = $pdo->prepare('
                SELECT DISTINCT s.class_id
                FROM   parent_student ps
                JOIN   parents        p  ON p.id      = ps.parent_id
                JOIN   students       s  ON s.id      = ps.student_id
                WHERE  p.user_id = :uid
                  AND  s.class_id IS NOT NULL
            ');
            $st->execute([':uid' => $uid]);
            $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
            break;
    }

    sort($ids);
    return array_values(array_unique($ids));
}

// ---------------------------------------------------------------------------
// Per-student scope (stricter than class scope)
// ---------------------------------------------------------------------------

/**
 * Student IDs a student/parent user is limited to.
 *
 *   student → only their own students row
 *   parent  → only children linked through parent_student
 *   others  → null (no per-student restriction; class scope applies)
 *
 * Class scope alone is NOT enough for students and parents: it would let a
 * classmate (or a classmate's parent) read other children's records.
 *
 * @param array{id:int,role:string,...} $user
 * @return int[]|null
 */
function restricted_student_ids(array $user): ?array
{
    require_once __DIR__ . '/db.php';

    $role = $user['role'];
    $uid  = (int) $user['id'];

    if ($role === 'student') {
        $st = db()->prepare('SELECT id FROM students WHERE user_id = :uid');
        $st->execute([':uid' => $uid]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    if ($role === 'parent') {
        $st = db()->prepare('
            SELECT ps.student_id
            FROM   parent_student ps
            JOIN   parents p ON p.id = ps.parent_id
            WHERE  p.user_id = :uid
        ');
        $st->execute([':uid' => $uid]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    return null;
}

/**
 * May this user view this student's record?
 *
 *   principal / admin → yes
 *   teacher           → only students in classes they teach
 *   student           → only themselves
 *   parent            → only their linked children
 *
 * @param array{id:int,role:string,...} $user
 * @param array{id:int|string,class_id:int|string|null,...} $student  Row with at least id and class_id
 */
function can_view_student(array $user, array $student): bool
{
    $restricted = restricted_student_ids($user);
    if ($restricted !== null) {
        return in_array((int) $student['id'], $restricted, true);
    }

    if ($student['class_id'] === null) {
        return false;
    }
    return in_array((int) $student['class_id'], allowed_class_ids($user), true);
}
