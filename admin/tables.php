<?php
// File: admin/tables.php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin_layout.php';

require_role(['admin']);

try {
    $colCheck = $pdo->query("SHOW COLUMNS FROM tables LIKE 'image_url'")->fetch();
    if (!$colCheck) {
        $pdo->exec("ALTER TABLE tables ADD COLUMN image_url VARCHAR(255) NULL AFTER status");
    }
} catch (Throwable $e) {}

function upload_table_photo(array $file): ?string {
    if (empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        return null;
    }
    $dir = __DIR__ . '/../assets/images/tables';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $newName = 'tbl_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
    if (move_uploaded_file($file['tmp_name'], $dir . '/' . $newName)) {
        return '/bella-vista-dining/assets/images/tables/' . $newName;
    }
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? null)) {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'add_table') {
        $code     = strtoupper(clean_text($_POST['table_code'] ?? ''));
        $name     = clean_text($_POST['table_name'] ?? '');
        $zone     = (string)($_POST['zone_type'] ?? 'standard');
        $minCap   = max(1, (int)($_POST['min_capacity'] ?? 2));
        $maxCap   = max($minCap, (int)($_POST['max_capacity'] ?? 4));
        $fee      = max(0.0, (float)($_POST['reservation_fee'] ?? 0));
        $minOrder = max(0.0, (float)($_POST['min_order_amount'] ?? 0));
        $status   = (string)($_POST['status'] ?? 'Available');
        $imgPath  = upload_table_photo($_FILES['table_photo'] ?? []);

        if ($code === '' || $name === '') {
            set_flash('error', 'Table code and name are required.');
        } else {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO tables (table_code, table_name, zone_type, min_capacity, max_capacity, reservation_fee, min_order_amount, status, image_url)
                    VALUES (:c, :n, :z, :minc, :maxc, :fee, :mino, :st, :img)
                ");
                $stmt->execute([
                    ':c'    => $code,
                    ':n'    => $name,
                    ':z'    => $zone,
                    ':minc' => $minCap,
                    ':maxc' => $maxCap,
                    ':fee'  => $fee,
                    ':mino' => $minOrder,
                    ':st'   => $status,
                    ':img'  => $imgPath,
                ]);
                set_flash('success', "Table {$code} added successfully.");
            } catch (Throwable $e) {
                set_flash('error', 'Unable to add table: ' . $e->getMessage());
            }
        }
        header('Location: /bella-vista-dining/admin/tables.php');
        exit;
    }

    if ($action === 'edit_table') {
        $tid      = (int)($_POST['table_id'] ?? 0);
        $code     = strtoupper(clean_text($_POST['table_code'] ?? ''));
        $name     = clean_text($_POST['table_name'] ?? '');
        $zone     = (string)($_POST['zone_type'] ?? 'standard');
        $minCap   = max(1, (int)($_POST['min_capacity'] ?? 2));
        $maxCap   = max($minCap, (int)($_POST['max_capacity'] ?? 4));
        $fee      = max(0.0, (float)($_POST['reservation_fee'] ?? 0));
        $minOrder = max(0.0, (float)($_POST['min_order_amount'] ?? 0));
        $status   = (string)($_POST['status'] ?? 'Available');
        $newImg   = upload_table_photo($_FILES['table_photo'] ?? []);

        if ($tid > 0 && $code !== '' && $name !== '') {
            if ($newImg) {
                $pdo->prepare("
                    UPDATE tables
                    SET table_code = :c, table_name = :n, zone_type = :z, min_capacity = :minc, max_capacity = :maxc,
                        reservation_fee = :fee, min_order_amount = :mino, status = :st, image_url = :img
                    WHERE table_id = :tid
                ")->execute([
                    ':c' => $code, ':n' => $name, ':z' => $zone, ':minc' => $minCap, ':maxc' => $maxCap,
                    ':fee' => $fee, ':mino' => $minOrder, ':st' => $status, ':img' => $newImg, ':tid' => $tid,
                ]);
            } else {
                $pdo->prepare("
                    UPDATE tables
                    SET table_code = :c, table_name = :n, zone_type = :z, min_capacity = :minc, max_capacity = :maxc,
                        reservation_fee = :fee, min_order_amount = :mino, status = :st
                    WHERE table_id = :tid
                ")->execute([
                    ':c' => $code, ':n' => $name, ':z' => $zone, ':minc' => $minCap, ':maxc' => $maxCap,
                    ':fee' => $fee, ':mino' => $minOrder, ':st' => $status, ':tid' => $tid,
                ]);
            }
            set_flash('success', "Table {$code} updated.");
        }
        header('Location: /bella-vista-dining/admin/tables.php');
        exit;
    }

    if ($action === 'quick_status') {
        $tid    = (int)($_POST['table_id'] ?? 0);
        $status = (string)($_POST['status'] ?? 'Available');
        if ($tid > 0 && in_array($status, ['Available', 'Reserved', 'Occupied', 'Clean-up'], true)) {
            $pdo->prepare("UPDATE tables SET status = :st WHERE table_id = :tid")
                ->execute([':st' => $status, ':tid' => $tid]);
            set_flash('success', "Table status updated to {$status}.");
        }
        header('Location: /bella-vista-dining/admin/tables.php');
        exit;
    }

    if ($action === 'delete_table') {
        $tid = (int)($_POST['table_id'] ?? 0);
        if ($tid > 0) {
            try {
                $pdo->prepare("DELETE FROM tables WHERE table_id = :tid")->execute([':tid' => $tid]);
                set_flash('success', 'Table deleted.');
            } catch (Throwable $e) {
                set_flash('error', 'Cannot delete this table because it is linked to existing reservations or orders.');
            }
        }
        header('Location: /bella-vista-dining/admin/tables.php');
        exit;
    }
}

$tables = $pdo->query("
    SELECT * FROM tables
    ORDER BY
        FIELD(LOWER(zone_type), 'standard', 'family', 'vip'),
        LENGTH(table_code) ASC,
        table_code ASC
")->fetchAll();

$defaultTableImg = 'https://images.unsplash.com/photo-1517248135467-4c7edcad34c4?auto=format&fit=crop&w=500&q=80';

$availCount = 0;
$busyCount  = 0;
foreach ($tables as $tblRow) {
    if ((string)$tblRow['status'] === 'Available') {
        $availCount++;
    } else {
        $busyCount++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Table Management | Bella Vista Admin</title>
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/admin.css?v=<?= time() ?>">
    <style>
        .header-banner {
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(8px);
            border: 1px solid var(--border-soft);
            border-radius: 16px;
            padding: 18px 24px;
            margin-bottom: 22px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 14px;
            box-shadow: 0 4px 16px rgba(24,46,34,0.05);
        }
        .status-filter-bar { display: flex; gap: 8px; flex-wrap: wrap; }
        .tbl-filter-btn {
            padding: 8px 15px; border-radius: 999px; font-size: 0.8rem; font-weight: 700;
            border: 1px solid var(--border-soft); background: #FAF7EF;
            color: var(--text-muted); cursor: pointer; transition: 0.15s ease;
        }
        .tbl-filter-btn.is-active { background: var(--green-900); color: #FFFFFF; border-color: var(--green-900); }

        .tables-grid-wrap {
            display: grid !important;
            grid-template-columns: 300px minmax(0, 1fr) !important;
            gap: 22px !important;
            align-items: start !important;
            width: 100% !important;
        }
        @media (max-width: 1024px) {
            .tables-grid-wrap { grid-template-columns: 1fr !important; }
        }

        .bvd-admin-tables-grid {
            display: grid !important;
            grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
            gap: 18px !important;
            width: 100% !important;
        }
        @media (max-width: 1320px) {
            .bvd-admin-tables-grid { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
        }
        @media (max-width: 720px) {
            .bvd-admin-tables-grid { grid-template-columns: 1fr !important; }
        }

        .tbl-card {
            background: rgba(255, 255, 255, 0.95); backdrop-filter: blur(8px);
            border: 1px solid var(--border-soft); border-radius: 16px; overflow: hidden;
            box-shadow: 0 6px 18px rgba(24,46,34,0.06); display: flex; flex-direction: column;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .tbl-card:hover { transform: translateY(-2px); box-shadow: 0 12px 24px rgba(24,46,34,0.10); }
        .tbl-photo { width: 100%; height: 145px; object-fit: cover; display: block; background: #EAE4D7; }
        .tbl-info { padding: 15px 16px; flex: 1; display: flex; flex-direction: column; }
        .pill-avail { background: #E6F4EC; color: #1B6538; border: 1px solid #B7E0C7; padding: 3px 10px; border-radius: 999px; font-size: 0.72rem; font-weight: 700; }
        .pill-busy { background: #FDF1DD; color: #9E6B1E; border: 1px solid #F1D7A8; padding: 3px 10px; border-radius: 999px; font-size: 0.72rem; font-weight: 700; }
        .zone-tag {
            display: inline-block; font-size: 0.68rem; font-weight: 700; text-transform: uppercase;
            letter-spacing: 0.6px; color: #2E5A3C; background: #F4EFE4; padding: 2px 8px; border-radius: 6px; margin-bottom: 6px;
        }
        .quick-status-select {
            width: 100%; padding: 6px 10px; border-radius: 8px; border: 1px solid var(--border-soft);
            background: #FAF7EF; font-size: 0.78rem; font-weight: 600; color: var(--text-dark);
            margin-bottom: 10px; cursor: pointer;
        }

        .modal-backdrop { position: fixed; inset: 0; background: rgba(16,30,22,0.62); backdrop-filter: blur(4px); display: none; align-items: center; justify-content: center; z-index: 9999; padding: 16px; }
        .modal-backdrop.is-open { display: flex; }
        .modal-box { background: #FFFFFF; border-radius: 18px; border: 1.5px solid #CDA34F; max-width: 480px; width: 100%; padding: 24px 26px; max-height: 92vh; overflow-y: auto; box-shadow: 0 24px 60px rgba(0,0,0,0.25); }
    </style>
</head>
<body class="bvd-admin-body">

<?php render_admin_sidebar('tables'); ?>

<main class="bvd-admin-main">
    <div class="header-banner">
        <div class="page-title">
            <span>FLOOR STATUS &amp; INVENTORY</span>
            <h1>Table Management</h1>
        </div>
        <div class="status-filter-bar">
            <button type="button" class="tbl-filter-btn is-active" data-tbl-filter="all">All Tables (<?= count($tables) ?>)</button>
            <button type="button" class="tbl-filter-btn" data-tbl-filter="Available">Available (<?= $availCount ?>)</button>
            <button type="button" class="tbl-filter-btn" data-tbl-filter="occupied">In Use / Reserved (<?= $busyCount ?>)</button>
        </div>
    </div>

    <?php render_flash_messages(); ?>

    <div class="tables-grid-wrap">
        <!-- Left Add New Table Form -->
        <form method="POST" enctype="multipart/form-data" class="card">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="add_table">
            <h3 style="margin:0 0 16px; font-family:'Cormorant Garamond', serif; font-size:1.55rem;">+ Add New Table</h3>

            <div class="form-group">
                <label>Table Code</label>
                <input type="text" name="table_code" placeholder="e.g. S5 or VIP 3" required>
            </div>
            <div class="form-group">
                <label>Table Name</label>
                <input type="text" name="table_name" placeholder="e.g. Standard Table S5" required>
            </div>
            <div class="form-group">
                <label>Zone Type</label>
                <select name="zone_type">
                    <option value="standard">Standard</option>
                    <option value="family">Family</option>
                    <option value="vip">VIP Function Room</option>
                </select>
            </div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                <div class="form-group">
                    <label>Min Capacity</label>
                    <input type="number" name="min_capacity" value="2" min="1" required>
                </div>
                <div class="form-group">
                    <label>Max Capacity</label>
                    <input type="number" name="max_capacity" value="4" min="1" required>
                </div>
            </div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                <div class="form-group">
                    <label>Reservation Fee (&#8369;)</label>
                    <input type="number" step="0.01" name="reservation_fee" value="0">
                </div>
                <div class="form-group">
                    <label>Min Order (&#8369;)</label>
                    <input type="number" step="0.01" name="min_order_amount" value="1000">
                </div>
            </div>
            <div class="form-group">
                <label>Status</label>
                <select name="status">
                    <option value="Available">Available</option>
                    <option value="Reserved">Reserved</option>
                    <option value="Occupied">Occupied</option>
                    <option value="Clean-up">Clean-up</option>
                </select>
            </div>
            <div class="form-group">
                <label>Table Picture (JPG / PNG / WEBP)</label>
                <input type="file" name="table_photo" accept="image/jpeg,image/png,image/webp">
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;">Add Table</button>
        </form>

        <!-- Right Multi-Column Table Cards (S1, S2, S3...) -->
        <div class="bvd-admin-tables-grid" id="fleetCardsGrid">
            <?php foreach ($tables as $t):
                $tImg = !empty($t['image_url']) ? (string)$t['image_url'] : $defaultTableImg;
                $tSt  = (string)$t['status'];
                $zLbl = strtoupper((string)($t['zone_type'] ?? 'standard'));
            ?>
                <div class="tbl-card" data-tbl-status="<?= e($tSt) ?>">
                    <img src="<?= e($tImg) ?>" alt="<?= e((string)$t['table_name']) ?>" class="tbl-photo">
                    <div class="tbl-info">
                        <div><span class="zone-tag"><?= e($zLbl) ?> ZONE</span></div>
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                            <strong style="font-size:1.15rem;"><?= e((string)$t['table_code']) ?></strong>
                            <span class="<?= $tSt === 'Available' ? 'pill-avail' : 'pill-busy' ?>"><?= e($tSt) ?></span>
                        </div>
                        <div style="font-weight:600; font-size:0.9rem; margin-bottom:6px;"><?= e((string)$t['table_name']) ?></div>
                        <div style="font-size:0.8rem; color:#6C7870; line-height:1.6; margin-bottom:10px;">
                            Capacity: <strong><?= (int)$t['min_capacity'] ?>&ndash;<?= (int)$t['max_capacity'] ?> pax</strong><br>
                            Fee: <strong>&#8369;<?= number_format((float)$t['reservation_fee'], 2) ?></strong> &bull; Min: <strong>&#8369;<?= number_format((float)$t['min_order_amount'], 2) ?></strong>
                        </div>

                        <form method="POST" style="margin:0;">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="quick_status">
                            <input type="hidden" name="table_id" value="<?= (int)$t['table_id'] ?>">
                            <select name="status" class="quick-status-select" onchange="this.form.submit()" title="Quick change floor status">
                                <option value="Available" <?= $tSt === 'Available' ? 'selected' : '' ?>>Status: Available</option>
                                <option value="Reserved" <?= $tSt === 'Reserved' ? 'selected' : '' ?>>Status: Reserved</option>
                                <option value="Occupied" <?= $tSt === 'Occupied' ? 'selected' : '' ?>>Status: Occupied</option>
                                <option value="Clean-up" <?= $tSt === 'Clean-up' ? 'selected' : '' ?>>Status: Clean-up</option>
                            </select>
                        </form>

                        <div style="margin-top:auto; display:flex; gap:8px;">
                            <button
                                type="button"
                                class="btn btn-primary btn-sm edit-tbl-btn"
                                style="flex:1;"
                                data-table='<?= e(json_encode($t)) ?>'
                            >Edit / Pic</button>
                            <form method="POST" onsubmit="return confirm('Delete table <?= e((string)$t['table_code']) ?>?');" style="margin:0;">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="delete_table">
                                <input type="hidden" name="table_id" value="<?= (int)$t['table_id'] ?>">
                                <button type="submit" class="btn btn-sm" style="background:#FBEAEA; color:#9E2A2A; border:1px solid #ECC0C0;">Delete</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</main>

<!-- Edit Table Modal -->
<div class="modal-backdrop" id="editTableModal">
    <form method="POST" enctype="multipart/form-data" class="modal-box">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="edit_table">
        <input type="hidden" name="table_id" id="editTid">
        <h3 style="margin:0 0 14px; font-family:'Cormorant Garamond', serif; font-size:1.6rem;">Edit Table &amp; Photo</h3>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
            <div class="form-group">
                <label>Table Code</label>
                <input type="text" name="table_code" id="editTCode" required>
            </div>
            <div class="form-group">
                <label>Zone Type</label>
                <select name="zone_type" id="editTZone">
                    <option value="standard">Standard</option>
                    <option value="family">Family</option>
                    <option value="vip">VIP Function Room</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label>Table Name</label>
            <input type="text" name="table_name" id="editTName" required>
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
            <div class="form-group">
                <label>Min Capacity</label>
                <input type="number" name="min_capacity" id="editTMinC" min="1" required>
            </div>
            <div class="form-group">
                <label>Max Capacity</label>
                <input type="number" name="max_capacity" id="editTMaxC" min="1" required>
            </div>
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
            <div class="form-group">
                <label>Reservation Fee (&#8369;)</label>
                <input type="number" step="0.01" name="reservation_fee" id="editTFee">
            </div>
            <div class="form-group">
                <label>Min Order Amount (&#8369;)</label>
                <input type="number" step="0.01" name="min_order_amount" id="editTMinO">
            </div>
        </div>
        <div class="form-group">
            <label>Status</label>
            <select name="status" id="editTStatus">
                <option value="Available">Available</option>
                <option value="Reserved">Reserved</option>
                <option value="Occupied">Occupied</option>
                <option value="Clean-up">Clean-up</option>
            </select>
        </div>
        <div class="form-group">
            <label>Change Table Photo (Optional)</label>
            <input type="file" name="table_photo" accept="image/jpeg,image/png,image/webp">
        </div>
        <div style="display:flex; gap:10px; justify-content:flex-end;">
            <button type="button" id="closeTableModalBtn" class="btn" style="border:1px solid #D5CEC0;">Cancel</button>
            <button type="submit" class="btn btn-primary">Save Changes</button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.tbl-filter-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.querySelectorAll('.tbl-filter-btn').forEach(b => b.classList.remove('is-active'));
            this.classList.add('is-active');
            const filter = this.getAttribute('data-tbl-filter');
            document.querySelectorAll('#fleetCardsGrid .tbl-card').forEach(card => {
                const st = card.getAttribute('data-tbl-status');
                if (filter === 'all') {
                    card.style.display = 'flex';
                } else if (filter === 'Available') {
                    card.style.display = (st === 'Available') ? 'flex' : 'none';
                } else {
                    card.style.display = (st !== 'Available') ? 'flex' : 'none';
                }
            });
        });
    });

    const modal = document.getElementById('editTableModal');
    document.querySelectorAll('.edit-tbl-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const t = JSON.parse(this.getAttribute('data-table'));
            document.getElementById('editTid').value = t.table_id;
            document.getElementById('editTCode').value = t.table_code;
            document.getElementById('editTName').value = t.table_name;
            document.getElementById('editTZone').value = t.zone_type || 'standard';
            document.getElementById('editTMinC').value = t.min_capacity;
            document.getElementById('editTMaxC').value = t.max_capacity;
            document.getElementById('editTFee').value = t.reservation_fee;
            document.getElementById('editTMinO').value = t.min_order_amount;
            document.getElementById('editTStatus').value = t.status;
            modal.classList.add('is-open');
        });
    });
    document.getElementById('closeTableModalBtn')?.addEventListener('click', () => modal.classList.remove('is-open'));
});
</script>
</body>
</html>