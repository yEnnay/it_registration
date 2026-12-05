<?php
require_once 'php/config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$sessionUserId = (int) $_SESSION['user_id'];
$sessionUserStmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
$sessionUserStmt->execute([$sessionUserId]);
$sessionUser = $sessionUserStmt->fetch(PDO::FETCH_ASSOC);
$requestedUserId = (int) ($_POST['user_id'] ?? $_GET['user_id'] ?? 0);
$editingAccount = $requestedUserId > 0 && hasRole($sessionUser, ['super_admin']);
$userId = $editingAccount ? $requestedUserId : $sessionUserId;
$userStmt = $pdo->prepare('SELECT * FROM users WHERE id = ? AND role IN ("admin", "super_admin")');
$userStmt->execute([$userId]);
$user = $userStmt->fetch(PDO::FETCH_ASSOC);

if (!$user || (!$editingAccount && (bool) ($user['setup_completed'] ?? true))) {
    header('Location: index.php');
    exit;
}

$errors = [];
$fieldErrors = [];

// Same question list as the registration form.
$questionChoices = [
    "Who is your best friend in Elementary?",
    "What is the name of your favorite pet?",
    "Who is your favorite teacher in high school?",
    "What is your mother's maiden name?",
    "In what city were you born?",
    "What was your first car's model?"
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = trim($_POST['first_name'] ?? '');
    $middleName = trim($_POST['middle_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $nameExtension = trim($_POST['name_extension'] ?? '');
    $birthdate = $_POST['birthdate'] ?? '';
    $gender = trim($_POST['gender'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $purokStreet = trim($_POST['purok_street'] ?? '');
    $barangay = trim($_POST['barangay'] ?? '');
    $municipalityCity = trim($_POST['municipality_city'] ?? '');
    $province = trim($_POST['province'] ?? '');
    $country = trim($_POST['country'] ?? '');
    $zipCode = trim($_POST['zip_code'] ?? '');
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    foreach ([
        'first_name' => ['First name', $firstName],
        'last_name' => ['Last name', $lastName],
        'birthdate' => ['Birthdate', $birthdate],
        'gender' => ['Gender', $gender],
        'email' => ['Email', $email],
        'purok_street' => ['Purok/Street', $purokStreet],
        'barangay' => ['Barangay', $barangay],
        'municipality_city' => ['Municipality/City', $municipalityCity],
        'province' => ['Province', $province],
        'country' => ['Country', $country],
        'zip_code' => ['Zip code', $zipCode]
    ] as $field => $value) {
        if ($value[1] === '') {
            $fieldErrors[$field] = $value[0] . ' is required.';
        }
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $fieldErrors['email'] = 'Please enter a valid email address.';
    }
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $emailStmt = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
        $emailStmt->execute([$email, $userId]);
        if ($emailStmt->fetch()) {
            $fieldErrors['email'] = 'Email address is already in use. Please use a different email.';
        }
    }
    if ($birthdate !== '') {
        try {
            $birth = new DateTime($birthdate);
            $age = (new DateTime())->diff($birth)->y;
            if ($age < 18) {
                $fieldErrors['birthdate'] = 'Account administrators must be at least 18 years old.';
            }
        } catch (Exception $e) {
            $fieldErrors['birthdate'] = 'Please enter a valid birthdate.';
            $age = 0;
        }
    } else {
        $age = 0;
    }

    if ($zipCode !== '' && !preg_match('/^\d{4}$/', $zipCode)) {
        $fieldErrors['zip_code'] = preg_match('/\D/', $zipCode) ? 'Zip code must contain numbers only.' : 'Zip code must be 4 digits.';
    }
    // Name format: letters and single spaces only, first letter capitalized.
    foreach (['first_name' => $firstName, 'middle_name' => $middleName, 'last_name' => $lastName] as $nameField => $nameValue) {
        if ($nameValue === '' || !empty($fieldErrors[$nameField])) {
            continue;
        }
        if (preg_match('/\d/', $nameValue)) {
            $fieldErrors[$nameField] = 'Numbers are not allowed.';
        } elseif (preg_match('/[^A-Za-z\s]/', $nameValue)) {
            $fieldErrors[$nameField] = 'Special characters are not allowed.';
        } elseif (preg_match('/\s{2,}/', $nameValue)) {
            $fieldErrors[$nameField] = 'Double spaces are not allowed.';
        } elseif (!preg_match('/^[A-Z]/', $nameValue)) {
            $fieldErrors[$nameField] = 'First letter must be capitalized.';
        }
    }
    // Address format (same rules as the registration form).
    if ($purokStreet !== '' && empty($fieldErrors['purok_street'])) {
        if (!preg_match('/^[A-Za-z0-9\s.,#-]+$/', $purokStreet)) {
            $fieldErrors['purok_street'] = 'Only letters, numbers, space, . , - # are allowed.';
        } elseif (preg_match('/\s{2,}/', $purokStreet)) {
            $fieldErrors['purok_street'] = 'Double spaces are not allowed.';
        }
    }
    foreach (['barangay' => $barangay, 'municipality_city' => $municipalityCity, 'province' => $province, 'country' => $country] as $addressField => $addressValue) {
        if ($addressValue === '' || !empty($fieldErrors[$addressField])) {
            continue;
        }
        if (preg_match('/\d/', $addressValue)) {
            $fieldErrors[$addressField] = 'Numbers are not allowed.';
        } elseif (preg_match('/[^A-Za-z\s]/', $addressValue)) {
            $fieldErrors[$addressField] = 'Special characters are not allowed.';
        } elseif (preg_match('/\s{2,}/', $addressValue)) {
            $fieldErrors[$addressField] = 'Double spaces are not allowed.';
        } elseif (!preg_match('/^[A-Z]/', $addressValue)) {
            $fieldErrors[$addressField] = 'First letter must be capitalized.';
        }
    }
    if (strlen($newPassword) < 8 || !preg_match('/[A-Z]/', $newPassword) || !preg_match('/\d/', $newPassword) || !preg_match('/[^a-zA-Z0-9]/', $newPassword)) {
        $fieldErrors['new_password'] = 'Password must meet all password requirements listed below.';
    }
    if ($newPassword !== $confirmPassword) {
        $fieldErrors['confirm_password'] = 'Passwords do not match.';
    }

    $questions = [];
    for ($i = 1; $i <= 3; $i++) {
        $question = trim($_POST['question' . $i] ?? '');
        $answer = trim($_POST['answer' . $i] ?? '');
        if (!in_array($question, $questionChoices, true) || empty($answer)) {
            if (!in_array($question, $questionChoices, true)) {
                $fieldErrors['question' . $i] = "Authentication Question $i is required.";
            }
            if ($answer === '') {
                $fieldErrors['answer' . $i] = "Authentication Answer $i is required.";
            }
        }
        $questions[] = [$question, $answer];
    }
    $selectedQuestions = array_column($questions, 0);
    if (count(array_filter($selectedQuestions)) === 3 && count(array_unique($selectedQuestions)) !== 3) {
        foreach (array_keys($questions) as $index) {
            $fieldErrors['question' . ($index + 1)] = 'Please choose three different secret questions.';
        }
    }

    if (!$errors && !$fieldErrors) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('UPDATE users SET first_name = ?, middle_name = ?, last_name = ?, name_extension = ?, birthdate = ?, age = ?, gender = ?, email = ?, purok_street = ?, barangay = ?, municipality_city = ?, province = ?, country = ?, zip_code = ?, password = ?, account_status = "approved", setup_completed = 1 WHERE id = ?');
            $stmt->execute([
                $firstName, $middleName, $lastName, $nameExtension, $birthdate, $age, $gender, $email,
                $purokStreet, $barangay, $municipalityCity, $province, $country, $zipCode,
                password_hash($newPassword, PASSWORD_DEFAULT), $userId
            ]);

            $pdo->prepare('DELETE FROM auth_questions WHERE user_id = ?')->execute([$userId]);
            $questionStmt = $pdo->prepare('INSERT INTO auth_questions (user_id, question, answer) VALUES (?, ?, ?)');
            foreach ($questions as [$question, $answer]) {
                $questionStmt->execute([$userId, $question, password_hash($answer, PASSWORD_DEFAULT)]);
            }

            $pdo->commit();
            header('Location: ' . ($editingAccount ? 'admin.php#administrator-management' : 'index.php'));
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Unable to save account setup. Please try again.';
        }
    }
} else {
    $firstName = $user['first_name'] ?? '';
    $middleName = $user['middle_name'] ?? '';
    $lastName = $user['last_name'] ?? '';
    $nameExtension = $user['name_extension'] ?? '';
    $birthdate = $user['birthdate'] ?? '';
    // 2000-01-01 is only the placeholder saved when an administrator creates the account:
    // leave Birthdate (and the auto-calculated Age) empty so the account owner enters it.
    if (!(bool) ($user['setup_completed'] ?? false) && $birthdate === '2000-01-01') {
        $birthdate = '';
    }
    $gender = $user['gender'] ?? '';
    $email = $user['email'] ?? '';
    $purokStreet = $user['purok_street'] ?? '';
    $barangay = $user['barangay'] ?? '';
    $municipalityCity = $user['municipality_city'] ?? '';
    $province = $user['province'] ?? '';
    $country = $user['country'] ?? '';
    $zipCode = $user['zip_code'] ?? '';
}

require_once 'php/header.php';
function setupValue($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
function setupFieldError($fieldErrors, $field) {
    if (!isset($fieldErrors[$field])) {
        return '';
    }
    return '<span class="setup-field-error" role="alert">' . htmlspecialchars($fieldErrors[$field], ENT_QUOTES, 'UTF-8') . '</span>';
}
?>
<div class="setup-container<?php echo $editingAccount ? '' : ' account-setup-container'; ?>">
    <div class="setup-card<?php echo $editingAccount ? '' : ' account-setup-card'; ?>">
        <h2><?php echo $editingAccount ? 'Edit Administrator Account' : 'Complete Your Account'; ?></h2>
        <p class="setup-intro"><?php echo $editingAccount ? 'Update the complete account information, security questions, and password.' : 'Please complete your information, security questions, and password before entering your dashboard.'; ?></p>
        <?php if ($errors): ?>
            <div class="error-messages"><ul><?php foreach ($errors as $error): ?><li><?php echo htmlspecialchars($error); ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <form method="POST" id="setup-form" data-editing-account="<?php echo $editingAccount ? '1' : '0'; ?>" data-field-errors="<?php echo htmlspecialchars(json_encode($fieldErrors), ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($editingAccount): ?><input type="hidden" name="user_id" value="<?php echo $userId; ?>"><?php endif; ?>

            <?php if ($editingAccount): ?>
                <a class="setup-close" href="logout.php" aria-label="Cancel, sign out and return to the Home page">&times;</a>
                <div class="setup-stepper" aria-label="Edit steps">
                    <div class="setup-step-indicator is-active" data-step-indicator="1"><span class="step-number">1</span><span class="step-label">Account Information</span></div>
                    <div class="setup-step-indicator" data-step-indicator="2"><span class="step-number">2</span><span class="step-label">Security Questions</span></div>
                    <div class="setup-step-indicator" data-step-indicator="3"><span class="step-number">3</span><span class="step-label">Change Password</span></div>
                </div>
            <?php endif; ?>

            <?php if ($editingAccount): ?>
                <div class="setup-step-panel is-active" data-step-panel="1">
                    <h3>Account Information</h3>
                    <div class="setup-grid">
                        <label>Username<input value="<?php echo setupValue($user['username']); ?>" disabled></label>
                        <label>Email<input type="email" name="email" value="<?php echo setupValue($email); ?>" required><?php echo setupFieldError($fieldErrors, 'email'); ?></label>
                        <label>First name<span class="setup-name-control"><input name="first_name" value="<?php echo setupValue($firstName); ?>" required><?php echo setupFieldError($fieldErrors, 'first_name'); ?></span></label>
                        <label>Middle name<span class="setup-name-control"><input name="middle_name" placeholder="Optional" value="<?php echo setupValue($middleName); ?>"><?php echo setupFieldError($fieldErrors, 'middle_name'); ?></span></label>
                        <label>Last name<span class="setup-name-control"><input name="last_name" value="<?php echo setupValue($lastName); ?>" required><?php echo setupFieldError($fieldErrors, 'last_name'); ?></span></label>
                        <label>Name extension<select name="name_extension"><option value="">None</option><?php foreach (['Jr.', 'Sr.', 'III', 'Others'] as $extension): ?><option value="<?php echo setupValue($extension); ?>" <?php echo $nameExtension === $extension ? 'selected' : ''; ?>><?php echo setupValue($extension); ?></option><?php endforeach; ?></select></label>
                        <label>Birthdate<input type="date" name="birthdate" value="<?php echo setupValue($birthdate); ?>" required><?php echo setupFieldError($fieldErrors, 'birthdate'); ?></label>
                        <label>Age<span class="setup-age-control"><input type="number" name="age" readonly><small>Age is automatically calculated from birthdate</small></span></label>
                        <label>Gender<select name="gender" required><option value="">Select gender</option><option value="Male" <?php echo $gender === 'Male' ? 'selected' : ''; ?>>Male</option><option value="Female" <?php echo $gender === 'Female' ? 'selected' : ''; ?>>Female</option></select><?php echo setupFieldError($fieldErrors, 'gender'); ?></label>
                        <label>Purok/Street<input name="purok_street" value="<?php echo setupValue($purokStreet); ?>" required><?php echo setupFieldError($fieldErrors, 'purok_street'); ?></label>
                        <label>Barangay<input name="barangay" value="<?php echo setupValue($barangay); ?>" required><?php echo setupFieldError($fieldErrors, 'barangay'); ?></label>
                        <label>Municipality/City<input name="municipality_city" value="<?php echo setupValue($municipalityCity); ?>" required><?php echo setupFieldError($fieldErrors, 'municipality_city'); ?></label>
                        <label>Province<input name="province" value="<?php echo setupValue($province); ?>" required><?php echo setupFieldError($fieldErrors, 'province'); ?></label>
                        <label>Country<input name="country" value="<?php echo setupValue($country); ?>" required><?php echo setupFieldError($fieldErrors, 'country'); ?></label>
                        <label>Zip code<input name="zip_code" value="<?php echo setupValue($zipCode); ?>" inputmode="numeric" maxlength="4" required><?php echo setupFieldError($fieldErrors, 'zip_code'); ?></label>
                    </div>
                </div>

                <div class="setup-step-panel" data-step-panel="2">
                    <h3>Security Questions</h3>
                    <div class="setup-grid questions-grid">
                        <?php for ($i = 1; $i <= 3; $i++): ?>
                            <label>Question <?php echo $i; ?><select name="question<?php echo $i; ?>" required><option value="">Select a question</option><?php foreach ($questionChoices as $choice): ?><option value="<?php echo setupValue($choice); ?>" <?php echo ($_POST['question' . $i] ?? '') === $choice ? 'selected' : ''; ?>><?php echo setupValue($choice); ?></option><?php endforeach; ?></select><?php echo setupFieldError($fieldErrors, 'question' . $i); ?></label>
                            <label>Answer <?php echo $i; ?><span class="setup-input-with-icon"><input type="password" id="answer<?php echo $i; ?>" name="answer<?php echo $i; ?>" value="<?php echo setupValue($_POST['answer' . $i] ?? ''); ?>" required><button type="button" class="setup-toggle-visibility" data-target="answer<?php echo $i; ?>" aria-label="Show answer" title="Show answer"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7 11-7 11-7-4-7-11-7zm0 12a5 5 0 1 1 0-10 5 5 0 0 1 0 10z" fill="currentColor"/></svg></button></span><?php echo setupFieldError($fieldErrors, 'answer' . $i); ?></label>
                        <?php endfor; ?>
                    </div>
                </div>

                <div class="setup-step-panel" data-step-panel="3">
                    <h3>Change Password</h3>
                    <div class="setup-grid password-grid">
                        <label>New password<span class="setup-input-with-icon"><input type="password" id="new_password" name="new_password" required><button type="button" class="setup-toggle-visibility" data-target="new_password" aria-label="Show password" title="Show password"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7 11-7 11-7-4-7-11-7zm0 12a5 5 0 1 1 0-10 5 5 0 1 0 10 0 5 5 0 0 0 10 0 5 5 0 0 0 10 0z" fill="currentColor"/></svg></button></span></label>
                        <label>Confirm password<span class="setup-input-with-icon"><input type="password" id="confirm_password" name="confirm_password" required><button type="button" class="setup-toggle-visibility" data-target="confirm_password" aria-label="Show password" title="Show password"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7-11-7-11-7zm0 12a5 5 0 1 1 0-10 5 5 0 0 1 0 10 5 5 0 0 1 0 10 5 5 0 0 1 0 10z" fill="currentColor"/></svg></button></span><span class="password-match-feedback" aria-live="polite"></span></label>
                    </div>
                </div>

                <div class="setup-actions setup-step-actions">
                    <button type="button" class="setup-secondary setup-back" hidden>Back</button>
                    <button type="button" class="setup-primary setup-next">Next</button>
                    <button type="submit" class="setup-primary setup-submit" hidden>Save Account Changes</button>
                </div>
            <?php else: ?>
                <div class="setup-stepper" aria-label="Account setup steps">
                    <div class="setup-step-indicator is-active" data-step-indicator="1"><span class="step-number">1</span><span class="step-label">Account Information</span></div>
                    <div class="setup-step-indicator" data-step-indicator="2"><span class="step-number">2</span><span class="step-label">Security Questions</span></div>
                    <div class="setup-step-indicator" data-step-indicator="3"><span class="step-number">3</span><span class="step-label">Change Password</span></div>
                </div>
                <div class="setup-step-panel is-active" data-step-panel="1">
                <h3>Account Information</h3>
                <div class="setup-grid">
                    <label>Username<input value="<?php echo setupValue($user['username']); ?>" disabled></label>
                    <label>Email<input type="email" name="email" value="<?php echo setupValue($email); ?>" required></label>
                    <label>First name<span class="setup-name-control"><input name="first_name" value="<?php echo setupValue($firstName); ?>" required></span></label>
                    <label>Middle name<span class="setup-name-control"><input name="middle_name" placeholder="Optional" value="<?php echo setupValue($middleName); ?>"></span></label>
                    <label>Last name<span class="setup-name-control"><input name="last_name" value="<?php echo setupValue($lastName); ?>" required></span></label>
                    <label>Name extension<select name="name_extension"><option value="">None</option><?php foreach (['Jr.', 'Sr.', 'III', 'Others'] as $extension): ?><option value="<?php echo setupValue($extension); ?>" <?php echo $nameExtension === $extension ? 'selected' : ''; ?>><?php echo setupValue($extension); ?></option><?php endforeach; ?></select></label>
                    <label>Birthdate<input type="date" name="birthdate" value="<?php echo setupValue($birthdate); ?>" required></label>
                    <label>Age<span class="setup-age-control"><input type="number" name="age" readonly><small>Age is automatically calculated from birthdate</small></span></label>
                    <label>Gender<select name="gender" required><option value="">Select gender</option><option value="Male" <?php echo $gender === 'Male' ? 'selected' : ''; ?>>Male</option><option value="Female" <?php echo $gender === 'Female' ? 'selected' : ''; ?>>Female</option></select></label>
                    <label>Purok/Street<input name="purok_street" value="<?php echo setupValue($purokStreet); ?>" required></label>
                    <label>Barangay<input name="barangay" value="<?php echo setupValue($barangay); ?>" required></label>
                    <label>Municipality/City<input name="municipality_city" value="<?php echo setupValue($municipalityCity); ?>" required></label>
                    <label>Province<input name="province" value="<?php echo setupValue($province); ?>" required></label>
                    <label>Country<input name="country" value="<?php echo setupValue($country); ?>" required></label>
                    <label>Zip code<input name="zip_code" value="<?php echo setupValue($zipCode); ?>" inputmode="numeric" maxlength="4" required></label>
                </div>
                </div>

                <div class="setup-step-panel" data-step-panel="2">
                <h3>Security Questions</h3>
                <div class="setup-grid questions-grid">
                    <?php for ($i = 1; $i <= 3; $i++): ?>
                        <label>Question <?php echo $i; ?><select name="question<?php echo $i; ?>" required><option value="">Select a question</option><?php foreach ($questionChoices as $choice): ?><option value="<?php echo setupValue($choice); ?>" <?php echo ($_POST['question' . $i] ?? '') === $choice ? 'selected' : ''; ?>><?php echo setupValue($choice); ?></option><?php endforeach; ?></select><?php echo setupFieldError($fieldErrors, 'question' . $i); ?></label>
                        <label>Answer <?php echo $i; ?><span class="setup-input-with-icon"><input type="password" id="answer<?php echo $i; ?>" name="answer<?php echo $i; ?>" value="<?php echo setupValue($_POST['answer' . $i] ?? ''); ?>" required><button type="button" class="setup-toggle-visibility" data-target="answer<?php echo $i; ?>" aria-label="Show answer" title="Show answer"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7 11-7 11-7-4-7-11-7zm0 12a5 5 0 1 1 0-10 5 5 0 0 1 0 10z" fill="currentColor"/></svg></button></span><?php echo setupFieldError($fieldErrors, 'answer' . $i); ?></label>
                    <?php endfor; ?>
                </div>
                </div>

                <div class="setup-step-panel" data-step-panel="3">
                <h3>Change Password</h3>
                <div class="setup-grid password-grid">
                    <label>New password<span class="setup-input-with-icon"><input type="password" id="new_password" name="new_password" required><button type="button" class="setup-toggle-visibility" data-target="new_password" aria-label="Show password" title="Show password"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7 11-7 11-7-4-7-11-7zm0 12a5 5 0 1 1 0-10 5 5 0 1 0 10 0 5 5 0 0 0 10 0 5 5 0 0 0 10 0z" fill="currentColor"/></svg></button></span></label>
                    <label>Confirm password<span class="setup-input-with-icon"><input type="password" id="confirm_password" name="confirm_password" required><button type="button" class="setup-toggle-visibility" data-target="confirm_password" aria-label="Show password" title="Show password"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7 11-7 11-7-4-7-11-7zm0 12a5 5 0 1 1 0-10 5 5 0 0 1 0 10 5 5 0 0 1 0 10 5 5 0 0 1 0 10z" fill="currentColor"/></svg></button></span></label>
                </div>
                </div>
                <div class="setup-actions setup-step-actions">
                    <a class="setup-cancel" href="logout.php" title="Sign out and return to the Home page">Cancel</a>
                    <button type="button" class="setup-secondary setup-back" hidden>Back</button>
                    <button type="button" class="setup-primary setup-next">Next</button>
                    <button type="submit" class="setup-primary setup-submit" hidden>Save and Open Dashboard</button>
                </div>
            <?php endif; ?>
        </form>
    </div>
</div>
<script>
(function () {
    var form = document.getElementById('setup-form');
    if (form) {
        var panels = Array.prototype.slice.call(document.querySelectorAll('.setup-step-panel'));
        var indicators = Array.prototype.slice.call(document.querySelectorAll('.setup-step-indicator'));
        var nextButton = document.querySelector('.setup-next');
        var backButton = document.querySelector('.setup-back');
        var submitButton = document.querySelector('.setup-submit');
        var currentStep = 1;
        var fieldErrors = JSON.parse(form.getAttribute('data-field-errors') || '{}');
        form.noValidate = true;

        function updateAgeField(birthdateField) {
            var ageField = form.elements.namedItem('age');
            if (!ageField) {
                return;
            }
            if (!birthdateField.value) {
                ageField.value = '';
                return;
            }
            var parts = birthdateField.value.split('-');
            var birthdate = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
            if (Number.isNaN(birthdate.getTime())) {
                ageField.value = '';
                return;
            }
            var today = new Date();
            var age = today.getFullYear() - birthdate.getFullYear();
            if (today.getMonth() < birthdate.getMonth() ||
                (today.getMonth() === birthdate.getMonth() && today.getDate() < birthdate.getDate())) {
                age--;
            }
            ageField.value = age >= 0 ? age : '';
        }

        var birthdateField = form.elements.namedItem('birthdate');
        if (birthdateField) {
            updateAgeField(birthdateField);
            birthdateField.addEventListener('input', function () {
                updateAgeField(birthdateField);
            });
            birthdateField.addEventListener('change', function () {
                updateAgeField(birthdateField);
            });
        }

        var newPasswordField = form.elements.namedItem('new_password');
        var confirmPasswordField = form.elements.namedItem('confirm_password');
        if (newPasswordField && confirmPasswordField) {
            var passwordStrengthFeedback = form.querySelector('.password-strength-feedback');
            if (!passwordStrengthFeedback) {
                passwordStrengthFeedback = document.createElement('div');
                passwordStrengthFeedback.className = 'password-strength-feedback';
                passwordStrengthFeedback.setAttribute('aria-live', 'polite');
                newPasswordField.closest('label').appendChild(passwordStrengthFeedback);
            }
            var strengthLabel = passwordStrengthFeedback.querySelector('.password-strength-label');
            if (!strengthLabel) {
                strengthLabel = document.createElement('span');
                strengthLabel.className = 'password-strength-label';
                passwordStrengthFeedback.appendChild(strengthLabel);
            }
            var requirementsList = passwordStrengthFeedback.querySelector('.password-requirements');
            if (!requirementsList) {
                requirementsList = document.createElement('ul');
                requirementsList.className = 'password-requirements';
                passwordStrengthFeedback.appendChild(requirementsList);
            }

            function updatePasswordStrength() {
                var password = newPasswordField.value;
                var requirements = [
                    { message: 'Password must be at least 8 characters long', met: password.length >= 8 },
                    { message: 'Password must contain at least one uppercase letter', met: /[A-Z]/.test(password) },
                    { message: 'Password must contain at least one number', met: /\d/.test(password) },
                    { message: 'Password must contain at least one special character', met: /[^a-zA-Z0-9]/.test(password) }
                ];
                var missingRequirements = requirements.filter(function (requirement) {
                    return !requirement.met;
                });
                var score = requirements.length - missingRequirements.length;
                var strength = score <= 1 ? 'Weak' : (score <= 3 ? 'Medium' : 'Strong');

                passwordStrengthFeedback.classList.remove('is-weak', 'is-medium', 'is-strong');
                strengthLabel.textContent = password ? strength : '';
                passwordStrengthFeedback.classList.add('is-' + strength.toLowerCase());
                requirementsList.replaceChildren();
                missingRequirements.forEach(function (requirement) {
                    var item = document.createElement('li');
                    item.textContent = requirement.message;
                    requirementsList.appendChild(item);
                });
            }

            var passwordMatchFeedback = form.querySelector('.password-match-feedback');
            if (!passwordMatchFeedback) {
                passwordMatchFeedback = document.createElement('span');
                passwordMatchFeedback.className = 'password-match-feedback';
                passwordMatchFeedback.setAttribute('aria-live', 'polite');
                confirmPasswordField.closest('label').appendChild(passwordMatchFeedback);
            }
            passwordMatchFeedback.id = 'password-match-feedback';
            confirmPasswordField.setAttribute('aria-describedby', passwordMatchFeedback.id);

            function updatePasswordMatchFeedback() {
                passwordMatchFeedback.classList.remove('is-match', 'is-mismatch');
                if (!confirmPasswordField.value) {
                    passwordMatchFeedback.textContent = '';
                    return;
                }
                var passwordsMatch = newPasswordField.value === confirmPasswordField.value;
                passwordMatchFeedback.textContent = passwordsMatch ? 'Passwords match' : 'Passwords do not match';
                passwordMatchFeedback.classList.add(passwordsMatch ? 'is-match' : 'is-mismatch');
            }

            newPasswordField.addEventListener('input', updatePasswordMatchFeedback);
            confirmPasswordField.addEventListener('input', updatePasswordMatchFeedback);
            newPasswordField.addEventListener('input', updatePasswordStrength);
            newPasswordField.addEventListener('change', updatePasswordMatchFeedback);
            confirmPasswordField.addEventListener('change', updatePasswordMatchFeedback);
            newPasswordField.addEventListener('change', updatePasswordStrength);
            updatePasswordStrength();
            updatePasswordMatchFeedback();
        }

        function setFieldError(field, message) {
            var label = field.closest('label');
            var nameControl = field.closest('.setup-name-control');
            var errorContainer = nameControl || label;
            var error = errorContainer.querySelector('.setup-field-error');
            if (!error) {
                error = document.createElement('span');
                error.className = 'setup-field-error';
                error.setAttribute('role', 'alert');
                errorContainer.appendChild(error);
            }
            if (nameControl) {
                error.style.color = 'red';
            }
            field.classList.add('error');
            error.textContent = message;
        }

        function clearFieldError(field) {
            field.classList.remove('error');
            var label = field.closest('label');
            var error = label.querySelector('.setup-field-error');
            if (error) {
                error.remove();
            }
        }

        function showStep(step) {
            currentStep = step;
            panels.forEach(function (panel, index) {
                var isActive = index + 1 === step;
                panel.classList.toggle('is-active', isActive);
                panel.hidden = !isActive;
                var fields = panel.querySelectorAll('input[required], select[required]');
                fields.forEach(function (field) {
                    field.required = isActive;
                });
            });
            indicators.forEach(function (indicator, index) {
                indicator.classList.toggle('is-active', index + 1 === step);
            });
            backButton.hidden = step === 1;
            nextButton.hidden = step === panels.length;
            submitButton.hidden = step !== panels.length;
        }

        function getFieldError(field) {
            var value = field.type === 'password' ? field.value : field.value.trim();
            if (field.required && !value) {
                return 'This field is required';
            }
            if (field.type === 'email' && !field.validity.valid) {
                return 'Please enter a valid email address.';
            }
            if (field.name === 'birthdate' && value) {
                var birthdate = new Date(value + 'T00:00:00');
                var today = new Date();
                var age = today.getFullYear() - birthdate.getFullYear();
                if (today.getMonth() < birthdate.getMonth() ||
                    (today.getMonth() === birthdate.getMonth() && today.getDate() < birthdate.getDate())) {
                    age--;
                }
                if (Number.isNaN(birthdate.getTime())) {
                    return 'Please enter a valid birthdate.';
                }
                if (age < 18) {
                    return 'Account administrators must be at least 18 years old.';
                }
            }
            if (field.name === 'zip_code' && field.dataset.hadLetters === '1') {
                return 'Zip code must contain numbers only.';
            }
            if (field.name === 'zip_code' && !/^\d{4}$/.test(value)) {
                return 'Zip code must be 4 digits.';
            }
            if (field.name === 'purok_street' && value) {
                if (!/^[A-Za-z0-9\s.,#-]+$/.test(value)) {
                    return 'Only letters, numbers, space, . , - # are allowed.';
                }
                if (/\s{2,}/.test(field.value)) {
                    return 'Double spaces are not allowed.';
                }
            }
            if (['barangay', 'municipality_city', 'province', 'country'].indexOf(field.name) !== -1 && value) {
                if (/\d/.test(value) && /[^A-Za-z\s0-9]/.test(value)) {
                    return 'Numbers and special characters are not allowed.';
                }
                if (/\d/.test(value)) {
                    return 'Numbers are not allowed.';
                }
                if (/[^A-Za-z\s]/.test(value)) {
                    return 'Special characters are not allowed.';
                }
                if (/\s{2,}/.test(field.value)) {
                    return 'Double spaces are not allowed.';
                }
                if (!/^[A-Z]/.test(value)) {
                    return 'First letter must be capitalized.';
                }
            }
            if (['first_name', 'middle_name', 'last_name'].indexOf(field.name) !== -1 && value) {
                if (/\d/.test(value) && /[^A-Za-z\s0-9]/.test(value)) {
                    return 'Numbers and special characters are not allowed';
                }
                if (/\d/.test(value)) {
                    return 'Numbers are not allowed';
                }
                if (/[^A-Za-z\s]/.test(value)) {
                    return 'Special characters are not allowed';
                }
                if (/\s{2,}/.test(field.value)) {
                    return 'Double spaces are not allowed';
                }
                if (/^[a-z]/.test(value)) {
                    return 'First letter must be capitalized';
                }
            }
            if (field.name === 'new_password') {
                if (value.length < 8) {
                    return 'Password must be at least 8 characters long';
                }
                if (!/[A-Z]/.test(value)) {
                    return 'Password must contain at least one uppercase letter';
                }
                if (!/\d/.test(value)) {
                    return 'Password must contain at least one number';
                }
                if (!/[^a-zA-Z0-9]/.test(value)) {
                    return 'Password must contain at least one special character';
                }
            }
            if (field.name === 'confirm_password' &&
                value !== form.elements.namedItem('new_password').value) {
                return 'Passwords do not match.';
            }
            return '';
        }

        function validateStep(step) {
            var panel = document.querySelector('[data-step-panel="' + step + '"]');
            if (!panel) {
                return true;
            }
            var fields = panel.querySelectorAll('input[required], select[required], input[name="middle_name"]');
            var isValid = true;
            for (var i = 0; i < fields.length; i++) {
                var field = fields[i];
                var message = getFieldError(field);
                if (message) {
                    setFieldError(field, message);
                    isValid = false;
                } else {
                    clearFieldError(field);
                }
            }
            if (step === 2) {
                var questions = panel.querySelectorAll('select[name^="question"]');
                var selected = Array.prototype.map.call(questions, function (question) {
                    return question.value;
                }).filter(Boolean);
                if (selected.length === 3 && new Set(selected).size !== 3) {
                    Array.prototype.forEach.call(questions, function (question) {
                        setFieldError(question, 'Please choose three different secret questions.');
                    });
                    isValid = false;
                }
            }
            return isValid;
        }

        var hasInitialError = false;
        Object.keys(fieldErrors).forEach(function (name) {
            var field = form.elements.namedItem(name);
            if (field && field.nodeType === 1) {
                setFieldError(field, fieldErrors[name]);
                var panel = field.closest('[data-step-panel]');
                if (panel && !hasInitialError) {
                    currentStep = Number(panel.getAttribute('data-step-panel'));
                    hasInitialError = true;
                }
            }
        });

        // Security questions: like the registration form, a question picked in one dropdown
        // is removed from the other two.
        var questionSelects = Array.prototype.slice.call(form.querySelectorAll('select[name^="question"]'));
        function syncQuestionOptions() {
            questionSelects.forEach(function (select) {
                var takenElsewhere = questionSelects.filter(function (other) {
                    return other !== select && other.value;
                }).map(function (other) {
                    return other.value;
                });
                Array.prototype.forEach.call(select.options, function (option) {
                    var hide = option.value !== '' && takenElsewhere.indexOf(option.value) !== -1;
                    option.hidden = hide;
                    option.disabled = hide;
                });
            });
        }
        questionSelects.forEach(function (select) {
            select.addEventListener('change', syncQuestionOptions);
        });
        syncQuestionOptions();

        form.querySelectorAll('input, select').forEach(function (field) {
            function validateOnEdit() {
                // Zip code: only numbers can be typed; typing letters shows an error.
                if (field.name === 'zip_code') {
                    var digitsOnly = field.value.replace(/\D/g, '');
                    field.dataset.hadLetters = digitsOnly !== field.value ? '1' : '0';
                    if (digitsOnly !== field.value) {
                        field.value = digitsOnly;
                        setFieldError(field, 'Zip code must contain numbers only.');
                        field.dataset.hadLetters = '0';
                        return;
                    }
                }
                if (field.classList.contains('error') ||
                    ['first_name', 'middle_name', 'last_name', 'purok_street', 'barangay', 'municipality_city', 'province', 'country'].indexOf(field.name) !== -1) {
                    var message = getFieldError(field);
                    if (message) {
                        setFieldError(field, message);
                    } else {
                        clearFieldError(field);
                    }
                }
            }
            field.addEventListener('input', validateOnEdit);
            field.addEventListener('change', validateOnEdit);
        });

        nextButton.addEventListener('click', function () {
            if (validateStep(currentStep)) {
                showStep(currentStep + 1);
            }
        });

        backButton.addEventListener('click', function () {
            showStep(currentStep - 1);
        });

        showStep(currentStep);
    }

})();
</script>
<?php require_once 'php/footer.php'; ?>
