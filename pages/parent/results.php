<?php
/**
 * CASPA School OS – pages/parent/results.php
 *
 * Parent Results & Grades View:
 * Shows grades, percentage progress, subject breakdowns, and teacher feedback
 * for linked children. Access restricted to parent's own children via parent_scope.php.
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/parent_scope.php';

$user = parent_require();

$pageTitle  = 'Academic Results';
$pageRole   = 'parent';
$activeMenu = 'Results';

$breadcrumbs = [
    ['label' => 'Home',    'href' => APP_URL . '/pages/parent/dashboard.php'],
    ['label' => 'Results', 'href' => ''],
];

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="mb-1">Academic Results &amp; Grades</h1>
        <p class="caspa-breadcrumb mb-0" id="resultsSubtitle">Continuous assessment marks and teacher feedback</p>
    </div>
    <div class="d-flex align-items-center gap-2" id="childSelectorWrap">
        <label for="childSelect" class="form-label mb-0 fw-semibold text-navy small text-nowrap d-none" id="childSelectLabel">Select Child:</label>
        <select class="form-select caspa-input d-none" id="childSelect" style="min-width: 220px;"></select>
    </div>
</div>

<div id="resultsState" class="p-5 text-center d-none"></div>

<!-- Results Content -->
<div id="resultsContent" class="d-none">
    <!-- Summary KPIs -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="caspa-kpi-card p-3 h-100 d-flex flex-column justify-content-between">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small fw-medium">Overall Average</span>
                    <div class="rounded-circle d-flex align-items-center justify-content-center text-teal" style="width:38px;height:38px;background:rgba(23,107,135,0.1);flex-shrink:0;">
                        <i class="bi bi-percent fs-5"></i>
                    </div>
                </div>
                <div>
                    <div class="h3 fw-bold text-navy mb-0" id="kpiOverallPct">&ndash;</div>
                    <div class="text-muted small mt-1" id="kpiTotalMarks">&ndash;</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="caspa-kpi-card p-3 h-100 d-flex flex-column justify-content-between">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small fw-medium">Graded Assessments</span>
                    <div class="rounded-circle d-flex align-items-center justify-content-center text-success" style="width:38px;height:38px;background:rgba(22,163,74,0.1);flex-shrink:0;">
                        <i class="bi bi-check2-circle fs-5"></i>
                    </div>
                </div>
                <div>
                    <div class="h3 fw-bold text-navy mb-0" id="kpiGradedCount">0</div>
                    <div class="text-muted small mt-1">Evaluated by teachers</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="caspa-kpi-card p-3 h-100 d-flex flex-column justify-content-between">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small fw-medium">Awaiting Evaluation</span>
                    <div class="rounded-circle d-flex align-items-center justify-content-center text-warning" style="width:38px;height:38px;background:rgba(217,119,6,0.1);flex-shrink:0;">
                        <i class="bi bi-hourglass-split fs-5"></i>
                    </div>
                </div>
                <div>
                    <div class="h3 fw-bold text-navy mb-0" id="kpiAwaitingCount">0</div>
                    <div class="text-muted small mt-1">Pending submission or grading</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="caspa-kpi-card p-3 h-100 d-flex flex-column justify-content-between">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small fw-medium">Performance Status</span>
                    <div class="rounded-circle d-flex align-items-center justify-content-center text-primary" style="width:38px;height:38px;background:rgba(59,130,246,0.1);flex-shrink:0;">
                        <i class="bi bi-graph-up-arrow fs-5"></i>
                    </div>
                </div>
                <div>
                    <div class="h4 fw-bold text-navy mb-0" id="kpiStatusBadge">&ndash;</div>
                    <div class="text-muted small mt-1" id="kpiClassInfo">&ndash;</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Subject Breakdown Cards -->
    <div class="caspa-card p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h6 fw-bold text-navy mb-0"><i class="bi bi-bar-chart-steps me-2 text-teal"></i>Subject-wise Performance</h2>
            <span class="text-muted small" id="subjectCountBadge">Curriculum Progress</span>
        </div>
        <div class="row g-3" id="subjectCards">
            <!-- Dynamically generated -->
        </div>
    </div>

    <!-- Assessment Records Table -->
    <div class="caspa-card p-0 overflow-hidden mb-4">
        <div class="p-3 border-bottom bg-white d-flex justify-content-between align-items-center">
            <h2 class="h6 fw-bold text-navy mb-0"><i class="bi bi-journal-text me-2 text-teal"></i>Assessment Details &amp; Feedback</h2>
            <span class="text-muted small" id="recordCountBadge">0 assessments</span>
        </div>
        <div class="table-responsive">
            <table class="table caspa-table align-middle mb-0" id="recordsTable">
                <thead>
                    <tr>
                        <th>Subject &amp; Assessment</th>
                        <th>Due Date</th>
                        <th class="text-center">Score</th>
                        <th class="text-center">Percentage</th>
                        <th>Teacher Feedback</th>
                        <th>Graded By</th>
                    </tr>
                </thead>
                <tbody id="recordsBody">
                    <!-- Dynamically generated -->
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php ob_start(); ?>
$(function () {
    'use strict';

    const $state = $('#resultsState');
    const $content = $('#resultsContent');
    const $childSelect = $('#childSelect');
    const $childSelectLabel = $('#childSelectLabel');

    function esc(s) {
        if (s == null) return '';
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
            .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    }
    function fmtDate(d) {
        if (!d) return '–';
        const p = d.split('-');
        return new Date(p[0], p[1]-1, p[2]).toLocaleDateString('en-US', {day:'numeric',month:'short',year:'numeric'});
    }

    function loadResults(studentId) {
        ui.showLoading($state);
        $state.removeClass('d-none');
        $content.addClass('d-none');

        const params = studentId ? { student_id: studentId } : {};

        api.get('/api/parent/results.php', params)
            .then(function (data) {
                ui.clearState($state);
                $state.addClass('d-none');
                $content.removeClass('d-none');

                const children = data.children || [];
                const selected = data.selected;
                const summary = data.summary || {};
                const subjects = data.by_subject || [];
                const records = data.records || [];

                // Render child selector if multiple children
                if (children.length > 1) {
                    $childSelect.empty().removeClass('d-none');
                    $childSelectLabel.removeClass('d-none');
                    children.forEach(function (c) {
                        const opt = $('<option>').val(c.id).text(c.name + ' (' + c.class_name + ')');
                        if (selected && selected.id === c.id) opt.prop('selected', true);
                        $childSelect.append(opt);
                    });
                } else if (children.length === 1) {
                    $childSelect.addClass('d-none');
                    $childSelectLabel.addClass('d-none');
                }

                if (!selected) {
                    ui.showEmpty($state, 'No linked children found.');
                    $content.addClass('d-none');
                    return;
                }

                $('#resultsSubtitle').text('Report for ' + selected.name + ' (' + selected.class_name + ' &bull; Adm: ' + selected.admission_number + ')');
                $('#kpiClassInfo').text(selected.class_name);

                // KPIs
                const pct = summary.percent;
                $('#kpiOverallPct').text(pct !== null && pct !== undefined ? pct + '%' : '–');
                $('#kpiTotalMarks').text((summary.total_marks || 0) + ' / ' + (summary.total_max || 0) + ' total marks');
                $('#kpiGradedCount').text(summary.graded_count || 0);
                $('#kpiAwaitingCount').text(summary.awaiting_count || 0);

                if (pct !== null && pct !== undefined) {
                    if (pct >= 80) {
                        $('#kpiStatusBadge').html('<span class="text-success"><i class="bi bi-star-fill me-1"></i>Excellent</span>');
                    } else if (pct >= 60) {
                        $('#kpiStatusBadge').html('<span class="text-primary"><i class="bi bi-hand-thumbs-up me-1"></i>Good Standing</span>');
                    } else {
                        $('#kpiStatusBadge').html('<span class="text-warning"><i class="bi bi-exclamation-circle me-1"></i>Needs Attention</span>');
                    }
                } else {
                    $('#kpiStatusBadge').text('No Grades Yet');
                }

                // Subject cards
                const $subCards = $('#subjectCards').empty();
                if (!subjects.length) {
                    $subCards.html('<div class="col-12 text-muted small p-4 text-center">No subjects with graded assignments yet.</div>');
                } else {
                    $('#subjectCountBadge').text(subjects.length + ' subject' + (subjects.length > 1 ? 's' : '') + ' evaluated');
                    subjects.forEach(function (s) {
                        const spct = s.percent !== null && s.percent !== undefined ? s.percent : 0;
                        const barColor = spct >= 75 ? 'var(--color-success)' : (spct >= 50 ? 'var(--color-warning)' : 'var(--color-danger)');
                        const badgeStyle = spct >= 75 
                            ? 'background:var(--color-success-soft); color:var(--color-success); border:1px solid var(--color-success);' 
                            : (spct >= 50 
                                ? 'background:var(--color-warning-soft); color:var(--color-warning); border:1px solid var(--color-warning);' 
                                : 'background:var(--color-danger-soft); color:var(--color-danger); border:1px solid var(--color-danger);');
                        $subCards.append(`
                        <div class="col-12 col-md-6 col-xl-4">
                            <div class="caspa-kpi-card p-3 h-100 d-flex flex-column justify-content-between" style="border: 1px solid var(--color-border); border-radius: 10px;">
                                <div>
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <div class="d-flex align-items-center gap-2 text-truncate">
                                            <div class="rounded-circle d-flex align-items-center justify-content-center text-teal" style="width:34px;height:34px;background:rgba(23,107,135,0.08);flex-shrink:0;">
                                                <i class="bi bi-book-half"></i>
                                            </div>
                                            <span class="fw-semibold text-navy text-truncate" title="${esc(s.subject_name)}">${esc(s.subject_name)}</span>
                                        </div>
                                        <span class="badge rounded-pill fw-bold" style="${badgeStyle}">${s.percent !== null ? s.percent + '%' : '–'}</span>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center text-muted small mb-2">
                                        <span>Earned Marks:</span>
                                        <span class="fw-semibold text-navy font-monospace">${s.total_marks} / ${s.total_max}</span>
                                    </div>
                                </div>
                                <div>
                                    <div class="d-flex justify-content-between text-muted mb-1" style="font-size:11px;">
                                        <span>Performance Progress</span>
                                        <span>${s.graded_count} assessment${s.graded_count > 1 ? 's' : ''}</span>
                                    </div>
                                    <div class="progress" style="height: 8px; border-radius: 4px; background: var(--color-surface-alt);">
                                        <div class="progress-bar" role="progressbar" style="width: ${spct}%; background-color: ${barColor}; border-radius: 4px;" aria-valuenow="${spct}" aria-valuemin="0" aria-valuemax="100"></div>
                                    </div>
                                </div>
                            </div>
                        </div>`);
                    });
                }

                // Records table
                const $tbody = $('#recordsBody').empty();
                $('#recordCountBadge').text(records.length + ' assessment(s)');

                if (!records.length) {
                    $tbody.html('<tr><td colspan="6" class="text-center py-4 text-muted">No graded assessment records found.</td></tr>');
                } else {
                    records.forEach(function (r) {
                        const rpct = r.percent !== null && r.percent !== undefined ? r.percent : null;
                        const badgeClass = rpct !== null ? (rpct >= 75 ? 'bg-success' : (rpct >= 50 ? 'bg-warning' : 'bg-danger')) : 'bg-secondary';
                        $tbody.append(`
                        <tr>
                            <td>
                                <div class="fw-semibold text-navy">${esc(r.title)}</div>
                                <div class="badge bg-secondary-subtle text-secondary" style="font-size:11px;">${esc(r.subject_name)}</div>
                            </td>
                            <td class="text-muted small">${esc(fmtDate(r.due_date))}</td>
                            <td class="text-center fw-bold text-navy">${r.marks !== null ? r.marks : '–'} <span class="text-muted fw-normal" style="font-size:11px;">/ ${r.max_marks}</span></td>
                            <td class="text-center">
                                ${rpct !== null ? `<span class="badge ${badgeClass}">${rpct}%</span>` : '<span class="text-muted">–</span>'}
                            </td>
                            <td>
                                <div class="small ${r.feedback ? 'text-navy' : 'text-muted italic'}">${esc(r.feedback || 'No written feedback.')}</div>
                            </td>
                            <td class="text-muted small">${esc(r.graded_by_name || 'Teacher')}</td>
                        </tr>`);
                    });
                }
            })
            .catch(function (err) {
                ui.showError($state, err.message || 'Could not load results.');
            });
    }

    $childSelect.on('change', function () {
        loadResults($(this).val());
    });

    loadResults();
});
<?php $inlineJs = ob_get_clean(); ?>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
