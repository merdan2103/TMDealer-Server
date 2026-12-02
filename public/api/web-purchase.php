<?php
declare(strict_types=1);
require_once '/var/www/tmdealer/app/auth.php'; tm_start_session();
header('Content-Type: application/json; charset=utf-8');
function jp(int $s,array $d): never { http_response_code($s); echo json_encode($d,JSON_UNESCAPED_UNICODE); exit; }
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Allow: POST');jp(405,['success'=>false,'message'=>'Method not allowed']);}
$u=tm_current_user(); if(!$u||($u['role']??'')!=='user')jp(401,['success'=>false,'message'=>'Buyer account required']);
if(!tm_csrf_validate((string)($_SERVER['HTTP_X_CSRF_TOKEN']??'')))jp(403,['success'=>false,'message'=>'Invalid CSRF token']);
$x=json_decode(file_get_contents('php://input')?:'{}',true);$code=is_array($x)?trim((string)($x['code']??'')):'';
if(!preg_match('/^[A-Z0-9-]{5,100}$/',$code))jp(422,['success'=>false,'message'=>'Invalid QR code']);
$db=tm_db();try{$buyerProfileCheck=$db->prepare("SELECT 1 FROM business_profiles WHERE user_id=:uid AND profile_type='retail_seller' AND status='approved' LIMIT 1");$buyerProfileCheck->execute(['uid'=>(int)$u['id']]);if($buyerProfileCheck->fetchColumn())jp(403,['success'=>false,'message'=>'Retail Seller accounts cannot confirm purchases']);$db->beginTransaction();
$q=$db->prepare("SELECT id,product_id,code_type,sold_at FROM product_codes WHERE code_value=:c LIMIT 1 FOR UPDATE");$q->execute(['c'=>$code]);$qr=$q->fetch(PDO::FETCH_ASSOC);
if(!$qr||strtoupper((string)$qr['code_type'])!=='QR'){$db->rollBack();jp(404,['success'=>false,'message'=>'QR code not found']);}
if($qr['sold_at']!==null){$db->rollBack();jp(409,['success'=>false,'already_used'=>true,'message'=>'QR code already used']);}
$q=$db->prepare("SELECT p.id FROM products p JOIN manufacturers m ON m.id=p.manufacturer_id WHERE p.id=:p AND p.status='published' AND m.status='approved'");$q->execute(['p'=>$qr['product_id']]);if(!$q->fetchColumn()){$db->rollBack();jp(404,['success'=>false,'message'=>'Published product not found']);}
$q=$db->prepare("INSERT INTO product_purchases(user_id,product_code_id,product_id,purchased_at) VALUES(:u,:c,:p,NOW())");$q->execute(['u'=>$u['id'],'c'=>$qr['id'],'p'=>$qr['product_id']]);
$q=$db->prepare("UPDATE product_codes SET sold_at=NOW(),sold_by=NULL,sold_by_profile_id=NULL WHERE id=:id AND sold_at IS NULL");$q->execute(['id'=>$qr['id']]);if($q->rowCount()!==1){$db->rollBack();jp(409,['success'=>false,'already_used'=>true,'message'=>'QR code already used']);}
$id=(int)$db->lastInsertId();$db->commit();jp(200,['success'=>true,'purchase_id'=>$id,'message'=>'Purchase confirmed']);}
catch(PDOException $e){if($db->inTransaction())$db->rollBack();if((string)$e->getCode()==='23000')jp(409,['success'=>false,'already_used'=>true,'message'=>'QR code already used']);error_log('web purchase: '.$e->getMessage());jp(500,['success'=>false,'message'=>'Internal server error']);}
catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('web purchase: '.$e->getMessage());jp(500,['success'=>false,'message'=>'Internal server error']);}
