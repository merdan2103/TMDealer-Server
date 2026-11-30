<?php
declare(strict_types=1);

require_once '/var/www/tmdealer/app/auth.php';

tm_start_session();

if (isset($_GET['lang']) && in_array($_GET['lang'], ['ru', 'en', 'tk'], true)) {
    $_SESSION['lang'] = $_GET['lang'];
}

$lang = $_SESSION['lang'] ?? 'en';
if (!in_array($lang, ['ru', 'en', 'tk'], true)) {
    $lang = 'en';
}

$text = [
    'ru' => [
        'title' => 'Вход в аккаунт',
        'welcome' => 'С возвращением!',
        'subtitle' => 'Войдите в свой аккаунт TMDealer',
        'identifier' => 'Имя пользователя или Email',
        'password' => 'Пароль',
        'submit' => 'Войти',
        'forgot' => 'Забыли пароль?',
        'forgot_title' => 'Восстановление пароля',
        'forgot_subtitle' => 'Введите email, указанный при регистрации. Мы отправим восьмизначный код восстановления.',
        'email' => 'Ваш Email',
        'send_reset' => 'Отправить код',
        'code' => 'Код из письма', 'new_password' => 'Новый пароль', 'confirm_password' => 'Повторите новый пароль', 'reset_password' => 'Сохранить новый пароль', 'reset_success' => 'Пароль успешно изменён. Теперь можно войти.', 'reset_failed' => 'Код неверный или истёк. Проверьте данные и попробуйте снова.', 'password_short' => 'Пароль должен содержать не менее 12 символов.', 'password_mismatch' => 'Пароли не совпадают.', 'code_note' => 'Код действует 10 минут и может быть использован один раз.',
        'back_login' => 'Вернуться ко входу',
        'reset_sent' => 'Если аккаунт с таким email существует, на него будет отправлен код восстановления.' ,
        'reset_error' => 'Не удалось отправить запрос. Попробуйте позже.',
        'no_account' => 'Нет аккаунта?',
        'register' => 'Зарегистрироваться',
        'home' => 'Вернуться на главную',
        'session' => 'Сессия истекла. Обновите страницу и попробуйте снова.',
        'required' => 'Введите имя пользователя или Email и пароль.',
        'invalid' => 'Неверные данные для входа или аккаунт не активирован.',
        'admin' => 'Для входа администратора используйте страницу /admin.',
        'unavailable' => 'Вход временно недоступен. Попробуйте позже.',
    ],
    'en' => [
        'title' => 'Sign In',
        'welcome' => 'Welcome Back!',
        'subtitle' => 'Sign in to your TMDealer account',
        'identifier' => 'Username or Email',
        'password' => 'Password',
        'submit' => 'Sign In',
        'forgot' => 'Forgot Password?',
        'forgot_title' => 'Password Recovery',
        'forgot_subtitle' => 'Enter your account email. We will send an eight-digit recovery code.',
        'email' => 'Your Email',
        'send_reset' => 'Send Code',
        'code' => 'Email recovery code', 'new_password' => 'New password', 'confirm_password' => 'Confirm new password', 'reset_password' => 'Save new password', 'reset_success' => 'Your password has been changed. You can now sign in.', 'reset_failed' => 'The code is incorrect or expired. Check your details and try again.', 'password_short' => 'Password must contain at least 12 characters.', 'password_mismatch' => 'Passwords do not match.', 'code_note' => 'The code is valid for 10 minutes and can only be used once.',
        'back_login' => 'Back to Sign In',
        'reset_sent' => 'If an account with this email exists, a recovery code will be sent to it.',
        'reset_error' => 'Unable to process the request. Please try again later.',
        'no_account' => "Don't have an account?",
        'register' => 'Register',
        'home' => 'Back to Home',
        'session' => 'Your session has expired. Please refresh the page.',
        'required' => 'Please enter your username/email and password.',
        'invalid' => 'Invalid login details or inactive account.',
        'admin' => 'Administrators must use the /admin login page.',
        'unavailable' => 'Login is temporarily unavailable. Please try again later.',
    ],
    'tk' => [
        'title' => 'Ulgama girmek',
        'welcome' => 'Hoş geldiňiz!',
        'subtitle' => 'TMDealer hasabyňyza giriň',
        'identifier' => 'Ulanyjy ady ýa-da Email',
        'password' => 'Açar söz',
        'submit' => 'Girmek',
        'forgot' => 'Açar sözüňizi unutdyňyzmy?',
        'forgot_title' => 'Açar sözi dikeltmek',
        'forgot_subtitle' => 'Hasabyňyza degişli email salgysyny giriziň. Size sekiz belgili dikeldiş kody ibereris.',
        'email' => 'Email salgyňyz',
        'send_reset' => 'Kody ibermek',
        'code' => 'Email dikeldiş kody', 'new_password' => 'Täze açar söz', 'confirm_password' => 'Täze açar sözi tassyklaň', 'reset_password' => 'Täze açar sözi saklaň', 'reset_success' => 'Açar söz üýtgedildi. Indi ulgama girip bilersiňiz.', 'reset_failed' => 'Kod nädogry ýa-da möhleti geçen.', 'password_short' => 'Açar söz azyndan 12 simwol bolmaly.', 'password_mismatch' => 'Açar sözler gabat gelmeýär.', 'code_note' => 'Kod 10 minut hereket edýär we diňe bir gezek ulanylýar.',
        'back_login' => 'Giriş sahypasyna dolanmak',
        'reset_sent' => 'Şeýle email bilen hasap bar bolsa, dikeldiş kody şol salga iberiler.',
        'reset_error' => 'Haýyş ýerine ýetirilmedi. Soňrak gaýtadan synanyşyň.',
        'no_account' => 'Hasabyňyz ýokmy?',
        'register' => 'Hasaba alynmak',
        'home' => 'Baş sahypa dolanmak',
        'session' => 'Sessiýanyň möhleti tamamlandy. Sahypany täzeläp gaýtadan synanyşyň.',
        'required' => 'Ulanyjy adyny ýa-da Email we açar sözi giriziň.',
        'invalid' => 'Giriş maglumatlary nädogry ýa-da hasap işjeň däl.',
        'admin' => 'Administrator hökmünde girmek üçin /admin sahypasyny ulanyň.',
        'unavailable' => 'Ulgama giriş wagtlaýyn elýeterli däl. Soňrak synanyşyň.',
    ],
];

$t = $text[$lang];
$error = '';
$identifier = '';
$returnTo = (string)($_GET['return'] ?? $_POST['return'] ?? '');
if (!preg_match('~^/verify/[A-Z0-9-]{5,100}$|^/retail-seller$~', $returnTo)) $returnTo = '';

$currentUser = tm_current_user();

if (
    $currentUser !== null
    && in_array($currentUser['role'], ['user', 'manufacturer'], true)
) {
    header('Location: ' . ($returnTo !== '' ? $returnTo : '/dashboard'), true, 303);
    exit;
}

if (
    $currentUser !== null
    && !in_array($currentUser['role'], ['user', 'manufacturer'], true)
) {
    $error = $t['admin'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    $password = $_POST['password'] ?? '';
    $csrf = $_POST['csrf_token'] ?? null;

    if (!tm_csrf_validate($csrf)) {
        $error = $t['session'];
    } elseif ($identifier === '' || $password === '') {
        $error = $t['required'];
    } else {
        try {
            $stmt = tm_db()->prepare(
                'SELECT id, password_hash, role, status
                 FROM users
                 WHERE username = :username OR email = :email
                 LIMIT 1'
            );

            $stmt->execute([
                'username' => $identifier,
                'email' => $identifier,
            ]);

            $user = $stmt->fetch();

            if (
                !$user ||
                !password_verify($password, $user['password_hash'])
            ) {
                $error = $t['invalid'];
            } elseif (!in_array($user['role'], ['user', 'manufacturer'], true)) {
                $error = $t['admin'];
            } elseif ($user['status'] !== 'active') {
                $error = $t['invalid'];
            } else {
                session_regenerate_id(true);

                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                $update = tm_db()->prepare(
                    'UPDATE users SET last_login = NOW() WHERE id = :id'
                );
                $update->execute(['id' => (int) $user['id']]);

                header('Location: ' . ($returnTo !== '' ? $returnTo : '/dashboard'), true, 303);
                exit;
            }
        } catch (Throwable $e) {
            error_log('TMDealer login error: ' . $e->getMessage());
            $error = $t['unavailable'];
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
            max-width: 420px;
            margin: 70px auto;
            padding: 32px;
            background: white;
            border-radius: 14px;
            box-shadow: 0 8px 30px rgba(0,0,0,.07);
        }

        .language-switcher {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin-bottom: 26px;
        }

        .language-switcher a {
            padding: 7px 13px;
            border: 1px solid #d0d5dd;
            border-radius: 6px;
            color: #475467;
            font-size: 13px;
            font-weight: 600;
        }

        .language-switcher a.active {
            background: #175cd3;
            border-color: #175cd3;
            color: white;
        }

        h1 { text-align: center; margin-top: 0; }
        .subtitle { text-align: center; color: #667085; line-height: 1.5; }

        label {
            display: block;
            margin: 18px 0 6px;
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
        button:disabled { opacity: .65; cursor: wait; }

        .error, .notice {
            padding: 12px;
            border-radius: 7px;
            margin: 15px 0;
            line-height: 1.5;
        }

        .error {
            background: #fef3f2;
            color: #b42318;
        }

        .notice {
            background: #ecfdf3;
            color: #027a48;
        }

        .forgot-link {
            display: block;
            text-align: right;
            margin-top: 12px;
            font-size: 14px;
        }

        .links {
            text-align: center;
            margin-top: 22px;
            font-size: 14px;
            line-height: 1.8;
        }

        .recovery-panel {
            display: none;
            margin-top: 24px;
            padding-top: 20px;
            border-top: 1px solid #eaecf0;
        }

        .recovery-panel h2 {
            text-align: center;
            font-size: 21px;
            margin: 0 0 10px;
        }

        .back-link {
            display: block;
            text-align: center;
            margin-top: 18px;
            font-size: 14px;
        }

        a { color: #175cd3; text-decoration: none; }
        a:hover { text-decoration: underline; }

        [hidden] { display: none !important; }
    </style>
</head>
<body>
<div class="container">
    <div class="language-switcher">
        <a href="/login?lang=en" class="<?= $lang === 'en' ? 'active' : '' ?>">English</a>
        <a href="/login?lang=ru" class="<?= $lang === 'ru' ? 'active' : '' ?>">Русский</a>
        <a href="/login?lang=tk" class="<?= $lang === 'tk' ? 'active' : '' ?>">Türkmençe</a>
    </div>

    <section id="login-panel">
        <h1><?= htmlspecialchars($t['welcome'], ENT_QUOTES, 'UTF-8') ?></h1>

        <p class="subtitle">
            <?= htmlspecialchars($t['subtitle'], ENT_QUOTES, 'UTF-8') ?>
        </p>

        <?php if ($error !== ''): ?>
            <div class="error">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="/login">
            <input type="hidden" name="return" value="<?= htmlspecialchars($returnTo, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars(tm_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

            <label for="identifier">
                <?= htmlspecialchars($t['identifier'], ENT_QUOTES, 'UTF-8') ?>
            </label>

            <input id="identifier" name="identifier" type="text"
                   required autocomplete="username"
                   value="<?= htmlspecialchars($identifier, ENT_QUOTES, 'UTF-8') ?>">

            <label for="password">
                <?= htmlspecialchars($t['password'], ENT_QUOTES, 'UTF-8') ?>
            </label>

            <input id="password" name="password" type="password"
                   required autocomplete="current-password">

            <a href="#" class="forgot-link" id="show-recovery">
                <?= htmlspecialchars($t['forgot'], ENT_QUOTES, 'UTF-8') ?>
            </a>

            <button type="submit">
                <?= htmlspecialchars($t['submit'], ENT_QUOTES, 'UTF-8') ?>
            </button>
        </form>

        <div class="links">
            <?= htmlspecialchars($t['no_account'], ENT_QUOTES, 'UTF-8') ?>
            <a href="/register<?= $returnTo !== '' ? '?return=' . rawurlencode($returnTo) : '' ?>">
                <?= htmlspecialchars($t['register'], ENT_QUOTES, 'UTF-8') ?>
            </a>
            <br>
            <a href="/">
                <?= htmlspecialchars($t['home'], ENT_QUOTES, 'UTF-8') ?>
            </a>
        </div>
    </section>

    <section id="recovery-panel" class="recovery-panel">
        <h2><?= htmlspecialchars($t['forgot_title'], ENT_QUOTES, 'UTF-8') ?></h2>

        <p class="subtitle">
            <?= htmlspecialchars($t['forgot_subtitle'], ENT_QUOTES, 'UTF-8') ?>
        </p>

        <div id="recovery-message" hidden aria-live="polite"></div>

        <form id="recovery-form">
            <label for="recovery-email">
                <?= htmlspecialchars($t['email'], ENT_QUOTES, 'UTF-8') ?>
            </label>

            <input id="recovery-email" name="email" type="email"
                   required autocomplete="email">

            <button type="submit" id="recovery-submit">
                <?= htmlspecialchars($t['send_reset'], ENT_QUOTES, 'UTF-8') ?>
            </button>
        </form>

        <form id="reset-form" hidden>
            <label for="recovery-code"><?= htmlspecialchars($t['code'], ENT_QUOTES, 'UTF-8') ?></label>
            <input id="recovery-code" name="code" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" minlength="8" required autocomplete="one-time-code">
            <p class="subtitle"><?= htmlspecialchars($t['code_note'], ENT_QUOTES, 'UTF-8') ?></p>
            <label for="new-password"><?= htmlspecialchars($t['new_password'], ENT_QUOTES, 'UTF-8') ?></label>
            <input id="new-password" type="password" minlength="12" required autocomplete="new-password">
            <label for="confirm-new-password"><?= htmlspecialchars($t['confirm_password'], ENT_QUOTES, 'UTF-8') ?></label>
            <input id="confirm-new-password" type="password" minlength="12" required autocomplete="new-password">
            <button type="submit"><?= htmlspecialchars($t['reset_password'], ENT_QUOTES, 'UTF-8') ?></button>
        </form>

        <a href="#" class="back-link" id="back-login">
            <?= htmlspecialchars($t['back_login'], ENT_QUOTES, 'UTF-8') ?>
        </a>
    </section>
</div>

<script>
(() => {
    const loginPanel = document.getElementById('login-panel');
    const recoveryPanel = document.getElementById('recovery-panel');
    const recoveryForm = document.getElementById('recovery-form');
    const resetForm = document.getElementById('reset-form');
    const recoveryMessage = document.getElementById('recovery-message');
    const recoverySubmit = document.getElementById('recovery-submit');
    const recoveryEmail = document.getElementById('recovery-email');

    const messages = {
        sent: <?= json_encode($t['reset_sent'], JSON_UNESCAPED_UNICODE) ?>,
        success: <?= json_encode($t['reset_success'], JSON_UNESCAPED_UNICODE) ?>,
        failed: <?= json_encode($t['reset_failed'], JSON_UNESCAPED_UNICODE) ?>,
        short: <?= json_encode($t['password_short'], JSON_UNESCAPED_UNICODE) ?>,
        mismatch: <?= json_encode($t['password_mismatch'], JSON_UNESCAPED_UNICODE) ?>,
        error: <?= json_encode($t['reset_error'], JSON_UNESCAPED_UNICODE) ?>
    };

    function showMessage(message, isError = false) {
        recoveryMessage.className = isError ? 'error' : 'notice';
        recoveryMessage.textContent = message;
        recoveryMessage.hidden = false;
    }

    document.getElementById('show-recovery').addEventListener('click', (event) => {
        event.preventDefault();
        loginPanel.hidden = true;
        recoveryPanel.style.display = 'block';
        recoveryEmail.focus();
    });

    document.getElementById('back-login').addEventListener('click', (event) => {
        event.preventDefault();
        recoveryPanel.style.display = 'none';
        loginPanel.hidden = false;
        recoveryMessage.hidden = true;
        recoveryForm.reset();
        resetForm.reset();
        recoveryForm.hidden = false;
        resetForm.hidden = true;
    });

    recoveryForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        recoveryMessage.hidden = true;
        recoverySubmit.disabled = true;
        try {
            const response = await fetch('/api/v1/auth/forgot-password', {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                body: JSON.stringify({action: 'request', email: recoveryEmail.value.trim()})
            });
            const data = await response.json();
            if (!response.ok || data.success !== true) throw new Error('request');
            showMessage(messages.sent);
            recoveryForm.hidden = true;
            resetForm.hidden = false;
            document.getElementById('recovery-code').focus();
        } catch (error) {
            showMessage(messages.error, true);
        } finally {
            recoverySubmit.disabled = false;
        }
    });

    resetForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const code = document.getElementById('recovery-code').value.trim();
        const password = document.getElementById('new-password').value;
        const confirm = document.getElementById('confirm-new-password').value;
        if (password.length < 12) return showMessage(messages.short, true);
        if (password !== confirm) return showMessage(messages.mismatch, true);
        const submit = resetForm.querySelector('button[type="submit"]');
        submit.disabled = true;
        try {
            const response = await fetch('/api/v1/auth/forgot-password', {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                body: JSON.stringify({action: 'reset', code, password, confirm_password: confirm})
            });
            const data = await response.json();
            if (!response.ok || data.success !== true) throw new Error(data.message || 'reset');
            showMessage(messages.success);
            resetForm.hidden = true;
            const back = document.getElementById('back-login');
            back.textContent = <?= json_encode($t['back_login'], JSON_UNESCAPED_UNICODE) ?>;
        } catch (error) {
            showMessage(error.message && error.message !== 'reset' ? error.message : messages.failed, true);
        } finally {
            submit.disabled = false;
        }
    });
})();
</script>
</body>
</html>
