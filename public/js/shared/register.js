(() => {
    const form = document.querySelector('body.signup form');
    if (!form) return;
    const password = form.elements.password;
    const confirm = form.elements.password_confirm;
    const strength = document.getElementById('password-hint');
    const feedback = document.getElementById('password_confirm-hint');

    form.querySelectorAll('.signup-password button').forEach(button => {
        const field = document.getElementById(button.getAttribute('aria-controls'));
        const label = field === password ? 'password' : 'password confirmation';
        button.hidden = false;
        button.addEventListener('click', () => {
            const show = field.type === 'password';
            field.type = show ? 'text' : 'password';
            button.textContent = show ? 'Hide' : 'Show';
            button.setAttribute('aria-label', button.textContent + ' ' + label);
        });
    });

    function checkPasswords() {
        const value = password.value;
        const length = Array.from(value).length;
        const variety = [/[A-Z]/, /[a-z]/, /[0-9]/, /[^a-zA-Z0-9]/].filter(pattern => pattern.test(value)).length;
        strength.textContent = length < 8 ? 'Use at least 8 characters.'
            : length >= 14 && variety >= 3 ? 'Strong password'
            : length >= 12 || variety >= 3 ? 'Moderate password strength' : 'Weak password — try a longer phrase.';
        const mismatch = confirm.value !== '' && value !== confirm.value;
        feedback.textContent = mismatch ? 'Passwords do not match.' : '';
        confirm.setCustomValidity(feedback.textContent);
        confirm.setAttribute('aria-invalid', String(mismatch));
    }

    form.addEventListener('input', checkPasswords);
    form.addEventListener('change', checkPasswords);
    checkPasswords();
})();
