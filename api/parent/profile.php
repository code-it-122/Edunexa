<?php
/**
 * CASPA School OS – api/parent/profile.php
 *
 * GET                      the logged-in parent's own profile + linked children.
 * POST action=update (CSRF) phone, occupation  (the only fields a parent may edit).
 *
 * Name and e-mail are managed by the school and are read-only here.
 * Only the session user's own `parents` row is ever read or written; no id is accepted from the browser.
 * Linked children come from parent_student; other parents' details are never returned.
 */

declare(strict_types=1);

header('Content-Type: application/json');

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/parent_scope.php';

$user = parent_require();
$pdo  = db();
$uid  = (int) $user['id'];

/** Current profile payload for this user. */
function profile_payload(PDO $pdo, array $user): array
{
    $uid = (int) $user['id'];

    $st = $pdo->prepare('
        SELECT u.name, u.email, p.phone, p.occupation
        FROM   users u
        LEFT JOIN parents p ON p.user_id = u.id
        WHERE  u.id = :uid
        LIMIT  1
    ');
    $st->execute([':uid' => $uid]);
    $me = $st->fetch() ?: ['name' => $user['name'], 'email' => $user['email'], 'phone' => null, 'occupation' => null];

    // relation (father / mother / guardian ...) per linked child
    $st = $pdo->prepare('
        SELECT ps.student_id, ps.relation
        FROM   parent_student ps
        JOIN   parents p ON p.id = ps.parent_id
        WHERE  p.user_id = :uid
    ');
    $st->execute([':uid' => $uid]);
    $relations = [];
    foreach ($st->fetchAll() as $r) {
        $relations[(int) $r['student_id']] = (string) $r['relation'];
    }

    $children = [];
    foreach (parent_linked_children($user) as $c) {
        $children[] = [
            'id'               => $c['id'],
            'name'             => $c['name'],
            'class_name'       => $c['class_name'],
            'admission_number' => $c['admission_number'],
            'relation'         => $relations[$c['id']] ?? 'guardian',
        ];
    }

    return [
        'name'       => (string) $me['name'],
        'email'      => (string) $me['email'],
        'phone'      => $me['phone'] !== null ? (string) $me['phone'] : '',
        'occupation' => $me['occupation'] !== null ? (string) $me['occupation'] : '',
        'children'   => $children,
    ];
}

// ── GET ──────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    json_ok(profile_payload($pdo, $user));
}

// ── POST ─────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    parent_csrf_verify();

    $action = $_POST['action'] ?? '';
    if ($action !== 'update') {
        json_fail('Unknown action.', 422);
    }

    $in = validate_input([
        'phone'      => 'max:30',
        'occupation' => 'max:100',
    ]);

    $phone      = $in['phone'];
    $occupation = $in['occupation'];

    if ($phone !== '' && !preg_match('/^[0-9+\-() ]{6,30}$/', $phone)) {
        json_fail('Phone may contain only digits, spaces and + - ( ), and must be at least 6 characters.', 422);
    }

    // parents.user_id is UNIQUE, so this updates the parent's own row (or creates it if it is missing)
    $st = $pdo->prepare('
        INSERT INTO parents (user_id, phone, occupation)
        VALUES (:uid, :phone, :occupation)
        ON DUPLICATE KEY UPDATE phone = VALUES(phone), occupation = VALUES(occupation)
    ');
    $st->execute([
        ':uid'        => $uid,
        ':phone'      => $phone !== '' ? $phone : null,
        ':occupation' => $occupation !== '' ? $occupation : null,
    ]);

    json_ok(profile_payload($pdo, $user));
}

json_fail('Method not allowed.', 405);