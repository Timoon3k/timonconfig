<?php
/** Offline Discord audit simulation: only real Staff/Owner role removals qualify for automated moderation. */
declare(strict_types=1);
define('ABSPATH',__DIR__.'/');
define('TIMONCONFIGS_WOO_DISCORD_BOT_TOKEN','FAKE_NONPRODUCTION_TOKEN');
$GLOBALS['actor_role'] = 'staff';
$GLOBALS['audit_role_removed'] = true;
$GLOBALS['audit_http'] = 200;
$GLOBALS['actor_http'] = 200;
$GLOBALS['audit_entries'] = null;
$GLOBALS['audit_body'] = null;
$GLOBALS['checks'] = 0;
const GUILD_ID='111111111111111111';
const MEMBER_ID='222222222222222222';
const ROLE_ID='333333333333333333';
const STAFF_ID='444444444444444444';
const STAFF_ROLE='555555555555555555';
function get_option($key,$def=null) {
 if($key==='timonconfigs_discord')return ['guild_id'=>GUILD_ID,'staff_role'=>STAFF_ROLE,'owner_role'=>'666666666666666666'];
 return $def;
}
function wp_remote_request($url,$args=[]) {
 if(str_contains($url,'/audit-logs')){
  if(200!==$GLOBALS['audit_http'])return ['status'=>$GLOBALS['audit_http'],'body'=>'{}'];
  if(null!==$GLOBALS['audit_body'])return ['status'=>200,'body'=>$GLOBALS['audit_body']];
  $eventId=(string)((time()-1420070400)*1000*4194304);
  $data=['audit_log_entries'=>[[
   'id'=>$eventId,'target_id'=>MEMBER_ID,'user_id'=>STAFF_ID,'changes'=>[['key'=>'$remove','new_value'=>($GLOBALS['audit_role_removed']?[['id'=>ROLE_ID]]:[['id'=>'777777777777777777']])]]
  ]]];
  if(is_array($GLOBALS['audit_entries']))$data=['audit_log_entries'=>$GLOBALS['audit_entries']];
 }else{
  if(200!==$GLOBALS['actor_http'])return ['status'=>$GLOBALS['actor_http'],'body'=>'{}'];
  $data=['roles'=>($GLOBALS['actor_role']==='staff'?[STAFF_ROLE]:[]),'user'=>['id'=>STAFF_ID,'bot'=>($GLOBALS['actor_role']==='bot')]];
 }
 return ['status'=>200,'body'=>json_encode($data)];
}
function is_wp_error($o){return $o instanceof WP_Error;}
class WP_Error {
 public function __construct(private string $code, private string $message=''){}
 public function get_error_code():string{return $this->code;}
}
function wp_remote_retrieve_response_code($r){return $r['status'];}
function wp_remote_retrieve_body($r){return $r['body'];}
function absint($v):int{return abs((int)$v);}
require __DIR__.'/../wp-content/plugins/timonconfigs-core/includes/class-tc-woocommerce.php';
function verify(bool $v,string $n):void{++$GLOBALS['checks'];if(!$v){fwrite(STDERR,"FAIL: ".$n."\n");exit(1);}echo "PASS ".$n."\n";}
$m=new ReflectionMethod(TC_Woo_Bridge::class,'staff_removed_role');
verify($m->invoke(null,GUILD_ID,MEMBER_ID,ROLE_ID)===true,'Verified Staff removal detected');
$GLOBALS['actor_role']='visitor';
verify($m->invoke(null,GUILD_ID,MEMBER_ID,ROLE_ID)===false,'Non-Staff removal never triggers cancellation');
$GLOBALS['actor_role']='bot';
verify($m->invoke(null,GUILD_ID,MEMBER_ID,ROLE_ID)===false,'Bot removal never triggers cancellation');
$GLOBALS['actor_role']='staff';$GLOBALS['audit_role_removed']=false;
verify($m->invoke(null,GUILD_ID,MEMBER_ID,ROLE_ID)===false,'Audit record must identify correct removed VIP role');
foreach([403,429,500]as$code){
 $GLOBALS['audit_http']=$code;$result=$m->invoke(null,GUILD_ID,MEMBER_ID,ROLE_ID);
 verify(is_wp_error($result)&&$result->get_error_code()==='discord_http_'.$code,'Unavailable audit remains distinct from a verified lack of moderation: '.$code);
}
$GLOBALS['audit_http']=200;$GLOBALS['audit_role_removed']=true;$GLOBALS['actor_http']=403;
verify(is_wp_error($m->invoke(null,GUILD_ID,MEMBER_ID,ROLE_ID)),'Unverified actor is not a negative moderation result');
$GLOBALS['actor_http']=200;
foreach(['{}','{"audit_log_entries":"invalid"}','not json']as$body){
 $GLOBALS['audit_body']=$body;
 verify(is_wp_error($m->invoke(null,GUILD_ID,MEMBER_ID,ROLE_ID)),'Malformed audit response never proves no moderation');
}
$GLOBALS['audit_body']=null;$GLOBALS['audit_entries']=[];
verify(false===$m->invoke(null,GUILD_ID,MEMBER_ID,ROLE_ID,0,time()-60),'Complete empty audit permits a negative moderation result for restoration');
$GLOBALS['audit_entries']=[['id'=>'invalid']];
verify(is_wp_error($m->invoke(null,GUILD_ID,MEMBER_ID,ROLE_ID,0,time()-60)),'Malformed audit entry blocks restoration coverage');
$join=new ReflectionMethod(TC_Woo_Bridge::class,'rejoined_at');
$last=time()-120;$joined=gmdate('Y-m-d\TH:i:s\Z',time()-60);
verify($join->invoke(null,['joined_at'=>$joined],$last)>$last,'A strict newer UTC join is positive rejoin evidence');
foreach(['', 'yesterday', '2026-02-30T00:00:00Z', '2026-01-01 00:00:00', gmdate('Y-m-d\TH:i:s\Z',time()+3600)]as$stamp){
 verify(0===$join->invoke(null,['joined_at'=>$stamp],$last),'Missing, relative, invalid, non-RFC3339 or future join is rejected');
}
verify(0===$join->invoke(null,['joined_at'=>$joined],time()),'An old join does not explain a newly missing role');
verify(0===$join->invoke(null,['joined_at'=>$joined],0),'A missing role-presence timestamp never authorizes restoration');
echo 'Discord role moderation audit: '.$GLOBALS['checks']." assertions PASS.\n";
