<?php
declare(strict_types=1);

require_once '/var/www/tmdealer/app/auth.php';

tm_start_session();

if (isset($_GET['lang'])) {
    $requestedLang = (string) $_GET['lang'];

    if (in_array($requestedLang, ['en', 'ru', 'tk'], true)) {
        $_SESSION['lang'] = $requestedLang;
    }

    header('Location: /account');
    exit;
}

$lang = $_SESSION['lang'] ?? 'en';

if (!in_array($lang, ['en', 'ru', 'tk'], true)) {
    $lang = 'en';
}

$user = tm_require_login();
$businessPdo = tm_db();

// Buyer dashboard activity: data is scoped to the signed-in user.
$buyerPurchases = [];
$buyerScans = [];
$buyerPurchaseCount = 0;
$buyerScanCount = 0;
if (($user['role'] ?? '') === 'user') {
    try {
        $st = $businessPdo->prepare("SELECT COUNT(*) FROM product_purchases WHERE user_id=:uid");
        $st->execute(['uid'=>(int)$user['id']]);
        $buyerPurchaseCount = (int)$st->fetchColumn();
        $st = $businessPdo->prepare("SELECT COUNT(*) FROM scan_history WHERE user_id=:uid");
        $st->execute(['uid'=>(int)$user['id']]);
        $buyerScanCount = (int)$st->fetchColumn();
        $st = $businessPdo->prepare("SELECT pp.purchased_at,p.product_name,p.model,m.company_name AS manufacturer_name,c.category_name,pc.code_value FROM product_purchases pp JOIN products p ON p.id=pp.product_id JOIN product_codes pc ON pc.id=pp.product_code_id LEFT JOIN manufacturers m ON m.id=p.manufacturer_id LEFT JOIN categories c ON c.id=p.category_id WHERE pp.user_id=:uid ORDER BY pp.purchased_at DESC,pp.id DESC LIMIT 50");
        $st->execute(['uid'=>(int)$user['id']]);
        $buyerPurchases = $st->fetchAll(PDO::FETCH_ASSOC);
        $st = $businessPdo->prepare("SELECT sh.code_value,sh.result,sh.scanned_at,p.product_name,p.model,m.company_name AS manufacturer_name FROM scan_history sh LEFT JOIN products p ON p.id=sh.product_id LEFT JOIN manufacturers m ON m.id=p.manufacturer_id WHERE sh.user_id=:uid ORDER BY sh.scanned_at DESC,sh.id DESC LIMIT 50");
        $st->execute(['uid'=>(int)$user['id']]);
        $buyerScans = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('TMDealer buyer dashboard history: '.$e->getMessage());
    }
}



// Business profile applications and per-session profile selection.
$businessNotice = '';
$businessError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string)($_POST['action'] ?? ''), ['apply_business_profile','select_business_profile'], true)) {
    if (!tm_csrf_validate((string)($_POST['csrf_token'] ?? ''))) {
        $businessError = 'Недействительный CSRF-токен. Обновите страницу.';
    } else {
        try {
            if ($_POST['action'] === 'select_business_profile') {
                $profileId = filter_var($_POST['profile_id'] ?? null, FILTER_VALIDATE_INT);
                $st = $businessPdo->prepare("SELECT id FROM business_profiles WHERE id=:id AND user_id=:uid AND status='approved' LIMIT 1");
                $st->execute(['id'=>$profileId,'uid'=>(int)$user['id']]);
                if (!$profileId || !$st->fetchColumn()) throw new RuntimeException('Выбранный профиль не найден или не одобрен.');
                $_SESSION['active_business_profile_id'] = (int)$profileId;
                $businessNotice = 'Активный профиль изменён.';
            } else {
                $type = (string)($_POST['profile_type'] ?? '');
                if (!in_array($type, ['manufacturer','dealer','retail_seller'], true)) throw new RuntimeException('Неверный тип профиля.');
                $company = trim((string)($_POST['company_name'] ?? ''));
                $reg = trim((string)($_POST['registration_number'] ?? ''));
                $brandMode = (string)($_POST['brand_mode'] ?? 'existing');
                $brandId = $type === 'dealer' && $brandMode === 'existing' ? (int)($_POST['manufacturer_id'] ?? 0) : 0;
                $brandName = trim((string)($_POST['new_brand_name'] ?? ''));
                $brandReg = trim((string)($_POST['new_brand_registration_number'] ?? ''));
                if ($company === '' || mb_strlen($company)>200) throw new RuntimeException('Укажите корректное название компании или магазина.');
                if ($type === 'manufacturer' && $reg === '') throw new RuntimeException('Для Manufacturer необходим регистрационный номер.');
                if ($type === 'dealer') {
                    if (!in_array($brandMode, ['existing','new'], true)) throw new RuntimeException('Выберите способ привязки бренда.');
                    if ($brandMode === 'existing') {
                        $st=$businessPdo->prepare("SELECT id FROM manufacturers WHERE id=:id AND status='approved'");
                        $st->execute(['id'=>$brandId]);
                        if (!$brandId || !$st->fetchColumn()) throw new RuntimeException('Выберите действующий одобренный бренд.');
                    } else {
                        if ($brandName === '' || mb_strlen($brandName)>200 || $brandReg === '' || mb_strlen($brandReg)>100) throw new RuntimeException('Для нового бренда укажите название и регистрационный номер.');
                    }
                }
                $businessPdo->beginTransaction();
                $lock=$businessPdo->prepare("SELECT id,manufacturer_id FROM users WHERE id=:uid FOR UPDATE");
                $lock->execute(['uid'=>(int)$user['id']]);
                $lockedAccount=$lock->fetch(PDO::FETCH_ASSOC);
                if (!$lockedAccount) throw new RuntimeException('Пользователь не найден.');
                if ($type === 'dealer' && !empty($lockedAccount['manufacturer_id'])) throw new RuntimeException('Аккаунт уже связан с брендом Manufacturer. Создание Dealer-профиля запрещено.');
                if (in_array($type, ['manufacturer','dealer'], true)) {
                    $opposite = $type === 'manufacturer' ? 'dealer' : 'manufacturer';
                    $st=$businessPdo->prepare("SELECT id FROM business_profiles WHERE user_id=:uid AND profile_type=:opposite AND status IN ('pending','approved','suspended') LIMIT 1");
                    $st->execute(['uid'=>(int)$user['id'],'opposite'=>$opposite]);
                    if ($st->fetchColumn()) throw new RuntimeException('Нельзя совмещать профили Manufacturer и Dealer. Сначала завершите или отклоните существующую заявку.');
                    if ($type === 'manufacturer') {
                        $st=$businessPdo->prepare("SELECT id FROM business_profiles WHERE user_id=:uid AND profile_type='manufacturer' AND status IN ('pending','approved','suspended') LIMIT 1");
                        $st->execute(['uid'=>(int)$user['id']]);
                        if ($st->fetchColumn()) throw new RuntimeException('У аккаунта уже есть заявка или профиль Manufacturer. Повторная регистрация бренда запрещена.');
                    }
                }
                $st=$businessPdo->prepare("SELECT id FROM business_profiles WHERE user_id=:uid AND profile_type=:type AND brand_key=:brand AND status IN ('pending','approved','suspended') LIMIT 1");
                $st->execute(['uid'=>(int)$user['id'],'type'=>$type,'brand'=>$brandId]);
                if ($st->fetchColumn()) throw new RuntimeException('Такой профиль уже существует или ожидает рассмотрения.');
                $profileReg = $type === 'manufacturer' ? $reg : '';
                $ins=$businessPdo->prepare("INSERT INTO business_profiles (user_id,profile_type,manufacturer_id,company_name,registration_number,tax_number,country,address,contact_person,email,phone,status) VALUES (:uid,:type,:brand,:company,:reg,:tax,:country,:address,:contact,:email,:phone,'pending')");
                $ins->execute(['uid'=>(int)$user['id'],'type'=>$type,'brand'=>$brandId ?: null,'company'=>$company,'reg'=>$profileReg ?: null,'tax'=>trim((string)($_POST['tax_number']??'')) ?: null,'country'=>trim((string)($_POST['country']??'Turkmenistan')) ?: 'Turkmenistan','address'=>trim((string)($_POST['address']??'')) ?: null,'contact'=>trim((string)($_POST['contact_person']??$user['full_name'])) ?: null,'email'=>trim((string)($_POST['company_email']??$user['email'])) ?: null,'phone'=>trim((string)($_POST['company_phone']??$user['phone'])) ?: null]);
                $pid=(int)$businessPdo->lastInsertId();
                $data=['company_name'=>$company,'registration_number'=>$profileReg,'tax_number'=>trim((string)($_POST['tax_number']??'')),'country'=>trim((string)($_POST['country']??'Turkmenistan')),'address'=>trim((string)($_POST['address']??'')),'contact_person'=>trim((string)($_POST['contact_person']??$user['full_name'])),'email'=>trim((string)($_POST['company_email']??$user['email'])),'phone'=>trim((string)($_POST['company_phone']??$user['phone']))];
                if ($type === 'dealer' && $brandMode === 'new') {
                    $data['brand_application'] = true;
                    $data['brand_company_name'] = $brandName;
                    $data['brand_registration_number'] = $brandReg;
                    $data['brand_tax_number'] = trim((string)($_POST['new_brand_tax_number']??''));
                    $data['brand_country'] = trim((string)($_POST['new_brand_country']??$_POST['country']??'Turkmenistan')) ?: 'Turkmenistan';
                    $data['brand_address'] = trim((string)($_POST['new_brand_address']??''));
                    $data['brand_contact_person'] = trim((string)($_POST['new_brand_contact_person']??$_POST['contact_person']??$user['full_name']));
                    $data['brand_email'] = trim((string)($_POST['new_brand_email']??$_POST['company_email']??$user['email']));
                    $data['brand_phone'] = trim((string)($_POST['new_brand_phone']??$_POST['company_phone']??$user['phone']));
                }
                $app=$businessPdo->prepare("INSERT INTO business_applications (profile_id,applicant_user_id,application_type,manufacturer_id,status,submitted_data) VALUES (:pid,:uid,:type,:brand,'pending',:data)");
                $app->execute(['pid'=>$pid,'uid'=>(int)$user['id'],'type'=>$type,'brand'=>$brandId ?: null,'data'=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
                $businessPdo->commit();
                $businessNotice='Заявка отправлена администратору. Права профиля появятся после одобрения.';
            }
        } catch (Throwable $e) {
            if ($businessPdo->inTransaction()) $businessPdo->rollBack();
            $businessError=$e instanceof RuntimeException ? $e->getMessage() : 'Не удалось обработать профиль. Проверьте, что SQL-миграция установлена.';
            if (!($e instanceof RuntimeException)) error_log('TMDealer business profile account: '.$e->getMessage());
        }
    }
}


// Account settings actions are separate from the manufacturer application workflow.
$accountMessage = '';
$accountMessageType = 'info';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string)($_POST['action'] ?? ''), ['update_profile','change_password','request_email_change','confirm_email_change'], true)) {
    $action = (string)$_POST['action'];
    if (!tm_csrf_validate((string)($_POST['csrf_token'] ?? ''))) {
        $accountMessage = 'csrf'; $accountMessageType = 'error';
    } else {
        try {
            $pdo = tm_db();
            if ($action === 'update_profile') {
                $fullName = trim((string)($_POST['full_name'] ?? ''));
                $phone = trim((string)($_POST['phone'] ?? ''));
                if ($fullName === '' || mb_strlen($fullName) > 150 || mb_strlen($phone) > 40) throw new RuntimeException('invalid_profile');
                $st = $pdo->prepare('UPDATE users SET full_name=:name, phone=:phone WHERE id=:id');
                $st->execute(['name'=>$fullName,'phone'=>$phone !== '' ? $phone : null,'id'=>(int)$user['id']]);
                $accountMessage='profile_saved'; $accountMessageType='success';
            } elseif ($action === 'change_password') {
                $current = (string)($_POST['current_password'] ?? '');
                $new = (string)($_POST['new_password'] ?? '');
                $confirm = (string)($_POST['confirm_password'] ?? '');
                $st=$pdo->prepare('SELECT password_hash FROM users WHERE id=:id LIMIT 1'); $st->execute(['id'=>(int)$user['id']]); $hash=(string)$st->fetchColumn();
                if (!password_verify($current,$hash)) throw new RuntimeException('wrong_password');
                if (strlen($new)<12 || $new!==$confirm) throw new RuntimeException('password_policy');
                $st=$pdo->prepare('UPDATE users SET password_hash=:hash WHERE id=:id'); $st->execute(['hash'=>password_hash($new,PASSWORD_DEFAULT),'id'=>(int)$user['id']]);
                $accountMessage='password_saved'; $accountMessageType='success';
            } elseif ($action === 'request_email_change') {
                $newEmail = strtolower(trim((string)($_POST['new_email'] ?? '')));
                if (!filter_var($newEmail,FILTER_VALIDATE_EMAIL) || strlen($newEmail)>254) throw new RuntimeException('invalid_email');
                $st=$pdo->prepare('SELECT id FROM users WHERE email=:email AND id<>:id LIMIT 1'); $st->execute(['email'=>$newEmail,'id'=>(int)$user['id']]);
                if ($st->fetchColumn()) throw new RuntimeException('email_exists');
                $code=(string)random_int(100000,999999);
                $pdo->prepare('DELETE FROM email_change_verifications WHERE user_id=:id')->execute(['id'=>(int)$user['id']]);
                $st=$pdo->prepare('INSERT INTO email_change_verifications (user_id,new_email,code_hash,expires_at) VALUES (:id,:email,:hash,DATE_ADD(NOW(),INTERVAL 10 MINUTE))');
                $st->execute(['id'=>(int)$user['id'],'email'=>$newEmail,'hash'=>password_hash($code,PASSWORD_DEFAULT)]);
                tm_send_verification_email($newEmail,(string)$user['full_name'],$code);
                $accountMessage='email_code_sent'; $accountMessageType='success';
            } elseif ($action === 'confirm_email_change') {
                $code=trim((string)($_POST['email_code'] ?? ''));
                $st=$pdo->prepare('SELECT id,new_email,code_hash FROM email_change_verifications WHERE user_id=:id AND expires_at>NOW() ORDER BY id DESC LIMIT 1');
                $st->execute(['id'=>(int)$user['id']]); $pending=$st->fetch(PDO::FETCH_ASSOC);
                if (!$pending || !preg_match('/^\d{6}$/',$code) || !password_verify($code,(string)$pending['code_hash'])) throw new RuntimeException('invalid_email_code');
                $pdo->beginTransaction();
                $upd=$pdo->prepare('UPDATE users SET email=:email WHERE id=:id'); $upd->execute(['email'=>$pending['new_email'],'id'=>(int)$user['id']]);
                $pdo->prepare('DELETE FROM email_change_verifications WHERE user_id=:id')->execute(['id'=>(int)$user['id']]);
                $pdo->commit(); $accountMessage='email_saved'; $accountMessageType='success';
            }
            $user = tm_require_login();
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
            $known = ['invalid_profile','wrong_password','password_policy','invalid_email','email_exists','invalid_email_code'];
            $accountMessage = in_array($e->getMessage(),$known,true) ? $e->getMessage() : 'settings_failed';
            $accountMessageType='error';
            if (!in_array($e->getMessage(),$known,true)) error_log('TMDealer account settings: '.$e->getMessage());
        }
    }
}

$translations = [
    'en' => [
        'title' => 'My Account',
        'settings'=>'Account settings','save_profile'=>'Save profile','change_password'=>'Change password','current_password'=>'Current password','new_password'=>'New password','confirm_password'=>'Confirm new password','request_email'=>'Send verification code','new_email'=>'New email address','email_code'=>'Email verification code','confirm_email'=>'Confirm email change','profile_saved'=>'Profile updated.','password_saved'=>'Password changed successfully.','email_code_sent'=>'A verification code has been sent to the new email address.','email_saved'=>'Email address updated successfully.','csrf'=>'Security token invalid. Refresh the page.','invalid_profile'=>'Enter a valid name and phone number.','wrong_password'=>'Current password is incorrect.','password_policy'=>'New password must contain at least 12 characters and match confirmation.','email_exists'=>'This email address is already in use.','invalid_email_code'=>'The verification code is invalid or expired.','settings_failed'=>'Could not update account settings. Please try again.',
        'subtitle' => 'Welcome to your TMDealer account.',
        'full_name' => 'Full Name',
        'username' => 'Username',
        'email' => 'Email',
        'phone' => 'Phone',
        'account_type' => 'Account Type',
        'status' => 'Status',
        'user' => 'User',
        'manufacturer' => 'Manufacturer',
        'admin' => 'Administrator',
        'active' => 'Active',
        'pending' => 'Pending',
        'blocked' => 'Blocked',
        'home' => 'Home',
        'logout' => 'Sign Out',
        'language' => 'Language',
        'not_provided' => 'Not provided',
        'manufacturer_section' => 'Manufacturer application',
        'become_manufacturer' => 'Become a manufacturer',
        'application_pending' => 'Your application is under review.',
        'application_approved' => 'Your manufacturer application has been approved.',
        'application_rejected' => 'Your application was rejected.',
        'rejection_reason' => 'Reason for rejection',
        'company_name' => 'Company name',
        'registration_number' => 'Registration number',
        'tax_number' => 'Tax number',
        'country' => 'Country',
        'address' => 'Company address',
        'contact_person' => 'Contact person',
        'company_email' => 'Company email',
        'company_phone' => 'Company phone',
        'submit_application' => 'Submit application',
        'resubmit_application' => 'Update and resubmit',
        'required_fields' => 'Please fill in all required fields.',
        'invalid_email' => 'Please enter a valid email address.',
        'field_too_long' => 'One or more fields exceed the allowed length.',
        'registration_exists' => 'This registration number is already registered.',
        'tax_exists' => 'This tax number is already registered.',
        'already_submitted' => 'An application is already under review or approved.',
        'application_saved' => 'Your application has been submitted successfully.',
        'application_save_failed' => 'Could not save the application. Please try again.',
        'csrf_error' => 'The security token is invalid. Please refresh the page and try again.',
        'not_eligible' => 'Your account is not eligible to submit an application.',
        'optional' => 'Optional',
        'required' => 'Required',
    ],
    'ru' => [
        'title' => 'Мой аккаунт',
        'settings'=>'Настройки аккаунта','save_profile'=>'Сохранить профиль','change_password'=>'Изменить пароль','current_password'=>'Текущий пароль','new_password'=>'Новый пароль','confirm_password'=>'Подтвердите новый пароль','request_email'=>'Отправить код подтверждения','new_email'=>'Новый адрес электронной почты','email_code'=>'Код подтверждения email','confirm_email'=>'Подтвердить смену email','profile_saved'=>'Профиль обновлён.','password_saved'=>'Пароль успешно изменён.','email_code_sent'=>'Код подтверждения отправлен на новый адрес.','email_saved'=>'Адрес электронной почты успешно изменён.','csrf'=>'Защитный токен недействителен. Обновите страницу.','invalid_profile'=>'Введите корректное имя и номер телефона.','wrong_password'=>'Текущий пароль указан неверно.','password_policy'=>'Новый пароль должен содержать не менее 12 символов; подтверждение должно совпадать.','email_exists'=>'Этот адрес электронной почты уже используется.','invalid_email_code'=>'Код подтверждения неверен или срок его действия истёк.','settings_failed'=>'Не удалось обновить настройки аккаунта. Попробуйте ещё раз.',
        'subtitle' => 'Добро пожаловать в TMDealer.',
        'full_name' => 'Полное имя',
        'username' => 'Имя пользователя',
        'email' => 'Электронная почта',
        'phone' => 'Телефон',
        'account_type' => 'Тип учётной записи',
        'status' => 'Статус',
        'user' => 'Пользователь',
        'manufacturer' => 'Производитель',
        'admin' => 'Администратор',
        'active' => 'Активен',
        'pending' => 'Ожидает',
        'blocked' => 'Заблокирован',
        'home' => 'Главная',
        'logout' => 'Выйти',
        'language' => 'Язык',
        'not_provided' => 'Не указано',
        'manufacturer_section' => 'Заявка на статус производителя',
        'become_manufacturer' => 'Стать производителем',
        'application_pending' => 'Ваша заявка находится на рассмотрении.',
        'application_approved' => 'Ваша заявка на статус производителя одобрена.',
        'application_rejected' => 'Ваша заявка отклонена.',
        'rejection_reason' => 'Причина отказа',
        'company_name' => 'Название компании',
        'registration_number' => 'Регистрационный номер',
        'tax_number' => 'Налоговый номер',
        'country' => 'Страна',
        'address' => 'Адрес компании',
        'contact_person' => 'Контактное лицо',
        'company_email' => 'Электронная почта компании',
        'company_phone' => 'Телефон компании',
        'submit_application' => 'Отправить заявку',
        'resubmit_application' => 'Изменить и отправить повторно',
        'required_fields' => 'Заполните все обязательные поля.',
        'invalid_email' => 'Введите корректный адрес электронной почты.',
        'field_too_long' => 'Одно или несколько полей превышают допустимую длину.',
        'registration_exists' => 'Компания с таким регистрационным номером уже зарегистрирована.',
        'tax_exists' => 'Компания с таким налоговым номером уже зарегистрирована.',
        'already_submitted' => 'Заявка уже находится на рассмотрении или одобрена.',
        'application_saved' => 'Ваша заявка успешно отправлена.',
        'application_save_failed' => 'Не удалось сохранить заявку. Попробуйте ещё раз.',
        'csrf_error' => 'Недействительный защитный токен. Обновите страницу и попробуйте снова.',
        'not_eligible' => 'Ваша учётная запись не может подать заявку.',
        'optional' => 'Необязательно',
        'required' => 'Обязательно',
    ],
    'tk' => [
        'title' => 'Şahsy hasap',
        'settings'=>'Hasap sazlamalary','save_profile'=>'Profili saklamak','change_password'=>'Paroly üýtgetmek','current_password'=>'Häzirki parol','new_password'=>'Täze parol','confirm_password'=>'Täze paroly tassyklaň','request_email'=>'Tassyklaýyş koduny ibermek','new_email'=>'Täze elektron poçta','email_code'=>'Email tassyklaýyş kody','confirm_email'=>'Email üýtgetmesini tassyklamak','profile_saved'=>'Profil täzelendi.','password_saved'=>'Parol üstünlikli üýtgedildi.','email_code_sent'=>'Tassyklaýyş kody täze salga iberildi.','email_saved'=>'Elektron poçta salgysy üýtgedildi.','csrf'=>'Howpsuzlyk belgisi nädogry. Sahypany täzeläň.','invalid_profile'=>'Dogry ady we telefon belgisini giriziň.','wrong_password'=>'Häzirki parol nädogry.','password_policy'=>'Täze parol azyndan 12 nyşandan ybarat bolmaly we tassyklama bilen gabat gelmeli.','email_exists'=>'Bu elektron poçta salgysy eýýäm ulanylýar.','invalid_email_code'=>'Tassyklaýyş kody nädogry ýa-da möhleti geçdi.','settings_failed'=>'Hasap sazlamalaryny üýtgedip bolmady. Täzeden synanyşyň.',
        'subtitle' => 'TMDealer hasabyňyza hoş geldiňiz.',
        'full_name' => 'Doly ady',
        'username' => 'Ulanyjy ady',
        'email' => 'Elektron poçta',
        'phone' => 'Telefon',
        'account_type' => 'Hasap görnüşi',
        'status' => 'Ýagdaýy',
        'user' => 'Ulanyjy',
        'manufacturer' => 'Öndüriji',
        'admin' => 'Administrator',
        'active' => 'Işjeň',
        'pending' => 'Garaşylýar',
        'blocked' => 'Bloklanan',
        'home' => 'Baş sahypa',
        'logout' => 'Ulgamdan çykmak',
        'language' => 'Dil',
        'not_provided' => 'Görkezilmedik',
        'manufacturer_section' => 'Öndüriji derejesi üçin arza',
        'become_manufacturer' => 'Öndüriji bolmak',
        'application_pending' => 'Arzaňyza seredilýär.',
        'application_approved' => 'Öndüriji derejesi üçin arzaňyz tassyklandy.',
        'application_rejected' => 'Arzaňyz ret edildi.',
        'rejection_reason' => 'Ret edilmeginiň sebäbi',
        'company_name' => 'Kompaniýanyň ady',
        'registration_number' => 'Hasaba alyş belgisi',
        'tax_number' => 'Salgyt belgisi',
        'country' => 'Ýurt',
        'address' => 'Kompaniýanyň salgysy',
        'contact_person' => 'Habarlaşmak üçin jogapkär adam',
        'company_email' => 'Kompaniýanyň elektron poçtasy',
        'company_phone' => 'Kompaniýanyň telefony',
        'submit_application' => 'Arza ibermek',
        'resubmit_application' => 'Üýtgedip täzeden ibermek',
        'required_fields' => 'Hökmany meýdançalary dolduryň.',
        'invalid_email' => 'Dogry elektron poçta salgysyny giriziň.',
        'field_too_long' => 'Bir ýa-da birnäçe meýdançadaky maglumat rugsat edilen uzynlykdan geçýär.',
        'registration_exists' => 'Bu hasaba alyş belgisi eýýäm hasaba alnan.',
        'tax_exists' => 'Bu salgyt belgisi eýýäm hasaba alnan.',
        'already_submitted' => 'Arza eýýäm seredilýär ýa-da tassyklandy.',
        'application_saved' => 'Arzaňyz üstünlikli iberildi.',
        'application_save_failed' => 'Arzany ýatda saklap bolmady. Täzeden synanyşyň.',
        'csrf_error' => 'Howpsuzlyk belgisi nädogry. Sahypany täzeläp, täzeden synanyşyň.',
        'not_eligible' => 'Hasabyňyz arza ibermäge hukukly däl.',
        'optional' => 'Hökmany däl',
        'required' => 'Hökmany',
    ],
];

$t = $translations[$lang];

function account_h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$role = $translations[$lang][$user['role']] ?? $user['role'];
$status = $translations[$lang][$user['status']] ?? $user['status'];

function account_value(mixed $value, string $fallback): string
{
    return account_h(($value === null || $value === '') ? $fallback : $value);
}
$workspaceTitle = $t['title'];
$workspaceActive = 'overview';
$workspaceCustomNav = [
 ['key'=>'overview','href'=>'/account#overview','label'=>['en'=>'Dashboard','ru'=>'Панель управления','tk'=>'Dolandyryş paneli'],'icon'=>'▦'],
 ['key'=>'account','href'=>'/account#account-settings','label'=>['en'=>'Account Settings','ru'=>'Настройки аккаунта','tk'=>'Hasap sazlamalary'],'icon'=>'⚙'],
 ['key'=>'profiles','href'=>'/account#business-profiles','label'=>['en'=>'Business Profiles','ru'=>'Бизнес-профили','tk'=>'Iş profilleri'],'icon'=>'▧'],
];
if (($user['role'] ?? '') === 'user') { array_splice($workspaceCustomNav, 1, 0, [[ 'key'=>'history','href'=>'/account#activity-history','label'=>['en'=>'History','ru'=>'История','tk'=>'Taryh'],'icon'=>'◷' ]]); }
$workspaceUser = $user;
$workspaceHasRetailSeller = false;
$wsRetailCheck = $businessPdo->prepare("SELECT 1 FROM business_profiles WHERE user_id=:uid AND profile_type='retail_seller' AND status='approved' LIMIT 1");
$wsRetailCheck->execute(['uid'=>(int)$user['id']]);
$workspaceHasRetailSeller = (bool)$wsRetailCheck->fetchColumn();
$workspaceHasBusinessProfiles = true;
$workspaceLang = $lang;
?>
<!DOCTYPE html>
<html lang="<?= account_h($lang) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= account_h($t['title']) ?> - TMDealer</title>
    <link rel="stylesheet" href="/assets/role-workspace.css">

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
            max-width: 650px;
            margin: 40px auto;
            padding: 30px;
            background: white;
            border-radius: 14px;
            box-shadow: 0 8px 30px rgba(0,0,0,.07);
        }

        h1 { margin-top: 0; }
        .subtitle { color: #667085; }

        .language {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            margin-bottom: 25px;
        }

        .language a {
            padding: 7px 11px;
            border-radius: 6px;
            text-decoration: none;
            color: #475467;
            background: #f2f4f7;
            font-size: 13px;
        }

        .language a.active {
            background: #175cd3;
            color: white;
        }

        .profile {
            margin-top: 25px;
            border-top: 1px solid #eaecf0;
        }

        .item {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 15px 0;
            border-bottom: 1px solid #eaecf0;
        }

        .item strong { color: #475467; }
        .value { text-align: right; overflow-wrap: anywhere; }

        .actions {
            display: flex;
            gap: 12px;
            margin-top: 25px;
            flex-wrap: wrap;
        }

        .button {
            display: inline-block;
            padding: 12px 20px;
            border: 0;
            border-radius: 7px;
            background: #175cd3;
            color: white;
            text-decoration: none;
            font-size: 14px;
            cursor: pointer;
        }


        .manufacturer-section {
            margin-top: 30px;
            padding-top: 24px;
            border-top: 1px solid #eaecf0;
        }

        .manufacturer-section h2 {
            margin: 0 0 16px;
            font-size: 20px;
        }

        .application-message {
            margin: 15px 0;
            padding: 13px 15px;
            border-radius: 7px;
            background: #eff8ff;
            color: #175cd3;
            line-height: 1.5;
        }

        .application-error {
            background: #fef3f2;
            color: #b42318;
        }

        .application-success {
            background: #ecfdf3;
            color: #027a48;
        }

        .application-form {
            margin-top: 18px;
        }

        .application-form label {
            display: block;
            margin: 14px 0 6px;
            font-size: 14px;
            font-weight: 600;
            color: #344054;
        }

        .application-form input,
        .application-form textarea {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #d0d5dd;
            border-radius: 7px;
            font: inherit;
            color: #1d2939;
        }

        .application-form textarea {
            min-height: 80px;
            resize: vertical;
        }

        .application-form input:focus,
        .application-form textarea:focus {
            outline: none;
            border-color: #175cd3;
            box-shadow: 0 0 0 3px rgba(23,92,211,.12);
        }

        .application-form .button {
            margin-top: 20px;
        }

        .application-details {
            margin-top: 15px;
            border-top: 1px solid #eaecf0;
        }

        .application-details .item:last-child {
            border-bottom: 0;
        }

        .application-toggle {
            margin-top: 18px;
        }

        .application-toggle summary {
            list-style: none;
            width: fit-content;
        }

        .application-toggle summary::-webkit-details-marker {
            display: none;
        }

        .required-mark {
            color: #d92d20;
        }

        .logout { background: #d92d20; }

        @media(max-width: 480px) {
            .container { padding: 22px; }
            .item { flex-direction: column; gap: 5px; }
            .value { text-align: left; }
        }
    
/* Dashboard layout aligned with the Dealer workspace reference */
.workspace-content{max-width:1540px;padding:38px 42px 70px;background:radial-gradient(ellipse at 92% 0%,#e1f2ff 0,transparent 34%),linear-gradient(180deg,#f7fbff 0%,#eef6ff 100%)}
.dashboard-hero{display:grid;grid-template-columns:minmax(0,.82fr) minmax(0,1.18fr);align-items:center;gap:28px;min-height:250px;padding:24px 30px;overflow:hidden;border:1px solid #cfe5f8;border-radius:24px;background:linear-gradient(105deg,#e8f5ff 0%,#d9efff 38%,#e8fff2 100%);box-shadow:0 15px 35px #164d8014}
.dashboard-hero:after{right:30%;top:-260px;width:430px;height:430px;background:#20bf6318}
.hero-copy{max-width:none;min-width:0;z-index:2}
.dashboard-hero h1{max-width:560px;margin:15px 0 10px;color:#10234b;font-size:clamp(27px,2.5vw,36px);line-height:1.12;letter-spacing:-.7px}
.dashboard-hero p{max-width:440px;color:#304d77;font-size:15px;line-height:1.5}
.hero-eyebrow{color:#41638d;font-size:10px;font-weight:800;letter-spacing:.13em}
.hero-dot{display:inline-block;width:8px;height:8px;margin-right:5px;border-radius:50%;background:#20bf63}
.hero-foot{display:flex;align-items:center;flex-wrap:wrap;gap:9px;margin-top:16px}
.hero-role{display:inline-flex;align-items:center;padding:7px 12px;border:1px solid #d6e5f5;border-radius:20px;background:#fff;color:#175cd3;font-size:11px;font-weight:750}
.hero-status{display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border:1px solid #ccefdc;border-radius:20px;background:#effbf4;color:#14844c;font-size:11px;font-weight:750}
.hero-status i{width:7px;height:7px;border-radius:50%;background:#20bf63}
.hero-caption{color:#71839b;font-size:11px}
.dashboard-scene{position:relative;z-index:1;width:100%;height:220px;min-width:0;overflow:hidden;border-radius:18px;box-shadow:0 12px 28px #1c54851c;mask-image:linear-gradient(90deg,transparent 0%,#000 10%,#000 100%)}
.dashboard-scene img{position:absolute;top:0;right:0;width:160%;height:100%;max-width:none;object-fit:cover;object-position:right center;display:block}.dashboard-illustration{display:block;width:100%;height:100%;object-fit:cover}
.stats-heading{display:flex;align-items:end;justify-content:space-between;gap:15px;margin:22px 0 15px}
.stats-heading span{color:#8295b1;font-size:10px;font-weight:800;letter-spacing:.14em}
.stats-heading h2{margin:0;color:#142c52;font-size:22px}
.cards.buyer-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:0 0 17px}
.cards.buyer-stats .card{position:relative;min-width:0;min-height:110px;padding:19px 21px;border:1px solid #dceafa;border-radius:18px;background:linear-gradient(135deg,#fff,#f2f8ff);box-shadow:0 8px 22px #174e8010;color:#657894;font-size:13px}
.cards.buyer-stats .card:nth-child(2){background:linear-gradient(135deg,#f1fff5,#e3f8e9)}
.cards.buyer-stats .card:nth-child(3){background:linear-gradient(135deg,#fffaf0,#fff2dc)}
.cards.buyer-stats .card:nth-child(4){background:linear-gradient(135deg,#f5faff,#e5f3ff)}
.cards.buyer-stats .card:before{display:none}
.cards.buyer-stats .card strong{display:block;margin-top:15px;color:#102b55;font-size:clamp(22px,2vw,31px);overflow-wrap:anywhere}
.overview-lower{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(260px,.9fr);gap:18px;margin-top:22px}
.overview-panel{min-width:0;margin:0;padding:21px 22px;border:1px solid #dfeafa;border-radius:18px;background:#ffffffed;box-shadow:0 8px 24px #174e800b}
.overview-panel h2{display:flex;align-items:center;gap:10px;margin:0 0 15px;color:#142c52;font-size:19px}
.panel-mark{color:#0866d7;font-size:22px}
.recent-list{display:grid}
.recent-item{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:12px;padding:12px 0;border-top:1px solid #edf2f8}
.recent-item:first-child{border-top:0;padding-top:0}
.recent-name{font-weight:750;color:#142b50;overflow-wrap:anywhere}
.recent-meta{display:block;margin-top:4px;color:#7b8ba4;font-size:12px}
.recent-status{white-space:nowrap;padding:6px 10px;border-radius:20px;background:#effbf4;color:#16804a;font-size:11px;font-weight:750}
.quick-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.quick-action{min-height:76px;display:flex;align-items:center;justify-content:center;gap:9px;padding:14px;border:1px solid #cfe2f8;border-radius:14px;background:linear-gradient(135deg,#fff,#f0f7ff);color:#075fc7;text-align:center;text-decoration:none;font-weight:750;transition:.18s}
.quick-action:hover{transform:translateY(-2px);box-shadow:0 8px 18px #0866d71a}
.quick-action span{font-size:21px}
.panel-link{display:inline-block;margin-top:15px;color:#075fc7;font-size:13px;font-weight:750;text-decoration:none}
.empty-note{color:#7b8ba4;font-size:13px}
@media(max-width:1100px){.cards.buyer-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.dashboard-hero{grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr);gap:18px;padding:22px}.dashboard-scene{height:190px}.overview-lower{grid-template-columns:1fr}}
@media(max-width:680px){.workspace-content{padding:22px 14px 42px}.dashboard-hero{display:grid;grid-template-columns:1fr;padding:22px 19px;gap:14px}.dashboard-hero h1{font-size:26px}.dashboard-scene{height:160px;width:100%;mask-image:none}.dashboard-scene img{width:145%}.dashboard-illustration{min-height:160px}.overview-lower{grid-template-columns:1fr;gap:13px}.overview-panel{padding:18px}.quick-action{min-height:68px}.cards.buyer-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:390px){.cards.buyer-stats,.quick-grid{grid-template-columns:1fr}}

</style>
<link rel="stylesheet" href="/assets/buyer-retail-workspace.css">
</head>

<?php require __DIR__ . '/includes/workspace-shell.php'; ?>
<style>
.workspace-view{display:none}.workspace-view.is-active{display:block}.buyer-history-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.buyer-history-heading p{color:#64748b}.buyer-history-table{overflow-x:auto}.buyer-history-table table{width:100%;border-collapse:collapse;font-size:13px}.buyer-history-table th,.buyer-history-table td{text-align:left;padding:10px 8px;border-bottom:1px solid #e8edf3;white-space:nowrap}.buyer-history-table small{display:block;color:#64748b}.buyer-overview-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-top:22px}.buyer-card{background:#fff;border:1px solid #e5eaf2;border-radius:16px;padding:22px;box-shadow:0 5px 18px #19385a08}.buyer-card h2{font-size:17px;margin:0 0 12px}.buyer-card strong{font-size:22px}.buyer-card p{color:#64748b;font-size:13px}.buyer-actions{display:flex;flex-direction:column;gap:10px}.buyer-action{padding:11px 13px;border:1px solid #e5eaf2;border-radius:10px;text-decoration:none;color:#175cd3;font-weight:650}.workspace-content .workspace-view>.manufacturer-section,.workspace-content .workspace-view>.account-section{margin:0}.workspace-content .workspace-view>h1{margin-top:0}@media(max-width:850px){.buyer-overview-grid{grid-template-columns:1fr 1fr}}@media(max-width:600px){.buyer-overview-grid,.buyer-history-grid{grid-template-columns:1fr}}

/* Buyer workspace visual refresh */
.workspace-content{padding-top:34px}
.workspace-content .workspace-hero{position:relative;min-height:230px;padding:38px 42px;border:0;border-radius:26px;background:radial-gradient(circle at 88% 18%,rgba(255,255,255,.72),transparent 25%),linear-gradient(115deg,#102f56 0%,#175cd3 58%,#2b8a9e 100%);box-shadow:0 18px 42px rgba(18,55,98,.16);color:#fff}
.workspace-content .workspace-hero:after{content:"";position:absolute;right:7%;bottom:-70px;width:230px;height:230px;border:1px solid rgba(255,255,255,.18);border-radius:50%;box-shadow:0 0 0 28px rgba(255,255,255,.045),0 0 0 58px rgba(255,255,255,.035)}
.workspace-content .workspace-hero h1{position:relative;z-index:1;margin:13px 0 10px;color:#fff;font-size:clamp(30px,3.3vw,42px);letter-spacing:-1.2px}
.workspace-content .workspace-hero p,.workspace-content .workspace-hero-eyebrow{position:relative;z-index:1;color:rgba(255,255,255,.78)}
.workspace-content .workspace-hero-eyebrow{font-size:11px;letter-spacing:1.8px}
.workspace-content .workspace-hero-badges{position:relative;z-index:1}
.workspace-content .workspace-role-badge{background:rgba(255,255,255,.13);border-color:rgba(255,255,255,.28);color:#fff}
.workspace-content .workspace-status-badge{background:#e8fff3;border-color:#c3f1d8;color:#087443}
.buyer-overview-grid{grid-template-columns:repeat(4,minmax(0,1fr));gap:18px;margin-top:24px}
.buyer-card{position:relative;min-width:0;padding:24px;border:1px solid #e4eaf2;border-radius:20px;background:linear-gradient(155deg,#fff 0%,#f9fbfe 100%);box-shadow:0 8px 26px rgba(22,48,80,.055);transition:transform .18s ease,box-shadow .18s ease}
.buyer-card:hover{transform:translateY(-3px);box-shadow:0 14px 32px rgba(22,48,80,.10)}
.buyer-card h2{color:#5d718a;font-size:12px;font-weight:800;letter-spacing:.65px;text-transform:uppercase;margin:0 0 15px}
.buyer-card strong{display:block;color:#16385f;font-size:clamp(21px,2vw,27px);line-height:1.25;overflow-wrap:anywhere;letter-spacing:-.5px}
.buyer-card p{margin:12px 0 0;color:#718198;font-size:13px;line-height:1.55;overflow-wrap:anywhere}
.buyer-card:nth-child(2),.buyer-card:nth-child(3){background:linear-gradient(145deg,#fff,#f0f7ff)}
.buyer-card:nth-child(2) strong,.buyer-card:nth-child(3) strong{font-size:38px;color:#175cd3}
.buyer-card.buyer-actions{grid-column:span 2;background:#fff}
.buyer-actions h2{margin-bottom:16px}
.buyer-action{display:flex;align-items:center;gap:12px;padding:13px 15px;border:1px solid #e7edf5;border-radius:12px;background:#fbfdff;color:#244b78;font-size:14px;transition:all .16s ease}
.buyer-action:hover{border-color:#b9d4f4;background:#eef6ff;transform:translateX(2px)}
.buyer-history-heading{margin:4px 0 22px}
.buyer-history-heading h1{margin:0 0 8px}
.buyer-history-heading p{margin:0;color:#718198}
.buyer-history-grid{gap:20px}
.buyer-history-grid .buyer-card{padding:25px;min-height:180px}
.buyer-history-grid .buyer-card h2{font-size:16px;letter-spacing:0;text-transform:none;color:#183a60}
.buyer-history-table th{color:#718198;font-size:11px;text-transform:uppercase;letter-spacing:.55px;background:#f7f9fc}
.buyer-history-table td{color:#344a63}
.workspace-content .workspace-view>.manufacturer-section,.workspace-content .workspace-view>.account-section{border:1px solid #e4eaf2;border-radius:20px;box-shadow:0 8px 26px rgba(22,48,80,.055);padding:28px;background:#fff}
@media(max-width:1050px){.buyer-overview-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:600px){.workspace-content .workspace-hero{padding:26px 22px;border-radius:19px}.buyer-overview-grid,.buyer-history-grid{grid-template-columns:1fr}.buyer-card.buyer-actions{grid-column:auto}.buyer-card{padding:20px}}
</style>
<section class="workspace-view is-active" id="overview">
<div class="dashboard-hero">
 <div class="hero-copy">
  <span class="hero-eyebrow"><span class="hero-dot"></span> <?= $lang==='ru'?'TMDEALER · ПОДЛИННОСТЬ ТОВАРОВ':($lang==='tk'?'TMDEALER · HARYTLARYŇ HAKYKYLYGY':'TMDEALER · PRODUCT AUTHENTICITY') ?></span>
  <h1><?= $lang==='ru'?'Добро пожаловать':($lang==='tk'?'Hoş geldiňiz':'Welcome') ?>, <?=account_h($user['full_name'])?>!</h1>
  <p><?= $lang==='ru'?'Ваш личный кабинет покупателя':($lang==='tk'?'Siziň alyjy şahsy otagyňyz':'Your personal buyer workspace') ?></p>
  <div class="hero-foot"><span class="hero-role"><?= $lang==='ru'?'Покупатель':($lang==='tk'?'Alyjy':'Buyer') ?></span><span class="hero-status"><i></i> <?=account_h($status)?></span><span class="hero-caption"><?= $lang==='ru'?'Проверяйте подлинность и сохраняйте историю покупок':($lang==='tk'?'Hakykylygy barlaň we satyn alyş taryhyny saklaň':'Verify products and keep track of your purchases') ?></span></div>
 </div>
 <div class="dashboard-scene" aria-hidden="true">
  <svg class="dashboard-illustration" viewBox="0 0 760 300" role="presentation" xmlns="http://www.w3.org/2000/svg">
   <defs>
    <linearGradient id="buyerSceneBg" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#d8efff"/><stop offset="1" stop-color="#e7fff1"/></linearGradient>
    <linearGradient id="buyerPhone" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#122f58"/><stop offset="1" stop-color="#0875d8"/></linearGradient>
    <filter id="buyerShadow" x="-30%" y="-30%" width="160%" height="170%"><feDropShadow dx="0" dy="12" stdDeviation="12" flood-color="#174b78" flood-opacity=".2"/></filter>
   </defs>
   <rect width="760" height="300" rx="20" fill="url(#buyerSceneBg)"/>
   <circle cx="640" cy="36" r="118" fill="#fff" opacity=".34"/>
   <path d="M0 245 Q180 190 350 245 T760 220 V300 H0Z" fill="#c6e8f4" opacity=".48"/>
   <g filter="url(#buyerShadow)" transform="translate(95 54)">
    <path d="M0 42 152 0l118 34-150 47Z" fill="#fff"/>
    <path d="M0 42v132l120 43V81Z" fill="#f7fbff"/>
    <path d="m120 81 150-47v131l-150 54Z" fill="#d8e9f8"/>
    <rect x="34" y="78" width="68" height="68" rx="5" fill="#fff" stroke="#d7e5f2"/>
    <g fill="#173c67">
     <path d="M42 86h22v22H42zM72 86h22v22H72zM42 116h22v22H42z"/>
     <path d="M48 92h10v10H48zM78 92h10v10H78zM48 122h10v10H48z" fill="#fff"/>
     <path d="M68 116h7v7h-7zM82 116h12v7H82zM68 130h8v8h-8zM84 128h10v10H84z"/>
    </g>
    <circle cx="104" cy="154" r="17" fill="#20bf63"/><path d="m96 154 6 6 11-13" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
   </g>
   <g filter="url(#buyerShadow)" transform="translate(390 16) rotate(8 120 135)">
    <rect x="0" y="0" width="228" height="270" rx="30" fill="#122d50"/>
    <rect x="10" y="12" width="208" height="246" rx="23" fill="url(#buyerPhone)"/>
    <rect x="73" y="5" width="82" height="8" rx="4" fill="#061a31"/>
    <text x="114" y="47" fill="#fff" font-size="17" font-weight="700" text-anchor="middle">TMDealer</text>
    <rect x="36" y="72" width="156" height="137" rx="17" fill="#fff"/>
    <g fill="#153d67" transform="translate(67 94)">
     <path d="M0 0h38v38H0zM58 0h38v38H58zM0 58h38v38H0z"/>
     <path d="M8 8h22v22H8zM66 8h22v22H66zM8 66h22v22H8z" fill="#fff"/>
     <path d="M47 0h8v8h-8zM43 14h12v8H43zM47 29h8v9h-8zM42 49h10v10H42zM60 48h8v8h-8zM78 47h18v9H78zM47 69h9v9h-9zM66 67h9v9h-9zM82 67h14v9H82zM48 86h16v10H48zM75 84h9v12h-9z"/>
    </g>
    <circle cx="114" cy="220" r="19" fill="#20bf63"/><path d="m105 220 7 7 13-16" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
   </g>
   <g fill="#fff" opacity=".82"><circle cx="690" cy="220" r="7"/><circle cx="665" cy="246" r="4"/><circle cx="335" cy="44" r="5"/></g>
  </svg>
 </div>
</div>
<div class="stats-heading"><span><?= $lang==='ru'?'ВАШ КАБИНЕТ':($lang==='tk'?'SIZIŇ PANELIŇIZ':'YOUR WORKSPACE') ?></span><h2><?= $lang==='ru'?'Обзор аккаунта':($lang==='tk'?'Hasaba syn':'Account overview') ?></h2></div>
<?php if (($user['role'] ?? '') === 'user'): ?>
<div class="cards buyer-stats">
 <div class="card"><?= $lang==='ru'?'Подтверждённые покупки':($lang==='tk'?'Tassyklanan satyn alyşlar':'Confirmed purchases') ?><strong><?= (int)$buyerPurchaseCount ?></strong></div>
 <div class="card"><?= $lang==='ru'?'Проверки товаров':($lang==='tk'?'Haryt barlaglary':'Product checks') ?><strong><?= (int)$buyerScanCount ?></strong></div>
 <div class="card"><?=account_h($t['account_type'])?><strong><?=account_h($role)?></strong></div>
 <div class="card"><?=account_h($t['status'])?><strong><?=account_h($status)?></strong></div>
</div>
<div class="overview-lower">
 <section class="overview-panel">
  <h2><span class="panel-mark">◇</span><?= $lang==='ru'?'Последние покупки':($lang==='tk'?'Soňky satyn alyşlar':'Recent purchases') ?></h2>
  <?php if(!$buyerPurchases): ?><p class="empty-note"><?= $lang==='ru'?'Подтверждённых покупок пока нет.':($lang==='tk'?'Entäk tassyklanan satyn alyş ýok.':'No confirmed purchases yet.') ?></p><?php else: ?><div class="recent-list"><?php foreach(array_slice($buyerPurchases,0,4) as $purchase): ?><div class="recent-item"><div><span class="recent-name"><?=account_h($purchase['product_name'])?></span><small class="recent-meta"><?=account_h($purchase['manufacturer_name']??'—')?> · <?=account_h($purchase['purchased_at'])?></small></div><span class="recent-status"><?= $lang==='ru'?'Куплено':($lang==='tk'?'Satyn alyndy':'Purchased') ?></span></div><?php endforeach;?></div><?php endif; ?>
  <a class="panel-link" href="#activity-history" data-workspace-view><?= $lang==='ru'?'Вся история покупок и проверок':($lang==='tk'?'Ähli satyn alyş we barlag taryhy':'View purchase & verification history') ?> →</a>
 </section>
 <section class="overview-panel">
  <h2><span class="panel-mark">↗</span><?= $lang==='ru'?'Быстрые действия':($lang==='tk'?'Çalt hereketler':'Quick actions') ?></h2>
  <div class="quick-grid">
   <a class="quick-action" href="/verify"><span>⌕</span><?= $lang==='ru'?'Проверить товар':($lang==='tk'?'Harydy barlamak':'Verify a product') ?></a>
   <a class="quick-action" href="#activity-history" data-workspace-view><span>◷</span><?= $lang==='ru'?'История':($lang==='tk'?'Taryh':'History') ?></a>
   <a class="quick-action" href="#business-profiles" data-workspace-view><span>▧</span><?=account_h($t['profiles']??'Business Profiles')?></a>
   <a class="quick-action" href="#account-settings" data-workspace-view><span>⚙</span><?=account_h($t['settings'])?></a>
  </div>
 </section>
</div>
<?php else: ?>
<div class="cards buyer-stats"><div class="card"><?=account_h($t['full_name'])?><strong><?=account_h($user['full_name'])?></strong></div><div class="card"><?=account_h($t['account_type'])?><strong><?=account_h($role)?></strong></div><div class="card"><?=account_h($t['status'])?><strong><?=account_h($status)?></strong></div></div>
<div class="overview-lower"><section class="overview-panel"><h2><?= $lang==='ru'?'Данные аккаунта':($lang==='tk'?'Hasap maglumatlary':'Account details') ?></h2><p><?=account_h($t['email'])?>: <?=account_value($user['email'],$t['not_provided'])?></p><p><?=account_h($t['phone'])?>: <?=account_value($user['phone'],$t['not_provided'])?></p></section><section class="overview-panel"><h2><?= $lang==='ru'?'Быстрые действия':($lang==='tk'?'Çalt hereketler':'Quick actions') ?></h2><div class="quick-grid"><a class="quick-action" href="#account-settings" data-workspace-view><span>⚙</span><?=account_h($t['settings'])?></a><a class="quick-action" href="#business-profiles" data-workspace-view><span>▧</span><?=account_h($t['profiles']??'Business Profiles')?></a></div></section></div>
<?php endif; ?>
</section>
<?php if (($user['role'] ?? '') === 'user'): ?><section class="workspace-view" id="activity-history">
 <div class="buyer-history-heading"><h1><?= $lang==='ru'?'История покупок и проверок':($lang==='tk'?'Satyn alyşlaryň we barlaglaryň taryhy':'Purchase & verification history') ?></h1><p><?= $lang==='ru'?'Ваши подтверждённые покупки и результаты сканирования.':($lang==='tk'?'Tassyklanan satyn alyşlaryňyz we skanirleme netijeleri.':'Your confirmed purchases and product scan results.') ?></p></div>
 <div class="buyer-history-grid">
  <section class="buyer-card"><h2><?= $lang==='ru'?'Подтверждённые покупки':($lang==='tk'?'Tassyklanan satyn alyşlar':'Confirmed purchases') ?></h2>
  <?php if (!$buyerPurchases): ?><p><?= $lang==='ru'?'Подтверждённых покупок пока нет.':($lang==='tk'?'Entäk tassyklanan satyn alyş ýok.':'No confirmed purchases yet.') ?></p><?php else: ?><div class="buyer-history-table"><table><thead><tr><th><?= $lang==='ru'?'Товар':($lang==='tk'?'Haryt':'Product') ?></th><th><?= $lang==='ru'?'Производитель':($lang==='tk'?'Öndüriji':'Manufacturer') ?></th><th><?= $lang==='ru'?'Дата':($lang==='tk'?'Sene':'Date') ?></th></tr></thead><tbody><?php foreach($buyerPurchases as $item): ?><tr><td><?=account_h($item['product_name'])?><?php if(!empty($item['model'])): ?><small><?=account_h($item['model'])?></small><?php endif;?></td><td><?=account_h($item['manufacturer_name']??'—')?></td><td><?=account_h($item['purchased_at'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif; ?>
  </section>
  <section class="buyer-card"><h2><?= $lang==='ru'?'История проверок':($lang==='tk'?'Barlaglaryň taryhy':'Verification history') ?></h2>
  <?php if (!$buyerScans): ?><p><?= $lang==='ru'?'Проверок пока нет.':($lang==='tk'?'Entäk barlag ýok.':'No product checks yet.') ?></p><?php else: ?><div class="buyer-history-table"><table><thead><tr><th><?= $lang==='ru'?'Товар / код':($lang==='tk'?'Haryt / kod':'Product / code') ?></th><th><?= $lang==='ru'?'Результат':($lang==='tk'?'Netije':'Result') ?></th><th><?= $lang==='ru'?'Дата':($lang==='tk'?'Sene':'Date') ?></th></tr></thead><tbody><?php foreach($buyerScans as $item): ?><tr><td><?=account_h($item['product_name']?:$item['code_value'])?></td><td><?=account_h($item['result'])?></td><td><?=account_h($item['scanned_at'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif; ?>
  </section>
 </div>
</section><?php endif; ?>

<section class="workspace-view" id="account-settings">    <section class="manufacturer-section" id="account-settings">
        <h2><?= account_h($t['settings']) ?></h2>
        <form class="application-form" method="POST" action="/account">
            <input type="hidden" name="csrf_token" value="<?=account_h(tm_csrf_token())?>">
            <input type="hidden" name="action" value="update_profile">
            <label><?=account_h($t['full_name'])?></label><input name="full_name" maxlength="150" required value="<?=account_h($user['full_name'])?>">
            <label><?=account_h($t['phone'])?></label><input name="phone" type="tel" maxlength="40" value="<?=account_h($user['phone'])?>">
            <button class="button" type="submit"><?=account_h($t['save_profile'])?></button>
        </form>
        <form class="application-form" method="POST" action="/account">
            <input type="hidden" name="csrf_token" value="<?=account_h(tm_csrf_token())?>"><input type="hidden" name="action" value="change_password">
            <h3><?=account_h($t['change_password'])?></h3>
            <label><?=account_h($t['current_password'])?></label><input type="password" name="current_password" autocomplete="current-password" required>
            <label><?=account_h($t['new_password'])?></label><input type="password" name="new_password" minlength="12" autocomplete="new-password" required>
            <label><?=account_h($t['confirm_password'])?></label><input type="password" name="confirm_password" minlength="12" autocomplete="new-password" required>
            <button class="button" type="submit"><?=account_h($t['change_password'])?></button>
        </form>
        <form class="application-form" method="POST" action="/account">
            <input type="hidden" name="csrf_token" value="<?=account_h(tm_csrf_token())?>"><input type="hidden" name="action" value="request_email_change">
            <h3><?=account_h($t['email'])?></h3><label><?=account_h($t['new_email'])?></label><input type="email" name="new_email" required autocomplete="email">
            <button class="button" type="submit"><?=account_h($t['request_email'])?></button>
        </form>
        <form class="application-form" method="POST" action="/account">
            <input type="hidden" name="csrf_token" value="<?=account_h(tm_csrf_token())?>"><input type="hidden" name="action" value="confirm_email_change">
            <label><?=account_h($t['email_code'])?></label><input name="email_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required>
            <button class="button" type="submit"><?=account_h($t['confirm_email'])?></button>
        </form>
    </section>

</section>
<section class="workspace-view" id="business-profiles">    <section class="account-section" id="business-profiles" style="margin-top:24px">
      <h2>Бизнес-профили</h2>
      <?php if ($businessNotice !== ''): ?><div class="notice success"><?=account_h($businessNotice)?></div><?php endif; ?>
      <?php if ($businessError !== ''): ?><div class="notice error"><?=account_h($businessError)?></div><?php endif; ?>
      <?php
        $bpq=$businessPdo->prepare("SELECT bp.*,m.company_name AS brand_name FROM business_profiles bp LEFT JOIN manufacturers m ON m.id=bp.manufacturer_id WHERE bp.user_id=:uid ORDER BY bp.is_default DESC,bp.id DESC");
        $bpq->execute(['uid'=>(int)$user['id']]); $myBusinessProfiles=$bpq->fetchAll(PDO::FETCH_ASSOC);
        $brands=$businessPdo->query("SELECT id,company_name FROM manufacturers WHERE status='approved' ORDER BY company_name")->fetchAll(PDO::FETCH_ASSOC);
        $activeBusinessId=(int)($_SESSION['active_business_profile_id']??0);
      ?>
      <?php if ($myBusinessProfiles): ?>
      <form method="post" action="/account" class="application-form">
        <input type="hidden" name="csrf_token" value="<?=account_h(tm_csrf_token())?>"><input type="hidden" name="action" value="select_business_profile">
        <label>Активный профиль</label><select name="profile_id" required>
        <?php foreach($myBusinessProfiles as $bp): if($bp['status']!=='approved') continue; ?>
          <option value="<?=(int)$bp['id']?>" <?=($activeBusinessId===(int)$bp['id']?'selected':'')?>><?=account_h(strtoupper(str_replace('_',' ',$bp['profile_type'])).' — '.$bp['company_name'].($bp['brand_name']?' / '.$bp['brand_name']:''))?></option>
        <?php endforeach; ?></select><button class="button" type="submit">Переключить профиль</button>
      </form>
      <div class="application-details"><?php foreach($myBusinessProfiles as $bp): ?><div class="item"><strong><?=account_h(ucfirst(str_replace('_',' ',$bp['profile_type'])))?> — <?=account_h($bp['company_name'])?></strong><span class="value">Статус: <?=account_h($bp['status'])?><?=!empty($bp['brand_name'])?' · Бренд: '.account_h($bp['brand_name']):''?><?=!empty($bp['rejection_reason'])?' · Причина: '.account_h($bp['rejection_reason']):''?></span></div><?php endforeach; ?></div>
      <?php endif; ?>
      <details class="application-toggle"><summary class="button">Подать заявку на новый профиль</summary>
        <form method="post" action="/account" class="application-form">
          <input type="hidden" name="csrf_token" value="<?=account_h(tm_csrf_token())?>"><input type="hidden" name="action" value="apply_business_profile">
          <label>Тип профиля</label><select name="profile_type" id="business-profile-type" required><option value="manufacturer">Manufacturer — владелец бренда</option><option value="dealer">Dealer — дилер бренда</option><option value="retail_seller">Retail Seller — розничный продавец</option></select>
          <label>Компания / магазин</label><input name="company_name" maxlength="200" required>
          <div id="dealer-brand-field" hidden>
            <label>Бренд</label><select name="brand_mode" id="dealer-brand-mode"><option value="existing">Выбрать существующий бренд</option><option value="new">Подать заявку на новый бренд</option></select>
            <div id="existing-brand-fields"><label>Существующий бренд</label><select name="manufacturer_id"><option value="">Выберите бренд</option><?php foreach($brands as $brand): ?><option value="<?=(int)$brand['id']?>"><?=account_h($brand['company_name'])?></option><?php endforeach; ?></select></div>
            <div id="new-brand-fields" hidden><label>Название нового бренда</label><input name="new_brand_name" maxlength="200"><label>Регистрационный номер бренда</label><input name="new_brand_registration_number" maxlength="100"><label>Налоговый номер бренда</label><input name="new_brand_tax_number" maxlength="50"><label>Страна бренда</label><input name="new_brand_country" value="Turkmenistan" maxlength="100"><label>Адрес бренда</label><input name="new_brand_address" maxlength="255"><label>Контактное лицо бренда</label><input name="new_brand_contact_person" maxlength="150"><label>Email бренда</label><input type="email" name="new_brand_email"><label>Телефон бренда</label><input name="new_brand_phone" maxlength="30"></div>
          </div>
          <div id="manufacturer-fields"><label>Регистрационный номер</label><input name="registration_number" maxlength="100"><label>Налоговый номер</label><input name="tax_number" maxlength="50"></div>
          <label>Страна компании</label><input name="country" value="Turkmenistan" maxlength="100"><label>Адрес компании</label><input name="address" maxlength="255"><label>Контактное лицо</label><input name="contact_person" value="<?=account_h($user['full_name'])?>" maxlength="150"><label>Email компании</label><input type="email" name="company_email" value="<?=account_h($user['email'])?>"><label>Телефон компании</label><input name="company_phone" value="<?=account_h($user['phone'])?>" maxlength="30">
          <button class="button" type="submit">Отправить заявку</button>
        </form>
      </details>
    </section>
</section>
    <script>
    (function(){const type=document.getElementById('business-profile-type'),brand=document.getElementById('dealer-brand-field'),mf=document.getElementById('manufacturer-fields'),mode=document.getElementById('dealer-brand-mode'),existing=document.getElementById('existing-brand-fields'),fresh=document.getElementById('new-brand-fields');if(!type)return;function sync(){const dealer=type.value==='dealer',isNew=dealer&&mode.value==='new';brand.hidden=!dealer;mf.hidden=type.value!=='manufacturer';const existingSelect=existing.querySelector('[name=manufacturer_id]');existing.hidden=!dealer||isNew;fresh.hidden=!isNew;existingSelect.required=dealer&&!isNew;fresh.querySelector('[name=new_brand_name]').required=isNew;fresh.querySelector('[name=new_brand_registration_number]').required=isNew;mf.querySelector('[name=registration_number]').required=type.value==='manufacturer';}type.addEventListener('change',sync);mode.addEventListener('change',sync);sync();})();
    </script>

<script>(function(){const views=[...document.querySelectorAll('.workspace-view')],links=[...document.querySelectorAll('.workspace-nav a')];function show(id){const target=views.find(v=>v.id===id)||views[0];views.forEach(v=>v.classList.toggle('is-active',v===target));links.forEach(a=>a.classList.toggle('active',a.getAttribute('href')==='/account#'+target.id));}document.addEventListener('click',e=>{const a=e.target.closest('a[href^="#"]');if(a&&document.querySelector(a.getAttribute('href'))){e.preventDefault();show(a.hash.slice(1));history.replaceState(null,'',a.hash);}});window.addEventListener('hashchange',()=>show(location.hash.slice(1)));show(location.hash.slice(1)||'overview');})();</script>
<?php require __DIR__ . '/includes/workspace-shell-end.php'; ?>
</html>
