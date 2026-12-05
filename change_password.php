<?php
require_once 'php/header.php';

$errors = [];
$success = '';
$no_questions = false;

// Check if user is authorized to change password
if (!isset($_SESSION['reset_user_id'])) {
    header('Location: login.php');
    exit;
}

// Get user information for display
$user_id = $_SESSION['reset_user_id'];
$password_reset_verified = isset($_SESSION['password_reset_verified_user_id'])
    && (int) $_SESSION['password_reset_verified_user_id'] === (int) $user_id;
$stmt = $pdo->prepare("SELECT username, first_name, last_name, id_number, email, account_status FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user_data = $stmt->fetch(PDO::FETCH_ASSOC);

// A blocked account cannot finish a password reset.
if (!$user_data || ($user_data['account_status'] ?? '') === 'blocked') {
    unset($_SESSION['reset_user_id'], $_SESSION['password_reset_verified_user_id'], $_SESSION['otp_user_id'], $_SESSION['otp_id_number'], $_SESSION['otp_account']);
    header('Location: login.php' . ($user_data ? '?blocked=1' : ''));
    exit;
}

// Mask the ID Number
$maskedIdNumber = '';
$maskedUsername = '';
$maskedEmail = '';
if ($user_data) {
    $parts = explode('-', $user_data['id_number'], 2);
    $maskedIdNumber = substr($parts[0], 0, 2) . '**-' . substr($parts[1] ?? '', -2);

    $usernameParts = explode('.', trim((string) $user_data['username']));
    $maskedUsernameParts = [];
    foreach ($usernameParts as $part) {
        $length = strlen($part);
        $maskedUsernameParts[] = $length > 2
            ? $part[0] . str_repeat('*', $length - 2) . $part[$length - 1]
            : $part;
    }
    $maskedUsername = implode('.', $maskedUsernameParts);

    $emailParts = explode('@', (string) $user_data['email'], 2);
    if (count($emailParts) === 2) {
        $maskedEmail = substr($emailParts[0], 0, 2)
            . str_repeat('*', max(3, strlen($emailParts[0]) - 2))
            . '@' . $emailParts[1];
    }
}

// Define 9 security questions
$allSecurityQuestions = [
    "Who is your best friend in Elementary?",
    "What is the name of your favorite pet?",
    "Who is your favorite teacher in high school?",
    "What is the name of your favorite teacher?",
    "What is your mother's maiden name?",
    "What was the name of your first pet?",
    "What city were you born in?",
    "In what city were you born?",
    "What was your first car's model?",
    "What is your favorite book?",
    "What is the name of your elementary school?",
    "What is your favorite movie?",
    "What is your dream job?",
    "What is the name of your best friend?",
];

// Get user's stored security questions from database
$stmt = $pdo->prepare("SELECT DISTINCT question FROM auth_questions WHERE user_id = ?");
$stmt->execute([$user_id]);
$userQuestions = $stmt->fetchAll(PDO::FETCH_COLUMN);

// If user has no questions, mark it
if (empty($userQuestions)) {
    $no_questions = true;
    $errors[] = "Security questions not set up for your account. Please contact support or reset via another method.";
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $step = $_POST['step'] ?? 'verify_security';

    if ($step === 'change_password') {
        if (!$password_reset_verified) {
            $errors[] = 'Please complete security verification first.';
        } else {
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            if (strlen($newPassword) < 8 || !preg_match('/[a-zA-Z]/', $newPassword) || !preg_match('/\d/', $newPassword) || !preg_match('/[^a-zA-Z0-9]/', $newPassword)) {
                $errors[] = 'Password must contain at least 8 characters, one letter, one number, and one special character.';
            }
            if ($newPassword !== $confirmPassword) {
                $errors[] = 'Passwords do not match.';
            }

            if (empty($errors)) {
                $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
                $stmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), $user_id]);
                $actorStmt = $pdo->prepare('SELECT id, id_number, first_name, last_name, username, role FROM users WHERE id = ?');
                $actorStmt->execute([$user_id]);
                logActivity($pdo, $actorStmt->fetch(PDO::FETCH_ASSOC) ?: null, 'Account Security', 'Password Reset', 'Reset password using email OTP and security questions');
                // Password was reset: clear the sign-in lock so the user can sign in right away
                // (failed attempts stay in the database so they still appear in the Logs).
                unset($_SESSION['lockout_start'], $_SESSION['lockout_duration'], $_SESSION['lock_username'], $_SESSION['lockout_expired']);
                unset($_SESSION['reset_user_id'], $_SESSION['password_reset_verified_user_id']);
                $success = 'Password changed successfully!';
            }
        }
    } else {
        // Verify at least 2 security questions are answered correctly
        $correct_answers = 0;
        $answered_count = 0;
        $usedQuestions = [];

        for ($i = 1; $i <= 3; $i++) {
            $question = $_POST["security_question_$i"] ?? '';
            $answer = trim($_POST["security_answer_$i"] ?? '');

            // The user picks the questions; the same question only counts once.
            if (!empty($question) && !empty($answer) && !isset($usedQuestions[$question])) {
                $usedQuestions[$question] = true;
                $answered_count++;
                $stmt = $pdo->prepare("SELECT answer FROM auth_questions WHERE user_id = ? AND question = ?");
                $stmt->execute([$user_id, $question]);
                $stored = $stmt->fetch(PDO::FETCH_ASSOC);

                $storedAnswer = $stored['answer'] ?? '';
                $normalizedAnswer = strtolower(preg_replace('/\s+/', ' ', $answer));
                $answerCandidates = array_unique([$answer, $normalizedAnswer, str_replace(' ', '', $normalizedAnswer)]);
                $isCorrect = false;
                foreach ($answerCandidates as $candidate) {
                    if ($storedAnswer !== '' && password_verify($candidate, $storedAnswer)) {
                        $isCorrect = true;
                        break;
                    }
                }
                if (!$isCorrect && $storedAnswer !== '' && password_get_info($storedAnswer)['algo'] === 0) {
                    $storedText = strtolower(preg_replace('/\s+/', ' ', trim($storedAnswer)));
                    $isCorrect = $normalizedAnswer === $storedText
                        || str_replace(' ', '', $normalizedAnswer) === str_replace(' ', '', $storedText);
                }
                if ($isCorrect) {
                    $correct_answers++;
                }
            }
        }

        if ($answered_count < 2) {
            $errors[] = "Please answer at least 2 security questions";
        } elseif ($correct_answers < 2) {
            $errors[] = "At least 2 security question answers are incorrect";
        }

        if (empty($errors)) {
            $_SESSION['password_reset_verified_user_id'] = (int) $user_id;
            header('Location: change_password.php');
            exit;
        }
    }
}

$showPasswordForm = $password_reset_verified || (isset($_POST['step']) && $_POST['step'] === 'change_password');

function getPasswordStrength($password) {
    $lengthOK   = strlen($password) >= 8;
    $hasLower   = preg_match('/[a-z]/', $password);
    $hasUpper   = preg_match('/[A-Z]/', $password);
    $hasDigit   = preg_match('/[0-9]/', $password);
    $hasSpecial = preg_match('/[^a-zA-Z0-9]/', $password);

    // Strong only if it meets policy: length, letter, number, special
    if ($lengthOK && ($hasLower || $hasUpper) && $hasDigit && $hasSpecial) {
        return 'strong';
    }

    // Medium if it partially meets the rules
    $score = 0;
    if ($lengthOK) $score++;
    if ($hasLower || $hasUpper) $score++;
    if ($hasDigit) $score++;
    if ($hasSpecial) $score++;

    if ($score >= 2) return 'medium';
    return 'weak';
}
?>

<?php require 'php/site_header.php'; ?>

<div class="container reset-flow">
    <div class="form-container">
        <a href="login.php" class="forgot-close-link" aria-label="Close and return to login" title="Close and return to login">&times;</a>
        <h2>Change Password</h2>
        
        <?php if (!empty($errors) && $_SERVER['REQUEST_METHOD'] == 'POST'): ?>
            <div class="error-messages">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php elseif (!empty($errors)): ?>
            <!-- Initial page load errors (e.g., security questions not set up) -->
            <div class="error-messages">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="success-message" data-sticky="true">
                <?php echo htmlspecialchars($success); ?>
                <p><button type="button" class="btn-submit" onclick="window.location.href='login.php'">Back to Login</button></p>
            </div>
        <?php else: ?>
            <!-- User Information Display -->
            <?php if ($user_data): ?>
                <div class="verification-summary">
                    <strong>User Information</strong>
                    <span>Account: <?php echo htmlspecialchars(trim(($user_data['first_name'] ?? '') . ' ' . ($user_data['last_name'] ?? ''))); ?></span>
                    <span>Username: <?php echo htmlspecialchars($maskedUsername); ?></span>
                    <span>ID Number: <?php echo htmlspecialchars($maskedIdNumber); ?></span>
                    <span>Email: <?php echo htmlspecialchars($maskedEmail); ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="" id="changePasswordForm">

                <!-- Security Questions Verification -->
                <?php if (!$showPasswordForm && !empty($userQuestions)): ?>
                <input type="hidden" name="step" value="verify_security">
                <div class="security-questions-section" style="margin-top: 8px; padding-top: 8px; border-top: 1px solid #ddd;">
                    <p style="font-size: 0.7rem; color: #36474d; margin-bottom: 8px;"><strong>Security Verification:</strong> Select the security questions you chose during registration and answer them. At least 2 correct answers are needed to continue.</p>

                    <?php
                    // Same question list as the registration / account setup forms; the user picks their own questions.
                    $securityQuestionChoices = [
                        "Who is your best friend in Elementary?",
                        "What is the name of your favorite pet?",
                        "Who is your favorite teacher in high school?",
                        "What is your mother's maiden name?",
                        "In what city were you born?",
                        "What was your first car's model?",
                    ];
                    for ($i = 1; $i <= 3; $i++): $selectedQuestion = $_POST["security_question_$i"] ?? ''; ?>
                        <div class="form-group">
                            <label for="security_question_<?php echo $i; ?>" class="security-question-text">Question <?php echo $i; ?> <span class="required">*</span></label>
                            <select id="security_question_<?php echo $i; ?>" name="security_question_<?php echo $i; ?>" class="security-question-select" required>
                                <option value="">Select a question</option>
                                <?php foreach ($securityQuestionChoices as $choice): ?>
                                    <option value="<?php echo htmlspecialchars($choice); ?>"<?php echo $selectedQuestion === $choice ? ' selected' : ''; ?>><?php echo htmlspecialchars($choice); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="input-with-icon password-field" style="position: relative;">
                                <input type="password" id="security_answer_<?php echo $i; ?>" name="security_answer_<?php echo $i; ?>" placeholder="Enter your answer" style="width:100%; padding:8px; border:1px solid #d5e1e4; border-radius:8px; background:#f8fcfd; font-size:0.82rem; box-sizing:border-box;">
                                <button type="button" class="password-toggle" data-target="security_answer_<?php echo $i; ?>" aria-label="Show password" title="Show password">
                                    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7 11-7 11-7-4-7-11-7zm0 12a5 5 0 1 1 0-10 5 5 0 0 1 0 10z" fill="currentColor"/></svg>
                                </button>
                            </div>
                        </div>
                    <?php endfor; ?>
                </div>
                <?php endif; ?>

                <?php if ($showPasswordForm): ?>
                <input type="hidden" name="step" value="change_password">

                <!-- Password Change Form -->
                <div class="password-change-section" style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #ddd;">
                    <p style="font-size: 0.7rem; color: #36474d; margin-bottom: 8px;"><strong>Create New Password:</strong></p>
                    
                    <div class="form-group">
                        <label for="new_password">New Password</label>
                        <div class="input-with-icon password-field" style="position: relative;">
                            <input type="password" id="new_password" name="new_password" placeholder="Enter new password" style="width:100%; padding:8px; border:1px solid #d5e1e4; border-radius:8px; background:#f8fcfd; font-size:0.82rem; box-sizing:border-box;">
                            <button type="button" class="password-toggle" data-target="new_password" aria-label="Show password" title="Show password">
                                <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7 11-7 11-7-4-7-11-7zm0 12a5 5 0 1 1 0-10 5 5 0 0 1 0 10z" fill="currentColor"/></svg>
                            </button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Re-enter New Password</label>
                        <div class="input-with-icon password-field" style="position: relative;">
                            <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter new password" style="width:100%; padding:8px; border:1px solid #d5e1e4; border-radius:8px; background:#f8fcfd; font-size:0.82rem; box-sizing:border-box;">
                            <button type="button" class="password-toggle" data-target="confirm_password" aria-label="Show password" title="Show password">
                                <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7 11-7 11-7-4-7-11-7zm0 12a5 5 0 1 1 0-10 5 5 0 0 1 0 10z" fill="currentColor"/></svg>
                            </button>
                        </div>
                    </div>

                    <div class="form-actions" style="margin-top: 8px;">
                        <a class="back-link" href="login.php">Back to Login</a>
                        <button type="submit" class="btn-submit">Change Password</button>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if (!$showPasswordForm): ?>
                <div class="form-actions">
                    <a class="back-link" href="login.php">Back to Login</a>
                    <button type="submit" class="btn-submit">Verify Security Questions</button>
                </div>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </div>
</div>

<script>
// Security Question Dropdown Filtering
(function(){
  var selects = document.querySelectorAll('.security-question-select');
  var securitySection = document.querySelector('.security-questions-section');
  var verificationMessage = document.getElementById('security-verification-message');
  
  function updateDropdowns() {
    // Get all selected values
    var selectedValues = [];
    selects.forEach(function(select) {
      if (select.value) {
        selectedValues.push(select.value);
      }
    });
    
    // For each dropdown, disable/enable options based on selections
    selects.forEach(function(select, index) {
      var currentValue = select.value;
      
      var allOptions = select.querySelectorAll('option');
      allOptions.forEach(function(option) {
        // Don't disable the blank option or the currently selected option
        if (option.value === '' || option.value === currentValue) {
          option.disabled = false;
        } else if (selectedValues.includes(option.value)) {
          // Disable if this value is selected in another dropdown
          option.disabled = true;
        } else {
          option.disabled = false;
        }
      });
    });
  }
  
  // Update on change
  selects.forEach(function(select) {
    select.addEventListener('change', updateDropdowns);
  });
  
  // Initial update
  updateDropdowns();
})();
</script>

<script src="js/change_password.js"></script>
<script src="js/common.js"></script>

<?php require 'php/site_footer.php'; ?>
<?php require_once 'php/footer.php'; ?>
