<?php
/**
 * CASPA School OS – api/auth/login.php
 *
 * POST  email, password
 * Returns { ok: true, data: { redirect: "/pages/teacher/dashboard.php" } }
 *         { ok: false, error: "..." }
 *
 * Throttle: 5 failed attempts per session → 30-second lock.
 */

declare(strict_types=1);

header('Content-Type: application/json');

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';

session_boot();

// ── Only accept POST ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('Method not allowed.', 405);
}

// ── Validate input ──────────────────────────────────────────────────────────
$fields = validate_input([
    'email'    => 'required|email',
    'password' => 'required',
]);

$email    = strtolower($fields['email']);
$password = $fields['password'];
$ip       = substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
$pdo      = db();

// ── DB-backed Throttle check (email + IP: 5 failed attempts per 15 minutes) ─
$maxTries   = 5;
$windowMins = 15;
$thSt = $pdo->prepare("
    SELECT COUNT(*) AS cnt
    FROM login_attempts
    WHERE email = :email
      AND ip_address = :ip
      AND success = 0
      AND attempt_time >= (NOW() - INTERVAL {$windowMins} MINUTE)
");
$thSt->execute([':email' => $email, ':ip' => $ip]);
if ((int) $thSt->fetchColumn() >= $maxTries) {
    json_fail("Too many failed login attempts. Please wait {$windowMins} minutes and try again.", 429);
}

// ── Look up user ────────────────────────────────────────────────────────────
$st = $pdo->prepare('SELECT id, name, email, password_hash, role, is_active FROM users WHERE email = :email LIMIT 1');
$st->execute([':email' => $email]);
$user = $st->fetch();

// Generic message – same for wrong email OR wrong password (prevents enumeration)
$genericError = 'Invalid email or password.';

if (!$user || !password_verify($password, $user['password_hash'])) {
    $pdo->prepare('INSERT INTO login_attempts (email, ip_address, success) VALUES (:email, :ip, 0)')
        ->execute([':email' => $email, ':ip' => $ip]);
    json_fail($genericError, 401);
}

if (!(bool) $user['is_active']) {
    json_fail('Your account has been deactivated. Please contact your administrator.', 403);
}

// ── Success – log success, clear recent failures for email+IP, write session ─
$pdo->prepare('INSERT INTO login_attempts (email, ip_address, success) VALUES (:email, :ip, 1)')
    ->execute([':email' => $email, ':ip' => $ip]);

$_SESSION['login_attempts']  = 0;
$_SESSION['login_locked_at'] = 0;

login_user($user);   // writes session + session_regenerate_id(true)

// ── Role → redirect URL ─────────────────────────────────────────────────────
$redirectMap = [
    'principal' => '/pages/principal/dashboard.php',
    'admin'     => '/pages/admin/dashboard.php',
    'teacher'   => '/pages/teacher/dashboard.php',
    'student'   => '/pages/student/dashboard.php',
    'parent'    => '/pages/parent/dashboard.php',
];

$redirect = APP_URL . ($redirectMap[$user['role']] ?? '/');

json_ok(['redirect' => $redirect]);
