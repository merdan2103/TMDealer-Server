<?php
declare(strict_types=1);

require_once '/var/www/tmdealer/app/auth.php';

tm_start_session();

$lang = $_SESSION['lang'] ?? 'en';
if (!in_array($lang, ['ru', 'en', 'tk'], true)) {
    $lang = 'en';
}

$text = [
    'en' => [
        'title' => 'Reset Password',
        'subtitle' => 'Create a new password for your TMDealer account.',
        'password' => 'New password',
        'confirm' => 'Confirm new password',
        'submit' => 'Save New Password',
        'success' => 'Your password has been changed successfully. You can now sign in.',
        'invalid' => 'This password reset link is invalid, expired or has already been used.',
        'csrf' => 'Your session has expired. Please reopen the reset link.',
        'mismatch' => 'Passwords do not match.',
        'short' => 'Password must contain at least 12 characters.',
        'unavailable' => 'Password reset is temporarily unavailable.',
        'login' => 'Sign In',
    ],
    'ru' => [
        'title' => 'Сброс пароля',
        'subtitle' => 'Создайте новый пароль для аккаунта TMDealer.',
        'password' => 'Новый пароль',
        'confirm' => 'Повторите новый пароль',
        'submit' => 'Сохранить новый пароль',
        'success' => 'Пароль успешно изменён. Теперь вы можете войти в аккаунт.',
        'invalid' => 'Ссылка недействительна, устарела или уже использована.',
        'csrf' => 'Сессия истекла. Откройте ссылку восстановления повторно.',
        'mismatch' => 'Пароли не совпадают.',
        'short' => 'Пароль должен содержать не менее 12 символов.',
        'unavailable' => 'Восстановление пароля временно недоступно.',
        'login' => 'Войти',
    ],
    'tk' => [
        'title' => 'Açar sözi täzelemek',
        'subtitle' => 'TMDealer hasabyňyz üçin täze açar söz dörediň.',
        'password' => 'Täze açar söz',
        'confirm' => 'Täze açar sözi gaýtalaň',
        'submit' => 'Täze açar sözi saklaň',
        'success' => 'Açar sözüňiz üstünlikli üýtgedildi. Indi ulgama girip bilersiňiz.',
        'invalid' => 'Salgynyň möhleti geçen, nädogry ýa-da eýýäm ulanylan.',
        'csrf' => 'Sessiýanyň möhleti tamamlandy. Dikeldiş salgysyny täzeden açyň.',
        'mismatch' => 'Açar sözler gabat gelenok.',
        'short' => 'Açar söz azyndan 12 simwoldan ybarat bolmaly.',
        'unavailable' => 'Açar sözi dikeltmek wagtlaýyn elýeterli däl.',
        'login' => 'Ulgama girmek',
    ],
];

$t = $text[$lang];

$token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$error = '';
$success = false;

$tokenValid = false;
$tokenHash = '';

if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $tokenHash = hash('sha256', $token);

    try {
        $stmt = tm_db()->prepare(
            "SELECT pr.id
             FROM password_resets pr
             JOIN users u ON u.id = pr.user_id
             WHERE pr.token_hash = :token_hash
               AND pr.used_at IS NULL
               AND pr.expires_at > NOW()
               AND u.status IN ('pending', 'active')
             LIMIT 1"
        );

        $stmt->execute(['token_hash' => $tokenHash]);
        $tokenValid = (bool) $stmt->fetchColumn();

    } catch (Throwable $e) {
        error_log('TMDealer reset page lookup error: ' . $e->getMessage());
        $error = $t['unavailable'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
    $csrf = $_POST['csrf_token'] ?? null;

    if (!tm_csrf_validate(is_string($csrf) ? $csrf : null)) {
        $error = $t['csrf'];
    } elseif (strlen($password) < 12) {
        $error = $t['short'];
    } elseif (!hash_equals($password, $confirmPassword)) {
        $error = $t['mismatch'];
    } elseif (!$tokenValid) {
        $error = $t['invalid'];
    } else {
        $pdo = tm_db();

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT pr.id, pr.user_id, u.status
                 FROM password_resets pr
                 JOIN users u ON u.id = pr.user_id
                 WHERE pr.token_hash = :token_hash
                   AND pr.used_at IS NULL
                   AND pr.expires_at > NOW()
                   AND u.status IN ('pending', 'active')
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->execute(['token_hash' => $tokenHash]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$record) {
                throw new RuntimeException('Invalid or expired reset token.');
            }

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            $update = $pdo->prepare(
                'UPDATE users SET password_hash = :password_hash
                 WHERE id = :user_id'
            );

            $update->execute([
                'password_hash' => $passwordHash,
                'user_id' => (int) $record['user_id']
            ]);

            // Invalidate all active mobile/API sessions after a successful password change.
            $revokeTokens = $pdo->prepare(
                "UPDATE api_tokens
                 SET revoked_at = NOW()
                 WHERE user_id = :user_id AND revoked_at IS NULL"
            );
            $revokeTokens->execute([
                'user_id' => (int) $record['user_id']
            ]);

            if ($record['status'] === 'pending') {
                $activate = $pdo->prepare(
                    "UPDATE users SET status = 'active'
                     WHERE id = :user_id AND status = 'pending'"
                );
                $activate->execute([
                    'user_id' => (int) $record['user_id']
                ]);

                $verify = $pdo->prepare(
                    "UPDATE email_verifications
                     SET verified_at = COALESCE(verified_at, NOW())
                     WHERE user_id = :user_id"
                );
                $verify->execute([
                    'user_id' => (int) $record['user_id']
                ]);
            }

            $markUsed = $pdo->prepare(
                'UPDATE password_resets
                 SET used_at = NOW()
                 WHERE id = :id AND used_at IS NULL'
            );

            $markUsed->execute(['id' => (int) $record['id']]);

            if ($markUsed->rowCount() !== 1) {
                throw new RuntimeException('Reset token was already used.');
            }

            $pdo->commit();

            $success = true;
            $tokenValid = false;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('TMDealer password reset error: ' . $e->getMessage());

            $error = $e instanceof RuntimeException
                && $e->getMessage() === 'Invalid or expired reset token.'
                ? $t['invalid']
                : $t['unavailable'];
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !$tokenValid && $error === '') {
    $error = $t['invalid'];
}

?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang, ENT_QUOTES, 'UTF-8') ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8') ?> - TMDealer</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 30px 15px;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f3f6fa;
            font-family: Arial, sans-serif;
            color: #1d2939;
        }
        .container {
            width: 100%;
            max-width: 440px;
            padding: 34px;
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 8px 30px rgba(0,0,0,.07);
        }
        h1 { text-align: center; margin-top: 0; }
        .subtitle { text-align: center; color: #667085; line-height: 1.5; }
        label {
            display: block;
            margin: 18px 0 7px;
            font-weight: 600;
            font-size: 14px;
        }
        input {
            width: 100%;
            padding: 13px;
            border: 1px solid #d0d5dd;
            border-radius: 7px;
            font-size: 15px;
        }
        button {
            width: 100%;
            margin-top: 24px;
            padding: 14px;
            border: 0;
            border-radius: 7px;
            background: #175cd3;
            color: white;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }
        button:hover { background: #1849a9; }
        .message {
            padding: 13px;
            border-radius: 7px;
            margin: 18px 0;
            line-height: 1.5;
        }
        .error { background: #fef3f2; color: #b42318; }
        .success { background: #ecfdf3; color: #027a48; }
        .links { text-align: center; margin-top: 22px; }
        a { color: #175cd3; text-decoration: none; }
    </style>
</head>
<body>
<div class="container">
    <h1><?= htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8') ?></h1>
    <p class="subtitle">
        <?= htmlspecialchars($t['subtitle'], ENT_QUOTES, 'UTF-8') ?>
    </p>

    <?php if ($error !== ''): ?>
        <div class="message error">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="message success">
            <?= htmlspecialchars($t['success'], ENT_QUOTES, 'UTF-8') ?>
        </div>
        <div class="links">
            <a href="/login?lang=<?= htmlspecialchars($lang, ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($t['login'], ENT_QUOTES, 'UTF-8') ?>
            </a>
        </div>
    <?php elseif ($tokenValid): ?>
        <form method="POST" action="/reset-password">
            <input type="hidden" name="token"
                   value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars(tm_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

            <label for="password">
                <?= htmlspecialchars($t['password'], ENT_QUOTES, 'UTF-8') ?>
            </label>
            <input type="password" id="password" name="password"
                   minlength="12" autocomplete="new-password" required>

            <label for="confirm_password">
                <?= htmlspecialchars($t['confirm'], ENT_QUOTES, 'UTF-8') ?>
            </label>
            <input type="password" id="confirm_password"
                   name="confirm_password" minlength="12"
                   autocomplete="new-password" required>

            <button type="submit">
                <?= htmlspecialchars($t['submit'], ENT_QUOTES, 'UTF-8') ?>
            </button>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
