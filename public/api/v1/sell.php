<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../app/api_auth.php';
require_once __DIR__ . '/../../../app/qr_consumption.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    api_json_response(405, ['success'=>false,'message'=>'Method not allowed']);
}

$db = null;
try {
    $user = api_require_user();
    $input = json_decode(file_get_contents('php://input') ?: '{}', true);
    if (!is_array($input) || !is_string($input['code'] ?? null)) api_json_response(400,['success'=>false,'message'=>'Code is required']);
    $code = trim($input['code']);
    if ($code === '' || strlen($code)>255) api_json_response(400,['success'=>false,'message'=>'Invalid code']);
    $db = tm_db();
    $db->beginTransaction();

    $st=$db->prepare("SELECT bp.id,bp.profile_type,bp.status FROM api_token_profiles atp JOIN business_profiles bp ON bp.id=atp.profile_id WHERE atp.token_id=:tid AND bp.user_id=:uid FOR UPDATE");
    $st->execute(['tid'=>$user['token_id'],'uid'=>$user['id']]);
    $profile=$st->fetch(PDO::FETCH_ASSOC);
     $isRetailSeller = $profile && $profile['profile_type']==='retail_seller' && $profile['status']==='approved';
    if (!$isRetailSeller) {
        $db->rollBack(); api_json_response(403,['success'=>false,'message'=>'Only an approved Retail Seller profile can register a sale']);
    }

    $buyerConsent = false;
    $buyerName = trim((string)($input['buyer_name']??''));
    $buyerPhone = trim((string)($input['buyer_phone']??''));
    if ($isRetailSeller) {
        if (!array_key_exists('buyer_consent',$input) || !is_bool($input['buyer_consent'])) {
            $db->rollBack(); api_json_response(422,['success'=>false,'message'=>'Buyer consent must be explicitly confirmed']);
        }
        $buyerConsent = $input['buyer_consent'];
        if ($buyerConsent && $buyerName==='' && $buyerPhone==='') {
            $db->rollBack(); api_json_response(422,['success'=>false,'message'=>'Enter at least one buyer detail after consent']);
        }
        if (!$buyerConsent && ($buyerName!=='' || $buyerPhone!=='')) {
            $db->rollBack(); api_json_response(422,['success'=>false,'message'=>'Buyer details must be omitted for an anonymous sale']);
        }
    }
    if (mb_strlen($buyerName)>150 || mb_strlen($buyerPhone)>40) {
        $db->rollBack(); api_json_response(422,['success'=>false,'message'=>'Buyer details are too long']);
    }

    // Shared lock and availability check also used by customer confirmation.
    $qr = tm_lock_available_qr($db, $code);

    $st=$db->prepare("SELECT p.id FROM products p JOIN manufacturers m ON m.id=p.manufacturer_id WHERE p.id=:pid AND p.status='published' AND m.status='approved' LIMIT 1");
    $st->execute(['pid'=>$qr['product_id']]);
    if (!$st->fetchColumn()) { $db->rollBack(); api_json_response(404,['success'=>false,'message'=>'Published product not found']); }

    $st=$db->prepare("INSERT INTO product_sales(product_code_id,product_id,seller_profile_id,seller_user_id,buyer_name,buyer_phone,buyer_consent,sold_at) VALUES(:code,:product,:profile,:user,:buyer,:phone,:consent,NOW())");
    $st->execute(['code'=>$qr['id'],'product'=>$qr['product_id'],'profile'=>$isRetailSeller?$profile['id']:null,'user'=>$user['id'],'buyer'=>$buyerConsent && $buyerName!==''?$buyerName:null,'phone'=>$buyerConsent && $buyerPhone!==''?$buyerPhone:null,'consent'=>$buyerConsent?1:0]);
    tm_mark_seller_qr_used($db, $qr['id'], (int)$user['id'], (int)$profile['id']);
    $db->commit();
    api_json_response(200,['success'=>true,'already_sold'=>false,'buyer_identified'=>$buyerConsent,'message'=>'Sale registered successfully']);
} catch (Throwable $e) {
    if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
    if ($e instanceof TMDealerQrUseException) {
        api_json_response($e->httpStatus, [
            'success' => false,
            'already_sold' => $e->httpStatus === 409,
            'message' => $e->getMessage(),
        ]);
    }
    error_log('TMDealer API sell error: '.$e->getMessage());
    api_json_response(500,['success'=>false,'message'=>'Internal server error']);
}
