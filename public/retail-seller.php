<?php
declare(strict_types=1);
require_once '/var/www/tmdealer/app/auth.php';
tm_start_session();
$u=tm_current_user();
if(!$u){header('Location: /login?return=%2Fretail-seller');exit;}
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
function rh($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$workspaceTitle='Retail Seller workspace';
$workspaceActive='retail';
$workspaceUser=$u;
$workspaceHasRetailSeller=true;
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Retail Seller — TMDealer</title>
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
<section class="retail-heading">
  <div><h1>Кабинет продавца</h1><p>Сканирование QR-кодов и регистрация продаж</p></div>
</section>
<section class="retail-panel">
<?php if(!$profiles):?>
  <p class="retail-empty">Нет одобренного профиля Retail Seller. Подайте заявку в разделе аккаунта.</p>
  <a href="/account">Перейти к аккаунту</a>
<?php else:?>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?=rh($csrf)?>">
    <input type="hidden" name="action" value="select">
    <label>Активный профиль</label>
    <select name="profile_id" onchange="this.form.submit()">
      <?php foreach($profiles as $p):?>
        <option value="<?=$p['id']?>" <?=$active===(int)$p['id']?'selected':''?>><?=rh($p['company_name'])?></option>
      <?php endforeach;?>
    </select>
  </form>
  <label for="code">QR-код товара</label>
  <input id="code" placeholder="Введите или отсканируйте код" autocomplete="off">
  <button id="start" type="button">Включить камеру</button>
  <button id="stop" type="button">Остановить</button>
  <video id="video" playsinline hidden></video>
  <label><input type="checkbox" id="consent"> Покупатель согласен оставить контакты</label>
  <div id="buyer" hidden>
    <label>Имя покупателя</label><input id="name" autocomplete="name">
    <label>Телефон</label><input id="phone" autocomplete="tel">
  </div>
  <button id="sell" type="button">Продано — зарегистрировать продажу</button>
  <div id="msg" class="msg" role="status" aria-live="polite">Ожидание QR-кода.</div>
<?php endif;?>
</section>
<script>
(()=>{const csrf=<?=json_encode($csrf)?>,code=document.getElementById('code');if(!code)return;const v=document.getElementById('video'),msg=document.getElementById('msg'),cons=document.getElementById('consent'),buyer=document.getElementById('buyer');let stream=null,det=null,raf=0;const show=(s,e=false)=>{msg.textContent=s;msg.className='msg'+(e?' err':'')};cons.onchange=()=>buyer.hidden=!cons.checked;function stop(){if(raf)cancelAnimationFrame(raf);raf=0;if(stream){stream.getTracks().forEach(t=>t.stop());stream=null}v.pause();v.srcObject=null;v.hidden=true}document.getElementById('stop').onclick=stop;
document.getElementById('start').onclick=async()=>{if(!('BarcodeDetector'in window)){show('Камера не поддерживается этим браузером. Введите код вручную.',true);return}try{det=new BarcodeDetector({formats:['qr_code']});stream=await navigator.mediaDevices.getUserMedia({video:{facingMode:{ideal:'environment'}},audio:false});v.srcObject=stream;v.hidden=false;await v.play();const loop=async()=>{if(!stream)return;try{const a=await det.detect(v);if(a.length){code.value=a[0].rawValue.trim();show('QR считан. Нажмите «Продано».');stop();return}}catch(e){}raf=requestAnimationFrame(loop)};loop()}catch(e){show('Нет доступа к камере. Разрешите доступ и используйте HTTPS.',true)}};document.getElementById('sell').onclick=async()=>{const c=code.value.trim();if(!c){show('Введите или отсканируйте QR.',true);return}const d={code:c,buyer_consent:cons.checked};if(cons.checked){d.buyer_name=document.getElementById('name').value.trim();d.buyer_phone=document.getElementById('phone').value.trim();if(!d.buyer_name&&!d.buyer_phone){show('Укажите имя или телефон.',true);return}}try{const r=await fetch('/api/web-sell',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify(d)}),j=await r.json();if(!r.ok||!j.success)throw Error(j.message||'Ошибка');show('Продажа зарегистрирована. QR-код использован.');code.value='';cons.checked=false;buyer.hidden=true}catch(e){show(e.message,true)}};window.addEventListener('pagehide',stop)})();
</script>
<?php require __DIR__ . '/includes/workspace-shell-end.php'; ?>
</html>
