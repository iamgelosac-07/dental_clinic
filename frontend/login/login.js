/**
 * Login Module Script
 */
document.addEventListener('DOMContentLoaded', function () {
    const togglePasswordBtn = document.getElementById('togglePasswordBtn');
    const passwordInput = document.getElementById('passwordInput');
    const passwordIcon = document.getElementById('passwordToggleIcon');
    const loginForm = document.getElementById('loginForm');
    const loginSubmitBtn = document.getElementById('loginSubmitBtn');

    // Show/Hide Password Feature
    if (togglePasswordBtn && passwordInput && passwordIcon) {
        togglePasswordBtn.addEventListener('click', function () {
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                passwordIcon.textContent = 'visibility_off';
                togglePasswordBtn.setAttribute('title', 'Hide password');
            } else {
                passwordInput.type = 'password';
                passwordIcon.textContent = 'visibility';
                togglePasswordBtn.setAttribute('title', 'Show password');
            }
        });
    }

    // Login Modal Controls
    const loginModalOverlay = document.getElementById('loginModalOverlay');
    const openModalTriggers = [
        document.getElementById('openLoginModalBtn'),
        document.getElementById('mobileOpenLoginBtn'),
        document.getElementById('heroBookBtn'),
        document.getElementById('heroSignInBtn')
    ];
    const closeLoginModalBtn = document.getElementById('closeLoginModalBtn');
    const loginInputField = document.getElementById('loginInput');

    function openLoginModal() {
        if (!loginModalOverlay) return;
        loginModalOverlay.classList.add('active');
        document.body.style.overflow = 'hidden';
        if (loginInputField) {
            setTimeout(() => loginInputField.focus(), 60);
        }
    }

    function closeLoginModal() {
        if (!loginModalOverlay) return;
        loginModalOverlay.classList.remove('active');
        document.body.style.overflow = '';
    }

    openModalTriggers.forEach(btn => {
        if (btn) {
            btn.addEventListener('click', function () {
                closeMobileDrawer();
                openLoginModal();
            });
        }
    });

    if (closeLoginModalBtn) {
        closeLoginModalBtn.addEventListener('click', closeLoginModal);
    }

    if (loginModalOverlay) {
        loginModalOverlay.addEventListener('click', function (e) {
            if (e.target === loginModalOverlay) {
                closeLoginModal();
            }
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && loginModalOverlay && loginModalOverlay.classList.contains('active')) {
            closeLoginModal();
        }
    });

    // Mobile Navigation Drawer Toggle
    const mobileNavToggle = document.getElementById('mobileNavToggle');
    const mobileNavDrawer = document.getElementById('mobileNavDrawer');
    const mobileNavIcon = document.getElementById('mobileNavIcon');

    function closeMobileDrawer() {
        if (!mobileNavDrawer) return;
        mobileNavDrawer.classList.remove('open');
        if (mobileNavToggle) mobileNavToggle.setAttribute('aria-expanded', 'false');
        if (mobileNavIcon) mobileNavIcon.textContent = 'menu';
    }

    if (mobileNavToggle && mobileNavDrawer) {
        mobileNavToggle.addEventListener('click', function () {
            const isOpen = mobileNavDrawer.classList.toggle('open');
            mobileNavToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            if (mobileNavIcon) mobileNavIcon.textContent = isOpen ? 'close' : 'menu';
        });

        mobileNavDrawer.querySelectorAll('a').forEach(link => {
            link.addEventListener('click', closeMobileDrawer);
        });
    }

    // Client-side Validation & Spinner
    if (loginForm && loginSubmitBtn) {
        loginForm.addEventListener('submit', function (e) {
            const loginInput = document.getElementById('loginInput');
            if (!loginInput.value.trim() || !passwordInput.value.trim()) {
                e.preventDefault();
                alert('Please enter both username/email and password.');
                return;
            }

            // Disable submit to prevent double-post
            loginSubmitBtn.disabled = true;
            loginSubmitBtn.innerHTML = `
                <span class="material-symbols-outlined" style="animation:spin 1s linear infinite;">progress_activity</span>
                <span>Authenticating...</span>
            `;
        });
    }
});
