<?php
/**
 * CASPA School OS – pages/principal/timetable.php
 *
 * School Master Timetable Schedule (Principal & Admin):
 * Filter by Class or Teacher with full weekly grid view.
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_login();
require_role(['principal', 'admin']);

$user      = current_user();
$pageTitle = 'Master Timetable';
$pageRole  = $user['role'];
$activeMenu= 'Timetable';

$breadcrumbs = [
    ['label' => 'Home',      'href' => APP_URL . '/pages/principal/dashboard.php'],
    ['label' => 'Timetable', 'href' => ''],
];

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="mb-1">Master School Timetable</h1>
        <p class="caspa-breadcrumb mb-0">Master teaching schedules and period distribution across all grades.</p>
    </div>
</div>

<!-- Filter Bar -->
<div class="caspa-card mb-4 p-3">
    <div class="row g-2 align-items-center">
        <div class="col-12 col-md-5">
            <label for="classSelect" class="form-label small fw-semibold text-navy mb-1">Filter by Class:</label>
            <select class="form-select caspa-input" id="classSelect">
                <option value="">All Classes</option>
            </select>
        </div>
        <div class="col-12 col-md-5">
            <label for="teacherSelect" class="form-label small fw-semibold text-navy mb-1">Filter by Teacher:</label>
            <select class="form-select caspa-input" id="teacherSelect">
                <option value="">All Faculty</option>
            </select>
        </div>
        <div class="col-12 col-md-2 text-md-end pt-md-4">
            <button type="button" class="btn btn-outline-secondary w-100" id="resetBtn">
                <i class="bi bi-x-circle me-1"></i>Reset
            </button>
        </div>
    </div>
</div>

<div id="ttState" class="p-5 text-center d-none"></div>

<!-- Master Schedule Grid -->
<div class="caspa-card p-0 overflow-hidden mb-4" id="ttContainer">
    <div class="p-3 border-bottom bg-white d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-clock-history text-teal fs-5"></i>
            <h2 class="h6 mb-0 text-navy fw-bold" id="gridTitle">Master Weekly Schedule</h2>
        </div>
        <span class="badge bg-light text-navy border" id="slotBadge">Loading…</span>
    </div>
    <div class="table-responsive">
        <table class="table caspa-table align-middle text-center mb-0" id="masterTable">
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
            <tbody id="masterBody">
                <!-- Loaded dynamically -->
            </tbody>
        </table>
    </div>
</div>

<?php ob_start(); ?>
$(function () {
    'use strict';

    const $state = $('#ttState');
    const $container = $('#ttContainer');
    const $classSel = $('#classSelect');
    const $tchSel = $('#teacherSelect');
    const $tbody = $('#masterBody');
    let loadedData = null;

    function esc(s) {
        if (s == null) return '';
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
            .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    }
    function hm(t) { return (t || '').substring(0, 5); }

    function renderGrid() {
        if (!loadedData) return;
        const periods = loadedData.periods || [];
        const slots = loadedData.slots || [];

        $('#slotBadge').text(slots.length + ' scheduled period(s)');
        $tbody.empty();

        if (!slots.length) {
            $tbody.html('<tr><td colspan="6" class="text-center py-5 text-muted">No scheduled timetable periods matching selected filter.</td></tr>');
            return;
        }

        // Group slots by [day_of_week][period_id] -> array of slots (since master may have multiple classes per period)
        const grid = {};
        slots.forEach(function (s) {
            if (!grid[s.day_of_week]) grid[s.day_of_week] = {};
            if (!grid[s.day_of_week][s.period_id]) grid[s.day_of_week][s.period_id] = [];
            grid[s.day_of_week][s.period_id].push(s);
        });

        periods.forEach(function (p) {
            if (p.is_break == 1) {
                $tbody.append(`
                <tr class="table-light">
                    <td class="ps-3 text-start fw-semibold text-muted small">
                        ${esc(p.label)}<br>
                        <span style="font-size: 11px;">${hm(p.start_time)} – ${hm(p.end_time)}</span>
                    </td>
                    <td colspan="5" class="text-center py-2 text-muted fw-medium small" style="background-color: rgba(0,0,0,0.02);">
                        <i class="bi bi-cup-hot me-1"></i> Break / Recess (${hm(p.start_time)} – ${hm(p.end_time)})
                    </td>
                </tr>`);
                return;
            }

            let rowHtml = `
            <tr>
                <td class="ps-3 text-start">
                    <div class="fw-bold text-navy" style="font-size: 13px;">${esc(p.label)}</div>
                    <div class="text-muted" style="font-size: 11px;">${hm(p.start_time)} – ${hm(p.end_time)}</div>
                </td>`;

            for (let day = 1; day <= 5; day++) {
                const daySlots = (grid[day] && grid[day][p.id]) || [];
                if (!daySlots.length) {
                    rowHtml += `<td class="text-muted small p-2"><span class="opacity-50">&mdash;</span></td>`;
                } else {
                    let cellHtml = `<td class="p-2"><div class="d-flex flex-column gap-1">`;
                    daySlots.forEach(function (s) {
                        cellHtml += `
                        <div class="p-2 rounded bg-light border text-start">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="badge bg-secondary-subtle text-navy font-monospace" style="font-size:10px;">${esc(s.class_name)} ${esc(s.class_section)}</span>
                                <span class="text-muted" style="font-size:10px;">${esc(s.room || 'Classroom')}</span>
                            </div>
                            <div class="fw-semibold text-navy mt-1" style="font-size: 12px;">${esc(s.subject_name)}</div>
                            <div class="text-muted" style="font-size: 11px;"><i class="bi bi-person me-1"></i>${esc(s.teacher_name || 'Faculty')}</div>
                        </div>`;
                    });
                    cellHtml += `</div></td>`;
                    rowHtml += cellHtml;
                }
            }
            rowHtml += `</tr>`;
            $tbody.append(rowHtml);
        });
    }

    function loadSchedule() {
        ui.showLoading($state);
        $state.removeClass('d-none');
        $container.addClass('d-none');

        const params = {};
        const cid = $classSel.val();
        const tid = $tchSel.val();
        if (cid) params.class_id = cid;
        if (tid) params.teacher_id = tid;

        api.get('/api/principal/timetable.php', params)
            .then(function (data) {
                ui.clearState($state);
                $state.addClass('d-none');
                $container.removeClass('d-none');
                loadedData = data;

                // Populate dropdowns once
                if ($classSel.children().length <= 1) {
                    (data.classes || []).forEach(function (c) {
                        $classSel.append($('<option>').val(c.id).text(c.name + ' - ' + c.section));
                    });
                }
                if ($tchSel.children().length <= 1) {
                    (data.teachers || []).forEach(function (t) {
                        $tchSel.append($('<option>').val(t.id).text(t.name));
                    });
                }

                renderGrid();
            })
            .catch(function (err) {
                ui.showError($state, err.message || 'Could not load timetable.');
            });
    }

    $classSel.on('change', loadSchedule);
    $tchSel.on('change', loadSchedule);
    $('#resetBtn').on('click', function () {
        $classSel.val('');
        $tchSel.val('');
        loadSchedule();
    });

    loadSchedule();
});
<?php $inlineJs = ob_get_clean(); ?>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
