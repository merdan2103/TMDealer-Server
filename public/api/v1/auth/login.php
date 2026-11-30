<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function api_response(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    api_response(405, ['success' => false, 'message' => 'Method not allowed']);
}

require_once __DIR__ . '/../../../../app/auth.php';

try {
    $input = json_decode(file_get_contents('php://input'), true);

    if (!is_array($input)) {
        api_response(400, ['success' => false, 'message' => 'Invalid JSON']);
    }

    $login = trim((string)($input['login'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $deviceName = trim((string)($input['device_name'] ?? 'Android'));

    if ($login === '' || $password === '') {
        api_response(400, [
            'success' => false,
            'message' => 'Login and password are required'
        ]);
    }

    if (strlen($login) > 150 || strlen($password) > 1024) {
        api_response(400, ['success' => false, 'message' => 'Invalid input']);
    }

    $db = tm_db();

    $stmt = $db->prepare(
        "SELECT id, full_name, username, email, phone,
                password_hash, role, status
         FROM users
         WHERE username = :username OR email = :email
         LIMIT 1"
    );

    $stmt->execute([
        'username' => $login,
        'email' => $login
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$user ||
        !password_verify($password, $user['password_hash']) ||
        !in_array($user['role'], ['user', 'manufacturer'], true) ||
        $user['status'] !== 'active'
    ) {
        api_response(401, [
            'success' => false,
            'message' => 'Invalid credentials or account unavailable'
        ]);
    }

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);

    $deviceName = mb_substr($deviceName, 0, 150);

    $stmt = $db->prepare(
        "INSERT INTO api_tokens
            (user_id, token_hash, device_name, expires_at)
         VALUES
            (:user_id, :token_hash, :device_name,
             DATE_ADD(CURRENT_TIMESTAMP(), INTERVAL 30 DAY))"
    );

    $stmt->execute([
        'user_id' => $user['id'],
        'token_hash' => $tokenHash,
        'device_name' => $deviceName
    ]);

    $stmt = $db->prepare(
        "UPDATE users SET last_login = CURRENT_TIMESTAMP() WHERE id = :id"
    );
    $stmt->execute(['id' => $user['id']]);

    api_response(200, [
        'success' => true,
        'message' => 'Login successful',
        'token_type' => 'Bearer',
        'access_token' => $token,
        'expires_in' => 2592000,
        'user' => [
            'id' => (int)$user['id'],
            'full_name' => $user['full_name'],
            'username' => $user['username'],
            'email' => $user['email'],
            'phone' => $user['phone'],
            'role' => $user['role']
        ]
    ]);

} catch (Throwable $e) {
    error_log('TMDealer API login error: ' . $e->getMessage());

    api_response(500, [
        'success' => false,
        'message' => 'Internal server error'
    ]);
}
