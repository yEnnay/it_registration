<?php
// Public site header — used only on the guest Home, Login and Register pages.
$__sitePage = basename($_SERVER['PHP_SELF']);
$__siteRegisterLocked = isset($__lockoutRemaining) && $__lockoutRemaining > 0;
?>
<header class="site-header">
    <a class="site-brand" href="index.php">
        <img src="images/logoyen.png" alt="BookSellers logo">
        <span>BookSellers</span>
    </a>
    <nav class="site-nav" aria-label="Main navigation">
        <a href="index.php"<?php echo $__sitePage === 'index.php' ? ' class="is-active" aria-current="page"' : ''; ?>>Home</a>
        <a href="login.php"<?php echo $__sitePage === 'login.php' ? ' class="is-active" aria-current="page"' : ''; ?>>Sign In</a>
        <?php if ($__siteRegisterLocked): ?>
            <a id="siteNavRegister" class="site-nav-cta is-disabled" aria-disabled="true" tabindex="-1">Get Started</a>
        <?php else: ?>
            <a id="siteNavRegister" class="site-nav-cta<?php echo $__sitePage === 'register.php' ? ' is-active' : ''; ?>" href="register.php"<?php echo $__sitePage === 'register.php' ? ' aria-current="page"' : ''; ?>>Get Started</a>
        <?php endif; ?>
    </nav>
</header>
<?php if ($__sitePage === 'index.php'): ?>
<!-- Sign In / Get Started open in a panel on the right side of the Home page. -->
<div class="auth-drawer" id="authDrawer" hidden>
    <div class="auth-drawer-backdrop" data-auth-close></div>
    <aside class="auth-drawer-panel" role="dialog" aria-modal="true" aria-label="Account">
        <button type="button" class="auth-drawer-close" data-auth-close aria-label="Close">&times;</button>
        <iframe class="auth-drawer-frame" id="authDrawerFrame" title="Sign in or register"></iframe>
    </aside>
</div>
<script>
(function () {
    var drawer = document.getElementById('authDrawer');
    var frame = document.getElementById('authDrawerFrame');
    if (!drawer || !frame) return;
    var formPages = ['login.php', 'register.php', 'forgot_password.php', 'change_password.php'];
    var pageOf = function (url) { return (url.split('?')[0].split('#')[0].split('/').pop() || 'index.php'); };

    function openDrawer(href) {
        drawer.hidden = false;
        drawer.classList.toggle('is-wide', pageOf(href) === 'register.php');
        frame.src = href;
        document.body.classList.add('auth-drawer-open');
        requestAnimationFrame(function () { drawer.classList.add('is-open'); });
    }
    function closeDrawer() {
        drawer.classList.remove('is-open');
        document.body.classList.remove('auth-drawer-open');
        setTimeout(function () { drawer.hidden = true; frame.removeAttribute('src'); }, 250);
    }

    // Sign In / Get Started links on the Home page open the panel instead of a new page.
    document.addEventListener('click', function (event) {
        var link = event.target.closest && event.target.closest('a[href]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey) return;
        var page = pageOf(link.getAttribute('href'));
        if (page === 'login.php' || page === 'register.php') {
            event.preventDefault();
            openDrawer(link.getAttribute('href'));
        }
    });
    drawer.querySelectorAll('[data-auth-close]').forEach(function (el) { el.addEventListener('click', closeDrawer); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && !drawer.hidden) closeDrawer(); });

    frame.addEventListener('load', function () {
        var win, doc;
        try { win = frame.contentWindow; doc = frame.contentDocument; } catch (e) { return; }
        if (!win || !doc || !frame.getAttribute('src')) return;
        var page = pageOf(win.location.pathname);
        // Signed in / registered: show the result in the whole window, not inside the panel.
        if (formPages.indexOf(page) === -1) {
            window.location.href = win.location.href;
            return;
        }
        drawer.classList.toggle('is-wide', page === 'register.php');
        // Links back to the Home page (the card's x, "Home") just close the panel.
        doc.addEventListener('click', function (event) {
            // A click on the empty, see-through area around the card closes the panel.
            if (event.target.closest && !event.target.closest('.form-container, .reset-flow .card, form, button, a, input, select, textarea, label')
                && (event.target === doc.body || event.target === doc.documentElement || event.target.classList.contains('container'))) {
                closeDrawer();
                return;
            }
            var link = event.target.closest && event.target.closest('a[href]');
            if (link && pageOf(link.getAttribute('href')) === 'index.php') {
                event.preventDefault();
                closeDrawer();
            }
        });
    });
})();
</script>
<?php endif; ?>
<?php if ($__sitePage === 'login.php'): ?>
<script>
// Keep the header's Register link in step with the existing login lockout state.
(function () {
    var src = document.getElementById('navRegister');
    var dst = document.getElementById('siteNavRegister');
    if (!src || !dst || !window.MutationObserver) return;
    function sync() {
        var locked = src.getAttribute('aria-disabled') === 'true' || !src.getAttribute('href');
        dst.classList.toggle('is-disabled', locked);
        if (locked) {
            dst.removeAttribute('href');
            dst.setAttribute('aria-disabled', 'true');
            dst.setAttribute('tabindex', '-1');
        } else {
            dst.setAttribute('href', 'register.php');
            dst.removeAttribute('aria-disabled');
            dst.removeAttribute('tabindex');
        }
    }
    sync();
    new MutationObserver(sync).observe(src, { attributes: true });
})();
</script>
<?php endif; ?>
