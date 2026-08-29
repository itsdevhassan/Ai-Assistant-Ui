(function () {
    'use strict';
    const CFG = window.APP_CONFIG;
    const API = `${CFG.appUrl}/api`;

    function showAlert(msg, type = 'danger') {
        const box = document.getElementById('settingsAlert');
        box.className = `alert alert-${type}`;
        box.textContent = msg;
        box.classList.remove('d-none');
        window.scrollTo({ top: 0, behavior: 'smooth' });
        setTimeout(() => box.classList.add('d-none'), 4000);
    }

    // Tabs
    document.querySelectorAll('.settings-tab').forEach((tab) => {
        tab.addEventListener('click', () => {
            document.querySelectorAll('.settings-tab').forEach((t) => t.classList.remove('active'));
            document.querySelectorAll('.settings-panel').forEach((p) => p.classList.remove('active'));
            tab.classList.add('active');
            document.getElementById(`panel-${tab.dataset.tab}`).classList.add('active');
        });
    });

    // Theme options
    function markActiveTheme() {
        const current = localStorage.getItem('theme') || CFG.userTheme || 'dark';
        document.querySelectorAll('.theme-option').forEach((opt) => {
            opt.classList.toggle('active', opt.dataset.themeChoice === current);
        });
    }
    markActiveTheme();
    document.querySelectorAll('.theme-option').forEach((opt) => {
        opt.addEventListener('click', () => {
            window.ThemeManager.set(opt.dataset.themeChoice);
            markActiveTheme();
        });
    });

    // Chat preferences (local only)
    const enterSend = document.getElementById('prefEnterSend');
    const timestamps = document.getElementById('prefTimestamps');
    enterSend.checked = localStorage.getItem('pref_enter_send') !== 'false';
    timestamps.checked = localStorage.getItem('pref_timestamps') !== 'false';
    enterSend.addEventListener('change', () => localStorage.setItem('pref_enter_send', enterSend.checked));
    timestamps.addEventListener('change', () => localStorage.setItem('pref_timestamps', timestamps.checked));

    // Profile form
    document.getElementById('profileForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const payload = Object.fromEntries(new FormData(e.target).entries());
        const res = await fetch(`${API}/auth.php?action=update_profile`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload),
        });
        const data = await res.json();
        showAlert(data.message || data.error, data.success ? 'success' : 'danger');
    });

    // Password form
    document.getElementById('passwordForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const payload = Object.fromEntries(new FormData(e.target).entries());
        const res = await fetch(`${API}/auth.php?action=change_password`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload),
        });
        const data = await res.json();
        showAlert(data.message || data.error, data.success ? 'success' : 'danger');
        if (data.success) e.target.reset();
    });

    // Clear history
    document.getElementById('clearHistoryBtn').addEventListener('click', async () => {
        if (!confirm('Delete all of your conversations? This cannot be undone.')) return;
        const res = await fetch(`${API}/conversations.php?action=clear_all`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ csrf_token: CFG.csrfToken }),
        });
        const data = await res.json();
        showAlert(data.success ? 'All conversations deleted.' : (data.error || 'Failed.'), data.success ? 'success' : 'danger');
    });

    // Delete account
    document.getElementById('deleteAccountBtn').addEventListener('click', async () => {
        if (!confirm('Permanently delete your account and all data? This cannot be undone.')) return;
        if (!confirm('Are you absolutely sure? Type OK to confirm deletion.')) return;
        const res = await fetch(`${API}/auth.php?action=delete_account`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ csrf_token: CFG.csrfToken }),
        });
        const data = await res.json();
        if (data.success) {
            window.location.href = `${CFG.appUrl}/index.php`;
        } else {
            showAlert(data.error || 'Failed to delete account.');
        }
    });
})();
