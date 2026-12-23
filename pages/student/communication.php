<?php
/**
 * CASPA School OS – pages/student/communication.php
 *
 * Student Communication / Inbox page.
 * Shows messages sent to the student from teachers and school office.
 * Allows sending messages to class teachers.
 * Uses: messages, users, class_subjects, students
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_login();
require_role('student');

$user = current_user();
$pdo  = db();
$uid  = (int) $user['id'];

// Unread count for badge
$stUnread = $pdo->prepare("
    SELECT COUNT(*) FROM messages
    WHERE receiver_id = :uid AND is_read = 0
");
$stUnread->execute([':uid' => $uid]);
$unreadCount = (int) $stUnread->fetchColumn();

// Inbox messages (latest 50)
$stMsg = $pdo->prepare("
    SELECT m.id, m.sender_id, m.subject, m.body, m.is_read, m.sent_at,
           s.name AS sender_name, s.role AS sender_role
    FROM   messages m
    JOIN   users s ON s.id = m.sender_id
    WHERE  m.receiver_id = :uid
    ORDER  BY m.sent_at DESC
    LIMIT  50
");
$stMsg->execute([':uid' => $uid]);
$messages = $stMsg->fetchAll();

// Mark all as read on page load
$pdo->prepare("UPDATE messages SET is_read = 1 WHERE receiver_id = :uid AND is_read = 0")
    ->execute([':uid' => $uid]);

$pageTitle  = 'Communication';
$pageRole   = 'student';
$activeMenu = 'Communication';

$breadcrumbs = [
    ['label' => 'Home',          'href' => APP_URL . '/pages/student/dashboard.php'],
    ['label' => 'Communication', 'href' => ''],
];

// Role → badge style map
$roleBadgeMap = [
    'teacher'   => ['bg' => 'var(--color-teal-soft)',    'color' => 'var(--color-teal)',    'label' => 'Teacher'],
    'admin'     => ['bg' => 'var(--color-navy-soft)',    'color' => 'var(--color-navy)',    'label' => 'Admin'],
    'principal' => ['bg' => 'var(--color-purple-soft)',  'color' => 'var(--color-purple)',  'label' => 'Principal'],
    'parent'    => ['bg' => 'var(--color-success-soft)', 'color' => 'var(--color-success)', 'label' => 'Parent'],
    'student'   => ['bg' => 'var(--color-blue-soft)',    'color' => 'var(--color-blue)',    'label' => 'Student'],
];

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="mb-1">Communication</h1>
        <p class="caspa-breadcrumb mb-0">Messages from your teachers and school office</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <button type="button" class="btn btn-caspa-primary d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#newMsgModal">
            <i class="bi bi-pencil-square"></i>
            <span>New Message</span>
        </button>
    </div>
</div>

<?php if (empty($messages)): ?>
<!-- Empty state -->
<div class="caspa-card text-center py-5">
    <div class="caspa-coming-soon-icon mx-auto mb-3" style="background:rgba(23,107,135,0.08);color:var(--color-teal);">
        <i class="bi bi-chat-left-dots"></i>
    </div>
    <h3 class="text-navy fw-bold">No Messages Yet</h3>
    <p class="text-muted mb-0">When your teachers or the school office send you a message, it will appear here.</p>
</div>

<?php else: ?>
<!-- Message thread list -->
<div class="d-flex flex-column gap-2" id="messageList">
    <?php foreach ($messages as $msg):
        $badge  = $roleBadgeMap[$msg['sender_role']] ?? $roleBadgeMap['admin'];
        $initials = strtoupper(substr($msg['sender_name'], 0, 1));
        $sentDt = new \DateTime($msg['sent_at']);
        $now    = new \DateTime();
        $diff   = $now->diff($sentDt);
        if ($diff->days === 0) {
            $timeLabel = $sentDt->format('g:i A');
        } elseif ($diff->days === 1) {
            $timeLabel = 'Yesterday';
        } elseif ($diff->days < 7) {
            $timeLabel = $sentDt->format('D');
        } else {
            $timeLabel = $sentDt->format('d M Y');
        }
    ?>
    <div class="caspa-card p-0 overflow-hidden msg-item <?= $msg['is_read'] ? '' : 'border-start border-4 border-teal' ?>"
         style="cursor:pointer;" data-msg-id="<?= (int) $msg['id'] ?>" data-sender-id="<?= (int) $msg['sender_id'] ?>" data-sender-name="<?= htmlspecialchars($msg['sender_name'], ENT_QUOTES) ?>">
        <div class="d-flex gap-0">
            <!-- Avatar column -->
            <div class="d-flex align-items-center justify-content-center flex-shrink-0 px-3" style="width:60px;">
                <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold"
                     style="width:36px;height:36px;font-size:13px;background:<?= $badge['color'] ?>;">
                    <?= htmlspecialchars($initials, ENT_QUOTES) ?>
                </div>
            </div>
            <!-- Content -->
            <div class="flex-grow-1 py-3 pe-3 border-start" style="min-width:0;">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="fw-semibold text-navy" style="font-size:13.5px;">
                            <?= htmlspecialchars($msg['sender_name'], ENT_QUOTES) ?>
                        </span>
                        <span class="badge rounded-pill"
                              style="background:<?= $badge['bg'] ?>;color:<?= $badge['color'] ?>;font-size:10px;">
                            <?= htmlspecialchars($badge['label'], ENT_QUOTES) ?>
                        </span>
                    </div>
                    <span class="text-muted flex-shrink-0" style="font-size:11.5px;"><?= htmlspecialchars($timeLabel, ENT_QUOTES) ?></span>
                </div>
                <div class="fw-medium text-navy mb-1 text-truncate" style="font-size:13.5px;">
                    <?= htmlspecialchars($msg['subject'] ?: '(no subject)', ENT_QUOTES) ?>
                </div>
                <div class="text-muted text-truncate" style="font-size:12.5px;">
                    <?= htmlspecialchars(mb_substr($msg['body'] ?? '', 0, 120), ENT_QUOTES) ?>
                </div>
            </div>
        </div>

        <!-- Expanded body (hidden by default) -->
        <div class="msg-body d-none border-top bg-light px-4 py-3" style="font-size:13.5px;white-space:pre-wrap;line-height:1.65;color:var(--color-text);">
<?= htmlspecialchars($msg['body'] ?? '', ENT_QUOTES) ?>
            <div class="mt-3 pt-2 border-top d-flex justify-content-end">
                <button type="button" class="btn btn-outline-secondary btn-sm reply-btn" data-sender-id="<?= (int) $msg['sender_id'] ?>" data-sender-name="<?= htmlspecialchars($msg['sender_name'], ENT_QUOTES) ?>" data-subject="<?= htmlspecialchars($msg['subject'], ENT_QUOTES) ?>">
                    <i class="bi bi-reply me-1"></i>Reply
                </button>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Compose Modal -->
<div class="modal fade" id="newMsgModal" tabindex="-1" aria-labelledby="newMsgModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy" id="newMsgModalLabel"><i class="bi bi-envelope-plus me-2 text-teal"></i>New Message</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="composeForm">
                <div class="modal-body">
                    <div id="modalAlert" class="alert alert-danger d-none small"></div>

                    <div class="mb-3">
                        <label for="teacherSelect" class="form-label fw-semibold">Select Teacher</label>
                        <select class="form-select caspa-input" id="teacherSelect" required>
                            <option value="">Loading teachers…</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="msgSubject" class="form-label fw-semibold">Subject</label>
                        <input type="text" class="form-control caspa-input" id="msgSubject" placeholder="e.g. Question on Chapter 3 Homework" required maxlength="200">
                    </div>

                    <div class="mb-3">
                        <label for="msgBody" class="form-label fw-semibold">Message</label>
                        <textarea class="form-control caspa-input" id="msgBody" rows="5" placeholder="Write your message here…" required maxlength="5000"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-caspa-primary" id="sendMsgBtn">
                        <i class="bi bi-send me-1"></i>Send Message
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php ob_start(); ?>
$(function () {
    'use strict';

    // Toggle expanded body on click
    $('.msg-item').on('click', function (e) {
        if ($(e.target).closest('.reply-btn').length) return;
        const $body = $(this).find('.msg-body');
        $body.toggleClass('d-none');
    });

    // Populate Teachers in Modal
    api.get('/api/student/messages.php', { action: 'teachers' })
        .then(function (data) {
            const teachers = data.teachers || [];
            const $sel = $('#teacherSelect').empty();
            if (!teachers.length) {
                $sel.append('<option value="">No assigned teachers found</option>');
                return;
            }
            $sel.append('<option value="">-- Choose a teacher --</option>');
            teachers.forEach(function (t) {
                $sel.append($('<option>').val(t.id).text(t.name + ' (' + (t.subject_name || t.role) + ')'));
            });
        })
        .catch(function () {
            $('#teacherSelect').html('<option value="">Could not load teachers</option>');
        });

    // Reply button click
    $(document).on('click', '.reply-btn', function (e) {
        e.stopPropagation();
        const senderId = $(this).data('sender-id');
        const subj = $(this).data('subject');
        $('#teacherSelect').val(senderId);
        $('#msgSubject').val('Re: ' + (subj || ''));
        $('#msgBody').val('').focus();
        const modal = new bootstrap.Modal(document.getElementById('newMsgModal'));
        modal.show();
    });

    // Send Form Submit
    $('#composeForm').on('submit', function (e) {
        e.preventDefault();
        const teacherId = $('#teacherSelect').val();
        const subject = $('#msgSubject').val().trim();
        const body = $('#msgBody').val().trim();
        const $alert = $('#modalAlert').addClass('d-none');
        const $btn = $('#sendMsgBtn').prop('disabled', true);

        api.post('/api/student/messages.php', {
            teacher_id: teacherId,
            subject: subject,
            body: body
        })
        .then(function () {
            ui.showToast('Message sent successfully.', 'success');
            const modalEl = document.getElementById('newMsgModal');
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();
            setTimeout(function () { window.location.reload(); }, 600);
        })
        .catch(function (err) {
            $alert.removeClass('d-none').text(err.message || 'Could not send message.');
        })
        .finally(function () {
            $btn.prop('disabled', false);
        });
    });
});
<?php $inlineJs = ob_get_clean(); ?>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
