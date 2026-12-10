<?php
// File: customer/my-orders.php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_role(['customer', 'admin']);
require_once __DIR__ . '/../includes/header.php';

$uid = (int)$_SESSION['user_id'];

$ordersStmt = $pdo->prepare("
    SELECT o.*, r.reference_code AS reservation_ref, t.table_code, t.table_name
    FROM orders o
    LEFT JOIN reservations r ON o.reservation_id = r.reservation_id
    LEFT JOIN tables t ON o.table_id = t.table_id
    WHERE o.user_id = :u
    ORDER BY o.order_id DESC
");
$ordersStmt->execute([':u' => $uid]);
$orders = $ordersStmt->fetchAll();

$paymentsStmt = $pdo->prepare("
    SELECT p.*, o.order_reference
    FROM payments p
    JOIN orders o ON p.order_id = o.order_id
    WHERE p.user_id = :u
    ORDER BY p.payment_id DESC
");
$paymentsStmt->execute([':u' => $uid]);
$payments = $paymentsStmt->fetchAll();

$receiptOrder = null;
$receiptItems = [];
$receiptPayments = [];
$receiptRef = trim((string)($_GET['receipt'] ?? ''));

if ($receiptRef !== '') {
    $rcStmt = $pdo->prepare("
        SELECT o.*, r.reference_code AS reservation_ref, t.table_code, t.table_name
        FROM orders o
        LEFT JOIN reservations r ON o.reservation_id = r.reservation_id
        LEFT JOIN tables t ON o.table_id = t.table_id
        WHERE o.order_reference = :ref AND o.user_id = :u
        LIMIT 1
    ");
    $rcStmt->execute([':ref' => $receiptRef, ':u' => $uid]);
    $receiptOrder = $rcStmt->fetch();

    if ($receiptOrder) {
        $riStmt = $pdo->prepare("
            SELECT oi.*, m.item_name
            FROM order_items oi
            JOIN menu_items m ON oi.item_id = m.item_id
            WHERE oi.order_id = :oid
        ");
        $riStmt->execute([':oid' => (int)$receiptOrder['order_id']]);
        $receiptItems = $riStmt->fetchAll();

        $rpStmt = $pdo->prepare("SELECT * FROM payments WHERE order_id = :oid ORDER BY payment_id ASC");
        $rpStmt->execute([':oid' => (int)$receiptOrder['order_id']]);
        $receiptPayments = $rpStmt->fetchAll();
    }
}

function ord_status_class(string $status): string {
    $s = strtolower(trim($status));
    if (in_array($s, ['verified paid', 'paid', 'completed', 'served'], true)) return 'is-green';
    if (in_array($s, ['preparing', 'partially paid'], true)) return 'is-blue';
    if (in_array($s, ['cancelled', 'rejected'], true)) return 'is-red';
    return 'is-amber';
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
    .cp-card-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding-bottom: 12px;
        margin-bottom: 14px;
        border-bottom: 1px solid rgba(205, 163, 79, 0.35);
    }
    .cp-card-head h3 { font-family: 'Cormorant Garamond', serif; font-size: 1.55rem; color: #162E1F; margin: 0; }
    .cp-badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 0.73rem; font-weight: 700; }
    .cp-badge.is-green { background: #E6F4EC; color: #165B33; border: 1px solid #9BD4B3; }
    .cp-badge.is-amber { background: #FDF3DC; color: #8A5A00; border: 1px solid #E9C77B; }
    .cp-badge.is-blue  { background: #E7F0FA; color: #1C4F82; border: 1px solid #9EC2E6; }
    .cp-badge.is-red   { background: #FBEAEA; color: #962828; border: 1px solid #E5A3A3; }
    .cp-empty { text-align: center; padding: 26px 14px; background: rgba(250, 247, 239, 0.8); border: 1px dashed #D6CBB4; border-radius: 12px; color: #6B776D; font-size: 0.86rem; }

    /* Official Receipt Paper */
    .receipt-wrapper { max-width: 720px; margin: 0 auto 28px; }
    .receipt-toolbar {
        display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;
        background: rgba(255, 255, 255, 0.88); backdrop-filter: blur(10px);
        border: 1px solid rgba(182, 152, 92, 0.42); border-radius: 14px;
        padding: 12px 18px; margin-bottom: 14px; box-shadow: 0 6px 18px rgba(24, 42, 27, 0.06);
    }
    .proper-receipt-paper {
        background: rgba(255, 255, 255, 0.95); border: 1px solid #D7CCB5; border-top: 6px solid #1E3F2B; border-bottom: 6px solid #1E3F2B;
        border-radius: 6px; padding: 34px 36px; box-shadow: 0 18px 42px rgba(22, 46, 31, 0.14); color: #1A241C;
    }
    .receipt-brand-header { text-align: center; padding-bottom: 18px; border-bottom: 2px dashed #CFC5AF; margin-bottom: 20px; }
    .receipt-brand-header h2 { font-family: 'Cormorant Garamond', serif; font-size: 2.05rem; letter-spacing: 0.04em; color: #162E1F; margin: 0 0 4px; text-transform: uppercase; }
    .receipt-brand-sub { font-size: 0.8rem; color: #5C685E; line-height: 1.5; }
    .receipt-doc-title { display: inline-block; margin-top: 12px; padding: 4px 16px; background: #F5EFE2; border: 1px solid #C5A467; border-radius: 4px; font-size: 0.76rem; font-weight: 800; letter-spacing: 0.16em; text-transform: uppercase; color: #183222; }
    .receipt-meta-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; padding-bottom: 18px; border-bottom: 1.5px dashed #CFC5AF; margin-bottom: 20px; font-size: 0.84rem; }
    @media (max-width: 580px) { .receipt-meta-grid { grid-template-columns: 1fr; } .proper-receipt-paper { padding: 22px 18px; } }
    .receipt-meta-block div { margin-bottom: 5px; display: flex; justify-content: space-between; gap: 10px; }
    .receipt-meta-block span { color: #667368; }
    .receipt-meta-block strong { color: #162E1F; text-align: right; }
    .receipt-items-table { width: 100%; border-collapse: collapse; margin-bottom: 18px; font-size: 0.86rem; }
    .receipt-items-table th { text-align: left; padding: 9px 8px; border-top: 1.5px solid #183222; border-bottom: 1.5px solid #183222; font-size: 0.74rem; text-transform: uppercase; letter-spacing: 0.08em; color: #183222; background: #FAF8F2; }
    .receipt-items-table th.num, .receipt-items-table td.num { text-align: right; }
    .receipt-items-table th.ctr, .receipt-items-table td.ctr { text-align: center; }
    .receipt-items-table td { padding: 10px 8px; border-bottom: 1px dashed #E2DAC8; color: #222F25; }
    .receipt-totals-wrap { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 20px; padding-top: 6px; }
    .receipt-stamp-box { border: 2px solid #2E6F4E; color: #2E6F4E; padding: 8px 16px; border-radius: 6px; font-weight: 800; font-size: 0.82rem; letter-spacing: 0.12em; text-transform: uppercase; transform: rotate(-2deg); margin-top: 8px; }
    .receipt-stamp-box.is-pending { border-color: #B47B1B; color: #B47B1B; }
    .receipt-totals-table { width: 100%; max-width: 310px; margin-left: auto; font-size: 0.88rem; }
    .receipt-tot-row { display: flex; justify-content: space-between; padding: 5px 0; color: #556357; }
    .receipt-tot-row strong { color: #162E1F; }
    .receipt-tot-row.grand { border-top: 2px solid #183222; border-bottom: 2px solid #183222; margin: 8px 0; padding: 9px 0; font-size: 1.08rem; font-weight: 800; color: #162E1F; }
    .receipt-footer-note { margin-top: 24px; padding-top: 16px; border-top: 2px dashed #CFC5AF; text-align: center; font-size: 0.78rem; color: #667368; line-height: 1.6; }

    @media print {
        body * { visibility: hidden; }
        #printableOrderReceipt, #printableOrderReceipt * { visibility: visible; }
        #printableOrderReceipt { position: absolute; left: 0; top: 0; width: 100%; max-width: 100%; box-shadow: none; border: 1px solid #999; padding: 20px; }
    }
</style>

<section class="cp-shell">
    <div class="cp-container">

        <div class="cp-hero">
            <div>
                <span class="cp-eyebrow">Orders, Payments &amp; Receipts</span>
                <h2>My Orders &amp; Receipts</h2>
                <p>View, print, or download your official Bella Vista Dining receipts and payment history.</p>
            </div>
            <a href="/bella-vista-dining/menu.php" class="btn btn-gold btn-sm" style="border-radius:999px; font-weight:700;">+ Order More Food</a>
        </div>

        <nav class="cp-nav-bar">
            <a href="/bella-vista-dining/customer/dashboard.php" class="cp-nav-pill">Overview</a>
            <a href="/bella-vista-dining/customer/my-reservations.php" class="cp-nav-pill">My Reservations</a>
            <a href="/bella-vista-dining/customer/my-orders.php" class="cp-nav-pill is-active">My Orders &amp; Receipts</a>
            <a href="/bella-vista-dining/customer/order-tracking.php" class="cp-nav-pill">Track Order</a>
            <a href="/bella-vista-dining/customer/profile.php" class="cp-nav-pill">My Profile</a>
            <a href="/bella-vista-dining/feedback.php" class="cp-nav-pill">Rate &amp; Feedback</a>
        </nav>

        <?php if ($receiptOrder): ?>
            <?php
            $isPaidReceipt = in_array((string)$receiptOrder['payment_status'], ['Paid', 'Verified Paid'], true);
            $vatSales = round(((float)$receiptOrder['total_amount']) / 1.12, 2);
            $vatAmount = round(((float)$receiptOrder['total_amount']) - $vatSales, 2);
            ?>
            <div class="receipt-wrapper">
                <div class="receipt-toolbar">
                    <span style="font-size:0.85rem; font-weight:700; color:#183222;">Official Receipt: <?= e((string)$receiptOrder['order_reference']) ?></span>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <button type="button" onclick="window.print()" class="btn btn-primary btn-sm">&#128424; Print Receipt</button>
                        <button type="button" onclick="downloadReceiptFile('printableOrderReceipt', 'Receipt-<?= e((string)$receiptOrder['order_reference']) ?>.html')" class="btn btn-gold btn-sm">&#11015; Download Receipt</button>
                        <a href="/bella-vista-dining/customer/my-orders.php" class="btn btn-outline-green btn-sm">Close</a>
                    </div>
                </div>

                <div id="printableOrderReceipt" class="proper-receipt-paper">
                    <div class="receipt-brand-header">
                        <h2>Bella Vista Dining</h2>
                        <div class="receipt-brand-sub">
                            Beside SM City Sto. Tomas, San Roque, Santo Tomas, Batangas<br>
                            Tel: +63 917 555 0198 &bull; Email: reservations@bellavista.ph
                        </div>
                        <div class="receipt-doc-title">Official Dining &amp; Order Receipt</div>
                    </div>

                    <div class="receipt-meta-grid">
                        <div class="receipt-meta-block">
                            <div><span>Receipt / Order No:</span><strong><?= e((string)$receiptOrder['order_reference']) ?></strong></div>
                            <div><span>Date Issued:</span><strong><?= e(date('M d, Y h:i A', strtotime((string)$receiptOrder['created_at']))) ?></strong></div>
                            <div><span>Order Status:</span><strong><?= e((string)$receiptOrder['order_status']) ?></strong></div>
                        </div>
                        <div class="receipt-meta-block">
                            <div><span>Customer Name:</span><strong><?= e((string)$receiptOrder['customer_name']) ?></strong></div>
                            <div><span>Reservation Ref:</span><strong><?= e((string)($receiptOrder['reservation_ref'] ?: 'Walk-In / Standalone')) ?></strong></div>
                            <div><span>Assigned Table:</span><strong><?= !empty($receiptOrder['table_code']) ? e((string)$receiptOrder['table_name'] . ' (' . $receiptOrder['table_code'] . ')') : 'N/A' ?></strong></div>
                        </div>
                    </div>

                    <table class="receipt-items-table">
                        <thead>
                            <tr>
                                <th class="ctr" style="width:52px;">Qty</th>
                                <th>Item Description</th>
                                <th class="num">Unit Price</th>
                                <th class="num">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($receiptItems as $ri): ?>
                                <tr>
                                    <td class="ctr"><strong><?= (int)$ri['quantity'] ?></strong></td>
                                    <td>
                                        <strong><?= e((string)$ri['item_name']) ?></strong>
                                        <?php if (!empty($ri['special_instructions'])): ?>
                                            <div style="font-size:0.76rem; color:#667368;">Note: <?= e((string)$ri['special_instructions']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="num"><?= format_peso((float)$ri['unit_price']) ?></td>
                                    <td class="num"><strong><?= format_peso((float)$ri['line_total']) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if ((float)$receiptOrder['reservation_fee'] > 0): ?>
                                <tr>
                                    <td class="ctr"><strong>1</strong></td>
                                    <td><strong>Table Reservation Fee</strong></td>
                                    <td class="num"><?= format_peso((float)$receiptOrder['reservation_fee']) ?></td>
                                    <td class="num"><strong><?= format_peso((float)$receiptOrder['reservation_fee']) ?></strong></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>

                    <div class="receipt-totals-wrap">
                        <div>
                            <div class="receipt-stamp-box <?= $isPaidReceipt ? '' : 'is-pending' ?>">
                                <?= e((string)$receiptOrder['payment_status']) ?>
                            </div>
                            <?php if (!empty($receiptPayments)): ?>
                                <div style="margin-top:12px; font-size:0.76rem; color:#5C685E;">
                                    <strong>Payment Ref:</strong> <?= e((string)$receiptPayments[0]['reference_number']) ?><br>
                                    <strong>Channel:</strong> <?= e((string)$receiptPayments[0]['payment_channel']) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="receipt-totals-table">
                            <div class="receipt-tot-row"><span>Food Subtotal</span><strong><?= format_peso((float)$receiptOrder['food_subtotal']) ?></strong></div>
                            <div class="receipt-tot-row"><span>Reservation Fee</span><strong><?= format_peso((float)$receiptOrder['reservation_fee']) ?></strong></div>
                            <div class="receipt-tot-row" style="font-size:0.78rem;"><span>VATable Sales (12% incl.)</span><span><?= format_peso($vatSales) ?></span></div>
                            <div class="receipt-tot-row" style="font-size:0.78rem;"><span>12% VAT Amount</span><span><?= format_peso($vatAmount) ?></span></div>
                            <div class="receipt-tot-row grand"><span>TOTAL AMOUNT</span><span><?= format_peso((float)$receiptOrder['total_amount']) ?></span></div>
                            <div class="receipt-tot-row"><span>Amount Paid</span><strong><?= format_peso((float)$receiptOrder['paid_amount']) ?></strong></div>
                            <div class="receipt-tot-row"><span>Remaining Balance</span><strong><?= format_peso((float)$receiptOrder['remaining_balance']) ?></strong></div>
                        </div>
                    </div>

                    <div class="receipt-footer-note">
                        Thank you for dining with <strong>Bella Vista Dining</strong>!<br>
                        This document serves as your official electronic order &amp; payment receipt.
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="cp-card">
            <div class="cp-card-head">
                <h3>Order History</h3>
                <span style="font-size:0.78rem; color:#6B776D; font-weight:600;"><?= count($orders) ?> orders</span>
            </div>
            <?php if (empty($orders)): ?>
                <div class="cp-empty">You have not placed any orders yet.</div>
            <?php else: ?>
                <div class="bvd-table-wrap">
                    <table class="bvd-table">
                        <thead>
                            <tr>
                                <th>Order Ref</th>
                                <th>Table / Reservation</th>
                                <th>Total Amount</th>
                                <th>Paid / Balance</th>
                                <th>Order Status</th>
                                <th>Payment Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $o): ?>
                                <tr>
                                    <td><strong><?= e((string)$o['order_reference']) ?></strong><br><small style="color:#6B776D;"><?= e(date('M d, Y', strtotime((string)$o['created_at']))) ?></small></td>
                                    <td><?= e((string)($o['reservation_ref'] ?: 'Standalone')) ?><?= !empty($o['table_code']) ? '<br><small style="color:#6B776D;">' . e((string)$o['table_code']) . '</small>' : '' ?></td>
                                    <td><strong><?= format_peso((float)$o['total_amount']) ?></strong></td>
                                    <td>Paid: <?= format_peso((float)$o['paid_amount']) ?><br><small style="color:#6B776D;">Bal: <?= format_peso((float)$o['remaining_balance']) ?></small></td>
                                    <td><span class="cp-badge <?= ord_status_class((string)$o['order_status']) ?>"><?= e((string)$o['order_status']) ?></span></td>
                                    <td><span class="cp-badge <?= ord_status_class((string)$o['payment_status']) ?>"><?= e((string)$o['payment_status']) ?></span></td>
                                    <td style="display:flex; gap:6px; flex-wrap:wrap;">
                                        <a href="?receipt=<?= urlencode((string)$o['order_reference']) ?>" class="btn btn-outline-green btn-sm">Receipt</a>
                                        <a href="/bella-vista-dining/customer/order-tracking.php?ref=<?= urlencode((string)$o['order_reference']) ?>" class="btn btn-gold btn-sm">Track</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="cp-card" style="margin-bottom:0;">
            <div class="cp-card-head">
                <h3>Payment Transactions</h3>
                <span style="font-size:0.78rem; color:#6B776D; font-weight:600;"><?= count($payments) ?> transactions</span>
            </div>
            <?php if (empty($payments)): ?>
                <div class="cp-empty">No payment transactions recorded yet.</div>
            <?php else: ?>
                <div class="bvd-table-wrap">
                    <table class="bvd-table">
                        <thead>
                            <tr>
                                <th>Payment Ref</th>
                                <th>Order Ref</th>
                                <th>Channel</th>
                                <th>Amount Paid</th>
                                <th>Remaining</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $p): ?>
                                <tr>
                                    <td><strong><?= e((string)$p['reference_number']) ?></strong></td>
                                    <td><?= e((string)$p['order_reference']) ?></td>
                                    <td><?= e((string)$p['payment_channel']) ?> <small style="color:#6B776D;">(<?= e((string)$p['payment_type']) ?>)</small></td>
                                    <td><strong><?= format_peso((float)$p['amount_paid']) ?></strong></td>
                                    <td><?= format_peso((float)$p['remaining_balance']) ?></td>
                                    <td><span class="cp-badge <?= ord_status_class((string)$p['status']) ?>"><?= e((string)$p['status']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    </div>
</section>

<script>
function downloadReceiptFile(elementId, filename) {
    const receiptEl = document.getElementById(elementId);
    if (!receiptEl) return;

    const htmlDoc = `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>${filename}</title>
<style>
    body { font-family: 'Segoe UI', Arial, sans-serif; background: #F5F2EB; padding: 28px; color: #1A241C; }
    .proper-receipt-paper { max-width: 680px; margin: 0 auto; background: #FFFFFF; border: 1px solid #CFC5AF; border-top: 6px solid #1E3F2B; border-bottom: 6px solid #1E3F2B; padding: 32px 34px; }
    .receipt-brand-header { text-align: center; padding-bottom: 16px; border-bottom: 2px dashed #CFC5AF; margin-bottom: 18px; }
    .receipt-brand-header h2 { margin: 0 0 4px; color: #162E1F; letter-spacing: 1px; }
    .receipt-brand-sub { font-size: 13px; color: #5C685E; line-height: 1.5; }
    .receipt-doc-title { display: inline-block; margin-top: 10px; padding: 4px 14px; background: #F5EFE2; border: 1px solid #C5A467; font-size: 12px; font-weight: bold; letter-spacing: 1.5px; }
    .receipt-meta-grid { display: flex; justify-content: space-between; gap: 20px; padding-bottom: 16px; border-bottom: 1.5px dashed #CFC5AF; margin-bottom: 18px; font-size: 13px; }
    .receipt-meta-block { width: 48%; }
    .receipt-meta-block div { display: flex; justify-content: space-between; margin-bottom: 5px; }
    .receipt-items-table { width: 100%; border-collapse: collapse; margin-bottom: 18px; font-size: 13px; }
    .receipt-items-table th { text-align: left; padding: 8px; border-top: 1.5px solid #183222; border-bottom: 1.5px solid #183222; background: #FAF8F2; }
    .receipt-items-table td { padding: 9px 8px; border-bottom: 1px dashed #E2DAC8; }
    .num { text-align: right !important; }
    .ctr { text-align: center !important; }
    .receipt-totals-wrap { display: flex; justify-content: space-between; align-items: flex-start; }
    .receipt-stamp-box { border: 2px solid #2E6F4E; color: #2E6F4E; padding: 6px 14px; font-weight: bold; font-size: 13px; letter-spacing: 1px; display: inline-block; }
    .receipt-stamp-box.is-pending { border-color: #B47B1B; color: #B47B1B; }
    .receipt-totals-table { width: 290px; font-size: 14px; }
    .receipt-tot-row { display: flex; justify-content: space-between; padding: 4px 0; }
    .receipt-tot-row.grand { border-top: 2px solid #183222; border-bottom: 2px solid #183222; margin: 8px 0; padding: 8px 0; font-weight: bold; font-size: 16px; }
    .receipt-footer-note { margin-top: 22px; padding-top: 14px; border-top: 2px dashed #CFC5AF; text-align: center; font-size: 12px; color: #667368; line-height: 1.6; }
</style>
</head>
<body>${receiptEl.outerHTML}</body>
</html>`;

    const blob = new Blob([htmlDoc], { type: 'text/html;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>