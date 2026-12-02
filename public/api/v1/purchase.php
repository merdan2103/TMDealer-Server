<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/api_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    api_json_response(405, ['success' => false, 'message' => 'Method not allowed']);
}

$db = null;
try {
    $user = api_require_user();
    if (($user['role'] ?? '') !== 'user') {
        api_json_response(403, ['success' => false, 'message' => 'Buyer accounts only']);
    }
    $input = json_decode(file_get_contents('php://input') ?: '{}', true);

    if (!is_array($input) || !is_string($input['code'] ?? null)) {
        api_json_response(400, ['success' => false, 'message' => 'Code is required']);
    }

    $code = trim($input['code']);
    if ($code === '' || strlen($code) > 255) {
        api_json_response(400, ['success' => false, 'message' => 'Invalid code']);
    }

    $db = tm_db();
    $buyerProfileCheck = $db->prepare("SELECT 1 FROM business_profiles WHERE user_id=:uid AND profile_type='retail_seller' AND status='approved' LIMIT 1");
    $buyerProfileCheck->execute(['uid' => (int)$user['id']]);
    if ($buyerProfileCheck->fetchColumn()) {
        api_json_response(403, ['success' => false, 'message' => 'Retail Seller accounts cannot confirm purchases']);
    }
    $db->beginTransaction();

    // Lock the QR row shared with sell.php to serialize both operations.
    $stmt = $db->prepare(
        "SELECT pc.id, pc.product_id, pc.code_type, pc.sold_at
         FROM product_codes pc
         WHERE pc.code_value = :code
         LIMIT 1 FOR UPDATE"
    );
    $stmt->execute(['code' => $code]);
    $qr = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$qr) {
        $db->rollBack();
        api_json_response(404, ['success' => false, 'message' => 'QR code not found']);
    }
    if (strtoupper((string)$qr['code_type']) !== 'QR') {
        $db->rollBack();
        api_json_response(400, ['success' => false, 'message' => 'Only QR codes can be confirmed as purchased']);
    }

    $stmt = $db->prepare(
        "SELECT p.id, p.product_name, p.status, m.status AS manufacturer_status
         FROM products p
         JOIN manufacturers m ON m.id = p.manufacturer_id
         WHERE p.id = :product_id LIMIT 1"
    );
    $stmt->execute(['product_id' => $qr['product_id']]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$product || $product['status'] !== 'published' || $product['manufacturer_status'] !== 'approved') {
        $db->rollBack();
        api_json_response(404, ['success' => false, 'message' => 'Published product not found']);
    }

    if ($qr['sold_at'] !== null) {
        $db->rollBack();
        api_json_response(409, [
            'success' => false,
            'already_sold' => true,
            'message' => 'This product has already been sold by a Retail Seller'
        ]);
    }

    $stmt = $db->prepare(
        "INSERT INTO product_purchases
            (product_code_id, product_id, user_id, purchased_at)
         VALUES (:code_id, :product_id, :buyer_id, NOW())"
    );
    $stmt->execute([
        'code_id' => $qr['id'],
        'product_id' => $qr['product_id'],
        'buyer_id' => $user['id']
    ]);

    $mark = $db->prepare("UPDATE product_codes SET sold_at=NOW(), sold_by=NULL, sold_by_profile_id=NULL WHERE id=:id AND sold_at IS NULL");
    $mark->execute(['id'=>$qr['id']]);
    if ($mark->rowCount() !== 1) { $db->rollBack(); api_json_response(409,['success'=>false,'already_sold'=>true,'message'=>'This QR code has already been used']); }
    $purchaseId = (int)$db->lastInsertId();
    $db->commit();

    api_json_response(200, [
        'success' => true,
        'already_purchased' => false,
        'purchase_id' => $purchaseId,
        'purchased_at' => date('Y-m-d H:i:s'),
        'message' => 'Purchase confirmed successfully'
    ]);
} catch (PDOException $e) {
    if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
    if ((string)$e->getCode() === '23000') {
        api_json_response(409, [
            'success' => false,
            'already_purchased' => true,
            'message' => 'This QR code has already been confirmed as purchased'
        ]);
    }
    error_log('TMDealer API purchase confirmation error: ' . $e->getMessage());
    api_json_response(500, ['success' => false, 'message' => 'Internal server error']);
} catch (Throwable $e) {
    if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
    error_log('TMDealer API purchase confirmation error: ' . $e->getMessage());
    api_json_response(500, ['success' => false, 'message' => 'Internal server error']);
}
