<?php
if (!defined('ROOT')) { define('ROOT', dirname(__DIR__, 2)); }
require_once __DIR__ . '/../../config/config.php';
require_once ROOT . '/includes/auth.php';
require_role('teacher');

$user       = current_user();
$pageTitle  = 'Teacher Dashboard';
$pageRole   = 'teacher';
$activeMenu = 'Dashboard';

require_once ROOT . '/includes/layout_header.php';
?>

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
  <div>
    <h1 class="h4 fw-bold mb-1" id="tchGreeting">Welcome back</h1>
    <div class="text-muted small" id="tchTodayDate">
      <i class="bi bi-calendar3 me-1" aria-hidden="true"></i>Loading date&hellip;
    </div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= APP_URL ?>/pages/teacher/attendance.php" class="btn btn-sm btn-primary" aria-label="Mark Attendance">
      <i class="bi bi-check2-square me-1" aria-hidden="true"></i>Mark Attendance
    </a>
    <a href="<?= APP_URL ?>/pages/teacher/assignments.php" class="btn btn-sm btn-outline-primary" aria-label="New Assignment">
      <i class="bi bi-journal-plus me-1" aria-hidden="true"></i>New Assignment
    </a>
    <a href="<?= APP_URL ?>/pages/teacher/students.php" class="btn btn-sm btn-outline-secondary" aria-label="My Students">
      <i class="bi bi-people me-1" aria-hidden="true"></i>My Students
    </a>
  </div>
</div>

<!-- KPI Row -->
<div class="row g-3 mb-4" id="tchKpiRow">
  <div class="col-6 col-xl-3">
    <div class="card caspa-card h-100">
      <div class="card-body">
        <div class="d-flex align-items-center justify-content-between mb-2">
          <span class="text-muted small fw-semibold">Assigned Classes</span>
          <span class="caspa-kpi-icon bg-primary-subtle text-primary"><i class="bi bi-easel2" aria-hidden="true"></i></span>
        </div>
        <div class="h3 fw-bold mb-0" id="kpiClasses">&mdash;</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="card caspa-card h-100">
      <div class="card-body">
        <div class="d-flex align-items-center justify-content-between mb-2">
          <span class="text-muted small fw-semibold">Total Students</span>
          <span class="caspa-kpi-icon bg-info-subtle text-info"><i class="bi bi-people" aria-hidden="true"></i></span>
        </div>
        <div class="h3 fw-bold mb-0" id="kpiStudents">&mdash;</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="card caspa-card h-100">
      <div class="card-body">
        <div class="d-flex align-items-center justify-content-between mb-2">
          <span class="text-muted small fw-semibold">Marked Today</span>
          <span class="caspa-kpi-icon bg-success-subtle text-success"><i class="bi bi-check2-circle" aria-hidden="true"></i></span>
        </div>
        <div class="h3 fw-bold mb-0" id="kpiMarked">&mdash;</div>
        <div class="small text-muted" id="kpiUnmarkedNote"></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="card caspa-card h-100">
      <div class="card-body">
        <div class="d-flex align-items-center justify-content-between mb-2">
          <span class="text-muted small fw-semibold">Active Assignments</span>
          <span class="caspa-kpi-icon bg-warning-subtle text-warning"><i class="bi bi-journal-text" aria-hidden="true"></i></span>
        </div>
        <div class="h3 fw-bold mb-0" id="kpiAssignments">&mdash;</div>
      </div>
    </div>
  </div>
</div>

<!-- My Classes -->
<div class="card caspa-card mb-4">
  <div class="card-header bg-transparent d-flex align-items-center justify-content-between py-3">
    <h2 class="h6 fw-bold mb-0"><i class="bi bi-grid-3x3-gap me-2 text-primary" aria-hidden="true"></i>My Classes</h2>
    <a href="<?= APP_URL ?>/pages/teacher/classes.php" class="btn btn-sm btn-link text-decoration-none p-0">View all classes</a>
  </div>
  <div class="card-body" id="tchClassesContainer"></div>
</div>

<!-- Assignments & Announcements -->
<div class="row g-3">
  <div class="col-lg-7">
    <div class="card caspa-card h-100">
      <div class="card-header bg-transparent d-flex align-items-center justify-content-between py-3">
        <h2 class="h6 fw-bold mb-0"><i class="bi bi-calendar-event me-2 text-primary" aria-hidden="true"></i>Upcoming Assignments</h2>
        <a href="<?= APP_URL ?>/pages/teacher/assignments.php" class="btn btn-sm btn-link text-decoration-none p-0">Manage</a>
      </div>
      <div class="card-body p-0" id="tchAssignmentsContainer"></div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card caspa-card h-100">
      <div class="card-header bg-transparent d-flex align-items-center justify-content-between py-3">
        <h2 class="h6 fw-bold mb-0"><i class="bi bi-megaphone me-2 text-primary" aria-hidden="true"></i>Announcements</h2>
        <a href="<?= APP_URL ?>/pages/teacher/communication.php" class="btn btn-sm btn-link text-decoration-none p-0">View all</a>
      </div>
      <div class="card-body" id="tchAnnouncementsContainer"></div>
    </div>
  </div>
</div>

<?php
$inlineJs = <<<'JS'
(function () {
  var appUrl = window.APP_URL || '';

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function greetingForHour() {
    var h = new Date().getHours();
    if (h < 12) return 'Good morning';
    if (h < 17) return 'Good afternoon';
    return 'Good evening';
  }

  function formatDisplayDate(iso) {
    var d = iso ? new Date(iso + 'T00:00:00') : new Date();
    if (isNaN(d.getTime())) d = new Date();
    return d.toLocaleDateString(undefined, { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
  }

  var classesEl = document.getElementById('tchClassesContainer');
  var assignEl = document.getElementById('tchAssignmentsContainer');
  var annEl = document.getElementById('tchAnnouncementsContainer');

  if (window.ui && ui.showSkeleton) {
    ui.showSkeleton(classesEl, 4);
    ui.showSkeleton(assignEl, 4);
    ui.showSkeleton(annEl, 3);
  }

  api.get('/api/dashboard_teacher.php')
    .done(function (data) {
      var teacher = data.teacher || {};
      var kpis = data.kpis || {};
      var classes = data.assigned_classes || [];
      var assignments = data.upcoming_assignments || [];
      var announcements = data.announcements || [];

      document.getElementById('tchGreeting').textContent = greetingForHour() + (teacher.name ? ', ' + teacher.name : '');
      document.getElementById('tchTodayDate').innerHTML = '<i class="bi bi-calendar3 me-1" aria-hidden="true"></i>' + esc(formatDisplayDate(data.today));

      document.getElementById('kpiClasses').textContent = kpis.assigned_classes_count != null ? kpis.assigned_classes_count : '0';
      document.getElementById('kpiStudents').textContent = kpis.total_students_count != null ? kpis.total_students_count : '0';
      document.getElementById('kpiMarked').textContent = (kpis.classes_marked_today != null ? kpis.classes_marked_today : 0) + ' / ' + (kpis.assigned_classes_count != null ? kpis.assigned_classes_count : 0);
      document.getElementById('kpiUnmarkedNote').textContent = kpis.classes_unmarked_today > 0 ? kpis.classes_unmarked_today + ' pending today' : 'All marked today';
      document.getElementById('kpiAssignments').textContent = kpis.active_assignments_count != null ? kpis.active_assignments_count : '0';

      // My Classes
      if (!classes.length) {
        ui.showEmpty(classesEl, 'No classes assigned yet. Contact the admin.');
      } else {
        var html = '<div class="row g-3">';
        classes.forEach(function (c) {
          var subjects = (c.subjects || []).map(function (s) {
            return '<span class="badge bg-light text-dark border me-1 mb-1">' + esc(s.subject_name) + '</span>';
          }).join('') || '<span class="text-muted small">No subjects listed</span>';

          var markedBadge = c.is_attendance_marked
            ? '<span class="badge bg-success-subtle text-success"><i class="bi bi-check-circle me-1" aria-hidden="true"></i>Attendance marked</span>'
            : '<span class="badge bg-warning-subtle text-warning"><i class="bi bi-clock me-1" aria-hidden="true"></i>Not marked today</span>';

          var ctBadge = c.is_class_teacher
            ? '<span class="badge bg-primary-subtle text-primary ms-1">Class Teacher</span>'
            : '';

          var attUrl = appUrl + '/pages/teacher/attendance.php' + (c.first_class_subject_id ? '?class_subject_id=' + encodeURIComponent(c.first_class_subject_id) : '');
          var stuUrl = appUrl + '/pages/teacher/students.php?class_id=' + encodeURIComponent(c.class_id);

          html += '<div class="col-md-6 col-xl-4">' +
            '<div class="card border h-100">' +
              '<div class="card-body d-flex flex-column">' +
                '<div class="d-flex align-items-start justify-content-between gap-2 mb-2">' +
                  '<div>' +
                    '<div class="fw-bold">' + esc(c.display_name || (c.class_name + ' ' + c.class_section)) + ctBadge + '</div>' +
                    '<div class="small text-muted"><i class="bi bi-people me-1" aria-hidden="true"></i>' + esc(c.student_count) + ' students</div>' +
                  '</div>' +
                  markedBadge +
                '</div>' +
                '<div class="mb-3">' + subjects + '</div>' +
                '<div class="mt-auto d-flex gap-2">' +
                  '<a href="' + esc(attUrl) + '" class="btn btn-sm btn-primary flex-fill" aria-label="Take attendance for ' + esc(c.display_name) + '">Attendance</a>' +
                  '<a href="' + esc(stuUrl) + '" class="btn btn-sm btn-outline-secondary flex-fill" aria-label="View students in ' + esc(c.display_name) + '">Students</a>' +
                '</div>' +
              '</div>' +
            '</div>' +
          '</div>';
        });
        html += '</div>';
        classesEl.innerHTML = html;
      }

      // Upcoming Assignments
      if (!assignments.length) {
        assignEl.innerHTML = '<div class="p-4 text-center text-muted small">No upcoming assignments yet.</div>';
      } else {
        var rows = assignments.map(function (a) {
          var badge = a.is_overdue
            ? '<span class="badge bg-danger-subtle text-danger">Overdue</span>'
            : (a.is_due_today ? '<span class="badge bg-warning-subtle text-warning">Due today</span>' : '<span class="badge bg-light text-dark border">' + esc(a.due_date || 'No due date') + '</span>');
          return '<tr>' +
            '<td data-label="Assignment"><div class="fw-semibold">' + esc(a.title) + '</div><div class="small text-muted">' + esc(a.class_name) + ' ' + esc(a.class_section) + ' &middot; ' + esc(a.subject_name) + '</div></td>' +
            '<td data-label="Due">' + badge + '</td>' +
            '<td data-label="Max Marks" class="text-end">' + esc(a.max_marks != null ? a.max_marks : '&mdash;') + '</td>' +
          '</tr>';
        }).join('');
        assignEl.innerHTML =
          '<div class="table-responsive">' +
            '<table class="table table-hover align-middle mb-0 caspa-table caspa-mobile-table">' +
              '<thead><tr><th>Assignment</th><th>Due</th><th class="text-end">Max Marks</th></tr></thead>' +
              '<tbody>' + rows + '</tbody>' +
            '</table>' +
          '</div>';
      }

      // Announcements
      if (!announcements.length) {
        ui.showEmpty(annEl, 'No announcements yet.');
      } else {
        annEl.innerHTML = announcements.map(function (an) {
          return '<div class="border-bottom pb-3 mb-3">' +
            '<div class="fw-semibold mb-1">' + esc(an.title) + '</div>' +
            '<div class="small text-muted mb-1">' + esc(an.body) + '</div>' +
            '<div class="small text-muted"><i class="bi bi-person me-1" aria-hidden="true"></i>' + esc(an.author_name || 'School') + ' &middot; ' + esc(an.published_at || '') + '</div>' +
          '</div>';
        }).join('');
        var last = annEl.lastElementChild;
        if (last) { last.classList.remove('border-bottom', 'pb-3', 'mb-3'); }
      }
    })
    .fail(function (err) {
      var msg = (err && err.message) ? err.message : 'Unable to load dashboard.';
      ui.showError(classesEl, msg);
      ui.showError(assignEl, msg);
      ui.showError(annEl, msg);
      if (window.ui && ui.showToast) ui.showToast(msg, 'danger');
    });
})();
JS;

require_once ROOT . '/includes/layout_footer.php';
?>
