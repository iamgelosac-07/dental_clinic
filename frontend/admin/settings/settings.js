/* ══ Settings Module JavaScript ════════════════════════════════════════════ */

document.addEventListener('DOMContentLoaded', function () {

    // ─── Tab Navigation ───────────────────────────────────────────────────
    const navLinks  = document.querySelectorAll('.settings-nav-link');
    const sections  = document.querySelectorAll('.settings-section');

    function showSection(targetId) {
        sections.forEach(function (s) { s.classList.add('hidden'); });
        navLinks.forEach(function (l) { l.classList.remove('active'); });

        const target = document.getElementById(targetId);
        const link   = document.querySelector('[data-section="' + targetId + '"]');

        if (target) target.classList.remove('hidden');
        if (link)   link.classList.add('active');

        // Persist to sessionStorage
        sessionStorage.setItem('settingsTab', targetId);
    }

    navLinks.forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            showSection(this.dataset.section);
        });
    });

    // Restore last active tab
    const lastTab = sessionStorage.getItem('settingsTab');
    if (lastTab && document.getElementById(lastTab)) {
        showSection(lastTab);
    }

    // ─── Show / Hide Password Toggles ────────────────────────────────────
    document.querySelectorAll('.toggle-pass-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetId = this.dataset.target;
            const input    = document.getElementById(targetId);
            const icon     = this.querySelector('.material-symbols-outlined');
            if (!input) return;
            if (input.type === 'password') {
                input.type  = 'text';
                icon.textContent = 'visibility_off';
            } else {
                input.type  = 'password';
                icon.textContent = 'visibility';
            }
        });
    });

    // ─── Password Strength Meter ──────────────────────────────────────────
    const newPassInput  = document.getElementById('newPass');
    const strengthFill  = document.getElementById('strengthFill');
    const strengthLabel = document.getElementById('strengthLabel');

    if (newPassInput && strengthFill && strengthLabel) {
        newPassInput.addEventListener('input', function () {
            const val = this.value;
            let score = 0;
            if (val.length >= 6)                         score++;
            if (val.length >= 10)                        score++;
            if (/[A-Z]/.test(val))                       score++;
            if (/[0-9]/.test(val))                       score++;
            if (/[^A-Za-z0-9]/.test(val))               score++;

            const pct    = (score / 5) * 100;
            const colors = ['#ef4444','#f59e0b','#f59e0b','#10b981','#10b981'];
            const labels = ['Very Weak','Weak','Fair','Strong','Very Strong'];

            strengthFill.style.width      = pct + '%';
            strengthFill.style.background = colors[score - 1] || '#e2e8f0';
            strengthLabel.textContent     = val.length > 0 ? labels[score - 1] || '' : '';
            strengthLabel.style.color     = colors[score - 1] || 'transparent';
        });
    }

    // ─── Password Match Checker ───────────────────────────────────────────
    const confirmPassInput = document.getElementById('confirmPass');
    const matchLabel       = document.getElementById('matchLabel');

    if (confirmPassInput && matchLabel && newPassInput) {
        function checkMatch() {
            if (confirmPassInput.value.length === 0) {
                matchLabel.textContent = '';
                return;
            }
            if (newPassInput.value === confirmPassInput.value) {
                matchLabel.textContent = '✓ Passwords match';
                matchLabel.style.color = 'var(--success)';
            } else {
                matchLabel.textContent = '✗ Passwords do not match';
                matchLabel.style.color = 'var(--danger)';
            }
        }
        confirmPassInput.addEventListener('input', checkMatch);
        newPassInput.addEventListener('input', checkMatch);
    }

    // ─── Prevent submitting if passwords don't match ──────────────────────
    const passForm = document.getElementById('changePasswordForm');
    if (passForm) {
        passForm.addEventListener('submit', function (e) {
            const np = document.getElementById('newPass');
            const cp = document.getElementById('confirmPass');
            if (np && cp && np.value !== cp.value) {
                e.preventDefault();
                showToast('Passwords do not match. Please re-enter.', 'error');
            }
        });
    }
});
