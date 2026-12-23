<?php
/**
 * CASPA School OS – pages/teacher/classes.php
 * Class/subject cards for the logged-in teacher (REPLACES the old stub that included the admin page).
 * Data: api/teacher/my_classes.php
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

$pageTitle  = 'My Classes';
$activeMenu = 'My Classes';
$extraJs    = [APP_URL . '/assets/js/teacher.js'];

require_once ROOT . '/includes/teacher_layout_header.php';
?>
<div class="mb-4">
    <h1 class="tch-title">My Classes</h1>
    <p class="tch-sub">Classes and subjects assigned to you. Attendance is the last 30 days.</p>
</div>
<div id="classState"></div>
<div class="row g-3" id="classGrid"></div>

<div class="modal fade" id="rosterModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="rosterTitle">Class roster</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0" id="rosterBody"></div>
        </div>
    </div>
</div>

<?php ob_start(); ?>
(function () {
    var rosterModal = new bootstrap.Modal(document.getElementById('rosterModal'));

    ui.showLoading('#classState', 'Loading classes\u2026');
    api.get('/api/teacher/my_classes.php').then(function (d) {
        ui.clearState('#classState');
        var list = d.classes || [];
        if (!list.length) { ui.showEmpty('#classState', 'No classes have been assigned to you yet.'); return; }
        document.getElementById('classGrid').innerHTML = list.map(function (c, i) {
            var rate = c.attendance_rate == null ? '\u2014' : c.attendance_rate + '%';
            var label = c.class_name + ' ' + c.class_section;
            return '<div class="col-12 col-md-6 col-xl-4"><div class="tch-panel h-100" style="border-top:3px solid ' +
                ['var(--color-blue)', 'var(--color-teal)', 'var(--color-purple)', 'var(--color-warning)'][i % 4] + ';">' +
                '<div class="tch-panel-body">' +
                '<div class="d-flex justify-content-between align-items-start">' +
                '<div><div class="text-muted small">' + tch.esc(label) + (c.is_class_teacher ? ' \u00b7 Class teacher' : '') + '</div>' +
                '<div class="fw-semibold fs-5" style="color:var(--color-navy)">' + tch.esc(c.subject_name) + '</div></div>' +
                '<span class="' + tch.chipClass(i) + '">' + tch.esc(c.subject_code || '') + '</span></div>' +
                '<div class="row text-center my-3"><div class="col-6"><div class="fs-4 fw-bold" style="color:var(--color-navy)">' + c.student_count +
                '</div><div class="small text-muted">Students</div></div><div class="col-6"><div class="fs-4 fw-bold" style="color:var(--color-success)">' + rate +
                '</div><div class="small text-muted">Attendance</div></div></div>' +
                '<div class="d-flex flex-wrap gap-2">' +
                '<button type="button" class="btn btn-sm btn-outline-secondary btn-roster" data-class="' + c.class_id + '" data-label="' + tch.esc(label) + '">Roster</button>' +
                '<a class="btn btn-sm btn-tch" href="' + tch.url('/pages/teacher/attendance.php?class_subject_id=' + c.class_subject_id) + '">Attendance</a>' +
                '<a class="btn btn-sm btn-outline-secondary" href="' + tch.url('/pages/teacher/gradebook.php?class_subject_id=' + c.class_subject_id) + '">Gradebook</a>' +
                '</div></div></div></div>';
        }).join('');
    }).catch(function (err) { ui.showError('#classState', err.message); });

    document.getElementById('classGrid').addEventListener('click', function (e) {
        var btn = e.target.closest('.btn-roster');
        if (!btn) { return; }
        document.getElementById('rosterTitle').textContent = 'Roster \u2014 ' + btn.getAttribute('data-label');
        var body = document.getElementById('rosterBody');
        body.innerHTML = '<div class="tch-state">Loading\u2026</div>';
        rosterModal.show();
        api.get('/api/teacher/my_classes.php', { roster: 1, class_id: btn.getAttribute('data-class') }).then(function (d) {
            if (!d.students.length) { body.innerHTML = '<div class="tch-state">No students enrolled.</div>'; return; }
            body.innerHTML = '<table class="table table-sm tch-table mb-0"><thead><tr><th style="width:50px">#</th><th>Student</th><th>Admission No.</th></tr></thead><tbody>' +
                d.students.map(function (s, i) {
                    return '<tr><td>' + (i + 1) + '</td><td>' + tch.esc(s.name) + '</td><td class="text-muted">' + tch.esc(s.admission_number) + '</td></tr>';
                }).join('') + '</tbody></table>';
        }).catch(function (err) { body.innerHTML = '<div class="tch-state">' + tch.esc(err.message) + '</div>'; });
    });
})();
<?php
$inlineJs = ob_get_clean();

require_once ROOT . '/includes/layout_footer.php';