<?php
/**
 * CASPA School OS – api/parent/messages.php
 *
 * Parent <-> school staff messaging, on top of the existing `messages` table
 * (+ the optional messages.student_id tag added by
 *  database/migrations/2026_10_29_messages_student_tag.sql).
 *
 * A conversation = this parent + ONE staff member (teacher/admin/principal)
 * + ONE linked child (or "general" when the messages carry no valid child tag).
 *
 * GET  ?action=conversations              list of this parent's conversations
 * GET  ?action=thread&staff_id=&student_id=   messages of one conversation
 * GET  ?action=recipients                 linked children + the teachers the parent may start a conversation with
 * POST action=send       (CSRF)  staff_id, student_id, [subject], body
 * POST action=mark_read  (CSRF)  staff_id, student_id
 *
 * Security (all enforced here, never in the browser):
 *   - parent role required on every request; everything is scoped to the session user id
 *   - a conversation can only ever contain messages where the parent is sender or receiver
 *   - the other party must be an (active) staff user; other parents/students are never listed
 *   - student_id must be linked to this parent (parent_student) or the request is 403
 *   - NEW conversations: the staff member must teach the child's class (class_subjects / class teacher)
 *   - REPLIES: allowed only inside a conversation that already exists
 *   - a message tagged with a child that is NOT linked to this parent is shown as "general"
 *     (the other child's name is never revealed)
 *   - only name + role of staff are returned (no email / phone)
 *   - prepared statements only; body <= 5000, subject <= 200; max 20 messages per hour
 */

declare(strict_types=1);

header('Content-Type: application/json');

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/parent_scope.php';

const MSG_STAFF_ROLES  = ['teacher', 'admin', 'principal'];
const MSG_MAX_BODY     = 5000;
const MSG_MAX_SUBJECT  = 200;
const MSG_HOURLY_LIMIT = 20;

// ── helpers ──────────────────────────────────────────────────────────────────

/** Has the optional messages.student_id column been added yet? */
function msg_schema_ready(PDO $pdo): bool
{
    $st = $pdo->query("
        SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'messages' AND COLUMN_NAME = 'student_id'
    ");
    return (int) $st->fetchColumn() === 1;
}

/** "?, ?, ?" for the staff roles. */
function msg_role_placeholders(): string
{
    return implode(', ', array_fill(0, count(MSG_STAFF_ROLES), '?'));
}

/** A staff user by id (name + role only). Null if not found / not staff / (optionally) inactive. */
function msg_partner(PDO $pdo, int $id, bool $activeOnly): ?array
{
    $sql = 'SELECT id, name, role FROM users WHERE id = ? AND role IN (' . msg_role_placeholders() . ')'
         . ($activeOnly ? ' AND is_active = 1' : '') . ' LIMIT 1';
    $st = $pdo->prepare($sql);
    $st->execute(array_merge([$id], MSG_STAFF_ROLES));
    $row = $st->fetch();

    return $row ? ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'role' => (string) $row['role']] : null;
}

/**
 * Teachers this parent may START a conversation with, per linked child:
 *   subject teachers of the child's class + the class teacher.
 *
 * @param  array $children  from parent_linked_children()
 * @return array<int,array<int,array{id:int,name:string,roles:string[]}>>  [child_id => [staff_id => entry]]
 */
function msg_recipients(PDO $pdo, array $children): array
{
    $classIds = [];
    foreach ($children as $c) {
        if ($c['class_id'] !== null) {
            $classIds[$c['class_id']] = true;
        }
    }
    $classIds = array_keys($classIds);
    if (!$classIds) {
        return [];
    }

    $in      = implode(',', array_fill(0, count($classIds), '?'));
    $byClass = [];   // class_id => staff_id => entry

    $st = $pdo->prepare("
        SELECT cs.class_id, u.id AS staff_id, u.name, sub.name AS subject_name
        FROM   class_subjects cs
        JOIN   users    u   ON u.id   = cs.teacher_id
        JOIN   subjects sub ON sub.id = cs.subject_id
        WHERE  cs.class_id IN ($in) AND u.role = 'teacher' AND u.is_active = 1
    ");
    $st->execute($classIds);
    foreach ($st->fetchAll() as $r) {
        $cid = (int) $r['class_id'];
        $sid = (int) $r['staff_id'];
        $byClass[$cid][$sid] ??= ['id' => $sid, 'name' => (string) $r['name'], 'roles' => []];
        $byClass[$cid][$sid]['roles'][] = (string) $r['subject_name'];
    }

    $st = $pdo->prepare("
        SELECT c.id AS class_id, u.id AS staff_id, u.name
        FROM   classes c
        JOIN   users u ON u.id = c.class_teacher_id
        WHERE  c.id IN ($in) AND u.role = 'teacher' AND u.is_active = 1
    ");
    $st->execute($classIds);
    foreach ($st->fetchAll() as $r) {
        $cid = (int) $r['class_id'];
        $sid = (int) $r['staff_id'];
        $byClass[$cid][$sid] ??= ['id' => $sid, 'name' => (string) $r['name'], 'roles' => []];
        array_unshift($byClass[$cid][$sid]['roles'], 'Class teacher');
    }

    $out = [];
    foreach ($children as $c) {
        $out[$c['id']] = $c['class_id'] !== null ? ($byClass[$c['class_id']] ?? []) : [];
    }
    return $out;
}

/**
 * SQL fragment + params restricting messages (alias m) to one conversation's child.
 *   $childId given → that child.
 *   null           → "general": no tag, or a tag that is NOT one of this parent's children.
 *
 * @param int[]  $linkedIds
 * @param array  $params     positional params are appended here
 */
function msg_child_filter(?int $childId, array $linkedIds, array &$params): string
{
    if ($childId !== null) {
        $params[] = $childId;
        return ' AND m.student_id = ?';
    }
    if (!$linkedIds) {
        return ' AND m.student_id IS NULL';
    }
    foreach ($linkedIds as $id) {
        $params[] = $id;
    }
    return ' AND (m.student_id IS NULL OR m.student_id NOT IN (' . implode(',', array_fill(0, count($linkedIds), '?')) . '))';
}

/** Does a conversation (this parent + this staff user + this child scope) already have messages? */
function msg_thread_exists(PDO $pdo, int $me, int $staffId, ?int $childId, array $linkedIds): bool
{
    $params = [$me, $staffId, $staffId, $me];
    $sql    = 'SELECT 1 FROM messages m WHERE ((m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?))'
            . msg_child_filter($childId, $linkedIds, $params) . ' LIMIT 1';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return (bool) $st->fetchColumn();
}

/** May this parent send to this staff user about this child? */
function msg_can_send(PDO $pdo, int $me, int $staffId, ?int $childId, array $recipients, array $linkedIds): bool
{
    if ($childId !== null && isset($recipients[$childId][$staffId])) {
        return true;                                   // teacher of the child's class
    }
    return msg_thread_exists($pdo, $me, $staffId, $childId, $linkedIds);   // reply in an existing conversation
}

/** Read a positive integer from GET/POST, or 0. */
function msg_int(string $key): int
{
    $raw = $_GET[$key] ?? $_POST[$key] ?? '';
    return (is_string($raw) && ctype_digit($raw)) ? (int) $raw : 0;
}

// ── bootstrap ────────────────────────────────────────────────────────────────

$user = parent_require();
$pdo  = db();
$me   = (int) $user['id'];

if (!msg_schema_ready($pdo)) {
    json_fail('Messaging is not set up yet. Please ask the administrator to run the messaging database migration.', 503);
}

$children  = parent_linked_children($user);
$linkedIds = array_column($children, 'id');
$childById = [];
foreach ($children as $c) {
    $childById[$c['id']] = $c;
}

$method = $_SERVER['REQUEST_METHOD'];

// ═════════════════════════════════ GET ══════════════════════════════════════
if ($method === 'GET') {
    $action = $_GET['action'] ?? 'conversations';
    if (!is_string($action)) {
        json_fail('Invalid action.', 422);
    }

    // ── recipients ───────────────────────────────────────────────────────────
    if ($action === 'recipients') {
        $map = msg_recipients($pdo, $children);
        $out = [];
        foreach ($children as $c) {
            $staff = array_values($map[$c['id']] ?? []);
            usort($staff, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));
            $out[] = [
                'child_id'   => $c['id'],
                'child_name' => $c['name'],
                'class_name' => $c['class_name'],
                'staff'      => $staff,
            ];
        }
        json_ok(['children' => $out]);
    }

    // ── conversations ────────────────────────────────────────────────────────
    if ($action === 'conversations') {
        $st = $pdo->prepare('
            SELECT m.id, m.sender_id, m.receiver_id, m.student_id, m.subject, m.body, m.is_read, m.sent_at,
                   pu.id AS partner_id, pu.name AS partner_name, pu.role AS partner_role
            FROM   messages m
            JOIN   users pu ON pu.id = IF(m.sender_id = :me1, m.receiver_id, m.sender_id)
            WHERE  (m.sender_id = :me2 OR m.receiver_id = :me3)
              AND  pu.id <> :me4
              AND  pu.role IN (\'teacher\', \'admin\', \'principal\')
            ORDER  BY m.id DESC
            LIMIT  1000
        ');
        $st->execute([':me1' => $me, ':me2' => $me, ':me3' => $me, ':me4' => $me]);

        $convs = [];   // key => conversation (first row seen = latest message)
        foreach ($st->fetchAll() as $r) {
            $tag     = $r['student_id'] !== null ? (int) $r['student_id'] : null;
            $childId = ($tag !== null && isset($childById[$tag])) ? $tag : null;   // unlinked tag → general
            $key     = $r['partner_id'] . ':' . ($childId ?? 0);

            if (!isset($convs[$key])) {
                $body = preg_replace('/\s+/u', ' ', (string) $r['body']) ?? '';
                $convs[$key] = [
                    'staff_id'     => (int) $r['partner_id'],
                    'staff_name'   => (string) $r['partner_name'],
                    'staff_role'   => (string) $r['partner_role'],
                    'child_id'     => $childId,
                    'child_name'   => $childId !== null ? $childById[$childId]['name'] : null,
                    'last_subject' => (string) $r['subject'],
                    'last_preview' => mb_strimwidth($body, 0, 110, '…', 'UTF-8'),
                    'last_at'      => (string) $r['sent_at'],
                    'last_from_me' => (int) $r['sender_id'] === $me,
                    'unread'       => 0,
                ];
            }
            if ((int) $r['receiver_id'] === $me && (int) $r['is_read'] === 0) {
                $convs[$key]['unread']++;
            }
        }

        json_ok(['conversations' => array_values($convs)]);
    }

    // ── thread ───────────────────────────────────────────────────────────────
    if ($action === 'thread') {
        $staffId = msg_int('staff_id');
        if ($staffId <= 0) {
            json_fail('A valid staff member is required.', 422);
        }

        $childId = parent_requested_child_id();
        if ($childId !== null && !isset($childById[$childId])) {
            json_fail('Forbidden: you do not have permission to view this student.', 403);
        }

        $partner = msg_partner($pdo, $staffId, false);
        if ($partner === null) {
            json_fail('Conversation not found.', 404);
        }

        $params = [$me, $staffId, $staffId, $me];
        $sql    = 'SELECT m.id, m.sender_id, m.subject, m.body, m.is_read, m.sent_at
                   FROM messages m
                   WHERE ((m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?))'
                . msg_child_filter($childId, $linkedIds, $params)
                . ' ORDER BY m.id DESC LIMIT 200';
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = array_reverse($st->fetchAll());

        $recipients = msg_recipients($pdo, $children);
        $canReply   = $partner['id'] > 0
            && msg_partner($pdo, $staffId, true) !== null
            && msg_can_send($pdo, $me, $staffId, $childId, $recipients, $linkedIds);

        if (!$rows && !$canReply) {
            json_fail('Conversation not found.', 404);
        }

        $messages = [];
        foreach ($rows as $r) {
            $messages[] = [
                'id'      => (int) $r['id'],
                'mine'    => (int) $r['sender_id'] === $me,
                'subject' => (string) $r['subject'],
                'body'    => (string) $r['body'],
                'is_read' => (int) $r['is_read'] === 1,
                'sent_at' => (string) $r['sent_at'],
            ];
        }

        json_ok([
            'partner'   => $partner,
            'child'     => $childId !== null
                ? ['id' => $childId, 'name' => $childById[$childId]['name'], 'class_name' => $childById[$childId]['class_name']]
                : null,
            'messages'  => $messages,
            'can_reply' => $canReply,
        ]);
    }

    json_fail('Unknown action.', 422);
}

// ═════════════════════════════════ POST ═════════════════════════════════════
if ($method === 'POST') {
    parent_csrf_verify();

    $action = $_POST['action'] ?? '';
    if (!is_string($action)) {
        json_fail('Invalid action.', 422);
    }

    // ── send ─────────────────────────────────────────────────────────────────
    if ($action === 'send') {
        $in = validate_input([
            'staff_id' => 'required|int',
            'subject'  => 'max:' . MSG_MAX_SUBJECT,
            'body'     => 'required|max:' . MSG_MAX_BODY,
        ]);
        $staffId = (int) $in['staff_id'];
        $body    = $in['body'];
        $subject = $in['subject'];

        $childId = parent_requested_child_id();
        if ($childId !== null && !isset($childById[$childId])) {
            json_fail('Forbidden: you do not have permission to message about this student.', 403);
        }

        $partner = msg_partner($pdo, $staffId, true);
        if ($partner === null) {
            json_fail('That staff member cannot receive messages.', 403);
        }

        $recipients = msg_recipients($pdo, $children);
        if (!msg_can_send($pdo, $me, $staffId, $childId, $recipients, $linkedIds)) {
            json_fail(
                $childId === null
                    ? 'Please choose which child your message is about.'
                    : 'You can only start a conversation with a teacher of your child\'s class.',
                $childId === null ? 422 : 403
            );
        }

        // Rate limit
        $st = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE sender_id = :me AND sent_at > (NOW() - INTERVAL 1 HOUR)');
        $st->execute([':me' => $me]);
        if ((int) $st->fetchColumn() >= MSG_HOURLY_LIMIT) {
            json_fail('You have sent too many messages in the last hour. Please try again later.', 429);
        }

        // Subject: new conversation needs one; a reply inherits "Re: <last subject>".
        if ($subject === '') {
            $params = [$me, $staffId, $staffId, $me];
            $sql    = 'SELECT m.subject FROM messages m
                       WHERE ((m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?))'
                    . msg_child_filter($childId, $linkedIds, $params)
                    . ' ORDER BY m.id DESC LIMIT 1';
            $st = $pdo->prepare($sql);
            $st->execute($params);
            $last = $st->fetchColumn();
            if ($last === false) {
                json_fail('A subject is required for a new conversation.', 422);
            }
            $last    = (string) $last;
            $subject = stripos($last, 'Re: ') === 0 ? $last : 'Re: ' . $last;
            $subject = mb_substr($subject, 0, MSG_MAX_SUBJECT, 'UTF-8');
        }

        $st = $pdo->prepare('
            INSERT INTO messages (sender_id, receiver_id, student_id, subject, body, is_read)
            VALUES (:sender, :receiver, :student, :subject, :body, 0)
        ');
        $st->execute([
            ':sender'   => $me,
            ':receiver' => $staffId,
            ':student'  => $childId,
            ':subject'  => $subject,
            ':body'     => $body,
        ]);

        json_ok([
            'id'       => (int) $pdo->lastInsertId(),
            'staff_id' => $staffId,
            'child_id' => $childId,
            'message'  => 'Message sent.',
        ], 201);
    }

    // ── mark_read ────────────────────────────────────────────────────────────
    if ($action === 'mark_read') {
        $staffId = msg_int('staff_id');
        if ($staffId <= 0) {
            json_fail('A valid staff member is required.', 422);
        }

        $childId = parent_requested_child_id();
        if ($childId !== null && !isset($childById[$childId])) {
            json_fail('Forbidden: you do not have permission to view this student.', 403);
        }

        $params = [$me, $staffId];
        $sql    = 'UPDATE messages m SET m.is_read = 1
                   WHERE m.receiver_id = ? AND m.sender_id = ? AND m.is_read = 0'
                . msg_child_filter($childId, $linkedIds, $params);
        $st = $pdo->prepare($sql);
        $st->execute($params);

        json_ok(['updated' => $st->rowCount()]);
    }

    json_fail('Unknown action.', 422);
}

json_fail('Method not allowed.', 405);