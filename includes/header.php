<?php
// File: includes/header.php

if (!isset($pdo)) {
    require_once __DIR__ . '/../config/database.php';
}
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

$siteSettings = get_settings_map($pdo);
$currentPage  = basename((string)($_SERVER['PHP_SELF'] ?? 'index.php'));
$cartSummary  = sync_user_cart_summary($pdo, is_logged_in() ? (int)$_SESSION['user_id'] : null);
$cartBadgeQty = (int)$cartSummary['total_qty'];

// Load the single nature background picture configured in Admin Settings
$rawNatureBg = trim((string)($siteSettings['customer_nature_bg_url'] ?? 'assets/images/hero-botanical-dining.jpg'));
if ($rawNatureBg === '') {
    $rawNatureBg = 'assets/images/hero-botanical-dining.jpg';
}
$natureBgUrl = preg_match('#^https?://#i', $rawNatureBg)
    ? $rawNatureBg
    : '/bella-vista-dining/' . ltrim($rawNatureBg, '/');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle ?? 'Bella Vista Dining') ?> | <?= e($siteSettings['restaurant_name']) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/responsive.css?v=<?= time() ?>">
    
    <!-- GLOBAL NATURE BACKGROUND & HIGH-CONTRAST GLASS THEME -->
    <style>
        html,
        body.bvd-body {
            background-color: #EFE9DB !important;
            background-image:
                linear-gradient(rgba(246, 242, 232, 0.48), rgba(235, 229, 214, 0.58)),
                url('<?= e($natureBgUrl) ?>') !important;
            background-size: cover !important;
            background-position: center center !important;
            background-attachment: fixed !important;
            background-repeat: no-repeat !important;
            min-height: 100vh;
            color: #112418 !important;
        }

        /* Keep outer page shells transparent so the nature backdrop shines through */
        body.bvd-body section:not(.bvd-hero):not(.hero),
        body.bvd-body main,
        .cp-shell,
        .fb-shell,
        .contact-shell,
        .menu-page-bg,
        .bvd-main,
        .bvd-page-wrap,
        .bvd-section,
        .bvd-section-cream,
        .bvd-section-beige,
        .bvd-section-white {
            background: transparent !important;
            background-color: transparent !important;
        }

        /* Higher-Opacity Frosted Glass Cards for Crisp Text Contrast */
        .bvd-card,
        .bvd-photo-card,
        .bvd-menu-card,
        .bvd-step-card,
        .bvd-table-card,
        .bvd-taste-card,
        .menu-sidebar-box,
        .menu-filter-card,
        .menu-cart-panel,
        .contact-hero-head,
        .contact-card,
        .showcase-card,
        .fb-card,
        .card,
        .cp-card,
        .cp-nav-bar,
        .cp-stat-card {
            background: rgba(255, 255, 255, 0.93) !important;
            backdrop-filter: blur(14px) !important;
            -webkit-backdrop-filter: blur(14px) !important;
            border: 1px solid rgba(182, 152, 92, 0.55) !important;
            box-shadow: 0 12px 32px rgba(15, 32, 21, 0.12) !important;
            color: #112418 !important;
        }

        /* High-Contrast Dark Typography Inside Glass Containers */
        .bvd-card h1, .bvd-card h2, .bvd-card h3, .bvd-card h4,
        .cp-card h1, .cp-card h2, .cp-card h3,
        .contact-hero-head h2, .contact-card h3, .showcase-card h3,
        .menu-sidebar-box h3, .bvd-taste-card h3, .bvd-menu-card h3,
        .inline-cart-header h3, .fb-body h3,
        .cp-stat-val, .bvd-menu-price {
            color: #0F2316 !important;
            font-weight: 700 !important;
        }

        .bvd-card p, .cp-card p, .contact-hero-sub, .showcase-card p,
        .bvd-menu-card p, .bvd-table td, .bvd-table th,
        .inq-field label, .fb-field label, .cp-stat-label,
        .info-tile-text strong, .inline-cart-name, .inline-cart-total-row,
        .bvd-nav-pill, .cp-nav-pill, .bvd-pill {
            color: #1C3124 !important;
        }

        .bvd-table small, .info-tile-text span, .bvd-nutrition-strip,
        .cp-empty, .text-muted {
            color: #34493C !important;
            font-weight: 500 !important;
        }

        /* Keep Dark Green Headers & Active Buttons Bright White */
        .cp-hero, .cp-hero h2, .cp-hero p,
        .fb-header, .fb-header h2, .fb-header p,
        .menu-promo-card, .menu-promo-card h4,
        .cp-nav-pill.is-active, .bvd-pill.is-active,
        .track-step.is-active, .star-option input:checked + .star-option-box span {
            color: #FFFFFF !important;
        }
    </style>

    <!-- SIDE CART CUSTOM CSS -->
    <style>
        :root {
            --cart-bg: #f9f8f3;
            --cart-border: #e5e0d5;
            --cart-text: #1c2d23;
            --cart-muted: #6b726d;
            --cart-primary: #224b36;
        }
        .bvd-cart-backdrop { position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background: rgba(0,0,0,0.4); opacity: 0; visibility: hidden; transition: all 0.3s ease; z-index: 9998; backdrop-filter: blur(2px); }
        .bvd-cart-backdrop.is-open { opacity: 1; visibility: visible; }
        
        .bvd-cart-sidebar { 
            position: fixed; top: 0; right: -450px; width: 100%; max-width: 420px; height: 100vh; 
            background: #fff; box-shadow: -5px 0 25px rgba(0,0,0,0.1); transition: right 0.3s cubic-bezier(0.4, 0, 0.2, 1); 
            z-index: 9999; display: flex; flex-direction: column; font-family: 'Plus Jakarta Sans', sans-serif;
        }
        .bvd-cart-sidebar.is-open { right: 0; }
        
        /* Header */
        .bvd-cart-header { display: flex; justify-content: space-between; align-items: center; padding: 24px; background: #fff; border-bottom: 1px solid var(--cart-border); }
        .bvd-cart-title { margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--cart-text); display: flex; align-items: center; gap: 10px; font-family: 'Plus Jakarta Sans', sans-serif; }
        .bvd-cart-title span { font-weight: 500; font-size: 0.9rem; color: var(--cart-muted); }
        .bvd-cart-close { background: none; border: none; cursor: pointer; padding: 5px; color: var(--cart-muted); transition: color 0.2s; }
        .bvd-cart-close:hover { color: #000; }
        
        /* Items Area */
        .bvd-cart-items { flex: 1; overflow-y: auto; padding: 20px 24px; background: #fdfcfa; }
        .bvd-side-cart-item { display: flex; gap: 15px; padding: 20px 0; border-bottom: 1px solid var(--cart-border); position: relative; }
        .bvd-side-cart-item:first-child { padding-top: 0; }
        .bvd-cart-item-img { width: 70px; height: 70px; border-radius: 8px; object-fit: cover; border: 1px solid var(--cart-border); }
        .bvd-cart-item-details { flex: 1; display: flex; flex-direction: column; justify-content: center; }
        .bvd-cart-item-name { font-weight: 600; font-size: 1rem; color: var(--cart-text); margin: 0 0 4px 0; }
        .bvd-cart-item-price { font-weight: 700; font-size: 0.95rem; color: var(--cart-primary); margin: 0 0 10px 0; }
        
        /* Qty Controls */
        .bvd-cart-qty-wrap { display: flex; align-items: center; border: 1px solid var(--cart-border); border-radius: 4px; width: fit-content; background: #fff; }
        .bvd-cart-qty-btn { background: none; border: none; width: 28px; height: 28px; cursor: pointer; color: var(--cart-text); font-size: 1.1rem; display: flex; align-items: center; justify-content: center; }
        .bvd-cart-qty-btn:hover { background: #f0f0f0; }
        .bvd-cart-qty-val { width: 32px; text-align: center; font-size: 0.9rem; font-weight: 600; border-left: 1px solid var(--cart-border); border-right: 1px solid var(--cart-border); line-height: 28px; }
        
        /* Delete Button */
        .bvd-cart-delete { position: absolute; right: 0; top: 20px; background: none; border: none; cursor: pointer; color: #a0a0a0; transition: color 0.2s; padding: 4px; }
        .bvd-cart-delete:hover { color: #d9534f; }
        
        /* Footer */
        .bvd-cart-footer { padding: 24px; background: #fff; border-top: 1px solid var(--cart-border); }
        .bvd-cart-totals { margin-bottom: 20px; font-size: 0.95rem; color: var(--cart-text); }
        .bvd-cart-totals-row { display: flex; justify-content: space-between; margin-bottom: 8px; }
        .bvd-cart-totals-row.total { font-size: 1.25rem; font-weight: 700; margin-top: 12px; padding-top: 12px; border-top: 1px solid var(--cart-border); }
        
        /* Buttons */
        .bvd-btn-outline { display: block; width: 100%; text-align: center; padding: 12px; border: 1px solid var(--cart-border); background: #fff; color: var(--cart-text); border-radius: 6px; font-weight: 600; font-size: 0.9rem; cursor: pointer; text-decoration: none; margin-bottom: 10px; transition: all 0.2s; }
        .bvd-btn-outline:hover { background: #f9f9f9; border-color: #ccc; }
        .bvd-btn-solid { display: block; width: 100%; text-align: center; padding: 14px; background: var(--cart-primary); color: #fff; border: none; border-radius: 6px; font-weight: 700; font-size: 1rem; cursor: pointer; text-decoration: none; margin-bottom: 10px; transition: background 0.2s; }
        .bvd-btn-solid:hover { background: #163524; }
        
        .bvd-cart-thankyou { text-align: center; font-family: 'Cormorant Garamond', serif; font-size: 1.1rem; font-style: italic; color: var(--cart-muted); margin-top: 15px; padding-top: 15px; border-top: 1px dashed var(--cart-border); }
        
        .bvd-empty-cart { text-align: center; padding: 40px 0; color: var(--cart-muted); font-size: 0.95rem; }
    </style>
</head>
<body class="bvd-body">
<header class="bvd-header">
    <div class="container bvd-header-inner">
        <a href="/bella-vista-dining/index.php" class="bvd-brand" aria-label="Bella Vista Dining Home">
            <span class="bvd-brand-mark" aria-hidden="true"></span>
            <span class="bvd-brand-text">
                <strong>Bella Vista</strong>
                <small>DINING</small>
            </span>
        </a>

        <button type="button" class="bvd-nav-toggle" id="bvdNavToggle" aria-label="Toggle navigation" aria-expanded="false">
            <span></span><span></span><span></span>
        </button>

        <nav class="bvd-nav" id="bvdMainNav">
            <a href="/bella-vista-dining/index.php" class="<?= $currentPage === 'index.php' ? 'is-active' : '' ?>">Home</a>
            <a href="/bella-vista-dining/menu.php" class="<?= $currentPage === 'menu.php' ? 'is-active' : '' ?>">Menu</a>
            <a href="/bella-vista-dining/reservations.php" class="<?= $currentPage === 'reservations.php' ? 'is-active' : '' ?>">Reservations</a>
            <a href="/bella-vista-dining/about.php" class="<?= $currentPage === 'about.php' ? 'is-active' : '' ?>">About</a>
            <a href="/bella-vista-dining/contact.php" class="<?= $currentPage === 'contact.php' ? 'is-active' : '' ?>">Contact</a>
            <a href="/bella-vista-dining/customer/order-tracking.php" class="<?= $currentPage === 'order-tracking.php' ? 'is-active' : '' ?>">Track Order</a>
            <?php if (is_logged_in() && current_user_role() !== 'admin'): ?>
                <a href="/bella-vista-dining/request_refund.php" class="<?= $currentPage === 'request_refund.php' ? 'is-active' : '' ?>">Request Refund</a>
            <?php endif; ?>
        </nav>

        <div class="bvd-header-actions">
            <?php if (is_logged_in()): ?>
                <?php if (current_user_role() === 'admin'): ?>
                    <a href="/bella-vista-dining/admin/dashboard.php" class="bvd-icon-link">Admin</a>
                <?php else: ?>
                    <a href="/bella-vista-dining/customer/dashboard.php" class="bvd-icon-link">Account</a>
                <?php endif; ?>
                <a href="/bella-vista-dining/logout.php" class="bvd-icon-link">Logout</a>
            <?php else: ?>
                <a href="/bella-vista-dining/login.php" class="bvd-icon-link">Login / Register</a>
            <?php endif; ?>

            <a href="#" id="bvdHeaderCartBtn" class="bvd-cart-link" aria-label="Shopping Cart">
                <span class="bvd-cart-label">Cart</span>
                <span class="bvd-cart-count" id="bvdHeaderCartCount"><?= $cartBadgeQty ?></span>
            </a>
        </div>
    </div>
</header>

<!-- SIDE CART HTML -->
<div id="bvdCartSidebarBackdrop" class="bvd-cart-backdrop"></div>
<aside id="bvdCartSidebar" class="bvd-cart-sidebar">
    <div class="bvd-cart-header">
        <h3 class="bvd-cart-title">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
            Your Cart (<span id="bvdSidebarCartCount"><?= $cartBadgeQty ?></span>)
        </h3>
        <button type="button" id="bvdCloseCartSidebar" class="bvd-cart-close">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
        </button>
    </div>
    
    <div id="bvdCartSidebarItems" class="bvd-cart-items">
        <!-- JS will populate this -->
        <div class="bvd-empty-cart">Loading your cart...</div>
    </div>
    
    <div class="bvd-cart-footer">
        <div class="bvd-cart-totals">
            <div class="bvd-cart-totals-row">
                <span>Subtotal</span>
                <span id="bvdSideCartSubtotal">₱0.00</span>
            </div>
            <div class="bvd-cart-totals-row">
                <span>Reservation Fee</span>
                <span id="bvdSideCartFee">₱0.00</span>
            </div>
            <div class="bvd-cart-totals-row total">
                <span>Total</span>
                <span id="bvdSideCartTotal">₱0.00</span>
            </div>
        </div>
        
        <a href="/bella-vista-dining/cart.php" class="bvd-btn-outline">View Receipt Preview</a>
        <a href="/bella-vista-dining/checkout.php" class="bvd-btn-solid">Proceed to Checkout &rarr;</a>
        <button type="button" id="bvdContinueShopping" class="bvd-btn-outline">Continue Shopping</button>
        
        <div class="bvd-cart-thankyou">Thank you for dining with us!</div>
    </div>
</aside>

<div class="container" style="margin-top:12px;">
    <?php render_flash_messages(); ?>
</div>
