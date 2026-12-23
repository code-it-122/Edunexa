<?php
/**
 * CASPA School OS – pages/teacher/homework.php
 * Assignments grouped by due date, with add/delete. Uses the EXISTING api/assignments.php and api/assignment_delete.php.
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

$pageTitle  = 'Homework';
$activeMenu = 'Assignments';
$extraJs    = [APP_URL . '/assets/js/teacher.js'];

require_once ROOT . '/includes/teacher_layout_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="tch-title">Homework</h1>
        <p class="tch-sub">Everything you have set, grouped by due date.</p>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <select id="hwFilter" class="form-select" style="min-width:220px"><option value="">All classes</option></select>
        <button type="button" class="btn btn-tch text-nowrap" id="hwAdd"><i class="bi bi-plus-lg"></i> Add Homework</button>
    </div>
</div>
<div id="hwState"></div>
<div id="hwList"></div>

<div class="modal fade" id="hwModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Homework</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label fw-semibold" for="hwClass">Class &amp; subject</label>
                    <select id="hwClass" class="form-select"></select></div>
                <div class="mb-3"><label class="form-label fw-semibold" for="hwTitle">Title</label>
                    <input type="text" id="hwTitle" class="form-control" maxlength="200"></div>
                <div class="row g-3 mb-3">
                    <div class="col-7"><label class="form-label fw-semibold" for="hwDue">Due date</label><input type="date" id="hwDue" class="form-control"></div>
                    <div class="col-5"><label class="form-label fw-semibold" for="hwMax">Max marks</label><input type="number" id="hwMax" class="form-control" min="1" step="0.5" value="10"></div>
                </div>
                <div><label class="form-label fw-semibold" for="hwDesc">Description</label>
                    <textarea id="hwDesc" class="form-control" rows="3"></textarea></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-tch" id="hwSave">Add</button>
            </div>
        </div>
    </div>
</div>

<?php ob_start(); ?>
(function () {
    var all = [];
    var csList = [];
    var modal = new bootstrap.Modal(document.getElementById('hwModal'));
    var filter = document.getElementById('hwFilter');

    function csLabel(c) { return (c.class_name || '') + ' ' + (c.class_section || c.section || '') + ' \u2014 ' + (c.subject_name || ''); }

    function render() {
        var f = filter.value;
        var rows = all.filter(function (a) { return !f || String(a.class_subject_id) === f; });
        var box = document.getElementById('hwList');
        if (!rows.length) { box.innerHTML = ''; ui.showEmpty('#hwState', 'No homework found.'); return; }
        ui.clearState('#hwState');

        var today = tch.todayStr();
        rows.sort(function (a, b) {
            var ua = a.due_date >= today, ub = b.due_date >= today;
            if (ua !== ub) { return ua ? -1 : 1; }
            return ua ? (a.due_date < b.due_date ? -1 : 1) : (a.due_date < b.due_date ? 1 : -1);
        });
        var groups = {}, order = [];
        rows.forEach(function (a) { if (!groups[a.due_date]) { groups[a.due_date] = []; order.push(a.due_date); } groups[a.due_date].push(a); });

        box.innerHTML = order.map(function (d) {
            var past = d < today;
            return '<div class="mb-4"><div class="d-flex align-items-center gap-2 mb-2"><strong style="color:var(--color-navy)">' + tch.esc(tch.fmtDate(d)) + '</strong>' +
                (d === today ? '<span class="badge" style="background:var(--color-teal)">Today</span>' : (past ? '<span class="badge bg-light text-secondary border">Past due</span>' : '')) + '</div>' +
                '<div class="tch-panel">' + groups[d].map(function (a) {
                    return '<div class="tch-sched-row"><div class="tch-sched-main"><div class="t">' + tch.esc(a.title) + '</div>' +
                        '<div class="s">' + tch.esc(csLabel(a)) + ' \u00b7 max ' + tch.num(a.max_marks) + '</div>' +
                        (a.description ? '<div class="s mt-1">' + tch.esc(String(a.description).substring(0, 160)) + '</div>' : '') + '</div>' +
                        '<a class="btn btn-sm btn-outline-secondary" href="' + tch.url('/pages/teacher/marks.php?assignment_id=' + a.id) + '">Marks</a>' +
                        '<button type="button" class="btn btn-sm btn-outline-danger hw-del" data-id="' + a.id + '" aria-label="Delete"><i class="bi bi-trash"></i></button></div>';
                }).join('') + '</div></div>';
        }).join('');
    }

    function load() {
        ui.showLoading('#hwState', 'Loading homework\u2026');
        api.get('/api/assignments.php').then(function (d) {
            all = d.assignments || [];
            csList = d.class_subjects || d.my_class_subjects || [];
            // Fall back to the dedicated endpoint if the assignments API did not return the picker list.
            var need = csList.length ? Promise.resolve(csList) : api.get('/api/attendance/my_class_subjects.php').then(function (x) { return Array.isArray(x) ? x : (x.class_subjects || x.items || []); });
            return need.then(function (list) {
                csList = list;
                var opts = csList.map(function (c) { return '<option value="' + (c.class_subject_id || c.id) + '">' + tch.esc(csLabel(c)) + '</option>'; }).join('');
                filter.innerHTML = '<option value="">All classes</option>' + opts;
                document.getElementById('hwClass').innerHTML = opts;
                render();
            });
        }).catch(function (err) { ui.showError('#hwState', err.message); });
    }

    filter.addEventListener('change', render);

    document.getElementById('hwAdd').addEventListener('click', function () {
        document.getElementById('hwDue').min = tch.todayStr();
        modal.show();
    });

    document.getElementById('hwSave').addEventListener('click', function () {
        var btn = this;
        var title = document.getElementById('hwTitle').value.trim();
        var due = document.getElementById('hwDue').value;
        var max = parseFloat(document.getElementById('hwMax').value);
        var cs = document.getElementById('hwClass').value;
        if (!cs || !title || !due || isNaN(max) || max <= 0) { ui.showToast('Class, title, due date and max marks are required.', 'warning'); return; }
        btn.disabled = true;
        api.post('/api/assignments.php', { class_subject_id: cs, title: title, description: document.getElementById('hwDesc').value, due_date: due, max_marks: max })
            .then(function () {
                ui.showToast('Homework added.', 'success');
                modal.hide();
                document.getElementById('hwTitle').value = ''; document.getElementById('hwDesc').value = '';
                load();
            }).catch(function (err) { ui.showToast(err.message, 'danger'); })
            .then(function () { btn.disabled = false; });
    });

    document.getElementById('hwList').addEventListener('click', function (e) {
        var b = e.target.closest('.hw-del');
        if (!b) { return; }
        if (!window.confirm('Delete this assignment? Any marks entered for it will also be removed.')) { return; }
        api.post('/api/assignment_delete.php', { id: b.getAttribute('data-id') })
            .then(function () { ui.showToast('Deleted.', 'success'); load(); })
            .catch(function (err) { ui.showToast(err.message, 'danger'); });
    });

    load();
})();
<?php
$inlineJs = ob_get_clean();

require_once ROOT . '/includes/layout_footer.php';