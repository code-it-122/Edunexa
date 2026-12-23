<?php
if (!defined('ROOT')) { define('ROOT', dirname(__DIR__, 2)); }
/**
 * Principal Finance & Fees Overview (Module B – Read-only)
 * Powered directly by authoritative SQL engine /api/finance/summary.php (includes/finance.php).
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT . '/includes/auth.php';
require_role('principal');

$pageTitle  = 'Finance & Fees';
$pageRole   = 'principal';
$activeMenu = 'Fees';

require_once ROOT . '/includes/layout_header.php';
?>

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3">
  <div>
    <h1 class="h4 fw-bold mb-1">Finance &amp; Fees</h1>
    <div class="text-muted small">Authoritative read-only ledger summed in SQL.</div>
  </div>
  <div class="d-flex gap-2">
    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnFinExportCsv"><i class="bi bi-download me-1"></i>CSV</button>
    <button type="button" class="btn btn-sm btn-outline-primary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>
  </div>
</div>

<!-- Accounting Identity Strip -->
<div class="alert alert-light border small py-2 px-3 mb-4 d-flex flex-wrap align-items-center justify-content-between gap-2" id="finIdentityStrip">
  <span><strong>Accounting Identity:</strong> <span id="idGross">0.00</span> (Gross Billed) = <span id="idColl">0.00</span> (Collected) + <span id="idPend">0.00</span> (Pending) + <span id="idConc">0.00</span> (Concessions) + <span id="idSch">0.00</span> (Scholarships)</span>
  <span class="badge bg-success-subtle text-success" id="idBadge">Verified</span>
</div>

<!-- 7 KPI Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-4 col-xl"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-muted">Budget</div><div class="h5 fw-bold mb-0" id="kpiBudget">&mdash;</div></div></div></div>
  <div class="col-6 col-md-4 col-xl"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-muted">Expenditure</div><div class="h5 fw-bold mb-0" id="kpiExpenditure">&mdash;</div></div></div></div>
  <div class="col-6 col-md-4 col-xl"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-muted">Remaining</div><div class="h5 fw-bold mb-0" id="kpiRemaining">&mdash;</div><div class="small text-muted" id="kpiPctUsed"></div></div></div></div>
  <div class="col-6 col-md-4 col-xl"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-success">Fees Collected</div><div class="h5 fw-bold text-success mb-0" id="kpiCollected">&mdash;</div></div></div></div>
  <div class="col-6 col-md-4 col-xl"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-danger">Pending</div><div class="h5 fw-bold text-danger mb-0" id="kpiPending">&mdash;</div></div></div></div>
  <div class="col-6 col-md-4 col-xl"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-muted">Scholarships</div><div class="h5 fw-bold mb-0" id="kpiScholarships">&mdash;</div></div></div></div>
  <div class="col-6 col-md-4 col-xl"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-muted">Concessions</div><div class="h5 fw-bold mb-0" id="kpiConcessions">&mdash;</div></div></div></div>
</div>

<!-- Tabs -->
<ul class="nav nav-tabs mb-3" role="tablist">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#finOv" type="button">Overview</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#finTx" type="button">Transactions</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#finInv" type="button">Invoices</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#finSch" type="button">Scholarships</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#finConc" type="button">Concessions</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#finMon" type="button">Monthly Report</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#finYr" type="button">Yearly Report</button></li>
</ul>

<div class="tab-content">
  <div class="tab-pane fade show active" id="finOv">
    <div class="row g-3">
      <div class="col-lg-5">
        <div class="card caspa-card h-100">
          <div class="card-header bg-transparent py-3"><h2 class="h6 fw-bold mb-0">Expense Category Breakdown (Budget vs Spent)</h2></div>
          <div class="card-body">
            <div style="height:220px;"><canvas id="chartExpDoughnut"></canvas></div>
            <div id="tblExpCategories" class="mt-3"></div>
          </div>
        </div>
      </div>
      <div class="col-lg-7">
        <div class="card caspa-card h-100">
          <div class="card-header bg-transparent py-3"><h2 class="h6 fw-bold mb-0">Income vs Expenditure History</h2></div>
          <div class="card-body">
            <div style="height:260px;"><canvas id="chartIncExp"></canvas></div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="tab-pane fade" id="finTx">
    <div class="card caspa-card">
      <div class="card-header bg-transparent py-3">
        <div class="row g-2 align-items-end">
          <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold" for="txType">Type</label>
            <select id="txType" class="form-select form-select-sm"><option value="">All</option><option value="income">Income</option><option value="expense">Expense</option></select>
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small fw-semibold" for="txCat">Category</label>
            <select id="txCat" class="form-select form-select-sm"><option value="">All Categories</option></select>
          </div>
          <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold" for="txFrom">From</label>
            <input type="date" id="txFrom" class="form-control form-control-sm">
          </div>
          <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold" for="txTo">To</label>
            <input type="date" id="txTo" class="form-control form-control-sm">
          </div>
          <div class="col-12 col-md-3 text-md-end">
            <span class="small text-muted" id="txPageInfo"></span>
          </div>
        </div>
      </div>
      <div class="card-body p-0" id="tblFinTx"></div>
      <div class="card-footer bg-transparent d-flex justify-content-between align-items-center py-2">
        <button type="button" class="btn btn-sm btn-outline-secondary" id="txPrev">Prev</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="txNext">Next</button>
      </div>
    </div>
  </div>

  <div class="tab-pane fade" id="finInv">
    <div class="card caspa-card"><div class="card-body p-0" id="tblFinInvoices"></div></div>
  </div>

  <div class="tab-pane fade" id="finSch">
    <div class="card caspa-card"><div class="card-body p-0" id="tblFinScholarships"></div></div>
  </div>

  <div class="tab-pane fade" id="finConc">
    <div class="card caspa-card"><div class="card-body p-0" id="tblFinConcessions"></div></div>
  </div>

  <div class="tab-pane fade" id="finMon">
    <div class="card caspa-card">
      <div class="card-header bg-transparent d-flex justify-content-between align-items-center py-3">
        <h2 class="h6 fw-bold mb-0">Monthly Finance Report</h2>
        <div class="d-flex gap-2">
          <button type="button" class="btn btn-sm btn-outline-secondary" id="btnMonCsv"><i class="bi bi-download me-1"></i>CSV</button>
          <button type="button" class="btn btn-sm btn-outline-primary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>
        </div>
      </div>
      <div class="card-body p-0" id="tblMonthlyFin"></div>
    </div>
  </div>

  <div class="tab-pane fade" id="finYr">
    <div class="card caspa-card">
      <div class="card-header bg-transparent d-flex justify-content-between align-items-center py-3">
        <h2 class="h6 fw-bold mb-0">Yearly Finance Report</h2>
        <div class="d-flex gap-2">
          <button type="button" class="btn btn-sm btn-outline-secondary" id="btnYrCsv"><i class="bi bi-download me-1"></i>CSV</button>
          <button type="button" class="btn btn-sm btn-outline-primary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>
        </div>
      </div>
      <div class="card-body p-0" id="tblYearlyFin"></div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<?php
$inlineJs = <<<'JS'
(function () {
  var css = getComputedStyle(document.documentElement);
  var cNavy   = css.getPropertyValue('--brand-navy').trim();
  var cBlue   = css.getPropertyValue('--brand-blue').trim();
  var cPurple = css.getPropertyValue('--brand-purple').trim();
  var cOrange = css.getPropertyValue('--brand-orange').trim();
  var cSucc   = css.getPropertyValue('--color-success').trim();
  var cDang   = css.getPropertyValue('--color-danger').trim();

  var expChart = null, ieChart = null;
  var latestInvs = [], allTx = [], monthlyRows = [], yearlyRows = [];
  var txPage = 1, txPerPage = 15;

  function esc(v) { return String(v == null ? '' : v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
  function money(v) { return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function dlCsv(filename, header, rows) {
    var csv = header + '\n' + rows.map(function (r) { return r.join(','); }).join('\n');
    var a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' }));
    a.download = filename;
    a.click();
  }

  function renderTx() {
    var tF = document.getElementById('txType').value;
    var cF = document.getElementById('txCat').value;
    var d1 = document.getElementById('txFrom').value;
    var d2 = document.getElementById('txTo').value;

    var filtered = allTx.filter(function (t) {
      if (tF && t.tx_type !== tF) return false;
      if (cF && t.category !== cF) return false;
      if (d1 && t.tx_date < d1) return false;
      if (d2 && t.tx_date > d2) return false;
      return true;
    });

    var totalPages = Math.max(1, Math.ceil(filtered.length / txPerPage));
    if (txPage > totalPages) txPage = totalPages;
    var slice = filtered.slice((txPage - 1) * txPerPage, txPage * txPerPage);
    document.getElementById('txPageInfo').textContent = 'Page ' + txPage + ' of ' + totalPages + ' (' + filtered.length + ' items)';
    document.getElementById('txPrev').disabled = txPage <= 1;
    document.getElementById('txNext').disabled = txPage >= totalPages;

    var el = document.getElementById('tblFinTx');
    if (!slice.length) { ui.showEmpty(el, 'No transactions matching filters.'); return; }
    el.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table">' +
      '<thead><tr><th>Date</th><th>Type</th><th>Category</th><th>Description</th><th>Mode</th><th class="text-end">Amount</th><th>Status</th></tr></thead><tbody>' +
      slice.map(function (t) {
        var cls = t.tx_type === 'income' ? 'success' : 'danger';
        return '<tr><td data-label="Date">' + esc(t.tx_date) + '</td>' +
          '<td data-label="Type"><span class="badge bg-' + cls + '-subtle text-' + cls + '">' + esc(t.tx_type) + '</span></td>' +
          '<td data-label="Category">' + esc(t.category) + '</td>' +
          '<td data-label="Description">' + esc(t.description) + '</td>' +
          '<td data-label="Mode">' + esc(t.payment_mode || '—') + '</td>' +
          '<td data-label="Amount" class="text-end fw-semibold">' + money(t.amount) + '</td>' +
          '<td data-label="Status">' + esc(t.status) + '</td></tr>';
      }).join('') + '</tbody></table></div>';
  }

  api.get('/api/finance/summary.php').done(function (d) {
    var s = d.summary || {};
    var budget = Number(s.total_budget || 0);
    var exp    = Number(s.expenditure || 0);
    var pctUsed = budget > 0 ? ((exp * 100) / budget).toFixed(1) + '% used' : 'No budget set';

    document.getElementById('kpiBudget').textContent = money(budget);
    document.getElementById('kpiExpenditure').textContent = money(exp);
    document.getElementById('kpiRemaining').textContent = money(s.remaining);
    document.getElementById('kpiPctUsed').textContent = pctUsed;
    document.getElementById('kpiCollected').textContent = money(s.collected);
    document.getElementById('kpiPending').textContent = money(s.pending);
    document.getElementById('kpiScholarships').textContent = money(s.scholarships);
    document.getElementById('kpiConcessions').textContent = money(s.concessions);

    document.getElementById('idGross').textContent = money(s.gross);
    document.getElementById('idColl').textContent  = money(s.collected);
    document.getElementById('idPend').textContent  = money(s.pending);
    document.getElementById('idConc').textContent  = money(s.concessions);
    document.getElementById('idSch').textContent   = money(s.scholarships);
    var idBadge = document.getElementById('idBadge');
    if (Number(s.gross || 0) <= 0) {
      idBadge.textContent = 'No data yet';
      idBadge.className = 'badge bg-secondary-subtle text-secondary';
    } else if (s.identity_ok) {
      idBadge.textContent = 'Verified';
      idBadge.className = 'badge bg-success-subtle text-success';
    } else {
      idBadge.textContent = 'Check Ledger';
      idBadge.className = 'badge bg-danger-subtle text-danger';
    }

    var cats = d.categories || [];
    var dCanvas = document.getElementById('chartExpDoughnut');
    if (dCanvas && window.Chart) {
      var activeCats = cats.filter(function (c) { return Number(c.total_spent) > 0; });
      if (expChart) expChart.destroy();
      expChart = new Chart(dCanvas, {
        type: 'doughnut',
        data: {
          labels: activeCats.length ? activeCats.map(function (c) { return c.name; }) : ['No expenses yet'],
          datasets: [{ data: activeCats.length ? activeCats.map(function (c) { return Number(c.total_spent); }) : [1], backgroundColor: [cNavy, cBlue, cPurple, cOrange] }]
        },
        options: { responsive: true, maintainAspectRatio: false }
      });
    }
    var catEl = document.getElementById('tblExpCategories');
    if (!cats.length) ui.showEmpty(catEl, 'No expense categories yet.');
    else {
      catEl.innerHTML = '<div class="table-responsive"><table class="table table-sm mb-0 caspa-table"><thead><tr><th>Category</th><th class="text-end">Budget</th><th class="text-end">Spent</th></tr></thead><tbody>' +
        cats.map(function (c) { return '<tr><td>' + esc(c.name) + '</td><td class="text-end">' + money(c.budgeted) + '</td><td class="text-end">' + money(c.total_spent) + '</td></tr>'; }).join('') + '</tbody></table></div>';
    }

    monthlyRows = d.monthly || [];
    yearlyRows  = d.yearly || [];
    var ieCanvas = document.getElementById('chartIncExp');
    if (ieCanvas && window.Chart) {
      if (ieChart) ieChart.destroy();
      ieChart = new Chart(ieCanvas, {
        type: 'bar',
        data: {
          labels: monthlyRows.length ? monthlyRows.map(function (m) { return m.month; }) : ['No data'],
          datasets: [
            { label: 'Income', data: monthlyRows.length ? monthlyRows.map(function (m) { return m.income; }) : [0], backgroundColor: cSucc },
            { label: 'Expenditure', data: monthlyRows.length ? monthlyRows.map(function (m) { return m.expenditure; }) : [0], backgroundColor: cDang }
          ]
        },
        options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true } } }
      });
    }

    var mfEl = document.getElementById('tblMonthlyFin');
    if (!monthlyRows.length) ui.showEmpty(mfEl, 'No monthly finance transactions yet.');
    else {
      mfEl.innerHTML = '<div class="table-responsive"><table class="table table-hover mb-0 caspa-table caspa-mobile-table"><thead><tr><th>Month</th><th class="text-end">Income</th><th class="text-end">Expenditure</th><th class="text-end">Net</th></tr></thead><tbody>' +
        monthlyRows.map(function (m) { return '<tr><td data-label="Month">' + esc(m.month) + '</td><td data-label="Income" class="text-end text-success">' + money(m.income) + '</td><td data-label="Exp." class="text-end text-danger">' + money(m.expenditure) + '</td><td data-label="Net" class="text-end fw-semibold">' + money(m.net) + '</td></tr>'; }).join('') + '</tbody></table></div>';
    }

    var yfEl = document.getElementById('tblYearlyFin');
    if (!yearlyRows.length) ui.showEmpty(yfEl, 'No yearly finance transactions yet.');
    else {
      yfEl.innerHTML = '<div class="table-responsive"><table class="table table-hover mb-0 caspa-table caspa-mobile-table"><thead><tr><th>Year</th><th class="text-end">Income</th><th class="text-end">Expenditure</th><th class="text-end">Net</th></tr></thead><tbody>' +
        yearlyRows.map(function (y) { return '<tr><td data-label="Year">' + esc(y.year) + '</td><td data-label="Income" class="text-end text-success">' + money(y.income) + '</td><td data-label="Exp." class="text-end text-danger">' + money(y.expenditure) + '</td><td data-label="Net" class="text-end fw-semibold">' + money(y.net) + '</td></tr>'; }).join('') + '</tbody></table></div>';
    }

    latestInvs = d.invoices || [];
    var invEl = document.getElementById('tblFinInvoices');
    if (!latestInvs.length) ui.showEmpty(invEl, 'No invoices recorded yet.');
    else {
      invEl.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table"><thead><tr><th>Invoice</th><th>Student</th><th class="text-end">Gross</th><th class="text-end">Collected</th><th class="text-end">Pending</th><th>Status</th></tr></thead><tbody>' +
        latestInvs.map(function (i) {
          return '<tr><td data-label="Invoice" class="fw-semibold">' + esc(i.invoice_no) + '</td><td data-label="Student">' + esc(i.student_name) + '</td>' +
            '<td data-label="Gross" class="text-end">' + money(i.gross) + '</td><td data-label="Collected" class="text-end text-success">' + money(i.collected) + '</td>' +
            '<td data-label="Pending" class="text-end text-danger">' + money(i.pending) + '</td><td data-label="Status">' + esc(i.status) + '</td></tr>';
        }).join('') + '</tbody></table></div>';
    }

    var schApps = d.scholarship_applications || [];
    var schEl = document.getElementById('tblFinScholarships');
    if (!schApps.length) ui.showEmpty(schEl, 'No scholarship applications recorded yet.');
    else {
      schEl.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table"><thead><tr><th>Student</th><th>Scholarship</th><th>Invoice</th><th class="text-end">Amount</th><th>Reason</th><th>Status</th></tr></thead><tbody>' +
        schApps.map(function (a) {
          return '<tr><td data-label="Student">' + esc(a.student_name) + '</td><td data-label="Scholarship">' + esc(a.scholarship_name) + '</td><td data-label="Invoice">' + esc(a.invoice_no) + '</td><td data-label="Amount" class="text-end">' + money(a.amount) + '</td><td data-label="Reason">' + esc(a.reason || '—') + '</td><td data-label="Status">' + esc(a.status) + '</td></tr>';
        }).join('') + '</tbody></table></div>';
    }

    var concs = d.concessions || [];
    var concEl = document.getElementById('tblFinConcessions');
    if (!concs.length) ui.showEmpty(concEl, 'No fee concessions recorded yet.');
    else {
      concEl.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table"><thead><tr><th>Student</th><th>Invoice</th><th class="text-end">Amount</th><th>Reason</th><th>Status</th></tr></thead><tbody>' +
        concs.map(function (c) {
          return '<tr><td data-label="Student">' + esc(c.student_name) + '</td><td data-label="Invoice">' + esc(c.invoice_no) + '</td><td data-label="Amount" class="text-end">' + money(c.amount) + '</td><td data-label="Reason">' + esc(c.reason) + '</td><td data-label="Status">' + esc(c.status) + '</td></tr>';
        }).join('') + '</tbody></table></div>';
    }

    allTx = d.transactions || [];
    var txCatSel = document.getElementById('txCat');
    var seenCat = {};
    allTx.forEach(function (t) {
      if (t.category && !seenCat[t.category]) {
        seenCat[t.category] = true;
        var opt = document.createElement('option');
        opt.value = t.category; opt.textContent = t.category;
        txCatSel.appendChild(opt);
      }
    });
    renderTx();
  });

  ['txType', 'txCat', 'txFrom', 'txTo'].forEach(function (id) {
    document.getElementById(id).addEventListener('change', function () { txPage = 1; renderTx(); });
  });
  document.getElementById('txPrev').addEventListener('click', function () { if (txPage > 1) { txPage--; renderTx(); } });
  document.getElementById('txNext').addEventListener('click', function () { txPage++; renderTx(); });

  document.getElementById('btnFinExportCsv').addEventListener('click', function () {
    dlCsv('principal_finance_invoices.csv', 'Invoice,Student,Gross,Collected,Pending,Status',
      latestInvs.map(function (i) { return [i.invoice_no, i.student_name, i.gross, i.collected, i.pending, i.status]; }));
  });
  document.getElementById('btnMonCsv').addEventListener('click', function () {
    dlCsv('finance_monthly_report.csv', 'Month,Income,Expenditure,Net',
      monthlyRows.map(function (m) { return [m.month, m.income, m.expenditure, m.net]; }));
  });
  document.getElementById('btnYrCsv').addEventListener('click', function () {
    dlCsv('finance_yearly_report.csv', 'Year,Income,Expenditure,Net',
      yearlyRows.map(function (y) { return [y.year, y.income, y.expenditure, y.net]; }));
  });
})();
JS;

require_once ROOT . '/includes/layout_footer.php';
?>
