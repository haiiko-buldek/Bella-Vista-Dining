<?php
// File: customer/order-tracking.php
require_once __DIR__ . '/../includes/header.php';

if (!function_exists('e')) {
    function e($value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('format_peso')) {
    function format_peso($amount): string {
        return '₱' . number_format((float)$amount, 2);
    }
}

$refInput = trim((string)($_GET['ref'] ?? $_POST['order_reference'] ?? ''));
$orderRecord = null;
$orderItemsList = [];
$userRecentRefs = [];

if (isset($pdo) && $pdo instanceof PDO) {
    if (!empty($_SESSION['user_id'])) {
        $myStmt = $pdo->prepare("SELECT order_reference, order_status FROM orders WHERE user_id = :u ORDER BY order_id DESC LIMIT 5");
        $myStmt->execute([':u' => (int)$_SESSION['user_id']]);
        $userRecentRefs = $myStmt->fetchAll();
    }

    if ($refInput !== '') {
        $oStmt = $pdo->prepare("
            SELECT o.*, r.reference_code AS reservation_ref, t.table_code
            FROM orders o
            LEFT JOIN reservations r ON o.reservation_id = r.reservation_id
            LEFT JOIN tables t ON o.table_id = t.table_id
            WHERE o.order_reference = :ref
            LIMIT 1
        ");
        $oStmt->execute([':ref' => $refInput]);
        $orderRecord = $oStmt->fetch();

        if ($orderRecord) {
            $iStmt = $pdo->prepare("
                SELECT oi.*, m.item_name
                FROM order_items oi
                JOIN menu_items m ON oi.item_id = m.item_id
                WHERE oi.order_id = :oid
            ");
            $iStmt->execute([':oid' => (int)$orderRecord['order_id']]);
            $orderItemsList = $iStmt->fetchAll();
        }
    }
}

$stages = [
    1 => 'Order Received',
    2 => 'Confirmed',
    3 => 'Preparing',
    4 => 'Ready to Serve',
    5 => 'Completed',
];

$currentStage = 1;
if ($orderRecord) {
    $dbStatus = (string)$orderRecord['order_status'];
    $dbPay    = (string)$orderRecord['payment_status'];
    if ($dbStatus === 'Completed') {
        $currentStage = 5;
    } elseif ($dbStatus === 'Served') {
        $currentStage = 4;
    } elseif ($dbStatus === 'Preparing') {
        $currentStage = 3;
    } elseif ($dbPay === 'Paid' || $dbPay === 'Partially Paid') {
        $currentStage = 2;
    } else {
        $currentStage = 1;
    }
}
?>

<style>
    .cp-shell {
        background: rgba(244, 240, 230, 0.36) !important;
        padding: 32px 0 60px;
        min-height: 82vh;
    }
    .cp-container { max-width: 1200px; margin: 0 auto; padding: 0 22px; }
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
    .cp-eyebrow { display: inline-block; font-size: 0.68rem; font-weight: 700; letter-spacing: 0.15em; text-transform: uppercase; color: #DFC083; margin-bottom: 3px; }
    .cp-hero h2 { font-family: 'Cormorant Garamond', serif; font-size: 2rem; margin: 0 0 3px; color: #FFFFFF; }
    .cp-hero p { margin: 0; font-size: 0.85rem; color: #DCE3DC; }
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
    .cp-nav-pill:hover { background: #EFE9D8; border-color: #B6985C; }
    .cp-nav-pill.is-active { background: #1E3F2B; color: #FFFFFF; border-color: #1E3F2B; }
    .cp-card {
        background: rgba(255, 255, 255, 0.84) !important;
        backdrop-filter: blur(12px) !important;
        -webkit-backdrop-filter: blur(12px) !important;
        border: 1px solid rgba(182, 152, 92, 0.42) !important;
        border-radius: 18px;
        padding: 22px 24px;
        box-shadow: 0 10px 26px rgba(24, 42, 27, 0.07);
        margin-bottom: 24px;
    }

    .track-stepper {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        gap: 10px;
        margin: 18px 0 24px;
    }
    @media (max-width: 760px) {
        .track-stepper { grid-template-columns: 1fr; }
    }
    .track-step {
        background: rgba(250, 248, 242, 0.85);
        border: 1px solid #E2DAC8;
        border-radius: 14px;
        padding: 12px 10px;
        text-align: center;
        font-size: 0.8rem;
        font-weight: 600;
        color: #6B776D;
    }
    .track-step-num {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        background: #E5DEC9;
        color: #263B2B;
        font-weight: 800;
        font-size: 0.78rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 5px;
    }
    .track-step.is-done { background: rgba(237, 245, 240, 0.9); border-color: #8FC4A4; color: #183222; }
    .track-step.is-done .track-step-num { background: #2E6F4E; color: #FFFFFF; }
    .track-step.is-active {
        background: linear-gradient(135deg, #1E3F2B 0%, #2C553B 100%);
        border-color: #C5A467;
        color: #FFFFFF;
        box-shadow: 0 8px 18px rgba(30, 63, 43, 0.2);
    }
    .track-step.is-active .track-step-num { background: #DFC083; color: #162E1F; }

    .track-info-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
        background: rgba(250, 247, 239, 0.85);
        border: 1px solid #E8DFCA;
        border-radius: 14px;
        padding: 16px 18px;
        margin-bottom: 18px;
        font-size: 0.88rem;
    }
    @media (max-width: 680px) { .track-info-grid { grid-template-columns: 1fr; } }
    .track-info-row { display: flex; justify-content: space-between; padding: 4px 0; border-bottom: 1px dashed #E2D9C5; }
    .track-info-row:last-child { border-bottom: none; }
</style>

<section class="cp-shell">
    <div class="cp-container">

        <div class="cp-hero">
            <div>
                <span class="cp-eyebrow">Live Order Lookup</span>
                <h2>Track Your Order</h2>
                <p>Enter your order reference number or click one of your recent orders below to view live progress.</p>
            </div>
            <a href="/bella-vista-dining/customer/my-orders.php" class="btn btn-gold btn-sm" style="border-radius:999px; font-weight:700;">View All Receipts</a>
        </div>

        <?php if (!empty($_SESSION['user_id'])): ?>
            <nav class="cp-nav-bar">
                <a href="/bella-vista-dining/customer/dashboard.php" class="cp-nav-pill">Overview</a>
                <a href="/bella-vista-dining/customer/my-reservations.php" class="cp-nav-pill">My Reservations</a>
                <a href="/bella-vista-dining/customer/my-orders.php" class="cp-nav-pill">My Orders &amp; Receipts</a>
                <a href="/bella-vista-dining/customer/order-tracking.php" class="cp-nav-pill is-active">Track Order</a>
                <a href="/bella-vista-dining/customer/profile.php" class="cp-nav-pill">My Profile</a>
                <a href="/bella-vista-dining/feedback.php" class="cp-nav-pill">Rate &amp; Feedback</a>
            </nav>
        <?php endif; ?>

        <div class="cp-card">
            <form method="GET" style="display:flex; gap:10px; flex-wrap:wrap; margin:0;">
                <input type="text" name="ref" value="<?= e($refInput) ?>" placeholder="Enter Order Reference Number (e.g., ORD-20261124-4573E4)" style="flex:1; min-width:240px; padding:11px 14px; border-radius:11px; border:1px solid #D9D2C2; background:rgba(255,255,255,0.92);" required>
                <button type="submit" class="btn btn-primary" style="border-radius:11px; padding:11px 22px;">Track Order &rarr;</button>
            </form>

            <?php if (!empty($userRecentRefs)): ?>
                <div style="margin-top:12px; display:flex; align-items:center; gap:8px; flex-wrap:wrap; font-size:0.78rem; color:#6B776D;">
                    <span>Quick Select:</span>
                    <?php foreach ($userRecentRefs as $ur): ?>
                        <a href="?ref=<?= urlencode((string)$ur['order_reference']) ?>" style="padding:4px 11px; border-radius:999px; background:rgba(250,247,239,0.9); border:1px solid #D7CCB5; color:#1E3F2B; font-weight:700; text-decoration:none;">
                            <?= e((string)$ur['order_reference']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($refInput !== '' && !$orderRecord): ?>
            <div class="cp-card" style="text-align:center; padding:32px;">
                <p style="margin:0; color:#6B776D; font-size:0.92rem;">No order found matching reference <strong style="color:#183222;"><?= e($refInput) ?></strong>.</p>
            </div>
        <?php elseif ($orderRecord): ?>
            <div class="cp-card" style="margin-bottom:0;">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; padding-bottom:12px; border-bottom:1px solid rgba(205, 163, 79, 0.35);">
                    <h3 style="margin:0; font-family:'Cormorant Garamond', serif; font-size:1.65rem; color:#162E1F;">Order Progress &mdash; <?= e((string)$orderRecord['order_reference']) ?></h3>
                    <div style="display:flex; gap:8px; align-items:center;">
                        <span class="bvd-badge" style="background:#E6F4EC; color:#165B33; border:1px solid #9BD4B3;"><?= e((string)$orderRecord['order_status']) ?></span>
                        <a href="/bella-vista-dining/customer/my-orders.php?receipt=<?= urlencode((string)$orderRecord['order_reference']) ?>" class="btn btn-gold btn-sm">View Receipt</a>
                    </div>
                </div>

                <div class="track-stepper">
                    <?php foreach ($stages as $stepNum => $label): ?>
                        <?php
                        $cls = '';
                        if ($stepNum < $currentStage) {
                            $cls = 'is-done';
                        } elseif ($stepNum === $currentStage) {
                            $cls = 'is-active';
                        }
                        ?>
                        <div class="track-step <?= $cls ?>">
                            <div class="track-step-num"><?= $stepNum < $currentStage ? '&#10003;' : $stepNum ?></div>
                            <div><?= e($label) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="track-info-grid">
                    <div>
                        <div class="track-info-row"><span>Customer</span><strong><?= e((string)$orderRecord['customer_name']) ?></strong></div>
                        <div class="track-info-row"><span>Order Status</span><strong><?= e((string)$orderRecord['order_status']) ?></strong></div>
                        <div class="track-info-row"><span>Payment Status</span><strong><?= e((string)$orderRecord['payment_status']) ?></strong></div>
                        <div class="track-info-row"><span>Reservation / Table</span><strong><?= e((string)($orderRecord['reservation_ref'] ?: 'Standalone Order')) ?><?= !empty($orderRecord['table_code']) ? ' (' . e((string)$orderRecord['table_code']) . ')' : '' ?></strong></div>
                    </div>
                    <div>
                        <div class="track-info-row"><span>Food Subtotal</span><strong><?= format_peso((float)$orderRecord['food_subtotal']) ?></strong></div>
                        <div class="track-info-row"><span>Reservation Fee</span><strong><?= format_peso((float)$orderRecord['reservation_fee']) ?></strong></div>
                        <div class="track-info-row"><span>Total Amount</span><strong><?= format_peso((float)$orderRecord['total_amount']) ?></strong></div>
                        <div class="track-info-row"><span>Remaining Balance</span><strong><?= format_peso((float)$orderRecord['remaining_balance']) ?></strong></div>
                    </div>
                </div>

                <div class="bvd-table-wrap">
                    <table class="bvd-table">
                        <thead>
                            <tr><th>Dish</th><th>Quantity</th><th>Line Total</th><th>Special Instructions</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orderItemsList as $oi): ?>
                                <tr>
                                    <td><strong><?= e((string)$oi['item_name']) ?></strong></td>
                                    <td><?= (int)$oi['quantity'] ?></td>
                                    <td><strong><?= format_peso((float)$oi['line_total']) ?></strong></td>
                                    <td><?= e((string)($oi['special_instructions'] ?: '—')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>