<?php
/**
 * CASPA School OS – pages/parent/schedule.php
 *
 * Timetable + school calendar for the selected linked child.
 * Role check here; data and child authorization come from api/parent/schedule.php.
 *
 * FIX: the API URL is built from APP_URL (PHP) instead of relying on api.js, because
 * api.js falls back to window.location.origin (http://localhost) when no JS APP_URL
 * exists, which breaks requests when the app lives at http://localhost/Edunexa/.
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_role('parent');

$user      = current_user();
$pageTitle = 'Timetable & Calendar';
$pageRole  = 'parent';
$activeMenu = 'Timetable & Calendar';

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="mb-1">Timetable &amp; Calendar</h1>
        <p class="caspa-breadcrumb mb-0">Your child's weekly periods, school events and assignment due dates.</p>
    </div>
    <div id="childSwitcher" class="d-none d-flex align-items-center gap-2">
        <label for="childSelect" class="form-label mb-0 fw-semibold text-navy">Child</label>
        <select id="childSelect" class="form-select" style="width: auto;"></select>
    </div>
</div>

<div id="childBar" class="caspa-card p-3 mb-4 d-none">
    <div class="d-flex align-items-center gap-3">
        <div class="caspa-stat-icon" style="background-color: rgba(23, 107, 135, 0.12); color: var(--color-teal);"><i class="bi bi-person-fill"></i></div>
        <div>
            <div class="fw-bold text-navy fs-5" id="childName">&mdash;</div>
            <div class="text-muted small"><span id="childClass"></span> &middot; Admission no. <span id="childAdm"></span></div>
        </div>
    </div>
</div>

<ul class="nav nav-pills mb-3" id="scheduleTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" id="tab-timetable" data-bs-toggle="pill" data-bs-target="#pane-timetable" type="button" role="tab" aria-controls="pane-timetable" aria-selected="true">
            <i class="bi bi-clock me-1"></i>Timetable
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="tab-calendar" data-bs-toggle="pill" data-bs-target="#pane-calendar" type="button" role="tab" aria-controls="pane-calendar" aria-selected="false">
            <i class="bi bi-calendar3 me-1"></i>Calendar
        </button>
    </li>
</ul>

<div class="tab-content">
    <!-- Timetable -->
    <div class="tab-pane fade show active" id="pane-timetable" role="tabpanel" aria-labelledby="tab-timetable" tabindex="0">
        <div id="ttState" class="p-5 text-center d-none"></div>
        <div id="ttGrid" class="row g-3"></div>
    </div>

    <!-- Calendar -->
    <div class="tab-pane fade" id="pane-calendar" role="tabpanel" aria-labelledby="tab-calendar" tabindex="0">
        <div class="caspa-card p-0 overflow-hidden">
            <div class="p-3 border-bottom bg-white d-flex justify-content-between align-items-center">
                <button type="button" id="prevMonth" class="btn btn-sm btn-outline-secondary" aria-label="Previous month"><i class="bi bi-chevron-left"></i></button>
                <h2 class="h6 mb-0 text-navy fw-bold" id="monthLabel">&mdash;</h2>
                <button type="button" id="nextMonth" class="btn btn-sm btn-outline-secondary" aria-label="Next month"><i class="bi bi-chevron-right"></i></button>
            </div>
            <div id="calNotice" class="alert alert-light border small m-3 mb-0 d-none"></div>
            <div id="calList" class="p-3"></div>
        </div>
    </div>
</div>

<div id="noChildren" class="caspa-card p-5 text-center d-none">
    <i class="bi bi-person-exclamation text-muted" style="font-size: 2.5rem;"></i>
    <p class="text-muted mt-3 mb-0">No student is linked to your account yet. Please ask the school office to link your child.</p>
</div>

<?php ob_start(); // printed by layout_footer.php after jQuery loads ?>
$(function () {
    'use strict';

    // Absolute URL built by PHP, e.g. http://localhost/Edunexa/api/parent/schedule.php
    const API = <?= json_encode(APP_URL . '/api/parent/schedule.php') ?>;

    const DAY_NAMES = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    const TYPE_META = {
        holiday:        { label: 'Holiday',        style: 'background-color: rgba(23,107,135,0.12); color: var(--color-teal);' },
        exam:           { label: 'Exam',           style: 'background-color: rgba(217,119,6,0.14); color: var(--color-warning);' },
        meeting:        { label: 'Meeting',        style: 'background-color: rgba(59,130,246,0.14); color: var(--color-sky);' },
        event:          { label: 'Event',          style: 'background-color: rgba(18,59,93,0.10); color: var(--color-navy);' },
        other:          { label: 'Other',          style: 'background-color: var(--color-surface-alt); color: var(--color-text-muted);' },
        assignment_due: { label: 'Assignment due', style: 'background-color: var(--color-surface); color: var(--color-navy); border: 1px solid var(--color-border);' }
    };

    let childId = null;
    let viewMonth = (function () {
        const d = new Date();
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
    })();

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function parseDate(s) {
        const p = String(s).split('-');
        return new Date(p[0], p[1] - 1, p[2]);
    }
    function fmtDay(s) {
        return parseDate(s).toLocaleDateString('en-US', { weekday: 'short', day: 'numeric', month: 'short' });
    }
    function fmtFull(s) {
        return parseDate(s).toLocaleDateString('en-US', { day: 'numeric', month: 'short', year: 'numeric' });
    }
    function urlChild() {
        const v = new URLSearchParams(window.location.search).get('student_id');
        return v ? parseInt(v, 10) : null;
    }
    function withChild(params) {
        if (childId) params.student_id = childId;
        return params;
    }
    // Error text that also tells you which URL was called (helps diagnose 404 / wrong base path)
    function errText(err, fallback) {
        return (err && err.message ? err.message : fallback) + '  [' + API + ']';
    }

    function renderChild(d) {
        const s = d.selected;
        const $sel = $('#childSelect').empty();
        if (d.children.length > 1) {
            d.children.forEach(c => $sel.append(
                $('<option>').val(c.id).text(c.name + (c.class_name ? ' (' + c.class_name + ')' : '')).prop('selected', c.id === s.id)));
            $('#childSwitcher').removeClass('d-none');
        } else {
            $('#childSwitcher').addClass('d-none');
        }
        $('#childName').text(s.name);
        $('#childClass').text(s.class_name || 'No class');
        $('#childAdm').text(s.admission_number);
        $('#childBar').removeClass('d-none');
        childId = s.id;
    }

    function showNoChildren() {
        $('#noChildren').removeClass('d-none');
        $('#scheduleTabs, .tab-content').addClass('d-none');
    }

    // ── timetable ───────────────────────────────────────────────────────────
    function loadTimetable() {
        const $state = $('#ttState').removeClass('d-none');
        const $grid  = $('#ttGrid').empty();
        ui.showLoading($state);

        api.get(API, withChild({ action: 'timetable' }))
            .then(d => {
                ui.clearState($state);
                $state.addClass('d-none');
                if (!d.selected) { showNoChildren(); return; }
                renderChild(d);

                if (!d.days.length) {
                    $state.removeClass('d-none');
                    ui.showEmpty($state, "No timetable has been published for your child's class yet.");
                    return;
                }
                d.days.forEach(day => {
                    const isToday = day.day === d.today;
                    const rows = day.slots.map(s => `
                        <div class="py-2 border-bottom d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="fw-semibold text-navy">${escapeHtml(s.subject_name)}</div>
                                <div class="text-muted small">${s.teacher_name ? escapeHtml(s.teacher_name) : ''}${s.room ? (s.teacher_name ? ' &middot; ' : '') + 'Room ' + escapeHtml(s.room) : ''}</div>
                            </div>
                            <div class="text-nowrap small fw-semibold" style="color: var(--color-teal);">${escapeHtml(s.start)} &ndash; ${escapeHtml(s.end)}</div>
                        </div>`).join('');
                    $grid.append(`
                        <div class="col-12 col-md-6 col-xl-4">
                            <div class="caspa-card p-0 overflow-hidden h-100" style="${isToday ? 'border: 2px solid var(--color-teal);' : ''}">
                                <div class="p-3 border-bottom bg-white d-flex justify-content-between align-items-center">
                                    <h3 class="h6 mb-0 text-navy fw-bold">${escapeHtml(DAY_NAMES[day.day] || '')}</h3>
                                    ${isToday ? '<span class="badge" style="background-color: var(--color-teal);">Today</span>' : ''}
                                </div>
                                <div class="px-3">${rows}</div>
                            </div>
                        </div>`);
                });
            })
            .catch(err => {
                ui.clearState($state);
                $state.removeClass('d-none');
                ui.showError($state, errText(err, 'Failed to load the timetable.'));
            });
    }

    // ── calendar ────────────────────────────────────────────────────────────
    function monthLabel(m) {
        const p = m.split('-');
        return new Date(p[0], p[1] - 1, 1).toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
    }
    function shiftMonth(delta) {
        const p = viewMonth.split('-');
        const d = new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1 + delta, 1);
        viewMonth = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
        loadCalendar();
    }

    function loadCalendar() {
        const $list = $('#calList').empty();
        const $note = $('#calNotice').addClass('d-none');
        $('#monthLabel').text(monthLabel(viewMonth));
        ui.showLoading($list);

        api.get(API, withChild({ action: 'calendar', month: viewMonth }))
            .then(d => {
                $list.empty();
                if (!d.selected) { showNoChildren(); return; }
                renderChild(d);

                if (!d.events_ready) {
                    $note.removeClass('d-none').text(d.events_note || 'The school events calendar is not set up yet. Only assignment due dates are shown.');
                }
                if (!d.items.length) {
                    ui.showEmpty($list, 'Nothing scheduled for ' + monthLabel(viewMonth) + '.');
                    return;
                }

                const groups = {};
                d.items.forEach(it => { (groups[it.display_date] = groups[it.display_date] || []).push(it); });

                Object.keys(groups).sort().forEach(date => {
                    const rows = groups[date].map(it => {
                        const meta = TYPE_META[it.type] || TYPE_META.other;
                        let range = '';
                        if (it.ends_on && it.ends_on !== it.starts_on) {
                            range = `<span class="text-muted small ms-2">${escapeHtml(fmtFull(it.starts_on))} &ndash; ${escapeHtml(fmtFull(it.ends_on))}</span>`;
                        }
                        const sub = it.subject_name ? `<div class="text-muted small">${escapeHtml(it.subject_name)}</div>` : '';
                        const desc = it.description
                            ? `<div class="text-secondary small mt-1" style="white-space: pre-wrap;">${escapeHtml(it.description)}</div>` : '';
                        return `<div class="py-2 d-flex align-items-start gap-2">
                            <span class="badge flex-shrink-0" style="${meta.style}">${escapeHtml(meta.label)}</span>
                            <div>
                                <div class="fw-semibold text-navy">${escapeHtml(it.title)}${range}</div>
                                ${sub}${desc}
                            </div>
                        </div>`;
                    }).join('');
                    $list.append(`
                        <div class="mb-3">
                            <div class="fw-bold text-navy border-bottom pb-1 mb-1">${escapeHtml(fmtDay(date))}</div>
                            ${rows}
                        </div>`);
                });
            })
            .catch(err => {
                $list.empty();
                ui.showError($list, errText(err, 'Failed to load the calendar.'));
            });
    }

    // ── wiring ──────────────────────────────────────────────────────────────
    $('#prevMonth').on('click', () => shiftMonth(-1));
    $('#nextMonth').on('click', () => shiftMonth(1));
    $('#childSelect').on('change', function () {
        childId = parseInt(this.value, 10);
        history.replaceState(null, '', '?student_id=' + childId);
        loadTimetable();
        loadCalendar();
    });

    childId = urlChild();
    loadTimetable();
    loadCalendar();
});
<?php $inlineJs = ob_get_clean(); ?>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>