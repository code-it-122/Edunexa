<?php
if (!defined('ROOT')) { define('ROOT', dirname(__DIR__, 2)); }
/**
 * Admin School Calendar (Step 4)
 * Month grid showing working days, holidays, weekends, exams, and events,
 * with add/edit and a "Mark Weekends as Holidays" helper (asks confirmation).
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT . '/includes/auth.php';
require_role('admin');

$pageTitle  = 'School Calendar';
$pageRole   = 'admin';
$activeMenu = 'School Calendar';

require_once ROOT . '/includes/layout_header.php';
?>

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold mb-1">School Calendar</h1>
    <div class="text-muted small">Click any date in the month grid to edit it. Attendance can only be marked on <code>working</code> or <code>exam</code> days.</div>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-2">
    <input type="month" id="calMonth" class="form-control form-control-sm" style="width:auto;" value="<?= date('Y-m') ?>" aria-label="Select calendar month">
    <button type="button" id="btnMarkWeekends" class="btn btn-sm btn-outline-warning">
      <i class="bi bi-calendar-x me-1"></i>Mark Weekends as Holidays
    </button>
  </div>
</div>

<div class="card caspa-card mb-4">
  <div class="card-body">
    <form id="calForm" class="row g-2 align-items-end">
      <div class="col-md-3">
        <label class="form-label small fw-semibold" for="calDate">Date</label>
        <input type="date" id="calDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
      </div>
      <div class="col-md-3">
        <label class="form-label small fw-semibold" for="calType">Day Type</label>
        <select id="calType" class="form-select form-select-sm">
          <option value="working">Working Day</option>
          <option value="holiday">Holiday</option>
          <option value="weekend">Weekend</option>
          <option value="exam">Exam Day</option>
          <option value="event">Event</option>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label small fw-semibold" for="calLabel">Label (optional)</label>
        <input type="text" id="calLabel" class="form-control form-control-sm" placeholder="e.g., Independence Day">
      </div>
      <div class="col-md-2">
        <button type="submit" class="btn btn-sm btn-primary w-100">Save Day</button>
      </div>
    </form>
  </div>
</div>

<!-- Month Grid -->
<div class="card caspa-card mb-4">
  <div class="card-header bg-transparent py-3 d-flex justify-content-between align-items-center">
    <h2 class="h6 fw-bold mb-0">Month Grid</h2>
    <div class="small text-muted">Click a cell to populate the editor above</div>
  </div>
  <div class="card-body p-2" id="calGridWrap"></div>
</div>

<!-- List View -->
<div class="card caspa-card">
  <div class="card-header bg-transparent py-3"><h2 class="h6 fw-bold mb-0">Configured Days</h2></div>
  <div class="card-body p-0" id="calDaysContainer"></div>
</div>

<?php
$inlineJs = <<<'JS'
(function () {
  function esc(v) { return String(v == null ? '' : v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

  function renderGrid(month, days) {
    var map = {};
    days.forEach(function (d) { map[d.calendar_date] = d; });
    var parts = month.split('-');
    var y = Number(parts[0]), m = Number(parts[1]) - 1;
    var firstDow = new Date(y, m, 1).getDay(); // 0=Sun
    var totalDays = new Date(y, m + 1, 0).getDate();

    var html = '<div class="table-responsive"><table class="table table-bordered table-sm mb-0 text-center" style="table-layout:fixed;">' +
      '<thead><tr><th>Sun</th><th>Mon</th><th>Tue</th><th>Wed</th><th>Thu</th><th>Fri</th><th>Sat</th></tr></thead><tbody><tr>';
    for (var b = 0; b < firstDow; b++) html += '<td class="bg-light"></td>';

    for (var day = 1; day <= totalDays; day++) {
      if ((firstDow + day - 1) % 7 === 0 && day > 1) html += '</tr><tr>';
      var dt = month + '-' + String(day).padStart(2, '0');
      var info = map[dt] || null;
      var cls = !info ? 'text-muted'
        : (info.day_type === 'working' ? 'bg-success-subtle text-success'
        : (info.day_type === 'exam' ? 'bg-primary-subtle text-primary'
        : (info.day_type === 'holiday' || info.day_type === 'weekend' ? 'bg-warning-subtle text-warning' : 'bg-info-subtle text-info')));
      html += '<td class="p-2 align-top cal-grid-cell ' + cls + '" style="cursor:pointer;height:74px;" data-dt="' + dt + '" data-type="' + (info ? esc(info.day_type) : 'working') + '" data-lbl="' + (info ? esc(info.label || '') : '') + '">' +
        '<div class="fw-bold small">' + day + '</div>' +
        '<div style="font-size:11px;" class="text-truncate">' + (info ? esc(info.day_type) : 'unset') + '</div>' +
        (info && info.label ? '<div style="font-size:10px;" class="text-truncate">' + esc(info.label) + '</div>' : '') +
      '</td>';
    }
    var rem = (firstDow + totalDays) % 7;
    if (rem !== 0) for (var e = rem; e < 7; e++) html += '<td class="bg-light"></td>';
    html += '</tr></tbody></table></div>';
    var wrap = document.getElementById('calGridWrap');
    wrap.innerHTML = html;

    wrap.querySelectorAll('.cal-grid-cell').forEach(function (cell) {
      cell.addEventListener('click', function () {
        document.getElementById('calDate').value  = cell.getAttribute('data-dt');
        document.getElementById('calType').value  = cell.getAttribute('data-type');
        document.getElementById('calLabel').value = cell.getAttribute('data-lbl');
      });
    });
  }

  function load() {
    var m = document.getElementById('calMonth').value;
    var el = document.getElementById('calDaysContainer');
    api.get('/api/attendance/calendar.php?month=' + encodeURIComponent(m)).done(function (d) {
      var days = d.days || [];
      renderGrid(m, days);
      if (!days.length) {
        ui.showEmpty(el, 'School calendar not set for this month.');
        return;
      }
      el.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table">' +
        '<thead><tr><th>Date</th><th>Type</th><th>Label</th><th>Source</th></tr></thead><tbody>' +
        days.map(function (r) {
          var cls = (r.day_type === 'working' || r.day_type === 'exam') ? 'success' : 'secondary';
          return '<tr><td data-label="Date">' + esc(r.calendar_date) + '</td>' +
            '<td data-label="Type"><span class="badge bg-' + cls + '-subtle text-' + cls + '">' + esc(r.day_type) + '</span></td>' +
            '<td data-label="Label">' + esc(r.label || '—') + '</td>' +
            '<td data-label="Source">' + (Number(r.is_demo) === 1 ? '<span class="badge badge-awaiting">DEMO</span>' : 'Official') + '</td></tr>';
        }).join('') + '</tbody></table></div>';
    });
  }

  document.getElementById('calMonth').addEventListener('change', load);
  document.getElementById('calForm').addEventListener('submit', function (e) {
    e.preventDefault();
    api.post('/api/attendance/calendar.php', {
      calendar_date: document.getElementById('calDate').value,
      day_type: document.getElementById('calType').value,
      label: document.getElementById('calLabel').value
    }).done(function () {
      ui.showToast('Calendar day saved.', 'success');
      load();
    }).fail(function (err) {
      ui.showToast((err && err.message) ? err.message : 'Save failed.', 'danger');
    });
  });

  document.getElementById('btnMarkWeekends').addEventListener('click', function () {
    var m = document.getElementById('calMonth').value;
    if (!confirm('Mark all Saturdays and Sundays in ' + m + ' as holidays?')) return;
    api.post('/api/attendance/calendar.php', { action: 'mark_weekends', month: m })
      .done(function (res) {
        ui.showToast('Marked ' + res.marked + ' weekend day(s) as holidays.', 'success');
        load();
      })
      .fail(function (err) {
        ui.showToast((err && err.message) ? err.message : 'Operation failed.', 'danger');
      });
  });

  load();
})();
JS;

require_once ROOT . '/includes/layout_footer.php';
?>
