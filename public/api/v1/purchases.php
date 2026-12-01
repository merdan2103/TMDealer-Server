<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/api_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    api_json_response(405, ['success' => false, 'message' => 'Method not allowed']);
}

try {
    $user = api_require_user();
    if (($user['role'] ?? '') !== 'user') {
        api_json_response(403, ['success' => false, 'message' => 'Buyer accounts only']);
    }

    $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 20;
    $offset = isset($_GET['offset']) ? (int) $_GET['offset'] : 0;
    $limit = max(1, min($limit, 100));
    $offset = max(0, $offset);

    $db = tm_db();
    $stmt = $db->prepare(
        "SELECT
            pp.id,
            pc.code_value,
            pp.purchased_at,
            p.product_name,
            p.model,
            p.description,
            p.country_of_origin,
            m.company_name AS manufacturer_name,
            c.category_name
         FROM product_purchases pp
         INNER JOIN product_codes pc ON pc.id = pp.product_code_id
         INNER JOIN products p ON p.id = pp.product_id
         INNER JOIN manufacturers m ON m.id = p.manufacturer_id
         INNER JOIN categories c ON c.id = p.category_id
         WHERE pp.user_id = :user_id
         ORDER BY pp.purchased_at DESC, pp.id DESC
         LIMIT :limit OFFSET :offset"
    );
    $stmt->bindValue(':user_id', (int) $user['id'], PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    api_json_response(200, [
        'success' => true,
        'items' => $stmt->fetchAll(PDO::FETCH_ASSOC),
        'pagination' => [
            'limit' => $limit,
            'offset' => $offset
        ]
    ]);
} catch (Throwable $e) {
    error_log('TMDealer API purchases history error: ' . $e->getMessage());
    api_json_response(500, ['success' => false, 'message' => 'Internal server error']);
}
