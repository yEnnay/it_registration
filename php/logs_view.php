<?php
// Shared "Logs" panel (login & security records) used by admin.php and logs.php.
// Each login session produces a "Login" row and, once closed, a "Logout" row.
// Failed sign-in attempts of existing accounts are shown as "Failed Login" (security).
require_once __DIR__ . '/pagination.php';

if (!function_exists('logsBrowserOs')) {
    function logsBrowserOs(?string $userAgent): string
    {
        $ua = (string) $userAgent;
        if ($ua === '') {
            return '—';
        }
        $browser = 'Other';
        foreach ([
            'Edg/' => 'Edge', 'OPR/' => 'Opera', 'Opera' => 'Opera', 'SamsungBrowser' => 'Samsung Internet',
            'Firefox/' => 'Firefox', 'FxiOS' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari',
        ] as $needle => $name) {
            if (stripos($ua, $needle) !== false) { $browser = $name; break; }
        }
        $os = 'Other';
        foreach ([
            'Windows' => 'Windows', 'iPhone' => 'iOS', 'iPad' => 'iPadOS', 'Android' => 'Android',
            'Mac OS X' => 'macOS', 'Macintosh' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux',
        ] as $needle => $name) {
            if (stripos($ua, $needle) !== false) { $os = $name; break; }
        }
        return $browser . ' / ' . $os;
    }
}

if (!function_exists('renderLogsPanel')) {
    /**
     * @param array $o roles (visible roles), user_id (restrict to one user or null), base (page URL),
     *                 fragment (e.g. '#logs-management'), show_role_filter (bool), title, subtitle
     */
    function renderLogsPanel(PDO $pdo, array $o): string
    {
        $roles = $o['roles'] ?? ['super_admin', 'admin', 'user'];
        $userId = $o['user_id'] ?? null;
        $base = $o['base'] ?? 'logs.php';
        $fragment = $o['fragment'] ?? '';
        $showRoleFilter = $o['show_role_filter'] ?? true;
        $roleNames = ['super_admin' => 'Super Admin', 'admin' => 'Admin', 'user' => 'User'];

        // ---- Filters (GET) ----
        $types = ['all' => 'Login & Security Logs', 'login' => 'Logins', 'logout' => 'Logouts', 'failed' => 'Failed Logins', 'activity' => 'Activity Logs'];
        $type = array_key_exists($_GET['log_type'] ?? '', $types) ? $_GET['log_type'] : 'all';
        $search = trim((string) ($_GET['log_q'] ?? ''));
        $search = mb_substr($search, 0, 100);
        $role = ($showRoleFilter && in_array($_GET['log_role'] ?? '', $roles, true)) ? $_GET['log_role'] : '';
        $isDate = static fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
        $from = $isDate($_GET['log_from'] ?? '') ? $_GET['log_from'] : '';
        $to = $isDate($_GET['log_to'] ?? '') ? $_GET['log_to'] : '';
        $perPageOptions = [10, 25, 50, 100];
        $requestedPerPage = (int) ($_GET['log_per_page'] ?? 10);
        $perPage = in_array($requestedPerPage, $perPageOptions, true) ? $requestedPerPage : 10;
        $page = max(1, (int) ($_GET['log_page'] ?? 1));

        // ---- Events (login, logout, failed login) ----
        $userCols = "u.id AS user_id, u.id_number, u.first_name, u.last_name, u.username, u.role, '' AS module, '' AS action_label, '' AS details";
        if ($type === 'activity') {
            // Activity logs: actions done by administrators (and password resets).
            $events = "
                SELECT 'activity' AS event_type, a.created_at AS event_at, a.created_at AS time_in, NULL AS time_out,
                       a.ip_address, a.user_agent, a.actor_id AS user_id, a.actor_id_number AS id_number,
                       a.actor_first_name AS first_name, a.actor_last_name AS last_name, a.actor_username AS username,
                       a.actor_role AS role, a.module, a.action_label, a.details
                FROM activity_logs a";
        } else {
        $events = "
            SELECT 'login' AS event_type, l.login_at AS event_at, l.login_at AS time_in, l.logout_at AS time_out,
                   l.ip_address, l.user_agent, $userCols
            FROM login_logs l JOIN users u ON u.id = l.user_id
            UNION ALL
            SELECT 'logout', l.logout_at, NULL, l.logout_at, l.ip_address, l.user_agent, $userCols
            FROM login_logs l JOIN users u ON u.id = l.user_id
            WHERE l.logout_at IS NOT NULL
            UNION ALL
            SELECT 'failed', a.attempt_time, a.attempt_time, NULL, a.ip_address, a.user_agent, $userCols
            FROM login_attempts a JOIN users u ON u.username = a.username
            WHERE a.success = 0";
        }

        $where = ['e.role IN (' . implode(', ', array_fill(0, count($roles), '?')) . ')'];
        $params = $roles;
        if ($userId !== null) { $where[] = 'e.user_id = ?'; $params[] = (int) $userId; }
        if ($type !== 'all' && $type !== 'activity') { $where[] = 'e.event_type = ?'; $params[] = $type; }
        if ($role !== '') { $where[] = 'e.role = ?'; $params[] = $role; }
        if ($from !== '') { $where[] = 'e.event_at >= ?'; $params[] = $from . ' 00:00:00'; }
        if ($to !== '') { $where[] = 'e.event_at <= ?'; $params[] = $to . ' 23:59:59'; }
        if ($search !== '') {
            $like = '%' . $search . '%';
            $where[] = "(e.username LIKE ? OR e.id_number LIKE ? OR CONCAT(e.first_name, ' ', e.last_name) LIKE ?
                         OR (CASE e.event_type WHEN 'login' THEN 'login' WHEN 'logout' THEN 'logout' WHEN 'failed' THEN 'failed login' ELSE e.action_label END) LIKE ?
                         OR e.module LIKE ? OR e.details LIKE ?)";
            array_push($params, $like, $like, $like, $like, $like, $like);
        }
        $whereSql = implode(' AND ', $where);

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM ($events) e WHERE $whereSql");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;

        $rowsStmt = $pdo->prepare("SELECT e.* FROM ($events) e WHERE $whereSql ORDER BY e.event_at DESC LIMIT $perPage OFFSET $offset");
        $rowsStmt->execute($params);
        $rows = $rowsStmt->fetchAll(PDO::FETCH_ASSOC);

        // ---- URLs ----
        $state = array_filter([
            'log_type' => $type !== 'all' ? $type : '',
            'log_q' => $search,
            'log_role' => $role,
            'log_from' => $from,
            'log_to' => $to,
            'log_per_page' => $perPage !== 10 ? (string) $perPage : '',
        ], static fn ($v) => $v !== '');
        $urlFor = static function (int $p) use ($base, $fragment, $state): string {
            $query = $state + ($p > 1 ? ['log_page' => $p] : []);
            return $base . ($query ? '?' . http_build_query($query) : '') . $fragment;
        };
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $fmtDate = static fn ($v) => $v ? date('M j, Y', strtotime($v)) : '';
        $fmtTime = static fn ($v) => $v ? date('g:i A', strtotime($v)) : '';
        $timeCell = static function ($v) use ($e, $fmtDate, $fmtTime): string {
            return $v ? '<span class="log-date">' . $e($fmtDate($v)) . '</span><span class="log-time">' . $e($fmtTime($v)) . '</span>' : '<span class="log-none">—</span>';
        };

        ob_start();
        ?>
        <div class="logs-v2">
            <div class="logs-v2-head">
                <div>
                    <h3><?php echo $e($o['title'] ?? 'Logs'); ?></h3>
                    <p><?php echo $e($o['subtitle'] ?? 'Review login and security records, and account activity.'); ?></p>
                </div>
                <span class="logs-v2-date"><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="currentColor" d="M7 2h2v2h6V2h2v2h3a1 1 0 0 1 1 1v15a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1h3V2zm12 8H5v9h14v-9zM5 6v2h14V6H5z"/></svg><?php echo $e(date('F j, Y')); ?></span>
            </div>

            <form method="get" action="<?php echo $e($base . $fragment); ?>" class="logs-v2-filters">
                <label class="lf-type">Log Type
                    <select name="log_type"><?php foreach ($types as $value => $label): ?><option value="<?php echo $e($value); ?>"<?php echo $type === $value ? ' selected' : ''; ?>><?php echo $e($label); ?></option><?php endforeach; ?></select>
                </label>
                <label class="lf-search">Search
                    <input type="search" name="log_q" value="<?php echo $e($search); ?>" placeholder="Search username, name, action...">
                </label>
                <?php if ($showRoleFilter): ?>
                <label class="lf-role">Role
                    <select name="log_role"><option value="">All Roles</option><?php foreach ($roles as $r): ?><option value="<?php echo $e($r); ?>"<?php echo $role === $r ? ' selected' : ''; ?>><?php echo $e($roleNames[$r] ?? $r); ?></option><?php endforeach; ?></select>
                </label>
                <?php endif; ?>
                <label class="lf-date">From Date<input type="date" name="log_from" value="<?php echo $e($from); ?>"></label>
                <label class="lf-date">To Date<input type="date" name="log_to" value="<?php echo $e($to); ?>"></label>
                <?php if ($perPage !== 10): ?><input type="hidden" name="log_per_page" value="<?php echo $perPage; ?>"><?php endif; ?>
                <div class="lf-actions">
                    <button type="submit" class="logs-v2-apply"><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="currentColor" d="M3 4h18l-7 8.5V19l-4 2v-8.5L3 4z"/></svg>Apply</button>
                    <a class="logs-v2-clear" href="<?php echo $e($base . $fragment); ?>"><span aria-hidden="true">&times;</span> Clear</a>
                </div>
            </form>

            <div class="table-wrap logs-v2-table-wrap">
                <table class="logs-table">
                    <thead><tr><th>User ID</th><th>Name</th><th>Role</th><th>Module</th><th>Action</th><th>Browser / OS</th><th>Time In</th><th>Time Out</th><th>IP Address</th><th>Details</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $row):
                        $isActivity = $row['event_type'] === 'activity';
                        $action = $isActivity ? $row['action_label'] : ['login' => 'Login', 'logout' => 'Logout', 'failed' => 'Failed Login'][$row['event_type']];
                        $details = $isActivity ? $row['details'] : [
                            'login' => $row['username'] . ' logged in successfully',
                            'logout' => 'User logged out',
                            'failed' => 'Failed login attempt for ' . $row['username'],
                        ][$row['event_type']];
                    ?>
                        <tr>
                            <td class="id-cell"><?php echo $e($row['id_number']); ?></td>
                            <td><?php echo $e(trim($row['first_name'] . ' ' . $row['last_name']) ?: $row['username']); ?></td>
                            <td><span class="log-role role-<?php echo $e($row['role']); ?>"><?php echo $e($roleNames[$row['role']] ?? $row['role']); ?></span></td>
                            <td class="id-cell"><?php echo $e($isActivity ? $row['module'] : 'Authentication'); ?></td>
                            <?php
                                $actionClass = 'action-' . $row['event_type'];
                                if ($isActivity) {
                                    $actionClass .= in_array($action, ['Reject', 'Block', 'Delete Account', 'Approve Delete', 'Request Delete'], true) ? ' tone-danger'
                                        : (in_array($action, ['Approve', 'Unblock', 'Create Account'], true) ? ' tone-success' : ' tone-info');
                                }
                            ?>
                            <td><span class="log-action <?php echo $e($actionClass); ?>"><?php echo $e($action); ?></span></td>
                            <td class="id-cell"><?php echo $e(logsBrowserOs($row['user_agent'])); ?></td>
                            <td><?php echo $row['event_type'] === 'logout' ? '<span class="log-none">—</span>' : $timeCell($row['time_in']); ?></td>
                            <td><?php
                                if ($row['event_type'] === 'login' && !$row['time_out']) {
                                    echo '<span class="log-active">Active</span>';
                                } elseif ($row['event_type'] === 'failed' || $isActivity) {
                                    echo '<span class="log-none">—</span>';
                                } else {
                                    echo $timeCell($row['time_out']);
                                }
                            ?></td>
                            <td class="id-cell"><?php
                                $ipShown = in_array($row['ip_address'], ['::1', '127.0.0.1'], true) ? '127.0.0.1' : (string) $row['ip_address'];
                                echo $ipShown === ''
                                    ? '<span class="log-none">—</span>'
                                    : '<code class="log-ip">' . $e($ipShown) . '</code>' . ($ipShown === '127.0.0.1' ? '<span class="log-ip-note">Localhost</span>' : '');
                            ?></td>
                            <td class="log-details"><?php echo $e($details); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?><tr class="table-empty"><td colspan="10">No logs found.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="logs-v2-footer">
                <p class="logs-v2-showing">Showing <strong><?php echo $total ? $offset + 1 : 0; ?></strong> to <strong><?php echo min($offset + $perPage, $total); ?></strong> of <strong><?php echo $total; ?></strong> entries</p>
                <form method="get" action="<?php echo $e($base . $fragment); ?>" class="logs-v2-perpage">
                    <?php foreach ($state as $key => $value): if ($key === 'log_per_page') continue; ?><input type="hidden" name="<?php echo $e($key); ?>" value="<?php echo $e($value); ?>"><?php endforeach; ?>
                    <label>Show
                        <select name="log_per_page" onchange="this.form.submit()"><?php foreach ($perPageOptions as $n): ?><option value="<?php echo $n; ?>"<?php echo $perPage === $n ? ' selected' : ''; ?>><?php echo $n; ?></option><?php endforeach; ?></select>
                    per page</label>
                    <noscript><button type="submit">Go</button></noscript>
                </form>
                <?php echo renderPagination($page, $pages, $urlFor); ?>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
