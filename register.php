<?php
// File: register.php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    header('Location: /bella-vista-dining/customer/dashboard.php');
    exit;
}

function bvd_evaluate_password(string $password): array
{
    $hasLen   = mb_strlen($password) >= 8;
    $hasUpper = (bool)preg_match('/[A-Z]/', $password);
    $hasLower = (bool)preg_match('/[a-z]/', $password);
    $hasNum   = (bool)preg_match('/[0-9]/', $password);
    $hasSym   = (bool)preg_match('/[^A-Za-z0-9]/', $password);

    $score = (int)$hasLen + (int)$hasUpper + (int)$hasLower + (int)$hasNum + (int)$hasSym;

    if ($password === '' || !$hasLen || $score <= 2) {
        return [
            'level'   => 'weak',
            'allowed' => false,
            'message' => 'Weak passwords are not allowed. Choose a Good or Strong password with at least 8 characters, uppercase, lowercase, and numbers/symbols.',
        ];
    }

    if ($score === 3) {
        return [
            'level'   => 'fair',
            'allowed' => false,
            'message' => 'Fair passwords are not allowed. Add more character variety (uppercase, lowercase, number, and symbol) to reach Good or Strong.',
        ];
    }

    return [
        'level'   => ($score >= 5) ? 'strong' : 'good',
        'allowed' => true,
        'message' => ($score >= 5) ? 'Strong Password' : 'Good Password',
    ];
}

// Keep previous inputs so the user never starts over on validation error
$lastName   = '';
$firstName  = '';
$middleInit = '';
$email      = '';
$phoneLocal = '';
$errorField = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? null)) {
    $lastName   = clean_text($_POST['last_name'] ?? '');
    $firstName  = clean_text($_POST['first_name'] ?? '');
    $middleInit = strtoupper(preg_replace('/[^A-Za-z]/', '', trim((string)($_POST['middle_initial'] ?? ''))));
    if (strlen($middleInit) > 1) {
        $middleInit = substr($middleInit, 0, 1);
    }

    $email = strtolower(trim((string)($_POST['email'] ?? '')));

    // Digits only, strictly 10 digits after +63 (total 11-digit PH mobile 09XXXXXXXXX)
    $rawDigits = preg_replace('/\D+/', '', (string)($_POST['phone_local'] ?? '')) ?? '';
    if (str_starts_with($rawDigits, '63')) {
        $rawDigits = substr($rawDigits, 2);
    }
    if (str_starts_with($rawDigits, '0')) {
        $rawDigits = substr($rawDigits, 1);
    }
    $phoneLocal = substr($rawDigits, 0, 10);
    $fullPhone  = '0' . $phoneLocal; // 11-digit format (09XXXXXXXXX)

    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['confirm_password'] ?? '');

    // Combine into alphabetic full name (no period so validate_full_name() passes cleanly)
    $fullName = trim(preg_replace('/\s+/', ' ', $firstName . ' ' . $middleInit . ' ' . $lastName));

    [$emailOk, $emailErr] = validate_strict_email($email);
    $pwCheck = bvd_evaluate_password($password);

    if ($lastName === '' || !preg_match('/^[A-Za-z\s\'-]+$/', $lastName)) {
        $errorField = 'last_name';
        set_flash('error', 'Please enter a valid Last Name using letters only.');
    } elseif ($firstName === '' || !preg_match('/^[A-Za-z\s\'-]+$/', $firstName)) {
        $errorField = 'first_name';
        set_flash('error', 'Please enter a valid First Name using letters only.');
    } elseif ($middleInit !== '' && !preg_match('/^[A-Za-z]$/', $middleInit)) {
        $errorField = 'middle_initial';
        set_flash('error', 'Middle Initial must be a single letter.');
    } elseif (!validate_full_name($fullName)) {
        $errorField = 'first_name';
        set_flash('error', 'Please enter a valid name using letters only.');
    } elseif (!$emailOk) {
        $errorField = 'email';
        set_flash('error', $emailErr);
    } elseif (!preg_match('/^9\d{9}$/', $phoneLocal) || !validate_ph_phone($fullPhone)) {
        $errorField = 'phone_local';
        set_flash('error', 'Please enter a valid 11-digit Philippine mobile number (+63 9XXXXXXXXX).');
    } elseif (!$pwCheck['allowed']) {
        $errorField = 'password';
        set_flash('error', $pwCheck['message']);
    } elseif ($password !== $confirm) {
        $errorField = 'confirm_password';
        set_flash('error', 'Password confirmation does not match.');
    } else {
        $chk = $pdo->prepare("SELECT user_id FROM users WHERE email = :e LIMIT 1");
        $chk->execute([':e' => $email]);
        if ($chk->fetch()) {
            $errorField = 'email';
            set_flash('error', 'An account with this email address already exists.');
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            // Customer registration strictly assigns role = 'customer' and is_active = 1
            $ins = $pdo->prepare("
                INSERT INTO users (full_name, email, phone, password_hash, role, is_active)
                VALUES (:n, :e, :p, :h, 'customer', 1)
            ");
            $ins->execute([
                ':n' => $fullName,
                ':e' => $email,
                ':p' => $fullPhone,
                ':h' => $hash,
            ]);
            set_flash('success', 'Customer account created successfully. You may now sign in.');
            header('Location: /bella-vista-dining/login.php');
            exit;
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<style>
    .reg-name-grid {
        display: grid;
        grid-template-columns: 1.2fr 1.2fr 0.65fr;
        gap: 10px;
        margin-bottom: 14px;
    }
    @media (max-width: 520px) {
        .reg-name-grid { grid-template-columns: 1fr; }
    }
    .reg-field-error {
        border-color: #C0392B !important;
        background-color: #FFF6F5 !important;
        box-shadow: 0 0 0 3px rgba(192, 57, 43, 0.14) !important;
    }

    /* +63 Automatic Prefix Wrapper */
    .phone-prefix-wrap {
        display: flex;
        align-items: stretch;
        border: 1px solid var(--border-soft, #D5CEC0);
        border-radius: 10px;
        background: var(--pure-white, #FFFFFF);
        overflow: hidden;
        transition: border-color 0.2s, box-shadow 0.2s;
    }
    .phone-prefix-wrap:focus-within {
        border-color: var(--forest-green, #1E3F2B);
        box-shadow: 0 0 0 3px rgba(30, 63, 43, 0.12);
    }
    .phone-prefix-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 0 12px;
        background: var(--soft-beige, #EFE9DA);
        border-right: 1px solid var(--border-soft, #D5CEC0);
        font-weight: 700;
        font-size: 0.88rem;
        color: var(--deep-green, #162E1F);
        user-select: none;
    }
    .phone-prefix-input {
        flex: 1;
        border: none !important;
        box-shadow: none !important;
        background: transparent !important;
        padding: 10px 12px;
        font-size: 0.92rem;
        letter-spacing: 0.04em;
    }
    .phone-digit-counter {
        display: inline-flex;
        align-items: center;
        padding-right: 12px;
        font-size: 0.74rem;
        font-weight: 700;
        color: var(--muted-text, #6B776D);
    }

    /* Password Strength Meter */
    .pw-wrap {
        position: relative;
        display: flex;
        align-items: center;
    }
    .pw-toggle {
        position: absolute;
        right: 10px;
        background: none;
        border: none;
        font-size: 0.76rem;
        font-weight: 700;
        color: var(--forest-green, #1E3F2B);
        cursor: pointer;
        padding: 4px 6px;
    }
    .pw-meter-card {
        margin-top: 8px;
        background: var(--warm-cream, #FAF7EF);
        border: 1px solid var(--border-soft, #E2DAC8);
        border-radius: 10px;
        padding: 10px 12px;
    }
    .pw-meter-top {
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-size: 0.76rem;
        margin-bottom: 6px;
    }
    .pw-bars {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 5px;
        margin-bottom: 8px;
    }
    .pw-bar {
        height: 5px;
        border-radius: 99px;
        background: #E0D8C6;
        transition: background 0.25s ease;
    }
    .pw-rules-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 4px 10px;
        font-size: 0.73rem;
        color: var(--muted-text, #6B776D);
    }
    .pw-rule.is-met {
        color: #1B6538;
        font-weight: 600;
    }
</style>

<section class="bvd-section bvd-section-cream">
    <div class="container" style="max-width:540px;">
        <div class="bvd-card">
            <span class="bvd-eyebrow">Customer Registration</span>
            <h2 style="margin:0 0 8px;">Create Customer Account</h2>
            <p style="margin:0 0 20px; color:var(--muted-text); font-size:0.9rem;">Reserve tables, manage food orders, and save favorite dishes.</p>

            <form method="POST" id="bvdRegForm" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <!-- Last Name, First Name, Middle Initial -->
                <div class="reg-name-grid">
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="regLastName">Last Name</label>
                        <input
                            type="text"
                            id="regLastName"
                            name="last_name"
                            value="<?= e($lastName) ?>"
                            class="<?= $errorField === 'last_name' ? 'reg-field-error' : '' ?>"
                            placeholder="Dela Cruz"
                            required
                        >
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="regFirstName">First Name</label>
                        <input
                            type="text"
                            id="regFirstName"
                            name="first_name"
                            value="<?= e($firstName) ?>"
                            class="<?= $errorField === 'first_name' ? 'reg-field-error' : '' ?>"
                            placeholder="Juan"
                            required
                        >
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="regMiddleInit">M.I.</label>
                        <input
                            type="text"
                            id="regMiddleInit"
                            name="middle_initial"
                            value="<?= e($middleInit) ?>"
                            maxlength="1"
                            class="<?= $errorField === 'middle_initial' ? 'reg-field-error' : '' ?>"
                            placeholder="A"
                            style="text-align:center; text-transform:uppercase;"
                        >
                    </div>
                </div>

                <!-- Email Address -->
                <div class="form-group">
                    <label for="regEmail">Email Address</label>
                    <input
                        type="email"
                        id="regEmail"
                        name="email"
                        value="<?= e($email) ?>"
                        class="<?= $errorField === 'email' ? 'reg-field-error' : '' ?>"
                        placeholder="you@example.com"
                        required
                    >
                </div>

                <!-- Mobile Number (+63 automatic, digits only, max 11 digits total) -->
                <div class="form-group">
                    <label for="regPhoneLocal">Mobile Number</label>
                    <div class="phone-prefix-wrap <?= $errorField === 'phone_local' ? 'reg-field-error' : '' ?>">
                        <span class="phone-prefix-badge">+63</span>
                        <input
                            type="tel"
                            id="regPhoneLocal"
                            name="phone_local"
                            class="phone-prefix-input"
                            value="<?= e($phoneLocal) ?>"
                            inputmode="numeric"
                            maxlength="10"
                            placeholder="9XXXXXXXXX"
                            required
                        >
                        <span class="phone-digit-counter" id="phoneCounter">0/11</span>
                    </div>
                </div>

                <!-- Password (min. 8 characters + Weak/Fair/Good/Strong indicator) -->
                <div class="form-group">
                    <label for="regPassword">Password (min. 8 characters)</label>
                    <div class="pw-wrap">
                        <input
                            type="password"
                            id="regPassword"
                            name="password"
                            minlength="8"
                            class="<?= $errorField === 'password' ? 'reg-field-error' : '' ?>"
                            placeholder="Enter at least 8 characters"
                            required
                        >
                        <button type="button" class="pw-toggle" id="togglePwBtn">Show</button>
                    </div>

                    <div class="pw-meter-card">
                        <div class="pw-meter-top">
                            <span style="font-weight:700; color:var(--muted-text);">Password Strength</span>
                            <span id="pwStrengthLabel" style="font-weight:800; text-transform:uppercase; color:var(--muted-text);">Enter password</span>
                        </div>
                        <div class="pw-bars">
                            <div class="pw-bar" id="pwBar1"></div>
                            <div class="pw-bar" id="pwBar2"></div>
                            <div class="pw-bar" id="pwBar3"></div>
                            <div class="pw-bar" id="pwBar4"></div>
                        </div>
                        <div class="pw-rules-grid">
                            <span class="pw-rule" id="ruleLen">&#9675; Min. 8 characters</span>
                            <span class="pw-rule" id="ruleUpper">&#9675; Uppercase (A–Z)</span>
                            <span class="pw-rule" id="ruleLower">&#9675; Lowercase (a–z)</span>
                            <span class="pw-rule" id="ruleNumSym">&#9675; Number &amp; Symbol (!@#)</span>
                        </div>
                        <div id="pwPolicyHint" style="font-size:0.72rem; margin-top:6px; color:var(--muted-text);">
                            Weak and Fair passwords are not allowed—use a Good or Strong password.
                        </div>
                    </div>
                </div>

                <!-- Confirm Password -->
                <div class="form-group">
                    <label for="regConfirmPassword">Confirm Password</label>
                    <input
                        type="password"
                        id="regConfirmPassword"
                        name="confirm_password"
                        minlength="8"
                        class="<?= $errorField === 'confirm_password' ? 'reg-field-error' : '' ?>"
                        placeholder="Re-enter your password"
                        required
                    >
                    <div id="pwMatchText" style="font-size:0.75rem; margin-top:5px; font-weight:600;"></div>
                </div>

                <button type="submit" class="btn btn-primary" style="width:100%;">Register Account</button>
            </form>

            <p style="margin:16px 0 0; font-size:0.86rem; color:var(--muted-text);">
                Already have an account? <a href="/bella-vista-dining/login.php" style="font-weight:700; color:var(--forest-green);">Sign in here</a>
            </p>
        </div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const regForm = document.getElementById('bvdRegForm');

    // 1. Focus directly on whichever field had an error so the user only fixes that field
    const errEl = document.querySelector('.reg-field-error');
    if (errEl) {
        const inputInside = errEl.tagName === 'INPUT' ? errEl : errEl.querySelector('input');
        if (inputInside) inputInside.focus();
    }

    // 2. Letters-only enforcement for Last Name, First Name, Middle Initial
    ['regLastName', 'regFirstName', 'regMiddleInit'].forEach(id => {
        const el = document.getElementById(id);
        if (!el) return;
        el.addEventListener('input', function() {
            this.value = this.value.replace(/[^A-Za-z\s'-]/g, '');
            if (id === 'regMiddleInit') {
                this.value = this.value.replace(/\s+/g, '').slice(0, 1).toUpperCase();
            }
            this.classList.remove('reg-field-error');
        });
    });

    // 3. Mobile Number: +63 automatic, numbers only, strictly 11 digits total (0 + 10 digits)
    const phoneInput = document.getElementById('regPhoneLocal');
    const phoneCounter = document.getElementById('phoneCounter');

    function syncPhoneInput() {
        if (!phoneInput) return;
        let digits = phoneInput.value.replace(/\D/g, '');
        if (digits.startsWith('63')) digits = digits.slice(2);
        if (digits.startsWith('0')) digits = digits.slice(1);
        digits = digits.slice(0, 10);
        phoneInput.value = digits;

        const totalDigits = digits.length > 0 ? digits.length + 1 : 0;
        if (phoneCounter) {
            phoneCounter.textContent = `${totalDigits}/11`;
            phoneCounter.style.color = (totalDigits === 11 && digits.startsWith('9')) ? '#1B6538' : '#6B776D';
        }
    }

    if (phoneInput) {
        phoneInput.addEventListener('input', function() {
            syncPhoneInput();
            const wrap = this.closest('.phone-prefix-wrap');
            if (wrap) wrap.classList.remove('reg-field-error');
        });
        syncPhoneInput();
    }

    // 4. Password Strength Detector (Weak & Fair blocked; Good & Strong allowed)
    const pwInput = document.getElementById('regPassword');
    const confirmInput = document.getElementById('regConfirmPassword');
    const toggleBtn = document.getElementById('togglePwBtn');
    const strengthLabel = document.getElementById('pwStrengthLabel');
    const policyHint = document.getElementById('pwPolicyHint');
    const bars = [
        document.getElementById('pwBar1'),
        document.getElementById('pwBar2'),
        document.getElementById('pwBar3'),
        document.getElementById('pwBar4')
    ];
    const ruleLen = document.getElementById('ruleLen');
    const ruleUpper = document.getElementById('ruleUpper');
    const ruleLower = document.getElementById('ruleLower');
    const ruleNumSym = document.getElementById('ruleNumSym');
    const matchText = document.getElementById('pwMatchText');

    if (toggleBtn && pwInput) {
        toggleBtn.addEventListener('click', function() {
            const hidden = pwInput.type === 'password';
            pwInput.type = hidden ? 'text' : 'password';
            if (confirmInput) confirmInput.type = hidden ? 'text' : 'password';
            this.textContent = hidden ? 'Hide' : 'Show';
        });
    }

    function getPasswordState(val) {
        const hasLen = val.length >= 8;
        const hasUpper = /[A-Z]/.test(val);
        const hasLower = /[a-z]/.test(val);
        const hasNum = /[0-9]/.test(val);
        const hasSym = /[^A-Za-z0-9]/.test(val);
        const hasNumAndSym = hasNum && hasSym;

        let score = 0;
        if (hasLen) score++;
        if (hasUpper) score++;
        if (hasLower) score++;
        if (hasNum) score++;
        if (hasSym) score++;

        if (val.length === 0) {
            return { level: 'empty', allowed: false, label: 'Enter password', color: '#6B776D', barsCount: 0, hasLen, hasUpper, hasLower, hasNumAndSym };
        }
        if (!hasLen || score <= 2) {
            return { level: 'weak', allowed: false, label: 'Weak Password', color: '#C0392B', barsCount: 1, hasLen, hasUpper, hasLower, hasNumAndSym };
        }
        if (score === 3) {
            return { level: 'fair', allowed: false, label: 'Fair Password', color: '#D35400', barsCount: 2, hasLen, hasUpper, hasLower, hasNumAndSym };
        }
        if (score === 4) {
            return { level: 'good', allowed: true, label: 'Good Password', color: '#2E7D32', barsCount: 3, hasLen, hasUpper, hasLower, hasNumAndSym };
        }
        return { level: 'strong', allowed: true, label: 'Strong Password', color: '#1B6538', barsCount: 4, hasLen, hasUpper, hasLower, hasNumAndSym };
    }

    function evaluatePassword() {
        const val = pwInput.value || '';
        const state = getPasswordState(val);

        ruleLen.classList.toggle('is-met', state.hasLen);
        ruleLen.innerHTML = (state.hasLen ? '&#10003;' : '&#9675;') + ' Min. 8 characters';

        ruleUpper.classList.toggle('is-met', state.hasUpper);
        ruleUpper.innerHTML = (state.hasUpper ? '&#10003;' : '&#9675;') + ' Uppercase (A–Z)';

        ruleLower.classList.toggle('is-met', state.hasLower);
        ruleLower.innerHTML = (state.hasLower ? '&#10003;' : '&#9675;') + ' Lowercase (a–z)';

        ruleNumSym.classList.toggle('is-met', state.hasNumAndSym);
        ruleNumSym.innerHTML = (state.hasNumAndSym ? '&#10003;' : '&#9675;') + ' Number &amp; Symbol (!@#)';

        bars.forEach((b, idx) => {
            b.style.background = idx < state.barsCount ? state.color : '#E0D8C6';
        });

        strengthLabel.textContent = state.label;
        strengthLabel.style.color = state.color;

        if (policyHint) {
            if (state.level === 'weak' || state.level === 'fair') {
                policyHint.textContent = state.label + ' is not allowed. Please choose a Good or Strong password.';
                policyHint.style.color = state.color;
            } else if (state.allowed) {
                policyHint.textContent = state.label + ' meets security requirements.';
                policyHint.style.color = '#1B6538';
            } else {
                policyHint.textContent = 'Weak and Fair passwords are not allowed—use a Good or Strong password.';
                policyHint.style.color = '#6B776D';
            }
        }

        checkPasswordMatch();
        return state;
    }

    function checkPasswordMatch() {
        if (!confirmInput || !matchText) return;
        const p1 = pwInput.value;
        const p2 = confirmInput.value;
        if (!p2) {
            matchText.textContent = '';
            return;
        }
        if (p1 === p2) {
            matchText.textContent = '✓ Passwords match';
            matchText.style.color = '#1B6538';
            confirmInput.classList.remove('reg-field-error');
        } else {
            matchText.textContent = '✕ Passwords do not match';
            matchText.style.color = '#C0392B';
        }
    }

    if (pwInput) {
        pwInput.addEventListener('input', function() {
            this.classList.remove('reg-field-error');
            evaluatePassword();
        });
        evaluatePassword();
    }

    if (confirmInput) {
        confirmInput.addEventListener('input', checkPasswordMatch);
    }

    if (regForm && pwInput) {
        regForm.addEventListener('submit', function(e) {
            const state = evaluatePassword();
            if (!state.allowed) {
                e.preventDefault();
                pwInput.classList.add('reg-field-error');
                pwInput.focus();
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>