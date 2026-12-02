<?php
declare(strict_types=1);

session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once '/var/www/tmdealer/app/auth.php';

function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirectAdmin(string $url = '/admin'): never {
    header('Location: ' . $url, true, 303);
    exit;
}

function csrf(): string {
    if (empty($_SESSION['admin_csrf'])) {
        $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['admin_csrf'];
}

function checkCsrf(): void {
    if (
        !is_string($_POST['csrf'] ?? null) ||
        !isset($_SESSION['admin_csrf']) ||
        !hash_equals($_SESSION['admin_csrf'], $_POST['csrf'])
    ) {
        http_response_code(400);
        exit('Invalid request token. Reload the page.');
    }
}

function audit(
    PDO $pdo,
    int $actor,
    string $action,
    string $type,
    ?int $entityId,
    ?array $old = null,
    ?array $new = null
): void {
    $stmt = $pdo->prepare(
        "INSERT INTO audit_logs
            (user_id, action, entity_type, entity_id, old_values,
             new_values, ip_address, user_agent, created_at)
         VALUES
            (:uid, :action, :type, :eid, :old, :new, :ip, :ua, NOW())"
    );

    $stmt->execute([
        'uid' => $actor,
        'action' => $action,
        'type' => $type,
        'eid' => $entityId,
        'old' => $old === null ? null : json_encode($old, JSON_UNESCAPED_UNICODE),
        'new' => $new === null ? null : json_encode($new, JSON_UNESCAPED_UNICODE),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
        'ua' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500)
    ]);
}

$pdo = tm_db();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$err = '';
$ok = '';

/* LOGIN */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    checkCsrf();

    $q = $pdo->prepare(
        "SELECT id, full_name, password_hash, role, status
         FROM users WHERE username = :u LIMIT 1"
    );
    $q->execute(['u' => trim((string)($_POST['username'] ?? ''))]);
    $u = $q->fetch(PDO::FETCH_ASSOC);

    if (
        $u &&
        $u['role'] === 'admin' &&
        $u['status'] === 'active' &&
        password_verify((string)($_POST['password'] ?? ''), $u['password_hash'])
    ) {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int)$u['id'];
        $_SESSION['admin_name'] = $u['full_name'];
        $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));

        $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = :id")
            ->execute(['id' => $u['id']]);

        redirectAdmin();
    }

    $err = 'Неверный логин или пароль либо учётная запись неактивна.';
}

/* LOGIN SCREEN */
if (empty($_SESSION['admin_id'])) {
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>TMDealer — Вход администратора</title>
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f1f5f9;font-family:Arial;color:#172033}
.card{width:min(420px,calc(100% - 30px));background:white;padding:32px;border:1px solid #e2e8f0;border-radius:14px}
h1{color:#123c60;margin:0 0 8px}
.muted{color:#64748b;font-size:14px;margin-bottom:22px}
label{display:block;font-size:13px;font-weight:bold;margin:15px 0 6px}
input{width:100%;padding:12px;border:1px solid #cbd5e1;border-radius:7px}
button{width:100%;margin-top:22px;padding:13px;background:#123c60;color:white;border:0;border-radius:7px;font-weight:bold;cursor:pointer}
.err{background:#fee2e2;color:#991b1b;padding:11px;border-radius:7px;margin:14px 0}
</style>
</head>
<body>
<main class="card">
<h1>TMDealer</h1>
<div class="muted">Вход в административную панель</div>
<?php if ($err): ?><div class="err"><?=h($err)?></div><?php endif; ?>
<form method="post">
<input type="hidden" name="csrf" value="<?=h(csrf())?>">
<input type="hidden" name="action" value="login">
<label>Логин</label>
<input name="username" maxlength="50" autocomplete="username" required>
<label>Пароль</label>
<input type="password" name="password" autocomplete="current-password" required>
<button>Войти</button>
</form>
</main>
</body>
</html>
<?php
exit;
}

/* VERIFY ADMIN */
$a = $pdo->prepare(
    "SELECT id, full_name, role, status
     FROM users WHERE id = :id LIMIT 1"
);
$a->execute(['id' => (int)$_SESSION['admin_id']]);
$admin = $a->fetch(PDO::FETCH_ASSOC);

if (!$admin || $admin['role'] !== 'admin' || $admin['status'] !== 'active') {
    $_SESSION = [];
    session_regenerate_id(true);
    redirectAdmin('/');
}


$adminId = (int)$admin['id'];

/* QR images are embedded in the one-time print sheet; no repeat image endpoint. */
/* LOGOUT */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logout') {
    checkCsrf();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }

    session_destroy();
    redirectAdmin('/');
}



/* MULTILINGUAL PRODUCT CATEGORY MANAGEMENT */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string)($_POST['action'] ?? ''), ['save_category','toggle_category'], true)) {
    checkCsrf();
    try {
        $action = (string)$_POST['action'];
        if ($action === 'toggle_category') {
            $id = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || $id < 1) throw new RuntimeException('Некорректный ID категории.');
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT id,status FROM categories WHERE id=:id FOR UPDATE");
            $st->execute(['id'=>$id]);
            $category = $st->fetch(PDO::FETCH_ASSOC);
            if (!$category) throw new RuntimeException('Категория не найдена.');
            $newStatus = $category['status'] === 'active' ? 'inactive' : 'active';
            $pdo->prepare("UPDATE categories SET status=:status WHERE id=:id")->execute(['status'=>$newStatus,'id'=>$id]);
            audit($pdo,$adminId,'category_status_changed','category',(int)$id,['status'=>$category['status']],['status'=>$newStatus]);
            $pdo->commit();
            $ok = $newStatus === 'active' ? 'Категория активирована.' : 'Категория отключена.';
        } else {
            $id = (int)($_POST['category_id'] ?? 0);
            $nameEn = trim((string)($_POST['name_en'] ?? ''));
            $nameRu = trim((string)($_POST['name_ru'] ?? ''));
            $nameTk = trim((string)($_POST['name_tk'] ?? ''));
            $slug = strtolower(trim((string)($_POST['slug'] ?? '')));
            $parentId = (int)($_POST['parent_id'] ?? 0);
            if ($nameEn === '' || $nameRu === '' || $nameTk === '') throw new RuntimeException('Заполните названия категории на всех трёх языках.');
            if (mb_strlen($nameEn)>200 || mb_strlen($nameRu)>200 || mb_strlen($nameTk)>200) throw new RuntimeException('Название категории не должно превышать 200 символов.');
            if ($slug === '') {
                $ascii = iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$nameEn);
                $slug = trim((string)preg_replace('/[^a-z0-9]+/','-',strtolower($ascii === false ? $nameEn : $ascii)), '-');
            }
            if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || strlen($slug)>200) throw new RuntimeException('Некорректный slug категории.');
            if ($id > 0 && $parentId === $id) throw new RuntimeException('Категория не может быть родителем самой себе.');
            $pdo->beginTransaction();
            if ($parentId > 0) {
                $st=$pdo->prepare("SELECT id FROM categories WHERE id=:id AND status='active' LIMIT 1 FOR UPDATE");
                $st->execute(['id'=>$parentId]);
                if (!$st->fetchColumn()) throw new RuntimeException('Родительская категория не найдена или отключена.');
                if ($id > 0) {
                    $st=$pdo->prepare("WITH RECURSIVE descendants AS (SELECT id FROM categories WHERE parent_id=:id UNION ALL SELECT c.id FROM categories c JOIN descendants d ON c.parent_id=d.id) SELECT id FROM descendants WHERE id=:parent LIMIT 1");
                    $st->execute(['id'=>$id,'parent'=>$parentId]);
                    if ($st->fetchColumn()) throw new RuntimeException('Нельзя переместить категорию внутрь её подкатегории.');
                }
            }
            if ($id > 0) {
                $st=$pdo->prepare("SELECT id FROM categories WHERE id=:id FOR UPDATE");
                $st->execute(['id'=>$id]);
                if (!$st->fetchColumn()) throw new RuntimeException('Категория не найдена.');
                $pdo->prepare("UPDATE categories SET category_name=:name,slug=:slug,parent_id=:parent WHERE id=:id")
                    ->execute(['name'=>$nameEn,'slug'=>$slug,'parent'=>$parentId ?: null,'id'=>$id]);
                $categoryId=$id;
            } else {
                $pdo->prepare("INSERT INTO categories (category_name,slug,parent_id,status) VALUES (:name,:slug,:parent,'active')")
                    ->execute(['name'=>$nameEn,'slug'=>$slug,'parent'=>$parentId ?: null]);
                $categoryId=(int)$pdo->lastInsertId();
            }
            $upsert=$pdo->prepare("INSERT INTO category_translations (category_id,language_code,category_name) VALUES (:id,:lang,:name) ON DUPLICATE KEY UPDATE category_name=VALUES(category_name)");
            foreach (['en'=>$nameEn,'ru'=>$nameRu,'tk'=>$nameTk] as $language=>$name) {
                $upsert->execute(['id'=>$categoryId,'lang'=>$language,'name'=>$name]);
            }
            audit($pdo,$adminId,$id>0?'category_updated':'category_created','category',$categoryId,null,['name_en'=>$nameEn,'name_ru'=>$nameRu,'name_tk'=>$nameTk,'parent_id'=>$parentId ?: null,'slug'=>$slug]);
            $pdo->commit();
            $ok = $id>0 ? 'Категория обновлена.' : 'Категория добавлена.';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = $e instanceof RuntimeException ? $e->getMessage() : 'Не удалось сохранить категорию. Проверьте slug и попробуйте снова.';
        if (!($e instanceof RuntimeException)) error_log('TMDealer category management: '.$e->getMessage());
    }
}

/* BUSINESS PROFILE APPLICATIONS: Manufacturer, Dealer and Retail Seller */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['approve_business_application','reject_business_application'], true)) {
    checkCsrf();
    $applicationId = filter_var($_POST['application_id'] ?? null, FILTER_VALIDATE_INT);
    $decision = (string)$_POST['action'];
    $reason = trim((string)($_POST['review_comment'] ?? ''));
    try {
        if (!$applicationId || $applicationId < 1) throw new RuntimeException('Некорректный ID заявки.');
        if ($decision === 'reject_business_application' && $reason === '') throw new RuntimeException('Укажите причину отклонения.');
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT ba.*,bp.user_id AS profile_user_id,bp.profile_type,bp.company_name,bp.registration_number,bp.tax_number,bp.country,bp.address,bp.contact_person,bp.email,bp.phone,bp.status AS profile_status FROM business_applications ba JOIN business_profiles bp ON bp.id=ba.profile_id WHERE ba.id=:id FOR UPDATE");
        $st->execute(['id'=>$applicationId]); $app = $st->fetch(PDO::FETCH_ASSOC);
        if (!$app || $app['status'] !== 'pending' || $app['profile_status'] !== 'pending') throw new RuntimeException('Заявка не найдена или уже обработана.');
        if ($decision === 'approve_business_application') {
            $lockUser=$pdo->prepare("SELECT id,manufacturer_id FROM users WHERE id=:uid FOR UPDATE");
            $lockUser->execute(['uid'=>$app['applicant_user_id']]);
            $lockedUser=$lockUser->fetch(PDO::FETCH_ASSOC);
            if (!$lockedUser) throw new RuntimeException('Аккаунт заявителя не найден.');
            $brandId = $app['manufacturer_id'] !== null ? (int)$app['manufacturer_id'] : null;

            // Additional dealer brand profiles must retain the company's canonical details.
            $dealerCompany = null;
            if ($app['profile_type'] === 'dealer') {
                $companyStmt = $pdo->prepare(
                    "SELECT company_name,registration_number,tax_number,country,address,contact_person,email,phone
                     FROM business_profiles
                     WHERE user_id=:uid AND profile_type='dealer' AND status='approved' AND id<>:pid
                     ORDER BY id ASC LIMIT 1 FOR UPDATE"
                );
                $companyStmt->execute(['uid'=>$app['applicant_user_id'],'pid'=>$app['profile_id']]);
                $dealerCompany = $companyStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            }

            if (in_array($app['profile_type'],['manufacturer','dealer'],true)) {
                $opposite=$app['profile_type']==='manufacturer'?'dealer':'manufacturer';
                $check=$pdo->prepare("SELECT id FROM business_profiles WHERE user_id=:uid AND profile_type=:opposite AND status IN ('pending','approved','suspended') AND id<>:pid LIMIT 1");
                $check->execute(['uid'=>$app['applicant_user_id'],'opposite'=>$opposite,'pid'=>$app['profile_id']]);
                if ($check->fetchColumn()) throw new RuntimeException('Нельзя одобрить заявку: у пользователя уже есть несовместимый профиль Manufacturer/Dealer.');
            }

            if ($app['profile_type'] === 'manufacturer') {
                $check=$pdo->prepare("SELECT id FROM business_profiles WHERE user_id=:uid AND profile_type='manufacturer' AND status IN ('pending','approved','suspended') AND id<>:pid LIMIT 1");
                $check->execute(['uid'=>$app['applicant_user_id'],'pid'=>$app['profile_id']]);
                if ($check->fetchColumn() || !empty($lockedUser['manufacturer_id'])) throw new RuntimeException('У пользователя уже зарегистрирован бренд Manufacturer. Второй бренд запрещён.');
                if (!$app['registration_number']) throw new RuntimeException('Для Manufacturer не указан регистрационный номер.');
                $st = $pdo->prepare("SELECT id FROM manufacturers WHERE registration_number=:r LIMIT 1");
                $st->execute(['r'=>$app['registration_number']]);
                if ($st->fetchColumn()) throw new RuntimeException('Этот регистрационный номер уже используется.');
                $ins = $pdo->prepare("INSERT INTO manufacturers (applicant_user_id,company_name,registration_number,tax_number,country,address,contact_person,email,phone,status,reviewed_by,reviewed_at) VALUES (:uid,:company,:reg,:tax,:country,:address,:contact,:email,:phone,'approved',:admin,NOW())");
                $ins->execute(['uid'=>$app['applicant_user_id'],'company'=>$app['company_name'],'reg'=>$app['registration_number'],'tax'=>$app['tax_number'],'country'=>$app['country'],'address'=>$app['address'],'contact'=>$app['contact_person'],'email'=>$app['email'],'phone'=>$app['phone'],'admin'=>$adminId]);
                $brandId = (int)$pdo->lastInsertId();
                $pdo->prepare("UPDATE users SET manufacturer_id=:brand,role='manufacturer' WHERE id=:uid AND manufacturer_id IS NULL")->execute(['brand'=>$brandId,'uid'=>$app['applicant_user_id']]);
            }

            if ($app['profile_type'] === 'dealer') {
                if (!empty($lockedUser['manufacturer_id'])) throw new RuntimeException('Нельзя одобрить Dealer: аккаунт уже связан с брендом Manufacturer.');
                $submitted=[];
                if (!empty($app['submitted_data'])) {
                    $decoded=json_decode((string)$app['submitted_data'],true);
                    if (is_array($decoded)) $submitted=$decoded;
                }
                if (!empty($submitted['brand_application'])) {
                    if ($brandId) throw new RuntimeException('Заявка на новый бренд не должна содержать существующий manufacturer_id.');
                    $brandName=trim((string)($submitted['brand_company_name']??''));
                    $brandReg=trim((string)($submitted['brand_registration_number']??''));
                    if ($brandName==='' || $brandReg==='') throw new RuntimeException('В заявке отсутствует название или регистрационный номер нового бренда.');
                    $dup=$pdo->prepare("SELECT id FROM manufacturers WHERE registration_number=:reg LIMIT 1");
                    $dup->execute(['reg'=>$brandReg]);
                    if ($dup->fetchColumn()) throw new RuntimeException('Бренд с таким регистрационным номером уже зарегистрирован. Выберите существующий бренд.');
                    $brandIns=$pdo->prepare("INSERT INTO manufacturers (applicant_user_id,company_name,registration_number,tax_number,country,address,contact_person,email,phone,status,reviewed_by,reviewed_at) VALUES (NULL,:company,:reg,:tax,:country,:address,:contact,:email,:phone,'approved',:admin,NOW())");
                    $brandIns->execute([
                        'company'=>$brandName,'reg'=>$brandReg,
                        'tax'=>trim((string)($submitted['brand_tax_number']??''))?:null,
                        'country'=>trim((string)($submitted['brand_country']??'Turkmenistan'))?:'Turkmenistan',
                        'address'=>trim((string)($submitted['brand_address']??''))?:null,
                        'contact'=>trim((string)($submitted['brand_contact_person']??''))?:null,
                        'email'=>trim((string)($submitted['brand_email']??''))?:null,
                        'phone'=>trim((string)($submitted['brand_phone']??''))?:null,
                        'admin'=>$adminId
                    ]);
                    $brandId=(int)$pdo->lastInsertId();
                }
                if (!$brandId) throw new RuntimeException('Для Dealer не выбран существующий бренд и не подана заявка на новый.');
                $st=$pdo->prepare("SELECT id FROM manufacturers WHERE id=:id AND status='approved'");
                $st->execute(['id'=>$brandId]);
                if (!$st->fetchColumn()) throw new RuntimeException('Выбранный бренд не одобрен или не существует.');
            }

            if ($app['profile_type'] === 'dealer' && $dealerCompany) {
                $pdo->prepare(
                    "UPDATE business_profiles
                     SET company_name=:company,registration_number=:reg,tax_number=:tax,country=:country,
                         address=:address,contact_person=:contact,email=:email,phone=:phone
                     WHERE id=:pid"
                )->execute([
                    'company'=>$dealerCompany['company_name'],
                    'reg'=>$dealerCompany['registration_number'],
                    'tax'=>$dealerCompany['tax_number'],
                    'country'=>$dealerCompany['country'],
                    'address'=>$dealerCompany['address'],
                    'contact'=>$dealerCompany['contact_person'],
                    'email'=>$dealerCompany['email'],
                    'phone'=>$dealerCompany['phone'],
                    'pid'=>$app['profile_id']
                ]);
            }

            $pdo->prepare("UPDATE business_profiles SET manufacturer_id=:brand,status='approved',reviewed_by=:admin,reviewed_at=NOW(),rejection_reason=NULL WHERE id=:pid")->execute(['brand'=>$brandId,'admin'=>$adminId,'pid'=>$app['profile_id']]);
            $pdo->prepare("UPDATE business_applications SET manufacturer_id=:brand,status='approved',review_comment=NULL,reviewed_by=:admin,reviewed_at=NOW() WHERE id=:id")->execute(['brand'=>$brandId,'admin'=>$adminId,'id'=>$applicationId]);
            audit($pdo,$adminId,'business_application_approved','business_application',(int)$applicationId,['status'=>'pending'],['status'=>'approved','profile_type'=>$app['profile_type'],'profile_id'=>(int)$app['profile_id'],'manufacturer_id'=>$brandId]);
            $ok='Заявка одобрена.';
        } else {
            $pdo->prepare("UPDATE business_profiles SET status='rejected',rejection_reason=:reason,reviewed_by=:admin,reviewed_at=NOW() WHERE id=:pid")->execute(['reason'=>$reason,'admin'=>$adminId,'pid'=>$app['profile_id']]);
            $pdo->prepare("UPDATE business_applications SET status='rejected',review_comment=:reason,reviewed_by=:admin,reviewed_at=NOW() WHERE id=:id")->execute(['reason'=>$reason,'admin'=>$adminId,'id'=>$applicationId]);
            audit($pdo,$adminId,'business_application_rejected','business_application',(int)$applicationId,['status'=>'pending'],['status'=>'rejected','reason'=>$reason]);
            $ok='Заявка отклонена.';
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = $e instanceof RuntimeException ? $e->getMessage() : 'Не удалось обработать заявку.';
        if (!($e instanceof RuntimeException)) error_log('TMDealer business application review: '.$e->getMessage());
    }
}

/* Legacy Manufacturer application handlers retired; use business_applications. */

/* ADD PRODUCT */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_product') {
    checkCsrf();

    $mid = filter_var($_POST['manufacturer_id'] ?? null, FILTER_VALIDATE_INT);
    $batchQty = filter_var($_POST['initial_batch_quantity'] ?? null, FILTER_VALIDATE_INT);
    $cid = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
    $name = trim((string)($_POST['product_name'] ?? ''));
    $model = trim((string)($_POST['model'] ?? ''));
    $barcode = trim((string)($_POST['barcode'] ?? ''));
    $desc = trim((string)($_POST['description'] ?? ''));
    $origin = trim((string)($_POST['country_of_origin'] ?? 'Turkmenistan'));
    $status = (string)($_POST['status'] ?? 'draft');

    if (
        !$mid || !$cid || !$batchQty || $batchQty < 1 || $batchQty > 1000000 || $name === '' ||
        mb_strlen($name) > 255 ||
        mb_strlen($model) > 150 ||
        mb_strlen($barcode) > 255 ||
        mb_strlen($origin) > 100 ||
        !in_array($status, ['draft', 'published'], true)
    ) {
        $err = 'Проверьте обязательные поля и значения.';
    } else {
        try {
            $m = $pdo->prepare("SELECT id FROM manufacturers WHERE id=:id AND status='approved'");
            $m->execute(['id' => $mid]);
            $c = $pdo->prepare("SELECT id FROM categories WHERE id=:id AND status='active'");
            $c->execute(['id' => $cid]);

            if (!$m->fetchColumn() || !$c->fetchColumn()) {
                $err = 'Производитель или категория недоступны.';
            } else {
                $pdo->beginTransaction();

                $s = $pdo->prepare(
                    "INSERT INTO products
                    (manufacturer_id, category_id, product_name, model,
                     description, country_of_origin, status)
                     VALUES (:m,:c,:n,:model,:d,:o,:st)"
                );
                $s->execute([
                    'm' => $mid,
                    'c' => $cid,
                    'n' => $name,
                    'model' => $model ?: null,
                    'd' => $desc ?: null,
                    'o' => $origin ?: 'Turkmenistan',
                    'st' => $status
                ]);

                $pid = (int)$pdo->lastInsertId();
                $batchInsert = $pdo->prepare("INSERT INTO product_batches (product_id,batch_number,production_quantity,label_quantity,status,created_by) VALUES (:pid,:batch,:qty,:labels,'pending',:uid)");
                $batchInsert->execute(['pid'=>$pid,'batch'=>'BATCH-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(3))),'qty'=>$batchQty,'labels'=>$batchQty,'uid'=>$adminId]);

                if ($barcode !== '') {
                    $s = $pdo->prepare(
                        "INSERT INTO product_codes
                        (product_id, code_type, code_value, is_primary)
                        VALUES (:p,'BARCODE',:barcode,0)"
                    );
                    $s->execute(['p' => $pid, 'barcode' => $barcode]);
                }

                audit($pdo, $adminId, 'product_created', 'product', $pid, null, [
                    'product_name' => $name,
                    'status' => $status,
                    'qr_generation' => 'deferred_to_batch_workflow',
                    'barcode' => $barcode ?: null
                ]);

                $pdo->commit();
                $ok = 'Product added. QR labels will be generated from an approved production batch.';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('TMDealer admin add product: ' . $e->getMessage());
            $err = 'Не удалось добавить товар. Проверьте журнал ошибок сервера.';
        }
    }
}

/* QR BATCH WORKFLOW: approval, one-time generation and print result */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['approve_qr_batch','generate_qr_batch','complete_qr_print','create_replacement_job'], true)) {
    checkCsrf();
    $batchId = filter_var($_POST['batch_id'] ?? null, FILTER_VALIDATE_INT);
    try {
        if (!$batchId || $batchId < 1) throw new RuntimeException('Invalid production batch ID.');
        $pdo->beginTransaction();
        $bs = $pdo->prepare("SELECT pb.*,p.product_name FROM product_batches pb JOIN products p ON p.id=pb.product_id WHERE pb.id=:id FOR UPDATE");
        $bs->execute(['id'=>$batchId]); $batch=$bs->fetch(PDO::FETCH_ASSOC);
        if (!$batch) throw new RuntimeException('Production batch not found.');
        $action=(string)$_POST['action'];
        if ($action==='approve_qr_batch') {
            if ($batch['status']!=='pending') throw new RuntimeException('Only pending batches can be approved.');
            $pdo->prepare("UPDATE product_batches SET status='approved',approved_by=:uid,approved_at=NOW() WHERE id=:id")
                ->execute(['uid'=>$adminId,'id'=>$batchId]);
            audit($pdo,$adminId,'qr_batch_approved','product_batch',$batchId,null,['label_quantity'=>(int)$batch['label_quantity']]);
            $ok='Batch approved. QR codes can now be generated.';
        } elseif ($action==='generate_qr_batch') {
            if ($batch['status']!=='approved') throw new RuntimeException('Only approved batches can be generated. Approve the batch first.');
            $existing=$pdo->prepare("SELECT COUNT(*) FROM product_codes WHERE batch_id=:bid AND code_type='QR'");
            $existing->execute(['bid'=>$batchId]);
            if ((int)$existing->fetchColumn()!==0) throw new RuntimeException('QR codes have already been generated for this batch.');
            $qty=(int)$batch['label_quantity'];
            if ($qty<1 || $qty>1000000) throw new RuntimeException('Invalid label quantity.');
            $jobNo='PRINT-'.date('Ymd-His').'-'.strtoupper(bin2hex(random_bytes(3)));
            $ji=$pdo->prepare("INSERT INTO qr_print_jobs (batch_id,job_number,job_type,requested_count,status,created_by) VALUES (:bid,:jn,'initial',:qty,'prepared',:uid)");
            $ji->execute(['bid'=>$batchId,'jn'=>$jobNo,'qty'=>$qty,'uid'=>$adminId]); $jobId=(int)$pdo->lastInsertId();
            $ci=$pdo->prepare("INSERT INTO product_codes (product_id,batch_id,code_type,code_value,is_primary,code_status,generated_by,print_job_id) VALUES (:pid,:bid,'QR',:code,0,'generated',:uid,:jid)");
            for($i=0;$i<$qty;$i++) {
                $code='TM-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(8)));
                $ci->execute(['pid'=>(int)$batch['product_id'],'bid'=>$batchId,'code'=>$code,'uid'=>$adminId,'jid'=>$jobId]);
            }
            $pdo->prepare("UPDATE product_batches SET status='generated' WHERE id=:id")->execute(['id'=>$batchId]);
            audit($pdo,$adminId,'qr_batch_generated','product_batch',$batchId,null,['job_id'=>$jobId,'job_number'=>$jobNo,'generated_count'=>$qty]);
            $ok='Generated '.$qty.' unique QR codes. Print job '.$jobNo.' is ready.';
        } elseif ($action==='create_replacement_job') {
            $sourceJobId=filter_var($_POST['job_id']??null,FILTER_VALIDATE_INT);
            $managerSecret=(string)($_POST['manager_secret']??'');
            $reason=trim((string)($_POST['authorization_reason']??''));
            $secretFile='/etc/tmdealer/manager-secret.php';
            if(!$sourceJobId || $reason==='' || strlen($reason)>1000 || $managerSecret==='') throw new RuntimeException('Manager authorization, reason and source job are required.');
            if(!is_file($secretFile) || !is_readable($secretFile)) throw new RuntimeException('Manager secret is not configured on the server.');
            $attemptWindow = time() - 900;
            $attempts = $_SESSION['manager_secret_attempts'] ?? [];
            if (!is_array($attempts)) $attempts = [];
            $attempts = array_values(array_filter($attempts, static fn($t) => is_int($t) && $t >= $attemptWindow));
            if (count($attempts) >= 5) {
                $_SESSION['manager_secret_attempts'] = $attempts;
                throw new RuntimeException('Manager authorization is temporarily locked after repeated failures. Try again in 15 minutes.');
            }
            $managerHash=require $secretFile;
            if(!is_string($managerHash) || !password_verify($managerSecret,$managerHash)) {
                $attempts[] = time();
                $_SESSION['manager_secret_attempts'] = $attempts;
                error_log('TMDealer manager-secret verification failed for admin '.$adminId.' from '.($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
                throw new RuntimeException('Manager authorization failed.');
            }
            unset($_SESSION['manager_secret_attempts']);
            $source=$pdo->prepare("SELECT * FROM qr_print_jobs WHERE id=:id AND batch_id=:bid FOR UPDATE");
            $source->execute(['id'=>$sourceJobId,'bid'=>$batchId]); $sourceJob=$source->fetch(PDO::FETCH_ASSOC);
            if(!$sourceJob || $sourceJob['status']!=='partial' || (int)$sourceJob['failed_count']<1) throw new RuntimeException('A replacement can be created only for a print job with recorded failed labels.');
            $already=$pdo->prepare("SELECT id FROM qr_print_jobs WHERE replacement_for_job_id=:id LIMIT 1");
            $already->execute(['id'=>$sourceJobId]); if($already->fetchColumn()) throw new RuntimeException('A replacement job already exists for this failed print job.');
            $qty=(int)$sourceJob['failed_count'];
            $jobNo='REPL-'.date('Ymd-His').'-'.strtoupper(bin2hex(random_bytes(3)));
            $ji=$pdo->prepare("INSERT INTO qr_print_jobs (batch_id,job_number,job_type,replacement_for_job_id,requested_count,status,created_by,manager_authorized_at,authorization_reason) VALUES (:bid,:jn,'replacement',:source,:qty,'prepared',:uid,NOW(),:reason)");
            $ji->execute(['bid'=>$batchId,'jn'=>$jobNo,'source'=>$sourceJobId,'qty'=>$qty,'uid'=>$adminId,'reason'=>$reason]); $replacementId=(int)$pdo->lastInsertId();
            $ci=$pdo->prepare("INSERT INTO product_codes (product_id,batch_id,code_type,code_value,is_primary,code_status,generated_by,print_job_id) VALUES (:pid,:bid,'QR',:code,0,'generated',:uid,:jid)");
            for($i=0;$i<$qty;$i++) { $newCode='TM-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(8))); $ci->execute(['pid'=>(int)$batch['product_id'],'bid'=>$batchId,'code'=>$newCode,'uid'=>$adminId,'jid'=>$replacementId]); }
            audit($pdo,$adminId,'qr_replacement_authorized','qr_print_job',$replacementId,null,['source_job_id'=>$sourceJobId,'replacement_count'=>$qty,'reason'=>$reason]);
            $ok='Manager-authorized replacement print job '.$jobNo.' created with '.$qty.' new QR codes.';
        } else {
            $jobId=filter_var($_POST['job_id']??null,FILTER_VALIDATE_INT);
            $printed=filter_var($_POST['printed_count']??null,FILTER_VALIDATE_INT);
            $failed=filter_var($_POST['failed_count']??null,FILTER_VALIDATE_INT);
            if(!$jobId || $printed===false || $failed===false || $printed<0 || $failed<0) throw new RuntimeException('Enter valid printed and failed label counts.');
            $js=$pdo->prepare("SELECT * FROM qr_print_jobs WHERE id=:id AND batch_id=:bid FOR UPDATE");
            $js->execute(['id'=>$jobId,'bid'=>$batchId]); $job=$js->fetch(PDO::FETCH_ASSOC);
            if(!$job || !in_array($job['status'], ['prepared','printing'], true)) throw new RuntimeException('Print job is not available for result recording.');
            if (empty($job['print_opened_at']) && empty($job['csv_downloaded_at'])) throw new RuntimeException('Open the one-time print sheet or download the one-time CSV before recording print results.');
            if($printed+$failed!==(int)$job['requested_count']) throw new RuntimeException('Printed plus failed labels must equal the requested quantity.');
            $pdo->prepare("UPDATE product_codes SET code_status='printed' WHERE print_job_id=:jid ORDER BY id ASC LIMIT ".(int)$printed)->execute(['jid'=>$jobId]);
            if($failed>0) {
                $pdo->prepare("UPDATE product_codes SET code_status='void' WHERE print_job_id=:jid AND code_status='generated' ORDER BY id ASC LIMIT ".(int)$failed)->execute(['jid'=>$jobId]);
            }
            $state=$failed===0?'completed':'partial';
            $pdo->prepare("UPDATE qr_print_jobs SET printed_count=:p,failed_count=:f,status=:st,completed_at=NOW() WHERE id=:id")
                ->execute(['p'=>$printed,'f'=>$failed,'st'=>$state,'id'=>$jobId]);
            $pdo->prepare("UPDATE product_batches SET status=:st WHERE id=:id")
                ->execute(['st'=>$failed===0?'printed':'printing','id'=>$batchId]);
            audit($pdo,$adminId,'qr_print_result_recorded','qr_print_job',$jobId,null,['printed'=>$printed,'failed'=>$failed,'status'=>$state]);
            $ok='Print result recorded. Failed labels are void and cannot be verified.';
        }
        $pdo->commit();
    } catch(Throwable $e) {
        if($pdo->inTransaction()) $pdo->rollBack();
        $err=$e instanceof RuntimeException?$e->getMessage():'Operation failed. Check the server error log.';
        if(!($e instanceof RuntimeException)) error_log('TMDealer QR batch workflow: '.$e->getMessage());
    }
}

/* APPROVE PRODUCT */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'approve_product') {
    checkCsrf();
    $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
    try {
        if (!$productId || $productId < 1) throw new RuntimeException('Invalid product ID.');
        $pdo->beginTransaction();
        $q = $pdo->prepare("SELECT id, product_name, status FROM products WHERE id=:id FOR UPDATE");
        $q->execute(['id' => $productId]);
        $product = $q->fetch(PDO::FETCH_ASSOC);
        if (!$product) throw new RuntimeException('Product not found.');
        if ($product['status'] !== 'pending') throw new RuntimeException('Only pending products can be approved.');
        $pdo->prepare("UPDATE products SET status='published', rejection_reason=NULL, reviewed_at=NOW() WHERE id=:id")
            ->execute(['id' => $productId]);
        audit($pdo, $adminId, 'product_approved', 'product', $productId,
            ['status' => 'pending'], ['status' => 'published', 'product_name' => $product['product_name']]);
        $pdo->commit();
        $ok = '&#1058;&#1086;&#1074;&#1072;&#1088; &#1086;&#1076;&#1086;&#1073;&#1088;&#1077;&#1085; &#1080; &#1086;&#1087;&#1091;&#1073;&#1083;&#1080;&#1082;&#1086;&#1074;&#1072;&#1085;. &#1054;&#1085; &#1076;&#1086;&#1089;&#1090;&#1091;&#1087;&#1077;&#1085; &#1076;&#1083;&#1103; QR-&#1087;&#1088;&#1086;&#1074;&#1077;&#1088;&#1082;&#1080;.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = $e instanceof RuntimeException ? $e->getMessage() : 'Unable to approve product.';
        if (!($e instanceof RuntimeException)) error_log('TMDealer approve product: ' . $e->getMessage());
    }
}

/* REJECT PRODUCT */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reject_product') {
    checkCsrf();
    $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
    $reason = trim((string)($_POST['rejection_reason'] ?? ''));
    try {
        if (!$productId || $productId < 1) throw new RuntimeException('Invalid product ID.');
        if ($reason === '' || mb_strlen($reason, 'UTF-8') > 2000) {
            throw new RuntimeException('Enter a rejection reason (maximum 2000 characters).');
        }
        $pdo->beginTransaction();
        $q = $pdo->prepare("SELECT id, product_name, status FROM products WHERE id=:id FOR UPDATE");
        $q->execute(['id' => $productId]);
        $product = $q->fetch(PDO::FETCH_ASSOC);
        if (!$product) throw new RuntimeException('Product not found.');
        if ($product['status'] !== 'pending') throw new RuntimeException('Only pending products can be rejected.');
        $pdo->prepare("UPDATE products SET status='rejected', rejection_reason=:reason, reviewed_at=NOW() WHERE id=:id")
            ->execute(['reason' => $reason, 'id' => $productId]);
        audit($pdo, $adminId, 'product_rejected', 'product', $productId,
            ['status' => 'pending'], ['status' => 'rejected', 'product_name' => $product['product_name'], 'reason' => $reason]);
        $pdo->commit();
        $ok = '&#1058;&#1086;&#1074;&#1072;&#1088; &#1086;&#1090;&#1082;&#1083;&#1086;&#1085;&#1105;&#1085;. &#1055;&#1088;&#1080;&#1095;&#1080;&#1085;&#1072; &#1089;&#1086;&#1093;&#1088;&#1072;&#1085;&#1077;&#1085;&#1072;.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = $e instanceof RuntimeException ? $e->getMessage() : 'Unable to reject product.';
        if (!($e instanceof RuntimeException)) error_log('TMDealer reject product: ' . $e->getMessage());
    }
}


/* ARCHIVE PRODUCT */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'archive_product') {
    checkCsrf();
    $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);

    try {
        if (!$productId || $productId < 1) {
            throw new RuntimeException('Некорректный ID товара.');
        }

        $pdo->beginTransaction();

        $q = $pdo->prepare("SELECT id, product_name, status FROM products WHERE id=:id FOR UPDATE");
        $q->execute(['id' => $productId]);
        $product = $q->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            throw new RuntimeException('Товар не найден.');
        }
        if ($product['status'] === 'archived') {
            throw new RuntimeException('Товар уже находится в архиве.');
        }

        $pdo->prepare("UPDATE products SET status='archived' WHERE id=:id")
            ->execute(['id' => $productId]);

        audit($pdo, $adminId, 'product_archived', 'product', $productId,
            ['status' => $product['status']],
            ['status' => 'archived', 'product_name' => $product['product_name']]);

        $pdo->commit();
        $ok = 'Товар перемещён в архив. QR-коды и история сохранены.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = $e instanceof RuntimeException ? $e->getMessage() : 'Не удалось архивировать товар.';
        if (!($e instanceof RuntimeException)) error_log('TMDealer archive product: ' . $e->getMessage());
    }
}

/* PRODUCT DELETION DISABLED: QR and production history must be retained. */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_product') {
    checkCsrf();
    $err = 'Product deletion is disabled to preserve QR codes, production batches and audit history. Archive the product instead.';
}

/* UPDATE USER */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_user') {
    checkCsrf();

    $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    $newStatus = (string)($_POST['status'] ?? '');

    if (!$targetId ||
        !in_array($newStatus, ['pending', 'active', 'blocked'], true)) {
        $err = 'Некорректные данные пользователя.';
    } else {
        try {
            $pdo->beginTransaction();

            $q = $pdo->prepare("SELECT * FROM users WHERE id=:id FOR UPDATE");
            $q->execute(['id' => $targetId]);
            $target = $q->fetch(PDO::FETCH_ASSOC);

            if (!$target) {
                throw new RuntimeException('Пользователь не найден.');
            }

            if ($target['role'] === 'admin') {
                throw new RuntimeException('Изменение единственной учётной записи администратора запрещено.');
            }

            if ($newStatus === 'active' && $target['status'] !== 'active') {
                $v = $pdo->prepare(
                    "SELECT verified_at FROM email_verifications WHERE user_id=:id"
                );
                $v->execute(['id' => $targetId]);
                $verified = $v->fetchColumn();

                if (!$verified) {
                    throw new RuntimeException('Нельзя активировать аккаунт: email ещё не подтверждён.');
                }
            }

            $pdo->prepare(
                "UPDATE users SET status=:status WHERE id=:id"
            )->execute([
                'status' => $newStatus,
                'id' => $targetId
            ]);

            if ($newStatus === 'blocked') {
                $pdo->prepare(
                    "UPDATE api_tokens SET revoked_at=NOW()
                     WHERE user_id=:id AND revoked_at IS NULL"
                )->execute(['id' => $targetId]);
            }

            audit($pdo, $adminId, 'user_updated', 'user', $targetId, [
                'role' => $target['role'],
                'status' => $target['status']
            ], [
                'role' => $target['role'],
                'status' => $newStatus
            ]);

            $pdo->commit();
            $ok = 'Данные пользователя обновлены.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $err = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Не удалось обновить пользователя.';
            if (!($e instanceof RuntimeException)) {
                error_log('TMDealer user update: ' . $e->getMessage());
            }
        }
    }
}

/* SEND PASSWORD RESET */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset_user') {
    checkCsrf();

    $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);

    try {
        $q = $pdo->prepare(
            "SELECT id, full_name, email, status,
             (SELECT MAX(created_at) FROM password_resets WHERE user_id=users.id) AS last_reset
             FROM users WHERE id=:id LIMIT 1"
        );
        $q->execute(['id' => $targetId]);
        $target = $q->fetch(PDO::FETCH_ASSOC);

        if (!$target || !$target['email'] || !in_array($target['status'], ['pending', 'active'], true)) {
            throw new RuntimeException('Для этого аккаунта отправка ссылки восстановления недоступна.');
        }

        if ($target['last_reset'] &&
            (time() - strtotime($target['last_reset'])) < 60) {
            throw new RuntimeException('Повторный запрос разрешён через 60 секунд.');
        }

        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);

        $pdo->beginTransaction();

        $pdo->prepare("DELETE FROM password_resets WHERE user_id=:id")
            ->execute(['id' => $targetId]);

        $pdo->prepare(
            "INSERT INTO password_resets
            (user_id, token_hash, expires_at, created_at)
            VALUES (:id,:hash,DATE_ADD(NOW(), INTERVAL 30 MINUTE),NOW())"
        )->execute(['id' => $targetId, 'hash' => $hash]);

        audit($pdo, $adminId, 'admin_password_reset_requested', 'user', $targetId);

        $pdo->commit();

        $url = 'https://tmdealer.nstruebel.com/reset-password?token=' . rawurlencode($token);

        try {
            tm_send_password_reset_email(
                (string)$target['email'],
                (string)$target['full_name'],
                $url
            );
            $ok = 'Ссылка восстановления отправлена на ' . $target['email'];
        } catch (Throwable $mailError) {
            $del = $pdo->prepare(
                "DELETE FROM password_resets WHERE user_id=:id AND token_hash=:hash"
            );
            $del->execute(['id' => $targetId, 'hash' => $hash]);
            error_log('TMDealer admin reset email: ' . $mailError->getMessage());
            throw new RuntimeException('Не удалось отправить письмо. Токен аннулирован.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = $e->getMessage();
        if (!($e instanceof RuntimeException)) {
            error_log('TMDealer admin reset: ' . $e->getMessage());
            $err = 'Ошибка при создании ссылки восстановления.';
        }
    }
}

/* DELETE USER */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_user') {
    checkCsrf();

    $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);

    try {
        if (!$targetId || $targetId === $adminId) {
            throw new RuntimeException('Нельзя удалить текущую учётную запись администратора.');
        }

        $pdo->beginTransaction();

        $q = $pdo->prepare("SELECT * FROM users WHERE id=:id FOR UPDATE");
        $q->execute(['id' => $targetId]);
        $target = $q->fetch(PDO::FETCH_ASSOC);

        if (!$target) {
            throw new RuntimeException('Пользователь не найден.');
        }

        if ($target['role'] === 'admin') {
            throw new RuntimeException('Удаление учётной записи администратора через эту панель запрещено.');
        }

        $approval = $pdo->prepare(
            "SELECT COUNT(*) FROM product_approvals WHERE admin_id=:id"
        );
        $approval->execute(['id' => $targetId]);

        if ((int)$approval->fetchColumn() > 0) {
            throw new RuntimeException('Удаление невозможно: у аккаунта есть история утверждения товаров.');
        }

        audit($pdo, $adminId, 'user_deleted', 'user', $targetId, [
            'username' => $target['username'],
            'full_name' => $target['full_name'],
            'email' => $target['email'],
            'role' => $target['role'],
            'status' => $target['status']
        ]);

        // Delete only pending/rejected manufacturer applications.
        // Approved companies must remain in the database.
        $deleteApplication = $pdo->prepare(
            "DELETE FROM manufacturers
             WHERE applicant_user_id = :user_id
               AND status IN ('pending', 'rejected')"
        );
        $deleteApplication->execute(['user_id' => $targetId]);

        $del = $pdo->prepare("DELETE FROM users WHERE id=:id");
        $del->execute(['id' => $targetId]);

        $pdo->commit();
        $ok = 'Аккаунт пользователя удалён. История аудита сохранена.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Не удалось удалить пользователя. Проверьте связанные записи.';
        if (!($e instanceof RuntimeException)) {
            error_log('TMDealer user deletion: ' . $e->getMessage());
        }
    }
}

/* PRINT JOB EXPORT: one-time list of the assigned QR codes */
if ($_SERVER['REQUEST_METHOD']==='GET' && isset($_GET['print_job'])) {
    $jobId=filter_var($_GET['print_job'],FILTER_VALIDATE_INT);
    if(!$jobId || $jobId<1){http_response_code(400);exit('Invalid print job.');}
    $isCsv = (($_GET['format'] ?? '') === 'csv');
    $pdo->beginTransaction();
    $jq=$pdo->prepare("SELECT status, print_opened_at, csv_downloaded_at FROM qr_print_jobs WHERE id=:id FOR UPDATE");
    $jq->execute(['id'=>$jobId]); $job=$jq->fetch(PDO::FETCH_ASSOC);
    if(!$job || !in_array($job['status'], ['prepared','printing'], true)) {
        $pdo->rollBack(); http_response_code(409); exit('Print job is not available.');
    }
    // One mutually exclusive export per job: HTML and CSV cannot be used as two print copies.
    if ($job['print_opened_at'] !== null || $job['csv_downloaded_at'] !== null) {
        $pdo->rollBack();
        http_response_code(409);
        exit('Print job export has already been accessed. Reprinting is disabled.');
    }
    if ($isCsv) {
        $pdo->prepare("UPDATE qr_print_jobs SET csv_downloaded_at=NOW(), status='printing' WHERE id=:id")->execute(['id'=>$jobId]);
    } else {
        $pdo->prepare("UPDATE qr_print_jobs SET print_opened_at=NOW(), status='printing' WHERE id=:id")->execute(['id'=>$jobId]);
    }
    $pdo->commit();
    $q=$pdo->prepare("SELECT j.job_number,j.status,p.product_name,pc.id,pc.code_value FROM qr_print_jobs j JOIN product_codes pc ON pc.print_job_id=j.id JOIN products p ON p.id=pc.product_id WHERE j.id=:id ORDER BY pc.id");
    $q->execute(['id'=>$jobId]); $rows=$q->fetchAll(PDO::FETCH_ASSOC);
    if(!$rows){http_response_code(404);exit('Print job not found.');}
    if(($_GET['format']??'')==='csv'){
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="'.preg_replace('/[^A-Za-z0-9_-]/','_', $rows[0]['job_number']).'.csv"');
        echo "\xEF\xBB\xBF"; $out=fopen('php://output','w');
        fputcsv($out,['Job','Product','QR value','Code ID'],';');
        foreach($rows as $r) fputcsv($out,[$r['job_number'],$r['product_name'],$r['code_value'],$r['id']],';');
        fclose($out); exit;
    }
    require_once '/var/www/tmdealer/app/qr.php';
    foreach ($rows as &$row) {
        $qrFile = tm_generate_qr((string)$row['code_value']);
        $qrBytes = file_get_contents($qrFile);
        if ($qrBytes === false) {
            http_response_code(500);
            exit('Unable to load generated QR image.');
        }
        $row['qr_data_uri'] = 'data:image/png;base64,' . base64_encode($qrBytes);
    }
    unset($row);
    ?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title><?=h($rows[0]['job_number'])?></title><style>body{font:12px Arial;margin:12mm}.sheet{display:grid;grid-template-columns:repeat(4,1fr);gap:5mm}.label{border:1px dashed #999;padding:3mm;text-align:center;break-inside:avoid}.label img{width:30mm;height:30mm}.code{font-size:9px;overflow-wrap:anywhere}.toolbar{margin-bottom:12px}@media print{.toolbar{display:none}.label{border:0}}</style></head><body><div class="toolbar"><b><?=h($rows[0]['job_number'])?></b> ? <?=count($rows)?> labels <button onclick="window.print()">Print</button></div><div class="sheet"><?php foreach($rows as $r):?><div class="label"><img src="<?=$r['qr_data_uri']?>" alt="QR"><div class="code"><?=h($r['code_value'])?></div><div><?=h($r['product_name'])?></div></div><?php endforeach;?></div></body></html><?php exit;
}

/* DASHBOARD STATISTICS */
$stats = [];

$queries = [
    'users_total' => "SELECT COUNT(*) FROM users",
    'users_active' => "SELECT COUNT(*) FROM users WHERE status='active'",
    'users_pending' => "SELECT COUNT(*) FROM users WHERE status='pending'",
    'users_blocked' => "SELECT COUNT(*) FROM users WHERE status='blocked'",
    'admins' => "SELECT COUNT(*) FROM users WHERE role='admin'",
    'manufacturers_users' => "SELECT COUNT(*) FROM users WHERE role='manufacturer'",
    'manufacturers_total' => "SELECT COUNT(*) FROM manufacturers",
    'manufacturers_approved' => "SELECT COUNT(*) FROM manufacturers WHERE status='approved'",
    'products_total' => "SELECT COUNT(*) FROM products",
    'products_published' => "SELECT COUNT(*) FROM products WHERE status='published'",
    'products_pending' => "SELECT COUNT(*) FROM products WHERE status='pending'",
    'products_draft' => "SELECT COUNT(*) FROM products WHERE status='draft'",
    'qr_total' => "SELECT COUNT(*) FROM product_codes WHERE code_type='QR'",
    'scans_total' => "SELECT COUNT(*) FROM scan_history",
    'scans_today' => "SELECT COUNT(*) FROM scan_history WHERE scanned_at >= CURDATE()",
    'categories_total' => "SELECT COUNT(*) FROM categories",
    'registrations_today' => "SELECT COUNT(*) FROM users WHERE created_at >= CURDATE()",
    'registrations_week' => "SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
    'registrations_month' => "SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
];

foreach ($queries as $key => $sql) {
    $stats[$key] = (int)$pdo->query($sql)->fetchColumn();
}

$registrationTrend = $pdo->query(
    "SELECT DATE(created_at) AS day, COUNT(*) AS total
     FROM users
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
     GROUP BY DATE(created_at)
     ORDER BY day"
)->fetchAll(PDO::FETCH_ASSOC);

$recentAudit = $pdo->query(
    "SELECT al.action, al.entity_type, al.entity_id, al.created_at,
            u.full_name AS actor
     FROM audit_logs al
     LEFT JOIN users u ON u.id=al.user_id
     ORDER BY al.id DESC LIMIT 12"
)->fetchAll(PDO::FETCH_ASSOC);

/* USERS LIST */
$search = trim((string)($_GET['q'] ?? ''));
$statusFilter = (string)($_GET['status'] ?? '');
$roleFilter = (string)($_GET['role'] ?? '');

$where = [];
$params = [];

if ($search !== '') {
    $where[] = "(u.full_name LIKE :q1 OR u.username LIKE :q2 OR u.email LIKE :q3 OR u.phone LIKE :q4)";
    $params['q1'] = '%' . $search . '%';
    $params['q2'] = '%' . $search . '%';
    $params['q3'] = '%' . $search . '%';
    $params['q4'] = '%' . $search . '%';
}

if (in_array($statusFilter, ['pending', 'active', 'blocked'], true)) {
    $where[] = "u.status=:status";
    $params['status'] = $statusFilter;
}

if ($roleFilter === 'admin') {
    $where[] = "u.role='admin'";
} elseif ($roleFilter === 'manufacturer') {
    $where[] = "(u.role='manufacturer' OR EXISTS (
        SELECT 1 FROM business_profiles bp
        WHERE bp.user_id=u.id AND bp.profile_type='manufacturer'
    ))";
} elseif ($roleFilter === 'dealer') {
    $where[] = "EXISTS (
        SELECT 1 FROM business_profiles bp
        WHERE bp.user_id=u.id AND bp.profile_type='dealer'
    )";
} elseif ($roleFilter === 'retail_seller') {
    $where[] = "EXISTS (
        SELECT 1 FROM business_profiles bp
        WHERE bp.user_id=u.id AND bp.profile_type='retail_seller'
    )";
} elseif ($roleFilter === 'user') {
    $where[] = "u.role='user' AND NOT EXISTS (
        SELECT 1 FROM business_profiles bp WHERE bp.user_id=u.id
    )";
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM users u $whereSql");
$countStmt->execute($params);
$userTotal = (int)$countStmt->fetchColumn();

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$pages = max(1, (int)ceil($userTotal / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

$userStmt = $pdo->prepare(
    "SELECT u.id, u.full_name, u.username, u.email, u.phone, u.role, u.status,
            u.manufacturer_id, u.created_at, u.last_login,
            (SELECT COUNT(*) FROM business_profiles bp
             WHERE bp.user_id=u.id AND bp.profile_type='manufacturer') AS manufacturer_profile_count,
            (SELECT COUNT(*) FROM business_profiles bp
             WHERE bp.user_id=u.id AND bp.profile_type='dealer') AS dealer_profile_count,
            (SELECT COUNT(*) FROM business_profiles bp
             WHERE bp.user_id=u.id AND bp.profile_type='retail_seller') AS retail_seller_profile_count
     FROM users u $whereSql
     ORDER BY u.id DESC LIMIT $perPage OFFSET $offset"
);
$userStmt->execute($params);
$users = $userStmt->fetchAll(PDO::FETCH_ASSOC);


/* MANUFACTURER APPLICATIONS */
/* BUSINESS PROFILE APPLICATION QUEUE */
$businessApplications = [];
try {
    $businessApplications = $pdo->query("SELECT ba.id,ba.application_type,ba.status,ba.created_at,ba.review_comment,ba.manufacturer_id,JSON_UNQUOTE(JSON_EXTRACT(ba.submitted_data,'$.brand_company_name')) AS proposed_brand_name,bp.id AS profile_id,CASE WHEN ba.application_type='dealer' THEN COALESCE(cbp.company_name,bp.company_name) ELSE bp.company_name END AS company_name,bp.registration_number,CASE WHEN ba.application_type='dealer' THEN COALESCE(cbp.country,bp.country) ELSE bp.country END AS country,CASE WHEN ba.application_type='dealer' THEN COALESCE(cbp.contact_person,bp.contact_person) ELSE bp.contact_person END AS contact_person,CASE WHEN ba.application_type='dealer' THEN COALESCE(cbp.email,bp.email) ELSE bp.email END AS email,CASE WHEN ba.application_type='dealer' THEN COALESCE(cbp.phone,bp.phone) ELSE bp.phone END AS phone,u.full_name AS applicant_name,u.username AS applicant_username,m.company_name AS brand_name FROM business_applications ba JOIN business_profiles bp ON bp.id=ba.profile_id JOIN users u ON u.id=ba.applicant_user_id LEFT JOIN (SELECT user_id,MIN(id) AS id FROM business_profiles WHERE profile_type='dealer' AND status='approved' GROUP BY user_id) dc ON dc.user_id=ba.applicant_user_id LEFT JOIN business_profiles cbp ON cbp.id=dc.id LEFT JOIN manufacturers m ON m.id=ba.manufacturer_id ORDER BY FIELD(ba.status,'pending','rejected','approved','withdrawn'),ba.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { error_log('TMDealer business applications query: '.$e->getMessage()); }

/* PRODUCT SECTION */
$manufacturers = $pdo->query(
    "SELECT id, company_name, registration_number
     FROM manufacturers WHERE status='approved' ORDER BY company_name"
)->fetchAll(PDO::FETCH_ASSOC);

$categories = $pdo->query(
    "SELECT id, category_name FROM categories
     WHERE status='active' ORDER BY category_name"
)->fetchAll(PDO::FETCH_ASSOC);

/* PRODUCT SEARCH, FILTERS, SORTING AND PAGINATION */
$productSearch = trim((string)($_GET['product_q'] ?? ''));
$productStatus = (string)($_GET['product_status'] ?? 'active');

$productWhere = [];
$productParams = [];

if ($productStatus === 'active') {
    $productWhere[] = "p.status <> 'archived'";
} elseif ($productStatus === 'archived') {
    $productWhere[] = "p.status = 'archived'";
} elseif (in_array($productStatus, ['draft', 'pending', 'published', 'rejected'], true)) {
    $productWhere[] = "p.status = :product_status";
    $productParams['product_status'] = $productStatus;
} else {
    $productStatus = 'all';
}

if ($productSearch !== '') {
    $productWhere[] = "(
        p.product_name LIKE :pq1
        OR p.model LIKE :pq2
        OR m.company_name LIKE :pq3
        OR c.category_name LIKE :pq4
        OR EXISTS (
            SELECT 1 FROM product_codes ps
            WHERE ps.product_id=p.id AND ps.code_type='QR'
            AND ps.code_value LIKE :pq5
        )
    )";
    for ($i = 1; $i <= 5; $i++) {
        $productParams["pq$i"] = '%' . $productSearch . '%';
    }
}

$productWhereSql = $productWhere ? 'WHERE ' . implode(' AND ', $productWhere) : '';

$productSortMap = [
    'id' => 'p.id',
    'name' => 'p.product_name',
    'manufacturer' => 'm.company_name',
    'category' => 'c.category_name',
    'status' => 'p.status',
    'created' => 'p.created_at',
    'sales' => 'sales_count'
];

$productSort = (string)($_GET['product_sort'] ?? 'id');
if (!isset($productSortMap[$productSort])) $productSort = 'id';

$productDir = strtolower((string)($_GET['product_dir'] ?? 'desc'));
if (!in_array($productDir, ['asc', 'desc'], true)) $productDir = 'desc';

$productOrderSql = $productSortMap[$productSort] . ' ' . strtoupper($productDir);
if ($productSort !== 'id') $productOrderSql .= ', p.id DESC';

$productCountStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM products p
     JOIN manufacturers m ON m.id=p.manufacturer_id
     JOIN categories c ON c.id=p.category_id
     $productWhereSql"
);
$productCountStmt->execute($productParams);
$productTotal = (int)$productCountStmt->fetchColumn();

$productPerPage = 20;
$productPages = max(1, (int)ceil($productTotal / $productPerPage));
$productPage = max(1, (int)($_GET['product_page'] ?? 1));
$productPage = min($productPage, $productPages);
$productOffset = ($productPage - 1) * $productPerPage;

$productSelect = "
    SELECT
        p.id, p.product_name, p.model, p.status, p.created_at,
        m.company_name, c.category_name,
        (
            SELECT pc.code_value
            FROM product_codes pc
            WHERE pc.product_id=p.id AND pc.code_type='QR'
            ORDER BY pc.is_primary DESC, pc.id ASC
            LIMIT 1
        ) AS code_value,
        (
            SELECT COUNT(*)
            FROM product_codes psales
            WHERE psales.product_id=p.id AND psales.sold_at IS NOT NULL
        ) AS sales_count
    FROM products p
    JOIN manufacturers m ON m.id=p.manufacturer_id
    JOIN categories c ON c.id=p.category_id
    $productWhereSql
    ORDER BY $productOrderSql
";

/* PRODUCT CSV EXPORT — exports all filtered records, not only current page. */
if (
    ($_GET['tab'] ?? '') === 'products'
    && ($_GET['product_export'] ?? '') === '1'
) {
    $exportStmt = $pdo->prepare($productSelect);
    $exportStmt->execute($productParams);

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="TMDealer_Products_' . date('Y-m-d_H-i-s') . '.csv"');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        'ID', 'Товар', 'Модель', 'Производитель', 'Категория',
        'QR-код', 'Статус', 'Количество продаж', 'Дата создания'
    ], ';', '"', '\\');

    $csvCell = static function ($value): string {
        $value = (string)($value ?? '');
        if (preg_match('/^[\s]*[=+\-@]/u', $value)) $value = "'" . $value;
        return $value;
    };

    while ($product = $exportStmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, [
            $csvCell($product['id']),
            $csvCell($product['product_name']),
            $csvCell($product['model']),
            $csvCell($product['company_name']),
            $csvCell($product['category_name']),
            $csvCell($product['code_value']),
            $csvCell($product['status']),
            $csvCell($product['sales_count']),
            $csvCell($product['created_at'])
        ], ';', '"', '\\');
    }

    fclose($output);
    exit;
}

$productStmt = $pdo->prepare(
    $productSelect . " LIMIT $productPerPage OFFSET $productOffset"
);
$productStmt->execute($productParams);
$products = $productStmt->fetchAll(PDO::FETCH_ASSOC);

$productQueryParams = [
    'tab' => 'products',
    'product_q' => $productSearch,
    'product_status' => $productStatus,
    'product_sort' => $productSort,
    'product_dir' => $productDir
];
$productExportUrl = '/admin?' . http_build_query(array_merge(
    $productQueryParams, ['product_export' => '1']
));



/* SALES HISTORY */
$salesSearch = trim((string)($_GET['sales_q'] ?? ''));
$salesWhere = ["pc.sold_at IS NOT NULL"];
$salesParams = [];

if ($salesSearch !== '') {
    $salesWhere[] = "(
        pc.code_value LIKE :sq1
        OR p.product_name LIKE :sq2
        OR p.model LIKE :sq3
        OR m.company_name LIKE :sq4
        OR seller.full_name LIKE :sq5
        OR seller.username LIKE :sq6
    )";
    for ($i = 1; $i <= 6; $i++) {
        $salesParams["sq$i"] = '%' . $salesSearch . '%';
    }
}

$salesWhereSql = 'WHERE ' . implode(' AND ', $salesWhere);

/* SALES HISTORY EXCEL EXPORT */
if (
    ($_GET['tab'] ?? '') === 'sales'
    && ($_GET['sales_export'] ?? '') === '1'
) {
    $exportStmt = $pdo->prepare(
        "SELECT
            pc.sold_at,
            pc.code_value,
            pc.code_type,
            p.product_name,
            p.model,
            m.company_name,
            seller.full_name AS seller_name,
            seller.username AS seller_username
         FROM product_codes pc
         INNER JOIN products p ON p.id = pc.product_id
         INNER JOIN manufacturers m ON m.id = p.manufacturer_id
         LEFT JOIN users seller ON seller.id = pc.sold_by
         $salesWhereSql
         ORDER BY pc.sold_at DESC, pc.id DESC"
    );

    $exportStmt->execute($salesParams);

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="TMDealer_Sales_' . date('Y-m-d_H-i-s') . '.csv"');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $output = fopen('php://output', 'w');

    // BOM для корректного отображения кириллицы в Excel.
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        'Дата продажи',
        'QR-код',
        'Тип кода',
        'Товар',
        'Модель',
        'Производитель',
        'Продавец',
        'Логин продавца'
    ], ';', '"', '\\');

    $csvCell = static function ($value): string {
        $value = (string)($value ?? '');

        // Защита Excel от выполнения формул из текстовых полей.
        if (preg_match('/^[\s]*[=+\-@]/u', $value)) {
            $value = "'" . $value;
        }

        return $value;
    };

    while ($sale = $exportStmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, [
            $csvCell($sale['sold_at']),
            $csvCell($sale['code_value']),
            $csvCell($sale['code_type']),
            $csvCell($sale['product_name']),
            $csvCell($sale['model']),
            $csvCell($sale['company_name']),
            $csvCell($sale['seller_name']),
            $csvCell($sale['seller_username'])
        ], ';', '"', '\\');
    }

    fclose($output);
    exit;
}


$salesCountStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM product_codes pc
     INNER JOIN products p ON p.id = pc.product_id
     INNER JOIN manufacturers m ON m.id = p.manufacturer_id
     LEFT JOIN users seller ON seller.id = pc.sold_by
     $salesWhereSql"
);
$salesCountStmt->execute($salesParams);
$salesTotal = (int)$salesCountStmt->fetchColumn();

$salesPage = max(1, (int)($_GET['sales_page'] ?? 1));
$salesPerPage = 20;
$salesPages = max(1, (int)ceil($salesTotal / $salesPerPage));
$salesPage = min($salesPage, $salesPages);
$salesOffset = ($salesPage - 1) * $salesPerPage;

$salesStmt = $pdo->prepare(
    "SELECT
        pc.id AS code_id,
        pc.code_value,
        pc.code_type,
        pc.sold_at,
        p.id AS product_id,
        p.product_name,
        p.model,
        m.company_name,
        seller.full_name AS seller_name,
        seller.username AS seller_username
     FROM product_codes pc
     INNER JOIN products p ON p.id = pc.product_id
     INNER JOIN manufacturers m ON m.id = p.manufacturer_id
     LEFT JOIN users seller ON seller.id = pc.sold_by
     $salesWhereSql
     ORDER BY pc.sold_at DESC, pc.id DESC
     LIMIT $salesPerPage OFFSET $salesOffset"
);
$salesStmt->execute($salesParams);
$sales = $salesStmt->fetchAll(PDO::FETCH_ASSOC);

$tab = (string)($_GET['tab'] ?? 'dashboard');
if (!in_array($tab, ['dashboard', 'users', 'business_applications', 'products', 'categories', 'sales', 'qr_orders'], true)) $tab = 'dashboard';

function navUrl(string $tab): string {
    return '/admin?tab=' . urlencode($tab);
}

?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>TMDealer — Администрирование</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f3f6fa;color:#1e293b;font-family:Arial,sans-serif}
header{background:#10243b;color:white;padding:17px 26px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
.brand{font-size:22px;font-weight:800;letter-spacing:.2px}
.who{font-size:13px;color:#dbeafe}
header button{background:#36536e;color:white;border:0;border-radius:7px;padding:10px 15px;cursor:pointer}
nav{background:white;border-bottom:1px solid #e2e8f0;padding:0 26px;display:flex;gap:7px;overflow-x:auto}
nav a{padding:16px 18px;text-decoration:none;color:#475569;font-weight:bold;font-size:14px;white-space:nowrap;border-bottom:3px solid transparent}
nav a.active{color:#175cd3;border-bottom-color:#175cd3}
.wrap{max-width:1500px;margin:auto;padding:25px}
h1{font-size:25px;margin:0 0 7px}
h2{font-size:18px;margin:0 0 17px}
.muted{color:#64748b;font-size:13px}
.notice{padding:13px;border-radius:8px;margin:15px 0;font-size:14px;overflow-wrap:anywhere}
.ok{background:#dcfce7;color:#166534}
.err{background:#fee2e2;color:#991b1b}
.cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:22px 0}
.stat{background:white;border:1px solid #e2e8f0;border-radius:11px;padding:18px;min-width:0}
.stat .number{font-size:28px;font-weight:800;color:#123c60;margin-top:8px}
.stat .label{font-size:13px;color:#64748b}
.panel{background:white;border:1px solid #e2e8f0;border-radius:11px;padding:21px;margin:18px 0;min-width:0}
.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}
input,select,textarea{width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:7px;font:14px Arial}
textarea{min-height:80px}
label{display:block;font-size:13px;font-weight:bold;margin:13px 0 6px}
button,.btn{display:inline-block;background:#123c60;color:white;border:0;border-radius:7px;padding:10px 14px;font-weight:bold;cursor:pointer;text-decoration:none;font-size:13px}
.btn.secondary,button.secondary{background:#475569}
.btn.danger,button.danger{background:#b42318}
.btn.small,button.small{padding:7px 9px;font-size:12px}
.tablewrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;font-size:13px;min-width:760px}
th,td{text-align:left;padding:11px;border-bottom:1px solid #e2e8f0;vertical-align:top}
th{color:#64748b;background:#f8fafc;white-space:nowrap}
.pill{display:inline-block;font-size:11px;padding:5px 8px;border-radius:20px;background:#e2e8f0}
.active{background:#dcfce7;color:#166534}
.pending{background:#fef3c7;color:#92400e}
.blocked,.rejected{background:#fee2e2;color:#991b1b}
.published,.approved{background:#dcfce7;color:#166534}
.draft{background:#fef3c7;color:#92400e}
.code{font-family:monospace;white-space:nowrap}
.actions{display:flex;flex-direction:column;gap:7px;min-width:155px}
.actions form{margin:0}
.filters{display:grid;grid-template-columns:2fr 1fr 1fr auto;gap:9px;align-items:end}
.small{font-size:12px;color:#64748b;margin-top:8px}
.pagination{display:flex;gap:8px;align-items:center;margin-top:18px;flex-wrap:wrap}
.pagination a{padding:8px 12px;border:1px solid #cbd5e1;border-radius:6px;text-decoration:none;color:#123c60}
.pagination strong{padding:8px 12px;background:#123c60;color:white;border-radius:6px}
.barlist{display:flex;flex-direction:column;gap:9px}
.barrow{display:grid;grid-template-columns:105px 1fr 35px;gap:10px;align-items:center;font-size:12px}
.bar{height:10px;background:#e2e8f0;border-radius:10px;overflow:hidden}
.bar span{display:block;height:100%;background:#175cd3}
@media(max-width:1000px){.cards{grid-template-columns:repeat(2,minmax(0,1fr))}.grid{grid-template-columns:1fr}}
@media(max-width:650px){.wrap{padding:15px}.cards{grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}.stat{padding:13px}.stat .number{font-size:23px}.filters{grid-template-columns:1fr 1fr}header{padding:15px}.barrow{grid-template-columns:75px 1fr 25px}}

/* TMDealer product screens */
.product-tabs {
    display:flex;
    gap:8px;
    flex-wrap:wrap;
    margin:20px 0 18px;
    border-bottom:1px solid #dbe4ee;
}
.product-tabs a {
    display:inline-block;
    padding:12px 18px;
    border:1px solid #dbe4ee;
    border-bottom:0;
    border-radius:9px 9px 0 0;
    background:#f8fafc;
    color:#24435f;
    text-decoration:none;
    font-weight:600;
}
.product-tabs a.active {
    background:#fff;
    color:#1261c9;
    box-shadow:inset 0 -3px 0 #2563eb;
}
.product-form-panel,
.product-list-panel {
    display:block;
    width:100%;
    max-width:100%;
    box-sizing:border-box;
}
.product-form-panel form {
    max-width:900px;
}
.product-list-panel .tablewrap {
    width:100%;
    max-width:100%;
    overflow-x:auto;
}
.product-table {
    width:100%;
    min-width:1120px;
    table-layout:auto;
    border-collapse:collapse;
}
.product-table th,
.product-table td {
    padding:11px 12px;
    vertical-align:top;
}
.product-table th {
    white-space:nowrap;
}
.product-table td:nth-child(1),
.product-table td:nth-child(5),
.product-table td:nth-child(6),
.product-table td:nth-child(7) {
    white-space:nowrap;
}
.product-table td:nth-child(2) {
    min-width:220px;
    max-width:320px;
}
.product-table td:nth-child(3) {
    min-width:180px;
    max-width:260px;
}
.product-table td:nth-child(4) {
    min-width:140px;
    max-width:200px;
}
.product-table td:nth-child(5) {
    min-width:190px;
}
.product-table td:last-child {
    min-width:190px;
}
.product-list-panel .filters {
    grid-template-columns:minmax(220px,2fr) repeat(3,minmax(130px,1fr));
}
.product-list-panel .filters .actions {
    grid-column:1 / -1;
    flex-direction:row;
    align-items:center;
    flex-wrap:wrap;
}
@media(max-width:900px) {
    .product-list-panel .filters {
        grid-template-columns:repeat(2,minmax(0,1fr));
    }
}
@media(max-width:600px) {
    .product-tabs a {
        flex:1;
        text-align:center;
        padding:11px 8px;
    }
    .product-list-panel .filters {
        grid-template-columns:1fr;
    }
    .product-list-panel .filters .actions {
        grid-column:auto;
    }
}

</style>
</head>
<body>

<header>
<div>
<div class="brand">TMDealer</div>
<div class="who">Административная панель</div>
</div>
<div style="display:flex;align-items:center;gap:14px">
<span class="who"><?=h($admin['full_name'])?></span>
<form method="post">
<input type="hidden" name="csrf" value="<?=h(csrf())?>">
<input type="hidden" name="action" value="logout">
<button>Выйти</button>
</form>
</div>
</header>

<nav>
<a class="<?= $tab==='dashboard'?'active':'' ?>" href="/admin?tab=dashboard">Dashboard</a>
<a class="<?= $tab==='users'?'active':'' ?>" href="/admin?tab=users">Пользователи</a>
<a class="<?= $tab==='business_applications'?'active':'' ?>" href="/admin?tab=business_applications">Заявки профилей</a>
<a class="<?= $tab==='products'?'active':'' ?>" href="/admin?tab=products">Товары</a>
<a class="<?= $tab==='categories'?'active':'' ?>" href="/admin?tab=categories">Категории</a>
<a class="<?= $tab==='sales'?'active':'' ?>" href="/admin?tab=sales">Продажи</a>
<a class="<?= $tab==='qr_orders'?'active':'' ?>" href="/admin?tab=qr_orders">QR batches / Print</a>
</nav>

<main class="wrap">

<?php if ($ok): ?><div class="notice ok"><?=h($ok)?></div><?php endif; ?>
<?php if ($err): ?><div class="notice err"><?=h($err)?></div><?php endif; ?>

<?php if ($tab === 'dashboard'): ?>

<h1>Dashboard</h1>
<div class="muted">Общая статистика платформы TMDealer.</div>

<div class="cards">
<div class="stat"><div class="label">Всего пользователей</div><div class="number"><?=number_format($stats['users_total'])?></div></div>
<div class="stat"><div class="label">Активные аккаунты</div><div class="number"><?=number_format($stats['users_active'])?></div></div>
<div class="stat"><div class="label">Ожидают подтверждения</div><div class="number"><?=number_format($stats['users_pending'])?></div></div>
<div class="stat"><div class="label">Заблокированные</div><div class="number"><?=number_format($stats['users_blocked'])?></div></div>
<div class="stat"><div class="label">Администраторы</div><div class="number"><?=number_format($stats['admins'])?></div></div>
<div class="stat"><div class="label">Пользователи-производители</div><div class="number"><?=number_format($stats['manufacturers_users'])?></div></div>
<div class="stat"><div class="label">Всего производителей</div><div class="number"><?=number_format($stats['manufacturers_total'])?></div></div>
<div class="stat"><div class="label">Одобренные производители</div><div class="number"><?=number_format($stats['manufacturers_approved'])?></div></div>
<div class="stat"><div class="label">Всего товаров</div><div class="number"><?=number_format($stats['products_total'])?></div></div>
<div class="stat"><div class="label">Опубликованные товары</div><div class="number"><?=number_format($stats['products_published'])?></div></div>
<div class="stat"><div class="label">Товары на рассмотрении</div><div class="number"><?=number_format($stats['products_pending'])?></div></div>
<div class="stat"><div class="label">QR-коды</div><div class="number"><?=number_format($stats['qr_total'])?></div></div>
<div class="stat"><div class="label">Всего сканирований</div><div class="number"><?=number_format($stats['scans_total'])?></div></div>
<div class="stat"><div class="label">Сканирований сегодня</div><div class="number"><?=number_format($stats['scans_today'])?></div></div>
<div class="stat"><div class="label">Категории товаров</div><div class="number"><?=number_format($stats['categories_total'])?></div></div>
</div>

<div class="grid">
<section class="panel">
<h2>Регистрации пользователей</h2>
<div class="cards" style="grid-template-columns:repeat(3,minmax(0,1fr));margin:0">
<div class="stat"><div class="label">Сегодня</div><div class="number"><?=number_format($stats['registrations_today'])?></div></div>
<div class="stat"><div class="label">7 дней</div><div class="number"><?=number_format($stats['registrations_week'])?></div></div>
<div class="stat"><div class="label">30 дней</div><div class="number"><?=number_format($stats['registrations_month'])?></div></div>
</div>
<h2 style="margin-top:22px">Динамика за 14 дней</h2>
<?php
$trendMap = [];
foreach ($registrationTrend as $r) $trendMap[$r['day']] = (int)$r['total'];
$maxTrend = max(1, max($trendMap ?: [0]));
for ($i=13; $i>=0; $i--):
    $day = date('Y-m-d', strtotime("-$i days"));
    $value = $trendMap[$day] ?? 0;
?>
<div class="barrow">
<span><?=date('d.m', strtotime($day))?></span>
<div class="bar"><span style="width:<?=($value/$maxTrend)*100?>%"></span></div>
<strong><?=$value?></strong>
</div>
<?php endfor; ?>
</section>

<section class="panel">
<h2>Последние действия администратора</h2>
<div class="tablewrap">
<table style="min-width:0">
<thead><tr><th>Действие</th><th>Объект</th><th>Пользователь</th><th>Дата</th></tr></thead>
<tbody>
<?php foreach ($recentAudit as $r): ?>
<tr>
<td><?=h($r['action'])?></td>
<td><?=h($r['entity_type'])?> #<?=h($r['entity_id'])?></td>
<td><?=h($r['actor'] ?? 'Удалённый аккаунт')?></td>
<td><?=h($r['created_at'])?></td>
</tr>
<?php endforeach; ?>
<?php if (!$recentAudit): ?><tr><td colspan="4">Записей пока нет.</td></tr><?php endif; ?>
</tbody>
</table>
</div>
</section>
</div>

<?php elseif ($tab === 'users'): ?>

<h1>Управление пользователями</h1>
<div class="muted">Поиск, управление статусами и ролями, восстановление доступа.</div>

<section class="panel">
<form method="get" class="filters">
<input type="hidden" name="tab" value="users">
<div>
<label>Поиск</label>
<input name="q" value="<?=h($search)?>" placeholder="Имя, логин, email или телефон">
</div>
<div>
<label>Статус</label>
<select name="status">
<option value="">Все статусы</option>
<option value="active" <?=$statusFilter==='active'?'selected':''?>>Активные</option>
<option value="pending" <?=$statusFilter==='pending'?'selected':''?>>Ожидают</option>
<option value="blocked" <?=$statusFilter==='blocked'?'selected':''?>>Заблокированные</option>
</select>
</div>
<div>
<label>Роль</label>
<select name="role">
<option value="">Все роли</option>
<option value="admin" <?=$roleFilter==='admin'?'selected':''?>>Администратор</option>
<option value="manufacturer" <?=$roleFilter==='manufacturer'?'selected':''?>>Производитель</option>
<option value="dealer" <?=$roleFilter==='dealer'?'selected':''?>>Дилер</option>
<option value="retail_seller" <?=$roleFilter==='retail_seller'?'selected':''?>>Розничный продавец</option>
<option value="user" <?=$roleFilter==='user'?'selected':''?>>Обычный пользователь</option>
</select>
</div>
<div><button type="submit">Найти</button></div>
</form>
<div class="small">Найдено аккаунтов: <?=number_format($userTotal)?></div>
</section>

<section class="panel">
<div class="tablewrap">
<table>
<thead>
<tr>
<th>ID</th><th>Пользователь</th><th>Контакты</th><th>Роль</th><th>Статус</th><th>Регистрация</th><th>Последний вход</th><th>Управление</th>
</tr>
</thead>
<tbody>
<?php foreach ($users as $u): ?>
<tr>
<td><?= (int)$u['id'] ?></td>
<td><strong><?=h($u['full_name'])?></strong><br><span class="muted">@<?=h($u['username'])?></span></td>
<td><?=h($u['email'] ?? '—')?><br><?=h($u['phone'] ?? '')?></td>
<td>
<?php
$userRoleLabels = [];

if ($u['role'] === 'admin') {
    $userRoleLabels[] = 'Администратор';
} else {
    $manufacturerCount = (int)$u['manufacturer_profile_count'];
    $dealerCount = (int)$u['dealer_profile_count'];
    $sellerCount = (int)$u['retail_seller_profile_count'];

    if ($manufacturerCount > 0 || $u['role'] === 'manufacturer') {
        $userRoleLabels[] = 'Производитель' . ($manufacturerCount > 1 ? ' (' . $manufacturerCount . ' профиля)' : '');
    }
    if ($dealerCount > 0) {
        $userRoleLabels[] = 'Дилер' . ($dealerCount > 1 ? ' (' . $dealerCount . ' профиля)' : '');
    }
    if ($sellerCount > 0) {
        $userRoleLabels[] = 'Розничный продавец' . ($sellerCount > 1 ? ' (' . $sellerCount . ' профиля)' : '');
    }
    if (!$userRoleLabels) {
        $userRoleLabels[] = 'Пользователь';
    }
}
echo h(implode(', ', $userRoleLabels));
?>
</td>
<td><span class="pill <?=h($u['status'])?>"><?=h($u['status'])?></span></td>
<td><?=h($u['created_at'])?></td>
<td><?=h($u['last_login'] ?? '—')?></td>
<td>
<div class="actions">
<?php if ($u['role'] !== 'admin'): ?>
<form method="post">
<input type="hidden" name="csrf" value="<?=h(csrf())?>">
<input type="hidden" name="action" value="update_user">
<input type="hidden" name="user_id" value="<?=(int)$u['id']?>">
<select name="status" aria-label="Статус">
<option value="pending" <?=$u['status']==='pending'?'selected':''?>>Ожидает</option>
<option value="active" <?=$u['status']==='active'?'selected':''?>>Активен</option>
<option value="blocked" <?=$u['status']==='blocked'?'selected':''?>>Заблокирован</option>
</select>
<button class="small" type="submit">Сохранить</button>
</form>
<?php endif; ?>

<?php if ($u['email'] && $u['status'] !== 'blocked'): ?>
<form method="post" onsubmit="return confirm('Отправить ссылку восстановления пароля на email пользователя?')">
<input type="hidden" name="csrf" value="<?=h(csrf())?>">
<input type="hidden" name="action" value="reset_user">
<input type="hidden" name="user_id" value="<?=(int)$u['id']?>">
<button class="secondary small" type="submit">Сбросить пароль</button>
</form>
<?php endif; ?>

<?php if ($u['role'] !== 'admin'): ?>
<form method="post" onsubmit="return confirm('Вы действительно хотите удалить этот аккаунт? Это действие необратимо.')">
<input type="hidden" name="csrf" value="<?=h(csrf())?>">
<input type="hidden" name="action" value="delete_user">
<input type="hidden" name="user_id" value="<?=(int)$u['id']?>">
<button class="danger small" type="submit">Удалить</button>
</form>
<?php endif; ?>
</div>
</td>
</tr>
<?php endforeach; ?>
<?php if (!$users): ?><tr><td colspan="8">Пользователи не найдены.</td></tr><?php endif; ?>
</tbody>
</table>
</div>

<?php if ($pages > 1): ?>
<div class="pagination">
<?php if ($page > 1): ?>
<a href="<?=h('/admin?tab=users&q='.urlencode($search).'&status='.urlencode($statusFilter).'&role='.urlencode($roleFilter).'&page='.($page-1))?>">Назад</a>
<?php endif; ?>
<strong><?=$page?> / <?=$pages?></strong>
<?php if ($page < $pages): ?>
<a href="<?=h('/admin?tab=users&q='.urlencode($search).'&status='.urlencode($statusFilter).'&role='.urlencode($roleFilter).'&page='.($page+1))?>">Далее</a>
<?php endif; ?>
</div>
<?php endif; ?>

</section>

<?php elseif ($tab === 'business_applications'): ?>
<h1>Заявки бизнес-профилей</h1>
<div class="panel"><div class="tablewrap"><table><thead><tr><th>ID / дата</th><th>Тип</th><th>Компания / профиль</th><th>Бренд</th><th>Заявитель</th><th>Статус</th><th>Решение</th></tr></thead><tbody>
<?php foreach ($businessApplications as $ba): ?>
<tr><td>#<?= (int)$ba['id'] ?><div class="small"><?=h($ba['created_at'])?></div></td>
<td><?=h(ucfirst(str_replace('_',' ',$ba['application_type'])))?></td>
<td><strong><?=h($ba['company_name'])?></strong><div class="small"><?=h($ba['country'])?> · <?=h($ba['contact_person'])?></div><div class="small"><?=h($ba['email'])?> · <?=h($ba['phone'])?></div></td>
<td><?=h($ba['brand_name'] ?: (!empty($ba['proposed_brand_name'])?'Новый бренд: '.$ba['proposed_brand_name']:($ba['application_type']==='manufacturer'?'Новый бренд':'—')))?></td>
<td><?=h($ba['applicant_name'])?><div class="small">@<?=h($ba['applicant_username'])?></div></td>
<td><span class="badge <?=h($ba['status'])?>"><?=h($ba['status'])?></span><?php if($ba['review_comment']):?><div class="small"><?=h($ba['review_comment'])?></div><?php endif;?></td>
<td><?php if($ba['status']==='pending'): ?><form method="post" class="actions"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="application_id" value="<?=(int)$ba['id']?>"><button name="action" value="approve_business_application" onclick="return confirm('Одобрить заявку?')">Одобрить</button><textarea name="review_comment" rows="2" maxlength="2000" placeholder="Причина отклонения"></textarea><button class="danger" name="action" value="reject_business_application" onclick="return confirm('Отклонить заявку?')">Отклонить</button></form><?php else: ?>—<?php endif;?></td></tr>
<?php endforeach; ?>
<?php if (!$businessApplications): ?><tr><td colspan="7">Заявок пока нет.</td></tr><?php endif; ?>
</tbody></table></div></div>

<?php elseif ($tab === 'categories'): ?>

<?php
$editCategoryId = (int)($_GET['edit_category'] ?? 0);
$editCategory = null;
if ($editCategoryId > 0) {
    $st=$pdo->prepare("SELECT c.id,c.category_name,c.slug,c.parent_id,c.status,
        (SELECT category_name FROM category_translations WHERE category_id=c.id AND language_code='en' LIMIT 1) AS name_en,
        (SELECT category_name FROM category_translations WHERE category_id=c.id AND language_code='ru' LIMIT 1) AS name_ru,
        (SELECT category_name FROM category_translations WHERE category_id=c.id AND language_code='tk' LIMIT 1) AS name_tk
        FROM categories c WHERE c.id=:id LIMIT 1");
    $st->execute(['id'=>$editCategoryId]); $editCategory=$st->fetch(PDO::FETCH_ASSOC) ?: null;
}
$categoryRows=$pdo->query("SELECT c.id,c.category_name,c.slug,c.parent_id,c.status,p.category_name AS parent_name,
    (SELECT category_name FROM category_translations WHERE category_id=c.id AND language_code='en' LIMIT 1) AS name_en,
    (SELECT category_name FROM category_translations WHERE category_id=c.id AND language_code='ru' LIMIT 1) AS name_ru,
    (SELECT category_name FROM category_translations WHERE category_id=c.id AND language_code='tk' LIMIT 1) AS name_tk
    FROM categories c LEFT JOIN categories p ON p.id=c.parent_id
    ORDER BY COALESCE(p.category_name,c.category_name),c.parent_id,c.category_name")->fetchAll(PDO::FETCH_ASSOC);
$parentOptions=$pdo->query("SELECT id,category_name FROM categories WHERE status='active' ORDER BY category_name")->fetchAll(PDO::FETCH_ASSOC);
?>
<h1>Категории товаров</h1>
<div class="muted">Управление категориями и подкатегориями. Названия обязательны на русском, английском и туркменском языках.</div>
<section class="panel" style="margin-top:20px">
<h2><?=$editCategory ? 'Редактировать категорию' : 'Добавить категорию'?></h2>
<form method="post" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px">
<input type="hidden" name="csrf" value="<?=h(csrf())?>">
<input type="hidden" name="action" value="save_category">
<input type="hidden" name="category_id" value="<?=(int)($editCategory['id'] ?? 0)?>">
<label>English name *<input name="name_en" maxlength="200" required value="<?=h($editCategory['name_en'] ?? $editCategory['category_name'] ?? '')?>"></label>
<label>Русское название *<input name="name_ru" maxlength="200" required value="<?=h($editCategory['name_ru'] ?? '')?>"></label>
<label>Türkmençe ady *<input name="name_tk" maxlength="200" required value="<?=h($editCategory['name_tk'] ?? '')?>"></label>
<label>Slug (оставьте пустым для автоматического создания)<input name="slug" maxlength="200" pattern="[a-z0-9]+(?:-[a-z0-9]+)*" placeholder="network-equipment" value="<?=h($editCategory['slug'] ?? '')?>"></label>
<label>Родительская категория<select name="parent_id"><option value="0">— Корневая категория —</option>
<?php foreach($parentOptions as $parent): if((int)$parent['id']===(int)($editCategory['id']??0)) continue; ?>
<option value="<?=(int)$parent['id']?>" <?=((int)($editCategory['parent_id']??0)===(int)$parent['id'])?'selected':''?>><?=h($parent['category_name'])?></option>
<?php endforeach; ?></select></label>
<div style="display:flex;align-items:end;gap:10px"><button type="submit"><?=$editCategory ? 'Сохранить изменения' : 'Добавить категорию'?></button><?php if($editCategory): ?><a href="/admin?tab=categories">Отмена</a><?php endif; ?></div>
</form>
</section>
<section class="panel" style="margin-top:20px">
<h2>Список категорий</h2>
<div class="tablewrap"><table><thead><tr><th>ID</th><th>English</th><th>Русский</th><th>Türkmençe</th><th>Родитель</th><th>Статус</th><th>Действия</th></tr></thead><tbody>
<?php foreach($categoryRows as $cat): ?>
<tr><td><?=(int)$cat['id']?></td><td><?=h($cat['name_en'] ?: $cat['category_name'])?></td><td><?=h($cat['name_ru'] ?: '—')?></td><td><?=h($cat['name_tk'] ?: '—')?></td><td><?=h($cat['parent_name'] ?: '—')?></td><td><?=h($cat['status'])?></td><td><a href="/admin?tab=categories&edit_category=<?=(int)$cat['id']?>">Изменить</a><form method="post" style="display:inline" onsubmit="return confirm('Изменить статус категории?')"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="toggle_category"><input type="hidden" name="category_id" value="<?=(int)$cat['id']?>"><button type="submit"><?=($cat['status']==='active')?'Отключить':'Активировать'?></button></form></td></tr>
<?php endforeach; ?>
<?php if(!$categoryRows): ?><tr><td colspan="7">Категорий пока нет.</td></tr><?php endif; ?>
</tbody></table></div>
</section>

<?php elseif ($tab === 'products'): ?>


<h1>Управление товарами</h1>
<div class="muted">Добавление товаров и кодов маркировки TMDealer.</div>

<?php
$productView = (string)($_GET['product_view'] ?? 'list');
if (!in_array($productView, ['list', 'add'], true)) $productView = 'list';
?>

<nav class="product-tabs">
<a class="<?=$productView === 'list' ? 'active' : ''?>" href="/admin?tab=products&product_view=list">☷ Список товаров</a>
<a class="<?=$productView === 'add' ? 'active' : ''?>" href="/admin?tab=products&product_view=add">＋ Добавить товар</a>
</nav>

<?php if ($productView === 'add'): ?>
<section class="panel product-form-panel">
<h2>Добавить товар</h2>
<form method="post">
<input type="hidden" name="csrf" value="<?=h(csrf())?>">
<input type="hidden" name="action" value="add_product">
<label>Наименование товара *</label>
<input name="product_name" maxlength="255" required>
<label>Модель / артикул</label>
<input name="model" maxlength="150">
<label>Заводской штрихкод (EAN / UPC / Code 128)</label>
<input name="barcode" maxlength="255" autocomplete="off">
<label>Производитель *</label>
<select name="manufacturer_id" required>
<option value="">Выберите производителя</option>
<?php foreach ($manufacturers as $m): ?>
<option value="<?=(int)$m['id']?>"><?=h($m['company_name'])?> (<?=h($m['registration_number'])?>)</option>
<?php endforeach; ?>
</select>
<label>Категория *</label>
<select name="category_id" required>
<option value="">Выберите категорию</option>
<?php foreach ($categories as $c): ?>
<option value="<?=(int)$c['id']?>"><?=h($c['category_name'])?></option>
<?php endforeach; ?>
</select>
<label>Описание</label>
<textarea name="description"></textarea>
<label>Страна происхождения</label>
<input name="country_of_origin" value="Turkmenistan" maxlength="100">
<label>Статус</label>
<select name="status">
<option value="draft">Черновик</option>
<option value="published">Опубликован</option>
</select>
<div class="small">Код QR создаётся автоматически.</div>
<p><button type="submit">Сохранить товар</button></p>
</form>
</section>
<?php else: ?>

<section class="panel product-list-panel">
<h2>Товары <span class="muted">(найдено: <?=number_format($productTotal, 0, '.', ' ')?>)</span></h2>

<form method="get" class="filters">
<input type="hidden" name="tab" value="products">
<div>
<label>Поиск</label>
<input name="product_q" value="<?=h($productSearch)?>"
       placeholder="Товар, модель, производитель, категория или QR">
</div>
<div>
<label>Статус</label>
<select name="product_status">
<option value="active" <?=$productStatus === 'active' ? 'selected' : ''?>>Активные</option>
<option value="archived" <?=$productStatus === 'archived' ? 'selected' : ''?>>Архив</option>
<option value="all" <?=$productStatus === 'all' ? 'selected' : ''?>>Все статусы</option>
<option value="draft" <?=$productStatus === 'draft' ? 'selected' : ''?>>Черновик</option>
<option value="pending" <?=$productStatus === 'pending' ? 'selected' : ''?>>На проверке</option>
<option value="published" <?=$productStatus === 'published' ? 'selected' : ''?>>Опубликован</option>
<option value="rejected" <?=$productStatus === 'rejected' ? 'selected' : ''?>>Отклонён</option>
</select>
</div>
<div>
<label>Сортировка</label>
<select name="product_sort">
<option value="id" <?=$productSort === 'id' ? 'selected' : ''?>>ID</option>
<option value="name" <?=$productSort === 'name' ? 'selected' : ''?>>Название</option>
<option value="manufacturer" <?=$productSort === 'manufacturer' ? 'selected' : ''?>>Производитель</option>
<option value="category" <?=$productSort === 'category' ? 'selected' : ''?>>Категория</option>
<option value="status" <?=$productSort === 'status' ? 'selected' : ''?>>Статус</option>
<option value="created" <?=$productSort === 'created' ? 'selected' : ''?>>Дата создания</option>
<option value="sales" <?=$productSort === 'sales' ? 'selected' : ''?>>Количество продаж</option>
</select>
</div>
<div>
<label>Порядок</label>
<select name="product_dir">
<option value="desc" <?=$productDir === 'desc' ? 'selected' : ''?>>По убыванию</option>
<option value="asc" <?=$productDir === 'asc' ? 'selected' : ''?>>По возрастанию</option>
</select>
</div>
<div class="actions">
<button type="submit">Применить</button>
<a class="button" href="<?=h($productExportUrl)?>">Экспорт CSV</a>
</div>
</form>

<div class="tablewrap">
<table class="product-table">
<thead>
<tr>
<th>ID</th><th>Товар</th><th>Производитель</th><th>Категория</th>
<th>QR batch</th><th>Продажи</th><th>Статус</th><th>Действия</th>
</tr>
</thead>
<tbody>
<?php foreach ($products as $p): ?>
<tr>
<td><?=(int)$p['id']?></td>
<td><strong><?=h($p['product_name'])?></strong><br>
<span class="muted"><?=h($p['model'] ?? '')?></span></td>
<td><?=h($p['company_name'])?></td>
<td><?=h($p['category_name'])?></td>
<td>Managed in QR batches</td>
<td><?=(int)$p['sales_count']?></td>
<td><span class="pill <?=h($p['status'])?>"><?=h($p['status'])?></span></td>
<td>
<div class="actions">
<span class="muted">Use QR batches</span>

<?php if ($p['status'] === 'pending'): ?>
<form method="post" action="/admin?tab=products" onsubmit="return confirm('&#1054;&#1076;&#1086;&#1073;&#1088;&#1080;&#1090;&#1100; &#1090;&#1086;&#1074;&#1072;&#1088; &#1080; &#1086;&#1087;&#1091;&#1073;&#1083;&#1080;&#1082;&#1086;&#1074;&#1072;&#1090;&#1100;?');">
<input type="hidden" name="csrf" value="<?=h(csrf())?>">
<input type="hidden" name="action" value="approve_product">
<input type="hidden" name="product_id" value="<?=(int)$p['id']?>">
<button type="submit">&#1054;&#1076;&#1086;&#1073;&#1088;&#1080;&#1090;&#1100; / &#1054;&#1087;&#1091;&#1073;&#1083;&#1080;&#1082;&#1086;&#1074;&#1072;&#1090;&#1100;</button>
</form>
<form method="post" action="/admin?tab=products" onsubmit="return confirm('&#1054;&#1090;&#1082;&#1083;&#1086;&#1085;&#1080;&#1090;&#1100; &#1090;&#1086;&#1074;&#1072;&#1088;?');">
<input type="hidden" name="csrf" value="<?=h(csrf())?>">
<input type="hidden" name="action" value="reject_product">
<input type="hidden" name="product_id" value="<?=(int)$p['id']?>">
<textarea name="rejection_reason" rows="2" maxlength="2000" required placeholder="&#1055;&#1088;&#1080;&#1095;&#1080;&#1085;&#1072; &#1086;&#1090;&#1082;&#1083;&#1086;&#1085;&#1077;&#1085;&#1080;&#1103;"></textarea>
<button type="submit" class="danger">&#1054;&#1090;&#1082;&#1083;&#1086;&#1085;&#1080;&#1090;&#1100;</button>
</form>
<?php endif; ?>

<?php if ($p['status'] !== 'archived'): ?>
<form method="post" action="/admin?tab=products"
      onsubmit="return confirm('Переместить товар в архив? QR-коды и история сохранятся.');">
<input type="hidden" name="csrf" value="<?=h(csrf())?>">
<input type="hidden" name="action" value="archive_product">
<input type="hidden" name="product_id" value="<?=(int)$p['id']?>">
<button type="submit">В архив</button>
</form>
<?php endif; ?>

<span class="muted">Deletion disabled: archive the product to preserve QR codes and history.</span>
</div>
</td>
</tr>
<?php endforeach; ?>

<?php if (!$products): ?>
<tr><td colspan="8">Товары не найдены.</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>

<?php if ($productPages > 1): ?>
<div class="pagination">
<span class="muted">Страница <?=$productPage?> из <?=$productPages?></span>
<?php if ($productPage > 1): ?>
<a href="<?=h('/admin?' . http_build_query(array_merge($productQueryParams, ['product_page' => $productPage - 1])))?>">← Назад</a>
<?php endif; ?>
<?php if ($productPage < $productPages): ?>
<a href="<?=h('/admin?' . http_build_query(array_merge($productQueryParams, ['product_page' => $productPage + 1])))?>">Далее →</a>
<?php endif; ?>
</div>
<?php endif; ?>
</section>
</section>
<?php endif; ?>

<?php elseif ($tab === 'qr_orders'): ?>
<h1>QR production batches &amp; print jobs</h1>
<p class="muted">Approve a fixed label quantity, generate QR codes once, export the print job and record the printer's verified result.</p>
<?php
$batchRows=$pdo->query("SELECT pb.*,p.product_name,m.company_name,(SELECT COUNT(*) FROM product_codes pc WHERE pc.batch_id=pb.id AND pc.code_type='QR') AS qr_count FROM product_batches pb JOIN products p ON p.id=pb.product_id JOIN manufacturers m ON m.id=p.manufacturer_id ORDER BY FIELD(pb.status,'pending','approved','generated','printing','printed','closed','cancelled'),pb.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$jobRows=$pdo->query("SELECT j.*,pb.batch_number,p.product_name FROM qr_print_jobs j JOIN product_batches pb ON pb.id=j.batch_id JOIN products p ON p.id=pb.product_id ORDER BY j.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
?>
<section class="panel"><h2>Production batches</h2><div class="tablewrap"><table><thead><tr><th>Batch</th><th>Product / manufacturer</th><th>Production</th><th>Labels</th><th>QR generated</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach($batchRows as $b):?><tr><td><?=h($b['batch_number'])?></td><td><b><?=h($b['product_name'])?></b><br><?=h($b['company_name'])?></td><td><?=(int)$b['production_quantity']?></td><td><?=(int)$b['label_quantity']?></td><td><?=(int)$b['qr_count']?></td><td><?=h($b['status'])?></td><td><div class="actions">
<?php if($b['status']==='pending'):?><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="approve_qr_batch"><input type="hidden" name="batch_id" value="<?=(int)$b['id']?>"><button>Approve batch</button></form><?php endif;?>
<?php if($b['status']==='approved' && (int)$b['qr_count']===0):?><form method="post" onsubmit="return confirm('Generate exactly <?= (int)$b['label_quantity']?> unique QR codes once?')"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="generate_qr_batch"><input type="hidden" name="batch_id" value="<?=(int)$b['id']?>"><button>Generate QR codes</button></form><?php endif;?>
</div></td></tr><?php endforeach;?>
<?php if(!$batchRows):?><tr><td colspan="7">No batches submitted.</td></tr><?php endif;?></tbody></table></div></section>
<section class="panel"><h2>Print jobs</h2><div class="tablewrap"><table><thead><tr><th>Job</th><th>Product</th><th>Requested</th><th>Printed</th><th>Failed</th><th>Status</th><th>Actions / result</th></tr></thead><tbody>
<?php foreach($jobRows as $j):?><tr><td><?=h($j['job_number'])?></td><td><?=h($j['product_name'])?></td><td><?=(int)$j['requested_count']?></td><td><?=(int)$j['printed_count']?></td><td><?=(int)$j['failed_count']?></td><td><?=h($j['status'])?></td><td><div class="actions"><a href="/admin?print_job=<?=(int)$j['id']?>" target="_blank" rel="noopener">Print labels</a><a href="/admin?print_job=<?=(int)$j['id']?>&amp;format=csv">CSV</a>
<?php if(in_array($j['status'],['prepared','printing'],true)):?><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="complete_qr_print"><input type="hidden" name="batch_id" value="<?=(int)$j['batch_id']?>"><input type="hidden" name="job_id" value="<?=(int)$j['id']?>"><label>Printed</label><input type="number" name="printed_count" min="0" max="<?=(int)$j['requested_count']?>" required><label>Failed</label><input type="number" name="failed_count" min="0" max="<?=(int)$j['requested_count']?>" required><button type="submit">Record result</button></form><?php endif;?>
<?php if($j['status']==='partial' && (int)$j['failed_count']>0):?><form method="post" onsubmit="return confirm('Create a replacement job with new QR values?')"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="create_replacement_job"><input type="hidden" name="batch_id" value="<?=(int)$j['batch_id']?>"><input type="hidden" name="job_id" value="<?=(int)$j['id']?>"><label>Manager secret</label><input type="password" name="manager_secret" required autocomplete="off"><label>Reason</label><textarea name="authorization_reason" maxlength="1000" required></textarea><button type="submit">Authorize replacement</button></form><?php endif;?></div></td></tr><?php endforeach;?>
<?php if(!$jobRows):?><tr><td colspan="7">No print jobs yet.</td></tr><?php endif;?></tbody></table></div></section>

<?php elseif ($tab === 'sales'): ?>

<h1>История продаж</h1>
<div class="muted">Все QR-коды, зарегистрированные как проданные, с датой и данными продавца.</div>

<section class="panel">
<form method="get" class="filters">
<input type="hidden" name="tab" value="sales">
<div>
<label>Поиск</label>
<input
    name="sales_q"
    value="<?=h($salesSearch)?>"
    placeholder="QR-код, товар, модель, производитель или продавец">
</div>
<div></div>
<div></div>
<div><button type="submit">Найти</button></div>
</form>
<form method="get" style="margin-top:12px;">
<input type="hidden" name="tab" value="sales">
<input type="hidden" name="sales_q" value="<?=h($salesSearch)?>">
<input type="hidden" name="sales_export" value="1">
<button type="submit">Экспорт в Excel</button>
</form>
<div class="small">
Всего зарегистрированных продаж: <?=number_format($salesTotal)?>
</div>
</section>

<section class="panel">
<div class="tablewrap">
<table>
<thead>
<tr>
<th>Дата продажи</th>
<th>QR-код</th>
<th>Товар</th>
<th>Производитель</th>
<th>Продавец</th>
</tr>
</thead>
<tbody>
<?php foreach ($sales as $sale): ?>
<tr>
<td><?=h($sale['sold_at'])?></td>
<td>
<strong class="code"><?=h($sale['code_value'])?></strong>
<br><span class="muted"><?=h($sale['code_type'])?></span>
</td>
<td>
<strong><?=h($sale['product_name'])?></strong>
<br><span class="muted"><?=h($sale['model'] ?? '—')?></span>
</td>
<td><?=h($sale['company_name'])?></td>
<td>
<?php if ($sale['seller_name']): ?>
<strong><?=h($sale['seller_name'])?></strong>
<br><span class="muted">@<?=h($sale['seller_username'] ?? '')?></span>
<?php else: ?>
<span class="muted">Аккаунт удалён или недоступен</span>
<?php endif; ?>
</td>
</tr>
<?php endforeach; ?>

<?php if (!$sales): ?>
<tr><td colspan="5">Продаж пока нет.</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>

<?php if ($salesPages > 1): ?>
<div class="pagination">
<?php if ($salesPage > 1): ?>
<a href="<?=h('/admin?tab=sales&sales_q='.urlencode($salesSearch).'&sales_page='.($salesPage-1))?>">Назад</a>
<?php endif; ?>
<strong><?=$salesPage?> / <?=$salesPages?></strong>
<?php if ($salesPage < $salesPages): ?>
<a href="<?=h('/admin?tab=sales&sales_q='.urlencode($salesSearch).'&sales_page='.($salesPage+1))?>">Далее</a>
<?php endif; ?>
</div>
<?php endif; ?>
</section>

<?php endif; ?>

</main>
</body>
</html>
