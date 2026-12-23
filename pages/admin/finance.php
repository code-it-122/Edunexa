<?php
if (!defined('ROOT')) { define('ROOT', dirname(__DIR__, 2)); }
/**
 * Admin Finance Management (Module B – Admin writes; Principal reads on principal/fees.php)
 * Structures, invoices, payments, concessions, scholarships, expenses, other income, budgets, void.
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT . '/includes/auth.php';
require_role('admin');

$pageTitle  = 'Finance Management';
$pageRole   = 'admin';
$activeMenu = 'Finance';

require_once ROOT . '/includes/layout_header.php';
?>

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold mb-1">Finance Management</h1>
    <div class="text-muted small">Create invoices, record payments, apply concessions/scholarships, track expenses &amp; budgets. Records are voided with a reason, never deleted.</div>
  </div>
</div>

<div class="row g-3 mb-4" id="admFinKpis">
  <div class="col-6 col-xl-2"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-muted">Budget</div><div class="h6 fw-bold mb-0" id="afBudget">&mdash;</div></div></div></div>
  <div class="col-6 col-xl-2"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-muted">Gross Billed</div><div class="h6 fw-bold mb-0" id="afGross">&mdash;</div></div></div></div>
  <div class="col-6 col-xl-2"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-success">Collected</div><div class="h6 fw-bold text-success mb-0" id="afCollected">&mdash;</div></div></div></div>
  <div class="col-6 col-xl-2"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-danger">Pending</div><div class="h6 fw-bold text-danger mb-0" id="afPending">&mdash;</div></div></div></div>
  <div class="col-6 col-xl-2"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-muted">Waivers</div><div class="h6 fw-bold mb-0" id="afWaivers">&mdash;</div></div></div></div>
  <div class="col-6 col-xl-2"><div class="card caspa-card h-100"><div class="card-body py-3"><div class="small text-muted">Expenditure</div><div class="h6 fw-bold mb-0" id="afExp">&mdash;</div></div></div></div>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#afInvTab" type="button">Invoices &amp; Payments</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#afExpTab" type="button">Expenses &amp; Budgets</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#afIncTab" type="button">Other Income</button></li>
</ul>

<div class="tab-content">
  <div class="tab-pane fade show active" id="afInvTab">
    <div class="card caspa-card mb-3"><div class="card-body">
      <h2 class="h6 fw-bold mb-2">New Student Invoice</h2>
      <form id="afNewInvForm" class="row g-2 align-items-end">
        <div class="col-md-3"><label class="form-label small fw-semibold">Student ID</label><input type="number" id="invStuId" class="form-control form-control-sm" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Description</label><input type="text" id="invDesc" class="form-control form-control-sm" value="Tuition Fee" required></div>
        <div class="col-md-2"><label class="form-label small fw-semibold">Amount</label><input type="number" step="0.01" id="invAmt" class="form-control form-control-sm" required></div>
        <div class="col-md-3"><button type="submit" class="btn btn-sm btn-primary w-100">Create Invoice</button></div>
      </form>
    </div></div>
    <div class="card caspa-card"><div class="card-body p-0" id="afInvTable"></div></div>
  </div>

  <div class="tab-pane fade" id="afExpTab">
    <div class="row g-3 mb-3">
      <div class="col-md-6">
        <div class="card caspa-card h-100"><div class="card-body">
          <h2 class="h6 fw-bold mb-2">Add Expense Category</h2>
          <form id="afNewCatForm" class="d-flex gap-2">
            <input type="text" id="catName" class="form-control form-control-sm" placeholder="e.g., Utilities" required>
            <button type="submit" class="btn btn-sm btn-outline-primary">Add</button>
          </form>
        </div></div>
      </div>
      <div class="col-md-6">
        <div class="card caspa-card h-100"><div class="card-body">
          <h2 class="h6 fw-bold mb-2">Record Expense</h2>
          <form id="afNewExpForm" class="row g-2">
            <div class="col-md-4"><select id="expCat" class="form-select form-select-sm" required></select></div>
            <div class="col-md-4"><input type="text" id="expDesc" class="form-control form-control-sm" placeholder="Description" required></div>
            <div class="col-md-2"><input type="number" step="0.01" id="expAmt" class="form-control form-control-sm" placeholder="Amt" required></div>
            <div class="col-md-2"><button type="submit" class="btn btn-sm btn-primary w-100">Save</button></div>
          </form>
        </div></div>
      </div>
    </div>
    <div class="card caspa-card"><div class="card-body p-0" id="afExpTable"></div></div>
  </div>

  <div class="tab-pane fade" id="afIncTab">
    <div class="card caspa-card mb-3"><div class="card-body">
      <h2 class="h6 fw-bold mb-2">Record Other Income</h2>
      <form id="afNewIncForm" class="row g-2 align-items-end">
        <div class="col-md-4"><label class="form-label small fw-semibold">Source</label><input type="text" id="incSrc" class="form-control form-control-sm" placeholder="e.g., Book Stall" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Description</label><input type="text" id="incDesc" class="form-control form-control-sm"></div>
        <div class="col-md-2"><label class="form-label small fw-semibold">Amount</label><input type="number" step="0.01" id="incAmt" class="form-control form-control-sm" required></div>
        <div class="col-md-2"><button type="submit" class="btn btn-sm btn-primary w-100">Save</button></div>
      </form>
    </div></div>
    <div class="card caspa-card"><div class="card-body p-0" id="afIncTable"></div></div>
  </div>
</div>

<?php
$inlineJs = <<<'JS'
(function () {
  function esc(v) { return String(v == null ? '' : v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
  function money(v) { return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

  function load() {
    api.get('/api/finance/summary.php').done(function (d) {
      var s = d.summary || {};
      document.getElementById('afBudget').textContent = money(s.total_budget);
      document.getElementById('afGross').textContent = money(s.gross);
      document.getElementById('afCollected').textContent = money(s.collected);
      document.getElementById('afPending').textContent = money(s.pending);
      document.getElementById('afWaivers').textContent = money((s.concessions || 0) + (s.scholarships || 0));
      document.getElementById('afExp').textContent = money(s.expenditure);

      var cats = d.categories || [];
      var catSel = document.getElementById('expCat');
      catSel.innerHTML = cats.filter(function (c) { return Number(c.is_system) === 0; }).map(function (c) {
        return '<option value="' + c.id + '">' + esc(c.name) + '</option>';
      }).join('');

      var invs = d.invoices || [];
      var invEl = document.getElementById('afInvTable');
      if (!invs.length) ui.showEmpty(invEl, 'No invoices yet.');
      else {
        invEl.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table">' +
          '<thead><tr><th>Invoice</th><th>Student</th><th class="text-end">Gross</th><th class="text-end">Waivers</th><th class="text-end">Paid</th><th class="text-end">Pending</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>' +
          invs.map(function (i) {
            var acts = '';
            if (i.status !== 'void' && Number(i.pending) > 0) {
              acts += '<button class="btn btn-sm btn-outline-success me-1" data-pay="' + i.id + '" data-max="' + i.pending + '">Pay</button>';
              acts += '<button class="btn btn-sm btn-outline-warning me-1" data-conc="' + i.id + '">Concess.</button>';
            }
            if (i.status !== 'void') acts += '<button class="btn btn-sm btn-outline-danger" data-void="invoice" data-id="' + i.id + '">Void</button>';
            return '<tr><td data-label="Invoice" class="fw-semibold">' + esc(i.invoice_no) + '</td><td data-label="Student">' + esc(i.student_name) + '</td>' +
              '<td data-label="Gross" class="text-end">' + money(i.gross) + '</td><td data-label="Waivers" class="text-end">' + money((i.concessions || 0) + (i.scholarships || 0)) + '</td>' +
              '<td data-label="Paid" class="text-end text-success">' + money(i.collected) + '</td><td data-label="Pending" class="text-end text-danger">' + money(i.pending) + '</td>' +
              '<td data-label="Status"><span class="badge bg-light text-dark border">' + esc(i.status) + '</span></td>' +
              '<td data-label="Actions" class="text-end text-nowrap">' + acts + '</td></tr>';
          }).join('') + '</tbody></table></div>';
        invEl.querySelectorAll('[data-pay]').forEach(function (b) {
          b.addEventListener('click', function () {
            var amt = prompt('Payment amount (max ' + b.getAttribute('data-max') + '):');
            if (!amt) return;
            api.post('/api/finance/manage.php', { action: 'record_payment', invoice_id: Number(b.getAttribute('data-pay')), amount: Number(amt) })
              .done(function () { ui.showToast('Payment recorded.', 'success'); load(); })
              .fail(function (e) { ui.showToast(e.message || 'Payment failed.', 'danger'); });
          });
        });
        invEl.querySelectorAll('[data-conc]').forEach(function (b) {
          b.addEventListener('click', function () {
            var amt = prompt('Concession amount:');
            if (!amt) return;
            var reason = prompt('Concession reason:');
            if (!reason) return;
            api.post('/api/finance/manage.php', { action: 'apply_concession', invoice_id: Number(b.getAttribute('data-conc')), amount: Number(amt), reason: reason })
              .done(function () { ui.showToast('Concession applied.', 'success'); load(); })
              .fail(function (e) { ui.showToast(e.message || 'Failed.', 'danger'); });
          });
        });
        invEl.querySelectorAll('[data-void]').forEach(function (b) {
          b.addEventListener('click', function () {
            var reason = prompt('Reason for voiding:');
            if (!reason) return;
            api.post('/api/finance/manage.php', { action: 'void_record', entity: b.getAttribute('data-void'), id: Number(b.getAttribute('data-id')), reason: reason })
              .done(function () { ui.showToast('Voided.', 'success'); load(); })
              .fail(function (e) { ui.showToast(e.message || 'Failed.', 'danger'); });
          });
        });
      }

      var exps = d.expenses || [];
      var expEl = document.getElementById('afExpTable');
      if (!exps.length) ui.showEmpty(expEl, 'No expenses posted yet.');
      else {
        expEl.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table">' +
          '<thead><tr><th>Date</th><th>Category</th><th>Description</th><th class="text-end">Amount</th><th>Status</th></tr></thead><tbody>' +
          exps.map(function (e) {
            return '<tr><td data-label="Date">' + esc(e.expense_date) + '</td><td data-label="Category">' + esc(e.category_name) + '</td>' +
              '<td data-label="Description">' + esc(e.description) + '</td><td data-label="Amount" class="text-end">' + money(e.amount) + '</td>' +
              '<td data-label="Status">' + esc(e.status) + '</td></tr>';
          }).join('') + '</tbody></table></div>';
      }

      var incs = d.other_income || [];
      var incEl = document.getElementById('afIncTable');
      if (!incs.length) ui.showEmpty(incEl, 'No other income recorded yet.');
      else {
        incEl.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table">' +
          '<thead><tr><th>Date</th><th>Source</th><th>Description</th><th class="text-end">Amount</th><th>Status</th></tr></thead><tbody>' +
          incs.map(function (o) {
            return '<tr><td data-label="Date">' + esc(o.income_date) + '</td><td data-label="Source">' + esc(o.source) + '</td>' +
              '<td data-label="Description">' + esc(o.description || '—') + '</td><td data-label="Amount" class="text-end">' + money(o.amount) + '</td>' +
              '<td data-label="Status">' + esc(o.status) + '</td></tr>';
          }).join('') + '</tbody></table></div>';
      }
    });
  }

  document.getElementById('afNewInvForm').addEventListener('submit', function (e) {
    e.preventDefault();
    api.post('/api/finance/manage.php', { action: 'create_invoice', student_id: Number(document.getElementById('invStuId').value), description: document.getElementById('invDesc').value, amount: Number(document.getElementById('invAmt').value) })
      .done(function () { ui.showToast('Invoice created.', 'success'); load(); })
      .fail(function (err) { ui.showToast(err.message || 'Failed.', 'danger'); });
  });
  document.getElementById('afNewCatForm').addEventListener('submit', function (e) {
    e.preventDefault();
    api.post('/api/finance/manage.php', { action: 'create_expense_category', name: document.getElementById('catName').value })
      .done(function () { ui.showToast('Category added.', 'success'); document.getElementById('catName').value = ''; load(); })
      .fail(function (err) { ui.showToast(err.message || 'Failed.', 'danger'); });
  });
  document.getElementById('afNewExpForm').addEventListener('submit', function (e) {
    e.preventDefault();
    api.post('/api/finance/manage.php', { action: 'create_expense', category_id: Number(document.getElementById('expCat').value), description: document.getElementById('expDesc').value, amount: Number(document.getElementById('expAmt').value) })
      .done(function () { ui.showToast('Expense recorded.', 'success'); load(); })
      .fail(function (err) { ui.showToast(err.message || 'Failed.', 'danger'); });
  });
  document.getElementById('afNewIncForm').addEventListener('submit', function (e) {
    e.preventDefault();
    api.post('/api/finance/manage.php', { action: 'create_other_income', source: document.getElementById('incSrc').value, description: document.getElementById('incDesc').value, amount: Number(document.getElementById('incAmt').value) })
      .done(function () { ui.showToast('Income recorded.', 'success'); load(); })
      .fail(function (err) { ui.showToast(err.message || 'Failed.', 'danger'); });
  });

  load();
})();
JS;

require_once ROOT . '/includes/layout_footer.php';
?>
