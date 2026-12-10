<?php
// File: includes/functions.php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function clean_text(?string $value): string
{
    return trim(strip_tags((string)$value));
}

function format_peso(float $amount): string
{
    return '₱' . number_format($amount, 2);
}

function csrf_token(): string
{
    if (empty($_SESSION['bvd_csrf'])) {
        $_SESSION['bvd_csrf'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['bvd_csrf'];
}

function verify_csrf_token(?string $token): bool
{
    if (empty($_SESSION['bvd_csrf']) || empty($token)) {
        return false;
    }
    return hash_equals((string)$_SESSION['bvd_csrf'], (string)$token);
}

function set_flash(string $type, string $message): void
{
    if (!isset($_SESSION['bvd_flashes']) || !is_array($_SESSION['bvd_flashes'])) {
        $_SESSION['bvd_flashes'] = [];
    }
    $_SESSION['bvd_flashes'][] = ['type' => $type, 'message' => $message];
}

function render_flash_messages(): void
{
    if (empty($_SESSION['bvd_flashes']) || !is_array($_SESSION['bvd_flashes'])) {
        return;
    }
    foreach ($_SESSION['bvd_flashes'] as $f) {
        $type = in_array($f['type'] ?? '', ['success', 'error', 'warning', 'info'], true) ? $f['type'] : 'info';
        echo '<div class="bvd-flash bvd-flash-' . e($type) . '">' . e((string)($f['message'] ?? '')) . '</div>';
    }
    $_SESSION['bvd_flashes'] = [];
}

function validate_full_name(string $name): bool
{
    return (bool)preg_match('/^[A-Za-zÀ-ÖØ-öø-ÿ\s.\'-]{2,120}$/u', trim($name));
}

function validate_ph_phone(string $phone): bool
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    return (bool)preg_match('/^(09\d{9}|639\d{9})$/', $digits);
}

function validate_strict_email(string $email): array
{
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return [false, 'Please enter a valid email address.'];
    }
    $allowedDomains = ['gmail.com', 'yahoo.com', 'bellavista.ph'];
    $domain = substr(strrchr($email, '@') ?: '', 1);
    if (!in_array($domain, $allowedDomains, true)) {
        return [false, 'Registration supports @gmail.com, @yahoo.com, and @bellavista.ph addresses.'];
    }
    return [true, ''];
}

function get_settings_map(PDO $pdo): array
{
    $defaults = [
        'restaurant_name'       => 'Bella Vista Dining',
        'tagline'               => 'Lutong-Pinoy Comfort, Fresh from the Farm.',
        'hero_headline'         => 'Good Food. Great Company. Beautiful Views.',
        'address'               => 'Beside SM City Sto. Tomas, San Roque, Santo Tomas, Batangas',
        'phone'                 => '+63 917 555 0198',
        'email'                 => 'reservations@bellavista.ph',
        'operating_days'        => 'Tuesday – Sunday (Closed Mondays)',
        'operating_hours'       => '10:00 AM – 10:00 PM',
        'grace_period_minutes'  => '15',
        'downpayment_rate'      => '0.50',
        'gateway_webhook_secret'=> 'bvd_local_webhook_secret_change_in_prod',
    ];
    try {
        $rows = $pdo->query("SELECT setting_key, setting_value FROM system_settings")->fetchAll();
        foreach ($rows as $r) {
            $defaults[(string)$r['setting_key']] = (string)$r['setting_value'];
        }
    } catch (Throwable $e) {
        // Fallback to defaults if table not yet seeded
    }
    return $defaults;
}

function get_time_slots(): array
{
    return [
        '10:00 AM – 12:00 PM',
        '12:00 PM – 2:00 PM',
        '2:00 PM – 4:00 PM',
        '4:00 PM – 6:00 PM',
        '6:00 PM – 8:00 PM',
        '8:00 PM – 10:00 PM',
    ];
}

function validate_reservation_schedule(string $dateStr, string $timeSlot, int $guests): array
{
    $dt = DateTime::createFromFormat('Y-m-d', $dateStr);
    if (!$dt || $dt->format('Y-m-d') !== $dateStr) {
        return [false, 'Please select a valid reservation date.'];
    }
    $today = new DateTime('today');
    if ($dt < $today) {
        return [false, 'Reservation date cannot be in the past.'];
    }
    // Monday is strictly closed (day of week 1 = Monday)
    if ((int)$dt->format('N') === 1) {
        return [false, 'Bella Vista Dining is closed every Monday. Reservations are open Tuesday through Sunday.'];
    }
    if (!in_array($timeSlot, get_time_slots(), true)) {
        return [false, 'Please select a valid two-hour dining time slot between 10:00 AM and 10:00 PM.'];
    }
    if ($guests < 2 || $guests > 20) {
        return [false, 'Guest count must be between 2 and 20 guests.'];
    }
    return [true, ''];
}

function calculate_table_pricing(array $table, int $guests): array
{
    $zone = (string)($table['zone_type'] ?? 'standard');
    $minCap = (int)($table['min_capacity'] ?? 2);
    $maxCap = (int)($table['max_capacity'] ?? 4);
    $stdCap = (int)($table['standard_capacity'] ?? $maxCap);
    $baseFee = (float)($table['reservation_fee'] ?? 0.0);
    $minOrder = (float)($table['min_order_amount'] ?? 0.0);
    $extraRate = (float)($table['extra_guest_fee'] ?? 300.0);

    if ($guests < $minCap || $guests > $maxCap) {
        return [false, "{$table['table_code']} accommodates {$minCap}–{$maxCap} guests.", 0.0, 0.0, 0];
    }

    $extraGuests = 0;
    $extraCharge = 0.0;
    if ($zone === 'vip' && $guests > $stdCap) {
        $extraGuests = $guests - $stdCap;
        $extraCharge = round($extraGuests * $extraRate, 2);
    }

    $totalReservationFee = round($baseFee + $extraCharge, 2);
    return [true, '', $totalReservationFee, $minOrder, $extraGuests];
}

function sync_user_cart_summary(PDO $pdo, ?int $userId): array
{
    $items = [];
    $subtotal = 0.0;
    $totalQty = 0;

    if (!$userId) {
        return ['items' => [], 'subtotal' => 0.0, 'total_qty' => 0, 'reservation_id' => null];
    }

    $cartStmt = $pdo->prepare("SELECT cart_id, reservation_id FROM carts WHERE user_id = :u LIMIT 1");
    $cartStmt->execute([':u' => $userId]);
    $cartRow = $cartStmt->fetch();
    if (!$cartRow) {
        return ['items' => [], 'subtotal' => 0.0, 'total_qty' => 0, 'reservation_id' => null];
    }

    $stmt = $pdo->prepare("
        SELECT ci.cart_item_id, ci.item_id, ci.quantity, ci.special_instructions,
               m.item_name, m.price, m.image_path, m.is_available, m.calories, m.carbs_g, m.protein_g, m.fat_g
        FROM cart_items ci
        JOIN menu_items m ON ci.item_id = m.item_id
        WHERE ci.cart_id = :cid
        ORDER BY ci.cart_item_id ASC
    ");
    $stmt->execute([':cid' => (int)$cartRow['cart_id']]);
    foreach ($stmt->fetchAll() as $row) {
        $q = (int)$row['quantity'];
        $p = (float)$row['price'];
        $line = round($q * $p, 2);
        $subtotal = round($subtotal + $line, 2);
        $totalQty += $q;
        $row['line_total'] = $line;
        $items[] = $row;
    }

    return [
        'items'          => $items,
        'subtotal'       => $subtotal,
        'total_qty'      => $totalQty,
        'reservation_id' => $cartRow['reservation_id'] ? (int)$cartRow['reservation_id'] : null,
    ];
}

function resolve_media_url(?string $path, string $fallback = 'https://placehold.co/600x400/e0dcd3/2d4a3e?text=No+Image'): string
{
    $raw = trim((string)$path);
    if ($raw !== '') {
        if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
            return $raw;
        }
        $rel = ltrim($raw, '/');
        if (is_file(__DIR__ . '/../' . $rel)) {
            return '/bella-vista-dining/' . $rel;
        }
    }
    return $fallback;
}

/**
 * Returns the user's active reservation that is (or will be) linked to their cart.
 * An "active" reservation = status IN ('Pending','Confirmed') AND reservation_date >= today.
 *
 * Side effects (all safe / idempotent):
 *  - Ensures a cart row exists for the user (creates one if missing).
 *  - If the cart's currently linked reservation is stale (expired / cancelled / completed),
 *    the link is cleared so the cart becomes unlinked.
 *  - If the cart is unlinked but the user has a valid active reservation, the most
 *    recent one is auto-linked (this also fixes the case where reservations.php's
 *    UPDATE was a no-op because the cart row didn't exist yet for brand-new users).
 *
 * @return array|null  reservation row with fields: reservation_id, reference_code,
 *                     reservation_date, time_slot, status, reservation_fee
 */
function bvd_get_cart_linked_active_reservation(PDO $pdo, int $userId): ?array
{
    if ($userId <= 0) {
        return null;
    }

    // 1) Ensure cart row exists
    $stmt = $pdo->prepare("SELECT cart_id, reservation_id FROM carts WHERE user_id = :uid ORDER BY cart_id ASC LIMIT 1");
    $stmt->execute([':uid' => $userId]);
    $cart = $stmt->fetch();

    if (!$cart) {
        $pdo->prepare("INSERT INTO carts (user_id) VALUES (:uid)")->execute([':uid' => $userId]);
        $cartId = (int)$pdo->lastInsertId();
        $linkedResId = null;
    } else {
        $cartId = (int)$cart['cart_id'];
        $linkedResId = $cart['reservation_id'] ? (int)$cart['reservation_id'] : null;
    }

    // 2) Verify the currently linked reservation is still active
    if ($linkedResId) {
        $rStmt = $pdo->prepare("
            SELECT reservation_id, reference_code, reservation_date, time_slot, status, reservation_fee
            FROM reservations
            WHERE reservation_id = :rid
              AND user_id = :uid
              AND status IN ('Pending', 'Confirmed')
              AND reservation_date >= CURDATE()
            LIMIT 1
        ");
        $rStmt->execute([':rid' => $linkedResId, ':uid' => $userId]);
        $row = $rStmt->fetch();
        if ($row) {
            return $row;
        }
        // Stale link — clear it
        $pdo->prepare("UPDATE carts SET reservation_id = NULL WHERE cart_id = :cid AND reservation_id = :rid")
            ->execute([':cid' => $cartId, ':rid' => $linkedResId]);
    }

    // 3) Auto-link the user's most recent active reservation, if any
    $autoStmt = $pdo->prepare("
        SELECT reservation_id, reference_code, reservation_date, time_slot, status, reservation_fee
        FROM reservations
        WHERE user_id = :uid
          AND status IN ('Pending', 'Confirmed')
          AND reservation_date >= CURDATE()
        ORDER BY reservation_date ASC, reservation_id ASC
        LIMIT 1
    ");
    $autoStmt->execute([':uid' => $userId]);
    $activeRes = $autoStmt->fetch();

    if ($activeRes) {
        $pdo->prepare("UPDATE carts SET reservation_id = :rid WHERE cart_id = :cid")
            ->execute([':rid' => (int)$activeRes['reservation_id'], ':cid' => $cartId]);
        return $activeRes;
    }

    return null;
}

if (!function_exists('bvd_generate_refund_reference')) {
    function bvd_generate_refund_reference(): string
    {
        return 'RFD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }
}

if (!function_exists('bvd_create_refund_request')) {
    function bvd_create_refund_request(
        PDO $pdo,
        string $targetType,
        int $targetId,
        int $userId,
        float $requestedAmount,
        string $reason,
        string $refundMethod = 'Original Payment Method'
    ): array {
        $reason = trim($reason);
        if ($reason === '') {
            return ['ok' => false, 'message' => 'Please provide a reason for your refund request.'];
        }

        if ($targetType === 'order') {
            $stmt = $pdo->prepare("
                SELECT order_id, user_id, paid_amount, payment_status, order_status, refund_status
                FROM orders
                WHERE order_id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $targetId]);
            $row = $stmt->fetch();

            if (!$row || (int)($row['user_id'] ?? 0) !== $userId) {
                return ['ok' => false, 'message' => 'Order not found.'];
            }

            $paid = (float)($row['paid_amount'] ?? 0);
            if ($paid <= 0 || !in_array((string)$row['payment_status'], ['Partially Paid', 'Paid'], true)) {
                return ['ok' => false, 'message' => 'This order has no verified payment eligible for a refund.'];
            }

            if (in_array((string)$row['refund_status'], ['Requested', 'Approved', 'Processing', 'Refunded'], true)) {
                return ['ok' => false, 'message' => 'An active or processed refund request already exists for this order.'];
            }

            $dup = $pdo->prepare("SELECT refund_id FROM refunds WHERE target_type = 'order' AND order_id = :id AND status IN ('Pending','Approved','Processing','Refunded') LIMIT 1");
            $dup->execute([':id' => $targetId]);
            if ($dup->fetch()) {
                return ['ok' => false, 'message' => 'A refund request already exists for this order.'];
            }

            $amount = ($requestedAmount > 0 && $requestedAmount <= $paid) ? $requestedAmount : $paid;
            $refCode = bvd_generate_refund_reference();

            $pdo->beginTransaction();
            try {
                $ins = $pdo->prepare("
                    INSERT INTO refunds (
                        refund_reference, target_type, order_id, reservation_id, user_id,
                        original_paid_amount, refund_amount, refund_method, reason, status
                    ) VALUES (
                        :ref, 'order', :oid, NULL, :uid,
                        :paid, :amt, :method, :reason, 'Pending'
                    )
                ");
                $ins->execute([
                    ':ref'    => $refCode,
                    ':oid'    => $targetId,
                    ':uid'    => $userId,
                    ':paid'   => $paid,
                    ':amt'    => $amount,
                    ':method' => $refundMethod,
                    ':reason' => $reason,
                ]);

                $upd = $pdo->prepare("
                    UPDATE orders
                    SET refund_status = 'Requested', refund_amount = :amt
                    WHERE order_id = :oid
                ");
                $upd->execute([':amt' => $amount, ':oid' => $targetId]);

                $pdo->commit();
                return ['ok' => true, 'message' => "Refund request ({$refCode}) submitted for your order."];
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                return ['ok' => false, 'message' => 'Failed to save refund request.'];
            }
        }

        if ($targetType === 'reservation') {
            $stmt = $pdo->prepare("
                SELECT r.reservation_id, r.user_id, r.status, r.refund_status,
                       COALESCE(SUM(CASE WHEN rp.payment_status = 'Paid' THEN rp.amount ELSE 0 END), 0) AS paid_fee
                FROM reservations r
                LEFT JOIN reservation_payments rp ON rp.reservation_id = r.reservation_id
                WHERE r.reservation_id = :id
                GROUP BY r.reservation_id
                LIMIT 1
            ");
            $stmt->execute([':id' => $targetId]);
            $row = $stmt->fetch();

            if (!$row || (int)($row['user_id'] ?? 0) !== $userId) {
                return ['ok' => false, 'message' => 'Reservation not found.'];
            }

            $paidFee = (float)($row['paid_fee'] ?? 0);
            if ($paidFee <= 0) {
                return ['ok' => false, 'message' => 'This reservation has no paid reservation fee eligible for a refund.'];
            }

            if (in_array((string)$row['refund_status'], ['Requested', 'Approved', 'Processing', 'Refunded'], true)) {
                return ['ok' => false, 'message' => 'An active or processed refund request already exists for this reservation.'];
            }

            $amount = ($requestedAmount > 0 && $requestedAmount <= $paidFee) ? $requestedAmount : $paidFee;
            $refCode = bvd_generate_refund_reference();

            $pdo->beginTransaction();
            try {
                $ins = $pdo->prepare("
                    INSERT INTO refunds (
                        refund_reference, target_type, order_id, reservation_id, user_id,
                        original_paid_amount, refund_amount, refund_method, reason, status
                    ) VALUES (
                        :ref, 'reservation', NULL, :rid, :uid,
                        :paid, :amt, :method, :reason, 'Pending'
                    )
                ");
                $ins->execute([
                    ':ref'    => $refCode,
                    ':rid'    => $targetId,
                    ':uid'    => $userId,
                    ':paid'   => $paidFee,
                    ':amt'    => $amount,
                    ':method' => $refundMethod,
                    ':reason' => $reason,
                ]);

                $upd = $pdo->prepare("
                    UPDATE reservations
                    SET refund_status = 'Requested', refund_amount = :amt
                    WHERE reservation_id = :rid
                ");
                $upd->execute([':amt' => $amount, ':rid' => $targetId]);

                $pdo->commit();
                return ['ok' => true, 'message' => "Refund request ({$refCode}) submitted for your reservation."];
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                return ['ok' => false, 'message' => 'Failed to save refund request.'];
            }
        }

        return ['ok' => false, 'message' => 'Invalid refund target.'];
    }
}

if (!function_exists('bvd_process_refund_status')) {
    function bvd_process_refund_status(
        PDO $pdo,
        int $refundId,
        string $newStatus,
        int $adminUserId,
        string $adminNotes = ''
    ): array {
        $allowed = ['Approved', 'Processing', 'Refunded', 'Rejected'];
        if (!in_array($newStatus, $allowed, true)) {
            return ['ok' => false, 'message' => 'Invalid refund status.'];
        }

        $stmt = $pdo->prepare("SELECT * FROM refunds WHERE refund_id = :id LIMIT 1");
        $stmt->execute([':id' => $refundId]);
        $ref = $stmt->fetch();

        if (!$ref) {
            return ['ok' => false, 'message' => 'Refund record not found.'];
        }

        $targetType = (string)$ref['target_type'];
        $orderId    = !empty($ref['order_id']) ? (int)$ref['order_id'] : null;
        $resId      = !empty($ref['reservation_id']) ? (int)$ref['reservation_id'] : null;
        $refAmt     = (float)$ref['refund_amount'];
        $nowSql     = date('Y-m-d H:i:s');

        $pdo->beginTransaction();
        try {
            $processedAt = ($newStatus === 'Refunded') ? $nowSql : $ref['processed_at'];

            $updRefund = $pdo->prepare("
                UPDATE refunds
                SET status = :st,
                    admin_notes = :notes,
                    processed_by = :admin_id,
                    processed_at = :proc_at
                WHERE refund_id = :id
            ");
            $updRefund->execute([
                ':st'       => $newStatus,
                ':notes'    => $adminNotes !== '' ? $adminNotes : $ref['admin_notes'],
                ':admin_id' => $adminUserId,
                ':proc_at'  => $processedAt,
                ':id'       => $refundId,
            ]);

            if ($targetType === 'order' && $orderId) {
                if ($newStatus === 'Refunded') {
                    $pdo->prepare("
                        UPDATE orders
                        SET refund_status = 'Refunded',
                            refund_amount = :amt,
                            refunded_at = :ref_at,
                            paid_amount = GREATEST(0, paid_amount - :amt_sub),
                            remaining_balance = GREATEST(0, total_amount - GREATEST(0, paid_amount - :amt_sub2))
                        WHERE order_id = :oid
                    ")->execute([
                        ':amt'      => $refAmt,
                        ':ref_at'   => $nowSql,
                        ':amt_sub'  => $refAmt,
                        ':amt_sub2' => $refAmt,
                        ':oid'      => $orderId,
                    ]);
                } else {
                    $pdo->prepare("
                        UPDATE orders
                        SET refund_status = :st, refund_amount = :amt
                        WHERE order_id = :oid
                    ")->execute([
                        ':st'  => $newStatus,
                        ':amt' => $refAmt,
                        ':oid' => $orderId,
                    ]);
                }
            }

            if ($targetType === 'reservation' && $resId) {
                if ($newStatus === 'Refunded') {
                    $pdo->prepare("
                        UPDATE reservations
                        SET refund_status = 'Refunded',
                            refund_amount = :amt,
                            refunded_at = :ref_at
                        WHERE reservation_id = :rid
                    ")->execute([
                        ':amt'    => $refAmt,
                        ':ref_at' => $nowSql,
                        ':rid'    => $resId,
                    ]);

                    $pdo->prepare("
                        UPDATE reservation_payments
                        SET payment_status = 'Refunded'
                        WHERE reservation_id = :rid AND payment_status = 'Paid'
                    ")->execute([':rid' => $resId]);
                } else {
                    $pdo->prepare("
                        UPDATE reservations
                        SET refund_status = :st, refund_amount = :amt
                        WHERE reservation_id = :rid
                    ")->execute([
                        ':st'  => $newStatus,
                        ':amt' => $refAmt,
                        ':rid' => $resId,
                    ]);
                }
            }

            $pdo->commit();
            return ['ok' => true, 'message' => "Refund {$ref['refund_reference']} updated to {$newStatus}."];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            return ['ok' => false, 'message' => 'Failed to update refund status.'];
        }
    }
}
