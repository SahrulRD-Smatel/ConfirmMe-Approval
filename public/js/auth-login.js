document.addEventListener('DOMContentLoaded', function () {
    const passwordInput = document.getElementById('password');
    const passwordToggle = document.getElementById('passwordToggle');
    const eyeOpenIcon = document.getElementById('eyeOpenIcon');
    const eyeClosedIcon = document.getElementById('eyeClosedIcon');
    const loginForm = document.getElementById('loginForm');
    const submitBtn = document.getElementById('submitBtn');

    if (passwordToggle && passwordInput && eyeOpenIcon && eyeClosedIcon) {
        passwordToggle.addEventListener('click', function () {
            const isHidden = passwordInput.type === 'password';
            passwordInput.type = isHidden ? 'text' : 'password';

            eyeOpenIcon.classList.toggle('is-hidden', isHidden);
            eyeClosedIcon.classList.toggle('is-hidden', !isHidden);

            passwordToggle.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
            const label = isHidden
                ? passwordToggle.dataset.hideLabel
                : passwordToggle.dataset.showLabel;
            if (label) {
                passwordToggle.setAttribute('aria-label', label);
            }
        });
    }

    if (loginForm && submitBtn) {
        loginForm.addEventListener('submit', function () {
            submitBtn.classList.add('loading');
            if (submitBtn.dataset.loadingText) {
                submitBtn.textContent = submitBtn.dataset.loadingText;
            }
        });
    }
});
