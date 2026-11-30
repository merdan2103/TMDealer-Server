<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../../app/api_auth.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); api_json_response(405,['success'=>false,'message'=>'Method not allowed']); }
$user=api_require_user();
$input=json_decode(file_get_contents('php://input') ?: '{}',true);
if (!is_array($input)) api_json_response(400,['success'=>false,'message'=>'Invalid JSON']);
$db=tm_db();
$action=(string)($input['action']??'switch');
if (!in_array($action,['switch','customer'],true)) {
    api_json_response(422,['success'=>false,'message'=>'Invalid profile selection action']);
}
if ($action === 'customer') {
    if (($user['role'] ?? '') !== 'user') {
        api_json_response(403,['success'=>false,'message'=>'Only customer accounts can switch to the customer profile']);
    }
    $clear=$db->prepare('DELETE FROM api_token_profiles WHERE token_id=:tid');
    $clear->execute(['tid'=>$user['token_id']]);
    api_json_response(200,['success'=>true,'active_profile'=>null,'message'=>'Customer account selected']);
}
$profileId=filter_var($input['profile_id']??null,FILTER_VALIDATE_INT);
if(!$profileId || $profileId<1) api_json_response(422,['success'=>false,'message'=>'Valid profile_id is required']);
$st=$db->prepare("SELECT id,profile_type,company_name,manufacturer_id FROM business_profiles WHERE id=:pid AND user_id=:uid AND status='approved' LIMIT 1");
$st->execute(['pid'=>$profileId,'uid'=>$user['id']]); $profile=$st->fetch(PDO::FETCH_ASSOC);
if(!$profile) api_json_response(403,['success'=>false,'message'=>'Profile is not approved or does not belong to this account']);
$st=$db->prepare("INSERT INTO api_token_profiles(token_id,profile_id) VALUES(:tid,:pid) ON DUPLICATE KEY UPDATE profile_id=VALUES(profile_id),updated_at=CURRENT_TIMESTAMP");
$st->execute(['tid'=>$user['token_id'],'pid'=>$profileId]);
api_json_response(200,['success'=>true,'active_profile'=>['id'=>(int)$profile['id'],'type'=>$profile['profile_type'],'company_name'=>$profile['company_name'],'manufacturer_id'=>$profile['manufacturer_id']===null?null:(int)$profile['manufacturer_id']]]);
