<?php
// File: contact.php
require_once __DIR__ . '/includes/header.php';

if (!function_exists('e')) {
    function e($value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('clean_text')) {
    function clean_text($value): string {
        return trim(strip_tags((string)($value ?? '')));
    }
}

if (!function_exists('validate_full_name')) {
    function validate_full_name(string $name): bool {
        return (bool)preg_match('/^[A-Za-z\s.\'-]{2,120}$/u', trim($name));
    }
}

if (!function_exists('set_flash')) {
    function set_flash(string $type, string $message): void {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $_SESSION['flash_messages'][] = [
            'type'    => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string)$_SESSION['csrf_token'];
    }
}

if (!function_exists('verify_csrf_token')) {
    function verify_csrf_token(?string $token): bool {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        if (empty($token) || empty($_SESSION['csrf_token'])) {
            return false;
        }
        return hash_equals((string)$_SESSION['csrf_token'], (string)$token);
    }
}

if (!function_exists('is_logged_in')) {
    function is_logged_in(): bool {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        return !empty($_SESSION['user_id']);
    }
}

if (!function_exists('resolve_media_url')) {
    function resolve_media_url(?string $path, string $fallback = '/bella-vista-dining/assets/images/placeholder.jpg'): string {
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
    'address'         => 'Beside SM City Sto. Tomas, San Roque, Santo Tomas, Batangas',
    'phone'           => '+63 917 555 0198',
    'email'           => 'reservations@bellavista.ph',
    'operating_days'  => 'Tuesday – Sunday (Closed Mondays)',
    'operating_hours' => '10:00 AM – 10:00 PM',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? null)) {
    $senderName   = clean_text($_POST['sender_name'] ?? '');
    $senderEmail  = strtolower(trim((string)($_POST['sender_email'] ?? '')));
    $inquiryTopic = clean_text($_POST['inquiry_topic'] ?? 'General Table & Dining Inquiry');
    $message      = clean_text($_POST['message'] ?? '');

    if (!validate_full_name($senderName)) {
        set_flash('error', 'Please enter a valid alphabetic name.');
    } elseif ($senderEmail !== '' && !filter_var($senderEmail, FILTER_VALIDATE_EMAIL)) {
        set_flash('error', 'Please enter a valid email address.');
    } elseif ($message === '') {
        set_flash('error', 'Please enter your inquiry message.');
    } elseif (isset($pdo) && $pdo instanceof PDO) {
        $uid = is_logged_in() ? (int)$_SESSION['user_id'] : null;
        $formattedInquiry = "[Inquiry: {$inquiryTopic}] " . $message;

        $stmt = $pdo->prepare("
            INSERT INTO reviews (user_id, sender_name, sender_email, rating, message, source_page)
            VALUES (:uid, :name, :email, 5, :msg, 'contact_inquiry')
        ");
        $stmt->execute([
            ':uid'   => $uid,
            ':name'  => $senderName,
            ':email' => $senderEmail !== '' ? $senderEmail : null,
            ':msg'   => $formattedInquiry,
        ]);
        set_flash('success', 'Thank you for contacting Bella Vista Dining. Your inquiry has been recorded.');
        header('Location: /bella-vista-dining/contact.php');
        exit;
    }
}
?>

<style>
    .contact-shell {
        background: transparent !important;
        padding: 36px 0 60px;
        position: relative;
        overflow: hidden;
    }
    .contact-container {
        max-width: 1180px;
        margin: 0 auto;
        padding: 0 22px;
        position: relative;
        z-index: 1;
    }

    /* Decorative Hero Header */
    .contact-hero-head {
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
        flex-wrap: wrap;
        gap: 16px;
        margin-bottom: 26px;
        padding: 20px 24px;
        background: rgba(255, 255, 255, 0.80);
        backdrop-filter: blur(11px);
        -webkit-backdrop-filter: blur(11px);
        border: 1px solid rgba(182, 152, 92, 0.42);
        border-radius: 18px;
        box-shadow: 0 8px 24px rgba(24, 42, 27, 0.06);
    }
    .contact-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.14em;
        text-transform: uppercase;
        color: #8A6B32;
        margin-bottom: 6px;
    }
    .contact-eyebrow::before {
        content: '';
        width: 24px;
        height: 1.5px;
        background: #B8934A;
    }
    .contact-hero-head h2 {
        font-family: 'Cormorant Garamond', serif;
        font-size: 2.35rem;
        font-weight: 700;
        color: #162E1F;
        margin: 0 0 4px;
        line-height: 1.15;
    }
    .contact-hero-sub {
        margin: 0;
        font-size: 0.9rem;
        color: #556357;
    }
    .contact-open-pill {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: rgba(255, 255, 255, 0.9);
        border: 1px solid rgba(182, 152, 92, 0.45);
        padding: 8px 16px;
        border-radius: 999px;
        font-size: 0.8rem;
        font-weight: 600;
        color: #183222;
        box-shadow: 0 4px 14px rgba(24, 42, 27, 0.05);
    }
    .contact-pulse-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: #2E7D4E;
        box-shadow: 0 0 0 4px rgba(46, 125, 78, 0.18);
    }

    /* Main 2-Column Grid */
    .contact-main-grid {
        display: grid;
        grid-template-columns: 1fr 1.08fr;
        gap: 26px;
        align-items: stretch;
        margin-bottom: 26px;
    }
    @media (max-width: 900px) {
        .contact-main-grid {
            grid-template-columns: 1fr;
        }
    }

    .contact-card {
        background: rgba(255, 255, 255, 0.84) !important;
        backdrop-filter: blur(12px) !important;
        -webkit-backdrop-filter: blur(12px) !important;
        border: 1px solid rgba(182, 152, 92, 0.42) !important;
        border-radius: 20px;
        padding: 26px 28px;
        box-shadow: 0 12px 30px rgba(24, 42, 27, 0.08);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        position: relative;
        overflow: hidden;
    }
    .contact-card::after {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 4px;
        background: linear-gradient(90deg, #1E3F2B 0%, #C5A467 50%, #1E3F2B 100%);
    }
    .contact-card-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        border-bottom: 1px solid rgba(205, 163, 79, 0.35);
        padding-bottom: 12px;
        margin-bottom: 18px;
    }
    .contact-card-head h3 {
        font-family: 'Cormorant Garamond', serif;
        font-size: 1.62rem;
        font-weight: 700;
        color: #162E1F;
        margin: 0;
    }
    .contact-tag {
        font-size: 0.68rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        background: rgba(246, 241, 228, 0.9);
        color: #1E3F2B;
        border: 1px solid rgba(197, 164, 103, 0.45);
        padding: 4px 11px;
        border-radius: 999px;
    }

    /* Info Item Tiles */
    .info-tile-list {
        display: flex;
        flex-direction: column;
        gap: 12px;
        margin-bottom: 18px;
    }
    .info-tile {
        display: flex;
        align-items: flex-start;
        gap: 13px;
        background: rgba(250, 247, 239, 0.85);
        border: 1px solid #EBE3D1;
        border-radius: 13px;
        padding: 12px 14px;
        transition: border-color 0.2s, transform 0.2s;
    }
    .info-tile:hover {
        border-color: #C5A467;
        transform: translateX(2px);
    }
    .info-tile-icon {
        width: 38px;
        height: 38px;
        border-radius: 10px;
        background: linear-gradient(135deg, #1D3E2A 0%, #2C553B 100%);
        color: #DFC083;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .info-tile-text span {
        display: block;
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #6B776D;
        margin-bottom: 2px;
    }
    .info-tile-text strong {
        display: block;
        font-size: 0.9rem;
        color: #183222;
        line-height: 1.4;
    }

    .social-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        padding-top: 14px;
        border-top: 1px dashed #DFD6C3;
    }
    .social-links {
        display: flex;
        gap: 10px;
    }
    .social-pill-btn {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 8px 15px;
        border-radius: 999px;
        background: rgba(250, 247, 239, 0.9);
        border: 1px solid #D6CBB4;
        color: #183222;
        font-size: 0.82rem;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.2s ease;
    }
    .social-pill-btn:hover {
        background: #1E3F2B;
        color: #FFFFFF;
        border-color: #1E3F2B;
    }

    /* Inquiry Form Controls */
    .inq-grid-2 {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 14px;
    }
    @media (max-width: 560px) {
        .inq-grid-2 {
            grid-template-columns: 1fr;
        }
    }
    .inq-field {
        margin-bottom: 14px;
    }
    .inq-field label {
        display: block;
        font-size: 0.82rem;
        font-weight: 600;
        color: #183222;
        margin-bottom: 5px;
    }
    .inq-field input,
    .inq-field select,
    .inq-field textarea {
        width: 100%;
        padding: 10px 13px;
        border-radius: 11px;
        border: 1px solid #D9D2C2;
        background: rgba(255, 255, 255, 0.9);
        font-size: 0.88rem;
        color: #183222;
        transition: border-color 0.2s, background 0.2s;
    }
    .inq-field input:focus,
    .inq-field select:focus,
    .inq-field textarea:focus {
        outline: none;
        background: #FFFFFF;
        border-color: #2A543B;
    }
    .inq-note-strip {
        display: flex;
        align-items: center;
        gap: 9px;
        background: rgba(247, 242, 230, 0.88);
        border: 1px solid rgba(197, 164, 103, 0.42);
        border-radius: 10px;
        padding: 10px 13px;
        font-size: 0.79rem;
        color: #4B574C;
        margin-bottom: 16px;
    }

    /* Bottom Map + Ambiance Showcase Grid */
    .contact-bottom-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 26px;
    }
    @media (max-width: 900px) {
        .contact-bottom-grid {
            grid-template-columns: 1fr;
        }
    }
    .showcase-card {
        background: rgba(255, 255, 255, 0.84) !important;
        backdrop-filter: blur(12px) !important;
        -webkit-backdrop-filter: blur(12px) !important;
        border: 1px solid rgba(182, 152, 92, 0.42) !important;
        border-radius: 20px;
        overflow: hidden;
        box-shadow: 0 12px 30px rgba(24, 42, 27, 0.08);
        display: flex;
        flex-direction: column;
    }
    .showcase-card iframe {
        width: 100%;
        height: 100%;
        min-height: 320px;
        border: 0;
        display: block;
    }
    .showcase-photo-wrap {
        height: 230px;
        overflow: hidden;
    }
    .showcase-photo-wrap img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    .showcase-photo-body {
        padding: 18px 22px;
        background: transparent;
    }
    .showcase-photo-body h3 {
        font-family: 'Cormorant Garamond', serif;
        font-size: 1.45rem;
        color: #162E1F;
        margin: 0 0 4px;
    }
    .showcase-photo-body p {
        margin: 0;
        font-size: 0.85rem;
        color: #556357;
    }
</style>

<section class="contact-shell">
    <div class="contact-container">

        <div class="contact-hero-head">
            <div>
                <span class="contact-eyebrow">Contact &amp; Location</span>
                <h2>Visit Bella Vista Dining</h2>
                <p class="contact-hero-sub"><?= e($siteSettings['address'] ?? '') ?></p>
            </div>
            <div class="contact-open-pill">
                <i class="contact-pulse-dot"></i>
                <span><?= e($siteSettings['operating_days'] ?? '') ?> &bull; <?= e($siteSettings['operating_hours'] ?? '') ?></span>
            </div>
        </div>

        <div class="contact-main-grid">
            <!-- LEFT CARD: RESTAURANT DETAILS -->
            <div class="contact-card">
                <div>
                    <div class="contact-card-head">
                        <h3>Restaurant Details</h3>
                        <span class="contact-tag">Batangas Flagship</span>
                    </div>

                    <div class="info-tile-list">
                        <div class="info-tile">
                            <div class="info-tile-icon">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                            </div>
                            <div class="info-tile-text">
                                <span>Address</span>
                                <strong><?= e($siteSettings['address'] ?? '') ?></strong>
                            </div>
                        </div>

                        <div class="info-tile">
                            <div class="info-tile-icon">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                            </div>
                            <div class="info-tile-text">
                                <span>Contact Number</span>
                                <strong><?= e($siteSettings['phone'] ?? '') ?></strong>
                            </div>
                        </div>

                        <div class="info-tile">
                            <div class="info-tile-icon">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
                            </div>
                            <div class="info-tile-text">
                                <span>Email</span>
                                <strong><?= e($siteSettings['email'] ?? '') ?></strong>
                            </div>
                        </div>

                        <div class="info-tile">
                            <div class="info-tile-icon">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                            </div>
                            <div class="info-tile-text">
                                <span>Operating Days &amp; Opening Hours</span>
                                <strong><?= e($siteSettings['operating_days'] ?? '') ?> &bull; <?= e($siteSettings['operating_hours'] ?? '') ?></strong>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="social-row">
                    <div class="social-links">
                        <a href="https://facebook.com" target="_blank" rel="noopener" class="social-pill-btn">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"></path></svg>
                            <span>Facebook</span>
                        </a>
                        <a href="https://instagram.com" target="_blank" rel="noopener" class="social-pill-btn">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"></rect><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"></path><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"></line></svg>
                            <span>Instagram</span>
                        </a>
                    </div>
                    <a href="/bella-vista-dining/reservations.php" style="font-size:0.82rem; font-weight:700; color:#1E3F2B; text-decoration:none;">Reserve a Table &rarr;</a>
                </div>
            </div>

            <!-- RIGHT CARD: SEND AN INQUIRY ONLY (NO REVIEW) -->
            <div class="contact-card">
                <form method="POST" style="display:flex; flex-direction:column; justify-content:space-between; height:100%;">
                    <div>
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                        <div class="contact-card-head">
                            <h3>Send an Inquiry</h3>
                            <span class="contact-tag">Direct Concierge</span>
                        </div>

                        <div class="inq-grid-2">
                            <div class="inq-field">
                                <label>Full Name</label>
                                <input type="text" name="sender_name" data-validate="name" value="<?= e($_SESSION['full_name'] ?? '') ?>" placeholder="Enter your full name" required>
                            </div>

                            <div class="inq-field">
                                <label>Email Address</label>
                                <input type="email" name="sender_email" value="<?= e($_SESSION['email'] ?? '') ?>" placeholder="you@example.com">
                            </div>
                        </div>

                        <div class="inq-field">
                            <label>Inquiry Topic</label>
                            <select name="inquiry_topic">
                                <option value="Table Reservation & Seating">Table Reservation &amp; Seating</option>
                                <option value="VIP Function Rooms & Private Events">VIP Function Rooms &amp; Private Events</option>
                                <option value="Menu, Allergens & Dietary Notes">Menu, Allergens &amp; Dietary Notes</option>
                                <option value="Group Catering & Packages">Group Catering &amp; Packages</option>
                                <option value="General Inquiry">General Inquiry</option>
                            </select>
                        </div>

                        <div class="inq-field">
                            <label>Message / Inquiry</label>
                            <textarea name="message" rows="4" placeholder="Write your question or inquiry here..." required></textarea>
                        </div>

                        <div class="inq-note-strip">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#8A6B32" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
                            <span>Already received your reservation receipt? Rate and review your visit on our <a href="/bella-vista-dining/feedback.php" style="color:#1E3F2B; font-weight:700; text-decoration:underline;">Reservation Feedback page</a>.</span>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary" style="width:100%; padding:12px; border-radius:11px;">Send Inquiry &rarr;</button>
                </form>
            </div>
        </div>

        <!-- BOTTOM SHOWCASE: GOOGLE MAP + EXTERIOR FACADE -->
        <div class="contact-bottom-grid">
            <div class="showcase-card">
                <iframe
                    src="https://www.google.com/maps?q=SM+City+Sto.+Tomas,+San+Roque,+Santo+Tomas,+Batangas&output=embed"
                    loading="lazy"
                    referrerpolicy="no-referrer-when-downgrade"
                    title="Bella Vista Dining Santo Tomas Batangas Location Map"
                ></iframe>
            </div>

            <div class="showcase-card">
                <div class="showcase-photo-wrap">
                    <img src="<?= e(resolve_media_url('assets/images/place-exterior-entrance.jpg')) ?>" alt="Bella Vista Dining exterior facade">
                </div>
                <div class="showcase-photo-body">
                    <h3>Santo Tomas, Batangas</h3>
                    <p>Located near SM City Sto. Tomas along the highway with convenient guest access.</p>
                </div>
            </div>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>