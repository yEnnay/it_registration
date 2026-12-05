<?php
// Place endpoint BEFORE header output to avoid polluting JSON with HTML
if (isset($_GET['check_id'])) {
    require_once 'php/config.php';
    $checkId = trim($_GET['check_id']);
    header('Content-Type: application/json');
    try {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE id_number = ?');
        $stmt->execute([$checkId]);
        $exists = $stmt->fetch() ? true : false;
        echo json_encode(['exists' => $exists]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['exists' => false, 'error' => 'server']);
    }
    exit;
}

require_once 'php/header.php';

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Get form data
    $id_number = generateIdNumber($pdo); // auto-increment: YEAR-#### (e.g. 2026-0001)
    $first_name = trim($_POST['first_name'] ?? '');
    $middle_name = trim($_POST['middle_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $name_extension = trim($_POST['name_extension'] ?? '');
    $birthdate = $_POST['birthdate'] ?? '';
    $gender = trim($_POST['gender'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $purok_street = trim($_POST['purok_street'] ?? '');
    $barangay = trim($_POST['barangay'] ?? '');
    $municipality_city = trim($_POST['municipality_city'] ?? '');
    $province = trim($_POST['province'] ?? '');
    $country = trim($_POST['country'] ?? '');
    $zip_code = trim($_POST['zip_code'] ?? '');
    
    // Authentication questions
    $auth_questions = [
        'question1' => $_POST['auth_question1'] ?? '',
        'answer1' => trim($_POST['auth_answer1'] ?? ''),
        'question2' => $_POST['auth_question2'] ?? '',
        'answer2' => trim($_POST['auth_answer2'] ?? ''),
        'question3' => $_POST['auth_question3'] ?? '',
        'answer3' => trim($_POST['auth_answer3'] ?? '')
    ];
    
    // Validation functions
    function validateName($name, $fieldName) {
        $errors = [];
        
        if (empty($name)) {
            if ($fieldName !== 'Name Extension') {
                $errors[] = "$fieldName is required";
            }
            return $errors;
        }
        
        // Skip all validation for Name Extension field
        if ($fieldName === 'Name Extension') {
            return $errors;
        }
        
        $hasDigit = preg_match('/\d/', $name);
        $hasSpecial = preg_match('/[^a-zA-Z\s]/', $name);

        if ($hasDigit && $hasSpecial) {
            $errors[] = "Special Character and Number are not allowed";
        } elseif ($hasDigit) {
            $errors[] = "Numbers are not allowed";
        } elseif ($hasSpecial) {
            $errors[] = "Special characters are not allowed in $fieldName";
        }
        
        // Check for numbers followed by letters (only if digits were not found)
        if (!preg_match('/\d/', $name) && preg_match('/\d[a-zA-Z]|[a-zA-Z]\d/', $name)) {
            $errors[] = "Numbers followed by letters or letters followed by numbers are not allowed in $fieldName";
        }
        
        // Check for double spaces
        if (strpos($name, '  ') !== false) {
            $errors[] = "Double spaces are not allowed in $fieldName";
        }
        
        // Check for all capital letters
        if (strtoupper($name) === $name && strlen($name) > 1) {
            $errors[] = "All capital letters are not allowed in $fieldName";
        }
        
        // Check for three consecutive letters (case insensitive)
        if (preg_match('/(.)\1{2,}/i', $name)) {
            $errors[] = "Three consecutive identical letters are not allowed in $fieldName";
        }
        
        // Check first letter capitalization
        $words = explode(' ', $name);
        foreach ($words as $word) {
            if (!empty($word)) {
                // First letter must be uppercase
                if (ctype_lower($word[0])) {
                    $errors[] = "First letter must be capital in $fieldName";
                    break;
                }
                // If first letter is uppercase, ensure the rest are lowercase
                if (ctype_upper($word[0]) && strlen($word) > 1 && !ctype_lower(substr($word, 1))) {
                    $errors[] = "First letter must be capital, rest must be lowercase in $fieldName";
                    break;
                }
            }
        }
        
        return $errors;
    }
    
    function validateIDNumber($id) {
        $errors = [];
        
        if (empty($id)) {
            $errors[] = "ID Number is required";
            return $errors;
        }
        
        if (!preg_match('/^\d{4}-\d{4}$/', $id)) {
            $errors[] = "ID Number must be in format xxxx-xxxx";
        }
        
        return $errors;
    }
    
    function validatePassword($password) {
        $errors = [];
        
        if (empty($password)) {
            $errors[] = "Password is required";
            return $errors;
        }
        
        if (strlen($password) < 8) {
            $errors[] = "Password must be at least 8 characters long";
        }
        
        return $errors;
    }
    
    function getPasswordStrength($password) {
        $score = 0;
        
        if (strlen($password) >= 8) $score++;
        if (preg_match('/[a-z]/', $password)) $score++;
        if (preg_match('/[A-Z]/', $password)) $score++;
        if (preg_match('/[0-9]/', $password)) $score++;
        if (preg_match('/[^a-zA-Z0-9]/', $password)) $score++;
        
        if ($score <= 2) return 'weak';
        if ($score <= 3) return 'medium';
        return 'strong';
    }
    
    function calculateAge($birthdate) {
        $birth = new DateTime($birthdate);
        $today = new DateTime();
        return $today->diff($birth)->y;
    }
    
    function validateStreet($value, $fieldName) {
        $errors = [];
        if ($value === '') return $errors;
        if (!preg_match('/^[a-zA-Z0-9\s\.,\-#]+$/', $value)) {
            $errors[] = "Only letters, numbers, space, . , - # are allowed in $fieldName";
        }
        if (strpos($value, '  ') !== false) {
            $errors[] = "Double spaces are not allowed in $fieldName";
        }
        return $errors;
    }
    
    function validateLocationName($value, $fieldName) {
        $errors = [];
        if ($value === '') return $errors;
        
        // Letters and single spaces only (no numbers, no special characters), first letter capitalized.
        $hasNumber = preg_match('/\d/', $value);
        $hasSpecialChar = preg_match('/[^a-zA-Z\s0-9]/', $value);

        if ($hasNumber && $hasSpecialChar) {
            $errors[] = "Numbers and special characters are not allowed in $fieldName";
        } elseif ($hasNumber) {
            $errors[] = "Numbers are not allowed in $fieldName";
        } elseif ($hasSpecialChar) {
            $errors[] = "Special characters are not allowed in $fieldName";
        }

        if (preg_match('/\s{2,}/', $value)) {
            $errors[] = "Double spaces are not allowed in $fieldName";
        }
        if (!preg_match('/^[A-Z]/', $value)) {
            $errors[] = "First letter of $fieldName must be capitalized";
        }

        return $errors;
    }
    
    function validateZipCodeField($zip) {
        $errors = [];
        if ($zip === '') return $errors;
        if (!preg_match('/^\d{4}$/', $zip)) {
            $errors[] = "Zip code must be 4 digits";
        }
        return $errors;
    }
    
    // Perform validations
    $errors = array_merge($errors, validateIDNumber($id_number));
    $errors = array_merge($errors, validateName($first_name, 'First Name'));
    if (!empty($middle_name)) {
        $errors = array_merge($errors, validateName($middle_name, 'Middle Name'));
    }
    $errors = array_merge($errors, validateName($last_name, 'Last Name'));
    // Name extension is optional with no validation
    
    // Gender validation (required)
    if (empty($gender)) {
        $errors[] = "Gender is required";
    }

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
      $errors[] = "A valid email address is required";
    } else {
      $emailStmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
      $emailStmt->execute([$email]);
      if ($emailStmt->fetch()) {
        $errors[] = "Email address is already in use";
      }
    }
    
    if (empty($birthdate)) {
        $errors[] = "Birthdate is required";
    } else {
        $calculated_age = calculateAge($birthdate);
        if ($calculated_age < 18) {
            $errors[] = "Only legal age (18+) is allowed";
        }
        // Validate that the provided age matches the calculated age
        if (!empty($age) && $age != $calculated_age) {
            $errors[] = "Age does not match the calculated age from birthdate";
        }
        $age = $calculated_age; // Use calculated age
    }
    
    if (empty($username)) {
        $errors[] = "Username is required";
    }
    // Ensure username length is within allowed range
    if (!empty($username) && (strlen($username) < 4 || strlen($username) > 20)) {
      $errors[] = "Username must be 4-20 characters long";
    }
    
    $password_errors = validatePassword($password);
    $errors = array_merge($errors, $password_errors);
    
    if ($password !== $confirm_password) {
        $errors[] = "Passwords do not match";
    }
    
    // Address validation
    if (empty($purok_street)) $errors[] = "Purok/Street is required";
    if (empty($barangay)) $errors[] = "Barangay is required";
    if (empty($municipality_city)) $errors[] = "Municipality/City is required";
    if (empty($province)) $errors[] = "Province is required";
    if (empty($country)) $errors[] = "Country is required";
    if (empty($zip_code)) $errors[] = "Zip code is required";
    $errors = array_merge($errors, validateStreet($purok_street, 'Purok/Street'));
    $errors = array_merge($errors, validateLocationName($barangay, 'Barangay'));
    $errors = array_merge($errors, validateLocationName($municipality_city, 'Municipality/City'));
    $errors = array_merge($errors, validateLocationName($province, 'Province'));
    $errors = array_merge($errors, validateLocationName($country, 'Country'));
    $errors = array_merge($errors, validateZipCodeField($zip_code));
    
    // Authentication questions validation
    if (empty($auth_questions['question1']) || empty($auth_questions['answer1'])) {
        $errors[] = "Authentication Question 1 and Answer are required";
    }
    if (empty($auth_questions['question2']) || empty($auth_questions['answer2'])) {
        $errors[] = "Authentication Question 2 and Answer are required";
    }
    if (empty($auth_questions['question3']) || empty($auth_questions['answer3'])) {
        $errors[] = "Authentication Question 3 and Answer are required";
    }
    $selectedQuestions = [
      $auth_questions['question1'],
      $auth_questions['question2'],
      $auth_questions['question3']
    ];
    if (count(array_filter($selectedQuestions)) === 3 && count(array_unique($selectedQuestions)) !== 3) {
      $errors[] = "Please choose three different secret questions";
    }
    
    // Check if ID number already exists
    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE id_number = ?");
        $stmt->execute([$id_number]);
        if ($stmt->fetch()) {
            $errors[] = "ID Number already exists";
        }
    }
    
    // Check if username already exists
    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            $errors[] = "Username already exists";
        }
    }
    
    // If no errors, insert into database
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $age = calculateAge($birthdate);
            
            $stmt = $pdo->prepare("
              INSERT INTO users (id_number, first_name, middle_name, last_name, name_extension, 
                       birthdate, age, gender, email, username, password, purok_street, barangay, 
                       municipality_city, province, country, zip_code, role, account_status) 
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'user', 'pending')
            ");
            
            $stmt->execute([
              $id_number, $first_name, $middle_name, $last_name, $name_extension,
              $birthdate, $age, $gender, $email, $username, $hashed_password, $purok_street, $barangay,
              $municipality_city, $province, $country, $zip_code
            ]);
            
            $user_id = $pdo->lastInsertId();
            
            // Insert authentication questions (store answers hashed)
            $stmt = $pdo->prepare("INSERT INTO auth_questions (user_id, question, answer) VALUES (?, ?, ?)");
            $ans1_hashed = password_hash(trim($auth_questions['answer1']), PASSWORD_DEFAULT);
            $ans2_hashed = password_hash(trim($auth_questions['answer2']), PASSWORD_DEFAULT);
            $ans3_hashed = password_hash(trim($auth_questions['answer3']), PASSWORD_DEFAULT);
            $stmt->execute([$user_id, $auth_questions['question1'], $ans1_hashed]);
            $stmt->execute([$user_id, $auth_questions['question2'], $ans2_hashed]);
            $stmt->execute([$user_id, $auth_questions['question3'], $ans3_hashed]);
            
            $pdo->commit();
            // Store success message in session
            $_SESSION['registration_success'] = "Registration successful! Your ID Number is {$id_number}. You can now log in.";
            // Redirect to home page
            header('Location: index.php');
            exit();
            
        } catch (Exception $e) {
          if ($pdo->inTransaction()) $pdo->rollBack();
          $errors[] = $e instanceof PDOException && $e->getCode() === '23000'
            ? "Email address is already in use"
            : "Registration failed. Please review your information and try again.";
        }
    }
}
$nextIdNumber = generateIdNumber($pdo); // preview of the ID this registration will receive
?>

<?php require 'php/site_header.php'; ?>

<div class="container">
    <div class="form-container">
        <a href="index.php" class="form-close-btn" aria-label="Close" title="Close">&times;</a>
        <h2>Registration Form</h2>
        
        <?php if (!empty($errors)): ?>
            <div class="error-messages">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="success-message">
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="" id="registrationForm">
            <div class="form-steps">
                <!-- STEP 1: PERSONAL INFORMATION -->
                <div class="form-step" data-step="1">
                    <div class="form-column">
                        <h3>Personal Information</h3>

                        <div class="form-group">
                            <label for="id_number">ID Number <span class="required">*</span></label>
                            <input type="text" id="id_number" name="id_number" class="auto-id-field"
                                   value="<?php echo htmlspecialchars($nextIdNumber); ?>" readonly required>
                            <small>Assigned automatically</small>
                        </div>

                        <div class="form-row two-col">
                            <div class="form-group">
                                <label for="first_name">First Name <span class="required">*</span></label>
                                <input type="text" id="first_name" name="first_name" 
                                       value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="middle_name">Middle Name <span class="optional">optional</span></label>
                                <input type="text" id="middle_name" name="middle_name" placeholder="Optional" 
                                       value="<?php echo htmlspecialchars($_POST['middle_name'] ?? ''); ?>">
                            </div>
                        </div>

                        <div class="form-row two-col">
                            <div class="form-group">
                                <label for="last_name">Last Name <span class="required">*</span></label>
                                <input type="text" id="last_name" name="last_name" 
                                       value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="name_extension">Extension Name <span class="optional">optional</span></label>
                                <select id="name_extension" name="name_extension" class="extension-select">
                                    <option value="">-- None --</option>
                                    <option value="Jr." <?php echo (isset($_POST['name_extension']) && $_POST['name_extension'] === 'Jr.') ? 'selected' : ''; ?>>Jr.</option>
                                    <option value="Sr." <?php echo (isset($_POST['name_extension']) && $_POST['name_extension'] === 'Sr.') ? 'selected' : ''; ?>>Sr.</option>
                                    <option value="III" <?php echo (isset($_POST['name_extension']) && $_POST['name_extension'] === 'III') ? 'selected' : ''; ?>>III</option>
                                    <option value="Others" <?php echo (isset($_POST['name_extension']) && $_POST['name_extension'] === 'Others') ? 'selected' : ''; ?>>Others</option>
                                </select>
                                <div id="name_extension_error" class="field-error"></div>
                            </div>
                        </div>

                        <div class="form-row two-col">
                            <div class="form-group">
                                <label for="birthdate">Birthdate <span class="required">*</span></label>
                                <input type="date" id="birthdate" name="birthdate" 
                                       value="<?php echo htmlspecialchars($_POST['birthdate'] ?? ''); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="age">Age <span class="required">*</span></label>
                                <input type="number" id="age" name="age" readonly 
                                           value="<?php echo htmlspecialchars($_POST['age'] ?? ''); ?>">
                                <small style="color: #7f8c8d; font-size: 12px;">Age is automatically calculated from birthdate</small>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="gender">Gender <span class="required">*</span></label>
                            <select id="gender" name="gender" required>
                                <option value="">-- Select Gender --</option>
                                <option value="Male" <?php if (isset($_POST['gender']) && $_POST['gender'] === 'Male') echo 'selected'; ?>>Male</option>
                                <option value="Female" <?php if (isset($_POST['gender']) && $_POST['gender'] === 'Female') echo 'selected'; ?>>Female</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- STEP 2: ADDRESS INFORMATION -->
                <div class="form-step" data-step="2" style="display:none;">
                    <div class="form-column">
                        <h3>Address Information</h3>

                        <!-- First Row: Purok/Street and Barangay -->
                        <div class="form-row">
                            <div class="form-group">
                                <label for="purok_street">Purok/Street <span class="required">*</span></label>
                                <input type="text" id="purok_street" name="purok_street" 
                                       value="<?php echo htmlspecialchars($_POST['purok_street'] ?? ''); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="barangay">Barangay <span class="required">*</span></label>
                                <input type="text" id="barangay" name="barangay" 
                                       value="<?php echo htmlspecialchars($_POST['barangay'] ?? ''); ?>" required>
                            </div>
                        </div>

                        <!-- Second Row: Municipality and Province -->
                        <div class="form-row">
                            <div class="form-group">
                                <label for="municipality_city">Municipality/City <span class="required">*</span></label>
                                <input type="text" id="municipality_city" name="municipality_city" 
                                       value="<?php echo htmlspecialchars($_POST['municipality_city'] ?? ''); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="province">Province <span class="required">*</span></label>
                                <input type="text" id="province" name="province" 
                                       value="<?php echo htmlspecialchars($_POST['province'] ?? ''); ?>" required>
                            </div>
                        </div>

                        <!-- Third Row: Country and Zip Code -->
                        <div class="form-row">
                            <div class="form-group">
                                <label for="country">Country <span class="required">*</span></label>
                                <input type="text" id="country" name="country" 
                                       value="<?php echo htmlspecialchars($_POST['country'] ?? ''); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="zip_code">Zip Code <span class="required">*</span></label>
                                <input type="text" id="zip_code" name="zip_code" 
                                       value="<?php echo htmlspecialchars($_POST['zip_code'] ?? ''); ?>" required>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- STEP 3: ACCOUNT CREDENTIALS -->
                <div class="form-step" data-step="3" style="display:none;">
                    <div class="form-column">
                        <h3>Account Credentials</h3>
                        <div class="form-group">
                            <label for="username">Username <span class="required">*</span></label>
                            <input type="text" id="username" name="username" 
                                   value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" required>
                        </div>

                        <div class="form-group">
                          <label for="email">Email <span class="required">*</span></label>
                          <input type="email" id="email" name="email" placeholder="example@email.com"
                               value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                          <div class="field-error" id="emailError" role="alert" style="color:#c0392b;font-size:12px;margin-top:4px;"></div>
                          <script>
                          // Show why Next stays disabled: the email needs a name, "@" and a domain (e.g. name@gmail.com).
                          (function () {
                            var input = document.getElementById('email');
                            var error = document.getElementById('emailError');
                            if (!input || !error) return;
                            function check(showEmpty) {
                              var value = input.value.trim();
                              var message = '';
                              if (value === '') {
                                message = showEmpty ? 'Email is required.' : '';
                              } else if (value.indexOf('@') === -1) {
                                message = 'Email must contain "@" (example: name@gmail.com).';
                              } else if (!/^[^\s@]+@[^\s@]+\.[A-Za-z]{2,}$/.test(value)) {
                                message = 'Enter a valid email address (example: name@gmail.com).';
                              }
                              input.setCustomValidity(message);
                              error.textContent = message;
                              input.classList.toggle('error', message !== '');
                            }
                            input.addEventListener('input', function () { check(false); });
                            input.addEventListener('blur', function () { check(true); });
                            if (input.value) check(false);
                          })();
                          </script>
                        </div>

                        <div class="form-group">
                            <label for="password">Password <span class="required">*</span></label>
                            <div class="input-with-icon password-field">
                                <input type="password" id="password" name="password" required>
                                <button type="button" class="password-toggle" data-target="password" aria-label="Show password" title="Show password">
                                    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7 11-7 11-7-4-7-11-7zm0 12a5 5 0 1 1 0-10 5 5 0 0 1 0 10z" fill="currentColor"/></svg>
                                </button>
                            </div>
                            <div id="password-strength"></div>
                            <div id="password-policy" class="field-error" style="display:none;">Password must contain: at least 8 characters, one letter, one number, one special character</div>
                        </div>

                        <div class="form-group">
                            <label for="confirm_password">Re-enter Password <span class="required">*</span></label>
                            <div class="input-with-icon password-field">
                                <input type="password" id="confirm_password" name="confirm_password" required>
                                <button type="button" class="password-toggle" data-target="confirm_password" aria-label="Show password" title="Show password">
                                    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7 11-7 11-7-4-7-11-7zm0 12a5 5 0 1 1 0-10 5 5 0 0 1 0 10z" fill="currentColor"/></svg>
                                </button>
                            </div>
                            <div id="confirm-pass-error-inline" class="field-error" style="display:none;"></div>
                        </div>
                    </div>
                </div>

                <!-- STEP 4: AUTHENTICATION QUESTIONS -->
                <div class="form-step" data-step="4" style="display:none;">
                    <div class="form-column">
                        <h3>Authentication Questions</h3>
                        <div class="form-group">
                            <label for="auth_question1">Question 1 <span class="required">*</span></label>
                            <select id="auth_question1" name="auth_question1" required>
                                <option value="">Select a question</option>
                                <option value="Who is your best friend in Elementary?" <?php echo ($_POST["auth_question1"] ?? '') == 'Who is your best friend in Elementary?' ? 'selected' : ''; ?>>Who is your best friend in Elementary?</option>
                                <option value="What is the name of your favorite pet?" <?php echo ($_POST["auth_question1"] ?? '') == 'What is the name of your favorite pet?' ? 'selected' : ''; ?>>What is the name of your favorite pet?</option>
                                <option value="Who is your favorite teacher in high school?" <?php echo ($_POST["auth_question1"] ?? '') == 'Who is your favorite teacher in high school?' ? 'selected' : ''; ?>>Who is your favorite teacher in high school?</option>
                            </select>
                            <div class="input-with-icon password-field">
                                <input type="password" id="auth_answer1" name="auth_answer1" placeholder="Your answer" required>
                                <button type="button" class="password-toggle" data-target="auth_answer1" aria-label="Show password" title="Show password">
                                    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7 11-7 11-7-4-7-11-7zm0 12a5 5 0 1 1 0-10 5 5 0 0 1 0 10z" fill="currentColor"/></svg>
                                </button>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="auth_question2">Question 2 <span class="required">*</span></label>
                            <select id="auth_question2" name="auth_question2" required>
                                <option value="">Select a question</option>
                                <option value="Who is your best friend in Elementary?" <?php echo ($_POST["auth_question2"] ?? '') == 'Who is your best friend in Elementary?' ? 'selected' : ''; ?>>Who is your best friend in Elementary?</option>
                                <option value="What is the name of your favorite pet?" <?php echo ($_POST["auth_question2"] ?? '') == 'What is the name of your favorite pet?' ? 'selected' : ''; ?>>What is the name of your favorite pet?</option>
                                <option value="Who is your favorite teacher in high school?" <?php echo ($_POST["auth_question2"] ?? '') == 'Who is your favorite teacher in high school?' ? 'selected' : ''; ?>>Who is your favorite teacher in high school?</option>
                            </select>
                            <div class="input-with-icon password-field">
                                <input type="password" id="auth_answer2" name="auth_answer2" placeholder="Your answer" required>
                                <button type="button" class="password-toggle" data-target="auth_answer2" aria-label="Show password" title="Show password">
                                    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7 11-7 11-7-4-7-11-7zm0 12a5 5 0 1 1 0-10 5 5 0 0 1 0 10z" fill="currentColor"/></svg>
                                </button>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="auth_question3">Question 3 <span class="required">*</span></label>
                            <select id="auth_question3" name="auth_question3" required>
                                <option value="">Select a question</option>
                                <option value="Who is your best friend in Elementary?" <?php echo ($_POST["auth_question3"] ?? '') == 'Who is your best friend in Elementary?' ? 'selected' : ''; ?>>Who is your best friend in Elementary?</option>
                                <option value="What is the name of your favorite pet?" <?php echo ($_POST["auth_question3"] ?? '') == 'What is the name of your favorite pet?' ? 'selected' : ''; ?>>What is the name of your favorite pet?</option>
                                <option value="Who is your favorite teacher in high school?" <?php echo ($_POST["auth_question3"] ?? '') == 'Who is your favorite teacher in high school?' ? 'selected' : ''; ?>>Who is your favorite teacher in high school?</option>
                            </select>
                            <div class="input-with-icon password-field">
                                <input type="password" id="auth_answer3" name="auth_answer3" placeholder="Your answer" required>
                                <button type="button" class="password-toggle" data-target="auth_answer3" aria-label="Show password" title="Show password">
                                    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7 11-7 11-7-4-7-11-7zm0 12a5 5 0 1 1 0-10 5 5 0 0 1 0 10z" fill="currentColor"/></svg>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div style="display:flex; justify-content:space-between; gap:12px; margin-top:20px;">
                <button type="button" id="btnPrev" class="btn-submit" style="display:none;">Back</button>
                <div style="display:flex; gap:12px; margin-left:auto;">
                    <button type="button" id="btnNext" class="btn-submit">Next</button>
                    <div id="submitWrap" style="display:none;">
                        <button type="submit" class="btn-submit">Register</button>
                    </div>
                </div>
            </div>
        </form>
</div>
</div>

<script>
// Live password policy validation
(function(){
  var pwd = document.getElementById('password');
  var policy = document.getElementById('password-policy');
  if (!pwd || !policy) return;

  function update(){
    var val = pwd.value || '';
    if (!val) { policy.style.display = 'none'; return; }
    // Mirror strength logic in js/script.js: score >= 4 => Strong
    var score = 0;
    if (val.length >= 8) score++;
    if (/[a-z]/.test(val)) score++;
    if (/[A-Z]/.test(val)) score++;
    if (/[0-9]/.test(val)) score++;
    if (/[^a-zA-Z0-9]/.test(val)) score++;
    var isStrong = score >= 4;
    policy.style.display = isStrong ? 'none' : 'block';
  }

  pwd.addEventListener('input', update);
  // Initialize on load in case of autofill
  update();
})();

// Live confirm password mismatch message
(function(){
  var pwd = document.getElementById('password');
  var cp = document.getElementById('confirm_password');
  var err = document.getElementById('confirm-pass-error-inline');
  if (!pwd || !cp || !err) return;
  function sync(){
    var a = pwd.value || '';
    var b = cp.value || '';
    if (!b) { err.style.display = 'none'; return; }
    err.style.display = (a !== b) ? 'block' : 'none';
  }
  pwd.addEventListener('input', sync);
  cp.addEventListener('input', sync);
})();

// Multi-step wizard navigation
(function(){
  var steps = Array.from(document.querySelectorAll('.form-step'));
  if (!steps.length) return;
  var current = 1;
  var btnPrev = document.getElementById('btnPrev');
  var btnNext = document.getElementById('btnNext');
  var submitWrap = document.getElementById('submitWrap');
  var idInput = document.getElementById('id_number');
  var firstNameInput = document.getElementById('first_name');
  var lastNameInput = document.getElementById('last_name');
  var usernameInput = document.getElementById('username');
  var passwordInput = document.getElementById('password');
  var confirmPasswordInput = document.getElementById('confirm_password');
  var idErrorEl = null;
  var hasSuccess = document.querySelector('.success-message') != null;
  var idExists = false; // track latest server result

  // If page shows success, clear ID to avoid triggering "exists" and keep Next enabled logic clean
  if (hasSuccess && idInput) {
    idInput.value = '';
    var preErr = document.getElementById('id_number_error');
    if (preErr) preErr.textContent = '';
    idInput.style.borderColor = '';
  }

  function setNextEnabled(on){
    if (!btnNext) return;
    btnNext.disabled = !on;
    btnNext.style.opacity = on ? '1' : '0.6';
    btnNext.style.cursor = on ? 'pointer' : 'not-allowed';
    // Ensure button is always visible and clickable when enabled
    if (on) {
      btnNext.style.pointerEvents = 'auto';
    }
  }

  function isValidIdFormat(v){
    return /^\d{4}-\d{4}$/.test((v||'').trim());
  }

  

  // Live validation for all name fields and integration with Next disabling
  (function(){
    var f = document.getElementById('first_name');
    var m = document.getElementById('middle_name');
    var l = document.getElementById('last_name');
    var x = document.getElementById('name_extension');
    
    function validateCapitalization(input) {
      if (!input || !input.value) return true;
      var firstChar = input.value.trim().charAt(0);
      if (firstChar && firstChar !== firstChar.toUpperCase()) {
        var fieldName = input.id === 'first_name' ? 'First name' : 'Last name';
        showFieldError(input, fieldName + ' must start with a capital letter');
        return false;
      }
      hideFieldError(input);
      return true;
    }

    function getOrCreateErr(input){
      if (!input) return null;
      var el = input.nextElementSibling;
      if (!el || !el.classList || !el.classList.contains('field-error')){
        el = document.createElement('div');
        el.className = 'field-error';
        el.style.color = '#e74c3c';
        el.style.fontSize = '12px';
        el.style.marginTop = '5px';
        input.parentNode.appendChild(el);
      }
      return el;
    }

    function validateOne(input, required) {
      if (!input) return true;
      var v = input.value || '';  // Don't trim here to validate as user types
      
      // Clear any previous error
      var el = getOrCreateErr(input);
      el.style.display = 'none';
      input.style.borderColor = '';
      
      if (!v) {
        return !required; // Return true if not required, false if required and empty
      }
      
      // If this is the Name Extension select, skip character checks
      if ((input.id || '').toLowerCase() === 'name_extension') {
        return true;
      }

      // Check capitalization first
      var id = (input.id || '').toLowerCase();
      var applyCapRule = (id === 'first_name' || id === 'last_name' || id === 'middle_name');
      if (applyCapRule) {
        var firstChar = v.trim().charAt(0);
        if (firstChar && firstChar !== firstChar.toUpperCase()) {
          el.textContent = 'First letter must be capital';
          el.style.display = 'block';
          input.style.borderColor = '#e74c3c';
          return false;
        }
      }

      // First check for double spaces
      if (v.includes('  ')) {
        el.textContent = 'Double spaces are not allowed';
        el.style.display = 'block';
        input.style.borderColor = '#e74c3c';
        return false;
      }

      // Check for three consecutive letters
      if (/([a-zA-Z])\1{2,}/.test(v)) {
        el.textContent = 'Three consecutive letters are not allowed';
        el.style.display = 'block';
        input.style.borderColor = '#e74c3c';
        return false;
      }

      // Then check for invalid characters
      var firstDigitIndex = v.search(/[0-9]/);
      var firstSpecialIndex = v.search(/[^a-zA-Z\s0-9]/);
      var hasDigit = firstDigitIndex !== -1;
      var hasSpecial = firstSpecialIndex !== -1;
      
      if (hasDigit && hasSpecial) {
        // Check which comes first
        if (firstDigitIndex < firstSpecialIndex) {
          el.textContent = 'Number and Special Character are not Allowed!!';
        } else {
          el.textContent = 'Special Character and Number are not Allowed!!';
        }
        el.style.display = 'block';
        input.style.borderColor = '#e74c3c';
        return false;
      }
      
      if (hasDigit) {
        el.textContent = 'Numbers are not allowed';
        el.style.display = 'block';
        input.style.borderColor = '#e74c3c';
        return false;
      }
      
      if (hasSpecial) {
        el.textContent = 'Special characters are not allowed';
        el.style.display = 'block';
        input.style.borderColor = '#e74c3c';
        return false;
      }
      
      // If we get here, the input is valid
      return true;
    }

    function validateAllNames(){
      var ok = true;
      // First validate required fields (first and last name only)
      if (f) ok = validateOne(f, true) && ok;
      if (l) ok = validateOne(l, true) && ok;
      
      // Validate middle name if it has a value (completely optional)
      if (m && m.value.trim() !== '') {
        ok = validateOne(m, false) && ok;
      }
      
      // Name extension is completely optional, no validation needed
      // unless it has a value, then we just validate the format
      if (x && x.value.trim() !== '') {
        ok = validateOne(x, false) && ok;
      }
      
      return ok;
    }

    // expose for recomputeNext
    window.__namesOk = function(){ return validateAllNames(); };

    function attach(input){
      if (!input) return;
      var handler = function(){
        // Validate this field only; validateOne handles combined rule first
        validateOne(input, input.hasAttribute('required'));
        // Then recompute overall state (will re-validate all as needed)
        recomputeNext();
      };
      input.addEventListener('input', handler);
      input.addEventListener('blur', handler);
    }
    attach(f); attach(m); attach(l); attach(x);
    // Initialize once so existing values show messages immediately
    validateAllNames();
  })();

  function recomputeNext(){
    var ok = validateCurrentStep(true);
    if (current === 1) {
        var idOk = isValidIdFormat(idInput ? idInput.value : '');
        // Only validate names if the fields exist and have values
        var namesOk = true;
        if (typeof window.__namesOk === 'function') {
            namesOk = window.__namesOk();
        }
        // Enable next button if all validations pass
        var shouldEnable = ok && idOk && namesOk;
        setNextEnabled(shouldEnable);
        
        // Debug logging
        console.log('recomputeNext:', {ok, idOk, namesOk, shouldEnable});
    } else if (current === 3) {
        // On step 3, check password match (Account Credentials) and username length
        var pwdMatch = true;
        if (passwordInput && confirmPasswordInput) {
            pwdMatch = passwordInput.value === confirmPasswordInput.value || confirmPasswordInput.value === '';
        }

        // Use the realtime validation function to check username
        var usernameOk = validateUsernameRealtime();
        var emailInput = document.getElementById('email');
        var emailOk = emailInput && emailInput.checkValidity();

        setNextEnabled(ok && pwdMatch && usernameOk && emailOk);
    } else if (current === 2) {
        // On step 2, validate all address fields
        var addressFieldsOk = true;
        var addressInputs = ['purok_street', 'barangay', 'municipality_city', 'province', 'country', 'zip_code'];
        addressInputs.forEach(function(fieldId){
            if (!validateAddressField(fieldId)) {
                addressFieldsOk = false;
            }
        });
        setNextEnabled(ok && addressFieldsOk);
    } else {
        // For step 4 and other steps, just check if required fields are filled
        setNextEnabled(ok);
    }
}

  function showStep(idx){
    current = idx; // Update current step
    steps.forEach(function(s){
      s.style.display = (s.getAttribute('data-step') == String(idx)) ? '' : 'none';
    });
    btnPrev.style.display = (idx > 1) ? '' : 'none';
    btnNext.style.display = (idx < steps.length) ? '' : 'none';
    submitWrap.style.display = (idx === steps.length) ? '' : 'none';

    // Update form-container class based on current step
    var formContainer = document.querySelector('.form-container');
    if (formContainer) {
      formContainer.classList.remove('step-1', 'step-2', 'step-3', 'step-4');
      formContainer.classList.add('step-' + idx);
    }

    // When on Step 1, pre-validate ID uniqueness to control Next availability
    if (idx === 1) {
      if (!hasSuccess) {
        checkIdUnique();
        recomputeNext();
      } else {
        // After success, don't show ID exists; rely on normal required validation (silent)
        setNextEnabled(validateCurrentStep(true));
      }
    } else if (idx === 2) {
      // On step 2, validate and show errors for all address fields
      var addressInputs = ['purok_street', 'barangay', 'municipality_city', 'province', 'country', 'zip_code'];
      addressInputs.forEach(function(fieldId){
        validateAddressField(fieldId);
      });
      recomputeNext();
    } else {
      // On step 3, 4 or other steps
      recomputeNext();
    }
  }

  function validateCurrentStep(silent){
    var active = steps.find(function(s){ return s.getAttribute('data-step') == String(current); });
    if (!active) return true;
    var requireds = active.querySelectorAll('[required]');
    for (var i = 0; i < requireds.length; i++){
        var el = requireds[i];
        // Skip validation for middle name and name extension fields as they're optional
        if (el.id === 'middle_name' || el.id === 'name_extension') {
            continue;
        }

        if ((el.type === 'checkbox' || el.type === 'radio')){
            if (!el.checked) { if (!silent) el.focus(); return false; }
        } else if (!el.value){
            if (!silent) el.focus();
            return false;
        }
    }
    return true;
}

  async function checkIdUnique(){
    if (!idInput) return true;
    var val = (idInput.value || '').trim();
    // Only check server when full format is present; otherwise rely on required check
    if (!val) { setNextEnabled(false); idExists = false; return false; }
    // Pre-set Next availability based on current validity and format (non-blocking)
    setNextEnabled(validateCurrentStep(true) && isValidIdFormat(val));
    if (!isValidIdFormat(val)) {
      // Clear prior server message when format not complete
      if (!idErrorEl) idErrorEl = document.getElementById('id_number_error');
      if (idErrorEl) idErrorEl.textContent = '';
      idInput.style.borderColor = '';
      idExists = false;
      return false;
    }
    try {
      var url = '?check_id=' + encodeURIComponent(val) + '&_ts=' + Date.now();
      var res = await fetch(url, { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
      var data = await res.json();
      if (!idErrorEl) {
        idErrorEl = document.getElementById('id_number_error');
      }
      if (!idErrorEl) {
        idErrorEl = document.createElement('div');
        idErrorEl.id = 'id_number_error';
        idErrorEl.style.color = 'red';
        idErrorEl.style.fontSize = '0.9em';
        idErrorEl.style.marginTop = '4px';
        idInput.parentNode.appendChild(idErrorEl);
      }
      if (data && data.exists) {
        idErrorEl.textContent = 'ID Number already exists';
        idInput.style.borderColor = 'red';
        idExists = true;
        // Keep current policy for Next; only update enabled state based on other fields silently
        setNextEnabled(validateCurrentStep(true) && isValidIdFormat(val));
        return false;
      } else {
        idErrorEl.textContent = '';
        idInput.style.borderColor = '';
        idExists = false;
        // Enable Next if other required fields on step 1 are filled
        var filled = validateCurrentStep(true);
        setNextEnabled(filled);
        return true;
      }
    } catch(e) {
      // On network error, do not block user; keep whatever current state is
      return true;
    }
  }

  // Live check on ID input (no debounce, only when format complete)
  if (idInput){
    idInput.addEventListener('input', function(){
      if (current !== 1) return;
      checkIdUnique();
      recomputeNext();
    });
    idInput.addEventListener('blur', function(){ if (current === 1) checkIdUnique(); });
  }

  // Initial validation when page loads
  function runInitialValidation() {
    // Validate all name fields
    if (typeof window.__namesOk === 'function') {
      window.__namesOk();
    }
    // Recompute next button state
    recomputeNext();
  }

  // Run initial validation when page loads
  document.addEventListener('DOMContentLoaded', function() {
    runInitialValidation();
    
    // Add input event listeners to all required fields
    var requiredFields = document.querySelectorAll('[required]');
    requiredFields.forEach(function(field) {
      field.addEventListener('input', function() {
        // Small delay to ensure the input is processed
        setTimeout(recomputeNext, 10);
      });
    });
  });

  // Recompute Next on Step 1 required fields immediately
  [firstNameInput, lastNameInput, idInput].forEach(function(el){
    if (!el) return;
    var handler = function() {
      // Validate capitalization for name fields
      if ((el === firstNameInput || el === lastNameInput) && el.value.trim().length === 1) {
        validateCapitalization(el);
      }
      if (current === 1) {
        recomputeNext();
      }
    };
    el.addEventListener('input', handler);
    el.addEventListener('change', handler);
  });

  // Recompute Next on Step 2 required fields (address fields)
  var addressInputs = ['purok_street', 'barangay', 'municipality_city', 'province', 'country', 'zip_code'];
  
  // Live address field validation function
  function validateAddressField(fieldId){
    var el = document.getElementById(fieldId);
    if (!el) return true;
    var val = (el.value || '').trim();
    var errId = fieldId + '_error';
    // Prefer an error element inside the same parent so we avoid duplicates across the document
    var errEl = null;
    if (el.parentNode) {
      // If an element with the specific id exists under this parent, use it
      errEl = el.parentNode.querySelector('#' + errId);
      // Otherwise, if there's any leftover .field-error in this parent, reuse it
      if (!errEl) {
        var existing = el.parentNode.querySelector('.field-error');
        if (existing) errEl = existing;
      }
    }
    // Fallback to global id search
    if (!errEl) errEl = document.getElementById(errId);

    // Create error element if it doesn't exist yet
    if (!errEl) {
      errEl = document.createElement('div');
      errEl.id = errId;
      errEl.className = 'field-error';
      errEl.style.color = '#e74c3c';
      errEl.style.fontSize = '12px';
      errEl.style.marginTop = '5px';
      errEl.style.marginBottom = '8px';
      // Append after the input field
      if (el.parentNode) {
        el.parentNode.appendChild(errEl);
      } else {
        document.body.appendChild(errEl);
      }
    }
    
    // If empty, don't show error (unless required check handles it)
    if (!val) {
      errEl.textContent = '';
      errEl.style.display = 'none';
      return false;
    }
    
    // Validate based on field type
    var isValid = true;
    var errorMsg = '';
    
    if (fieldId === 'purok_street') {
      // Allow letters, numbers, space, . , - #
      if (!/^[a-zA-Z0-9\s\.,\-#]+$/.test(val)) {
        isValid = false;
        errorMsg = 'Only letters, numbers, space, . , - # are allowed';
      } else if (val.indexOf('  ') !== -1) {
        isValid = false;
        errorMsg = 'Double spaces are not allowed';
      }
    } else if (fieldId === 'zip_code') {
      // Must be exactly 4 digits
      if (!/^\d{4}$/.test(val)) {
        isValid = false;
        errorMsg = 'Zip code must be 4 digits';
      }
    } else {
      // For location fields: barangay, municipality_city, province, country
      if (fieldId === 'barangay' || fieldId === 'municipality_city' || fieldId === 'province' || fieldId === 'country') {
        // Letters and single spaces only, first letter capitalized.
        var rawVal = el.value || '';
        var hasNumber = /\d/.test(val);
        var hasSpecialChar = /[^a-zA-Z\s0-9]/.test(val);

        if (hasNumber && hasSpecialChar) {
          isValid = false;
          errorMsg = 'Numbers and special characters are not allowed';
        } else if (hasNumber) {
          isValid = false;
          errorMsg = 'Numbers are not allowed';
        } else if (hasSpecialChar) {
          isValid = false;
          errorMsg = 'Special characters are not allowed';
        } else if (/\s{2,}/.test(rawVal)) {
          isValid = false;
          errorMsg = 'Double spaces are not allowed';
        } else if (!/^[A-Z]/.test(val)) {
          isValid = false;
          errorMsg = 'First letter must be capitalized';
        } else {
          isValid = true;
        }
      }
    }
    
    if (!isValid) {
      errEl.textContent = errorMsg;
      errEl.style.display = 'block';
      el.style.borderColor = '';
      return false;
    } else {
      errEl.textContent = '';
      errEl.style.display = 'none';
      el.style.borderColor = '';
      return true;
    }
  }
  
  addressInputs.forEach(function(fieldId){
    var el = document.getElementById(fieldId);
    if (!el) return;
    el.addEventListener('input', function(){ 
      validateAddressField(fieldId); 
      if (current === 2) recomputeNext(); 
    });
    el.addEventListener('change', function(){ 
      validateAddressField(fieldId); 
      if (current === 2) recomputeNext(); 
    });
    el.addEventListener('blur', function(){ 
      validateAddressField(fieldId); 
      if (current === 2) recomputeNext(); 
    });
  });

  // Recompute Next on Step 3 required fields (username, password, confirm password)
  // Live username validation function (realtime) with touched state
  var usernameTouched = false;
  function validateUsernameRealtime(){
    if (!usernameInput) return true;
    var u = (usernameInput.value || '').trim();
    var uErr = document.getElementById('username_error');
    if (!uErr) {
      uErr = document.createElement('div');
      uErr.id = 'username_error';
      uErr.className = 'field-error';
      uErr.style.color = '#e74c3c';
      uErr.style.fontSize = '12px';
      uErr.style.marginTop = '5px';
      usernameInput.parentNode.appendChild(uErr);
    }
    if (!u) {
      if (usernameTouched) {
        uErr.textContent = 'Username is required';
        uErr.style.display = 'block';
        usernameInput.style.borderColor = '';
        return false;
      } else {
        uErr.textContent = '';
        uErr.style.display = 'none';
        usernameInput.style.borderColor = '';
        return false;
      }
    }
    if (u.length < 4 || u.length > 20) {
      uErr.textContent = 'Username must be 4-20 characters';
      uErr.style.display = 'block';
      usernameInput.style.borderColor = '';
      return false;
    } else {
      uErr.textContent = '';
      uErr.style.display = 'none';
      usernameInput.style.borderColor = '';
      return true;
    }
  }

  // Only attach realtime username validation (always runs on input/change) with touched state
  // (Do NOT attach duplicate listeners via the forEach loop below)
  if (usernameInput) {
    usernameInput.addEventListener('input', function(){ usernameTouched = true; validateUsernameRealtime(); if (current === 3) recomputeNext(); });
    usernameInput.addEventListener('change', function(){ usernameTouched = true; validateUsernameRealtime(); if (current === 3) recomputeNext(); });
    usernameInput.addEventListener('blur', function(){ usernameTouched = true; validateUsernameRealtime(); if (current === 3) recomputeNext(); });
    // initialize state
    validateUsernameRealtime();
  }

  // Attach listeners to password fields only (username handled above)
  [passwordInput, confirmPasswordInput].forEach(function(el){
    if (!el) return;
    el.addEventListener('input', function(){ if (current === 3) recomputeNext(); });
    el.addEventListener('change', function(){ if (current === 3) recomputeNext(); });
  });

  btnNext && btnNext.addEventListener('click', function(e){
    e.preventDefault();
    
    // Validate current step first
    if (!validateCurrentStep()) {
      return false;
    }

    // On Step 1: do not wait; only block if ID format invalid or server already confirmed duplicate
    if (current === 1) {
      var val = (idInput && idInput.value || '').trim();
      if (!isValidIdFormat(val) || idExists) {
        return false;
      }
    }

    // On Step 2: all required fields should already be validated above
    // No additional validation needed - proceed to step 3

    // On Step 3: this is the last step, so Next button should be hidden and Register button shown
    // Password match validation happens in recomputeNext() for button state

    // Proceed to next step
    if (current < steps.length){ 
      current++; 
      showStep(current); 
    }
    
    return false;
  });
  btnPrev && btnPrev.addEventListener('click', function(){
    if (current > 1){ current--; showStep(current); }
  });

  // Auto-calculate Age from Birthdate so the required Age field is populated
  var birthInput = document.getElementById('birthdate');
  var ageInput = document.getElementById('age');
  function updateAge(){
    if (!birthInput || !ageInput) return;
    var val = birthInput.value;
    if (!val){ ageInput.value = ''; return; }
    var b = new Date(val);
    if (isNaN(b.getTime())) { ageInput.value = ''; return; }
    var t = new Date();
    var age = t.getFullYear() - b.getFullYear();
    var m = t.getMonth() - b.getMonth();
    if (m < 0 || (m === 0 && t.getDate() < b.getDate())) age--;
    ageInput.value = (age >= 0 && isFinite(age)) ? age : '';
  }
  if (birthInput){
    birthInput.addEventListener('change', function(){ updateAge(); recomputeNext(); });
    birthInput.addEventListener('input', function(){ updateAge(); recomputeNext(); });
  }
  // Initialize age on load if birthdate has a value
  updateAge();

  showStep(current);
})();

</script>

<script src="js/register.js?v=<?php echo filemtime(__DIR__ . '/js/register.js'); ?>"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const questionSelects = [
        document.getElementById('auth_question1'),
        document.getElementById('auth_question2'),
        document.getElementById('auth_question3')
    ];

    // Store all available questions
    const allQuestions = [
        "Who is your best friend in Elementary?",
        "What is the name of your favorite pet?",
        "Who is your favorite teacher in high school?",
        "What is your mother's maiden name?",
        "In what city were you born?",
        "What was your first car's model?"
    ];

    // Function to update the dropdown options
    function updateQuestionOptions() {
        const selectedQuestions = new Set();
        
        // Get all currently selected questions
        questionSelects.forEach(select => {
            if (select && select.value) {
                selectedQuestions.add(select.value);
            }
        });

        // Update each select's options
        questionSelects.forEach((select, index) => {
            if (!select) return;
            
            const currentValue = select.value;
            const options = select.options;
            
            // Clear existing options (keep the first "Select a question" option)
            while (options.length > 1) {
                select.remove(1);
            }

            // Add available questions
            allQuestions.forEach(question => {
                // Only add if not selected in other dropdowns or is the current value
                if (!selectedQuestions.has(question) || question === currentValue) {
                    const option = document.createElement('option');
                    option.value = question;
                    option.textContent = question;
                    option.selected = (question === currentValue);
                    select.add(option);
                }
            });
        });
    }

    // Add event listeners to all select elements
    questionSelects.forEach(select => {
        if (select) {
            select.addEventListener('change', updateQuestionOptions);
        }
    });

    // Initialize the options
    updateQuestionOptions();
});
</script>

<?php require 'php/site_footer.php'; ?>
<?php require_once 'php/footer.php'; ?>