// Registration form validation
document.addEventListener('DOMContentLoaded', function() {
    const registrationForm = document.getElementById('registrationForm');
    if (registrationForm) {
        setupRegistrationValidation();
    }
    
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        setupLoginValidation(); // updated login behavior
    }
    
    const changePasswordForm = document.getElementById('changePasswordForm');
    if (changePasswordForm) {
        setupPasswordChangeValidation();
    }
});

// ------------------ Registration Functions ------------------
function setupRegistrationValidation() {
    const form = document.getElementById('registrationForm');
    const passwordField = document.getElementById('password');
    const confirmPasswordField = document.getElementById('confirm_password');
    const idNumberField = document.getElementById('id_number');
    const birthdateField = document.getElementById('birthdate');
    const usernameField = document.getElementById('username');
    // Address fields
    const streetField = document.getElementById('purok_street');
    const barangayField = document.getElementById('barangay');
    const municipalityField = document.getElementById('municipality_city');
    const provinceField = document.getElementById('province');
    const countryField = document.getElementById('country');
    const zipField = document.getElementById('zip_code');
    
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
    
    // Name field validation
    const nameFields = ['first_name', 'middle_name', 'last_name', 'name_extension'];
    nameFields.forEach(fieldName => {
        const field = document.getElementById(fieldName);
        if (field) {
            field.addEventListener('input', function() {
                validateNameField(this);
            });
        }
    });
    
    // Password strength indicator
    if (passwordField) {
        passwordField.addEventListener('input', function() {
            updatePasswordStrength(this.value);
        });
    }
    
    // Confirm password validation
    if (confirmPasswordField) {
        confirmPasswordField.addEventListener('input', function() {
            validatePasswordMatch();
        });
    }
    
    // Age calculation
    if (birthdateField) {
        birthdateField.addEventListener('change', function() {
            calculateAge();
            updateAgeField();
        });
    }
    
    // Username availability check (debounced)
    if (usernameField) {
        let usernameDebounce;
        usernameField.addEventListener('input', function() {
            clearTimeout(usernameDebounce);
            const field = this;
            usernameDebounce = setTimeout(() => {
                checkUsernameAvailability(field);
            }, 400);
        });
    }
    
    // Form submission validation
    form.addEventListener('submit', function(e) {
        if (!validateRegistrationForm()) {
            e.preventDefault();
        }
        // Block submit if username is taken (async check may have run earlier)
        const username = document.getElementById('username');
        if (username && username.dataset.taken === 'true') {
            e.preventDefault();
            username.classList.add('error');
            showFieldError(username, 'Username already exists');
        }
        // Validate address fields before submit
        if (streetField && !validateStreetField(streetField)) e.preventDefault();
        if (barangayField && !validateLocationField(barangayField)) e.preventDefault();
        if (municipalityField && !validateLocationField(municipalityField)) e.preventDefault();
        if (provinceField && !validateLocationField(provinceField)) e.preventDefault();
        if (countryField && !validateLocationField(countryField)) e.preventDefault();
        if (zipField && !validateZipField(zipField)) e.preventDefault();
    });

    // Live address validation
    if (streetField) streetField.addEventListener('input', () => validateStreetField(streetField));
    [barangayField, municipalityField, provinceField, countryField].forEach(f => {
        if (f) f.addEventListener('input', () => validateLocationField(f));
    });
    if (zipField) zipField.addEventListener('input', () => validateZipField(zipField));
}

function validateNameField(field) {
    const value = field.value;
    const errors = [];
    field.classList.remove('error');
    
    if (value.length === 0) return;
    
    // Explicitly disallow digits
    const hasDigits = /\d/.test(value);
    if (hasDigits) errors.push('Numbers are not allowed');

    // Special characters excluding digits
    if (/[^a-zA-Z\s0-9]/.test(value)) errors.push('Special characters are not allowed');

    // Only check adjacency rule if no digits are present
    if (!hasDigits && (/\d[a-zA-Z]|[a-zA-Z]\d/.test(value))) errors.push('Numbers followed by letters or letters followed by numbers are not allowed');
    if (value.includes('  ')) errors.push('Double spaces are not allowed');
    // Allow all-caps for Name Extension (e.g., I, II, IX)
    if (field.id !== 'name_extension' && value === value.toUpperCase() && value.length > 1) errors.push('All capital letters are not allowed');
    if (/(.)\1{2,}/i.test(value)) errors.push('Three consecutive identical letters are not allowed');
    
    const words = value.split(' ');
    if (field.id !== 'name_extension') {
        for (let word of words) {
            if (word.length > 0) {
                // First letter must be uppercase
                if (/[a-zA-Z]/.test(word[0]) && word[0] === word[0].toLowerCase()) {
                    errors.push('First letter must be capital');
                    break;
                }
                // If first letter is uppercase, ensure the rest are lowercase
                if (word[0] === word[0].toUpperCase() && word.length > 1 && word.substring(1) !== word.substring(1).toLowerCase()) {
                    errors.push('First letter must be capital, rest must be lowercase');
                    break;
                }
            }
        }
    }
    
    if (errors.length > 0) {
        field.classList.add('error');
        showFieldError(field, errors[0]);
    } else {
        hideFieldError(field);
    }
}

function updatePasswordStrength(password) {
    const strengthDiv = document.getElementById('password-strength');
    if (!strengthDiv) return;
    
    if (password.length === 0) {
        strengthDiv.innerHTML = '';
        return;
    }
    
    const lengthOK   = password.length >= 8;
    const hasLower   = /[a-z]/.test(password);
    const hasUpper   = /[A-Z]/.test(password);
    const hasDigit   = /[0-9]/.test(password);
    const hasSpecial = /[^a-zA-Z0-9]/.test(password);

    let strength = '';
    let color = '';

    if (lengthOK && (hasLower || hasUpper) && hasDigit && hasSpecial) {
        strength = 'Strong';
        color = 'green';
    } else {
        let score = 0;
        if (lengthOK) score++;
        if (hasLower || hasUpper) score++;
        if (hasDigit) score++;
        if (hasSpecial) score++;

        if (score <= 1) {
            strength = 'Weak';
            color = 'red';
        } else {
            strength = 'Medium';
            color = 'orange';
        }
    }

    strengthDiv.innerHTML = `<span style="color: ${color}; font-weight: bold;">Password Strength: ${strength}</span>`;
}

function validatePasswordMatch() {
    const password = document.getElementById('password');
    const confirmPassword = document.getElementById('confirm_password');
    
    if (password && confirmPassword) {
        if (confirmPassword.value && password.value !== confirmPassword.value) {
            confirmPassword.classList.add('error');
            showFieldError(confirmPassword, 'Passwords do not match');
        } else {
            confirmPassword.classList.remove('error');
            hideFieldError(confirmPassword);
        }
    }
}

function calculateAge() {
    const birthdateField = document.getElementById('birthdate');
    if (!birthdateField || !birthdateField.value) return;
    
    const birthdate = new Date(birthdateField.value);
    const today = new Date();
    let age = today.getFullYear() - birthdate.getFullYear();
    const monthDiff = today.getMonth() - birthdate.getMonth();
    
    if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthdate.getDate())) age--;
    
    if (age < 18) {
        birthdateField.classList.add('error');
        showFieldError(birthdateField, 'Only legal age (18+) is allowed');
    } else {
        birthdateField.classList.remove('error');
        hideFieldError(birthdateField);
    }
    
    return age;
}

function updateAgeField() {
    const birthdateField = document.getElementById('birthdate');
    const ageField = document.getElementById('age');
    
    if (!birthdateField || !ageField) return;
    
    if (birthdateField.value) {
        const age = calculateAge();
        ageField.value = age;
    } else {
        ageField.value = '';
    }
}

function validateRegistrationForm() {
    let isValid = true;
    
    const idNumber = document.getElementById('id_number');
    if (idNumber && !/^\d{4}-\d{4}$/.test(idNumber.value)) {
        idNumber.classList.add('error');
        showFieldError(idNumber, 'ID Number must be in format xxxx-xxxx');
        isValid = false;
    }
    
    const requiredFields = ['first_name', 'last_name', 'birthdate', 'username', 'password', 'confirm_password'];
    requiredFields.forEach(fieldName => {
        const field = document.getElementById(fieldName);
        if (field && !field.value.trim()) {
            field.classList.add('error');
            showFieldError(field, 'This field is required');
            isValid = false;
        }
    });
    
    const password = document.getElementById('password');
    const confirmPassword = document.getElementById('confirm_password');
    if (password && confirmPassword && password.value !== confirmPassword.value) {
        confirmPassword.classList.add('error');
        showFieldError(confirmPassword, 'Passwords do not match');
        isValid = false;
    }
    
    // Address field checks (non-empty already enforced by required attr and server)
    const street = document.getElementById('purok_street');
    const barangay = document.getElementById('barangay');
    const municipality = document.getElementById('municipality_city');
    const province = document.getElementById('province');
    const country = document.getElementById('country');
    const zip = document.getElementById('zip_code');
    if (street && !validateStreetField(street)) isValid = false;
    [barangay, municipality, province, country].forEach(f => { if (f && !validateLocationField(f)) isValid = false; });
    if (zip && !validateZipField(zip)) isValid = false;
    
    return isValid;
}

// ------------------ Address Field Validators ------------------
function validateStreetField(field) {
    const v = field.value;
    if (!v) { hideFieldError(field); return true; }
    if (!/^[a-zA-Z0-9\s\.,\-#]+$/.test(v)) {
        field.classList.add('error');
        showFieldError(field, 'Only letters, numbers, space, . , - # are allowed');
        return false;
    }
    if (v.includes('  ')) {
        field.classList.add('error');
        showFieldError(field, 'Double spaces are not allowed');
        return false;
    }
    field.classList.remove('error');
    hideFieldError(field);
    return true;
}

function validateLocationField(field) {
    const v = field.value;
    if (!v) { hideFieldError(field); return true; }
    // Barangay, Municipality/City, Province, Country: letters and single spaces only, first letter capitalized.
    const hasNumber = /\d/.test(v);
    const hasSpecial = /[^A-Za-z\s\d]/.test(v);
    let message = '';
    if (hasNumber && hasSpecial) message = 'Numbers and special characters are not allowed';
    else if (hasNumber) message = 'Numbers are not allowed';
    else if (hasSpecial) message = 'Special characters are not allowed';
    else if (/\s{2,}/.test(v)) message = 'Double spaces are not allowed';
    else if (!/^[A-Z]/.test(v)) message = 'First letter must be capitalized';
    if (message) {
        field.classList.add('error');
        showFieldError(field, message);
        return false;
    }
    field.classList.remove('error');
    hideFieldError(field);
    return true;
}

function validateZipField(field) {
    const v = field.value.replace(/\D/g, '');
    // Only digits allowed in the input; typing letters shows an error.
    if (field.value !== v) {
        field.value = v;
        // Keep this message for the rest of this input event (the check runs more than once per keystroke).
        field.__zipLettersTyped = true;
        setTimeout(function () { field.__zipLettersTyped = false; }, 0);
    }
    if (field.__zipLettersTyped) {
        field.classList.add('error');
        showFieldError(field, 'Zip code must contain numbers only');
        return false;
    }
    if (!v) { hideFieldError(field); return true; }
    if (v.length > 4) {
        field.classList.add('error');
        showFieldError(field, 'Zip code must be 4 digits');
        return false;
    }
    if (v.length !== 4) {
        // During typing (<4), do not show error yet
        hideFieldError(field);
        field.classList.remove('error');
        return false;
    }
    field.classList.remove('error');
    hideFieldError(field);
    return true;
}

async function checkUsernameAvailability(field) {
    const value = field.value.trim();
    // If empty, clear error state
    if (!value) {
        field.dataset.taken = 'false';
        field.classList.remove('error');
        hideFieldError(field);
        return;
    }
    try {
        const res = await fetch(`/IT-107/php/check_username.php?username=${encodeURIComponent(value)}`, { cache: 'no-store' });
        if (!res.ok) throw new Error('Network');
        const data = await res.json();
        if (data && data.ok) {
            if (data.available === false) {
                field.dataset.taken = 'true';
                field.classList.add('error');
                showFieldError(field, 'Username already exists');
            } else {
                field.dataset.taken = 'false';
                field.classList.remove('error');
                hideFieldError(field);
            }
        }
    } catch (e) {
        // On error, do not block, but also do not mark available
        field.dataset.taken = 'unknown';
    }
}

// ------------------ Login Functions (UPDATED) ------------------
function setupLoginValidation() {
    const form = document.getElementById('loginForm');
    const passwordField = document.getElementById('password');
    const showPasswordCheckbox = document.getElementById('show_password');
    const usernameField = document.getElementById('username');


    // Show/hide password
    if (showPasswordCheckbox && passwordField) {
        showPasswordCheckbox.addEventListener('change', function() {
            passwordField.type = this.checked ? 'text' : 'password';
        });
    }

    // Simple client-side validation before submit
    const confirmPasswordField = document.getElementById('confirm_password');
    
    if (newPasswordField) {
        newPasswordField.addEventListener('input', function() {
            updatePasswordStrength(this.value);
        });
    }
    
    if (confirmPasswordField) {
        confirmPasswordField.addEventListener('input', function() {
            validatePasswordMatch();
        });
    }
    
    if (form) {
        form.addEventListener('submit', function(e) {
            if (!validatePasswordChangeForm()) {
                e.preventDefault();
            }
        });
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
    }
    
    if (newPassword && confirmPassword && newPassword.value !== confirmPassword.value) {
        confirmPassword.classList.add('error');
        showFieldError(confirmPassword, 'Passwords do not match');
        isValid = false;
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

// Apply to all pages except login and register
if (!window.location.pathname.includes('login.php') && 
    !window.location.pathname.includes('register.php')) {
    checkLoginAndPreventBack();
}

// Also prevent back on login page (existing functionality)
if (window.location.pathname.includes('login.php')) {
    preventBackButton();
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
