document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.request-details-cancel').forEach((button) => {
        button.addEventListener('click', () => button.closest('details')?.removeAttribute('open'));
    });

    const requestSecurityKey = () => new Promise((resolve) => {
        const overlay = document.createElement('div');
        overlay.className = 'security-key-overlay';
        overlay.innerHTML = `
            <div class="security-key-modal" role="dialog" aria-modal="true" aria-labelledby="security-key-title">
                <h3 id="security-key-title">Security verification</h3>
                <p>Enter your security key/password to continue:</p>
                <div class="security-key-field password-field">
                    <input type="password" class="security-key-input" autocomplete="current-password" autofocus>
                    <button type="button" class="security-key-toggle password-toggle" aria-label="Show password" title="Show password">
                        <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7 11-7 11-7-4-7-11-7zm0 12a5 5 0 1 1 0-10 5 5 0 0 1 0 10z" fill="currentColor"/></svg>
                    </button>
                </div>
                <div class="security-key-actions">
                    <button type="button" class="security-key-cancel">Cancel</button>
                    <button type="button" class="security-key-submit">Continue</button>
                </div>
            </div>`;
        document.body.append(overlay);

        const input = overlay.querySelector('.security-key-input');
        const finish = (value) => {
            overlay.remove();
            resolve(value);
        };
        overlay.querySelector('.security-key-cancel').addEventListener('click', () => finish(null));
        overlay.querySelector('.security-key-submit').addEventListener('click', () => finish(input.value));
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') finish(input.value);
            if (event.key === 'Escape') finish(null);
        });
        window.setTimeout(() => input.focus(), 0);
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.method.toLowerCase() !== 'post') return;
        if (form.elements.security_key || form.dataset.securityVerified === 'true') return;

        event.preventDefault();
        requestSecurityKey().then((securityKey) => {
        if (securityKey === null) {
            return;
        }

        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'security_key';
        input.value = securityKey;
        form.append(input);
        form.dataset.securityVerified = 'true';
        form.submit();
        });
    }, true);

    const links = document.querySelectorAll('[data-management-target]');
    const panels = document.querySelectorAll('[data-management-section]');
    const recordsTable = document.querySelector('.management-records-table');
    const accountSelector = document.querySelector('#accountSelector');
    const accountForm = document.querySelector('#accountProfileForm');
    const currentUserRole = document.querySelector('.admin-page')?.dataset.userRole;
    const notificationUser = document.querySelector('.nav-menu')?.dataset.notificationUser || 'guest';
    const notificationKey = (target) => `booksellers-notification-${notificationUser}-${target}`;

    // Sections whose badge is a "to-do" count (items still waiting for action):
    // the badge stays visible until every item is handled, even after the section is opened.
    const PENDING_TARGETS = ['administrator-management', 'registration-management', 'delete-request'];
    const isPendingTarget = (target) => PENDING_TARGETS.includes(target);

    const updateNotificationBadge = (link) => {
        const target = link.dataset.managementTarget;
        const badge = link.querySelector('.nav-badge');
        if (!badge) return;

        const count = Number(badge.dataset.notificationCount || badge.textContent || 0);
        if (isPendingTarget(target)) {
            badge.textContent = String(count);
            badge.hidden = count <= 0;
            return;
        }

        let seenCount = Number(localStorage.getItem(notificationKey(target)) || 0);
        if (seenCount > count) {
            // Items were removed since last visit: re-sync so new items are noticed again.
            seenCount = count;
            localStorage.setItem(notificationKey(target), String(count));
        }
        badge.textContent = String(count - seenCount);
        badge.hidden = count - seenCount <= 0;
    };

    links.forEach(updateNotificationBadge);

    const markNotificationRead = (target) => {
        if (isPendingTarget(target)) return; // to-do counts are cleared by handling the items
        const link = [...links].find((item) => item.dataset.managementTarget === target);
        const badge = link?.querySelector('.nav-badge');
        if (!badge) return;

        const count = Number(badge.dataset.notificationCount || badge.textContent || 0);
        localStorage.setItem(notificationKey(target), String(count));
        badge.hidden = true;
    };

    // Set a sidebar badge to a new total (creates the badge if needed) and pulse it when it grows.
    const setNavBadgeCount = (target, count) => {
        const link = [...links].find((item) => item.dataset.managementTarget === target);
        if (!link) return;
        let badge = link.querySelector('.nav-badge');
        if (!badge) {
            if (count <= 0) return;
            badge = document.createElement('span');
            badge.className = 'nav-badge';
            badge.hidden = true;
            link.append(badge);
        }
        const before = Number(badge.dataset.notificationCount || 0);
        const visibleBefore = badge.hidden ? 0 : Number(badge.textContent || 0);
        badge.dataset.notificationCount = String(count);
        badge.setAttribute('aria-label', `${count} notification${count === 1 ? '' : 's'}`);
        updateNotificationBadge(link);
        const visibleAfter = badge.hidden ? 0 : Number(badge.textContent || 0);
        if (count > before && visibleAfter > visibleBefore) {
            badge.classList.remove('is-new');
            void badge.offsetWidth; // restart the animation
            badge.classList.add('is-new');
        }
    };

    document.querySelectorAll('.rejection-notice').forEach((notice) => {
        window.setTimeout(() => notice.remove(), 4000);
    });

    const approvalEmptyCell = document.querySelector('#approval-management tbody tr td[colspan="5"]');
    if (approvalEmptyCell) {
        approvalEmptyCell.textContent = 'No pending users found for approval review.';
    }

    const adminEmployeeId = document.querySelector('#adminEmployeeId');
    adminEmployeeId?.addEventListener('input', () => {
        const digits = adminEmployeeId.value.replace(/\D/g, '').slice(0, 8);
        adminEmployeeId.value = digits.length > 4
            ? `${digits.slice(0, 4)}-${digits.slice(4)}`
            : digits;
    });

    const adminUsernameInput = document.querySelector('#adminCreateForm input[name="username"]');
    adminUsernameInput?.addEventListener('input', () => {
        const lettersAndDot = adminUsernameInput.value.replace(/[^A-Za-z.]/g, '');
        const sanitized = lettersAndDot.replace(/\.+/g, '.');
        adminUsernameInput.value = sanitized;
    });

    const createAccountTrigger = document.querySelector('#showAdminCreateForm');
    const createAccountForm = document.querySelector('#adminCreateForm');
    createAccountTrigger?.addEventListener('click', () => {
        if (!createAccountForm) return;
        createAccountForm.hidden = false;
        createAccountTrigger.setAttribute('aria-expanded', 'true');
        // Employee ID is auto-generated (read-only), so start typing at Username.
        createAccountForm.querySelector('input[name="username"]')?.focus();
    });

    // Cancel: close the Create Account form and bring back the "Create Account" button.
    document.querySelector('#cancelAdminCreateForm')?.addEventListener('click', () => {
        if (!createAccountForm || !createAccountTrigger) return;
        createAccountForm.reset();
        createAccountForm.hidden = true;
        createAccountTrigger.hidden = false;
        createAccountTrigger.setAttribute('aria-expanded', 'false');
        createAccountTrigger.focus();
    });

    // Popup: clicking the dark backdrop or pressing Esc works like Cancel.
    document.querySelector('#adminCreateModal')?.addEventListener('mousedown', (event) => {
        if (event.target.id === 'adminCreateModal') document.querySelector('#cancelAdminCreateForm')?.click();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && createAccountForm && !createAccountForm.hidden) {
            document.querySelector('#cancelAdminCreateForm')?.click();
        }
    });

    document.querySelectorAll('input[name="approval_month"], input[name="log_month"]').forEach((monthInput) => {
        monthInput.closest('label')?.remove();
    });

    const privilegesByRole = {
        super_admin: [
            'Manage Users', 'Manage Admins', 'Change User Roles', 'Approve Registrations',
            'Reject Registrations', 'Create Admin Accounts', 'Delete Accounts',
            'Manage System', 'View All Logs'
        ],
        admin: [
            'Manage Users', 'View Users', 'Update User Status', 'Update User Info',
            'Approve Registrations', 'Manage Users'
        ],
        user: [
            'Request Account Deletion', 'View Own Profile', 'Change Own Password'
        ]
    };

    document.querySelectorAll('.privilege-action').forEach((privilegeForm) => {
        const roleSelect = privilegeForm.querySelector('select[name="role"]');
        const saveButton = privilegeForm.querySelector('button');
        if (!roleSelect || !saveButton) return;

        const privilegeMenu = document.createElement('details');
        privilegeMenu.className = 'privilege-view';
        const menuSummary = document.createElement('summary');
        menuSummary.textContent = 'View privilege';
        const privilegePopup = document.createElement('div');
        privilegePopup.className = 'privilege-popup';
        const privilegeList = document.createElement('ul');

        const updatePrivilegeList = () => {
            privilegeList.replaceChildren();
            const privileges = privilegesByRole[roleSelect.value] || [];
            privileges.forEach((privilege, index) => {
                const item = document.createElement('li');
                if (roleSelect.value === 'admin') {
                    const label = document.createElement('label');
                    const checkbox = document.createElement('input');
                    checkbox.type = 'checkbox';
                    checkbox.checked = true;
                    checkbox.name = `admin_privilege_${index}`;
                    checkbox.value = privilege;
                    label.append(checkbox, document.createTextNode(privilege));
                    item.append(label);
                } else {
                    item.textContent = `✔ ${privilege}`;
                }
                privilegeList.append(item);
            });
        };

        updatePrivilegeList();
        roleSelect.addEventListener('change', updatePrivilegeList);
        privilegePopup.append(privilegeList, saveButton);
        privilegeMenu.append(menuSummary, privilegePopup);
        privilegeForm.append(privilegeMenu);
    });

    const managementRecordsTable = document.querySelector('.management-records-table table');
    const privilegeGroups = document.createElement('div');
    if (managementRecordsTable) {
        privilegeGroups.className = 'privilege-groups management-item';
        privilegeGroups.dataset.managementItem = 'privilege-management';
        const rows = [...managementRecordsTable.querySelectorAll('tbody tr.management-item')];
        [
            ['Administrators', ['admin', 'super_admin']],
            ['Users', ['user']]
        ].forEach(([title, roles]) => {
            const groupRows = rows.filter((row) => roles.includes(row.dataset.accountRole));
            if (!groupRows.length) return;

            const group = document.createElement('section');
            group.className = 'privilege-group';
            const heading = document.createElement('h4');
            heading.textContent = title;
            const table = managementRecordsTable.cloneNode(false);
            const body = document.createElement('tbody');
            groupRows.forEach((row) => {
                const rowClone = row.cloneNode(true);
                const actions = rowClone.querySelector('.actions');
                const privilegeForm = actions?.querySelector('.privilege-action');
                if (actions && privilegeForm) {
                    [...actions.children].forEach((action) => {
                        if (action !== privilegeForm) action.remove();
                    });
                    if (title === 'Users') {
                        privilegeForm.querySelector('label')?.remove();
                        privilegeForm.querySelector('.privilege-popup button')?.remove();
                    }
                }
                body.append(rowClone);
            });
            table.append(managementRecordsTable.querySelector('thead').cloneNode(true), body);
            group.append(heading, table);
            privilegeGroups.append(group);
        });
        managementRecordsTable.closest('.management-records-table').append(privilegeGroups);
    }

    document.querySelectorAll('.edit-action > form, .administrator-actions details > form').forEach((editForm) => {
        if (editForm.closest('.edit-action') && !editForm.elements.email) {
            const emailField = document.createElement('label');
            emailField.textContent = 'Email';
            const emailInput = document.createElement('input');
            emailInput.type = 'email';
            emailInput.name = 'email';
            emailInput.placeholder = 'Email address';
            emailField.append(emailInput);
            editForm.insertBefore(emailField, editForm.querySelector('button'));
        }

        const cancelButton = document.createElement('button');
        cancelButton.type = 'button';
        cancelButton.className = 'cancel-edit';
        cancelButton.textContent = 'Cancel';
        cancelButton.addEventListener('click', () => {
            editForm.closest('details').open = false;
        });
        editForm.append(cancelButton);
    });

    const enhanceDeleteRequestForm = (form) => {
        const reasonInput = form.querySelector('input[name="reason"]');
        const submitButton = form.querySelector('button');
        if (!reasonInput || !submitButton) return;

        const requestMenu = document.createElement('details');
        requestMenu.className = 'delete-request-menu';
        const requestSummary = document.createElement('summary');
        requestSummary.textContent = 'Request delete';
        const requestPanel = document.createElement('div');
        requestPanel.className = 'delete-request-panel';
        const reasonLabel = document.createElement('label');
        reasonLabel.textContent = 'Reason';
        const reasonTextarea = document.createElement('textarea');
        reasonTextarea.name = 'reason';
        reasonTextarea.required = true;
        reasonTextarea.placeholder = 'Enter your reason...';
        reasonTextarea.value = reasonInput.value;
        reasonInput.replaceWith(reasonTextarea);
        reasonLabel.append(reasonTextarea);
        submitButton.textContent = 'Send request';
        const cancelButton = document.createElement('button');
        cancelButton.type = 'button';
        cancelButton.textContent = 'Cancel';
        cancelButton.className = 'cancel-request';
        cancelButton.addEventListener('click', () => {
            reasonTextarea.value = '';
            requestMenu.open = false;
        });
        reasonLabel.append(submitButton, cancelButton);
        requestPanel.append(reasonLabel);
        requestMenu.append(requestSummary, requestPanel);
        form.append(requestMenu);
    };

    document.querySelectorAll('.delete-action input[name="reason"]').forEach((reasonInput) => {
        const form = reasonInput.closest('form');
        if (form) enhanceDeleteRequestForm(form);
    });
    if (accountForm && !accountForm.elements.email) {
        const genderField = accountForm.elements.gender?.closest('label');
        const emailField = document.createElement('label');
        emailField.innerHTML = 'Email<input type="email" name="email" required>';
        genderField?.after(emailField);
    }

    const fillAccountForm = () => {
        const selected = accountSelector?.selectedOptions[0];
        if (!selected || !accountForm) return;
        const account = JSON.parse(selected.dataset.account);
        Object.entries(account).forEach(([field, value]) => {
            const input = accountForm.elements[field];
            if (input && field !== 'id') input.value = value ?? '';
        });
    };

    accountSelector?.addEventListener('change', fillAccountForm);
    fillAccountForm();

    let activeManagementTarget = '';
    const showSection = (target, markAsRead = true) => {
        activeManagementTarget = target;
        if (markAsRead) markNotificationRead(target);
        panels.forEach((panel) => {
            const sections = panel.dataset.managementSection.split(' ');
            panel.hidden = !sections.includes(target);
        });

        document.querySelectorAll('[data-management-item]').forEach((item) => {
            const sections = item.dataset.managementItem.split(' ');
            item.hidden = !sections.includes(target);
        });

        if (target === 'registration-management') {
            const registrationRows = document.querySelectorAll('.management-records-table tbody tr.management-item');
            registrationRows.forEach((row) => {
                // Only new user registrations waiting for Approve / Reject; blocked accounts
                // are handled in User Management and Administrator Management.
                // data-status holds the real account status (the pill may show a pending delete request).
                const pill = row.cells[4]?.querySelector('.status-pill');
                const status = (pill?.dataset.status || row.cells[4]?.textContent || '').trim().toLowerCase();
                row.hidden = status !== 'pending' || row.dataset.accountRole !== 'user';
            });

            const recordsBody = document.querySelector('.management-records-table tbody');
            const emptyRow = recordsBody?.querySelector('.registration-empty-state');
            const hasPendingUsers = [...registrationRows].some((row) => !row.hidden);
            if (recordsBody) {
                if (!hasPendingUsers && !emptyRow) {
                    const newEmptyRow = document.createElement('tr');
                    newEmptyRow.className = 'registration-empty-state';
                    newEmptyRow.innerHTML = '<td colspan="6">No pending users found for approval review.</td>';
                    recordsBody.append(newEmptyRow);
                } else if (emptyRow) {
                    emptyRow.hidden = hasPendingUsers;
                }
            }
        } else {
            const emptyRow = document.querySelector('.registration-empty-state');
            if (emptyRow) emptyRow.hidden = true;
        }

        document.querySelectorAll('.delete-request-menu > summary').forEach((summary) => {
            summary.textContent = target === 'user-management' ? 'Delete' : 'Request delete';
        });

        if (target === 'delete-request' && currentUserRole === 'super_admin') {
            document.querySelector('[data-management-section="delete-request"]')?.removeAttribute('hidden');
        }

        if (currentUserRole === 'super_admin') {
            document.querySelectorAll('.delete-action > button').forEach((button) => {
                button.textContent = target === 'delete-request' ? 'Request delete' : 'Delete';
            });
        }

        if (recordsTable) {
            recordsTable.hidden = currentUserRole === 'super_admin' && target === 'delete-request';
            const recordsPanel = recordsTable.closest('.management-panel');
            if (recordsPanel && currentUserRole === 'super_admin' && target === 'delete-request') {
                recordsPanel.hidden = true;
            }
        }

        if (privilegeGroups) {
            privilegeGroups.hidden = target !== 'privilege-management';
            managementRecordsTable.hidden = target === 'privilege-management';
        }

        links.forEach((link) => {
            link.classList.toggle('active', link.dataset.managementTarget === target);
        });
    };

    links.forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            const target = link.dataset.managementTarget;
            history.replaceState(null, '', `admin.php#${target}`);
            showSection(target);
        });
    });

    document.querySelectorAll('a[href*="#approval-management&"], a[href*="#logs-management&"]').forEach((link) => {
        link.addEventListener('click', (event) => {
            const hash = link.href.split('#')[1] || '';
            const parts = hash.split('&');
            event.preventDefault();
            window.location.href = `admin.php?${parts.slice(1).join('&')}#${parts[0]}`;
        });
    });

    const initialTarget = window.location.hash.slice(1).split('&')[0];
    const requestSent = [...document.querySelectorAll('.notice.success')]
        .some((notice) => notice.textContent.includes('Delete request sent'));
    const initialSectionTarget = requestSent ? 'delete-request' : initialTarget;
    showSection([...links].some((link) => link.dataset.managementTarget === initialSectionTarget)
        ? initialSectionTarget
        : links[0]?.dataset.managementTarget, false);

    if (currentUserRole === 'admin') {
        const syncDeleteRequestStatus = async () => {
            if (document.hidden) return;
            try {
                const response = await fetch('php/check_delete_request_status.php', { cache: 'no-store' });
                if (!response.ok) return;
                const status = await response.json();
                const pendingUserIds = new Set(status.pending_user_ids.map(String));

                document.querySelectorAll('.management-records-table > table > tbody > tr[data-account-id]').forEach((row) => {
                    if (row.dataset.accountRole !== 'user') return;
                    const actions = row.querySelector('.actions');
                    if (!actions) return;

                    const userId = row.dataset.accountId;
                    const isPending = pendingUserIds.has(userId);
                    const pendingButton = actions.querySelector('.request-pending');
                    const requestForm = actions.querySelector('.delete-action');

                    // Status pill: "pending" while the delete request waits; once the super admin
                    // approves (account deleted) or rejects it, reload to show the real result.
                    const pill = row.cells[4]?.querySelector('.status-pill');
                    if (pill) {
                        const wasPending = pill.classList.contains('delete-pending-pill');
                        if (wasPending && !isPending) {
                            window.location.reload();
                            return;
                        }
                        if (isPending && !wasPending) {
                            pill.className = 'status-pill status-pending delete-pending-pill';
                            pill.title = 'Delete request waiting for super administrator approval';
                            pill.textContent = 'pending';
                        }
                    }

                    if (isPending && requestForm) {
                        const button = document.createElement('button');
                        button.className = 'request-pending management-item';
                        button.type = 'button';
                        button.disabled = true;
                        button.dataset.managementItem = 'user-management delete-request';
                        button.textContent = 'Pending';
                        button.hidden = !button.dataset.managementItem.split(' ').includes(activeManagementTarget);
                        requestForm.replaceWith(button);
                    } else if (!isPending && pendingButton) {
                        const form = document.createElement('form');
                        form.className = 'delete-action management-item';
                        form.dataset.managementItem = 'user-management delete-request';
                        form.method = 'post';
                        form.setAttribute('onsubmit', "return confirm('Send this delete request to the super administrator?');");

                        const actionInput = document.createElement('input');
                        actionInput.type = 'hidden';
                        actionInput.name = 'action';
                        actionInput.value = 'delete';
                        const userInput = document.createElement('input');
                        userInput.type = 'hidden';
                        userInput.name = 'user_id';
                        userInput.value = userId;
                        const reasonInput = document.createElement('input');
                        reasonInput.name = 'reason';
                        reasonInput.setAttribute('aria-label', 'Delete reason');
                        reasonInput.placeholder = 'Reason';
                        reasonInput.required = true;
                        const button = document.createElement('button');
                        button.className = 'danger';
                        button.textContent = 'Request delete';

                        form.append(actionInput, userInput, reasonInput, button);
                        form.hidden = !form.dataset.managementItem.split(' ').includes(activeManagementTarget);
                        pendingButton.replaceWith(form);
                        enhanceDeleteRequestForm(form);
                    }
                });

                const userManagementLink = [...links].find((link) => link.dataset.managementTarget === 'user-management');
                if (userManagementLink) {
                    let badge = userManagementLink.querySelector('.nav-badge');
                    const count = Number(status.user_management_count || 0);
                    if (!badge && count > 0) {
                        badge = document.createElement('span');
                        badge.className = 'nav-badge';
                        userManagementLink.append(badge);
                    }
                    if (badge) {
                        badge.dataset.notificationCount = String(count);
                        badge.setAttribute('aria-label', `${count} notification${count === 1 ? '' : 's'}`);
                        let seenCount = Number(localStorage.getItem(notificationKey('user-management')) || 0);
                        if (seenCount > count) {
                            seenCount = count;
                            localStorage.setItem(notificationKey('user-management'), String(count));
                        }
                        badge.textContent = String(Math.max(0, count - seenCount));
                        badge.hidden = count <= seenCount;
                    }
                }
            } catch {
                return;
            }
        };

        void syncDeleteRequestStatus();
        window.setInterval(syncDeleteRequestStatus, 3000);
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) void syncDeleteRequestStatus();
        });
    }

    // Live sidebar notifications: new registrations, delete requests, admin setups, logs, ...
    const syncNavCounts = async () => {
        if (document.hidden) return;
        try {
            const response = await fetch('php/nav_counts.php', { cache: 'no-store' });
            if (!response.ok) return;
            const data = await response.json();
            Object.entries(data.counts || {}).forEach(([target, count]) => {
                setNavBadgeCount(target, Number(count) || 0);
                if (target === activeManagementTarget && !isPendingTarget(target)) {
                    markNotificationRead(target); // already looking at it
                }
            });
        } catch {
            // Network hiccup: try again on the next tick.
        }
    };

    if (links.length) {
        window.setInterval(syncNavCounts, 5000);
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) void syncNavCounts();
        });
    }
});


// ------------------ Role & Privileges popup ------------------
// The "Role & Privileges" button in Privilege Management opens this popup.
// Saving it submits the row's existing privilege form, so the role is applied right away.
(() => {
    const ADMIN_PRIVILEGES = [
        'Manage registrations (approve, reject)',
        'Update account info (admin & customer)',
        'Request account deletion (sent to super admin for approval)',
        'Block/Unblock customer accounts',
        'Reset user passwords'
    ];
    // Super Admin privileges that can be added to an Admin (unticked by default).
    const EXTRA_ADMIN_PRIVILEGES = [
        'Create accounts',
        'Delete accounts directly (no super admin approval)',
        'Block/Unblock all account roles'
    ];
    const SUPER_ADMIN_PRIVILEGES = [
        'Can Create Account', 'Can Manage Registrations', 'Can Manage Account Info',
        'Can Block/Unblock all account roles', 'Can Reset Password', 'Can Delete'
    ];
    const USER_PRIVILEGES = ['Can Request Account Deletion', 'Can View Own Profile', 'Can Change Own Password'];

    let overlay = null;

    const close = () => {
        overlay?.remove();
        overlay = null;
    };

    const storedPrivileges = (form) => {
        try {
            const list = JSON.parse(form.dataset.privileges || 'null');
            return Array.isArray(list) ? list : null;
        } catch (e) {
            return null;
        }
    };

    const open = (form) => {
        close();
        const formSelect = form.querySelector('select[name="role"]');
        const accountRole = form.dataset.accountRole || 'user';
        const canChange = accountRole !== 'user' && !!formSelect;
        const saved = storedPrivileges(form);

        overlay = document.createElement('div');
        overlay.className = 'privilege-modal-overlay';
        overlay.innerHTML = `
            <div class="privilege-modal" role="dialog" aria-modal="true" aria-labelledby="privilegeModalTitle">
                <div class="privilege-modal-header">
                    <div>
                        <h4 id="privilegeModalTitle">Role &amp; Privileges</h4>
                        <p class="privilege-modal-account"></p>
                    </div>
                    <button type="button" class="privilege-modal-close" aria-label="Close">&times;</button>
                </div>
                <div class="privilege-modal-body">
                    <p class="privilege-modal-sub">${canChange
                        ? 'Set the account’s role, then choose what it is allowed to do. Requires your security key.'
                        : 'Customer accounts use the default privileges below.'}</p>
                    <label class="privilege-field-label" for="privilegeModalRole">Role</label>
                    ${canChange ? '' : '<p class="privilege-role-static">User</p>'}
                    <select id="privilegeModalRole" class="privilege-modal-role" ${canChange ? '' : 'disabled hidden'}>
                        ${canChange
                            ? '<option value="admin">Admin</option><option value="super_admin">Super Admin</option>'
                            : '<option value="user">User</option>'}
                    </select>
                    <p class="privilege-modal-hint"></p>
                    <p class="privilege-field-label">Privileges</p>
                    <div class="privilege-list"></div>
                </div>
                <div class="privilege-modal-actions">
                    <button type="button" class="privilege-modal-cancel">${canChange ? 'Cancel' : 'Close'}</button>
                    ${canChange ? '<button type="button" class="privilege-modal-save">Save Changes</button>' : ''}
                </div>
            </div>`;
        overlay.querySelector('.privilege-modal-account').textContent = form.dataset.accountName || '';

        const roleSelect = overlay.querySelector('.privilege-modal-role');
        if (canChange) roleSelect.value = accountRole === 'super_admin' ? 'super_admin' : 'admin';
        const list = overlay.querySelector('.privilege-list');
        const hint = overlay.querySelector('.privilege-modal-hint');

        const render = () => {
            const role = roleSelect.value;
            list.replaceChildren();
            hint.textContent = role === 'admin' ? 'Default Admin privileges are always included. Tick any privileges to add.' : '';
            hint.hidden = role !== 'admin';
            if (role === 'admin') {
                const keepSaved = accountRole === 'admin' && saved;
                // Default Admin privileges are always included (locked); only the Super Admin extras can be toggled.
                const addChecks = (privileges, locked) => privileges.forEach((privilege) => {
                    if (locked) {
                        // Default privileges: shown as a ✓ list, the same as the Super Admin role (the server always saves them).
                        const item = document.createElement('div');
                        item.className = 'privilege-included';
                        item.textContent = privilege;
                        list.append(item);
                        return;
                    }
                    const label = document.createElement('label');
                    label.className = locked ? 'privilege-check is-locked' : 'privilege-check';
                    const box = document.createElement('input');
                    box.type = 'checkbox';
                    box.value = privilege;
                    box.checked = locked ? true : !!(keepSaved && saved.includes(privilege));
                    box.disabled = locked;
                    const text = document.createElement('span');
                    text.textContent = privilege;
                    label.append(box, text);
                    list.append(label);
                });
                addChecks(ADMIN_PRIVILEGES, true);
                const extraTitle = document.createElement('p');
                extraTitle.className = 'privilege-extra-title';
                extraTitle.textContent = 'Add privileges';
                list.append(extraTitle);
                addChecks(EXTRA_ADMIN_PRIVILEGES, false);
            } else {
                (role === 'super_admin' ? SUPER_ADMIN_PRIVILEGES : USER_PRIVILEGES).forEach((privilege) => {
                    const item = document.createElement('div');
                    item.className = 'privilege-included';
                    item.textContent = privilege;
                    list.append(item);
                });
            }
        };
        render();
        roleSelect.addEventListener('change', render);

        overlay.querySelector('.privilege-modal-close').addEventListener('click', close);
        overlay.querySelector('.privilege-modal-cancel').addEventListener('click', close);
        overlay.addEventListener('mousedown', (event) => { if (event.target === overlay) close(); });
        overlay.querySelector('.privilege-modal-save')?.addEventListener('click', () => {
            form.querySelectorAll('input[name="privileges[]"], input[name="privileges_submitted"]').forEach((input) => input.remove());
            formSelect.value = roleSelect.value;
            if (roleSelect.value === 'admin') {
                const marker = document.createElement('input');
                marker.type = 'hidden';
                marker.name = 'privileges_submitted';
                marker.value = '1';
                form.append(marker);
                list.querySelectorAll('input:checked, input:disabled').forEach((box) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'privileges[]';
                    input.value = box.value;
                    form.append(input);
                });
            }
            close();
            if (typeof form.requestSubmit === 'function') form.requestSubmit();
            else form.submit();
        });

        document.body.append(overlay);
        (canChange ? roleSelect : overlay.querySelector('.privilege-modal-cancel')).focus();
    };

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest?.('.privilege-action .privilege-open, .privilege-action .privilege-view > summary');
        if (!trigger) return;
        event.preventDefault();
        open(trigger.closest('.privilege-action'));
    }, true);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && overlay) close();
    });
})();
// ------------------ Auto-hide flash notifications ------------------
// "Account status updated." and similar messages fade out after 4 seconds.
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.admin-page > .notice.success, .admin-page > .notice.error').forEach((notice) => {
        window.setTimeout(() => {
            notice.classList.add('is-hiding');
            window.setTimeout(() => notice.remove(), 400);
        }, 4000);
    });
});

// Create Account: only 2 super administrators are allowed. Choosing "Super administrator"
// when the limit is reached shows the error right away and the account cannot be created.
document.addEventListener('DOMContentLoaded', () => {
    const roleSelect = document.getElementById('adminRole');
    const limitError = document.getElementById('superAdminLimitError');
    const createForm = document.getElementById('adminCreateForm');
    if (!roleSelect || !limitError || !createForm) return;
    const submitButton = createForm.querySelector('button:not([type="button"])');
    const limitReached = () => roleSelect.dataset.superAdminFull === '1' && roleSelect.value === 'super_admin';
    const update = () => {
        const blocked = limitReached();
        limitError.hidden = !blocked;
        roleSelect.classList.toggle('is-invalid', blocked);
        if (submitButton) submitButton.disabled = blocked;
    };
    roleSelect.addEventListener('change', update);
    createForm.addEventListener('reset', () => window.setTimeout(update, 0));
    // Runs before the security key prompt, so the request never starts.
    window.addEventListener('submit', (event) => {
        if (event.target !== createForm || !limitReached()) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        update();
    }, true);
    update();
});
