<?php
// File: customer/profile.php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_role(['customer', 'admin']);
$uid = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? null)) {
    $profAction = (string)($_POST['profile_action'] ?? 'update_profile');

    if ($profAction === 'update_profile') {
        $fullName = clean_text($_POST['full_name'] ?? '');
        $email    = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone    = trim((string)($_POST['phone'] ?? ''));

        [$mailOk, $mailErr] = validate_strict_email($email);

        if (!validate_full_name($fullName)) {
            set_flash('error', 'Please enter a valid alphabetic full name.');
        } elseif (!$mailOk) {
            set_flash('error', $mailErr);
        } elseif (!validate_ph_phone($phone)) {
            set_flash('error', 'Please enter a valid 11-digit (09...) or 12-digit (+639...) mobile number.');
        } else {
            $dupStmt = $pdo->prepare("SELECT user_id FROM users WHERE email = :em AND user_id != :uid LIMIT 1");
            $dupStmt->execute([':em' => $email, ':uid' => $uid]);

            if ($dupStmt->fetch()) {
                set_flash('error', 'That email address is already used by another account.');
            } else {
                $cleanPhone = preg_replace('/\D+/', '', $phone) ?? $phone;
                $updStmt = $pdo->prepare("
                    UPDATE users
                    SET full_name = :fn, email = :em, phone = :ph
                    WHERE user_id = :uid
                ");
                $updStmt->execute([
                    ':fn'  => $fullName,
                    ':em'  => $email,
                    ':ph'  => $cleanPhone,
                    ':uid' => $uid,
                ]);

                $_SESSION['full_name'] = $fullName;
                $_SESSION['email']     = $email;
                $_SESSION['phone']     = $cleanPhone;
                if (!empty($_SESSION['bvd_res_draft']) && is_array($_SESSION['bvd_res_draft'])) {
                    $_SESSION['bvd_res_draft']['customer_name']  = $fullName;
                    $_SESSION['bvd_res_draft']['customer_email'] = $email;
                    $_SESSION['bvd_res_draft']['customer_phone'] = $cleanPhone;
                }

                set_flash('success', 'Your profile details have been updated.');
            }
        }
        header('Location: /bella-vista-dining/customer/profile.php');
        exit;
    }

    if ($profAction === 'change_password') {
        $currentPass = (string)($_POST['current_password'] ?? '');
        $newPass     = (string)($_POST['new_password'] ?? '');
        $confirmPass = (string)($_POST['confirm_password'] ?? '');

        $uPassStmt = $pdo->prepare("SELECT password_hash FROM users WHERE user_id = :uid LIMIT 1");
        $uPassStmt->execute([':uid' => $uid]);
        $uPassRow = $uPassStmt->fetch();

        if (!$uPassRow || !password_verify($currentPass, (string)$uPassRow['password_hash'])) {
            set_flash('error', 'Your current password is incorrect.');
        } elseif (strlen($newPass) < 8) {
            set_flash('error', 'New password must be at least 8 characters long.');
        } elseif ($newPass !== $confirmPass) {
            set_flash('error', 'New password and confirmation password do not match.');
        } else {
            $newHash = password_hash($newPass, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password_hash = :ph WHERE user_id = :uid")
                ->execute([':ph' => $newHash, ':uid' => $uid]);
            set_flash('success', 'Your password has been changed successfully.');
        }
        header('Location: /bella-vista-dining/customer/profile.php');
        exit;
    }
}

$userStmt = $pdo->prepare("SELECT user_id, full_name, email, phone, role, created_at FROM users WHERE user_id = :uid LIMIT 1");
$userStmt->execute([':uid' => $uid]);
$userRow = $userStmt->fetch() ?: [
    'user_id'    => $uid,
    'full_name'  => (string)($_SESSION['full_name'] ?? ''),
    'email'      => (string)($_SESSION['email'] ?? ''),
    'phone'      => (string)($_SESSION['phone'] ?? ''),
    'role'       => (string)($_SESSION['role'] ?? 'customer'),
    'created_at' => date('Y-m-d'),
];

require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .cp-shell {
        background: rgba(244, 240, 230, 0.36) !important;
        padding: 32px 0 60px;
        min-height: 82vh;
    }
    .cp-container { max-width: 1200px; margin: 0 auto; padding: 0 22px; }
    .cp-hero {
        background: linear-gradient(135deg, rgba(21, 45, 30, 0.92) 0%, rgba(35, 70, 48, 0.92) 100%);
        backdrop-filter: blur(10px);
        -webkit-backdrop-filter: blur(10px);
        border: 1px solid #C5A467;
        border-radius: 20px;
        padding: 24px 28px;
        color: #FFFFFF;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 18px;
        margin-bottom: 22px;
        box-shadow: 0 14px 32px rgba(21, 45, 30, 0.16);
    }
    .cp-eyebrow { display: inline-block; font-size: 0.68rem; font-weight: 700; letter-spacing: 0.15em; text-transform: uppercase; color: #DFC083; margin-bottom: 3px; }
    .cp-hero h2 { font-family: 'Cormorant Garamond', serif; font-size: 2rem; margin: 0 0 3px; color: #FFFFFF; }
    .cp-hero p { margin: 0; font-size: 0.85rem; color: #DCE3DC; }
    .cp-nav-bar {
        background: rgba(255, 255, 255, 0.84) !important;
        backdrop-filter: blur(11px);
        -webkit-backdrop-filter: blur(11px);
        border: 1px solid rgba(182, 152, 92, 0.42);
        border-radius: 16px;
        padding: 10px 14px;
        margin-bottom: 24px;
        box-shadow: 0 6px 20px rgba(24, 42, 27, 0.06);
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
    }
    .cp-nav-pill {
        padding: 8px 16px;
        border-radius: 999px;
        font-size: 0.82rem;
        font-weight: 600;
        text-decoration: none;
        color: #263B2B;
        background: rgba(250, 248, 242, 0.85);
        border: 1px solid #E2DAC8;
        transition: all 0.2s ease;
    }
    .cp-nav-pill:hover { background: #EFE9D8; border-color: #B6985C; }
    .cp-nav-pill.is-active { background: #1E3F2B; color: #FFFFFF; border-color: #1E3F2B; }
    .cp-grid-2 {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 24px;
        align-items: start;
    }
    @media (max-width: 860px) {
        .cp-grid-2 { grid-template-columns: 1fr; }
    }
    .cp-card {
        background: rgba(255, 255, 255, 0.84) !important;
        backdrop-filter: blur(12px) !important;
        -webkit-backdrop-filter: blur(12px) !important;
        border: 1px solid rgba(182, 152, 92, 0.42) !important;
        border-radius: 18px;
        padding: 22px 24px;
        box-shadow: 0 10px 26px rgba(24, 42, 27, 0.07);
    }
    .cp-card-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding-bottom: 12px;
        margin-bottom: 16px;
        border-bottom: 1px solid rgba(205, 163, 79, 0.35);
    }
    .cp-card-head h3 { font-family: 'Cormorant Garamond', serif; font-size: 1.55rem; color: #162E1F; margin: 0; }
    .cp-meta-chip {
        display: inline-block;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: 0.73rem;
        font-weight: 700;
        background: #E6F4EC;
        color: #165B33;
        border: 1px solid #9BD4B3;
    }
</style>

<section class="cp-shell">
    <div class="cp-container">

        <div class="cp-hero">
            <div>
                <span class="cp-eyebrow">Account Settings &amp; Security</span>
                <h2>My Profile</h2>
                <p>Keep your contact information updated for reservations, receipts, and order notifications.</p>
            </div>
            <a href="/bella-vista-dining/reservations.php" class="btn btn-gold btn-sm" style="border-radius:999px; font-weight:700;">+ New Reservation</a>
        </div>

        <nav class="cp-nav-bar">
            <a href="/bella-vista-dining/customer/dashboard.php" class="cp-nav-pill">Overview</a>
            <a href="/bella-vista-dining/customer/my-reservations.php" class="cp-nav-pill">My Reservations</a>
            <a href="/bella-vista-dining/customer/my-orders.php" class="cp-nav-pill">My Orders &amp; Receipts</a>
            <a href="/bella-vista-dining/customer/order-tracking.php" class="cp-nav-pill">Track Order</a>
            <a href="/bella-vista-dining/customer/profile.php" class="cp-nav-pill is-active">My Profile</a>
            <a href="/bella-vista-dining/feedback.php" class="cp-nav-pill">Rate &amp; Feedback</a>
        </nav>

        <div class="cp-grid-2">
            <form method="POST" class="cp-card">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="profile_action" value="update_profile">

                <div class="cp-card-head">
                    <h3>Personal Information</h3>
                    <span class="cp-meta-chip"><?= e(ucfirst((string)$userRow['role'])) ?></span>
                </div>

                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" name="full_name" value="<?= e((string)$userRow['full_name']) ?>" required>
                </div>

                <div class="form-group">
                    <label>Email Address</label>
                    <input type="email" name="email" value="<?= e((string)$userRow['email']) ?>" required>
                </div>

                <div class="form-group">
                    <label>Mobile Number (PH)</label>
                    <input type="text" name="phone" value="<?= e((string)$userRow['phone']) ?>" placeholder="09XXXXXXXXX or +639XXXXXXXXX" required>
                </div>

                <?php if (!empty($userRow['created_at'])): ?>
                    <p style="font-size:0.78rem; color:#6B776D; margin:0 0 14px;">
                        Member since: <strong><?= e(date('F j, Y', strtotime((string)$userRow['created_at']))) ?></strong>
                    </p>
                <?php endif; ?>

                <button type="submit" class="btn btn-primary" style="width:100%; padding:11px;">Save Profile Changes</button>
            </form>

            <form method="POST" class="cp-card">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="profile_action" value="change_password">

                <div class="cp-card-head">
                    <h3>Change Password</h3>
                    <span style="font-size:0.76rem; color:#6B776D; font-weight:600;">Min. 8 chars</span>
                </div>

                <div class="form-group">
                    <label>Current Password</label>
                    <input type="password" name="current_password" required>
                </div>

                <div class="form-group">
                    <label>New Password</label>
                    <input type="password" name="new_password" minlength="8" required>
                </div>

                <div class="form-group">
                    <label>Confirm New Password</label>
                    <input type="password" name="confirm_password" minlength="8" required>
                </div>

                <button type="submit" class="btn btn-gold" style="width:100%; padding:11px; font-weight:700;">Update Password</button>
            </form>
        </div>

    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>