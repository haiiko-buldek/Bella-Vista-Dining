<?php
require_once __DIR__ . '/../includes/auth.php';

if (is_logged_in() && current_user_role() === 'admin') {
    header('Location: /bella-vista-dining/admin/dashboard.php');
    exit;
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter your administrator credentials.';
    } else {
        $stmt = $pdo->prepare("SELECT user_id, full_name, email, phone, password_hash, role FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, (string)$user['password_hash'])) {
            if ($user['role'] !== 'admin') {
                $error = 'Access denied. This portal is restricted to authorized restaurant administrators.';
            } else {
                login_user($user);

                $redirect = $_SESSION['redirect_after_login'] ?? '/bella-vista-dining/admin/dashboard.php';
                unset($_SESSION['redirect_after_login']);

                if (!is_string($redirect) || !str_starts_with($redirect, '/bella-vista-dining/admin/')) {
                    $redirect = '/bella-vista-dining/admin/dashboard.php';
                }

                header("Location: {$redirect}");
                exit;
            }
        } else {
            $error = 'Invalid administrator email or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Portal | Bella Vista Dining</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: #16291F;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            color: #1E2420;
        }
        .admin-card {
            background: #FAF9F5;
            width: 100%;
            max-width: 420px;
            padding: 40px 34px;
            border-radius: 18px;
            box-shadow: 0 24px 50px rgba(0, 0, 0, 0.4);
            border-top: 6px solid #C89B3C;
        }
        .badge {
            display: inline-block;
            background: #EEF4EE;
            color: #1F3B2C;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1.4px;
            text-transform: uppercase;
            padding: 5px 10px;
            border-radius: 6px;
            margin-bottom: 12px;
        }
        h1 {
            font-family: 'Playfair Display', serif;
            font-size: 28px;
            color: #1F3B2C;
            margin-bottom: 6px;
        }
        .subtitle {
            font-size: 13.5px;
            color: #556058;
            margin-bottom: 24px;
            line-height: 1.5;
        }
        .alert-error {
            background: #FDECEA;
            color: #991B1B;
            border: 1px solid #F5C2C7;
            padding: 11px 14px;
            border-radius: 10px;
            font-size: 13px;
            margin-bottom: 18px;
        }
        .form-group { margin-bottom: 16px; }
        label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 6px;
        }
        input {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #CBD5CE;
            border-radius: 10px;
            font-size: 14px;
            background: #FFFFFF;
            outline: none;
        }
        input:focus { border-color: #1F3B2C; }
        .btn-admin {
            width: 100%;
            padding: 13px;
            background: #1F3B2C;
            color: #FFFFFF;
            border: none;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 6px;
        }
        .btn-admin:hover { background: #2B4F3B; }
        .back-link {
            display: block;
            text-align: center;
            margin-top: 20px;
            font-size: 13px;
            color: #4A6B53;
            text-decoration: none;
            font-weight: 600;
        }
        .back-link:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <div class="admin-card">
        <span class="badge">Staff &amp; Management</span>
        <h1>Admin Portal</h1>
        <p class="subtitle">Sign in to manage restaurant reservations, floor tables, kitchen orders, and daily reports.</p>

        <?php if ($error !== ''): ?>
            <div class="alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="login.php">
            <div class="form-group">
                <label for="email">Administrator Email</label>
                <input type="email" id="email" name="email" value="<?= htmlspecialchars($email) ?>" required placeholder="admin@bellavista.ph">
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required placeholder="••••••••">
            </div>
            <button type="submit" class="btn-admin">Access Dashboard</button>
        </form>

        <a href="../index.php" class="back-link">← Return to Public Website</a>
    </div>
</body>
</html>