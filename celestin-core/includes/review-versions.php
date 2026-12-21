<?php
if (!defined('ABSPATH')) exit;

/** Product releases are explicit editorial decisions, independent of code deployment. */
final class Celestin_Review_Versions {
 const SCOPES=['platform'=>'Plateforme','reviewer'=>'Espace relecteur'];
 static function parts($version): array {
  if(!is_string($version)||!preg_match('/^(0|[1-9][0-9]{0,3})\.(0|[1-9][0-9]{0,3})(?:\.(0|[1-9][0-9]{0,3}))?$/D',$version,$m))return [];
  return [(int)$m[1],(int)$m[2],(int)($m[3]??0)];
 }
 static function newer($version,$current): bool {
  $v=self::parts($version);$c=self::parts($current);return $v&&$c&&($v<=>$c)>0;
 }
 static function announces($scope,$version,$current): bool {
  $v=self::parts($version);$c=self::parts($current);
  return $scope==='reviewer'&&$v&&$c&&$v[0]>$c[0];
 }
 static function state($scope): array {
  $default=['current'=>'1.0','draft_version'=>'1.1','draft_notes'=>$scope==='reviewer'?"Retour et avance rapides de 10 secondes.\nRéécoute des 10 secondes avant et après une annotation.\nAmélioration de la navigation et de la lisibilité des demandes sur mobile.":'','history'=>[]];
  return array_replace($default,(array)get_option('cel_release_'.$scope,[]));
 }
 static function url(): string {return admin_url('admin.php?page=cel-review-versions');}
 static function redirect($scope,$status,$sent=0,$total=0): void {
  wp_safe_redirect(add_query_arg(['scope'=>$scope,'release_status'=>$status,'sent'=>$sent,'total'=>$total],self::url()),303);exit;
 }
 static function submit(): void {
  if(!current_user_can('manage_options'))wp_die('Accès réservé à l’administration.',403);
  check_admin_referer('cel_release_change');
  $scope=sanitize_key($_POST['scope']??'');
  if(!isset(self::SCOPES[$scope]))wp_die('Module invalide.',400);
  $mode=sanitize_key($_POST['release_mode']??'');
  if(!in_array($mode,['draft','publish'],true))self::redirect($scope,'invalid');
  $version=trim(sanitize_text_field(wp_unslash($_POST['version']??'')));
  $notes=trim(sanitize_textarea_field(wp_unslash($_POST['notes']??'')));
  $key='cel_release_'.$scope;$raw=get_option($key,null);$state=self::state($scope);
  $expected=sanitize_text_field(wp_unslash($_POST['expected_current']??''));
  if($expected!==$state['current']||!self::newer($version,$state['current'])||strlen($notes)>1500||($mode==='publish'&&$notes===''))self::redirect($scope,'invalid');
  $announce=$mode==='publish'&&self::announces($scope,$version,$state['current']);
  $next=$state;$next['draft_version']=$version;$next['draft_notes']=$notes;
  if($mode==='publish'){
   $next['current']=$version;
   $next['history']=array_slice(array_merge([['version'=>$version,'notes'=>$notes,'date'=>time(),'announced'=>$announce]],$state['history']),0,100);
   $v=self::parts($version);$next['draft_version']=$v[0].'.'.($v[1]+1);$next['draft_notes']='';
  }
  if($raw!==null&&$next===$state)self::redirect($scope,'saved');
  $saved=$raw===null?add_option($key,$next,'',false):Celestin_Review_App::replace_record($key,$raw,$next);
  if(!$saved)self::redirect($scope,'conflict');
  if($mode==='draft')self::redirect($scope,'saved');
  $sent=0;$total=0;
  if($announce){
   foreach(Celestin_Review_App::people() as $person=>$name){
    if(!Celestin_Review_App::account($person)||Celestin_Review_App::disabled($person))continue;
    $total++;
    try{[$ok]=Celestin_Review_Push::send($person,$notes,0,'Nouvelle version '.$version.' de Célestin','app_release',$version);if($ok)$sent++;}catch(Throwable $e){error_log('Célestin : échec d’une notification de version.');}
   }
  }
  self::redirect($scope,$announce?'announced':'published',$sent,$total);
 }
 static function history($scope): void {
  $state=self::state($scope);
  echo '<div class="cel-release-history"><h3>Historique des versions</h3>';
  if(!$state['history'])echo '<p>Version initiale 1.0. Aucune autre version publiée.</p>';
  foreach($state['history'] as $entry){
   echo '<details style="padding:12px 0;border-bottom:1px solid var(--edge,#ddd)"><summary style="cursor:pointer"><strong>Version '.esc_html($entry['version']).'</strong> · '.esc_html(wp_date('d/m/Y H:i',$entry['date'])).'</summary><p style="white-space:pre-wrap;overflow-wrap:anywhere">'.esc_html($entry['notes']).'</p></details>';
  }
  echo '</div>';
 }
 static function reader_history(): void {
  $state=self::state('reviewer');
  echo '<p><strong>Version actuelle : '.esc_html($state['current']).'</strong></p>';
  self::history('reviewer');
  if(current_user_can('manage_options'))echo '<p><a href="'.esc_url(self::url()).'">Gérer les versions officielles</a></p>';
 }
 static function admin(): void {
  if(!current_user_can('manage_options'))return;
  $scope=sanitize_key($_GET['scope']??'reviewer');if(!isset(self::SCOPES[$scope]))$scope='reviewer';
  $state=self::state($scope);$status=sanitize_key($_GET['release_status']??'');
  echo '<div class="wrap"><h1>Gestion des versions</h1><p>Les déploiements techniques ne changent pas les versions officielles. Seule une publication majeure de l’espace relecteur (ex. 1.1 → 2.0) envoie une notification aux relecteurs actifs.</p><nav class="nav-tab-wrapper">';
  foreach(self::SCOPES as $key=>$label){$v=self::state($key);echo '<a class="nav-tab'.($key===$scope?' nav-tab-active':'').'" href="'.esc_url(add_query_arg('scope',$key,self::url())).'">'.esc_html($label).' · v'.esc_html($v['current']).'</a>';}
  echo '</nav>';
  $messages=['saved'=>'Brouillon enregistré. Aucune notification envoyée.','published'=>'Version publiée sans notification.','announced'=>'Version publiée. Notifications push acceptées : '.absint($_GET['sent']??0).' / '.absint($_GET['total']??0).' relecteurs actifs. Le centre de notifications conserve les annonces.','invalid'=>'La version doit être supérieure à la version actuelle (ex. 1.1 ou 2.0). Les nouveautés sont obligatoires pour publier et limitées à 1 500 octets. Vérifie également que la version actuelle n’a pas changé.','conflict'=>'Une autre modification a été enregistrée. Vérifie le brouillon avant de réessayer.'];
  if(isset($messages[$status]))echo '<div class="notice notice-'.(in_array($status,['invalid','conflict'],true)?'error':'success').'"><p>'.esc_html($messages[$status]).'</p></div>';
  echo '<h2>'.esc_html(self::SCOPES[$scope]).' — version actuelle '.esc_html($state['current']).'</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="max-width:760px">';
  wp_nonce_field('cel_release_change');
  echo '<input type="hidden" name="action" value="cel_release_change"><input type="hidden" name="scope" value="'.esc_attr($scope).'"><input type="hidden" name="expected_current" value="'.esc_attr($state['current']).'"><p><label for="cel-release-version"><strong>Prochaine version</strong></label><br><input id="cel-release-version" name="version" type="text" required maxlength="14" value="'.esc_attr($state['draft_version']).'" placeholder="1.1 ou 2.0"></p><p><label for="cel-release-notes"><strong>Nouveautés / corrections</strong></label><br><textarea id="cel-release-notes" name="notes" rows="8" style="width:100%" maxlength="1500" placeholder="Une nouveauté par ligne">'.esc_textarea($state['draft_notes']).'</textarea></p><p id="cel-release-policy" aria-live="polite"></p><p><button class="button" type="submit" name="release_mode" value="draft">Enregistrer le brouillon</button> <button class="button button-primary" type="submit" name="release_mode" value="publish" id="cel-release-publish">Publier la version</button></p></form>';
  self::history($scope);
  ?>
<script>(()=>{const field=document.getElementById('cel-release-version'),policy=document.getElementById('cel-release-policy'),publish=document.getElementById('cel-release-publish'),scope=<?php echo wp_json_encode($scope); ?>,current=<?php echo wp_json_encode($state['current']); ?>;function major(){return scope==='reviewer'&&Number(field.value.split('.')[0])>Number(current.split('.')[0]);}function sync(){policy.textContent=major()?'Publication majeure : une notification contenant les nouveautés sera envoyée aux relecteurs.':'Publication sans notification.';}field.addEventListener('input',sync);sync();publish.addEventListener('click',e=>{if(!confirm(major()?'Publier cette version et notifier les relecteurs ?':'Publier cette version officielle sans notification ?'))e.preventDefault();});})();</script>
<?php
  echo '</div>';
 }
}
add_action('admin_post_cel_release_change',[Celestin_Review_Versions::class,'submit']);
