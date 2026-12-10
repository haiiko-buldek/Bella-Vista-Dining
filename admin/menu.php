<?php
// File: admin/menu.php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin_layout.php';

require_role(['admin']);

$bvdCategoryOrder = [
    'Main Courses / Specialties',
    'Appetizers',
    'Soups',
    'Desserts',
    'Drinks',
];

$bvdHiddenCategoryKeys = [
    'appetizers & soups',
    'appetizers and soups',
    'appetizers/soups',
    'desserts & drinks',
    'desserts and drinks',
    'desserts/drinks',
];

$bvdNormCatKey = static function (string $name): string {
    $s = strtolower(trim($name));
    $s = preg_replace('/\s*\/\s*/', '/', $s) ?? $s;
    $s = preg_replace('/\s*&\s*/', ' & ', $s) ?? $s;
    $s = preg_replace('/\s+/', ' ', $s) ?? $s;

    if (
        $s === 'main course/specialties' ||
        $s === 'main courses/specialties' ||
        $s === 'main corses/specialties' ||
        $s === 'main course / specialties' ||
        $s === 'main courses / specialties'
    ) {
        return 'main courses/specialties';
    }

    return $s;
};

$bvdCanonicalCatLabel = static function (string $normKey, string $fallback): string {
    $labels = [
        'main courses/specialties' => 'Main Courses / Specialties',
        'appetizers'               => 'Appetizers',
        'soups'                    => 'Soups',
        'desserts'                 => 'Desserts',
        'drinks'                   => 'Drinks',
    ];
    if (isset($labels[$normKey])) {
        return $labels[$normKey];
    }
    $trimmed = trim($fallback);
    return $trimmed !== '' ? $trimmed : ucwords($normKey);
};

function bvd_handle_menu_upload(array $fileArr): ?string
{
    if (empty($fileArr['name']) || (int)($fileArr['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ((int)$fileArr['error'] !== UPLOAD_ERR_OK) return null;

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = $finfo ? finfo_file($finfo, (string)$fileArr['tmp_name']) : '';
    if ($finfo) finfo_close($finfo);

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime])) return null;

    $dir = __DIR__ . '/../assets/images/menu/uploads';
    if (!is_dir($dir)) mkdir($dir, 0775, true);

    $fname = 'dish_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    if (move_uploaded_file((string)$fileArr['tmp_name'], $dir . '/' . $fname)) {
        return 'assets/images/menu/uploads/' . $fname;
    }
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? null)) {
    $act = (string)($_POST['menu_action'] ?? '');

    if ($act === 'add_category') {
        $cname = clean_text($_POST['category_name'] ?? '');
        $normKey = $bvdNormCatKey($cname);
        if ($cname !== '' && $normKey !== '') {
            $existingRows = $pdo->query("SELECT category_id, category_name FROM categories ORDER BY category_id ASC")->fetchAll();
            $alreadyExists = false;
            foreach ($existingRows as $ex) {
                if ($bvdNormCatKey((string)($ex['category_name'] ?? '')) === $normKey) {
                    $alreadyExists = true;
                    break;
                }
            }

            if ($alreadyExists) {
                set_flash('info', "Category '{$bvdCanonicalCatLabel($normKey, $cname)}' already exists.");
            } else {
                $finalLabel = $bvdCanonicalCatLabel($normKey, $cname);
                $slug = strtolower(trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $normKey), '-'));
                $pdo->prepare("INSERT IGNORE INTO categories (category_name, slug, sort_order) VALUES (:n, :s, 10)")
                    ->execute([':n' => $finalLabel, ':s' => $slug]);
                set_flash('success', "Category '{$finalLabel}' saved.");
            }
        }
    } elseif ($act === 'update_category') {
        $cid = (int)($_POST['category_id'] ?? 0);
        $newName = clean_text($_POST['updated_category_name'] ?? '');
        $newNorm = $bvdNormCatKey($newName);

        if ($cid <= 0 || $newName === '' || $newNorm === '') {
            set_flash('error', 'Please enter a valid category name.');
        } else {
            $allCats = $pdo->query("SELECT category_id, category_name FROM categories")->fetchAll();
            $duplicateOther = false;
            foreach ($allCats as $row) {
                if ((int)$row['category_id'] !== $cid && $bvdNormCatKey((string)($row['category_name'] ?? '')) === $newNorm) {
                    $duplicateOther = true;
                    break;
                }
            }

            if ($duplicateOther) {
                set_flash('error', 'Another category already uses that name.');
            } else {
                $finalLabel = $bvdCanonicalCatLabel($newNorm, $newName);
                $slug = strtolower(trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $newNorm), '-'));
                $pdo->prepare("UPDATE categories SET category_name = :n, slug = :s WHERE category_id = :id")
                    ->execute([':n' => $finalLabel, ':s' => $slug, ':id' => $cid]);
                set_flash('success', "Category updated to '{$finalLabel}'.");
            }
        }
    } elseif ($act === 'delete_category') {
        $cid = (int)($_POST['category_id'] ?? 0);
        if ($cid > 0) {
            try {
                $pdo->prepare("DELETE FROM categories WHERE category_id = :cid")->execute([':cid' => $cid]);
                set_flash('success', 'Category deleted.');
            } catch (Throwable $e) {
                set_flash('error', 'Cannot delete category that still has dishes assigned to it.');
            }
        }
    } elseif ($act === 'save_dish') {
        $itemId  = (int)($_POST['item_id'] ?? 0);
        $catId   = (int)($_POST['category_id'] ?? 1);
        $name    = clean_text($_POST['item_name'] ?? '');
        $desc    = clean_text($_POST['description'] ?? '');
        $price   = max(1.0, (float)($_POST['price'] ?? 0));
        $cal     = max(0, (int)($_POST['calories'] ?? 0));
        $carbs   = max(0.0, (float)($_POST['carbs_g'] ?? 0));
        $protein = max(0.0, (float)($_POST['protein_g'] ?? 0));
        $fat     = max(0.0, (float)($_POST['fat_g'] ?? 0));
        $nutVer  = !empty($_POST['is_nutrition_verified']) ? 1 : 0;
        $avail   = !empty($_POST['is_available']) ? 1 : 0;
        $sig     = !empty($_POST['is_signature']) ? 1 : 0;

        $uploadedPath = bvd_handle_menu_upload($_FILES['food_image'] ?? []);

        if ($name === '' || $desc === '') {
            set_flash('error', 'Dish name and description are required.');
        } elseif ($itemId > 0) {
            if ($uploadedPath) {
                $pdo->prepare("UPDATE menu_items SET category_id=:c, item_name=:n, description=:d, price=:p, calories=:cal, carbs_g=:cb, protein_g=:pr, fat_g=:ft, is_nutrition_verified=:nv, image_path=:img, is_available=:av, is_signature=:sg WHERE item_id=:id")
                    ->execute([':c'=>$catId, ':n'=>$name, ':d'=>$desc, ':p'=>$price, ':cal'=>$cal, ':cb'=>$carbs, ':pr'=>$protein, ':ft'=>$fat, ':nv'=>$nutVer, ':img'=>$uploadedPath, ':av'=>$avail, ':sg'=>$sig, ':id'=>$itemId]);
            } else {
                $pdo->prepare("UPDATE menu_items SET category_id=:c, item_name=:n, description=:d, price=:p, calories=:cal, carbs_g=:cb, protein_g=:pr, fat_g=:ft, is_nutrition_verified=:nv, is_available=:av, is_signature=:sg WHERE item_id=:id")
                    ->execute([':c'=>$catId, ':n'=>$name, ':d'=>$desc, ':p'=>$price, ':cal'=>$cal, ':cb'=>$carbs, ':pr'=>$protein, ':ft'=>$fat, ':nv'=>$nutVer, ':av'=>$avail, ':sg'=>$sig, ':id'=>$itemId]);
            }
            set_flash('success', "Updated menu item '{$name}'.");
        } else {
            $imgFinal = $uploadedPath ?: 'assets/images/menu/uploads/placeholder.jpg';
            $pdo->prepare("INSERT INTO menu_items (category_id, item_name, description, price, calories, carbs_g, protein_g, fat_g, is_nutrition_verified, image_path, is_available, is_signature) VALUES (:c, :n, :d, :p, :cal, :cb, :pr, :ft, :nv, :img, :av, :sg)")
                ->execute([':c'=>$catId, ':n'=>$name, ':d'=>$desc, ':p'=>$price, ':cal'=>$cal, ':cb'=>$carbs, ':pr'=>$protein, ':ft'=>$fat, ':nv'=>$nutVer, ':img'=>$imgFinal, ':av'=>$avail, ':sg'=>$sig]);
            set_flash('success', "Added menu item '{$name}'.");
        }
    } elseif ($act === 'toggle_avail') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        if ($itemId > 0) {
            $pdo->prepare("UPDATE menu_items SET is_available = IF(is_available = 1, 0, 1) WHERE item_id = :id")
                ->execute([':id' => $itemId]);
            set_flash('success', 'Dish availability toggled.');
        }
    } elseif ($act === 'delete_dish') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        if ($itemId > 0) {
            try {
                $pdo->prepare("DELETE FROM menu_items WHERE item_id = :id")->execute([':id' => $itemId]);
                set_flash('success', 'Menu item deleted.');
            } catch (Throwable $e) {
                $pdo->prepare("UPDATE menu_items SET is_available = 0 WHERE item_id = :id")->execute([':id' => $itemId]);
                set_flash('warning', 'Dish is referenced by existing orders; marked unavailable instead.');
            }
        }
    }
    header('Location: /bella-vista-dining/admin/menu.php');
    exit;
}

$rawCategories = $pdo->query("
    SELECT c.*, COUNT(m.item_id) AS item_count
    FROM categories c
    LEFT JOIN menu_items m ON m.category_id = c.category_id
    GROUP BY c.category_id
    ORDER BY c.sort_order ASC, c.category_id ASC
")->fetchAll();

$allMenuForCount = $pdo->query("SELECT item_id, category_id, item_name FROM menu_items")->fetchAll();
$catIdToNormKey = [];
$groupedByKey = [];

foreach ($rawCategories as $cRow) {
    $cid = (int)$cRow['category_id'];
    $rawName = (string)($cRow['category_name'] ?? '');
    $normKey = $bvdNormCatKey($rawName);
    if ($normKey === '' || in_array($normKey, $bvdHiddenCategoryKeys, true)) {
        continue;
    }
    $catIdToNormKey[$cid] = $normKey;

    if (!isset($groupedByKey[$normKey])) {
        $groupedByKey[$normKey] = [
            'category_id'   => $cid,
            'category_name' => $bvdCanonicalCatLabel($normKey, $rawName),
            'slug'          => (string)($cRow['slug'] ?? ''),
            'sort_order'    => (int)($cRow['sort_order'] ?? 10),
            'unique_dishes' => [],
            'item_count'    => 0,
        ];
    }
}

foreach ($allMenuForCount as $mRow) {
    $cid = (int)($mRow['category_id'] ?? 0);
    $dName = trim((string)($mRow['item_name'] ?? ''));
    if ($dName === '') {
        continue;
    }
    $normKey = $catIdToNormKey[$cid] ?? null;
    if ($normKey !== null && isset($groupedByKey[$normKey])) {
        $dKey = strtolower(preg_replace('/\s+/', ' ', $dName) ?? $dName);
        $groupedByKey[$normKey]['unique_dishes'][$dKey] = true;
    }
}

foreach ($groupedByKey as $k => $grp) {
    $groupedByKey[$k]['item_count'] = count($grp['unique_dishes']);
}

$categories = [];
$usedNormKeys = [];

foreach ($bvdCategoryOrder as $desiredName) {
    $normKey = $bvdNormCatKey($desiredName);
    if (isset($groupedByKey[$normKey]) && !isset($usedNormKeys[$normKey])) {
        $usedNormKeys[$normKey] = true;
        $groupedByKey[$normKey]['category_name'] = $bvdCanonicalCatLabel($normKey, $desiredName);
        $categories[] = $groupedByKey[$normKey];
    }
}

foreach ($groupedByKey as $normKey => $grp) {
    if (!isset($usedNormKeys[$normKey])) {
        $usedNormKeys[$normKey] = true;
        $categories[] = $grp;
    }
}

$menuItems = $pdo->query("
    SELECT m.*, c.category_name
    FROM menu_items m
    JOIN categories c ON m.category_id = c.category_id
    ORDER BY m.item_id DESC
")->fetchAll();

$editDish = null;
if (!empty($_GET['edit'])) {
    $eStmt = $pdo->prepare("SELECT * FROM menu_items WHERE item_id = :id LIMIT 1");
    $eStmt->execute([':id' => (int)$_GET['edit']]);
    $editDish = $eStmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Menu Management | Bella Vista Admin</title>
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/admin.css?v=<?= time() ?>">
    <style>
        .menu-layout { display: grid; grid-template-columns: 390px 1fr; gap: 24px; align-items: start; }
        @media (max-width: 1120px) { .menu-layout { grid-template-columns: 1fr; } }

        .card { margin-bottom: 22px; }
        .card h3 { margin: 0 0 18px 0; font-family: 'Cormorant Garamond', serif; font-size: 1.55rem; color: var(--text-dark); }

        .cat-chip-row { display: flex; flex-wrap: wrap; gap: 8px; }
        .cat-chip { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 999px; background: #F4EFE4; border: 1px solid #DFD6C5; font-size: 0.8rem; font-weight: 600; }
        .cat-edit-btn { background: none; border: none; color: #1E3F2B; cursor: pointer; font-weight: 700; padding: 0 2px; font-size: 0.78rem; text-decoration: underline; }
        .cat-del-btn { background: none; border: none; color: #9E2A2A; cursor: pointer; font-weight: 700; padding: 0 2px; font-size: 0.9rem; }

        .cat-edit-box { display: none; margin-top: 12px; padding: 12px; border-radius: 10px; background: #FAF7EF; border: 1px solid #DFD6C5; }

        .sig-badge { background: #FDF1DD; color: #9E6B1E; border: 1px solid #F1D7A8; padding: 2px 7px; border-radius: 999px; font-size: 0.68rem; font-weight: 700; margin-left: 5px; }
    </style>
</head>
<body class="bvd-admin-body">

<?php render_admin_sidebar('menu'); ?>

<main class="bvd-admin-main">
    <div class="page-header">
        <div class="page-title">
            <span>DISHES, NUTRITION &amp; CATEGORIES</span>
            <h1>Menu Management</h1>
        </div>
    </div>

    <?php render_flash_messages(); ?>

    <div class="menu-layout">
        <!-- Left Add / Edit Dish Form -->
        <form method="POST" enctype="multipart/form-data" class="card">
            <h3><?= $editDish ? 'Edit Dish: ' . e((string)$editDish['item_name']) : '+ Add Menu Item' ?></h3>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="menu_action" value="save_dish">
            <input type="hidden" name="item_id" value="<?= (int)($editDish['item_id'] ?? 0) ?>">

            <?php if ($editDish && !empty($editDish['image_path'])): ?>
                <div style="margin-bottom:14px;">
                    <img src="<?= e(resolve_media_url($editDish['image_path'])) ?>" alt="" style="width:100%; height:140px; object-fit:cover; border-radius:10px; border:1px solid #E4DDD0;">
                </div>
            <?php endif; ?>

            <div class="form-group">
                <label>Category</label>
                <select name="category_id">
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int)$c['category_id'] ?>" <?= ((int)($editDish['category_id'] ?? 1) === (int)$c['category_id']) ? 'selected' : '' ?>>
                            <?= e((string)$c['category_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Dish Name</label>
                <input type="text" name="item_name" value="<?= e((string)($editDish['item_name'] ?? '')) ?>" placeholder="e.g. Truffle Wild Mushroom Risotto" required>
            </div>
            <div class="form-group">
                <label>Description</label>
                <textarea name="description" rows="3" placeholder="Short culinary description..." required><?= e((string)($editDish['description'] ?? '')) ?></textarea>
            </div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                <div class="form-group">
                    <label>Price (&#8369;)</label>
                    <input type="number" step="0.01" name="price" value="<?= e((string)($editDish['price'] ?? '250.00')) ?>" required>
                </div>
                <div class="form-group">
                    <label>Food Photo</label>
                    <input type="file" name="food_image" accept="image/jpeg,image/png,image/webp">
                </div>
            </div>

            <!-- Nutrition-Smart Menu Inputs -->
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; background:#FAF7EF; padding:12px; border-radius:12px; border:1px solid #E5DEC9; margin-bottom:12px;">
                <div class="form-group" style="margin-bottom:0;">
                    <label>Calories (kcal)</label>
                    <input type="number" name="calories" value="<?= (int)($editDish['calories'] ?? 350) ?>" min="0">
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label>Carbs (g)</label>
                    <input type="number" step="0.1" name="carbs_g" value="<?= e((string)($editDish['carbs_g'] ?? '20.0')) ?>" min="0">
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label>Protein (g)</label>
                    <input type="number" step="0.1" name="protein_g" value="<?= e((string)($editDish['protein_g'] ?? '25.0')) ?>" min="0">
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label>Fat (g)</label>
                    <input type="number" step="0.1" name="fat_g" value="<?= e((string)($editDish['fat_g'] ?? '12.0')) ?>" min="0">
                </div>
            </div>

            <div style="display:flex; flex-wrap:wrap; gap:14px; margin:8px 0 18px; font-size:0.84rem; font-weight:600;">
                <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
                    <input type="checkbox" name="is_available" value="1" <?= ((int)($editDish['is_available'] ?? 1) === 1) ? 'checked' : '' ?>> Available
                </label>
                <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
                    <input type="checkbox" name="is_signature" value="1" <?= ((int)($editDish['is_signature'] ?? 0) === 1) ? 'checked' : '' ?>> Signature Dish
                </label>
                <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
                    <input type="checkbox" name="is_nutrition_verified" value="1" <?= ((int)($editDish['is_nutrition_verified'] ?? 1) === 1) ? 'checked' : '' ?>> Verified Nutrition
                </label>
            </div>
            <div style="display:flex; gap:10px;">
                <button type="submit" class="btn btn-primary" style="flex:1;"><?= $editDish ? 'Update Dish' : 'Save Dish' ?></button>
                <?php if ($editDish): ?>
                    <a href="/bella-vista-dining/admin/menu.php" class="btn" style="border:1px solid #D5CEC0;">Cancel</a>
                <?php endif; ?>
            </div>
        </form>

        <!-- Right Categories + Menu Items Table -->
        <div>
            <div class="card">
                <h3>Manage Categories</h3>
                <form method="POST" style="display:flex; gap:10px; margin-bottom:16px;">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="menu_action" value="add_category">
                    <input type="text" name="category_name" placeholder="New category name (e.g. Chef's Specials)" style="flex:1; padding:10px 13px; border:1px solid var(--border-soft); border-radius:10px;" required>
                    <button type="submit" class="btn btn-primary">Add Category</button>
                </form>

                <div class="cat-chip-row">
                    <?php foreach ($categories as $cat): ?>
                        <div class="cat-chip">
                            <span><?= e((string)$cat['category_name']) ?> (<?= (int)$cat['item_count'] ?>)</span>
                            <button
                                type="button"
                                class="cat-edit-btn"
                                onclick="bvdOpenEditCategory(<?= (int)$cat['category_id'] ?>, '<?= e(addslashes((string)$cat['category_name'])) ?>')"
                                title="Edit category"
                            >Edit</button>
                            <?php if ((int)$cat['item_count'] === 0): ?>
                                <form method="POST" style="margin:0; display:inline;" onsubmit="return confirm('Delete empty category?');">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="menu_action" value="delete_category">
                                    <input type="hidden" name="category_id" value="<?= (int)$cat['category_id'] ?>">
                                    <button type="submit" class="cat-del-btn" title="Delete empty category">&times;</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Inline Edit Category Form (CRUD: Update) -->
                <form method="POST" id="bvdEditCategoryForm" class="cat-edit-box">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="menu_action" value="update_category">
                    <input type="hidden" name="category_id" id="bvdEditCategoryId" value="">
                    <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                        <input
                            type="text"
                            name="updated_category_name"
                            id="bvdEditCategoryInput"
                            placeholder="Update category name..."
                            style="flex:1; min-width:200px; padding:8px 12px; border:1px solid var(--border-soft); border-radius:8px;"
                            required
                        >
                        <button type="submit" class="btn btn-primary btn-sm">Update Category</button>
                        <button type="button" class="btn btn-sm" style="border:1px solid #D5CEC0;" onclick="bvdCloseEditCategory()">Cancel</button>
                    </div>
                </form>
            </div>

            <div class="card">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:16px;">
                    <h3 style="margin:0;">Menu Items (<?= count($menuItems) ?>)</h3>
                    <input type="text" id="dishSearchInput" placeholder="Search dish or category..." style="padding:8px 13px; border:1px solid var(--border-soft); border-radius:999px; font-size:0.84rem; width:240px;">
                </div>

                <div style="overflow-x:auto;">
                    <table class="bvd-table" id="menuItemsTable">
                        <thead>
                            <tr>
                                <th>Dish</th>
                                <th>Nutrition (Per Serving)</th>
                                <th>Price</th>
                                <th>Availability</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($menuItems as $mi): ?>
                                <tr data-search="<?= e(strtolower($mi['item_name'] . ' ' . $mi['category_name'])) ?>">
                                    <td>
                                        <div style="display:flex; align-items:center; gap:12px;">
                                            <img src="<?= e(resolve_media_url($mi['image_path'] ?? '')) ?>" alt="" style="width:46px; height:46px; border-radius:8px; object-fit:cover; flex-shrink:0;">
                                            <div>
                                                <strong><?= e((string)$mi['item_name']) ?></strong>
                                                <?php if ((int)$mi['is_signature'] === 1): ?>
                                                    <span class="sig-badge">&#9733; Signature</span>
                                                <?php endif; ?>
                                                <br>
                                                <small style="color:var(--text-muted);"><?= e((string)$mi['category_name']) ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td style="font-size:0.78rem;">
                                        <strong><?= (int)$mi['calories'] ?> kcal</strong><br>
                                        C: <?= number_format((float)$mi['carbs_g'], 1) ?>g &bull; P: <?= number_format((float)$mi['protein_g'], 1) ?>g &bull; F: <?= number_format((float)$mi['fat_g'], 1) ?>g
                                    </td>
                                    <td><strong><?= format_peso((float)$mi['price']) ?></strong></td>
                                    <td>
                                        <form method="POST" style="margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="menu_action" value="toggle_avail">
                                            <input type="hidden" name="item_id" value="<?= (int)$mi['item_id'] ?>">
                                            <button type="submit" style="border:none; cursor:pointer; padding:4px 10px; border-radius:999px; font-size:0.75rem; font-weight:700; background:<?= ((int)$mi['is_available'] === 1) ? '#E6F4EC' : '#FBEAEA' ?>; color:<?= ((int)$mi['is_available'] === 1) ? '#1B6538' : '#9E2A2A' ?>;">
                                                <?= ((int)$mi['is_available'] === 1) ? 'Available' : 'Disabled' ?>
                                            </button>
                                        </form>
                                    </td>
                                    <td>
                                        <div style="display:flex; gap:6px;">
                                            <a href="/bella-vista-dining/admin/menu.php?edit=<?= (int)$mi['item_id'] ?>" class="btn btn-sm" style="padding:5px 10px; font-size:0.76rem; border:1px solid #D5CEC0;">Edit</a>
                                            <form method="POST" style="margin:0;" onsubmit="return confirm('Delete <?= e((string)$mi['item_name']) ?>?');">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="menu_action" value="delete_dish">
                                                <input type="hidden" name="item_id" value="<?= (int)$mi['item_id'] ?>">
                                                <button type="submit" class="btn btn-sm" style="padding:5px 10px; font-size:0.76rem; background:#FBEAEA; color:#9E2A2A; border:1px solid #ECC0C0;">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>

<script>
function bvdOpenEditCategory(catId, currentName) {
    const form = document.getElementById('bvdEditCategoryForm');
    const idInput = document.getElementById('bvdEditCategoryId');
    const nameInput = document.getElementById('bvdEditCategoryInput');
    if (!form || !idInput || !nameInput) return;
    idInput.value = catId;
    nameInput.value = currentName;
    form.style.display = 'block';
    nameInput.focus();
}

function bvdCloseEditCategory() {
    const form = document.getElementById('bvdEditCategoryForm');
    if (form) form.style.display = 'none';
}

document.getElementById('dishSearchInput')?.addEventListener('input', function() {
    const q = this.value.trim().toLowerCase();
    document.querySelectorAll('#menuItemsTable tbody tr').forEach(tr => {
        const hay = tr.getAttribute('data-search') || '';
        tr.style.display = hay.includes(q) ? '' : 'none';
    });
});
</script>
</body>
</html>
