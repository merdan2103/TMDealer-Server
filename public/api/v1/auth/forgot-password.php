<?php
declare(strict_types=1);

require_once '/var/www/tmdealer/app/auth.php';
tm_start_session();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function tm_password_recovery_json(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    tm_password_recovery_json(405, ['success' => false, 'message' => 'Method not allowed']);
}

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    tm_password_recovery_json(400, ['success' => false, 'message' => 'Invalid request']);
}

$action = (string)($data['action'] ?? 'request');
$pdo = tm_db();

if ($action === 'request') {
    $email = strtolower(trim((string)($data['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        tm_password_recovery_json(400, ['success' => false, 'message' => 'Invalid email address']);
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "SELECT id, full_name, email, status,
                    TIMESTAMPDIFF(SECOND,
                        (SELECT MAX(pr.created_at) FROM password_resets pr WHERE pr.user_id = users.id),
                        NOW()) AS seconds_since_request
             FROM users WHERE email = :email LIMIT 1 FOR UPDATE"
        );
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || !in_array($user['status'], ['pending', 'active'], true)
            || ($user['seconds_since_request'] !== null && (int)$user['seconds_since_request'] < 60)) {
            $pdo->commit();
            $_SESSION['password_reset_user_id'] = 0;
            $_SESSION['password_reset_attempts'] = 0;
            tm_password_recovery_json(200, [
                'success' => true,
                'message' => 'If an eligible account exists, a recovery code will be sent.'
            ]);
        }

        $code = (string)random_int(10000000, 99999999);
        $codeHash = password_hash($code, PASSWORD_DEFAULT);
        $userId = (int)$user['id'];

        $delete = $pdo->prepare('DELETE FROM password_resets WHERE user_id = :user_id');
        $delete->execute(['user_id' => $userId]);

        $insert = $pdo->prepare(
            "INSERT INTO password_resets (user_id, token_hash, expires_at, created_at)
             VALUES (:user_id, :token_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE), NOW())"
        );
        $insert->execute(['user_id' => $userId, 'token_hash' => $codeHash]);
        $pdo->commit();

        try {
            tm_send_password_reset_code_email((string)$user['email'], (string)$user['full_name'], $code);
            $_SESSION['password_reset_user_id'] = $userId;
            $_SESSION['password_reset_attempts'] = 0;
        } catch (Throwable $mailError) {
            error_log('TMDealer password recovery email error: ' . $mailError->getMessage());
            $delete = $pdo->prepare('DELETE FROM password_resets WHERE user_id = :user_id AND token_hash = :token_hash');
            $delete->execute(['user_id' => $userId, 'token_hash' => $codeHash]);
            $_SESSION['password_reset_user_id'] = 0;
        }

        tm_password_recovery_json(200, [
            'success' => true,
            'message' => 'If an eligible account exists, a recovery code will be sent.'
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('TMDealer forgot password error: ' . $e->getMessage());
        tm_password_recovery_json(500, ['success' => false, 'message' => 'Password recovery is temporarily unavailable.']);
    }
}

if ($action === 'reset') {
    $code = trim((string)($data['code'] ?? ''));
    $password = (string)($data['password'] ?? '');
    $confirm = (string)($data['confirm_password'] ?? '');
    $userId = (int)($_SESSION['password_reset_user_id'] ?? 0);
    $attempts = (int)($_SESSION['password_reset_attempts'] ?? 0);

    if ($userId <= 0) {
        tm_password_recovery_json(400, ['success' => false, 'message' => 'Request a new recovery code and try again.']);
    }
    if ($attempts >= 5) {
        unset($_SESSION['password_reset_user_id'], $_SESSION['password_reset_attempts']);
        tm_password_recovery_json(429, ['success' => false, 'message' => 'Too many attempts. Request a new recovery code.']);
    }
    if (!preg_match('/^[0-9]{8}$/', $code)) {
        $_SESSION['password_reset_attempts'] = $attempts + 1;
        tm_password_recovery_json(400, ['success' => false, 'message' => 'Enter the eight-digit code from your email.']);
    }
    if (strlen($password) < 12 || !hash_equals($password, $confirm)) {
        tm_password_recovery_json(400, ['success' => false, 'message' => 'Passwords must match and contain at least 12 characters.']);
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "SELECT pr.id, pr.token_hash, u.status
             FROM password_resets pr
             JOIN users u ON u.id = pr.user_id
             WHERE pr.user_id = :user_id AND pr.used_at IS NULL
               AND pr.expires_at > NOW() AND u.status IN ('pending', 'active')
             ORDER BY pr.id DESC LIMIT 1 FOR UPDATE"
        );
        $stmt->execute(['user_id' => $userId]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$record || !password_verify($code, (string)$record['token_hash'])) {
            $pdo->rollBack();
            $_SESSION['password_reset_attempts'] = $attempts + 1;
            tm_password_recovery_json(400, ['success' => false, 'message' => 'The code is incorrect or expired.']);
        }

        $update = $pdo->prepare('UPDATE users SET password_hash = :password_hash, status = CASE WHEN status = \'pending\' THEN \'active\' ELSE status END WHERE id = :user_id');
        $update->execute([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'user_id' => $userId
        ]);

        if ($record['status'] === 'pending') {
            $verify = $pdo->prepare('UPDATE email_verifications SET verified_at = COALESCE(verified_at, NOW()) WHERE user_id = :user_id');
            $verify->execute(['user_id' => $userId]);
        }

        $used = $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = :id AND used_at IS NULL');
        $used->execute(['id' => (int)$record['id']]);
        if ($used->rowCount() !== 1) throw new RuntimeException('Recovery code already used.');

        $pdo->commit();
        unset($_SESSION['password_reset_user_id'], $_SESSION['password_reset_attempts']);
        tm_password_recovery_json(200, ['success' => true, 'message' => 'Password changed successfully. You can now sign in.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('TMDealer password reset error: ' . $e->getMessage());
        tm_password_recovery_json(500, ['success' => false, 'message' => 'Password recovery is temporarily unavailable.']);
    }
}

tm_password_recovery_json(400, ['success' => false, 'message' => 'Invalid action']);
