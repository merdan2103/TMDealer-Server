<?php
declare(strict_types=1);

/*
 * Buyer workspace. Included by dashboard.php after authentication.
 * All records are scoped to the currently authenticated buyer.
 */
$lang = $_SESSION['lang'] ?? 'en';
if (!in_array($lang, ['en','ru','tk'], true)) $lang = 'en';
if (!isset($user) || !is_array($user) || ($user['role'] ?? '') !== 'user') {
    http_response_code(403);
    exit('Buyer account required');
}
$pdo = tm_db();
$buyerProfileCheck = $pdo->prepare("SELECT 1 FROM business_profiles WHERE user_id=:uid AND profile_type='retail_seller' AND status='approved' LIMIT 1");
$buyerProfileCheck->execute(['uid' => (int)$user['id']]);
if ($buyerProfileCheck->fetchColumn()) {
    header('Location: /retail-seller', true, 303);
    exit;
}
$buyerId = (int)$user['id'];

$buyerText = [
    'en' => [
        'title'=>'Buyer Dashboard','eyebrow'=>'TMDEALER · PRODUCT AUTHENTICITY',
        'welcome'=>'Welcome back','subtitle'=>'Your personal space for product verification and purchase history.',
        'role'=>'Buyer','verified'=>'Verified products','scans'=>'Product checks','purchases'=>'Confirmed purchases',
        'quick'=>'Quick actions','verify'=>'Verify a product','verify_desc'=>'Scan a product QR code or enter its code to check authenticity.',
        'scan_history'=>'Scan history','scan_desc'=>'Review products you have checked.',
        'purchase_history'=>'Purchase history','purchase_desc'=>'View purchases you personally confirmed.',
        'recent_scans'=>'Recent product checks','recent_purchases'=>'Recent purchases',
        'product'=>'Product','manufacturer'=>'Manufacturer','code'=>'Code','date'=>'Date','result'=>'Result',
        'purchased'=>'Purchased','found'=>'Product found','not_found'=>'Not found',
        'no_scans'=>'You have not checked any products yet.','no_purchases'=>'You have not confirmed any purchases yet.',
        'account'=>'Account settings','empty_title'=>'Your activity will appear here',
        'empty_desc'=>'Use product verification to start building your personal product history.',
        'view_all'=>'View all','unknown'=>'Product information unavailable'
    ],
    'ru' => [
        'title'=>'Кабинет покупателя','eyebrow'=>'TMDEALER · ПОДЛИННОСТЬ ТОВАРОВ',
        'welcome'=>'С возвращением','subtitle'=>'Ваше личное пространство для проверки товаров и истории покупок.',
        'role'=>'Покупатель','verified'=>'Найденные товары','scans'=>'Проверки товаров','purchases'=>'Подтверждённые покупки',
        'quick'=>'Быстрые действия','verify'=>'Проверить товар','verify_desc'=>'Отсканируйте QR-код или введите код товара для проверки подлинности.',
        'scan_history'=>'История проверок','scan_desc'=>'Просматривайте товары, подлинность которых вы проверяли.',
        'purchase_history'=>'История покупок','purchase_desc'=>'Просматривайте покупки, подтверждённые лично вами.',
        'recent_scans'=>'Последние проверки','recent_purchases'=>'Последние покупки',
        'product'=>'Товар','manufacturer'=>'Производитель','code'=>'Код','date'=>'Дата','result'=>'Результат',
        'purchased'=>'Куплен','found'=>'Товар найден','not_found'=>'Не найден',
        'no_scans'=>'Вы пока не проверяли товары.','no_purchases'=>'Вы пока не подтверждали покупки.',
        'account'=>'Настройки аккаунта','empty_title'=>'Здесь будет отображаться ваша активность',
        'empty_desc'=>'Начните с проверки товара, чтобы сформировать личную историю товаров.',
        'view_all'=>'Все записи','unknown'=>'Информация о товаре недоступна'
    ],
    'tk' => [
        'title'=>'Alyjynyň paneli','eyebrow'=>'TMDEALER · HARYTLARYŇ HAKYKYLYGY',
        'welcome'=>'Hoş geldiňiz','subtitle'=>'Harytlary barlamak we satyn alyş taryhy üçin şahsy giňişligiňiz.',
        'role'=>'Alyjy','verified'=>'Tapylan harytlar','scans'=>'Haryt barlaglary','purchases'=>'Tassyklanan satyn alyşlar',
        'quick'=>'Çalt hereketler','verify'=>'Harydy barlamak','verify_desc'=>'Hakykylygyny barlamak üçin QR kody skanirläň ýa-da kody giriziň.',
        'scan_history'=>'Barlag taryhy','scan_desc'=>'Barlan harytlaryňyzy görüň.',
        'purchase_history'=>'Satyn alyş taryhy','purchase_desc'=>'Özüňiz tassyk eden satyn alyşlaryňyzy görüň.',
        'recent_scans'=>'Soňky barlaglar','recent_purchases'=>'Soňky satyn alyşlar',
        'product'=>'Haryt','manufacturer'=>'Öndüriji','code'=>'Kod','date'=>'Sene','result'=>'Netije',
        'purchased'=>'Satyn alyndy','found'=>'Haryt tapyldy','not_found'=>'Tapylmady',
        'no_scans'=>'Siz entek harytlary barlamadyňyz.','no_purchases'=>'Siz entek satyn alyşlary tassyklamadyňyz.',
        'account'=>'Hasap sazlamalary','empty_title'=>'Siziň işjeňligiňiz şu ýerde görkeziler',
        'empty_desc'=>'Şahsy haryt taryhyňyzy döretmek üçin harydy barlamakdan başlaň.',
        'view_all'=>'Ählisini görmek','unknown'=>'Haryt maglumatlary elýeterli däl'
    ]
][$lang];

$buyerView = (string)($_GET['view'] ?? 'overview');
if (!in_array($buyerView, ['overview', 'scans', 'purchases'], true)) $buyerView = 'overview';
$historyLimit = $buyerView === 'overview' ? 5 : 100;

$scanRows = [];
$purchaseRows = [];
$scanCount = 0;
$foundCount = 0;
$purchaseCount = 0;

/* scan_history is optional on installations where scan tracking has not yet been migrated. */
try {
    $st = $pdo->prepare("SELECT COUNT(*) FROM scan_history WHERE user_id = :uid");
    $st->execute(['uid'=>$buyerId]);
    $scanCount = (int)$st->fetchColumn();

    $st = $pdo->prepare("SELECT COUNT(*) FROM scan_history WHERE user_id = :uid AND result = 'found'");
    $st->execute(['uid'=>$buyerId]);
    $foundCount = (int)$st->fetchColumn();

    $st = $pdo->prepare("SELECT sh.code_value, sh.result, sh.scanned_at, p.product_name, p.model, m.company_name AS manufacturer_name
        FROM scan_history sh
        LEFT JOIN products p ON p.id = sh.product_id
        LEFT JOIN manufacturers m ON m.id = p.manufacturer_id
        WHERE sh.user_id = :uid
        ORDER BY sh.scanned_at DESC, sh.id DESC LIMIT {$historyLimit}");
    $st->execute(['uid'=>$buyerId]);
    $scanRows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('TMDealer buyer dashboard scan history: '.$e->getMessage());
}

try {
    $st = $pdo->prepare("SELECT COUNT(*) FROM product_purchases WHERE user_id = :uid");
    $st->execute(['uid'=>$buyerId]);
    $purchaseCount = (int)$st->fetchColumn();

    $st = $pdo->prepare("SELECT pp.purchased_at, p.product_name, p.model, m.company_name AS manufacturer_name, pc.code_value
        FROM product_purchases pp
        LEFT JOIN products p ON p.id = pp.product_id
        LEFT JOIN manufacturers m ON m.id = p.manufacturer_id
        LEFT JOIN product_codes pc ON pc.id = pp.product_code_id
        WHERE pp.user_id = :uid
        ORDER BY pp.purchased_at DESC, pp.id DESC LIMIT {$historyLimit}");
    $st->execute(['uid'=>$buyerId]);
    $purchaseRows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('TMDealer buyer dashboard purchases: '.$e->getMessage());
}

$workspaceTitle = $buyerView === 'scans' ? $buyerText['scan_history'] : ($buyerView === 'purchases' ? $buyerText['purchase_history'] : $buyerText['title']);
$workspaceActive = $buyerView === 'overview' ? 'buyer' : $buyerView;
$workspaceUser = $user;
$workspaceIsBuyer = true;
$workspaceHasBusinessProfiles = false;
$workspaceHasRetailSeller = false;

function buyer_h(mixed $value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="<?=buyer_h($lang)?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=buyer_h($buyerText['title'])?> — TMDealer</title>
<link rel="stylesheet" href="/assets/role-workspace.css">
<style>
.buyer-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-bottom:26px}
.buyer-stat,.buyer-panel,.buyer-action{background:#fff;border:1px solid #e5eaf2;border-radius:14px;box-shadow:0 5px 18px #183b5b08}
.buyer-stat{padding:20px 22px}
.buyer-stat-label{color:#718096;font-size:13px;font-weight:650}
.buyer-stat-value{margin-top:7px;color:#173b5d;font-size:30px;font-weight:800;letter-spacing:-.7px}
.buyer-section-title{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:26px 0 14px}
.buyer-section-title h2{margin:0;color:#173b5d;font-size:19px}
.buyer-actions{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}
.buyer-action{display:block;padding:20px;text-decoration:none;color:inherit;transition:transform .15s,box-shadow .15s}
.buyer-action:hover{transform:translateY(-2px);box-shadow:0 12px 25px #183b5b12}
.buyer-action-icon{display:grid;place-items:center;width:42px;height:42px;margin-bottom:14px;border-radius:12px;background:#eaf4fb;color:#1767a6;font-size:21px;font-weight:800}
.buyer-action strong{display:block;color:#173b5d;font-size:15px}
.buyer-action span:last-child{display:block;margin-top:6px;color:#718096;font-size:13px;line-height:1.5}
.buyer-panels{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.buyer-panel{padding:20px;min-width:0}
.buyer-panel h3{margin:0 0 14px;color:#173b5d;font-size:16px}
.buyer-table-wrap{overflow-x:auto}
.buyer-table{width:100%;border-collapse:collapse;font-size:13px}
.buyer-table th,.buyer-table td{padding:11px 9px;border-bottom:1px solid #edf0f4;text-align:left;vertical-align:top}
.buyer-table th{color:#718096;font-size:11px;text-transform:uppercase;letter-spacing:.5px}
.buyer-muted{color:#718096}
.buyer-empty{padding:20px 12px;text-align:center;color:#718096;background:#f7f9fc;border-radius:10px;font-size:13px}
.buyer-status{display:inline-block;padding:4px 8px;border-radius:20px;background:#e9f8ef;color:#18794e;font-size:11px;font-weight:700}
.buyer-status.bad{background:#fff0f0;color:#a52d36}
.buyer-account-link{color:#1767a6;text-decoration:none;font-weight:700}
@media(max-width:900px){.buyer-actions{grid-template-columns:1fr 1fr}.buyer-panels{grid-template-columns:1fr}}
@media(max-width:680px){.buyer-stats{grid-template-columns:1fr 1fr}.buyer-actions{grid-template-columns:1fr}.buyer-hero{padding:24px 20px}.buyer-stat{padding:16px}.buyer-stat-value{font-size:25px}}
</style>
</head>
<?php require __DIR__ . '/includes/workspace-shell.php'; ?>
<?php if ($buyerView === 'overview'): ?>
<section class="workspace-hero">
  <div>
    <div class="workspace-hero-eyebrow"><?=buyer_h($buyerText['eyebrow'])?></div>
    <h1><?=buyer_h($buyerText['welcome'])?>, <?=buyer_h($user['full_name'])?>!</h1>
    <p><?=buyer_h($buyerText['subtitle'])?></p>
    <div class="workspace-hero-badges"><span class="workspace-role-badge"><?=buyer_h($buyerText['role'])?></span></div>
  </div>
</section>
<section class="buyer-stats" aria-label="Buyer activity statistics">
  <article class="buyer-stat"><div class="buyer-stat-label"><?=buyer_h($buyerText['scans'])?></div><div class="buyer-stat-value"><?=number_format($scanCount)?></div></article>
  <article class="buyer-stat"><div class="buyer-stat-label"><?=buyer_h($buyerText['verified'])?></div><div class="buyer-stat-value"><?=number_format($foundCount)?></div></article>
  <article class="buyer-stat"><div class="buyer-stat-label"><?=buyer_h($buyerText['purchases'])?></div><div class="buyer-stat-value"><?=number_format($purchaseCount)?></div></article>
</section>
<div class="buyer-section-title"><h2><?=buyer_h($buyerText['quick'])?></h2></div>
<section class="buyer-actions">
  <a class="buyer-action" href="/verify"><span class="buyer-action-icon">⌕</span><strong><?=buyer_h($buyerText['verify'])?></strong><span><?=buyer_h($buyerText['verify_desc'])?></span></a>
  <a class="buyer-action" href="/dashboard?view=scans"><span class="buyer-action-icon">▤</span><strong><?=buyer_h($buyerText['scan_history'])?></strong><span><?=buyer_h($buyerText['scan_desc'])?></span></a>
  <a class="buyer-action" href="/dashboard?view=purchases"><span class="buyer-action-icon">▣</span><strong><?=buyer_h($buyerText['purchase_history'])?></strong><span><?=buyer_h($buyerText['purchase_desc'])?></span></a>
</section>
<?php endif; ?>

<?php if ($buyerView === 'overview' || $buyerView === 'scans'): ?>
<div class="buyer-section-title"><h2><?=buyer_h($buyerView === 'scans' ? $buyerText['scan_history'] : $buyerText['recent_scans'])?></h2><?php if ($buyerView === 'overview'): ?><a class="buyer-account-link" href="/dashboard?view=scans"><?=buyer_h($buyerText['view_all'])?> →</a><?php endif; ?></div>
<section class="buyer-panel">
<?php if (!$scanRows): ?>
  <div class="buyer-empty"><?=buyer_h($buyerText['no_scans'])?></div>
<?php else: ?>
  <div class="buyer-table-wrap"><table class="buyer-table"><thead><tr><th><?=buyer_h($buyerText['product'])?></th><th><?=buyer_h($buyerText['code'])?></th><th><?=buyer_h($buyerText['date'])?></th><th><?=buyer_h($buyerText['result'])?></th></tr></thead><tbody>
  <?php foreach ($scanRows as $row): $isFound = ($row['result'] ?? '') === 'found'; ?>
    <tr><td><?=buyer_h($row['product_name'] ?: $buyerText['unknown'])?><?php if (!empty($row['model'])): ?><div class="buyer-muted"><?=buyer_h($row['model'])?></div><?php endif; ?><?php if (!empty($row['manufacturer_name'])): ?><div class="buyer-muted"><?=buyer_h($row['manufacturer_name'])?></div><?php endif; ?></td><td><?=buyer_h($row['code_value'])?></td><td><?=buyer_h($row['scanned_at'])?></td><td><span class="buyer-status <?=$isFound?'':'bad'?>"><?=buyer_h($isFound?$buyerText['found']:$buyerText['not_found'])?></span></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
</section>
<?php endif; ?>

<?php if ($buyerView === 'overview' || $buyerView === 'purchases'): ?>
<div class="buyer-section-title"><h2><?=buyer_h($buyerView === 'purchases' ? $buyerText['purchase_history'] : $buyerText['recent_purchases'])?></h2><?php if ($buyerView === 'overview'): ?><a class="buyer-account-link" href="/dashboard?view=purchases"><?=buyer_h($buyerText['view_all'])?> →</a><?php endif; ?></div>
<section class="buyer-panel">
<?php if (!$purchaseRows): ?>
  <div class="buyer-empty"><?=buyer_h($buyerText['no_purchases'])?></div>
<?php else: ?>
  <div class="buyer-table-wrap"><table class="buyer-table"><thead><tr><th><?=buyer_h($buyerText['product'])?></th><th><?=buyer_h($buyerText['code'])?></th><th><?=buyer_h($buyerText['date'])?></th><th><?=buyer_h($buyerText['result'])?></th></tr></thead><tbody>
  <?php foreach ($purchaseRows as $row): ?>
    <tr><td><?=buyer_h($row['product_name'] ?: $buyerText['unknown'])?><?php if (!empty($row['model'])): ?><div class="buyer-muted"><?=buyer_h($row['model'])?></div><?php endif; ?><?php if (!empty($row['manufacturer_name'])): ?><div class="buyer-muted"><?=buyer_h($row['manufacturer_name'])?></div><?php endif; ?></td><td><?=buyer_h($row['code_value'])?></td><td><?=buyer_h($row['purchased_at'])?></td><td><span class="buyer-status"><?=buyer_h($buyerText['purchased'])?></span></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
</section>
<?php endif; ?>
<?php require __DIR__ . '/includes/workspace-shell-end.php'; ?>
</html>
