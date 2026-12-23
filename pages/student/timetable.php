<?php
/**
 * CASPA School OS – pages/student/timetable.php
 *
 * Student Timetable page:
 * Dynamic schedule loading from api/student/timetable.php.
 * Displays today's schedule with period status + full weekly interactive timetable grid.
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_login();
require_role('student');

$pageTitle  = 'Timetable';
$pageRole   = 'student';
$activeMenu = 'Timetable';

$breadcrumbs = [
    ['label' => 'Home',      'href' => APP_URL . '/pages/student/dashboard.php'],
    ['label' => 'Timetable', 'href' => ''],
];

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="mb-1">Class Timetable</h1>
        <p class="caspa-breadcrumb mb-0" id="ttSubtitle">Weekly schedule &amp; period timings</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <div class="btn-group" role="group" aria-label="View toggle">
            <button type="button" class="btn btn-outline-secondary btn-sm active" id="viewWeekBtn">
                <i class="bi bi-calendar-week me-1"></i>Full Week
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="viewTodayBtn">
                <i class="bi bi-calendar-day me-1"></i>Today
            </button>
        </div>
    </div>
</div>

<div id="ttState" class="p-5 text-center d-none"></div>

<!-- Today's Schedule Card (visible when selected or on mobile) -->
<div id="todaySection" class="mb-4">
    <div class="caspa-card">
        <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-3">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-sun-fill text-warning fs-5"></i>
                <h2 class="h6 mb-0 text-navy fw-bold" id="todayHeaderTitle">Today's Periods</h2>
            </div>
            <span class="badge bg-light text-navy border" id="todayDateBadge"><?= date('l, d M Y') ?></span>
        </div>
        <div class="row g-3" id="todayCards">
            <!-- Loaded dynamically -->
        </div>
    </div>
</div>

<!-- Full Weekly Timetable Grid -->
<div id="weekSection" class="mb-4">
    <div class="caspa-card p-0 overflow-hidden">
        <div class="p-3 border-bottom bg-white d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-clock-history text-teal fs-5"></i>
                <h2 class="h6 mb-0 text-navy fw-bold">Weekly Schedule (Mon &ndash; Fri)</h2>
            </div>
            <span class="text-muted small" id="classBadge"></span>
        </div>
        <div class="table-responsive">
            <table class="table caspa-table align-middle text-center mb-0" id="weekGridTable">
                <thead>
                    <tr>
                        <th style="width: 130px; text-align: left;" class="ps-3">Period</th>
                        <th>Monday</th>
                        <th>Tuesday</th>
                        <th>Wednesday</th>
                        <th>Thursday</th>
                        <th>Friday</th>
                    </tr>
                </thead>
                <tbody id="weekGridBody">
                    <!-- Loaded dynamically -->
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php ob_start(); ?>
$(function () {
    'use strict';

    const DAYS = {1: 'Monday', 2: 'Tuesday', 3: 'Wednesday', 4: 'Thursday', 5: 'Friday'};
    const $state = $('#ttState');
    const $todaySection = $('#todaySection');
    const $weekSection = $('#weekSection');
    const $todayCards = $('#todayCards');
    const $weekGridBody = $('#weekGridBody');

    function esc(s) {
        if (s == null) return '';
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
            .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    }
    function hm(t) {
        if (!t) return '';
        return String(t).substring(0, 5);
    }

    $('#viewWeekBtn').on('click', function () {
        $(this).addClass('active');
        $('#viewTodayBtn').removeClass('active');
        $weekSection.removeClass('d-none');
        $todaySection.removeClass('d-none');
    });

    $('#viewTodayBtn').on('click', function () {
        $(this).addClass('active');
        $('#viewWeekBtn').removeClass('active');
        $weekSection.addClass('d-none');
        $todaySection.removeClass('d-none');
    });

    ui.showLoading($state);
    $state.removeClass('d-none');
    $todaySection.addClass('d-none');
    $weekSection.addClass('d-none');

    api.get('/api/student/timetable.php')
        .then(function (data) {
            ui.clearState($state);
            $state.addClass('d-none');
            $todaySection.removeClass('d-none');
            $weekSection.removeClass('d-none');

            $('#ttSubtitle').text('Weekly schedule for ' + (data.class_name || 'your class'));
            $('#classBadge').text(data.class_name || '');

            const periods = data.periods || [];
            const slots = data.slots || [];
            const todayDay = data.today_day || 1;

            // Map slots by [day_of_week][period_id]
            const slotMap = {};
            slots.forEach(function (s) {
                if (!slotMap[s.day_of_week]) slotMap[s.day_of_week] = {};
                slotMap[s.day_of_week][s.period_id] = s;
            });

            // 1. Render Today's Cards
            const todaySlots = (slotMap[todayDay] || {});
            let todayHtml = '';
            let count = 0;

            periods.forEach(function (p) {
                if (p.is_break == 1) {
                    todayHtml += `
                    <div class="col-12 col-md-6 col-lg-4">
                        <div class="caspa-card p-3 border-dashed text-center bg-light h-100 d-flex flex-column justify-content-center">
                            <span class="badge bg-secondary-subtle text-secondary align-self-center mb-1">Recess / Break</span>
                            <span class="text-muted small">${hm(p.start_time)} – ${hm(p.end_time)}</span>
                        </div>
                    </div>`;
                    return;
                }

                const s = todaySlots[p.id];
                count++;
                if (s && s.subject_name) {
                    todayHtml += `
                    <div class="col-12 col-md-6 col-lg-4">
                        <div class="caspa-card p-3 border-start border-4 border-teal h-100">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="badge rounded-pill bg-light text-navy border fw-bold">Period ${esc(p.period_number)}</span>
                                <span class="text-muted small"><i class="bi bi-clock me-1"></i>${hm(p.start_time)} – ${hm(p.end_time)}</span>
                            </div>
                            <h3 class="h6 fw-bold text-navy mb-1">${esc(s.subject_name)}</h3>
                            <div class="small text-muted mb-2"><i class="bi bi-person me-1"></i>${esc(s.teacher_name || 'Subject Teacher')}</div>
                            <div class="d-flex justify-content-between align-items-center mt-auto pt-2 border-top">
                                <span class="badge bg-secondary-subtle text-secondary" style="font-size:11px;">${esc(s.subject_code || '')}</span>
                                <span class="text-muted small"><i class="bi bi-geo-alt me-1"></i>${esc(s.room || 'Classroom')}</span>
                            </div>
                        </div>
                    </div>`;
                } else {
                    todayHtml += `
                    <div class="col-12 col-md-6 col-lg-4">
                        <div class="caspa-card p-3 h-100 bg-light">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="badge rounded-pill bg-white text-muted border">Period ${esc(p.period_number)}</span>
                                <span class="text-muted small">${hm(p.start_time)} – ${hm(p.end_time)}</span>
                            </div>
                            <div class="text-muted small mt-2">Study / Free Period</div>
                        </div>
                    </div>`;
                }
            });

            $todayCards.html(todayHtml);

            // 2. Render Weekly Grid Table
            let gridHtml = '';
            periods.forEach(function (p) {
                if (p.is_break == 1) {
                    gridHtml += `
                    <tr class="table-light">
                        <td class="ps-3 text-start fw-semibold text-muted small">
                            ${esc(p.label)}<br>
                            <span class="text-muted fw-normal" style="font-size: 10.5px;">${hm(p.start_time)} – ${hm(p.end_time)}</span>
                        </td>
                        <td colspan="5" class="text-center py-2 text-muted fw-medium small" style="background-color: rgba(0,0,0,0.02);">
                            <i class="bi bi-cup-hot me-1"></i> Break / Recess (${hm(p.start_time)} – ${hm(p.end_time)})
                        </td>
                    </tr>`;
                    return;
                }

                gridHtml += `<tr>`;
                gridHtml += `
                    <td class="ps-3 text-start">
                        <div class="fw-bold text-navy" style="font-size: 13px;">${esc(p.label)}</div>
                        <div class="text-muted" style="font-size: 11px;">${hm(p.start_time)} – ${hm(p.end_time)}</div>
                    </td>`;

                for (let day = 1; day <= 5; day++) {
                    const isToday = (day === todayDay);
                    const s = (slotMap[day] && slotMap[day][p.id]);
                    if (s && s.subject_name) {
                        gridHtml += `
                        <td class="${isToday ? 'bg-light border-teal' : ''} p-2">
                            <div class="p-2 rounded-2 ${isToday ? 'bg-white shadow-sm border' : 'bg-light'}">
                                <div class="fw-semibold text-navy" style="font-size: 12.5px;">${esc(s.subject_name)}</div>
                                <div class="text-muted" style="font-size: 11px;">${esc(s.teacher_name || '')}</div>
                                <div class="text-muted mt-1" style="font-size: 10px;"><i class="bi bi-geo-alt"></i> ${esc(s.room || 'Room 201')}</div>
                            </div>
                        </td>`;
                    } else {
                        gridHtml += `
                        <td class="${isToday ? 'bg-light' : ''} text-muted p-2" style="font-size: 11.5px;">
                            <span class="text-muted opacity-50">&mdash;</span>
                        </td>`;
                    }
                }
                gridHtml += `</tr>`;
            });

            $weekGridBody.html(gridHtml);
        })
        .catch(function (err) {
            ui.showError($state, err.message || 'Could not load timetable.');
        });
});
<?php $inlineJs = ob_get_clean(); ?>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
