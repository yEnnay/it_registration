(function () {
    var eyeIcon = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7 11-7 11-7-4-7-11-7zm0 12a5 5 0 1 1 0-10 5 5 0 0 1 0 10z" fill="currentColor"/></svg>';
    var eyeOffIcon = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M2 2l20 20M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A11 11 0 0 1 12 5c7 0 11 7 11 7a17 17 0 0 1-4 4.7M6.2 6.2C3.5 8 1 12 1 12s4 7 11 7a11 11 0 0 0 3-.4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';

    function updateToggle(button, input, visible) {
        input.type = visible ? 'text' : 'password';
        input.classList.toggle('setup-visible', visible);
        button.classList.toggle('visible', visible);
        button.setAttribute('aria-pressed', visible ? 'true' : 'false');
        button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
        button.setAttribute('title', visible ? 'Hide password' : 'Show password');
        button.innerHTML = visible ? eyeOffIcon : eyeIcon;
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('.password-toggle, .setup-toggle-visibility');
        if (!button) {
            return;
        }

        var wrapper = button.closest('.password-field, .setup-input-with-icon');
        var input = wrapper && wrapper.querySelector('input');
        if (!input) {
            var targetId = button.getAttribute('data-target');
            input = targetId ? document.getElementById(targetId) : null;
        }
        if (!input) {
            return;
        }

        updateToggle(button, input, input.type === 'password');
    });

    document.querySelectorAll('.password-field .password-toggle, .setup-input-with-icon .setup-toggle-visibility').forEach(function (button) {
        var wrapper = button.closest('.password-field, .setup-input-with-icon');
        var input = wrapper && wrapper.querySelector('input');
        if (input) {
            updateToggle(button, input, input.type === 'text');
        }
    });
})();
