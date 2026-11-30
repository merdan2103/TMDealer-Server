<?php
declare(strict_types=1);

/**
 * TMDealer authentication helpers.
 * Do not put passwords or SMTP credentials in this file.
 */

function tm_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_name('TMDEALER_SESSION');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

function tm_db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $pdo = require '/var/www/tmdealer/config/database.php';
    }

    return $pdo;
}

function tm_csrf_token(): string
{
    tm_start_session();

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function tm_csrf_validate(?string $token): bool
{
    tm_start_session();

    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function tm_current_user(): ?array
{
    tm_start_session();

    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $stmt = tm_db()->prepare(
        "SELECT id, full_name, username, email, phone, role, status, manufacturer_id
         FROM users
         WHERE id = :id
         LIMIT 1"
    );

    $stmt->execute(['id' => (int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || $user['status'] !== 'active') {
        unset($_SESSION['user_id']);
        return null;
    }

    return $user;
}

function tm_require_login(): array
{
    $user = tm_current_user();

    if ($user === null) {
        header('Location: /login');
        exit;
    }

    return $user;
}

function tm_send_verification_email(
    string $recipient,
    string $fullName,
    string $code
): void {
    require_once '/var/www/tmdealer/vendor/autoload.php';

    $config = require '/etc/tmdealer/mail.php';

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);

    $mail->isSMTP();
    $mail->Host = $config['host'];
    $mail->SMTPAuth = true;
    $mail->Username = $config['username'];
    $mail->Password = $config['password'];
    $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int) $config['port'];

    $mail->CharSet = 'UTF-8';
    $mail->setFrom($config['from_email'], $config['from_name']);
    $mail->addAddress($recipient, $fullName);

    $mail->isHTML(true);
    $mail->Subject = 'TMDealer - Email Verification';

    $safeName = htmlspecialchars(
        $fullName,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    $mail->Body = '
        <div style="font-family:Arial,sans-serif;max-width:520px;margin:auto">
            <h2>Welcome to TMDealer</h2>
            <p>Hello ' . $safeName . ',</p>
            <p>Your email verification code is:</p>
            <div style="font-size:32px;font-weight:bold;letter-spacing:8px;
                        padding:15px;background:#f2f4f7;text-align:center">
                ' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '
            </div>
            <p>This code is valid for <strong>5 minutes</strong>.</p>
            <p>If you did not request this registration, ignore this email.</p>
            <p>TMDealer Team</p>
        </div>
    ';

    $mail->AltBody =
        "Hello {$fullName}, your TMDealer verification code is {$code}. "
        . "It is valid for 5 minutes.";

    $mail->send();
}

/**
 * Send a password reset email.
 */
function tm_send_password_reset_email(
    string $recipient,
    string $fullName,
    string $resetUrl
): void {
    require_once '/var/www/tmdealer/vendor/autoload.php';

    $config = require '/etc/tmdealer/mail.php';

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);

    $mail->isSMTP();
    $mail->Host = $config['host'];
    $mail->SMTPAuth = true;
    $mail->Username = $config['username'];
    $mail->Password = $config['password'];
    $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int) $config['port'];

    $mail->CharSet = 'UTF-8';
    $mail->setFrom($config['from_email'], $config['from_name']);
    $mail->addAddress($recipient, $fullName);

    $safeName = htmlspecialchars(
        $fullName,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    $safeUrl = htmlspecialchars(
        $resetUrl,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    $mail->isHTML(true);
    $mail->Subject = 'TMDealer - Password Reset';

    $mail->Body = '
        <div style="font-family:Arial,sans-serif;max-width:520px;margin:auto">
            <h2>TMDealer Password Reset</h2>
            <p>Hello ' . $safeName . ',</p>
            <p>We received a request to reset your TMDealer account password.</p>
            <p style="margin:25px 0">
                <a href="' . $safeUrl . '"
                   style="background:#175cd3;color:#ffffff;
                          padding:13px 22px;text-decoration:none;
                          border-radius:7px;font-weight:bold">
                    Reset Password
                </a>
            </p>
            <p>This link is valid for 30 minutes and can only be used once.</p>
            <p>If you did not request a password reset, ignore this email.</p>
            <p>TMDealer Team</p>
        </div>
    ';

    $mail->AltBody =
        "Hello {$fullName}, use this link to reset your TMDealer password: "
        . "{$resetUrl}. The link is valid for 30 minutes.";

    $mail->send();
}


/** Send a one-time numeric password recovery code. */
function tm_send_password_reset_code_email(
    string $recipient,
    string $fullName,
    string $code
): void {
    require_once '/var/www/tmdealer/vendor/autoload.php';
    $config = require '/etc/tmdealer/mail.php';
    $mail = new PHPMailer\\PHPMailer\\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $config['host'];
    $mail->SMTPAuth = true;
    $mail->Username = $config['username'];
    $mail->Password = $config['password'];
    $mail->SMTPSecure = PHPMailer\\PHPMailer\\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int) $config['port'];
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($config['from_email'], $config['from_name']);
    $mail->addAddress($recipient, $fullName);
    $safeName = htmlspecialchars($fullName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
    $mail->isHTML(true);
    $mail->Subject = 'TMDealer - Password Recovery Code';
    $mail->Body = '<div style="font-family:Arial,sans-serif;max-width:520px;margin:auto">'
        . '<h2>TMDealer Password Recovery</h2><p>Hello ' . $safeName . ',</p>'
        . '<p>Your password recovery code is:</p>'
        . '<div style="font-size:32px;font-weight:bold;letter-spacing:8px;padding:15px;background:#f2f4f7;text-align:center">'
        . $safeCode . '</div><p>This code is valid for 10 minutes and can be used once.</p>'
        . '<p>If you did not request this, ignore this email.</p><p>TMDealer Team</p></div>';
    $mail->AltBody = "Hello {$fullName}, your TMDealer password recovery code is {$code}. It is valid for 10 minutes.";
    $mail->send();
}
