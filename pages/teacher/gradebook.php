<?php
/**
 * CASPA School OS – pages/teacher/gradebook.php
 * Student x assignment marks matrix from the `grades` table.
 * Data: api/teacher/gradebook.php. Optional ?class_subject_id=N preselects.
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

$pageTitle  = 'Gradebook';
$activeMenu = 'Marks Entry';
$extraJs    = [APP_URL . '/assets/js/teacher.js'];

require_once ROOT . '/includes/teacher_layout_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="tch-title">Gradebook</h1>
        <p class="tch-sub">Marks for every assignment in a class. Open a column to enter or edit marks.</p>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <select id="gbSelect" class="form-select" style="min-width:240px"><option value="">Loading…</option></select>
        <a class="btn btn-tch text-nowrap" href="<?= APP_URL ?>/pages/teacher/create_assignment.php"><i class="bi bi-plus-lg"></i> Add Assignment</a>
    </div>
</div>
<div id="gbState"></div>
<div id="gbWrap" class="tch-panel d-none">
    <div class="table-responsive">
        <table class="table tch-table align-middle mb-0" id="gbTable"></table>
    </div>
    <div class="p-3 small text-muted border-top">Total % = marks earned ÷ maximum marks, over the assignments a student has marks for.</div>
</div>

<?php ob_start(); ?>
(function () {
    var sel = document.getElementById('gbSelect');
    var preselect = parseInt(new URLSearchParams(window.location.search).get('class_subject_id'), 10) || 0;

    function cellClass(m, max) {
        if (m == null || !max) { return ''; }
        var p = m / max * 100;
        return p >= 75 ? 'background:var(--color-mint-soft);color:var(--color-mint-text);' : (p >= 50 ? 'background:var(--color-blue-badge-bg);color:var(--color-blue-badge-tx);' : 'background:var(--color-amber-badge-bg);color:var(--color-amber-badge-tx);');
    }

    function render(d) {
        var wrap = document.getElementById('gbWrap');
        if (!d.students.length) { wrap.classList.add('d-none'); ui.showEmpty('#gbState', 'No students are enrolled in this class.'); return; }
        ui.clearState('#gbState');
        var head = '<thead><tr><th style="min-width:200px">Student</th>' + d.assignments.map(function (a) {
            return '<th class="text-center" style="min-width:110px"><a class="text-decoration-none" style="color:inherit" title="Enter marks" href="' +
                tch.url('/pages/teacher/marks.php?assignment_id=' + a.id) + '">' + tch.esc(a.title) + '</a><div class="fw-normal text-muted" style="text-transform:none;letter-spacing:0">/ ' + tch.num(a.max_marks) + '</div></th>';
        }).join('') + '<th class="text-center" style="min-width:90px">Total %</th></tr></thead>';

        var body = '<tbody>' + d.students.map(function (s) {
            return '<tr><td><div class="fw-medium">' + tch.esc(s.name) + '</div><div class="small text-muted">' + tch.esc(s.admission_number) + '</div></td>' +
                d.assignments.map(function (a, i) {
                    var m = s.marks[i];
                    return '<td class="text-center"><span class="d-inline-block px-2 py-1 rounded fw-semibold" style="min-width:48px;' + cellClass(m, a.max_marks) + '">' + (m == null ? '\u2014' : tch.num(m)) + '</span></td>';
                }).join('') + '<td class="text-center fw-bold">' + (s.percent == null ? '\u2014' : s.percent + '%') + '</td></tr>';
        }).join('') + '</tbody>';

        var foot = d.assignments.length ? '<tfoot><tr class="table-light"><td class="fw-semibold">Class average</td>' + d.assignments.map(function (a) {
            return '<td class="text-center fw-semibold">' + (a.average == null ? '\u2014' : tch.num(a.average)) + '</td>';
        }).join('') + '<td></td></tr></tfoot>' : '';

        document.getElementById('gbTable').innerHTML = head + body + foot;
        wrap.classList.remove('d-none');
        if (!d.assignments.length) { ui.showEmpty('#gbState', 'No assignments yet for this class. Create one to start recording marks.'); }
    }

    function load(id) {
        document.getElementById('gbWrap').classList.add('d-none');
        ui.showLoading('#gbState', 'Loading gradebook\u2026');
        api.get('/api/teacher/gradebook.php', { class_subject_id: id }).then(render)
            .catch(function (err) { ui.showError('#gbState', err.message); });
    }

    api.get('/api/teacher/gradebook.php').then(function (d) {
        var list = d.class_subjects || [];
        if (!list.length) { sel.innerHTML = '<option value="">No classes</option>'; ui.showEmpty('#gbState', 'No classes have been assigned to you yet.'); return; }
        sel.innerHTML = list.map(function (c) {
            return '<option value="' + c.class_subject_id + '">' + tch.esc(c.class_name + ' ' + c.class_section + ' \u2014 ' + c.subject_name) + '</option>';
        }).join('');
        if (preselect && sel.querySelector('option[value="' + preselect + '"]')) { sel.value = String(preselect); }
        load(parseInt(sel.value, 10));
    }).catch(function (err) { ui.showError('#gbState', err.message); });

    sel.addEventListener('change', function () { if (sel.value) { load(parseInt(sel.value, 10)); } });
})();
<?php
$inlineJs = ob_get_clean();

require_once ROOT . '/includes/layout_footer.php';