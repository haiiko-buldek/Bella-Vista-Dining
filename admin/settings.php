<?php
// File: admin/settings.php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin_layout.php';

require_role(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? null)) {
    $editableKeys = [
        'restaurant_name',
        'tagline',
        'hero_headline',
        'hero_subheadline',
        'hero_image_url',
        'history_title',
        'history_text',
        'history_image_url',
        'address',
        'phone',
        'email',
        'operating_days',
        'operating_hours',
        'grace_period_minutes',
        'downpayment_rate',
    ];

    $stmt = $pdo->prepare("
        INSERT INTO system_settings (setting_key, setting_value)
        VALUES (:k, :v)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ");

    foreach ($editableKeys as $k) {
        if (isset($_POST[$k])) {
            $stmt->execute([':k' => $k, ':v' => clean_text((string)$_POST[$k])]);
        }
    }

    // Optional direct file upload for Hero Banner or History Photo
    $uploadDir = __DIR__ . '/../assets/images/uploads/';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0775, true);
    }

    $uploadMap = [
        'hero_image_file'    => 'hero_image_url',
        'history_image_file' => 'history_image_url',
    ];

    foreach ($uploadMap as $fileField => $settingKey) {
        if (!empty($_FILES[$fileField]['name']) && (int)$_FILES[$fileField]['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo((string)$_FILES[$fileField]['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $newName = $settingKey . '_' . time() . '.' . $ext;
                if (move_uploaded_file((string)$_FILES[$fileField]['tmp_name'], $uploadDir . $newName)) {
                    $publicPath = '/bella-vista-dining/assets/images/uploads/' . $newName;
                    $stmt->execute([':k' => $settingKey, ':v' => $publicPath]);
                }
            }
        }
    }

    set_flash('success', 'Website & Home Page settings saved.');
    header('Location: /bella-vista-dining/admin/settings.php');
    exit;
}

$cfg = get_settings_map($pdo);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings | Bella Vista Admin</title>
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="/bella-vista-dining/assets/css/admin.css?v=<?= time() ?>">
    <style>
        /* Centered Workspace Container */
        .settings-center-wrap {
            max-width: 1020px;
            margin: 10px auto 36px auto;
            width: 100%;
        }
        .header-banner {
            background: rgba(255, 255, 255, 0.94);
            backdrop-filter: blur(8px);
            border: 1px solid var(--border-soft);
            border-radius: 16px;
            padding: 20px 26px;
            margin-bottom: 22px;
            box-shadow: 0 4px 16px rgba(24,46,34,0.05);
            width: 100%;
            box-sizing: border-box;
        }
        .settings-card {
            width: 100% !important;
            max-width: 100% !important;
            padding: 28px 30px !important;
            box-sizing: border-box;
            margin-bottom: 22px;
        }
        .section-divider-title {
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.5rem;
            color: var(--text-dark);
            margin: 0 0 6px 0;
            padding-bottom: 10px;
            border-bottom: 1.5px solid var(--border-soft);
        }
        .section-sub {
            font-size: 0.83rem;
            color: var(--text-muted);
            margin-bottom: 18px;
            display: block;
        }
        .grid-2 {
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 18px 24px !important;
            width: 100% !important;
        }
        .span-2 {
            grid-column: span 2;
        }
        .img-preview-box {
            margin-top: 8px;
            border-radius: 10px;
            overflow: hidden;
            border: 1px solid var(--border-soft);
            max-height: 140px;
            background: #FAF7EF;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .img-preview-box img {
            width: 100%;
            height: 140px;
            object-fit: cover;
            display: block;
        }
        @media (max-width: 768px) {
            .grid-2 { grid-template-columns: 1fr !important; }
            .span-2 { grid-column: span 1; }
        }
    </style>
</head>
<body class="bvd-admin-body">
<?php render_admin_sidebar('settings'); ?>

<main class="bvd-admin-main">
    <div class="settings-center-wrap">
        <div class="header-banner">
            <div class="page-title">
                <span>CONFIGURATION &amp; APPEARANCE</span>
                <h1>Website &amp; Home Page Settings</h1>
            </div>
        </div>

        <?php render_flash_messages(); ?>

        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <!-- CARD 1 (FIRST): GENERAL RESTAURANT & BOOKING RULES -->
            <div class="card settings-card">
                <h2 class="section-divider-title">General Restaurant Details &amp; Booking Rules</h2>
                <span class="section-sub">Contact information, operating hours, and payment/reservation thresholds.</span>

                <div class="grid-2">
                    <div class="form-group">
                        <label>Restaurant Name</label>
                        <input type="text" name="restaurant_name" value="<?= e((string)($cfg['restaurant_name'] ?? '')) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Tagline</label>
                        <input type="text" name="tagline" value="<?= e((string)($cfg['tagline'] ?? '')) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Address</label>
                        <input type="text" name="address" value="<?= e((string)($cfg['address'] ?? '')) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Phone</label>
                        <input type="text" name="phone" value="<?= e((string)($cfg['phone'] ?? '')) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" value="<?= e((string)($cfg['email'] ?? '')) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Operating Days</label>
                        <input type="text" name="operating_days" value="<?= e((string)($cfg['operating_days'] ?? '')) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Operating Hours</label>
                        <input type="text" name="operating_hours" value="<?= e((string)($cfg['operating_hours'] ?? '')) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Grace Period (Minutes)</label>
                        <input type="number" name="grace_period_minutes" value="<?= e((string)($cfg['grace_period_minutes'] ?? '120')) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Downpayment Rate (e.g. 0.50)</label>
                        <input type="text" name="downpayment_rate" value="<?= e((string)($cfg['downpayment_rate'] ?? '0.50')) ?>" required>
                    </div>
                </div>
            </div>

            <!-- CARD 2 (SECOND): HOME PAGE VISUALS, BANNER PICTURE & HISTORY -->
            <div class="card settings-card">
                <h2 class="section-divider-title">Home Page Appearance, Hero Picture &amp; History</h2>
                <span class="section-sub">Customize what guests see on the landing page, including the hero banner photo and restaurant story.</span>

                <div class="grid-2">
                    <div class="form-group">
                        <label>Hero Headline</label>
                        <input type="text" name="hero_headline" value="<?= e((string)($cfg['hero_headline'] ?? 'Good Food. Great Company. Beautiful Views.')) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Hero Subheadline / Welcome Subtitle</label>
                        <input type="text" name="hero_subheadline" value="<?= e((string)($cfg['hero_subheadline'] ?? 'A fusion of local Filipino comfort food and continental specialties in a calm, nature-inspired setting.')) ?>">
                    </div>

                    <div class="form-group">
                        <label>Home Hero Picture (Image URL or Upload)</label>
                        <input type="text" name="hero_image_url" value="<?= e((string)($cfg['hero_image_url'] ?? 'assets/images/hero-botanical-dining.jpg')) ?>" placeholder="https://... or assets/images/...">
                        <input type="file" name="hero_image_file" accept=".jpg,.jpeg,.png,.webp" style="margin-top:6px; font-size:0.8rem;">
                        <?php if (!empty($cfg['hero_image_url'])): ?>
                            <?php $previewHero = preg_match('#^https?://#i', (string)$cfg['hero_image_url']) ? $cfg['hero_image_url'] : '/bella-vista-dining/' . ltrim((string)$cfg['hero_image_url'], '/'); ?>
                            <div class="img-preview-box">
                                <img src="<?= e($previewHero) ?>" alt="Hero Preview" onerror="this.style.display='none'">
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label>Our History / Story Photo (Image URL or Upload)</label>
                        <input type="text" name="history_image_url" value="<?= e((string)($cfg['history_image_url'] ?? 'assets/images/place-interior-lounge.jpg')) ?>" placeholder="https://... or assets/images/...">
                        <input type="file" name="history_image_file" accept=".jpg,.jpeg,.png,.webp" style="margin-top:6px; font-size:0.8rem;">
                        <?php if (!empty($cfg['history_image_url'])): ?>
                            <?php $previewHist = preg_match('#^https?://#i', (string)$cfg['history_image_url']) ? $cfg['history_image_url'] : '/bella-vista-dining/' . ltrim((string)$cfg['history_image_url'], '/'); ?>
                            <div class="img-preview-box">
                                <img src="<?= e($previewHist) ?>" alt="History Preview" onerror="this.style.display='none'">
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="form-group span-2">
                        <label>Our History / About Section Heading</label>
                        <input type="text" name="history_title" value="<?= e((string)($cfg['history_title'] ?? 'Rooted in Warmth, Harvested Fresh')) ?>">
                    </div>

                    <div class="form-group span-2">
                        <label>Our History / Story Description</label>
                        <textarea name="history_text" rows="4" style="width:100%; border-radius:10px; border:1px solid var(--border-soft); padding:10px 12px; font-family:inherit;"><?= e((string)($cfg['history_text'] ?? 'Bella Vista Dining brings together familiar Filipino comfort dishes and refined continental plates in a relaxed garden atmosphere. Whether you are planning a quiet family lunch, a weekend gathering, or a private celebration, every table is prepared for unhurried dining.')) ?></textarea>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" style="margin-top:16px; width:100%; padding:13px;">Save All Settings</button>
            </div>
        </form>
    </div>
</main>
</body>
</html>