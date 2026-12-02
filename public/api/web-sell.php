<?php
declare(strict_types=1);
require_once '/var/www/tmdealer/app/auth.php';tm_start_session();
header('Content-Type: application/json; charset=utf-8');
function js(int $s,array $d): never {http_response_code($s);echo json_encode($d,JSON_UNESCAPED_UNICODE);exit;}
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Allow: POST');js(405,['success'=>false,'message'=>'Method not allowed']);}
$u=tm_current_user();if(!$u||($u['role']??'')!=='user')js(401,['success'=>false,'message'=>'Account required']);
if(!tm_csrf_validate((string)($_SERVER['HTTP_X_CSRF_TOKEN']??'')))js(403,['success'=>false,'message'=>'Invalid CSRF token']);
$x=json_decode(file_get_contents('php://input')?:'{}',true);$code=is_array($x)?trim((string)($x['code']??'')):'';
if(!preg_match('/^[A-Z0-9-]{5,100}$/',$code))js(422,['success'=>false,'message'=>'Invalid QR code']);
$consent=($x['buyer_consent']??false)===true;$name=trim((string)($x['buyer_name']??''));$phone=trim((string)($x['buyer_phone']??''));
if($consent&&$name===''&&$phone==='')js(422,['success'=>false,'message'=>'Buyer name or phone is required']);
if(!$consent&&($name!==''||$phone!==''))js(422,['success'=>false,'message'=>'Buyer details require consent']);
if(mb_strlen($name)>150||mb_strlen($phone)>40)js(422,['success'=>false,'message'=>'Buyer details too long']);
$pid=(int)($_SESSION['active_retail_seller_profile_id']??0);$db=tm_db();
try{$db->beginTransaction();
$q=$db->prepare("SELECT id FROM business_profiles WHERE id=:p AND user_id=:u AND profile_type='retail_seller' AND status='approved' FOR UPDATE");$q->execute(['p'=>$pid,'u'=>$u['id']]);$profile=$q->fetchColumn();if(!$profile){$db->rollBack();js(403,['success'=>false,'message'=>'Select an approved Retail Seller profile']);}
$q=$db->prepare("SELECT id,product_id,code_type,sold_at FROM product_codes WHERE code_value=:c LIMIT 1 FOR UPDATE");$q->execute(['c'=>$code]);$qr=$q->fetch(PDO::FETCH_ASSOC);
if(!$qr||strtoupper((string)$qr['code_type'])!=='QR'){$db->rollBack();js(404,['success'=>false,'message'=>'QR code not found']);}
if($qr['sold_at']!==null){$db->rollBack();js(409,['success'=>false,'already_used'=>true,'message'=>'QR code already used']);}
$q=$db->prepare("SELECT id FROM product_purchases WHERE product_code_id=:c LIMIT 1");$q->execute(['c'=>$qr['id']]);if($q->fetchColumn()){$db->rollBack();js(409,['success'=>false,'already_purchased'=>true,'message'=>'QR code already purchased']);}
$q=$db->prepare("SELECT p.id FROM products p JOIN manufacturers m ON m.id=p.manufacturer_id WHERE p.id=:p AND p.status='published' AND m.status='approved'");$q->execute(['p'=>$qr['product_id']]);if(!$q->fetchColumn()){$db->rollBack();js(404,['success'=>false,'message'=>'Published product not found']);}
$q=$db->prepare("INSERT INTO product_sales(product_code_id,product_id,seller_profile_id,seller_user_id,buyer_consent,buyer_name,buyer_phone,sold_at) VALUES(:c,:p,:sp,:u,:consent,:n,:ph,NOW())");$q->execute(['c'=>$qr['id'],'p'=>$qr['product_id'],'sp'=>$profile,'u'=>$u['id'],'consent'=>$consent?1:0,'n'=>$consent&&$name!==''?$name:null,'ph'=>$consent&&$phone!==''?$phone:null]);
$q=$db->prepare("UPDATE product_codes SET sold_at=NOW(),sold_by=:u,sold_by_profile_id=:p WHERE id=:id AND sold_at IS NULL");$q->execute(['u'=>$u['id'],'p'=>$profile,'id'=>$qr['id']]);if($q->rowCount()!==1){$db->rollBack();js(409,['success'=>false,'already_used'=>true,'message'=>'QR code already used']);}
$db->commit();js(200,['success'=>true,'message'=>'Sale registered']);}
catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('web sell: '.$e->getMessage());js(500,['success'=>false,'message'=>'Internal server error']);}
