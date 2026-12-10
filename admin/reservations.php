<?php
// File: admin/reservations.php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin_layout.php';

require_role(['admin']);

// Handle POST Actions: Update Status or Create New Reservation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? null)) {
    $action = (string)($_POST['action'] ?? 'update_status');

    if ($action === 'create_reservation') {
        $custName  = trim((string)($_POST['customer_name'] ?? ''));
        $custEmail = trim((string)($_POST['customer_email'] ?? ''));
        $custPhone = trim((string)($_POST['customer_phone'] ?? ''));
        $tableId   = (int)($_POST['table_id'] ?? 0);
        $resDate   = trim((string)($_POST['reservation_date'] ?? ''));
        $timeSlot  = trim((string)($_POST['time_slot'] ?? ''));
        $guests    = max(1, (int)($_POST['party_size'] ?? 2));
        $notes     = trim((string)($_POST['special_requests'] ?? ''));

        if ($custName === '' || $tableId <= 0 || $resDate === '' || $timeSlot === '') {
            set_flash('error', 'Please fill in Guest Name, Table, Date, and Time Slot.');
        } else {
            // Check for double booking on same table/date/slot
            $chk = $pdo->prepare("
                SELECT COUNT(*) FROM reservations
                WHERE table_id = :tid AND reservation_date = :rdate AND time_slot = :tslot
                  AND status IN ('Pending', 'Confirmed')
            ");
            $chk->execute([':tid' => $tableId, ':rdate' => $resDate, ':tslot' => $timeSlot]);

            if ((int)$chk->fetchColumn() > 0) {
                set_flash('error', 'That table is already booked for the selected date and time slot.');
            } else {
                $refCode = 'RES-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
                $ins = $pdo->prepare("
                    INSERT INTO reservations
                        (reference_code, customer_name, customer_email, customer_phone, table_id, reservation_date, time_slot, guest_count, special_requests, status)
                    VALUES
                        (:ref, :cname, :cemail, :cphone, :tid, :rdate, :tslot, :gcount, :notes, 'Confirmed')
                ");
                $ins->execute([
                    ':ref'    => $refCode,
                    ':cname'  => $custName,
                    ':cemail' => $custEmail,
                    ':cphone' => $custPhone,
                    ':tid'    => $tableId,
                    ':rdate'  => $resDate,
                    ':tslot'  => $timeSlot,
                    ':gcount' => $guests,
                    ':notes'  => $notes,
                ]);
                set_flash('success', "Reservation {$refCode} created and confirmed for {$custName}.");
            }
        }
        header('Location: /bella-vista-dining/admin/reservations.php');
        exit;
    }

    // Default: Status Update (Confirm / Cancel / Complete)
    $resId = (int)($_POST['reservation_id'] ?? 0);
    $newStatus = (string)($_POST['status'] ?? '');
    $allowedStatuses = ['Pending', 'Confirmed', 'Cancelled', 'Completed'];

    if ($resId > 0 && in_array($newStatus, $allowedStatuses, true)) {
        $pdo->prepare("UPDATE reservations SET status = :st WHERE reservation_id = :id")
            ->execute([':st' => $newStatus, ':id' => $resId]);
        set_flash('success', "Reservation status updated to {$newStatus}.");
    }
    header('Location: /bella-vista-dining/admin/reservations.php' . (!empty($_POST['current_date']) ? '?date=' . urlencode((string)$_POST['current_date']) : ''));
    exit;
}

// Get Filters (Supports ?date=today from Dashboard KPI click)
$filterDate   = trim((string)($_GET['date'] ?? ''));
if (strtolower($filterDate) === 'today') {
    $filterDate = date('Y-m-d');
}
$filterStatus = (string)($_GET['status'] ?? 'all');
$filterTable  = (int)($_GET['table_id'] ?? 0);
$search       = trim((string)($_GET['search'] ?? ''));

// Fetch all tables for dropdowns (using min_capacity and max_capacity)
$tables = $pdo->query("SELECT table_id, table_code, min_capacity, max_capacity FROM tables ORDER BY table_code ASC")->fetchAll();

// Build Query
$sql = "
    SELECT r.*, t.table_code 
    FROM reservations r 
    JOIN tables t ON r.table_id = t.table_id 
    WHERE 1=1
";
$params = [];

if ($filterDate !== '') {
    $sql .= " AND r.reservation_date = :date";
    $params[':date'] = $filterDate;
}
if ($filterStatus !== 'all') {
    $sql .= " AND r.status = :status";
    $params[':status'] = $filterStatus;
}
if ($filterTable > 0) {
    $sql .= " AND r.table_id = :tid";
    $params[':tid'] = $filterTable;
}
if ($search !== '') {
    $sql .= " AND (r.customer_name LIKE :search OR r.reference_code LIKE :search)";
    $params[':search'] = '%' . $search . '%';
}

$sql .= " ORDER BY r.reservation_date DESC, r.time_slot ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reservations = $stmt->fetchAll();

// Get total reservations for today (KPI)
$todayStmt = $pdo->query("SELECT COUNT(*) FROM reservations WHERE reservation_date = CURDATE() AND status IN ('Pending', 'Confirmed')");
$todayTotal = (int)$todayStmt->fetchColumn();

// Calendar Data (Highlighting dates with bookings)
$calStmt = $pdo->query("SELECT reservation_date, COUNT(*) as cnt FROM reservations WHERE status IN ('Pending', 'Confirmed') GROUP BY reservation_date");
$bookingCounts = [];
foreach ($calStmt->fetchAll() as $row) {
    $bookingCounts[$row['reservation_date']] = (int)$row['cnt'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reservations Management | Bella Vista Admin</title>
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/admin.css?v=<?= time() ?>">
    <style>
        .filter-form { display: flex; gap: 12px; margin-bottom: 24px; align-items: center; flex-wrap: wrap; }
        .filter-form select, .filter-form input {
            padding: 11px 14px; border: 1px solid var(--border-soft); border-radius: 10px;
            font-family: inherit; font-size: 0.9rem; background: rgba(255, 255, 255, 0.95);
            color: var(--text-dark); outline: none;
        }
        .filter-form select { min-width: 150px; cursor: pointer; }
        .filter-form input { flex: 1; min-width: 210px; }

        .btn-new {
            background: var(--green-900); color: #fff; padding: 11px 18px; border-radius: 10px;
            text-decoration: none; font-weight: 600; font-size: 0.9rem; display: inline-flex; align-items: center;
            gap: 8px; border: none; cursor: pointer; white-space: nowrap; transition: 0.2s;
        }
        .btn-new:hover { background: var(--green-800); }

        .btn-reset {
            background: rgba(255, 255, 255, 0.9); color: var(--text-muted); padding: 11px 14px;
            border-radius: 10px; text-decoration: none; font-weight: 600; font-size: 0.85rem;
            border: 1px solid var(--border-soft); white-space: nowrap;
        }
        .btn-reset:hover { color: var(--text-dark); border-color: var(--gold-500); }

        .content-grid { display: grid; grid-template-columns: 330px 1fr; gap: 24px; align-items: start; }
        @media (max-width: 1024px) { .content-grid { grid-template-columns: 1fr; } }
        .left-col { display: flex; flex-direction: column; gap: 22px; }

        .cal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; font-weight: 700; font-size: 1.25rem; color: var(--text-dark); font-family: 'Cormorant Garamond', serif; }
        .cal-nav-btn { width: 28px; height: 28px; border-radius: 50%; border: 1px solid var(--border-soft); background: #FAF7EF; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; font-size: 0.85rem; color: var(--text-dark); }
        .cal-nav-btn:hover { border-color: var(--gold-500); }
        .cal-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 5px; text-align: center; font-size: 0.85rem; }
        .cal-day-name { color: var(--text-muted); font-weight: 700; font-size: 0.76rem; margin-bottom: 8px; }
        .cal-day {
            padding: 8px 0; border-radius: 50%; cursor: pointer; position: relative; transition: 0.2s;
            display: flex; align-items: center; justify-content: center; height: 36px; font-weight: 500;
        }
        .cal-day:hover { background: #F0ECE1; }
        .cal-day.is-selected { background: var(--green-900); color: #fff; font-weight: 700; }
        .cal-day.has-booking::after {
            content: ''; position: absolute; bottom: 4px; left: 50%; transform: translateX(-50%);
            width: 5px; height: 5px; background: var(--gold-500); border-radius: 50%;
        }
        .cal-day.is-selected.has-booking::after { background: #fff; }
        .cal-footer { text-align: center; margin-top: 16px; font-size: 0.82rem; color: var(--text-muted); }

        .kpi-card h3 { margin: 0 0 8px 0; font-size: 0.95rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.6px; }
        .kpi-card .num { font-size: 2.8rem; font-weight: 700; line-height: 1; margin-bottom: 8px; font-family: 'Cormorant Garamond', serif; color: var(--text-dark); }
        .kpi-card p { margin: 0; font-size: 0.85rem; color: var(--text-muted); }

        .table-card {
            background: rgba(255, 255, 255, 0.94); backdrop-filter: blur(8px);
            border: 1px solid var(--border-soft); border-radius: 16px; overflow: hidden;
            box-shadow: 0 4px 16px rgba(24, 46, 34, 0.04);
        }

        .status-pill { display: inline-block; padding: 5px 13px; border-radius: 999px; font-size: 0.76rem; font-weight: 700; }
        .status-Confirmed { background: #E3F2E1; color: #1B6538; border: 1px solid #B7E0C7; }
        .status-Pending { background: #FDF1DD; color: #9E6B1E; border: 1px solid #F1D7A8; }
        .status-Cancelled { background: #FBEAEA; color: #9E2A2A; border: 1px solid #ECC0C0; }
        .status-Completed { background: #E6ECE9; color: #384940; border: 1px solid #CBD5D0; }

        .action-btns { display: flex; gap: 6px; flex-wrap: wrap; }
        .btn-action {
            padding: 6px 13px; border-radius: 999px; font-size: 0.78rem; font-weight: 600;
            text-decoration: none; border: 1px solid var(--border-soft); background: #FFFFFF;
            color: var(--text-dark); cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center;
        }
        .btn-action:hover { background: #FAF7EF; border-color: var(--gold-500); }
        .btn-confirm { background: #E6F4EC; color: #1B6538; border: 1px solid #B7E0C7; }
        .btn-confirm:hover { background: #D4ECDF; }
        .btn-cancel { background: #FBEAEA; color: #9E2A2A; border: 1px solid #ECC0C0; }
        .btn-cancel:hover { background: #F6D8D8; }

        .welcome-banner {
            background: rgba(255, 255, 255, 0.90); padding: 22px 26px; border-radius: 14px;
            margin-top: 22px; display: flex; justify-content: space-between; align-items: center;
            border: 1px solid var(--border-soft);
        }
        .welcome-banner h4 { margin: 0 0 6px 0; font-family: 'Cormorant Garamond', serif; font-size: 1.5rem; color: var(--text-dark); }
        .welcome-banner p { margin: 0; font-size: 0.88rem; color: var(--text-muted); }

        .bvd-modal-backdrop {
            position: fixed; inset: 0; background: rgba(16, 30, 22, 0.65);
            backdrop-filter: blur(4px); display: none; align-items: center;
            justify-content: center; z-index: 9999; padding: 18px;
        }
        .bvd-modal-backdrop.is-open { display: flex; }
        .bvd-modal-box {
            width: 100%; max-width: 480px; background: #FFFFFF;
            border: 1.5px solid var(--gold-500); border-radius: 18px; padding: 26px 28px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.25);
        }
        .bvd-modal-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 14px; }
        .bvd-modal-field { display: flex; flex-direction: column; gap: 5px; font-size: 0.84rem; font-weight: 600; }
        .bvd-modal-field input, .bvd-modal-field select, .bvd-modal-field textarea {
            padding: 10px 12px; border: 1px solid var(--border-soft); border-radius: 8px; font-family: inherit; font-size: 0.88rem;
        }
        .detail-row { display: flex; justify-content: space-between; padding: 7px 0; border-bottom: 1px dashed #E2DAC8; font-size: 0.88rem; }
        .detail-row:last-child { border-bottom: none; }
    </style>
</head>
<body class="bvd-admin-body">

<?php render_admin_sidebar('reservations'); ?>

<main class="bvd-admin-main">
    <div class="page-header">
        <div class="page-title">
            <span>BOOKING OPERATIONS</span>
            <h1>Reservation Management</h1>
        </div>
    </div>

    <?php render_flash_messages(); ?>

    <form method="GET" class="filter-form" id="resFilterForm">
        <input type="hidden" name="date" id="filterDate" value="<?= e($filterDate) ?>">

        <select name="status" onchange="this.form.submit()">
            <option value="all">All Status</option>
            <option value="Confirmed" <?= $filterStatus === 'Confirmed' ? 'selected' : '' ?>>Confirmed</option>
            <option value="Pending" <?= $filterStatus === 'Pending' ? 'selected' : '' ?>>Pending</option>
            <option value="Cancelled" <?= $filterStatus === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
            <option value="Completed" <?= $filterStatus === 'Completed' ? 'selected' : '' ?>>Completed</option>
        </select>

        <select name="table_id" onchange="this.form.submit()">
            <option value="0">All Tables</option>
            <?php foreach ($tables as $t): ?>
                <option value="<?= (int)$t['table_id'] ?>" <?= $filterTable === (int)$t['table_id'] ? 'selected' : '' ?>>
                    <?= e((string)$t['table_code']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <input type="text" name="search" placeholder="Search Guest Name or Ref Code..." value="<?= e($search) ?>">

        <button type="submit" class="btn-action" style="padding:11px 16px; border-radius:10px;">Search</button>

        <?php if ($filterDate !== '' || $filterStatus !== 'all' || $filterTable > 0 || $search !== ''): ?>
            <a href="/bella-vista-dining/admin/reservations.php" class="btn-reset">Clear Filters</a>
        <?php endif; ?>

        <button type="button" class="btn-new" id="openNewResModalBtn">
            <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
            New Reservation
        </button>
    </form>

    <div class="content-grid">
        <div class="left-col">
            <div class="card">
                <div class="cal-header">
                    <span id="calMonth">Month Year</span>
                    <div style="display:flex; gap:8px;">
                        <button type="button" class="cal-nav-btn" onclick="changeMonth(-1)">&lt;</button>
                        <button type="button" class="cal-nav-btn" onclick="changeMonth(1)">&gt;</button>
                    </div>
                </div>
                <div class="cal-grid" id="calGrid"></div>
                <div class="cal-footer" id="calFooter">Today</div>
            </div>

            <div class="card kpi-card">
                <h3>Today's Reservations</h3>
                <div class="num"><?= $todayTotal ?></div>
                <p>Active bookings scheduled for <?= date('M d, Y') ?>.</p>
            </div>
        </div>

        <div>
            <div class="table-card">
                <div style="overflow-x:auto;">
                    <table class="bvd-table">
                        <thead>
                            <tr>
                                <th>Ref &amp; Date</th>
                                <th>Time</th>
                                <th>Guest Name</th>
                                <th>Table</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($reservations)): ?>
                                <tr><td colspan="6" style="text-align:center; padding:32px; color:var(--text-muted);">No reservations found for the selected filters.</td></tr>
                            <?php else: ?>
                                <?php foreach ($reservations as $r): ?>
                                    <tr>
                                        <td>
                                            <strong><?= e((string)$r['reference_code']) ?></strong><br>
                                            <small style="color:var(--text-muted);"><?= date('M d, Y', strtotime((string)$r['reservation_date'])) ?></small>
                                        </td>
                                        <td><?= e(explode(' – ', (string)$r['time_slot'])[0]) ?></td>
                                        <td>
                                            <strong><?= e((string)$r['customer_name']) ?></strong><br>
                                            <small style="color:var(--text-muted);"><?= (int)($r['guest_count'] ?? 1) ?> Guests</small>
                                        </td>
                                        <td><strong><?= e((string)$r['table_code']) ?></strong></td>
                                        <td><span class="status-pill status-<?= e((string)$r['status']) ?>"><?= e((string)$r['status']) ?></span></td>
                                        <td>
                                            <div class="action-btns">
                                                <button type="button"
                                                        class="btn-action view-res-btn"
                                                        data-ref="<?= e((string)$r['reference_code']) ?>"
                                                        data-guest="<?= e((string)$r['customer_name']) ?>"
                                                        data-email="<?= e((string)($r['customer_email'] ?? 'N/A')) ?>"
                                                        data-phone="<?= e((string)($r['customer_phone'] ?? 'N/A')) ?>"
                                                        data-table="<?= e((string)$r['table_code']) ?>"
                                                        data-date="<?= date('M d, Y', strtotime((string)$r['reservation_date'])) ?>"
                                                        data-slot="<?= e((string)$r['time_slot']) ?>"
                                                        data-guests="<?= (int)($r['guest_count'] ?? 1) ?>"
                                                        data-status="<?= e((string)$r['status']) ?>"
                                                        data-notes="<?= e((string)($r['special_requests'] ?? 'None')) ?>">
                                                    View
                                                </button>

                                                <?php if ($r['status'] === 'Pending'): ?>
                                                    <form method="POST" style="margin:0;">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="reservation_id" value="<?= (int)$r['reservation_id'] ?>">
                                                        <input type="hidden" name="status" value="Confirmed">
                                                        <input type="hidden" name="current_date" value="<?= e($filterDate) ?>">
                                                        <button type="submit" class="btn-action btn-confirm">Confirm</button>
                                                    </form>
                                                <?php endif; ?>

                                                <?php if ($r['status'] !== 'Cancelled' && $r['status'] !== 'Completed'): ?>
                                                    <form method="POST" style="margin:0;" onsubmit="return confirm('Are you sure you want to cancel this reservation?');">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="reservation_id" value="<?= (int)$r['reservation_id'] ?>">
                                                        <input type="hidden" name="status" value="Cancelled">
                                                        <input type="hidden" name="current_date" value="<?= e($filterDate) ?>">
                                                        <button type="submit" class="btn-action btn-cancel">Cancel</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div style="margin-top:14px; font-size:0.84rem; color:var(--text-muted);">
                Showing <strong><?= count($reservations) ?></strong> reservation(s)
                <?= $filterDate !== '' ? ' for <strong>' . date('M d, Y', strtotime($filterDate)) . '</strong>' : '' ?>
            </div>

            <div class="welcome-banner">
                <div>
                    <h4>Every guest deserves a warm welcome.</h4>
                    <p>Review special requests and table setups before your guests arrive.</p>
                </div>
                <div style="opacity:0.22;">
                    <svg width="46" height="46" fill="none" stroke="#1c2d23" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path></svg>
                </div>
            </div>
        </div>
    </div>
</main>

<div class="bvd-modal-backdrop" id="viewResModal">
    <div class="bvd-modal-box">
        <span style="font-size:0.72rem; font-weight:800; letter-spacing:0.12em; text-transform:uppercase; color:#2E5A3C;">Reservation Details</span>
        <h2 style="margin:4px 0 12px; font-family:'Cormorant Garamond', serif; font-size:1.85rem; color:var(--text-dark);" id="vrRef">RES-0000</h2>
        <div style="background:#FAF7EF; border:1px solid #E5DEC9; border-radius:12px; padding:14px 16px; margin-bottom:18px;">
            <div class="detail-row"><span style="color:var(--text-muted);">Guest Name:</span><strong id="vrGuest"></strong></div>
            <div class="detail-row"><span style="color:var(--text-muted);">Email:</span><strong id="vrEmail"></strong></div>
            <div class="detail-row"><span style="color:var(--text-muted);">Phone:</span><strong id="vrPhone"></strong></div>
            <div class="detail-row"><span style="color:var(--text-muted);">Table:</span><strong id="vrTable"></strong></div>
            <div class="detail-row"><span style="color:var(--text-muted);">Date &amp; Time:</span><strong id="vrDateTime"></strong></div>
            <div class="detail-row"><span style="color:var(--text-muted);">Party Size:</span><strong id="vrGuests"></strong></div>
            <div class="detail-row"><span style="color:var(--text-muted);">Status:</span><strong id="vrStatus"></strong></div>
            <div class="detail-row"><span style="color:var(--text-muted);">Special Requests:</span><strong id="vrNotes"></strong></div>
        </div>
        <button type="button" id="closeViewResModalBtn" class="btn-new" style="width:100%; justify-content:center;">Close Details</button>
    </div>
</div>

<div class="bvd-modal-backdrop" id="newResModal">
    <div class="bvd-modal-box">
        <span style="font-size:0.72rem; font-weight:800; letter-spacing:0.12em; text-transform:uppercase; color:#B07D29;">Admin Booking Entry</span>
        <h2 style="margin:4px 0 6px; font-family:'Cormorant Garamond', serif; font-size:1.85rem; color:var(--text-dark);">New Reservation</h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="create_reservation">
            <div class="bvd-modal-grid">
                <div class="bvd-modal-field" style="grid-column: span 2;">
                    <label>Guest Full Name *</label>
                    <input type="text" name="customer_name" required placeholder="e.g., Maria Santos">
                </div>
                <div class="bvd-modal-field">
                    <label>Phone Number</label>
                    <input type="text" name="customer_phone" placeholder="09XX-XXX-XXXX">
                </div>
                <div class="bvd-modal-field">
                    <label>Email Address</label>
                    <input type="email" name="customer_email" placeholder="guest@email.com">
                </div>
                <div class="bvd-modal-field">
                    <label>Select Table *</label>
                    <select name="table_id" required>
                        <?php foreach ($tables as $tb): ?>
                            <option value="<?= (int)$tb['table_id'] ?>">
                                <?= e((string)$tb['table_code']) ?> (<?= (int)$tb['min_capacity'] ?>&ndash;<?= (int)$tb['max_capacity'] ?> pax)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="bvd-modal-field">
                    <label>Party Size *</label>
                    <input type="number" name="party_size" min="1" max="20" value="2" required>
                </div>
                <div class="bvd-modal-field">
                    <label>Date *</label>
                    <input type="date" name="reservation_date" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="bvd-modal-field">
                    <label>Time Slot *</label>
                    <select name="time_slot" required>
                        <option value="11:00 AM – 01:00 PM">11:00 AM – 01:00 PM</option>
                        <option value="01:30 PM – 03:30 PM">01:30 PM – 03:30 PM</option>
                        <option value="05:30 PM – 07:30 PM">05:30 PM – 07:30 PM</option>
                        <option value="08:00 PM – 10:00 PM">08:00 PM – 10:00 PM</option>
                    </select>
                </div>
                <div class="bvd-modal-field" style="grid-column: span 2;">
                    <label>Special Requests</label>
                    <input type="text" name="special_requests" placeholder="Birthday setup, window seat, allergies...">
                </div>
            </div>
            <div style="display:flex; gap:10px; margin-top:18px;">
                <button type="submit" class="btn-new" style="flex:1; justify-content:center;">Save Reservation</button>
                <button type="button" id="closeNewResModalBtn" class="btn-action" style="padding:11px 18px; border-radius:10px;">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
    const selectedDate = "<?= e($filterDate) ?>";
    const initBaseDate = selectedDate ? new Date(selectedDate + 'T00:00:00') : new Date();
    let currentMonth = initBaseDate.getMonth();
    let currentYear  = initBaseDate.getFullYear();
    const bookedDates = <?= json_encode($bookingCounts) ?>;

    function renderCalendar() {
        const firstDay = new Date(currentYear, currentMonth, 1).getDay();
        const daysInMonth = new Date(currentYear, currentMonth + 1, 0).getDate();

        const monthNames = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
        document.getElementById('calMonth').textContent = `${monthNames[currentMonth]} ${currentYear}`;
        document.getElementById('calFooter').textContent = `Today - ${monthNames[new Date().getMonth()]} ${new Date().getDate()}, ${new Date().getFullYear()}`;

        let gridHtml = '';
        const days = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];
        days.forEach(d => gridHtml += `<div class="cal-day-name">${d}</div>`);

        for (let i = 0; i < firstDay; i++) {
            gridHtml += `<div></div>`;
        }

        for (let i = 1; i <= daysInMonth; i++) {
            const dateStr = `${currentYear}-${String(currentMonth + 1).padStart(2, '0')}-${String(i).padStart(2, '0')}`;
            const hasBooking = bookedDates[dateStr] ? 'has-booking' : '';
            const isSelected = (dateStr === selectedDate) ? 'is-selected' : '';

            gridHtml += `<div class="cal-day ${hasBooking} ${isSelected}" onclick="selectDate('${dateStr}')" title="${bookedDates[dateStr] ? bookedDates[dateStr] + ' booking(s)' : 'No bookings'}">${i}</div>`;
        }

        document.getElementById('calGrid').innerHTML = gridHtml;
    }

    function changeMonth(dir) {
        currentMonth += dir;
        if (currentMonth < 0) { currentMonth = 11; currentYear--; }
        if (currentMonth > 11) { currentMonth = 0; currentYear++; }
        renderCalendar();
    }

    function selectDate(dateStr) {
        const input = document.getElementById('filterDate');
        input.value = (input.value === dateStr) ? '' : dateStr;
        document.getElementById('resFilterForm').submit();
    }

    const viewResModal = document.getElementById('viewResModal');
    document.querySelectorAll('.view-res-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('vrRef').textContent      = this.dataset.ref;
            document.getElementById('vrGuest').textContent    = this.dataset.guest;
            document.getElementById('vrEmail').textContent    = this.dataset.email;
            document.getElementById('vrPhone').textContent    = this.dataset.phone;
            document.getElementById('vrTable').textContent    = this.dataset.table;
            document.getElementById('vrDateTime').textContent = `${this.dataset.date} (${this.dataset.slot})`;
            document.getElementById('vrGuests').textContent   = `${this.dataset.guests} Guests`;
            document.getElementById('vrStatus').textContent   = this.dataset.status;
            document.getElementById('vrNotes').textContent    = this.dataset.notes || 'None';
            viewResModal.classList.add('is-open');
        });
    });
    document.getElementById('closeViewResModalBtn')?.addEventListener('click', () => viewResModal.classList.remove('is-open'));

    const newResModal = document.getElementById('newResModal');
    document.getElementById('openNewResModalBtn')?.addEventListener('click', () => newResModal.classList.add('is-open'));
    document.getElementById('closeNewResModalBtn')?.addEventListener('click', () => newResModal.classList.remove('is-open'));

    renderCalendar();
</script>
</body>
</html>