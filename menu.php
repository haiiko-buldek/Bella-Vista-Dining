<?php
// File: menu.php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/smart_features.php';

$desiredCategoryOrder = [
    'Main Courses / Specialties',
    'Appetizers',
    'Soups',
    'Desserts',
    'Drinks',
];

$hiddenSidebarCategoryKeys = [
    'appetizers & soups',
    'appetizers and soups',
    'appetizers/soups',
    'desserts & drinks',
    'desserts and drinks',
    'desserts/drinks',
];

$normalizeCatKey = static function (string $name): string {
    $s = strtolower(trim($name));
    $s = preg_replace('/\s*\/\s*/', '/', $s) ?? $s;
    $s = preg_replace('/\s*&\s*/', ' & ', $s) ?? $s;
    $s = preg_replace('/\s+/', ' ', $s) ?? $s;
    if (
        $s === 'main corses/specialties' ||
        $s === 'main course/specialties' ||
        $s === 'main courses/specialties' ||
        $s === 'main course / specialties'
    ) {
        $s = 'main courses/specialties';
    }
    return $s;
};

// Handle AJAX Favorite Toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax_action'] ?? '') === 'toggle_favorite') {
    header('Content-Type: application/json; charset=UTF-8');
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        echo json_encode(['ok' => false, 'message' => 'Invalid security token.']);
        exit;
    }
    if (!is_logged_in()) {
        echo json_encode(['ok' => false, 'redirect' => 'login.php']);
        exit;
    }
    $uid = (int)$_SESSION['user_id'];
    $iid = (int)($_POST['item_id'] ?? 0);
    if ($iid <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid dish.']);
        exit;
    }

    $chk = $pdo->prepare("SELECT favorite_id FROM customer_favorites WHERE user_id = :u AND item_id = :i LIMIT 1");
    $chk->execute([':u' => $uid, ':i' => $iid]);
    if ($chk->fetch()) {
        $pdo->prepare("DELETE FROM customer_favorites WHERE user_id = :u AND item_id = :i")->execute([':u' => $uid, ':i' => $iid]);
        echo json_encode(['ok' => true, 'is_favorite' => false]);
    } else {
        $pdo->prepare("INSERT INTO customer_favorites (user_id, item_id) VALUES (:u, :i)")->execute([':u' => $uid, ':i' => $iid]);
        echo json_encode(['ok' => true, 'is_favorite' => true]);
    }
    exit;
}

require_once __DIR__ . '/includes/header.php';

$rawCategories = $pdo->query("SELECT * FROM categories ORDER BY sort_order ASC, category_id ASC")->fetchAll();
$rawDishes     = $pdo->query("
    SELECT m.*, c.category_name, c.slug
    FROM menu_items m
    JOIN categories c ON m.category_id = c.category_id
    ORDER BY m.is_available DESC, c.sort_order ASC, m.item_id ASC
")->fetchAll();

// Deduplicate dishes by normalized item_name while keeping all valid dishes from Admin Menu Management
$seenDishNames = [];
$dishes = [];
$dishesById = [];
foreach ($rawDishes as $row) {
    $normName = strtolower(preg_replace('/\s+/', ' ', trim((string)($row['item_name'] ?? ''))));
    if ($normName === '' || isset($seenDishNames[$normName])) {
        continue;
    }
    $seenDishNames[$normName] = true;
    $dishes[] = $row;
    $dishesById[(int)$row['item_id']] = $row;
}

// Build sidebar categories from actual categories in DB (excluding combined Appetizers & Soups / Desserts & Drinks)
$sidebarCategories = [];
$usedCatKeys = [];

foreach ($desiredCategoryOrder as $idx => $label) {
    $normKey = $normalizeCatKey($label);
    if (in_array($normKey, $hiddenSidebarCategoryKeys, true)) {
        continue;
    }
    foreach ($rawCategories as $catRow) {
        $rowKey = $normalizeCatKey((string)($catRow['category_name'] ?? ''));
        if ($rowKey === $normKey && !isset($usedCatKeys[$rowKey])) {
            $usedCatKeys[$rowKey] = true;
            $displayLabel = ($rowKey === 'main courses/specialties') ? 'Main Courses / Specialties' : (string)$catRow['category_name'];
            $sidebarCategories[] = [
                'filter_key'  => $rowKey,
                'label'       => $displayLabel,
                'category_id' => (int)($catRow['category_id'] ?? 0),
                'rank'        => $idx,
            ];
        }
    }
}

foreach ($rawCategories as $catRow) {
    $rowKey = $normalizeCatKey((string)($catRow['category_name'] ?? ''));
    if ($rowKey !== '' && !in_array($rowKey, $hiddenSidebarCategoryKeys, true) && !isset($usedCatKeys[$rowKey])) {
        $usedCatKeys[$rowKey] = true;
        $sidebarCategories[] = [
            'filter_key'  => $rowKey,
            'label'       => (string)$catRow['category_name'],
            'category_id' => (int)($catRow['category_id'] ?? 0),
            'rank'        => count($sidebarCategories) + 10,
        ];
    }
}

$favIds = [];
if (is_logged_in()) {
    $fStmt = $pdo->prepare("SELECT item_id FROM customer_favorites WHERE user_id = :u");
    $fStmt->execute([':u' => (int)$_SESSION['user_id']]);
    foreach ($fStmt->fetchAll() as $fr) {
        $favIds[(int)$fr['item_id']] = true;
    }
}

// >>> ORDERING GUARD <<<
$activeLinkedRes = is_logged_in()
    ? bvd_get_cart_linked_active_reservation($pdo, (int)$_SESSION['user_id'])
    : null;
$canOrder = ($activeLinkedRes !== null);

// >>> PAST-ORDER BASED SUGGESTIONS <<<
$pastOrderCounts = [];
$pastCategoryCounts = [];
$suggestedDishes = [];
$hasPastOrderSuggestions = false;

if (is_logged_in()) {
    $uid = (int)$_SESSION['user_id'];

    $histStmt = $pdo->prepare("
        SELECT oi.item_id, SUM(oi.quantity) AS total_qty, m.category_id
        FROM order_items oi
        JOIN orders o ON oi.order_id = o.order_id
        JOIN menu_items m ON oi.item_id = m.item_id
        WHERE o.user_id = :uid AND LOWER(TRIM(COALESCE(o.order_status, ''))) <> 'cancelled'
        GROUP BY oi.item_id, m.category_id
        ORDER BY total_qty DESC
    ");
    $histStmt->execute([':uid' => $uid]);
    foreach ($histStmt->fetchAll() as $hRow) {
        $hItemId = (int)$hRow['item_id'];
        $hQty    = (int)$hRow['total_qty'];
        $hCatId  = (int)($hRow['category_id'] ?? 0);
        $pastOrderCounts[$hItemId] = $hQty;
        if ($hCatId > 0) {
            $pastCategoryCounts[$hCatId] = ($pastCategoryCounts[$hCatId] ?? 0) + $hQty;
        }
    }

    if (!empty($pastOrderCounts)) {
        arsort($pastCategoryCounts);
        $favCatIds = array_keys($pastCategoryCounts);
        $pickedIds = [];

        foreach (array_keys($pastOrderCounts) as $prevId) {
            if (isset($dishesById[$prevId]) && (int)($dishesById[$prevId]['is_available'] ?? 1) === 1) {
                $dRow = $dishesById[$prevId];
                $dRow['_suggest_reason'] = 'From past orders (' . (int)$pastOrderCounts[$prevId] . 'x)';
                $suggestedDishes[] = $dRow;
                $pickedIds[$prevId] = true;
                $hasPastOrderSuggestions = true;
                if (count($suggestedDishes) >= 3) {
                    break;
                }
            }
        }

        if (count($suggestedDishes) < 3) {
            foreach ($dishes as $dRow) {
                $did = (int)$dRow['item_id'];
                if (isset($pickedIds[$did]) || (int)($dRow['is_available'] ?? 1) !== 1) {
                    continue;
                }
                $dCatId = (int)($dRow['category_id'] ?? 0);
                if (in_array($dCatId, $favCatIds, true)) {
                    $dRow['_suggest_reason'] = 'From your past order category';
                    $suggestedDishes[] = $dRow;
                    $pickedIds[$did] = true;
                    $hasPastOrderSuggestions = true;
                    if (count($suggestedDishes) >= 3) {
                        break;
                    }
                }
            }
        }
    }
}

if (empty($suggestedDishes)) {
    foreach ($dishes as $dRow) {
        if ((int)($dRow['is_available'] ?? 1) === 1) {
            $dRow['_suggest_reason'] = ((int)($dRow['is_signature'] ?? 0) === 1) ? 'House Signature' : 'Popular Pick';
            $suggestedDishes[] = $dRow;
            if (count($suggestedDishes) >= 3) {
                break;
            }
        }
    }
}

// Cart data for Right Sidebar
$cartSummary = sync_user_cart_summary($pdo, is_logged_in() ? (int)$_SESSION['user_id'] : null);
$cartItems = $cartSummary['items'];
$foodSubtotal = (float)$cartSummary['subtotal'];
$linkedResId = $activeLinkedRes ? (int)$activeLinkedRes['reservation_id'] : null;
$resFee = $activeLinkedRes ? (float)$activeLinkedRes['reservation_fee'] : 0.0;
$totalAmount = $foodSubtotal + $resFee;

// Side Cart HTML renderer (preserved exact classes & data attributes for JS compatibility)
function render_inline_cart($cartItems) {
    if (empty($cartItems)) {
        return '<div class="text-center text-muted" style="padding:26px 12px; background:rgba(250, 247, 239, 0.85); border-radius:12px; border:1px dashed #D7CCB5; margin:14px 0; font-size:0.84rem;">Your cart is currently empty.</div>';
    }
    $html = '';
    foreach ($cartItems as $ci) {
        $name = htmlspecialchars((string)$ci['item_name'], ENT_QUOTES, 'UTF-8');
        $itemId = (int)$ci['item_id'];
        $qty = (int)$ci['quantity'];
        $line_total = '₱' . number_format((float)$ci['line_total'], 2);
        $imgSrc = resolve_media_url($ci['image_path'] ?? '');
        
        $html .= "
        <div class=\"inline-cart-item\">
            <img src=\"{$imgSrc}\" alt=\"{$name}\" class=\"inline-cart-img\">
            <div class=\"inline-cart-details\">
                <div class=\"inline-cart-name\">{$name}</div>
                <div class=\"inline-cart-price\">{$line_total}</div>
                <div class=\"inline-cart-qty\">
                    <button type=\"button\" class=\"inline-qty-btn\" data-item-id=\"{$itemId}\" data-action=\"decrease\">&minus;</button>
                    <span class=\"inline-qty-val\">{$qty}</span>
                    <button type=\"button\" class=\"inline-qty-btn\" data-item-id=\"{$itemId}\" data-action=\"increase\">+</button>
                </div>
            </div>
            <button type=\"button\" class=\"inline-cart-delete\" data-item-id=\"{$itemId}\" data-action=\"remove\" title=\"Remove dish\">
                <svg width=\"17\" height=\"17\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\"><polyline points=\"3 6 5 6 21 6\"></polyline><path d=\"M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2\"></path></svg>
            </button>
        </div>";
    }
    return $html;
}
?>

<style>
/* Upgraded 3-Column Layout & Transparent Nature Glass Theme */
.menu-page-bg {
    background: transparent !important;
    padding: 26px 0 54px;
    min-height: 82vh;
}
.menu-layout-wrapper {
    display: flex;
    align-items: flex-start;
    gap: 24px;
    max-width: 1380px;
    margin: 0 auto;
    padding: 0 22px;
}
.menu-sidebar {
    width: 256px;
    flex-shrink: 0;
    position: sticky;
    top: 24px;
}
.menu-center {
    flex: 1;
    min-width: 0;
}
.menu-cart-panel {
    width: 350px;
    flex-shrink: 0;
    position: sticky;
    top: 24px;
    background: rgba(255, 255, 255, 0.58) !important;
    backdrop-filter: blur(12px) !important;
    -webkit-backdrop-filter: blur(12px) !important;
    border-radius: 18px;
    box-shadow: 0 10px 28px rgba(24, 42, 27, 0.08);
    border: 1px solid rgba(182, 152, 92, 0.42) !important;
    overflow: hidden;
}
@media (max-width: 1120px) {
    .menu-layout-wrapper { flex-wrap: wrap; }
    .menu-cart-panel { width: 100%; position: static; }
}
@media (max-width: 780px) {
    .menu-sidebar { width: 100%; position: static; }
}

/* Left Sidebar Card */
.menu-sidebar-box {
    background: rgba(255, 255, 255, 0.58) !important;
    backdrop-filter: blur(12px) !important;
    -webkit-backdrop-filter: blur(12px) !important;
    border: 1px solid rgba(182, 152, 92, 0.42) !important;
    border-radius: 18px;
    padding: 20px 18px;
    box-shadow: 0 10px 28px rgba(24, 42, 27, 0.08);
}
.menu-sidebar-box h3 {
    font-family: 'Cormorant Garamond', serif;
    font-size: 1.5rem;
    font-weight: 800;
    color: #000000 !important;
    margin: 0 0 14px;
    padding-bottom: 10px;
    border-bottom: 1px solid rgba(182, 152, 92, 0.35);
}
.menu-sidebar .bvd-pill-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.menu-sidebar .bvd-pill {
    width: 100%;
    text-align: left;
    justify-content: flex-start;
    padding: 10px 15px;
    border-radius: 999px;
    border: 1px solid rgba(59, 77, 43, 0.22);
    background: rgba(255, 255, 255, 0.78);
    color: #000000 !important;
    font-size: 0.84rem;
    font-weight: 700;
    transition: all 0.2s ease;
}
.menu-sidebar .bvd-pill:hover {
    background: #EFE9D8;
    border-color: #B6985C;
    transform: translateX(2px);
}
.menu-sidebar .bvd-pill.is-active {
    background: linear-gradient(135deg, #1E3F2B 0%, #2C553B 100%);
    color: #FFFFFF !important;
    border-color: #1E3F2B;
    box-shadow: 0 6px 14px rgba(30, 63, 43, 0.22);
}

/* High-Contrast Promo Card */
.menu-promo-card {
    margin-top: 22px;
    background: linear-gradient(150deg, rgba(23, 51, 34, 0.94) 0%, rgba(36, 72, 50, 0.94) 100%);
    border: 1px solid #C5A467;
    color: #FFFFFF !important;
    padding: 20px 16px;
    border-radius: 14px;
    text-align: center;
    box-shadow: 0 8px 20px rgba(23, 51, 34, 0.18);
}
.menu-promo-eyebrow {
    display: block;
    font-size: 0.65rem;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: #DFC083 !important;
    margin-bottom: 5px;
}
.menu-promo-card h4 {
    margin: 0 0 14px;
    font-family: 'Cormorant Garamond', serif;
    font-size: 1.38rem;
    line-height: 1.22;
    color: #FFFFFF !important;
}

/* Ordering Gate Banner */
.bvd-order-gate {
    margin-bottom: 18px;
    padding: 15px 20px;
    border-radius: 14px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    font-size: 0.88rem;
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    box-shadow: 0 6px 18px rgba(24, 42, 27, 0.06);
}
.bvd-order-gate.is-locked,
.bvd-order-gate.is-guest {
    background: linear-gradient(135deg, rgba(253, 246, 220, 0.82) 0%, rgba(248, 236, 195, 0.82) 100%);
    border: 1px solid #C5A467;
    border-left: 4px solid #B8934A;
    color: #000000 !important;
}
.bvd-order-gate.is-ready {
    background: linear-gradient(135deg, rgba(232, 243, 236, 0.82) 0%, rgba(223, 236, 228, 0.82) 100%);
    border: 1px solid #4A8565;
    border-left: 4px solid #2E6F4E;
    color: #000000 !important;
}
.bvd-order-gate .gate-text { flex: 1; min-width: 220px; color: #000000 !important; }
.bvd-order-gate .gate-text strong { display: block; font-size: 0.96rem; margin-bottom: 2px; color: #000000 !important; }

/* Past-Order Suggestions Box */
.bvd-history-card {
    background: rgba(255, 255, 255, 0.62) !important;
    backdrop-filter: blur(12px) !important;
    -webkit-backdrop-filter: blur(12px) !important;
    border: 1px solid rgba(182, 152, 92, 0.42) !important;
    border-left: 4px solid #1E3F2B !important;
    border-radius: 16px;
    padding: 16px 20px;
    margin-bottom: 18px;
    box-shadow: 0 6px 20px rgba(24, 42, 27, 0.06);
}
.bvd-rec-chips {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 10px;
    margin-top: 12px;
}
.bvd-rec-chip {
    background: rgba(255, 255, 255, 0.84);
    border: 1px solid #E5DEC9;
    border-radius: 12px;
    padding: 10px 12px;
    font-size: 0.82rem;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 8px;
}

/* Search & Nutrition Filter Card */
.menu-filter-card {
    background: rgba(255, 255, 255, 0.58) !important;
    backdrop-filter: blur(12px) !important;
    -webkit-backdrop-filter: blur(12px) !important;
    border: 1px solid rgba(182, 152, 92, 0.42) !important;
    border-radius: 16px;
    padding: 14px 16px;
    margin-bottom: 22px;
    box-shadow: 0 6px 20px rgba(24, 42, 27, 0.06);
}
.menu-filter-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 10px;
}
.menu-search-box { position: relative; margin-bottom: 0; }
.menu-search-box svg {
    position: absolute; left: 14px; top: 50%; transform: translateY(-50%);
    color: #183222; pointer-events: none;
}
.menu-search-box input {
    width: 100%; padding: 10px 14px 10px 40px; border-radius: 12px;
    border: 1px solid #D9D2C2; background: rgba(255, 255, 255, 0.88); font-size: 0.88rem; color: #000000 !important; font-weight: 600;
}
.menu-search-box input:focus { outline: none; background: #FFFFFF; border-color: #2A543B; }
.menu-filter-card .bvd-pill-group { display: flex; flex-wrap: wrap; gap: 8px; }
.menu-filter-card .bvd-pill {
    padding: 7px 15px; border-radius: 999px; border: 1px solid #DDD5C4;
    background: rgba(255, 255, 255, 0.78); color: #000000 !important; font-size: 0.8rem; font-weight: 700;
}
.menu-filter-card .bvd-pill:hover { border-color: #B6985C; background: #F2ECE0; }
.menu-filter-card .bvd-pill.is-active { background: #1E3F2B; color: #FFFFFF !important; border-color: #1E3F2B; }

/* Upgraded Dish Cards */
.menu-center .bvd-grid-2 { gap: 20px; }
.menu-center .bvd-menu-card {
    background: rgba(255, 255, 255, 0.62) !important;
    backdrop-filter: blur(12px) !important;
    -webkit-backdrop-filter: blur(12px) !important;
    border: 1px solid rgba(182, 152, 92, 0.42) !important;
    border-radius: 18px;
    overflow: hidden;
    box-shadow: 0 10px 26px rgba(24, 42, 27, 0.08);
    transition: transform 0.22s ease, box-shadow 0.22s ease, border-color 0.22s ease;
}
.menu-center .bvd-menu-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 16px 32px rgba(24, 42, 27, 0.13);
    border-color: #C5A467 !important;
}
.menu-center .bvd-photo-frame { height: 196px; background: #EAE4D7; overflow: hidden; }
.menu-center .bvd-photo-frame img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.35s ease; }
.menu-center .bvd-menu-card:hover .bvd-photo-frame img { transform: scale(1.04); }
.menu-center .bvd-photo-body { padding: 16px 18px 12px; }
.menu-center .bvd-badge {
    font-size: 0.7rem; font-weight: 800; color: #000000 !important; background: rgba(255, 255, 255, 0.85);
    border: 1px solid rgba(43, 82, 57, 0.25); padding: 3px 10px; border-radius: 999px;
}
.menu-center .bvd-menu-price { font-size: 1.06rem; font-weight: 800; color: #000000 !important; }
.menu-center .bvd-nutrition-strip {
    display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px;
    background: rgba(255, 255, 255, 0.78); border: 1px solid #E8E0CE; border-radius: 11px;
    padding: 8px 6px; margin-top: 12px; text-align: center; font-size: 0.72rem; color: #000000 !important; font-weight: 600;
}
.menu-center .bvd-nutrition-strip strong { display: block; font-size: 0.82rem; color: #000000 !important; font-weight: 800; }

/* Inline Cart Styles */
.inline-cart-header {
    padding: 18px 20px; border-bottom: 1px solid rgba(182, 152, 92, 0.26);
    display: flex; justify-content: space-between; align-items: center;
}
.inline-cart-header h3 {
    margin: 0; font-family: 'Cormorant Garamond', serif; font-size: 1.48rem; color: #000000 !important; font-weight: 800;
    display: flex; align-items: center; gap: 8px;
}
.inline-cart-items { max-height: 390px; overflow-y: auto; padding: 0 20px; }
.inline-cart-item { display: flex; gap: 12px; padding: 14px 0; border-bottom: 1px solid #EFEAE0; position: relative; }
.inline-cart-img { width: 58px; height: 58px; border-radius: 10px; object-fit: cover; border: 1px solid #E5DEC9; }
.inline-cart-details { flex: 1; padding-right: 22px; }
.inline-cart-name { font-weight: 700; font-size: 0.9rem; margin-bottom: 3px; color: #000000 !important; }
.inline-cart-price { font-weight: 800; font-size: 0.86rem; color: #000000 !important; margin-bottom: 7px; }
.inline-cart-qty {
    display: flex; align-items: center; border: 1px solid #DDD4C0; border-radius: 8px;
    width: fit-content; background: rgba(255, 255, 255, 0.88); overflow: hidden;
}
.inline-qty-btn {
    border: none; background: none; width: 25px; height: 24px; cursor: pointer;
    font-size: 0.95rem; font-weight: 700; color: #000000 !important; display: flex; align-items: center; justify-content: center;
}
.inline-qty-btn:hover { background: #E7DFCA; }
.inline-qty-val {
    width: 28px; text-align: center; font-size: 0.82rem; font-weight: 700; color: #000000 !important;
    border-left: 1px solid #DDD4C0; border-right: 1px solid #DDD4C0; line-height: 24px;
}
.inline-cart-delete {
    position: absolute; right: 0; top: 14px; background: none; border: none; cursor: pointer;
    color: #555; padding: 4px; border-radius: 6px;
}
.inline-cart-delete:hover { color: #B44848; background: #FBECEC; }

.inline-cart-footer { padding: 18px 20px 20px; background: rgba(255, 255, 255, 0.72); border-top: 1px solid #E8DFCA; }
.inline-cart-totals { margin-bottom: 15px; font-size: 0.88rem; color: #000000 !important; font-weight: 600; }
.inline-cart-total-row { display: flex; justify-content: space-between; margin-bottom: 7px; }
.inline-cart-total-row span:last-child { font-weight: 700; color: #000000 !important; }
.inline-cart-total-row.grand-total {
    font-size: 1.16rem; font-weight: 800; color: #000000 !important;
    margin-top: 10px; padding-top: 10px; border-top: 1.5px dashed #D7CCB5;
}
.inline-cart-total-row.grand-total span:last-child { color: #000000 !important; }
</style>

<div class="menu-page-bg">
    <div class="menu-layout-wrapper">
        <!-- LEFT SIDEBAR (Categories) -->
        <aside class="menu-sidebar">
            <div class="menu-sidebar-box">
                <h3>Categories</h3>
                <div class="bvd-pill-group">
                    <button type="button" class="bvd-pill is-active" data-category-filter="all">All Dishes</button>
                    <?php foreach ($sidebarCategories as $cat): ?>
                        <button type="button" class="bvd-pill" data-category-filter="<?= e($cat['filter_key']) ?>">
                            <?= e($cat['label']) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
                
                <div class="menu-promo-card">
                    <span class="menu-promo-eyebrow">Bella Vista Experience</span>
                    <h4>Good Food.<br>Great Company.</h4>
                    <a href="reservations.php" class="btn btn-gold btn-sm" style="width:100%; border-radius:999px; font-weight:700;">Reserve a Table &rarr;</a>
                </div>
            </div>
        </aside>

        <!-- CENTER CONTENT (Past-Order Suggestions, Search & Menu Grid) -->
        <main class="menu-center">
            <?php render_flash_messages(); ?>

            <?php if (!is_logged_in()): ?>
                <div class="bvd-order-gate is-guest">
                    <div class="gate-text">
                        <strong>Sign in to start ordering.</strong>
                        You can browse the full menu, but you need to sign in and reserve a table before adding dishes to your cart.
                    </div>
                    <a href="login.php" class="btn btn-primary btn-sm">Sign In</a>
                </div>
            <?php elseif (!$canOrder): ?>
                <div class="bvd-order-gate is-locked">
                    <div class="gate-text">
                        <strong>Reserve a table first to start ordering.</strong>
                        Your table reservation ensures we can seat you when your food is ready. You can still browse the full menu.
                    </div>
                    <a href="reservations.php" class="btn btn-primary btn-sm">Reserve a Table</a>
                </div>
            <?php else: ?>
                <div class="bvd-order-gate is-ready">
                    <div class="gate-text">
                        <strong>You're all set to order.</strong>
                        Reservation <strong><?= e((string)$activeLinkedRes['reference_code']) ?></strong>
                        &mdash; <?= e((string)$activeLinkedRes['reservation_date']) ?> (<?= e((string)$activeLinkedRes['time_slot']) ?>)
                        is linked to your cart.
                    </div>
                    <a href="cart.php" class="btn btn-outline-green btn-sm" style="background:#FFFFFF;">View Cart</a>
                </div>
            <?php endif; ?>

            <!-- PAST-ORDER BASED SUGGESTIONS -->
            <div class="bvd-history-card">
                <div>
                    <span style="font-size:0.7rem; font-weight:800; letter-spacing:1.3px; text-transform:uppercase; color:#2B1D03 !important;">
                        <?= $hasPastOrderSuggestions ? 'Based On Your Past Orders' : 'Suggested Dishes' ?>
                    </span>
                    <h3 style="margin:2px 0 0; font-family:'Cormorant Garamond', serif; font-size:1.45rem; color:#000000 !important;">
                        <?= $hasPastOrderSuggestions ? 'Recommended From Your Order History' : 'Suggested Dishes For Your Order' ?>
                    </h3>
                </div>

                <div class="bvd-rec-chips">
                    <?php foreach ($suggestedDishes as $sug): ?>
                        <?php
                        $sugId = (int)$sug['item_id'];
                        $sugAvail = (int)($sug['is_available'] ?? 1) === 1;
                        ?>
                        <div class="bvd-rec-chip">
                            <div>
                                <strong style="color:#000000 !important; display:block;"><?= e((string)$sug['item_name']) ?></strong>
                                <span style="color:#000000 !important; font-size:0.75rem;">
                                    <?= format_peso((float)$sug['price']) ?> &bull; <?= e((string)($sug['_suggest_reason'] ?? 'Suggested')) ?>
                                </span>
                            </div>
                            <?php if ($sugAvail && is_logged_in() && $canOrder): ?>
                                <form method="POST" action="cart.php" data-ajax-add-cart="1" style="margin:0;">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="cart_action" value="add">
                                    <input type="hidden" name="item_id" value="<?= $sugId ?>">
                                    <input type="hidden" name="quantity" value="1">
                                    <button type="submit" class="btn btn-primary btn-sm" style="width:100%; padding:5px 10px; font-size:0.75rem;">+ Add Suggestion</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="menu-filter-card">
                <div class="menu-search-box">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    <input type="text" id="bvdMenuSearch" placeholder="Search for dishes, ingredients, or specialties...">
                </div>
                <div class="menu-filter-top">
                    <div class="bvd-pill-group" role="group">
                        <button type="button" class="bvd-pill is-active" data-nutrition-filter="all">All Nutrition</button>
                        <button type="button" class="bvd-pill" data-nutrition-filter="high-protein">High Protein</button>
                        <button type="button" class="bvd-pill" data-nutrition-filter="low-carbs">Low Carbs</button>
                        <button type="button" class="bvd-pill" data-nutrition-filter="low-calories">Low Calories</button>
                    </div>
                    <button type="button" id="openCompareModalBtn" class="btn btn-outline-green btn-sm" style="background:#fff;">Compare Nutrition</button>
                </div>
            </div>

            <div class="bvd-grid-2" id="bvdMenuGrid">
                <?php foreach ($dishes as $d): ?>
                    <?php
                    $iid = (int)$d['item_id'];
                    $isAvail = (int)($d['is_available'] ?? 1) === 1;
                    $searchText = trim((string)$d['item_name'] . ' ' . (string)$d['description']);
                    $isVerifiedNut = ((int)($d['is_nutrition_verified'] ?? 1) === 1);
                    $dishCatKey = $normalizeCatKey((string)($d['category_name'] ?? ''));
                    $dishDisplayCat = ($dishCatKey === 'main courses/specialties') ? 'Main Courses / Specialties' : (string)$d['category_name'];
                    ?>
                    <article
                        class="bvd-menu-card"
                        data-menu-item="1"
                        data-category="<?= e($dishCatKey) ?>"
                        data-search="<?= e(strtolower($searchText)) ?>"
                        data-calories="<?= (int)$d['calories'] ?>"
                        data-carbs="<?= (float)$d['carbs_g'] ?>"
                        data-protein="<?= (float)$d['protein_g'] ?>"
                        data-fat="<?= (float)$d['fat_g'] ?>"
                    >
                        <div>
                            <div class="bvd-photo-frame">
                                <img src="<?= e(resolve_media_url($d['image_path'] ?? '')) ?>" alt="<?= e($d['item_name']) ?>">
                            </div>
                            <div class="bvd-photo-body">
                                <div class="bvd-menu-top-row">
                                    <div>
                                        <span class="bvd-badge"><?= e($dishDisplayCat) ?></span>
                                        <h3 style="margin:7px 0 0; font-size:1.38rem; color:#000000 !important;"><?= e($d['item_name']) ?></h3>
                                    </div>
                                    <span class="bvd-menu-price"><?= format_peso((float)$d['price']) ?></span>
                                </div>
                                <p style="margin-top:8px; font-size:0.84rem; color:#000000 !important; line-height:1.5;"><?= e($d['description']) ?></p>
                                <div class="bvd-nutrition-strip">
                                    <div><strong><?= (int)$d['calories'] ?></strong> kcal</div>
                                    <div><strong><?= number_format((float)$d['carbs_g'], 1) ?>g</strong> Carbs</div>
                                    <div><strong><?= number_format((float)$d['protein_g'], 1) ?>g</strong> Protein</div>
                                    <div><strong><?= number_format((float)$d['fat_g'], 1) ?>g</strong> Fat</div>
                                </div>
                                <div style="font-size:0.68rem; color:#000000 !important; text-align:right; margin-top:4px;">
                                    Nutrition: <?= $isVerifiedNut ? 'Verified Kitchen Data' : 'Estimated Value' ?>
                                </div>
                            </div>
                        </div>

                        <div style="padding:4px 18px 18px; display:flex; gap:8px; align-items:center;">
                            <?php if (!$isAvail): ?>
                                <button type="button" class="btn btn-outline-green btn-sm" style="flex:1; opacity:0.65;" disabled>Unavailable</button>
                            <?php elseif (!is_logged_in()): ?>
                                <a href="login.php" class="btn btn-primary btn-sm" style="flex:1; text-align:center;">Sign in to Order</a>
                            <?php elseif (!$canOrder): ?>
                                <button type="button" class="btn btn-outline-green btn-sm" style="flex:1;" disabled title="Reserve a table first to start ordering">Reserve a Table First</button>
                            <?php else: ?>
                                <form method="POST" action="cart.php" data-ajax-add-cart="1" style="flex:1; display:flex; gap:8px; margin:0;">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="cart_action" value="add">
                                    <input type="hidden" name="item_id" value="<?= $iid ?>">
                                    <input type="number" name="quantity" value="1" min="1" max="20" style="width:54px; padding:5px 7px; border-radius:8px; text-align:center;" aria-label="Quantity">
                                    <button type="submit" class="btn btn-primary btn-sm" style="flex:1; border-radius:9px;">Add to Cart</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <div id="bvdEmptyFilterMsg" style="display:none; text-align:center; padding:32px 18px; background:rgba(255,255,255,0.75); border-radius:16px; border:1px solid rgba(182,152,92,0.42); margin-top:16px; font-weight:700; color:#000000;">
                No dishes match the selected category or filter.
            </div>
        </main>

        <!-- RIGHT SIDEBAR (Sticky Cart) -->
        <aside class="menu-cart-panel">
            <div class="inline-cart-header">
                <h3>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
                    Your Cart (<span id="inlineCartCount"><?= $cartSummary['total_qty'] ?></span>)
                </h3>
            </div>
            
            <div id="inlineCartItems" class="inline-cart-items">
                <?= render_inline_cart($cartItems) ?>
            </div>
            
            <div class="inline-cart-footer">
                <div class="inline-cart-totals">
                    <div class="inline-cart-total-row">
                        <span>Subtotal</span>
                        <span id="inlineSubtotal"><?= format_peso($foodSubtotal) ?></span>
                    </div>
                    <div class="inline-cart-total-row">
                        <span>Reservation Fee</span>
                        <span id="inlineResFee"><?= format_peso($resFee) ?></span>
                    </div>
                    <div class="inline-cart-total-row grand-total">
                        <span>Total</span>
                        <span id="inlineTotal"><?= format_peso($totalAmount) ?></span>
                    </div>
                </div>
                
                <a href="cart.php" class="btn btn-outline-green" style="width:100%; margin-bottom:8px; background:#FFFFFF;">View Receipt Preview</a>
                <a href="checkout.php" class="btn btn-primary" style="width:100%;">Proceed to Checkout &rarr;</a>
            </div>
        </aside>
    </div>
</div>

<!-- NUTRITIONAL COMPARISON MODAL -->
<div id="nutritionCompareModal" style="display:none; position:fixed; inset:0; background:rgba(16,30,22,0.65); z-index:9999; align-items:center; justify-content:center; padding:16px;">
    <div style="background:#fff; border:1.5px solid #C5A467; border-radius:18px; max-width:560px; width:100%; padding:24px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
            <h3 style="margin:0; font-family:'Cormorant Garamond', serif; font-size:1.65rem;">Compare Dish Nutrition</h3>
            <button type="button" id="closeCompareModalBtn" style="background:none; border:none; font-size:1.4rem; cursor:pointer;">&times;</button>
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:16px;">
            <select id="cmpDishA" style="padding:8px; border-radius:8px; border:1px solid #D5CEC0;">
                <?php foreach ($dishes as $idx => $d): ?>
                    <option value="<?= $idx ?>" <?= $idx === 0 ? 'selected' : '' ?>><?= e($d['item_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="cmpDishB" style="padding:8px; border-radius:8px; border:1px solid #D5CEC0;">
                <?php foreach ($dishes as $idx => $d): ?>
                    <option value="<?= $idx ?>" <?= $idx === 1 ? 'selected' : '' ?>><?= e($d['item_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <table style="width:100%; border-collapse:collapse; font-size:0.88rem; text-align:center;">
            <thead>
                <tr style="background:#F4EFE4;">
                    <th style="padding:9px; text-align:left;">Nutrient</th>
                    <th style="padding:9px;" id="cmpNameA">Dish A</th>
                    <th style="padding:9px;" id="cmpNameB">Dish B</th>
                </tr>
            </thead>
            <tbody id="cmpTableBody"></tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    let activeCategory = 'all';
    let activeNutrition = 'all';
    const searchInput = document.getElementById('bvdMenuSearch');
    const menuCards = Array.from(document.querySelectorAll('[data-menu-item="1"]'));
    const emptyMsg = document.getElementById('bvdEmptyFilterMsg');

    function applyMenuFilters() {
        const q = (searchInput ? searchInput.value : '').trim().toLowerCase();
        let visibleCount = 0;

        menuCards.forEach(card => {
            const cat = (card.getAttribute('data-category') || '').toLowerCase();
            const search = (card.getAttribute('data-search') || '').toLowerCase();
            const cal = parseFloat(card.getAttribute('data-calories') || '0');
            const carbs = parseFloat(card.getAttribute('data-carbs') || '0');
            const protein = parseFloat(card.getAttribute('data-protein') || '0');

            const catMatch = (activeCategory === 'all' || cat === activeCategory);
            const searchMatch = (!q || search.includes(q));

            let nutMatch = true;
            if (activeNutrition === 'high-protein') nutMatch = protein >= 25;
            else if (activeNutrition === 'low-carbs') nutMatch = carbs <= 15;
            else if (activeNutrition === 'low-calories') nutMatch = cal <= 400;

            const show = catMatch && searchMatch && nutMatch;
            card.style.display = show ? '' : 'none';
            if (show) visibleCount++;
        });

        if (emptyMsg) {
            emptyMsg.style.display = visibleCount === 0 ? 'block' : 'none';
        }
    }

    document.querySelectorAll('[data-category-filter]').forEach(btn => {
        btn.addEventListener('click', function() {
            document.querySelectorAll('[data-category-filter]').forEach(b => b.classList.remove('is-active'));
            this.classList.add('is-active');
            activeCategory = (this.getAttribute('data-category-filter') || 'all').toLowerCase();
            applyMenuFilters();
        });
    });

    document.querySelectorAll('[data-nutrition-filter]').forEach(btn => {
        btn.addEventListener('click', function() {
            document.querySelectorAll('[data-nutrition-filter]').forEach(b => b.classList.remove('is-active'));
            this.classList.add('is-active');
            activeNutrition = (this.getAttribute('data-nutrition-filter') || 'all').toLowerCase();
            applyMenuFilters();
        });
    });

    searchInput?.addEventListener('input', applyMenuFilters);

    const dishesData = <?= json_encode(array_map(fn($x) => [
        'name' => $x['item_name'],
        'price' => '₱' . number_format((float)$x['price'], 2),
        'cal' => (int)$x['calories'] . ' kcal',
        'carbs' => number_format((float)$x['carbs_g'], 1) . ' g',
        'protein' => number_format((float)$x['protein_g'], 1) . ' g',
        'fat' => number_format((float)$x['fat_g'], 1) . ' g',
    ], $dishes)) ?>;

    const modal = document.getElementById('nutritionCompareModal');
    const selA  = document.getElementById('cmpDishA');
    const selB  = document.getElementById('cmpDishB');

    function renderComparison() {
        const a = dishesData[selA.value] || dishesData[0];
        const b = dishesData[selB.value] || dishesData[1] || dishesData[0];
        if (!a || !b) return;
        document.getElementById('cmpNameA').textContent = a.name;
        document.getElementById('cmpNameB').textContent = b.name;
        document.getElementById('cmpTableBody').innerHTML = `
            <tr><td style="padding:8px; text-align:left; border-bottom:1px solid #eee;"><strong>Price</strong></td><td style="border-bottom:1px solid #eee;">${a.price}</td><td style="border-bottom:1px solid #eee;">${b.price}</td></tr>
            <tr><td style="padding:8px; text-align:left; border-bottom:1px solid #eee;"><strong>Calories</strong></td><td style="border-bottom:1px solid #eee;">${a.cal}</td><td style="border-bottom:1px solid #eee;">${b.cal}</td></tr>
            <tr><td style="padding:8px; text-align:left; border-bottom:1px solid #eee;"><strong>Carbohydrates</strong></td><td style="border-bottom:1px solid #eee;">${a.carbs}</td><td style="border-bottom:1px solid #eee;">${b.carbs}</td></tr>
            <tr><td style="padding:8px; text-align:left; border-bottom:1px solid #eee;"><strong>Protein</strong></td><td style="border-bottom:1px solid #eee;">${a.protein}</td><td style="border-bottom:1px solid #eee;">${b.protein}</td></tr>
            <tr><td style="padding:8px; text-align:left;"><strong>Fat</strong></td><td>${a.fat}</td><td>${b.fat}</td></tr>
        `;
    }

    document.getElementById('openCompareModalBtn')?.addEventListener('click', () => {
        renderComparison();
        modal.style.display = 'flex';
    });
    document.getElementById('closeCompareModalBtn')?.addEventListener('click', () => modal.style.display = 'none');
    selA?.addEventListener('change', renderComparison);
    selB?.addEventListener('change', renderComparison);
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
