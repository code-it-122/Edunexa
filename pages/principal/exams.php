<?php
/**
 * CASPA School OS – pages/principal/exams.php
 *
 * School Examinations & Academic Results Oversight (Principal & Admin)
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_login();
require_role(['principal', 'admin']);

$user       = current_user();
$pageTitle  = 'Examinations & Results';
$pageRole   = $user['role'];
$activeMenu = 'Examinations';

$breadcrumbs = [
    ['label' => 'Home',         'href' => APP_URL . '/pages/principal/dashboard.php'],
    ['label' => 'Examinations', 'href' => ''],
];

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="mb-1">Examinations & Academic Results</h1>
        <p class="caspa-breadcrumb mb-0">Executive oversight of term exams, grade distributions, and student performance.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <label for="examSelect" class="form-label small fw-semibold text-navy mb-0 text-nowrap">Active Exam:</label>
        <select class="form-select caspa-input" id="examSelect" style="min-width: 260px;">
            <option value="">Loading examinations...</option>
        </select>
        <button class="btn btn-outline-secondary" id="refreshBtn" title="Refresh data">
            <i class="bi bi-arrow-clockwise"></i>
        </button>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="caspa-card p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="small text-muted fw-semibold">Candidates Assessed</div>
                    <div class="h3 fw-bold text-navy mb-0" id="kpiStudents">--</div>
                </div>
                <div class="rounded-circle p-3" style="background: rgba(18, 59, 93, 0.08);">
                    <i class="bi bi-mortarboard text-navy fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="caspa-card p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="small text-muted fw-semibold">Average Score</div>
                    <div class="h3 fw-bold text-teal mb-0" id="kpiAverage">--%</div>
                </div>
                <div class="rounded-circle p-3" style="background: rgba(23, 107, 135, 0.08);">
                    <i class="bi bi-graph-up text-teal fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="caspa-card p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="small text-muted fw-semibold">School Pass Rate</div>
                    <div class="h3 fw-bold text-success mb-0" id="kpiPassRate">--%</div>
                </div>
                <div class="rounded-circle p-3" style="background: rgba(16, 185, 129, 0.08);">
                    <i class="bi bi-check-circle text-success fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="caspa-card p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="small text-muted fw-semibold">Highest Score</div>
                    <div class="h3 fw-bold text-primary mb-0" id="kpiHighest">--%</div>
                </div>
                <div class="rounded-circle p-3" style="background: rgba(59, 130, 246, 0.08);">
                    <i class="bi bi-award text-primary fs-4"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Grade Distribution Card -->
    <div class="col-12 col-lg-5">
        <div class="caspa-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 mb-0 text-navy">Grade Distribution</h2>
                <span class="badge bg-light text-navy border" id="examBadge">Midterm</span>
            </div>
            <p class="small text-muted mb-4">Standardized letter-grade performance across all completed papers.</p>
            
            <div id="gradeBars" class="d-flex flex-column gap-3">
                <!-- Dynamically filled with grade bars -->
                <div class="text-center py-4 text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Loading distribution...</div>
            </div>
        </div>
    </div>

    <!-- Exam Subjects Overview -->
    <div class="col-12 col-lg-7">
        <div class="caspa-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 mb-0 text-navy">Exam Papers & Class Schedules</h2>
                <span class="badge rounded-pill" style="background: rgba(23,107,135,0.12); color: var(--color-teal);" id="papersCount">0 Papers</span>
            </div>
            <div class="table-responsive">
                <table class="table align-middle table-hover mb-0" id="subjectsTable">
                    <thead class="table-light">
                        <tr>
                            <th class="small fw-semibold text-navy">Subject</th>
                            <th class="small fw-semibold text-navy">Class</th>
                            <th class="small fw-semibold text-navy">Exam Date</th>
                            <th class="small fw-semibold text-navy text-end">Max Marks</th>
                        </tr>
                    </thead>
                    <tbody id="subjectsBody">
                        <tr><td colspan="4" class="text-center py-3 text-muted">Loading subjects...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Student Results Roster -->
<div class="caspa-card p-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-3">
        <div>
            <h2 class="h5 mb-1 text-navy">Student Performance Roster</h2>
            <p class="small text-muted mb-0">Consolidated candidate marks and computed grades.</p>
        </div>
        <div class="w-100 w-md-auto" style="max-width: 320px;">
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                <input type="text" id="rosterSearch" class="form-control border-start-0" placeholder="Filter by student name...">
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table align-middle table-hover mb-0" id="rosterTable">
            <thead class="table-light">
                <tr>
                    <th class="small fw-semibold text-navy">Admission No</th>
                    <th class="small fw-semibold text-navy">Student Name</th>
                    <th class="small fw-semibold text-navy">Class</th>
                    <th class="small fw-semibold text-navy text-center">Marks Earned</th>
                    <th class="small fw-semibold text-navy text-center">Percentage</th>
                    <th class="small fw-semibold text-navy text-center">Grade</th>
                </tr>
            </thead>
            <tbody id="rosterBody">
                <tr><td colspan="6" class="text-center py-4 text-muted">Loading student results...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const examSelect   = document.getElementById('examSelect');
    const refreshBtn   = document.getElementById('refreshBtn');
    const rosterSearch = document.getElementById('rosterSearch');

    let allStudents = [];

    function escapeHtml(str) {
        return (str || '').toString().replace(/[&<>"']/g, function(m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
        });
    }

    function getGradeBadgeClass(grade) {
        switch(grade) {
            case 'A+': return 'bg-success text-white';
            case 'A':  return 'bg-teal text-white';
            case 'B+': return 'bg-primary text-white';
            case 'B':  return 'bg-info text-dark';
            case 'C':  return 'bg-warning text-dark';
            default:   return 'bg-danger text-white';
        }
    }

    function loadExamData(examId = '') {
        const url = window.APP_URL + '/api/principal/exams.php' + (examId ? '?exam_id=' + encodeURIComponent(examId) : '');
        
        fetch(url, { credentials: 'same-origin' })
            .then(res => res.json())
            .then(res => {
                if (!res.ok) {
                    alert(res.error || 'Failed to load examination data.');
                    return;
                }
                const data = res.data;

                // Populate Exam Dropdown
                if (data.exams && data.exams.length > 0) {
                    examSelect.innerHTML = data.exams.map(e => 
                        `<option value="${e.id}" ${data.selected_exam && data.selected_exam.id == e.id ? 'selected' : ''}>${escapeHtml(e.name)}</option>`
                    ).join('');
                } else {
                    examSelect.innerHTML = '<option value="">No examinations created</option>';
                }

                if (data.selected_exam) {
                    document.getElementById('examBadge').textContent = (data.selected_exam.term || 'Term') + ' • ' + (data.selected_exam.exam_type || 'Exam');
                }

                // Render KPIs
                const sum = data.summary || {};
                document.getElementById('kpiStudents').textContent = sum.total_students || 0;
                document.getElementById('kpiAverage').textContent  = (sum.average_pct !== undefined ? sum.average_pct : '--') + '%';
                document.getElementById('kpiPassRate').textContent = (sum.pass_rate !== undefined ? sum.pass_rate : '--') + '%';
                document.getElementById('kpiHighest').textContent  = (sum.highest_pct !== undefined ? sum.highest_pct : '--') + '%';

                // Render Grade Distribution
                const dist = data.grade_distribution || {};
                const total = sum.total_students || 1;
                const gradesOrder = ['A+', 'A', 'B+', 'B', 'C', 'D', 'F'];
                const gradeColors = {
                    'A+': 'var(--color-success)',
                    'A':  'var(--color-teal)',
                    'B+': 'var(--color-blue)',
                    'B':  'var(--color-sky)',
                    'C':  'var(--color-warning)',
                    'D':  'var(--color-orange)',
                    'F':  'var(--color-danger)'
                };

                let barsHtml = '';
                gradesOrder.forEach(g => {
                    const count = dist[g] || 0;
                    const pct = Math.round((count / total) * 100);
                    barsHtml += `
                        <div>
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="fw-semibold text-navy small" style="min-width: 28px;">${g}</span>
                                <span class="small text-muted">${count} students (${pct}%)</span>
                            </div>
                            <div class="progress" style="height: 8px; background-color: var(--color-surface-alt);">
                                <div class="progress-bar" role="progressbar" style="width: ${pct}%; background-color: ${gradeColors[g] || 'var(--color-navy)'};"></div>
                            </div>
                        </div>
                    `;
                });
                document.getElementById('gradeBars').innerHTML = barsHtml;

                // Render Exam Subjects Table
                const subs = data.subjects || [];
                document.getElementById('papersCount').textContent = subs.length + ' Papers';
                if (subs.length === 0) {
                    document.getElementById('subjectsBody').innerHTML = '<tr><td colspan="4" class="text-center py-3 text-muted">No papers configured for this examination.</td></tr>';
                } else {
                    document.getElementById('subjectsBody').innerHTML = subs.map(s => `
                        <tr>
                            <td>
                                <div class="fw-semibold text-navy">${escapeHtml(s.subject_name)}</div>
                                <div class="small text-muted">${escapeHtml(s.subject_code || '')}</div>
                            </td>
                            <td><span class="badge bg-light text-navy border">${escapeHtml(s.class_name)} ${escapeHtml(s.class_section || '')}</span></td>
                            <td class="small text-muted"><i class="bi bi-calendar3 me-1"></i>${escapeHtml(s.exam_date || 'TBD')}</td>
                            <td class="text-end fw-semibold text-navy">${Math.round(s.max_marks)}</td>
                        </tr>
                    `).join('');
                }

                // Render Student Performance Roster
                allStudents = data.student_results || [];
                renderRoster(allStudents);
            })
            .catch(err => {
                console.error(err);
                document.getElementById('rosterBody').innerHTML = '<tr><td colspan="6" class="text-center py-4 text-danger">Failed to load exam data.</td></tr>';
            });
    }

    function renderRoster(students) {
        if (!students || students.length === 0) {
            document.getElementById('rosterBody').innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">No student records found.</td></tr>';
            return;
        }

        document.getElementById('rosterBody').innerHTML = students.map(st => `
            <tr>
                <td class="font-monospace small text-navy fw-semibold">${escapeHtml(st.admission_number || '--')}</td>
                <td>
                    <div class="fw-semibold text-navy">${escapeHtml(st.name)}</div>
                </td>
                <td><span class="badge bg-light text-muted border">${escapeHtml(st.class_name)}</span></td>
                <td class="text-center font-monospace">${st.marks_earned} / ${st.max_possible}</td>
                <td class="text-center">
                    <span class="fw-semibold text-navy">${st.percent}%</span>
                </td>
                <td class="text-center">
                    <span class="badge ${getGradeBadgeClass(st.grade)}">${escapeHtml(st.grade)}</span>
                </td>
            </tr>
        `).join('');
    }

    examSelect.addEventListener('change', function() {
        loadExamData(this.value);
    });

    refreshBtn.addEventListener('click', function() {
        loadExamData(examSelect.value);
    });

    rosterSearch.addEventListener('input', function() {
        const query = this.value.toLowerCase().trim();
        if (!query) {
            renderRoster(allStudents);
            return;
        }
        const filtered = allStudents.filter(s => 
            (s.name && s.name.toLowerCase().includes(query)) ||
            (s.admission_number && s.admission_number.toLowerCase().includes(query))
        );
        renderRoster(filtered);
    });

    // Initial load
    loadExamData();
});
</script>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
