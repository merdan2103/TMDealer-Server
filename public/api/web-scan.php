<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once '/var/www/tmdealer/app/auth.php';

function web_scan_respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    web_scan_respond(405, [
        'success' => false,
        'message' => 'Method not allowed'
    ]);
}

$user = tm_current_user();

if ($user === null || $user['role'] !== 'user') {
    web_scan_respond(401, [
        'success' => false,
        'message' => 'Authentication required'
    ]);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    web_scan_respond(400, [
        'success' => false,
        'message' => 'Invalid request'
    ]);
}

$csrfToken = $input['csrf_token'] ?? null;

if (!tm_csrf_validate(is_string($csrfToken) ? $csrfToken : null)) {
    web_scan_respond(403, [
        'success' => false,
        'message' => 'Invalid security token'
    ]);
}

if (!isset($input['code']) || !is_string($input['code'])) {
    web_scan_respond(400, [
        'success' => false,
        'message' => 'Code is required'
    ]);
}

$code = trim($input['code']);

if ($code === '' || strlen($code) > 255) {
    web_scan_respond(400, [
        'success' => false,
        'message' => 'Invalid code'
    ]);
}

try {
    $pdo = tm_db();
    $action = (string)($input['action'] ?? 'verify');

    if ($action === 'purchase') {
        if (($user['role'] ?? '') !== 'user' || !empty($_SESSION['active_business_profile_id'])) {
            web_scan_respond(403, ['success'=>false,'message'=>'Only a customer account without an active business profile can confirm its own purchase']);
        }
        $pdo->beginTransaction();
        // Serialize customer confirmations and seller sales on the same QR row.
        $lock = $pdo->prepare("SELECT id,product_id,code_type,sold_at FROM product_codes WHERE code_value=:code LIMIT 1 FOR UPDATE");
        $lock->execute(['code'=>$code]);
        $qr = $lock->fetch(PDO::FETCH_ASSOC);
        if (!$qr) { $pdo->rollBack(); web_scan_respond(404,['success'=>false,'message'=>'QR code not found']); }
        if (strtoupper((string)$qr['code_type']) !== 'QR') { $pdo->rollBack(); web_scan_respond(400,['success'=>false,'message'=>'Only QR codes can be purchased']); }
        if ($qr['sold_at'] !== null) {
            $pdo->rollBack();
            web_scan_respond(409,['success'=>false,'already_sold'=>true,'message'=>'This QR code has already been used']);
        }
        // Protect against legacy seller records created before sold_at was reliably maintained.
        $historyCheck = $pdo->prepare("SELECT EXISTS(SELECT 1 FROM product_sales WHERE product_code_id=:sale_code) OR EXISTS(SELECT 1 FROM product_purchases WHERE product_code_id=:purchase_code)");
        $historyCheck->execute(['sale_code'=>$qr['id'],'purchase_code'=>$qr['id']]);
        if ((int)$historyCheck->fetchColumn() === 1) {
            $pdo->rollBack();
            web_scan_respond(409,['success'=>false,'already_sold'=>true,'message'=>'This QR code has already been used']);
        }
        $valid = $pdo->prepare("SELECT p.id FROM products p JOIN manufacturers m ON m.id=p.manufacturer_id WHERE p.id=:pid AND p.status='published' AND m.status='approved' LIMIT 1");
        $valid->execute(['pid'=>$qr['product_id']]);
        if (!$valid->fetchColumn()) { $pdo->rollBack(); web_scan_respond(404,['success'=>false,'message'=>'Published product not found']); }
        $save = $pdo->prepare("INSERT INTO product_purchases(user_id,product_code_id,product_id,purchased_at) VALUES(:uid,:code,:product,NOW())");
        $save->execute(['uid'=>(int)$user['id'],'code'=>$qr['id'],'product'=>$qr['product_id']]);

        // Consume the QR, but do not set seller attribution for a customer confirmation.
        $consume = $pdo->prepare("UPDATE product_codes SET sold_at=NOW() WHERE id=:id AND sold_at IS NULL");
        $consume->execute(['id'=>$qr['id']]);
        if ($consume->rowCount() !== 1) {
            $pdo->rollBack();
            web_scan_respond(409,['success'=>false,'already_sold'=>true,'message'=>'This QR code has already been used']);
        }

        $pdo->commit();
        web_scan_respond(200,['success'=>true,'message'=>'Purchase confirmed and linked to your account']);
    }

    if ($action !== 'verify') {
        web_scan_respond(422,['success'=>false,'message'=>'Unsupported action']);
    }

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
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['code' => $code]);
    $product = $stmt->fetch();

    if (!$product) {
        $history = $pdo->prepare("
            INSERT INTO scan_history
                (user_id, product_id, code_value, result)
            VALUES
                (:user_id, NULL, :code_value, 'not_found')
        ");

        $history->execute([
            'user_id' => (int) $user['id'],
            'code_value' => $code
        ]);

        web_scan_respond(404, [
            'success' => false,
            'found' => false,
            'message' => 'Product not found'
        ]);
    }

    $history = $pdo->prepare("
        INSERT INTO scan_history
            (user_id, product_id, code_value, result)
        VALUES
            (:user_id, :product_id, :code_value, 'found')
    ");

    $history->execute([
        'user_id' => (int) $user['id'],
        'product_id' => (int) $product['product_id'],
        'code_value' => $code
    ]);

    web_scan_respond(200, [
        'success' => true,
        'found' => true,
        'product' => $product
    ]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // A duplicate product_purchases.product_code_id means this QR was already consumed.
    $driverError = $e instanceof PDOException ? (int)($e->errorInfo[1] ?? 0) : 0;
    if ($driverError === 1062) {
        web_scan_respond(409, [
            'success' => false,
            'already_purchased' => true,
            'message' => 'This QR code has already been used'
        ]);
    }

    error_log('TMDealer web scan API error: ' . $e->getMessage());

    web_scan_respond(500, [
        'success' => false,
        'message' => 'Internal server error'
    ]);
}
