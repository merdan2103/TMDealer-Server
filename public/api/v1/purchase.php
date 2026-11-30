<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../app/api_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    api_json_response(405, ['success'=>false,'message'=>'Method not allowed']);
}

$db = null;
try {
    $user = api_require_user();
    if (($user['role'] ?? '') !== 'user') {
        api_json_response(403, ['success'=>false,'message'=>'Only ordinary customer accounts can confirm their own purchase']);
    }
    $db = tm_db();
    $profileCheck = $db->prepare('SELECT profile_id FROM api_token_profiles WHERE token_id=:tid LIMIT 1');
    $profileCheck->execute(['tid'=>$user['token_id']]);
    if ($profileCheck->fetchColumn()) {
        api_json_response(403, ['success'=>false,'message'=>'Switch to your ordinary customer account before confirming a personal purchase']);
    }

    $input = json_decode(file_get_contents('php://input') ?: '{}', true);
    if (!is_array($input) || !is_string($input['code'] ?? null)) {
        api_json_response(400, ['success'=>false,'message'=>'Code is required']);
    }
    $code = trim($input['code']);
    if ($code === '' || strlen($code) > 255) {
        api_json_response(400, ['success'=>false,'message'=>'Invalid code']);
    }

    $db->beginTransaction();

    // Serialize customer confirmations and seller sales on the same QR row.
    $stmt = $db->prepare("SELECT id,product_id,code_type,sold_at FROM product_codes WHERE code_value=:code LIMIT 1 FOR UPDATE");
    $stmt->execute(['code'=>$code]);
    $qr = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$qr) { $db->rollBack(); api_json_response(404,['success'=>false,'message'=>'QR code not found']); }
    if (strtoupper((string)$qr['code_type']) !== 'QR') { $db->rollBack(); api_json_response(400,['success'=>false,'message'=>'Only QR codes can be purchased']); }
    if ($qr['sold_at'] !== null) {
        $db->rollBack();
        api_json_response(409,['success'=>false,'already_sold'=>true,'message'=>'This QR code has already been used']);
    }

    // Protect against legacy seller records created before sold_at was reliably maintained.
    $historyCheck = $db->prepare("SELECT EXISTS(SELECT 1 FROM product_sales WHERE product_code_id=:sale_code) OR EXISTS(SELECT 1 FROM product_purchases WHERE product_code_id=:purchase_code)");
    $historyCheck->execute(['sale_code'=>$qr['id'],'purchase_code'=>$qr['id']]);
    if ((int)$historyCheck->fetchColumn() === 1) {
        $db->rollBack();
        api_json_response(409,['success'=>false,'already_sold'=>true,'message'=>'This QR code has already been used']);
    }

    $stmt = $db->prepare("SELECT p.id FROM products p JOIN manufacturers m ON m.id=p.manufacturer_id WHERE p.id=:pid AND p.status='published' AND m.status='approved' LIMIT 1");
    $stmt->execute(['pid'=>$qr['product_id']]);
    if (!$stmt->fetchColumn()) { $db->rollBack(); api_json_response(404,['success'=>false,'message'=>'Published product not found']); }

    $stmt = $db->prepare("INSERT INTO product_purchases(user_id,product_code_id,product_id,purchased_at) VALUES(:uid,:code,:product,NOW())");
    $stmt->execute(['uid'=>$user['id'],'code'=>$qr['id'],'product'=>$qr['product_id']]);

    // Consume the QR without attributing the customer as a seller.
    $consume = $db->prepare("UPDATE product_codes SET sold_at=NOW() WHERE id=:id AND sold_at IS NULL");
    $consume->execute(['id'=>$qr['id']]);
    if ($consume->rowCount() !== 1) {
        $db->rollBack();
        api_json_response(409,['success'=>false,'already_sold'=>true,'message'=>'This QR code has already been used']);
    }

    $db->commit();
    api_json_response(200,['success'=>true,'message'=>'Purchase confirmed and linked to your account']);
} catch (Throwable $e) {
    if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
    // MySQL error 1062 is a duplicate-key violation (the unique QR-code
    // constraint on product_purchases). Other integrity errors remain server errors.
    $driverError = $e instanceof PDOException ? (int)($e->errorInfo[1] ?? 0) : 0;
    if ($driverError === 1062) {
        api_json_response(409,['success'=>false,'already_purchased'=>true,'message'=>'This QR code has already been used']);
    }
    error_log('TMDealer API purchase error: '.$e->getMessage());
    api_json_response(500,['success'=>false,'message'=>'Internal server error']);
}
