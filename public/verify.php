<?php
declare(strict_types=1);

require_once '/var/www/tmdealer/app/auth.php';
tm_start_session();
$viewer = tm_current_user();
$isBuyerWorkspace = false;
$hasRetailSellerProfile = false;
if ($viewer) {
    try {
        $sellerProfileCheck = tm_db()->prepare("SELECT 1 FROM business_profiles WHERE user_id=:uid AND profile_type='retail_seller' AND status='approved' LIMIT 1");
        $sellerProfileCheck->execute(['uid' => (int)$viewer['id']]);
        $hasRetailSellerProfile = (bool)$sellerProfileCheck->fetchColumn();
        $isBuyerWorkspace = (($viewer['role'] ?? '') === 'user') && !$hasRetailSellerProfile;
    } catch (Throwable $e) {
        error_log('TMDealer verify workspace role check: ' . $e->getMessage());
    }
}
$verifyLang = $_SESSION['lang'] ?? 'en';
if (!in_array($verifyLang, ['en','ru','tk'], true)) $verifyLang = 'en';
if (isset($_GET['lang']) && in_array((string)$_GET['lang'], ['en','ru','tk'], true)) {
    $_SESSION['lang'] = (string)$_GET['lang'];
    $target = '/verify' . (isset($_GET['code']) ? '?code=' . rawurlencode((string)$_GET['code']) : '');
    header('Location: ' . $target, true, 303);
    exit;
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
$isLookupForm = ($code === '');
$product = null;
$productImages = [];
$error = null;

if ($isLookupForm) {
    // Show the manual product-code lookup form.
} elseif (!preg_match('/^[A-Z0-9-]{5,100}$/', $code)) {
    $error = 'Некорректный формат кода.';
} else {
    try {
        $pdo = require '/var/www/tmdealer/config/database.php';

        $sql = "
            SELECT
                pc.code_value,
                pc.code_type,
                p.id AS product_id,
                p.product_name,
                p.model,
                p.description,
                p.country_of_origin,
                m.company_name AS manufacturer_name,
                c.category_name
            FROM product_codes pc
            INNER JOIN products p ON p.id = pc.product_id
            INNER JOIN manufacturers m ON m.id = p.manufacturer_id
            INNER JOIN categories c ON c.id = p.category_id
            WHERE pc.code_value = :code
              AND p.status = 'published'
              AND m.status = 'approved'
              AND pc.code_type = 'QR'
              AND pc.code_status IN ('printed','issued')
            LIMIT 1
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute(['code' => $code]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            $error = 'Информация о товаре не найдена или пока недоступна для публичной проверки.';
        } else {
            // Keep the existing product gallery behavior from the live verification page.
            $imageStmt = $pdo->prepare("
                SELECT image_path
                FROM product_images
                WHERE product_id = :product_id
                ORDER BY is_primary DESC, sort_order ASC, id ASC
            ");
            $imageStmt->execute(['product_id' => (int)$product['product_id']]);
            foreach ($imageStmt->fetchAll(PDO::FETCH_COLUMN) as $imagePath) {
                $imagePath = (string)$imagePath;
                if (preg_match('~^uploads/products/[a-f0-9]{40}\\.(?:jpg|png|webp)$~', $imagePath)) {
                    $productImages[] = '/' . $imagePath;
                }
            }
        }
    } catch (Throwable $exception) {
        error_log('TMDealer public verification: ' . $exception->getMessage());
        http_response_code(500);
        $error = 'Сервис проверки временно недоступен. Попробуйте позже.';
    }
}

// Record Buyer verification attempts without interrupting the product verification result.
if ($isBuyerWorkspace && $code !== '' && preg_match('/^[A-Z0-9-]{5,100}$/', $code) && http_response_code() !== 500) {
    try {
        $historyPdo = (isset($pdo) && $pdo instanceof PDO) ? $pdo : tm_db();
        $historyStmt = $historyPdo->prepare(
            "INSERT INTO scan_history (user_id, product_id, code_value, result)
             VALUES (:user_id, :product_id, :code_value, :result)"
        );
        $historyStmt->execute([
            'user_id' => (int)$viewer['id'],
            'product_id' => $product ? (int)$product['product_id'] : null,
            'code_value' => $code,
            'result' => $product ? 'found' : 'not_found'
        ]);
    } catch (Throwable $historyError) {
        error_log('TMDealer Buyer verification history: ' . $historyError->getMessage());
    }
}

if ($error !== null && http_response_code() !== 500) {
    http_response_code(404);
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Проверка товара — TMDealer</title>
<link rel="stylesheet" href="/assets/role-workspace.css">
<style>
*{box-sizing:border-box}
body:not(.workspace-body){margin:0;padding:30px 16px;background:#f3f7fb;color:#18334f;font-family:Arial,Helvetica,sans-serif}
.workspace-body .verify-workspace-content{padding:28px 34px;max-width:1100px;margin:0 auto}
.workspace-body .verify-workspace-content .header{display:none}
.workspace-body .verify-workspace-content .container{max-width:760px;margin:0 auto}
.workspace-body .verify-workspace-content .card{padding:30px}
.container{max-width:680px;margin:45px auto}
.header{text-align:center;margin-bottom:28px}
.logo{font-size:30px;font-weight:800;color:#123d68}
.logo span{color:#19a6a0}
.subtitle{font-size:13px;color:#718096;margin-top:7px}
.card{background:#fff;border:1px solid #e2eaf2;border-radius:14px;padding:30px;box-shadow:0 8px 30px rgba(20,50,80,.06)}
.status{font-size:14px;font-weight:700;color:#087f65;background:#e7f7f0;padding:12px 15px;border-radius:8px;margin-bottom:24px}
.error{color:#a52d36;background:#fff0f0}
h1{font-size:25px;margin:0 0 22px}
.item{padding:14px 0;border-bottom:1px solid #edf1f5}
.item:last-child{border-bottom:0}
.label{font-size:12px;color:#718096;margin-bottom:6px}
.value{font-size:16px;font-weight:600;overflow-wrap:anywhere}
.code{font-family:monospace;letter-spacing:.4px}
.lookup-form{display:grid;gap:12px}
.lookup-form label{font-size:13px;font-weight:700;color:#52677d}
.lookup-form input{width:100%;padding:14px;border:1px solid #cbd7e3;border-radius:8px;font-size:17px;font-family:monospace;letter-spacing:.5px;text-transform:uppercase}
.lookup-form button{width:100%;padding:14px;border:0;border-radius:8px;background:#087f83;color:#fff;font-size:16px;font-weight:700;cursor:pointer}
.lookup-help{font-size:13px;line-height:1.6;color:#718096;margin:0}
.product-gallery{margin:0 0 22px}
.product-main-image{display:block;width:100%;max-height:420px;object-fit:contain;background:#f8fafc;border:1px solid #e2eaf2;border-radius:10px}
.product-thumbnails{display:grid;grid-template-columns:repeat(auto-fill,minmax(88px,1fr));gap:10px;margin-top:10px}
.product-thumbnails a{display:block;border:1px solid #e2eaf2;border-radius:8px;overflow:hidden;background:#f8fafc}
.product-thumbnails img{display:block;width:100%;height:86px;object-fit:cover}
.footer{text-align:center;color:#8291a2;font-size:12px;margin-top:22px}
</style>
</head>
<?php if ($viewer):
    $workspaceTitle = 'Verify Product';
    $workspaceActive = 'verify';
    $workspaceUser = $viewer;
    $workspaceIsBuyer = $isBuyerWorkspace;
    $workspaceHasBusinessProfiles = !$isBuyerWorkspace;
    $workspaceHasRetailSeller = $hasRetailSellerProfile;
    require __DIR__ . '/includes/workspace-shell.php';
?>
<div class="verify-workspace-content">
<div class="container">
<?php else: ?>
<body>
<div class="container">
    <div class="header">
        <div class="logo">TM<span>Dealer</span></div>
        <div class="subtitle">Национальная платформа цифровой маркировки</div>
    </div>
<?php endif; ?>

    <main class="card">
        <?php if ($product): ?>
            <div class="status">✓ Код зарегистрирован в системе TMDealer</div>
            <h1>Информация о товаре</h1>

            <?php if ($productImages): ?>
            <section class="product-gallery" aria-label="Фотографии товара">
                <a href="<?= e($productImages[0]) ?>" target="_blank" rel="noopener">
                    <img class="product-main-image" src="<?= e($productImages[0]) ?>" alt="<?= e((string)$product['product_name']) ?>">
                </a>
                <?php if (count($productImages) > 1): ?>
                <div class="product-thumbnails">
                    <?php foreach ($productImages as $imageUrl): ?>
                    <a href="<?= e($imageUrl) ?>" target="_blank" rel="noopener">
                        <img src="<?= e($imageUrl) ?>" alt="<?= e((string)$product['product_name']) ?>">
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <div class="item">
                <div class="label">Наименование товара</div>
                <div class="value"><?= e((string)$product['product_name']) ?></div>
            </div>

            <?php if (!empty($product['model'])): ?>
            <div class="item">
                <div class="label">Модель</div>
                <div class="value"><?= e((string)$product['model']) ?></div>
            </div>
            <?php endif; ?>

            <div class="item">
                <div class="label">Производитель</div>
                <div class="value"><?= e((string)$product['manufacturer_name']) ?></div>
            </div>

            <div class="item">
                <div class="label">Категория</div>
                <div class="value"><?= e((string)$product['category_name']) ?></div>
            </div>

            <?php if (!empty($product['country_of_origin'])): ?>
            <div class="item">
                <div class="label">Страна происхождения</div>
                <div class="value"><?= e((string)$product['country_of_origin']) ?></div>
            </div>
            <?php endif; ?>

            <?php if (!empty($product['description'])): ?>
            <div class="item">
                <div class="label">Описание</div>
                <div class="value"><?= nl2br(e((string)$product['description'])) ?></div>
            </div>
            <?php endif; ?>

            <div class="item">
                <div class="label">Код маркировки</div>
                <div class="value code"><?= e((string)$product['code_value']) ?></div>
            </div>

            <?php
            $buyerPurchase = null;
            if ($isBuyerWorkspace) {
                $checkPurchase = $pdo->prepare("SELECT pp.id,pp.purchased_at FROM product_purchases pp JOIN product_codes pc ON pc.id=pp.product_code_id WHERE pc.code_value=:code AND pp.user_id=:uid LIMIT 1");
                $checkPurchase->execute(['code'=>$code,'uid'=>(int)$viewer['id']]);
                $buyerPurchase = $checkPurchase->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            ?>
            <?php if ($isBuyerWorkspace && $buyerPurchase): ?>
                <div class="status">✓ Вы подтвердили покупку этого товара.</div>
            <?php elseif ($isBuyerWorkspace): ?>
                <button type="button" id="confirm-purchase" style="width:100%;padding:14px;border:0;border-radius:8px;background:#087f83;color:#fff;font-size:16px;font-weight:700;cursor:pointer">Я купил этот товар</button>
                <div id="purchase-result" role="status" aria-live="polite"></div>
                <script>
                document.getElementById('confirm-purchase').addEventListener('click', async function () {
                    if (!confirm('Подтвердить покупку этого товара?')) return;
                    this.disabled = true;
                    const result = document.getElementById('purchase-result');
                    try {
                        const response = await fetch('/api/web-purchase', {method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':<?=json_encode(tm_csrf_token())?>},body:JSON.stringify({code:<?=json_encode($code)?>})});
                        const data = await response.json();
                        if (!response.ok || !data.success) throw new Error(data.message || 'Не удалось подтвердить покупку');
                        result.className='status'; result.textContent='Покупка подтверждена. Спасибо!'; this.remove();
                    } catch (error) { result.className='status error'; result.textContent=error.message; this.disabled=false; }
                });
                </script>
            <?php elseif (!$viewer): ?>
                <div class="status">Чтобы подтвердить покупку, <a href="/login?return=<?=rawurlencode('/verify/'.$code)?>">войдите</a> или <a href="/register?return=<?=rawurlencode('/verify/'.$code)?>">создайте аккаунт</a>.</div>
            <?php endif; ?>

            <div class="footer">
                Сведения предоставлены системой TMDealer.
                Регистрация кода сама по себе не гарантирует физическую подлинность товара.
            </div>
        <?php elseif ($isLookupForm): ?>
            <h1>Проверка подлинности товара</h1>
            <p class="lookup-help">Введите код маркировки с упаковки товара. Если у вас есть QR-код, отсканируйте его камерой телефона.</p>
            <form class="lookup-form" method="get" action="/verify">
                <label for="product-code">Код маркировки</label>
                <input id="product-code" name="code" type="text" minlength="5" maxlength="100" pattern="[A-Z0-9-]{5,100}" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Введите код товара" required autofocus>
                <button type="submit">Проверить товар</button>
            </form>
        <?php else: ?>
            <div class="status error">Проверка не пройдена</div>
            <h1>Товар не найден</h1>
            <p><?= e($error ?? 'Информация о товаре недоступна.') ?></p>
            <div class="item">
                <div class="label">Проверяемый код</div>
                <div class="value code"><?= e($code !== '' ? $code : '—') ?></div>
            </div>
        <?php endif; ?>
    </main>

    <div class="footer">© <?= date('Y') ?> TMDealer</div>
<?php if ($viewer): ?>
</div>
</div>
<?php require __DIR__ . '/includes/workspace-shell-end.php'; ?>
<?php else: ?>
</div>
</body>
<?php endif; ?>
</html>
