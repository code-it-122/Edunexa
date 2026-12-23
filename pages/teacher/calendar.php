<?php
/**
 * CASPA School OS – pages/teacher/calendar.php
 * Month view of assignment due dates and teacher announcements. Data: api/teacher/calendar.php.
 */

declare(strict_types=1);

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_login();
require_role('teacher');

$pageTitle  = 'Calendar';
$activeMenu = 'Timetable';
$extraJs    = [APP_URL . '/assets/js/teacher.js'];

require_once ROOT . '/includes/teacher_layout_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="tch-title">Calendar</h1>
        <p class="tch-sub">Assignment due dates and announcements for your classes.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <button type="button" class="btn btn-outline-secondary" id="calPrev" aria-label="Previous month"><i class="bi bi-chevron-left"></i></button>
        <div class="fw-semibold text-center" id="calLabel" style="min-width:150px"></div>
        <button type="button" class="btn btn-outline-secondary" id="calNext" aria-label="Next month"><i class="bi bi-chevron-right"></i></button>
        <button type="button" class="btn btn-tch ms-2" id="calToday">Today</button>
    </div>
</div>
<div id="calState"></div>
<div class="row g-3">
    <div class="col-12 col-xl-8">
        <div class="tch-panel p-2">
            <div class="table-responsive">
                <table class="table table-bordered mb-0" style="table-layout:fixed;min-width:560px" id="calGrid"></table>
            </div>
        </div>
    </div>
    <div class="col-12 col-xl-4">
        <div class="tch-panel">
            <div class="tch-panel-head"><h2 id="calListTitle">This month</h2></div>
            <div class="tch-panel-body" id="calList"></div>
        </div>
    </div>
</div>

<?php ob_start(); ?>
(function () {
    var cur = new Date(); cur.setDate(1);
    var events = [];
    var selected = null;

    function ym(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0'); }
    function ymd(y, m, d) { return y + '-' + String(m + 1).padStart(2, '0') + '-' + String(d).padStart(2, '0'); }

    function renderGrid() {
        var y = cur.getFullYear(), m = cur.getMonth();
        document.getElementById('calLabel').textContent = tch.MONTHS[m] + ' ' + y;
        var first = new Date(y, m, 1).getDay();            // 0 = Sunday
        var days = new Date(y, m + 1, 0).getDate();
        var today = tch.todayStr();
        var byDate = {};
        events.forEach(function (e) { (byDate[e.date] = byDate[e.date] || []).push(e); });

        var html = '<thead><tr>' + tch.DAYS.map(function (d) { return '<th class="text-center small text-muted fw-semibold">' + d + '</th>'; }).join('') + '</tr></thead><tbody>';
        var day = 1 - first;
        while (day <= days) {
            html += '<tr>';
            for (var i = 0; i < 7; i++, day++) {
                if (day < 1 || day > days) { html += '<td class="bg-light" style="height:92px"></td>'; continue; }
                var key = ymd(y, m, day), list = byDate[key] || [];
                var isToday = key === today, isSel = key === selected;
                html += '<td class="cal-cell p-1" data-date="' + key + '" style="height:92px;vertical-align:top;cursor:pointer;' +
                    (isSel ? 'background:var(--color-blue-badge-bg);' : '') + '">' +
                    '<div class="small fw-semibold ' + (isToday ? 'text-white rounded-circle d-inline-flex align-items-center justify-content-center' : '') + '" style="' +
                    (isToday ? 'width:22px;height:22px;background:var(--color-teal);' : '') + '">' + day + '</div>' +
                    list.slice(0, 2).map(function (e) {
                        return '<div class="text-truncate" style="font-size:.68rem;border-radius:4px;padding:1px 4px;margin-top:2px;' +
                            (e.type === 'assignment' ? 'background:var(--color-mint-soft);color:var(--color-mint-text);' : 'background:var(--color-amber-badge-bg);color:var(--color-amber-badge-tx);') + '">' + tch.esc(e.title) + '</div>';
                    }).join('') +
                    (list.length > 2 ? '<div style="font-size:.66rem" class="text-muted">+' + (list.length - 2) + ' more</div>' : '') + '</td>';
            }
            html += '</tr>';
        }
        document.getElementById('calGrid').innerHTML = html + '</tbody>';
    }

    function renderList() {
        var list = selected ? events.filter(function (e) { return e.date === selected; }) : events;
        document.getElementById('calListTitle').textContent = selected ? tch.fmtDate(selected) : 'This month';
        var box = document.getElementById('calList');
        if (!list.length) { box.innerHTML = '<div class="text-muted small">Nothing scheduled.</div>'; return; }
        box.innerHTML = list.map(function (e) {
            var body = '<div class="fw-semibold small">' + tch.esc(e.title) + '</div><div class="text-muted" style="font-size:.74rem">' +
                tch.esc((selected ? '' : tch.fmtDate(e.date) + ' \u00b7 ') + e.meta) + '</div>';
            var wrap = '<div class="d-flex gap-2 mb-3"><span class="mt-1 rounded-circle flex-shrink-0" style="width:8px;height:8px;background:' +
                (e.type === 'assignment' ? 'var(--color-teal)' : 'var(--color-warning)') + '"></span><div>' + body + '</div></div>';
            return e.link ? '<a class="text-decoration-none text-reset d-block" href="' + tch.url(e.link) + '">' + wrap + '</a>' : wrap;
        }).join('');
    }

    function load() {
        ui.showLoading('#calState', 'Loading calendar\u2026');
        api.get('/api/teacher/calendar.php', { month: ym(cur) }).then(function (d) {
            ui.clearState('#calState');
            events = d.events || [];
            selected = null;
            renderGrid(); renderList();
        }).catch(function (err) { ui.showError('#calState', err.message); });
    }

    document.getElementById('calPrev').addEventListener('click', function () { cur.setMonth(cur.getMonth() - 1); load(); });
    document.getElementById('calNext').addEventListener('click', function () { cur.setMonth(cur.getMonth() + 1); load(); });
    document.getElementById('calToday').addEventListener('click', function () { cur = new Date(); cur.setDate(1); load(); });
    document.getElementById('calGrid').addEventListener('click', function (e) {
        var td = e.target.closest('.cal-cell');
        if (!td) { return; }
        selected = selected === td.getAttribute('data-date') ? null : td.getAttribute('data-date');
        renderGrid(); renderList();
    });

    load();
})();
<?php
$inlineJs = ob_get_clean();

require_once ROOT . '/includes/layout_footer.php';