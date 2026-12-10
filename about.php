<?php
// File: about.php
require_once __DIR__ . '/includes/header.php';

if (!function_exists('e')) {
    function e($value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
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

$siteSettings = $siteSettings ?? [
    'tagline' => 'Lutong-Pinoy Comfort, Fresh from the Farm.',
];
?>
<style>
    .about-info-card {
        position: relative;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
        border-top: 3px solid var(--forest-green);
    }
    .about-info-card:hover {
        transform: translateY(-2px);
        box-shadow: var(--shadow-elevated);
    }
    .about-info-card.is-beige {
        border-top-color: var(--muted-gold);
        background-color: var(--soft-beige);
    }
    .about-card-head {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 8px;
    }
    .about-card-icon {
        width: 34px;
        height: 34px;
        border-radius: 8px;
        background: var(--soft-beige);
        border: 1px solid var(--border-soft);
        color: var(--forest-green);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .about-info-card.is-beige .about-card-icon {
        background: var(--warm-cream);
    }
    .about-photo-tag {
        position: absolute;
        top: 10px;
        left: 10px;
        background: var(--deep-green);
        color: var(--muted-gold);
        font-size: 0.68rem;
        font-weight: 700;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        padding: 4px 10px;
        border-radius: 999px;
        border: 1px solid var(--border-gold);
    }
</style>

<section class="bvd-section bvd-section-cream">
    <div class="container">
        <div class="bvd-section-header">
            <div>
                <span class="bvd-eyebrow">About Bella Vista Dining</span>
                <h2>Farm-to-Table Filipino &amp; Continental Dining</h2>
                <p class="bvd-section-subtitle"><?= e($siteSettings['tagline'] ?? '') ?></p>
            </div>
            <div style="display:flex; gap:10px;">
                <a href="/bella-vista-dining/menu.php" class="btn btn-outline-green btn-sm">Explore Menu</a>
                <a href="/bella-vista-dining/reservations.php" class="btn btn-primary btn-sm">Reserve a Table</a>
            </div>
        </div>

        <div class="bvd-grid-2" style="margin-bottom:18px;">
            <div class="bvd-card about-info-card">
                <div class="about-card-head">
                    <span class="about-card-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"></path><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"></path></svg>
                    </span>
                    <h3 style="margin:0; font-size:1.3rem;">About the Company</h3>
                </div>
                <p style="color:var(--muted-text); margin:0; font-size:0.88rem;">
                    Bella Vista Dining is a farm-to-table restaurant offering a cozy, ambient, and modern dining experience. It serves a fusion of local Filipino comfort food and continental specialties, designed for families, couples, and groups seeking a welcoming culinary escape.
                </p>
            </div>
            <div class="bvd-card about-info-card">
                <div class="about-card-head">
                    <span class="about-card-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
                    </span>
                    <h3 style="margin:0; font-size:1.3rem;">Company History</h3>
                </div>
                <p style="color:var(--muted-text); margin:0; font-size:0.88rem;">
                    Established alongside the Bella Vista estate in 2021, the dining hall initially catered exclusively to in-house guests. Due to strong public demand for its signature dishes and garden views, it expanded into an independent destination restaurant in Santo Tomas, Batangas.
                </p>
            </div>
        </div>

        <div class="bvd-grid-2" style="margin-bottom:24px;">
            <div class="bvd-card-beige about-info-card is-beige">
                <div class="about-card-head">
                    <span class="about-card-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 20h10"></path><path d="M10 20c5.5-2.5.8-6.4 3-10"></path><path d="M9.5 9.4c1.1.8 1.8 2.2 2.3 3.7-2 .4-3.5.4-4.8-.3-1.2-.6-2.3-1.9-3-4.2 2.8-.5 4.4 0 5.5.8z"></path><path d="M14.1 6a7 7 0 0 0-1.1 4c1.9-.1 3.3-.6 4.3-1.4 1-1 1.6-2.3 1.7-4.6-2.7.1-4 1-4.9 2z"></path></svg>
                    </span>
                    <h3 style="margin:0; font-size:1.3rem;">Farm-to-Table Philosophy</h3>
                </div>
                <p style="color:var(--muted-text); margin:0; font-size:0.88rem;">
                    We value freshness, seasonal ingredients, and transparent preparation. Every dish is crafted to highlight natural flavors without heavy artifice.
                </p>
            </div>
            <div class="bvd-card-beige about-info-card is-beige">
                <div class="about-card-head">
                    <span class="about-card-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"></path><path d="M7 2v20"></path><path d="M21 15V2v0a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"></path></svg>
                    </span>
                    <h3 style="margin:0; font-size:1.3rem;">Filipino Culinary Identity</h3>
                </div>
                <p style="color:var(--muted-text); margin:0; font-size:0.88rem;">
                    From slow-cooked classic mains to comforting broths and sweets, our menu honors homegrown flavors while welcoming continental touches.
                </p>
            </div>
        </div>

        <div class="bvd-grid-3">
            <div class="bvd-photo-card">
                <div class="bvd-photo-frame">
                    <span class="about-photo-tag">Main Hall</span>
                    <img src="<?= e(resolve_media_url('assets/images/place-dining-area.jpg')) ?>" alt="Restaurant interior dining room">
                </div>
                <div class="bvd-photo-body">
                    <h3>Interior Dining Room</h3>
                    <p>Comfortable seating, garden views, and warm natural timber tones.</p>
                </div>
            </div>
            <div class="bvd-photo-card">
                <div class="bvd-photo-frame">
                    <span class="about-photo-tag">House Specialty</span>
                    <img src="<?= e(resolve_media_url('assets/images/menu/beefkare-kare.jpg')) ?>" onerror="this.onerror=null;this.src='/bella-vista-dining/assets/images/menu/crispy-pata.jpg';" alt="Signature Filipino & Continental Plates">
                </div>
                <div class="bvd-photo-body">
                    <h3>Signature Plates</h3>
                    <p>Generous heirloom platters crafted fresh for shared family tables.</p>
                </div>
            </div>
            <div class="bvd-photo-card">
                <div class="bvd-photo-frame">
                    <span class="about-photo-tag">VIP Wing</span>
                    <img src="<?= e(resolve_media_url('assets/images/place-vip-room.jpg')) ?>" alt="Private VIP room">
                </div>
                <div class="bvd-photo-body">
                    <h3>Private Rooms</h3>
                    <p>Quiet, intimate spaces for milestones, celebrations, and group events.</p>
                </div>
            </div>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>