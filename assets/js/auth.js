(function () {
    'use strict';

    function showAlert(message, type = 'danger') {
        const el = document.getElementById('authAlert');
        if (!el) return;
        el.className = `alert alert-${type}`;
        el.textContent = message;
        el.classList.remove('d-none');
    }

    function setLoading(btn, loading) {
        if (!btn) return;
        btn.disabled = loading;
        const text = btn.querySelector('.btn-text');
        const spinner = btn.querySelector('.spinner-border');
        if (spinner) spinner.classList.toggle('d-none', !loading);
    }

    async function submitAuthForm(form, action, btnId, redirectTo) {
        const btn = document.getElementById(btnId);
        setLoading(btn, true);

        const formData = new FormData(form);
        const payload = Object.fromEntries(formData.entries());

        try {
            const res = await fetch(`../api/auth.php?action=${action}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            const data = await res.json();

            if (data.success) {
                window.location.href = redirectTo;
            } else {
                showAlert(data.message || data.error || 'Something went wrong.');
            }
        } catch (err) {
            showAlert('Network error. Please check your connection and try again.');
        } finally {
            setLoading(btn, false);
        }
    }

    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        loginForm.addEventListener('submit', (e) => {
            e.preventDefault();
            submitAuthForm(loginForm, 'login', 'loginBtn', '../chat.php');
        });
    }

    const registerForm = document.getElementById('registerForm');
    if (registerForm) {
        registerForm.addEventListener('submit', (e) => {
            e.preventDefault();
            submitAuthForm(registerForm, 'register', 'registerBtn', '../chat.php');
        });
    }
})();
