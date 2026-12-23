<?php
/**
 * CASPA School OS – pages/admin/teachers.php
 *
 * Teachers & Faculty Directory:
 * Access: Admin (manage & add), Principal (read-only view).
 */

declare(strict_types=1);

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_role(['admin', 'principal']);

$user        = current_user();
$isAdmin     = ($user['role'] === 'admin');
$isPrincipal = ($user['role'] === 'principal');
$pageTitle   = $isPrincipal ? 'Faculty & Staff Directory' : 'Teachers Directory';
$pageRole    = $user['role'];
$activeMenu  = $isPrincipal ? 'Faculty & Staff' : 'Teachers';

$breadcrumbs = [
    ['label' => 'Home', 'href' => APP_URL . ($isPrincipal ? '/pages/principal/dashboard.php' : '/pages/admin/dashboard.php')],
    ['label' => $isPrincipal ? 'Faculty & Staff' : 'Teachers', 'href' => ''],
];

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="mb-1">Teachers &amp; Faculty Directory</h1>
        <p class="caspa-breadcrumb mb-0">
            <?= $isAdmin ? 'Manage academic instructors, teaching allocations, and faculty status.' : 'View teaching staff and subject allocations.' ?>
        </p>
    </div>
    <?php if ($isAdmin): ?>
    <button type="button" class="btn btn-caspa-primary d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#addTeacherModal">
        <i class="bi bi-person-plus-fill"></i>
        <span>Add Teacher</span>
    </button>
    <?php endif; ?>
</div>

<!-- Filters Bar -->
<div class="caspa-card mb-4 p-3">
    <div class="row g-2 align-items-center">
        <div class="col-12 col-md-6">
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                <input type="text" id="tchSearch" class="form-control caspa-input border-start-0 ps-0" placeholder="Search teacher by name or email…">
            </div>
        </div>
        <div class="col-12 col-md-6 text-md-end">
            <span class="badge bg-light text-navy border px-3 py-2" id="tchCountBadge">0 Teachers</span>
        </div>
    </div>
</div>

<div id="tchState" class="p-5 text-center d-none"></div>

<!-- Teachers Table Card -->
<div class="caspa-card p-0 overflow-hidden mb-4">
    <div class="table-responsive">
        <table class="table caspa-table align-middle mb-0" id="tchTable">
            <thead>
                <tr>
                    <th>Teacher Name</th>
                    <th>Email Address</th>
                    <th>Assigned Classes &amp; Subjects</th>
                    <th class="text-center">Classes</th>
                    <th class="text-center">Status</th>
                    <?php if ($isAdmin): ?>
                    <th class="text-end" style="width: 140px;">Actions</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody id="tchBody">
                <!-- Dynamically loaded -->
            </tbody>
        </table>
    </div>
</div>

<!-- Add Teacher Modal -->
<?php if ($isAdmin): ?>
<div class="modal fade" id="addTeacherModal" tabindex="-1" aria-labelledby="addTeacherModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy" id="addTeacherModalLabel"><i class="bi bi-person-plus me-2 text-teal"></i>Add New Teacher</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="addTeacherForm">
                <div class="modal-body">
                    <div id="teacherModalAlert" class="alert alert-danger d-none small"></div>

                    <div class="mb-3">
                        <label for="tchName" class="form-label fw-semibold">Full Name</label>
                        <input type="text" class="form-control caspa-input" id="tchName" placeholder="e.g. Ms. Kavita Raman" required maxlength="120">
                    </div>

                    <div class="mb-3">
                        <label for="tchEmail" class="form-label fw-semibold">Email Address</label>
                        <input type="email" class="form-control caspa-input" id="tchEmail" placeholder="e.g. k.raman@demo.caspa" required maxlength="180">
                        <div class="form-text">Used for sign-in. Leave password blank to auto-generate a random one-time password.</div>
                    </div>

                    <div class="mb-3">
                        <label for="tchPassword" class="form-label fw-semibold">Initial Password (optional)</label>
                        <input type="text" class="form-control caspa-input" id="tchPassword" placeholder="Auto-generated if left blank">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-caspa-primary" id="saveTeacherBtn">
                        <i class="bi bi-check-lg me-1"></i>Save Teacher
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

    const $state = $('#tchState');
    const $tbody = $('#tchBody');
    const $search = $('#tchSearch');
    const isAdmin = <?= json_encode($isAdmin) ?>;
    let allTeachers = [];

    function esc(s) {
        if (s == null) return '';
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
            .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    }

    function renderTable() {
        const query = $search.val().toLowerCase().trim();
        const filtered = allTeachers.filter(function (t) {
            const fullText = (t.name + ' ' + t.email + ' ' + (t.teaching_summary || '')).toLowerCase();
            return !query || fullText.indexOf(query) !== -1;
        });

        $('#tchCountBadge').text(filtered.length + ' Teacher(s)');
        $tbody.empty();

        if (!filtered.length) {
            $tbody.html('<tr><td colspan="' + (isAdmin ? '6' : '5') + '" class="text-center py-4 text-muted">No teachers found matching criteria.</td></tr>');
            return;
        }

        filtered.forEach(function (t) {
            const initials = t.name.split(' ').map(p => p[0]).join('').substring(0, 2).toUpperCase();
            const isActive = parseInt(t.is_active, 10) === 1;

            let actionsHtml = '';
            if (isAdmin) {
                actionsHtml = `
                <td class="text-end">
                    <button type="button" class="btn btn-outline-secondary btn-sm toggle-btn" data-id="${t.id}" data-name="${esc(t.name)}" data-active="${t.is_active}">
                        <i class="bi ${isActive ? 'bi-person-slash text-danger' : 'bi-person-check text-success'} me-1"></i>${isActive ? 'Deactivate' : 'Activate'}
                    </button>
                </td>`;
            }

            $tbody.append(`
            <tr>
                <td>
                    <div class="d-flex align-items-center gap-2">
                        <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold" style="width:34px;height:34px;background:var(--color-teal);font-size:12px;">
                            ${esc(initials)}
                        </div>
                        <div class="fw-bold text-navy">${esc(t.name)}</div>
                    </div>
                </td>
                <td class="text-muted small">${esc(t.email)}</td>
                <td>
                    <div class="small ${t.teaching_summary ? 'text-navy' : 'text-muted'}" style="max-width: 380px;">
                        ${esc(t.teaching_summary || 'No classes assigned yet.')}
                    </div>
                </td>
                <td class="text-center">
                    <span class="badge bg-light text-navy border">${t.assigned_classes_count} class(es)</span>
                </td>
                <td class="text-center">
                    ${isActive ? '<span class="badge bg-success-subtle text-success">Active</span>' : '<span class="badge bg-secondary-subtle text-muted">Inactive</span>'}
                </td>
                ${actionsHtml}
            </tr>`);
        });
    }

    function loadTeachers() {
        ui.showLoading($state);
        $state.removeClass('d-none');
        $tbody.empty();

        api.get('/api/teachers.php')
            .then(function (data) {
                ui.clearState($state);
                $state.addClass('d-none');
                allTeachers = data.teachers || [];
                renderTable();
            })
            .catch(function (err) {
                ui.showError($state, err.message || 'Could not load teachers.');
            });
    }

    $search.on('input', renderTable);

    // Toggle Active Status
    $(document).on('click', '.toggle-btn', function () {
        const id = $(this).data('id');
        const name = $(this).data('name');
        const currActive = parseInt($(this).data('active'), 10) === 1;
        const actionLabel = currActive ? 'deactivate' : 'activate';

        if (!confirm('Are you sure you want to ' + actionLabel + ' teacher account for ' + name + '?')) {
            return;
        }

        api.post('/api/teachers.php', { action: 'toggle_status', id: id })
            .then(function () {
                ui.showToast('Teacher status updated.', 'success');
                loadTeachers();
            })
            .catch(function (err) {
                ui.showToast(err.message || 'Could not update status.', 'danger');
            });
    });

    // Add Teacher Form
    $('#addTeacherForm').on('submit', function (e) {
        e.preventDefault();
        const name = $('#tchName').val().trim();
        const email = $('#tchEmail').val().trim();
        const pw = $('#tchPassword').val();
        const $alert = $('#teacherModalAlert').addClass('d-none');
        const $btn = $('#saveTeacherBtn').prop('disabled', true);

        api.post('/api/teachers.php', {
            action: 'create',
            name: name,
            email: email,
            password: pw
        })
        .then(function () {
            ui.showToast('Teacher added successfully.', 'success');
            const modalEl = document.getElementById('addTeacherModal');
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();
            $('#tchName').val('');
            $('#tchEmail').val('');
            loadTeachers();
        })
        .catch(function (err) {
            $alert.removeClass('d-none').text(err.message || 'Could not add teacher.');
        })
        .finally(function () {
            $btn.prop('disabled', false);
        });
    });

    loadTeachers();
});
<?php $inlineJs = ob_get_clean(); ?>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
