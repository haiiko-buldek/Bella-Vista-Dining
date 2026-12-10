<?php
// File: admin/refunds.php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin_layout.php';

require_role(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? null)) {
    $refundId   = (int)($_POST['refund_id'] ?? 0);
    $newStatus  = (string)($_POST['new_status'] ?? '');
    $adminNotes = clean_text($_POST['admin_notes'] ?? '');
    $adminId    = (int)$_SESSION['user_id'];

    if ($refundId > 0) {
        $res = bvd_process_refund_status($pdo, $refundId, $newStatus, $adminId, $adminNotes);
        set_flash($res['ok'] ? 'success' : 'error', $res['message']);
    }
    header('Location: /bella-vista-dining/admin/refunds.php');
    exit;
}

$refunds = $pdo->query("
    SELECT rf.*,
           COALESCE(u.full_name, o.customer_name, r.customer_name, 'Guest') AS customer_label,
           o.order_reference,
           r.reference_code AS res_reference
    FROM refunds rf
    LEFT JOIN users u ON rf.user_id = u.user_id
    LEFT JOIN orders o ON rf.order_id = o.order_id
    LEFT JOIN reservations r ON rf.reservation_id = r.reservation_id
    ORDER BY FIELD(rf.status, 'Pending', 'Approved', 'Processing', 'Refunded', 'Rejected'), rf.refund_id DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Refund Management | Bella Vista Admin</title>
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/admin.css?v=<?= time() ?>">
</head>
<body class="bvd-admin-body">

<?php render_admin_sidebar('refunds'); ?>

<main class="bvd-admin-main">
    <div class="page-header">
        <div class="page-title">
            <span>PAYMENTS &amp; REVERSALS</span>
            <h1>Refund Management</h1>
        </div>
    </div>

    <?php render_flash_messages(); ?>

    <div class="card">
        <h3 style="margin:0 0 16px; font-family:'Cormorant Garamond', serif; font-size:1.55rem;">All Refund Requests (<?= count($refunds) ?>)</h3>
        <div style="overflow-x:auto;">
            <table class="bvd-table">
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Customer &amp; Target</th>
                        <th>Paid / Refund</th>
                        <th>Reason</th>
                        <th>Status &amp; Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($refunds)): ?>
                        <tr><td colspan="5" class="text-center text-muted">No refund requests at the moment.</td></tr>
                    <?php else: ?>
                        <?php foreach ($refunds as $rf): ?>
                            <tr>
                                <td>
                                    <strong><?= e((string)$rf['refund_reference']) ?></strong><br>
                                    <small style="color:var(--text-muted);"><?= e((string)$rf['refund_method']) ?></small>
                                </td>
                                <td>
                                    <strong><?= e((string)$rf['customer_label']) ?></strong><br>
                                    <small><?= e(strtoupper((string)$rf['target_type'])) ?>: <?= e((string)($rf['order_reference'] ?: $rf['res_reference'] ?: '-')) ?></small>
                                </td>
                                <td>
                                    <small>Paid: <?= format_peso((float)$rf['original_paid_amount']) ?></small><br>
                                    <strong>Refund: <?= format_peso((float)$rf['refund_amount']) ?></strong>
                                </td>
                                <td style="max-width:240px;">
                                    <div><?= e((string)$rf['reason']) ?></div>
                                    <?php if (!empty($rf['admin_notes'])): ?>
                                        <small style="color:var(--text-muted);">Note: <?= e((string)$rf['admin_notes']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <form method="POST" style="display:flex; flex-direction:column; gap:6px; min-width:210px;">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="refund_id" value="<?= (int)$rf['refund_id'] ?>">
                                        <select name="new_status" style="padding:6px 8px; border-radius:8px; border:1px solid #D5CEC0;">
                                            <?php foreach (['Pending', 'Approved', 'Processing', 'Refunded', 'Rejected'] as $st): ?>
                                                <option value="<?= $st ?>" <?= ((string)$rf['status'] === $st) ? 'selected' : '' ?>><?= $st ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input type="text" name="admin_notes" value="<?= e((string)($rf['admin_notes'] ?? '')) ?>" placeholder="Admin note / ref..." style="padding:6px 8px; border-radius:8px; border:1px solid #D5CEC0; font-size:0.8rem;">
                                        <button type="submit" class="btn btn-primary btn-sm">Update Refund</button>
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
</body>
</html>
