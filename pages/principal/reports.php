<?php
if (!defined('ROOT')) { define('ROOT', dirname(__DIR__, 2)); }
/**
 * Principal Reports & Analytics (Module E + Executive KPIs)
 * Real SQL KPIs (enrollment, attendance, finance), Subject Indices, and Monthly/Yearly/Grade/Section Attendance Reports.
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT . '/includes/auth.php';
require_role(['principal', 'admin']);

$user       = current_user();
$pageTitle  = 'Reports & Analytics';
$pageRole   = $user['role'];
$activeMenu = 'Reports';

require_once ROOT . '/includes/layout_header.php';
?>

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold mb-1">Reports &amp; Analytics</h1>
    <div class="text-muted small">Executive KPIs, subject performance, and live attendance reports (Monthly, Yearly, Grade-wise, Section-wise).</div>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-2">
    <input type="month" id="rpMonthFilter" class="form-control form-control-sm" style="width:auto;" value="<?= date('Y-m') ?>" aria-label="Filter month">
    <input type="number" id="rpYearFilter" class="form-control form-control-sm" style="width:92px;" value="<?= date('Y') ?>" min="2000" max="2100" aria-label="Filter year">
    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnExportReportsCsv" aria-label="Export CSV">
      <i class="bi bi-download me-1" aria-hidden="true"></i>CSV
    </button>
    <button type="button" class="btn btn-sm btn-outline-primary" onclick="window.print()" aria-label="Print report">
      <i class="bi bi-printer me-1" aria-hidden="true"></i>Print
    </button>
  </div>
</div>

<!-- Executive KPIs (Enrollment, Attendance, Finance) -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-4 col-xl-2"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-muted">Students</div><div class="h5 fw-bold mb-0" id="ekStudents">&mdash;</div></div></div></div>
  <div class="col-6 col-md-4 col-xl-2"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-muted">Active Staff</div><div class="h5 fw-bold mb-0" id="ekTeachers">&mdash;</div><div class="small text-muted" id="ekRatio"></div></div></div></div>
  <div class="col-6 col-md-4 col-xl-2"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-muted">30d Attendance</div><div class="h5 fw-bold mb-0" id="ekAttRate">&mdash;</div></div></div></div>
  <div class="col-6 col-md-4 col-xl-2"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-success">Fees Collected</div><div class="h5 fw-bold text-success mb-0" id="ekCollected">&mdash;</div></div></div></div>
  <div class="col-6 col-md-4 col-xl-2"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-danger">Pending Dues</div><div class="h5 fw-bold text-danger mb-0" id="ekPending">&mdash;</div></div></div></div>
  <div class="col-6 col-md-4 col-xl-2"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-muted">Expenditure</div><div class="h5 fw-bold mb-0" id="ekExp">&mdash;</div></div></div></div>
</div>

<div id="rpCalendarAlert" class="alert alert-warning py-2 px-3 small d-none mb-3" role="alert">
  <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
  <strong>School calendar not set</strong> for the selected period. Configure working days in Admin &rarr; School Calendar.
</div>

<div class="card caspa-card mb-4">
  <div class="card-header bg-transparent pt-3 pb-0 border-bottom-0">
    <ul class="nav nav-tabs" role="tablist">
      <li class="nav-item" role="presentation"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabMonthly" type="button" role="tab">Monthly</button></li>
      <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabYearly" type="button" role="tab">Yearly</button></li>
      <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabGradeWise" type="button" role="tab">Grade-wise</button></li>
      <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabSectionWise" type="button" role="tab">Section-wise</button></li>
    </ul>
  </div>
  <div class="card-body">
    <div class="tab-content">
      <div class="tab-pane fade show active" id="tabMonthly" role="tabpanel">
        <div style="height:260px;"><canvas id="chartMonthly"></canvas></div>
        <div id="tblMonthly" class="mt-3"></div>
      </div>
      <div class="tab-pane fade" id="tabYearly" role="tabpanel">
        <div style="height:260px;"><canvas id="chartYearly"></canvas></div>
        <div id="tblYearly" class="mt-3"></div>
      </div>
      <div class="tab-pane fade" id="tabGradeWise" role="tabpanel">
        <div style="height:260px;"><canvas id="chartGrade"></canvas></div>
        <div id="tblGrade" class="mt-3"></div>
      </div>
      <div class="tab-pane fade" id="tabSectionWise" role="tabpanel">
        <div id="tblSection"></div>
      </div>
    </div>
  </div>
</div>

<!-- Subject Performance Indices -->
<div class="card caspa-card">
  <div class="card-header bg-transparent py-3">
    <h2 class="h6 fw-bold mb-0"><i class="bi bi-award me-2 text-primary" aria-hidden="true"></i>Subject Performance Indices</h2>
  </div>
  <div class="card-body p-0" id="rpSubjectsContainer"></div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<?php
$inlineJs = <<<'JS'
(function () {
  var css = getComputedStyle(document.documentElement);
  var cBlue   = css.getPropertyValue('--brand-blue').trim();
  var cNavy   = css.getPropertyValue('--brand-navy').trim();
  var cPurple = css.getPropertyValue('--brand-purple').trim();

  var charts = {};
  var exportData = [];

  function esc(v) { return String(v == null ? '' : v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
  function fmtPct(v) { return v == null ? '—' : Number(v).toFixed(1) + '%'; }
  function money(v) { return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

  function renderTable(targetId, headers, rowsHtml, emptyMsg) {
    var el = document.getElementById(targetId);
    if (!rowsHtml) { ui.showEmpty(el, emptyMsg); return; }
    el.innerHTML = '<div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 caspa-table caspa-mobile-table">' +
      '<thead><tr>' + headers.map(function (h) { return '<th>' + h + '</th>'; }).join('') + '</tr></thead>' +
      '<tbody>' + rowsHtml + '</tbody></table></div>';
  }

  function drawChart(key, canvasId, type, labels, values, color) {
    var cv = document.getElementById(canvasId);
    if (!cv || !window.Chart) return;
    if (charts[key]) charts[key].destroy();
    charts[key] = new Chart(cv, {
      type: type,
      data: { labels: labels, datasets: [{ label: 'Attendance %', data: values, borderColor: color, backgroundColor: color, tension: 0.25, fill: false }] },
      options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, max: 100 } } }
    });
  }

  function loadExecutiveKpis() {
    var subjEl = document.getElementById('rpSubjectsContainer');
    api.get('/api/principal/reports.php').done(function (d) {
      var k = d.kpis || {};
      document.getElementById('ekStudents').textContent  = k.student_count != null ? k.student_count : '—';
      document.getElementById('ekTeachers').textContent  = k.teacher_count != null ? k.teacher_count : '—';
      document.getElementById('ekRatio').textContent     = k.student_teacher_ratio ? 'Ratio ' + k.student_teacher_ratio : '';
      document.getElementById('ekAttRate').textContent   = k.attendance_rate != null ? fmtPct(k.attendance_rate) : '—';
      document.getElementById('ekCollected').textContent = money(k.fees_collected);
      document.getElementById('ekPending').textContent   = money(k.fees_pending);
      document.getElementById('ekExp').textContent       = money(k.expenditure);

      var subs = d.subject_indices || [];
      if (!subs.length) {
        ui.showEmpty(subjEl, 'No marks recorded yet.');
      } else {
        subjEl.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table">' +
          '<thead><tr><th>Subject</th><th>Code</th><th>Candidates</th><th>Average</th><th>Pass Rate</th></tr></thead><tbody>' +
          subs.map(function (s) {
            return '<tr><td data-label="Subject" class="fw-semibold">' + esc(s.subject_name) + '</td>' +
              '<td data-label="Code">' + esc(s.subject_code || '—') + '</td>' +
              '<td data-label="Candidates">' + esc(s.candidates) + '</td>' +
              '<td data-label="Average">' + fmtPct(s.average_pct) + '</td>' +
              '<td data-label="Pass Rate">' + fmtPct(s.pass_rate) + '</td></tr>';
          }).join('') + '</tbody></table></div>';
      }
    });
  }

  function loadReports() {
    var month = document.getElementById('rpMonthFilter').value;
    var year  = document.getElementById('rpYearFilter').value;
    api.get('/api/attendance/reports.php?month=' + encodeURIComponent(month) + '&year=' + encodeURIComponent(year))
      .done(function (d) {
        var alertEl = document.getElementById('rpCalendarAlert');
        if (!d.calendar_set_month && !d.calendar_set_year) alertEl.classList.remove('d-none');
        else alertEl.classList.add('d-none');

        var mRows = d.monthly || [];
        exportData = mRows.map(function (r) { return [r.date, r.present, r.absent, r.leave, r.total, r.rate == null ? '' : r.rate]; });
        drawChart('monthly', 'chartMonthly', 'line', mRows.map(function (r) { return r.date; }), mRows.map(function (r) { return r.rate; }), cBlue);
        renderTable('tblMonthly', ['Date', 'Present', 'Absent', 'Leave', 'Total Sessions', 'Rate'],
          mRows.map(function (r) {
            return '<tr><td data-label="Date">' + esc(r.date) + '</td><td data-label="Present" class="text-success">' + r.present +
              '</td><td data-label="Absent" class="text-danger">' + r.absent + '</td><td data-label="Leave" class="text-warning">' + r.leave +
              '</td><td data-label="Total">' + r.total + '</td><td data-label="Rate" class="fw-semibold">' + fmtPct(r.rate) + '</td></tr>';
          }).join(''),
          d.calendar_set_month ? 'No attendance recorded for this month.' : 'School calendar not set for this month.'
        );

        var yRows = d.yearly || [];
        drawChart('yearly', 'chartYearly', 'bar', yRows.map(function (r) { return r.month; }), yRows.map(function (r) { return r.rate; }), cPurple);
        renderTable('tblYearly', ['Month', 'Present', 'Absent', 'Leave', 'Total Sessions', 'Rate'],
          yRows.map(function (r) {
            return '<tr><td data-label="Month">' + esc(r.month) + '</td><td data-label="Present" class="text-success">' + r.present +
              '</td><td data-label="Absent" class="text-danger">' + r.absent + '</td><td data-label="Leave" class="text-warning">' + r.leave +
              '</td><td data-label="Total">' + r.total + '</td><td data-label="Rate" class="fw-semibold">' + fmtPct(r.rate) + '</td></tr>';
          }).join(''),
          d.calendar_set_year ? 'No attendance recorded for this year.' : 'School calendar not set for this year.'
        );

        var gRows = d.grade_wise || [];
        drawChart('grade', 'chartGrade', 'bar', gRows.map(function (r) { return r.grade; }), gRows.map(function (r) { return r.rate; }), cNavy);
        renderTable('tblGrade', ['Grade', 'Present', 'Absent', 'Leave', 'Total Sessions', 'Rate'],
          gRows.map(function (r) {
            return '<tr><td data-label="Grade" class="fw-semibold">' + esc(r.grade) + '</td><td data-label="Present" class="text-success">' + r.present +
              '</td><td data-label="Absent" class="text-danger">' + r.absent + '</td><td data-label="Leave" class="text-warning">' + r.leave +
              '</td><td data-label="Total">' + r.total + '</td><td data-label="Rate" class="fw-semibold">' + fmtPct(r.rate) + '</td></tr>';
          }).join(''),
          'No grade-wise records for this month.'
        );

        var sRows = d.section_wise || [];
        renderTable('tblSection', ['Grade &amp; Section', 'Present', 'Absent', 'Leave', 'Total Sessions', 'Rate'],
          sRows.map(function (r) {
            return '<tr><td data-label="Class" class="fw-semibold">' + esc(r.grade + ' ' + r.section) + '</td><td data-label="Present" class="text-success">' + r.present +
              '</td><td data-label="Absent" class="text-danger">' + r.absent + '</td><td data-label="Leave" class="text-warning">' + r.leave +
              '</td><td data-label="Total">' + r.total + '</td><td data-label="Rate" class="fw-semibold">' + fmtPct(r.rate) + '</td></tr>';
          }).join(''),
          'No section-wise records for this month.'
        );
      })
      .fail(function (err) {
        if (window.ui && ui.showToast) ui.showToast((err && err.message) ? err.message : 'Unable to load reports.', 'danger');
      });
  }

  document.getElementById('rpMonthFilter').addEventListener('change', loadReports);
  document.getElementById('rpYearFilter').addEventListener('change', loadReports);
  document.getElementById('btnExportReportsCsv').addEventListener('click', function () {
    var csv = 'Date,Present,Absent,Leave,Total,Rate\n' + exportData.map(function (r) { return r.join(','); }).join('\n');
    var a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' }));
    a.download = 'attendance_report_' + document.getElementById('rpMonthFilter').value + '.csv';
    a.click();
  });

  loadExecutiveKpis();
  loadReports();
})();
JS;

require_once ROOT . '/includes/layout_footer.php';
?>
