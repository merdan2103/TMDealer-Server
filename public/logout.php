<?php
declare(strict_types=1);

require_once '/var/www/tmdealer/app/auth.php';

tm_start_session();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /');
    exit;
}

if (!tm_csrf_validate($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Invalid request. Please return to the previous page.');
}

$lang = $_SESSION['lang'] ?? 'en';

if (!in_array($lang, ['ru', 'en', 'tk'], true)) {
    $lang = 'en';
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);
}

session_destroy();

header('Location: /login?lang=' . urlencode($lang), true, 303);
exit;
