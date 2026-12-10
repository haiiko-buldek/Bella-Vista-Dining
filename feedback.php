<?php
// File: feedback.php
declare(strict_types=1);

if (file_exists(__DIR__ . '/config/database.php')) {
    require_once __DIR__ . '/config/database.php';
}
if (file_exists(__DIR__ . '/includes/auth.php')) {
    require_once __DIR__ . '/includes/auth.php';
}
if (file_exists(__DIR__ . '/includes/functions.php')) {
    require_once __DIR__ . '/includes/functions.php';
}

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

if (!function_exists('bvd_find_existing_feedback')) {
    function bvd_find_existing_feedback(?PDO $pdo, int $uid, string $senderEmail, string $refCode): ?array {
        $refUpper = strtoupper(trim($refCode));
        if ($refUpper === '') {
            return null;
        }

        if ($pdo instanceof PDO) {
            try {
                $stmt = $pdo->prepare("
                    SELECT review_id, rating, message, created_at
                    FROM reviews
                    WHERE (user_id = :uid OR (:email <> '' AND LOWER(sender_email) = LOWER(:email)))
                      AND message LIKE :ref_prefix
                    ORDER BY review_id DESC
                    LIMIT 1
                ");
                $stmt->execute([
                    ':uid'        => $uid,
                    ':email'      => $senderEmail,
                    ':ref_prefix' => '[Receipt: ' . $refUpper . '%',
                ]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    $rawMsg = (string)($row['message'] ?? '');
                    $highlight = 'Overall Dining & Table Service';
                    $comment = $rawMsg;

                    if (preg_match('/^\[Receipt:\s*[^|\]]+\|\s*Table:\s*[^|\]]+\|\s*Highlight:\s*([^\]]+)\]\s*(.*)$/s', $rawMsg, $matches)) {
                        $highlight = trim((string)$matches[1]);
                        $comment   = trim((string)$matches[2]);
                    }

                    return [
                        'rating'       => max(1, min(5, (int)($row['rating'] ?? 5))),
                        'highlight'    => $highlight,
                        'comment'      => $comment,
                        'submitted_at' => (string)($row['created_at'] ?? ''),
                    ];
                }
            } catch (Throwable $ex) {
                // Fallback to session cache if schema differs slightly
            }
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $sessionKey = $uid . ':' . $refUpper;
        if (!empty($_SESSION['bvd_receipt_feedback'][$sessionKey]) && is_array($_SESSION['bvd_receipt_feedback'][$sessionKey])) {
            return $_SESSION['bvd_receipt_feedback'][$sessionKey];
        }

        return null;
    }
}

if (!is_logged_in()) {
    $_SESSION['redirect_after_login'] = '/bella-vista-dining/feedback.php';
    set_flash('warning', 'Please log in to leave feedback using your reservation receipt.');
    header('Location: /bella-vista-dining/login.php');
    exit;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$uid = (int)$_SESSION['user_id'];
$sessionEmail = strtolower(trim((string)($_SESSION['email'] ?? $_SESSION['user']['email'] ?? '')));
$preselectedRef = strtoupper(trim((string)($_GET['ref'] ?? '')));

$userReservations = [];
$validRefs = [];
$pdoInstance = (isset($pdo) && $pdo instanceof PDO) ? $pdo : null;

if ($pdoInstance !== null) {
    $resStmt = $pdoInstance->prepare("
        SELECT r.reservation_id, r.reference_code, r.reservation_date, r.time_slot, r.guest_count, r.status,
               t.table_name, t.table_code
        FROM reservations r
        JOIN tables t ON r.table_id = t.table_id
        WHERE r.user_id = :uid
        ORDER BY r.reservation_id DESC
    ");
    $resStmt->execute([':uid' => $uid]);
    $userReservations = $resStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($userReservations as $ur) {
        $validRefs[strtoupper((string)$ur['reference_code'])] = $ur;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid security token. Please refresh and try again.');
        header('Location: /bella-vista-dining/feedback.php');
        exit;
    }

    $refCode = strtoupper(trim((string)($_POST['reference_code'] ?? '')));
    $rating  = max(1, min(5, (int)($_POST['rating'] ?? 5)));
    $aspect  = clean_text($_POST['highlight_aspect'] ?? 'Overall Dining & Service');
    $message = clean_text($_POST['message'] ?? '');

    if ($refCode === '' || !isset($validRefs[$refCode])) {
        set_flash('error', 'Please select a valid reservation receipt before submitting feedback.');
        header('Location: /bella-vista-dining/feedback.php');
        exit;
    }

    $alreadyReviewed = bvd_find_existing_feedback($pdoInstance, $uid, $sessionEmail, $refCode);
    if ($alreadyReviewed !== null) {
        set_flash('info', "Feedback for reservation receipt {$refCode} has already been submitted. Book a new reservation or place a new order to leave another review.");
        header('Location: /bella-vista-dining/feedback.php?ref=' . urlencode($refCode) . '&done=1');
        exit;
    }

    if ($message === '') {
        set_flash('error', 'Please share your feedback message.');
        header('Location: /bella-vista-dining/feedback.php?ref=' . urlencode($refCode));
        exit;
    }

    if ($pdoInstance !== null) {
        $targetRes = $validRefs[$refCode];
        $senderName  = clean_text($_SESSION['full_name'] ?? $_SESSION['user']['full_name'] ?? 'Verified Guest');
        $senderEmail = $sessionEmail;
        $formattedReview = "[Receipt: {$refCode} | Table: {$targetRes['table_code']} | Highlight: {$aspect}] " . $message;

        $stmt = $pdoInstance->prepare("
            INSERT INTO reviews (user_id, sender_name, sender_email, rating, message, source_page)
            VALUES (:uid, :name, :email, :rating, :msg, 'reservation_receipt')
        ");
        $stmt->execute([
            ':uid'    => $uid,
            ':name'   => $senderName,
            ':email'  => $senderEmail !== '' ? $senderEmail : null,
            ':rating' => $rating,
            ':msg'    => $formattedReview,
        ]);

        $_SESSION['bvd_receipt_feedback'][$uid . ':' . $refCode] = [
            'rating'       => $rating,
            'highlight'    => $aspect,
            'comment'      => $message,
            'submitted_at' => date('Y-m-d H:i:s'),
        ];

        set_flash('success', "Thank you! Your {$rating}-star review for reservation receipt {$refCode} has been submitted.");
        header('Location: /bella-vista-dining/feedback.php?ref=' . urlencode($refCode) . '&done=1');
        exit;
    }
}

$submittedByRef = [];
foreach ($userReservations as $ur) {
    $code = strtoupper((string)$ur['reference_code']);
    $found = bvd_find_existing_feedback($pdoInstance, $uid, $sessionEmail, $code);
    if ($found !== null) {
        $submittedByRef[$code] = $found;
    }
}

$selectedRef = '';
if ($preselectedRef !== '' && isset($validRefs[$preselectedRef])) {
    $selectedRef = $preselectedRef;
} elseif (!empty($userReservations)) {
    foreach ($userReservations as $ur) {
        $code = strtoupper((string)$ur['reference_code']);
        if (!isset($submittedByRef[$code])) {
            $selectedRef = $code;
            break;
        }
    }
    if ($selectedRef === '') {
        $selectedRef = strtoupper((string)$userReservations[0]['reference_code']);
    }
}

$selectedFeedback = ($selectedRef !== '' && isset($submittedByRef[$selectedRef])) ? $submittedByRef[$selectedRef] : null;
$isDone = (isset($_GET['done']) && $_GET['done'] === '1') || ($selectedFeedback !== null);

$ratingLabels = [
    5 => 'Excellent',
    4 => 'Very Good',
    3 => 'Good',
    2 => 'Fair',
    1 => 'Needs Improvement',
];

require_once __DIR__ . '/includes/header.php';
?>

<style>
    .fb-shell {
        background: transparent !important;
        padding: 36px 0 60px;
        min-height: 80vh;
    }
    .fb-container {
        max-width: 760px;
        margin: 0 auto;
        padding: 0 20px;
    }
    .fb-card {
        background: rgba(255, 255, 255, 0.84) !important;
        backdrop-filter: blur(12px) !important;
        -webkit-backdrop-filter: blur(12px) !important;
        border: 1px solid rgba(182, 152, 92, 0.42) !important;
        border-radius: 22px;
        overflow: hidden;
        box-shadow: 0 14px 36px rgba(24, 42, 27, 0.10);
    }
    .fb-header {
        background: linear-gradient(135deg, rgba(22, 46, 31, 0.94) 0%, rgba(38, 75, 52, 0.94) 100%);
        color: #FFFFFF;
        padding: 26px 30px;
        border-bottom: 3px solid #C5A467;
    }
    .fb-eyebrow {
        display: inline-block;
        font-size: 0.68rem;
        font-weight: 700;
        letter-spacing: 0.14em;
        text-transform: uppercase;
        color: #DFC083;
        margin-bottom: 5px;
    }
    .fb-header h2 {
        font-family: 'Cormorant Garamond', serif;
        font-size: 1.95rem;
        margin: 0 0 4px;
        color: #FFFFFF;
    }
    .fb-header p {
        margin: 0;
        font-size: 0.85rem;
        color: #E3E8E2;
    }
    .fb-body {
        padding: 26px 30px 30px;
    }
    .fb-field {
        margin-bottom: 18px;
    }
    .fb-field label {
        display: block;
        font-size: 0.84rem;
        font-weight: 700;
        color: #183222;
        margin-bottom: 6px;
    }
    .fb-field select,
    .fb-field textarea {
        width: 100%;
        padding: 11px 14px;
        border-radius: 12px;
        border: 1px solid #D9D2C2;
        background: rgba(255, 255, 255, 0.9);
        font-size: 0.88rem;
        color: #183222;
    }
    .fb-field select:focus,
    .fb-field textarea:focus {
        outline: none;
        background: #FFFFFF;
        border-color: #2A543B;
    }

    .star-picker {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        gap: 8px;
    }
    @media (max-width: 560px) {
        .star-picker {
            grid-template-columns: repeat(2, 1fr);
        }
    }
    .star-option input {
        display: none;
    }
    .star-option-box {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 11px 8px;
        border-radius: 12px;
        border: 1px solid #DDD4C0;
        background: rgba(250, 248, 242, 0.88);
        cursor: pointer;
        transition: all 0.18s ease;
        text-align: center;
    }
    .star-option-box strong {
        font-size: 1rem;
        color: #B8934A;
        margin-bottom: 2px;
    }
    .star-option-box span {
        font-size: 0.72rem;
        font-weight: 600;
        color: #4D5B4F;
    }
    .star-option input:checked + .star-option-box {
        background: #1E3F2B;
        border-color: #1E3F2B;
        box-shadow: 0 6px 14px rgba(30, 63, 43, 0.2);
    }
    .star-option input:checked + .star-option-box strong {
        color: #F4D57E;
    }
    .star-option input:checked + .star-option-box span {
        color: #FFFFFF;
    }

    .fb-submitted-box {
        background: #E8F3EC;
        border: 1px solid #4A8565;
        border-radius: 16px;
        padding: 20px;
        margin-bottom: 20px;
        color: #133523;
    }
    .fb-submitted-badge {
        display: inline-block;
        background: #1E3F2B;
        color: #F4D57E;
        font-size: 0.7rem;
        font-weight: 700;
        letter-spacing: 0.1em;
        text-transform: uppercase;
        padding: 4px 10px;
        border-radius: 999px;
        margin-bottom: 8px;
    }
    .fb-submitted-box h3 {
        font-family: 'Cormorant Garamond', serif;
        font-size: 1.55rem;
        color: #183222;
        margin: 0 0 6px;
    }
    .fb-submitted-box p {
        margin: 0 0 14px;
        font-size: 0.86rem;
        line-height: 1.55;
        color: #32463A;
    }
    .fb-review-detail {
        background: rgba(255, 255, 255, 0.92);
        border: 1px solid #C6D8CD;
        border-radius: 12px;
        padding: 14px 16px;
        font-size: 0.86rem;
        color: #183222;
    }
    .fb-review-detail div + div {
        margin-top: 6px;
    }
    .fb-next-actions {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-top: 16px;
    }

    .fb-empty-gate {
        text-align: center;
        padding: 32px 20px;
        background: rgba(250, 247, 239, 0.85);
        border: 1px dashed #C5A467;
        border-radius: 16px;
    }
</style>

<section class="fb-shell">
    <div class="fb-container">
        <div class="fb-card">
            <div class="fb-header">
                <span class="fb-eyebrow">Verified Reservation Receipt</span>
                <h2>Rate &amp; Review Your Reservation</h2>
                <p>Share your dining and table reservation experience with Bella Vista Dining.</p>
            </div>

            <div class="fb-body">
                <?php if (function_exists('render_flash_messages')) { render_flash_messages(); } ?>

                <?php if (empty($userReservations)): ?>
                    <div class="fb-empty-gate">
                        <h3 style="font-family:'Cormorant Garamond', serif; color:#183222; margin:0 0 8px;">No Reservation Receipt Found</h3>
                        <p style="font-size:0.88rem; color:#5A675C; margin:0 0 18px;">
                            Reviews are exclusively available after completing a table reservation and receiving your booking receipt.
                        </p>
                        <a href="/bella-vista-dining/reservations.php" class="btn btn-primary">Reserve a Table &rarr;</a>
                    </div>
                <?php else: ?>
                    <div class="fb-field">
                        <label for="fbReceiptSelect">Select Reservation Receipt</label>
                        <select id="fbReceiptSelect" name="reference_code" form="fbReviewForm" required>
                            <?php foreach ($userReservations as $ur):
                                $code = strtoupper((string)$ur['reference_code']);
                                $isSel = ($selectedRef !== '' && strcasecmp($selectedRef, $code) === 0);
                                $hasFb = isset($submittedByRef[$code]);
                            ?>
                                <option value="<?= e($code) ?>" <?= $isSel ? 'selected' : '' ?>>
                                    <?= e($code) ?> &mdash; <?= e((string)$ur['reservation_date']) ?> (<?= e((string)$ur['time_slot']) ?>) &bull; <?= e((string)$ur['table_name']) ?><?= $hasFb ? ' [Reviewed]' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php if ($selectedFeedback !== null):
                        $fbRating = (int)$selectedFeedback['rating'];
                        $fbLabel  = $ratingLabels[$fbRating] ?? '';
                    ?>
                        <div class="fb-submitted-box">
                            <span class="fb-submitted-badge">Feedback Recorded</span>
                            <h3>Thank You for Reviewing Receipt <?= e($selectedRef) ?></h3>
                            <p>
                                You have already submitted feedback for this reservation receipt. Each reservation receipt allows one review only&mdash;make a new reservation or place a new order to submit another review.
                            </p>
                            <div class="fb-review-detail">
                                <div><strong>Rating:</strong> <?= $fbRating ?> &#9733;<?= $fbLabel !== '' ? ' (' . e($fbLabel) . ')' : '' ?></div>
                                <div><strong>Highlight:</strong> <?= e((string)$selectedFeedback['highlight']) ?></div>
                                <div><strong>Your Review:</strong> &ldquo;<?= e((string)$selectedFeedback['comment']) ?>&rdquo;</div>
                            </div>
                        </div>

                        <div class="fb-next-actions">
                            <a href="/bella-vista-dining/customer/my-reservations.php" class="btn btn-outline-green" style="flex:1; min-width:160px; text-align:center;">My Reservations</a>
                            <a href="/bella-vista-dining/reservations.php" class="btn btn-primary" style="flex:1; min-width:160px; text-align:center;">Reserve Again &rarr;</a>
                            <a href="/bella-vista-dining/menu.php" class="btn btn-outline-green" style="flex:1; min-width:160px; text-align:center;">Order Food</a>
                        </div>
                    <?php else: ?>
                        <?php if ($isDone): ?>
                            <div style="background:#E8F3EC; border:1px solid #4A8565; border-radius:12px; padding:14px 16px; margin-bottom:20px; color:#133523; font-size:0.86rem;">
                                <strong>Feedback Recorded!</strong> Thank you for reviewing your Bella Vista Dining experience.
                            </div>
                        <?php endif; ?>

                        <form id="fbReviewForm" method="POST">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                            <div class="fb-field">
                                <label>Rating</label>
                                <div class="star-picker">
                                    <?php foreach ($ratingLabels as $val => $label): ?>
                                        <label class="star-option">
                                            <input type="radio" name="rating" value="<?= $val ?>" <?= $val === 5 ? 'checked' : '' ?>>
                                            <div class="star-option-box">
                                                <strong><?= $val ?> &#9733;</strong>
                                                <span><?= e($label) ?></span>
                                            </div>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="fb-field">
                                <label>Highlight of Your Visit</label>
                                <select name="highlight_aspect">
                                    <option value="Overall Dining & Service">Overall Dining &amp; Table Service</option>
                                    <option value="Food Quality & Presentation">Food Quality &amp; Presentation</option>
                                    <option value="Table Seating & Garden Ambiance">Table Seating &amp; Garden Ambiance</option>
                                    <option value="Smooth Reservation & Receipt Checkout">Smooth Reservation &amp; Receipt Checkout</option>
                                </select>
                            </div>

                            <div class="fb-field">
                                <label>Your Review / Feedback</label>
                                <textarea name="message" rows="4" placeholder="Share your thoughts on our dishes, service, and table seating..." required></textarea>
                            </div>

                            <div style="display:flex; gap:12px; margin-top:8px;">
                                <a href="/bella-vista-dining/customer/my-reservations.php" class="btn btn-outline-green" style="flex:1; text-align:center;">My Reservations</a>
                                <button type="submit" class="btn btn-primary" style="flex:2;">Submit Feedback &rarr;</button>
                            </div>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<script>
(function () {
    const receiptSelect = document.getElementById('fbReceiptSelect');
    if (!receiptSelect) return;

    receiptSelect.addEventListener('change', function () {
        const chosen = encodeURIComponent(this.value || '');
        window.location.href = '/bella-vista-dining/feedback.php' + (chosen ? ('?ref=' + chosen) : '');
    });
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
