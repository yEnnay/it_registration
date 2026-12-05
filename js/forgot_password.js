// Forgot password form validation
document.addEventListener('DOMContentLoaded', function() {
    const forgotPasswordForm = document.getElementById('forgotPasswordForm');
    if (forgotPasswordForm) {
        setupForgotPasswordValidation();
    }
});

// ------------------ Forgot Password Functions ------------------
function setupForgotPasswordValidation() {
    const form = document.getElementById('forgotPasswordForm');
    const idNumberField = document.getElementById('id_number');

    // ID Number format validation
    if (idNumberField) {
        idNumberField.addEventListener('input', function() {
            let value = this.value.replace(/\D/g, ''); // Remove non-digits
            if (value.length > 4) {
                value = value.substring(0, 4) + '-' + value.substring(4, 8);
            }
            this.value = value;
        });
    }

    // Form submission validation
    if (form) {
        form.addEventListener('submit', function(e) {
            let isValid = true;
            
            // Get current step
            const step = document.querySelector('input[name="step"]').value;
            
            if (step === '1') {
                // Step 1: Validate ID Number
                if (!idNumberField.value.trim()) {
                    idNumberField.classList.add('error');
                    showFieldError(idNumberField, 'ID Number is required');
                    isValid = false;
                } else if (!/^\d{4}-\d{4}$/.test(idNumberField.value)) {
                    idNumberField.classList.add('error');
                    showFieldError(idNumberField, 'ID Number must be in format xxxx-xxxx');
                    isValid = false;
                } else {
                    idNumberField.classList.remove('error');
                    hideFieldError(idNumberField);
                }
            } else if (step === '2') {
                const otpField = document.getElementById('otp');

                if (!otpField.value.trim()) {
                    otpField.classList.add('error');
                    showFieldError(otpField, 'OTP is required');
                    isValid = false;
                } else if (!/^\d{6}$/.test(otpField.value.trim())) {
                    otpField.classList.add('error');
                    showFieldError(otpField, 'OTP must contain 6 digits');
                    isValid = false;
                } else {
                    otpField.classList.remove('error');
                    hideFieldError(otpField);
                }
            }
            
            if (!isValid) {
                e.preventDefault();
            }
        });
    }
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
