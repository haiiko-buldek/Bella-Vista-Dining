<?php
// File: cart.php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

// Helper to render Side Cart HTML via AJAX (Kailangan ito para mag-update yung nasa menu.php)
function bvd_render_side_cart_html($cartItems) {
    if (empty($cartItems)) {
        return '<div class="text-center text-muted" style="padding:20px 0;">Your cart is currently empty.</div>';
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
            <button type=\"button\" class=\"inline-cart-delete\" data-item-id=\"{$itemId}\" data-action=\"remove\">
                <svg width=\"18\" height=\"18\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\"><polyline points=\"3 6 5 6 21 6\"></polyline><path d=\"M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2\"></path></svg>
            </button>
        </div>";
    }
    return $html;
}

function bvd_get_or_create_cart_id(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare("SELECT cart_id FROM carts WHERE user_id = :uid LIMIT 1");
    $stmt->execute([':uid' => $userId]);
    $row = $stmt->fetch();
    if ($row) return (int)$row['cart_id'];
    
    $ins = $pdo->prepare("INSERT INTO carts (user_id) VALUES (:uid)");
    $ins->execute([':uid' => $userId]);
    return (int)$pdo->lastInsertId();
}

$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        if ($isAjax) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['ok' => false, 'message' => 'Invalid security token.']);
            exit;
        }
        set_flash('error', 'Invalid request token.');
        header('Location: /bella-vista-dining/cart.php');
        exit;
    }

    if (!is_logged_in()) {
        if ($isAjax) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['ok' => false, 'redirect' => '/bella-vista-dining/login.php']);
            exit;
        }
        $_SESSION['redirect_after_login'] = '/bella-vista-dining/cart.php';
        set_flash('warning', 'Please sign in to manage your shopping cart.');
        header('Location: /bella-vista-dining/login.php');
        exit;
    }

    $uid = (int)$_SESSION['user_id'];
    $cartId = bvd_get_or_create_cart_id($pdo, $uid);
    $action = (string)($_POST['cart_action'] ?? '');
    $itemId = (int)($_POST['item_id'] ?? 0);

    if ($action === 'add' && $itemId > 0) {
        // >>> ORDERING GUARD (server-side) <<<
        // Defense-in-depth: block adds even if the menu button is bypassed.
        // Requires an ACTIVE reservation (Pending/Confirmed, date >= today) that is LINKED to the cart.
        $guardRes = bvd_get_cart_linked_active_reservation($pdo, $uid);
        if (!$guardRes) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode([
                    'ok'       => false,
                    'message'  => 'Please reserve a table first before ordering.',
                    'redirect' => '/bella-vista-dining/reservations.php',
                ]);
                exit;
            }
            set_flash('warning', 'Please reserve a table first before ordering.');
            header('Location: /bella-vista-dining/reservations.php');
            exit;
        }

        $qty = max(1, min(30, (int)($_POST['quantity'] ?? 1)));
        $notes = clean_text($_POST['special_instructions'] ?? '');
        $itemStmt = $pdo->prepare("SELECT item_id, item_name, is_available FROM menu_items WHERE item_id = :id LIMIT 1");
        $itemStmt->execute([':id' => $itemId]);
        $dish = $itemStmt->fetch();

        if (!$dish || (int)$dish['is_available'] !== 1) {
            set_flash('error', 'Selected dish is currently unavailable.');
        } else {
            $existStmt = $pdo->prepare("SELECT cart_item_id, quantity FROM cart_items WHERE cart_id = :cid AND item_id = :iid LIMIT 1");
            $existStmt->execute([':cid' => $cartId, ':iid' => $itemId]);
            $exist = $existStmt->fetch();

            if ($exist) {
                $nextQty = min(30, (int)$exist['quantity'] + $qty);
                $upd = $pdo->prepare("UPDATE cart_items SET quantity = :q, special_instructions = COALESCE(NULLIF(:si, ''), special_instructions) WHERE cart_item_id = :ciid");
                $upd->execute([':q' => $nextQty, ':si' => $notes, ':ciid' => (int)$exist['cart_item_id']]);
            } else {
                $ins = $pdo->prepare("INSERT INTO cart_items (cart_id, item_id, quantity, special_instructions) VALUES (:cid, :iid, :q, :si)");
                $ins->execute([':cid' => $cartId, ':iid' => $itemId, ':q' => $qty, ':si' => $notes !== '' ? $notes : null]);
            }
            set_flash('success', "Added {$dish['item_name']} to your cart.");
        }
    } elseif ($action === 'update_qty' && $itemId > 0) {
        $qty = (int)($_POST['quantity'] ?? 1);
        $notes = clean_text($_POST['special_instructions'] ?? '');
        if ($qty <= 0) {
            $pdo->prepare("DELETE FROM cart_items WHERE cart_id = :cid AND item_id = :iid")->execute([':cid' => $cartId, ':iid' => $itemId]);
            set_flash('info', 'Item removed from cart.');
        } else {
            $pdo->prepare("UPDATE cart_items SET quantity = :q, special_instructions = :si WHERE cart_id = :cid AND item_id = :iid")
                ->execute([':q' => min(30, $qty), ':si' => $notes !== '' ? $notes : null, ':cid' => $cartId, ':iid' => $itemId]);
            set_flash('success', 'Cart item updated.');
        }
    } elseif ($action === 'remove' && $itemId > 0) {
        $pdo->prepare("DELETE FROM cart_items WHERE cart_id = :cid AND item_id = :iid")->execute([':cid' => $cartId, ':iid' => $itemId]);
        set_flash('info', 'Item removed from cart.');
    }

    if ($isAjax) {
        $_SESSION['bvd_flashes'] = []; // Clear flashes
        $summary = sync_user_cart_summary($pdo, $uid);

        // Use the helper (not the potentially stale $summary['reservation_id'])
        // to reflect the actual active, linked reservation fee.
        $activeRes = bvd_get_cart_linked_active_reservation($pdo, $uid);
        $resFee = $activeRes ? (float)$activeRes['reservation_fee'] : 0.0;

        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'ok'       => true,
            'total_qty'=> (int)$summary['total_qty'],
            'subtotal' => (float)$summary['subtotal'],
            'res_fee'  => $resFee,
            'total'    => round((float)$summary['subtotal'] + $resFee, 2),
            'cart_html'=> bvd_render_side_cart_html($summary['items'])
        ]);
        exit;
    }

    header('Location: /bella-vista-dining/cart.php');
    exit;
}

// Fallback kung hindi AJAX (standard page load)
if (!is_logged_in()) {
    $_SESSION['redirect_after_login'] = '/bella-vista-dining/cart.php';
    set_flash('warning', 'Please log in to view and manage your shopping cart.');
    header('Location: /bella-vista-dining/login.php');
    exit;
}

require_once __DIR__ . '/includes/header.php';

$uid = (int)$_SESSION['user_id'];
$summary = sync_user_cart_summary($pdo, $uid);
$cartItems = $summary['items'];
$foodSubtotal = (float)$summary['subtotal'];
$activeLinkedRes = bvd_get_cart_linked_active_reservation($pdo, $uid);
$linkedResId = $activeLinkedRes ? (int)$activeLinkedRes['reservation_id'] : null;

$resStmt = $pdo->prepare("
    SELECT r.reservation_id, r.reference_code, r.reservation_date, r.time_slot, r.reservation_fee, r.min_order_required, t.table_code
    FROM reservations r
    JOIN tables t ON r.table_id = t.table_id
    WHERE r.user_id = :uid AND r.status IN ('Pending', 'Confirmed')
    ORDER BY r.reservation_id DESC
");
$resStmt->execute([':uid' => $uid]);
$myActiveReservations = $resStmt->fetchAll();

$selectedRes = null;
foreach ($myActiveReservations as $mr) {
    if ((int)$mr['reservation_id'] === (int)$linkedResId) {
        $selectedRes = $mr;
        break;
    }
}
?>

<section class="bvd-section bvd-section-cream">
    <div class="container">
        <!-- Standard page content (pareho pa rin ito) -->
        <div class="bvd-section-header">
            <div>
                <span class="bvd-eyebrow">Food Order &amp; Reservation Link</span>
                <h2>Your Shopping Cart</h2>
                <p class="bvd-section-subtitle">Adjust item quantities, add special preparation instructions, or link your order to a table reservation.</p>
            </div>
            <a href="/bella-vista-dining/menu.php" class="btn btn-outline-green btn-sm">Add More Dishes</a>
        </div>

        <?php if (empty($cartItems)): ?>
            <div class="bvd-card" style="text-align:center; padding:36px;">
                <h3 style="margin:0 0 8px;">Your Cart Is Currently Empty</h3>
                <p style="margin:0 0 18px; color:var(--muted-text);">Browse our digital menu to add Filipino comfort dishes or continental specialties.</p>
                <a href="/bella-vista-dining/menu.php" class="btn btn-primary">Explore Digital Menu</a>
            </div>
        <?php else: ?>
            <div class="bvd-grid-2" style="align-items:start;">
                <div class="bvd-card">
                    <h3 style="margin-top:0;">Cart Items</h3>
                    <?php foreach ($cartItems as $ci): ?>
                        <div style="padding:14px 0; border-bottom:1px solid var(--border-soft);">
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:12px;">
                                <div style="display:flex; gap:12px; align-items:center;">
                                    <img src="<?= e(resolve_media_url($ci['image_path'] ?? '')) ?>" alt="<?= e((string)$ci['item_name']) ?>" style="width:50px; height:50px; border-radius:6px; object-fit:cover; border:1px solid var(--border-soft);">
                                    <div>
                                        <strong><?= e((string)$ci['item_name']) ?></strong>
                                        <div style="font-size:0.84rem; color:var(--muted-text);"><?= format_peso((float)$ci['price']) ?> each</div>
                                    </div>
                                </div>
                                <strong><?= format_peso((float)$ci['line_total']) ?></strong>
                            </div>

                            <form method="POST" action="/bella-vista-dining/cart.php" style="margin-top:10px; display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="item_id" value="<?= (int)$ci['item_id'] ?>">
                                <input type="number" name="quantity" value="<?= (int)$ci['quantity'] ?>" min="1" max="30" style="width:72px; padding:6px 8px;">
                                <input type="text" name="special_instructions" value="<?= e((string)($ci['special_instructions'] ?? '')) ?>" placeholder="Special instructions (e.g. less spicy)" style="flex:1; min-width:170px; padding:6px 10px;">
                                <button type="submit" name="cart_action" value="update_qty" class="btn btn-outline-green btn-sm">Update</button>
                                <button type="submit" name="cart_action" value="remove" class="btn btn-gold btn-sm">Remove</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="bvd-card">
                    <h3 style="margin-top:0;">Reservation Connection &amp; Summary</h3>

                    <form method="POST" action="/bella-vista-dining/cart.php" style="margin-bottom:18px;">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="cart_action" value="link_reservation">
                        <div class="form-group">
                            <label>Connect to Reservation (Optional for Standalone Order)</label>
                            <select name="reservation_id" onchange="this.form.submit()">
                                <option value="0">Standalone Food Order (No Reservation Linked)</option>
                                <?php foreach ($myActiveReservations as $ar): ?>
                                    <option value="<?= (int)$ar['reservation_id'] ?>" <?= (int)$linkedResId === (int)$ar['reservation_id'] ? 'selected' : '' ?>>
                                        <?= e((string)$ar['reference_code']) ?> — Table <?= e((string)$ar['table_code']) ?> (<?= e((string)$ar['reservation_date']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </form>

                    <?php $resFee = $selectedRes ? (float)$selectedRes['reservation_fee'] : 0.0; ?>
                    <div style="font-size:0.92rem; line-height:1.85; margin-bottom:18px;">
                        <div style="display:flex; justify-content:space-between;"><span>Food Subtotal</span><strong><?= format_peso($foodSubtotal) ?></strong></div>
                        <div style="display:flex; justify-content:space-between;"><span>Linked Reservation Fee</span><strong><?= format_peso($resFee) ?></strong></div>
                        <div style="display:flex; justify-content:space-between; border-top:1px solid var(--border-soft); padding-top:8px; margin-top:6px; font-size:1.08rem;">
                            <strong>Estimated Total</strong>
                            <strong><?= format_peso(round($foodSubtotal + $resFee, 2)) ?></strong>
                        </div>
                    </div>

                    <a href="/bella-vista-dining/checkout.php" class="btn btn-primary" style="width:100%;">Proceed to Checkout</a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>