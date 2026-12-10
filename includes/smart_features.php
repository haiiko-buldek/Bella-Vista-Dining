<?php
// File: includes/smart_features.php
declare(strict_types=1);

function bvd_get_taste_profile(PDO $pdo, int $userId): ?array
{
    if ($userId <= 0) {
        return null;
    }
    try {
        $stmt = $pdo->prepare("SELECT * FROM customer_taste_profiles WHERE user_id = :uid LIMIT 1");
        $stmt->execute([':uid' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function bvd_get_personalized_recommendations(PDO $pdo, int $userId, array $availableDishes): array
{
    $profile = bvd_get_taste_profile($pdo, $userId);
    $consent = ($profile && (int)$profile['consent_granted'] === 1);
    $allergies = [];
    if ($consent && trim((string)$profile['allergies']) !== '') {
        $allergies = array_filter(array_map('trim', explode(',', strtolower((string)$profile['allergies']))));
    }

    // Returning customer history (only used when opt-in consent is granted)
    $pastFavs = [];
    if ($userId > 0 && $consent) {
        try {
            $hist = $pdo->prepare("
                SELECT m.item_id, m.item_name, m.price, m.calories, m.protein_g, SUM(oi.quantity) AS times_ordered
                FROM orders o
                JOIN order_items oi ON oi.order_id = o.order_id
                JOIN menu_items m ON m.item_id = oi.item_id
                WHERE o.user_id = :uid AND o.order_status <> 'Cancelled' AND m.is_available = 1
                GROUP BY m.item_id, m.item_name, m.price, m.calories, m.protein_g
                ORDER BY times_ordered DESC
                LIMIT 2
            ");
            $hist->execute([':uid' => $userId]);
            $pastFavs = $hist->fetchAll();
        } catch (Throwable $e) {
            $pastFavs = [];
        }
    }

    // Strictly filter out any dish matching known customer allergies or restrictions
    $safeDishes = array_values(array_filter($availableDishes, function ($dish) use ($allergies) {
        if ((int)($dish['is_available'] ?? 1) !== 1) {
            return false;
        }
        if (empty($allergies)) {
            return true;
        }
        $hay = strtolower((string)($dish['item_name'] ?? '') . ' ' . (string)($dish['description'] ?? ''));
        foreach ($allergies as $alg) {
            if ($alg !== '' && str_contains($hay, $alg)) {
                return false;
            }
        }
        return true;
    }));

    $goal = $consent ? (string)($profile['dietary_goal'] ?? 'Balanced') : 'Balanced';
    if ($goal === 'High-Protein') {
        usort($safeDishes, fn($a, $b) => (float)($b['protein_g'] ?? 0) <=> (float)($a['protein_g'] ?? 0));
    } elseif ($goal === 'Low-Carb') {
        usort($safeDishes, fn($a, $b) => (float)($a['carbs_g'] ?? 999) <=> (float)($b['carbs_g'] ?? 999));
    } elseif ($goal === 'Calorie-Conscious') {
        usort($safeDishes, fn($a, $b) => (int)($a['calories'] ?? 9999) <=> (int)($b['calories'] ?? 9999));
    }

    return [
        'profile'      => $profile,
        'consent'      => $consent,
        'past_favs'    => $pastFavs,
        'recommended'  => array_slice($safeDishes, 0, 3),
        'is_returning' => !empty($pastFavs),
    ];
}

function bvd_generate_peak_forecast(PDO $pdo): array
{
    // 1. Day-of-Week Performance & Forecast
    $dowRows = $pdo->query("
        SELECT
            DAYNAME(created_at) AS day_name,
            DAYOFWEEK(created_at) AS dow_num,
            COUNT(*) AS actual_orders,
            COALESCE(SUM(total_amount), 0) AS actual_sales
        FROM orders
        WHERE order_status <> 'Cancelled'
        GROUP BY day_name, dow_num
        ORDER BY actual_orders DESC
    ")->fetchAll();

    // 2. Hourly Demand Distribution (10:00 AM - 9:00 PM Operating Hours)
    $rawHourRows = $pdo->query("
        SELECT
            HOUR(created_at) AS hr,
            COUNT(*) AS actual_orders,
            COALESCE(SUM(total_amount), 0) AS actual_sales
        FROM orders
        WHERE order_status <> 'Cancelled'
        GROUP BY hr
        ORDER BY actual_orders DESC, hr ASC
    ")->fetchAll();

    $hourMap = [];
    foreach ($rawHourRows as $hrRow) {
        $hourMap[(int)$hrRow['hr']] = [
            'actual_orders' => (int)$hrRow['actual_orders'],
            'actual_sales'  => (float)$hrRow['actual_sales'],
        ];
    }

    $operatingHours = [];
    for ($h = 10; $h <= 21; $h++) {
        $operatingHours[] = [
            'hr'            => $h,
            'label'         => date('g A', mktime($h, 0)),
            'actual_orders' => $hourMap[$h]['actual_orders'] ?? 0,
            'actual_sales'  => $hourMap[$h]['actual_sales'] ?? 0.0,
        ];
    }

    // 3. Top Dishes for Ingredient Prep Analytics
    $topItems = $pdo->query("
        SELECT
            m.item_name,
            COALESCE(SUM(oi.quantity), 0) AS total_sold,
            COALESCE(SUM(oi.line_total), 0) AS item_revenue
        FROM order_items oi
        JOIN orders o ON o.order_id = oi.order_id
        JOIN menu_items m ON m.item_id = oi.item_id
        WHERE o.order_status <> 'Cancelled'
        GROUP BY m.item_id, m.item_name
        ORDER BY total_sold DESC
        LIMIT 6
    ")->fetchAll();

    // 4. Table Zone Reservation Analytics (Standard, Family, VIP)
    $zoneAnalytics = $pdo->query("
        SELECT
            t.zone_type,
            COUNT(r.reservation_id) AS total_bookings,
            COALESCE(SUM(r.guest_count), 0) AS total_guests
        FROM tables t
        LEFT JOIN reservations r ON r.table_id = t.table_id AND r.status <> 'Cancelled'
        GROUP BY t.zone_type
        ORDER BY total_bookings DESC
    ")->fetchAll();

    $totalHistoricalOrders = (int)array_sum(array_column($dowRows, 'actual_orders'));
    $totalHistoricalSales  = (float)array_sum(array_column($dowRows, 'actual_sales'));
    $avgOrderValue         = $totalHistoricalOrders > 0 ? ($totalHistoricalSales / $totalHistoricalOrders) : 0.0;

    return [
        'has_sufficient_data' => ($totalHistoricalOrders >= 5),
        'total_orders'        => $totalHistoricalOrders,
        'total_sales'         => $totalHistoricalSales,
        'avg_order_value'     => $avgOrderValue,
        'by_day'              => $dowRows,
        'by_hour'             => $rawHourRows,
        'operating_hours'     => $operatingHours,
        'top_items'           => $topItems,
        'zone_analytics'      => $zoneAnalytics,
    ];
}