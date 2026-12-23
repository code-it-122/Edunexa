<?php
if (!defined('ROOT')) { define('ROOT', dirname(__DIR__, 2)); }
/**
 * Teacher My Profile (Step 3)
 * Displays staff profile (employee ID, designation, department, joining date,
 * qualifications, work history, teaching assignments, contact).
 * Read-only except permitted fields: phone and password.
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT . '/includes/auth.php';
require_role('teacher');

$pageTitle  = 'My Profile';
$pageRole   = 'teacher';
$activeMenu = 'My Profile';

require_once ROOT . '/includes/layout_header.php';
?>

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold mb-1">My Profile</h1>
    <div class="text-muted small">Your staff profile, qualifications, work history, and teaching assignments.</div>
  </div>
</div>

<div id="pfState"></div>
<div id="pfContent" class="d-none">
  <div class="card caspa-card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
      <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold" id="pfAvatar" style="width:64px;height:64px;font-size:1.3rem;"></div>
      <div class="flex-grow-1">
        <div class="h5 fw-bold mb-0" id="pfName"></div>
        <div class="text-muted small" id="pfSub"></div>
      </div>
      <div class="d-flex gap-4 text-center">
        <div><div class="h4 fw-bold mb-0" id="pfClasses">0</div><div class="small text-muted">Assignments</div></div>
        <div><div class="h4 fw-bold mb-0" id="pfStudents">0</div><div class="small text-muted">Students</div></div>
      </div>
    </div>
  </div>

  <div class="row g-3 mb-4">
    <div class="col-lg-5">
      <div class="card caspa-card h-100">
        <div class="card-header bg-transparent py-3"><h2 class="h6 fw-bold mb-0">Staff &amp; Contact Details</h2></div>
        <div class="card-body" id="pfAccount"></div>
      </div>
    </div>
    <div class="col-lg-7">
      <div class="card caspa-card h-100">
        <div class="card-header bg-transparent py-3"><h2 class="h6 fw-bold mb-0">Update Contact &amp; Password</h2></div>
        <div class="card-body">
          <form id="pfPhoneForm" class="row g-2 align-items-end mb-4">
            <div class="col-sm-8">
              <label class="form-label small fw-semibold" for="pfPhoneInput">Phone Number</label>
              <input type="text" id="pfPhoneInput" class="form-control form-control-sm" placeholder="Enter phone number">
            </div>
            <div class="col-sm-4">
              <button type="submit" class="btn btn-sm btn-primary w-100">Save Phone</button>
            </div>
          </form>
          <hr class="my-3">
          <form id="pfPassForm" class="row g-2 align-items-end">
            <div class="col-sm-4">
              <label class="form-label small fw-semibold" for="pfCurPass">Current Password</label>
              <input type="password" id="pfCurPass" class="form-control form-control-sm" required>
            </div>
            <div class="col-sm-4">
              <label class="form-label small fw-semibold" for="pfNewPass">New Password</label>
              <input type="password" id="pfNewPass" class="form-control form-control-sm" minlength="6" required>
            </div>
            <div class="col-sm-4">
              <button type="submit" class="btn btn-sm btn-outline-primary w-100">Change Password</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>

  <div class="row g-3">
    <div class="col-lg-6">
      <div class="card caspa-card h-100">
        <div class="card-header bg-transparent py-3"><h2 class="h6 fw-bold mb-0">Teaching Assignments</h2></div>
        <div class="card-body p-0" id="pfAssigned"></div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card caspa-card h-100">
        <div class="card-header bg-transparent py-3"><h2 class="h6 fw-bold mb-0">Qualifications &amp; Work History</h2></div>
        <div class="card-body" id="pfHistory"></div>
      </div>
    </div>
  </div>
</div>

<?php
$inlineJs = <<<'JS'
(function () {
  function esc(v) { return String(v == null ? '' : v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
  function row(k, v) { return '<div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">' + esc(k) + '</span><span class="small fw-semibold text-end">' + esc(v || '—') + '</span></div>'; }

  var stateEl = document.getElementById('pfState');
  if (window.ui && ui.showSkeleton) ui.showSkeleton(stateEl, 4);

  api.get('/api/teacher/profile.php').done(function (d) {
    stateEl.innerHTML = '';
    document.getElementById('pfContent').classList.remove('d-none');
    var u  = d.user || {};
    var sp = d.staff_profile || {};
    var initials = (u.name || 'T').replace(/^(mr|mrs|ms|miss|dr|prof)\.?\s+/i, '').split(/\s+/).slice(0, 2).map(function (p) { return p.charAt(0).toUpperCase(); }).join('');
    document.getElementById('pfAvatar').textContent = initials || 'T';
    document.getElementById('pfName').textContent = u.name || 'Teacher';
    document.getElementById('pfSub').textContent = [sp.designation || 'Teacher', sp.department || '', d.subjects && d.subjects.length ? d.subjects.join(', ') : ''].filter(Boolean).join(' · ');
    document.getElementById('pfClasses').textContent = (d.assigned || []).length;
    document.getElementById('pfStudents').textContent = d.total_students || 0;
    document.getElementById('pfPhoneInput').value = sp.phone || '';

    var ct = (d.class_teacher_of || []).map(function (c) { return c.name + ' ' + c.section; }).join(', ');
    var expLabel = (d.experience && d.experience.total && d.experience.total.label) ? d.experience.total.label : '—';
    document.getElementById('pfAccount').innerHTML =
      row('Employee ID', sp.employee_id) +
      row('Email', u.email) +
      row('Designation', sp.designation) +
      row('Department', sp.department) +
      row('Joining Date', sp.joining_date) +
      row('Total Experience', expLabel) +
      row('Academic Year', d.academic_year) +
      row('Class Teacher Of', ct || 'None');

    var box = document.getElementById('pfAssigned');
    var assigned = d.assigned || [];
    if (!assigned.length) {
      ui.showEmpty(box, 'No teaching assignments yet.');
    } else {
      box.innerHTML = '<div class="table-responsive"><table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table"><thead><tr><th>Class</th><th>Subject</th><th class="text-end">Students</th></tr></thead><tbody>' +
        assigned.map(function (a) {
          return '<tr><td data-label="Class">' + esc(a.class_name + ' ' + a.class_section) + '</td><td data-label="Subject">' + esc(a.subject_name) + '</td><td data-label="Students" class="text-end">' + a.student_count + '</td></tr>';
        }).join('') + '</tbody></table></div>';
    }

    var hBox = document.getElementById('pfHistory');
    var quals = d.qualifications || [];
    var works = d.work_history || [];
    var html = '<h3 class="small fw-bold text-uppercase text-muted mb-2">Qualifications</h3>';
    html += quals.length
      ? quals.map(function (q) { return '<div class="small mb-2"><strong>' + esc(q.degree) + '</strong> &mdash; ' + esc(q.institution) + (q.year_completed ? ' (' + esc(q.year_completed) + ')' : '') + '</div>'; }).join('')
      : '<div class="text-muted small mb-3">No qualifications recorded yet.</div>';
    html += '<h3 class="small fw-bold text-uppercase text-muted mt-3 mb-2">Work History</h3>';
    html += works.length
      ? works.map(function (w) { return '<div class="small mb-2"><strong>' + esc(w.position) + '</strong> at ' + esc(w.organisation) + ' <span class="text-muted">(' + esc(w.from_date) + ' to ' + esc(w.to_date || 'Present') + ')</span></div>'; }).join('')
      : '<div class="text-muted small">No prior work history recorded.</div>';
    hBox.innerHTML = html;
  }).fail(function (err) {
    ui.showError(stateEl, (err && err.message) ? err.message : 'Unable to load profile.');
  });

  document.getElementById('pfPhoneForm').addEventListener('submit', function (e) {
    e.preventDefault();
    api.post('/api/teacher/profile.php', { action: 'update_contact', phone: document.getElementById('pfPhoneInput').value })
      .done(function () { ui.showToast('Phone number updated.', 'success'); })
      .fail(function (err) { ui.showToast((err && err.message) ? err.message : 'Update failed.', 'danger'); });
  });

  document.getElementById('pfPassForm').addEventListener('submit', function (e) {
    e.preventDefault();
    api.post('/api/teacher/profile.php', {
      action: 'change_password',
      current_password: document.getElementById('pfCurPass').value,
      new_password: document.getElementById('pfNewPass').value
    }).done(function () {
      ui.showToast('Password updated.', 'success');
      document.getElementById('pfPassForm').reset();
    }).fail(function (err) {
      ui.showToast((err && err.message) ? err.message : 'Password change failed.', 'danger');
    });
  });
})();
JS;

require_once ROOT . '/includes/layout_footer.php';
?>
