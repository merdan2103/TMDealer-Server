<?php
declare(strict_types=1);
require_once '/var/www/tmdealer/app/auth.php';
tm_start_session();
$u=tm_current_user();
if(!$u){header('Location: /login?return=%2Fretail-seller');exit;}
$lang=$_SESSION['lang']??'en';
if(!in_array($lang,['en','ru','tk'],true))$lang='en';
if(isset($_GET['lang'])&&in_array((string)$_GET['lang'],['en','ru','tk'],true)){$_SESSION['lang']=(string)$_GET['lang'];header('Location: /retail-seller'.(isset($_GET['view'])?'#'.rawurlencode((string)$_GET['view']):''),true,303);exit;}
$rt=[
'en'=>['title'=>'Retail Seller workspace','heading'=>'Retail Seller Dashboard','subtitle'=>'Scan product QR codes and register sales','role'=>'Retail Seller','status'=>'Approved business profile','eyebrow'=>'TMDEALER · PRODUCT AUTHENTICITY','active'=>'Active profile','qr'=>'Product QR code','placeholder'=>'Enter or scan a code','camera'=>'Start camera','stop'=>'Stop','consent'=>'The buyer agrees to leave contact details','name'=>'Buyer name','phone'=>'Phone','sell'=>'Sold — register sale','waiting'=>'Waiting for QR code.','empty'=>'No approved Retail Seller profile. Submit an application in Business Profiles.','account'=>'Open business profiles','no_profile'=>'No approved business profile','camera_unsupported'=>'Camera scanning is not supported by this browser. Enter the code manually.','qr_scanned'=>'QR code scanned. Press “Sold” to register the sale.','camera_denied'=>'Camera access failed. Allow camera access and use HTTPS.','enter_qr'=>'Enter or scan a QR code first.','enter_contact'=>'Enter the buyer name or phone number.','sale_registered'=>'Sale registered. QR code has been used.','sale_error'=>'Could not register the sale.'],
'ru'=>['title'=>'Кабинет продавца','heading'=>'Кабинет розничного продавца','subtitle'=>'Сканирование QR-кодов товаров и регистрация продаж','role'=>'Розничный продавец','status'=>'Бизнес-профиль подтверждён','eyebrow'=>'TMDEALER · ПОДЛИННОСТЬ ТОВАРОВ','active'=>'Активный профиль','qr'=>'QR-код товара','placeholder'=>'Введите или отсканируйте код','camera'=>'Включить камеру','stop'=>'Остановить','consent'=>'Покупатель согласен оставить контакты','name'=>'Имя покупателя','phone'=>'Телефон','sell'=>'Продано — зарегистрировать продажу','waiting'=>'Ожидание QR-кода.','empty'=>'Нет одобренного профиля Retail Seller. Подайте заявку в разделе «Бизнес-профили».','account'=>'Открыть бизнес-профили','no_profile'=>'Нет подтверждённого бизнес-профиля','camera_unsupported'=>'Этот браузер не поддерживает сканирование камерой. Введите код вручную.','qr_scanned'=>'QR-код считан. Нажмите «Продано» для регистрации продажи.','camera_denied'=>'Нет доступа к камере. Разрешите доступ и используйте HTTPS.','enter_qr'=>'Введите или отсканируйте QR-код.','enter_contact'=>'Укажите имя или телефон покупателя.','sale_registered'=>'Продажа зарегистрирована. QR-код использован.','sale_error'=>'Не удалось зарегистрировать продажу.'],
'tk'=>['title'=>'Bölek satujy paneli','heading'=>'Bölek satujynyň paneli','subtitle'=>'Harytlaryň QR kodlaryny skanirlemek we satuwy bellige almak','role'=>'Bölek satujy','status'=>'Iş profili tassyklandy','eyebrow'=>'TMDEALER · HARYTLARYŇ HAKYKYLYGY','active'=>'Işjeň profil','qr'=>'Harydyň QR kody','placeholder'=>'Kody giriziň ýa-da skanirläň','camera'=>'Kamerany açmak','stop'=>'Duruzmak','consent'=>'Alyjy aragatnaşyk maglumatlaryny bermäge razy','name'=>'Alyjynyň ady','phone'=>'Telefon','sell'=>'Satylan — satuwy bellige al','waiting'=>'QR koduna garaşylýar.','empty'=>'Tassyklanan Retail Seller profili ýok. «Iş profilleri» bölüminde arza beriň.','account'=>'Iş profillerini aç','no_profile'=>'Tassyklanan iş profili ýok','camera_unsupported'=>'Bu brauzer kameradan skanirlemegi goldamaýar. Kody el bilen giriziň.','qr_scanned'=>'QR kod skanirlendi. Satuwy bellige almak üçin «Satylan» düwmesine basyň.','camera_denied'=>'Kamera elýeterli däl. Kamera rugsadyny beriň we HTTPS ulanyň.','enter_qr'=>'Ilki QR kody giriziň ýa-da skanirläň.','enter_contact'=>'Alyjynyň adyny ýa-da telefon belgisini giriziň.','sale_registered'=>'Satuw bellige alyndy. QR kod ulanyldy.','sale_error'=>'Satuwy bellige alyp bolmady.']][$lang];
if(($u['role']??'')!=='user'){http_response_code(403);exit('Buyer account required');}
$db=tm_db();
$q=$db->prepare("SELECT id,company_name FROM business_profiles WHERE user_id=:u AND profile_type='retail_seller' AND status='approved' ORDER BY is_default DESC,id");
$q->execute(['u'=>$u['id']]);
$profiles=$q->fetchAll(PDO::FETCH_ASSOC);
$ids=array_map(fn($p)=>(int)$p['id'],$profiles);
$active=(int)($_SESSION['active_retail_seller_profile_id']??0);
if(!in_array($active,$ids,true))$active=$ids[0]??0;
if($active)$_SESSION['active_retail_seller_profile_id']=$active;
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='select'){
    if(!tm_csrf_validate((string)($_POST['csrf_token']??'')))exit('Invalid CSRF');
    $id=(int)($_POST['profile_id']??0);
    if(!in_array($id,$ids,true))exit('Invalid profile');
    $_SESSION['active_retail_seller_profile_id']=$id;
    header('Location: /retail-seller',true,303);exit;
}
$csrf=tm_csrf_token();
$sellerSales = [];
$sellerSaleCount = 0;
$sellerTodayCount = 0;
if ($active) {
    try {
        $st = $db->prepare("SELECT COUNT(*) FROM product_sales WHERE seller_profile_id=:pid");
        $st->execute(['pid'=>$active]);
        $sellerSaleCount = (int)$st->fetchColumn();
        $st = $db->prepare("SELECT COUNT(*) FROM product_sales WHERE seller_profile_id=:pid AND DATE(sold_at)=CURDATE()");
        $st->execute(['pid'=>$active]);
        $sellerTodayCount = (int)$st->fetchColumn();
        $st = $db->prepare("SELECT ps.sold_at,CASE WHEN ps.buyer_consent = 1 THEN ps.buyer_name ELSE NULL END AS buyer_name,CASE WHEN ps.buyer_consent = 1 THEN ps.buyer_phone ELSE NULL END AS buyer_phone,p.product_name,p.model,pc.code_value FROM product_sales ps JOIN products p ON p.id=ps.product_id JOIN product_codes pc ON pc.id=ps.product_code_id WHERE ps.seller_profile_id=:pid ORDER BY ps.sold_at DESC,ps.id DESC LIMIT 100");
        $st->execute(['pid'=>$active]);
        $sellerSales = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('TMDealer retail seller history: '.$e->getMessage());
    }
}

function rh($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$workspaceTitle=$rt['title'];
$workspaceActive='overview';
$workspaceCustomNav = [
 ['key'=>'overview','href'=>'/retail-seller#overview','label'=>['en'=>'Dashboard','ru'=>'Панель управления','tk'=>'Dolandyryş paneli'],'icon'=>'▦'],
 ['key'=>'sales-history','href'=>'/retail-seller#sales-history','label'=>['en'=>'Sales History','ru'=>'История продаж','tk'=>'Satuw taryhy'],'icon'=>'◷'],
 ['key'=>'retail','href'=>'/retail-seller#retail-tools','label'=>['en'=>'Register a Sale','ru'=>'Регистрация продажи','tk'=>'Satuwy bellige almak'],'icon'=>'▣'],
 ['key'=>'profiles','href'=>'/account#business-profiles','label'=>['en'=>'Business Profiles','ru'=>'Бизнес-профили','tk'=>'Iş profilleri'],'icon'=>'▧'],
 ['key'=>'account','href'=>'/account#account-settings','label'=>['en'=>'Account Settings','ru'=>'Настройки аккаунта','tk'=>'Hasap sazlamalary'],'icon'=>'⚙'],
 ['key'=>'verify','href'=>'/verify','label'=>['en'=>'Verify Product','ru'=>'Проверить товар','tk'=>'Harydy barlamak'],'icon'=>'⌕'],
];
$workspaceUser=$u;
$workspaceHasRetailSeller=true;
$workspaceHasBusinessProfiles=true;
$workspaceLang=$lang;
?>
<!doctype html>
<html lang="<?=rh($lang)?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=rh($rt['title'])?> — TMDealer</title>
<link rel="stylesheet" href="/assets/role-workspace.css">
<style>
.retail-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:22px}
.retail-heading h1{margin:0 0 7px}
.retail-heading p{margin:0;color:#64748b}
.retail-panel label{display:block;margin:16px 0 7px;font-weight:700}
.retail-panel input,.retail-panel select{width:100%;padding:12px 13px;border:1px solid #ccd6e0;border-radius:9px;font:inherit;box-sizing:border-box}
.retail-panel input[type=checkbox]{width:auto}
.retail-panel button{padding:12px 17px;margin:12px 8px 0 0;border:0;border-radius:9px;background:#175cd3;color:white;font-weight:700;font-size:14px;cursor:pointer}
.retail-panel video{width:100%;max-height:360px;background:#111;margin-top:14px;border-radius:12px}
.retail-panel .msg{padding:13px 15px;background:#eef4fa;margin-top:16px;border-radius:9px;white-space:pre-wrap}
.retail-panel .err{background:#fff0f0;color:#a52d36}
.retail-empty{padding:14px 16px;background:#fff0f0;color:#a52d36;border-radius:10px}
@media(max-width:600px){.retail-heading{display:block}.retail-panel{padding:18px!important}}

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
.cards.seller-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:0 0 17px}
.cards.seller-stats .card{position:relative;min-width:0;min-height:110px;padding:19px 21px;border:1px solid #dceafa;border-radius:18px;background:linear-gradient(135deg,#fff,#f2f8ff);box-shadow:0 8px 22px #174e8010;color:#657894;font-size:13px}
.cards.seller-stats .card:nth-child(2){background:linear-gradient(135deg,#f1fff5,#e3f8e9)}
.cards.seller-stats .card:nth-child(3){background:linear-gradient(135deg,#fffaf0,#fff2dc)}
.cards.seller-stats .card:nth-child(4){background:linear-gradient(135deg,#f5faff,#e5f3ff)}
.cards.seller-stats .card:before{display:none}
.cards.seller-stats .card strong{display:block;margin-top:15px;color:#102b55;font-size:clamp(22px,2vw,31px);overflow-wrap:anywhere}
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
@media(max-width:1100px){.cards.seller-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.dashboard-hero{grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr);gap:18px;padding:22px}.dashboard-scene{height:190px}.overview-lower{grid-template-columns:1fr}}
@media(max-width:680px){.workspace-content{padding:22px 14px 42px}.dashboard-hero{display:grid;grid-template-columns:1fr;padding:22px 19px;gap:14px}.dashboard-hero h1{font-size:26px}.dashboard-scene{height:160px;width:100%;mask-image:none}.dashboard-scene img{width:145%}.dashboard-illustration{min-height:160px}.overview-lower{grid-template-columns:1fr;gap:13px}.overview-panel{padding:18px}.quick-action{min-height:68px}.cards.seller-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:390px){.cards.seller-stats,.quick-grid{grid-template-columns:1fr}}


.cards.seller-stats .card:nth-child(2){background:linear-gradient(135deg,#f1fff5,#e3f8e9)}
.cards.seller-stats .card:nth-child(3){background:linear-gradient(135deg,#fffaf0,#fff2dc)}
.cards.seller-stats .card:nth-child(4){background:linear-gradient(135deg,#fff6f6,#ffe9ed)}
.cards.seller-stats .card strong.seller-profile-value{font-size:clamp(15px,1.5vw,21px);line-height:1.3}
.hero-status.pending{background:#fff7e8;border-color:#f5e1b8;color:#a96809}
.quick-action.primary{background:linear-gradient(110deg,#0866d7,#1688eb);color:#fff;border-color:#0866d7}

</style>
<link rel="stylesheet" href="/assets/buyer-retail-workspace.css">
</head>
<?php require __DIR__ . '/includes/workspace-shell.php'; ?>
<style>
.workspace-view{display:none}.workspace-view.is-active{display:block}.seller-history-panel{overflow-x:auto}.seller-history-table{overflow-x:auto}.seller-history-table table{width:100%;border-collapse:collapse;font-size:13px}.seller-history-table th,.seller-history-table td{text-align:left;padding:11px 9px;border-bottom:1px solid #e8edf3;white-space:nowrap}.seller-history-table small{display:block;color:#64748b}.seller-overview-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}.seller-overview-card{background:#fff;border:1px solid #e5eaf2;border-radius:16px;padding:24px;box-shadow:0 5px 18px #19385a08}.seller-overview-card h2{font-size:18px;margin:12px 0 8px}.seller-overview-card p{color:#64748b;min-height:60px}.seller-card-icon{width:42px;height:42px;display:grid;place-items:center;background:#eaf4fb;border-radius:12px;color:#175cd3;font-size:21px}.seller-primary-action,.seller-secondary-action{display:inline-block;margin-top:8px;padding:11px 14px;border-radius:9px;text-decoration:none;font-weight:700}.seller-primary-action{background:#175cd3;color:#fff}.seller-secondary-action{border:1px solid #d5deea;color:#175cd3}.seller-section-heading{margin-bottom:18px}.seller-section-heading h1{margin:0 0 6px}.seller-section-heading p{color:#64748b;margin:0}@media(max-width:850px){.seller-overview-grid{grid-template-columns:1fr 1fr}}@media(max-width:600px){.seller-overview-grid{grid-template-columns:1fr}}

/* Retail Seller workspace visual refresh */
.workspace-content{padding-top:34px}
.workspace-content .workspace-hero{position:relative;min-height:230px;padding:38px 42px;border:0;border-radius:26px;background:radial-gradient(circle at 88% 18%,rgba(255,255,255,.72),transparent 25%),linear-gradient(115deg,#102f56 0%,#175cd3 58%,#2b8a9e 100%);box-shadow:0 18px 42px rgba(18,55,98,.16);color:#fff}
.workspace-content .workspace-hero:after{content:"";position:absolute;right:7%;bottom:-70px;width:230px;height:230px;border:1px solid rgba(255,255,255,.18);border-radius:50%;box-shadow:0 0 0 28px rgba(255,255,255,.045),0 0 0 58px rgba(255,255,255,.035)}
.workspace-content .workspace-hero h1{position:relative;z-index:1;margin:13px 0 10px;color:#fff;font-size:clamp(30px,3.3vw,42px);letter-spacing:-1.2px}
.workspace-content .workspace-hero p,.workspace-content .workspace-hero-eyebrow{position:relative;z-index:1;color:rgba(255,255,255,.78)}
.workspace-content .workspace-hero-badges{position:relative;z-index:1}
.workspace-content .workspace-role-badge{background:rgba(255,255,255,.13);border-color:rgba(255,255,255,.28);color:#fff}
.seller-overview-grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:20px;margin-top:24px}
.seller-overview-card{position:relative;min-height:220px;padding:27px;border:1px solid #e4eaf2;border-radius:20px;background:linear-gradient(155deg,#fff 0%,#f8fbff 100%);box-shadow:0 8px 26px rgba(22,48,80,.055);transition:transform .18s ease,box-shadow .18s ease}
.seller-overview-card:hover{transform:translateY(-3px);box-shadow:0 14px 32px rgba(22,48,80,.10)}
.seller-card-icon{width:48px;height:48px;border-radius:15px;background:#eaf3ff;color:#175cd3;font-size:23px}
.seller-overview-card h2{margin:17px 0 8px;color:#244362;font-size:15px;letter-spacing:.1px}
.seller-overview-card strong{display:block;color:#175cd3;font-size:40px;line-height:1.15;letter-spacing:-1px}
.seller-overview-card p{min-height:45px;margin:9px 0 12px;color:#718198;font-size:13px;line-height:1.55}
.seller-primary-action,.seller-secondary-action{padding:11px 15px;border-radius:11px;font-size:13px;transition:all .16s ease}
.seller-primary-action{background:#175cd3;box-shadow:0 6px 14px rgba(23,92,211,.18)}
.seller-primary-action:hover{background:#104aa9;transform:translateY(-1px)}
.seller-secondary-action{background:#fff;border-color:#dce6f2;color:#24527e}
.seller-secondary-action:hover{background:#eef6ff;border-color:#b9d4f4}
.seller-section-heading{margin:4px 0 22px}
.seller-section-heading h1{font-size:30px}
.seller-section-heading p{margin:0;color:#718198}
.workspace-content .retail-panel{padding:30px;border:1px solid #e4eaf2;border-radius:20px;box-shadow:0 8px 26px rgba(22,48,80,.055)}
.workspace-content .retail-panel label{margin:18px 0 8px;color:#344a63;font-size:13px}
.workspace-content .retail-panel input:not([type=checkbox]),.workspace-content .retail-panel select{min-height:47px;border:1px solid #d9e2ee;border-radius:11px;background:#fbfdff;padding:12px 14px;outline:none;transition:border-color .15s,box-shadow .15s}
.workspace-content .retail-panel input:focus,.workspace-content .retail-panel select:focus{border-color:#75a9ec;box-shadow:0 0 0 4px rgba(23,92,211,.09)}
.workspace-content .retail-panel button{min-height:44px;padding:12px 18px;border-radius:11px;box-shadow:0 6px 14px rgba(23,92,211,.15)}
.workspace-content .retail-panel button#stop{background:#eef2f7;color:#40536a;box-shadow:none}
.workspace-content .retail-panel video{max-width:620px;display:block;border:1px solid #dce5ef}
.workspace-content .retail-panel .msg{padding:15px 17px;border:1px solid #dbe8f6;background:#f2f7fd;color:#345573;border-radius:12px}
.workspace-content .retail-panel .err{border-color:#f5d0d0;background:#fff3f3;color:#a52d36}
.seller-history-table{border:1px solid #e8edf4;border-radius:14px}
.seller-history-table table{font-size:13px}
.seller-history-table th{background:#f7f9fc;color:#718198;font-size:11px;text-transform:uppercase;letter-spacing:.55px}
.seller-history-table td{color:#344a63}
@media(max-width:850px){.seller-overview-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:600px){.workspace-content .workspace-hero{padding:26px 22px;border-radius:19px}.seller-overview-grid{grid-template-columns:1fr}.seller-overview-card{min-height:0;padding:22px}.workspace-content .retail-panel{padding:20px}}

/* Exact dashboard visual language copied from the Dealer dashboard */
.workspace-content{max-width:1540px;padding:38px 42px 70px;background:radial-gradient(ellipse at 92% 0%,#e1f2ff 0,transparent 34%),linear-gradient(180deg,#f7fbff 0%,#eef6ff 100%)}
.dashboard-hero{position:relative;display:grid;grid-template-columns:minmax(0,.82fr) minmax(0,1.18fr);align-items:center;gap:28px;min-height:250px;padding:24px 30px;margin:0 0 22px;overflow:hidden;border:1px solid #cfe5f8;border-radius:24px;background:linear-gradient(105deg,#e8f5ff 0%,#d9efff 38%,#e8fff2 100%);box-shadow:0 15px 35px #164d8014}
.dashboard-hero:after{content:"";position:absolute;right:30%;top:-260px;width:430px;height:430px;border-radius:50%;background:#20bf6318}
.hero-copy{position:relative;z-index:2;max-width:none;min-width:0}
.dashboard-hero h1{max-width:560px;margin:15px 0 10px;color:#10234b;font-size:clamp(27px,2.5vw,36px);line-height:1.12;letter-spacing:-.7px}
.dashboard-hero p{max-width:440px;color:#304d77;font-size:15px;line-height:1.5}
.hero-eyebrow{color:#41638d;font-size:10px;font-weight:800;letter-spacing:.13em}
.hero-dot{display:inline-block;width:8px;height:8px;margin-right:5px;border-radius:50%;background:#20bf63}
.hero-foot{display:flex;align-items:center;flex-wrap:wrap;gap:9px;margin-top:16px}
.hero-role{display:inline-flex;align-items:center;padding:7px 12px;border:1px solid #d6e5f5;border-radius:20px;background:#fff;color:#175cd3;font-size:11px;font-weight:750}
.hero-status{display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border:1px solid #ccefdc;border-radius:20px;background:#effbf4;color:#14844c;font-size:11px;font-weight:750}
.hero-status i{width:7px;height:7px;border-radius:50%;background:#20bf63}
.hero-status.pending{background:#fff7e8;border-color:#f5e1b8;color:#a96809}
.hero-caption{color:#71839b;font-size:11px}
.dashboard-scene{position:relative;z-index:1;width:100%;height:220px;min-width:0;margin:0;overflow:hidden;border-radius:18px;box-shadow:0 12px 28px #1c54851c;mask-image:linear-gradient(90deg,transparent 0%,#000 10%,#000 100%)}
.dashboard-scene img{position:absolute;top:0;right:0;width:160%;height:100%;max-width:none;max-height:none;object-fit:cover;object-position:right center;display:block}
.stats-heading{display:flex;align-items:end;justify-content:space-between;gap:15px;margin:6px 0 16px}
.stats-heading span{color:#8295b1;font-size:10px;font-weight:800;letter-spacing:.14em}
.stats-heading h2{margin:0;color:#142c52;font-size:22px}
.cards.seller-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:0 0 17px}
.cards.seller-stats .card{position:relative;min-width:0;min-height:110px;padding:19px 21px;border:1px solid #dceafa;border-radius:18px;background:linear-gradient(135deg,#fff,#f2f8ff);box-shadow:0 8px 22px #174e8010;color:#657894;font-size:13px}
.cards.seller-stats .card:nth-child(2){background:linear-gradient(135deg,#f1fff5,#e3f8e9)}
.cards.seller-stats .card:nth-child(3){background:linear-gradient(135deg,#fffaf0,#fff2dc)}
.cards.seller-stats .card:nth-child(4){background:linear-gradient(135deg,#fff6f6,#ffe9ed)}
.cards.seller-stats .card:before{display:none}
.cards.seller-stats .card strong{display:block;margin-top:15px;color:#102b55;font-size:clamp(22px,2vw,31px);overflow-wrap:anywhere}
.cards.seller-stats .card strong.seller-profile-value{font-size:clamp(15px,1.5vw,21px);line-height:1.3}
.company-strip{display:flex;align-items:center;gap:13px;margin:0 0 18px;padding:15px 18px;border:1px solid #d6efdf;border-radius:15px;background:linear-gradient(100deg,#fff,#edfff4)}
.company-icon{display:grid;place-items:center;flex:0 0 36px;height:36px;border-radius:11px;background:#e8f8ef;color:#16804a;font-size:20px;font-weight:800}
.company-strip strong{display:block;color:#142b50;font-size:14px}
.company-strip small{display:block;margin-top:4px;color:#7b8ba4;font-size:12px}
.overview-lower{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(260px,.9fr);gap:18px;margin-top:18px}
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
.quick-action.primary{background:linear-gradient(110deg,#0866d7,#1688eb);color:#fff;border-color:#0866d7}
.quick-action:hover{transform:translateY(-2px);box-shadow:0 8px 18px #0866d71a}
.quick-action span{font-size:21px}
.panel-link{display:inline-block;margin-top:15px;color:#075fc7;font-size:13px;font-weight:750;text-decoration:none}
.empty-note{color:#7b8ba4;font-size:13px}
@media(max-width:1100px){.workspace-content{padding:28px 24px 55px}.cards.seller-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.dashboard-hero{grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr);gap:18px;padding:22px}.dashboard-scene{height:190px}.overview-lower{grid-template-columns:1fr}}
@media(max-width:680px){.workspace-content{padding:22px 14px 42px}.dashboard-hero{display:grid;grid-template-columns:1fr;padding:22px 19px;gap:14px}.dashboard-hero h1{font-size:26px}.dashboard-scene{height:160px;width:100%;mask-image:none}.dashboard-scene img{width:145%}.overview-lower{grid-template-columns:1fr;gap:13px}.overview-panel{padding:18px}.quick-action{min-height:68px}.cards.seller-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:390px){.cards.seller-stats,.quick-grid{grid-template-columns:1fr}}

</style>
<section class="workspace-view is-active" id="overview">
<div class="dashboard-hero">
 <div class="hero-copy">
  <span class="hero-eyebrow"><span class="hero-dot"></span> <?=rh($rt['eyebrow'])?></span>
  <h1><?= $lang==='ru'?'Добро пожаловать':($lang==='tk'?'Hoş geldiňiz':'Welcome') ?>, <?=rh($u['full_name'])?>!</h1>
  <p><?=rh($rt['subtitle'])?></p>
  <div class="hero-foot"><span class="hero-role"><?=rh($rt['role'])?></span><?php if($profiles): ?><span class="hero-status"><i></i> <?=rh($rt['status'])?></span><?php else: ?><span class="hero-status pending"><?=rh($rt['no_profile'])?></span><?php endif; ?><span class="hero-caption"><?= $lang==='ru'?'Управление розничными продажами и проверка QR-кодов':($lang==='tk'?'Bölek satuwlaryny dolandyrmak we QR kodlaryny barlamak':'Manage retail sales and register product QR codes') ?></span></div>
 </div>
 <div class="dashboard-scene" aria-hidden="true"><img src="/assets/dashboard-hero.webp" alt="" fetchpriority="high"></div>
</div>
<div class="stats-heading"><span><?= $lang==='ru'?'ВАШ КАБИНЕТ':($lang==='tk'?'SIZIŇ PANELIŇIZ':'YOUR WORKSPACE') ?></span><h2><?= $lang==='ru'?'Обзор продаж':($lang==='tk'?'Satuwlara syn':'Sales overview') ?></h2></div>
<div class="cards seller-stats">
 <div class="card"><?=rh($lang==='ru'?'Всего продаж':($lang==='tk'?'Jemi satuwlar':'Total sales'))?><strong><?= (int)$sellerSaleCount ?></strong></div>
 <div class="card"><?=rh($lang==='ru'?'Продажи сегодня':($lang==='tk'?'Şu günki satuwlar':'Sales today'))?><strong><?= (int)$sellerTodayCount ?></strong></div>
 <div class="card"><?=rh($lang==='ru'?'Активный профиль':($lang==='tk'?'Işjeň profil':'Active profile'))?><strong class="seller-profile-value"><?= $active ? rh($profiles[array_search($active,$ids,true)]['company_name'] ?? '') : rh($rt['no_profile']) ?></strong></div>
 <div class="card"><?=rh($lang==='ru'?'Статус профиля':($lang==='tk'?'Profil ýagdaýy':'Profile status'))?><strong><?= $profiles ? rh($rt['status']) : rh($rt['no_profile']) ?></strong></div>
</div>
<div class="company-strip"><span class="company-icon">✓</span><div><strong><?= $active ? rh($profiles[array_search($active,$ids,true)]['company_name'] ?? '') : rh($rt['no_profile']) ?></strong><small><?= $lang==='ru'?'Активный подтверждённый профиль · Обзор продаж, зарегистрированных этим профилем':($lang==='tk'?'Işjeň tassyklanan profil · Şu profilde bellige alnan satuwlaryň syny':'Active approved business profile · Overview of sales registered under this profile') ?></small></div></div>
<div class="overview-lower">
 <section class="overview-panel">
  <h2><span class="panel-mark">◇</span><?=rh($lang==='ru'?'Последние продажи':($lang==='tk'?'Soňky satuwlar':'Recent sales'))?></h2>
  <?php if(!$active): ?><p class="empty-note"><?=rh($rt['no_profile'])?></p><?php elseif(!$sellerSales): ?><p class="empty-note"><?=rh($lang==='ru'?'Продаж пока нет.':($lang==='tk'?'Entäk satuw ýok.':'No sales registered yet.'))?></p><?php else: ?><div class="recent-list"><?php foreach(array_slice($sellerSales,0,4) as $sale): ?><div class="recent-item"><div><span class="recent-name"><?=rh($sale['product_name'])?></span><small class="recent-meta"><?=rh($sale['sold_at'])?></small></div><span class="recent-status"><?=rh($lang==='ru'?'Продано':($lang==='tk'?'Satylan':'Sold'))?></span></div><?php endforeach;?></div><?php endif;?>
  <a class="panel-link" href="#sales-history" data-workspace-view><?=rh($lang==='ru'?'Посмотреть всю историю продаж':($lang==='tk'?'Ähli satuw taryhyny görmek':'View all sales history'))?> →</a>
 </section>
 <section class="overview-panel">
  <h2><span class="panel-mark">↗</span><?=rh($lang==='ru'?'Быстрые действия':($lang==='tk'?'Çalt hereketler':'Quick actions'))?></h2>
  <div class="quick-grid">
   <a class="quick-action primary" href="#retail-tools" data-workspace-view><span>▣</span><?=rh($lang==='ru'?'Зарегистрировать продажу':($lang==='tk'?'Satuwy bellige almak':'Register a sale'))?></a>
   <a class="quick-action" href="#sales-history" data-workspace-view><span>◷</span><?=rh($lang==='ru'?'История продаж':($lang==='tk'?'Satuw taryhy':'Sales history'))?></a>
   <a class="quick-action" href="/account#business-profiles"><span>▧</span><?=rh($lang==='ru'?'Бизнес-профили':($lang==='tk'?'Iş profilleri':'Business profiles'))?></a>
   <a class="quick-action" href="/account#account-settings"><span>⚙</span><?=rh($lang==='ru'?'Настройки аккаунта':($lang==='tk'?'Hasap sazlamalary':'Account settings'))?></a>
  </div>
 </section>
</div>
</section>
<section class="workspace-view" id="sales-history">
 <div class="seller-section-heading"><h1><?=rh($lang==='ru'?'История продаж':($lang==='tk'?'Satuw taryhy':'Sales History'))?></h1><p><?=rh($lang==='ru'?'Продажи, зарегистрированные активным бизнес-профилем.':($lang==='tk'?'Işjeň iş profili tarapyndan bellige alnan satuwlar.':'Sales registered by the active business profile.'))?></p></div>
 <section class="retail-panel seller-history-panel">
 <?php if(!$active): ?><p class="retail-empty"><?=rh($rt['no_profile'])?></p>
 <?php elseif(!$sellerSales): ?><p><?=rh($lang==='ru'?'Продаж пока нет.':($lang==='tk'?'Entäk satuw ýok.':'No sales registered yet.'))?></p>
 <?php else: ?><div class="seller-history-table"><table><thead><tr><th><?=rh($lang==='ru'?'Товар':($lang==='tk'?'Haryt':'Product'))?></th><th>QR</th><th><?=rh($lang==='ru'?'Покупатель':($lang==='tk'?'Alyjy':'Buyer'))?></th><th><?=rh($lang==='ru'?'Дата продажи':($lang==='tk'?'Satuw senesi':'Sale date'))?></th></tr></thead><tbody><?php foreach($sellerSales as $sale): ?><tr><td><?=rh($sale['product_name'])?><?php if($sale['model']): ?><small><?=rh($sale['model'])?></small><?php endif;?></td><td><?=rh($sale['code_value'])?></td><td><?=rh(trim(($sale['buyer_name']??'').' '.($sale['buyer_phone']??''))?:'—')?></td><td><?=rh($sale['sold_at'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
 </section>
</section>

<section class="workspace-view" id="retail-tools">
<div class="seller-section-heading"><h1><?=rh($lang==='ru'?'Регистрация продажи':($lang==='tk'?'Satuwy bellige almak':'Register a sale'))?></h1><p><?=rh($rt['subtitle'])?></p></div>
<section class="retail-panel">
<?php if(!$profiles):?>
  <p class="retail-empty"><?=rh($rt['empty'])?></p>
  <a href="/account#business-profiles"><?=rh($rt['account'])?></a>
<?php else:?>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?=rh($csrf)?>">
    <input type="hidden" name="action" value="select">
    <label><?=rh($rt['active'])?></label>
    <select name="profile_id" onchange="this.form.submit()">
      <?php foreach($profiles as $p):?>
        <option value="<?=$p['id']?>" <?=$active===(int)$p['id']?'selected':''?>><?=rh($p['company_name'])?></option>
      <?php endforeach;?>
    </select>
  </form>
  <label for="code"><?=rh($rt['qr'])?></label>
  <input id="code" placeholder="<?=rh($rt['placeholder'])?>" autocomplete="off">
  <button id="start" type="button"><?=rh($rt['camera'])?></button>
  <button id="stop" type="button"><?=rh($rt['stop'])?></button>
  <video id="video" playsinline hidden></video>
  <label><input type="checkbox" id="consent"> <?=rh($rt['consent'])?></label>
  <div id="buyer" hidden>
    <label><?=rh($rt['name'])?></label><input id="name" autocomplete="name">
    <label><?=rh($rt['phone'])?></label><input id="phone" autocomplete="tel">
  </div>
  <button id="sell" type="button"><?=rh($rt['sell'])?></button>
  <div id="msg" class="msg" role="status" aria-live="polite"><?=rh($rt['waiting'])?></div>
<?php endif;?>
</section>
</section>

<script>
(()=>{const t=<?=json_encode($rt,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?>,csrf=<?=json_encode($csrf)?>,code=document.getElementById('code');if(!code)return;const v=document.getElementById('video'),msg=document.getElementById('msg'),cons=document.getElementById('consent'),buyer=document.getElementById('buyer');let stream=null,det=null,raf=0;const show=(s,e=false)=>{msg.textContent=s;msg.className='msg'+(e?' err':'')};cons.onchange=()=>buyer.hidden=!cons.checked;function stop(){if(raf)cancelAnimationFrame(raf);raf=0;if(stream){stream.getTracks().forEach(t=>t.stop());stream=null}v.pause();v.srcObject=null;v.hidden=true}document.getElementById('stop').onclick=stop;
document.getElementById('start').onclick=async()=>{if(!('BarcodeDetector'in window)){show(t.camera_unsupported,true);return}try{det=new BarcodeDetector({formats:['qr_code']});stream=await navigator.mediaDevices.getUserMedia({video:{facingMode:{ideal:'environment'}},audio:false});v.srcObject=stream;v.hidden=false;await v.play();const loop=async()=>{if(!stream)return;try{const a=await det.detect(v);if(a.length){code.value=a[0].rawValue.trim();show(t.qr_scanned);stop();return}}catch(e){}raf=requestAnimationFrame(loop)};loop()}catch(e){show(t.camera_denied,true)}};document.getElementById('sell').onclick=async()=>{const c=code.value.trim();if(!c){show(t.enter_qr,true);return}const d={code:c,buyer_consent:cons.checked};if(cons.checked){d.buyer_name=document.getElementById('name').value.trim();d.buyer_phone=document.getElementById('phone').value.trim();if(!d.buyer_name&&!d.buyer_phone){show(t.enter_contact,true);return}}try{const r=await fetch('/api/web-sell',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify(d)}),j=await r.json();if(!r.ok||!j.success)throw Error(j.message||t.sale_error);show(t.sale_registered);code.value='';cons.checked=false;buyer.hidden=true}catch(e){show(e.message,true)}};window.addEventListener('pagehide',stop)})();
</script>
<script>(function(){const views=[...document.querySelectorAll('.workspace-view')],links=[...document.querySelectorAll('.workspace-nav a')];function show(id){const target=views.find(v=>v.id===id)||views[0];views.forEach(v=>v.classList.toggle('is-active',v===target));links.forEach(a=>a.classList.toggle('active',a.getAttribute('href')==='/retail-seller#'+target.id));}document.addEventListener('click',e=>{const a=e.target.closest('a[href^="#"]');if(a&&document.querySelector(a.getAttribute('href'))){e.preventDefault();show(a.hash.slice(1));history.replaceState(null,'',a.hash);}});window.addEventListener('hashchange',()=>show(location.hash.slice(1)));show(location.hash.slice(1)||'overview');})();</script>
<?php require __DIR__ . '/includes/workspace-shell-end.php'; ?>
</html>
