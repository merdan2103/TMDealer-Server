<?php
/** Shared navigation frame for Buyer, Retail Seller, and business workspaces. */
$workspaceTitle = $workspaceTitle ?? 'TMDealer';
$workspaceActive = $workspaceActive ?? 'account';
$workspaceUser = $workspaceUser ?? ($user ?? $u ?? []);
$workspaceName = (string)($workspaceUser['full_name'] ?? 'TMDealer user');
$workspaceInitial = function_exists('mb_substr') ? mb_strtoupper(mb_substr($workspaceName,0,1)) : strtoupper(substr($workspaceName,0,1));
$workspaceLang = $_SESSION['lang'] ?? 'en';
if (!in_array($workspaceLang, ['en','ru','tk'], true)) $workspaceLang = 'en';
$workspaceText = [
 'en'=>['workspace'=>'WORKSPACE','account'=>'Account Settings','profiles'=>'Business Profiles','retail'=>'Retail Seller','verify'=>'Verify product','home'=>'Home','signout'=>'Sign out','language'=>'Language','footer'=>'Product authenticity platform','buyer_dashboard'=>'Buyer Dashboard','scan_history'=>'Scan history','purchase_history'=>'Purchase history'],
 'ru'=>['workspace'=>'РАБОЧЕЕ ПРОСТРАНСТВО','account'=>'Настройки аккаунта','profiles'=>'Бизнес-профили','retail'=>'Розничный продавец','verify'=>'Проверить товар','home'=>'Главная','signout'=>'Выйти','language'=>'Язык','footer'=>'Платформа проверки подлинности товаров','buyer_dashboard'=>'Кабинет покупателя','scan_history'=>'История проверок','purchase_history'=>'История покупок'],
 'tk'=>['workspace'=>'IŞ ÝERI','account'=>'Hasap sazlamalary','profiles'=>'Iş profilleri','retail'=>'Bölek satujy','verify'=>'Harydy barlamak','home'=>'Baş sahypa','signout'=>'Çykmak','language'=>'Dil','footer'=>'Harytlaryň hakykylygyny barlamak platformasy','buyer_dashboard'=>'Alyjynyň paneli','scan_history'=>'Barlag taryhy','purchase_history'=>'Satyn alyş taryhy']
][$workspaceLang];
?>
<body class="workspace-body">
<aside class="workspace-sidebar">
  <a class="workspace-brand" href="/" aria-label="TMDealer home"><span class="workspace-brand-mark">T</span><span>TMDealer</span></a>
  <div class="workspace-nav-label"><?=htmlspecialchars($workspaceText['workspace'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></div>
  <nav class="workspace-nav" aria-label="Main navigation">
    <?php if (!empty($workspaceIsBuyer)): ?>
      <a class="<?= $workspaceActive==='buyer'?'active':'' ?>" href="/dashboard"><span>⌂</span><?=htmlspecialchars($workspaceText['buyer_dashboard'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></a>
      <a class="<?= $workspaceActive==='verify'?'active':'' ?>" href="/verify"><span>⌕</span><?=htmlspecialchars($workspaceText['verify'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></a>
      <a class="<?= $workspaceActive==='scans'?'active':'' ?>" href="/dashboard?view=scans"><span>▤</span><?=htmlspecialchars($workspaceText['scan_history'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></a>
      <a class="<?= $workspaceActive==='purchases'?'active':'' ?>" href="/dashboard?view=purchases"><span>▣</span><?=htmlspecialchars($workspaceText['purchase_history'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></a>
      <a class="<?= $workspaceActive==='account'?'active':'' ?>" href="/account#account-settings"><span>⚙</span><?=htmlspecialchars($workspaceText['account'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></a>
    <?php else: ?>
      <a class="<?= $workspaceActive==='account'?'active':'' ?>" href="/account#account-settings"><span>⚙</span><?=htmlspecialchars($workspaceText['account'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></a>
      <?php if (!empty($workspaceHasBusinessProfiles)): ?><a class="<?= $workspaceActive==='profiles'?'active':'' ?>" href="/account#business-profiles"><span>▧</span><?=htmlspecialchars($workspaceText['profiles'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></a><?php endif; ?>
      <?php if (!empty($workspaceHasRetailSeller)): ?><a class="<?= $workspaceActive==='retail'?'active':'' ?>" href="/retail-seller"><span>▣</span><?=htmlspecialchars($workspaceText['retail'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></a><?php endif; ?>
      <a class="<?= $workspaceActive==='verify'?'active':'' ?>" href="/verify"><span>⌕</span><?=htmlspecialchars($workspaceText['verify'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></a>
    <?php endif; ?>
  </nav>
  <div class="workspace-sidebar-foot">TMDealer<br><?=htmlspecialchars($workspaceText['footer'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></div>
</aside>
<div class="workspace-main">
<header class="workspace-topbar">
  <div class="workspace-topbar-title"><?= htmlspecialchars($workspaceTitle,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?></div>
  <div class="workspace-top-actions">
    <div class="workspace-user"><span class="workspace-avatar"><?= htmlspecialchars($workspaceInitial,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?></span><span class="workspace-user-name"><?= htmlspecialchars($workspaceName,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?></span></div>
    <a href="/"><?=htmlspecialchars($workspaceText['home'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></a>
    <label class="workspace-language"><span class="sr-only"><?=htmlspecialchars($workspaceText['language'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></span><select aria-label="<?=htmlspecialchars($workspaceText['language'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?>" onchange="location.href=location.pathname+'?lang='+this.value"><option value="en" <?=$workspaceLang==='en'?'selected':''?>>English</option><option value="ru" <?=$workspaceLang==='ru'?'selected':''?>>Русский</option><option value="tk" <?=$workspaceLang==='tk'?'selected':''?>>Türkmençe</option></select></label>
    <form method="post" action="/logout"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(tm_csrf_token(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?>"><button class="workspace-signout" type="submit"><?=htmlspecialchars($workspaceText['signout'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></button></form>
  </div>
</header>
<main class="workspace-content">
<script>document.addEventListener('DOMContentLoaded',()=>{if(location.hash==='#business-profiles'){document.querySelectorAll('.workspace-nav a').forEach(a=>a.classList.toggle('active',a.getAttribute('href')==='/account#business-profiles'));}});</script>
