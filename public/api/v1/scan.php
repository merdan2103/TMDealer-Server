<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/api_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    api_json_response(405, [
        'success' => false,
        'message' => 'Method not allowed'
    ]);
}

try {
    $user = api_require_user();

    $input = json_decode(file_get_contents('php://input'), true);

    if (!is_array($input) || !isset($input['code']) || !is_string($input['code'])) {
        api_json_response(400, [
            'success' => false,
            'message' => 'Code is required'
        ]);
    }

    $code = trim($input['code']);

    if ($code === '' || strlen($code) > 255) {
        api_json_response(400, [
            'success' => false,
            'message' => 'Invalid code'
        ]);
    }

    $db = tm_db();

    $sql = "
        SELECT
            pc.code_value,
            pc.code_type,
            pc.sold_at,
            pc.sold_by,
            seller.full_name AS sold_by_name,
            pp.id AS purchase_id,
            pp.purchased_at,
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
        LEFT JOIN users seller ON seller.id = pc.sold_by
        LEFT JOIN product_purchases pp ON pp.product_code_id = pc.id AND pp.user_id = :buyer_id
        WHERE pc.code_value = :code
          AND p.status = 'published'
          AND m.status = 'approved'
        LIMIT 1
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute(['code' => $code, 'buyer_id' => (int)$user['id']]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);

    $found = (bool)$product;
    $productId = $found ? (int)$product['product_id'] : null;

    if ($found) {
        $imageStmt = $db->prepare("
            SELECT image_path
            FROM product_images
            WHERE product_id = :product_id
            ORDER BY is_primary DESC, sort_order ASC, id ASC
        ");
        $imageStmt->execute(['product_id' => $productId]);
        $product['image_urls'] = [];
        foreach ($imageStmt->fetchAll(PDO::FETCH_COLUMN) as $imagePath) {
            $imagePath = (string)$imagePath;
            if (preg_match('~^uploads/products/[a-f0-9]{40}\\.(?:jpg|png|webp)$~', $imagePath)) {
                $product['image_urls'][] = 'https://tmdealer.nstruebel.com/' . $imagePath;
            }
        }
        $product['primary_image_url'] = $product['image_urls'][0] ?? null;
    }

    $stmt = $db->prepare(
        "INSERT INTO scan_history
            (user_id, product_id, code_value, result)
         VALUES
            (:user_id, :product_id, :code_value, :result)"
    );

    $stmt->execute([
        'user_id' => $user['id'],
        'product_id' => $productId,
        'code_value' => $code,
        'result' => $found ? 'found' : 'not_found'
    ]);

    if (!$found) {
        api_json_response(404, [
            'success' => false,
            'found' => false,
            'message' => 'Product not found'
        ]);
    }

    // Приводим числовые поля к ожидаемым типам JSON.
    $product['product_id'] = (int)$product['product_id'];
    $product['sold_by'] = $product['sold_by'] !== null
        ? (int)$product['sold_by']
        : null;
    $product['is_sold'] = $product['sold_at'] !== null;
    $product['is_purchased'] = $product['purchase_id'] !== null;
    $product['purchase_id'] = $product['purchase_id'] !== null ? (int)$product['purchase_id'] : null;

    api_json_response(200, [
        'success' => true,
        'found' => true,
        'product' => $product
    ]);

} catch (Throwable $e) {
    error_log('TMDealer API scan error: ' . $e->getMessage());

    api_json_response(500, [
        'success' => false,
        'message' => 'Internal server error'
    ]);
}
