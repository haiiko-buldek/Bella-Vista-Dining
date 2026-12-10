<?php
// File: logout.php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$currentRole = strtolower(trim((string)($_SESSION['role'] ?? '')));
$refererPath = (string)(parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH) ?? '');
$fromAdminArea = (strpos($refererPath, '/bella-vista-dining/admin/') !== false) || (strpos($refererPath, '/admin/') !== false);

$redirectTarget = ($currentRole === 'admin' || $fromAdminArea)
    ? '/bella-vista-dining/admin/login.php'
    : '/bella-vista-dining/login.php';

$preservedRefs = $_SESSION['bvd_used_qr_refs'] ?? null;

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'] ?: '/',
        $params['domain'] ?? '',
        (bool)$params['secure'],
        (bool)$params['httponly']
    );
}

session_destroy();

if (is_array($preservedRefs) && !empty($preservedRefs)) {
    session_start();
    $_SESSION['bvd_used_qr_refs'] = $preservedRefs;
    set_flash('success', 'You have been logged out.');
}

header('Location: ' . $redirectTarget);
exit;