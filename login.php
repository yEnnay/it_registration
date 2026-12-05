<?php
// Prevent caching
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

require_once 'php/header.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$errors = [];
if (($_GET['blocked'] ?? '') === '1' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $errors[] = 'This account has been blocked. Please contact an administrator.';
}
$showForgotPassword = false;
$attempts = 0;

// Redirect to index if already logged in
if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

// ✅ Check if currently locked
$lockoutTime = 0;
if (isset($_SESSION['lockout_start'])) {
    $elapsed = time() - $_SESSION['lockout_start'];
    // Use duration stored in session (set when the lockout was created) if present
    $sessionDuration = isset($_SESSION['lockout_duration']) ? (int)$_SESSION['lockout_duration'] : LOCKOUT_DURATION;
    $lockoutTime = $sessionDuration - $elapsed;

    // Reconcile session duration with DB-based expected duration if we have the
    // username that triggered the lock stored in session. Only UPGRADE the
    // duration (e.g., from 15s -> 30s -> 60s). Never downgrade an existing
    // lock duration on refresh.
    if (isset($_SESSION['lock_username']) && !empty($_SESSION['lock_username'])) {
        try {
            $chkStmt = $pdo->prepare("\n                SELECT COUNT(*) AS attempts\n                FROM login_attempts\n                WHERE username = ? AND ip_address = ? AND success = 0\n                AND attempt_time > DATE_SUB(NOW(), INTERVAL 1 HOUR)\n            ");
            $chkStmt->execute([$_SESSION['lock_username'], $_SERVER['REMOTE_ADDR']]);
            $chkRes = $chkStmt->fetch(PDO::FETCH_ASSOC);
            $dbAttempts = isset($chkRes['attempts']) ? (int)$chkRes['attempts'] : 0;

            // decide expected duration based on DB attempts
            if ($dbAttempts >= 9 && defined('LOCKOUT_DURATION_LONGER')) {
                $expectedDuration = LOCKOUT_DURATION_LONGER;
            } elseif ($dbAttempts >= 6 && defined('LOCKOUT_DURATION_LONG')) {
                $expectedDuration = LOCKOUT_DURATION_LONG;
            } else {
                $expectedDuration = LOCKOUT_DURATION;
            }

            if ($expectedDuration > $sessionDuration) {
                // upgrade session duration and recompute remaining time
                $_SESSION['lockout_duration'] = $expectedDuration;
                $sessionDuration = $expectedDuration;
                $lockoutTime = $sessionDuration - $elapsed;
            }
        } catch (Exception $e) {
            // ignore DB errors here; fall back to session value
        }
    }

    // If lockout expired, clear stored session lockout values and mark expiry
    // so we can reset attempt counters on the next POST for the username.
    if ($lockoutTime <= 0) {
        unset($_SESSION['lockout_start']);
        unset($_SESSION['lockout_duration']);
        unset($_SESSION['lock_username']);
        $_SESSION['lockout_expired'] = true;
        $lockoutTime = 0;
    }
}

// Optional debug hook to clear attempts for testing: login.php?debug=1&user=<username>&clear_attempts=1
if (isset($_GET['debug']) && $_GET['debug'] == '1' && isset($_GET['clear_attempts']) && $_GET['clear_attempts'] == '1') {
    $dbgUserToClear = $_GET['user'] ?? null;
    if (!empty($dbgUserToClear)) {
        try {
            $clr = $pdo->prepare("DELETE FROM login_attempts WHERE username = ? AND ip_address = ?");
            $clr->execute([$dbgUserToClear, $_SERVER['REMOTE_ADDR']]);
        } catch (Exception $e) {
            // ignore errors in debug clear
        }
    }
}

// Optional debug hook to clear ALL attempts for user (all IPs): login.php?debug=1&user=<username>&clear_all_attempts=1
if (isset($_GET['debug']) && $_GET['debug'] == '1' && isset($_GET['clear_all_attempts']) && $_GET['clear_all_attempts'] == '1') {
    $dbgUserToClearAll = $_GET['user'] ?? null;
    if (!empty($dbgUserToClearAll)) {
        try {
            $clrAll = $pdo->prepare("DELETE FROM login_attempts WHERE username = ?");
            $clrAll->execute([$dbgUserToClearAll]);
        } catch (Exception $e) {
            // ignore errors in debug clear
        }
    }
}

// Optional debug hook to clear session lock variables: login.php?debug=1&clear_session=1
if (isset($_GET['debug']) && $_GET['debug'] == '1' && isset($_GET['clear_session']) && $_GET['clear_session'] == '1') {
    unset($_SESSION['lockout_start']);
    unset($_SESSION['lockout_duration']);
    unset($_SESSION['lock_username']);
    unset($_SESSION['lockout_expired']);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $ip_address = $_SERVER['REMOTE_ADDR'];

    // NOTE: We persist failed-attempt counts across lockouts so escalation
    // (3 -> 15s, 6 -> 30s, 9 -> 60s) continues even after refreshes. Previously
    // this block cleared recent attempts after a lockout expired; we removed
    // that behavior to make attempts persist as requested.

    // Keep past failed attempts by default so counts persist across lockouts
    // (this ensures attempt 4 is a normal wrong-password, attempt 5 shows forgot,
    // and attempt 6 escalates to the longer lockout) unless a lock just expired.

    if (empty($username) || empty($password)) {
        logLoginAttempt($pdo, $username, $ip_address, false);
        $errors[] = "Username and password are required";
    } elseif (!preg_match('/^[^\s]{4,20}$/', $username)) {
        // Allow special characters: enforce length and disallow spaces
        logLoginAttempt($pdo, $username, $ip_address, false);
        $errors[] = "Username must be 4-20 characters (no spaces)";
    } else {
        // Count failed attempts in the last hour
        $stmt = $pdo->prepare("
            SELECT COUNT(*) AS attempts
            FROM login_attempts
            WHERE username = ? AND ip_address = ? AND success = 0
            AND attempt_time > DATE_SUB(NOW(), INTERVAL 1 HOUR)
        ");
        $stmt->execute([$username, $ip_address]);
        $attempts = $stmt->fetch(PDO::FETCH_ASSOC)['attempts'];

        // 🚫 Stop login if currently locked
        if ($lockoutTime > 0) {
            logLoginAttempt($pdo, $username, $ip_address, false);
            $errors[] = "Account temporarily locked. Please try again in {$lockoutTime} seconds.";
        } else {
            // Fetch user record
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
            $stmt->execute([$username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            $success = $user && password_verify($password, $user['password']);
            logLoginAttempt($pdo, $username, $ip_address, $success);

            if ($success) {
                $activeSuperAdminAlreadyLoggedIn = false;
                if (($user['role'] ?? 'user') === 'super_admin') {
                    $pdo->exec("UPDATE login_logs SET logout_at = NOW() WHERE logout_at IS NULL AND login_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)");
                    $activeSuperAdminStmt = $pdo->prepare("SELECT l.id
                        FROM login_logs l
                        INNER JOIN users u ON u.id = l.user_id
                        WHERE u.role = 'super_admin' AND l.logout_at IS NULL AND l.user_id <> ?
                        LIMIT 1");
                    $activeSuperAdminStmt->execute([(int) $user['id']]);
                    $activeSuperAdminAlreadyLoggedIn = (bool) $activeSuperAdminStmt->fetchColumn();
                }

                $pendingAdminSetup = in_array($user['role'] ?? 'user', ['admin', 'super_admin'], true)
                    && ($user['account_status'] ?? 'pending') === 'pending'
                    && !(bool) ($user['setup_completed'] ?? true);

                // Account status comes first: a blocked / rejected / pending account gets its own message.
                if (($user['account_status'] ?? 'pending') !== 'approved' && !$pendingAdminSetup) {
                    $errors[] = ($user['account_status'] ?? 'pending') === 'blocked'
                        ? 'This account has been blocked. Please contact an administrator.'
                        : (($user['account_status'] ?? 'pending') === 'rejected'
                            ? 'This registration was rejected. Please contact an administrator.'
                            : 'This account is waiting for administrator approval.');
                } elseif ($activeSuperAdminAlreadyLoggedIn) {
                    $errors[] = 'Another super administrator is currently active. Please wait that account logs out.';
                } else {
                    $superAdminAlreadyLoggedIn = false;
                    if (($user['role'] ?? 'user') === 'super_admin') {
                        // Browser crashes can leave an active log without a logout timestamp.
                        $pdo->exec("UPDATE login_logs SET logout_at = NOW() WHERE logout_at IS NULL AND login_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)");
                        $activeSuperAdminStmt = $pdo->query("SELECT l.id
                            FROM login_logs l
                            INNER JOIN users u ON u.id = l.user_id
                            WHERE u.role = 'super_admin' AND l.logout_at IS NULL AND l.user_id <> " . (int) $user['id'] . "
                            LIMIT 1");
                        $superAdminAlreadyLoggedIn = (bool) $activeSuperAdminStmt->fetchColumn();
                    }

                    if ($superAdminAlreadyLoggedIn) {
                        $errors[] = 'Only one super administrator can log in at a time.';
                    } else {
                    unset($_SESSION['lockout_start']);
                    unset($_SESSION['lockout_duration']);
                    unset($_SESSION['lock_username']);
                    unset($_SESSION['last_failed_username'], $_SESSION['last_failed_attempt']);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['role'] = $user['role'] ?? 'user';
                    $_SESSION['login_log_id'] = createLoginLog($pdo, $user['id'], $ip_address);
                    header('Cache-Control: no-cache, no-store, must-revalidate');
                    header('Pragma: no-cache');
                    header('Expires: 0');
                    $nextPage = in_array($user['role'] ?? 'user', ['admin', 'super_admin'], true)
                        && !(bool) ($user['setup_completed'] ?? true)
                        ? 'complete_account_setup.php'
                        : 'index.php';
                    header('Location: ' . $nextPage);
                    exit;
                    }
                }
            } else {
                // ❌ Failed login
                // Recount failed attempts after logging failure
                $stmt = $pdo->prepare("
                    SELECT COUNT(*) AS attempts
                    FROM login_attempts
                    WHERE username = ? AND ip_address = ? AND success = 0
                    AND attempt_time > DATE_SUB(NOW(), INTERVAL 1 HOUR)
                ");
                $stmt->execute([$username, $ip_address]);
                $attempts = $stmt->fetch(PDO::FETCH_ASSOC)['attempts'];
                $_SESSION['last_failed_username'] = $username;
                $_SESSION['last_failed_attempt'] = (int) $attempts;
                $errors[] = "Invalid username or password. Failed attempt #{$attempts}.";

                // Show forgot password on attempts 2,5,8,... (i.e. when attempts % 3 == 2)
                if ($attempts >= 2 && ($attempts % 3) === 2) {
                    $showForgotPassword = true;
                } else {
                    $showForgotPassword = false;
                }

                // 🚫 Lock account on the 3rd, 6th, 9th, ... failed attempts
                if ($attempts >= 3 && ($attempts % 3) === 0 && !isset($_SESSION['lockout_start'])) {
                    $_SESSION['lockout_start'] = time();
                    // remember which username triggered the lock so refreshes can
                    // reconcile the correct escalation duration
                    $_SESSION['lock_username'] = $username;
                    // choose duration depending on thresholds: 9+ -> LONGER, 6+ -> LONG, else SHORT
                    if ($attempts >= 9 && defined('LOCKOUT_DURATION_LONGER')) {
                        $duration = LOCKOUT_DURATION_LONGER;
                    } elseif ($attempts >= 6 && defined('LOCKOUT_DURATION_LONG')) {
                        $duration = LOCKOUT_DURATION_LONG;
                    } else {
                        $duration = LOCKOUT_DURATION;
                    }
                    $_SESSION['lockout_duration'] = $duration;
                    $lockoutTime = $duration;
                    $errors[] = "Account temporarily locked for " . $duration . " seconds.";
                }
            }
        }
    }
}
?>

<?php
// Debugging helper: enable by visiting login.php?debug=1 (optionally &user=<username>)
$debugEnabled = isset($_GET['debug']) && $_GET['debug'] == '1';
$debugUser = $_POST['username'] ?? $_GET['user'] ?? null;
$debugAttempts = null;
if ($debugEnabled && !empty($debugUser)) {
    try {
        $dbgStmt = $pdo->prepare("\n+            SELECT COUNT(*) AS attempts\n+            FROM login_attempts\n+            WHERE username = ? AND ip_address = ? AND success = 0\n+            AND attempt_time > DATE_SUB(NOW(), INTERVAL 1 HOUR)\n+        ");
        $dbgStmt->execute([$debugUser, $_SERVER['REMOTE_ADDR']]);
        $debugAttempts = $dbgStmt->fetch(PDO::FETCH_ASSOC)['attempts'];
    } catch (Exception $e) {
        $debugAttempts = 'error';
    }
}

$debugSession = [
    'lockout_start' => $_SESSION['lockout_start'] ?? null,
    'lockout_duration' => $_SESSION['lockout_duration'] ?? null,
    'lockoutTime' => $lockoutTime ?? 0,
];
?>

<?php require 'php/site_header.php'; ?>

<div class="container">
    <div class="form-container">
        <a href="index.php" class="form-close-btn" aria-label="Close" title="Close">&times;</a>
        <h2>Sign In</h2>

        <?php if (!empty($errors)): ?>
            <div class="error-messages">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <?php // Removed top lockout message per request - countdown displayed on the button ?>

        <form method="POST" action="" id="loginForm">
            <div class="form-group">
                <label for="username">USERNAME <span class="required">*</span></label>
                <div class="input-with-icon">
                    <input type="text" id="username" name="username"
                        value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" required>
                </div>
            </div>

            <div class="form-group">
                <label for="password">PASSWORD <span class="required">*</span></label>
                <div class="input-with-icon password-field">
                    <input type="password" id="password" name="password" required>
                    <button type="button" class="password-toggle" data-target="password" aria-label="Show password" title="Show password">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                    </button>
                </div>
            </div>

            <button type="submit" id="loginBtn" class="btn-submit"
                <?php echo $lockoutTime > 0 ? 'disabled' : ''; ?>>
                <?php echo $lockoutTime > 0 ? "Sign In (Locked {$lockoutTime}s)" : "Sign In"; ?>
            </button>
            <div class="register-hint">
                <p>
                    Don't Have an Account?
                    <?php if ($lockoutTime > 0): ?>
                      <a id="registerLink"
                         aria-disabled="true"
                         tabindex="-1"
                         style="pointer-events: none; opacity: 0.5; cursor: not-allowed;"
                         onclick="return false;">
                         Register here.
                      </a>
                    <?php else: ?>
                      <a id="registerLink" href="register.php">Register here.</a>
                    <?php endif; ?>
                </p>
            </div>
        </form>

        <?php if ($lockoutTime > 0): ?>
            <div class="lockout-reset">
                <p>Too many failed attempts. Forgot your password?</p>
                <a class="btn-reset-password" href="forgot_password.php?reset=1">Reset Password</a>
            </div>
        <?php elseif ($showForgotPassword): ?>
            <div class="forgot-password-link">
                <p>Password Forgot? <a href="forgot_password.php?reset=1">Reset Here</a></p>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const loginForm = document.getElementById('loginForm');
    const usernameInput = document.getElementById('username');
    const passwordInput = document.getElementById('password');

    // Function to show validation message
    function showValidationMessage(input, message) {
        // Remove any existing error message
        const existingError = input.parentNode.querySelector('.validation-error');
        if (existingError) {
            existingError.remove();
        }

        if (message) {
            const errorElement = document.createElement('div');
            errorElement.className = 'validation-error';
            errorElement.style.color = '#dc3545';
            errorElement.style.fontSize = '0.875rem';
            errorElement.style.marginTop = '0.25rem';
            errorElement.textContent = message;
            
            // Insert after the input
            input.parentNode.insertBefore(errorElement, input.nextSibling);
        }
    }

    // Add input event listeners to clear validation on type
    usernameInput.addEventListener('input', function() {
        showValidationMessage(this, '');
    });

    passwordInput.addEventListener('input', function() {
        showValidationMessage(this, '');
    });

    // Form submit handler
    loginForm.addEventListener('submit', function(event) {
        let isValid = true;

        // Check username
        if (!usernameInput.value.trim()) {
            showValidationMessage(usernameInput, 'Please enter your username');
            isValid = false;
        }

        // Check password
        if (!passwordInput.value) {
            showValidationMessage(passwordInput, 'Please enter your password');
            isValid = false;
        }

        if (!isValid) {
            event.preventDefault();
        }
    });

    // Also validate on blur (when user leaves the field)
    usernameInput.addEventListener('blur', function() {
        if (!this.value.trim()) {
            showValidationMessage(this, 'Please enter your username');
        }
    });

    passwordInput.addEventListener('blur', function() {
        if (!this.value) {
            showValidationMessage(this, 'Please enter your password');
        }
    });
});
</script>

<style>
/* Add some styling for the validation messages */
.validation-error {
    color: #dc3545;
    font-size: 0.875rem;
    margin-top: 0.25rem;
}

/* Style the required field indicator */
.required {
    color: #c05621;
}

/* Add red border only to invalid fields that user submitted with error */
input.error {
    border-color: #dc3545;
}
</style>

<?php if ($debugEnabled): ?>
<div style="margin:16px auto; max-width:520px; padding:12px; border:1px solid #ccc; font-family:monospace; background:#f9f9f9">
    <div><strong>DEBUG:</strong></div>
    <div>user: <code><?php echo htmlspecialchars($debugUser ?? ''); ?></code></div>
    <div>attempts(last hour): <code><?php echo htmlspecialchars((string)$debugAttempts); ?></code></div>
    <div>session.lockout_start: <code><?php echo isset($_SESSION['lockout_start']) ? (int)$_SESSION['lockout_start'] : 'null'; ?></code></div>
    <div>session.lockout_duration: <code><?php echo isset($_SESSION['lockout_duration']) ? (int)$_SESSION['lockout_duration'] : 'null'; ?></code></div>
    <div>computed lockoutTime: <code><?php echo (int)($lockoutTime ?? 0); ?></code></div>
    <?php if (!empty($debugUser)): ?>
        <div style="margin-top:8px">
            <a href="?debug=1&amp;user=<?php echo urlencode($debugUser); ?>&amp;clear_attempts=1">Clear attempts (this IP)</a>
            &nbsp;|&nbsp;
            <a href="?debug=1&amp;user=<?php echo urlencode($debugUser); ?>&amp;clear_session=1">Clear session lock</a>
            &nbsp;|&nbsp;
            <a href="?debug=1&amp;user=<?php echo urlencode($debugUser); ?>&amp;clear_all_attempts=1">Clear ALL attempts (all IPs)</a>
        </div>
    <?php endif; ?>
    <div style="margin-top:4px; color:#666">IP: <code><?php echo htmlspecialchars($_SERVER['REMOTE_ADDR']); ?></code></div>
</div>
<?php endif; ?>

<script>
<?php if ($lockoutTime > 0): ?>
let timeLeft = <?php echo $lockoutTime; ?>;
const loginBtn = document.getElementById('loginBtn');
const registerLink = document.getElementById('registerLink');
const navRegister = document.getElementById('navRegister');

function setRegisterDisabled(disabled) {
    if (!registerLink) return;
    if (disabled) {
        registerLink.setAttribute('aria-disabled', 'true');
        registerLink.style.pointerEvents = 'none';
        registerLink.style.opacity = '0.5';
        registerLink.setAttribute('tabindex', '-1');
        registerLink.style.cursor = 'not-allowed';
        registerLink.onclick = function(){ return false; };
    } else {
        registerLink.removeAttribute('aria-disabled');
        registerLink.style.pointerEvents = '';
        registerLink.style.opacity = '';
        registerLink.removeAttribute('tabindex');
        registerLink.style.cursor = '';
        registerLink.onclick = null;
        if (!registerLink.getAttribute('href')) {
            registerLink.setAttribute('href', 'register.php');
        }
    }
}

function updateTimer() {
    if (timeLeft <= 0) {
        loginBtn.disabled = false;
        loginBtn.textContent = 'Sign In';
        setRegisterDisabled(false);
        // Immediately restore header Register link without refresh
        if (navRegister) {
            try {
                navRegister.setAttribute('href', 'register.php');
                navRegister.removeAttribute('aria-disabled');
                navRegister.removeAttribute('tabindex');
                navRegister.style.pointerEvents = '';
                navRegister.style.opacity = '';
                navRegister.style.cursor = '';
                navRegister.onclick = null;
            } catch (e) {}
        }
        // Allow normal back navigation again when lockout ends
        if (typeof window.__lockoutBackHandler === 'function') {
            window.removeEventListener('popstate', window.__lockoutBackHandler);
            window.__lockoutBackHandler = null;
        }
        return;
    }

    // Update button text to show remaining locked seconds
    loginBtn.textContent = `Sign In (Locked ${timeLeft}s)`;
    // Ensure disabled states while counting down
    loginBtn.disabled = true;
    setRegisterDisabled(true);
    if (navRegister) {
        try {
            navRegister.removeAttribute('href');
            navRegister.setAttribute('aria-disabled', 'true');
            navRegister.setAttribute('tabindex', '-1');
            navRegister.style.pointerEvents = 'none';
            navRegister.style.opacity = '0.5';
            navRegister.style.cursor = 'not-allowed';
            navRegister.onclick = function(){ return false; };
        } catch (e) {}
    }
    timeLeft--;
    setTimeout(updateTimer, 1000);
}
// Initialize disabled state immediately
loginBtn.disabled = true;
setRegisterDisabled(true);
if (navRegister) {
    try {
        navRegister.removeAttribute('href');
        navRegister.setAttribute('aria-disabled', 'true');
        navRegister.setAttribute('tabindex', '-1');
        navRegister.style.pointerEvents = 'none';
        navRegister.style.opacity = '0.5';
        navRegister.style.cursor = 'not-allowed';
        navRegister.onclick = function(){ return false; };
    } catch (e) {}
}
updateTimer();

// Prevent browser back navigation while locked
try {
  history.pushState(null, document.title, location.href);
  window.__lockoutBackHandler = function (e) {
    history.pushState(null, document.title, location.href);
  };
  window.addEventListener('popstate', window.__lockoutBackHandler);
} catch (e) {}
<?php endif; ?>
</script>

<script src="js/login.js"></script>
<script src="js/common.js"></script>

<?php require 'php/site_footer.php'; ?>
<?php require_once 'php/footer.php'; ?>