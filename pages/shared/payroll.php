<?php
if (!defined('ROOT')) { define('ROOT', dirname(__DIR__, 2)); }
/**
 * Shared Payroll & Salary Slips Page (Module D)
 * - Principal: month picker, filters (month, status, staff), search, month totals,
 *   approve draft slips, preview, download PDF, batch PDF for a month.
 * - Admin: all of the above + salary structures, generate, mark paid, void.
 * - Teacher: view/download ONLY own slips (no bank block).
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT . '/includes/auth.php';
require_role(['principal', 'admin', 'teacher']);

$user       = current_user();
$isAdmin    = ($user['role'] === 'admin');
$isMgmt     = in_array($user['role'], ['principal', 'admin'], true);
$pageTitle  = 'Payroll & Salary Slips';
$pageRole   = $user['role'];
$activeMenu = 'Salary Slips';

require_once ROOT . '/includes/layout_header.php';
?>

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold mb-1">Payroll &amp; Salary Slips</h1>
    <div class="text-muted small">Lifecycle: <code>draft &rarr; approved &rarr; paid &rarr; void</code>. Paid slips sync to Finance &rarr; Salaries exactly once.</div>
  </div>
  <?php if ($isMgmt): ?>
  <div class="d-flex gap-2">
    <a href="#" id="btnBatchPdf" target="_blank" class="btn btn-sm btn-outline-primary">
      <i class="bi bi-file-earmark-pdf me-1"></i>Batch PDF (Month)
    </a>
  </div>
  <?php endif; ?>
</div>

<?php if ($isAdmin): ?>
<div class="row g-3 mb-4">
  <div class="col-lg-6">
    <div class="card caspa-card h-100">
      <div class="card-header bg-transparent py-3"><h2 class="h6 fw-bold mb-0">Set Salary Structure</h2></div>
      <div class="card-body">
        <form id="ssForm" class="row g-2">
          <div class="col-md-6"><label class="form-label small fw-semibold">Staff</label><select id="ssStaff" class="form-select form-select-sm" required></select></div>
          <div class="col-md-3"><label class="form-label small fw-semibold">Basic</label><input type="number" step="0.01" id="ssBasic" class="form-control form-control-sm" required></div>
          <div class="col-md-3"><label class="form-label small fw-semibold">Allowance</label><input type="number" step="0.01" id="ssAllow" class="form-control form-control-sm" value="0"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Deduction</label><input type="number" step="0.01" id="ssDed" class="form-control form-control-sm" value="0"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Effective From</label><input type="date" id="ssEff" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
          <div class="col-md-4 d-flex align-items-end"><button type="submit" class="btn btn-sm btn-primary w-100">Save Structure</button></div>
        </form>
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="card caspa-card h-100">
      <div class="card-header bg-transparent py-3"><h2 class="h6 fw-bold mb-0">Generate Monthly Slip</h2></div>
      <div class="card-body">
        <form id="genSlipForm" class="row g-2 align-items-end">
          <div class="col-md-5"><label class="form-label small fw-semibold">Staff</label><select id="gsStaff" class="form-select form-select-sm" required></select></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Month</label><input type="month" id="gsMonth" class="form-control form-control-sm" value="<?= date('Y-m') ?>" required></div>
          <div class="col-md-3"><button type="submit" class="btn btn-sm btn-primary w-100">Generate</button></div>
        </form>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($isMgmt): ?>
<!-- Filters & Search -->
<div class="card caspa-card mb-3">
  <div class="card-body">
    <div class="row g-2 align-items-end">
      <div class="col-6 col-md-2">
        <label class="form-label small fw-semibold" for="prMonthFilter">Month</label>
        <input type="month" id="prMonthFilter" class="form-control form-control-sm" value="">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small fw-semibold" for="prStatusFilter">Status</label>
        <select id="prStatusFilter" class="form-select form-select-sm">
          <option value="">All Statuses</option>
          <option value="draft">Draft</option>
          <option value="approved">Approved</option>
          <option value="paid">Paid</option>
          <option value="void">Void</option>
        </select>
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small fw-semibold" for="prStaffFilter">Staff</label>
        <select id="prStaffFilter" class="form-select form-select-sm"><option value="">All Staff</option></select>
      </div>
      <div class="col-6 col-md-4">
        <label class="form-label small fw-semibold" for="prSearch">Search</label>
        <input type="text" id="prSearch" class="form-control form-control-sm" placeholder="Name, ID, slip no, designation...">
      </div>
      <div class="col-12 col-md-1">
        <button type="button" id="prClearBtn" class="btn btn-sm btn-outline-secondary w-100">Reset</button>
      </div>
    </div>
  </div>
</div>

<!-- Month / Filtered Totals -->
<div class="row g-3 mb-3">
  <div class="col-6 col-md-3"><div class="card caspa-card h-100"><div class="card-body py-2"><div class="small text-muted">Slips (Non-Void)</div><div class="h5 fw-bold mb-0" id="prTotCount">0</div></div></div></div>
  <div class="col-6 col-md-3"><div class="card caspa-card h-100"><div class="card-body py-2"><div class="small text-muted">Total Basic</div><div class="h5 fw-bold mb-0" id="prTotBasic">0.00</div></div></div></div>
  <div class="col-6 col-md-3"><div class="card caspa-card h-100"><div class="card-body py-2"><div class="small text-muted">Allowances / Ded.</div><div class="h6 fw-bold mb-0" id="prTotAdj">0.00 / 0.00</div></div></div></div>
  <div class="col-6 col-md-3"><div class="card caspa-card h-100"><div class="card-body py-2"><div class="small text-success">Net Total (Paid / Pending)</div><div class="h6 fw-bold text-success mb-0" id="prTotNet">0.00</div><div class="small text-muted" id="prPaidVsPend"></div></div></div></div>
</div>

<div class="card caspa-card mb-3">
  <div class="card-header bg-transparent py-2"><h2 class="h6 fw-bold mb-0">Net Payroll &mdash; Last 6 Months</h2></div>
  <div class="card-body py-2"><div style="height:170px;"><canvas id="prTrendChart"></canvas></div></div>
</div>

<div id="prNoStructNote" class="alert alert-info py-2 px-3 small d-none mb-3"></div>
<?php endif; ?>

<div class="card caspa-card">
  <div class="card-body p-0" id="payrollSlipsWrap"></div>
</div>

<!-- Preview Modal -->
<div class="modal fade" id="slipPreviewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title fw-bold">Salary Slip Summary</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body" id="slipPreviewBody"></div>
      <div class="modal-footer"><a href="#" id="slipPreviewPdf" target="_blank" class="btn btn-sm btn-primary"><i class="bi bi-file-earmark-pdf me-1"></i>Open A4 PDF</a></div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<?php
$isAdminJs = $isAdmin ? 'true' : 'false';
$isMgmtJs  = $isMgmt ? 'true' : 'false';
$curMonth  = date('Y-m');
$inlineJs = <<<JS
(function () {
  var css = getComputedStyle(document.documentElement);
  var cBlue = css.getPropertyValue('--brand-blue').trim();
  var isAdmin = {$isAdminJs};
  var isMgmt  = {$isMgmtJs};
  var appUrl  = window.APP_URL || '';
  var allSlips = [];
  var latestMonth = '{$curMonth}';
  var initializedMonth = false;
  var trendChart = null;

  function esc(v) { return String(v == null ? '' : v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
  function money(v) { return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

  function updateBatchLink() {
    var b = document.getElementById('btnBatchPdf');
    if (!b) return;
    var m = (document.getElementById('prMonthFilter') && document.getElementById('prMonthFilter').value) || '{$curMonth}';
    b.href = appUrl + '/api/payroll/batch_pdf.php?month=' + encodeURIComponent(m);
  }

  function renderTable() {
    var wrap = document.getElementById('payrollSlipsWrap');
    var monthF  = isMgmt && document.getElementById('prMonthFilter') ? document.getElementById('prMonthFilter').value : '';
    var statusF = isMgmt && document.getElementById('prStatusFilter') ? document.getElementById('prStatusFilter').value : '';
    var staffF  = isMgmt && document.getElementById('prStaffFilter') ? document.getElementById('prStaffFilter').value : '';
    var q       = isMgmt && document.getElementById('prSearch') ? document.getElementById('prSearch').value.trim().toLowerCase() : '';

    var list = allSlips.filter(function (s) {
      if (monthF && s.pay_month !== monthF) return false;
      if (statusF && s.status !== statusF) return false;
      if (staffF && String(s.staff_id) !== String(staffF)) return false;
      if (q) {
        var hay = [s.staff_name, s.employee_id, s.designation, s.slip_no].join(' ').toLowerCase();
        if (hay.indexOf(q) === -1) return false;
      }
      return true;
    });

    if (isMgmt) {
      var nonVoid = list.filter(function (s) { return s.status !== 'void'; });
      var tBasic = 0, tAllow = 0, tDed = 0, tNet = 0, tPaid = 0, tPend = 0;
      nonVoid.forEach(function (s) {
        var netVal = Number(s.net_amount || 0);
        tBasic += Number(s.basic_amount || 0);
        tAllow += Number(s.total_allowances || 0);
        tDed   += Number(s.total_deductions || 0);
        tNet   += netVal;
        if (s.status === 'paid') tPaid += netVal;
        else tPend += netVal;
      });
      document.getElementById('prTotCount').textContent = nonVoid.length;
      document.getElementById('prTotBasic').textContent = money(tBasic);
      document.getElementById('prTotAdj').textContent   = money(tAllow) + ' / ' + money(tDed);
      document.getElementById('prTotNet').textContent   = money(tNet);
      var ppEl = document.getElementById('prPaidVsPend');
      if (ppEl) ppEl.textContent = 'Paid ' + money(tPaid) + ' · Pending ' + money(tPend);
      updateBatchLink();
    }

    if (!list.length) {
      ui.showEmpty(wrap, monthF ? 'No salary slips found for ' + monthF + '.' : 'No salary slips generated yet.');
      return;
    }

    wrap.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table">' +
      '<thead><tr><th>Slip No.</th><th>Employee</th><th>Emp ID / Desig.</th><th>Month</th>' +
      '<th class="text-end">Basic</th><th class="text-end">Allow.</th><th class="text-end">Ded.</th><th class="text-end">Net</th>' +
      '<th>Status</th><th>Payment</th><th class="text-end">Actions</th></tr></thead><tbody>' +
      list.map(function (s) {
        var cls = s.status === 'paid' ? 'success' : (s.status === 'approved' ? 'primary' : (s.status === 'void' ? 'danger' : 'secondary'));
        var acts = '<button class="btn btn-sm btn-outline-secondary me-1" data-preview="' + s.id + '" title="View"><i class="bi bi-eye"></i></button>';
        acts += '<a class="btn btn-sm btn-outline-primary me-1" target="_blank" href="' + appUrl + '/api/payroll/pdf.php?id=' + s.id + '" title="Download PDF"><i class="bi bi-file-earmark-pdf"></i></a>';
        if (isMgmt && s.status === 'draft') {
          acts += '<button class="btn btn-sm btn-outline-success me-1" data-act="approve_slip" data-id="' + s.id + '">Approve</button>';
        }
        if (isAdmin && (s.status === 'draft' || s.status === 'approved')) {
          acts += '<button class="btn btn-sm btn-success me-1" data-act="mark_paid" data-id="' + s.id + '">Pay</button>';
        }
        if (isAdmin && s.status !== 'void') {
          acts += '<button class="btn btn-sm btn-outline-danger" data-act="void_slip" data-id="' + s.id + '">Void</button>';
        }
        return '<tr>' +
          '<td data-label="Slip No." class="fw-semibold">' + esc(s.slip_no) + '</td>' +
          '<td data-label="Employee">' + esc(s.staff_name) + '</td>' +
          '<td data-label="ID / Desig."><div class="small fw-semibold">' + esc(s.employee_id || '—') + '</div><div class="small text-muted">' + esc(s.designation || '—') + '</div></td>' +
          '<td data-label="Month">' + esc(s.pay_month) + '</td>' +
          '<td data-label="Basic" class="text-end">' + money(s.basic_amount) + '</td>' +
          '<td data-label="Allow." class="text-end">' + money(s.total_allowances) + '</td>' +
          '<td data-label="Ded." class="text-end">' + money(s.total_deductions) + '</td>' +
          '<td data-label="Net" class="text-end fw-bold">' + money(s.net_amount) + '</td>' +
          '<td data-label="Status"><span class="badge bg-' + cls + '-subtle text-' + cls + '">' + esc(s.status) + '</span></td>' +
          '<td data-label="Payment" class="small">' + (s.payment_date ? esc(s.payment_date) + ' (' + esc(s.payment_mode || '') + ')' : '—') + '</td>' +
          '<td data-label="Actions" class="text-end text-nowrap">' + acts + '</td>' +
        '</tr>';
      }).join('') + '</tbody></table></div>';

    wrap.querySelectorAll('button[data-preview]').forEach(function (b) {
      b.addEventListener('click', function () {
        var id = Number(b.getAttribute('data-preview'));
        var s = allSlips.find(function (x) { return Number(x.id) === id; });
        if (!s) return;
        var bankLine = isMgmt ? '<div class="small mt-2"><strong>Bank (Last 4):</strong> ' + (s.account_last4 ? esc((s.bank_name || '') + ' XXXX-' + s.account_last4) : 'Not configured') + '</div>' : '';
        document.getElementById('slipPreviewBody').innerHTML =
          '<div><strong>Slip:</strong> ' + esc(s.slip_no) + ' (' + esc(s.pay_month) + ')</div>' +
          '<div><strong>Staff:</strong> ' + esc(s.staff_name) + ' &mdash; ' + esc(s.employee_id || '') + ' (' + esc(s.designation || '—') + ')</div>' +
          '<hr class="my-2">' +
          '<div class="d-flex justify-content-between"><span>Basic</span><span>' + money(s.basic_amount) + '</span></div>' +
          '<div class="d-flex justify-content-between"><span>Allowances</span><span>' + money(s.total_allowances) + '</span></div>' +
          '<div class="d-flex justify-content-between"><span>Deductions</span><span>-' + money(s.total_deductions) + '</span></div>' +
          '<div class="d-flex justify-content-between fw-bold mt-2"><span>Net Payable</span><span>' + money(s.net_amount) + '</span></div>' + bankLine;
        document.getElementById('slipPreviewPdf').href = appUrl + '/api/payroll/pdf.php?id=' + s.id;
        new bootstrap.Modal(document.getElementById('slipPreviewModal')).show();
      });
    });

    wrap.querySelectorAll('button[data-act]').forEach(function (b) {
      b.addEventListener('click', function () {
        var act = b.getAttribute('data-act');
        var id = Number(b.getAttribute('data-id'));
        var payload = { action: act, id: id };
        if (act === 'void_slip') {
          var r = prompt('Enter reason for voiding this salary slip:');
          if (!r) return;
          payload.reason = r;
        }
        api.post('/api/payroll/index.php', payload).done(function () {
          ui.showToast('Payroll updated.', 'success');
          load();
        }).fail(function (err) {
          ui.showToast((err && err.message) ? err.message : 'Action failed.', 'danger');
        });
      });
    });
  }

  function load() {
    var wrap = document.getElementById('payrollSlipsWrap');
    if (window.ui && ui.showSkeleton) ui.showSkeleton(wrap, 5);
    api.get('/api/payroll/index.php').done(function (d) {
      allSlips = d.slips || [];
      if (d.latest_month) latestMonth = d.latest_month;
      if (isMgmt) {
        var mEl = document.getElementById('prMonthFilter');
        if (mEl && !initializedMonth) {
          mEl.value = latestMonth;
          initializedMonth = true;
        }
        var trend = d.monthly_trend || [];
        var cv = document.getElementById('prTrendChart');
        if (cv && window.Chart) {
          if (trendChart) trendChart.destroy();
          trendChart = new Chart(cv, {
            type: 'bar',
            data: {
              labels: trend.length ? trend.map(function (t) { return t.pay_month; }) : ['No data'],
              datasets: [{ label: 'Net Payroll', data: trend.length ? trend.map(function (t) { return Number(t.net_total); }) : [0], backgroundColor: cBlue }]
            },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true } } }
          });
        }
        var structs = d.structures || [];
        var note = document.getElementById('prNoStructNote');
        if (note) {
          if (!structs.length) {
            note.textContent = 'No salary structures configured yet. Admin must set salary structures before generating monthly slips.';
            note.classList.remove('d-none');
          } else {
            note.classList.add('d-none');
          }
        }
        var sf = document.getElementById('prStaffFilter');
        if (sf && sf.options.length <= 1) {
          var seen = {};
          allSlips.forEach(function (s) {
            if (!seen[s.staff_id]) {
              seen[s.staff_id] = true;
              var opt = document.createElement('option');
              opt.value = s.staff_id;
              opt.textContent = s.staff_name;
              sf.appendChild(opt);
            }
          });
        }
      }
      renderTable();
    });
  }

  if (isMgmt) {
    ['prMonthFilter', 'prStatusFilter', 'prStaffFilter', 'prSearch'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.addEventListener(id === 'prSearch' ? 'input' : 'change', renderTable);
    });
    var clr = document.getElementById('prClearBtn');
    if (clr) clr.addEventListener('click', function () {
      document.getElementById('prMonthFilter').value = '';
      document.getElementById('prStatusFilter').value = '';
      document.getElementById('prStaffFilter').value = '';
      document.getElementById('prSearch').value = '';
      renderTable();
    });
  }

  if (isAdmin) {
    api.get('/api/staff.php?per_page=100').done(function (d) {
      var rows = d.items || d.staff || [];
      var opts = rows.map(function (s) { return '<option value="' + (s.staff_id || s.id) + '">' + esc(s.name) + '</option>'; }).join('');
      document.getElementById('ssStaff').innerHTML = opts;
      document.getElementById('gsStaff').innerHTML = opts;
    });
    document.getElementById('ssForm').addEventListener('submit', function (e) {
      e.preventDefault();
      var items = [];
      var al = Number(document.getElementById('ssAllow').value || 0);
      var dd = Number(document.getElementById('ssDed').value || 0);
      if (al > 0) items.push({ item_type: 'allowance', label: 'Allowances', amount: al });
      if (dd > 0) items.push({ item_type: 'deduction', label: 'Deductions', amount: dd });
      api.post('/api/payroll/index.php', {
        action: 'save_structure',
        staff_id: document.getElementById('ssStaff').value,
        basic_salary: document.getElementById('ssBasic').value,
        effective_from: document.getElementById('ssEff').value,
        items: items
      }).done(function () { ui.showToast('Salary structure saved.', 'success'); load(); })
        .fail(function (err) { ui.showToast((err && err.message) ? err.message : 'Save failed.', 'danger'); });
    });
    document.getElementById('genSlipForm').addEventListener('submit', function (e) {
      e.preventDefault();
      api.post('/api/payroll/index.php', {
        action: 'generate_slip',
        staff_id: document.getElementById('gsStaff').value,
        pay_month: document.getElementById('gsMonth').value
      }).done(function () { ui.showToast('Salary slip generated.', 'success'); load(); })
        .fail(function (err) { ui.showToast((err && err.message) ? err.message : 'Generate failed.', 'danger'); });
    });
  }
  load();
})();
JS;

require_once ROOT . '/includes/layout_footer.php';
?>
