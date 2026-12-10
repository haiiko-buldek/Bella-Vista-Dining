<?php
// File: includes/gcash_refund.php
declare(strict_types=1);

/**
 * Validates a 13-digit GCash reference number.
 */
function bvd_validate_gcash_reference(string $ref): array {
    $clean = trim($ref);
    if (!preg_match('/^[0-9]{13}$/', $clean)) {
        return [
            'ok'    => false,
            'error' => 'GCash reference number must be exactly 13 numeric digits.',
            'clean' => $clean,
        ];
    }

    return [
        'ok'    => true,
        'error' => '',
        'clean' => $clean,
    ];
}

/**
 * Ensures the 13-digit GCash reference number has not been used before.
 */
function bvd_is_gcash_reference_duplicate(PDO $pdo, string $gcashRef, ?int $excludeReservationId = null): bool {
    $clean = trim($gcashRef);
    if ($clean === '') {
        return false;
    }

    try {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        if (!empty($_SESSION['bvd_used_gcash_refs'][$clean])) {
            return true;
        }

        // Check reservations table if payment_reference column exists
        $sql = "SELECT 1 FROM reservations WHERE payment_reference = :ref";
        $params = [':ref' => $clean];
        if ($excludeReservationId !== null) {
            $sql .= " AND reservation_id <> :rid";
            $params[':rid'] = $excludeReservationId;
        }
        $sql .= " LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if ($stmt->fetchColumn() !== false) {
            return true;
        }
    } catch (Throwable $e) {
        // If payment_reference column is not present yet, session check still applies
    }

    return false;
}

/**
 * Marks a 13-digit GCash reference as used in session.
 */
function bvd_record_gcash_reference(string $gcashRef): void {
    $clean = trim($gcashRef);
    if ($clean === '') {
        return;
    }
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $_SESSION['bvd_used_gcash_refs'][$clean] = time();
}

/**
 * Checks if a reservation is a Standard table and the customer has food orders.
 */
function bvd_is_eligible_for_auto_refund(PDO $pdo, int $userId, int $reservationId): array {
    $stmt = $pdo->prepare("
        SELECT r.reservation_id, r.user_id, r.reference_code, r.status,
               t.table_name, t.table_code
        FROM reservations r
        JOIN tables t ON r.table_id = t.table_id
        WHERE r.reservation_id = :rid AND r.user_id = :uid
        LIMIT 1
    ");
    $stmt->execute([
        ':rid' => $reservationId,
        ':uid' => $userId,
    ]);
    $res = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$res) {
        return [
            'eligible' => false,
            'reason'   => 'Reservation not found for this account.',
            'data'     => null,
        ];
    }

    $label = strtolower((string)($res['table_name'] ?? '') . ' ' . (string)($res['table_code'] ?? ''));
    $isStandard = str_contains($label, 'standard') || preg_match('/\bs\d+\b/i', (string)($res['table_code'] ?? '')) === 1;

    if (!$isStandard) {
        return [
            'eligible' => false,
            'reason'   => 'Automatic GCash refund is only available for Standard table bookings (Family and VIP tables are excluded).',
            'data'     => $res,
        ];
    }

    $hasFoodOrder = false;
    try {
        $ordStmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = :uid");
        $ordStmt->execute([':uid' => $userId]);
        $hasFoodOrder = ((int)$ordStmt->fetchColumn()) > 0;
    } catch (Throwable $e) {
        $hasFoodOrder = false;
    }

    if (!$hasFoodOrder) {
        return [
            'eligible' => false,
            'reason'   => 'Automatic refund requires at least one food order on your account alongside a Standard table reservation.',
            'data'     => $res,
        ];
    }

    if (strtolower((string)($res['status'] ?? '')) === 'refunded') {
        return [
            'eligible' => false,
            'reason'   => 'This booking has already been refunded.',
            'data'     => $res,
        ];
    }

    return [
        'eligible' => true,
        'reason'   => 'Eligible for automatic GCash refund.',
        'data'     => $res,
    ];
}

/**
 * Processes automatic refund in DB for an eligible Standard table + food order booking.
 */
function bvd_process_automatic_gcash_refund(PDO $pdo, int $userId, int $reservationId): array {
    $check = bvd_is_eligible_for_auto_refund($pdo, $userId, $reservationId);
    if (!$check['eligible']) {
        return [
            'success' => false,
            'message' => $check['reason'],
        ];
    }

    $refundTxnId = 'GCR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

    $pdo->beginTransaction();
    try {
        $upd = $pdo->prepare("
            UPDATE reservations
            SET status = 'refunded'
            WHERE reservation_id = :rid AND user_id = :uid
        ");
        $upd->execute([
            ':rid' => $reservationId,
            ':uid' => $userId,
        ]);

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $_SESSION['bvd_refund_receipts'][$reservationId] = [
            'refund_id'  => $refundTxnId,
            'channel'    => 'GCash',
            'status'     => 'refunded',
            'created_at' => date('Y-m-d H:i:s'),
        ];

        $pdo->commit();
        return [
            'success'   => true,
            'refund_id' => $refundTxnId,
            'message'   => "Automatic GCash refund processed (Ref: {$refundTxnId}). Your Standard table reservation is now marked as refunded.",
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return [
            'success' => false,
            'message' => 'Unable to process automatic refund right now. Please try again.',
        ];
    }
}