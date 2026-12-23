<?php
/**
 * CASPA School OS – pages/shared/staff_profile.php
 *
 * Staff Profile with 4 Tabs:
 *   Overview | Qualifications | Working history | Teaching assignments (read-only from class_subjects)
 *
 * Access: Admin (read/write), Principal (read-only). Teachers/Students/Parents get 403.
 */

declare(strict_types=1);

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/staff_queries.php';

session_boot();
require_login();
require_role(['admin', 'principal']);

$user        = current_user();
$pdo         = db();
$isAdmin     = ($user['role'] === 'admin');
$isPrincipal = ($user['role'] === 'principal');

$staffId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$staff   = fetch_staff_base($pdo, $staffId);

if (!$staff) {
    http_response_code(404);
}

$bundle = $staff ? fetch_staff_member_bundle($pdo, $staff) : null;

$pageTitle  = $staff ? ($staff['name'] . ' — Staff Profile') : 'Staff Profile';
$pageRole   = $user['role'];
$activeMenu = 'Staff';
$backHref   = APP_URL . '/pages/admin/staff.php';

$breadcrumbs = [
    ['label' => 'Home',  'href' => APP_URL . ($isPrincipal ? '/pages/principal/dashboard.php' : '/pages/admin/dashboard.php')],
    ['label' => 'Staff', 'href' => $backHref],
    ['label' => $staff ? $staff['name'] : 'Not Found', 'href' => ''],
];

require_once ROOT . '/includes/layout_header.php';
?>

<?php if (!$staff || !$bundle): ?>
    <div class="caspa-card text-center py-5">
        <div class="fs-1 text-muted mb-2"><i class="bi bi-search"></i></div>
        <h3 class="text-navy fw-bold">Staff Member Not Found</h3>
        <p class="text-muted">The requested staff profile does not exist.</p>
        <a href="<?= htmlspecialchars($backHref, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-caspa-primary mt-2">
            <i class="bi bi-arrow-left me-1"></i>Staff Directory
        </a>
    </div>
<?php else: ?>
    <?php
    $quals       = $bundle['qualifications'];
    $workHistory = $bundle['work_history'];
    $assignments = $bundle['teaching_assignments'];
    $exp         = $bundle['experience'];

    $nameParts = array_values(array_filter(explode(' ', trim((string) $staff['name']))));
    $initials  = count($nameParts) > 1
        ? strtoupper(substr($nameParts[0], 0, 1) . substr(end($nameParts), 0, 1))
        : strtoupper(substr($nameParts[0] ?? 'S', 0, 2));

    $statusBadges = [
        'active'   => 'bg-success-subtle text-success border-success-subtle',
        'on_leave' => 'bg-warning-subtle text-warning border-warning-subtle',
        'resigned' => 'bg-secondary-subtle text-secondary border-secondary-subtle',
        'retired'  => 'bg-info-subtle text-info border-info-subtle',
        'inactive' => 'bg-danger-subtle text-danger border-danger-subtle',
    ];
    $stVal   = (string) ($staff['status'] ?? 'active');
    $stBadge = $statusBadges[$stVal] ?? 'bg-secondary-subtle text-secondary';
    ?>

    <!-- Top Banner -->
    <div class="caspa-card mb-4 p-4">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold shadow-sm flex-shrink-0"
                     style="width: 68px; height: 68px; font-size: 1.5rem; background: linear-gradient(135deg, var(--color-navy) 0%, var(--color-teal) 100%);">
                    <?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?>
                </div>
                <div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h2 class="text-navy fw-bold mb-0"><?= htmlspecialchars((string) $staff['name'], ENT_QUOTES, 'UTF-8') ?></h2>
                        <span class="badge bg-light text-navy border text-capitalize"><?= htmlspecialchars((string) $staff['role'], ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="badge bg-light text-secondary border font-monospace"><?= htmlspecialchars((string) $staff['employee_id'], ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="badge border text-capitalize <?= $stBadge ?>"><?= htmlspecialchars(str_replace('_', ' ', $stVal), ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if (!empty($staff['needs_review'])): ?>
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Needs review</span>
                        <?php endif; ?>
                        <?php if (!empty($staff['is_demo'])): ?>
                            <span class="badge bg-warning-subtle text-warning border border-warning-subtle">DEMO</span>
                        <?php endif; ?>
                    </div>
                    <div class="text-muted small mt-1">
                        <i class="bi bi-envelope me-1"></i><?= htmlspecialchars((string) $staff['email'], ENT_QUOTES, 'UTF-8') ?>
                        <?php if (!empty($staff['designation'])): ?>
                            <span class="mx-2">&bull;</span><?= htmlspecialchars((string) $staff['designation'], ENT_QUOTES, 'UTF-8') ?>
                        <?php endif; ?>
                        <?php if (!empty($staff['department'])): ?>
                            <span class="mx-2">&bull;</span><?= htmlspecialchars((string) $staff['department'], ENT_QUOTES, 'UTF-8') ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if ($isAdmin): ?>
                <button type="button" class="btn btn-caspa-primary btn-sm" data-bs-toggle="modal" data-bs-target="#editStaffProfileModal">
                    <i class="bi bi-pencil-square me-1"></i>Edit Profile
                </button>
                <?php endif; ?>
                <a href="<?= htmlspecialchars($backHref, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left me-1"></i>Staff Directory
                </a>
            </div>
        </div>

        <!-- Computed Experience Summary Strip -->
        <div class="row g-2 mt-3 pt-3 border-top text-center text-md-start">
            <div class="col-12 col-md-4">
                <div class="p-2 rounded bg-light border">
                    <div class="small text-muted">Total Computed Experience</div>
                    <div class="fw-bold text-navy fs-5"><?= htmlspecialchars((string) $exp['total']['label'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>
            <div class="col-6 col-md-4">
                <div class="p-2 rounded bg-light border">
                    <div class="small text-muted">Previous Jobs</div>
                    <div class="fw-bold text-teal fs-6"><?= htmlspecialchars((string) $exp['previous_jobs']['label'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>
            <div class="col-6 col-md-4">
                <div class="p-2 rounded bg-light border">
                    <div class="small text-muted">Current School Tenure</div>
                    <div class="fw-bold text-navy fs-6"><?= htmlspecialchars((string) $exp['current_tenure']['label'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabs -->
    <ul class="nav nav-tabs mb-4" id="staffProfileTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="stab-overview" data-bs-toggle="tab" data-bs-target="#spane-overview" type="button" role="tab">
                <i class="bi bi-person-vcard me-1"></i>Overview
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="stab-qual" data-bs-toggle="tab" data-bs-target="#spane-qual" type="button" role="tab">
                <i class="bi bi-award me-1"></i>Qualifications
                <span class="badge bg-light text-navy border ms-1"><?= count($quals) ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="stab-work" data-bs-toggle="tab" data-bs-target="#spane-work" type="button" role="tab">
                <i class="bi bi-briefcase me-1"></i>Working history
                <span class="badge bg-light text-navy border ms-1"><?= count($workHistory) ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="stab-teach" data-bs-toggle="tab" data-bs-target="#spane-teach" type="button" role="tab">
                <i class="bi bi-book-half me-1"></i>Teaching assignments
                <span class="badge bg-light text-navy border ms-1"><?= count($assignments) ?></span>
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- TAB 1: OVERVIEW -->
        <div class="tab-pane fade show active" id="spane-overview" role="tabpanel">
            <div class="caspa-card">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="caspa-card-title mb-0">Employment &amp; Contact Information</h5>
                    <?php if ($isAdmin): ?>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editStaffProfileModal">
                        <i class="bi bi-pencil me-1"></i>Edit
                    </button>
                    <?php endif; ?>
                </div>
                <dl class="row mb-0 small">
                    <dt class="col-5 col-sm-3 text-muted">Employee ID:</dt>
                    <dd class="col-7 col-sm-9 font-monospace fw-semibold"><?= htmlspecialchars((string) $staff['employee_id'], ENT_QUOTES, 'UTF-8') ?></dd>

                    <dt class="col-5 col-sm-3 text-muted">System Role:</dt>
                    <dd class="col-7 col-sm-9 text-capitalize"><?= htmlspecialchars((string) $staff['role'], ENT_QUOTES, 'UTF-8') ?></dd>

                    <dt class="col-5 col-sm-3 text-muted">Designation:</dt>
                    <dd class="col-7 col-sm-9"><?= !empty($staff['designation']) ? htmlspecialchars((string) $staff['designation'], ENT_QUOTES, 'UTF-8') : 'Not specified' ?></dd>

                    <dt class="col-5 col-sm-3 text-muted">Department:</dt>
                    <dd class="col-7 col-sm-9"><?= !empty($staff['department']) ? htmlspecialchars((string) $staff['department'], ENT_QUOTES, 'UTF-8') : 'Not specified' ?></dd>

                    <dt class="col-5 col-sm-3 text-muted">Employment Type:</dt>
                    <dd class="col-7 col-sm-9 text-capitalize"><?= htmlspecialchars(str_replace('_', ' ', (string) $staff['employment_type']), ENT_QUOTES, 'UTF-8') ?></dd>

                    <dt class="col-5 col-sm-3 text-muted">Joining Date:</dt>
                    <dd class="col-7 col-sm-9 font-monospace"><?= !empty($staff['joining_date']) ? htmlspecialchars((string) $staff['joining_date'], ENT_QUOTES, 'UTF-8') : 'Not set' ?></dd>

                    <dt class="col-5 col-sm-3 text-muted">Phone:</dt>
                    <dd class="col-7 col-sm-9"><?= !empty($staff['phone']) ? htmlspecialchars((string) $staff['phone'], ENT_QUOTES, 'UTF-8') : 'Not provided' ?></dd>

                    <dt class="col-5 col-sm-3 text-muted">Address:</dt>
                    <dd class="col-7 col-sm-9"><?= !empty($staff['address']) ? nl2br(htmlspecialchars((string) $staff['address'], ENT_QUOTES, 'UTF-8')) : 'Not provided' ?></dd>

                    <dt class="col-5 col-sm-3 text-muted">Status:</dt>
                    <dd class="col-7 col-sm-9"><span class="badge border text-capitalize <?= $stBadge ?>"><?= htmlspecialchars(str_replace('_', ' ', $stVal), ENT_QUOTES, 'UTF-8') ?></span></dd>

                    <dt class="col-5 col-sm-3 text-muted">Profile Review:</dt>
                    <dd class="col-7 col-sm-9">
                        <?php if (!empty($staff['needs_review'])): ?>
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Needs review</span>
                        <?php else: ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle">Reviewed</span>
                        <?php endif; ?>
                    </dd>
                </dl>
            </div>
        </div>

        <!-- TAB 2: QUALIFICATIONS -->
        <div class="tab-pane fade" id="spane-qual" role="tabpanel">
            <div class="caspa-card p-0 overflow-hidden">
                <div class="p-3 border-bottom d-flex justify-content-between align-items-center bg-white">
                    <h5 class="caspa-card-title mb-0">Academic &amp; Professional Qualifications</h5>
                    <?php if ($isAdmin): ?>
                    <button type="button" class="btn btn-caspa-primary btn-sm" id="btnOpenAddQual">
                        <i class="bi bi-plus-circle me-1"></i>Add Qualification
                    </button>
                    <?php endif; ?>
                </div>
                <?php if (empty($quals)): ?>
                    <div class="p-5 text-center text-muted">
                        <i class="bi bi-award fs-2 d-block mb-2"></i>
                        No qualifications recorded yet.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table caspa-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Degree / Certification</th>
                                    <th>Institution</th>
                                    <th>Year Completed</th>
                                    <?php if ($isAdmin): ?>
                                    <th class="text-end">Action</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($quals as $q): ?>
                                <tr>
                                    <td class="fw-semibold text-navy"><?= htmlspecialchars((string) $q['degree'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars((string) $q['institution'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="font-monospace small"><?= !empty($q['year_completed']) ? htmlspecialchars((string) $q['year_completed'], ENT_QUOTES, 'UTF-8') : '—' ?></td>
                                    <?php if ($isAdmin): ?>
                                    <td class="text-end">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-secondary btn-edit-qual"
                                                data-qual='<?= htmlspecialchars(json_encode($q, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'>
                                            <i class="bi bi-pencil"></i> Edit
                                        </button>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- TAB 3: WORKING HISTORY -->
        <div class="tab-pane fade" id="spane-work" role="tabpanel">
            <div class="caspa-card p-0 overflow-hidden">
                <div class="p-3 border-bottom d-flex justify-content-between align-items-center bg-white">
                    <div>
                        <h5 class="caspa-card-title mb-0">Prior Working History</h5>
                        <div class="small text-muted">Total experience is computed dynamically from prior jobs plus current school tenure.</div>
                    </div>
                    <?php if ($isAdmin): ?>
                    <button type="button" class="btn btn-caspa-primary btn-sm" id="btnOpenAddWork">
                        <i class="bi bi-plus-circle me-1"></i>Add Work History
                    </button>
                    <?php endif; ?>
                </div>
                <?php if (empty($workHistory)): ?>
                    <div class="p-5 text-center text-muted">
                        <i class="bi bi-briefcase fs-2 d-block mb-2"></i>
                        No prior work history recorded yet.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table caspa-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Organisation</th>
                                    <th>Position</th>
                                    <th>From</th>
                                    <th>To</th>
                                    <th>Notes</th>
                                    <?php if ($isAdmin): ?>
                                    <th class="text-end">Action</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($workHistory as $w): ?>
                                <tr>
                                    <td class="fw-semibold text-navy"><?= htmlspecialchars((string) $w['organisation'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars((string) $w['position'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="font-monospace small"><?= htmlspecialchars((string) $w['from_date'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="font-monospace small"><?= !empty($w['to_date']) ? htmlspecialchars((string) $w['to_date'], ENT_QUOTES, 'UTF-8') : 'Present' ?></td>
                                    <td class="small text-muted"><?= !empty($w['notes']) ? htmlspecialchars((string) $w['notes'], ENT_QUOTES, 'UTF-8') : '—' ?></td>
                                    <?php if ($isAdmin): ?>
                                    <td class="text-end">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-secondary btn-edit-work"
                                                data-work='<?= htmlspecialchars(json_encode($w, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'>
                                            <i class="bi bi-pencil"></i> Edit
                                        </button>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- TAB 4: TEACHING ASSIGNMENTS (READ-ONLY FROM class_subjects) -->
        <div class="tab-pane fade" id="spane-teach" role="tabpanel">
            <div class="caspa-card p-0 overflow-hidden">
                <div class="p-3 border-bottom d-flex justify-content-between align-items-center bg-white">
                    <div>
                        <h5 class="caspa-card-title mb-0">Teaching Assignments (Read-Only)</h5>
                        <div class="small text-muted">Sourced directly from active class-subject allocations.</div>
                    </div>
                </div>
                <?php if (empty($assignments)): ?>
                    <div class="p-5 text-center text-muted">
                        <i class="bi bi-book fs-2 d-block mb-2"></i>
                        No teaching assignments linked to this staff member.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table caspa-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Class &amp; Section</th>
                                    <th>Academic Year</th>
                                    <th>Subject</th>
                                    <th>Course Code</th>
                                    <th>Class Teacher</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($assignments as $a): ?>
                                <tr>
                                    <td>
                                        <span class="badge badge-navy"><?= htmlspecialchars($a['class_name'] . ' - ' . $a['class_section'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td class="small"><?= htmlspecialchars((string) $a['academic_year'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="fw-semibold text-navy"><?= htmlspecialchars((string) $a['subject_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><span class="badge bg-light text-navy border font-monospace"><?= htmlspecialchars((string) $a['subject_code'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td>
                                        <?php if (!empty($a['is_class_teacher'])): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">Yes</span>
                                        <?php else: ?>
                                            <span class="text-muted small">No</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($isAdmin): ?>
    <!-- Modal: Edit Staff Profile -->
    <div class="modal fade" id="editStaffProfileModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header" style="background-color: var(--color-navy);">
                    <h5 class="modal-title text-white"><i class="bi bi-pencil-square me-2"></i>Edit Staff Profile</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="editStaffProfileForm">
                    <div class="modal-body p-4">
                        <div id="spModalAlert" class="alert alert-danger d-none small py-2"></div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="spEmpId" class="caspa-form-label">Employee ID <span class="text-danger">*</span></label>
                                <input type="text" id="spEmpId" class="form-control caspa-input text-uppercase" value="<?= htmlspecialchars((string) $staff['employee_id'], ENT_QUOTES, 'UTF-8') ?>" required maxlength="40">
                            </div>
                            <div class="col-md-4">
                                <label for="spDesig" class="caspa-form-label">Designation</label>
                                <input type="text" id="spDesig" class="form-control caspa-input" value="<?= htmlspecialchars((string) ($staff['designation'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" maxlength="100">
                            </div>
                            <div class="col-md-4">
                                <label for="spDept" class="caspa-form-label">Department</label>
                                <input type="text" id="spDept" class="form-control caspa-input" value="<?= htmlspecialchars((string) ($staff['department'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" maxlength="100">
                            </div>
                            <div class="col-md-4">
                                <label for="spEmpType" class="caspa-form-label">Employment Type</label>
                                <select id="spEmpType" class="form-select caspa-input">
                                    <?php foreach (['full_time' => 'Full Time', 'part_time' => 'Part Time', 'contract' => 'Contract', 'visiting' => 'Visiting'] as $k => $lbl): ?>
                                    <option value="<?= $k ?>" <?= ($staff['employment_type'] ?? 'full_time') === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="spJoinDate" class="caspa-form-label">Joining Date</label>
                                <input type="date" id="spJoinDate" class="form-control caspa-input" value="<?= htmlspecialchars((string) ($staff['joining_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-md-4">
                                <label for="spStatus" class="caspa-form-label">Status</label>
                                <select id="spStatus" class="form-select caspa-input">
                                    <?php foreach (['active' => 'Active', 'on_leave' => 'On Leave', 'resigned' => 'Resigned', 'retired' => 'Retired', 'inactive' => 'Inactive'] as $k => $lbl): ?>
                                    <option value="<?= $k ?>" <?= $stVal === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="spPhone" class="caspa-form-label">Phone</label>
                                <input type="text" id="spPhone" class="form-control caspa-input" value="<?= htmlspecialchars((string) ($staff['phone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" maxlength="30">
                            </div>
                            <div class="col-md-6 d-flex align-items-end">
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" id="spNeedsReview">
                                    <label class="form-check-label small" for="spNeedsReview">Mark as still needing review (leave unchecked if reviewed)</label>
                                </div>
                            </div>
                            <div class="col-12">
                                <label for="spAddress" class="caspa-form-label">Address</label>
                                <textarea id="spAddress" class="form-control caspa-input" rows="2"><?= htmlspecialchars((string) ($staff['address'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-caspa-primary" id="btnSaveStaffProfile">Save Profile</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal: Add / Edit Qualification -->
    <div class="modal fade" id="qualModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header" style="background-color: var(--color-navy);">
                    <h5 class="modal-title text-white" id="qualModalTitle">Add Qualification</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="qualForm">
                    <input type="hidden" id="qualId" value="">
                    <div class="modal-body p-4">
                        <div id="qualModalAlert" class="alert alert-danger d-none small py-2"></div>
                        <div class="mb-3">
                            <label for="qualDegree" class="caspa-form-label">Degree / Certificate <span class="text-danger">*</span></label>
                            <input type="text" id="qualDegree" class="form-control caspa-input" placeholder="e.g. M.Sc. Mathematics, B.Ed." required maxlength="150">
                        </div>
                        <div class="mb-3">
                            <label for="qualInst" class="caspa-form-label">Institution <span class="text-danger">*</span></label>
                            <input type="text" id="qualInst" class="form-control caspa-input" required maxlength="180">
                        </div>
                        <div class="mb-3">
                            <label for="qualYear" class="caspa-form-label">Year Completed</label>
                            <input type="number" id="qualYear" class="form-control caspa-input" min="1940" max="<?= date('Y') ?>" placeholder="e.g. 2018">
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-caspa-primary" id="btnSaveQual">Save Qualification</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal: Add / Edit Work History -->
    <div class="modal fade" id="workModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header" style="background-color: var(--color-navy);">
                    <h5 class="modal-title text-white" id="workModalTitle">Add Work History</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="workForm">
                    <input type="hidden" id="workId" value="">
                    <div class="modal-body p-4">
                        <div id="workModalAlert" class="alert alert-danger d-none small py-2"></div>
                        <div class="mb-3">
                            <label for="workOrg" class="caspa-form-label">Organisation <span class="text-danger">*</span></label>
                            <input type="text" id="workOrg" class="form-control caspa-input" required maxlength="180">
                        </div>
                        <div class="mb-3">
                            <label for="workPos" class="caspa-form-label">Position / Role <span class="text-danger">*</span></label>
                            <input type="text" id="workPos" class="form-control caspa-input" required maxlength="120">
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-6">
                                <label for="workFrom" class="caspa-form-label">From Date <span class="text-danger">*</span></label>
                                <input type="date" id="workFrom" class="form-control caspa-input" required>
                            </div>
                            <div class="col-6">
                                <label for="workTo" class="caspa-form-label">To Date</label>
                                <input type="date" id="workTo" class="form-control caspa-input">
                            </div>
                        </div>
                        <div class="mb-2">
                            <label for="workNotes" class="caspa-form-label">Notes</label>
                            <textarea id="workNotes" class="form-control caspa-input" rows="2"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-caspa-primary" id="btnSaveWork">Save Work History</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>
<?php endif; ?>

<?php if ($staff && $bundle && $isAdmin): ?>
<?php
$staffIdJs = (int) $staff['id'];
$inlineJs = <<<JS
$(function () {
    'use strict';
    const staffId = {$staffIdJs};

    const savedTab = sessionStorage.getItem('staff_tab_' + staffId);
    if (savedTab) {
        const el = document.getElementById(savedTab);
        if (el) new bootstrap.Tab(el).show();
    }
    $('#staffProfileTabs button[data-bs-toggle="tab"]').on('shown.bs.tab', function (e) {
        sessionStorage.setItem('staff_tab_' + staffId, e.target.id);
    });

    $('#editStaffProfileForm').on('submit', function (e) {
        e.preventDefault();
        const \$alert = $('#spModalAlert').addClass('d-none').text('');
        const \$btn = $('#btnSaveStaffProfile').prop('disabled', true);

        api.post('/api/staff_member.php', {
            action: 'update_profile',
            staff_id: staffId,
            employee_id: $('#spEmpId').val().trim(),
            designation: $('#spDesig').val().trim(),
            department: $('#spDept').val().trim(),
            employment_type: $('#spEmpType').val(),
            joining_date: $('#spJoinDate').val(),
            status: $('#spStatus').val(),
            phone: $('#spPhone').val().trim(),
            address: $('#spAddress').val().trim(),
            needs_review: $('#spNeedsReview').is(':checked') ? '1' : '0'
        })
        .then(() => {
            ui.showToast('Staff profile updated.', 'success');
            window.location.reload();
        })
        .catch(err => {
            \$alert.removeClass('d-none').text(err.message);
            \$btn.prop('disabled', false);
        });
    });

    const qualModal = new bootstrap.Modal(document.getElementById('qualModal'));
    $('#btnOpenAddQual').on('click', function () {
        $('#qualModalTitle').text('Add Qualification');
        $('#qualId').val('');
        $('#qualForm')[0].reset();
        $('#qualModalAlert').addClass('d-none');
        qualModal.show();
    });

    $(document).on('click', '.btn-edit-qual', function () {
        const q = $(this).data('qual');
        $('#qualModalTitle').text('Edit Qualification');
        $('#qualId').val(q.id || '');
        $('#qualDegree').val(q.degree || '');
        $('#qualInst').val(q.institution || '');
        $('#qualYear').val(q.year_completed || '');
        $('#qualModalAlert').addClass('d-none');
        qualModal.show();
    });

    $('#qualForm').on('submit', function (e) {
        e.preventDefault();
        const \$alert = $('#qualModalAlert').addClass('d-none').text('');
        const \$btn = $('#btnSaveQual').prop('disabled', true);
        const qualId = $('#qualId').val();

        api.post('/api/staff_member.php', {
            action: qualId ? 'update_qualification' : 'add_qualification',
            staff_id: staffId,
            qualification_id: qualId,
            degree: $('#qualDegree').val().trim(),
            institution: $('#qualInst').val().trim(),
            year_completed: $('#qualYear').val().trim()
        })
        .then(() => {
            ui.showToast('Qualification saved.', 'success');
            sessionStorage.setItem('staff_tab_' + staffId, 'stab-qual');
            window.location.reload();
        })
        .catch(err => {
            \$alert.removeClass('d-none').text(err.message);
            \$btn.prop('disabled', false);
        });
    });

    const workModal = new bootstrap.Modal(document.getElementById('workModal'));
    $('#btnOpenAddWork').on('click', function () {
        $('#workModalTitle').text('Add Work History');
        $('#workId').val('');
        $('#workForm')[0].reset();
        $('#workModalAlert').addClass('d-none');
        workModal.show();
    });

    $(document).on('click', '.btn-edit-work', function () {
        const w = $(this).data('work');
        $('#workModalTitle').text('Edit Work History');
        $('#workId').val(w.id || '');
        $('#workOrg').val(w.organisation || '');
        $('#workPos').val(w.position || '');
        $('#workFrom').val(w.from_date || '');
        $('#workTo').val(w.to_date || '');
        $('#workNotes').val(w.notes || '');
        $('#workModalAlert').addClass('d-none');
        workModal.show();
    });

    $('#workForm').on('submit', function (e) {
        e.preventDefault();
        const \$alert = $('#workModalAlert').addClass('d-none').text('');
        const \$btn = $('#btnSaveWork').prop('disabled', true);
        const workId = $('#workId').val();

        api.post('/api/staff_member.php', {
            action: workId ? 'update_work_history' : 'add_work_history',
            staff_id: staffId,
            work_id: workId,
            organisation: $('#workOrg').val().trim(),
            position: $('#workPos').val().trim(),
            from_date: $('#workFrom').val(),
            to_date: $('#workTo').val(),
            notes: $('#workNotes').val().trim()
        })
        .then(() => {
            ui.showToast('Work history saved.', 'success');
            sessionStorage.setItem('staff_tab_' + staffId, 'stab-work');
            window.location.reload();
        })
        .catch(err => {
            \$alert.removeClass('d-none').text(err.message);
            \$btn.prop('disabled', false);
        });
    });
});
JS;
?>
<?php endif; ?>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
