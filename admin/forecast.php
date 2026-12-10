<?php
// File: admin/forecast.php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/smart_features.php';
require_once __DIR__ . '/../includes/admin_layout.php';

require_role(['admin']);

$forecast = bvd_generate_peak_forecast($pdo);
$peakDay  = $forecast['by_day'][0] ?? null;
$peakHour = $forecast['by_hour'][0] ?? null;

$maxHourlyOrders = 1;
foreach ($forecast['operating_hours'] as $oh) {
    if ($oh['actual_orders'] > $maxHourlyOrders) {
        $maxHourlyOrders = $oh['actual_orders'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demand Analytics &amp; Peak Forecast | Bella Vista Admin</title>
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/admin.css?v=<?= time() ?>">
    <style>
        .kpi-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 22px; }
        @media (max-width: 1024px) { .kpi-grid { grid-template-columns: repeat(2, 1fr); } }
        .kpi-card {
            padding: 18px 20px;
            position: relative;
            overflow: hidden;
        }
        .kpi-card::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
            background: linear-gradient(90deg, #1E3F2B, #C8A252);
        }
        .kpi-label { font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.8px; color: #6C7870; font-weight: 700; margin-bottom: 6px; }
        .kpi-value { font-family: 'Cormorant Garamond', serif; font-size: 1.95rem; font-weight: 700; color: #182E22; line-height: 1.1; }
        .kpi-sub { font-size: 0.76rem; color: #5C685E; margin-top: 4px; }

        .card { margin-bottom: 22px; }
        .badge-actual { background: #E6F4EC; color: #1B6538; border: 1px solid #B7E0C7; padding: 3px 9px; border-radius: 999px; font-size: 0.72rem; font-weight: 700; }
        .badge-est { background: #FDF1DD; color: #9E6B1E; border: 1px solid #F1D7A8; padding: 3px 9px; border-radius: 999px; font-size: 0.72rem; font-weight: 700; }

        /* Hourly Bar Chart */
        .hourly-chart {
            display: flex; justify-content: space-between; align-items: flex-end;
            height: 180px; padding: 20px 8px 0; border-bottom: 1.5px solid #E4DDD0;
            background-image: linear-gradient(to top, rgba(228, 221, 208, 0.4) 1px, transparent 1px);
            background-size: 100% 45px;
        }
        .hourly-col { display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; width: 7.5%; }
        .hourly-tip { font-size: 0.7rem; font-weight: 700; color: #2E5A3C; margin-bottom: 4px; }
        .hourly-bar {
            width: 100%; max-width: 34px; border-radius: 6px 6px 0 0; min-height: 6px;
            background: linear-gradient(180deg, #275238 0%, #162B1F 100%); transition: height 0.3s ease;
        }
        .hourly-bar.is-peak { background: linear-gradient(180deg, #D4AA56 0%, #9E6B1E 100%); }
        .hourly-lbl { font-size: 0.72rem; font-weight: 600; color: #6C7870; margin-top: 8px; }

        .two-col { display: grid; grid-template-columns: 1.25fr 1fr; gap: 22px; }
        @media (max-width: 1080px) { .two-col { grid-template-columns: 1fr; } }
    </style>
</head>
<body class="bvd-admin-body">
<?php render_admin_sidebar('forecast'); ?>

<main class="bvd-admin-main">
    <div class="page-header">
        <div class="page-title">
            <span>OPERATIONAL ANALYTICS, STAFFING &amp; PREP FORECAST</span>
            <h1>Peak-Hour Analytics &amp; Demand Forecast</h1>
        </div>
    </div>

    <?php if (!$forecast['has_sufficient_data']): ?>
        <div class="card" style="border-left:4px solid #C8A252; background:rgba(255, 253, 247, 0.94);">
            <strong>Preliminary Estimate Notice:</strong> Only <strong><?= (int)$forecast['total_orders'] ?></strong> historical non-cancelled orders exist in the database. Forecast figures below are preliminary estimates based on recorded transactions and are not guaranteed outcomes.
        </div>
    <?php endif; ?>

    <!-- ANALYTICS KPI SUMMARY -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">Recorded Orders <span class="badge-actual">Actual</span></div>
            <div class="kpi-value"><?= (int)$forecast['total_orders'] ?></div>
            <div class="kpi-sub">Non-cancelled historical orders</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Average Order Value <span class="badge-actual">Actual</span></div>
            <div class="kpi-value"><?= format_peso((float)$forecast['avg_order_value']) ?></div>
            <div class="kpi-sub">Across <?= format_peso((float)$forecast['total_sales']) ?> gross order value</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Busiest Operating Day</div>
            <div class="kpi-value"><?= $peakDay ? e($peakDay['day_name']) : 'N/A' ?></div>
            <div class="kpi-sub"><?= $peakDay ? (int)$peakDay['actual_orders'] . ' actual orders (Closed Mondays)' : 'Awaiting order data' ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Peak Dining Hour</div>
            <div class="kpi-value"><?= $peakHour ? date('g:00 A', mktime((int)$peakHour['hr'], 0)) : 'N/A' ?></div>
            <div class="kpi-sub"><?= $peakHour ? (int)$peakHour['actual_orders'] . ' orders during peak window' : '10:00 AM – 10:00 PM schedule' ?></div>
        </div>
    </div>

    <!-- HOURLY DEMAND DISTRIBUTION CHART -->
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:10px;">
            <h3 style="margin:0; font-family:'Cormorant Garamond', serif; font-size:1.55rem;">
                Hourly Order Volume Analytics (10:00 AM – 9:00 PM) <span class="badge-actual">Actual History</span>
            </h3>
            <span style="font-size:0.78rem; color:#6C7870;">Gold bar indicates peak rush hour</span>
        </div>
        <div class="hourly-chart">
            <?php foreach ($forecast['operating_hours'] as $oh):
                $pct = $oh['actual_orders'] > 0 ? max(12, (int)round(($oh['actual_orders'] / $maxHourlyOrders) * 100)) : 5;
                $isPeakBar = ($peakHour && (int)$peakHour['hr'] === (int)$oh['hr'] && $oh['actual_orders'] > 0);
            ?>
                <div class="hourly-col" title="<?= e($oh['label']) ?>: <?= $oh['actual_orders'] ?> orders (<?= format_peso($oh['actual_sales']) ?>)">
                    <span class="hourly-tip"><?= $oh['actual_orders'] > 0 ? $oh['actual_orders'] : '' ?></span>
                    <div class="hourly-bar <?= $isPeakBar ? 'is-peak' : '' ?>" style="height:<?= $pct ?>%;"></div>
                    <span class="hourly-lbl"><?= e($oh['label']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- DAY-OF-WEEK FORECAST & STAFFING -->
    <div class="two-col">
        <div class="card">
            <h3 style="margin-top:0; font-family:'Cormorant Garamond', serif; font-size:1.5rem;">
                Day-of-Week Demand <span class="badge-actual">Actual</span> vs <span class="badge-est">Estimated Forecast</span>
            </h3>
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
                        <?php if (empty($forecast['by_day'])): ?>
                            <tr><td colspan="5" style="color:#6C7870;">No historical orders recorded yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($forecast['by_day'] as $d):
                                $actOrd   = (int)$d['actual_orders'];
                                $estOrd   = (int)ceil($actOrd * 1.15);
                                $staffRec = $estOrd >= 10 ? '4 Kitchen / 5 Floor' : ($estOrd >= 5 ? '3 Kitchen / 3 Floor' : '2 Kitchen / 2 Floor');
                            ?>
                                <tr>
                                    <td><strong><?= e($d['day_name']) ?></strong></td>
                                    <td><span class="badge-actual"><?= $actOrd ?></span></td>
                                    <td><?= format_peso((float)$d['actual_sales']) ?></td>
                                    <td><span class="badge-est">~<?= $estOrd ?> orders</span></td>
                                    <td><?= e($staffRec) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- INGREDIENT PREP & TABLE ZONE ANALYTICS -->
        <div>
            <div class="card">
                <h3 style="margin-top:0; font-family:'Cormorant Garamond', serif; font-size:1.5rem;">
                    Ingredient Prep Forecast <span class="badge-est">+20% Buffer</span>
                </h3>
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
                            <?php if (empty($forecast['top_items'])): ?>
                                <tr><td colspan="3" style="color:#6C7870;">No dish sales recorded yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($forecast['top_items'] as $ti):
                                    $sold    = (int)$ti['total_sold'];
                                    $prepEst = (int)ceil($sold * 1.20);
                                ?>
                                    <tr>
                                        <td><strong><?= e($ti['item_name']) ?></strong></td>
                                        <td><span class="badge-actual"><?= $sold ?> servings</span></td>
                                        <td><span class="badge-est">~<?= $prepEst ?> servings</span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <h3 style="margin-top:0; font-family:'Cormorant Garamond', serif; font-size:1.5rem;">
                    Table Zone Demand Analytics <span class="badge-actual">Actual</span>
                </h3>
                <div style="overflow-x:auto;">
                    <table class="bvd-table">
                        <thead>
                            <tr>
                                <th>Zone Type</th>
                                <th>Reservations</th>
                                <th>Total Guests</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($forecast['zone_analytics'] as $za): ?>
                                <tr>
                                    <td style="text-transform:uppercase;"><strong><?= e($za['zone_type']) ?></strong></td>
                                    <td><?= (int)$za['total_bookings'] ?> bookings</td>
                                    <td><?= (int)$za['total_guests'] ?> pax</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>
</body>
</html>