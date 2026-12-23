<?php
/**
 * CASPA School OS – api/student/messages.php
 *
 * Student Messaging API:
 *   - GET ?action=teachers   : list of teachers teaching this student's class
 *   - POST action=send       : send a message to a teacher
 */

declare(strict_types=1);

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/response.php';

session_boot();
require_login();
require_role('student');

$user = current_user();
$uid  = (int) $user['id'];
$pdo  = db();

// Resolve student record
$stStudent = $pdo->prepare("
    SELECT s.id AS student_id, s.class_id, c.name AS class_name
    FROM   students s
    JOIN   classes c ON c.id = s.class_id
    WHERE  s.user_id = :uid
    LIMIT  1
");
$stStudent->execute([':uid' => $uid]);
$student = $stStudent->fetch();

if (!$student) {
    json_fail('Student record not found.', 404);
    exit;
}

$studentId = (int) $student['student_id'];
$classId   = (int) $student['class_id'];

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $action = $_GET['action'] ?? 'teachers';

    if ($action === 'teachers') {
        // List teachers assigned to this student's class
        $stTch = $pdo->prepare("
            SELECT DISTINCT u.id, u.name, u.role, s.name AS subject_name
            FROM   class_subjects cs
            JOIN   subjects s ON s.id = cs.subject_id
            JOIN   users u ON u.id = cs.teacher_id
            WHERE  cs.class_id = :cid AND u.is_active = 1
            ORDER  BY u.name ASC
        ");
        $stTch->execute([':cid' => $classId]);
        $teachers = $stTch->fetchAll();

        json_ok(['teachers' => $teachers]);
        exit;
    }

    json_fail('Unknown action.', 400);
    exit;
}

if ($method === 'POST') {
    $rawInput   = file_get_contents('php://input');
    $jsonInput  = json_decode($rawInput, true);
    $receiverId = (int) ($jsonInput['teacher_id'] ?? $_POST['teacher_id'] ?? 0);
    $subject    = trim((string) ($jsonInput['subject'] ?? $_POST['subject'] ?? ''));
    $body       = trim((string) ($jsonInput['body'] ?? $_POST['body'] ?? ''));

    if (!$receiverId) {
        json_fail('Please select a recipient teacher.', 422);
        exit;
    }
    if ($subject === '') {
        json_fail('Please enter a message subject.', 422);
        exit;
    }
    if ($body === '') {
        json_fail('Please enter message content.', 422);
        exit;
    }
    if (mb_strlen($subject) > 200) {
        json_fail('Subject cannot exceed 200 characters.', 422);
        exit;
    }
    if (mb_strlen($body) > 5000) {
        json_fail('Message content cannot exceed 5000 characters.', 422);
        exit;
    }

    // Verify recipient is a valid teacher or staff
    $stCheck = $pdo->prepare("
        SELECT id, name FROM users
        WHERE id = :rid AND role IN ('teacher', 'admin', 'principal') AND is_active = 1
        LIMIT 1
    ");
    $stCheck->execute([':rid' => $receiverId]);
    $recipient = $stCheck->fetch();

    if (!$recipient) {
        json_fail('Invalid recipient teacher.', 403);
        exit;
    }

    // Insert message
    $stIns = $pdo->prepare("
        INSERT INTO messages (sender_id, receiver_id, student_id, subject, body, is_read, sent_at)
        VALUES (:sid, :rid, :stid, :subj, :body, 0, NOW())
    ");
    $stIns->execute([
        ':sid'  => $uid,
        ':rid'  => $receiverId,
        ':stid' => $studentId,
        ':subj' => $subject,
        ':body' => $body,
    ]);

    json_ok([
        'message_id'     => (int) $pdo->lastInsertId(),
        'recipient_name' => $recipient['name'],
    ]);
    exit;
}

json_fail('Method not allowed.', 405);
