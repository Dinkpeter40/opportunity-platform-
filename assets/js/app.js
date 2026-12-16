/**
 * Main Client-Side Script (assets/js/app.js)
 * Handles interactive UI features like optional password visibility toggles.
 */

document.addEventListener('click', function (event) {
    const button = event.target.closest('[data-toggle-password]');
    if (!button) {
        return;
    }

    const targetId = button.getAttribute('data-toggle-password');
    const passwordInput = document.getElementById(targetId);

    if (!passwordInput) {
        return;
    }

    const isHidden = passwordInput.type === 'password';
    passwordInput.type = isHidden ? 'text' : 'password';

    // Update accessibility state & tooltip (CSS swaps the eye / eye-off SVG icon)
    const label = isHidden ? 'Hide password' : 'Show password';
    button.setAttribute('aria-pressed', String(isHidden));
    button.setAttribute('aria-label', label);
    button.setAttribute('title', label);
}); 