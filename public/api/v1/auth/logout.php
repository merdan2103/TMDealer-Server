<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../app/api_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    api_json_response(405, [
        'success' => false,
        'message' => 'Method not allowed'
    ]);
}

try {
    api_require_user();

    $authorization = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? '';

    preg_match('/^Bearer\s+([a-f0-9]{64})$/i', $authorization, $matches);

    $tokenHash = hash('sha256', $matches[1]);

    $stmt = tm_db()->prepare(
        "UPDATE api_tokens
         SET revoked_at = CURRENT_TIMESTAMP()
         WHERE token_hash = :token_hash
           AND revoked_at IS NULL"
    );

    $stmt->execute(['token_hash' => $tokenHash]);

    api_json_response(200, [
        'success' => true,
        'message' => 'Logout successful'
    ]);

} catch (Throwable $e) {
    error_log('TMDealer API logout error: ' . $e->getMessage());

    api_json_response(500, [
        'success' => false,
        'message' => 'Internal server error'
    ]);
}
