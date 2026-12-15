<?php
if (!defined('ABSPATH')) exit;
final class Celestin_Audio_Studio {
 const OPTION='celestin_audio_identity';
 static function init(){
  add_action('wp_ajax_cel_studio_identity',[self::class,'identity']);
  add_action('wp_ajax_cel_studio_export',[self::class,'upload']);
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
 static function clean($json){
  $v=json_decode((string)$json,true);if(!is_array($v))return null;
  $out=[];
  foreach(['full','summary'] as $kind){
   $p=(array)($v[$kind]??[]);$clips=[];$seen=[];
   foreach(array_slice((array)($p['clips']??[]),0,200) as $c){
    if(!is_array($c))continue;
    $id=Celestin_Drafts::media($c['id']??0,'audio');
    $key=sanitize_key($c['key']??'');$role=sanitize_key($c['role']??'');
    if(!$id||!$key||isset($seen[$key])||!in_array($role,$kind==='full'?['intro','title','voice','outro','music','effect']:['voice','music'],true))continue;
    $seen[$key]=true;$track=$role==='effect'?max(1,min(8,absint($c['track']??1))):0;
    $n=static fn($k,$max,$fallback=0)=>max(0,min($max,(float)($c[$k]??$fallback)));
    $clips[]=['key'=>$key,'id'=>$id,'role'=>$role,'track'=>$track,'start'=>$n('start',1200),'offset'=>$n('offset',1200),'length'=>$n('length',1200),'gain'=>$n('gain',1.5,1),'fadeIn'=>$n('fadeIn',1200),'fadeOut'=>$n('fadeOut',1200),'mute'=>!empty($c['mute']),'loop'=>!empty($c['loop'])&&$role==='music','common'=>!empty($c['common'])&&in_array($role,['intro','outro','music'],true)];
   }
   $out[$kind]=['initialized'=>!empty($p['initialized']),'clips'=>$clips,'muted'=>array_values(array_intersect((array)($p['muted']??[]),['voice','music','effect1','effect2','effect3','effect4','effect5','effect6','effect7','effect8'])),'tracks'=>max(1,min(8,absint($p['tracks']??2)))];
  }
  return $out;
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
 static function upload(){
  self::authorize();$id=absint($_POST['story']??0);
  if(!$id||!Celestin_Drafts::get($id)||!current_user_can('edit_post',$id))wp_send_json_error(['message'=>'Enregistre d’abord l’histoire.'],400);
  $kind=sanitize_key($_POST['kind']??'');
  if(!in_array($kind,['full','summary'],true)||empty($_FILES['audio']['tmp_name']))wp_send_json_error(['message'=>'Export invalide.'],400);
  $f=$_FILES['audio'];$header=file_get_contents($f['tmp_name'],false,null,0,12);
  if((int)$f['size']>wp_max_upload_size()||!is_string($header)||substr($header,0,4)!=='RIFF'||substr($header,8,4)!=='WAVE')wp_send_json_error(['message'=>'WAV invalide ou trop volumineux.'],400);
  require_once ABSPATH.'wp-admin/includes/file.php';
  require_once ABSPATH.'wp-admin/includes/media.php';
  require_once ABSPATH.'wp-admin/includes/image.php';
  $name=($kind==='summary'?'Résumé':'Histoire montée').' — '.get_the_title($id).' — '.current_time('Y-m-d H:i:s');
  $mid=media_handle_upload('audio',$id,['post_title'=>$name],['test_form'=>false,'mimes'=>['wav'=>'audio/wav']]);
  if(is_wp_error($mid))wp_send_json_error(['message'=>$mid->get_error_message()],400);
  wp_send_json_success(self::asset($mid));
 }
 static function render($d){
  $projects=$d['audio_studio']??[];$assets=[];
  foreach($projects as $p)foreach((array)($p['clips']??[]) as $c){$asset=self::asset($c['id']??0);if($asset)$assets[$asset['id']]=$asset;}
  $cfg=['projects'=>$projects,'assets'=>$assets,'defaults'=>self::defaults(),'nonce'=>wp_create_nonce('cel_studio'),'maxUpload'=>wp_max_upload_size()];
  echo '<div id="cel-audio-studio" data-config="'.esc_attr(wp_json_encode($cfg)).'"><input type="hidden" name="audio_studio_json" value="'.esc_attr(wp_json_encode($projects)).'"><div class="cs-app"></div></div>';
  echo '<style>
  #cel-audio-studio{--cs-accent:#E89550;--cs-ink:#513727;--cs-border:#e6d9cd;color:var(--cs-ink)}
  #cel-audio-studio .cs-card{background:#fff;border:1px solid var(--cs-border);border-radius:12px;padding:14px;margin:12px 0;min-width:0}
  #cel-audio-studio .cs-row{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:8px 0}
  #cel-audio-studio .cs-row h3{margin:0 auto 0 0}
  #cel-audio-studio .cs-source{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:6px;border-bottom:1px solid #f1e7de}
  #cel-audio-studio .cs-source strong{min-width:140px}#cel-audio-studio .cs-source span{flex:1;min-width:100px;overflow-wrap:anywhere}
  #cel-audio-studio .cs-scroll{overflow:auto;max-width:100%;border:1px solid var(--cs-border);border-radius:8px;background:#fffaf4}
  #cel-audio-studio .cs-timeline{position:relative;min-width:100%;user-select:none;touch-action:pan-x pan-y}
  #cel-audio-studio .cs-track{height:56px;position:relative;border-bottom:1px solid #e8ded3;background:repeating-linear-gradient(90deg,transparent 0,transparent calc(var(--tick) - 1px),#eddfd3 calc(var(--tick) - 1px),#eddfd3 var(--tick))}
  #cel-audio-studio .cs-label{position:sticky;left:0;z-index:3;width:112px;height:100%;display:flex;gap:4px;align-items:center;padding:0 6px;box-sizing:border-box;background:#faf0e4;font-size:12px;font-weight:600}
  #cel-audio-studio .cs-ruler{height:28px;position:relative;cursor:crosshair}
  #cel-audio-studio .cs-tick{position:absolute;top:3px;font-size:10px;white-space:nowrap}
  #cel-audio-studio .cs-clip{position:absolute;top:7px;height:42px;border:1px solid #b97641;border-radius:6px;background:#E89550;color:#392516;overflow:hidden;text-align:left;cursor:grab;touch-action:none;box-sizing:border-box;padding:4px 9px;font-size:11px;white-space:nowrap}
  #cel-audio-studio .cs-clip[data-role=effect]{background:#F5C06A}#cel-audio-studio .cs-clip[data-role=music]{background:#bca18a}
  #cel-audio-studio .cs-clip[aria-selected=true]{outline:2px solid #744323;z-index:2}#cel-audio-studio .cs-clip[data-muted=true]{opacity:.45}
  #cel-audio-studio .cs-edge{position:absolute;top:0;bottom:0;width:8px;cursor:ew-resize;background:#ffffff55}#cel-audio-studio .cs-edge:first-child{left:0}#cel-audio-studio .cs-edge:last-child{right:0}
  #cel-audio-studio .cs-wave{display:block;width:100%;height:17px;pointer-events:none}
  #cel-audio-studio .cs-playhead{position:absolute;top:0;bottom:0;width:2px;background:#9c4a24;z-index:2;pointer-events:none}
  #cel-audio-studio .cs-inspector{display:flex;align-items:center;gap:12px;flex-wrap:wrap}#cel-audio-studio .cs-inspector label{display:flex;align-items:center;gap:5px;font-size:12px}
  #cel-audio-studio input[type=number]{width:75px}#cel-audio-studio .cs-status{min-height:20px}
  #cel-audio-studio:fullscreen{background:#fffaf4;overflow:auto;padding:20px}
  #cel-audio-studio .cs-active{background:#E89550!important;color:#322015!important;border-color:#E89550!important}
  </style>';
  echo '<script src="'.esc_url(plugins_url('assets/audio-studio.js',dirname(__DIR__).'/celestin-core.php')).'?v=1" defer></script>';
 }
}
Celestin_Audio_Studio::init();
