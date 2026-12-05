// Login form validation
document.addEventListener('DOMContentLoaded', function() {
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        setupLoginValidation();
    }
});

// ------------------ Login Functions ------------------
function setupLoginValidation() {
    const form = document.getElementById('loginForm');
    const passwordField = document.getElementById('password');
    const showPasswordCheckbox = document.getElementById('show_password');

    // Show/hide password
    if (showPasswordCheckbox && passwordField) {
        showPasswordCheckbox.addEventListener('change', function() {
            passwordField.type = this.checked ? 'text' : 'password';
        });
    }

    // Simple client-side validation before submit
    if (form) {
        form.addEventListener('submit', function(e) {
            const username = document.getElementById('username');
            const password = document.getElementById('password');
            
            let isValid = true;
            
            if (!username.value.trim()) {
                username.classList.add('error');
                showFieldError(username, 'Username is required');
                isValid = false;
            } else {
                username.classList.remove('error');
                hideFieldError(username);
            }
            
            if (!password.value.trim()) {
                password.classList.add('error');
                showFieldError(password, 'Password is required');
                isValid = false;
            } else {
                password.classList.remove('error');
                hideFieldError(password);
            }
            
            if (!isValid) {
                e.preventDefault();
            }
        });
    }
}

// ------------------ Prevent back button after login ------------------
function preventBackButton() {
    history.pushState(null, null, location.href);
    window.onpopstate = function () {
        history.go(1);
    };
}

// Prevent back on login page
if (window.location.pathname.includes('login.php')) {
    preventBackButton();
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
