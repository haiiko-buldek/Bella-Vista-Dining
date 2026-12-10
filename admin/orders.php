<?php
// File: admin/orders.php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin_layout.php';

require_role(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? null)) {
    $targetId   = (int)($_POST['target_id'] ?? 0);
    $actionType = (string)($_POST['action_type'] ?? '');

    if ($targetId > 0) {
        if ($actionType === 'update_order_status') {
            $newStatus = (string)($_POST['order_status'] ?? '');
            $allowed = ['Pending', 'Confirmed', 'Preparing', 'Ready', 'Served', 'Completed', 'Cancelled'];
            if (in_array($newStatus, $allowed, true)) {
                $ordStmt = $pdo->prepare("SELECT paid_amount, refund_status FROM orders WHERE order_id = :id LIMIT 1");
                $ordStmt->execute([':id' => $targetId]);
                $ordInfo = $ordStmt->fetch();

                if ($newStatus === 'Cancelled') {
                    $paidVal       = (float)($ordInfo['paid_amount'] ?? 0);
                    $curRefundStat = (string)($ordInfo['refund_status'] ?? 'None');

                    if ($paidVal > 0 && $curRefundStat !== 'Refunded') {
                        $pdo->prepare("
                            UPDATE orders
                            SET order_status = 'Cancelled',
                                refund_status = 'Pending',
                                refund_amount = :ramt
                            WHERE order_id = :id
                        ")->execute([
                            ':ramt' => round($paidVal, 2),
                            ':id'   => $targetId,
                        ]);
                        set_flash('warning', 'Order cancelled. Refund flagged as Pending (' . format_peso($paidVal) . ').');
                    } else {
                        $pdo->prepare("UPDATE orders SET order_status = 'Cancelled' WHERE order_id = :id")
                            ->execute([':id' => $targetId]);
                        set_flash('success', 'Order status updated to Cancelled.');
                    }
                } else {
                    $pdo->prepare("UPDATE orders SET order_status = :st WHERE order_id = :id")
                        ->execute([':st' => $newStatus, ':id' => $targetId]);
                    set_flash('success', "Order status updated to {$newStatus}.");
                }
            }
        } elseif ($actionType === 'mark_refunded') {
            $refundNote = clean_text($_POST['refund_note'] ?? '');
            $stmt = $pdo->prepare("
                UPDATE orders
                SET refund_status = 'Refunded',
                    refund_note = :note,
                    refunded_at = NOW()
                WHERE order_id = :id
                  AND refund_status = 'Pending'
            ");
            $stmt->execute([
                ':note' => $refundNote !== '' ? $refundNote : 'Refund processed by admin',
                ':id'   => $targetId,
            ]);
            if ($stmt->rowCount() > 0) {
                set_flash('success', 'Order refund marked as Refunded.');
            } else {
                set_flash('info', 'No pending refund found for this order.');
            }
        } elseif ($actionType === 'mark_order_paid') {
            $settleMode  = (string)($_POST['settle_mode'] ?? 'full');
            $channelPick = clean_text($_POST['payment_channel'] ?? 'Onsite Cash') ?: 'Onsite Cash';

            $ordStmt = $pdo->prepare("SELECT * FROM orders WHERE order_id = :id LIMIT 1");
            $ordStmt->execute([':id' => $targetId]);
            $ordRow = $ordStmt->fetch();

            if ($ordRow) {
                $pdo->beginTransaction();
                try {
                    $tot      = (float)$ordRow['total_amount'];
                    $downRate = max(0.10, min(1.00, (float)(get_settings_map($pdo)['downpayment_rate'] ?? 0.50)));
                    $paidAmt  = ($settleMode === 'downpayment') ? round($tot * $downRate, 2) : $tot;
                    $remBal   = round(max(0.0, $tot - $paidAmt), 2);
                    $payStat  = ($remBal <= 0.009) ? 'Paid' : 'Partially Paid';
                    $payType  = ($settleMode === 'downpayment') ? 'Downpayment' : 'Full Payment';
                    $newOrdSt = in_array(trim((string)$ordRow['order_status']), ['', 'Pending', 'Awaiting Payment'], true)
                        ? 'Confirmed'
                        : (string)$ordRow['order_status'];

                    $pdo->prepare("
                        UPDATE orders
                        SET payment_status = :ps,
                            paid_amount = :pa,
                            remaining_balance = :rb,
                            order_status = :os
                        WHERE order_id = :id
                    ")->execute([
                        ':ps' => $payStat,
                        ':pa' => $paidAmt,
                        ':rb' => $remBal,
                        ':os' => $newOrdSt,
                        ':id' => $targetId,
                    ]);

                    $pCheck = $pdo->prepare("SELECT payment_id FROM payments WHERE order_id = :id ORDER BY payment_id DESC LIMIT 1");
                    $pCheck->execute([':id' => $targetId]);
                    $existingPay = $pCheck->fetch();

                    if ($existingPay) {
                        $pdo->prepare("
                            UPDATE payments
                            SET payment_channel = :ch,
                                payment_type = :pt,
                                status = 'Verified Paid',
                                amount_paid = :ap,
                                remaining_balance = :rb,
                                webhook_verified_at = NOW()
                            WHERE payment_id = :pid
                        ")->execute([
                            ':ch'  => $channelPick,
                            ':pt'  => $payType,
                            ':ap'  => $paidAmt,
                            ':rb'  => $remBal,
                            ':pid' => (int)$existingPay['payment_id'],
                        ]);
                    } else {
                        $refGen = 'PAY-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                        $pdo->prepare("
                            INSERT INTO payments (
                                order_id, user_id, payment_channel, payment_type, gateway_provider,
                                reference_number, amount_paid, remaining_balance, status, webhook_verified_at
                            ) VALUES (
                                :oid, :uid, :ch, :pt, 'Admin Settlement',
                                :ref, :ap, :rb, 'Verified Paid', NOW()
                            )
                        ")->execute([
                            ':oid' => $targetId,
                            ':uid' => (int)$ordRow['user_id'],
                            ':ch'  => $channelPick,
                            ':pt'  => $payType,
                            ':ref' => $refGen,
                            ':ap'  => $paidAmt,
                            ':rb'  => $remBal,
                        ]);
                    }

                    if (!empty($ordRow['reservation_id']) && (float)$ordRow['reservation_fee'] > 0) {
                        $pdo->prepare("
                            UPDATE reservation_payments
                            SET payment_status = 'Paid',
                                payment_method = :pm,
                                paid_at = NOW()
                            WHERE reservation_id = :rid
                        ")->execute([
                            ':pm'  => $channelPick,
                            ':rid' => (int)$ordRow['reservation_id'],
                        ]);
                    }

                    $pdo->commit();
                    set_flash('success', "Order {$ordRow['order_reference']} marked as {$payStat} ({$payType} via {$channelPick}).");
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    set_flash('error', "Failed to update payment: " . $e->getMessage());
                }
            }
        } elseif ($actionType === 'update_res_status') {
            $newStatus = (string)($_POST['res_status'] ?? '');
            $allowed = ['Pending', 'Confirmed', 'Cancelled', 'Completed'];
            if (in_array($newStatus, $allowed, true)) {
                $pdo->prepare("UPDATE reservations SET status = :st WHERE reservation_id = :id")
                    ->execute([':st' => $newStatus, ':id' => $targetId]);
                set_flash('success', "Reservation status updated to {$newStatus}.");
            }
        } elseif ($actionType === 'mark_res_paid') {
            $pdo->prepare("UPDATE reservation_payments SET payment_status = 'Paid', paid_at = NOW() WHERE reservation_id = :id")
                ->execute([':id' => $targetId]);
            $pdo->prepare("UPDATE reservations SET status = 'Confirmed' WHERE reservation_id = :id AND status = 'Pending'")
                ->execute([':id' => $targetId]);
            set_flash('success', "Reservation fee marked as Paid.");
        }
    }
    header('Location: /bella-vista-dining/admin/orders.php');
    exit;
}

$orderSql = "
    SELECT
        o.*,
        t.table_code,
        p.payment_channel,
        p.payment_type,
        p.gateway_transaction_id,
        p.reference_number AS payment_ref
    FROM orders o
    LEFT JOIN tables t ON o.table_id = t.table_id
    LEFT JOIN payments p ON p.payment_id = (
        SELECT p2.payment_id FROM payments p2 WHERE p2.order_id = o.order_id ORDER BY p2.payment_id DESC LIMIT 1
    )
    ORDER BY o.order_id DESC
";
$orders = $pdo->query($orderSql)->fetchAll();

$orderItems = [];
if (!empty($orders)) {
    $ids = implode(',', array_map('intval', array_column($orders, 'order_id')));
    $itemStmt = $pdo->query("SELECT oi.*, m.item_name FROM order_items oi JOIN menu_items m ON oi.item_id = m.item_id WHERE oi.order_id IN ($ids)");
    foreach ($itemStmt->fetchAll() as $item) {
        $orderItems[$item['order_id']][] = $item;
    }
}

$resSql = "
    SELECT r.*, t.table_code, rp.payment_status AS res_pay_status, rp.payment_method AS res_pay_method
    FROM reservations r
    JOIN tables t ON r.table_id = t.table_id
    LEFT JOIN reservation_payments rp ON rp.reservation_id = r.reservation_id
    ORDER BY r.reservation_id DESC
";
$reservations = $pdo->query($resSql)->fetchAll();

// Support optional ?filter=pending from Dashboard KPI link
$initialFilter = trim((string)($_GET['filter'] ?? 'all'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orders &amp; Payments | Bella Vista Admin</title>
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/admin.css?v=<?= time() ?>">
    <style>
        .toolbar-row { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 18px; }
        .tabs-container { display: flex; gap: 10px; flex-wrap: wrap; }
        .tab-btn { padding: 10px 20px; background: rgba(255,255,255,0.92); border: 1px solid var(--border-soft); border-radius: 10px; font-size: 0.86rem; font-weight: 700; color: var(--text-muted); cursor: pointer; transition: 0.2s; }
        .tab-btn:hover { color: var(--text-dark); }
        .tab-btn.active { background: var(--green-900); color: #FFFFFF; border-color: var(--green-900); }

        .sub-filter-bar { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; }
        .sub-pill { padding: 6px 14px; border-radius: 999px; font-size: 0.78rem; font-weight: 700; background: rgba(255,255,255,0.92); border: 1px solid var(--border-soft); color: var(--text-muted); cursor: pointer; }
        .sub-pill.is-active { background: #2E5A3C; color: #FFFFFF; border-color: #2E5A3C; }

        .tab-content { display: none; }
        .tab-content.active { display: block; }

        .card { margin-bottom: 24px; }
        .bvd-table td { vertical-align: top; }

        .badge { padding: 4px 10px; border-radius: 999px; font-size: 0.73rem; font-weight: 700; display: inline-block; }
        .badge-unpaid { background: #FDF1DD; color: #9E6B1E; border: 1px solid #F1D7A8; }
        .badge-partial { background: #E8F1FC; color: #1E4E8C; border: 1px solid #BDD6F5; }
        .badge-paid { background: #E6F4EC; color: #1B6538; border: 1px solid #B7E0C7; }
        .badge-cancelled { background: #FBEAEA; color: #9E2A2A; border: 1px solid #ECC0C0; }
        .badge-method { background: #F3EFE6; color: #243A2C; border: 1px solid #DDD4C2; }
        .badge-plan { background: #EFE8F8; color: #542C85; border: 1px solid #D7C6EE; }

        .settle-box { margin-top: 8px; background: #FAF7EF; border: 1px solid #E5DEC9; border-radius: 10px; padding: 8px; display: flex; flex-direction: column; gap: 5px; max-width: 210px; }
        .settle-box select,
        .settle-box input[type="text"] { padding: 5px 7px; font-size: 0.76rem; border-radius: 6px; border: 1px solid #D2C9B6; background: #fff; }
        .order-items-list { margin: 0; padding-left: 16px; font-size: 0.83rem; color: #4A584F; line-height: 1.55; }
    </style>
</head>
<body class="bvd-admin-body">

<?php render_admin_sidebar('orders'); ?>

<main class="bvd-admin-main">
    <div class="page-header">
        <div class="page-title">
            <span>OPERATIONS CENTER</span>
            <h1>Orders &amp; Payments</h1>
        </div>
    </div>

    <?php render_flash_messages(); ?>

    <div class="toolbar-row">
        <div class="tabs-container" style="margin-bottom:0;">
            <button type="button" class="tab-btn active" onclick="openTab(event, 'tab-orders')">Food Orders (<?= count($orders) ?>)</button>
            <button type="button" class="tab-btn" onclick="openTab(event, 'tab-reservations')">Table Reservations (<?= count($reservations) ?>)</button>
        </div>
        <input type="text" id="ordersSearchBox" placeholder="Search order ref, customer, or table..." style="padding:9px 15px; border:1px solid var(--border-soft); border-radius:999px; width:270px; background:rgba(255,255,255,0.95); font-size:0.85rem;">
    </div>

    <div id="tab-orders" class="tab-content active">
        <div class="sub-filter-bar">
            <button type="button" class="sub-pill <?= $initialFilter === 'all' ? 'is-active' : '' ?>" data-ord-filter="all">All Orders</button>
            <button type="button" class="sub-pill <?= $initialFilter === 'received' ? 'is-active' : '' ?>" data-ord-filter="received">Received / Completed</button>
            <button type="button" class="sub-pill <?= $initialFilter === 'pending' ? 'is-active' : '' ?>" data-ord-filter="pending">Pending / Unpaid</button>
            <button type="button" class="sub-pill <?= $initialFilter === 'incomplete' ? 'is-active' : '' ?>" data-ord-filter="incomplete">Not Completed / Cancelled</button>
        </div>

        <div class="card" style="overflow-x:auto;">
            <table class="bvd-table" id="foodOrdersTable">
                <thead>
                    <tr>
                        <th>Order Ref / Date</th>
                        <th>Customer / Table</th>
                        <th>Items Ordered</th>
                        <th>Total &amp; Paid</th>
                        <th>Method &amp; Plan</th>
                        <th>Payment Status &amp; Settle</th>
                        <th>Order Status &amp; Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($orders)): ?>
                        <tr><td colspan="7" style="text-align:center; padding:30px; color:#888;">No food orders found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($orders as $o):
                            $payStat      = (string)$o['payment_status'];
                            $ordStat      = trim((string)$o['order_status']) ?: 'Pending';
                            $chLabel      = (string)($o['payment_channel'] ?: 'Onsite Cash');
                            $planLabel    = (string)($o['payment_type'] ?: 'Full Payment');
                            $qrRef        = (string)($o['gateway_transaction_id'] ?: ($o['payment_ref'] ?? ''));
                            $refundStat   = (string)($o['refund_status'] ?? 'None');
                            $refundAmt    = (float)($o['refund_amount'] ?? 0);
                            $refundNote   = (string)($o['refund_note'] ?? '');

                            if ($ordStat === 'Cancelled') {
                                $ordBucket = 'incomplete';
                            } elseif ($payStat === 'Paid' || $ordStat === 'Completed') {
                                $ordBucket = 'received';
                            } else {
                                $ordBucket = 'pending';
                            }
                            $searchIndex = strtolower($o['order_reference'] . ' ' . $o['customer_name'] . ' ' . ($o['table_code'] ?? '') . ' ' . $qrRef . ' ' . $refundStat . ' ' . $refundNote);
                        ?>
                            <tr data-ord-bucket="<?= $ordBucket ?>" data-search="<?= e($searchIndex) ?>">
                                <td>
                                    <strong><?= e($o['order_reference']) ?></strong><br>
                                    <small style="color:#6C7870;"><?= date('M d, Y h:i A', strtotime($o['created_at'])) ?></small>
                                </td>
                                <td>
                                    <strong><?= e($o['customer_name']) ?></strong><br>
                                    <small style="color:#6C7870;"><?= $o['table_code'] ? 'Table ' . e($o['table_code']) : 'Standalone' ?></small>
                                </td>
                                <td>
                                    <ul class="order-items-list">
                                        <?php if (isset($orderItems[$o['order_id']])): ?>
                                            <?php foreach ($orderItems[$o['order_id']] as $item): ?>
                                                <li><?= (int)$item['quantity'] ?>x <?= e($item['item_name']) ?></li>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </ul>
                                </td>
                                <td>
                                    <strong style="font-size:0.95rem;"><?= format_peso((float)$o['total_amount']) ?></strong><br>
                                    <small style="color:#1B6538;">Paid: <?= format_peso((float)$o['paid_amount']) ?></small><br>
                                    <?php if ((float)$o['remaining_balance'] > 0): ?>
                                        <small style="color:#B84A14;">Bal: <?= format_peso((float)$o['remaining_balance']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="display:flex; flex-direction:column; gap:5px; align-items:flex-start;">
                                        <span class="badge badge-method"><?= e($chLabel) ?></span>
                                        <span class="badge badge-plan"><?= e($planLabel) ?></span>
                                        <?php if ($qrRef !== ''): ?>
                                            <small style="font-weight:700; color:#182E22;">Ref: <?= e($qrRef) ?></small>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($refundStat === 'Pending'): ?>
                                        <span class="badge badge-unpaid">Refund Pending (<?= format_peso($refundAmt) ?>)</span>
                                        <form method="POST" class="settle-box">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="target_id" value="<?= (int)$o['order_id'] ?>">
                                            <input type="hidden" name="action_type" value="mark_refunded">
                                            <input type="text" name="refund_note" placeholder="GCash / Bank ref or note...">
                                            <button type="submit" class="btn btn-primary btn-sm" style="padding:5px 8px; font-size:0.75rem;">Mark Refunded</button>
                                        </form>
                                    <?php elseif ($refundStat === 'Refunded'): ?>
                                        <span class="badge badge-paid">&#10003; Refunded (<?= format_peso($refundAmt) ?>)</span>
                                        <?php if ($refundNote !== ''): ?>
                                            <div style="margin-top:4px;"><small style="color:#4A584F;">Note: <?= e($refundNote) ?></small></div>
                                        <?php endif; ?>
                                    <?php elseif ($payStat === 'Paid'): ?>
                                        <span class="badge badge-paid">&#10003; Received &amp; Completed</span>
                                    <?php elseif ($ordStat === 'Cancelled'): ?>
                                        <span class="badge badge-cancelled">&#10005; Not Completed</span>
                                    <?php elseif ($payStat === 'Partially Paid'): ?>
                                        <span class="badge badge-partial">&#9679; Downpayment Received</span>
                                        <form method="POST" class="settle-box">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="target_id" value="<?= (int)$o['order_id'] ?>">
                                            <input type="hidden" name="action_type" value="mark_order_paid">
                                            <input type="hidden" name="settle_mode" value="full">
                                            <select name="payment_channel">
                                                <option value="Onsite Cash">Cash</option>
                                                <option value="GCash QR">GCash</option>
                                                <option value="Maya QR">Maya</option>
                                            </select>
                                            <button type="submit" class="btn btn-primary btn-sm" style="padding:5px 8px; font-size:0.75rem;">Complete Full Balance</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="badge badge-unpaid">Pending / Unpaid</span>
                                        <form method="POST" class="settle-box">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="target_id" value="<?= (int)$o['order_id'] ?>">
                                            <input type="hidden" name="action_type" value="mark_order_paid">
                                            <select name="payment_channel">
                                                <option value="Onsite Cash" <?= stripos($chLabel, 'Cash') !== false ? 'selected' : '' ?>>Cash</option>
                                                <option value="GCash QR" <?= stripos($chLabel, 'GCash') !== false ? 'selected' : '' ?>>GCash</option>
                                                <option value="Maya QR" <?= stripos($chLabel, 'Maya') !== false ? 'selected' : '' ?>>Maya</option>
                                            </select>
                                            <select name="settle_mode">
                                                <option value="full" <?= $planLabel === 'Full Payment' ? 'selected' : '' ?>>Full Payment</option>
                                                <option value="downpayment" <?= $planLabel === 'Downpayment' ? 'selected' : '' ?>>Downpayment (50%)</option>
                                            </select>
                                            <button type="submit" class="btn btn-primary btn-sm" style="padding:5px 8px; font-size:0.75rem;">Mark Paid</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <form method="POST" style="display:flex; gap:5px; margin:0;">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="target_id" value="<?= (int)$o['order_id'] ?>">
                                        <input type="hidden" name="action_type" value="update_order_status">
                                        <select name="order_status" style="padding:6px 8px; border-radius:8px; border:1px solid #D5CEC0; font-size:0.8rem;">
                                            <?php foreach (['Pending', 'Confirmed', 'Preparing', 'Ready', 'Served', 'Completed', 'Cancelled'] as $st): ?>
                                                <option value="<?= $st ?>" <?= $ordStat === $st ? 'selected' : '' ?>><?= $st ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-primary btn-sm" style="padding:6px 10px; font-size:0.76rem; background:#182E22; color:#fff; border:none; border-radius:8px;">Save</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div id="tab-reservations" class="tab-content">
        <div class="card" style="overflow-x:auto;">
            <table class="bvd-table" id="resPaymentsTable">
                <thead>
                    <tr>
                        <th>Ref</th>
                        <th>Customer</th>
                        <th>Table / Guests</th>
                        <th>Date &amp; Slot</th>
                        <th>Reservation Fee</th>
                        <th>Fee Payment</th>
                        <th>Status &amp; Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($reservations)): ?>
                        <tr><td colspan="7" style="text-align:center; padding:30px; color:#888;">No reservations found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($reservations as $r):
                            $rpStat = (string)($r['res_pay_status'] ?: 'Unpaid');
                            $rSearch = strtolower($r['reference_code'] . ' ' . $r['customer_name'] . ' ' . $r['table_code']);
                        ?>
                            <tr data-search="<?= e($rSearch) ?>">
                                <td><strong><?= e($r['reference_code']) ?></strong></td>
                                <td><?= e($r['customer_name']) ?><br><small style="color:#6C7870;"><?= e($r['customer_phone']) ?></small></td>
                                <td><?= e($r['table_code']) ?><br><small style="color:#6C7870;"><?= (int)($r['guest_count'] ?? $r['party_size'] ?? 2) ?> Guests</small></td>
                                <td><?= date('M d, Y', strtotime($r['reservation_date'])) ?><br><small style="color:#6C7870;"><?= e($r['time_slot']) ?></small></td>
                                <td><strong><?= format_peso((float)$r['reservation_fee']) ?></strong></td>
                                <td>
                                    <?php if ($rpStat === 'Paid' || (float)$r['reservation_fee'] <= 0): ?>
                                        <span class="badge badge-paid"><?= (float)$r['reservation_fee'] <= 0 ? 'No Fee' : 'Paid' ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-unpaid"><?= e($rpStat) ?></span>
                                        <form method="POST" style="margin-top:5px;">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="target_id" value="<?= (int)$r['reservation_id'] ?>">
                                            <input type="hidden" name="action_type" value="mark_res_paid">
                                            <button type="submit" class="btn btn-primary btn-sm" style="padding:4px 8px; font-size:0.74rem;">Mark Paid</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <form method="POST" style="display:flex; gap:5px; margin:0;">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="target_id" value="<?= (int)$r['reservation_id'] ?>">
                                        <input type="hidden" name="action_type" value="update_res_status">
                                        <select name="res_status" style="padding:6px 8px; border-radius:8px; border:1px solid #D5CEC0; font-size:0.8rem;">
                                            <?php foreach (['Pending', 'Confirmed', 'Cancelled', 'Completed'] as $rst): ?>
                                                <option value="<?= $rst ?>" <?= $r['status'] === $rst ? 'selected' : '' ?>><?= $rst ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-primary btn-sm" style="padding:6px 10px; font-size:0.76rem; background:#182E22; color:#fff; border:none; border-radius:8px;">Save</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<script>
function openTab(evt, tabId) {
    document.querySelectorAll('.tab-content').forEach(el => el.classList.remove('active'));
    document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
    document.getElementById(tabId).classList.add('active');
    evt.currentTarget.classList.add('active');
}

document.addEventListener('DOMContentLoaded', function() {
    let activeBucket = "<?= e($initialFilter) ?>";
    const searchInput = document.getElementById('ordersSearchBox');

    function filterOrderRows() {
        const q = (searchInput.value || '').trim().toLowerCase();
        document.querySelectorAll('#foodOrdersTable tbody tr[data-ord-bucket]').forEach(row => {
            const bucket = row.getAttribute('data-ord-bucket');
            const hay = row.getAttribute('data-search') || '';
            const matchBucket = (activeBucket === 'all' || bucket === activeBucket);
            const matchSearch = (q === '' || hay.includes(q));
            row.style.display = (matchBucket && matchSearch) ? '' : 'none';
        });

        document.querySelectorAll('#resPaymentsTable tbody tr[data-search]').forEach(row => {
            const hay = row.getAttribute('data-search') || '';
            row.style.display = (q === '' || hay.includes(q)) ? '' : 'none';
        });
    }

    document.querySelectorAll('.sub-pill').forEach(pill => {
        pill.addEventListener('click', function() {
            document.querySelectorAll('.sub-pill').forEach(p => p.classList.remove('is-active'));
            this.classList.add('is-active');
            activeBucket = this.getAttribute('data-ord-filter');
            filterOrderRows();
        });
    });

    searchInput?.addEventListener('input', filterOrderRows);
    filterOrderRows();
});
</script>
</body>
</html>