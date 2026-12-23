<?php
/**
 * CASPA School OS – pages/teacher/create_assignment.php
 * Full-page assignment form. Posts to the EXISTING api/assignments.php (one request per selected class).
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

$pageTitle  = 'Create Assignment';
$activeMenu = 'Assignments';
$extraJs    = [APP_URL . '/assets/js/teacher.js'];

require_once ROOT . '/includes/teacher_layout_header.php';
?>
<div class="mb-4">
    <h1 class="tch-title">Create Assignment</h1>
    <p class="tch-sub">Fill in the details below. Students in the selected class(es) will see it on their dashboard.</p>
</div>

<div class="tch-panel" style="max-width:860px;">
    <div class="tch-panel-body">
        <div id="caState"></div>

        <div class="mb-3">
            <label for="caTitle" class="form-label fw-semibold">Assignment title <span class="text-danger">*</span></label>
            <input type="text" id="caTitle" class="form-control" maxlength="200" placeholder="e.g. Algebra Practice Set 2">
        </div>

        <div class="mb-3">
            <label class="form-label fw-semibold">Assign to class(es) <span class="text-danger">*</span></label>
            <div id="caClasses" class="d-flex flex-wrap gap-2"><span class="text-muted small">Loading classes…</span></div>
        </div>

        <div class="mb-3">
            <label for="caDesc" class="form-label fw-semibold">Instructions</label>
            <textarea id="caDesc" class="form-control" rows="5" placeholder="Describe what students need to do…"></textarea>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-sm-6">
                <label for="caDue" class="form-label fw-semibold">Due date <span class="text-danger">*</span></label>
                <input type="date" id="caDue" class="form-control">
            </div>
            <div class="col-sm-6">
                <label for="caMax" class="form-label fw-semibold">Max marks <span class="text-danger">*</span></label>
                <input type="number" id="caMax" class="form-control" min="1" max="1000" step="0.5" value="100">
            </div>
        </div>

        <div class="d-flex gap-2 justify-content-end">
            <a href="<?= APP_URL ?>/pages/teacher/homework.php" class="btn btn-outline-secondary">Cancel</a>
            <button type="button" id="caSubmit" class="btn btn-tch"><i class="bi bi-send"></i> Publish assignment</button>
        </div>
        <div class="small text-muted mt-3">Drafts, due time and file attachments are not supported by the current database and are not shown.</div>
    </div>
</div>

<?php ob_start(); ?>
(function () {
    var chosen = {};   // class_subject_id -> true
    var box = document.getElementById('caClasses');
    var btn = document.getElementById('caSubmit');

    document.getElementById('caDue').min = tch.todayStr();

    api.get('/api/attendance/my_class_subjects.php').then(function (d) {
        var list = Array.isArray(d) ? d : (d.class_subjects || d.items || []);
        if (!list.length) { box.innerHTML = '<span class="text-muted small">No classes are assigned to you.</span>'; return; }
        box.innerHTML = list.map(function (c) {
            var id = c.class_subject_id || c.id;
            var label = (c.class_name || '') + ' ' + (c.class_section || c.section || '') + ' \u2014 ' + (c.subject_name || '');
            return '<button type="button" class="btn btn-sm btn-outline-secondary ca-chip" data-id="' + id + '">' + tch.esc(label) + '</button>';
        }).join('');
        var pre = parseInt(new URLSearchParams(window.location.search).get('class_subject_id'), 10);
        if (pre) { var b = box.querySelector('[data-id="' + pre + '"]'); if (b) { b.click(); } }
    }).catch(function (err) { box.innerHTML = '<span class="text-danger small">' + tch.esc(err.message) + '</span>'; });

    box.addEventListener('click', function (e) {
        var b = e.target.closest('.ca-chip');
        if (!b) { return; }
        var id = b.getAttribute('data-id');
        if (chosen[id]) { delete chosen[id]; b.classList.remove('btn-tch'); b.classList.add('btn-outline-secondary'); }
        else { chosen[id] = true; b.classList.add('btn-tch'); b.classList.remove('btn-outline-secondary'); }
    });

    btn.addEventListener('click', function () {
        var title = document.getElementById('caTitle').value.trim();
        var due = document.getElementById('caDue').value;
        var max = parseFloat(document.getElementById('caMax').value);
        var ids = Object.keys(chosen);
        if (!title) { ui.showToast('Please enter a title.', 'warning'); return; }
        if (!ids.length) { ui.showToast('Select at least one class.', 'warning'); return; }
        if (!due) { ui.showToast('Please choose a due date.', 'warning'); return; }
        if (isNaN(max) || max <= 0) { ui.showToast('Max marks must be greater than 0.', 'warning'); return; }

        btn.disabled = true;
        var desc = document.getElementById('caDesc').value;
        var done = 0;
        ids.reduce(function (p, id) {
            return p.then(function () {
                return api.post('/api/assignments.php', {
                    class_subject_id: id, title: title, description: desc, due_date: due, max_marks: max
                }).then(function () { done++; });
            });
        }, Promise.resolve()).then(function () {
            ui.showToast('Assignment published for ' + done + ' class' + (done > 1 ? 'es' : '') + '.', 'success');
            setTimeout(function () { window.location.href = tch.url('/pages/teacher/homework.php'); }, 700);
        }).catch(function (err) {
            ui.showToast((done ? 'Published for ' + done + ', then failed: ' : '') + err.message, 'danger');
            btn.disabled = false;
        });
    });
})();
<?php
$inlineJs = ob_get_clean();

require_once ROOT . '/includes/layout_footer.php';