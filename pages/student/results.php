<?php
/**
 * CASPA School OS – pages/student/results.php
 *
 * Student Exams & Results page.
 * Subject-wise grades from the grades + assignments tables.
 * Students see only their own grades (enforced in the API).
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_role('student');

$pageTitle  = 'Exams & Results';
$pageRole   = 'student';
$activeMenu = 'Exams & Results';

$breadcrumbs = [
    ['label' => 'Home',           'href' => APP_URL . '/pages/student/dashboard.php'],
    ['label' => 'Exams & Results','href' => ''],
];

require_once ROOT . '/includes/layout_header.php';
?>

<!-- Page header -->
<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 mb-4">
    <div>
        <h1 class="mb-1">Exams &amp; Results</h1>
        <p class="caspa-breadcrumb mb-0" id="resultsSubtitle">Loading your results…</p>
    </div>
    <div id="overallBadge" class="d-none">
        <span class="badge px-3 py-2 fs-6 fw-semibold" id="overallBadgeText" style="background:rgba(23,107,135,0.1);color:var(--color-teal);border:1px solid rgba(23,107,135,0.2);">
            Overall –%
        </span>
    </div>
</div>

<!-- State container -->
<div id="resultsState" class="p-5 text-center d-none"></div>

<!-- Overall summary row -->
<div id="resultsSummary" class="d-none mb-4">
    <div class="row g-3" id="summaryCards">
        <!-- JS-rendered KPI cards -->
    </div>
</div>

<!-- Subject accordion -->
<div id="subjectAccordion" class="accordion d-none" id="subjectAccordion">
    <!-- JS-rendered accordion items -->
</div>

<?php ob_start(); ?>
$(function () {
    'use strict';

    const $state    = $('#resultsState');
    const $summary  = $('#resultsSummary');
    const $accordion = $('#subjectAccordion');
    const $subtitle  = $('#resultsSubtitle');
    const $overallBadge = $('#overallBadge');
    const $overallBadgeText = $('#overallBadgeText');

    function esc(str) {
        if (str == null) return '';
        return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
            .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    }
    function fmtDate(d) {
        if (!d) return '–';
        const p = d.split('-');
        return new Date(p[0], p[1]-1, p[2]).toLocaleDateString('en-IN', {day:'numeric',month:'short',year:'numeric'});
    }
    function gradeLabel(pct) {
        if (pct === null) return '–';
        if (pct >= 90) return 'A+';
        if (pct >= 80) return 'A';
        if (pct >= 70) return 'B+';
        if (pct >= 60) return 'B';
        if (pct >= 50) return 'C';
        if (pct >= 40) return 'D';
        return 'F';
    }
    function gradeColor(pct) {
        if (pct === null) return 'var(--color-gray-400)';
        if (pct >= 70) return 'var(--color-success)';
        if (pct >= 50) return 'var(--color-warning)';
        return 'var(--color-danger)';
    }
    function gradeBarClass(pct) {
        if (pct === null) return 'bg-secondary';
        if (pct >= 70) return 'bg-success';
        if (pct >= 50) return 'bg-warning';
        return 'bg-danger';
    }
    function iconForIndex(i) {
        const icons = ['bi-calculator','bi-book-half','bi-globe2','bi-flask',
                       'bi-music-note-beamed','bi-palette','bi-cpu','bi-graph-up'];
        const bgs   = ['rgba(23,107,135,0.1)','rgba(91,63,163,0.1)','rgba(16,163,74,0.1)',
                       'rgba(217,119,6,0.1)','rgba(59,130,246,0.1)','rgba(220,38,38,0.1)',
                       'rgba(18,59,93,0.1)','rgba(23,107,135,0.1)'];
        const colors= ['var(--color-teal)','var(--color-purple)','var(--color-success)','var(--color-warning)','var(--color-blue)','var(--color-danger)','var(--color-navy)','var(--color-teal)'];
        return {icon: icons[i % icons.length], bg: bgs[i % bgs.length], color: colors[i % colors.length]};
    }

    function load() {
        $state.removeClass('d-none'); ui.showLoading($state);
        $summary.addClass('d-none');
        $accordion.addClass('d-none');
        $overallBadge.addClass('d-none');

        api.get('/api/my_grades.php')
            .then(data => {
                ui.clearState($state); $state.addClass('d-none');

                const subjects = data.subjects || [];
                if (!subjects.length) {
                    $state.removeClass('d-none');
                    ui.showEmpty($state, 'No assignments or grades have been recorded for your class yet. Check back after your first assessment.');
                    $subtitle.text('No results available yet');
                    return;
                }

                $subtitle.text(esc(data.class_name || '') + ' — subject-wise performance');

                // ── Compute overall ──────────────────────────────
                let totalEarned = 0, totalPossible = 0, gradedSubjects = 0;
                subjects.forEach(s => {
                    if (s.graded_count > 0) {
                        gradedSubjects++;
                        totalEarned   += s.total_marks_earned;
                        totalPossible += subjects.reduce((acc, _s) => {
                            // sum graded-assignment possible marks only
                            return acc;
                        }, 0);
                        // compute graded_possible per subject
                        let gp = 0;
                        s.grades.forEach(g => { if (g.marks_earned !== null) gp += g.max_marks; });
                        totalPossible += gp;
                    }
                });
                const overallPct = totalPossible > 0 ? Math.round((totalEarned / totalPossible) * 100 * 10) / 10 : null;

                if (overallPct !== null) {
                    $overallBadge.removeClass('d-none');
                    $overallBadgeText.text('Overall ' + overallPct + '%')
                        .css('color', gradeColor(overallPct));
                }

                // ── Summary KPI cards ────────────────────────────
                const totalAssignments = subjects.reduce((a,s) => a + s.total_assignments, 0);
                const totalGraded      = subjects.reduce((a,s) => a + s.graded_count, 0);
                $('#summaryCards').html(`
                    <div class="col-6 col-md-3">
                        <div class="caspa-stat-card">
                            <div class="caspa-stat-icon" style="background:rgba(23,107,135,0.1);color:var(--color-teal);">
                                <i class="bi bi-book-half"></i>
                            </div>
                            <div>
                                <div class="caspa-stat-value">${subjects.length}</div>
                                <div class="caspa-stat-label">Subjects</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="caspa-stat-card">
                            <div class="caspa-stat-icon" style="background:rgba(91,63,163,0.1);color:var(--color-purple);">
                                <i class="bi bi-journal-bookmark-fill"></i>
                            </div>
                            <div>
                                <div class="caspa-stat-value">${totalAssignments}</div>
                                <div class="caspa-stat-label">Assignments</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="caspa-stat-card">
                            <div class="caspa-stat-icon" style="background:rgba(16,163,74,0.1);color:var(--color-success);">
                                <i class="bi bi-check2-circle"></i>
                            </div>
                            <div>
                                <div class="caspa-stat-value">${totalGraded}</div>
                                <div class="caspa-stat-label">Graded</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="caspa-stat-card">
                            <div class="caspa-stat-icon" style="background:rgba(217,119,6,0.1);color:var(--color-warning);">
                                <i class="bi bi-hourglass-split"></i>
                            </div>
                            <div>
                                <div class="caspa-stat-value">${totalAssignments - totalGraded}</div>
                                <div class="caspa-stat-label">Pending Grade</div>
                            </div>
                        </div>
                    </div>
                `);
                $summary.removeClass('d-none');

                // ── Subject accordion ────────────────────────────
                const $acc = $accordion.empty();
                subjects.forEach((s, idx) => {
                    const p  = s.average_percent;
                    const ic = iconForIndex(idx);
                    const gradedGrades = s.grades.filter(g => g.marks_earned !== null);

                    // Grade rows
                    let gradeRows = '';
                    if (!s.grades.length) {
                        gradeRows = '<tr><td colspan="5" class="text-center text-muted py-3 fst-italic">No assignments yet for this subject.</td></tr>';
                    } else {
                        s.grades.forEach(g => {
                            const earned = g.marks_earned !== null ? g.marks_earned : null;
                            const pct    = earned !== null && g.max_marks > 0
                                ? Math.round((earned / g.max_marks) * 100) : null;
                            const statusBadge = earned !== null
                                ? `<span class="badge" style="background:${gradeColor(pct)}20;color:${gradeColor(pct)};border:1px solid ${gradeColor(pct)}40;">${gradeLabel(pct)} · ${pct}%</span>`
                                : `<span class="badge bg-secondary-subtle text-secondary border">Pending</span>`;
                            const marksText = earned !== null
                                ? `<span class="fw-semibold" style="color:${gradeColor(pct)};">${earned}</span> / ${g.max_marks}`
                                : `<span class="text-muted">– / ${g.max_marks}</span>`;
                            gradeRows += `
                                <tr>
                                    <td class="fw-medium text-navy" style="font-size:13px;">${esc(g.title)}</td>
                                    <td class="text-muted small">${fmtDate(g.due_date)}</td>
                                    <td class="text-center">${marksText}</td>
                                    <td class="text-center">${statusBadge}</td>
                                    <td class="text-muted small" style="max-width:180px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"
                                        title="${esc(g.feedback || '')}">${esc(g.feedback || '–')}</td>
                                </tr>`;
                        });
                    }

                    // Progress bar value
                    const barWidth = p !== null ? Math.min(100, Math.max(0, p)) : 0;
                    const codeLabel = s.subject_code ? `<span class="font-monospace text-muted" style="font-size:11px;">${esc(s.subject_code)}</span>` : '';

                    $acc.append(`
                    <div class="accordion-item border rounded-3 mb-2 overflow-hidden">
                        <h2 class="accordion-header">
                            <button class="accordion-button ${idx > 0 ? 'collapsed' : ''} py-3 px-4" type="button"
                                    data-bs-toggle="collapse" data-bs-target="#subj${idx}"
                                    aria-expanded="${idx === 0 ? 'true' : 'false'}">
                                <div class="d-flex align-items-center gap-3 w-100 me-3">
                                    <div style="width:36px;height:36px;border-radius:9px;background:${ic.bg};color:${ic.color};display:flex;align-items:center;justify-content:center;font-size:16px;flex-shrink:0;">
                                        <i class="bi ${ic.icon}"></i>
                                    </div>
                                    <div class="flex-grow-1 min-w-0">
                                        <div class="fw-bold text-navy" style="font-size:14px;">${esc(s.subject_name)}</div>
                                        <div class="d-flex align-items-center gap-2 flex-wrap mt-1">
                                            ${codeLabel}
                                            <span class="text-muted small">${s.graded_count} of ${s.total_assignments} graded</span>
                                        </div>
                                    </div>
                                    <div class="text-end flex-shrink-0 d-none d-sm-block" style="min-width:80px;">
                                        <div class="fw-bold" style="font-size:18px;color:${gradeColor(p)};">
                                            ${p !== null ? p + '%' : '–'}
                                        </div>
                                        <div class="fw-semibold" style="font-size:12px;color:${gradeColor(p)};">
                                            ${gradeLabel(p)}
                                        </div>
                                    </div>
                                </div>
                            </button>
                        </h2>
                        <div id="subj${idx}" class="accordion-collapse collapse ${idx === 0 ? 'show' : ''}">
                            <div class="accordion-body pt-0 px-0 pb-0">
                                <!-- Progress bar -->
                                ${p !== null ? `
                                <div class="px-4 pb-3 pt-2 border-top bg-light">
                                    <div class="d-flex justify-content-between small text-muted mb-1">
                                        <span>Performance</span>
                                        <span style="color:${gradeColor(p)};font-weight:600;">${p}%</span>
                                    </div>
                                    <div class="progress" style="height:6px;">
                                        <div class="progress-bar ${gradeBarClass(p)}" style="width:${barWidth}%;"></div>
                                    </div>
                                </div>` : ''}
                                <!-- Grade table -->
                                <div class="table-responsive">
                                    <table class="table caspa-table align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th>Assignment</th>
                                                <th>Due</th>
                                                <th class="text-center">Marks</th>
                                                <th class="text-center">Grade</th>
                                                <th>Feedback</th>
                                            </tr>
                                        </thead>
                                        <tbody>${gradeRows}</tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>`);
                });
                $accordion.removeClass('d-none');
            })
            .catch(err => {
                $state.removeClass('d-none');
                ui.showError($state, err.message || 'Failed to load results. Please try again.');
                $subtitle.text('Could not load results');
            });
    }

    load();
});
<?php $inlineJs = ob_get_clean(); ?>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>