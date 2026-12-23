<?php
/**
 * CASPA School OS – pages/parent/messages.php
 *
 * Parent <-> teacher messaging UI. Role check here; all data and every
 * authorization decision comes from api/parent/messages.php.
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/parent_scope.php';   // loads auth, db, response

session_boot();
require_role('parent');

$user      = current_user();
$pageTitle = 'Messages';
$pageRole  = 'parent';
$activeMenu = 'Messages';
$csrf      = parent_csrf_token();

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="mb-1">Messages</h1>
        <p class="caspa-breadcrumb mb-0">Talk to your child's teachers.</p>
    </div>
    <button type="button" id="newMsgBtn" class="btn btn-caspa-primary" data-bs-toggle="modal" data-bs-target="#newMsgModal">
        <i class="bi bi-pencil-square me-1"></i>New message
    </button>
</div>

<div id="stateContainer" class="p-5 text-center d-none"></div>

<div class="row g-3" id="msgLayout">
    <!-- Conversation list -->
    <div class="col-12 col-lg-4">
        <div class="caspa-card p-0 overflow-hidden h-100">
            <div class="p-3 border-bottom bg-white d-flex align-items-center gap-2">
                <i class="bi bi-chat-dots text-navy fs-5"></i>
                <h2 class="h6 mb-0 text-navy fw-bold">Conversations</h2>
            </div>
            <div id="convList" style="max-height: 65vh; overflow-y: auto;"></div>
        </div>
    </div>

    <!-- Thread -->
    <div class="col-12 col-lg-8">
        <div class="caspa-card p-0 overflow-hidden d-flex flex-column" style="min-height: 420px;">
            <div id="threadHeader" class="p-3 border-bottom bg-white d-none"></div>
            <div id="threadBody" class="p-3 flex-grow-1" style="max-height: 55vh; overflow-y: auto; background-color: var(--color-surface);"></div>
            <div id="composer" class="p-3 border-top bg-white d-none">
                <label for="replyBody" class="visually-hidden">Reply</label>
                <textarea id="replyBody" class="form-control caspa-input mb-2" rows="3" maxlength="5000" placeholder="Write a reply…"></textarea>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-muted small">Ctrl + Enter to send</span>
                    <button type="button" id="replyBtn" class="btn btn-caspa-primary btn-sm">
                        <i class="bi bi-send me-1"></i>Send reply
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- New message modal -->
<div class="modal fade" id="newMsgModal" tabindex="-1" aria-labelledby="newMsgTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5 text-navy" id="newMsgTitle">New message</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="nmNotice" class="alert alert-light border small d-none mb-3"></div>
                <div id="nmError" class="alert alert-danger small d-none mb-3" role="alert"></div>

                <div class="mb-3">
                    <label for="nmChild" class="form-label fw-semibold">About which child?</label>
                    <select id="nmChild" class="form-select caspa-input"></select>
                </div>
                <div class="mb-3">
                    <label for="nmStaff" class="form-label fw-semibold">Send to</label>
                    <select id="nmStaff" class="form-select caspa-input"></select>
                </div>
                <div class="mb-3">
                    <label for="nmSubject" class="form-label fw-semibold">Subject</label>
                    <input type="text" id="nmSubject" class="form-control caspa-input" maxlength="200">
                </div>
                <div class="mb-1">
                    <label for="nmBody" class="form-label fw-semibold">Message</label>
                    <textarea id="nmBody" class="form-control caspa-input" rows="5" maxlength="5000"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="nmSend" class="btn btn-caspa-primary"><i class="bi bi-send me-1"></i>Send</button>
            </div>
        </div>
    </div>
</div>

<?php ob_start(); // printed by layout_footer.php after jQuery loads ?>
$(function () {
    'use strict';

    const API  = '/api/parent/messages.php';
    const CSRF = <?= json_encode($csrf) ?>;

    const $list   = $('#convList');
    const $header = $('#threadHeader');
    const $body   = $('#threadBody');
    const $comp   = $('#composer');

    let recipients = [];      // [{child_id, child_name, class_name, staff:[{id,name,roles}]}]
    let active = null;        // {staff_id, child_id|null}

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function fmtDateTime(dt) {
        if (!dt) return '';
        return new Date(String(dt).replace(' ', 'T')).toLocaleString('en-US',
            { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
    }
    function roleLabel(r) {
        return r === 'principal' ? 'Principal' : (r === 'admin' ? 'Admin' : 'Teacher');
    }
    function childBadge(name) {
        return name
            ? `<span class="badge border" style="background-color: rgba(23,107,135,0.1); color: var(--color-teal);"><i class="bi bi-person me-1"></i>${escapeHtml(name)}</span>`
            : '<span class="badge border bg-light text-secondary">General</span>';
    }
    function sameConv(a, b) {
        return a && b && a.staff_id === b.staff_id && (a.child_id || null) === (b.child_id || null);
    }

    // ── conversation list ───────────────────────────────────────────────────
    function loadConversations() {
        return api.get(API, { action: 'conversations' }).then(d => {
            $list.empty();
            const convs = d.conversations || [];
            if (!convs.length) {
                ui.showEmpty($list, 'No conversations yet. Use "New message" to write to a teacher.');
                return;
            }
            const $group = $('<div class="list-group list-group-flush"></div>');
            convs.forEach(c => {
                const unread = c.unread > 0
                    ? `<span class="badge rounded-pill ms-2" style="background-color: var(--color-teal);">${c.unread}</span>` : '';
                const isActive = sameConv(active, { staff_id: c.staff_id, child_id: c.child_id });
                const $item = $(`
                    <button type="button" class="list-group-item list-group-item-action py-3 ${isActive ? 'active-conv' : ''}"
                            style="${isActive ? 'background-color: rgba(23,107,135,0.08);' : ''}">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div class="fw-semibold text-navy text-truncate">${escapeHtml(c.staff_name)}${unread}</div>
                            <div class="text-muted text-nowrap" style="font-size: 0.72rem;">${escapeHtml(fmtDateTime(c.last_at))}</div>
                        </div>
                        <div class="small mb-1">${childBadge(c.child_name)} <span class="text-muted">${escapeHtml(roleLabel(c.staff_role))}</span></div>
                        <div class="small text-muted text-truncate">${c.last_from_me ? 'You: ' : ''}${escapeHtml(c.last_preview)}</div>
                    </button>`);
                $item.on('click', () => openThread(c.staff_id, c.child_id));
                $group.append($item);
            });
            $list.append($group);
        }).catch(err => {
            ui.showError($list, err.message || 'Could not load conversations.');
        });
    }

    // ── thread ──────────────────────────────────────────────────────────────
    function renderThread(d) {
        $header.removeClass('d-none').html(`
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <div class="fw-bold text-navy">${escapeHtml(d.partner.name)}</div>
                    <div class="small text-muted">${escapeHtml(roleLabel(d.partner.role))}</div>
                </div>
                <div>${childBadge(d.child ? d.child.name + (d.child.class_name ? ' (' + d.child.class_name + ')' : '') : null)}</div>
            </div>`);

        $body.empty();
        if (!d.messages.length) {
            ui.showEmpty($body, 'No messages yet.');
        } else {
            let prevSubject = null;
            const html = d.messages.map(m => {
                const subj = m.subject !== prevSubject
                    ? `<div class="text-center text-muted small my-2"><i class="bi bi-tag me-1"></i>${escapeHtml(m.subject)}</div>` : '';
                prevSubject = m.subject;
                const mine = m.mine;
                return `${subj}
                    <div class="d-flex ${mine ? 'justify-content-end' : 'justify-content-start'} mb-2">
                        <div style="max-width: 80%;">
                            <div class="px-3 py-2 rounded-3 ${mine ? 'text-white' : 'bg-white border'}"
                                 style="${mine ? 'background-color: var(--color-teal);' : ''} white-space: pre-wrap; word-break: break-word;">${escapeHtml(m.body)}</div>
                            <div class="text-muted ${mine ? 'text-end' : ''}" style="font-size: 0.7rem;">${escapeHtml(fmtDateTime(m.sent_at))}</div>
                        </div>
                    </div>`;
            }).join('');
            $body.html(html);
            $body.scrollTop($body[0].scrollHeight);
        }

        if (d.can_reply) {
            $comp.removeClass('d-none');
        } else {
            $comp.addClass('d-none');
        }
    }

    function openThread(staffId, childId) {
        active = { staff_id: staffId, child_id: childId || null };
        $body.empty();
        ui.showLoading($body);

        api.get(API, { action: 'thread', staff_id: staffId, student_id: childId || '' })
            .then(d => {
                renderThread(d);
                const hasUnread = d.messages.some(m => !m.mine && !m.is_read);
                if (hasUnread) {
                    api.post(API, { action: 'mark_read', csrf_token: CSRF, staff_id: staffId, student_id: childId || '' })
                        .then(loadConversations).catch(() => {});
                } else {
                    loadConversations();
                }
            })
            .catch(err => {
                $header.addClass('d-none');
                $comp.addClass('d-none');
                ui.showError($body, err.message || 'Could not open this conversation.');
            });
    }

    // ── reply ───────────────────────────────────────────────────────────────
    function sendReply() {
        if (!active) return;
        const text = $('#replyBody').val().trim();
        if (!text) { ui.showToast('Please write a message first.', 'warning'); return; }

        const $btn = $('#replyBtn').prop('disabled', true);
        api.post(API, {
            action: 'send', csrf_token: CSRF,
            staff_id: active.staff_id, student_id: active.child_id || '',
            body: text
        }).then(() => {
            $('#replyBody').val('');
            openThread(active.staff_id, active.child_id);
        }).catch(err => {
            ui.showToast(err.message || 'Could not send the message.', 'danger');
        }).finally(() => $btn.prop('disabled', false));
    }

    // ── new message modal ───────────────────────────────────────────────────
    function fillStaff() {
        const cid = parseInt($('#nmChild').val(), 10);
        const entry = recipients.find(r => r.child_id === cid);
        const $s = $('#nmStaff').empty();
        if (!entry || !entry.staff.length) {
            $s.append($('<option>').val('').text('No teachers available'));
            $('#nmSend').prop('disabled', true);
            return;
        }
        entry.staff.forEach(t => {
            const label = t.name + (t.roles && t.roles.length ? ' – ' + t.roles.join(', ') : '');
            $s.append($('<option>').val(t.id).text(label));
        });
        $('#nmSend').prop('disabled', false);
    }

    function loadRecipients() {
        return api.get(API, { action: 'recipients' }).then(d => {
            recipients = d.children || [];
            const $c = $('#nmChild').empty();
            recipients.forEach(r => $c.append(
                $('<option>').val(r.child_id).text(r.child_name + (r.class_name ? ' (' + r.class_name + ')' : ''))));

            if (!recipients.length) {
                $('#nmNotice').removeClass('d-none').text('No student is linked to your account yet, so you cannot start a conversation. Please contact the school office.');
                $('#nmSend').prop('disabled', true);
            } else {
                $('#nmNotice').addClass('d-none');
                fillStaff();
            }
        });
    }

    function submitNew() {
        const $err = $('#nmError').addClass('d-none');
        const payload = {
            action: 'send', csrf_token: CSRF,
            student_id: $('#nmChild').val(),
            staff_id: $('#nmStaff').val(),
            subject: $('#nmSubject').val().trim(),
            body: $('#nmBody').val().trim()
        };
        if (!payload.staff_id) { $err.removeClass('d-none').text('Please choose a teacher.'); return; }
        if (!payload.subject)  { $err.removeClass('d-none').text('Please enter a subject.'); return; }
        if (!payload.body)     { $err.removeClass('d-none').text('Please write a message.'); return; }

        const $btn = $('#nmSend').prop('disabled', true);
        api.post(API, payload).then(d => {
            bootstrap.Modal.getInstance(document.getElementById('newMsgModal')).hide();
            $('#nmSubject').val('');
            $('#nmBody').val('');
            ui.showToast('Message sent.', 'success');
            openThread(d.staff_id, d.child_id);
        }).catch(err => {
            $err.removeClass('d-none').text(err.message || 'Could not send the message.');
        }).finally(() => $btn.prop('disabled', false));
    }

    // ── wiring ──────────────────────────────────────────────────────────────
    $('#nmChild').on('change', fillStaff);
    $('#nmSend').on('click', submitNew);
    $('#replyBtn').on('click', sendReply);
    $('#replyBody').on('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); sendReply(); }
    });
    $('#newMsgModal').on('show.bs.modal', function () { $('#nmError').addClass('d-none'); });

    ui.showEmpty($body, 'Select a conversation to read it.');
    loadRecipients().catch(err => {
        $('#nmNotice').removeClass('d-none').text(err.message || 'Could not load recipients.');
        $('#nmSend').prop('disabled', true);
    });
    loadConversations();
});
<?php $inlineJs = ob_get_clean(); ?>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
