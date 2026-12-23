<?php
/**
 * CASPA School OS – pages/teacher/grading_queue.php
 * Assignments that still need marks. Data: api/teacher/grading_queue.php.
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

$pageTitle  = 'Grading Queue';
$activeMenu = 'Marks Entry';
$extraJs    = [APP_URL . '/assets/js/teacher.js'];

require_once ROOT . '/includes/teacher_layout_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="tch-title">Grading Queue</h1>
        <p class="tch-sub">Assignments that are due and still have students without marks.</p>
    </div>
    <div class="form-check form-switch mt-2">
        <input class="form-check-input" type="checkbox" id="showAll">
        <label class="form-check-label small" for="showAll">Show all assignments</label>
    </div>
</div>
<div id="gqState"></div>
<div id="gqWrap" class="tch-panel d-none">
    <div class="table-responsive">
        <table class="table tch-table table-hover align-middle mb-0">
            <thead><tr><th>Assignment</th><th>Class</th><th>Due</th><th style="min-width:160px">Progress</th><th class="text-end">Action</th></tr></thead>
            <tbody id="gqBody"></tbody>
        </table>
    </div>
</div>

<?php ob_start(); ?>
(function () {
    var chk = document.getElementById('showAll');

    function load() {
        document.getElementById('gqWrap').classList.add('d-none');
        ui.showLoading('#gqState', 'Loading queue\u2026');
        api.get('/api/teacher/grading_queue.php', chk.checked ? { all: 1 } : {}).then(function (d) {
            if (!d.items.length) {
                ui.showEmpty('#gqState', chk.checked ? 'You have no assignments yet.' : 'All caught up \u2014 no marks are pending.');
                return;
            }
            ui.clearState('#gqState');
            document.getElementById('gqBody').innerHTML = d.items.map(function (a) {
                var pct = a.total_students ? Math.round(a.graded_count / a.total_students * 100) : 0;
                return '<tr><td><div class="fw-medium">' + tch.esc(a.title) + '</div><div class="small text-muted">' + tch.esc(a.subject_name) + ' \u00b7 max ' + tch.num(a.max_marks) + '</div></td>' +
                    '<td>' + tch.esc(a.class_name + ' ' + a.class_section) + '</td>' +
                    '<td>' + tch.esc(tch.fmtDate(a.due_date)) + (a.is_due ? '' : ' <span class="badge bg-light text-secondary border">upcoming</span>') + '</td>' +
                    '<td><div class="progress" style="height:6px"><div class="progress-bar" style="width:' + pct + '%;background:var(--color-teal)"></div></div>' +
                    '<div class="small text-muted mt-1">' + a.graded_count + ' / ' + a.total_students + ' graded' + (a.pending ? ' \u00b7 ' + a.pending + ' pending' : '') + '</div></td>' +
                    '<td class="text-end"><a class="btn btn-sm btn-tch" href="' + tch.url('/pages/teacher/marks.php?assignment_id=' + a.id) + '">' + (a.pending ? 'Enter marks' : 'Review') + '</a></td></tr>';
            }).join('');
            document.getElementById('gqWrap').classList.remove('d-none');
        }).catch(function (err) { ui.showError('#gqState', err.message); });
    }

    chk.addEventListener('change', load);
    load();
})();
<?php
$inlineJs = ob_get_clean();

require_once ROOT . '/includes/layout_footer.php';