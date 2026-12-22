<?php
if (!defined('ABSPATH')) exit;
require_once __DIR__ . '/review-push.php';
require_once __DIR__ . '/review-tasks.php';
require_once __DIR__ . '/review-versions.php';

/** Private, content-free first release of the reviewer PWA. */
final class Celestin_Review_App {
 const SLUG='cel-review-app';
 const COOKIE='celestin_review_session';
 const MANAGER_ROLE='cel_review_manager';
 const MANAGER_CAP='cel_manage_reviews';
 const PEOPLE=['pierre'=>'Pierre','elyse'=>'Elyse'];
 const SESSION_TTL=90*DAY_IN_SECONDS;
 const RENEW_AFTER=7*DAY_IN_SECONDS;

 static function init(): void {
  add_action('auth_cookie_valid',[self::class,'capture_auth_cookie'],10,2);
  add_filter('determine_current_user',[self::class,'validate_linked_auth'],99);
  add_filter('authenticate',static function($user){return $user instanceof WP_User&&get_user_meta($user->ID,'cel_review_internal_reader',true)?new WP_Error('cel_review_link_only','Connecte-toi depuis ton compte de relecture.'): $user;},100);
  add_filter('allow_password_reset',static function($allow,$uid){return get_user_meta($uid,'cel_review_internal_reader',true)?false:$allow;},99,2);
  add_filter('wp_is_application_passwords_available_for_user',static function($available,$user){return get_user_meta($user->ID,'cel_review_internal_reader',true)?false:$available;},99,2);
  add_action('init',[self::class,'register_manager_role'],-5);
  add_action('init',[self::class,'route'],0);
  add_action('admin_init',[self::class,'restrict_manager_admin'],0);
  add_filter('login_redirect',static function($redirect,$requested,$user){return $user instanceof WP_User&&self::restricted_manager($user)?self::url('gestion/'):$redirect;},99,3);
  add_filter('rest_authentication_errors',static function($result){return self::restricted_manager()?new WP_Error('cel_review_only','Accès réservé à la gestion des relectures.',['status'=>403]):$result;},99);
  add_filter('show_admin_bar',static fn($show)=>self::restricted_manager()?false:$show);
  add_action('admin_menu',[self::class,'menu'],96);
  add_action('wp_logout',static function($id){$r=Celestin_Review_Push::record('admin');if($r&&(int)$r['user']===(int)$id)Celestin_Review_Push::clear('admin');},10,1);
 }
 static function register_manager_role(): void {
  if(!get_role(self::MANAGER_ROLE))add_role(self::MANAGER_ROLE,'Administratrice relecture',['read'=>true,self::MANAGER_CAP=>true]);
 }
 static function restricted_manager($user=null): bool {
  $user=$user instanceof WP_User?$user:wp_get_current_user();
  return $user->exists()&&in_array(self::MANAGER_ROLE,(array)$user->roles,true)&&!user_can($user,'manage_options');
 }
 static function user_can_review($uid): bool {
  return user_can($uid,'manage_options')||user_can($uid,self::MANAGER_CAP);
 }
 static function can_manage(): bool {return current_user_can('manage_options')||current_user_can(self::MANAGER_CAP);}
 const LINKS='cel_review_manager_links';
 private static $auth_tokens=[];
 private static $display_invitation_code='';
 private static $display_invitation_person='';
 private static $display_invitation_test=false;
 static function manager_links(): array {
  $links=get_option(self::LINKS,[]);return is_array($links)?$links:[];
 }
 static function eligible_manager($uid): bool {
  if(!$uid)return false;
  $user=get_user_by('id',(int)$uid);
  if(!$user||!self::restricted_manager($user)||!user_can($user,self::MANAGER_CAP))return false;
  // Never allow a bridge to a full or otherwise privileged site account.
  return !array_diff(array_keys(array_filter((array)$user->allcaps)),['read',self::MANAGER_CAP,self::MANAGER_ROLE,'level_0','exist']);
 }
 static function linked_manager($person): int {
  if(!$person||!self::account($person)||self::disabled($person))return 0;
  $uid=(int)(self::manager_links()[$person]??0);
  return self::eligible_manager($uid)?$uid:0;
 }
 static function linked_reader($uid): string {
  if(!self::eligible_manager($uid))return '';
  foreach(self::manager_links() as $person=>$id)if((int)$id===(int)$uid&&self::linked_manager($person)===(int)$uid)return (string)$person;
  return '';
 }
 static function capture_auth_cookie($elements,$user): void {
  if(!empty($elements['token'])&&$user instanceof WP_User)self::$auth_tokens[(int)$user->ID]=(string)$elements['token'];
 }
 static function validate_linked_auth($uid) {
  if(!$uid)return $uid;
  $token=self::$auth_tokens[(int)$uid]??'';
  if(!$token)return $uid;
  $data=WP_Session_Tokens::get_instance((int)$uid)->get($token);
  if(!is_array($data)||!array_key_exists('cel_review_bridge',$data))return $uid;
  $link=$data['cel_review_bridge'];
  if(!is_array($link)||self::linked_manager($link['person']??'')!==(int)$uid||!self::session_for_hash($link['person'],(string)($link['hash']??'')))return 0;
  $request=(string)wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
  if(str_starts_with($request,self::path())){
   $cookie=$_COOKIE[self::COOKIE]??'';
   if(!is_string($cookie)||!preg_match('/^(pierre|elyse|r_[a-f0-9]{16})\.([a-f0-9]{64})$/D',$cookie,$m)||$m[1]!==$link['person']||!hash_equals((string)$link['hash'],self::digest($m[2])))return 0;
  }
  return $uid;
 }
 static function activate_manager_access($person): string {
  if(!current_user_can('manage_options')||!isset(self::people()[$person])||!self::account($person)||self::disabled($person))return 'Profil actif requis. Seul l’administrateur du site peut attribuer cet accès.';
  if(self::linked_manager($person))return 'Accès administratrice déjà actif.';
  self::register_manager_role();
  $key=self::key('manager_provision_lock',$person);$lock=['id'=>wp_generate_uuid4(),'expires'=>time()+120];$old=get_option($key,null);
  $locked=$old===null?add_option($key,$lock,'',false):(is_array($old)&&($old['expires']??0)<time()&&self::replace_record($key,$old,$lock));
  if(!$locked)return 'Une activation est déjà en cours. Réessaie.';
  try {
   if(self::linked_manager($person))return 'Accès administratrice déjà actif.';
   $login='cel-review-'.substr(self::digest('internal-manager:'.$person),0,24);
   $user=get_user_by('login',$login);
   if($user){
    $uid=(int)$user->ID;
    if(get_user_meta($uid,'cel_review_internal_reader',true)!==$person||!self::eligible_manager($uid))return 'Identité interne indisponible. Aucun droit n’a été modifié.';
   }else{
    $names=self::name_fields($person);
    $uid=wp_insert_user(['user_login'=>$login,'user_pass'=>wp_generate_password(64,true,true),'user_email'=>$login.'@example.invalid','first_name'=>$names['first'],'last_name'=>$names['last'],'display_name'=>self::full_name($person),'role'=>self::MANAGER_ROLE,'meta_input'=>['cel_review_internal_reader'=>$person]]);
    if(is_wp_error($uid))return 'Impossible d’activer l’accès : '.$uid->get_error_message();
    if(!self::eligible_manager($uid))return 'Les droits internes ne sont pas conformes. Aucun accès n’a été associé.';
   }
   return self::save_manager_link($person,(int)$uid);
  }finally{self::consume($key,$lock);}
 }
 static function save_manager_link($person,$uid): string {
  if(!current_user_can('manage_options')||!self::account($person))return 'Accès refusé ou compte relecteur indisponible.';
  if($uid&&(self::disabled($person)||!self::eligible_manager($uid)))return 'Choisis un compte WordPress réservé exclusivement à la gestion des relectures et un profil actif.';
  for($i=0;$i<4;$i++){
   $old=get_option(self::LINKS,null);$links=is_array($old)?$old:[];
   foreach($links as $other=>$id)if($uid&&$other!==$person&&(int)$id===$uid)return 'Ce compte administrateur est déjà associé à un autre relecteur.';
   if($uid)$links[$person]=$uid;else unset($links[$person]);
   if($old===$links||($old===null?add_option(self::LINKS,$links,'',false):self::replace_record(self::LINKS,$old,$links)))return $uid?'Accès administratrice associé. Le changement d’interface est disponible.':'Association retirée.';
  }
  return 'Impossible d’enregistrer l’association. Réessaie.';
 }
 static function switch_nonce(): string {
  $cookie=$_COOKIE[self::COOKIE]??'';
  return is_string($cookie)&&$cookie?self::digest('review-interface:'.$cookie):'';
 }
 static function switch_interface(): void {
  if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!self::origin_ok())wp_die('Requête refusée.', '', ['response'=>403]);
  $mode=sanitize_key($_POST['interface']??'');
  if($mode==='manager'){
   $person=self::session();$uid=self::linked_manager($person);$nonce=self::switch_nonce();$posted=$_POST['interface_nonce']??'';
   if(!$uid||!$nonce||!is_string($posted)||!hash_equals($nonce,$posted))wp_die('Association ou session indisponible.', '', ['response'=>403]);
   // Do not replace a native WordPress session (especially the site owner's).
   if(is_user_logged_in()){
    if(!self::can_manage())wp_die('Une autre connexion WordPress est active. Déconnecte-la séparément.', '', ['response'=>403]);
    wp_safe_redirect(self::url('gestion/'),303);exit;
   }
   $raw=explode('.',(string)$_COOKIE[self::COOKIE],2)[1]??'';
   $hash=self::digest($raw);$record=self::session_for_hash($person,$hash);
   if(!$record)wp_die('Session expirée.', '', ['response'=>403]);
   $expires=min((int)$record['expires'],time()+14*DAY_IN_SECONDS);
   $store=WP_Session_Tokens::get_instance($uid);$token=$store->create($expires);$data=$store->get($token);
   if(!$data)wp_die('Connexion indisponible.', '', ['response'=>503]);
   $data['cel_review_bridge']=['person'=>$person,'hash'=>$hash];$store->update($token,$data);
   wp_set_auth_cookie($uid,true,true,$token);
   wp_safe_redirect(self::url('gestion/'),303);exit;
  }
  if($mode==='reader'){
   if(!self::can_manage())wp_die('Accès refusé.', '', ['response'=>403]);
   check_admin_referer('cel_review_switch_reader','interface_nonce');
   $person=self::linked_reader(get_current_user_id());
   if(!$person)wp_die('Aucun profil relecteur associé.', '', ['response'=>403]);
   if(self::session()!==$person&&!self::issue_session($person))wp_die('Connexion indisponible.', '', ['response'=>503]);
   self::redirect();
  }
  wp_die('Interface inconnue.', '', ['response'=>400]);
 }
 static function clear_bridge_on_reader_change($person): void {
  $uid=get_current_user_id();$token=self::$auth_tokens[$uid]??'';
  if(!$uid||!$token)return;
  $store=WP_Session_Tokens::get_instance($uid);$data=$store->get($token);$link=$data['cel_review_bridge']??[];
  if($link&&($link['person']??'')!==$person){$store->destroy($token);wp_clear_auth_cookie();wp_set_current_user(0);}
 }
 static function can_story($id,$uid=0): bool {
  $uid=$uid?:get_current_user_id();$post=get_post((int)$id);
  if(!$post||$post->post_type!==Celestin_Drafts::TYPE||$post->post_status==='trash')return false;
  return user_can($uid,'manage_options')?user_can($uid,'edit_post',(int)$id):user_can($uid,self::MANAGER_CAP);
 }
 static function can_avatar_media($id): bool {
  return wp_attachment_is_image((int)$id)&&(current_user_can('manage_options')?current_user_can('edit_post',(int)$id):current_user_can(self::MANAGER_CAP));
 }
 static function restrict_manager_admin(): void {
  if(!self::restricted_manager())return;
  $actions=['cel_review_send','cel_review_batch','cel_review_preview','cel_review_rows','cel_review_feedback','cel_review_versions','cel_review_options','cel_review_correct_text'];
  if(wp_doing_ajax()){
   $action=sanitize_key($_REQUEST['action']??'');
   if(in_array($action,$actions,true))return;
   wp_send_json_error(['message'=>'Accès réservé à la gestion des relectures.'],403);
  }
  wp_safe_redirect(self::url('gestion/'),302);exit;
 }
 static function manager_account_panel(): void {
  if(!current_user_can('manage_options'))return;
  $notice='';
  if(($_SERVER['REQUEST_METHOD']??'')==='POST'&&isset($_POST['cel_create_manager'])){
   check_admin_referer('cel_create_review_manager');
   $email=self::email($_POST['manager_email']??'');$first=sanitize_text_field(wp_unslash($_POST['manager_first']??''));$last=sanitize_text_field(wp_unslash($_POST['manager_last']??''));
   if(!$email||!$first||!$last)$notice='Renseigne le nom, le prénom et une adresse e-mail valide.';
   elseif(email_exists($email)){
    $existing=(int)email_exists($email);
    $notice=$existing===get_current_user_id()?'Ton compte administrateur actuel dispose déjà des deux accès. Aucun autre compte n’est nécessaire.':(self::user_can_review($existing)?'Ce compte dispose déjà d’un accès aux relectures. Aucun droit n’a été modifié.':'Cette adresse appartient déjà à un compte WordPress. Aucun droit n’a été modifié.');
   }
   else{
    $login='relecture-'.strtolower(wp_generate_password(12,false,false));
    $id=wp_insert_user(['user_login'=>$login,'user_email'=>$email,'user_pass'=>wp_generate_password(32,true,true),'first_name'=>$first,'last_name'=>$last,'display_name'=>$first.' '.$last,'role'=>self::MANAGER_ROLE]);
    if(is_wp_error($id))$notice=$id->get_error_message();
    else{wp_new_user_notification($id,null,'user');$notice='Compte de gestion créé. Le service de messagerie WordPress a été sollicité pour envoyer le lien de création du mot de passe.';}
   }
  }
  $owner=wp_get_current_user();
  echo '<section style="max-width:760px;padding:18px;margin:12px 0 20px;border:1px solid #e8dfd3;border-radius:12px;background:#fffdfa"><h2 style="margin-top:0">Mon compte administrateur</h2><p><strong>'.esc_html($owner->display_name).'</strong> · '.esc_html($owner->user_email).'</p><p>Ton compte actuel dispose des deux accès, avec les mêmes identifiants. Il n’est pas nécessaire de créer un second compte.</p><p style="display:flex;flex-wrap:wrap;gap:8px"><a class="button button-primary" href="'.esc_url(self::url('gestion/')).'">Administration relecture</a><a class="button" href="'.esc_url(admin_url('admin.php?page=cel-organisation-drafts')).'">Administration du site</a></p><hr><h2>Autres administrateurs de relecture</h2><p>Facultatif : créer un compte indépendant pour une autre personne, limité aux relectures, sans accès aux paramètres du site.</p>';
  if($notice)echo '<p role="status">'.esc_html($notice).'</p>';
  foreach(get_users(['role'=>self::MANAGER_ROLE]) as $user)if(!get_user_meta($user->ID,'cel_review_internal_reader',true))echo '<p><strong>'.esc_html($user->display_name).'</strong> · '.esc_html($user->user_email).'</p>';
  echo '<form method="post">'.wp_nonce_field('cel_create_review_manager','_wpnonce',true,false).'<p><label>Prénom <input name="manager_first" required></label> <label>Nom <input name="manager_last" required></label></p><p><label>Adresse e-mail <input type="email" name="manager_email" required></label></p><button class="button" name="cel_create_manager" value="1">Ajouter un autre administrateur de relecture</button></form><p><a href="'.esc_url(self::url('gestion/')).'">Ouvrir la connexion administratrice</a></p></section>';
 }
 static function url($part=''): string { return home_url('/relecture/'.$part,'https'); }
 static function path(): string { return (string)wp_parse_url(self::url(),PHP_URL_PATH); }
 static function key($kind,$person): string {return 'cel_review_'.$kind.'_'.$person;}
 static function digest($value): string {return hash_hmac('sha256',$value,wp_salt('auth'));}
 static function profiles(): array {return (array)get_option('cel_review_avatars',[]);}
 static function people($include_trashed=false): array {
  $out=[];foreach(self::PEOPLE as $id=>$name)if(self::account($id)||self::invite_contact($id))$out[$id]=self::name_fields($id)['first']?:$name;
  $stored=get_option('cel_review_reader_registry',[]);
  foreach((array)$stored as $id=>$entry){if(!preg_match('/^r_[a-f0-9]{16}$/D',(string)$id)||!is_array($entry))continue;$out[$id]=self::name_fields($id)['first']?:($entry['first']??'Relecteur');}
  return $include_trashed?$out:array_filter($out,static fn($name,$id)=>!self::trashed($id),ARRAY_FILTER_USE_BOTH);
 }
 static function trashed($person): bool {return (bool)get_option(self::key('trashed',$person),false);}
 static function trashed_people(): array {return array_filter(self::people(true),static fn($name,$id)=>self::trashed($id),ARRAY_FILTER_USE_BOTH);}
 static function can_trash_reader($person): bool {
  return self::can_manage()&&(!(int)(self::manager_links()[$person]??0)||current_user_can('manage_options'));
 }
 static function name_fields($person): array { $v=get_option(self::key('display_name',$person),[]);$v=is_array($v)?$v:[];$entry=((array)get_option('cel_review_reader_registry',[]))[$person]??[];return ['first'=>trim((string)($v['first']??$entry['first']??self::PEOPLE[$person]??'')),'last'=>trim((string)($v['last']??$entry['last']??''))]; }
 static function full_name($person): string { $n=self::name_fields($person);return trim($n['first'].' '.$n['last']); }
 static function avatar_crop($id): array {
  $v=get_option('cel_review_avatar_crops',[]);return is_array($v[$id]??null)?$v[$id]:[];
 }
 static function avatar_url($id): string {
  $id=absint($id);if(!$id||!wp_attachment_is_image($id))return '';
  return (string)(self::avatar_crop($id)['url']??wp_get_attachment_image_url($id,'thumbnail')?:'');
 }
 static function crop_avatar_image($id,$zoom,$x,$y): array {
  if(!self::can_avatar_media($id))return [];
  $file=get_attached_file($id);if(!$file||!is_readable($file))return [];
  $editor=wp_get_image_editor($file);if(is_wp_error($editor))return [];
  $s=$editor->get_size();$w=(int)$s['width'];$h=(int)$s['height'];if($w<1||$h<1)return [];
  $zoom=max(1,min(8,(float)$zoom));$x=max(0,min(1,(float)$x));$y=max(0,min(1,(float)$y));
  $side=max(1,(int)floor(min($w,$h)/$zoom));$left=(int)round(($w-$side)*$x);$top=(int)round(($h-$side)*$y);$dest=min(384,$side);
  $result=$editor->crop($left,$top,$side,$side,$dest,$dest);if(is_wp_error($result))return [];
  $uploads=wp_upload_dir();if(!empty($uploads['error']))return [];
  $dir=trailingslashit($uploads['basedir']).'celestin-avatars';if(!wp_mkdir_p($dir))return [];
  $filename=wp_unique_filename($dir,'avatar-'.$id.'-'.wp_generate_password(10,false,false).'.png');
  $saved=$editor->save(trailingslashit($dir).$filename,'image/png');if(is_wp_error($saved))return [];
  return ['url'=>trailingslashit($uploads['baseurl']).'celestin-avatars/'.rawurlencode(basename($saved['path'])),'zoom'=>$zoom,'x'=>$x,'y'=>$y];
 }
 static function avatar_bank(): array {
  $out=[];foreach((array)get_option('cel_review_avatar_bank',[]) as $id=>$name){$id=absint($id);if($id&&wp_attachment_is_image($id))$out[$id]=(string)$name;}return $out;
 }
 static function avatar_choices($person): array {
  $out=[];
  $current=absint(self::profiles()[$person]??0);
  if($current&&wp_attachment_is_image($current))$out[$current]='Avatar actuel';
  foreach(self::avatar_bank() as $id=>$name)$out[$id]=$name?:get_the_title($id);
  return $out;
 }
 static function change_avatar($person): void {
  if(!$person||!self::account($person)||self::disabled($person))return;
  $id=absint($_POST['avatar']??0);
  if($id&&!isset(self::avatar_choices($person)[$id]))return;
  $avatars=self::profiles();$avatars[$person]=$id;
  update_option('cel_review_avatars',$avatars,false);
  wp_safe_redirect(add_query_arg(['view'=>'profile','settings'=>'avatar'],self::url()),303);exit;
 }
 static function admin_avatar_id(): int {
  return self::can_manage()?absint(get_user_meta(get_current_user_id(),'cel_review_admin_avatar',true)):0;
 }
 static function admin_avatar($size=60): string {
  $linked=self::linked_reader(get_current_user_id());if($linked)return self::avatar($linked,$size);
  $src=self::avatar_url(self::admin_avatar_id());$size=max(16,min(160,(int)$size));$user=wp_get_current_user();$name=trim($user->first_name?:$user->display_name);
  if($src)return '<img class="review-avatar" src="'.esc_url($src).'" alt="" style="width:'.$size.'px;height:'.$size.'px;object-fit:cover;border-radius:50%;flex:none">';
  return '<span class="review-avatar" style="display:inline-grid;place-items:center;width:'.$size.'px;height:'.$size.'px;border-radius:50%;background:#f4e3d1;color:#e98932;font-size:'.max(14,(int)($size*.42)).'px;font-weight:700;flex:none">'.esc_html(mb_strtoupper(mb_substr($name?:'A',0,1))).'</span>';
 }
 static function save_admin_avatar(): void {
  if(!self::can_manage()||($_SERVER['REQUEST_METHOD']??'')!=='POST'||($_POST['review_action']??'')!=='admin_avatar')return;
  check_admin_referer('cel_review_admin_avatar');
  $id=absint($_POST['avatar']??0);
  if($linked=self::linked_reader(get_current_user_id())){if($id&&!isset(self::avatar_choices($linked)[$id]))wp_die('Avatar indisponible.','',['response'=>400]);$avatars=self::profiles();$avatars[$linked]=$id;update_option('cel_review_avatars',$avatars,false);wp_safe_redirect(add_query_arg(['view'=>'profile','settings'=>'avatar'],self::url('gestion/')),303);exit;}
  if($id&&(!wp_attachment_is_image($id)||($id!==self::admin_avatar_id()&&!isset(self::avatar_bank()[$id]))))wp_die('Avatar indisponible.', '', ['response'=>400]);
  if($id)update_user_meta(get_current_user_id(),'cel_review_admin_avatar',$id);else delete_user_meta(get_current_user_id(),'cel_review_admin_avatar');
  wp_safe_redirect(add_query_arg(['view'=>'profile','settings'=>'avatar'],self::url('gestion/')),303);exit;
 }
 static function avatar_page($person,$embedded=false,$admin=false): void {
  $linked=$admin?self::linked_reader(get_current_user_id()):'';
  $current=$linked?absint(self::profiles()[$linked]??0):($admin?self::admin_avatar_id():absint(self::profiles()[$person]??0));
  $choices=$linked?self::avatar_choices($linked):($admin?self::avatar_bank():self::avatar_choices($person));
  if($current&&wp_attachment_is_image($current)&&!isset($choices[$current]))$choices[$current]='Avatar actuel';
  $user=$admin?wp_get_current_user():null;
  $initial=$admin?mb_strtoupper(mb_substr(trim($user->first_name?:$user->display_name)?:'A',0,1)):mb_strtoupper(mb_substr(self::name_fields($person)['first']?:'R',0,1));
  $action=$admin?add_query_arg(['view'=>'profile','settings'=>'avatar'],self::url('gestion/')):self::url();
  echo '<section class="cel-avatar-settings">'.($embedded?'':'<a href="'.esc_url(add_query_arg('view','profile',self::url())).'">← Profil</a><h2>Mon avatar</h2>').'<p>Choisis ton personnage parmi les avatars disponibles.</p><div style="display:flex;justify-content:center;margin:15px 0">'.($admin?self::admin_avatar(96):self::avatar($person,96)).'</div><form method="post" action="'.esc_url($action).'"><input type="hidden" name="review_action" value="'.($admin?'admin_avatar':'avatar').'">'.($admin?wp_nonce_field('cel_review_admin_avatar','_wpnonce',true,false):'').'<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(95px,1fr));gap:10px">';
  foreach([0=>'Mes initiales']+$choices as $id=>$name){
   $img=$id?'<img src="'.esc_url(self::avatar_url($id)).'" alt="" style="width:66px;height:66px;object-fit:cover;border-radius:50%">':'<span style="display:grid;place-items:center;width:66px;height:66px;border-radius:50%;background:#e8ddcb;color:#e98932;font-size:26px">'.esc_html($initial).'</span>';
   echo '<label style="display:flex;flex-direction:column;align-items:center;text-align:center;border:1px solid var(--edge,#ddd);border-radius:12px;padding:10px;font-size:13px;gap:6px"><input style="width:auto;margin:0" type="radio" name="avatar" value="'.(int)$id.'" '.checked($current,(int)$id,false).'>'.$img.'<span>'.esc_html($name).'</span></label>';
  }
  echo '</div><button>Enregistrer mon avatar</button></form></section>';
 }
 static function settings_page($person,$admin=false): void {
  $base=self::url($admin?'gestion/':'');$home=add_query_arg('view','profile',$base);
  $page=sanitize_key($_GET['settings']??'');
  $items=['account'=>['Mon compte','Adresse e-mail et informations du compte','profile'],'avatar'=>['Avatar','Choisir mon personnage','avatar'],'appearance'=>['Apparence','Thème clair ou sombre','appearance'],'notifications'=>['Notifications','Gérer les autorisations','bell'],'password'=>['Mot de passe','Modifier ou réinitialiser','lock'],'install'=>['Installation','Installer l’application sur iPhone','phone']];
  $items['versions']=[$admin&&current_user_can('manage_options')?'Gestion des versions':'Version de l’application','Version '.Celestin_Review_Versions::state('reviewer')['current'],'reviews'];
  if(!isset($items[$page]))$page='';
  $link=static fn($key)=>add_query_arg(['view'=>'profile','settings'=>$key],$base);
  ?>
<style>
.cel-settings{--settings-border:var(--edge,#e5ddd3);--settings-muted:var(--muted,#666);color:inherit}.cel-settings h1,.cel-settings h2{color:inherit;margin:8px 0 16px}.cel-settings .cel-settings-list{margin:8px 0 20px}.cel-settings .cel-settings-row{display:flex;align-items:center;gap:12px;padding:15px 2px;border:0;border-bottom:1px solid var(--settings-border);text-decoration:none;color:inherit;background:transparent;min-height:62px}.cel-settings-row>svg{flex:none;color:#e98932}.cel-settings-row>span:nth-child(2){flex:1;min-width:0}.cel-settings-row b,.cel-settings-row small{display:block}.cel-settings-row small{font-size:13px;color:var(--settings-muted);margin-top:3px}.cel-settings-row .cel-chevron{color:var(--settings-muted);font-size:24px}.cel-settings .cel-crumb{display:flex;align-items:center;gap:9px;font-size:13px;color:var(--settings-muted);margin:5px 0 20px}.cel-settings .cel-crumb a{display:inline-flex;align-items:center;gap:5px;color:inherit;text-decoration:none}.cel-settings .cel-crumb a:first-child{padding:9px 5px 9px 0}.cel-settings dl{margin:0}.cel-settings dl>div{padding:14px 0;border-bottom:1px solid var(--settings-border)}.cel-settings dt{font-size:13px;color:var(--settings-muted)}.cel-settings dd{margin:5px 0 0;overflow-wrap:anywhere}.cel-settings form{margin:0 0 22px}.cel-settings form label{display:block;margin:14px 0 6px;font-weight:600}.cel-settings input:not([type=radio]),.cel-settings form button{width:100%;padding:12px;border:1px solid var(--settings-border);border-radius:8px;font:inherit;box-sizing:border-box}.cel-settings form button,.cel-settings .cel-primary{background:#e98932;color:#292929;border:0;border-radius:8px;padding:12px;display:block;text-align:center;text-decoration:none;font-weight:600;margin:12px 0}.cel-settings .cel-logout{background:transparent;color:#aa4037;border:0;padding:14px 0;text-align:left}.cel-settings #review-push{background:transparent;border:0;padding:0;margin:0;box-shadow:none}.cel-settings #review-push h2{display:none}.cel-settings #review-push button{width:100%;font:inherit;padding:12px;border-radius:8px;background:#e98932;color:#292929;border:1px solid #e98932}.cel-settings #review-push button.secondary{background:transparent;color:inherit}.cel-settings [hidden]{display:none!important}.cel-settings .cel-appearance{margin:0;padding:0;border:0}.cel-settings .cel-appearance>div{margin-top:0}.cel-settings .cel-avatar-settings{margin:0;padding:0}.cel-settings .cel-settings-row:focus-visible,.cel-settings .cel-crumb a:focus-visible{outline:2px solid #e98932;outline-offset:3px}body[data-theme=dark] .cel-settings{--settings-border:#565656;--settings-muted:#c4c4c4}body[data-theme=dark] .cel-settings input:not([type=radio]){background:#2c2c2c;color:#f4f4f4}body[data-theme=dark] .cel-settings .cel-logout{color:#ffb5ab}
</style>
<section class="cel-settings">
<?php if(!$page): ?>
<h2>Paramètres</h2><div class="cel-settings-list"><?php foreach($items as $key=>$item): ?><a class="cel-settings-row" href="<?php echo esc_url($link($key)); ?>"><?php echo Celestin_Review_Tasks::nav_icon($item[2]); ?><span><b><?php echo esc_html($item[0]); ?></b><small><?php echo esc_html($item[1]); ?></small></span><svg class="cel-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg></a><?php endforeach; ?></div>
<?php if($admin): ?><a class="cel-logout" href="<?php echo esc_url(wp_logout_url($base)); ?>">Se déconnecter</a><?php else: ?><form method="post" action="<?php echo esc_url($base); ?>"><input type="hidden" name="review_action" value="logout"><button type="submit" class="cel-logout">Se déconnecter</button></form><?php endif; ?>
<?php else: ?>
<nav class="cel-crumb" aria-label="Fil d’Ariane"><a id="cel-settings-back" href="<?php echo esc_url($home); ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg>Profil</a><svg class="cel-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg><span><?php echo esc_html($items[$page][0]); ?></span></nav>
<h2><?php echo esc_html($items[$page][0]); ?></h2>
<?php if($page==='account'): $user=$admin?wp_get_current_user():null;$linked=$admin?self::linked_reader(get_current_user_id()):'';$email=$linked?(self::account($linked)['email']??''):($admin?$user->user_email:(self::account($person)['email']??''));$name=$linked?self::full_name($linked):($admin?$user->display_name:self::full_name($person)); ?>
<dl><div><dt>Nom</dt><dd><?php echo esc_html($name); ?></dd></div><div><dt>Adresse e-mail</dt><dd><?php echo esc_html($email); ?></dd></div><div><dt>Type de compte</dt><dd><?php echo $admin?'Administratrice relecture':($person==='elyse'?'Relectrice':'Relecteur'); ?></dd></div></dl>
<?php if($admin||self::linked_manager($person)): ?><h3>Mes interfaces</h3><p>Administration des relectures et interface relectrice. Les paramètres du site sont indépendants.</p><?php endif; ?>
<?php elseif($page==='appearance'): Celestin_Review_Push::appearance($admin,true);
elseif($page==='avatar'): self::avatar_page($person,true,$admin);
elseif($page==='notifications'): Celestin_Review_Push::panel($admin);
elseif($page==='versions'): if($admin&&current_user_can('manage_options'))Celestin_Review_Versions::mobile_admin();else Celestin_Review_Versions::reader_history($admin);
elseif($page==='password'): if($admin&&self::linked_reader(get_current_user_id())): ?><p>Ton mot de passe est celui de ton compte relectrice.</p><a class="cel-primary" href="<?php echo esc_url(add_query_arg(['view'=>'profile','settings'=>'password'],self::url())); ?>">Modifier mon mot de passe</a><?php elseif($admin): ?>
<p>Le mot de passe de ton compte administrateur est géré par WordPress.</p><a class="cel-primary" href="<?php echo esc_url(wp_lostpassword_url($link('password'))); ?>">Réinitialiser mon mot de passe</a>
<?php else: ?>
<?php if(isset($_GET['updated'])): ?><p class="success">Mot de passe modifié.</p><?php endif; ?>
<form method="post" action="<?php echo esc_url($link('password')); ?>"><input type="hidden" name="review_action" value="change_password"><label for="current_password">Mot de passe actuel</label><input type="password" id="current_password" name="current_password" autocomplete="current-password" maxlength="72" required><?php self::password_fields(); ?><button type="submit">Modifier mon mot de passe</button></form>
<h3>Mot de passe oublié ?</h3><p class="sub">Recevoir un lien de réinitialisation sur ton adresse e-mail.</p><form method="post" action="<?php echo esc_url($link('password')); ?>"><input type="hidden" name="review_action" value="reset_request"><input type="hidden" name="email" value="<?php echo esc_attr(self::account($person)['email']??''); ?>"><button type="submit">Envoyer un lien de réinitialisation</button></form>
<?php endif; elseif($page==='install'): ?>
<p>Dans Safari, touche Partager puis « Sur l’écran d’accueil ». Ouvre ensuite Célestin depuis son icône.</p>
<?php endif; ?>
<script>(()=>{const back=document.getElementById('cel-settings-back');if(!back)return;let start=null;document.addEventListener('touchstart',e=>{const t=e.touches[0];start=e.touches.length===1&&t.clientX<=24&&!e.target.closest('input,textarea,select,dialog')?{x:t.clientX,y:t.clientY}:null;},{passive:true});document.addEventListener('touchend',e=>{if(!start)return;const t=e.changedTouches[0],dx=t.clientX-start.x,dy=Math.abs(t.clientY-start.y);start=null;if(dx>85&&dy<55)location.href=back.href;},{passive:true});document.addEventListener('touchcancel',()=>start=null,{passive:true});})();</script>
<?php endif; ?>
</section>
<?php
 }
 static function account_menu($person,$admin=false): void {
  $base=self::url($admin?'gestion/':'');$profile=add_query_arg('view','profile',$base);$switch=add_query_arg('switch','1',self::url());
  $wpUser=$admin?wp_get_current_user():null;$name=$admin?trim($wpUser->first_name?:$wpUser->display_name):self::name_fields($person)['first'];$role=$admin?'Administratrice relecture':($person==='elyse'?'Relectrice':'Relecteur');$email=$admin?'':(self::account($person)['email']??'');
  $connected=$admin?self::session():$person;$connectedAccount=$connected?self::account($connected):[];$connectedEmail=$connectedAccount['email']??'';
  $linked=$admin?self::linked_reader(get_current_user_id()):'';$linkedUid=$admin?0:self::linked_manager($person);
  ?>
<style>
.rv-top,.rm-top{position:relative;z-index:25;clip-path:none!important;box-shadow:none!important;background:transparent!important;isolation:isolate}.rv-top::before,.rm-top::before{content:"";position:absolute;inset:0;left:50%;width:100vw;transform:translateX(-50%);background:var(--rv-header-bg,var(--rm-header-bg,#f9ddbd));z-index:-1;pointer-events:none}body{overflow-x:clip}.cel-accounts{position:relative;min-width:0}.cel-accounts>summary{list-style:none;display:flex;align-items:center;gap:10px;cursor:pointer;color:inherit;font-weight:400;padding:0;outline-offset:4px}.cel-accounts>summary::-webkit-details-marker{display:none}.cel-accounts>summary b,.cel-accounts>summary small{display:block}.cel-accounts>summary b{font-size:19px;line-height:1.3}.cel-accounts>summary small{display:table;background:var(--card,#fffdfa);color:#292929;border-radius:7px;padding:2px 7px;font-size:11px}.cel-accounts>summary .cel-down{font-size:15px;margin-left:4px}.cel-accounts[open]>summary .cel-down{transform:rotate(180deg)}.cel-account-popup{position:absolute;top:calc(100% + 10px);left:0;z-index:60;width:min(310px,calc(100vw - 44px));background:var(--card,#fffdfa);color:inherit;border:1px solid var(--edge,#e4ddd2);border-radius:12px;padding:6px;box-shadow:0 8px 30px #00000024}.cel-account-popup .cel-account-row{display:flex!important;align-items:center;gap:10px;width:100%;text-decoration:none;color:inherit;background:transparent;border:0;border-bottom:1px solid var(--edge,#e4ddd2);padding:11px 8px;margin:0;border-radius:0;text-align:left;font:inherit}.cel-account-popup .cel-account-row>span:nth-child(2){flex:1;min-width:0}.cel-account-popup .cel-account-row small,.cel-account-popup .cel-account-row b{display:block;overflow-wrap:anywhere}.cel-account-popup .cel-account-row small{font-size:12px;color:var(--muted,#666)}.cel-account-popup .cel-account-row:last-child{border-bottom:0}.cel-account-popup .cel-account-row svg{width:22px;height:22px;flex:none;color:#e98932}.cel-account-popup .cel-account-row svg.cel-chevron,.cel-settings-row>svg.cel-chevron{width:16px;height:16px;color:var(--muted,#777);margin-left:auto;flex:none}.cel-chevron-css{display:block;width:8px;height:8px;border-top:1.6px solid currentColor;border-right:1.6px solid currentColor;transform:rotate(45deg);margin:0 6px 0 auto;opacity:.7}.cel-accounts>summary>.cel-down{width:16px;height:16px;flex:none;opacity:.8}.cel-crumb svg{width:16px;height:16px;flex:none}.cel-settings .cel-crumb>svg{width:12px;height:12px}.cel-account-popup .cel-initial{display:grid;place-items:center;width:34px;height:34px;border-radius:50%;background:#fae8d5;color:#292929;flex:none}.cel-account-popup .cel-account-row .cel-initial{display:grid;place-items:center;width:34px;height:34px;border-radius:50%;background:#fae8d5;color:#e98932;font-size:17px;font-weight:700;flex:0 0 34px}.cel-account-popup .cel-account-row .review-avatar{flex-shrink:0}.cel-account-popup .cel-account-row{background:transparent!important}.cel-account-popup .cel-account-row>span:last-child{flex:0 0 auto}.cel-account-popup #cel-saved-accounts:empty{display:none}@media(hover:hover) and (pointer:fine){.cel-account-popup a.cel-account-row:hover{background:var(--soft,#fae8d5)!important;border-radius:7px}}body[data-theme=dark] .cel-account-popup{background:#2c2c2c;border-color:#565656}body[data-theme=dark] .cel-accounts>summary small{background:#2c2c2c;color:#f4f4f4}body[data-theme=dark] .cel-account-popup .cel-account-row small{color:#c4c4c4}
</style>
<details class="cel-accounts" id="cel-accounts"><summary aria-label="Changer de compte"><?php echo ($admin?self::admin_avatar(48):self::avatar($person,48)); ?><span><b><?php echo esc_html($name); ?></b><small><?php echo esc_html($role); ?></small></span><svg class="cel-down" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"/></svg></summary><div class="cel-account-popup"><div class="cel-account-row"><?php echo ($admin?self::admin_avatar(34):self::avatar($person,34)); ?><span><b><?php echo esc_html($name); ?></b><small><?php echo esc_html($role); ?></small></span><span aria-label="Compte actif">✓</span></div><div id="cel-saved-accounts"></div>
<?php if(!$admin&&self::can_manage()&&($linkedUid||current_user_can('manage_options'))): ?><a class="cel-account-row" href="<?php echo esc_url(self::url('gestion/')); ?>"><?php echo self::admin_avatar(34); ?><span><b>Administration relecture</b><small>Changer d’interface</small></span><span class="cel-chevron-css" aria-hidden="true"></span></a>
<?php elseif(!$admin&&$linkedUid&&!is_user_logged_in()): ?><form method="post" action="<?php echo esc_url(self::url('interface')); ?>" style="margin:0"><input type="hidden" name="interface" value="manager"><input type="hidden" name="interface_nonce" value="<?php echo esc_attr(self::switch_nonce()); ?>"><button type="submit" class="cel-account-row"><?php echo self::avatar($person,34); ?><span><b>Administration relecture</b><small>Changer d’interface</small></span><span class="cel-chevron-css" aria-hidden="true"></span></button></form><?php endif; ?>


<?php if($admin&&$linked&&$linked!==$connected): ?><form method="post" action="<?php echo esc_url(self::url('interface')); ?>" style="margin:0"><input type="hidden" name="interface" value="reader"><?php wp_nonce_field('cel_review_switch_reader','interface_nonce'); ?><button type="submit" class="cel-account-row"><?php echo self::avatar($linked,34); ?><span><b>Interface relectrice</b><small><?php echo esc_html(self::full_name($linked)); ?> · Mode test</small></span><span class="cel-chevron-css" aria-hidden="true"></span></button></form>
<?php elseif($admin&&$connected&&$connectedAccount): ?><a class="cel-account-row" href="<?php echo esc_url(self::url()); ?>"><?php echo self::avatar($connected,34); ?><span><b>Interface relectrice</b><small><?php echo esc_html(self::full_name($connected)); ?> · Mode test</small></span><span class="cel-chevron-css" aria-hidden="true"></span></a><?php endif; ?>
<a class="cel-account-row" href="<?php echo esc_url($switch); ?>"><?php echo Celestin_Review_Tasks::nav_icon('plus'); ?><span>Ajouter un compte</span><svg class="cel-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg></a><a class="cel-account-row" href="<?php echo esc_url($profile); ?>"><?php echo Celestin_Review_Tasks::nav_icon('appearance'); ?><span>Paramètres</span><svg class="cel-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg></a></div></details>
<script>(()=>{const menu=document.getElementById('cel-accounts'),list=document.getElementById('cel-saved-accounts'),current=<?php echo wp_json_encode(['name'=>$name,'role'=>$role,'email'=>$email],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>,connected=<?php echo wp_json_encode($connectedEmail,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>,target=<?php echo wp_json_encode($switch); ?>;let accounts=[];try{const stored=JSON.parse(localStorage.getItem('cel-review-known-accounts')||'[]');if(Array.isArray(stored))accounts=stored.filter(x=>x&&typeof x.email==='string'&&typeof x.name==='string');if(current.email){accounts=[current,...accounts.filter(x=>x.email!==current.email)].slice(0,6);localStorage.setItem('cel-review-known-accounts',JSON.stringify(accounts));}}catch(e){}const seen=new Set([current.email,connected].map(x=>String(x).trim().toLowerCase()));for(const account of accounts){const email=account.email.trim().toLowerCase();if(!email||seen.has(email))continue;seen.add(email);const a=document.createElement('a'),icon=document.createElement('span'),info=document.createElement('span'),name=document.createElement('b'),role=document.createElement('small'),chevron=document.createElement('span');a.className='cel-account-row';a.href=target;icon.className='cel-initial';icon.textContent=account.name.slice(0,1).toUpperCase();name.textContent=account.name;role.textContent=account.role==='Relectrice'||account.role==='Relecteur'?account.role+' · Connexion requise':'Connexion requise';chevron.className='cel-chevron-css';chevron.setAttribute('aria-hidden','true');info.append(name,role);a.append(icon,info,chevron);a.addEventListener('click',()=>{try{sessionStorage.setItem('cel-review-switch-email',account.email)}catch(e){}});list.append(a);}document.addEventListener('click',e=>{if(!menu.contains(e.target))menu.open=false});document.addEventListener('keydown',e=>{if(e.key==='Escape'&&menu.open){menu.open=false;menu.querySelector('summary').focus()}})})();</script>
<?php
 }
 static function menu(): void {
  $hook=add_menu_page('Espace relecture','Espace relecture','manage_options',self::SLUG,[self::class,'admin'],'dashicons-visibility',4);
  add_submenu_page(self::SLUG,'Comptes et accès','Comptes et accès','manage_options',self::SLUG,[self::class,'admin']);
  add_submenu_page(self::SLUG,'Avatars','Avatars','manage_options','cel-review-avatars',[self::class,'admin_avatar_page']);
  add_submenu_page(self::SLUG,'Application iPhone','Application iPhone','manage_options','cel-review-install',[self::class,'install_page']);
  add_submenu_page(self::SLUG,'Notifications','Notifications','manage_options','cel-review-notifications',['Celestin_Review_Push','admin']);
  add_submenu_page(self::SLUG,'Gestion des versions','Gestion des versions','manage_options','cel-review-versions',['Celestin_Review_Versions','admin']);
  add_submenu_page(self::SLUG,'Demandes et retours','Demandes et retours','manage_options','cel-review-tasks',['Celestin_Review_Tasks','admin']);
  if($hook){
   add_action('load-'.$hook,static function(){nocache_headers();wp_enqueue_media();});
  }
 }
 static function cookie($value,$expiry): bool {
  return setcookie(self::COOKIE,$value,['expires'=>$expiry,'path'=>self::path(),'secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
 }
 static function account($person): array {
  $a=get_option(self::key('account',$person),[]);
  return is_array($a)?$a:[];
 }
 static function disabled($person): bool {return self::trashed($person)||(bool)get_option(self::key('disabled',$person),false);}
 static function email($raw): string {
  if(!is_string($raw))return '';
  $raw=strtolower(trim(wp_unslash($raw)));
  return strlen($raw)<=254&&is_email($raw)?$raw:'';
 }
 static function password($name='password'): string {
  $raw=$_POST[$name]??'';
  return is_string($raw)?wp_unslash($raw):'';
 }
 static function redirect($part=''): void {wp_safe_redirect(self::url($part),303);exit;}
 static function session_records($person,$stored=null): array {
  $stored=$stored??get_option(self::key('session',$person),[]);
  if(!is_array($stored))return [];
  $a=self::account($person);$version=(string)($a['version']??'');$out=[];
  $records=array_merge([$stored],is_array($stored['devices']??null)?$stored['devices']:[]);
  foreach($records as $r){
   if(!is_array($r)||empty($r['hash'])||($r['expires']??0)<=time()||!hash_equals($version,(string)($r['version']??'')))continue;
   unset($r['devices']);$out[$r['hash']]=$r;
  }return $out;
 }
 static function session_for_hash($person,$hash): array {
  if(!$hash||self::disabled($person))return [];
  return self::session_records($person)[$hash]??[];
 }
 static function pack_sessions($records): array {
  $records=array_values($records);$first=array_shift($records)?:[];if($first)$first['devices']=$records;return $first;
 }
 static function issue_session($person,$verifiedEmail=''): bool {
  self::clear_bridge_on_reader_change($person);
  if(self::disabled($person))return false;
  $token=bin2hex(random_bytes(32));$a=self::account($person);if(!$a&&!is_email($verifiedEmail))return false;
  $expiry=time()+($a?self::SESSION_TTL:15*MINUTE_IN_SECONDS);
  $record=['hash'=>self::digest($token),'expires'=>$expiry,'created'=>time(),'version'=>$a['version']??''];
  if(!$a)$record['verified_email']=$verifiedEmail;
  $key=self::key('session',$person);$saved=false;
  for($i=0;$i<4;$i++){
   $old=get_option($key,null);$previous=$a?self::session_records($person,$old??[]):[];
   $next=self::pack_sessions(array_slice([$record['hash']=>$record]+$previous,0,8,true));
   $saved=$old===null?add_option($key,$next,'',false):self::replace_record($key,$old,$next);
   if($saved)break;
  }
  if(!$saved)return false;
  if(!self::cookie($person.'.'.$token,$expiry)){self::revoke_session_token($person,$record['hash']);return false;}
  return true;
 }
 static function revoke_session_token($person,$hash): void {
  if(!$hash)return;$key=self::key('session',$person);
  for($i=0;$i<4;$i++){
   $old=get_option($key,null);if(!is_array($old))return;
   $records=self::session_records($person,$old);if(!isset($records[$hash]))return;
   unset($records[$hash]);$ok=$records?self::replace_record($key,$old,self::pack_sessions($records)):self::consume($key,$old);if($ok)break;
  }
  $push=get_option(self::key('push',$person),[]);
  if(is_array($push)&&hash_equals($hash,(string)($push['session']??'')))self::consume(self::key('push',$person),$push);
 }
 static function replace_record($key,$old,$new): bool {
  global $wpdb;
  $changed=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s",maybe_serialize($new),$key,maybe_serialize($old)));
  wp_cache_delete($key,'options');wp_cache_delete('notoptions','options');
  return $changed===1;
 }
 static function session(): string {
  $cookie=$_COOKIE[self::COOKIE]??'';
  if(!is_string($cookie)||!preg_match('/^(pierre|elyse|r_[a-f0-9]{16})\.([a-f0-9]{64})$/D',$cookie,$m))return '';
  $person=$m[1];$hash=self::digest($m[2]);$record=self::session_for_hash($person,$hash);
  if(!$record)return '';$account=self::account($person);
  if(!$account)return !empty($record['verified_email'])&&is_email($record['verified_email'])?$person:'';
  if(($record['expires']??0)<time()+self::SESSION_TTL-self::RENEW_AFTER){
   $key=self::key('session',$person);$old=get_option($key,[]);$records=self::session_records($person,$old);
   if(isset($records[$hash])){$records[$hash]['expires']=time()+self::SESSION_TTL;if(self::replace_record($key,$old,self::pack_sessions($records)))self::cookie($cookie,$records[$hash]['expires']);}
  }
  return $person;
 }
 static function origin_ok(): bool {
  $expected=wp_parse_url(self::url());
  $source=$_SERVER['HTTP_ORIGIN']??($_SERVER['HTTP_REFERER']??'');
  if(!is_string($source)||!$source)return false;
  $actual=wp_parse_url($source);
  return is_array($actual)&&($actual['scheme']??'')==='https'&&strtolower($actual['host']??'')===strtolower($expected['host']??'')&&($actual['port']??443)===($expected['port']??443);
 }
 static function consume($key,$record): bool {
  // A conditional DELETE makes the invitation single-use, even on concurrent requests.
  global $wpdb;
  $deleted=$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s",$key,maybe_serialize($record)));
  wp_cache_delete($key,'options');wp_cache_delete('notoptions','options');
  return $deleted===1;
 }
 static function login(): string {
  $raw=$_POST['code']??'';
  $code=is_string($raw)?strtoupper(preg_replace('/[\s-]+/','',wp_unslash($raw))):'';
  $fails=(int)get_transient('cel_review_login_failures');
  if($fails>=20)return 'Trop de tentatives. Réessaie dans quelques minutes.';
  if(preg_match('/^[A-F0-9]{16}$/D',$code)){
   foreach(self::people() as $person=>$name){
    $key=self::key('invite',$person);$record=get_option($key,[]);
    if(!is_array($record)||($record['expires']??0)<=time()||!hash_equals((string)($record['hash']??''),self::digest($code)))continue;
    $email=self::email($record['email']??'');
    if(!$email||self::disabled($person)||self::account($person)||!self::consume($key,$record))break;
    if(!self::issue_session($person,$email))return 'Connexion impossible. Demande un nouveau code.';
    delete_transient('cel_review_login_failures');
    wp_safe_redirect(self::url(),303);exit;
   }
  }
  set_transient('cel_review_login_failures',$fails+1,10*MINUTE_IN_SECONDS);
  return 'Code invalide, expiré ou déjà utilisé.';
 }
 static function register_account($person): string {
  if(self::disabled($person)||self::account($person))return 'Ce profil dispose déjà d’un compte.';
  $session=get_option(self::key('session',$person),[]);$email=self::email($session['verified_email']??'');$password=self::password();
  if(self::session()!==$person||!$email||($session['expires']??0)<=time())return 'Ton invitation a expiré. Demande un nouveau code.';
  if(!hash_equals($email,self::email($_POST['email']??'')))return 'Utilise l’adresse e-mail validée par ton invitation.';
  if(strlen($password)<12||strlen($password)>72||$password!==self::password('confirmation'))return 'Choisis un mot de passe de 12 à 72 octets et confirme-le à l’identique.';
  $emailKey='cel_review_email_'.self::digest($email);
  // Reserve the email atomically so the two profiles cannot claim the same address.
  if(!add_option($emailKey,$person,'',false)&&get_option($emailKey)!==$person)return 'Cette adresse est déjà utilisée.';
  $key=self::key('account',$person);
  $account=['email'=>$email,'password'=>wp_hash_password($password),'version'=>bin2hex(random_bytes(16)),'created'=>time(),'email_verified_at'=>time()];
  if(self::disabled($person)||!add_option($key,$account,'',false)){
   if(!self::account($person)||self::account($person)['email']!==$email)delete_option($emailKey);
   return 'Impossible de créer le compte. Réessaie.';
  }
  delete_option(self::key('invite',$person));
  if(self::reviewer_email($email,self::name_fields($person)['first'],'welcome'))update_option(self::key('welcome_sent',$person),time(),false);
  if(!self::issue_session($person))return 'Compte créé. Reconnecte-toi avec ton e-mail et ton mot de passe.';
  self::redirect();return '';
 }
 static function credentials(): string {
  $fails=(int)get_transient('cel_review_password_failures');
  if($fails>=20)return 'Trop de tentatives. Réessaie dans quelques minutes.';
  $email=self::email($_POST['email']??'');$pw=self::password();
  if($email&&strlen($pw)<=72&&$pw!==''){
   foreach(self::people() as $person=>$name){
    $a=self::account($person);
    if(!self::disabled($person)&&$a&&hash_equals((string)$a['email'],$email)&&wp_check_password($pw,$a['password'])){
     if(!self::issue_session($person))return 'Connexion impossible. Réessaie.';
     delete_transient('cel_review_password_failures');self::redirect();
    }
   }
  }
  set_transient('cel_review_password_failures',$fails+1,10*MINUTE_IN_SECONDS);
  return 'Identifiants de relecture incorrects ou compte désactivé. Pour utiliser tes identifiants WordPress, choisis Administration relecture.';
 }
 static function send_reset_email($email,$name,$url): bool {
  $icon=get_site_icon_url(180,self::url('icon-180.png'));
  $safeName=esc_html($name);$safeUrl=esc_url($url);
  $html='<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="margin:0;padding:0;background:#f6f5ee;color:#292929;font-family:Arial,sans-serif"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f6f5ee"><tr><td align="center" style="padding:28px 12px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#fffefa;border:1px solid #e8dfd3;border-radius:16px;overflow:hidden"><tr><td align="center" style="background:#f9ddbd;padding:26px 20px"><img src="'.esc_url($icon).'" alt="" width="68" height="68" style="display:block;border-radius:14px;margin:0 auto 12px"><strong style="font-size:23px;color:#292929">Célestin le renardeau</strong><p style="font-size:13px;margin:7px 0 0;color:#666666">Espace privé de relecture</p></td></tr><tr><td style="padding:28px 24px;font-size:16px;line-height:1.6"><h1 style="font-size:24px;line-height:1.3;margin:0 0 20px;color:#292929">Un nouveau mot de passe</h1><p>Bonjour '.$safeName.',</p><p>Un petit oubli ? Pas de souci, Célestin t’attend ! Tu as demandé à réinitialiser ton mot de passe pour retrouver ton espace de relecture.</p><table role="presentation" cellspacing="0" cellpadding="0" style="margin:24px auto"><tr><td bgcolor="#E98932" style="border-radius:10px"><a href="'.$safeUrl.'" style="display:inline-block;padding:15px 22px;color:#292929;text-decoration:none;font-weight:bold">Choisir mon nouveau mot de passe</a></td></tr></table><p style="color:#666666;font-size:14px">Ce lien est personnel, utilisable une seule fois et valable pendant 30 minutes. Si tu n’es pas à l’origine de cette demande, ignore simplement ce message : ton mot de passe restera inchangé.</p><p style="font-size:13px;color:#666666;overflow-wrap:anywhere;word-break:break-all">Si le bouton ne fonctionne pas, copie ce lien dans ton navigateur :<br><a style="color:#a65512" href="'.$safeUrl.'">'.$safeUrl.'</a></p><p>À très vite pour de nouvelles aventures !<br><strong>Célestin et son équipe</strong></p></td></tr><tr><td align="center" style="background:#e98932;padding:15px;color:#292929;font-size:12px">Célestin le renardeau · Espace de relecture</td></tr></table></td></tr></table></body></html>';
  return wp_mail($email,'Célestin — Réinitialise ton mot de passe',$html,['Content-Type: text/html; charset=UTF-8']);
 }
 static function reset_request(): string {
  $message='Si un compte actif correspond à cette adresse, un lien de réinitialisation lui sera envoyé.';
  $email=self::email($_POST['email']??'');if(!$email)return $message;
  $rate='cel_review_mail_'.substr(self::digest($email),0,32);
  if(get_transient($rate))return $message;
  set_transient($rate,1,5*MINUTE_IN_SECONDS);
  foreach(self::people() as $person=>$name){
   $a=self::account($person);
   if(self::disabled($person)||!$a||!hash_equals((string)$a['email'],$email))continue;
   $token=bin2hex(random_bytes(32));
   $record=['hash'=>self::digest($token),'version'=>$a['version'],'expires'=>time()+30*MINUTE_IN_SECONDS];
   $key=self::key('reset',$person);
   if(update_option($key,$record,false)){
    $url=add_query_arg(['reset'=>$person.'.'.$token],self::url());
    $sent=self::send_reset_email($email,self::name_fields($person)['first']?:$name,$url);
    if(!$sent)self::consume($key,$record);
   }
   break;
  }
  return $message;
 }
 static function reset_record($raw): array {
  if(!is_string($raw)||!preg_match('/^(pierre|elyse|r_[a-f0-9]{16})\.([a-f0-9]{64})$/D',$raw,$m))return [];
  $person=$m[1];$a=self::account($person);$r=get_option(self::key('reset',$person),[]);
  if(self::disabled($person)||!$a||!is_array($r)||($r['expires']??0)<=time()||!hash_equals((string)($r['hash']??''),self::digest($m[2]))||!hash_equals((string)$a['version'],(string)($r['version']??'')))return [];
  return [$person,$a,$r];
 }
 static function reset_password($raw): string {
  $valid=self::reset_record($raw);
  if(!$valid)return 'Ce lien est invalide ou expiré. Demande un nouveau lien.';
  $pw=self::password();
  if(strlen($pw)<12||strlen($pw)>72||$pw!==self::password('confirmation'))return 'Choisis un mot de passe de 12 à 72 octets et confirme-le à l’identique.';
  [$person,$old,$record]=$valid;
  if(!self::consume(self::key('reset',$person),$record))return 'Ce lien a déjà été utilisé.';
  $new=$old;$new['password']=wp_hash_password($pw);$new['version']=bin2hex(random_bytes(16));
  if(!self::replace_record(self::key('account',$person),$old,$new))return 'Impossible de modifier le mot de passe. Demande un nouveau lien.';
  delete_option(self::key('session',$person));Celestin_Review_Push::clear($person);self::cookie('',time()-3600);
  wp_safe_redirect(add_query_arg('changed','1',self::url()),303);exit;
 }
 static function change_password($person): string {
  $old=self::account($person);$pw=self::password();$current=self::password('current_password');
  if(!$old||strlen($current)>72||!wp_check_password($current,$old['password']))return 'Le mot de passe actuel est incorrect.';
  if(strlen($pw)<12||strlen($pw)>72||$pw!==self::password('confirmation'))return 'Choisis un mot de passe de 12 à 72 octets et confirme-le à l’identique.';
  $new=$old;$new['password']=wp_hash_password($pw);$new['version']=bin2hex(random_bytes(16));
  if(!self::replace_record(self::key('account',$person),$old,$new))return 'Impossible de modifier le mot de passe. Réessaie.';
  delete_option(self::key('reset',$person));
  if(!self::issue_session($person)){self::cookie('',time()-3600);self::redirect();}
  wp_safe_redirect(add_query_arg(['view'=>'profile','settings'=>'password','updated'=>1],self::url()),303);exit;
 }
 static function route(): void {
  $request=(string)wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
  $base=self::path();
  if($request===rtrim($base,'/')){wp_safe_redirect(self::url(),302);exit;}
  if(!str_starts_with($request,$base))return;
  $part=substr($request,strlen($base));
  nocache_headers();
  header('X-Robots-Tag: noindex, nofollow, noarchive');
  header('X-Content-Type-Options: nosniff');
  header('X-Frame-Options: DENY');
  header('Referrer-Policy: same-origin');
  header('Cache-Control: private, no-store, max-age=0',true);
  if(!is_ssl()){status_header(403);header('Content-Type: text/plain; charset=UTF-8');echo 'Connexion HTTPS requise.';exit;}
  if(in_array($part,['manifest.webmanifest','gestion/manifest.webmanifest'],true)){
   $adminManifest=$part==='gestion/manifest.webmanifest';$start=$adminManifest?$base.'gestion/':$base;
   header('Content-Type: application/manifest+json; charset=UTF-8');
   $icons=[];foreach([192,512] as $n)$icons[]=['src'=>get_site_icon_url($n,self::url('icon-'.$n.'.png')),'sizes'=>$n.'x'.$n,'type'=>'image/png'];
   echo wp_json_encode(['id'=>$start,'name'=>$adminManifest?'Célestin — Gestion':'Célestin','short_name'=>$adminManifest?'Mes relectures':'Célestin','start_url'=>$start,'scope'=>$start,'display'=>'standalone','background_color'=>'#fff9f1','theme_color'=>'#e98932','lang'=>'fr','icons'=>$icons],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);exit;
  }
  if(in_array($part,['sw.js','gestion/sw.js'],true)){
   header('Content-Type: application/javascript; charset=UTF-8');
   // No cache storage or offline access to any private content.
   Celestin_Review_Push::worker($part==='gestion/sw.js');exit;
  }
  if(preg_match('/^icon-(180|192|512)\.png$/D',$part,$m)){self::icon((int)$m[1]);exit;}
  if($part==='interface'){self::switch_interface();exit;}
  if($part==='gestion'){wp_safe_redirect(self::url('gestion/'),302);exit;}
  if($part==='gestion/'){add_action('init',[self::class,'management'],50);return;}
  if(in_array($part,['badge','gestion/badge'],true)){add_action('init',static function()use($part){Celestin_Review_Push::badge_api($part==='gestion/badge'?'admin':self::session());exit;},50);return;}
  if($part==='gestion/push'){Celestin_Review_Push::api('admin');exit;}
  if($part==='push'){Celestin_Review_Push::api(self::session());exit;}
  if($part==='task'){Celestin_Review_Tasks::api(self::session());exit;}
  if(in_array($part,['attachment','page-image','media'],true)){add_action('init',static function()use($part){if($part==='attachment')Celestin_Review_Tasks::attachment_route(self::session());if($part==='page-image')Celestin_Review_Tasks::page_route(self::session());header('X-Frame-Options: SAMEORIGIN',true);Celestin_Review_Tasks::media_route(self::session());exit;},50);return;}
  if($part!==''){status_header(404);header('Content-Type: text/plain; charset=UTF-8');echo 'Page introuvable.';exit;}
  $error='';$notice='';$person=self::session();
  $reset=is_string($_GET['reset']??null)?wp_unslash($_GET['reset']):'';
  if(isset($_GET['changed']))$notice='Mot de passe modifié. Tu peux te reconnecter.';
  if($reset&&!self::reset_record($reset)){$reset='';$error='Ce lien est invalide ou expiré. Demande un nouveau lien.';}
  if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
   if(!self::origin_ok()){status_header(403);echo 'Requête refusée.';exit;}
   $action=$_POST['review_action']??'';
   if($action==='login'&&(!$person||isset($_GET['switch'])))$error=self::login();
   elseif($action==='credentials'&&(!$person||isset($_GET['switch'])))$error=self::credentials();
   elseif($action==='register'&&$person)$error=self::register_account($person);
   elseif($action==='reset_request')$notice=self::reset_request();
   elseif($action==='reset_password'){
    $reset=is_string($_POST['reset']??null)?wp_unslash($_POST['reset']):'';
    $error=self::reset_password($reset);if(!self::reset_record($reset))$reset='';
   }
   elseif($action==='change_password'&&$person)$error=self::change_password($person);
   elseif($action==='avatar'&&$person)self::change_avatar($person);
   elseif($action==='logout'&&$person){
    // Revoke only the authenticated token, never a more recent replacement.
    $cookie=$_COOKIE[self::COOKIE]??'';$token=explode('.',$cookie,2)[1]??'';
    if($token)self::revoke_session_token($person,self::digest($token));
    self::cookie('',time()-3600);wp_safe_redirect(self::url(),303);exit;
   }
  }
  header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; worker-src 'self'; manifest-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
  header('Content-Type: text/html; charset=UTF-8');self::screen($person,$error,$notice,$reset);exit;
 }
 static function management_login(): void {
  $base=self::url('gestion/');$logged=is_user_logged_in();$icon=get_site_icon_url(180,self::url('icon-180.png'));
  header('Content-Type: text/html; charset=UTF-8');
  header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; manifest-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
  ?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="robots" content="noindex,nofollow,noarchive"><meta name="theme-color" content="#e98932"><meta name="apple-mobile-web-app-capable" content="yes"><link rel="manifest" href="<?php echo esc_url(self::url('gestion/manifest.webmanifest')); ?>"><link rel="apple-touch-icon" href="<?php echo esc_url($icon); ?>"><title>Célestin — Connexion administratrice</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f6f5ee;color:#292929;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}main{max-width:480px;margin:auto;padding:calc(30px + env(safe-area-inset-top)) 24px calc(25px + env(safe-area-inset-bottom))}header{display:flex;align-items:center;gap:14px;margin:12px 0 30px}header img{width:60px;height:60px;border-radius:14px}h1{font-size:22px;line-height:1.3;margin:0}header small{color:#666;display:block;margin-top:3px}h2{font-size:20px;margin:0 0 12px}.panel{padding:22px;border:1px solid #e5dfd4;background:#fffdfa;border-radius:14px}label{display:block;font-weight:600;margin-bottom:6px}input:not([type=checkbox]){width:100%;padding:12px;border:1px solid #cfc7bc;border-radius:9px;font:inherit;background:#fff;color:#292929}input[type=submit],.primary{background:#e98932!important;color:#292929!important;border:1px solid #e98932!important;font-weight:650!important;cursor:pointer;text-align:center;display:block;width:100%;padding:13px;border-radius:9px;text-decoration:none}.login-remember label{display:flex;align-items:center;gap:8px;font-size:14px;font-weight:400}.secondary-link{display:block;color:#9a4c10;text-decoration:underline;margin-top:14px;text-align:center;font-size:14px}.sub{color:#666;font-size:14px}.back{display:block;margin-top:20px;color:#292929;text-decoration:none;text-align:center}input:focus-visible,a:focus-visible{outline:2px solid #e98932;outline-offset:3px}@media(prefers-color-scheme:dark){body{background:#202020;color:#f4f4f4}.panel{background:#2c2c2c;border-color:#565656}input:not([type=checkbox]){background:#383838;color:#f4f4f4;border-color:#666}header small,.sub{color:#c4c4c4}.secondary-link{color:#ffb875}.back{color:#f4f4f4}}
</style></head><body><main><header><img src="<?php echo esc_url($icon); ?>" alt=""><div><h1>Célestin le renardeau</h1><small>Espace administratrice</small></div></header>
<section class="panel"><h2>Se connecter</h2>
<?php if($logged): ?>
<p>Le compte WordPress actuellement connecté ne dispose pas des droits nécessaires pour gérer les relectures.</p><a class="primary" href="<?php echo esc_url(wp_logout_url($base)); ?>">Changer de compte</a>
<?php else: ?>
<p class="sub">Utilise ton compte administrateur habituel, ou les identifiants d’un compte réservé à la gestion des relectures.</p>
<?php wp_login_form(['redirect'=>$base,'remember'=>true,'value_remember'=>true,'label_username'=>'Adresse e-mail ou identifiant','label_password'=>'Mot de passe','label_remember'=>'Rester connectée','label_log_in'=>'Me connecter','id_username'=>'cel-admin-login','id_password'=>'cel-admin-password','id_submit'=>'cel-admin-submit']); ?>
<a class="secondary-link" href="<?php echo esc_url(wp_lostpassword_url($base)); ?>">Mot de passe oublié ?</a><a class="secondary-link" href="<?php echo esc_url(wp_login_url($base)); ?>">Autre méthode de connexion WordPress</a>
<?php endif; ?></section><a class="back" href="<?php echo esc_url(self::url()); ?>">← Espace de relecture</a><?php self::fox_footer(); ?></main></body></html>
<?php
 }
 static function management(): void {
  if(!self::can_manage()){self::management_login();exit;}
  require_once __DIR__.'/review-center.php';
  Celestin_Review_Center::management();exit;
 }
 static function icon($size): void {
  // Neutral fallback until an official WordPress site icon is configured.
  $im=imagecreatetruecolor($size,$size);$bg=imagecolorallocate($im,250,234,217);$ink=imagecolorallocate($im,117,66,31);
  imagefill($im,0,0,$bg);
  imagefilledellipse($im,(int)($size/2),(int)($size/2),(int)($size*.72),(int)($size*.72),$ink);
  imagefilledellipse($im,(int)($size/2),(int)($size/2),(int)($size*.46),(int)($size*.46),$bg);
  imagefilledrectangle($im,(int)($size*.51),(int)($size*.36),(int)($size*.90),(int)($size*.64),$bg);
  header('Content-Type: image/png');imagepng($im);imagedestroy($im);
 }
 static function avatar($person,$size=60): string {
  $id=absint(self::profiles()[$person]??0);
  $src=self::avatar_url($id);$image=$src?'<img src="'.esc_url($src).'" alt="" style="width:'.(int)$size.'px;height:'.(int)$size.'px;object-fit:cover;border-radius:50%;">':'';
  return $image?:'<span class="review-avatar" style="display:inline-grid;place-items:center;width:'.$size.'px;height:'.$size.'px;border-radius:50%;background:#f4e3d1;color:#e98932;font-size:24px;font-weight:700">'.esc_html(mb_strtoupper(mb_substr(self::name_fields($person)['first']?:'R',0,1))).'</span>';
 }
 static function fox_footer(): void {
  // The ears and the navigation form one continuous orange silhouette, like the public footer.
  ?>
  <style>
  .cel-review-fox-footer{display:block;width:min(100%,120px);margin:20px auto 0;padding:0;line-height:0;pointer-events:none;color:#e98932}
  .rv-nav>.cel-review-fox-footer,.rm-nav>.cel-review-fox-footer{position:absolute;bottom:calc(100% - 2px);left:50%;transform:translateX(-50%);width:120px;max-width:30vw;margin:0;padding:0;z-index:0;color:inherit}
  body:has(.rv-nav) main,body:has(.rm-nav) main{padding-bottom:calc(120px + env(safe-area-inset-bottom))}
  body:not(:has(.rv-nav,.rm-nav)) main{min-height:100dvh;display:flex;flex-direction:column}
  body:not(:has(.rv-nav,.rm-nav)) .cel-review-fox-footer{margin:auto auto 0}
  .cel-review-fox-footer svg{display:block;width:100%;height:auto}
  body :is(.rv-nav,.rm-nav),body[data-theme] :is(.rv-nav,.rm-nav){background:#e98932;color:#e98932;border:0;box-shadow:none;filter:drop-shadow(0 -5px 8px rgba(0,0,0,.15));overflow:visible}
  body :is(.rv-nav,.rm-nav) a,body[data-theme] :is(.rv-nav,.rm-nav) a{color:#292929;border-radius:10px;position:relative;z-index:1}
  body :is(.rv-nav,.rm-nav) a[aria-current=page],body[data-theme] :is(.rv-nav,.rm-nav) a[aria-current=page]{color:#292929;background:#fff9f155;font-weight:700}
  body :is(.rv-nav,.rm-nav) a:focus-visible{outline:2px solid #e98932;outline-offset:-2px}
  </style>
  <footer class="cel-review-fox-footer" aria-hidden="true"><svg viewBox="0 0 800 200" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none"><path fill="currentColor" d="M0 200 C45 197 85 185 112 164 C98 135 84 75 92 26 Q96 3 116 8 C181 26 253 74 320 114 L344 108 Q312 83 332 85 Q353 84 384 98 Q350 60 372 67 Q397 72 432 92 Q404 43 424 53 C455 67 478 90 520 108 C584 43 655 12 704 7 Q727 3 735 24 C759 82 745 130 720 164 Q757 190 800 200 Z"/></svg></footer>
  <script>(()=>{const attach=()=>{const nav=document.querySelector('.rv-nav,.rm-nav'),footer=document.querySelector('.cel-review-fox-footer');if(nav&&footer&&footer.parentNode!==nav)nav.append(footer);};if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',attach,{once:true});else attach();})();</script>
  <?php
 }
 static function screen($person,$error,$notice='',$reset=''): void {
  $icon=get_site_icon_url(180,self::url('icon-180.png'));$switch=isset($_GET['switch'])&&$_GET['switch']==='1';$loginUrl=$switch?add_query_arg('switch','1',self::url()):self::url();
  ?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow,noarchive"><meta name="theme-color" content="#fff9f1"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="Célestin"><meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="stylesheet" href="<?php echo esc_url(includes_url('css/dashicons.min.css')); ?>"><link rel="manifest" href="<?php echo esc_url(self::url('manifest.webmanifest')); ?>"><link rel="apple-touch-icon" href="<?php echo esc_url($icon); ?>"><title>Célestin — Espace privé</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#fff9f1;color:#292929;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}main{max-width:520px;margin:auto;padding:calc(30px + env(safe-area-inset-top)) 22px calc(28px + env(safe-area-inset-bottom))}header{display:flex;align-items:center;gap:14px;margin-bottom:34px}header img{width:64px;height:64px;border-radius:17px}h1{font-size:23px;line-height:1.2;margin:0;color:#e98932}h2{font-size:22px;margin:0 0 12px;color:#e98932}p{margin:8px 0 16px}.sub{color:#666666;font-size:14px}.panel{background:#fff;border:1px solid #e8d9c9;border-radius:17px;padding:22px;margin:18px 0}label{display:block;font-weight:600;margin-bottom:8px}input,button{width:100%;font:inherit;border-radius:10px;padding:13px;border:1px solid #d5c1ad}input{font-size:16px;background:#fffcf8;margin-bottom:12px}#code{letter-spacing:1px;text-transform:uppercase}.success{color:#35623c}details summary{cursor:pointer;color:#e98932;font-weight:600}details form{margin-top:12px}button{background:#e98932;color:#292929;font-weight:600;margin-top:12px;border-color:#e98932;cursor:pointer}.secondary{background:transparent;color:#e98932}.error{color:#a1272b}.profile{display:flex;align-items:center;gap:13px;margin:10px 0}.empty{text-align:center;padding:24px 12px}.empty b{display:block;font-size:19px;color:#e98932}.install{font-size:14px;color:#666666}.install strong{display:block;margin-bottom:6px}#install{position:relative;padding-right:66px}#install[hidden]{display:none!important}#install-dismiss{position:absolute;top:9px;right:9px;width:44px;height:44px;display:grid;place-items:center;margin:0;padding:0;border:0;border-radius:9px;background:transparent;color:var(--ink,#666666);font-size:26px;line-height:1}#install-dismiss:focus-visible{outline:2px solid var(--green,#e98932);outline-offset:1px}#install-dismiss:hover{background:var(--soft,#f4e3d1)}footer{font-size:12px;color:#666666;text-align:center;margin-top:26px}
 .cel-invite h2{color:#292929}.cel-invite{border-color:#e8dfd3}.cel-login-existing summary,.cel-forgot summary{color:#292929;display:flex;align-items:center;justify-content:space-between;list-style:none;gap:12px}.cel-login-existing summary::-webkit-details-marker,.cel-forgot summary::-webkit-details-marker{display:none}.cel-login-existing summary:after,.cel-forgot summary:after{content:"›";font-size:24px;color:#e98932;line-height:1}.cel-login-existing[open] summary:after,.cel-forgot[open] summary:after{transform:rotate(90deg)}.cel-login-existing summary:focus-visible,.cel-forgot summary:focus-visible{outline:2px solid #e98932;outline-offset:4px;border-radius:4px}.cel-login-existing form,.cel-forgot form{margin-top:20px}.cel-forgot p{margin-top:14px}
.cel-switch-back{display:inline-block;margin-bottom:12px;color:#292929;text-decoration:none;font-weight:600}.cel-admin-entry{display:flex;align-items:center;gap:12px;padding:14px;margin:18px 0 24px;border:1px solid #e8d9c9;border-radius:12px;background:#fae8d5;color:#292929;text-decoration:none}.cel-admin-entry>span:nth-child(2){flex:1;min-width:0}.cel-admin-entry strong,.cel-admin-entry small{display:block;overflow-wrap:anywhere}.cel-admin-entry small{font-size:13px;font-weight:400;color:#555;margin-top:3px}.cel-admin-entry svg{width:20px;height:20px;flex:none}.cel-admin-entry-icon{display:inline-grid;place-items:center;flex:none;width:36px;height:36px;color:#9a4c10;background:#fffdfa;border-radius:9px}.cel-review-login-heading{font-size:17px;margin:0;color:#292929}.cel-admin-entry:focus-visible,.cel-switch-back:focus-visible{outline:2px solid #e98932;outline-offset:3px}.cel-review-login-heading+.cel-invite{margin-top:10px}
</style></head><body><main>
<?php if(!$person||!self::account($person)): ?><header><img alt="" src="<?php echo esc_url($icon); ?>"><div><h1>Célestin le renardeau</h1><div class="sub">Espace privé de relecture</div></div></header><?php endif; ?>
<?php if($error): ?><p role="alert" class="error"><?php echo esc_html($error); ?></p><?php endif; ?>
<?php if($notice): ?><p role="status" class="success"><?php echo esc_html($notice); ?></p><?php endif; ?>
<?php if($reset): ?>
<section class="panel"><h2>Nouveau mot de passe</h2><form method="post" action="<?php echo esc_url(self::url()); ?>"><input type="hidden" name="review_action" value="reset_password"><input type="hidden" name="reset" value="<?php echo esc_attr($reset); ?>"><?php self::password_fields(); ?><button>Enregistrer le mot de passe</button></form></section>
<?php elseif($person&&!self::account($person)): ?>
<section class="panel"><h2>Bienvenue, <?php echo esc_html(self::name_fields($person)['first']); ?> !</h2><p>Ton invitation et ton adresse e-mail sont vérifiées. Il ne te reste plus qu’à choisir ton mot de passe.</p><form method="post" action="<?php echo esc_url(self::url()); ?>"><input type="hidden" name="review_action" value="register"><label for="register_email">Adresse e-mail vérifiée</label><input id="register_email" type="email" name="email" autocomplete="email" value="<?php echo esc_attr(get_option(self::key('session',$person),[])['verified_email']??''); ?>" readonly required><?php self::password_fields(); ?><button>Créer mon compte</button></form></section>
<?php elseif($person&&!$switch): ?>
<?php Celestin_Review_Tasks::screen($person); ?>
<?php else: ?>
<?php if($switch): ?><a class="cel-switch-back" href="<?php echo esc_url($person?self::url():self::url('gestion/')); ?>">← Retour</a><h1>Ajouter ou changer de compte</h1>
<a class="cel-admin-entry" href="<?php echo esc_url(self::url('gestion/')); ?>"><span class="cel-admin-entry-icon"><?php echo Celestin_Review_Tasks::nav_icon('reviews'); ?></span><span><strong>Administration relecture</strong><small>Connexion avec tes identifiants du site WordPress</small></span><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></a>
<h2 class="cel-review-login-heading">Compte relecteur ou relectrice</h2><?php endif; ?>
<section class="panel cel-invite"><h2>J’ai un code d’invitation</h2><p class="sub">Bienvenue dans l’aventure ! Saisis ton code pour rejoindre l’espace de relecture de Célestin.</p><form method="post" action="<?php echo esc_url($loginUrl); ?>"><input type="hidden" name="review_action" value="login"><label for="code">Code d’invitation</label><input id="code" name="code" placeholder="XXXX-XXXX-XXXX-XXXX" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" maxlength="24" required><button type="submit">Rejoindre l’aventure</button></form></section>
<details class="panel cel-login-existing" id="cel-login-existing"<?php if(($_POST['review_action']??'')==='credentials'||isset($_GET['changed']))echo ' open'; ?>><summary>Se connecter avec un compte relecteur</summary><form method="post" action="<?php echo esc_url($loginUrl); ?>"><input type="hidden" name="review_action" value="credentials"><label for="login_email">Adresse e-mail</label><input id="login_email" name="email" type="email" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="254" required><label for="login_password">Mot de passe</label><input id="login_password" name="password" type="password" autocomplete="current-password" maxlength="72" required><button type="submit">Se connecter</button></form></details>
<?php if(!$switch&&($_POST['review_action']??'')==='credentials'&&$error): ?><p class="sub">Tu utilises un compte administrateur du site ? <a href="<?php echo esc_url(self::url('gestion/')); ?>">Ouvrir la connexion administratrice</a>.</p><?php endif; ?>
<details class="panel cel-forgot" id="cel-forgot"<?php if(($_POST['review_action']??'')==='reset_request')echo ' open'; ?>><summary>Mot de passe oublié ?</summary><p class="sub">Renseigne ton adresse e-mail pour recevoir un lien de réinitialisation.</p><form method="post" action="<?php echo esc_url($loginUrl); ?>"><input type="hidden" name="review_action" value="reset_request"><label for="reset_email">Adresse e-mail</label><input id="reset_email" name="email" type="email" autocomplete="email" autocapitalize="none" maxlength="254" required><button type="submit">Recevoir un lien</button></form></details>
<?php endif; ?>
<?php if(!$person||!self::account($person)||(!isset($_GET['task'])&&($_GET['view']??'home')==='home')): ?>
<section id="install" class="panel install"><button type="button" id="install-dismiss" aria-label="Masquer les instructions d’installation" title="Masquer">×</button><strong>Installer sur iPhone</strong>Ouvre cette page dans Safari, touche Partager puis « Sur l'écran d'accueil ». Ouvre ensuite l'icône Célestin. Il est préférable de saisir le code depuis cette icône.</section>
<?php endif; ?>
<?php self::fox_footer(); ?></main>
<script>(()=>{const field=document.getElementById('login_email');if(field){try{const saved=sessionStorage.getItem('cel-review-switch-email');if(saved){field.value=saved;const existing=document.getElementById('cel-login-existing');if(existing)existing.open=true;sessionStorage.removeItem('cel-review-switch-email');}}catch(e){}}})();</script><script>(()=>{const code=document.getElementById('code');const match=location.hash.match(/^#invite=([A-F0-9]{4}(?:-[A-F0-9]{4}){3})$/i);if(code&&match){code.value=match[1].toUpperCase();const details=code.closest('details');if(details)details.open=true;code.scrollIntoView({block:'center'});history.replaceState(null,'',location.pathname+location.search);}})();</script><script>(()=>{const banner=document.getElementById('install');if(!banner)return;const key='cel-review-install-dismissed';const standalone=window.navigator.standalone||matchMedia('(display-mode: standalone)').matches;let dismissed=false;try{dismissed=localStorage.getItem(key)==='1';}catch(e){}banner.hidden=!!(standalone||dismissed);document.getElementById('install-dismiss').addEventListener('click',()=>{banner.hidden=true;try{localStorage.setItem(key,'1');}catch(e){}});})();if('serviceWorker'in navigator)navigator.serviceWorker.register(<?php echo wp_json_encode(self::url('sw.js')); ?>).then(async reg=>{if(!<?php echo wp_json_encode((bool)($person&&self::account($person)&&!$switch)); ?>||!('Notification'in window)||Notification.permission!=='granted'||!reg.pushManager)return;const sub=await reg.pushManager.getSubscription();if(!sub)return;const data=sub.toJSON();await fetch(<?php echo wp_json_encode(self::url('push')); ?>,{method:'POST',credentials:'same-origin',cache:'no-store',body:new URLSearchParams({push_action:'subscribe',endpoint:data.endpoint,p256dh:data.keys?.p256dh||'',auth:data.keys?.auth||''})});}).catch(()=>{});</script></body></html>
<?php
 }
 static function password_fields(): void {
  echo '<label for="new_password">Mot de passe</label><input id="new_password" type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" required><label for="confirm_password">Confirmer le mot de passe</label><input id="confirm_password" type="password" name="confirmation" autocomplete="new-password" minlength="12" maxlength="72" required><p class="sub">Au moins 12 caractères. Tu peux utiliser le gestionnaire de mots de passe de ton iPhone.</p>';
 }
 static function install_page(): void {
  if(!current_user_can('manage_options'))return;
  echo '<div class="wrap"><h1>Application iPhone</h1><p>Installe l’espace de relecture privé depuis Safari. Aucun compte de l’App Store n’est nécessaire.</p><div style="max-width:680px;background:#fff;border:1px solid #e6d9cd;border-radius:12px;padding:22px"><h2>Installer Célestin</h2><ol><li>Ouvre l’adresse ci-dessous sur ton iPhone dans Safari.</li><li>Touche Partager, puis Sur l’écran d’accueil.</li><li>Ouvre l’icône Célestin depuis l’écran d’accueil.</li><li>Utilise un code d’invitation pour créer ton compte, ou connecte-toi avec ton adresse e-mail et ton mot de passe.</li></ol><p><a class="button button-primary" target="_blank" rel="noopener" href="'.esc_url(self::url()).'">Ouvrir l’espace privé</a></p><p><code style="user-select:all">'.esc_html(self::url()).'</code></p><p>Active les notifications dans l’application après connexion, puis utilise le menu Notifications pour envoyer un test.</p></div><p><a href="'.esc_url(admin_url('admin.php?page='.self::SLUG)).'">Gérer les comptes et les invitations</a></p></div>';
 }
 static function reviewer_email($email,$name,$kind,$code='',$test=false): bool {
  $invite=$kind==='invite';$title=$invite?'Une petite invitation, une grande aventure !':'Bienvenue dans la famille de Célestin !';
  $subject=$invite?'Célestin — Ton invitation à l’espace de relecture':'Célestin — Bienvenue dans notre aventure !';
  $body=$invite?'<p>J’ai une jolie mission à te confier… Celle de m’aider à faire grandir les histoires de Célestin, avant qu’elles ne partent à la rencontre des enfants.</p><p>Ton regard, tes idées et tes petits conseils seront précieux. Voici ton code personnel :</p><p style="font-size:23px;font-weight:bold;letter-spacing:2px;text-align:center;background:#f9ddbd;border-radius:10px;padding:16px;word-break:break-word">'.esc_html($code).'</p><p>Il est valable <strong>10 minutes</strong> et utilisable une seule fois. Saisis-le dans l’espace de relecture pour vérifier ton adresse e-mail, puis choisis ton mot de passe.</p>':'<p>Merci du fond du cœur d’avoir accepté de faire partie de cette belle aventure.</p><p>Derrière chaque histoire de Célestin, il y a des heures à imaginer, écrire, dessiner et rêver. Aujourd’hui, tu fais partie des personnes qui vont les aider à grandir, une petite remarque, une idée ou un sourire à la fois.</p><p>Ton regard compte énormément. Grâce au temps que tu consacres à ces aventures, elles pourront devenir encore plus belles avant d’arriver entre les petites mains des enfants.</p><p>Ton espace est prêt. Tu y retrouveras tes histoires à relire, tes missions et tous tes retours. Prends le temps de le découvrir, à ton rythme.</p>';
  if($test){$subject='[TEST] '.$subject;$body='<p style="padding:12px;background:#fae8d5;border-radius:8px"><strong>Mail de test</strong> — Aucun compte ni invitation ne sont modifiés. '.($invite?'Le code affiché est fictif et ne permet pas de se connecter.':'').'</p>'.$body;}
  $url=esc_url(self::url());$icon=esc_url(get_site_icon_url(180,self::url('icon-180.png')));
  $html='<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="margin:0;background:#f6f5ee;color:#292929;font-family:Arial,sans-serif"><table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center" style="padding:24px 12px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#fffefa;border:1px solid #e8dfd3;border-radius:16px"><tr><td align="center" style="background:#f9ddbd;padding:24px"><img src="'.$icon.'" alt="" width="68" height="68" style="display:block;border-radius:14px;margin:0 auto 12px"><strong style="font-size:23px">Célestin le renardeau</strong><p style="margin:6px 0 0;font-size:13px">Espace privé de relecture</p></td></tr><tr><td style="padding:26px 22px;line-height:1.6;font-size:16px"><h1 style="font-size:24px;line-height:1.3;margin:0 0 18px">'.esc_html($title).'</h1><p>Bonjour '.esc_html($name).',</p>'.$body.'<table role="presentation" cellspacing="0" cellpadding="0" style="margin:24px auto"><tr><td bgcolor="#E98932" style="border-radius:10px"><a href="'.$url.'" style="display:inline-block;padding:15px 20px;text-decoration:none;color:#292929;font-weight:bold">'.($invite?'Je rejoins l’aventure':'Je découvre mon espace').'</a></td></tr></table><p>À très vite pour de nouvelles aventures !<br><strong>Célestin le renardeau by Elyse Berthier</strong></p><p style="font-size:13px;color:#666666">Lien de connexion : <a href="'.$url.'" style="color:#a65512">'.$url.'</a></p></td></tr><tr><td align="center" style="background:#e98932;padding:15px;font-size:12px">Célestin le renardeau · Espace de relecture</td></tr></table></td></tr></table></body></html>';
  return wp_mail($email,$subject,$html,['Content-Type: text/html; charset=UTF-8']);
 }
 static function invite_contact($person): string {
  $account=self::account($person);$entry=((array)get_option('cel_review_reader_registry',[]))[$person]??[];return $account['email']??(string)get_option(self::key('invite_email',$person),$entry['email']??'');
 }
 static function test_reader($person): bool {
  if(!self::can_manage())return false;
  if(current_user_can('manage_options'))return $person==='elyse'||(bool)self::linked_manager($person);
  return self::linked_reader(get_current_user_id())===$person;
 }
 static function admin_action(): string {
  if(!self::can_manage()||($_SERVER['REQUEST_METHOD']??'')!=='POST'||!isset($_POST['cel_review_action']))return '';
  check_admin_referer('cel_review_admin');
  $action=sanitize_key($_POST['cel_review_action']);$target=sanitize_key($_POST['person']??'');
  if($action==='bank_import'){
   $files=$_FILES['avatar_files']??[];$names=$files['name']??[];
   if(!is_array($names)||!$names)return 'Sélectionne au moins une image à importer.';
   require_once ABSPATH.'wp-admin/includes/file.php';
   require_once ABSPATH.'wp-admin/includes/media.php';
   require_once ABSPATH.'wp-admin/includes/image.php';
   $bank=self::avatar_bank();$crops=(array)get_option('cel_review_avatar_crops',[]);$imported=0;$failed=0;
   $mimes=['jpg|jpeg|jpe'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'];
   foreach($names as $i=>$name){
    if(!is_string($name)||($files['error'][$i]??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_string($files['tmp_name'][$i]??null)||!is_uploaded_file($files['tmp_name'][$i])){$failed++;continue;}
    $filename=sanitize_file_name($name);
    $kind=wp_check_filetype_and_ext($files['tmp_name'][$i],$filename,$mimes);
    if(empty($kind['ext'])||!in_array($kind['type'],array_values($mimes),true)||wp_get_image_mime($files['tmp_name'][$i])!==$kind['type']){$failed++;continue;}
    $_FILES['cel_avatar_file']=['name'=>$filename,'type'=>$kind['type'],'tmp_name'=>$files['tmp_name'][$i],'error'=>UPLOAD_ERR_OK,'size'=>(int)($files['size'][$i]??0)];
    $id=media_handle_upload('cel_avatar_file',0,[],['test_form'=>false,'mimes'=>$mimes]);unset($_FILES['cel_avatar_file']);
    if(is_wp_error($id)){$failed++;continue;}
    $crop=self::crop_avatar_image($id,1,0.5,0.5);
    if(!$crop){wp_delete_attachment($id,true);$failed++;continue;}
    $label=mb_substr(sanitize_text_field(pathinfo($filename,PATHINFO_FILENAME)),0,120);
    $bank[$id]=$label?:get_the_title($id);$crops[$id]=$crop;$imported++;
   }
   if($imported){update_option('cel_review_avatar_crops',$crops,false);update_option('cel_review_avatar_bank',$bank,false);}
   return sprintf('%d avatar(s) importé(s).',$imported).($failed?' '.sprintf('%d fichier(s) non importé(s). Vérifie le format et la taille des images.',$failed):'');
  }
  if($action==='bank_crop'){
   $id=absint($_POST['image']??0);$crop=self::crop_avatar_image($id,$_POST['crop_zoom']??1,$_POST['crop_x']??0.5,$_POST['crop_y']??0.5);
   if(!$crop)return 'Le recadrage a échoué. Vérifie le format de l’image et réessaie.';
   $crops=(array)get_option('cel_review_avatar_crops',[]);$crops[$id]=$crop;update_option('cel_review_avatar_crops',$crops,false);
   $bank=self::avatar_bank();$label=sanitize_text_field(wp_unslash($_POST['label']??''));$bank[$id]=$label?:get_the_title($id);update_option('cel_review_avatar_bank',$bank,false);
   return 'Avatar recadré et enregistré.';
  }
  if(in_array($action,['bank_add','bank_remove','bank_rename'],true)){
   $id=absint($_POST['image']??0);$bank=self::avatar_bank();
   if($action==='bank_remove'){unset($bank[$id]);}else{if(!self::can_avatar_media($id))return 'Choisis une image valide.';$label=sanitize_text_field(wp_unslash($_POST['label']??''));$bank[$id]=$label?:get_the_title($id);}
   update_option('cel_review_avatar_bank',$bank,false);return 'Banque d’avatars mise à jour.';
  }
  if($action==='add_reader'){
   $first=mb_substr(sanitize_text_field(wp_unslash($_POST['first_name']??'')),0,80);$last=mb_substr(sanitize_text_field(wp_unslash($_POST['last_name']??'')),0,80);$email=self::email($_POST['email']??'');
   if(!$first||!$last||!$email)return 'Renseigne le prénom, le nom et une adresse e-mail valide.';
   foreach(self::people(true) as $other=>$name)if(self::invite_contact($other)===$email)return 'Cette adresse est déjà utilisée. Ouvre le profil existant pour générer une nouvelle clé.';
   $target='r_'.bin2hex(random_bytes(8));$key='cel_review_reader_registry';$entry=['first'=>$first,'last'=>$last,'email'=>$email,'created'=>time()];$saved=false;
   for($i=0;$i<4;$i++){
    $old=get_option($key,null);$next=is_array($old)?$old:[];
    foreach($next as $other=>$data)if(self::invite_contact($other)===$email)return 'Cette adresse est déjà utilisée.';
    $next[$target]=$entry;
    $saved=$old===null?add_option($key,$next,'',false):self::replace_record($key,$old,$next);
    if($saved)break;
   }
   if(!$saved)return 'Impossible de créer le profil. Réessaie.';
   $action='invite';
  }
  if(in_array($action,['trash_reader','restore_reader'],true)){
   if(!isset(self::people(true)[$target])||!self::can_trash_reader($target))return 'Profil indisponible ou accès refusé.';
   if($action==='trash_reader'){
    if(self::trashed($target))return 'Ce profil est déjà dans la corbeille.';
    if(!add_option(self::key('trashed',$target),time(),'',false))return 'Impossible de placer ce profil dans la corbeille.';
    foreach(['invite','session','reset'] as $k)delete_option(self::key($k,$target));
    Celestin_Review_Push::clear($target);
    return 'Profil placé dans la corbeille. Ses relectures sont conservées et son accès est suspendu.';
   }
   if(!self::trashed($target))return 'Ce profil ne se trouve pas dans la corbeille.';
   // Remove stale credentials before restoring access; a fresh sign-in is required.
   foreach(['invite','session','reset'] as $k)delete_option(self::key($k,$target));
   Celestin_Review_Push::clear($target);
   if(!delete_option(self::key('trashed',$target)))return 'Impossible de restaurer ce profil.';
   return 'Profil restauré. Les anciennes relectures sont conservées. '.(self::account($target)?'Le relecteur devra se reconnecter.':'Génère une nouvelle clé si nécessaire.');
  }
  if(!isset(self::people()[$target]))return 'Profil invalide.';
  if($action==='test_reader_email'){
   $account=self::account($target);
   if(!$account||self::disabled($target)||!self::test_reader($target))return 'Profil de test indisponible.';
   $kind=sanitize_key($_POST['test_kind']??'invite');if(!in_array($kind,['invite','welcome'],true))return 'Type de mail invalide.';
   $rate=self::key('test_email_rate',$target).'_'.$kind;
   if(get_transient($rate))return 'Un mail de ce type vient d’être demandé. Réessaie dans une minute.';
   set_transient($rate,1,MINUTE_IN_SECONDS);
   $code=$kind==='invite'?implode('-',str_split('TEST'.strtoupper(bin2hex(random_bytes(6))),4)):'';
   if($code){self::$display_invitation_code=$code;self::$display_invitation_person=$target;self::$display_invitation_test=true;}
   if(!self::reviewer_email($account['email'],self::name_fields($target)['first'],$kind,$code,true)){delete_transient($rate);return 'L’envoi du mail de test a échoué. Vérifie la messagerie WordPress.';}
   return 'Mail de test transmis au service de messagerie pour '.$account['email'].'. Vérifie ta boîte de réception et les indésirables.';
  }
  if($action==='set_manager_access'){
   if(!current_user_can('manage_options'))return 'Accès refusé.';
   return ($_POST['manager_enabled']??'')==='1'?self::activate_manager_access($target):self::save_manager_link($target,0);
  }
  if(in_array($action,['invite','contact'],true)){
   $first=mb_substr(sanitize_text_field(wp_unslash($_POST['first_name']??'')),0,80);$last=mb_substr(sanitize_text_field(wp_unslash($_POST['last_name']??'')),0,80);$account=self::account($target);
   $email=$account['email']??self::email($_POST['email']??'');if(!$first||!$email)return 'Renseigne le prénom et une adresse e-mail valide.';
   foreach(self::people(true) as $other=>$name)if($other!==$target&&self::invite_contact($other)===$email)return 'Cette adresse est déjà attribuée à un autre relecteur.';
   update_option(self::key('display_name',$target),['first'=>$first,'last'=>$last],false);
   if(!$account){$old=self::invite_contact($target);if($old!==$email){delete_option(self::key('invite',$target));delete_option(self::key('session',$target));}update_option(self::key('invite_email',$target),$email,false);}
   if($action==='contact')return 'Informations enregistrées.';
   if($account||self::disabled($target))return 'Ce compte est déjà créé ou désactivé.';
   if(get_transient('cel_review_invite_rate_'.$target))return 'Une invitation vient d’être demandée. Réessaie dans une minute.';
   set_transient('cel_review_invite_rate_'.$target,1,MINUTE_IN_SECONDS);
   $raw=strtoupper(bin2hex(random_bytes(8)));$record=['hash'=>self::digest($raw),'email'=>$email,'expires'=>time()+10*MINUTE_IN_SECONDS];
   delete_option(self::key('session',$target));
   if(!update_option(self::key('invite',$target),$record,false))return 'Impossible de créer le code.';
   self::$display_invitation_code=implode('-',str_split($raw,4));self::$display_invitation_person=$target;self::$display_invitation_test=false;
   return 'Clé d’invitation générée pour '.$first.' : valable 10 minutes. Aucun mail envoyé.';
  }
  if($action==='welcome'){$account=self::account($target);if(!$account||self::disabled($target))return 'Compte indisponible.';if(get_transient('cel_review_welcome_rate_'.$target))return 'Un envoi vient d’être demandé.';set_transient('cel_review_welcome_rate_'.$target,1,MINUTE_IN_SECONDS);if(!self::reviewer_email($account['email'],self::name_fields($target)['first'],'welcome'))return 'Envoi impossible. Vérifie la messagerie.';update_option(self::key('welcome_sent',$target),time(),false);return 'Mail de bienvenue transmis au service de messagerie.';}
  if($action==='revoke'){delete_option(self::key('invite',$target));delete_option(self::key('session',$target));Celestin_Review_Push::clear($target);return 'Appareil et invitation révoqués.';}
  if($action==='disable'){update_option(self::key('disabled',$target),true,false);foreach(['invite','session','reset'] as $k)delete_option(self::key($k,$target));Celestin_Review_Push::clear($target);return 'Compte désactivé.';}
  if($action==='enable'){delete_option(self::key('disabled',$target));return 'Compte réactivé.';}
  if($action==='avatar'){$id=absint($_POST['avatar']??0);$avatars=self::profiles();if($id&&!isset(self::avatar_choices($target)[$id]))return 'Choisis un avatar de la banque.';$avatars[$target]=$id;update_option('cel_review_avatars',$avatars,false);return 'Avatar enregistré.';}
  return '';
 }
 static function admin_accounts($mobile=false,$notice=''): void {
  if(!self::can_manage())return;
  $bank=self::avatar_bank();$tab=sanitize_key($_GET['section']??'accounts');$base=$mobile?add_query_arg('view','readers',self::url('gestion/')):admin_url('admin.php?page='.self::SLUG);
  $nonce=wp_nonce_field('cel_review_admin','_wpnonce',true,false);
  ?>
<style>
.cel-reader-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin:15px 0}.cel-reader-toolbar h2{margin:0 0 4px;font-size:19px}.cel-reader-list{display:flex!important;flex-direction:column;max-width:none!important}.cel-reader-list .cel-admin-reader{padding:12px 15px;display:flex;align-items:flex-start;gap:12px;flex-wrap:wrap}.cel-reader-list .cel-admin-reader>details{flex:1;min-width: min(100%,260px)}.cel-reader-list .cel-admin-reader>details.cel-reader-test-mail{position:relative;flex:0 0 auto;min-width:0;margin:0!important}.cel-reader-list .cel-reader-test-mail>summary{display:flex;align-items:center;justify-content:center;gap:7px;white-space:nowrap;list-style:none;padding:9px 12px!important;margin:0!important;border:1px solid #d5c7b9!important;border-radius:8px;font-size:13px;font-weight:600;background:#fae8d5;color:#292929}.cel-reader-test-mail summary::-webkit-details-marker{display:none}.cel-reader-test-mail[open]>summary svg:last-child{transform:rotate(180deg)}.cel-reader-test-mail .cel-test-mail-options{position:absolute;right:0;top:calc(100% + 6px);z-index:40;width:min(280px,calc(100vw - 56px));margin:0;padding:5px;border:1px solid #e5ddd3;border-radius:10px;background:#fffdfa;box-shadow:0 6px 20px #0002}.cel-reader-test-mail .cel-test-mail-options button{display:block;width:100%;text-align:left;background:transparent;border:0;border-radius:6px;margin:0;padding:10px;white-space:normal;color:inherit}.cel-test-mail-options button span{display:block;font-weight:600}.cel-test-mail-options button small{font-size:12px;margin-top:3px}.cel-test-mail-options button:is(:hover,:focus-visible){background:#fae8d5;color:#292929}body[data-theme=dark] .cel-reader-test-mail .cel-test-mail-options{background:#2c2c2c;color:#f4f4f4;border-color:#565656}@media(max-width:600px){.cel-reader-list .cel-admin-reader>details.cel-reader-test-mail{margin-left:auto!important}}.cel-reader-list summary{cursor:pointer;list-style:none;gap:12px;flex-wrap:wrap}.cel-reader-list summary::-webkit-details-marker{display:none}.cel-reader-identity{flex:1;min-width:120px;overflow-wrap:anywhere}.cel-reader-identity h2{font-size:16px!important}.cel-reader-admin-label{display:inline-flex;align-items:center;padding:3px 8px;border-radius:6px;background:#fae8d5;color:#8b4617;font-size:11px;font-weight:600;line-height:1.4}body[data-theme=dark] .cel-reader-admin-label{background:#634327;color:#ffcf9c}.cel-reader-state{font-size:12px}.cel-reader-edit{font-size:13px;font-weight:600;white-space:nowrap}.cel-reader-list details[open] summary{padding-bottom:12px;border-bottom:1px solid #e8dfd3;margin-bottom:12px}.cel-reader-list details form{max-width:640px}.cel-invite-reader-dialog{margin:auto;padding:20px;box-sizing:border-box;width:min(460px,calc(100% - 24px));max-height:85dvh;overflow:auto;background:#fffdfa;color:#292929;border:1px solid #e5ddd3;border-radius:14px}.cel-invite-reader-dialog::backdrop{background:#0007}body[data-theme=dark] .cel-invite-reader-dialog{background:#2c2c2c;color:#f4f4f4;border-color:#565656}@media(max-width:520px){.cel-reader-edit{margin-left:auto;font-size:12px}.cel-reader-toolbar>button{width:100%}.cel-reader-state{margin-left:56px}.cel-reader-list .cel-reader-identity{flex-basis:calc(100% - 65px)}}.cel-accounts-admin{color:inherit}.cel-admin-tabs{display:flex;gap:12px;flex-wrap:wrap;margin:15px 0}.cel-admin-tabs a{padding:9px 14px;border:1px solid #d8cbbd;border-radius:8px;color:inherit;text-decoration:none}.cel-admin-tabs a[aria-current=page]{background:#e98932;color:#292929;border-color:#e98932}.cel-admin-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(290px,100%),1fr));gap:16px;max-width:1000px}.cel-admin-reader{background:#fffdfa;border:1px solid #e5ddd3;padding:17px;border-radius:12px}.cel-admin-reader-head{display:flex;align-items:center;gap:12px}.cel-admin-reader h2{margin:0;font-size:19px;color:inherit}.cel-admin-reader small{display:block;color:inherit;opacity:.8}.cel-accounts-admin label{display:block;margin:10px 0 4px;font-weight:600}.cel-accounts-admin :is(input:not([type=hidden]),select){width:100%;max-width:100%;box-sizing:border-box;padding:9px;border:1px solid #cbbfb2;border-radius:8px;color:inherit;background:#fffdfa;font:inherit}.cel-accounts-admin button{font:inherit;padding:9px 12px;border:1px solid #d5c7b9;border-radius:8px;color:inherit;background:transparent;cursor:pointer;margin:4px 2px 4px 0}.cel-accounts-admin button.cel-primary{background:#e98932;color:#292929;border-color:#e98932;font-weight:600}.cel-admin-actions{display:flex;flex-wrap:wrap;gap:5px;margin:10px 0}.cel-admin-avatar{display:flex;align-items:end;gap:8px;margin-top:12px}.cel-admin-avatar label{flex:1}.cel-admin-bank{display:grid;grid-template-columns:repeat(auto-fill,minmax(135px,1fr));gap:10px;margin:15px 0}.cel-bank-item{border:1px solid #d8cbbd;border-radius:10px;padding:10px;min-width:0}.cel-bank-item img{width:72px;height:72px;object-fit:cover;border-radius:50%;display:block;margin:0 auto 8px}.cel-bank-item strong{display:block;overflow-wrap:anywhere;font-size:13px}.cel-bank-item button{font-size:12px}.cel-admin-search{display:flex;gap:8px;align-items:center}.cel-admin-search input{flex:1;min-width:0}.cel-admin-notice{padding:12px;border-left:3px solid #e98932;margin:12px 0}.cel-invitation-code{padding:12px 14px;border:1px solid #e98932;border-radius:9px;margin:12px 0;background:#fae8d5;color:#292929}.cel-invitation-code>div{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:8px 0}.cel-invitation-code code{font-size:clamp(14px,4vw,20px);font-weight:700;letter-spacing:1px;user-select:all;overflow-wrap:anywhere}.cel-invitation-code small{display:block;color:#57504a}.cel-admin-pages{display:flex;gap:15px;margin:15px 0}body[data-theme=dark] .cel-accounts-admin :is(.cel-admin-reader,input:not([type=hidden]),select){background:#2c2c2c;color:#f4f4f4;border-color:#565656}body[data-theme=dark] .cel-accounts-admin :is(button,.cel-bank-item,.cel-admin-tabs a){border-color:#565656}
</style>
<section class="cel-accounts-admin"><nav class="cel-admin-tabs" aria-label="Gestion des relecteurs"><a href="<?php echo esc_url(add_query_arg('section','accounts',$base)); ?>" <?php if(!in_array($tab,['avatars','trash'],true))echo 'aria-current="page"'; ?>>Comptes et accès</a><a href="<?php echo esc_url(add_query_arg('section','avatars',$base)); ?>" <?php if($tab==='avatars')echo 'aria-current="page"'; ?>>Banque d’avatars (<?php echo count($bank); ?>)</a><a href="<?php echo esc_url(add_query_arg('section','trash',$base)); ?>" <?php if($tab==='trash')echo 'aria-current="page"'; ?>>Corbeille (<?php echo count(self::trashed_people()); ?>)</a></nav>
<?php if($notice): ?><p role="status" class="cel-admin-notice"><?php echo esc_html($notice); ?></p><?php endif; ?>
<?php if($tab==='trash'): ?>
<div class="cel-reader-toolbar"><div><h2>Corbeille</h2><p>Les comptes sont masqués et leurs accès suspendus. Les anciennes relectures restent conservées.</p></div></div>
<div class="cel-admin-grid cel-reader-list"><?php foreach(self::trashed_people() as $person=>$name): ?><article class="cel-admin-reader"><div class="cel-admin-reader-head" style="flex:1;min-width:0"><?php echo self::avatar($person,44); ?><div class="cel-reader-identity"><h2><?php echo esc_html(self::full_name($person)); ?></h2><small><?php echo esc_html(self::invite_contact($person)); ?></small></div><small>Dans la corbeille</small></div><?php if(self::can_trash_reader($person)): ?><form method="post"><?php echo $nonce; ?><input type="hidden" name="person" value="<?php echo esc_attr($person); ?>"><button name="cel_review_action" value="restore_reader">Restaurer</button></form><?php endif; ?></article><?php endforeach; ?></div>
<?php if(!self::trashed_people()): ?><p>La corbeille est vide.</p><?php endif; ?>
<?php elseif($tab==='avatars'): $avatarBase=$mobile?add_query_arg('section','avatars',$base):admin_url('admin.php?page=cel-review-avatars'); ?>
<div class="cel-bank-heading"><div><h2>Mes avatars</h2><p>Seules les images sélectionnées sont proposées aux relecteurs.</p></div><div class="cel-bank-buttons"><button type="button" class="cel-primary" id="cel-add-avatars">＋ Ajouter des avatars</button><button type="button" id="cel-import-avatars"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4m-5 5 5-5 5 5M4 16v4h16v-4"/></svg> Importer</button></div></div>
<dialog id="cel-avatar-import" class="cel-avatar-dialog"><div class="cel-dialog-head"><h2>Importer des avatars</h2><button type="button" id="cel-close-import" aria-label="Fermer">×</button></div><p>Sélectionne une ou plusieurs images depuis ton appareil. Elles seront recadrées automatiquement et pourront être modifiées ensuite.</p><form method="post" enctype="multipart/form-data" action="<?php echo esc_url($avatarBase); ?>"><?php echo $nonce; ?><input type="hidden" name="cel_review_action" value="bank_import"><label for="cel-avatar-files">Images (JPG, PNG, WebP)</label><input id="cel-avatar-files" type="file" name="avatar_files[]" accept="image/jpeg,image/png,image/webp" multiple required><div class="cel-crop-actions"><button type="button" id="cel-cancel-import">Annuler</button><button type="submit" class="cel-primary">Importer les images</button></div></form></dialog>
<div class="cel-admin-bank"><?php foreach($bank as $id=>$name): $crop=self::avatar_crop($id); ?><form class="cel-bank-item" method="post"><?php echo $nonce; ?><input type="hidden" name="image" value="<?php echo (int)$id; ?>"><img src="<?php echo esc_url(self::avatar_url($id)); ?>" alt=""><label>Nom<input name="label" value="<?php echo esc_attr($name); ?>"></label><button type="button" class="cel-crop-select" data-image="<?php echo (int)$id; ?>" data-src="<?php echo esc_url(wp_get_attachment_image_url($id,'full')); ?>" data-label="<?php echo esc_attr($name); ?>" data-zoom="<?php echo esc_attr($crop['zoom']??1); ?>" data-x="<?php echo esc_attr($crop['x']??0.5); ?>" data-y="<?php echo esc_attr($crop['y']??0.5); ?>">Recadrer</button><button name="cel_review_action" value="bank_rename">Enregistrer</button><button name="cel_review_action" value="bank_remove">Retirer</button></form><?php endforeach; ?></div>
<?php if(!$bank): ?><p>Aucun avatar pour le moment. Ajoute tes premiers personnages depuis la médiathèque ou importe des images.</p><?php endif; ?>
<?php $search=sanitize_text_field(wp_unslash($_GET['media_search']??''));$page=max(1,absint($_GET['media_page']??1));$media=new WP_Query(['post_type'=>'attachment','post_status'=>'inherit','post_mime_type'=>'image','posts_per_page'=>24,'paged'=>$page,'s'=>$search,'orderby'=>'date','order'=>'DESC']); ?>
<dialog id="cel-avatar-picker" class="cel-avatar-dialog"><div class="cel-dialog-head"><h2>Ajouter des avatars</h2><button type="button" data-close-avatar="picker" aria-label="Fermer">×</button></div><p>Choisis une illustration ou un personnage de la médiathèque.</p>
<form class="cel-admin-search" method="get"><?php if($mobile): ?><input type="hidden" name="view" value="readers"><?php else: ?><input type="hidden" name="page" value="cel-review-avatars"><?php endif; ?><input type="hidden" name="section" value="avatars"><input type="hidden" name="choose_avatar" value="1"><input name="media_search" aria-label="Rechercher une image" placeholder="Rechercher une image…" value="<?php echo esc_attr($search); ?>"><button>Rechercher</button></form>
<div class="cel-admin-bank"><?php foreach($media->posts as $image): if(!self::can_avatar_media($image->ID))continue;$id=$image->ID;$crop=self::avatar_crop($id); ?><div class="cel-bank-item"><?php echo wp_get_attachment_image($id,'thumbnail'); ?><strong><?php echo esc_html($image->post_title); ?></strong><button type="button" class="cel-crop-select" data-image="<?php echo (int)$id; ?>" data-src="<?php echo esc_url(wp_get_attachment_image_url($id,'full')); ?>" data-label="<?php echo esc_attr($bank[$id]??$image->post_title); ?>" data-zoom="<?php echo esc_attr($crop['zoom']??1); ?>" data-x="<?php echo esc_attr($crop['x']??0.5); ?>" data-y="<?php echo esc_attr($crop['y']??0.5); ?>"><?php echo isset($bank[$id])?'Recadrer':'Choisir'; ?></button></div><?php endforeach; ?></div>
<div class="cel-admin-pages"><?php if($page>1): ?><a href="<?php echo esc_url(add_query_arg(['choose_avatar'=>1,'media_search'=>$search,'media_page'=>$page-1],$avatarBase)); ?>">← Précédent</a><?php endif; ?><span><?php echo $page; ?> / <?php echo max(1,$media->max_num_pages); ?></span><?php if($page<$media->max_num_pages): ?><a href="<?php echo esc_url(add_query_arg(['choose_avatar'=>1,'media_search'=>$search,'media_page'=>$page+1],$avatarBase)); ?>">Suivant →</a><?php endif; ?></div></dialog>
<dialog id="cel-avatar-crop" class="cel-avatar-dialog cel-crop-dialog"><div class="cel-dialog-head"><h2>Recadrer l’avatar</h2><button type="button" data-close-avatar="crop" aria-label="Fermer">×</button></div><p>Zoome et déplace l’image pour cadrer le visage dans le cercle.</p><form method="post" action="<?php echo esc_url($avatarBase); ?>"><?php echo $nonce; ?><input type="hidden" name="image" id="cel-crop-id"><input type="hidden" name="cel_review_action" value="bank_crop"><label>Nom de l’avatar<input name="label" id="cel-crop-name" required maxlength="120"></label><div class="cel-crop-frame" id="cel-crop-frame"><img id="cel-crop-image" alt="Image à recadrer" draggable="false"><span aria-hidden="true" class="cel-crop-guide"></span></div><label for="cel-crop-zoom">Zoom</label><input id="cel-crop-zoom" type="range" name="crop_zoom" min="1" max="8" step=".05" value="1"><label for="cel-crop-x">Position horizontale</label><input id="cel-crop-x" type="range" name="crop_x" min="0" max="1" step=".005" value=".5"><label for="cel-crop-y">Position verticale</label><input id="cel-crop-y" type="range" name="crop_y" min="0" max="1" step=".005" value=".5"><div class="cel-crop-actions"><button type="button" id="cel-reset-crop">Réinitialiser</button><button type="button" data-close-avatar="crop">Annuler</button><button type="submit" class="cel-primary" id="cel-save-crop" disabled>Enregistrer l’avatar</button></div><p class="cel-crop-status" id="cel-crop-status" role="status"></p></form></dialog>
<style>
.cel-bank-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.cel-bank-heading h2{margin-bottom:4px}.cel-bank-buttons{display:flex;gap:6px;flex-wrap:wrap;align-items:center}.cel-bank-buttons button{display:inline-flex;align-items:center;gap:6px}#cel-avatar-import{max-width:480px}.cel-avatar-dialog{box-sizing:border-box;width:min(760px,calc(100% - 24px));max-width:760px;max-height:85vh;max-height:85dvh;margin:auto;padding:20px;border:1px solid #d8cbbd;border-radius:15px;background:#fffdfa;color:#292929;overflow:auto;z-index:10000}.cel-avatar-dialog::backdrop{background:#0007}.cel-dialog-head{display:flex;align-items:center;justify-content:space-between;gap:12px}.cel-dialog-head h2{margin:0}.cel-dialog-head button{font-size:23px;border:0;padding:4px 10px}.cel-avatar-dialog .cel-bank-item img{border-radius:8px;object-fit:contain;background:#f6f5ee}.cel-crop-dialog{max-width:480px}.cel-crop-frame{position:relative;width:min(260px,100%);aspect-ratio:1;margin:14px auto;overflow:hidden;border-radius:50%;background:#ddd;touch-action:none;cursor:grab}.cel-crop-frame:active{cursor:grabbing}.cel-crop-frame img{position:absolute;max-width:none!important;max-height:none!important;margin:0!important;pointer-events:none;user-select:none;object-fit:fill}.cel-crop-guide{position:absolute;inset:0;border:2px solid #e98932;border-radius:50%;pointer-events:none}.cel-crop-dialog input[type=range]{width:100%;padding:0;accent-color:#e98932;cursor:pointer}.cel-crop-actions{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:6px;margin-top:12px}.cel-crop-dialog button:disabled{opacity:.5;cursor:default}.cel-crop-status{font-size:13px;color:inherit}.cel-avatar-dialog button.cel-primary{background:#e98932;color:#292929;border-color:#e98932}body[data-theme=dark] .cel-avatar-dialog{background:#2c2c2c;color:#f4f4f4;border-color:#565656}
</style>
<script>(()=>{const picker=document.getElementById('cel-avatar-picker'),crop=document.getElementById('cel-avatar-crop'),frame=document.getElementById('cel-crop-frame'),img=document.getElementById('cel-crop-image'),zoom=document.getElementById('cel-crop-zoom'),x=document.getElementById('cel-crop-x'),y=document.getElementById('cel-crop-y'),save=document.getElementById('cel-save-crop'),status=document.getElementById('cel-crop-status');let fromPicker=false,drag=null,rangeX=0,rangeY=0;const clamp=v=>Math.max(0,Math.min(1,v));function paint(){if(!img.naturalWidth||!img.naturalHeight)return;const s=frame.clientWidth;if(!s)return;const factor=s/Math.min(img.naturalWidth,img.naturalHeight)*Number(zoom.value),w=img.naturalWidth*factor,h=img.naturalHeight*factor;rangeX=Math.max(0,w-s);rangeY=Math.max(0,h-s);img.style.width=w+'px';img.style.height=h+'px';img.style.left=-rangeX*Number(x.value)+'px';img.style.top=-rangeY*Number(y.value)+'px';save.disabled=false;status.textContent='';}img.addEventListener('load',paint);img.addEventListener('error',()=>{save.disabled=true;status.textContent='Impossible de charger cette image.'});[zoom,x,y].forEach(el=>el.addEventListener('input',paint));document.getElementById('cel-reset-crop').onclick=()=>{zoom.value=1;x.value=.5;y.value=.5;paint()};document.getElementById('cel-add-avatars').onclick=()=>picker.showModal();const importDialog=document.getElementById('cel-avatar-import');document.getElementById('cel-import-avatars').onclick=()=>importDialog.showModal();['cel-close-import','cel-cancel-import'].forEach(id=>document.getElementById(id).onclick=()=>importDialog.close());document.querySelectorAll('.cel-crop-select').forEach(button=>button.addEventListener('click',()=>{fromPicker=picker.open;if(fromPicker)picker.close();save.disabled=true;status.textContent='Chargement de l’image…';document.getElementById('cel-crop-id').value=button.dataset.image;document.getElementById('cel-crop-name').value=button.dataset.label;zoom.value=button.dataset.zoom||1;x.value=button.dataset.x||.5;y.value=button.dataset.y||.5;img.removeAttribute('src');crop.showModal();img.src=button.dataset.src;}));crop.addEventListener('close',()=>{drag=null;if(fromPicker&&!picker.open)picker.showModal();fromPicker=false});document.querySelectorAll('[data-close-avatar]').forEach(b=>b.onclick=()=> (b.dataset.closeAvatar==='picker'?picker:crop).close());frame.addEventListener('pointerdown',e=>{if(save.disabled)return;drag={id:e.pointerId,x:e.clientX,y:e.clientY,px:Number(x.value),py:Number(y.value)};frame.setPointerCapture(e.pointerId)});frame.addEventListener('pointermove',e=>{if(!drag||drag.id!==e.pointerId)return;if(rangeX>0)x.value=clamp(drag.px-(e.clientX-drag.x)/rangeX);if(rangeY>0)y.value=clamp(drag.py-(e.clientY-drag.y)/rangeY);paint()});for(const event of ['pointerup','pointercancel','lostpointercapture'])frame.addEventListener(event,()=>drag=null);if(typeof ResizeObserver==='function')new ResizeObserver(paint).observe(frame);else window.addEventListener('resize',paint);if(new URLSearchParams(location.search).has('choose_avatar'))picker.showModal();})();</script>
<?php else: ?>
<div class="cel-reader-toolbar"><div><h2>Mes relecteurs (<?php echo count(self::people()); ?>)</h2><a href="<?php echo esc_url(self::url()); ?>" target="_blank" rel="noopener">Ouvrir l’espace de relecture</a></div><button type="button" class="cel-primary" id="cel-invite-reader">＋ Inviter un nouveau relecteur</button></div>
<dialog id="cel-invite-reader-dialog" class="cel-invite-reader-dialog"><form method="post"><?php echo $nonce; ?><div class="cel-reader-toolbar"><h2>Inviter un nouveau relecteur</h2><button type="button" id="cel-close-invite" aria-label="Fermer">×</button></div><label>Prénom<input name="first_name" required maxlength="80" autocomplete="given-name"></label><label>Nom<input name="last_name" required maxlength="80" autocomplete="family-name"></label><label>Adresse e-mail<input name="email" type="email" required autocomplete="email"></label><p>Une clé personnelle valable 10 minutes sera affichée ici. Tu pourras la transmettre toi-même au relecteur, qui choisira son mot de passe. Aucun mail ne sera envoyé.</p><button class="cel-primary" name="cel_review_action" value="add_reader">Générer la clé d’invitation</button></form></dialog>
<script>(()=>{const d=document.getElementById('cel-invite-reader-dialog');document.getElementById('cel-invite-reader').onclick=()=>d.showModal();document.getElementById('cel-close-invite').onclick=()=>d.close();})();</script>
<div class="cel-admin-grid cel-reader-list">
<?php foreach(self::people() as $person=>$name): $account=self::account($person);$disabled=self::disabled($person);$names=self::name_fields($person);$invite=get_option(self::key('invite',$person),[]);$pending=!empty($invite['email'])&&($invite['expires']??0)>time();$session=get_option(self::key('session',$person),[]);$connected=!$disabled&&$account&&($session['expires']??0)>time()&&($session['version']??'')===($account['version']??''); ?>
<article class="cel-admin-reader"><details<?php if(self::$display_invitation_person===$person&&self::$display_invitation_code)echo ' open'; ?>><summary class="cel-admin-reader-head"><?php echo self::avatar($person,44); ?><div class="cel-reader-identity"><h2 style="display:flex;align-items:center;gap:8px;flex-wrap:wrap"><?php echo esc_html(self::full_name($person)); ?><?php if(self::linked_manager($person)): ?><span class="cel-reader-admin-label">Administratrice</span><?php endif; ?></h2><small><?php echo esc_html(self::invite_contact($person)); ?></small></div><small class="cel-reader-state"><?php echo $disabled?'Désactivé':($account?($connected?'Actif · connecté':'Actif'):($pending?'Clé active':'Invitation à générer')); ?></small><span class="cel-reader-edit">Modifier le profil <span aria-hidden="true">›</span></span></summary>
<form method="post"><?php echo $nonce; ?><input type="hidden" name="person" value="<?php echo esc_attr($person); ?>"><label>Prénom<input name="first_name" required maxlength="80" value="<?php echo esc_attr($names['first']); ?>"></label><label>Nom<input name="last_name" maxlength="80" value="<?php echo esc_attr($names['last']); ?>"></label><label>Adresse e-mail<input name="email" type="email" required value="<?php echo esc_attr(self::invite_contact($person)); ?>" <?php if($account)echo 'readonly'; ?>></label><div class="cel-admin-actions"><button name="cel_review_action" value="contact">Enregistrer</button><?php if(!$account&&!$disabled): ?><button class="cel-primary" name="cel_review_action" value="invite"><?php echo $pending?'Générer une nouvelle clé':'Générer la clé d’invitation'; ?></button><?php endif; ?></div></form>
<?php if(self::$display_invitation_code&&self::$display_invitation_person===$person): ?><div class="cel-invitation-code"><strong><?php echo self::$display_invitation_test?'Clé d’invitation fictive · Test':'Clé d’invitation · Valable 10 minutes'; ?></strong><div><code id="cel-visible-invite-code"><?php echo esc_html(self::$display_invitation_code); ?></code><button type="button" id="cel-copy-invite-code" aria-label="Copier la clé d’invitation">Copier</button></div><small><?php echo self::$display_invitation_test?'Cette clé ne permet pas de se connecter.':'À transmettre uniquement au relecteur invité. Copie-la maintenant : elle ne sera plus affichée après avoir quitté cette page.'; ?></small></div><script>(()=>{const b=document.getElementById('cel-copy-invite-code'),c=document.getElementById('cel-visible-invite-code');b.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(c.textContent.trim());b.textContent='Copié';}catch(e){const range=document.createRange();range.selectNodeContents(c);const sel=window.getSelection();sel.removeAllRanges();sel.addRange(range);b.textContent='Sélectionné';}});})();</script><?php endif; ?>
<?php if(current_user_can('manage_options')&&$account): ?>
<form method="post"><?php echo $nonce; ?><input type="hidden" name="person" value="<?php echo esc_attr($person); ?>"><label style="display:flex;align-items:center;gap:10px;font-weight:600"><input style="width:auto;flex:none" type="checkbox" name="manager_enabled" value="1" <?php checked((bool)self::linked_manager($person)); ?>> Administratrice de relecture</label><p>Ce profil peut gérer les relectures et basculer en mode relectrice depuis son avatar, avec ses identifiants actuels. Aucun accès aux réglages WordPress n’est accordé.</p><button class="cel-primary" name="cel_review_action" value="set_manager_access">Enregistrer les droits</button></form>
<?php endif; ?>
<?php if($pending): ?><small>Invitation valable jusqu’à <?php echo esc_html(wp_date('H:i:s',$invite['expires'])); ?>.</small><?php elseif(!$account): ?><small>Aucune invitation active.</small><?php else: ?><small><?php echo !empty($account['email_verified_at'])?'E-mail vérifié':'Compte existant'; ?> · <?php echo get_option(self::key('welcome_sent',$person))?'Bienvenue envoyée':'Bienvenue non envoyée'; ?></small><?php endif; ?>
<form class="cel-admin-actions" method="post"><?php echo $nonce; ?><input type="hidden" name="person" value="<?php echo esc_attr($person); ?>"><button name="cel_review_action" value="revoke">Révoquer l’accès</button><button name="cel_review_action" value="<?php echo $disabled?'enable':'disable'; ?>"><?php echo $disabled?'Réactiver':'Désactiver'; ?></button><?php if($account&&!$disabled): ?><button name="cel_review_action" value="welcome"><?php echo get_option(self::key('welcome_sent',$person))?'Renvoyer la bienvenue':'Envoyer la bienvenue'; ?></button><?php endif; ?></form>
<form class="cel-admin-avatar" method="post"><?php echo $nonce; ?><input type="hidden" name="person" value="<?php echo esc_attr($person); ?>"><label>Avatar<select name="avatar"><option value="0">Initiales</option><?php foreach(self::avatar_choices($person) as $id=>$label): ?><option value="<?php echo (int)$id; ?>" <?php selected(absint(self::profiles()[$person]??0),$id); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label><button name="cel_review_action" value="avatar">Enregistrer</button></form>
<?php if(self::can_trash_reader($person)): ?><form method="post" class="cel-reader-trash-action"><?php echo $nonce; ?><input type="hidden" name="person" value="<?php echo esc_attr($person); ?>"><button name="cel_review_action" value="trash_reader" style="color:#b33a35;border-color:#d6a5a2;display:inline-flex;align-items:center;gap:6px"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V3h8v3M5 6l1 15h12l1-15M10 10v7m4-7v7"/></svg> Mettre à la corbeille</button></form><?php endif; ?>
</details><?php if($account&&!$disabled&&self::test_reader($person)): ?><details class="cel-reader-test-mail"><summary aria-label="Choisir un mail de test"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg> Mail de test <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary><form method="post" class="cel-test-mail-options"><?php echo $nonce; ?><input type="hidden" name="person" value="<?php echo esc_attr($person); ?>"><input type="hidden" name="cel_review_action" value="test_reader_email"><button type="submit" name="test_kind" value="invite"><span>Clé d’invitation</span><small>Tester le mail avec un code fictif</small></button><button type="submit" name="test_kind" value="welcome"><span>Mail de bienvenue</span><small>Tester le message après inscription</small></button></form></details><?php endif; ?></article><?php endforeach; ?></div><?php if(!self::people()): ?><p>Aucun relecteur pour le moment. Invite la première personne à rejoindre l’aventure.</p><?php endif; ?><?php endif; ?></section>
<?php
 }
 static function admin_avatar_page(): void {
  if(!current_user_can('manage_options'))return;
  $_GET['section']='avatars';$notice=self::admin_action();echo '<div class="wrap"><h1>Avatars</h1>';self::admin_accounts(false,$notice);echo '</div>';
 }
 static function admin(): void {
  if(!current_user_can('manage_options'))return;
  $notice=self::admin_action();echo '<div class="wrap"><h1>Comptes et accès</h1>';echo '<details class="cel-manager-settings" style="margin:10px 0 20px;max-width:100%;border:1px solid #e5ddd3;border-radius:10px;padding:12px;background:#fffdfa"'.(isset($_POST['cel_create_manager'])?' open':'').'><summary style="cursor:pointer;font-weight:600">Paramètres des accès administrateurs</summary>';self::manager_account_panel();echo '</details>';self::admin_accounts(false,$notice);echo '</div>';
 }
}
