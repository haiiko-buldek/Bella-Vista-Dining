<?php
if (ob_get_level() === 0) {
    ob_start();
}

function bvd_redirect(string $url): void
{
    if (!headers_sent()) {
        header('Location: ' . $url);
        exit;
    }

    $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    echo '<script>window.location.replace(' . json_encode($url) . ');</script>';
    echo '<noscript><meta http-equiv="refresh" content="0;url=' . $safeUrl . '"></noscript>';
    exit;
}

// File: reservations.php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (!is_logged_in()) {
    $_SESSION['redirect_after_login'] = '/bella-vista-dining/reservations.php';
    set_flash('warning', 'Please log in to make a table reservation.');
    bvd_redirect('/bella-vista-dining/login.php');
}

if (!isset($_SESSION['bvd_res_draft']) || !is_array($_SESSION['bvd_res_draft'])) {
    $_SESSION['bvd_res_draft'] = [
        'step'             => 1,
        'date'             => date('Y-m-d', strtotime('+1 day')),
        'time_slot'        => '12:00 PM – 2:00 PM',
        'guests'           => 4,
        'table_id'         => null,
        'customer_name'    => (string)($_SESSION['full_name'] ?? ''),
        'customer_email'   => (string)($_SESSION['email'] ?? ''),
        'customer_phone'   => (string)($_SESSION['phone'] ?? ''),
        'special_requests' => '',
        'last_ref'         => null,
    ];
}

$draft = &$_SESSION['bvd_res_draft'];

if (isset($_GET['step'])) {
    $reqStep = (int)$_GET['step'];
    if ($reqStep >= 1 && $reqStep <= 4) {
        $draft['step'] = $reqStep;
        if ($reqStep === 2 && isset($_GET['reset'])) {
            $draft['table_id'] = null;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? null)) {
    $resAction = (string)($_POST['res_action'] ?? '');

    if ($resAction === 'step1_details' || $resAction === 'update_schedule') {
        $date = trim((string)($_POST['reservation_date'] ?? ''));
        $slot = trim((string)($_POST['time_slot'] ?? ''));
        $pax  = (int)($_POST['guest_count'] ?? 2);

        [$ok, $msg] = validate_reservation_schedule($date, $slot, $pax);
        if (!$ok) {
            set_flash('error', $msg);
            $draft['step'] = 1;
        } else {
            $draft['date'] = $date;
            $draft['time_slot'] = $slot;
            $draft['guests'] = $pax;
            $draft['table_id'] = null;
            $draft['step'] = 2;
        }
        bvd_redirect('/bella-vista-dining/reservations.php?step=' . (int)$draft['step']);
    }

    if ($resAction === 'step2_select_table') {
        $tid = (int)($_POST['table_id'] ?? 0);
        $pax = (int)($draft['guests'] ?? 2);

        $tStmt = $pdo->prepare("SELECT * FROM tables WHERE table_id = :id LIMIT 1");
        $tStmt->execute([':id' => $tid]);
        $tbl = $tStmt->fetch();

        if (!$tbl) {
            set_flash('error', 'Please select an available table from the 2D floor plan.');
            $draft['step'] = 2;
            bvd_redirect('/bella-vista-dining/reservations.php?step=2');
        }

        [$capOk, $capMsg] = calculate_table_pricing($tbl, $pax);
        if (!$capOk) {
            set_flash('error', $capMsg);
            $draft['step'] = 2;
            bvd_redirect('/bella-vista-dining/reservations.php?step=2');
        }

        $conflictStmt = $pdo->prepare("SELECT reservation_id FROM reservations WHERE table_id = :tid AND reservation_date = :rdate AND time_slot = :tslot AND status IN ('Pending', 'Confirmed') LIMIT 1");
        $conflictStmt->execute([':tid' => $tid, ':rdate' => $draft['date'], ':tslot' => $draft['time_slot']]);
        if ($conflictStmt->fetch() || in_array($tbl['status'], ['Reserved', 'Occupied'], true)) {
            set_flash('error', "{$tbl['table_code']} is already reserved for this date and time.");
            $draft['step'] = 2;
            bvd_redirect('/bella-vista-dining/reservations.php?step=2');
        }

        $draft['table_id'] = $tid;
        $draft['step'] = 3;
        bvd_redirect('/bella-vista-dining/reservations.php?step=3');
    }

    if ($resAction === 'step3_confirm') {
        $cname = clean_text($draft['customer_name'] ?? '');
        $cmail = strtolower(trim((string)($draft['customer_email'] ?? '')));
        $cphon = trim((string)($draft['customer_phone'] ?? ''));

        $notes = clean_text($_POST['special_requests'] ?? '');
        $terms = !empty($_POST['terms_accepted']);

        [$mailOk, $mailErr] = validate_strict_email($cmail);
        [$schedOk, $schedErr] = validate_reservation_schedule((string)$draft['date'], (string)$draft['time_slot'], (int)$draft['guests']);

        $tid = (int)($draft['table_id'] ?? 0);
        $tStmt = $pdo->prepare("SELECT * FROM tables WHERE table_id = :id LIMIT 1");
        $tStmt->execute([':id' => $tid]);
        $tbl = $tStmt->fetch();

        if (!$schedOk || !$tbl) {
            set_flash('error', 'Schedule or table error. Please start over.');
            bvd_redirect('/bella-vista-dining/reservations.php?step=1');
        }
        [$capOk, $capMsg, $resFee, $minOrder, $extraPax] = calculate_table_pricing($tbl, (int)$draft['guests']);
        if (!$capOk) {
            set_flash('error', $capMsg);
            bvd_redirect('/bella-vista-dining/reservations.php?step=2');
        }

        if (!validate_full_name($cname) || !$mailOk || !validate_ph_phone($cphon)) {
            set_flash('error', 'Your account details are incomplete or invalid. Please update your profile.');
            bvd_redirect('/bella-vista-dining/reservations.php?step=3');
        }
        if (!$terms) {
            set_flash('error', 'You must accept the Terms.');
            bvd_redirect('/bella-vista-dining/reservations.php?step=3');
        }

        $uid = (int)$_SESSION['user_id'];
        $refCode = 'BVD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

        try {
            $pdo->beginTransaction();
            $lockStmt = $pdo->prepare("SELECT reservation_id FROM reservations WHERE table_id = :tid AND reservation_date = :rdate AND time_slot = :tslot AND status IN ('Pending', 'Confirmed') FOR UPDATE");
            $lockStmt->execute([':tid' => $tid, ':rdate' => $draft['date'], ':tslot' => $draft['time_slot']]);
            if ($lockStmt->fetch()) {
                $pdo->rollBack();
                set_flash('error', 'Table was just booked. Please choose another.');
                bvd_redirect('/bella-vista-dining/reservations.php?step=2');
            }

            $insRes = $pdo->prepare("INSERT INTO reservations (reference_code, user_id, table_id, customer_name, customer_email, customer_phone, reservation_date, time_slot, guest_count, extra_guests, reservation_fee, min_order_required, special_requests, terms_accepted, status) VALUES (:ref, :uid, :tid, :cn, :ce, :cp, :rdate, :tslot, :gc, :eg, :rf, :mo, :sr, 1, 'Pending')");
            $insRes->execute([
                ':ref'   => $refCode,
                ':uid'   => $uid,
                ':tid'   => $tid,
                ':cn'    => $cname,
                ':ce'    => $cmail,
                ':cp'    => preg_replace('/\D+/', '', $cphon),
                ':rdate' => $draft['date'],
                ':tslot' => $draft['time_slot'],
                ':gc'    => (int)$draft['guests'],
                ':eg'    => (int)$extraPax,
                ':rf'    => $resFee,
                ':mo'    => $minOrder,
                ':sr'    => $notes !== '' ? $notes : null
            ]);

            $newResId = (int)$pdo->lastInsertId();
            if ($resFee > 0) {
                $pdo->prepare("INSERT INTO reservation_payments (reservation_id, user_id, amount, payment_method, transaction_ref, payment_status) VALUES (:rid, :uid, :amt, 'Pending Checkout', :tref, 'Pending')")
                    ->execute([':rid' => $newResId, ':uid' => $uid, ':amt' => $resFee, ':tref' => 'RESPAY-' . $refCode]);
            }
            $pdo->prepare("UPDATE carts SET reservation_id = :rid WHERE user_id = :uid")->execute([':rid' => $newResId, ':uid' => $uid]);

            $pdo->commit();
            $draft['last_ref'] = $refCode;
            $draft['table_id'] = null;
            $draft['step'] = 4;
            set_flash('success', "Reservation confirmed. Ref: {$refCode}");
            bvd_redirect('/bella-vista-dining/reservations.php?step=4&ref=' . urlencode($refCode));
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('error', 'Unable to complete reservation.');
            bvd_redirect('/bella-vista-dining/reservations.php?step=3');
        }
    }
}

$activeStep = (int)($draft['step'] ?? 1);
$allTables = $pdo->query("SELECT * FROM tables ORDER BY table_id ASC")->fetchAll();

$bookedStmt = $pdo->prepare("SELECT table_id FROM reservations WHERE reservation_date = :rdate AND time_slot = :tslot AND status IN ('Pending', 'Confirmed')");
$bookedStmt->execute([':rdate' => (string)$draft['date'], ':tslot' => (string)$draft['time_slot']]);
$bookedTableIds = [];
foreach ($bookedStmt->fetchAll() as $bRow) {
    $bookedTableIds[(int)$bRow['table_id']] = true;
}

if (!empty($draft['table_id']) && isset($bookedTableIds[(int)$draft['table_id']])) {
    $draft['table_id'] = null;
}

$selectedTable = null;
foreach ($allTables as $t) {
    if ((int)$t['table_id'] === (int)($draft['table_id'] ?? 0)) {
        if (in_array((string)$t['status'], ['Reserved', 'Occupied'], true)) {
            $draft['table_id'] = null;
        } else {
            $selectedTable = $t;
        }
        break;
    }
}

if ($activeStep === 3 && !$selectedTable) {
    set_flash('warning', 'Select a table first.');
    bvd_redirect('/bella-vista-dining/reservations.php?step=2');
}

require_once __DIR__ . '/includes/header.php';

$cartData = sync_user_cart_summary($pdo, (int)$_SESSION['user_id']);
$foodSubtotal = (float)$cartData['subtotal'];
$cartItemCount = (int)($cartData['count'] ?? 0);

$confirmedRes = null;
$reqRef = trim((string)($_GET['ref'] ?? ($draft['last_ref'] ?? '')));
if ($reqRef !== '') {
    $cStmt = $pdo->prepare("SELECT r.*, t.table_code, t.table_name FROM reservations r JOIN tables t ON r.table_id = t.table_id WHERE r.reference_code = :ref AND r.user_id = :uid LIMIT 1");
    $cStmt->execute([':ref' => $reqRef, ':uid' => (int)$_SESSION['user_id']]);
    $confirmedRes = $cStmt->fetch();
}

$tablesByCode = [];
foreach ($allTables as $tblRow) {
    $tablesByCode[strtoupper(trim((string)$tblRow['table_code']))] = $tblRow;
}

function get_arch_node_attrs(?array $tObj, array $bookedTableIds, ?array $selectedTable, string $defaultFill, string $defaultStroke): array {
    if (!$tObj) {
        return [
            'id'      => 0,
            'zone'    => '',
            'name'    => '',
            'minCap'  => 0,
            'maxCap'  => 0,
            'stdCap'  => 0,
            'fee'     => 0,
            'minOrd'  => 0,
            'extra'   => 0,
            'desc'    => '',
            'status'  => 'Unavailable',
            'locked'  => true,
            'fill'    => '#D2D4D0',
            'stroke'  => '#7A7D78',
        ];
    }

    $tid = (int)$tObj['table_id'];
    $rawStatus = (string)$tObj['status'];
    $isBooked = isset($bookedTableIds[$tid]);
    $isSel = $selectedTable && (int)$selectedTable['table_id'] === $tid;

    if ($isBooked || $rawStatus === 'Reserved') {
        $status = 'Reserved';
        $locked = true;
        $fill = '#E6A8A2';
        $stroke = '#9C4B42';
    } elseif ($rawStatus === 'Occupied') {
        $status = 'Occupied';
        $locked = true;
        $fill = '#D5D7D3';
        $stroke = '#6B6E69';
    } else {
        $status = $isSel ? 'Selected' : 'Available';
        $locked = false;
        $fill = $isSel ? '#F4D57E' : $defaultFill;
        $stroke = $isSel ? '#B4692A' : $defaultStroke;
    }

    return [
        'id'      => $tid,
        'zone'    => strtolower((string)$tObj['zone_type']),
        'name'    => (string)$tObj['table_name'],
        'minCap'  => (int)$tObj['min_capacity'],
        'maxCap'  => (int)$tObj['max_capacity'],
        'stdCap'  => (int)$tObj['standard_capacity'],
        'fee'     => (float)$tObj['reservation_fee'],
        'minOrd'  => (float)$tObj['min_order_amount'],
        'extra'   => (float)$tObj['extra_guest_fee'],
        'desc'    => (string)($tObj['description'] ?? ''),
        'status'  => $status,
        'locked'  => $locked,
        'fill'    => $fill,
        'stroke'  => $stroke,
    ];
}
?>

<style>
    .res-wrapper { max-width: 1180px; margin: 0 auto; padding: 0 20px; }

    .bvd-steps-bar {
        display: flex; justify-content: space-between; gap: 8px; margin-bottom: 20px;
        background: var(--pure-white); padding: 6px; border-radius: 50px;
        border: 1px solid var(--border-soft); box-shadow: var(--shadow-card);
    }
    .bvd-step-item {
        flex: 1; text-align: center; padding: 9px 10px; border-radius: 40px;
        font-weight: 600; font-size: 0.82rem; color: var(--muted-text);
        text-decoration: none; transition: 0.25s;
    }
    .bvd-step-item.is-active { background: var(--forest-green); color: var(--pure-white); }
    .bvd-step-item.is-done { background: var(--soft-beige); color: var(--deep-green); }

    .res-grid { display: grid; grid-template-columns: 1.18fr 0.82fr; gap: 22px; align-items: stretch; }
    .res-grid-equal { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; align-items: stretch; }
    @media (max-width: 940px) {
        .res-grid, .res-grid-equal { grid-template-columns: 1fr; }
    }

    .res-card {
        background: var(--pure-white); border: 1px solid var(--border-soft); border-radius: var(--radius-lg);
        padding: 22px 24px; box-shadow: var(--shadow-card);
        display: flex; flex-direction: column; justify-content: space-between;
    }
    .res-card-head {
        display: flex; justify-content: space-between; align-items: center; gap: 10px;
        border-bottom: 1px solid var(--border-soft); padding-bottom: 10px; margin-bottom: 16px;
    }
    .res-card-head h3 {
        font-family: 'Cormorant Garamond', serif; font-size: 1.55rem; margin: 0; color: var(--deep-green);
    }
    .res-card h3.plain-head {
        font-family: 'Cormorant Garamond', serif; font-size: 1.5rem;
        margin: 0 0 12px; border-bottom: 1px solid var(--border-soft); padding-bottom: 8px;
    }
    .step-chip {
        font-size: 0.68rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em;
        background: var(--soft-beige); color: var(--forest-green); padding: 4px 10px; border-radius: 999px;
        border: 1px solid var(--border-gold);
    }

    .dining-guide-card {
        background: linear-gradient(155deg, var(--warm-cream) 0%, var(--soft-beige) 100%);
        border: 1px solid var(--border-gold);
        border-radius: var(--radius-lg);
        padding: 20px 22px;
        display: flex; flex-direction: column; justify-content: space-between;
    }
    .dg-header {
        display: flex; justify-content: space-between; align-items: center;
        border-bottom: 1px solid var(--border-gold); padding-bottom: 8px; margin-bottom: 12px;
    }
    .dg-header h3 { margin: 0; font-size: 1.5rem; color: var(--deep-green); }
    .dg-pill {
        background: var(--deep-green); color: var(--muted-gold);
        font-size: 0.68rem; font-weight: 700; letter-spacing: 0.08em;
        text-transform: uppercase; padding: 3px 10px; border-radius: 999px;
    }
    .guide-item {
        display: flex; align-items: flex-start; gap: 12px;
        background: rgba(255,255,255,0.78); border: 1px solid var(--border-gold);
        border-radius: 10px; padding: 10px 12px; margin-bottom: 10px;
    }
    .guide-icon {
        width: 34px; height: 34px; border-radius: 8px;
        background: var(--forest-green); color: var(--muted-gold);
        display: flex; align-items: center; justify-content: center;
        flex-shrink: 0;
    }
    .guide-text { flex: 1; }
    .guide-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 2px; }
    .guide-top h4 { margin: 0; font-size: 1.02rem; color: var(--deep-green); }
    .guide-fee-badge {
        font-size: 0.72rem; font-weight: 700; padding: 2px 8px;
        border-radius: 6px; background: var(--soft-beige); color: var(--forest-green);
    }
    .guide-text p { margin: 0; font-size: 0.79rem; color: var(--muted-text); }
    .dg-footer-note {
        margin-top: 6px; padding-top: 8px; border-top: 1px dashed var(--border-gold);
        display: flex; justify-content: space-between; font-size: 0.75rem; color: var(--deep-green); font-weight: 600;
    }
    .dg-footer-note span { display: inline-flex; align-items: center; gap: 6px; }

    .arch2d-main-wrap {
        background: #FBF9F4;
        border: 1px solid rgba(59, 77, 43, 0.22);
        border-radius: 16px;
        padding: 12px;
        box-shadow: var(--shadow-card);
    }
    .arch2d-svg {
        width: 100%;
        height: auto;
        display: block;
        border-radius: 10px;
        border: 1px solid rgba(59, 77, 43, 0.22);
        background: #F8F5EE;
        user-select: none;
    }
    .arch2d-node {
        cursor: pointer;
        transition: opacity 0.2s ease, transform 0.15s ease;
    }
    .arch2d-node:hover:not(.is-locked) .arch2d-top {
        filter: brightness(1.07);
        stroke-width: 2.5;
    }
    .arch2d-node.is-locked {
        cursor: not-allowed;
    }
    .arch2d-node.is-dimmed {
        opacity: 0.28;
    }

    .s3-summary-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 10px;
        margin-bottom: 14px;
    }
    @media (max-width: 520px) { .s3-summary-grid { grid-template-columns: 1fr; } }

    .s3-tile {
        display: flex;
        align-items: center;
        gap: 11px;
        background: var(--warm-cream);
        border: 1px solid var(--border-soft);
        border-radius: 11px;
        padding: 11px 13px;
    }
    .s3-tile.is-wide {
        grid-column: 1 / -1;
        justify-content: space-between;
    }
    .s3-tile-left {
        display: flex;
        align-items: center;
        gap: 11px;
    }
    .s3-tile-icon {
        width: 34px;
        height: 34px;
        border-radius: 9px;
        background: #E9EFEA;
        color: var(--forest-green);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .s3-tile-label {
        display: block;
        font-size: 0.7rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--muted-text);
        margin-bottom: 1px;
    }
    .s3-tile-value {
        display: block;
        font-size: 0.9rem;
        font-weight: 700;
        color: var(--deep-green);
    }
    .s3-change-link {
        font-size: 0.75rem;
        font-weight: 600;
        color: var(--forest-green);
        text-decoration: none;
        padding: 4px 10px;
        border-radius: 999px;
        background: var(--pure-white);
        border: 1px solid var(--border-gold);
        transition: 0.2s;
    }
    .s3-change-link:hover {
        background: var(--forest-green);
        color: var(--pure-white);
    }

    .s3-receipt-card {
        background: linear-gradient(180deg, #FBF9F4 0%, #F5EFE2 100%);
        border: 1px solid var(--border-gold);
        border-radius: 12px;
        padding: 15px 17px;
    }
    .s3-receipt-line {
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-size: 0.86rem;
        color: var(--muted-text);
        margin-bottom: 8px;
    }
    .s3-receipt-line strong {
        color: var(--deep-green);
        font-weight: 600;
    }
    .s3-receipt-total {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        border-top: 1.5px dashed rgba(59, 77, 43, 0.28);
        margin-top: 10px;
        padding-top: 10px;
    }
    .s3-receipt-total span {
        font-weight: 700;
        font-size: 0.98rem;
        color: var(--deep-green);
    }
    .s3-receipt-total strong {
        font-size: 1.28rem;
        font-weight: 700;
        color: var(--forest-green);
    }

    .s3-guest-card {
        background: var(--warm-cream);
        border: 1px solid var(--border-soft);
        border-radius: 12px;
        padding: 14px 16px;
        margin-bottom: 14px;
    }
    .s3-guest-top {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
        padding-bottom: 10px;
        margin-bottom: 10px;
        border-bottom: 1px solid var(--border-soft);
    }
    .s3-guest-field span {
        display: block;
        font-size: 0.69rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--muted-text);
        margin-bottom: 2px;
    }
    .s3-guest-field strong {
        display: block;
        font-size: 0.88rem;
        color: var(--deep-green);
        overflow-wrap: anywhere;
    }
    .s3-guest-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        font-size: 0.75rem;
        color: var(--muted-text);
    }
    .s3-guest-footer a {
        color: var(--forest-green);
        font-weight: 600;
        text-decoration: underline;
    }

    .s3-agree-box {
        background: #E9F3ED;
        border: 1px solid #357A57;
        border-radius: 10px;
        padding: 12px 14px;
        margin-top: 4px;
    }
    .s3-agree-label {
        display: flex;
        align-items: center;
        gap: 10px;
        cursor: pointer;
        margin: 0;
        font-weight: 500;
        font-size: 0.85rem;
        color: #102C20;
    }
    .s3-agree-label input[type="checkbox"] {
        width: 17px;
        height: 17px;
        accent-color: var(--forest-green);
        cursor: pointer;
        flex-shrink: 0;
    }
    .bvd-policy-trigger {
        background: none;
        border: none;
        padding: 0;
        margin: 0;
        font: inherit;
        font-weight: 700;
        color: #1E3F2B;
        text-decoration: underline;
        text-underline-offset: 2px;
        cursor: pointer;
    }
    .bvd-policy-trigger:hover {
        color: #9C6B19;
    }

    .bvd-modal-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(16, 44, 32, 0.62);
        backdrop-filter: blur(4px);
        z-index: 9999;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 18px;
    }
    .bvd-modal-backdrop.is-open {
        display: flex;
    }
    .bvd-modal-card {
        width: 100%;
        max-width: 540px;
        background: #FFFFFF;
        border: 1px solid var(--border-gold);
        border-radius: 18px;
        box-shadow: 0 22px 50px rgba(16, 44, 32, 0.28);
        overflow: hidden;
        animation: bvdModalIn 0.16s ease-out;
    }
    @keyframes bvdModalIn {
        from { opacity: 0; transform: translateY(8px) scale(0.99); }
        to { opacity: 1; transform: translateY(0) scale(1); }
    }
    .bvd-modal-head {
        background: linear-gradient(135deg, #162E1F 0%, #234630 100%);
        color: #FFFFFF;
        padding: 16px 20px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
    }
    .bvd-modal-head h4 {
        margin: 0;
        font-family: 'Cormorant Garamond', serif;
        font-size: 1.5rem;
        color: #FFFFFF;
    }
    .bvd-modal-close {
        background: rgba(255, 255, 255, 0.14);
        border: 1px solid rgba(255, 255, 255, 0.25);
        color: #FFFFFF;
        width: 30px;
        height: 30px;
        border-radius: 999px;
        font-size: 1.1rem;
        line-height: 1;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .bvd-modal-close:hover {
        background: rgba(255, 255, 255, 0.26);
    }
    .bvd-modal-body {
        padding: 18px 22px;
        color: #1E2B22;
        font-size: 0.87rem;
        line-height: 1.6;
        max-height: 70vh;
        overflow-y: auto;
    }
    .bvd-modal-body ul {
        margin: 8px 0 0;
        padding-left: 18px;
    }
    .bvd-modal-body li {
        margin-bottom: 8px;
    }
    .bvd-modal-foot {
        padding: 12px 22px 16px;
        background: #FAF7EF;
        border-top: 1px solid #EAE2D0;
        display: flex;
        justify-content: flex-end;
        gap: 10px;
    }

    .res-receipt-wrap {
        max-width: 660px;
        margin: 0 auto;
    }
    .res-receipt-actions-top {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        background: #FFFFFF;
        border: 1px solid var(--border-gold);
        border-radius: 14px;
        padding: 12px 18px;
        margin-bottom: 14px;
        box-shadow: var(--shadow-card);
    }
    .res-official-paper {
        background: #FFFFFF;
        border: 1px solid #D7CCB5;
        border-top: 6px solid #1E3F2B;
        border-bottom: 6px solid #1E3F2B;
        border-radius: 8px;
        padding: 32px 34px;
        box-shadow: var(--shadow-elevated);
        color: #1A241C;
    }
    .res-paper-head {
        text-align: center;
        padding-bottom: 16px;
        border-bottom: 2px dashed #CFC5AF;
        margin-bottom: 18px;
    }
    .res-paper-head h3 {
        font-family: 'Cormorant Garamond', serif;
        font-size: 1.95rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        margin: 0 0 4px;
        color: #162E1F;
    }
    .res-paper-tag {
        display: inline-block;
        margin-top: 10px;
        padding: 4px 16px;
        background: #F5EFE2;
        border: 1px solid #C5A467;
        font-size: 0.75rem;
        font-weight: 800;
        letter-spacing: 0.14em;
        text-transform: uppercase;
        color: #183222;
    }
    .res-ref-banner {
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: #FAF7EF;
        border: 1px solid #DFD5BF;
        padding: 12px 16px;
        border-radius: 8px;
        margin-bottom: 18px;
    }
    .res-line-row {
        display: flex;
        justify-content: space-between;
        padding: 8px 0;
        border-bottom: 1px dashed #E5DEC9;
        font-size: 0.9rem;
    }
    .res-line-row span { color: #5C685E; }
    .res-line-row strong { color: #162E1F; }
    .res-total-box {
        margin-top: 16px;
        padding: 12px 0;
        border-top: 2px solid #183222;
        border-bottom: 2px solid #183222;
        display: flex;
        justify-content: space-between;
        font-size: 1.08rem;
        font-weight: 800;
        color: #162E1F;
    }
    .res-paper-footer {
        margin-top: 20px;
        padding-top: 14px;
        border-top: 2px dashed #CFC5AF;
        text-align: center;
        font-size: 0.78rem;
        color: #667368;
        line-height: 1.6;
    }
    .ticket-feedback-banner {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        background: linear-gradient(135deg, #FBF6E8 0%, #F4ECDA 100%);
        border: 1px solid var(--border-gold);
        border-radius: 12px;
        padding: 12px 15px;
    }
    .ticket-feedback-banner strong {
        display: block;
        font-size: 0.86rem;
        color: var(--deep-green);
    }
    .ticket-feedback-banner span {
        font-size: 0.78rem;
        color: var(--muted-text);
    }
    .ticket-actions {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 10px;
    }
    @media (max-width: 580px) {
        .ticket-actions { grid-template-columns: 1fr; }
    }
    @media print {
        body * { visibility: hidden; }
        #printableReservationReceipt, #printableReservationReceipt * { visibility: visible; }
        #printableReservationReceipt {
            position: absolute;
            left: 0;
            top: 0;
            width: 100%;
            box-shadow: none;
        }
    }
</style>

<section class="bvd-section bvd-section-cream" style="padding: 24px 0 36px;">
    <div class="res-wrapper">

        <div style="display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
            <div>
                <span class="bvd-eyebrow">Four-Step Reservation</span>
                <h2 style="margin:0; font-size:1.85rem;">Table Reservation</h2>
            </div>
            <p class="bvd-section-subtitle" style="font-size:0.84rem;">Tuesday to Sunday, 10:00 AM – 10:00 PM (Closed Mondays)</p>
        </div>

        <div class="bvd-steps-bar">
            <a href="?step=1" class="bvd-step-item <?= $activeStep === 1 ? 'is-active' : ($activeStep > 1 ? 'is-done' : '') ?>">1. Details</a>
            <a href="?step=2&reset=1" class="bvd-step-item <?= $activeStep === 2 ? 'is-active' : ($activeStep > 2 ? 'is-done' : '') ?>">2. Select Table</a>
            <a href="?step=3" class="bvd-step-item <?= $activeStep === 3 ? 'is-active' : ($activeStep > 3 ? 'is-done' : '') ?>">3. Review</a>
            <a href="?step=4" class="bvd-step-item <?= $activeStep === 4 ? 'is-active' : '' ?>">4. Confirmation</a>
        </div>

        <?php if ($activeStep === 1): ?>
            <div class="res-grid">
                <div class="res-card">
                    <div>
                        <h3 class="plain-head">Step 1 — Reservation Details</h3>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="res_action" value="step1_details">

                            <div class="form-group">
                                <label>Date (Tuesday – Sunday; Closed Mondays)</label>
                                <input type="date" name="reservation_date" min="<?= date('Y-m-d') ?>" value="<?= e((string)$draft['date']) ?>" required>
                            </div>

                            <div class="form-group">
                                <label>Two-Hour Time Slot</label>
                                <select name="time_slot" required>
                                    <?php foreach (get_time_slots() as $slot): ?>
                                        <option value="<?= e($slot) ?>" <?= $draft['time_slot'] === $slot ? 'selected' : '' ?>><?= e($slot) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label>Number of Guests (2 to 20 persons)</label>
                                <input type="number" name="guest_count" min="2" max="20" value="<?= (int)$draft['guests'] ?>" required>
                            </div>

                            <button type="submit" class="btn btn-primary" style="width:100%; padding:12px; margin-top:8px;">Check Availability &amp; Select Table &rarr;</button>
                        </form>
                    </div>
                </div>

                <div class="dining-guide-card">
                    <div>
                        <div class="dg-header">
                            <h3>Dining Guide</h3>
                            <span class="dg-pill">Seating Tiers</span>
                        </div>
                        <div class="guide-item">
                            <div class="guide-icon">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 9V6a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v3"></path><path d="M3 16a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-5a2 2 0 0 0-4 0v2H7v-2a2 2 0 0 0-4 0Z"></path><path d="M5 18v2"></path><path d="M19 18v2"></path></svg>
                            </div>
                            <div class="guide-text">
                                <div class="guide-top">
                                    <h4>Standard Tables (S1 to S4)</h4>
                                    <span class="guide-fee-badge">₱0 Fee</span>
                                </div>
                                <p>2 to 4 guests &bull; Garden window seating &bull; ₱1,000 minimum food order</p>
                            </div>
                        </div>
                        <div class="guide-item">
                            <div class="guide-icon">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M22 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                            </div>
                            <div class="guide-text">
                                <div class="guide-top">
                                    <h4>Family Tables (F1 to F3)</h4>
                                    <span class="guide-fee-badge">₱500 Fee</span>
                                </div>
                                <p>5 to 8 guests &bull; Central dining hall &bull; Spacious shared platters</p>
                            </div>
                        </div>
                        <div class="guide-item" style="margin-bottom:0;">
                            <div class="guide-icon">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                            </div>
                            <div class="guide-text">
                                <div class="guide-top">
                                    <h4>VIP Function Rooms (VIP 1 &amp; VIP 2)</h4>
                                    <span class="guide-fee-badge">₱2,500 Fee</span>
                                </div>
                                <p>15 to 20 guests &bull; Private enclosed suite (+₱300 per extra guest)</p>
                            </div>
                        </div>
                    </div>
                    <div class="dg-footer-note">
                        <span>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                            15-min grace period
                        </span>
                        <span>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                            2-hour dining window
                        </span>
                    </div>
                </div>
            </div>

        <?php elseif ($activeStep === 2): ?>
            <div class="res-card" style="margin-bottom:14px; padding:10px 16px; flex-direction:row; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                <form method="POST" style="display:flex; align-items:center; gap:8px; margin:0;">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="res_action" value="update_schedule">
                    <input type="hidden" name="time_slot" value="<?= e((string)$draft['time_slot']) ?>">
                    <input type="hidden" name="guest_count" value="<?= (int)$draft['guests'] ?>">
                    <strong style="font-size:0.84rem;">Date:</strong>
                    <input type="date" name="reservation_date" value="<?= e((string)$draft['date']) ?>" min="<?= date('Y-m-d') ?>" style="width:auto; padding:5px 9px;">
                    <button type="submit" class="btn btn-outline-green btn-sm">Check Availability</button>
                </form>

                <div class="bvd-pill-group">
                    <button type="button" class="bvd-pill is-active" data-zone-filter="all">All Tables</button>
                    <button type="button" class="bvd-pill" data-zone-filter="standard">Standard</button>
                    <button type="button" class="bvd-pill" data-zone-filter="family">Family</button>
                    <button type="button" class="bvd-pill" data-zone-filter="vip">VIP</button>
                </div>

                <div style="font-size:0.83rem;">
                    <strong>Time:</strong> <?= e((string)$draft['time_slot']) ?> &bull; <strong>Guests:</strong> <?= (int)$draft['guests'] ?>
                    <a href="?step=1" class="btn btn-gold btn-sm" style="margin-left:8px;">Change Slot/Guests</a>
                </div>
            </div>

            <div class="res-grid">
                <div>
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                        <strong style="font-size:0.92rem; color:var(--deep-green);">2D Architectural Floor Plan — Click a Table to Select</strong>
                        <div class="bvd-floor-legend">
                            <span><i class="bvd-legend-dot" style="background:#7E8D66;"></i>Available</span>
                            <span><i class="bvd-legend-dot" style="background:#E6A8A2;"></i>Reserved</span>
                            <span><i class="bvd-legend-dot" style="background:#D5D7D3;"></i>Occupied</span>
                            <span><i class="bvd-legend-dot" style="background:#F4D57E;"></i>Selected</span>
                        </div>
                    </div>

                    <div class="arch2d-main-wrap">
                        <svg class="arch2d-svg" viewBox="0 0 800 568" xmlns="http://www.w3.org/2000/svg">
                            <defs>
                                <pattern id="archFloorGrid" width="22" height="22" patternUnits="userSpaceOnUse">
                                    <path d="M 22 0 L 0 0 0 22" fill="none" stroke="#E2DCD0" stroke-width="0.8"/>
                                </pattern>
                            </defs>

                            <rect x="0" y="0" width="800" height="568" fill="#F8F5EE"/>
                            <rect x="30" y="72" width="740" height="476" fill="url(#archFloorGrid)"/>

                            <rect x="30" y="4" width="740" height="68" fill="#E9EFEA" stroke="#787C76" stroke-width="2"/>
                            <g>
                                <circle cx="62" cy="30" r="24" fill="#5D7444" stroke="#334025" stroke-width="1.2"/>
                                <circle cx="98" cy="22" r="22" fill="#7D965B" stroke="#334025" stroke-width="1.2"/>
                                <circle cx="136" cy="38" r="24" fill="#4E6338" stroke="#334025" stroke-width="1.2"/>
                                <circle cx="182" cy="44" r="20" fill="#728B54" stroke="#334025" stroke-width="1.2"/>
                                <circle cx="222" cy="36" r="18" fill="#5D7444" stroke="#334025" stroke-width="1.2"/>
                                <circle cx="66" cy="58" r="18" fill="#6F8652" stroke="#334025" stroke-width="1.2"/>

                                <circle cx="578" cy="36" r="18" fill="#5D7444" stroke="#334025" stroke-width="1.2"/>
                                <circle cx="614" cy="28" r="22" fill="#4E6338" stroke="#334025" stroke-width="1.2"/>
                                <circle cx="654" cy="36" r="24" fill="#7D965B" stroke="#334025" stroke-width="1.2"/>
                                <circle cx="714" cy="38" r="28" fill="#4D6337" stroke="#334025" stroke-width="1.2"/>
                                <circle cx="748" cy="52" r="20" fill="#6F8652" stroke="#334025" stroke-width="1.2"/>
                            </g>

                            <g transform="translate(248, 26)">
                                <rect x="0" y="0" width="304" height="28" rx="6" fill="#EFE7D6" stroke="#C47A4B" stroke-width="1.2"/>
                                <path d="M24,14 C24,8 30,6 34,6 C34,12 30,16 24,16 Z" fill="none" stroke="#2A2823" stroke-width="1.4"/>
                                <line x1="22" y1="18" x2="28" y2="12" stroke="#2A2823" stroke-width="1.4"/>
                                <text x="152" y="18" text-anchor="middle" font-size="11.5" font-weight="700" letter-spacing="1.2" fill="#2A2823">PANORAMIC GARDEN WINDOW WALL</text>
                                <path d="M270,14 C270,8 276,6 280,6 C280,12 276,16 270,16 Z" fill="none" stroke="#2A2823" stroke-width="1.4"/>
                                <line x1="268" y1="18" x2="274" y2="12" stroke="#2A2823" stroke-width="1.4"/>
                            </g>

                            <rect x="30" y="72" width="740" height="476" fill="none" stroke="#686C66" stroke-width="7"/>
                            <rect x="195" y="68" width="136" height="8" fill="#DCE8E4" stroke="#4D524B" stroke-width="1.2"/>
                            <rect x="342" y="68" width="136" height="8" fill="#DCE8E4" stroke="#4D524B" stroke-width="1.2"/>
                            <rect x="489" y="68" width="136" height="8" fill="#DCE8E4" stroke="#4D524B" stroke-width="1.2"/>

                            <rect x="52" y="84" width="66" height="18" rx="2" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.2"/>
                            <circle cx="72" cy="93" r="10" fill="#5D7444"/><circle cx="96" cy="92" r="11" fill="#7D965B"/>
                            <circle cx="164" cy="96" r="14" fill="#5D7444"/>

                            <rect x="44" y="116" width="24" height="72" rx="3" fill="#75845E" stroke="#3B442E" stroke-width="1.2"/>
                            <rect x="44" y="116" width="6" height="72" fill="#556143"/>
                            <rect x="86" y="116" width="16" height="12" rx="3" fill="#9E8262" stroke="#4A3C2C" stroke-width="1"/>
                            <rect x="86" y="176" width="16" height="12" rx="3" fill="#9E8262" stroke="#4A3C2C" stroke-width="1"/>
                            <rect x="70" y="130" width="44" height="44" rx="3" fill="#B89B78" stroke="#5A4834" stroke-width="1.3"/>

                            <rect x="44" y="202" width="24" height="72" rx="3" fill="#75845E" stroke="#3B442E" stroke-width="1.2"/>
                            <rect x="44" y="202" width="6" height="72" fill="#556143"/>
                            <rect x="86" y="202" width="16" height="12" rx="3" fill="#9E8262" stroke="#4A3C2C" stroke-width="1"/>
                            <rect x="86" y="262" width="16" height="12" rx="3" fill="#9E8262" stroke="#4A3C2C" stroke-width="1"/>
                            <rect x="70" y="216" width="44" height="44" rx="3" fill="#B89B78" stroke="#5A4834" stroke-width="1.3"/>

                            <rect x="52" y="286" width="66" height="18" rx="2" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.2"/>
                            <circle cx="72" cy="295" r="10" fill="#5D7444"/><circle cx="96" cy="294" r="11" fill="#7D965B"/>

                            <rect x="44" y="328" width="24" height="84" rx="2" fill="#B89B78" stroke="#5A4834" stroke-width="1.2"/>
                            <circle cx="56" cy="432" r="13" fill="#5D7444"/>
                            <circle cx="78" cy="438" r="7" fill="#7D965B"/>
                            <circle cx="56" cy="472" r="12" fill="#5D7444"/>
                            <rect x="44" y="492" width="18" height="62" rx="2" fill="#B89B78" stroke="#5A4834" stroke-width="1.2"/>

                            <rect x="668" y="84" width="66" height="18" rx="2" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.2"/>
                            <circle cx="688" cy="93" r="10" fill="#5D7444"/><circle cx="712" cy="92" r="11" fill="#7D965B"/>
                            <circle cx="654" cy="112" r="14" fill="#5D7444"/>

                            <rect x="732" y="116" width="24" height="72" rx="3" fill="#75845E" stroke="#3B442E" stroke-width="1.2"/>
                            <rect x="750" y="116" width="6" height="72" fill="#556143"/>
                            <rect x="698" y="116" width="16" height="12" rx="3" fill="#9E8262" stroke="#4A3C2C" stroke-width="1"/>
                            <rect x="698" y="176" width="16" height="12" rx="3" fill="#9E8262" stroke="#4A3C2C" stroke-width="1"/>
                            <rect x="686" y="130" width="44" height="44" rx="3" fill="#75845E" stroke="#3B442E" stroke-width="1.3"/>

                            <rect x="732" y="202" width="24" height="72" rx="3" fill="#75845E" stroke="#3B442E" stroke-width="1.2"/>
                            <rect x="750" y="202" width="6" height="72" fill="#556143"/>
                            <rect x="698" y="202" width="16" height="12" rx="3" fill="#9E8262" stroke="#4A3C2C" stroke-width="1"/>
                            <rect x="698" y="262" width="16" height="12" rx="3" fill="#9E8262" stroke="#4A3C2C" stroke-width="1"/>
                            <rect x="686" y="216" width="44" height="44" rx="3" fill="#B89B78" stroke="#5A4834" stroke-width="1.3"/>

                            <rect x="668" y="286" width="66" height="18" rx="2" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.2"/>
                            <circle cx="688" cy="295" r="11" fill="#5D7444"/><circle cx="712" cy="294" r="12" fill="#7D965B"/>

                            <rect x="184" y="75" width="7" height="44" fill="#686C66"/>
                            <rect x="630" y="75" width="7" height="44" fill="#686C66"/>

                            <?php
                            $stdSpec = [
                                ['code' => 'S1', 'x' => 232, 'benches' => true],
                                ['code' => 'S2', 'x' => 338, 'benches' => false],
                                ['code' => 'S3', 'x' => 444, 'benches' => true],
                                ['code' => 'S4', 'x' => 550, 'benches' => true],
                            ];
                            foreach ($stdSpec as $sp):
                                $tObj = $tablesByCode[$sp['code']] ?? null;
                                $meta = get_arch_node_attrs($tObj, $bookedTableIds, $selectedTable, '#7E8D66', '#3B442E');
                            ?>
                            <g class="arch2d-node <?= $meta['locked'] ? 'is-locked' : '' ?>"
                               data-arch-table-id="<?= $meta['id'] ?>"
                               data-arch-zone="<?= e($meta['zone']) ?>"
                               data-arch-code="<?= e($sp['code']) ?>"
                               data-arch-name="<?= e($meta['name']) ?>"
                               data-arch-min-cap="<?= $meta['minCap'] ?>"
                               data-arch-max-cap="<?= $meta['maxCap'] ?>"
                               data-arch-std-cap="<?= $meta['stdCap'] ?>"
                               data-arch-fee="<?= $meta['fee'] ?>"
                               data-arch-min-order="<?= $meta['minOrd'] ?>"
                               data-arch-extra-fee="<?= $meta['extra'] ?>"
                               data-arch-desc="<?= e($meta['desc']) ?>"
                               data-arch-status="<?= e($meta['status']) ?>"
                               data-arch-locked="<?= $meta['locked'] ? '1' : '0' ?>"
                               data-arch-default-fill="#7E8D66"
                               data-arch-default-stroke="#3B442E"
                               transform="translate(<?= $sp['x'] ?>, 108)">
                                <?php if ($sp['benches']): ?>
                                    <rect x="-28" y="0" width="22" height="44" rx="3" fill="#75845E" stroke="#3B442E" stroke-width="1.2"/>
                                    <rect x="-28" y="0" width="5" height="44" fill="#556143"/>
                                    <rect x="46" y="0" width="22" height="44" rx="3" fill="#75845E" stroke="#3B442E" stroke-width="1.2"/>
                                    <rect x="63" y="0" width="5" height="44" fill="#556143"/>
                                <?php else: ?>
                                    <rect x="-15" y="5" width="13" height="14" rx="3" fill="#75845E" stroke="#3B442E" stroke-width="1.1"/>
                                    <rect x="-15" y="25" width="13" height="14" rx="3" fill="#75845E" stroke="#3B442E" stroke-width="1.1"/>
                                    <rect x="42" y="5" width="13" height="14" rx="3" fill="#75845E" stroke="#3B442E" stroke-width="1.1"/>
                                    <rect x="42" y="25" width="13" height="14" rx="3" fill="#75845E" stroke="#3B442E" stroke-width="1.1"/>
                                <?php endif; ?>

                                <rect x="4" y="-12" width="14" height="11" rx="3" fill="#75845E" stroke="#3B442E" stroke-width="1.1"/>
                                <rect x="22" y="-12" width="14" height="11" rx="3" fill="#75845E" stroke="#3B442E" stroke-width="1.1"/>
                                <rect x="4" y="45" width="14" height="11" rx="3" fill="#75845E" stroke="#3B442E" stroke-width="1.1"/>
                                <rect x="22" y="45" width="14" height="11" rx="3" fill="#75845E" stroke="#3B442E" stroke-width="1.1"/>

                                <rect class="arch2d-top" x="0" y="0" width="40" height="44" rx="4" fill="<?= $meta['fill'] ?>" stroke="<?= $meta['stroke'] ?>" stroke-width="1.8"/>
                                <text x="20" y="26" text-anchor="middle" font-size="12" font-weight="700" fill="#1E2219"><?= $sp['code'] ?></text>
                            </g>
                            <?php endforeach; ?>

                            <rect x="404" y="164" width="11" height="11" fill="#A6AAA4" stroke="#4D524B" stroke-width="1.2"/>
                            <rect x="190" y="276" width="10" height="10" fill="#A6AAA4" stroke="#4D524B" stroke-width="1.2"/>
                            <rect x="624" y="276" width="10" height="10" fill="#A6AAA4" stroke="#4D524B" stroke-width="1.2"/>

                            <?php
                            $famSpec = [
                                ['code' => 'F1', 'x' => 216],
                                ['code' => 'F2', 'x' => 364],
                                ['code' => 'F3', 'x' => 512],
                            ];
                            foreach ($famSpec as $fp):
                                $tObj = $tablesByCode[$fp['code']] ?? null;
                                $meta = get_arch_node_attrs($tObj, $bookedTableIds, $selectedTable, '#B89B78', '#5A4834');
                            ?>
                            <g class="arch2d-node <?= $meta['locked'] ? 'is-locked' : '' ?>"
                               data-arch-table-id="<?= $meta['id'] ?>"
                               data-arch-zone="<?= e($meta['zone']) ?>"
                               data-arch-code="<?= e($fp['code']) ?>"
                               data-arch-name="<?= e($meta['name']) ?>"
                               data-arch-min-cap="<?= $meta['minCap'] ?>"
                               data-arch-max-cap="<?= $meta['maxCap'] ?>"
                               data-arch-std-cap="<?= $meta['stdCap'] ?>"
                               data-arch-fee="<?= $meta['fee'] ?>"
                               data-arch-min-order="<?= $meta['minOrd'] ?>"
                               data-arch-extra-fee="<?= $meta['extra'] ?>"
                               data-arch-desc="<?= e($meta['desc']) ?>"
                               data-arch-status="<?= e($meta['status']) ?>"
                               data-arch-locked="<?= $meta['locked'] ? '1' : '0' ?>"
                               data-arch-default-fill="#B89B78"
                               data-arch-default-stroke="#5A4834"
                               transform="translate(<?= $fp['x'] ?>, 216)">
                                <rect x="6" y="-14" width="16" height="13" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>
                                <rect x="26" y="-14" width="16" height="13" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>
                                <rect x="46" y="-14" width="16" height="13" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>
                                <rect x="66" y="-14" width="16" height="13" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>

                                <rect x="6" y="33" width="16" height="13" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>
                                <rect x="26" y="33" width="16" height="13" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>
                                <rect x="46" y="33" width="16" height="13" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>
                                <rect x="66" y="33" width="16" height="13" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>

                                <rect x="-13" y="8" width="12" height="16" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>
                                <rect x="89" y="8" width="12" height="16" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>

                                <rect class="arch2d-top" x="0" y="0" width="88" height="32" rx="3" fill="<?= $meta['fill'] ?>" stroke="<?= $meta['stroke'] ?>" stroke-width="1.8"/>
                                <text x="44" y="21" text-anchor="middle" font-size="12" font-weight="700" fill="#231F1A"><?= $fp['code'] ?></text>
                            </g>
                            <?php endforeach; ?>

                            <rect x="180" y="294" width="460" height="138" fill="none" stroke="#686C66" stroke-width="6"/>
                            <line x1="410" y1="294" x2="410" y2="432" stroke="#686C66" stroke-width="6"/>
                            <rect x="210" y="429" width="136" height="6" fill="#DCE8E4" stroke="#4D524B" stroke-width="1.1"/>
                            <rect x="454" y="429" width="136" height="6" fill="#DCE8E4" stroke="#4D524B" stroke-width="1.1"/>

                            <rect x="352" y="428" width="38" height="8" fill="#F8F5EE"/>
                            <path d="M390,432 L390,396 A36,36 0 0,0 354,432" fill="none" stroke="#686C66" stroke-width="1.1"/>
                            <line x1="390" y1="432" x2="390" y2="396" stroke="#4A4D48" stroke-width="1.6"/>

                            <rect x="420" y="428" width="38" height="8" fill="#F8F5EE"/>
                            <path d="M420,432 L420,396 A36,36 0 0,1 456,432" fill="none" stroke="#686C66" stroke-width="1.1"/>
                            <line x1="420" y1="432" x2="420" y2="396" stroke="#4A4D48" stroke-width="1.6"/>

                            <rect x="644" y="346" width="38" height="8" fill="#F8F5EE"/>
                            <path d="M644,346 L644,310 A36,36 0 0,1 680,346" fill="none" stroke="#686C66" stroke-width="1.1"/>
                            <line x1="644" y1="346" x2="644" y2="310" stroke="#4A4D48" stroke-width="1.6"/>

                            <?php
                            $v1Obj = $tablesByCode['VIP 1'] ?? null;
                            $v1Meta = get_arch_node_attrs($v1Obj, $bookedTableIds, $selectedTable, '#B89B78', '#5A4834');
                            ?>
                            <g class="arch2d-node <?= $v1Meta['locked'] ? 'is-locked' : '' ?>"
                               data-arch-table-id="<?= $v1Meta['id'] ?>"
                               data-arch-zone="<?= e($v1Meta['zone']) ?>"
                               data-arch-code="VIP 1"
                               data-arch-name="<?= e($v1Meta['name']) ?>"
                               data-arch-min-cap="<?= $v1Meta['minCap'] ?>"
                               data-arch-max-cap="<?= $v1Meta['maxCap'] ?>"
                               data-arch-std-cap="<?= $v1Meta['stdCap'] ?>"
                               data-arch-fee="<?= $v1Meta['fee'] ?>"
                               data-arch-min-order="<?= $v1Meta['minOrd'] ?>"
                               data-arch-extra-fee="<?= $v1Meta['extra'] ?>"
                               data-arch-desc="<?= e($v1Meta['desc']) ?>"
                               data-arch-status="<?= e($v1Meta['status']) ?>"
                               data-arch-locked="<?= $v1Meta['locked'] ? '1' : '0' ?>"
                               data-arch-default-fill="#B89B78"
                               data-arch-default-stroke="#5A4834"
                               transform="translate(226, 344)">
                                <?php for ($c = 0; $c < 6; $c++): $cx = 6 + ($c * 22); ?>
                                    <rect x="<?= $cx ?>" y="-14" width="16" height="13" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>
                                    <rect x="<?= $cx ?>" y="31" width="16" height="13" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>
                                <?php endfor; ?>
                                <rect x="-13" y="7" width="12" height="16" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>
                                <rect x="141" y="7" width="12" height="16" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>

                                <rect class="arch2d-top" x="0" y="0" width="140" height="30" rx="3" fill="<?= $v1Meta['fill'] ?>" stroke="<?= $v1Meta['stroke'] ?>" stroke-width="1.8"/>
                                <text x="70" y="20" text-anchor="middle" font-size="12" font-weight="700" fill="#231F1A">VIP 1</text>
                            </g>

                            <?php
                            $v2Obj = $tablesByCode['VIP 2'] ?? null;
                            $v2Meta = get_arch_node_attrs($v2Obj, $bookedTableIds, $selectedTable, '#B89B78', '#5A4834');
                            ?>
                            <g class="arch2d-node <?= $v2Meta['locked'] ? 'is-locked' : '' ?>"
                               data-arch-table-id="<?= $v2Meta['id'] ?>"
                               data-arch-zone="<?= e($v2Meta['zone']) ?>"
                               data-arch-code="VIP 2"
                               data-arch-name="<?= e($v2Meta['name']) ?>"
                               data-arch-min-cap="<?= $v2Meta['minCap'] ?>"
                               data-arch-max-cap="<?= $v2Meta['maxCap'] ?>"
                               data-arch-std-cap="<?= $v2Meta['stdCap'] ?>"
                               data-arch-fee="<?= $v2Meta['fee'] ?>"
                               data-arch-min-order="<?= $v2Meta['minOrd'] ?>"
                               data-arch-extra-fee="<?= $v2Meta['extra'] ?>"
                               data-arch-desc="<?= e($v2Meta['desc']) ?>"
                               data-arch-status="<?= e($v2Meta['status']) ?>"
                               data-arch-locked="<?= $v2Meta['locked'] ? '1' : '0' ?>"
                               data-arch-default-fill="#B89B78"
                               data-arch-default-stroke="#5A4834"
                               transform="translate(454, 344)">
                                <?php for ($c = 0; $c < 6; $c++): $cx = 6 + ($c * 22); ?>
                                    <rect x="<?= $cx ?>" y="-14" width="16" height="13" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>
                                    <rect x="<?= $cx ?>" y="31" width="16" height="13" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>
                                <?php endfor; ?>
                                <rect x="-13" y="7" width="12" height="16" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>
                                <rect x="141" y="7" width="12" height="16" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>

                                <rect class="arch2d-top" x="0" y="0" width="140" height="30" rx="3" fill="<?= $v2Meta['fill'] ?>" stroke="<?= $v2Meta['stroke'] ?>" stroke-width="1.8"/>
                                <text x="70" y="20" text-anchor="middle" font-size="12" font-weight="700" fill="#231F1A">VIP 2</text>
                            </g>

                            <g>
                                <rect x="92" y="428" width="76" height="8" fill="#F8F5EE"/>
                                <path d="M92,432 L92,394 A38,38 0 0,1 130,432" fill="none" stroke="#686C66" stroke-width="1.1"/>
                                <line x1="92" y1="432" x2="92" y2="394" stroke="#4A4D48" stroke-width="1.6"/>
                                <path d="M168,432 L168,394 A38,38 0 0,0 130,432" fill="none" stroke="#686C66" stroke-width="1.1"/>
                                <line x1="168" y1="432" x2="168" y2="394" stroke="#4A4D48" stroke-width="1.6"/>

                                <rect x="92" y="544" width="84" height="8" fill="#F8F5EE"/>
                                <path d="M92,548 L92,506 A42,42 0 0,1 134,548" fill="none" stroke="#686C66" stroke-width="1.2"/>
                                <line x1="92" y1="548" x2="92" y2="506" stroke="#4A4D48" stroke-width="1.8"/>
                                <path d="M176,548 L176,506 A42,42 0 0,0 134,548" fill="none" stroke="#686C66" stroke-width="1.2"/>
                                <line x1="176" y1="548" x2="176" y2="506" stroke="#4A4D48" stroke-width="1.8"/>

                                <circle cx="192" cy="532" r="12" fill="#5D7444"/>
                                <path d="M210,492 L242,492 L242,502 L222,502 L222,534 L252,534 L252,544 L210,544 Z" fill="#B89B78" stroke="#5A4834" stroke-width="1.3"/>
                                <rect x="262" y="532" width="76" height="12" rx="2" fill="#B89B78" stroke="#5A4834" stroke-width="1.2"/>
                                <rect x="342" y="492" width="38" height="52" fill="#B89B78" stroke="#5A4834" stroke-width="1.3"/>
                                <rect x="366" y="508" width="12" height="16" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1"/>
                                <rect x="386" y="502" width="18" height="36" rx="2" fill="#9E8262" stroke="#4A3C2C" stroke-width="1"/>
                                <circle cx="395" cy="520" r="8" fill="#5D7444"/>
                            </g>

                            <g>
                                <?php for ($s = 0; $s < 6; $s++): ?>
                                    <rect x="<?= 462 + ($s * 24) ?>" y="476" width="16" height="12" rx="4" fill="#9E8262" stroke="#4A3C2C" stroke-width="1.1"/>
                                <?php endfor; ?>

                                <path d="M442,490 L640,490 L640,356 L658,356 L658,506 L442,506 Z" fill="#B89B78" stroke="#5A4834" stroke-width="1.4"/>

                                <rect x="528" y="520" width="174" height="24" fill="#E3E6E4" stroke="#5E635F" stroke-width="1.2"/>
                                <rect x="588" y="524" width="38" height="16" rx="2" fill="#C4C8C6" stroke="#5E635F" stroke-width="1"/>
                                <circle cx="607" cy="532" r="2.5" fill="#4A4E4C"/>

                                <rect x="706" y="376" width="32" height="168" fill="#D5D8D6" stroke="#5E635F" stroke-width="1.2"/>
                                <rect x="708" y="418" width="28" height="44" fill="#B8BCBA" stroke="#4A4E4C" stroke-width="1.1"/>
                                <circle cx="716" cy="428" r="4.5" fill="#3A3E3C"/><circle cx="728" cy="428" r="4.5" fill="#3A3E3C"/>
                                <circle cx="716" cy="442" r="4.5" fill="#3A3E3C"/><circle cx="728" cy="442" r="4.5" fill="#3A3E3C"/>
                                <circle cx="716" cy="454" r="4.5" fill="#3A3E3C"/><circle cx="728" cy="454" r="4.5" fill="#3A3E3C"/>
                            </g>
                        </svg>
                    </div>
                </div>

                <form method="POST" class="res-card">
                    <div>
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="res_action" value="step2_select_table">
                        <input type="hidden" name="table_id" id="bvdSelectedTableId" value="<?= (int)($draft['table_id'] ?? 0) ?>">

                        <h3 class="plain-head">Step 2 — Select Table</h3>
                        <p style="font-size:0.84rem; color:var(--muted-text); margin:0 0 14px;">
                            Choose your preferred table directly on the <strong>2D Architectural Floor Plan</strong> on the left.
                        </p>

                        <div id="bvdTableDetailBox">
                            <?php if ($selectedTable): ?>
                                <?php [, , $selFee, $selMin, $selExtra] = calculate_table_pricing($selectedTable, (int)$draft['guests']); ?>
                                <div style="background:var(--warm-cream); padding:16px 18px; border-radius:12px; border:1px solid var(--border-gold);">
                                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                                        <h4 style="margin:0; color:var(--forest-green); font-size:1.35rem;"><?= e((string)$selectedTable['table_name']) ?> (<?= e((string)$selectedTable['table_code']) ?>)</h4>
                                        <span class="bvd-badge" style="background:#F4D57E; color:#243019; border:1px solid #B4692A;">Selected</span>
                                    </div>
                                    <p style="margin:0 0 12px; font-size:0.85rem; color:var(--muted-text);"><?= e((string)($selectedTable['description'] ?? '')) ?></p>
                                    <div style="font-size:0.88rem; line-height:1.75; border-top:1px solid var(--border-soft); padding-top:10px;">
                                        <div style="display:flex; justify-content:space-between;"><span>Capacity:</span><strong><?= (int)$selectedTable['min_capacity'] ?> to <?= (int)$selectedTable['max_capacity'] ?> guests</strong></div>
                                        <div style="display:flex; justify-content:space-between;"><span>Reservation Fee:</span><strong><?= format_peso($selFee) ?></strong></div>
                                        <div style="display:flex; justify-content:space-between;"><span>Minimum Order:</span><strong><?= $selMin > 0 ? format_peso($selMin) : 'None' ?></strong></div>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div style="background:var(--warm-cream); border:1px dashed var(--border-gold); border-radius:12px; padding:28px 18px; text-align:center;">
                                    <strong style="display:block; color:var(--deep-green); font-size:0.98rem; margin-bottom:6px;">No Table Selected Yet</strong>
                                    <p style="margin:0; font-size:0.84rem; color:var(--muted-text);">Click any available table (<strong>S1–S4</strong>, <strong>F1–F3</strong>, or <strong>VIP 1–2</strong>) inside the 2D floor plan to view its capacity, location, and fees.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div style="margin-top:14px; background:var(--soft-beige); border-radius:10px; padding:12px 14px; font-size:0.8rem; color:var(--deep-green);">
                            <strong>Quick Seating Reference:</strong>
                            <ul style="margin:6px 0 0; padding-left:18px; line-height:1.55; color:var(--muted-text);">
                                <li><strong>S1 to S4:</strong> 2 to 4 guests &bull; Garden window side</li>
                                <li><strong>F1 to F3:</strong> 5 to 8 guests &bull; Central dining hall</li>
                                <li><strong>VIP 1 &amp; VIP 2:</strong> 15 to 20 guests &bull; Private acoustic suites</li>
                            </ul>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%; padding:12px; margin-top:16px;">Continue to Review &rarr;</button>
                </form>
            </div>

            <script>
            document.addEventListener('DOMContentLoaded', function() {
                const archNodes = document.querySelectorAll('.arch2d-node');
                const hiddenInput = document.getElementById('bvdSelectedTableId');
                const detailBox = document.getElementById('bvdTableDetailBox');
                const zonePills = document.querySelectorAll('[data-zone-filter]');
                const guestCount = <?= (int)$draft['guests'] ?>;

                function formatPesoJS(num) {
                    return '₱' + Number(num || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                }

                function escapeHtml(str) {
                    const div = document.createElement('div');
                    div.textContent = str || '';
                    return div.innerHTML;
                }

                function selectTableFromArchNode(targetNode) {
                    if (!targetNode || targetNode.getAttribute('data-arch-locked') === '1') return;

                    const selectedId = targetNode.getAttribute('data-arch-table-id');
                    if (!selectedId || selectedId === '0') return;

                    if (hiddenInput) hiddenInput.value = selectedId;

                    archNodes.forEach(node => {
                        if (node.getAttribute('data-arch-locked') === '1') return;
                        const nid = node.getAttribute('data-arch-table-id');
                        const topRect = node.querySelector('.arch2d-top');
                        if (!topRect) return;

                        if (nid === String(selectedId)) {
                            topRect.setAttribute('fill', '#F4D57E');
                            topRect.setAttribute('stroke', '#B4692A');
                        } else {
                            topRect.setAttribute('fill', node.getAttribute('data-arch-default-fill') || '#7E8D66');
                            topRect.setAttribute('stroke', node.getAttribute('data-arch-default-stroke') || '#3B442E');
                        }
                    });

                    const tName = targetNode.getAttribute('data-arch-name');
                    const tCode = targetNode.getAttribute('data-arch-code');
                    const tDesc = targetNode.getAttribute('data-arch-desc');
                    const minCap = parseInt(targetNode.getAttribute('data-arch-min-cap') || '2', 10);
                    const maxCap = parseInt(targetNode.getAttribute('data-arch-max-cap') || '4', 10);
                    const stdCap = parseInt(targetNode.getAttribute('data-arch-std-cap') || maxCap, 10);
                    const baseFee = parseFloat(targetNode.getAttribute('data-arch-fee') || '0');
                    const minOrder = parseFloat(targetNode.getAttribute('data-arch-min-order') || '0');
                    const extraRate = parseFloat(targetNode.getAttribute('data-arch-extra-fee') || '0');

                    const extraGuests = guestCount > stdCap ? (guestCount - stdCap) : 0;
                    const totalFee = baseFee + (extraGuests * extraRate);

                    if (detailBox) {
                        detailBox.innerHTML = `
                            <div style="background:var(--warm-cream); padding:16px 18px; border-radius:12px; border:1px solid var(--border-gold);">
                                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                                    <h4 style="margin:0; color:var(--forest-green); font-size:1.35rem;">${escapeHtml(tName)} (${escapeHtml(tCode)})</h4>
                                    <span class="bvd-badge" style="background:#F4D57E; color:#243019; border:1px solid #B4692A;">Selected</span>
                                </div>
                                <p style="margin:0 0 12px; font-size:0.85rem; color:var(--muted-text);">${escapeHtml(tDesc)}</p>
                                <div style="font-size:0.88rem; line-height:1.75; border-top:1px solid var(--border-soft); padding-top:10px;">
                                    <div style="display:flex; justify-content:space-between;"><span>Capacity:</span><strong>${minCap} to ${maxCap} guests</strong></div>
                                    <div style="display:flex; justify-content:space-between;"><span>Reservation Fee:</span><strong>${formatPesoJS(totalFee)}</strong></div>
                                    <div style="display:flex; justify-content:space-between;"><span>Minimum Order:</span><strong>${minOrder > 0 ? formatPesoJS(minOrder) : 'None'}</strong></div>
                                </div>
                            </div>
                        `;
                    }
                }

                archNodes.forEach(node => {
                    node.addEventListener('click', function() {
                        selectTableFromArchNode(this);
                    });
                });

                zonePills.forEach(pill => {
                    pill.addEventListener('click', function() {
                        zonePills.forEach(p => p.classList.remove('is-active'));
                        this.classList.add('is-active');
                        const targetZone = this.getAttribute('data-zone-filter');
                        archNodes.forEach(node => {
                            if (targetZone === 'all' || node.getAttribute('data-arch-zone') === targetZone) {
                                node.classList.remove('is-dimmed');
                            } else {
                                node.classList.add('is-dimmed');
                            }
                        });
                    });
                });
            });
            </script>

        <?php elseif ($activeStep === 3): ?>
            <?php
            [$okCap, $errCap, $calcFee, $calcMinOrder, $calcExtraPax] = calculate_table_pricing($selectedTable, (int)$draft['guests']);
            $combinedTotal = round($calcFee + $foodSubtotal, 2);
            $formattedDate = date('M j, Y (D)', strtotime((string)$draft['date']));
            ?>
            <div class="res-grid-equal">
                <div class="res-card">
                    <div>
                        <div class="res-card-head">
                            <h3>Booking Summary</h3>
                            <span class="step-chip">Step 3 of 4</span>
                        </div>

                        <div class="s3-summary-grid">
                            <div class="s3-tile">
                                <div class="s3-tile-icon">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                                </div>
                                <div>
                                    <span class="s3-tile-label">Date &amp; Window</span>
                                    <span class="s3-tile-value"><?= e($formattedDate) ?></span>
                                    <span style="font-size:0.75rem; color:var(--muted-text);"><?= e((string)$draft['time_slot']) ?></span>
                                </div>
                            </div>

                            <div class="s3-tile">
                                <div class="s3-tile-icon">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                                </div>
                                <div>
                                    <span class="s3-tile-label">Party Size</span>
                                    <span class="s3-tile-value"><?= (int)$draft['guests'] ?> Guests</span>
                                    <span style="font-size:0.75rem; color:var(--muted-text);">2-hour dining slot</span>
                                </div>
                            </div>

                            <div class="s3-tile is-wide">
                                <div class="s3-tile-left">
                                    <div class="s3-tile-icon">
                                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                                    </div>
                                    <div>
                                        <span class="s3-tile-label">Reserved Table</span>
                                        <span class="s3-tile-value"><?= e((string)$selectedTable['table_name']) ?> (<?= e((string)$selectedTable['table_code']) ?>)</span>
                                    </div>
                                </div>
                                <a href="?step=2&reset=1" class="s3-change-link">Change Table</a>
                            </div>
                        </div>

                        <div class="s3-receipt-card">
                            <div class="s3-receipt-line">
                                <span>Table Reservation Fee</span>
                                <strong><?= format_peso($calcFee) ?></strong>
                            </div>
                            <div class="s3-receipt-line" style="margin-bottom:0;">
                                <span>Linked Pre-Order Cart <?= $cartItemCount > 0 ? '(' . $cartItemCount . ' item' . ($cartItemCount > 1 ? 's' : '') . ')' : '' ?></span>
                                <strong><?= format_peso($foodSubtotal) ?></strong>
                            </div>
                            <?php if ($calcMinOrder > 0): ?>
                                <div class="s3-receipt-line" style="margin-top:6px; margin-bottom:0; font-size:0.78rem;">
                                    <span>Minimum Food Spend Requirement</span>
                                    <span><?= format_peso($calcMinOrder) ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="s3-receipt-total">
                                <span>Total Estimated Due</span>
                                <strong><?= format_peso($combinedTotal) ?></strong>
                            </div>
                        </div>
                    </div>
                </div>

                <form method="POST" class="res-card">
                    <div>
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="res_action" value="step3_confirm">

                        <div class="res-card-head">
                            <h3>Guest Details &amp; Confirmation</h3>
                            <span class="step-chip">Verified Account</span>
                        </div>

                        <div class="s3-guest-card">
                            <div class="s3-guest-top">
                                <div class="s3-guest-field">
                                    <span>Full Name</span>
                                    <strong><?= e((string)$draft['customer_name']) ?></strong>
                                </div>
                                <div class="s3-guest-field">
                                    <span>Mobile Number</span>
                                    <strong><?= e((string)$draft['customer_phone']) ?></strong>
                                </div>
                                <div class="s3-guest-field" style="grid-column: 1 / -1;">
                                    <span>Email Address</span>
                                    <strong><?= e((string)$draft['customer_email']) ?></strong>
                                </div>
                            </div>
                            <div class="s3-guest-footer">
                                <span>Booking confirmation will be sent here.</span>
                                <a href="/bella-vista-dining/customer/profile.php">Update Profile &rarr;</a>
                            </div>
                        </div>

                        <div class="form-group" style="margin-bottom:14px;">
                            <label style="font-weight:600; color:var(--deep-green); font-size:0.84rem; margin-bottom:6px; display:block;">Special Requests / Occasion Notes <span style="font-weight:400; color:var(--muted-text);">(Optional)</span></label>
                            <textarea name="special_requests" rows="3" placeholder="E.g., Birthday celebration, baby high chair, dietary allergies, senior assistance..."><?= e((string)$draft['special_requests']) ?></textarea>
                        </div>

                        <div class="s3-agree-box">
                            <div class="s3-agree-label">
                                <input type="checkbox" id="bvdTermsCheckbox" name="terms_accepted" value="1" required>
                                <label for="bvdTermsCheckbox" style="margin:0; cursor:pointer; font-weight:500;">
                                    I have reviewed the booking details and agree to the
                                    <button type="button" class="bvd-policy-trigger" id="bvdOpenHousePoliciesBtn">Bella Vista Dining</button>
                                    house policies.
                                </label>
                            </div>
                        </div>
                    </div>

                    <div style="display:flex; gap:12px; margin-top:18px;">
                        <a href="?step=2&reset=1" class="btn btn-outline-green" style="flex:1; padding:12px;">&larr; Back</a>
                        <button type="submit" class="btn btn-primary" style="flex:2; padding:12px;">Confirm Reservation &rarr;</button>
                    </div>
                </form>
            </div>

            <!-- House Policies Popup Modal -->
            <div class="bvd-modal-backdrop" id="bvdHousePoliciesModal" role="dialog" aria-modal="true" aria-labelledby="bvdHousePoliciesTitle" aria-hidden="true">
                <div class="bvd-modal-card">
                    <div class="bvd-modal-head">
                        <h4 id="bvdHousePoliciesTitle">Bella Vista Dining — House Policies</h4>
                        <button type="button" class="bvd-modal-close" id="bvdCloseHousePoliciesX" aria-label="Close House Policies">&times;</button>
                    </div>
                    <div class="bvd-modal-body">
                        <p style="margin-top:0;">Please review our dining and table reservation guidelines before confirming your booking:</p>
                        <ul>
                            <li><strong>Operating Hours:</strong> Open Tuesday to Sunday, 10:00 AM – 10:00 PM (Closed on Mondays). Each reservation covers a <strong>2-hour dining window</strong>.</li>
                            <li><strong>15-Minute Grace Period:</strong> Reserved tables are held for 15 minutes past the scheduled start time. Late arrivals beyond the grace period may result in automatic release of the table.</li>
                            <li><strong>Cancellation &amp; Refund Policy:</strong> Cancellations must be made at least <strong>24 hours</strong> before the scheduled slot. Same-day cancellations for Family or VIP suite bookings may forfeit the reservation fee.</li>
                            <li><strong>Minimum Food Order &amp; Extra Guests:</strong> Standard tables require a ₱1,000 minimum food spend; VIP suites carry additional per-guest charges when exceeding standard room capacity.</li>
                            <li><strong>Outside Food &amp; Conduct:</strong> Outside food and beverages are not allowed inside the dining hall unless approved in advance for special occasions. Please observe proper decorum for all guests and staff.</li>
                        </ul>
                    </div>
                    <div class="bvd-modal-foot">
                        <button type="button" class="btn btn-primary btn-sm" id="bvdCloseHousePoliciesBtn">Close</button>
                    </div>
                </div>
            </div>

            <script>
            document.addEventListener('DOMContentLoaded', function() {
                const openBtn = document.getElementById('bvdOpenHousePoliciesBtn');
                const modal = document.getElementById('bvdHousePoliciesModal');
                const closeX = document.getElementById('bvdCloseHousePoliciesX');
                const closeBtn = document.getElementById('bvdCloseHousePoliciesBtn');

                function openPoliciesModal() {
                    if (!modal) return;
                    modal.classList.add('is-open');
                    modal.setAttribute('aria-hidden', 'false');
                }

                function closePoliciesModal() {
                    if (!modal) return;
                    modal.classList.remove('is-open');
                    modal.setAttribute('aria-hidden', 'true');
                }

                if (openBtn) {
                    openBtn.addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        openPoliciesModal();
                    });
                }

                if (closeX) closeX.addEventListener('click', closePoliciesModal);
                if (closeBtn) closeBtn.addEventListener('click', closePoliciesModal);

                if (modal) {
                    modal.addEventListener('click', function(e) {
                        if (e.target === modal) {
                            closePoliciesModal();
                        }
                    });
                }

                document.addEventListener('keydown', function(e) {
                    if (e.key === 'Escape' && modal && modal.classList.contains('is-open')) {
                        closePoliciesModal();
                    }
                });
            });
            </script>

        <?php else: ?>
            <div class="res-receipt-wrap">
                <?php if ($confirmedRes): ?>
                    <div class="res-receipt-actions-top">
                        <span style="font-size:0.84rem; font-weight:700; color:#183222;">Official Booking Receipt Ready</span>
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <button type="button" onclick="window.print()" class="btn btn-primary btn-sm">&#128424; Print Receipt</button>
                            <button type="button" onclick="downloadResReceipt('printableReservationReceipt', 'Reservation-<?= e((string)$confirmedRes['reference_code']) ?>.html')" class="btn btn-gold btn-sm">&#11015; Download Receipt</button>
                        </div>
                    </div>

                    <div id="printableReservationReceipt" class="res-official-paper">
                        <div class="res-paper-head">
                            <h3>Bella Vista Dining</h3>
                            <div style="font-size:0.8rem; color:#5C685E; line-height:1.5;">
                                Beside SM City Sto. Tomas, San Roque, Santo Tomas, Batangas<br>
                                Tel: +63 917 555 0198 &bull; Email: reservations@bellavista.ph
                            </div>
                            <div class="res-paper-tag">Official Table Reservation Receipt</div>
                        </div>

                        <div class="res-ref-banner">
                            <div>
                                <span style="display:block; font-size:0.7rem; text-transform:uppercase; letter-spacing:1px; color:#667368;">Reservation Reference</span>
                                <strong style="font-size:1.35rem; color:#1E3F2B; letter-spacing:1.5px;"><?= e((string)$confirmedRes['reference_code']) ?></strong>
                            </div>
                            <span class="bvd-badge" style="background:#E7F2EC; color:#102C20; border:1px solid #2E6F4E; font-size:0.78rem; padding:4px 12px;">
                                <?= e((string)$confirmedRes['status']) ?>
                            </span>
                        </div>

                        <div class="res-line-row"><span>Guest Name</span><strong><?= e((string)$confirmedRes['customer_name']) ?></strong></div>
                        <div class="res-line-row"><span>Contact Email</span><strong><?= e((string)$confirmedRes['customer_email']) ?></strong></div>
                        <div class="res-line-row"><span>Assigned Table</span><strong><?= e((string)$confirmedRes['table_name']) ?> (<?= e((string)$confirmedRes['table_code']) ?>)</strong></div>
                        <div class="res-line-row"><span>Party Size</span><strong><?= (int)$confirmedRes['guest_count'] ?> Guests</strong></div>
                        <div class="res-line-row"><span>Reservation Date</span><strong><?= e(date('F j, Y (l)', strtotime((string)$confirmedRes['reservation_date']))) ?></strong></div>
                        <div class="res-line-row"><span>Dining Time Slot</span><strong><?= e((string)$confirmedRes['time_slot']) ?></strong></div>
                        <?php if ((float)$confirmedRes['min_order_required'] > 0): ?>
                            <div class="res-line-row"><span>Minimum Consumable Food Order</span><strong><?= format_peso((float)$confirmedRes['min_order_required']) ?></strong></div>
                        <?php endif; ?>

                        <div class="res-total-box">
                            <span>RESERVATION FEE</span>
                            <span><?= format_peso((float)$confirmedRes['reservation_fee']) ?></span>
                        </div>

                        <div class="res-paper-footer">
                            Please present this receipt upon arrival at the reception desk.<br>
                            15-minute grace period applies &bull; Thank you for choosing <strong>Bella Vista Dining</strong>.
                        </div>
                    </div>

                    <div class="ticket-feedback-banner" style="margin-top:16px;">
                        <div>
                            <strong>Receipt Issued — Share Your Feedback</strong>
                            <span>Rate your reservation &amp; dining experience using receipt <strong><?= e((string)$confirmedRes['reference_code']) ?></strong>.</span>
                        </div>
                        <a href="/bella-vista-dining/feedback.php?ref=<?= urlencode((string)$confirmedRes['reference_code']) ?>" class="btn btn-gold btn-sm" style="white-space:nowrap;">Rate &amp; Feedback &rarr;</a>
                    </div>

                    <div class="ticket-actions" style="margin-top:12px;">
                        <a href="/bella-vista-dining/menu.php" class="btn btn-primary" style="text-align:center;">Order Food Now</a>
                        <a href="/bella-vista-dining/feedback.php?ref=<?= urlencode((string)$confirmedRes['reference_code']) ?>" class="btn btn-gold" style="text-align:center;">Leave Feedback</a>
                        <a href="/bella-vista-dining/customer/my-reservations.php" class="btn btn-outline-green" style="text-align:center;">My Reservations</a>
                    </div>

                    <script>
                    function downloadResReceipt(elId, filename) {
                        const el = document.getElementById(elId);
                        if (!el) return;
                        const doc = `<!DOCTYPE html><html><head><meta charset="UTF-8"><title>${filename}</title>
                        <style>
                            body { font-family: 'Segoe UI', Arial, sans-serif; background: #F5F2EB; padding: 28px; color: #1A241C; }
                            .res-official-paper { max-width: 620px; margin: 0 auto; background: #FFFFFF; border: 1px solid #CFC5AF; border-top: 6px solid #1E3F2B; border-bottom: 6px solid #1E3F2B; padding: 32px; }
                            .res-paper-head { text-align: center; padding-bottom: 16px; border-bottom: 2px dashed #CFC5AF; margin-bottom: 18px; }
                            .res-paper-head h3 { margin: 0 0 4px; color: #162E1F; letter-spacing: 1px; }
                            .res-paper-tag { display: inline-block; margin-top: 10px; padding: 4px 14px; background: #F5EFE2; border: 1px solid #C5A467; font-size: 12px; font-weight: bold; letter-spacing: 1.5px; }
                            .res-ref-banner { display: flex; justify-content: space-between; align-items: center; background: #FAF7EF; border: 1px solid #DFD5BF; padding: 12px 16px; margin-bottom: 18px; }
                            .res-line-row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px dashed #E5DEC9; font-size: 14px; }
                            .res-total-box { margin-top: 16px; padding: 12px 0; border-top: 2px solid #183222; border-bottom: 2px solid #183222; display: flex; justify-content: space-between; font-size: 16px; font-weight: bold; }
                            .res-paper-footer { margin-top: 20px; padding-top: 14px; border-top: 2px dashed #CFC5AF; text-align: center; font-size: 12px; color: #667368; line-height: 1.6; }
                        </style></head><body>${el.outerHTML}</body></html>`;
                        const blob = new Blob([doc], { type: 'text/html;charset=utf-8' });
                        const url = URL.createObjectURL(blob);
                        const a = document.createElement('a');
                        a.href = url;
                        a.download = filename;
                        document.body.appendChild(a);
                        a.click();
                        document.body.removeChild(a);
                        URL.revokeObjectURL(url);
                    }
                    </script>
                <?php else: ?>
                    <div class="res-card" style="text-align:center; padding:24px;">
                        <p style="color:var(--muted-text); margin-bottom:14px;">No active reservation receipt selected.</p>
                        <a href="/bella-vista-dining/customer/my-reservations.php" class="btn btn-primary">View My Reservations</a>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
