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


// Business profile applications and per-session profile selection.
$businessNotice = '';
$businessError = '';
$businessPdo = tm_db();
if (($user['role'] ?? '') !== 'user' && $_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string)($_POST['action'] ?? ''), ['apply_business_profile','select_business_profile'], true)) {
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
                $companyTax = trim((string)($_POST['tax_number'] ?? ''));
                $companyCountry = trim((string)($_POST['country'] ?? 'Turkmenistan')) ?: 'Turkmenistan';
                $companyAddress = trim((string)($_POST['address'] ?? ''));
                $companyContact = trim((string)($_POST['contact_person'] ?? $user['full_name']));
                $companyEmail = trim((string)($_POST['company_email'] ?? $user['email']));
                $companyPhone = trim((string)($_POST['company_phone'] ?? $user['phone']));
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

                // A dealer has one company identity and may represent multiple brands.
                // Reuse the earliest approved dealer profile as the canonical company record.
                $canonicalDealer = null;
                if ($type === 'dealer') {
                    $canonicalStmt = $businessPdo->prepare(
                        "SELECT company_name,registration_number,tax_number,country,address,contact_person,email,phone
                         FROM business_profiles
                         WHERE user_id=:uid AND profile_type='dealer' AND status='approved'
                         ORDER BY id ASC LIMIT 1 FOR UPDATE"
                    );
                    $canonicalStmt->execute(['uid'=>(int)$user['id']]);
                    $canonicalDealer = $canonicalStmt->fetch(PDO::FETCH_ASSOC) ?: null;

                    if ($canonicalDealer) {
                        $company = (string)$canonicalDealer['company_name'];
                        $companyTax = (string)($canonicalDealer['tax_number'] ?? '');
                        $companyCountry = (string)($canonicalDealer['country'] ?? 'Turkmenistan');
                        $companyAddress = (string)($canonicalDealer['address'] ?? '');
                        $companyContact = (string)($canonicalDealer['contact_person'] ?? $user['full_name']);
                        $companyEmail = (string)($canonicalDealer['email'] ?? $user['email']);
                        $companyPhone = (string)($canonicalDealer['phone'] ?? '');
                    } else {
                        $pendingStmt = $businessPdo->prepare(
                            "SELECT id FROM business_profiles
                             WHERE user_id=:uid AND profile_type='dealer' AND status='pending'
                             LIMIT 1 FOR UPDATE"
                        );
                        $pendingStmt->execute(['uid'=>(int)$user['id']]);
                        if ($pendingStmt->fetchColumn()) {
                            throw new RuntimeException('У вас уже есть заявка Dealer на рассмотрении. Дождитесь решения администратора.');
                        }
                    }
                }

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
                if ($type === 'dealer' && $brandMode === 'existing') {
                    $duplicate = $businessPdo->prepare(
                        "SELECT id FROM business_profiles
                         WHERE user_id=:uid AND profile_type='dealer' AND manufacturer_id=:brand
                           AND status IN ('pending','approved','suspended') LIMIT 1"
                    );
                    $duplicate->execute(['uid'=>(int)$user['id'],'brand'=>$brandId]);
                    if ($duplicate->fetchColumn()) throw new RuntimeException('Этот бренд уже добавлен в профиль дилера или ожидает рассмотрения.');
                } elseif ($type === 'dealer' && $brandMode === 'new') {
                    $duplicate = $businessPdo->prepare(
                        "SELECT id FROM business_applications
                         WHERE applicant_user_id=:uid AND application_type='dealer' AND status='pending'
                           AND JSON_UNQUOTE(JSON_EXTRACT(submitted_data,'$.brand_registration_number'))=:reg
                         LIMIT 1"
                    );
                    $duplicate->execute(['uid'=>(int)$user['id'],'reg'=>$brandReg]);
                    if ($duplicate->fetchColumn()) throw new RuntimeException('Заявка на бренд с таким регистрационным номером уже ожидает рассмотрения.');
                } elseif ($type !== 'dealer') {
                    $duplicate = $businessPdo->prepare("SELECT id FROM business_profiles WHERE user_id=:uid AND profile_type=:type AND brand_key=:brand AND status IN ('pending','approved','suspended') LIMIT 1");
                    $duplicate->execute(['uid'=>(int)$user['id'],'type'=>$type,'brand'=>$brandId]);
                    if ($duplicate->fetchColumn()) throw new RuntimeException('Такой профиль уже существует или ожидает рассмотрения.');
                }

                $profileReg = $type === 'manufacturer' ? $reg : '';
                $ins=$businessPdo->prepare("INSERT INTO business_profiles (user_id,profile_type,manufacturer_id,company_name,registration_number,tax_number,country,address,contact_person,email,phone,status) VALUES (:uid,:type,:brand,:company,:reg,:tax,:country,:address,:contact,:email,:phone,'pending')");
                $ins->execute(['uid'=>(int)$user['id'],'type'=>$type,'brand'=>$brandId ?: null,'company'=>$company,'reg'=>$profileReg ?: null,'tax'=>$companyTax ?: null,'country'=>$companyCountry,'address'=>$companyAddress ?: null,'contact'=>$companyContact ?: null,'email'=>$companyEmail ?: null,'phone'=>$companyPhone ?: null]);
                $pid=(int)$businessPdo->lastInsertId();
                $data=['company_name'=>$company,'registration_number'=>$profileReg,'tax_number'=>$companyTax,'country'=>$companyCountry,'address'=>$companyAddress,'contact_person'=>$companyContact,'email'=>$companyEmail,'phone'=>$companyPhone];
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
$workspaceActive = 'account';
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
    </style>
</head>

<?php
$workspaceTitle = ($user['role'] ?? '') === 'user' ? 'Account Settings' : 'TMDealer';
$workspaceActive = ($user['role'] ?? '') === 'user' ? 'account' : 'account';
$workspaceUser = $user;
$workspaceIsBuyer = (($user['role'] ?? '') === 'user');
$workspaceHasBusinessProfiles = !$workspaceIsBuyer;
$workspaceHasRetailSeller = !$workspaceIsBuyer;
require __DIR__ . '/includes/workspace-shell.php';
?>
<div class="container">

    <h1><?= account_h($t['title']) ?></h1>
    <p class="subtitle"><?= account_h($t['subtitle']) ?></p>

    <div class="profile">
        <div class="item">
            <strong><?= account_h($t['full_name']) ?></strong>
            <span class="value"><?= account_value($user['full_name'], $t['not_provided']) ?></span>
        </div>

        <div class="item">
            <strong><?= account_h($t['username']) ?></strong>
            <span class="value"><?= account_value($user['username'], $t['not_provided']) ?></span>
        </div>

        <div class="item">
            <strong><?= account_h($t['email']) ?></strong>
            <span class="value"><?= account_value($user['email'], $t['not_provided']) ?></span>
        </div>

        <div class="item">
            <strong><?= account_h($t['phone']) ?></strong>
            <span class="value"><?= account_value($user['phone'], $t['not_provided']) ?></span>
        </div>

        <div class="item">
            <strong><?= account_h($t['account_type']) ?></strong>
            <span class="value"><?= account_h($role) ?></span>
        </div>

        <div class="item">
            <strong><?= account_h($t['status']) ?></strong>
            <span class="value"><?= account_h($status) ?></span>
        </div>
    </div>

    <?php if (!empty($accountMessage)): ?>
        <div class="application-message <?= $accountMessageType === 'success' ? 'application-success' : 'application-error' ?>"><?= account_h($t[$accountMessage] ?? $t['settings_failed']) ?></div>
    <?php endif; ?>

    <section class="manufacturer-section" id="account-settings">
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

    <?php if (($user['role'] ?? '') !== 'user'): ?>
<section class="account-section" id="business-profiles" style="margin-top:24px">
      <h2>Бизнес-профили</h2>
      <?php if ($businessNotice !== ''): ?><div class="notice success"><?=account_h($businessNotice)?></div><?php endif; ?>
      <?php if ($businessError !== ''): ?><div class="notice error"><?=account_h($businessError)?></div><?php endif; ?>
      <?php
        $bpq=$businessPdo->prepare("SELECT bp.*,CASE WHEN bp.profile_type='dealer' THEN COALESCE(cbp.company_name,bp.company_name) ELSE bp.company_name END AS display_company_name,m.company_name AS brand_name FROM business_profiles bp LEFT JOIN (SELECT user_id,MIN(id) AS id FROM business_profiles WHERE profile_type='dealer' AND status='approved' GROUP BY user_id) dc ON dc.user_id=bp.user_id LEFT JOIN business_profiles cbp ON cbp.id=dc.id LEFT JOIN manufacturers m ON m.id=bp.manufacturer_id WHERE bp.user_id=:uid ORDER BY bp.is_default DESC,bp.id DESC");
        $bpq->execute(['uid'=>(int)$user['id']]); $myBusinessProfiles=$bpq->fetchAll(PDO::FETCH_ASSOC);
        $existingDealerProfile = null;
        foreach ($myBusinessProfiles as $businessProfile) {
            if (
                $businessProfile['profile_type'] === 'dealer' &&
                $businessProfile['status'] === 'approved' &&
                ($existingDealerProfile === null || (int)$businessProfile['id'] < (int)$existingDealerProfile['id'])
            ) {
                $existingDealerProfile = $businessProfile;
            }
        }
        $brands=$businessPdo->query("SELECT id,company_name FROM manufacturers WHERE status='approved' ORDER BY company_name")->fetchAll(PDO::FETCH_ASSOC);
        $activeBusinessId=(int)($_SESSION['active_business_profile_id']??0);
      ?>
      <?php if ($myBusinessProfiles): ?>
      <form method="post" action="/account" class="application-form">
        <input type="hidden" name="csrf_token" value="<?=account_h(tm_csrf_token())?>"><input type="hidden" name="action" value="select_business_profile">
        <label>Активный профиль</label><select name="profile_id" required>
        <?php foreach($myBusinessProfiles as $bp): if($bp['status']!=='approved') continue; ?>
          <option value="<?=(int)$bp['id']?>" <?=($activeBusinessId===(int)$bp['id']?'selected':'')?>><?=account_h(strtoupper(str_replace('_',' ',$bp['profile_type'])).' — '.$bp['display_company_name'].($bp['brand_name']?' / '.$bp['brand_name']:''))?></option>
        <?php endforeach; ?></select><button class="button" type="submit">Переключить профиль</button>
      </form>
      <div class="application-details"><?php foreach($myBusinessProfiles as $bp): ?><div class="item"><strong><?=account_h(ucfirst(str_replace('_',' ',$bp['profile_type'])))?> — <?=account_h($bp['display_company_name'])?></strong><span class="value">Статус: <?=account_h($bp['status'])?><?=!empty($bp['brand_name'])?' · Бренд: '.account_h($bp['brand_name']):''?><?=!empty($bp['rejection_reason'])?' · Причина: '.account_h($bp['rejection_reason']):''?></span></div><?php endforeach; ?></div>
      <?php endif; ?>
      <details class="application-toggle"><summary class="button">Подать заявку на новый профиль</summary>
        <form method="post" action="/account" class="application-form" data-existing-dealer="<?=$existingDealerProfile ? '1' : '0'?>">
          <input type="hidden" name="csrf_token" value="<?=account_h(tm_csrf_token())?>"><input type="hidden" name="action" value="apply_business_profile">
          <label>Тип профиля</label><select name="profile_type" id="business-profile-type" required><option value="manufacturer">Manufacturer — владелец бренда</option><option value="dealer">Dealer — дилер бренда</option><option value="retail_seller">Retail Seller — розничный продавец</option></select>
          <label>Компания / магазин</label><input name="company_name" data-company-field maxlength="200" value="<?=account_h($existingDealerProfile['company_name'] ?? '')?>" required>
          <div id="dealer-brand-field" hidden>
            <label>Бренд</label><select name="brand_mode" id="dealer-brand-mode"><option value="existing">Выбрать существующий бренд</option><option value="new">Подать заявку на новый бренд</option></select>
            <div id="existing-brand-fields"><label>Существующий бренд</label><select name="manufacturer_id"><option value="">Выберите бренд</option><?php foreach($brands as $brand): ?><option value="<?=(int)$brand['id']?>"><?=account_h($brand['company_name'])?></option><?php endforeach; ?></select></div>
            <div id="new-brand-fields" hidden><label>Название нового бренда</label><input name="new_brand_name" maxlength="200"><label>Регистрационный номер бренда</label><input name="new_brand_registration_number" maxlength="100"><label>Налоговый номер бренда</label><input name="new_brand_tax_number" maxlength="50"><label>Страна бренда</label><input name="new_brand_country" value="Turkmenistan" maxlength="100"><label>Адрес бренда</label><input name="new_brand_address" maxlength="255"><label>Контактное лицо бренда</label><input name="new_brand_contact_person" maxlength="150"><label>Email бренда</label><input type="email" name="new_brand_email"><label>Телефон бренда</label><input name="new_brand_phone" maxlength="30"></div>
          </div>
          <div id="manufacturer-fields"><label>Регистрационный номер</label><input name="registration_number" maxlength="100"><label>Налоговый номер</label><input name="tax_number" maxlength="50"></div>
          <label>Страна компании</label><input name="country" data-company-field value="<?=account_h($existingDealerProfile['country'] ?? 'Turkmenistan')?>" maxlength="100"><label>Адрес компании</label><input name="address" data-company-field value="<?=account_h($existingDealerProfile['address'] ?? '')?>" maxlength="255"><label>Контактное лицо</label><input name="contact_person" data-company-field value="<?=account_h($existingDealerProfile['contact_person'] ?? $user['full_name'])?>" maxlength="150"><label>Email компании</label><input type="email" name="company_email" data-company-field value="<?=account_h($existingDealerProfile['email'] ?? $user['email'])?>"><label>Телефон компании</label><input name="company_phone" data-company-field value="<?=account_h($existingDealerProfile['phone'] ?? $user['phone'])?>" maxlength="30">
          <button class="button" type="submit">Отправить заявку</button>
        </form>
      </details>
    </section>
<?php endif; ?>
    <script>
    (function(){const type=document.getElementById('business-profile-type'),brand=document.getElementById('dealer-brand-field'),mf=document.getElementById('manufacturer-fields'),mode=document.getElementById('dealer-brand-mode'),existing=document.getElementById('existing-brand-fields'),fresh=document.getElementById('new-brand-fields');if(!type)return;const form=type.closest('form'),hasExistingDealer=form.dataset.existingDealer==='1',companyFields=form.querySelectorAll('[data-company-field]');function sync(){const dealer=type.value==='dealer',isNew=dealer&&mode.value==='new';brand.hidden=!dealer;mf.hidden=type.value!=='manufacturer';const existingSelect=existing.querySelector('[name=manufacturer_id]');existing.hidden=!dealer||isNew;fresh.hidden=!isNew;existingSelect.required=dealer&&!isNew;fresh.querySelector('[name=new_brand_name]').required=isNew;fresh.querySelector('[name=new_brand_registration_number]').required=isNew;mf.querySelector('[name=registration_number]').required=type.value==='manufacturer';companyFields.forEach(field=>{field.readOnly=dealer&&hasExistingDealer;});}type.addEventListener('change',sync);mode.addEventListener('change',sync);sync();})();
    </script>

</div>
<?php require __DIR__ . '/includes/workspace-shell-end.php'; ?>
</html>
