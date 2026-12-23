<?php
if (!defined('ROOT')) { define('ROOT', dirname(__DIR__, 2)); }
/**
 * Shared Attendance Overview & Drill-Down (Principal & Admin).
 * Defaults to latest month with attendance data, includes trend chart,
 * Grade -> Section -> Student drill-down, Grade/Section summaries, and Jump to latest data.
 */
$user       = current_user();
$pageTitle  = 'Attendance Overview';
$pageRole   = $user['role'];
$activeMenu = 'Attendance';

require_once ROOT . '/includes/layout_header.php';
?>

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold mb-1">Attendance Overview</h1>
    <div class="text-muted small">Read-only Grade &rarr; Section &rarr; Student drill-down from <code>student_attendance</code>.</div>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-2">
    <input type="date" id="ovFrom" class="form-control form-control-sm" style="width:auto;" value="" aria-label="From date">
    <input type="date" id="ovTo" class="form-control form-control-sm" style="width:auto;" value="" aria-label="To date">
    <select id="ovSession" class="form-select form-select-sm" style="width:auto;" aria-label="Session">
      <option value="all">All Sessions</option>
      <option value="morning">Morning</option>
      <option value="afternoon">Afternoon</option>
    </select>
    <button type="button" class="btn btn-sm btn-primary" id="ovRefreshBtn" aria-label="Refresh"><i class="bi bi-arrow-clockwise"></i></button>
    <button type="button" class="btn btn-sm btn-outline-secondary" id="ovCsvBtn"><i class="bi bi-download me-1"></i>CSV</button>
    <button type="button" class="btn btn-sm btn-outline-primary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>
  </div>
</div>

<div id="ovCalAlert" class="alert alert-warning py-2 px-3 small d-none mb-3">
  <i class="bi bi-exclamation-triangle me-1"></i><strong>School calendar not set</strong> for the selected date range.
</div>

<div id="ovEmptyDataAlert" class="alert alert-info py-2 px-3 small d-none mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
  <span id="ovEmptyDataText">No attendance records in this date range.</span>
  <button type="button" class="btn btn-sm btn-primary" id="ovJumpLatestBtn">Jump to latest data</button>
</div>

<!-- Totals KPI -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-4 col-xl"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-muted">Attendance %</div><div class="h4 fw-bold mb-0" id="ovRate">&mdash;</div></div></div></div>
  <div class="col-6 col-md-4 col-xl"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-success">Present</div><div class="h4 fw-bold text-success mb-0" id="ovPresent">&mdash;</div></div></div></div>
  <div class="col-6 col-md-4 col-xl"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-danger">Absent</div><div class="h4 fw-bold text-danger mb-0" id="ovAbsent">&mdash;</div></div></div></div>
  <div class="col-6 col-md-4 col-xl"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-warning">Leave</div><div class="h4 fw-bold text-warning mb-0" id="ovLeave">&mdash;</div></div></div></div>
  <div class="col-12 col-md-4 col-xl"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-muted">Unmarked</div><div class="h4 fw-bold mb-0" id="ovUnmarked">&mdash;</div></div></div></div>
</div>

<!-- Trend Chart -->
<div class="card caspa-card mb-4">
  <div class="card-header bg-transparent py-3 d-flex justify-content-between align-items-center">
    <h2 class="h6 fw-bold mb-0">Attendance Trend</h2>
    <span class="small text-muted" id="ovRangeBadge"></span>
  </div>
  <div class="card-body">
    <div style="height:220px;"><canvas id="ovTrendChart"></canvas></div>
  </div>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#pane-drill" type="button">Grade &rarr; Section &rarr; Student</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#pane-grades" type="button">Grade-wise Summary</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#pane-sections" type="button">Section-wise Summary</button></li>
</ul>

<div class="tab-content">
  <div class="tab-pane fade show active" id="pane-drill">
    <nav aria-label="Drill-down breadcrumb" class="mb-3"><ol class="breadcrumb small mb-0" id="drillBreadcrumb"></ol></nav>
    <div class="card caspa-card"><div class="card-body p-0" id="drillContent"></div></div>
  </div>
  <div class="tab-pane fade" id="pane-grades">
    <div class="card caspa-card"><div class="card-body p-0" id="gradesContent"></div></div>
  </div>
  <div class="tab-pane fade" id="pane-sections">
    <div class="card caspa-card"><div class="card-body p-0" id="sectionsContent"></div></div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<?php
$inlineJs = <<<'JS'
(function () {
  var css = getComputedStyle(document.documentElement);
  var cBlue = css.getPropertyValue('--brand-blue').trim();

  var fromEl = document.getElementById('ovFrom');
  var toEl   = document.getElementById('ovTo');
  var sessEl = document.getElementById('ovSession');
  var drillEl = document.getElementById('drillContent');
  var gradesEl = document.getElementById('gradesContent');
  var sectionsEl = document.getElementById('sectionsContent');
  var crumbEl = document.getElementById('drillBreadcrumb');

  var cachedSections = [];
  var cachedGrades = [];
  var availRange = { min_date: null, max_date: null };
  var trendChart = null;
  var drillState = { level: 'grade', grade: null, classId: null, label: null };

  function esc(v) { return String(v == null ? '' : v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
  function rateBadge(rate) {
    if (rate == null || isNaN(rate)) return '<span class="badge bg-light text-muted border">—</span>';
    var r = Number(rate);
    var cls = r >= 90 ? 'success' : (r >= 75 ? 'warning' : 'danger');
    return '<span class="badge bg-' + cls + '-subtle text-' + cls + '">' + r.toFixed(1) + '%</span>';
  }

  function renderBreadcrumb() {
    var html = '<li class="breadcrumb-item"><a href="#" data-level="grade">All Grades</a></li>';
    if (drillState.grade) {
      html += '<li class="breadcrumb-item' + (drillState.level === 'section' ? ' active' : '') + '">' +
        (drillState.level === 'section' ? esc(drillState.grade) : '<a href="#" data-level="section">' + esc(drillState.grade) + '</a>') + '</li>';
    }
    if (drillState.classId) {
      html += '<li class="breadcrumb-item active">' + esc(drillState.label) + '</li>';
    }
    crumbEl.innerHTML = html;
    crumbEl.querySelectorAll('a[data-level]').forEach(function (a) {
      a.addEventListener('click', function (e) {
        e.preventDefault();
        var lv = a.getAttribute('data-level');
        if (lv === 'grade') drillState = { level: 'grade', grade: null, classId: null, label: null };
        else { drillState.level = 'section'; drillState.classId = null; drillState.label = null; }
        renderDrill();
      });
    });
  }

  function renderDrill() {
    renderBreadcrumb();
    if (!cachedSections.length) { ui.showEmpty(drillEl, 'No classes found.'); return; }

    if (drillState.level === 'grade') {
      drillEl.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table">' +
        '<thead><tr><th>Grade</th><th>Sections</th><th>Present</th><th>Absent</th><th>Leave</th><th>Unmarked</th><th>Rate</th><th class="text-end">Action</th></tr></thead><tbody>' +
        cachedGrades.map(function (g) {
          return '<tr><td data-label="Grade" class="fw-semibold">' + esc(g.grade) + '</td><td data-label="Sections">' + g.sections + '</td>' +
            '<td data-label="Present" class="text-success">' + g.present + '</td><td data-label="Absent" class="text-danger">' + g.absent + '</td>' +
            '<td data-label="Leave" class="text-warning">' + g.leave + '</td><td data-label="Unmarked">' + g.unmarked + '</td>' +
            '<td data-label="Rate">' + rateBadge(g.rate) + '</td>' +
            '<td data-label="Action" class="text-end"><button class="btn btn-sm btn-outline-primary" data-open-grade="' + esc(g.grade) + '">Sections <i class="bi bi-chevron-right"></i></button></td></tr>';
        }).join('') + '</tbody></table></div>';
      drillEl.querySelectorAll('[data-open-grade]').forEach(function (b) {
        b.addEventListener('click', function () {
          drillState = { level: 'section', grade: b.getAttribute('data-open-grade'), classId: null, label: null };
          renderDrill();
        });
      });
    } else if (drillState.level === 'section') {
      var list = cachedSections.filter(function (s) { return s.class_name === drillState.grade; });
      drillEl.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table">' +
        '<thead><tr><th>Section</th><th>Class Teacher</th><th>Present</th><th>Absent</th><th>Leave</th><th>Unmarked</th><th>Rate</th><th class="text-end">Action</th></tr></thead><tbody>' +
        list.map(function (s) {
          var lbl = s.class_name + ' ' + s.class_section;
          return '<tr><td data-label="Section" class="fw-semibold">' + esc(lbl) + '</td><td data-label="Teacher">' + esc(s.teacher_name) + '</td>' +
            '<td data-label="Present" class="text-success">' + s.present + '</td><td data-label="Absent" class="text-danger">' + s.absent + '</td>' +
            '<td data-label="Leave" class="text-warning">' + s.leave + '</td><td data-label="Unmarked">' + s.unmarked + '</td>' +
            '<td data-label="Rate">' + rateBadge(s.rate) + '</td>' +
            '<td data-label="Action" class="text-end"><button class="btn btn-sm btn-outline-primary" data-open-cls="' + s.class_id + '" data-label="' + esc(lbl) + '">Students <i class="bi bi-chevron-right"></i></button></td></tr>';
        }).join('') + '</tbody></table></div>';
      drillEl.querySelectorAll('[data-open-cls]').forEach(function (b) {
        b.addEventListener('click', function () {
          drillState.level = 'student';
          drillState.classId = b.getAttribute('data-open-cls');
          drillState.label = b.getAttribute('data-label');
          renderDrill();
        });
      });
    } else if (drillState.level === 'student') {
      if (window.ui && ui.showSkeleton) ui.showSkeleton(drillEl, 5);
      var sess = sessEl.value === 'all' ? 'morning' : sessEl.value;
      api.get('/api/attendance/v2_list.php?class_id=' + encodeURIComponent(drillState.classId) + '&date=' + encodeURIComponent(toEl.value) + '&session=' + encodeURIComponent(sess))
        .done(function (d) {
          var stus = d.students || [];
          if (!stus.length) { ui.showEmpty(drillEl, 'No active students in this section.'); return; }
          drillEl.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table">' +
            '<thead><tr><th>#</th><th>Admission No.</th><th>Student</th><th>Status (' + esc(toEl.value + ' / ' + sess) + ')</th></tr></thead><tbody>' +
            stus.map(function (s, i) {
              var st = s.attendance_status || 'unmarked';
              var cls = st === 'present' ? 'success' : (st === 'absent' ? 'danger' : (st === 'leave' ? 'warning' : 'secondary'));
              return '<tr><td data-label="#">' + (i + 1) + '</td><td data-label="Adm No.">' + esc(s.admission_number || '—') + '</td>' +
                '<td data-label="Student" class="fw-semibold">' + esc(s.student_name) + '</td>' +
                '<td data-label="Status"><span class="badge bg-' + cls + '-subtle text-' + cls + '">' + esc(st) + '</span></td></tr>';
            }).join('') + '</tbody></table></div>';
        });
    }
  }

  function renderSummaries() {
    if (!cachedGrades.length) ui.showEmpty(gradesEl, 'No grade records.');
    else {
      gradesEl.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table">' +
        '<thead><tr><th>Grade</th><th>Sections</th><th>Present</th><th>Absent</th><th>Leave</th><th>Unmarked</th><th>Rate</th></tr></thead><tbody>' +
        cachedGrades.map(function (g) {
          return '<tr><td data-label="Grade" class="fw-semibold">' + esc(g.grade) + '</td><td data-label="Sections">' + g.sections + '</td>' +
            '<td data-label="Present" class="text-success">' + g.present + '</td><td data-label="Absent" class="text-danger">' + g.absent + '</td>' +
            '<td data-label="Leave" class="text-warning">' + g.leave + '</td><td data-label="Unmarked">' + g.unmarked + '</td>' +
            '<td data-label="Rate">' + rateBadge(g.rate) + '</td></tr>';
        }).join('') + '</tbody></table></div>';
    }
    if (!cachedSections.length) ui.showEmpty(sectionsEl, 'No section records.');
    else {
      sectionsEl.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table">' +
        '<thead><tr><th>Class &amp; Section</th><th>Teacher</th><th>Present</th><th>Absent</th><th>Leave</th><th>Unmarked</th><th>Rate</th></tr></thead><tbody>' +
        cachedSections.map(function (s) {
          return '<tr><td data-label="Class" class="fw-semibold">' + esc(s.class_name + ' ' + s.class_section) + '</td><td data-label="Teacher">' + esc(s.teacher_name) + '</td>' +
            '<td data-label="Present" class="text-success">' + s.present + '</td><td data-label="Absent" class="text-danger">' + s.absent + '</td>' +
            '<td data-label="Leave" class="text-warning">' + s.leave + '</td><td data-label="Unmarked">' + s.unmarked + '</td>' +
            '<td data-label="Rate">' + rateBadge(s.rate) + '</td></tr>';
        }).join('') + '</tbody></table></div>';
    }
  }

  function loadOverview(useDefault) {
    var qs = useDefault
      ? '?session=' + encodeURIComponent(sessEl.value)
      : '?from=' + encodeURIComponent(fromEl.value) + '&to=' + encodeURIComponent(toEl.value) + '&session=' + encodeURIComponent(sessEl.value);

    api.get('/api/attendance/overview.php' + qs)
      .done(function (d) {
        if (!fromEl.value) fromEl.value = d.from;
        if (!toEl.value)   toEl.value   = d.to;
        availRange = d.available_range || {};
        document.getElementById('ovRangeBadge').textContent = d.from + ' to ' + d.to + ' (' + d.working_days + ' working days)';

        var calAlert = document.getElementById('ovCalAlert');
        if (!d.calendar_set) calAlert.classList.remove('d-none'); else calAlert.classList.add('d-none');

        var t = d.totals || {};
        var emptyAlert = document.getElementById('ovEmptyDataAlert');
        if ((t.records || 0) === 0 && availRange.max_date) {
          document.getElementById('ovEmptyDataText').textContent =
            'No attendance records in this range. Available data: ' + availRange.min_date + ' to ' + availRange.max_date + '.';
          emptyAlert.classList.remove('d-none');
        } else {
          emptyAlert.classList.add('d-none');
        }

        document.getElementById('ovRate').textContent     = t.rate != null ? Number(t.rate).toFixed(1) + '%' : '—';
        document.getElementById('ovPresent').textContent  = t.present != null ? t.present : '0';
        document.getElementById('ovAbsent').textContent   = t.absent != null ? t.absent : '0';
        document.getElementById('ovLeave').textContent    = t.leave != null ? t.leave : '0';
        document.getElementById('ovUnmarked').textContent = t.unmarked != null ? t.unmarked : '0';

        var trend = (d.trend || []).filter(function (x) { return x.records > 0; });
        var cv = document.getElementById('ovTrendChart');
        if (cv && window.Chart) {
          if (trendChart) trendChart.destroy();
          trendChart = new Chart(cv, {
            type: 'line',
            data: {
              labels: trend.length ? trend.map(function (x) { return x.date; }) : ['No data'],
              datasets: [{ label: 'Attendance %', data: trend.length ? trend.map(function (x) { return x.rate; }) : [0], borderColor: cBlue, backgroundColor: cBlue, tension: 0.25, fill: false }]
            },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, max: 100 } } }
          });
        }

        cachedSections = d.periods || [];
        cachedGrades   = d.grade_summary || [];
        drillState = { level: 'grade', grade: null, classId: null, label: null };
        renderDrill();
        renderSummaries();
      });
  }

  document.getElementById('ovRefreshBtn').addEventListener('click', function () { loadOverview(false); });
  [fromEl, toEl, sessEl].forEach(function (el) { el.addEventListener('change', function () { loadOverview(false); }); });
  document.getElementById('ovJumpLatestBtn').addEventListener('click', function () {
    fromEl.value = ''; toEl.value = '';
    loadOverview(true);
  });
  document.getElementById('ovCsvBtn').addEventListener('click', function () {
    var csv = 'Class,Section,Teacher,Present,Absent,Leave,Unmarked,Rate\n' +
      cachedSections.map(function (s) { return [s.class_name, s.class_section, s.teacher_name, s.present, s.absent, s.leave, s.unmarked, s.rate == null ? '' : s.rate].join(','); }).join('\n');
    var a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' }));
    a.download = 'attendance_overview_' + fromEl.value + '_to_' + toEl.value + '.csv';
    a.click();
  });

  loadOverview(true);
})();
JS;

require_once ROOT . '/includes/layout_footer.php';
?>
