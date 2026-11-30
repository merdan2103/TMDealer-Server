<?php
declare(strict_types=1);

require_once '/var/www/tmdealer/app/auth.php';
tm_start_session();

$supported = ['ru', 'en', 'tk'];
if (isset($_GET['lang']) && in_array($_GET['lang'], $supported, true)) {
    $_SESSION['lang'] = $_GET['lang'];
}
$lang = $_SESSION['lang'] ?? 'ru';

$text = [
    'ru' => [
        'subtitle' => 'Национальная платформа цифровой маркировки',
        'tag' => 'ЦИФРОВАЯ ИДЕНТИФИКАЦИЯ ПРОДУКЦИИ',
        'title' => 'Каждый продукт имеет свою цифровую историю',
        'desc' => 'TMDealer — платформа для идентификации, проверки подлинности и прослеживаемости продукции на рынке Туркменистана.',
        'login' => 'Вход',
        'dashboard' => 'Личный кабинет',
        'register' => 'Зарегистрироваться',
        'features' => 'Возможности платформы',
        'f1' => 'Цифровая маркировка',
        'd1' => 'Уникальные коды для идентификации каждой единицы продукции.',
        'f2' => 'Проверка подлинности',
        'd2' => 'Проверяйте информацию о товаре с помощью QR-кода.',
        'f3' => 'Прослеживаемость',
        'd3' => 'Прозрачная история движения продукции.',
        'f4' => 'Для производителей',
        'd4' => 'Регистрация компаний и управление ассортиментом.',
        'about' => 'Единая цифровая среда',
        'aboutdesc' => 'TMDealer объединяет производителей, товары и потребителей в единой системе цифровой идентификации.',
        'footer' => 'Национальная платформа цифровой маркировки',
    ],
    'en' => [
        'subtitle' => 'National Digital Product Identification Platform',
        'tag' => 'DIGITAL PRODUCT IDENTIFICATION',
        'title' => 'Every product has its own digital story',
        'desc' => 'TMDealer is a platform for product identification, authenticity verification and traceability in the Turkmenistan market.',
        'login' => 'Log in',
        'dashboard' => 'Dashboard',
        'register' => 'Register',
        'features' => 'Platform capabilities',
        'f1' => 'Digital identification',
        'd1' => 'Unique codes to identify every individual product.',
        'f2' => 'Authenticity verification',
        'd2' => 'Check product information using a QR code.',
        'f3' => 'Traceability',
        'd3' => 'Transparent product history and movement.',
        'f4' => 'For manufacturers',
        'd4' => 'Company registration and product management.',
        'about' => 'A unified digital environment',
        'aboutdesc' => 'TMDealer connects manufacturers, products and consumers in one digital identification system.',
        'footer' => 'National Digital Product Identification Platform',
    ],
    'tk' => [
        'subtitle' => 'Milli sanly belgileý platformasy',
        'tag' => 'ÖNÜMLERIŇ SANLY IDENTIFIKASIÝASY',
        'title' => 'Her önümiň öz sanly taryhy bar',
        'desc' => 'TMDealer — Türkmenistanda önümleri tanamak, hakykylygyny barlamak we yzarlamak üçin platforma.',
        'login' => 'Ulgama girmek',
        'dashboard' => 'Şahsy otag',
        'register' => 'Hasaba durmak',
        'features' => 'Platformanyň mümkinçilikleri',
        'f1' => 'Sanly belgileme',
        'd1' => 'Her önüm birligi üçin özboluşly kodlar.',
        'f2' => 'Hakykylygyny barlamak',
        'd2' => 'QR-kod arkaly önüm baradaky maglumatlary barlamak.',
        'f3' => 'Yzarlamak',
        'd3' => 'Önümiň hereketiniň aýdyň taryhy.',
        'f4' => 'Öndürijiler üçin',
        'd4' => 'Kompaniýalary hasaba almak we önümleri dolandyrmak.',
        'about' => 'Ýeke-täk sanly gurşaw',
        'aboutdesc' => 'TMDealer öndürijileri, önümleri we sarp edijileri ýeke-täk sanly ulgamda birleşdirýär.',
        'footer' => 'Milli sanly belgileý platformasy',
    ],
];

$t = $text[$lang];
$currentUser = tm_current_user();
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang, ENT_QUOTES, 'UTF-8') ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="<?= htmlspecialchars($t['desc'], ENT_QUOTES, 'UTF-8') ?>">
<title>TMDealer — <?= htmlspecialchars($t['subtitle'], ENT_QUOTES, 'UTF-8') ?></title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:Arial,Helvetica,sans-serif;color:#172b45;background:#f5f8fc}
a{text-decoration:none}
header{background:#fff;border-bottom:1px solid #e5ebf2}
.nav{max-width:1180px;margin:auto;padding:20px 24px;display:flex;align-items:center;justify-content:space-between;gap:20px}
.logo{font-size:27px;font-weight:800;color:#123d68;letter-spacing:-1px}
.logo span{color:#19a6a0}
.subtitle{font-size:12px;color:#718096;margin-top:4px}
.actions{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.lang a{color:#65758b;font-size:13px;padding:7px}
.lang a.active{color:#087f83;font-weight:bold}
.btn{display:inline-block;padding:12px 21px;border-radius:7px;font-size:14px;font-weight:700}
.btn-outline{border:1px solid #174b78;color:#174b78}
.btn-primary{background:#087f83;color:white}
.profile-link{display:inline-flex;align-items:center;justify-content:center;width:42px;height:42px;padding:0;border:1px solid #dce6ef;border-radius:50%;background:#f5f9fc;color:#174b78;transition:background .18s,border-color .18s,transform .18s}
.profile-link:hover{background:#eaf2f8;border-color:#b9cde0;transform:translateY(-1px)}
.profile-link svg{width:21px;height:21px;display:block}
.profile-link:focus-visible{outline:3px solid rgba(8,127,131,.25);outline-offset:2px}

.hero{background:linear-gradient(120deg,#102f50,#15577a 65%,#087f83);color:white}
.hero-inner{max-width:1180px;margin:auto;padding:90px 24px 100px}
.tag{font-size:12px;letter-spacing:2px;color:#8ce0d8;font-weight:bold}
h1{font-size:clamp(36px,5vw,58px);line-height:1.12;max-width:760px;margin:22px 0}
.hero p{font-size:18px;line-height:1.7;color:#d5e5f1;max-width:680px}
.hero-buttons{display:flex;gap:14px;flex-wrap:wrap;margin-top:32px}
.hero .btn-primary{background:#19aaa2;color:white}
.hero .btn-outline{border-color:#a8c6d9;color:white}
.section{max-width:1180px;margin:auto;padding:68px 24px}
.section h2{font-size:30px;margin:0 0 32px;color:#173b5d}
.cards{display:grid;grid-template-columns:repeat(4,1fr);gap:18px}
.card{background:white;border:1px solid #e6edf4;border-radius:12px;padding:25px;min-height:190px;box-shadow:0 5px 20px rgba(20,50,80,.04)}
.card .num{font-size:13px;color:#07938f;font-weight:bold;letter-spacing:1px}
.card h3{font-size:18px;margin:17px 0 10px;color:#183d60}
.card p{font-size:14px;line-height:1.65;color:#718096;margin:0}
.about{background:#eaf2f8}
.about-inner{max-width:1180px;margin:auto;padding:55px 24px}
.about h2{margin:0 0 14px;color:#173b5d}
.about p{max-width:850px;line-height:1.8;color:#52677d}
footer{background:#102f50;color:#c5d5e2;padding:25px 24px;text-align:center;font-size:13px}
@media(max-width:850px){.cards{grid-template-columns:repeat(2,1fr)}}
@media(max-width:560px){.nav{align-items:flex-start;flex-direction:column}.actions{width:100%}.hero-inner{padding:65px 24px}.cards{grid-template-columns:1fr}.section{padding:48px 24px}}
</style>
</head>
<body>
<header>
<div class="nav">
  <div>
    <div class="logo">TM<span>Dealer</span></div>
    <div class="subtitle"><?= htmlspecialchars($t['subtitle'], ENT_QUOTES, 'UTF-8') ?></div>
  </div>
  <div class="actions">
    <div class="lang">
      <a class="<?= $lang==='ru'?'active':'' ?>" href="?lang=ru">RU</a>
      <a class="<?= $lang==='en'?'active':'' ?>" href="?lang=en">EN</a>
      <a class="<?= $lang==='tk'?'active':'' ?>" href="?lang=tk">TK</a>
    </div>
    <?php if ($currentUser): ?>
    <a class="profile-link" href="/dashboard" aria-label="<?= htmlspecialchars($t['dashboard'], ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($t['dashboard'], ENT_QUOTES, 'UTF-8') ?>">
      <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="8" r="3.5" stroke="currentColor" stroke-width="1.8"/><path d="M4.8 20c.6-3.2 3.4-5.2 7.2-5.2s6.6 2 7.2 5.2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
    </a>
    <?php else: ?>
    <a class="btn btn-outline" href="/login"><?= htmlspecialchars($t['login'], ENT_QUOTES, 'UTF-8') ?></a>
    <?php endif; ?>
    <a class="btn btn-primary" href="/register"><?= htmlspecialchars($t['register'], ENT_QUOTES, 'UTF-8') ?></a>
  </div>
</div>
</header>

<main>
<section class="hero">
<div class="hero-inner">
  <div class="tag"><?= htmlspecialchars($t['tag'], ENT_QUOTES, 'UTF-8') ?></div>
  <h1><?= htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8') ?></h1>
  <p><?= htmlspecialchars($t['desc'], ENT_QUOTES, 'UTF-8') ?></p>
  <div class="hero-buttons">
    <a class="btn btn-primary" href="/register"><?= htmlspecialchars($t['register'], ENT_QUOTES, 'UTF-8') ?></a>
    <?php if ($currentUser): ?>
    <a class="btn btn-outline" href="/dashboard"><?= htmlspecialchars($t['dashboard'], ENT_QUOTES, 'UTF-8') ?></a>
    <?php else: ?>
    <a class="btn btn-outline" href="/login"><?= htmlspecialchars($t['login'], ENT_QUOTES, 'UTF-8') ?></a>
    <?php endif; ?>
  </div>
</div>
</section>

<section class="section">
<h2><?= htmlspecialchars($t['features'], ENT_QUOTES, 'UTF-8') ?></h2>
<div class="cards">
  <article class="card"><div class="num">01</div><h3><?= htmlspecialchars($t['f1'], ENT_QUOTES, 'UTF-8') ?></h3><p><?= htmlspecialchars($t['d1'], ENT_QUOTES, 'UTF-8') ?></p></article>
  <article class="card"><div class="num">02</div><h3><?= htmlspecialchars($t['f2'], ENT_QUOTES, 'UTF-8') ?></h3><p><?= htmlspecialchars($t['d2'], ENT_QUOTES, 'UTF-8') ?></p></article>
  <article class="card"><div class="num">03</div><h3><?= htmlspecialchars($t['f3'], ENT_QUOTES, 'UTF-8') ?></h3><p><?= htmlspecialchars($t['d3'], ENT_QUOTES, 'UTF-8') ?></p></article>
  <article class="card"><div class="num">04</div><h3><?= htmlspecialchars($t['f4'], ENT_QUOTES, 'UTF-8') ?></h3><p><?= htmlspecialchars($t['d4'], ENT_QUOTES, 'UTF-8') ?></p></article>
</div>
</section>

<section class="about">
<div class="about-inner">
  <h2><?= htmlspecialchars($t['about'], ENT_QUOTES, 'UTF-8') ?></h2>
  <p><?= htmlspecialchars($t['aboutdesc'], ENT_QUOTES, 'UTF-8') ?></p>
</div>
</section>
</main>

<footer>© <?= date('Y') ?> TMDealer. <?= htmlspecialchars($t['footer'], ENT_QUOTES, 'UTF-8') ?></footer>
</body>
</html>
