// Three-dots (kebab) menu for table "Actions" cells.
// UI only: the existing buttons/forms are moved (not copied) into a dropdown,
// so all their event handlers, confirm() prompts and form submissions keep working.
document.addEventListener('DOMContentLoaded', () => {
    const CELL_SELECTOR = [
        'td.actions',
        'td.administrator-actions',
        'td.request-actions',
        '#approval-management tbody td:has(> form)',
        '.seller-table td:has(> .table-action)'
    ].join(', ');

    const DOTS_ICON = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false">'
        + '<circle cx="12" cy="5" r="2" fill="currentColor"/>'
        + '<circle cx="12" cy="12" r="2" fill="currentColor"/>'
        + '<circle cx="12" cy="19" r="2" fill="currentColor"/></svg>';

    const menus = [];

    const positionMenu = (menu) => {
        const { toggle, list } = menu;
        const rect = toggle.getBoundingClientRect();
        const gap = 6;
        const bottomLimit = window.innerHeight - 62; // keep clear of the fixed footer
        let top = rect.bottom + gap;
        if (top + list.offsetHeight > bottomLimit) {
            top = Math.max(8, rect.top - gap - list.offsetHeight);
        }
        let left = rect.right - list.offsetWidth;
        left = Math.max(8, Math.min(left, window.innerWidth - list.offsetWidth - 8));
        list.style.top = `${top}px`;
        list.style.left = `${left}px`;
    };

    const updateEmptyState = (menu) => {
        const { list } = menu;
        let empty = list.querySelector(':scope > .row-menu-empty');
        const hasVisibleAction = [...list.children].some((child) => child !== empty && child.getClientRects().length > 0);
        if (!hasVisibleAction && !empty) {
            empty = document.createElement('p');
            empty.className = 'row-menu-empty';
            empty.textContent = 'No actions available';
            list.append(empty);
        } else if (empty) {
            empty.hidden = hasVisibleAction;
        }
    };

    const closeMenu = (menu) => {
        if (menu.list.hidden) return;
        menu.list.querySelectorAll('details.privilege-view[open]').forEach((details) => { details.open = false; });
        menu.list.hidden = true;
        menu.toggle.setAttribute('aria-expanded', 'false');
        menu.wrap.classList.remove('is-open');
    };

    const openMenu = (menu) => {
        menus.forEach((other) => { if (other !== menu) closeMenu(other); });
        menu.list.hidden = false;
        menu.toggle.setAttribute('aria-expanded', 'true');
        menu.wrap.classList.add('is-open');
        updateEmptyState(menu);
        positionMenu(menu);
    };

    // Pop-up forms (Edit, Delete request, ...) keep their menu open while in use.
    const hasOpenPopup = (menu) => !!menu.list.querySelector('details[open]:not(.privilege-view)');

    const enhanceCell = (cell) => {
        if (cell.dataset.rowMenu === '1') return;
        cell.dataset.rowMenu = '1';

        const wrap = document.createElement('div');
        wrap.className = 'row-menu';

        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'row-menu-toggle';
        toggle.setAttribute('aria-label', 'Show actions');
        toggle.setAttribute('aria-haspopup', 'true');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.innerHTML = DOTS_ICON;

        const list = document.createElement('div');
        list.className = 'row-menu-list';
        list.hidden = true;
        while (cell.firstChild) list.append(cell.firstChild);

        wrap.append(toggle, list);
        cell.append(wrap);

        const menu = { wrap, toggle, list };
        menus.push(menu);

        toggle.addEventListener('click', (event) => {
            event.stopPropagation();
            if (list.hidden) openMenu(menu); else closeMenu(menu);
        });
    };

    document.querySelectorAll(CELL_SELECTOR).forEach(enhanceCell);

    document.addEventListener('click', (event) => {
        menus.forEach((menu) => {
            if (!menu.wrap.contains(event.target) && !hasOpenPopup(menu)) closeMenu(menu);
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        menus.forEach((menu) => {
            if (!hasOpenPopup(menu)) {
                const wasOpen = !menu.list.hidden;
                closeMenu(menu);
                if (wasOpen) menu.toggle.focus();
            }
        });
    });

    const repositionOpenMenus = () => {
        menus.forEach((menu) => { if (!menu.list.hidden) positionMenu(menu); });
    };
    window.addEventListener('resize', repositionOpenMenus);
    window.addEventListener('scroll', repositionOpenMenus, true);

    // Close open menus when switching sidebar sections.
    document.querySelectorAll('[data-management-target], .seller-nav a').forEach((link) => {
        link.addEventListener('click', () => menus.forEach(closeMenu));
    });
});
