<?php
/**
 * CASPA School OS – pages/principal/profile.php
 *
 * Executive Profile & Institutional Identity (Principal & Admin)
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';

session_boot();
require_login();
require_role(['principal', 'admin']);

$user       = current_user();
$pageTitle  = 'Institutional Profile';
$pageRole   = $user['role'];
$activeMenu = 'Profile';

$breadcrumbs = [
    ['label' => 'Home',    'href' => APP_URL . '/pages/principal/dashboard.php'],
    ['label' => 'Profile', 'href' => ''],
];

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="mb-1">Principal Profile & Campus Details</h1>
        <p class="caspa-breadcrumb mb-0">Executive leadership credentials, institutional jurisdiction, and account security.</p>
    </div>
</div>

<div class="row g-4">
    <!-- Executive Card -->
    <div class="col-12 col-lg-4">
        <div class="caspa-card p-4 text-center">
            <div class="rounded-circle d-inline-flex align-items-center justify-content-center text-white mb-3" 
                 style="width: 88px; height: 88px; background: linear-gradient(135deg, var(--color-navy) 0%, var(--color-teal) 100%); font-size: 2rem; font-weight: 700;">
                <?= htmlspecialchars(strtoupper(substr($user['name'] ?? 'P', 0, 1))) ?>
            </div>
            <h2 class="h5 mb-1 text-navy fw-bold"><?= htmlspecialchars($user['name'] ?? 'Principal') ?></h2>
            <div class="badge bg-light text-navy border mb-3">Head of Institution</div>
            <p class="small text-muted mb-4">Leading institutional governance, academic rigor, and instructional excellence at CASPA Academy.</p>

            <div class="d-flex justify-content-around text-center pt-3 border-top">
                <div>
                    <div class="h5 fw-bold text-navy mb-0">24</div>
                    <div class="small text-muted">Students</div>
                </div>
                <div class="border-start"></div>
                <div>
                    <div class="h5 fw-bold text-teal mb-0">3</div>
                    <div class="small text-muted">Faculty</div>
                </div>
                <div class="border-start"></div>
                <div>
                    <div class="h5 fw-bold text-primary mb-0">6</div>
                    <div class="small text-muted">Classes</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Institutional & Account Information -->
    <div class="col-12 col-lg-8">
        <div class="caspa-card p-4 mb-4">
            <h2 class="h5 mb-3 text-navy">Account & Institutional Jurisdiction</h2>
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label small text-muted mb-0">Full Name</label>
                    <div class="fw-semibold text-navy"><?= htmlspecialchars($user['name'] ?? '') ?></div>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small text-muted mb-0">Email Address</label>
                    <div class="fw-semibold text-navy"><?= htmlspecialchars($user['email'] ?? '') ?></div>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small text-muted mb-0">Assigned Role</label>
                    <div><span class="badge bg-teal text-white"><?= htmlspecialchars(ucfirst($user['role'] ?? 'principal')) ?></span></div>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small text-muted mb-0">Campus / Institution</label>
                    <div class="fw-semibold text-navy">EduNexa CASPA Main Campus</div>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small text-muted mb-0">Academic Year</label>
                    <div class="fw-semibold text-navy">2025-2026 (Active)</div>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small text-muted mb-0">Account Status</label>
                    <div><span class="badge bg-success">Active & Verified</span></div>
                </div>
            </div>
        </div>

        <div class="caspa-card p-4">
            <h2 class="h5 mb-3 text-navy">Administrative Security & Privileges</h2>
            <ul class="list-unstyled mb-0 d-flex flex-column gap-2 small text-muted">
                <li><i class="bi bi-shield-check text-success me-2"></i>Executive access to master school timetables, period allocations, and teacher schedules.</li>
                <li><i class="bi bi-shield-check text-success me-2"></i>Curriculum oversight with authority to approve or request revisions on teacher lesson plans.</li>
                <li><i class="bi bi-shield-check text-success me-2"></i>School-wide examination oversight, grade band management, and academic reports.</li>
                <li><i class="bi bi-shield-check text-success me-2"></i>Fiscal oversight covering tuition invoicing, collections, and outstanding dues.</li>
            </ul>
        </div>
    </div>
</div>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>
