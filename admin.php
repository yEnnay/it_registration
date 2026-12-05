<?php
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

require_once 'php/config.php';
$currentUser = getCurrentUser($pdo);

if (isLoggedIn() && hasRole($currentUser, ['admin', 'super_admin'])
    && !(bool) ($currentUser['setup_completed'] ?? true)) {
    header('Location: complete_account_setup.php');
    exit;
}

if (!isLoggedIn() || !hasRole($currentUser, ['super_admin', 'admin'])) {
    header('Location: login.php');
    exit;
}

require_once 'php/header.php';

$isSuperAdmin = hasRole($currentUser, ['super_admin']);
// Extra privileges ticked for this administrator in Role & Privileges (super admins always have them).
$canCreateAccounts = accountHasPrivilege($currentUser, PRIVILEGE_CREATE_ACCOUNTS);
$canDeleteDirectly = accountHasPrivilege($currentUser, PRIVILEGE_DELETE_DIRECTLY);
$canBlockAllRoles = accountHasPrivilege($currentUser, PRIVILEGE_BLOCK_ALL_ROLES);
$showAdministratorSection = $isSuperAdmin || $canCreateAccounts || $canBlockAllRoles;
$message = '';
$deleteRequestMessage = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $targetId = (int) ($_POST['user_id'] ?? 0);
    try {
        $securityKey = $_POST['security_key'] ?? '';
        if ($securityKey === '' || !password_verify($securityKey, $currentUser['password'] ?? '')) {
            throw new RuntimeException('Enter your security key/password to continue this action.');
        }

        // Snapshot of the affected account for the activity log (taken before it changes or is deleted).
        $activityTargetId = $targetId;
        if ($action === 'review_delete') {
            $reqStmt = $pdo->prepare('SELECT user_id FROM delete_requests WHERE id = ?');
            $reqStmt->execute([(int) ($_POST['request_id'] ?? 0)]);
            $activityTargetId = (int) $reqStmt->fetchColumn();
        }
        $activityTarget = null;
        if ($activityTargetId > 0) {
            $targetStmt = $pdo->prepare('SELECT id_number, first_name, last_name, username, role FROM users WHERE id = ?');
            $targetStmt->execute([$activityTargetId]);
            $activityTarget = $targetStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        // Only 2 super administrator accounts are allowed; adding a 3rd is refused with an error.
        // A blocked super administrator does not count, so a new one can be added in its place.
        $maxSuperAdmins = 2;
        $assertSuperAdminSlot = static function (int $exceptId = 0) use ($pdo, $maxSuperAdmins): void {
            $countStmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role = "super_admin" AND account_status <> "blocked" AND id <> ?');
            $countStmt->execute([$exceptId]);
            if ((int) $countStmt->fetchColumn() >= $maxSuperAdmins) {
                throw new RuntimeException("Cannot add another super administrator. Only {$maxSuperAdmins} super administrator accounts are allowed.");
            }
        };

        if ($action === 'create' && $canCreateAccounts) {
            // An administrator with the "Create accounts" privilege can only create Administrator accounts.
            $role = $isSuperAdmin && in_array($_POST['role'] ?? '', ['super_admin', 'admin'], true) ? $_POST['role'] : 'admin';
            if ($role === 'super_admin') {
                $assertSuperAdminSlot();
            }
            $accountStatus = 'pending';
            $idNumber = generateIdNumber($pdo); // auto-increment: YEAR-#### (e.g. 2026-0001)
            $newUsername = trim($_POST['username'] ?? '');
            if (preg_match('/\A[A-Za-z]+\.[A-Za-z]+\z/', $newUsername) !== 1) {
                throw new RuntimeException('Username must use firstname.lastname format with letters only; numbers are not allowed.');
            }
            $newEmail = trim($_POST['email'] ?? '');
            $letters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
            $digits = '0123456789';
            $passwordCharacters = [
                $letters[random_int(0, strlen($letters) - 1)],
                $digits[random_int(0, strlen($digits) - 1)]
            ];
            $passwordAlphabet = $letters . $digits;
            for ($i = 2; $i < 11; $i++) {
                $passwordCharacters[] = $passwordAlphabet[random_int(0, strlen($passwordAlphabet) - 1)];
            }
            for ($i = count($passwordCharacters) - 1; $i > 0; $i--) {
                $swapIndex = random_int(0, $i);
                [$passwordCharacters[$i], $passwordCharacters[$swapIndex]] = [$passwordCharacters[$swapIndex], $passwordCharacters[$i]];
            }
            $newPassword = implode('', $passwordCharacters);
            if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Enter a valid email address for the new account.');
            }
            $duplicateStmt = $pdo->prepare('SELECT id_number, username, email FROM users WHERE id_number = ? OR username = ? OR email = ? LIMIT 1');
            $duplicateStmt->execute([$idNumber, $newUsername, $newEmail]);
            $duplicateAccount = $duplicateStmt->fetch(PDO::FETCH_ASSOC);
            if ($duplicateAccount) {
                if ($duplicateAccount['id_number'] === $idNumber) {
                    throw new RuntimeException('Employee ID already exists. Please use a different Employee ID.');
                }
                if (strcasecmp($duplicateAccount['email'], $newEmail) === 0) {
                    throw new RuntimeException('Email address is already in use. Please use a different email.');
                }
                throw new RuntimeException('Username already exists. Please use a different username.');
            }
            $firstName = trim($_POST['first_name'] ?? '');
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("INSERT INTO users
                    (id_number, first_name, middle_name, last_name, birthdate, age, gender, username, email, password,
                          purok_street, barangay, municipality_city, province, country, zip_code, role, account_status, can_manage_accounts, created_by, setup_completed)
                             VALUES (?, ?, '', ?, ?, TIMESTAMPDIFF(YEAR, ?, CURDATE()), '', ?, ?, ?, '', '', '', '', '', '', ?, ?, ?, ?, 0)");
                $stmt->execute([
                    $idNumber, $firstName, trim($_POST['last_name'] ?? ''),
                    '2000-01-01', '2000-01-01',
                    $newUsername, $newEmail, password_hash($newPassword, PASSWORD_DEFAULT),
                    $role, $accountStatus, (int) ($role !== 'user'), $currentUser['id']
                ]);

                $mailFrom = ini_get('sendmail_from');
                if (!filter_var($mailFrom, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('Set sendmail_from to your Gmail address in C:\\xampp\\php\\php.ini, then restart Apache.');
                }
                $mailHeaders = "From: {$mailFrom}\r\nContent-Type: text/plain; charset=UTF-8\r\n";
                $emailBody = "Hello {$firstName},\n\nYour BookSellers account has been created.\n\nUsername: {$newUsername}\nTemporary password: {$newPassword}\nRole: " . ($role === 'super_admin' ? 'Super administrator' : 'Administrator') . "\n\nPlease sign in and complete your account setup.";
                if (!mail($newEmail, 'BookSellers account credentials', $emailBody, $mailHeaders)) {
                    throw new RuntimeException('Account was not created because the credentials email could not be sent. Check the XAMPP SMTP/sendmail configuration.');
                }

                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
            $message = 'Account created successfully. Credentials were sent to the account email address.';
        } elseif (in_array($action, ['approve', 'reject', 'block', 'unblock'], true) && $targetId > 0) {
            if (in_array($action, ['block', 'unblock'], true) && $targetId === (int) $currentUser['id']) {
                throw new RuntimeException('You cannot block or unblock your own account.');
            }
            // Unblocking a super administrator must not go over the limit (a replacement may have been added).
            if ($action === 'unblock') {
                $roleStmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
                $roleStmt->execute([$targetId]);
                if ($roleStmt->fetchColumn() === 'super_admin') {
                    try {
                        $assertSuperAdminSlot($targetId);
                    } catch (RuntimeException $e) {
                        throw new RuntimeException("Cannot unblock this super administrator. There are already {$maxSuperAdmins} active super administrator accounts.");
                    }
                }
            }
            // Super administrator can block admins and users; an administrator can block user accounts only.
            $statusRoles = in_array($action, ['block', 'unblock'], true)
                ? ($isSuperAdmin ? '"admin", "super_admin", "user"' : ($canBlockAllRoles ? '"admin", "user"' : '"user"'))
                : '"user"';
            // Reject only applies to a pending registration.
            $statusGuard = $action === 'reject' ? ' AND account_status = "pending"' : '';
            $stmt = $pdo->prepare("UPDATE users SET account_status = ? WHERE id = ? AND role IN ($statusRoles)$statusGuard");
            $newStatus = $action === 'approve' || $action === 'unblock' ? 'approved' : ($action === 'reject' ? 'rejected' : 'blocked');
            $stmt->execute([$newStatus, $targetId]);
            $message = $action === 'reject' ? 'Registration rejected.' : 'Account status updated.';
        } elseif ($action === 'privilege' && $isSuperAdmin && $targetId > 0) {
            $role = $_POST['role'] ?? '';
            if (!in_array($role, ['super_admin', 'admin', 'user'], true)) {
                throw new RuntimeException('Invalid account privilege selected.');
            }
            if ($role === 'admin' && (int) $targetId === (int) $currentUser['id']) {
                throw new RuntimeException('You cannot demote your own super administrator access.');
            }
            if ($role === 'user' && (int) $targetId === (int) $currentUser['id']) {
                throw new RuntimeException('You cannot remove your own super administrator access.');
            }
            if ($role === 'super_admin') {
                $assertSuperAdminSlot($targetId);
            }
            // Privileges ticked in the popup (admin role only); super admins always have every privilege.
            $allowedAdminPrivileges = ['Manage registrations (approve, reject)', 'Update account info (admin & customer)', 'Request account deletion (sent to super admin for approval)', 'Block/Unblock customer accounts', 'Reset user passwords', 'Create accounts', 'Delete accounts directly (no super admin approval)', 'Block/Unblock all account roles'];
            $adminPrivileges = null;
            if ($role === 'admin' && isset($_POST['privileges_submitted'])) {
                $adminPrivileges = json_encode(array_values(array_intersect($allowedAdminPrivileges, array_merge(array_slice($allowedAdminPrivileges, 0, 5), (array) ($_POST['privileges'] ?? [])))));
            }
            $stmt = $pdo->prepare('UPDATE users SET role = ?, can_manage_accounts = ?, admin_privileges = ? WHERE id = ?');
            $stmt->execute([$role, (int) ($role !== 'user'), $adminPrivileges, $targetId]);
            $message = 'Role and privileges updated.';
        } elseif ($action === 'update' && $targetId > 0) {
            $targetRoles = $isSuperAdmin ? "'super_admin', 'admin', 'user'" : "'admin', 'user'";
            $permissionCheck = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role IN ($targetRoles)");
            $permissionCheck->execute([$targetId]);
            if (!$permissionCheck->fetch()) throw new RuntimeException('Administrators cannot update a super administrator account.');
            $newEmail = trim($_POST['email'] ?? '');
            if ($newEmail !== '') {
                $emailCheck = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
                $emailCheck->execute([$newEmail, $targetId]);
                if ($emailCheck->fetch()) {
                    throw new RuntimeException('Email address is already in use. Please use a different email.');
                }
            }
            $role = $isSuperAdmin && in_array($_POST['role'] ?? '', ['super_admin', 'admin', 'user'], true)
                ? $_POST['role']
                : null;
            if ($role === 'user' && (int) $targetId === (int) $currentUser['id']) {
                throw new RuntimeException('You cannot remove your own super administrator access.');
            }
            if ($role === 'super_admin') {
                $assertSuperAdminSlot($targetId);
            }
            $roleSql = $isSuperAdmin ? ', role = COALESCE(?, role), can_manage_accounts = COALESCE(?, can_manage_accounts)' : '';
            $stmt = $pdo->prepare("UPDATE users SET id_number = ?, first_name = ?, middle_name = ?, last_name = ?, name_extension = ?, birthdate = ?, age = TIMESTAMPDIFF(YEAR, ?, CURDATE()), gender = ?, email = COALESCE(NULLIF(?, ''), email), username = ?, purok_street = ?, barangay = ?, municipality_city = ?, province = ?, country = ?, zip_code = ?$roleSql WHERE id = ? AND role IN ($targetRoles)");
            $values = [
                trim($_POST['id_number'] ?? ''), trim($_POST['first_name'] ?? ''), trim($_POST['middle_name'] ?? ''),
                trim($_POST['last_name'] ?? ''), trim($_POST['name_extension'] ?? ''), $_POST['birthdate'] ?? '',
                $_POST['birthdate'] ?? '', trim($_POST['gender'] ?? ''), $newEmail, trim($_POST['username'] ?? ''),
                trim($_POST['purok_street'] ?? ''), trim($_POST['barangay'] ?? ''), trim($_POST['municipality_city'] ?? ''),
                trim($_POST['province'] ?? ''), trim($_POST['country'] ?? ''), trim($_POST['zip_code'] ?? '')
            ];
            if ($isSuperAdmin) {
                $values[] = $role;
                $values[] = $role === null ? null : (int) ($role !== 'user');
            }
            $values[] = $targetId;
            $stmt->execute($values);
            $message = 'Account information updated.';
        } elseif ($action === 'delete' && $targetId > 0) {
            $target = $pdo->prepare('SELECT * FROM users WHERE id = ?');
            $target->execute([$targetId]);
            $account = $target->fetch(PDO::FETCH_ASSOC);
            if (!$account) throw new RuntimeException('Account not found.');
            if ($account['role'] === 'super_admin' && (!$isSuperAdmin || (int) $account['id'] === (int) $currentUser['id'])) {
                throw new RuntimeException('Super administrator accounts cannot be deleted by an administrator or by themselves.');
            }
            if ($isSuperAdmin) {
                archiveDeletedAccount($pdo, (int) $targetId, trim($_POST['reason'] ?? ''), (int) $currentUser['id']);
                $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$targetId]);
                $message = 'Account permanently deleted.';
                $deletedDirectly = true;
            } elseif ($canDeleteDirectly && $account['role'] === 'user') {
                // Administrator with the "Delete accounts directly" privilege: no super admin approval needed.
                $reason = trim($_POST['reason'] ?? '');
                archiveDeletedAccount($pdo, (int) $targetId, $reason !== '' ? $reason : 'Deleted by administrator', (int) $currentUser['id']);
                $pdo->prepare('DELETE FROM users WHERE id = ? AND role = "user"')->execute([$targetId]);
                $message = 'Account permanently deleted.';
                $deletedDirectly = true;
            } else {
                $reason = trim($_POST['reason'] ?? '');
                if ($reason === '') throw new RuntimeException('A reason is required for a delete request.');
                $existingRequest = $pdo->prepare('SELECT id FROM delete_requests WHERE user_id = ? AND status = "pending"');
                $existingRequest->execute([$targetId]);
                if ($existingRequest->fetch()) throw new RuntimeException('A pending delete request already exists for this account.');
                unset($account['password']);
                $stmt = $pdo->prepare('INSERT INTO delete_requests (user_id, requested_by, reason, user_snapshot) VALUES (?, ?, ?, ?)');
                $stmt->execute([$targetId, $currentUser['id'], $reason, json_encode($account)]);
                $deleteRequestMessage = 'Delete request sent to the super administrator.';
            }
        } elseif ($action === 'review_delete' && $isSuperAdmin) {
            $requestId = (int) ($_POST['request_id'] ?? 0);
            $decision = ($_POST['decision'] ?? '') === 'approved' ? 'approved' : 'rejected';
            $stmt = $pdo->prepare('SELECT user_id, reason FROM delete_requests WHERE id = ? AND status = "pending"');
            $stmt->execute([$requestId]);
            $request = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($request) {
                if ($decision === 'rejected') {
                    $pdo->prepare('UPDATE delete_requests SET status = "rejected", reviewed_by = ?, reviewed_at = NOW() WHERE user_id = ? AND status = "pending"')->execute([$currentUser['id'], $request['user_id']]);
                    $deleteRequestMessage = 'Delete request rejected. The administrator can request deletion again.';
                } else {
                    $pdo->prepare('UPDATE delete_requests SET status = "approved", reviewed_by = ?, reviewed_at = NOW() WHERE id = ?')->execute([$currentUser['id'], $requestId]);
                    archiveDeletedAccount($pdo, (int) $request['user_id'], (string) $request['reason'], (int) $currentUser['id']);
                    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$request['user_id']]);
                    $message = 'Delete request reviewed.';
                }
            }
        }

        // ---- Activity log (only for actions that went through) ----
        if ($message !== '' || $deleteRequestMessage !== '') {
            $who = 'account';
            if ($activityTarget) {
                $targetName = trim($activityTarget['first_name'] . ' ' . $activityTarget['last_name']) ?: $activityTarget['username'];
                $who = $targetName . ' (' . ($activityTarget['id_number'] ?: $activityTarget['username']) . ')';
            }
            $targetModule = ($activityTarget['role'] ?? 'user') === 'user' ? 'User Management' : 'Administrator Management';
            $roleText = ['super_admin' => 'Super Administrator', 'admin' => 'Administrator', 'user' => 'User'];
            $entry = null;
            switch ($action) {
                case 'create':
                    $entry = ['Administrator Management', 'Create Account', 'Created ' . ($roleText[$role ?? 'admin'] ?? 'Administrator') . ' account ' . trim((string) ($_POST['username'] ?? '')) . (isset($idNumber) ? ' (' . $idNumber . ')' : '')];
                    break;
                case 'approve':
                    $entry = ['Registration Management', 'Approve', 'Approved registration of ' . $who];
                    break;
                case 'reject':
                    $entry = ['Registration Management', 'Reject', 'Rejected registration of ' . $who];
                    break;
                case 'block':
                case 'unblock':
                    $entry = [$targetModule, ucfirst($action), ucfirst($action) . 'ed account of ' . $who];
                    break;
                case 'privilege':
                    $entry = ['Privilege Management', 'Update Role', 'Set role of ' . $who . ' to ' . ($roleText[$role ?? ''] ?? (string) ($role ?? ''))];
                    break;
                case 'update':
                    $entry = [$targetModule, 'Edit Account', 'Updated account information of ' . $who];
                    break;
                case 'delete':
                    $entry = !empty($deletedDirectly)
                        ? [$targetModule, 'Delete Account', 'Deleted account of ' . $who]
                        : ['Delete Request', 'Request Delete', 'Requested deletion of ' . $who . (trim((string) ($_POST['reason'] ?? '')) !== '' ? ': ' . trim((string) $_POST['reason']) : '')];
                    break;
                case 'review_delete':
                    $entry = ($decision ?? '') === 'approved'
                        ? ['Delete Request', 'Approve Delete', 'Approved delete request for ' . $who]
                        : ['Delete Request', 'Reject Delete', 'Rejected delete request for ' . $who];
                    break;
            }
            if ($entry) {
                logActivity($pdo, $currentUser, $entry[0], $entry[1], $entry[2]);
            }
        }
    } catch (Throwable $e) {
        $errors[] = $e->getMessage();
    }
}

$filter = trim($_GET['employee_id'] ?? '');
$accountRoles = $isSuperAdmin ? ['super_admin', 'admin', 'user'] : ['user'];
$accountRolePlaceholders = implode(', ', array_fill(0, count($accountRoles), '?'));
$stmt = $pdo->prepare('SELECT * FROM users WHERE role IN (' . $accountRolePlaceholders . ') AND id_number LIKE ? ORDER BY created_at DESC');
$stmt->execute([...$accountRoles, '%' . $filter . '%']);
$accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
$administrators = $pdo->query("SELECT u.*, EXISTS (SELECT 1 FROM login_logs l WHERE l.user_id = u.id AND l.logout_at IS NULL) AS active_session FROM users u WHERE u.role IN ('super_admin', 'admin') ORDER BY u.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$approvalPage = max(1, (int) ($_GET['approval_page'] ?? 1));
$approvalMonth = preg_match('/^(0[1-9]|1[0-2])$/', $_GET['approval_month'] ?? '') ? $_GET['approval_month'] : '';
$approvalDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['approval_date'] ?? '') ? $_GET['approval_date'] : '';
$approvalWhere = ['role = "user"', 'account_status = "pending"'];
$approvalParams = [];
if ($approvalMonth !== '') { $approvalWhere[] = 'DATE_FORMAT(created_at, "%m") = ?'; $approvalParams[] = $approvalMonth; }
if ($approvalDate !== '') { $approvalWhere[] = 'DATE(created_at) = ?'; $approvalParams[] = $approvalDate; }
$approvalCountStmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE ' . implode(' AND ', $approvalWhere));
$approvalCountStmt->execute($approvalParams);
$approvalTotal = (int) $approvalCountStmt->fetchColumn();
$approvalPages = max(1, (int) ceil($approvalTotal / 10));
$approvalPage = min($approvalPage, $approvalPages);
$approvalStmt = $pdo->prepare('SELECT * FROM users WHERE ' . implode(' AND ', $approvalWhere) . ' ORDER BY created_at DESC LIMIT 10 OFFSET ' . (($approvalPage - 1) * 10));
$approvalStmt->execute($approvalParams);
$pendingAccounts = $approvalStmt->fetchAll(PDO::FETCH_ASSOC);
$requestStmt = $isSuperAdmin
    ? $pdo->query("SELECT d.*, u.username, r.username AS requester, r.first_name AS requester_first_name, r.last_name AS requester_last_name FROM delete_requests d JOIN users u ON u.id = d.user_id JOIN users r ON r.id = d.requested_by WHERE d.status = 'pending' ORDER BY d.created_at DESC")
    : $pdo->prepare("SELECT d.*, u.username, r.username AS requester, r.first_name AS requester_first_name, r.last_name AS requester_last_name FROM delete_requests d JOIN users u ON u.id = d.user_id JOIN users r ON r.id = d.requested_by WHERE d.status = 'pending' AND d.requested_by = ? ORDER BY d.created_at DESC");
if (!$isSuperAdmin) $requestStmt->execute([$currentUser['id']]);
$requests = $requestStmt->fetchAll(PDO::FETCH_ASSOC);
$deletedAccounts = $isSuperAdmin
    ? $pdo->query('SELECT * FROM deleted_accounts ORDER BY deleted_at DESC, id DESC')->fetchAll(PDO::FETCH_ASSOC)
    : [];
$roleLabels = ['user' => 'User', 'admin' => 'Administrator', 'super_admin' => 'Super administrator'];
$nextIdNumber = generateIdNumber($pdo); // preview shown in the Create Account form
$pendingDeleteStmt = $pdo->prepare('SELECT DISTINCT user_id FROM delete_requests WHERE status = "pending"' . ($isSuperAdmin ? '' : ' AND requested_by = ?'));
$pendingDeleteStmt->execute($isSuperAdmin ? [] : [$currentUser['id']]);
$pendingDeleteUserIds = array_fill_keys($pendingDeleteStmt->fetchAll(PDO::FETCH_COLUMN), true);

// ---- Dashboard (read-only overview) ----
$dashRoles = $isSuperAdmin ? ['super_admin', 'admin', 'user'] : ['admin', 'user'];
$dashRoleIn = "'" . implode("','", $dashRoles) . "'";
$dashStatus = ['pending' => 0, 'approved' => 0, 'blocked' => 0, 'rejected' => 0];
foreach ($pdo->query("SELECT account_status, COUNT(*) FROM users WHERE role = 'user' GROUP BY account_status")->fetchAll(PDO::FETCH_KEY_PAIR) as $dashKey => $dashCount) {
    $dashStatus[$dashKey] = (int) $dashCount;
}
$dashTotalUsers = array_sum($dashStatus);
$dashAdminCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('admin', 'super_admin')")->fetchColumn();
$dashDeleteRequests = count($requests);
$dashLoginsToday = (int) $pdo->query("SELECT COUNT(*) FROM login_logs l JOIN users u ON u.id = l.user_id WHERE u.role IN ($dashRoleIn) AND DATE(l.login_at) = CURDATE()")->fetchColumn();
$dashActiveSessions = (int) $pdo->query("SELECT COUNT(DISTINCT l.user_id) FROM login_logs l JOIN users u ON u.id = l.user_id WHERE u.role IN ($dashRoleIn) AND l.logout_at IS NULL")->fetchColumn();
$dashFailedToday = (int) $pdo->query("SELECT COUNT(*) FROM login_attempts a LEFT JOIN users u ON u.username = a.username WHERE a.success = 0 AND DATE(a.attempt_time) = CURDATE()" . ($isSuperAdmin ? '' : " AND (u.role IS NULL OR u.role <> 'super_admin')"))->fetchColumn();
$dashDays = [];
for ($dashI = 6; $dashI >= 0; $dashI--) {
    $dashDays[date('Y-m-d', strtotime("-$dashI day"))] = 0;
}
foreach ($pdo->query("SELECT DATE(created_at) AS d, COUNT(*) FROM users WHERE role = 'user' AND created_at >= CURDATE() - INTERVAL 6 DAY GROUP BY d")->fetchAll(PDO::FETCH_KEY_PAIR) as $dashDay => $dashCount) {
    if (isset($dashDays[$dashDay])) $dashDays[$dashDay] = (int) $dashCount;
}
$dashDayMax = max(1, max($dashDays));
$dashRecentActivity = $pdo->query("SELECT actor_first_name, actor_last_name, actor_username, actor_role, module, action_label, details, created_at FROM activity_logs WHERE actor_role IN ($dashRoleIn) ORDER BY created_at DESC, id DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
$dashRecentLogins = $pdo->query("SELECT u.first_name, u.last_name, u.username, u.role, l.login_at, l.logout_at FROM login_logs l JOIN users u ON u.id = l.user_id WHERE u.role IN ($dashRoleIn) ORDER BY l.login_at DESC, l.id DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
$dashTimeAgo = static function (?string $time): string {
    if (!$time) return '—';
    $diff = time() - strtotime($time);
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . ' min ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hr ago';
    if ($diff < 604800) return floor($diff / 86400) . ' day' . (floor($diff / 86400) == 1 ? '' : 's') . ' ago';
    return date('M j, Y', strtotime($time));
};
?>
<main class="admin-page" data-user-role="<?php echo htmlspecialchars($currentUser['role']); ?>">
    <h2>Account Management</h2>
    <p class="role-label">Signed in as <?php echo htmlspecialchars($currentUser['role']); ?></p>
    <?php foreach ($errors as $error): ?><p class="notice error"><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
    <?php if ($message): ?><p class="notice success"><?php echo htmlspecialchars($message); ?></p><?php endif; ?>

    <section class="panel management-panel dashboard-panel" data-management-section="dashboard">
        <div class="dash-head">
            <div>
                <h3>Dashboard</h3>
                <p class="dash-sub">Welcome back, <?php echo htmlspecialchars($currentUser['first_name'] ?: $currentUser['username']); ?>. Here is today's overview.</p>
            </div>
            <span class="dash-date"><?php echo date('l, F j, Y'); ?></span>
        </div>

        <div class="dash-cards">
            <a class="dash-card" href="admin.php#user-management" data-management-target="user-management"><span class="dash-card-label">Total Users</span><strong><?php echo $dashTotalUsers; ?></strong><span class="dash-card-note"><?php echo $dashStatus['approved']; ?> approved</span></a>
            <a class="dash-card tone-warning" href="admin.php#registration-management" data-management-target="registration-management"><span class="dash-card-label">Pending Registrations</span><strong><?php echo $dashStatus['pending']; ?></strong><span class="dash-card-note">Waiting for approval</span></a>
            <a class="dash-card tone-danger" href="admin.php#user-management" data-management-target="user-management"><span class="dash-card-label">Blocked / Rejected</span><strong><?php echo $dashStatus['blocked'] + $dashStatus['rejected']; ?></strong><span class="dash-card-note"><?php echo $dashStatus['blocked']; ?> blocked · <?php echo $dashStatus['rejected']; ?> rejected</span></a>
            <?php if ($isSuperAdmin): ?>
            <a class="dash-card" href="admin.php#administrator-management" data-management-target="administrator-management"><span class="dash-card-label">Administrators</span><strong><?php echo $dashAdminCount; ?></strong><span class="dash-card-note">Admin &amp; super admin</span></a>
            <?php else: ?>
            <a class="dash-card tone-success" href="admin.php#user-management" data-management-target="user-management"><span class="dash-card-label">Approved Users</span><strong><?php echo $dashStatus['approved']; ?></strong><span class="dash-card-note">Can sign in</span></a>
            <?php endif; ?>
            <a class="dash-card tone-warning" href="admin.php#<?php echo $isSuperAdmin ? 'delete-request' : 'user-management'; ?>" data-management-target="<?php echo $isSuperAdmin ? 'delete-request' : 'user-management'; ?>"><span class="dash-card-label"><?php echo $isSuperAdmin ? 'Delete Requests' : 'My Delete Requests'; ?></span><strong><?php echo $dashDeleteRequests; ?></strong><span class="dash-card-note">Pending</span></a>
            <a class="dash-card tone-success" href="admin.php#logs-management" data-management-target="logs-management"><span class="dash-card-label">Sign-ins Today</span><strong><?php echo $dashLoginsToday; ?></strong><span class="dash-card-note">Successful sign-ins</span></a>
            <a class="dash-card tone-success" href="admin.php#logs-management" data-management-target="logs-management"><span class="dash-card-label">Active Sessions</span><strong><?php echo $dashActiveSessions; ?></strong><span class="dash-card-note">Signed in right now</span></a>
            <a class="dash-card tone-danger" href="admin.php#logs-management" data-management-target="logs-management"><span class="dash-card-label">Failed Attempts Today</span><strong><?php echo $dashFailedToday; ?></strong><span class="dash-card-note">Wrong password / username</span></a>
        </div>

        <div class="dash-grid">
            <div class="dash-box">
                <h4>New Registrations <small>Last 7 days</small></h4>
                <div class="dash-bars" role="img" aria-label="New user registrations in the last 7 days">
                    <?php foreach ($dashDays as $dashDay => $dashCount): ?>
                    <div class="dash-bar" title="<?php echo date('M j', strtotime($dashDay)) . ': ' . $dashCount; ?>">
                        <span class="dash-bar-value"><?php echo $dashCount; ?></span>
                        <span class="dash-bar-fill" style="height: <?php echo $dashCount ? max(6, round($dashCount / $dashDayMax * 100)) : 2; ?>%"></span>
                        <span class="dash-bar-label"><?php echo date('D', strtotime($dashDay)); ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="dash-box">
                <h4>User Account Status</h4>
                <div class="dash-stack" role="img" aria-label="User account status breakdown">
                    <?php foreach (['approved', 'pending', 'blocked', 'rejected'] as $dashKey): if ($dashStatus[$dashKey] > 0): ?>
                    <span class="dash-stack-<?php echo $dashKey; ?>" style="width: <?php echo round($dashStatus[$dashKey] / max(1, $dashTotalUsers) * 100, 2); ?>%"></span>
                    <?php endif; endforeach; ?>
                </div>
                <ul class="dash-legend">
                    <?php foreach (['approved' => 'Approved', 'pending' => 'Pending', 'blocked' => 'Blocked', 'rejected' => 'Rejected'] as $dashKey => $dashLabel): ?>
                    <li><span class="dash-dot dash-stack-<?php echo $dashKey; ?>"></span><?php echo $dashLabel; ?><strong><?php echo $dashStatus[$dashKey]; ?></strong></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="dash-grid">
            <div class="dash-box">
                <h4>Recent Activity <a href="admin.php#logs-management" data-management-target="logs-management">View logs</a></h4>
                <ul class="dash-feed">
                    <?php foreach ($dashRecentActivity as $dashRow): $dashName = trim($dashRow['actor_first_name'] . ' ' . $dashRow['actor_last_name']) ?: $dashRow['actor_username']; ?>
                    <li><span class="dash-feed-avatar"><?php echo htmlspecialchars(strtoupper(substr($dashName ?: '?', 0, 1))); ?></span><span class="dash-feed-text"><strong><?php echo htmlspecialchars($dashName ?: 'Unknown'); ?></strong> <?php echo htmlspecialchars($dashRow['details'] ?: $dashRow['action_label']); ?><small><?php echo htmlspecialchars($dashRow['module']); ?> · <?php echo $dashTimeAgo($dashRow['created_at']); ?></small></span></li>
                    <?php endforeach; ?>
                    <?php if (!$dashRecentActivity): ?><li class="dash-empty">No activity recorded yet.</li><?php endif; ?>
                </ul>
            </div>
            <div class="dash-box">
                <h4>Recent Sign-ins <a href="admin.php#logs-management" data-management-target="logs-management">View logs</a></h4>
                <ul class="dash-feed">
                    <?php foreach ($dashRecentLogins as $dashRow): $dashName = trim($dashRow['first_name'] . ' ' . $dashRow['last_name']) ?: $dashRow['username']; ?>
                    <li><span class="dash-feed-avatar"><?php echo htmlspecialchars(strtoupper(substr($dashName ?: '?', 0, 1))); ?></span><span class="dash-feed-text"><strong><?php echo htmlspecialchars($dashName); ?></strong> <span class="dash-role"><?php echo htmlspecialchars($roleLabels[$dashRow['role']] ?? $dashRow['role']); ?></span><small><?php echo $dashTimeAgo($dashRow['login_at']); ?></small></span><span class="status-pill <?php echo $dashRow['logout_at'] ? 'dash-pill-out' : 'status-approved'; ?>"><?php echo $dashRow['logout_at'] ? 'Signed out' : 'Active'; ?></span></li>
                    <?php endforeach; ?>
                    <?php if (!$dashRecentLogins): ?><li class="dash-empty">No sign-ins recorded yet.</li><?php endif; ?>
                </ul>
            </div>
        </div>
    </section>

    <?php if ($showAdministratorSection): ?>
    <section class="panel management-panel" data-management-section="administrator-management"><h3 id="administrator-management">Administrator Management</h3><?php if ($canCreateAccounts): ?><button type="button" id="showAdminCreateForm" class="create-account-trigger" aria-controls="adminCreateForm" aria-expanded="false">Create Account</button><div class="create-modal" id="adminCreateModal"><div class="create-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="adminCreateTitle"><div class="create-modal-head"><h4 id="adminCreateTitle">Create Account</h4><p>Add a new administrator. A temporary password will be sent to the email address.</p></div><form method="post" id="adminCreateForm" class="create-form" hidden>
        <input type="hidden" name="action" value="create">
        <input id="adminEmployeeId" name="id_number" value="<?php echo htmlspecialchars($nextIdNumber); ?>" placeholder="Employee ID" title="Employee ID is assigned automatically" aria-label="Employee ID (assigned automatically)" class="auto-id-field" readonly>
        <input name="username" placeholder="Username" pattern="[A-Za-z]+\.[A-Za-z]+" title="Use firstname.lastname format with letters only; numbers are not allowed." autocapitalize="none" spellcheck="false" required><input type="email" name="email" placeholder="Email address" required><span class="security-key-field password-field"><input id="temporaryPassword" class="security-key-input create-password-field" type="password" value="***********" placeholder="Temporary password" autocomplete="new-password" readonly tabindex="-1" aria-label="Random temporary password will be emailed"><button type="button" class="security-key-toggle password-toggle" aria-label="Show password" title="Show password"></button></span>
        <?php $activeSuperAdminCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin' AND account_status <> 'blocked'")->fetchColumn(); ?>
        <select name="role" id="adminRole" data-super-admin-full="<?php echo $activeSuperAdminCount >= 2 ? '1' : '0'; ?>"><option value="admin">Administrator</option><?php if ($isSuperAdmin): ?><option value="super_admin">Super administrator</option><?php endif; ?></select>
        <p class="super-admin-limit-error" id="superAdminLimitError" role="alert" hidden>Cannot add another super administrator. Only 2 super administrator accounts are allowed.</p>
        <button>Create account</button>
        <button type="button" id="cancelAdminCreateForm" class="create-cancel">Cancel</button>
    </form></div></div><?php endif; ?>
    <h3>All Administrators</h3>
    <div class="table-wrap"><table class="administrator-table"><thead><tr><th>Employee ID</th><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th>Session</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($administrators as $administrator): ?><tr><td class="id-cell"><?php echo htmlspecialchars($administrator['id_number']); ?></td><td><?php echo htmlspecialchars($administrator['first_name'] . ' ' . $administrator['last_name']); ?></td><td><?php echo htmlspecialchars($administrator['username']); ?></td><td><?php echo htmlspecialchars($administrator['email'] ?? ''); ?></td><td><?php echo htmlspecialchars($administrator['role']); ?></td><td><span class="status-pill status-<?php echo htmlspecialchars($administrator['account_status']); ?>"><?php echo htmlspecialchars($administrator['account_status']); ?></span></td><td><span class="session-status <?php echo $administrator['active_session'] ? 'session-active' : 'session-inactive'; ?>"><?php echo $administrator['active_session'] ? 'Active' : 'Inactive'; ?></span></td><td class="administrator-actions"><?php if ($isSuperAdmin): ?><a class="administrator-edit-link" href="complete_account_setup.php?user_id=<?php echo $administrator['id']; ?>">Edit</a><?php if ((int) $administrator['id'] !== (int) $currentUser['id']): ?><form method="post"><input type="hidden" name="action" value="<?php echo $administrator['account_status'] === 'blocked' ? 'unblock' : 'block'; ?>"><input type="hidden" name="user_id" value="<?php echo $administrator['id']; ?>"><button type="submit"><?php echo $administrator['account_status'] === 'blocked' ? 'Unblock' : 'Block'; ?></button></form><form method="post" class="administrator-delete" onsubmit="return confirm('Permanently delete this administrator account?');"><input type="hidden" name="action" value="delete"><input type="hidden" name="user_id" value="<?php echo $administrator['id']; ?>"><button type="submit" class="danger">Delete</button></form><?php endif; ?><?php elseif ($canBlockAllRoles && $administrator['role'] === 'admin' && (int) $administrator['id'] !== (int) $currentUser['id']): ?><form method="post"><input type="hidden" name="action" value="<?php echo $administrator['account_status'] === 'blocked' ? 'unblock' : 'block'; ?>"><input type="hidden" name="user_id" value="<?php echo $administrator['id']; ?>"><button type="submit"><?php echo $administrator['account_status'] === 'blocked' ? 'Unblock' : 'Block'; ?></button></form><?php endif; ?></td></tr><?php endforeach; ?>
        <?php if (!$administrators): ?><tr><td colspan="8">No administrator accounts found.</td></tr><?php endif; ?></tbody></table></div>
    </section>
    <?php endif; ?>

    <section class="panel management-panel" id="account-management" data-management-section="registration-management user-management account-management privilege-management<?php echo $isSuperAdmin ? '' : ' delete-request'; ?>"><span id="registration-management" class="section-anchor"></span><span id="user-management" class="section-anchor"></span><?php if (!$isSuperAdmin): ?><span id="delete-request" class="section-anchor"></span><?php endif; ?><?php if ($isSuperAdmin): ?><span id="privilege-management" class="section-anchor"></span><?php endif; ?><h3>Management Records</h3><form method="get" class="filter-form management-item" data-management-item="user-management account-management registration-management privilege-management"><label>Employee ID <input name="employee_id" value="<?php echo htmlspecialchars($filter); ?>"></label><button>Filter</button><a href="admin.php">Clear</a></form>
    <div class="account-edit-form management-item" data-management-item="account-management"><h3>Edit Account Information</h3><?php if ($accounts): ?><form method="post" id="accountProfileForm"><input type="hidden" name="action" value="update"><label>Account<select id="accountSelector" name="user_id"><?php foreach ($accounts as $account): $accountData = array_intersect_key($account, array_flip(['id_number', 'first_name', 'middle_name', 'last_name', 'name_extension', 'birthdate', 'age', 'gender', 'username', 'purok_street', 'barangay', 'municipality_city', 'province', 'country', 'zip_code'])); ?><option value="<?php echo $account['id']; ?>" data-account="<?php echo htmlspecialchars(json_encode($accountData), ENT_QUOTES); ?>"><?php echo htmlspecialchars($account['id_number'] . ' - ' . $account['first_name'] . ' ' . $account['last_name']); ?></option><?php endforeach; ?></select></label><div class="account-form-grid"><label>Employee ID<input name="id_number" class="auto-id-field" readonly required></label><label>First name<input name="first_name" required></label><label>Middle name<input name="middle_name" placeholder="Optional"></label><label>Last name<input name="last_name" required></label><label>Extension<select name="name_extension"><option value="">-- None --</option><?php foreach (['Jr.', 'Sr.', 'III', 'Others'] as $extension): ?><option value="<?php echo $extension; ?>"><?php echo $extension; ?></option><?php endforeach; ?></select></label><label>Birthdate<input type="date" name="birthdate" required></label><label>Age<input name="age" readonly></label><label>Gender<select name="gender" required><option value="">-- Select Gender --</option><option value="Male">Male</option><option value="Female">Female</option></select></label><label>Purok/Street<input name="purok_street" required></label><label>Barangay<input name="barangay" required></label><label>Municipality/City<input name="municipality_city" required></label><label>Province<input name="province" required></label><label>Country<input name="country" required></label><label>Zip Code<input name="zip_code" required></label><label>Username<input name="username" required></label></div><button>Save account information</button></form><?php else: ?><p>No accounts found.</p><?php endif; ?></div>
    <div class="table-wrap management-records-table"><table><thead><tr><th>Employee ID</th><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($accounts as $account): ?><tr class="management-item" data-account-id="<?php echo (int) $account['id']; ?>" data-account-role="<?php echo htmlspecialchars($account['role']); ?>" data-management-item="<?php echo $account['role'] === 'user' ? 'registration-management user-management account-management privilege-management delete-request' : 'privilege-management'; ?>"><td class="id-cell"><?php echo htmlspecialchars($account['id_number']); ?></td><td><?php echo htmlspecialchars($account['first_name'] . ' ' . $account['last_name']); ?></td><td><?php echo htmlspecialchars($account['username']); ?></td><td><?php echo htmlspecialchars($account['role']); ?></td><td><?php $deletePending = isset($pendingDeleteUserIds[$account['id']]); ?><span class="status-pill status-<?php echo $deletePending ? 'pending delete-pending-pill' : htmlspecialchars($account['account_status']); ?>" data-status="<?php echo htmlspecialchars($account['account_status']); ?>"<?php echo $deletePending ? ' title="Delete request waiting for super administrator approval"' : ''; ?>><?php echo $deletePending ? 'pending' : htmlspecialchars($account['account_status']); ?></span></td><td class="actions">
        <?php if ($account['role'] === 'user' && $account['account_status'] !== 'approved'): ?><form class="status-action management-item" data-management-item="registration-management" method="post"><input type="hidden" name="action" value="approve"><input type="hidden" name="user_id" value="<?php echo $account['id']; ?>"><button>Approve</button></form><?php endif; ?>
        <?php if ($account['role'] === 'user' && $account['account_status'] === 'pending'): ?><form class="status-action reject-action management-item" data-management-item="registration-management" method="post" onsubmit="return confirm('Reject this registration?');"><input type="hidden" name="action" value="reject"><input type="hidden" name="user_id" value="<?php echo $account['id']; ?>"><button class="danger">Reject</button></form><?php endif; ?>
        <?php if ($account['role'] === 'user'): ?><form class="status-action management-item" data-management-item="user-management" method="post"><input type="hidden" name="action" value="<?php echo $account['account_status'] === 'blocked' ? 'unblock' : 'block'; ?>"><input type="hidden" name="user_id" value="<?php echo $account['id']; ?>"><button><?php echo $account['account_status'] === 'blocked' ? 'Unblock' : 'Block'; ?></button></form><?php endif; ?>
        <?php if ($isSuperAdmin && in_array($account['role'], ['admin', 'super_admin'], true) && (int) $account['id'] !== (int) $currentUser['id']): ?><form class="status-action management-item" data-management-item="privilege-management" method="post"><input type="hidden" name="action" value="<?php echo $account['account_status'] === 'blocked' ? 'unblock' : 'block'; ?>"><input type="hidden" name="user_id" value="<?php echo $account['id']; ?>"><button><?php echo $account['account_status'] === 'blocked' ? 'Unblock' : 'Block'; ?></button></form><?php endif; ?>
        <details class="edit-action management-item" data-management-item="account-management user-management"><summary>Edit account</summary><form method="post"><input type="hidden" name="action" value="update"><input type="hidden" name="user_id" value="<?php echo $account['id']; ?>"><label>Employee ID<input name="id_number" value="<?php echo htmlspecialchars($account['id_number']); ?>" class="auto-id-field" readonly required></label><label>First name<input name="first_name" value="<?php echo htmlspecialchars($account['first_name']); ?>" required></label><label>Middle name<input name="middle_name" placeholder="Optional" value="<?php echo htmlspecialchars($account['middle_name'] ?? ''); ?>"></label><label>Last name<input name="last_name" value="<?php echo htmlspecialchars($account['last_name']); ?>" required></label><label>Extension<select name="name_extension"><option value="">-- None --</option><?php foreach (['Jr.', 'Sr.', 'III', 'Others'] as $extension): ?><option value="<?php echo $extension; ?>" <?php echo ($account['name_extension'] ?? '') === $extension ? 'selected' : ''; ?>><?php echo $extension; ?></option><?php endforeach; ?></select></label><label>Birthdate<input type="date" name="birthdate" value="<?php echo htmlspecialchars($account['birthdate']); ?>" required></label><label>Age<input value="<?php echo htmlspecialchars($account['age']); ?>" readonly></label><label>Gender<select name="gender" required><option value="">-- Select Gender --</option><option value="Male" <?php echo $account['gender'] === 'Male' ? 'selected' : ''; ?>>Male</option><option value="Female" <?php echo $account['gender'] === 'Female' ? 'selected' : ''; ?>>Female</option></select></label><label>Purok/Street<input name="purok_street" value="<?php echo htmlspecialchars($account['purok_street']); ?>" required></label><label>Barangay<input name="barangay" value="<?php echo htmlspecialchars($account['barangay']); ?>" required></label><label>Municipality/City<input name="municipality_city" value="<?php echo htmlspecialchars($account['municipality_city']); ?>" required></label><label>Province<input name="province" value="<?php echo htmlspecialchars($account['province']); ?>" required></label><label>Country<input name="country" value="<?php echo htmlspecialchars($account['country']); ?>" required></label><label>Zip Code<input name="zip_code" value="<?php echo htmlspecialchars($account['zip_code']); ?>" required></label><label>Username<input name="username" value="<?php echo htmlspecialchars($account['username']); ?>" required></label><button>Save account</button></form></details>
        <?php if ($isSuperAdmin): ?><form class="privilege-action management-item" data-management-item="privilege-management" method="post" data-account-name="<?php echo htmlspecialchars(trim($account['first_name'] . ' ' . $account['last_name'])); ?>" data-account-role="<?php echo htmlspecialchars($account['role']); ?>" data-privileges="<?php echo htmlspecialchars($account['admin_privileges'] ?? ''); ?>"><input type="hidden" name="action" value="privilege"><input type="hidden" name="user_id" value="<?php echo $account['id']; ?>"><label>Privilege<select name="role"><option value="admin" <?php echo $account['role'] === 'admin' ? 'selected' : ''; ?>>Administrator</option><option value="super_admin" <?php echo $account['role'] === 'super_admin' ? 'selected' : ''; ?>>Super administrator</option></select></label><button>SAVE</button><button type="button" class="privilege-open">Role &amp; Privileges</button></form><?php endif; ?>
        <?php if ($isSuperAdmin || ($canDeleteDirectly && $account['role'] === 'user')): ?><form class="delete-action management-item" data-management-item="user-management" method="post" onsubmit="return confirm('Permanently delete this account?');"><input type="hidden" name="action" value="delete"><input type="hidden" name="user_id" value="<?php echo $account['id']; ?>"><button class="danger">Delete</button></form><?php elseif (isset($pendingDeleteUserIds[$account['id']])): ?><button class="request-pending management-item" data-management-item="user-management delete-request" type="button" disabled>Pending</button><?php else: ?><form class="delete-action management-item" data-management-item="user-management delete-request" method="post" onsubmit="return confirm('Send this delete request to the super administrator?');"><input type="hidden" name="action" value="delete"><input type="hidden" name="user_id" value="<?php echo $account['id']; ?>"><input name="reason" aria-label="Delete reason" placeholder="Reason" required><button class="danger">Request delete</button></form><?php endif; ?>
    </td></tr><?php endforeach; ?></tbody></table></div></section>

    <section class="panel management-panel" id="approval-management" data-management-section="approval-management"><h3>Pending User Registrations</h3><form method="get" class="filter-form"><label>Month <input type="month" name="approval_month" value="<?php echo htmlspecialchars($approvalMonth); ?>"></label><label>Date <input type="date" name="approval_date" value="<?php echo htmlspecialchars($approvalDate); ?>"></label><button>Filter</button><a href="admin.php#approval-management">Clear</a></form><div class="table-wrap"><table><thead><tr><th>Employee ID</th><th>Name</th><th>Username</th><th>Registered</th><th>Action</th></tr></thead><tbody><?php foreach ($pendingAccounts as $pending): ?><tr><td class="id-cell"><?php echo htmlspecialchars($pending['id_number']); ?></td><td><?php echo htmlspecialchars(trim($pending['first_name'] . ' ' . ($pending['middle_name'] ?? '') . ' ' . $pending['last_name'])); ?></td><td><?php echo htmlspecialchars($pending['username']); ?></td><td><?php echo htmlspecialchars($pending['created_at']); ?></td><td><form method="post"><input type="hidden" name="action" value="approve"><input type="hidden" name="user_id" value="<?php echo $pending['id']; ?>"><button>Approve</button></form></td></tr><?php endforeach; ?><?php if (!$pendingAccounts): ?><tr><td colspan="5">No pending registrations found.</td></tr><?php endif; ?></tbody></table></div><?php require_once __DIR__ . '/php/pagination.php'; echo renderPagination($approvalPage, $approvalPages, static fn (int $p): string => 'admin.php#approval-management&approval_page=' . $p); ?></section>
    <section class="panel management-panel logs-v2-panel" id="logs-management" data-management-section="logs-management">
        <?php require_once __DIR__ . '/php/logs_view.php'; echo renderLogsPanel($pdo, [
            'roles' => $isSuperAdmin ? ['super_admin', 'admin', 'user'] : ['admin', 'user'],
            'base' => 'admin.php',
            'fragment' => '#logs-management',
            'show_role_filter' => true,
            'title' => 'Logs',
            'subtitle' => 'Review login and security records, and account activity.',
        ]); ?>
    </section>

    <?php if (!$isSuperAdmin): ?><section class="panel management-panel delete-request-empty-section" id="delete-request" data-management-section="delete-request"><h3>Delete Request</h3><?php if ($deleteRequestMessage): ?><p class="notice rejection-notice delete-request-notice"><?php echo htmlspecialchars($deleteRequestMessage); ?></p><?php else: ?><p>No new delete request notification.</p><?php endif; ?></section><?php endif; ?>
    <?php if ($isSuperAdmin): ?>
    <section class="panel management-panel delete-request-empty-section" id="delete-request" data-management-section="delete-request">
        <h3>Pending Deletion Requests</h3>
        <?php if ($deleteRequestMessage): ?><p class="notice rejection-notice delete-request-notice"><?php echo htmlspecialchars($deleteRequestMessage); ?></p><?php endif; ?>
        <div class="table-wrap"><table class="deletion-requests-table">
            <thead><tr><th>Account</th><th>Reason</th><th>Requested By</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($requests as $request):
                $snapshot = json_decode($request['user_snapshot'], true) ?: [];
                $accountName = trim(($snapshot['first_name'] ?? '') . ' ' . ($snapshot['last_name'] ?? ''));
                $requesterName = trim(($request['requester_first_name'] ?? '') . ' ' . ($request['requester_last_name'] ?? ''));
            ?>
                <tr>
                    <td><span class="cell-primary"><?php echo htmlspecialchars($accountName !== '' ? $accountName : $request['username']); ?></span><span class="cell-secondary"><?php echo htmlspecialchars($snapshot['id_number'] ?? $request['username']); ?></span></td>
                    <td><?php echo htmlspecialchars($request['reason']); ?></td>
                    <td><?php echo htmlspecialchars($requesterName !== '' ? $requesterName : $request['requester']); ?></td>
                    <td class="request-actions">
                        <details class="request-details"><summary>View details</summary><dl class="user-details"><?php foreach ($snapshot as $field => $value): ?><dt><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $field))); ?></dt><dd><?php echo htmlspecialchars($field === 'password' ? '[hidden]' : (is_scalar($value) ? (string) $value : json_encode($value))); ?></dd><?php endforeach; ?></dl><button type="button" class="request-details-cancel">Cancel</button></details>
                        <form method="post"><input type="hidden" name="action" value="review_delete"><input type="hidden" name="request_id" value="<?php echo $request['id']; ?>"><button name="decision" value="rejected">Reject</button><button name="decision" value="approved" class="danger">Approve delete</button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$requests): ?><tr class="table-empty"><td colspan="4">No pending deletion requests.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </section>
    <?php endif; ?>
</main>
<?php require_once 'php/footer.php'; ?>