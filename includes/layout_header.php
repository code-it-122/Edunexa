<?php
/**
 * CASPA School OS – includes/layout_header.php
 *
 * Shared HTML layout header (sidebar + topnav).
 * Every page sets $pageTitle, $pageRole, $activeMenu before including this.
 * Optional: $breadcrumbs (array of ['label'=>'...','href'=>'...'])
 */

declare(strict_types=1);

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__));
}

require_once ROOT . '/config/config.php';
require_once ROOT . '/includes/auth.php';

$user      = current_user();
$userRole  = $user['role']  ?? 'guest';
$userName  = $user['name']  ?? '';
$userEmail = $user['email'] ?? '';

$pageTitle  = $pageTitle  ?? 'CASPA School OS';
$pageRole   = $pageRole   ?? $userRole;
$activeMenu = $activeMenu ?? '';
$breadcrumbs = $breadcrumbs ?? [];

// ── Initials for avatar ──────────────────────────────────────────────────────
$_nameParts = array_filter(explode(' ', trim($userName)));
$_initials  = count($_nameParts) >= 2
    ? strtoupper(substr(reset($_nameParts), 0, 1) . substr(end($_nameParts), 0, 1))
    : strtoupper(substr($userName, 0, 2));

// ── Role-specific sidebar menus ──────────────────────────────────────────────
// Each section: ['section' => 'LABEL', 'items' => [...]]
// Each item: ['label', 'icon', 'href', 'badge' (optional), 'soon' (optional bool)]

$roleMenus = [

    'student' => [
        [
            'section' => 'WORKSPACE',
            'items'   => [
                ['label' => 'Dashboard', 'icon' => 'bi-speedometer2',   'href' => APP_URL . '/pages/student/dashboard.php'],
                ['label' => 'CASPA AI',  'icon' => 'bi-stars',          'href' => APP_URL . '/pages/student/ai.php'],
            ],
        ],
        [
            'section' => 'ACADEMICS',
            'items'   => [
                ['label' => 'Timetable',       'icon' => 'bi-clock',           'href' => APP_URL . '/pages/student/timetable.php'],
                ['label' => 'Assignments',     'icon' => 'bi-journal-text',    'href' => APP_URL . '/pages/student/assignments.php'],
                ['label' => 'Exams & Results', 'icon' => 'bi-bar-chart-line',  'href' => APP_URL . '/pages/student/results.php'],
                ['label' => 'Subjects',        'icon' => 'bi-book-half',       'href' => APP_URL . '/pages/student/subjects.php'],
                ['label' => 'Attendance',      'icon' => 'bi-calendar-check',  'href' => APP_URL . '/pages/student/attendance.php'],
            ],
        ],
        [
            'section' => 'OPERATIONS',
            'items'   => [
                ['label' => 'Library', 'icon' => 'bi-building-fill', 'href' => APP_URL . '/pages/student/library.php'],
            ],
        ],
        [
            'section' => 'ENGAGEMENT',
            'items'   => [
                ['label' => 'Communication', 'icon' => 'bi-chat-left-text', 'href' => APP_URL . '/pages/student/communication.php', 'badge' => ''],
                ['label' => 'Notices',       'icon' => 'bi-bell',           'href' => APP_URL . '/pages/student/notices.php'],
                ['label' => 'My Profile',    'icon' => 'bi-person-lines-fill','href' => APP_URL . '/pages/student/profile.php'],
            ],
        ],
    ],

    'parent' => [
        [
            'section' => 'WORKSPACE',
            'items'   => [
                ['label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'href' => APP_URL . '/pages/parent/dashboard.php'],
            ],
        ],
        [
            'section' => 'ACADEMICS',
            'items'   => [
                ['label' => 'Attendance',           'icon' => 'bi-calendar-check', 'href' => APP_URL . '/pages/parent/attendance.php'],
                ['label' => 'Assignments',          'icon' => 'bi-journal-text',   'href' => APP_URL . '/pages/parent/assignments.php'],
                ['label' => 'Results',              'icon' => 'bi-bar-chart-line', 'href' => APP_URL . '/pages/parent/results.php'],
                ['label' => 'Timetable & Calendar', 'icon' => 'bi-calendar3',      'href' => APP_URL . '/pages/parent/schedule.php'],
            ],
        ],
        [
            'section' => 'ENGAGEMENT',
            'items'   => [
                ['label' => 'Messages', 'icon' => 'bi-chat-dots',     'href' => APP_URL . '/pages/parent/messages.php'],
                ['label' => 'Notices',  'icon' => 'bi-bell',          'href' => APP_URL . '/pages/parent/notices.php'],
                ['label' => 'Profile',  'icon' => 'bi-person-circle', 'href' => APP_URL . '/pages/parent/profile.php'],
            ],
        ],
    ],

    'teacher' => [
        [
            'section' => 'WORKSPACE',
            'items'   => [
                ['label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'href' => APP_URL . '/pages/teacher/dashboard.php'],
                ['label' => 'My Profile', 'icon' => 'bi-person-badge', 'href' => APP_URL . '/pages/teacher/profile.php'],
            ],
        ],
        [
            'section' => 'ACADEMICS',
            'items'   => [
                ['label' => 'My Classes',   'icon' => 'bi-collection',      'href' => APP_URL . '/pages/teacher/classes.php'],
                ['label' => 'My Students',  'icon' => 'bi-people',          'href' => APP_URL . '/pages/teacher/students.php'],
                ['label' => 'Attendance',   'icon' => 'bi-calendar-check',  'href' => APP_URL . '/pages/teacher/attendance.php'],
                ['label' => 'Timetable',    'icon' => 'bi-clock',           'href' => APP_URL . '/pages/teacher/timetable.php'],
                ['label' => 'Assignments',  'icon' => 'bi-journal-text',    'href' => APP_URL . '/pages/teacher/assignments.php'],
                ['label' => 'Marks Entry',  'icon' => 'bi-check2-square',   'href' => APP_URL . '/pages/teacher/marks.php'],
            ],
        ],
        [
            'section' => 'ENGAGEMENT',
            'items'   => [
                ['label' => 'Communication', 'icon' => 'bi-chat-left-text',   'href' => APP_URL . '/pages/teacher/communication.php'],
                ['label' => 'Announcements', 'icon' => 'bi-megaphone',        'href' => APP_URL . '/pages/shared/announcements.php'],
                ['label' => 'Salary Slips',  'icon' => 'bi-file-earmark-text','href' => APP_URL . '/pages/shared/payroll.php'],
            ],
        ],
    ],

    'admin' => [
        [
            'section' => 'WORKSPACE',
            'items'   => [
                ['label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'href' => APP_URL . '/pages/admin/dashboard.php'],
            ],
        ],
        [
            'section' => 'MANAGEMENT',
            'items'   => [
                ['label' => 'Students',   'icon' => 'bi-mortarboard',    'href' => APP_URL . '/pages/admin/students.php'],
                ['label' => 'Staff',      'icon' => 'bi-people',         'href' => APP_URL . '/pages/admin/staff.php'],
                ['label' => 'Teachers',   'icon' => 'bi-person-badge',   'href' => APP_URL . '/pages/admin/teachers.php'],
                ['label' => 'Classes',    'icon' => 'bi-collection',     'href' => APP_URL . '/pages/admin/classes.php'],
                ['label' => 'Subjects',   'icon' => 'bi-book-half',      'href' => APP_URL . '/pages/admin/subjects.php'],
                ['label' => 'Admissions', 'icon' => 'bi-person-plus',    'href' => APP_URL . '/pages/principal/admissions.php'],
            ],
        ],
        [
            'section' => 'ACADEMICS',
            'items'   => [
                ['label' => 'Attendance',   'icon' => 'bi-calendar-check', 'href' => APP_URL . '/pages/admin/attendance.php'],
                ['label' => 'Timetable',    'icon' => 'bi-clock',          'href' => APP_URL . '/pages/principal/timetable.php'],
                ['label' => 'Examinations', 'icon' => 'bi-bar-chart-line', 'href' => APP_URL . '/pages/principal/exams.php'],
            ],
        ],
        [
            'section' => 'OPERATIONS',
            'items'   => [
                ['label' => 'Finance',         'icon' => 'bi-cash-coin',         'href' => APP_URL . '/pages/admin/finance.php'],
                ['label' => 'School Calendar', 'icon' => 'bi-calendar3',         'href' => APP_URL . '/pages/admin/calendar.php'],
                ['label' => 'Announcements',   'icon' => 'bi-megaphone',         'href' => APP_URL . '/pages/admin/announcements.php'],
                ['label' => 'Salary Slips',    'icon' => 'bi-file-earmark-text', 'href' => APP_URL . '/pages/shared/payroll.php'],
            ],
        ],
    ],

    'principal' => [
        [
            'section' => 'WORKSPACE',
            'items'   => [
                ['label' => 'Dashboard',    'icon' => 'bi-speedometer2',       'href' => APP_URL . '/pages/principal/dashboard.php'],
                ['label' => 'Profile',      'icon' => 'bi-person-badge',       'href' => APP_URL . '/pages/principal/profile.php'],
            ],
        ],
        [
            'section' => 'ACADEMICS',
            'items'   => [
                ['label' => 'Timetable',    'icon' => 'bi-clock',              'href' => APP_URL . '/pages/principal/timetable.php'],
                ['label' => 'Examinations', 'icon' => 'bi-bar-chart-line',     'href' => APP_URL . '/pages/principal/exams.php'],
                ['label' => 'Approvals',    'icon' => 'bi-check2-circle',      'href' => APP_URL . '/pages/principal/approvals.php'],
                ['label' => 'Attendance',   'icon' => 'bi-calendar-check',     'href' => APP_URL . '/pages/principal/attendance.php'],
            ],
        ],
        [
            'section' => 'INSTITUTION',
            'items'   => [
                ['label' => 'Students',   'icon' => 'bi-mortarboard', 'href' => APP_URL . '/pages/admin/students.php'],
                ['label' => 'Staff',      'icon' => 'bi-people',      'href' => APP_URL . '/pages/admin/staff.php'],
                ['label' => 'Admissions', 'icon' => 'bi-person-plus', 'href' => APP_URL . '/pages/principal/admissions.php'],
            ],
        ],
        [
            'section' => 'OPERATIONS',
            'items'   => [
                ['label' => 'Fees & Accounts', 'icon' => 'bi-cash-coin',           'href' => APP_URL . '/pages/principal/fees.php'],
                ['label' => 'Reports',         'icon' => 'bi-file-earmark-bar-graph','href' => APP_URL . '/pages/principal/reports.php'],
                ['label' => 'Announcements',   'icon' => 'bi-megaphone',           'href' => APP_URL . '/pages/principal/announcements.php'],
                ['label' => 'Salary Slips',    'icon' => 'bi-file-earmark-text',   'href' => APP_URL . '/pages/shared/payroll.php'],
            ],
        ],
    ],
];

$menuSections = $roleMenus[$pageRole] ?? $roleMenus[$userRole] ?? [];

// ── Student context for sidebar footer ───────────────────────────────────────
$_studentCtx = null;
if (in_array($pageRole, ['student'], true)) {
    try {
        $_pdo = db();
        $_sCtx = $_pdo->prepare("
            SELECT c.name AS class_name, c.section, ay.label AS ay_label
            FROM   students s
            JOIN   classes c        ON c.id  = s.class_id
            JOIN   academic_years ay ON ay.id = c.academic_year_id
            WHERE  s.user_id = :uid
            LIMIT  1
        ");
        $_sCtx->execute([':uid' => (int)($user['id'] ?? 0)]);
        $_studentCtx = $_sCtx->fetch();
    } catch (\Throwable $_e) {
        $_studentCtx = null;
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES) ?> — EduNexa</title>
    <link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/images/edunexa-logo.png">

    <!-- Google Fonts: Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Bootstrap 5.3.3 -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
        integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
        crossorigin="anonymous"
    >

    <!-- Bootstrap Icons 1.11.3 -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >

    <!-- CASPA App CSS -->
    <link href="<?= APP_URL ?>/assets/css/app.css" rel="stylesheet">

    <!-- Global App Configuration -->
    <script>
        window.APP_URL = <?= json_encode(rtrim(APP_URL, '/'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        var APP_URL = window.APP_URL;
    </script>
</head>
<body>

<div class="caspa-wrapper">

<!-- ===================== SIDEBAR ===================== -->
<nav id="sidebarOffcanvas" class="caspa-sidebar" aria-label="Main navigation">

    <!-- Brand -->
    <div class="caspa-sidebar-brand">
        <div class="caspa-sidebar-logo">
            <img src="<?= APP_URL ?>/assets/images/edunexa-logo.png" alt="EduNexa Logo" class="caspa-brand-img">
        </div>
        <span class="caspa-sidebar-appname">EduNexa</span>
        <button type="button" class="caspa-sidebar-close d-lg-none" data-bs-dismiss="offcanvas" aria-label="Close sidebar">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>

    <!-- Nav sections -->
    <div class="caspa-sidebar-nav">
        <?php foreach ($menuSections as $section): ?>
        <div class="caspa-nav-section">
            <span class="caspa-nav-section-label"><?= htmlspecialchars($section['section'], ENT_QUOTES) ?></span>
            <?php foreach ($section['items'] as $item):
                $isActive = ($activeMenu === $item['label']);
                $isSoon   = !empty($item['soon']);
            ?>
            <a
                href="<?= $isSoon ? '#' : htmlspecialchars($item['href'], ENT_QUOTES) ?>"
                class="caspa-nav-link<?= $isActive ? ' active' : '' ?><?= $isSoon ? ' caspa-nav-soon' : '' ?>"
                <?= $isSoon ? 'tabindex="-1" aria-disabled="true"' : '' ?>
            >
                <i class="bi <?= htmlspecialchars($item['icon'], ENT_QUOTES) ?> caspa-nav-icon"></i>
                <span class="caspa-nav-label"><?= htmlspecialchars($item['label'], ENT_QUOTES) ?></span>
                <?php if ($isSoon): ?>
                    <span class="caspa-soon-badge">SOON</span>
                <?php elseif (!empty($item['badge'])): ?>
                    <span class="caspa-nav-badge"><?= htmlspecialchars($item['badge'], ENT_QUOTES) ?></span>
                <?php endif; ?>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Sidebar footer: user info -->
    <div class="caspa-sidebar-footer">
        <div class="caspa-sidebar-user">
            <div class="caspa-sidebar-avatar"><?= htmlspecialchars($_initials, ENT_QUOTES) ?></div>
            <div class="caspa-sidebar-user-info">
                <div class="caspa-sidebar-user-name"><?= htmlspecialchars($userName, ENT_QUOTES) ?></div>
                <?php if ($_studentCtx): ?>
                    <div class="caspa-sidebar-user-meta">
                        <?= htmlspecialchars('Grade ' . $studentCtx_class = $studentCtx_section = '', ENT_QUOTES) ?>
                        <?php
                            $grade   = htmlspecialchars($_studentCtx['class_name'] ?? '', ENT_QUOTES);
                            $section = htmlspecialchars($_studentCtx['section'] ?? '', ENT_QUOTES);
                            $ay      = htmlspecialchars($_studentCtx['ay_label'] ?? '', ENT_QUOTES);
                            echo htmlspecialchars($_studentCtx['class_name'] . ' · Section ' . $_studentCtx['section'], ENT_QUOTES);
                        ?>
                    </div>
                    <div class="caspa-sidebar-privilege">
                        <i class="bi bi-shield-lock-fill"></i>
                        Least-privilege access active<?= $ay ? ' · ' . $ay : '' ?>
                    </div>
                <?php else: ?>
                    <div class="caspa-sidebar-user-meta text-capitalize"><?= htmlspecialchars($pageRole, ENT_QUOTES) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

</nav>

<!-- ===================== TOPNAV ===================== -->
<header class="caspa-topnav">
    <!-- Mobile menu button -->
    <button type="button" class="btn caspa-topnav-menu-btn d-lg-none me-1"
            id="mobileSidebarBtn"
            data-bs-toggle="offcanvas" data-bs-target="#sidebarOffcanvas"
            aria-controls="sidebarOffcanvas" aria-label="Open navigation menu">
        <i class="bi bi-list fs-5"></i>
    </button>

    <a href="<?= APP_URL ?>/index.php" class="d-lg-none d-inline-flex align-items-center me-2 text-decoration-none" aria-label="EduNexa Home">
        <img src="<?= APP_URL ?>/assets/images/edunexa-logo.png" alt="EduNexa" class="caspa-topnav-brand-img">
    </a>

    <!-- Desktop sidebar toggle -->
    <button type="button" id="sidebarToggleBtn" class="btn caspa-topnav-menu-btn d-none d-lg-flex me-3" aria-label="Toggle sidebar">
        <i class="bi bi-layout-sidebar fs-5"></i>
    </button>

    <!-- Search -->
    <div class="caspa-topnav-search">
        <i class="bi bi-search caspa-topnav-search-icon"></i>
        <input type="text" class="caspa-topnav-search-input" placeholder="Search…" aria-label="Search">
    </div>

    <div class="caspa-topnav-right">
        <!-- Campus chip -->
        <div class="caspa-campus-chip d-none d-md-flex">
            <i class="bi bi-geo-alt-fill"></i>
            <span>Main Campus</span>
        </div>

        <!-- Notifications -->
        <button class="caspa-topnav-icon-btn" aria-label="Notifications">
            <i class="bi bi-bell"></i>
        </button>

        <!-- User avatar dropdown -->
        <div class="dropdown">
            <button class="caspa-topnav-avatar-btn dropdown-toggle" data-bs-toggle="dropdown"
                    aria-expanded="false" aria-label="Account menu">
                <div class="caspa-topnav-avatar"><?= htmlspecialchars($_initials, ENT_QUOTES) ?></div>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm border mt-1" style="min-width: 200px;">
                <li>
                    <div class="dropdown-header py-2">
                        <div class="fw-semibold text-navy text-truncate"><?= htmlspecialchars($userName, ENT_QUOTES) ?></div>
                        <div class="small text-muted text-truncate"><?= htmlspecialchars($userEmail, ENT_QUOTES) ?></div>
                    </div>
                </li>
                <li><hr class="dropdown-divider my-1"></li>
                <?php if ($pageRole === 'student'): ?>
                <li><a class="dropdown-item" href="<?= APP_URL ?>/pages/student/profile.php">
                    <i class="bi bi-person me-2 text-muted"></i>My Profile
                </a></li>
                <li><hr class="dropdown-divider my-1"></li>
                <?php endif; ?>
                <li><a class="dropdown-item text-danger" href="<?= APP_URL ?>/logout.php">
                    <i class="bi bi-box-arrow-right me-2"></i>Sign out
                </a></li>
            </ul>
        </div>
    </div>
</header>

<!-- ===================== BREADCRUMBS ===================== -->
<?php if (!empty($breadcrumbs)): ?>
<div class="caspa-breadcrumb-bar">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
            <?php foreach ($breadcrumbs as $i => $crumb): ?>
            <?php if ($i < count($breadcrumbs) - 1 && !empty($crumb['href'])): ?>
            <li class="breadcrumb-item">
                <a href="<?= htmlspecialchars($crumb['href'], ENT_QUOTES) ?>" class="text-decoration-none">
                    <?= htmlspecialchars($crumb['label'], ENT_QUOTES) ?>
                </a>
            </li>
            <?php else: ?>
            <li class="breadcrumb-item active" aria-current="page">
                <?= htmlspecialchars($crumb['label'], ENT_QUOTES) ?>
            </li>
            <?php endif; ?>
            <?php endforeach; ?>
        </ol>
    </nav>
</div>
<?php endif; ?>

<!-- ===================== MAIN CONTENT ===================== -->
<main id="mainContent" class="caspa-main">
    <div class="container-fluid py-4">