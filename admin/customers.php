<?php
// File: admin/customers.php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin_layout.php';

require_role(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? null)) {
    $uid = (int)($_POST['user_id'] ?? 0);
    $act = (string)($_POST['cust_action'] ?? '');
    if ($uid > 0 && $act === 'toggle_status') {
        $pdo->prepare("UPDATE users SET is_active = IF(is_active = 1, 0, 1) WHERE user_id = :id AND role = 'customer'")
            ->execute([':id' => $uid]);
        set_flash('success', 'Customer account status updated.');
    }
    header('Location: /bella-vista-dining/admin/customers.php');
    exit;
}

$customers = $pdo->query("
    SELECT
        u.*,
        COUNT(DISTINCT r.reservation_id) AS total_reservations,
        COUNT(DISTINCT CASE WHEN r.status = 'Pending' THEN r.reservation_id END) AS pending_res,
        COUNT(DISTINCT CASE WHEN r.status IN ('Confirmed', 'Completed') THEN r.reservation_id END) AS completed_res,
        COUNT(DISTINCT CASE WHEN r.status = 'Cancelled' THEN r.reservation_id END) AS cancelled_res,
        COUNT(DISTINCT o.order_id) AS total_orders,
        COUNT(DISTINCT CASE WHEN o.order_status IN ('Pending', 'Awaiting Payment', 'Preparing', 'Ready', 'Served') THEN o.order_id END) AS pending_ord,
        COUNT(DISTINCT CASE WHEN o.order_status IN ('Confirmed', 'Completed') THEN o.order_id END) AS completed_ord,
        COUNT(DISTINCT CASE WHEN o.order_status = 'Cancelled' THEN o.order_id END) AS cancelled_ord,
        COALESCE(SUM(CASE WHEN o.order_status != 'Cancelled' THEN o.total_amount ELSE 0 END), 0) AS lifetime_spend
    FROM users u
    LEFT JOIN reservations r ON r.user_id = u.user_id
    LEFT JOIN orders o ON o.user_id = u.user_id
    WHERE u.role = 'customer'
    GROUP BY u.user_id
    ORDER BY u.user_id DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customers | Bella Vista Admin</title>
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/admin.css?v=<?= time() ?>">
    <style>
        .header-banner {
            background: rgba(255, 255, 255, 0.92); backdrop-filter: blur(8px);
            border: 1px solid var(--border-soft); border-radius: 16px;
            padding: 18px 24px; margin-bottom: 22px;
            display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;
            box-shadow: 0 4px 16px rgba(24,46,34,0.05);
        }
        .search-box {
            padding: 10px 16px; border: 1px solid var(--border-soft); border-radius: 999px;
            width: 280px; background: #FAF7EF; font-size: 0.88rem; outline: none;
        }
        .status-pills-wrap { display: flex; flex-wrap: wrap; gap: 5px; margin-top: 4px; }
        .mini-pill {
            padding: 2px 8px; border-radius: 999px; font-size: 0.71rem; font-weight: 700; display: inline-block;
        }
        .pill-pending { background: #FDF1DD; color: #9E6B1E; border: 1px solid #F1D7A8; }
        .pill-completed { background: #E6F4EC; color: #1B6538; border: 1px solid #B7E0C7; }
        .pill-cancelled { background: #FBEAEA; color: #9E2A2A; border: 1px solid #ECC0C0; }
        .badge-active { background: #E6F4EC; color: #1B6538; border: 1px solid #B7E0C7; padding: 4px 10px; border-radius: 999px; font-size: 0.74rem; font-weight: 700; }
        .badge-inactive { background: #FBEAEA; color: #9E2A2A; border: 1px solid #ECC0C0; padding: 4px 10px; border-radius: 999px; font-size: 0.74rem; font-weight: 700; }
    </style>
</head>
<body class="bvd-admin-body">

<?php render_admin_sidebar('customers'); ?>

<main class="bvd-admin-main">
    <div class="header-banner">
        <div class="page-title">
            <span>GUEST DIRECTORY &amp; LOYALTY</span>
            <h1>Registered Customers (<?= count($customers) ?>)</h1>
        </div>
        <input type="text" id="custSearchInput" class="search-box" placeholder="Search name, email, or phone...">
    </div>

    <?php render_flash_messages(); ?>

    <div class="card" style="overflow-x:auto;">
        <table class="bvd-table" id="customersTable">
            <thead>
                <tr>
                    <th>Customer</th>
                    <th>Contact</th>
                    <th>Reservations Breakdown</th>
                    <th>Orders Breakdown</th>
                    <th>Lifetime Spend</th>
                    <th>Account Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($customers)): ?>
                    <tr><td colspan="7" style="text-align:center; padding:30px; color:var(--text-muted);">No registered customers found.</td></tr>
                <?php else: ?>
                    <?php foreach ($customers as $c):
                        $isActive = (int)($c['is_active'] ?? 1) === 1;
                        $searchStr = strtolower(($c['full_name'] ?? '') . ' ' . ($c['email'] ?? '') . ' ' . ($c['phone'] ?? ''));
                        $totPending   = (int)$c['pending_res'] + (int)$c['pending_ord'];
                        $totCompleted = (int)$c['completed_res'] + (int)$c['completed_ord'];
                        $totCancelled = (int)$c['cancelled_res'] + (int)$c['cancelled_ord'];
                    ?>
                        <tr data-search="<?= e($searchStr) ?>">
                            <td>
                                <strong><?= e((string)$c['full_name']) ?></strong><br>
                                <small style="color:var(--text-muted);">Joined <?= !empty($c['created_at']) ? date('M d, Y', strtotime((string)$c['created_at'])) : 'N/A' ?></small>
                            </td>
                            <td>
                                <?= e((string)$c['email']) ?><br>
                                <small style="color:var(--text-muted);"><?= e((string)($c['phone'] ?? 'No phone')) ?></small>
                            </td>
                            <td>
                                <strong><?= (int)$c['total_reservations'] ?></strong> total
                                <div class="status-pills-wrap">
                                    <span class="mini-pill pill-pending">Pending: <?= (int)$c['pending_res'] ?></span>
                                    <span class="mini-pill pill-completed">Completed: <?= (int)$c['completed_res'] ?></span>
                                    <span class="mini-pill pill-cancelled">Cancelled: <?= (int)$c['cancelled_res'] ?></span>
                                </div>
                            </td>
                            <td>
                                <strong><?= (int)$c['total_orders'] ?></strong> total
                                <div class="status-pills-wrap">
                                    <span class="mini-pill pill-pending">Pending: <?= (int)$c['pending_ord'] ?></span>
                                    <span class="mini-pill pill-completed">Completed: <?= (int)$c['completed_ord'] ?></span>
                                    <span class="mini-pill pill-cancelled">Cancelled: <?= (int)$c['cancelled_ord'] ?></span>
                                </div>
                            </td>
                            <td><strong style="color:#1B6538;"><?= format_peso((float)$c['lifetime_spend']) ?></strong></td>
                            <td>
                                <span class="<?= $isActive ? 'badge-active' : 'badge-inactive' ?>">
                                    <?= $isActive ? 'Active' : 'Suspended' ?>
                                </span>
                            </td>
                            <td>
                                <form method="POST" style="margin:0;">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="user_id" value="<?= (int)$c['user_id'] ?>">
                                    <input type="hidden" name="cust_action" value="toggle_status">
                                    <button type="submit" class="btn btn-sm" style="border:1px solid #D5CEC0; background:#fff;">
                                        <?= $isActive ? 'Suspend' : 'Activate' ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</main>

<script>
document.getElementById('custSearchInput')?.addEventListener('input', function() {
    const q = this.value.trim().toLowerCase();
    document.querySelectorAll('#customersTable tbody tr[data-search]').forEach(tr => {
        const hay = tr.getAttribute('data-search') || '';
        tr.style.display = hay.includes(q) ? '' : 'none';
    });
});
</script>
</body>
</html>