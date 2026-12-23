<?php
/**
 * CASPA School OS – pages/admin/subjects.php
 *
 * Subjects & Curriculum Directory:
 * Access: Admin (manage & create).
 */

declare(strict_types=1);

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_role(['admin']);

$user      = current_user();
$pageTitle = 'Subjects Directory';
$pageRole  = $user['role'];
$activeMenu= 'Subjects';
$isAdmin   = ($user['role'] === 'admin');

$breadcrumbs = [
    ['label' => 'Home',     'href' => APP_URL . '/pages/admin/dashboard.php'],
    ['label' => 'Subjects', 'href' => ''],
];

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="mb-1">Subjects &amp; Curriculum Directory</h1>
        <p class="caspa-breadcrumb mb-0">
            <?= $isAdmin ? 'Manage academic subjects, course codes, and curriculum allocations.' : 'View official curriculum courses and assigned classes.' ?>
        </p>
    </div>
    <?php if ($isAdmin): ?>
    <button type="button" class="btn btn-caspa-primary d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#addSubjectModal">
        <i class="bi bi-book-half"></i>
        <span>Add Subject</span>
    </button>
    <?php endif; ?>
</div>

<!-- Filters Bar -->
<div class="caspa-card mb-4 p-3">
    <div class="row g-2 align-items-center">
        <div class="col-12 col-md-6">
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                <input type="text" id="subSearch" class="form-control caspa-input border-start-0 ps-0" placeholder="Search subject by title or course code…">
            </div>
        </div>
        <div class="col-12 col-md-6 text-md-end">
            <span class="badge bg-light text-navy border px-3 py-2" id="subCountBadge">0 Subjects</span>
        </div>
    </div>
</div>

<div id="subState" class="p-5 text-center d-none"></div>

<!-- Subjects Table Card -->
<div class="caspa-card p-0 overflow-hidden mb-4">
    <div class="table-responsive">
        <table class="table caspa-table align-middle mb-0" id="subTable">
            <thead>
                <tr>
                    <th>Subject Name</th>
                    <th>Course Code</th>
                    <th>Classes Offered</th>
                    <th class="text-center">Classes</th>
                    <th class="text-center">Assigned Faculty</th>
                </tr>
            </thead>
            <tbody id="subBody">
                <!-- Dynamically loaded -->
            </tbody>
        </table>
    </div>
</div>

<!-- Add Subject Modal -->
<?php if ($isAdmin): ?>
<div class="modal fade" id="addSubjectModal" tabindex="-1" aria-labelledby="addSubjectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy" id="addSubjectModalLabel"><i class="bi bi-book-half me-2 text-teal"></i>Add New Subject</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="addSubjectForm">
                <div class="modal-body">
                    <div id="subModalAlert" class="alert alert-danger d-none small"></div>

                    <div class="mb-3">
                        <label for="subName" class="form-label fw-semibold">Subject Title</label>
                        <input type="text" class="form-control caspa-input" id="subName" placeholder="e.g. Physics &amp; Chemistry" required maxlength="100">
                    </div>

                    <div class="mb-3">
                        <label for="subCode" class="form-label fw-semibold">Course Code</label>
                        <input type="text" class="form-control caspa-input text-uppercase" id="subCode" placeholder="e.g. SCI-PHY101" required maxlength="20">
                        <div class="form-text">Unique academic course identifier (uppercase).</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-caspa-primary" id="saveSubBtn">
                        <i class="bi bi-check-lg me-1"></i>Save Subject
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php ob_start(); ?>
$(function () {
    'use strict';

    const $state = $('#subState');
    const $tbody = $('#subBody');
    const $search = $('#subSearch');
    let allSubjects = [];

    function esc(s) {
        if (s == null) return '';
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
            .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    }

    function renderTable() {
        const query = $search.val().toLowerCase().trim();
        const filtered = allSubjects.filter(function (s) {
            const fullText = (s.name + ' ' + s.code + ' ' + (s.classes_offered || '')).toLowerCase();
            return !query || fullText.indexOf(query) !== -1;
        });

        $('#subCountBadge').text(filtered.length + ' Subject(s)');
        $tbody.empty();

        if (!filtered.length) {
            $tbody.html('<tr><td colspan="5" class="text-center py-4 text-muted">No subjects found matching criteria.</td></tr>');
            return;
        }

        filtered.forEach(function (s) {
            $tbody.append(`
            <tr>
                <td>
                    <div class="d-flex align-items-center gap-2">
                        <div class="rounded-3 d-flex align-items-center justify-content-center text-white" style="width:34px;height:34px;background:var(--color-navy);font-size:14px;">
                            <i class="bi bi-book"></i>
                        </div>
                        <div class="fw-bold text-navy">${esc(s.name)}</div>
                    </div>
                </td>
                <td>
                    <span class="badge bg-secondary-subtle text-navy font-monospace" style="font-size:12px;">${esc(s.code)}</span>
                </td>
                <td>
                    <div class="small ${s.classes_offered ? 'text-navy' : 'text-muted'}" style="max-width: 380px;">
                        ${esc(s.classes_offered || 'Not assigned to any class yet.')}
                    </div>
                </td>
                <td class="text-center">
                    <span class="badge bg-light text-navy border">${s.class_count} class(es)</span>
                </td>
                <td class="text-center">
                    <span class="badge bg-light text-navy border">${s.teacher_count} teacher(s)</span>
                </td>
            </tr>`);
        });
    }

    function loadSubjects() {
        ui.showLoading($state);
        $state.removeClass('d-none');
        $tbody.empty();

        api.get('/api/subjects.php')
            .then(function (data) {
                ui.clearState($state);
                $state.addClass('d-none');
                allSubjects = data.subjects || [];
                renderTable();
            })
            .catch(function (err) {
                ui.showError($state, err.message || 'Could not load subjects.');
            });
    }

    $search.on('input', renderTable);

    // Add Subject Form
    $('#addSubjectForm').on('submit', function (e) {
        e.preventDefault();
        const name = $('#subName').val().trim();
        const code = $('#subCode').val().trim();
        const $alert = $('#subModalAlert').addClass('d-none');
        const $btn = $('#saveSubBtn').prop('disabled', true);

        api.post('/api/subjects.php', {
            name: name,
            code: code
        })
        .then(function () {
            ui.showToast('Subject created successfully.', 'success');
            const modalEl = document.getElementById('addSubjectModal');
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();
            $('#subName').val('');
            $('#subCode').val('');
            loadSubjects();
        })
        .catch(function (err) {
            $alert.removeClass('d-none').text(err.message || 'Could not add subject.');
        })
        .finally(function () {
            $btn.prop('disabled', false);
        });
    });

    loadSubjects();
});
<?php $inlineJs = ob_get_clean(); ?>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
