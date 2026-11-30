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

    $st=$db->prepare("SELECT id,product_id,code_type,sold_at,sold_by FROM product_codes WHERE code_value=:code LIMIT 1 FOR UPDATE");
    $st->execute(['code'=>$code]); $qr=$st->fetch(PDO::FETCH_ASSOC);
    if (!$qr) { $db->rollBack(); api_json_response(404,['success'=>false,'message'=>'QR code not found']); }
    if (strtoupper((string)$qr['code_type'])!=='QR') { $db->rollBack(); api_json_response(400,['success'=>false,'message'=>'Only QR codes can be sold']); }
    if ($qr['sold_at']!==null) { $db->rollBack(); api_json_response(409,['success'=>false,'already_sold'=>true,'message'=>'This QR code has already been sold']); }

    // Also reject historical purchases/sales if sold_at was not populated by an older code path.
    $historyCheck=$db->prepare("SELECT EXISTS(SELECT 1 FROM product_sales WHERE product_code_id=:sale_code) OR EXISTS(SELECT 1 FROM product_purchases WHERE product_code_id=:purchase_code)");
    $historyCheck->execute(['sale_code'=>$qr['id'],'purchase_code'=>$qr['id']]);
    if ((int)$historyCheck->fetchColumn()===1) {
        $db->rollBack(); api_json_response(409,['success'=>false,'already_sold'=>true,'message'=>'This QR code has already been used']);
    }

    $st=$db->prepare("SELECT p.id FROM products p JOIN manufacturers m ON m.id=p.manufacturer_id WHERE p.id=:pid AND p.status='published' AND m.status='approved' LIMIT 1");
    $st->execute(['pid'=>$qr['product_id']]);
    if (!$st->fetchColumn()) { $db->rollBack(); api_json_response(404,['success'=>false,'message'=>'Published product not found']); }

    $st=$db->prepare("INSERT INTO product_sales(product_code_id,product_id,seller_profile_id,seller_user_id,buyer_name,buyer_phone,buyer_consent,sold_at) VALUES(:code,:product,:profile,:user,:buyer,:phone,:consent,NOW())");
    $st->execute(['code'=>$qr['id'],'product'=>$qr['product_id'],'profile'=>$isRetailSeller?$profile['id']:null,'user'=>$user['id'],'buyer'=>$buyerConsent && $buyerName!==''?$buyerName:null,'phone'=>$buyerConsent && $buyerPhone!==''?$buyerPhone:null,'consent'=>$buyerConsent?1:0]);
    $st=$db->prepare("UPDATE product_codes SET sold_at=NOW(),sold_by=:uid,sold_by_profile_id=:pid WHERE id=:id AND sold_at IS NULL");
    $st->execute(['uid'=>$user['id'],'pid'=>$isRetailSeller?$profile['id']:null,'id'=>$qr['id']]);
    if ($st->rowCount()!==1) { $db->rollBack(); api_json_response(409,['success'=>false,'already_sold'=>true,'message'=>'This QR code has already been sold']); }
    $db->commit();
    api_json_response(200,['success'=>true,'already_sold'=>false,'buyer_identified'=>$buyerConsent,'message'=>'Sale registered successfully']);
} catch (Throwable $e) {
    if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
    error_log('TMDealer API sell error: '.$e->getMessage());
    api_json_response(500,['success'=>false,'message'=>'Internal server error']);
}
