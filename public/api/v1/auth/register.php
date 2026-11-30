<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../app/auth.php';

header('Content-Type: application/json; charset=utf-8');

function register_response(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    register_response(405, [
        'success' => false,
        'message' => 'Method not allowed'
    ]);
}

$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data)) {
    register_response(400, [
        'success' => false,
        'message' => 'Invalid JSON request'
    ]);
}

$fullName = trim((string)($data['full_name'] ?? ''));
$username = trim((string)($data['username'] ?? ''));
$email = strtolower(trim((string)($data['email'] ?? '')));
$phone = trim((string)($data['phone'] ?? ''));
$password = (string)($data['password'] ?? '');
$confirmPassword = (string)($data['confirm_password'] ?? '');

if ($fullName === '' || mb_strlen($fullName) > 150) {
    register_response(422, [
        'success' => false,
        'message' => 'Please enter a valid full name'
    ]);
}

if (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $username)) {
    register_response(422, [
        'success' => false,
        'message' => 'Username must contain 3–50 letters, numbers or underscores'
    ]);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
    register_response(422, [
        'success' => false,
        'message' => 'Please enter a valid email address'
    ]);
}

if (mb_strlen($phone) > 30) {
    register_response(422, [
        'success' => false,
        'message' => 'Phone number is too long'
    ]);
}

if (strlen($password) < 12) {
    register_response(422, [
        'success' => false,
        'message' => 'Password must contain at least 12 characters'
    ]);
}

if ($password !== $confirmPassword) {
    register_response(422, [
        'success' => false,
        'message' => 'Passwords do not match'
    ]);
}

try {
    $pdo = tm_db();

    $check = $pdo->prepare(
        'SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1'
    );
    $check->execute([$username, $email]);

    if ($check->fetch(PDO::FETCH_ASSOC)) {
        register_response(409, [
            'success' => false,
            'message' => 'Username or email is already registered'
        ]);
    }

    $code = (string)random_int(100000, 999999);
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $codeHash = password_hash($code, PASSWORD_DEFAULT);

    $pdo->beginTransaction();

    $insertUser = $pdo->prepare(
        "INSERT INTO users
        (full_name, username, email, phone, password_hash, role, status)
        VALUES (?, ?, ?, ?, ?, 'user', 'pending')"
    );

    $insertUser->execute([
        $fullName,
        $username,
        $email,
        $phone !== '' ? $phone : null,
        $passwordHash
    ]);

    $userId = (int)$pdo->lastInsertId();

    $insertCode = $pdo->prepare(
        'INSERT INTO email_verifications
        (user_id, code_hash, expires_at, attempts, created_at)
        VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE), 0, NOW())'
    );

    $insertCode->execute([$userId, $codeHash]);

    $pdo->commit();

    tm_send_verification_email($email, $fullName, $code);

    register_response(201, [
        'success' => true,
        'message' => 'Registration successful. Verification code sent to your email.',
        'email' => $email
    ]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('TMDealer API registration error: ' . $e->getMessage());

    register_response(500, [
        'success' => false,
        'message' => 'Registration failed. Please try again later.'
    ]);
}
