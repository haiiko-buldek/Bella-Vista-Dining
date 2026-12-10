<?php
// File: request_refund.php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();
$uid = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? null)) {
    $targetType = (string)($_POST['target_type'] ?? '');
    $targetId   = (int)($_POST['target_id'] ?? 0);
    $amount     = (float)($_POST['refund_amount'] ?? 0);
    $reason     = clean_text($_POST['reason'] ?? '');
    $method     = clean_text($_POST['refund_method'] ?? 'Original Payment Method');

    $res = bvd_create_refund_request($pdo, $targetType, $targetId, $uid, $amount, $reason, $method);
    set_flash($res['ok'] ? 'success' : 'error', $res['message']);
    header('Location: /bella-vista-dining/request_refund.php');
    exit;
}

$paidOrdersStmt = $pdo->prepare("
    SELECT order_id, order_reference, paid_amount, total_amount, payment_status, order_status, refund_status
    FROM orders
    WHERE user_id = :uid AND paid_amount > 0 AND refund_status = 'None'
    ORDER BY order_id DESC
");
$paidOrdersStmt->execute([':uid' => $uid]);
$eligibleOrders = $paidOrdersStmt->fetchAll();

$paidResStmt = $pdo->prepare("
    SELECT r.reservation_id, r.reference_code, r.reservation_date, r.time_slot, r.status, r.refund_status,
           COALESCE(SUM(CASE WHEN rp.payment_status = 'Paid' THEN rp.amount ELSE 0 END), 0) AS paid_fee
    FROM reservations r
    LEFT JOIN reservation_payments rp ON rp.reservation_id = r.reservation_id
    WHERE r.user_id = :uid AND r.refund_status = 'None'
    GROUP BY r.reservation_id
    HAVING paid_fee > 0
    ORDER BY r.reservation_id DESC
");
$paidResStmt->execute([':uid' => $uid]);
$eligibleReservations = $paidResStmt->fetchAll();

$myRefundsStmt = $pdo->prepare("
    SELECT rf.*, o.order_reference, r.reference_code AS res_reference
    FROM refunds rf
    LEFT JOIN orders o ON rf.order_id = o.order_id
    LEFT JOIN reservations r ON rf.reservation_id = r.reservation_id
    WHERE rf.user_id = :uid
    ORDER BY rf.refund_id DESC
");
$myRefundsStmt->execute([':uid' => $uid]);
$myRefunds = $myRefundsStmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<style>
.refund-page-wrap {
    max-width: 900px;
    width: 100%;
    margin: 0 auto;
    padding: 34px 20px 64px;
    box-sizing: border-box;
}
.refund-header-center {
    text-align: center;
    margin-bottom: 24px;
}
.refund-card-centered {
    width: 100%;
    max-width: 820px;
    margin: 0 auto 26px;
    padding: 24px;
    border-radius: 16px;
    box-sizing: border-box;
}
</style>

<div class="refund-page-wrap">
    <div class="refund-header-center">
        <h1 style="font-family:'Cormorant Garamond', serif; font-size:2.3rem; margin:0 0 8px;">Refund Requests</h1>
        <p class="text-muted" style="margin:0;">Request a refund for a paid order or reservation fee and track its status.</p>
    </div>

    <?php render_flash_messages(); ?>

    <div class="card refund-card-centered">
        <h3 style="margin:0 0 18px; font-family:'Cormorant Garamond', serif; font-size:1.55rem;">Submit Refund Request</h3>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                <div class="form-group">
                    <label>Type</label>
                    <select name="target_type" id="refundTargetType" required>
                        <option value="order">Order</option>
                        <option value="reservation">Reservation Fee</option>
                    </select>
                </div>

                <div class="form-group" id="orderSelectGroup">
                    <label>Select Paid Order</label>
                    <select name="target_id" id="orderTargetSelect">
                        <?php foreach ($eligibleOrders as $ord): ?>
                            <option value="<?= (int)$ord['order_id'] ?>" data-max="<?= (float)$ord['paid_amount'] ?>">
                                <?= e((string)$ord['order_reference']) ?> — Paid: <?= format_peso((float)$ord['paid_amount']) ?> (<?= e((string)$ord['order_status']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" id="resSelectGroup" style="display:none;">
                    <label>Select Paid Reservation</label>
                    <select name="target_id" id="resTargetSelect" disabled>
                        <?php foreach ($eligibleReservations as $rs): ?>
                            <option value="<?= (int)$rs['reservation_id'] ?>" data-max="<?= (float)$rs['paid_fee'] ?>">
                                <?= e((string)$rs['reference_code']) ?> (<?= e((string)$rs['reservation_date']) ?>) — Paid Fee: <?= format_peso((float)$rs['paid_fee']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                <div class="form-group">
                    <label>Refund Amount (&#8369;)</label>
                    <input type="number" step="0.01" min="1" name="refund_amount" id="refundAmountInput" required>
                </div>
                <div class="form-group">
                    <label>Preferred Refund Channel</label>
                    <select name="refund_method">
                        <option value="Original Payment Method">Original Payment Method</option>
                        <option value="GCash">GCash</option>
                        <option value="Maya">Maya</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label>Reason for Refund</label>
                <textarea name="reason" rows="3" placeholder="Explain why you are requesting a refund..." required></textarea>
            </div>

            <button type="submit" class="btn btn-primary">Submit Refund Request</button>
        </form>
    </div>

    <div class="card refund-card-centered" style="margin-bottom:0;">
        <h3 style="margin:0 0 16px; font-family:'Cormorant Garamond', serif; font-size:1.55rem;">My Refund History (<?= count($myRefunds) ?>)</h3>
        <div style="overflow-x:auto;">
            <table class="bvd-table">
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Target</th>
                        <th>Refund Amount</th>
                        <th>Status</th>
                        <th>Reason / Admin Notes</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($myRefunds)): ?>
                        <tr><td colspan="5" class="text-center text-muted">No refund requests yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($myRefunds as $rf): ?>
                            <tr>
                                <td><strong><?= e((string)$rf['refund_reference']) ?></strong></td>
                                <td>
                                    <?= e(strtoupper((string)$rf['target_type'])) ?>:
                                    <?= e((string)($rf['order_reference'] ?: $rf['res_reference'] ?: '-')) ?>
                                </td>
                                <td><strong><?= format_peso((float)$rf['refund_amount']) ?></strong></td>
                                <td><strong><?= e((string)$rf['status']) ?></strong></td>
                                <td>
                                    <div><?= e((string)$rf['reason']) ?></div>
                                    <?php if (!empty($rf['admin_notes'])): ?>
                                        <small style="color:#1E3F2B;">Admin Note: <?= e((string)$rf['admin_notes']) ?></small>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const typeSel = document.getElementById('refundTargetType');
    const orderGroup = document.getElementById('orderSelectGroup');
    const resGroup = document.getElementById('resSelectGroup');
    const orderSel = document.getElementById('orderTargetSelect');
    const resSel = document.getElementById('resTargetSelect');
    const amtInput = document.getElementById('refundAmountInput');

    function syncTargetInputs() {
        const isOrder = typeSel.value === 'order';
        orderGroup.style.display = isOrder ? '' : 'none';
        resGroup.style.display = isOrder ? 'none' : '';
        orderSel.disabled = !isOrder;
        resSel.disabled = isOrder;

        const activeSel = isOrder ? orderSel : resSel;
        const opt = activeSel.options[activeSel.selectedIndex];
        if (opt && opt.dataset.max) {
            amtInput.max = opt.dataset.max;
            if (!amtInput.value || parseFloat(amtInput.value) > parseFloat(opt.dataset.max)) {
                amtInput.value = parseFloat(opt.dataset.max).toFixed(2);
            }
        } else {
            amtInput.removeAttribute('max');
        }
    }

    typeSel?.addEventListener('change', syncTargetInputs);
    orderSel?.addEventListener('change', syncTargetInputs);
    resSel?.addEventListener('change', syncTargetInputs);
    syncTargetInputs();
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
