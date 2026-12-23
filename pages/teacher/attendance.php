<?php
if (!defined('ROOT')) { define('ROOT', dirname(__DIR__, 2)); }
/**
 * Teacher Attendance Page (Module E – Real student_attendance + school_calendar)
 * Uses real `present` / `absent` / `leave` statuses and morning/afternoon sessions.
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT . '/includes/auth.php';
require_role(['teacher', 'admin']);

$user        = current_user();
$pageTitle   = 'Attendance';
$pageRole    = $user['role'];
$activeMenu  = 'Attendance';
$preselectId = isset($_GET['class_id']) ? (int) $_GET['class_id'] : 0;

require_once ROOT . '/includes/layout_header.php';
?>

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3">
  <div>
    <h1 class="h4 fw-bold mb-1">Mark Attendance</h1>
    <div class="text-muted small">Select class/section, date, and session. Uses real <code>present</code>, <code>absent</code>, and <code>leave</code> statuses.</div>
  </div>
  <div class="d-flex align-items-center gap-2">
    <button type="button" class="btn btn-sm btn-outline-success" id="btnMarkAllPresent" disabled>
      <i class="bi bi-check-all me-1"></i>Mark All Present
    </button>
    <button type="button" class="btn btn-sm btn-primary" id="btnSaveAttendance" disabled>
      <i class="bi bi-save me-1"></i>Save Attendance
    </button>
  </div>
</div>

<div id="attCalAlert" class="alert alert-warning py-2 px-3 small d-none mb-3"></div>

<div class="card caspa-card mb-3">
  <div class="card-body">
    <div class="row g-3 align-items-end">
      <div class="col-md-4">
        <label for="attClass" class="form-label small fw-semibold">Class &amp; Section</label>
        <select id="attClass" class="form-select form-select-sm"></select>
      </div>
      <div class="col-md-3">
        <label for="attDate" class="form-label small fw-semibold">Date</label>
        <input type="date" id="attDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
      </div>
      <div class="col-md-3">
        <label for="attSession" class="form-label small fw-semibold">Session</label>
        <select id="attSession" class="form-select form-select-sm">
          <option value="morning">Morning</option>
          <option value="afternoon">Afternoon</option>
        </select>
      </div>
      <div class="col-md-2">
        <button type="button" class="btn btn-sm btn-outline-primary w-100" id="btnLoadRoster">Load</button>
      </div>
    </div>
  </div>
</div>

<div class="row g-2 mb-3">
  <div class="col-6 col-sm"><div class="card caspa-card text-center py-2"><div class="small text-muted">Total</div><div class="h5 fw-bold mb-0" id="cntTotal">0</div></div></div>
  <div class="col-6 col-sm"><div class="card caspa-card text-center py-2"><div class="small text-success">Present</div><div class="h5 fw-bold text-success mb-0" id="cntPresent">0</div></div></div>
  <div class="col-6 col-sm"><div class="card caspa-card text-center py-2"><div class="small text-danger">Absent</div><div class="h5 fw-bold text-danger mb-0" id="cntAbsent">0</div></div></div>
  <div class="col-6 col-sm"><div class="card caspa-card text-center py-2"><div class="small text-warning">Leave</div><div class="h5 fw-bold text-warning mb-0" id="cntLeave">0</div></div></div>
  <div class="col-12 col-sm"><div class="card caspa-card text-center py-2"><div class="small text-muted">Unmarked</div><div class="h5 fw-bold mb-0" id="cntUnmarked">0</div></div></div>
</div>

<div class="card caspa-card">
  <div class="card-body p-0" id="attRosterContainer"></div>
</div>

<?php
$inlineJs = <<<JS
(function () {
  var preselectId = {$preselectId};
  var classEl = document.getElementById('attClass');
  var dateEl = document.getElementById('attDate');
  var sessEl = document.getElementById('attSession');
  var markAllBtn = document.getElementById('btnMarkAllPresent');
  var saveBtn = document.getElementById('btnSaveAttendance');
  var rosterEl = document.getElementById('attRosterContainer');
  var calAlert = document.getElementById('attCalAlert');

  var currentStudents = [];
  var statusMap = {};

  function esc(v) { return String(v == null ? '' : v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

  function updateCounters() {
    var p=0, a=0, l=0, u=0;
    currentStudents.forEach(function (s) {
      var st = statusMap[s.student_id] || '';
      if (st === 'present') p++; else if (st === 'absent') a++; else if (st === 'leave') l++; else u++;
    });
    document.getElementById('cntTotal').textContent = currentStudents.length;
    document.getElementById('cntPresent').textContent = p;
    document.getElementById('cntAbsent').textContent = a;
    document.getElementById('cntLeave').textContent = l;
    document.getElementById('cntUnmarked').textContent = u;
  }

  function renderRoster() {
    if (!currentStudents.length) {
      ui.showEmpty(rosterEl, 'No active students found in this class.');
      markAllBtn.disabled = true;
      saveBtn.disabled = true;
      updateCounters();
      return;
    }
    var rows = currentStudents.map(function (s, i) {
      var st = statusMap[s.student_id] || '';
      function btn(val, label, cls) {
        return '<button type="button" class="btn btn-sm ' + (st === val ? 'btn-' + cls : 'btn-outline-' + cls) +
          '" data-sid="' + s.student_id + '" data-st="' + val + '">' + label + '</button>';
      }
      return '<tr><td data-label="#">' + (i+1) + '</td><td data-label="Admission No.">' + esc(s.admission_number || '—') + '</td>' +
        '<td data-label="Student" class="fw-semibold">' + esc(s.student_name) + '</td>' +
        '<td data-label="Status" class="text-md-end"><div class="btn-group btn-group-sm">' +
        btn('present','Present','success') + btn('absent','Absent','danger') + btn('leave','Leave','warning') +
        '</div></td></tr>';
    }).join('');
    rosterEl.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table">' +
      '<thead><tr><th>#</th><th>Admission No.</th><th>Student</th><th class="text-md-end">Status</th></tr></thead><tbody>' + rows + '</tbody></table></div>';
    rosterEl.querySelectorAll('button[data-sid]').forEach(function (b) {
      b.addEventListener('click', function () {
        statusMap[b.getAttribute('data-sid')] = b.getAttribute('data-st');
        renderRoster();
      });
    });
    markAllBtn.disabled = false;
    saveBtn.disabled = false;
    updateCounters();
  }

  function loadRoster() {
    if (!classEl.value) return;
    api.get('/api/attendance/v2_list.php?class_id=' + encodeURIComponent(classEl.value) + '&date=' + encodeURIComponent(dateEl.value) + '&session=' + encodeURIComponent(sessEl.value))
      .done(function (d) {
        var cal = d.calendar || {};
        if (!cal.configured) {
          calAlert.textContent = 'School calendar not set for ' + dateEl.value + '. Admin must mark this date as working before saving.';
          calAlert.classList.remove('d-none');
        } else if (!cal.is_working) {
          calAlert.textContent = 'Non-working day (' + cal.day_type + '). Attendance cannot be saved for this date.';
          calAlert.classList.remove('d-none');
        } else {
          calAlert.classList.add('d-none');
        }
        currentStudents = d.students || [];
        statusMap = {};
        currentStudents.forEach(function (s) { if (s.attendance_status) statusMap[s.student_id] = s.attendance_status; });
        renderRoster();
      })
      .fail(function (err) {
        ui.showError(rosterEl, (err && err.message) ? err.message : 'Unable to load roster.');
      });
  }

  api.get('/api/classes.php').done(function (list) {
    var rows = Array.isArray(list) ? list : (list.classes || []);
    if (!rows.length) {
      classEl.innerHTML = '<option value="">No classes assigned</option>';
      ui.showEmpty(rosterEl, 'No classes assigned yet. Contact the admin.');
      return;
    }
    classEl.innerHTML = rows.map(function (c) {
      var sel = (preselectId && Number(c.id) === preselectId) ? ' selected' : '';
      return '<option value="' + c.id + '"' + sel + '>' + esc(c.name + ' ' + c.section) + '</option>';
    }).join('');
    loadRoster();
  });

  document.getElementById('btnLoadRoster').addEventListener('click', loadRoster);
  classEl.addEventListener('change', loadRoster);
  dateEl.addEventListener('change', loadRoster);
  sessEl.addEventListener('change', loadRoster);
  markAllBtn.addEventListener('click', function () {
    currentStudents.forEach(function (s) { statusMap[s.student_id] = 'present'; });
    renderRoster();
  });
  saveBtn.addEventListener('click', function () {
    var records = [];
    currentStudents.forEach(function (s) { if (statusMap[s.student_id]) records.push({ student_id: Number(s.student_id), status: statusMap[s.student_id] }); });
    if (!records.length) { ui.showToast('Mark at least one student.', 'warning'); return; }
    saveBtn.disabled = true;
    api.post('/api/attendance/v2_save.php', { class_id: Number(classEl.value), date: dateEl.value, session: sessEl.value, records: records })
      .done(function (res) { ui.showToast('Saved ' + res.saved + ' attendance record(s).', 'success'); loadRoster(); })
      .fail(function (err) { ui.showToast((err && err.message) ? err.message : 'Save failed.', 'danger'); saveBtn.disabled = false; });
  });
})();
JS;

require_once ROOT . '/includes/layout_footer.php';
?>
