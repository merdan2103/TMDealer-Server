<?php
declare(strict_types=1);

require_once '/var/www/tmdealer/app/auth.php';
tm_start_session();
$user = tm_current_user();
if ($user === null) { header('Location: /login'); exit; }
$lang = $_SESSION['lang'] ?? 'en';
if (!in_array($lang, ['en','ru','tk'], true)) $lang = 'en';
if (isset($_GET['lang']) && in_array((string)$_GET['lang'], ['en','ru','tk'], true)) {
    $_SESSION['lang'] = (string)$_GET['lang']; header('Location: /dashboard'); exit;
}

// Ordinary buyers use their own workspace; business-role routing remains unchanged.
if (($user['role'] ?? '') === 'user') {
    require __DIR__ . '/buyer-dashboard.php';
    exit;
}

$pdo = tm_db();
$activeProfileId=(int)($_SESSION['active_business_profile_id']??0);
$profileStmt=$pdo->prepare("SELECT bp.id,bp.profile_type,bp.manufacturer_id,bp.company_name,m.status AS brand_status FROM business_profiles bp LEFT JOIN manufacturers m ON m.id=bp.manufacturer_id WHERE bp.id=:pid AND bp.user_id=:uid AND bp.status='approved' LIMIT 1");
$profileStmt->execute(['pid'=>$activeProfileId,'uid'=>(int)$user['id']]); $activeProfile=$profileStmt->fetch(PDO::FETCH_ASSOC);
if(!$activeProfile){$profileStmt=$pdo->prepare("SELECT bp.id,bp.profile_type,bp.manufacturer_id,bp.company_name,m.status AS brand_status FROM business_profiles bp LEFT JOIN manufacturers m ON m.id=bp.manufacturer_id WHERE bp.user_id=:uid AND bp.status='approved' AND bp.profile_type IN ('manufacturer','dealer') ORDER BY bp.is_default DESC,bp.id LIMIT 1");$profileStmt->execute(['uid'=>(int)$user['id']]);$activeProfile=$profileStmt->fetch(PDO::FETCH_ASSOC);if($activeProfile)$_SESSION['active_business_profile_id']=(int)$activeProfile['id'];}
if(!$activeProfile){$profileStmt=$pdo->prepare("SELECT bp.id,bp.profile_type,bp.manufacturer_id,bp.company_name,m.status AS brand_status FROM business_profiles bp LEFT JOIN manufacturers m ON m.id=bp.manufacturer_id WHERE bp.user_id=:uid AND bp.status='approved' AND bp.profile_type='retail_seller' ORDER BY bp.is_default DESC,bp.id LIMIT 1");$profileStmt->execute(['uid'=>(int)$user['id']]);$activeProfile=$profileStmt->fetch(PDO::FETCH_ASSOC);if($activeProfile)$_SESSION['active_business_profile_id']=(int)$activeProfile['id'];}
if($activeProfile && $activeProfile['profile_type']==='retail_seller'){header('Location: /retail-seller',true,303);exit;}
$hasManufacturerAccess = (bool)($activeProfile && in_array($activeProfile['profile_type'],['manufacturer','dealer'],true) && (int)$activeProfile['manufacturer_id']>0 && $activeProfile['brand_status']==='approved');
if (!$hasManufacturerAccess) {
    unset($_SESSION['active_business_profile_id']);
    header('Location: /account', true, 303);
    exit;
}
$businessProfileId = $hasManufacturerAccess ? (int)$activeProfile['id'] : 0;
$manufacturerId = $hasManufacturerAccess ? (int)$activeProfile['manufacturer_id'] : 0;
$company = ['company_name'=>$hasManufacturerAccess ? (string)$activeProfile['company_name'] : '', 'status'=>$hasManufacturerAccess ? 'approved' : 'none'];

// Manufacturers cannot access, generate, preview, or download QR codes.


$tr = [
'en'=>['workspace'=>'Workspace','dashboard'=>'Dashboard','business_profiles'=>'Business Profiles','role_dealer'=>'Dealer','role_manufacturer'=>'Manufacturer','role_account'=>'Buyer','title'=>'Manufacturer Dashboard','welcome'=>'Welcome','subtitle'=>'Manage your products and product codes','products'=>'My Products','add'=>'Add Product','codes'=>'QR Codes','stats'=>'Statistics','settings'=>'Account Settings','name'=>'Product name','model'=>'Model','category'=>'Category','description'=>'Description','origin'=>'Country of origin','barcode'=>'Barcode (optional)','batch_qty'=>'Initial production quantity','save'=>'Submit for review','pending'=>'Pending review','draft'=>'Draft','published'=>'Published','rejected'=>'Rejected','archived'=>'Archived','product'=>'Product','status'=>'Status','created'=>'Created','code'=>'Code','type'=>'Type','no_products'=>'No products yet.','no_codes'=>'No codes yet.','total'=>'Total products','checks'=>'Authenticity checks','company'=>'Company','logout'=>'Sign out','home'=>'Home','required'=>'Please complete the required fields.','saved'=>'Product submitted for review.','error'=>'Could not save the product. Please check the data and try again.','language'=>'Language','review_note'=>'New products are submitted as pending and must be approved by an administrator before publication.','edit'=>'Edit','update'=>'Save changes','updated'=>'Product details updated.','edit_title'=>'Edit product','images'=>'Product images','images_help'=>'JPG, PNG or WebP; maximum 2 MB each, up to 10 images.','primary'=>'Main photo','delete_image'=>'Delete'],
'ru'=>['workspace'=>'РАБОЧЕЕ ПРОСТРАНСТВО','dashboard'=>'Панель управления','business_profiles'=>'Бизнес-профили','role_dealer'=>'Дилер','role_manufacturer'=>'Производитель','role_account'=>'Покупатель','title'=>'Кабинет производителя','welcome'=>'Добро пожаловать','subtitle'=>'Управление товарами и кодами продукции','products'=>'Мои товары','add'=>'Добавить товар','codes'=>'QR-коды','stats'=>'Статистика','settings'=>'Настройки аккаунта','name'=>'Название товара','model'=>'Модель','category'=>'Категория','description'=>'Описание','origin'=>'Страна происхождения','barcode'=>'Штрихкод (необязательно)','batch_qty'=>'Количество единиц в первой партии','save'=>'Отправить на проверку','pending'=>'На проверке','draft'=>'Черновик','published'=>'Опубликован','rejected'=>'Отклонён','archived'=>'В архиве','product'=>'Товар','status'=>'Статус','created'=>'Создан','code'=>'Код','type'=>'Тип','no_products'=>'Товаров пока нет.','no_codes'=>'Кодов пока нет.','total'=>'Всего товаров','checks'=>'Проверки подлинности','company'=>'Компания','logout'=>'Выйти','home'=>'Главная','required'=>'Заполните обязательные поля.','saved'=>'Товар отправлен на проверку.','error'=>'Не удалось сохранить товар. Проверьте данные и попробуйте снова.','language'=>'Язык','review_note'=>'Новые товары отправляются на проверку и будут опубликованы только после одобрения администратора.','edit'=>'Изменить','update'=>'Сохранить изменения','updated'=>'Данные товара обновлены.','edit_title'=>'Редактирование товара','images'=>'Фотографии товара','images_help'=>'JPG, PNG или WebP; до 2 МБ каждая, максимум 10 фотографий.','primary'=>'Главное фото','delete_image'=>'Удалить'],
'tk'=>['workspace'=>'IŞ ÝERI','dashboard'=>'Dolandyryş paneli','business_profiles'=>'Iş profilleri','role_dealer'=>'Diler','role_manufacturer'=>'Öndüriji','role_account'=>'Alyjy','title'=>'Öndürijiniň paneli','welcome'=>'Hoş geldiňiz','subtitle'=>'Harytlary we kodlary dolandyrmak','products'=>'Meniň harytlarym','add'=>'Haryt goşmak','codes'=>'QR kodlar','stats'=>'Statistika','settings'=>'Hasap sazlamalary','name'=>'Harydyň ady','model'=>'Model','category'=>'Kategoriýa','description'=>'Beýany','origin'=>'Gelip çykan ýurdy','barcode'=>'Ştrih-kod (hökmany däl)','batch_qty'=>'Ilkinji partiýanyň mukdary','save'=>'Barlaga ibermek','pending'=>'Barlagda','draft'=>'Taslama','published'=>'Neşir edildi','rejected'=>'Ret edildi','archived'=>'Arhiwde','product'=>'Haryt','status'=>'Ýagdaýy','created'=>'Döredildi','code'=>'Kod','type'=>'Görnüşi','no_products'=>'Entäk haryt ýok.','no_codes'=>'Entäk kod ýok.','total'=>'Harytlaryň jemi','checks'=>'Hakykylyk barlaglary','company'=>'Kompaniýa','logout'=>'Çykmak','home'=>'Baş sahypa','required'=>'Hökman meýdanlary dolduryň.','saved'=>'Haryt barlaga iberildi.','error'=>'Harydy ýazga alyp bolmady. Maglumatlary barlaň.','language'=>'Dil','review_note'=>'Täze harytlar barlaga iberilýär we diňe administrator tassyklandan soň neşir edilýär.','edit'=>'Üýtgetmek','update'=>'Üýtgetmeleri saklamak','updated'=>'Haryt maglumatlary täzelendi.','edit_title'=>'Harydy üýtgetmek','images'=>'Harydyň suratlary','images_help'=>'JPG, PNG ýa-da WebP; her biri 2 MB çenli, iň köp 10 surat.','primary'=>'Esasy surat','delete_image'=>'Pozmak']
][$lang];
function md_h(mixed $v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

function md_image_uploads(): array {
    if (!isset($_FILES['product_images']) || !is_array($_FILES['product_images']['name'] ?? null)) return [];
    $f = $_FILES['product_images'];
    $out = [];
    foreach ($f['name'] as $i => $name) {
        $err = (int)($f['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) continue;
        if ($err !== UPLOAD_ERR_OK) throw new RuntimeException('Image upload error: '.$err);
        if ((int)($f['size'][$i] ?? 0) < 1 || (int)$f['size'][$i] > 2 * 1024 * 1024) throw new RuntimeException('Each image must be 2 MB or smaller.');
        $tmp = (string)($f['tmp_name'][$i] ?? '');
        if (!is_uploaded_file($tmp)) throw new RuntimeException('Invalid uploaded file.');
        $info = @getimagesize($tmp);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!$info || !in_array($mime, ['image/jpeg','image/png','image/webp'], true)) throw new RuntimeException('Only JPG, PNG and WebP images are allowed.');
        if ($info[0] < 1 || $info[1] < 1 || $info[0] > 8000 || $info[1] > 8000 || ($info[0] * $info[1]) > 12000000) throw new RuntimeException('Image dimensions are not supported.');
        $out[] = ['tmp'=>$tmp, 'mime'=>$mime, 'width'=>(int)$info[0], 'height'=>(int)$info[1], 'original'=>mb_substr(basename((string)$name), 0, 255)];
    }
    if (count($out) > 10) throw new RuntimeException('Maximum 10 images per upload.');
    return $out;
}
function md_store_product_image(array $image): string {
    $dir = '/var/www/tmdealer/public/uploads/products';
    if (!is_dir($dir) || !is_writable($dir)) throw new RuntimeException('Image upload directory is not writable.');
    $src = match ($image['mime']) {
        'image/jpeg' => @imagecreatefromjpeg($image['tmp']),
        'image/png' => @imagecreatefrompng($image['tmp']),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($image['tmp']) : false,
        default => false
    };
    if (!$src) throw new RuntimeException('Unable to process image.');
    $w = $image['width']; $h = $image['height'];
    $scale = min(1, 1600 / max($w, $h));
    $nw = max(1, (int)round($w * $scale)); $nh = max(1, (int)round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    if ($image['mime'] !== 'image/jpeg') {
        imagealphablending($dst, false); imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $nw, $nh, $transparent);
    }
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $ext = $image['mime'] === 'image/jpeg' ? 'jpg' : ($image['mime'] === 'image/png' ? 'png' : 'webp');
    $filename = bin2hex(random_bytes(20)).'.'.$ext;
    $full = $dir.'/'.$filename;
    $ok = match ($image['mime']) {
        'image/jpeg' => imagejpeg($dst, $full, 88),
        'image/png' => imagepng($dst, $full, 6),
        'image/webp' => function_exists('imagewebp') ? imagewebp($dst, $full, 88) : false,
        default => false
    };
    imagedestroy($src); imagedestroy($dst);
    if (!$ok) { if (is_file($full)) @unlink($full); throw new RuntimeException('Unable to save image.'); }
    @chmod($full, 0640);
    return 'uploads/products/'.$filename;
}
function md_remove_product_image_file(string $relative): void {
    if (!preg_match('~^uploads/products/[a-f0-9]{40}\.(?:jpg|png|webp)$~', $relative)) return;
    $full = '/var/www/tmdealer/public/'.$relative;
    if (is_file($full)) @unlink($full);
}
// Business profile applications and per-session profile selection.
$businessNotice = '';
$businessError = '';
$businessPdo = tm_db();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string)($_POST['action'] ?? ''), ['apply_business_profile','select_business_profile'], true)) {
    if (!tm_csrf_validate((string)($_POST['csrf_token'] ?? ''))) {
        $businessError = 'Недействительный CSRF-токен. Обновите страницу.';
    } else {
        try {
            if ($_POST['action'] === 'select_business_profile') {
                $profileId = filter_var($_POST['profile_id'] ?? null, FILTER_VALIDATE_INT);
                $st = $businessPdo->prepare("SELECT id FROM business_profiles WHERE id=:id AND user_id=:uid AND profile_type='dealer' AND status='approved' LIMIT 1");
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
                $profileReg = $type === 'manufacturer' ? $reg : '';
                $profileData = [
                    'uid'=>(int)$user['id'],
                    'type'=>$type,
                    'brand'=>$brandId ?: null,
                    'company'=>$company,
                    'reg'=>$profileReg ?: null,
                    'tax'=>trim((string)($_POST['tax_number']??'')) ?: null,
                    'country'=>trim((string)($_POST['country']??'Turkmenistan')) ?: 'Turkmenistan',
                    'address'=>trim((string)($_POST['address']??'')) ?: null,
                    'contact'=>trim((string)($_POST['contact_person']??$user['full_name'])) ?: null,
                    'email'=>trim((string)($_POST['company_email']??$user['email'])) ?: null,
                    'phone'=>trim((string)($_POST['company_phone']??$user['phone'])) ?: null
                ];
                $st=$businessPdo->prepare("SELECT id FROM business_profiles WHERE user_id=:uid AND profile_type=:type AND brand_key=COALESCE(:brand,0) AND status IN ('pending','approved','suspended') LIMIT 1 FOR UPDATE");
                $st->execute(['uid'=>(int)$user['id'],'type'=>$type,'brand'=>$brandId ?: null]);
                if ($st->fetchColumn()) throw new RuntimeException('Такой профиль уже существует или ожидает рассмотрения.');

                // Reuse a rejected profile so the generated unique key remains valid; keep prior applications as history.
                $st=$businessPdo->prepare("SELECT id FROM business_profiles WHERE user_id=:uid AND profile_type=:type AND brand_key=COALESCE(:brand,0) AND status='rejected' ORDER BY id DESC LIMIT 1 FOR UPDATE");
                $st->execute(['uid'=>(int)$user['id'],'type'=>$type,'brand'=>$brandId ?: null]);
                $rejectedProfileId=(int)($st->fetchColumn() ?: 0);
                if ($rejectedProfileId > 0) {
                    $upd=$businessPdo->prepare("UPDATE business_profiles SET manufacturer_id=:brand,company_name=:company,registration_number=:reg,tax_number=:tax,country=:country,address=:address,contact_person=:contact,email=:email,phone=:phone,status='pending',rejection_reason=NULL,reviewed_by=NULL,reviewed_at=NULL WHERE id=:pid AND user_id=:uid AND status='rejected'");
                    $updateData=$profileData;
                    unset($updateData['type']);
                    $upd->execute($updateData + ['pid'=>$rejectedProfileId]);
                    if ($upd->rowCount() !== 1) throw new RuntimeException('Не удалось повторно открыть отклонённый профиль.');
                    $pid=$rejectedProfileId;
                } else {
                    $ins=$businessPdo->prepare("INSERT INTO business_profiles (user_id,profile_type,manufacturer_id,company_name,registration_number,tax_number,country,address,contact_person,email,phone,status) VALUES (:uid,:type,:brand,:company,:reg,:tax,:country,:address,:contact,:email,:phone,'pending')");
                    $ins->execute($profileData);
                    $pid=(int)$businessPdo->lastInsertId();
                }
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
                $st=$pdo->prepare('INSERT INTO email_change_verifications (user_id,new_email,code_hash,expires_at) VALUES (:id,:email,:hash,DATE_ADD(NOW(),INTERVAL 5 MINUTE))');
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


// Refresh the selected profile after profile-management POST actions.
$activeProfileId=(int)($_SESSION['active_business_profile_id']??0);
$profileStmt=$pdo->prepare("SELECT bp.id,bp.profile_type,bp.manufacturer_id,bp.company_name,m.status AS brand_status FROM business_profiles bp LEFT JOIN manufacturers m ON m.id=bp.manufacturer_id WHERE bp.id=:pid AND bp.user_id=:uid AND bp.status='approved' LIMIT 1");
$profileStmt->execute(['pid'=>$activeProfileId,'uid'=>(int)$user['id']]); $activeProfile=$profileStmt->fetch(PDO::FETCH_ASSOC);
$hasManufacturerAccess=(bool)($activeProfile && in_array($activeProfile['profile_type'],['manufacturer','dealer'],true) && (int)$activeProfile['manufacturer_id']>0 && $activeProfile['brand_status']==='approved');
if(!$hasManufacturerAccess){$businessProfileId=0;$manufacturerId=0;$company=['company_name'=>'','status'=>'none'];}
else{$businessProfileId=(int)$activeProfile['id'];$manufacturerId=(int)$activeProfile['manufacturer_id'];$company=['company_name'=>$activeProfile['company_name'],'status'=>'approved'];}
$message = ''; $messageType = 'info';
$categories=[]; $editProduct=null; $editImages=[]; $products=[]; $codes=[]; $checks=0;
if ($hasManufacturerAccess) {

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_product') {
    if (!tm_csrf_validate((string)($_POST['csrf_token'] ?? ''))) {
        $message = 'csrf'; $messageType = 'error';
    } else {
        $name = trim((string)($_POST['product_name'] ?? ''));
        $model = trim((string)($_POST['model'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $origin = trim((string)($_POST['country_of_origin'] ?? 'Turkmenistan'));
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $barcode = trim((string)($_POST['barcode'] ?? ''));
        $batchQty = filter_var($_POST['initial_batch_quantity'] ?? null, FILTER_VALIDATE_INT);
        $storedFiles = [];
        try {
            if (!$batchQty || $batchQty < 1 || $batchQty > 1000000 || $name === '' || $categoryId < 1 || mb_strlen($name) > 255 || mb_strlen($model) > 150 || mb_strlen($origin) > 100 || mb_strlen($barcode) > 255) throw new RuntimeException('Invalid fields');
            $images = md_image_uploads();
            $cat = $pdo->prepare("SELECT id FROM categories WHERE id=:id AND status='active' LIMIT 1");
            $cat->execute(['id'=>$categoryId]);
            if (!$cat->fetchColumn()) throw new RuntimeException('Invalid category');
            $pdo->beginTransaction();
            $ins = $pdo->prepare("INSERT INTO products (manufacturer_id, registered_by_profile_id, category_id, product_name, model, description, country_of_origin, status, submitted_at) VALUES (:mid,:profile,:cid,:name,:model,:description,:origin,'pending',NOW())");
            $ins->execute(['mid'=>$manufacturerId,'profile'=>$businessProfileId,'cid'=>$categoryId,'name'=>$name,'model'=>$model !== '' ? $model : null,'description'=>$description !== '' ? $description : null,'origin'=>$origin !== '' ? $origin : 'Turkmenistan']);
            $productId = (int)$pdo->lastInsertId();
            $batchIns = $pdo->prepare("INSERT INTO product_batches (product_id,batch_number,production_quantity,label_quantity,status,created_by) VALUES (:pid,:batch,:qty,:labels,'pending',:uid)");
                $batchIns->execute(['pid'=>$productId,'batch'=>'BATCH-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(3))),'qty'=>$batchQty,'labels'=>$batchQty,'uid'=>(int)$user['id']]);
            if ($barcode !== '') {
                $barIns = $pdo->prepare("INSERT INTO product_codes (product_id, code_type, code_value, is_primary) VALUES (:pid,'BARCODE',:code,0)");
                $barIns->execute(['pid'=>$productId,'code'=>$barcode]);
            }
            $imgIns = $pdo->prepare("INSERT INTO product_images (product_id,image_path,image_name,is_primary,sort_order) VALUES (:pid,:path,:name,:primary,:sort)");
            foreach ($images as $i => $image) {
                $path = md_store_product_image($image); $storedFiles[] = $path;
                $imgIns->execute(['pid'=>$productId,'path'=>$path,'name'=>$image['original'],'primary'=>$i===0?1:0,'sort'=>$i]);
            }
            $pdo->commit(); $message = 'saved'; $messageType = 'success';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            foreach ($storedFiles as $path) md_remove_product_image_file($path);
            error_log('TMDealer manufacturer product create: '.$e->getMessage());
            $message = 'error'; $messageType = 'error';
        }
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'edit_product') {
    if (!tm_csrf_validate((string)($_POST['csrf_token'] ?? ''))) { $message='csrf'; $messageType='error'; }
    else {
        $pid=(int)($_POST['product_id'] ?? 0); $name=trim((string)($_POST['product_name'] ?? ''));
        $model=trim((string)($_POST['model'] ?? '')); $description=trim((string)($_POST['description'] ?? ''));
        $origin=trim((string)($_POST['country_of_origin'] ?? 'Turkmenistan')); $categoryId=(int)($_POST['category_id'] ?? 0);
        $storedFiles=[]; $deletedFiles=[];
        try {
            if ($pid<1 || $name==='' || mb_strlen($name)>255 || mb_strlen($model)>150 || mb_strlen($origin)>100) throw new RuntimeException('Invalid fields');
            $images = md_image_uploads();
            $owner=$pdo->prepare("SELECT id FROM products WHERE id=:pid AND manufacturer_id=:mid AND registered_by_profile_id=:profile AND status IN ('draft','pending','rejected') LIMIT 1");
            $owner->execute(['pid'=>$pid,'mid'=>$manufacturerId,'profile'=>$businessProfileId]);
            if (!$owner->fetchColumn()) throw new RuntimeException('Product cannot be edited');
            $cat=$pdo->prepare("SELECT id FROM categories WHERE id=:id AND status='active' LIMIT 1"); $cat->execute(['id'=>$categoryId]);
            if (!$cat->fetchColumn()) throw new RuntimeException('Invalid category');
            $existing=$pdo->prepare("SELECT id,image_path,sort_order FROM product_images WHERE product_id=:pid ORDER BY sort_order,id");
            $existing->execute(['pid'=>$pid]); $existingImages=$existing->fetchAll();
            $deleteIds=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['delete_image_ids'] ?? [])),static fn($v)=>$v>0)));
            $remaining=array_values(array_filter($existingImages,static fn($im)=>!in_array((int)$im['id'],$deleteIds,true)));
            if (count($remaining)+count($images)>10) throw new RuntimeException('Maximum 10 images per product.');
            $pdo->beginTransaction();
            $upd=$pdo->prepare("UPDATE products SET category_id=:cid,product_name=:name,model=:model,description=:description,country_of_origin=:origin WHERE id=:pid AND manufacturer_id=:mid AND registered_by_profile_id=:profile AND status IN ('draft','pending','rejected')");
            $upd->execute(['cid'=>$categoryId,'name'=>$name,'model'=>$model!==''?$model:null,'description'=>$description!==''?$description:null,'origin'=>$origin!==''?$origin:'Turkmenistan','pid'=>$pid,'mid'=>$manufacturerId,'profile'=>$businessProfileId]);
            if ($deleteIds) {
                $del=$pdo->prepare("DELETE FROM product_images WHERE id=:id AND product_id=:pid");
                foreach ($deleteIds as $imageId) {
                    foreach ($existingImages as $im) if ((int)$im['id']===$imageId) $deletedFiles[]=$im['image_path'];
                    $del->execute(['id'=>$imageId,'pid'=>$pid]);
                }
            }
            $imgIns=$pdo->prepare("INSERT INTO product_images (product_id,image_path,image_name,is_primary,sort_order) VALUES (:pid,:path,:name,0,:sort)");
            $maxOrder=-1;
            foreach ($remaining as $im) $maxOrder=max($maxOrder,(int)$im['sort_order']);
            foreach ($images as $i=>$image) {
                $path=md_store_product_image($image); $storedFiles[]=$path;
                $imgIns->execute(['pid'=>$pid,'path'=>$path,'name'=>$image['original'],'sort'=>$maxOrder+$i+1]);
            }
            $primaryId=(int)($_POST['primary_image_id'] ?? 0);
            $pdo->prepare("UPDATE product_images SET is_primary=0 WHERE product_id=:pid")->execute(['pid'=>$pid]);
            if ($primaryId>0) {
                $set=$pdo->prepare("UPDATE product_images SET is_primary=1 WHERE id=:id AND product_id=:pid");
                $set->execute(['id'=>$primaryId,'pid'=>$pid]);
            } else {
                $first=$pdo->prepare("SELECT id FROM product_images WHERE product_id=:pid ORDER BY sort_order,id LIMIT 1");
                $first->execute(['pid'=>$pid]); $firstId=$first->fetchColumn();
                if ($firstId) $pdo->prepare("UPDATE product_images SET is_primary=1 WHERE id=:id AND product_id=:pid")->execute(['id'=>$firstId,'pid'=>$pid]);
            }
            $pdo->commit();
            foreach ($deletedFiles as $path) md_remove_product_image_file((string)$path);
            $message='updated'; $messageType='success';
        } catch(Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            foreach ($storedFiles as $path) md_remove_product_image_file($path);
            error_log('TMDealer manufacturer product edit: '.$e->getMessage()); $message='error'; $messageType='error';
        }
    }
}
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='add_production_batch') {
    if (!tm_csrf_validate((string)($_POST['csrf_token']??''))) { $message='csrf'; $messageType='error'; }
    else {
        $pid=(int)($_POST['product_id']??0);
        $qty=filter_var($_POST['production_quantity']??null,FILTER_VALIDATE_INT);
        try {
            if($pid<1 || !$qty || $qty<1 || $qty>1000000) throw new RuntimeException('Invalid batch quantity.');
            $owner=$pdo->prepare("SELECT id FROM products WHERE id=:pid AND manufacturer_id=:mid AND status='published' LIMIT 1");
            $owner->execute(['pid'=>$pid,'mid'=>$manufacturerId]);
            if(!$owner->fetchColumn()) throw new RuntimeException('Only your published products can receive a new production batch.');
            $batch=$pdo->prepare("INSERT INTO product_batches (product_id,batch_number,production_quantity,label_quantity,status,created_by) VALUES (:pid,:batch,:qty,:labels,'pending',:uid)");
            $batch->execute(['pid'=>$pid,'batch'=>'BATCH-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(3))),'qty'=>$qty,'labels'=>$qty,'uid'=>(int)$user['id']]);
            $message='saved'; $messageType='success';
        } catch(Throwable $e) { error_log('TMDealer manufacturer batch request: '.$e->getMessage()); $message='error'; $messageType='error'; }
    }
}

$categoryLanguage = in_array($lang, ['en', 'ru', 'tk'], true) ? $lang : 'en';
$categoriesStmt = $pdo->prepare("
    SELECT c.id, COALESCE(ct.category_name, c.category_name) AS category_name
    FROM categories c
    LEFT JOIN category_translations ct
      ON ct.category_id = c.id AND ct.language_code = :lang
    WHERE c.status='active'
    ORDER BY COALESCE(ct.category_name, c.category_name)
");
$categoriesStmt->execute(['lang' => $categoryLanguage]);
$categories = $categoriesStmt->fetchAll(PDO::FETCH_ASSOC);
$editProduct = null;
if (isset($_GET['edit'])) { $ep=$pdo->prepare("SELECT * FROM products WHERE id=:pid AND manufacturer_id=:mid AND registered_by_profile_id=:profile AND status IN ('draft','pending','rejected') LIMIT 1"); $ep->execute(['pid'=>(int)$_GET['edit'],'mid'=>$manufacturerId,'profile'=>$businessProfileId]); $editProduct=$ep->fetch() ?: null; }
$editImages=[];
if ($editProduct) { $ei=$pdo->prepare("SELECT id,image_path,is_primary,sort_order FROM product_images WHERE product_id=:pid ORDER BY sort_order,id"); $ei->execute(['pid'=>(int)$editProduct['id']]); $editImages=$ei->fetchAll(); }
$ps = $pdo->prepare("SELECT p.id,p.product_name,p.model,p.status,p.created_at, (SELECT COALESCE(SUM(pb.label_quantity),0) FROM product_batches pb WHERE pb.product_id=p.id) AS label_quantity, (SELECT COUNT(*) FROM product_codes pc WHERE pc.product_id=p.id AND pc.code_type='QR') AS qr_count FROM products p WHERE p.manufacturer_id=:mid AND p.registered_by_profile_id=:profile ORDER BY p.created_at DESC,p.id DESC");
$ps->execute(['mid'=>$manufacturerId,'profile'=>$businessProfileId]); $products = $ps->fetchAll();
$productStats = ['total'=>count($products),'published'=>0,'pending'=>0,'rejected'=>0,'draft'=>0,'labels'=>0];
foreach ($products as $productStat) {
    $status=(string)$productStat['status'];
    if (isset($productStats[$status])) $productStats[$status]++;
    $productStats['labels']+=(int)$productStat['label_quantity'];
}
$cs = $pdo->prepare("SELECT pc.code_value,pc.code_type,pc.created_at,p.product_name FROM product_codes pc INNER JOIN products p ON p.id=pc.product_id WHERE p.manufacturer_id=:mid AND p.registered_by_profile_id=:profile AND pc.code_type <> 'QR' ORDER BY pc.created_at DESC,pc.id DESC LIMIT 100");
$cs->execute(['mid'=>$manufacturerId,'profile'=>$businessProfileId]); $codes = $cs->fetchAll();
$ss = $pdo->prepare("SELECT COUNT(*) FROM scan_history sh INNER JOIN products p ON p.id=sh.product_id WHERE p.manufacturer_id=:mid AND p.registered_by_profile_id=:profile AND sh.result='found'");
$ss->execute(['mid'=>$manufacturerId,'profile'=>$businessProfileId]); $checks = (int)$ss->fetchColumn();

}
$csrf = tm_csrf_token();
?>
<!doctype html><html lang="<?=md_h($lang)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=md_h($tr['title'])?> - TMDealer</title>
<style>
:root{--blue:#2457d6;--ink:#172b4d;--muted:#667085;--line:#e6eaf0;--bg:#f5f7fb;--side:248px}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:14px Inter,Arial,sans-serif}
.sidebar{position:fixed;inset:0 auto 0 0;width:var(--side);background:#fff;border-right:1px solid var(--line);padding:24px 16px;display:flex;flex-direction:column;z-index:4}
.brand{display:flex;align-items:center;gap:11px;padding:2px 8px 30px;text-decoration:none;font-size:23px;font-weight:800;letter-spacing:-.8px;color:#172b4d}.brand-mark{width:42px;height:42px;flex:0 0 42px;filter:drop-shadow(0 3px 7px rgba(36,87,214,.10))}.brand-name span{color:var(--blue)}.brand-name{color:#172b4d}
.nav-caption{padding:8px 12px;color:#98a2b3;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.08em}.nav{display:grid;gap:5px}.nav a{display:flex;align-items:center;gap:12px;padding:11px 12px;border-radius:8px;text-decoration:none;color:#475467;font-weight:600}.nav a:hover,.nav a.active{background:#eef3ff;color:var(--blue)}.nav-icon{width:20px;text-align:center;font-size:17px}
.sidebar-bottom{margin-top:auto;border-top:1px solid var(--line);padding:16px 10px 4px;color:var(--muted);font-size:12px;line-height:1.6}
.topbar{height:68px;margin-left:var(--side);background:#fff;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:flex-end;padding:0 34px}.actions{display:flex;gap:12px;align-items:center}.lang{padding:9px 12px;border:1px solid #d7deea;border-radius:8px;background:#fff;color:#344054}
button,.btn{border:0;border-radius:8px;padding:10px 15px;background:var(--blue);color:#fff;text-decoration:none;cursor:pointer;font-weight:600;display:inline-flex;align-items:center;justify-content:center;gap:7px}.logout{background:transparent;color:#d92d20;padding:9px 5px}.btn.secondary{background:#eef2f7;color:#344054}
main{max-width:1500px;margin-left:var(--side);padding:34px 38px 60px}h1{font-size:27px;letter-spacing:-.6px;margin:0 0 7px}.muted{color:var(--muted);font-size:14px}
.dashboard-hero{position:relative;overflow:hidden;display:flex;align-items:center;justify-content:space-between;gap:24px;min-height:220px;padding:34px 40px;margin:0 0 28px;border:1px solid #dfe8fb;border-radius:20px;background:linear-gradient(115deg,#fff 0%,#f5f8ff 58%,#edf3ff 100%);box-shadow:0 8px 24px rgba(36,87,214,.055)}
.dashboard-hero:after{content:"";position:absolute;width:290px;height:290px;right:45px;top:-150px;border-radius:50%;background:rgba(36,87,214,.045)}
.hero-copy{position:relative;z-index:1}.hero-eyebrow{display:inline-flex;align-items:center;gap:8px;color:#526b9c;font-size:10px;font-weight:800;letter-spacing:.14em}.hero-dot{width:7px;height:7px;border-radius:50%;background:#22a06b;box-shadow:0 0 0 4px rgba(34,160,107,.12)}.dashboard-hero h1{font-size:30px;margin:17px 0 8px;letter-spacing:-1px}.dashboard-hero p{margin:0;color:#667797;font-size:14px}.hero-foot{display:flex;align-items:center;gap:16px;flex-wrap:wrap;margin-top:23px}.hero-status{display:inline-flex;align-items:center;gap:7px;padding:7px 11px;border:1px solid #dce9e3;border-radius:20px;background:#f5fbf7;color:#26734d;font-size:11px;font-weight:700}.hero-status i{width:6px;height:6px;border-radius:50%;background:#22a06b}.hero-caption{color:#98a5ba;font-size:11px}.hero-symbol{position:relative;z-index:1;width:128px;height:128px;flex:0 0 128px;filter:drop-shadow(0 12px 18px rgba(36,87,214,.12))}.hero-symbol svg{width:100%;height:100%}.dashboard-scene{position:relative;z-index:0;flex:0 1 58%;height:100%;min-height:190px;display:flex;align-items:center;justify-content:flex-end;margin:-20px -20px -20px 0;overflow:hidden;border-radius:18px}.dashboard-scene img{display:block;width:100%;height:100%;max-height:260px;object-fit:contain;object-position:right center}.stats-heading{display:flex;align-items:flex-end;justify-content:space-between;margin:0 0 14px}.stats-heading span{font-size:10px;font-weight:800;letter-spacing:.13em;color:#8b9ab4}.stats-heading h2{margin:5px 0 0;font-size:19px;letter-spacing:-.4px}.cards{margin:0 0 22px}.card,.panel{border-radius:14px}.card{position:relative;overflow:hidden;border-color:#e8edf5;transition:transform .18s ease,box-shadow .18s ease}.card:before{content:"";position:absolute;left:0;top:0;bottom:0;width:3px;background:#b7caff}.card:nth-child(2):before{background:#22a06b}.card:nth-child(3):before{background:#e6b65c}.card:nth-child(4):before{background:#e58c8c}.card:nth-child(5):before{background:#8c9fe8}.card:nth-child(6):before{background:#58b7b0}.card:hover{transform:translateY(-2px);box-shadow:0 8px 20px rgba(16,24,40,.06)}.card strong{font-size:31px;letter-spacing:-.7px}.company-strip{display:flex;align-items:center;gap:13px;padding:17px 20px;border:1px solid #e4ece8;border-radius:13px;background:linear-gradient(100deg,#fff,#f8fcf9)}.company-icon{display:grid;place-items:center;width:36px;height:36px;border-radius:11px;background:#e9f7ef;color:#16834f;font-size:17px;font-weight:800}.company-strip strong{display:block;font-size:14px}.company-strip small{display:block;margin-top:4px;color:#8390a3;font-size:12px}

.cards{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin:24px 0 22px}.card,.panel{background:#fff;border:1px solid var(--line);border-radius:12px;padding:21px;box-shadow:0 1px 2px rgba(16,24,40,.025)}.card{min-height:112px;color:#475467}.card strong{display:block;font-size:29px;margin-top:12px;color:var(--ink)}.card.company-card strong{font-size:18px}.stats-heading+.cards{margin:0 0 22px}.cards .card{border-radius:14px}.cards .card strong{font-size:31px}
.panel{margin:18px 0}.dashboard-view{display:none}.dashboard-view.is-active{display:block}.profile-list{display:grid;gap:10px}.profile-row{border:1px solid var(--line);border-radius:9px;padding:14px;display:flex;justify-content:space-between;gap:14px;align-items:center}.profile-row small{display:block;color:var(--muted);margin-top:5px}.inline-form{display:flex;gap:10px;align-items:center;flex-wrap:wrap}.inline-form select{padding:10px;border:1px solid #d0d7e2;border-radius:8px}.section-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}.section-grid form{display:grid;gap:10px}.section-grid input,.section-grid select,.section-grid textarea{width:100%;padding:11px 12px;border:1px solid #d0d7e2;border-radius:8px}.section-grid label{display:grid;gap:6px;font-weight:550;color:#344054}.section-grid h3{margin:4px 0}.section-grid .full{grid-column:1/-1}.section-grid details{border:1px solid var(--line);padding:14px;border-radius:9px}.section-grid details summary{cursor:pointer;font-weight:650}.panel h2{margin:0 0 17px;font-size:18px}.formgrid{display:grid;grid-template-columns:1fr 1fr;gap:15px}.field{display:flex;flex-direction:column;gap:7px;color:#344054;font-weight:550}.field.full{grid-column:1/-1}
.field input,.field textarea,.field select{width:100%;padding:11px 12px;border:1px solid #d0d7e2;border-radius:8px;background:#fff;color:var(--ink)}.field textarea{min-height:90px}
.image-grid,.preview{display:flex;flex-wrap:wrap;gap:12px;margin:10px 0}.image-item{width:140px;border:1px solid var(--line);border-radius:8px;padding:8px;font-size:12px}.image-item img,.preview img{width:120px;height:100px;object-fit:cover;border-radius:6px;display:block}.image-item span{display:block;margin-top:6px}.preview img{border:1px solid var(--line);padding:3px}
.tablewrap{overflow-x:auto}table{width:100%;border-collapse:collapse;font-size:13px}th,td{text-align:left;padding:14px 12px;border-bottom:1px solid #edf0f4;white-space:nowrap}th{color:#667085;font-size:12px;font-weight:650;background:#fafbfc}tbody tr:hover{background:#fafcff}
.badge{padding:5px 10px;border-radius:20px;background:#fff7e6;color:#b54708;font-size:12px;font-weight:600}.btn.small{padding:7px 10px;font-size:12px}.message{padding:13px 15px;border-radius:8px;margin:15px 0;background:#eff4ff;color:#175cd3}.message.success{background:#ecfdf3;color:#027a48}.message.error{background:#fef3f2;color:#b42318}.note{font-size:12px;color:var(--muted);margin-top:12px}
.add-panel details>summary{list-style:none;cursor:pointer;display:flex;justify-content:space-between;align-items:center;font-size:18px;font-weight:700}.add-panel details>summary::-webkit-details-marker{display:none}.add-panel details>summary:after{content:'＋';font-size:22px;color:var(--blue)}.add-panel details[open]>summary:after{content:'−'}.add-panel details[open]>summary{margin-bottom:20px}
@media(max-width:900px){:root{--side:210px}main{padding:28px 22px}.topbar{padding:0 22px}}
@media(max-width:680px){.sidebar{position:static;width:auto;padding:12px 14px;border-right:0;border-bottom:1px solid var(--line)}.brand{padding:4px 6px 12px}.brand-mark{width:36px;height:36px;flex-basis:36px}.dashboard-hero{min-height:0;padding:25px 22px;border-radius:16px;flex-wrap:wrap}.dashboard-scene{width:100%;flex:1 1 100%;height:160px}.dashboard-hero h1{font-size:24px}.dashboard-scene{min-height:120px;margin:0;flex-basis:48%}.hero-symbol{width:78px;height:78px;flex-basis:78px}.hero-caption{display:none}.nav-caption,.sidebar-bottom{display:none}.nav{display:flex;overflow-x:auto;gap:4px}.nav a{white-space:nowrap;padding:9px 11px;font-size:12px}.topbar{margin-left:0;height:58px;padding:0 14px}main{margin-left:0;padding:23px 14px 40px}.cards{grid-template-columns:1fr}.card{min-height:90px}.formgrid{grid-template-columns:1fr}.field.full{grid-column:auto}.section-grid{grid-template-columns:1fr}.profile-row{align-items:flex-start;flex-direction:column}}

:root{--blue:#0866d7;--ink:#10234b;--muted:#60718e;--line:#e4edf8;--bg:#f4f8fd;--green:#20bf63;--side:258px}
body{background:linear-gradient(180deg,#f7fbff 0,#f3f7fc 100%);color:var(--ink);font-family:Inter,"Segoe UI",Arial,sans-serif}
.sidebar{background:rgba(255,255,255,.97);border-right:1px solid #e4edf8;box-shadow:8px 0 30px rgba(24,67,115,.035);padding:25px 17px}
.brand{padding-bottom:32px;font-size:25px}.brand-mark{width:44px;height:44px;flex-basis:44px}
.nav-caption{letter-spacing:.12em;color:#91a1b9}.nav{gap:7px}.nav a{padding:12px 13px;border-radius:11px;color:#526481;font-weight:650;transition:.18s}.nav a:hover{background:#f0f6ff;color:#0866d7}.nav a.active{background:linear-gradient(100deg,#e8f3ff,#f0f7ff);color:#075fc7;box-shadow:inset 3px 0 #0866d7}.nav-icon{width:22px;font-size:18px}
.sidebar-bottom{border-color:#e8eff8;color:#8392a9}
.topbar{height:76px;background:#fff;border-color:#e6eef8;padding:0 38px}
.actions{gap:16px}.lang{border:1px solid #e2eaf5;border-radius:10px;padding:10px 13px;color:#344967}
.top-user{display:flex;align-items:center;gap:10px;color:#304564;font-weight:700}.top-avatar{width:38px;height:38px;border-radius:50%;display:grid;place-items:center;background:#eaf4ff;color:#0866d7;font-size:15px}
main{max-width:1540px;padding:38px 42px 70px}
.dashboard-hero{min-height:240px;padding:38px 44px;border:1px solid #dceafd;border-radius:23px;background:radial-gradient(circle at 88% 16%,#dff1ff 0,transparent 34%),linear-gradient(112deg,#fff 0%,#f4f9ff 58%,#eaf5ff 100%);box-shadow:0 14px 38px rgba(28,82,142,.075)}
.dashboard-hero:after{width:350px;height:350px;right:60px;top:-185px;background:rgba(32,191,99,.075)}
.hero-eyebrow{color:#41638d}.hero-dot{background:#20bf63}.dashboard-hero h1{font-size:32px;color:#10234b}.dashboard-hero p{color:#5b6f8d;font-size:15px}
.hero-status{background:#effbf4;border-color:#d8f1e2;color:#16804a}.hero-symbol{width:150px;height:150px;display:grid;place-items:center}.hero-symbol .hero-logo{width:100%;height:100%}
.stats-heading{margin:0 0 17px}.stats-heading h2{font-size:21px;color:#142c52}.stats-heading span{color:#8295b1}
.cards{gap:17px;margin:0 0 23px}.card{background:#fff;border:1px solid #e5edf7;border-radius:16px;padding:22px 23px;min-height:126px;box-shadow:0 5px 18px rgba(22,57,99,.035);font-size:13px;color:#657894}.card strong{font-size:34px;color:#102b55;margin-top:15px}.card:nth-child(2):before{background:#20bf63}.card:nth-child(5):before{background:#1689ee}.card:nth-child(6):before{background:#20bf9b}
.company-strip{border-radius:15px;background:linear-gradient(100deg,#fff,#f4fcf7);border-color:#e0f0e6;padding:18px 21px}
.panel{border:1px solid #e5edf7;border-radius:16px;padding:25px;box-shadow:0 6px 22px rgba(22,57,99,.035);margin:18px 0}
.panel h2{font-size:20px;color:#142c52}
button,.btn{border-radius:10px;background:linear-gradient(110deg,#0866d7,#1688eb);box-shadow:0 5px 13px rgba(8,102,215,.13);transition:transform .18s,box-shadow .18s}
button:hover,.btn:hover{transform:translateY(-1px);box-shadow:0 8px 18px rgba(8,102,215,.18)}
.btn.secondary{background:#eef5fd;color:#24517f;box-shadow:none}
.logout{background:transparent;box-shadow:none;color:#c04444}.logout:hover{background:#fff3f2;box-shadow:none}
.field input,.field textarea,.field select,.section-grid input,.section-grid select,.section-grid textarea{border:1px solid #dbe5f1;border-radius:10px;padding:12px 13px;outline:none;transition:border-color .15s,box-shadow .15s}
.field input:focus,.field textarea:focus,.field select:focus,.section-grid input:focus,.section-grid select:focus,.section-grid textarea:focus{border-color:#69aaf0;box-shadow:0 0 0 3px #1688eb18}
table{font-size:13px}th{background:#f6f9fd;color:#627794}th,td{padding:15px 13px;border-color:#edf2f8}tbody tr:hover{background:#f7fbff}
.profile-row{border-color:#e6edf6;border-radius:12px;padding:16px}.badge{border-radius:30px;background:#ecfdf3;color:#16804a}
.message{border-radius:11px}.note{color:#73849d}
@media(max-width:680px){.sidebar{padding:12px 14px}.brand{padding-bottom:12px}.topbar{height:62px}.dashboard-hero{padding:25px 21px;border-radius:17px}.dashboard-hero h1{font-size:25px}.hero-symbol{width:92px;height:92px;flex-basis:92px}.brand-mark{width:46px;height:46px;flex-basis:46px}main{padding:22px 14px 42px}.panel{padding:18px}.cards{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.card{padding:16px;min-height:100px}.card strong{font-size:27px}}
@media(max-width:390px){.cards{grid-template-columns:1fr}.top-user span:last-child{display:none}}

/* Premium dashboard treatment aligned with the landing-page visual */
:root{--blue:#0866d7;--ink:#10234b;--muted:#60718e;--line:#e1ecf8;--bg:#f3f8fe;--green:#20bf63}
body{background:radial-gradient(ellipse at 92% 0%,#e1f2ff 0,transparent 34%),linear-gradient(180deg,#f7fbff 0%,#eef6ff 100%)}
.sidebar{background:linear-gradient(180deg,#fff 0%,#f8fbff 65%,#e6f5ff 100%);border-right:1px solid #dceafa;box-shadow:8px 0 30px #18437509}
.sidebar-bottom{position:relative;min-height:225px;padding:95px 10px 10px;text-align:center;font-weight:700;color:#164f92;background:radial-gradient(ellipse at 50% 100%,#a9ddff 0,transparent 70%)}
.sidebar-bottom:before{content:"";position:absolute;left:0;right:0;bottom:0;height:90px;background:linear-gradient(165deg,transparent 0 28%,#91d77a 29% 60%,#20bf63 61%);clip-path:polygon(0 40%,18% 22%,34% 48%,53% 15%,72% 42%,100% 8%,100% 100%,0 100%)}
.sidebar-bottom:after{content:"";position:absolute;top:22px;left:calc(50% - 24px);width:48px;height:54px;border:5px solid #20bf63;border-radius:14px 14px 20px 20px;transform:rotate(45deg);opacity:.75}
.nav a.active{background:linear-gradient(100deg,#e7f3ff,#eef8ff);color:#075fc7;box-shadow:inset 3px 0 #0866d7}
.topbar{background:#ffffffed;backdrop-filter:blur(12px);border-color:#e0ebf7}
.dashboard-hero{min-height:245px;padding:30px 36px;border-radius:24px;background:linear-gradient(105deg,#e8f5ff 0%,#d9efff 38%,#e8fff2 100%);border:1px solid #cfe5f8;box-shadow:0 15px 35px #164d8014}
.dashboard-hero:after{width:430px;height:430px;right:135px;top:-270px;background:#20bf6320}
.hero-copy{max-width:48%}
.dashboard-hero h1{font-size:34px;line-height:1.12;color:#10234b}
.dashboard-hero p{font-size:16px;color:#304d77;max-width:480px}
.hero-symbol{width:min(53%,620px);height:225px;flex:0 1 53%;filter:drop-shadow(0 18px 25px #173d6b22)}
.dashboard-scene{width:100%;height:100%;overflow:hidden;border-radius:20px;box-shadow:0 16px 32px #1c548522}
.dashboard-scene svg{width:100%;height:100%;display:block}
.hero-foot{margin-top:18px}.hero-status{background:#effbf4;border-color:#ccefdc;color:#14844c}.hero-role{display:inline-flex;align-items:center;padding:7px 12px;border:1px solid #d6e5f5;border-radius:20px;background:#fff;color:#175cd3;font-size:11px;font-weight:750}
.stats-heading{margin:6px 0 16px}.stats-heading h2{font-size:22px}
.cards{grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:17px}
.card{min-height:110px;padding:19px 21px;border-radius:18px;background:linear-gradient(135deg,#fff,#f2f8ff);border:1px solid #dceafa;box-shadow:0 8px 22px #174e8010}
.cards .card:nth-child(2){background:linear-gradient(135deg,#f1fff5,#e3f8e9)}
.cards .card:nth-child(3){background:linear-gradient(135deg,#fffaf0,#fff2dc)}
.cards .card:nth-child(4){background:linear-gradient(135deg,#fff6f6,#ffe9ed)}
.cards .card:nth-child(5){background:linear-gradient(135deg,#f5faff,#e5f3ff)}
.cards .card:nth-child(6){background:linear-gradient(135deg,#f2fff8,#e2f9ee)}
.card:before{width:0}.card strong{font-size:34px;color:#10234b}
.panel{border-radius:19px;border-color:#dceafa;box-shadow:0 9px 26px #174e8010}
.panel h2{font-size:21px}
.company-strip{background:linear-gradient(100deg,#fff,#edfff4);border-color:#d6efdf}
@media(max-width:1100px){.cards{grid-template-columns:repeat(2,minmax(0,1fr))}.dashboard-hero{gap:12px}.hero-copy{max-width:48%}.hero-symbol{height:190px}}
@media(max-width:680px){.sidebar-bottom{display:none}.dashboard-hero{display:block;padding:24px 20px}.hero-copy{max-width:none}.dashboard-hero h1{font-size:26px}.hero-symbol{width:100%;height:190px;margin-top:16px}.cards{grid-template-columns:repeat(2,minmax(0,1fr))}}

/* Reference layout correction: fixed two-column hero and remove improvised sidebar art. */
.sidebar-bottom{min-height:92px;padding:18px 10px 8px;background:none;border-top:1px solid #e6eef8}
.sidebar-bottom:before,.sidebar-bottom:after{display:none}
.dashboard-hero{display:grid;grid-template-columns:minmax(0,.82fr) minmax(0,1.18fr);align-items:center;gap:28px;min-height:250px;padding:24px 30px;overflow:hidden}
.dashboard-hero:after{right:30%;top:-260px;width:430px;height:430px}
.hero-copy{max-width:none;min-width:0;z-index:2}
.dashboard-hero h1{max-width:560px;margin:15px 0 10px;font-size:clamp(27px,2.5vw,36px);line-height:1.12}
.dashboard-hero p{max-width:440px;line-height:1.5}
.hero-foot{margin-top:16px}
.dashboard-scene{position:relative;z-index:1;width:100%;height:220px;min-height:0;min-width:0;margin:0;overflow:hidden;border-radius:18px;box-shadow:0 12px 28px #1c54851c;mask-image:linear-gradient(90deg,transparent 0%,#000 10%,#000 100%)}
.dashboard-scene img{position:absolute;top:0;right:0;width:160%;height:100%;max-width:none;max-height:none;object-fit:cover;object-position:right center;display:block}
.overview-lower{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(260px,.9fr);gap:18px;margin-top:22px}
.overview-panel{min-width:0;margin:0;padding:21px 22px;border:1px solid #dfeafa;border-radius:18px;background:#ffffffed;box-shadow:0 8px 24px #174e800b}
.overview-panel h2{display:flex;align-items:center;gap:10px;margin:0 0 15px;font-size:19px}
.overview-panel h2 .panel-mark{color:#0866d7;font-size:22px}
.recent-list{display:grid}
.recent-item{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:12px;padding:12px 0;border-top:1px solid #edf2f8}
.recent-item:first-child{border-top:0;padding-top:0}
.recent-name{font-weight:750;color:#142b50;overflow-wrap:anywhere}
.recent-meta{display:block;margin-top:4px;color:#7b8ba4;font-size:12px}
.recent-status{white-space:nowrap;padding:6px 10px;border-radius:20px;background:#effbf4;color:#16804a;font-size:11px;font-weight:750}
.recent-status.pending{background:#fff7e8;color:#a96809}
.recent-status.rejected{background:#fff0f0;color:#b42318}
.quick-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.quick-action{min-height:76px;display:flex;align-items:center;justify-content:center;gap:9px;padding:14px;border:1px solid #cfe2f8;border-radius:14px;background:linear-gradient(135deg,#fff,#f0f7ff);color:#075fc7;text-align:center;font-weight:750;transition:.18s}
.quick-action:hover{transform:translateY(-2px);box-shadow:0 8px 18px #0866d71a}
.quick-action span{font-size:21px}
@media(max-width:1100px){.dashboard-hero{grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr);gap:18px;padding:22px}.dashboard-scene{height:190px}.overview-lower{grid-template-columns:1fr}}
@media(max-width:680px){.dashboard-hero{display:grid;grid-template-columns:1fr;padding:22px 19px;gap:14px}.hero-copy{max-width:none}.dashboard-hero h1{font-size:26px}.dashboard-scene{height:160px;width:100%;mask-image:none}.dashboard-scene img{position:absolute;top:0;right:0;width:145%;height:100%;max-width:none;object-fit:cover;object-position:right center}.overview-lower{grid-template-columns:1fr;gap:13px}.overview-panel{padding:18px}.quick-action{min-height:68px}.sidebar-bottom{display:none}}

</style></head><body>
<aside class="sidebar"><a class="brand" href="/" aria-label="TMDealer home">
<img class="brand-mark" src="data:image/webp;base64,UklGRhYbAABXRUJQVlA4IAobAAAwYgCdASrAAMAAPmEmj0UkIiGXyfcEQAYEtTav5Cd5RjNAL2+S84GxP5D+7/sf2i9qfT/l384edb++/9j/Ae6P9Of9j3CP2G6UfmP/Y/9qPd//3PrJ/sX+u9hX++/8zrX/RB8tr91viB/c/0qP//mzHcB/iPyQ9B/xf6r+8flN+7+gq+3/47+3/uD/cv2Y+a/87+KP5O+7/qm9QX8l/lH+H/sP7i/mry9ev+YR7SfUf9p/fvx79L7+G9EPsR/ofcA/V3/SeVx4pHoPsB/yP+tf9v+++7T/Tf+f/R/mX7jP0D/M/+X/RfAh/Lv7R/0v8T2vPSH/cBaUohndrvdqfNRUhC8MlezZfUlZimTictvsoTegaUeP/jVA6KAbgt/i4EXm6baE9NGitKZn0ii9IbAjKekPGSWXHKy++7y0nUstmSGsE6S5sb5xcLEJk05PT493sdj73fNEpxVe1ixoaHqh0u19sDxr9dzzqeXk0lFNtVuxz6zYz51pa4/uqJjrJcakLmJaTNiB/L64LRMTUHkj9//QalWdshJPZtR2f6Jw0Kki5KCW4Wctl/QZ3Puqju8ZJJFuBxL5YY5IJt9Eq1rAmUk7giZrYQ5BENoc/o2ebnZG2UFGkyLYVfldWfSfP9GX30uSO53aIG74KTv0scEZJ4SYJUafj3CQ2VJ6jgi66bjXFYIUuTGDvshhbrS0RACPi2ZTsCxpNwsIUQD/Ya78P8xDUeGpmLUD2WRAWb5TVbfwDBC6faCyHWjMqDnO8c/VAdx93IIwunCzlnOaQ0ry3kgBfbF2Pa88R719ZGOq5U2PcKWCsIyR25O6xQLftuMpAdWeO/SXy4PTbGIvcBmpK8tzETAZf5tRgBP6NxzA0Gmqzg5eL927PY1udfZyM6cQ+jTGXKC0NSjrIreMSBl+DEBcUm2crufEixy5HcYEa2DyQZBkf78mpGXHNU3j1BP5e4h9bjjID6Umx1fxNRCoG0ZppvSKzbBG/Cu53uOAjOh3SVUdpdhZ/+98SZXnTriPQzT1YbT/AOv/drI5OgRPkVTCx+tFLDcIAAD+9HGCynKnmJuOvJ+jT4RZjGFNaHkYv8zLH+0V+vBwtaFIqqUO6GOPmDWsZh6t0ImaWDR9xaUxhy+oM005PhLjBNgE7fxtqjzYX4/CRh71hJG1uFKmsGhY4770dT8cFUHv5B8Fj2ABXdLO18W4Afge7enU5i2JnMUTmldFFMryq8TsrWLUAWNfuhd/ZavK/sNPJofXRBFhowK59COO8FPa3YDT4QBcOyoWU2A10qVoiQ4JcgtCb0JYdii6QH9DS5GxCXdOaVohN6QWM/S4r62JYoMo627mJID8BSQs1xkcQ7GM0pjyP4R4dGP1D1eIFHoLLctBoSRHlIOjRgEdpTFqSUR7E6CV2RjcIDND9KW+o5mf7G9fNAxoVRo3z+FOuuWa1xm/3M8v5rEpbp1tlYt39BmxocTDV54mCsmjCI2GZjX5OMft+nMFVNAQQQvwJL0tmam3H48JuaZI0dZ01ttD0mqSZVdkOQpUhIVvfzX/opqKjqtVZqkPFDDYdOnM5HMxFVmKCFbQAAABBnAkKhRY0E7UAQ1dlbTACR08x5cV6CwuFBr8KzagiuK1FCwYoHAUbLKX3GjmAkofFHusWVHqAA+mKaJcevHZlbdZSyBdZ1Hl6Qu+TMQq00Cs4tu6ilj2Fqm2jBXgduXQmZZSHr6Kc0MLj7Gk0FSohUFpjECnjX/ezaO2qFCnZCRjmyB0/2SqV0gx2H/VfqiIwaGh+hcsmJY+bkfp2spI9+YpPVunVYTujMkx+y34dwhFPVCxkvbtFJapuRPsXCN6+FgvgR8g2btBBsw8rwXmiqf+X2is/x089+mr+gWanQ/b2UuKhi4kp9zmopt4QNriaCmc0anAxiqEZC6f7GPXkm/l76RqMUwS4PMnGW08yEyZhvEhM0QUwuRO6U970491U8fKWfrVCpGfp7H+ptmO6NoP/mi70kXTXnddK8hN+BvpM29T/69RnQMDryokZIaVQWqNHcnP6FsFV4WhiOMopzEo4dd8jmV3+Rb5Ffjdtr5441eYdtQnAJyKQDYttYHr5LMZsbZk1jF7J+68+nr7QY9HJq5PlAMWA4xtgq4eRRuFctIa+1UfMJxJPCN1P79yMvI6D/HTien71CGFc+7hmuz+kvIbLT7gk+90DFN0EPvNHXm1GMX9OgROT4OJMn/PN+d6GfaLZygDLdukC4dseBxigcsSanL9SzY0ZP2gHa1UUcUmbbwggCEhFf98wdIR6+2yrbKOSya4xYpJCDtmwlo0WXbSbGu9N5N2to4SSY9ZKr7qm1xCBjSwNR6vSbvLP0aENMlqXsfsEmgLBwsQEm35Q1VDA4Y2o0D5k55/K3VVpSpsA0QufGe33BX/R/33j1MSR/x98Udj5cafEHIknVM8LCBkx5dJ3RAaUB5bs53LBgufoTBMwwNGFtZgjY8wdMK9mao2YXXx8dEd3/CwJBdv3WtDCq4cCt3cqcGK08pS6INMqA9W0M+nNrJYPtSJ1gqF7O5DsgPw/wrBpR4HW3qLR08eC8KGa7Gh5YNMHfuzY1wYHadnz+VHdbXZx3NmP/Pzm99vSqUQ+dVsHbN6Amq1JvMbWWh2NQKm9SJKhVH7t+2wewvUE7vQOoJFubtu3XbgrkpHPI+bNSxchbtPIEZ6GSfgY/svUZ2PSuq63NuzuVi9fZb86qRIIoGxgeT5Ib777AecV5Ndf6Il++kLUopBgn97gFIXZP7wlxbNEYLpejuAkDAxWiVPbXdG29ZgvRwNoFGgucqE+0b33fHeQOTCQsnWCiB5mS4RRsbfteIwK8cKpCWwDS5E7aIa2T5SDnhCia4rkgfeNLpAV7RBOgO9FZ+q0QwOq+XCe6gOgusc4bpGTrk3RqivQZpHOW8j+biAdfL8Ft5t1hWyohx6i/SIG7H7NJuqK0EFOBaS1gfcHoqQv/6odmjVDVv/flv91PIknKgEpD6Uyq/SASI2zFmCIKHTrkHpqlEUUfnHXhKd3wGvdu1mIRE5cWXeI8c5mwvq68I8CQpMP/Or4L7YnClX2nTfjBfPNpazLK5S0Ckeen22B/jnrKX/ABvZMlJb8ITGFAmeNhIbwRFftAKn9Dnowmy1iepIK1TxDtg2Fj2mVfh83muZPLgPXtqqvGC4VNzFFv/gzmjPsr81YLDE704EFhk3ubOkEaUbh9YPHCnFf1V/Jl7vIcam3dHw21dHoOIt6T9Rdc/NcQaH19c/RBk0klAGFkg8u+ImCabxz+NOac71CPKh18EUJK7bI0S3CL+KKB4czoR6denNCcQBR86Fknwx/w9f23g325c63bzFKkGC1MItNA67QRfpgpNtjC5D6cdsT8RffpFXdAol6KFIt+Dwyzqrcl+if+kouBrfexHIsQ3BN6FOW8BuMW06Ki9kwTOXv+xeSkWkwEbJbtkFoF9hetqP1ieWf53O4pX8lNhMKoXxvZRzCDAaDp5Izln7Vg/0eOxaabJ7H/m3gDrgfxe6q+BoXWLs5A2fDApmotX2QVqPvW5rRIMynyqzJQRep4vOHxbsAim8ZJndHmSz1ovb6hHm3b521hBd3za2O8oLh/aDGHQV34cbwJUd8ZOAd++8ovh7z0ywM0NFLl0ePkhqc6vBX0785sJGACRzzNtOFZIEBx6xXWGGGor/OJF/PQN9O8TSQUwokprAfXkzzuT+b2UglwtgqFKuBUfa34gkGG10vlw0CCSUttmPQFTUsXTtiHL/sJchPpOjPXc4P4W9a+jwKtv3sfj7j/wIHhyVXxPkyr/1BsG7YtZwxXXe+fnBHjeqR8LMAkw58T99fyQuvVDAVU693NgmtPI+LIXEw/OrbL26Uv7PhZi/pZPyk8J5UKeVKWVPIWMbhUsIFU7k9MKns9Sb/shoyfsgibe8alkw+CGF9EBLdr1JajY5GygoaD1ja/U58d6Zuv5iFCg4TY0X6kPRCGU3NtWPunKDEdTsMf+hbc9VgYYIDbzsI9gnzmVZcjno3Gmx/wGeBJI5iHO/FTWfl0yiElQMbXGzyUHoNHJEthVIoxShqutwvie3tIHAaskv/7YPgYEOR812aXCACTRooEmPft86xDuzZ6bBI3pDXGufcn5R4B4L7IWvcIVLeZLwaUkJYvF3HFswQB5ANw1WE4TFW9ezTcuSqLVy99nf+tiW56bxB16K6gfqxcC6NSf1SZ6oJW/xc0l9Ctluw2yy8pfCsA9mBqsDb4trKUIJ6wIt7WBcR5URxCXENcH2oiBCwBnpnDd0luyCy+i113wUwt/8YrVbhlM2hkyAD3HZOdHcjIgWvv6eC29xg07wTWpYjYS66Gvk0lFB/sFw0uQ2SLaj6VafaUUw6VMhOYNsUo0C2Nu74Fju75w9PspO641HinBLLuxNuve8THk4siTbBIj8VavM4YXVWTwTNmQ0EUAP/d+FEd5ZER8dywVV4GES2vYVBMmPgN9JVf7uVNmKmyzZThDJJZnFmagsp2O3viQ5DDme6y0u11gkq1WQVGlsYh+EM9o+Zl6j2C5uKtWLrZv6g1OAU2VBQ3QkyyI3UnTZYE3G1qwd/OvFtmtgAh82VdnaMzEkyZNJg3PPqfSH6/H/FjJQpfQEd8B8yMc65poVgShpZe4ewPV/TKiWRN+mLlCInRH6p4VG5BUZVxr8E1TG2tJ1KQreb+gMBLX3UEAo6DgEvGNElxXoi1hIS5a1uNizEkAVbKKC6Wmo56/GF74W8YwSAUPerAXVzt+/nSyu/wOhH5djwLO0YhnVJCmicCxj1IUG06anEa1YPl5GpdV3XrPSpj6/CUvPMXZbCrElQ2d1STLpiqO3vgXLgPiqx0t/6C55aJ1XdEq9BnCVY5Gh5SN0Aum9H/nVtqPfzIL5JG8XoZlnmJykjr1e7T/UB2rFjtLSxhYv6qtABF2O26XlrG2k0cdzTe3XeEkyXzkdH+vr2xjNH//SV/FlT7rZlV+g0g2qoLbBK28sEU9B8K6G/BhrPCCKTybXIGxnuBBQ/UW9HC59dlXo3LXlHu2zXsA+JMFk6ir8h3H2ykiUcIcdvvJmiOsDQSG+U5+/iVw2S8XsXXyhi2zu+sraC2LfB/DSuTjtaRZKmGeXAbYAyDtCjzm3uEc61eqiX/W0ovlOC15XO1UEtlHi4vc+2qUZ/RnfPr2lKkxT9dujiV4tTFtwd4G7Ege41fpuvvq7DMaf798RrmMMK4MGPZalLX0wDUQueidUgzmgSKOCnBxpqk76FyYKj3sIMPVKMfQPIbVcWEJXe+bhjU5EeYzms/dDPeIUnw6w41jCUWZzBT5/RP14CzKKG1mIjhgVnJy60kMYvMmPlzvP/cJ35iFkpLC4QrPP83GVmyD/cSIkaIWCnNakWyMSCUkQ1bVPlNVFUigOAAVc/+p4wwi5CswDP+P06uQOqxISej2+Uy9rmPCeNAH9F/EdWz3MkIkTN4Oogy8Iu2y8JJaYuMHTWdZayohgPibfBbFcPTlnEgawIN6Ae98clfcx9707GWZKzuYKRZYgUnre1x9hCr80uruhWRg04YaH6popJWJXXEjdCkSBmZaTD8z3t4mZC9YVmCIfTwC/OZlybEQq888a+YFjhYGdXE9CCBiT/MtOQoQhB/a62AvDW9VwuaHEyFVzyZ39EcK8v/9XEd6k/LntkCAsVK7whWbL5ZixSS5kM+rjQB4WGw3B995b8OXdxCt9wmmqcDuurfGr0tdEv6gUZzUdXaMt7nwLm5cpagbQwFsTbZ/GRBqH1gRBH6ab2JLnmdolCoP9+dbNfXLWfLz5+d8JMmOMh1ncAv6c7OjsA3v+FE+OA21J4Fn0v2z0QIYXgEZK0G3HfNR771WuOHJaJ8cUYsgfQmmpvZoOG00BiM/Qn447Bts9K7Oq8VUDTcaWd/sLVC7JeneSHAtx3WbR79li6SsQGUxaDgj91luRlu0Rhdi55ywraCmxd3tBwS72tQbs8pVo9t6fo1seoSSTbf1SkZ36h3R+1CVfuTw+WamOTy+6/C4kNLFsLjy2n9b/eRngLyZC5P10z8QG39pj9yndpFzJcCXaVQKZMmn+pWH9jVM5FN3mryPWxFLYHWTTtMGLOnPXQcs+v3oeWylQYHYIS7uYy6RtuV580mECGBMmajas5gGYNZNemIIuby6MlVIZCPm9yXfMbXS2K+QRjupxFQNadmBteTA2YSyLul04yo94RmuiizmK0d7LrMRGX0+jeFpDOV9E4AuxGhwz7PTtYsk4f2OX4vqUNa11a+CZH3ZxNHb0K8RUgCbHa1T1J/3ZvhZ/E0gL4xpYd/6Ogz3tdKn1C9sGHrbXGMxyQmxvt1qXIeMi7cpnBoUN0oSs6xVH6Tue2akaz8d501WIHBVHmXiLGCdlLBO+WeRkVLXL/SNtLj9W16RBJKmtT9HN73ef+fAjnl6Gz7SVYbu7FWrb2IjQui+Y6aSO8UB5KAZ1u8OMNGRtXJ/rfypq/P3vxCdOYXqsbNDBBsxdeVF//rNi44M9crxk6UYhNKv8PuWgpx0DUIqVzaDCB3aEViF6saSKfKl727/MFsrwwuDil4CGVUIW8Bp6QbxFNqZuPSro16s6qp/BzeAHs73CvBTU47MZxqse3bPBOfylubFTJehPOUQ/+VS6P0nvQDbuzNj34UGkQll68JvYOQydYZWQfKBOP2QMGaxXV6OSlBGeHtBbF+0Kx9tWcRXY2sAs5q+YpQOESeN2AtHCgx4jeqiqVm04bLWDg+GA2HZJy1wIW+P6+OZI8ZyZi6Wu41pKgnuyNK6OnHi+JwJM7pTJH47Of0A2ITBL7bbsvuJ6g/T42szOwJpHBayYUr2sSiy9fRPj14eQ673XWPGLLrq5iI+cRWUCWs0iZ5fJNxfo2jc6L3WX/pjvA9QbbZWvwSxWHEknDTUX/bvFRCjXvcSwZRXehdazq3INxau398BM00o+NqHemoHqGM1/6Z/y9vtI+ctfYtY0/plvupaKDV8Ml/u89KPeybupuZ8PrPwv4JZRf/MQARSgszbrrovtmPziRXifY/U0OULoM0FOVxl7ZFExqNZ3lSE+v9ngNk0p0/d9aYWTgLCqN+TGIT1tLC3gQNkFXXWtSsfradXDlbmtilzwFv84pS/ZMtNQ4uWOz8MsVaGyBcITBmo/F5Y6wGE1ZuiQdyZ/mow4Wi+XjZixnKdCWkz0qZnwsB0W9PmYwSu57lY6zE9VXxEnVNnxWS5Q7w7Wh+Ael0rH/bhgq+TfnWjEkOPw58hWydxBB7xRXISwAb2ckIr17M+qz6/FO1bdALAbz5iWl6VD+ckL4ck9mUS+YZ4OIGdioAvfl8q3vfgx5KejVKZqysWdSTAxiatewKQeW/KsjBY3WL8Ggkx1f2K+pP4d8Gmon+OpHDmyBwx0VVQkOExSu1yK3yphGaTtEH8+c5op/MwEQ+VmhWcoOorjqouADKLTmPcJl+WcVaKQpusJa7OV9Ane0LEUk0aL8DDLLGb9yncUSo9PVrpjQWjrEddhvWEhCyG9Z5StziGdSYjN/1zPE5dKMjYJvAzhv2+EABPXTRFn6gO+i4+4rREXtGUgNUoDTn/jN7lO8HGaSZLk6Wm3EWxemeLHLoUmb+I3Tfw69jr9q0BpHAKpm+jsKiMubTCWAh1GisPLoRxGbFAMr5U36GdeM5LgeMYsvKxL9rf3OinM1ZhtLSwxP3LDiRNT5CJuKPCqkd1mPIx4CEvk/bDZJU7yVDwfSdBTeSzW8O1tH5LUTorte6W+PNYXzMGlHoqRj2LEzT8v8JbCRCCEZB+2EmBtOK7dgXgOR4yPKi7NBbrqq+VxEbL0NKRTLlVHudLV9Ef9qtkbYMb4gPEkUVJFPgB0u3pvesZpjY8LNVrKQMhamHjQOqJmK5o6BgR8mB/RZQmhVAkMRVEgJXZmGBKSWzwbqHgQ6YGXpPneGrKMKVN6Dus/mQL78pJoO3PEdTkL3bQkjoTr/KMvRtwu6IVnImM2JOQ3MSPGXx/2DrNd1sYLRX7WKRO9mHvv7BqezZV9tSnNh4pLFiUeSUHjx7XB8zFDlJ89PjEOggmugzJS0SMRjj+BbB/7lyFF3IVcn3gQWra/crofMvSOuYSl4BFit8k2a7UGvt0kjfDIHaEcNtZTj5xaoU6ok3cl6nYH3s3y44RqcoatLc/AaZib9MIlC3U5W9Onxb5lM8gLtibNx8Fa1gbX0WQzesAn52bTbIWRccrCz9jSsRPM4Zv3BiOBK6bzslHvWla4myobPDfOSV5Y5X8cY7HZxjWdk8uxEIh4D2i6x+96v/nL1UCIvOuiloCXqH3x32L/gy53FkrvCY0FO8F/RA8fr/jZy+wk1cb296U+g5bdil4URoNk78In7fQOQiFd4IqSnANfPjHC4tOsgOJbZM3Hfjt/dGXclXfMLfTt/hyr+EEXMiAeMAeMLqewOLp25Gw1lJF+9MCmwgsX31bbLUNTsYIYv6twrTgqZPEc6TY8i/Cy9Clrz9odxBaGJnnDOkuo+TmEm2tIjsvMa4k3GwCmm0xf2uGc2mNCIo7zk8QIY/9urse6rQ9wguDaqonepJybfvrUg6MgsetnHIuix6XL7U2vU0Izg4I0UCoJQdTPW6nnpuu1xVxYHqgxR3ty7VkVpU5IFLGVlcnEOCoaMN/xhPYE6vW2pmJkTRo2/9Fxxy3EJ+zNyy+JRNfuKHIngDHu6DMzttaWMyiV9CJi9R2V6J8VtXdMGOUZZZWwMFdRKBK+Ci+nYAoDtQAVtpSuVwWZUfytXdwAug0roc2R9zd8ESMKCTxDr2c6brLVG5tZDbdGjsCdT/UXsQXq6Dw9q/rCF5QnT1g73yMmlle30G99HPoC3ZEnJ982weJDVEN5O6sXYDs5+fm0t4dXes4WIt8irYzqLXComBtu75brEf5INmtpcuTVATipjJBkZJNp+l+7UerRBs/PavZVoYaxZJnOpbtcpTQh5lzVZJmJzbdmHcSqEbw7MlD+6Q6H0dtDtwm5lOHiV+PUshDjhvAlwibDXNyPXbQ3HNsL+EgHEWHRhwS4i/5oYapReFHFP7FmKAp2vWLuYm4vJMaSEEb841TDTHAWdF97pw6yQC1AYfOQu0kECZKBNKWU1OZm9BmOto/LUmcCNWetMBAsDy68i2tOezzbKBtPzeKVlY1Z5bIqL9T/vB0zEVWlLjRDfokJwcybNYZmTOVVDbeuyAAAAAAA" alt="TMDealer">
<span class="brand-name"><span>TM</span>Dealer</span>
</a><div class="nav-caption"><?=md_h($tr['workspace'])?></div><nav class="nav"><a class="active" href="#overview"><span class="nav-icon">▦</span><?=md_h($tr['dashboard'])?></a><?php if($hasManufacturerAccess):?><a href="#products"><span class="nav-icon">▣</span><?=md_h($tr['products'])?></a><a href="#add-product"><span class="nav-icon">＋</span><?=md_h($tr['add'])?></a><a href="#codes"><span class="nav-icon">▤</span><?=md_h($tr['codes'])?></a><?php endif;?><a href="#business-profiles"><span class="nav-icon">▧</span><?=md_h($tr['business_profiles'])?></a><a href="#account-settings"><span class="nav-icon">⚙</span><?=md_h($tr['settings'])?></a></nav><div class="sidebar-bottom">TMDealer<br>Product authenticity platform</div></aside><header class="topbar"><div class="actions"><div class="top-user"><span class="top-avatar"><?=md_h(mb_strtoupper(mb_substr((string)$user['full_name'],0,1)))?></span><span><?=md_h($user['full_name'])?></span></div><a class="btn secondary" href="/"><?=md_h($tr['home'])?></a><select class="lang" aria-label="<?=md_h($tr['language'])?>" onchange="location.href='/dashboard?lang='+this.value"><option value="en" <?=$lang==='en'?'selected':''?>>English</option><option value="ru" <?=$lang==='ru'?'selected':''?>>Русский</option><option value="tk" <?=$lang==='tk'?'selected':''?>>Türkmençe</option></select><form method="post" action="/logout"><input type="hidden" name="csrf_token" value="<?=md_h($csrf)?>"><button class="logout" type="submit"><?=md_h($tr['logout'])?></button></form></div></header>
<main><section class="dashboard-view <?=$editProduct ? '' : 'is-active'?>" id="overview">
<div class="dashboard-hero">
  <div class="hero-copy">
    <span class="hero-eyebrow"><span class="hero-dot"></span> <?= $lang==='ru' ? 'TMDEALER · ПОДЛИННОСТЬ ТОВАРОВ' : ($lang==='tk' ? 'TMDEALER · HARYTLARYŇ HAKYKYLYGY' : 'TMDEALER · PRODUCT AUTHENTICITY') ?></span>
    <h1><?=md_h($tr['welcome'])?>, <?=md_h($user['full_name'])?>!</h1>
    <p><?=md_h($company['company_name'] !== '' ? $company['company_name'] : $tr['subtitle'])?></p>
    <div class="hero-foot"><span class="hero-role"><?=md_h($hasManufacturerAccess ? ($activeProfile['profile_type']==='dealer' ? $tr['role_dealer'] : $tr['role_manufacturer']) : $tr['role_account'])?></span><span class="hero-status"><i></i> <?= $hasManufacturerAccess ? ($lang==='ru' ? 'Подтверждённый бизнес-профиль' : ($lang==='tk' ? 'Tassyklanan iş profili' : 'Verified business profile')) : ($lang==='ru' ? 'Личный кабинет' : ($lang==='tk' ? 'Şahsy hasap' : 'Account workspace')) ?></span><span class="hero-caption"><?= $lang==='ru' ? 'Удобное управление подлинностью продукции' : ($lang==='tk' ? 'Harytlaryň hakyk ylygyny dolandyrmagyň amatly usuly' : 'A smarter way to manage product authenticity') ?></span></div>
  </div>
  <div class="dashboard-scene" aria-hidden="true"><img src="/assets/dashboard-hero.webp" alt="" fetchpriority="high"></div>
</div>
<?php if($hasManufacturerAccess):?><div class="stats-heading"><span><?= $lang==='ru' ? 'ВАШ КАБИНЕТ' : ($lang==='tk' ? 'SIZIŇ PANELIŇIZ' : 'YOUR WORKSPACE') ?></span><h2><?= $lang==='ru' ? 'Обзор компании' : ($lang==='tk' ? 'Kompaniýa syny' : 'Business overview') ?></h2></div><div class="cards">
<div class="card"><?= $lang==='ru' ? 'Всего товаров' : ($lang==='tk' ? 'Harytlaryň jemi' : 'Total products') ?><strong><?=$productStats['total']?></strong></div>
<div class="card"><?= $lang==='ru' ? 'Опубликовано' : ($lang==='tk' ? 'Neşir edildi' : 'Published') ?><strong><?=$productStats['published']?></strong></div>
<div class="card"><?= $lang==='ru' ? 'На проверке' : ($lang==='tk' ? 'Barlagda' : 'Pending review') ?><strong><?=$productStats['pending']?></strong></div>
<div class="card"><?= $lang==='ru' ? 'Отклонено' : ($lang==='tk' ? 'Ret edildi' : 'Rejected') ?><strong><?=$productStats['rejected']?></strong></div>
<div class="card"><?= $lang==='ru' ? 'Маркировочные единицы' : ($lang==='tk' ? 'Bellikleriň sany' : 'Production labels') ?><strong><?=$productStats['labels']?></strong></div>
<div class="card"><?= $lang==='ru' ? 'Проверки подлинности' : ($lang==='tk' ? 'Hakykylyk barlaglary' : 'Authenticity checks') ?><strong><?=$checks?></strong></div>
</div><div class="company-strip"><span class="company-icon">✓</span><div><strong><?=md_h($company['company_name'])?></strong><small><?= $lang==='ru' ? 'Активный подтверждённый профиль · Обзор товаров, зарегистрированных в этом профиле' : ($lang==='tk' ? 'Işjeň tassyklanan profil · Şu profilde hasaba alnan harytlaryň syny' : 'Active approved business profile · Overview of products registered under this profile') ?></small></div></div>
<div class="overview-lower">
  <section class="overview-panel"><h2><span class="panel-mark">◇</span><?= $lang==='ru' ? 'Последние товары' : ($lang==='tk' ? 'Soňky harytlar' : 'Recent products') ?></h2>
    <div class="recent-list"><?php if(!$products):?><p class="muted"><?=md_h($tr['no_products'])?></p><?php else:foreach(array_slice($products,0,4) as $recent):?>
      <div class="recent-item"><div><span class="recent-name"><?=md_h($recent['product_name'])?></span><small class="recent-meta"><?=md_h($recent['model'] ?: ('#'.(int)$recent['id']))?> · <?=md_h(date('d M Y',strtotime((string)$recent['created_at'])))?></small></div><span class="recent-status <?=md_h($recent['status'])?>"><?=md_h($tr[$recent['status']]??ucfirst((string)$recent['status']))?></span></div>
    <?php endforeach;endif;?></div>
  </section>
  <section class="overview-panel"><h2><span class="panel-mark">↯</span><?= $lang==='ru' ? 'Быстрые действия' : ($lang==='tk' ? 'Çalt hereketler' : 'Quick actions') ?></h2>
    <div class="quick-grid">
      <a class="quick-action" href="#add-product" data-dashboard-action><span>＋</span><?=md_h($tr['add'])?></a>
      <a class="quick-action" href="#codes" data-dashboard-action><span>▦</span><?=md_h($tr['codes'])?></a>
      <a class="quick-action" href="#business-profiles" data-dashboard-action><span>◇</span><?= $lang==='ru' ? 'Бизнес-профили' : ($lang==='tk' ? 'Iş profilleri' : 'Business profiles') ?></a>
      <a class="quick-action" href="#account-settings" data-dashboard-action><span>⚙</span><?=md_h($tr['settings'])?></a>
    </div>
  </section>
</div><?php else:?><div class="panel"><h2>Welcome to TMDealer</h2><p class="muted">Your business profile is not yet approved. You can manage your account and submit or track business profile applications below.</p></div><?php endif;?>
<?php if($message!==''):?><div class="message <?=md_h($messageType)?>"><?=md_h($tr[$message]??$tr['error'])?></div><?php endif;?>
</section><?php if($editProduct):?><section class="panel dashboard-view is-active" id="edit-product"><h2><?=md_h($tr['edit_title'])?> #<?=(int)$editProduct['id']?></h2><form method="post" enctype="multipart/form-data" action="/dashboard"><input type="hidden" name="csrf_token" value="<?=md_h($csrf)?>"><input type="hidden" name="action" value="edit_product"><input type="hidden" name="product_id" value="<?=(int)$editProduct['id']?>"><div class="formgrid"><label class="field"><span><?=md_h($tr['name'])?> *</span><input name="product_name" maxlength="255" required value="<?=md_h($editProduct['product_name'])?>"></label><label class="field"><span><?=md_h($tr['model'])?></span><input name="model" maxlength="150" value="<?=md_h($editProduct['model'])?>"></label><label class="field"><span><?=md_h($tr['category'])?> *</span><select name="category_id" required><?php foreach($categories as $cat):?><option value="<?=(int)$cat['id']?>" <?=((int)$cat['id']===(int)$editProduct['category_id'])?'selected':''?>><?=md_h($cat['category_name'])?></option><?php endforeach;?></select></label><label class="field"><span><?=md_h($tr['origin'])?></span><input name="country_of_origin" maxlength="100" value="<?=md_h($editProduct['country_of_origin'])?>"></label><label class="field full"><span><?=md_h($tr['description'])?></span><textarea name="description"><?=md_h($editProduct['description'])?></textarea></label><div class="field full"><span><?=md_h($tr['images'])?></span><div class="image-grid"><?php foreach($editImages as $im):?><label class="image-item"><img src="/<?=md_h($im['image_path'])?>" alt=""><span><input type="radio" name="primary_image_id" value="<?=(int)$im['id']?>" <?=$im['is_primary']?'checked':''?>> <?=md_h($tr['primary'])?></span><span><input type="checkbox" name="delete_image_ids[]" value="<?=(int)$im['id']?>"> <?=md_h($tr['delete_image'])?></span></label><?php endforeach;?></div><input type="file" name="product_images[]" accept="image/jpeg,image/png,image/webp" multiple><small class="note"><?=md_h($tr['images_help'])?></small><div class="preview" data-preview></div></div></div><button type="submit" style="margin-top:15px"><?=md_h($tr['update'])?></button> <a class="btn secondary" href="/dashboard">×</a></form></section><?php endif;?>
<?php if($hasManufacturerAccess):?><section class="panel add-panel dashboard-view" id="add-product"><details><summary><?=md_h($tr['add'])?></summary><form method="post" enctype="multipart/form-data" action="/dashboard"><input type="hidden" name="csrf_token" value="<?=md_h($csrf)?>"><input type="hidden" name="action" value="add_product"><div class="formgrid"><label class="field"><span><?=md_h($tr['name'])?> *</span><input name="product_name" maxlength="255" required></label><label class="field"><span><?=md_h($tr['model'])?></span><input name="model" maxlength="150"></label><label class="field"><span><?=md_h($tr['category'])?> *</span><select name="category_id" required><option value="">—</option><?php foreach($categories as $cat):?><option value="<?= (int)$cat['id']?>"><?=md_h($cat['category_name'])?></option><?php endforeach;?></select></label><label class="field"><span><?=md_h($tr['origin'])?></span><input name="country_of_origin" maxlength="100" value="Turkmenistan"></label><label class="field"><span><?=md_h($tr['barcode'])?></span><input name="barcode" maxlength="255"></label><label class="field"><span><?=md_h($tr['batch_qty'])?> *</span><input type="number" name="initial_batch_quantity" min="1" max="1000000" step="1" required></label><label class="field full"><span><?=md_h($tr['description'])?></span><textarea name="description"></textarea></label><div class="field full"><span><?=md_h($tr['images'])?></span><input type="file" name="product_images[]" accept="image/jpeg,image/png,image/webp" multiple><small class="note"><?=md_h($tr['images_help'])?></small><div class="preview" data-preview></div></div></div><button type="submit" style="margin-top:15px"><?=md_h($tr['save'])?></button><p class="note"><?=md_h($tr['review_note'])?></p></form></details></section>
<section class="panel dashboard-view" id="products"><h2><?=md_h($tr['products'])?></h2><div class="tablewrap"><table><thead><tr><th>ID</th><th><?=md_h($tr['product'])?></th><th><?=md_h($tr['model'])?></th><th><?=md_h($tr['batch_qty'])?></th><th><?=md_h($tr['status'])?></th><th><?=md_h($tr['created'])?></th><th><?=md_h($tr['edit'])?></th></tr></thead><tbody><?php if(!$products):?><tr><td colspan="7"><?=md_h($tr['no_products'])?></td></tr><?php else:foreach($products as $p):?><tr><td><?=(int)$p['id']?></td><td><?=md_h($p['product_name'])?></td><td><?=md_h($p['model'])?></td><td><?=(int)$p['label_quantity']?> (QR: <?=(int)$p['qr_count']?>)</td><td><span class="badge"><?=md_h($tr[$p['status']]??$p['status'])?></span></td><td><?=md_h($p['created_at'])?></td><td><?php if(in_array($p['status'],['draft','pending','rejected'],true)):?><a class="btn small" href="/dashboard?edit=<?=(int)$p['id']?>"><?=md_h($tr['edit'])?></a><?php endif;?>
<?php if($p['status']==='published'):?><form method="post" style="display:flex;gap:5px;align-items:center;margin-top:7px"><input type="hidden" name="csrf_token" value="<?=md_h($csrf)?>"><input type="hidden" name="action" value="add_production_batch"><input type="hidden" name="product_id" value="<?=(int)$p['id']?>"><input type="number" name="production_quantity" min="1" max="1000000" placeholder="New batch qty" required style="width:110px;padding:7px;border:1px solid #d0d5dd;border-radius:6px"><button class="btn small" type="submit">Request batch</button></form><?php endif;?> </td></tr><?php endforeach;endif;?></tbody></table></div></section>
<section class="panel dashboard-view" id="codes"><h2>Product codes</h2><p class="note">QR labels are generated and printed only by TMDealer. Manufacturers cannot download or reproduce QR codes. This list shows only non-QR codes such as barcodes.</p><div class="tablewrap"><table><thead><tr><th><?=md_h($tr['product'])?></th><th><?=md_h($tr['type'])?></th><th><?=md_h($tr['code'])?></th><th><?=md_h($tr['created'])?></th></tr></thead><tbody><?php if(!$codes):?><tr><td colspan="4"><?=md_h($tr['no_codes'])?></td></tr><?php else:foreach($codes as $c):?><tr><td><?=md_h($c['product_name'])?></td><td><?=md_h($c['code_type'])?></td><td><?=md_h($c['code_value'])?></td><td><?=md_h($c['created_at'])?></td></tr><?php endforeach;endif;?></tbody></table></div></section>
<?php endif;?>
<section class="panel dashboard-view" id="business-profiles">
<h2>Business Profiles</h2>
<?php if($businessNotice!==''):?><div class="message success"><?=md_h($businessNotice)?></div><?php endif;?>
<?php if($businessError!==''):?><div class="message error"><?=md_h($businessError)?></div><?php endif;?>
<?php
$bpq=$businessPdo->prepare("SELECT bp.*,m.company_name AS brand_name FROM business_profiles bp LEFT JOIN manufacturers m ON m.id=bp.manufacturer_id WHERE bp.user_id=:uid ORDER BY bp.is_default DESC,bp.id DESC");
$bpq->execute(['uid'=>(int)$user['id']]); $myBusinessProfiles=$bpq->fetchAll(PDO::FETCH_ASSOC);
$brands=$businessPdo->query("SELECT id,company_name FROM manufacturers WHERE status='approved' ORDER BY company_name")->fetchAll(PDO::FETCH_ASSOC);
$activeBusinessId=(int)($_SESSION['active_business_profile_id']??0);
?>
<?php if($myBusinessProfiles):?>
<div class="profile-list">
<?php foreach($myBusinessProfiles as $bp):?>
<div class="profile-row"><div><strong><?=md_h(ucfirst(str_replace('_',' ',$bp['profile_type'])))?> — <?=md_h($bp['company_name'])?></strong><small>Status: <?=md_h($bp['status'])?><?=!empty($bp['brand_name'])?' · Brand: '.md_h($bp['brand_name']):''?><?=!empty($bp['rejection_reason'])?' · '.md_h($bp['rejection_reason']):''?></small></div>
<?php if($bp['status']==='approved' && $bp['profile_type']==='dealer'):?><form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?=md_h($csrf)?>"><input type="hidden" name="action" value="select_business_profile"><input type="hidden" name="profile_id" value="<?=(int)$bp['id']?>"><?php if($activeBusinessId===(int)$bp['id']):?><span class="badge">Active</span><?php else:?><button class="btn small" type="submit">Switch profile</button><?php endif;?></form><?php elseif($bp['status']==='approved'):?><span class="badge">Approved</span><?php endif;?></div>
<?php endforeach;?></div>
<?php else:?><p class="muted">No business profiles yet.</p><?php endif;?>
<details style="margin-top:18px"><summary style="cursor:pointer;font-weight:650">Apply for a new business profile</summary>
<form method="post" class="section-grid" style="margin-top:16px">
<input type="hidden" name="csrf_token" value="<?=md_h($csrf)?>"><input type="hidden" name="action" value="apply_business_profile">
<label>Profile type<select name="profile_type" id="business-profile-type" required><option value="manufacturer">Manufacturer — brand owner</option><option value="dealer">Dealer — brand dealer</option><option value="retail_seller">Retail Seller — retail store</option></select></label>
<label>Company / store name<input name="company_name" maxlength="200" required></label>
<div id="dealer-brand-field" class="full" hidden><label>Brand application mode<select name="brand_mode" id="dealer-brand-mode"><option value="existing">Select existing brand</option><option value="new">Apply for a new brand</option></select></label>
<div id="existing-brand-fields"><label>Existing brand<select name="manufacturer_id"><option value="">Select brand</option><?php foreach($brands as $brand):?><option value="<?=(int)$brand['id']?>"><?=md_h($brand['company_name'])?></option><?php endforeach;?></select></label></div>
<div id="new-brand-fields" hidden><div class="section-grid"><label>New brand name<input name="new_brand_name" maxlength="200"></label><label>Brand registration number<input name="new_brand_registration_number" maxlength="100"></label><label>Brand tax number<input name="new_brand_tax_number" maxlength="50"></label><label>Brand country<input name="new_brand_country" value="Turkmenistan" maxlength="100"></label><label>Brand address<input name="new_brand_address" maxlength="255"></label><label>Brand contact person<input name="new_brand_contact_person" maxlength="150"></label><label>Brand email<input type="email" name="new_brand_email"></label><label>Brand phone<input name="new_brand_phone" maxlength="30"></label></div></div></div>
<div id="manufacturer-fields"><label>Registration number<input name="registration_number" maxlength="100"></label><label>Tax number<input name="tax_number" maxlength="50"></label></div>
<label>Country<input name="country" value="Turkmenistan" maxlength="100"></label><label>Company address<input name="address" maxlength="255"></label><label>Contact person<input name="contact_person" value="<?=md_h($user['full_name'])?>" maxlength="150"></label><label>Company email<input type="email" name="company_email" value="<?=md_h($user['email'])?>"></label><label>Company phone<input name="company_phone" value="<?=md_h($user['phone'])?>" maxlength="30"></label>
<div class="full"><button type="submit">Submit application</button></div>
</form></details></section>
<section class="panel dashboard-view" id="account-settings"><h2>Account Settings</h2>
<?php if($accountMessage!==''):?><div class="message <?=md_h($accountMessageType)?>"><?=md_h(match ($accountMessage) { 'csrf' => 'Security token invalid. Refresh the page.', 'profile_saved' => 'Profile updated.', 'password_saved' => 'Password changed successfully.', 'email_code_sent' => 'Verification code sent to the new email address.', 'email_saved' => 'Email address updated.', 'invalid_profile' => 'Enter a valid name and phone number.', 'wrong_password' => 'Current password is incorrect.', 'password_policy' => 'Password must be at least 12 characters and match confirmation.', 'invalid_email' => 'Enter a valid email address.', 'email_exists' => 'This email is already in use.', 'invalid_email_code' => 'Verification code is invalid or expired.', default => 'Could not update settings.' })?></div><?php endif;?>
<div class="section-grid">
<form method="post"><input type="hidden" name="csrf_token" value="<?=md_h($csrf)?>"><input type="hidden" name="action" value="update_profile"><label>Full name<input name="full_name" maxlength="150" required value="<?=md_h($user['full_name'])?>"></label><label>Phone<input name="phone" type="tel" maxlength="40" value="<?=md_h($user['phone'])?>"></label><button type="submit">Save profile</button></form>
<form method="post"><input type="hidden" name="csrf_token" value="<?=md_h($csrf)?>"><input type="hidden" name="action" value="change_password"><h3>Change password</h3><label>Current password<input type="password" name="current_password" autocomplete="current-password" required></label><label>New password (min. 12 characters)<input type="password" name="new_password" minlength="12" autocomplete="new-password" required></label><label>Confirm new password<input type="password" name="confirm_password" minlength="12" autocomplete="new-password" required></label><button type="submit">Change password</button></form>
<form method="post"><input type="hidden" name="csrf_token" value="<?=md_h($csrf)?>"><input type="hidden" name="action" value="request_email_change"><h3>Change email</h3><label>New email address<input type="email" name="new_email" required autocomplete="email"></label><button type="submit">Send verification code</button></form>
<form method="post"><input type="hidden" name="csrf_token" value="<?=md_h($csrf)?>"><input type="hidden" name="action" value="confirm_email_change"><label>Email verification code<input name="email_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></label><button type="submit">Confirm email change</button></form>
</div></section>
</main><script>
document.querySelectorAll('input[type="file"][name="product_images[]"]').forEach(function(input){
 input.addEventListener('change',function(){
  const box=input.parentElement.querySelector('[data-preview]'); if(!box)return; box.innerHTML='';
  Array.from(input.files).forEach(function(file){
   if(!/^image\\/(jpeg|png|webp)$/.test(file.type))return;
   const img=document.createElement('img'); img.alt=file.name; img.src=URL.createObjectURL(file); box.appendChild(img);
  });
 });
});
</script><script>
(function(){const type=document.getElementById('business-profile-type'),brand=document.getElementById('dealer-brand-field'),mf=document.getElementById('manufacturer-fields'),mode=document.getElementById('dealer-brand-mode'),existing=document.getElementById('existing-brand-fields'),fresh=document.getElementById('new-brand-fields');if(!type)return;function sync(){const dealer=type.value==='dealer',isNew=dealer&&mode.value==='new';brand.hidden=!dealer;mf.hidden=type.value!=='manufacturer';const sel=existing.querySelector('[name=manufacturer_id]');existing.hidden=!dealer||isNew;fresh.hidden=!isNew;sel.required=dealer&&!isNew;fresh.querySelector('[name=new_brand_name]').required=isNew;fresh.querySelector('[name=new_brand_registration_number]').required=isNew;mf.querySelector('[name=registration_number]').required=type.value==='manufacturer';}type.addEventListener('change',sync);mode.addEventListener('change',sync);sync();})();
(function(){
 const links=[...document.querySelectorAll('.nav a[href^="#"]')];
 const quickLinks=[...document.querySelectorAll('[data-dashboard-action][href^=\"#\"]')];
 const views=[...document.querySelectorAll('main > .dashboard-view, main > section.dashboard-view')];
 function showView(id,updateUrl){
   let target=document.getElementById(id);
   if(!target || !target.classList.contains('dashboard-view')) target=document.getElementById('overview');
   views.forEach(view=>{view.classList.toggle('is-active',view===target);});
   links.forEach(link=>link.classList.toggle('active',link.getAttribute('href')==='#'+target.id));
   if(updateUrl) history.replaceState(null,'','#'+target.id);
   window.scrollTo({top:0,behavior:'auto'});
 }
 links.forEach(link=>link.addEventListener('click',event=>{
   event.preventDefault();
   showView(link.getAttribute('href').slice(1),true);
 }));
 quickLinks.forEach(link=>link.addEventListener('click',event=>{
   event.preventDefault();
   showView(link.getAttribute('href').slice(1),true);
 }));
 const initial=location.hash ? location.hash.slice(1) : (document.getElementById('edit-product') ? 'edit-product' : 'overview');
 showView(initial,false);
})();
</script></body></html>
