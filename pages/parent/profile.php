<?php
/**
 * CASPA School OS – pages/parent/profile.php
 *
 * The logged-in parent's own profile. Phone and occupation are editable;
 * name and e-mail are read-only. Data and saving go through api/parent/profile.php.
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/includes/parent_scope.php';   // loads auth, db, response

session_boot();
require_role('parent');

$user      = current_user();
$pageTitle = 'Profile';
$pageRole  = 'parent';
$activeMenu = 'Profile';
$csrf      = parent_csrf_token();

require_once ROOT . '/includes/layout_header.php';
?>

<div class="caspa-page-header mb-4">
    <h1 class="mb-1">My Profile</h1>
    <p class="caspa-breadcrumb mb-0">Your contact details and the children linked to your account.</p>
</div>

<div id="stateContainer" class="p-5 text-center d-none"></div>

<div id="profileContent" class="row g-4 d-none">
    <!-- Details -->
    <div class="col-12 col-lg-6">
        <div class="caspa-card p-0 overflow-hidden h-100">
            <div class="p-3 border-bottom bg-white d-flex align-items-center gap-2">
                <i class="bi bi-person-badge text-navy fs-5"></i>
                <h2 class="h6 mb-0 text-navy fw-bold">Contact details</h2>
            </div>
            <div class="p-3">
                <div id="formError" class="alert alert-danger small d-none" role="alert"></div>

                <div class="mb-3">
                    <label for="pName" class="form-label fw-semibold">Name</label>
                    <input type="text" id="pName" class="form-control caspa-input" readonly>
                </div>
                <div class="mb-3">
                    <label for="pEmail" class="form-label fw-semibold">Email</label>
                    <input type="email" id="pEmail" class="form-control caspa-input" readonly>
                    <div class="form-text">Name and email are managed by the school office.</div>
                </div>
                <div class="mb-3">
                    <label for="pPhone" class="form-label fw-semibold">Phone</label>
                    <input type="text" id="pPhone" class="form-control caspa-input" maxlength="30" autocomplete="tel">
                </div>
                <div class="mb-3">
                    <label for="pOccupation" class="form-label fw-semibold">Occupation</label>
                    <input type="text" id="pOccupation" class="form-control caspa-input" maxlength="100">
                </div>
                <button type="button" id="saveBtn" class="btn btn-caspa-primary">
                    <i class="bi bi-check2 me-1"></i>Save changes
                </button>
            </div>
        </div>
    </div>

    <!-- Linked children -->
    <div class="col-12 col-lg-6">
        <div class="caspa-card p-0 overflow-hidden h-100">
            <div class="p-3 border-bottom bg-white d-flex align-items-center gap-2">
                <i class="bi bi-people text-navy fs-5"></i>
                <h2 class="h6 mb-0 text-navy fw-bold">Linked children</h2>
            </div>
            <div id="childList" class="p-3"></div>
        </div>
    </div>
</div>

<?php ob_start(); // printed by layout_footer.php after jQuery loads ?>
$(function () {
    'use strict';

    const API  = '/api/parent/profile.php';
    const CSRF = <?= json_encode($csrf) ?>;

    const $state   = $('#stateContainer');
    const $content = $('#profileContent');

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function cap(s) {
        s = String(s || '');
        return s.charAt(0).toUpperCase() + s.slice(1);
    }

    function render(d) {
        $('#pName').val(d.name);
        $('#pEmail').val(d.email);
        $('#pPhone').val(d.phone);
        $('#pOccupation').val(d.occupation);

        const $cl = $('#childList').empty();
        if (!d.children.length) {
            ui.showEmpty($cl, 'No student is linked to your account yet. Please ask the school office to link your child.');
            return;
        }
        const rows = d.children.map(c => `
            <div class="py-2 border-bottom d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="fw-semibold text-navy">${escapeHtml(c.name)}</div>
                    <div class="text-muted small">${escapeHtml(c.class_name || 'No class')} &middot; Admission no. ${escapeHtml(c.admission_number)}</div>
                </div>
                <span class="badge border bg-light text-secondary">${escapeHtml(cap(c.relation))}</span>
            </div>`).join('');
        $cl.html(rows);
    }

    function load() {
        $state.removeClass('d-none');
        $content.addClass('d-none');
        ui.showLoading($state);

        api.get(API)
            .then(d => {
                ui.clearState($state);
                $state.addClass('d-none');
                $content.removeClass('d-none');
                render(d);
            })
            .catch(err => {
                ui.clearState($state);
                $state.removeClass('d-none');
                ui.showError($state, 'Failed to load your profile: ' + (err.message || 'Unknown error'));
            });
    }

    $('#saveBtn').on('click', function () {
        const $err = $('#formError').addClass('d-none');
        const phone = $('#pPhone').val().trim();
        if (phone !== '' && !/^[0-9+\-() ]{6,30}$/.test(phone)) {
            $err.removeClass('d-none').text('Phone may contain only digits, spaces and + - ( ), and must be at least 6 characters.');
            return;
        }

        const $btn = $(this).prop('disabled', true);
        api.post(API, {
            action: 'update',
            csrf_token: CSRF,
            phone: phone,
            occupation: $('#pOccupation').val().trim()
        }).then(d => {
            render(d);
            ui.showToast('Profile updated.', 'success');
        }).catch(err => {
            $err.removeClass('d-none').text(err.message || 'Could not save your profile.');
        }).finally(() => $btn.prop('disabled', false));
    });

    load();
});
<?php $inlineJs = ob_get_clean(); ?>

<?php require_once ROOT . '/includes/layout_footer.php'; ?>