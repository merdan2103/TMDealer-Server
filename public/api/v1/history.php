<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/api_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    api_json_response(405, [
        'success' => false,
        'message' => 'Method not allowed'
    ]);
}

try {
    $user = api_require_user();

    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
    $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;

    $limit = max(1, min($limit, 100));
    $offset = max(0, $offset);

    $db = tm_db();

    $stmt = $db->prepare(
        "SELECT
            sh.id,
            sh.code_value,
            sh.result,
            sh.scanned_at,
            pp.purchased_at,
            (pp.id IS NOT NULL) AS is_purchased,
            p.product_name,
            p.model,
            m.company_name AS manufacturer_name,
            c.category_name
         FROM scan_history sh
         LEFT JOIN products p ON p.id = sh.product_id
         LEFT JOIN manufacturers m ON m.id = p.manufacturer_id
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN product_codes pc ON pc.code_value = sh.code_value
         LEFT JOIN product_purchases pp ON pp.product_code_id = pc.id AND pp.buyer_user_id = sh.user_id
         WHERE sh.user_id = :user_id
         ORDER BY sh.scanned_at DESC, sh.id DESC
         LIMIT :limit OFFSET :offset"
    );

    $stmt->bindValue(':user_id', $user['id'], PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    api_json_response(200, [
        'success' => true,
        'items' => $items,
        'pagination' => [
            'limit' => $limit,
            'offset' => $offset,
            'count' => count($items)
        ]
    ]);

} catch (Throwable $e) {
    error_log('TMDealer API history error: ' . $e->getMessage());

    api_json_response(500, [
        'success' => false,
        'message' => 'Internal server error'
    ]);
}
