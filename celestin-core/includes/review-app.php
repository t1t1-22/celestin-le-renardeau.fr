<?php
if (!defined('ABSPATH')) exit;

/** Private, content-free first release of the reviewer PWA. */
final class Celestin_Review_App {
 const SLUG='cel-review-app';
 const COOKIE='celestin_review_session';
 const PEOPLE=['pierre'=>'Pierre','elyse'=>'Elyse'];
 const SESSION_TTL=90*DAY_IN_SECONDS;

 static function init(): void {
  add_action('init',[self::class,'route'],0);
  add_action('admin_menu',[self::class,'menu'],96);
 }
 static function url($part=''): string { return home_url('/relecture/'.$part,'https'); }
 static function path(): string { return (string)wp_parse_url(self::url(),PHP_URL_PATH); }
 static function key($kind,$person): string {return 'cel_review_'.$kind.'_'.$person;}
 static function digest($value): string {return hash_hmac('sha256',$value,wp_salt('auth'));}
 static function profiles(): array {return (array)get_option('cel_review_avatars',[]);}
 static function menu(): void {
  $hook=add_submenu_page('cel-organisation','Relecture & validation','Relecture & validation','manage_options',self::SLUG,[self::class,'admin']);
  if($hook){
   add_action('load-'.$hook,static function(){nocache_headers();wp_enqueue_media();});
  }
 }
 static function cookie($value,$expiry): bool {
  return setcookie(self::COOKIE,$value,['expires'=>$expiry,'path'=>self::path(),'secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
 }
 static function session(): string {
  $cookie=$_COOKIE[self::COOKIE]??'';
  if(!is_string($cookie)||!preg_match('/^(pierre|elyse)\.([a-f0-9]{64})$/D',$cookie,$m))return '';
  $record=get_option(self::key('session',$m[1]),[]);
  if(!is_array($record)||($record['expires']??0)<=time()||!hash_equals((string)($record['hash']??''),self::digest($m[2])))return '';
  return $m[1];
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
   foreach(self::PEOPLE as $person=>$name){
    $key=self::key('invite',$person);$record=get_option($key,[]);
    if(!is_array($record)||($record['expires']??0)<=time()||!hash_equals((string)($record['hash']??''),self::digest($code)))continue;
    if(!self::consume($key,$record))break;
    $token=bin2hex(random_bytes(32));$expiry=time()+self::SESSION_TTL;
    if(!update_option(self::key('session',$person),['hash'=>self::digest($token),'expires'=>$expiry,'created'=>time()],false)||!self::cookie($person.'.'.$token,$expiry)){
     delete_option(self::key('session',$person));return 'Connexion impossible. Demande un nouveau code.';
    }
    delete_transient('cel_review_login_failures');
    wp_safe_redirect(self::url(),303);exit;
   }
  }
  set_transient('cel_review_login_failures',$fails+1,10*MINUTE_IN_SECONDS);
  return 'Code invalide, expiré ou déjà utilisé.';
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
  if($part==='manifest.webmanifest'){
   header('Content-Type: application/manifest+json; charset=UTF-8');
   $icons=[];foreach([192,512] as $n)$icons[]=['src'=>get_site_icon_url($n,self::url('icon-'.$n.'.png')),'sizes'=>$n.'x'.$n,'type'=>'image/png'];
   echo wp_json_encode(['id'=>$base,'name'=>'Célestin — Relecture','short_name'=>'Célestin','start_url'=>$base,'scope'=>$base,'display'=>'standalone','background_color'=>'#fff9f1','theme_color'=>'#75421f','lang'=>'fr','icons'=>$icons],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);exit;
  }
  if($part==='sw.js'){
   header('Content-Type: application/javascript; charset=UTF-8');
   // No cache storage or offline access to any private content.
   echo "self.addEventListener('install',()=>self.skipWaiting());self.addEventListener('activate',e=>e.waitUntil(self.clients.claim()));";exit;
  }
  if(preg_match('/^icon-(180|192|512)\.png$/D',$part,$m)){self::icon((int)$m[1]);exit;}
  if($part!==''){status_header(404);header('Content-Type: text/plain; charset=UTF-8');echo 'Page introuvable.';exit;}
  $error='';$person=self::session();
  if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
   if(!self::origin_ok()){status_header(403);echo 'Requête refusée.';exit;}
   $action=$_POST['review_action']??'';
   if($action==='login'&&!$person)$error=self::login();
   elseif($action==='logout'&&$person){
    // Revoke only the authenticated token, never a more recent replacement.
    $key=self::key('session',$person);$record=get_option($key,[]);
    $cookie=$_COOKIE[self::COOKIE]??'';$token=explode('.',$cookie,2)[1]??'';
    if(is_array($record)&&hash_equals((string)($record['hash']??''),self::digest($token)))self::consume($key,$record);
    self::cookie('',time()-3600);wp_safe_redirect(self::url(),303);exit;
   }
  }
  header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; worker-src 'self'; manifest-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
  header('Content-Type: text/html; charset=UTF-8');self::screen($person,$error);exit;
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
  $image=$id&&wp_attachment_is_image($id)?wp_get_attachment_image($id,'thumbnail',false,['alt'=>'','style'=>'width:'.$size.'px;height:'.$size.'px;object-fit:cover;border-radius:50%;']):'';
  return $image?:'<span class="review-avatar" style="display:inline-grid;place-items:center;width:'.$size.'px;height:'.$size.'px;border-radius:50%;background:#f4e3d1;color:#75421f;font-size:24px;font-weight:700">'.esc_html(substr(self::PEOPLE[$person],0,1)).'</span>';
 }
 static function screen($person,$error): void {
  $icon=get_site_icon_url(180,self::url('icon-180.png'));
  ?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow,noarchive"><meta name="theme-color" content="#fff9f1"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="Célestin"><meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="manifest" href="<?php echo esc_url(self::url('manifest.webmanifest')); ?>"><link rel="apple-touch-icon" href="<?php echo esc_url($icon); ?>"><title>Célestin — Espace privé</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#fff9f1;color:#4e3527;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}main{max-width:520px;margin:auto;padding:calc(30px + env(safe-area-inset-top)) 22px calc(28px + env(safe-area-inset-bottom))}header{display:flex;align-items:center;gap:14px;margin-bottom:34px}header img{width:64px;height:64px;border-radius:17px}h1{font-size:23px;line-height:1.2;margin:0;color:#75421f}h2{font-size:22px;margin:0 0 12px;color:#75421f}p{margin:8px 0 16px}.sub{color:#806957;font-size:14px}.panel{background:#fff;border:1px solid #e8d9c9;border-radius:17px;padding:22px;margin:18px 0}label{display:block;font-weight:600;margin-bottom:8px}input,button{width:100%;font:inherit;border-radius:10px;padding:13px;border:1px solid #d5c1ad}input{font-size:16px;letter-spacing:1px;text-transform:uppercase;background:#fffcf8}button{background:#75421f;color:white;font-weight:600;margin-top:12px;border-color:#75421f;cursor:pointer}.secondary{background:transparent;color:#75421f}.error{color:#a1272b}.profile{display:flex;align-items:center;gap:13px;margin:10px 0}.empty{text-align:center;padding:24px 12px}.empty b{display:block;font-size:19px;color:#75421f}.install{font-size:14px;color:#705542}.install strong{display:block;margin-bottom:6px}footer{font-size:12px;color:#806957;text-align:center;margin-top:26px}
</style></head><body><main>
<header><img alt="" src="<?php echo esc_url($icon); ?>"><div><h1>Célestin le renardeau</h1><div class="sub">Espace privé de relecture</div></div></header>
<?php if($person): ?>
<div class="profile"><?php echo self::avatar($person); ?><div><h2 style="margin:0">Bonjour <?php echo esc_html(self::PEOPLE[$person]); ?> !</h2><span class="sub">Téléphone autorisé</span></div></div>
<section class="panel empty"><b>Aucune vérification pour le moment</b><p class="sub">Cet espace accueillera les histoires à lire et les audios à écouter.</p></section>
<form method="post" action="<?php echo esc_url(self::url()); ?>"><input type="hidden" name="review_action" value="logout"><button class="secondary">Se déconnecter</button></form>
<?php else: ?>
<section class="panel"><h2>Bienvenue !</h2><p>Entre ton code d'invitation personnel pour accéder à ton espace.</p>
<?php if($error): ?><p role="alert" class="error"><?php echo esc_html($error); ?></p><?php endif; ?>
<form method="post" action="<?php echo esc_url(self::url()); ?>"><input type="hidden" name="review_action" value="login"><label for="code">Code d'invitation</label><input id="code" name="code" placeholder="XXXX-XXXX-XXXX-XXXX" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" maxlength="24" required><button>Accéder à mon espace</button></form></section>
<?php endif; ?>
<section id="install" class="panel install"><strong>Installer sur iPhone</strong>Ouvre cette page dans Safari, touche Partager puis « Sur l'écran d'accueil ». Ouvre ensuite l'icône Célestin. Il est préférable de saisir le code depuis cette icône.</section>
<footer>Accès réservé · Célestin le renardeau</footer></main>
<script>if(window.navigator.standalone||matchMedia('(display-mode: standalone)').matches)document.getElementById('install').hidden=true;if('serviceWorker'in navigator)navigator.serviceWorker.register(<?php echo wp_json_encode(self::url('sw.js')); ?>).catch(()=>{});</script></body></html>
<?php
 }
 static function admin(): void {
  if(!current_user_can('manage_options'))return;
  $code='';$target='';$notice='';
  if(($_SERVER['REQUEST_METHOD']??'')==='POST'&&isset($_POST['cel_review_action'])){
   check_admin_referer('cel_review_admin');
   $action=sanitize_key($_POST['cel_review_action']);$target=sanitize_key($_POST['person']??'');
   if(isset(self::PEOPLE[$target])){
    if($action==='invite'){
     $raw=strtoupper(bin2hex(random_bytes(8)));
     if(update_option(self::key('invite',$target),['hash'=>self::digest($raw),'expires'=>time()+DAY_IN_SECONDS],false)){
      $code=implode('-',str_split($raw,4));$notice='Code créé pour '.self::PEOPLE[$target].'.';
     }else $notice='Impossible de créer le code.';
    }elseif($action==='revoke'){
     delete_option(self::key('invite',$target));delete_option(self::key('session',$target));$notice='Accès et invitations révoqués.';
    }elseif($action==='avatar'){
     $id=absint($_POST['avatar']??0);$avatars=self::profiles();
     if(!$id||wp_attachment_is_image($id)){$avatars[$target]=$id;update_option('cel_review_avatars',$avatars,false);$notice='Vignette enregistrée.';}
    }
   }
  }
  echo '<div class="wrap"><h1>Relecture &amp; validation</h1><p>Application privée · première version, sans contenu partagé.</p><p><a class="button button-primary" target="_blank" rel="noopener" href="'.esc_url(self::url()).'">Ouvrir l’espace iPhone</a> <code>'.esc_html(self::url()).'</code></p>';
  if($notice)echo '<div class="notice notice-info inline"><p>'.esc_html($notice).'</p></div>';
  if($code)echo '<div class="notice notice-success inline"><p>Invitation '.esc_html(self::PEOPLE[$target]).' · valable 24 h, une seule utilisation.</p><p><strong style="font-size:24px;letter-spacing:2px;user-select:all">'.esc_html($code).'</strong></p><p>Copie le code maintenant : il ne sera plus affiché.</p></div>';
  echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(270px,1fr));gap:16px;max-width:850px;margin-top:20px">';
  foreach(self::PEOPLE as $person=>$name){
   $session=get_option(self::key('session',$person),[]);$invite=get_option(self::key('invite',$person),[]);
   $connected=is_array($session)&&($session['expires']??0)>time();$pending=is_array($invite)&&($invite['expires']??0)>time();
   echo '<section style="background:white;border:1px solid #e6d9cd;border-radius:12px;padding:18px"><div style="display:flex;gap:12px;align-items:center">'.self::avatar($person).'<div><h2 style="margin:0">'.esc_html($name).'</h2><p style="margin:4px 0">'.($connected?'Téléphone autorisé':'Aucun téléphone autorisé').'</p></div></div><p>'.($pending?'Invitation en cours':'Aucune invitation active').'</p>';
   foreach(['invite'=>'Générer un code','revoke'=>'Révoquer les accès'] as $action=>$label){
    echo '<form method="post" style="display:inline-block;margin:4px 5px 4px 0">'.wp_nonce_field('cel_review_admin','_wpnonce',true,false).'<input type="hidden" name="person" value="'.esc_attr($person).'"><button class="button '.($action==='invite'?'button-primary':'').'" name="cel_review_action" value="'.esc_attr($action).'">'.esc_html($label).'</button></form>';
   }
   echo '<form method="post" style="margin-top:14px" class="cel-review-avatar-form">'.wp_nonce_field('cel_review_admin','_wpnonce',true,false).'<input type="hidden" name="person" value="'.esc_attr($person).'"><input type="hidden" name="avatar" value="'.absint(self::profiles()[$person]??0).'"><button type="button" class="button cel-review-pick">Choisir une vignette</button> <button type="button" class="button cel-review-clear">Retirer</button> <button class="button" name="cel_review_action" value="avatar">Enregistrer</button><span class="cel-review-preview" style="display:block;margin-top:8px"></span></form></section>';
  }
  echo '</div><p>Un téléphone actif par profil. Une nouvelle connexion avec un code remplace la précédente. Les textes, audios et notifications ne sont pas encore activés.</p></div>';
  ?>
<script>document.addEventListener('DOMContentLoaded',()=>{document.querySelectorAll('.cel-review-avatar-form').forEach(form=>{const field=form.querySelector('[name=avatar]'),preview=form.querySelector('.cel-review-preview');form.querySelector('.cel-review-pick').addEventListener('click',()=>{const frame=wp.media({title:'Choisir la vignette',library:{type:'image'},multiple:false});frame.on('select',()=>{const a=frame.state().get('selection').first().toJSON();field.value=a.id;const img=document.createElement('img');img.src=a.sizes?.thumbnail?.url||a.url;img.style.cssText='width:56px;height:56px;object-fit:cover;border-radius:50%';preview.replaceChildren(img);});frame.open();});form.querySelector('.cel-review-clear').addEventListener('click',()=>{field.value=0;preview.textContent='Vignette retirée — enregistrer pour confirmer.';});});});</script>
<?php
 }
}
