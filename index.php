<?php
// Prevent caching
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

require_once 'php/config.php';
$currentUser = getCurrentUser($pdo);

if (isLoggedIn() && hasRole($currentUser, ['super_admin', 'admin'])) {
    header('Location: admin.php');
    exit;
}

if (isLoggedIn()) {
    require_once 'php/header.php';
} else {
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BookSellers</title>
    <link rel="stylesheet" href="css/index.css?v=<?php echo filemtime(__DIR__ . '/css/index.css'); ?>">
    <link rel="stylesheet" href="css/site_chrome.css?v=<?php echo filemtime(__DIR__ . '/css/site_chrome.css'); ?>">
</head>
<body>
<?php require 'php/site_header.php'; ?>
<?php } ?>

<section class="hero<?php echo isLoggedIn() ? '' : ' home-hero'; ?>">
    <?php if (isLoggedIn()): ?>
        <div class="seller-shell">
            <aside class="seller-sidebar">
                <div class="seller-brand"><span class="brand-mark">B</span><span>BookSellers</span></div>
                <p class="sidebar-caption">Seller workspace</p>
                <nav class="seller-nav" aria-label="Seller navigation" data-notification-user="<?php echo (int) $currentUser['id']; ?>">
                    <a class="active" href="#overview">Dashboard</a>
                    <a href="#books">My Books</a>
                    <a href="#orders" data-notification-target="orders">Orders <span class="nav-count" data-notification-count="4">4</span></a>
                    <a href="#inventory">Inventory</a>
                    <a href="#analytics">Sales &amp; Analytics</a>
                    <a href="#reviews">Customer Reviews</a>
                    <a href="#store-profile">Store Profile</a>
                    <a href="#promotions">Promotions</a>
                    <a href="#messages" data-notification-target="messages">Messages <span class="nav-count" data-notification-count="3">3</span></a>
                    <a href="logs.php">Logs</a>
                </nav>
            </aside>

            <div class="seller-main dashboard-workspace">
                <header class="seller-topbar">
                    <div><p class="eyebrow"><?php echo htmlspecialchars(date('l, F j, Y')); ?></p><h2>Good morning, <?php echo htmlspecialchars($currentUser['first_name']); ?>.</h2></div>
                    <details class="seller-user"><summary><span class="avatar"><?php echo htmlspecialchars(strtoupper(substr($currentUser['first_name'], 0, 1))); ?></span><span><?php echo htmlspecialchars($currentUser['first_name'] . ' ' . $currentUser['last_name']); ?></span><span class="user-menu-arrow">&#9662;</span></summary><div class="user-menu"><a href="logout.php" onclick="return confirmLogout();">Sign out</a></div></details>
                </header>

                <section id="overview" class="dashboard-section overview-section">
                    <div class="section-heading"><div><p class="eyebrow">Store pulse</p><h3>Dashboard</h3></div><button class="outline-button" type="button">Download report</button></div>
                    <div class="metric-grid">
                        <article class="metric-card accent"><span>Total Sales</span><strong>PHP 48,920</strong><small>+12.8% this month</small></article>
                        <article class="metric-card"><span>Total Orders</span><strong>128</strong><small>18 new this week</small></article>
                        <article class="metric-card"><span>Total Books</span><strong>64</strong><small>6 added this month</small></article>
                        <article class="metric-card"><span>Available Stock</span><strong>1,248</strong><small>Across all titles</small></article>
                        <article class="metric-card"><span>Pending Orders</span><strong>12</strong><small class="warning-text">Needs attention</small></article>
                        <article class="metric-card"><span>Completed Orders</span><strong>109</strong><small>94% completion rate</small></article>
                    </div>
                    <div class="overview-grid">
                        <article class="data-panel sales-chart"><div class="panel-heading"><div><h4>Sales Overview</h4><p>Revenue performance over the last 7 days</p></div><select aria-label="Sales period"><option>This week</option><option>This month</option></select></div><div class="chart-bars" aria-label="Sales chart"><span style="height:42%"><i>Mon</i></span><span style="height:58%"><i>Tue</i></span><span style="height:49%"><i>Wed</i></span><span style="height:76%"><i>Thu</i></span><span style="height:64%"><i>Fri</i></span><span style="height:88%"><i>Sat</i></span><span style="height:70%"><i>Sun</i></span></div></article>
                        <article class="data-panel"><div class="panel-heading"><div><h4>Best-Selling Books</h4><p>Top titles by units sold</p></div></div><ol class="rank-list"><li><span class="rank-number">01</span><span><b>The Midnight Library</b><small>42 copies sold</small></span><strong>PHP 8,400</strong></li><li><span class="rank-number">02</span><span><b>Atomic Habits</b><small>31 copies sold</small></span><strong>PHP 6,820</strong></li><li><span class="rank-number">03</span><span><b>Ikigai</b><small>24 copies sold</small></span><strong>PHP 4,560</strong></li></ol></article>
                    </div>
                    <article class="data-panel recent-panel"><div class="panel-heading"><div><h4>Recent Orders</h4><p>Your latest customer activity</p></div><a href="#orders" class="text-link">View all orders</a></div><div class="table-scroll"><table class="seller-table"><thead><tr><th>Order ID</th><th>Customer</th><th>Book</th><th>Total</th><th>Status</th></tr></thead><tbody><tr><td>#BS-1048</td><td>Maria Santos</td><td>The Midnight Library</td><td>PHP 1,200</td><td><span class="status delivered">Delivered</span></td></tr><tr><td>#BS-1047</td><td>Juan Dela Cruz</td><td>Atomic Habits</td><td>PHP 680</td><td><span class="status pending">Pending</span></td></tr><tr><td>#BS-1046</td><td>Ana Reyes</td><td>Ikigai</td><td>PHP 570</td><td><span class="status preparing">Preparing</span></td></tr></tbody></table></div></article>
                </section>

                <section id="books" class="dashboard-section"><div class="section-heading"><div><p class="eyebrow">Catalog</p><h3>My Books</h3></div><a class="primary-button" href="#add-book">+ Add New Book</a></div><article class="data-panel"><div class="toolbar"><input type="search" placeholder="Search books..." aria-label="Search books"><select aria-label="Filter book category"><option>All categories</option><option>Fiction</option><option>Self-help</option></select><select aria-label="Filter book status"><option>All status</option><option>Published</option><option>Draft</option></select></div><div class="table-scroll"><table class="seller-table books-table"><thead><tr><th>Book</th><th>Author</th><th>Category</th><th>Price</th><th>Stock</th><th>Rating</th><th>Status</th><th>Date Added</th><th>Actions</th></tr></thead><tbody><tr><td><span class="book-cover cover-one">ML</span><b>The Midnight Library</b></td><td>Matt Haig</td><td>Fiction</td><td>PHP 600</td><td>24</td><td>5.0</td><td><span class="status published">Published</span></td><td>Aug 20, 2026</td><td><button class="table-action">Edit</button><button class="table-action danger-text">Delete</button></td></tr><tr><td><span class="book-cover cover-two">AH</span><b>Atomic Habits</b></td><td>James Clear</td><td>Self-help</td><td>PHP 680</td><td>8</td><td>4.8</td><td><span class="status published">Published</span></td><td>Aug 14, 2026</td><td><button class="table-action">Edit</button><button class="table-action danger-text">Delete</button></td></tr></tbody></table></div></article></section>

                <section id="add-book" class="dashboard-section"><div class="section-heading"><div><p class="eyebrow">Catalog</p><h3>Add New Book</h3></div></div><form class="data-panel book-form"><label>Book Cover<input type="file" accept="image/*"></label><label>Book Title<input required placeholder="Enter book title"></label><label>Author<input required placeholder="Author name"></label><label>ISBN<input placeholder="ISBN number"></label><label>Category<select><option>Choose category</option><option>Fiction</option><option>Self-help</option><option>Academic</option></select></label><label>Description<textarea rows="3" placeholder="Tell customers about this book"></textarea></label><label>Price<input type="number" min="0" step="0.01" placeholder="0.00"></label><label>Stock Quantity<input type="number" min="0" placeholder="0"></label><label>Publisher<input placeholder="Publisher name"></label><label>Publication Date<input type="date"></label><label>Book Condition<select><option>New</option><option>Used</option></select></label><div class="form-actions"><button class="primary-button" type="submit">Add Book</button><button class="outline-button" type="reset">Clear form</button></div></form></section>

                <section id="orders" class="dashboard-section"><div class="section-heading"><div><p class="eyebrow">Fulfillment</p><h3>Orders</h3></div><select aria-label="Filter orders"><option>All orders</option><option>Pending</option><option>Completed</option></select></div><article class="data-panel"><div class="table-scroll"><table class="seller-table"><thead><tr><th>Order ID</th><th>Customer Name</th><th>Book</th><th>Quantity</th><th>Total Amount</th><th>Order Date</th><th>Payment Status</th><th>Order Status</th></tr></thead><tbody><tr><td>#BS-1048</td><td>Maria Santos</td><td>The Midnight Library</td><td>2</td><td>PHP 1,200</td><td>Aug 25, 2026</td><td><span class="status paid">Paid</span></td><td><select class="status-select"><option>Delivered</option><option>Completed</option></select></td></tr><tr><td>#BS-1047</td><td>Juan Dela Cruz</td><td>Atomic Habits</td><td>1</td><td>PHP 680</td><td>Aug 25, 2026</td><td><span class="status paid">Paid</span></td><td><select class="status-select"><option>Pending</option><option>Confirmed</option><option>Preparing</option><option>Shipped</option><option>Delivered</option><option>Completed</option></select></td></tr></tbody></table></div><p class="order-flow">Pending <span>></span> Confirmed <span>></span> Preparing <span>></span> Shipped <span>></span> Delivered <span>></span> Completed</p></article></section>

                <section id="inventory" class="dashboard-section"><div class="section-heading"><div><p class="eyebrow">Stock control</p><h3>Inventory</h3></div><button class="outline-button" type="button">Adjust stock</button></div><div class="inventory-grid"><article class="inventory-card in-stock"><span>In Stock</span><strong>42</strong><small>Books with healthy stock</small></article><article class="inventory-card low-stock"><span>Low Stock</span><strong>14</strong><small>Below 10 copies</small></article><article class="inventory-card out-stock"><span>Out of Stock</span><strong>8</strong><small>Needs restocking</small></article></div><article class="data-panel alert-panel"><h4>Low-stock alerts</h4><p>Atomic Habits has 8 copies left. The Alchemist has 3 copies left.</p><button class="primary-button" type="button">Review stock adjustments</button></article></section>

                <section id="analytics" class="dashboard-section"><div class="section-heading"><div><p class="eyebrow">Performance</p><h3>Sales &amp; Analytics</h3></div><select aria-label="Analytics period"><option>This month</option><option>This week</option><option>This year</option></select></div><div class="analytics-grid"><article class="data-panel"><h4>Revenue summary</h4><div class="analytics-values"><span>Daily Sales <b>PHP 2,480</b></span><span>Weekly Sales <b>PHP 12,760</b></span><span>Monthly Sales <b>PHP 48,920</b></span><span>Total Revenue <b>PHP 286,400</b></span><span>Books Sold <b>428</b></span><span>Best-Selling Book <b>The Midnight Library</b></span></div></article><article class="data-panel category-panel"><h4>Sales by Category</h4><div class="category-bars"><span><b>Fiction</b><i style="width:82%"></i><em>42%</em></span><span><b>Self-help</b><i style="width:65%"></i><em>31%</em></span><span><b>Academic</b><i style="width:38%"></i><em>18%</em></span><span><b>Other</b><i style="width:18%"></i><em>9%</em></span></div></article></div></section>

                <section id="reviews" class="dashboard-section"><div class="section-heading"><div><p class="eyebrow">Community</p><h3>Customer Reviews</h3></div></div><div class="review-grid"><article class="review-card"><div class="review-top"><b>Maria Santos</b><span>5.0</span></div><p>“The book arrived quickly and was carefully packed. Great condition!”</p><small>The Midnight Library · Aug 24, 2026</small><button class="text-link" type="button">Reply to review</button></article><article class="review-card"><div class="review-top"><b>Juan Dela Cruz</b><span>4.8</span></div><p>“Excellent seller and the price was fair. Will order again.”</p><small>Atomic Habits · Aug 22, 2026</small><button class="text-link" type="button">Reply to review</button></article></div></section>

                <section id="store-profile" class="dashboard-section"><div class="section-heading"><div><p class="eyebrow">Your storefront</p><h3>Store Profile</h3></div><button class="outline-button" id="editStoreProfile" type="button">Edit Store Profile</button></div><article class="store-profile data-panel"><div class="store-banner"><span class="store-logo">BS</span></div><div class="store-info"><h4>Chapter &amp; Co. Bookstore</h4><p>Thoughtful reads for curious minds. New, pre-loved, and hard-to-find titles.</p><dl><dt>Contact</dt><dd>chapterco@example.com · 0917 123 4567</dd><dt>Location</dt><dd>Quezon City, Metro Manila</dd><dt>Social Media</dt><dd>@chapterandco</dd></dl></div></article><dialog id="storeProfileDialog" class="store-profile-dialog"><form method="dialog" id="storeProfileForm"><h3>Edit Store Profile</h3><label>Store name<input name="store_name" value="Chapter &amp; Co. Bookstore" required></label><label>Description<textarea name="store_description" rows="3" required>Thoughtful reads for curious minds. New, pre-loved, and hard-to-find titles.</textarea></label><label>Contact<input name="store_contact" value="chapterco@example.com · 0917 123 4567"></label><label>Location<input name="store_location" value="Quezon City, Metro Manila"></label><label>Social Media<input name="store_social" value="@chapterandco"></label><div class="form-actions"><button class="primary-button" value="save">Save Store Profile</button><button class="outline-button" value="cancel">Cancel</button></div></form></dialog></section>

                <section id="promotions" class="dashboard-section"><div class="section-heading"><div><p class="eyebrow">Grow sales</p><h3>Promotions</h3></div><button class="primary-button" type="button">Create promotion</button></div><div class="promotion-grid"><article class="promotion-card"><span class="promotion-tag">Active campaign</span><h4>Back-to-School Sale</h4><strong>15% OFF</strong><p>Aug 20 - Sep 05, 2026 · 24 books included</p><button class="text-link" type="button">Manage campaign</button></article><article class="promotion-card muted-promo"><span class="promotion-tag">Draft</span><h4>Weekend Bundle Deals</h4><strong>Book bundles</strong><p>Prepare a bundle promotion for your readers.</p><button class="text-link" type="button">Continue editing</button></article></div></section>

                <section id="messages" class="dashboard-section"><div class="section-heading"><div><p class="eyebrow">Stay connected</p><h3>Messages</h3></div><button class="outline-button" type="button">Open inbox</button></div><article class="data-panel message-list"><div><span class="message-avatar">MS</span><span><b>Maria Santos</b><small>Is this edition hardbound?</small></span><time>10m</time></div><div><span class="message-avatar">JD</span><span><b>Juan Dela Cruz</b><small>Can I combine shipping for two books?</small></span><time>1h</time></div><div><span class="message-avatar">AR</span><span><b>Ana Reyes</b><small>Question about my order #BS-1046</small></span><time>3h</time></div></article></section>
            </div>
        </div>
    <?php else: ?>
        <?php if (!empty($_SESSION['registration_success'])): ?>
            <p class="home-hero-notice" role="status"><?php echo htmlspecialchars($_SESSION['registration_success']); ?></p>
            <?php unset($_SESSION['registration_success']); ?>
        <?php endif; ?>
        <p class="home-hero-eyebrow">Independent booksellers &middot; Est. 2014</p>
        <h1 class="home-hero-title">A good book<br>changes the<br>weather.</h1>
        <p class="home-hero-copy">Thoughtfully chosen stories, ideas, and small worlds to take home.</p>
        <div class="hero-buttons home-hero-actions">
            <a href="register.php" class="btn btn-primary">Get Started</a>
            <a href="login.php" class="btn btn-secondary">Sign In</a>
        </div>
    <?php endif; ?>
</section>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const dashboard = document.querySelector('.seller-shell');
    if (!dashboard) return;

    const sections = [...dashboard.querySelectorAll('.dashboard-section')];
    const links = [...dashboard.querySelectorAll('.seller-nav a[href^="#"]')];
    const notificationUser = document.querySelector('.seller-nav')?.dataset.notificationUser || 'guest';
    const notificationKey = (target) => `booksellers-user-notification-${notificationUser}-${target}`;

    const updateNotificationBadge = (link) => {
        const badge = link.querySelector('.nav-count');
        if (!badge) return;

        const count = Number(badge.dataset.notificationCount || badge.textContent || 0);
        const seenCount = Number(localStorage.getItem(notificationKey(link.dataset.notificationTarget)) || 0);
        if (seenCount >= count) {
            badge.hidden = true;
        } else if (seenCount > 0) {
            badge.textContent = String(count - seenCount);
        }
    };

    const markNotificationRead = (id) => {
        const link = dashboard.querySelector(`.seller-nav a[data-notification-target="${id}"]`);
        const badge = link?.querySelector('.nav-count');
        if (!badge) return;

        const count = Number(badge.dataset.notificationCount || badge.textContent || 0);
        localStorage.setItem(notificationKey(id), String(count));
        badge.hidden = true;
    };

    dashboard.querySelectorAll('.seller-nav a[data-notification-target]').forEach(updateNotificationBadge);

    const showSection = (id) => {
        const target = sections.find((section) => section.id === id) || sections[0];
        markNotificationRead(target.id);
        sections.forEach((section) => section.hidden = section !== target);
        links.forEach((link) => link.classList.toggle('active', link.hash === `#${target.id}`));
    };

    links.forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            const id = link.hash.slice(1);
            history.replaceState(null, '', `#${id}`);
            showSection(id);
        });
    });

    const editStoreProfile = document.getElementById('editStoreProfile');
    const storeProfileDialog = document.getElementById('storeProfileDialog');
    const storeProfileForm = document.getElementById('storeProfileForm');
    editStoreProfile?.addEventListener('click', () => storeProfileDialog?.showModal());
    storeProfileForm?.addEventListener('submit', (event) => {
        if (event.submitter?.value !== 'save') return;
        event.preventDefault();
        const storeInfo = document.querySelector('#store-profile .store-info');
        const values = new FormData(storeProfileForm);
        const fields = storeInfo?.querySelectorAll('h4, p, dd');
        if (fields?.length === 5) {
            fields[0].textContent = values.get('store_name');
            fields[1].textContent = values.get('store_description');
            fields[2].textContent = values.get('store_contact');
            fields[3].textContent = values.get('store_location');
            fields[4].textContent = values.get('store_social');
        }
        storeProfileDialog.close();
    });

    const addBookButton = document.querySelector('#books a[href="#add-book"]');
    const addBookSection = document.getElementById('add-book');
    const addBookForm = addBookSection?.querySelector('form');
    addBookButton?.addEventListener('click', (event) => {
        event.preventDefault();
        if (!addBookForm || document.getElementById('addBookDialog')) return;

        const dialog = document.createElement('dialog');
        dialog.id = 'addBookDialog';
        dialog.className = 'store-profile-dialog book-dialog';
        const form = addBookForm.cloneNode(true);
        form.classList.add('book-dialog-form');
        form.querySelector('.form-actions')?.insertAdjacentHTML('beforeend', '<button class="outline-button" type="button" data-close-book-dialog>Cancel</button>');
        dialog.append(form);
        document.body.append(dialog);
        dialog.showModal();

        form.querySelector('[data-close-book-dialog]')?.addEventListener('click', () => dialog.close());
        form.addEventListener('submit', (submitEvent) => {
            submitEvent.preventDefault();
            dialog.close();
        });
        dialog.addEventListener('close', () => dialog.remove(), { once: true });
    });

    const createPromotionButton = [...document.querySelectorAll('#promotions button.primary-button')]
        .find((button) => button.textContent.trim() === 'Create promotion');
    createPromotionButton?.addEventListener('click', () => {
        const dialog = document.createElement('dialog');
        dialog.className = 'store-profile-dialog promotion-dialog';
        dialog.innerHTML = '<form method="dialog"><h3>Create Promotion</h3><label>Promotion name<input name="promotion_name" placeholder="e.g. Back-to-School Sale" required></label><label>Discount<input name="discount" placeholder="e.g. 15% OFF" required></label><label>Start date<input type="date" name="start_date" required></label><label>End date<input type="date" name="end_date" required></label><label>Books included<textarea name="books" rows="3" placeholder="List the books included"></textarea></label><div class="form-actions"><button class="primary-button" value="save">Create promotion</button><button class="outline-button" value="cancel">Cancel</button></div></form>';
        document.body.append(dialog);
        dialog.showModal();
        dialog.addEventListener('close', () => dialog.remove(), { once: true });
    });

    showSection(window.location.hash.slice(1) || 'overview');
});
</script>
<script src="js/common.js"></script>

<?php if (isLoggedIn()) {
    require_once 'php/footer.php';
} else { ?>
<?php require 'php/site_footer.php'; ?>
</body>
</html>
<?php } ?>