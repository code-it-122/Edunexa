<?php
/**
 * CASPA School OS – includes/parent_nav.php
 *
 * Sidebar menu for the PARENT role. Loaded by includes/layout_header.php.
 * Only add a link here once its page exists (no dead links).
 *
 * @return array<int,array{label:string,icon:string,href:string}>
 */

declare(strict_types=1);

return [
    ['label' => 'Dashboard',            'icon' => 'bi-speedometer2',   'href' => APP_URL . '/pages/parent/dashboard.php'],
    ['label' => 'Child Attendance',     'icon' => 'bi-calendar-check', 'href' => APP_URL . '/pages/parent/attendance.php'],
    ['label' => 'Child Assignments',    'icon' => 'bi-journal-text',   'href' => APP_URL . '/pages/parent/assignments.php'],
    ['label' => 'Results',              'icon' => 'bi-bar-chart-line', 'href' => APP_URL . '/pages/parent/results.php'],
    ['label' => 'Timetable & Calendar', 'icon' => 'bi-calendar3',      'href' => APP_URL . '/pages/parent/schedule.php'],
    ['label' => 'Messages',             'icon' => 'bi-chat-dots',      'href' => APP_URL . '/pages/parent/messages.php'],
    ['label' => 'Notices',              'icon' => 'bi-bell',           'href' => APP_URL . '/pages/parent/notices.php'],
    ['label' => 'Profile',              'icon' => 'bi-person-circle',  'href' => APP_URL . '/pages/parent/profile.php'],
];