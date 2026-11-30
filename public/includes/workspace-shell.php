<?php
/** Shared navigation frame for buyer and retail-seller workspaces. */
$workspaceTitle = $workspaceTitle ?? 'TMDealer';
$workspaceActive = $workspaceActive ?? 'account';
$workspaceUser = $workspaceUser ?? ($user ?? $u ?? []);
$workspaceName = (string)($workspaceUser['full_name'] ?? 'TMDealer user');
$workspaceInitial = function_exists('mb_substr') ? mb_strtoupper(mb_substr($workspaceName,0,1)) : strtoupper(substr($workspaceName,0,1));
?>
<link rel="stylesheet" href="/assets/role-workspace.css">
<body class="workspace-body">
<aside class="workspace-sidebar">
  <a class="workspace-brand" href="/" aria-label="TMDealer home"><span class="workspace-brand-mark">T</span><span>TMDealer</span></a>
  <div class="workspace-nav-label">Workspace</div>
  <nav class="workspace-nav" aria-label="Main navigation">
    <a class="<?= $workspaceActive==='account'?'active':'' ?>" href="/account"><span>▦</span>Account</a>
    <?php if (!empty($workspaceHasRetailSeller)): ?><a class="<?= $workspaceActive==='retail'?'active':'' ?>" href="/retail-seller"><span>▣</span>Retail Seller</a><?php endif; ?>
    <a href="/#verify"><span>⌕</span>Verify product</a>
  </nav>
  <div class="workspace-sidebar-foot">TMDealer<br>Product authenticity platform</div>
</aside>
<div class="workspace-main">
<header class="workspace-topbar">
  <div class="workspace-topbar-title"><?= htmlspecialchars($workspaceTitle,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?></div>
  <div class="workspace-top-actions">
    <div class="workspace-user"><span class="workspace-avatar"><?= htmlspecialchars($workspaceInitial,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?></span><span class="workspace-user-name"><?= htmlspecialchars($workspaceName,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?></span></div>
    <a href="/">Home</a>
  </div>
</header>
<main class="workspace-content">
