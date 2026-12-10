<?php
// File: index.php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/header.php';


if (!function_exists('e')) {
    function e($value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('format_peso')) {
    function format_peso($amount): string {
        return '₱' . number_format((float)$amount, 2);
    }
}

if (!function_exists('resolve_media_url')) {
    function resolve_media_url(?string $path, string $fallback = '/bella-vista-dining/assets/images/place-dining-area.jpg'): string {
        $clean = trim((string)$path);
        if ($clean === '') {
            return $fallback;
        }
        if (preg_match('#^https?://#i', $clean)) {
            return $clean;
        }
        return '/bella-vista-dining/' . ltrim($clean, '/');
    }
}

if (!function_exists('bvd_mask_name')) {
    function bvd_mask_name(string $fullName): string {
        $cleaned = trim(preg_replace('/\s+/', ' ', $fullName) ?? '');
        if ($cleaned === '') {
            return 'G***t';
        }

        $parts = explode(' ', $cleaned);
        $maskedParts = [];

        foreach ($parts as $part) {
            $len = mb_strlen($part, 'UTF-8');
            if ($len <= 1) {
                $maskedParts[] = $part;
            } elseif ($len === 2) {
                $first = mb_substr($part, 0, 1, 'UTF-8');
                $maskedParts[] = $first . '*';
            } else {
                $first = mb_substr($part, 0, 1, 'UTF-8');
                $last  = mb_substr($part, -1, 1, 'UTF-8');
                $maskedParts[] = $first . str_repeat('*', $len - 2) . $last;
            }
        }

        return implode(' ', $maskedParts);
    }
}

if (!function_exists('bvd_clean_testimonial_message')) {
    function bvd_clean_testimonial_message(string $rawMessage): string {
        $stripped = preg_replace('/^\[Receipt:[^\]]*\]\s*/i', '', trim($rawMessage)) ?? trim($rawMessage);
        return trim($stripped);
    }
}

// Load saved admin settings from database
$dbSettings = (isset($pdo) && $pdo instanceof PDO && function_exists('get_settings_map'))
    ? get_settings_map($pdo)
    : [];

$siteSettings = array_merge([
    'address'          => 'Beside SM City Sto. Tomas, San Roque, Santo Tomas, Batangas',
    'hero_headline'    => 'Good Food. Great Company. Beautiful Views.',
    'hero_subheadline' => 'A fusion of local Filipino comfort food and continental specialties in a calm, nature-inspired setting.',
    'tagline'          => 'Lutong-Pinoy Comfort, Fresh from the Farm.',
    'hero_image_url'   => 'assets/images/hero-botanical-dining.jpg',
    'history_title'    => 'Rooted in Warmth, Harvested Fresh',
    'history_text'     => 'Bella Vista Dining brings together familiar Filipino comfort dishes and refined continental plates in a relaxed garden atmosphere. Whether you are planning a quiet family lunch, a weekend gathering, or a private celebration, every table is prepared for unhurried dining.',
    'history_image_url'=> 'assets/images/place-interior-lounge.jpg',
], $siteSettings ?? [], $dbSettings);

$heroImage = resolve_media_url(
    $siteSettings['hero_image_url'] ?? 'assets/images/hero-botanical-dining.jpg',
    '/bella-vista-dining/assets/images/place-dining-area.jpg'
);

$historyImage = resolve_media_url(
    $siteSettings['history_image_url'] ?? 'assets/images/place-interior-lounge.jpg',
    '/bella-vista-dining/assets/images/place-dining-area.jpg'
);

$mainFilipinoDishes = [];
$signatureDishes    = [];
$reviewsList        = [];

if (isset($pdo) && $pdo instanceof PDO) {
    // Load Main Courses & Filipino Food items from the menu
    $mainFilipinoStmt = $pdo->query("
        SELECT m.*, c.category_name
        FROM menu_items m
        JOIN categories c ON m.category_id = c.category_id
        WHERE m.is_available = 1
          AND (
              LOWER(c.category_name) LIKE '%main%'
              OR LOWER(c.category_name) LIKE '%filipino%'
              OR LOWER(c.category_name) LIKE '%pinoy%'
              OR LOWER(c.category_name) LIKE '%entree%'
              OR LOWER(c.category_name) LIKE '%ulam%'
          )
        ORDER BY m.item_id DESC
        LIMIT 6
    ");
    $mainFilipinoDishes = $mainFilipinoStmt ? $mainFilipinoStmt->fetchAll() : [];

    // Fallback if fewer than 6 items match those category names
    if (count($mainFilipinoDishes) < 6) {
        $existingIds = array_column($mainFilipinoDishes, 'item_id');
        $excludeSql  = !empty($existingIds) ? 'AND m.item_id NOT IN (' . implode(',', array_map('intval', $existingIds)) . ')' : '';
        $limitMore   = 6 - count($mainFilipinoDishes);

        $moreStmt = $pdo->query("
            SELECT m.*, c.category_name
            FROM menu_items m
            JOIN categories c ON m.category_id = c.category_id
            WHERE m.is_available = 1 {$excludeSql}
            ORDER BY m.item_id DESC
            LIMIT {$limitMore}
        ");
        if ($moreStmt) {
            $mainFilipinoDishes = array_merge($mainFilipinoDishes, $moreStmt->fetchAll());
        }
    }

    $signatureStmt = $pdo->query("
        SELECT m.*, c.category_name
        FROM menu_items m
        JOIN categories c ON m.category_id = c.category_id
        WHERE m.is_available = 1
        ORDER BY m.is_signature DESC, m.item_id ASC
        LIMIT 3
    ");
    $signatureDishes = $signatureStmt ? $signatureStmt->fetchAll() : [];

    $reviewsStmt = $pdo->query("SELECT * FROM reviews ORDER BY review_id DESC LIMIT 6");
    $reviewsList = $reviewsStmt ? $reviewsStmt->fetchAll() : [];
}

$gallerySpaces = [
    [
        'title' => 'Garden Dining Pavilion',
        'desc'  => 'Warm wood accents and natural daylight overlooking landscaped greenery.',
        'img'   => resolve_media_url('assets/images/place-dining-area.jpg'),
    ],
    [
        'title' => 'Exterior & Guest Arrival',
        'desc'  => 'Welcoming entrance along the highway in Santo Tomas, Batangas.',
        'img'   => resolve_media_url('assets/images/place-exterior-entrance.jpg'),
    ],
    [
        'title' => 'Private VIP Function Rooms',
        'desc'  => 'Intimate dining spaces for family celebrations and group gatherings.',
        'img'   => resolve_media_url('assets/images/place-vip-room.jpg'),
    ],
];
?>

<style>
    /* Remove extra gap under navbar so full-screen hero sits flush */
    body.bvd-body > .container[style*="margin-top:12px"]:empty {
        display: none !important;
    }

    .bvd-hero-upgraded {
        position: relative;
        width: 100%;
        min-height: calc(100vh - 64px);
        display: flex;
        align-items: center;
        background-color: var(--deep-green);
        color: var(--pure-white);
        overflow: hidden;
        margin-top: -12px;
    }

    .bvd-hero-upgraded .bvd-hero-bg {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
        object-position: center;
        opacity: 0.82;
        transform: scale(1.01);
    }

    .bvd-hero-overlay {
        position: absolute;
        inset: 0;
        background: linear-gradient(
            95deg,
            rgba(22, 28, 18, 0.90) 0%,
            rgba(28, 36, 22, 0.72) 48%,
            rgba(28, 36, 22, 0.28) 100%
        );
        z-index: 1;
    }

    .bvd-hero-upgraded .bvd-hero-content {
        position: relative;
        z-index: 2;
        max-width: 720px;
        padding: 40px 0;
    }

    .bvd-hero-location-pill {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: rgba(20, 26, 16, 0.72);
        border: 1px solid var(--border-gold);
        color: var(--muted-gold);
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.14em;
        text-transform: uppercase;
        padding: 6px 14px;
        border-radius: 999px;
        margin-bottom: 16px;
        backdrop-filter: blur(4px);
    }

    .bvd-hero-upgraded h1 {
        font-family: 'Cormorant Garamond', Georgia, serif;
        color: var(--pure-white) !important;
        font-size: clamp(2.8rem, 4.8vw, 4.1rem);
        font-weight: 700;
        line-height: 1.08;
        margin: 0 0 14px;
        text-shadow: 0 4px 18px rgba(0, 0, 0, 0.45) !important;
    }

    .bvd-hero-upgraded .bvd-hero-tagline {
        font-family: 'Cormorant Garamond', Georgia, serif;
        font-style: italic;
        font-size: clamp(1.3rem, 1.9vw, 1.65rem);
        color: #E8C77B !important;
        font-weight: 600;
        margin: 0 0 10px;
        letter-spacing: 0.01em;
    }

    .bvd-hero-upgraded .bvd-hero-loc {
        font-size: 1.04rem;
        line-height: 1.6;
        color: rgba(247, 243, 234, 0.95) !important;
        max-width: 580px;
        margin: 0 0 28px;
    }

    .bvd-hero-upgraded .bvd-hero-actions {
        display: flex;
        gap: 14px;
        flex-wrap: wrap;
        margin-bottom: 30px;
    }

    .bvd-hero-upgraded .btn-hero-primary {
        background-color: var(--muted-gold);
        color: var(--pure-white) !important;
        border: 1px solid var(--muted-gold);
        padding: 14px 30px;
        font-size: 0.96rem;
        font-weight: 700;
        border-radius: 8px;
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.25);
        transition: all 0.2s ease;
    }

    .bvd-hero-upgraded .btn-hero-primary:hover {
        filter: brightness(1.08);
        transform: translateY(-2px);
    }

    .bvd-hero-upgraded .btn-hero-outline {
        background-color: rgba(20, 26, 16, 0.65);
        color: var(--pure-white) !important;
        border: 1.5px solid rgba(247, 243, 234, 0.85);
        padding: 14px 28px;
        font-size: 0.96rem;
        font-weight: 600;
        border-radius: 8px;
        backdrop-filter: blur(4px);
        transition: all 0.2s ease;
    }

    .bvd-hero-upgraded .btn-hero-outline:hover {
        background-color: var(--pure-white);
        color: var(--deep-green) !important;
        border-color: var(--pure-white);
        transform: translateY(-2px);
    }

    .bvd-hero-upgraded .bvd-hero-pillars {
        display: flex;
        gap: 24px;
        flex-wrap: wrap;
        padding-top: 20px;
        border-top: 1px solid var(--border-gold);
        font-size: 0.88rem;
        font-weight: 500;
        color: var(--warm-cream) !important;
    }

    .bvd-hero-upgraded .bvd-hero-pillars span {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: var(--warm-cream) !important;
    }

    /* Low-Opacity Frosted Glass Panels + Pure Black Text on Home Page */
    .home-welcome-glass,
    .bvd-section-header {
        background: rgba(255, 255, 255, 0.58) !important;
        backdrop-filter: blur(10px) !important;
        -webkit-backdrop-filter: blur(10px) !important;
        border: 1px solid rgba(205, 163, 79, 0.45) !important;
        border-radius: 20px !important;
        padding: 24px 28px !important;
        box-shadow: 0 10px 28px rgba(10, 22, 14, 0.10) !important;
        margin-bottom: 24px !important;
    }

    .home-welcome-glass h2,
    .bvd-section-header h2,
    .bvd-photo-body h3,
    .bvd-menu-top-row h3 {
        color: #000000 !important;
        font-weight: 800 !important;
    }

    .home-welcome-glass p,
    .bvd-section-subtitle,
    .bvd-photo-body p,
    .bvd-menu-card p {
        color: #000000 !important;
        font-weight: 600 !important;
    }

    .home-welcome-glass .bvd-eyebrow,
    .bvd-section-header .bvd-eyebrow {
        color: #2B1D03 !important;
        font-weight: 800 !important;
    }
</style>

<section class="bvd-hero-upgraded">
    <img src="<?= e($heroImage) ?>" alt="Bella Vista Dining natural botanical restaurant setting" class="bvd-hero-bg">
    <div class="bvd-hero-overlay"></div>
    <div class="container">
        <div class="bvd-hero-content">
            <div class="bvd-hero-location-pill">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                <span style="color:#E8C77B !important;"><?= e($siteSettings['address'] ?? '') ?></span>
            </div>
            <h1><?= e($siteSettings['hero_headline'] ?? '') ?></h1>
            <p class="bvd-hero-tagline"><?= e($siteSettings['tagline'] ?? '') ?></p>
            <p class="bvd-hero-loc"><?= e($siteSettings['hero_subheadline'] ?? 'A fusion of local Filipino comfort food and continental specialties in a calm, nature-inspired setting.') ?></p>
            <div class="bvd-hero-actions">
                <a href="/bella-vista-dining/reservations.php" class="btn btn-hero-primary">Reserve a Table &rarr;</a>
                <a href="/bella-vista-dining/menu.php" class="btn btn-hero-outline">Explore Menu</a>
            </div>
            <div class="bvd-hero-pillars">
                <span>
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="var(--muted-gold)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"></path><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"></path></svg>
                    Farm-to-Table Ingredients
                </span>
                <span>
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="var(--muted-gold)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
                    Cozy &amp; Ambient Dining
                </span>
                <span>
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="var(--muted-gold)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"></path><path d="M7 2v20"></path><path d="M21 15V2v0a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"></path></svg>
                    Filipino &amp; Continental Specialties
                </span>
            </div>
        </div>
    </div>
</section>

<section class="bvd-section bvd-section-cream">
    <div class="container">
        <div class="home-welcome-glass bvd-grid-2" style="align-items:center;">
            <div>
                <span class="bvd-eyebrow">Welcome to Bella Vista Dining</span>
                <h2 style="font-size:2.15rem; margin:0 0 10px; color:#000000 !important;"><?= e($siteSettings['history_title'] ?? 'Rooted in Warmth, Harvested Fresh') ?></h2>
                <p style="margin:0 0 16px; color:#000000 !important; font-size:0.96rem; line-height:1.65;">
                    <?= nl2br(e($siteSettings['history_text'] ?? 'Bella Vista Dining brings together familiar Filipino comfort dishes and refined continental plates in a relaxed garden atmosphere. Whether you are planning a quiet family lunch, a weekend gathering, or a private celebration, every table is prepared for unhurried dining.')) ?>
                </p>
                <a href="/bella-vista-dining/about.php" class="btn btn-outline-green btn-sm">Read Our Story</a>
            </div>
            <div class="bvd-photo-card" style="box-shadow:none !important;">
                <div class="bvd-photo-frame" style="height:260px;">
                    <img src="<?= e($historyImage) ?>" alt="Bella Vista Dining history and interior seating">
                </div>
            </div>
        </div>
    </div>
</section>

<section class="bvd-section bvd-section-beige">
    <div class="container">
        <div class="bvd-section-header">
            <div>
                <span class="bvd-eyebrow">Main Courses &amp; Filipino Food</span>
                <h2>From Our Kitchen &amp; Garden</h2>
                <p class="bvd-section-subtitle">Hearty main courses and authentic Lutong-Pinoy classics freshly prepared from local farm harvests.</p>
            </div>
            <a href="/bella-vista-dining/menu.php" class="btn btn-primary btn-sm">Browse Full Menu &rarr;</a>
        </div>

        <div class="bvd-montage-grid">
            <?php foreach ($mainFilipinoDishes as $dishItem): ?>
                <article class="bvd-photo-card">
                    <div class="bvd-photo-frame">
                        <span style="position:absolute; top:10px; left:10px; z-index:2; background:#14281B; color:#E8C77B !important; font-size:0.68rem; font-weight:700; letter-spacing:0.08em; text-transform:uppercase; padding:4px 10px; border-radius:999px; border:1px solid var(--border-gold);">
                            <?= e($dishItem['category_name'] ?? 'Main Course') ?>
                        </span>
                        <img src="<?= e(resolve_media_url($dishItem['image_path'] ?? '')) ?>" alt="<?= e($dishItem['item_name'] ?? '') ?>">
                    </div>
                    <div class="bvd-photo-body">
                        <div class="bvd-menu-top-row" style="margin-bottom:6px;">
                            <h3 style="margin:0;"><?= e($dishItem['item_name'] ?? '') ?></h3>
                            <span class="bvd-menu-price"><?= format_peso((float)($dishItem['price'] ?? 0)) ?></span>
                        </div>
                        <p><?= e($dishItem['description'] ?? '') ?></p>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="bvd-section bvd-section-white">
    <div class="container">
        <div class="bvd-section-header">
            <div>
                <span class="bvd-eyebrow">House Favorites</span>
                <h2>Signature Dishes</h2>
                <p class="bvd-section-subtitle">Well-loved plates available on our digital menu for dine-in or pre-order.</p>
            </div>
            <a href="/bella-vista-dining/menu.php" class="btn btn-primary btn-sm">View Full Menu</a>
        </div>

        <div class="bvd-grid-3">
            <?php foreach ($signatureDishes as $dish): ?>
                <article class="bvd-menu-card">
                    <div>
                        <div class="bvd-photo-frame">
                            <img src="<?= e(resolve_media_url($dish['image_path'] ?? '')) ?>" alt="<?= e($dish['item_name'] ?? '') ?>">
                        </div>
                        <div class="bvd-photo-body">
                            <div class="bvd-menu-top-row">
                                <h3 style="margin:0; font-size:1.3rem;"><?= e($dish['item_name'] ?? '') ?></h3>
                                <span class="bvd-menu-price"><?= format_peso((float)($dish['price'] ?? 0)) ?></span>
                            </div>
                            <p style="margin-top:6px;"><?= e($dish['description'] ?? '') ?></p>
                        </div>
                    </div>
                    <div style="padding:0 16px 16px;">
                        <a href="/bella-vista-dining/menu.php" class="btn btn-outline-green btn-sm" style="width:100%;">Order in Menu</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="bvd-section bvd-section-forest">
    <div class="container">
        <div class="bvd-section-header">
            <div>
                <span class="bvd-eyebrow">Fresh Ingredients</span>
                <h2>Sourced for Flavor &amp; Balance</h2>
                <p class="bvd-section-subtitle">We prioritize fresh produce, quality cuts, and thoughtful preparation every day.</p>
            </div>
        </div>
        <div class="bvd-grid-3">
            <div class="bvd-card">
                <h3 style="margin-top:0;">Local Produce</h3>
                <p style="margin:0; font-size:0.9rem;">Crisp greens, heirloom vegetables, and calamansi selected for peak freshness.</p>
            </div>
            <div class="bvd-card">
                <h3 style="margin-top:0;">Slow-Simmered Craft</h3>
                <p style="margin:0; font-size:0.9rem;">Broths, sauces, and roasts prepared carefully so every bite stays rich and balanced.</p>
            </div>
            <div class="bvd-card">
                <h3 style="margin-top:0;">Honest Hospitality</h3>
                <p style="margin:0; font-size:0.9rem;">Clear reservation policies, transparent pricing, and attentive table service.</p>
            </div>
        </div>
    </div>
</section>

<section class="bvd-section bvd-section-cream">
    <div class="container">
        <div class="bvd-section-header">
            <div>
                <span class="bvd-eyebrow">Spaces &amp; Ambiance</span>
                <h2>Restaurant Gallery</h2>
                <p class="bvd-section-subtitle">Standard tables, family seating, and private rooms designed around comfort.</p>
            </div>
            <a href="/bella-vista-dining/reservations.php" class="btn btn-primary btn-sm">Book a Table</a>
        </div>

        <div class="bvd-grid-3">
            <?php foreach ($gallerySpaces as $gs): ?>
                <article class="bvd-photo-card">
                    <div class="bvd-photo-frame">
                        <img src="<?= e($gs['img']) ?>" alt="<?= e($gs['title']) ?>">
                    </div>
                    <div class="bvd-photo-body">
                        <h3><?= e($gs['title']) ?></h3>
                        <p><?= e($gs['desc']) ?></p>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="bvd-section bvd-section-beige">
    <div class="container">
        <div class="bvd-section-header">
            <div>
                <span class="bvd-eyebrow">Guest Notes</span>
                <h2>Customer Testimonials</h2>
                <p class="bvd-section-subtitle">Reflections from families and diners who visited Bella Vista Dining.</p>
            </div>
        </div>

        <?php if (empty($reviewsList)): ?>
            <div class="bvd-card">
                <p style="margin:0;">No guest reviews submitted yet. Visit our <a href="/bella-vista-dining/contact.php" style="text-decoration:underline; font-weight:700; color:#1E3F2B !important;">Contact page</a> to share your dining notes.</p>
            </div>
        <?php else: ?>
            <div class="bvd-grid-3">
                <?php foreach ($reviewsList as $rev):
                    $maskedReviewer = bvd_mask_name((string)($rev['sender_name'] ?? ''));
                    $cleanReviewMsg = bvd_clean_testimonial_message((string)($rev['message'] ?? ''));
                ?>
                    <article class="bvd-card">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                            <strong style="color:#000000 !important;"><?= e($maskedReviewer) ?></strong>
                            <span class="bvd-badge" style="background:#1E3F2B; color:#FFFFFF !important;"><?= (int)($rev['rating'] ?? 5) ?> / 5</span>
                        </div>
                        <p style="margin:0; font-size:0.9rem;"><?= e($cleanReviewMsg) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
