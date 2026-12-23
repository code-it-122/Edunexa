/**
 * CASPA School OS – assets/js/teacher.js
 * Teacher module utility functions.
 */
/* global APP_URL */
var tch = (function () {
    'use strict';

    var base = (typeof APP_URL !== 'undefined') ? APP_URL : '';

    function esc(s) {
        if (s == null) return '';
        return String(s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function fmtDate(d) {
        if (!d) return '';
        var parts = String(d).split('-');
        if (parts.length === 3) {
            var dt = new Date(parts[0], parts[1] - 1, parts[2]);
            return dt.toLocaleDateString('en-US', { day: 'numeric', month: 'short', year: 'numeric' });
        }
        return d;
    }

    function fmtTime(t) {
        if (!t) return '';
        return String(t).substring(0, 5);
    }

    function chipClass(i) {
        var chips = [
            'badge bg-primary-subtle text-primary border',
            'badge bg-teal-subtle text-teal border',
            'badge bg-indigo-subtle text-indigo border',
            'badge bg-warning-subtle text-warning border'
        ];
        return chips[i % chips.length] || 'badge bg-secondary-subtle text-secondary';
    }

    function url(path) {
        if (!path) return '';
        if (path.indexOf('http') === 0 || path.indexOf(base) === 0) return path;
        return base + (path.charAt(0) === '/' ? path : '/' + path);
    }

    return {
        esc: esc,
        fmtDate: fmtDate,
        fmtTime: fmtTime,
        chipClass: chipClass,
        url: url
    };
})();
