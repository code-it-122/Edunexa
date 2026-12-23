<?php
/**
 * CASPA School OS – pages/student/library.php
 *
 * Student Library & Digital Learning Resources:
 * Integrates syllabus units, approved lesson plan study materials, and subject textbooks
 * based on the student's enrolled class.
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_login();
require_role('student');

$user = current_user();
$pdo  = db();
$uid  = (int) $user['id'];

// Resolve student and class
$stStudent = $pdo->prepare("
    SELECT s.id AS student_id, s.class_id, c.name AS class_name, c.section, ay.label AS ay_label
    FROM   students s
    JOIN   classes c ON c.id = s.class_id
    JOIN   academic_years ay ON ay.id = c.academic_year_id
    WHERE  s.user_id = :uid
    LIMIT  1
");
$stStudent->execute([':uid' => $uid]);
$student = $stStudent->fetch();

$classId = (int) ($student['class_id'] ?? 0);

// Fetch subjects for this class
$stSubjects = $pdo->prepare("
    SELECT cs.id AS class_subject_id, s.id AS subject_id, s.name AS subject_name, s.code AS subject_code,
           u.name AS teacher_name
    FROM   class_subjects cs
    JOIN   subjects s ON s.id = cs.subject_id
    LEFT JOIN users u ON u.id = cs.teacher_id
    WHERE  cs.class_id = :cid
    ORDER  BY s.name ASC
");
$stSubjects->execute([':cid' => $classId]);
$subjects = $stSubjects->fetchAll();

// Fetch syllabus units
$stSyllabus = $pdo->prepare("
    SELECT syl.id, syl.class_subject_id, syl.unit_number, syl.title, syl.description,
           s.name AS subject_name
    FROM   syllabus syl
    JOIN   class_subjects cs ON cs.id = syl.class_subject_id
    JOIN   subjects s ON s.id = cs.subject_id
    WHERE  cs.class_id = :cid
    ORDER  BY s.name ASC, syl.unit_number ASC
");
$stSyllabus->execute([':cid' => $classId]);
$syllabusUnits = $stSyllabus->fetchAll();

// Fetch approved lesson plan resources
$stLp = $pdo->prepare("
    SELECT lp.id, lp.class_subject_id, lp.title, lp.planned_date, lp.objectives, lp.content, lp.materials,
           s.name AS subject_name
    FROM   lesson_plans lp
    JOIN   class_subjects cs ON cs.id = lp.class_subject_id
    JOIN   subjects s ON s.id = cs.subject_id
    WHERE  cs.class_id = :cid AND lp.status = 'approved'
    ORDER  BY lp.planned_date DESC
");
$stLp->execute([':cid' => $classId]);
$lessonPlans = $stLp->fetchAll();

// Group syllabus by subject
$syllabusBySubject = [];
foreach ($syllabusUnits as $unit) {
    $syllabusBySubject[$unit['subject_name']][] = $unit;
}

// Group lesson materials by subject
$materialsBySubject = [];
foreach ($lessonPlans as $lp) {
    $materialsBySubject[$lp['subject_name']][] = $lp;
}

$pageTitle  = 'Library';
$pageRole   = 'student';
$activeMenu = 'Library';

$breadcrumbs = [
    ['label' => 'Home',    'href' => APP_URL . '/pages/student/dashboard.php'],
    ['label' => 'Library', 'href' => ''],
];

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="mb-1">Digital Library &amp; Resources</h1>
        <p class="caspa-breadcrumb mb-0">
            Curriculum syllabus units, textbooks, and teacher-shared study guides for
            <span class="fw-semibold text-navy"><?= htmlspecialchars(($student['class_name'] ?? '') . ' - ' . ($student['section'] ?? ''), ENT_QUOTES) ?></span>
        </p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-light text-navy border px-3 py-2 fs-6">
            <i class="bi bi-book me-1 text-teal"></i><?= count($subjects) ?> Subjects Enrolled
        </span>
    </div>
</div>

<!-- Search & Subject Filter -->
<div class="caspa-card p-3 mb-4">
    <div class="row g-2 align-items-center">
        <div class="col-12 col-md-6">
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                <input type="text" id="libSearch" class="form-control caspa-input border-start-0 ps-0" placeholder="Search topics, units, chapters or books…">
            </div>
        </div>
        <div class="col-12 col-md-4">
            <select id="libSubjectFilter" class="form-select caspa-input">
                <option value="all">All Subjects</option>
                <?php foreach ($subjects as $sub): ?>
                <option value="<?= htmlspecialchars($sub['subject_name'], ENT_QUOTES) ?>"><?= htmlspecialchars($sub['subject_name'], ENT_QUOTES) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-2 text-md-end">
            <span class="text-muted small" id="resourceCount"><?= count($syllabusUnits) + count($lessonPlans) ?> Resources</span>
        </div>
    </div>
</div>

<!-- Tabs: Syllabus Units vs Lesson Study Guides -->
<ul class="nav nav-pills caspa-nav-pills mb-4" id="libTab" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" id="syllabus-tab" data-bs-toggle="pill" data-bs-target="#syllabus-pane" type="button" role="tab">
            <i class="bi bi-journal-bookmark me-1"></i>Curriculum Syllabus (<?= count($syllabusUnits) ?>)
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="materials-tab" data-bs-toggle="pill" data-bs-target="#materials-pane" type="button" role="tab">
            <i class="bi bi-file-earmark-text me-1"></i>Study Guides &amp; Materials (<?= count($lessonPlans) ?>)
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="textbooks-tab" data-bs-toggle="pill" data-bs-target="#textbooks-pane" type="button" role="tab">
            <i class="bi bi-collection me-1"></i>Core Textbooks &amp; References
        </button>
    </li>
</ul>

<div class="tab-content" id="libTabContent">
    <!-- Syllabus Tab -->
    <div class="tab-pane fade show active" id="syllabus-pane" role="tabpanel">
        <?php if (empty($syllabusUnits)): ?>
        <div class="caspa-card text-center py-5">
            <i class="bi bi-journal-x fs-1 text-muted mb-2"></i>
            <h3 class="h5 text-navy">No Syllabus Units Uploaded</h3>
            <p class="text-muted small mb-0">Your teachers will upload the unit breakdowns as the term progresses.</p>
        </div>
        <?php else: ?>
        <div class="row g-3" id="syllabusContainer">
            <?php foreach ($syllabusUnits as $unit): ?>
            <div class="col-12 col-md-6 col-lg-4 resource-item" data-subject="<?= htmlspecialchars($unit['subject_name'], ENT_QUOTES) ?>" data-text="<?= htmlspecialchars(strtolower($unit['title'] . ' ' . $unit['description'] . ' ' . $unit['subject_name']), ENT_QUOTES) ?>">
                <div class="caspa-card p-3 h-100 border-start border-4 border-teal d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge rounded-pill bg-light text-navy border fw-bold">Unit <?= (int)$unit['unit_number'] ?></span>
                        <span class="badge bg-secondary-subtle text-secondary"><?= htmlspecialchars($unit['subject_name'], ENT_QUOTES) ?></span>
                    </div>
                    <h3 class="h6 fw-bold text-navy mb-2"><?= htmlspecialchars($unit['title'], ENT_QUOTES) ?></h3>
                    <p class="text-muted small mb-3 flex-grow-1" style="line-height: 1.5;">
                        <?= htmlspecialchars($unit['description'] ?? 'No syllabus description provided.', ENT_QUOTES) ?>
                    </p>
                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                        <span class="text-muted small"><i class="bi bi-check-circle text-success me-1"></i>Active Term</span>
                        <a href="<?= APP_URL ?>/pages/student/subjects.php" class="btn btn-outline-secondary btn-sm" style="font-size:11.5px;">View Subject</a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Study Guides Tab -->
    <div class="tab-pane fade" id="materials-pane" role="tabpanel">
        <?php if (empty($lessonPlans)): ?>
        <div class="caspa-card text-center py-5">
            <i class="bi bi-folder2-open fs-1 text-muted mb-2"></i>
            <h3 class="h5 text-navy">No Teacher Study Guides Yet</h3>
            <p class="text-muted small mb-0">Lesson plans and practice sheets approved by academic staff will be listed here.</p>
        </div>
        <?php else: ?>
        <div class="row g-3" id="materialsContainer">
            <?php foreach ($lessonPlans as $lp): ?>
            <div class="col-12 col-md-6 resource-item" data-subject="<?= htmlspecialchars($lp['subject_name'], ENT_QUOTES) ?>" data-text="<?= htmlspecialchars(strtolower($lp['title'] . ' ' . $lp['objectives'] . ' ' . $lp['materials'] . ' ' . $lp['subject_name']), ENT_QUOTES) ?>">
                <div class="caspa-card p-3 h-100 d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <span class="badge bg-secondary-subtle text-secondary mb-1"><?= htmlspecialchars($lp['subject_name'], ENT_QUOTES) ?></span>
                            <h3 class="h6 fw-bold text-navy mb-1"><?= htmlspecialchars($lp['title'], ENT_QUOTES) ?></h3>
                        </div>
                        <span class="text-muted small flex-shrink-0"><?= date('d M Y', strtotime($lp['planned_date'])) ?></span>
                    </div>
                    <?php if (!empty($lp['objectives'])): ?>
                    <div class="small text-muted mb-2">
                        <strong class="text-navy">Key Objectives:</strong> <?= htmlspecialchars($lp['objectives'], ENT_QUOTES) ?>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($lp['materials'])): ?>
                    <div class="p-2 rounded bg-light border small text-navy mb-3 mt-auto">
                        <i class="bi bi-paperclip me-1 text-teal"></i><strong>Assigned Materials:</strong> <?= htmlspecialchars($lp['materials'], ENT_QUOTES) ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Textbooks Tab -->
    <div class="tab-pane fade" id="textbooks-pane" role="tabpanel">
        <div class="row g-3">
            <?php foreach ($subjects as $s): ?>
            <div class="col-12 col-md-6 col-lg-4">
                <div class="caspa-card p-3 h-100">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="rounded-3 d-flex align-items-center justify-content-center text-white" style="width:48px;height:48px;background:var(--color-navy);font-size:20px;">
                            <i class="bi bi-book"></i>
                        </div>
                        <div>
                            <h4 class="h6 fw-bold text-navy mb-0"><?= htmlspecialchars($s['subject_name'], ENT_QUOTES) ?></h4>
                            <span class="text-muted small"><?= htmlspecialchars($s['subject_code'], ENT_QUOTES) ?> &bull; Grade 8 Standard</span>
                        </div>
                    </div>
                    <p class="text-muted small mb-3">
                        Official board textbook and curriculum companion. Includes solved examples, end-of-chapter exercises, and glossary.
                    </p>
                    <div class="mt-auto d-flex justify-content-between align-items-center pt-2 border-top">
                        <span class="badge bg-success-subtle text-success"><i class="bi bi-check-lg me-1"></i>Available</span>
                        <a href="<?= APP_URL ?>/pages/student/subjects.php" class="btn btn-outline-secondary btn-sm" style="font-size:11.5px;">View Syllabus</a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php ob_start(); ?>
$(function () {
    'use strict';

    function filterResources() {
        const query = $('#libSearch').val().toLowerCase().trim();
        const selectedSub = $('#libSubjectFilter').val();
        let visible = 0;

        $('.resource-item').each(function () {
            const sub = $(this).data('subject');
            const text = $(this).data('text');
            const matchSub = (selectedSub === 'all' || sub === selectedSub);
            const matchQuery = (!query || text.indexOf(query) !== -1);

            if (matchSub && matchQuery) {
                $(this).removeClass('d-none');
                visible++;
            } else {
                $(this).addClass('d-none');
            }
        });
        $('#resourceCount').text(visible + ' Resources found');
    }

    $('#libSearch').on('input', filterResources);
    $('#libSubjectFilter').on('change', filterResources);
});
<?php $inlineJs = ob_get_clean(); ?>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
