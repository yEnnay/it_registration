// ------------------ Shared form validation ------------------
// Shows an inline error message under every invalid field (instead of the browser bubble)
// and stops the form from submitting until the errors are fixed.
// Forms that already have their own validation are skipped.
(() => {
    const SKIP_FORM_IDS = ['loginForm', 'registrationForm', 'forgotPasswordForm', 'changePasswordForm', 'setup-form'];

    // Same rules as the registration form.
    const RULES = {
        first_name: [/^[A-Za-z][A-Za-z\s.'-]*$/, 'Only letters, spaces, period, apostrophe and hyphen are allowed.'],
        middle_name: [/^[A-Za-z][A-Za-z\s.'-]*$/, 'Only letters, spaces, period, apostrophe and hyphen are allowed.'],
        last_name: [/^[A-Za-z][A-Za-z\s.'-]*$/, 'Only letters, spaces, period, apostrophe and hyphen are allowed.'],
        purok_street: [/^[A-Za-z0-9\s.,#-]+$/, 'Only letters, numbers, space, . , - # are allowed.'],
        barangay: [/^[A-Za-z][A-Za-z\s.'-]*$/, 'Numbers and special characters are not allowed.'],
        municipality_city: [/^[A-Za-z][A-Za-z\s.'-]*$/, 'Numbers and special characters are not allowed.'],
        province: [/^[A-Za-z][A-Za-z\s.'-]*$/, 'Numbers and special characters are not allowed.'],
        country: [/^[A-Za-z][A-Za-z\s.'-]*$/, 'Numbers and special characters are not allowed.'],
        zip_code: [/^\d{4}$/, 'Zip code must be 4 digits.'],
        username: [/^[A-Za-z]+\.[A-Za-z]+$/, 'Use firstname.lastname format (letters only).'],
    };

    const shouldValidate = (form) => form instanceof HTMLFormElement
        && !SKIP_FORM_IDS.includes(form.id)
        && !form.hasAttribute('data-no-validation');

    const fieldsOf = (form) => [...form.elements].filter((field) => {
        if (!(field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement)) return false;
        if (field.disabled || field.readOnly) return false;
        return !['hidden', 'submit', 'button', 'reset', 'checkbox', 'radio'].includes(field.type);
    });

    const labelOf = (field) => {
        const label = field.closest('label') || (field.id && document.querySelector(`label[for="${field.id}"]`));
        let text = '';
        if (label) {
            const copy = label.cloneNode(true);
            copy.querySelectorAll('input, select, textarea, button, .required, .field-error').forEach((node) => node.remove());
            text = copy.textContent.replace(/[*:]/g, '').trim();
        }
        text = text || field.getAttribute('aria-label') || field.placeholder || field.name || 'This field';
        return text.replace(/\s*\(.*\)\s*$/, '');
    };

    const messageFor = (field) => {
        const value = (field.value || '').trim();
        const label = labelOf(field);

        if (field.required && value === '') {
            return field.tagName === 'SELECT' ? `Please select ${label.toLowerCase()}.` : `${label} is required.`;
        }
        if (value === '') return '';

        if (/\s{2,}/.test(field.value) && field.type !== 'password') return `Double spaces are not allowed in ${label}.`;
        if (field.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value)) {
            return 'Enter a valid email address (e.g. name@gmail.com).';
        }
        if (field.type === 'date' && field.name === 'birthdate') {
            const date = new Date(`${value}T00:00:00`);
            if (Number.isNaN(date.getTime()) || date > new Date()) return 'Birthdate cannot be in the future.';
        }
        if (['first_name', 'middle_name', 'last_name', 'barangay', 'municipality_city', 'province', 'country'].includes(field.name)) {
            // Letters and single spaces only, first letter capitalized (only Purok/Street may use special characters).
            const hasNumber = /\d/.test(value);
            const hasSpecial = /[^A-Za-z\s0-9]/.test(value);
            if (hasNumber && hasSpecial) return 'Numbers and special characters are not allowed.';
            if (hasNumber) return 'Numbers are not allowed.';
            if (hasSpecial) return 'Special characters are not allowed.';
            if (/\s{2,}/.test(field.value)) return 'Double spaces are not allowed.';
            if (!/^[A-Z]/.test(value)) return 'First letter must be capitalized.';
        }
        if (field.name === 'zip_code' && /\D/.test(value)) return 'Zip code must contain numbers only.';
        const rule = RULES[field.name];
        if (rule && !rule[0].test(value)) return rule[1];
        if (field.pattern && !new RegExp(`^(?:${field.pattern})$`).test(value)) {
            return field.title || `${label} has an invalid format.`;
        }
        if (field.minLength > 0 && value.length < field.minLength) return `${label} must be at least ${field.minLength} characters.`;
        if (field.maxLength > 0 && value.length > field.maxLength) return `${label} must be at most ${field.maxLength} characters.`;
        return '';
    };

    const anchorOf = (field) => field.closest('.password-field, .security-key-field, .input-with-icon') || field;

    const showError = (field, message) => {
        const anchor = anchorOf(field);
        let error = anchor.nextElementSibling;
        if (!error || !error.classList.contains('field-error')) {
            error = null;
        }
        if (!message) {
            field.classList.remove('is-invalid');
            field.removeAttribute('aria-invalid');
            error?.remove();
            return true;
        }
        if (!error) {
            error = document.createElement('span');
            error.className = 'field-error';
            error.setAttribute('role', 'alert');
            anchor.insertAdjacentElement('afterend', error);
        }
        error.textContent = message;
        field.classList.add('is-invalid');
        field.setAttribute('aria-invalid', 'true');
        return false;
    };

    const validateField = (field) => showError(field, messageFor(field));

    const validateForm = (form) => {
        let firstInvalid = null;
        fieldsOf(form).forEach((field) => {
            if (!validateField(field) && !firstInvalid) firstInvalid = field;
        });
        if (firstInvalid) firstInvalid.focus();
        return !firstInvalid;
    };

    // Use our inline messages instead of the browser's validation bubbles.
    const prepare = () => document.querySelectorAll('form').forEach((form) => {
        if (shouldValidate(form) && fieldsOf(form).length) form.noValidate = true;
    });
    document.addEventListener('DOMContentLoaded', prepare);

    // Registered before other submit handlers (e.g. the security-key prompt), so an invalid form stops here.
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!shouldValidate(form) || !fieldsOf(form).length) return;
        if (!validateForm(form)) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    // Re-check a field once the user leaves it, and clear the message while they fix it.
    document.addEventListener('focusout', (event) => {
        const field = event.target;
        if (field.form && shouldValidate(field.form) && fieldsOf(field.form).includes(field) && (field.value !== '' || field.classList.contains('is-invalid'))) {
            validateField(field);
        }
    });
    document.addEventListener('input', (event) => {
        const field = event.target;
        // Zip code: only numbers can be typed; typing letters shows an error.
        if (field.name === 'zip_code' && field.form && shouldValidate(field.form)) {
            const digitsOnly = field.value.replace(/\D/g, '');
            if (digitsOnly !== field.value) {
                field.value = digitsOnly;
                showError(field, 'Zip code must contain numbers only.');
                return;
            }
        }
        const liveFields = ['first_name', 'middle_name', 'last_name', 'purok_street', 'barangay', 'municipality_city', 'province', 'country'];
        if (field.form && shouldValidate(field.form) && (field.classList?.contains('is-invalid') || (liveFields.includes(field.name) && field.value !== ''))) {
            validateField(field);
        }
    });
    // Cancel / reset clears the messages.
    document.addEventListener('reset', (event) => {
        const form = event.target;
        if (!shouldValidate(form)) return;
        fieldsOf(form).forEach((field) => showError(field, ''));
    }, true);
    document.addEventListener('change', (event) => {
        const field = event.target;
        if (field.classList?.contains('is-invalid') && field.form && shouldValidate(field.form)) validateField(field);
    });
})();

// Employee ID / ID Number fields: always XXXX-XXXX (4 digits, dash, 4 digits).
(function () {
    const SELECTOR = 'input[name="employee_id"], input[name="id_number"]:not([type="hidden"])';
    const format = (value) => {
        const digits = String(value || '').replace(/\D/g, '').slice(0, 8);
        return digits.length > 4 ? `${digits.slice(0, 4)}-${digits.slice(4)}` : digits;
    };
    const prepare = (input) => {
        if (input.dataset.idFormat === 'on') return;
        input.dataset.idFormat = 'on';
        input.placeholder = 'XXXX-XXXX';
        input.maxLength = 9;
        input.setAttribute('inputmode', 'numeric');
        if (!input.title) input.title = 'Format: XXXX-XXXX (numbers only)';
        if (!input.readOnly && input.value) input.value = format(input.value);
    };
    const prepareAll = () => document.querySelectorAll(SELECTOR).forEach(prepare);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', prepareAll); else prepareAll();
    document.addEventListener('focusin', (event) => { if (event.target.matches?.(SELECTOR)) prepare(event.target); });
    document.addEventListener('input', (event) => {
        const input = event.target;
        if (!input.matches?.(SELECTOR) || input.readOnly) return;
        const formatted = format(input.value);
        if (formatted !== input.value) input.value = formatted;
    }, true);
})();
