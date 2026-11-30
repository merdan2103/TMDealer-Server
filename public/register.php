<?php
declare(strict_types=1);

require_once '/var/www/tmdealer/app/auth.php';
tm_start_session();

$lang = $_SESSION['lang'] ?? 'ru';
if (!in_array($lang, ['ru', 'en', 'tk'], true)) {
    $lang = 'ru';
}

$text = [
    'ru' => [
        'title' => 'Создать аккаунт',
        'subtitle' => 'Регистрация в TMDealer',
        'full_name' => 'Полное имя',
        'username' => 'Имя пользователя',
        'username_note' => 'От 3 до 50 символов: латинские буквы, цифры и подчёркивание.',
        'email' => 'Адрес электронной почты',
        'phone' => 'Номер телефона (необязательно)',
        'password' => 'Пароль',
        'password_note' => 'Минимум 12 символов.',
        'confirm' => 'Подтвердите пароль',
        'submit' => 'Создать аккаунт',
        'already' => 'Уже есть аккаунт?',
        'signin' => 'Войти',
        'home' => 'На главную',
        'session' => 'Сессия истекла. Обновите страницу и попробуйте снова.',
        'invalid' => 'Проверьте правильность введённых данных.',
        'short' => 'Пароль должен содержать не менее 12 символов.',
        'mismatch' => 'Пароли не совпадают.',
        'exists' => 'Возможно, такое имя пользователя или Email уже зарегистрированы.',
        'mail_error' => 'Аккаунт создан, но письмо с кодом подтверждения отправить не удалось. Обратитесь в поддержку.',
        'general_error' => 'Не удалось завершить регистрацию. Попробуйте позже.',
    ],
    'en' => [
        'title' => 'Create Account',
        'subtitle' => 'Register with TMDealer',
        'full_name' => 'Full Name',
        'username' => 'Username',
        'username_note' => 'Use 3–50 letters, numbers or underscores.',
        'email' => 'Email Address',
        'phone' => 'Phone Number (Optional)',
        'password' => 'Password',
        'password_note' => 'Minimum 12 characters.',
        'confirm' => 'Confirm Password',
        'submit' => 'Create Account',
        'already' => 'Already have an account?',
        'signin' => 'Sign in',
        'home' => 'Back to Home',
        'session' => 'Your session has expired. Please refresh the page and try again.',
        'invalid' => 'Please check the information you entered.',
        'short' => 'Password must contain at least 12 characters.',
        'mismatch' => 'Passwords do not match.',
        'exists' => 'This username or email may already be registered.',
        'mail_error' => 'Your account has been created, but the verification email could not be sent. Please contact support.',
        'general_error' => 'Registration could not be completed. Please try again later.',
    ],
    'tk' => [
        'title' => 'Hasap döretmek',
        'subtitle' => 'TMDealer platformasynda hasaba durmak',
        'full_name' => 'Doly ady',
        'username' => 'Ulanyjy ady',
        'username_note' => '3–50 latyn harpy, san ýa-da aşaky çyzyk ulanyň.',
        'email' => 'Elektron poçta salgysy',
        'phone' => 'Telefon belgisi (hökmany däl)',
        'password' => 'Açar söz',
        'password_note' => 'Iň az 12 simwol.',
        'confirm' => 'Açar sözi tassyklaň',
        'submit' => 'Hasap döretmek',
        'already' => 'Hasabyňyz barmy?',
        'signin' => 'Ulgama girmek',
        'home' => 'Baş sahypa',
        'session' => 'Sessiýanyň möhleti gutardy. Sahypany täzeläp, täzeden synanyşyň.',
        'invalid' => 'Girizen maglumatlaryňyzy barlaň.',
        'short' => 'Açar söz azyndan 12 simwoldan ybarat bolmaly.',
        'mismatch' => 'Açar sözler gabat gelmeýär.',
        'exists' => 'Bu ulanyjy ady ýa-da Email öň hasaba alnan bolmagy mümkin.',
        'mail_error' => 'Hasap döredildi, ýöne tassyklama hatyny ibermek başartmady. Goldaw gullugyna ýüz tutuň.',
        'general_error' => 'Hasaba almak tamamlanmady. Soňrak täzeden synanyşyň.',
    ],
];

$t = $text[$lang];

$returnTo = (string) ($_GET['return'] ?? $_POST['return'] ?? '');
if (!preg_match('~^/verify/[A-Z0-9-]{5,100}$|^/retail-seller$~', $returnTo)) {
    $returnTo = '';
}

$error = '';
$fullName = '';
$username = '';
$email = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $csrf = $_POST['csrf_token'] ?? null;

    if (!tm_csrf_validate($csrf)) {
        $error = $t['session'];
    } elseif (
        $fullName === '' || mb_strlen($fullName) > 150 ||
        !preg_match('/^[a-zA-Z0-9_]{3,50}$/', $username) ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 150 ||
        ($phone !== '' && strlen($phone) > 30)
    ) {
        $error = $t['invalid'];
    } elseif (strlen($password) < 12) {
        $error = $t['short'];
    } elseif ($password !== $confirmPassword) {
        $error = $t['mismatch'];
    } else {
        try {
            $pdo = tm_db();

            $check = $pdo->prepare(
                'SELECT id FROM users
                 WHERE username = :username OR email = :email
                 LIMIT 1'
            );

            $check->execute([
                'username' => $username,
                'email' => $email,
            ]);

            if ($check->fetch()) {
                $error = $t['exists'];
            } else {
                $code = (string) random_int(100000, 999999);
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $codeHash = password_hash($code, PASSWORD_DEFAULT);

                $pdo->beginTransaction();

                $insert = $pdo->prepare(
                    "INSERT INTO users
                    (full_name, username, email, phone, password_hash, role, status)
                    VALUES
                    (:full_name, :username, :email, :phone, :password_hash, 'user', 'pending')"
                );

                $insert->execute([
                    'full_name' => $fullName,
                    'username' => $username,
                    'email' => $email,
                    'phone' => $phone !== '' ? $phone : null,
                    'password_hash' => $passwordHash,
                ]);

                $userId = (int) $pdo->lastInsertId();

                $verification = $pdo->prepare(
                    'INSERT INTO email_verifications
                    (user_id, code_hash, expires_at, attempts, created_at)
                    VALUES
                    (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 5 MINUTE), 0, NOW())'
                );

                $verification->execute([
                    'user_id' => $userId,
                    'code_hash' => $codeHash,
                ]);

                $pdo->commit();

                $_SESSION['pending_verification_user_id'] = $userId;
                $_SESSION['pending_verification_return_to'] = $returnTo;
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                try {
                    tm_send_verification_email($email, $fullName, $code);
                } catch (Throwable $mailError) {
                    error_log('TMDealer verification email error: ' . $mailError->getMessage());
                    $error = $t['mail_error'];
                }

                if ($error === '') {
                    header('Location: /verify-email');
                    exit;
                }
            }
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('TMDealer registration error: ' . $e->getMessage());
            $error = $t['general_error'];
        }
    }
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
            background: #f3f6fa;
            font-family: Arial, sans-serif;
            color: #1d2939;
        }
        .container {
            max-width: 480px;
            margin: 35px auto;
            padding: 32px;
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 8px 30px rgba(0,0,0,.07);
        }
        h1 { margin-top: 0; text-align: center; }
        .subtitle {
            text-align: center;
            color: #667085;
            margin-bottom: 25px;
        }
        .languages { text-align: center; margin-bottom: 22px; }
        .languages a {
            color: #667085;
            text-decoration: none;
            padding: 5px 9px;
            font-size: 13px;
        }
        .languages a.active { color: #175cd3; font-weight: bold; }
        label {
            display: block;
            margin: 15px 0 6px;
            font-weight: 600;
            font-size: 14px;
        }
        input {
            width: 100%;
            padding: 12px;
            border: 1px solid #d0d5dd;
            border-radius: 7px;
            font-size: 15px;
        }
        button {
            width: 100%;
            margin-top: 22px;
            padding: 13px;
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
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 15px;
            font-size: 14px;
        }
        .error { background: #fef3f2; color: #b42318; }
        .links { text-align: center; margin-top: 20px; font-size: 14px; }
        a { color: #175cd3; text-decoration: none; }
        .note { color: #667085; font-size: 12px; margin-top: 5px; }
    </style>
</head>
<body>
<div class="container">
    <h1><?= htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8') ?></h1>
    <p class="subtitle"><?= htmlspecialchars($t['subtitle'], ENT_QUOTES, 'UTF-8') ?></p>

    <?php if ($error !== ''): ?>
        <div class="message error">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="/register" autocomplete="on">
        <input type="hidden" name="return"
               value="<?= htmlspecialchars($returnTo, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="csrf_token"
               value="<?= htmlspecialchars(tm_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

        <label for="full_name"><?= htmlspecialchars($t['full_name'], ENT_QUOTES, 'UTF-8') ?> *</label>
        <input id="full_name" name="full_name" type="text"
               maxlength="150" required autocomplete="name"
               value="<?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?>">

        <label for="username"><?= htmlspecialchars($t['username'], ENT_QUOTES, 'UTF-8') ?> *</label>
        <input id="username" name="username" type="text"
               minlength="3" maxlength="50" required
               pattern="[a-zA-Z0-9_]{3,50}" autocomplete="username"
               value="<?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?>">
        <div class="note"><?= htmlspecialchars($t['username_note'], ENT_QUOTES, 'UTF-8') ?></div>

        <label for="email"><?= htmlspecialchars($t['email'], ENT_QUOTES, 'UTF-8') ?> *</label>
        <input id="email" name="email" type="email"
               maxlength="150" required autocomplete="email"
               value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">

        <label for="phone"><?= htmlspecialchars($t['phone'], ENT_QUOTES, 'UTF-8') ?></label>
        <input id="phone" name="phone" type="tel"
               maxlength="30" autocomplete="tel"
               value="<?= htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') ?>">

        <label for="password"><?= htmlspecialchars($t['password'], ENT_QUOTES, 'UTF-8') ?> *</label>
        <input id="password" name="password" type="password"
               minlength="12" required autocomplete="new-password">
        <div class="note"><?= htmlspecialchars($t['password_note'], ENT_QUOTES, 'UTF-8') ?></div>

        <label for="confirm_password"><?= htmlspecialchars($t['confirm'], ENT_QUOTES, 'UTF-8') ?> *</label>
        <input id="confirm_password" name="confirm_password"
               type="password" minlength="12" required
               autocomplete="new-password">

        <button type="submit"><?= htmlspecialchars($t['submit'], ENT_QUOTES, 'UTF-8') ?></button>
    </form>

    <div class="links">
        <?= htmlspecialchars($t['already'], ENT_QUOTES, 'UTF-8') ?>
        <a href="/login<?= $returnTo !== '' ? '?return=' . rawurlencode($returnTo) : '' ?>"><?= htmlspecialchars($t['signin'], ENT_QUOTES, 'UTF-8') ?></a>
        <br><br>
        <a href="/"><?= htmlspecialchars($t['home'], ENT_QUOTES, 'UTF-8') ?></a>
    </div>
</div>
</body>
</html>
