<?php
/**
 * CASPA School OS – pages/student/profile.php
 *
 * Student's own profile page.
 * Resolves the student record from the session – no ?id= parameter needed.
 * Students can only see their own profile; this page enforces that at the DB query level
 * by filtering WHERE s.user_id = :uid (the logged-in user's id).
 *
 * No new tables required. Uses: students, users, classes, academic_years,
 * parent_student, parents, attendance.
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_role('student');

$user = current_user();
$pdo  = db();

// Fetch the student row that belongs to this logged-in user
$sql = "
    SELECT s.id, s.user_id, s.class_id, s.admission_number, s.date_of_birth, s.gender, s.address, s.created_at,
           u.name, u.email, u.is_active,
           c.name  AS class_name,  c.section AS class_section,
           ay.label AS academic_year,
           ct.name AS class_teacher_name
    FROM students s
    JOIN users u  ON u.id  = s.user_id
    LEFT JOIN classes c      ON c.id  = s.class_id
    LEFT JOIN academic_years ay ON ay.id = c.academic_year_id
    LEFT JOIN users ct       ON ct.id = c.class_teacher_id
    WHERE s.user_id = :uid
    LIMIT 1
";
$st = $pdo->prepare($sql);
$st->execute([':uid' => (int) $user['id']]);
$student = $st->fetch();

$pageTitle  = 'My Profile';
$pageRole   = 'student';
$activeMenu = 'My Profile';

$breadcrumbs = [
    ['label' => 'Home',       'href' => APP_URL . '/pages/student/dashboard.php'],
    ['label' => 'Student',    'href' => APP_URL . '/pages/student/dashboard.php'],
    ['label' => 'My Profile', 'href' => ''],
];

require_once ROOT . '/includes/layout_header.php';
?>

<?php if (!$student): ?>
<div class="caspa-card text-center py-5">
    <div class="fs-1 text-muted mb-2"><i class="bi bi-person-exclamation"></i></div>
    <h3 class="text-navy fw-bold">Profile Not Found</h3>
    <p class="text-muted">Your account is not yet linked to a student record. Please contact the school office.</p>
    <a href="<?= APP_URL ?>/pages/student/dashboard.php" class="btn btn-caspa-primary mt-2">
        <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
    </a>
</div>
<?php else: ?>
<?php
    // Parents / Guardians
    $pSt = $pdo->prepare("
        SELECT p.id, p.phone, p.occupation, u.name, u.email, ps.relation
        FROM parent_student ps
        JOIN parents p ON p.id = ps.parent_id
        JOIN users u   ON u.id = p.user_id
        WHERE ps.student_id = :id
        ORDER BY u.name ASC
    ");
    $pSt->execute([':id' => $student['id']]);
    $parents = $pSt->fetchAll();

    // Attendance summary (authoritative student_attendance helper)
    require_once ROOT . '/includes/attendance_helper.php';
    $attSum      = att_student_summary($pdo, (int) $student['id']);
    $totalDays   = $attSum['marked'];
    $presentDays = $attSum['present'];
    $absentDays  = $attSum['absent'];
    $lateDays    = 0;
    $excusedDays = $attSum['leave'];
    $attRate     = $attSum['rate']; // null when no data

    // Recent attendance records (last 10 sessions)
    $recentAttendance = att_student_recent($pdo, (int) $student['id'], 10);

    // Initials for avatar
    $parts    = explode(' ', trim($student['name']));
    $initials = count($parts) > 1
        ? strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1))
        : strtoupper(substr($parts[0], 0, 2));
?>

<!-- Profile Banner -->
<div class="caspa-card mb-4 p-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold shadow-sm flex-shrink-0"
                 style="width:68px;height:68px;font-size:1.5rem;background:linear-gradient(135deg,var(--color-navy) 0%,var(--color-teal) 100%);">
                <?= htmlspecialchars($initials, ENT_QUOTES) ?>
            </div>
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h2 class="text-navy fw-bold mb-0"><?= htmlspecialchars($student['name'], ENT_QUOTES) ?></h2>
                    <span class="badge badge-navy">
                        <?= htmlspecialchars($student['class_name'] . ' – ' . $student['class_section'], ENT_QUOTES) ?>
                    </span>
                    <span class="badge bg-light text-secondary border font-monospace">
                        <?= htmlspecialchars($student['admission_number'], ENT_QUOTES) ?>
                    </span>
                </div>
                <div class="text-muted small mt-1">
                    <i class="bi bi-envelope me-1"></i><?= htmlspecialchars($student['email'], ENT_QUOTES) ?>
                    <?php if (!empty($student['academic_year'])): ?>
                        &bull; <i class="bi bi-calendar3 me-1"></i><?= htmlspecialchars($student['academic_year'], ENT_QUOTES) ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <a href="<?= APP_URL ?>/pages/student/dashboard.php" class="btn btn-outline-secondary btn-sm flex-shrink-0">
            <i class="bi bi-arrow-left me-1"></i>Dashboard
        </a>
    </div>
</div>

<div class="row g-4">
    <!-- Left column -->
    <div class="col-12 col-lg-5">
        <!-- Personal Information -->
        <div class="caspa-card mb-4">
            <h5 class="caspa-card-title mb-3 d-flex align-items-center gap-2">
                <i class="bi bi-person-lines-fill text-teal"></i>
                <span>Personal Information</span>
            </h5>
            <dl class="row mb-0 small">
                <dt class="col-5 text-muted">Admission No.</dt>
                <dd class="col-7 font-monospace fw-semibold"><?= htmlspecialchars($student['admission_number'], ENT_QUOTES) ?></dd>

                <dt class="col-5 text-muted">Class &amp; Section</dt>
                <dd class="col-7"><?= htmlspecialchars($student['class_name'] . ' – ' . $student['class_section'], ENT_QUOTES) ?></dd>

                <dt class="col-5 text-muted">Class Teacher</dt>
                <dd class="col-7"><?= htmlspecialchars($student['class_teacher_name'] ?? 'Not assigned', ENT_QUOTES) ?></dd>

                <dt class="col-5 text-muted">Gender</dt>
                <dd class="col-7 text-capitalize"><?= htmlspecialchars($student['gender'] ?? 'Not specified', ENT_QUOTES) ?></dd>

                <dt class="col-5 text-muted">Date of Birth</dt>
                <dd class="col-7"><?= !empty($student['date_of_birth']) ? htmlspecialchars($student['date_of_birth'], ENT_QUOTES) : '–' ?></dd>

                <dt class="col-5 text-muted">Address</dt>
                <dd class="col-7"><?= !empty($student['address']) ? nl2br(htmlspecialchars($student['address'], ENT_QUOTES)) : '–' ?></dd>

                <dt class="col-5 text-muted">Account</dt>
                <dd class="col-7">
                    <?php if ($student['is_active']): ?>
                        <span class="badge bg-success-subtle text-success"><i class="bi bi-check-circle me-1"></i>Active</span>
                    <?php else: ?>
                        <span class="badge bg-danger-subtle text-danger">Inactive</span>
                    <?php endif; ?>
                </dd>
            </dl>
        </div>

        <!-- Parents / Guardians -->
        <div class="caspa-card">
            <h5 class="caspa-card-title mb-3 d-flex align-items-center gap-2">
                <i class="bi bi-people-fill text-teal"></i>
                <span>Parents &amp; Guardians</span>
            </h5>
            <?php if (empty($parents)): ?>
                <p class="text-muted small mb-0 fst-italic">No parent contacts are linked to your account.</p>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($parents as $p): ?>
                    <div class="list-group-item px-0 py-2 border-bottom">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="fw-semibold text-navy"><?= htmlspecialchars($p['name'], ENT_QUOTES) ?></div>
                                <div class="small text-muted"><i class="bi bi-envelope me-1"></i><?= htmlspecialchars($p['email'], ENT_QUOTES) ?></div>
                                <?php if (!empty($p['phone'])): ?>
                                    <div class="small text-muted"><i class="bi bi-telephone me-1"></i><?= htmlspecialchars($p['phone'], ENT_QUOTES) ?></div>
                                <?php endif; ?>
                            </div>
                            <span class="badge bg-primary-subtle text-primary text-capitalize flex-shrink-0">
                                <?= htmlspecialchars($p['relation'] ?? 'Guardian', ENT_QUOTES) ?>
                            </span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right column -->
    <div class="col-12 col-lg-7">
        <!-- Attendance Summary -->
        <div class="caspa-card mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="caspa-card-title mb-0 d-flex align-items-center gap-2">
                    <i class="bi bi-calendar-check-fill text-teal"></i>
                    <span>Attendance Summary</span>
                </h5>
                <span class="badge <?= $attRate >= 85 ? 'bg-success' : ($attRate >= 75 ? 'bg-warning text-dark' : 'bg-danger') ?> px-3 py-2">
                    <?= $attRate ?>%
                </span>
            </div>
            <div class="progress mb-4" style="height:10px;">
                <div class="progress-bar <?= $attRate >= 85 ? 'bg-success' : ($attRate >= 75 ? 'bg-warning' : 'bg-danger') ?>"
                     role="progressbar"
                     style="width:<?= min(100, max(0, $attRate)) ?>%;"
                     aria-valuenow="<?= $attRate ?>" aria-valuemin="0" aria-valuemax="100"></div>
            </div>
            <div class="row g-2 text-center">
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded bg-light border">
                        <div class="fs-4 fw-bold text-navy"><?= $totalDays ?></div>
                        <div class="small text-muted">Total</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded bg-success-subtle border border-success-subtle">
                        <div class="fs-4 fw-bold text-success"><?= $presentDays ?></div>
                        <div class="small text-success">Present</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded bg-danger-subtle border border-danger-subtle">
                        <div class="fs-4 fw-bold text-danger"><?= $absentDays ?></div>
                        <div class="small text-danger">Absent</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded bg-warning-subtle border border-warning-subtle">
                        <div class="fs-4 fw-bold text-warning"><?= $lateDays + $excusedDays ?></div>
                        <div class="small text-warning">Late/Excused</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Attendance -->
        <div class="caspa-card p-0 overflow-hidden">
            <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0 text-navy">Recent Attendance</h6>
                <a href="<?= APP_URL ?>/pages/student/attendance.php" class="btn btn-sm btn-outline-secondary">
                    Full history
                </a>
            </div>
            <div class="table-responsive">
                <table class="table caspa-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Subject</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentAttendance)): ?>
                        <tr>
                            <td colspan="3" class="text-center py-4 text-muted">No attendance records yet.</td>
                        </tr>
                        <?php else: ?>
                            <?php
                            $badgeMap = [
                                'present' => 'bg-success-subtle text-success border-success-subtle',
                                'absent'  => 'bg-danger-subtle text-danger border-danger-subtle',
                                'late'    => 'bg-warning-subtle text-warning border-warning-subtle',
                                'excused' => 'bg-info-subtle text-info border-info-subtle',
                            ];
                            foreach ($recentAttendance as $rec):
                                $bc = $badgeMap[$rec['status']] ?? 'bg-secondary-subtle text-secondary';
                            ?>
                            <tr>
                                <td class="font-monospace small"><?= htmlspecialchars($rec['date'], ENT_QUOTES) ?></td>
                                <td>
                                    <div class="fw-semibold text-navy small"><?= htmlspecialchars($rec['subject_name'], ENT_QUOTES) ?></div>
                                    <div class="text-muted" style="font-size:.75rem;"><?= htmlspecialchars($rec['subject_code'], ENT_QUOTES) ?></div>
                                </td>
                                <td>
                                    <span class="badge border <?= $bc ?> text-capitalize px-2 py-1">
                                        <?= htmlspecialchars($rec['status'], ENT_QUOTES) ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>