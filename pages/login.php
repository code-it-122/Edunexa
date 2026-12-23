<?php
/**
 * CASPA School OS / EduNexa – Modern Redesigned Login Page
 *
 * • Authenticated users → redirected to their role dashboard immediately.
 * • Split-screen educational SaaS layout with official EduNexa branding.
 * • Deep Navy (#123B5D), Education Teal (#176B87), White (#FFFFFF) palette.
 * • Strict preservation of authentication, validation, session, and role redirection.
 */

declare(strict_types=1);

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__));
}

require_once ROOT . '/includes/auth.php';

session_boot();

// ── Already logged in? Redirect to role workspace ────────────────────────────
$user = current_user();
if ($user) {
    $map = [
        'principal' => '/pages/principal/dashboard.php',
        'admin'     => '/pages/admin/dashboard.php',
        'teacher'   => '/pages/teacher/dashboard.php',
        'student'   => '/pages/student/dashboard.php',
        'parent'    => '/pages/parent/dashboard.php',
    ];
    header('Location: ' . APP_URL . ($map[$user['role']] ?? '/'));
    exit;
}

// ── Guest → parse query error ────────────────────────────────────────────────
$errorMsg = '';
if (!empty($_GET['error'])) {
    $errorMsg = htmlspecialchars($_GET['error'], ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log in to EduNexa – School Operating System</title>

    <!-- Inter Font Family -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
          crossorigin="anonymous">

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/images/edunexa-logo.png">

    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- App CSS Variables -->
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/app.css?v=<?= @filemtime(ROOT . '/assets/css/app.css') ?: '1' ?>">

    <!-- App CSS Variables -->
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/app.css?v=<?= @filemtime(ROOT . '/assets/css/app.css') ?: '1' ?>">

    <style>
        :root {
            --brand-navy: var(--color-navy);
            --brand-navy-dark: var(--color-navy-dark);
            --brand-teal: var(--color-teal);
            --brand-teal-light: var(--color-teal-light);
            --brand-teal-subtle: var(--color-teal-soft);
            --brand-surface: var(--color-surface);
            --brand-border: var(--color-border-light);
            --brand-text-dark: var(--color-text);
            --brand-text-muted: var(--color-text-muted);
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            margin: 0;
            padding: 0;
            min-height: 100vh;
            background-color: var(--brand-surface);
            color: var(--brand-text-dark);
            -webkit-font-smoothing: antialiased;
        }

        /* ── Split-Screen Layout ── */
        .login-split-wrapper {
            display: flex;
            min-height: 100vh;
            width: 100%;
        }

        /* ── Left Branding Section ── */
        .branding-panel {
            flex: 1 1 50%;
            background-color: var(--brand-navy, #00246B);
            background: linear-gradient(145deg, var(--brand-navy-dark, #00246B) 0%, var(--brand-turquoise, #0E7490) 52%, var(--brand-blue, #0B5CE0) 100%);
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 3.5rem 4rem;
            color: var(--color-white, #FFFFFF);
            overflow: hidden;
        }
        @keyframes loginFadeIn {
            from { opacity: 0; transform: translateY(8px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .login-card, .branding-hero {
            animation: loginFadeIn 0.35s ease-out both;
        }
        @media (prefers-reduced-motion: reduce) {
            .login-card, .branding-hero { animation: none !important; }
            .btn-brand-primary, .demo-chip { transition: none !important; }
        }

        /* Abstract Background Decor (subtle shapes) */
        .decor-shape {
            position: absolute;
            pointer-events: none;
            border-radius: 50%;
            filter: blur(60px);
            opacity: 0.18;
            z-index: 1;
        }
        .decor-shape-1 {
            width: 460px;
            height: 460px;
            background: var(--brand-turquoise-glow);
            top: -120px;
            right: -100px;
        }
        .decor-shape-2 {
            width: 380px;
            height: 380px;
            background: var(--brand-blue);
            bottom: -80px;
            left: -80px;
        }
        .branding-grid-pattern {
            position: absolute;
            inset: 0;
            background-image: radial-gradient(rgba(255, 255, 255, 0.08) 1px, transparent 1px);
            background-size: 28px 28px;
            opacity: 0.7;
            pointer-events: none;
            z-index: 1;
        }

        .branding-content-layer {
            position: relative;
            z-index: 2;
            display: flex;
            flex-direction: column;
            height: 100%;
            justify-content: space-between;
        }

        /* Top Brand Card */
        .brand-logo-container {
            display: inline-flex;
            align-items: center;
            background: var(--color-white);
            padding: 0.75rem 1.25rem;
            border-radius: 14px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.25);
            max-width: 250px;
        }
        .brand-logo-container img {
            max-height: 52px;
            width: auto;
            object-fit: contain;
            display: block;
        }

        /* Hero Text */
        .branding-hero {
            margin: auto 0;
            padding: 2.5rem 0;
            max-width: 540px;
        }
        .platform-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 14px;
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(10px);
            border-radius: 9999px;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--color-border-light);
            margin-bottom: 1.5rem;
        }
        .platform-pill-dot {
            width: 8px;
            height: 8px;
            background-color: var(--brand-orange);
            border-radius: 50%;
            box-shadow: 0 0 8px var(--brand-orange);
        }
        .branding-hero h1 {
            font-size: 2.35rem;
            font-weight: 800;
            line-height: 1.22;
            letter-spacing: -0.025em;
            color: var(--color-white);
            margin-bottom: 1.25rem;
        }
        .branding-hero p {
            font-size: 1.05rem;
            line-height: 1.65;
            color: var(--color-border);
            margin-bottom: 2rem;
            font-weight: 400;
        }

        /* Feature Badges */
        .branding-features {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        .feature-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.15);
            border-radius: 8px;
            font-size: 0.85rem;
            color: var(--color-surface-alt);
            font-weight: 500;
        }
        .feature-badge i {
            color: var(--color-sky);
            font-size: 1rem;
        }

        /* Branding Footer */
        .branding-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.825rem;
            color: rgba(255, 255, 255, 0.65);
            padding-top: 1.5rem;
            border-top: 1px solid rgba(255, 255, 255, 0.12);
        }
        .branding-footer a {
            color: rgba(255, 255, 255, 0.85);
            text-decoration: none;
            transition: color 0.15s ease;
        }
        .branding-footer a:hover {
            color: var(--color-sky);
        }

        /* ── Right Form Section ── */
        .login-form-panel {
            flex: 1 1 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2.5rem;
            background-color: var(--brand-surface);
            position: relative;
        }

        .login-card {
            width: 100%;
            max-width: 450px;
            background: var(--color-white);
            border-radius: 16px;
            border: 1px solid var(--brand-border);
            box-shadow: 0 4px 6px -1px rgba(18, 59, 93, 0.04), 0 20px 25px -5px rgba(18, 59, 93, 0.08);
            padding: 2.75rem 2.25rem;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        /* Mobile Logo (hidden on desktop) */
        .mobile-brand-header {
            display: none;
            text-align: center;
            margin-bottom: 1.5rem;
        }
        .mobile-brand-header img {
            max-height: 58px;
            width: auto;
            object-fit: contain;
        }

        .login-card-header h2 {
            font-size: 1.625rem;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: var(--brand-navy);
            margin-bottom: 0.35rem;
        }
        .login-card-header p {
            color: var(--brand-text-muted);
            font-size: 0.925rem;
            margin-bottom: 1.75rem;
        }

        /* Form Inputs */
        .caspa-form-label {
            display: block;
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--brand-navy);
            margin-bottom: 0.4rem;
        }

        .input-group-custom {
            position: relative;
            display: flex;
            align-items: center;
        }
        .input-icon-lead {
            position: absolute;
            left: 0.95rem;
            color: var(--brand-text-muted);
            font-size: 1.05rem;
            pointer-events: none;
            z-index: 3;
            transition: color 0.15s ease;
        }
        .input-custom {
            width: 100%;
            height: 48px;
            padding: 0.65rem 1rem 0.65rem 2.65rem;
            font-size: 0.9375rem;
            color: var(--brand-text-dark);
            background-color: var(--color-white);
            border: 1px solid var(--brand-border);
            border-radius: 9px;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .input-custom:focus {
            outline: none;
            border-color: var(--brand-teal);
            box-shadow: 0 0 0 3px rgba(23, 107, 135, 0.18);
        }
        .input-group-custom:focus-within .input-icon-lead {
            color: var(--brand-teal);
        }
        .input-custom.is-invalid {
            border-color: var(--color-danger) !important;
            box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.15) !important;
        }

        /* Password Visibility Toggle */
        .pw-toggle-btn {
            position: absolute;
            right: 0.85rem;
            background: none;
            border: none;
            color: var(--brand-text-muted);
            cursor: pointer;
            padding: 0.25rem;
            font-size: 1.15rem;
            line-height: 1;
            z-index: 3;
            transition: color 0.15s ease;
        }
        .pw-toggle-btn:hover {
            color: var(--brand-navy);
        }
        .pw-toggle-btn:focus-visible {
            outline: 2px solid var(--brand-teal);
            border-radius: 4px;
        }

        .field-error-text {
            font-size: 0.8125rem;
            color: var(--color-danger);
            margin-top: 0.35rem;
            font-weight: 500;
        }

        /* Submit Button */
        .btn-brand-primary {
            width: 100%;
            height: 48px;
            background-color: var(--brand-navy, #1B2289);
            background: linear-gradient(135deg, var(--brand-turquoise, #0E7490) 0%, var(--brand-blue, #0B5CE0) 100%);
            color: var(--color-white);
            font-size: 0.95rem;
            font-weight: 600;
            border: none;
            border-radius: 9px;
            box-shadow: 0 4px 14px rgba(11, 92, 224, 0.25);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.18s ease;
            cursor: pointer;
        }
        .btn-brand-primary:hover:not(:disabled) {
            background: linear-gradient(135deg, var(--brand-turquoise-hover) 0%, var(--brand-navy) 100%);
            box-shadow: 0 6px 18px rgba(11, 92, 224, 0.30);
            transform: translateY(-1px);
            color: var(--color-white);
        }
        .btn-brand-primary:active:not(:disabled) {
            transform: translateY(0);
        }
        .btn-brand-primary:disabled {
            opacity: 0.72;
            cursor: not-allowed;
        }

        /* Security Assurance Strip */
        .security-badge-strip {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            font-size: 0.8rem;
            color: var(--brand-text-muted);
            margin-top: 1.5rem;
            text-align: center;
        }
        .security-badge-strip i {
            color: var(--color-success);
        }

        /* Quick Demo Roles Pill Tray */
        .demo-roles-panel {
            margin-top: 1.75rem;
            padding-top: 1.25rem;
            border-top: 1px dashed var(--brand-border);
        }
        .demo-roles-title {
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            font-weight: 700;
            color: var(--brand-text-muted);
            margin-bottom: 0.65rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .demo-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .demo-chip {
            font-size: 0.775rem;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 6px;
            background: var(--color-surface-alt);
            color: var(--brand-navy);
            border: 1px solid var(--color-border-light);
            cursor: pointer;
            transition: all 0.15s ease;
            text-decoration: none;
        }
        .demo-chip:hover {
            background: var(--brand-teal-subtle);
            color: var(--brand-teal);
            border-color: rgba(23, 107, 135, 0.3);
        }

        /* ── Responsive Rules ── */
        @media (max-width: 767.98px) {
            .login-split-wrapper {
                flex-direction: column;
            }
            .branding-panel {
                flex: 0 0 auto;
                padding: 1.5rem 1.25rem;
                text-align: center;
            }
            .brand-logo-container {
                margin: 0 auto 0.75rem auto;
                padding: 0.5rem 1rem;
            }
            .branding-hero {
                margin: 0 auto;
                padding: 0.25rem 0;
            }
            .branding-hero h1 {
                font-size: 1.25rem;
                margin-bottom: 0.5rem;
            }
            .branding-hero p,
            .branding-features,
            .branding-footer,
            .decor-shape {
                display: none;
            }
            .login-form-panel {
                padding: 1.5rem 1rem;
                align-items: flex-start;
            }
            .login-card {
                padding: 1.75rem 1.25rem;
            }
        }
    </style>
</head>
<body>

<div class="login-split-wrapper">

    <!-- ── Left: Branding Section ── -->
    <div class="branding-panel">
        <div class="decor-shape decor-shape-1"></div>
        <div class="decor-shape decor-shape-2"></div>
        <div class="branding-grid-pattern"></div>

        <div class="branding-content-layer">
            <!-- Brand Logo -->
            <div>
                <div class="brand-logo-container">
                    <img src="<?= APP_URL ?>/assets/images/edunexa-logo.png" alt="EduNexa School Operating System" class="img-fluid">
                </div>
            </div>

            <!-- Hero Message -->
            <div class="branding-hero">
                <div class="platform-pill">
                    <span class="platform-pill-dot"></span>
                    EduNexa School OS
                </div>
                <h1>One platform. Every school.<br>Endless possibilities.</h1>
                <p>
                    Unified school management for Pre-Primary to Grade 12 &mdash; academics, student &amp; parent portals, finance, and HRMS in one calm, role-based workspace.
                </p>

                <div class="branding-features">
                    <div class="feature-badge"><i class="bi bi-book"></i><span>Academics</span></div>
                    <div class="feature-badge"><i class="bi bi-people"></i><span>Students &amp; Parents</span></div>
                    <div class="feature-badge"><i class="bi bi-person-badge"></i><span>Teachers</span></div>
                    <div class="feature-badge"><i class="bi bi-sliders"></i><span>Administration</span></div>
                    <div class="feature-badge"><i class="bi bi-cash-coin"></i><span>Finance &amp; Fees</span></div>
                    <div class="feature-badge"><i class="bi bi-briefcase"></i><span>HRMS</span></div>
                </div>
            </div>

            <!-- Footer / Copyright -->
            <div class="branding-footer">
                <div>&copy; <?= date('Y') ?> EduNexa. All rights reserved.</div>
                <div class="d-flex gap-3">
                    <a href="#" onclick="return false;">Privacy</a>
                    <span>·</span>
                    <a href="#" onclick="return false;">Terms</a>
                    <span>·</span>
                    <a href="#" onclick="return false;">Support</a>
                </div>
            </div>
        </div>
    </div>

    <!-- ── Right: Login Form Section ── -->
    <div class="login-form-panel">
        <div class="login-card">

            <!-- Card Logo & Header -->
            <div class="mb-3">
                <img src="<?= APP_URL ?>/assets/images/edunexa-logo.png" alt="EduNexa Logo" style="max-height:42px;width:auto;">
            </div>
            <div class="login-card-header">
                <h2>Welcome back</h2>
                <p>Enter your credentials to access your workspace</p>
            </div>

            <!-- Server-Side Redirect Alert (e.g. Session Expired) -->
            <?php if ($errorMsg): ?>
            <div class="alert alert-danger py-2 mb-3 d-flex align-items-center" role="alert" style="font-size: 0.875rem; border-left: 4px solid var(--color-danger); border-radius: 6px;">
                <i class="bi bi-exclamation-triangle-fill me-2 fs-6 text-danger"></i>
                <span><?= $errorMsg ?></span>
            </div>
            <?php endif; ?>

            <!-- Client AJAX Error Banner -->
            <div id="loginError" class="alert alert-danger py-2 mb-3 d-none d-flex align-items-center" role="alert" aria-live="assertive" style="font-size: 0.875rem; border-left: 4px solid var(--color-danger); border-radius: 6px;">
                <i class="bi bi-exclamation-circle-fill me-2 fs-6 text-danger"></i>
                <span id="loginErrorMsg"></span>
            </div>

            <!-- Throttle Countdown Banner -->
            <div id="loginCountdown" class="alert alert-warning py-2 mb-3 d-none d-flex align-items-center" role="status" aria-live="polite" style="font-size: 0.875rem; border-left: 4px solid var(--color-warning); border-radius: 6px;">
                <i class="bi bi-clock-history me-2 fs-6 text-warning"></i>
                <span>Too many attempts. Please wait <strong id="cdSeconds"></strong> second(s).</span>
            </div>

            <!-- Form -->
            <form id="loginForm" novalidate autocomplete="on">

                <!-- Email Input -->
                <div class="mb-3">
                    <label for="email" class="caspa-form-label">Email or User ID</label>
                    <div class="input-group-custom">
                        <i class="bi bi-envelope input-icon-lead"></i>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="input-custom"
                            placeholder="name@school.edu"
                            autocomplete="username"
                            autofocus
                            required
                        >
                    </div>
                    <div class="field-error-text d-none" id="emailError"></div>
                </div>

                <!-- Password Input -->
                <div class="mb-3">
                    <label for="password" class="caspa-form-label">Password</label>
                    <div class="input-group-custom">
                        <i class="bi bi-lock input-icon-lead"></i>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="input-custom"
                            placeholder="••••••••"
                            autocomplete="current-password"
                            required
                        >
                        <button
                            type="button"
                            id="pwToggle"
                            class="pw-toggle-btn"
                            aria-label="Show password"
                            aria-pressed="false"
                        >
                            <i class="bi bi-eye" id="pwToggleIcon"></i>
                        </button>
                    </div>
                    <div class="field-error-text d-none" id="passwordError"></div>
                </div>

                <!-- Remember Me Checkbox -->
                <div class="d-flex align-items-center justify-content-between mt-2 mb-4">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" id="rememberMe" style="border-color: var(--brand-border); cursor: pointer;">
                        <label class="form-check-label text-muted small" for="rememberMe" style="cursor: pointer; user-select: none;">
                            Remember this browser
                        </label>
                    </div>
                </div>

                <!-- Submit Button -->
                <button
                    type="submit"
                    id="btnLogin"
                    class="btn-brand-primary"
                >
                    <span id="btnText">Sign In to Workspace</span>
                    <i class="bi bi-arrow-right" id="btnArrow"></i>
                </button>

            </form>

            <!-- Security Footnote -->
            <div class="security-badge-strip">
                <i class="bi bi-shield-lock-fill"></i>
                <span>Institutional Grade 256-bit Session Security</span>
            </div>

            <?php if (!defined('APP_ENV') || strtolower(APP_ENV) !== 'production'): ?>
            <!-- Demo Login Accounts Switcher (Non-production only) -->
            <div class="demo-roles-panel">
                <div class="demo-roles-title">
                    <span><span class="badge bg-warning-subtle text-warning me-1">DEMO</span>Quick Demo Accounts</span>
                    <span class="badge bg-light text-muted border">demo123</span>
                </div>
                <div class="demo-chips">
                    <button type="button" class="demo-chip" data-email="principal@demo.caspa" data-role="Principal">
                        <i class="bi bi-mortarboard me-1"></i>Principal
                    </button>
                    <button type="button" class="demo-chip" data-email="admin@demo.caspa" data-role="Admin">
                        <i class="bi bi-shield me-1"></i>Admin
                    </button>
                    <button type="button" class="demo-chip" data-email="teacher1@demo.caspa" data-role="Teacher">
                        <i class="bi bi-person-badge me-1"></i>Teacher
                    </button>
                    <button type="button" class="demo-chip" data-email="student1@demo.caspa" data-role="Student">
                        <i class="bi bi-backpack me-1"></i>Student
                    </button>
                    <button type="button" class="demo-chip" data-email="parent1@demo.caspa" data-role="Parent">
                        <i class="bi bi-people me-1"></i>Parent
                    </button>
                </div>
            </div>
            <?php endif; ?>

        </div><!-- /.login-card -->
    </div><!-- /.login-form-panel -->

</div><!-- /.login-split-wrapper -->

<!-- jQuery -->
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"
        integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo="
        crossorigin="anonymous"></script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz"
        crossorigin="anonymous"></script>

<script>
/* global $, APP_URL */
const APP_URL = '<?= APP_URL ?>';

$(function () {

    /* ── Show / Hide Password Toggle ─────────────────────────────── */
    $('#pwToggle').on('click', function () {
        const $input  = $('#password');
        const $icon   = $('#pwToggleIcon');
        const showing = $input.attr('type') === 'text';

        $input.attr('type', showing ? 'password' : 'text');
        $icon.toggleClass('bi-eye', showing).toggleClass('bi-eye-slash', !showing);
        $(this).attr('aria-label', showing ? 'Show password' : 'Hide password')
               .attr('aria-pressed', String(!showing));
    });

    /* ── Quick Demo Chip Auto-fill ────────────────────────────────── */
    $('.demo-chip').on('click', function () {
        const email = $(this).data('email');
        $('#email').val(email).removeClass('is-invalid');
        $('#password').val('demo123').removeClass('is-invalid');
        $('#emailError, #passwordError, #loginError').addClass('d-none');
        $('#email').focus();
    });

    /* ── Client-side Field Validation ─────────────────────────────── */
    function setFieldError($input, errorId, msg) {
        $input.addClass('is-invalid');
        $('#' + errorId).text(msg).removeClass('d-none');
    }

    function clearFieldError($input, errorId) {
        $input.removeClass('is-invalid');
        $('#' + errorId).addClass('d-none');
    }

    function validateForm() {
        let valid = true;
        const $email    = $('#email');
        const $password = $('#password');

        // Email
        const emailVal = $email.val().trim();
        if (!emailVal) {
            setFieldError($email, 'emailError', 'Email address or ID is required.');
            valid = false;
        } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
            setFieldError($email, 'emailError', 'Please enter a valid email address.');
            valid = false;
        } else {
            clearFieldError($email, 'emailError');
        }

        // Password
        const pwVal = $password.val();
        if (!pwVal) {
            setFieldError($password, 'passwordError', 'Password is required.');
            valid = false;
        } else {
            clearFieldError($password, 'passwordError');
        }

        return valid;
    }

    // Clear inline error on user typing
    $('#email').on('input', function () { clearFieldError($(this), 'emailError'); });
    $('#password').on('input', function () { clearFieldError($(this), 'passwordError'); });

    /* ── Throttle Countdown Timer ─────────────────────────────────── */
    let countdownTimer = null;

    function startCountdown(seconds) {
        const $cd = $('#loginCountdown');
        const $s  = $('#cdSeconds');
        const $btn = $('#btnLogin');

        $cd.removeClass('d-none');
        $btn.prop('disabled', true);

        let remaining = seconds;
        $s.text(remaining);

        countdownTimer = setInterval(function () {
            remaining--;
            $s.text(remaining);
            if (remaining <= 0) {
                clearInterval(countdownTimer);
                $cd.addClass('d-none');
                $btn.prop('disabled', false);
            }
        }, 1000);
    }

    /* ── AJAX Form Submission ─────────────────────────────────────── */
    $('#loginForm').on('submit', function (e) {
        e.preventDefault();

        // Clear existing error banners
        $('#loginError').addClass('d-none');

        if (!validateForm()) return;

        const $btn = $('#btnLogin');

        // Loading state
        $btn.prop('disabled', true)
            .html('<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Signing in…');

        $.ajax({
            url   : APP_URL + '/api/auth/login.php',
            method: 'POST',
            data  : {
                email   : $('#email').val().trim(),
                password: $('#password').val(),
            },
            dataType: 'json',
        })
        .done(function (res) {
            if (res && res.ok) {
                // Keep button in loading state while redirecting
                $btn.html('<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Redirecting to workspace…');
                window.location.href = res.data.redirect;
            } else {
                showLoginError(res.error || 'An unexpected authentication error occurred.');
            }
        })
        .fail(function (jqXHR) {
            let msg = 'Network or server error. Please try again.';
            let waitSeconds = 0;

            try {
                const json = JSON.parse(jqXHR.responseText);
                if (json && json.error) msg = json.error;

                const match = msg.match(/wait (\d+) second/);
                if (match) waitSeconds = parseInt(match[1], 10);
            } catch (_) { /* ignore */ }

            if (waitSeconds > 0) {
                $('#loginError').addClass('d-none');
                startCountdown(waitSeconds);
            } else {
                showLoginError(msg);
            }

            resetButton();
        });
    });

    function showLoginError(msg) {
        $('#loginErrorMsg').text(msg);
        $('#loginError').removeClass('d-none');
        resetButton();
    }

    function resetButton() {
        if (!countdownTimer || $('#loginCountdown').hasClass('d-none')) {
            $('#btnLogin').prop('disabled', false);
        }
        $('#btnLogin').html('<span id="btnText">Sign In to Workspace</span><i class="bi bi-arrow-right ms-2" id="btnArrow"></i>');
    }

});
</script>

</body>
</html>
