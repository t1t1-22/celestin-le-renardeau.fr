<?php
if (!defined('ABSPATH')) exit;
final class Celestin_Audio_Studio {
 const OPTION='celestin_audio_identity';
 const SNAPSHOT='_celestin_audio_montage_snapshot';
 const LIBRARY='cel_audio_preset';
 const PRESET='_celestin_audio_preset';
 static function init(){
  add_action('wp_ajax_cel_studio_identity',[self::class,'identity']);
  add_action('wp_ajax_cel_studio_export',[self::class,'upload']);
  add_action('wp_ajax_cel_studio_export_chunk',[self::class,'upload_chunk']);
  add_action('wp_ajax_cel_studio_export_progress',[self::class,'upload_progress']);
  add_action('wp_ajax_cel_studio_export_discard',[self::class,'upload_discard']);
  add_action('wp_ajax_cel_studio_open_version',[self::class,'open_version']);
  add_action('init',[self::class,'register_library']);
  add_action('admin_post_cel_sonotheque_test',[self::class,'sonotheque_test']);
  add_action('wp_ajax_cel_studio_library',[self::class,'library']);
  add_action('wp_ajax_cel_studio_library_save',[self::class,'library_save']);
  add_action('wp_ajax_cel_studio_library_upload',[self::class,'library_upload']);
  add_action('wp_ajax_cel_studio_library_favorite',[self::class,'library_favorite']);
  add_action('wp_ajax_cel_studio_library_remove',[self::class,'library_remove']);
  add_filter('wp_prepare_attachment_for_js',[self::class,'media_export_info'],10,2);
 }
 static function sonotheque_test(){
  if(!current_user_can('manage_options'))wp_die('Accès refusé',403);
  check_admin_referer('cel_sonotheque_test');
  $url='https://lasonotheque.org/porte-qui-claque-3-s1339.html';
  $back=admin_url('admin.php?page=cel-audio-library');
  $report=function($message)use($back){set_transient('cel_sonotheque_test_'.get_current_user_id(),$message,300);wp_safe_redirect(wp_get_referer()?:$back);exit;};
  $r=wp_safe_remote_get($url,['timeout'=>15,'redirection'=>2,'limit_response_size'=>1048576]);
  if(is_wp_error($r))$report('Test La Sonothèque : '.$r->get_error_message());
  if(wp_remote_retrieve_response_code($r)!==200)$report('Test La Sonothèque : HTTP '.wp_remote_retrieve_response_code($r));
  $html=wp_remote_retrieve_body($r);
  if(!preg_match('/<title[^>]*>(.*?)<\/title>/is',$html,$m))$report('Page reçue mais titre introuvable.');
  $report('Connexion réussie : '.sanitize_text_field(html_entity_decode($m[1],ENT_QUOTES,'UTF-8')).'. Aucun fichier importé : accès au serveur confirmé.');
 }
 static function library_page(){
  if(!current_user_can('manage_options'))return;
  $test=get_transient('cel_sonotheque_test_'.get_current_user_id());if($test){delete_transient('cel_sonotheque_test_'.get_current_user_id());echo '<div class="notice notice-info"><p>'.esc_html($test).'</p></div>';}
  echo '<p><a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=cel_sonotheque_test'),'cel_sonotheque_test')).'">Tester la connexion à La Sonothèque</a></p>';
  echo '<div class="wrap" id="cel-audio-library-page" data-nonce="'.esc_attr(wp_create_nonce('cel_studio')).'"><h1>Bibliothèque audio</h1><p>Retrouve tes extraits de montages et tes bruitages ou sons générés, prêts à être réutilisés dans toutes les histoires.</p><div class="cel-sound-card"><div class="cel-sound-head"><input type="search" class="cel-sound-search" placeholder="Rechercher un audio ou une catégorie…" aria-label="Rechercher un audio"><strong class="cel-sound-count"></strong><button type="button" class="button cel-sound-favorites" aria-pressed="false">☆ Favoris</button><button type="button" class="button button-primary cel-sound-upload"><span class="dashicons dashicons-upload" aria-hidden="true"></span> Téléverser des bruitages</button></div><dialog class="cel-sound-upload-dialog"><form class="cel-sound-upload-form"><h2>Téléverser des bruitages</h2><label>Fichiers audio (MP3, WAV, M4A, OGG)<input type="file" name="audio" accept=".mp3,.wav,.m4a,.ogg,audio/*" multiple required></label><div class="cel-sound-upload-fields"></div><p class="cel-sound-upload-status" role="status"></p><div class="cel-sound-upload-actions"><button type="button" class="button cel-sound-cancel">Annuler</button><button type="submit" class="button button-primary">Importer</button></div></form></dialog><p class="cel-sound-status" role="status">Chargement…</p><div class="cel-sound-list"></div></div></div>';
  echo '<style>#cel-audio-library-page{color:#513727}#cel-audio-library-page .cel-sound-card{background:#fffaf4;border:1px solid #e6d9cd;border-radius:12px;padding:16px;margin-top:16px}#cel-audio-library-page .cel-sound-head,#cel-audio-library-page .cel-sound-row{display:flex;align-items:center;gap:12px;flex-wrap:wrap}#cel-audio-library-page .cel-sound-search{width:min(420px,100%);border:1px solid #d6b69b;border-radius:7px;padding:5px 10px}#cel-audio-library-page .cel-sound-row{padding:10px;border-bottom:1px solid #e6d9cd}#cel-audio-library-page .cel-sound-info{flex:1;min-width:160px;overflow-wrap:anywhere}#cel-audio-library-page .cel-sound-info small{display:block;color:#786352;margin-top:4px}#cel-audio-library-page .cel-sound-status{color:#94623e}#cel-audio-library-page .cel-sound-upload{margin-left:auto;display:inline-flex;gap:6px;align-items:center}#cel-audio-library-page .cel-sound-section{margin:18px 0 0}#cel-audio-library-page .cel-sound-section h2{display:flex;align-items:center;gap:8px;font-size:16px;margin:0;padding:10px 0;border-bottom:1px solid #e6d9cd}#cel-audio-library-page .cel-sound-upload-dialog{box-sizing:border-box;width:min(560px,92vw);max-height:85vh;overflow:auto;padding:20px;border:1px solid #e6d9cd;border-radius:12px;background:#fffaf4;color:#513727}#cel-audio-library-page .cel-sound-upload-dialog::backdrop{background:#30282066}#cel-audio-library-page .cel-sound-upload-form label{display:grid;gap:5px;margin:12px 0}#cel-audio-library-page .cel-sound-upload-form input:not([type=file]){width:100%;box-sizing:border-box}#cel-audio-library-page .cel-sound-upload-fields>div{border-top:1px solid #e6d9cd;padding:6px 0}#cel-audio-library-page .cel-sound-upload-actions{display:flex;justify-content:flex-end;gap:8px}#cel-audio-library-page .cel-sound-star{font-size:22px;min-width:36px;color:#94623e}#cel-audio-library-page [aria-pressed=true].cel-sound-star,#cel-audio-library-page [aria-pressed=true].cel-sound-favorites{color:#9e620b;background:#ffedc5;border-color:#deb56d}@media(max-width:600px){#cel-audio-library-page .cel-sound-upload{margin-left:0}}</style>';
  echo '<script src="'.esc_url(plugins_url('assets/audio-studio.js',dirname(__DIR__).'/celestin-core.php')).'?v=37" defer></script>';
 }
 static function register_library(){
  register_post_type(self::LIBRARY,['label'=>'Bibliothèque audio','public'=>false,'show_ui'=>false,'show_in_rest'=>false,'supports'=>['title'],'rewrite'=>false,'query_var'=>false]);
 }
 static function preset_record($post){
  $clip=json_decode((string)get_post_meta($post->ID,self::PRESET,true),true);
  if(!is_array($clip))return null;
  $asset=self::asset($clip['id']??0);
  return ['key'=>(int)$post->ID,'name'=>$post->post_title,'category'=>get_post_meta($post->ID,'_celestin_audio_category',true),'origin'=>get_post_meta($post->ID,'_celestin_audio_origin',true)==='sound'?'sound':'montage','favorite'=>(bool)get_post_meta($post->ID,'_celestin_audio_favorite',true),'clip'=>$clip,'asset'=>$asset];
 }
 static function library(){
  self::authorize();
  $rows=get_posts(['post_type'=>self::LIBRARY,'post_status'=>'private','numberposts'=>-1,'orderby'=>'title','order'=>'ASC','suppress_filters'=>true]);
  wp_send_json_success(array_values(array_filter(array_map([self::class,'preset_record'],$rows))));
 }
 static function library_save(){
  self::authorize();
  $name=mb_substr(sanitize_text_field(wp_unslash(is_string($_POST['name']??null)?$_POST['name']:'')),0,150);
  $category=mb_substr(sanitize_text_field(wp_unslash(is_string($_POST['category']??null)?$_POST['category']:'')),0,80);
  $raw=wp_unslash(is_string($_POST['clip']??null)?$_POST['clip']:'');
  if($name===''||strlen($raw)>12000)wp_send_json_error(['message'=>'Renseigne un nom pour cet audio.'],400);
  $clip=json_decode($raw,true);
  if(!is_array($clip))wp_send_json_error(['message'=>'Extrait invalide.'],400);
  $clip['key']='preset';$clip['start']=0;$clip['mute']=false;$clip['common']=false;$clip['label']=$name;
  $clean=self::clean(wp_json_encode(['full'=>['clips'=>[$clip],'tracks'=>8]]),false);
  $clip=$clean['full']['clips'][0]??null;
  if(!$clip||$clip['length']<=0||!self::asset($clip['id']))wp_send_json_error(['message'=>'Source audio introuvable ou extrait vide.'],400);
  $clip['fadeIn']=min($clip['fadeIn'],$clip['length']);$clip['fadeOut']=min($clip['fadeOut'],$clip['length']);
  $mid=wp_insert_post(['post_type'=>self::LIBRARY,'post_status'=>'private','post_title'=>$name,'post_author'=>get_current_user_id()],true);
  if(is_wp_error($mid)||!$mid)wp_send_json_error(['message'=>'Impossible d’enregistrer cet audio.'],500);
  if(!add_post_meta($mid,self::PRESET,wp_slash(wp_json_encode($clip)),true)){wp_delete_post($mid,true);wp_send_json_error(['message'=>'Impossible d’enregistrer les réglages de cet extrait.'],500);}
  update_post_meta($mid,'_celestin_audio_category',$category);
  wp_send_json_success(self::preset_record(get_post($mid)));
 }
 static function library_upload(){
  self::authorize();
  $name=mb_substr(sanitize_text_field(wp_unslash(is_string($_POST['name']??null)?$_POST['name']:'')),0,150);
  $category=mb_substr(sanitize_text_field(wp_unslash(is_string($_POST['category']??null)?$_POST['category']:'')),0,80);
  $f=$_FILES['audio']??null;
  if($name===''||!is_array($f)||!is_string($f['name']??null)||!is_string($f['tmp_name']??null)||($f['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name']))wp_send_json_error(['message'=>'Choisis un fichier audio et renseigne son nom.'],400);
  if((int)$f['size']>min(32*1024*1024,wp_max_upload_size()))wp_send_json_error(['message'=>'Ce fichier dépasse la limite de téléversement.'],413);
  $mimes=['mp3'=>'audio/mpeg','wav'=>'audio/wav','m4a'=>'audio/mp4','ogg'=>'audio/ogg'];
  $ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));if(!isset($mimes[$ext]))wp_send_json_error(['message'=>'Format accepté : MP3, WAV, M4A ou OGG.'],400);
  require_once ABSPATH.'wp-admin/includes/file.php';
  require_once ABSPATH.'wp-admin/includes/media.php';
  require_once ABSPATH.'wp-admin/includes/image.php';
  $meta=wp_read_audio_metadata($f['tmp_name']);$length=(float)($meta['length']??0);
  if(class_exists('getID3')){$probe=new getID3();$details=$probe->analyze($f['tmp_name']);if(isset($details['playtime_seconds']))$length=(float)$details['playtime_seconds'];}
  if(!is_finite($length)||$length<=0||$length>1200)wp_send_json_error(['message'=>'Audio illisible ou durée supérieure à 20 minutes.'],400);
  $assetId=media_handle_upload('audio',0,['post_title'=>$name],['test_form'=>false,'mimes'=>$mimes]);
  if(is_wp_error($assetId))wp_send_json_error(['message'=>$assetId->get_error_message()],400);
  $clip=['key'=>'preset','id'=>$assetId,'role'=>'effect','track'=>1,'lane'=>'effect1','label'=>$name,'start'=>0,'offset'=>0,'length'=>round($length,3),'gain'=>1,'fadeIn'=>0,'fadeOut'=>0,'mute'=>false,'loop'=>false,'common'=>false];
  $clean=self::clean(wp_json_encode(['full'=>['clips'=>[$clip],'tracks'=>8]]),false);$clip=$clean['full']['clips'][0]??null;
  if(!$clip){wp_delete_attachment($assetId,true);wp_send_json_error(['message'=>'Source audio invalide.'],400);}
  $id=wp_insert_post(['post_type'=>self::LIBRARY,'post_status'=>'private','post_title'=>$name,'post_author'=>get_current_user_id()],true);
  if(is_wp_error($id)||!$id){wp_delete_attachment($assetId,true);wp_send_json_error(['message'=>'Impossible d’enregistrer le bruitage.'],500);}
  if(!add_post_meta($id,self::PRESET,wp_slash(wp_json_encode($clip)),true)||!add_post_meta($id,'_celestin_audio_origin','sound',true)){wp_delete_post($id,true);wp_delete_attachment($assetId,true);wp_send_json_error(['message'=>'Impossible d’enregistrer le bruitage.'],500);}
  update_post_meta($id,'_celestin_audio_category',$category);
  wp_send_json_success(self::preset_record(get_post($id)));
 }
 static function library_favorite(){
  self::authorize();$id=absint($_POST['id']??0);$post=get_post($id);
  if(!$post||$post->post_type!==self::LIBRARY||$post->post_status!=='private')wp_send_json_error(['message'=>'Audio introuvable.'],404);
  $favorite=($_POST['favorite']??'')==='1';if($favorite)update_post_meta($id,'_celestin_audio_favorite',1);else delete_post_meta($id,'_celestin_audio_favorite');
  wp_send_json_success(['id'=>$id,'favorite'=>(bool)get_post_meta($id,'_celestin_audio_favorite',true)]);
 }
 static function library_remove(){
  self::authorize();$id=absint($_POST['id']??0);$post=get_post($id);
  if(!$post||$post->post_type!==self::LIBRARY||$post->post_status!=='private')wp_send_json_error(['message'=>'Audio introuvable.'],404);
  if(!wp_trash_post($id))wp_send_json_error(['message'=>'Impossible de retirer cet audio.'],500);
  wp_send_json_success(['id'=>$id]);
 }
 static function asset($id){
  $id=Celestin_Drafts::media($id,'audio');
  return $id?['id'=>$id,'url'=>wp_get_attachment_url($id),'name'=>get_the_title($id)]:null;
 }
 static function defaults(){
  $out=[];$v=(array)get_option(self::OPTION,[]);
  foreach(['intro','outro','music'] as $role)$out[$role]=self::asset($v[$role]??0);
  return $out;
 }
 static function montage_date($value){
  if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{3})?Z$/D',$value))return '';
  $t=strtotime($value);return $t===false?'':gmdate('Y-m-d\TH:i:s\Z',$t);
 }
 static function clean($json,$includeHistory=true){
  $v=json_decode((string)$json,true);if(!is_array($v))return null;
  $out=[];
  foreach(['full','summary'] as $kind){
   $p=(array)($v[$kind]??[]);$clips=[];$seen=[];
   $trackCount=max(0,min(8,absint($p['tracks']??2)));
   $sources=[];
   foreach(array_slice((array)($p['sources']??[]),0,200) as $source){
    if(!is_array($source))continue;
    $key=mb_substr(sanitize_key(is_string($source['key']??null)?$source['key']:''),0,100);
    if(!$key||isset($sources[$key]))continue;
    $name=mb_substr(sanitize_text_field(is_string($source['name']??null)?$source['name']:''),0,80);
    $sources[$key]=['key'=>$key,'name'=>$name];
   }
   $roles=$kind==='full'?['intro','title','voice','outro','music','effect']:['voice','music','effect'];
   foreach(array_slice((array)($p['clips']??[]),0,200) as $c){
    if(!is_array($c))continue;
    $id=Celestin_Drafts::media($c['id']??0,'audio');
    $key=sanitize_key($c['key']??'');$role=sanitize_key($c['role']??'');
    if(!$id||!$key||isset($seen[$key])||!in_array($role,$roles,true))continue;
    $seen[$key]=true;$track=$role==='effect'?max(1,min(8,absint($c['track']??1))):0;
    $lane=sanitize_key($c['lane']??'');
    if(!in_array($lane,['voice','music'],true)&&!(preg_match('/^effect[1-8]$/D',$lane)&&(int)substr($lane,6)<=$trackCount))$lane=$role==='music'?'music':($role==='effect'&&$trackCount?'effect'.min($track,$trackCount):'voice');
    $n=static fn($k,$max,$fallback=0)=>max(0,min($max,(float)($c[$k]??$fallback)));
    $clips[]=['key'=>$key,'linkGroup'=>mb_substr(sanitize_key(is_string($c['linkGroup']??null)?$c['linkGroup']:''),0,100),'id'=>$id,'role'=>$role,'track'=>$track,'lane'=>$lane,'label'=>mb_substr(sanitize_text_field(is_string($c['label']??null)?$c['label']:''),0,150),'start'=>$n('start',1200),'offset'=>$n('offset',1200),'length'=>$n('length',1200),'gain'=>$n('gain',1.5,1),'fadeIn'=>$n('fadeIn',1200),'fadeOut'=>$n('fadeOut',1200),'mute'=>!empty($c['mute']),'loop'=>!empty($c['loop'])&&in_array($role,['music','effect'],true),'common'=>!empty($c['common'])&&in_array($role,['intro','outro','music'],true)];
    $sourceKey=sanitize_key(is_string($c['sourceRow']??null)?$c['sourceRow']:'');
    if($role==='effect'&&isset($sources[$sourceKey]))$clips[array_key_last($clips)]['sourceRow']=$sourceKey;
   }
   $links=array_count_values(array_filter(array_column($clips,'linkGroup')));foreach($clips as &$clip){if(!empty($clip['linkGroup'])&&($links[$clip['linkGroup']]??0)<2)$clip['linkGroup']='';}unset($clip);
   $annotations=[];$annotationKeys=[];$annotationTracks=['admin'=>['name'=>'Annotations admin','archived'=>false]];
   foreach((array)($p['annotationTracks']??[]) as $id=>$lane){$id=sanitize_key($id);if(!$id||!is_array($lane))continue;$name=mb_substr(sanitize_text_field($lane['name']??''),0,80);if($name!=='')$annotationTracks[$id]=['name'=>$name,'archived'=>!empty($lane['archived'])];}
   foreach(array_slice((array)($p['annotations']??[]),0,300) as $note){
    if(!is_array($note))continue;
    $key=sanitize_key($note['key']??'');$comment=sanitize_textarea_field(is_string($note['comment']??null)?$note['comment']:'');
    if(!$key||isset($annotationKeys[$key])||$comment==='')continue;
    $track=sanitize_key($note['track']??'');if(!$track)$track=preg_match('/^review-(\d+)-/',$key,$m)?'review-'.$m[1]:'admin';if(!isset($annotationTracks[$track]))$annotationTracks[$track]=['name'=>str_starts_with($track,'review-')?'Annotations de '.mb_substr(explode(' · ',$comment)[0],0,60):'Annotations','archived'=>false];if(empty($note['done']))$annotationTracks[$track]['archived']=false;
    $annotationKeys[$key]=true;$annotations[]=['key'=>$key,'track'=>$track,'time'=>round(max(0,min(1200,(float)($note['time']??0))),3),'comment'=>mb_substr($comment,0,9000),'done'=>!empty($note['done'])];
   }
   usort($annotations,static fn($a,$b)=>$a['time']<=>$b['time']);
   $trackNames=[];
   foreach((array)($p['trackNames']??[]) as $key=>$name){
    if(!is_string($name)||(!in_array($key,['voice','music'],true)&&(!preg_match('/^effect[1-8]$/D',(string)$key)||(int)substr($key,6)>$trackCount)))continue;
    $name=mb_substr(sanitize_text_field($name),0,80);if($name!=='')$trackNames[$key]=$name;
   }
   $out[$kind]=['version'=>max(0,min(1000000,absint($p['version']??0))),'title'=>mb_substr(sanitize_text_field(is_string($p['title']??null)?$p['title']:''),0,150),'description'=>mb_substr(sanitize_textarea_field(is_string($p['description']??null)?$p['description']:''),0,3000),'created'=>self::montage_date($p['created']??''),'modified'=>self::montage_date($p['modified']??''),'trackNames'=>(object)$trackNames,'annotations'=>$annotations,'annotationTracks'=>(object)$annotationTracks,'sources'=>array_values($sources),'initialized'=>!empty($p['initialized']),'clips'=>$clips,'muted'=>array_values(array_intersect((array)($p['muted']??[]),['voice','music','effect1','effect2','effect3','effect4','effect5','effect6','effect7','effect8'])),'tracks'=>$trackCount];
  }
  if($includeHistory){
   $out['history']=[];$out['active']=[];
   foreach(['full','summary'] as $kind){
    $out['history'][$kind]=[];$active=sanitize_key($v['active'][$kind]??'');
    $out['active'][$kind]=$active;
    foreach(array_slice((array)($v['history'][$kind]??[]),0,100,true) as $key=>$project){
     $key=sanitize_key($key);if(!$key||$key===$active||!is_array($project))continue;
     $entry=self::clean(wp_json_encode([$kind=>$project]),false);if($entry!==null)$out['history'][$kind][$key]=$entry[$kind];
    }
    $out['history'][$kind]=(object)$out['history'][$kind];
   }
  }
  return $out;
 }
 // Copy the exact montage used for the reviewed MP3 into a new editable version.
 static function review_source($task): array {
  $kind=$task['kind']==='full'?'full':'summary';$mid=absint($task['snapshot']['media']['id']??0);
  $saved=$mid?json_decode((string)get_post_meta($mid,self::SNAPSHOT,true),true):null;
  return $mid&&(int)wp_get_post_parent_id($mid)===(int)$task['story']&&is_array($saved)&&($saved['kind']??'')===$kind&&is_array($saved['project']??null)?$saved['project']:[];
 }
 static function review_montages($d,$task): array {
  $kind=$task['kind']==='full'?'full':'summary';$studio=(array)($d['audio_studio']??[]);
  $projects=['current'=>(array)($studio[$kind]??[])]+(array)($studio['history'][$kind]??[]);
  $out=[];
  foreach($projects as $key=>$project){
   if(!is_array($project)||empty($project['clips']))continue;
   $duration=0;foreach($project['clips'] as $clip)$duration=max($duration,(float)$clip['start']+(float)$clip['length']);
   $out[]=['key'=>(string)$key,'label'=>($project['title']??'')?:('Version '.absint($project['version']??0)),'duration'=>round($duration,3),'current'=>$key==='current','hash'=>hash('sha256',wp_json_encode($project))];
  }
  return $out;
 }
 static function import_review(&$d,$task,$selection='',$selectionHash=''): array {
  $kind=$task['kind']==='full'?'full':'summary';$tid=(int)$task['id'];$mid=absint($task['snapshot']['media']['id']??0);
  $notes=[];$prefix='review-'.$tid.'-';$person=Celestin_Review_App::full_name($task['person']);
  foreach((array)($task['comments']??[]) as $c){
   if(($c['kind']??'')!=='time'||!in_array($c['admin_action']??'',['accepted','workspace'],true))continue;
   $time=(float)($c['time']??-1);
   if(!is_finite($time)||$time<0||$time>1200)return ['error'=>'Une annotation dépasse la durée prise en charge par le studio.'];
   $key=$prefix.sanitize_key($c['id']??'');if($key===$prefix)continue;
   $body=$person.($c['admin_action']==='workspace'?' · À réfléchir':' · Relecture')."\n".trim((string)($c['comment']??''));
   if(!empty($c['suggestion']))$body.="\nProposition : ".$c['suggestion'];
   if(!empty($c['attachments']))$body.="\nPièces jointes : voir la demande de relecture.";
   $notes[$key]=['key'=>$key,'track'=>'review-'.$tid,'time'=>round($time,3),'comment'=>mb_substr($body,0,9000),'done'=>false];
  }
  if(!$notes)return ['notice'=>'Aucune annotation temporelle retenue : aucun nouveau montage créé.'];
  $source=self::review_source($task);$manual=false;
  if(!$source){
   if($selection==='')return ['error'=>'Choisis le montage correspondant au MP3 relu pour y transférer les annotations.'];
   $match=null;foreach(self::review_montages($d,$task) as $option)if($option['key']===$selection){$match=$option;break;}
   if(!$match||!hash_equals($match['hash'],$selectionHash))return ['error'=>'Le montage sélectionné a changé ou n’existe plus. Recharge la liste.'];
   $studio=(array)($d['audio_studio']??[]);$hist=(array)($studio['history'][$kind]??[]);
   $source=$selection==='current'?(array)($studio[$kind]??[]):(array)($hist[$selection]??[]);
   $manual=true;
  }elseif($selection!=='')return ['error'=>'Le MP3 possède désormais un montage source. Utilise le transfert automatique.'];
  $clean=self::clean(wp_json_encode([$kind=>$source]),false);$project=$clean[$kind]??[];
  if(empty($project['clips'])||count($project['clips'])!==count((array)($source['clips']??[])))return ['error'=>'Une source du montage relu est introuvable. Aucun montage n’a été modifié.'];
  $duration=0;foreach($project['clips'] as $clip)$duration=max($duration,$clip['start']+$clip['length']);
  foreach($notes as $note)if($note['time']>$duration+0.15)return ['error'=>'Un repère dépasse la durée du montage relu.'];
  $studio=(array)($d['audio_studio']??[]);$hist=(array)($studio['history'][$kind]??[]);$current=(array)($studio[$kind]??[]);
  $active=sanitize_key($studio['active'][$kind]??'')?:wp_generate_uuid4();if(isset($hist[$active]))$active=wp_generate_uuid4();
  if($current&&(!empty($current['clips'])||!empty($current['annotations'])||!empty($current['version'])||!empty($current['initialized']))){
   if(count($hist)>=100)return ['error'=>'Limite de 101 montages atteinte. Aucun montage n’a été supprimé.'];
   $hist[$active]=$current;
  }
  if(count($hist)>100)return ['error'=>'Limite de 101 montages atteinte.'];
  $max=absint($project['version']??0);foreach($hist as $entry)$max=max($max,absint($entry['version']??0));
  $mix=static fn($p)=>wp_json_encode([$p['clips']??[],$p['muted']??[]]);
  $previous=[];$previousVersion=0;foreach($hist as $entry){$n=absint($entry['version']??0);if($n>=$previousVersion&&$mix($entry)===$mix($project)&&array_filter((array)($entry['annotations']??[]),static fn($a)=>str_starts_with($a['key']??'','review-'))){$previous=$entry;$previousVersion=$n;}}
  if($previous&&!$manual){$project['annotations']=$previous['annotations'];$project['annotationTracks']=$previous['annotationTracks']??[];}
  $annotationTracks=(array)($project['annotationTracks']??[]);$annotationTracks['review-'.$tid]=['name'=>mb_substr('Annotations de '.$person,0,80),'archived'=>false];$project['annotationTracks']=(object)$annotationTracks;
  $existing=[];foreach((array)($project['annotations']??[]) as $note)if(!str_starts_with($note['key']??'',$prefix))$existing[$note['key']]=$note;
  $all=array_values($existing+$notes);
  if(count($all)>300)return ['error'=>'Plus de 300 annotations sur le montage. Aucun commentaire n’a été perdu.'];
  if($max>=1000000)return ['error'=>'Limite des numéros de montage atteinte.'];
  usort($all,static fn($a,$b)=>$a['time']<=>$b['time']);
  $now=gmdate('Y-m-d\TH:i:s\Z');$project['annotations']=$all;$project['version']=$max+1;$project['title']='Version '.($max+1);$project['description']=mb_substr('Retours de relecture — '.$person.' · '.count($notes).' annotation(s) · export '.($source['title']??'MP3'),0,3000);$project['created']=$now;$project['modified']=$now;
  $studio['history'][$kind]=(object)$hist;$studio['active'][$kind]=wp_generate_uuid4();$studio[$kind]=$project;$d['audio_studio']=$studio;
  return ['version'=>$project['title'],'notice'=>count($notes).' annotation(s) transférée(s) sur la timeline du montage relu.'];
 }
 static function authorize(){
  if(!current_user_can('manage_options')||!current_user_can('upload_files')||!check_ajax_referer('cel_studio','nonce',false))wp_send_json_error(['message'=>'Accès refusé ou session expirée.'],403);
 }
 static function identity(){
  self::authorize();$role=sanitize_key($_POST['role']??'');
  if(!in_array($role,['intro','outro','music'],true))wp_send_json_error(['message'=>'Type inconnu.'],400);
  $id=absint($_POST['id']??0);
  if($id&&!self::asset($id))wp_send_json_error(['message'=>'Fichier audio invalide.'],400);
  $v=(array)get_option(self::OPTION,[]);$v[$role]=$id;update_option(self::OPTION,$v,false);
  wp_send_json_success(self::defaults());
 }
 static function media_export_info($response,$attachment){
  if(current_user_can('manage_options')&&is_array($response)&&strpos((string)$attachment->post_mime_type,'audio/')===0)$response['celestinExport']=self::export_info($attachment->ID);
  return $response;
 }
 static function export_info($id){
  $id=absint($id);$post=$id?get_post($id):null;if(!$post)return ['internal'=>false,'title'=>'','version'=>'','date'=>'','timestamp'=>0];
  $saved=json_decode((string)get_post_meta($id,self::SNAPSHOT,true),true);
  $internal=is_array($saved)&&is_array($saved['project']??null);
  $timestamp=(int)get_post_time('U',true,$post);
  $title=$internal&&$post->post_parent?get_the_title($post->post_parent):get_the_title($post);
  $project=$internal?$saved['project']:[];
  $version=$internal?(absint($project['version']??0)?'Version '.absint($project['version']):($project['title']??'')):'';
  return ['internal'=>$internal,'title'=>$title,'version'=>$version,'date'=>$timestamp?wp_date('d/m/Y à H:i',$timestamp):'','timestamp'=>$timestamp];
 }
 static function has_snapshot($id){
  return $id&&metadata_exists('post',(int)$id,self::SNAPSHOT);
 }
 static function open_version(){
  self::authorize();$story=absint($_POST['story']??0);$id=absint($_POST['id']??0);
  if(!$story||!Celestin_Drafts::get($story)||!current_user_can('edit_post',$story)||!$id||!self::asset($id)||(int)wp_get_post_parent_id($id)!==$story)wp_send_json_error(['message'=>'Version inaccessible.'],403);
  $saved=json_decode((string)get_post_meta($id,self::SNAPSHOT,true),true);
  if(!is_array($saved)||!in_array($saved['kind']??'',['full','summary'],true)||!is_array($saved['project']??null))wp_send_json_error(['message'=>'Ce fichier ne possède pas de montage enregistré.'],404);
  $assets=[];foreach((array)($saved['project']['clips']??[]) as $clip){$asset=self::asset($clip['id']??0);if(!$asset)wp_send_json_error(['message'=>'Une source audio de cette version est introuvable. Le montage actuel est conservé.'],409);$assets[$asset['id']]=$asset;}
  wp_send_json_success(['kind'=>$saved['kind'],'project'=>$saved['project'],'assets'=>$assets]);
 }
 // Staging stays outside the web root, isolated by user and random export ID.
 static function upload_prefix(){
  return rtrim(sys_get_temp_dir(),DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'celestin-export-'.substr(hash_hmac('sha256',(string)get_current_user_id(),wp_salt('nonce')),0,24).'-';
 }
 static function upload_dir(){
  $token=$_POST['job']??'';
  if(!is_string($token)||!preg_match('/^[a-f0-9]{32}$/D',$token))wp_send_json_error(['message'=>'Identifiant d’export invalide.'],400);
  return self::upload_prefix().$token;
 }
 static function remove_upload_dir($dir){
  foreach(['source.part','source.wav','progress.txt'] as $name)if(is_file($dir.'/'.$name))@unlink($dir.'/'.$name);
  @rmdir($dir);
 }
 static function upload_chunk(){
  self::authorize();
  $id=absint($_POST['story']??0);
  if(!$id||!Celestin_Drafts::get($id)||!current_user_can('edit_post',$id))wp_send_json_error(['message'=>'Histoire inaccessible.'],403);
  $dir=self::upload_dir();$offset=filter_var($_POST['offset']??null,FILTER_VALIDATE_INT);$total=filter_var($_POST['total']??null,FILTER_VALIDATE_INT);
  $f=$_FILES['audio']??[];$n=(int)($f['size']??0);
  if($offset===false||$total===false||$offset<0||$total<48||$total>44+1200*176400||$n<1||$n>4*1048576||$offset+$n>$total||($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name']))wp_send_json_error(['message'=>'Morceau audio invalide.'],400);
  if($offset===0&&!is_dir($dir)){
   $dirs=glob(self::upload_prefix().'*',GLOB_ONLYDIR)?:[];
   foreach($dirs as $old)if(filemtime($old)<time()-7200)self::remove_upload_dir($old);
   if(count(glob(self::upload_prefix().'*',GLOB_ONLYDIR)?:[])>=4)wp_send_json_error(['message'=>'Trop d’exports temporaires. Ferme les autres conversions.'],429);
   if(!@mkdir($dir,0700))wp_send_json_error(['message'=>'Impossible de préparer le fichier temporaire.'],500);
  }
  if(!is_dir($dir)||is_file($dir.'/source.wav'))wp_send_json_error(['message'=>'Export temporaire indisponible. Relance l’export.'],409);
  $path=$dir.'/source.part';$out=@fopen($path,'c+b');
  if(!$out)wp_send_json_error(['message'=>'Impossible d’écrire le fichier temporaire.'],500);
  if(!flock($out,LOCK_EX)){fclose($out);wp_send_json_error(['message'=>'Fichier temporaire occupé.'],409);}
  $size=fstat($out)['size'];$written=false;
  if($size===$offset&&fseek($out,$offset)===0){
   $in=@fopen($f['tmp_name'],'rb');
   if($in){$written=stream_copy_to_stream($in,$out,$n);fclose($in);}
   if($written!==$n)ftruncate($out,$offset);
  }
  fflush($out);flock($out,LOCK_UN);fclose($out);
  if($written!==$n)wp_send_json_error(['message'=>'Envoi incomplet. Relance l’export.'],409);
  @touch($dir);
  wp_send_json_success(['received'=>$offset+$n]);
 }
 static function upload_progress(){
  self::authorize();$dir=self::upload_dir();$path=$dir.'/progress.txt';
  $seconds=0;
  if(is_file($path)){
   $content=@file_get_contents($path);
   if(is_string($content)&&preg_match_all('/^out_time_us=(\d+)$/m',$content,$matches))$seconds=(float)end($matches[1])/1000000;
  }
  wp_send_json_success(['seconds'=>$seconds]);
 }
 static function upload_discard(){
  self::authorize();$dir=self::upload_dir();
  // Never remove files of an encoding request already in progress.
  if(is_dir($dir)&&!is_file($dir.'/source.wav'))self::remove_upload_dir($dir);
  wp_send_json_success([]);
 }
 static function upload(){
  self::authorize();$id=absint($_POST['story']??0);
  if(!$id||!Celestin_Drafts::get($id)||!current_user_can('edit_post',$id))wp_send_json_error(['message'=>'Enregistre d’abord l’histoire.'],400);
  $kind=sanitize_key($_POST['kind']??'');
  $chunked=isset($_POST['job']);$dir=null;
  if(!in_array($kind,['full','summary'],true)||(!$chunked&&empty($_FILES['audio']['tmp_name'])))wp_send_json_error(['message'=>'Export invalide.'],400);
  $raw=isset($_POST['montage'])&&is_string($_POST['montage'])?wp_unslash($_POST['montage']):'';
  if(strlen($raw)>4000000)wp_send_json_error(['message'=>'Montage trop volumineux.'],400);
  $submitted=json_decode($raw,true);
  $clean=is_array($submitted)?self::clean(wp_json_encode([$kind=>$submitted]),false):null;
  $snapshot=$clean[$kind]??null;
  if(!$snapshot||empty($snapshot['clips'])||count($snapshot['clips'])!==count((array)($submitted['clips']??[]))||count($snapshot['annotations'])!==count((array)($submitted['annotations']??[])))wp_send_json_error(['message'=>'Le montage contient une source ou une annotation invalide. Aucun export créé.'],400);
  if(empty($snapshot['version']))wp_send_json_error(['message'=>'Numéro de version invalide. Recharge la page du montage.'],400);
  $snapshot['title']='Version '.$snapshot['version'];
  $required=$kind==='full'?['intro','title','voice','outro','music']:['voice','music'];
  $roles=[];foreach($snapshot['clips'] as $c)if($c['length']>0)$roles[]=$c['role'];
  if(array_diff($required,$roles))wp_send_json_error(['message'=>'Des sources obligatoires sont manquantes.'],400);
  if($chunked){
   $dir=self::upload_dir();$part=$dir.'/source.part';$source=$dir.'/source.wav';
   $total=filter_var($_POST['total']??null,FILTER_VALIDATE_INT);
   $lock=is_file($part)?@fopen($part,'r+b'):false;
   if(!$lock)wp_send_json_error(['message'=>'Mixage temporaire introuvable. Relance l’export.'],400);
   if(!flock($lock,LOCK_EX)){fclose($lock);wp_send_json_error(['message'=>'Mixage temporaire occupé.'],409);}
   $size=fstat($lock)['size'];
   $ready=$total!==false&&$total===$size&&$size>=48&&$size<=44+1200*176400&&!is_file($source)&&@rename($part,$source);
   flock($lock,LOCK_UN);fclose($lock);
   if(!$ready)wp_send_json_error(['message'=>'Mixage incomplet ou déjà en cours.'],409);
   @touch($dir);
   register_shutdown_function(static function()use($dir){self::remove_upload_dir($dir);});
   $f=['tmp_name'=>$source,'size'=>$size];
  }else{
   $f=$_FILES['audio'];
   if(($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name'])||(int)$f['size']>wp_max_upload_size()||(int)$f['size']<48)wp_send_json_error(['message'=>'Fichier source invalide ou trop volumineux.'],400);
  }
  // Accept only the fixed PCM format generated by our browser mixer.
  $header=file_get_contents($f['tmp_name'],false,null,0,44);
  if(!is_string($header)||strlen($header)!==44||substr($header,0,4)!=='RIFF'||substr($header,8,8)!=='WAVEfmt '||substr($header,36,4)!=='data')wp_send_json_error(['message'=>'Source PCM invalide.'],400);
  $pcm=unpack('Vfmt/vformat/vchannels/Vrate/Vbyte_rate/valign/vbits',substr($header,16,20));
  $size=unpack('Vsize',substr($header,40,4))['size'];
  if($pcm['fmt']!==16||$pcm['format']!==1||$pcm['channels']!==2||$pcm['rate']!==44100||$pcm['byte_rate']!==176400||$pcm['align']!==4||$pcm['bits']!==16||$size!==(int)$f['size']-44||$size%4!==0||$size>1200*176400)wp_send_json_error(['message'=>'Format PCM non pris en charge.'],400);
  if(!is_executable('/usr/bin/ffmpeg')||!function_exists('proc_open'))wp_send_json_error(['message'=>'Encodeur MP3 indisponible sur le serveur.'],503);
  require_once ABSPATH.'wp-admin/includes/file.php';
  require_once ABSPATH.'wp-admin/includes/media.php';
  require_once ABSPATH.'wp-admin/includes/image.php';
  $tmp=wp_tempnam('celestin-mix.mp3');
  if(!$tmp)wp_send_json_error(['message'=>'Impossible de créer le fichier temporaire.'],500);
  $cmd=['/usr/bin/timeout','180','/usr/bin/ffmpeg','-nostdin','-hide_banner','-loglevel','error','-y','-protocol_whitelist','file,pipe'];
  if($dir!==null)$cmd=array_merge($cmd,['-progress',$dir.'/progress.txt','-stats_period','0.5','-nostats']);
  $cmd=array_merge($cmd,['-f','wav','-i',$f['tmp_name'],'-vn','-map_metadata','-1','-c:a','libmp3lame','-b:a','160k','-ar','44100','-ac','2','-f','mp3',$tmp]);
  $process=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes);
  $exit=is_resource($process)?proc_close($process):-1;
  clearstatcache(true,$tmp);
  if($exit!==0||!is_file($tmp)||filesize($tmp)<128){@unlink($tmp);wp_send_json_error(['message'=>'La conversion MP3 a échoué. Le montage reste enregistré.'],500);}
  $name=($kind==='summary'?'Résumé':'Histoire montée').' — '.get_the_title($id).' — '.current_time('Y-m-d H:i:s');
  $filename=sanitize_title(get_the_title($id))?:'celestin';
  $mid=media_handle_sideload(['name'=>$filename.'-'.$kind.'-'.wp_generate_password(8,false,false).'.mp3','tmp_name'=>$tmp],$id,$name,['post_title'=>$name]);
  if(is_wp_error($mid)){@unlink($tmp);wp_send_json_error(['message'=>$mid->get_error_message()],400);}
  $record=wp_json_encode(['kind'=>$kind,'project'=>$snapshot,'created'=>current_time('mysql')]);
  if(!$record||!add_post_meta($mid,self::SNAPSHOT,wp_slash($record),true)){wp_delete_attachment($mid,true);wp_send_json_error(['message'=>'Impossible d’enregistrer le montage associé. L’export n’a pas été conservé.'],500);}
  wp_send_json_success(array_merge(self::asset($mid),['hasMontage'=>true,'exportInfo'=>self::export_info($mid)]));
 }
 static function render($d){
  $projects=$d['audio_studio']??[];$assets=[];
  foreach(['full','summary'] as $kind){$entries=array_merge([$projects[$kind]??[]],array_values((array)($projects['history'][$kind]??[])));foreach($entries as $p)foreach((array)($p['clips']??[]) as $c){$asset=self::asset($c['id']??0);if($asset)$assets[$asset['id']]=$asset;}}
  $exports=[];foreach((array)($d['audio_files']??[]) as $file){$mid=absint($file['id']??0);if(!$mid||!self::has_snapshot($mid))continue;$saved=json_decode((string)get_post_meta($mid,self::SNAPSHOT,true),true);if(is_array($saved['project']??null)&&in_array($saved['kind']??'',['full','summary'],true)){$p=$saved['project'];$exports[$mid]=['kind'=>$saved['kind'],'project'=>['version'=>$p['version']??0,'clips'=>$p['clips']??[],'muted'=>$p['muted']??[]],'timestamp'=>(int)get_post_time('U',true,$mid)];}}
  $cfg=['projects'=>$projects,'exports'=>$exports,'assets'=>$assets,'defaults'=>self::defaults(),'nonce'=>wp_create_nonce('cel_studio'),'maxUpload'=>wp_max_upload_size()];
  echo '<div id="cel-audio-studio" data-config="'.esc_attr(wp_json_encode($cfg)).'"><input type="hidden" name="audio_studio_json" value="'.esc_attr(wp_json_encode($projects)).'"><div class="cs-app"></div></div>';
  echo '<style>
  .cel-drafts #cel-audio-setup{display:none}
  .cel-drafts .draft-audio-header.is-montage-section .draft-heading{display:grid!important;grid-template-columns:minmax(0,3fr) minmax(0,2fr)!important;gap:18px;align-items:start;margin:0 0 12px}
  .cel-drafts .draft-audio-header.is-montage-section .draft-title-field{display:block!important;min-width:0}
  .cel-drafts .draft-audio-header.is-montage-section .draft-title-field > :not(#cel-audio-setup){display:none!important}
  .cel-drafts .draft-audio-header.is-montage-section #cel-audio-setup{display:block;width:100%;min-width:0;box-sizing:border-box;--cs-ink:#513727;--cs-border:#e6d9cd}
  .cel-drafts .draft-audio-header.is-montage-section #cel-audio-progress-fields{display:block!important;width:100%;max-width:none;min-width:0;box-sizing:border-box}
  .cel-drafts .draft-audio-header.is-montage-section #cel-audio-progress-fields .draft-workflow-grid{grid-template-columns:minmax(0,1fr)}
  .cel-drafts .draft-audio-header.is-montage-section #cel-audio-setup .cs-source .button{min-height:29px;padding:0!important;line-height:1}
  .cel-drafts #cel-audio-studio:fullscreen > #cel-audio-setup{display:block!important}
  @media(max-width:1100px){.cel-drafts .draft-audio-header.is-montage-section .draft-heading{grid-template-columns:minmax(0,1fr)!important}}
  .cel-drafts .draft-audio-header.is-montage-section > #draft-section-montage:not([hidden]){display:block!important;width:100%!important;max-width:none!important;margin:0!important;padding:0!important;border:0!important;box-shadow:none!important}
  .cel-drafts .draft-audio-header.is-montage-section #cel-audio-studio .cs-scroll{width:100%;box-sizing:border-box}
  .cel-drafts #draft-section-montage{width:100%;max-width:100%;min-width:0;box-sizing:border-box;margin:0;padding:0}
  #cel-audio-studio,#cel-audio-studio .cs-app{width:100%;max-width:100%;min-width:0;box-sizing:border-box}
  #cel-audio-studio{--cs-accent:#E89550;--cs-ink:#513727;--cs-border:#e6d9cd;color:var(--cs-ink)}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-card{background:#fff;border:1px solid var(--cs-border);border-radius:12px;padding:10px;margin:8px 0;min-width:0}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-row{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin:6px 0}:is(#cel-audio-studio,#cel-audio-setup) .cs-row>.button{min-height:32px;height:auto;line-height:1.2;padding:6px 10px!important}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-row>.cs-icon-button{display:inline-flex;align-items:center;justify-content:center;gap:4px;min-width:32px;width:auto;height:32px;min-height:32px;padding:0 6px!important;flex:0 0 auto;line-height:1;border-radius:6px}
  #cel-audio-studio .cs-icon-button svg{display:block;flex:0 0 18px;pointer-events:none}
  #cel-audio-studio .cs-toolbar{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,max-content) minmax(0,1fr);align-items:center;gap:8px;width:100%;box-sizing:border-box;margin:6px 0}
  #cel-audio-setup .cs-project-bar,#cel-audio-studio .cs-project-bar{display:flex;align-items:end;gap:8px;flex-wrap:wrap;margin:8px 0}
  .cs-project-bar label{flex:1;min-width:145px;font-size:12px;font-weight:600}
  .cs-project-number{flex:1;min-width:120px;display:flex;flex-direction:column;gap:4px;align-self:stretch;justify-content:center}.cs-project-number small{font-size:12px;color:#786352;font-weight:600}.cs-project-number .cs-project-title{font-size:22px;line-height:1.3;color:#513727}
  .cs-project-bar input,.cs-project-bar select,.cs-project-bar textarea{display:block;width:100%;margin-top:4px;box-sizing:border-box}
  .cs-project-bar .cs-project-description{flex:1 0 100%;min-width:0}.cs-project-description textarea{resize:vertical;min-height:48px}
  .cs-project-dates{flex:1 0 100%;display:flex;gap:14px;flex-wrap:wrap;color:#786352;font-size:11px}
  #cel-audio-studio .cs-export-history{position:relative;align-self:flex-start;flex:0 0 auto}
  #cel-audio-studio .cs-sources-blocked .cs-export-history{margin-left:auto}
  #cel-audio-studio .cs-export-count{display:inline-flex;align-items:center;gap:6px;min-height:32px;padding:5px 9px!important;border-radius:8px;list-style:none;white-space:nowrap;cursor:pointer;font-size:12px;line-height:1.2}
  #cel-audio-studio .cs-export-count::-webkit-details-marker{display:none}
  #cel-audio-studio .cs-export-count::after{content:"▾"}
  #cel-audio-studio .cs-export-history[open]>.cs-export-count::after{content:"▴"}
  #cel-audio-studio .cs-export-list{position:absolute;z-index:20;top:calc(100% + 5px);right:0;width:min(380px,calc(100vw - 64px));max-height:270px;overflow:auto;box-sizing:border-box;padding:6px 8px;background:#fff;border:1px solid var(--cs-border);border-radius:8px;box-shadow:0 4px 12px rgba(81,55,39,.14)}
  #cel-audio-studio .cs-export-list>p{margin:5px}
  .cs-export-version .cs-export-description{flex:1 0 100%;white-space:pre-wrap;overflow-wrap:anywhere;color:#786352;font-size:12px}
  .cs-export-version{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:6px;border-bottom:1px solid #e6d9cd}
  .cs-export-version>span{flex:1;min-width:0;overflow-wrap:anywhere}
  .cs-export-version:last-child{border-bottom:0}
  .draft-audio-archive{margin:8px 0;padding:8px;border:1px solid #e6d9cd;border-radius:8px}
  .draft-audio-archive>summary{cursor:pointer;font-weight:600}
  .draft-audio-archive-label:not([hidden]){font-size:11px;color:#786352;background:#f1ece6;padding:2px 6px;border-radius:10px}
  #cel-audio-studio .cs-toolbar-controls{grid-column:2;display:flex;justify-content:center;gap:5px;margin:0;min-width:0}
  #cel-audio-studio .cs-toolbar .cs-export-box{grid-column:3;justify-self:stretch;display:flex;align-items:center;justify-content:flex-end;gap:8px;min-width:0;flex-wrap:wrap}
  #cel-audio-studio .cs-toolbar button.cs-export.button-primary{white-space:nowrap;min-height:32px;padding:6px 12px!important;background:#E89550!important;border:1px solid #E89550!important;border-radius:8px;color:#fff!important;font-weight:600;box-shadow:none!important}
  #cel-audio-studio .cs-toolbar button.cs-export.button-primary:hover:not(:disabled){box-shadow:inset 0 0 0 2px #ffffff55!important}
  :is(#cel-audio-studio,#cel-audio-setup) button.cs-new-montage.button-primary{background:#E89550!important;border-color:#E89550!important;color:#fff!important;font-weight:600}
  #cel-audio-studio .cs-toolbar-left{grid-column:1;grid-row:1;display:flex;align-items:center;justify-content:flex-start;gap:5px;flex-wrap:wrap;min-width:0}
  #cel-audio-studio .cs-toolbar-left .cs-labeled-tool{display:inline-flex;align-items:center;gap:5px;min-height:28px;padding:3px 7px!important;font-size:12px;line-height:1.2;white-space:nowrap;border-radius:6px}
  #cel-audio-studio .cs-labeled-tool svg{flex:0 0 16px;width:16px;height:16px;pointer-events:none}
  #cel-audio-studio .cs-media-menu{position:relative}
  #cel-audio-studio .cs-media-menu summary{list-style:none;cursor:pointer}
  #cel-audio-studio .cs-media-menu summary::-webkit-details-marker{display:none}
  #cel-audio-studio .cs-media-menu summary::after{content:"▾";margin-left:2px}
  #cel-audio-studio .cs-media-menu[open] summary::after{content:"▴"}
  #cel-audio-studio .cs-media-menu summary:focus-visible{outline:2px solid #E89550;outline-offset:1px}
  #cel-audio-studio .cs-media-menu summary[aria-disabled=true]{opacity:.6;cursor:default}
  #cel-audio-studio .cs-media-actions{position:absolute;z-index:20;top:calc(100% + 4px);left:0;display:grid;gap:2px;min-width:max-content;padding:4px;background:#fff;border:1px solid var(--cs-border);border-radius:8px;box-shadow:0 4px 12px rgba(81,55,39,.14)}
  #cel-audio-studio .cs-media-actions .button{justify-content:flex-start;border-color:transparent!important;background:#fff!important}
  #cel-audio-studio .cs-media-actions .button:hover:not(:disabled){background:#E895501a!important}

  #cel-audio-studio .cs-export-stack{display:flex;flex-direction:column;align-items:center;gap:3px;flex:0 0 auto}
  #cel-audio-studio .cs-export-freshness{font-size:10px;font-weight:600;line-height:1.2;white-space:nowrap;color:#a02f2f}
  #cel-audio-studio .cs-export-freshness[data-current=true]{color:#26723c}
  #cel-audio-studio .cs-export-status{font-size:11px;line-height:1.35;max-width:220px;padding:5px 7px;border-radius:5px;overflow-wrap:anywhere}
  #cel-audio-studio .cs-export-status[hidden]{display:none!important}
  #cel-audio-studio .cs-export-progress{display:block;width:100%;height:7px;margin-top:5px;accent-color:#e6a14e}
  #cel-audio-studio .cs-export-status[data-tone=green]{color:#26723c;background:#edf5eb;border:1px solid #a9c7af}
  #cel-audio-studio .cs-export-status[data-tone=red]{color:#a02f2f;background:#fbe9e7;border:1px solid #edc7c3}
  #cel-audio-studio .cs-export-status[data-tone=pending]{color:#94623e;background:#fff0d9;border:1px solid #e8c99e}
  @media(max-width:1250px){#cel-audio-studio .cs-toolbar{grid-template-columns:minmax(0,1fr) auto}#cel-audio-studio .cs-toolbar-left{grid-column:1;grid-row:1}#cel-audio-studio .cs-toolbar-controls{grid-column:1/-1;grid-row:2}#cel-audio-studio .cs-toolbar .cs-export-box{grid-column:2;grid-row:1}}
  @media(max-width:700px){#cel-audio-studio .cs-toolbar{grid-template-columns:minmax(0,1fr)}#cel-audio-studio .cs-toolbar .cs-export-box{grid-column:1;grid-row:3}}
  #cel-audio-studio .cs-precision{justify-content:center!important;width:100%;box-sizing:border-box}
  #cel-audio-studio .cs-toolbar .cs-time{margin:0 6px}
  #cel-audio-studio .cs-time{font-variant-numeric:tabular-nums;display:inline-flex;align-items:center;justify-content:center;min-width:19ch;white-space:nowrap;flex-shrink:0;font-weight:600;gap:3px}
  #cel-audio-studio .cs-time .cs-time-current{background:transparent!important;border:1px solid transparent!important;box-shadow:none!important;color:inherit!important;font:inherit;min-width:9ch;height:30px;min-height:30px;padding:0 3px!important;line-height:28px;text-align:right;cursor:text;border-radius:4px}
  #cel-audio-studio .cs-time .cs-time-current:hover,#cel-audio-studio .cs-time .cs-time-current:focus-visible{border-color:#d6b69b!important;background:#fff7eb!important}
  #cel-audio-studio .cs-time .cs-time-edit{width:9ch;min-width:9ch;box-sizing:content-box;height:28px;min-height:28px;padding:0 3px!important;text-align:right;font:inherit;line-height:28px;margin:0;border:1px solid #d6b69b;border-radius:4px}
  #cel-audio-studio .cs-time .cs-time-edit[aria-invalid=true]{border-color:#b43c3c!important}
  #cel-audio-studio .cs-time-total{white-space:pre}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-row h3{margin:0 auto 0 0}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-montage-tabs{justify-content:flex-start!important;margin:0 0 12px!important;gap:6px}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-montage-heading{margin:0 0 8px!important;text-align:left}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-sources-header{display:flex;align-items:center;justify-content:space-between;gap:8px}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-sources-summary{display:flex;align-items:center;gap:6px;flex-wrap:wrap;min-width:0;min-height:28px;padding:3px 8px!important;border:1px solid transparent!important;border-radius:8px;background:transparent!important;box-shadow:none!important;color:#292929!important;cursor:pointer;font-size:13px;text-align:left}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-sources-summary::before{content:"▸"}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-sources-summary[aria-expanded=true]::before{content:"▾"}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-add-source{flex:0 1 auto;min-height:29px;padding:4px 8px!important;white-space:normal;line-height:1.2}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-sources-warning{display:inline-block;padding:1px 9px;border-radius:20px;font-size:11px;line-height:18px;color:#a02f2f;background:#fbe9e7;border:1px solid #edc7c3}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-sources-valid{display:inline-block;padding:1px 9px;border-radius:20px;font-size:11px;line-height:18px;color:#26723c;background:#edf5eb;border:1px solid #a9c7af}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-project-title[aria-invalid=true]{border:1px solid #b43c3c!important;box-shadow:0 0 0 1px #b43c3c22!important}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-project-title[aria-invalid=false]{border:1px solid #47915c!important}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-title-warning{color:#a02f2f;font-size:10px;font-weight:600}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-title-warning[hidden]{display:none!important}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-sources-list:not([hidden]){margin-top:8px}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source-name{box-sizing:border-box;width:100%;min-width:0;max-width:100%;margin:0;font-size:inherit;font-weight:600;line-height:1.35;padding:4px 3px}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source[data-missing=true]{background:#fff5f2;border-radius:6px}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source[data-missing=true] span{color:#a02f2f;font-weight:600}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-sources-blocked{background:#fffaf4;border:1px dashed #e2c7af;color:var(--cs-ink)}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-sources-blocked p{margin:6px 0}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source{display:grid;grid-template-columns:29px minmax(72px,140px) 17px minmax(0,1fr) repeat(3,29px);align-items:center;gap:6px;padding:6px;border-bottom:1px solid #f1e7de}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source strong{min-width:0;overflow-wrap:anywhere}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source .cs-source-filename{min-width:0;overflow-wrap:anywhere}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source .cs-source-state-empty{visibility:hidden}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source>.cs-source-tool{justify-self:center}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source>.cs-source-tool:first-child::after{right:auto;left:0}
  @media(max-width:480px){
   :is(#cel-audio-studio,#cel-audio-setup) .cs-source{grid-template-columns:29px minmax(0,1fr) 17px repeat(3,29px);gap:4px}
   :is(#cel-audio-studio,#cel-audio-setup) .cs-source>.cs-source-filename{grid-column:2/-1;grid-row:2}
   :is(#cel-audio-studio,#cel-audio-setup) .cs-source>.cs-source-tool:nth-child(5){grid-column:4;grid-row:1}
   :is(#cel-audio-studio,#cel-audio-setup) .cs-source>.cs-source-tool:nth-child(6){grid-column:5;grid-row:1}
   :is(#cel-audio-studio,#cel-audio-setup) .cs-source>.cs-source-tool:nth-child(7){grid-column:6;grid-row:1}
  }
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source .cs-source-state{display:inline-flex;align-items:center;justify-content:center;flex:0 0 17px;width:17px;height:17px;border-radius:50%;font-weight:700;font-size:11px;color:#a02f2f;background:#fbe9e7}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source[data-missing=false] .cs-source-state{color:#26723c;background:#e2efdf}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source[data-missing=false]{background:#f4f9f2;border-radius:6px}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source-tool{position:relative;display:inline-flex;flex:0 0 auto;color:inherit;font-weight:400}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source-tool>.button{display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;width:29px;height:29px;min-width:29px;min-height:29px;padding:0!important;border-radius:7px;line-height:1}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source-tool>.button svg{display:block;width:16px;height:16px;pointer-events:none}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source-tool[data-tip]:is(:hover,:focus-within)::after{content:attr(data-tip);position:absolute;z-index:40;right:0;bottom:calc(100% + 6px);max-width:210px;width:max-content;padding:6px 9px;border:1px solid #e6d9cd;border-radius:8px;background:#fff;color:#513727;font-size:11px;font-weight:500;line-height:1.35;white-space:normal;box-shadow:0 3px 10px #51372720;pointer-events:none}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-source-tool>.button[aria-pressed=true]{color:#75421f!important;background:#f5e1cb!important}
  #cel-audio-studio .cs-scroll{overflow:auto;max-width:100%;border:1px solid var(--cs-border);border-radius:8px;background:#fffaf4}
  #cel-audio-studio .cs-timeline{position:relative;min-width:100%;user-select:none;touch-action:pan-x pan-y}
  #cel-audio-studio .cs-track{height:48px;position:relative;border-bottom:1px solid #e8ded3;background:repeating-linear-gradient(90deg,transparent 0,transparent calc(var(--tick) - 1px),#eddfd3 calc(var(--tick) - 1px),#eddfd3 var(--tick));background-position:112px 0}
  #cel-audio-studio .cs-label{position:sticky;left:0;z-index:3;width:112px;height:100%;display:flex;gap:4px;align-items:center;padding:0 6px;box-sizing:border-box;background:#faf0e4;font-size:12px;font-weight:600;box-shadow:5px 0 9px -5px rgba(81,55,39,.32);border-right:1px solid #e6d9cd}
  #cel-audio-studio .cs-notes-track{height:32px;background:#fff7eb}
  #cel-audio-studio .cs-annotation-label{display:flex;align-items:center;gap:3px;padding:2px 3px;font-size:10px;overflow:hidden}#cel-audio-studio .cs-annotation-name{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}#cel-audio-studio .cs-annotation-count{font-size:10px;font-weight:650;white-space:nowrap;color:#a02f2f}#cel-audio-studio .cs-annotation-count[data-complete=true]{color:#327144}#cel-audio-studio .cs-annotation-label button{padding:0 2px!important;min-height:20px;line-height:18px;font-size:12px}#cel-audio-studio .cs-annotation-history{width:min(580px,94vw);max-height:80vh;overflow:auto}#cel-audio-studio .cs-annotation-archive-group{border-bottom:1px solid #e6d9cd;padding:10px 0}#cel-audio-studio .cs-archive-note{padding:6px 0;font-size:12px}#cel-audio-studio .cs-archive-note p{white-space:pre-wrap;margin:3px 0}
  #cel-audio-studio .cs-note-marker{position:absolute;top:2px;transform:translateX(-50%);z-index:2;min-height:23px;height:23px;width:23px;padding:0;line-height:21px;border:1px solid #cb7777;border-radius:5px;background:#f8e0de;color:#a02f2f;cursor:pointer;font-size:15px}
  #cel-audio-studio .cs-note-popover{position:fixed;z-index:100100;box-sizing:border-box;width:max-content;max-width:min(310px,calc(100vw - 16px));background:#fffaf4;border:1px solid #e3c9b3;border-radius:9px;padding:10px 12px;color:#513727;box-shadow:0 6px 20px #39251626;font-size:12px;line-height:1.45;text-align:left}
  #cel-audio-studio .cs-note-popover[data-pinned=false]{pointer-events:none}
  #cel-audio-studio .cs-note-popover-head{display:flex;align-items:center;justify-content:space-between;gap:14px;margin-bottom:6px}
  #cel-audio-studio .cs-note-pending{color:#94623e;font-size:10px}
  #cel-audio-studio .cs-note-done{color:#327144;font-size:10px;font-weight:600}
  #cel-audio-studio .cs-note-comment{white-space:pre-wrap;overflow-wrap:anywhere;max-height:180px;overflow:auto}
  #cel-audio-studio .cs-note-hint{display:block;color:#8b7767;margin-top:8px;font-size:10px}
  #cel-audio-studio .cs-note-actions{display:flex;align-items:center;justify-content:flex-end;gap:5px}
  #cel-audio-studio .cs-note-popover .cs-note-actions{margin-top:9px;padding-top:8px;border-top:1px solid var(--cs-border)}
  #cel-audio-studio .cs-note-actions .cs-icon-button{display:inline-flex;align-items:center;justify-content:center;min-height:28px;height:28px;min-width:28px;padding:0 4px!important;line-height:1;border-radius:5px}
  #cel-audio-studio .cs-note-actions .cs-icon-button svg{width:15px;height:15px}
  #cel-audio-studio .cs-note-actions .cs-note-resolve{color:#26723c!important;border-color:#a9c7af;background:#edf5eb}
  #cel-audio-studio .cs-note-actions .cs-note-resolve[data-done=true]{color:#94623e!important;background:#fffaf4;border-color:#e3c9b3}
  #cel-audio-studio .cs-note-dialog textarea{display:block;box-sizing:border-box;width:100%;margin:7px 0 12px;min-height:90px}
  #cel-audio-studio .cs-note-marker[data-done=true]{background:#e8eee1;color:#36532e;border-color:#94a785}
  #cel-audio-studio .cs-note-editor{padding:14px;background:#fff7eb;border:1px solid var(--cs-border);border-radius:8px;margin:8px 0}
  #cel-audio-studio .cs-note-editor textarea{display:block;width:100%;margin:8px 0;min-height:75px}
  #cel-audio-studio .cs-track-name{flex:1;min-width:0;font-size:11px;line-height:1.15;overflow-wrap:anywhere}#cel-audio-studio .cs-label .cs-track-action{flex:0 0 22px;width:22px;min-width:0;min-height:24px;height:24px;padding:0!important;line-height:22px;font-size:13px;border-radius:4px}#cel-audio-studio .cs-track-remove:hover{color:#a12727;border-color:#a12727}
  #cel-audio-studio .cs-track-label{flex-direction:column;justify-content:center;align-items:flex-start;gap:2px}
  #cel-audio-studio .cs-context-menu{position:fixed;z-index:100200;background:#fffaf4;border:1px solid #e6d9cd;border-radius:8px;box-shadow:0 6px 20px #39251630;padding:5px;max-width:calc(100vw - 16px)}
  #cel-audio-studio .cs-context-menu button{display:block;width:100%;text-align:left;padding:7px 10px!important}
  #cel-audio-studio .cs-rename-dialog.cs-library-dialog{width:min(720px,92vw);max-width:92vw;max-height:85vh;overflow:auto}#cel-audio-studio .cs-rename-dialog.cs-library-picker{width:min(900px,94vw);max-width:94vw}
  #cel-audio-studio .cs-library-dialog input,#cel-audio-studio .cs-library-dialog select{width:100%;margin:4px 0 8px;box-sizing:border-box}
  #cel-audio-studio .cs-library-list{display:flex;flex-direction:column;gap:6px;max-height:50vh;overflow:auto;margin:8px 0}
  #cel-audio-studio .cs-library-item{display:grid;grid-template-columns:36px minmax(0,1fr) auto auto;align-items:center;gap:10px;border:1px solid #e6d9cd;border-radius:7px;padding:8px;background:#fff}#cel-audio-studio .cs-library-item .button{white-space:nowrap;min-height:32px}#cel-audio-studio .cs-library-item .cs-library-info{min-width:0}#cel-audio-studio .cs-library-picker .cs-library-message:empty{display:none}@media(max-width:540px){#cel-audio-studio .cs-library-item{grid-template-columns:32px minmax(0,1fr) auto;gap:6px}#cel-audio-studio .cs-library-item .cs-library-info{grid-column:2/4}#cel-audio-studio .cs-library-item .cs-library-add{grid-column:3}}
  #cel-audio-studio .cs-library-info{flex:1;min-width:140px;overflow-wrap:anywhere}
  #cel-audio-studio .cs-library-info small{display:block;color:#786352}
  #cel-audio-studio .cs-library-message{font-size:12px;color:#94623e;min-height:18px}
  #cel-audio-studio .cs-track-heading{display:flex;align-items:center;gap:4px;width:100%;min-width:0}
  #cel-audio-studio .cs-track-label .cs-track-name{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;line-height:13px}
  #cel-audio-studio .cs-track-count{flex:0 0 auto;min-width:17px;padding:0 4px;box-sizing:border-box;border-radius:8px;background:#e9d8c6;color:#75421f;font-size:10px;font-weight:600;line-height:14px;text-align:center;font-variant-numeric:tabular-nums}
  #cel-audio-studio .cs-track-actions{display:flex;align-items:center;gap:3px}
  #cel-audio-studio .cs-track-actions .cs-track-action{height:20px;min-height:20px;line-height:18px;display:inline-flex;align-items:center;justify-content:center;padding:0!important}
  #cel-audio-studio .cs-track-actions .cs-track-action svg{width:13px;height:13px;flex:0 0 13px}
  #cel-audio-studio .cs-rename-dialog{border:1px solid var(--cs-border);border-radius:12px;padding:20px;width:min(380px,90vw);box-sizing:border-box;color:var(--cs-ink);background:#fffaf4;box-shadow:0 12px 40px #39251630}
  #cel-audio-studio :is(.cs-annotation-menu,.cs-annotation-name-dialog,.cs-note-dialog){width:min(560px,calc(100vw - 32px));max-width:calc(100vw - 32px);padding:24px}
  #cel-audio-studio .cs-annotation-menu h3{margin:0 0 6px;font-size:19px;overflow-wrap:anywhere}
  #cel-audio-studio .cs-annotation-menu-progress{margin:0 0 18px;font-size:13px;color:#84674e}
  #cel-audio-studio .cs-annotation-menu-actions{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
  #cel-audio-studio .cs-annotation-menu-actions .button{width:100%;height:auto;min-height:44px;white-space:normal;text-align:center;line-height:1.35;padding:9px 12px!important}
  #cel-audio-studio .cs-annotation-menu-footer{display:flex;justify-content:flex-end;margin-top:18px;padding-top:12px;border-top:1px solid var(--cs-border)}
  #cel-audio-studio .cs-note-dialog :is(select,textarea){display:block;width:100%;box-sizing:border-box;margin:6px 0 14px}
  @media(max-width:480px){#cel-audio-studio .cs-annotation-menu-actions{grid-template-columns:1fr}#cel-audio-studio :is(.cs-annotation-menu,.cs-annotation-name-dialog,.cs-note-dialog){padding:16px}}
  #cel-audio-studio .cs-rename-dialog::backdrop{background:#39251655}
  #cel-audio-studio .cs-rename-dialog h3{margin:0 0 14px}
  #cel-audio-studio .cs-rename-dialog label{display:block}
  #cel-audio-studio .cs-rename-dialog input{display:block;width:100%;margin:6px 0 12px}
  #cel-audio-studio .cs-rename-dialog .cs-row{justify-content:flex-end}
  #cel-audio-studio .cs-ruler{height:26px;position:relative;cursor:crosshair;touch-action:none}
  #cel-audio-studio .cs-tick{position:absolute;top:3px;font-size:10px;white-space:nowrap}
  #cel-audio-studio .cs-clip{position:absolute;top:4px;height:40px;border:1px solid #b97641;border-radius:6px;background:#E89550;color:#392516;overflow:hidden;text-align:left;cursor:default;touch-action:none;box-sizing:border-box;padding:4px 9px;font-size:11px;white-space:nowrap}
  #cel-audio-studio button.cs-clip{display:block!important;min-height:0!important;height:40px!important;padding:0!important;line-height:normal!important} #cel-audio-studio button.cs-clip .cs-clip-name{position:absolute!important;display:block!important;top:0!important;left:0;right:0;height:14px;box-sizing:border-box;padding:0 9px;font-size:10px;font-weight:600;line-height:14px!important;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;pointer-events:none;background:rgba(255,255,255,.22);z-index:1}
  #cel-audio-studio .cs-link-badge{position:absolute;right:9px;bottom:2px;z-index:2;display:grid;place-items:center;width:17px;height:17px;background:#fff9f0;color:#633419;border-radius:4px;pointer-events:none}#cel-audio-studio .cs-clip[data-link-highlight=true]{box-shadow:inset 0 0 0 2px #633419}#cel-audio-studio .cs-edge{z-index:2}
  #cel-audio-studio .cs-clip[data-role=effect]{background:#F5C06A}#cel-audio-studio .cs-clip[data-role=music]{background:#bca18a}
  #cel-audio-studio .cs-track.cs-drop-target{background-color:#E8955026;box-shadow:inset 0 0 0 1px #E89550}
  #cel-audio-studio .cs-track.cs-drop-target .cs-label{background:#f8dfc7}
  #cel-audio-studio button.cs-clip.cs-dragging{z-index:10!important;cursor:default!important;opacity:.85;box-shadow:0 3px 10px #39251630;outline:1px solid #8c542e}
  #cel-audio-studio .cs-clip[aria-selected=true]{outline:2px solid #744323;z-index:2}#cel-audio-studio .cs-clip[data-muted=true]{opacity:.45}
  #cel-audio-studio .cs-edge{position:absolute;top:0;bottom:0;width:8px;cursor:ew-resize;background:#ffffff55}#cel-audio-studio .cs-edge:first-child{left:0}#cel-audio-studio .cs-edge:last-child{right:0}
  #cel-audio-studio button.cs-clip .cs-wave{position:absolute!important;display:block;left:0;top:auto!important;bottom:0!important;height:24px!important;max-height:24px;pointer-events:none}#cel-audio-studio .cs-wave[hidden]{display:none}
  #cel-audio-studio .cs-playhead{position:absolute;top:0;bottom:0;width:2px;background:#9c4a24;z-index:3;pointer-events:none}.cs-playhead-handle{position:absolute;top:0;left:-6px;width:14px;height:18px;background:#9c4a24;clip-path:polygon(0 0,100% 0,100% 60%,50% 100%,0 60%);pointer-events:auto;cursor:ew-resize;touch-action:none}
  #cel-audio-studio .cs-precision label{display:flex;align-items:center;gap:8px;font-size:12px}#cel-audio-studio .cs-precision .cs-exact-time{width:90px;font-variant-numeric:tabular-nums}#cel-audio-studio .cs-zoom-hint{font-size:11px;color:#786352;font-variant-numeric:tabular-nums;white-space:nowrap;padding:3px 6px;border-radius:4px}#cel-audio-studio .cs-zoom-hint[data-zoomed=true]{color:#75421f;background:#f8e4d2;font-weight:600}#cel-audio-studio .cs-precision .button{min-height:28px}
  #cel-audio-studio .cs-inspector{display:flex;align-items:center;gap:12px;flex-wrap:wrap}#cel-audio-studio .cs-inspector label{display:flex;align-items:center;gap:5px;font-size:12px}
  #cel-audio-studio input[type=number]{width:75px}#cel-audio-studio .cs-status{min-height:20px}
  #cel-audio-studio:fullscreen{background:#fffaf4;overflow:auto;padding:20px}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-active{background:#E89550!important;color:#322015!important;border-color:#E89550!important}
  :is(#cel-audio-studio,#cel-audio-setup){accent-color:#E89550}
  :is(#cel-audio-studio,#cel-audio-setup) .button:not(.cs-icon-button,.cs-track-action){border-radius:8px}
  :is(#cel-audio-studio,#cel-audio-setup) :is(.button,.cs-sources-summary):not(.button-primary,.cs-active,:disabled,[aria-disabled=true]):hover{background:#E895501a!important;border-color:#E895504d!important;box-shadow:none!important}
  :is(#cel-audio-studio,#cel-audio-setup) :is(button,summary,input,select,textarea):focus-visible{outline:2px solid #E89550!important;outline-offset:1px;box-shadow:none!important;border-color:#E89550!important}
  :is(#cel-audio-studio,#cel-audio-setup) :is(input,textarea,select):focus{border-color:#E89550!important;box-shadow:0 0 0 1px #E89550!important}
  :is(#cel-audio-studio,#cel-audio-setup) a{color:#633419}
  :is(#cel-audio-studio,#cel-audio-setup) ::selection{background:#F5C06A;color:#633419}
  #cel-audio-studio .cs-toolbar{display:flex;flex-wrap:wrap;gap:5px;margin:3px 0;align-items:center}
  #cel-audio-studio .cs-toolbar-left{flex:0 0 auto;gap:3px}
  #cel-audio-studio .cs-toolbar-controls{flex:1 1 540px;gap:3px;justify-content:center}
  #cel-audio-studio .cs-toolbar .cs-export-box{flex:0 1 auto;margin-left:auto}
  #cel-audio-studio .cs-toolbar :is(.cs-icon-button,.cs-time-current){min-height:28px;height:28px;padding:0 4px!important}
  #cel-audio-studio .cs-toolbar .cs-icon-button{min-width:28px}
  #cel-audio-studio .cs-toolbar-controls .cs-icon-button svg{width:16px;height:16px}
  #cel-audio-studio .cs-selection-count{font-size:11px;color:#633419;white-space:nowrap;background:#FBE7CE;padding:3px 6px;border-radius:4px}
  #cel-audio-studio .cs-clip[aria-selected=true]{outline:2px solid #633419!important;outline-offset:0;box-shadow:inset 0 0 0 1px #633419!important}
  #cel-audio-studio .cs-inspector{gap:6px;margin-top:5px}
  #cel-audio-studio .cs-inspector label{gap:3px;font-size:11px}
  #cel-audio-studio .cs-inspector input[type=number]{width:65px;min-height:26px;padding:0 4px}
  #cel-audio-studio .cs-inspector .button{min-height:26px;padding:2px 6px!important}
  #cel-audio-studio .cs-status:empty{display:none;min-height:0}
  #cel-audio-studio .cs-card>.cs-montage-tabs{display:inline-flex;align-items:center;gap:3px;padding:3px;background:#f6eee4;border:1px solid #e8dccd;border-radius:9px;margin:0 0 7px;width:fit-content;max-width:100%;flex-wrap:wrap}
  #cel-audio-studio .cs-card>.cs-montage-tabs .button{border:1px solid transparent!important;box-shadow:none!important;border-radius:6px;min-height:30px;padding:4px 11px!important;color:#75421f!important;background:transparent!important;font-size:12px;line-height:20px;transition:background-color .15s ease}
  #cel-audio-studio .cs-card>.cs-montage-tabs .button:hover{background:#f1dfca!important}
  #cel-audio-studio .cs-card>.cs-montage-tabs .button.cs-active{background:#fffaf4!important;border-color:#e4b98e!important;color:#75421f!important;font-weight:600;box-shadow:0 1px 3px #6334190d!important}
  #cel-audio-studio .cs-card>.cs-montage-tabs .button:focus-visible{outline:2px solid #dca16a;outline-offset:1px}
  #cel-audio-setup .cs-project-bar{gap:6px;margin:4px 0}
  #cel-audio-setup .cs-project-description{flex:1 1 230px;min-width:150px}
  #cel-audio-setup .cs-project-description textarea{min-height:32px;height:36px;margin-top:2px}
  #cel-audio-setup .cs-project-dates{font-size:11px}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-project-bar.cs-project-compact{display:flex;flex-direction:column;align-items:stretch;gap:6px;margin:4px 0 8px;min-width:0}
  .cs-project-compact .cs-project-header,.cs-project-compact .cs-project-main,.cs-project-compact .cs-project-description-line{display:flex;align-items:center;gap:8px;flex-wrap:wrap;min-width:0}
  .cs-project-compact .cs-project-header{justify-content:space-between}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-project-compact .cs-montage-heading{margin:0!important;font-size:16px;line-height:1.3}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-project-compact .cs-new-montage{min-height:30px;height:auto;padding:4px 10px!important;font-size:12px;line-height:1.3;white-space:nowrap;border-radius:7px}
  .cs-project-compact .cs-project-number{flex:1 1 190px;min-width:0;gap:2px;align-self:center}
  .cs-project-compact .cs-project-number .cs-project-title{font-size:18px;line-height:1.25}
  .cs-project-compact .cs-project-number .cs-project-dates{font-size:11px;font-weight:400;line-height:1.4;display:block;flex:auto}
  .cs-project-compact .cs-project-current{display:inline-flex;align-items:center;gap:7px;flex-wrap:wrap}
  .cs-project-compact .cs-project-active{font-size:10px;font-weight:600;color:#39734b;background:#e8f3e9;border-radius:9px;padding:2px 6px}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-project-compact .cs-project-selector{width:auto;max-width:100%;min-width:0;flex:0 1 210px;margin:0;font-size:12px;min-height:32px;height:32px;padding:3px 26px 3px 8px!important}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-project-compact .cs-project-description{display:flex;flex-direction:column;flex:none;min-width:0;gap:6px;background:#E895500d;border:1px solid #E8955030;border-radius:8px;padding:6px 8px}
  .cs-project-compact .cs-project-description-line{flex-wrap:nowrap}
  .cs-project-compact .cs-project-description-text{flex:1;min-width:0;font-size:12px;line-height:1.4;white-space:pre-wrap;overflow-wrap:anywhere}
  .cs-project-compact .cs-project-description-text.is-empty{color:#786352;font-style:italic}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-project-compact .cs-project-edit{flex:0 0 auto;min-width:28px;width:28px;height:28px;min-height:28px;padding:0!important;line-height:1;display:inline-flex;align-items:center;justify-content:center}
  .cs-project-compact .cs-project-edit svg{width:15px;height:15px;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round;pointer-events:none}
  .cs-project-compact .cs-project-editor[hidden]{display:none!important}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-project-compact .cs-project-description textarea{height:auto;min-height:64px;margin:0;font-size:12px;line-height:1.4}
  .cs-project-compact .cs-project-editor-actions{display:flex;justify-content:flex-end;gap:6px;margin-top:5px}
  :is(#cel-audio-studio,#cel-audio-setup) .cs-project-compact .cs-project-editor-actions .button{min-height:28px;padding:3px 9px!important;font-size:12px}
  </style>';
  echo '<script src="'.esc_url(add_query_arg('v',(string)filemtime(dirname(__DIR__).'/assets/audio-studio.js'),plugins_url('assets/audio-studio.js',dirname(__DIR__).'/celestin-core.php'))).'" defer></script>';
 }
}
Celestin_Audio_Studio::init();
