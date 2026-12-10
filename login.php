<?php
// File: login.php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    if (current_user_role() === 'admin') {
        header('Location: /bella-vista-dining/admin/dashboard.php');
    } else {
        header('Location: /bella-vista-dining/customer/dashboard.php');
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (function_exists('verify_csrf_token') && !verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $_SESSION['bvd_customer_login_error'] = 'Invalid security token. Please refresh and try again.';
        header('Location: /bella-vista-dining/login.php');
        exit;
    }

    $email      = trim((string)($_POST['email'] ?? ''));
    $password   = (string)($_POST['password'] ?? '');
    $rememberMe = !empty($_POST['remember_me']);

    $_SESSION['bvd_customer_login_email'] = $email;

    if ($email === '' || $password === '') {
        $_SESSION['bvd_customer_login_error'] = 'Please enter both your email address and password.';
        header('Location: /bella-vista-dining/login.php');
        exit;
    }

    $stmt = $pdo->prepare("SELECT user_id, full_name, email, phone, password_hash, role FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, (string)$user['password_hash'])) {
        if (($user['role'] ?? 'customer') !== 'customer') {
            $_SESSION['bvd_customer_login_error'] = 'Invalid email address or password.';
            header('Location: /bella-vista-dining/login.php');
            exit;
        }

        unset($_SESSION['bvd_customer_login_error'], $_SESSION['bvd_customer_login_email']);
        login_user($user);

        if ($rememberMe) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                session_id(),
                time() + (60 * 60 * 24 * 14),
                $params['path'],
                $params['domain'],
                (bool)$params['secure'],
                (bool)$params['httponly']
            );
        }

        $redirect = $_SESSION['redirect_after_login'] ?? '/bella-vista-dining/customer/dashboard.php';
        unset($_SESSION['redirect_after_login']);
        if (!is_string($redirect) || !str_starts_with($redirect, '/bella-vista-dining/') || str_starts_with($redirect, '/bella-vista-dining/admin/')) {
            $redirect = '/bella-vista-dining/customer/dashboard.php';
        }

        header("Location: {$redirect}");
        exit;
    }

    $_SESSION['bvd_customer_login_error'] = 'Invalid email address or password.';
    header('Location: /bella-vista-dining/login.php');
    exit;
}

$loginError = (string)($_SESSION['bvd_customer_login_error'] ?? '');
$savedEmail = (string)($_SESSION['bvd_customer_login_email'] ?? '');
unset($_SESSION['bvd_customer_login_error'], $_SESSION['bvd_customer_login_email']);

$pageTitle = 'Sign In';
include __DIR__ . '/includes/header.php';
?>

<style>
    :root {
        --bvd-forest: #1F3B2C;
        --bvd-forest-hover: #2A4E3B;
        --bvd-gold: #C89B3C;
        --bvd-cream: #FAF9F5;
        --bvd-ink: #112418;
        --bvd-muted: #4E5E53;
        --bvd-border: #D5DDD6;
    }

    .login-stage {
        min-height: calc(100vh - 160px);
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 40px 18px;
    }

    .bvd-login-card {
        position: relative;
        overflow: hidden;
        width: 100%;
        max-width: 470px;
        min-height: 500px;
        display: flex;
        flex-direction: column;
        justify-content: center;
        background: rgba(250, 249, 245, 0.96) !important;
        backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px);
        border-radius: 22px;
        padding: 28px 34px 32px;
        border: 1.5px solid rgba(200, 155, 60, 0.55) !important;
        box-shadow: 0 22px 54px rgba(13, 28, 19, 0.24) !important;
    }

    .bvd-login-inner {
        position: relative;
        z-index: 1;
        width: 100%;
    }

    .bvd-gold-rule {
        display: flex;
        align-items: center;
        gap: 12px;
        margin: 4px 0 18px;
    }

    .bvd-gold-rule::before,
    .bvd-gold-rule::after {
        content: '';
        flex: 1;
        height: 1px;
        background: linear-gradient(90deg, transparent, var(--bvd-gold), transparent);
    }

    .bvd-gold-rule--footer {
        margin: 20px 0 14px;
    }

    .bvd-login-heading {
        text-align: center;
        margin-bottom: 20px;
    }

    .bvd-login-heading h1 {
        font-family: 'Cormorant Garamond', Georgia, serif;
        font-size: 36px;
        font-weight: 700;
        line-height: 1.12;
        color: var(--bvd-forest) !important;
        margin-bottom: 6px;
    }

    .bvd-login-heading p {
        font-size: 14px;
        color: var(--bvd-muted) !important;
        margin: 0;
    }

    .bvd-login-error {
        background: #FDECEA;
        color: #991B1B;
        border: 1px solid #F3C4C1;
        border-radius: 12px;
        padding: 10px 14px;
        font-size: 13px;
        line-height: 1.4;
        margin-bottom: 14px;
    }

    .bvd-field-group {
        margin-bottom: 14px;
    }

    .bvd-sr-only {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }

    .bvd-input-box {
        display: flex;
        align-items: center;
        background: #FFFFFF;
        border: 1px solid var(--bvd-border);
        border-radius: 12px;
        transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    .bvd-input-box:focus-within {
        border-color: var(--bvd-forest);
        box-shadow: 0 0 0 3px rgba(31, 59, 44, 0.12);
    }

    .bvd-input-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding-left: 14px;
        color: var(--bvd-forest);
    }

    .bvd-input-icon svg {
        width: 18px;
        height: 18px;
    }

    .bvd-input-box input {
        width: 100%;
        border: none;
        background: transparent;
        padding: 13px 14px;
        font-family: 'Plus Jakarta Sans', sans-serif;
        font-size: 14.5px;
        color: var(--bvd-ink);
        outline: none;
    }

    .bvd-pass-btn {
        background: transparent;
        border: none;
        padding: 0 14px;
        color: var(--bvd-muted);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
    }

    .bvd-pass-btn svg {
        width: 18px;
        height: 18px;
    }

    .bvd-login-meta {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin: 14px 0 20px;
        font-size: 13px;
    }

    .bvd-remember {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        cursor: pointer;
        color: var(--bvd-ink);
    }

    .bvd-remember input {
        width: 16px;
        height: 16px;
        accent-color: var(--bvd-forest);
        cursor: pointer;
    }

    .bvd-forgot-link {
        color: var(--bvd-forest);
        font-weight: 600;
        text-decoration: none;
    }

    .bvd-login-submit {
        width: 100%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 14px 18px;
        border: none;
        border-radius: 12px;
        background: var(--bvd-forest);
        color: #FFFFFF;
        font-family: 'Plus Jakarta Sans', sans-serif;
        font-size: 15px;
        font-weight: 600;
        cursor: pointer;
        transition: background 0.2s ease;
    }

    .bvd-login-submit:hover {
        background: var(--bvd-forest-hover);
    }

    .bvd-login-foot {
        text-align: center;
        font-size: 13.5px;
        color: var(--bvd-muted);
    }

    .bvd-login-foot a {
        color: var(--bvd-forest);
        font-weight: 700;
        text-decoration: none;
    }
</style>

<main class="bvd-main login-stage">
    <div class="bvd-card bvd-login-card">
        <div class="bvd-login-inner">
            <div class="bvd-gold-rule" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="#1F3B2C">
                    <path d="M4 20C6 11 12 6 20 4C18 12 13 18 4 20Z"/>
                </svg>
            </div>

            <div class="bvd-login-heading">
                <h1>Customer Login</h1>
                <p>Access your reservation and food orders.</p>
            </div>

            <?php if ($loginError !== ''): ?>
                <div class="bvd-login-error" role="alert"><?= e($loginError) ?></div>
            <?php endif; ?>

            <form method="POST" action="/bella-vista-dining/login.php" novalidate>
                <?php if (function_exists('csrf_token')): ?>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <?php endif; ?>

                <div class="bvd-field-group">
                    <label for="bvdEmailInput" class="bvd-sr-only">Email Address</label>
                    <div class="bvd-input-box">
                        <span class="bvd-input-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="currentColor">
                                <path d="M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4-8 5-8-5V6l8 5 8-5v2z"/>
                            </svg>
                        </span>
                        <input
                            type="email"
                            id="bvdEmailInput"
                            name="email"
                            value="<?= e($savedEmail) ?>"
                            placeholder="Email Address"
                            autocomplete="email"
                            required
                        >
                    </div>
                </div>

                <div class="bvd-field-group">
                    <label for="bvdPasswordInput" class="bvd-sr-only">Password</label>
                    <div class="bvd-input-box">
                        <span class="bvd-input-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="currentColor">
                                <path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/>
                            </svg>
                        </span>
                        <input
                            type="password"
                            id="bvdPasswordInput"
                            name="password"
                            placeholder="Password"
                            autocomplete="current-password"
                            required
                        >
                        <button type="button" id="bvdTogglePassword" class="bvd-pass-btn" aria-label="Show password">
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="bvd-login-meta">
                    <label class="bvd-remember">
                        <input type="checkbox" name="remember_me" value="1">
                        <span>Remember me</span>
                    </label>
                    <a href="/bella-vista-dining/contact.php" class="bvd-forgot-link">Forgot password?</a>
                </div>

                <button type="submit" class="bvd-login-submit">
                    <span>Log In</span>
                    <span aria-hidden="true">&rarr;</span>
                </button>
            </form>

            <div class="bvd-gold-rule bvd-gold-rule--footer" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="#1F3B2C">
                    <path d="M4 20C6 11 12 6 20 4C18 12 13 18 4 20Z"/>
                </svg>
            </div>

            <div class="bvd-login-foot">
                Don&rsquo;t have an account? <a href="/bella-vista-dining/register.php">Create an account</a>
            </div>
        </div>
    </div>
</main>

<script>
(function () {
    const toggleBtn = document.getElementById('bvdTogglePassword');
    const passInput = document.getElementById('bvdPasswordInput');
    if (toggleBtn && passInput) {
        toggleBtn.addEventListener('click', function () {
            passInput.type = passInput.type === 'password' ? 'text' : 'password';
        });
    }

    document.addEventListener('click', function (event) {
        const logoutTrigger = event.target.closest('a[href*="logout.php"], button[data-logout="1"], form[action*="logout.php"] button[type="submit"]');
        if (!logoutTrigger) return;
        if (!window.confirm('Are you sure you want to logout?')) {
            event.preventDefault();
            event.stopPropagation();
        }
    }, true);
})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>