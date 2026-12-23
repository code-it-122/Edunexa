<?php
/**
 * CASPA School OS – pages/teacher/lesson_plan.php
 * PLACEHOLDER. The `lesson_plans` / `syllabus` tables exist in the database but their columns are not in the repo schema.
 * Replace this file once SHOW COLUMNS output is available; the sidebar link already points here.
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

$pageTitle  = 'Lesson Plan';
$activeMenu = 'Assignments';
$extraJs    = [APP_URL . '/assets/js/teacher.js'];

require_once ROOT . '/includes/teacher_layout_header.php';
?>
<div class="mb-4">
    <h1 class="tch-title">Lesson Plan</h1>
    <p class="tch-sub">Plan lessons per class and week, then submit them for review.</p>
</div>
<div class="tch-panel" style="max-width:760px;">
    <div class="tch-panel-body">
        <div class="d-flex gap-3">
            <i class="bi bi-hourglass-split fs-3" style="color:var(--color-teal)"></i>
            <div>
                <div class="fw-semibold mb-1" style="color:var(--color-navy)">Lesson plans are not available yet</div>
                <p class="text-muted small mb-2">This page is waiting for the structure of the existing <code>lesson_plans</code> table, so nothing is stored in the wrong shape.
                    Your existing data is untouched.</p>
                <a href="<?= APP_URL ?>/pages/teacher/timetable.php" class="btn btn-sm btn-outline-secondary">Go to Timetable</a>
            </div>
        </div>
    </div>
</div>

<?php ob_start(); ?>
/* No scripts needed on this placeholder page. */
<?php
$inlineJs = ob_get_clean();

require_once ROOT . '/includes/layout_footer.php';