<?php
/**
 * CASPA School OS – pages/student/subjects.php
 *
 * Student Subjects page.
 * Shows every subject taught in the student's current class,
 * with the assigned teacher's name.
 * Uses: students, classes, class_subjects, subjects, users
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_role('student');

$user = current_user();
$pdo  = db();

// ── Fetch class context ─────────────────────────────────────
$stClass = $pdo->prepare("
    SELECT s.id AS student_id, s.class_id,
           c.name AS class_name, c.section,
           ay.label AS ay_label
    FROM   students s
    JOIN   classes c        ON c.id  = s.class_id
    JOIN   academic_years ay ON ay.id = c.academic_year_id
    WHERE  s.user_id = :uid
    LIMIT  1
");
$stClass->execute([':uid' => (int) $user['id']]);
$classInfo = $stClass->fetch();

// ── Fetch subjects for this class ───────────────────────────
$subjects = [];
if ($classInfo) {
    $stSub = $pdo->prepare("
        SELECT
            sub.id,
            sub.name          AS subject_name,
            sub.code          AS subject_code,
            t.name            AS teacher_name,
            t.email           AS teacher_email,
            cs.id             AS class_subject_id
        FROM   class_subjects cs
        JOIN   subjects sub ON sub.id = cs.subject_id
        LEFT JOIN users t   ON t.id   = cs.teacher_id
        WHERE  cs.class_id = :cid
        ORDER  BY sub.name ASC
    ");
    $stSub->execute([':cid' => (int) $classInfo['class_id']]);
    $subjects = $stSub->fetchAll();
}

$pageTitle  = 'Subjects';
$pageRole   = 'student';
$activeMenu = 'Subjects';

$breadcrumbs = [
    ['label' => 'Home',     'href' => APP_URL . '/pages/student/dashboard.php'],
    ['label' => 'Subjects', 'href' => ''],
];

// Subject icon palette (rotates by index)
$iconPalette = [
    ['icon' => 'bi-calculator',        'bg' => 'var(--color-teal-soft)',    'color' => 'var(--color-teal)'],
    ['icon' => 'bi-book-half',         'bg' => 'var(--color-purple-soft)',  'color' => 'var(--color-purple)'],
    ['icon' => 'bi-globe2',            'bg' => 'var(--color-success-soft)', 'color' => 'var(--color-success)'],
    ['icon' => 'bi-flask',             'bg' => 'var(--color-warning-soft)', 'color' => 'var(--color-warning)'],
    ['icon' => 'bi-music-note-beamed', 'bg' => 'var(--color-blue-soft)',    'color' => 'var(--color-blue)'],
    ['icon' => 'bi-palette',           'bg' => 'var(--color-danger-soft)',  'color' => 'var(--color-danger)'],
    ['icon' => 'bi-cpu',               'bg' => 'var(--color-navy-soft)',    'color' => 'var(--color-navy)'],
    ['icon' => 'bi-graph-up',          'bg' => 'var(--color-teal-soft)',    'color' => 'var(--color-teal)'],
];

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 mb-4">
    <div>
        <h1 class="mb-1">My Subjects</h1>
        <p class="caspa-breadcrumb mb-0">
            <?php if ($classInfo): ?>
                <?= htmlspecialchars($classInfo['class_name'] . ' · Section ' . $classInfo['section'] . ' · ' . $classInfo['ay_label'], ENT_QUOTES) ?>
            <?php else: ?>
                Your enrolled subjects this academic year
            <?php endif; ?>
        </p>
    </div>
    <?php if (!empty($subjects)): ?>
    <span class="badge bg-light text-navy border fw-semibold px-3 py-2 fs-6">
        <?= count($subjects) ?> subject<?= count($subjects) !== 1 ? 's' : '' ?>
    </span>
    <?php endif; ?>
</div>

<?php if (!$classInfo): ?>
<!-- No class assigned -->
<div class="caspa-card text-center py-5">
    <div class="fs-1 text-muted mb-2"><i class="bi bi-journal-x"></i></div>
    <h3 class="text-navy fw-bold">No Class Assigned</h3>
    <p class="text-muted mb-0">Your account has not been placed in a class yet. Please contact the school office.</p>
</div>

<?php elseif (empty($subjects)): ?>
<!-- Class exists but no subjects configured -->
<div class="caspa-card text-center py-5">
    <div class="fs-1 text-muted mb-2"><i class="bi bi-book"></i></div>
    <h3 class="text-navy fw-bold">No Subjects Yet</h3>
    <p class="text-muted mb-0">Your class does not have any subjects configured yet. Check back soon.</p>
</div>

<?php else: ?>
<!-- Subjects grid -->
<div class="row g-3">
    <?php foreach ($subjects as $i => $sub):
        $palette = $iconPalette[$i % count($iconPalette)];
        $initials = strtoupper(substr(preg_replace('/[^A-Z]/i', '', $sub['subject_name']), 0, 2));
    ?>
    <div class="col-12 col-sm-6 col-lg-4 col-xl-3">
        <div class="caspa-subject-card h-100">
            <div class="d-flex align-items-start gap-3 mb-3">
                <div class="caspa-subject-icon"
                     style="background:<?= $palette['bg'] ?>;color:<?= $palette['color'] ?>;">
                    <i class="bi <?= $palette['icon'] ?>"></i>
                </div>
                <div class="flex-grow-1 min-w-0">
                    <div class="fw-bold text-navy lh-sm" style="font-size:14.5px;">
                        <?= htmlspecialchars($sub['subject_name'], ENT_QUOTES) ?>
                    </div>
                    <?php if (!empty($sub['subject_code'])): ?>
                    <div class="font-monospace text-muted mt-1" style="font-size:11px;">
                        <?= htmlspecialchars($sub['subject_code'], ENT_QUOTES) ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="pt-2 border-top">
                <?php if (!empty($sub['teacher_name'])): ?>
                <div class="d-flex align-items-center gap-2 small text-muted">
                    <div class="rounded-circle bg-light border d-flex align-items-center justify-content-center flex-shrink-0"
                         style="width:26px;height:26px;font-size:10px;font-weight:700;color:var(--color-navy);">
                        <?= strtoupper(substr($sub['teacher_name'], 0, 1)) ?>
                    </div>
                    <div>
                        <div class="fw-medium text-navy" style="font-size:12.5px;">
                            <?= htmlspecialchars($sub['teacher_name'], ENT_QUOTES) ?>
                        </div>
                        <div style="font-size:11px;">Subject Teacher</div>
                    </div>
                </div>
                <?php else: ?>
                <div class="small text-muted fst-italic">
                    <i class="bi bi-person-dash me-1"></i>Teacher not assigned
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Quick links below grid -->
<div class="mt-4 d-flex flex-wrap gap-2">
    <a href="<?= APP_URL ?>/pages/student/attendance.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-calendar-check me-1"></i>View Attendance
    </a>
    <a href="<?= APP_URL ?>/pages/student/assignments.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-journal-text me-1"></i>View Assignments
    </a>
    <a href="<?= APP_URL ?>/pages/student/results.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-bar-chart-line me-1"></i>View Results
    </a>
</div>
<?php endif; ?>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>