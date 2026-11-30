<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once '/var/www/tmdealer/app/auth.php';
function web_sell_reply(int $status,array $data): never { http_response_code($status); echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); web_sell_reply(405,['success'=>false,'message'=>'Method not allowed']); }
$user=tm_current_user();
if (!$user || ($user['role']??'')!=='user') web_sell_reply(401,['success'=>false,'message'=>'Authentication required']);
$input=json_decode(file_get_contents('php://input')?:'{}',true);
if(!is_array($input)) web_sell_reply(400,['success'=>false,'message'=>'Invalid request']);
if(!tm_csrf_validate(is_string($input['csrf_token']??null)?$input['csrf_token']:null)) web_sell_reply(403,['success'=>false,'message'=>'Invalid security token']);
$code=trim((string)($input['code']??''));
if($code===''||strlen($code)>255) web_sell_reply(400,['success'=>false,'message'=>'Invalid QR code']);
$consent=$input['buyer_consent']??null;
if(!is_bool($consent)) web_sell_reply(422,['success'=>false,'message'=>'Buyer consent must be explicitly selected']);
$name=trim((string)($input['buyer_name']??''));$phone=trim((string)($input['buyer_phone']??''));
if($consent&&$name===''&&$phone==='') web_sell_reply(422,['success'=>false,'message'=>'Enter at least one buyer detail after consent']);
if(!$consent&&($name!==''||$phone!=='')) web_sell_reply(422,['success'=>false,'message'=>'Buyer details are not allowed without consent']);
if(mb_strlen($name)>150||mb_strlen($phone)>40) web_sell_reply(422,['success'=>false,'message'=>'Buyer details are too long']);
try{
 $pdo=tm_db();$profileId=(int)($_SESSION['active_business_profile_id']??0);
 $profile=$pdo->prepare("SELECT id FROM business_profiles WHERE id=:pid AND user_id=:uid AND profile_type='retail_seller' AND status='approved' LIMIT 1");
 $profile->execute(['pid'=>$profileId,'uid'=>(int)$user['id']]);$profileId=(int)$profile->fetchColumn();
 if($profileId<1) web_sell_reply(403,['success'=>false,'message'=>'Select an approved Retail Seller profile']);
 $pdo->beginTransaction();
 $lock=$pdo->prepare("SELECT id,product_id,code_type,sold_at FROM product_codes WHERE code_value=:code LIMIT 1 FOR UPDATE");
 $lock->execute(['code'=>$code]);$qr=$lock->fetch(PDO::FETCH_ASSOC);
 if(!$qr){$pdo->rollBack();web_sell_reply(404,['success'=>false,'message'=>'QR code not found']);}
 if(strtoupper((string)$qr['code_type'])!=='QR'){$pdo->rollBack();web_sell_reply(400,['success'=>false,'message'=>'Only QR codes can be sold']);}
 if($qr['sold_at']!==null){$pdo->rollBack();web_sell_reply(409,['success'=>false,'already_sold'=>true,'message'=>'This QR code has already been sold']);}
 $valid=$pdo->prepare("SELECT p.id FROM products p JOIN manufacturers m ON m.id=p.manufacturer_id WHERE p.id=:pid AND p.status='published' AND m.status='approved' LIMIT 1");
 $valid->execute(['pid'=>$qr['product_id']]);if(!$valid->fetchColumn()){$pdo->rollBack();web_sell_reply(404,['success'=>false,'message'=>'Published product not found']);}
 $save=$pdo->prepare("INSERT INTO product_sales(product_code_id,product_id,seller_profile_id,seller_user_id,buyer_name,buyer_phone,buyer_consent,sold_at) VALUES(:code,:product,:profile,:user,:buyer,:phone,:consent,NOW())");
 $save->execute(['code'=>$qr['id'],'product'=>$qr['product_id'],'profile'=>$profileId,'user'=>$user['id'],'buyer'=>$consent&&$name!==''?$name:null,'phone'=>$consent&&$phone!==''?$phone:null,'consent'=>$consent?1:0]);
 $mark=$pdo->prepare("UPDATE product_codes SET sold_at=NOW(),sold_by=:uid,sold_by_profile_id=:pid WHERE id=:id AND sold_at IS NULL");
 $mark->execute(['uid'=>$user['id'],'pid'=>$profileId,'id'=>$qr['id']]);
 if($mark->rowCount()!==1){$pdo->rollBack();web_sell_reply(409,['success'=>false,'already_sold'=>true,'message'=>'This QR code has already been sold']);}
 $pdo->commit();web_sell_reply(200,['success'=>true,'buyer_identified'=>$consent,'message'=>'Sale registered successfully']);
}catch(Throwable $e){if(isset($pdo)&&$pdo instanceof PDO&&$pdo->inTransaction())$pdo->rollBack();error_log('TMDealer web sale error: '.$e->getMessage());web_sell_reply(500,['success'=>false,'message'=>'Internal server error']);}
