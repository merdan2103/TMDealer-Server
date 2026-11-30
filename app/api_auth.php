<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function api_json_response(int $status, array $data): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

function api_require_user(): array
{
    $authorization = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? '';

    if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', $authorization, $matches)) {
        api_json_response(401, [
            'success' => false,
            'message' => 'Authentication required'
        ]);
    }

    $tokenHash = hash('sha256', $matches[1]);
    $db = tm_db();

    $stmt = $db->prepare(
        "SELECT
            t.id AS token_id,
            u.id,
            u.full_name,
            u.username,
            u.email,
            u.phone,
            u.role,
            u.status
         FROM api_tokens t
         INNER JOIN users u ON u.id = t.user_id
         WHERE t.token_hash = :token_hash
           AND t.revoked_at IS NULL
           AND t.expires_at > CURRENT_TIMESTAMP()
           AND u.role IN ('user', 'manufacturer')
           AND u.status = 'active'
         LIMIT 1"
    );

    $stmt->execute(['token_hash' => $tokenHash]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        api_json_response(401, [
            'success' => false,
            'message' => 'Invalid or expired token'
        ]);
    }

    $update = $db->prepare(
        "UPDATE api_tokens
         SET last_used_at = CURRENT_TIMESTAMP()
         WHERE id = :id"
    );
    $update->execute(['id' => $user['token_id']]);

    $user['token_id'] = (int)$user['token_id'];
    $user['id'] = (int)$user['id'];

    return $user;
}
