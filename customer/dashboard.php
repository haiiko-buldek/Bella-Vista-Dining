<?php
// File: customer/dashboard.php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_role(['customer', 'admin']);
require_once __DIR__ . '/../includes/header.php';

$uid = (int)$_SESSION['user_id'];

$resCountStmt = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE user_id = :u");
$resCountStmt->execute([':u' => $uid]);
$totalRes = (int)$resCountStmt->fetchColumn();

$ordCountStmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = :u");
$ordCountStmt->execute([':u' => $uid]);
$totalOrd = (int)$ordCountStmt->fetchColumn();

$paySumStmt = $pdo->prepare("SELECT COALESCE(SUM(amount_paid), 0) FROM payments WHERE user_id = :u AND status = 'Verified Paid'");
$paySumStmt->execute([':u' => $uid]);
$totalPaid = (float)$paySumStmt->fetchColumn();

$upcomingStmt = $pdo->prepare("
    SELECT r.*, t.table_code, t.table_name
    FROM reservations r
    JOIN tables t ON r.table_id = t.table_id
    WHERE r.user_id = :u AND r.reservation_date >= CURDATE() AND r.status IN ('Pending', 'Confirmed')
    ORDER BY r.reservation_date ASC, r.reservation_id DESC
    LIMIT 5
");
$upcomingStmt->execute([':u' => $uid]);
$upcomingList = $upcomingStmt->fetchAll();

$recentOrdersStmt = $pdo->prepare("
    SELECT *
    FROM orders
    WHERE user_id = :u
    ORDER BY order_id DESC
    LIMIT 5
");
$recentOrdersStmt->execute([':u' => $uid]);
$recentOrders = $recentOrdersStmt->fetchAll();

$initials = strtoupper(substr(trim((string)($_SESSION['full_name'] ?? 'G')), 0, 1));

function portal_status_class(string $status): string {
    $s = strtolower(trim($status));
    if (in_array($s, ['confirmed', 'verified paid', 'paid', 'completed', 'served'], true)) return 'is-green';
    if (in_array($s, ['preparing', 'partially paid'], true)) return 'is-blue';
    if (in_array($s, ['cancelled', 'forfeited', 'rejected'], true)) return 'is-red';
    return 'is-amber';
}
?>

<style>
    .cp-shell {
        background: rgba(244, 240, 230, 0.36) !important;
        padding: 32px 0 60px;
        min-height: 82vh;
    }
    .cp-container {
        max-width: 1200px;
        margin: 0 auto;
        padding: 0 22px;
    }

    /* Real-Website Member Hero Card */
    .cp-hero {
        background: linear-gradient(135deg, rgba(21, 45, 30, 0.92) 0%, rgba(35, 70, 48, 0.92) 100%);
        backdrop-filter: blur(10px);
        -webkit-backdrop-filter: blur(10px);
        border: 1px solid #C5A467;
        border-radius: 20px;
        padding: 24px 28px;
        color: #FFFFFF;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 18px;
        margin-bottom: 22px;
        box-shadow: 0 14px 32px rgba(21, 45, 30, 0.16);
    }
    .cp-hero-left {
        display: flex;
        align-items: center;
        gap: 16px;
    }
    .cp-avatar {
        width: 56px;
        height: 56px;
        border-radius: 50%;
        background: linear-gradient(135deg, #DFC083 0%, #B8934A 100%);
        color: #162E1F;
        font-family: 'Cormorant Garamond', serif;
        font-size: 1.75rem;
        font-weight: 700;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        border: 2px solid rgba(255, 255, 255, 0.45);
    }
    .cp-eyebrow {
        display: inline-block;
        font-size: 0.68rem;
        font-weight: 700;
        letter-spacing: 0.15em;
        text-transform: uppercase;
        color: #DFC083;
        margin-bottom: 3px;
    }
    .cp-hero h2 {
        font-family: 'Cormorant Garamond', serif;
        font-size: 2rem;
        margin: 0 0 3px;
        color: #FFFFFF;
    }
    .cp-hero p {
        margin: 0;
        font-size: 0.85rem;
        color: #DCE3DC;
    }
    .cp-hero-actions {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }

    /* Account Sub-Navigation Bar */
    .cp-nav-bar {
        background: rgba(255, 255, 255, 0.84) !important;
        backdrop-filter: blur(11px);
        -webkit-backdrop-filter: blur(11px);
        border: 1px solid rgba(182, 152, 92, 0.42);
        border-radius: 16px;
        padding: 10px 14px;
        margin-bottom: 24px;
        box-shadow: 0 6px 20px rgba(24, 42, 27, 0.06);
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
    }
    .cp-nav-pill {
        padding: 8px 16px;
        border-radius: 999px;
        font-size: 0.82rem;
        font-weight: 600;
        text-decoration: none;
        color: #263B2B;
        background: rgba(250, 248, 242, 0.85);
        border: 1px solid #E2DAC8;
        transition: all 0.2s ease;
    }
    .cp-nav-pill:hover {
        background: #EFE9D8;
        border-color: #B6985C;
    }
    .cp-nav-pill.is-active {
        background: #1E3F2B;
        color: #FFFFFF;
        border-color: #1E3F2B;
        box-shadow: 0 4px 12px rgba(30, 63, 43, 0.2);
    }

    /* Stat Cards */
    .cp-stats-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 20px;
        margin-bottom: 24px;
    }
    @media (max-width: 820px) {
        .cp-stats-grid { grid-template-columns: 1fr; }
    }
    .cp-stat-card {
        background: rgba(255, 255, 255, 0.84) !important;
        backdrop-filter: blur(12px);
        -webkit-backdrop-filter: blur(12px);
        border: 1px solid rgba(182, 152, 92, 0.42);
        border-radius: 18px;
        padding: 20px 22px;
        display: flex;
        align-items: center;
        gap: 16px;
        box-shadow: 0 8px 24px rgba(24, 42, 27, 0.07);
        position: relative;
        overflow: hidden;
    }
    .cp-stat-card::after {
        content: '';
        position: absolute;
        left: 0;
        top: 0;
        bottom: 0;
        width: 4px;
        background: #C5A467;
    }
    .cp-stat-icon {
        width: 48px;
        height: 48px;
        border-radius: 14px;
        background: rgba(244, 239, 226, 0.9);
        color: #1E3F2B;
        border: 1px solid rgba(197, 164, 103, 0.45);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .cp-stat-label {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #6B776D;
        margin-bottom: 3px;
    }
    .cp-stat-val {
        font-size: 1.72rem;
        font-weight: 800;
        color: #183222;
        line-height: 1.15;
    }

    /* Content Cards */
    .cp-grid-2 {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 22px;
    }
    @media (max-width: 920px) {
        .cp-grid-2 { grid-template-columns: 1fr; }
    }
    .cp-card {
        background: rgba(255, 255, 255, 0.84) !important;
        backdrop-filter: blur(12px) !important;
        -webkit-backdrop-filter: blur(12px) !important;
        border: 1px solid rgba(182, 152, 92, 0.42) !important;
        border-radius: 18px;
        padding: 22px 24px;
        box-shadow: 0 10px 26px rgba(24, 42, 27, 0.07);
    }
    .cp-card-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding-bottom: 12px;
        margin-bottom: 14px;
        border-bottom: 1px solid rgba(205, 163, 79, 0.35);
    }
    .cp-card-head h3 {
        font-family: 'Cormorant Garamond', serif;
        font-size: 1.52rem;
        color: #162E1F;
        margin: 0;
    }
    .cp-card-head a {
        font-size: 0.8rem;
        font-weight: 700;
        color: #1E3F2B;
        text-decoration: none;
    }

    .cp-badge {
        display: inline-block;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: 0.73rem;
        font-weight: 700;
    }
    .cp-badge.is-green { background: #E6F4EC; color: #165B33; border: 1px solid #9BD4B3; }
    .cp-badge.is-amber { background: #FDF3DC; color: #8A5A00; border: 1px solid #E9C77B; }
    .cp-badge.is-blue  { background: #E7F0FA; color: #1C4F82; border: 1px solid #9EC2E6; }
    .cp-badge.is-red   { background: #FBEAEA; color: #962828; border: 1px solid #E5A3A3; }

    .cp-empty {
        text-align: center;
        padding: 26px 14px;
        background: rgba(250, 247, 239, 0.8);
        border: 1px dashed #D6CBB4;
        border-radius: 12px;
        color: #6B776D;
        font-size: 0.86rem;
    }
</style>

<section class="cp-shell">
    <div class="cp-container">

        <div class="cp-hero">
            <div class="cp-hero-left">
                <div class="cp-avatar"><?= e($initials) ?></div>
                <div>
                    <span class="cp-eyebrow">Bella Vista Member Account</span>
                    <h2>Welcome, <?= e((string)$_SESSION['full_name']) ?></h2>
                    <p><?= e((string)($_SESSION['email'] ?? '')) ?> &bull; Manage reservations, receipts, live orders &amp; profile</p>
                </div>
            </div>
            <div class="cp-hero-actions">
                <a href="/bella-vista-dining/reservations.php" class="btn btn-gold btn-sm" style="border-radius:999px; font-weight:700;">+ Reserve a Table</a>
                <a href="/bella-vista-dining/menu.php" class="btn btn-outline-green btn-sm" style="background:rgba(255,255,255,0.92); border-radius:999px;">Order Food</a>
            </div>
        </div>

        <nav class="cp-nav-bar">
            <a href="/bella-vista-dining/customer/dashboard.php" class="cp-nav-pill is-active">Overview</a>
            <a href="/bella-vista-dining/customer/my-reservations.php" class="cp-nav-pill">My Reservations</a>
            <a href="/bella-vista-dining/customer/my-orders.php" class="cp-nav-pill">My Orders &amp; Receipts</a>
            <a href="/bella-vista-dining/customer/order-tracking.php" class="cp-nav-pill">Track Order</a>
            <a href="/bella-vista-dining/request_refund.php" class="cp-nav-pill">Request Refund</a>
            <a href="/bella-vista-dining/customer/profile.php" class="cp-nav-pill">My Profile</a>
            <a href="/bella-vista-dining/feedback.php" class="cp-nav-pill">Rate &amp; Feedback</a>
        </nav>

        <div class="cp-stats-grid">
            <div class="cp-stat-card">
                <div class="cp-stat-icon">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                </div>
                <div>
                    <div class="cp-stat-label">Total Reservations</div>
                    <div class="cp-stat-val"><?= $totalRes ?></div>
                </div>
            </div>

            <div class="cp-stat-card">
                <div class="cp-stat-icon">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>
                </div>
                <div>
                    <div class="cp-stat-label">Food Orders</div>
                    <div class="cp-stat-val"><?= $totalOrd ?></div>
                </div>
            </div>

            <div class="cp-stat-card">
                <div class="cp-stat-icon">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
                </div>
                <div>
                    <div class="cp-stat-label">Verified Payments</div>
                    <div class="cp-stat-val"><?= format_peso($totalPaid) ?></div>
                </div>
            </div>
        </div>

        <div class="cp-grid-2">
            <div class="cp-card">
                <div class="cp-card-head">
                    <h3>Upcoming Reservations</h3>
                    <a href="/bella-vista-dining/customer/my-reservations.php">View All &rarr;</a>
                </div>
                <?php if (empty($upcomingList)): ?>
                    <div class="cp-empty">
                        No upcoming reservations scheduled.<br>
                        <a href="/bella-vista-dining/reservations.php" style="color:#1E3F2B; font-weight:700; display:inline-block; margin-top:6px;">Book a table now &rarr;</a>
                    </div>
                <?php else: ?>
                    <div class="bvd-table-wrap">
                        <table class="bvd-table">
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Table</th>
                                    <th>Date &amp; Slot</th>
                                    <th>Status</th>
                                    <th>Receipt</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($upcomingList as $u): ?>
                                    <tr>
                                        <td><strong><?= e((string)$u['reference_code']) ?></strong></td>
                                        <td><span style="font-weight:600; color:#183222;"><?= e((string)$u['table_code']) ?></span></td>
                                        <td><?= e((string)$u['reservation_date']) ?><br><small style="color:#6B776D;"><?= e((string)$u['time_slot']) ?></small></td>
                                        <td><span class="cp-badge <?= portal_status_class((string)$u['status']) ?>"><?= e((string)$u['status']) ?></span></td>
                                        <td><a href="/bella-vista-dining/reservations.php?step=4&ref=<?= urlencode((string)$u['reference_code']) ?>" class="btn btn-outline-green btn-sm">Receipt</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div class="cp-card">
                <div class="cp-card-head">
                    <h3>Recent Food Orders</h3>
                    <a href="/bella-vista-dining/customer/my-orders.php">All Receipts &rarr;</a>
                </div>
                <?php if (empty($recentOrders)): ?>
                    <div class="cp-empty">
                        No food orders recorded yet.<br>
                        <a href="/bella-vista-dining/menu.php" style="color:#1E3F2B; font-weight:700; display:inline-block; margin-top:6px;">Explore our menu &rarr;</a>
                    </div>
                <?php else: ?>
                    <div class="bvd-table-wrap">
                        <table class="bvd-table">
                            <thead>
                                <tr>
                                    <th>Order Ref</th>
                                    <th>Total</th>
                                    <th>Payment</th>
                                    <th>Status</th>
                                    <th>Receipt</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentOrders as $ro): ?>
                                    <tr>
                                        <td><a href="/bella-vista-dining/customer/order-tracking.php?ref=<?= urlencode((string)$ro['order_reference']) ?>" style="font-weight:700; color:#1E3F2B; text-decoration:underline;"><?= e((string)$ro['order_reference']) ?></a></td>
                                        <td><strong><?= format_peso((float)$ro['total_amount']) ?></strong></td>
                                        <td><span class="cp-badge <?= portal_status_class((string)$ro['payment_status']) ?>"><?= e((string)$ro['payment_status']) ?></span></td>
                                        <td><span class="cp-badge <?= portal_status_class((string)$ro['order_status']) ?>"><?= e((string)$ro['order_status']) ?></span></td>
                                        <td><a href="/bella-vista-dining/customer/my-orders.php?receipt=<?= urlencode((string)$ro['order_reference']) ?>" class="btn btn-gold btn-sm">Receipt</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
