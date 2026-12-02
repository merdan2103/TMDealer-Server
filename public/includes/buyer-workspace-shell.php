<?php
/** Buyer-only workspace frame. Isolated from the legacy shared shell. */
$workspaceTitle = $workspaceTitle ?? 'Buyer Dashboard';
$workspaceUser = $workspaceUser ?? ($user ?? []);
$workspaceName = (string)($workspaceUser['full_name'] ?? 'TMDealer user');
$workspaceInitial = function_exists('mb_substr') ? mb_strtoupper(mb_substr($workspaceName,0,1)) : strtoupper(substr($workspaceName,0,1));
$workspaceLang = $lang ?? ($_SESSION['lang'] ?? 'en');
if (!in_array($workspaceLang, ['en','ru','tk'], true)) $workspaceLang = 'en';
$navText = [
 'en'=>['workspace'=>'WORKSPACE','dashboard'=>'Buyer Dashboard','verify'=>'Verify product','scans'=>'Scan history','purchases'=>'Purchase history','account'=>'Account settings','home'=>'Home','signout'=>'Sign out','language'=>'Language','footer'=>'Product authenticity platform'],
 'ru'=>['workspace'=>'РАБОЧЕЕ ПРОСТРАНСТВО','dashboard'=>'Кабинет покупателя','verify'=>'Проверить товар','scans'=>'История проверок','purchases'=>'История покупок','account'=>'Настройки аккаунта','home'=>'Главная','signout'=>'Выйти','language'=>'Язык','footer'=>'Платформа проверки подлинности товаров'],
 'tk'=>['workspace'=>'IŞ ÝERI','dashboard'=>'Alyjynyň paneli','verify'=>'Harydy barlamak','scans'=>'Barlag taryhy','purchases'=>'Satyn alyş taryhy','account'=>'Hasap sazlamalary','home'=>'Baş sahypa','signout'=>'Çykmak','language'=>'Dil','footer'=>'Harytlaryň hakykylygyny barlamak platformasy']
][$workspaceLang];
?>
<body class="workspace-body">
<aside class="workspace-sidebar">
  <a class="workspace-brand" href="/" aria-label="TMDealer home"><span class="workspace-brand-mark">T</span><span>TMDealer</span></a>
  <div class="workspace-nav-label"><?=htmlspecialchars($navText['workspace'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></div>
  <nav class="workspace-nav" aria-label="Buyer navigation">
    <a class="active" href="/dashboard"><span>⌂</span><?=htmlspecialchars($navText['dashboard'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></a>
    <a href="/verify"><span>⌕</span><?=htmlspecialchars($navText['verify'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></a>
    <a href="/dashboard#scans"><span>▤</span><?=htmlspecialchars($navText['scans'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></a>
    <a href="/dashboard#purchases"><span>▣</span><?=htmlspecialchars($navText['purchases'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></a>
    <a href="/account#account-settings"><span>⚙</span><?=htmlspecialchars($navText['account'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></a>
  </nav>
  <div class="workspace-sidebar-foot">TMDealer<br><?=htmlspecialchars($navText['footer'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></div>
</aside>
<div class="workspace-main">
<header class="workspace-topbar">
  <div class="workspace-topbar-title"><?=htmlspecialchars($workspaceTitle,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></div>
  <div class="workspace-top-actions">
    <div class="workspace-user"><span class="workspace-avatar"><?=htmlspecialchars($workspaceInitial,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></span><span class="workspace-user-name"><?=htmlspecialchars($workspaceName,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></span></div>
    <a href="/"><?=htmlspecialchars($navText['home'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></a>
    <label class="workspace-language"><span class="sr-only"><?=htmlspecialchars($navText['language'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></span><select aria-label="<?=htmlspecialchars($navText['language'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?>" onchange="location.href=location.pathname+'?lang='+this.value"><option value="en" <?=$workspaceLang==='en'?'selected':''?>>English</option><option value="ru" <?=$workspaceLang==='ru'?'selected':''?>>Русский</option><option value="tk" <?=$workspaceLang==='tk'?'selected':''?>>Türkmençe</option></select></label>
    <form method="post" action="/logout"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(tm_csrf_token(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?>"><button class="workspace-signout" type="submit"><?=htmlspecialchars($navText['signout'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></button></form>
  </div>
</header>
<main class="workspace-content">
