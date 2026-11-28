/**
 * Sistem Informasi PLP dan Magang
 * Client-side Interaction & Validation Script
 */

document.addEventListener('DOMContentLoaded', function () {
    // 1. Password Visibility Toggle
    const togglePassBtn = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('passwordInput');

    if (togglePassBtn && passwordInput) {
        togglePassBtn.addEventListener('click', function () {
            const isPassword = passwordInput.getAttribute('type') === 'password';
            passwordInput.setAttribute('type', isPassword ? 'text' : 'password');

            // Ganti icon SVG
            const eyeIcon = togglePassBtn.querySelector('.icon-eye');
            const eyeOffIcon = togglePassBtn.querySelector('.icon-eye-off');

            if (eyeIcon && eyeOffIcon) {
                if (isPassword) {
                    eyeIcon.style.display = 'none';
                    eyeOffIcon.style.display = 'block';
                    togglePassBtn.setAttribute('aria-label', 'Sembunyikan password');
                } else {
                    eyeIcon.style.display = 'block';
                    eyeOffIcon.style.display = 'none';
                    togglePassBtn.setAttribute('aria-label', 'Tampilkan password');
                }
            }
        });
    }

    // 2. Client-side Validation for Login Form
    const loginForm = document.getElementById('loginForm');
    const identityInput = document.getElementById('identityInput');
    const identityError = document.getElementById('identityError');
    const passwordError = document.getElementById('passwordError');
    const submitBtn = document.getElementById('btnSubmit');

    if (loginForm) {
        loginForm.addEventListener('submit', function (e) {
            let isValid = true;

            // Reset error
            if (identityError) {
                identityError.textContent = '';
                identityError.classList.remove('visible');
            }
            if (passwordError) {
                passwordError.textContent = '';
                passwordError.classList.remove('visible');
            }
            if (identityInput) identityInput.style.borderColor = '';
            if (passwordInput) passwordInput.style.borderColor = '';

            // Validasi Identity
            const identityVal = identityInput ? identityInput.value.trim() : '';
            if (!identityVal) {
                isValid = false;
                if (identityError) {
                    identityError.textContent = 'Harap masukkan Username atau Email Anda.';
                    identityError.classList.add('visible');
                }
                if (identityInput) identityInput.style.borderColor = 'var(--rose-500)';
            }

            // Validasi Password
            const passwordVal = passwordInput ? passwordInput.value : '';
            if (!passwordVal) {
                isValid = false;
                if (passwordError) {
                    passwordError.textContent = 'Harap masukkan kata sandi Anda.';
                    passwordError.classList.add('visible');
                }
                if (passwordInput) passwordInput.style.borderColor = 'var(--rose-500)';
            }

            if (!isValid) {
                e.preventDefault();
                // Fokus ke input pertama yang kosong
                if (!identityVal && identityInput) {
                    identityInput.focus();
                } else if (!passwordVal && passwordInput) {
                    passwordInput.focus();
                }
                return false;
            }

            // Indikator memproses saat submit valid
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = `
                    <svg class="spin-animate" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 12a9 9 0 1 1-6.219-8.56"></path>
                    </svg>
                    <span>Memverifikasi Akun...</span>
                `;
            }
        });
    }

    // Input event listener untuk membersihkan border error saat mulai mengetik
    if (identityInput) {
        identityInput.addEventListener('input', function () {
            this.style.borderColor = '';
            if (identityError) identityError.classList.remove('visible');
        });
    }
    if (passwordInput) {
        passwordInput.addEventListener('input', function () {
            this.style.borderColor = '';
            if (passwordError) passwordError.classList.remove('visible');
        });
    }
});
