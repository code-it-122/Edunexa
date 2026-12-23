<?php
/**
 * CASPA School OS – pages/admin/staff.php
 *
 * Staff Directory & HR Management
 * Access: Admin (create/edit), Principal (read-only). Teachers/Students/Parents get 403.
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
$pageTitle   = 'Staff Directory';
$pageRole    = $user['role'];
$activeMenu  = 'Staff';

$breadcrumbs = [
    ['label' => 'Home',  'href' => APP_URL . ($isPrincipal ? '/pages/principal/dashboard.php' : '/pages/admin/dashboard.php')],
    ['label' => 'Staff', 'href' => ''],
];

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="mb-1">Staff Directory</h1>
        <p class="caspa-breadcrumb mb-0">
            <?= $isAdmin ? 'Manage institutional staff profiles, qualifications, and experience records.' : 'Review faculty and administrative staff profiles, experience, and teaching assignments (read-only).' ?>
        </p>
    </div>
    <?php if ($isAdmin): ?>
    <button type="button" class="btn btn-caspa-primary shadow-sm d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#addStaffModal">
        <i class="bi bi-person-plus-fill"></i>
        <span>Add Staff Member</span>
    </button>
    <?php endif; ?>
</div>

<?php if ($isAdmin): ?>
<!-- One-Time Password Reveal Banner -->
<div id="staffTempPwAlert" class="alert alert-success alert-dismissible fade show d-none shadow-sm border-success-subtle mb-4" role="alert">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2">
        <div>
            <div class="fw-bold mb-1"><i class="bi bi-key-fill me-1"></i>Staff Account Created — One-Time Password</div>
            <div class="small">
                Save this temporary password for <strong id="tpStaffName"></strong> (<span id="tpStaffEmail" class="font-monospace"></span>).
                Only its hash is stored and it <strong>will not be shown again</strong>:
            </div>
            <div class="mt-2 d-inline-flex align-items-center gap-2 bg-white border rounded px-3 py-1">
                <code id="tpStaffSecret" class="fs-6 fw-bold text-navy user-select-all"></code>
                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" id="btnCopyStaffPw">
                    <i class="bi bi-clipboard"></i> Copy
                </button>
            </div>
        </div>
        <button type="button" class="btn-close" id="btnCloseStaffPw" aria-label="Close"></button>
    </div>
</div>
<?php endif; ?>

<!-- Filters Bar -->
<div class="caspa-card mb-4 p-3">
    <div class="row g-2 align-items-center">
        <div class="col-12 col-lg-4">
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                <input type="text" id="staffSearch" class="form-control caspa-input border-start-0 ps-0" placeholder="Search name, email, employee ID, designation…">
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <select id="filterDesignation" class="form-select caspa-input" aria-label="Filter by designation">
                <option value="">All Designations</option>
                <option value="__unassigned__">Unassigned</option>
            </select>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <select id="filterDepartment" class="form-select caspa-input" aria-label="Filter by department">
                <option value="">All Departments</option>
                <option value="__unassigned__">Unassigned</option>
            </select>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <select id="filterStatus" class="form-select caspa-input" aria-label="Filter by status">
                <option value="">All Statuses</option>
                <option value="active">Active</option>
                <option value="on_leave">On Leave</option>
                <option value="resigned">Resigned</option>
                <option value="retired">Retired</option>
                <option value="inactive">Inactive</option>
            </select>
        </div>
        <div class="col-6 col-md-12 col-lg-2 d-flex justify-content-lg-end gap-2 align-items-center">
            <button type="button" id="btnResetStaffFilters" class="btn btn-outline-secondary btn-sm px-3">
                <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
            </button>
            <span class="badge bg-light text-navy border px-2 py-2" id="staffCountBadge">Loading…</span>
        </div>
    </div>
</div>

<div id="staffState" class="p-5 text-center d-none"></div>

<!-- Staff Table Card -->
<div class="caspa-card p-0 overflow-hidden mb-4" id="staffTableCard">
    <div class="table-responsive">
        <table class="table caspa-table align-middle mb-0" id="staffTable">
            <thead>
                <tr>
                    <th scope="col" class="sortable-staff" data-sort="employee_id" role="button">
                        Emp ID <i class="bi bi-arrow-down-up text-muted small ms-1 sort-icon"></i>
                    </th>
                    <th scope="col" class="sortable-staff" data-sort="name" role="button">
                        Staff Member <i class="bi bi-arrow-up text-primary small ms-1 sort-icon"></i>
                    </th>
                    <th scope="col" class="sortable-staff" data-sort="role" role="button">
                        Role <i class="bi bi-arrow-down-up text-muted small ms-1 sort-icon"></i>
                    </th>
                    <th scope="col" class="sortable-staff" data-sort="designation" role="button">
                        Designation / Dept <i class="bi bi-arrow-down-up text-muted small ms-1 sort-icon"></i>
                    </th>
                    <th scope="col" class="sortable-staff" data-sort="joining_date" role="button">
                        Joined <i class="bi bi-arrow-down-up text-muted small ms-1 sort-icon"></i>
                    </th>
                    <th scope="col">Experience</th>
                    <th scope="col" class="sortable-staff" data-sort="status" role="button">
                        Status <i class="bi bi-arrow-down-up text-muted small ms-1 sort-icon"></i>
                    </th>
                    <th scope="col" class="text-end" style="width: 110px;">Action</th>
                </tr>
            </thead>
            <tbody id="staffBody"></tbody>
        </table>
    </div>
</div>

<?php if ($isAdmin): ?>
<!-- Add Staff Modal -->
<div class="modal fade" id="addStaffModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header" style="background-color: var(--color-navy);">
                <h5 class="modal-title text-white"><i class="bi bi-person-plus-fill me-2"></i>Add Staff Member</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="addStaffForm" novalidate>
                <div class="modal-body p-4">
                    <div id="staffModalAlert" class="alert alert-danger d-none small py-2"></div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="stName" class="caspa-form-label">Full Name <span class="text-danger">*</span></label>
                            <input type="text" id="stName" class="form-control caspa-input" required minlength="2" maxlength="120">
                        </div>
                        <div class="col-md-6">
                            <label for="stEmail" class="caspa-form-label">Email Address <span class="text-danger">*</span></label>
                            <input type="email" id="stEmail" class="form-control caspa-input" required maxlength="180">
                        </div>
                        <div class="col-md-4">
                            <label for="stRole" class="caspa-form-label">System Role <span class="text-danger">*</span></label>
                            <select id="stRole" class="form-select caspa-input" required>
                                <option value="teacher">Teacher</option>
                                <option value="admin">Admin</option>
                                <option value="principal">Principal</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="stEmpId" class="caspa-form-label">Employee ID <span class="text-danger">*</span></label>
                            <input type="text" id="stEmpId" class="form-control caspa-input text-uppercase" placeholder="e.g. EMP-1025" required maxlength="40">
                        </div>
                        <div class="col-md-4">
                            <label for="stJoinDate" class="caspa-form-label">Joining Date</label>
                            <input type="date" id="stJoinDate" class="form-control caspa-input" value="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="col-md-6">
                            <label for="stDesig" class="caspa-form-label">Designation</label>
                            <input type="text" id="stDesig" class="form-control caspa-input" placeholder="e.g. Senior Lecturer" maxlength="100">
                        </div>
                        <div class="col-md-6">
                            <label for="stDept" class="caspa-form-label">Department</label>
                            <input type="text" id="stDept" class="form-control caspa-input" placeholder="e.g. Mathematics" maxlength="100">
                        </div>
                        <div class="col-md-4">
                            <label for="stEmpType" class="caspa-form-label">Employment Type</label>
                            <select id="stEmpType" class="form-select caspa-input">
                                <option value="full_time">Full Time</option>
                                <option value="part_time">Part Time</option>
                                <option value="contract">Contract</option>
                                <option value="visiting">Visiting</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="stPhone" class="caspa-form-label">Phone</label>
                            <input type="text" id="stPhone" class="form-control caspa-input" placeholder="+91 98765 43210" maxlength="30">
                        </div>
                        <div class="col-md-4">
                            <label for="stStatus" class="caspa-form-label">Status</label>
                            <select id="stStatus" class="form-select caspa-input">
                                <option value="active">Active</option>
                                <option value="on_leave">On Leave</option>
                                <option value="resigned">Resigned</option>
                                <option value="retired">Retired</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label for="stAddress" class="caspa-form-label">Address</label>
                            <textarea id="stAddress" class="form-control caspa-input" rows="2"></textarea>
                        </div>
                        <div class="col-12">
                            <div class="small text-muted p-2 rounded bg-light border">
                                <i class="bi bi-shield-lock me-1"></i>A random one-time password will be generated on creation and displayed once.
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-caspa-primary" id="btnSaveStaff">Create Staff</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
$inlineJs = <<<JS
$(function () {
    'use strict';

    let sortCol = 'name';
    let sortDir = 'asc';
    let debounceTimer = null;
    let metaLoaded = false;

    function esc(s) {
        if (s == null) return '';
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
            .replace(/"/g,'&quot;').replace(/'/g,'&#039;');
    }

    function initials(name) {
        const parts = String(name || 'S').trim().split(/\s+/);
        return parts.length > 1
            ? (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
            : parts[0].substring(0, 2).toUpperCase();
    }

    function populateMeta(meta) {
        if (!meta || metaLoaded) return;
        metaLoaded = true;
        const \$desig = $('#filterDesignation');
        (meta.designations || []).forEach(d => \$desig.append($('<option>').val(d).text(d)));
        const \$dept = $('#filterDepartment');
        (meta.departments || []).forEach(d => \$dept.append($('<option>').val(d).text(d)));
    }

    function updateSortIcons() {
        $('.sortable-staff .sort-icon').removeClass('bi-arrow-up bi-arrow-down text-primary').addClass('bi-arrow-down-up text-muted');
        $('.sortable-staff[data-sort="' + sortCol + '"] .sort-icon')
            .removeClass('bi-arrow-down-up text-muted')
            .addClass(sortDir === 'desc' ? 'bi-arrow-down text-primary' : 'bi-arrow-up text-primary');
    }

    function loadStaff() {
        $('#staffState').removeClass('d-none');
        ui.showLoading('#staffState', 'Loading staff directory…');
        $('#staffTableCard').addClass('d-none');

        api.get('/api/staff.php', {
            q: $('#staffSearch').val().trim(),
            designation: $('#filterDesignation').val(),
            department: $('#filterDepartment').val(),
            status: $('#filterStatus').val(),
            sort: sortCol,
            dir: sortDir
        })
        .then(res => {
            populateMeta(res.filters_meta);
            const list = res.staff || [];
            $('#staffCountBadge').text(list.length + ' Staff');

            if (!list.length) {
                ui.showEmpty('#staffState', 'No staff members found matching your filters.');
                return;
            }

            ui.clearState('#staffState');
            $('#staffState').addClass('d-none');
            $('#staffTableCard').removeClass('d-none');
            renderRows(list);
        })
        .catch(err => {
            ui.showError('#staffState', err.message || 'Could not load staff directory.');
        });
    }

    function renderRows(list) {
        const \$tbody = $('#staffBody').empty();
        const statusCls = {
            active: 'bg-success-subtle text-success border-success-subtle',
            on_leave: 'bg-warning-subtle text-warning border-warning-subtle',
            resigned: 'bg-secondary-subtle text-secondary border-secondary-subtle',
            retired: 'bg-info-subtle text-info border-info-subtle',
            inactive: 'bg-danger-subtle text-danger border-danger-subtle'
        };

        list.forEach(s => {
            const profileUrl = APP_URL + '/pages/shared/staff_profile.php?id=' + encodeURIComponent(s.id);
            const demoBadge = parseInt(s.is_demo, 10) === 1
                ? '<span class="badge bg-warning-subtle text-warning border border-warning-subtle ms-1" style="font-size:0.65rem;">DEMO</span>'
                : '';
            const reviewBadge = parseInt(s.needs_review, 10) === 1
                ? '<span class="badge bg-danger-subtle text-danger border border-danger-subtle ms-1" style="font-size:0.65rem;">Needs review</span>'
                : '';
            const st = s.status || 'active';

            \$tbody.append(`
                <tr>
                    <td class="font-monospace small fw-semibold text-navy">` + esc(s.employee_id) + `</td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold flex-shrink-0"
                                 style="width:34px;height:34px;background:var(--color-teal);font-size:12px;">
                                ` + esc(initials(s.name)) + `
                            </div>
                            <div class="min-w-0">
                                <a href="` + profileUrl + `" class="fw-semibold text-teal text-decoration-none">` + esc(s.name) + `</a>` + demoBadge + reviewBadge + `
                                <div class="small text-muted text-truncate">` + esc(s.email) + `</div>
                            </div>
                        </div>
                    </td>
                    <td><span class="badge bg-light text-navy border text-capitalize">` + esc(s.role) + `</span></td>
                    <td>
                        <div class="small fw-semibold text-navy">` + esc(s.designation || 'Not specified') + `</div>
                        <div class="small text-muted">` + esc(s.department || 'No department') + `</div>
                    </td>
                    <td class="small font-monospace text-muted">` + esc(s.joining_date || '—') + `</td>
                    <td class="small">
                        <span class="fw-semibold text-navy">` + esc(s.experience_label) + `</span>
                    </td>
                    <td>
                        <span class="badge border text-capitalize ` + (statusCls[st] || 'bg-secondary-subtle text-secondary') + `">` + esc(st.replace('_', ' ')) + `</span>
                    </td>
                    <td class="text-end">
                        <a href="` + profileUrl + `" class="btn btn-sm btn-outline-primary py-1 px-2 d-inline-flex align-items-center gap-1">
                            <i class="bi bi-person-vcard"></i>
                            <span>Profile</span>
                        </a>
                    </td>
                </tr>
            `);
        });
    }

    $(document).on('click', '.sortable-staff', function () {
        const col = $(this).data('sort');
        if (sortCol === col) {
            sortDir = sortDir === 'asc' ? 'desc' : 'asc';
        } else {
            sortCol = col;
            sortDir = 'asc';
        }
        updateSortIcons();
        loadStaff();
    });

    $('#staffSearch').on('input', function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(loadStaff, 300);
    });

    $('#filterDesignation, #filterDepartment, #filterStatus').on('change', loadStaff);

    $('#btnResetStaffFilters').on('click', function () {
        $('#staffSearch').val('');
        $('#filterDesignation').val('');
        $('#filterDepartment').val('');
        $('#filterStatus').val('');
        sortCol = 'name';
        sortDir = 'asc';
        updateSortIcons();
        loadStaff();
    });

    $('#btnCopyStaffPw').on('click', function () {
        const pw = $('#tpStaffSecret').text();
        if (navigator.clipboard && pw) {
            navigator.clipboard.writeText(pw).then(() => ui.showToast('Password copied.', 'info'));
        }
    });
    $('#btnCloseStaffPw').on('click', function () {
        $('#staffTempPwAlert').addClass('d-none');
        $('#tpStaffSecret').text('');
    });

    $('#addStaffForm').on('submit', function (e) {
        e.preventDefault();
        const \$alert = $('#staffModalAlert').addClass('d-none').text('');
        const \$btn = $('#btnSaveStaff').prop('disabled', true);

        api.post('/api/staff.php', {
            name: $('#stName').val().trim(),
            email: $('#stEmail').val().trim(),
            role: $('#stRole').val(),
            employee_id: $('#stEmpId').val().trim(),
            joining_date: $('#stJoinDate').val(),
            designation: $('#stDesig').val().trim(),
            department: $('#stDept').val().trim(),
            employment_type: $('#stEmpType').val(),
            phone: $('#stPhone').val().trim(),
            status: $('#stStatus').val(),
            address: $('#stAddress').val().trim()
        })
        .then(res => {
            ui.showToast(res.message || 'Staff created.', 'success');
            if (res && res.temporary_password) {
                $('#tpStaffName').text(res.name || '');
                $('#tpStaffEmail').text(res.email || '');
                $('#tpStaffSecret').text(res.temporary_password);
                $('#staffTempPwAlert').removeClass('d-none');
            }
            const modal = bootstrap.Modal.getInstance(document.getElementById('addStaffModal'));
            if (modal) modal.hide();
            this.reset();
            metaLoaded = false;
            $('#filterDesignation option:gt(1)').remove();
            $('#filterDepartment option:gt(1)').remove();
            loadStaff();
        })
        .catch(err => {
            \$alert.removeClass('d-none').text(err.message || 'Could not create staff member.');
        })
        .finally(() => {
            \$btn.prop('disabled', false);
        });
    });

    updateSortIcons();
    loadStaff();
});
JS;
?>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
