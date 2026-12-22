<?php
if (!defined('ABSPATH')) exit;

/** Product releases are deliberate decisions, not a notification for every code deployment. */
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
 static function journal($scope): array {
  $raw=file_get_contents(dirname(__DIR__).'/release-changelog.json');
  $data=json_decode($raw?:'{}',true);$out=[];$seen=[];
  foreach((array)($data['entries']??[]) as $e){
   if(!is_array($e)||($e['scope']??'')!==$scope||!is_string($e['id']??null)||!is_string($e['notes']??null)||trim($e['notes'])===''||isset($seen[$e['id']]))continue;
   $seen[$e['id']]=true;$out[]=$e;
  }return $out;
 }
 static function merge_journal($state,$entries): array {
  $ids=(array)($state['journal_ids']??[]);$draft=trim((string)($state['draft_notes']??''));$published=implode("\n",array_column((array)($state['history']??[]),'notes'));$pending=0;
  foreach($entries as $e){
   if(in_array($e['id'],$ids,true))continue;
   $line=trim($e['notes']);
   if(str_contains($draft,$line)||str_contains($published,$line)){$ids[]=$e['id'];continue;}
   $next=trim($draft."\n".$line);
   if(strlen($next)>1500){$pending++;continue;}
   $draft=$next;$ids[]=$e['id'];
  }
  $state['draft_notes']=$draft;$state['journal_ids']=$ids;
  return [$state,$pending];
 }
 static function journal_view($scope): void {
  echo '<details class="cel-release-journal" style="margin:15px 0"><summary style="cursor:pointer;font-weight:600">Journal des nouveautés enregistrées</summary>';
  foreach(array_reverse(self::journal($scope)) as $e)echo '<p style="font-size:13px;border-bottom:1px solid var(--settings-border,#ddd);padding-bottom:8px"><small>'.esc_html($e['date']??'').'</small><br>'.esc_html($e['notes']).'</p>';
  echo '</details>';
 }
 static function state($scope,$withJournal=true): array {
  $default=['current'=>'1.0','draft_version'=>'1.1','draft_notes'=>$scope==='reviewer'?"Retour et avance rapides de 10 secondes.\nRéécoute des 10 secondes avant et après une annotation.\nAmélioration de la navigation et de la lisibilité des demandes sur mobile.":'','history'=>[]];
  $stored=(array)get_option('cel_release_'.$scope,[]);$state=array_replace($default,$stored);
  // Prepare this developer-classified major release for manual publication only.
  if($scope==='reviewer'&&($state['prepared_draft_id']??'')!=='relecture-parcours-2026-12-22'){
   if(!$stored)$state['draft_version']=self::next_official($state['current'],'major');
   if(!$stored)$state['draft_notes']='• Un parcours de relecture plus clair : demandes numérotées, étapes indépendantes, navigation simplifiée et dates de vérification visibles.
• Écoute audio facilitée : lecteur toujours accessible, retours rapides de 5 et 10 secondes et réécoute autour des annotations.
• Activités : consignes et modèle colorié accessibles pendant la vérification.
• Suivi des demandes amélioré : échéances, avatars, pictogrammes harmonisés et historique des notifications archivées.';
   $state['prepared_draft_id']='relecture-parcours-2026-12-22';
  }
  // Also clean the existing saved draft, without changing published release history.
  if($scope==='reviewer'&&($state['prepared_draft_id']??'')==='relecture-parcours-2026-12-22'){
   $state['draft_notes']=trim(str_replace('• Côté administration : tri et validation des retours, transfert des remarques aux textes, aux pistes audio et aux pages des livres dans de nouvelles versions de travail, sans écraser les versions relues.','',(string)$state['draft_notes']));
   $state['draft_notes']=str_replace('pictogrammes harmonisés et suppression des notifications lues.','pictogrammes harmonisés et historique des notifications archivées.',$state['draft_notes']);
  }
  if($withJournal)[$state]=self::merge_journal($state,self::journal($scope));
  return $state;
 }
 static function url(): string {return admin_url('admin.php?page=cel-review-versions');}
 static function mobile_url(): string {return add_query_arg(['view'=>'profile','settings'=>'versions'],Celestin_Review_App::url('gestion/'));}
 private static $mobile=false;
 static function redirect($scope,$status,$sent=0,$total=0): void {
  wp_safe_redirect(add_query_arg(['scope'=>$scope,'release_status'=>$status,'sent'=>$sent,'total'=>$total],self::$mobile?self::mobile_url():self::url()),303);exit;
 }
 static function submit($mobile=false): void {
  self::$mobile=$mobile;
  if(!current_user_can('manage_options'))wp_die('Accès réservé à l’administration.','',['response'=>403]);
  check_admin_referer('cel_release_change');
  $scope=sanitize_key($_POST['scope']??'');
  if(!isset(self::SCOPES[$scope]))wp_die('Module invalide.','',['response'=>400]);
  $mode=sanitize_key($_POST['release_mode']??'');
  if(!in_array($mode,['draft','publish','refresh'],true))self::redirect($scope,'invalid');
  $version=trim(sanitize_text_field(wp_unslash($_POST['version']??'')));
  $notes=trim(sanitize_textarea_field(wp_unslash($_POST['notes']??'')));
  $key='cel_release_'.$scope;$raw=get_option($key,null);$state=self::state($scope,$mode!=='refresh');
  $expected=sanitize_text_field(wp_unslash($_POST['expected_current']??''));
  if($expected!==$state['current']||!self::newer($version,$state['current'])||strlen($notes)>1500||($mode==='publish'&&$notes===''))self::redirect($scope,'invalid');
  $announce=$mode==='publish'&&self::announces($scope,$version,$state['current']);
  $next=$state;$next['draft_version']=$version;$next['draft_notes']=$notes;
  $remaining=0;
  if($mode==='refresh'){
   // Import from the latest deployed journal; preserve the form's edits.
   [$next,$remaining]=self::merge_journal($next,self::journal($scope));
   $next['journal_refreshed_at']=time();
  }
  if($mode==='publish'){
   $next['current']=$version;
   $next['history']=array_slice(array_merge([['version'=>$version,'notes'=>$notes,'date'=>time(),'announced'=>$announce]],$state['history']),0,100);
   $v=self::parts($version);$next['draft_version']=$v[0].'.'.($v[1]+1);$next['draft_notes']='';
  }
  if($raw!==null&&$next===$raw)self::redirect($scope,'saved');
  $saved=$raw===null?add_option($key,$next,'',false):Celestin_Review_App::replace_record($key,$raw,$next);
  if(!$saved)self::redirect($scope,'conflict');
  if($mode==='refresh')self::redirect($scope,$remaining?'refreshed_partial':'refreshed');
  if($mode==='draft')self::redirect($scope,'saved');
  [$sent,$total]=$announce?self::notify_release($version,$notes):[0,0];
  self::redirect($scope,$announce?'announced':'published',$sent,$total);
 }
 private static function notify_release($version,$notes): array {
  $sent=0;$total=0;
  foreach(Celestin_Review_App::people() as $person=>$name){
   if(!Celestin_Review_App::account($person)||Celestin_Review_App::disabled($person))continue;
   $total++;
   try{[$ok]=Celestin_Review_Push::send($person,$notes,0,'Nouvelle version '.$version.' de Célestin','app_release',$version);if($ok)$sent++;}catch(Throwable $e){error_log('Célestin : échec d’une notification de version.');}
  }
  return [$sent,$total];
 }
 static function deployed_release($manifest): array {
  if(!is_array($manifest)||!array_key_exists('release',$manifest))throw new InvalidArgumentException('Manifeste de version invalide.');
  $r=$manifest['release'];if($r===null)return [];
  if(!is_array($r)||!is_string($r['id']??null)||!preg_match('/^[a-z0-9][a-z0-9-]{0,79}$/D',$r['id'])||!in_array($r['level']??null,['minor','major'],true)||!is_string($r['notes']??null))throw new InvalidArgumentException('Version de relecture invalide.');
  $notes=trim($r['notes']);if($notes===''||strlen($notes)>1500)throw new InvalidArgumentException('Nouveautés obligatoires, 1 500 octets maximum.');
  return ['id'=>$r['id'],'level'=>$r['level'],'notes'=>$notes];
 }
 static function next_official($current,$level): string {
  $v=self::parts($current);if(!$v||!in_array($level,['minor','major'],true))throw new InvalidArgumentException('Version actuelle invalide.');
  return $level==='major'?($v[0]+1).'.0':$v[0].'.'.($v[1]+1);
 }
 /** Invoked exclusively by the production deployment after health checks. */
 static function apply_deployed_release($manifest): array {
  if(PHP_SAPI!=='cli')throw new RuntimeException('Publication automatique réservée au déploiement.');
  $r=self::deployed_release($manifest);if(!$r)return ['status'=>'no_release'];
  $key='cel_release_reviewer';$raw=get_option($key,null);$state=self::state('reviewer');
  $applied=(array)($state['auto_release_ids']??[]);
  if(in_array($r['id'],$applied,true))return ['status'=>'already_published','version'=>$state['current']];
  $version=self::next_official($state['current'],$r['level']);
  if(!self::newer($version,$state['current']))throw new RuntimeException('Nouvelle version invalide.');
  $notes=trim(sanitize_textarea_field($r['notes']));if($notes==='')throw new RuntimeException('Nouveautés vides.');
  $announce=self::announces('reviewer',$version,$state['current']);
  $next=$state;$next['current']=$version;
  $next['history']=array_slice(array_merge([['version'=>$version,'notes'=>$notes,'date'=>time(),'announced'=>$announce,'source'=>'deployment','release_id'=>$r['id']]],$state['history']),0,100);
  $next['auto_release_ids']=array_merge($applied,[$r['id']]);
  // Consume the working draft only if it has no unpublished notes distinct from this release.
  $draft=trim((string)$state['draft_notes']);
  if($draft===''||$draft===$notes)$next['draft_notes']='';
  if(!self::newer($next['draft_version'],$version))$next['draft_version']=self::next_official($version,'minor');
  $saved=$raw===null?add_option($key,$next,'',false):Celestin_Review_App::replace_record($key,$raw,$next);
  if(!$saved)throw new RuntimeException('Conflit de publication. Relancer le déploiement.');
  // The committed release ID prevents duplicate notifications on repeated deployment.
  [$sent,$total]=$announce?self::notify_release($version,$notes):[0,0];
  return ['status'=>'published','version'=>$version,'announced'=>$announce,'push_accepted'=>$sent,'readers'=>$total];
 }
 static function requested_version(): string {
  $version=$_GET['release_version']??'';
  return self::parts($version)?$version:'';
 }
 static function detail_url($version,$admin=false): string {
  $args=['view'=>'profile','settings'=>'versions'];
  if($admin)$args['scope']='reviewer';
  if(self::parts($version))$args['release_version']=$version;
  return add_query_arg($args,Celestin_Review_App::url($admin?'gestion/':''));
 }
 static function history($scope,$selected=''): void {
  $state=self::state($scope);
  $requested=$selected;$selected=$selected?:$state['current'];
  $available=in_array($selected,array_column($state['history'],'version'),true);
  if(!$available)$selected=$state['current'];
  echo '<div class="cel-release-history"><h3>Historique des versions</h3>';
  if($requested&&!$available&&$requested!==$state['current'])echo '<p>Cette ancienne version ne figure plus dans l’historique disponible. Voici les versions conservées.</p>';
  if(!$state['history'])echo '<p>Version initiale 1.0. Aucune autre version publiée.</p>';
  $entries=$state['history'];
  if($requested&&$available){$entries=array_values(array_filter($entries,static fn($e)=>$e['version']!==$selected));foreach($state['history'] as $entry)if($entry['version']===$selected){array_unshift($entries,$entry);break;}}
  foreach($entries as $entry){
   echo '<details'.($entry['version']===$selected?' open':'').' style="padding:12px 0;border-bottom:1px solid var(--edge,#ddd)"><summary style="cursor:pointer"><strong>Version '.esc_html($entry['version']).'</strong>'.($entry['version']===$state['current']?' · Version actuelle':'').' · '.esc_html(wp_date('d/m/Y H:i',$entry['date'])).'</summary><h4 style="margin:14px 0 6px">Nouveautés et corrections</h4><p style="white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.6">'.esc_html($entry['notes']).'</p></details>';
  }
  echo '</div>';
 }
 static function reader_history($admin=false): void {
  $state=self::state('reviewer');$selected=self::requested_version();
  echo '<p><strong>Version actuelle : '.esc_html($state['current']).'</strong></p>';
  if($selected)echo '<p><a href="'.esc_url(add_query_arg('view','notifications',Celestin_Review_App::url($admin?'gestion/':''))).'">← Retour aux notifications</a></p>';
  self::history('reviewer',$selected);
  if($admin&&current_user_can('manage_options'))echo '<p><a href="'.esc_url(self::mobile_url()).'">Gérer les versions officielles</a></p>';
  elseif(current_user_can('manage_options'))echo '<p><a href="'.esc_url(self::url()).'">Gérer les versions officielles</a></p>';
 }
 static function mobile_admin(): void {
  if(!current_user_can('manage_options'))return;
  if(self::requested_version()){self::reader_history(true);return;}
  $scope=sanitize_key($_GET['scope']??'reviewer');if(!isset(self::SCOPES[$scope]))$scope='reviewer';$state=self::state($scope);$status=sanitize_key($_GET['release_status']??'');
  $messages=['refreshed'=>'Nouveautés actualisées et enregistrées. Aucune notification envoyée.','refreshed_partial'=>'Nouveautés actualisées. Le brouillon atteint sa limite ; le journal conserve les autres changements.','saved'=>'Brouillon enregistré.','published'=>'Version publiée sans notification.','announced'=>'Version publiée. '.absint($_GET['sent']??0).' / '.absint($_GET['total']??0).' notifications push acceptées.','invalid'=>'Vérifie le numéro de version et le contenu des nouveautés.','conflict'=>'Une autre modification a été enregistrée. Vérifie le brouillon avant de réessayer.'];
  $v=self::parts($state['current']);
  ?>
<style>
.cel-mobile-release{max-width:680px;margin:0 auto;color:inherit}.cel-mobile-release .cel-release-summary{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 0 18px;border-bottom:1px solid var(--settings-border)}.cel-mobile-release .cel-release-summary small{display:block;color:var(--settings-muted);font-size:13px}.cel-mobile-release .cel-release-summary strong{display:block;color:#e98932;font-size:30px;line-height:1.2}.cel-mobile-release .cel-release-summary span:last-child{font-size:12px;color:var(--settings-muted);text-align:right}.cel-mobile-release .cel-release-choice{display:flex;gap:8px;flex-wrap:wrap;margin:8px 0 0}.cel-settings .cel-mobile-release .cel-release-choice button{flex:1;min-width:100px;margin:0;background:transparent;color:inherit;border:1px solid var(--settings-border);font-size:13px;padding:8px}.cel-settings .cel-mobile-release .cel-release-choice button[aria-pressed=true]{border-color:#e98932;color:inherit;background:#e9893222}.cel-settings .cel-mobile-release form input,.cel-settings .cel-mobile-release textarea{width:100%;border:1px solid var(--settings-border);border-radius:8px;padding:11px 12px;font:inherit;color:inherit;background:transparent;box-sizing:border-box}.cel-settings .cel-mobile-release textarea{min-height:145px;resize:vertical;line-height:1.55}.cel-mobile-release label{font-size:14px}.cel-mobile-release .cel-release-policy{display:flex;align-items:center;gap:8px;padding:12px 0;color:var(--settings-muted);font-size:13px}.cel-mobile-release .cel-release-policy svg{flex:none}.cel-mobile-release .cel-release-policy.is-major{color:inherit}.cel-mobile-release .cel-release-actions{display:flex;gap:10px}.cel-settings .cel-mobile-release .cel-release-actions button{flex:1;min-height:46px;margin:0;font-size:14px;padding:10px 12px}.cel-settings .cel-mobile-release .cel-release-actions .cel-release-secondary{background:transparent;color:inherit;border:1px solid var(--settings-border)}.cel-mobile-release .cel-release-status{padding:10px 0;border-bottom:1px solid var(--settings-border);font-size:14px}.cel-mobile-release .cel-release-history{margin-top:24px}.cel-mobile-release .cel-release-history h3{margin:0 0 8px;font-size:16px}.cel-mobile-release .cel-release-history p{font-size:14px}.cel-mobile-release .cel-release-history details{border-color:var(--settings-border)!important}.cel-mobile-release .cel-release-history summary{overflow-wrap:anywhere}.cel-mobile-release .cel-release-hint{font-size:12px;color:var(--settings-muted);margin:7px 0}.cel-mobile-release #cel-release-count{text-align:right;font-size:12px;color:var(--settings-muted)}@media(max-width:420px){.cel-mobile-release .cel-release-actions{flex-direction:column}.cel-mobile-release .cel-release-actions button{width:100%}}
</style>
<div class="cel-mobile-release">
 <nav class="cel-release-choice" aria-label="Espaces" style="margin-bottom:12px"><?php foreach(self::SCOPES as $key=>$label): ?><a href="<?php echo esc_url(add_query_arg('scope',$key,self::mobile_url())); ?>" <?php if($key===$scope)echo 'aria-current="page"'; ?> style="flex:1;text-align:center;padding:8px 4px;border-bottom:2px solid <?php echo $key===$scope?'#e98932':'transparent'; ?>;text-decoration:none;font-size:13px"><?php echo esc_html($label); ?></a><?php endforeach; ?></nav>
 <div class="cel-release-summary"><span><small>Version officielle</small><strong>V<?php echo esc_html($state['current']); ?></strong></span><span><?php echo esc_html(self::SCOPES[$scope]); ?><br>Version en ligne</span></div>
 <?php if($scope==='reviewer'&&!empty($state['history'])): ?><p><a href="<?php echo esc_url(self::detail_url($state['current'],true)); ?>">Lire les nouveautés de la version actuelle →</a></p><?php endif; ?>
 <?php if(isset($messages[$status])): ?><p class="cel-release-status" role="status"><?php echo esc_html($messages[$status]); ?></p><?php endif; ?>
 <form method="post" action="<?php echo esc_url(self::mobile_url()); ?>" id="cel-mobile-release-form">
 <?php wp_nonce_field('cel_release_change'); ?>
 <input type="hidden" name="cel_release_mobile" value="1"><input type="hidden" name="scope" value="<?php echo esc_attr($scope); ?>"><input type="hidden" name="expected_current" value="<?php echo esc_attr($state['current']); ?>">
 <label for="cel-release-version">Prochaine version</label><input id="cel-release-version" name="version" type="text" required maxlength="14" value="<?php echo esc_attr($state['draft_version']); ?>" placeholder="1.1 ou 2.0">
 <div class="cel-release-choice" role="group" aria-label="Type de version"><button type="button" data-version="<?php echo esc_attr($v[0].'.'.($v[1]+1)); ?>">Mineure · V<?php echo esc_html($v[0].'.'.($v[1]+1)); ?></button><button type="button" data-version="<?php echo esc_attr(($v[0]+1).'.0'); ?>">Majeure · V<?php echo esc_html(($v[0]+1).'.0'); ?></button></div>
 <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin:12px 0 6px"><label for="cel-release-notes">Nouveautés et corrections</label><button type="submit" name="release_mode" value="refresh" style="width:auto;margin:0;padding:7px 10px;font-size:13px;background:transparent;color:inherit;border:1px solid var(--settings-border);border-radius:8px" aria-label="Actualiser les nouveautés">↻ Actualiser</button></div><textarea id="cel-release-notes" name="notes" rows="5" maxlength="1500" placeholder="Une nouveauté par ligne"><?php echo esc_textarea($state['draft_notes']); ?></textarea><div id="cel-release-count"></div>
 <div class="cel-release-policy" id="cel-release-policy" aria-live="polite"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg><span></span></div>
 <div class="cel-release-actions"><button class="cel-release-secondary" type="submit" name="release_mode" value="draft">Enregistrer le brouillon</button><button type="submit" name="release_mode" value="publish" id="cel-release-publish">Publier la version</button></div>
 <p class="cel-release-hint">Les corrections techniques restent silencieuses. Une version majeure identifiée lors du développement est annoncée après son déploiement.</p>
 </form>
 <?php if(!empty($state['journal_refreshed_at']))echo '<p class="cel-release-hint">Dernière actualisation : '.esc_html(wp_date('d/m/Y à H:i',$state['journal_refreshed_at'])).'</p>';self::journal_view($scope);self::history($scope); ?>
</div>
<script>(()=>{const form=document.getElementById('cel-mobile-release-form'),field=document.getElementById('cel-release-version'),notes=document.getElementById('cel-release-notes'),policy=document.getElementById('cel-release-policy'),count=document.getElementById('cel-release-count'),publish=document.getElementById('cel-release-publish'),buttons=form.querySelectorAll('[data-version]'),scope=<?php echo wp_json_encode($scope); ?>,current=<?php echo wp_json_encode($state['current']); ?>;function major(){return scope==='reviewer'&&Number(field.value.split('.')[0])>Number(current.split('.')[0]);}function sync(){buttons.forEach(b=>b.setAttribute('aria-pressed',String(field.value===b.dataset.version)));policy.classList.toggle('is-major',major());policy.querySelector('span').textContent=major()?'Notification aux relecteurs lors de la publication.':'Aucune notification ne sera envoyée.';publish.textContent=major()?'Publier et notifier':'Publier la version';const bytes=new TextEncoder().encode(notes.value.trim()).length;count.textContent=bytes+' / 1 500 octets';notes.setCustomValidity(bytes>1500?'Le texte est trop long.':'');}buttons.forEach(b=>b.addEventListener('click',()=>{field.value=b.dataset.version;sync();}));field.addEventListener('input',sync);notes.addEventListener('input',sync);sync();form.addEventListener('submit',e=>{if(e.submitter===publish&&!confirm(major()?'Publier cette version et envoyer les nouveautés aux relecteurs ?':'Publier cette version sans notification ?'))e.preventDefault();});})();</script>
<?php
 }
 static function admin(): void {
  if(!current_user_can('manage_options'))return;
  $scope=sanitize_key($_GET['scope']??'reviewer');if(!isset(self::SCOPES[$scope]))$scope='reviewer';
  $state=self::state($scope);$status=sanitize_key($_GET['release_status']??'');
  echo '<div class="wrap"><h1>Gestion des versions</h1><p>Les déploiements techniques restent silencieux. Les versions identifiées lors du développement sont publiées après validation du déploiement ; seules les versions majeures de l’espace relecteur envoient une notification. La publication manuelle reste disponible.</p><nav class="nav-tab-wrapper">';
  foreach(self::SCOPES as $key=>$label){$v=self::state($key);echo '<a class="nav-tab'.($key===$scope?' nav-tab-active':'').'" href="'.esc_url(add_query_arg('scope',$key,self::url())).'">'.esc_html($label).' · v'.esc_html($v['current']).'</a>';}
  echo '</nav>';
  $messages=['refreshed'=>'Nouveautés actualisées et enregistrées. Aucune notification envoyée.','refreshed_partial'=>'Nouveautés actualisées. Le brouillon atteint sa limite ; le journal conserve les autres changements.','saved'=>'Brouillon enregistré. Aucune notification envoyée.','published'=>'Version publiée sans notification.','announced'=>'Version publiée. Notifications push acceptées : '.absint($_GET['sent']??0).' / '.absint($_GET['total']??0).' relecteurs actifs. Le centre de notifications conserve les annonces.','invalid'=>'La version doit être supérieure à la version actuelle (ex. 1.1 ou 2.0). Les nouveautés sont obligatoires pour publier et limitées à 1 500 octets. Vérifie également que la version actuelle n’a pas changé.','conflict'=>'Une autre modification a été enregistrée. Vérifie le brouillon avant de réessayer.'];
  if(isset($messages[$status]))echo '<div class="notice notice-'.(in_array($status,['invalid','conflict'],true)?'error':'success').'"><p>'.esc_html($messages[$status]).'</p></div>';
  echo '<h2>'.esc_html(self::SCOPES[$scope]).' — version actuelle '.esc_html($state['current']).'</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="max-width:760px">';
  wp_nonce_field('cel_release_change');
  echo '<input type="hidden" name="action" value="cel_release_change"><input type="hidden" name="scope" value="'.esc_attr($scope).'"><input type="hidden" name="expected_current" value="'.esc_attr($state['current']).'"><p><label for="cel-release-version"><strong>Prochaine version</strong></label><br><input id="cel-release-version" name="version" type="text" required maxlength="14" value="'.esc_attr($state['draft_version']).'" placeholder="1.1 ou 2.0"></p><p><label for="cel-release-notes"><strong>Nouveautés / corrections</strong></label> <button class="button" type="submit" name="release_mode" value="refresh">↻ Actualiser les nouveautés</button><br><textarea id="cel-release-notes" name="notes" rows="8" style="width:100%" maxlength="1500" placeholder="Une nouveauté par ligne">'.esc_textarea($state['draft_notes']).'</textarea></p><p id="cel-release-policy" aria-live="polite"></p><p><button class="button" type="submit" name="release_mode" value="draft">Enregistrer le brouillon</button> <button class="button button-primary" type="submit" name="release_mode" value="publish" id="cel-release-publish">Publier la version</button></p></form>';
  if(!empty($state['journal_refreshed_at']))echo '<p>Dernière actualisation : '.esc_html(wp_date('d/m/Y à H:i',$state['journal_refreshed_at'])).'</p>';
  self::journal_view($scope);self::history($scope);
  ?>
<script>(()=>{const field=document.getElementById('cel-release-version'),policy=document.getElementById('cel-release-policy'),publish=document.getElementById('cel-release-publish'),scope=<?php echo wp_json_encode($scope); ?>,current=<?php echo wp_json_encode($state['current']); ?>;function major(){return scope==='reviewer'&&Number(field.value.split('.')[0])>Number(current.split('.')[0]);}function sync(){policy.textContent=major()?'Publication majeure : une notification contenant les nouveautés sera envoyée aux relecteurs.':'Publication sans notification.';}field.addEventListener('input',sync);sync();publish.addEventListener('click',e=>{if(!confirm(major()?'Publier cette version et notifier les relecteurs ?':'Publier cette version officielle sans notification ?'))e.preventDefault();});})();</script>
<?php
  echo '</div>';
 }
}
add_action('admin_post_cel_release_change',[Celestin_Review_Versions::class,'submit']);
