// ------------------ Shared Functions ------------------

// ------------------ Logout Confirmation ------------------
function confirmLogout() {
    const result = confirm("Are you sure you want to sign out?");
    return result;
}

// ------------------ Prevent back button after login ------------------
function preventBackButton() {
    history.pushState(null, null, location.href);
    window.onpopstate = function () {
        history.go(1);
    };
}

// Check if user is logged in and prevent back navigation
function checkLoginAndPreventBack() {
    // Make an AJAX call to check login status
    fetch('/IT-107/php/check_login_status.php')
        .then(response => response.json())
        .then(data => {
            if (data.logged_in) {
                // User is logged in, prevent back navigation
                preventBackButton();
            }
        })
        .catch(error => {
            console.error('Error checking login status:', error);
        });
}

// Apply to all pages
checkLoginAndPreventBack();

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
