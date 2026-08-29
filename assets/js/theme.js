(function () {
    'use strict';

    function systemPrefersDark() {
        return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
    }

    function applyTheme(theme) {
        const resolved = theme === 'system' ? (systemPrefersDark() ? 'dark' : 'light') : theme;
        document.documentElement.setAttribute('data-theme', resolved);
    }

    function getStoredTheme() {
        return localStorage.getItem('theme') || (window.APP_CONFIG && window.APP_CONFIG.userTheme) || 'dark';
    }

    let currentTheme = getStoredTheme();
    applyTheme(currentTheme);

    window.ThemeManager = {
        get: () => currentTheme,
        set: function (theme) {
            currentTheme = theme;
            localStorage.setItem('theme', theme);
            applyTheme(theme);

            // Sync to account if logged in and app config is present
            if (window.APP_CONFIG && window.APP_CONFIG.csrfToken) {
                fetch(`${window.APP_CONFIG.appUrl}/api/auth.php?action=update_theme`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ theme, csrf_token: window.APP_CONFIG.csrfToken }),
                }).catch(() => {});
            }
        },
        toggle: function () {
            const resolved = document.documentElement.getAttribute('data-theme');
            this.set(resolved === 'dark' ? 'light' : 'dark');
        },
    };
})();
