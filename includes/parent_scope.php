<?php
/**
 * CASPA School OS – includes/parent_scope.php
 *
 * Parent-module helpers. Every Parent API endpoint uses these so that the
 * "a parent may only see children linked to them" rule lives in ONE place.
 *
 *   parent_require()                    – session + role=parent guard, returns the user
 *   parent_linked_children($user)       – children linked via parent_student (the ONLY source of truth)
 *   parent_requested_child_id()         – reads and validates ?student_id= / POST student_id
 *   parent_resolve_child($user, $reqId) – [children, selected]; 403 if $reqId is not linked
 *   parent_csrf_token()                 – token to embed in pages
 *   parent_csrf_verify()                – call at the top of every state-changing (POST) endpoint
 *
 * Child selection is remembered in the session, but it is re-validated against
 * the database on every request, so a tampered or stale session value can never
 * expose an unlinked child.
 *
 * Depends on: includes/auth.php, includes/db.php, includes/response.php (unchanged).
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/response.php';

const PARENT_SESSION_KEY = 'parent_child';
const PARENT_CSRF_KEY    = 'parent_csrf';

/**
 * Start the session and make sure the caller is a logged-in parent.
 *
 * @return array{id:int,name:string,email:string,role:string}
 */
function parent_require(): array
{
    session_boot();
    require_role('parent');
    return current_user();
}

/**
 * Children linked to this parent account, straight from parent_student.
 *
 * @param  array{id:int,role:string,...} $user
 * @return array<int,array{id:int,class_id:int|null,admission_number:string,name:string,class_name:string}>
 */
function parent_linked_children(array $user): array
{
    static $cache = [];

    $uid = (int) $user['id'];
    if (isset($cache[$uid])) {
        return $cache[$uid];
    }

    $st = db()->prepare('
        SELECT s.id, s.class_id, s.admission_number, u.name,
               c.name AS class_name, c.section AS class_section
        FROM   parent_student ps
        JOIN   parents  p ON p.id = ps.parent_id
        JOIN   students s ON s.id = ps.student_id
        JOIN   users    u ON u.id = s.user_id
        LEFT JOIN classes c ON c.id = s.class_id
        WHERE  p.user_id = :uid
        ORDER  BY u.name ASC, s.id ASC
    ');
    $st->execute([':uid' => $uid]);

    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $rows[] = [
            'id'               => (int) $r['id'],
            'class_id'         => $r['class_id'] !== null ? (int) $r['class_id'] : null,
            'admission_number' => (string) $r['admission_number'],
            'name'             => (string) $r['name'],
            'class_name'       => trim(($r['class_name'] ?? '') . ' - ' . ($r['class_section'] ?? ''), ' -'),
        ];
    }

    return $cache[$uid] = $rows;
}

/**
 * Read the requested child id from ?student_id= (GET) or student_id (POST).
 * Returns null when none was sent. Anything that is not a plain integer → 422.
 */
function parent_requested_child_id(): ?int
{
    $raw = $_GET['student_id'] ?? $_POST['student_id'] ?? '';

    if (!is_string($raw)) {
        json_fail('Invalid student ID.', 422);
    }

    $raw = trim($raw);
    if ($raw === '') {
        return null;
    }
    if (!ctype_digit($raw)) {
        json_fail('Invalid student ID.', 422);
    }

    return (int) $raw;
}

/**
 * Work out which child is selected.
 *
 *   $requested given → must be linked to this parent, otherwise 403.
 *   $requested null  → the child last selected in this session (if still linked),
 *                      otherwise the first linked child.
 *
 * The result is remembered in the session so every Parent page shows the same child.
 *
 * @param  array{id:int,role:string,...} $user
 * @return array{0:array,1:array|null}   [all linked children, selected child or null]
 */
function parent_resolve_child(array $user, ?int $requested = null): array
{
    $children = parent_linked_children($user);
    if (!$children) {
        return [[], null];
    }

    $ids = array_column($children, 'id');

    if ($requested !== null) {
        if (!in_array($requested, $ids, true)) {
            json_fail('Forbidden: you do not have permission to view this student.', 403);
        }
        $chosen = $requested;
    } else {
        $chosen = null;
        $saved  = $_SESSION[PARENT_SESSION_KEY] ?? null;
        if (
            is_array($saved)
            && ($saved['uid'] ?? 0) === (int) $user['id']
            && in_array((int) ($saved['sid'] ?? 0), $ids, true)
        ) {
            $chosen = (int) $saved['sid'];
        }
        $chosen ??= $ids[0];
    }

    $_SESSION[PARENT_SESSION_KEY] = ['uid' => (int) $user['id'], 'sid' => $chosen];

    $selected = $children[0];
    foreach ($children as $c) {
        if ($c['id'] === $chosen) {
            $selected = $c;
            break;
        }
    }

    return [$children, $selected];
}

// ---------------------------------------------------------------------------
// CSRF (for the Parent module's POST endpoints)
// ---------------------------------------------------------------------------

/** Per-session CSRF token. Embed it in the page and send it back as csrf_token. */
function parent_csrf_token(): string
{
    session_boot();

    if (empty($_SESSION[PARENT_CSRF_KEY]) || !is_string($_SESSION[PARENT_CSRF_KEY])) {
        $_SESSION[PARENT_CSRF_KEY] = bin2hex(random_bytes(32));
    }

    return $_SESSION[PARENT_CSRF_KEY];
}

/** Reject the request (403 JSON) unless it carries the session's CSRF token. */
function parent_csrf_verify(): void
{
    session_boot();

    $sent  = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $known = $_SESSION[PARENT_CSRF_KEY] ?? '';

    if (!is_string($sent) || !is_string($known) || $known === '' || !hash_equals($known, $sent)) {
        json_fail('Invalid or missing security token. Please reload the page and try again.', 403);
    }
}