<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../app/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function verify_response(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    verify_response(405, [
        'success' => false,
        'message' => 'Method not allowed'
    ]);
}

$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data)) {
    verify_response(400, [
        'success' => false,
        'message' => 'Invalid JSON request'
    ]);
}

$email = strtolower(trim((string)($data['email'] ?? '')));
$code = trim((string)($data['code'] ?? ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    verify_response(422, [
        'success' => false,
        'message' => 'Invalid email address'
    ]);
}

if (!preg_match('/^[0-9]{6}$/', $code)) {
    verify_response(422, [
        'success' => false,
        'message' => 'Verification code must contain 6 digits'
    ]);
}

try {
    $pdo = tm_db();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "SELECT
            u.id AS user_id,
            u.status,
            ev.id AS verification_id,
            ev.code_hash,
            ev.expires_at,
            ev.attempts,
            ev.verified_at
         FROM users u
         INNER JOIN email_verifications ev ON ev.user_id = u.id
         WHERE u.email = ?
         LIMIT 1
         FOR UPDATE"
    );

    $stmt->execute([$email]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$record ||
        $record['status'] !== 'pending' ||
        $record['verified_at'] !== null
    ) {
        $pdo->rollBack();

        verify_response(404, [
            'success' => false,
            'message' => 'Verification request not found'
        ]);
    }

    if ((int)$record['attempts'] >= 5) {
        $pdo->rollBack();

        verify_response(429, [
            'success' => false,
            'message' => 'Too many attempts. Please request a new verification code.'
        ]);
    }

    if (strtotime($record['expires_at']) <= time()) {
        $pdo->rollBack();

        verify_response(410, [
            'success' => false,
            'message' => 'Verification code has expired'
        ]);
    }

    if (!password_verify($code, $record['code_hash'])) {
        $updateAttempts = $pdo->prepare(
            'UPDATE email_verifications
             SET attempts = attempts + 1
             WHERE id = ? AND verified_at IS NULL'
        );

        $updateAttempts->execute([
            (int)$record['verification_id']
        ]);

        $pdo->commit();

        verify_response(422, [
            'success' => false,
            'message' => 'Incorrect verification code'
        ]);
    }

    // Mark the email verification record as verified.
    $verified = $pdo->prepare(
        'UPDATE email_verifications
         SET verified_at = NOW()
         WHERE id = ? AND verified_at IS NULL'
    );

    $verified->execute([
        (int)$record['verification_id']
    ]);

    if ($verified->rowCount() !== 1) {
        throw new RuntimeException(
            'Email verification record could not be updated.'
        );
    }

    // Activate the user account.
    $activate = $pdo->prepare(
        "UPDATE users
         SET status = 'active'
         WHERE id = ? AND status = 'pending'"
    );

    $activate->execute([
        (int)$record['user_id']
    ]);

    if ($activate->rowCount() !== 1) {
        throw new RuntimeException(
            'User account could not be activated.'
        );
    }

    $pdo->commit();

    verify_response(200, [
        'success' => true,
        'message' => 'Email verified successfully. You can now log in.'
    ]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'TMDealer API email verification error: ' . $e->getMessage()
    );

    verify_response(500, [
        'success' => false,
        'message' => 'Email verification failed. Please try again later.'
    ]);
}
