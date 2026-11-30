<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../app/api_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    api_json_response(405, [
        'success' => false,
        'message' => 'Method not allowed'
    ]);
}

try {
    $user = api_require_user();

    api_json_response(200, [
        'success' => true,
        'user' => $user
    ]);

} catch (Throwable $e) {
    error_log('TMDealer API profile error: ' . $e->getMessage());

    api_json_response(500, [
        'success' => false,
        'message' => 'Internal server error'
    ]);
}
