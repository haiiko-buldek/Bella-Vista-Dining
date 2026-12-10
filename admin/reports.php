<?php
// File: admin/reports.php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin_layout.php';

require_role(['admin']);

$allowedViews = [
    'all'         => 'All Reports',
    'daily_sales' => 'Daily Sales Trend',
    'category'    => 'Revenue by Category',
    'peak_hour'   => 'Peak Hour Analytics',
    'dow_demand'  => 'Day-of-Week Demand',
    'prep'        => 'Ingredient Prep Forecast',
];

$viewFilter = strtolower(trim((string)($_GET['view'] ?? 'all')));
if (!array_key_exists($viewFilter, $allowedViews)) {
    $viewFilter = 'all';
}

$dateFrom = trim((string)($_GET['from'] ?? date('Y-m-01')));
$dateTo   = trim((string)($_GET['to'] ?? date('Y-m-d')));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $dateFrom = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo = date('Y-m-d');
}
if ($dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}

// 1. Orders in date range
$ordStmt = $pdo->prepare("
    SELECT
        o.order_id,
        o.order_reference,
        o.total_amount,
        o.paid_amount,
        o.remaining_balance,
        o.payment_status,
        o.order_status,
        o.created_at
    FROM orders o
    WHERE DATE(o.created_at) BETWEEN :dfrom AND :dto
    ORDER BY o.created_at ASC, o.order_id ASC
");
$ordStmt->execute([':dfrom' => $dateFrom, ':dto' => $dateTo]);
$rangeOrders = $ordStmt->fetchAll();

$totalOrdersInRange  = count($rangeOrders);
$activeOrdersCount   = 0;
$cancelledOrdersCnt  = 0;
$grossOrderSales     = 0.0;
$pendingBalancesSum  = 0.0;
$dailySalesMap       = [];

foreach ($rangeOrders as $o) {
    $st     = strtolower(trim((string)($o['order_status'] ?? '')));
    $tot    = (float)($o['total_amount'] ?? 0);
    $bal    = (float)($o['remaining_balance'] ?? 0);
    $dayKey = date('Y-m-d', strtotime((string)$o['created_at']));

    if ($st === 'cancelled') {
        $cancelledOrdersCnt++;
    } else {
        $activeOrdersCount++;
        $grossOrderSales += $tot;
        $dailySalesMap[$dayKey] = ($dailySalesMap[$dayKey] ?? 0.0) + $tot;
    }

    if ($bal > 0 && $st !== 'cancelled') {
        $pendingBalancesSum += $bal;
    }
}

$avgOrderValue   = $activeOrdersCount > 0 ? ($grossOrderSales / $activeOrdersCount) : 0.0;
$fulfillmentRate = $totalOrdersInRange > 0 ? round(($activeOrdersCount / $totalOrdersInRange) * 100, 1) : 0.0;

// 2. Collected revenue from verified paid payments in date range
$collectedRevenue = 0.0;
try {
    $payStmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount_paid), 0)
        FROM payments
        WHERE DATE(created_at) BETWEEN :dfrom AND :dto
          AND LOWER(COALESCE(status, '')) = 'verified paid'
    ");
    $payStmt->execute([':dfrom' => $dateFrom, ':dto' => $dateTo]);
    $collectedRevenue = (float)$payStmt->fetchColumn();
} catch (Throwable $e) {
    foreach ($rangeOrders as $o) {
        if (strtolower(trim((string)($o['order_status'] ?? ''))) !== 'cancelled') {
            $collectedRevenue += (float)($o['paid_amount'] ?? 0);
        }
    }
}

// 3. Reservations in date range
$resTotalCount     = 0;
$resConfirmedCount = 0;
$resGuestsSum      = 0;
try {
    $resStmt = $pdo->prepare("
        SELECT status, guest_count
        FROM reservations
        WHERE reservation_date BETWEEN :dfrom AND :dto
    ");
    $resStmt->execute([':dfrom' => $dateFrom, ':dto' => $dateTo]);
    foreach ($resStmt->fetchAll() as $r) {
        $resTotalCount++;
        $resGuestsSum += (int)($r['guest_count'] ?? 0);
        if (strtolower(trim((string)($r['status'] ?? ''))) === 'confirmed') {
            $resConfirmedCount++;
        }
    }
} catch (Throwable $e) {
    $resTotalCount = 0;
}

// 4. Revenue by Category (within date range, non-cancelled orders)
$categoryRows = [];
$totalCatRev  = 0.0;
try {
    $catStmt = $pdo->prepare("
        SELECT
            COALESCE(NULLIF(TRIM(mi.category), ''), 'Uncategorized') AS cat_name,
            COALESCE(SUM(oi.quantity), 0) AS qty_sold,
            COALESCE(SUM(oi.quantity * oi.unit_price), 0) AS rev_total
        FROM order_items oi
        JOIN orders o ON oi.order_id = o.order_id
        LEFT JOIN menu_items mi ON oi.item_id = mi.item_id
        WHERE DATE(o.created_at) BETWEEN :dfrom AND :dto
          AND LOWER(COALESCE(o.order_status, '')) != 'cancelled'
        GROUP BY COALESCE(NULLIF(TRIM(mi.category), ''), 'Uncategorized')
        ORDER BY rev_total DESC
    ");
    $catStmt->execute([':dfrom' => $dateFrom, ':dto' => $dateTo]);
    $categoryRows = $catStmt->fetchAll();
    foreach ($categoryRows as $cr) {
        $totalCatRev += (float)($cr['rev_total'] ?? 0);
    }
} catch (Throwable $e) {
    $categoryRows = [];
}

// 5. Peak-Hour Analytics & Day-of-Week Demand (non-cancelled historical orders)
$activeHistStmt = $pdo->query("
    SELECT total_amount, created_at
    FROM orders
    WHERE LOWER(COALESCE(order_status, '')) != 'cancelled'
");
$histOrders = $activeHistStmt->fetchAll();

$hourlyCounts = [];
for ($h = 10; $h <= 21; $h++) {
    $hourlyCounts[$h] = 0;
}

$operatingDays = ['Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$dowOrders = array_fill_keys($operatingDays, 0);
$dowSales  = array_fill_keys($operatingDays, 0.0);

foreach ($histOrders as $ho) {
    $amt = (float)($ho['total_amount'] ?? 0);
    $ts  = strtotime((string)($ho['created_at'] ?? ''));
    if ($ts !== false) {
        $hr = (int)date('G', $ts);
        if ($hr < 10) $hr = 10;
        if ($hr > 21) $hr = 21;
        $hourlyCounts[$hr]++;

        $dName = date('l', $ts);
        if (isset($dowOrders[$dName])) {
            $dowOrders[$dName]++;
            $dowSales[$dName] += $amt;
        }
    }
}

$peakHour = 16;
$peakHourOrders = -1;
foreach ($hourlyCounts as $hr => $cnt) {
    if ($cnt > $peakHourOrders) {
        $peakHourOrders = $cnt;
        $peakHour = $hr;
    }
}
$maxHourlyCount = max(1, (int)max($hourlyCounts));

// 6. Ingredient Prep Forecast (+20% buffer on dish servings)
$prepRows = [];
try {
    $prepStmt = $pdo->query("
        SELECT
            COALESCE(mi.item_name, 'Menu Item') AS dish_name,
            COALESCE(SUM(oi.quantity), 0) AS sold_qty
        FROM order_items oi
        JOIN orders o ON oi.order_id = o.order_id
        LEFT JOIN menu_items mi ON oi.item_id = mi.item_id
        WHERE LOWER(COALESCE(o.order_status, '')) != 'cancelled'
        GROUP BY oi.item_id, mi.item_name
        ORDER BY sold_qty DESC
        LIMIT 8
    ");
    $prepRows = $prepStmt->fetchAll();
} catch (Throwable $e) {
    $prepRows = [];
}

// Optional Excel (.xls) download
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    $filename = 'bella-vista-reports-' . $dateFrom . '-to-' . $dateTo . '.xls';
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo "\xEF\xBB\xBF";
    echo "<html><head><meta charset='UTF-8'><style>
        table { border-collapse: collapse; width: 100%; margin-bottom: 18px; font-family: Arial, sans-serif; }
        th { background-color: #162E1F; color: #FFFFFF; border: 1px solid #C5A467; padding: 7px; text-align: left; }
        td { border: 1px solid #D8D0C0; padding: 6px; }
        h2, h3 { color: #162E1F; font-family: Arial, sans-serif; }
    </style></head><body>";

    echo "<h2>Bella Vista — Sales &amp; Activity Reports</h2>";
    echo "<p><strong>Date Range:</strong> " . e($dateFrom) . " to " . e($dateTo) . " | <strong>Filter Report:</strong> " . e($allowedViews[$viewFilter]) . "</p>";

    echo "<h3>Daily Sales Trend</h3><table><tr><th>Date</th><th>Sales</th></tr>";
    foreach ($dailySalesMap as $dKey => $dVal) {
        echo "<tr><td>" . e($dKey) . "</td><td>" . number_format((float)$dVal, 2) . "</td></tr>";
    }
    echo "</table>";

    echo "<h3>Revenue by Category</h3><table><tr><th>Category</th><th>Qty Sold</th><th>Revenue</th></tr>";
    foreach ($categoryRows as $cr) {
        echo "<tr><td>" . e((string)$cr['cat_name']) . "</td><td>" . (int)$cr['qty_sold'] . "</td><td>" . number_format((float)$cr['rev_total'], 2) . "</td></tr>";
    }
    echo "</table>";

    echo "<h3>Day-of-Week Demand</h3><table><tr><th>Operating Day</th><th>Actual Orders</th><th>Actual Sales</th><th>Est. Next Week</th><th>Staffing</th></tr>";
    foreach ($dowOrders as $dName => $dCnt) {
        $estOrd = (int)round($dCnt * 1.15);
        $staff  = $estOrd >= 5 ? '3 Kitchen / 3 Floor' : '2 Kitchen / 2 Floor';
        echo "<tr><td>" . e($dName) . "</td><td>" . (int)$dCnt . "</td><td>" . number_format((float)$dowSales[$dName], 2) . "</td><td>~" . $estOrd . " orders</td><td>" . e($staff) . "</td></tr>";
    }
    echo "</table>";

    echo "<h3>Ingredient Prep Forecast (+20% Buffer)</h3><table><tr><th>Dish</th><th>Actual Sold</th><th>Est. Prep Target</th></tr>";
    foreach ($prepRows as $pr) {
        $sold = (int)($pr['sold_qty'] ?? 0);
        $prep = (int)ceil($sold * 1.20);
        echo "<tr><td>" . e((string)$pr['dish_name']) . "</td><td>" . $sold . " servings</td><td>~" . $prep . " servings</td></tr>";
    }
    echo "</table></body></html>";
    exit;
}

$excelUrl = '/bella-vista-dining/admin/reports.php?export=excel&view=' . urlencode($viewFilter) . '&from=' . urlencode($dateFrom) . '&to=' . urlencode($dateTo);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales &amp; Activity Reports | Bella Vista Admin</title>
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/admin.css?v=<?= time() ?>">
    <style>
        .header-banner {
            background: rgba(255, 255, 255, 0.92); backdrop-filter: blur(8px);
            border: 1px solid var(--border-soft); border-radius: 16px;
            padding: 18px 24px; margin-bottom: 20px;
            display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;
            box-shadow: 0 4px 16px rgba(24,46,34,0.05);
        }
        .bv-controls {
            display: flex; align-items: center; flex-wrap: wrap; gap: 8px;
        }
        .bv-ctrl-pill {
            display: inline-flex; align-items: center; gap: 6px;
            background: #FAF7F0; border: 1px solid #DFD6C5; border-radius: 10px;
            padding: 6px 10px; font-size: 0.78rem; font-weight: 600; color: #4B584E;
        }
        .bv-ctrl-pill select,
        .bv-ctrl-pill input[type="date"] {
            border: none; background: transparent; color: var(--text-dark);
            font-size: 0.8rem; font-weight: 700; outline: none; cursor: pointer;
        }
        .bv-btn-light {
            background: #FAF7F0; color: var(--text-dark); border: 1px solid #D5CEC0;
            border-radius: 10px; padding: 8px 13px; font-size: 0.8rem; font-weight: 700;
            cursor: pointer; text-decoration: none; display: inline-flex; align-items: center;
        }
        .bv-btn-light:hover { background: #F1E9D6; }

        .bv-kpi-grid {
            display: grid; grid-template-columns: repeat(5, 1fr); gap: 14px; margin-bottom: 20px;
        }
        @media (max-width: 1160px) { .bv-kpi-grid { grid-template-columns: repeat(3, 1fr); } }
        @media (max-width: 700px) { .bv-kpi-grid { grid-template-columns: 1fr; } }
        .bv-kpi-card {
            background: rgba(255, 255, 255, 0.94); border: 1px solid var(--border-soft);
            border-top: 3px solid #234630; border-radius: 14px; padding: 15px 16px;
            box-shadow: 0 4px 14px rgba(24,46,34,0.04);
        }
        .bv-kpi-card.is-gold { border-top-color: #C59B43; }
        .bv-kpi-card.is-amber { border-top-color: #D48A1C; }
        .bv-kpi-lbl {
            font-size: 0.66rem; font-weight: 800; letter-spacing: 0.09em;
            text-transform: uppercase; color: var(--text-muted); margin-bottom: 6px;
        }
        .bv-kpi-val {
            font-size: 1.45rem; font-weight: 800; color: var(--text-dark); margin-bottom: 4px;
        }
        .bv-kpi-card.is-gold .bv-kpi-val { color: #1E5631; }
        .bv-kpi-card.is-amber .bv-kpi-val { color: #B86B14; }
        .bv-kpi-sub { font-size: 0.73rem; color: var(--text-muted); }

        .bv-row-2 {
            display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;
        }
        @media (max-width: 960px) { .bv-row-2 { grid-template-columns: 1fr; } }
        .bv-card-head {
            display: flex; justify-content: space-between; align-items: center;
            flex-wrap: wrap; gap: 8px; margin-bottom: 14px;
        }
        .bv-card-head h3 {
            margin: 0; font-family: 'Cormorant Garamond', serif; font-size: 1.55rem; color: var(--text-dark);
        }
        .bv-card-note { font-size: 0.76rem; color: var(--text-muted); }

        .bv-bars-wrap {
            display: flex; align-items: flex-end; justify-content: space-around; gap: 14px;
            height: 190px; padding: 24px 12px 10px;
            background: #FAF8F2; border: 1px solid #ECE5D5; border-radius: 12px;
        }
        .bv-bar-col {
            display: flex; flex-direction: column; align-items: center; justify-content: flex-end;
            height: 100%; flex: 1; max-width: 95px;
        }
        .bv-bar-amt { font-size: 0.72rem; font-weight: 700; color: var(--text-dark); margin-bottom: 5px; white-space: nowrap; }
        .bv-bar-fill { width: 34px; min-height: 8px; border-radius: 6px 6px 0 0; background: #1B3B28; }
        .bv-bar-lbl { font-size: 0.72rem; color: var(--text-muted); margin-top: 7px; white-space: nowrap; }

        .bv-cat-row { margin-bottom: 12px; }
        .bv-cat-meta {
            display: flex; justify-content: space-between; align-items: baseline;
            gap: 10px; font-size: 0.82rem; margin-bottom: 4px;
        }
        .bv-cat-title { font-weight: 700; color: var(--text-dark); }
        .bv-cat-title small { font-weight: 400; color: var(--text-muted); }
        .bv-cat-amt { font-weight: 700; color: var(--text-dark); white-space: nowrap; }
        .bv-cat-amt small { font-weight: 400; color: var(--text-muted); }
        .bv-progress-bg { width: 100%; height: 7px; background: #EFEAE0; border-radius: 999px; overflow: hidden; }
        .bv-progress-bar { height: 100%; background: #1B3B28; border-radius: 999px; }

        .bv-hourly-bars {
            display: grid; grid-template-columns: repeat(12, 1fr); gap: 8px; align-items: end;
            height: 175px; padding: 20px 10px 8px;
            background: #FAF8F2; border: 1px solid #ECE5D5; border-radius: 12px;
        }
        @media (max-width: 720px) {
            .bv-hourly-bars { grid-template-columns: repeat(6, 1fr); height: auto; align-items: stretch; }
        }
        .bv-hr-item {
            display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%;
        }
        .bv-hr-count { font-size: 0.72rem; font-weight: 700; color: var(--text-dark); margin-bottom: 4px; }
        .bv-hr-rect { width: 100%; max-width: 34px; min-height: 6px; border-radius: 6px 6px 0 0; background: #234630; }
        .bv-hr-rect.is-peak { background: #C59B43; }
        .bv-hr-label { font-size: 0.7rem; color: var(--text-muted); margin-top: 6px; white-space: nowrap; }

        .bv-badge-est {
            display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 0.72rem; font-weight: 700;
            background: #FDF3DC; color: #9A6414; border: 1px solid #E8C784;
        }
        .bv-badge-sold {
            display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 0.72rem; font-weight: 700;
            background: #E9F3ED; color: #1B5E37; border: 1px solid #B5D9C4;
        }
        .bv-hidden { display: none !important; }

        @media print {
            .bvd-admin-sidebar, .bv-no-print { display: none !important; }
            .bvd-admin-main { margin-left: 0 !important; padding: 0 !important; }
            .bv-hidden { display: block !important; }
        }
    </style>
</head>
<body class="bvd-admin-body">

<?php render_admin_sidebar('reports'); ?>

<main class="bvd-admin-main">
    <div class="header-banner">
        <div class="page-title">
            <span>FINANCIAL &amp; OPERATIONAL PERFORMANCE</span>
            <h1>Sales &amp; Activity Reports</h1>
        </div>

        <form method="GET" class="bv-controls bv-no-print" id="adminReportFilterForm">
            <div class="bv-ctrl-pill">
                <label for="filterReportSelect">Filter Report:</label>
                <select name="view" id="filterReportSelect">
                    <?php foreach ($allowedViews as $vKey => $vLabel): ?>
                        <option value="<?= e($vKey) ?>" <?= $viewFilter === $vKey ? 'selected' : '' ?>><?= e($vLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="bv-ctrl-pill">
                <label for="dateFrom">From:</label>
                <input type="date" id="dateFrom" name="from" value="<?= e($dateFrom) ?>">
            </div>

            <div class="bv-ctrl-pill">
                <label for="dateTo">To:</label>
                <input type="date" id="dateTo" name="to" value="<?= e($dateTo) ?>">
            </div>

            <button type="submit" class="btn btn-primary btn-sm">Apply Range</button>
            <a href="<?= e($excelUrl) ?>" class="bv-btn-light">Export Excel</a>
            <button type="button" onclick="window.print()" class="bv-btn-light">Print Report</button>
        </form>
    </div>

    <!-- Top KPI Cards -->
    <div class="bv-kpi-grid" id="kpiCardsRow">
        <div class="bv-kpi-card">
            <div class="bv-kpi-lbl">Gross Order Sales</div>
            <div class="bv-kpi-val"><?= format_peso($grossOrderSales) ?></div>
            <div class="bv-kpi-sub"><?= $activeOrdersCount ?> completed / active orders</div>
        </div>
        <div class="bv-kpi-card is-gold">
            <div class="bv-kpi-lbl">Collected Revenue</div>
            <div class="bv-kpi-val"><?= format_peso($collectedRevenue) ?></div>
            <div class="bv-kpi-sub">Verified paid payments</div>
        </div>
        <div class="bv-kpi-card">
            <div class="bv-kpi-lbl">Avg. Order Value</div>
            <div class="bv-kpi-val"><?= format_peso($avgOrderValue) ?></div>
            <div class="bv-kpi-sub"><?= $fulfillmentRate ?>% order fulfillment rate</div>
        </div>
        <div class="bv-kpi-card">
            <div class="bv-kpi-lbl">Table Reservations</div>
            <div class="bv-kpi-val"><?= $resTotalCount ?></div>
            <div class="bv-kpi-sub"><?= $resConfirmedCount ?> confirmed &bull; <?= $resGuestsSum ?> guests</div>
        </div>
        <div class="bv-kpi-card is-amber">
            <div class="bv-kpi-lbl">Pending Balances</div>
            <div class="bv-kpi-val"><?= format_peso($pendingBalancesSum) ?></div>
            <div class="bv-kpi-sub"><?= $cancelledOrdersCnt ?> cancelled orders excluded</div>
        </div>
    </div>

    <!-- Section Pair 1: Daily Sales Trend + Revenue by Category -->
    <div class="bv-row-2" id="rowSalesCategory">
        <section class="card bv-report-section" data-section="daily_sales" id="sectionDailySales" style="margin-bottom:0;">
            <div class="bv-card-head">
                <h3>Daily Sales Trend</h3>
                <span class="bv-card-note"><?= e($dateFrom) ?> to <?= e($dateTo) ?></span>
            </div>
            <?php if (empty($dailySalesMap)): ?>
                <p style="color:var(--text-muted); font-size:0.86rem; margin:20px 0;">No active sales recorded in this date range.</p>
            <?php else:
                $maxSale = max(1.0, (float)max($dailySalesMap));
            ?>
                <div class="bv-bars-wrap">
                    <?php foreach ($dailySalesMap as $dKey => $dAmt):
                        $pct = (int)round(($dAmt / $maxSale) * 100);
                        $lbl = date('M d', strtotime($dKey));
                    ?>
                        <div class="bv-bar-col">
                            <span class="bv-bar-amt">&#8369;<?= number_format((float)$dAmt, 0) ?></span>
                            <div class="bv-bar-fill" style="height: <?= max(8, $pct) ?>%;"></div>
                            <span class="bv-bar-lbl"><?= e($lbl) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card bv-report-section" data-section="category" id="sectionCategory" style="margin-bottom:0;">
            <div class="bv-card-head">
                <h3>Revenue by Category</h3>
                <span class="bv-card-note">Share %</span>
            </div>
            <?php if (empty($categoryRows)): ?>
                <p style="color:var(--text-muted); font-size:0.86rem; margin:20px 0;">No category items sold in this date range.</p>
            <?php else: ?>
                <?php foreach ($categoryRows as $cr):
                    $cName = (string)$cr['cat_name'];
                    $cQty  = (int)$cr['qty_sold'];
                    $cRev  = (float)$cr['rev_total'];
                    $pct   = $totalCatRev > 0 ? round(($cRev / $totalCatRev) * 100, 1) : 0.0;
                ?>
                    <div class="bv-cat-row">
                        <div class="bv-cat-meta">
                            <span class="bv-cat-title"><?= e($cName) ?> <small>(<?= $cQty ?> sold)</small></span>
                            <span class="bv-cat-amt"><?= format_peso($cRev) ?> <small>(<?= $pct ?>%)</small></span>
                        </div>
                        <div class="bv-progress-bg">
                            <div class="bv-progress-bar" style="width: <?= max(2, min(100, $pct)) ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </div>

    <!-- Peak Hour Analytics -->
    <section class="card bv-report-section" data-section="peak_hour" id="sectionPeakHour" style="margin-bottom:20px;">
        <div class="bv-card-head">
            <h3>Hourly Order Volume Analytics (10:00 AM – 9:00 PM)</h3>
            <span class="bv-card-note">Gold bar indicates peak rush hour (Peak: <?= e(date('g:00 A', mktime($peakHour, 0, 0))) ?>)</span>
        </div>
        <div class="bv-hourly-bars">
            <?php foreach ($hourlyCounts as $hr => $cnt):
                $pct    = (int)round(($cnt / $maxHourlyCount) * 100);
                $lbl    = date('g A', mktime($hr, 0, 0));
                $isPeak = ($hr === $peakHour && $cnt > 0);
            ?>
                <div class="bv-hr-item">
                    <span class="bv-hr-count"><?= (int)$cnt ?></span>
                    <div class="bv-hr-rect <?= $isPeak ? 'is-peak' : '' ?>" style="height: <?= max(6, $pct) ?>%;"></div>
                    <span class="bv-hr-label"><?= e($lbl) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Section Pair 2: Day-of-Week Demand + Ingredient Prep Forecast -->
    <div class="bv-row-2" id="rowDemandPrep">
        <section class="card bv-report-section" data-section="dow_demand" id="sectionDowDemand" style="margin-bottom:0;">
            <div class="bv-card-head">
                <h3>Day-of-Week Demand</h3>
                <span class="bv-card-note">Actual vs Estimated Forecast</span>
            </div>
            <div style="overflow-x:auto;">
                <table class="bvd-table">
                    <thead>
                        <tr>
                            <th>Operating Day</th>
                            <th>Actual Orders</th>
                            <th>Actual Sales</th>
                            <th>Est. Next Week</th>
                            <th>Staffing Advisory</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dowOrders as $dName => $dCnt):
                            $estNext  = (int)round($dCnt * 1.15);
                            $staffTip = $estNext >= 5 ? '3 Kitchen / 3 Floor' : '2 Kitchen / 2 Floor';
                        ?>
                            <tr>
                                <td><strong><?= e($dName) ?></strong></td>
                                <td><?= (int)$dCnt ?></td>
                                <td><?= format_peso((float)$dowSales[$dName]) ?></td>
                                <td><span class="bv-badge-est">~<?= $estNext ?> orders</span></td>
                                <td><?= e($staffTip) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card bv-report-section" data-section="prep" id="sectionPrep" style="margin-bottom:0;">
            <div class="bv-card-head">
                <h3>Ingredient Prep Forecast</h3>
                <span class="bv-badge-est">+20% Buffer</span>
            </div>
            <?php if (empty($prepRows)): ?>
                <p style="color:var(--text-muted); font-size:0.86rem; margin:16px 0;">No dish sales history available yet.</p>
            <?php else: ?>
                <div style="overflow-x:auto;">
                    <table class="bvd-table">
                        <thead>
                            <tr>
                                <th>Dish</th>
                                <th>Actual Sold</th>
                                <th>Est. Prep Target</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($prepRows as $pr):
                                $sold       = (int)($pr['sold_qty'] ?? 0);
                                $prepTarget = (int)ceil($sold * 1.20);
                            ?>
                                <tr>
                                    <td><strong><?= e((string)$pr['dish_name']) ?></strong></td>
                                    <td><span class="bv-badge-sold"><?= $sold ?> servings</span></td>
                                    <td><span class="bv-badge-est">~<?= $prepTarget ?> servings</span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const selectEl = document.getElementById('filterReportSelect');
    const sections = document.querySelectorAll('.bv-report-section');
    const rowSalesCategory = document.getElementById('rowSalesCategory');
    const rowDemandPrep = document.getElementById('rowDemandPrep');

    function applyFilterReport() {
        if (!selectEl) return;
        const val = selectEl.value;

        sections.forEach(function(sec) {
            const key = sec.getAttribute('data-section');
            if (val === 'all' || key === val) {
                sec.classList.remove('bv-hidden');
            } else {
                sec.classList.add('bv-hidden');
            }
        });

        if (rowSalesCategory) {
            const showRow1 = (val === 'all' || val === 'daily_sales' || val === 'category');
            rowSalesCategory.classList.toggle('bv-hidden', !showRow1);
        }

        if (rowDemandPrep) {
            const showRow2 = (val === 'all' || val === 'dow_demand' || val === 'prep');
            rowDemandPrep.classList.toggle('bv-hidden', !showRow2);
        }
    }

    if (selectEl) {
        selectEl.addEventListener('change', applyFilterReport);
        applyFilterReport();
    }
});
</script>
</body>
</html>