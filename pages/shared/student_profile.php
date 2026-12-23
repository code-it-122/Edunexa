<?php
/**
 * CASPA School OS – pages/shared/student_profile.php
 *
 * Detailed Student Profile with 5 Tabs:
 *   Overview | Education background | Admission/class history | Attendance | Academic performance
 *
 * Access: Scoped via can_view_student() (Admin/Principal all, Teacher own classes,
 *         Student self only, Parent linked children only). Returns 403 otherwise.
 * Editing: Admin only (Principal, Teacher, Student, Parent are read-only).
 * Data query shared with api/student.php via includes/student_queries.php.
 */

declare(strict_types=1);

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/student_queries.php';

session_boot();
require_login();

$user = current_user();
$pdo  = db();

$studentId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

// 1. Shared base student query
$student = fetch_student_base($pdo, $studentId);

// 2. Scope check
$isAllowed = $student ? can_view_student($user, $student) : false;

if ($student && !$isAllowed) {
    http_response_code(403);
}

// 3. Role-aware back navigation & edit permission
$isAdmin   = ($user['role'] === 'admin');
$isTeacher = ($user['role'] === 'teacher');
$isStaff   = in_array($user['role'], ['admin', 'principal', 'teacher'], true);
$backHref  = $isTeacher
    ? APP_URL . '/pages/teacher/students.php'
    : ($isStaff
        ? APP_URL . '/pages/admin/students.php'
        : APP_URL . '/pages/' . $user['role'] . '/dashboard.php');
$backLabel = $isTeacher
    ? 'My Students'
    : ($isStaff ? 'Students Directory' : ucfirst($user['role']) . ' Dashboard');

$pageTitle  = $student ? $student['name'] : 'Student Profile';
$pageRole   = $user['role'];
$activeMenu = $isTeacher ? 'My Students' : 'Students';

$breadcrumbs = [
    ['label' => ucfirst($user['role']), 'href' => APP_URL . '/pages/' . $user['role'] . '/dashboard.php'],
];
if ($isStaff) {
    $breadcrumbs[] = ['label' => 'Students', 'href' => APP_URL . '/pages/admin/students.php'];
}
$breadcrumbs[] = ['label' => $pageTitle, 'href' => ''];

require_once ROOT . '/includes/layout_header.php';
?>

<?php if (!$student): ?>
    <div class="caspa-card text-center py-5">
        <div class="fs-1 text-muted mb-2"><i class="bi bi-search"></i></div>
        <h3 class="text-navy fw-bold">Student Not Found</h3>
        <p class="text-muted">The student profile you requested does not exist or may have been removed.</p>
        <a href="<?= htmlspecialchars($backHref, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-caspa-primary mt-2">
            <i class="bi bi-arrow-left me-1"></i><?= htmlspecialchars($backLabel, ENT_QUOTES, 'UTF-8') ?>
        </a>
    </div>
<?php elseif (!$isAllowed): ?>
    <div class="caspa-card text-center py-5 border-danger-subtle">
        <div class="fs-1 text-danger mb-2"><i class="bi bi-shield-lock-fill"></i></div>
        <h3 class="text-danger fw-bold">403 – Access Denied</h3>
        <p class="text-muted mx-auto" style="max-width: 500px;">
            You do not have permission to view this student.
            <?php if ($user['role'] === 'teacher'): ?>
                Teachers are strictly restricted to students in their assigned classes.
            <?php else: ?>
                Your current role access scope does not include this student.
            <?php endif; ?>
        </p>
        <a href="<?= htmlspecialchars($backHref, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-secondary mt-2">
            <i class="bi bi-arrow-left me-1"></i><?= htmlspecialchars($backLabel, ENT_QUOTES, 'UTF-8') ?>
        </a>
    </div>
<?php else: ?>
    <?php
    // Shared bundle query (same helper as api/student.php)
    $bundle           = fetch_student_profile_bundle($pdo, $student);
    $parents          = $bundle['parents'];
    $educationHistory = $bundle['education_history'];
    $classHistory     = $bundle['class_history'];
    $att              = $bundle['attendance'];
    $perf             = $bundle['performance'];

    $allClasses = [];
    $allYears   = [];
    if ($isAdmin) {
        $allClasses = $pdo->query('SELECT c.id, c.name, c.section, c.academic_year_id, ay.label AS academic_year FROM classes c JOIN academic_years ay ON ay.id = c.academic_year_id ORDER BY c.name ASC, c.section ASC')->fetchAll();
        $allYears   = $pdo->query('SELECT id, label, is_current FROM academic_years ORDER BY is_current DESC, id DESC')->fetchAll();
    }

    $totalDays   = (int) $att['total_days'];
    $presentDays = (int) $att['present_days'];
    $absentDays  = (int) $att['absent_days'];
    $lateDays    = (int) $att['late_days'];
    $excusedDays = (int) $att['excused_days'];
    $attRate     = $att['rate'];
    $recentAttendance = $att['recent'];

    $nameParts = array_values(array_filter(explode(' ', trim((string) $student['name']))));
    $initials  = count($nameParts) > 1
        ? strtoupper(substr($nameParts[0], 0, 1) . substr(end($nameParts), 0, 1))
        : strtoupper(substr($nameParts[0] ?? 'S', 0, 2));

    $statusBadges = [
        'active'      => 'bg-success-subtle text-success border-success-subtle',
        'transferred' => 'bg-info-subtle text-info border-info-subtle',
        'graduated'   => 'bg-primary-subtle text-primary border-primary-subtle',
        'withdrawn'   => 'bg-danger-subtle text-danger border-danger-subtle',
    ];
    $studentStatus = (string) ($student['status'] ?? 'active');
    $statusClass   = $statusBadges[$studentStatus] ?? 'bg-secondary-subtle text-secondary';
    $classLabel    = (!empty($student['class_name']) && !empty($student['class_section']))
        ? $student['class_name'] . ' - ' . $student['class_section']
        : 'Unassigned';
    ?>

    <!-- Top Profile Banner -->
    <div class="caspa-card mb-4 p-4">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold shadow-sm flex-shrink-0"
                     style="width: 68px; height: 68px; font-size: 1.5rem; background: linear-gradient(135deg, var(--color-navy) 0%, var(--color-teal) 100%);">
                    <?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?>
                </div>
                <div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h2 class="text-navy fw-bold mb-0"><?= htmlspecialchars((string) $student['name'], ENT_QUOTES, 'UTF-8') ?></h2>
                        <span class="badge badge-navy"><?= htmlspecialchars($classLabel, ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="badge bg-light text-secondary border font-monospace">
                            <?= htmlspecialchars((string) $student['admission_number'], ENT_QUOTES, 'UTF-8') ?>
                        </span>
                        <span class="badge border text-capitalize <?= $statusClass ?>">
                            <?= htmlspecialchars($studentStatus, ENT_QUOTES, 'UTF-8') ?>
                        </span>
                        <?php if (!empty($student['is_demo'])): ?>
                            <span class="badge bg-warning-subtle text-warning border border-warning-subtle">DEMO</span>
                        <?php endif; ?>
                    </div>
                    <div class="text-muted small mt-1">
                        <i class="bi bi-envelope me-1"></i><?= htmlspecialchars((string) $student['email'], ENT_QUOTES, 'UTF-8') ?>
                        <?php if (!empty($student['academic_year'])): ?>
                            <span class="mx-2">&bull;</span>
                            <i class="bi bi-calendar3 me-1"></i>Academic Year: <?= htmlspecialchars((string) $student['academic_year'], ENT_QUOTES, 'UTF-8') ?>
                        <?php endif; ?>
                        <?php if (!empty($student['phone'])): ?>
                            <span class="mx-2">&bull;</span>
                            <i class="bi bi-telephone me-1"></i><?= htmlspecialchars((string) $student['phone'], ENT_QUOTES, 'UTF-8') ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if ($isAdmin): ?>
                <button type="button" class="btn btn-caspa-primary btn-sm" data-bs-toggle="modal" data-bs-target="#editAdmissionModal">
                    <i class="bi bi-pencil-square me-1"></i>Edit Admission
                </button>
                <?php endif; ?>
                <a href="<?= htmlspecialchars($backHref, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left me-1"></i><?= htmlspecialchars($backLabel, ENT_QUOTES, 'UTF-8') ?>
                </a>
            </div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <ul class="nav nav-tabs mb-4" id="studentProfileTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="tab-overview" data-bs-toggle="tab" data-bs-target="#pane-overview" type="button" role="tab">
                <i class="bi bi-person-lines-fill me-1"></i>Overview
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-education" data-bs-toggle="tab" data-bs-target="#pane-education" type="button" role="tab">
                <i class="bi bi-journal-bookmark me-1"></i>Education background
                <span class="badge bg-light text-navy border ms-1"><?= count($educationHistory) ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-history" data-bs-toggle="tab" data-bs-target="#pane-history" type="button" role="tab">
                <i class="bi bi-clock-history me-1"></i>Admission / class history
                <span class="badge bg-light text-navy border ms-1"><?= count($classHistory) ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-attendance" data-bs-toggle="tab" data-bs-target="#pane-attendance" type="button" role="tab">
                <i class="bi bi-calendar-check me-1"></i>Attendance
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-performance" data-bs-toggle="tab" data-bs-target="#pane-performance" type="button" role="tab">
                <i class="bi bi-bar-chart-line me-1"></i>Academic performance
            </button>
        </li>
    </ul>

    <div class="tab-content" id="studentProfileTabContent">
        <!-- TAB 1: OVERVIEW -->
        <div class="tab-pane fade show active" id="pane-overview" role="tabpanel">
            <div class="row g-4">
                <div class="col-12 col-lg-7">
                    <div class="caspa-card h-100">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="caspa-card-title mb-0 d-flex align-items-center gap-2">
                                <i class="bi bi-person-vcard text-teal"></i>
                                <span>Student &amp; Admission Overview</span>
                            </h5>
                            <?php if ($isAdmin): ?>
                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editAdmissionModal">
                                <i class="bi bi-pencil me-1"></i>Edit
                            </button>
                            <?php endif; ?>
                        </div>
                        <dl class="row mb-0 small">
                            <dt class="col-5 col-sm-4 text-muted">Admission No:</dt>
                            <dd class="col-7 col-sm-8 font-monospace fw-semibold"><?= htmlspecialchars((string) $student['admission_number'], ENT_QUOTES, 'UTF-8') ?></dd>

                            <dt class="col-5 col-sm-4 text-muted">Class &amp; Section:</dt>
                            <dd class="col-7 col-sm-8"><?= htmlspecialchars($classLabel, ENT_QUOTES, 'UTF-8') ?></dd>

                            <dt class="col-5 col-sm-4 text-muted">Class Teacher:</dt>
                            <dd class="col-7 col-sm-8"><?= htmlspecialchars((string) ($student['class_teacher_name'] ?? 'Not assigned'), ENT_QUOTES, 'UTF-8') ?></dd>

                            <dt class="col-5 col-sm-4 text-muted">Admission Date:</dt>
                            <dd class="col-7 col-sm-8 font-monospace"><?= !empty($student['admission_date']) ? htmlspecialchars((string) $student['admission_date'], ENT_QUOTES, 'UTF-8') : 'Not specified' ?></dd>

                            <dt class="col-5 col-sm-4 text-muted">Admission Type:</dt>
                            <dd class="col-7 col-sm-8 text-capitalize"><?= htmlspecialchars((string) ($student['admission_type'] ?? 'new'), ENT_QUOTES, 'UTF-8') ?></dd>

                            <dt class="col-5 col-sm-4 text-muted">Enrollment Status:</dt>
                            <dd class="col-7 col-sm-8"><span class="badge border text-capitalize <?= $statusClass ?>"><?= htmlspecialchars($studentStatus, ENT_QUOTES, 'UTF-8') ?></span></dd>

                            <dt class="col-5 col-sm-4 text-muted">Gender:</dt>
                            <dd class="col-7 col-sm-8 text-capitalize"><?= htmlspecialchars((string) ($student['gender'] ?? 'Not specified'), ENT_QUOTES, 'UTF-8') ?></dd>

                            <dt class="col-5 col-sm-4 text-muted">Date of Birth:</dt>
                            <dd class="col-7 col-sm-8 font-monospace"><?= !empty($student['date_of_birth']) ? htmlspecialchars((string) $student['date_of_birth'], ENT_QUOTES, 'UTF-8') : 'Not provided' ?></dd>

                            <dt class="col-5 col-sm-4 text-muted">Phone:</dt>
                            <dd class="col-7 col-sm-8"><?= !empty($student['phone']) ? htmlspecialchars((string) $student['phone'], ENT_QUOTES, 'UTF-8') : 'Not provided' ?></dd>

                            <dt class="col-5 col-sm-4 text-muted">Address:</dt>
                            <dd class="col-7 col-sm-8"><?= !empty($student['address']) ? nl2br(htmlspecialchars((string) $student['address'], ENT_QUOTES, 'UTF-8')) : 'Not provided' ?></dd>

                            <dt class="col-5 col-sm-4 text-muted">Account Status:</dt>
                            <dd class="col-7 col-sm-8">
                                <?php if (!empty($student['is_active'])): ?>
                                    <span class="badge bg-success-subtle text-success"><i class="bi bi-check-circle me-1"></i>Active</span>
                                <?php else: ?>
                                    <span class="badge bg-danger-subtle text-danger">Inactive</span>
                                <?php endif; ?>
                            </dd>
                        </dl>
                    </div>
                </div>

                <div class="col-12 col-lg-5">
                    <div class="caspa-card h-100">
                        <h5 class="caspa-card-title mb-3 d-flex align-items-center gap-2">
                            <i class="bi bi-people-fill text-teal"></i>
                            <span>Parents &amp; Guardians</span>
                        </h5>
                        <?php if (empty($parents)): ?>
                            <p class="text-muted small mb-0 fst-italic">No linked parent contacts found.</p>
                        <?php else: ?>
                            <div class="list-group list-group-flush">
                                <?php foreach ($parents as $p): ?>
                                <div class="list-group-item px-0 py-2 border-bottom">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <div class="fw-semibold text-navy"><?= htmlspecialchars((string) $p['name'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <div class="small text-muted"><i class="bi bi-envelope me-1"></i><?= htmlspecialchars((string) $p['email'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <?php if (!empty($p['phone'])): ?>
                                                <div class="small text-muted"><i class="bi bi-telephone me-1"></i><?= htmlspecialchars((string) $p['phone'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <?php endif; ?>
                                        </div>
                                        <span class="badge bg-primary-subtle text-primary text-capitalize">
                                            <?= htmlspecialchars((string) ($p['relation'] ?? 'Guardian'), ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 2: EDUCATION BACKGROUND -->
        <div class="tab-pane fade" id="pane-education" role="tabpanel">
            <div class="caspa-card p-0 overflow-hidden">
                <div class="p-3 border-bottom d-flex justify-content-between align-items-center bg-white">
                    <h5 class="caspa-card-title mb-0 d-flex align-items-center gap-2">
                        <i class="bi bi-journal-bookmark text-teal"></i>
                        <span>Previous Education Background</span>
                    </h5>
                    <?php if ($isAdmin): ?>
                    <button type="button" class="btn btn-caspa-primary btn-sm" id="btnOpenAddEdu">
                        <i class="bi bi-plus-circle me-1"></i>Add Education Record
                    </button>
                    <?php endif; ?>
                </div>
                <?php if (empty($educationHistory)): ?>
                    <div class="p-5 text-center text-muted">
                        <i class="bi bi-mortarboard fs-2 d-block mb-2"></i>
                        No previous education history recorded yet.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table caspa-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Institution</th>
                                    <th>Previous Grade</th>
                                    <th>Academic Year</th>
                                    <th>Board</th>
                                    <th>Result Summary</th>
                                    <th>Leaving Date</th>
                                    <th>TC Number</th>
                                    <?php if ($isAdmin): ?>
                                    <th class="text-end">Action</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($educationHistory as $edu): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-navy"><?= htmlspecialchars((string) $edu['institution'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <?php if (!empty($edu['notes'])): ?>
                                            <div class="small text-muted"><?= htmlspecialchars((string) $edu['notes'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars((string) $edu['previous_grade'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="small"><?= !empty($edu['academic_year']) ? htmlspecialchars((string) $edu['academic_year'], ENT_QUOTES, 'UTF-8') : '—' ?></td>
                                    <td class="small"><?= !empty($edu['board']) ? htmlspecialchars((string) $edu['board'], ENT_QUOTES, 'UTF-8') : '—' ?></td>
                                    <td class="small"><?= !empty($edu['result_summary']) ? htmlspecialchars((string) $edu['result_summary'], ENT_QUOTES, 'UTF-8') : '—' ?></td>
                                    <td class="small font-monospace"><?= !empty($edu['leaving_date']) ? htmlspecialchars((string) $edu['leaving_date'], ENT_QUOTES, 'UTF-8') : '—' ?></td>
                                    <td class="small font-monospace"><?= !empty($edu['tc_number']) ? htmlspecialchars((string) $edu['tc_number'], ENT_QUOTES, 'UTF-8') : '—' ?></td>
                                    <?php if ($isAdmin): ?>
                                    <td class="text-end">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-secondary btn-edit-edu"
                                                data-edu='<?= htmlspecialchars(json_encode($edu, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'>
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

        <!-- TAB 3: ADMISSION / CLASS HISTORY -->
        <div class="tab-pane fade" id="pane-history" role="tabpanel">
            <div class="caspa-card p-0 overflow-hidden">
                <div class="p-3 border-bottom d-flex justify-content-between align-items-center bg-white">
                    <h5 class="caspa-card-title mb-0 d-flex align-items-center gap-2">
                        <i class="bi bi-clock-history text-teal"></i>
                        <span>Admission &amp; Class Movement History</span>
                    </h5>
                    <?php if ($isAdmin): ?>
                    <button type="button" class="btn btn-caspa-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addClassHistModal">
                        <i class="bi bi-plus-circle me-1"></i>Record Class Event
                    </button>
                    <?php endif; ?>
                </div>
                <?php if (empty($classHistory)): ?>
                    <div class="p-5 text-center text-muted">No class history entries recorded yet.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table caspa-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Effective On</th>
                                    <th>Event</th>
                                    <th>Class &amp; Section</th>
                                    <th>Academic Year</th>
                                    <th>Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $eventMap = [
                                    'admission'          => ['Admission', 'bg-success-subtle text-success border-success-subtle'],
                                    'promotion'          => ['Promotion', 'bg-primary-subtle text-primary border-primary-subtle'],
                                    'transfer_in_school' => ['Section / Class Transfer', 'bg-info-subtle text-info border-info-subtle'],
                                    'repeat'             => ['Repeat', 'bg-warning-subtle text-warning border-warning-subtle'],
                                ];
                                ?>
                                <?php foreach ($classHistory as $ch): ?>
                                <?php [$evLabel, $evBadge] = $eventMap[$ch['event']] ?? [ucfirst((string) $ch['event']), 'bg-secondary-subtle text-secondary']; ?>
                                <tr>
                                    <td class="font-monospace small"><?= htmlspecialchars((string) $ch['effective_on'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><span class="badge border <?= $evBadge ?>"><?= htmlspecialchars($evLabel, ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td>
                                        <?php if (!empty($ch['class_name'])): ?>
                                            <span class="badge badge-navy"><?= htmlspecialchars($ch['class_name'] . ' - ' . ($ch['class_section'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php else: ?>
                                            <span class="text-muted small">Unassigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small"><?= !empty($ch['academic_year']) ? htmlspecialchars((string) $ch['academic_year'], ENT_QUOTES, 'UTF-8') : '—' ?></td>
                                    <td class="small text-muted"><?= !empty($ch['notes']) ? htmlspecialchars((string) $ch['notes'], ENT_QUOTES, 'UTF-8') : '—' ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- TAB 4: ATTENDANCE -->
        <div class="tab-pane fade" id="pane-attendance" role="tabpanel">
            <div class="caspa-card mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                    <h5 class="caspa-card-title mb-0 d-flex align-items-center gap-2">
                        <i class="bi bi-calendar-check-fill text-teal"></i>
                        <span>Attendance Summary</span>
                    </h5>
                    <?php if ($attRate === null): ?>
                        <span class="badge bg-secondary-subtle text-secondary fs-6 px-3 py-2">No attendance recorded yet</span>
                    <?php else: ?>
                        <span class="badge <?= $attRate >= 85 ? 'bg-success' : ($attRate >= 75 ? 'bg-warning text-dark' : 'bg-danger') ?> fs-6 px-3 py-2">
                            <?= htmlspecialchars((string) $attRate, ENT_QUOTES, 'UTF-8') ?>% Attendance Rate
                        </span>
                    <?php endif; ?>
                </div>

                <?php if ($attRate !== null): ?>
                <div class="progress mb-4" style="height: 10px;">
                    <div
                        class="progress-bar <?= $attRate >= 85 ? 'bg-success' : ($attRate >= 75 ? 'bg-warning' : 'bg-danger') ?>"
                        role="progressbar"
                        style="width: <?= min(100, max(0, (float) $attRate)) ?>%;"
                        aria-valuenow="<?= (float) $attRate ?>"
                        aria-valuemin="0"
                        aria-valuemax="100"
                    ></div>
                </div>
                <?php endif; ?>

                <div class="row g-2 text-center">
                    <div class="col-6 col-md-3">
                        <div class="p-2 rounded bg-light border">
                            <div class="fs-4 fw-bold text-navy"><?= $totalDays ?></div>
                            <div class="small text-muted">Total Recorded</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 rounded bg-success-subtle border border-success-subtle">
                            <div class="fs-4 fw-bold text-success"><?= $presentDays ?></div>
                            <div class="small text-success">Present Days</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 rounded bg-danger-subtle border border-danger-subtle">
                            <div class="fs-4 fw-bold text-danger"><?= $absentDays ?></div>
                            <div class="small text-danger">Absent Days</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 rounded bg-warning-subtle border border-warning-subtle">
                            <div class="fs-4 fw-bold text-warning"><?= $lateDays + $excusedDays ?></div>
                            <div class="small text-warning">Late / Excused</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="caspa-card p-0 overflow-hidden">
                <div class="p-3 border-bottom d-flex justify-content-between align-items-center bg-white">
                    <h6 class="fw-bold mb-0 text-navy">Recent Attendance Sessions</h6>
                    <span class="small text-muted">Last 10 records</span>
                </div>
                <div class="table-responsive">
                    <table class="table caspa-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Date</th>
                                <th scope="col">Subject</th>
                                <th scope="col">Status</th>
                                <th scope="col">Recorded By</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recentAttendance)): ?>
                            <tr>
                                <td colspan="4" class="text-center py-4 text-muted">
                                    No attendance sessions recorded yet for this student.
                                </td>
                            </tr>
                            <?php else: ?>
                                <?php foreach ($recentAttendance as $rec): ?>
                                <?php
                                $attBadges = [
                                    'present' => 'bg-success-subtle text-success border-success-subtle',
                                    'absent'  => 'bg-danger-subtle text-danger border-danger-subtle',
                                    'late'    => 'bg-warning-subtle text-warning border-warning-subtle',
                                    'excused' => 'bg-info-subtle text-info border-info-subtle',
                                ];
                                $badgeClass = $attBadges[$rec['status']] ?? 'bg-secondary-subtle text-secondary';
                                ?>
                                <tr>
                                    <td class="font-monospace small"><?= htmlspecialchars((string) $rec['date'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <div class="fw-semibold text-navy small"><?= htmlspecialchars((string) $rec['subject_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="text-muted" style="font-size: 0.75rem;"><?= htmlspecialchars((string) $rec['subject_code'], ENT_QUOTES, 'UTF-8') ?></div>
                                    </td>
                                    <td>
                                        <span class="badge border <?= $badgeClass ?> text-capitalize px-2 py-1">
                                            <?= htmlspecialchars((string) $rec['status'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>
                                    <td class="small text-muted"><?= htmlspecialchars((string) $rec['recorded_by_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 5: ACADEMIC PERFORMANCE -->
        <div class="tab-pane fade" id="pane-performance" role="tabpanel">
            <div class="caspa-card mb-4">
                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2">
                    <div>
                        <h5 class="caspa-card-title mb-1 d-flex align-items-center gap-2">
                            <i class="bi bi-bar-chart-line-fill text-teal"></i>
                            <span>Academic Performance (Graded Assessments)</span>
                        </h5>
                        <p class="small text-muted mb-0">Calculated directly from recorded assignment grades.</p>
                    </div>
                    <?php if ((int) $perf['graded_count'] === 0): ?>
                        <span class="badge bg-secondary-subtle text-secondary fs-6 px-3 py-2">No marks recorded yet</span>
                    <?php else: ?>
                        <div class="text-sm-end">
                            <span class="badge bg-primary fs-6 px-3 py-2">
                                Average: <?= htmlspecialchars((string) $perf['average_pct'], ENT_QUOTES, 'UTF-8') ?>%
                            </span>
                            <div class="small text-muted mt-1">
                                Across <?= (int) $perf['graded_count'] ?> graded submission(s)
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="caspa-card p-0 overflow-hidden">
                <?php if (empty($perf['items'])): ?>
                    <div class="p-5 text-center text-muted">
                        <i class="bi bi-clipboard-data fs-2 d-block mb-2"></i>
                        No marks recorded yet
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table caspa-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Assignment</th>
                                    <th>Subject</th>
                                    <th>Score</th>
                                    <th>Percentage</th>
                                    <th>Feedback</th>
                                    <th>Graded At</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($perf['items'] as $g): ?>
                                <tr>
                                    <td class="fw-semibold text-navy"><?= htmlspecialchars((string) $g['assignment_title'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="small">
                                        <div><?= htmlspecialchars((string) $g['subject_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="text-muted font-monospace" style="font-size: 0.72rem;"><?= htmlspecialchars((string) $g['subject_code'], ENT_QUOTES, 'UTF-8') ?></div>
                                    </td>
                                    <td class="font-monospace fw-semibold">
                                        <?= htmlspecialchars((string) $g['marks'], ENT_QUOTES, 'UTF-8') ?> / <?= htmlspecialchars((string) $g['max_marks'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>
                                    <td>
                                        <?php if ($g['percentage'] !== null): ?>
                                            <span class="badge bg-light text-navy border"><?= htmlspecialchars((string) $g['percentage'], ENT_QUOTES, 'UTF-8') ?>%</span>
                                        <?php else: ?>
                                            <span class="text-muted small">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small text-muted"><?= !empty($g['feedback']) ? htmlspecialchars((string) $g['feedback'], ENT_QUOTES, 'UTF-8') : '—' ?></td>
                                    <td class="small font-monospace text-muted"><?= htmlspecialchars(substr((string) $g['graded_at'], 0, 10), ENT_QUOTES, 'UTF-8') ?></td>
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
    <!-- Modal: Edit Admission & Student Details -->
    <div class="modal fade" id="editAdmissionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header" style="background-color: var(--color-navy);">
                    <h5 class="modal-title text-white"><i class="bi bi-pencil-square me-2"></i>Edit Admission Details</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="editAdmissionForm">
                    <div class="modal-body p-4">
                        <div id="admModalAlert" class="alert alert-danger d-none small py-2"></div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="editClassId" class="caspa-form-label">Current Class <span class="text-danger">*</span></label>
                                <select id="editClassId" class="form-select caspa-input" required>
                                    <?php foreach ($allClasses as $cls): ?>
                                    <option value="<?= (int) $cls['id'] ?>" <?= (int) $cls['id'] === (int) $student['class_id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($cls['name'] . ' - ' . $cls['section'] . ' (' . $cls['academic_year'] . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="editStatus" class="caspa-form-label">Status <span class="text-danger">*</span></label>
                                <select id="editStatus" class="form-select caspa-input" required>
                                    <?php foreach (['active', 'transferred', 'graduated', 'withdrawn'] as $stOpt): ?>
                                    <option value="<?= $stOpt ?>" <?= $studentStatus === $stOpt ? 'selected' : '' ?>><?= ucfirst($stOpt) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="editAdmDate" class="caspa-form-label">Admission Date</label>
                                <input type="date" id="editAdmDate" class="form-control caspa-input" value="<?= htmlspecialchars((string) ($student['admission_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-md-4">
                                <label for="editAdmType" class="caspa-form-label">Admission Type</label>
                                <select id="editAdmType" class="form-select caspa-input">
                                    <option value="new" <?= ($student['admission_type'] ?? 'new') === 'new' ? 'selected' : '' ?>>New</option>
                                    <option value="transfer" <?= ($student['admission_type'] ?? '') === 'transfer' ? 'selected' : '' ?>>Transfer</option>
                                    <option value="readmission" <?= ($student['admission_type'] ?? '') === 'readmission' ? 'selected' : '' ?>>Readmission</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="editDob" class="caspa-form-label">Date of Birth</label>
                                <input type="date" id="editDob" class="form-control caspa-input" value="<?= htmlspecialchars((string) ($student['date_of_birth'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-md-6">
                                <label for="editGender" class="caspa-form-label">Gender</label>
                                <select id="editGender" class="form-select caspa-input">
                                    <option value="">Not specified</option>
                                    <?php foreach (['male', 'female', 'other'] as $gOpt): ?>
                                    <option value="<?= $gOpt ?>" <?= ($student['gender'] ?? '') === $gOpt ? 'selected' : '' ?>><?= ucfirst($gOpt) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="editPhone" class="caspa-form-label">Phone</label>
                                <input type="text" id="editPhone" class="form-control caspa-input" value="<?= htmlspecialchars((string) ($student['phone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" maxlength="30">
                            </div>
                            <div class="col-12">
                                <label for="editAddress" class="caspa-form-label">Address</label>
                                <textarea id="editAddress" class="form-control caspa-input" rows="2"><?= htmlspecialchars((string) ($student['address'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-caspa-primary" id="btnSaveAdmission">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal: Add / Edit Education Background -->
    <div class="modal fade" id="eduModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header" style="background-color: var(--color-navy);">
                    <h5 class="modal-title text-white" id="eduModalTitle">Add Education Background</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="eduForm">
                    <input type="hidden" id="eduId" value="">
                    <div class="modal-body p-4">
                        <div id="eduModalAlert" class="alert alert-danger d-none small py-2"></div>
                        <div class="row g-3">
                            <div class="col-md-7">
                                <label for="eduInst" class="caspa-form-label">Previous Institution <span class="text-danger">*</span></label>
                                <input type="text" id="eduInst" class="form-control caspa-input" required maxlength="180">
                            </div>
                            <div class="col-md-5">
                                <label for="eduGrade" class="caspa-form-label">Previous Grade <span class="text-danger">*</span></label>
                                <input type="text" id="eduGrade" class="form-control caspa-input" placeholder="e.g. Grade 7" required maxlength="60">
                            </div>
                            <div class="col-md-4">
                                <label for="eduAy" class="caspa-form-label">Academic Year</label>
                                <input type="text" id="eduAy" class="form-control caspa-input" placeholder="e.g. 2024-2025" maxlength="20">
                            </div>
                            <div class="col-md-4">
                                <label for="eduBoard" class="caspa-form-label">Board / Curriculum</label>
                                <input type="text" id="eduBoard" class="form-control caspa-input" placeholder="e.g. CBSE / ICSE" maxlength="80">
                            </div>
                            <div class="col-md-4">
                                <label for="eduResult" class="caspa-form-label">Result Summary</label>
                                <input type="text" id="eduResult" class="form-control caspa-input" placeholder="e.g. 88% Pass" maxlength="150">
                            </div>
                            <div class="col-md-6">
                                <label for="eduLeavingDate" class="caspa-form-label">Leaving Date</label>
                                <input type="date" id="eduLeavingDate" class="form-control caspa-input">
                            </div>
                            <div class="col-md-6">
                                <label for="eduTc" class="caspa-form-label">TC Number</label>
                                <input type="text" id="eduTc" class="form-control caspa-input" maxlength="60">
                            </div>
                            <div class="col-12">
                                <label for="eduNotes" class="caspa-form-label">Notes</label>
                                <textarea id="eduNotes" class="form-control caspa-input" rows="2"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-caspa-primary" id="btnSaveEdu">Save Record</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal: Add Class History Event -->
    <div class="modal fade" id="addClassHistModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header" style="background-color: var(--color-navy);">
                    <h5 class="modal-title text-white"><i class="bi bi-clock-history me-2"></i>Record Class Movement</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="addClassHistForm">
                    <div class="modal-body p-4">
                        <div id="chModalAlert" class="alert alert-danger d-none small py-2"></div>
                        <div class="mb-3">
                            <label for="chEvent" class="caspa-form-label">Event Type <span class="text-danger">*</span></label>
                            <select id="chEvent" class="form-select caspa-input" required>
                                <option value="promotion">Promotion</option>
                                <option value="transfer_in_school">Transfer within School</option>
                                <option value="repeat">Repeat</option>
                                <option value="admission">Admission</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="chClassId" class="caspa-form-label">Target Class <span class="text-danger">*</span></label>
                            <select id="chClassId" class="form-select caspa-input" required>
                                <?php foreach ($allClasses as $cls): ?>
                                <option value="<?= (int) $cls['id'] ?>"><?= htmlspecialchars($cls['name'] . ' - ' . $cls['section'] . ' (' . $cls['academic_year'] . ')', ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="chAyId" class="caspa-form-label">Academic Year</label>
                            <select id="chAyId" class="form-select caspa-input">
                                <option value="">Infer from selected class</option>
                                <?php foreach ($allYears as $yr): ?>
                                <option value="<?= (int) $yr['id'] ?>"><?= htmlspecialchars((string) $yr['label'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="chEffectiveOn" class="caspa-form-label">Effective Date <span class="text-danger">*</span></label>
                            <input type="date" id="chEffectiveOn" class="form-control caspa-input" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="chNotes" class="caspa-form-label">Notes</label>
                            <textarea id="chNotes" class="form-control caspa-input" rows="2"></textarea>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="chUpdateCurrent" checked>
                            <label class="form-check-label small" for="chUpdateCurrent">Update student's current enrolled class to this class</label>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-caspa-primary" id="btnSaveClassHist">Record Event</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>
<?php endif; ?>

<?php if ($student && $isAllowed && $isAdmin): ?>
<?php
$sidJs = (int) $student['id'];
$inlineJs = <<<JS
$(function () {
    'use strict';
    const studentId = {$sidJs};

    // Remember active tab across reload
    const savedTab = sessionStorage.getItem('student_tab_' + studentId);
    if (savedTab) {
        const el = document.getElementById(savedTab);
        if (el) new bootstrap.Tab(el).show();
    }
    $('#studentProfileTabs button[data-bs-toggle="tab"]').on('shown.bs.tab', function (e) {
        sessionStorage.setItem('student_tab_' + studentId, e.target.id);
    });

    // Save admission details
    $('#editAdmissionForm').on('submit', function (e) {
        e.preventDefault();
        const \$alert = $('#admModalAlert').addClass('d-none').text('');
        const \$btn = $('#btnSaveAdmission').prop('disabled', true);

        api.post('/api/student.php', {
            action: 'update_admission',
            student_id: studentId,
            class_id: $('#editClassId').val(),
            status: $('#editStatus').val(),
            admission_date: $('#editAdmDate').val(),
            admission_type: $('#editAdmType').val(),
            date_of_birth: $('#editDob').val(),
            gender: $('#editGender').val(),
            phone: $('#editPhone').val().trim(),
            address: $('#editAddress').val().trim()
        })
        .then(() => {
            ui.showToast('Admission details updated.', 'success');
            window.location.reload();
        })
        .catch(err => {
            \$alert.removeClass('d-none').text(err.message);
            \$btn.prop('disabled', false);
        });
    });

    // Open Add Education modal
    const eduModal = new bootstrap.Modal(document.getElementById('eduModal'));
    $('#btnOpenAddEdu').on('click', function () {
        $('#eduModalTitle').text('Add Education Background');
        $('#eduId').val('');
        $('#eduForm')[0].reset();
        $('#eduModalAlert').addClass('d-none');
        eduModal.show();
    });

    // Open Edit Education modal
    $(document).on('click', '.btn-edit-edu', function () {
        const edu = $(this).data('edu');
        $('#eduModalTitle').text('Edit Education Background');
        $('#eduId').val(edu.id || '');
        $('#eduInst').val(edu.institution || '');
        $('#eduGrade').val(edu.previous_grade || '');
        $('#eduAy').val(edu.academic_year || '');
        $('#eduBoard').val(edu.board || '');
        $('#eduResult').val(edu.result_summary || '');
        $('#eduLeavingDate').val(edu.leaving_date || '');
        $('#eduTc').val(edu.tc_number || '');
        $('#eduNotes').val(edu.notes || '');
        $('#eduModalAlert').addClass('d-none');
        eduModal.show();
    });

    // Save Education record
    $('#eduForm').on('submit', function (e) {
        e.preventDefault();
        const \$alert = $('#eduModalAlert').addClass('d-none').text('');
        const \$btn = $('#btnSaveEdu').prop('disabled', true);
        const eduId = $('#eduId').val();

        api.post('/api/student.php', {
            action: eduId ? 'update_education' : 'add_education',
            student_id: studentId,
            education_id: eduId,
            institution: $('#eduInst').val().trim(),
            previous_grade: $('#eduGrade').val().trim(),
            academic_year: $('#eduAy').val().trim(),
            board: $('#eduBoard').val().trim(),
            result_summary: $('#eduResult').val().trim(),
            leaving_date: $('#eduLeavingDate').val(),
            tc_number: $('#eduTc').val().trim(),
            notes: $('#eduNotes').val().trim()
        })
        .then(() => {
            ui.showToast('Education history saved.', 'success');
            sessionStorage.setItem('student_tab_' + studentId, 'tab-education');
            window.location.reload();
        })
        .catch(err => {
            \$alert.removeClass('d-none').text(err.message);
            \$btn.prop('disabled', false);
        });
    });

    // Add Class History event
    $('#addClassHistForm').on('submit', function (e) {
        e.preventDefault();
        const \$alert = $('#chModalAlert').addClass('d-none').text('');
        const \$btn = $('#btnSaveClassHist').prop('disabled', true);

        api.post('/api/student.php', {
            action: 'add_class_history',
            student_id: studentId,
            event: $('#chEvent').val(),
            class_id: $('#chClassId').val(),
            academic_year_id: $('#chAyId').val(),
            effective_on: $('#chEffectiveOn').val(),
            notes: $('#chNotes').val().trim(),
            update_current_class: $('#chUpdateCurrent').is(':checked') ? '1' : '0'
        })
        .then(() => {
            ui.showToast('Class history event recorded.', 'success');
            sessionStorage.setItem('student_tab_' + studentId, 'tab-history');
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
