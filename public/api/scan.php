<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['success' => false, 'message' => 'Method not allowed']);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input) || !isset($input['code']) || !is_string($input['code'])) {
    respond(400, ['success' => false, 'message' => 'Code is required']);
}

$code = trim($input['code']);
if ($code === '' || strlen($code) > 255) {
    respond(400, ['success' => false, 'message' => 'Invalid code']);
}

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
          AND (pc.code_type <> 'QR' OR pc.code_status IN ('printed', 'issued'))
          AND p.status = 'published'
          AND m.status = 'approved'
        LIMIT 1
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['code' => $code]);
    $product = $stmt->fetch();

    if (!$product) {
        respond(404, ['success' => false, 'found' => false, 'message' => 'Product not found']);
    }

    respond(200, ['success' => true, 'found' => true, 'product' => $product]);
} catch (Throwable $e) {
    error_log('TURKMEN BELGI scan API error: ' . $e->getMessage());
    respond(500, ['success' => false, 'message' => 'Internal server error']);
}
