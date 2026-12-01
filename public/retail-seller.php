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
</style>
</head>
<?php require __DIR__ . '/includes/workspace-shell.php'; ?>
<style>
.workspace-view{display:none}.workspace-view.is-active{display:block}.seller-history-panel{overflow-x:auto}.seller-history-table{overflow-x:auto}.seller-history-table table{width:100%;border-collapse:collapse;font-size:13px}.seller-history-table th,.seller-history-table td{text-align:left;padding:11px 9px;border-bottom:1px solid #e8edf3;white-space:nowrap}.seller-history-table small{display:block;color:#64748b}.seller-overview-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}.seller-overview-card{background:#fff;border:1px solid #e5eaf2;border-radius:16px;padding:24px;box-shadow:0 5px 18px #19385a08}.seller-overview-card h2{font-size:18px;margin:12px 0 8px}.seller-overview-card p{color:#64748b;min-height:60px}.seller-card-icon{width:42px;height:42px;display:grid;place-items:center;background:#eaf4fb;border-radius:12px;color:#175cd3;font-size:21px}.seller-primary-action,.seller-secondary-action{display:inline-block;margin-top:8px;padding:11px 14px;border-radius:9px;text-decoration:none;font-weight:700}.seller-primary-action{background:#175cd3;color:#fff}.seller-secondary-action{border:1px solid #d5deea;color:#175cd3}.seller-section-heading{margin-bottom:18px}.seller-section-heading h1{margin:0 0 6px}.seller-section-heading p{color:#64748b;margin:0}@media(max-width:850px){.seller-overview-grid{grid-template-columns:1fr 1fr}}@media(max-width:600px){.seller-overview-grid{grid-template-columns:1fr}}
</style>
<section class="workspace-view is-active" id="overview">
<section class="workspace-hero">
  <div><div class="workspace-hero-eyebrow"><span style="color:#16a765">●</span> <?=rh($rt['eyebrow'])?></div><h1><?=rh($rt['heading'])?>, <?=rh($u['full_name'])?>!</h1><p><?=rh($rt['subtitle'])?></p><div class="workspace-hero-badges"><span class="workspace-role-badge"><?=rh($rt['role'])?></span><?php if($profiles): ?><span class="workspace-status-badge"><?=rh($rt['status'])?></span><?php else: ?><span class="workspace-status-badge pending"><?=rh($rt['no_profile'])?></span><?php endif; ?></div></div>
</section>

<div class="seller-overview-grid">
 <article class="seller-overview-card"><div class="seller-card-icon">▤</div><h2><?=rh($lang==='ru'?'Всего продаж':($lang==='tk'?'Jemi satuwlar':'Total sales'))?></h2><strong><?= (int)$sellerSaleCount ?></strong><p><?=rh($lang==='ru'?'Зарегистрировано этим профилем':($lang==='tk'?'Bu profil tarapyndan bellige alyndy':'Registered by this profile'))?></p><a class="seller-secondary-action" href="#sales-history"><?=rh($lang==='ru'?'Открыть историю':($lang==='tk'?'Taryhy aç':'Open history'))?> →</a></article>
 <article class="seller-overview-card"><div class="seller-card-icon">◷</div><h2><?=rh($lang==='ru'?'Продажи сегодня':($lang==='tk'?'Şu günki satuwlar':'Sales today'))?></h2><strong><?= (int)$sellerTodayCount ?></strong><p><?=rh($lang==='ru'?'За текущий календарный день':($lang==='tk'?'Şu senenama güni üçin':'For the current calendar day'))?></p></article>
 <article class="seller-overview-card"><div class="seller-card-icon">▣</div><h2><?=rh($lang==='ru'?'Регистрация продаж':($lang==='tk'?'Satuwy bellige almak':'Sales registration'))?></h2><p><?=rh($lang==='ru'?'Сканируйте QR-код товара и зарегистрируйте продажу покупателю.':($lang==='tk'?'Harydyň QR koduny skanirläň we alyja satuwy bellige alyň.':'Scan a product QR code and register the sale to the buyer.'))?></p><a class="seller-primary-action" href="#retail-tools" data-workspace-view><?=rh($lang==='ru'?'Открыть сканер':($lang==='tk'?'Skaneri açmak':'Open scanner'))?> →</a></article>
 <article class="seller-overview-card"><div class="seller-card-icon">▧</div><h2><?=rh($lang==='ru'?'Бизнес-профили':($lang==='tk'?'Iş profilleri':'Business profiles'))?></h2><p><?=rh($lang==='ru'?'Просмотр заявок и выбор активного подтверждённого профиля.':($lang==='tk'?'Arzalary görmek we işjeň tassyklanan profili saýlamak.':'Review applications and choose the active approved profile.'))?></p><a class="seller-secondary-action" href="/account#business-profiles"><?=rh($lang==='ru'?'Управление профилями':($lang==='tk'?'Profilleri dolandyrmak':'Manage profiles'))?> →</a></article>
 <article class="seller-overview-card"><div class="seller-card-icon">⚙</div><h2><?=rh($lang==='ru'?'Настройки аккаунта':($lang==='tk'?'Hasap sazlamalary':'Account settings'))?></h2><p><?=rh($lang==='ru'?'Изменение личных данных, пароля и электронной почты.':($lang==='tk'?'Şahsy maglumatlary, paroly we elektron poçtany üýtgetmek.':'Update your personal details, password and email address.'))?></p><a class="seller-secondary-action" href="/account#account-settings"><?=rh($lang==='ru'?'Открыть настройки':($lang==='tk'?'Sazlamalary açmak':'Open settings'))?> →</a></article>
</div></section>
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
