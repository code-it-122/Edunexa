/**
 * CASPA School OS – ui.js
 *
 * UI state helpers:
 *   showToast(msg, type)        – Bootstrap toast notification
 *   showLoading(el, msg)        – loading spinner inside an element
 *   showSkeleton(el, rows)      – animated skeleton placeholder cards/lines
 *   showEmpty(el, msg)          – empty-state illustration + message
 *   showError(el, msg)          – error-state message
 *   clearState(el)              – remove any state rendering inside el
 */

/* global bootstrap */

const ui = (() => {
  'use strict';

  function _$el(el) {
    return $(el);
  }

  function showToast(msg, type = 'info') {
    const icons = {
      success: 'bi-check-circle-fill',
      danger:  'bi-x-circle-fill',
      warning: 'bi-exclamation-triangle-fill',
      info:    'bi-info-circle-fill',
    };

    const icon = icons[type] || icons.info;
    const id   = 'toast_' + Date.now() + '_' + Math.floor(Math.random() * 1000);

    const html = `
      <div id="${id}" class="toast caspa-toast-${type} align-items-center border-0 mb-2 shadow-sm bg-white" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex align-items-center gap-2 toast-body">
          <i class="bi ${icon} text-${type === 'danger' ? 'danger' : type}"></i>
          <span>${_escHtml(msg)}</span>
          <button type="button" class="btn-close ms-auto" data-bs-dismiss="toast" aria-label="Close notification"></button>
        </div>
      </div>`;

    let $container = $('#toastContainer');
    if (!$container.length) {
      $container = $('<div id="toastContainer" class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index:1090"></div>').appendTo('body');
    }
    $container.append(html);

    const toastEl = document.getElementById(id);
    const toast   = new bootstrap.Toast(toastEl, { delay: 4000 });
    toast.show();

    toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
  }

  function showLoading(el, msg = 'Loading\u2026') {
    _$el(el).html(`
      <div class="caspa-loading" role="status" aria-live="polite">
        <div class="caspa-spinner" aria-hidden="true"></div>
        <span class="visually-hidden">Loading</span>
        <span>${_escHtml(msg)}</span>
      </div>`);
  }

  function showSkeleton(el, rows = 4) {
    let lines = '';
    for (let i = 0; i < rows; i++) {
      lines += '<div class="caspa-skeleton-line mb-2" style="width:' + (95 - (i % 3) * 12) + '%"></div>';
    }
    _$el(el).html(`
      <div class="p-3" role="status" aria-live="polite" aria-label="Loading content">
        <span class="visually-hidden">Loading</span>
        ${lines}
      </div>`);
  }

  function showEmpty(el, msg = 'No records found.') {
    _$el(el).html(`
      <div class="caspa-empty">
        <div class="caspa-empty-icon text-muted" aria-hidden="true"><i class="bi bi-inbox"></i></div>
        <p class="mb-0">${_escHtml(msg)}</p>
      </div>`);
  }

  function showError(el, msg = 'Something went wrong. Please try again.') {
    _$el(el).html(`
      <div class="caspa-error">
        <div class="caspa-error-icon text-danger" aria-hidden="true"><i class="bi bi-exclamation-triangle"></i></div>
        <p class="mb-0">${_escHtml(msg)}</p>
      </div>`);
  }

  function clearState(el) {
    _$el(el).empty();
  }

  function _escHtml(str) {
    return String(str)
      .replace(/&/g,  '&amp;')
      .replace(/</g,  '&lt;')
      .replace(/>/g,  '&gt;')
      .replace(/"/g,  '&quot;')
      .replace(/'/g,  '&#039;');
  }

  return {
    showToast,
    showLoading,
    showSkeleton,
    showEmpty,
    showError,
    clearState,
  };
})();
