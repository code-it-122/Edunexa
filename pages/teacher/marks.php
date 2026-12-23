<?php
declare(strict_types=1);

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/response.php';

session_boot();
require_login();
require_role('teacher');

$pageTitle  = 'Marks Entry';
$pageRole   = 'teacher';
$activeMenu = 'Marks Entry';

$preselect = isset($_GET['assignment_id']) ? (int)$_GET['assignment_id'] : 0;

require_once ROOT . '/includes/layout_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h1 class="h4 mb-0">Marks Entry</h1>
    <div class="text-muted small">Enter marks and feedback for your assignments. Leave marks blank to clear a grade.</div>
  </div>
  <a href="assignments.php" class="btn btn-outline-secondary btn-sm">Back to Assignments</a>
</div>

<div class="card mb-3">
  <div class="card-body">
    <label for="assignmentSelect" class="form-label">Assignment</label>
    <select id="assignmentSelect" class="form-select">
      <option value="">Loading assignments...</option>
    </select>
  </div>
</div>

<div id="marksArea" class="d-none">
  <div class="row g-3 mb-3" id="marksSummary"></div>

  <div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div>
        <strong id="asTitle"></strong>
        <div class="text-muted small" id="asMeta"></div>
      </div>
      <button type="button" id="saveMarksBtn" class="btn btn-primary btn-sm">Save Marks</button>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead>
          <tr>
            <th style="width:60px">#</th>
            <th>Student</th>
            <th>Admission No.</th>
            <th style="width:160px">Marks <span class="text-muted small" id="maxLabel"></span></th>
            <th>Feedback</th>
          </tr>
        </thead>
        <tbody id="marksBody"></tbody>
      </table>
    </div>
  </div>
</div>

<div id="marksEmpty" class="text-muted"></div>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var API = '/api/teacher/marks.php';
  var preselect = <?= (int)$preselect ?>;
  var maxMarks = 0;
  var sel = document.getElementById('assignmentSelect');
  var area = document.getElementById('marksArea');
  var body = document.getElementById('marksBody');
  var saveBtn = document.getElementById('saveMarksBtn');

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
    });
  }
  function fmt(n) { return n == null ? '-' : (Math.round(n * 100) / 100).toString(); }

  function renderSummary(s) {
    var cards = [
      ['Graded', s.graded + ' / ' + s.total],
      ['Class average', s.average == null ? '-' : fmt(s.average) + (s.average_percent != null ? ' (' + s.average_percent + '%)' : '')],
      ['Highest', fmt(s.highest)],
      ['Lowest', fmt(s.lowest)]
    ];
    document.getElementById('marksSummary').innerHTML = cards.map(function (c) {
      return '<div class="col-6 col-md-3"><div class="card"><div class="card-body py-2">' +
             '<div class="text-muted small">' + esc(c[0]) + '</div><div class="h5 mb-0">' + esc(c[1]) + '</div></div></div></div>';
    }).join('');
  }

  function recalcLive() {
    var vals = [];
    body.querySelectorAll('.marks-input').forEach(function (inp) {
      if (inp.value !== '' && !isNaN(parseFloat(inp.value))) { vals.push(parseFloat(inp.value)); }
    });
    var total = body.querySelectorAll('tr').length;
    var avg = vals.length ? vals.reduce(function (a, b) { return a + b; }, 0) / vals.length : null;
    renderSummary({
      total: total, graded: vals.length, average: avg,
      average_percent: (avg != null && maxMarks > 0) ? Math.round(avg / maxMarks * 1000) / 10 : null,
      highest: vals.length ? Math.max.apply(null, vals) : null,
      lowest: vals.length ? Math.min.apply(null, vals) : null
    });
  }

  function loadList() {
    api.get(API).then(function (d) {
      var list = d.assignments || [];
      if (!list.length) {
        sel.innerHTML = '<option value="">No assignments found</option>';
        document.getElementById('marksEmpty').textContent = 'Create an assignment first, then return here to enter marks.';
        return;
      }
      sel.innerHTML = '<option value="">Select an assignment...</option>' + list.map(function (a) {
        return '<option value="' + a.id + '">' + esc(a.title) + ' - ' + esc(a.class_name) + ' ' + esc(a.section) +
               ' (' + esc(a.subject_name) + ') [' + a.graded_count + '/' + a.total_students + ' graded]</option>';
      }).join('');
      if (preselect) { sel.value = String(preselect); if (sel.value) { loadDetail(preselect); } }
    }).catch(function (err) { ui.toast(err.message, 'danger'); });
  }

  function loadDetail(id) {
    area.classList.add('d-none');
    document.getElementById('marksEmpty').textContent = '';
    api.get(API, { assignment_id: id }).then(function (d) {
      var a = d.assignment;
      maxMarks = Number(a.max_marks);
      document.getElementById('asTitle').textContent = a.title;
      document.getElementById('asMeta').textContent = a.class_name + ' ' + a.section + ' - ' + a.subject_name +
        (a.due_date ? ' - Due ' + a.due_date : '');
      document.getElementById('maxLabel').textContent = '(max ' + fmt(maxMarks) + ')';
      if (!d.students.length) {
        document.getElementById('marksEmpty').textContent = 'No students are enrolled in this class.';
        return;
      }
      body.innerHTML = d.students.map(function (s, i) {
        return '<tr data-sid="' + s.student_id + '">' +
          '<td>' + (i + 1) + '</td>' +
          '<td>' + esc(s.name) + '</td>' +
          '<td>' + esc(s.admission_number) + '</td>' +
          '<td><input type="number" class="form-control form-control-sm marks-input" min="0" max="' + maxMarks +
            '" step="0.01" value="' + (s.marks == null ? '' : esc(s.marks)) + '" aria-label="Marks for ' + esc(s.name) + '"></td>' +
          '<td><input type="text" class="form-control form-control-sm fb-input" maxlength="1000" value="' +
            esc(s.feedback || '') + '" aria-label="Feedback for ' + esc(s.name) + '"></td>' +
          '</tr>';
      }).join('');
      renderSummary(d.summary);
      area.classList.remove('d-none');
    }).catch(function (err) { ui.toast(err.message, 'danger'); });
  }

  sel.addEventListener('change', function () {
    if (sel.value) { loadDetail(parseInt(sel.value, 10)); } else { area.classList.add('d-none'); }
  });

  body.addEventListener('input', function (e) {
    if (!e.target.classList.contains('marks-input')) { return; }
    var v = e.target.value;
    var bad = v !== '' && (isNaN(parseFloat(v)) || parseFloat(v) < 0 || parseFloat(v) > maxMarks);
    e.target.classList.toggle('is-invalid', bad);
    recalcLive();
  });

  saveBtn.addEventListener('click', function () {
    if (body.querySelector('.is-invalid')) {
      ui.toast('Fix the highlighted marks (0 to ' + fmt(maxMarks) + ').', 'warning');
      return;
    }
    var records = [];
    body.querySelectorAll('tr').forEach(function (tr) {
      records.push({
        student_id: parseInt(tr.getAttribute('data-sid'), 10),
        marks: tr.querySelector('.marks-input').value,
        feedback: tr.querySelector('.fb-input').value
      });
    });
    saveBtn.disabled = true;
    api.post(API, { assignment_id: parseInt(sel.value, 10), records: records })
      .then(function () {
        ui.toast('Marks saved successfully', 'success');
        loadList();
      })
      .catch(function (err) { ui.toast(err.message, 'danger'); })
      .then(function () { saveBtn.disabled = false; });
  });

  loadList();
});
</script>