// ============================================================
// app.js -- Secret Santa global JS
// ============================================================

// ------------------------------------------------------------
// Session auto-logout
// Reads the timeout (seconds) from the meta tag set in header.php.
// On every page load requireLogin() resets LAST_ACTIVITY, so the
// timer is always exactly SESSION_TIMEOUT seconds from now.
// When it fires it requests home.php — if remember-me is active
// the server silently re-logs them in; otherwise they're
// redirected to the login page.
// ------------------------------------------------------------
(function () {
    const appUrl      = (document.querySelector('meta[name="app-url"]')      || {}).content || '';
    const timeoutSecs = parseInt((document.querySelector('meta[name="session-timeout"]') || {}).content || '0', 10);
    if (timeoutSecs > 0) {
        setTimeout(function () {
            window.location.href = appUrl + '/pages/home.php';
        }, timeoutSecs * 1000);
    }
})();

// Mobile nav toggle
document.addEventListener('DOMContentLoaded', function () {
    const toggle   = document.getElementById('navToggle');
    const collapse = document.getElementById('navCollapse');
    if (toggle && collapse) {
        toggle.addEventListener('click', function () {
            collapse.classList.toggle('open');
        });
    }

    // Admin menu dropdown
    const adminToggle   = document.getElementById('navAdminToggle');
    const adminDropdown = adminToggle ? adminToggle.closest('.nav-admin-dropdown') : null;
    if (adminToggle && adminDropdown) {
        adminToggle.addEventListener('click', function (e) {
            e.stopPropagation();
            adminDropdown.classList.toggle('open');
        });
        document.addEventListener('click', function (e) {
            if (!adminDropdown.contains(e.target)) {
                adminDropdown.classList.remove('open');
            }
        });
    }

    // Auto-dismiss alerts: success after 4s, warnings after 15s, errors after 30s
    document.querySelectorAll('.alert').forEach(function (el) {
        var delay = el.classList.contains('alert-error') ? 30000 : el.classList.contains('alert-warning') ? 15000 : 4000;
        setTimeout(function () {
            el.style.transition = 'opacity 0.5s';
            el.style.opacity = '0';
            setTimeout(function () { el.remove(); }, 500);
        }, delay);
    });
});
