// Change password form validation
document.addEventListener('DOMContentLoaded', function() {
    const changePasswordForm = document.getElementById('changePasswordForm');
    if (changePasswordForm) {
        setupPasswordChangeValidation();
    }
});

// ------------------ Change Password Functions ------------------
function setupPasswordChangeValidation() {
    const form = document.getElementById('changePasswordForm');
    const newPasswordField = document.getElementById('new_password');
    const confirmPasswordField = document.getElementById('confirm_password');

    // Password strength indicator
    if (newPasswordField) {
        newPasswordField.addEventListener('input', function() {
            updatePasswordStrength(this.value);
        });
    }

    // Confirm password validation
    if (confirmPasswordField) {
        confirmPasswordField.addEventListener('input', function() {
            validatePasswordMatch();
        });
    }

    // Form submission validation
    if (form) {
        form.addEventListener('submit', function(e) {
            if (!validatePasswordChangeForm()) {
                e.preventDefault();
            }
        });
    }

}

function updatePasswordStrength(password) {
    const strengthDiv = document.getElementById('password-strength');
    if (!strengthDiv) return;

    if (password.length === 0) {
        strengthDiv.innerHTML = '';
        return;
    }

    let score = 0;
    if (password.length >= 8) score++;
    if (/[a-z]/.test(password)) score++;
    if (/[A-Z]/.test(password)) score++;
    if (/[0-9]/.test(password)) score++;
    if (/[^a-zA-Z0-9]/.test(password)) score++;

    let strength = '';
    let color = '';

    if (score <= 2) {
        strength = 'Weak';
        color = 'red';
    } else if (score <= 3) {
        strength = 'Medium';
        color = 'orange';
    } else {
        strength = 'Strong';
        color = 'green';
    }

    strengthDiv.innerHTML = `<span style="color: ${color}; font-weight: bold;">Password Strength: ${strength}</span>`;
}

function validatePasswordMatch() {
    const newPassword = document.getElementById('new_password');
    const confirmPassword = document.getElementById('confirm_password');

    if (newPassword && confirmPassword) {
        if (confirmPassword.value && newPassword.value !== confirmPassword.value) {
            confirmPassword.classList.add('error');
            showFieldError(confirmPassword, 'Passwords do not match');
        } else {
            confirmPassword.classList.remove('error');
            hideFieldError(confirmPassword);
        }
    }
}

function validatePasswordChangeForm() {
    let isValid = true;

    const newPassword = document.getElementById('new_password');
    const confirmPassword = document.getElementById('confirm_password');

    if (newPassword && newPassword.value.length < 8) {
        newPassword.classList.add('error');
        showFieldError(newPassword, 'Password must be at least 8 characters long');
        isValid = false;
    } else if (newPassword) {
        newPassword.classList.remove('error');
        hideFieldError(newPassword);
    }

    if (confirmPassword && !confirmPassword.value.trim()) {
        confirmPassword.classList.add('error');
        showFieldError(confirmPassword, 'Please confirm your password');
        isValid = false;
    } else if (newPassword && confirmPassword && newPassword.value !== confirmPassword.value) {
        confirmPassword.classList.add('error');
        showFieldError(confirmPassword, 'Passwords do not match');
        isValid = false;
    } else if (confirmPassword) {
        confirmPassword.classList.remove('error');
        hideFieldError(confirmPassword);
    }

    return isValid;
}

// ------------------ Utility Functions ------------------
function showFieldError(field, message) {
    hideFieldError(field);

    const errorDiv = document.createElement('div');
    errorDiv.className = 'field-error';
    errorDiv.style.color = '#e74c3c';
    errorDiv.style.fontSize = '12px';
    errorDiv.style.marginTop = '5px';
    errorDiv.textContent = message;

    field.parentNode.appendChild(errorDiv);
}

function hideFieldError(field) {
    const existingError = field.parentNode.querySelector('.field-error');
    if (existingError) {
        existingError.remove();
    }
}

// ------------------ Auto-hide messages ------------------
document.addEventListener('DOMContentLoaded', function() {
    const successMessages = document.querySelectorAll('.success-message');
    successMessages.forEach(message => {
        // Do not auto-hide sticky success messages
        if (message.getAttribute('data-sticky') === 'true') return;
        setTimeout(() => {
            message.style.opacity = '0';
            setTimeout(() => {
                message.remove();
            }, 500);
        }, 5000);
    });
});

// ------------------ Input focus animations ------------------
document.addEventListener('DOMContentLoaded', function() {
    const inputs = document.querySelectorAll('input, select');
    inputs.forEach(input => {
        input.addEventListener('focus', function() {
            this.parentNode.classList.add('focused');
        });

        input.addEventListener('blur', function() {
            this.parentNode.classList.remove('focused');
        });
    });
});
