<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/api_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    api_json_response(405, ['success'=>false,'message'=>'Method not allowed']);
}

try {
    $user = api_require_user();
    if (($user['role'] ?? '') !== 'user') {
        api_json_response(403, ['success'=>false,'message'=>'Customer account required']);
    }

    $limit = max(1, min((int)($_GET['limit'] ?? 20), 100));
    $offset = max(0, (int)($_GET['offset'] ?? 0));
    $db = tm_db();

    $profileCheck = $db->prepare('SELECT profile_id FROM api_token_profiles WHERE token_id=:tid LIMIT 1');
    $profileCheck->execute(['tid'=>$user['token_id']]);
    if ($profileCheck->fetchColumn()) {
        api_json_response(403, ['success'=>false,'message'=>'Switch to your ordinary customer account to view purchase history']);
    }

    $stmt = $db->prepare(
        "SELECT pp.id, pp.purchased_at, pc.code_value,
                p.id AS product_id, p.product_name, p.model,
                m.company_name AS manufacturer_name,
                c.category_name
         FROM product_purchases pp
         INNER JOIN product_codes pc ON pc.id = pp.product_code_id
         INNER JOIN products p ON p.id = pp.product_id
         LEFT JOIN manufacturers m ON m.id = p.manufacturer_id
         LEFT JOIN categories c ON c.id = p.category_id
         WHERE pp.user_id = :uid
         ORDER BY pp.purchased_at DESC, pp.id DESC
         LIMIT :limit OFFSET :offset"
    );
    $stmt->bindValue(':uid', $user['id'], PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    api_json_response(200, [
        'success'=>true,
        'items'=>$items,
        'pagination'=>['limit'=>$limit,'offset'=>$offset,'count'=>count($items)]
    ]);
} catch (Throwable $e) {
    error_log('TMDealer API purchases error: '.$e->getMessage());
    api_json_response(500, ['success'=>false,'message'=>'Internal server error']);
}
