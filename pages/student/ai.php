<?php
/**
 * CASPA School OS – pages/student/ai.php
 *
 * CASPA AI Learning Assistant Interface:
 * Interactive chat assistant with subject prompts, markdown rendering, and real-time response.
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_login();
require_role(['student', 'teacher', 'admin', 'principal']);

$user      = current_user();
$pageTitle = 'CASPA AI Assistant';
$pageRole  = $user['role'];
$activeMenu= 'CASPA AI';

$breadcrumbs = [
    ['label' => 'Home',     'href' => APP_URL . '/pages/student/dashboard.php'],
    ['label' => 'CASPA AI', 'href' => ''],
];

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1">
            <h1 class="mb-0">CASPA AI Learning Assistant</h1>
            <span class="badge" style="background:var(--color-purple);color:var(--color-white);"><i class="bi bi-stars me-1"></i>AI Powered</span>
        </div>
        <p class="caspa-breadcrumb mb-0">Ask questions about your subjects, assignments, concepts, or homework.</p>
    </div>
</div>

<!-- Chat Container -->
<div class="caspa-card p-0 overflow-hidden d-flex flex-column" style="height: 72vh; min-height: 520px;">
    <!-- Chat Header -->
    <div class="p-3 border-bottom bg-white d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-3">
            <div class="rounded-circle d-flex align-items-center justify-content-center text-white" style="width:40px;height:40px;background:var(--color-purple);font-size:18px;">
                <i class="bi bi-robot"></i>
            </div>
            <div>
                <div class="fw-bold text-navy">CASPA Study Companion</div>
                <div class="text-muted small d-flex align-items-center gap-1">
                    <span class="d-inline-block rounded-circle bg-success" style="width:7px;height:7px;"></span>
                    <span>Ready to assist &bull; 24/7 Educational Guidance</span>
                </div>
            </div>
        </div>
        <button type="button" class="btn btn-outline-secondary btn-sm" id="clearChatBtn">
            <i class="bi bi-arrow-counterclockwise me-1"></i>Restart Chat
        </button>
    </div>

    <!-- Message History Stream -->
    <div class="flex-grow-1 p-4 overflow-auto" id="chatStream" style="background-color: var(--color-surface);">
        <!-- Welcome Bubble -->
        <div class="d-flex gap-3 mb-4 msg-bubble-ai">
            <div class="rounded-circle d-flex align-items-center justify-content-center text-white flex-shrink-0" style="width:34px;height:34px;background:var(--color-purple);font-size:15px;">
                <i class="bi bi-stars"></i>
            </div>
            <div class="p-3 rounded-3 bg-white border shadow-sm" style="max-width: 85%;">
                <div class="fw-semibold text-navy mb-1" style="font-size: 13.5px;">CASPA AI</div>
                <div class="text-muted small" style="line-height: 1.6;">
                    Hello <strong><?= htmlspecialchars($user['name'], ENT_QUOTES) ?></strong>! I am your AI study assistant. What topic or assignment would you like help with today?
                </div>
                <!-- Suggested Quick Prompts -->
                <div class="mt-3 pt-2 border-top d-flex gap-2 flex-wrap">
                    <button type="button" class="btn btn-outline-secondary btn-sm quick-prompt" style="font-size: 11.5px;">
                        Explain photosynthesis steps
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm quick-prompt" style="font-size: 11.5px;">
                        How do I factor polynomials?
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm quick-prompt" style="font-size: 11.5px;">
                        What assignments are due this week?
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm quick-prompt" style="font-size: 11.5px;">
                        Guide to writing an argumentative essay
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Input Box -->
    <div class="p-3 border-top bg-white">
        <form id="aiChatForm" class="d-flex gap-2">
            <input type="text" class="form-control caspa-input" id="aiInput" placeholder="Ask a question about math, science, essays, or assignments…" autocomplete="off" required>
            <button type="submit" class="btn btn-caspa-primary px-4 d-flex align-items-center gap-2" id="aiSendBtn" style="background:var(--color-purple);border-color:var(--color-purple);">
                <span>Send</span>
                <i class="bi bi-send-fill"></i>
            </button>
        </form>
    </div>
</div>

<?php ob_start(); ?>
$(function () {
    'use strict';

    const $stream = $('#chatStream');
    const $input = $('#aiInput');
    const $sendBtn = $('#aiSendBtn');
    const userName = <?= json_encode($user['name']) ?>;

    function esc(s) {
        if (s == null) return '';
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
            .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    }

    function renderMarkdown(md) {
        if (!md) return '';
        let html = esc(md);
        // Bold
        html = html.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
        // Italic
        html = html.replace(/\*(.*?)\*/g, '<em>$1</em>');
        // Headings
        html = html.replace(/^### (.*$)/gim, '<h4 class="h6 fw-bold text-navy mt-2 mb-1">$1</h4>');
        html = html.replace(/^#### (.*$)/gim, '<h5 class="fw-semibold text-teal mt-2 mb-1" style="font-size:13px;">$1</h5>');
        // Code
        html = html.replace(/`([^`]+)`/g, '<code class="bg-light px-1 py-0.5 rounded text-navy border font-monospace" style="font-size:12px;">$1</code>');
        // Bullets
        html = html.replace(/^\- (.*$)/gim, '<li class="mb-1">$1</li>');
        html = html.replace(/(<li.*<\/li>)/gim, '<ul class="ps-3 mb-2 small">$1</ul>');
        // Linebreaks
        html = html.replace(/\n/g, '<br>');
        return html;
    }

    function scrollToBottom() {
        $stream.scrollTop($stream[0].scrollHeight);
    }

    function appendUserMessage(text) {
        $stream.append(`
        <div class="d-flex justify-content-end gap-2 mb-3">
            <div class="p-3 rounded-3 text-white shadow-sm" style="background:var(--color-navy);max-width:80%;font-size:13.5px;">
                ${esc(text)}
            </div>
        </div>`);
        scrollToBottom();
    }

    function appendAiMessage(htmlText) {
        $stream.append(`
        <div class="d-flex gap-3 mb-4 msg-bubble-ai">
            <div class="rounded-circle d-flex align-items-center justify-content-center text-white flex-shrink-0" style="width:34px;height:34px;background:var(--color-purple);font-size:15px;">
                <i class="bi bi-stars"></i>
            </div>
            <div class="p-3 rounded-3 bg-white border shadow-sm" style="max-width: 85%;">
                <div class="fw-semibold text-navy mb-1" style="font-size: 13.5px;">CASPA AI</div>
                <div class="text-navy small" style="line-height: 1.6;">${htmlText}</div>
            </div>
        </div>`);
        scrollToBottom();
    }

    function askQuestion(text) {
        if (!text) return;
        appendUserMessage(text);
        $input.val('');
        $sendBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Thinking…');

        api.post('/api/ai.php', { prompt: text })
            .then(function (data) {
                const formatted = renderMarkdown(data.reply || 'No answer generated.');
                appendAiMessage(formatted);
            })
            .catch(function (err) {
                appendAiMessage('<div class="text-danger"><i class="bi bi-exclamation-triangle me-1"></i>' + esc(err.message || 'Error communicating with assistant.') + '</div>');
            })
            .finally(function () {
                $sendBtn.prop('disabled', false).html('<span>Send</span><i class="bi bi-send-fill ms-1"></i>');
                $input.focus();
            });
    }

    $('#aiChatForm').on('submit', function (e) {
        e.preventDefault();
        const text = $input.val().trim();
        if (text) askQuestion(text);
    });

    $(document).on('click', '.quick-prompt', function () {
        const prompt = $(this).text().trim();
        askQuestion(prompt);
    });

    $('#clearChatBtn').on('click', function () {
        window.location.reload();
    });
});
<?php $inlineJs = ob_get_clean(); ?>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
