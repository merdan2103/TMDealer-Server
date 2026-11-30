<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once '/var/www/tmdealer/app/auth.php';
require_once '/var/www/tmdealer/app/qr_consumption.php';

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
        // Shared lock and availability check also used by Retail Seller registration.
        $qr = tm_lock_available_qr($pdo, $code);
        $valid = $pdo->prepare("SELECT p.id FROM products p JOIN manufacturers m ON m.id=p.manufacturer_id WHERE p.id=:pid AND p.status='published' AND m.status='approved' LIMIT 1");
        $valid->execute(['pid'=>$qr['product_id']]);
        if (!$valid->fetchColumn()) { $pdo->rollBack(); web_scan_respond(404,['success'=>false,'message'=>'Published product not found']); }
        $save = $pdo->prepare("INSERT INTO product_purchases(user_id,product_code_id,product_id,purchased_at) VALUES(:uid,:code,:product,NOW())");
        $save->execute(['uid'=>(int)$user['id'],'code'=>$qr['id'],'product'=>$qr['product_id']]);

        // Consume the QR, but do not set seller attribution for a customer confirmation.
        tm_mark_customer_qr_used($pdo, $qr['id']);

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

    if ($e instanceof TMDealerQrUseException) {
        web_scan_respond($e->httpStatus, [
            'success' => false,
            'already_sold' => $e->httpStatus === 409,
            'message' => $e->getMessage(),
        ]);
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
