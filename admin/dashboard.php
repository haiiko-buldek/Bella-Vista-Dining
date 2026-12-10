<?php
// File: admin/dashboard.php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin_layout.php';

require_role(['admin']);

// 1. Auto-cancel unpaid QR / Pay Later orders that exceeded the 2-hour (7200 seconds) grace period
$pdo->exec("
    UPDATE orders o
    JOIN payments p ON p.order_id = o.order_id
    SET o.order_status = 'Cancelled',
        p.status = 'Expired'
    WHERE o.payment_status = 'Unpaid'
      AND (o.order_status IN ('Pending', 'Awaiting Payment') OR o.order_status = '')
      AND p.status = 'Pending'
      AND TIMESTAMPDIFF(SECOND, o.created_at, NOW()) > 7200
");

// 2. Live JSON Endpoint for Admin "Payment Received" Pop-Up & Bell Notification
if (isset($_GET['poll_qr_payment']) && $_GET['poll_qr_payment'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    $latestStmt = $pdo->query("
        SELECT
            p.payment_id,
            p.payment_channel,
            p.payment_type,
            p.gateway_transaction_id,
            p.reference_number,
            o.order_reference,
            o.customer_name,
            o.total_amount,
            o.created_at AS order_created_at
        FROM payments p
        JOIN orders o ON p.order_id = o.order_id
        WHERE p.status = 'Pending'
          AND (o.order_status IN ('Pending', 'Awaiting Payment') OR o.order_status = '')
          AND p.gateway_transaction_id IS NOT NULL
          AND p.gateway_transaction_id <> ''
        ORDER BY p.payment_id DESC
        LIMIT 1
    ");
    $latestQr = $latestStmt->fetch(PDO::FETCH_ASSOC);
    echo json_encode([
        'has_payment' => (bool)$latestQr,
        'payment'     => $latestQr ?: null,
    ]);
    exit;
}

// 2b. Live JSON Endpoint for Admin "New Refund Request" Pop-Up & Bell Notification
if (isset($_GET['poll_refunds']) && $_GET['poll_refunds'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $latestRefStmt = $pdo->query("
            SELECT
                rf.refund_id,
                rf.refund_reference,
                rf.target_type,
                rf.refund_amount,
                rf.refund_method,
                rf.reason,
                rf.requested_at,
                COALESCE(u.full_name, o.customer_name, r.customer_name, 'Guest') AS customer_name,
                COALESCE(o.order_reference, r.reference_code, '') AS target_ref
            FROM refunds rf
            LEFT JOIN users u ON rf.user_id = u.user_id
            LEFT JOIN orders o ON rf.order_id = o.order_id
            LEFT JOIN reservations r ON rf.reservation_id = r.reservation_id
            WHERE rf.status = 'Pending'
            ORDER BY rf.refund_id DESC
            LIMIT 1
        ");
        $latestRefund = $latestRefStmt->fetch(PDO::FETCH_ASSOC);
        $pendingRefCount = (int)$pdo->query("SELECT COUNT(*) FROM refunds WHERE status = 'Pending'")->fetchColumn();
        echo json_encode([
            'has_refund'    => (bool)$latestRefund,
            'pending_count' => $pendingRefCount,
            'refund'        => $latestRefund ?: null,
        ]);
    } catch (Throwable $e) {
        echo json_encode([
            'has_refund'    => false,
            'pending_count' => 0,
            'refund'        => null,
        ]);
    }
    exit;
}

// 3. Handle Admin Payment Confirmation / Rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? null)) {
    $dashAction = (string)($_POST['dash_action'] ?? '');
    $paymentId  = (int)($_POST['payment_id'] ?? 0);

    if ($paymentId > 0 && in_array($dashAction, ['confirm_qr_payment', 'reject_qr_payment'], true)) {
        $pStmt = $pdo->prepare("
            SELECT p.*, o.total_amount, o.reservation_id, o.reservation_fee, o.order_reference
            FROM payments p
            JOIN orders o ON p.order_id = o.order_id
            WHERE p.payment_id = :pid
            LIMIT 1
        ");
        $pStmt->execute([':pid' => $paymentId]);
        $payRow = $pStmt->fetch();

        if (!$payRow) {
            set_flash('error', 'Payment record not found.');
        } elseif ((string)$payRow['status'] !== 'Pending') {
            set_flash('warning', 'This payment has already been processed or expired.');
        } elseif ($dashAction === 'confirm_qr_payment') {
            try {
                $pdo->beginTransaction();

                $orderTotal = (float)$payRow['total_amount'];
                $downRate   = max(0.10, min(1.00, (float)(get_settings_map($pdo)['downpayment_rate'] ?? 0.50)));
                $settledAmt = ((string)$payRow['payment_type'] === 'Downpayment')
                    ? round($orderTotal * $downRate, 2)
                    : $orderTotal;
                $newRemBal  = round(max(0.0, $orderTotal - $settledAmt), 2);
                $newOrdPayStatus = ($newRemBal <= 0.009) ? 'Paid' : 'Partially Paid';

                $pdo->prepare("
                    UPDATE payments
                    SET status = 'Verified Paid',
                        amount_paid = :ap,
                        remaining_balance = :rb,
                        webhook_verified_at = NOW()
                    WHERE payment_id = :pid
                ")->execute([
                    ':ap'  => $settledAmt,
                    ':rb'  => $newRemBal,
                    ':pid' => $paymentId,
                ]);

                $pdo->prepare("
                    UPDATE orders
                    SET paid_amount = :ap,
                        remaining_balance = :rb,
                        payment_status = :pst,
                        order_status = 'Confirmed'
                    WHERE order_id = :oid
                ")->execute([
                    ':ap'  => $settledAmt,
                    ':rb'  => $newRemBal,
                    ':pst' => $newOrdPayStatus,
                    ':oid' => (int)$payRow['order_id'],
                ]);

                if (!empty($payRow['reservation_id']) && (float)$payRow['reservation_fee'] > 0) {
                    $pdo->prepare("
                        UPDATE reservation_payments
                        SET payment_status = 'Paid',
                            payment_method = :pm,
                            transaction_ref = :tr,
                            paid_at = NOW()
                        WHERE reservation_id = :rid
                    ")->execute([
                        ':pm'  => (string)$payRow['payment_channel'],
                        ':tr'  => (string)$payRow['reference_number'],
                        ':rid' => (int)$payRow['reservation_id'],
                    ]);
                }

                $pdo->commit();
                set_flash('success', "Payment Accepted! Order {$payRow['order_reference']} is now Confirmed.");
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                set_flash('error', 'Failed to confirm payment.');
            }
        } elseif ($dashAction === 'reject_qr_payment') {
            $pdo->prepare("UPDATE payments SET status = 'Rejected' WHERE payment_id = :pid")
                ->execute([':pid' => $paymentId]);
            $pdo->prepare("UPDATE orders SET payment_status = 'Unpaid', order_status = 'Cancelled' WHERE order_id = :oid")
                ->execute([':oid' => (int)$payRow['order_id']]);
            set_flash('warning', "Payment Rejected. Order {$payRow['order_reference']} has been marked as Cancelled.");
        }

        header('Location: /bella-vista-dining/admin/dashboard.php');
        exit;
    }
}

$totalRes   = (int)$pdo->query("SELECT COUNT(*) FROM reservations")->fetchColumn();
$totalOrd   = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$totalSales = (float)$pdo->query("SELECT COALESCE(SUM(paid_amount), 0) FROM orders WHERE payment_status IN ('Paid', 'Partially Paid')")->fetchColumn();
$todayRes   = (int)$pdo->query("SELECT COUNT(*) FROM reservations WHERE reservation_date = CURDATE()")->fetchColumn();
$pendingOrd = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status IN ('Pending', 'Awaiting Payment') OR order_status = ''")->fetchColumn();

// Fetch All Monitored Payments
$allPaymentsMonitor = $pdo->query("
    SELECT
        p.*,
        o.order_reference,
        o.customer_name,
        o.customer_phone,
        o.total_amount,
        o.paid_amount AS order_paid_amount,
        o.remaining_balance AS order_rem_balance,
        o.payment_status AS order_payment_status,
        o.order_status,
        o.created_at AS order_created_at,
        t.table_code,
        GREATEST(0, 7200 - TIMESTAMPDIFF(SECOND, o.created_at, NOW())) AS seconds_left
    FROM payments p
    JOIN orders o ON p.order_id = o.order_id
    LEFT JOIN tables t ON o.table_id = t.table_id
    ORDER BY p.payment_id DESC
    LIMIT 25
")->fetchAll();

$pendingPaymentsCount = 0;
$receivedPaymentsCount = 0;
$incompletePaymentsCount = 0;
$initialPopupPayment = null;

foreach ($allPaymentsMonitor as $pmRow) {
    $pSt = (string)$pmRow['status'];
    $oSt = (string)$pmRow['order_status'];
    if ($pSt === 'Verified Paid') {
        $receivedPaymentsCount++;
    } elseif ($pSt === 'Pending' && !in_array($oSt, ['Cancelled'], true)) {
        $pendingPaymentsCount++;
        if ($initialPopupPayment === null && !empty($pmRow['gateway_transaction_id'])) {
            $initialPopupPayment = $pmRow;
        }
    } else {
        $incompletePaymentsCount++;
    }
}

$recentRes = $pdo->query("SELECT r.*, t.table_code FROM reservations r JOIN tables t ON r.table_id = t.table_id ORDER BY r.reservation_id DESC LIMIT 5")->fetchAll();
$recentOrd = $pdo->query("SELECT o.*, t.table_code FROM orders o LEFT JOIN tables t ON o.table_id = t.table_id ORDER BY o.order_id DESC LIMIT 5")->fetchAll();

// Fetch Pending Refunds for Admin Notifications
$pendingRefunds = [];
$initialPopupRefund = null;
try {
    $pendingRefunds = $pdo->query("
        SELECT
            rf.*,
            COALESCE(u.full_name, o.customer_name, r.customer_name, 'Guest') AS customer_name,
            COALESCE(o.order_reference, r.reference_code, '') AS target_ref
        FROM refunds rf
        LEFT JOIN users u ON rf.user_id = u.user_id
        LEFT JOIN orders o ON rf.order_id = o.order_id
        LEFT JOIN reservations r ON rf.reservation_id = r.reservation_id
        WHERE rf.status = 'Pending'
        ORDER BY rf.refund_id DESC
        LIMIT 10
    ")->fetchAll();
    if (!empty($pendingRefunds)) {
        $initialPopupRefund = $pendingRefunds[0];
    }
} catch (Throwable $e) {
    $pendingRefunds = [];
}

// Build Header Activity Notifications Feed
$headerNotifications = [];
foreach ($pendingRefunds as $prf) {
    $headerNotifications[] = [
        'type'  => 'refund',
        'title' => 'Refund Pending: ' . $prf['refund_reference'],
        'desc'  => $prf['customer_name'] . ' • ' . strtoupper((string)$prf['target_type']) . ' ' . $prf['target_ref'] . ' (₱' . number_format((float)$prf['refund_amount'], 2) . ')',
        'time'  => !empty($prf['requested_at']) ? date('M d, h:i A', strtotime((string)$prf['requested_at'])) : 'Pending',
        'link'  => '/bella-vista-dining/admin/refunds.php',
    ];
}
foreach ($allPaymentsMonitor as $pm) {
    if ((string)$pm['status'] === 'Pending' && (string)$pm['order_status'] !== 'Cancelled') {
        $headerNotifications[] = [
            'type'  => 'payment',
            'title' => 'Payment Pending: ' . $pm['order_reference'],
            'desc'  => $pm['customer_name'] . ' • ' . $pm['payment_channel'] . ' (₱' . number_format((float)$pm['total_amount'], 2) . ')',
            'time'  => date('M d, h:i A', strtotime((string)$pm['order_created_at'])),
            'link'  => '#payment-monitor-section',
        ];
    }
}
foreach ($recentRes as $rrItem) {
    if ((string)$rrItem['status'] === 'Pending') {
        $headerNotifications[] = [
            'type'  => 'reservation',
            'title' => 'Pending Reservation: ' . $rrItem['reference_code'],
            'desc'  => $rrItem['customer_name'] . ' • Table ' . $rrItem['table_code'] . ' (' . $rrItem['reservation_date'] . ')',
            'time'  => $rrItem['time_slot'],
            'link'  => '/bella-vista-dining/admin/reservations.php',
        ];
    }
}
foreach ($recentOrd as $roItem) {
    if (in_array(trim((string)$roItem['order_status']), ['', 'Pending', 'Awaiting Payment'], true)) {
        $headerNotifications[] = [
            'type'  => 'order',
            'title' => 'Active Order: ' . $roItem['order_reference'],
            'desc'  => $roItem['customer_name'] . ' • ₱' . number_format((float)$roItem['total_amount'], 2),
            'time'  => date('h:i A', strtotime((string)$roItem['created_at'])),
            'link'  => '/bella-vista-dining/admin/orders.php',
        ];
    }
}
$notifTotalCount = count($headerNotifications);

// Weekly sales over past 7 days
$weeklyDays = [];
$maxWeeklyVal = 1.0;
for ($i = 6; $i >= 0; $i--) {
    $dayStr = date('Y-m-d', strtotime("-{$i} days"));
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(paid_amount), 0) FROM orders WHERE DATE(created_at) = :d AND payment_status IN ('Paid', 'Partially Paid')");
    $stmt->execute([':d' => $dayStr]);
    $val = (float)$stmt->fetchColumn();
    if ($val > $maxWeeklyVal) {
        $maxWeeklyVal = $val;
    }
    $weeklyDays[] = [
        'label' => date('D', strtotime($dayStr)),
        'value' => $val,
    ];
}

function dash_status_badge(string $rawStatus, string $payStatus = ''): string {
    $label = trim($rawStatus);
    if ($label === '') {
        $label = 'Pending';
    }
    $cls = 'badge-pending';
    if (in_array($label, ['Confirmed', 'Paid', 'Verified Paid', 'Completed', 'Ready', 'Served'], true)) {
        $cls = 'badge-confirmed';
    } elseif (in_array($label, ['Cancelled', 'Rejected', 'Expired', 'Failed'], true)) {
        $cls = 'badge-cancelled';
    }
    return '<span class="bvd-badge ' . $cls . '">' . e($label) . '</span>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Bella Vista Dining</title>
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/admin.css?v=<?= time() ?>">
    <style>
        /* Header & Clickable Notification Bell */
        .header-right-tools { display: flex; align-items: center; gap: 12px; position: relative; }
        .notif-bell-btn {
            position: relative; width: 42px; height: 42px; border-radius: 50%;
            background: #FFFFFF; border: 1px solid var(--border-soft);
            display: inline-flex; align-items: center; justify-content: center;
            cursor: pointer; color: var(--text-dark); transition: all 0.2s ease;
            box-shadow: 0 3px 10px rgba(24, 46, 34, 0.05);
        }
        .notif-bell-btn:hover { border-color: var(--gold-500); background: #FCF9F2; transform: translateY(-1px); }
        .notif-badge-dot {
            position: absolute; top: -4px; right: -4px; min-width: 20px; height: 20px;
            padding: 0 5px; border-radius: 999px; background: #B83A2D; color: #FFFFFF;
            font-size: 0.7rem; font-weight: 700; display: flex; align-items: center; justify-content: center;
            border: 2px solid #F6F3EB;
        }
        .notif-dropdown {
            position: absolute; top: 50px; right: 0; width: 370px; max-width: 92vw;
            background: #FFFFFF; border: 1.5px solid #D8CEBA; border-radius: 16px;
            box-shadow: 0 18px 45px rgba(18, 36, 25, 0.18); z-index: 999;
            display: none; overflow: hidden;
        }
        .notif-dropdown.is-open { display: block; animation: popFadeIn 0.18s ease; }
        .notif-drop-head {
            padding: 14px 18px; background: #182E22; color: #FFFFFF;
            display: flex; justify-content: space-between; align-items: center;
        }
        .notif-drop-list { max-height: 330px; overflow-y: auto; }
        .notif-item {
            display: block; padding: 12px 18px; border-bottom: 1px solid #F1ECE1;
            text-decoration: none; color: var(--text-dark); transition: background 0.15s ease;
        }
        .notif-item:hover { background: #FAF7EF; }
        .notif-item:last-child { border-bottom: none; }
        .signed-in-pill {
            background: rgba(255, 255, 255, 0.94); border: 1px solid var(--border-soft);
            padding: 8px 15px; border-radius: 999px; font-size: 0.83rem; color: var(--text-muted);
        }

        /* Clickable KPI Cards */
        .kpi-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 16px; margin-bottom: 26px; }
        @media (max-width: 1180px) { .kpi-grid { grid-template-columns: repeat(3, 1fr); } }
        @media (max-width: 720px) { .kpi-grid { grid-template-columns: repeat(2, 1fr); } }
        a.kpi-card {
            display: block; text-decoration: none; color: inherit;
            backdrop-filter: blur(8px);
            border: 1px solid var(--border-soft); border-radius: 14px; padding: 18px 20px;
            box-shadow: 0 4px 14px rgba(24, 46, 34, 0.04);
            position: relative; overflow: hidden;
            transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
        }
        a.kpi-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 24px rgba(24, 46, 34, 0.10);
        }

        /* Color-Coded KPI Cards */
        .kpi-grid a.kpi-card:nth-child(1) {
            background: linear-gradient(145deg, #EEF6F1 0%, #FFFFFF 100%) !important;
            border-top: 4px solid #234E36 !important;
        }
        .kpi-grid a.kpi-card:nth-child(1) .kpi-value,
        .kpi-grid a.kpi-card:nth-child(1) .kpi-link-hint { color: #1B432D !important; }

        .kpi-grid a.kpi-card:nth-child(2) {
            background: linear-gradient(145deg, #FCF6E8 0%, #FFFFFF 100%) !important;
            border-top: 4px solid #C8A252 !important;
        }
        .kpi-grid a.kpi-card:nth-child(2) .kpi-value,
        .kpi-grid a.kpi-card:nth-child(2) .kpi-link-hint { color: #8A6518 !important; }

        .kpi-grid a.kpi-card:nth-child(3) {
            background: linear-gradient(145deg, #E8F7EE 0%, #FFFFFF 100%) !important;
            border-top: 4px solid #1E7E48 !important;
        }
        .kpi-grid a.kpi-card:nth-child(3) .kpi-value,
        .kpi-grid a.kpi-card:nth-child(3) .kpi-link-hint { color: #156237 !important; }

        .kpi-grid a.kpi-card:nth-child(4) {
            background: linear-gradient(145deg, #EDF4FB 0%, #FFFFFF 100%) !important;
            border-top: 4px solid #2D6A9F !important;
        }
        .kpi-grid a.kpi-card:nth-child(4) .kpi-value,
        .kpi-grid a.kpi-card:nth-child(4) .kpi-link-hint { color: #1F4E78 !important; }

        .kpi-grid a.kpi-card:nth-child(5) {
            background: linear-gradient(145deg, #FDF1E6 0%, #FFFFFF 100%) !important;
            border-top: 4px solid #D97724 !important;
        }
        .kpi-grid a.kpi-card:nth-child(5) .kpi-value,
        .kpi-grid a.kpi-card:nth-child(5) .kpi-link-hint { color: #A6520E !important; }

        .kpi-label { font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.8px; color: var(--text-muted); font-weight: 700; margin-bottom: 6px; }
        .kpi-value { font-size: 2.05rem; font-weight: 700; font-family: 'Cormorant Garamond', serif; line-height: 1.05; }
        .kpi-link-hint { font-size: 0.72rem; font-weight: 700; margin-top: 8px; display: inline-block; opacity: 0.85; }
        a.kpi-card:hover .kpi-link-hint { text-decoration: underline; opacity: 1; }

        /* Payment Monitoring Hub */
        .qr-verify-card {
            background: rgba(255, 255, 255, 0.94); backdrop-filter: blur(10px);
            border: 1.5px solid #D4B475; border-radius: 16px;
            padding: 22px 26px; margin-bottom: 26px; box-shadow: 0 10px 28px rgba(24, 46, 34, 0.05);
        }
        .qr-verify-head {
            display: flex; justify-content: space-between; align-items: center;
            flex-wrap: wrap; gap: 12px; margin-bottom: 16px;
        }
        .qr-verify-head h3 { margin: 0; font-family: 'Cormorant Garamond', serif; font-size: 1.6rem; color: var(--text-dark); }
        .pay-filter-pills { display: flex; gap: 8px; flex-wrap: wrap; }
        .pay-filter-btn {
            padding: 6px 14px; border-radius: 999px; font-size: 0.77rem; font-weight: 700;
            border: 1px solid var(--border-soft); background: #FAF7EF; color: var(--text-muted);
            cursor: pointer; transition: all 0.15s ease;
        }
        .pay-filter-btn.is-active { background: #182E22; color: #FFFFFF; border-color: #182E22; }
        .grace-timer-pill {
            display: inline-block; padding: 3px 9px; border-radius: 6px; font-size: 0.74rem;
            font-weight: 700; background: #FFF3EB; color: #B84A14; border: 1px solid #F2C9B0;
        }

        /* Charts & Grids */
        .content-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 24px; }
        @media (max-width: 1024px) { .content-grid { grid-template-columns: 1fr; } }
        .card-header-row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; }
        .card-header-row h3 { margin: 0; font-family: 'Cormorant Garamond', serif; font-size: 1.55rem; color: var(--text-dark); }
        .card-link-sub { font-size: 0.78rem; font-weight: 700; color: #244C32; text-decoration: none; }
        .card-link-sub:hover { text-decoration: underline; }

        /* Bar Chart */
        .bvd-chart-bars {
            display: flex; justify-content: space-between; align-items: flex-end;
            height: 175px; padding: 18px 8px 0; border-bottom: 1.5px solid var(--border-soft);
            background-image: linear-gradient(to top, rgba(228, 221, 208, 0.4) 1px, transparent 1px);
            background-size: 100% 44px;
        }
        .bvd-chart-col { display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; width: 11%; }
        .bvd-chart-val-tip { font-size: 0.68rem; font-weight: 700; color: var(--text-muted); margin-bottom: 5px; }
        .bvd-chart-bar {
            width: 100%; max-width: 38px;
            background: linear-gradient(180deg, #275238 0%, #162B1F 100%);
            border-radius: 6px 6px 0 0; transition: height 0.35s ease; min-height: 6px;
        }
        .bvd-chart-label { font-size: 0.76rem; font-weight: 600; color: var(--text-muted); margin-top: 9px; }

        /* Table Availability Tiles */
        .table-fleet-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
        .table-tile {
            background: #F7F3EA; border: 1px solid #E2D9C8; padding: 14px 12px;
            border-radius: 12px; text-align: center; transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .table-tile:hover { transform: translateY(-2px); box-shadow: 0 6px 14px rgba(24, 46, 34, 0.06); }
        .table-tile-code { display: block; font-size: 1.05rem; font-weight: 700; color: var(--text-dark); margin-bottom: 4px; }
        .table-tile-status { display: inline-flex; align-items: center; gap: 5px; font-size: 0.74rem; font-weight: 600; color: #2E6B43; }
        .table-tile-status.is-busy { color: #B2591C; }
        .status-dot { width: 7px; height: 7px; border-radius: 50%; background: #2E8B57; display: inline-block; }
        .table-tile-status.is-busy .status-dot { background: #D97724; }

        /* Modals */
        .pay-popup-backdrop {
            position: fixed; inset: 0; background: rgba(16, 30, 22, 0.65);
            backdrop-filter: blur(4px); display: none; align-items: center;
            justify-content: center; z-index: 9999; padding: 18px;
        }
        .pay-popup-backdrop.is-open { display: flex; animation: popFadeIn 0.22s ease; }
        @keyframes popFadeIn { from { opacity: 0; transform: scale(0.96); } to { opacity: 1; transform: scale(1); } }
        .pay-popup-modal {
            width: 100%; max-width: 460px; background: #FFFFFF;
            border: 2px solid #CDA34F; border-radius: 20px; padding: 28px 30px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.28); text-align: center;
        }
        .pay-popup-icon {
            width: 58px; height: 58px; border-radius: 50%; background: #E8F5EE;
            color: #1B6538; display: inline-flex; align-items: center; justify-content: center;
            font-size: 1.65rem; font-weight: 800; margin-bottom: 12px; border: 2px solid #B7E0C7;
        }
        .pay-popup-details {
            background: #FAF7EF; border: 1px solid #E5DEC9; border-radius: 12px;
            padding: 14px 16px; margin: 16px 0 20px; text-align: left;
            font-size: 0.88rem; line-height: 1.75;
        }
        .pay-popup-row { display: flex; justify-content: space-between; border-bottom: 1px dashed #E2DAC8; padding: 4px 0; }
        .pay-popup-row:last-child { border-bottom: none; }
        .pay-popup-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    </style>
</head>
<body class="bvd-admin-body">
<?php render_admin_sidebar('dashboard'); ?>

<main class="bvd-admin-main">
    <div class="page-header">
        <div class="page-title">
            <span>ADMINISTRATOR OVERVIEW</span>
            <h1>Bella Vista Dining Operations</h1>
        </div>

        <!-- HEADER NOTIFICATIONS BELL + ADMIN PILL -->
        <div class="header-right-tools">
            <button type="button" class="notif-bell-btn" id="adminNotifBtn" title="View Live Activity & Payment Notifications">
                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path>
                </svg>
                <?php if ($notifTotalCount > 0): ?>
                    <span class="notif-badge-dot" id="notifBellCount"><?= $notifTotalCount ?></span>
                <?php endif; ?>
            </button>

            <div class="notif-dropdown" id="adminNotifDropdown">
                <div class="notif-drop-head">
                    <strong style="font-size:0.9rem;">Operations Notifications</strong>
                    <span style="font-size:0.74rem; color:#D4AA56; font-weight:700;"><?= $notifTotalCount ?> Active</span>
                </div>
                <div class="notif-drop-list" id="notifDropList">
                    <?php if (empty($headerNotifications)): ?>
                        <div style="padding:20px; text-align:center; font-size:0.84rem; color:var(--text-muted);">
                            All caught up! No pending notifications right now.
                        </div>
                    <?php else: ?>
                        <?php foreach ($headerNotifications as $nf): ?>
                            <a href="<?= e($nf['link']) ?>" class="notif-item">
                                <div style="display:flex; justify-content:space-between; gap:8px;">
                                    <strong style="font-size:0.83rem; color:#182E22;"><?= e($nf['title']) ?></strong>
                                    <small style="color:#8A948D; white-space:nowrap;"><?= e($nf['time']) ?></small>
                                </div>
                                <div style="font-size:0.78rem; color:#5C685E; margin-top:3px;"><?= e($nf['desc']) ?></div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="signed-in-pill">Signed in as <strong><?= e((string)$_SESSION['full_name']) ?></strong></div>
        </div>
    </div>

    <?php render_flash_messages(); ?>

    <!-- Clickable KPI Cards -->
    <div class="kpi-grid">
        <a href="/bella-vista-dining/admin/reservations.php" class="kpi-card" title="Click to view all reservations">
            <div class="kpi-label">Total Reservations</div>
            <div class="kpi-value"><?= $totalRes ?></div>
            <span class="kpi-link-hint">View All &rarr;</span>
        </a>
        <a href="/bella-vista-dining/admin/orders.php" class="kpi-card" title="Click to view all orders">
            <div class="kpi-label">Total Orders</div>
            <div class="kpi-value"><?= $totalOrd ?></div>
            <span class="kpi-link-hint">View All &rarr;</span>
        </a>
        <a href="/bella-vista-dining/admin/reports.php" class="kpi-card" title="Click to view sales reports">
            <div class="kpi-label">Confirmed Sales</div>
            <div class="kpi-value">&#8369;<?= number_format($totalSales, 2) ?></div>
            <span class="kpi-link-hint">View Reports &rarr;</span>
        </a>
        <a href="/bella-vista-dining/admin/reservations.php?date=today" class="kpi-card" title="Click to view today's reservations">
            <div class="kpi-label">Today's Reservations</div>
            <div class="kpi-value"><?= $todayRes ?></div>
            <span class="kpi-link-hint">View Today &rarr;</span>
        </a>
        <a href="/bella-vista-dining/admin/orders.php?filter=pending" class="kpi-card" title="Click to review pending orders">
            <div class="kpi-label">Awaiting / Pending</div>
            <div class="kpi-value"><?= $pendingOrd ?></div>
            <span class="kpi-link-hint">Review Pending &rarr;</span>
        </a>
    </div>

    <!-- PAYMENT MONITORING & VERIFICATION HUB -->
    <div class="qr-verify-card" id="payment-monitor-section">
        <div class="qr-verify-head">
            <div>
                <h3>Payment Monitoring &amp; Verification</h3>
                <small style="color:var(--text-muted);">Monitor and inspect Pending, Completed, and Cancelled transactions.</small>
            </div>
            <div class="pay-filter-pills">
                <button type="button" class="pay-filter-btn is-active" data-pay-filter="all">All (<?= count($allPaymentsMonitor) ?>)</button>
                <button type="button" class="pay-filter-btn" data-pay-filter="pending">Pending (<?= $pendingPaymentsCount ?>)</button>
                <button type="button" class="pay-filter-btn" data-pay-filter="received">Completed (<?= $receivedPaymentsCount ?>)</button>
                <button type="button" class="pay-filter-btn" data-pay-filter="incomplete">Cancelled (<?= $incompletePaymentsCount ?>)</button>
            </div>
        </div>

        <?php if (empty($allPaymentsMonitor)): ?>
            <p style="margin:0; font-size:0.88rem; color:var(--text-muted);">No payment transactions recorded yet.</p>
        <?php else: ?>
            <div style="overflow-x:auto;">
                <table class="bvd-table" id="paymentMonitorTable">
                    <thead>
                        <tr>
                            <th>Order Ref</th>
                            <th>Customer</th>
                            <th>Channel &amp; Plan</th>
                            <th>Reference No.</th>
                            <th>Total / Paid</th>
                            <th>Payment Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allPaymentsMonitor as $pm):
                            $pSt = (string)$pm['status'];
                            $oSt = (string)$pm['order_status'];
                            if ($pSt === 'Verified Paid') {
                                $bucket = 'received';
                                $monitorLabel = 'Completed';
                            } elseif ($pSt === 'Pending' && $oSt !== 'Cancelled') {
                                $bucket = 'pending';
                                $monitorLabel = 'Pending';
                            } else {
                                $bucket = 'incomplete';
                                $monitorLabel = 'Cancelled';
                            }

                            $secsLeft = (int)$pm['seconds_left'];
                            $hrsLeft  = intdiv($secsLeft, 3600);
                            $minsLeft = intdiv($secsLeft % 3600, 60);
                            $refShown = !empty($pm['gateway_transaction_id']) ? (string)$pm['gateway_transaction_id'] : (string)$pm['reference_number'];
                        ?>
                            <tr data-pay-bucket="<?= $bucket ?>">
                                <td>
                                    <strong><?= e((string)$pm['order_reference']) ?></strong><br>
                                    <small style="color:var(--text-muted);"><?= date('M d, h:i A', strtotime((string)$pm['order_created_at'])) ?></small>
                                </td>
                                <td>
                                    <strong><?= e((string)$pm['customer_name']) ?></strong><br>
                                    <small style="color:var(--text-muted);"><?= $pm['table_code'] ? 'Table ' . e((string)$pm['table_code']) : 'Standalone' ?></small>
                                </td>
                                <td>
                                    <span class="bvd-badge" style="background:#e7f0fa; color:#1c4f82; border-color:#c6dcf5;"><?= e((string)$pm['payment_channel']) ?></span><br>
                                    <small style="color:var(--text-muted);"><?= e((string)$pm['payment_type']) ?></small>
                                </td>
                                <td>
                                    <strong style="letter-spacing:0.4px;"><?= e($refShown) ?></strong>
                                    <?php if ($bucket === 'pending'): ?>
                                        <br><span class="grace-timer-pill">&#9201; <?= $hrsLeft ?>h <?= $minsLeft ?>m left</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong>&#8369;<?= number_format((float)$pm['total_amount'], 2) ?></strong><br>
                                    <small style="color:#1B6538;">Paid: &#8369;<?= number_format((float)$pm['order_paid_amount'], 2) ?></small>
                                </td>
                                <td><?= dash_status_badge($monitorLabel) ?></td>
                                <td>
                                    <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                                        <button type="button"
                                                class="btn btn-sm view-payment-btn"
                                                style="background:#F4EFE4; color:#182E22; border:1px solid #D5CEC0;"
                                                data-ref="<?= e((string)$pm['order_reference']) ?>"
                                                data-customer="<?= e((string)$pm['customer_name']) ?>"
                                                data-phone="<?= e((string)$pm['customer_phone']) ?>"
                                                data-channel="<?= e((string)$pm['payment_channel']) ?>"
                                                data-plan="<?= e((string)$pm['payment_type']) ?>"
                                                data-payref="<?= e($refShown) ?>"
                                                data-total="&#8369;<?= number_format((float)$pm['total_amount'], 2) ?>"
                                                data-paid="&#8369;<?= number_format((float)$pm['order_paid_amount'], 2) ?>"
                                                data-bal="&#8369;<?= number_format((float)$pm['order_rem_balance'], 2) ?>"
                                                data-status="<?= e($monitorLabel) ?>"
                                                data-orderstatus="<?= e($oSt ?: 'Pending') ?>">
                                            View
                                        </button>

                                        <?php if ($bucket === 'pending'): ?>
                                            <form method="POST" style="margin:0;">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="dash_action" value="confirm_qr_payment">
                                                <input type="hidden" name="payment_id" value="<?= (int)$pm['payment_id'] ?>">
                                                <button type="submit" class="btn btn-primary btn-sm" style="background:#1B6538; border-color:#1B6538;">&#10003; Accept</button>
                                            </form>
                                            <form method="POST" style="margin:0;">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="dash_action" value="reject_qr_payment">
                                                <input type="hidden" name="payment_id" value="<?= (int)$pm['payment_id'] ?>">
                                                <button type="submit" class="btn btn-sm" style="background:#FBEAEA; color:#9E2A2A; border:1px solid #ECC0C0;">Reject</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="content-grid">
        <div class="card">
            <div class="card-header-row">
                <h3>Weekly Confirmed Sales (Last 7 Days)</h3>
                <a href="/bella-vista-dining/admin/reports.php" class="card-link-sub">View Reports &rarr;</a>
            </div>
            <div class="bvd-chart-bars">
                <?php foreach ($weeklyDays as $wd): ?>
                    <?php $pct = max(5, (int)round(($wd['value'] / $maxWeeklyVal) * 100)); ?>
                    <div class="bvd-chart-col" title="<?= e($wd['label']) ?>: &#8369;<?= number_format($wd['value'], 2) ?>">
                        <span class="bvd-chart-val-tip"><?= $wd['value'] > 0 ? '&#8369;' . number_format($wd['value'], 0) : '' ?></span>
                        <div class="bvd-chart-bar" style="height:<?= $pct ?>%;"></div>
                        <span class="bvd-chart-label"><?= e($wd['label']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header-row">
                <h3>Table Availability</h3>
                <a href="/bella-vista-dining/admin/tables.php" class="card-link-sub">2D Floor Plan &rarr;</a>
            </div>
            <div class="table-fleet-grid">
                <?php
                $tableFleet = $pdo->query("SELECT * FROM tables ORDER BY LENGTH(table_code) ASC, table_code ASC")->fetchAll();
                foreach ($tableFleet as $tf):
                    $tStat = (string)$tf['status'];
                    $isBusy = ($tStat !== 'Available');
                ?>
                    <div class="table-tile">
                        <span class="table-tile-code"><?= e((string)$tf['table_code']) ?></span>
                        <span class="table-tile-status <?= $isBusy ? 'is-busy' : '' ?>">
                            <span class="status-dot"></span><?= e($tStat) ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="content-grid">
        <div class="card">
            <div class="card-header-row">
                <h3>Recent Reservations</h3>
                <a href="/bella-vista-dining/admin/reservations.php" class="card-link-sub">All Reservations &rarr;</a>
            </div>
            <div style="overflow-x:auto;">
                <table class="bvd-table">
                    <thead>
                        <tr><th>Ref</th><th>Customer</th><th>Table</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentRes as $rr): ?>
                            <tr>
                                <td><strong><?= e((string)$rr['reference_code']) ?></strong></td>
                                <td><?= e((string)$rr['customer_name']) ?></td>
                                <td><?= e((string)$rr['table_code']) ?></td>
                                <td><?= dash_status_badge((string)$rr['status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header-row">
                <h3>Recent Orders</h3>
                <a href="/bella-vista-dining/admin/orders.php" class="card-link-sub">All Orders &rarr;</a>
            </div>
            <div style="overflow-x:auto;">
                <table class="bvd-table">
                    <thead>
                        <tr><th>Order Ref</th><th>Customer</th><th>Total</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentOrd as $ro): ?>
                            <tr>
                                <td><strong><?= e((string)$ro['order_reference']) ?></strong></td>
                                <td><?= e((string)$ro['customer_name']) ?></td>
                                <td><strong>&#8369;<?= number_format((float)$ro['total_amount'], 2) ?></strong></td>
                                <td><?= dash_status_badge((string)$ro['order_status'], (string)($ro['payment_status'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<!-- MODAL: VIEW PAYMENT & ORDER DETAILS -->
<div class="pay-popup-backdrop" id="viewPaymentModal">
    <div class="pay-popup-modal">
        <span style="font-size:0.72rem; font-weight:800; letter-spacing:0.12em; text-transform:uppercase; color:#2E5A3C;">
            Payment Transaction Details
        </span>
        <h2 style="margin:4px 0 6px; font-family:'Cormorant Garamond', serif; font-size:1.85rem; color:#1A2F24;" id="vpOrderRef">
            ORD-0000
        </h2>
        <div class="pay-popup-details">
            <div class="pay-popup-row"><span style="color:#6B776D;">Customer:</span><strong id="vpCustomer"></strong></div>
            <div class="pay-popup-row"><span style="color:#6B776D;">Contact:</span><strong id="vpPhone"></strong></div>
            <div class="pay-popup-row"><span style="color:#6B776D;">Channel &amp; Plan:</span><strong id="vpChannel"></strong></div>
            <div class="pay-popup-row"><span style="color:#6B776D;">Reference No.:</span><strong id="vpPayRef"></strong></div>
            <div class="pay-popup-row"><span style="color:#6B776D;">Order Total:</span><strong id="vpTotal"></strong></div>
            <div class="pay-popup-row"><span style="color:#6B776D;">Amount Paid:</span><strong id="vpPaid" style="color:#1B6538;"></strong></div>
            <div class="pay-popup-row"><span style="color:#6B776D;">Remaining Balance:</span><strong id="vpBal"></strong></div>
            <div class="pay-popup-row"><span style="color:#6B776D;">Payment Status:</span><strong id="vpStatus"></strong></div>
            <div class="pay-popup-row"><span style="color:#6B776D;">Order Progress:</span><strong id="vpOrderStatus"></strong></div>
        </div>
        <button type="button" id="closeViewPayModalBtn" class="btn btn-primary" style="width:100%; border-radius:10px;">Close Details</button>
    </div>
</div>

<!-- LIVE POP-UP MODAL: PAYMENT RECEIVED (ADMIN ACCEPT OR REJECT) -->
<div class="pay-popup-backdrop <?= $initialPopupPayment ? 'is-open' : '' ?>" id="paymentReceivedModal">
    <div class="pay-popup-modal">
        <div class="pay-popup-icon">&#8369;</div>
        <span style="font-size:0.72rem; font-weight:800; letter-spacing:0.12em; text-transform:uppercase; color:#B07D29;">
            New QR Payment Notification
        </span>
        <h2 style="margin:4px 0 6px; font-family:'Cormorant Garamond', serif; font-size:1.85rem; color:#1A2F24;">
            Payment Received!
        </h2>
        <p style="margin:0; font-size:0.85rem; color:#5C685E;">
            A customer has submitted a QR payment reference number. Verify and choose whether to accept or reject this order.
        </p>

        <div class="pay-popup-details">
            <div class="pay-popup-row">
                <span style="color:#6B776D;">Order Reference:</span>
                <strong id="popOrderRef"><?= $initialPopupPayment ? e((string)$initialPopupPayment['order_reference']) : '' ?></strong>
            </div>
            <div class="pay-popup-row">
                <span style="color:#6B776D;">Customer:</span>
                <strong id="popCustomer"><?= $initialPopupPayment ? e((string)$initialPopupPayment['customer_name']) : '' ?></strong>
            </div>
            <div class="pay-popup-row">
                <span style="color:#6B776D;">Channel / Plan:</span>
                <strong id="popChannel"><?= $initialPopupPayment ? e((string)$initialPopupPayment['payment_channel'] . ' (' . $initialPopupPayment['payment_type'] . ')') : '' ?></strong>
            </div>
            <div class="pay-popup-row">
                <span style="color:#6B776D;">QR Reference No.:</span>
                <strong id="popQrRef" style="color:#1B6538; letter-spacing:0.5px;"><?= $initialPopupPayment ? e((string)$initialPopupPayment['gateway_transaction_id']) : '' ?></strong>
            </div>
            <div class="pay-popup-row">
                <span style="color:#6B776D;">Order Total:</span>
                <strong id="popAmount" style="font-size:1rem;"><?= $initialPopupPayment ? '&#8369;' . number_format((float)$initialPopupPayment['total_amount'], 2) : '' ?></strong>
            </div>
        </div>

        <div class="pay-popup-actions">
            <form method="POST" style="margin:0;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="dash_action" value="confirm_qr_payment">
                <input type="hidden" name="payment_id" id="popAcceptPaymentId" value="<?= $initialPopupPayment ? (int)$initialPopupPayment['payment_id'] : 0 ?>">
                <button type="submit" class="btn btn-primary" style="width:100%; background:#1B6538; border-color:#1B6538; padding:11px; border-radius:10px;">
                    &#10003; Accept Payment
                </button>
            </form>
            <form method="POST" style="margin:0;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="dash_action" value="reject_qr_payment">
                <input type="hidden" name="payment_id" id="popRejectPaymentId" value="<?= $initialPopupPayment ? (int)$initialPopupPayment['payment_id'] : 0 ?>">
                <button type="submit" class="btn" style="width:100%; background:#FBEAEA; color:#962828; border:1px solid #E5A3A3; padding:11px; border-radius:10px; font-weight:700;">
                    &#10005; Not Received / Reject
                </button>
            </form>
        </div>
        <button type="button" id="closePayPopupBtn" style="margin-top:12px; background:none; border:none; color:#7A827D; font-size:0.78rem; cursor:pointer; text-decoration:underline;">
            Review later in dashboard
        </button>
    </div>
</div>

<!-- LIVE POP-UP MODAL: NEW REFUND REQUEST -->
<div class="pay-popup-backdrop" id="refundReceivedModal">
    <div class="pay-popup-modal">
        <div class="pay-popup-icon" style="background:#FDF3DC; color:#8A5A00; border-color:#E9C77B;">&#8634;</div>
        <span style="font-size:0.72rem; font-weight:800; letter-spacing:0.12em; text-transform:uppercase; color:#8A5A00;">
            New Refund Request Notification
        </span>
        <h2 style="margin:4px 0 6px; font-family:'Cormorant Garamond', serif; font-size:1.85rem; color:#1A2F24;">
            Refund Request Submitted!
        </h2>
        <p style="margin:0; font-size:0.85rem; color:#5C685E;">
            A customer has submitted a new refund request for review.
        </p>

        <div class="pay-popup-details">
            <div class="pay-popup-row">
                <span style="color:#6B776D;">Refund Reference:</span>
                <strong id="refPopCode"><?= $initialPopupRefund ? e((string)$initialPopupRefund['refund_reference']) : '' ?></strong>
            </div>
            <div class="pay-popup-row">
                <span style="color:#6B776D;">Customer:</span>
                <strong id="refPopCustomer"><?= $initialPopupRefund ? e((string)$initialPopupRefund['customer_name']) : '' ?></strong>
            </div>
            <div class="pay-popup-row">
                <span style="color:#6B776D;">Target:</span>
                <strong id="refPopTarget"><?= $initialPopupRefund ? e(strtoupper((string)$initialPopupRefund['target_type']) . ' ' . $initialPopupRefund['target_ref']) : '' ?></strong>
            </div>
            <div class="pay-popup-row">
                <span style="color:#6B776D;">Refund Amount:</span>
                <strong id="refPopAmount" style="color:#8A5A00; font-size:1rem;"><?= $initialPopupRefund ? '&#8369;' . number_format((float)$initialPopupRefund['refund_amount'], 2) : '' ?></strong>
            </div>
            <div class="pay-popup-row">
                <span style="color:#6B776D;">Reason:</span>
                <strong id="refPopReason" style="max-width:230px; text-align:right;"><?= $initialPopupRefund ? e((string)$initialPopupRefund['reason']) : '' ?></strong>
            </div>
        </div>

        <div class="pay-popup-actions">
            <a href="/bella-vista-dining/admin/refunds.php" class="btn btn-primary" style="width:100%; background:#1B6538; border-color:#1B6538; padding:11px; border-radius:10px; text-decoration:none; display:inline-flex; align-items:center; justify-content:center;">
                Open Refund Management
            </a>
            <button type="button" id="closeRefundPopupBtn" class="btn" style="width:100%; background:#F4EFE4; color:#182E22; border:1px solid #D5CEC0; padding:11px; border-radius:10px; font-weight:700; cursor:pointer;">
                Dismiss
            </button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // 1. Header Notification Bell Dropdown Toggle
    const notifBtn = document.getElementById('adminNotifBtn');
    const notifDrop = document.getElementById('adminNotifDropdown');
    if (notifBtn && notifDrop) {
        notifBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            notifDrop.classList.toggle('is-open');
        });
        document.addEventListener('click', function(e) {
            if (!notifDrop.contains(e.target) && e.target !== notifBtn) {
                notifDrop.classList.remove('is-open');
            }
        });
    }

    // 2. Payment Monitor Filter Buttons
    document.querySelectorAll('.pay-filter-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.querySelectorAll('.pay-filter-btn').forEach(b => b.classList.remove('is-active'));
            this.classList.add('is-active');
            const filter = this.getAttribute('data-pay-filter');
            document.querySelectorAll('#paymentMonitorTable tbody tr').forEach(row => {
                const bucket = row.getAttribute('data-pay-bucket');
                row.style.display = (filter === 'all' || bucket === filter) ? '' : 'none';
            });
        });
    });

    // 3. View Payment Details Modal
    const viewModal = document.getElementById('viewPaymentModal');
    const closeViewBtn = document.getElementById('closeViewPayModalBtn');
    document.querySelectorAll('.view-payment-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('vpOrderRef').textContent    = this.dataset.ref;
            document.getElementById('vpCustomer').textContent    = this.dataset.customer;
            document.getElementById('vpPhone').textContent       = this.dataset.phone || 'N/A';
            document.getElementById('vpChannel').textContent     = `${this.dataset.channel} (${this.dataset.plan})`;
            document.getElementById('vpPayRef').textContent      = this.dataset.payref;
            document.getElementById('vpTotal').textContent       = this.dataset.total;
            document.getElementById('vpPaid').textContent        = this.dataset.paid;
            document.getElementById('vpBal').textContent         = this.dataset.bal;
            document.getElementById('vpStatus').textContent      = this.dataset.status;
            document.getElementById('vpOrderStatus').textContent = this.dataset.orderstatus;
            viewModal.classList.add('is-open');
        });
    });
    if (closeViewBtn && viewModal) {
        closeViewBtn.addEventListener('click', () => viewModal.classList.remove('is-open'));
    }

    // 4. Live QR Payment Pop-Up Polling
    const modal = document.getElementById('paymentReceivedModal');
    const closeBtn = document.getElementById('closePayPopupBtn');
    let dismissedPaymentId = 0;

    if (closeBtn && modal) {
        closeBtn.addEventListener('click', function() {
            const currentId = parseInt(document.getElementById('popAcceptPaymentId')?.value || '0', 10);
            dismissedPaymentId = currentId;
            modal.classList.remove('is-open');
        });
    }

    setInterval(async function() {
        try {
            const res = await fetch('/bella-vista-dining/admin/dashboard.php?poll_qr_payment=1', {
                headers: { 'Accept': 'application/json' }
            });
            if (!res.ok) return;
            const data = await res.json();
            if (!data.has_payment || !data.payment) return;

            const p = data.payment;
            const pid = parseInt(p.payment_id, 10);
            if (pid === dismissedPaymentId) return;

            document.getElementById('popOrderRef').textContent = p.order_reference;
            document.getElementById('popCustomer').textContent = p.customer_name;
            document.getElementById('popChannel').textContent = `${p.payment_channel} (${p.payment_type})`;
            document.getElementById('popQrRef').textContent = p.gateway_transaction_id;
            document.getElementById('popAmount').textContent = '\u20B1' + parseFloat(p.total_amount).toLocaleString('en-PH', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
            document.getElementById('popAcceptPaymentId').value = pid;
            document.getElementById('popRejectPaymentId').value = pid;

            if (!modal.classList.contains('is-open')) {
                modal.classList.add('is-open');
            }
        } catch (err) {}
    }, 4000);

    // 5. Live Refund Request Pop-Up Polling
    const refundModal = document.getElementById('refundReceivedModal');
    const closeRefundBtn = document.getElementById('closeRefundPopupBtn');
    let lastSeenRefundId = <?= $initialPopupRefund ? (int)$initialPopupRefund['refund_id'] : 0 ?>;

    if (closeRefundBtn && refundModal) {
        closeRefundBtn.addEventListener('click', function() {
            refundModal.classList.remove('is-open');
        });
    }

    setInterval(async function() {
        try {
            const res = await fetch('/bella-vista-dining/admin/dashboard.php?poll_refunds=1', {
                headers: { 'Accept': 'application/json' }
            });
            if (!res.ok) return;
            const data = await res.json();
            if (!data.has_refund || !data.refund) return;

            const rf = data.refund;
            const rid = parseInt(rf.refund_id, 10);
            if (rid > lastSeenRefundId) {
                lastSeenRefundId = rid;
                document.getElementById('refPopCode').textContent = rf.refund_reference;
                document.getElementById('refPopCustomer').textContent = rf.customer_name;
                document.getElementById('refPopTarget').textContent = `${String(rf.target_type).toUpperCase()} ${rf.target_ref || ''}`.trim();
                document.getElementById('refPopAmount').textContent = '\u20B1' + parseFloat(rf.refund_amount).toLocaleString('en-PH', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
                document.getElementById('refPopReason').textContent = rf.reason || '';
                if (refundModal) {
                    refundModal.classList.add('is-open');
                }
            }
        } catch (err) {}
    }, 4000);
});
</script>
</body>
</html>
