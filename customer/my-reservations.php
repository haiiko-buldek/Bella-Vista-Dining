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