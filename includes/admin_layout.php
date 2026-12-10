<?php
// File: includes/admin_layout.php

function render_admin_sidebar(string $activeKey = 'dashboard'): void {
    global $pdo;

    $pendingRefundCount = 0;
    if (isset($pdo) && $pdo instanceof PDO) {
        try {
            $pendingRefundCount = (int)$pdo->query("SELECT COUNT(*) FROM refunds WHERE status = 'Pending'")->fetchColumn();
        } catch (Throwable $e) {
            $pendingRefundCount = 0;
        }
    }

    $navItems = [
        [
            'key'   => 'dashboard',
            'label' => 'Dashboard',
            'href'  => '/bella-vista-dining/admin/dashboard.php',
            'icon'  => '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path></svg>',
            'badge' => 0,
        ],
        [
            'key'   => 'reservations',
            'label' => 'Reservations',
            'href'  => '/bella-vista-dining/admin/reservations.php',
            'icon'  => '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>',
            'badge' => 0,
        ],
        [
            'key'   => 'orders',
            'label' => 'Orders &amp; Payments',
            'href'  => '/bella-vista-dining/admin/orders.php',
            'icon'  => '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path></svg>',
            'badge' => 0,
        ],
        [
            'key'   => 'refunds',
            'label' => 'Refunds',
            'href'  => '/bella-vista-dining/admin/refunds.php',
            'icon'  => '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 15v-1a4 4 0 00-4-4H8m0 0l3 3m-3-3l3-3m9 14V5a2 2 0 00-2-2H6a2 2 0 00-2 2v16l4-2 4 2 4-2 4 2z"></path></svg>',
            'badge' => $pendingRefundCount,
        ],
        [
            'key'   => 'tables',
            'label' => 'Tables',
            'href'  => '/bella-vista-dining/admin/tables.php',
            'icon'  => '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"></path></svg>',
            'badge' => 0,
        ],
        [
            'key'   => 'menu',
            'label' => 'Menu Management',
            'href'  => '/bella-vista-dining/admin/menu.php',
            'icon'  => '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path></svg>',
            'badge' => 0,
        ],
        [
            'key'   => 'customers',
            'label' => 'Customers',
            'href'  => '/bella-vista-dining/admin/customers.php',
            'icon'  => '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>',
            'badge' => 0,
        ],
        [
            'key'   => 'reports',
            'label' => 'Reports',
            'href'  => '/bella-vista-dining/admin/reports.php',
            'icon'  => '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>',
            'badge' => 0,
        ],
        [
            'key'   => 'settings',
            'label' => 'Settings',
            'href'  => '/bella-vista-dining/admin/settings.php',
            'icon'  => '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>',
            'badge' => 0,
        ],
    ];
    ?>
    <aside class="bvd-admin-sidebar">
        <div class="bvd-admin-brand">
            <h2>Bella Vista</h2>
            <span>Admin Console</span>
        </div>

        <?php foreach ($navItems as $item): ?>
            <a href="<?= e($item['href']) ?>" class="bvd-admin-nav-link <?= $activeKey === $item['key'] ? 'is-active' : '' ?>" style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                <span style="display:inline-flex; align-items:center; gap:10px;">
                    <?= $item['icon'] ?>
                    <span><?= $item['label'] ?></span>
                </span>
                <?php if (!empty($item['badge']) && (int)$item['badge'] > 0): ?>
                    <span style="background:#B83A2D; color:#FFFFFF; font-size:0.7rem; font-weight:800; padding:2px 7px; border-radius:999px; line-height:1.2;">
                        <?= (int)$item['badge'] ?>
                    </span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>

        <a href="/bella-vista-dining/logout.php" class="bvd-admin-nav-link bvd-admin-logout">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
            Logout
        </a>
    </aside>
    <?php
}
