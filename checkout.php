<?php
// File: checkout.php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (!is_logged_in()) {
    $_SESSION['redirect_after_login'] = '/bella-vista-dining/checkout.php';
    set_flash('warning', 'Please log in to complete checkout.');
    header('Location: /bella-vista-dining/login.php');
    exit;
}

$uid = (int)$_SESSION['user_id'];
$summary = sync_user_cart_summary($pdo, $uid);
$cartItems = $summary['items'];

if (empty($cartItems)) {
    set_flash('warning', 'Your cart is empty. Add menu items before checking out.');
    header('Location: /bella-vista-dining/menu.php');
    exit;
}

$settings    = get_settings_map($pdo);
$downRate    = max(0.10, min(1.00, (float)($settings['downpayment_rate'] ?? 0.50)));
$gcashNumber = (string)($settings['gcash_number'] ?? '0917 555 0198');
$mayaNumber  = (string)($settings['maya_number'] ?? '0917 555 0198');
$accountName = (string)($settings['payment_account_name'] ?? 'Bella Vista Dining');

$foodSubtotal   = (float)$summary['subtotal'];
$linkedResId    = $summary['reservation_id'];
$linkedRes      = null;
$tableId        = null;
$reservationFee = 0.0;

if ($linkedResId) {
    $rStmt = $pdo->prepare("
        SELECT r.*, t.table_code, t.zone_type
        FROM reservations r
        JOIN tables t ON r.table_id = t.table_id
        WHERE r.reservation_id = :rid AND r.user_id = :uid
        LIMIT 1
    ");
    $rStmt->execute([':rid' => $linkedResId, ':uid' => $uid]);
    $linkedRes = $rStmt->fetch();
    if ($linkedRes) {
        $tableId = (int)$linkedRes['table_id'];
        $rpStmt = $pdo->prepare("SELECT payment_status FROM reservation_payments WHERE reservation_id = :rid ORDER BY res_payment_id DESC LIMIT 1");
        $rpStmt->execute([':rid' => $linkedResId]);
        $rpRow = $rpStmt->fetch();
        $alreadyPaid = ($rpRow && (string)$rpRow['payment_status'] === 'Paid');
        if (!$alreadyPaid) {
            $reservationFee = (float)$linkedRes['reservation_fee'];
        }
    }
}

$totalAmount       = round($foodSubtotal + $reservationFee, 2);
$downpaymentAmount = round($totalAmount * $downRate, 2);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? null)) {
    $custName  = clean_text($_POST['customer_name'] ?? '') ?: (string)$_SESSION['full_name'];
    $custEmail = strtolower(trim((string)($_POST['customer_email'] ?? ''))) ?: (string)$_SESSION['email'];
    $custPhone = trim((string)($_POST['customer_phone'] ?? '')) ?: (string)$_SESSION['phone'];

    $channel    = (string)($_POST['payment_channel'] ?? 'GCash QR');
    $payPlan    = (string)($_POST['payment_plan'] ?? 'full');
    $payTiming  = (string)($_POST['payment_timing'] ?? 'pay_now');
    $qrRefNo    = preg_replace('/\s+/', '', trim((string)($_POST['qr_reference_number'] ?? ''))) ?? '';
    $orderNotes = clean_text($_POST['special_instructions'] ?? '');

    [$mailOk, $mailErr] = validate_strict_email($custEmail);
    $validChannels = ['GCash QR', 'Maya QR', 'Onsite Cash', 'Onsite Card'];
    $isQrChannel   = in_array($channel, ['GCash QR', 'Maya QR'], true);
    $isPayLater    = ($isQrChannel && $payTiming === 'pay_later');

    $isDuplicateRef = false;
    if ($isQrChannel && !$isPayLater && $qrRefNo !== '') {
        if (!empty($_SESSION['bvd_used_qr_refs'][$qrRefNo])) {
            $isDuplicateRef = true;
        } else {
            try {
                $dupStmt = $pdo->prepare("
                    SELECT 1 FROM payments
                    WHERE reference_number = :ref OR gateway_transaction_id = :ref2
                    LIMIT 1
                ");
                $dupStmt->execute([':ref' => $qrRefNo, ':ref2' => $qrRefNo]);
                if ($dupStmt->fetchColumn() !== false) {
                    $isDuplicateRef = true;
                }
            } catch (Throwable $dupEx) {
                $isDuplicateRef = false;
            }
        }
    }

    if (!validate_full_name($custName)) {
        set_flash('error', 'Please enter a valid alphabetic customer name.');
    } elseif (!$mailOk) {
        set_flash('error', $mailErr);
    } elseif (!validate_ph_phone($custPhone)) {
        set_flash('error', 'Please enter a valid 11-digit (09...) or 12-digit (+639...) mobile number.');
    } elseif (!in_array($channel, $validChannels, true)) {
        set_flash('error', 'Please select a valid payment method.');
    } elseif ($isQrChannel && !$isPayLater && $qrRefNo === '') {
        set_flash('error', 'Please enter your 13-digit QR Payment Reference Number, or select "Pay Later (2 Hrs)".');
    } elseif ($isQrChannel && !$isPayLater && !preg_match('/^[0-9]{13}$/', $qrRefNo)) {
        set_flash('error', 'GCash / QR reference number must be exactly 13 numeric digits.');
    } elseif ($isDuplicateRef) {
        set_flash('error', 'This 13-digit reference number has already been used. Please enter a unique receipt reference number.');
    } elseif ($linkedRes && (string)$linkedRes['zone_type'] === 'standard' && $foodSubtotal < (float)$linkedRes['min_order_required']) {
        set_flash('error', 'Standard tables require a minimum food order of ' . format_peso((float)$linkedRes['min_order_required']) . '.');
    } else {
        $cleanPhone = preg_replace('/\D+/', '', $custPhone) ?? $custPhone;
        $orderRef   = 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $payRef     = ($isQrChannel && !$isPayLater && $qrRefNo !== '')
            ? $qrRefNo
            : ('PAY-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4))));

        $paidNow            = 0.0;
        $remainingBal       = $totalAmount;
        $orderPayStatus     = 'Unpaid';
        $initialOrderStatus = $isQrChannel ? 'Awaiting Payment' : 'Pending';
        $paymentRowStatus   = 'Pending';
        $providerLabel      = $isQrChannel ? ($isPayLater ? 'QR Pay Later (2h)' : 'QR Payment') : 'Onsite Settlement';

        try {
            $pdo->beginTransaction();

            $insOrder = $pdo->prepare("
                INSERT INTO orders (
                    order_reference, user_id, reservation_id, table_id,
                    customer_name, customer_email, customer_phone,
                    food_subtotal, reservation_fee, total_amount, paid_amount, remaining_balance,
                    special_instructions, payment_status, order_status
                ) VALUES (
                    :oref, :uid, :rid, :tid,
                    :cn, :ce, :cp,
                    :fsub, :rfee, :tot, :paid, :rem,
                    :si, :pstat, :ostat
                )
            ");
            $insOrder->execute([
                ':oref'  => $orderRef,
                ':uid'   => $uid,
                ':rid'   => $linkedResId,
                ':tid'   => $tableId,
                ':cn'    => $custName,
                ':ce'    => $custEmail,
                ':cp'    => $cleanPhone,
                ':fsub'  => $foodSubtotal,
                ':rfee'  => $reservationFee,
                ':tot'   => $totalAmount,
                ':paid'  => $paidNow,
                ':rem'   => $remainingBal,
                ':si'    => $orderNotes !== '' ? $orderNotes : null,
                ':pstat' => $orderPayStatus,
                ':ostat' => $initialOrderStatus,
            ]);
            $newOrderId = (int)$pdo->lastInsertId();

            $insItem = $pdo->prepare("
                INSERT INTO order_items (order_id, item_id, quantity, unit_price, line_total, special_instructions)
                VALUES (:oid, :iid, :q, :up, :lt, :si)
            ");
            foreach ($cartItems as $ci) {
                $insItem->execute([
                    ':oid' => $newOrderId,
                    ':iid' => (int)$ci['item_id'],
                    ':q'   => (int)$ci['quantity'],
                    ':up'  => (float)$ci['price'],
                    ':lt'  => (float)$ci['line_total'],
                    ':si'  => $ci['special_instructions'] ?? null,
                ]);
            }

            $insPay = $pdo->prepare("
                INSERT INTO payments (
                    order_id, user_id, payment_channel, payment_type, gateway_provider,
                    gateway_transaction_id, reference_number, amount_paid, remaining_balance,
                    status, webhook_verified_at
                ) VALUES (
                    :oid, :uid, :ch, :pt, :gp,
                    :gtid, :pref, :ap, :rb,
                    :st, NULL
                )
            ");
            $insPay->execute([
                ':oid'  => $newOrderId,
                ':uid'  => $uid,
                ':ch'   => $channel,
                ':pt'   => ($payPlan === 'downpayment') ? 'Downpayment' : 'Full Payment',
                ':gp'   => $providerLabel,
                ':gtid' => (!$isPayLater && $qrRefNo !== '') ? $qrRefNo : null,
                ':pref' => $payRef,
                ':ap'   => $paidNow,
                ':rb'   => $remainingBal,
                ':st'   => $paymentRowStatus,
            ]);

            $cRow = $pdo->prepare("SELECT cart_id FROM carts WHERE user_id = :uid LIMIT 1");
            $cRow->execute([':uid' => $uid]);
            $foundCart = $cRow->fetch();
            if ($foundCart) {
                $pdo->prepare("DELETE FROM cart_items WHERE cart_id = :cid")
                    ->execute([':cid' => (int)$foundCart['cart_id']]);
            }

            $pdo->commit();

            if ($isQrChannel && !$isPayLater && $qrRefNo !== '') {
                $_SESSION['bvd_used_qr_refs'][$qrRefNo] = time();
            }

            if ($isPayLater) {
                $deadlineStr = date('h:i A', strtotime('+2 hours'));
                set_flash('warning', "Order {$orderRef} reserved! Complete your QR payment within 2 hours (until {$deadlineStr}) so Admin can accept your order.");
            } elseif ($isQrChannel) {
                set_flash('success', "Order {$orderRef} submitted! Payment Reference ({$qrRefNo}) sent to Admin for verification.");
            } else {
                set_flash('success', "Order {$orderRef} placed. Payment reference: {$payRef}.");
            }
            header('Location: /bella-vista-dining/customer/order-tracking.php?ref=' . urlencode($orderRef));
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('error', 'Unable to record order at this time.');
        }
    }
}

require_once __DIR__ . '/includes/header.php';
$gcashQrPayload = urlencode("GCASH|{$accountName}|{$gcashNumber}|AMOUNT:" . number_format($totalAmount, 2, '.', ''));
?>

<style>
    .bvd-checkout-wrap {
        padding-top: 96px !important;
        padding-bottom: 64px !important;
    }
    .checkout-layout-grid {
        display: grid;
        grid-template-columns: 1.15fr 0.85fr;
        gap: 28px;
        align-items: start;
    }
    @media (max-width: 900px) {
        .checkout-layout-grid {
            grid-template-columns: 1fr;
        }
    }
    .checkout-card {
        background: #FFFFFF;
        border: 1px solid rgba(182, 152, 92, 0.32);
        border-radius: 20px;
        padding: 30px 32px;
        box-shadow: 0 14px 36px rgba(22, 46, 31, 0.06);
    }
    .checkout-summary-sticky {
        position: sticky;
        top: 96px;
    }
    .qr-payment-panel {
        display: flex;
        flex-direction: column;
        align-items: center;
        background: linear-gradient(180deg, #FCF9F2 0%, #F4EDE0 100%);
        border: 1.5px solid #C8A96E;
        border-radius: 18px;
        padding: 24px 22px;
        margin: 18px 0;
        text-align: center;
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.8);
    }
    .qr-brand-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 6px 18px;
        border-radius: 999px;
        font-size: 0.75rem;
        font-weight: 800;
        letter-spacing: 0.1em;
        text-transform: uppercase;
        background: #1C3B28;
        color: #E3C58A;
        margin: 0 auto 14px;
        box-shadow: 0 4px 10px rgba(28, 59, 40, 0.18);
    }
    .qr-box-frame {
        display: flex;
        align-items: center;
        justify-content: center;
        background: #FFFFFF;
        border: 2.5px solid #1C3B28;
        border-radius: 16px;
        padding: 14px;
        margin: 0 auto 14px;
        box-shadow: 0 10px 24px rgba(22, 46, 31, 0.10);
    }
    .qr-box-frame img {
        width: 190px;
        height: 190px;
        display: block;
    }
    .qr-merchant-info {
        width: 100%;
        font-size: 0.88rem;
        color: #183222;
        line-height: 1.6;
        margin-bottom: 14px;
    }
    .qr-amount-badge {
        display: inline-block;
        background: #FFFFFF;
        border: 1.5px dashed #B6985C;
        padding: 8px 18px;
        border-radius: 10px;
        font-size: 0.96rem;
        font-weight: 700;
        color: #1C3B28;
        margin-top: 8px;
        box-shadow: 0 3px 10px rgba(0,0,0,0.03);
    }
    .timing-radio-grid {
        width: 100%;
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 10px;
        margin: 4px 0 14px;
        text-align: left;
    }
    @media (max-width: 520px) {
        .timing-radio-grid { grid-template-columns: 1fr; }
    }
    .timing-choice {
        display: flex;
        align-items: flex-start;
        gap: 9px;
        background: #FFFFFF;
        border: 1.5px solid #D8D0C0;
        border-radius: 12px;
        padding: 11px 13px;
        cursor: pointer;
        font-size: 0.82rem;
        transition: border-color 0.2s, box-shadow 0.2s;
    }
    .timing-choice:has(input:checked) {
        border-color: #1C3B28;
        background: #F7FBF8;
        box-shadow: 0 4px 12px rgba(28, 59, 40, 0.08);
    }
    .timing-choice input {
        margin-top: 3px;
        width: auto;
        accent-color: #1C3B28;
    }
    .qr-ref-box {
        width: 100%;
        text-align: left;
    }
</style>

<section class="bvd-section bvd-section-cream bvd-checkout-wrap">
    <div class="container">
        <div class="bvd-section-header" style="margin-bottom: 24px;">
            <div>
                <span class="bvd-eyebrow">Order &amp; Payment</span>
                <h2 style="margin: 4px 0 6px; font-size: 2.35rem;">Checkout</h2>
                <p class="bvd-section-subtitle" style="margin:0;">Scan the QR code to pay now, or select Pay Later with a strict 2-hour grace period.</p>
            </div>
        </div>

        <div class="checkout-layout-grid">
            <form method="POST" class="checkout-card">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <h3 style="margin: 0 0 18px; font-family: 'Cormorant Garamond', serif; font-size: 1.65rem; color: #162E1F;">Customer &amp; Payment Details</h3>

                <div class="form-group">
                    <label>Customer Name</label>
                    <input type="text" name="customer_name" value="<?= e((string)$_SESSION['full_name']) ?>" readonly style="background-color: #F4F2EC; cursor: not-allowed;">
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="form-group">
                        <label>Email Address</label>
                        <input type="email" name="customer_email" value="<?= e((string)$_SESSION['email']) ?>" readonly style="background-color: #F4F2EC; cursor: not-allowed;">
                    </div>
                    <div class="form-group">
                        <label>Mobile Number</label>
                        <input type="text" name="customer_phone" value="<?= e((string)$_SESSION['phone']) ?>" readonly style="background-color: #F4F2EC; cursor: not-allowed;">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="form-group">
                        <label>Payment Channel</label>
                        <select name="payment_channel" id="checkoutPayChannel" required>
                            <option value="GCash QR">GCash (Scan QR Code)</option>
                            <option value="Maya QR">Maya (Scan QR Code)</option>
                            <option value="Onsite Cash">Onsite Cash Payment</option>
                            <option value="Onsite Card">Onsite Card Payment</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Payment Option</label>
                        <select name="payment_plan" id="checkoutPayPlan">
                            <option value="full" data-amount="<?= number_format($totalAmount, 2, '.', '') ?>">Full Payment (<?= format_peso($totalAmount) ?>)</option>
                            <option value="downpayment" data-amount="<?= number_format($downpaymentAmount, 2, '.', '') ?>">Downpayment <?= (int)round($downRate * 100) ?>% (<?= format_peso($downpaymentAmount) ?>)</option>
                        </select>
                    </div>
                </div>

                <div id="qrPaymentSection" class="qr-payment-panel">
                    <div class="qr-brand-pill" id="qrChannelBadge">Scan GCash QR to Pay</div>

                    <div class="qr-box-frame">
                        <img
                            id="qrCodeImage"
                            src="https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=<?= $gcashQrPayload ?>"
                            data-gcash-base="https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=<?= urlencode("GCASH|{$accountName}|{$gcashNumber}") ?>"
                            data-maya-base="https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=<?= urlencode("MAYA|{$accountName}|{$mayaNumber}") ?>"
                            alt="Bella Vista Payment QR Code"
                        >
                    </div>

                    <div class="qr-merchant-info">
                        <strong style="font-size: 1rem; color: #162E1F;"><?= e($accountName) ?></strong><br>
                        <span id="qrMobileDisplay">GCash Number: <strong><?= e($gcashNumber) ?></strong></span><br>
                        <div class="qr-amount-badge">
                            Amount to Pay: <span id="qrAmountDisplay"><?= format_peso($totalAmount) ?></span>
                        </div>
                    </div>

                    <div class="timing-radio-grid">
                        <label class="timing-choice">
                            <input type="radio" name="payment_timing" value="pay_now" checked>
                            <span><strong>Pay Now</strong><br><small style="color:#647066;">Enter 13-digit ref no. now</small></span>
                        </label>
                        <label class="timing-choice">
                            <input type="radio" name="payment_timing" value="pay_later">
                            <span><strong>Pay Later (2 Hrs)</strong><br><small style="color:#B9382C;">Auto-cancels after 2 hrs</small></span>
                        </label>
                    </div>

                    <div id="qrRefWrapper" class="qr-ref-box">
                        <label for="qrRefInput" style="font-weight: 700; font-size: 0.84rem; color: #162E1F; margin-bottom: 6px; display: block;">
                            13-Digit GCash / QR Reference Number <span style="color:#B9382C;">*</span>
                        </label>
                        <input
                            type="text"
                            id="qrRefInput"
                            name="qr_reference_number"
                            maxlength="13"
                            minlength="13"
                            pattern="[0-9]{13}"
                            inputmode="numeric"
                            placeholder="Enter 13-digit reference number (e.g., 1234567890123)"
                            style="background: #FFFFFF;"
                            required
                        >
                        <small style="display:block; margin-top:6px; color:#5C685E; font-size:0.77rem;">
                            Must be exactly 13 numeric digits and unique per transaction. Once submitted, Admin will verify and accept your order.
                        </small>
                    </div>

                    <div id="payLaterNotice" style="display:none; width:100%; background:#FFF6F4; border:1px solid #E5A3A3; border-radius:10px; padding:11px 13px; font-size:0.79rem; color:#8E2820; text-align:left;">
                        <strong>2-Hour Grace Period Policy:</strong> Your order will stay on hold (<em>Awaiting Payment</em>) and will <strong>not</strong> be accepted or prepared until paid and verified by Admin within <strong>2 hours</strong>. Unpaid orders after 2 hours are automatically cancelled.
                    </div>
                </div>

                <div class="form-group">
                    <label>Special Instructions</label>
                    <textarea name="special_instructions" rows="2" placeholder="Optional dining or kitchen instructions"></textarea>
                </div>

                <button type="submit" class="btn btn-primary" style="width:100%; padding: 13px; font-size: 0.96rem; border-radius: 12px;">
                    Place Order
                </button>
            </form>

            <div class="checkout-card checkout-summary-sticky">
                <h3 style="margin: 0 0 16px; font-family: 'Cormorant Garamond', serif; font-size: 1.65rem; color: #162E1F;">Order Summary</h3>

                <?php if ($linkedRes): ?>
                    <div style="background: #F4EFE4; border: 1px solid #DFD5C0; border-radius: 12px; padding: 12px 14px; margin-bottom: 16px; font-size: 0.85rem; color: #1A3022;">
                        Linked Reservation: <strong><?= e((string)$linkedRes['reference_code']) ?></strong><br>
                        <span style="color: #647066;">Table <?= e((string)$linkedRes['table_code']) ?> (<?= e(ucfirst((string)$linkedRes['zone_type'])) ?>) &bull; <?= e((string)$linkedRes['reservation_date']) ?></span>
                    </div>
                <?php endif; ?>

                <div style="max-height: 300px; overflow-y: auto; padding-right: 4px;">
                    <?php foreach ($cartItems as $ci): ?>
                        <div style="display:flex; justify-content:space-between; align-items:center; padding:11px 0; border-bottom:1px solid #EFE9DB; font-size:0.9rem;">
                            <div>
                                <strong style="color:#162E1F;"><?= e((string)$ci['item_name']) ?></strong>
                                <span style="color:#647066; font-weight:600;"> &times; <?= (int)$ci['quantity'] ?></span>
                                <?php if (!empty($ci['special_instructions'])): ?>
                                    <div style="font-size:0.78rem; color:#7A857C;">Note: <?= e((string)$ci['special_instructions']) ?></div>
                                <?php endif; ?>
                            </div>
                            <strong style="color:#162E1F;"><?= format_peso((float)$ci['line_total']) ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div style="margin-top:16px; font-size:0.92rem; line-height:1.9; color:#39483E;">
                    <div style="display:flex; justify-content:space-between;"><span>Food Subtotal</span><strong><?= format_peso($foodSubtotal) ?></strong></div>
                    <div style="display:flex; justify-content:space-between;"><span>Reservation Fee</span><strong><?= format_peso($reservationFee) ?></strong></div>
                    <div style="display:flex; justify-content:space-between; border-top:1.5px solid #E5DEC9; padding-top:10px; margin-top:8px; font-size:1.15rem; color:#162E1F;">
                        <strong>Total Payment</strong>
                        <strong><?= format_peso($totalAmount) ?></strong>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const channelSel   = document.getElementById('checkoutPayChannel');
    const planSel      = document.getElementById('checkoutPayPlan');
    const qrSection    = document.getElementById('qrPaymentSection');
    const qrBadge      = document.getElementById('qrChannelBadge');
    const qrImg        = document.getElementById('qrCodeImage');
    const qrMobDisp    = document.getElementById('qrMobileDisplay');
    const qrAmtDisp    = document.getElementById('qrAmountDisplay');
    const qrRefWrapper = document.getElementById('qrRefWrapper');
    const qrRefInput   = document.getElementById('qrRefInput');
    const laterNotice  = document.getElementById('payLaterNotice');
    const timingRadios = document.querySelectorAll('input[name="payment_timing"]');

    const gcashNum = <?= json_encode($gcashNumber) ?>;
    const mayaNum  = <?= json_encode($mayaNumber) ?>;

    if (qrRefInput) {
        qrRefInput.addEventListener('input', function() {
            this.value = this.value.replace(/\D+/g, '').slice(0, 13);
        });
    }

    function updateQrBox() {
        if (!channelSel || !qrSection) return;
        const ch = channelSel.value;
        const isQr = (ch === 'GCash QR' || ch === 'Maya QR');
        const timingVal = document.querySelector('input[name="payment_timing"]:checked')?.value || 'pay_now';
        const isLater = (isQr && timingVal === 'pay_later');

        qrSection.style.display = isQr ? 'flex' : 'none';
        if (qrRefWrapper) qrRefWrapper.style.display = isLater ? 'none' : 'block';
        if (laterNotice) laterNotice.style.display = isLater ? 'block' : 'none';
        if (qrRefInput) qrRefInput.required = (isQr && !isLater);

        if (!isQr) return;

        const selectedOpt = planSel ? planSel.options[planSel.selectedIndex] : null;
        const rawAmt = selectedOpt ? parseFloat(selectedOpt.getAttribute('data-amount') || '0') : 0;
        const formattedAmt = '₱' + rawAmt.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        if (qrAmtDisp) qrAmtDisp.textContent = formattedAmt;

        if (ch === 'Maya QR') {
            if (qrBadge) qrBadge.textContent = 'Scan Maya QR to Pay';
            if (qrMobDisp) qrMobDisp.innerHTML = 'Maya Number: <strong>' + mayaNum + '</strong>';
            if (qrImg) qrImg.src = qrImg.getAttribute('data-maya-base') + encodeURIComponent('|AMOUNT:' + rawAmt.toFixed(2));
        } else {
            if (qrBadge) qrBadge.textContent = 'Scan GCash QR to Pay';
            if (qrMobDisp) qrMobDisp.innerHTML = 'GCash Number: <strong>' + gcashNum + '</strong>';
            if (qrImg) qrImg.src = qrImg.getAttribute('data-gcash-base') + encodeURIComponent('|AMOUNT:' + rawAmt.toFixed(2));
        }
    }

    if (channelSel) channelSel.addEventListener('change', updateQrBox);
    if (planSel) planSel.addEventListener('change', updateQrBox);
    timingRadios.forEach(r => r.addEventListener('change', updateQrBox));
    updateQrBox();
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
```[cite: 10]

---

### 2. Full Code: `customer/my-reservations.php`

```php
<?php
// File: customer/my-reservations.php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_role(['customer', 'admin']);
$uid = (int)$_SESSION['user_id'];

$hasCustomerFoodOrder = false;
try {
    $ordCheck = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = :uid");
    $ordCheck->execute([':uid' => $uid]);
    $hasCustomerFoodOrder = ((int)$ordCheck->fetchColumn()) > 0;
} catch (Throwable $ordEx) {
    $hasCustomerFoodOrder = false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? null)) {
    $action = (string)($_POST['res_action'] ?? '');

    if ($action === 'auto_refund') {
        $resId = (int)($_POST['reservation_id'] ?? 0);
        $stmt = $pdo->prepare("
            SELECT r.*, t.zone_type, t.table_code, t.table_name
            FROM reservations r
            JOIN tables t ON r.table_id = t.table_id
            WHERE r.reservation_id = :rid AND r.user_id = :uid
            LIMIT 1
        ");
        $stmt->execute([':rid' => $resId, ':uid' => $uid]);
        $target = $stmt->fetch();

        if (!$target) {
            set_flash('error', 'Reservation not found.');
        } else {
            $zone = strtolower(trim((string)($target['zone_type'] ?? '')));
            $curStatus = (string)($target['status'] ?? '');

            if ($zone !== 'standard') {
                set_flash('error', 'Automatic refund is only available for Standard tables. Family and VIP table reservations are not eligible for automatic refund.');
            } elseif (!$hasCustomerFoodOrder) {
                set_flash('error', 'Automatic refund requires an existing food order on your account alongside a Standard table reservation.');
            } elseif (in_array(strtolower($curStatus), ['refunded', 'cancelled'], true)) {
                set_flash('warning', 'This reservation is already ' . strtolower($curStatus) . '.');
            } else {
                $refundTxn = 'GCR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                try {
                    $pdo->beginTransaction();
                    $pdo->prepare("UPDATE reservations SET status = 'Refunded' WHERE reservation_id = :rid AND user_id = :uid")
                        ->execute([':rid' => $resId, ':uid' => $uid]);
                    $pdo->prepare("UPDATE reservation_payments SET payment_status = 'Refunded' WHERE reservation_id = :rid")
                        ->execute([':rid' => $resId]);
                    $pdo->commit();

                    $_SESSION['bvd_auto_refunds'][$resId] = $refundTxn;
                    set_flash('success', "Automatic refund processed for {$target['reference_code']} (Standard Table {$target['table_code']}). Refund Ref: {$refundTxn}.");
                } catch (Throwable $refEx) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    set_flash('error', 'Unable to process automatic refund right now.');
                }
            }
        }
        header('Location: /bella-vista-dining/customer/my-reservations.php');
        exit;
    }

    if ($action === 'cancel_reservation') {
        $resId = (int)($_POST['reservation_id'] ?? 0);
        $stmt = $pdo->prepare("
            SELECT r.*, t.zone_type
            FROM reservations r
            JOIN tables t ON r.table_id = t.table_id
            WHERE r.reservation_id = :rid AND r.user_id = :uid
            LIMIT 1
        ");
        $stmt->execute([':rid' => $resId, ':uid' => $uid]);
        $target = $stmt->fetch();

        if (!$target) {
            set_flash('error', 'Reservation not found.');
        } elseif (!in_array((string)$target['status'], ['Pending', 'Confirmed'], true)) {
            set_flash('warning', 'Only Pending or Confirmed reservations can be cancelled.');
        } else {
            $slotStart = explode('–', (string)$target['time_slot'])[0] ?? '10:00 AM';
            $resDt = DateTime::createFromFormat('Y-m-d g:i A', trim((string)$target['reservation_date']) . ' ' . trim($slotStart));
            $nowDt = new DateTime();
            $hoursUntil = $resDt ? (($resDt->getTimestamp() - $nowDt->getTimestamp()) / 3600) : 0;

            if ($hoursUntil < 24) {
                set_flash('error', 'Cancellations must be made at least 24 hours before the scheduled reservation.');
            } else {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE reservations SET status = 'Cancelled' WHERE reservation_id = :rid")
                    ->execute([':rid' => $resId]);

                $zone = (string)$target['zone_type'];
                $isSameDay = ((string)$target['reservation_date'] === date('Y-m-d'));
                if (in_array($zone, ['family', 'vip'], true) && $isSameDay) {
                    $pdo->prepare("UPDATE reservation_payments SET payment_status = 'Forfeited' WHERE reservation_id = :rid")
                        ->execute([':rid' => $resId]);
                } else {
                    $pdo->prepare("UPDATE reservation_payments SET payment_status = 'Refunded' WHERE reservation_id = :rid AND payment_status = 'Paid'")
                        ->execute([':rid' => $resId]);
                }
                $pdo->commit();
                set_flash('success', "Reservation {$target['reference_code']} has been cancelled.");
            }
        }
        header('Location: /bella-vista-dining/customer/my-reservations.php');
        exit;
    }
}

require_once __DIR__ . '/../includes/header.php';

$upcomingStmt = $pdo->prepare("
    SELECT r.*, t.table_code, t.table_name, t.zone_type
    FROM reservations r
    JOIN tables t ON r.table_id = t.table_id
    WHERE r.user_id = :u AND r.reservation_date >= CURDATE() AND r.status IN ('Pending', 'Confirmed')
    ORDER BY r.reservation_date ASC, r.reservation_id DESC
");
$upcomingStmt->execute([':u' => $uid]);
$upcomingRows = $upcomingStmt->fetchAll();

$historyStmt = $pdo->prepare("
    SELECT r.*, t.table_code, t.table_name, t.zone_type
    FROM reservations r
    JOIN tables t ON r.table_id = t.table_id
    WHERE r.user_id = :u AND NOT (r.reservation_date >= CURDATE() AND r.status IN ('Pending', 'Confirmed'))
    ORDER BY r.reservation_date DESC, r.reservation_id DESC
");
$historyStmt->execute([':u' => $uid]);
$historyRows = $historyStmt->fetchAll();

function res_status_class(string $status): string {
    $s = strtolower(trim($status));
    if (in_array($s, ['confirmed', 'completed'], true)) return 'is-green';
    if (in_array($s, ['cancelled', 'no-show', 'refunded'], true)) return 'is-red';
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
    .cp-badge.is-red   { background: #FBEAEA; color: #962828; border: 1px solid #E5A3A3; }
    .cp-empty { text-align: center; padding: 26px 14px; background: rgba(250, 247, 239, 0.8); border: 1px dashed #D6CBB4; border-radius: 12px; color: #6B776D; font-size: 0.86rem; }
</style>

<section class="cp-shell">
    <div class="cp-container">

        <div class="cp-hero">
            <div>
                <span class="cp-eyebrow">Reservations &amp; Booking Receipts</span>
                <h2>My Reservations</h2>
                <p>Access your official booking receipts, rate your dining visit, or manage upcoming table bookings.</p>
            </div>
            <a href="/bella-vista-dining/reservations.php" class="btn btn-gold btn-sm" style="border-radius:999px; font-weight:700;">+ New Reservation</a>
        </div>

        <nav class="cp-nav-bar">
            <a href="/bella-vista-dining/customer/dashboard.php" class="cp-nav-pill">Overview</a>
            <a href="/bella-vista-dining/customer/my-reservations.php" class="cp-nav-pill is-active">My Reservations</a>
            <a href="/bella-vista-dining/customer/my-orders.php" class="cp-nav-pill">My Orders &amp; Receipts</a>
            <a href="/bella-vista-dining/customer/order-tracking.php" class="cp-nav-pill">Track Order</a>
            <a href="/bella-vista-dining/customer/profile.php" class="cp-nav-pill">My Profile</a>
            <a href="/bella-vista-dining/feedback.php" class="cp-nav-pill">Rate &amp; Feedback</a>
        </nav>

        <div class="cp-card">
            <div class="cp-card-head">
                <h3>Upcoming Reservations</h3>
                <span style="font-size:0.78rem; color:#6B776D; font-weight:600;"><?= count($upcomingRows) ?> active</span>
            </div>
            <?php if (empty($upcomingRows)): ?>
                <div class="cp-empty">No upcoming reservations found.</div>
            <?php else: ?>
                <div class="bvd-table-wrap">
                    <table class="bvd-table">
                        <thead>
                            <tr>
                                <th>Reference</th>
                                <th>Table</th>
                                <th>Date &amp; Slot</th>
                                <th>Guests</th>
                                <th>Fee / Min Order</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($upcomingRows as $r):
                                $isStandardZone = (strtolower(trim((string)($r['zone_type'] ?? ''))) === 'standard');
                                $canAutoRefund = $isStandardZone && $hasCustomerFoodOrder;
                                $rid = (int)$r['reservation_id'];
                                $refundRef = $_SESSION['bvd_auto_refunds'][$rid] ?? '';
                            ?>
                                <tr>
                                    <td>
                                        <strong><?= e((string)$r['reference_code']) ?></strong>
                                        <?php if ($refundRef !== ''): ?>
                                            <br><small style="color:#165B33; font-weight:600;">Refund: <?= e($refundRef) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e((string)$r['table_name']) ?> (<?= e((string)$r['table_code']) ?>)</td>
                                    <td><?= e((string)$r['reservation_date']) ?><br><small style="color:#6B776D;"><?= e((string)$r['time_slot']) ?></small></td>
                                    <td><?= (int)$r['guest_count'] ?> pax</td>
                                    <td>Fee: <?= format_peso((float)$r['reservation_fee']) ?><br><small style="color:#6B776D;">Min: <?= format_peso((float)$r['min_order_required']) ?></small></td>
                                    <td><span class="cp-badge <?= res_status_class((string)$r['status']) ?>"><?= e((string)$r['status']) ?></span></td>
                                    <td style="display:flex; gap:6px; flex-wrap:wrap;">
                                        <a href="/bella-vista-dining/reservations.php?step=4&ref=<?= urlencode((string)$r['reference_code']) ?>" class="btn btn-outline-green btn-sm">Receipt</a>
                                        <a href="/bella-vista-dining/feedback.php?ref=<?= urlencode((string)$r['reference_code']) ?>" class="btn btn-gold btn-sm">Feedback</a>
                                        <?php if ($canAutoRefund): ?>
                                            <form method="POST" style="margin:0;">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="res_action" value="auto_refund">
                                                <input type="hidden" name="reservation_id" value="<?= $rid ?>">
                                                <button type="submit" class="btn btn-sm" style="background:#E6F4EC; color:#165B33; border:1px solid #86C3A0; font-weight:700;">Auto Refund</button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" style="margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="res_action" value="cancel_reservation">
                                            <input type="hidden" name="reservation_id" value="<?= $rid ?>">
                                            <button type="submit" class="btn btn-sm" style="background:#FBEAEA; color:#962828; border:1px solid #E5A3A3;">Cancel</button>
                                        </form>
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
                <h3>Reservation History</h3>
                <span style="font-size:0.78rem; color:#6B776D; font-weight:600;"><?= count($historyRows) ?> past</span>
            </div>
            <?php if (empty($historyRows)): ?>
                <div class="cp-empty">No past or cancelled reservations yet.</div>
            <?php else: ?>
                <div class="bvd-table-wrap">
                    <table class="bvd-table">
                        <thead>
                            <tr>
                                <th>Reference</th>
                                <th>Table</th>
                                <th>Date &amp; Slot</th>
                                <th>Guests</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($historyRows as $h): ?>
                                <tr>
                                    <td><strong><?= e((string)$h['reference_code']) ?></strong></td>
                                    <td><?= e((string)$h['table_name']) ?> (<?= e((string)$h['table_code']) ?>)</td>
                                    <td><?= e((string)$h['reservation_date']) ?> &bull; <?= e((string)$h['time_slot']) ?></td>
                                    <td><?= (int)$h['guest_count'] ?> pax</td>
                                    <td><span class="cp-badge <?= res_status_class((string)$h['status']) ?>"><?= e((string)$h['status']) ?></span></td>
                                    <td style="display:flex; gap:6px; flex-wrap:wrap;">
                                        <a href="/bella-vista-dining/reservations.php?step=4&ref=<?= urlencode((string)$h['reference_code']) ?>" class="btn btn-outline-green btn-sm">Receipt</a>
                                        <a href="/bella-vista-dining/feedback.php?ref=<?= urlencode((string)$h['reference_code']) ?>" class="btn btn-gold btn-sm">Rate Visit</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>