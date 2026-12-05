<?php
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

require_once 'php/header.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['reset']) && $_GET['reset'] === '1') {
  unset($_SESSION['otp_user_id'], $_SESSION['otp_id_number'], $_SESSION['otp_account'], $_SESSION['reset_user_id']);
}

$errors = [];
$success = '';
$showOtp = isset($_SESSION['otp_user_id']);
$user_id = $_SESSION['otp_user_id'] ?? null;
$field_errors = [];
$maskedIdNumber = '';
$accountName = '';
$maskedUsername = '';
$maskedEmail = '';

function maskUsername($username) {
  $parts = explode('.', trim($username));
  $maskedParts = [];

  foreach ($parts as $part) {
    $length = strlen($part);
    $maskedParts[] = $length > 2
      ? $part[0] . str_repeat('*', $length - 2) . $part[$length - 1]
      : $part;
  }

  return implode('.', $maskedParts);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (($_POST['step'] ?? '') === '1') {
        $id_number = trim($_POST['id_number'] ?? '');
        $stmt = $pdo->prepare('SELECT id, username, first_name, last_name, id_number, email FROM users WHERE id_number = ? AND account_status = "approved"');
        $stmt->execute([$id_number]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        // A blocked account cannot reset its password: tell the user why.
        $statusStmt = $pdo->prepare('SELECT account_status FROM users WHERE id_number = ? LIMIT 1');
        $statusStmt->execute([$id_number]);
        $idStatus = $statusStmt->fetchColumn();
        if ($idStatus === 'blocked') {
          $errors[] = 'This account has been blocked. Please contact an administrator.';
        } elseif (!$user || !preg_match('/^\d{4}-\d{4}$/', $id_number)) {
          $errors[] = 'Registered ID number not found.';
        } else {
            $otp = (string) random_int(100000, 999999);
            $stmt = $pdo->prepare('INSERT INTO account_otps (user_id, otp_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))');
            $stmt->execute([$user['id'], password_hash($otp, PASSWORD_DEFAULT)]);
            $_SESSION['otp_user_id'] = (int) $user['id'];
            $_SESSION['otp_id_number'] = $user['id_number'];
            $_SESSION['otp_account'] = [
              'username' => $user['username'],
              'first_name' => $user['first_name'],
              'last_name' => $user['last_name'],
              'email' => $user['email'],
            ];
            $user_id = (int) $user['id'];
            $showOtp = true;
            $success = 'A one-time PIN was sent to your registered email.';
            $mailFrom = ini_get('sendmail_from') ?: $user['email'];
            $mailHeaders = "From: {$mailFrom}\r\nReply-To: {$mailFrom}\r\nContent-Type: text/plain; charset=UTF-8\r\n";
            if (!@mail($user['email'], 'BookSellers password reset OTP', "Your OTP is: $otp\nIt expires in 10 minutes.", $mailHeaders)) {
                $errors[] = 'The OTP email could not be sent. Please try "Request new OTP" or contact an administrator.';
            }
        }
    } elseif (($_POST['step'] ?? '') === '3' && $user_id) {
      $stmt = $pdo->prepare('SELECT first_name, last_name, email, id_number FROM users WHERE id = ? AND account_status = "approved"');
      $stmt->execute([$user_id]);
      $user = $stmt->fetch(PDO::FETCH_ASSOC);
      if ($user) {
        $otp = (string) random_int(100000, 999999);
        $stmt = $pdo->prepare('INSERT INTO account_otps (user_id, otp_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))');
        $stmt->execute([$user_id, password_hash($otp, PASSWORD_DEFAULT)]);
        $_SESSION['otp_id_number'] = $user['id_number'];
        $mailFrom = ini_get('sendmail_from') ?: $user['email'];
        $mailHeaders = "From: {$mailFrom}\r\nReply-To: {$mailFrom}\r\nContent-Type: text/plain; charset=UTF-8\r\n";
        @mail($user['email'], 'BookSellers password reset OTP', "Your OTP is: $otp\nIt expires in 10 minutes.", $mailHeaders);
        $success = 'A new one-time PIN was sent to your registered email.';
      } else {
        $errors[] = 'Unable to send a new OTP.';
      }
    } elseif (($_POST['step'] ?? '') === '2' && $user_id) {
        $otp = trim($_POST['otp'] ?? '');
        $stmt = $pdo->prepare('SELECT id, otp_hash FROM account_otps WHERE user_id = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1');
        $stmt->execute([$user_id]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$record || !preg_match('/^\d{6}$/', $otp) || !password_verify($otp, $record['otp_hash'])) {
            $errors[] = 'Invalid or expired OTP.';
        } else {
            $pdo->prepare('UPDATE account_otps SET used_at = NOW() WHERE id = ?')->execute([$record['id']]);
            $_SESSION['reset_user_id'] = $user_id;
            unset($_SESSION['otp_user_id']);
            unset($_SESSION['otp_account']);
            $maskedIdNumber = '';
            unset($_SESSION['otp_id_number']);
            header('Location: change_password.php');
            exit;
        }
    }
}

if ($showOtp && $user_id) {
  $parts = explode('-', $_SESSION['otp_id_number'], 2);
  $maskedIdNumber = substr($parts[0], 0, 2) . '**-' . substr($parts[1] ?? '', -2);
      $account = $_SESSION['otp_account'] ?? [];
      if (empty($account)) {
        $userStmt = $pdo->prepare('SELECT username, first_name, last_name, email FROM users WHERE id = ?');
        $userStmt->execute([$user_id]);
        $account = $userStmt->fetch(PDO::FETCH_ASSOC) ?: [];
      }
    $accountName = trim(($account['first_name'] ?? '') . ' ' . ($account['last_name'] ?? ''));
    $maskedUsername = maskUsername((string) ($account['username'] ?? ''));
    $emailParts = explode('@', (string) ($account['email'] ?? ''), 2);
    if (count($emailParts) === 2) {
        $maskedEmail = substr($emailParts[0], 0, 2) . str_repeat('*', max(3, strlen($emailParts[0]) - 2)) . '@' . $emailParts[1];
    }
}
?>

<?php require 'php/site_header.php'; ?>

<div class="container reset-flow">
  <div class="form-container">
        <a href="login.php" class="forgot-close-link" aria-label="Close and return to login" title="Close and return to login">&times;</a>
        <h2>Forgot Password</h2>
        
        <?php if (!empty($errors)): ?>
            <div class="error-messages">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        
        <?php if ($success && !$showOtp): ?>
            <div class="success-message">
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>
        
        <?php if (!$showOtp): ?>
            <!-- Step 1: Enter registered ID number -->
            <form method="POST" action="" id="forgotPasswordForm" class="id-reset-form">
                <input type="hidden" name="step" value="1">
                
                <div class="form-group">
                <label for="id_number">ID Number <span class="required">*</span></label>
                <div class="input-with-icon password-field">
                    <input type="password" id="id_number" name="id_number" inputmode="numeric" maxlength="9" placeholder="XXXX-XXXX" autocomplete="off" required>
                    <button type="button" class="password-toggle" data-target="id_number" aria-label="Show ID number" title="Show ID number">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                    </button>
                </div>
                </div>
                
                <div class="id-reset-actions"><a class="id-back-link" href="login.php">Back to Login</a><button type="submit" class="btn-submit">Continue</button></div>
            </form>
        <?php else: ?>
            <!-- Step 2: Enter one-time PIN -->
            <form method="POST" action="" id="forgotPasswordForm">
                <input type="hidden" name="step" value="2">
                <input type="hidden" name="user_id" value="<?php echo $user_id; ?>">
              <div class="verification-summary"><strong>Verification</strong><span>Account: <?php echo htmlspecialchars($accountName); ?></span><span>Username: <?php echo htmlspecialchars($maskedUsername); ?></span><span>ID Number: <?php echo htmlspecialchars($maskedIdNumber); ?></span><span>Email: <?php echo htmlspecialchars($maskedEmail); ?></span></div>
              <p class="otp-instructions">Enter the 6-digit OTP sent to your registered email.<br>OTP is valid for 10 minutes.</p>
              <div class="form-group otp-field-group"><label for="otp">One-Time Password (OTP) <span class="required">*</span></label><input type="text" id="otp" name="otp" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="0 0 0 0 0 0" autocomplete="one-time-code" required></div>
              <div class="otp-actions"><a class="otp-back-link" href="login.php">Back to Login</a><button type="submit" class="btn-submit">Verify OTP</button></div>
            </form>
            <div class="resend-otp"><span>Didn't receive the OTP?</span><form method="POST"><input type="hidden" name="step" value="3"><button type="submit">Request new OTP</button></form></div>
        <?php endif; ?>
        
    </div>
</div>

<script>
// Auto-format ID Number as ####-#### while typing
(function(){
  var idInput = document.getElementById('id_number');
  if (!idInput) return;
  idInput.addEventListener('input', function(e){
    var digits = (idInput.value || '').replace(/[^0-9]/g, '').slice(0, 8);
    if (digits.length > 4) {
      idInput.value = digits.slice(0,4) + '-' + digits.slice(4);
    } else {
      idInput.value = digits;
    }
  });
})();

// Live validation for matching answers (case-insensitive, trims whitespace)
(function(){
  var answerEl = document.getElementById('answer');
  var confirmEl = document.getElementById('confirm_answer');
  var errorEl = document.getElementById('confirm-error-inline');
  if (!answerEl || !confirmEl || !errorEl) return;

  function updateMatchState(){
    var a = (answerEl.value || '').trim().toLowerCase();
    var b = (confirmEl.value || '').trim().toLowerCase();
    if (confirmEl.value.length === 0) {
      errorEl.style.display = 'none';
      return;
    }
    if (a !== b) {
      errorEl.style.display = 'block';
    } else {
      errorEl.style.display = 'none';
    }
  }

  answerEl.addEventListener('input', updateMatchState);
  confirmEl.addEventListener('input', updateMatchState);
})();
</script>

<script src="js/forgot_password.js"></script>
<script src="js/common.js"></script>
<script>
// Sending the OTP email takes a few seconds: show that the request is working
// (and stop double clicks) once the form has passed its checks.
document.addEventListener('submit', function (event) {
  if (event.defaultPrevented) return;
  var form = event.target;
  var button = form.querySelector('button[type="submit"], button:not([type])');
  if (!button || button.disabled) return;
  var step = (form.querySelector('input[name="step"]') || {}).value;
  var text = step === '1' ? 'Sending OTP…' : (step === '3' ? 'Sending new OTP…' : 'Verifying…');
  setTimeout(function () {
    button.disabled = true;
    button.classList.add('is-loading');
    button.innerHTML = '<span class="btn-spinner" aria-hidden="true"></span>' + text;
    document.querySelectorAll('.id-back-link, .otp-back-link').forEach(function (link) { link.classList.add('is-disabled'); });
  }, 0);
});
</script>
<style>
.reset-flow button.is-loading { display: inline-flex; align-items: center; justify-content: center; gap: 8px; opacity: .85; cursor: progress; }
.btn-spinner { width: 14px; height: 14px; border: 2px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: btnSpin .7s linear infinite; }
@keyframes btnSpin { to { transform: rotate(360deg); } }
.reset-flow a.is-disabled { pointer-events: none; opacity: .5; }
</style>

<?php require 'php/site_footer.php'; ?>
<?php require_once 'php/footer.php'; ?>
