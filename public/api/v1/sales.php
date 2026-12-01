<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/api_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    api_json_response(405, ['success' => false, 'message' => 'Method not allowed']);
}

try {
    $user = api_require_user();

    $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 20;
    $offset = isset($_GET['offset']) ? (int) $_GET['offset'] : 0;
    $limit = max(1, min($limit, 100));
    $offset = max(0, $offset);

    $db = tm_db();

    // A sales history is available only to the approved Retail Seller profile
    // selected for the current API token. Never expose another seller's records.
    $profileStmt = $db->prepare(
        "SELECT bp.id
         FROM api_token_profiles atp
         INNER JOIN business_profiles bp ON bp.id = atp.profile_id
         WHERE atp.token_id = :token_id
           AND bp.user_id = :user_id
           AND bp.profile_type = 'retail_seller'
           AND bp.status = 'approved'
         LIMIT 1"
    );
    $profileStmt->execute([
        'token_id' => $user['token_id'],
        'user_id' => $user['id']
    ]);
    $profileId = $profileStmt->fetchColumn();

    if (!$profileId) {
        api_json_response(403, [
            'success' => false,
            'message' => 'An approved Retail Seller profile must be selected to view sales history'
        ]);
    }

    $stmt = $db->prepare(
        "SELECT
            ps.id,
            pc.code_value,
            ps.sold_at,
            ps.buyer_name,
            ps.buyer_phone,
            p.product_name,
            p.model,
            m.company_name AS manufacturer_name,
            c.category_name
         FROM product_sales ps
         INNER JOIN product_codes pc ON pc.id = ps.product_code_id
         LEFT JOIN products p ON p.id = ps.product_id
         LEFT JOIN manufacturers m ON m.id = p.manufacturer_id
         LEFT JOIN categories c ON c.id = p.category_id
         WHERE ps.seller_user_id = :user_id
           AND ps.seller_profile_id = :profile_id
         ORDER BY ps.sold_at DESC, ps.id DESC
         LIMIT :limit OFFSET :offset"
    );
    $stmt->bindValue(':user_id', $user['id'], PDO::PARAM_INT);
    $stmt->bindValue(':profile_id', (int) $profileId, PDO::PARAM_INT);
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
    error_log('TMDealer API sales history error: ' . $e->getMessage());
    api_json_response(500, [
        'success' => false,
        'message' => 'Internal server error'
    ]);
}
