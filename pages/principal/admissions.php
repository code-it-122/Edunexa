<?php
/**
 * CASPA School OS – pages/principal/admissions.php
 *
 * Student Admissions & Enrollment Management (Principal & Admin)
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_login();
require_role(['principal', 'admin']);

$user       = current_user();
$pageTitle  = 'Admissions & Enrollment';
$pageRole   = $user['role'];
$activeMenu = 'Admissions';

$breadcrumbs = [
    ['label' => 'Home',       'href' => APP_URL . '/pages/principal/dashboard.php'],
    ['label' => 'Admissions', 'href' => ''],
];

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="mb-1">Admissions & Enrollment</h1>
        <p class="caspa-breadcrumb mb-0">Cohort intake metrics, classroom capacity planning, and student registration.</p>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-secondary" id="refreshBtn">
            <i class="bi bi-arrow-clockwise me-1"></i>Refresh
        </button>
        <a href="<?= APP_URL ?>/pages/admin/students.php" class="btn btn-primary">
            <i class="bi bi-person-plus me-1"></i>New Admission
        </a>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="caspa-card p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="small text-muted fw-semibold">Total Students</div>
                    <div class="h3 fw-bold text-navy mb-0" id="kpiEnrolled">--</div>
                </div>
                <div class="rounded-circle p-3" style="background: rgba(18, 59, 93, 0.08);">
                    <i class="bi bi-people text-navy fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="caspa-card p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="small text-muted fw-semibold">Campus Capacity</div>
                    <div class="h3 fw-bold text-teal mb-0" id="kpiCapacity">--</div>
                </div>
                <div class="rounded-circle p-3" style="background: rgba(23, 107, 135, 0.08);">
                    <i class="bi bi-building text-teal fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="caspa-card p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="small text-muted fw-semibold">Overall Occupancy</div>
                    <div class="h3 fw-bold text-primary mb-0" id="kpiOccupancy">--%</div>
                </div>
                <div class="rounded-circle p-3" style="background: rgba(59, 130, 246, 0.08);">
                    <i class="bi bi-pie-chart text-primary fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="caspa-card p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="small text-muted fw-semibold">Gender Balance</div>
                    <div class="h4 fw-bold text-navy mb-0" id="kpiGender">--</div>
                </div>
                <div class="rounded-circle p-3" style="background: rgba(16, 185, 129, 0.08);">
                    <i class="bi bi-gender-ambiguous text-success fs-4"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Class Capacity Breakdown -->
    <div class="col-12 col-lg-5">
        <div class="caspa-card p-4 h-100">
            <h2 class="h5 mb-1 text-navy">Classroom Capacity & Occupancy</h2>
            <p class="small text-muted mb-4">Utilization against maximum standard class size (35 students per section).</p>
            <div id="capacityBars" class="d-flex flex-column gap-3">
                <div class="text-center py-4 text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Loading capacity...</div>
            </div>
        </div>
    </div>

    <!-- Recent Admissions List -->
    <div class="col-12 col-lg-7">
        <div class="caspa-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h2 class="h5 mb-0 text-navy">Recent Student Admissions</h2>
                    <p class="small text-muted mb-0">Newly enrolled students and admission numbers.</p>
                </div>
                <span class="badge bg-light text-navy border" id="recentCount">20 Records</span>
            </div>

            <div class="table-responsive">
                <table class="table align-middle table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="small fw-semibold text-navy">Admission No</th>
                            <th class="small fw-semibold text-navy">Student Name</th>
                            <th class="small fw-semibold text-navy">Class</th>
                            <th class="small fw-semibold text-navy">Gender</th>
                            <th class="small fw-semibold text-navy text-end">Admitted</th>
                        </tr>
                    </thead>
                    <tbody id="admissionsBody">
                        <tr><td colspan="5" class="text-center py-4 text-muted">Loading admissions...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const refreshBtn = document.getElementById('refreshBtn');

    function escapeHtml(str) {
        return (str || '').toString().replace(/[&<>"']/g, function(m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
        });
    }

    function loadAdmissions() {
        fetch(window.APP_URL + '/api/principal/admissions.php', { credentials: 'same-origin' })
            .then(res => res.json())
            .then(res => {
                if (!res.ok) {
                    alert(res.error || 'Failed to load admissions.');
                    return;
                }
                const data = res.data;
                const ov = data.overview || {};

                document.getElementById('kpiEnrolled').textContent  = ov.total_enrolled || 0;
                document.getElementById('kpiCapacity').textContent  = ov.total_capacity || 0;
                document.getElementById('kpiOccupancy').textContent = (ov.occupancy_pct || 0) + '%';
                document.getElementById('kpiGender').textContent    = (ov.female_pct || 0) + '% F / ' + (ov.male_pct || 0) + '% M';

                // Capacity bars
                const breakdown = data.class_breakdown || [];
                if (breakdown.length === 0) {
                    document.getElementById('capacityBars').innerHTML = '<div class="text-center py-3 text-muted">No classes active.</div>';
                } else {
                    document.getElementById('capacityBars').innerHTML = breakdown.map(c => `
                        <div>
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="fw-semibold text-navy small">${escapeHtml(c.name)} ${escapeHtml(c.section || '')}</span>
                                <span class="small text-muted">${c.enrolled} / ${c.capacity} (${c.occupancy_pct}%)</span>
                            </div>
                            <div class="progress" style="height: 8px; background-color: var(--color-surface-alt);">
                                <div class="progress-bar" role="progressbar" 
                                     style="width: ${c.occupancy_pct}%; background-color: ${c.occupancy_pct >= 90 ? 'var(--color-danger)' : (c.occupancy_pct >= 50 ? 'var(--color-teal)' : 'var(--color-blue)')};">
                                </div>
                            </div>
                        </div>
                    `).join('');
                }

                // Recent admissions
                const recent = data.recent_admissions || [];
                document.getElementById('recentCount').textContent = recent.length + ' Enrolled';
                if (recent.length === 0) {
                    document.getElementById('admissionsBody').innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">No student records found.</td></tr>';
                } else {
                    document.getElementById('admissionsBody').innerHTML = recent.map(s => {
                        const genderBadge = s.gender === 'female' 
                            ? '<span class="badge" style="background: var(--color-pink-soft); color: var(--color-pink);">Female</span>'
                            : (s.gender === 'male' ? '<span class="badge" style="background: var(--color-blue-soft); color: var(--color-blue);">Male</span>' : '<span class="badge bg-secondary">Other</span>');
                        
                        const dateFormatted = s.created_at ? s.created_at.substring(0, 10) : '--';
                        return `
                            <tr>
                                <td class="font-monospace small fw-semibold text-navy">${escapeHtml(s.admission_number || '--')}</td>
                                <td>
                                    <div class="fw-semibold text-navy">${escapeHtml(s.student_name)}</div>
                                    <div class="small text-muted">${escapeHtml(s.student_email || '')}</div>
                                </td>
                                <td><span class="badge bg-light text-navy border">${escapeHtml(s.class_name || 'Unassigned')} ${escapeHtml(s.class_section || '')}</span></td>
                                <td>${genderBadge}</td>
                                <td class="text-end small text-muted">${escapeHtml(dateFormatted)}</td>
                            </tr>
                        `;
                    }).join('');
                }
            })
            .catch(err => {
                console.error(err);
                document.getElementById('admissionsBody').innerHTML = '<tr><td colspan="5" class="text-center py-4 text-danger">Failed to load admissions.</td></tr>';
            });
    }

    refreshBtn.addEventListener('click', loadAdmissions);
    loadAdmissions();
});
</script>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
