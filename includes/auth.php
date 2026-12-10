<?php
// File: includes/auth.php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']) && !empty($_SESSION['role']);
}

function current_user_role(): string
{
    $role = (string)($_SESSION['role'] ?? 'customer');
    return in_array($role, ['customer', 'admin'], true) ? $role : 'customer';
}

function require_login(string $redirectTo = '/bella-vista-dining/login.php'): void
{
    if (!is_logged_in()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? $redirectTo;
        header("Location: {$redirectTo}");
        exit;
    }
}

function require_role(array $allowedRoles): void
{
    $loginUrl = in_array('admin', $allowedRoles, true)
        ? '/bella-vista-dining/login.php?role=admin'
        : '/bella-vista-dining/login.php?role=customer';

    require_login($loginUrl);

    $role = current_user_role();
    if (!in_array($role, $allowedRoles, true)) {
        http_response_code(403);
        if ($role === 'admin') {
            header('Location: /bella-vista-dining/admin/dashboard.php');
        } else {
            header('Location: /bella-vista-dining/customer/dashboard.php');
        }
        exit;
    }
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id']   = (int)$user['user_id'];
    $_SESSION['full_name'] = (string)$user['full_name'];
    $_SESSION['email']     = (string)$user['email'];
    $_SESSION['phone']     = (string)($user['phone'] ?? '');
    $_SESSION['role']      = ($user['role'] === 'admin') ? 'admin' : 'customer';
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool)$params['secure'],
            (bool)$params['httponly']
        );
    }
    session_destroy();
}