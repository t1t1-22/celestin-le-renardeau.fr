<?php
if (!defined('ABSPATH')) exit;

/** Web Push VAPID (RFC 8292), encrypted notifications (RFC 8291).
 * No draft data or secrets are placed in the notification payload.
 */
final class Celestin_Review_Push {
 const KEYS='cel_review_vapid_keys';
 static function b64($s): string {return rtrim(strtr(base64_encode($s),'+/','-_'),'=');}
 static function keys(): array {
  $stored=get_option(self::KEYS,[]);
  if(is_array($stored)&&!empty($stored['public'])&&!empty($stored['private']))return $stored;
  if(!function_exists('openssl_pkey_new'))return [];
  $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);
  if(!$key||!openssl_pkey_export($key,$private))return [];
  $d=openssl_pkey_get_details($key);
  if(empty($d['ec']['x'])||empty($d['ec']['y'])||strlen($d['ec']['x'])>32||strlen($d['ec']['y'])>32)return [];
  $new=['public'=>self::b64("\x04".str_pad($d['ec']['x'],32,"\0",STR_PAD_LEFT).str_pad($d['ec']['y'],32,"\0",STR_PAD_LEFT)),'private'=>$private];
  if(add_option(self::KEYS,$new,'',false))return $new;
  wp_cache_delete(self::KEYS,'options');
  $stored=get_option(self::KEYS,[]);
  return is_array($stored)?$stored:[];
 }
 static function endpoint($url): bool {
  if(!is_string($url)||strlen($url)>4096||preg_match('/[\x00-\x20\x7f]/',$url))return false;
  $p=wp_parse_url($url);
  if(!is_array($p)||($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||isset($p['fragment'])||($p['port']??443)!==443||empty($p['path']))return false;
  $h=strtolower($p['host']??'');
  return $h==='web.push.apple.com'||str_ends_with($h,'.push.apple.com')||$h==='fcm.googleapis.com'||$h==='updates.push.services.mozilla.com';
 }
 static function record($person): array {
  $key=Celestin_Review_App::key('push',$person);$r=get_option($key,[]);
  if($person==='admin')return is_array($r)&&!empty($r['user'])&&Celestin_Review_App::user_can_review((int)$r['user'])&&self::endpoint($r['endpoint']??null)&&!empty($r['p256dh'])&&!empty($r['auth'])?$r:[];
  $a=Celestin_Review_App::account($person);
  if(Celestin_Review_App::disabled($person)||!$a||!is_array($r)||!self::endpoint($r['endpoint']??null)||!Celestin_Review_App::session_for_hash($person,(string)($r['session']??''))||!hash_equals((string)$a['version'],(string)($r['version']??'')))return [];
  // Push permission persists beyond the web login's expiry, until revocation or replacement.
  return $r;
 }
 static function clear($person): void {delete_option(Celestin_Review_App::key('push',$person));}
 static function subscribe($person,$endpoint,$public='',$auth=''): bool {
  if(!self::endpoint($endpoint)||!wp_http_validate_url($endpoint))return false;
  $pk=self::unb64($public);$ak=self::unb64($auth);
  if(strlen($pk)!==65||$pk[0]!=="\x04"||strlen($ak)!==16||!self::peer($pk))return false;
  if($person==='admin'){
   if(!Celestin_Review_App::can_manage())return false;
   foreach(Celestin_Review_App::people() as $other=>$name){$existing=self::record($other);if($existing&&hash_equals($existing['endpoint'],$endpoint))return false;}
   $key=Celestin_Review_App::key('push','admin');$old=get_option($key,[]);$record=['endpoint'=>$endpoint,'user'=>get_current_user_id(),'p256dh'=>$public,'auth'=>$auth,'created'=>time()];
   if(is_array($old)&&($old['endpoint']??'')===$endpoint&&($old['user']??0)===$record['user']&&($old['p256dh']??'')===$public&&($old['auth']??'')===$auth)return true;
   return update_option($key,$record,false);
  }
  $cookie=$_COOKIE[Celestin_Review_App::COOKIE]??'';
  if(!is_string($cookie))return false;
  $token=explode('.',$cookie,2)[1]??'';
  $session=Celestin_Review_App::session_for_hash($person,Celestin_Review_App::digest($token));
  $account=Celestin_Review_App::account($person);
  if(!$account||!$session||!hash_equals((string)($session['hash']??''),Celestin_Review_App::digest($token)))return false;
  $admin=self::record('admin');if($admin&&hash_equals($admin['endpoint'],$endpoint))return false;
  foreach(Celestin_Review_App::people() as $other=>$name){
   if($other===$person)continue;
   $old=self::record($other);
   if($old&&hash_equals($old['endpoint'],$endpoint))Celestin_Review_App::consume(Celestin_Review_App::key('push',$other),$old);
  }
  $key=Celestin_Review_App::key('push',$person);
  $old=get_option($key,[]);
  if(is_array($old)&&($old['endpoint']??'')===$endpoint&&($old['session']??'')===$session['hash']&&($old['version']??'')===$account['version']&&($old['p256dh']??'')===$public&&($old['auth']??'')===$auth)return true;
  return update_option($key,['endpoint'=>$endpoint,'session'=>$session['hash'],'version'=>$account['version'],'p256dh'=>$public,'auth'=>$auth,'created'=>time()],false);
 }
 static function api($person): void {
  if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'||!Celestin_Review_App::origin_ok()||!$person||($person==='admin'?(!Celestin_Review_App::can_manage()||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['admin_nonce']??'')),'cel_review_admin_push')):!Celestin_Review_App::account($person)))wp_send_json_error(['message'=>'Connexion requise.'],403);
  $action=$_POST['push_action']??'';
  if($action==='subscribe'){
   $raw=$_POST['endpoint']??'';
   if(!is_string($raw)||!self::subscribe($person,wp_unslash($raw),is_string($_POST['p256dh']??null)?wp_unslash($_POST['p256dh']):'',is_string($_POST['auth']??null)?wp_unslash($_POST['auth']):''))wp_send_json_error(['message'=>'Impossible d’enregistrer cet appareil.'],400);
   wp_send_json_success(['active'=>true]);
  }
  if($action==='unsubscribe'){
   $r=self::record($person);
   if($r&&($person!=='admin'||(int)($r['user']??0)===get_current_user_id()))Celestin_Review_App::consume(Celestin_Review_App::key('push',$person),$r);
   wp_send_json_success(['active'=>false]);
  }
  wp_send_json_error(['message'=>'Action invalide.'],400);
 }
 // Convert OpenSSL DER ECDSA to the fixed 64-byte ES256 signature required by JWS.
 static function signature($der): string {
  $n=strlen($der);$i=0;
  if($n<8||ord($der[$i++])!==0x30||ord($der[$i++])!==$n-2)return '';
  $out='';
  for($k=0;$k<2;$k++){
   if($i+2>$n||ord($der[$i++])!==2)return '';
   $len=ord($der[$i++]);
   if($len<1||$len>33||$i+$len>$n)return '';
   $part=ltrim(substr($der,$i,$len),"\0");$i+=$len;
   if(strlen($part)>32)return '';
   $out.=str_pad($part,32,"\0",STR_PAD_LEFT);
  }
  return $i===$n?$out:'';
 }
 static function authorization($endpoint,$keys,$now): string {
  $p=wp_parse_url($endpoint);
  if(!self::endpoint($endpoint)||empty($keys['public'])||empty($keys['private']))return '';
  $head=self::b64(wp_json_encode(['typ'=>'JWT','alg'=>'ES256']));
  $body=self::b64(wp_json_encode(['aud'=>'https://'.strtolower($p['host']),'exp'=>$now+3600,'sub'=>Celestin_Review_App::url()],JSON_UNESCAPED_SLASHES));
  if(!openssl_sign($head.'.'.$body,$der,$keys['private'],OPENSSL_ALGO_SHA256))return '';
  $sig=self::signature($der);
  return $sig?'vapid t='.$head.'.'.$body.'.'.self::b64($sig).', k='.$keys['public']:'';
 }
 static function unb64($s): string {
  if(!is_string($s)||strlen($s)>200||!preg_match('/^[A-Za-z0-9_-]+$/D',$s))return '';
  $d=base64_decode(strtr($s,'-_','+/'),true);return is_string($d)?$d:'';
 }
 static function peer($raw) {
  if(strlen($raw)!==65||$raw[0]!=="\x04")return false;
  // SubjectPublicKeyInfo for id-ecPublicKey / prime256v1.
  $der=hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$raw;
  return openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der),64,"\n")."-----END PUBLIC KEY-----\n");
 }
 static function encrypt($record,$payload): string {
  $client=self::unb64($record['p256dh']??'');$auth=self::unb64($record['auth']??'');
  $peer=self::peer($client);if(!$peer||strlen($auth)!==16)return '';
  $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);if(!$key)return '';
  $detail=openssl_pkey_get_details($key);if(empty($detail['ec']['x'])||empty($detail['ec']['y']))return '';
  $server="\x04".str_pad($detail['ec']['x'],32,"\0",STR_PAD_LEFT).str_pad($detail['ec']['y'],32,"\0",STR_PAD_LEFT);
  $shared=openssl_pkey_derive($peer,$key,32);if(!is_string($shared)||strlen($shared)!==32)return '';
  // RFC 8291 key schedule, with RFC 8188 single final record delimiter.
  $ikm=hash_hkdf('sha256',$shared,32,"WebPush: info\0".$client.$server,$auth);
  $salt=random_bytes(16);
  $cek=hash_hkdf('sha256',$ikm,16,"Content-Encoding: aes128gcm\0",$salt);
  $nonce=hash_hkdf('sha256',$ikm,12,"Content-Encoding: nonce\0",$salt);
  if(strlen($payload)>3500)return '';
  $encrypted=openssl_encrypt($payload."\x02",'aes-128-gcm',$cek,OPENSSL_RAW_DATA,$nonce,$tag,'',16);
  return is_string($encrypted)?$salt.pack('N',4096).chr(65).$server.$encrypted.$tag:'';
 }
 static function inbox_key($person,$record=[]): string {
  if($person==='admin')return 'cel_review_alerts_admin_'.(int)($record['user']??get_current_user_id());
  $account=Celestin_Review_App::account($person);
  return 'cel_review_alerts_'.$person.'_'.substr(hash('sha256',(string)($account['version']??'')),0,20);
 }
 static function log_alert($person,$record,$message,$task,$title,$event,$note): void {
  if($message==='')return;
  $key=self::inbox_key($person,$record);$entry=['title'=>$title,'message'=>$message,'task'=>(int)$task,'event'=>$event,'note'=>$note,'date'=>time()];
  for($i=0;$i<4;$i++){$old=get_option($key,null);$next=array_slice(array_merge([$entry],is_array($old)?$old:[]),0,200);if($old===null){if(add_option($key,$next,'',false))return;}elseif(Celestin_Review_App::replace_record($key,$old,$next))return;}
 }
 static function alert_id($alert): string {
  return hash('sha256',wp_json_encode([(int)($alert['date']??0),(int)($alert['task']??0),(string)($alert['event']??''),(string)($alert['note']??''),!empty($alert['_synthetic'])?'synthetic':(string)($alert['title']??''),!empty($alert['_synthetic'])?'':(string)($alert['message']??'')]));
 }
 static function dismiss_alert($person,$id): bool {
  if(!preg_match('/^[a-f0-9]{64}$/D',$id))return false;
  $key=self::inbox_key($person).'_dismissed';$seen=(int)get_option(self::inbox_key($person).'_seen',0);
  $existing=(array)get_option($key,[]);if(isset($existing[$id]))return true;
  $matched=null;foreach(self::alerts($person) as $alert)if(hash_equals(self::alert_id($alert),$id)&&(int)($alert['date']??0)<=$seen){$matched=$alert;break;}
  if(!$matched)return false;
  for($i=0;$i<4;$i++){
   $old=get_option($key,null);$next=is_array($old)?$old:[];
   if(isset($next[$id]))return true;
   $next[$id]=['date'=>time(),'alert'=>$matched];
   $next=array_slice($next,-200,null,true);
   if($old===null){if(add_option($key,$next,'',false))return true;}elseif(Celestin_Review_App::replace_record($key,$old,$next))return true;
  }return false;
 }
 static function alerts($person,$history=false): array {
  $admin=$person==='admin';
  if($admin?!Celestin_Review_App::can_manage():!Celestin_Review_App::account($person)||Celestin_Review_App::disabled($person))return [];
  $alerts=get_option(self::inbox_key($person),[]);$alerts=is_array($alerts)?$alerts:[];
  $dismissed=(array)get_option(self::inbox_key($person).'_dismissed',[]);
  if($history){$unique=[];foreach($alerts as $alert)$unique[self::alert_id($alert)]=$alert;foreach($dismissed as $id=>$entry)if(is_array($entry)&&is_array($entry['alert']??null))$unique[$id]=$entry['alert'];$alerts=array_values($unique);}
  $alerts=array_values(array_filter($alerts,static function($alert)use($person,$admin){$id=(int)($alert['task']??0);if(!$id)return true;$task=Celestin_Review_Tasks::get($id,$admin?'':$person);return $task&&(!$admin||Celestin_Review_App::can_story($task['story']));}));
  if(!$admin&&!$history){
   $logged=[];foreach($alerts as $alert)if(($alert['event']??'')==='new')$logged[(int)($alert['task']??0)]=true;
   foreach(Celestin_Review_Tasks::groups(Celestin_Review_Tasks::list($person)) as $group){
    $pending=array_values(array_filter($group['parts'],static fn($r)=>in_array($r['state'],['todo','working'],true)));
    if(!$pending||array_filter($pending,static fn($r)=>isset($logged[(int)$r['id']])))continue;
    usort($pending,static fn($a,$b)=>$b['created']<=>$a['created']);$r=$pending[0];
    $alerts[]=['title'=>'Une nouvelle relecture !','message'=>Celestin_Review_Tasks::request_title($r).' · '.count($pending).' contenu(s) à vérifier.','task'=>(int)$r['id'],'event'=>'new','note'=>'','date'=>(int)$r['created'],'_synthetic'=>true];
   }
  }
  $alerts=array_values(array_filter($alerts,static fn($alert)=>$history===isset($dismissed[self::alert_id($alert)])));
  usort($alerts,static fn($a,$b)=>(int)($b['date']??0)<=>(int)($a['date']??0));return array_slice($alerts,0,$history?200:50);
 }
 static function unread_count($person): int {
  $seen=(int)get_option(self::inbox_key($person).'_seen',0);return count(array_filter(self::alerts($person),static fn($a)=>(int)($a['date']??0)>$seen));
 }
 static function badge_api($person): void {
  if(!$person||($person==='admin'?!Celestin_Review_App::can_manage():!Celestin_Review_App::account($person)||Celestin_Review_App::disabled($person)))wp_send_json_error(['message'=>'Connexion requise.'],403);
  $method=$_SERVER['REQUEST_METHOD']??'GET';
  if($method==='POST'){
   if(!Celestin_Review_App::origin_ok()||($person==='admin'&&!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['admin_nonce']??'')),'cel_review_dismiss_alert')))wp_send_json_error(['message'=>'Requête refusée.'],403);
   $id=is_string($_POST['dismiss']??null)?wp_unslash($_POST['dismiss']):'';
   if(!self::dismiss_alert($person,$id))wp_send_json_error(['message'=>'Impossible de retirer cette notification. Actualise la liste.'],409);
  }elseif($method!=='GET')wp_send_json_error(['message'=>'Requête invalide.'],405);
  wp_send_json_success(['count'=>self::unread_count($person),'inbox_count'=>count(self::alerts($person))]);
 }
 static function badge_script($person): void {
  $admin=$person==='admin';$count=self::unread_count($person);$inboxCount=count(self::alerts($person));
  ?>
<script>(()=>{const endpoint=<?php echo wp_json_encode(Celestin_Review_App::url($admin?'gestion/badge':'badge')); ?>,initial=<?php echo (int)$count; ?>,initialInbox=<?php echo (int)$inboxCount; ?>;let busy=false;
function apply(count,inboxCount){count=Math.max(0,Number(count)||0);inboxCount=Math.max(0,Number(inboxCount)||0);const bell=document.querySelector(<?php echo wp_json_encode($admin?'.rm-top a[data-notification-bell]':'.rv-top .rv-bell'); ?>);if(bell){let badge=bell.querySelector('.rv-badge,.rm-notification-badge');if(inboxCount){if(!badge){badge=document.createElement('i');badge.className=<?php echo wp_json_encode($admin?'rm-notification-badge':'rv-badge'); ?>;bell.append(badge);}badge.textContent=inboxCount>99?'99+':String(inboxCount);badge.setAttribute('aria-hidden','true');}else badge?.remove();bell.setAttribute('aria-label','Notifications'+(inboxCount?' · '+inboxCount+' dans la liste':''));}try{if(count&&navigator.setAppBadge)navigator.setAppBadge(count).catch(()=>{});else if(!count&&navigator.clearAppBadge)navigator.clearAppBadge().catch(()=>{});}catch(e){}}
async function refresh(){if(busy||document.visibilityState==='hidden')return;busy=true;try{const r=await fetch(endpoint,{credentials:'same-origin',cache:'no-store'});if(r.status===403){apply(0,0);return;}const j=await r.json();if(r.ok&&j.success)apply(j.data.count,j.data.inbox_count);}catch(e){}finally{busy=false;}}
apply(initial,initialInbox);document.addEventListener('cel-review-inbox-change',e=>apply(e.detail.count,e.detail.inbox_count));window.addEventListener('focus',refresh);window.addEventListener('pageshow',refresh);document.addEventListener('visibilitychange',refresh);navigator.serviceWorker?.addEventListener('message',e=>{if(e.data?.type==='cel-review-badge')refresh();});setInterval(refresh,30000);})();</script>
<?php
 }
 static function notification_body($event,$message): string {
  return $event==='app_release'?'Découvre les nouveautés et corrections de cette version. Lire la suite dans l’application.':$message;
 }
 static function inbox($person): void {
  $admin=$person==='admin';$history=($_GET['notification_tab']??'')==='history';$alerts=self::alerts($person,$history);
  if(!$history&&$alerts){$seenKey=self::inbox_key($person).'_seen';update_option($seenKey,max((int)get_option($seenKey,0),max(array_column($alerts,'date'))),false);}
  $base=add_query_arg('view','notifications',Celestin_Review_App::url($admin?'gestion/':''));
  echo '<nav class="cel-alert-tabs" aria-label="Notifications"><a '.(!$history?'aria-current="page"':'').' href="'.esc_url($base).'">Actives ('.count(self::alerts($person)).')</a><a '.($history?'aria-current="page"':'').' href="'.esc_url(add_query_arg('notification_tab','history',$base)).'">Historique</a></nav><div class="cel-alert-list">';
  if(!$alerts)echo '<p>'.($history?'Aucune notification archivée.':'Pas de notifications pour le moment.').'</p>';
  foreach($alerts as $alert){$url=Celestin_Review_App::url($admin?'gestion/':'');if($admin){$task=!empty($alert['task'])?Celestin_Review_Tasks::get((int)$alert['task']):[];if($task&&!Celestin_Review_App::can_story($task['story']))continue;$url=in_array(($alert['event']??''),['reading_request','prepared'],true)?add_query_arg('view','requests',$url):($task?add_query_arg('story',(int)$task['story'],$url):add_query_arg('view','returns',$url));}elseif(!empty($alert['task']))$url=add_query_arg('task',(int)$alert['task'],$url);if($admin&&($alert['event']??'')==='request_sent'&&!empty($alert['task']))$url=add_query_arg(['view'=>'requests','return_task'=>(int)$alert['task'],'sent_confirmation'=>1],Celestin_Review_App::url('gestion/'));if(($alert['event']??'')==='app_release')$url=Celestin_Review_Versions::detail_url($alert['note']??'',$admin);elseif(!$admin&&!empty($alert['note']))$url=add_query_arg('note',$alert['note'],$url);
   echo '<div class="cel-alert-item"><a class="cel-alert-row" href="'.esc_url($url).'">'.Celestin_Review_Tasks::nav_icon('bell').'<span><strong>'.esc_html($admin&&($alert['event']??'')==='prepared'?'Une demande de relecture de l’atelier en attente':$alert['title']).'</strong><span>'.esc_html(($alert['event']??'')==='app_release'?'Les nouveautés et corrections de cette version sont disponibles.':$alert['message']).'</span>'.(($alert['event']??'')==='app_release'?'<span class="cel-release-more">Lire la suite →</span>':'').'<small>'.esc_html(wp_date('d/m/Y H:i',$alert['date'])).'</small></span><span aria-hidden="true">›</span></a>'.($history?'':'<button type="button" class="cel-alert-dismiss" data-alert="'.esc_attr(self::alert_id($alert)).'" aria-label="Archiver cette notification" title="Archiver cette notification"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button>').'</div>';
  }echo '</div><style>.cel-alert-tabs{display:flex;gap:6px;border-bottom:1px solid var(--edge,#ddd);margin:8px 0 12px}.cel-alert-tabs a{padding:9px 14px;text-decoration:none;color:inherit;font-weight:600;border-bottom:2px solid transparent}.cel-alert-tabs a[aria-current=page]{border-color:#e98932;color:var(--green,#b86119)}.cel-alert-row{display:flex;align-items:center;gap:12px;padding:14px 0;border-bottom:1px solid var(--edge,#ddd);color:inherit;text-decoration:none}.cel-alert-row>span:nth-child(2){flex:1;min-width:0}.cel-alert-row strong,.cel-alert-row small,.cel-alert-row>span:nth-child(2)>span{display:block}.cel-alert-row small{opacity:.8}.cel-alert-row .cel-release-more{display:block;font-weight:600;color:#b86119;margin:6px 0}body[data-theme=dark] .cel-alert-row .cel-release-more{color:#ffb678}.cel-alert-row>span:nth-child(2)>span{white-space:pre-line;overflow-wrap:anywhere} .cel-alert-row>svg{flex:none;color:#e98932}.cel-alert-item{display:flex;align-items:flex-start;gap:6px;border-bottom:1px solid var(--edge,#ddd)}.cel-alert-item .cel-alert-row{flex:1;min-width:0;border-bottom:0}.cel-alert-dismiss{display:grid;place-items:center;flex:0 0 44px;width:44px;min-width:44px;height:44px;padding:0!important;margin:6px 0 0!important;border:0!important;border-radius:8px;background:transparent!important;color:inherit;opacity:.7;cursor:pointer}.cel-alert-dismiss:hover,.cel-alert-dismiss:focus-visible{opacity:1;color:#b92f36}.cel-alert-dismiss:disabled{opacity:.35}body[data-theme=dark] .cel-alert-dismiss:hover,body[data-theme=dark] .cel-alert-dismiss:focus-visible{color:#ffb5ab}</style><p class="cel-alert-status" role="status" aria-live="polite"></p>';
  ?>
<script>(()=>{const list=document.querySelector('.cel-alert-list'),status=document.querySelector('.cel-alert-status'),endpoint=<?php echo wp_json_encode(Celestin_Review_App::url($admin?'gestion/badge':'badge')); ?>,nonce=<?php echo wp_json_encode($admin?wp_create_nonce('cel_review_dismiss_alert'):''); ?>;if(!list)return;list.addEventListener('click',async e=>{const b=e.target.closest('.cel-alert-dismiss');if(!b||b.disabled)return;b.disabled=true;status.textContent='';try{const r=await fetch(endpoint,{method:'POST',credentials:'same-origin',body:new URLSearchParams({dismiss:b.dataset.alert,admin_nonce:nonce})});const j=await r.json();if(!r.ok||!j.success)throw Error(j.data?.message||'Impossible de retirer cette notification.');b.closest('.cel-alert-item').remove();document.dispatchEvent(new CustomEvent('cel-review-inbox-change',{detail:j.data}));if(!list.querySelector('.cel-alert-item'))list.textContent='Pas de notifications pour le moment.';const active=document.querySelector('.cel-alert-tabs a[aria-current=page]');if(active)active.textContent='Actives ('+j.data.inbox_count+')';status.textContent='Notification archivée.';}catch(err){b.disabled=false;status.textContent=err.message;}});})();</script>
<?php
 }
 static function appearance($admin=false,$standalone=false): void {
  $key=$admin?'cel-review-admin-theme':'cel-review-theme';
  ?>
  <?php if($standalone): ?><section class="cel-appearance"><?php else: ?><details class="cel-appearance"><summary><?php echo Celestin_Review_Tasks::nav_icon('appearance'); ?> Apparence</summary><?php endif; ?><div role="group" aria-label="Thème"><?php foreach(['light'=>'Clair','dark'=>'Sombre'] as $value=>$label): ?><button type="button" data-profile-theme="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></button><?php endforeach; ?></div><?php if($standalone): ?></section><?php else: ?></details><?php endif; ?>
  <style>.cel-appearance{margin:12px 0;padding:14px;border:1px solid var(--edge,#eadfd3);border-radius:10px}.cel-appearance summary{display:flex;align-items:center;gap:10px;cursor:pointer;font-weight:600;color:inherit}.cel-appearance>div{display:flex;gap:8px;margin-top:12px}.cel-appearance button{flex:1;width:auto;margin:0;padding:8px 12px;border:1px solid var(--edge,#ddd);border-radius:8px;color:inherit;background:transparent}.cel-appearance button[aria-pressed=true]{background:#e98932;color:#292929;border-color:#e98932}</style>
  <script>(()=>{const key=<?php echo wp_json_encode($key); ?>,buttons=document.querySelectorAll('[data-profile-theme]');function sync(){let theme='light';try{theme=localStorage.getItem(key)||'light'}catch(e){}buttons.forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.profileTheme===theme)))}buttons.forEach(b=>b.onclick=()=>{document.body.dataset.theme=b.dataset.profileTheme;try{localStorage.setItem(key,b.dataset.profileTheme)}catch(e){}sync()});sync()})();</script>
  <?php
 }
 static function send($person,$message='',$task=0,$title='🦊 Des nouvelles de Célestin !',$event='review',$note='',$adminUser=0): array {
  $r=self::record($person);
  // A personal sending receipt must never be delivered to another administrator's phone.
  $adminUser=$person==='admin'?(int)$adminUser:0;
  if($adminUser&&($r['user']??0)!==$adminUser)$r=[];
  if($person==='admin'&&$message!==''){
   $recipients=array_merge(get_users(['capability'=>'manage_options','fields'=>'ID']),get_users(['role'=>Celestin_Review_App::MANAGER_ROLE,'fields'=>'ID']));
   if(!empty($r['user']))$recipients[]=(int)$r['user'];
   if($adminUser)$recipients=[$adminUser];
   $source=$task?Celestin_Review_Tasks::get((int)$task):[];
   foreach(array_unique(array_map('intval',$recipients)) as $uid){
    if(!Celestin_Review_App::user_can_review($uid)||($source&&!Celestin_Review_App::can_story((int)$source['story'],$uid)))continue;
    self::log_alert('admin',['user'=>$uid],$message,$task,$title,$event,$note);
   }
  }
  if($person!=='admin'&&$message!==''&&Celestin_Review_App::account($person)&&!Celestin_Review_App::disabled($person))self::log_alert($person,[],$message,$task,$title,$event,$note);
  if(!$r)return [false,'Active d’abord les notifications depuis le téléphone.'];
  if($message===''){
   $rate='cel_review_push_test_'.$person;
   if(get_transient($rate))return [false,'Un test vient d’être demandé. Réessaie dans quelques instants.'];
   set_transient($rate,1,15);
  }
  $auth=self::authorization($r['endpoint'],self::keys(),time());
  if(!$auth)return [false,'Clés Web Push indisponibles.'];
  $headers=['Authorization'=>$auth,'TTL'=>$message!==''?'3600':'300','Urgency'=>'high'];$body='';
  if($message!==''){
   $inbox=self::inbox_key($person,$r);$seen=(int)get_option($inbox.'_seen',0);$unread=count(array_filter((array)get_option($inbox,[]),static fn($alert)=>(int)($alert['date']??0)>$seen&&(!(int)($alert['task']??0)||Celestin_Review_Tasks::get((int)$alert['task']))));
   $body=self::encrypt($r,wp_json_encode(['badge'=>$unread,'body'=>self::notification_body($event,$message),'task'=>absint($task),'title'=>$title,'event'=>$event,'note'=>sanitize_text_field($note)],JSON_UNESCAPED_UNICODE));
   if($body==='')return [false,'Rouvre l’application pour actualiser les notifications de cet appareil.'];
   $headers['Content-Encoding']='aes128gcm';$headers['Content-Type']='application/octet-stream';
  }
  $headers['Content-Length']=(string)strlen($body);
  $response=wp_safe_remote_post($r['endpoint'],['headers'=>$headers,'body'=>$body,'timeout'=>12,'redirection'=>0,'sslverify'=>true]);
  if(is_wp_error($response))return [false,'Le service push n’a pas répondu. Vérifie la connexion du serveur.'];
  $status=wp_remote_retrieve_response_code($response);
  if(in_array($status,[404,410],true)){
   Celestin_Review_App::consume(Celestin_Review_App::key('push',$person),$r);
   return [false,'Abonnement expiré : réactive les notifications sur le téléphone.'];
  }
  if($status>=200&&$status<300){return [true,'Notification acceptée par le service push.'];}
  return [false,'Service push : envoi refusé (HTTP '.(int)$status.').'];
 }
 static function worker($admin=false): void {
  $url=Celestin_Review_App::url($admin?'gestion/':'');$icon=get_site_icon_url(192,Celestin_Review_App::url('icon-192.png'));
  echo 'const APP='.wp_json_encode($url).', ICON='.wp_json_encode($icon).', ADMIN='.($admin?'true':'false').';';
  echo <<<'JS'
self.addEventListener('install',()=>self.skipWaiting());
self.addEventListener('activate',e=>e.waitUntil(self.clients.claim()));
async function updateBadge(payload){let count=Number.isInteger(payload?.badge)?payload.badge:null;try{const r=await fetch(new URL('badge',APP),{credentials:'same-origin',cache:'no-store'});if(r.ok){const j=await r.json();if(j.success)count=j.data.count;}else if(r.status===403)count=0;}catch(e){}if(Number.isInteger(count)&&count>=0){try{if(count&&navigator.setAppBadge)await navigator.setAppBadge(count);else if(!count&&navigator.clearAppBadge)await navigator.clearAppBadge();}catch(e){}}try{for(const w of await self.clients.matchAll({type:'window',includeUncontrolled:true}))if(w.url.startsWith(APP))w.postMessage({type:'cel-review-badge'});}catch(e){}}
self.addEventListener('push',e=>{let p=null;try{p=e.data?.json()||null;}catch(_){}const id=Number(p?.task)||0;const title=typeof p?.title==='string'?p.title:(p?'🦊 Des nouvelles de Célestin !':'🦊 Coucou, tout fonctionne !');const body=typeof p?.body==='string'?p.body:'Les notifications sont activées. À très vite pour de nouvelles aventures !';const kind=['new','reminder','finished','reply','review','reading_request','prepared','app_release','request_sent'].includes(p?.event)?p.event:'review';e.waitUntil(Promise.all([self.registration.showNotification(title,{body,icon:ICON,tag:p?(id?'celestin-task-'+id+'-'+kind:'celestin-'+kind+(kind==='app_release'?'-'+String(p?.note||''):'')):'celestin-review-test',data:{task:id,event:kind,note:typeof p?.note==='string'?p.note:''}}),updateBadge(p)]));});
self.addEventListener('notificationclick',e=>{e.notification.close();const target=new URL(APP),id=Number(e.notification.data?.task)||0;if(e.notification.data?.event==='app_release'){target.searchParams.set('view','profile');target.searchParams.set('settings','versions');if(ADMIN)target.searchParams.set('scope','reviewer');if(e.notification.data?.note)target.searchParams.set('release_version',e.notification.data.note);}else if(ADMIN){target.searchParams.set('view',['reading_request','prepared','request_sent'].includes(e.notification.data?.event)?'requests':'returns');if(id>0)target.searchParams.set('return_task',String(id));if(e.notification.data?.event==='request_sent')target.searchParams.set('sent_confirmation','1');}else{if(id>0)target.searchParams.set('task',String(id));if(e.notification.data?.note)target.searchParams.set('note',e.notification.data.note);}e.waitUntil((async()=>{const windows=await self.clients.matchAll({type:'window',includeUncontrolled:true});for(const w of windows){if(w.url.startsWith(APP)&&(ADMIN||!w.url.startsWith(APP+'gestion/'))){await w.navigate(target.href);await w.focus();return;}}await self.clients.openWindow(target.href);})());});
JS;
 }
 static function panel($admin=false): void {
  $keys=self::keys();
  if(empty($keys['public'])){echo '<section class="panel"><h2>Notifications</h2><p class="error">Le serveur ne peut pas initialiser les notifications.</p></section>';return;}
  ?>
<section class="panel" id="review-push"><h2>Notifications</h2><p class="sub" id="review-push-status" role="status">Vérification de la compatibilité…</p><button id="review-push-on" type="button" disabled>Activer les notifications</button><button id="review-push-off" type="button" class="secondary" hidden>Désactiver les notifications</button></section>
<script>
(()=>{const on=document.getElementById('review-push-on'),off=document.getElementById('review-push-off'),status=document.getElementById('review-push-status');
const url=<?php echo wp_json_encode(Celestin_Review_App::url($admin?'gestion/push':'push')); ?>, key=<?php echo wp_json_encode($keys['public']); ?>, worker=<?php echo wp_json_encode(Celestin_Review_App::url($admin?'gestion/sw.js':'sw.js')); ?>, adminNonce=<?php echo wp_json_encode($admin?wp_create_nonce('cel_review_admin_push'):''); ?>;
let reg=null, busy=false;
function state(msg,active=false,can=true){status.textContent=msg;on.hidden=active;off.hidden=!active;on.disabled=!can||busy;off.disabled=busy;}
async function api(action,sub=null){const data={push_action:action,admin_nonce:adminNonce};if(sub){const j=sub.toJSON();data.endpoint=sub.endpoint;data.p256dh=j.keys?.p256dh||'';data.auth=j.keys?.auth||'';}const r=await fetch(url,{method:'POST',credentials:'same-origin',cache:'no-store',body:new URLSearchParams(data)});const j=await r.json();if(!r.ok||!j.success)throw Error(j.data?.message||'Enregistrement impossible.');}
function decode(s){return Uint8Array.from(atob(s.replace(/-/g,'+').replace(/_/g,'/').padEnd(Math.ceil(s.length/4)*4,'=')),c=>c.charCodeAt(0));}
if(!('serviceWorker'in navigator)||!('PushManager'in window)||!('Notification'in window)){state('Sur iPhone, installe Célestin sur l’écran d’accueil (iOS 16.4 ou ultérieur).',false,false);return;}
if(/iPhone|iPad|iPod/.test(navigator.userAgent)&&!navigator.standalone&&!matchMedia('(display-mode: standalone)').matches){state('Ouvre Célestin depuis son icône sur l’écran d’accueil pour activer les notifications.',false,false);return;}
function denied(){return Notification.permission==='denied';}
async function prepare(){try{reg=await navigator.serviceWorker.register(worker);if(!reg.active){const w=reg.installing||reg.waiting;if(w)await new Promise((resolve,reject)=>{const done=()=>{if(w.state==='activated'){w.removeEventListener('statechange',done);resolve();}else if(w.state==='redundant'){w.removeEventListener('statechange',done);reject(Error('Application indisponible.'));}};w.addEventListener('statechange',done);done();});}let sub=await reg.pushManager.getSubscription();if(denied()){await api('unsubscribe');state('Notifications bloquées. Autorise-les dans Réglages > Notifications > Célestin.',false,false);return;}if(sub&&Notification.permission==='granted'){await api('subscribe',sub);state('Notifications activées sur cet appareil.',true);}else{state('Reçois une alerte même quand l’application est fermée.');}}catch(e){state(e.message||'Notifications indisponibles.',false,!!reg);}}
on.addEventListener('click',async()=>{if(!reg||busy)return;busy=true;on.disabled=true;try{
 // Call subscribe in the direct user gesture, before any await (required on iOS).
 const sub=await reg.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:decode(key)});
 await api('subscribe',sub);busy=false;state('Notifications activées sur cet appareil.',true);
}catch(e){busy=false;state(denied()?'Notifications refusées. Modifie l’autorisation dans les réglages de l’iPhone.':(e.message||'Activation impossible. Réessaie.'),false,!denied());}});
off.addEventListener('click',async()=>{if(!reg||busy)return;busy=true;off.disabled=true;try{await api('unsubscribe');const sub=await reg.pushManager.getSubscription();if(sub)await sub.unsubscribe();busy=false;state('Notifications désactivées.');}catch(e){busy=false;state(e.message||'Désactivation incomplète. Réessaie.',true);}});
prepare();})();
</script>
<?php
 }
 static function admin(): void {
  if(!Celestin_Review_App::can_manage())return;
  $result=null;
  if(($_SERVER['REQUEST_METHOD']??'')==='POST'&&isset($_POST['cel_review_push_test'])){
   check_admin_referer('cel_review_push_test');
   $person=sanitize_key($_POST['cel_review_push_test']);
   if(isset(Celestin_Review_App::people()[$person]))$result=self::send($person);
  }
  echo '<div class="wrap"><h1>Notifications</h1><p>Active les notifications sur l’iPhone depuis l’application Célestin, puis utilise le test ci-dessous.</p>';
  if($result)echo '<div class="notice notice-'.($result[0]?'success':'error').' inline"><p>'.esc_html($result[1]).'</p></div>';
  echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;max-width:800px">';
  foreach(Celestin_Review_App::people() as $person=>$name){
   $record=self::record($person);
   echo '<section style="background:white;border:1px solid #e6d9cd;border-radius:12px;padding:18px"><div style="display:flex;align-items:center;gap:12px">'.Celestin_Review_App::avatar($person).'<div><h2 style="margin:0">'.esc_html($name).'</h2><p style="color:'.($record?'#35623c':'#806957').'">'.($record?'Notifications activées':'Notifications non activées').'</p></div></div><form method="post">'.wp_nonce_field('cel_review_push_test','_wpnonce',true,false).'<button class="button button-primary" name="cel_review_push_test" value="'.esc_attr($person).'" '.disabled(!$record,true,false).'>Envoyer une notification de test</button></form></section>';
  }
  echo '</div><p>Le test ne contient aucun texte ni audio privé. Un envoi accepté ne garantit pas sa réception : vérifie l’écran du téléphone.</p></div>';
 }
}
