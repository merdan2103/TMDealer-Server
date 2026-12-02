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
'en'=>['title'=>'Retail Seller workspace','heading'=>'Retail Seller Dashboard','subtitle'=>'Scan product QR codes and register sales','role'=>'Retail Seller','status'=>'Approved business profile','eyebrow'=>'TMDEALER · PRODUCT AUTHENTICITY','active'=>'Active profile','qr'=>'Product QR code','placeholder'=>'Enter or scan a code','camera'=>'Start camera','stop'=>'Stop','consent'=>'The buyer agrees to leave contact details','name'=>'Buyer name','phone'=>'Phone','sell'=>'Open product','waiting'=>'Waiting for QR code.','empty'=>'No approved Retail Seller profile. Submit an application in Business Profiles.','account'=>'Open business profiles','no_profile'=>'No approved business profile','camera_unsupported'=>'Camera scanning is not supported by this browser. Enter the code manually.','qr_scanned'=>'QR code scanned. Open product details to continue.','camera_denied'=>'Camera access failed. Allow camera access and use HTTPS.','enter_qr'=>'Enter or scan a QR code first.','enter_contact'=>'Enter the buyer name or phone number.','sale_registered'=>'Sale registered. QR code has been used.','sale_error'=>'Could not register the sale.'],
'ru'=>['title'=>'Кабинет продавца','heading'=>'Кабинет розничного продавца','subtitle'=>'Сканирование QR-кодов товаров и регистрация продаж','role'=>'Розничный продавец','status'=>'Бизнес-профиль подтверждён','eyebrow'=>'TMDEALER · ПОДЛИННОСТЬ ТОВАРОВ','active'=>'Активный профиль','qr'=>'QR-код товара','placeholder'=>'Введите или отсканируйте код','camera'=>'Включить камеру','stop'=>'Остановить','consent'=>'Покупатель согласен оставить контакты','name'=>'Имя покупателя','phone'=>'Телефон','sell'=>'Открыть товар','waiting'=>'Ожидание QR-кода.','empty'=>'Нет одобренного профиля Retail Seller. Подайте заявку в разделе «Бизнес-профили».','account'=>'Открыть бизнес-профили','no_profile'=>'Нет подтверждённого бизнес-профиля','camera_unsupported'=>'Этот браузер не поддерживает сканирование камерой. Введите код вручную.','qr_scanned'=>'QR-код считан. Откройте карточку товара для продолжения.','camera_denied'=>'Нет доступа к камере. Разрешите доступ и используйте HTTPS.','enter_qr'=>'Введите или отсканируйте QR-код.','enter_contact'=>'Укажите имя или телефон покупателя.','sale_registered'=>'Продажа зарегистрирована. QR-код использован.','sale_error'=>'Не удалось зарегистрировать продажу.'],
'tk'=>['title'=>'Bölek satujy paneli','heading'=>'Bölek satujynyň paneli','subtitle'=>'Harytlaryň QR kodlaryny skanirlemek we satuwy bellige almak','role'=>'Bölek satujy','status'=>'Iş profili tassyklandy','eyebrow'=>'TMDEALER · HARYTLARYŇ HAKYKYLYGY','active'=>'Işjeň profil','qr'=>'Harydyň QR kody','placeholder'=>'Kody giriziň ýa-da skanirläň','camera'=>'Kamerany açmak','stop'=>'Duruzmak','consent'=>'Alyjy aragatnaşyk maglumatlaryny bermäge razy','name'=>'Alyjynyň ady','phone'=>'Telefon','sell'=>'Harydy aç','waiting'=>'QR koduna garaşylýar.','empty'=>'Tassyklanan Retail Seller profili ýok. «Iş profilleri» bölüminde arza beriň.','account'=>'Iş profillerini aç','no_profile'=>'Tassyklanan iş profili ýok','camera_unsupported'=>'Bu brauzer kameradan skanirlemegi goldamaýar. Kody el bilen giriziň.','qr_scanned'=>'QR kod skanirlendi. Harydyň maglumatlaryny açyň.','camera_denied'=>'Kamera elýeterli däl. Kamera rugsadyny beriň we HTTPS ulanyň.','enter_qr'=>'Ilki QR kody giriziň ýa-da skanirläň.','enter_contact'=>'Alyjynyň adyny ýa-da telefon belgisini giriziň.','sale_registered'=>'Satuw bellige alyndy. QR kod ulanyldy.','sale_error'=>'Satuwy bellige alyp bolmady.']][$lang];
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

<link rel="stylesheet" href="/assets/role-dashboard.css">
<script src='https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js' defer></script></head>
<?php require __DIR__ . '/includes/workspace-shell.php'; ?>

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
 <div class="card"><span class="stat-label"><?=rh($lang==='ru'?'Всего продаж':($lang==='tk'?'Jemi satuwlar':'Total sales'))?></span><strong><?= (int)$sellerSaleCount ?></strong></div>
 <div class="card"><span class="stat-label"><?=rh($lang==='ru'?'Продажи сегодня':($lang==='tk'?'Şu günki satuwlar':'Sales today'))?></span><strong><?= (int)$sellerTodayCount ?></strong></div>
 <div class="card"><span class="stat-label"><?=rh($lang==='ru'?'Активный профиль':($lang==='tk'?'Işjeň profil':'Active profile'))?></span><strong class="seller-profile-value"><?= $active ? rh($profiles[array_search($active,$ids,true)]['company_name'] ?? '') : rh($rt['no_profile']) ?></strong></div>
 <div class="card"><span class="stat-label"><?=rh($lang==='ru'?'Статус профиля':($lang==='tk'?'Profil ýagdaýy':'Profile status'))?></span><strong><?= $profiles ? rh($rt['status']) : rh($rt['no_profile']) ?></strong></div>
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
  <div class="seller-scanner-card">
    <div class="scanner-card-heading"><span class="scanner-icon">▣</span><div><h2><?=rh($lang==='ru'?'Сканирование товара':($lang==='tk'?'Harydy skanirlemek':'Scan a product'))?></h2><p><?=rh($lang==='ru'?'Отсканируйте QR-код камерой или введите его вручную.':($lang==='tk'?'QR kody kamera bilen skanirläň ýa-da el bilen giriziň.':'Scan the QR code with your camera or enter it manually.'))?></p></div></div>
    <div class="scanner-input-row"><div class="scanner-code-field"><label for="code"><?=rh($rt['qr'])?></label><input id="code" placeholder="<?=rh($rt['placeholder'])?>" autocomplete="off"></div><div class="scanner-actions"><button id="start" type="button" class="scanner-secondary"><?=rh($rt['camera'])?></button><button id="stop" type="button" class="scanner-secondary"><?=rh($rt['stop'])?></button></div></div>
    <video id="video" playsinline hidden></video>
    <div class="scanner-submit-row"><button id="sell" type="button" class="scanner-submit"><?=rh($rt['sell'])?></button></div>
    <div id="msg" class="msg" role="status" aria-live="polite"><?=rh($rt['waiting'])?></div>
  </div>
<?php endif;?>
</section>
</section>

<script>
(()=>{const t=<?=json_encode($rt,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?>,csrf=<?=json_encode($csrf)?>,code=document.getElementById('code');if(!code)return;const v=document.getElementById('video'),msg=document.getElementById('msg');let stream=null,det=null,raf=0;const show=(s,e=false)=>{msg.textContent=s;msg.className='msg'+(e?' err':'')};function stop(){if(raf)cancelAnimationFrame(raf);raf=0;if(stream){stream.getTracks().forEach(t=>t.stop());stream=null}v.pause();v.srcObject=null;v.hidden=true}document.getElementById('stop').onclick=stop;
document.getElementById('start').onclick=async()=>{try{if(!navigator.mediaDevices||!navigator.mediaDevices.getUserMedia)throw Error('camera-unavailable');stream=await navigator.mediaDevices.getUserMedia({video:{facingMode:{ideal:'environment'}},audio:false});v.srcObject=stream;v.hidden=false;await v.play();if('BarcodeDetector'in window)det=new BarcodeDetector({formats:['qr_code']});else if(typeof window.jsQR!=='function')throw Error('QR decoder unavailable');const loop=async()=>{if(!stream)return;try{let raw='';if(det){const a=await det.detect(v);if(a.length)raw=a[0].rawValue}else if(window.jsQR){const canvas=document.createElement('canvas');canvas.width=v.videoWidth;canvas.height=v.videoHeight;const ctx=canvas.getContext('2d',{willReadFrequently:true});if(canvas.width&&canvas.height){ctx.drawImage(v,0,0,canvas.width,canvas.height);const image=ctx.getImageData(0,0,canvas.width,canvas.height);const found=window.jsQR(image.data,image.width,image.height,{inversionAttempts:'attemptBoth'});if(found)raw=found.data}}if(raw){const normalized=normalizeCode(raw);if(!normalized){show(t.enter_qr,true);stop();return}code.value=normalized;show(t.qr_scanned);stop();window.location.assign('/verify?code='+encodeURIComponent(normalized));return}}catch(e){}raf=requestAnimationFrame(loop)};loop()}catch(e){show(t.camera_denied,true)}};function normalizeCode(value){let candidate=String(value||'').trim();try{if(/^https?:\/\//i.test(candidate)){const u=new URL(candidate);candidate=u.searchParams.get('code')||u.pathname.split('/').filter(Boolean).pop()||''}}catch(e){return ''}candidate=candidate.trim().toUpperCase();return /^[A-Z0-9-]{5,100}$/.test(candidate)?candidate:''}document.getElementById('sell').onclick=()=>{const c=normalizeCode(code.value);if(!c){show(t.enter_qr,true);return}code.value=c;window.location.assign('/verify?code='+encodeURIComponent(c))};window.addEventListener('pagehide',stop)})();
</script>
<script>(function(){const language=document.querySelector('.workspace-language select');if(language){language.removeAttribute('onchange');language.addEventListener('change',()=>{location.href='/retail-seller?lang='+encodeURIComponent(language.value)+'&view='+encodeURIComponent(location.hash.slice(1));});}const views=[...document.querySelectorAll('.workspace-view')],links=[...document.querySelectorAll('.nav a')];function show(id){const target=views.find(v=>v.id===id)||views[0];if(!target)return;views.forEach(v=>v.classList.toggle('is-active',v===target));links.forEach(a=>{const u=new URL(a.href,location.origin);a.classList.toggle('active',u.pathname==='/retail-seller'&&u.hash==='#'+target.id);});}document.addEventListener('click',e=>{const a=e.target.closest('a[href^="#"]');if(a&&document.querySelector(a.getAttribute('href'))){e.preventDefault();show(a.hash.slice(1));history.replaceState(null,'',a.hash);}});window.addEventListener('hashchange',()=>show(location.hash.slice(1)));show(location.hash.slice(1)||'overview');})();</script>
<?php require __DIR__ . '/includes/workspace-shell-end.php'; ?>
</html>
