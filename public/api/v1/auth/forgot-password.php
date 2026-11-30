<?php
declare(strict_types=1);

require_once '/var/www/tmdealer/app/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function tm_forgot_response(): void
{
    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'If an eligible account exists, a password reset link will be sent.'
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed'
    ]);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$email = strtolower(trim((string) ($data['email'] ?? '')));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid email address'
    ]);
    exit;
}

$pdo = tm_db();
$userId = null;
$tokenHash = null;

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "SELECT id, full_name, email, status,
                TIMESTAMPDIFF(
                    SECOND,
                    (
                        SELECT MAX(pr.created_at)
                        FROM password_resets pr
                        WHERE pr.user_id = users.id
                    ),
                    NOW()
                ) AS seconds_since_request
         FROM users
         WHERE email = :email
         LIMIT 1
         FOR UPDATE"
    );

    $stmt->execute(['email' => $email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$user ||
        !in_array($user['status'], ['pending', 'active'], true)
    ) {
        $pdo->commit();
        tm_forgot_response();
    }

    if (
        $user['seconds_since_request'] !== null &&
        (int) $user['seconds_since_request'] < 60
    ) {
        $pdo->commit();
        tm_forgot_response();
    }

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $userId = (int) $user['id'];

    $delete = $pdo->prepare(
        'DELETE FROM password_resets WHERE user_id = :user_id'
    );
    $delete->execute(['user_id' => $userId]);

    $insert = $pdo->prepare(
        "INSERT INTO password_resets
            (user_id, token_hash, expires_at, created_at)
         VALUES
            (:user_id, :token_hash, DATE_ADD(NOW(), INTERVAL 30 MINUTE), NOW())"
    );

    $insert->execute([
        'user_id' => $userId,
        'token_hash' => $tokenHash
    ]);

    $pdo->commit();

    $resetUrl = 'https://tmdealer.nstruebel.com/reset-password?token='
        . rawurlencode($token);

    try {
        tm_send_password_reset_email(
            (string) $user['email'],
            (string) $user['full_name'],
            $resetUrl
        );
    } catch (Throwable $mailError) {
        error_log(
            'TMDealer password reset email error: '
            . $mailError->getMessage()
        );

        $delete = $pdo->prepare(
            'DELETE FROM password_resets
             WHERE user_id = :user_id AND token_hash = :token_hash'
        );

        $delete->execute([
            'user_id' => $userId,
            'token_hash' => $tokenHash
        ]);
    }

    tm_forgot_response();

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('TMDealer forgot password error: ' . $e->getMessage());

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Password reset is temporarily unavailable.'
    ]);
}
