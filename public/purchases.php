<?php
declare(strict_types=1);
require_once '/var/www/tmdealer/app/auth.php';
tm_start_session();
$user = tm_require_login();
if (($user['role'] ?? '') !== 'user' || !empty($_SESSION['active_business_profile_id'])) {
    header('Location: /account', true, 303);
    exit;
}
$csrf = tm_csrf_token();
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Мои покупки — TMDealer</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f7fb;color:#172b4d;font-family:Arial,sans-serif}.wrap{max-width:760px;margin:30px auto;padding:20px}.panel{background:#fff;border:1px solid #e4eaf2;border-radius:16px;padding:22px;margin-bottom:18px;box-shadow:0 5px 20px #17365d0b}h1{margin:0 0 8px}.muted{color:#667085}.row{display:flex;gap:10px;flex-wrap:wrap}input{flex:1;min-width:220px;padding:13px;border:1px solid #cbd5e1;border-radius:9px;font-size:16px}button,.link{border:0;border-radius:9px;padding:12px 17px;background:#175cd3;color:white;font-weight:700;cursor:pointer;text-decoration:none}button.secondary{background:#475467}button:disabled{opacity:.55;cursor:not-allowed}video{width:100%;max-height:360px;background:#101828;border-radius:12px;margin-top:12px}#result{margin-top:14px;padding:14px;border-radius:10px;background:#f2f4f7;white-space:pre-line}.success{background:#ecfdf3!important;color:#027a48}.error{background:#fef3f2!important;color:#b42318}.hidden{display:none}.top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px}
</style></head><body><main class="wrap">
<div class="top"><div><h1>Проверка и мои покупки</h1><div class="muted">Сканируйте QR-код, проверьте товар и подтвердите собственную покупку.</div></div><a class="link" href="/account">Личный кабинет</a></div>
<section class="panel"><h2>Сканирование QR-кода</h2><p class="muted">Разрешите доступ к камере или введите код вручную.</p>
<div class="row"><button id="start">Включить камеру</button><button id="stop" class="secondary" disabled>Остановить</button></div><video id="video" class="hidden" playsinline></video>
<div class="row" style="margin-top:14px"><input id="code" maxlength="255" placeholder="Введите код TMDealer"><button id="verify">Проверить</button></div>
<div id="result" class="hidden" aria-live="polite"></div><button id="purchase" class="hidden" style="margin-top:12px">Я купил этот товар</button>
</section></main>
<script>
const csrf='<?= json_encode($csrf, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>';
const video=document.getElementById('video'),start=document.getElementById('start'),stop=document.getElementById('stop'),codeInput=document.getElementById('code'),verify=document.getElementById('verify'),result=document.getElementById('result'),purchase=document.getElementById('purchase');
let stream=null,detector=null,frame=null,verifiedCode='';
function show(message,kind=''){result.textContent=message;result.className=kind;result.classList.remove('hidden')}
async function stopCamera(){if(frame)cancelAnimationFrame(frame);frame=null;if(stream)stream.getTracks().forEach(t=>t.stop());stream=null;video.srcObject=null;video.classList.add('hidden');stop.disabled=true;start.disabled=false}
async function verifyCode(code){code=String(code||'').trim();if(!code){show('Введите или отсканируйте код.','error');return}verify.disabled=true;purchase.classList.add('hidden');verifiedCode='';
try{const response=await fetch('/api/web-scan.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({code,csrf_token:csrf,action:'verify'})});const data=await response.json();if(!response.ok||!data.success)throw new Error(data.message||'Товар не найден');verifiedCode=code;codeInput.value=code;const p=data.product||{};show('Товар найден и проверен.\n'+[p.product_name,p.model,p.manufacturer_name,p.category_name].filter(Boolean).join('\n'),'success');purchase.classList.remove('hidden')}
catch(e){show(e.message||'Ошибка проверки','error')}finally{verify.disabled=false}}
start.addEventListener('click',async()=>{try{if(!('BarcodeDetector'in window))throw new Error('Браузер не поддерживает встроенное распознавание QR. Используйте ручной ввод кода.');detector=new BarcodeDetector({formats:['qr_code']});stream=await navigator.mediaDevices.getUserMedia({video:{facingMode:'environment'},audio:false});video.srcObject=stream;video.classList.remove('hidden');await video.play();start.disabled=true;stop.disabled=false;const scan=async()=>{if(!stream)return;try{const codes=await detector.detect(video);if(codes.length&&codes[0].rawValue){await stopCamera();await verifyCode(codes[0].rawValue);return}}catch(e){}frame=requestAnimationFrame(scan)};scan()}catch(e){show(e.message||'Не удалось включить камеру','error');await stopCamera()}});
stop.addEventListener('click',stopCamera);verify.addEventListener('click',()=>verifyCode(codeInput.value));codeInput.addEventListener('keydown',e=>{if(e.key==='Enter')verifyCode(codeInput.value)});
purchase.addEventListener('click',async()=>{if(!verifiedCode)return;purchase.disabled=true;try{const response=await fetch('/api/web-scan.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({code:verifiedCode,csrf_token:csrf,action:'purchase'})});const data=await response.json();if(!response.ok||!data.success)throw new Error(data.message||'Не удалось подтвердить покупку');show(data.message,'success');purchase.classList.add('hidden')}catch(e){show(e.message||'Ошибка регистрации покупки','error')}finally{purchase.disabled=false}});
window.addEventListener('pagehide',stopCamera);
</script></body></html>
