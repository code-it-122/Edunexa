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

$pageTitle  = 'My Timetable';
$pageRole   = 'teacher';
$activeMenu = 'Timetable';

require_once ROOT . '/includes/layout_header.php';
?>
<div class="mb-3">
  <h1 class="h4 mb-0">My Timetable</h1>
  <div class="text-muted small">Your weekly teaching schedule. Timetables are set up by school administration.</div>
</div>

<div id="clashAlert" class="alert alert-danger d-none" role="alert">
  Some of your periods overlap. Please ask the Academic Head or Admin to correct the timetable.
</div>

<div class="card mb-4">
  <div class="card-header"><strong>Today's Classes</strong> <span class="text-muted small" id="todayLabel"></span></div>
  <div class="card-body" id="todayList">Loading...</div>
</div>

<div class="card">
  <div class="card-header"><strong>Weekly Schedule</strong></div>
  <div class="table-responsive">
    <table class="table table-bordered align-middle mb-0" id="weekGrid">
      <thead></thead>
      <tbody></tbody>
    </table>
  </div>
</div>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var DAYS = {1: 'Monday', 2: 'Tuesday', 3: 'Wednesday', 4: 'Thursday', 5: 'Friday', 6: 'Saturday', 7: 'Sunday'};

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
    });
  }
  function hm(t) { return String(t || '').substring(0, 5); }

  function renderToday(d) {
    document.getElementById('todayLabel').textContent = '- ' + (DAYS[d.today_day] || '') + ', ' + d.today;
    var box = document.getElementById('todayList');
    if (!d.today_slots.length) {
      box.innerHTML = '<div class="text-muted">No classes scheduled for today.</div>';
      return;
    }
    box.innerHTML = '<div class="row g-3">' + d.today_slots.map(function (s) {
      var badge = s.attendance_marked
        ? '<span class="badge bg-success">Attendance marked</span>'
        : '<span class="badge bg-warning text-dark">Attendance pending</span>';
      return '<div class="col-12 col-md-6 col-xl-4"><div class="card h-100"><div class="card-body">' +
        '<div class="d-flex justify-content-between"><strong>Period ' + s.period_no + '</strong>' +
        '<span class="text-muted small">' + hm(s.start_time) + ' - ' + hm(s.end_time) + '</span></div>' +
        '<div class="mt-1">' + esc(s.subject_name) + '</div>' +
        '<div class="text-muted small">' + esc(s.class_name) + ' ' + esc(s.section) + (s.room ? ' - ' + esc(s.room) : '') + '</div>' +
        '<div class="mt-2 d-flex justify-content-between align-items-center">' + badge +
        '<a class="btn btn-outline-primary btn-sm" href="attendance.php?class_subject_id=' + s.class_subject_id +
        '&date=' + encodeURIComponent(d.today) + '">Mark Attendance</a></div>' +
        (s.clash ? '<div class="mt-2"><span class="badge bg-danger">Time clash</span></div>' : '') +
        '</div></div></div>';
    }).join('') + '</div>';
  }

  function renderGrid(d) {
    var thead = document.querySelector('#weekGrid thead');
    var tbody = document.querySelector('#weekGrid tbody');
    if (!d.slots.length) {
      thead.innerHTML = '';
      tbody.innerHTML = '<tr><td class="text-muted">No timetable entries have been assigned to you yet.</td></tr>';
      return;
    }
    var days = [1, 2, 3, 4, 5];
    var hasSat = d.slots.some(function (s) { return s.day_of_week === 6; });
    var hasSun = d.slots.some(function (s) { return s.day_of_week === 7; });
    if (hasSat) { days.push(6); }
    if (hasSun) { days.push(7); }

    var periods = {};
    d.slots.forEach(function (s) {
      if (!periods[s.period_no]) { periods[s.period_no] = hm(s.start_time) + ' - ' + hm(s.end_time); }
    });
    var periodNos = Object.keys(periods).map(Number).sort(function (a, b) { return a - b; });

    thead.innerHTML = '<tr><th style="width:110px">Period</th>' + days.map(function (day) {
      return '<th class="' + (day === d.today_day ? 'table-primary' : '') + '">' + DAYS[day] + '</th>';
    }).join('') + '</tr>';

    tbody.innerHTML = periodNos.map(function (p) {
      return '<tr><th class="small">P' + p + '<div class="text-muted fw-normal">' + periods[p] + '</div></th>' +
        days.map(function (day) {
          var cell = d.slots.filter(function (s) { return s.day_of_week === day && s.period_no === p; });
          var html = cell.map(function (s) {
            return '<div class="mb-1"><div class="fw-semibold">' + esc(s.subject_name) + '</div>' +
              '<div class="small text-muted">' + esc(s.class_name) + ' ' + esc(s.section) + (s.room ? ' - ' + esc(s.room) : '') + '</div>' +
              (s.clash ? '<span class="badge bg-danger">Clash</span>' : '') + '</div>';
          }).join('');
          return '<td class="' + (day === d.today_day ? 'table-primary' : '') + '">' + html + '</td>';
        }).join('') + '</tr>';
    }).join('');
  }

  api.get('/api/teacher/timetable.php').then(function (d) {
    document.getElementById('clashAlert').classList.toggle('d-none', !d.has_clashes);
    renderToday(d);
    renderGrid(d);
  }).catch(function (err) {
    document.getElementById('todayList').innerHTML = '<div class="text-muted">' + esc(err.message) + '</div>';
    ui.toast(err.message, 'danger');
  });
});
</script>