<?php
/**
 * CASPA School OS – pages/principal/approvals.php
 *
 * Curriculum & Staff Approvals (Principal & Admin)
 * Review teacher lesson plans, curriculum delivery, and academic materials.
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_login();
require_role(['principal', 'admin']);

$user       = current_user();
$pageTitle  = 'Approvals & Curriculum Review';
$pageRole   = $user['role'];
$activeMenu = 'Approvals';

$breadcrumbs = [
    ['label' => 'Home',      'href' => APP_URL . '/pages/principal/dashboard.php'],
    ['label' => 'Approvals', 'href' => ''],
];

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="mb-1">Curriculum & Staff Approvals</h1>
        <p class="caspa-breadcrumb mb-0">Evaluate weekly lesson plans, instructional objectives, and academic submissions.</p>
    </div>
    <div>
        <button class="btn btn-outline-secondary" id="refreshBtn">
            <i class="bi bi-arrow-clockwise me-1"></i>Refresh
        </button>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="caspa-card p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="small text-muted fw-semibold">Pending Review</div>
                    <div class="h3 fw-bold text-warning mb-0" id="kpiPending">--</div>
                </div>
                <div class="rounded-circle p-3" style="background: rgba(245, 158, 11, 0.1);">
                    <i class="bi bi-hourglass-split text-warning fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="caspa-card p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="small text-muted fw-semibold">Approved Plans</div>
                    <div class="h3 fw-bold text-success mb-0" id="kpiApproved">--</div>
                </div>
                <div class="rounded-circle p-3" style="background: rgba(16, 185, 129, 0.1);">
                    <i class="bi bi-check2-circle text-success fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="caspa-card p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="small text-muted fw-semibold">Needs Revision</div>
                    <div class="h3 fw-bold text-danger mb-0" id="kpiRejected">--</div>
                </div>
                <div class="rounded-circle p-3" style="background: rgba(239, 68, 68, 0.1);">
                    <i class="bi bi-exclamation-triangle text-danger fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="caspa-card p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="small text-muted fw-semibold">Total Submissions</div>
                    <div class="h3 fw-bold text-navy mb-0" id="kpiTotal">--</div>
                </div>
                <div class="rounded-circle p-3" style="background: rgba(18, 59, 93, 0.1);">
                    <i class="bi bi-journal-check text-navy fs-4"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Tabs & Content -->
<div class="caspa-card p-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 border-bottom pb-3 mb-4">
        <ul class="nav nav-pills" id="statusTabs">
            <li class="nav-item">
                <button class="nav-link active" data-status="all">All Plans</button>
            </li>
            <li class="nav-item">
                <button class="nav-link" data-status="submitted">Pending Review <span class="badge bg-warning text-dark ms-1" id="tabPendingBadge">0</span></button>
            </li>
            <li class="nav-item">
                <button class="nav-link" data-status="approved">Approved</button>
            </li>
            <li class="nav-item">
                <button class="nav-link" data-status="rejected">Revisions</button>
            </li>
        </ul>
        <div style="min-width: 240px;">
            <input type="text" id="filterSearch" class="form-control caspa-input" placeholder="Search teacher or topic...">
        </div>
    </div>

    <div id="plansContainer" class="d-flex flex-column gap-3">
        <div class="text-center py-5 text-muted">
            <span class="spinner-border spinner-border-sm me-2"></span>Loading submissions...
        </div>
    </div>
</div>

<!-- Review Modal -->
<div class="modal fade" id="reviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title text-navy" id="modalTitle">Review Lesson Plan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3" id="modalPrompt">Please enter any notes or observations for the instructor.</p>
                <input type="hidden" id="modalPlanId">
                <input type="hidden" id="modalAction">
                
                <div class="mb-3">
                    <label for="reviewNotes" class="form-label small fw-semibold text-navy">Review Notes / Feedback (Optional):</label>
                    <textarea class="form-control" id="reviewNotes" rows="3" placeholder="e.g. Approved. Please ensure interactive lab kits are ready."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirmActionBtn">Confirm</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    let currentStatus = 'all';
    let allPlans = [];

    const container     = document.getElementById('plansContainer');
    const filterSearch  = document.getElementById('filterSearch');
    const refreshBtn    = document.getElementById('refreshBtn');
    const reviewModalEl = document.getElementById('reviewModal');
    const reviewModal   = new bootstrap.Modal(reviewModalEl);

    function escapeHtml(str) {
        return (str || '').toString().replace(/[&<>"']/g, function(m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
        });
    }

    function getStatusBadge(status) {
        switch(status) {
            case 'submitted':
                return '<span class="badge bg-warning text-dark"><i class="bi bi-clock me-1"></i>Pending Review</span>';
            case 'approved':
                return '<span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Approved</span>';
            case 'rejected':
                return '<span class="badge bg-danger"><i class="bi bi-exclamation-octagon me-1"></i>Revision Requested</span>';
            default:
                return '<span class="badge bg-secondary">Draft</span>';
        }
    }

    function loadApprovals() {
        container.innerHTML = '<div class="text-center py-5 text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Loading submissions...</div>';
        
        const url = window.APP_URL + '/api/principal/approvals.php?status=' + encodeURIComponent(currentStatus);
        fetch(url, { credentials: 'same-origin' })
            .then(res => res.json())
            .then(res => {
                if (!res.ok) {
                    container.innerHTML = '<div class="alert alert-danger">' + escapeHtml(res.error || 'Failed to load approvals.') + '</div>';
                    return;
                }
                const data = res.data;
                const sum = data.summary || {};

                document.getElementById('kpiPending').textContent  = sum.pending || 0;
                document.getElementById('kpiApproved').textContent = sum.approved || 0;
                document.getElementById('kpiRejected').textContent = sum.rejected || 0;
                document.getElementById('kpiTotal').textContent    = sum.total || 0;
                document.getElementById('tabPendingBadge').textContent = sum.pending || 0;

                allPlans = data.plans || [];
                renderPlans(allPlans);
            })
            .catch(err => {
                console.error(err);
                container.innerHTML = '<div class="alert alert-danger">Error connecting to approvals server.</div>';
            });
    }

    function renderPlans(plans) {
        if (!plans || plans.length === 0) {
            container.innerHTML = '<div class="text-center py-5 text-muted"><i class="bi bi-inbox fs-2 d-block mb-2 text-muted"></i>No lesson plans found in this category.</div>';
            return;
        }

        container.innerHTML = plans.map(p => `
            <div class="card border p-3" style="border-radius: 8px;">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 mb-2 pb-2 border-bottom">
                    <div>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <h3 class="h6 mb-0 text-navy fw-bold">${escapeHtml(p.title)}</h3>
                            <span class="badge bg-light text-navy border">${escapeHtml(p.subject_name)}</span>
                            <span class="badge bg-light text-muted border">${escapeHtml(p.class_name)} ${escapeHtml(p.class_section || '')}</span>
                        </div>
                        <div class="small text-muted mt-1">
                            <i class="bi bi-person me-1"></i><strong>${escapeHtml(p.teacher_name)}</strong> &bull;
                            <i class="bi bi-calendar-event me-1 ms-2"></i>Planned: ${escapeHtml(p.planned_date)}
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        ${getStatusBadge(p.status)}
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-12 col-md-6">
                        <div class="small fw-semibold text-navy mb-1"><i class="bi bi-bullseye me-1 text-teal"></i>Learning Objectives:</div>
                        <p class="small text-muted mb-0 bg-light p-2 rounded">${escapeHtml(p.objectives || 'None specified')}</p>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="small fw-semibold text-navy mb-1"><i class="bi bi-card-text me-1 text-teal"></i>Instructional Content:</div>
                        <p class="small text-muted mb-0 bg-light p-2 rounded">${escapeHtml(p.content || 'None specified')}</p>
                    </div>
                </div>

                ${p.materials ? `
                    <div class="small text-muted mb-2">
                        <i class="bi bi-paperclip me-1"></i><strong>Materials:</strong> ${escapeHtml(p.materials)}
                    </div>
                ` : ''}

                ${p.review_notes ? `
                    <div class="alert alert-light border small mb-2 p-2">
                        <i class="bi bi-chat-left-quote me-1 text-navy"></i><strong>Principal Notes:</strong> ${escapeHtml(p.review_notes)}
                        ${p.reviewed_at ? `<span class="text-muted ms-2">(${escapeHtml(p.reviewed_at)})</span>` : ''}
                    </div>
                ` : ''}

                ${p.status === 'submitted' ? `
                    <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                        <button type="button" class="btn btn-sm btn-outline-danger btn-review-action" data-id="${p.id}" data-action="reject">
                            <i class="bi bi-x-circle me-1"></i>Request Revision
                        </button>
                        <button type="button" class="btn btn-sm btn-success btn-review-action" data-id="${p.id}" data-action="approve">
                            <i class="bi bi-check-circle me-1"></i>Approve Lesson Plan
                        </button>
                    </div>
                ` : ''}
            </div>
        `).join('');

        // Attach action handlers
        container.querySelectorAll('.btn-review-action').forEach(btn => {
            btn.addEventListener('click', function() {
                const planId = this.getAttribute('data-id');
                const action = this.getAttribute('data-action');
                openReviewModal(planId, action);
            });
        });
    }

    function openReviewModal(planId, action) {
        document.getElementById('modalPlanId').value = planId;
        document.getElementById('modalAction').value = action;
        document.getElementById('reviewNotes').value = '';

        const title = document.getElementById('modalTitle');
        const prompt = document.getElementById('modalPrompt');
        const confirmBtn = document.getElementById('confirmActionBtn');

        if (action === 'approve') {
            title.textContent = 'Approve Lesson Plan';
            prompt.textContent = 'Are you sure you want to approve this lesson plan for instruction?';
            confirmBtn.className = 'btn btn-success';
            confirmBtn.innerHTML = '<i class="bi bi-check-circle me-1"></i>Confirm Approval';
        } else {
            title.textContent = 'Request Revisions';
            prompt.textContent = 'Please specify what adjustments the instructor needs to make.';
            confirmBtn.className = 'btn btn-danger';
            confirmBtn.innerHTML = '<i class="bi bi-exclamation-triangle me-1"></i>Send Feedback';
        }

        reviewModal.show();
    }

    document.getElementById('confirmActionBtn').addEventListener('click', function() {
        const planId = document.getElementById('modalPlanId').value;
        const action = document.getElementById('modalAction').value;
        const notes  = document.getElementById('reviewNotes').value.trim();

        this.disabled = true;
        this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';

        fetch(window.APP_URL + '/api/principal/approvals.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id: planId, action: action, notes: notes })
        })
        .then(res => res.json())
        .then(res => {
            reviewModal.hide();
            this.disabled = false;
            if (res.ok) {
                loadApprovals();
            } else {
                alert(res.error || 'Failed to submit review.');
            }
        })
        .catch(err => {
            reviewModal.hide();
            this.disabled = false;
            console.error(err);
            alert('Network error while saving review.');
        });
    });

    // Tab filtering
    document.querySelectorAll('#statusTabs .nav-link').forEach(tab => {
        tab.addEventListener('click', function(e) {
            e.preventDefault();
            document.querySelectorAll('#statusTabs .nav-link').forEach(t => t.classList.remove('active'));
            this.classList.add('active');
            currentStatus = this.getAttribute('data-status');
            loadApprovals();
        });
    });

    // Search filtering
    filterSearch.addEventListener('input', function() {
        const query = this.value.toLowerCase().trim();
        if (!query) {
            renderPlans(allPlans);
            return;
        }
        const filtered = allPlans.filter(p => 
            (p.title && p.title.toLowerCase().includes(query)) ||
            (p.teacher_name && p.teacher_name.toLowerCase().includes(query)) ||
            (p.subject_name && p.subject_name.toLowerCase().includes(query))
        );
        renderPlans(filtered);
    });

    refreshBtn.addEventListener('click', loadApprovals);

    // Initial load
    loadApprovals();
});
</script>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
