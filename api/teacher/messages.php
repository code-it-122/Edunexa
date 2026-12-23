<?php
/**
 * CASPA School OS – api/teacher/messages.php
 *
 * Teacher Communication API:
 *   - GET ?box=inbox|sent      : list messages for the teacher
 *   - GET ?id=N                : get single message detail & mark read
 *   - GET ?recipients=1        : list allowed recipients (parents of taught students, taught students, admins, principal)
 *   - POST { receiver_id, subject, body } : send message
 */

declare(strict_types=1);

header('Content-Type: application/json');

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/response.php';

session_boot();
require_login();
require_role('teacher');

$user = current_user();
$uid  = (int) $user['id'];
$pdo  = db();

// Helper: check teacher's assigned classes
function teacher_class_ids(PDO $pdo, int $uid): array {
    $st = $pdo->prepare('SELECT DISTINCT class_id FROM class_subjects WHERE teacher_id = :uid');
    $st->execute([':uid' => $uid]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// ── GET REQUESTS ─────────────────────────────────────────────────────────────
if ($method === 'GET') {
    // 1. Single Message Detail
    if (isset($_GET['id']) && $_GET['id'] !== '') {
        $msgId = (int) $_GET['id'];
        $st = $pdo->prepare('
            SELECT m.id, m.sender_id, m.receiver_id, m.subject, m.body, m.is_read, m.sent_at,
                   uSender.name AS sender_name, uSender.role AS sender_role,
                   uRecv.name AS receiver_name, uRecv.role AS receiver_role
            FROM messages m
            JOIN users uSender ON uSender.id = m.sender_id
            JOIN users uRecv   ON uRecv.id   = m.receiver_id
            WHERE m.id = :id
            LIMIT 1
        ');
        $st->execute([':id' => $msgId]);
        $msg = $st->fetch();

        if (!$msg) {
            json_fail('Message not found.', 404);
            exit;
        }

        // Security check: teacher must be sender or receiver
        $isSender   = ((int) $msg['sender_id'] === $uid);
        $isReceiver = ((int) $msg['receiver_id'] === $uid);

        if (!$isSender && !$isReceiver) {
            json_fail('Access denied to this message.', 403);
            exit;
        }

        // Mark as read if teacher is the receiver
        if ($isReceiver && (int)$msg['is_read'] === 0) {
            $up = $pdo->prepare('UPDATE messages SET is_read = 1 WHERE id = :id');
            $up->execute([':id' => $msgId]);
            $msg['is_read'] = 1;
        }

        json_ok([
            'message'        => $msg,
            'i_am_receiver'  => $isReceiver,
        ]);
        exit;
    }

    // 2. Recipients list
    if (isset($_GET['recipients'])) {
        $cids = teacher_class_ids($pdo, $uid);
        $recipients = [];

        // School Leadership (Principal & Admins)
        $stLead = $pdo->query("SELECT id, name, role FROM users WHERE role IN ('principal', 'admin') AND is_active = 1 ORDER BY role, name");
        foreach ($stLead->fetchAll() as $r) {
            $recipients[] = [
                'id'     => (int) $r['id'],
                'name'   => $r['name'],
                'detail' => ucfirst($r['role']) . ' (Leadership)'
            ];
        }

        if (!empty($cids)) {
            $inClause = implode(',', array_fill(0, count($cids), '?'));

            // Parents of students in taught classes
            $stParents = $pdo->prepare("
                SELECT DISTINCT uParent.id, uParent.name,
                       GROUP_CONCAT(DISTINCT CONCAT(uStudent.name, ' (', c.name, ' ', c.section, ')') SEPARATOR ', ') AS children_info
                FROM parent_student ps
                JOIN parents p ON p.id = ps.parent_id
                JOIN users uParent ON uParent.id = p.user_id
                JOIN students s ON s.id = ps.student_id
                JOIN users uStudent ON uStudent.id = s.user_id
                JOIN classes c ON c.id = s.class_id
                WHERE s.class_id IN ($inClause) AND uParent.is_active = 1
                GROUP BY uParent.id
                ORDER BY uParent.name ASC
            ");
            $stParents->execute($cids);
            foreach ($stParents->fetchAll() as $r) {
                $recipients[] = [
                    'id'     => (int) $r['id'],
                    'name'   => $r['name'],
                    'detail' => 'Parent of ' . $r['children_info']
                ];
            }

            // Students in taught classes
            $stStudents = $pdo->prepare("
                SELECT u.id, u.name, c.name AS class_name, c.section
                FROM students s
                JOIN users u ON u.id = s.user_id
                JOIN classes c ON c.id = s.class_id
                WHERE s.class_id IN ($inClause) AND u.is_active = 1
                ORDER BY u.name ASC
            ");
            $stStudents->execute($cids);
            foreach ($stStudents->fetchAll() as $r) {
                $recipients[] = [
                    'id'     => (int) $r['id'],
                    'name'   => $r['name'],
                    'detail' => 'Student (' . $r['class_name'] . ' ' . $r['section'] . ')'
                ];
            }
        }

        json_ok(['recipients' => $recipients]);
        exit;
    }

    // 3. Message List (inbox vs sent)
    $box = ($_GET['box'] ?? 'inbox') === 'sent' ? 'sent' : 'inbox';

    // Unread count
    $stUnread = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE receiver_id = :uid AND is_read = 0');
    $stUnread->execute([':uid' => $uid]);
    $unreadCount = (int) $stUnread->fetchColumn();

    if ($box === 'inbox') {
        $stList = $pdo->prepare('
            SELECT m.id, m.subject, m.body, m.is_read, m.sent_at,
                   uSender.name AS other_name, uSender.role AS other_role
            FROM messages m
            JOIN users uSender ON uSender.id = m.sender_id
            WHERE m.receiver_id = :uid
            ORDER BY m.sent_at DESC
            LIMIT 50
        ');
        $stList->execute([':uid' => $uid]);
    } else {
        $stList = $pdo->prepare('
            SELECT m.id, m.subject, m.body, 1 AS is_read, m.sent_at,
                   uRecv.name AS other_name, uRecv.role AS other_role
            FROM messages m
            JOIN users uRecv ON uRecv.id = m.receiver_id
            WHERE m.sender_id = :uid
            ORDER BY m.sent_at DESC
            LIMIT 50
        ');
        $stList->execute([':uid' => $uid]);
    }

    $messages = [];
    foreach ($stList->fetchAll() as $row) {
        $body = (string)($row['body'] ?? '');
        $snippet = mb_strlen($body) > 75 ? mb_substr($body, 0, 72) . '…' : $body;
        $messages[] = [
            'id'         => (int) $row['id'],
            'other_name' => $row['other_name'] . ' (' . ucfirst($row['other_role'] ?? '') . ')',
            'subject'    => $row['subject'] ?: '(no subject)',
            'snippet'    => $snippet,
            'is_read'    => (bool) $row['is_read'],
            'sent_at'    => $row['sent_at'],
        ];
    }

    json_ok([
        'box'      => $box,
        'unread'   => $unreadCount,
        'messages' => $messages,
    ]);
    exit;
}

// ── POST: Send Message ───────────────────────────────────────────────────────
if ($method === 'POST') {
    $rawInput   = file_get_contents('php://input');
    $jsonInput  = json_decode($rawInput, true);
    $receiverId = (int) ($jsonInput['receiver_id'] ?? $_POST['receiver_id'] ?? 0);
    $subject    = trim((string) ($jsonInput['subject'] ?? $_POST['subject'] ?? ''));
    $body       = trim((string) ($jsonInput['body'] ?? $_POST['body'] ?? ''));

    if (!$receiverId) {
        json_fail('Please select a recipient.', 422);
        exit;
    }
    if ($subject === '') {
        json_fail('Please enter a subject.', 422);
        exit;
    }
    if ($body === '') {
        json_fail('Please enter a message body.', 422);
        exit;
    }
    if (mb_strlen($subject) > 200) {
        json_fail('Subject cannot exceed 200 characters.', 422);
        exit;
    }
    if (mb_strlen($body) > 5000) {
        json_fail('Message cannot exceed 5000 characters.', 422);
        exit;
    }

    // Check receiver exists & is active
    $stRecv = $pdo->prepare('SELECT id, name, role FROM users WHERE id = :id AND is_active = 1 LIMIT 1');
    $stRecv->execute([':id' => $receiverId]);
    $receiver = $stRecv->fetch();

    if (!$receiver) {
        json_fail('Recipient not found or inactive.', 404);
        exit;
    }

    // Optional student_id tag if receiver is parent or student
    $studentIdTag = null;
    if ($receiver['role'] === 'student') {
        $stSid = $pdo->prepare('SELECT id FROM students WHERE user_id = :uid LIMIT 1');
        $stSid->execute([':uid' => $receiverId]);
        $studentIdTag = $stSid->fetchColumn() ?: null;
    }

    $ins = $pdo->prepare('
        INSERT INTO messages (sender_id, receiver_id, student_id, subject, body, is_read, sent_at)
        VALUES (:sid, :rid, :stid, :subj, :body, 0, NOW())
    ');
    $ins->execute([
        ':sid'  => $uid,
        ':rid'  => $receiverId,
        ':stid' => $studentIdTag,
        ':subj' => $subject,
        ':body' => $body,
    ]);

    json_ok([
        'message_id' => (int) $pdo->lastInsertId(),
        'sent_to'    => $receiver['name'],
    ]);
    exit;
}

json_fail('Method not allowed.', 405);
