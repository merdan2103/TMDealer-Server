<?php
declare(strict_types=1);
require_once '/var/www/tmdealer/app/auth.php';
tm_start_session();
$supported=['ru','en','tk'];
if(isset($_GET['lang'])&&in_array($_GET['lang'],$supported,true)){$_SESSION['lang']=$_GET['lang'];}
$lang=$_SESSION['lang']??'ru'; if(!in_array($lang,$supported,true))$lang='ru';
$currentUser=tm_current_user();
$copy=[
'ru'=>[
'subtitle'=>'Национальная платформа цифровой маркировки','nav1'=>'Возможности','nav2'=>'Для бизнеса','nav3'=>'О платформе','nav4'=>'Поддержка',
'eyebrow'=>'НАЦИОНАЛЬНАЯ ЦИФРОВАЯ ПЛАТФОРМА','title'=>'Подлинность товара — в одном сканировании','desc'=>'Проверка подлинности товаров и управление цифровой маркировкой. Защита потребителей. Прозрачный рынок. Доверие к оригинальной продукции.',
'verify'=>'Проверить товар','business'=>'Для бизнеса','login'=>'Войти','dashboard'=>'Личный кабинет','register'=>'Создать аккаунт',
'features'=>'Возможности платформы','f1'=>'Проверка подлинности','d1'=>'Убедитесь в оригинальности товара с помощью QR-кода за несколько секунд.',
'f2'=>'Управление продукцией','d2'=>'Регистрация товаров и управление информацией о продукции.',
'f3'=>'Цифровая маркировка','d3'=>'Уникальная цифровая идентификация каждой единицы продукции.',
'f4'=>'Бизнес-профили','d4'=>'Управление компаниями и брендами в рамках одного аккаунта.',
'about'=>'Единая цифровая среда','aboutdesc'=>'TMDealer объединяет производителей, дилеров и покупателей в единой системе идентификации продукции.',
'cta'=>'Работаете с продукцией?','ctad'=>'Создайте аккаунт и подайте заявку на бизнес-профиль, чтобы начать работу с платформой.',
'footer'=>'TMDealer — доверие в каждой покупке','scan'=>'Наведите камеру на QR-код','original'=>'Товар проверен','status'=>'Подлинность подтверждена','phone'=>'Проверка товара'
],
'en'=>[
'subtitle'=>'National Digital Product Identification Platform','nav1'=>'Features','nav2'=>'For business','nav3'=>'About','nav4'=>'Support',
'eyebrow'=>'NATIONAL DIGITAL PLATFORM','title'=>'Product authenticity in a single scan','desc'=>'Verify product authenticity and manage digital identification. Protect consumers. Build a transparent market and trust in genuine products.',
'verify'=>'Verify a product','business'=>'For business','login'=>'Log in','dashboard'=>'Dashboard','register'=>'Create account',
'features'=>'Platform capabilities','f1'=>'Authenticity checks','d1'=>'Verify that a product is genuine with a QR code in seconds.',
'f2'=>'Product management','d2'=>'Register products and manage product information.',
'f3'=>'Digital identification','d3'=>'Unique digital identification for every individual product.',
'f4'=>'Business profiles','d4'=>'Manage companies and brands within one account.',
'about'=>'A unified digital environment','aboutdesc'=>'TMDealer connects manufacturers, dealers and consumers through one product identification platform.',
'cta'=>'Work with products?','ctad'=>'Create an account and apply for a business profile to start using the platform.',
'footer'=>'TMDealer — trust in every purchase','scan'=>'Point your camera at the QR code','original'=>'Product verified','status'=>'Authenticity confirmed','phone'=>'Product verification'
],
'tk'=>[
'subtitle'=>'Milli sanly belgileý platformasy','nav1'=>'Mümkinçilikler','nav2'=>'Biznes üçin','nav3'=>'Platforma barada','nav4'=>'Goldaw',
'eyebrow'=>'MILLI SANLY PLATFORMA','title'=>'Önümiň hakykylygy — bir skan arkaly','desc'=>'Önümleriň hakykylygyny barlamak we sanly belgilemäni dolandyrmak. Sarp edijileri goramak we hakyky önümlere ynamy berkitmek.',
'verify'=>'Önümi barlamak','business'=>'Biznes üçin','login'=>'Girmek','dashboard'=>'Şahsy otag','register'=>'Hasap döretmek',
'features'=>'Platformanyň mümkinçilikleri','f1'=>'Hakykylygyny barlamak','d1'=>'QR-kod arkaly önümiň hakykylygyny birnäçe sekundyň içinde barlaň.',
'f2'=>'Önümleri dolandyrmak','d2'=>'Önümleri hasaba almak we maglumatlaryny dolandyrmak.',
'f3'=>'Sanly belgileme','d3'=>'Her önüm birligi üçin özboluşly sanly identifikasiýa.',
'f4'=>'Biznes profilleri','d4'=>'Bir hasapda kompaniýalary we brendleri dolandyrmak.',
'about'=>'Ýeke-täk sanly gurşaw','aboutdesc'=>'TMDealer öndürijileri, dilerleri we sarp edijileri önümleri tanamagyň ýeke-täk ulgamynda birleşdirýär.',
'cta'=>'Önümler bilen işleýärsiňizmi?','ctad'=>'Hasap dörediň we platforma bilen işlemek üçin biznes profiline ýüz tutuň.',
'footer'=>'TMDealer — her satyn alyşda ynam','scan'=>'Kamerany QR-koda gönükdiriň','original'=>'Önüm barlandy','status'=>'Hakykylygy tassyklandy','phone'=>'Önümi barlamak'
]][$lang];
$t=$copy;
?>
<!doctype html><html lang="<?=htmlspecialchars($lang,ENT_QUOTES,'UTF-8')?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="description" content="<?=htmlspecialchars($t['desc'],ENT_QUOTES,'UTF-8')?>">
<title>TMDealer — <?=htmlspecialchars($t['subtitle'],ENT_QUOTES,'UTF-8')?></title>
<style>
:root{--navy:#10234b;--blue:#0866d7;--blue2:#2e8bfa;--green:#20bf63;--muted:#526482;--line:#e3ebf7}
*{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;color:var(--navy);font-family:Inter,Arial,sans-serif;background:#fff}a{text-decoration:none}
header{height:88px;background:rgba(255,255,255,.96);border-bottom:1px solid #e8eef7;position:sticky;top:0;z-index:10;backdrop-filter:blur(14px)}
.nav{max-width:1320px;height:100%;margin:auto;padding:0 34px;display:flex;align-items:center;justify-content:space-between;gap:28px}
.brand{display:flex;align-items:center;gap:12px;color:var(--navy);font-size:32px;font-weight:850;letter-spacing:-1.5px;white-space:nowrap}.brand-mark{width:48px;height:48px}.brand span{color:var(--blue)}
.links{display:flex;align-items:center;gap:38px}.links a{font-size:15px;font-weight:650;color:#26385b}.links a:hover{color:var(--blue)}
.actions{display:flex;align-items:center;gap:12px}.lang{border:0;background:transparent;color:#293b5d;font-weight:700;padding:10px}.btn{display:inline-flex;align-items:center;justify-content:center;gap:9px;padding:14px 22px;border-radius:12px;font-size:15px;font-weight:750;transition:.2s}.btn-primary{color:#fff;background:linear-gradient(110deg,#0866d7,#1689ee);box-shadow:0 8px 18px #0866d72b}.btn-primary:hover{transform:translateY(-2px);box-shadow:0 12px 24px #0866d738}.btn-light{color:#0758b7;background:#fff;border:1px solid #9cc8ff}.profile{width:44px;height:44px;border-radius:50%;display:grid;place-items:center;background:#0968d8;color:#fff}
.hero{position:relative;overflow:hidden;background:radial-gradient(ellipse at 75% 42%,#d8efff 0,transparent 42%),linear-gradient(112deg,#f7fbff 0%,#eaf5ff 54%,#f4fbff 100%)}
.hero:before{content:"";position:absolute;width:760px;height:760px;border:55px solid #24ce6a24;border-radius:50%;right:-210px;top:-350px}.hero:after{content:"";position:absolute;inset:auto 0 0;height:100px;background:linear-gradient(0deg,#fff9,transparent)}
.hero-inner{position:relative;z-index:1;max-width:1320px;margin:auto;min-height:545px;padding:68px 34px 58px;display:grid;grid-template-columns:1fr 1.05fr;align-items:center;gap:28px}
.eyebrow{font-size:13px;font-weight:850;letter-spacing:2.2px;color:#31527d}.hero h1{font-size:clamp(42px,5vw,66px);line-height:1.04;letter-spacing:-2.7px;margin:22px 0 20px;max-width:650px}.hero p{font-size:19px;line-height:1.65;color:#4b6284;max-width:620px;margin:0}.hero-buttons{display:flex;gap:14px;flex-wrap:wrap;margin-top:34px}.hero-art{min-height:410px;position:relative;display:flex;align-items:center;justify-content:center}
.product-box{position:absolute;left:7%;bottom:55px;width:230px;height:250px;border-radius:14px;background:linear-gradient(135deg,#fff,#dce9f7);box-shadow:0 24px 48px #365d8a24;transform:perspective(700px) rotateY(-10deg);display:grid;place-items:center}.product-box:before{content:"";position:absolute;inset:0 auto 0 0;width:22px;background:#d3e1f1;transform:translateX(-20px) skewY(-25deg);transform-origin:right}
.qr{width:90px;height:90px;background:#fff;border:1px solid #d7e3f2;border-radius:12px;display:grid;place-items:center;box-shadow:0 8px 20px #193f7017}.qr svg{width:68px;height:68px}
.phone{position:relative;z-index:2;width:245px;height:430px;border:9px solid #17243d;border-radius:38px;background:#fff;box-shadow:0 30px 60px #173b6b35;padding:20px 15px;transform:rotate(5deg);display:flex;flex-direction:column;align-items:center}.phone:before{content:"";position:absolute;top:7px;width:78px;height:15px;border-radius:0 0 12px 12px;background:#17243d}.phone-brand{margin:26px 0 24px;font-weight:850;font-size:23px;color:var(--blue)}.phone .qr{width:150px;height:150px;border:0;box-shadow:none}.phone .qr svg{width:122px;height:122px}.verified{margin-top:18px;color:#079447;font-size:17px;font-weight:800;text-align:center}.verified small{display:block;margin-top:7px;color:#526482;font-size:12px;font-weight:600}.shield{position:absolute;z-index:3;right:2%;bottom:22px;width:115px;height:130px;filter:drop-shadow(0 12px 14px #128c5030)}
.features{max-width:1320px;margin:-10px auto 0;position:relative;z-index:2;padding:0 34px}.feature-grid{display:grid;grid-template-columns:repeat(4,1fr);background:#ffffffed;border:1px solid #e6eef8;border-radius:24px;box-shadow:0 18px 45px #1b4d8010;padding:28px 12px}.feature{display:flex;gap:16px;align-items:flex-start;padding:12px 22px;border-right:1px solid #e4edf8}.feature:last-child{border:0}.feature-icon{width:48px;height:48px;flex:0 0 48px;border-radius:14px;background:#edf6ff;color:var(--blue);display:grid;place-items:center}.feature-icon svg{width:26px;height:26px}.feature h3{font-size:16px;margin:1px 0 8px}.feature p{font-size:13px;line-height:1.55;color:#5c6e8b;margin:0}
.about{max-width:1320px;margin:0 auto;padding:82px 34px 76px;display:grid;grid-template-columns:1fr 1fr;gap:50px;align-items:center}.about h2{font-size:36px;letter-spacing:-1px;margin:0 0 16px}.about p{font-size:16px;line-height:1.8;color:var(--muted);margin:0}.about-visual{min-height:190px;border-radius:22px;background:linear-gradient(120deg,#eaf5ff,#f1fff6);display:flex;align-items:center;justify-content:center;gap:20px;color:#155fb4;font-size:18px;font-weight:800}.about-visual span{display:grid;place-items:center;width:76px;height:76px;background:#fff;border-radius:22px;box-shadow:0 8px 24px #315f8b15}
.cta{background:linear-gradient(110deg,#0d3d80,#0876d8);color:#fff;padding:54px 34px}.cta-inner{max-width:1250px;margin:auto;display:flex;justify-content:space-between;align-items:center;gap:30px}.cta h2{font-size:30px;margin:0 0 10px}.cta p{color:#d9eaff;margin:0;line-height:1.6}.cta .btn{background:#fff;color:#0758b7;white-space:nowrap}
footer{background:#0b2856;color:#c9dcf4;padding:28px 34px;text-align:center;font-size:13px}
@media(max-width:1000px){.links{gap:16px}.hero-inner{grid-template-columns:1fr 1fr}.feature-grid{grid-template-columns:repeat(2,1fr)}.feature:nth-child(2){border-right:0}.feature:nth-child(-n+2){border-bottom:1px solid #e4edf8}.hero-art{transform:scale(.9)}}
@media(max-width:720px){header{height:auto}.nav{padding:14px 18px;flex-wrap:wrap}.brand{font-size:26px}.brand-mark{width:40px;height:40px}.links{order:3;width:100%;overflow:auto;gap:22px;padding:7px 0 2px}.links a{white-space:nowrap;font-size:13px}.actions{margin-left:auto}.actions .btn{padding:10px 13px;font-size:13px}.hero-inner{grid-template-columns:1fr;padding:54px 22px 26px;gap:4px}.hero h1{font-size:44px}.hero p{font-size:16px}.hero-art{min-height:365px;transform:scale(.86);transform-origin:top center;margin-bottom:-35px}.features{padding:0 16px}.feature-grid{padding:12px;grid-template-columns:1fr}.feature{border-right:0;border-bottom:1px solid #e4edf8!important;padding:17px 10px}.feature:last-child{border-bottom:0!important}.about{grid-template-columns:1fr;padding:55px 22px;gap:24px}.about h2{font-size:29px}.cta-inner{display:block}.cta .btn{margin-top:22px}.cta{padding:42px 22px}}
@media(max-width:420px){.hero h1{font-size:37px}.hero-art{transform:scale(.73);margin-left:-35px;margin-right:-35px;margin-bottom:-85px}.actions .lang{padding:7px}.profile{width:38px;height:38px}}
</style></head><body>
<header><div class="nav">
<a class="brand" href="/" aria-label="TMDealer"><svg class="brand-mark" viewBox="0 0 48 48" aria-hidden="true"><rect x="1" y="1" width="46" height="46" rx="12" fill="#fff" stroke="#dbe8f8"/><path d="M7 8h17v4H18v12h-5V12H7zM27 8h13v4H27zM27 15h5v5h-5zM35 15h5v5h-5zM27 22h5v5h-5zM8 30h8v8H8zM19 30h5v5h-5zM28 30h8v8h-8z" fill="#0866d7"/><circle cx="38" cy="36" r="8" fill="#20bf63"/><path d="m34 36 3 3 5-6" fill="none" stroke="#fff" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/></svg><span>TMDealer</span></a>
<nav class="links"><a href="#features"><?=htmlspecialchars($t['nav1'],ENT_QUOTES,'UTF-8')?></a><a href="#business"><?=htmlspecialchars($t['nav2'],ENT_QUOTES,'UTF-8')?></a><a href="#about"><?=htmlspecialchars($t['nav3'],ENT_QUOTES,'UTF-8')?></a><a href="#support"><?=htmlspecialchars($t['nav4'],ENT_QUOTES,'UTF-8')?></a></nav>
<div class="actions"><select class="lang" aria-label="Language" onchange="location.href='/?lang='+this.value"><option value="ru" <?=$lang==='ru'?'selected':''?>>RU</option><option value="en" <?=$lang==='en'?'selected':''?>>EN</option><option value="tk" <?=$lang==='tk'?'selected':''?>>TK</option></select>
<?php if($currentUser):?><a class="profile" href="/dashboard" aria-label="<?=htmlspecialchars($t['dashboard'],ENT_QUOTES,'UTF-8')?>"><svg width="22" height="22" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="3.5" stroke="white" stroke-width="2"/><path d="M4.5 20c.7-3.3 3.3-5 7.5-5s6.8 1.7 7.5 5" stroke="white" stroke-width="2" stroke-linecap="round"/></svg></a><?php else:?><a class="btn btn-light" href="/login"><?=htmlspecialchars($t['login'],ENT_QUOTES,'UTF-8')?></a><?php endif;?></div>
</div></header>
<main>
<section class="hero"><div class="hero-inner"><div><div class="eyebrow"><?=htmlspecialchars($t['eyebrow'],ENT_QUOTES,'UTF-8')?></div><h1><?=htmlspecialchars($t['title'],ENT_QUOTES,'UTF-8')?></h1><p><?=htmlspecialchars($t['desc'],ENT_QUOTES,'UTF-8')?></p><div class="hero-buttons"><a class="btn btn-primary" href="/verify"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5"/><path d="M8 8h3v3H8zM14 8h2v2h-2zM8 14h3v3H8zM14 14h3v3h-3z"/></svg><?=htmlspecialchars($t['verify'],ENT_QUOTES,'UTF-8')?></a><a class="btn btn-light" href="/register"><?=htmlspecialchars($t['business'],ENT_QUOTES,'UTF-8')?></a></div></div>
<div class="hero-art"><div class="product-box"><div class="qr"><svg viewBox="0 0 64 64" fill="#10234b"><path d="M3 3h20v20H3zM8 8v10h10V8zM41 3h20v20H41zM46 8v10h10V8zM3 41h20v20H3zM8 46v10h10V46zM29 3h6v6h-6zM29 13h6v6h-6zM27 27h8v8h-8zM39 29h6v6h-6zM49 29h6v6h-6zM29 41h6v6h-6zM39 41h6v6h-6zM49 41h12v6H49zM29 51h6v10h-6zM39 53h6v8h-6zM51 53h10v8H51z"/></svg></div></div><div class="phone"><div class="phone-brand">TMDealer</div><div class="qr"><svg viewBox="0 0 64 64" fill="#10234b"><path d="M3 3h20v20H3zM8 8v10h10V8zM41 3h20v20H41zM46 8v10h10V8zM3 41h20v20H3zM8 46v10h10V46zM29 3h6v6h-6zM29 13h6v6h-6zM27 27h8v8h-8zM39 29h6v6h-6zM49 29h6v6h-6zM29 41h6v6h-6zM39 41h6v6h-6zM49 41h12v6H49zM29 51h6v10h-6zM39 53h6v8h-6zM51 53h10v8H51z"/></svg></div><div class="verified">✓ <?=htmlspecialchars($t['original'],ENT_QUOTES,'UTF-8')?><small><?=htmlspecialchars($t['status'],ENT_QUOTES,'UTF-8')?></small></div></div><svg class="shield" viewBox="0 0 100 116" fill="none"><path d="M50 4 91 20v34c0 27-18 45-41 58C27 99 9 81 9 54V20L50 4Z" fill="#fff" stroke="#20bf63" stroke-width="7"/><path d="m29 57 14 14 29-32" stroke="#20bf63" stroke-width="9" stroke-linecap="round" stroke-linejoin="round"/></svg></div></div></section>
<section class="features" id="features"><div class="feature-grid">
<article class="feature"><span class="feature-icon">✓</span><div><h3><?=htmlspecialchars($t['f1'],ENT_QUOTES,'UTF-8')?></h3><p><?=htmlspecialchars($t['d1'],ENT_QUOTES,'UTF-8')?></p></div></article>
<article class="feature"><span class="feature-icon">▱</span><div><h3><?=htmlspecialchars($t['f2'],ENT_QUOTES,'UTF-8')?></h3><p><?=htmlspecialchars($t['d2'],ENT_QUOTES,'UTF-8')?></p></div></article>
<article class="feature"><span class="feature-icon">▦</span><div><h3><?=htmlspecialchars($t['f3'],ENT_QUOTES,'UTF-8')?></h3><p><?=htmlspecialchars($t['d3'],ENT_QUOTES,'UTF-8')?></p></div></article>
<article class="feature"><span class="feature-icon">♙</span><div><h3><?=htmlspecialchars($t['f4'],ENT_QUOTES,'UTF-8')?></h3><p><?=htmlspecialchars($t['d4'],ENT_QUOTES,'UTF-8')?></p></div></article>
</div></section>
<section class="about" id="about"><div><h2><?=htmlspecialchars($t['about'],ENT_QUOTES,'UTF-8')?></h2><p><?=htmlspecialchars($t['aboutdesc'],ENT_QUOTES,'UTF-8')?></p></div><div class="about-visual"><span>✓</span> TMDealer <span>QR</span></div></section>
<section class="cta" id="business"><div class="cta-inner"><div><h2><?=htmlspecialchars($t['cta'],ENT_QUOTES,'UTF-8')?></h2><p><?=htmlspecialchars($t['ctad'],ENT_QUOTES,'UTF-8')?></p></div><a class="btn" href="<?=$currentUser?'/dashboard':'/register'?>"><?=htmlspecialchars($currentUser?$t['dashboard']:$t['register'],ENT_QUOTES,'UTF-8')?></a></div></section>
</main><footer id="support">© <?=date('Y')?> TMDealer · <?=htmlspecialchars($t['footer'],ENT_QUOTES,'UTF-8')?></footer></body></html>