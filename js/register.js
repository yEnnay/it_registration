// Registration form validation
document.addEventListener('DOMContentLoaded', function() {
    const registrationForm = document.getElementById('registrationForm');
    if (registrationForm) {
        setupRegistrationValidation();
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
    field.classList.remove('error');
    
    // Handle name_extension field separately
    if (field.id === 'name_extension') {
        // If it's empty, it's valid (optional field)
        if (value.trim() === '') {
            hideFieldError(field);
            return true;
        }
        
        // Check if the selected value is one of the allowed options
        const validExtensions = ['', 'Jr.', 'Sr.', 'III', 'Others'];
        if (!validExtensions.includes(value)) {
            showFieldError(field, 'Please select a valid name extension');
            field.classList.add('error');
            return false;
        }
        
        hideFieldError(field);
        return true;
    }

    // For other name fields, check for empty required fields
    if (value.trim() === '') {
        return; // Let the required attribute handle empty validation
    }
    
    // Check for lowercase first letter for name fields
    if (value.length > 0 && value[0] === value[0].toLowerCase() && /[a-z]/.test(value[0])) {
        showFieldError(field, 'First letter should be capital');
        field.classList.add('error');
        return false;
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
    const errorElement = document.getElementById(field.id + '_error');
    
    // If empty, clear error state
    if (!value) {
        field.dataset.taken = 'false';
        field.classList.remove('error', 'checking');
        hideFieldError(field);
        return;
    }
    
    // Show checking status
    field.classList.add('checking');
    if (errorElement) {
        errorElement.textContent = 'Checking username availability...';
        errorElement.style.display = 'block';
        errorElement.className = 'field-error checking';
    }
    
    try {
        const res = await fetch(`/IT-107/php/check_username.php?username=${encodeURIComponent(value)}`, { 
            cache: 'no-store',
            headers: {
                'Cache-Control': 'no-cache, no-store, must-revalidate',
                'Pragma': 'no-cache',
                'Expires': '0'
            }
        });
        
        if (!res.ok) throw new Error('Network error');
        const data = await res.json();
        
        if (data && data.ok) {
            if (data.available === false) {
                // Username is taken
                field.dataset.taken = 'true';
                field.classList.add('error');
                field.classList.remove('checking');
                showFieldError(field, '❌ Username already exists. Please choose a different one.');
                
                // Focus the field and select all text for easy replacement
                field.focus();
                field.select();
            } else {
                // Username is available
                field.dataset.taken = 'false';
                field.classList.remove('error', 'checking');
                if (errorElement) {
                    errorElement.textContent = '✓ Username is available';
                    errorElement.className = 'field-error success';
                    setTimeout(() => hideFieldError(field), 2000);
                } else {
                    hideFieldError(field);
                }
            }
        }
    } catch (e) {
        // On error, show a warning but don't block
        console.error('Error checking username:', e);
        field.dataset.taken = 'unknown';
        field.classList.remove('checking');
        if (errorElement) {
            errorElement.textContent = '⚠️ Unable to verify username availability';
            errorElement.className = 'field-error warning';
        }
    } finally {
        field.classList.remove('checking');
    }
}

// ------------------ Utility Functions ------------------
function showFieldError(field, message) {
    // Remove any existing error message
    hideFieldError(field);
    
    // Create error element
    const error = document.createElement('div');
    error.className = 'error-message';
    error.textContent = message;
    error.style.color = 'red';
    error.style.fontSize = '0.8em';
    error.style.marginTop = '5px';
    
    // Insert after the field
    field.parentNode.insertBefore(error, field.nextSibling);
}

function hideFieldError(field) {
    const error = field.parentNode.querySelector('.error-message');
    if (error) {
        field.parentNode.removeChild(error);
    }
}