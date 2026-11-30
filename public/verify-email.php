<?php
declare(strict_types=1);

require_once '/var/www/tmdealer/app/auth.php';

tm_start_session();

$error = '';
$success = '';

$userId = (int) ($_SESSION['pending_verification_user_id'] ?? 0);

if ($userId <= 0) {
    header('Location: /register');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim($_POST['code'] ?? '');
    $csrf = $_POST['csrf_token'] ?? null;

    if (!tm_csrf_validate($csrf)) {
        $error = 'Your session has expired. Please refresh the page.';
    } elseif (!preg_match('/^[0-9]{6}$/', $code)) {
        $error = 'Please enter a valid six-digit code.';
    } else {
        try {
            $pdo = tm_db();

            $stmt = $pdo->prepare(
                "SELECT ev.id, ev.code_hash, ev.expires_at,
                        ev.attempts, ev.verified_at, u.status
                 FROM email_verifications ev
                 JOIN users u ON u.id = ev.user_id
                 WHERE ev.user_id = :user_id
                 LIMIT 1"
            );

            $stmt->execute(['user_id' => $userId]);
            $verification = $stmt->fetch();

            if (!$verification || $verification['status'] !== 'pending') {
                $error = 'Verification is unavailable. Please register again.';
            } elseif ($verification['verified_at'] !== null) {
                $error = 'This email has already been verified.';
            } elseif ((int) $verification['attempts'] >= 5) {
                $error = 'Maximum verification attempts reached. Please register again.';
            } elseif (strtotime($verification['expires_at']) < time()) {
                $error = 'The verification code has expired. Please register again.';
            } elseif (!password_verify($code, $verification['code_hash'])) {
                $update = $pdo->prepare(
                    'UPDATE email_verifications
                     SET attempts = attempts + 1
                     WHERE user_id = :user_id'
                );
                $update->execute(['user_id' => $userId]);

                $error = 'Incorrect verification code.';
            } else {
                $pdo->beginTransaction();

                $activate = $pdo->prepare(
                    "UPDATE users
                     SET status = 'active'
                     WHERE id = :user_id AND status = 'pending'"
                );
                $activate->execute(['user_id' => $userId]);

                $verified = $pdo->prepare(
                    'UPDATE email_verifications
                     SET verified_at = NOW()
                     WHERE user_id = :user_id'
                );
                $verified->execute(['user_id' => $userId]);

                $pdo->commit();

                // Restore only an explicitly validated local workflow destination.
                $returnTo = (string) ($_SESSION['pending_verification_return_to'] ?? '');
                if (!preg_match('~^/verify/[A-Z0-9-]{5,100}$|^/retail-seller$~', $returnTo)) {
                    $returnTo = '';
                }

                unset(
                    $_SESSION['pending_verification_user_id'],
                    $_SESSION['pending_verification_return_to']
                );

                // When registration started from a protected workflow, sign the
                // newly verified Buyer in and continue that workflow automatically.
                if ($returnTo !== '') {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $userId;
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    header('Location: ' . $returnTo, true, 303);
                    exit;
                }

                $success = 'Your email has been verified. Your account is now active. You can sign in.';
            }
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('TMDealer email verification error: ' . $e->getMessage());
            $error = 'Verification could not be completed. Please try again later.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Email - TMDealer</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 30px 15px;
            min-height: 100vh;
            background: #f3f6fa;
            font-family: Arial, sans-serif;
            color: #1d2939;
        }
        .container {
            max-width: 440px;
            margin: 70px auto;
            padding: 32px;
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 8px 30px rgba(0,0,0,.07);
            text-align: center;
        }
        h1 { margin-top: 0; }
        p { color: #667085; line-height: 1.5; }
        input {
            width: 100%;
            padding: 14px;
            margin-top: 15px;
            border: 1px solid #d0d5dd;
            border-radius: 7px;
            font-size: 24px;
            text-align: center;
            letter-spacing: 8px;
        }
        button {
            width: 100%;
            margin-top: 20px;
            padding: 13px;
            border: 0;
            border-radius: 7px;
            background: #175cd3;
            color: white;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }
        .message {
            padding: 12px;
            border-radius: 7px;
            margin: 15px 0;
        }
        .error { background: #fef3f2; color: #b42318; }
        .success { background: #ecfdf3; color: #027a48; }
        a { color: #175cd3; text-decoration: none; }
    </style>
</head>
<body>
<div class="container">
    <h1>Verify Your Email</h1>
    <p>Enter the six-digit verification code sent to your email address.</p>

    <?php if ($error !== ''): ?>
        <div class="message error">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <?php if ($success !== ''): ?>
        <div class="message success">
            <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
        </div>
        <p><a href="/login">Go to Sign In</a></p>
    <?php else: ?>
        <form method="POST" action="/verify-email">
            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars(tm_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

            <input type="text" name="code" inputmode="numeric"
                   pattern="[0-9]{6}" minlength="6" maxlength="6"
                   placeholder="000000" required autofocus>

            <button type="submit">Verify Email</button>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
