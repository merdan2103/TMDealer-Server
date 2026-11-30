<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../app/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function resend_response(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    resend_response(405, [
        'success' => false,
        'message' => 'Method not allowed'
    ]);
}

$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data)) {
    resend_response(400, [
        'success' => false,
        'message' => 'Invalid JSON request'
    ]);
}

$email = strtolower(trim((string)($data['email'] ?? '')));

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
    resend_response(422, [
        'success' => false,
        'message' => 'Invalid email address'
    ]);
}

try {
    $pdo = tm_db();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "SELECT
            u.id,
            u.full_name,
            u.status,
            ev.id AS verification_id,
            ev.created_at,
            TIMESTAMPDIFF(SECOND, ev.created_at, NOW()) AS seconds_since_created,
            ev.verified_at
         FROM users u
         INNER JOIN email_verifications ev ON ev.user_id = u.id
         WHERE u.email = ?
         LIMIT 1
         FOR UPDATE"
    );

    $stmt->execute([$email]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$record || $record['status'] !== 'pending' || $record['verified_at'] !== null) {
        $pdo->rollBack();

        // Do not disclose whether an email address is registered.
        resend_response(200, [
            'success' => true,
            'message' => 'If the account requires verification, a new code will be sent.'
        ]);
    }

    // Allow at least 60 seconds between verification emails.
    $secondsSinceCreated = (int)$record['seconds_since_created'];

    if ($secondsSinceCreated < 60) {
        $pdo->rollBack();

        resend_response(429, [
            'success' => false,
            'message' => 'Please wait before requesting another code.'
        ]);
    }

    $code = (string)random_int(100000, 999999);
    $codeHash = password_hash($code, PASSWORD_DEFAULT);

    $update = $pdo->prepare(
        "UPDATE email_verifications
         SET code_hash = ?,
             expires_at = DATE_ADD(NOW(), INTERVAL 5 MINUTE),
             attempts = 0,
             created_at = NOW()
         WHERE id = ? AND verified_at IS NULL"
    );

    $update->execute([
        $codeHash,
        (int)$record['verification_id']
    ]);

    if ($update->rowCount() !== 1) {
        throw new RuntimeException('Verification record could not be updated.');
    }

    $pdo->commit();

    try {
        tm_send_verification_email(
            $email,
            (string)$record['full_name'],
            $code
        );
    } catch (Throwable $mailError) {
        error_log('TMDealer resend verification email error: ' . $mailError->getMessage());

        resend_response(500, [
            'success' => false,
            'message' => 'The new code was generated, but the email could not be sent. Please try again later.'
        ]);
    }

    resend_response(200, [
        'success' => true,
        'message' => 'A new verification code has been sent.'
    ]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('TMDealer resend verification error: ' . $e->getMessage());

    resend_response(500, [
        'success' => false,
        'message' => 'Unable to resend verification code. Please try again later.'
    ]);
}
