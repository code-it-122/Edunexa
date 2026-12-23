<?php
/**
 * CASPA School OS – pages/teacher/communication.php
 * Inbox / sent / compose on the existing `messages` table. Data: api/teacher/messages.php.
 */

declare(strict_types=1);

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_login();
require_role('teacher');

$pageTitle  = 'Communication';
$activeMenu = 'Communication';
$extraJs    = [APP_URL . '/assets/js/teacher.js'];

require_once ROOT . '/includes/teacher_layout_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="tch-title">Communication</h1>
        <p class="tch-sub">Message parents of your students and school leadership.</p>
    </div>
    <button type="button" class="btn btn-tch" id="cmNew"><i class="bi bi-pencil-square"></i> New message</button>
</div>

<div class="row g-3">
    <div class="col-12 col-lg-5">
        <div class="tch-panel">
            <div class="tch-panel-head">
                <div class="btn-group btn-group-sm" role="group" aria-label="Mailbox">
                    <button type="button" class="btn btn-outline-secondary active" id="tabInbox">Inbox <span class="badge bg-danger d-none" id="unreadBadge"></span></button>
                    <button type="button" class="btn btn-outline-secondary" id="tabSent">Sent</button>
                </div>
            </div>
            <div id="cmListState"></div>
            <div id="cmList" style="max-height:560px;overflow-y:auto"></div>
        </div>
    </div>
    <div class="col-12 col-lg-7">
        <div class="tch-panel" id="cmPane">
            <div class="tch-state">Select a message, or start a new one.</div>
        </div>
    </div>
</div>

<?php ob_start(); ?>
(function () {
    var box = 'inbox';
    var recipients = null;
    var pane = document.getElementById('cmPane');

    function when(s) { return s ? tch.fmtDate(String(s).substring(0, 10)) : ''; }

    function loadList() {
        ui.showLoading('#cmListState', 'Loading\u2026');
        document.getElementById('cmList').innerHTML = '';
        api.get('/api/teacher/messages.php', { box: box }).then(function (d) {
            ui.clearState('#cmListState');
            var badge = document.getElementById('unreadBadge');
            badge.textContent = d.unread; badge.classList.toggle('d-none', !d.unread);
            if (!d.messages.length) { ui.showEmpty('#cmListState', box === 'inbox' ? 'Your inbox is empty.' : 'No sent messages.'); return; }
            document.getElementById('cmList').innerHTML = d.messages.map(function (m) {
                var unread = box === 'inbox' && !m.is_read;
                return '<a href="#" class="d-block text-decoration-none text-reset px-3 py-2 border-bottom cm-item" data-id="' + m.id + '" style="' + (unread ? 'background:#F0F7FA;' : '') + '">' +
                    '<div class="d-flex justify-content-between gap-2"><span class="' + (unread ? 'fw-bold' : 'fw-medium') + ' small text-truncate">' + tch.esc(m.other_name) + '</span>' +
                    '<span class="text-muted flex-shrink-0" style="font-size:.7rem">' + tch.esc(when(m.sent_at)) + '</span></div>' +
                    '<div class="small text-truncate ' + (unread ? 'fw-semibold' : '') + '">' + tch.esc(m.subject) + '</div>' +
                    '<div class="text-muted text-truncate" style="font-size:.74rem">' + tch.esc(m.snippet) + '</div></a>';
            }).join('');
        }).catch(function (err) { ui.showError('#cmListState', err.message); });
    }

    function openMessage(id) {
        pane.innerHTML = '<div class="tch-state">Loading\u2026</div>';
        api.get('/api/teacher/messages.php', { id: id }).then(function (d) {
            var m = d.message;
            var other = d.i_am_receiver ? { id: m.sender_id, name: m.sender_name } : { id: m.receiver_id, name: m.receiver_name };
            pane.innerHTML = '<div class="tch-panel-head"><h2 class="text-truncate">' + tch.esc(m.subject) + '</h2>' +
                (d.i_am_receiver ? '<button type="button" class="btn btn-sm btn-tch" id="cmReply"><i class="bi bi-reply"></i> Reply</button>' : '') + '</div>' +
                '<div class="tch-panel-body"><div class="small text-muted mb-3">' + (d.i_am_receiver ? 'From ' : 'To ') + '<strong>' + tch.esc(other.name) + '</strong> \u00b7 ' + tch.esc(m.sent_at) + '</div>' +
                '<div style="white-space:pre-wrap">' + tch.esc(m.body) + '</div></div>';
            var r = document.getElementById('cmReply');
            if (r) { r.addEventListener('click', function () { compose(other.id, /^re:/i.test(m.subject) ? m.subject : 'Re: ' + m.subject); }); }
            if (d.i_am_receiver) { loadList(); }
        }).catch(function (err) { pane.innerHTML = '<div class="tch-state">' + tch.esc(err.message) + '</div>'; });
    }

    function getRecipients() {
        if (recipients) { return Promise.resolve(recipients); }
        return api.get('/api/teacher/messages.php', { recipients: 1 }).then(function (d) { recipients = d.recipients || []; return recipients; });
    }

    function compose(toId, subject) {
        pane.innerHTML = '<div class="tch-state">Loading\u2026</div>';
        getRecipients().then(function (list) {
            var opts = list.map(function (r) {
                return '<option value="' + r.id + '"' + (toId && r.id === toId ? ' selected' : '') + '>' + tch.esc(r.name + ' \u2014 ' + r.detail) + '</option>';
            }).join('');
            // A reply target who is not in the list (they wrote to us first) is added so the reply can be sent.
            if (toId && !list.some(function (r) { return r.id === toId; })) { opts = '<option value="' + toId + '" selected>Replying to sender</option>' + opts; }
            pane.innerHTML = '<div class="tch-panel-head"><h2>New message</h2></div><div class="tch-panel-body">' +
                '<div class="mb-3"><label class="form-label fw-semibold" for="cmTo">To</label><select id="cmTo" class="form-select">' + opts + '</select></div>' +
                '<div class="mb-3"><label class="form-label fw-semibold" for="cmSubject">Subject</label><input id="cmSubject" class="form-control" maxlength="200" value="' + tch.esc(subject || '') + '"></div>' +
                '<div class="mb-3"><label class="form-label fw-semibold" for="cmBody">Message</label><textarea id="cmBody" class="form-control" rows="7" maxlength="5000"></textarea></div>' +
                '<div class="text-end"><button type="button" class="btn btn-tch" id="cmSend"><i class="bi bi-send"></i> Send</button></div></div>';
            document.getElementById('cmSend').addEventListener('click', function () {
                var btn = this, to = document.getElementById('cmTo').value,
                    subj = document.getElementById('cmSubject').value.trim(), body = document.getElementById('cmBody').value.trim();
                if (!to || !subj || !body) { ui.showToast('Recipient, subject and message are required.', 'warning'); return; }
                btn.disabled = true;
                api.post('/api/teacher/messages.php', { receiver_id: to, subject: subj, body: body }).then(function () {
                    ui.showToast('Message sent.', 'success');
                    pane.innerHTML = '<div class="tch-state">Message sent.</div>';
                    box = 'sent'; setTabs(); loadList();
                }).catch(function (err) { ui.showToast(err.message, 'danger'); btn.disabled = false; });
            });
        }).catch(function (err) { pane.innerHTML = '<div class="tch-state">' + tch.esc(err.message) + '</div>'; });
    }

    function setTabs() {
        document.getElementById('tabInbox').classList.toggle('active', box === 'inbox');
        document.getElementById('tabSent').classList.toggle('active', box === 'sent');
    }

    document.getElementById('tabInbox').addEventListener('click', function () { box = 'inbox'; setTabs(); loadList(); });
    document.getElementById('tabSent').addEventListener('click', function () { box = 'sent'; setTabs(); loadList(); });
    document.getElementById('cmNew').addEventListener('click', function () { compose(null, ''); });
    document.getElementById('cmList').addEventListener('click', function (e) {
        var a = e.target.closest('.cm-item');
        if (!a) { return; }
        e.preventDefault();
        openMessage(parseInt(a.getAttribute('data-id'), 10));
    });

    loadList();
})();
<?php
$inlineJs = ob_get_clean();

require_once ROOT . '/includes/layout_footer.php';