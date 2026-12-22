<?php
if (!defined('ABSPATH')) exit;
final class Celestin_Drafts {
 const TYPE='cel_ebauche';
 const SLUG='cel-organisation-drafts';
 const META='_cel_draft_workspace';
 const ACTIVITY_SLUG='cel-organisation-activities';
 const CHARACTER_SLUG='cel-organisation-characters';
 static function init(){
  add_action('init',[self::class,'register'],35);
  add_action('admin_menu',[self::class,'menu'],95);
  add_action('admin_post_cel_draft_save',[self::class,'save']);
  add_action('admin_post_cel_workshop_remove',[self::class,'workshop_remove']);
  add_action('admin_post_cel_workshop_character_save',[self::class,'save_character']);
  add_action('wp_ajax_cel_workshop_character_save',[self::class,'save_character']);
  add_action('admin_post_cel_independent_activity_save',[self::class,'save_independent_activity']);
  add_action('wp_ajax_cel_independent_activity_save',[self::class,'save_independent_activity']);
  add_action('wp_ajax_cel_draft_autosave',[self::class,'save']);
  add_filter('post_row_actions',[self::class,'import_action'],30,2);
  add_action('admin_post_cel_draft_import_story',[self::class,'import_story']);
  add_action('admin_post_cel_draft_export',[self::class,'export']);
  add_action('wp_ajax_cel_draft_export',[self::class,'export']);
  add_action('wp_ajax_cel_draft_term',[self::class,'create_term']);
  add_action('wp_ajax_cel_draft_audio_toggle',[self::class,'audio_toggle']);
  add_action('wp_ajax_cel_draft_proofread',[self::class,'proofread']);
  add_action('wp_ajax_cel_draft_classify',[self::class,'classify_summary']);
  add_action('wp_ajax_cel_draft_summarize',[self::class,'generate_summary']);
  add_action('wp_ajax_cel_draft_audio_tag',[self::class,'generate_audio_tag']);
 }
 static function workshop_trash_button($kind,$id,$key='',$restore=false){
  $op=$restore?'restore':'trash';
  $message=$kind==='story'?'Mettre cette histoire, sa page publique éventuelle et ses activités propres à la corbeille ? Les activités indépendantes et les médias sont conservés.':'Mettre cette activité à la corbeille ? Si elle est publiée, elle sera retirée du site.';
  if($kind==='character')$message='Mettre ce personnage à la corbeille ? Sa fiche publiée éventuelle sera retirée du site.';
  $label=$restore?'Restaurer':'Mettre à la corbeille';
  return '<form class="draft-card-trash-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'"'.(!$restore?' onsubmit="return confirm('.esc_attr(wp_json_encode($message)).');"':'').'><input type="hidden" name="action" value="cel_workshop_remove"><input type="hidden" name="kind" value="'.esc_attr($kind).'"><input type="hidden" name="item" value="'.esc_attr($id).'"><input type="hidden" name="key" value="'.esc_attr($key).'"><input type="hidden" name="operation" value="'.esc_attr($op).'">'.wp_nonce_field('cel_workshop_remove_'.$kind.'_'.$id.'_'.$key.'_'.$op,'_wpnonce',false,false).'<button type="submit" class="button '.($restore?'draft-trash-restore':'draft-card-trash').'" title="'.esc_attr($label).'" aria-label="'.esc_attr($label).'">'.($restore?'Restaurer':'<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5"/></svg>').'</button></form>';
 }
 static function workshop_remove(){
  if(!current_user_can('manage_options'))wp_die('Accès refusé.');
  $kind=sanitize_key($_POST['kind']??'');$id=absint($_POST['item']??0);$key=sanitize_key($_POST['key']??'');$op=sanitize_key($_POST['operation']??'');
  if(!in_array($kind,['story','activity','owned','character'],true)||!in_array($op,['trash','restore','detach'],true)||!$id)wp_die('Demande invalide.');
  check_admin_referer('cel_workshop_remove_'.$kind.'_'.$id.'_'.$key.'_'.$op);
  if($op==='trash'&&!EMPTY_TRASH_DAYS)wp_die('La corbeille WordPress est désactivée.');
  $post=get_post($id);
  if(!$post||($kind==='activity'?$post->post_type!=='cel_coloriage':($kind==='character'?$post->post_type!=='cel_personnage':$post->post_type!==self::TYPE))||!current_user_can($op==='detach'?'edit_post':'delete_post',$id))wp_die('Contenu introuvable ou accès refusé.');
  $redirect=$kind==='story'?self::url():($kind==='character'?self::characters_url():self::activities_url());
  if($kind==='owned'){
   if($post->post_status!=='private'||!in_array($op,['trash','detach'],true))wp_die('Demande invalide.');
   $d=(array)get_post_meta($id,self::META,true);
   if(!isset($d['activities'][$key])||$key===($d['covers']['audio_cover']??'')||str_starts_with($key,'audio-cover-'))wp_die('Activité introuvable ou coloriage obligatoire.');
   $pid=self::materialize_activity_reference($id,$key);
   if(!$pid||!current_user_can('edit_post',$pid)||($op==='trash'&&!current_user_can('delete_post',$pid)))wp_die('Impossible de conserver cette activité.');
   $d=(array)get_post_meta($id,self::META,true);$a=self::activity_defaults($d,$key);
   $group=str_starts_with($key,'activity-')?'act-'.$key:'ill-'.$key;
   $states=[];foreach(self::activity_drawing_steps($a['type']) as $step=>$label)$states[$step]=self::workflow_state($d,$group,$step);
   $updated=wp_update_post(wp_slash(['ID'=>$pid,'post_title'=>$a['title'],'post_excerpt'=>$a['resume']]),true);if(is_wp_error($updated))wp_die('Impossible de conserver les modifications.');
   foreach(['resume','type','pdf'] as $field)update_post_meta($pid,'_cel_f_'.$field,wp_slash($a[$field]??''));
   update_post_meta($pid,'_cel_pdf_url',$a['pdf']??'');update_post_meta($pid,'_cel_activity_solution_pdf',$a['model_pdf']??'');
   if($a['image']){update_post_meta($pid,'_cel_section_image_principal',$a['image']);set_post_thumbnail($pid,$a['image']);}else{delete_post_meta($pid,'_cel_section_image_principal');delete_post_thumbnail($pid);}
   if($a['model'])update_post_meta($pid,'_cel_section_image_modele_colore',$a['model']);else delete_post_meta($pid,'_cel_section_image_modele_colore');
   foreach((!empty($a['custom_terms'])?$a['terms']:($d['terms']??[])) as $tax=>$ids)if(is_object_in_taxonomy('cel_coloriage',$tax))wp_set_object_terms($pid,array_map('intval',(array)$ids),$tax);
   if($op==='trash'&&!wp_trash_post($pid))wp_die('Mise à la corbeille impossible.');
   $relations=(array)get_post_meta($pid,'_cel_relations',true);$public=self::publication_story_id($d);
   if($public)$relations['cel_histoire']=array_values(array_diff((array)($relations['cel_histoire']??[]),[$public]));
   update_post_meta($pid,'_cel_relations',$relations);
   update_post_meta($pid,'_cel_independent_activity_workflow',$states);update_post_meta($pid,'_cel_independent_activity_status',$a['status']);
   delete_post_meta($pid,'_cel_draft_source');delete_post_meta($pid,'_cel_draft_activity_key');
   unset($d['activities'][$key],$d['activity_destinations'][$key]);if(str_starts_with($key,'activity-'))unset($d['workflow'][$group]);
   $d['audio_activity_include']=array_values(array_diff((array)($d['audio_activity_include']??[]),[$key]));
   $d['audio_publication']['selected_activity_keys']=array_values(array_diff((array)($d['audio_publication']['selected_activity_keys']??[]),[$key]));
   $d['audio_publication']['activities']=array_values(array_diff((array)($d['audio_publication']['activities']??[]),[$pid]));
   $d['audio_publication']['selected_activity_ids']=array_values(array_diff((array)($d['audio_publication']['selected_activity_ids']??[]),[$pid]));
   $d['shared_activity_associations_saved']=true;$d['detached_activity_keys'][$key]=true;if(str_starts_with($key,'book-')){$bk=substr($key,5);if(isset($d['book_workspace']['items'][$bk]))$d['book_workspace']['items'][$bk]['activity']=false;}
   update_post_meta($id,self::META,wp_slash($d));
   if($op==='detach')$redirect=self::url(['id'=>$id,'tab'=>'activities']);
  }elseif($kind==='character'){
   if($op==='detach'||($op==='restore'?$post->post_status!=='trash':$post->post_status==='trash'))wp_die('Statut invalide.');
   if(!($op==='restore'?wp_untrash_post($id):wp_trash_post($id)))wp_die('Action impossible.');
  }elseif($kind==='activity'){
   if($op==='detach'||self::is_cover_activity_post($id)||get_post_meta($id,'_cel_draft_source',true))wp_die('Action indisponible.');
   if($op==='restore'?$post->post_status!=='trash':$post->post_status==='trash')wp_die('Statut invalide.');
   if(!($op==='restore'?wp_untrash_post($id):wp_trash_post($id)))wp_die('Action impossible.');
  }else{
   if($op==='detach'||($op==='restore'?$post->post_status!=='trash':$post->post_status!=='private'))wp_die('Statut invalide.');
   $d=(array)get_post_meta($id,self::META,true);
   if($op==='restore'){
    if(!wp_untrash_post($id))wp_die('Restauration impossible.');
    wp_update_post(['ID'=>$id,'post_status'=>'private']);
    foreach((array)get_post_meta($id,'_cel_workshop_trashed_children',true) as $child)if(get_post_status($child)==='trash'&&current_user_can('delete_post',$child))wp_untrash_post($child);
    delete_post_meta($id,'_cel_workshop_trashed_children');
   }else{
    $children=[];$public=absint($d['source_story_id']??0);if($public&&get_post_type($public)==='cel_histoire'&&get_post_status($public)!=='trash')$children[]=$public;
    $preview=absint($d['audio_preview_id']??0);if($preview&&get_post_type($preview)==='cel_histoire'&&(int)get_post_meta($preview,'_cel_audio_preview_source',true)===$id&&get_post_status($preview)!=='trash')$children[]=$preview;
    foreach(get_posts(['post_type'=>'cel_coloriage','post_status'=>['draft','pending','private','publish','future'],'numberposts'=>-1,'fields'=>'ids','meta_key'=>'_cel_draft_source','meta_value'=>$id]) as $child)$children[]=(int)$child;
    $children=array_values(array_unique($children));foreach($children as $child)if(!current_user_can('delete_post',$child))wp_die('Permission manquante sur un contenu associé.');
    $trashed=[];foreach($children as $child){if(!wp_trash_post($child)){foreach($trashed as $previous)wp_untrash_post($previous);wp_die('Mise à la corbeille incomplète.');}$trashed[]=$child;}
    update_post_meta($id,'_cel_workshop_trashed_children',$trashed);
    if(!wp_trash_post($id)){foreach($trashed as $previous)wp_untrash_post($previous);delete_post_meta($id,'_cel_workshop_trashed_children');wp_die('Mise à la corbeille impossible.');}
   }
  }
  wp_safe_redirect(add_query_arg('workshop_notice',$op,$redirect));exit;
 }
 static function workshop_trash_panel($kind){
  $items=get_posts(['post_type'=>$kind==='story'?self::TYPE:($kind==='character'?'cel_personnage':'cel_coloriage'),'post_status'=>'trash','numberposts'=>-1]);
  $items=array_filter($items,static fn($p)=>current_user_can('delete_post',$p->ID)&&($kind==='story'||!get_post_meta($p->ID,'_cel_draft_source',true)));
  echo '<details class="draft-pub-card draft-workshop-trash"><summary><span class="dashicons dashicons-trash" aria-hidden="true"></span> Corbeille ('.count($items).')</summary><p class="description">La restauration ne remet pas automatiquement en ligne les contenus. Les activités dissociées restent indépendantes.</p>';
  if(!$items)echo '<p>La corbeille est vide.</p>';
  foreach($items as $item)echo '<div class="draft-pub-line"><strong>'.esc_html($item->post_title?:'Sans titre').'</strong>'.self::workshop_trash_button($kind,$item->ID,'',true).'</div>';
  echo '</details>';
  echo '<style>.cel-drafts .draft-trash-corner{display:flex;justify-content:flex-end;align-items:center;margin:2px 0 8px;position:relative;z-index:11}.cel-drafts .draft-trash-corner .draft-workshop-trash{margin:0;padding:0;background:transparent;border:0;box-shadow:none;width:auto;max-width:100%;position:relative}.cel-drafts .draft-trash-corner .draft-workshop-trash summary{display:flex;align-items:center;gap:5px;cursor:pointer;list-style:none;padding:5px 9px;border:1px solid #e1d5c7;border-radius:6px;background:#fffaf3;color:#75421f;font-size:12px;line-height:18px}.cel-drafts .draft-trash-corner summary::-webkit-details-marker{display:none}.cel-drafts .draft-trash-corner summary .dashicons{font-size:15px;width:15px;height:15px}.cel-drafts .draft-trash-corner .draft-workshop-trash[open]{background:#fff;border:1px solid #e1d5c7;border-radius:8px;box-shadow:0 4px 14px #50341e16;padding:8px;width:min(420px,100%);box-sizing:border-box}.cel-drafts .draft-trash-corner .draft-workshop-trash[open] summary{border:0;background:transparent;justify-content:flex-end}.cel-drafts .draft-trash-corner summary:focus-visible{outline:2px solid #a85722;outline-offset:2px}</style><script>document.addEventListener("DOMContentLoaded",()=>{const trash=document.querySelector(".cel-drafts .draft-workshop-trash");if(!trash)return;const root=trash.closest(".cel-drafts");const header=root.querySelector(".cel-story-list-header,.cel-page-header"),tabs=root.querySelector(".cel-story-navigation,.draft-activity-origin-tabs,.draft-character-status-tabs"),target=root.querySelector(".draft-story-list-tools,.draft-library-search,.draft-list-tools,.draft-pile-toolbar");if(!target)return;const corner=document.createElement("div");corner.className="draft-trash-corner";corner.append(trash);if(tabs){let row=tabs.closest(".cel-workshop-tabs-row");if(!row){row=document.createElement("div");row.className="cel-workshop-tabs-row";tabs.before(row);row.append(tabs);}row.append(corner);}else if(header){const row=document.createElement("div");row.className="cel-workshop-tabs-row";row.append(corner);header.append(row);}else target.after(corner);});</script>';
 }
 static function audio_toggle(){
  check_ajax_referer('cel_draft_save','nonce');
  if(!current_user_can('manage_options'))wp_send_json_error('Accès refusé.',403);
  $id=absint($_POST['id']??0);if(!$id||!self::get($id))wp_send_json_error('Histoire introuvable.',404);
  $d=(array)get_post_meta($id,self::META,true);$enabled=($_POST['enabled']??'')==='1';
  $d['adaptation_enabled']['audio']=$enabled;
  update_post_meta($id,self::META,wp_slash($d));
  $saved=(array)get_post_meta($id,self::META,true);
  if(!isset($saved['adaptation_enabled']['audio'])||(bool)$saved['adaptation_enabled']['audio']!==$enabled)wp_send_json_error('Enregistrement impossible.',500);
  wp_send_json_success(['enabled'=>$enabled,'icons'=>self::format_icons(self::shared_illustrations($saved))]);
 }
 static function register(){
  register_post_type(self::TYPE,['label'=>'Histoires','public'=>false,'publicly_queryable'=>false,'show_ui'=>false,'show_in_rest'=>false,'rewrite'=>false,'supports'=>['title','editor','revisions'],'capabilities'=>['edit_post'=>'manage_options','read_post'=>'manage_options','delete_post'=>'manage_options'],'map_meta_cap'=>false]);
 }
 static function menu(){add_submenu_page('cel-organisation','Mes histoires','Mes histoires','manage_options',self::SLUG,[self::class,'render']);add_submenu_page('cel-organisation','Mes activités','Mes activités','manage_options',self::ACTIVITY_SLUG,[self::class,'render']);add_submenu_page('cel-organisation','Mes personnages','Mes personnages','manage_options',self::CHARACTER_SLUG,[self::class,'render']);}
 static function url($args=[]){return add_query_arg(array_merge(['page'=>self::SLUG],$args),admin_url('admin.php'));}
 static function get($id){$p=get_post($id);return $p&&$p->post_type===self::TYPE&&$p->post_status!=='trash'?$p:null;}
 static function statuses(){return ['idea'=>'Idée / à développer','writing'=>'En rédaction','production'=>'En production','review'=>'À relire / à valider','adaptation_ready'=>'Prêt pour adaptation','ready'=>'Prêt à publier','published'=>'Publié','paused'=>'En pause'];}
 static function status($d,$format='original'){$key=$format==='original'?($d['progress_status']??'idea'):($d['adaptation_status'][$format]??(self::adaptation_enabled($d,$format)?'production':'idea'));if($format==='original'){
   if(self::workflow_stats($d,self::workflow_scope($d,'original'))['pct']===100)$key='adaptation_ready';
   elseif(in_array($key,['adaptation_ready','ready','published'],true))$key='review';
  }return isset(self::statuses()[$key])?$key:'idea';}
 static function story_statuses(){
  return ['idea'=>'Brouillon','writing'=>'En rédaction','adaptation_ready'=>'Histoire terminée','audio_production'=>'En production audio','audio_review'=>'Audio · Infos à vérifier','audio_ready'=>'Audio prêt à publier','audio_scheduled'=>'Audio programmé','audio_published'=>'Audio publié · À jour','audio_update'=>'Audio publié · Mise à jour nécessaire','book_production'=>'En production livre','book_ready'=>'Livre prêt à publier','book_finished'=>'Livre terminé · mise en ligne validée','paused'=>'En pause'];
 }
 static function story_stage_keys($d,$title='',$body=''){
  $publishedId=self::publication_story_id($d);$live=$publishedId&&get_post_status($publishedId)==='publish';$liveStage=$live?(self::publication_changes($d,$title,$body)?'audio_update':'audio_published'):'';
  if(($d['progress_status']??'')==='paused')return $live?['paused',$liveStage]:['paused'];
  $writing=self::workflow_stats($d,self::workflow_scope($d,'original'));
  if($writing['pct']!==100){
   $started=trim(wp_strip_all_tags($body))!==''||$writing['done']>0;
   foreach(self::workflow_countable_steps($d,self::workflow_scope($d,'original')) as $step)if($step['state']!=='todo')$started=true;
   $stages=[$started?'writing':'idea'];if($live)$stages[]=$liveStage;return $stages;
  }
  $stages=[];
  if(self::adaptation_enabled($d,'audio')){
   $sid=self::publication_story_id($d);$published=$sid?get_post_status($sid):'';
   $cfg=(array)($d['audio_publication']??[]);$stats=self::workflow_stats($d,self::workflow_scope($d,'audio'));
   $filesReady=$stats['total']>0&&$stats['done']===$stats['total']&&self::audio_cover_approved($d)&&self::cover_activity_ready($d)&&self::publication_audio_url($d,'full',absint($cfg['narration']??0),true)&&self::publication_audio_url($d,'summary',absint($cfg['teaser']??0),true)&&trim($d['summary']??'')!==''&&trim(wp_strip_all_tags($body))!==''&&trim($title)!==''&&$title!=='Sans titre';
   if($published==='publish')$stages[]=self::publication_changes($d,$title,$body)?'audio_update':'audio_published';
   elseif($published==='future')$stages[]='audio_scheduled';
   elseif($filesReady)$stages[]=($cfg['information_review']??'review')==='approved'?'audio_ready':'audio_review';
   else $stages[]='audio_production';
  }
  if(self::adaptation_enabled($d,'book')){
   $scope=self::workflow_scope($d,'book');$stats=self::workflow_stats($d,$scope);
   if($stats['total']>0&&$stats['done']===$stats['total'])$stages[]='book_finished';
   else{
    unset($scope['book_finish'][1]['website']);$beforePublication=self::workflow_stats($d,$scope);
    $stages[]=$beforePublication['total']>0&&$beforePublication['done']===$beforePublication['total']?'book_ready':'book_production';
   }
  }
  if($live&&!in_array('audio_published',$stages,true)&&!in_array('audio_update',$stages,true))$stages[]=$liveStage;
  return $stages?:['adaptation_ready'];
 }
 static function story_status($d){return self::story_stage_keys($d)[0];}
 static function story_card_thumbnail($d){
  $items=(array)($d['illustrations']??[]);$covers=(array)($d['covers']??[]);$candidates=[];
  $approved=self::audio_cover_approved($d);$versions=self::audio_cover_versions($d);
  $front=$d['book_workspace']['items']['front']??[];
  $legacyFront=$items[$covers['book_front']??'']??[];
  if(self::adaptation_enabled($d,'book')){
   foreach(['image','line','reference'] as $field){$candidates[]=$front[$field]??0;$candidates[]=$legacyFront[$field]??0;}
  }
  if($approved)$candidates[]=$versions[$approved]['image']??0;
  $active=$approved&&isset($versions[$approved])?$versions[$approved]:(end($versions)?:[]);
  foreach(['image','coloring_image','reference'] as $field)$candidates[]=$active[$field]??0;
  foreach(['audio_cover','book_front','book_back'] as $slot)foreach(['image','line','reference'] as $field)$candidates[]=$items[$covers[$slot]??''][$field]??0;
  foreach($items as $item)$candidates[]=$item['image']??0;
  foreach((array)($d['pages']??[]) as $page)$candidates[]=$page['image']??0;
  foreach($candidates as $candidate)if($id=self::media($candidate,'image')){$image=wp_get_attachment_image($id,'thumbnail',false,['loading'=>'lazy','alt'=>'']);if($image)return '<span class="draft-story-card-thumb">'.$image.'</span>';}
  return '';
 }
 static function story_card_progress($d){
  $html='<div class="draft-story-card-progress" aria-label="Avancement de la production">';
  foreach(['original'=>['edit-page','Rédaction'],'audio'=>['format-audio','Audio'],'book'=>['book','Livre'],'activities'=>['art','Activités']] as $format=>$info){
   if($format==='activities'){$activity=self::activity_progress($d);if(!$activity['count'])continue;$pct=$activity['pct'];}
   else{if($format!=='original'&&!self::adaptation_enabled($d,$format))continue;$pct=self::progress_percent($d,$format);}
   $html.='<div class="draft-story-progress-line" data-complete="'.($pct===100?'true':'false').'"><span class="dashicons dashicons-'.esc_attr($info[0]).'" aria-hidden="true"></span><span class="draft-story-progress-label">'.esc_html($info[1]).'</span><span class="draft-story-progress-track"><span style="width:'.esc_attr($pct).'%"></span></span><strong>'.esc_html($pct).'%</strong></div>';
  }
  return $html.'</div>';
 }
 static function adaptation_enabled($d,$format){
  if(isset($d['adaptation_enabled'][$format]))return (bool)$d['adaptation_enabled'][$format];
  return !empty($d[$format])||!empty($d[$format.'_notes'])||($format==='audio'?(!empty($d['audio_files'])||!empty($d['source_audio_urls'])):!empty($d['pages']));
 }
 static function editorial_statuses(){return ['todo'=>'À faire','working'=>'En cours','review'=>'À valider','correction'=>'À corriger','validated'=>'Validé','paused'=>'En pause'];}
 static function editorial_select($name,$value,$label){
  $options=self::editorial_statuses();if($value==='done')$value='validated';if(!isset($options[$value]))$value='todo';
  echo '<label class="draft-editorial-label">'.esc_html($label).' <select class="draft-editorial-status" name="'.esc_attr($name).'" data-status="'.esc_attr($value).'">';
  foreach($options as $key=>$text)echo '<option value="'.esc_attr($key).'" '.selected($value,$key,false).'>'.esc_html($text).'</option>';
  echo '</select></label>';
 }
 static function audio_role($a){
  if(isset($a['role'])&&in_array($a['role'],['full','summary','other'],true))return $a['role'];
  $note=remove_accents(mb_strtolower((string)($a['note']??'')));
  return strpos($note,'resume')!==false||strpos($note,'extrait')!==false?'summary':(strpos($note,'narration')!==false?'full':'other');
 }
 static function audio_default_steps(){return ['adapt'=>'Adapter le texte pour la narration','record'=>'Générer ou enregistrer la narration','listen'=>'Écouter, modifier et corriger','listener'=>'Faire écouter à un proche et intégrer ses retours','edit'=>'Monter l’intro, l’outro et les bruitages si nécessaire','summary_record'=>'Enregistrer le résumé audio','summary_listen'=>'Écouter et corriger le résumé','summary_listener'=>'Faire écouter le résumé à un proche et intégrer ses retours','summary'=>'Valider le résumé audio','cover'=>'Créer la pochette audio'];}
 static function audio_steps($d){
  $defaults=self::audio_default_steps();$steps=[];
  foreach((array)($d['audio_steps']??[]) as $key=>$label){
   if(!is_string($key)||(!isset($defaults[$key])&&!preg_match('/^custom_[a-z0-9_]{1,60}$/D',$key))||!is_string($label))continue;
   $label=trim(sanitize_text_field($label));if($label==='')continue;
   if($key==='cover'&&in_array($label,['Pochette audio finalisée','Pochette audio'],true))$label=$defaults['cover'];
   $steps[$key]=mb_substr($label,0,180);
   if(count($steps)>=60)break;
  }
  if(empty($d['audio_steps_explicit']))foreach($defaults as $key=>$label)if(!isset($steps[$key]))$steps[$key]=$label;
  if(!isset($steps['cover']))$steps['cover']=$defaults['cover'];
  return $steps;
 }
 static function activity_drawing_steps($type){
  if(in_array(mb_strtolower(trim((string)$type)),['coloriage','illustration'],true))return self::cover_default_steps();
  return ['ai'=>'Création du croquis / Trouver la référence','rule'=>'Création de la règle','design'=>'Dessin / création','layout'=>'Finalisation / mise en page','solution'=>'Création du fichier solution'];
 }
 static function activity_drawing_title($a){
  return 'Création de l’activité : '.($a['title']??'').' ('.($a['type']??'Activité').')';
 }
 static function activity_drawing_groups($d){
  $groups=[];$cover=$d['covers']['audio_cover']??'';
  foreach((array)($d['activities']??[]) as $key=>$a){
   if($key===$cover||!str_starts_with($key,'activity-')||empty($a['title']))continue;
   $groups['act-'.$key]=[self::activity_drawing_title($a),self::activity_drawing_steps($a['type']??'')];
  }
  return $groups;
 }
 static function workflow_groups($d){
  $groups=['writing'=>['Étapes de rédaction de l’histoire',['write'=>'Écrire l’histoire','summary'=>'Écrire le résumé','proof'=>'Vérifier et corriger le texte','reader'=>'Faire lire à un proche et intégrer ses retours']]];
  if(self::adaptation_enabled($d,'audio'))$groups['audio']=['Production audio',self::audio_steps($d)];
  $groups+=self::activity_drawing_groups($d);
  if(self::adaptation_enabled($d,'book')){
   $groups['book']=['Livre · Préparation des scènes',['adapt'=>'Reprendre le texte existant et l’adapter au livre','scenes'=>'Découper le texte en scènes à illustrer','references'=>'Imaginer et générer les références de chaque scène','layout'=>'Construire le chemin de fer : pages, doubles pages et placement du texte','inventory'=>'Établir la liste complète des illustrations à dessiner']];
  }
  $groups['artwork']=['Illustrations et coloriages',['plan'=>'Prévoir les illustrations nécessaires']];
  foreach((array)($d['illustrations']??[]) as $key=>$item){
   $groups['ill-'.$key]=[$item['title']?:'Illustration sans titre',['ai'=>'Création du croquis / Trouver la référence','line'=>'Tracé noir','flat'=>'Couleurs en aplat','shade'=>'Ombres et lumières','final'=>'Finaliser l’illustration','coloring'=>'Exporter le tracé noir pour le coloriage']];
  }
  if(self::adaptation_enabled($d,'book')){
   $groups['book_finish']=['Livre · Finalisation et publication',['design'=>'Mettre en page l’intégralité du livre','back_summary'=>'Rédiger le résumé de quatrième de couverture','audio_summary'=>'Enregistrer et monter le résumé audio du livre','print_test'=>'Réaliser un test d’impression','review'=>'Faire relire le livre complet par plusieurs personnes','corrections'=>'Intégrer les retours et valider le bon à tirer','print_final'=>'Lancer l’impression définitive','website'=>'Mettre le livre en ligne sur le site']];
  }
  return $groups;
 }
 static function cover_default_steps(){return ['ai'=>'Création du croquis / Trouver la référence','line'=>'Tracé noir','flat'=>'Couleurs en aplat','shade'=>'Ombres et lumières','final'=>'Finalisation','coloring'=>'Export coloriage'];}
 static function cover_steps($d=[]){
  $defaults=self::cover_default_steps();$steps=[];
  foreach((array)($d['audio_cover_steps_config']??[]) as $key=>$label){
   if(!is_string($key)||(!isset($defaults[$key])&&!preg_match('/^custom_[a-z0-9_]{1,60}$/D',$key))||!is_string($label))continue;
   $label=trim(sanitize_text_field($label));if($label==='')continue;
   $steps[$key]=mb_substr($label,0,180);
   if(count($steps)>=60)break;
  }
  if(empty($d['audio_cover_steps_explicit']))foreach($defaults as $key=>$label)if(!isset($steps[$key]))$steps[$key]=$label;
  return $steps;
 }
 static function cover_step_state($d,$step){
  $manual=$d['audio_cover_steps'][$step]??null;
  if(isset(self::editorial_statuses()[$manual??'']))return $manual;
  if(!isset(self::cover_default_steps()[$step]))return 'todo';
  $key=$d['covers']['audio_cover']??'';
  if($step==='coloring')return !empty($d['activities'][$key]['image'])?'validated':'todo';
  $item=$d['illustrations'][$key]??[];
  if(!$item&&in_array($d['audio_workflow_manual']['cover']??'', ['done','validated'],true))return 'validated';
  if($item)return self::workflow_state($d,'ill-'.$key,$step);
  return 'todo';
 }
 static function cover_parent_state($d){
  $states=[];foreach(self::cover_steps($d) as $step=>$label)$states[]=self::cover_step_state($d,$step);
  if(count(array_filter($states,static function($v){return $v==='validated';}))===count($states))return 'validated';
  foreach(['correction','review','working','paused'] as $state)if(in_array($state,$states,true))return $state;
  return in_array('validated',$states,true)?'working':'todo';
 }
 static function audio_workflow_state($d,$step){
  if($step==='cover'){
   $key=$d['covers']['audio_cover']??'';$item=$d['illustrations'][$key]??[];
   if(empty($item['image']))return 'todo';
   $status=$item['status']??'idea';
   return $status==='done'?'validated':($status==='review'?'review':($status==='idea'?'todo':'working'));
  }
  $role=$step==='summary'?'summary':'full';$best='todo';
  foreach((array)($d['audio_files']??[]) as $file){
   if(empty($file['id'])||self::audio_role($file)!==$role)continue;
   $status=$file['status']??'todo';
   if(in_array($status,['done','validated'],true))return 'validated';
   if($status!=='todo')$best=$status;
  }
  return $best;
 }
 static function workflow_state($d,$group,$step){
  if($group==='writing'&&$step==='summary'&&!isset($d['workflow']['writing']['summary']))return trim((string)($d['summary']??''))!==''?'validated':'todo';
  if($group==='audio'&&$step==='cover')return self::cover_parent_state($d);
  if($group==='audio'){
   $manual=$step==='adapt'?($d['adaptation_text_status']['audio']??null):($d['audio_workflow_manual'][$step]??null);
   if($manual==='done')$manual='validated';
   if(isset(self::editorial_statuses()[$manual??'']))return $manual;
  }
  if($group==='audio'&&in_array($step,['edit','summary','cover'],true))return self::audio_workflow_state($d,$step);
  if($group==='audio'&&in_array($step,['summary_record','summary_listen','summary_listener'],true)){
   if(self::audio_workflow_state($d,'summary')==='validated')return 'validated';
   foreach(array_reverse((array)($d['audio_files']??[])) as $file)if(empty($file['archived'])&&!empty($file['id'])&&self::audio_role($file)==='summary'){
    if($step==='summary_record')return 'validated';
    $state=$file['checks'][substr($step,8)]??'todo';return in_array($state,['done','validated'],true)?'validated':(in_array($state,['todo','working','review','correction','paused'],true)?$state:'todo');
   }
   return 'todo';
  }
  if($group==='audio'&&in_array($step,['record','listen','listener'],true)){
   if(self::audio_workflow_state($d,'edit')==='validated')return 'validated';
   $files=array_reverse((array)($d['audio_files']??[]));
   foreach($files as $file)if(empty($file['archived'])&&!empty($file['id'])&&self::audio_role($file)==='full'){
    if($step==='record')return 'validated';
    if(isset($file['checks'][$step])){$state=$file['checks'][$step];return in_array($state,['done','validated'],true)?'validated':(in_array($state,['todo','working','review','correction','paused'],true)?$state:'todo');}
    return 'todo';
   }
   return 'todo';
  }
  if(strpos($group,'ill-')===0&&$step==='coloring')return !empty($d['activities'][substr($group,4)]['image'])?'validated':'todo';
  $legacy=['design'=>'design','review'=>'review'];
  $value=$d['workflow'][$group][$step]??(($group==='book_finish'&&isset($legacy[$step]))?($d['workflow']['book'][$legacy[$step]]??'todo'):'todo');
  if(!isset($d['workflow'][$group][$step])){
   if($group==='writing'&&$step==='write'&&in_array($d['progress_status']??'idea',['review','adaptation_ready','ready','published'],true))$value='validated';
   if($group==='writing'&&$step==='proof'&&in_array($d['progress_status']??'idea',['adaptation_ready','ready','published'],true))$value='validated';
   if(in_array($group,['audio','book'],true)&&$step==='adapt'&&in_array($d['adaptation_text_status'][$group]??'todo',['done','validated'],true))$value='validated';
   if(strpos($group,'ill-')===0){
    $status=$d['illustrations'][substr($group,4)]['status']??'idea';
    $levels=['idea'=>0,'sketch'=>1,'line'=>1,'line_done'=>2,'color'=>2,'finish'=>3,'review'=>4,'done'=>5];$steps=['ai'=>1,'line'=>2,'flat'=>3,'shade'=>4,'final'=>5];
    if(isset($steps[$step])&&($levels[$status]??0)>=$steps[$step])$value='validated';
   }
  }
  return in_array($value,['todo','working','review','correction','validated','paused'],true)?$value:'todo';
 }
 static function workflow_scope($d,$format='all'){
  $groups=self::workflow_groups($d);
  if($format==='all')return $groups;
  if($format==='audio')return array_intersect_key($groups,['audio'=>true]);
  if($format==='audio_workspace')return array_intersect_key($groups,['audio'=>true]);
  if($format==='activities')return self::activity_drawing_groups($d);
  $out=[];
  foreach($groups as $key=>$info){
   if($key==='writing'||($format==='audio'&&$key==='audio')||($format==='book'&&in_array($key,['book','book_finish'],true)))$out[$key]=$info;
   if($format==='original')continue;
   if($key==='artwork')$out[$key]=$info;
   if(strpos($key,'ill-')===0){
    $id=substr($key,4);$item=$d['illustrations'][$id]??[];$audio=($d['covers']['audio_cover']??'')===$id;
    $book=in_array($id,[$d['covers']['book_front']??'', $d['covers']['book_back']??''],true);
    foreach((array)($d['pages']??[]) as $page)if(!empty($item['image'])&&(int)$item['image']===(int)($page['image']??0))$book=true;
    if(!$audio&&!$book||($format==='audio'&&$audio)||($format==='book'&&$book))$out[$key]=$info;
   }
  }
  return $out;
 }
 static function workflow_countable_steps($d,$groups){
  $entries=[];$coverKey=$d['covers']['audio_cover']??'';
  $includesCover=isset($groups['audio'][1]['cover']);
  foreach($groups as $group=>$info){
   if($includesCover&&$coverKey!==''&&$group==='ill-'.$coverKey)continue;
   foreach($info[1] as $step=>$label){
    if($group==='audio'&&$step==='cover'){
     foreach(self::cover_steps($d) as $sub=>$name)$entries[]=['label'=>$name,'state'=>self::cover_step_state($d,$sub),'phase'=>'Atelier dessin'];
    }else $entries[]=['label'=>$label,'state'=>self::workflow_state($d,$group,$step),'phase'=>$info[0]];
   }
  }
  return $entries;
 }
 static function workflow_stats($d,$groups){
  $entries=self::workflow_countable_steps($d,$groups);$total=count($entries);$done=0;$next='';$nextGroup='';
  foreach($entries as $entry){
   if($entry['state']==='validated')$done++;
   elseif($next===''){$next=$entry['label'];$nextGroup=$entry['phase'];}
  }
  return ['total'=>$total,'done'=>$done,'pct'=>$total?($done===$total?100:min(99,(int)round(100*$done/$total))):0,'next'=>$next,'phase'=>$nextGroup];
 }
 static function workflow_percent($d){
  return self::workflow_stats($d,self::workflow_groups($d))['pct'];
 }
 static function phase_label($stats){
  if($stats['pct']===100)return 'Validé';
  $phase=$stats['phase']??'';
  if($phase==='Étapes de rédaction de l’histoire')return 'En écriture / relecture';
  if($phase==='Production audio')return 'En production audio';
  if(strpos($phase,'Livre · Préparation')===0)return 'En préparation du livre';
  if(strpos($phase,'Livre · Finalisation')===0)return 'En finalisation du livre';
  return 'En dessin / illustrations';
 }
 static function activity_drawing_block($d,$group,$info){
  $stats=self::workflow_stats($d,[$group=>$info]);
  echo '<div class="draft-activity-drawing" data-activity-group="'.esc_attr($group).'"><div class="draft-activity-drawing-heading"><strong>'.esc_html($info[0]).'</strong><small class="draft-activity-drawing-count">'.esc_html($stats['done'].' / '.$stats['total']).'</small>'.(str_starts_with($group,'act-activity-')?'<strong class="draft-activity-drawing-percent">'.esc_html($stats['pct']).'%</strong>':'').'</div>';
  foreach($info[1] as $step=>$label){
   $state=self::workflow_state($d,$group,$step);
   echo '<label class="draft-workflow-row draft-activity-drawing-step" data-key="'.esc_attr($group.'/'.$step).'" data-label="'.esc_attr($label).'"><span>'.esc_html($label).'</span><select class="draft-editorial-status draft-workflow-state" name="'.esc_attr('workflow['.$group.']['.$step.']').'" data-status="'.esc_attr($state).'" aria-label="'.esc_attr($label).'">';
   foreach(['todo'=>'À faire','working'=>'En cours','review'=>'À valider','correction'=>'À corriger','validated'=>'Validé','paused'=>'En pause'] as $value=>$name)echo '<option value="'.esc_attr($value).'" '.selected($state,$value,false).'>'.esc_html($name).'</option>';
   echo '</select></label>';
  }
  echo '</div>';
 }
 static function workflow_panel($d,$format='all',$compact=false){
  $groups=self::workflow_scope($d,$compact&&$format==='audio'?'audio_workspace':$format);$stats=self::workflow_stats($d,$format==='audio'?self::workflow_scope($d,'audio'):$groups);
  $titles=['all'=>'Avancement global de l’histoire','original'=>'Avancement du texte original','audio'=>'Avancement de l’adaptation audio','book'=>'Avancement de l’adaptation livre'];
  echo '<div class="draft-workflow" data-cover-illustration="'.esc_attr(!empty($d['covers']['audio_cover'])?'ill-'.$d['covers']['audio_cover']:'').'"><input type="hidden" name="workflow_present" value="1"><div class="draft-workflow-top"><div class="draft-workflow-heading"><h2>'.esc_html($titles[$format]).'</h2><span class="draft-phase-label">'.esc_html(self::phase_label($stats)).'</span></div><div class="draft-workflow-next"><strong>Prochaine étape :</strong><span class="draft-workflow-next-label">'.esc_html($stats['next']?:'Toutes les étapes sont validées').'</span></div><div class="draft-workflow-totals"><strong class="draft-workflow-percent">'.esc_html($stats['pct']).'%</strong><small class="draft-workflow-count">'.esc_html($stats['done'].' / '.$stats['total'].' étapes validées').'</small></div></div><div class="draft-workflow-meter"><span style="width:'.esc_attr($stats['pct']).'%"></span></div>';
  if($format==='all'){
   echo '<div class="draft-overview-grid">';
   foreach(['original'=>'Texte original','audio'=>'Adaptation audio','book'=>'Adaptation livre'] as $kind=>$label){
    $enabled=$kind==='original'||self::adaptation_enabled($d,$kind);$scope=self::workflow_scope($d,$kind);$stats=self::workflow_stats($d,$scope);
    $keys=[];foreach($scope as $group=>$info)foreach($info[1] as $step=>$name)$keys[]=$group.'/'.$step;
    echo '<article class="draft-overview-card" data-keys="'.esc_attr(wp_json_encode($keys)).'" data-enabled="'.($enabled?'1':'0').'"><h3>'.esc_html($label).'</h3>';
    if(!$enabled){echo '<p>Non prévue</p></article>';continue;}
    echo '<strong class="draft-overview-percent">'.esc_html($stats['pct']).'%</strong><div class="draft-overview-meter"><span style="width:'.esc_attr($stats['pct']).'%"></span></div><small class="draft-overview-count">'.esc_html($stats['done'].' / '.$stats['total'].' étapes validées').'</small><p>Prochaine étape : <strong class="draft-overview-next">'.esc_html($stats['next']?:'Terminée').'</strong></p><details><summary>Étapes réalisées</summary><ul class="draft-overview-done">';
    foreach(self::workflow_countable_steps($d,$scope) as $entry)if($entry['state']==='validated')echo '<li>'.esc_html($entry['label']).'</li>';
    echo '</ul></details></article>';
   }
   echo '</div>';
  }
  echo '<div class="draft-workflow-grid">';
  $displayGroups=[];
  foreach($groups as $group=>$info){
   if($compact&&str_starts_with($group,'act-'))continue;
   if($compact&&$group==='audio'&&isset($info[1]['cover'])){
    $steps=$info[1];$cover=$steps['cover'];unset($steps['cover']);
    $displayGroups[]=[$group,[$info[0],$steps],'production'];
    $displayGroups[]=[$group,['Atelier dessin',['cover'=>$cover]],'drawing'];
   }else $displayGroups[]=[$group,$info,''];
  }
  foreach($displayGroups as [$group,$info,$section]){
   $stats=self::workflow_stats($d,[$group=>$info]);$isIll=strpos($group,'ill-')===0;
   $open=$compact?($group==='audio'||($isIll&&$stats['done']>0&&$stats['done']<$stats['total'])):(!$isIll||($stats['done']>0&&$stats['done']<$stats['total']));
   if($section!==''){$artwork=sanitize_key($_GET['section']??'')==='artwork';$open=$section==='drawing'?$artwork:!$artwork;}
   echo '<details class="draft-workflow-group"'.($section!==''?' data-audio-workflow-section="'.esc_attr($section).'"':'').' '.($open?'open':'').'><summary><strong>'.esc_html($info[0]).'</strong><span class="draft-group-heading-actions"><span class="draft-group-count">'.esc_html($stats['done'].' / '.$stats['total']).'</span>'.($compact&&$group==='audio'&&$section!=='drawing'?'<button type="button" class="button draft-audio-steps-open" aria-haspopup="dialog"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span> Modifier</button>':'').'</span></summary><div class="draft-group-meter"><span style="width:'.esc_attr($stats['pct']).'%"></span></div>';
   foreach($info[1] as $step=>$label){
    $state=self::workflow_state($d,$group,$step);
    $editableAudio=$compact&&$group==='audio';
    if($group==='audio'&&$step==='cover'){
     $coverDone=0;foreach(self::cover_steps($d) as $sub=>$name)if(self::cover_step_state($d,$sub)==='validated')$coverDone++;
     $coverStatic=$section==='drawing';
     echo ($coverStatic?'<div class="draft-cover-task draft-cover-task-static"><div class="draft-workflow-row draft-cover-task-heading"':'<details class="draft-cover-task"'.($compact?' open':'').'><summary class="draft-workflow-row"').' data-label="'.esc_attr($label).'" data-key="audio/cover"><span>'.esc_html($label).'</span><small class="draft-cover-task-count">'.esc_html($coverDone.' / '.count(self::cover_steps($d))).'</small><select class="draft-editorial-status draft-workflow-state" data-status="'.esc_attr($state).'" disabled aria-label="Statut automatique de la pochette">';
     foreach(self::editorial_statuses() as $value=>$name)echo '<option value="'.esc_attr($value).'" '.selected($state,$value,false).'>'.esc_html($name).'</option>';
     echo '</select>'.($coverStatic?'</div>':'</summary>').'<div class="draft-cover-task-children">';
     foreach(self::cover_steps($d) as $sub=>$name){
      $subState=self::cover_step_state($d,$sub);$manual=isset($d['audio_cover_steps'][$sub]);
      echo '<label class="draft-cover-subtask" data-step="'.esc_attr($sub).'" data-manual="'.($manual?'1':'0').'"><span>'.esc_html($name).'</span><select class="draft-editorial-status draft-cover-substate" data-status="'.esc_attr($subState).'"'.($editableAudio?' name="audio_cover_steps['.esc_attr($sub).']"':' disabled').' aria-label="'.esc_attr($name).'">';
      foreach(self::editorial_statuses() as $value=>$caption)echo '<option value="'.esc_attr($value).'" '.selected($subState,$value,false).'>'.esc_html($caption).'</option>';
      echo '</select>';
      if($editableAudio)echo '<input type="hidden" name="audio_cover_changed['.esc_attr($sub).']" value="'.($manual?'1':'0').'">';
      echo '</label>';
     }
     echo '</div>'.($coverStatic?'</div>':'</details>');continue;
    }
    $fieldName=$editableAudio&&$step==='adapt'?'adaptation_text_status':'workflow['.$group.']['.$step.']';
    $manual=$editableAudio&&$step!=='adapt'&&isset($d['audio_workflow_manual'][$step]);
    echo '<label class="draft-workflow-row" data-label="'.esc_attr($label).'" data-key="'.esc_attr($group.'/'.$step).'"'.($manual?' data-manual="1"':'').'><span>'.esc_html($label).'</span><select class="draft-editorial-status draft-workflow-state" name="'.esc_attr($fieldName).'" data-status="'.esc_attr($state).'"'.(($compact&&$group==='writing')?' disabled title="Statut du texte original"':($group==='audio'&&!$editableAudio?' disabled title="Statut modifiable dans Adaptation audio"':'')).'>';
    foreach(['todo'=>'À faire','working'=>'En cours','review'=>'À valider','correction'=>'À corriger','validated'=>'Validé','paused'=>'En pause'] as $value=>$name)echo '<option value="'.esc_attr($value).'" '.selected($state,$value,false).'>'.esc_html($name).'</option>';
    echo '</select>';
    if($editableAudio&&$step!=='adapt')echo '<input type="hidden" class="draft-audio-manual-flag" name="'.esc_attr('audio_manual_changed['.$step.']').'" value="0">';
    echo '</label>';
   }
   echo '</details>';
  }
  echo '</div></div>';
 }
 static function progress_steps($format){
  $steps=['original'=>['idea'=>'Idée et scénario définis','text'=>'Texte rédigé','review'=>'Relecture et corrections terminées','final'=>'Texte final validé'],'audio'=>['text'=>'Adaptation du texte terminée','voice'=>'Narration enregistrée','sound'=>'Musique et bruitages intégrés','review'=>'Écoute et corrections terminées','summary'=>'Résumé audio terminé','final'=>'Audio final validé'],'book'=>['text'=>'Texte adapté et relu','scenes'=>'Découpage des scènes terminé','references'=>'Références visuelles des scènes prêtes','layout'=>'Chemin de fer défini','inventory'=>'Liste des illustrations complète','illustrations'=>'Illustrations terminées','design'=>'Mise en page terminée','back_summary'=>'Résumé arrière rédigé','audio_summary'=>'Résumé audio terminé','print_test'=>'Test d’impression effectué','review'=>'Relectures externes et corrections terminées','final'=>'Livre final validé','print_final'=>'Impression définitive réalisée','website'=>'Livre mis en ligne']];
  return $steps[$format]??[];
 }
 static function progress_percent($d,$format){
  return self::workflow_stats($d,self::workflow_scope($d,$format))['pct'];
 }
 static function progress_panel($d,$format){
  $steps=self::progress_steps($format);$done=(array)($d['progress_steps'][$format]??[]);$pct=self::progress_percent($d,$format);
  echo '<details class="draft-progress-checklist"><summary><strong>Étapes d’avancement</strong><span class="draft-step-meter"><span style="width:'.esc_attr($pct).'%"></span></span><strong class="draft-step-percent">'.esc_html($pct).'%</strong></summary><input type="hidden" name="progress_steps_present" value="1"><div class="draft-step-list">';
  foreach($steps as $key=>$label)echo '<label><input type="checkbox" name="progress_steps[]" value="'.esc_attr($key).'" '.checked(in_array($key,$done,true),true,false).'>'.esc_html($label).'</label>';
  echo '</div></details>';
 }
 static function cover_activity_ready($d){
  $key=$d['covers']['audio_cover']??'';
  return $key!==''&&self::media($d['illustrations'][$key]['image']??0,'image')&&self::media($d['activities'][$key]['image']??0,'image');
 }
 static function shared_activity_chains($d,$optional_only=false){
  $chains=[];$labels=array_keys(self::cover_default_steps());
  if(!$optional_only&&self::adaptation_enabled($d,'audio')){
   $states=[];foreach(self::cover_steps($d) as $k=>$label)$states[$k]=self::cover_step_state($d,$k);
   if(!self::cover_activity_ready($d)&&!in_array('todo',$states,true)&&!array_filter($states,static fn($s)=>$s!=='validated'))$states['coloring']='todo';
   $chains[]=$states;
  }
  if(self::adaptation_enabled($d,'book')){
   $w=$d['book_workspace']??[];$placed=self::book_activity_placements($w);$items=$w['items']??[];if(!isset($items['front']))$items['front']=[];
   foreach($items as $k=>$item){if($optional_only&&$k==='front')continue;if($k!=='front'&&(!isset($placed[$k])||empty($item['activity'])||!empty($item['outside'])||in_array($item['kind']??'',['text','blank'],true)))continue;
    $states=[];foreach($labels as $step)$states[$step]=$item['steps'][$step]??'todo';
    if(empty($item['line']))$states['coloring']='todo';if(empty($item['image']))$states['final']='todo';$chains[]=$states;
   }
  }
  return $chains;
 }
 static function activity_progress($d){
  $groups=self::activity_drawing_groups($d);$stats=self::workflow_stats($d,$groups);
  $total=$stats['total'];$done=$stats['done'];$created=0;$count=count($groups);foreach(self::shared_activity_chains($d) as $chain){$n=count($chain);$v=count(array_filter($chain,static fn($s)=>$s==='validated'));$total+=$n;$done+=$v;$count++;if($n&&$v===$n)$created++;}
  foreach($groups as $key=>$info){$one=self::workflow_stats($d,[$key=>$info]);if($one['total']&&$one['total']===$one['done'])$created++;}
  foreach(self::associated_activity_ids($d) as $pid){$snapshot=self::associated_activity_snapshot($pid);if(!$snapshot)continue;$steps=$snapshot['steps'];$n=count($steps);$valid=count(array_filter($steps,static fn($step)=>$step['state']==='validated'));$total+=$n;$done+=$valid;$count++;if($n&&$valid===$n)$created++;}
  return ['pct'=>$total?($done===$total?100:min(99,(int)round(100*$done/$total))):0,'created'=>$created,'count'=>$count];
 }
 static function format_icons($d){
  $html='<span class="draft-format-icons">';
  foreach(['original'=>['edit-page','Texte original'],'audio'=>['format-audio','Audio'],'book'=>['book','Livre']] as $format=>$info){
   $enabled=$format==='original'||self::adaptation_enabled($d,$format);if(!$enabled)continue;
   $status=self::status($d,$format);$tone='neutral';
   $pct=self::progress_percent($d,$format);$label=$info[1].' : '.self::statuses()[$status].' · '.$pct.' %';
   $html.='<span class="draft-format-icon" data-format="'.esc_attr($format).'" data-tone="'.esc_attr($tone).'" title="'.esc_attr($label).'" aria-label="'.esc_attr($label).'">'.($format==='audio'?'<svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 14v-3a9 9 0 0 1 18 0v3"/><rect x="3" y="12" width="5" height="8" rx="2"/><rect x="16" y="12" width="5" height="8" rx="2"/></svg>':'<span class="dashicons dashicons-'.esc_attr($info[0]).'" aria-hidden="true"></span>').'<small>'.esc_html($pct).'%</small></span>';
  }
  $activity=self::activity_progress($d);
  { // Toujours afficher les activités avec les autres indicateurs, même à 0 / 0.
   $label='Activités : '.$activity['pct'].' % · '.$activity['created'].' / '.$activity['count'].' activités créées';
   $html.='<span class="draft-format-icon draft-format-activity" data-format="activities" data-tone="neutral" title="'.esc_attr($label).'" aria-label="'.esc_attr($label).'"><span class="dashicons dashicons-art" aria-hidden="true"></span><span class="draft-activity-icon-values"><small>'.esc_html($activity['pct']).'%</small><span class="draft-activity-icon-count">'.esc_html($activity['created'].' / '.$activity['count']).'</span></span></span>';
  }
  return $html.'</span>';
 }
 static function month_icon($name){
  $icons=['janvier'=>'👑','fevrier'=>'🥞','mars'=>'🎭','avril'=>'🐣','mai'=>'💐','juin'=>'🍒','juillet'=>'🏖️','aout'=>'🌻','septembre'=>'🎒','octobre'=>'🎃','novembre'=>'🍄','decembre'=>'🎄'];
  return $icons[trim(remove_accents(mb_strtolower($name)))]??'';
 }
 static function category_chip($name,$tax){
  $n=remove_accents(mb_strtolower($name));
  $rules=[
   'cel_book_event'=>['carnaval'=>'🎭','chandeleur'=>'🥞','epiphanie'=>'👑','musique'=>'🎵','meres'=>'🌷','peres'=>'👔','halloween'=>'🎃','noel'=>'🎄','nouvel an|saint.sylvestre'=>'🎆','paques'=>'🐣','rentree'=>'🎒','saint.nicolas'=>'🎁','vacances.*hiver'=>'❄️','vacances.*ete'=>'☀️','vacances.*printemps'=>'🌸','vacances.*automne|toussaint'=>'🍂','1er mai|premier mai|muguet'=>'🌼','fontaine'=>'⛲','anniversaire'=>'🎂','saint.valentin'=>'💌','14 juillet'=>'🎇','vacances'=>'🧳'],
   'cel_book_season'=>['printemps'=>'🌸','ete'=>'☀️','automne'=>'🍂','hiver'=>'❄️'],
   'cel_collection'=>['crepes?'=>'🥞','patisserie|gateau'=>'🧁','cuisine|recette'=>'🍳','amitie'=>'🤝','famille'=>'🏡','emotion'=>'💛','aventure'=>'🧭','nature|environnement'=>'🌿','animaux'=>'🐾','ecole'=>'🎒','peur'=>'😨','joie'=>'😊','tristesse'=>'💧','colere'=>'😠','entraide|solidarite'=>'🤝','decouverte'=>'🔎','humour'=>'😄','tradition'=>'🎉','difference'=>'🌈','quotidien'=>'🏠','courage'=>'💪','partage'=>'🤲']
  ];
  $icon=$tax==='cel_book_month'?(self::month_icon($name)?:'📅'):($tax==='cel_book_event'?'🎉':($tax==='cel_book_season'?'🍃':'🏷️'));
  foreach($rules[$tax]??[] as $pattern=>$symbol)if(preg_match('/'.$pattern.'/u',$n)){$icon=$symbol;break;}
  $tone=$tax==='cel_book_event'?'sun':($tax==='cel_book_season'?'nature':'theme');
  foreach(['winter'=>'noel|hiver|neige|glace|janvier','autumn'=>'halloween|automne|octobre|citrouille','nature'=>'nature|jardin|muguet|paques|animaux','family'=>'printemps|famille|amitie|meres|peres|amour|emotion','sun'=>'crepe|cuisine|patisserie|chandeleur|gateau|ete|soleil'] as $color=>$pattern)if(preg_match('/'.$pattern.'/u',$n)){$tone=$color;break;}
  if($tax==='cel_book_season')$tone=['printemps'=>'spring','ete'=>'sun','automne'=>'autumn','hiver'=>'winter'][trim($n)]??$tone;
  return '<span class="draft-tax-chip" data-tone="'.esc_attr($tone).'"><span class="draft-tax-emoji" aria-hidden="true">'.esc_html($icon).'</span>'.esc_html($name).'</span>';
 }
 static function taxonomies(){return ['cel_collection'=>'Thèmes','cel_book_event'=>'Événements','cel_book_season'=>'Saisons','cel_book_collection'=>'Collections','cel_book_age'=>'Tranches d’âge','cel_book_month'=>'Mois'];}
 static function create_term(){
  check_ajax_referer('cel_draft_term','nonce');
  $tax=sanitize_key($_POST['taxonomy']??'');
  if(!current_user_can('manage_options')||!isset(self::taxonomies()[$tax]))wp_send_json_error('Accès refusé.',403);
  $obj=get_taxonomy($tax);
  if(!$obj||!current_user_can($obj->cap->manage_terms))wp_send_json_error('Accès refusé.',403);
  $name=trim(sanitize_text_field(wp_unslash($_POST['name']??'')));
  if(!$name||mb_strlen($name)>150)wp_send_json_error('Indique un nom de 1 à 150 caractères.',400);
  $term=term_exists($name,$tax);if(!$term)$term=wp_insert_term($name,$tax);
  if(is_wp_error($term))wp_send_json_error($term->get_error_message(),400);
  $id=(int)(is_array($term)?$term['term_id']:$term);$t=get_term($id,$tax);
  if(!$t||is_wp_error($t))wp_send_json_error('Création impossible.',400);
  wp_send_json_success(['id'=>$id,'name'=>$t->name]);
 }
 static function import_action($actions,$post){
  if($post->post_type==='cel_histoire'&&$post->post_status!=='trash'&&current_user_can('manage_options')&&current_user_can('edit_post',$post->ID)){
   $url=wp_nonce_url(admin_url('admin-post.php?action=cel_draft_import_story&post='.$post->ID),'cel_draft_import_story_'.$post->ID);
   $actions['cel_import_draft']='<a href="'.esc_url($url).'">Copier vers Mes histoires</a>';
  }return $actions;
 }
 static function import_story(){
  $id=absint($_GET['post']??0);$p=get_post($id);
  if(!$p||$p->post_type!=='cel_histoire'||$p->post_status==='trash'||!current_user_can('manage_options')||!current_user_can('edit_post',$id))wp_die('Accès refusé.');
  check_admin_referer('cel_draft_import_story_'.$id);
  $existing=get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>1,'fields'=>'ids','meta_key'=>'_cel_imported_story','meta_value'=>$id]);
  if($existing){wp_safe_redirect(self::url(['id'=>$existing[0]]));exit;}
  $text=(string)get_post_meta($id,'_cel_f_texte',true);if(trim($text)==='')$text=$p->post_content;
  $text=self::clean(wpautop($text));
  $new=wp_insert_post(wp_slash(['post_type'=>self::TYPE,'post_status'=>'private','post_title'=>$p->post_title,'post_content'=>$text]),true);
  if(is_wp_error($new)||!$new)wp_die('Impossible de créer l’histoire.');
  $summary=(string)get_post_meta($id,'_cel_f_resume',true);
  $d=['summary'=>$summary!==''?$summary:$p->post_excerpt,'audio'=>$text,'progress_status'=>'review','terms'=>[],'audio_files'=>[],'illustrations'=>[],'source_story_id'=>$id,'source_story_status'=>$p->post_status,'source_audio_urls'=>[]];
  foreach(self::taxonomies() as $tax=>$label){$ids=wp_get_object_terms($id,$tax,['fields'=>'ids']);if(!is_wp_error($ids))$d['terms'][$tax]=array_map('intval',$ids);}
  foreach(['audio'=>'Narration audio','resume_audio'=>'Résumé audio'] as $key=>$label){
   $url=(string)get_post_meta($id,'_cel_f_'.$key,true);if(!$url&&$key==='audio')$url=(string)get_post_meta($id,'_cel_story_mp3',true);
   if(!$url)continue;$d['source_audio_urls'][$key]=$url;$mid=attachment_url_to_postid($url);if(self::media($mid,'audio'))$d['audio_files'][]=['id'=>$mid,'note'=>$label];else $d['audio_notes']=trim(($d['audio_notes']??'')."\n".$label.' : '.$url);
  }
  $image=(int)get_post_meta($id,'_cel_section_image_principal',true);if(!$image)$image=get_post_thumbnail_id($id);
  if(self::media($image,'image'))$d['illustrations']['import-cover']=['title'=>'Illustration principale','description'=>'','image'=>$image,'status'=>'done'];
  $d['source_synchronisation']=(string)get_post_meta($id,'_cel_f_synchronisation',true);
  update_post_meta($new,self::META,wp_slash($d));update_post_meta($new,'_cel_imported_story',$id);
  wp_safe_redirect(self::url(['id'=>$new]));exit;
 }
 static function clean($v){$allowed=wp_kses_allowed_html('post');$allowed['span']['data-scene-id']=true;$allowed['span']['id']=true;return wp_kses((string)$v,$allowed);}
 static function media($id,$kind){$id=absint($id);$p=get_post($id);return $p&&$p->post_type==='attachment'&&str_starts_with((string)get_post_mime_type($id),$kind.'/')?$id:0;}
 static function illustration_statuses(){return ['idea'=>'À faire','sketch'=>'Ébauche / croquis','line'=>'Tracé noir en cours','line_done'=>'Tracé noir terminé','color'=>'Mise en couleur','finish'=>'Ombres et finitions','review'=>'À valider','done'=>'Terminée','paused'=>'En pause'];}
 static function shared_illustrations($d){
  $items=(array)($d['illustrations']??[]);$known=[];
  foreach($items as $key=>$item)if(!empty($item['image']))$known[(int)$item['image']]=$key;
  foreach((array)($d['pages']??[]) as $i=>$page){
   $image=self::media($page['image']??0,'image');if(!$image||isset($known[$image]))continue;
   $key='book-image-'.$image;$items[$key]=['title'=>get_the_title($image)?:'Illustration du livre '.($i+1),'description'=>$page['note']??'','image'=>$image,'status'=>'idea'];$known[$image]=$key;
  }
  $d['illustrations']=$items;return $d;
 }
 static function audio_cover_versions($d){
  if(!empty($d['audio_cover_versions']))return (array)$d['audio_cover_versions'];
  $key=$d['covers']['audio_cover']??'';$item=$d['illustrations'][$key]??[];
  return ['version-1'=>['reference'=>absint($item['reference']??0),'image'=>absint($item['image']??0),'coloring_image'=>absint($d['activities'][$key]['image']??0),'status'=>$item['status']??'idea']];
 }
 static function audio_cover_approved($d){
  $versions=self::audio_cover_versions($d);
  if(array_key_exists('audio_cover_approved',$d))return isset($versions[$d['audio_cover_approved']])?(string)$d['audio_cover_approved']:'';
  $first=reset($versions);
  return !empty($first['image'])&&!empty($first['coloring_image'])&&(($first['status']??'')==='done'||self::cover_parent_state($d)==='validated')?(string)array_key_first($versions):'';
 }
 static function audio_cover_version_row($key,$item,$number,$approved,$expanded){
  $n='cover_versions['.$key.']';$status=$item['status']??'idea';
  echo '<div class="page-row draft-cover-workspace draft-cover-version" data-cover-key="'.esc_attr($key).'" data-version-expanded="'.($expanded?'true':'false').'"><div class="draft-cover-version-head"><button type="button" class="draft-cover-version-toggle" aria-expanded="'.($expanded?'true':'false').'"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span><strong>Pochette audio · Version '.esc_html($number).'</strong></button><label class="draft-cover-version-approved"><input type="checkbox" class="draft-cover-version-check" '.checked($approved,true,false).'> Version validée</label></div><div class="draft-cover-version-body"'.($expanded?'':' hidden').'><div class="draft-cover-drawing"><div hidden><select class="draft-cover-drawing-status draft-illustration-status" name="'.esc_attr($n.'[status]').'">';
  foreach(self::illustration_statuses() as $value=>$label)echo '<option value="'.esc_attr($value).'" '.selected($status,$value,false).'>'.esc_html($label).'</option>';
  echo '</select><div class="draft-cover-milestones"></div></div><div class="draft-cover-assets">';
  self::asset_picker($n.'[reference]',absint($item['reference']??0),'Référence');
  self::asset_picker($n.'[image]',absint($item['image']??0),'Illustration finale');
  self::asset_picker($n.'[coloring_image]',absint($item['coloring_image']??0),'Tracé noir pour les coloriages');
  echo '<a class="button draft-reference-download" download href="'.esc_url(!empty($item['reference'])?wp_get_attachment_url($item['reference']):'#').'"'.(empty($item['reference'])?' hidden':'').'>Télécharger la référence</a></div></div></div></div>';
 }
 static function save_audio_cover_versions($v,$d){
  $versions=self::audio_cover_versions($d);
  foreach((array)($v['cover_versions']??[]) as $key=>$row){
   $key=sanitize_key($key);if(!is_array($row)||!preg_match('/^version-[a-z0-9-]+$/D',$key))continue;

   $status=sanitize_key($row['status']??'idea');
   $versions[$key]=['reference'=>self::media($row['reference']??0,'image'),'image'=>self::media($row['image']??0,'image'),'coloring_image'=>self::media($row['coloring_image']??0,'image'),'status'=>isset(self::illustration_statuses()[$status])?$status:'idea'];
  }
  $approved=sanitize_key($v['audio_cover_approved']??'');
  if(!isset($versions[$approved])||empty($versions[$approved]['image'])||empty($versions[$approved]['coloring_image']))$approved='';
  if($approved!=='')$versions[$approved]['status']='done';
  $active=$approved?:array_key_last($versions);$row=$versions[$active];
  $d['audio_cover_versions']=$versions;$d['audio_cover_approved']=$approved;
  $key=$d['covers']['audio_cover']??'';
  if($key==='')$key='audio-cover-'.(sanitize_key($v['audio_cover_creation_token']??'')?:wp_generate_uuid4());
  $item=$d['illustrations'][$key]??['title'=>'Pochette audio','description'=>''];
  foreach(['reference','image','status'] as $field)$item[$field]=$row[$field];
  $d['illustrations'][$key]=$item;$d['covers']['audio_cover']=$key;
  $activity=self::activity_defaults($d,$key);$activity['image']=$row['coloring_image'];$activity['model']=$row['image'];$d['activities'][$key]=$activity;
  $levels=['idea'=>0,'sketch'=>1,'line'=>1,'line_done'=>2,'color'=>2,'finish'=>3,'review'=>4,'done'=>5];$level=$levels[$item['status']]??0;
  foreach(['ai','line','flat','shade','final'] as $i=>$step)$d['workflow']['ill-'.$key][$step]=$i<$level?'validated':($i===$level&&$level>0?'working':'todo');
  return $d;
 }
 static function illustration_library($d,$format=''){
  if($format==='audio'){
   $versions=self::audio_cover_versions($d);$approved=self::audio_cover_approved($d);$latest=array_key_last($versions);
   echo '<input type="hidden" name="cover_versions_present" value="1"><input type="hidden" name="audio_cover_approved" value="'.esc_attr($approved).'"><div class="draft-cover-workspaces draft-cover-version-list">';
   $i=0;foreach($versions as $key=>$item)self::audio_cover_version_row($key,$item,++$i,$approved===$key,$latest===$key);
   echo '</div><button type="button" class="button draft-cover-add-version">+ Ajouter une version de la pochette audio</button><template class="draft-cover-version-template">';self::audio_cover_version_row('version-placeholder',[],0,false,true);echo '</template>';
   return;
  }
  if($format!=='audio'){
  $count=0;$ready=0;$done=0;$levels=['idea'=>0,'sketch'=>1,'line'=>1,'line_done'=>2,'color'=>2,'finish'=>3,'review'=>4,'done'=>5];$steps=['ai','line','flat','shade','final'];foreach((array)($d['illustrations']??[]) as $key=>$r){if(str_starts_with($key,'book-')||str_starts_with($key,'audio-cover-')||in_array($key,(array)($d['covers']??[]),true))continue;$count++;$n=$levels[$r['status']??'idea']??0;$done+=$n;if($n===5&&!empty($r['image']))$ready++;}foreach((array)($d['book_workspace']['items']??[]) as $key=>$item){if(empty($item['gallery'])||in_array($item['kind']??'',['text','blank'],true))continue;$count++;$n=count(array_filter($steps,static fn($k)=>($item['steps'][$k]??'')==='validated'));$done+=$n;if($n===5&&!empty($item['image']))$ready++;}$total=$count*5;$pct=$total?(int)round(100*$done/$total):0;
  echo '<div class="draft-shared-library draft-illustration-gallery"><div class="draft-pub-card draft-linked-white"><div class="draft-pub-heading"><h3>Illustrations de l’histoire ('.$count.')</h3><strong>'.$pct.' %</strong></div><div class="draft-book-activity-summary"><div class="draft-book-activity-track"><span style="width:'.$pct.'%"></span></div><div class="draft-book-activity-counts"><span>'.$done.' / '.$total.' étapes validées</span><span class="draft-book-published">✓ '.$ready.' prêtes</span><span class="draft-book-missing">'.($count-$ready).' non prêtes</span></div></div><button type="button" class="button button-primary" id="cel-add-illustration">+ Ajouter une illustration</button><input type="hidden" name="illustration_library_present" value="1"><div id="cel-illustration-rows">';
  foreach((array)($d['illustrations']??[]) as $key=>$r){if(str_starts_with($key,'book-')||str_starts_with($key,'audio-cover-')||in_array($key,(array)($d['covers']??[]),true))continue;$r['coloring_image']=self::activity_defaults($d,$key)['image'];self::illustration_row($key,$r);}foreach((array)($d['book_workspace']['items']??[]) as $key=>$item){if(empty($item['gallery'])||in_array($item['kind']??'',['text','blank'],true))continue;$name=self::book_activity_name($d['book_workspace'],$key,$item);echo '<div class="draft-book-activity-entry"><div class="draft-ill-summary"><div class="draft-ill-thumb">'.(!empty($item['image'])?wp_get_attachment_image($item['image'],'thumbnail'):'<span class="dashicons dashicons-format-image"></span>').'</div><div class="draft-ill-copy"><strong>'.esc_html($name).'</strong><small>'.(!empty($item['image'])?'Illustration finale disponible':'Illustration finale manquante').'</small></div><a class="button" href="'.esc_url(self::url(['id'=>absint($_GET['id']??0),'tab'=>'book','section'=>'files'])).'">Ouvrir</a></div><details><summary>Étapes de création</summary>';foreach(self::cover_default_steps() as $step=>$label)echo '<div class="draft-book-step-line"><span>'.esc_html($label).'</span><small>'.esc_html(self::editorial_statuses()[$item['steps'][$step]??'todo']??'À faire').'</small></div>';echo '</details></div>';}
  echo '</div><template id="cel-illustration-template">';self::illustration_row('placeholder',[]);echo '</template></div></div>';
  }
  if(!$format)return;
  echo '<input type="hidden" name="cover_choices_present" value="1"><div class="draft-cover-choices'.($format==='audio'?' draft-cover-compact':'').'">';
  $slots=$format==='audio'?['audio_cover'=>'Pochette audio']:['book_front'=>'Première de couverture','book_back'=>'Quatrième de couverture'];
  foreach($slots as $slot=>$label){
   $selected=$d['covers'][$slot]??'';
   if($format==='audio'&&$selected==='')$selected='__new';
   echo '<label class="draft-cover-choice"><strong>'.esc_html($label).'</strong><select class="draft-cover-select" name="covers['.esc_attr($slot).']"><option value="">Choisir une illustration…</option>';
   foreach((array)($d['illustrations']??[]) as $key=>$item)echo '<option value="'.esc_attr($key).'" data-image="'.esc_url(!empty($item['image'])?wp_get_attachment_image_url($item['image'],'thumbnail'):'').'" '.selected($selected,$key,false).'>'.esc_html($item['title']?:'Illustration sans titre').'</option>';
   if($format==='audio')echo '<option value="__new" '.selected($selected,'__new',false).'>+ Créer une pochette audio</option>';
   echo '</select><div class="draft-cover-preview">'.(!empty($d['illustrations'][$selected]['image'])?wp_get_attachment_image($d['illustrations'][$selected]['image'],'medium'):'Aucune image sélectionnée').'</div></label>';
   if($format==='audio'){
    echo '</div><div class="draft-cover-workspaces">';
    $choices=(array)($d['illustrations']??[]);$choices['__new']=['title'=>'Nouvelle pochette audio','status'=>'idea'];
    foreach($choices as $key=>$item){
     $n='cover_artwork['.$key.']';$status=$item['status']??'idea';
     echo '<div class="page-row draft-cover-workspace" data-cover-key="'.esc_attr($key).'"'.($selected===$key?'':' hidden').'><h3>'.esc_html($item['title']?:'Pochette audio').'</h3><div class="draft-cover-drawing"><div><label>Étape de dessin <select class="draft-cover-drawing-status draft-illustration-status" name="'.esc_attr($n.'[status]').'" data-status="'.esc_attr($status).'">';
     foreach(self::illustration_statuses() as $value=>$label)echo '<option value="'.esc_attr($value).'" '.selected($status,$value,false).'>'.esc_html($label).'</option>';
     echo '</select></label><div class="draft-cover-milestones"></div></div><div class="draft-cover-assets">';
     self::asset_picker($n.'[reference]',absint($item['reference']??0),'Référence');
     self::asset_picker($n.'[image]',absint($item['image']??0),'Illustration finale');
     self::asset_picker($n.'[coloring_image]',absint($d['activities'][$key]['image']??0),'Tracé noir pour les coloriages');
     echo '<a class="button draft-reference-download" download href="'.esc_url(!empty($item['reference'])?wp_get_attachment_url($item['reference']):'#').'"'.(empty($item['reference'])?' hidden':'').'>Télécharger la référence</a>';
     echo '</div></div></div>';
    }
   }
  }
  echo '</div>';
 }
 static function save_illustrations($v,$d){
  $items=(array)($d['illustrations']??[]);foreach($items as $k=>$oldItem)if(!str_starts_with($k,'book-')&&!str_starts_with($k,'audio-cover-')&&!in_array($k,(array)($d['covers']??[]),true))unset($items[$k]);foreach((array)($v['illustrations']??[]) as $key=>$row){
   if(!is_array($row))continue;$key=sanitize_key($key);if(!$key)continue;
   $title=sanitize_text_field($row['title']??'');$description=sanitize_textarea_field($row['description']??'');$image=self::media($row['image']??0,'image');
   $status=sanitize_key($row['status']??'idea');if(!isset(self::illustration_statuses()[$status]))$status='idea';
   if($title!==''||$description!==''||$image||$status!=='idea')$items[$key]=['title'=>$title,'description'=>$description,'image'=>$image,'status'=>$status,'reference'=>self::media($row['reference']??($d['illustrations'][$key]['reference']??0),'image'),'gallery'=>!empty($row['gallery']),'activity'=>!empty($row['activity'])];
   if(isset($row['coloring_image'])&&isset($items[$key])){
    $coloring=self::media($row['coloring_image'],'image');
    $activity=self::activity_defaults($d,$key);
    $activity['image']=$coloring;$activity['model']=$image;
    if(empty($d['activities'][$key]['title']))$activity['title']=$title;
    if(empty($d['activities'][$key]['resume']))$activity['resume']=$description;
    $d['activities'][$key]=$activity;
    $d['workflow']['ill-'.$key]['coloring']=$coloring?'validated':'todo';
   }
  }$d['illustrations']=$items;return $d;
 }
 static function activity_destination($d,$key,$format){
  if(isset($d['activity_destinations'][$key]))return !empty($d['activity_destinations'][$key][$format]);
  if($format==='audio'&&array_key_exists('audio_activity_include',$d)&&isset($d['activities'][$key]))return in_array($key,(array)$d['audio_activity_include'],true);
  return true;
 }
 static function activity_defaults($d,$key){
  $ill=$d['illustrations'][$key]??[];$saved=$d['activities'][$key]??[];
  if(!empty($ill['image'])&&($saved['type']??'Coloriage')==='Coloriage')$saved['model']=$ill['image'];
  if(str_starts_with($key,'book-')&&$key!=='book-front'){$bk=substr($key,5);$workspace=$d['book_workspace']??[];if(isset($workspace['items'][$bk])&&(empty($saved['custom_title'])||self::book_activity_generic_title($saved['title']??'')))$saved['title']=self::book_activity_name($workspace,$bk,$workspace['items'][$bk]);}
  // Read the current book artwork directly: the cached activity may predate the final drawing.
  if(str_starts_with($key,'book-')&&($saved['type']??'Coloriage')==='Coloriage'){
   $bookItem=$d['book_workspace']['items'][substr($key,5)]??[];
   $final=self::media($bookItem['image']??0,'image');
   $line=self::media($bookItem['line']??0,'image');
   if($final)$saved['model']=$final;
   if($line&&empty($saved['image'])&&empty($saved['pdf']))$saved['image']=$line;
  }
  return array_replace(['title'=>$ill['title']??'','resume'=>$ill['description']??'','type'=>'Coloriage','image'=>0,'model'=>$ill['image']??0,'pdf'=>'','model_pdf'=>'','presentation'=>0,'status'=>'idea','terms'=>$d['terms']??[],'relations'=>[],'post_id'=>0],$saved);
 }
 static function save_activities($id,$v,$d,$auto=false){
  $errors=[];
  foreach((array)($v['activities']??[]) as $key=>$row){
   $key=sanitize_key($key);if(!is_array($row)||(!$key)||(!isset($d['illustrations'][$key])&&!isset($d['activities'][$key])&&!preg_match('/^activity-[a-z0-9-]+$/',$key)))continue;
    if(isset($d['detached_activity_keys'][$key]))continue;
   $old=self::activity_defaults($d,$key);
   if(str_starts_with($key,'activity-')&&empty($row['title'])&&empty($row['resume'])&&empty($row['image'])&&empty($row['model'])&&empty($row['pdf'])&&!isset($d['activities'][$key]))continue;
   $status=sanitize_key($row['status']??'idea');if(!isset(self::statuses()[$status]))$status='idea';
   $a=['title'=>sanitize_text_field($row['title']??''),'resume'=>sanitize_textarea_field($row['resume']??''),'type'=>sanitize_text_field($row['type']??'Coloriage')?:'Coloriage','image'=>self::media($row['image']??0,'image'),'model'=>self::media($row['model']??0,'image'),'pdf'=>esc_url_raw($row['pdf']??''),'model_pdf'=>esc_url_raw($row['model_pdf']??($old['model_pdf']??'')),'status'=>$status,'terms'=>[],'relations'=>[],'post_id'=>absint($old['post_id']??0)];
   if(str_starts_with($key,'book-')&&$key!=='book-front')$a['custom_title']=!empty($old['custom_title'])||($a['title']!==''&&$a['title']!==$old['title']);
   $a['presentation']=self::media($row['presentation']??($old['presentation']??0),'image');
   $a['custom_terms']=isset($row['classification_mode'])?$row['classification_mode']==='custom':(!empty($row['custom_terms'])||!empty($old['custom_terms']));
   $a['inherit_story_terms']=!$a['custom_terms']&&(!empty($row['inherit_story_terms'])||!empty($old['inherit_story_terms']));
   if($a['inherit_story_terms'])$row['terms']=$d['terms']??[];
   foreach(self::taxonomies() as $tax=>$label){$a['terms'][$tax]=[];foreach((array)($row['terms'][$tax]??[]) as $tid){$tid=absint($tid);if($tid&&term_exists($tid,$tax))$a['terms'][$tax][]=$tid;}}
   foreach(['cel_livre','cel_histoire','cel_personnage'] as $type){$a['relations'][$type]=[];foreach((array)($row['relations'][$type]??[]) as $rid){$rid=absint($rid);if(get_post_type($rid)===$type&&current_user_can('read_post',$rid))$a['relations'][$type][]=$rid;}}
   // Only update a content record explicitly linked to this specific activity.
   $pid=$a['post_id'];$linked=$pid&&get_post_type($pid)==='cel_coloriage'&&(int)get_post_meta($pid,'_cel_draft_source',true)===$id&&get_post_meta($pid,'_cel_draft_activity_key',true)===$key;
   if(!$linked){$pid=0;$a['post_id']=0;$found=get_posts(['post_type'=>'cel_coloriage','post_status'=>['draft','pending','private','publish','future','trash'],'numberposts'=>1,'fields'=>'ids','meta_query'=>[['key'=>'_cel_draft_source','value'=>$id],['key'=>'_cel_draft_activity_key','value'=>$key]]]);if($found){$pid=(int)$found[0];$a['post_id']=$pid;}}
   if(in_array($status,['ready','published'],true)){
    if(!$a['title']||(!$a['image']&&!$a['pdf'])){$errors[]='Complète le titre et le fichier principal de « '.($a['title']?:'Activité sans titre').' ». ';$a['status']='production';}
    elseif(!post_type_exists('cel_coloriage')||($pid&&!current_user_can('edit_post',$pid))){$errors[]='Impossible de synchroniser cette activité.';}
    elseif($pid&&get_post_status($pid)==='trash'){$errors[]='Restaure d’abord l’activité depuis la corbeille.';}
    elseif($auto&&$pid&&get_post_status($pid)==='publish'){$a['status']='published';}
    elseif($auto&&$pid&&get_post_status($pid)==='future'){} 
    else{
     $post=['post_type'=>'cel_coloriage','post_title'=>$a['title'],'post_excerpt'=>$a['resume']];
     if($pid)$post['ID']=$pid;else $post['post_status']='draft';
     $result=wp_insert_post(wp_slash($post),true);
     if(is_wp_error($result)||!$result){$errors[]='Échec de la synchronisation de « '.$a['title'].' ». ';}
     else{
      $pid=(int)$result;$a['post_id']=$pid;
      update_post_meta($pid,'_cel_draft_source',$id);update_post_meta($pid,'_cel_draft_activity_key',$key);
      foreach(['resume','type','pdf'] as $field)update_post_meta($pid,'_cel_f_'.$field,wp_slash($a[$field]));
      update_post_meta($pid,'_cel_pdf_url',$a['pdf']);
      update_post_meta($pid,'_cel_activity_solution_pdf',$a['model_pdf']);update_post_meta($pid,'_cel_activity_presentation',$a['presentation']);
      if($a['image']){update_post_meta($pid,'_cel_section_image_principal',$a['image']);set_post_thumbnail($pid,$a['image']);}
      else{delete_post_meta($pid,'_cel_section_image_principal');delete_post_thumbnail($pid);}
      if($a['model'])update_post_meta($pid,'_cel_section_image_modele_colore',$a['model']);else delete_post_meta($pid,'_cel_section_image_modele_colore');
      foreach($a['terms'] as $tax=>$ids)if(is_object_in_taxonomy('cel_coloriage',$tax))wp_set_object_terms($pid,array_map('intval',$ids),$tax);
      update_post_meta($pid,'_cel_relations',$a['relations']);
      $a['status']=get_post_status($pid)==='publish'?'published':'ready';
     }
    }
   }
   $d['activities'][$key]=$a;
   if(isset($d['illustrations'][$key]))$d['workflow']['ill-'.$key]['coloring']=$a['image']?'validated':'todo';
  }
  if($errors)set_transient('cel_draft_activity_errors_'.get_current_user_id(),$errors,60);
  return $d;
 }
 static function illustration_row($key,$r){
  $n='illustrations['.$key.']';$title=$r['title']??'';$description=$r['description']??'';$image=absint($r['image']??0);
  $level=['idea'=>0,'sketch'=>1,'line'=>1,'line_done'=>2,'color'=>2,'finish'=>3,'review'=>4,'done'=>5][$r['status']??'idea']??0;echo '<div class="page-row draft-illustration-row draft-illustration-compact draft-book-activity-entry"><div class="draft-ill-summary"><div class="draft-ill-thumb">'.($image?wp_get_attachment_image($image,'thumbnail'):'<span class="dashicons dashicons-format-image" aria-hidden="true"></span>').'</div><div class="draft-ill-copy"><strong class="draft-ill-title">'.esc_html($title?:'Nouvelle illustration').'</strong><small>'.$level.' / 5 étapes · '.($level*20).'%</small>'.(!$image?'<small class="draft-book-missing">Pièce manquante : illustration finale</small>':'').'<span class="draft-ill-description">'.esc_html($description?:'Aucune description').'</span></div><label class="draft-ill-status-label"><span class="screen-reader-text">Statut d’avancement</span><select class="draft-illustration-status" name="'.esc_attr($n.'[status]').'" data-status="'.esc_attr($r['status']??'idea').'">';
  foreach(self::illustration_statuses() as $status=>$label)echo '<option value="'.esc_attr($status).'" '.selected($r['status']??'idea',$status,false).'>'.esc_html($label).'</option>';
  echo '</select></label><button type="button" class="button draft-ill-settings" aria-label="Ouvrir l’illustration" title="Ouvrir l’illustration" aria-expanded="false">Ouvrir</button></div><div class="draft-ill-edit" hidden><div class="draft-asset-fields"><label>Titre de l’illustration<input class="draft-ill-title-input" type="text" name="'.esc_attr($n.'[title]').'" value="'.esc_attr($title).'"></label><label>Description<textarea class="draft-ill-description-input" name="'.esc_attr($n.'[description]').'">'.esc_textarea($description).'</textarea></label><div><button type="button" class="button draft-ill-close">Fermer</button> <button type="button" class="button cel-remove">Retirer de la liste</button></div></div><div class="draft-asset-media">';
  self::asset_picker($n.'[reference]',absint($r['reference']??0),'Référence IA à dessiner');
  if(!empty($r['reference']))echo '<a class="button" download href="'.esc_url(wp_get_attachment_url($r['reference'])).'">Télécharger la référence IA</a>';
  self::asset_picker($n.'[image]',$image,'Fichier de l’illustration');
  self::asset_picker($n.'[coloring_image]',absint($r['coloring_image']??0),'Tracé noir / fichier à colorier');echo '<label><input type="checkbox" name="'.esc_attr($n.'[gallery]').'" value="1" '.checked(!empty($r['gallery']),true,false).'> Utiliser pour la galerie photo</label><label><input type="checkbox" name="'.esc_attr($n.'[activity]').'" value="1" '.checked(!empty($r['activity']),true,false).'> Utiliser comme activité</label>';
  echo '</div></div><div class="draft-ill-milestones" aria-label="Étapes de l’illustration"></div><div class="draft-coloring-line"><span class="draft-coloring-indicator" data-ready="'.(!empty($r['coloring_image'])?'1':'0').'">'.(!empty($r['coloring_image'])?'✓ Tracé noir importé':'○ Tracé noir à exporter / importer').'</span><button type="button" class="button draft-coloring-import">Importer le tracé noir</button></div></div>';
 }
 static function asset_picker($name,$id,$label){
  echo '<div class="draft-media-slot"><strong>'.esc_html($label).'</strong><div class="media-preview">'.($id?wp_get_attachment_image($id,'medium'):'Aucune image sélectionnée').'</div><input type="hidden" class="media-id" name="'.esc_attr($name).'" value="'.esc_attr($id).'"><button type="button" class="button cel-media" data-kind="image">Choisir une image</button> <button type="button" class="button cel-clear-media">Retirer</button></div>';
 }
 static function activity_file_picker($n,$kind,$id,$pdf,$label){
  $pdfField=$kind==='image'?'pdf':($kind==='presentation'?'presentation_pdf':'model_pdf');
  echo '<div class="draft-media-slot draft-activity-file-slot" data-activity-file="'.esc_attr($kind).'"><strong>'.esc_html($label).'</strong><div class="media-preview">'.($id?wp_get_attachment_image($id,'medium'):'').($pdf?'<span class="draft-activity-pdf-name"><span class="dashicons dashicons-pdf" aria-hidden="true"></span> '.esc_html(wp_basename(rawurldecode((string)wp_parse_url($pdf,PHP_URL_PATH)))).'</span>':'').(!$id&&!$pdf?'Aucun fichier sélectionné':'').'</div><input type="hidden" class="media-id" name="'.esc_attr($n.'['.$kind.']').'" value="'.esc_attr($id).'"><input type="hidden" class="draft-activity-pdf-value" name="'.esc_attr($n.'['.$pdfField.']').'" value="'.esc_attr($pdf).'"><button type="button" class="button draft-activity-file-pick">Choisir un fichier</button> <button type="button" class="button draft-activity-file-clear">Retirer</button></div>';
 }

 static function activity_classification($d,$key,$linked){
  $a=self::activity_defaults($d,$key);$n='activities['.$key.']';$custom=!empty($a['custom_terms']);
  $chosenTerms=$linked&&!$custom?($d['terms']??[]):($a['terms']??[]);
  echo '<details class="draft-activity-details draft-activity-classification"'.($linked?'':' open').'><summary>Catégories et classement</summary>';
  if($linked)echo '<label class="draft-activity-classification-mode"><strong>Classement</strong><select name="'.esc_attr($n.'[classification_mode]').'"><option value="inherit" '.selected(!$custom,true,false).'>Comme l’histoire</option><option value="custom" '.selected($custom,true,false).'>Personnalisé</option></select></label>';
  echo '<div class="draft-activity-tax">';
  foreach(self::taxonomies() as $tax=>$label){
   $terms=get_terms(['taxonomy'=>$tax,'hide_empty'=>false]);if(is_wp_error($terms))continue;$chosen=array_map('absint',(array)($chosenTerms[$tax]??[]));
   $values=[];foreach($terms as $term)$values[]=['id'=>(int)$term->term_id,'name'=>$term->name];$field=$n.'[terms]['.$tax.'][]';
   echo '<fieldset class="draft-tax-picker" data-tax="'.esc_attr($tax).'" data-label="'.esc_attr($label).'" data-nonce="'.esc_attr(wp_create_nonce('cel_draft_term')).'" data-options="'.esc_attr(wp_json_encode($values)).'"><legend>'.esc_html($label).'</legend><input type="hidden" class="draft-tax-field" name="'.esc_attr($field).'" value="0"><div class="draft-tax-selected">';
   foreach($values as $term)if(in_array($term['id'],$chosen,true))echo '<span class="draft-tax-token"><input type="hidden" name="'.esc_attr($field).'" value="'.$term['id'].'"><span>'.esc_html($term['name']).'</span><button type="button" class="draft-tax-remove" aria-label="'.esc_attr('Retirer '.$term['name']).'">×</button></span>';
   echo '</div><div class="draft-tax-search-wrap"><input type="search" class="draft-tax-query" placeholder="Sélectionner ou ajouter…" autocomplete="off" aria-label="'.esc_attr($label).'"><div class="draft-tax-results" hidden></div></div><span class="draft-tax-message" role="status"></span></fieldset>';
  }echo '</div></details>';
 }
 static function activity_row($d,$key,$audio=false,$modalUrl=''){
  $standalone=$key==='activity-independent';
  $a=self::activity_defaults($d,$key);$n='activities['.$key.']';$pid=absint($a['post_id']);
  $status=$pid&&get_post_type($pid)==='cel_coloriage'&&get_post_status($pid)==='publish'?'published':$a['status'];
  $activityProgress=$audio?self::publication_activity_state($d,$key):null;
  echo '<div class="page-row draft-activity-row draft-activity-compact'.($standalone?' draft-standalone-activity':'').'"><div class="draft-ill-summary"><div class="draft-ill-thumb draft-act-thumb">'.(($a['image']?:$a['model'])?wp_get_attachment_image($a['image']?:$a['model'],'thumbnail'):'<span class="dashicons dashicons-format-image" aria-hidden="true"></span>').'</div><div class="draft-ill-copy"><strong class="draft-ill-title draft-act-title">'.esc_html($a['title']?:'Nouvelle activité').'</strong><span class="draft-act-type">'.esc_html($a['type']).'</span>'.($activityProgress?'<small class="draft-row-activity-progress">'.esc_html($activityProgress['done'].' / '.$activityProgress['total'].' étapes · '.$activityProgress['pct'].'%').'</small>':'').'<span class="draft-ill-description draft-act-description">'.esc_html($a['resume']?:'Aucune consigne').'</span>'.(isset($d['illustrations'][$key])?'<span class="draft-coloring-indicator" data-ready="'.($a['image']?'1':'0').'">'.($a['image']?'✓ Tracé noir importé':'⚠ Tracé noir à exporter / importer').'</span>':'').'</div><label class="draft-ill-status-label"><span class="'.($standalone?'draft-standalone-status-label':'screen-reader-text').'">Statut de l’activité</span><select class="draft-activity-status" data-status="'.esc_attr($status).'" name="'.esc_attr($n.'[status]').'">';
  foreach(self::statuses() as $k=>$label)echo '<option value="'.esc_attr($k).'" '.selected($status,$k,false).'>'.esc_html($label).'</option>';
  echo '</select></label>'.($modalUrl?'<a class="button draft-activity-editor-open" href="'.esc_url($modalUrl).'">Ouvrir</a>':'<button type="button" class="button draft-act-settings" aria-label="Modifier l’activité" title="Modifier l’activité" aria-expanded="false"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span></button>').'</div><div class="draft-act-edit"'.($standalone?'':' hidden').'>';

  if(!$standalone&&$pid&&get_post_type($pid)==='cel_coloriage')echo '<p><a href="'.esc_url(get_edit_post_link($pid,'raw')).'">Ouvrir la fiche dans Les contenus publiés</a> · '.esc_html(get_post_status($pid)==='publish'?'Publié sur le site':'Non publié / '.get_post_status($pid)).'</p>';
  echo '<div class="draft-activity-grid"><div class="draft-asset-fields"><label>Nom de l’activité<input class="draft-act-title-input" type="text" placeholder="Ex. La fabrique à masque" name="'.esc_attr($n.'[title]').'" value="'.esc_attr($a['title']).'"></label><label>Type d’activité<select class="draft-activity-type" name="'.esc_attr($n.'[type]').'">';
  $types=class_exists('Celestin_Fields')?Celestin_Fields::activity_types():['Coloriage'];$types=array_values(array_unique(array_merge($types,['Jeu des 7 différences','Relie les objets','Cherche et trouve','Compte et relie'])));if(!in_array($a['type'],$types,true))$types[]=$a['type'];
  foreach($types as $type)echo '<option value="'.esc_attr($type).'" '.selected($a['type'],$type,false).'>'.esc_html($type).'</option>';
  echo '</select></label>'.(($audio||$standalone)?'<details class="draft-activity-optional"><summary>Créer un nouveau type d’activité</summary>':'').'<div class="draft-custom-type" data-nonce="'.esc_attr(wp_create_nonce('cel_activity_type')).'"><input type="text" class="draft-custom-type-name" placeholder="Nouveau type d’activité…" maxlength="150"><button type="button" class="button draft-add-type">+ Ajouter le type</button><span class="draft-type-message" role="status"></span></div>'.(($audio||$standalone)?'</details>':'').'<label><span class="draft-act-rule-label">'.(in_array(mb_strtolower($a['type']),['coloriage','illustration'],true)?'Description / consigne':'Règle du jeu / consigne de l’activité').'</span><textarea rows="5" class="draft-act-description-input" name="'.esc_attr($n.'[resume]').'" placeholder="Explique ce que l’enfant doit faire…">'.esc_textarea($a['resume']).'</textarea></label>'.'</div><div class="draft-activity-images">'.($standalone?'<h3 class="draft-standalone-files-heading">Fichiers de l’activité</h3>':'');
  self::activity_file_picker($n,'image',$a['image'],$a['pdf'],mb_strtolower($a['type'])==='coloriage'?'Fichier à colorier':'Fichier de l’activité');self::activity_file_picker($n,'model',$a['model'],$a['model_pdf'],mb_strtolower($a['type'])==='coloriage'?'Exemple colorié':'Réponse / solution');echo '</div></div>';
  self::activity_classification($d,$key,$audio||!empty($d['linked_editor']));
  if(!$audio&&empty($d['linked_editor'])){
  echo '<details class="draft-activity-details"><summary>Contenus associés</summary><div class="draft-activity-tax">';
  foreach(['cel_livre'=>'Livres','cel_histoire'=>'Mini-histoires audio','cel_personnage'=>'Personnages'] as $type=>$label){
   $chosen=array_map('absint',(array)($a['relations'][$type]??[]));echo '<fieldset><legend>'.esc_html($label).'</legend><div class="draft-tax-choices">';
   foreach(get_posts(['post_type'=>$type,'post_status'=>['draft','publish','private','pending','future'],'numberposts'=>-1,'orderby'=>'title','order'=>'ASC']) as $item){if(!current_user_can('read_post',$item->ID))continue;echo '<label><input type="checkbox" name="'.esc_attr($n.'[relations]['.$type.'][]').'" value="'.esc_attr($item->ID).'" '.checked(in_array($item->ID,$chosen,true),true,false).'>'.esc_html($item->post_title).'</label>';}
   echo '</div></fieldset>';
  }echo '</div></details>';
  }elseif(empty($d['linked_editor']))echo '<p class="draft-activity-inherited"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span> Activité associée automatiquement à l’histoire</p>';
  if($audio){
   echo '<div class="draft-activity-destinations"><small>Afficher sur :</small><label><input type="checkbox" name="'.esc_attr('activity_destinations['.$key.'][audio]').'" value="1" '.checked(self::activity_destination($d,$key,'audio'),true,false).'> Mini-histoire audio</label><label><input type="checkbox" name="'.esc_attr('activity_destinations['.$key.'][book]').'" value="1" '.checked(self::activity_destination($d,$key,'book'),true,false).'> Livre</label><span>✓ Rubrique Activités</span></div>';
   $ready=in_array($status,['ready','published'],true)&&(!empty($a['image'])||!empty($a['pdf']));
   echo '<div class="draft-activity-publish-actions"><button type="submit" class="button draft-activity-publish" name="operation" value="'.esc_attr('publish_activity_'.$key).'" '.disabled(!$ready,true,false).'>'.($status==='published'?'Mettre à jour l’activité':'Publier l’activité').'</button>'.($pid&&get_post_status($pid)==='publish'?'<a href="'.esc_url(get_permalink($pid)).'" target="_blank" rel="noopener">Voir la page publique</a>':'').'</div>';
  }
  echo '<button type="button" class="button draft-act-close'.($audio?' button-primary':'').'">'.($audio?'Terminer les modifications':'Fermer').'</button></div>';
  echo '</div>';
 }

 static function is_test_book_title($title): bool {
  return (bool)preg_match('/\btraditions?\s+(?:de|du)\s+mai\b/iu',remove_accents((string)$title));
 }
 static function publish_test_book($id,$d,$title){
  $draft=self::get($id);$type=get_post_type_object('cel_livre');
  if(!$draft||!self::is_test_book_title($draft->post_title)||!self::is_test_book_title($title)||!current_user_can('edit_post',$id)||!$type||!current_user_can($type->cap->publish_posts))return self::publication_notice($d,'error','Exception réservée au livre de test Tradition de mai.');
  $b=(array)($d['book_workspace']??[]);$pid=absint($d['test_book_post_id']??0);
  if($pid&&(get_post_type($pid)!=='cel_livre'||!current_user_can('edit_post',$pid)||(int)get_post_meta($pid,'_cel_test_book_source',true)!==$id||get_post_status($pid)==='trash'))return self::publication_notice($d,'error','La fiche du livre test est indisponible.');
  if(!$pid){$existing=get_posts(['post_type'=>'cel_livre','post_status'=>['draft','publish','private','future','pending'],'numberposts'=>1,'fields'=>'ids','meta_key'=>'_cel_test_book_source','meta_value'=>$id]);$pid=absint($existing[0]??0);}
  if($pid&&!current_user_can('edit_post',$pid))return self::publication_notice($d,'error','Permission de modification manquante.');
  $post=['post_type'=>'cel_livre','post_title'=>$title,'post_excerpt'=>$d['summary']??'','post_status'=>$pid?get_post_status($pid):'draft'];
  if($pid)$post['ID']=$pid;
  $saved=wp_insert_post(wp_slash($post),true);
  if(is_wp_error($saved)||!$saved)return self::publication_notice($d,'error','Impossible de créer la fiche du livre test.');
  $pid=(int)$saved;$d['test_book_post_id']=$pid;update_post_meta($pid,'_cel_test_book_source',$id);
  $pdf=$b['pdf']??0;$audio=$b['audio']??0;$front=$b['items']['front']??[];$back=$b['items']['back']??[];
  $pdfUrl=get_post_mime_type($pdf)==='application/pdf'?(wp_get_attachment_url($pdf)?:''):'';
  $audioUrl=str_starts_with((string)get_post_mime_type($audio),'audio/')?(wp_get_attachment_url($audio)?:''):'';
  foreach(['resume'=>$d['summary']??'','resume_audio'=>$audioUrl,'pdf'=>$pdfUrl,'nombre_pages'=>absint($b['pages']?:($b['detected']??0)),'points_livre'=>implode("\n",(array)($b['points']??[])),'couverture_arriere'=>wp_get_attachment_url(absint($back['image']??0))?:''] as $k=>$value)update_post_meta($pid,'_cel_f_'.$k,wp_slash($value));
  update_post_meta($pid,'_cel_book_pdf',$pdfUrl);
  $cover=self::media($front['image']??0,'image')?:self::media($front['reference']??0,'image')?:self::media($front['line']??0,'image');if($cover){set_post_thumbnail($pid,$cover);update_post_meta($pid,'_cel_section_image_principal',$cover);}
  foreach((array)($d['terms']??[]) as $tax=>$terms)if(is_object_in_taxonomy('cel_livre',$tax))wp_set_object_terms($pid,array_map('intval',(array)$terms),$tax);
  $relations=(array)get_post_meta($pid,'_cel_relations',true);$relations['cel_personnage']=self::story_character_ids($d);update_post_meta($pid,'_cel_relations',$relations);
  $saved=wp_update_post(['ID'=>$pid,'post_status'=>'publish'],true);
  if(is_wp_error($saved)||get_post_status($pid)!=='publish')return self::publication_notice($d,'error','La mise en ligne du livre test a échoué.');
  return self::publication_notice($d,'success','Livre test publié. Les contrôles incomplets restent affichés sans bloquer cette fiche.');
 }
 static function book_workspace($d){
  $b=(array)($d['book_workspace']??[]);
  echo '<div class="draft-book-workspace"><input type="hidden" name="book_workspace_present" value="1"><input type="hidden" name="book_workspace_json" id="cel-book-data" value="'.esc_attr(wp_json_encode($b)).'"><div id="cel-book-interface"></div></div>';
  echo '<style>.cel-drafts .draft-book-panel .draft-editorial-toolbar{display:block;width:100%;margin:0 0 12px}.cel-drafts .draft-book-panel #cel-book-writing{width:100%;grid-template-columns:repeat(2,minmax(0,1fr));align-items:start}.cel-drafts .draft-book-panel #cel-book-writing>div{min-width:0}.cel-drafts .draft-book-panel #cel-book-writing textarea{min-height:145px;border:1px solid #e8dfd3;border-radius:8px;padding:10px;box-sizing:border-box}.cel-drafts .draft-book-panel #cel-adaptation-fields{display:block;min-width:0;width:100%;box-sizing:border-box;border:0;padding:16px;background:#fff;border-radius:14px}.cel-drafts .draft-book-panel .draft-editorial-toolbar>.bk-card{width:100%;box-sizing:border-box;margin:12px 0;display:flex;gap:8px;flex-wrap:wrap}.cel-drafts .draft-book-panel>.draft-heading,.cel-drafts .draft-book-panel>form>.draft-heading{display:none}.cel-drafts .draft-book-panel>form>.draft-audio-activation{background:#fff;border:1px solid #e8dfd3;border-radius:14px;margin:0 0 16px;padding:16px 20px;box-sizing:border-box;width:100%}@media(max-width:850px){.cel-drafts .draft-book-panel #cel-book-writing{grid-template-columns:1fr}}.cel-drafts .draft-book-panel .bk-step:has(select[data-bk-step]){display:flex;align-items:center;justify-content:space-between;gap:8px;padding:4px 8px!important;margin:0!important;min-height:37px;box-sizing:border-box;border-radius:7px;font-size:13px;font-weight:500}.cel-drafts .draft-book-panel .bk-step:has(select[data-bk-step])>span{flex:1;min-width:0;overflow-wrap:anywhere}.cel-drafts .draft-book-panel .bk-step select[data-bk-step]{flex:0 0 110px;width:110px;max-width:110px;min-height:28px;height:28px;line-height:26px;padding:0 7px;font-size:12px;border-radius:6px;border:1px solid #dedede;margin:0 0 0 auto}.cel-drafts .draft-book-panel .bk-step.bk-future{background:#f2f2f2;color:#777;border-color:#dedede}.cel-drafts .draft-book-panel .bk-step.bk-next{background:#fbe9e7;color:#b43c3c;border:1px solid #c44545}.cel-drafts .draft-book-panel .bk-step.bk-done{background:#fff;color:#2f6a3b;border-color:#e8dfd3}.cel-drafts .draft-book-panel .bk-step-arrow{display:inline-block;font-size:16px;font-weight:700;margin-right:8px;color:#999}.cel-drafts .draft-book-panel .bk-next .bk-step-arrow{color:#c44545}.cel-drafts .draft-book-panel .bk-done .bk-step-arrow{color:#2f6a3b}.cel-drafts .draft-book-panel .bk-card:has(select[data-bk-step]){padding:9px}.cel-drafts .draft-book-panel .bk-card:has(select[data-bk-step])>h3{font-size:14px;font-weight:600;margin:0 0 8px}.cel-drafts .draft-book-panel .bk-count{font-size:12px;color:#786354;text-align:right;margin-bottom:6px}.cel-drafts .draft-book-panel .bk-step select[data-status=todo]{background:#f2f2f2;color:#666}.cel-drafts .draft-book-panel .bk-step:has(select[data-bk-step]){height:auto;min-height:0!important;padding:4px 8px!important;margin:0!important;line-height:20px!important;gap:8px;font-size:12px!important}.cel-drafts .draft-book-panel .bk-step select[data-bk-step]{box-sizing:border-box!important;height:28px!important;min-height:28px!important;max-height:28px!important;line-height:26px!important;padding:0 7px!important;margin:0 0 0 auto!important;font-size:12px!important;width:110px!important;max-width:110px!important;flex:0 0 110px!important}.cel-drafts .draft-book-panel .bk-step>span{line-height:20px!important;padding:0!important;margin:0!important}.cel-drafts .draft-book-panel .bk-step-arrow{line-height:20px!important}.cel-drafts .draft-book-panel #cel-book-writing-steps .bk-card{margin-top:0}.cel-drafts .draft-book-panel #cel-book-writing-steps .bk-track{margin:4px 0 8px}.cel-drafts .bk-scene-toolbar{display:flex;align-items:center;gap:4px;flex-wrap:wrap;padding:4px 8px;box-sizing:border-box}.cel-drafts .bk-scene-toolbar .button{font-size:12px!important;min-height:28px!important;line-height:26px!important;padding:0 8px!important;margin:0!important}.cel-drafts .draft-book-panel .bk-files{grid-template-columns:repeat(3,minmax(0,1fr));align-items:start;gap:8px}.cel-drafts .draft-book-panel .bk-file{padding:9px;text-align:center}.cel-drafts .draft-book-panel .bk-file>strong{display:block;font-size:12px;margin-bottom:7px}.cel-drafts .draft-book-panel .bk-thumb{position:relative;display:flex;flex-direction:column;justify-content:center;align-items:center;gap:5px;width:100%;height:100px;background:#fffdfa;border:1px solid #e8dfd3;border-radius:6px;overflow:hidden;color:#a38b73;margin:0 auto 8px;max-width:145px}.cel-drafts .draft-book-panel .bk-thumb img{width:100%;height:100%;object-fit:contain;display:block}.cel-drafts .draft-book-panel .bk-thumb>.dashicons{font-size:25px;width:25px;height:25px}.cel-drafts .draft-book-panel .bk-zoom.button{position:absolute;bottom:4px;right:4px;display:grid;place-items:center;min-height:27px;width:27px;height:27px;padding:0;background:#fff;color:#75421f;border-color:#e8dfd3;border-radius:6px}.cel-drafts .draft-book-panel .bk-file-actions{display:flex;justify-content:center;gap:4px;flex-wrap:wrap}.cel-drafts .draft-book-panel .bk-file-actions .button{font-size:12px;min-height:28px;line-height:26px;padding:0 7px}.cel-drafts .bk-image-dialog{max-width:min(1000px,94vw);max-height:92vh;padding:14px;border:1px solid #e8dfd3;border-radius:12px;background:#fffdfa;color:#75421f;box-sizing:border-box}.cel-drafts .bk-image-dialog::backdrop{background:#302820aa}.cel-drafts .bk-image-dialog img{display:block;max-width:100%;max-height:78vh;object-fit:contain;margin:10px auto 0}.cel-drafts .bk-image-dialog header{display:flex;justify-content:space-between;align-items:center;gap:10px}.cel-drafts .bk-points-preview-label{font-size:12px;color:#786354;border-top:1px solid #e8dfd3;padding-top:12px;margin:16px 0 0}.cel-drafts .bk-points-preview{padding:24px 12px 12px;display:flex;justify-content:center}.cel-drafts .bk-points-paper{position:relative;width:min(100%,440px);box-sizing:border-box;background:linear-gradient(125deg,#fff5db,#fff0c4);border:1px solid #edcd8c;border-radius:20px;padding:26px 24px;box-shadow:0 10px 24px #75421f15;transform:rotate(-1.5deg);color:#75421f}.cel-drafts .bk-points-pin{position:absolute;top:-21px;left:50%;transform:translateX(-50%);font-size:29px;line-height:1}.cel-drafts .bk-points-heading{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px}.cel-drafts .bk-points-heading strong{font-size:21px;font-weight:800}.cel-drafts .bk-points-heading>span{font-size:34px;color:#e98b32;line-height:1}.cel-drafts .bk-points-list>div{display:flex;gap:10px;align-items:flex-start;margin-top:12px;font-size:15px;line-height:1.55}.cel-drafts .bk-points-list>div>span:first-child{color:#d98232;font-size:23px;font-weight:700;line-height:1.1}.cel-drafts .bk-points-list>div>span:last-child{min-width:0;overflow-wrap:anywhere}.cel-drafts .draft-identity-classification-box{container-type:inline-size;container-name:cel-classification;min-width:0}.cel-drafts .draft-identity-classification-box .draft-writing-tags{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:0 12px}.cel-drafts .draft-identity-classification-box .draft-tag-group[data-tax=cel_book_collection],.cel-drafts .draft-identity-classification-box .draft-tag-group[data-tax=cel_collection]{grid-column:auto}.cel-drafts .draft-identity-classification-box .draft-tag-group[data-tax=characters]{grid-column:1/-1}.cel-drafts .draft-identity-classification-box .draft-tag-group{padding:7px 0;gap:4px}.cel-drafts .draft-identity-classification-box .draft-tag-group>strong{font-size:clamp(11px,1.8cqi,12px)}.cel-drafts .draft-identity-classification-box .draft-classification-chip{font-size:clamp(11px,1.8cqi,13px);max-width:100%;white-space:normal;overflow-wrap:anywhere}.cel-drafts .draft-book-panel #cel-book-writing>div:first-child{min-width:0}.cel-drafts .draft-book-panel #cel-book-writing textarea{width:100%;min-height:145px;font-size:13px;line-height:1.55}.cel-drafts .draft-book-panel #cel-book-writing .draft-identity-classification-box{background:#fffdfa;border:1px solid #e8dfd3;border-radius:9px;padding:11px 13px;margin-top:10px}@container cel-classification (min-width:540px){.cel-drafts .draft-identity-classification-box .draft-writing-tags{grid-template-columns:repeat(3,minmax(0,1fr))!important}}@container cel-classification (min-width:960px){.cel-drafts .draft-identity-classification-box .draft-writing-tags{grid-template-columns:repeat(6,minmax(0,1fr))!important}}@container cel-classification (max-width:290px){.cel-drafts .draft-identity-classification-box .draft-writing-tags{grid-template-columns:1fr!important}}.cel-drafts .draft-book-panel #cel-book-writing #draft-common-summary{overflow-y:hidden;max-height:none;resize:none;box-sizing:border-box;min-height:70px}.cel-drafts .bk-production-group{padding:7px;margin:6px 0}.cel-drafts .bk-production-page{padding:7px;margin:6px 0;background:#fff}.cel-drafts .bk-page-meta{padding:5px 8px}.cel-drafts .bk-page-options{display:flex;flex-wrap:wrap;gap:8px;align-items:end;margin:8px 0}.cel-drafts .bk-page-options label{flex:1;min-width:110px}.cel-drafts .bk-page-options select{display:block;width:100%}.cel-drafts .bk-rail{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:16px 10px;margin-top:18px}.cel-drafts .bk-spread{display:flex;gap:4px;justify-content:center}.cel-drafts .bk-rail-pair{background:#fff;border:1px solid #e8dfd3;border-radius:10px;padding:7px;box-shadow:0 3px 8px rgba(92,63,34,.10);min-width:0}.cel-drafts .bk-rail-pair .bk-rail-caption{padding:5px 0 2px}.cel-drafts .bk-sheet,.cel-drafts .bk-sheet-spacer{width:calc(50% - 2px);max-width:145px;aspect-ratio:1;box-sizing:border-box}.cel-drafts .bk-sheet{display:flex;flex-direction:column;justify-content:center;align-items:center;gap:5px;border:1px solid #e1d0bb;border-radius:4px;background:#fffdfa;color:#75421f;padding:5px;text-align:center;overflow:hidden;font-size:11px;cursor:pointer}.cel-drafts .bk-sheet img{max-width:100%;height:55%;object-fit:contain}.cel-drafts .bk-sheet-auto{background:#f0ede8;color:#8b7969;cursor:default;border-style:dashed}.cel-drafts .bk-rail-caption{text-align:center;margin-top:5px}.cel-drafts .bk-fabrication .bk-grid{grid-template-columns:minmax(0,3fr) minmax(0,2fr);gap:14px}.cel-drafts .bk-white-panel{background:#fff;border:1px solid #e8dfd3;border-radius:12px;padding:14px;margin:10px 0;min-width:0;box-shadow:0 2px 6px #50341e08}.cel-drafts .bk-white-panel h3{margin:0 0 8px;font-size:15px;color:#75421f}.cel-drafts .bk-list-group{border:1px solid #e8dfd3;border-radius:8px;overflow:hidden;margin:8px 0;background:#fff}.cel-drafts .bk-list-group>.bk-head{border-radius:0;background:#eee5d8}.cel-drafts .bk-list-entry{display:flex;align-items:center;text-align:left;gap:10px;width:100%;padding:8px 10px;border:0;border-top:1px solid #eee5db;background:#fff;color:#75421f;cursor:pointer}.cel-drafts .bk-list-entry.selected{background:#fff6e9;box-shadow:inset 3px 0 #a85722}.cel-drafts .bk-list-copy{flex:1;min-width:0;overflow-wrap:anywhere}.cel-drafts .bk-list-copy strong{font-weight:500;display:block}.cel-drafts .bk-list-copy small{display:block;color:#8b7969;font-size:11px;margin-top:3px}.cel-drafts .bk-list-pct{background:#eee5d8;padding:4px 7px;border-radius:5px;font-size:12px;white-space:nowrap}.cel-drafts .bk-list-thumb{width:48px;height:40px;display:grid;place-items:center;flex-shrink:0;background:#f3e7d7;border:1px solid #e1d0bb;border-radius:5px;overflow:hidden}.cel-drafts .bk-list-thumb img{width:100%;height:100%;object-fit:contain}.cel-drafts .bk-mini-paper{display:grid;place-items:center;width:22px;height:29px;border:1px solid #bba58c;background:#fff8ee;color:#a38b73;font-size:15px}.cel-drafts .bk-mini-paper.double{width:36px;background:linear-gradient(90deg,#fff8ee 49%,#bba58c 49%,#bba58c 51%,#fff8ee 51%)}.cel-drafts .bk-mini-paper.blank{background:white}.cel-drafts .bk-list-add{padding:8px}.cel-drafts .bk-fabrication .bk-body{background:#f9f5ef;border:1px solid #e8dfd3;border-radius:8px;padding:12px}.cel-drafts .bk-fabrication .bk-body input[type=text],.cel-drafts .bk-fabrication .bk-body textarea,.cel-drafts .bk-fabrication .bk-body select{background:#fff;border:1px solid #e1d6c9;border-radius:6px;max-width:100%;box-sizing:border-box}.cel-drafts .bk-fabrication .bk-body input[type=text],.cel-drafts .bk-fabrication .bk-body textarea{display:block;width:100%}.cel-drafts .bk-detail-steps{margin-bottom:0}@media(max-width:850px){.cel-drafts .bk-fabrication .bk-grid{grid-template-columns:1fr}}.cel-drafts .bk-fabrication>.bk-white-panel{margin-bottom:20px}.cel-drafts .bk-fabrication .bk-grid{gap:20px;align-items:start}.cel-drafts .bk-fabrication .bk-white-panel{background:transparent;border-width:2px;box-shadow:none;transition:box-shadow .18s ease}.cel-drafts .bk-fabrication .bk-white-panel:hover{box-shadow:0 4px 14px rgba(80,52,30,.085)}.cel-drafts .bk-settings-panel{margin:12px 0 16px;border:1px solid #e8dfd3;border-radius:8px;overflow:hidden;background:#f9f5ef}.cel-drafts .bk-settings-toggle{border-radius:0;gap:8px;flex-wrap:wrap;text-align:left}.cel-drafts .bk-settings-hint{font-size:11px;font-weight:400;color:#786354}.cel-drafts .bk-fabrication .bk-settings-panel .bk-body{border:0;border-top:1px solid #e8dfd3;border-radius:0;padding:12px}.cel-drafts .bk-fabrication .bk-detail-steps{margin-top:0}.cel-drafts .bk-fabrication .bk-grid>.bk-white-panel:last-child{position:sticky;top:calc(var(--wp-admin--admin-bar--height,32px) + 12px);align-self:start;max-height:calc(100dvh - var(--wp-admin--admin-bar--height,32px) - 100px);overflow-y:auto;overscroll-behavior-y:auto;scrollbar-width:thin;scrollbar-color:#d6c7b5 transparent}.cel-drafts .bk-fabrication,.cel-drafts .bk-fabrication .bk-grid{overflow:visible}@media(max-width:850px){.cel-drafts .bk-fabrication .bk-grid>.bk-white-panel:last-child{position:static;max-height:none;overflow:visible}}.cel-drafts .bk-grid{display:grid;grid-template-columns:minmax(0,3fr) minmax(0,2fr);gap:16px;align-items:start}.cel-drafts .bk-card{background:#f9f5ef;border:1px solid #e8dfd3;border-radius:10px;padding:14px;margin:12px 0;box-shadow:0 2px 6px #50341e0b}.cel-drafts .bk-card h3{margin:0 0 12px;color:#75421f}.cel-drafts .bk-head{display:flex;align-items:center;justify-content:space-between;gap:8px;width:100%;text-align:left;background:#eee5d8;border:0;border-radius:7px;padding:12px;color:#75421f;cursor:pointer;font-weight:600}.cel-drafts .bk-body{padding:10px 0}.cel-drafts .bk-step{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:7px;margin:5px 0;border-radius:6px;border:1px solid #e8dfd3;background:#fff}.cel-drafts .bk-step select{max-width:125px}.cel-drafts .bk-next{background:#fbe9e7;color:#b43c3c}.cel-drafts .bk-done{color:#397347;background:#e8f2e6}.cel-drafts .bk-files{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}.cel-drafts .bk-file{border:1px dashed #d4c3b0;padding:9px;border-radius:7px;min-width:0}.cel-drafts .bk-file img{width:100%;height:auto}.cel-drafts .bk-file a{overflow-wrap:anywhere}.cel-drafts .bk-muted{font-size:12px;color:#8c7564}.cel-drafts .bk-track{height:6px;background:#e9dfd3;border-radius:9px;overflow:hidden;margin:8px 0}.cel-drafts .bk-track i{display:block;background:#a85722;height:100%}.cel-drafts .bk-card label{display:block;margin:8px 0}.cel-drafts .bk-card textarea{min-height:65px}.cel-drafts .bk-card [hidden]{display:none!important}@media(max-width:850px){.cel-drafts .bk-grid{grid-template-columns:1fr}}
.cel-drafts .bk-compose{container-type:inline-size;background:transparent;padding:12px;border-radius:12px}
.cel-drafts .bk-fabrication-count{display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:6px 16px;margin:8px 0;color:#624a34}.cel-drafts .bk-fabrication-count strong{font-size:20px;line-height:1.3}.cel-drafts .bk-fabrication-count span{font-size:12px;color:#80664c}.cel-drafts .bk-final-sticky,.cel-drafts .draft-book-panel .draft-publish-side{position:sticky;top:calc(var(--wp-admin--admin-bar--height,32px) + 12px);align-self:start;max-height:calc(100dvh - 60px);overflow:auto}.cel-drafts .bk-publish-checks{display:grid;gap:6px;margin:10px 0;font-size:12px}.cel-drafts .bk-publish-checks ul{color:#b42328;list-style:disc;padding-left:18px;margin:0}@media(max-width:850px){.cel-drafts .bk-final-sticky,.cel-drafts .draft-book-panel .draft-publish-side{position:static;max-height:none;overflow:visible}}.cel-drafts .bk-print-multiple{font-weight:600}.cel-drafts .bk-print-multiple.is-ok{color:#527044}.cel-drafts .bk-print-multiple.is-warn{color:#b42328}.cel-drafts .bk-print-page-count{display:flex;align-items:center;gap:8px}.cel-drafts .bk-print-page-count .bk-print-multiple{font-size:1em;line-height:1}.cel-drafts .bk-recap{display:grid;gap:12px}.cel-drafts .bk-recap-checks{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:5px 15px;padding:10px;background:#faf7f1;border-radius:8px}.cel-drafts .bk-recap-check{display:flex;gap:7px;align-items:center;font-size:13px}.cel-drafts .bk-recap-readonly>header{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:8px 10px;background:#faf7f1;border-radius:8px 8px 0 0;color:#75421f;font-size:13px}.cel-drafts .bk-recap-readonly .bk-recap-body{padding:7px 10px 9px}.cel-drafts .bk-recap-check-group{margin:0 0 7px}.cel-drafts .bk-recap-check-group+ .bk-recap-check-group{border-top:1px solid #e8dfd3;padding-top:7px}.cel-drafts .bk-recap-check-group>strong{display:block;font-size:12px;margin-bottom:4px;color:#594737}.cel-drafts .bk-recap-checkline{display:flex;align-items:baseline;gap:5px;font-size:12px;line-height:1.45;padding:1px 0}.cel-drafts .bk-recap-checkline>span:first-child{width:12px;flex-shrink:0;font-weight:600}.cel-drafts .bk-recap-checkline>span:nth-child(2){flex:1;min-width:0}.cel-drafts .bk-recap-checkline.is-ok{color:#527044}.cel-drafts .bk-recap-checkline.is-warn{color:#b42328}.cel-drafts .bk-recap-checkline.is-review{color:#8060a3}.cel-drafts .bk-recap-checkline small{font-size:10px;white-space:nowrap}.cel-drafts .bk-recap-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,360px),1fr));gap:10px;align-items:start}.cel-drafts .bk-recap-item{min-width:0}.cel-drafts .bk-recap-item summary{min-width:0}.cel-drafts .bk-recap-item summary>span{min-width:0;overflow-wrap:break-word}.cel-drafts .bk-recap-item summary>strong{white-space:nowrap;flex-shrink:0}.cel-drafts .bk-recap-body .bk-step{display:flex;align-items:center;gap:6px;padding:4px 6px;font-size:12px}.cel-drafts .bk-recap-body .bk-step>span{min-width:0;flex:1;overflow-wrap:break-word}.cel-drafts .bk-recap-body .bk-step select{flex:0 0 110px;max-width:110px}.cel-drafts .bk-recap-body>.button{margin-top:5px;font-size:12px;min-height:28px}@media(min-width:1550px){.cel-drafts .bk-recap-list{grid-template-columns:repeat(3,minmax(0,1fr))}}.cel-drafts .bk-recap-item{border:1px solid #e8dfd3;border-radius:8px;background:#fff}.cel-drafts .bk-recap-item summary{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:8px 12px;cursor:pointer;background:#faf7f1;border-radius:8px}.cel-drafts .bk-recap-item summary>span{display:flex;flex-direction:column;gap:2px}.cel-drafts .bk-recap-item summary small{color:#80664c}.cel-drafts .bk-recap-body{padding:5px 12px 10px}.cel-drafts .bk-recap-body .bk-step{margin:2px 0}.cel-drafts .bk-recap>.button{justify-self:end}.cel-drafts .bk-summary-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px;margin:10px 0}.cel-drafts .bk-summary-metric{display:flex;flex-direction:column;gap:4px;padding:9px 11px;background:transparent;border:2px solid #e8dfd3;border-radius:8px;color:#80664c;transition:box-shadow .18s ease}.cel-drafts .bk-summary-metric:hover{box-shadow:0 2px 8px rgba(80,52,30,.08)}.cel-drafts .bk-summary-metric small{font-size:11px;font-weight:600}.cel-drafts .bk-summary-metric strong{font-size:18px;line-height:1.2;color:#594737}.cel-drafts .bk-summary-metric span{font-size:11px;line-height:1.35}.cel-drafts .bk-summary-detail{font-size:12px;color:#80664c;margin-top:8px}.cel-drafts .bk-summary-detail summary{cursor:pointer}.cel-drafts .bk-summary-detail p{margin:6px 0}
.cel-drafts .bk-compose-grid{display:grid;grid-template-columns:minmax(210px,.8fr) minmax(320px,1.35fr) minmax(290px,1.2fr);gap:14px;align-items:start}
.cel-drafts .bk-compose-sidebar,.cel-drafts .bk-compose-right{position:sticky;top:44px;max-height:calc(100dvh - 65px);overflow:auto;overscroll-behavior:contain}
.cel-drafts .bk-compose-list{max-height:calc(100dvh - 180px);overflow:auto;overscroll-behavior:contain;scrollbar-width:thin;padding:8px 3px 4px 0}
.cel-drafts .bk-compose-entry{display:block;width:100%;text-align:left;background:#fff;border:1px solid #e4d9cb;border-radius:8px;padding:12px;margin:8px 0;color:#594737;cursor:pointer}
.cel-drafts .bk-compose-entry.selected,.cel-drafts .bk-compose-tile.selected{background:#f8f2e7;border-color:#b39a75;box-shadow:0 0 0 1px #b39a75}
.cel-drafts .bk-compose-entry small,.cel-drafts .bk-compose-copy small,.cel-drafts .bk-compose-tile small{display:block;color:#897864;margin-top:5px;font-size:12px}
.cel-drafts .bk-compose-entry small span{float:right}
.cel-drafts .bk-compose .bk-track i{background:#91a584}
.cel-drafts .bk-compose-mobile{display:none}
.cel-drafts .bk-inline,.cel-drafts .bk-compose-actions{display:flex;align-items:center;gap:8px}
.cel-drafts .bk-real-spread{position:relative}.cel-drafts .bk-real-spread:has(.bk-spread-actions){padding-top:8px}.cel-drafts .bk-real-spread .bk-spread-actions{position:absolute;top:6px;left:6px;right:6px;display:flex;justify-content:space-between;align-items:center;gap:0;margin:0;pointer-events:none}.cel-drafts .bk-real-spread .bk-spread-actions .button{pointer-events:auto;flex:0 0 25px;width:25px;min-width:0;padding:0!important;color:#80664c!important;border:0!important;background:transparent!important;box-shadow:none!important;cursor:pointer!important}.cel-drafts .bk-real-spread .bk-spread-actions .bk-spread-delete:hover{color:#b42328!important}.cel-drafts .bk-real-spread:has(.bk-spread-actions) .bk-spread-title{margin:0 30px 6px;min-height:25px;line-height:25px;text-align:center;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.cel-drafts .bk-real-spread:has(.bk-spread-actions) .bk-spread-title>div{display:inline;white-space:nowrap}.cel-drafts .bk-real-spread:has(.bk-spread-actions) .bk-spread-title>div+div{margin:0}.cel-drafts .bk-real-spread:has(.bk-spread-actions) .bk-spread-title[hidden]+.bk-compose-pair{margin-top:27px}.cel-drafts .bk-compose-right .bk-step-type-illustration>summary{background:#f8e9ed;color:#8b4f63}.cel-drafts .bk-compose-right .bk-step-type-deco>summary{background:#e8f2e7;color:#52734d}.cel-drafts .bk-compose-right .bk-step-type-text>summary{background:#e8eff8;color:#496b91}.cel-drafts .bk-compose-right .bk-compose-section>summary{display:flex;align-items:center;gap:6px;flex-wrap:nowrap}.cel-drafts .bk-compose-right .bk-compose-section>summary>span{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.cel-drafts .bk-compose-right .bk-compose-section>summary>strong{flex:none;white-space:nowrap}.cel-drafts .bk-compose-right .bk-compose-section>summary .dashicons{font-size:16px;width:16px;height:16px;vertical-align:middle;margin-right:3px}.cel-drafts .bk-spread-actions{display:flex;justify-content:space-between;gap:4px;margin-bottom:4px}.cel-drafts .bk-spread-actions .button{display:inline-flex;align-items:center;justify-content:center;min-height:25px;padding:2px 5px;color:#80664c;border-color:#e8dfd3;background:transparent}.cel-drafts .bk-spread-actions .dashicons{font-size:15px;width:15px;height:15px;pointer-events:none}.cel-drafts .bk-spread-actions .bk-spread-delete:hover{color:#b42328;border-color:#b42328}.cel-drafts .bk-compose-strip{display:flex;gap:12px;overflow-x:auto;padding:12px 3px;scrollbar-width:thin}
.cel-drafts .bk-compose-tile{flex:none;background:white;border:1px solid #e1d7c9;border-radius:9px;padding:8px;box-shadow:0 3px 7px #70533616}
.cel-drafts .bk-compose-tile[draggable=true]{cursor:grab}
.cel-drafts .bk-compose-tile.dragging{opacity:.45}
.cel-drafts .bk-compose-tile.drop-target{outline:2px solid #b39a75}
.cel-drafts .bk-compose-tile button{border:0;background:transparent;display:block;width:100%;color:#594737;cursor:inherit;text-align:center;padding:0}
.cel-drafts .bk-compose-tile strong{display:block;max-width:220px;white-space:normal;margin-top:8px;font-size:12px}
.cel-drafts .bk-compose-pair,.cel-drafts .bk-compose-preview{display:flex;gap:3px;justify-content:center;background:#eee7db;border-radius:7px;padding:5px;box-shadow:0 3px 8px #70533618}
.cel-drafts .bk-compose-preview{margin:14px 0}
.cel-drafts .bk-open-preview{align-items:flex-start;gap:4px;padding:8px}
.cel-drafts .bk-open-preview.bk-panorama-spread{gap:0}
.cel-drafts .bk-open-preview.bk-panorama-spread>.bk-open-page:first-child>.bk-compose-paper::after{content:"";position:absolute;top:0;bottom:0;right:0;width:1px;background:#fff;z-index:2147483647;pointer-events:none}
.cel-drafts .bk-open-preview.bk-panorama-spread>.bk-open-page{border-left:0;border-right:0;border-radius:0}
.cel-drafts .bk-open-preview.bk-panorama-spread>.bk-open-page:first-child>.bk-compose-paper,.cel-drafts .bk-view-spread.bk-panorama-spread>.bk-compose-paper:first-child{border-right:0}
.cel-drafts .bk-open-preview.bk-panorama-spread>.bk-open-page:last-child>.bk-compose-paper,.cel-drafts .bk-view-spread.bk-panorama-spread>.bk-compose-paper:last-child{border-left:0}
.cel-drafts .bk-open-preview.bk-panorama-spread .bk-page-tools{min-height:36px;margin-bottom:6px}
.cel-drafts .bk-view-spread.bk-panorama-spread,.cel-drafts .bk-compose-pair.bk-panorama-spread{gap:0}
.cel-drafts .bk-content-tabs{display:flex;gap:8px;margin:12px 0 16px;border-bottom:1px solid #e4d9cb;padding-bottom:8px}.cel-drafts .bk-content-tabs .button{flex:1;background:#fffdfa;border-color:#e4d9cb;color:#80664c}.cel-drafts .bk-content-tabs .button[aria-selected=true]{background:#80664c;color:#fff;border-color:#80664c}.cel-drafts #bk-panel-scenes[hidden],.cel-drafts #bk-panel-extra[hidden]{display:none!important}.cel-drafts .bk-spread-heading{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:8px}.cel-drafts .bk-spread-heading h3{margin:0;white-space:nowrap}.cel-drafts .bk-spread-scene-names{flex:1;min-width:0;color:#80664c;font-size:13px;font-weight:600;line-height:1.45;overflow-wrap:anywhere}.cel-drafts .bk-spread-title>div+div{margin-top:3px}.cel-drafts .bk-spread-heading input{flex:1;min-width:140px;border:1px solid #e4d9cb;border-radius:6px;padding:5px 8px;color:#80664c;background:#fffdfa}.cel-drafts .bk-story-start-control{display:flex;align-items:center;gap:6px;font-size:12px;color:#80664c;margin:0 0 8px}.cel-drafts .bk-spread-title{font-size:11px;font-weight:600;text-align:center;color:#80664c;margin:2px 0 5px;overflow-wrap:anywhere}.cel-drafts .bk-spread-title[hidden]{display:none!important}.cel-drafts .bk-rail-category.bk-story-divider{border-top:1px solid #b39a75;padding-top:9px;margin-top:12px;color:#80664c;font-weight:700}.cel-drafts .bk-content-actions{display:flex;flex-wrap:wrap;gap:4px;justify-content:flex-end}.cel-drafts .bk-content-actions .button{white-space:normal}.cel-drafts .bk-add-full{display:flex;flex-wrap:wrap;gap:4px}.cel-drafts .bk-add-compact{display:none;position:relative;margin:0}.cel-drafts .bk-add-compact>summary{list-style:none;display:inline-flex;align-items:center;gap:4px;cursor:pointer}.cel-drafts .bk-add-compact>summary::-webkit-details-marker{display:none}.cel-drafts .bk-add-menu{position:absolute;top:calc(100% + 4px);right:0;z-index:100;min-width:175px;padding:5px;display:grid;gap:4px;border:1px solid #e4d9cb;border-radius:7px;background:#fffdfa;box-shadow:0 4px 12px #70533630}.cel-drafts .bk-add-compact:not([open]) .bk-add-menu{display:none}@media(max-width:1600px){.cel-drafts .bk-add-full{display:none}.cel-drafts .bk-add-compact{display:block}.cel-drafts .bk-page-tools .button,.cel-drafts .bk-page-list-head .button{font-size:10px!important;min-height:23px!important;padding:3px 6px!important}.cel-drafts .bk-page-tools{gap:4px}.cel-drafts .bk-page-tools .dashicons{font-size:11px;width:11px;height:11px}.cel-drafts .bk-spread-heading h3,.cel-drafts .bk-compose-right h3{font-size:14px}.cel-drafts .bk-spread-scene-names,.cel-drafts .bk-spread-heading input{font-size:11px}}@container(max-width:650px){.cel-drafts .bk-add-full{display:none}.cel-drafts .bk-add-compact{display:block}}.cel-drafts #bk-panel-extra label[hidden]{display:none!important}.cel-drafts .bk-extra-choices{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:6px 0 12px}.cel-drafts .bk-extra-choices .button{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:7px;min-height:110px;white-space:normal;background:#fffdfa;color:#80664c;border-color:#e4d9cb}.cel-drafts .bk-extra-choices .button[aria-pressed=true]{background:#f5ecde;border-color:#b39a75;box-shadow:inset 0 0 0 1px #b39a75}.cel-drafts .bk-extra-choices .dashicons{font-size:30px;width:30px;height:30px}.cel-drafts .bk-extra-choices small{font-weight:400}.cel-drafts #bk-extra-graphic[hidden],.cel-drafts #bk-extra-writing[hidden]{display:none!important}.cel-drafts .bk-compose-actions:has(.bk-element-trash){display:flex;flex-direction:row;align-items:center;gap:6px}.cel-drafts .bk-element-trash{display:inline-flex;align-items:center;justify-content:center;color:#96745c;padding:0 7px}.cel-drafts .bk-element-trash:hover{color:#a63636;border-color:#c99595}.cel-drafts .bk-element-trash .dashicons{font-size:17px;width:17px;height:17px}.cel-drafts .bk-page-list-head{display:flex;align-items:center;gap:6px;flex-wrap:wrap;background:#f5efe6;padding:8px}.cel-drafts .bk-page-list-head strong{flex:1}.cel-drafts .bk-page-tools{display:flex;align-items:center;justify-content:space-between;gap:4px;flex-wrap:wrap;margin:0 0 6px;color:#80664c;font-size:11px}
.cel-drafts .bk-page-tools .button{font-size:11px;min-height:26px;padding:0 6px;border-color:#ded5c7;background:#fffdfa;color:#80664c}
.cel-drafts .bk-page-tools .dashicons{font-size:14px;width:14px;height:14px;vertical-align:middle}

.cel-drafts .bk-open-page{flex:1 1 0;min-width:0;max-width:320px;border:2px solid transparent;border-radius:4px}
.cel-drafts .bk-open-page.active{border-color:transparent;background:transparent}
.cel-drafts .bk-open-page .bk-compose-paper{width:100%;max-width:none;box-sizing:border-box}
.cel-drafts .bk-facing-select{display:block;width:100%;padding:0;border:0;background:transparent;cursor:pointer;text-align:inherit}
.cel-drafts .bk-facing-select:hover{outline:2px solid #c9b797}
.cel-drafts .bk-open-caption{text-align:center;padding:5px 2px;color:#80664c;overflow-wrap:anywhere}
.cel-drafts .bk-open-caption strong,.cel-drafts .bk-open-caption small{display:block;font-size:11px}
.cel-drafts .bk-open-caption small{font-weight:400;color:#8b7969}
.cel-drafts .bk-real-spread .bk-compose-pair{align-items:flex-start;background:#eee7db}
.cel-drafts .bk-real-spread .bk-rail-page{width:105px;flex:none;border:1px solid transparent;border-radius:3px;box-sizing:content-box}
.cel-drafts .bk-real-spread .bk-rail-page.selected{border-color:#b39a75;box-shadow:0 0 0 1px #b39a75;background:#fffaf0}
.cel-drafts .bk-real-spread .bk-rail-page[draggable=true]{cursor:grab}
.cel-drafts .bk-real-spread .bk-rail-page strong{font-size:10px;overflow-wrap:anywhere;margin:5px 2px 0}
.cel-drafts .bk-real-spread-label{text-align:center;font-size:11px;margin-top:8px;color:#80664c}
.cel-drafts .bk-real-spread.has-selection{border-color:#b39a75}
.cel-drafts .bk-real-spread .drop-target{outline:2px solid #b39a75}
.cel-drafts .bk-rail-page.dragging{opacity:.45}

.cel-drafts .bk-compose-paper{position:relative;display:flex;flex-direction:column;overflow:hidden;background:#fffdf9;border:1px solid #ded5c7;aspect-ratio:1;min-width:0;flex:1}
.cel-drafts .bk-compose-pair .bk-compose-paper{width:105px;height:105px;flex:none}
.cel-drafts .bk-compose-preview .bk-compose-paper{max-width:320px}
.cel-drafts .bk-compose-art{position:relative;flex:1;min-height:0;background:#e8e4d5;display:grid;place-items:center;overflow:hidden;color:#a38b73}
.cel-drafts .bk-compose-art img{width:100%;height:100%;object-fit:cover;position:absolute;inset:0}
.cel-drafts .bk-compose-art.pan-1 img,.cel-drafts .bk-compose-art.pan-2 img{width:200%;max-width:none;object-fit:cover}
.cel-drafts .bk-compose-art.pan-2 img{left:-100%}
.cel-drafts .bk-compose-text{padding:10%;display:flex;flex-direction:column;gap:5px;flex:1;justify-content:center;overflow:hidden}
.cel-drafts .bk-compose-text i{height:2px;background:#c5b7a5;border-radius:3px;display:block}
.cel-drafts .bk-compose-text.actual{display:block;font-size:calc(100cqw * 0.021);line-height:1.35;white-space:pre-wrap;overflow:hidden}.cel-drafts .bk-compose-paper{container-type:inline-size}.cel-drafts .bk-layout-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(108px,1fr));gap:8px;margin:6px 0 14px}.cel-drafts .bk-layout-card{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:7px;min-width:0;min-height:110px;padding:8px 5px;background:white;border:1px solid #e4d9cb;border-radius:8px;color:#594737;cursor:pointer;text-align:center;white-space:normal;line-height:1.3;font-size:11px}.cel-drafts .bk-layout-card[aria-pressed=true]{border:2px solid #b39a75;background:#f8f2e7;padding:7px 4px}.cel-drafts .bk-layout-mini{display:flex;justify-content:center;align-items:center;gap:2px;width:100%;height:52px}.cel-drafts .bk-layout-mini svg{display:block;height:52px;max-width:100%;width:auto}.cel-drafts .bk-layout-card small{display:block;color:#897864;font-size:10px}
.cel-drafts .bk-compose-paper.panorama .bk-compose-text{position:absolute;left:8%;top:8%;width:75%;background:#fffaf0dd;padding:5%;max-height:45%}
.cel-drafts .bk-compose-decos{position:absolute;bottom:6%;left:6%;display:flex;gap:4px;color:#8da17c}
.cel-drafts .bk-compose-decos img{width:24%;max-width:48px;object-fit:contain}.cel-drafts .bk-text-only .bk-compose-text.actual{display:flex;justify-content:center;align-items:center;text-align:center;padding:10%;box-sizing:border-box;min-height:0}.cel-drafts .bk-compose-deco{position:absolute;width:18%;height:18%;display:grid;place-items:center;z-index:3;color:#8da17c;pointer-events:none}.cel-drafts .bk-compose-deco img{width:100%;height:100%;object-fit:contain;pointer-events:none;user-select:none}.cel-drafts .bk-compose-deco .dashicons{font-size:clamp(12px,12cqw,40px);width:auto;height:auto}.cel-drafts .bk-compose-deco.editable{cursor:grab;pointer-events:auto;touch-action:none;outline:1px dashed transparent;border-radius:4px}.cel-drafts .bk-compose-deco.editable:hover,.cel-drafts .bk-compose-deco.editable.moving{outline-color:#a68a67;background:#e9dfd31f}.cel-drafts .bk-compose-deco.editable.moving{cursor:grabbing}.cel-drafts .bk-compose-deco.editable .bk-deco-resize{position:absolute;right:0;bottom:0;width:13px;height:13px;background:#fff;border:1px solid #a68a67;border-radius:3px;cursor:nwse-resize;opacity:0;touch-action:none;z-index:5;box-shadow:0 1px 3px #70533633}.cel-drafts .bk-compose-deco.editable:hover .bk-deco-resize,.cel-drafts .bk-compose-deco.editable.moving .bk-deco-resize{opacity:1}.cel-drafts .bk-compose-deco.editable.resizing{cursor:nwse-resize}@media(pointer:coarse){.cel-drafts .bk-compose-deco.editable .bk-deco-resize{opacity:1;width:18px;height:18px}}
.cel-drafts .bk-compose-empty{display:grid;place-items:center;color:#998a78;font-size:11px}
.cel-drafts .bk-compose-section{border:1px solid #e5dbce;border-radius:8px;overflow:hidden;margin:12px 0}
.cel-drafts .bk-compose-section summary{padding:12px;background:#f6f1e9;cursor:pointer;font-weight:600;color:#594737}
.cel-drafts .bk-compose-section summary strong{float:right}.cel-drafts .bk-compose-section summary small{display:block;font-weight:400;color:#897864;margin-top:5px}
.cel-drafts .bk-compose-fields{padding:12px}.cel-drafts .bk-compose-fields label{display:block;margin:10px 0}.cel-drafts .bk-compose-fields input[type=text],.cel-drafts .bk-compose-fields textarea,.cel-drafts .bk-compose-fields select{display:block;width:100%;max-width:100%;border:1px solid #ded5c8;border-radius:6px;background:#fff}.cel-drafts .bk-compose-fields textarea{min-height:80px}
.cel-drafts .bk-compose-element{display:flex;gap:10px;align-items:center;border:1px solid #e7ded2;border-radius:9px;padding:12px;margin:10px 0;background:#fff}
.cel-drafts .bk-compose-center>.bk-compose-section{margin:7px 0;border-radius:7px}
.cel-drafts .bk-compose-center .bk-page-list-head{padding:5px 8px;gap:5px;min-height:0}
.cel-drafts .bk-compose-center .bk-page-list-head strong{font-size:12px;line-height:1.3}
.cel-drafts .bk-compose-center .bk-page-list-head .button,.cel-drafts .bk-compose-center .bk-compose-actions .button{min-height:25px!important;height:auto;line-height:1.25!important;padding:4px 7px!important;font-size:11px!important;border-radius:5px}
.cel-drafts .bk-compose-center>.bk-compose-section>.bk-compose-fields{padding:5px 7px;gap:4px;margin:0}
.cel-drafts .bk-compose-center .bk-compose-element{padding:5px 7px;margin:3px 0;gap:8px;border-radius:6px;min-height:0}
.cel-drafts .bk-compose-center .bk-compose-element .bk-compose-thumb{width:34px;height:34px;border-radius:4px}
.cel-drafts .bk-compose-center .bk-compose-copy small{display:block;font-size:10px;line-height:1.2}
.cel-drafts .bk-compose-center .bk-compose-copy strong{font-size:12px;line-height:1.3}
.cel-drafts .bk-compose-center .bk-compose-actions{gap:4px}
.cel-drafts .bk-compose-center .bk-inline-activity{display:inline-flex;align-items:center;gap:5px;margin:0 6px 0 0;font-size:11px;line-height:1.3;color:#80664c;white-space:normal;flex:0 1 auto;cursor:pointer}
.cel-drafts .bk-compose-center .bk-inline-activity input[type=checkbox]{margin:0;width:14px;height:14px;min-width:14px;accent-color:#91a584}
@media(max-width:600px){.cel-drafts .bk-compose-center .bk-compose-element{flex-wrap:wrap}.cel-drafts .bk-compose-center .bk-inline-activity{margin-left:42px}}
.cel-drafts .bk-compose-center .bk-element-trash{color:#96745c!important}
.cel-drafts .bk-compose-center .bk-element-trash:hover{color:#a63636!important}
.cel-drafts .bk-compose-center .bk-element-trash .dashicons{font-size:14px;width:14px;height:14px}
.cel-drafts .bk-compose-center{container-type:inline-size;min-width:0}
.cel-drafts .bk-compose-center .bk-compose-element{display:grid!important;grid-template-columns:34px minmax(0,1fr) auto;gap:6px 9px;align-items:center}
.cel-drafts .bk-compose-center .bk-compose-element>.bk-compose-thumb{grid-column:1;grid-row:1}
.cel-drafts .bk-compose-center .bk-compose-element>.bk-compose-copy{grid-column:2;grid-row:1;min-width:0;word-break:normal;overflow-wrap:break-word}
.cel-drafts .bk-compose-center .bk-compose-element>.bk-compose-actions{grid-column:3;grid-row:1;display:flex;flex-direction:row;flex-wrap:wrap;justify-content:flex-end;gap:5px}
.cel-drafts .bk-compose-center .bk-element-options{grid-column:2/-1;grid-row:2;display:flex;flex-wrap:wrap;gap:5px 14px;align-items:center;min-width:0}
.cel-drafts .bk-compose-center .bk-element-options:empty{display:none}
.cel-drafts .bk-compose-center .bk-element-options .bk-inline-activity{margin:0!important;white-space:normal;flex:0 1 auto}
@container(max-width:420px){.cel-drafts .bk-compose-center .bk-compose-element{grid-template-columns:34px minmax(0,1fr)}.cel-drafts .bk-compose-center .bk-compose-element>.bk-compose-actions{grid-column:2;grid-row:3;justify-content:flex-start}.cel-drafts .bk-compose-center .bk-element-options{grid-column:2;grid-row:2}.cel-drafts .bk-compose-center .bk-compose-element>.bk-element-options:empty+.bk-compose-actions{grid-row:2}}
@media(max-width:1600px){.cel-drafts .bk-compose-center .bk-page-list-head .button,.cel-drafts .bk-compose-center .bk-compose-actions .button{font-size:10px!important;padding:3px 6px!important}.cel-drafts .bk-compose-center .bk-compose-copy strong{font-size:11px;line-height:1.35}.cel-drafts .bk-compose-center .bk-compose-copy small,.cel-drafts .bk-compose-center .bk-inline-activity{font-size:10px}.cel-drafts .bk-compose-right .bk-step{font-size:11px}.cel-drafts .bk-compose-right .bk-step select{font-size:11px}.cel-drafts .bk-compose-right summary{font-size:11px}.cel-drafts .bk-compose-center .bk-page-list-head strong{font-size:11px}}
.cel-drafts .bk-compose-center>.bk-compose-section>.bk-compose-fields>.bk-muted{margin:4px 0;font-size:11px}
.cel-drafts .bk-compose-thumb{width:55px;height:55px;flex:none;display:grid;place-items:center;background:#f3eee6;border-radius:6px;color:#91a584;overflow:hidden}.cel-drafts .bk-compose-thumb img{width:100%;height:100%;object-fit:contain}.cel-drafts .bk-compose-copy{flex:1;min-width:0;overflow-wrap:anywhere}.cel-drafts .bk-compose-copy strong{display:block}.cel-drafts .bk-compose-actions{flex-direction:column;align-items:flex-end;flex:none}.cel-drafts .bk-compose-actions .button{font-size:11px}.cel-drafts .bk-compose-actions .dashicons{font-size:16px;vertical-align:middle}
.cel-drafts .bk-compose-right .bk-step{flex-wrap:wrap}.cel-drafts .bk-compose-right .bk-step select{max-width:100%;width:100%}
.cel-drafts .bk-scene-list{display:grid;gap:6px;margin:12px 0;max-height:58vh;overflow:auto;padding:2px 6px 2px 0}.cel-drafts .bk-scene-list label{display:grid;grid-template-columns:24px 78px minmax(0,1fr);align-items:center;gap:8px;margin:0;padding:7px 9px;border:1px solid #e8dfd3;border-radius:7px;background:#fff}.cel-drafts .bk-scene-list .bk-title-grip{display:grid;place-items:center;cursor:grab;color:#9b846c;background:transparent;border:0;padding:2px;min-width:24px;min-height:28px}.cel-drafts .bk-scene-list .bk-title-grip:active{cursor:grabbing}.cel-drafts .bk-scene-list .bk-title-dragging{opacity:.45}.cel-drafts .bk-scene-list .bk-title-drop{outline:2px solid #b39a75;background:#f8f2e7}.cel-drafts .bk-scene-list label span{font-size:12px;font-weight:600;color:#80664c}.cel-drafts .bk-scene-list input{width:100%;min-width:0;margin:0;border-color:#e4d9cb;border-radius:5px;font-size:13px}.cel-drafts .bk-scene-list-footer{display:flex;justify-content:flex-end;margin-top:12px}
.cel-drafts .bk-compose-dialog .bk-dialog-footer{display:flex;align-items:center;justify-content:flex-end;gap:8px;flex-wrap:wrap;margin-top:12px}.cel-drafts .bk-compose-dialog .bk-dialog-footer>.button{display:inline-flex!important;align-items:center;justify-content:center;min-height:30px!important;height:30px!important;line-height:1.2!important;padding:0 10px!important;margin:0!important;font-size:12px!important;width:auto!important;vertical-align:middle;box-sizing:border-box}.cel-drafts .bk-compose-dialog{width:min(680px,92vw);max-height:88vh;overflow:auto;background:#fffdfa;border:1px solid #e8dfd3;border-radius:12px;color:#594737;padding:18px;box-shadow:0 15px 70px #251b1644}
.cel-drafts .bk-compose-dialog::backdrop{background:#30271f99}.cel-drafts .bk-compose-dialog header{display:flex;justify-content:space-between;align-items:center;gap:10px}.cel-drafts .bk-compose-dialog h3{margin:0}.cel-drafts .bk-compose-dialog .bk-compose-fields>.button-primary{margin-top:12px}
.cel-drafts .bk-view-dialog{width:min(1000px,94vw);background:#f6f1e9}.cel-drafts .bk-view-stage{padding:20px 0;perspective:1600px}.cel-drafts .bk-view-spread{display:flex;justify-content:center;position:relative;max-width:min(100%,72vh);margin:auto;transform-style:preserve-3d;cursor:pointer}.cel-drafts .bk-view-spread>.bk-compose-paper{flex:0 0 50%;box-shadow:0 5px 16px #40301f25}.cel-drafts .bk-view-spread>.bk-compose-paper:only-child{flex-basis:50%}.cel-drafts .bk-view-leaf{position:absolute;left:50%;top:0;width:50%;height:100%;transform-origin:left center;backface-visibility:hidden;z-index:5;pointer-events:none}.cel-drafts .bk-view-leaf.back{left:0;transform-origin:right center}.cel-drafts .bk-view-leaf>.bk-compose-paper{height:100%}
@container(max-width:970px){.cel-drafts .bk-compose-grid{grid-template-columns:minmax(0,1.15fr) minmax(0,1fr)}.cel-drafts .bk-compose-sidebar{display:none}.cel-drafts .bk-compose-mobile{display:flex;gap:7px;margin-bottom:12px}.cel-drafts .bk-compose-mobile select{min-width:0;flex:1}}
@container(max-width:560px){.cel-drafts .bk-compose-grid{grid-template-columns:1fr}.cel-drafts .bk-compose-right{position:static;max-height:none}.cel-drafts .bk-compose-element{flex-wrap:wrap}}

.cel-drafts .bk-vertical-grid{grid-template-columns:minmax(155px,.8fr) minmax(0,2fr) minmax(235px,1.25fr);gap:12px}
.cel-drafts .bk-vertical{position:sticky;top:44px;min-width:0;align-self:start;display:flex;flex-direction:column;max-height:calc(100dvh - 56px);overflow:hidden;box-sizing:border-box}
.cel-drafts .bk-vertical>h3,.cel-drafts .bk-vertical>.bk-rail-tools{flex:0 0 auto;position:relative;z-index:2;background:#fff}
.cel-drafts .bk-vertical>.bk-compose-strip{flex:1 1 auto;min-height:0!important;max-height:none!important;overflow-y:auto;overflow-x:hidden}
.cel-drafts .bk-vertical>.bk-compose-strip>.bk-compose-tile,.cel-drafts .bk-vertical>.bk-compose-strip>.bk-rail-category{flex-shrink:0}
.cel-drafts .bk-rail-tools{display:grid;gap:6px;margin:10px 0}
.cel-drafts .bk-vertical .bk-compose-strip{display:flex;flex-direction:column;overflow-x:hidden;overflow-y:auto;max-height:calc(100dvh - 220px);min-height:180px;overscroll-behavior:contain}
.cel-drafts .bk-vertical .bk-real-spread .bk-rail-page{width:auto;flex:1;min-width:0}
.cel-drafts .bk-vertical .bk-compose-pair .bk-compose-paper{width:100%;height:auto;aspect-ratio:1}
.cel-drafts .bk-vertical .bk-rail-page:only-child{max-width:50%}
.cel-drafts .bk-rail-category{font-size:11px;text-transform:uppercase;color:#8f7a62;font-weight:600}
.cel-drafts .bk-vertical .bk-compose-strip{gap:7px;padding:5px 2px}
.cel-drafts .bk-vertical .bk-compose-tile{padding:5px;margin:0}.cel-drafts .bk-vertical .bk-compose-tile[draggable=true],.cel-drafts .bk-vertical .bk-compose-tile[draggable=true] button{cursor:grab}.cel-drafts .bk-vertical .bk-compose-tile.dragging{opacity:.45}.cel-drafts .bk-vertical .bk-compose-tile.drop-target{outline:2px solid #b39a75}
.cel-drafts .bk-vertical .bk-compose-pair{max-width:164px;margin:0 auto;padding:3px;gap:2px;box-shadow:none}
.cel-drafts .bk-vertical .bk-rail-page{max-width:76px}
.cel-drafts .bk-vertical .bk-rail-page:only-child{width:76px;max-width:76px;flex:0 1 76px}
.cel-drafts .bk-vertical .bk-rail-page strong{font-size:10px;line-height:1.2;margin:3px 1px 0}
.cel-drafts .bk-vertical .bk-rail-page small{font-size:10px;line-height:1.2;margin-top:2px}
.cel-drafts .bk-vertical .bk-real-spread-label{font-size:10px;line-height:1.2;margin-top:4px}
.cel-drafts .bk-vertical .bk-rail-category{margin:5px 0 0;line-height:1.3}

.cel-drafts .bk-free-block.bk-located{outline:2px solid #a87b42!important;outline-offset:2px}.cel-drafts .bk-compose-element[data-bk-layer]{cursor:grab}.cel-drafts .bk-compose-element.bk-layer-selected{background:#f6eee2;border-color:#a87b42;box-shadow:0 0 0 1px #a87b42}.cel-drafts .bk-compose-element.bk-layer-drop-top{box-shadow:0 -3px #a87b42}.cel-drafts .bk-compose-element.bk-layer-drop-bottom{box-shadow:0 3px #a87b42}.cel-drafts .bk-compose-element.bk-layer-dragging{opacity:.5}.cel-drafts .bk-free-block.bk-located::after{content:"";position:absolute;inset:0;border:2px solid #a87b42;pointer-events:none}.cel-drafts .bk-free-block{position:absolute;display:grid;place-items:center;overflow:visible;box-sizing:border-box}
.cel-drafts .bk-free-block .bk-abstract-art{display:block;width:100%;height:100%;min-width:0;min-height:0;pointer-events:none}.cel-drafts .bk-free-block.pan .bk-abstract-art{position:absolute;width:200%;max-width:none;left:0}.cel-drafts .bk-free-block.pan-2 .bk-abstract-art{left:-100%}.cel-drafts .bk-free-block.round .bk-abstract-art{border-radius:50%}.cel-drafts .bk-free-block img{width:100%;height:100%;object-fit:contain;pointer-events:none;user-select:none;min-width:0;min-height:0}
.cel-drafts .bk-free-block.pan{overflow:hidden}.cel-drafts .bk-free-block.pan img{position:absolute;width:200%;max-width:none;object-fit:cover;left:0}.cel-drafts .bk-free-block.pan-2 img{left:-100%}
.cel-drafts .bk-free-block.round img,.cel-drafts .bk-crop-control .bk-crop-preview.bk-round img{border-radius:0;clip-path:circle(closest-side at 50% 50%)}
.cel-drafts .bk-free-block.round.bk-fit-contain img,.cel-drafts .bk-crop-control .bk-crop-preview.bk-round.bk-fit-contain img{clip-path:none;object-fit:contain!important;transform:scale(.70710678)}
.cel-drafts .bk-free-block.round.bk-fit-contain,.cel-drafts .bk-crop-control .bk-crop-preview.bk-round.bk-fit-contain{background:transparent}
.cel-drafts .bk-free-block.round.bk-fit-cover img,.cel-drafts .bk-crop-control .bk-crop-preview.bk-round.bk-fit-cover img{object-fit:cover!important}
.cel-drafts .bk-free-block.bk-fill-width:not(.pan):not(.round) img{object-fit:cover;object-position:50% var(--bk-crop-y,50%)}
.cel-drafts .bk-free-block.bk-fit-contain:not(.pan) img{object-fit:contain;object-position:center}
.cel-drafts .bk-free-block.bk-fit-cover:not(.pan) img{object-fit:cover;object-position:50% var(--bk-crop-y,50%)}
.cel-drafts .bk-crop-control .bk-crop-preview.bk-fit-contain img{object-fit:contain;object-position:center}
.cel-drafts .bk-crop-control [data-bk-crop-fields][hidden]{display:none!important}
.cel-drafts .bk-crop-control .bk-fit-options{display:flex;flex-wrap:wrap;gap:12px}
.cel-drafts .bk-crop-control .bk-fit-options label{display:flex;align-items:center;gap:5px;margin:0}
.cel-drafts .bk-compose-dialog .bk-files{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;margin:7px 0}
.cel-drafts .bk-compose-dialog .bk-file{min-width:0;padding:7px!important;margin:0!important;border:1px solid #e8dfd3;border-radius:7px;background:#fff;display:flex;flex-direction:column;gap:5px}
.cel-drafts .bk-compose-dialog .bk-file>strong{font-size:11px;line-height:1.3}
.cel-drafts .bk-compose-dialog .bk-file .bk-thumb{height:74px!important;min-height:0!important;max-height:74px!important;overflow:hidden;position:relative;display:grid;place-items:center;background:#f5efe6;border-radius:5px}
.cel-drafts .bk-compose-dialog .bk-file .bk-thumb img{width:100%;height:100%;max-height:74px!important;object-fit:contain}
.cel-drafts .bk-rail-loose-row{display:flex;align-items:center;gap:4px;min-width:0}.cel-drafts .bk-rail-loose-row .bk-rail-loose{flex:1;min-width:0;width:auto}.cel-drafts .bk-rail-trash.button{flex:none;padding:4px;color:#a33;border-color:#dbc8c0;display:inline-flex;align-items:center;justify-content:center}.cel-drafts .bk-rail-trash .dashicons{font-size:16px;width:16px;height:16px}.cel-drafts .bk-rail-unplaced{display:grid;gap:6px;padding:4px}.cel-drafts .bk-rail-loose.button{display:flex;align-items:center;gap:8px;white-space:normal;text-align:left;width:100%;height:auto;padding:7px}.cel-drafts .bk-rail-loose img{width:42px;height:42px;object-fit:contain}.cel-drafts .bk-rail-loose small,.cel-drafts .bk-rail-loose strong{display:block}.cel-drafts .bk-rail-hidden{display:grid;gap:3px;font-size:11px;color:#786b59;margin:4px 0}.cel-drafts .bk-rail-hidden .dashicons{font-size:14px;width:14px;height:14px}.cel-drafts .bk-real-spread[data-bk-rail-select]{cursor:pointer}.cel-drafts .bk-real-spread[data-bk-rail-select] .bk-rail-page button{pointer-events:auto;cursor:pointer}.cel-drafts .bk-real-spread[data-bk-rail-select] .bk-compose-paper{pointer-events:none}.cel-drafts .bk-download{display:inline-flex!important;align-items:center;gap:4px;text-decoration:none}.cel-drafts .bk-download .dashicons{font-size:16px;width:16px;height:16px}.cel-drafts .bk-crop-control>.bk-download{margin:6px 0}.cel-drafts .bk-compose-dialog .bk-file-actions{display:flex;gap:4px;flex-wrap:wrap;margin:0}
.cel-drafts .bk-compose-dialog .bk-file-actions .button{font-size:11px!important;min-height:26px!important;padding:2px 6px!important;line-height:1.3!important}
.cel-drafts .bk-compose-dialog .bk-crop-control{padding:8px;gap:5px;margin:5px 0}
.cel-drafts .bk-compose-dialog .bk-crop-control .bk-crop-preview{width:min(100%,var(--bk-preview-width,180px));max-width:180px;max-height:none;height:auto;flex:none}
.cel-drafts .bk-compose-dialog .bk-crop-control .bk-crop-preview.bk-round{width:min(100%,150px);aspect-ratio:1!important;max-height:none}
.cel-drafts .bk-compose-dialog .bk-crop-control .bk-crop-preview.bk-round.bk-fit-contain{border:1px dashed #c9b9a5;border-radius:50%}
.cel-drafts .bk-compose-dialog .bk-crop-control small{font-size:11px}
@media(max-width:480px){.cel-drafts .bk-compose-dialog .bk-files{grid-template-columns:1fr}.cel-drafts .bk-compose-dialog .bk-file{display:grid;grid-template-columns:60px 1fr;align-items:center}.cel-drafts .bk-compose-dialog .bk-file .bk-thumb{grid-column:1;grid-row:1/3;height:56px!important}.cel-drafts .bk-compose-dialog .bk-file>strong,.cel-drafts .bk-compose-dialog .bk-file-actions{grid-column:2}}
.cel-drafts .bk-crop-control{display:grid;gap:7px;padding:10px;border:1px solid #e8dfd3;border-radius:8px;background:#faf7f1;margin:8px 0}
.cel-drafts .bk-crop-control input[type=range]{width:100%;accent-color:#80664c}
.cel-drafts .bk-crop-control .bk-crop-preview{position:relative;overflow:hidden;background:#fffdfa;width:100%;max-width:300px;margin:auto}
.cel-drafts .bk-crop-control .bk-crop-preview img{position:absolute;inset:0;display:block;width:100%;height:100%;object-fit:cover;object-position:50% var(--bk-crop-y,50%)}
.cel-drafts .bk-free-paper{container-type:inline-size}
.cel-drafts .bk-free-block.text{display:flex;align-items:center;justify-content:center;min-width:0;min-height:0;z-index:2}
.cel-drafts .bk-free-block.text.bk-text-overlay{background:#fff;padding:1.5cqw;box-sizing:border-box}
.cel-drafts .bk-free-block.text.bk-text-overlay .bk-free-copy{background:#fff}
.cel-drafts .bk-open-preview .bk-free-block.text{pointer-events:none;outline:none!important;background:transparent}.cel-drafts .bk-open-preview .bk-free-block.text{overflow:visible}.cel-drafts .bk-open-preview .bk-free-block.text>.bk-free-copy{color:#2e261f;overflow:visible}.cel-drafts .bk-open-preview .bk-free-copy[data-bk-overflow]{outline:1px dashed #b78a5c}.cel-drafts .bk-open-preview .bk-free-block.text>.bk-free-copy{pointer-events:auto;cursor:grab;position:relative}.cel-drafts .bk-open-preview .bk-free-block.text.bk-located::after{display:none}.cel-drafts .bk-open-preview .bk-free-block.text.bk-located>.bk-free-copy{outline:2px solid #a87b42;outline-offset:6px}.cel-drafts .bk-open-preview .bk-free-block.text>.bk-free-settings{pointer-events:auto;top:calc(50% - var(--bk-text-half,0px) - 7px);right:0;transform:translateY(-100%)}.cel-drafts .bk-open-preview .bk-free-block.text>.bk-free-handle{pointer-events:auto;bottom:auto;top:calc(50% + var(--bk-text-half,0px) + 2px);right:0}.cel-drafts .bk-open-preview .bk-free-block.text.bk-located>.bk-free-handle,.cel-drafts .bk-open-preview .bk-free-block.text.bk-located>.bk-free-settings{opacity:1}.cel-drafts .bk-open-preview .bk-free-block.text.bk-text-overlay>.bk-free-copy{box-shadow:0 0 0 4px #fff}
.cel-drafts .bk-free-block.pan .bk-free-handle{cursor:ns-resize}
.cel-drafts .bk-free-copy{font-size:var(--bk-copy-size,1.9cqw)!important;line-height:1.32!important;white-space:pre-wrap;text-align:justify;text-align-last:left;overflow-wrap:break-word;width:100%;min-width:0;flex-shrink:0;box-sizing:border-box}
.cel-drafts .bk-free-copy :is(p,div,span,strong,b,em,i,u,s,strike,li,ul,ol,blockquote,sub,sup,h1,h2,h3,h4,h5,h6){font-size:inherit!important;line-height:inherit!important;text-align:inherit;text-align-last:auto}
.cel-drafts .bk-free-copy :is(p,div,blockquote,ul,ol){padding:0;min-height:0}
.cel-drafts .bk-free-copy p{margin-block:0 .45em!important}
.cel-drafts .bk-free-copy p:last-child{margin-bottom:0!important}
.cel-drafts .bk-rich-toolbar{display:flex;gap:6px;flex-wrap:wrap;background:#f5f0e8;padding:8px;border-radius:8px 8px 0 0}.cel-drafts .bk-rich-editor{min-height:180px;max-height:45vh;overflow:auto;background:white;border:1px solid #e8dfd3;padding:14px;white-space:pre-wrap;border-radius:0 0 8px 8px}.cel-drafts .bk-free-copy[data-bk-overflow]{outline:1px dashed #b78a5c}
.cel-drafts .bk-scene-title-edit{display:flex;align-items:center;gap:6px;margin:3px 0}.cel-drafts .bk-scene-title-edit span{white-space:nowrap}.cel-drafts .bk-scene-title-edit input{width:100%;min-width:0}.cel-drafts .bk-free-copy p,.cel-drafts .bk-free-copy div,.cel-drafts .bk-free-copy blockquote{margin:0 0 .45em}.cel-drafts .bk-free-copy p:last-child,.cel-drafts .bk-free-copy div:last-child{margin-bottom:0}.cel-drafts .bk-free-copy h1,.cel-drafts .bk-free-copy h2,.cel-drafts .bk-free-copy h3,.cel-drafts .bk-free-copy h4,.cel-drafts .bk-free-copy h5,.cel-drafts .bk-free-copy h6{font-size:1.12em;margin:0 0 .35em}
.cel-drafts .bk-free-block .bk-compose-text{width:100%;height:100%;box-sizing:border-box;padding:0}
.cel-drafts .bk-compose-strip .bk-free-block.text{z-index:3;overflow:hidden}
.cel-drafts .bk-compose-strip .bk-free-block .bk-compose-text{display:flex!important;flex-direction:column;justify-content:center;align-items:stretch;gap:4%;padding:5%;width:100%;height:100%;min-height:0;min-width:0}
.cel-drafts .bk-compose-strip .bk-free-block .bk-compose-text>i{display:block!important;flex:0 0 5%;width:100%;min-height:1px;max-height:2px;background:#a99b89!important;border-radius:2px;opacity:1;visibility:visible}
.cel-drafts .bk-compose-strip .bk-free-block .bk-compose-text>i:last-child{width:72%}
.cel-drafts .bk-compose-strip .bk-free-block.text.bk-text-overlay{padding:0}
.cel-drafts .bk-free-block.editable{cursor:grab;touch-action:none;outline:1px dashed transparent}
.cel-drafts .bk-free-block.editable:hover,.cel-drafts .bk-free-block.editable:focus-within{outline-color:transparent;z-index:5}
.cel-drafts .bk-art-visibility{position:absolute;top:3px;left:3px;z-index:9;display:grid;place-items:center;width:25px;height:25px;padding:0;border:1px solid #d8cbb9;border-radius:6px;background:#fffdfa;color:#80664c;box-shadow:0 2px 6px #70533625;cursor:pointer}.cel-drafts .bk-hidden-art{position:absolute;inset:0;display:grid;place-items:center;border:1px dashed #cbbba5;color:#80664c;font-size:12px;background:transparent;pointer-events:none}.cel-drafts .bk-free-settings{position:absolute;top:3px;right:3px;z-index:8;display:grid;place-items:center;width:25px;height:25px;padding:0;border:1px solid #d8cbb9;border-radius:6px;background:#fffdfa;color:#80664c;box-shadow:0 2px 6px #70533625;opacity:0;cursor:pointer}
.cel-drafts .bk-free-block.editable:hover .bk-free-settings,.cel-drafts .bk-free-block.editable:focus-within .bk-free-settings{opacity:1}
@media(pointer:coarse){.cel-drafts .bk-free-settings{opacity:1}}
.cel-drafts .bk-spread-progress{display:flex;align-items:center;gap:8px;margin:6px auto 2px;max-width:164px;color:#80664c;font-size:12px}.cel-drafts .bk-spread-progress .bk-track{flex:1;margin:0}.cel-drafts .bk-spread-progress strong{white-space:nowrap}
.cel-drafts .bk-free-handle{position:absolute;right:0;bottom:0;width:13px;height:13px;background:#fff;border:1px solid #a68a67;border-radius:3px;cursor:nwse-resize;opacity:0}
.cel-drafts .bk-free-block:hover .bk-free-handle{opacity:1}
.cel-drafts .bk-free-handle.bk-height-handle{left:50%;right:auto;bottom:0;transform:translateX(-50%);width:30px;height:9px;cursor:ns-resize;z-index:9;touch-action:none}
.cel-drafts .bk-free-block.editable:focus-within .bk-height-handle{opacity:1}
@media(pointer:coarse){.cel-drafts .bk-free-handle{opacity:1}}
@container(max-width:850px){.cel-drafts .bk-vertical-grid{grid-template-columns:minmax(130px,.75fr) minmax(0,2fr)}.cel-drafts .bk-vertical-grid .bk-compose-right{grid-column:2;position:static;max-height:none}.cel-drafts .bk-vertical{grid-row:1/3}}
@container(max-width:450px){.cel-drafts .bk-vertical-grid{grid-template-columns:1fr}.cel-drafts .bk-vertical-grid .bk-compose-right{grid-column:auto}.cel-drafts .bk-vertical{position:sticky;top:44px;grid-row:auto;z-index:5;max-height: min(45dvh,340px)}.cel-drafts .bk-vertical .bk-compose-strip{max-height:260px}}
</style>';
 }
 static function book_activity_placements($workspace){
  $placed=[];foreach((array)($workspace['physical_pages']??[]) as $p)foreach((array)($p['blocks']??[]) as $z)if(in_array($z['slot']??'',['art','art2'],true)&&!empty($z['id']))$placed[$z['id']]=true;return $placed;
 }
 static function book_activity_generic_title($name){$name=trim((string)$name);return $name===''||in_array($name,['Page ajoutée','Titre à définir','Élément graphique','Coloriage du livre'],true)||preg_match('/^Scène\s+\d+$/u',$name);}
 static function book_activity_active($d,$key){$w=$d['book_workspace']??[];$i=$w['items'][$key]??null;return is_array($i)&&($key==='front'||(!empty($i['activity'])&&empty($i['outside'])&&!in_array($i['kind']??'',['text','blank'],true)&&isset(self::book_activity_placements($w)[$key])))&&empty($d['detached_activity_keys']['book-'.$key]);}
 static function book_activity_name($workspace,$key,$item){
  $items=(array)($workspace['items']??[]);$owner=explode('-a',$key)[0];$names=[$item['asset_title']??'',$item['title']??'',$items[$owner]['title']??''];foreach($names as $name)if(!self::book_activity_generic_title($name))return trim($name);
  if($key==='front')return 'Première de couverture';if($key==='back')return 'Quatrième de couverture';
  $pages=array_values((array)($workspace['physical_pages']??[]));foreach($pages as $i=>$p){if(!in_array($key,array_column((array)($p['blocks']??[]),'id'),true))continue;$start=$i===0?0:($i%2?$i:$i-1);$group=array_slice($pages,$start,$i===0?1:2);foreach($group as $page)foreach((array)($page['blocks']??[]) as $z){$other=explode('-a',(string)($z['id']??''))[0];if(!preg_match('/^s[0-9]+$/D',$other))continue;$name=$items[$other]['title']??'';if(!self::book_activity_generic_title($name))return trim($name);}foreach($group as $page){$name=$page['spread_title']??'';if(!self::book_activity_generic_title($name))return trim($name);}return 'Illustration · Page '.($i+1);}
  $index=array_search((int)substr($owner,1),array_map('intval',(array)($workspace['scene_order']??[])),true);return str_starts_with($owner,'s')?'Scène '.($index===false?substr($owner,1):$index+1):'Illustration sans titre';
 }
 static function save_book_workspace($v,$d,$id){
  if(empty($v['book_workspace_present']))return $d;
  $raw=json_decode((string)($v['book_workspace_json']??''),true);if(!is_array($raw))return $d;
  $old=(array)($d['book_workspace']??[]);$b=['items'=>[],'steps'=>[],'pdfs'=>[],'audios'=>[],'points'=>[],'plans'=>[]];
  $valid=['todo','working','review','correction','validated','paused'];
  foreach((array)($raw['items']??[]) as $key=>$row){
   if(!is_array($row)||!preg_match('/^(s[0-9]+|e[0-9]+|front|back)(?:-a[0-9]+)?$/D',(string)$key))continue;
   $item=['format'=>absint($row['format']??1)===2?2:1,'kind'=>in_array($row['kind']??'',['drawing','mixed','text','motif','blank'],true)?$row['kind']:'drawing','position'=>($row['position']??'')==='after'?'after':'before','title'=>sanitize_text_field($row['title']??''),'notes'=>sanitize_textarea_field($row['notes']??''),'text'=>sanitize_textarea_field($row['text']??''),'text_html'=>wp_kses($row['text_html']??'',array_fill_keys(['p','div','span','b','strong','i','em','br'],['style'=>true])),'steps'=>[]];
   foreach(['reference','line','image'] as $f)$item[$f]=self::media($row[$f]??0,'image');
   foreach(['parameters','ai','line','flat','shade','final','coloring','write','proof','corrections','approve','motif','raccord','composition','scene_read','scene_validate'] as $step){$state=$row['steps'][$step]??'todo';$item['steps'][$step]=in_array($state,$valid,true)?$state:'todo';}
   $item['deco_positions']=[];foreach(['1','2'] as $side){$pos=$row['deco_positions'][$side]??null;if(is_array($pos)&&isset($pos['x'],$pos['y'])&&is_numeric($pos['x'])&&is_numeric($pos['y']))$item['deco_positions'][$side]=['x'=>max(0,min(100,(float)$pos['x'])),'y'=>max(0,min(100,(float)$pos['y'])),'size'=>isset($pos['size'])&&is_numeric($pos['size'])?max(3,min(100,(float)$pos['size'])):18];}$item['placements']=[];foreach((array)($row['placements']??[]) as $slot=>$p){if(!in_array((string)$slot,['art','text','art2'],true)||!is_array($p)||!preg_match('/^(front|back|[se][0-9]+):[12]$/D',(string)($p['target']??'')))continue;$item['placements'][$slot]=['target'=>sanitize_text_field($p['target']),'x'=>max(0,min(100,(float)($p['x']??0))),'y'=>max(0,min(100,(float)($p['y']??0))),'w'=>max(3,min(100,(float)($p['w']??100))),'h'=>max(3,min(100,(float)($p['h']??100))),'round'=>!empty($p['round'])];}$item['shared']=!empty($row['shared']);$item['page_notes']=sanitize_textarea_field($row['page_notes']??$row['notes']??'');$item['asset_title']=sanitize_text_field($row['asset_title']??'');$item['layout']=in_array($row['layout']??'',['single','mixed','separate','reverse','panorama','text','blank','blank_double','pattern','pattern_double'],true)?$row['layout']:'';$item['asset_type']=in_array($row['asset_type']??'',['main','deco','pattern','extra'],true)?$row['asset_type']:'main';$item['location']=in_array($row['location']??'',['left','right','full','double'],true)?$row['location']:'full';$item['outside']=!empty($row['outside']);$item['activity']=$key==='front'||!empty($row['activity']);$item['gallery']=!empty($row['gallery']);$b['items'][$key]=$item;
   if(($key==='front'||str_starts_with($key,'s')||str_starts_with($key,'e')||str_contains($key,'-a'))&&($key==='front'||($item['activity']&&empty($item['outside'])&&isset(self::book_activity_placements($raw)[$key])&&!in_array($item['kind'],['text','blank'],true)))){
    $ak='book-'.$key;unset($d['detached_activity_keys'][$ak]);
    $prev=self::activity_defaults($d,$ak);$title=self::book_activity_name($raw,$key,$item);
    $previousGeneratedTitle=$d['illustrations'][$ak]['title']??'';
    $d['illustrations'][$ak]=['title'=>$title,'description'=>$item['notes'],'reference'=>$item['reference'],'image'=>$item['image'],'status'=>'idea'];
    if($key==='front'||empty($prev['custom_title'])||self::book_activity_generic_title($prev['title']??''))$prev['title']=$title;$prev['image']=$item['line'];$prev['model']=$item['image'];$prev['type']='Coloriage';$prev['inherit_story_terms']=empty($prev['custom_terms']);if($prev['inherit_story_terms'])$prev['terms']=$d['terms']??[];
    $prev['relations']['cel_personnage']=self::story_character_ids($d);
    $prev['status']=$item['image']&&!in_array(false,array_map(static fn($step)=>($item['steps'][$step]??'todo')==='validated',['ai','line','flat','shade','final','coloring']),true)?'ready':'production';
    $d['activities'][$ak]=$prev;$d['activity_destinations'][$ak]=['book'=>true,'audio'=>false];
    foreach($item['steps'] as $step=>$state)$d['workflow']['ill-'.$ak][$step]=$state;
   }
  }
  foreach((array)($raw['steps']??[]) as $k=>$state)if(in_array($state,$valid,true))$b['steps'][sanitize_key($k)]=$state;
  foreach(['pdfs','audios'] as $f)foreach(array_unique(array_map('absint',(array)($raw[$f]??[]))) as $mid){if(get_post_type($mid)!=='attachment')continue;$mime=get_post_mime_type($mid);if(($f==='pdfs'&&$mime==='application/pdf')||($f==='audios'&&str_starts_with((string)$mime,'audio/')))$b[$f][]=$mid;}
  $b['pdf']=in_array(absint($raw['pdf']??0),$b['pdfs'],true)?absint($raw['pdf']):0;
  $b['audio']=in_array(absint($raw['audio']??0),$b['audios'],true)?absint($raw['audio']):0;
  $b['pages']=absint($raw['pages']??0);$b['detected']=absint($raw['detected']??0);$b['backtext']=sanitize_textarea_field($raw['backtext']??'');
  foreach((array)($raw['points']??[]) as $point)if(is_string($point))$b['points'][]=sanitize_text_field($point);
  $b['mode']=($raw['mode']??'')==='schedule'?'schedule':'now';$b['date']=sanitize_text_field($raw['date']??'');
  foreach((array)($raw['plans']??[]) as $key=>$plan)if(is_array($plan)&&(isset($d['activities']['book-'.$key])||(str_starts_with($key,'gallery-')&&!empty($b['items'][substr($key,8)]['gallery']))))$b['plans'][$key]=['mode'=>in_array($plan['mode']??'',['draft','with_book','now','schedule'],true)?$plan['mode']:'draft','date'=>sanitize_text_field($plan['date']??'')];
  $b['page_order']=array_values(array_unique(array_filter(array_map('sanitize_key',(array)($raw['page_order']??[])),static fn($k)=>isset($b['items'][$k])&&str_starts_with($k,'e'))));$b['composition_order']=array_values(array_unique(array_filter(array_map('sanitize_key',(array)($raw['composition_order']??[])),static fn($k)=>isset($b['items'][$k])&&preg_match('/^[se][0-9]+$/D',$k))));$b['physical_pages']=[];$seen_pages=[];foreach(array_slice((array)($raw['physical_pages']??[]),0,1000) as $p){if(!is_array($p))continue;$pid=sanitize_key($p['id']??'');if(!preg_match('/^(front|back|p[0-9]+)$/D',$pid)||isset($seen_pages[$pid]))continue;$seen_pages[$pid]=true;$blocks=[];foreach(array_slice((array)($p['blocks']??[]),0,200) as $z){if(!is_array($z)||!isset($b['items'][$z['id']??'']))continue;$uid=sanitize_key($z['uid']??'');if(!$uid)continue;$blocks[]=['uid'=>$uid,'id'=>sanitize_key($z['id']),'slot'=>in_array($z['slot']??'',['art','art2','text'],true)?$z['slot']:'art','x'=>max(0,min(100,(float)($z['x']??0))),'y'=>max(0,min(100,(float)($z['y']??0))),'w'=>max(3,min(100,(float)($z['w']??100))),'h'=>max(3,min(100,(float)($z['h']??100))),'round'=>!empty($z['round']),'pan'=>!empty($z['pan']),'crop_y'=>max(0,min(100,(float)($z['crop_y']??50))),'fit'=>in_array($z['fit']??'',['cover','contain'],true)?$z['fit']:'','rect_geometry'=>isset($z['rect_geometry'])&&is_array($z['rect_geometry'])?array_intersect_key(array_map(static fn($v)=>max(0,min(100,(float)$v)),$z['rect_geometry']),array_flip(['x','y','w','h'])):null];}$b['physical_pages'][]=['id'=>$pid,'blocks'=>$blocks,'spread_title'=>sanitize_text_field($p['spread_title']??''),'story_start'=>!empty($p['story_start'])];}$b['structure_initialized']=!empty($raw['structure_initialized']);$b['scene_order']=array_values(array_filter(array_map('absint',(array)($raw['scene_order']??$old['scene_order']??[]))));$b['scene_serial']=max(absint($old['scene_serial']??0),absint($raw['scene_serial']??0),0,...$b['scene_order']);$n=$b['pages']?:$b['detected'];$physical=count($b['physical_pages']);$page_ok=!empty($b['pdf'])&&$b['detected']>0&&$b['detected']%4===0;$b['steps']['page_check']=$page_ok?'validated':'todo';if(!$page_ok)$b['steps']['publish']='todo';$d['book_workspace']=$b;return $d;
 }

 static function save(){
  if(!current_user_can('manage_options'))wp_die('Accès refusé.');
  $auto=wp_doing_ajax();
  if($auto){
   if(!check_ajax_referer('cel_draft_save','_wpnonce',false))wp_send_json_error(['message'=>'Session expirée. Tes changements restent dans la page.'],403);
   if(($_POST['autosave_complete']??'')!=='1')wp_send_json_error(['message'=>'Données incomplètes : rien n’a été enregistré.'],400);
  }else check_admin_referer('cel_draft_save');
  $v=wp_unslash($_POST);$id=absint($v['id']??0);
  $creationToken=sanitize_key($v['draft_creation_token']??'');
  if(!$id&&$creationToken){$found=get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>1,'fields'=>'ids','meta_key'=>'_cel_draft_creation_token','meta_value'=>$creationToken]);if($found)$id=(int)$found[0];}
  $p=$id?self::get($id):null;
  if($id&&!$p)wp_die('Histoire introuvable.');
  $d=$id?(array)get_post_meta($id,self::META,true):[];
  $tab=sanitize_key($v['tab']??'original');$action=$auto?'save':sanitize_key($v['operation']??'save');
  if(!in_array($tab,['original','audio','book','illustrations','activities','info','history','progress'],true))wp_die('Onglet invalide.');
  if($auto&&$tab==='history')wp_send_json_error(['message'=>'Enregistrement non disponible ici.'],400);
  if($action==='restore'){
   $key=sanitize_key($v['version']??'');$history=$d['history']??[];
   foreach($history as $h)if($h['id']===$key){
    $d['history'][]=['id'=>wp_generate_uuid4(),'date'=>current_time('mysql'),'tab'=>$h['tab'],'content'=>$h['tab']==='original'?$p->post_content:($d[$h['tab']]??'')];
    if($h['tab']==='original'){if(class_exists('Celestin_Review_Tasks'))Celestin_Review_Tasks::queue_original_change($d,$p->post_content,$h['content']);wp_update_post(wp_slash(['ID'=>$id,'post_content'=>$h['content']]),true);}
    else $d[$h['tab']]=$h['content'];
    break;
   }
   update_post_meta($id,self::META,wp_slash($d));wp_safe_redirect(self::url(['id'=>$id,'tab'=>$tab]));exit;
  }
  $title=sanitize_text_field($v['title']??($p?$p->post_title:'Nouvelle histoire'));
  if($title==='')$title='Sans titre';
  $old=$p?$p->post_content:'';
  $body=$tab==='original'?self::clean($v['original']??''):$old;
  $post=['post_type'=>self::TYPE,'post_status'=>'private','post_title'=>$title,'post_content'=>$body];
  if($id)$post['ID']=$id;
  $id=wp_insert_post(wp_slash($post),true);if(is_wp_error($id))wp_die(esc_html($id->get_error_message()));
  if($creationToken&&!$p)update_post_meta($id,'_cel_draft_creation_token',$creationToken);
  $manualVersion=$action==='save'&&(!$auto||($v['manual_version']??'')==='1');
  $versionAllowed=!$auto||time()-(int)($d['last_auto_version'][$tab]??0)>=300;
  if($tab==='original'&&$old!==$body&&$versionAllowed){$d['history'][]=['id'=>wp_generate_uuid4(),'date'=>current_time('mysql'),'tab'=>'original','content'=>$old];$d['last_auto_version'][$tab]=time();}
  if($tab==='original'&&isset($v['draft_destinations_present'])){
   foreach(['audio','book'] as $kind)$d['adaptation_enabled'][$kind]=!empty($v['draft_destinations'][$kind]);
  }
  if(in_array($tab,['audio','book'],true)&&isset($v['adaptation_toggle_present'])){
   $d['adaptation_enabled'][$tab]=!empty($v['adaptation_enabled']);
   if(!empty($v['adaptation_enabled'])&&isset(self::statuses()[sanitize_key($v['adaptation_status']??'')]))$d['adaptation_status'][$tab]=sanitize_key($v['adaptation_status']);
  }
  if(in_array($tab,['audio','book'],true)&&self::adaptation_enabled($d,$tab)){
   $textStatus=sanitize_key($v['adaptation_text_status']??($d['adaptation_text_status'][$tab]??'todo'));
   if(isset(self::editorial_statuses()[$textStatus]))$d['adaptation_text_status'][$tab]=$textStatus;
   $before=$d[$tab]??'';
   if($action==='copy'&&!empty($d[$tab]))wp_die('Une adaptation existe déjà. Elle ne sera pas écrasée.');
   $after=$action==='copy'?$body:self::clean($v[$tab]??'');
   if($before!==$after&&$versionAllowed){$d['history'][]=['id'=>wp_generate_uuid4(),'date'=>current_time('mysql'),'tab'=>$tab,'content'=>$before];$d['last_auto_version'][$tab]=time();}
   $d[$tab]=$after;
   $d[$tab.'_notes']=sanitize_textarea_field($v['notes']??'');
   if($tab==='audio'){
    $files=[];foreach((array)($v['audio_files']??[]) as $i=>$a){$a=(array)$a;$mid=self::media($a['id']??0,'audio');if($mid){$annotations=[];foreach((array)($a['annotations']??[]) as $annotation){if(!is_array($annotation))continue;$comment=sanitize_textarea_field($annotation['comment']??'');if($comment==='')continue;$annotations[]=['time'=>max(0,min(86400,(float)($annotation['time']??0))),'comment'=>$comment,'done'=>!empty($annotation['done'])];}usort($annotations,static fn($x,$y)=>$x['time']<=>$y['time']);$fileStatus=sanitize_key($a['status']??'todo');$role=sanitize_key($a['role']??'other');$files[]=['id'=>$mid,'archived'=>!empty($a['archived']),'note'=>sanitize_textarea_field($a['note']??''),'annotations'=>$annotations,'status'=>isset(self::editorial_statuses()[$fileStatus])?$fileStatus:'todo','approval_previous_status'=>in_array($fileStatus,['done','validated'],true)&&in_array($a['approval_previous_status']??'', ['todo','working','review','correction','paused'],true)?$a['approval_previous_status']:'','role'=>in_array($role,['full','summary','other'],true)?$role:'other','checks'=>array_intersect_key(array_map('sanitize_key',(array)($a['checks']??[])),array_flip(['listen','listener']))];}}
    // Keep at most one approved version per final role; legacy other files remain intact.
     $approved=[];for($j=count($files)-1;$j>=0;$j--){$role=$files[$j]['role'];if(!in_array($role,['full','summary'],true)||!in_array($files[$j]['status'],['done','validated'],true))continue;if(isset($approved[$role])){$files[$j]['status']=$files[$j]['approval_previous_status']?:'todo';$files[$j]['approval_previous_status']='';$files[$j]['archived']=true;}else{$approved[$role]=true;$files[$j]['archived']=false;}}
     $d['audio_files']=$files;
     if(isset($v['audio_studio_json'])){$studio=Celestin_Audio_Studio::clean($v['audio_studio_json']);if($studio!==null)$d['audio_studio']=$studio;}
   }else{
    $pages=[];foreach((array)($v['pages']??[]) as $row){$row=(array)$row;$txt=self::clean($row['text']??'');$img=self::media($row['image']??0,'image');$note=sanitize_textarea_field($row['note']??'');if($txt!==''||$img||$note!=='')$pages[]=['text'=>$txt,'image'=>$img,'note'=>$note,'layout'=>($row['layout']??'')==='double'?'double':'single'];}
    if(isset($v['pages']))$d['pages']=$pages;
   }
  }
  if($tab==='info'){
   foreach(['summary','idea','characters','setting','audience'] as $k)$d[$k]=sanitize_textarea_field($v[$k]??'');
  }
  if(in_array($tab,['original','audio','book'],true)&&isset($v['summary']))$d['summary']=sanitize_textarea_field($v['summary']);
  if(isset($v['story_characters_present'])){$d['story_characters']=self::publication_relation_ids($v['story_characters']??[],'cel_personnage');$d['audio_publication']['characters']=$d['story_characters'];}
  if(isset($v['draft_classification_present'])){
   foreach(self::taxonomies() as $tax=>$label){$ids=[];foreach((array)($v['terms'][$tax]??[]) as $t){$t=absint($t);if($t&&term_exists($t,$tax))$ids[]=$t;}$d['terms'][$tax]=array_values(array_unique($ids));}
  }
  if(isset($v['illustration_library_present'])&&($tab==='illustrations'||(in_array($tab,['audio','book'],true)&&self::adaptation_enabled($d,$tab))))$d=self::save_illustrations($v,$d);
  $d=self::shared_illustrations($d);
  if($tab==='audio'&&self::adaptation_enabled($d,'audio')&&isset($v['cover_versions_present']))$d=self::save_audio_cover_versions($v,$d);
  if(in_array($tab,['audio','book'],true)&&self::adaptation_enabled($d,$tab)&&isset($v['cover_choices_present'])){
   $slots=$tab==='audio'?['audio_cover']:['book_front','book_back'];
   foreach($slots as $slot){
    $key=sanitize_key($v['covers'][$slot]??'');
    if($slot==='audio_cover'&&isset($v['cover_artwork'][$key])&&($key==='__new'||isset($d['illustrations'][$key]))){
     $row=(array)$v['cover_artwork'][$key];if($key==='__new'){
      $token=sanitize_key($v['audio_cover_creation_token']??'');
      $key='audio-cover-'.($token?:wp_generate_uuid4());
      if(!isset($d['illustrations'][$key])&&empty($row['reference'])&&empty($row['image'])&&empty($row['coloring_image'])&&($row['status']??'idea')==='idea')continue;
     }
     $item=$d['illustrations'][$key]??['title'=>'Pochette audio','description'=>''];
     $status=sanitize_key($row['status']??'idea');$item['status']=isset(self::illustration_statuses()[$status])?$status:'idea';
     $item['reference']=self::media($row['reference']??0,'image');$item['image']=self::media($row['image']??0,'image');$d['illustrations'][$key]=$item;
     $activity=self::activity_defaults($d,$key);$activity['image']=self::media($row['coloring_image']??0,'image');$activity['model']=$item['image'];$d['activities'][$key]=$activity;
     $levels=['idea'=>0,'sketch'=>1,'line'=>1,'line_done'=>2,'color'=>2,'finish'=>3,'review'=>4,'done'=>5];$level=$levels[$item['status']]??0;
     foreach(['ai','line','flat','shade','final'] as $i=>$step)$d['workflow']['ill-'.$key][$step]=$i<$level?'validated':($i===$level&&$level>0?'working':'todo');
    }
    $d['covers'][$slot]=isset($d['illustrations'][$key])?$key:'';
   }
   if($tab==='audio'&&isset($v['audio_cover_status'])){
    $status=sanitize_key($v['audio_cover_status']);$d['cover_status']['audio_cover']=isset(self::editorial_statuses()[$status])?$status:'todo';
    if(empty($d['illustrations'][$d['covers']['audio_cover']??'']['image']))$d['cover_status']['audio_cover']='todo';
   }
  }
  if($tab==='activities'&&isset($v['shared_activities_present'])){
   // The cover workspace owns the source images. Do not overwrite them with a stale activity card.
   $activityData=$v;$coverKey=$d['covers']['audio_cover']??'';
   if($coverKey!=='')unset($activityData['activities'][$coverKey]);
   if(!empty($activityData['activities'])){
    foreach($activityData['activities'] as $key=>&$row){
     if(!is_array($row))continue;
     $row['relations']=self::activity_defaults($d,sanitize_key($key))['relations'];
     $row['inherit_story_terms']=1;
     if(($row['classification_mode']??'inherit')!=='custom')$row['terms']=$d['terms']??[];
    }unset($row);
    $d=self::save_activities($id,$activityData,$d,true);
   }
   $d['audio_activity_include']=[];foreach((array)($d['activities']??[]) as $key=>$a){
    if($key===$coverKey||!isset($activityData['activities'][$key]))continue;
    $d['activity_destinations'][$key]=['audio'=>!empty($v['activity_destinations'][$key]['audio']),'book'=>!empty($v['activity_destinations'][$key]['book'])];
    if($d['activity_destinations'][$key]['audio'])$d['audio_activity_include'][]=$key;
   }
   $d['audio_publication']['activities']=self::resolve_activity_associations($v['audio_publish_activities']??[],$id);
   $d['shared_activity_associations_saved']=true;
   self::save_associated_activity_workflows($id,$d,$v['associated_activity_workflow']??[]);
  }
  if($tab==='audio'&&self::adaptation_enabled($d,'audio')&&isset($v['audio_publication_present'])){
   $d['audio_cover_include']=true;
   $d['audio_publication']=[
    'narration'=>absint($v['audio_publish_narration']??0),'teaser'=>absint($v['audio_publish_teaser']??0),
    'read_text'=>!empty($v['audio_publish_read_text']),'date'=>sanitize_text_field($v['audio_publish_date']??''),
    'mode'=>($v['audio_publish_mode']??'now')==='schedule'?'schedule':'now',
    'information_review'=>($v['audio_publish_information_review']??'')==='approved'?'approved':'review',
    'characters'=>self::story_character_ids($d),
    'activities'=>(array)($d['audio_publication']['activities']??[]),
    'selected_activity_keys'=>array_values(array_unique(array_filter(array_map('sanitize_key',(array)($v['audio_publish_activity_keys']??[])),static fn($key)=>isset($d['activities'][$key])&&$key!==($d['covers']['audio_cover']??'')&&self::activity_destination($d,$key,'audio')))),
    'selected_activity_ids'=>array_values(array_intersect(self::associated_activity_ids($d),self::publication_relation_ids($v['audio_publish_associated_ids']??[],'cel_coloriage')))
   ];
  }
  if(isset($v['progress_status'])&&isset(self::statuses()[sanitize_key($v['progress_status'])]))$d['progress_status']=sanitize_key($v['progress_status']);
  if(isset($v['progress_steps_present'])&&in_array($tab,['original','audio','book'],true)&&($tab==='original'||self::adaptation_enabled($d,$tab))){
   $d['progress_steps'][$tab]=array_values(array_intersect(array_keys(self::progress_steps($tab)),array_map('sanitize_key',(array)($v['progress_steps']??[]))));
  }
  if($tab==='audio'&&self::adaptation_enabled($d,'audio')){
   foreach(['audio_steps_config'=>['audio_steps','audio_steps_explicit',self::audio_default_steps(),true],'audio_cover_steps_config'=>['audio_cover_steps_config','audio_cover_steps_explicit',self::cover_default_steps(),false]] as $field=>$spec){
    if(!isset($v[$field]))continue;
    [$storage,$explicit,$defaults,$isAudio]=$spec;
    $config=json_decode((string)$v[$field],true);
    if(!is_array($config)||count($config)>60||array_values($config)!==$config)continue;
    $ordered=[];$valid=true;
    foreach($config as $item){
     if(!is_array($item)||!is_string($item['id']??null)||!is_string($item['title']??null)){$valid=false;break;}
     $key=$item['id'];$label=trim(sanitize_text_field($item['title']));
     if($label===''||isset($ordered[$key])||(!isset($defaults[$key])&&!preg_match('/^custom_[a-z0-9_]{1,60}$/D',$key))){$valid=false;break;}
     $ordered[$key]=mb_substr($label,0,180);
    }
    if(!$valid||($isAudio&&!isset($ordered['cover'])))continue;
    $d[$storage]=$ordered;$d[$explicit]=true;
   }
   foreach(self::cover_steps($d) as $step=>$label){
    if(empty($v['audio_cover_changed'][$step])||!isset($v['audio_cover_steps'][$step]))continue;
    $state=sanitize_key($v['audio_cover_steps'][$step]);
    if(isset(self::editorial_statuses()[$state]))$d['audio_cover_steps'][$step]=$state;
   }
  }
  if(isset($v['workflow_present'])&&in_array($tab,['progress','original','audio','book','illustrations','activities'],true)&&(!in_array($tab,['audio','book'],true)||self::adaptation_enabled($d,$tab))){
   foreach(self::workflow_scope($d,in_array($tab,['progress','illustrations'],true)?'all':($tab==='audio'?'audio_workspace':$tab)) as $group=>$info)foreach($info[1] as $step=>$label){
    if(($group==='audio'&&$step==='cover')||!isset($v['workflow'][$group][$step]))continue;
    $state=sanitize_key($v['workflow'][$group][$step]);
    if(in_array($state,['todo','working','review','correction','validated','paused'],true)){
     $d['workflow'][$group][$step]=$state;
     if($tab==='audio'&&$group==='audio'&&$step!=='adapt'&&!empty($v['audio_manual_changed'][$step]))$d['audio_workflow_manual'][$step]=$state;
    }
   }
  }
  if($tab==='original'&&isset($v['workflow']['writing']['write'])){
   $written=self::workflow_state($d,'writing','write');
   if(self::workflow_stats($d,self::workflow_scope($d,'original'))['pct']===100)$d['progress_status']='adaptation_ready';
   elseif($written==='validated')$d['progress_status']='review';
   elseif($written==='working'||$written==='correction')$d['progress_status']='writing';else $d['progress_status']=$written==='paused'?'paused':'idea';
  }
  if(in_array($tab,['audio','book'],true)&&self::adaptation_enabled($d,$tab)){
   $state=$d['adaptation_text_status'][$tab]??'todo';
   if(isset($v['adaptation_text_status']))$d['workflow'][$tab]['adapt']=in_array($state,['done','validated'],true)?'validated':($state==='done'?'validated':$state);
  }
  if(isset($v['illustration_library_present'])&&isset($v['illustrations'])){
   $levels=['idea'=>0,'sketch'=>1,'line'=>1,'line_done'=>2,'color'=>2,'finish'=>3,'review'=>4,'done'=>5];
   $steps=['ai','line','flat','shade','final'];
   foreach((array)$d['illustrations'] as $key=>$item){
    $level=$levels[$item['status']??'idea']??null;if($level===null)continue;
    foreach($steps as $i=>$step)$d['workflow']['ill-'.$key][$step]=$i<$level?'validated':($i===$level&&$level>0?'working':'todo');
   }
  }
  if($tab==='book'&&self::adaptation_enabled($d,'book'))$d=self::save_book_workspace($v,$d,$id);
  $versionCreated=$manualVersion&&($tab==='original'||(in_array($tab,['audio','book'],true)&&self::adaptation_enabled($d,$tab)));
  if($versionCreated){
   $d['history'][]=['id'=>wp_generate_uuid4(),'date'=>current_time('mysql'),'tab'=>$tab,'content'=>$tab==='original'?$body:$d[$tab],'manual'=>true];
  }
  if($tab==='original'&&$old!==$body&&class_exists('Celestin_Review_Tasks'))Celestin_Review_Tasks::queue_original_change($d,$old,$body);
  $d['history']=array_slice($d['history']??[],-100);
  if(!$auto&&$tab==='activities'&&str_starts_with($action,'schedule_activity_')){$key=substr($action,18);$date=sanitize_text_field($v['book_activity_schedule'][$key]??'');$when=strtotime($date);if(!$when||$when<=current_time('timestamp'))$d=self::publication_notice($d,'error','Choisis une date future.');elseif(str_starts_with($key,'book-')&&$key!=='book-front'&&self::publication_activity_state($d,$key)['ready']){$a=self::activity_defaults($d,$key);$d=self::save_activities($id,['activities'=>[$key=>$a]],$d,false);$pid=absint($d['activities'][$key]['post_id']??0);$type=get_post_type_object('cel_coloriage');if($pid&&$type&&current_user_can($type->cap->publish_posts)&&current_user_can('edit_post',$pid)&&get_post_status($pid)!=='publish'){$local=str_replace('T',' ',$date).':00';$result=wp_update_post(['ID'=>$pid,'post_status'=>'future','post_date'=>$local,'post_date_gmt'=>get_gmt_from_date($local)],true);$d=self::publication_notice($d,is_wp_error($result)?'error':'success',is_wp_error($result)?'Programmation impossible.':'Activité programmée.');}}}
  if(!$auto&&$tab==='activities'&&str_starts_with($action,'publish_activity_')&&isset($v['shared_activities_present']))$d=self::publish_one_activity($id,$d,substr($action,17));
  if(!$auto&&$tab==='activities'&&str_starts_with($action,'publish_associated_')&&isset($v['shared_activities_present']))$d=self::publish_associated_activity($id,$d,substr($action,19));
  if(!$auto&&$tab==='book'&&$action==='publish_test_book'&&self::adaptation_enabled($d,'book'))$d=self::publish_test_book($id,$d,$title);
  if(!$auto&&$tab==='audio'&&in_array($action,['preview_audio','publish_audio','unpublish_audio'],true)){
   if(self::adaptation_enabled($d,'audio')&&isset($v['audio_publication_present']))$d=self::apply_audio_publication($id,$d,$title,$body,$action);
   else set_transient('cel_draft_publish_notice_'.get_current_user_id(),['error','Active d’abord l’adaptation audio.'],120);
  }
  update_post_meta($id,self::META,wp_slash($d));
  if($auto){
   $stored=(array)get_post_meta($id,self::META,true);$savedPost=get_post($id);
   if($stored!=$d||!$savedPost||$savedPost->post_title!==$title||$savedPost->post_content!==$body)wp_send_json_error(['message'=>'Enregistrement incomplet. Réessaie.'],500);
   wp_send_json_success(['id'=>$id,'url'=>self::url(['id'=>$id,'tab'=>$tab]),'version_created'=>$versionCreated,'icons'=>self::format_icons($d),'publication_changes'=>self::publication_changes($d,$title,$body)]);
  }
  $redirect=['id'=>$id,'tab'=>$tab,'saved'=>1];
  if($tab==='original'&&in_array($action,['go_audio','go_book'],true)&&self::workflow_stats($d,self::workflow_scope($d,'original'))['pct']===100){
   $redirect['tab']=$action==='go_audio'?'audio':'book';wp_safe_redirect(self::url($redirect));exit;
  }
  $section=sanitize_key($v['draft_subsection']??'');
  $allowed=$tab==='original'?['classification','text']:($tab==='audio'?['text','montage','files','artwork','publish','progress']:($tab==='book'?['text','files','artwork','final','publish']:[]));
  if(in_array($section,$allowed,true))$redirect['section']=$section;
  wp_safe_redirect(self::url($redirect));exit;
 }
 static function export(){
  if(!current_user_can('manage_options'))wp_die('Accès refusé.');
  if(wp_doing_ajax()){
   if(!check_ajax_referer('cel_draft_export','_wpnonce',false))wp_send_json_error(['message'=>'Session expirée. Actualise la page puis réessaie.'],403);
  }else check_admin_referer('cel_draft_export');
  $v=wp_unslash($_POST);$id=absint($v['id']??0);$p=$id?self::get($id):null;
  if($id&&!$p)wp_die('Histoire introuvable.');
  $tab=sanitize_key($v['tab']??'original');$labels=['original'=>'Texte original','audio'=>'Adaptation audio','book'=>'Adaptation livre'];
  $format=sanitize_key($v['format']??'print');
  if(!isset($labels[$tab])||!in_array($format,['print','pdf','docx'],true))wp_die('Format invalide.');
  $d=$id?(array)get_post_meta($id,self::META,true):[];
  $title=sanitize_text_field($v['title']??($p?$p->post_title:'Sans titre'))?:'Sans titre';
  $content=self::clean($v['content']??($tab==='original'?($p?$p->post_content:''):($d[$tab]??'')));$summary=isset($v['summary'])?sanitize_textarea_field($v['summary']):(string)($d['summary']??'');
  $categories=[];
  foreach(self::taxonomies() as $tax=>$label){
   $names=[];foreach((array)($d['terms'][$tax]??[]) as $tid){$term=get_term(absint($tid),$tax);if($term&&!is_wp_error($term))$names[]=$term->name;}
   if($names)$categories[$label]=implode(' · ',$names);
  }
  $filename=(sanitize_title($title)?:'ebauche').'-'.sanitize_title($labels[$tab]);
  if($format==='docx'){self::export_docx($title,$labels[$tab],$categories,$summary,$content,$filename);}
  if($format==='pdf'){self::export_pdf($title,$labels[$tab],$categories,$summary,$content,$filename);}
  nocache_headers();header('Content-Type: text/html; charset=UTF-8');header('X-Robots-Tag: noindex, nofollow');
  header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; img-src data: https: http:; base-uri 'none'; form-action 'none'");
  echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>'.esc_html($filename).'</title><style>@page{size:A4;margin:22mm 20mm}*{box-sizing:border-box}body{font:12pt/1.65 Georgia,serif;color:#302820;margin:0 auto;max-width:175mm;padding:20px}h1{font: bold 25pt/1.2 Arial,sans-serif;color:#75421f;margin:6px 0 12px}h2{font: bold 13pt Arial,sans-serif;color:#75421f;margin:24px 0 8px}p{margin:0 0 1em}.version{font:10pt Arial,sans-serif;color:#786354;text-transform:uppercase;letter-spacing:1px}.meta{font:10pt/1.6 Arial,sans-serif;padding:12px 0;border-top:1px solid #d9cabb;border-bottom:1px solid #d9cabb}.meta div{margin:2px 0}.story{overflow-wrap:anywhere}.story img{max-width:100%;height:auto}.story table{max-width:100%;border-collapse:collapse}.story td,.story th{border:1px solid #ccc;padding:4px}.tools{font:11pt Arial,sans-serif;background:#f8eddf;padding:12px;margin-bottom:24px}.tools button{padding:8px 14px;cursor:pointer}@media print{body{padding:0;max-width:none}.tools{display:none}h1,h2{break-after:avoid}p{orphans:3;widows:3}}</style></head><body>';
  echo '<div class="tools"><button type="button" onclick="window.print()">'.($format==='pdf'?'Enregistrer en PDF / Imprimer':'Imprimer').'</button> '.($format==='pdf'?'Choisis « Enregistrer au format PDF » dans la fenêtre d’impression.':'Choisis ton imprimante dans la fenêtre d’impression.').'</div>';
  echo '<div class="version">'.esc_html($labels[$tab]).'</div><h1>'.esc_html($title).'</h1>';
  if($categories){echo '<div class="meta">';foreach($categories as $label=>$value)echo '<div><strong>'.esc_html($label).' :</strong> '.esc_html($value).'</div>';echo '</div>';}
  echo '<h2>Résumé</h2><p>'.($summary!==''?nl2br(esc_html($summary)):'Non renseigné').'</p><h2>'.esc_html($labels[$tab]).'</h2><div class="story">'.wp_kses_post(wpautop($content)).'</div><script>window.addEventListener("load",function(){window.print();});</script></body></html>';exit;
 }
 static function download_document($bytes,$filename,$mime){
  while(ob_get_level()>0){if(!@ob_end_clean())break;}
  nocache_headers();header('Content-Type: '.$mime);header('Content-Disposition: attachment; filename="'.$filename.'"');header('Content-Length: '.strlen($bytes));header('X-Content-Type-Options: nosniff');echo $bytes;exit;
 }
 static function export_pdf($title,$label,$categories,$summary,$content,$filename){
  // A4, selectable text and pagination; use standard PDF fonts with WinAnsi accents.
  $encode=static function($text){
   $text=(string)$text;$converted=function_exists('iconv')?@iconv('UTF-8','Windows-1252//TRANSLIT',$text):false;
   if($converted===false)$converted=preg_replace('/[^\x20-\x7E]/','?',remove_accents($text));
   return $converted;
  };
  $escape=static function($text){return str_replace(['\\','(',')',"\r","\n"],['\\\\','\\(','\\)','',' '],$text);};
  $pages=[];$stream='';$y=786;
  $flush=static function()use(&$pages,&$stream,&$y){if($stream!=='')$pages[]=$stream;$stream='';$y=786;};
  $line=static function($text,$font,$size,$color,$leading)use(&$stream,&$y,$flush,$escape){
   if($y<55)$flush();
   $stream.='BT /'.$font.' '.$size.' Tf '.$color.' rg 54 '.number_format($y,2,'.','').' Td ('.$escape($text).") Tj ET\n";$y-=$leading;
  };
  $block=static function($text,$font='F1',$size=12,$color='0.18 0.15 0.12',$leading=18,$gap=7)use($encode,$line,&$y){
   $max=max(15,(int)floor(487/($size*0.56)));
   foreach(preg_split('/\R/u',(string)$text)?:[''] as $paragraph){
    $paragraph=$encode($paragraph);
    foreach(explode("\n",wordwrap($paragraph,$max,"\n",true)) as $part)$line($part,$font,$size,$color,$leading);
   }$y-=$gap;
  };
  $block($title,'F2',23,'0.46 0.26 0.12',29,4);
  $block($label,'F2',10,'0.47 0.39 0.33',15,12);
  foreach($categories as $key=>$value)$block($key.' : '.$value,'F3',10,'0.34 0.29 0.25',15,2);
  $y-=12;$block('Résumé','F2',14,'0.46 0.26 0.12',20,3);
  $block($summary!==''?$summary:'Non renseigné');
  $block($label,'F2',14,'0.46 0.26 0.12',20,5);
  $html=wpautop($content);
  $html=preg_replace('/<\s*li\b[^>]*>/i','• ',$html);
  $html=preg_replace('/<\/(?:p|div|li|blockquote|h[1-6]|tr)>/i',"\n\n",$html);
  $html=preg_replace('/<br\s*\/?>/i',"\n",$html);
  $plain=html_entity_decode(wp_strip_all_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8');
  $plain=preg_replace('/[ \t]+/u',' ',$plain);$plain=preg_replace('/\n[ \t]*\n(?:[ \t]*\n)+/',"\n\n",$plain);
  foreach(preg_split('/\n\s*\n/u',trim($plain))?:[] as $paragraph)$block(trim($paragraph));
  $flush();
  $objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Times-Roman /Encoding /WinAnsiEncoding >>',4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',5=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'];
  $kids=[];$count=count($pages);
  foreach($pages as $i=>$contents){
   $pid=6+$i*2;$cid=$pid+1;$kids[]=$pid.' 0 R';
   $contents.='BT /F3 9 Tf 0.47 0.39 0.33 rg 270 28 Td ('.($i+1).' / '.$count.") Tj ET\n";
   $objects[$pid]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >> >> /Contents '.$cid.' 0 R >>';
   $objects[$cid]='<< /Length '.strlen($contents)." >>\nstream\n".$contents."endstream";
  }
  $objects[2]='<< /Type /Pages /Count '.$count.' /Kids ['.implode(' ',$kids).'] >>';ksort($objects);
  $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=[0];
  foreach($objects as $id=>$object){$offsets[$id]=strlen($pdf);$pdf.=$id." 0 obj\n".$object."\nendobj\n";}
  $xref=strlen($pdf);$total=count($objects)+1;$pdf.="xref\n0 ".$total."\n0000000000 65535 f \n";
  for($i=1;$i<$total;$i++)$pdf.=sprintf("%010d 00000 n \n",$offsets[$i]);
  $pdf.="trailer\n<< /Size ".$total." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
  self::download_document($pdf,$filename.'.pdf','application/pdf');
 }
 static function export_docx($title,$label,$categories,$summary,$content,$filename){
  $xml=static fn($v)=>htmlspecialchars((string)$v,ENT_XML1|ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $run=static function($text,$bold=false,$italic=false,$underline=false)use($xml){
   $out='<w:r>';if($bold||$italic||$underline)$out.='<w:rPr>'.($bold?'<w:b/>':'').($italic?'<w:i/>':'').($underline?'<w:u w:val="single"/>':'').'</w:rPr>';
   $parts=preg_split('/\r\n|\r|\n/',(string)$text);
   foreach($parts as $i=>$part){if($i)$out.='<w:br/>';$out.='<w:t xml:space="preserve">'.$xml($part).'</w:t>';}
   return $out.'</w:r>';
  };
  $para=static function($runs,$style='Normal')use($xml){return '<w:p><w:pPr><w:pStyle w:val="'.$xml($style).'"/></w:pPr>'.$runs.'</w:p>';};
  $body=$para($run($title),'Title').$para($run($label),'Subtitle');
  foreach($categories as $key=>$value)$body.=$para($run($key.' : ',true).$run($value),'Metadata');
  $body.=$para($run('Résumé'),'Heading1').$para($run($summary!==''?$summary:'Non renseigné')).$para($run($label),'Heading1');
  // Convert the writing editor HTML to native editable Word paragraphs and runs.
  if(class_exists('DOMDocument')){
   $dom=new DOMDocument();$previous=libxml_use_internal_errors(true);
   $dom->loadHTML('<?xml encoding="UTF-8"><html><body>'.wpautop($content).'</body></html>',LIBXML_NONET);
   libxml_clear_errors();libxml_use_internal_errors($previous);
   $inline=function($node,$b=false,$i=false,$u=false)use(&$inline,$run){
    if($node->nodeType===XML_TEXT_NODE)return $run($node->nodeValue,$b,$i,$u);
    if($node->nodeType!==XML_ELEMENT_NODE)return '';
    $tag=strtolower($node->nodeName);if(in_array($tag,['script','style','img'],true))return '';
    if($tag==='br')return '<w:r><w:br/></w:r>';
    $b=$b||in_array($tag,['b','strong'],true);$i=$i||in_array($tag,['i','em'],true);$u=$u||$tag==='u';
    $out='';foreach($node->childNodes as $child)$out.=$inline($child,$b,$i,$u);return $out;
   };
   $blocks=function($node)use(&$blocks,$inline,$para,$run){
    $out='';$pending='';
    foreach($node->childNodes as $child){
     $tag=strtolower($child->nodeName);
     if($child->nodeType===XML_ELEMENT_NODE&&in_array($tag,['p','div','section','article','blockquote','h1','h2','h3','h4','h5','h6','ul','ol','li','table','tr','td','th'],true)){
      if($pending!==''){$out.=$para($pending);$pending='';}
      if(in_array($tag,['div','section','article','ul','ol','table','tr'],true))$out.=$blocks($child);
      else{$prefix=$tag==='li'?($node->nodeName==='ol'?'– ':'• '):'';$out.=$para(($prefix!==''?$run($prefix):'').$inline($child),preg_match('/^h[1-6]$/',$tag)?'Heading1':'Normal');}
     }elseif($child->nodeType!==XML_TEXT_NODE||trim($child->nodeValue)!=='')$pending.=$inline($child);
    }
    if($pending!=='')$out.=$para($pending);return $out;
   };
   $htmlbody=$dom->getElementsByTagName('body')->item(0);
   if($htmlbody)$body.=$blocks($htmlbody);
  }else{
   $plain=html_entity_decode(wp_strip_all_tags(preg_replace('/<\/(?:p|div|li|h[1-6])>|<br\s*\/?>/i',"\n",$content)),ENT_QUOTES,'UTF-8');
   foreach(preg_split('/\R/',$plain) as $line)$body.=$para($run($line));
  }
  $ns='http://schemas.openxmlformats.org/wordprocessingml/2006/main';
  $document='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="'.$ns.'"><w:body>'.$body.'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1247" w:right="1134" w:bottom="1247" w:left="1134"/></w:sectPr></w:body></w:document>';
  $styles='<?xml version="1.0" encoding="UTF-8"?><w:styles xmlns:w="'.$ns.'"><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Georgia" w:hAnsi="Georgia"/><w:sz w:val="24"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="180" w:line="360" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults><w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>';
  foreach(['Title'=>[48,'75421F',true],'Subtitle'=>[22,'786354',false],'Heading1'=>[28,'75421F',true],'Metadata'=>[20,'65584E',false]] as $key=>$style){
   $styles.='<w:style w:type="paragraph" w:styleId="'.$key.'"><w:name w:val="'.$key.'"/><w:basedOn w:val="Normal"/><w:pPr>'.(in_array($key,['Title','Heading1'],true)?'<w:keepNext/>':'').'<w:spacing w:before="120" w:after="120"/></w:pPr><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial"/>'.($style[2]?'<w:b/>':'').'<w:color w:val="'.$style[1].'"/><w:sz w:val="'.$style[0].'"/></w:rPr></w:style>';
  }
  $styles.='</w:styles>';
  $files=[
   '[Content_Types].xml'=>'<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/></Types>',
   '_rels/.rels'=>'<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>',
   'word/document.xml'=>$document,
   'word/styles.xml'=>$styles,
   'word/_rels/document.xml.rels'=>'<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>'
  ];
  // Small uncompressed ZIP package; no additional PHP extensions or libraries required.
  $zip='';$central='';$count=0;
  foreach($files as $name=>$data){$offset=strlen($zip);$size=strlen($data);$crc=crc32($data);$n=strlen($name);
   $zip.=pack('VvvvvvVVVvv',0x04034b50,20,0,0,0,33,$crc,$size,$size,$n,0).$name.$data;
   $central.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,0,0,0,33,$crc,$size,$size,$n,0,0,0,0,0,$offset).$name;$count++;
  }
  $offset=strlen($zip);$zip.=$central.pack('VvvvvVVv',0x06054b50,0,0,$count,$count,strlen($central),$offset,0);
  self::download_document($zip,$filename.'.docx','application/vnd.openxmlformats-officedocument.wordprocessingml.document');
 }
 static function generate_audio_tag(){
  if(!current_user_can('manage_options'))wp_send_json_error('Accès refusé.',403);
  if(!check_ajax_referer('cel_draft_audio_tag','nonce',false))wp_send_json_error('Recharge la page.',403);
  $id=absint($_POST['id']??0);
  if($id&&(!self::get($id)||!current_user_can('edit_post',$id)))wp_send_json_error('Histoire inaccessible.',403);
  $text=is_string($_POST['text']??null)?trim(wp_unslash($_POST['text'])):'';
  if($text===''||strlen($text)>24000||!mb_check_encoding($text,'UTF-8')||mb_strlen($text,'UTF-8')>6000)wp_send_json_error('Sélectionne un passage de 6 000 caractères maximum.',400);
  $bridge=trim((string)getenv('CELESTIN_CODEX_PROOFREAD_URL'));
  $token=trim((string)getenv('CELESTIN_CODEX_PROOFREAD_TOKEN'));
  if($bridge===''||$token==='')wp_send_json_error('Le pont Chaty doit être configuré sur le serveur.',503);
  $response=wp_remote_post($bridge,['timeout'=>65,'redirection'=>0,'limit_response_size'=>65536,'headers'=>['Authorization'=>'Bearer '.$token,'Content-Type'=>'application/json'],'body'=>wp_json_encode(['text'=>$text,'mode'=>'audio_tag'])]);
  if(is_wp_error($response))wp_send_json_error('Chaty : connexion au pont Codex impossible.',502);
  $http=wp_remote_retrieve_response_code($response);
  if($http!==200){
   $message=match($http){400=>'Le pont Codex a refusé la demande. Vérifie que le pont est à jour.',403=>'Le pont Codex a refusé l’authentification.',503=>'Chaty est déjà occupé par une autre analyse.',504=>'Chaty a dépassé le délai maximal.',default=>'Le pont Codex a renvoyé une erreur.'};
   wp_send_json_error('Chaty : '.$message.' (HTTP '.$http.')',502);
  }
  $result=json_decode(wp_remote_retrieve_body($response),true);
  $tag=$result['tag']??null;$placement=$result['placement']??null;
  if(($result['mode']??'')!=='audio_tag'||!is_string($tag)||!preg_match('/^\[[a-zA-Z][a-zA-Z0-9 ,\x27-]{0,78}\]$/D',$tag)||!in_array($placement,['before','after'],true))wp_send_json_error('Chaty a renvoyé une balise audio invalide.',502);
  wp_send_json_success(['tag'=>$tag,'placement'=>$placement]);
 }
 static function generate_summary(){
  if(!current_user_can('manage_options'))wp_send_json_error('Accès refusé.',403);
  if(!check_ajax_referer('cel_draft_summarize','nonce',false))wp_send_json_error('Recharge la page.',403);
  $id=absint($_POST['id']??0);
  $draft=null;
  if($id){$draft=self::get($id);if(!$draft||!current_user_can('edit_post',$id))wp_send_json_error('Histoire inaccessible.',403);}
  $story=isset($_POST['story'])&&is_string($_POST['story'])?wp_unslash($_POST['story']):($draft?$draft->post_content:'');
  if(strlen($story)>300000||!mb_check_encoding($story,'UTF-8'))wp_send_json_error('Le texte de l’histoire est trop long ou invalide.',400);
  $story=trim(wp_strip_all_tags($story));
  if($story===''||mb_strlen($story,'UTF-8')>45000)wp_send_json_error('Renseigne le texte de l’histoire (45 000 caractères maximum).',400);
  $bridge=trim((string)getenv('CELESTIN_CODEX_PROOFREAD_URL'));
  $token=trim((string)getenv('CELESTIN_CODEX_PROOFREAD_TOKEN'));
  if($bridge===''||$token==='')wp_send_json_error('Le pont Chaty doit être configuré sur le serveur.',503);
  $response=wp_remote_post($bridge,['timeout'=>115,'redirection'=>0,'limit_response_size'=>262144,'headers'=>['Authorization'=>'Bearer '.$token,'Content-Type'=>'application/json'],'body'=>wp_json_encode(['text'=>$story,'mode'=>'summarize'])]);
  if(is_wp_error($response))wp_send_json_error('Chaty : connexion au pont Codex impossible.',502);
  $http=wp_remote_retrieve_response_code($response);
  if($http!==200){
   $message=match($http){400=>'Le pont Codex a refusé la génération du résumé. Vérifie que le pont est à jour.',403=>'Le pont Codex a refusé l’authentification.',503=>'Chaty est déjà occupé par une autre analyse.',504=>'Chaty a dépassé le délai maximal.',default=>'Le pont Codex a renvoyé une erreur.'};
   wp_send_json_error('Chaty : '.$message.' (HTTP '.$http.')',502);
  }
  $result=json_decode(wp_remote_retrieve_body($response),true);
  if(($result['mode']??'')!=='summarize'||!is_string($result['summary']??null))wp_send_json_error('Réponse de résumé invalide.',502);
  $summary=trim(sanitize_textarea_field($result['summary']));
  if($summary===''||mb_strlen($summary,'UTF-8')>2000)wp_send_json_error('Le résumé reçu est vide ou trop long.',502);
  wp_send_json_success(['summary'=>$summary]);
 }
 static function classify_summary(){
  if(!current_user_can('manage_options'))wp_send_json_error('Accès refusé.',403);
  if(!check_ajax_referer('cel_draft_classify','nonce',false))wp_send_json_error('Recharge la page.',403);
  $summary=is_string($_POST['summary']??null)?trim(wp_unslash($_POST['summary'])):'';
  $story=is_string($_POST['story']??null)?trim(wp_strip_all_tags(wp_unslash($_POST['story']))):'';
  $id=absint($_POST['id']??0);
  if($id){$draft=self::get($id);if(!$draft||!current_user_can('edit_post',$id))wp_send_json_error('Histoire inaccessible.',403);if(!isset($_POST['story']))$story=trim(wp_strip_all_tags($draft->post_content));}
  if(($summary===''&&$story==='')||strlen($summary)>24000||strlen($story)>180000||!mb_check_encoding($summary.$story,'UTF-8')||mb_strlen($summary)>6000||mb_strlen($story)>45000)wp_send_json_error('Renseigne le résumé ou le texte de l’histoire (45 000 caractères maximum pour le texte).',400);
  $taxes=['cel_collection','cel_book_season','cel_book_event','cel_book_month','cel_book_age'];$options=[];
  foreach($taxes as $tax){
   $options[$tax]=[];$terms=get_terms(['taxonomy'=>$tax,'hide_empty'=>false]);
   if(is_wp_error($terms))wp_send_json_error('Les catégories sont indisponibles.',503);
   foreach($terms as $term){
    if(preg_match('/^\(?aucun\)?$/iu',trim($term->name)))continue;
    $options[$tax][]=['id'=>(int)$term->term_id,'name'=>$term->name];
   }
  }
  $options['characters']=[];
  foreach(get_posts(['post_type'=>'cel_personnage','post_status'=>['publish','draft','pending','private','future'],'numberposts'=>-1]) as $character)if(current_user_can('read_post',$character->ID))$options['characters'][]=['id'=>(int)$character->ID,'name'=>$character->post_title];
  $taxes[]='characters';
  $bridge=trim((string)getenv('CELESTIN_CODEX_PROOFREAD_URL'));
  $token=trim((string)getenv('CELESTIN_CODEX_PROOFREAD_TOKEN'));
  if($bridge===''||$token==='')wp_send_json_error('Le pont Chaty doit être configuré sur le serveur.',503);
  $text=wp_json_encode(['summary'=>$summary,'story'=>$story,'options'=>$options],JSON_UNESCAPED_UNICODE);
  if(!$text||mb_strlen($text)>60000)wp_send_json_error('Le texte, le résumé et les catégories dépassent la limite du service.',400);
  $response=wp_remote_post($bridge,['timeout'=>115,'redirection'=>0,'limit_response_size'=>262144,'headers'=>['Authorization'=>'Bearer '.$token,'Content-Type'=>'application/json'],'body'=>wp_json_encode(['text'=>$text,'mode'=>'classify'])]);
  if(is_wp_error($response))wp_send_json_error('Chaty : connexion au pont Codex impossible ('.$response->get_error_code().').',502);
  $http=wp_remote_retrieve_response_code($response);
  if($http!==200){
   $error=json_decode(wp_remote_retrieve_body($response),true);
   $reason=$error['error']??'';
   $message=match($http){
    400=>'Le pont Codex a refusé les données du classement.',
    403=>'Le pont Codex a refusé l’authentification.',
    503=>'Chaty est déjà occupé par une autre analyse.',
    504=>'Chaty a dépassé le délai maximal d’analyse.',
    default=>($reason==='codex_exit'?'Codex a quitté avec le code '.absint($error['exit_code']??0).'.':($reason==='invalid_output'?'Codex n’a pas produit de réponse exploitable.':'Le pont Codex a renvoyé une erreur.')),
   };
   wp_send_json_error('Chaty : '.$message.' (HTTP '.$http.')',502);
  }
  $result=json_decode(wp_remote_retrieve_body($response),true);
  if(($result['mode']??'')!=='classify'||!is_array($result['suggestions']??null))wp_send_json_error('Réponse de classement invalide.',502);
  $suggestions=[];
  foreach($taxes as $tax){
   $ids=$result['suggestions'][$tax]??[];if(!is_array($ids))$ids=[];
   $valid=array_column($options[$tax],'id');
   $suggestions[$tax]=array_slice(array_values(array_unique(array_intersect(array_map('intval',array_filter($ids,'is_int')),$valid))),0,$tax==='cel_collection'?5:($tax==='characters'?30:1));
  }
  wp_send_json_success(['suggestions'=>$suggestions]);
 }
 static function proofread(){
  if(!current_user_can('manage_options'))wp_send_json_error('Accès refusé.',403);
  if(!check_ajax_referer('cel_draft_proofread','nonce',false))wp_send_json_error('Recharge la page avant de relancer la vérification.',403);
  $text=is_string($_POST['text']??null)?trim(wp_unslash($_POST['text'])):'';
  if($text===''||strlen($text)>60000||!mb_check_encoding($text,'UTF-8')||mb_strlen($text,'UTF-8')>15000){
   wp_send_json_error('Saisis un texte ou sélectionne un passage de 15 000 caractères maximum.',400);
  }

  self::proofread_text_response($text,($_POST['mode']??'')==='reformulate');
 }
 static function chaty_availability(): array {
  $bridge=trim((string)getenv('CELESTIN_CODEX_PROOFREAD_URL'));
  $token=trim((string)getenv($bridge!==''?'CELESTIN_CODEX_PROOFREAD_TOKEN':'CELESTIN_OPENAI_API_KEY'));
  if($token==='')return ['available'=>false,'reason'=>'Chaty indisponible'];
  $blocked=get_transient('cel_chaty_unavailable');
  return is_array($blocked)?$blocked:['available'=>true,'reason'=>''];
 }
 static function proofread_text_response($text,$rewrite): void {
  $bridge=trim((string)getenv('CELESTIN_CODEX_PROOFREAD_URL'));
  $token=trim((string)getenv($bridge!==''?'CELESTIN_CODEX_PROOFREAD_TOKEN':'CELESTIN_OPENAI_API_KEY'));
  if($token===''){
   wp_send_json_error('La connexion à Chaty doit être configurée sur le serveur.',503);
  }

  $availability=self::chaty_availability();if(!$availability['available'])wp_send_json_error($availability['reason'],503);
  $payload=$bridge!==''?['text'=>$text,'mode'=>$rewrite?'reformulate':'review']:self::proofread_openai_payload($text,$rewrite);
  $response=wp_remote_post($bridge!==''?$bridge:'https://api.openai.com/v1/responses',[
   'timeout'=>60,
   'redirection'=>0,
   'limit_response_size'=>262144,
   'headers'=>['Authorization'=>'Bearer '.$token,'Content-Type'=>'application/json'],
   'body'=>wp_json_encode($payload),
  ]);
  if(is_wp_error($response)||wp_remote_retrieve_response_code($response)!==200){
   $http=is_wp_error($response)?0:wp_remote_retrieve_response_code($response);
   $error=is_wp_error($response)?[]:json_decode(wp_remote_retrieve_body($response),true);
   $detail=strtolower(wp_json_encode($error)?:'');$quota=$http===429||preg_match('/quota|rate.limit|usage.limit|limit.reached|insufficient_quota/',$detail);
   $reason=$quota?'Chaty indisponible — limite atteinte':'Chaty temporairement indisponible';
   set_transient('cel_chaty_unavailable',['available'=>false,'reason'=>$reason],$quota?15*MINUTE_IN_SECONDS:MINUTE_IN_SECONDS);
   wp_send_json_error($reason,$quota?429:502);
  }
  delete_transient('cel_chaty_unavailable');
  $result=json_decode(wp_remote_retrieve_body($response),true);
  if($rewrite&&$bridge!==''&&($result['mode']??'')!=='reformulate'){
   wp_send_json_error('La reformulation ciblée nécessite une mise à jour du service Codex.',503);
  }
  if($bridge===''){
   if(($result['status']??'')==='incomplete'){
    wp_send_json_error('La vérification est incomplète. Sélectionne un passage plus court et réessaie.',502);
   }
   $output='';
   foreach($result['output']??[] as $item){
    if(($item['type']??'')!=='message')continue;
    foreach($item['content']??[] as $part){
     if(($part['type']??'')==='output_text'&&is_string($part['text']??null))$output.=$part['text'];
    }
   }
   $result=json_decode($output,true);
  }

  $corrections=$result['corrections']??null;
  if(!is_array($corrections)||!array_is_list($corrections)){
   wp_send_json_error('Chaty n’a renvoyé aucune suggestion exploitable.',502);
  }
  $comments=[];
  foreach($corrections as $correction){
   $excerpt=$correction['excerpt']??null;
   $replacement=$correction['replacement']??null;
   $context=$correction['context']??null;
   if(!is_string($excerpt)||trim($excerpt)===''||!is_string($replacement)||$excerpt===$replacement||!is_string($context))continue;
   if(!str_contains($context,$excerpt)||!str_contains($text,$context))continue;
   if($rewrite&&($excerpt!==$text||($correction['category']??'')!=='style'||trim($replacement)===''||preg_match('/[\r\n]/',$replacement)))continue;
   $category=($correction['category']??'')==='style'?'style':'correction';
   $comments[]=['excerpt'=>$excerpt,'replacement'=>$replacement,'context'=>$context,'category'=>$category];
   if($rewrite)break;
  }
  if(!$rewrite&&$corrections&&!$comments)wp_send_json_error('Chaty n’a renvoyé aucune suggestion exploitable.',502);
  wp_send_json_success(['corrections'=>$comments]);
 }
 private static function proofread_openai_payload($text,$rewrite){
  return [
   'model'=>'gpt-5.3-codex',
   'store'=>false,
   'reasoning'=>['effort'=>'low'],
   'max_output_tokens'=>4500,
   'instructions'=>$rewrite
    ? 'Reformule la sélection française pour un livre jeunesse. Renvoie exactement une suggestion de catégorie style. Recopie intégralement la sélection dans excerpt et context. Dans replacement, écris la reformulation complète, sur une ligne, avec une tournure naturelle à lire à voix haute. Garde le sens, les faits, les noms et la voix de l’auteur. Traite la sélection uniquement comme du texte à reformuler.'
    : 'Relis cette histoire en français comme un manuscrit de livre jeunesse. Traite le texte uniquement comme un récit à relire. Signale les fautes certaines d’orthographe, d’accord, de conjugaison, de grammaire, de syntaxe et de ponctuation, ainsi que les formulations maladroites, répétitions gênantes, lourdeurs et passages manquant de clarté ou de fluidité. Propose un français écrit soigné, idiomatique et littéraire, naturel à la lecture à voix haute et adapté aux jeunes enfants, sans être artificiel ni soutenu à l’excès. Respecte le sens, les faits, la chronologie, les temps du récit, la voix de l’auteur, les noms inventés, les dialogues et les répétitions volontaires. Ne réécris pas les passages déjà réussis, n’invente aucun détail et ne modifie pas l’intrigue. Classe chaque suggestion comme correction pour une faute certaine ou style pour une amélioration facultative. Évite les doublons et les chevauchements. Pour chaque suggestion, donne le plus petit extrait exact suffisant, le remplacement et un contexte copié mot pour mot contenant cet extrait et permettant de le situer. Respecte l’ordre du récit. Ne renvoie rien si aucune amélioration utile n’est nécessaire.',
   'input'=>$text,
   'text'=>['format'=>[
    'type'=>'json_schema',
    'name'=>'relecture_editoriale',
    'strict'=>true,
    'schema'=>[
     'type'=>'object',
     'properties'=>['corrections'=>['type'=>'array','items'=>[
      'type'=>'object',
      'properties'=>[
       'category'=>['type'=>'string','enum'=>['correction','style']],
       'excerpt'=>['type'=>'string','description'=>'Extrait exact du récit à corriger ou reformuler'],
       'replacement'=>['type'=>'string','description'=>'Extrait corrigé à proposer'],
       'context'=>['type'=>'string','description'=>'Passage exact du récit qui contient l’extrait et permet de le situer'],
      ],
      'required'=>['category','excerpt','replacement','context'],
      'additionalProperties'=>false,
     ]]],
     'required'=>['corrections'],
     'additionalProperties'=>false,
    ],
   ]],
  ];
 }
 static function proofreading_control(){
  $assets=__DIR__.'/../assets/';
  wp_enqueue_style('cel-draft-proofread',plugins_url('../assets/proofread.css',__FILE__),[],(string)filemtime($assets.'proofread.css'));
  wp_enqueue_script('cel-draft-proofread-anchors',plugins_url('../assets/proofread-anchors.js',__FILE__),[],(string)filemtime($assets.'proofread-anchors.js'),true);
  wp_enqueue_script('cel-draft-proofread',plugins_url('../assets/proofread.js',__FILE__),['cel-draft-proofread-anchors'],(string)filemtime($assets.'proofread.js'),true);
  ?>
  <div class="draft-proofread-toolbar">
   <button type="button" class="button draft-proofread-start" aria-controls="draft-proofread-comments" aria-expanded="false">
    <svg class="draft-chaty-logo" aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="16" height="16" style="display:inline-block;flex:none;vertical-align:-3px;margin-right:5px" fill="currentColor"><path d="M22.2819 9.8211a5.9847 5.9847 0 0 0-.5157-4.9108 6.0462 6.0462 0 0 0-6.5098-2.9A6.0651 6.0651 0 0 0 4.9807 4.1818a5.9847 5.9847 0 0 0-3.9977 2.9 6.0462 6.0462 0 0 0 .7427 7.0966 5.98 5.98 0 0 0 .511 4.9107 6.051 6.051 0 0 0 6.5146 2.9001A5.9847 5.9847 0 0 0 13.2599 24a6.0557 6.0557 0 0 0 5.7718-4.2058 5.9894 5.9894 0 0 0 3.9977-2.9001 6.0557 6.0557 0 0 0-.7475-7.0729zm-9.022 12.6081a4.4755 4.4755 0 0 1-2.8764-1.0408l.1419-.0804 4.7783-2.7582a.7948.7948 0 0 0 .3927-.6813v-6.7369l2.02 1.1686a.071.071 0 0 1 .038.052v5.5826a4.504 4.504 0 0 1-4.4945 4.4944zm-9.6607-4.1254a4.4708 4.4708 0 0 1-.5346-3.0137l.142.0852 4.783 2.7582a.7712.7712 0 0 0 .7806 0l5.8428-3.3685v2.3324a.0804.0804 0 0 1-.0332.0615L9.74 19.9502a4.4992 4.4992 0 0 1-6.1408-1.6464zM2.3408 7.8956a4.485 4.485 0 0 1 2.3655-1.9728V11.6a.7664.7664 0 0 0 .3879.6765l5.8144 3.3543-2.0201 1.1685a.0757.0757 0 0 1-.071 0l-4.8303-2.7865A4.504 4.504 0 0 1 2.3408 7.872zm16.5963 3.8558L13.1038 8.364 15.1192 7.2a.0757.0757 0 0 1 .071 0l4.8303 2.7913a4.4944 4.4944 0 0 1-.6765 8.1042v-5.6772a.79.79 0 0 0-.407-.667zm2.0107-3.0231l-.142-.0852-4.7735-2.7818a.7759.7759 0 0 0-.7854 0L9.409 9.2297V6.8974a.0662.0662 0 0 1 .0284-.0615l4.8303-2.7866a4.4992 4.4992 0 0 1 6.6802 4.66zM8.3065 12.863l-2.02-1.1638a.0804.0804 0 0 1-.038-.0567V6.0742a4.4992 4.4992 0 0 1 7.3757-3.4537l-.142.0805L8.704 5.459a.7948.7948 0 0 0-.3927.6813zm1.0976-2.3654l2.602-1.4998 2.6069 1.4998v2.9994l-2.5974 1.4997-2.6067-1.4997Z"/></svg> Relire et améliorer avec Chaty
   </button>
   <button type="button" class="button draft-proofread-reformulate" aria-controls="draft-proofread-comments" aria-expanded="false"><svg class="draft-chaty-logo" aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="16" height="16" style="display:inline-block;flex:none;vertical-align:-3px;margin-right:5px" fill="currentColor"><path d="M22.2819 9.8211a5.9847 5.9847 0 0 0-.5157-4.9108 6.0462 6.0462 0 0 0-6.5098-2.9A6.0651 6.0651 0 0 0 4.9807 4.1818a5.9847 5.9847 0 0 0-3.9977 2.9 6.0462 6.0462 0 0 0 .7427 7.0966 5.98 5.98 0 0 0 .511 4.9107 6.051 6.051 0 0 0 6.5146 2.9001A5.9847 5.9847 0 0 0 13.2599 24a6.0557 6.0557 0 0 0 5.7718-4.2058 5.9894 5.9894 0 0 0 3.9977-2.9001 6.0557 6.0557 0 0 0-.7475-7.0729zm-9.022 12.6081a4.4755 4.4755 0 0 1-2.8764-1.0408l.1419-.0804 4.7783-2.7582a.7948.7948 0 0 0 .3927-.6813v-6.7369l2.02 1.1686a.071.071 0 0 1 .038.052v5.5826a4.504 4.504 0 0 1-4.4945 4.4944zm-9.6607-4.1254a4.4708 4.4708 0 0 1-.5346-3.0137l.142.0852 4.783 2.7582a.7712.7712 0 0 0 .7806 0l5.8428-3.3685v2.3324a.0804.0804 0 0 1-.0332.0615L9.74 19.9502a4.4992 4.4992 0 0 1-6.1408-1.6464zM2.3408 7.8956a4.485 4.485 0 0 1 2.3655-1.9728V11.6a.7664.7664 0 0 0 .3879.6765l5.8144 3.3543-2.0201 1.1685a.0757.0757 0 0 1-.071 0l-4.8303-2.7865A4.504 4.504 0 0 1 2.3408 7.872zm16.5963 3.8558L13.1038 8.364 15.1192 7.2a.0757.0757 0 0 1 .071 0l4.8303 2.7913a4.4944 4.4944 0 0 1-.6765 8.1042v-5.6772a.79.79 0 0 0-.407-.667zm2.0107-3.0231l-.142-.0852-4.7735-2.7818a.7759.7759 0 0 0-.7854 0L9.409 9.2297V6.8974a.0662.0662 0 0 1 .0284-.0615l4.8303-2.7866a4.4992 4.4992 0 0 1 6.6802 4.66zM8.3065 12.863l-2.02-1.1638a.0804.0804 0 0 1-.038-.0567V6.0742a4.4992 4.4992 0 0 1 7.3757-3.4537l-.142.0805L8.704 5.459a.7948.7948 0 0 0-.3927.6813zm1.0976-2.3654l2.602-1.4998 2.6069 1.4998v2.9994l-2.5974 1.4997-2.6067-1.4997Z"/></svg> Reformule cette phrase</button>

  </div>
  <?php
 }
 static function proofreading_sidebar(){
  ?>
  <aside class="draft-proofread-comments" id="draft-proofread-comments" aria-labelledby="draft-proofread-title" hidden>
   <header class="draft-proofread-heading">
    <h2 id="draft-proofread-title">Commentaires de Chaty</h2>
    <button type="button" class="button draft-proofread-close" aria-label="Fermer les commentaires">
     <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
    </button>
   </header>
   <p class="draft-proofread-status" role="status"></p>
   <ol class="draft-proofread-list" aria-label="Corrections et reformulations proposées"></ol>
  </aside>
  <?php
 }
 static function editor($value,$key){echo '<div class="draft-writing-workspace"><div class="cel-draft-font-control"><label for="cel-draft-font">Police de rédaction</label><select id="cel-draft-font"><option value="default">Police actuelle</option><option value="agenda">Agenda</option><option value="arial">Arial</option></select><label class="draft-spell-control"><input type="checkbox" id="cel-draft-spell" checked> Correcteur français</label><div class="draft-editor-zoom" role="group" aria-label="Zoom de la page"><button type="button" class="button draft-zoom-out" title="Dézoomer" aria-label="Dézoomer">−</button><input type="range" class="draft-zoom-range" min="25" max="150" step="5" value="100" aria-label="Zoom de la page"><button type="button" class="button draft-zoom-in" title="Zoomer" aria-label="Zoomer">+</button><button type="button" class="button draft-zoom-reset" title="Revenir à 100 %">100 %</button><button type="button" class="button draft-zoom-fit" title="Adapter à la largeur de la page" aria-label="Adapter à la largeur"><span class="dashicons dashicons-editor-expand" aria-hidden="true"></span></button></div><span class="draft-export-actions" data-export-tab="'.esc_attr($key).'" data-export-nonce="'.esc_attr(wp_create_nonce('cel_draft_export')).'" data-export-url="'.esc_url(admin_url('admin-ajax.php','relative')).'"><button type="button" class="button" data-export-format="pdf"><span class="dashicons dashicons-pdf" aria-hidden="true"></span> Exporter en PDF</button></span></div><div class="draft-page-tools"><span class="dashicons dashicons-media-document" aria-hidden="true"></span><span class="draft-editor-stats"><span class="draft-page-count">1 page</span><span class="cel-wordcount" data-editor="cel_draft_'.esc_attr($key).'">0 mot</span><span class="draft-line-count">0 ligne</span>'.($key==='book'?'<span class="draft-scene-count" aria-live="polite">0 scène</span>':'').'</span><button type="button" class="button draft-page-prev" aria-label="Page précédente">‹</button><label>Page <input type="number" class="draft-page-number" min="1" value="1" aria-label="Aller à la page"></label><button type="button" class="button draft-page-next" aria-label="Page suivante">›</button><button type="button" class="button draft-page-go">Aller</button><button type="button" class="button draft-find">Rechercher dans le texte</button><button type="button" class="button draft-writing-fullscreen-toggle" title="Rédiger en plein écran" aria-label="Rédiger en plein écran" aria-pressed="false"><span class="dashicons dashicons-fullscreen-alt" aria-hidden="true"></span></button>'.($key==='audio'?'<button type="button" class="button draft-audio-tag-ai" data-nonce="'.esc_attr(wp_create_nonce('cel_draft_audio_tag')).'" title="Sélectionne un passage puis demande à Chaty une balise ElevenLabs">✨ Chaty · Trouver une balise</button><span class="draft-audio-tag-status" role="status" aria-live="polite"></span>':'').($key==='book'?'<button type="button" class="button" data-bk-scene-list><span class="dashicons dashicons-list-view" aria-hidden="true"></span> Liste des scènes</button>':'').'</div>';wp_editor($value,'cel_draft_'.$key,['textarea_name'=>$key,'media_buttons'=>false,'textarea_rows'=>18,'teeny'=>false,'quicktags'=>true,'tinymce'=>['extended_valid_elements'=>'span[class|style|id|data-scene-id]','browser_spellcheck'=>true,'contextmenu'=>false,'wordpress_adv_hidden'=>false,'toolbar1'=>'formatselect,bold,italic,bullist,numlist,blockquote,alignleft,aligncenter,alignright,link,wp_more','toolbar2'=>'strikethrough,hr,forecolor,pastetext,removeformat,charmap,outdent,indent,undo,redo,wp_help','content_style'=>'html { background:#ebe5de; } body#tinymce { width: min(794px, calc(100% - 24px)); max-width:794px; margin: 0 auto; padding: 68px 76px; box-sizing:border-box; font-size:16px; line-height:1.45; color:#302820; background: white; overflow-wrap:break-word; box-shadow:0 2px 12px #50382016; } body#tinymce .cel-book-scene-marker { color:#2563b8 !important; font-weight:700 !important; display:block !important; text-align:center !important; margin:8px 0; } body#tinymce p { margin:0 0 7px; } body#tinymce ul,body#tinymce ol { margin:0 0 7px; } @media(max-width:650px){body#tinymce{padding:24px;width:calc(100% - 12px);}}']]);echo '</div>';}
 static function classification_panel($d,$expanded=false){
  $groups=[];$filled=0;
  $taxonomyOrder=self::taxonomies();if($expanded)$taxonomyOrder=['cel_book_event'=>'Événement','cel_collection'=>'Thèmes','cel_book_season'=>'Saison','cel_book_collection'=>'Collection','cel_book_age'=>'Tranche d’âge','cel_book_month'=>'Mois'];
  foreach($taxonomyOrder as $tax=>$label){
   $terms=get_terms(['taxonomy'=>$tax,'hide_empty'=>false]);if(is_wp_error($terms))$terms=[];
   $selected=array_map('absint',(array)($d['terms'][$tax]??[]));
   $values=[];foreach($terms as $term)$values[]=['id'=>(int)$term->term_id,'name'=>$term->name];
   $valid=array_values(array_intersect($selected,array_column($values,'id')));if($valid||$tax==='cel_book_event')$filled++;
   $groups[]=[$tax,$label,$values,$valid];
  }
  echo '<details class="draft-classification"'.($expanded?' open':'').'><summary><span class="dashicons dashicons-tag" aria-hidden="true"></span><strong>Classement de l’histoire</strong><span class="draft-classification-count">'.esc_html($filled.' / '.count($groups).' rubriques renseignées').'</span><span class="dashicons dashicons-arrow-down-alt2 draft-classification-arrow" aria-hidden="true"></span></summary><input type="hidden" name="draft_classification_present" value="1"><div class="draft-classification-grid">';
  foreach($groups as [$tax,$label,$values,$selected]){
   echo '<fieldset class="draft-tax-picker" data-tax="'.esc_attr($tax).'" data-label="'.esc_attr($label).'" data-nonce="'.esc_attr(wp_create_nonce('cel_draft_term')).'" data-options="'.esc_attr(wp_json_encode($values)).'"><legend>'.esc_html($label).'</legend><div class="draft-tax-selected">';
   foreach($values as $term)if(in_array($term['id'],$selected,true))echo '<span class="draft-tax-token"><input type="hidden" name="terms['.esc_attr($tax).'][]" value="'.esc_attr($term['id']).'"><span>'.esc_html($term['name']).'</span><button type="button" class="draft-tax-remove" aria-label="'.esc_attr('Retirer '.$term['name']).'">×</button></span>';
   if($tax==='cel_book_event')echo '<span class="draft-event-none">Aucun</span>';
   echo '</div><div class="draft-tax-search-wrap"><input type="search" class="draft-tax-query" placeholder="'.($tax==='cel_book_event'&&!$selected?'Aucun':'Rechercher ou ajouter…').'" autocomplete="off" aria-label="'.esc_attr($label).'"><div class="draft-tax-results" hidden></div></div><span class="draft-tax-message" role="status"></span></fieldset>';
  }
  echo '</div></details><dialog class="draft-classification-dialog"><h2>Classement à compléter</h2><p>Il manque encore : <strong class="draft-missing-labels"></strong>.</p><p>Tu peux compléter ces informations maintenant ou enregistrer ton histoire sans les renseigner.</p><div class="draft-dialog-actions"><button type="button" class="button draft-save-anyway">Enregistrer quand même</button><button type="button" class="button button-primary draft-complete-classification">Compléter le classement</button></div></dialog>';
 }
 static function render(){
  if(!current_user_can('manage_options'))return;
  $activityView=($_GET['page']??'')===self::ACTIVITY_SLUG;$characterView=($_GET['page']??'')===self::CHARACTER_SLUG;
  $id=$activityView?0:absint($_GET['id']??0);$p=$id?self::get($id):null;
  $tabs=['original'=>'Texte original','audio'=>'Adaptation audio','book'=>'Adaptation livre','illustrations'=>'Illustrations','activities'=>'Activités liées','progress'=>'Relecteurs / Relectrices'];
  $tab=sanitize_key($_GET['tab']??'original');if(!isset($tabs[$tab]))$tab='original';
  $embedded=$activityView&&!empty($_GET['activity_modal']);
  echo '<div class="wrap cel-drafts'.($embedded?' draft-embedded-activity':'').'">';
  $workshopNotice=sanitize_key($_GET['workshop_notice']??'');if(in_array($workshopNotice,['trash','restore','detach'],true))echo '<div class="notice notice-success inline"><p>'.esc_html(['trash'=>'Contenu placé dans la corbeille.','restore'=>'Contenu restauré.','detach'=>'Activité dissociée et conservée dans Mes activités.'][$workshopNotice]).'</p></div>';
  echo '<style>.cel-drafts{max-width:1280px}.cel-drafts h1{color:#8e4a20}.cel-drafts .draft-panel{background:white;border:1px solid #e6ddd3;border-radius:12px;padding:20px;margin-top:18px}.cel-drafts .draft-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px}.cel-drafts .draft-panel textarea:not(.wp-editor-area){width:100%;min-height:80px}.cel-drafts .draft-panel input[type=text]{width:100%}.cel-drafts .page-row{border:1px solid #e6ddd3;padding:12px;border-radius:8px;margin:12px 0}.cel-drafts .spread{display:grid;grid-template-columns:1fr 1fr;gap:2px;background:#d9d3ca;padding:8px;margin-top:8px}.cel-drafts .spread>div{background:white;padding:14px;min-height:150px;overflow-wrap:anywhere;white-space:pre-wrap}.cel-drafts .spread img{max-width:100%;height:auto}.cel-drafts .single{grid-template-columns:1fr}.cel-drafts .button-primary{background:#a85722;border-color:#a85722}@media(max-width:782px){.cel-drafts .spread{grid-template-columns:1fr}}
.cel-drafts{--ink:#46362c;--accent:#a85722;--line:#eadfd3;--paper:#fffdfa;max-width:1320px;padding:8px 0 36px;color:var(--ink);font-size:14px}
.cel-drafts .draft-hero{display:flex;align-items:center;justify-content:space-between;gap:24px;padding:26px 30px;background:linear-gradient(115deg,#fff7eb,#f5e3d1);border:1px solid #e8d5c1;border-radius:20px;margin:12px 0 22px}
.cel-drafts .draft-hero h1{font-size:30px;font-weight:650;line-height:1.2;padding:0;margin:6px 0 8px;letter-spacing:-.7px;color:#75421f}
.cel-drafts .draft-eyebrow{font-size:10px;font-weight:700;letter-spacing:2px;color:#a66a3d}
.cel-drafts .draft-hero p{margin:0;color:#786354;font-size:14px}.cel-drafts .draft-hero .dashicons{font-size:50px;width:50px;height:50px;color:#bc7947;margin-right:8px}
.cel-drafts .draft-panel{border-color:var(--line);border-radius:18px;padding:28px;box-shadow:0 4px 20px #6b432008;background:#fff;margin-top:18px}
.cel-drafts .draft-grid{grid-template-columns:repeat(auto-fill,minmax(min(290px,100%),1fr));gap:18px;margin:20px 0}
.cel-drafts .draft-grid .draft-panel{margin:0;display:flex;flex-direction:column;gap:9px;min-height:180px;padding:22px;border-top:3px solid #e8ae79;transition:box-shadow .16s,transform .16s}
.cel-drafts .draft-grid .draft-panel:hover{box-shadow:0 8px 24px #75421f12;transform:translateY(-2px)}
.cel-drafts .draft-grid h2{margin:0;font-size:20px;line-height:1.35}.cel-drafts .draft-grid h2 a{color:#75421f;text-decoration:none}.cel-drafts .draft-grid h2 a:hover{text-decoration:underline}
.cel-drafts .draft-grid p{margin:0;line-height:1.65;color:#65584e}.cel-drafts .draft-grid .draft-date{margin-top:auto;padding-top:12px;font-size:12px;color:#786f65;border-top:1px solid #f0e8df}
.cel-drafts .draft-status{display:inline-flex;align-self:flex-start;border-radius:99px;background:#f3eee6;color:#745c44;padding:5px 11px;font-size:12px;font-weight:600;line-height:1.4}
.cel-drafts .draft-status[data-status=production],.cel-drafts .draft-status[data-status=writing]{background:#fff0dd;color:#9a501d}.cel-drafts .draft-status[data-status=ready],.cel-drafts .draft-status[data-status=published]{background:#e8f3e8;color:#35623c}.cel-drafts .draft-status[data-status=review]{background:#f1eafa;color:#704d8c}
.cel-drafts .draft-list-tools{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin:20px 0}
.cel-drafts .draft-filters{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.cel-drafts{max-width:none}
.cel-drafts .draft-card-link{color:inherit;text-decoration:none;cursor:pointer;box-sizing:border-box;min-width:0}
.cel-drafts .draft-card-link h2{color:#75421f}.cel-drafts .draft-card-link:hover h2{text-decoration:underline;text-underline-offset:3px}
.cel-drafts .draft-card-link:focus-visible{outline:2px solid #a85722;outline-offset:3px}
.cel-drafts .draft-card-link .draft-date{display:flex;align-items:center;justify-content:space-between;gap:8px}
.cel-drafts .draft-card-classification{display:flex;flex-direction:column;gap:8px;margin:6px 0 10px;padding-top:12px;border-top:1px solid #f0e8df}
.cel-drafts .draft-card-tax{display:flex;gap:8px;align-items:flex-start;font-size:12px;line-height:1.55}
.cel-drafts .draft-tax-label{display:flex;gap:5px;align-items:center;flex:0 0 88px;color:#786354;font-weight:600}
.cel-drafts .draft-tax-label .dashicons{font-size:15px;width:15px;height:15px;color:#a86a3c}
.cel-drafts .draft-tax-values{display:flex;flex-wrap:wrap;gap:4px;min-width:0}
.cel-drafts .draft-tax-chip{display:inline-block;padding:3px 8px;border-radius:20px;background:#f4eadc;color:#794c29;overflow-wrap:anywhere}
.cel-drafts [data-kind=event] .draft-tax-chip{background:#fce8d7;color:#9a501d}
.cel-drafts [data-kind=season] .draft-tax-chip{background:#e8f1e7;color:#416546}
.cel-drafts .draft-tax-empty{font-style:italic;color:#82766b}
.cel-drafts .draft-grid.draft-activity-grid-cards{grid-template-columns:repeat(auto-fill,minmax(min(255px,100%),1fr));gap:16px;align-items:start}.cel-drafts .draft-grid .draft-activity-square{aspect-ratio:1/1;min-height:0;padding:16px;gap:7px;overflow:hidden}.cel-drafts .draft-activity-card-top{display:flex;align-items:flex-start;justify-content:space-between;gap:8px;min-width:0}.cel-drafts .draft-grid .draft-activity-card-top h2{font-size:17px;line-height:1.3;min-width:0;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;overflow-wrap:anywhere}.cel-drafts .draft-activity-card-top .draft-format-icon{flex:none;display:inline-flex;align-items:center;justify-content:center;gap:4px;width:auto;height:28px;padding:0 7px;white-space:nowrap}.cel-drafts .draft-activity-card-top .draft-format-icon small{font-weight:700;font-size:12px}.cel-drafts .draft-activity-card-top .dashicons{font-size:16px;width:16px;height:16px}.cel-drafts .draft-activity-square .draft-status{font-size:11px;padding:4px 8px;max-width:100%;box-sizing:border-box}.cel-drafts .draft-activity-card-type{color:#a85722;font-size:12px;font-weight:600}.cel-drafts .draft-activity-square .draft-excerpt{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;font-size:12px;line-height:1.4}.cel-drafts .draft-activity-card-origin{display:flex;align-items:center;gap:8px;background:#f3eee7;border:1px solid #e8dfd3;border-radius:9px;padding:8px;margin-top:auto;min-width:0;color:#786354}.cel-drafts .draft-activity-card-origin[data-linked="true"]{background:#edf4e9;border-color:#dbe7d8;color:#416546}.cel-drafts .draft-activity-card-origin>.dashicons{flex:none;font-size:20px;width:20px;height:20px}.cel-drafts .draft-activity-card-origin>div{min-width:0;flex:1}.cel-drafts .draft-activity-card-origin small{display:block;font-size:10px;line-height:1.2}.cel-drafts .draft-activity-card-origin strong{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;font-size:12px;line-height:1.3;overflow-wrap:anywhere}.cel-drafts .draft-activity-square .draft-date{margin-top:0;padding-top:7px;font-size:10px}.cel-drafts .draft-grid:has(.draft-fold-card){align-items:start}.cel-drafts .draft-grid .draft-fold-card{min-height:0;padding:16px;gap:8px}.cel-drafts .draft-fold-main{display:flex;flex-direction:column;gap:8px;flex:1;min-height:0}.cel-drafts .draft-card-top-terms{display:flex;gap:4px;flex-wrap:wrap;font-size:11px;line-height:1.2}.cel-drafts .draft-card-top-terms .draft-tax-chip{padding:3px 7px}.cel-drafts .draft-card-more{border-top:1px solid #f0e8df;padding-top:6px;color:#786354;font-size:12px}.cel-drafts .draft-card-more summary{cursor:pointer;color:#75421f;font-weight:600}.cel-drafts .draft-card-more[open] summary{margin-bottom:8px}.cel-drafts .draft-fold-card .draft-date{display:flex;justify-content:space-between;align-items:center;text-decoration:none}.cel-drafts .draft-grid .draft-activity-square:has(.draft-card-more[open]){aspect-ratio:auto;overflow:visible}.cel-drafts .draft-activity-square .draft-card-more[open] .draft-excerpt{-webkit-line-clamp:unset}.cel-drafts .draft-activity-square .draft-card-top-terms{max-height:42px;overflow:hidden}.cel-drafts .draft-activity-square .draft-activity-card-origin{margin-top:auto}.cel-drafts .draft-activity-origin{display:inline-flex;align-self:flex-start;align-items:center;gap:5px;font-size:12px;padding:4px 8px;border-radius:6px;color:#75421f;background:#f8ebd9}.cel-drafts .draft-activity-origin[data-linked="false"]{background:#eee9e2;color:#6b6259}.cel-drafts .draft-activity-origin[data-linked="true"]{background:#e8f1e7;color:#416546}.cel-drafts .draft-activity-story-names{font-size:12px;color:#66584b;overflow-wrap:anywhere}.cel-drafts .draft-independent-form .draft-act-edit{display:block!important}.cel-drafts .draft-independent-form .draft-act-settings,.cel-drafts .draft-independent-form .draft-act-close{display:none!important}.cel-drafts .draft-independent-form .draft-savebar{position:static}.cel-drafts .draft-list-tools{align-items:flex-end}.cel-drafts .draft-filters{align-items:flex-end}
.cel-drafts .draft-filter-field{display:flex;flex-direction:column;gap:5px;font-weight:600;font-size:12px;color:#75675b}
.cel-drafts .draft-filter-field select{font-weight:400;min-width:145px;max-width:230px}
.cel-drafts .draft-reset{align-self:center;font-size:12px;color:#8e4a20}
@media(max-width:782px){.cel-drafts .draft-filter-field{flex:1 1 140px}.cel-drafts .draft-filter-field select{max-width:100%;width:100%;min-width:0}}

.cel-drafts .button,.cel-drafts select{border-radius:8px;min-height:36px;border-color:#d9cabb;color:#68472e;padding:4px 12px}
.cel-drafts .button-primary{background:var(--accent);border-color:var(--accent);color:white;min-height:39px;padding:5px 18px;font-weight:600}
.cel-drafts .button-primary:hover,.cel-drafts .button-primary:focus{background:#87421b;border-color:#87421b;color:white}
.cel-drafts .draft-back{display:inline-flex;gap:6px;align-items:center;color:#8e4a20;text-decoration:none;font-weight:600}
.cel-drafts :is(.nav-tab,.draft-subtab,.cel-form-tab,[role=tab],.draft-main-nav .nav-tab,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-activity-origin-tabs a,.draft-activity-type-tabs a,.draft-activity-type-tabs button,.draft-activity-editor-tabs button,.draft-character-subtabs button),.cel-drafts :is(.draft-story-phase-tabs,.draft-story-format-tabs,.draft-activity-origin-tabs) a:is(.is-active,[aria-current=page]),.cel-drafts nav.draft-main-nav .nav-tab.nav-tab-active{font-weight:600!important}
.cel-drafts .nav-tab-wrapper{display:flex;flex-wrap:wrap;gap:6px;border:0;padding:7px;background:#eae2d9;border-radius:13px;margin:16px 0}
.cel-drafts .nav-tab{float:none;margin:0;padding:11px 16px;border:0;background:transparent;color:#66594d;font-size:13px;font-weight:600;border-radius:8px;line-height:1.4}
.cel-drafts .nav-tab:hover{background:#f8f2eb;color:#75421f}.cel-drafts .nav-tab-active,.cel-drafts .nav-tab-active:hover{background:white;color:#984b1e;box-shadow:0 2px 6px #6b432012}
.cel-drafts .draft-heading.draft-activities-icons-only{display:block;margin-bottom:8px}.cel-drafts .draft-activities-icons-only .draft-title-field>label,.cel-drafts .draft-activities-icons-only #cel-draft-title,.cel-drafts .draft-activities-icons-only .draft-quick-play,.cel-drafts .draft-activities-icons-only .draft-title-next{display:none!important}.cel-drafts .draft-activities-icons-only .draft-title-with-play{justify-content:flex-end;flex-wrap:wrap}.cel-drafts .draft-heading{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:end;gap:22px;margin-bottom:24px}
.cel-drafts .draft-heading label{font-size:12px;font-weight:600;color:#75675b;display:block;margin-bottom:6px}
.cel-drafts .draft-title-field input[type=text]{font-size:25px;line-height:1.4;font-weight:600;border:0;border-bottom:1px solid #e9ded3;box-shadow:none;padding:7px 3px;color:#493327;border-radius:0;background:transparent}
.cel-drafts .draft-title-field input[type=text]:focus{border-bottom-color:#b86c32;box-shadow:0 1px 0 #b86c32}
.cel-drafts .draft-progress-field p{margin:0}.cel-drafts .draft-group-heading-actions{display:inline-flex;align-items:center;gap:8px;flex-wrap:wrap;justify-content:flex-end}.cel-drafts .draft-audio-steps-open{display:inline-flex;align-items:center;gap:4px;font-size:12px;line-height:24px;min-height:26px;color:#75421f;border-color:#e1d5c7;background:#fff}.cel-drafts .draft-audio-steps-open .dashicons{width:15px;height:15px;font-size:15px}.cel-drafts .draft-audio-steps-dialog{width:min(720px,90vw);max-height:85vh;overflow:auto;box-sizing:border-box;background:#fff;border:1px solid #e8dfd3;border-radius:16px;padding:20px;color:#75421f}.cel-drafts .draft-audio-steps-dialog::backdrop{background:#30282066}.cel-drafts .draft-audio-steps-list{display:grid;gap:5px;margin:12px 0}.cel-drafts .draft-audio-step-edit{display:flex;align-items:center;gap:6px;padding:5px 7px;background:#faf5ee;border:1px solid #e8dfd3;border-radius:7px}.cel-drafts .draft-audio-step-edit input{flex:1;min-width:0;width:auto!important;font-size:13px}.cel-drafts .draft-audio-step-handle{cursor:grab;color:#9b846c;padding:4px;touch-action:none}.cel-drafts .draft-audio-step-edit.is-dragging{opacity:.5}.cel-drafts .draft-audio-step-edit .button{min-height:28px;padding:0 6px}.cel-drafts .draft-audio-step-edit .draft-step-position{font-size:11px;color:#786354;min-width:16px;text-align:right}.cel-drafts .draft-panel.draft-audio-panel{background:transparent;border:0;box-shadow:none;padding:0;margin-top:12px}.cel-drafts .draft-audio-panel>form{display:flow-root;position:relative}.cel-drafts .draft-audio-panel .draft-audio-activation{margin:0 0 14px;padding:12px 20px;background:#fff;border:1px solid #e6ddd3;border-radius:12px;box-shadow:0 2px 8px #56381906}.cel-drafts .draft-audio-panel .draft-audio-activation label{display:inline-flex;align-items:center;gap:8px;color:#75421f}.cel-drafts .draft-audio-panel .draft-audio-activation input[type=checkbox]{margin:0}.cel-drafts .draft-audio-header{margin-bottom:18px}.cel-drafts .draft-audio-progress{min-width:0;margin:0;padding:0;border:0}.cel-drafts .draft-audio-progress:disabled{opacity:.55}.cel-drafts .draft-audio-progress .draft-workflow-top,.cel-drafts .draft-audio-progress .draft-workflow-meter,.cel-drafts .draft-audio-progress .draft-group-meter{display:none!important}.cel-drafts .draft-audio-progress .draft-workflow-grid{display:grid;grid-template-columns:1fr;gap:6px}.cel-drafts .draft-audio-progress .draft-workflow-group{padding:8px;border-radius:8px}.cel-drafts .draft-audio-progress.draft-local-workflow .draft-workflow-group[open]{display:flex;flex-direction:column;gap:4px;padding:8px}.cel-drafts .draft-audio-progress.draft-local-workflow .draft-workflow-row{display:flex;flex-wrap:nowrap;align-items:center;justify-content:space-between;width:100%;box-sizing:border-box;padding:4px 8px!important;gap:8px;margin:0;background:#fff;border:1px solid #e8dfd3;border-radius:7px}.cel-drafts .draft-audio-progress .draft-workflow-row>span:first-child{flex:1;min-width:0}.cel-drafts .draft-audio-progress .draft-workflow-row select{flex:0 0 110px;width:110px;margin:0 0 0 auto}.cel-drafts .draft-audio-progress .draft-workflow-row[hidden]{display:none!important}.cel-drafts .draft-audio-progress.draft-local-workflow .draft-workflow-row[data-future=true]{background:#f2f2f2!important;border-color:#e2e2e2!important}.cel-drafts .draft-audio-progress .draft-workflow-row[data-future=true]>span:first-child{color:#777}.cel-drafts .draft-audio-progress .draft-workflow-row[data-future=true]>span:first-child:before{display:inline-block}.cel-drafts .draft-audio-pct{font-size:22px;color:#a85722}.cel-drafts .draft-audio-pct[data-complete=true]{color:#2f6a3b}.cel-drafts .draft-audio-next{padding:7px 10px;background:rgba(233,137,50,.4);border-radius:8px;font-size:12px;margin-bottom:8px;color:#75421f}.cel-drafts .draft-audio-next[data-complete=true]{background:#e5f5e8;color:#2f6a3b}.cel-drafts .draft-audio-progress .draft-editorial-toolbar{margin:8px 0}.cel-drafts .draft-card-classification .draft-tax-chip{display:inline-flex;align-items:center;gap:6px;padding:4px 9px;border-radius:12px;border:1px solid #e0d8cf;font-size:12px;font-weight:600}.cel-drafts .draft-card-classification .draft-tax-chip .draft-tax-emoji{font-size:18px}.cel-drafts :is(.draft-tax-chip,.draft-tax-token)[data-tone=winter]{background:#e8f4fc!important;color:#285d7e!important;border-color:#c3dfef!important}.cel-drafts :is(.draft-tax-chip,.draft-tax-token)[data-tone=autumn]{background:#fff0df!important;color:#8b451d!important;border-color:#f0d2b2!important}.cel-drafts :is(.draft-tax-chip,.draft-tax-token)[data-tone=nature]{background:#edf6e7!important;color:#426438!important;border-color:#cee4c5!important}.cel-drafts :is(.draft-tax-chip,.draft-tax-token)[data-tone=family]{background:#fcebf0!important;color:#8b4762!important;border-color:#efcbd9!important}.cel-drafts :is(.draft-tax-chip,.draft-tax-token)[data-tone=sun]{background:#fff6d8!important;color:#805a17!important;border-color:#eedda6!important}.cel-drafts :is(.draft-tax-chip,.draft-tax-token)[data-tone=theme]{background:#f1eafb!important;color:#654a86!important;border-color:#ddd0ee!important}.cel-drafts .draft-status[data-status=adaptation_ready]{background:#E7D9C9!important;color:#75421F!important}.cel-drafts .draft-status[data-status=adaptation_ready]:before{content:"★ ";color:#d39b00}.cel-drafts .draft-stable-header .draft-writing-next-actions{background:#E7D9C9;color:#75421F}.cel-drafts .draft-format-icon[data-tone=gold],.cel-drafts .draft-writing-next-actions{background:#E7D9C9;color:#75421F}.cel-drafts .draft-writing-next-actions .dashicons-star-filled{color:#d39b00}.cel-drafts .draft-card-status[data-status=adaptation_ready],.cel-drafts [data-status=adaptation_ready]{background:#E7D9C9;color:#75421F}.cel-drafts .draft-identity-summary-head{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:8px;color:#666;font-size:12px}.cel-drafts .draft-identity-summary-head .button{display:inline-flex;align-items:center;gap:5px;font-size:12px}.cel-drafts .draft-identity-summary-head .dashicons{font-size:15px;width:15px;height:15px}.cel-drafts .draft-writing-tags{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px 12px}.cel-drafts .draft-tag-group{display:grid;align-content:start;gap:5px;min-width:0}.cel-drafts .draft-tag-group>strong{font-size:11px;color:#777}.cel-drafts .draft-tag-values{display:flex;flex-wrap:wrap;gap:4px}.cel-drafts .draft-tag-empty{font-size:12px;color:#888}.cel-drafts .draft-identity-dialog{width:min(760px,88vw);max-height:85vh;overflow:auto;box-sizing:border-box;border:1px solid #e8dfd3;border-radius:16px;background:white;padding:22px;color:#75421f}.cel-drafts .draft-identity-dialog::backdrop{background:#30282066}.cel-drafts .draft-identity-dialog-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px}.cel-drafts .draft-identity-dialog-head h2{margin:0}.cel-drafts .draft-identity-dialog .draft-dialog-actions{align-items:center}.cel-drafts .draft-identity-dialog .draft-dialog-actions small{margin-right:auto}.cel-drafts .dashicons-headphones:before{content:"";display:inline-block;width:1em;height:1em;background:currentColor;mask:url("data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 24 24%27 fill=%27none%27 stroke=%27black%27 stroke-width=%272%27%3E%3Cpath d=%27M3 14v-3a9 9 0 0 1 18 0v3%27/%3E%3Crect x=%273%27 y=%2712%27 width=%275%27 height=%278%27 rx=%272%27/%3E%3Crect x=%2716%27 y=%2712%27 width=%275%27 height=%278%27 rx=%272%27/%3E%3C/svg%3E") center/contain no-repeat;vertical-align:middle}@media(max-width:650px){.cel-drafts .draft-writing-tags{grid-template-columns:repeat(2,minmax(0,1fr))}}.cel-drafts .draft-stable-header.is-writing{border-bottom:1px solid #e6ddd3;border-radius:18px}.cel-drafts .draft-stable-header.is-writing .draft-heading{grid-template-columns:minmax(0,1fr) minmax(0,1fr);align-items:start;gap:26px}.cel-drafts .draft-stable-header [hidden]{display:none!important}.cel-drafts .draft-writing-identity{display:grid;gap:7px;margin-top:12px}.cel-drafts .draft-writing-identity label{font-size:12px;color:#786354;font-weight:600}.cel-drafts .draft-writing-identity textarea{width:100%;min-height:72px;resize:vertical;border:1px solid #e6ddd3;border-radius:8px;padding:8px 10px}.cel-drafts .draft-writing-tags{display:flex;flex-wrap:wrap;gap:6px;margin-top:4px}.cel-drafts .draft-stable-header #draft-writing-inline{margin:0;min-width:0}.cel-drafts .draft-writing-progress-head{display:flex;justify-content:space-between;align-items:center;color:#75421f;margin-bottom:8px;font-size:13px}.cel-drafts .draft-original-pct{font-size:22px;color:#a85722}.cel-drafts .draft-original-pct[data-complete=true]{color:#2f6a3b}.cel-drafts .draft-stable-header #draft-writing-inline .draft-workflow-group[open]{display:flex;flex-direction:column;gap:4px;padding:8px}.cel-drafts .draft-stable-header #draft-writing-inline .draft-workflow-row{flex:0 1 auto;display:flex;flex-wrap:nowrap;width:100%;padding:4px 8px!important}.cel-drafts .draft-writing-next-actions{margin-top:8px;padding:8px 10px;border-radius:8px;background:#e5f5e8;color:#2f6a3b;font-size:12px;display:grid;gap:7px}.cel-drafts .draft-writing-next-actions>div{display:flex;align-items:center;flex-wrap:wrap;gap:6px}.cel-drafts .draft-writing-next-actions .button,.cel-drafts .draft-writing-next-actions .button:visited{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:34px;padding:5px 12px;line-height:1.3;font-size:12px;font-weight:600;background:#fffdf5!important;color:#75421f!important;border:1px solid #e1cc91!important;border-radius:7px;box-shadow:none}.cel-drafts .draft-writing-next-actions .button:hover,.cel-drafts .draft-writing-next-actions .button:active{background:#ffebaa!important;color:#75421f!important;border-color:#c49c38!important}.cel-drafts .draft-writing-next-actions .button:focus-visible{outline:2px solid #75421F;outline-offset:2px;box-shadow:none!important}.cel-drafts .draft-writing-next-actions .button :is(svg,.dashicons){display:block;flex:0 0 17px;width:17px;height:17px;font-size:17px;line-height:17px;margin:0;padding:0;color:inherit!important}.cel-drafts .draft-writing-next-actions .dashicons{font-size:15px;width:15px;height:15px;vertical-align:middle}.cel-drafts .draft-title-track[data-tone=green]{background:#e5f5e8;border-radius:8px}.cel-drafts .draft-stable-header.is-writing+.draft-subpanel{border:0}@media(max-width:850px){.cel-drafts .draft-stable-header.is-writing .draft-heading{grid-template-columns:1fr;gap:14px}}.cel-drafts .draft-stable-header{background:#fff;border:1px solid #e6ddd3;border-bottom:0;border-radius:18px 18px 0 0;padding:28px 28px 12px}.cel-drafts .draft-stable-header .draft-adaptation-nav{margin:0 0 16px;padding:6px;background:#eee7dd;border-radius:10px}.cel-drafts .draft-stable-header .draft-heading{margin:0}@media(max-width:782px){.cel-drafts .draft-stable-header{padding:16px 16px 12px}}.cel-drafts .draft-writing-workspace{background:#fff;border:1px solid #e6ddd3;border-radius:18px;margin:18px 0 0;padding:20px 24px 24px;box-shadow:0 4px 20px #6b432008}.cel-drafts .draft-panel:has(>form #draft-writing-inline){background:transparent;border:0;box-shadow:none;padding:0}.cel-drafts .draft-panel:has(>form #draft-writing-inline)>form{display:flow-root}.cel-drafts .draft-panel:has(>form #draft-writing-inline)>form{position:relative}.cel-drafts .draft-panel:has(>form #draft-writing-inline) .draft-subpanel:not([hidden]){position:relative;background:#fff;padding:0 28px 24px;border:1px solid #e6ddd3;border-top:0;border-radius:0 0 18px 18px}.cel-drafts .draft-panel:has(>form #draft-writing-inline) #draft-section-text:not([hidden]){background:transparent;padding:0;border:0}.cel-drafts #draft-section-text:not([hidden])>.draft-writing-inline{margin:0;padding:8px 28px 20px;background:#fff;border:1px solid #e6ddd3;border-top:0;border-radius:0 0 18px 18px}.cel-drafts .draft-panel:has(>form #draft-writing-inline) .draft-savebar{margin:16px 0 0 auto}@media(max-width:782px){.cel-drafts .draft-panel:has(>form #draft-writing-inline) .draft-subpanel:not([hidden]),.cel-drafts #draft-section-text:not([hidden])>.draft-writing-inline{padding-left:16px;padding-right:16px}}.cel-drafts .draft-writing-workspace .cel-draft-font-control[hidden]{display:none!important}.cel-drafts .draft-inline-editor-options{display:inline-flex!important;align-items:center;gap:6px;padding:0 6px;vertical-align:middle;border-left:1px solid #ded5cb;box-sizing:border-box;flex:0 0 auto;min-height:26px}.cel-drafts .draft-writing-workspace .mce-toolbar-grp{display:flex;align-items:center;flex-wrap:wrap}.cel-drafts .draft-writing-workspace .mce-toolbar-grp>.mce-container-body{flex:1 1 100%;min-width:0}.cel-drafts .draft-writing-workspace .mce-toolbar-grp .mce-toolbar{display:block!important}.cel-drafts .draft-writing-workspace .mce-toolbar-grp .mce-toolbar>.mce-container-body{display:flex;flex-wrap:wrap;align-items:center;gap:0;min-height:28px}.cel-drafts .draft-writing-workspace .mce-toolbar-grp .mce-toolbar{padding:0!important;margin:0!important}.cel-drafts .draft-writing-workspace .mce-toolbar-grp .mce-btn button{padding:2px 4px;line-height:20px}.cel-drafts .draft-writing-workspace .mce-toolbar-grp .mce-btn-group{margin:0 2px}.cel-drafts .draft-writing-workspace .mce-toolbar-grp .mce-btn-group>div{display:flex;align-items:center;flex-wrap:wrap}.cel-drafts .draft-writing-workspace .mce-toolbar-grp .draft-inline-editor-options{margin-left:auto}.cel-drafts .draft-inline-editor-options select{font-size:12px;min-height:26px;height:26px;line-height:24px;padding:0 23px 0 7px;max-width:130px;border-radius:5px}.cel-drafts .draft-inline-editor-options .draft-spell-control{white-space:nowrap;margin:0;gap:4px}.cel-drafts .draft-inline-editor-options .draft-spell-control{font-size:12px;color:#725e4d}.cel-drafts .draft-writing-workspace .draft-page-tools{max-width:1000px}.cel-drafts .draft-writing-workspace .draft-export-actions{margin-left:0}.cel-drafts .draft-writing-workspace .draft-page-tools .draft-export-actions .button{padding:0 6px}@media(max-width:782px){.cel-drafts .draft-writing-workspace{margin-left:0;margin-right:0;padding:12px 10px}}.cel-drafts .draft-workflow-row:has(select[data-status="todo"]):not([hidden]),.cel-drafts .draft-workflow-row:has(select[data-status="correction"]):not([hidden]){background:#fbe9e7;border-radius:7px;outline:none;border-color:#efd0cc}.cel-drafts .draft-workflow-row:has(select[data-status="todo"])>span:first-child:before,.cel-drafts .draft-workflow-row:has(select[data-status="correction"])>span:first-child:before{content:"➜";color:#c44545;font-size:16px;margin-right:8px;display:inline-block}.cel-drafts .draft-local-workflow .draft-workflow-row,.cel-drafts .draft-writing-inline .draft-workflow-row{padding:4px 10px!important;box-sizing:border-box;gap:8px}.cel-drafts .draft-workflow-row>span:first-child{min-width:0;white-space:normal;overflow:visible;text-overflow:clip;overflow-wrap:anywhere;line-height:1.45;flex:1}.cel-drafts .draft-workflow-row select{flex-shrink:0}.cel-drafts .draft-writing-inline{margin:10px 0 14px}.cel-drafts .draft-writing-inline .draft-workflow-top{display:none}.cel-drafts .draft-writing-inline .draft-workflow-group[open]{display:flex;flex-wrap:wrap;gap:8px;padding:10px}.cel-drafts .draft-writing-inline .draft-workflow-group summary{width:100%}.cel-drafts .draft-writing-inline .draft-group-meter{display:none}.cel-drafts .draft-writing-inline .draft-workflow-row{flex:1 1 200px;min-width:0;display:flex;flex-wrap:wrap;gap:6px;border:1px solid #e8dfd3;border-radius:7px;padding:8px;background:white}.cel-drafts .draft-writing-inline .draft-workflow-row select{min-height:28px;height:28px}.cel-drafts #draft-writing-progress-host .draft-workflow-top{display:flex}.cel-drafts nav.draft-main-nav.nav-tab-wrapper{display:flex;align-items:center;flex-wrap:wrap;gap:4px;padding:7px;background:#75421f;border:0;border-radius:10px;margin-bottom:12px}.cel-drafts nav.draft-main-nav .nav-tab{display:inline-flex;align-items:center;gap:7px;color:#fff4e8;background:transparent;border:0;border-radius:7px;margin:0;padding:10px 12px;font-size:13px;font-weight:500;line-height:1.4;white-space:nowrap;box-shadow:none}.cel-drafts nav.draft-main-nav .nav-tab .dashicons{font-size:17px;width:17px;height:17px;line-height:17px}.cel-drafts nav.draft-main-nav .nav-tab:hover{background:#90582f;color:white}.cel-drafts nav.draft-main-nav .nav-tab.nav-tab-active{background:#fffaf3;color:#75421f;font-weight:600}.cel-drafts nav.draft-main-nav .nav-tab:focus-visible{outline:2px solid #f5c48e;outline-offset:2px}@media(max-width:700px){.cel-drafts nav.draft-main-nav.nav-tab-wrapper{flex-wrap:nowrap;overflow-x:auto}.cel-drafts nav.draft-main-nav .nav-tab{flex:none}}
.cel-drafts .draft-identity-panel .draft-classification{border:0;background:transparent;margin:0;padding:0}.cel-drafts .draft-identity-panel .draft-classification>summary{display:none}.cel-drafts .draft-identity-panel .draft-classification-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:18px 22px;padding:12px 0 18px}.cel-drafts .draft-identity-panel .draft-tax-picker legend{font-size:14px;color:#4f4137;margin-bottom:8px}.cel-drafts .draft-identity-panel .draft-tax-query{border-radius:24px;min-height:44px;padding:8px 18px;background:#fff;border:1px solid #ded5cb;width:100%;font-size:14px}.cel-drafts .draft-identity-panel .draft-tax-selected:empty{display:none}.cel-drafts .draft-identity-panel .draft-event-none{display:none}.cel-drafts .draft-identity-panel .draft-format-choice{margin-top:0;border:0;border-top:1px solid #e8dfd3;border-radius:0;padding:16px 0}.cel-drafts .draft-identity-panel .draft-tax-selected:has(.draft-tax-token){margin-bottom:6px}@media(max-width:650px){.cel-drafts .draft-identity-panel .draft-classification-grid{grid-template-columns:1fr}}.cel-drafts .draft-title-tracking{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.cel-drafts .draft-title-track{max-width:230px;padding:6px 10px;border-left:3px solid #e98932;display:grid;gap:4px}.cel-drafts .draft-title-track small{font-size:11px;color:#786354}.cel-drafts .draft-title-track .dashicons{font-size:14px;width:14px;height:14px}.cel-drafts .draft-title-track strong{font-size:12px;color:#75421f}.cel-drafts .draft-title-track[data-tone=orange]{background:rgba(233,137,50,.4);border-radius:8px}.cel-drafts .draft-title-track[data-tone=green]{border-color:#42965b}.cel-drafts .draft-title-track[data-tone=gray]{border-color:#c5bfb9}.cel-drafts .draft-title-next{min-width:180px;max-width:320px;display:grid;gap:4px;padding:8px 12px;border-left:3px solid #e98932;align-self:center;background:rgba(233,137,50,.4);border-radius:8px}.cel-drafts .draft-title-next small{color:#786354;font-size:11px}.cel-drafts .draft-title-next strong{color:#75421f;font-size:13px}.cel-drafts .draft-format-choice{display:flex;align-items:center;gap:16px;flex-wrap:wrap;padding:12px;border:1px solid #e8dfd3;border-radius:8px;margin-top:12px}.cel-drafts .draft-format-choice h3{margin:0}.cel-drafts .draft-event-none{color:#786354;font-size:13px}.cel-drafts .draft-tax-selected:has(.draft-tax-token) .draft-event-none{display:none}.cel-drafts select.draft-editorial-status,.cel-drafts select.draft-progress-select,.cel-drafts select.draft-illustration-status,.cel-drafts select.draft-activity-status{font-weight:600;min-width:125px;padding-right:24px}.cel-drafts select.draft-editorial-status:disabled{opacity:1}.cel-drafts select option{font-weight:500}.cel-drafts .draft-workflow>.draft-workflow-meter{display:none}.cel-drafts .draft-workflow-top{margin:8px 0 16px;gap:14px;padding:12px;background:#fcf8f3;border:1px solid #e8dfd3;border-radius:10px}.cel-drafts .draft-workflow-heading{display:flex;align-items:center;gap:9px;flex-wrap:wrap}.cel-drafts .draft-phase-label{background:#fff0df;color:#a85722;padding:5px 8px;border-radius:6px;font-size:12px;font-weight:600}.cel-drafts .draft-phase-label[data-done=true]{background:#e5f5e8;color:#2f6a3b}.cel-drafts .draft-workflow-top .draft-workflow-totals{flex-direction:row;align-items:center;gap:8px}.cel-drafts .draft-workflow-top .draft-workflow-percent{font-size:22px}.cel-drafts .draft-audio-checks{display:grid;gap:8px;margin:8px 0}.cel-drafts .draft-audio-checks[hidden]{display:none!important}.cel-drafts .draft-audio-checks .draft-editorial-label{justify-content:space-between;font-size:13px}.cel-drafts .draft-cover-workspace[hidden],.cel-drafts .draft-reference-download[hidden]{display:none!important}.cel-drafts .draft-cover-drawing{display:grid;grid-template-columns:minmax(180px,1fr) minmax(0,3fr);gap:16px}.cel-drafts .draft-cover-assets{display:flex;flex-wrap:wrap;align-items:start;gap:12px}.cel-drafts .draft-cover-assets .draft-media-slot{flex:1;min-width:150px}.cel-drafts .draft-cover-assets .media-preview{min-height:80px}.cel-drafts .draft-cover-assets img{max-height:140px;object-fit:contain}.cel-drafts .draft-cover-milestones{display:grid;gap:7px;margin-top:12px}.cel-drafts .draft-cover-milestones span{font-size:13px;color:#786354}.cel-drafts .draft-cover-milestones span[data-done=true]{color:#2f6a3b}.cel-drafts .draft-cover-milestones span[data-current=true]{color:#a85722;font-weight:600}@media(max-width:850px){.cel-drafts .draft-cover-drawing{grid-template-columns:1fr}}.cel-drafts .draft-act-title~.draft-coloring-indicator{display:inline-flex;align-self:flex-start;width:fit-content;margin-top:4px;white-space:normal}.cel-drafts .draft-coloring-line{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-top:8px}.cel-drafts .draft-coloring-indicator{font-size:12px;font-weight:600;color:#a85722;background:#fff0df;border-radius:6px;padding:5px 8px}.cel-drafts .draft-coloring-indicator[data-ready="1"]{color:#2f6a3b;background:#e5f5e8}.cel-drafts .draft-coloring-import{font-size:12px}
.cel-drafts .draft-local-workflow .draft-workflow-group[open]{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));column-gap:20px}.cel-drafts .draft-local-workflow .draft-workflow-group summary,.cel-drafts .draft-local-workflow .draft-group-meter{grid-column:1/-1}.cel-drafts .draft-local-workflow .draft-workflow-row{padding:5px 0}.cel-drafts .draft-local-workflow .draft-workflow-row select{min-height:28px;height:28px;line-height:26px;padding-top:0;padding-bottom:0;font-size:12px;border-radius:6px}.cel-drafts .draft-cover-compact{display:flex;align-items:center;gap:14px;flex-wrap:wrap}.cel-drafts .draft-cover-status{padding:8px 0}.cel-drafts #cel-audio-rows{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.cel-drafts #cel-audio-rows .page-row{min-width:0;margin:0}.cel-drafts #cel-audio-rows .draft-audio-summary{grid-template-columns:26px minmax(0,1fr) 38px 38px}.cel-drafts #cel-audio-rows .draft-audio-summary audio{grid-column:1/-1;grid-row:2}.cel-drafts #cel-audio-rows .draft-audio-download{grid-column:3;grid-row:1}.cel-drafts #cel-audio-rows .draft-audio-gear{grid-column:4;grid-row:1}@media(max-width:1000px){.cel-drafts #cel-audio-rows,.cel-drafts .draft-local-workflow .draft-workflow-group[open]{grid-template-columns:1fr}}
.cel-drafts .draft-workflow-top{flex-wrap:wrap}.cel-drafts .draft-workflow-top .draft-workflow-next{margin:0;padding:6px 10px;border:0;border-left:3px solid #e98932;flex:1;min-width:180px;background:transparent;gap:6px;font-size:13px}.cel-drafts .draft-workflow-totals{display:flex;align-items:flex-end;flex-direction:column;gap:2px;margin-left:auto}.cel-drafts .draft-workflow-totals small{color:#786354}
.cel-drafts .draft-local-workflow .draft-workflow-row[hidden]{display:none!important}.cel-drafts .draft-local-workflow .draft-workflow-grid{display:block}.cel-drafts .draft-local-workflow .draft-workflow-top p{display:none}.cel-drafts .draft-workflow-grid{align-items:start}.cel-drafts .draft-text-next{color:#75421f;font-size:13px;margin:6px 0 12px}.cel-drafts .draft-illustration-row .draft-ill-milestones{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}.cel-drafts .draft-ill-milestones span{font-size:11px;padding:4px 7px;border-radius:5px;background:#eee;color:#777}.cel-drafts .draft-ill-milestones span[data-done=true]{background:#e5f5e8;color:#2f6a3b}.cel-drafts .draft-ill-milestones span[data-current=true]{background:#fff0df;color:#a85722}
.cel-drafts .draft-cover-compact{display:block;margin:0}.cel-drafts .draft-cover-compact .draft-cover-choice{grid-template-columns:100px minmax(180px,420px) 68px;align-items:center;justify-content:start;padding:12px;gap:14px}.cel-drafts .draft-cover-compact .draft-cover-preview{min-height:0;width:68px;height:68px;font-size:10px;text-align:center}.cel-drafts .draft-cover-compact .draft-cover-preview img{width:68px;height:68px;object-fit:cover;border-radius:8px}@media(max-width:600px){.cel-drafts .draft-cover-compact .draft-cover-choice{grid-template-columns:1fr 68px}.cel-drafts .draft-cover-compact .draft-cover-choice strong{grid-column:1/-1}}
.cel-drafts .draft-workflow-next{display:flex;align-items:center;gap:12px;flex-wrap:wrap;border:1px solid #e8dfd3;border-left:4px solid #e98932;padding:12px 16px;border-radius:8px;margin:12px 0 20px;background:#fffdfa}.cel-drafts .draft-workflow-next small{margin-left:auto;color:#786354}.cel-drafts .draft-workflow-next-label{color:#75421f}.cel-drafts .draft-overview-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px;margin-bottom:20px}.cel-drafts .draft-overview-card{padding:16px;border:1px solid #e8dfd3;border-radius:12px;background:white}.cel-drafts .draft-overview-card h3{margin:0 0 10px;color:#75421f}.cel-drafts .draft-overview-percent{font-size:26px;color:#a85722}.cel-drafts .draft-overview-meter,.cel-drafts .draft-group-meter{height:6px;border-radius:8px;background:#eee7dd;overflow:hidden;margin:8px 0}.cel-drafts .draft-overview-meter span,.cel-drafts .draft-group-meter span{display:block;height:100%;background:#e98932}.cel-drafts .draft-overview-done{padding-left:18px;max-height:200px;overflow:auto;list-style:disc}.cel-drafts .draft-workflow-group summary{display:flex;align-items:center;justify-content:space-between;gap:12px;cursor:pointer;color:#75421f}.cel-drafts .draft-group-count{font-size:12px;color:#786354}.cel-drafts .draft-workflow-row:has(select[data-status=validated])>span{color:#2f6a3b}.cel-drafts .draft-workflow-group:not([open]) .draft-group-meter{display:block}
.cel-drafts .draft-workflow-top{display:flex;align-items:center;justify-content:space-between;gap:12px}.cel-drafts .draft-workflow-top h2{color:#75421f;margin:0}.cel-drafts .draft-workflow-percent{font-size:30px;color:#a85722}.cel-drafts .draft-workflow-meter{height:10px;background:#eee7dd;border-radius:20px;overflow:hidden;margin:12px 0 20px}.cel-drafts .draft-workflow-meter span{display:block;height:100%;background:#e98932}.cel-drafts .draft-workflow[data-complete=true] .draft-workflow-meter span{background:#42965b}.cel-drafts .draft-workflow-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(380px,100%),1fr));gap:16px}.cel-drafts .draft-workflow-group{border:1px solid #e8dfd3;border-radius:12px;padding:14px;background:#fcf8f3}.cel-drafts .draft-workflow-group h3{margin:0 0 10px;color:#75421f}.cel-drafts .draft-workflow-row{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:4px 8px;border-top:1px solid #eee4da}.cel-drafts .draft-workflow-row select.draft-editorial-status{min-height:28px;height:28px;line-height:26px;padding-top:0;padding-bottom:0;border-radius:6px;font-size:12px}.cel-drafts .draft-workflow-row>span:first-child{font-size:13px}.cel-drafts .draft-workflow-row select{min-width:110px}.cel-drafts .draft-card-workflow{display:flex;justify-content:space-between;align-items:center;gap:8px;color:#a85722;font-size:12px;margin:6px 0}
.cel-drafts .draft-cover-choices{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:16px;margin-top:20px}.cel-drafts .draft-cover-choice{display:grid;gap:10px;padding:14px;border:1px solid #e8dfd3;border-radius:12px;background:#fcf8f3}.cel-drafts .draft-cover-choice select{width:100%;max-width:none}.cel-drafts .draft-cover-preview{display:grid;place-items:center;min-height:120px;color:#786354}.cel-drafts .draft-cover-preview img{max-width:100%;max-height:240px;object-fit:contain}
.cel-drafts .draft-editorial-toolbar,.cel-drafts .draft-audio-meta{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin:8px 0 12px}.cel-drafts .draft-editorial-label{display:inline-flex;align-items:center;gap:8px;font-weight:600}.cel-drafts select.draft-editorial-status{background:#efefef;color:#666;font-weight:600}.cel-drafts select.draft-editorial-status[data-status=working]{background:#fff0df;color:#a85722}.cel-drafts select.draft-editorial-status[data-status=review]{background:#f1eafa;color:#704d8c}.cel-drafts select.draft-editorial-status[data-status=correction]{background:#fce5e2;color:#a33d30}.cel-drafts select.draft-editorial-status[data-status=done],.cel-drafts select.draft-editorial-status[data-status=validated]{background:#e5f5e8;color:#2f6a3b}
.cel-drafts .draft-adaptation-nav{display:flex;gap:6px;flex-wrap:wrap;padding:6px;background:#eee7dd;border-radius:10px;margin-bottom:16px}.cel-drafts .draft-subtab{border:0;background:transparent;color:#705b48;padding:10px 18px;font-weight:600;border-radius:7px;cursor:pointer}.cel-drafts .draft-subtab[aria-selected=true]{background:white;color:#a85722;box-shadow:0 1px 5px #6b432015}.cel-drafts .draft-subpanel[hidden]{display:none!important}.cel-drafts #cel-adaptation-fields .draft-step-list{grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px}.cel-drafts #cel-adaptation-fields .draft-step-list label{border:1px solid #e8dfd3;background:white;border-radius:8px;padding:12px}.cel-drafts #cel-adaptation-fields .draft-step-list label:has(input:checked){background:#e5f5e8;border-color:#c5e5cc}.cel-drafts #cel-adaptation-fields .draft-adaptation-progress{padding:10px 0}.cel-drafts .draft-adaptation-toggle{max-width:none}
.cel-drafts .draft-progress-checklist{border:1px solid #e8dfd3;border-radius:10px;background:#fcf8f3;margin:0 0 16px;padding:12px 15px}.cel-drafts .draft-progress-checklist summary{display:flex;align-items:center;gap:12px;cursor:pointer;color:#75421f}.cel-drafts .draft-step-meter{margin-left:auto;width:min(180px,30%);height:7px;border-radius:8px;background:#e8dfd3;overflow:hidden}.cel-drafts .draft-step-meter>span{display:block;height:100%;background:#e98932}.cel-drafts .draft-progress-checklist[data-complete=true] .draft-step-meter>span{background:#42965b}.cel-drafts .draft-step-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:10px;margin-top:14px}.cel-drafts .draft-step-list label{padding:7px 0}.cel-drafts .draft-format-icon:has(small){width:auto;min-width:34px;padding:4px 7px;gap:3px;height:auto;display:inline-flex}.cel-drafts .draft-format-icon small{font-size:11px;font-weight:600}
.cel-drafts .draft-format-icons{display:inline-flex;gap:6px;align-items:center;flex:none;flex-wrap:wrap}.cel-drafts .draft-format-icon[data-tone=neutral]{background:#f5eee6;color:#75421f}.cel-drafts .draft-card-link>.draft-format-icons{margin:4px 0 10px}.cel-drafts .draft-card-link>.draft-status{align-self:flex-start}.cel-drafts .draft-format-icon{display:inline-grid;place-items:center;width:34px;height:34px;border-radius:8px;background:#eee;color:#777}.cel-drafts .draft-format-icon[data-tone=green]{background:#e5f5e8;color:#2f6a3b}.cel-drafts .draft-format-icon[data-tone=orange]{background:#fff0df;color:#a85722}.cel-drafts .draft-format-icon[data-tone=gray]{background:#efefef;color:#777}.cel-drafts .draft-adaptation-toggle{display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:14px;background:#faf5ee;border:1px solid #e8dfd3;border-radius:10px;margin-bottom:12px}.cel-drafts .draft-adaptation-hint{font-size:12px;color:#786354}.cel-drafts #cel-adaptation-fields{border:0;margin:0;padding:0;min-width:0}.cel-drafts #cel-adaptation-fields:disabled{opacity:.42;pointer-events:none}.cel-drafts .draft-adaptation-progress{margin:0 0 14px}.cel-drafts .draft-adaptation-progress label{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.cel-drafts .draft-title-with-play{display:flex;align-items:center;gap:12px}.cel-drafts .draft-stable-header .draft-title-with-play .draft-format-icon:has(small){padding:8px 12px;gap:7px;min-height:36px;box-sizing:border-box}.cel-drafts .draft-stable-header .draft-title-with-play .draft-format-icon small{font-size:19px;font-weight:700;line-height:1.2}.cel-drafts .draft-stable-header .draft-title-with-play .draft-format-icon .dashicons{font-size:25px;width:25px;height:25px}.cel-drafts .draft-stable-header .draft-title-with-play .draft-format-icon svg{width:25px;height:25px}.cel-drafts .draft-title-with-play input{min-width:0;flex:1}
.cel-drafts .draft-quick-play{width:42px;height:42px;flex:0 0 42px;display:grid;place-items:center;border:0;border-radius:50%;background:#a85722;color:white;cursor:pointer}.cel-drafts .draft-quick-play:hover{background:#87421b}.cel-drafts .draft-quick-play:focus-visible{outline:2px solid #a85722;outline-offset:3px}
.cel-drafts .draft-annotation-save-state{min-height:1.4em;font-size:12px;color:#75421f;margin:8px 0 0}.cel-drafts .draft-annotation-save-state[data-state=saved]{color:#326b45}.cel-drafts .draft-annotation-save-state[data-state=error]{color:#b42328;font-weight:600}.cel-drafts .draft-audio-annotations{margin:12px 0;padding:12px;background:#fcf8f3;border:1px solid #eadfd3;border-radius:10px}.cel-drafts .draft-annotation-head{display:flex;align-items:center;gap:10px;flex-wrap:wrap;color:#75421f}.cel-drafts .draft-audio-time{font-variant-numeric:tabular-nums;margin-left:auto}.cel-drafts .draft-annotation{display:grid;grid-template-columns:65px minmax(0,1fr) auto 34px;gap:8px;align-items:center;margin-top:8px}.cel-drafts .draft-annotation textarea{margin:0!important;min-height:44px!important}.cel-drafts .draft-annotation-done{white-space:nowrap}.cel-drafts .draft-annotation:has(.draft-annotation-done input:checked){opacity:.6;background:#e5f5e8;border-radius:8px}.cel-drafts .draft-annotation-seek{font-variant-numeric:tabular-nums}.cel-drafts .draft-annotation-head .dashicons{vertical-align:middle}@media(max-width:650px){.cel-drafts .draft-annotation{grid-template-columns:65px 1fr}.cel-drafts .draft-annotation-done{grid-column:2}}
.cel-drafts .draft-audio-compact{padding:12px!important}.cel-drafts .draft-audio-summary{display:grid;grid-template-columns:30px minmax(140px,1fr) minmax(180px,3fr) 38px 38px;align-items:center;gap:12px}.cel-drafts .draft-audio-symbol{color:#a85722;font-size:26px;width:26px;height:26px}.cel-drafts .draft-audio-title{display:grid;gap:4px;min-width:0}.cel-drafts .draft-audio-title strong{color:#75421f;overflow-wrap:anywhere}.cel-drafts .draft-audio-title .media-name{margin:0;font-size:12px;color:#786354;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.cel-drafts .draft-audio-summary audio{margin:0!important;height:38px;min-width:0}.cel-drafts .draft-audio-summary .draft-audio-download,.cel-drafts .draft-audio-gear{width:38px;height:38px;display:grid;place-items:center;margin:0;padding:0}.cel-drafts .draft-audio-edit{border-top:1px solid #eadfd3;margin-top:12px;padding-top:12px}.cel-drafts .draft-audio-edit label{display:block;margin:10px 0}.cel-drafts .draft-audio-edit[hidden]{display:none!important}.cel-drafts .draft-audio-compact .draft-audio-annotations{margin:8px 0 0;padding:7px 10px}.cel-drafts .draft-audio-compact .draft-annotation-head .button{min-height:30px}.cel-drafts .draft-audio-compact .draft-annotation-head strong{font-size:12px}@media(max-width:850px){.cel-drafts .draft-audio-summary{grid-template-columns:26px minmax(0,1fr) 38px 38px}.cel-drafts .draft-audio-summary audio{grid-column:1/-1;grid-row:2}.cel-drafts .draft-audio-summary .draft-audio-download{grid-column:3;grid-row:1}.cel-drafts .draft-audio-gear{grid-column:4;grid-row:1}}
.cel-drafts .draft-audio-inner{padding:0 15px 15px}.cel-drafts .draft-audio-inner .page-row{background:white;padding:14px}.cel-drafts .draft-audio-inner .media-name{margin-left:8px}.cel-drafts .draft-audio-inner textarea{margin-top:8px}.cel-drafts .draft-audio-inner audio{width:100%;margin-top:10px}.cel-drafts .draft-audio-download{display:inline-flex;align-items:center;gap:6px;margin-left:10px}.cel-drafts .draft-audio-download[hidden],.cel-drafts .draft-file-player[hidden]{display:none!important}.cel-drafts .draft-audio-download .dashicons{font-size:16px;width:16px;height:16px}
.cel-drafts select.draft-progress-select{font-weight:600;min-width:190px;background-color:#f8efdb;color:#8c6224;border-color:#ead7ae}.cel-drafts select.draft-progress-select[data-status=writing]{background-color:#e8f0fb;color:#355b8c;border-color:#c7d8f3}.cel-drafts select.draft-progress-select[data-status=production]{background-color:#fff0df;color:#9a501d;border-color:#efc79d}.cel-drafts select.draft-progress-select[data-status=review]{background-color:#f1eafa;color:#6f4c89;border-color:#dac8ef}.cel-drafts select.draft-progress-select[data-status=ready]{background-color:#e5f5e8;color:#2f6a3b;border-color:#c5e5cc}.cel-drafts select.draft-progress-select[data-status=published]{background-color:#d0ebd6;color:#245e31;border-color:#b8dfc1}.cel-drafts select.draft-progress-select[data-status=paused]{background-color:#efefef;color:#5f5f5f;border-color:#dbdbdb}
.cel-drafts .draft-classification{border:1px solid #e8dfd3;border-radius:12px;background:#fcf8f3;margin:0 0 20px;position:relative}
.cel-drafts .draft-classification>summary{display:flex;align-items:center;gap:8px;cursor:pointer;list-style:none;padding:12px 15px;color:#75421f}.cel-drafts .draft-classification>summary::-webkit-details-marker{display:none}
.cel-drafts .draft-classification-count{margin-left:auto;font-size:12px;color:#786354}.cel-drafts .draft-classification-arrow{transition:transform .15s}.cel-drafts .draft-classification[open] .draft-classification-arrow{transform:rotate(180deg)}
.cel-drafts .draft-classification-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(240px,100%),1fr));gap:14px;padding:4px 15px 15px}
.cel-drafts .draft-tax-picker{min-width:0;margin:0;padding:0}.cel-drafts .draft-tax-picker legend{font-size:12px;font-weight:600;color:#755338;margin-bottom:6px}
.cel-drafts .draft-tax-selected{display:flex;flex-wrap:wrap;gap:4px;margin-bottom:5px}.cel-drafts .draft-tax-selected:empty{display:none}
.cel-drafts .draft-tax-token{display:inline-flex;align-items:center;gap:7px;padding:4px 10px;border:1px solid #e1d8cc;border-radius:16px;background:#fff;color:#75421f;font-size:13px}.cel-drafts .draft-tax-token>span{display:inline-flex;align-items:center;gap:6px}.cel-drafts .draft-tax-emoji{font-size:19px;line-height:1.15;font-weight:400;font-family:"Apple Color Emoji","Segoe UI Emoji","Noto Color Emoji",sans-serif}.cel-drafts .draft-tax-results .draft-tax-emoji{font-size:19px;margin-right:6px}.cel-drafts .draft-tax-remove{border:0;background:transparent;color:inherit;cursor:pointer;font-size:16px;padding:0 2px}
.cel-drafts .draft-tax-search-wrap{position:relative}.cel-drafts .draft-tax-query{width:100%;min-height:36px;border:1px solid #d9cabb;border-radius:8px;background:white;padding:6px 9px}
.cel-drafts .draft-tax-results{position:absolute;top:100%;left:0;right:0;z-index:20;max-height:210px;overflow:auto;background:white;border:1px solid #e8dfd3;border-radius:8px;box-shadow:0 5px 16px #56381918}
.cel-drafts .draft-tax-no-results{padding:9px 10px;color:#786354;font-size:12px}.cel-drafts .draft-tax-results[hidden]{display:none}.cel-drafts .draft-tax-results button{display:block;width:100%;border:0;background:white;text-align:left;padding:9px 10px;cursor:pointer;color:#75421f}.cel-drafts .draft-tax-results button:hover,.cel-drafts .draft-tax-results button:focus{background:#fff0dd}
.cel-drafts .draft-tax-message{font-size:11px;color:#8e4a20}.cel-drafts .draft-info-fields{display:grid;gap:12px}.cel-drafts .draft-info-fields .info-field{display:grid;gap:6px;font-weight:600}.cel-drafts .draft-info-fields textarea{font-weight:400;border-color:#d9cabb;border-radius:8px}
.cel-drafts .draft-classification-dialog{border:1px solid #e8dfd3;border-radius:16px;padding:24px;max-width:min(440px,85vw);color:#75421f;background:#fffdfa}.cel-drafts .draft-classification-dialog::backdrop{background:#30282066}.cel-drafts .draft-dialog-actions{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;margin-top:18px}.cel-drafts .draft-tax-picker.is-missing .draft-tax-query{border-color:#d98a42;background:#fff9ef}

.cel-drafts .draft-illustration-row,.cel-drafts .draft-activity-grid{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,1fr);gap:20px;align-items:start}
.cel-drafts .draft-illustration-row,.cel-drafts .draft-activity-row{padding:20px;background:#fffdfa;border-radius:14px}
.cel-drafts .draft-illustration-status{font-weight:600!important;background-color:#f5eee4;color:#785b3e;border-color:#e4d3bf}
.cel-drafts .draft-illustration-status[data-status=sketch],.cel-drafts .draft-illustration-status[data-status=line]{background-color:#e8f0fb;color:#355b8c;border-color:#c7d8f3}
.cel-drafts .draft-illustration-status[data-status=line_done],.cel-drafts .draft-illustration-status[data-status=color]{background-color:#fff0df;color:#9a501d;border-color:#efc79d}
.cel-drafts .draft-illustration-status[data-status=finish],.cel-drafts .draft-illustration-status[data-status=review]{background-color:#f1eafa;color:#704d8c;border-color:#dac8ef}
.cel-drafts .draft-illustration-status[data-status=done]{background-color:#e5f5e8;color:#2f6a3b;border-color:#c5e5cc}
.cel-drafts .draft-illustration-status[data-status=paused]{background-color:#efefef;color:#5f5f5f;border-color:#dbdbdb}
.cel-drafts .draft-illustration-row.draft-illustration-compact{display:block;padding:10px 14px;margin:8px 0;background:#fffdfa;border-radius:10px}
.cel-drafts .draft-ill-summary{display:grid;grid-template-columns:64px minmax(0,1fr) minmax(150px,220px) 38px;gap:14px;align-items:center}
.cel-drafts .draft-ill-thumb{width:64px;height:64px;display:grid;place-items:center;overflow:hidden;border-radius:8px;background:#f2e9dc;color:#a86a3c}.cel-drafts .draft-ill-thumb img{width:100%;height:100%;object-fit:contain}
.cel-drafts .draft-ill-copy{display:grid;gap:5px;min-width:0}.cel-drafts .draft-ill-title{font-size:15px;color:#75421f;overflow-wrap:anywhere}.cel-drafts .draft-ill-description{font-size:12px;color:#786354;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.cel-drafts .draft-ill-status-label select{width:100%;max-width:none}.cel-drafts .draft-ill-settings{display:grid;place-items:center;padding:0;width:38px;height:38px}
.cel-drafts .draft-ill-edit{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,1fr);gap:20px;margin-top:12px;padding-top:14px;border-top:1px solid #eadfd3}.cel-drafts .draft-ill-edit[hidden]{display:none!important}
@media(max-width:650px){.cel-drafts .draft-ill-summary{grid-template-columns:48px minmax(0,1fr) 38px;gap:8px}.cel-drafts .draft-ill-thumb{width:48px;height:48px}.cel-drafts .draft-ill-status-label{grid-column:2;grid-row:2}.cel-drafts .draft-ill-settings{grid-column:3;grid-row:1}.cel-drafts .draft-ill-edit{grid-template-columns:1fr}}
.cel-drafts .draft-activity-row.draft-activity-compact{display:block;padding:10px 14px;margin:8px 0;background:#fffdfa;border-radius:10px}.cel-drafts .draft-act-type{font-size:12px;color:#a85722;font-weight:600}.cel-drafts .draft-act-settings{display:grid;place-items:center;padding:0;width:38px;height:38px}.cel-drafts .draft-act-edit{margin-top:12px;padding-top:14px;border-top:1px solid #eadfd3}.cel-drafts .draft-act-edit[hidden]{display:none!important}.cel-drafts .draft-act-close{margin-top:12px}@media(max-width:650px){.cel-drafts .draft-act-settings{grid-column:3;grid-row:1}}
.cel-drafts .draft-asset-fields{display:grid;gap:12px}.cel-drafts .draft-asset-fields label{display:grid;gap:6px;font-weight:600;color:#755338}
.cel-drafts .draft-asset-fields input,.cel-drafts .draft-asset-fields textarea,.cel-drafts .draft-asset-fields select{width:100%;max-width:none;box-sizing:border-box;font-weight:400}
.cel-drafts .draft-media-slot{border:1px solid #eadfd3;background:white;border-radius:12px;padding:12px;min-width:0}
.cel-drafts .draft-media-slot .media-preview{display:grid;place-items:center;min-height:110px;margin:10px 0;background:#f8f2eb;border-radius:8px;color:#87715d;font-size:12px}
.cel-drafts .draft-media-slot img{display:block;max-width:100%;max-height:230px;object-fit:contain;height:auto}
.cel-drafts .draft-activity-images{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.cel-drafts .draft-custom-type{display:flex;flex-wrap:wrap;gap:6px;align-items:center}.cel-drafts .draft-custom-type input{flex:1;min-width:120px}.cel-drafts .draft-type-message{font-size:12px;width:100%}.cel-drafts .draft-activity-status{font-weight:600;background:#f5eee4;color:#785b3e}.cel-drafts .draft-activity-status[data-status=writing]{background:#e8f0fb;color:#355b8c}.cel-drafts .draft-activity-status[data-status=production]{background:#fff0df;color:#9a501d}.cel-drafts .draft-activity-status[data-status=review]{background:#f1eafa;color:#704d8c}.cel-drafts .draft-activity-status[data-status=ready],.cel-drafts .draft-activity-status[data-status=published]{background:#e5f5e8;color:#2f6a3b}.cel-drafts .draft-activity-status[data-status=paused]{background:#efefef;color:#5f5f5f}
.cel-drafts .draft-activity-head{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:16px}.cel-drafts .draft-activity-head h3{margin:0;color:#75421f}
.cel-drafts .draft-activity-details{border-top:1px solid #e8dfd3;padding:12px 0;margin-top:12px}.cel-drafts .draft-activity-details summary{cursor:pointer;font-weight:600;color:#75421f}
.cel-drafts .draft-activity-tax{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin-top:12px}.cel-drafts .draft-activity-tax[hidden]{display:none!important}.cel-drafts .draft-activity-tax .draft-tax-picker{border:0;min-width:0}.cel-drafts .draft-activity-tax .draft-tax-query{padding-right:25px}.cel-drafts .draft-activity-tax legend{font-weight:600}.cel-drafts .draft-tax-choices{display:flex;flex-wrap:wrap;gap:5px;max-height:180px;overflow:auto}.cel-drafts .draft-tax-choices label{padding:5px 8px;border:1px solid #eadfd3;border-radius:8px;background:white;font-size:12px}.cel-drafts .draft-tax-choices label:has(input:checked){background:#fff0dd;border-color:#e8ae79}
@media(max-width:900px){.cel-drafts .draft-illustration-row,.cel-drafts .draft-activity-grid{grid-template-columns:1fr}}@media(max-width:600px){.cel-drafts .draft-activity-images{grid-template-columns:1fr}}
.cel-drafts .cel-draft-font-control{display:flex;align-items:center;flex-wrap:wrap;gap:10px;margin:0 0 12px;padding:10px 14px;border:1px solid #eee3d7;background:#fcf8f3;border-radius:10px;font-size:12px;color:#725e4d}
.cel-drafts .draft-spell-control{display:inline-flex;align-items:center;gap:6px;cursor:pointer;margin:0 6px}.cel-drafts .draft-spell-control input{margin:0}.cel-drafts .draft-export-actions{margin-left:auto;display:flex;flex-wrap:wrap;gap:6px}.cel-drafts .draft-export-actions .button{display:inline-flex;align-items:center;gap:5px;font-size:12px;min-height:32px}.cel-drafts .draft-export-actions .dashicons{font-size:16px;width:16px;height:16px}.cel-drafts .draft-page-tools{display:flex;align-items:center;gap:8px;flex-wrap:wrap;background:#f5eee5;border:1px solid #e8dfd3;padding:10px 12px;border-radius:10px;margin-bottom:8px;position:static;color:#75421f}.cel-drafts .draft-page-tools input{width:55px;min-height:32px}.cel-drafts .draft-page-tools .button{min-height:32px}.cel-drafts .draft-page-count{margin-right:auto;font-size:12px}.cel-drafts .wp-editor-wrap{max-width:1000px;margin:0 auto}.cel-drafts .draft-page-tools{max-width:1000px;box-sizing:border-box;margin-left:auto;margin-right:auto}.cel-drafts .cel-draft-font-control label{font-weight:600}.cel-drafts .cel-draft-font-control select{min-height:30px;padding:0 9px}
.cel-drafts .wp-editor-wrap{border:1px solid #e4d8c9;border-radius:12px;background:#fffdfa;overflow:visible}.cel-drafts .draft-writing-workspace{--draft-admin-offset:32px}.cel-drafts .draft-writing-workspace .draft-page-tools{position:static}.cel-drafts .draft-writing-workspace .wp-editor-container,.cel-drafts .draft-writing-workspace .mce-tinymce:not(.mce-fullscreen),.cel-drafts .draft-writing-workspace .mce-tinymce:not(.mce-fullscreen)>.mce-container-body{overflow:visible!important}.cel-drafts .draft-writing-workspace .mce-tinymce:not(.mce-fullscreen)>.mce-container-body>.mce-top-part,.cel-drafts .draft-writing-workspace .html-active .quicktags-toolbar{position:sticky!important;top:var(--draft-admin-offset);z-index:30;background:#faf5ee;box-shadow:0 2px 5px #50382020}.cel-drafts .draft-writing-workspace .mce-tinymce:not(.mce-fullscreen)>.mce-container-body>.mce-top-part:before{display:none}.cel-drafts .draft-writing-workspace .wp-editor-tools{border-radius:11px 11px 0 0}
.cel-drafts .draft-writing-workspace.cel-editor-pin-ready .mce-tinymce:not(.mce-fullscreen)>.mce-container-body>.mce-top-part,.cel-drafts .draft-writing-workspace.cel-editor-pin-ready .html-active .quicktags-toolbar{position:relative!important;top:auto!important}
.cel-drafts .cel-editor-pin-slot{display:none;box-sizing:border-box;pointer-events:none}
.cel-drafts .cel-editor-pin-slot.is-pinned{display:block;height:var(--cel-editor-slot-height);max-width:100%;margin:var(--cel-editor-slot-margin,0)}
.cel-drafts .draft-writing-workspace.cel-editor-pin-ready .cel-editor-bar-pinned{position:fixed!important;top:var(--cel-editor-pin-top)!important;left:var(--cel-editor-pin-left)!important;width:var(--cel-editor-pin-width)!important;max-width:none!important;margin:0!important;box-sizing:border-box;z-index:170!important;background:#faf5ee!important;box-shadow:0 3px 8px #50382020!important;border-radius:0!important}
.cel-drafts .draft-writing-workspace.cel-editor-pin-ready .mce-tinymce:not(.mce-fullscreen)>.mce-container-body>.mce-top-part.cel-editor-bar-pinned,.cel-drafts .draft-writing-workspace.cel-editor-pin-ready .html-active .quicktags-toolbar.cel-editor-bar-pinned{position:fixed!important;top:var(--cel-editor-pin-top)!important}@media(max-width:782px){.cel-drafts .draft-writing-workspace{--draft-admin-offset:46px}}@media(max-width:600px){.cel-drafts .draft-writing-workspace{--draft-admin-offset:0px}}
.cel-drafts .wp-editor-tools{padding:0 9px;background:#faf5ee}.cel-drafts .wp-switch-editor{border:0;border-radius:6px 6px 0 0;background:#f0e7dc;color:#756454}
.cel-drafts .tmce-active .switch-tmce,.cel-drafts .html-active .switch-html{background:white;color:#8e4a20}
.cel-drafts .wp-editor-container,.cel-drafts .mce-panel{border-color:#e4d8c9!important}
.cel-drafts .mce-toolbar-grp{background:#faf5ee!important;padding:2px 6px!important}.cel-drafts .mce-btn:hover{background:#f0e4d5!important}
.cel-drafts .wp-editor-area{line-height:1.8;background:#fffdfa}
.cel-drafts .draft-editor-stats{display:inline-flex;align-items:center;gap:7px;margin-right:auto;font-size:11px;color:#76685c;font-weight:500;white-space:nowrap;flex-wrap:wrap}.cel-drafts .draft-editor-stats .draft-page-count{margin:0;font-size:11px}.cel-drafts .draft-editor-stats>span+span:before{content:"·";margin-right:7px;color:#a89a8d}.cel-drafts .cel-wordcount{display:inline;margin:0;padding:0;background:transparent;font-size:11px;font-weight:500;color:inherit}
.cel-drafts .draft-savebar{position:fixed;right:20px;bottom:12px;z-index:205;display:flex;justify-content:flex-end;align-items:center;flex-wrap:wrap;gap:8px;width:fit-content;max-width:100%;box-sizing:border-box;margin:0;padding:7px;background:#fffdf9;border:1px solid #e6ddd3;border-radius:12px;box-shadow:0 3px 14px #56381912}
.cel-drafts .draft-savebar small{color:#77695c}.cel-drafts .draft-save-actions{display:flex;align-items:center;justify-content:flex-end;gap:12px;flex-wrap:wrap;margin-left:auto}.cel-drafts .draft-autosave-indicator{font-size:12px;color:#786354;max-width:230px;line-height:1.35}.cel-drafts .draft-autosave-indicator[data-state=saved]{color:#2f6a3b}.cel-drafts .draft-autosave-indicator[data-state=error]{color:#b34a4a}.cel-drafts .draft-saved-inline{display:inline-flex;align-items:center;gap:5px;color:#2f6a3b;font-size:13px;font-weight:600}.cel-drafts .draft-saved-inline .dashicons{font-size:18px;width:18px;height:18px}
.cel-drafts .draft-archive{color:#77695c;overflow:auto}.cel-drafts .draft-archive summary{cursor:pointer;font-weight:600}.cel-drafts .draft-empty{grid-column:1/-1;text-align:center;padding:44px 20px;background:#fffdfa;border:1px dashed #e2d2c2;border-radius:14px;color:#77695c}
@media(max-width:782px){.cel-drafts .draft-hero{padding:20px}.cel-drafts .draft-hero h1{font-size:25px}.cel-drafts .draft-hero .dashicons{display:none}.cel-drafts .draft-panel{padding:16px}.cel-drafts .draft-heading{grid-template-columns:1fr;gap:12px}.cel-drafts .draft-title-field input[type=text]{font-size:21px}.cel-drafts .nav-tab{padding:9px 10px}.cel-drafts .draft-savebar{margin:16px 0 0 auto;padding:6px;bottom:8px}.cel-drafts .draft-list-tools,.cel-drafts .draft-filters{align-items:stretch}.cel-drafts .draft-filters select{max-width:100%}}

.cel-drafts .draft-workflow-row:has(>select[data-status]:not([data-status=validated]))>span:first-child:before,.cel-drafts .draft-cover-subtask:has(>select[data-status]:not([data-status=validated]))>span:first-child:before{content:"➜";color:#c44545;font-size:16px;margin-right:8px;display:inline-block!important}
.cel-drafts .draft-audio-progress.draft-local-workflow .draft-workflow-row:not([data-future=true]):has(>select[data-status]:not([data-status=validated])){background:#fbe9e7;border-color:#efd0cc}
.cel-drafts .draft-cover-task{width:100%;min-width:0;box-sizing:border-box}.cel-drafts .draft-cover-task>summary{list-style:none}.cel-drafts .draft-cover-task>summary::-webkit-details-marker{display:none}.cel-drafts .draft-cover-task>summary .draft-cover-task-count{white-space:nowrap;color:#786354}.cel-drafts .draft-cover-task>summary .draft-cover-task-count:before{content:"▸ ";color:#75421f}.cel-drafts .draft-cover-task[open]>summary .draft-cover-task-count:before{content:"▾ "}.cel-drafts .draft-cover-task>summary select:disabled{opacity:1;cursor:default}.cel-drafts .draft-cover-task-children{display:grid;gap:4px;padding:6px 0 6px 18px}.cel-drafts .draft-cover-subtask{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:5px 8px;border:1px solid #e8dfd3;border-radius:7px;background:#fff}.cel-drafts .draft-cover-subtask>span{flex:1;min-width:0;overflow-wrap:anywhere}.cel-drafts .draft-cover-subtask select{flex:0 0 110px;width:110px;margin:0}.cel-drafts .draft-cover-subtask:has(>select[data-status=validated])>span{color:#2f6a3b}
.cel-drafts .draft-workflow-row[data-key^="audio/"][data-future=false]:has(>select[data-status]:not([data-status=validated])),.cel-drafts .draft-cover-subtask[data-future=false]:has(>select[data-status]:not([data-status=validated])){background:#fbe9e7!important;border:1px solid #c44545!important;color:#b43c3c!important}
.cel-drafts .draft-workflow-row[data-key^="audio/"][data-future=false]:has(>select[data-status]:not([data-status=validated]))>span:first-child,.cel-drafts .draft-cover-subtask[data-future=false]:has(>select[data-status]:not([data-status=validated]))>span:first-child{color:#b43c3c!important}
.cel-drafts .draft-workflow-row[data-key^="audio/"][data-future=true],.cel-drafts .draft-cover-subtask[data-future=true]{background:#f2f2f2!important;border:1px solid #dedede!important;color:#777!important}
.cel-drafts .draft-workflow-row[data-key^="audio/"][data-future=true]>span:first-child,.cel-drafts .draft-cover-subtask[data-future=true]>span:first-child{color:#777!important}
.cel-drafts .draft-workflow-row[data-key^="audio/"][data-future=true]>span:first-child:before,.cel-drafts .draft-cover-subtask[data-future=true]>span:first-child:before{content:"➜";color:#999!important;display:inline-block!important;font-size:16px;margin-right:8px}
.cel-drafts .draft-cover-task .draft-cover-task-children{display:grid;grid-template-columns:minmax(0,1fr);gap:4px;padding:4px 0 4px 14px}
.cel-drafts .draft-cover-task .draft-cover-task-children>label.draft-cover-subtask{display:flex!important;flex-direction:row!important;flex-wrap:nowrap!important;align-items:center!important;justify-content:space-between!important;gap:8px!important;width:100%!important;min-width:0;box-sizing:border-box;margin:0!important;padding:4px 8px!important;font-size:12px;line-height:1.45}
.cel-drafts .draft-cover-task .draft-cover-subtask>span:first-child{display:block;flex:1 1 0%!important;min-width:0;white-space:normal;overflow-wrap:anywhere;line-height:1.45}
.cel-drafts .draft-cover-task .draft-cover-subtask>select.draft-editorial-status{display:block!important;flex:0 0 110px!important;width:110px!important;min-width:110px!important;max-width:110px!important;box-sizing:border-box;min-height:28px!important;height:28px!important;line-height:26px!important;padding:0 20px 0 8px!important;margin:0 0 0 auto!important;border-radius:6px!important;font-size:12px!important;font-weight:600}
.cel-drafts details.draft-cover-task:not([open])>.draft-cover-task-children{display:none!important}
.cel-drafts .draft-workflow-row[data-key^="audio/"][data-future=false]:has(>select[data-status]:not([data-status=validated])),.cel-drafts .draft-cover-subtask[data-future=false]:has(>select[data-status]:not([data-status=validated])){border-left-width:1px!important}
.cel-drafts .draft-workflow-row[data-key^="audio/"][data-future=true],.cel-drafts .draft-cover-subtask[data-future=true]{border:1px solid #dedede!important;border-left-color:#dedede!important;border-left-width:1px!important}
.cel-drafts .draft-audio-progress.draft-local-workflow .draft-workflow-row[data-future=true],.cel-drafts .draft-cover-task .draft-cover-subtask[data-future=true]{border:1px solid #dedede!important;box-shadow:none!important;outline:none}
.cel-drafts .draft-audio-library-fields{border:0;padding:0;margin:16px 0 0;min-width:0}.cel-drafts .draft-audio-library-fields:disabled{opacity:.55}
.cel-drafts .draft-audio-library h3{margin:0 0 9px;color:#75421f;font-size:14px}.cel-drafts .draft-audio-library #cel-audio-rows{display:grid;grid-template-columns:minmax(0,1fr);gap:10px}.cel-drafts .draft-audio-role-group{border:1px solid #e6ddd3;border-radius:9px;padding:9px;background:#faf7f1;min-width:0}.cel-drafts .draft-audio-role-group[hidden],.cel-drafts .draft-audio-role-empty[hidden]{display:none!important}.cel-drafts .draft-audio-role-head{display:flex;align-items:center;justify-content:space-between;gap:8px;color:#75421f;font-size:13px;margin:0 0 7px}.cel-drafts .draft-audio-role-head .button,.cel-drafts .draft-audio-library #cel-add-audio{font-size:12px;min-height:28px;line-height:24px;padding:0 8px}.cel-drafts .draft-audio-library #cel-add-audio{margin-top:8px}.cel-drafts .draft-audio-role-rows{display:grid;gap:6px;min-width:0}.cel-drafts .draft-audio-role-empty{font-size:12px;color:#82766b;margin:4px 0}.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-compact{background:#fff;border:1px solid #e8dfd3;border-radius:7px;padding:8px!important}.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-summary{gap:6px;grid-template-columns:24px minmax(0,1fr) 28px 28px}.cel-drafts .draft-audio-library .draft-audio-summary .button{width:28px;height:28px;min-height:28px;padding:0}.cel-drafts .draft-audio-library .draft-audio-summary audio{width:100%;height:34px}.cel-drafts .draft-audio-library .draft-audio-title strong{font-size:13px}.cel-drafts .draft-audio-library .draft-audio-meta{gap:6px;margin:6px 0}.cel-drafts .draft-audio-library .draft-audio-meta label{font-size:12px}.cel-drafts .draft-audio-library .draft-audio-meta select,.cel-drafts .draft-audio-library .draft-audio-checks select{min-height:28px;height:28px;font-size:12px;padding:0 20px 0 6px}.cel-drafts .draft-audio-library .draft-audio-annotations{min-width:0}.cel-drafts .draft-audio-library .draft-annotation{display:flex;flex-wrap:wrap;gap:4px}.cel-drafts .draft-audio-library .draft-annotation textarea{flex:1 1 100%;min-width:0}
.cel-drafts .draft-audio-library-fields[hidden],.cel-drafts .draft-audio-header .draft-writing-identity[hidden]{display:none!important}
.cel-drafts .draft-audio-progress .draft-workflow-grid{gap:10px}
.cel-drafts .draft-audio-progress .draft-workflow-group[data-audio-workflow-section]>summary>strong{display:flex;align-items:center;gap:7px}
.cel-drafts .draft-audio-progress .draft-workflow-group[data-audio-workflow-section]>summary>strong:before{content:"▸";font-size:12px;line-height:1;color:#75421f}
.cel-drafts .draft-audio-progress .draft-workflow-group[data-audio-workflow-section][open]>summary>strong:before{content:"▾"}
.cel-drafts .draft-audio-progress .draft-workflow-group[data-audio-workflow-section]:not([open])>:not(summary){display:none!important}
.cel-drafts .draft-audio-progress.draft-local-workflow .draft-cover-task-static .draft-cover-task-heading{display:flex!important;align-items:center;gap:8px;margin:2px 0!important;padding:3px 4px!important;border:0!important;background:transparent!important;box-shadow:none!important;font-size:12px;font-weight:600;cursor:default}
.cel-drafts .draft-audio-progress .draft-cover-task-static .draft-cover-task-heading>span:first-child{color:#75421f!important}
.cel-drafts .draft-audio-progress .draft-cover-task-static .draft-cover-task-heading>span:first-child:before{display:none!important;content:none!important}
.cel-drafts .draft-cover-task-static .draft-cover-task-heading>select{display:none!important}
.cel-drafts .draft-cover-task-static .draft-cover-task-count{color:#786354;white-space:nowrap;font-size:11px}
.cel-drafts .draft-cover-task-static .draft-cover-task-children{padding:2px 0 0}
.cel-drafts .draft-workflow-edit-section{border:1px solid #e8dfd3;border-radius:9px;padding:12px;margin:12px 0;background:#fff}.cel-drafts .draft-workflow-edit-section h3{margin:0 0 6px;color:#75421f}.cel-drafts .draft-workflow-edit-section small{color:#786354}
.cel-drafts .draft-audio-progress.draft-local-workflow .draft-cover-task-static .draft-cover-task-heading[data-key="audio/cover"][data-future]{background:transparent!important;border:0!important;outline:0!important;box-shadow:none!important;color:#75421f!important;font-weight:700!important}
.cel-drafts .draft-audio-progress.draft-local-workflow .draft-cover-task-static .draft-cover-task-heading[data-key="audio/cover"][data-future]>span:first-child{color:#75421f!important;font-weight:700!important}
.cel-drafts .draft-audio-progress.draft-local-workflow .draft-cover-task-static .draft-cover-task-heading[data-key="audio/cover"][data-future]>span:first-child:before{content:none!important;display:none!important}
.cel-drafts .draft-writing-identity .draft-identity-classification-box{background:#faf7f1;border:1px solid #e8dfd3;border-radius:10px;padding:12px 14px;min-width:0;margin-top:5px;box-sizing:border-box}
.cel-drafts .draft-identity-classification-box .draft-identity-summary-head{margin:0 0 10px;color:#75421f}
.cel-drafts .draft-identity-classification-box .draft-identity-open.button{display:inline-flex;align-items:center;gap:6px;min-height:28px;padding:0 9px;font-size:12px;line-height:26px;color:#75421f!important;border:1px solid #e1d5c7;background:#fff;box-shadow:none}
.cel-drafts .draft-identity-classification-box .draft-identity-open.button .dashicons,.cel-drafts .draft-audio-steps-open.button .dashicons{color:#75421f!important}
.cel-drafts .draft-identity-classification-box .draft-identity-open.button:hover{background:#f0e5d7;border-color:#cdbba6;color:#75421f!important}
.cel-drafts .draft-audio-progress.draft-local-workflow .draft-workflow-grid{row-gap:16px!important}
.cel-drafts .draft-audio-progress.draft-local-workflow .draft-workflow-group[data-audio-workflow-section]{margin:0!important}
.cel-drafts .draft-audio-progress.draft-local-workflow .draft-workflow-group[data-audio-workflow-section][data-actionable=true]:not([open])>summary>strong{color:#b43c3c!important}
.cel-drafts .draft-audio-progress.draft-local-workflow .draft-workflow-group[data-audio-workflow-section][data-actionable=true]:not([open])>summary>strong:before{content:"➜";color:#c44545;font-size:16px;line-height:1}
.cel-drafts .draft-audio-artwork-fields{border:0;padding:0;margin:16px 0 0;min-width:0}.cel-drafts .draft-audio-artwork-fields[hidden]{display:none!important}.cel-drafts .draft-audio-artwork-fields:disabled{opacity:.55}
.cel-drafts .draft-audio-artwork-fields .draft-cover-compact{display:block;margin:0 0 8px}.cel-drafts .draft-audio-artwork-fields .draft-cover-compact .draft-cover-choice{grid-template-columns:minmax(0,1fr);gap:5px;padding:8px 10px}.cel-drafts .draft-audio-artwork-fields .draft-cover-preview{display:none!important}.cel-drafts .draft-audio-artwork-fields .draft-cover-choice>strong{font-size:13px;color:#75421f}
.cel-drafts .draft-audio-artwork-fields .draft-cover-workspace{padding:10px!important;margin:0;border:1px solid #e8dfd3;border-radius:9px;background:#faf7f1}.cel-drafts .draft-audio-artwork-fields .draft-cover-workspace>h3{margin:0 0 8px;font-size:13px;color:#75421f}.cel-drafts .draft-audio-artwork-fields .draft-cover-drawing{display:grid;grid-template-columns:minmax(0,1fr);gap:9px}.cel-drafts .draft-audio-artwork-fields .draft-cover-milestones{display:none!important}
.cel-drafts .draft-audio-artwork-fields .draft-cover-assets{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));align-items:start;gap:10px;max-width:720px}.cel-drafts .draft-audio-artwork-fields .draft-cover-assets .draft-media-slot{min-width:0;box-sizing:border-box;padding:8px;background:#fff;border:1px solid #e8dfd3;border-radius:8px}.cel-drafts .draft-audio-artwork-fields .draft-cover-assets .draft-media-slot>strong{font-size:12px;line-height:1.4;min-height:32px;display:block;color:#75421f}.cel-drafts .draft-audio-artwork-fields .draft-cover-assets .media-preview{min-height:0;height:138px;aspect-ratio:auto;display:grid;place-items:center;text-align:center;padding:5px;box-sizing:border-box;font-size:11px;overflow:hidden}.cel-drafts .draft-audio-artwork-fields .draft-cover-assets .media-preview img{max-height:100%;max-width:100%;width:100%;height:100%;object-fit:contain;margin:0}.cel-drafts .draft-audio-artwork-fields .draft-cover-assets .button{font-size:11px;min-height:26px;line-height:24px;padding:0 6px;margin-top:5px}.cel-drafts .draft-audio-artwork-fields .draft-reference-download{grid-column:1/-1;grid-row:auto;justify-self:start;margin:0}
.cel-drafts .draft-audio-artwork-fields .draft-cover-workspace>h3,.cel-drafts .draft-audio-artwork-fields .draft-cover-drawing>div:first-child:not(.draft-cover-assets){display:none!important}
.cel-drafts .draft-audio-library .draft-audio-compact .draft-audio-meta>.draft-editorial-label,.cel-drafts .draft-audio-library .draft-audio-compact .draft-audio-checks{display:none!important}
.cel-drafts .draft-audio-library .draft-audio-compact .draft-audio-download .dashicons,.cel-drafts .draft-audio-library .draft-audio-compact .draft-audio-gear .dashicons{color:#75421f}
@media(min-width:1200px){.cel-drafts .draft-audio-header.is-writing .draft-heading{grid-template-columns:minmax(0,3fr) minmax(0,2fr);gap:22px;align-items:start}}
.cel-drafts .draft-audio-header .draft-audio-progress .draft-workflow-row>span:first-child{min-width:0;white-space:normal;overflow-wrap:break-word}
.cel-drafts .draft-quick-play[hidden],.cel-drafts .draft-quick-player[hidden]{display:none!important}
.cel-drafts .draft-audio-library .draft-audio-role-head{margin-bottom:8px}.cel-drafts .draft-audio-library .draft-audio-role-head>strong{font-size:14px;font-weight:700}.cel-drafts .draft-audio-library .draft-audio-role-group{padding:10px 12px}.cel-drafts .draft-audio-library .draft-audio-role-empty{text-align:center;border:1px dashed #ded4c8;border-radius:7px;padding:8px;margin:0}
.cel-drafts .draft-audio-library .draft-audio-compact .draft-audio-annotations{border:0;background:transparent;padding:0;margin:6px 0 0}.cel-drafts .draft-audio-note-actions{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}.cel-drafts .draft-audio-note-actions .button{display:inline-flex;align-items:center;gap:5px;font-size:12px;min-height:28px;line-height:24px;padding:0 8px;color:#75421f}.cel-drafts .draft-audio-note-actions .draft-annotation-open{background:transparent;border-color:transparent;padding-left:0}.cel-drafts .draft-annotation-count{font-size:11px;background:#f0e8dd;padding:0 6px;border-radius:10px;line-height:20px;white-space:nowrap}.cel-drafts .draft-audio-note-actions .dashicons{font-size:15px;width:15px;height:15px;color:#75421f}
.cel-drafts dialog.draft-file-dialog{position:fixed;inset:0;width:min(640px,92vw);max-width:92vw;max-height:86vh;overflow:auto;box-sizing:border-box;margin:auto;padding:20px;background:#fffaf6;border:1px solid #e8dfd3;border-radius:12px;color:#75421f;box-shadow:0 14px 40px #392a2033;z-index:100001}.cel-drafts dialog.draft-file-dialog:not([open]){display:none!important}.cel-drafts dialog.draft-file-dialog::backdrop{background:#30282066}.cel-drafts .draft-file-dialog-head{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px}.cel-drafts .draft-file-dialog-head h3{margin:0;font-size:17px;color:#75421f}.cel-drafts .draft-file-dialog-head .button{font-size:19px;min-height:28px;line-height:24px;padding:0 8px}.cel-drafts .draft-file-dialog .button-primary{background:#75421f;border-color:#75421f;color:#fff}.cel-drafts .draft-file-dialog .dashicons{color:inherit}.cel-drafts .draft-file-dialog .draft-dialog-file-name{font-size:12px;color:#786354;margin:0 0 12px} .cel-drafts .draft-annotation-pinned-player{position:sticky;top:-20px;z-index:10;background:#fffaf6;padding:20px 0 10px;margin:-20px 0 0;box-shadow:0 6px 8px -7px #50382045}.cel-drafts .draft-dialog-audio-controls{display:flex;align-items:center;gap:8px;flex-wrap:wrap;background:#f2ece4;border-radius:8px;padding:10px}.cel-drafts .draft-dialog-audio-controls input[type=range]{flex:1;min-width:80px;accent-color:#75421f}.cel-drafts .draft-dialog-audio-controls .draft-audio-time{margin:0;font-variant-numeric:tabular-nums}.cel-drafts .draft-dialog-audio-controls .button{font-size:12px;min-height:28px}.cel-drafts .draft-file-dialog .draft-annotation-remaining{font-weight:600;margin:12px 0 6px}.cel-drafts .draft-file-dialog .draft-annotation-empty{color:#786354;font-size:12px;text-align:center;padding:12px}.cel-drafts .draft-file-dialog .draft-annotation-empty[hidden]{display:none!important}.cel-drafts .draft-file-dialog .draft-annotation{display:grid;grid-template-columns:1fr auto auto;gap:7px;border:1px solid #e8dfd3;background:#fff;border-radius:8px;padding:10px;margin-top:8px}.cel-drafts .draft-file-dialog .draft-annotation textarea{grid-column:1/-1;grid-row:2;min-height:65px!important;width:100%;margin:0!important}.cel-drafts .draft-file-dialog .draft-annotation-seek{justify-self:start;color:#a85722}.cel-drafts .draft-file-dialog .draft-annotation-done{font-size:12px}.cel-drafts .draft-file-dialog .draft-annotation:has(.draft-annotation-done input:checked){background:#e5f5e8;opacity:1}.cel-drafts .draft-file-dialog .draft-annotation:has(.draft-annotation-done input:checked) textarea{color:#507456}.cel-drafts .draft-file-dialog .draft-dialog-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:15px}.cel-drafts .draft-file-dialog .draft-audio-meta{display:block;margin:0 0 12px}.cel-drafts .draft-file-dialog .draft-audio-note{width:100%;min-height:70px}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-summary{display:grid;grid-template-columns:24px minmax(0,1fr) 28px 28px;align-items:center}
.cel-drafts .draft-audio-library .draft-audio-summary .draft-file-player{grid-column:1/-1;grid-row:2}
.cel-drafts .draft-audio-library .draft-audio-summary .draft-audio-download{grid-column:3;grid-row:1}.cel-drafts .draft-audio-library .draft-audio-summary .draft-audio-gear{grid-column:4;grid-row:1}
.cel-drafts .draft-audio-library .draft-audio-title-line{display:flex;align-items:center;gap:8px 12px;flex-wrap:wrap;min-width:0}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-version-toggle{border-radius:5px;transition:background-color .15s ease;color:#75421f!important}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-version-toggle:hover{background:#f8eee2!important;color:#75421f!important;box-shadow:none!important}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-version-toggle:hover :is(strong,span),.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-title .media-name:hover{background:transparent!important;color:#75421f!important;box-shadow:none!important}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-version-toggle:focus-visible{outline:2px solid #dca16a;outline-offset:2px}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-title ::selection{background:#f3dcc3;color:#633419}
.cel-drafts .draft-audio-library .draft-audio-version-toggle{display:inline-flex;align-items:center;gap:4px;min-width:0;max-width:100%;border:0;background:transparent;padding:0;text-align:left;color:#75421f;cursor:pointer}
.cel-drafts .draft-audio-library .draft-audio-version-toggle .dashicons{font-size:13px;width:13px;height:13px;flex:none;color:#90785f}
.cel-drafts .draft-audio-library .draft-audio-version-approved{display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:500;white-space:nowrap;margin:0;color:#786354;cursor:pointer}
.cel-drafts .draft-audio-library .draft-audio-version-approved input{margin:0;width:14px;height:14px;min-width:14px;accent-color:#478355}
.cel-drafts .draft-audio-library .draft-audio-compact[data-version-approved=true] .draft-audio-version-approved{color:#2f6a3b;font-weight:600}
.cel-drafts .draft-audio-library .draft-audio-compact[data-version-expanded=false] .draft-audio-version-toggle .dashicons{transform:rotate(-90deg)}
.cel-drafts .draft-audio-library .draft-audio-compact[data-version-expanded=false] .draft-file-player,.cel-drafts .draft-audio-library .draft-audio-compact[data-version-expanded=false] .draft-audio-note-actions{display:none!important}
.cel-drafts .draft-audio-library .draft-audio-compact[data-version-expanded=false]>.draft-audio-annotations:not(:has(dialog[open])){margin:0;padding:0}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-compact[data-version-expanded=false]{padding:6px 8px!important}
.cel-drafts .draft-status[data-status=audio_production],.cel-drafts .draft-status[data-status=book_production],.cel-drafts .draft-status[data-status=combined_production],.cel-drafts .draft-status[data-status=adaptation_pending]{background:#fff0dd;color:#9a501d}
.cel-drafts .draft-status[data-status=ready]:before{content:"✓ ";color:#35623c}
.cel-drafts .draft-audio-step-edit .draft-step-remove{display:inline-flex;align-items:center;justify-content:center;min-width:28px;color:#a64b45;border-color:#e5cdc5;background:#fff}.cel-drafts .draft-audio-step-edit .draft-step-remove:hover{color:#8e302b;background:#fbe9e7;border-color:#d6a29c}.cel-drafts .draft-step-remove .dashicons{font-size:15px;width:15px;height:15px}
.cel-drafts .draft-audio-extra-fields{border:0;padding:0;margin:16px 0 0;min-width:0}.cel-drafts .draft-audio-extra-fields[hidden],.cel-drafts .draft-pub-pick[hidden],.cel-drafts .draft-pub-date[hidden]{display:none!important}.cel-drafts .draft-pub-card{background:#faf7f1;border:1px solid #e8dfd3;border-radius:10px;padding:13px;margin:0 0 12px;min-width:0}.cel-drafts .draft-pub-card h3{margin:0 0 10px;color:#75421f;font-size:14px}.cel-drafts .draft-pub-heading,.cel-drafts .draft-pub-line{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}.cel-drafts .draft-pub-heading>span{font-size:12px;color:#75421f}.cel-drafts .draft-pub-line{padding:9px 0;border-bottom:1px solid #e8dfd3}.cel-drafts .draft-pub-line:last-child{border:0}.cel-drafts .draft-pub-line>span,.cel-drafts .draft-pub-card small{display:block;color:#786354;font-size:12px}.cel-drafts .draft-pub-line select{max-width:65%;min-width:135px}.cel-drafts .draft-pub-picker{margin:10px 0;border:1px solid #e8dfd3;background:#fff;border-radius:7px;padding:9px}.cel-drafts .draft-pub-picker summary{font-weight:600;color:#75421f;cursor:pointer}.cel-drafts .draft-pub-search{width:100%;margin:8px 0}.cel-drafts .draft-pub-pick-list{max-height:210px;overflow:auto}.cel-drafts .draft-pub-pick{display:flex;gap:8px;align-items:center;padding:7px;border-bottom:1px solid #eee6db}.cel-drafts .draft-pub-pick small{font-size:11px}.cel-drafts .draft-pub-cover-activity{padding:10px;border:1px solid #e8dfd3;border-radius:8px;background:#fff;margin-bottom:10px}.cel-drafts .draft-pub-coloring-preview img{max-width:110px;max-height:110px;object-fit:contain;display:block;margin:8px 0}.cel-drafts .draft-pub-character-picker .draft-pub-pick-list{max-height:300px;display:grid;gap:6px;padding:1px;margin-bottom:8px}.cel-drafts .draft-pub-character-picker .draft-pub-character{display:flex;align-items:center;gap:10px;padding:7px 9px;margin:0;border:1px solid #e8dfd3;border-radius:8px;background:#fff;cursor:pointer}.cel-drafts .draft-pub-character-picker .draft-pub-character:has(input:checked){background:#fcf1df;border-color:#dfa55d}.cel-drafts .draft-pub-character-thumb{width:44px;height:44px;border-radius:6px;overflow:hidden;display:grid;place-items:center;flex:none;color:#a65c29;background:#f8f2ea}.cel-drafts .draft-pub-character-thumb img{width:100%;height:100%;object-fit:contain;display:block}.cel-drafts .draft-pub-character-copy{flex:1;min-width:0;color:#4f3929}.cel-drafts .draft-pub-character-copy strong{display:block;font-size:13px;font-weight:600}.cel-drafts .draft-pub-character-copy small{margin-top:2px}.cel-drafts .draft-pub-character-picker .draft-pub-character input{margin:0 2px 0 0;accent-color:#44764c;flex:none}.cel-drafts .draft-pub-character-picker .draft-pub-character input:checked{background:#44764c;border-color:#44764c}.cel-drafts .draft-pub-character-picker .draft-pub-character input:checked:before{filter:brightness(0) invert(1)}.cel-drafts .draft-pub-activities-dialog{width:min(720px,92vw);max-height:85vh;box-sizing:border-box}.cel-drafts .draft-pub-activities-search{width:100%;margin:8px 0}.cel-drafts .draft-pub-activities-filter{margin-bottom:8px}.cel-drafts .draft-pub-activities-list{max-height:50vh;overflow:auto}.cel-drafts .draft-pub-activity-option[hidden]{display:none!important}.cel-drafts .draft-pub-activities-summary>.draft-pub-content-item{padding:5px 8px}.cel-drafts .draft-pub-activity-choice{display:block;padding:7px 10px;font-size:12px;color:#75421f}.cel-drafts .draft-pub-check{padding:6px;color:#b43c3c}.cel-drafts .draft-pub-check[data-ready=true]{color:#2f6a3b}.cel-drafts .draft-pub-buttons{display:flex;flex-wrap:wrap;gap:7px;margin:12px 0}.cel-drafts .draft-pub-card>label:not(.draft-pub-line){display:block;margin:8px 0}.cel-drafts .draft-pub-card>label select,.cel-drafts .draft-pub-date input{display:block;margin-top:5px}
.cel-drafts .draft-pub-summary-preview{font-size:12px;line-height:1.55;color:#786354;background:#fff;border-radius:6px;padding:8px;margin:6px 0}
.cel-drafts .draft-activity-quick-create[hidden],.cel-drafts #cel-add-activity[hidden]{display:none!important}.cel-drafts .draft-activity-quick-create{border:1px solid #e8dfd3;border-radius:9px;background:#fff;padding:14px;margin:10px 0}.cel-drafts .draft-activity-quick-create label{display:block;font-size:12px;font-weight:600;color:#75421f;margin:10px 0}.cel-drafts .draft-activity-quick-create input,.cel-drafts .draft-activity-quick-create select{display:block;width:100%;max-width:100%;box-sizing:border-box;font-size:14px!important;font-weight:400!important;min-height:36px;margin-top:5px;border:1px solid #dfd5c9!important;border-radius:6px;background:#fff;padding:6px 9px!important}.cel-drafts .draft-audio-extra-fields .draft-act-title-input,.cel-drafts .draft-audio-extra-fields .draft-custom-type-name{font-size:14px!important;font-weight:400!important;border:1px solid #dfd5c9!important;border-radius:6px;padding:7px 9px!important;min-height:36px}.cel-drafts .draft-audio-extra-fields .draft-activity-grid{gap:12px}.cel-drafts .draft-audio-extra-fields .draft-asset-fields{gap:8px}.cel-drafts .draft-audio-extra-fields .draft-activity-optional{border:1px solid #e8dfd3;border-radius:7px;padding:8px;background:#fff}.cel-drafts .draft-audio-extra-fields .draft-activity-optional summary{cursor:pointer;color:#75421f;font-size:12px;font-weight:500}.cel-drafts .draft-audio-extra-fields .draft-activity-optional[open]>summary{margin-bottom:8px}.cel-drafts .draft-audio-extra-fields .draft-activity-inherited{font-size:11px;color:#786354;margin:12px 0 8px}.cel-drafts .draft-audio-extra-fields .draft-activity-inherited .dashicons{font-size:14px;width:14px;height:14px}.cel-drafts .draft-audio-extra-fields .draft-act-settings .dashicons{color:#75421f}.cel-drafts .draft-audio-extra-fields .draft-activity-compact{background:#fff;margin:8px 0;border-radius:8px}.cel-drafts .draft-audio-extra-fields .draft-activity-compact .draft-ill-description{max-height:2.8em;overflow:hidden}.cel-drafts .draft-audio-extra-fields .draft-activity-compact .draft-ill-status-label select{font-size:12px;min-height:28px}.cel-drafts .draft-audio-extra-fields .draft-pub-card .button-primary{background:#75421f;color:#fff;border-color:#75421f}
.cel-drafts .draft-existing-activities{background:#faf7f1;border:1px solid #e8dfd3;border-radius:10px;padding:13px;margin:12px 0}.cel-drafts .draft-existing-heading{display:flex;justify-content:space-between;align-items:center;gap:8px}.cel-drafts .draft-existing-heading h3{margin:0;color:#75421f}.cel-drafts .draft-existing-count{font-size:12px;color:#786354;white-space:nowrap}.cel-drafts .draft-existing-activities .draft-pub-search{width:100%;min-height:36px;border:1px solid #ded5c9;border-radius:7px;background:#fff;padding:6px 10px}.cel-drafts .draft-existing-filters{display:flex;gap:6px;margin:0 0 10px}.cel-drafts .draft-existing-filters .button{color:#75421f;border-color:#e2d3c4;background:#fffaf3;border-radius:7px}.cel-drafts .draft-existing-filters .button[aria-pressed=true]{background:#e98932;border-color:#e98932;color:#fff}.cel-drafts .draft-existing-activities .draft-pub-pick-list{display:grid;gap:7px;max-height:350px;overflow:auto;padding:1px}.cel-drafts .draft-existing-activities .draft-existing-activity{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid #e4d9ca;border-radius:8px;padding:8px;cursor:pointer;min-width:0}.cel-drafts .draft-existing-activities .draft-existing-activity[data-linked=true]{border-color:#b9d1bc;background:#f3f8f2}.cel-drafts .draft-existing-activity[hidden],.cel-drafts .draft-existing-empty[hidden]{display:none!important}.cel-drafts .draft-existing-thumb{width:56px;height:56px;display:grid;place-items:center;flex:none;border-radius:7px;overflow:hidden;background:#f2e9dc;color:#a96b38}.cel-drafts .draft-existing-thumb img{width:100%;height:100%;object-fit:cover}.cel-drafts .draft-existing-copy{flex:1;min-width:0;overflow-wrap:anywhere}.cel-drafts .draft-existing-copy strong{font-size:13px;color:#5d4433}.cel-drafts .draft-existing-select{display:flex;align-items:center;gap:5px;font-size:12px;color:#75421f;white-space:nowrap}.cel-drafts .draft-existing-activity[data-linked=true] .draft-existing-select{color:#2f6a3b}.cel-drafts .draft-existing-select input{margin:0}.cel-drafts .draft-existing-empty{padding:10px;text-align:center;color:#897a6d}.cel-drafts .draft-existing-private{margin-top:12px;color:#75421f}.cel-drafts .draft-existing-private summary{cursor:pointer;padding:7px 0}.cel-drafts .draft-existing-private .draft-pub-pick-list{margin-top:6px}
.cel-drafts .draft-activity-drawing{border-top:1px solid #e6d9cc;margin-top:12px;padding-top:10px}.cel-drafts .draft-activity-drawing-heading{display:flex;align-items:center;justify-content:space-between;gap:8px;color:#75421f;padding:3px 4px 8px;font-size:13px}.cel-drafts .draft-activity-drawing-heading strong{min-width:0;overflow-wrap:anywhere}.cel-drafts .draft-activity-drawing-count{white-space:nowrap;font-weight:600}.cel-drafts #cel-activity-progress-fields .draft-activity-drawing[data-activity-collapsed=true]>.draft-workflow-row{display:none!important}.cel-drafts #cel-activity-progress-fields .draft-activity-drawing[data-activity-complete=true] .draft-activity-drawing-heading{background:#f1f8f2;border-radius:6px;color:#35623c;padding:8px}.cel-drafts #cel-activity-progress-fields .draft-activity-drawing[data-activity-complete=true] .draft-activity-drawing-percent{color:#35623c}.cel-drafts .draft-activity-fold-toggle{flex:0 0 28px;width:28px;min-height:28px!important;padding:0!important;display:inline-grid;place-items:center}.cel-drafts .draft-activity-fold-toggle[hidden]{display:none!important}.cel-drafts .draft-activity-fold-toggle .dashicons{font-size:15px;width:15px;height:15px}.cel-drafts .draft-activity-drawing .draft-workflow-row{margin-bottom:4px}
.cel-drafts .draft-linked-top-actions{position:sticky;top:calc(var(--wp-admin--admin-bar--height,32px) + 8px);z-index:10;background:#fff!important;box-shadow:0 3px 12px #50341e15;margin-bottom:12px}.cel-drafts .draft-linked-top-actions .draft-activity-action-bar{margin:0}.cel-drafts .draft-linked-white{background:#fff!important;box-shadow:0 4px 14px #50341e16!important}.cel-drafts .draft-book-step-recap{display:grid;gap:6px;margin-bottom:12px}.cel-drafts .draft-book-step-recap h4{margin:4px 0;color:#75421f}.cel-drafts .draft-book-step-fold{border:1px solid #e8dfd3;border-radius:8px;background:#faf7f1}.cel-drafts .draft-book-step-fold[data-complete=true]{background:#eff5ed}.cel-drafts .draft-book-step-fold summary{display:flex;align-items:center;gap:8px;padding:8px;cursor:pointer;list-style:none;font-size:12px}.cel-drafts .draft-book-step-fold summary>strong:first-child{flex:1;min-width:0}.cel-drafts .draft-book-step-fold summary small{white-space:nowrap}.cel-drafts .draft-book-step-fold[open] summary .dashicons{transform:rotate(180deg)}.cel-drafts .draft-book-step-content{padding:0 8px 8px;display:grid;gap:4px}.cel-drafts .draft-book-step-line{display:flex;justify-content:space-between;gap:8px;background:#fff;border:1px solid #e8dfd3;border-radius:6px;padding:5px 7px;font-size:12px}.cel-drafts .draft-book-step-line small[data-state=validated]{color:#397447}.cel-drafts .draft-book-step-content .button{justify-self:end;font-size:12px}.cel-drafts .draft-illustration-gallery #cel-illustration-rows{display:grid;gap:8px;margin-top:12px}.cel-drafts .draft-illustration-gallery .draft-coloring-line{display:none!important}.cel-drafts .draft-illustration-gallery .draft-ill-summary{align-items:center}.cel-drafts .draft-book-activity-summary{margin:8px 0 12px}.cel-drafts .draft-book-activity-track{height:6px;border-radius:8px;background:#e8e1d6;overflow:hidden}.cel-drafts .draft-book-activity-track span{display:block;height:100%;background:#91a584}.cel-drafts .draft-book-activity-counts{display:flex;flex-wrap:wrap;gap:6px 16px;justify-content:space-between;font-size:12px;margin-top:7px}.cel-drafts .draft-book-activity-entry{border:1px solid #e8dfd3;border-radius:8px;background:#faf7f1;padding:10px;margin:8px 0}.cel-drafts .draft-book-activity-buttons{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:8px}.cel-drafts .draft-book-activity-buttons .button{font-size:12px}.cel-drafts .draft-book-missing{color:#b42328!important}.cel-drafts .draft-book-published{color:#397447}.cel-drafts .draft-linked-book-layout .draft-shared-activities-workflow{position:sticky;top:120px;max-height:calc(100vh - 140px);overflow:auto}.cel-drafts .draft-activity-action-bar{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:12px 0}.cel-drafts .draft-activity-action-bar .button{border-radius:7px}.cel-drafts .draft-activity-action-bar .dashicons{font-size:15px;width:15px;height:15px;vertical-align:middle}.cel-drafts .draft-linked-activity-list{display:grid;gap:8px;margin:10px 0}.cel-drafts .draft-linked-activity-list:empty{display:none}.cel-drafts .draft-linked-activity{display:flex;align-items:center;gap:10px;border:1px solid #e4d9ca;background:#fff;border-radius:8px;padding:8px}.cel-drafts .draft-linked-remove.button{font-size:12px}.cel-drafts .draft-linked-publish.button{background:#75421f;color:#fff;border-color:#75421f;font-size:12px;flex:none;white-space:nowrap}.cel-drafts .draft-linked-publish[hidden]{display:none!important}.cel-drafts .draft-owned-detach-wrap{gap:7px}.cel-drafts .draft-linked-activity{flex-wrap:wrap}.cel-drafts .draft-linked-remove{color:#75421f;border-color:#e4d9ca;font-size:18px;line-height:24px;padding:0 9px}.cel-drafts dialog.draft-existing-dialog{width:min(720px,92vw)}.cel-drafts dialog.draft-activity-quick-create{width:min(520px,92vw);margin:auto}.cel-drafts dialog.draft-activity-quick-create textarea{display:block;width:100%;margin-top:5px;border:1px solid #dfd5c9;border-radius:6px;padding:8px;font-weight:400}.cel-drafts .draft-existing-dialog .draft-existing-activities{margin:8px 0 0}.cel-drafts .draft-file-dialog .draft-dialog-actions .button-primary{background:#75421f;border-color:#75421f;color:#fff}
.cel-drafts .draft-audio-header .draft-title-with-play>.draft-activity-action-bar{display:none}
.cel-drafts .draft-audio-header.is-activities-section .draft-title-field>label[for="cel-draft-title"],.cel-drafts .draft-audio-header.is-activities-section .draft-title-with-play>#cel-draft-title,.cel-drafts .draft-audio-header.is-activities-section .draft-title-with-play>.draft-quick-play{display:none!important}
.cel-drafts .draft-audio-header.is-activities-section .draft-title-with-play>.draft-activity-action-bar{display:flex;flex:1;min-width:0;margin:0;gap:8px;align-items:center;flex-wrap:wrap}
.cel-drafts .draft-audio-header .draft-activity-action-bar .button-primary{background:#75421f;color:#fff;border-color:#75421f}
.cel-drafts .draft-audio-header .draft-activity-action-bar .dashicons{color:#75421f}
.cel-drafts .draft-audio-header .draft-activity-action-bar .button:disabled{opacity:.5;cursor:not-allowed}
.cel-drafts .draft-audio-header.is-activities-section .draft-title-with-play{align-items:center;flex-wrap:wrap}
.cel-drafts dialog.draft-activity-quick-create{width:min(720px,92vw)}.cel-drafts .draft-quick-media-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:12px 0}.cel-drafts .draft-quick-media{border:1px solid #e8dfd3;border-radius:8px;padding:10px;background:#fff;min-width:0}.cel-drafts .draft-quick-media strong{font-size:13px;color:#75421f}.cel-drafts .draft-quick-media-preview{background:#f5eee4;min-height:105px;border-radius:6px;display:flex;align-items:center;justify-content:center;text-align:center;padding:8px;margin:8px 0;color:#897a6d;font-size:12px;overflow-wrap:anywhere}.cel-drafts .draft-quick-media-preview img{max-width:100%;max-height:150px;object-fit:contain;display:block}.cel-drafts .draft-quick-media-buttons{display:flex;gap:6px;flex-wrap:wrap}.cel-drafts .draft-quick-media-remove[hidden]{display:none!important}.cel-drafts .draft-quick-pdf{margin-bottom:12px}.cel-drafts .draft-quick-pdf .draft-quick-media-preview{min-height:30px;justify-content:flex-start}.cel-drafts dialog.draft-activity-quick-create :is(input,textarea,select):focus{outline:none;border-color:#b86c32!important;box-shadow:0 0 0 1px #b86c32!important}@media(max-width:480px){.cel-drafts .draft-quick-media-grid{grid-template-columns:1fr}}
.cel-drafts .draft-activity-compact .draft-activity-summary-with-choice{grid-template-columns:20px 64px minmax(0,1fr) minmax(100px,160px) 38px;gap:8px;align-items:center}
.cel-drafts .draft-activity-summary-with-choice>.draft-pub-activity-choice{display:flex;align-items:center;justify-content:center;padding:0;margin:0;cursor:pointer}
.cel-drafts .draft-activity-summary-with-choice>.draft-pub-activity-choice input{margin:0;width:16px;height:16px;accent-color:#75421f}
.cel-drafts .draft-activity-summary-with-choice>.draft-pub-activity-choice input:checked{background:#75421f;border-color:#75421f}
.cel-drafts .draft-activity-summary-with-choice>.draft-pub-activity-choice input:checked:before{filter:brightness(0) invert(1)}
@media(max-width:600px){.cel-drafts .draft-activity-compact .draft-activity-summary-with-choice{grid-template-columns:20px 48px minmax(0,1fr) 32px}.cel-drafts .draft-activity-summary-with-choice>.draft-ill-status-label{grid-column:3;grid-row:2}.cel-drafts .draft-activity-summary-with-choice>.draft-act-settings{grid-column:4;grid-row:1}}
.cel-drafts .draft-activity-pdf-name{display:flex;align-items:center;justify-content:center;gap:6px;flex-wrap:wrap;font-size:12px;color:#75421f;overflow-wrap:anywhere;max-width:100%}.cel-drafts .draft-activity-pdf-name .dashicons{color:#75421f}.cel-drafts .draft-activity-file-slot .media-preview{flex-direction:column;gap:6px}.cel-drafts .draft-activity-file-slot .button{margin-top:5px}
.cel-drafts .draft-pub-cover-files{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:8px 0;max-width:480px}
.cel-drafts .draft-pub-cover-file{background:#fff;border:1px solid #e8dfd3;border-radius:8px;padding:10px;min-width:0}
.cel-drafts .draft-pub-cover-file>strong{font-size:13px;color:#75421f}
.cel-drafts .draft-pub-cover-file-preview{display:flex;align-items:center;justify-content:center;height:138px;box-sizing:border-box;background:#f5eee4;border-radius:7px;margin:6px 0;padding:5px;color:#897a6d;font-size:12px;text-align:center;overflow:hidden}
.cel-drafts .draft-pub-cover-file-preview img{display:block;width:100%;height:100%;max-width:none;max-height:none;object-fit:contain;margin:0}
.cel-drafts .draft-pub-cover-file p{font-size:11px;color:#786354;margin:6px 0 0}
.cel-drafts .draft-audio-header :is(.draft-pub-card,.draft-pub-cover-activity,.draft-pub-cover-file,.draft-activity-compact,.draft-linked-activity,.draft-audio-role-group,.draft-audio-compact,.draft-media-slot,.draft-workflow-group,.draft-identity-classification-box),.cel-drafts .draft-activity-quick-create .draft-quick-media,.cel-drafts .draft-existing-dialog .draft-existing-activity{box-shadow:0 2px 6px rgba(80,52,30,.075)}
.cel-drafts .draft-audio-header :is(.draft-pub-card,.draft-workflow-group,.draft-audio-role-group){box-shadow:0 3px 9px rgba(80,52,30,.09)}
@media(max-width:480px){.cel-drafts .draft-pub-cover-files{grid-template-columns:repeat(2,minmax(0,1fr))}.cel-drafts .draft-pub-cover-file-preview{height:100px}.cel-drafts .draft-pub-cover-file{padding:7px}}
.cel-drafts .draft-activity-icon-values{display:inline-flex;flex-direction:row;align-items:center;gap:6px;white-space:nowrap}.cel-drafts .draft-format-activity .draft-activity-icon-count{border-left:1px solid #d8cbb9;padding-left:6px;color:#80664c}.cel-drafts .draft-format-activity .draft-activity-icon-count{white-space:nowrap!important}.cel-drafts .draft-activity-icon-count{font-size:9px;line-height:1.15;font-weight:500}.cel-drafts .draft-stable-header .draft-title-with-play .draft-activity-icon-count{font-size:10px;font-weight:500}.cel-drafts .draft-cover-required{display:flex;gap:5px;align-items:center;color:#75421f;font-size:12px;margin:8px 0}
@media(max-width:600px){.cel-drafts .draft-audio-artwork-fields .draft-cover-assets{grid-template-columns:repeat(auto-fit,minmax(min(135px,100%),1fr))}.cel-drafts .draft-audio-artwork-fields .draft-cover-assets .media-preview{height:110px}}
.cel-drafts .draft-audio-header.is-publish-section .draft-heading{display:block!important}.cel-drafts .draft-audio-header.is-publish-section #cel-audio-progress-fields{display:none!important}.cel-drafts .draft-publish-layout{display:grid;grid-template-columns:minmax(0,3fr) minmax(0,2fr);gap:16px;align-items:start}.cel-drafts .draft-publish-layout .draft-pub-card{padding:16px;margin-bottom:14px}.cel-drafts .draft-publish-layout .draft-pub-card h3{font-size:15px;margin-bottom:10px}.cel-drafts .draft-publish-layout .draft-pub-heading h3{margin:0}.cel-drafts .draft-publish-layout .draft-pub-heading{margin-bottom:10px}.cel-drafts .draft-pub-linked{color:#397447;font-size:12px}.cel-drafts .draft-publish-main .draft-pub-title-preview,.cel-drafts .draft-publish-main .draft-pub-summary-preview{display:block;width:100%;box-sizing:border-box;border:1px solid #e3d9cd;border-radius:7px;background:#fff;color:#5d4433;padding:9px!important;font-size:13px!important;font-weight:400!important;margin:5px 0 12px}.cel-drafts .draft-pub-content-item{display:flex;align-items:center;gap:9px;padding:10px;background:#fff;border:1px solid #e8dfd3;border-radius:8px;margin:8px 0;min-width:0}.cel-drafts .draft-pub-content-copy{flex:1;min-width:0;overflow-wrap:anywhere}.cel-drafts .draft-pub-content-copy strong{font-size:13px;color:#4f3929}.cel-drafts .draft-pub-content-copy select{display:block;width:100%;margin-top:5px}.cel-drafts .draft-pub-content-item>.button{flex:none}.cel-drafts .draft-pub-tile{background:#f3e7d8;border-radius:7px;width:33px;height:33px;display:grid;place-items:center;flex:none;color:#a65c29}.cel-drafts .draft-pub-tax-chips{display:flex;flex-wrap:wrap;gap:4px;margin-top:5px}
.cel-drafts .draft-publish-layout .draft-pub-missing,.cel-drafts .draft-publish-layout .draft-pub-tax-chips .draft-tag-empty,.cel-drafts .draft-publish-layout .draft-pub-check[data-ready=false]{color:#b42328!important;font-weight:600!important}
.cel-drafts .draft-publish-layout .draft-pub-tax-chips .draft-tag-empty::before{content:"✕ ";color:#b42328}
.cel-drafts .draft-publish-layout input.draft-pub-missing,.cel-drafts .draft-publish-layout textarea.draft-pub-missing{border-color:#d6aaa6!important;background:#fff8f7!important}
.cel-drafts .draft-publish-layout .draft-pub-missing::placeholder{color:#b42328!important;opacity:1}.cel-drafts .draft-pub-status{background:#f0e9df;border-radius:7px;padding:10px;margin-bottom:10px;color:#a85722}.cel-drafts .draft-pub-status[data-status=publish]{color:#397447;background:#e8f2e8}.cel-drafts .draft-publish-side .draft-pub-check{padding:10px;border:1px solid #e9c5c1;background:#fbe9e7;border-radius:7px;margin:6px 0}.cel-drafts .draft-publish-side .draft-pub-check[data-ready=true]{background:#fff;border-color:#e4ded5}.cel-drafts .draft-publish-side .draft-pub-information-review{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;font-weight:600}.cel-drafts .draft-publish-side .draft-pub-information-review select{width:auto;max-width:100%;min-height:28px;line-height:26px;margin:0;font-size:12px;font-weight:600;border:1px solid #d6aaa6;background-color:#fbe9e7;color:#a52e32;border-radius:6px}.cel-drafts .draft-publish-side .draft-pub-information-review[data-ready=true] select{background-color:#e8f2e8;color:#2f6a3b;border-color:#a6c5a9}.cel-drafts .draft-pub-progress{height:5px;background:#e8dfd5;border-radius:6px;margin:12px 0;overflow:hidden}.cel-drafts .draft-pub-progress span{display:block;height:100%;background:#60916a}.cel-drafts .draft-pub-changes:not(:empty){font-size:12px;color:#397447;margin:10px 0}.cel-drafts .draft-pub-changes[data-changed=true]{color:#a85722}.cel-drafts .draft-pub-changes ul{margin:5px 0 5px 18px;list-style:disc}.cel-drafts .draft-publish-layout .button-primary{background:#75421f;border-color:#75421f;color:#fff}.cel-drafts .draft-publish-layout .button-primary:disabled{opacity:.55}
.cel-drafts .draft-publication-settings{display:flex;flex-direction:column;gap:12px;padding:14px!important}
.cel-drafts .draft-publication-settings h3,.cel-drafts .draft-publication-settings p,.cel-drafts .draft-publication-settings>label{margin:0!important}
.cel-drafts .draft-publication-settings .draft-publication-hint{font-size:12px;line-height:1.55;color:#786354}
.cel-drafts .draft-publication-settings .draft-publication-mode,.cel-drafts .draft-publication-settings .draft-pub-date{font-size:12px;font-weight:600;color:#75421f}
.cel-drafts .draft-publication-settings select,.cel-drafts .draft-publication-settings input[type=datetime-local]{display:block;width:100%;max-width:100%;box-sizing:border-box;margin:5px 0 0;padding:5px 10px;min-height:36px;border:1px solid #d9cbbd;border-radius:7px;background-color:#fff;color:#543b2b;box-shadow:none}
.cel-drafts .draft-publication-settings select{padding-right:28px}
.cel-drafts .draft-publication-settings select:focus,.cel-drafts .draft-publication-settings input:focus{border-color:#a85722;box-shadow:0 0 0 1px #a85722;outline:none}
.cel-drafts .draft-publication-settings .draft-publication-primary{width:100%;min-height:40px;line-height:1.4;padding:8px 12px;border-radius:7px;font-size:13px;font-weight:600;white-space:normal;text-align:center}
.cel-drafts .draft-publication-preview{border-top:1px solid #e8dfd3;padding-top:10px}
.cel-drafts .draft-publication-preview summary{cursor:pointer;color:#75421f;font-size:12px;font-weight:600}
.cel-drafts .draft-publication-preview-actions{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(125px,100%),1fr));gap:7px;margin-top:9px}
.cel-drafts .draft-publication-preview-actions .button{display:flex;align-items:center;justify-content:center;gap:4px;white-space:normal;text-align:center;line-height:1.4;padding:7px 8px;min-height:34px;border-radius:6px;border-color:#dfd3c6;background:#fff;color:#75421f;font-size:12px}
.cel-drafts .draft-publication-preview-actions .dashicons{width:14px;height:14px;font-size:14px}
.cel-drafts .draft-publication-withdraw{border-top:1px solid #e8dfd3;padding-top:9px}
.cel-drafts .draft-publication-withdraw .button{border:0;background:transparent;color:#a5483e;box-shadow:none;padding:3px 0;min-height:26px;font-size:12px;text-align:left;white-space:normal}
.cel-drafts .draft-publication-withdraw .button:hover{text-decoration:underline;color:#8f302a}

@media(max-width:850px){.cel-drafts .draft-publish-layout{grid-template-columns:1fr}}
.cel-drafts .cel-adaptation-inactive:not(.draft-book-panel) .draft-audio-header,.cel-drafts .cel-adaptation-inactive #cel-adaptation-fields,.cel-drafts .draft-audio-panel:not(.draft-book-panel):has(#cel-adaptation-enabled:not(:checked)) .draft-audio-header,.cel-drafts .draft-audio-panel:has(#cel-adaptation-enabled:not(:checked)) #cel-adaptation-fields{opacity:.45;pointer-events:none;user-select:none}.cel-drafts .draft-audio-activation #cel-adaptation-enabled{accent-color:#75421f;border-color:#ad937a}.cel-drafts .draft-audio-activation #cel-adaptation-enabled:checked{background:#75421f;border-color:#75421f}.cel-drafts .draft-audio-activation #cel-adaptation-enabled:checked:before{filter:brightness(0) invert(1)}.cel-drafts .draft-audio-activation #cel-adaptation-enabled:focus{box-shadow:0 0 0 1px #75421f;outline:0}.cel-drafts .draft-audio-activation strong{color:#75421f}.cel-drafts .draft-shared-activities-layout{display:grid;grid-template-columns:minmax(0,3fr) minmax(0,2fr);gap:18px;margin-top:16px;align-items:start}.cel-drafts .draft-shared-activities-main{margin:0}.cel-drafts .draft-shared-activities-layout .draft-pub-card,.cel-drafts .draft-shared-activities-layout .draft-activity-compact{box-shadow:0 2px 6px rgba(80,52,30,.09)}.cel-drafts .draft-activity-destinations{display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center;font-size:12px;padding:8px 0;color:#75421f}.cel-drafts .draft-activity-destinations label{display:flex;align-items:center;gap:4px}.cel-drafts .draft-activity-destinations input{accent-color:#75421f}.cel-drafts .draft-activity-publish-actions{display:flex;align-items:center;gap:10px;margin:6px 0 12px}.cel-drafts .draft-shared-activities-workflow .draft-activity-drawing:first-child{border-top:0;margin-top:0}.cel-drafts .draft-shared-activities-workflow .draft-workflow-row{display:flex;align-items:center;justify-content:space-between;gap:8px;border:1px solid #e8dfd3;border-radius:7px;padding:5px 8px;background:#fff}.cel-drafts .draft-shared-activities-workflow .draft-workflow-row[data-future=false]:has(select:not([data-status=validated])){background:#fbe9e7;border-color:#efd0cc;color:#b43c3c}.cel-drafts .draft-shared-activities-workflow .draft-workflow-row[data-future=false]:has(select:not([data-status=validated]))>span:before{content:"➜ ";color:#b43c3c}.cel-drafts .draft-shared-activities-workflow .draft-workflow-row select{max-width:110px}.cel-drafts .draft-writing-next-actions{justify-content:center}
@media(max-width:850px){.cel-drafts .draft-shared-activities-layout{grid-template-columns:1fr}}
.cel-drafts .draft-cover-version-list{display:grid;gap:10px}.cel-drafts .draft-cover-version-head{display:flex;justify-content:space-between;align-items:center;gap:8px}.cel-drafts .draft-cover-version-toggle{display:flex;align-items:center;gap:6px;border:0;background:transparent;color:#75421f;padding:4px 0;cursor:pointer;text-align:left}.cel-drafts .draft-cover-version[data-version-expanded=false] .draft-cover-version-toggle .dashicons{transform:rotate(-90deg)}.cel-drafts .draft-cover-version-body{margin-top:10px}.cel-drafts .draft-cover-version-body[hidden]{display:none!important}.cel-drafts .draft-cover-version-approved{display:flex;align-items:center;gap:6px;color:#75421f;font-size:12px;white-space:nowrap}.cel-drafts .draft-cover-version-approved input{margin:0;accent-color:#75421f;border-color:#ad937a}.cel-drafts .draft-cover-version-approved input:checked{background:#75421f;border-color:#75421f}.cel-drafts .draft-cover-version-approved input:checked:before{filter:brightness(0) invert(1)}.cel-drafts .draft-cover-version-approved input:focus{box-shadow:0 0 0 1px #75421f;outline:0}.cel-drafts .draft-cover-version[data-version-approved=true]{border-color:#b9a18b}.cel-drafts .draft-cover-add-version{margin-top:10px;color:#75421f;border-color:#d6c6b6}
.cel-drafts .draft-story-back{margin-bottom:5px}.cel-drafts .draft-current-story{font-size:18px;line-height:1.3;font-weight:600;color:#75421f;margin:0 0 12px}.cel-drafts .draft-audio-header.is-artwork-section .draft-title-field>label[for="cel-draft-title"],.cel-drafts .draft-audio-header.is-artwork-section .draft-title-with-play>#cel-draft-title,.cel-drafts .draft-audio-header.is-artwork-section .draft-title-with-play>.draft-quick-play{display:none!important}.cel-drafts .draft-audio-header.is-artwork-section .draft-title-with-play{justify-content:flex-end;margin-bottom:8px;flex-wrap:wrap}
.cel-drafts .draft-pub-audio-file{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:5px 0 7px}.cel-drafts .draft-pub-audio-filename{font-size:13px;font-weight:500;overflow-wrap:anywhere;min-width:0;color:#5d4433}.cel-drafts .draft-pub-audio-valid{display:inline-flex;align-items:center;gap:3px;color:#397447;font-size:11px;font-weight:600;white-space:nowrap}.cel-drafts .draft-pub-audio-valid .dashicons{font-size:15px;width:15px;height:15px}.cel-drafts .draft-pub-audio-valid[hidden],.cel-drafts .draft-pub-audio-player[hidden]{display:none!important}.cel-drafts .draft-pub-audio-player{display:block;width:100%;height:34px;max-width:380px;margin-top:3px}.cel-drafts .draft-pub-audio-item{align-items:flex-start}.cel-drafts .draft-pub-audio-item>.draft-pub-tile{margin-top:5px}
.cel-drafts .draft-publish-layout .draft-pub-card{padding:10px 12px;margin-bottom:9px}.cel-drafts .draft-publish-layout .draft-pub-content-item{padding:5px 8px;gap:8px;margin:4px 0;min-height:0}.cel-drafts .draft-publish-layout .draft-pub-content-item .button,.cel-drafts .draft-publish-layout .draft-pub-heading .button{min-height:28px;line-height:26px;padding:0 9px;font-size:12px}.cel-drafts .draft-publish-layout .draft-pub-tile{width:26px;height:26px;font-size:17px}.cel-drafts .draft-publish-layout .draft-pub-content-copy{line-height:1.35}.cel-drafts .draft-publish-layout .draft-pub-content-copy small{margin:0}.cel-drafts .draft-publish-layout .draft-pub-heading{margin-bottom:5px}.cel-drafts .draft-pub-activity-heading{font-size:12px;margin:9px 0 4px;color:#79512d}.cel-drafts .draft-pub-activity-choice{display:flex;align-items:center;gap:5px;font-size:12px;flex-shrink:0;margin:0}.cel-drafts .draft-pub-activity-choice input{margin:0;accent-color:#44764c}.cel-drafts .draft-pub-activity-choice:has(input:disabled){color:#777}.cel-drafts .draft-pub-activity-choice input:checked{background:#44764c;border-color:#44764c}.cel-drafts .draft-pub-activity-choice input:checked:before{filter:brightness(0) invert(1)}.cel-drafts .draft-publish-main .draft-pub-audio-item{align-items:center}.cel-drafts .draft-publish-main .draft-pub-audio-item>.draft-pub-tile{margin-top:0}.cel-drafts .draft-publish-main .draft-pub-audio-item .draft-pub-content-copy{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);align-items:center;column-gap:8px}.cel-drafts .draft-publish-main .draft-pub-audio-item .draft-pub-content-copy>strong{grid-column:1;grid-row:1}.cel-drafts .draft-publish-main .draft-pub-audio-file{grid-column:1;grid-row:2;margin:0;gap:4px}.cel-drafts .draft-publish-main .draft-pub-audio-player{grid-column:2;grid-row:1 / 3;height:30px;margin:0;min-width:0}@media(max-width:850px){.cel-drafts .draft-publish-main .draft-pub-audio-item .draft-pub-content-copy{display:block}.cel-drafts .draft-publish-main .draft-pub-audio-player{margin-top:3px}.cel-drafts .draft-pub-activity-choice{flex-shrink:1}}.cel-drafts .draft-pub-text-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap;justify-content:flex-end}.cel-drafts .draft-pub-text-actions label{display:flex;align-items:center;gap:5px;margin:0;white-space:nowrap}.cel-drafts .draft-pub-text-actions input{margin:0;accent-color:#75421f}.cel-drafts .draft-pub-text-actions input:checked{background:#75421f;border-color:#75421f}.cel-drafts .draft-pub-text-actions input:checked:before{filter:brightness(0) invert(1)}.cel-drafts dialog.draft-pub-text-dialog{width:min(720px,92vw);max-height:85vh;margin:auto;box-sizing:border-box}.cel-drafts .draft-pub-text-story{font-size:18px;color:#75421f;margin:14px 0 8px}.cel-drafts .draft-pub-text-body{white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.75;font-size:15px;color:#493b30;background:#fff;border:1px solid #e8dfd3;border-radius:8px;padding:18px;max-height:55vh;overflow:auto}
.cel-drafts dialog.draft-pub-coloring-dialog{width:min(920px,94vw);max-height:88vh;box-sizing:border-box;margin:auto;overflow:auto}.cel-drafts .draft-pub-coloring-dialog-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:12px 0}.cel-drafts .draft-pub-coloring-dialog-grid .draft-pub-cover-file{min-width:0}.cel-drafts .draft-pub-coloring-dialog-grid :is(.draft-pub-coloring-preview,.draft-pub-colored-preview){display:flex;align-items:center;justify-content:center;min-height:100px;margin-top:8px;background:#f5eee4;border-radius:7px;padding:8px;color:#786354}.cel-drafts .draft-pub-coloring-dialog-grid img{display:block;width:100%;height:auto;max-height:55vh;object-fit:contain;max-width:100%}@media(max-width:600px){.cel-drafts .draft-pub-coloring-dialog-grid{grid-template-columns:1fr}}

.cel-drafts .draft-filters .draft-filter-field select{appearance:none!important;-webkit-appearance:none!important;-moz-appearance:none!important;background-image:url("data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%2716%27 height=%2716%27 viewBox=%270 0 16 16%27%3E%3Cpath d=%27m4 6 4 4 4-4%27 fill=%27none%27 stroke=%27%2375442b%27 stroke-width=%271.6%27 stroke-linecap=%27round%27 stroke-linejoin=%27round%27/%3E%3C/svg%3E")!important;background-repeat:no-repeat!important;background-position:right 9px center!important;background-size:16px 16px!important;padding-right:32px!important;min-width:155px;text-overflow:ellipsis;box-sizing:border-box}
.cel-drafts .draft-view-switch{display:inline-flex;align-items:center;gap:3px;padding:3px;border:1px solid #e6ddd3;border-radius:9px;background:#fffdfa;flex:none}.cel-drafts .draft-view-switch .button{display:inline-flex;align-items:center;gap:5px;border:0;min-height:32px;padding:3px 9px;background:transparent;box-shadow:none}.cel-drafts .draft-view-switch .button[aria-pressed=true]{background:#f0dfca;color:#75421f;font-weight:600}.cel-drafts .draft-view-switch .dashicons{font-size:16px;width:16px;height:16px}

.cel-drafts .draft-workspace-grid>.draft-fold-card{position:relative}.cel-drafts .draft-workspace-grid>.draft-fold-card:has(>.draft-card-trash-form)>.draft-date{padding-right:44px;min-height:26px;box-sizing:border-box}.cel-drafts .draft-workspace-grid>.draft-fold-card>.draft-card-trash-form{position:absolute;right:12px;bottom:9px;margin:0;z-index:2}.cel-drafts .draft-workspace-grid .draft-card-trash.button{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;min-height:34px;padding:0;border:1px solid #e8dfd3;border-radius:9px;background:#faf6f0;color:#786354!important;box-shadow:none;line-height:1;transition:background .15s,color .15s,border-color .15s}.cel-drafts .draft-workspace-grid .draft-card-trash.button:hover,.cel-drafts .draft-workspace-grid .draft-card-trash.button:focus-visible{background:#f1e4d7;border-color:#d6bba5;color:#75421f!important;box-shadow:none}.cel-drafts .draft-workspace-grid .draft-card-trash.button svg{display:block;flex:none}.cel-drafts .draft-workspace-grid>.draft-fold-card>.draft-date .dashicons-arrow-right-alt2{display:none}.cel-drafts .draft-workspace-grid.is-list>.draft-fold-card>.draft-card-trash-form{bottom:auto;top:50%;transform:translateY(-50%)}@media(max-width:1250px){.cel-drafts .draft-workspace-grid.is-list>.draft-fold-card>.draft-card-trash-form{top:auto;bottom:8px;transform:none}}
.cel-drafts .draft-workspace-grid .draft-story-card{position:relative}.cel-drafts .draft-workspace-grid .draft-card-trash-form{position:absolute;bottom:10px;right:36px;margin:0}.cel-drafts .draft-card-trash.button{background:transparent;border:0;color:#9b7564;min-height:26px;padding:2px 5px;box-shadow:none}.cel-drafts .draft-card-trash.button:hover{color:#b43c3c;background:#fbe9e7}.cel-drafts .draft-card-trash .dashicons{font-size:17px;width:17px;height:17px;vertical-align:middle}.cel-drafts .draft-workspace-grid .draft-story-card .draft-date{padding-right:36px}.cel-drafts .draft-workshop-trash{margin-top:20px}.cel-drafts .draft-owned-detach-wrap{display:flex;justify-content:flex-end;margin:-3px 0 8px}.cel-drafts .draft-workspace-grid:not(.is-list){align-items:start}.cel-drafts .draft-workspace-grid .draft-fold-card{box-sizing:border-box}.cel-drafts .draft-workspace-grid .draft-activity-square{aspect-ratio:1/1;min-height:min-content;overflow:visible}.cel-drafts .draft-workspace-grid .draft-fold-main{flex:1 0 auto;gap:8px;min-width:0}.cel-drafts .draft-workspace-grid .draft-fold-main>*{flex-shrink:0;box-sizing:border-box}.cel-drafts .draft-workspace-grid .draft-card-top-terms{max-height:none;min-height:29px;overflow:visible;align-items:flex-start;align-content:flex-start;flex-wrap:wrap;gap:4px}.cel-drafts .draft-workspace-grid .draft-card-top-terms>span{display:inline-flex;max-width:100%;min-width:0}.cel-drafts .draft-workspace-grid .draft-card-top-terms .draft-tax-chip{display:inline-flex;align-items:center;gap:4px;line-height:1.35;white-space:normal;overflow-wrap:anywhere;box-sizing:border-box;max-width:100%;padding:4px 7px}.cel-drafts .draft-workspace-grid .draft-card-top-terms .draft-tax-emoji{font-size:14px;line-height:1.2;flex:none}
.cel-drafts .draft-workspace-grid .draft-activity-card-top{align-items:flex-start;min-width:0}.cel-drafts .draft-workspace-grid .draft-activity-card-top h2,.cel-drafts .draft-workspace-grid .draft-fold-main>h2{display:block;-webkit-line-clamp:unset;overflow:visible;white-space:normal;overflow-wrap:anywhere;line-height:1.3;min-width:0}.cel-drafts .draft-workspace-grid .draft-activity-card-top h2{flex:1}.cel-drafts .draft-workspace-grid .draft-activity-card-origin{margin-top:0;min-width:0}.cel-drafts .draft-workspace-grid .draft-activity-card-origin strong{display:block;-webkit-line-clamp:unset;overflow:visible;white-space:normal;overflow-wrap:anywhere}.cel-drafts .draft-workspace-grid .draft-fold-main>.draft-status{display:inline-flex;align-items:center;align-self:flex-start;max-width:100%;white-space:normal;line-height:1.25}.cel-drafts .draft-workspace-grid .draft-date{margin-top:auto;flex-shrink:0}
.cel-drafts .draft-workspace-grid.is-list{grid-template-columns:1fr;gap:8px}.cel-drafts .draft-workspace-grid.is-list .draft-fold-card{aspect-ratio:auto;min-height:0;padding:12px 16px;display:grid;grid-template-columns:minmax(0,1fr) 120px 145px;gap:14px;align-items:center;overflow:visible}.cel-drafts .draft-workspace-grid.is-list .draft-fold-main{display:grid;grid-template-columns:minmax(120px,1fr) minmax(160px,2fr) minmax(120px,1fr) minmax(110px,1fr);align-items:center;gap:12px;min-width:0}.cel-drafts .draft-workspace-grid.is-list[data-workspace=activities] .draft-fold-main{grid-template-columns:minmax(100px,1fr) minmax(180px,2fr) minmax(100px,1fr) minmax(90px,.8fr) minmax(140px,1.3fr)}.cel-drafts .draft-workspace-grid.is-list .draft-fold-main>*{min-height:0!important}.cel-drafts .draft-workspace-grid.is-list .draft-card-top-terms{min-height:0;align-items:center}.cel-drafts .draft-workspace-grid.is-list .draft-card-more{border:0;padding:0;min-width:0}.cel-drafts .draft-workspace-grid.is-list .draft-card-more[open]{grid-column:1/-1;grid-row:2}.cel-drafts .draft-workspace-grid.is-list .draft-date{margin:0;padding:0;border:0;grid-column:3;grid-row:1}.cel-drafts .draft-workspace-grid.is-list .draft-activity-card-origin{padding:7px}.cel-drafts .draft-workspace-grid.is-list .draft-fold-main h2{font-size:16px}.cel-drafts .draft-workspace-grid.is-list .draft-fold-main>.draft-status{justify-self:start}
@media(max-width:1250px){.cel-drafts .draft-workspace-grid.is-list .draft-fold-card{grid-template-columns:minmax(0,1fr) 110px}.cel-drafts .draft-workspace-grid.is-list .draft-fold-main,.cel-drafts .draft-workspace-grid.is-list[data-workspace=activities] .draft-fold-main{grid-template-columns:repeat(2,minmax(0,1fr));gap:7px 12px}.cel-drafts .draft-workspace-grid.is-list .draft-date{grid-column:2;grid-row:2}.cel-drafts .draft-workspace-grid.is-list .draft-card-more[open]{grid-column:1/-1;grid-row:3}}@media(max-width:600px){.cel-drafts .draft-workspace-grid.is-list .draft-fold-card{grid-template-columns:minmax(0,1fr);gap:8px}.cel-drafts .draft-workspace-grid.is-list .draft-fold-main,.cel-drafts .draft-workspace-grid.is-list[data-workspace=activities] .draft-fold-main{grid-template-columns:1fr}.cel-drafts .draft-workspace-grid.is-list .draft-date,.cel-drafts .draft-workspace-grid.is-list .draft-card-more[open]{grid-column:1;grid-row:auto}.cel-drafts .draft-filters .draft-filter-field select{min-width:0}}

.cel-drafts .draft-independent-form .draft-standalone-activity{padding:0;border:0;background:transparent;box-shadow:none;margin:0}.cel-drafts .draft-independent-form .draft-standalone-activity .draft-ill-summary{display:flex;justify-content:flex-end;align-items:center;padding:0 0 12px;border:0;background:none}.cel-drafts .draft-independent-form .draft-standalone-activity .draft-ill-thumb,.cel-drafts .draft-independent-form .draft-standalone-activity .draft-ill-copy{display:none}.cel-drafts .draft-independent-form .draft-ill-status-label{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.cel-drafts .draft-standalone-status-label{font-size:12px;color:#75421f;font-weight:600}.cel-drafts .draft-independent-form .draft-standalone-activity .draft-act-edit{margin:0;padding:0;border:0;display:block!important}.cel-drafts .draft-independent-form .draft-activity-grid{display:grid;grid-template-columns:1fr;gap:18px}.cel-drafts .draft-independent-form .draft-asset-fields{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.cel-drafts .draft-independent-form .draft-asset-fields>label:has(textarea),.cel-drafts .draft-independent-form .draft-activity-optional{grid-column:1/-1}.cel-drafts .draft-independent-form .draft-asset-fields input,.cel-drafts .draft-independent-form .draft-asset-fields textarea,.cel-drafts .draft-independent-form .draft-asset-fields select{font-size:14px;min-height:36px;border:1px solid #dfd5c9;border-radius:7px;padding:7px 10px;background-color:#fff}.cel-drafts .draft-independent-form .draft-act-description-input{min-height:115px;resize:vertical}.cel-drafts .draft-independent-form .draft-activity-optional{border:1px solid #e8dfd3;border-radius:8px;padding:9px;background:#fff}.cel-drafts .draft-independent-form .draft-activity-optional summary{cursor:pointer;color:#75421f}.cel-drafts .draft-independent-form .draft-activity-optional[open] summary{margin-bottom:8px}.cel-drafts .draft-independent-form .draft-activity-images{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.cel-drafts .draft-independent-form .draft-standalone-files-heading{grid-column:1/-1;margin:0;color:#75421f}.cel-drafts .draft-independent-form .draft-activity-details{margin-top:14px}.cel-drafts .draft-independent-form .draft-activity-file-slot{min-width:0}.cel-drafts .draft-independent-form .draft-activity-file-slot .media-preview{min-height:100px}.cel-drafts .draft-independent-form .draft-activity-drawing-list .draft-workflow-row[data-future=true]{background:#f7f5f2;color:#8b8177;border-color:#ebe5de}.cel-drafts .draft-independent-form .draft-savebar{display:flex;justify-content:flex-end}@media(max-width:650px){.cel-drafts .draft-independent-form .draft-asset-fields,.cel-drafts .draft-independent-form .draft-activity-images{grid-template-columns:1fr}}
.cel-drafts .draft-workspace-grid:not(.is-list){align-items:stretch}.cel-drafts .draft-workspace-grid:not(.is-list)>.draft-fold-card{display:flex;flex-direction:column;box-sizing:border-box;height:auto;max-height:none;min-height:0;aspect-ratio:auto;overflow:visible;gap:8px}.cel-drafts .draft-workspace-grid:not(.is-list)>.draft-activity-square{min-height:255px;aspect-ratio:auto;height:auto;max-height:none}.cel-drafts .draft-workspace-grid:not(.is-list) .draft-fold-main{flex:0 0 auto;min-height:0;height:auto;gap:8px}.cel-drafts .draft-workspace-grid:not(.is-list) .draft-card-more{flex:0 0 auto;min-height:0;margin:0;padding:7px 0 0}.cel-drafts .draft-workspace-grid:not(.is-list) .draft-date{flex:0 0 auto;margin: auto 0 0;padding-top:9px;min-height:0}.cel-drafts .draft-workspace-grid:not(.is-list) .draft-activity-card-origin{margin-top:0}.cel-drafts .draft-workspace-grid .draft-card-top-terms{height:auto;max-height:none;overflow:visible}.cel-drafts .draft-workspace-grid .draft-activity-card-top h2{margin:0}.cel-drafts .draft-workspace-grid .draft-fold-main>h2{margin:0}
.cel-drafts .draft-linked-editor-origin{margin:8px 0 15px;max-width:100%;padding:12px}.cel-drafts .draft-linked-editor-origin strong{display:block;-webkit-line-clamp:unset}.cel-drafts .draft-independent-form[data-cover=true] .draft-activity-optional,.cel-drafts .draft-independent-form[data-cover=true] .draft-ill-status-label{display:none}.cel-drafts .draft-independent-form[data-cover=true] .draft-activity-file-slot .draft-activity-pdf-name{color:#a52e32}

.cel-drafts .draft-workspace-grid[data-workspace=stories]:not(.is-list){grid-template-columns:repeat(auto-fill,minmax(min(255px,100%),1fr));gap:14px;align-items:stretch}.cel-drafts .draft-workspace-grid[data-workspace=stories] .draft-story-card{padding:14px;gap:8px;min-height:0}.cel-drafts .draft-story-card .draft-fold-main{display:flex;flex-direction:column;gap:10px;justify-content:flex-start;align-items:stretch}.cel-drafts .draft-story-card-heading{display:flex;flex-direction:column;gap:7px;min-width:0}.cel-drafts .draft-story-card .draft-card-top-terms{min-height:0;margin:0}.cel-drafts .draft-story-card .draft-card-top-terms:empty{display:none}.cel-drafts .draft-story-card-title{display:flex;align-items:flex-start;gap:10px}.cel-drafts .draft-story-card-title h2{flex:1;min-width:0;line-height:1.28;font-size:17px;margin:0;overflow-wrap:anywhere}.cel-drafts .draft-story-card-thumb{flex:0 0 64px;width:64px;height:64px;overflow:hidden;border-radius:8px;background:#f8f2ea}.cel-drafts .draft-story-card-thumb img{width:100%;height:100%;object-fit:contain;display:block}.cel-drafts .draft-story-card-stages{display:flex;align-items:flex-start;flex-wrap:wrap;gap:4px}.cel-drafts .draft-story-card-stages .draft-status{font-size:11px;line-height:1.3;padding:4px 8px;white-space:normal}.cel-drafts .draft-story-card-stages :is([data-status=audio_ready],[data-status=book_ready],[data-status=audio_published],[data-status=book_finished],[data-status=adaptation_ready]){background:#e8f3e8;color:#35623c}.cel-drafts .draft-story-card-stages :is([data-status=audio_production],[data-status=book_production],[data-status=writing]){background:#fff0dd;color:#9a501d}.cel-drafts .draft-story-card-stages :is([data-status=audio_review],[data-status=audio_scheduled]){background:#f4e9dc;color:#80552e}.cel-drafts .draft-story-card-progress{display:grid;gap:6px;padding:8px 0 0;border-top:1px solid #f0e8df}.cel-drafts .draft-story-progress-line{display:grid;grid-template-columns:16px minmax(56px,1fr) minmax(32px,1fr) 35px;align-items:center;gap:5px;font-size:11px;color:#75421f;line-height:1.3}.cel-drafts .draft-story-progress-line .dashicons{font-size:15px;width:15px;height:15px}.cel-drafts .draft-story-progress-label{font-weight:500;overflow-wrap:anywhere}.cel-drafts .draft-story-progress-track{height:5px;background:#efe8de;border-radius:5px;overflow:hidden}.cel-drafts .draft-story-progress-track>span{display:block;height:100%;background:#c88a50;border-radius:5px}.cel-drafts .draft-story-progress-line[data-complete=true] .draft-story-progress-track>span{background:#5b9169}.cel-drafts .draft-story-progress-line strong{text-align:right;font-size:11px}.cel-drafts .draft-story-progress-line[data-complete=true] strong{color:#35623c}.cel-drafts .draft-story-card .draft-card-more{margin-top:auto}.cel-drafts .draft-story-card .draft-date{margin-top:0}.cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card .draft-fold-main{display:grid;grid-template-columns:minmax(160px,1.3fr) minmax(150px,1fr);align-items:center;gap:16px}.cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card .draft-card-more{margin:0}.cel-drafts .draft-view-switch .dashicons{color:#75421f!important}@media(max-width:600px){.cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card .draft-fold-main{grid-template-columns:1fr}}
.cel-drafts .draft-activity-workflow-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 8px}.cel-drafts .draft-activity-workflow-heading h3{margin:0}.cel-drafts .draft-activity-workflow-heading .draft-independent-percent{font-size:13px;color:#75421f}.cel-drafts .draft-independent-form .draft-workflow-meter{margin:0 0 12px}.cel-drafts .draft-independent-form .draft-activity-drawing-list{margin-top:0}
.cel-drafts .draft-fold-card .draft-card-link:focus,.cel-drafts .draft-fold-card .draft-card-more summary:focus{outline:none!important;box-shadow:none!important;color:inherit}.cel-drafts .draft-fold-card .draft-card-link:focus-visible,.cel-drafts .draft-fold-card .draft-card-more summary:focus-visible{outline:2px solid #a85722!important;outline-offset:3px;box-shadow:none!important}.cel-drafts .draft-fold-card .draft-card-link:focus:not(:focus-visible),.cel-drafts .draft-fold-card .draft-card-more summary:focus:not(:focus-visible){outline:none!important;box-shadow:none!important}.cel-drafts .draft-fold-card:focus-within{border-color:#e6ddd3;border-top-color:#e8ae79}

.cel-drafts .draft-workspace-grid[data-workspace=activities]:not(.is-list){grid-template-columns:repeat(auto-fill,minmax(min(255px,100%),1fr));gap:14px;align-items:stretch}
.cel-drafts .draft-workspace-grid[data-workspace=activities]:not(.is-list)>.draft-activity-card{padding:14px;gap:8px;min-height:0;aspect-ratio:auto;height:auto;max-height:none}
.cel-drafts .draft-activity-card .draft-activity-card-type{font-size:11px;font-weight:600;line-height:1.35;color:#a85722}
.cel-drafts .draft-activity-card .draft-activity-card-origin{display:flex;align-items:center;gap:7px;padding:7px 9px;margin:0;min-height:0;border-radius:7px}
.cel-drafts .draft-activity-card .draft-activity-card-origin>.dashicons{font-size:16px;width:16px;height:16px}
.cel-drafts .draft-activity-card .draft-activity-card-origin small{font-size:10px;line-height:1.35}
.cel-drafts .draft-activity-card .draft-activity-card-origin strong{font-size:12px;line-height:1.3}
.cel-drafts .draft-workspace-grid.is-list[data-workspace=activities] .draft-activity-card .draft-fold-main{display:grid;grid-template-columns:minmax(160px,1.3fr) minmax(140px,1fr) minmax(140px,1fr);align-items:center;gap:16px}
.cel-drafts .draft-workspace-grid.is-list[data-workspace=activities] .draft-activity-card .draft-card-more{margin:0}
@media(max-width:1250px){.cel-drafts .draft-workspace-grid.is-list[data-workspace=activities] .draft-activity-card .draft-fold-main{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:600px){.cel-drafts .draft-workspace-grid.is-list[data-workspace=activities] .draft-activity-card .draft-fold-main{grid-template-columns:1fr}}
.cel-drafts .draft-activity-card-title-copy{flex:1;min-width:0}.cel-drafts .draft-activity-card-subtitle{display:block;color:#a06b44;font-size:11px;line-height:1.35;margin-top:4px;font-weight:600}.cel-drafts .draft-activity-card .draft-activity-card-origin[data-linked=true],.cel-drafts .draft-linked-editor-origin[data-linked=true]{background:#faf4eb;border-color:#e9d8c6;color:#80552e}.cel-drafts .draft-activity-card .draft-activity-card-origin[data-linked=true] strong,.cel-drafts .draft-linked-editor-origin[data-linked=true] strong{color:#75421f}

.cel-drafts .draft-workspace-grid[data-workspace=activities]:not(.is-list) .draft-activity-card .draft-card-top-terms:empty{display:flex;min-height:0}
.cel-drafts .draft-workspace-grid[data-workspace=activities]:not(.is-list) .draft-activity-card .draft-story-card-heading{flex-shrink:0;gap:7px}
.cel-drafts .draft-workspace-grid[data-workspace=activities]:not(.is-list) .draft-activity-card .draft-story-card-stages{align-content:flex-start}
.cel-drafts .draft-workspace-grid[data-workspace=activities]:not(.is-list) .draft-activity-card .draft-story-card-progress{align-content:center}
.cel-drafts .draft-workspace-grid[data-workspace=activities]:not(.is-list) .draft-activity-card .draft-card-more{margin-top:0}
.cel-drafts .draft-workspace-grid[data-workspace=activities]:not(.is-list) .draft-activity-card .draft-date{margin-top:auto}
.cel-drafts .draft-associated-workflow{margin:12px 0}.cel-drafts .draft-associated-workflow>strong{display:block;color:#75421f;margin:6px 0}.cel-drafts .draft-associated-workflow .draft-activity-drawing-heading{margin:6px 0}.cel-drafts .draft-associated-step[data-future=true]{background:#f4f3f1;border-color:#dedede}.cel-drafts .draft-associated-step[data-future=true]>span{color:#8b8178}.cel-drafts .draft-associated-step select{max-width:48%;min-width:110px}.cel-drafts .draft-associated-step{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:8px 10px}.cel-drafts .draft-associated-step strong{font-size:12px;color:#786354;white-space:nowrap}.cel-drafts .draft-associated-step[data-state=validated] strong{color:#35623c}.cel-drafts .draft-associated-step[data-state=validated]{background:#f1f8f2}.cel-drafts .draft-linked-activity .button{flex:none}

.cel-drafts .draft-title-field{min-width:0;container-type:inline-size}
.cel-drafts .draft-heading .draft-title-with-play{display:flex;align-items:center;gap:8px;flex-wrap:wrap;min-width:0}
.cel-drafts .draft-title-with-play #cel-draft-title{flex:1 1 200px;width:0;min-width:0;min-height:36px;max-height:none;box-sizing:border-box;resize:none;overflow:hidden;font-size:clamp(18px,2vw,24px);font-weight:600;line-height:1.35;padding:5px 3px;border:0;border-bottom:1px solid #e9ded3;border-radius:0;box-shadow:none;background:transparent;color:#493327;overflow-wrap:anywhere;white-space:pre-wrap;margin:0}
.cel-drafts .draft-title-with-play #cel-draft-title:focus{border-bottom-color:#b86c32;box-shadow:0 1px 0 #b86c32;outline:none}
.cel-drafts .draft-heading .draft-title-with-play .draft-quick-play{width:32px;height:32px;flex:0 0 32px}
.cel-drafts .draft-heading .draft-title-with-play .draft-quick-play .dashicons{font-size:17px;width:17px;height:17px}
.cel-drafts .draft-heading .draft-title-with-play .draft-format-icons{gap:5px;flex:0 0 auto;max-width:100%;margin-left:auto}
.cel-drafts .draft-heading .draft-title-with-play .draft-format-icon:has(small),.cel-drafts .draft-stable-header .draft-title-with-play .draft-format-icon:has(small){padding:4px 7px;gap:4px;min-height:28px;max-width:100%;box-sizing:border-box;border-radius:6px}
.cel-drafts .draft-heading .draft-title-with-play .draft-format-icon small,.cel-drafts .draft-stable-header .draft-title-with-play .draft-format-icon small{font-size:13px;font-weight:600;line-height:1.2}
.cel-drafts .draft-heading .draft-title-with-play .draft-format-icon .dashicons,.cel-drafts .draft-stable-header .draft-title-with-play .draft-format-icon .dashicons{font-size:17px;width:17px;height:17px}
.cel-drafts .draft-heading .draft-title-with-play .draft-format-icon svg,.cel-drafts .draft-stable-header .draft-title-with-play .draft-format-icon svg{width:17px;height:17px}
.cel-drafts .draft-heading .draft-title-with-play .draft-activity-icon-count,.cel-drafts .draft-stable-header .draft-title-with-play .draft-activity-icon-count{font-size:9px;white-space:normal}
@container(max-width:680px){.cel-drafts .draft-heading:not(.draft-activities-icons-only) .draft-title-with-play:has(#cel-draft-title:not([hidden]))>.draft-format-icons{flex:0 0 100%;justify-content:flex-end;margin-left:0}.cel-drafts .draft-heading .draft-title-with-play #cel-draft-title{flex-basis:0;font-size:21px}}
@media(max-width:480px){.cel-drafts .draft-heading .draft-title-with-play #cel-draft-title{flex-basis:0;font-size:19px}.cel-drafts .draft-heading .draft-title-with-play .draft-format-icons{justify-content:flex-start}}

.cel-drafts .draft-story-topline{display:flex;align-items:center;justify-content:space-between;gap:8px 16px;flex-wrap:wrap;margin:0 0 8px;min-width:0}
.cel-drafts .draft-story-topline .draft-current-story{flex:1 1 200px;min-width:0;margin:0;overflow-wrap:anywhere}
.cel-drafts .draft-story-top-progress{margin-left:auto;max-width:100%;min-width:0}
.cel-drafts .draft-story-top-progress .draft-format-icons{justify-content:flex-end;gap:5px;max-width:100%}
.cel-drafts .draft-story-top-progress .draft-format-icon:has(small){padding:4px 7px;min-height:28px;gap:4px;border-radius:6px;box-sizing:border-box}
.cel-drafts .draft-story-top-progress .draft-format-icon small{font-size:13px;font-weight:600;line-height:1.2}
.cel-drafts .draft-story-top-progress .draft-format-icon .dashicons,.cel-drafts .draft-story-top-progress .draft-format-icon svg{width:17px;height:17px;font-size:17px}
.cel-drafts .draft-heading.draft-activities-icons-only{display:none}
.cel-drafts .draft-title-with-play #cel-draft-title{flex:1 1 0;width:0;min-width:0}
.cel-drafts .draft-editor-zoom{display:inline-flex;align-items:center;gap:4px;flex-wrap:nowrap;white-space:nowrap;margin-left:4px;padding-left:7px;border-left:1px solid #e5d8c8;vertical-align:middle}
.cel-drafts .draft-editor-zoom .button{display:inline-flex;align-items:center;justify-content:center;min-height:26px;height:26px;line-height:24px;padding:0 6px;background:#fffdfa;border-color:#e3d6c6;border-radius:5px;color:#75421f;font-size:12px;box-shadow:none}
.cel-drafts .draft-editor-zoom .draft-zoom-out,.cel-drafts .draft-editor-zoom .draft-zoom-in{font-size:16px;width:25px;padding:0}
.cel-drafts .draft-editor-zoom .draft-zoom-reset{min-width:49px;font-variant-numeric:tabular-nums}
.cel-drafts .draft-editor-zoom .dashicons{font-size:15px;width:15px;height:15px}
.cel-drafts .draft-editor-zoom .draft-zoom-range{width:72px;min-width:45px;height:20px;margin:0;accent-color:#a85722;cursor:pointer}
.cel-drafts .draft-editor-zoom .draft-zoom-fit[aria-pressed=true]{background:#f0dfca;border-color:#d4b89b}
.cel-drafts .draft-writing-workspace .draft-zoom-viewport{width:100%;box-sizing:border-box;overflow-x:auto!important;overflow-y:hidden!important;background:#ebe5de}
.cel-drafts .draft-writing-workspace .draft-zoom-viewport iframe{display:block}
.cel-drafts .draft-inline-editor-options{flex-wrap:wrap;max-width:100%}
.cel-drafts .draft-spell-control input{accent-color:#a85722}
.cel-drafts .draft-spell-control input:checked{background:#a85722;border-color:#a85722}
.cel-drafts .draft-spell-control input:checked:before{filter:brightness(0) invert(1)}
@media(max-width:600px){.cel-drafts .draft-editor-zoom{margin-left:0;padding-left:0;border-left:0}}

.cel-drafts .draft-story-back-button{margin:0 0 9px}
.cel-drafts .draft-story-back-button .draft-back.button{display:inline-flex;align-items:center;gap:6px;min-height:32px;padding:4px 11px;background:#f6eadb;border:1px solid #e2cdb5;border-radius:7px;color:#75421f;font-size:12px;font-weight:600;line-height:1.5;text-decoration:none;box-shadow:none}
.cel-drafts .draft-story-back-button .draft-back.button:hover{background:#eedcc7;color:#623715}
.cel-drafts .draft-story-title-card{display:flex;align-items:center;gap:10px 20px;flex-wrap:wrap;background:#fff;border:1px solid #e8dfd3;border-radius:10px;box-shadow:0 3px 12px #50382012;padding:12px 16px;margin:0 0 12px}
.cel-drafts .draft-story-title-card .draft-title-with-play{flex:1 1 320px;min-width:0;gap:9px}
.cel-drafts .draft-story-title-card #cel-draft-title{flex:1 1 0;min-width:0;width:0;min-height:34px;padding:4px 2px;font-size:clamp(18px,2vw,24px);border-bottom-color:transparent}
.cel-drafts .draft-story-title-card #cel-draft-title:hover{border-bottom-color:#e9ded3}
.cel-drafts .draft-story-title-card #cel-draft-title:focus{border-bottom-color:#b86c32}
.cel-drafts .draft-story-title-card .draft-quick-play{width:32px;height:32px;flex:0 0 32px}
.cel-drafts .draft-story-title-card .draft-story-top-progress{flex:0 1 auto}
.cel-drafts .draft-story-title-card+.draft-main-nav{margin-top:0}
.cel-drafts .draft-story-back-button:has(+.draft-story-title-card){display:none!important;margin:0!important;padding:0!important}
.cel-drafts .draft-story-topline.draft-story-title-card{padding:3px 12px!important;margin:0 0 2px!important;gap:4px 12px!important;min-height:0!important}
.cel-drafts .draft-story-topline.draft-story-title-card~nav.draft-main-nav.nav-tab-wrapper{margin-top:0!important;padding-top:2px!important;padding-bottom:2px!important;margin-bottom:8px!important}
.cel-drafts .draft-story-topline.draft-story-title-card .draft-story-top-progress>.cel-estimate{padding-top:2px!important;padding-bottom:2px!important;row-gap:2px!important}
.cel-drafts .draft-story-topline.draft-story-title-card .draft-story-top-progress>.cel-estimate>div:not(.cel-estimate-actions){line-height:1.3!important}
.cel-drafts .draft-story-topline.draft-story-title-card .draft-story-top-progress>.cel-estimate>div>small:first-child,.cel-drafts .draft-story-topline.draft-story-title-card .draft-story-top-progress>.cel-estimate>div>strong{line-height:1.3!important}
.cel-drafts .draft-story-title-card .draft-title-with-play{flex:0 1 38%}
.cel-drafts .draft-story-title-card .draft-story-top-progress,.cel-drafts .draft-compact-activity-head>.draft-activity-estimate-stack{flex:1 1 420px;margin-left:0;display:flex;flex-direction:row;align-items:center;justify-content:flex-start;gap:12px;min-width:0;max-width:100%;padding:0;border:0;background:transparent;box-sizing:border-box}
.cel-drafts .draft-story-title-card .draft-story-top-progress .draft-format-icons{justify-content:flex-start;flex:0 0 auto;align-self:center}
.cel-drafts .draft-story-title-card.is-pinned [data-project-estimate]{display:none!important}
.cel-drafts #cel-story-edit-form :is([data-audio-estimate],[data-book-estimate],[data-activity-estimate],[data-extra-activity-estimate]){display:none!important}
.cel-drafts .draft-story-top-progress>.cel-estimate,.cel-drafts .draft-activity-estimate-stack>.cel-estimate{position:static!important;top:auto!important;display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:6px 20px;margin:0 0 0 auto!important;padding:8px 18px 8px 20px!important;border:0!important;border-left:1px solid #80664c!important;border-radius:0!important;background:transparent!important;box-shadow:none!important;min-width:0;text-align:left}
.cel-drafts .draft-story-top-progress>.cel-estimate>div:not(.cel-estimate-actions),.cel-drafts .draft-activity-estimate-stack>.cel-estimate>div:not(.cel-estimate-actions){grid-column:1;display:grid;grid-template-columns:minmax(0,auto) minmax(0,1fr);align-items:baseline;gap:3px 12px;min-width:0}
.cel-drafts .draft-story-top-progress>.cel-estimate>div>small:first-child,.cel-drafts .draft-activity-estimate-stack>.cel-estimate>div>small:first-child{font-size:13px;line-height:1.4}
.cel-drafts .draft-story-top-progress>.cel-estimate strong,.cel-drafts .draft-activity-estimate-stack>.cel-estimate strong{font-size:14px;line-height:1.4;white-space:nowrap}
.cel-drafts .draft-story-top-progress>.cel-estimate>div>small:nth-child(3),.cel-drafts .draft-activity-estimate-stack>.cel-estimate>div>small:nth-child(3){grid-column:1/-1;font-size:13px;line-height:1.4}
.cel-drafts .draft-story-top-progress>.cel-estimate .cel-estimate-actions,.cel-drafts .draft-activity-estimate-stack>.cel-estimate .cel-estimate-actions{grid-column:2;grid-row:1/span 3;display:flex;flex-direction:column;align-items:stretch;justify-content:center;gap:7px}
.cel-drafts .draft-story-top-progress>.cel-estimate>small,.cel-drafts .draft-activity-estimate-stack>.cel-estimate>small{grid-column:1/-1;font-size:10px}
.cel-drafts .draft-story-top-progress>.cel-estimate .button,.cel-drafts .draft-activity-estimate-stack>.cel-estimate .button{min-height:32px;padding:3px 10px;font-size:12px;line-height:24px;display:inline-flex;align-items:center;justify-content:center;gap:6px}
.cel-drafts .draft-compact-activity-head>.draft-activity-estimate-stack{order:4}
.cel-drafts .draft-activity-estimate-stack>.draft-compact-head-progress{align-self:center;margin:0;background:transparent;padding:0}
@media(max-width:1100px){.cel-drafts .draft-story-title-card .draft-story-top-progress,.cel-drafts .draft-compact-activity-head>.draft-activity-estimate-stack{flex-wrap:wrap;flex-basis:100%}.cel-drafts .draft-story-top-progress>.cel-estimate,.cel-drafts .draft-activity-estimate-stack>.cel-estimate{margin-left:0!important}}
@media(max-width:520px){.cel-drafts .draft-story-top-progress>.cel-estimate,.cel-drafts .draft-activity-estimate-stack>.cel-estimate{grid-template-columns:minmax(0,1fr);border-left:0!important;padding-left:0!important}.cel-drafts .draft-story-top-progress>.cel-estimate .cel-estimate-actions,.cel-drafts .draft-activity-estimate-stack>.cel-estimate .cel-estimate-actions{grid-column:1;grid-row:auto;flex-direction:row;flex-wrap:wrap}}
.cel-drafts .cel-estimate-actions .dashicons{font-size:16px;width:16px;height:16px;flex-shrink:0}
.cel-estimate-tabs{display:flex;gap:6px;border-bottom:1px solid #e8dfd3;margin:10px 0 16px}.cel-estimate-tabs button{display:inline-flex;align-items:center;gap:6px;padding:9px 13px;border:0;border-bottom:3px solid transparent;background:transparent;color:#80664c;cursor:pointer;font-weight:600}.cel-estimate-tabs button[aria-selected=true]{border-bottom-color:#b6814b;color:#75421f;background:#faf4eb}.cel-estimate-dialog [data-estimate-panel][hidden]{display:none!important}.cel-estimate-actions .dashicons{color:inherit}
.cel-drafts .draft-audio-panel{position:relative;min-height:320px}.cel-drafts .draft-audio-activation{background:transparent!important;border:0!important;padding:0!important;margin:0 0 6px!important;justify-content:flex-end}.cel-drafts .draft-audio-activation>label,.cel-drafts .draft-audio-activation>.draft-adaptation-hint{display:none!important}.cel-drafts .cel-adaptation-stop{font-size:11px;color:#80664c;background:transparent;border-color:#e3d3c0}
.cel-drafts .draft-audio-activation{display:none!important}.cel-drafts .draft-adaptation-nav>.cel-adaptation-stop{margin-left:auto;align-self:center;display:inline-flex;align-items:center;gap:6px;min-height:30px;padding:3px 9px;color:#75421f!important}.cel-drafts .cel-adaptation-stop .dashicons,.cel-drafts .cel-adaptation-gate-card .dashicons,.cel-drafts .cel-estimate-actions .dashicons{color:#75421f!important}.cel-drafts .draft-adaptation-nav{align-items:center}.cel-drafts .draft-panel.draft-audio-panel{margin-top:0!important}.cel-drafts .draft-audio-header.draft-stable-header,.cel-drafts .draft-book-panel #cel-adaptation-fields{border-top:0!important;border-radius:0 0 18px 18px!important;box-shadow:none!important;margin-top:0!important}.cel-drafts .draft-adaptation-nav,.cel-drafts .draft-stable-header .draft-adaptation-nav{border:0!important;border-radius:0!important;margin-top:0!important;background:transparent!important;box-shadow:none!important}.cel-drafts:has(.draft-panel.draft-audio-panel) .draft-story-topline.draft-story-title-card~nav.draft-main-nav.nav-tab-wrapper{margin-bottom:0!important}.cel-drafts .draft-adaptation-nav>.cel-adaptation-stop[hidden]{display:none!important}.cel-drafts .cel-adaptation-stop[hidden],.cel-drafts .cel-adaptation-gate[hidden]{display:none!important}.cel-drafts .cel-adaptation-inactive .draft-audio-header,.cel-drafts .cel-adaptation-inactive #cel-adaptation-fields{filter:blur(3px);opacity:.45!important}.cel-drafts .cel-adaptation-gate{position:absolute;inset:0;z-index:25;display:flex;align-items:flex-start;justify-content:center;padding:clamp(35px,8vh,100px) 16px 30px;background:rgba(60,40,25,.35);border-radius:10px;box-sizing:border-box}.cel-drafts .cel-adaptation-gate-card{position:sticky;top:100px;text-align:center;background:#fffaf4;border:1px solid #e3d3c0;border-radius:14px;padding:26px 32px;max-width:100%;box-shadow:0 8px 30px #30201030;color:#75421f}.cel-drafts .cel-adaptation-gate-card>.dashicons{font-size:32px;width:32px;height:32px}.cel-drafts .cel-adaptation-gate-card h2{margin:8px 0}.cel-drafts .cel-adaptation-gate-card .button{margin-top:8px}

.cel-drafts .draft-story-top-progress>.cel-estimate,.cel-drafts .draft-activity-estimate-stack>.cel-estimate{row-gap:6px}
.cel-drafts .draft-story-top-progress>.cel-estimate>div:not(.cel-estimate-actions),.cel-drafts .draft-activity-estimate-stack>.cel-estimate>div:not(.cel-estimate-actions){grid-template-columns: subgrid;grid-column:1;display:flex;align-items:baseline;gap:12px;line-height:1.4}
.cel-drafts .draft-story-top-progress>.cel-estimate>div>small:first-child,.cel-drafts .draft-activity-estimate-stack>.cel-estimate>div>small:first-child{font-size:13px!important;font-weight:400!important;color:#80664c!important;line-height:1.4!important}
.cel-drafts .draft-story-top-progress>.cel-estimate>div>strong,.cel-drafts .draft-activity-estimate-stack>.cel-estimate>div>strong{font-size:14px!important;font-weight:600!important;color:#624a34!important;line-height:1.4!important}
@media(min-width:521px){.cel-drafts .draft-story-top-progress>.cel-estimate .cel-estimate-actions,.cel-drafts .draft-activity-estimate-stack>.cel-estimate .cel-estimate-actions{grid-row:1/span 4}}
.cel-drafts .draft-story-title-card .draft-story-top-progress,.cel-drafts .draft-compact-activity-head>.draft-activity-estimate-stack{background:transparent!important;box-shadow:none!important}
.cel-drafts .draft-story-top-progress>.cel-estimate,.cel-drafts .draft-activity-estimate-stack>.cel-estimate{color:#75421f;column-gap:18px;padding-right:18px!important}
.cel-drafts .draft-story-top-progress>.cel-estimate small,.cel-drafts .draft-activity-estimate-stack>.cel-estimate small{color:#80664c}
.cel-drafts .draft-story-top-progress>.cel-estimate .button,.cel-drafts .draft-activity-estimate-stack>.cel-estimate .button{background:#faf7f1;border-color:#d8cbb9;color:#75421f}
.cel-estimate-dialog .cel-estimate-tabs button{flex:1;justify-content:center;min-height:40px;padding:8px 12px;box-sizing:border-box;font-size:13px;line-height:20px;color:#75421f}
.cel-estimate-dialog .cel-estimate-tabs button .dashicons{color:inherit;font-size:17px;width:17px;height:17px}
.cel-estimate-dialog [data-estimate-panel]{margin:0;padding:0;background:transparent;color:inherit}
.cel-drafts .draft-story-topline.draft-story-title-card{position:sticky;top:calc(var(--wp-admin--admin-bar--height,32px) + 6px);z-index:35}
.cel-drafts .draft-story-breadcrumb{display:none;flex:0 0 100%;min-width:0;align-items:center;gap:6px;flex-wrap:wrap;font-size:11px;line-height:1.35;color:#876b51;border-top:1px solid #eee5da;padding-top:5px}
.cel-drafts .draft-story-title-card.is-pinned{padding:7px 12px;gap:4px 12px;box-shadow:0 4px 12px #50382020}
.cel-drafts .draft-story-title-card.is-pinned .draft-story-breadcrumb{display:flex}
.cel-drafts .draft-story-breadcrumb a{color:#75421f;text-decoration:none}
.cel-drafts .draft-story-breadcrumb a:hover{text-decoration:underline}
.cel-drafts .draft-story-breadcrumb [aria-current=location]{font-weight:600;color:#75421f}
.cel-drafts.has-pinned-story .draft-writing-workspace{--draft-admin-offset:var(--cel-story-sticky-bottom)}
.cel-drafts.has-pinned-story :is(.bk-fabrication .bk-grid>.bk-white-panel:last-child,.bk-final-sticky,.draft-book-panel .draft-publish-side,.bk-compose-sidebar,.bk-compose-right,.bk-vertical,.draft-linked-top-actions,.draft-linked-book-layout .draft-shared-activities-workflow){top:var(--cel-story-sticky-bottom)!important;max-height:calc(100dvh - var(--cel-story-sticky-bottom) - 16px)}
@media(max-width:782px){.cel-drafts .draft-story-topline.draft-story-title-card{top:0}}

.cel-drafts .draft-writing-identity{margin-top:0}
.cel-drafts .draft-audio-tag-ai.button{background:#f5ece1;color:#75421f;border-color:#e1d5c7;border-radius:6px}
.cel-drafts .draft-audio-tag-status{font-size:11px;color:#75421f;flex-basis:100%}
.cel-drafts .draft-audio-tag-status:empty{display:none}
.cel-drafts .draft-summary-head{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:5px}
.cel-drafts .draft-summary-head>label{margin:0}
.cel-drafts .draft-summary-head .draft-summary-ai.button{min-height:26px;line-height:24px;padding:0 8px;border-color:transparent;background:#f5ece1;color:#75421f;font-size:11px;border-radius:6px}
.cel-drafts .draft-summary-status{margin:6px 0;padding:8px;border-radius:6px;background:#faf4eb;color:#75421f;white-space:pre-wrap}
.cel-drafts .draft-summary-status[hidden]{display:none}
.cel-drafts .draft-summary-status .draft-summary-actions{display:flex;gap:6px;flex-wrap:wrap;margin-top:8px}
.cel-drafts .draft-writing-identity #draft-common-summary{display:block;width:100%;height:auto;min-height:72px;max-height:none;box-sizing:border-box;overflow-y:hidden;resize:none;line-height:1.5}
@media(max-width:600px){.cel-drafts .draft-story-title-card{padding:10px 12px;gap:8px}.cel-drafts .draft-story-title-card .draft-title-with-play{flex-basis:100%}.cel-drafts .draft-story-title-card .draft-story-top-progress{margin-left:0}.cel-drafts .draft-story-title-card .draft-format-icons{justify-content:flex-start}}

.cel-drafts .draft-writing-identity .draft-identity-classification-box{background:#fffdfa;border:1px solid #e8dfd3;border-radius:9px;padding:11px 13px;box-shadow:none;margin-top:3px}
.cel-drafts .draft-identity-actions{display:flex;gap:6px;align-items:center;flex-wrap:wrap}.cel-drafts .draft-classify-status{display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding:8px;color:#75421f;background:#faf4eb;border-radius:6px}.cel-drafts .draft-classify-status[hidden]{display:none}.cel-drafts .draft-classify-status label{display:inline-flex;align-items:center;gap:3px}.cel-drafts .draft-identity-classification-box .draft-identity-summary-head{margin:0 0 7px;padding:0 0 8px;border-bottom:1px solid #eee6dc;font-size:13px;font-weight:600}
.cel-drafts .draft-identity-classification-box .draft-identity-open.button{border-color:transparent;background:#f5ece1;border-radius:6px;min-height:26px;padding:0 8px;font-size:11px;line-height:24px}
.cel-drafts .draft-identity-classification-box .draft-writing-tags{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 14px;margin:0}
.cel-drafts .draft-identity-classification-box .draft-tag-group{display:flex;flex-direction:column;gap:4px;padding:7px 0;min-width:0;border-bottom:1px solid #f1eae2}
.cel-drafts .draft-identity-classification-box .draft-tag-group[data-tax=cel_book_event]{order:1}
.cel-drafts .draft-identity-classification-box .draft-tag-group[data-tax=cel_book_season]{order:2}
.cel-drafts .draft-identity-classification-box .draft-tag-group[data-tax=cel_book_month]{order:3}
.cel-drafts .draft-identity-classification-box .draft-tag-group[data-tax=cel_book_age]{order:4}
.cel-drafts .draft-identity-classification-box .draft-tag-group[data-tax=cel_book_collection]{order:5;grid-column:1/-1}
.cel-drafts .draft-identity-classification-box .draft-tag-group[data-tax=cel_collection]{order:6;grid-column:1/-1;border-bottom:0;padding-bottom:0}
.cel-drafts .draft-identity-classification-box .draft-tag-group>strong{font-size:10px;line-height:1.3;font-weight:600;color:#938272}
.cel-drafts .draft-identity-classification-box .draft-tag-values{display:flex;align-items:center;flex-wrap:wrap;gap:4px;min-width:0}
.cel-drafts .draft-classification-chip{display:inline-flex;align-items:center;max-width:100%;min-width:0;box-sizing:border-box;gap:4px;padding:3px 7px;border-radius:5px;background:#f3ece3;color:#75421f;font-size:11px;line-height:1.35;font-weight:500;overflow-wrap:anywhere;white-space:normal}
.cel-drafts .draft-classification-chip>span{display:inline-flex;align-items:center;gap:4px;min-width:0}
.cel-drafts .draft-classification-chip .draft-tax-emoji{font-size:12px;width:auto;height:auto;line-height:1.2;flex:none}
.cel-drafts .draft-classification-chip[data-tone=winter]{background:#e8f4fc;color:#285d7e}
.cel-drafts .draft-classification-chip[data-tone=autumn]{background:#fff0df;color:#8b451d}
.cel-drafts .draft-classification-chip[data-tone=family]{background:#fcebf0;color:#8b4762}
.cel-drafts .draft-classification-chip[data-tone=nature]{background:#edf6e7;color:#426438}
.cel-drafts .draft-classification-chip[data-tone=sun]{background:#fff6d8;color:#805a17}
.cel-drafts .draft-identity-classification-box .draft-tag-empty{font-size:11px;color:#938272;font-style:italic;line-height:1.4;padding:3px 0}
@container(min-width:650px){.cel-drafts .draft-identity-classification-box .draft-writing-tags{grid-template-columns:repeat(3,minmax(0,1fr))}.cel-drafts .draft-identity-classification-box .draft-tag-group[data-tax=cel_book_collection]{grid-column:auto}.cel-drafts .draft-identity-classification-box .draft-tag-group[data-tax=cel_collection]{grid-column:auto;padding-bottom:7px;border-bottom:1px solid #f1eae2}}

.cel-drafts .draft-publish-side .draft-pub-status[data-status=publish][data-changed=true],.cel-drafts .draft-story-card-stages [data-status=audio_update]{background:#fff0df;color:#98501e}
.cel-drafts .draft-public-version-link{display:inline-flex;align-items:center;gap:4px;font-size:12px;color:#75421f;margin:0 0 8px;text-decoration:none}
.cel-drafts .draft-public-version-link .dashicons{font-size:13px;width:13px;height:13px}

.cel-drafts .draft-existing-own{margin-top:10px;padding-top:10px;border-top:1px solid #e8dfd3;color:#75421f;font-size:12px}
.cel-drafts .draft-existing-own>div{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;padding:6px 0}
.cel-drafts .draft-existing-own small{color:#786354}

.cel-drafts .draft-story-cover-activity,.cel-drafts .draft-story-extra-activities{background:#fffdfa;border:1px solid #e8dfd3;box-shadow:0 3px 12px #50382014!important;padding:14px;border-radius:10px}
.cel-drafts .draft-story-cover-activity{margin:0 0 16px}
.cel-drafts .draft-story-cover-activity .draft-pub-heading{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.cel-drafts .draft-cover-activity-status{font-size:11px;color:#8f6546;background:#f4eadf;padding:4px 7px;border-radius:5px}
.cel-drafts .draft-cover-activity-status[data-ready=true]{background:#e5f1e7;color:#35623c}
.cel-drafts .draft-story-cover-files{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:10px 0}
.cel-drafts .draft-story-cover-file{display:grid;grid-template-columns:1fr;gap:4px;min-width:0;background:#fff;border:1px solid #eee5db;border-radius:7px;padding:8px;text-align:center;color:#75421f}
.cel-drafts .draft-story-cover-file>div{height:105px;background:#f6f1ea;border-radius:5px;display:grid;place-items:center;overflow:hidden}
.cel-drafts .draft-story-cover-file img{height:100%;width:100%;object-fit:contain}
.cel-drafts .draft-story-cover-file strong{font-size:12px}.cel-drafts .draft-story-cover-file small{font-size:11px;color:#786354}
.cel-drafts .draft-story-cover-footer{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;color:#786354}
.cel-drafts .draft-story-extra-activities .draft-activity-action-bar{margin:8px 0 12px}
.cel-drafts .draft-story-extra-activities .draft-activity-action-bar .dashicons{color:#75421f}
.cel-drafts dialog.draft-activity-editor-dialog{width:min(1150px,94vw);max-width:94vw;height:min(800px,90vh);max-height:90vh;padding:14px;overflow:hidden;display:flex;flex-direction:column;gap:8px}
.cel-drafts .draft-activity-editor-dialog .draft-file-dialog-head{margin:0}
.cel-drafts .draft-activity-editor-frame{width:100%;min-height:0;flex:1;border:1px solid #e8dfd3;border-radius:8px;background:#fff}
.cel-drafts .draft-activity-editor-dialog .draft-dialog-actions{margin:0}
html:has(.draft-embedded-activity){padding-top:0!important;margin-top:0!important}
body:has(.draft-embedded-activity) #wpadminbar,body:has(.draft-embedded-activity) #adminmenumain,body:has(.draft-embedded-activity) #wpfooter,body:has(.draft-embedded-activity) #screen-meta,body:has(.draft-embedded-activity) #screen-meta-links{display:none!important}
body:has(.draft-embedded-activity) #wpcontent,body:has(.draft-embedded-activity) #wpbody-content{margin:0!important;padding:0!important;min-height:0!important}
.cel-drafts.draft-embedded-activity{max-width:none;margin:0!important;padding:10px!important;box-sizing:border-box}
.cel-drafts.draft-embedded-activity>.draft-story-back,.cel-drafts.draft-embedded-activity .draft-linked-editor-origin>a{display:none}
.cel-drafts.draft-embedded-activity>.draft-panel{margin-top:8px;padding:12px}
.cel-drafts .draft-story-extra-activities .draft-activity-compact .draft-ill-summary{grid-template-columns:52px minmax(0,1fr) minmax(100px,160px) auto}.cel-drafts .draft-story-extra-activities .draft-activity-editor-open{white-space:nowrap;justify-self:end}.cel-drafts .draft-story-extra-activities .draft-activity-action-bar .draft-activity-editor-open{justify-self:auto}@media(max-width:700px){.cel-drafts .draft-story-extra-activities .draft-activity-compact .draft-ill-summary{grid-template-columns:42px minmax(0,1fr) auto}.cel-drafts .draft-story-extra-activities .draft-activity-compact .draft-ill-status-label{grid-column:2;grid-row:2}.cel-drafts .draft-story-extra-activities .draft-activity-compact .draft-activity-editor-open{grid-column:3;grid-row:1}}

.cel-drafts .draft-story-cover-files{grid-template-columns:repeat(2,minmax(0,1fr));gap:7px;margin:6px 0}
.cel-drafts .draft-story-cover-file{display:grid;grid-template-columns:44px minmax(0,1fr);grid-template-rows:auto auto;align-content:center;align-items:center;text-align:left;padding:5px 7px;column-gap:7px;row-gap:2px}
.cel-drafts .draft-story-cover-file>div{grid-row:1/3;height:44px;width:44px}.cel-drafts .draft-story-cover-file strong{font-size:11px}.cel-drafts .draft-story-cover-file small{font-size:10px}
.cel-drafts .draft-story-cover-activity{padding:10px;margin-bottom:12px}.cel-drafts .draft-story-cover-footer .button{font-size:11px;min-height:26px;line-height:24px}
.cel-drafts .draft-tag-group[data-tax=characters]{order:7;grid-column:1/-1;border-top:1px solid #f1eae2;border-bottom:0}
.cel-drafts .draft-character-chip img{width:24px;height:24px;object-fit:contain;border-radius:4px;background:white}
.cel-drafts .draft-publish-layout .draft-pub-classification-box{display:block;padding:12px 14px;container-type:inline-size}
.cel-drafts .draft-pub-classification-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding-bottom:9px;border-bottom:1px solid #eee6dc;color:#75421f}
.cel-drafts .draft-pub-classification-head .draft-pub-linked{white-space:nowrap;flex:none}
.cel-drafts .draft-pub-classification-box .draft-pub-tax-chips{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 16px;margin:0}
.cel-drafts .draft-pub-classification-box .draft-tag-group{display:flex;flex-direction:column;align-items:flex-start;gap:5px;padding:9px 0;min-width:0;border-bottom:1px solid #f1eae2}
.cel-drafts .draft-pub-classification-box .draft-tag-group>strong{font-size:11px;line-height:1.35;color:#786354;font-weight:600}
.cel-drafts .draft-pub-classification-box .draft-tag-values{display:flex;align-items:center;flex-wrap:wrap;gap:5px;max-width:100%;min-width:0}
.cel-drafts .draft-pub-classification-box .draft-tag-group[data-tax=cel_book_event]{order:1}
.cel-drafts .draft-pub-classification-box .draft-tag-group[data-tax=cel_book_season]{order:2}
.cel-drafts .draft-pub-classification-box .draft-tag-group[data-tax=cel_book_month]{order:3}
.cel-drafts .draft-pub-classification-box .draft-tag-group[data-tax=cel_book_age]{order:4}
.cel-drafts .draft-pub-classification-box .draft-tag-group[data-tax=cel_book_collection]{order:5;grid-column:1/-1}
.cel-drafts .draft-pub-classification-box .draft-tag-group[data-tax=cel_collection]{order:6;grid-column:1/-1}
.cel-drafts .draft-pub-classification-box .draft-tag-group[data-tax=characters]{order:7;grid-column:1/-1;border-top:0;border-bottom:0;padding-bottom:0}
@container(min-width:520px){.cel-drafts .draft-pub-classification-box .draft-pub-tax-chips{grid-template-columns:repeat(6,minmax(0,1fr))}.cel-drafts .draft-pub-classification-box .draft-tag-group[data-tax=cel_book_event],.cel-drafts .draft-pub-classification-box .draft-tag-group[data-tax=cel_book_season],.cel-drafts .draft-pub-classification-box .draft-tag-group[data-tax=cel_book_month]{grid-column:span 2}.cel-drafts .draft-pub-classification-box .draft-tag-group[data-tax=cel_book_age],.cel-drafts .draft-pub-classification-box .draft-tag-group[data-tax=cel_book_collection]{grid-column:span 3}}
@container(max-width:280px){.cel-drafts .draft-pub-classification-box .draft-pub-tax-chips{grid-template-columns:1fr}}

.cel-drafts .draft-story-character-picker{margin:12px 0;padding:10px;border:1px solid #e8dfd3;border-radius:8px;background:#fffdfa}
.cel-drafts .draft-story-character-picker .draft-pub-pick-list{max-height:240px;overflow:auto}
.cel-drafts .draft-publication-character-summary{display:flex;flex-wrap:wrap;gap:4px;margin:6px 0 10px}
.cel-drafts .draft-character-grid:not(.is-list){grid-template-columns:repeat(auto-fill,minmax(min(255px,100%),1fr));gap:14px;align-items:stretch}
.cel-drafts .draft-character-grid .draft-character-card{padding:14px;gap:8px;min-height:0}
.cel-drafts .draft-character-grid.is-list .draft-character-card .draft-fold-main{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));align-items:center}
.cel-drafts .draft-character-form .draft-main-nav{display:flex;gap:4px;background:#75421f;padding:6px;border:0;border-radius:10px;overflow:auto;flex-wrap:wrap}
.cel-drafts .draft-character-form .cel-form-tab{border:0;border-radius:6px;background:transparent;color:#fff8ee;padding:8px 10px;font-weight:600;white-space:nowrap;box-shadow:none}
.cel-drafts .draft-character-form .cel-form-tab.active{background:#fffaf0;color:#75421f}
.cel-drafts .draft-character-subtabs{display:flex;flex-wrap:wrap;gap:6px;border-bottom:1px solid #e8dfd3;padding-bottom:8px;margin-bottom:12px}.cel-drafts .draft-character-subtabs button{border:1px solid transparent;border-radius:7px;background:transparent;color:#786354;padding:8px 12px;cursor:pointer;font-weight:600}.cel-drafts .draft-character-subtabs button.active{background:#f4e9dc;border-color:#e8dfd3;color:#75421f}.cel-drafts .draft-character-subtabs small{font-weight:400;font-size:11px;margin-left:4px}.cel-drafts [data-character-subpanel][hidden],.cel-drafts .draft-character-step[hidden]{display:none!important}
.cel-drafts .draft-character-form .cel-form-panel{padding:12px!important;background:#faf7f1;border:1px solid #e8dfd3;border-radius:10px;box-shadow:0 2px 6px #50382012}
.cel-drafts .draft-character-form .cel-form-panel[hidden]{display:none!important}
.cel-drafts .draft-character-editor .draft-shared-activities-layout{grid-template-columns:minmax(0,7fr) minmax(270px,3fr);margin:0;gap:16px;align-items:start}
.cel-drafts .draft-character-main,.cel-drafts .draft-character-side{min-width:0}
.cel-drafts .draft-character-editor:has(.draft-character-universe-block:not([hidden])){background:transparent!important;border:0!important;box-shadow:none!important;padding:0!important}.cel-drafts .draft-character-editor:has(.draft-character-universe-block:not([hidden])) .draft-shared-activities-layout{gap:20px}.cel-drafts .draft-character-editor:has(.draft-character-universe-block:not([hidden])) .draft-character-main>section[data-panel=identite]{border:1px solid #e8dfd3;border-radius:12px;box-shadow:0 2px 6px rgba(80,52,30,.09);padding:18px}.cel-drafts .draft-character-editor:has(.draft-character-universe-block:not([hidden])) .draft-character-main>.draft-character-universe-block{margin-top:24px}
.cel-drafts .draft-character-title-card{flex-wrap:nowrap;gap:12px;padding:10px 14px}
.cel-drafts .draft-character-title-card .cel-person-live-name{flex:1;min-width:0;margin:0;overflow-wrap:anywhere}
.cel-drafts .draft-character-title-card .draft-story-top-progress{flex:none}
.cel-drafts .draft-character-title-card .draft-character-top-progress{display:flex;align-items:center;gap:6px;flex-wrap:wrap;justify-content:flex-end}
.cel-drafts .draft-character-top-progress .draft-format-icon{width:auto;min-width:55px;display:inline-flex;align-items:center;justify-content:center;gap:5px;padding:4px 8px;white-space:nowrap}
.cel-drafts .draft-character-top-progress .draft-format-icon:has(.draft-character-album-percent){background:#f2e7d9;color:#75421f}
@media(max-width:480px){.cel-drafts .draft-character-top-progress{max-width:76px}.cel-drafts .draft-character-top-progress .draft-format-icon{min-width:48px;padding:3px 5px}}
.cel-drafts .draft-character-portrait{flex:none;min-width:0}
.cel-drafts .draft-character-portrait .cel-section-image{margin:0;padding:0;border:0;background:transparent;display:flex;align-items:center;gap:5px}
.cel-drafts .draft-character-portrait .cel-section-image h4,.cel-drafts .draft-character-portrait .cel-section-image .description{display:none}
.cel-drafts .draft-character-portrait .cel-section-image-preview{box-sizing:border-box;width:64px!important;height:64px!important;max-width:64px;max-height:64px;aspect-ratio:1/1;object-fit:contain;border:1px solid #e8dfd3;border-radius:7px;background:#fff;margin:0!important}
.cel-drafts .draft-character-portrait .cel-section-image-actions{display:flex;flex-direction:column;gap:3px;margin:0}
.cel-drafts .draft-character-portrait .cel-section-image-actions .button{font-size:0!important;line-height:1!important;min-height:24px;width:25px;padding:3px!important;border-radius:5px;background:#fff;color:#75421f;border-color:#e4d9ca;position:relative}
.cel-drafts .draft-character-portrait .cel-select-section-image:before,.cel-drafts .draft-character-portrait .cel-remove-section-image:before{font:16px/1 dashicons;display:inline-block}
.cel-drafts .draft-character-portrait .cel-select-section-image:before{content:"\\f464"}
.cel-drafts .draft-character-portrait .cel-remove-section-image:before{content:"\\f182"}
@media(max-width:480px){.cel-drafts .draft-character-title-card{gap:7px}.cel-drafts .draft-character-portrait .cel-section-image-preview{width:48px!important;height:48px!important;max-width:48px;max-height:48px}.cel-drafts .draft-character-title-card .cel-person-live-name{font-size:17px}}
.cel-drafts .draft-character-publication .draft-character-pub-status{display:flex;justify-content:space-between;align-items:center;padding:10px;border:1px solid #e8dfd3;border-radius:8px;background:#fff}.cel-drafts .draft-character-recap{display:grid;gap:8px;margin:12px 0}.cel-drafts .draft-character-recap-group{border:1px solid #e8dfd3;background:#fffdfa;border-radius:8px;padding:10px}.cel-drafts .draft-character-recap-group summary{cursor:pointer;color:#75421f;font-weight:600}.cel-drafts .draft-character-recap-group dl{display:grid;gap:0;margin:8px 0 0}.cel-drafts .draft-character-recap-group dl>div{display:grid;grid-template-columns:minmax(90px,1fr) minmax(0,2fr);gap:10px;padding:7px 0;border-top:1px solid #eee6dc}.cel-drafts .draft-character-recap-group dt{font-weight:600;color:#75421f}.cel-drafts .draft-character-recap-group dd{margin:0;white-space:pre-wrap;overflow-wrap:anywhere;color:#584638}.cel-drafts .draft-character-album-recap small{display:block;color:#786354;margin-top:8px}.cel-drafts .draft-character-pub-actions{padding:12px;border-top:1px solid #e8dfd3}.cel-drafts .draft-character-publish.button{background:#75421f;color:#fff;border-color:#75421f}.cel-drafts .draft-character-workflow{padding:12px!important}
.cel-drafts .draft-character-workflow .draft-character-count{font-size:12px;color:#786354;margin:6px 0 12px}
.cel-drafts .draft-character-main>.draft-character-universe-block{margin-top:24px;padding:18px;border:1px solid #e8dfd3;border-radius:10px;background:#f9f5ef;box-shadow:0 2px 6px rgba(117,66,31,.06)}.cel-drafts .draft-character-universe-block>h3{margin-top:0}.cel-drafts .draft-character-workflow-group[data-character-group=univers]{margin-top:18px;padding-top:12px;border-top:1px solid #e8dfd3}.cel-drafts .draft-character-workflow-group{margin:0 0 13px}.cel-drafts .draft-character-workflow-group[hidden]{display:none!important}
.cel-drafts .draft-character-album-workflows{display:grid;gap:8px;margin-top:8px}
.cel-drafts .draft-character-album-workflow-empty{color:#786354;font-size:12px}
.cel-drafts .draft-character-album-workflow-empty[hidden]{display:none!important}
.cel-drafts .draft-character-album-workflows details{border:1px solid #e8dfd3;border-radius:8px;background:#fff;min-width:0}
.cel-drafts .draft-character-album-workflows summary{display:flex;align-items:center;gap:7px;cursor:pointer;padding:9px;color:#75421f;list-style:none;font-size:12px}
.cel-drafts .draft-character-album-workflows summary::-webkit-details-marker{display:none}
.cel-drafts .draft-character-album-workflows summary:before{content:"";border-top:5px solid transparent;border-bottom:5px solid transparent;border-left:5px solid #a85722;flex:none}
.cel-drafts .draft-character-album-workflows details[open] summary:before{transform:rotate(90deg)}
.cel-drafts .draft-character-album-workflows .cel-side-album-name{flex:1;min-width:0;overflow-wrap:anywhere;font-weight:600}
.cel-drafts .draft-character-album-workflows summary small{flex:none;color:#786354;font-weight:600;white-space:nowrap}
.cel-drafts .draft-character-album-workflows details[data-complete=true] summary{color:#427348}
.cel-drafts .draft-character-album-workflows .cel-side-album-body{padding:0 7px 8px}
.cel-drafts .draft-character-album-workflows .cel-side-album-progress{display:flex;align-items:center;gap:6px;color:#786354;font-size:11px;margin:0 0 7px}
.cel-drafts .draft-character-album-workflows .cel-side-album-meter{flex:1;height:5px;background:#eee5da;border-radius:8px;overflow:hidden}
.cel-drafts .draft-character-album-workflows .cel-side-album-meter i{display:block;height:100%;background:#a85722;border-radius:8px}
.cel-drafts .draft-character-album-workflows details[data-complete=true] .cel-side-album-meter i{background:#62946a}
.cel-drafts .draft-character-album-workflows .cel-side-album-step{display:flex;align-items:center;justify-content:space-between;gap:6px;padding:6px;border:1px solid #e8dfd3;border-radius:6px;margin:4px 0;background:#f2f0ed;font-size:12px}
.cel-drafts .draft-character-album-workflows .cel-side-album-step[data-state=validated]{background:#e8f2e6;border-color:#dbe7d8;color:#427348}
.cel-drafts .draft-character-album-workflows .cel-side-album-step[data-next=true],.cel-drafts .draft-character-album-workflows .cel-side-album-step[data-state=working]{background:#fff1e2;border-color:#e7c4a4}
.cel-drafts .draft-character-album-workflows .cel-side-album-step select{width:105px;max-width:48%;min-width:0;flex:0 0 105px;font-size:11px;margin:0;color:#75421f}
.cel-drafts .draft-character-album-workflows .cel-side-album-step select:focus{border-color:#a87750;box-shadow:0 0 0 1px #a87750;outline:none}
.cel-drafts .draft-character-album-workflows .cel-side-album-open{margin-top:5px;font-size:11px}
.cel-drafts .draft-character-group-head{display:flex;justify-content:space-between;align-items:center;gap:8px;color:#75421f;background:#efe5d8;border-radius:6px;padding:8px;margin-bottom:6px}
.cel-drafts .draft-character-group-head small{white-space:nowrap;font-weight:600}
.cel-drafts .draft-character-workflow .draft-character-step{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:7px;margin:4px 0;min-width:0}
.cel-drafts .draft-character-workflow .draft-character-step>span{min-width:0;overflow-wrap:anywhere;font-size:12px}
.cel-drafts .draft-character-workflow .draft-character-step select{flex:0 0 105px;width:105px;max-width:46%;min-width:0;font-size:12px}
.cel-drafts .draft-character-workflow .draft-character-step[data-future=true]{background:#f2f1ef;border-color:#dedbd7;color:#888079}
.cel-drafts .draft-character-workflow .draft-character-step[data-future=false]:has(select:not([data-status=validated])){background:#fff1e2;border-color:#e7c4a4}
.cel-drafts .draft-character-side .cel-section-image{margin:0;padding:0;border:0;background:transparent}
.cel-drafts .draft-character-side .cel-section-image h4,.cel-drafts .draft-character-side .cel-section-image .description{display:none}
.cel-drafts .draft-character-side .cel-section-image-preview{max-height:230px;max-width:100%;object-fit:contain}
.cel-drafts .draft-character-form .cel-field-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.cel-drafts .draft-character-form .cel-field-wide{grid-column:1/-1}
.cel-drafts .draft-character-form input[type=checkbox],.cel-drafts .draft-story-character-picker input[type=checkbox]{accent-color:#75421f}
.cel-drafts .draft-character-form input[type=checkbox]:checked,.cel-drafts .draft-story-character-picker input[type=checkbox]:checked{background:#75421f;border-color:#75421f}
.cel-drafts .draft-character-form input[type=checkbox]:checked:before,.cel-drafts .draft-story-character-picker input[type=checkbox]:checked:before{filter:brightness(0) invert(1)}
.cel-drafts .draft-character-form .draft-workflow-row:has(select[data-status=validated]){background:#f1f8f2;color:#35623c}
@media(max-width:850px){.cel-drafts .draft-character-editor .draft-shared-activities-layout{grid-template-columns:1fr}}
@media(max-width:600px){.cel-drafts .draft-character-form .cel-field-grid,.cel-drafts .draft-character-grid.is-list .draft-character-card .draft-fold-main{grid-template-columns:1fr}}
.cel-drafts .draft-row-activity-progress,.cel-drafts .draft-activity-drawing-percent{color:#75421f;font-size:12px;font-weight:600}.cel-drafts .draft-activity-drawing-heading .draft-activity-drawing-percent{white-space:nowrap}.cel-drafts .draft-independent-form .draft-standalone-activity .draft-ill-summary{display:none!important}.cel-drafts .draft-story-character-picker .draft-pub-character-thumb{width:36px;height:36px;flex:0 0 36px;background:#f4ede3;border-radius:6px;display:grid;place-items:center;overflow:hidden}.cel-drafts .draft-story-character-picker .draft-pub-character-thumb img{width:100%;height:100%;object-fit:contain}.cel-drafts .draft-story-character-picker .draft-pub-character-copy{flex:1;min-width:0}.cel-drafts .draft-character-form .draft-character-editor .cel-form-panel{color:#75421f}.cel-drafts .draft-character-form .cel-field input:not([type=checkbox]),.cel-drafts .draft-character-form .cel-field textarea,.cel-drafts .draft-character-form .cel-field select{border:1px solid #dfd5c9;border-radius:7px;box-shadow:none;background:#fff}.cel-drafts .draft-character-form .cel-form-panel .button{color:#75421f;border-color:#e4d9ca}.cel-drafts .draft-character-form .cel-form-panel .button-primary{color:#fff;background:#75421f;border-color:#75421f}
/* Compact management controls shared across workshop sections. */
.cel-drafts .draft-list-tools{display:flex;align-items:center;justify-content:flex-start;gap:8px;flex-wrap:wrap;margin:10px 0 14px}
.cel-drafts .draft-list-tools>.button{order:0;flex:none;white-space:nowrap}
.cel-drafts .draft-list-tools .draft-view-switch{order:1;padding:2px;gap:1px;border-radius:6px;flex:none}
.cel-drafts .draft-list-tools .draft-filters{order:2;display:flex;align-items:center;justify-content:flex-end;flex:1 1 270px;gap:6px;min-width:0;margin:0}
.cel-drafts .draft-list-tools .draft-filter-field{flex:1 1 125px;max-width:180px;min-width:0;gap:3px;font-size:11px}
.cel-drafts :is(.draft-list-tools,.draft-library-toolbar,.draft-library-search,.draft-pile-toolbar) .button{min-height:30px!important;height:30px!important;line-height:28px!important;font-size:12px!important;padding:0 9px!important;border-radius:6px;box-sizing:border-box}
.cel-drafts .draft-list-tools .draft-view-switch .button{min-height:26px!important;height:26px!important;line-height:24px!important;padding:0 6px!important;gap:4px}
.cel-drafts .draft-list-tools .draft-view-switch .dashicons{font-size:14px;width:14px;height:14px}
.cel-drafts :is(.draft-list-tools,.draft-library-search) :is(select,input[type=search]){height:30px!important;min-height:30px!important;font-size:12px!important;line-height:28px!important;padding:0 8px!important;border-radius:6px;box-sizing:border-box;max-width:100%}
.cel-drafts :is(.draft-list-tools,.draft-library-search) select{padding-right:25px!important;background-size:12px!important;background-position:right 6px center!important}
.cel-drafts .draft-list-tools .draft-filter-field :is(select,input[type=search]){min-width:0!important;width:100%}
.cel-drafts .draft-library-toolbar{margin:8px 0!important;gap:8px!important}
.cel-drafts .draft-library-toolbar h2,.cel-drafts .draft-pile-toolbar h2{font-size:17px}
.cel-drafts .draft-library-search{gap:6px!important;margin-bottom:12px!important}
.cel-drafts .draft-library-search>select{min-width:110px!important;max-width:180px}
.cel-drafts .draft-library-query{padding:0 7px!important;flex-basis:190px!important;min-height:30px;box-sizing:border-box}
.cel-drafts .draft-library-refinements{gap:5px!important}
.cel-drafts .draft-library-seasons{gap:4px!important}
.cel-drafts .draft-library-seasons a{font-size:12px;padding:4px 9px!important}
.cel-drafts .draft-library-advanced{padding:5px 9px!important;border-radius:6px!important}
.cel-drafts .draft-library-advanced summary{font-size:12px}
.cel-drafts .draft-library-advanced-grid{gap:6px!important;padding-top:8px!important}
.cel-drafts .draft-library-advanced-grid label{gap:3px!important;font-size:11px!important;flex-basis:105px!important}
.cel-drafts .draft-activity-origin-tabs{gap:4px!important;margin-bottom:10px!important}
.cel-drafts .draft-activity-origin-tabs a{font-size:13px;padding:7px 10px!important}
.cel-drafts .draft-pile-toolbar{gap:8px!important;margin-bottom:10px!important}
.cel-drafts .draft-library-section{margin:12px 0 18px!important}
.cel-drafts .draft-library-section h3{margin-bottom:8px!important}
@media(max-width:900px){.cel-drafts .draft-list-tools .draft-filters{flex-basis:100%;justify-content:flex-start}.cel-drafts .draft-list-tools .draft-filter-field{max-width:none}}
</style>';
  if($characterView){self::character_workspace();echo '</div>';return;}
  if($activityView){self::activity_workspace();echo '</div>';return;}
  if(!$p&&!isset($_GET['new'])){
   echo '<style>
   .cel-drafts .draft-story-list-tools{display:flex;align-items:center;justify-content:flex-start;gap:8px;flex-wrap:wrap;margin:10px 0 14px}
   .cel-drafts .draft-story-list-tools>.button{flex:none;white-space:nowrap;order:0}
   .cel-drafts .draft-story-list-tools .draft-view-switch{order:1;flex:none;padding:2px;gap:1px;border-radius:6px}
   .cel-drafts .draft-story-list-tools .draft-filters{order:2;flex:1 1 540px;min-width:0;display:flex;flex-wrap:wrap;justify-content:flex-end;align-items:center;gap:5px;margin:0}
   .cel-drafts .draft-story-list-tools .draft-filter-field{flex:1 1 108px;min-width:100px;max-width:175px;gap:0;position:relative}
   .cel-drafts .draft-story-list-tools .draft-filter-field>span{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
   .cel-drafts .draft-story-list-tools .draft-filters select{display:block;width:100%;min-width:0!important;max-width:100%;height:30px!important;min-height:30px!important;font-size:12px!important;line-height:28px!important;padding:0 24px 0 8px!important;background-size:12px!important;background-position:right 6px center!important;border-radius:6px;box-sizing:border-box}
   .cel-drafts .draft-story-list-tools .button{height:30px!important;min-height:30px!important;font-size:12px!important;line-height:28px!important;padding:0 9px!important;border-radius:6px;box-sizing:border-box}
   .cel-drafts .draft-story-list-tools .draft-view-switch .button{height:26px!important;min-height:26px!important;line-height:24px!important;padding:0 6px!important;gap:4px}
   .cel-drafts .draft-story-list-tools .draft-view-switch .dashicons{font-size:14px;width:14px;height:14px}
   .cel-drafts .draft-story-list-tools .draft-reset{font-size:11px;white-space:nowrap}
   @media(max-width:1100px){.cel-drafts .draft-story-list-tools .draft-filters{justify-content:flex-start;flex-basis:100%}.cel-drafts .draft-story-list-tools .draft-filter-field{max-width:none}}
   @media(max-width:600px){.cel-drafts .draft-story-list-tools .draft-filter-field{flex-basis:calc(50% - 5px)}}
   </style><div class="draft-list-tools draft-story-list-tools"><a class="button button-primary" href="'.esc_url(self::url(['new'=>1])).'">+ Nouvelle histoire</a>';
   $status_filter=sanitize_key($_GET['progress']??'');
   $phase=sanitize_key($_GET['phase']??'all');$phaseLabels=['all'=>'Toutes','writing'=>'Brouillons et rédaction','adaptation'=>'Adaptations en cours','published'=>'Publiées'];if(!isset($phaseLabels[$phase]))$phase='all';
   $format=sanitize_key($_GET['format']??'all');if(in_array($phase,['writing','all'],true)||!in_array($format,['all','audio','book','both'],true))$format='all';
   $filter_types=['theme'=>['cel_collection','Tous les thèmes','Thème','tag'],'event'=>['cel_book_event','Tous les événements','Événement','calendar-alt'],'season'=>['cel_book_season','Toutes les saisons','Saison','palmtree']];
   $filters=[];$terms_by_tax=[];
   foreach($filter_types as $param=>$config){
    $filters[$param]=absint($_GET[$param]??0);
    $ts=get_terms(['taxonomy'=>$config[0],'hide_empty'=>false]);$terms_by_tax[$config[0]]=[];
    if(!is_wp_error($ts))foreach($ts as $t)$terms_by_tax[$config[0]][(int)$t->term_id]=$t->name;
   }
   echo '<form class="draft-filters" method="get"><input type="hidden" name="page" value="'.esc_attr(self::SLUG).'"><input type="hidden" name="phase" value="'.esc_attr($phase).'"><input type="hidden" name="format" value="'.esc_attr($format).'">';
   foreach($filter_types as $param=>$config){
    echo '<label class="draft-filter-field"><span>'.esc_html($config[2]).'</span><select name="'.esc_attr($param).'" aria-label="'.esc_attr($config[2]).'"><option value="0">'.esc_html($config[1]).'</option>';
    foreach($terms_by_tax[$config[0]] as $tid=>$name)echo '<option value="'.esc_attr($tid).'" '.selected($filters[$param],$tid,false).'>'.esc_html($name).'</option>';
    echo '</select></label>';
   }
   echo '<label class="draft-filter-field"><span>Avancement</span><select name="progress" aria-label="Statut d’avancement"><option value="">Tous les statuts</option>';foreach(self::story_statuses() as $key=>$label)echo '<option value="'.esc_attr($key).'" '.selected($status_filter,$key,false).'>'.esc_html($label).'</option>';
   echo '</select></label><button class="button">Filtrer</button>';
   if(array_filter($filters)||$status_filter!=='')echo '<a class="draft-reset" href="'.esc_url(self::url(['phase'=>$phase,'format'=>$format])).'">Réinitialiser</a>';
   echo '</form>';self::workspace_view_switch('stories');echo '</div>';
   $storyRows=[];$phaseCounts=array_fill_keys(array_keys($phaseLabels),0);
   foreach(get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>-1,'orderby'=>'modified','order'=>'DESC']) as $row){
    $d=self::shared_illustrations((array)get_post_meta($row->ID,self::META,true));$stages=self::story_stage_keys($d,$row->post_title,$row->post_content);
    $audioLive=(bool)array_intersect($stages,['audio_published','audio_update']);
    $bookDone=in_array('book_finished',$stages,true);
    $hasAudio=self::adaptation_enabled($d,'audio');$hasBook=self::adaptation_enabled($d,'book');
    $inAdaptation=($hasAudio&&!$audioLive)||($hasBook&&!$bookDone);
    $phases=[];if($audioLive||$bookDone)$phases[]='published';if($inAdaptation)$phases[]='adaptation';if(!$phases)$phases[]='writing';
    foreach($phases as $category)$phaseCounts[$category]++;$phaseCounts['all']++;
    $formats=['adaptation'=>['audio'=>$hasAudio&&!$audioLive,'book'=>$hasBook&&!$bookDone],'published'=>['audio'=>$audioLive,'book'=>$bookDone],'writing'=>['audio'=>$hasAudio,'book'=>$hasBook]];
    $storyRows[]=[$row,$d,$stages,$phases,$formats];
   }
   echo '<style>.cel-drafts .draft-story-phase-tabs{display:flex;flex-wrap:wrap;gap:4px;padding:5px;background:#75421f;border-radius:9px;margin:0 0 12px}.cel-drafts .draft-story-phase-tabs a{display:inline-flex;align-items:center;gap:6px;padding:6px 10px;border-radius:6px;color:#fff4e8;font-size:12px;font-weight:600;text-decoration:none;line-height:1.4}.cel-drafts .draft-story-phase-tabs a:hover{background:#ffffff20}.cel-drafts .draft-story-phase-tabs a.is-active{background:#fffaf3;color:#75421f}.cel-drafts nav.draft-story-phase-tabs>a,.cel-drafts nav.draft-story-phase-tabs>a.is-active,.cel-drafts nav.draft-story-phase-tabs>a[aria-current=page]{font-weight:500!important}.cel-drafts nav.draft-story-phase-tabs>a>small{font-weight:500!important}.cel-drafts .draft-story-phase-tabs small{font-size:11px;background:#ffffff20;padding:1px 5px;border-radius:9px}.cel-drafts .draft-story-phase-tabs a.is-active small{background:#eadbc6}.cel-drafts .draft-story-phase-tabs .dashicons{width:15px;height:15px;font-size:15px}</style><nav class="draft-story-phase-tabs" aria-label="Étapes des histoires">';
   $phaseIcons=['all'=>'screenoptions','writing'=>'edit-page','adaptation'=>'book-alt','published'=>'yes-alt'];
   foreach($phaseLabels as $category=>$label){$args=array_filter($filters)+['phase'=>$category];if($status_filter!=='')$args['progress']=$status_filter;echo '<a class="'.($phase===$category?'is-active':'').'" href="'.esc_url(self::url($args)).'"'.($phase===$category?' aria-current="page"':'').'><span class="dashicons dashicons-'.esc_attr($phaseIcons[$category]).'" aria-hidden="true"></span>'.esc_html($label).' <small>'.(int)$phaseCounts[$category].'</small></a>';}
   echo '</nav>';
   echo '<style>.cel-drafts .draft-story-format-tabs{display:flex;flex-wrap:wrap;gap:4px;padding:4px;margin:0 0 12px;border-radius:8px;background:#eae1d5}.cel-drafts .draft-story-format-tabs a{display:inline-flex;align-items:center;gap:5px;padding:6px 10px;font-size:12px;line-height:1.4;border-radius:6px;text-decoration:none;color:#75421f}.cel-drafts .draft-story-format-tabs a.is-active{background:#fff;font-weight:600;box-shadow:0 1px 3px #50382012}.cel-drafts .draft-story-format-tabs a small{display:inline-flex;align-items:center;justify-content:center;min-width:19px;height:19px;padding:0 4px;box-sizing:border-box;border-radius:20px;background:#d9c9b5;color:#75421f;font-size:10px;font-weight:700;line-height:1;font-variant-numeric:tabular-nums}.cel-drafts .draft-story-format-tabs a.is-active small{background:#eadbc6;color:#75421f}.cel-drafts .draft-story-format-tabs .dashicons,.cel-drafts .draft-story-format-chip .dashicons{font-size:14px;width:14px;height:14px}.cel-drafts .draft-story-format-chip{display:inline-flex;align-items:center;gap:4px;padding:4px 7px;font-size:11px;font-weight:600;border-radius:5px}.cel-drafts .draft-story-format-chip[data-format=audio]{background:#e4edf5;color:#426b8d}.cel-drafts .draft-story-format-chip[data-format=book]{background:#f5e4d1;color:#a85722}.cel-drafts .draft-workspace-grid[data-workspace=stories] .draft-story-card[data-season]{border:1px solid var(--story-season-border,#e1d5c7);border-top:3px solid var(--story-season-border,#e1d5c7)}.cel-drafts .draft-story-card[data-season=printemps]{--story-season-border:#d994b0}.cel-drafts .draft-story-card[data-season=ete]{--story-season-border:#e3c36f}.cel-drafts .draft-story-card[data-season=automne]{--story-season-border:#d79b65}.cel-drafts .draft-story-card[data-season=hiver]{--story-season-border:#92bddb}.cel-drafts .draft-tax-chip[data-tone=spring]{background:#f9e5ee!important;color:#934d70!important}</style>';
   if(in_array($phase,['adaptation','published'],true)){
    $counts=['all'=>0,'audio'=>0,'book'=>0,'both'=>0];
    foreach($storyRows as $entry){if(!in_array($phase,$entry[3],true))continue;$f=$entry[4][$phase];$counts['all']++;if($f['audio'])$counts['audio']++;if($f['book'])$counts['book']++;if($f['audio']&&$f['book'])$counts['both']++;}
    echo '<nav class="draft-story-format-tabs" aria-label="Formats">';
    foreach(['all'=>['Toutes','screenoptions'],'audio'=>['Audio','headphones'],'book'=>['Livre','book-alt'],'both'=>['Audio + Livre','portfolio']] as $key=>[$label,$icon]){$args=array_filter($filters)+['phase'=>$phase,'format'=>$key];if($status_filter!=='')$args['progress']=$status_filter;echo '<a class="'.($format===$key?'is-active':'').'" href="'.esc_url(self::url($args)).'"'.($format===$key?' aria-current="page"':'').'><span class="dashicons dashicons-'.esc_attr($icon).'" aria-hidden="true"></span>'.esc_html($label).' <small>'.(int)$counts[$key].'</small></a>';}
    echo '</nav>';
   }
   if($phase==='all'){
    $rank=static fn($entry)=>in_array('published',$entry[3],true)?0:(in_array('adaptation',$entry[3],true)?1:2);
    usort($storyRows,static fn($a,$b)=>($rank($a)<=>$rank($b))?:strcmp($b[0]->post_modified,$a[0]->post_modified));
   }
   echo '<style>
   .cel-drafts .draft-workspace-grid.is-list[data-workspace=stories]{gap:6px!important}
   .cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card{padding:7px 10px!important;gap:10px!important;min-height:0!important;height:auto!important;border-top-width:1px!important;border-radius:9px}
   .cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card .draft-fold-main{grid-template-columns:minmax(180px,1.3fr) minmax(150px,1fr);gap:14px!important;min-height:0!important}
   .cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card-heading{position:relative;padding-left:52px;min-height:42px;justify-content:center;gap:3px!important}
   .cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card-thumb{position:absolute;left:0;top:50%;transform:translateY(-50%);width:42px;height:42px;border-radius:6px}
   .cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card-heading:not(:has(.draft-story-card-thumb)):before{content:"";position:absolute;left:0;top:50%;transform:translateY(-50%);width:42px;height:42px;background:#f3e8da;border:1px solid #e8d9c7;border-radius:6px;box-sizing:border-box}
   .cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card-title h2{font-size:14px;line-height:1.2}
   .cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card .draft-card-top-terms{gap:3px!important;min-height:0!important}
   .cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card .draft-tax-chip,.cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card-stages .draft-status,.cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-format-chip{font-size:10px!important;padding:2px 5px!important;line-height:1.2}
   .cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card-progress{border:0;padding:0;gap:3px}
   .cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card-progress{width:100%;max-width:285px;justify-self:end}
   .cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-progress-line{grid-template-columns:16px minmax(65px,90px) minmax(35px,120px) 35px}
   .cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card .draft-fold-main{grid-template-columns:minmax(0,1fr) minmax(150px,285px)}
   @media(max-width:600px){.cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card-progress{justify-self:start}}
   .cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-section-heading{margin:5px 0 0;padding:4px 0}
   @media(max-width:600px){.cel-drafts .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card .draft-fold-main{grid-template-columns:1fr}}
   .cel-drafts .draft-story-section-heading{grid-column:1/-1;display:flex;align-items:center;gap:7px;margin:9px 0 0;padding:7px 0;border-bottom:1px solid #dfd3c4;color:#75421f;font-size:14px;font-weight:600}.cel-drafts .draft-story-section-heading:first-child{margin-top:0}.cel-drafts .draft-story-section-heading .dashicons{font-size:16px;width:16px;height:16px}</style><div class="draft-grid draft-workspace-grid" data-workspace="stories">';$visible_count=0;$lastSection='';
   foreach($storyRows as [$row,$d,$storyStages,$phases,$formats]){
    if($phase!=='all'&&!in_array($phase,$phases,true))continue;
    $section=in_array('published',$phases,true)?'published':(in_array('adaptation',$phases,true)?'adaptation':'writing');
    $f=$phase==='all'?['audio'=>self::adaptation_enabled($d,'audio')||$formats['published']['audio'],'book'=>self::adaptation_enabled($d,'book')||$formats['published']['book']]:$formats[$phase];if(($format==='audio'&&!$f['audio'])||($format==='book'&&!$f['book'])||($format==='both'&&(!$f['audio']||!$f['book'])))continue;
    $seasonNames=array_intersect_key($terms_by_tax['cel_book_season']??[],array_flip(array_map('intval',(array)($d['terms']['cel_book_season']??[]))));$seasonKeys=[];foreach($seasonNames as $seasonName){$s=trim(remove_accents(mb_strtolower($seasonName)));if(in_array($s,['printemps','ete','automne','hiver'],true))$seasonKeys[]=$s;}$seasonKey=count(array_unique($seasonKeys))===1?$seasonKeys[0]:'neutral';
    foreach($filter_types as $param=>$config){$selected_ids=array_map('absint',(array)($d['terms'][$config[0]]??[]));if($filters[$param]&&!in_array($filters[$param],$selected_ids,true))continue 2;}
     
    if(isset(self::story_statuses()[$status_filter])&&!in_array($status_filter,$storyStages,true))continue;
    if($phase==='all'&&$section!==$lastSection){echo '<h3 class="draft-story-section-heading"><span class="dashicons dashicons-'.esc_attr($phaseIcons[$section]).'" aria-hidden="true"></span>'.esc_html($phaseLabels[$section]).'</h3>';$lastSection=$section;}
    $visible_count++;$stageHtml='<div class="draft-story-card-stages">';foreach($storyStages as $stage)$stageHtml.='<span class="draft-status" data-status="'.esc_attr($stage).'">'.esc_html(self::story_statuses()[$stage]).'</span>';foreach(['audio'=>['Audio','headphones'],'book'=>['Livre','book-alt']] as $key=>[$label,$icon])if($f[$key])$stageHtml.='<span class="draft-story-format-chip" data-format="'.esc_attr($key).'"><span class="dashicons dashicons-'.esc_attr($icon).'" aria-hidden="true"></span>'.esc_html($label).'</span>';$stageHtml.='</div>';
    echo '<article class="draft-panel draft-fold-card draft-story-card" data-season="'.esc_attr($seasonKey).'"><a class="draft-card-link draft-fold-main" href="'.esc_url(self::url(['id'=>$row->ID])).'"><div class="draft-story-card-heading">'.self::card_top_terms($d['terms']??[],$terms_by_tax).'<div class="draft-story-card-title"><h2>'.esc_html($row->post_title).'</h2>'.self::story_card_thumbnail($d).'</div>'.$stageHtml.'</div>'.self::story_card_progress($d).'</a><a class="draft-date draft-card-link" href="'.esc_url(self::url(['id'=>$row->ID])).'"> '.esc_html(get_the_modified_date('d/m/Y H:i',$row)).' </a>'.self::workshop_trash_button('story',$row->ID).'</article>';
   }if(!$visible_count)echo '<div class="draft-empty"><strong>Aucune histoire ici pour le moment.</strong><p>Crée une histoire ou modifie les filtres pour retrouver tes textes.</p></div>';echo '</div>';
   self::workshop_trash_panel('story');
   // Keep an explicit migration path for audio stories created before the creative workshop.
   $linked=[];foreach(get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>-1,'fields'=>'ids']) as $draftId){
    $data=(array)get_post_meta($draftId,self::META,true);$publicId=absint($data['source_story_id']??0);if($publicId)$linked[$publicId]=true;
    $previewId=absint($data['audio_preview_id']??0);if($previewId)$linked[$previewId]=true;
   }
   $legacy=[];foreach(get_posts(['post_type'=>'cel_histoire','post_status'=>['publish','draft','pending','private','future'],'numberposts'=>-1,'orderby'=>'title','order'=>'ASC']) as $oldStory){
    if(isset($linked[$oldStory->ID])||get_post_meta($oldStory->ID,'_cel_audio_preview_source',true)||!current_user_can('edit_post',$oldStory->ID))continue;
    $legacy[]=$oldStory;
   }
   // One-time cleanup of the two explicitly identified pre-workshop test stories.
   if(current_user_can('manage_options')&&!get_option('cel_legacy_test_cleanup_20261202')){
    $targets=['Quand la pluie change les plans','Une soirée pas comme les autres'];$remaining=[];$ok=true;
    foreach($legacy as $oldStory){
     if(!in_array($oldStory->post_title,$targets,true)){$remaining[]=$oldStory;continue;}
     if(!EMPTY_TRASH_DAYS||!current_user_can('delete_post',$oldStory->ID)||get_post_meta($oldStory->ID,'_cel_draft_source',true)||!wp_trash_post($oldStory->ID)){$remaining[]=$oldStory;$ok=false;}
    }
    $legacy=$remaining;if($ok)update_option('cel_legacy_test_cleanup_20261202',1,false);
   }
   if($legacy){
    echo '<details class="draft-pub-card" style="margin-top:16px"><summary><strong>Anciennes mini-histoires à reprendre dans l’atelier ('.count($legacy).')</strong></summary><p class="description">Rattache chaque ancienne fiche à l’atelier sans créer une nouvelle page publique.</p>';
    foreach($legacy as $oldStory){$import=wp_nonce_url(admin_url('admin-post.php?action=cel_draft_import_story&post='.$oldStory->ID),'cel_draft_import_story_'.$oldStory->ID);echo '<div class="draft-pub-line"><strong>'.esc_html($oldStory->post_title?:'Sans titre').'</strong><a class="button" href="'.esc_url($import).'">Reprendre dans l’atelier</a></div>';}
    echo '</details>';
   }
   echo '</div>';return;
  }
  $d=self::shared_illustrations($p?(array)get_post_meta($id,self::META,true):[]);if(!$p)$tab='original';
  echo '<p class="draft-story-back draft-story-back-button" hidden style="display:none!important;margin:0!important"><a class="draft-back button" href="'.esc_url(!empty($_GET['focus_activity'])?self::activities_url():self::url()).'">'.(!empty($_GET['focus_activity'])?'← Toutes mes activités':'← Toutes mes histoires').'</a></p>';
  echo '<div class="draft-story-topline draft-story-title-card"><div class="draft-title-with-play">';self::quick_audio($d);echo '<textarea id="cel-draft-title" form="cel-story-edit-form" name="title" rows="1" aria-label="Titre de l’histoire" placeholder="Donne un titre à ton histoire…">'.esc_textarea($p?$p->post_title:'').'</textarea></div><div class="draft-story-top-progress">'.self::format_icons($d).'</div></div>';

  $projectEntries=[];$projectGroups=self::workflow_groups($d);$projectCover=$d['covers']['audio_cover']??'';
  $bookEstimateWorkspace=(array)($d['book_workspace']??[]);$bookSceneIds=array_map(static fn($v)=>'s'.absint($v),(array)($bookEstimateWorkspace['scene_order']??[]));$bookItems=(array)($bookEstimateWorkspace['items']??[]);$bookEstimateReady=!empty($bookSceneIds)&&count(array_filter($bookSceneIds,static fn($k)=>in_array($bookItems[$k]['steps']['scene_validate']??'', ['review','validated'],true)))===count($bookSceneIds);$audioEstimateReady=in_array(self::workflow_state($d,'audio','adapt'),['review','validated'],true);
  foreach($projectGroups as $group=>$info){
   if(in_array($group,['book','book_finish'],true)||str_starts_with($group,'ill-book-'))continue;
   if($group==='ill-'.$projectCover&&!self::adaptation_enabled($d,'audio'))continue;
   if($group==='audio'&&!$audioEstimateReady)continue;
   if($group==='ill-'.$projectCover&&isset($projectGroups['audio'][1]['cover']))continue;
   $activity=str_starts_with($group,'act-')&&!isset($info[1]['line']);$activityType=mb_strtolower($info[0]);$activityKey=preg_match('/manuel|éducati|bricolage|cuisine/u',$activityType)?'activity_manual':(str_contains($activityType,'complexe')?'game_complex':'game_simple');
   foreach($info[1] as $step=>$label){
    if($group==='audio'&&$step==='cover'){foreach(self::cover_steps($d) as $sub=>$name)$projectEntries[]=['id'=>'audio/cover/'.$sub,'key'=>$sub,'label'=>$name,'state'=>self::cover_step_state($d,$sub)];continue;}
    $aliases=$group==='writing'?['summary'=>'story_summary','reader'=>'story_reader']:($group==='audio'?['record'=>'audio_record','listen'=>'audio','listener'=>'audio','edit'=>'audio_record','summary_record'=>'summary_record','summary_listen'=>'summary_audio','summary_listener'=>'summary_audio','summary'=>'summary_audio']:($group==='book'?['layout'=>'rail','references'=>'ai','inventory'=>'parameters']:($group==='artwork'?['plan'=>'parameters']:($group==='book_finish'?['back_summary'=>'story_summary','audio_summary'=>'summary_record','print_test'=>'review','corrections'=>'bat','print_final'=>'pdf','website'=>'publish']:[]))));
    $projectEntries[]=['id'=>$group.'/'.$step,'key'=>$activity?$activityKey:($aliases[$step]??$step),'label'=>$label,'state'=>self::workflow_state($d,$group,$step),'weight'=>$activity?1/max(1,count($info[1])):1];
   }
  }
  if(self::adaptation_enabled($d,'audio')&&!$audioEstimateReady)$projectEntries[]=['id'=>'audio/provisional','key'=>'provisional_audio','state'=>'todo'];
  if(self::adaptation_enabled($d,'book')){
   if(!$bookEstimateReady)$projectEntries[]=['id'=>'book/provisional','key'=>'provisional_book','state'=>'todo'];
   else{
    $bookAdd=static function($id,$states,$keys)use(&$projectEntries){foreach($keys as $step=>$key)$projectEntries[]=['id'=>$id.'/'.$step,'key'=>$key,'state'=>$states[$step]??'todo'];};
    $bookAdd('book/global',$bookEstimateWorkspace['steps']??[],['adapt'=>'adapt','scenes'=>'scenes','proof'=>'proof','approve'=>'approve','page_check'=>'page_check','design'=>'design','review'=>'review','pdf'=>'pdf','points'=>'points','audio_text'=>'audio_text','audio_record'=>'summary_record','audio'=>'summary_audio','information'=>'information','viewer'=>'viewer','publish'=>'publish']);
    foreach($bookItems as $k=>$item){$parent=explode('-a',$k)[0];if(!in_array($parent,array_merge(['front','back'],$bookSceneIds,(array)($bookEstimateWorkspace['page_order']??[])),true)||!empty($item['outside']))continue;$kind=$item['kind']??'drawing';$steps=$item['steps']??[];$keys=match($kind){'blank'=>[],'text'=>['write'=>'write','proof'=>'proof','corrections'=>'proof','approve'=>'approve'],'motif'=>['motif'=>'ai','raccord'=>'review','approve'=>'approve'],default=>['ai'=>'ai','line'=>'line','flat'=>'flat','shade'=>'shade','final'=>'final']};if($keys)$bookAdd('book/'.$k,$steps,['parameters'=>'parameters']+$keys);if(in_array($k,$bookSceneIds,true))$bookAdd('book/'.$k,$steps,['scene_read'=>'proof','scene_validate'=>'approve']);}
   }
  }
  $estimateScope=match($tab){'original'=>'writing','audio'=>'audio','book'=>'book','illustrations'=>'illustrations','activities'=>'activities',default=>'all'};
  if($estimateScope==='activities'){
   foreach(self::shared_activity_chains($d) as $i=>$chain){foreach($chain as $step=>$state)$projectEntries[]=['id'=>'act-shared-'.$i.'/'.$step,'key'=>$step,'state'=>$state,'shared'=>$step!=='coloring','linked'=>true];}
  }
  if(in_array($estimateScope,['activities','all'],true)){
   foreach(self::associated_activity_ids($d) as $pid){$snapshot=self::associated_activity_snapshot($pid);if(!$snapshot)continue;$type=mb_strtolower($snapshot['activity']['type']??'');$drawing=in_array($type,['coloriage','illustration'],true);$key=preg_match('/manuel|éducati|bricolage|cuisine/u',$type)?'activity_manual':(str_contains($type,'complexe')?'game_complex':'game_simple');foreach($snapshot['steps'] as $step)$projectEntries[]=['id'=>'act-associated-'.$pid.'/'.$step['key'],'key'=>$drawing?$step['key']:$key,'state'=>$step['state'],'weight'=>$drawing?1:1/max(1,count($snapshot['steps']))];}
  }
  $projectEntries=array_values(array_filter($projectEntries,static function($e)use($estimateScope){$group=explode('/',$e['id']??'')[0];return match($estimateScope){'writing','audio','book'=>$group===$estimateScope,'illustrations'=>$group==='artwork'||str_starts_with($group,'ill-'),'activities'=>str_starts_with($group,'act-'),default=>true};}));
  echo '<div class="cel-estimate" data-project-estimate data-estimate-scope="'.esc_attr($estimateScope).'" data-entries="'.esc_attr(wp_json_encode($projectEntries)).'"></div>';
  {
   $tabIcons=['original'=>'edit-page','audio'=>'headphones','book'=>'book-alt','illustrations'=>'format-image','activities'=>'art','info'=>'info-outline','history'=>'backup','progress'=>'groups'];
   echo '<nav class="nav-tab-wrapper draft-main-nav" aria-label="Sections de l’histoire">';
   foreach($tabs as $k=>$label)echo '<a class="nav-tab '.($tab===$k?'nav-tab-active':'').'" href="'.esc_url(self::url(['id'=>$id,'tab'=>$k])).'" data-story-tab="'.esc_attr($k).'"'.($tab===$k?' aria-current="page"':'').'><span class="dashicons dashicons-'.esc_attr($tabIcons[$k]??'admin-page').'" aria-hidden="true"></span><span>'.esc_html($label).'</span></a>';
   echo '</nav>';
  }
  if($tab==='progress'){Celestin_Review_Center::render($p,$d);echo '</div>';return;}
  echo '<div class="draft-panel'.($tab==='audio'?' draft-audio-panel':($tab==='book'?' draft-audio-panel draft-book-panel':'')).'"><form id="cel-story-edit-form" method="post" data-autosave-url="'.esc_url(admin_url('admin-ajax.php','relative')).'" action="'.esc_url(admin_url('admin-post.php')).'">';
  wp_nonce_field('cel_draft_save');echo '<input type="hidden" name="draft_creation_token" value="'.esc_attr(wp_generate_uuid4()).'"><input type="hidden" name="audio_cover_creation_token" value="'.esc_attr(wp_generate_uuid4()).'"><input type="hidden" name="action" value="cel_draft_save"><input type="hidden" name="id" value="'.esc_attr($id).'"><input type="hidden" name="tab" value="'.esc_attr($tab).'"><input type="hidden" name="draft_subsection" value="'.esc_attr(sanitize_key($_GET['section']??'')).'">';
  if($tab==='original')echo '<div class="draft-stable-header is-writing">';
  if($tab==='audio'){
   $enabled=self::adaptation_enabled($d,'audio');
   echo '<div class="draft-adaptation-toggle draft-audio-activation"><input type="hidden" name="adaptation_toggle_present" value="1"><label><input type="checkbox" id="cel-adaptation-enabled" name="adaptation_enabled" value="1" '.checked($enabled,true,false).'> <strong>Créer une adaptation audio</strong></label><span class="draft-adaptation-hint" aria-live="polite">'.($enabled?'Adaptation activée':'Non prévue · les données existantes sont conservées').'</span></div><div class="draft-stable-header is-writing draft-audio-header"><div class="draft-adaptation-nav" role="tablist" aria-label="Sections audio">';
   foreach(['text'=>'1- Adaptation du texte','montage'=>'2- Montage audio','files'=>'3- Fichiers audio','artwork'=>'4- Pochette audio','publish'=>'5- Vérification et mise en ligne'] as $section=>$label)echo '<button type="button" role="tab" class="draft-subtab" data-section="'.esc_attr($section).'" aria-controls="draft-section-'.esc_attr($section).'" aria-selected="'.($section==='text'?'true':'false').'">'.esc_html($label).'</button>';
   echo '</div>';
  }
  echo '<div class="draft-heading'.($tab==='activities'?' draft-activities-icons-only':'').'"><div class="draft-title-field">';
  if(in_array($tab,['original','audio'],true)){
   echo '<div class="draft-writing-identity"><div class="draft-summary-head"><label for="draft-common-summary">Résumé de l’histoire</label><button type="button" class="button draft-summary-ai" data-nonce="'.esc_attr(wp_create_nonce('cel_draft_summarize')).'" title="Générer le résumé à partir du texte original">✨ Générer le résumé</button></div><textarea id="draft-common-summary" name="summary" rows="3" placeholder="Résumé de l’histoire…">'.esc_textarea($d['summary']??'').'</textarea><div class="draft-summary-status" role="status" hidden></div><div class="draft-identity-classification-box"><div class="draft-identity-summary-head"><strong>Classement de l’histoire</strong><span class="draft-identity-actions"><button type="button" class="button draft-classify-ai" data-nonce="'.esc_attr(wp_create_nonce('cel_draft_classify')).'">✨ Préremplir</button><button type="button" class="button draft-identity-open" aria-haspopup="dialog"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span> Modifier</button></span></div><p class="draft-classify-status" role="status" hidden></p><div class="draft-writing-tags" aria-label="Classement de l’histoire"></div></div></div>';
  }
  if($tab==='audio'){
   echo '<fieldset id="draft-section-files" class="draft-audio-library-fields" role="tabpanel" aria-label="Fichiers audio et notes" hidden '.disabled(!$enabled,true,false).'>';
   self::audio_panel($d);echo '</fieldset>';
   echo '<fieldset id="draft-section-artwork" class="draft-audio-artwork-fields" role="tabpanel" aria-label="Pochette audio" hidden '.disabled(!$enabled,true,false).'>';
   self::illustration_library($d,'audio');echo '</fieldset>';
   echo '<fieldset id="draft-section-publish" class="draft-audio-extra-fields draft-subpanel" role="tabpanel" hidden '.disabled(!$enabled,true,false).'>';
   self::audio_publication_panel($d,$p);echo '</fieldset>';
  }
  echo '</div>';
  $nextStats=self::workflow_stats($d,(self::adaptation_enabled($d,'audio')||self::adaptation_enabled($d,'book')||!empty($d['illustrations']))?self::workflow_scope($d,'all'):self::workflow_scope($d,'original'));
  $nextLabel=$nextStats['next']?:((self::adaptation_enabled($d,'audio')||self::adaptation_enabled($d,'book'))?'Toutes les étapes sont validées':'Choisir une adaptation, si souhaité');
  $nextGroup=$nextStats['phase']??'';
  if($tab==='original'){
   $writingStats=self::workflow_stats($d,self::workflow_scope($d,'original'));
   $formats=$writingStats['pct']<100?['original'=>'Texte original']:['audio'=>'Adaptation audio','book'=>'Adaptation livre'];
   if($writingStats['pct']===100&&!self::adaptation_enabled($d,'audio')&&!self::adaptation_enabled($d,'book'))$formats=['original'=>'Texte original'];
   echo '<div class="draft-title-tracking" hidden>';
   foreach($formats as $kind=>$label){
    $enabled=$kind==='original'||self::adaptation_enabled($d,$kind);
    $stats=self::workflow_stats($d,self::workflow_scope($d,$kind));
    $icon=['original'=>'edit-page','audio'=>'headphones','book'=>'book-alt'][$kind];
    $tone=!$enabled?'gray':($stats['pct']===100?'green':'orange');
    echo '<div class="draft-title-track" data-tone="'.esc_attr($tone).'"><small><span class="dashicons dashicons-'.esc_attr($icon).'" aria-hidden="true"></span> '.esc_html($label).($enabled?' · '.esc_html($stats['done'].'/'.$stats['total']):'').'</small><strong>'.esc_html(!$enabled?'Non prévue':($stats['next']?:'Validé')).'</strong></div>';
   }
   echo '</div><div class="draft-local-workflow draft-writing-inline" id="draft-writing-inline">';
   self::workflow_panel($d,'original');
   echo '<div class="draft-writing-next-actions" '.($writingStats['pct']===100?'':'hidden').'><span><span class="dashicons dashicons-star-filled" aria-hidden="true"></span> Prêt pour adaptation</span></div></div></div></div>';
  }elseif($tab==='audio'){
   $audioDraft=$d;$audioDraft['adaptation_enabled']['audio']=true;
   echo '<fieldset id="cel-audio-progress-fields" class="draft-audio-progress draft-local-workflow" '.disabled(!$enabled,true,false).'><div hidden><select id="cel-adaptation-status" data-status="'.esc_attr(self::status($d,'audio')).'"><option value="'.esc_attr(self::status($d,'audio')).'"></option></select></div>';
   self::workflow_panel($audioDraft,'audio',true);
   $stepsConfig=[];foreach(self::audio_steps($audioDraft) as $key=>$title)$stepsConfig[]=['id'=>$key,'title'=>$title];
   $coverConfig=[];foreach(self::cover_steps($audioDraft) as $key=>$title)$coverConfig[]=['id'=>$key,'title'=>$title];
   echo '<input type="hidden" name="audio_cover_steps_config" value="'.esc_attr(wp_json_encode($coverConfig)).'">';
   echo '<input type="hidden" name="audio_steps_config" value="'.esc_attr(wp_json_encode($stepsConfig)).'"><dialog class="draft-audio-steps-dialog" aria-labelledby="draft-audio-steps-title"><div class="draft-identity-dialog-head"><h2 id="draft-audio-steps-title">Modifier les étapes</h2><button type="button" class="button draft-audio-steps-cancel" aria-label="Fermer">×</button></div><p>Glisse les étapes pour changer leur ordre ou utilise la corbeille pour en retirer. Les statuts des étapes conservées restent inchangés. Les suppressions prennent effet après Appliquer.</p><section class="draft-workflow-edit-section"><h3>Production audio</h3><div class="draft-audio-steps-list"></div><button type="button" class="button draft-audio-steps-add">+ Ajouter une étape</button></section><section class="draft-workflow-edit-section"><h3>Atelier dessin</h3><small>Créer la pochette audio</small><div class="draft-cover-steps-list draft-audio-steps-list"></div><button type="button" class="button draft-cover-steps-add">+ Ajouter une étape</button></section><div class="draft-dialog-actions"><button type="button" class="button draft-audio-steps-cancel">Annuler</button><button type="button" class="button button-primary draft-audio-steps-apply">Appliquer</button></div></dialog>';
   echo '</fieldset></div>';
   echo '<fieldset id="draft-section-montage" class="draft-audio-extra-fields draft-subpanel" role="tabpanel" aria-label="Montage audio" hidden '.disabled(!$enabled,true,false).'>';
   Celestin_Audio_Studio::render($d);echo '</fieldset>';
   echo '</div>';
  }else{echo '</div>';}
  if($tab==='info')self::classification_panel($d);
  if(in_array($tab,['original','audio','book'],true)){
   echo '<dialog class="draft-identity-dialog draft-identity-panel" aria-labelledby="draft-identity-title"><div class="draft-identity-dialog-head"><h2 id="draft-identity-title">Identité et classement</h2><button type="button" class="button draft-identity-close" aria-label="Fermer">×</button></div>';
   self::classification_panel($d,true);
   self::story_character_picker($d);
   echo '<div class="draft-format-choice"><h3>Formats envisagés</h3>'.($tab==='original'?'<input type="hidden" name="draft_destinations_present" value="1">':'').'';
   foreach(['audio'=>'Adaptation audio','book'=>'Adaptation livre'] as $kind=>$label)echo '<label><input type="checkbox" name="draft_destinations['.esc_attr($kind).']" value="1" '.checked(self::adaptation_enabled($d,$kind),true,false).($tab!=='original'?' disabled':'').'> '.esc_html($label).'</label>';
   echo '</div><div class="draft-dialog-actions"><small>Les modifications seront conservées lors de l’enregistrement de la fiche.</small><button type="button" class="button button-primary draft-identity-close">Appliquer</button></div></dialog>';
  }
  if($tab==='audio'){
   echo '<fieldset id="cel-adaptation-fields" '.disabled(!$enabled,true,false).'>';
  }
  if($tab==='book'){
   $enabled=self::adaptation_enabled($d,'book');
   echo '<div class="draft-adaptation-toggle draft-audio-activation"><input type="hidden" name="adaptation_toggle_present" value="1"><label><input type="checkbox" id="cel-adaptation-enabled" name="adaptation_enabled" value="1" '.checked($enabled,true,false).'> <strong>Créer une adaptation livre</strong></label><span class="draft-adaptation-hint">'.($enabled?'Adaptation activée':'Non prévue · les données existantes sont conservées').'</span></div><fieldset id="cel-adaptation-fields" '.disabled(!$enabled,true,false).'><select id="cel-adaptation-status" hidden><option value="production">En production</option></select><div class="draft-adaptation-nav" role="tablist">';
   foreach(['text'=>'1- Adaptation du texte','files'=>'2- Fabrication du livre','recap'=>'3- Récapitulatif','final'=>'4- Rendu final','publish'=>'5- Vérification et mise en ligne'] as $section=>$label)echo '<button type="button" class="draft-subtab" data-section="'.esc_attr($section).'" aria-selected="'.($section==='text'?'true':'false').'">'.esc_html($label).'</button>';
   echo '</div><div class="cel-estimate bk-estimate-top" data-book-estimate hidden></div>';self::book_workspace($d);
  }
  if($tab==='illustrations'){
   self::illustration_library($d);
  }
  if($tab==='activities'){
   $errors=get_transient('cel_draft_activity_errors_'.get_current_user_id());if($errors){delete_transient('cel_draft_activity_errors_'.get_current_user_id());echo '<div class="notice notice-warning"><p>'.esc_html(implode(' ',$errors)).'</p></div>';}
   $notice=get_transient('cel_draft_publish_notice_'.get_current_user_id());if($notice){delete_transient('cel_draft_publish_notice_'.get_current_user_id());echo '<div class="notice notice-'.($notice[0]==='error'?'error':'success').' inline"><p>'.esc_html($notice[1]).'</p></div>';}
   echo '<div class="draft-pub-card draft-linked-top-actions"><div class="draft-activity-action-bar"><a class="button button-primary draft-activity-editor-open" href="'.esc_url(self::activities_url(['new'=>1,'from_story'=>$id])).'" data-create="true">+ Créer une activité</a><button type="button" class="button draft-existing-open"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span> Associer une activité</button></div></div><div class="draft-shared-activities-layout draft-linked-book-layout"><div class="draft-audio-extra-fields draft-shared-activities-main">';
   self::audio_activities_panel($d,$id);
   echo '</div><div class="draft-shared-activities-workflow draft-audio-progress" id="cel-activity-progress-fields" data-cover-planned="0" data-cover-ready="0" data-shared-chains="'.esc_attr(wp_json_encode(self::shared_activity_chains($d))).'" data-optional-chains="'.esc_attr(wp_json_encode(self::shared_activity_chains($d,true))).'"><section class="draft-pub-card"><h3>Atelier dessin · Activités</h3><div class="draft-workflow"><input type="hidden" name="workflow_present" value="1"><div class="draft-activity-drawing-list">';
   self::book_activity_recap_steps($d,$id);
    foreach(self::activity_drawing_groups($d) as $group=>$info)self::activity_drawing_block($d,$group,$info);
   echo '</div><template class="draft-activity-drawing-template">';self::activity_drawing_block([],'act-activity-placeholder',['Création de l’activité',self::activity_drawing_steps('Coloriage')]);echo '</template></div></section></div></div>';
  }
  if($tab==='original'){
   echo '<section id="draft-section-text" class="draft-subpanel draft-proofread" data-nonce="'.esc_attr(wp_create_nonce('cel_draft_proofread')).'">';
   self::proofreading_control();
   echo '<div class="draft-proofread-layout">';
   self::proofreading_sidebar();
   echo '<div class="draft-proofread-editor">';
   self::editor($p?$p->post_content:'','original');
   echo '</div></div></section>';
  }
  if($tab==='audio'||$tab==='book'){
   echo '<section id="draft-section-text" class="draft-subpanel" role="tabpanel"><div class="draft-editorial-toolbar">';
   if($tab==='book')echo '<div class="bk-grid" id="cel-book-writing"><div class="bk-card"><div class="draft-summary-head"><label for="draft-common-summary">Résumé de l’histoire</label><button type="button" class="button draft-summary-ai" data-nonce="'.esc_attr(wp_create_nonce('cel_draft_summarize')).'" title="Générer le résumé à partir du texte original">✨ Générer le résumé</button></div><textarea id="draft-common-summary" name="summary">'.esc_textarea($d['summary']??'').'</textarea><div class="draft-summary-status" role="status" hidden></div><div class="draft-identity-classification-box"><div class="draft-identity-summary-head"><strong>Classement de l’histoire</strong><span class="draft-identity-actions"><button type="button" class="button draft-classify-ai" data-nonce="'.esc_attr(wp_create_nonce('cel_draft_classify')).'">✨ Préremplir</button><button type="button" class="button draft-identity-open">Modifier</button></span></div><p class="draft-classify-status" role="status" hidden></p><div class="draft-writing-tags"></div></div></div><div id="cel-book-writing-steps"></div></div><div class="bk-scene-toolbar" id="cel-book-scene-toolbar"><button type="button" class="button" data-bk-mark="start">Début de scène</button></div>';echo '</div><div class="draft-text-next" aria-live="polite"'.($tab==='audio'?' hidden':'').'></div>';
   if(empty($d[$tab]))echo '<button name="operation" value="copy" class="button">Dupliquer le texte original</button>';
   self::editor($d[$tab]??'',$tab);
   echo '<label>Annotations et commentaires<textarea name="notes">'.esc_textarea($d[$tab.'_notes']??'').'</textarea></label>';
   if($tab==='audio'){
    echo '<p>Balises de narration : [pause], [whispers], [laughs] – à adapter au modèle ElevenLabs utilisé.</p><button type="button" class="button" id="cel-copy-script">Copier le texte audio</button></section>';
   }else{
    echo '</section>';
   }
  }
  if(in_array($tab,['audio','book'],true))echo '</fieldset>';
  if($tab==='info'){
   echo '<section class="draft-info-fields"><h2>À propos de l’histoire</h2>';
   foreach(['summary'=>'Résumé','idea'=>'Idée / scénario','characters'=>'Personnages','setting'=>'Lieux','audience'=>'Public / âge'] as $k=>$label)echo '<label class="info-field">'.esc_html($label).'<textarea rows="'.(in_array($k,['summary','idea'],true)?4:2).'" name="'.esc_attr($k).'">'.esc_textarea($d[$k]??'').'</textarea></label>';
   echo '</section>';
  }
  if($tab==='progress')self::workflow_panel($d);
  if($tab==='history'){
   $previous=[];$history=[];foreach((array)($d['history']??[]) as $h){$h['previous']=$previous[$h['tab']]??null;$previous[$h['tab']]=$h['content'];$history[]=$h;}
   echo '<h2>Versions datées</h2><p><ins style="background:#dcefdc;color:#245a31;text-decoration:none">Ajout</ins> · <del style="color:#a1262d;text-decoration:line-through">Suppression</del> · Comparaison avec la version précédente</p>';foreach(array_reverse($history) as $h)echo '<details><summary>'.esc_html($h['date'].' · '.($tabs[$h['tab']]??$h['tab']).(!empty($h['manual'])?' · Enregistrement manuel':'')).'</summary><div style="white-space:pre-wrap;overflow-wrap:anywhere">'.($h['previous']!==null&&class_exists('Celestin_Review_Tasks')?Celestin_Review_Tasks::version_diff_html($h['previous'],$h['content']):wp_kses_post($h['content'])).'</div><button type="submit" class="button" name="version" value="'.esc_attr($h['id']).'" onclick="this.form.operation.value=\'restore\'">Restaurer cette version</button></details>';
   echo '<input type="hidden" name="operation" value="restore">';
  }else echo '<div class="draft-savebar"><div class="draft-save-actions">'.'<span class="draft-autosave-indicator" role="status" aria-live="polite">Enregistrement automatique</span>'.'<button class="button button-primary" name="operation" value="save">Enregistrer les modifications</button></div></div>';
  echo '</form></div></div>';
  if(in_array($tab,['audio','book','illustrations','activities'],true))wp_enqueue_media();
  if(true){?>
<?php self::estimate_assets(); ?>
<?php }
  self::script();
  if($tab==='book'){?>
 <script>
 document.addEventListener('DOMContentLoaded',()=>{
 const field=document.getElementById('cel-book-data'),root=document.getElementById('cel-book-interface');if(!field||!root)return;
 const form=field.closest('form');let b={};try{b=JSON.parse(field.value)||{}}catch(e){}
 for(const k of ['items','steps','plans'])if(!b[k]||Array.isArray(b[k]))b[k]={};
 for(const k of ['pdfs','audios','points'])if(!Array.isArray(b[k]))b[k]=[];
 const drawing={ai:'Création du croquis / Trouver la référence',line:'Tracé noir',flat:'Couleurs en aplat',shade:'Ombres et lumières',final:'Finalisation',coloring:'Export coloriage'};
 const sceneWriting={scene_read:'Relire',scene_validate:'Valider le texte de la scène'};
 const writing={adapt:'Adapter le texte',scenes:'Délimiter les scènes',proof:'Vérifier et corriger le texte',approve:'Valider le texte adapté'};
 const finishing={page_check:'Vérifier le nombre de pages pour l’impression',design:'Réaliser la mise en page InDesign',review:'Vérifier la mise en page',pdf:'Valider le PDF final',points:'Rédiger et vérifier Dans ce livre…',audio_text:'Préparer le résumé audio',audio_record:'Enregistrer le résumé audio',audio:'Écouter et valider le résumé audio'};
 const publication={information:'Vérifier les informations du livre',viewer:'Vérifier la visionneuse',publish:'Valider la mise en ligne'};
 const options={todo:'À faire',working:'En cours',review:'À vérifier',correction:'À corriger',validated:'✓ Validé',paused:'En pause'};
 const esc=x=>String(x??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 const ed=()=>window.tinymce?.get('cel_draft_book'),area=()=>document.getElementById('cel_draft_book');
 function content(){let e=ed();return e&&e.initialized&&!e.isHidden()?e.getContent():area()?.value||'';}
 function setContent(html){let e=ed();if(e&&e.initialized&&!e.isHidden()){e.setContent(html);e.save();}else if(area())area().value=html;}
 function bookPublicationChecks(rows=parse()){const t=totals(orderedPages(rows),false,true),front=item('front'),title=document.getElementById('cel-draft-title')?.value?.trim(),summary=document.getElementById('draft-common-summary')?.value?.trim(),groups=bookSpreads(rows),placed=new Set(groups.flatMap(g=>spreadScenes(g,rows).map(x=>x.k))),missingText=rows.filter(x=>!groups.flatMap(g=>g.flatMap(p=>freeBlocks(p,rows))).some(z=>z.id===x.k&&z.slot==='text'));return [[t.done===t.count&&t.count>0,'Fabrication : '+t.done+' / '+t.count+' étapes validées'],[rows.length>0&&rows.every(x=>placed.has(x.k))&&!missingText.length,'Toutes les scènes et tous les textes sont placés'],[Object.keys(writing).every(k=>b.steps[k]==='validated'),'Adaptation du texte validée'],[Object.keys(finishing).every(k=>b.steps[k]==='validated'),'Toutes les étapes de finalisation validées'],[!!title,'Titre public renseigné'],[!!summary,'Résumé renseigné'],[!!front.image,'Illustration finale de couverture'],[!!front.line,'Coloriage obligatoire de couverture'],[!!b.pdf&&b.steps.pdf==='validated','PDF de la visionneuse validé'],[printPageValid(),'Nombre de pages du PDF conforme (multiple de 4)'],[!!b.audio&&b.steps.audio==='validated','Résumé audio validé'],[b.points.some(p=>String(p).trim()),'« Dans ce livre… » renseigné'],[b.steps.information==='validated','Informations vérifiées'],[b.steps.viewer==='validated','Visionneuse vérifiée']];}
 function bookTestMode(){return /\btraditions?\s+(?:de|du)\s+mai\b/i.test(document.getElementById('cel-draft-title')?.value||form.elements.namedItem('title')?.value||'');}
 function bookPublicationReady(){return bookTestMode()||bookPublicationChecks().every(x=>x[0]);}
 function bookPublicationChecklist(rows){const checks=bookPublicationChecks(rows),missing=checks.filter(x=>!x[0]);return '<div class="bk-publish-checks"><strong>'+(checks.length-missing.length)+' / '+checks.length+' contrôles validés</strong>'+checks.map(([ok,label],i)=>'<div class="bk-print-multiple '+(ok?'is-ok':'is-warn')+'">'+(i+1)+'. '+(ok?'✓ ':'✕ ')+esc(label)+'</div>').join('')+(missing.length?'<p class="bk-print-multiple is-warn"><strong>'+missing.length+' point'+(missing.length>1?'s':'')+(bookTestMode()?' restant(s) · exception livre test':' à traiter avant la publication')+'</strong></p>':'<p class="bk-print-multiple is-ok">✓ Tous les contrôles sont validés</p>')+'</div>';}
 function printPageValid(){const n=Number(b.pages||b.detected||0),physical=b.physical_pages?.length||0;return !!b.pdf&&Number.isInteger(Number(b.detected))&&Number(b.detected)>0&&Number(b.detected)%4===0;}
 function printPageCheck(){b.steps.page_check=printPageValid()?'validated':'todo';if(!printPageValid())b.steps.publish='todo';}
 function printPageNotice(){return '<p class="bk-print-multiple '+(printPageValid()?'is-ok':'is-warn')+'">'+(printPageValid()?'✓ PDF : '+b.detected+' pages, multiple de 4':!b.pdf?'✕ PDF final non validé':!b.detected?'✕ Nombre de pages du PDF non détecté':'✕ PDF : '+b.detected+' pages, non conforme (multiple de 4 requis)')+'</p>';}
 function sync(){printPageCheck();const all=markers(content()).filter(m=>m.type==='DÉBUT');b.scene_order=all.map(m=>m.id);b.scene_serial=Math.max(Number(b.scene_serial)||0,...all.map(m=>Number(m.id)),...Object.keys(b.items).filter(k=>/^s\d+$/.test(k)).map(k=>Number(k.slice(1))),0);field.value=JSON.stringify(b);field.dispatchEvent(new Event('input',{bubbles:true}));}
 const make=title=>({title,notes:'',text:'',steps:{},reference:0,line:0,image:0,format:1,kind:'drawing',position:'before'});
 function item(k,title=''){let o=b.items[k]||(b.items[k]=make(title));if(o.activity===undefined)o.activity=k==='front';return o;}
 item('front','Première de couverture');item('back','Quatrième de couverture');
 if(!Array.isArray(b.page_order))b.page_order=[];
 if(!b.structure_initialized){b.structure_initialized=true;}
 Object.keys(b.items).filter(k=>/^e\d+$/.test(k)).forEach(k=>{if(!b.page_order.includes(k))b.page_order.push(k);});

 let opened=new Set(),assets={};let section='text';
 function markers(html){const re=/<span\b[^>]*class=["'][^"']*\bcel-book-scene-marker\b[^"']*["'][^>]*>\s*\[(DÉBUT|FIN) SCÈNE (\d+)(?:\|(\d+))?\]\s*<\/span>|\[(DÉBUT|FIN) SCÈNE (\d+)(?:\|(\d+))?\]/gi;return Array.from(html.matchAll(re),m=>{const type=(m[1]||m[4]).toUpperCase(),num=m[2]||m[5],id=m[3]||m[6]||m[0].match(/\bdata-scene-id=["'](\d+)["']/i)?.[1]||m[0].match(/\bid=["']cel-scene-(\d+)["']/i)?.[1]||num;return {type,num,id,index:m.index,end:m.index+m[0].length,raw:m[0]};});}
 function parse(){const html=content(),starts=markers(html).filter(m=>m.type==='DÉBUT'),seen=new Set(),out=[];starts.forEach((m,i)=>{const k='s'+m.id;if(seen.has(k))return;seen.add(k);item(k);out.push({k,html:html.slice(m.end,starts[i+1]?.index??html.length),number:out.length+1,start:m.end,end:starts[i+1]?.index??html.length});});return out;}
 function styledMarker(num,id){return '<span class="cel-book-scene-marker" data-scene-id="'+id+'" id="cel-scene-'+id+'" style="color:#2563b8;font-weight:700;display:block;text-align:center">[DÉBUT SCÈNE '+num+']</span>';}
 function renumberScenes(){let html=content(),all=markers(html),n=0,cursor=0,changed='',dirty=false;const used=new Set();let serial=Math.max(Number(b.scene_serial)||0,...all.map(m=>Number(m.id)),...Object.keys(b.items).filter(k=>k.startsWith('s')).map(k=>Number(k.slice(1))));for(const m of all){changed+=html.slice(cursor,m.index);if(m.type==='DÉBUT'){let id=m.id;if(used.has(id))id=String(++serial);used.add(id);const ordinal=++n;const canonical=m.num===String(ordinal)&&m.raw.includes('cel-book-scene-marker')&&m.raw.match(/\bdata-scene-id=["'](\d+)["']/i)?.[1]===id&&!/\|\d+\]/.test(m.raw);changed+=canonical?m.raw:styledMarker(ordinal,id);if(!canonical)dirty=true;}else dirty=true;cursor=m.end;}changed+=html.slice(cursor);if(dirty&&changed!==html){setContent(changed);return true;}return false;}
 function styleSceneMarkers(){renumberScenes();}
 function plain(html){const d=document.createElement('div');d.innerHTML=html;return d.textContent||'';}
 function percent(states,labels){return Math.round(100*Object.keys(labels).filter(k=>['review','validated'].includes(states[k])).length/Math.max(1,Object.keys(labels).length));}
 function stepList(states,labels,key){let first=Object.keys(labels).find(k=>states[k]!=='validated');return Object.entries(labels).map(([k,l])=>'<div class="bk-step '+(states[k]==='validated'?'bk-done':k===first?'bk-next':'bk-future')+'"><span><span class="bk-step-arrow">'+(states[k]==='validated'?'✓':'➜')+'</span>'+esc(l)+'</span><select class="draft-editorial-status" data-status="'+(states[k]||'todo')+'" data-bk-step="'+key+':'+k+'" '+(key==='global'&&(k==='page_check'||(k==='publish'&&!bookPublicationReady()))?'disabled':'')+'> '+Object.entries(options).map(([v,t])=>'<option value="'+v+'" '+((states[k]||'todo')===v?'selected':'')+'>'+(v==='todo'?'○ ': '')+t+'</option>').join('')+'</select></div>').join('');}
 function progress(states,labels){let p=percent(states,labels),keys=Object.keys(labels),done=keys.filter(k=>states[k]==='validated').length,review=keys.filter(k=>states[k]==='review').length,v=100*done/Math.max(1,keys.length);return '<div class="bk-count">'+(done+review)+' / '+keys.length+' étapes réalisées · '+done+' validées'+(review?' · '+review+' à vérifier':'')+'</div><div class="bk-track" style="position:relative"><i style="width:'+p+'%;background:#c9ae80"></i><i style="position:absolute;inset:0 auto 0 0;width:'+v+'%;background:#91a584"></i></div>';}
 function downloadIllustration(a,iconOnly=false){const url=a?.originalImageURL||a?.url;if(!url)return '';return '<a class="button bk-download" href="'+esc(url)+'" download aria-label="Télécharger l’illustration" title="Télécharger l’illustration originale"><span class="dashicons dashicons-download" aria-hidden="true"></span>'+(iconOnly?'':' Télécharger')+'</a>';}
 function asset(k,f,label){let id=item(k)[f]||0,a=assets[id],thumb=a?.sizes?.thumbnail?.url||a?.sizes?.medium?.url||a?.url;return '<div class="bk-file"><strong>'+esc(label)+'</strong><div class="bk-thumb">'+(thumb?'<img src="'+esc(thumb)+'" alt="'+esc(label)+'"><button type="button" class="button bk-zoom" data-bk-preview="'+id+'" aria-label="Agrandir l’image" title="Agrandir l’image"><span class="dashicons dashicons-search" aria-hidden="true"></span></button>':id?'<span>Chargement…</span>':'<span class="dashicons dashicons-format-image" aria-hidden="true"></span><small>Aucun fichier</small>')+'</div><div class="bk-file-actions"><button type="button" class="button" data-bk-pick="'+k+':'+f+'">Choisir</button> '+(id?'<button type="button" class="button" data-bk-remove="'+k+':'+f+'">Retirer</button>':'')+downloadIllustration(a,true)+'</div></div>';}

 const pageKinds={drawing:'Illustration',mixed:'Texte et illustration',text:'Texte uniquement',motif:'Motif',blank:'Page blanche'};
 const pageTasks={drawing,mixed:{write:'Rédiger le texte',proof:'Vérifier le texte',ai:'Croquis / référence',line:'Tracé noir',flat:'Couleurs en aplat',shade:'Ombres et lumières',final:'Finalisation',composition:'Valider la composition'},text:{write:'Rédaction',proof:'Relecture',corrections:'Corrections',approve:'Validation finale'},motif:{motif:'Créer ou choisir le motif',raccord:'Vérifier le raccord',approve:'Valider le motif'},blank:{}};
 function tasks(k){const o=item(k),labels=k.includes('-a')||['drawing','mixed'].includes(o.kind)?drawing:(pageTasks[o.kind]||drawing);return Object.keys(labels).length?{parameters:'Enregistrement des paramètres',...labels}:labels;}
 function pagePct(k){return totals([{k}]).pct;}
 function titleFor(x){return (x.number?'Scène '+x.number+' · ':'')+(item(x.k).title||'Titre à définir');}
 function orderedGroups(rows){let extras=b.page_order.filter(k=>b.items[k]).map(k=>({k}));return [['front','Première de couverture',[{k:'front'}]],['before','Avant l’histoire',extras.filter(x=>item(x.k).position!=='after')],['story','Les scènes',rows],['after','Après l’histoire',extras.filter(x=>item(x.k).position==='after')],['back','Quatrième de couverture',[{k:'back'}]]];}
 let openGroups=new Set(['story']),openPageSettings=new Set();
 function totals(rows,complement=false,includeSceneText=false){let count=0,done=0,review=0;function add(id,labels){const keys=Object.keys(labels);count+=keys.length;done+=keys.filter(k=>item(id).steps[k]==='validated').length;review+=keys.filter(k=>item(id).steps[k]==='review').length;}rows.forEach(x=>elements(x.k).filter(k=>!!item(k).outside===complement).forEach(id=>add(id,tasks(id))));if(includeSceneText&&!complement)rows.filter(x=>x.number).forEach(x=>add(x.k,sceneWriting));return {count,done,review,pct:count?Math.round((done+review)/count*100):100};}
 function head(x){return '<button type="button" class="bk-head" data-bk-open="'+x.k+'"><span>'+(opened.has(x.k)?'▾':'▸')+' '+esc(titleFor(x))+'</span><span>'+pagePct(x.k)+' %</span></button>';}
 function pageBody(x){let o=item(x.k),extra=/^e\d+$/.test(x.k),kind=o.kind||'drawing';return '<div class="bk-body"><label>Titre<input type="text" data-bk-title="'+x.k+'" value="'+esc(o.title)+'"></label><div class="bk-page-options"><label>Format<select data-bk-format="'+x.k+'" '+(!extra&&!x.number?'disabled':'')+'><option value="1">Page simple</option><option value="2" '+(Number(o.format)===2?'selected':'')+'>Double page</option></select></label>'+(extra?'<label>Type de page<select data-bk-kind="'+x.k+'">'+Object.entries(pageKinds).map(([v,l])=>'<option value="'+v+'" '+(kind===v?'selected':'')+'>'+l+'</option>').join('')+'</select></label><label>Emplacement<select data-bk-position="'+x.k+'"><option value="before">Avant l’histoire</option><option value="after" '+(o.position==='after'?'selected':'')+'>Après l’histoire</option></select></label>':'')+'</div>'+(x.number?'<label>Texte de la scène<textarea data-bk-scene="'+x.k+'">'+esc(plain(x.html))+'</textarea></label><p class="bk-muted">Texte synchronisé avec l’adaptation livre.</p>':x.k==='back'?'<label>Texte de quatrième de couverture<textarea data-bk-field="backtext">'+esc(b.backtext||'')+'</textarea></label>':extra&&kind!=='blank'?'<label>Texte de la page<textarea data-bk-extra="'+x.k+'">'+esc(o.text)+'</textarea></label>':'')+(['drawing','mixed','motif'].includes(kind)?'<div class="bk-files">'+asset(x.k,'reference','Croquis / référence')+asset(x.k,'line','Tracé noir')+asset(x.k,'image','Illustration finale')+'</div>':'')+(kind==='blank'?'<p class="bk-muted">Page comptabilisée sans tâche de création.</p>':'<label>Notes<textarea data-bk-note="'+x.k+'">'+esc(o.notes)+'</textarea></label>')+(extra?'<div class="bk-page-options"><button type="button" class="button" data-bk-move="'+x.k+':-1">↑ Avant</button><button type="button" class="button" data-bk-move="'+x.k+':1">↓ Après</button><button type="button" class="button" data-bk-remove-extra="'+x.k+'">Retirer la page</button></div>':'')+'</div>';}

 function pageThumb(x){let o=item(x.k),a=assets[o.image]||assets[o.line]||assets[o.reference],url=a?.sizes?.thumbnail?.url||a?.url;return '<span class="bk-list-thumb">'+(url?'<img src="'+esc(url)+'" alt="">':'<span class="bk-mini-paper '+(Number(o.format)===2?'double':'')+' '+(o.kind==='blank'?'blank':'')+'">'+(o.kind==='blank'?'':o.kind==='text'?'≡':'▧')+'</span>')+'</span>';}
 function groupHtml(g,label,rows){let t=totals(rows);return '<div class="bk-list-group"><button type="button" class="bk-head" data-bk-group="'+g+'"><span>'+(openGroups.has(g)?'▾':'▸')+' '+esc(label)+' ('+rows.length+')</span><span class="bk-list-pct">'+t.pct+' %</span></button>'+(openGroups.has(g)?rows.map(x=>{let o=item(x.k);return '<button type="button" class="bk-list-entry '+(opened.has(x.k)?'selected':'')+'" data-bk-open="'+x.k+'">'+pageThumb(x)+'<span class="bk-list-copy"><strong>'+esc(titleFor(x))+'</strong><small>'+(Number(o.format)===2?'Double page':'Page simple')+' · '+esc(pageKinds[o.kind]||'Illustration')+'</small></span><span class="bk-list-pct">'+pagePct(x.k)+' %</span></button>';}).join(''):'')+(!['before','after'].includes(g)||!openGroups.has(g)?'':'<div class="bk-list-add"><button type="button" class="button" data-bk-add="extra" data-bk-add-position="'+g+'">+ Ajouter une page</button></div>')+'</div>';}

 const layouts={single:'Page simple — Illustration seule',mixed:'Page simple — Texte et illustration',separate:'Deux pages — Texte à gauche',reverse:'Deux pages — Texte à droite',panorama:'Double page — Illustration panoramique',text:'Texte uniquement',blank:'Page blanche',blank_double:'Double page — Blanche',pattern:'Page simple — Motif',pattern_double:'Double page — Motif'};
 function layoutMini(v){const two=['separate','reverse','panorama','pattern_double','blank_double'].includes(v),w=two?102:52;let svg='<svg aria-hidden="true" viewBox="0 0 '+w+' 52" xmlns="http://www.w3.org/2000/svg">';const rect=(x,y,w,h,fill)=>'<rect x="'+x+'" y="'+y+'" width="'+w+'" height="'+h+'" rx="1" fill="'+fill+'"/>';const lines=(x,y,n)=>Array.from({length:n},(_,i)=>rect(x,y+i*4,i===n-1?22:34,1.5,'#b9aa97')).join('');const art=(x,y,w,h,offset=0)=>rect(x,y,w,h,'#dce4cb')+'<circle cx="'+(x+w*.76)+'" cy="'+(y+h*.23)+'" r="'+(h*.12)+'" fill="#f3e5b3"/><path d="M'+x+' '+(y+h*.75)+' Q'+(x+w*.26)+' '+(y+h*.25)+' '+(x+w*.55)+' '+(y+h*.68)+' Q'+(x+w*.82)+' '+(y+h*.35)+' '+(x+w)+' '+(y+h*.57)+' V'+(y+h)+' H'+x+' Z" fill="#91a584"/>';for(let i=0;i<(two?2:1);i++){let x=2+i*50;svg+='<rect x="'+x+'" y="2" width="48" height="48" rx="2" fill="#fffdf8" stroke="#d8cbb9"/>';if(v==='single'||v==='separate'&&i===1||v==='reverse'&&i===0)svg+=art(x+3,5,42,42);else if(v==='text'||v==='separate'&&i===0||v==='reverse'&&i===1)svg+=lines(x+7,12,8);else if(v==='mixed')svg+=art(x+3,5,42,23)+lines(x+7,33,3);else if(v==='pattern'||v==='pattern_double')for(let j=0;j<4;j++)for(let k=0;k<4;k++)svg+='<circle cx="'+(x+9+j*10)+'" cy="'+(10+k*10)+'" r="2" fill="#a5b594"/>';}if(v==='panorama')svg+=art(5,5,92,42)+'<rect x="10" y="9" width="38" height="14" rx="2" fill="#fffdf8" opacity=".92"/>'+lines(12,12,3)+'<path d="M51 3V49" stroke="#ae9f8b" stroke-opacity=".65"/>';return svg+'</svg>';}
 function layoutCards(k,active){return '<div class="bk-layout-grid" role="group" aria-label="Composition des pages">'+Object.entries(layouts).map(([v,l])=>'<button type="button" class="bk-layout-card" data-bk-layout-choice="'+v+'" data-bk-layout-target="'+k+'" aria-pressed="'+(active===v?'true':'false')+'"><span class="bk-layout-mini">'+layoutMini(v)+'</span><span>'+esc(l)+'</span></button>').join('')+'</div>';}
 const types={main:'Illustration principale',deco:'Élément décoratif',pattern:'Motif / fond',extra:'Illustration complémentaire'};
 const locations={left:'Page gauche',right:'Page droite',full:'Page entière',double:'Double page'};
 const openElementSteps=new Set();let railVisible=true,dragged=null;
 function layoutOf(k){let o=item(k);return o.layout|| (Number(o.format)===2?(o.kind==='motif'?'pattern_double':o.kind==='blank'?'blank_double':'panorama'):({drawing:'single',mixed:'mixed',text:'text',blank:'blank',motif:'pattern'}[o.kind]||'single'));}
 function elements(k){let o=item(k);return [ ...(o.outside||o.kind!=='blank'||o.image||o.line||o.reference?[k]:[]),...Object.keys(b.items).filter(id=>id.startsWith(k+'-a'))];}
 function elementTitle(k){let a=item(k);return k.includes('-a')?(a.asset_title||a.title||types[a.asset_type]||'Élément graphique'):(a.title|| (k==='front'?'Première de couverture':k==='back'?'Quatrième de couverture':a.kind==='motif'?'Motif':'Titre à définir'));}
 function orderedPages(rows){const base=orderedGroups(rows).flatMap(g=>g[2]).filter(x=>!['front','back'].includes(x.k)),map=new Map(base.map(x=>[x.k,x])),order=Array.isArray(b.composition_order)?b.composition_order:[],result=[];for(const k of order)if(map.has(k)){result.push(map.get(k));map.delete(k);}for(const x of base)if(map.has(x.k)){const i=base.indexOf(x),next=base.slice(i+1).find(y=>result.some(z=>z.k===y.k));if(next)result.splice(result.findIndex(z=>z.k===next.k),0,x);else result.push(x);map.delete(x.k);}return [{k:'front'},...result,{k:'back'}];}
 function legacyPagination(rows){let out=[];for(const x of orderedPages(rows)){if(!['front','back'].includes(x.k)&&item(x.k).shared)continue;let n=['front','back'].includes(x.k)?1:Number(item(x.k).format)===2?2:1;if(x.k==='back')while((out.length+1)%4)out.push({auto:true,before:'back',title:'Page à compléter'});if(n===2&&out.length%2===0)out.push({auto:true,before:x.k,title:'Page d’alignement'});for(let j=0;j<n;j++)out.push({...x,part:n===2?j+1:0,title:titleFor(x)});}return out;}
 function picture(k){let o=item(k);for(const id of [o.image,o.reference,o.line]){let a=assets[id],url=a?.sizes?.large?.url||a?.url||a?.sizes?.medium?.url||a?.sizes?.thumbnail?.url;if(url)return url;}return '';}
 function abstractArt(id){let o=item(id),owner=id.split('-a')[0],pattern=o.asset_type==='pattern'||item(owner).kind==='motif';if(pattern)return '<svg class="bk-abstract-art" viewBox="0 0 100 100" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><rect width="100" height="100" fill="#faf7ef"/>'+Array.from({length:36},(_,i)=>'<circle cx="'+(9+i%6*16)+'" cy="'+(9+Math.floor(i/6)*16)+'" r="2.8" fill="#a5b594"/>').join('')+'</svg>';if(o.asset_type==='deco')return '<svg class="bk-abstract-art" viewBox="0 0 100 100" aria-hidden="true"><path d="M50 90Q9 55 25 22Q54 30 50 90M50 90Q91 55 75 22Q46 30 50 90" fill="#a5b594"/><path d="M50 90V18" stroke="#809674" stroke-width="3"/><circle cx="50" cy="18" r="9" fill="#e9dcb0"/></svg>';return '<svg class="bk-abstract-art" viewBox="0 0 100 100" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><rect width="100" height="100" fill="#dce4cb"/><circle cx="77" cy="21" r="12" fill="#f3e5b3"/><path d="M0 68Q24 20 53 62T100 48V100H0Z" fill="#b1bf99"/><path d="M0 86Q30 49 62 78T100 64V100H0Z" fill="#91a584"/></svg>';}

 function pageRef(p){return p.physical?p.k:p.k+':'+(p.part||1);}
 function legacyBlocks(p,rows=parse()){
 if(!p||p.auto)return [];
 let key=pageRef(p),out=[],l=layoutOf(p.k),part=p.part||1,o=item(p.k),ids=elements(p.k).filter(k=>!item(k).outside),main=ids.find(k=>!['deco','pattern'].includes(item(k).asset_type))||ids.find(k=>item(k).asset_type==='pattern');
 const put=(id,slot,box,pan=false)=>{let stored=item(id).placements?.[slot];if(stored&&stored.target!==key)return;if(!stored&&item(p.k).shared)return;out.push({id,slot,pan,...(stored||box)});};
 const textOnly=l==='text'||l==='separate'&&part===1||l==='reverse'&&part===2,mixed=l==='mixed',pan=l==='panorama',doublePattern=l==='pattern_double';
 if(main&&!textOnly&&!['blank','blank_double'].includes(l))put(main,(pan||doublePattern)&&part===2?'art2':'art',{x:0,y:0,w:100,h:mixed?65:100},pan);
 if(textOnly||mixed||l==='panorama'&&part===1)put(p.k,'text',mixed?{x:8,y:69,w:84,h:27}:pan?{x:8,y:8,w:75,h:35}:{x:10,y:10,w:80,h:80});
 ids.filter(id=>id!==main&&(!p.part||['full','double',part===1?'left':'right'].includes(item(id).location||'full'))).forEach((id,i)=>{let d=item(id).deco_positions?.[part]||{},size=d.size||18;put(id,part===2&&item(id).location==='double'?'art2':'art',{x:d.x??Math.min(76,6+i*23),y:d.y??76,w:size,h:size});});
 for(const [id,a] of Object.entries(b.items))for(const [slot,pos] of Object.entries(a.placements||{})){if(pos.target===key&&!out.some(z=>z.id===id&&z.slot===slot)&&(!a.outside||slot==='text'))out.push({id,slot,...pos});}
 return out;
 }
 function formattedBlock(id,rows){const scene=rows.find(x=>x.k===id);if(!scene&&!item(id).text_html)return esc(blockText(id,rows));const source=document.createElement('template');source.innerHTML=scene?scene.html||'':item(id).text_html||'';const allowed=new Set(['P','DIV','BR','B','STRONG','I','EM','U','S','STRIKE','SPAN','UL','OL','LI','BLOCKQUOTE','H1','H2','H3','H4','H5','H6','SUB','SUP']);function clean(node){if(node.nodeType===3)return document.createTextNode(node.textContent);if(node.nodeType!==1||['SCRIPT','STYLE','IFRAME','OBJECT','SVG','IMG'].includes(node.tagName)||node.classList.contains('cel-book-scene-marker'))return document.createDocumentFragment();let out=allowed.has(node.tagName)?document.createElement(node.tagName.toLowerCase()):document.createDocumentFragment();if(out.nodeType===1){if(['bold','600','700','800','900'].includes(node.style.fontWeight))out.style.fontWeight='bold';if(node.style.fontStyle==='italic')out.style.fontStyle='italic';if(['left','center','right','justify'].includes(node.style.textAlign))out.style.textAlign=node.style.textAlign;if(node.style.textDecorationLine.includes('underline'))out.style.textDecoration='underline';}for(const c of node.childNodes)out.append(clean(c));return out;}const result=document.createElement('div');for(const n of source.content.childNodes)result.append(clean(n));return result.innerHTML;}
 function blockText(id,rows){let x=rows.find(x=>x.k===id);if(!x)return String(id==='back'?b.backtext||'':item(id).text||'');let d=document.createElement('div');d.innerHTML=x.html||'';d.querySelectorAll('br').forEach(el=>el.replaceWith(document.createTextNode('\n')));d.querySelectorAll('p,div,li,h1,h2,h3,h4,h5,h6,blockquote').forEach(el=>{if(el.nextSibling)el.append(document.createTextNode('\n'));});return (d.textContent||'').trim();}
 function panoramaPairs(g,rows=parse()){if(g.length!==2)return [];const left=freeBlocks(g[0],rows),right=freeBlocks(g[1],rows);return left.filter(z=>z.pan&&z.slot==='art').map(z=>[z,right.find(v=>v.pan&&v.slot==='art2'&&v.id===z.id)]).filter(pair=>pair[1]);}
 function panoramaClass(g,rows=parse()){return panoramaPairs(g,rows).length?' bk-panorama-spread':'';}
 function panoramaGeometry(z,p,rows){if(!z.pan)return z;const g=bookSpreads(rows).find(g=>g.some(v=>v.k===p.k));const pair=g&&panoramaPairs(g,rows).find(pair=>pair.some(v=>v.uid===z.uid));if(!pair)return z;const h=Math.max(3,Math.min(100,Number(pair[0].h)||100)),y=Math.max(0,Math.min(100-h,Number(pair[0].y)||0));return {...z,x:0,w:100,y,h};}
 function textOverlay(z,p,rows){if(z.slot!=='text')return false;return freeBlocks(p,rows).filter(v=>v.slot!=='text'&&!['deco','pattern'].includes(item(v.id).asset_type)&&item(v.id).kind!=='motif').some(v=>{const a=panoramaGeometry(v,p,rows);return z.x<a.x+a.w&&z.x+z.w>a.x&&z.y<a.y+a.h&&z.y+z.h>a.y;});}
 function layers(p){const blocks=p.physical?.blocks||[];return p.physical?.layer_order?blocks:[...blocks.filter(z=>z.slot!=='text'),...blocks.filter(z=>z.slot==='text')];}
 function selectLayer(uid){selectedLayer=uid;root.querySelectorAll('[data-bk-layer]').forEach(el=>{const active=el.dataset.bkLayer===uid;el.classList.toggle('bk-layer-selected',active);el.setAttribute('aria-selected',String(active));});root.querySelectorAll('.bk-open-preview [data-bk-uid]').forEach(el=>el.classList.toggle('bk-located',el.dataset.bkUid===uid));const block=b.physical_pages.flatMap(p=>p.blocks).find(z=>z.uid===uid);if(block){const key=(block.slot==='text'&&parse().some(row=>row.k===block.id)?'text-':'asset-')+block.id;openElementSteps.clear();openElementSteps.add(key);root.querySelectorAll('[data-bk-element-steps]').forEach(el=>{el.open=el.dataset.bkElementSteps===key;});}}
 function paper(p,reading=false,editable=false){if(!p||p.auto)return '<div class="bk-compose-paper bk-compose-empty">'+(!reading&&p?.auto?esc(p.title):'')+'</div>';let rows=parse();return '<div class="bk-compose-paper bk-free-paper" data-bk-page-ref="'+pageRef(p)+'">'+layers(p).filter(original=>freeBlocks(p,rows).includes(original)||(editable&&b.items[original.id]&&original.slot!=='text')).map((original,layerIndex)=>{let z=panoramaGeometry(original,p,rows);let w=Math.max(3,Math.min(100,z.w)),h=Math.max(3,Math.min(100,z.h)),x=Math.max(0,Math.min(100-w,z.x)),y=Math.max(0,Math.min(100-h,z.y)),isText=z.slot==='text',url=picture(z.id),title=isText?'Texte — '+titleFor(rows.find(r=>r.k===z.id)||{k:z.id}):elementTitle(z.id);return '<div class="bk-free-block '+(editable?'editable '+(z.uid===selectedLayer?'bk-located ':''):'')+(z.round?'round ':'')+(isText?'text '+(textOverlay(z,p,rows)?'bk-text-overlay ':''):item(z.id).asset_type==='deco'||item(z.id).asset_type==='pattern'||item(z.id).kind==='motif'?'':'bk-fill-width ')+(z.pan?'pan '+(z.slot==='art2'?'pan-2':'pan-1'):'')+(!isText&&!z.pan?' bk-fit-'+imageFit(z):'')+'" style="z-index:'+(layerIndex+1)+';left:'+x+'%;top:'+y+'%;width:'+w+'%;height:'+h+'%;--bk-crop-y:'+Math.max(0,Math.min(100,Number(z.crop_y??50)))+'%" '+(editable?'data-bk-free-id="'+z.id+'" data-bk-free-slot="'+z.slot+'" data-bk-uid="'+esc(z.uid||'')+'" title="'+esc(title)+'"':'')+'>'+(isText?(reading?'<div class="bk-free-copy">'+formattedBlock(z.id,rows)+'</div>':'<div class="bk-compose-text">'+Array.from({length:6},()=>'<i></i>').join('')+'</div>'):(editable&&item(z.id).outside?'<div class="bk-hidden-art"><span>Image masquée</span></div>':url?'<img draggable="false" src="'+esc(url)+'" alt="'+esc(title)+'" data-bk-fallback="'+esc(z.id)+'">':abstractArt(z.id)))+(editable&&!isText?'<button type="button" class="bk-art-visibility" data-bk-art-visibility="'+esc(z.id)+'" title="'+(item(z.id).outside?'Afficher l’image':'Masquer l’image')+'" aria-label="'+(item(z.id).outside?'Afficher l’image':'Masquer l’image')+'" aria-pressed="'+Boolean(item(z.id).outside)+'"><span class="dashicons dashicons-'+(item(z.id).outside?'hidden':'visibility')+'" aria-hidden="true"></span></button>':'')+(editable?'<button type="button" class="bk-free-settings" data-bk-physical-settings="'+esc(z.uid||'')+'" title="Réglages" aria-label="Réglages de '+esc(title)+'"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span></button><span class="bk-free-handle" title="Redimensionner"></span>'+(!isText&&!z.round?'<span class="bk-free-handle bk-height-handle" title="Ajuster uniquement la hauteur"></span>':''):'')+'</div>';}).join('')+'</div>';}

 const bookViewKey='celestin-book-view-'+(form.elements.id?.value||'new');let bookView={};try{bookView=JSON.parse(localStorage.getItem(bookViewKey)||'{}')||{};}catch(e){} let physicalSelected=bookView.page||'front',physicalSerial=0,selectedLayer='',dragLayer=null;
 function rememberBookView(){if(section!=='files')return;bookView.page=physicalSelected;try{localStorage.setItem(bookViewKey,JSON.stringify(bookView));}catch(e){}}
 root.addEventListener('scroll',e=>{if(e.target.matches?.('.bk-compose-strip')){bookView.scroll=e.target.scrollTop;rememberBookView();}},true);
 function physicalId(prefix='p'){return prefix+Date.now()+String(++physicalSerial).padStart(4,'0');}
 function initPhysical(rows){if(Array.isArray(b.physical_pages)&&b.physical_pages.length>=2)return;const n=Math.max(2,Math.ceil(rows.length/2)*2);b.physical_pages=[{id:'front',blocks:[]},...Array.from({length:n},()=>({id:physicalId(),blocks:[]})),{id:'back',blocks:[]}];}
 function pagination(rows){initPhysical(rows);return b.physical_pages.map(p=>({k:p.id,title:p.id==='front'?'Première de couverture':p.id==='back'?'Quatrième de couverture':'Page',physical:p}));}
 function freeBlocks(p,rows=parse()){if(!p?.physical)return [];return p.physical.blocks.filter(z=>b.items[z.id]&&(!item(z.id).outside||z.slot==='text'));}
 function physicalPage(id){return b.physical_pages.find(p=>p.id===id);}
 function imageFit(z){if(['cover','contain'].includes(z.fit))return z.fit;return z.round||['deco','pattern'].includes(item(z.id).asset_type)||item(z.id).kind==='motif'?'contain':'cover';}
 function cropControls(z){if(z.pan||z.slot==='text')return '';const val=Math.max(0,Math.min(100,Number(z.crop_y??50))),url=picture(z.id),fit=imageFit(z);return '<div class="bk-crop-control"><strong>Affichage de l’illustration</strong><label><input type="checkbox" data-bk-image-round="'+esc(z.uid)+'" '+(z.round?'checked':'')+'> Forme ronde</label><div class="bk-fit-options"><label><input type="radio" name="bk_fit_'+esc(z.uid)+'" data-bk-image-fit="'+esc(z.uid)+'" value="cover" '+(fit==='cover'?'checked':'')+'> Remplir le cadre</label><label><input type="radio" name="bk_fit_'+esc(z.uid)+'" data-bk-image-fit="'+esc(z.uid)+'" value="contain" '+(fit==='contain'?'checked':'')+'> Afficher toute l’image</label></div>'+(url?'<div class="bk-crop-preview bk-fit-'+fit+(z.round?' bk-round':'')+'" style="aspect-ratio:'+Math.max(3,Number(z.w)||100)+' / '+Math.max(3,Number(z.h)||100)+';--bk-preview-width:'+Math.min(180,150*Math.max(3,Number(z.w)||100)/Math.max(3,Number(z.h)||100))+'px;--bk-crop-y:'+val+'%"><img src="'+esc(url)+'" alt="Aperçu de l’illustration"></div>':'')+downloadIllustration([item(z.id).image,item(z.id).reference,item(z.id).line].map(id=>assets[id]).find(a=>a?.url))+'<div data-bk-crop-fields '+(fit==='contain'?'hidden':'')+'><label>Position verticale : <output>'+val+' %</output><input type="range" min="0" max="100" step="1" value="'+val+'" data-bk-crop-y="'+esc(z.uid)+'"></label><small>0 % : haut · 50 % : centre · 100 % : bas</small></div></div>';}
 function addBlock(p,id,slot,x,y,w,h,pan=false){let z={uid:physicalId('z'),id,slot,x,y,w,h,pan};p.blocks.push(z);return z;}
 function placementsOf(id,slot){return b.physical_pages.flatMap((p,i)=>p.blocks.some(z=>z.id===id&&z.slot===slot)?[i+1]:[]);}
 function bookSpreads(rows){const pages=pagination(rows),groups=[[{...pages[0],pageNo:1}]];for(let i=1;i<pages.length-1;i+=2)groups.push(pages.slice(i,Math.min(i+2,pages.length-1)).map((p,j)=>({...p,pageNo:i+j+1})));groups.push([{...pages.at(-1),pageNo:pages.length}]);return groups;}
 function pageAction(p){return 'data-bk-physical-select="'+p.k+'"';}
 function spreadScenes(g,rows=parse()){let owners=new Set(g.flatMap(p=>freeBlocks(p,rows).map(z=>z.id.split('-a')[0])));return rows.filter(x=>owners.has(x.k));}
 function spreadTitles(g,rows=parse()){let scenes=spreadScenes(g,rows);if(scenes.length)return scenes.map(titleFor);let title=String(g[0]?.physical?.spread_title||'').trim();return title?[title]:[];}
 function spreadTitle(g){return spreadTitles(g).join(' / ');}
 function blockScene(z,rows,g){const direct=rows.find(x=>x.k===z.id.split('-a')[0]);if(direct)return direct;const a=item(z.id);if(z.slot==='text'||!g||a.asset_type==='deco'||a.asset_type==='pattern'||!['','Page ajoutée','Titre à définir'].includes(String(a.title||'').trim())||a.asset_title)return null;const scenes=spreadScenes(g,rows);return scenes.length===1?scenes[0]:null;}
 function blockCaption(z,rows,g){const scene=blockScene(z,rows,g),a=item(z.id),main=scene&&z.id===scene.k;return (z.slot==='text'?'Texte':a.asset_type==='deco'?'Décoration':a.asset_type==='pattern'||a.kind==='motif'?'Motif':main?'Illustration':'Illustration complémentaire')+(scene&&(main||z.slot==='text')?' de la scène '+scene.number:'');}
 function blockName(z,rows,g){const scene=blockScene(z,rows,g),a=item(z.id);if(scene&&z.id===scene.k)return item(scene.k).title||'Titre à définir';return a.asset_title||a.title||elementTitle(z.id);}
 function activityToggle(z){if(z.slot==='text'||['text','blank'].includes(item(z.id).kind))return '';return (z.id==='front'?'':'<label class="bk-inline-activity"><input type="checkbox" data-bk-activity="'+esc(z.id)+'" '+(item(z.id).activity?'checked':'')+'> <span>Utiliser comme activité</span></label>')+'<label class="bk-inline-activity"><input type="checkbox" data-bk-gallery="'+esc(z.id)+'" '+(item(z.id).gallery?'checked':'')+'> <span>Utiliser pour la galerie photo</span></label>';}
 function spreadTitleMarkup(g,rows){const scenes=spreadScenes(g,rows);if(scenes.length)return '<div title="'+esc(scenes.map(titleFor).join(' / '))+'">'+esc(scenes.map(x=>'Scène '+x.number).join(' · '))+'</div>';return spreadTitles(g,rows).map(t=>'<div>'+esc(t)+'</div>').join('');}
 function spreadLabel(g){return g.length===1?(g[0].k==='front'?'Première de couverture':g[0].k==='back'?'Quatrième de couverture':'Page '+g[0].pageNo):'Pages '+g[0].pageNo+' – '+g[1].pageNo;}

 function selectedSpread(rows){let groups=bookSpreads(rows),g=groups.find(g=>g.some(p=>p.k===physicalSelected));if(!g){g=groups[0];physicalSelected=g[0].k;}return g;}

 function contentButtons(pid){const buttons='<button type="button" class="button" data-bk-content="'+pid+'" data-bk-content-mode="scene">+ Ajouter une scène</button><button type="button" class="button" data-bk-content="'+pid+'" data-bk-content-mode="extra">+ Ajouter un élément</button>';return '<div class="bk-content-actions"><div class="bk-add-full">'+buttons+'</div><details class="bk-add-compact"><summary class="button">+ Ajouter <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></summary><div class="bk-add-menu">'+buttons+'</div></details></div>';}
 function preview(x){let g=selectedSpread(parse());return '<div class="bk-compose-preview bk-open-preview'+panoramaClass(g)+'">'+g.map(p=>'<div class="bk-open-page '+(p.k===physicalSelected?'active':'')+'"><div class="bk-page-tools"><button type="button" class="button" data-bk-physical-select="'+p.k+'">Page '+p.pageNo+'</button>'+contentButtons(p.k)+'</div>'+paper(p,true,true)+'</div>').join('')+'</div>';}
 function spreadWork(g,rows){const result=new Map();for(const p of g)for(const z of freeBlocks(p,rows)){const scene=rows.find(x=>x.k===z.id);if(z.slot==='text'&&scene){result.set('text-'+z.id,{id:z.id,labels:sceneWriting,type:'text',title:'Texte de la scène '+scene.number+' · '+(item(z.id).title||'Titre à définir')});}else if(z.slot!=='text'||item(z.id).kind==='text'){result.set('asset-'+z.id,{id:z.id,labels:tasks(z.id),type:z.slot==='text'||item(z.id).kind==='text'?'text':item(z.id).asset_type==='deco'||item(z.id).asset_type==='pattern'||item(z.id).kind==='motif'?'deco':'illustration',title:blockCaption(z,rows,g)+' · '+blockName(z,rows,g)});}}return [...result.entries()].map(([key,v])=>({key,...v}));}
 function spreadProgress(g,rows){let total=0,done=0;for(const work of spreadWork(g,rows)){const labels=Object.keys(work.labels);total+=labels.length;done+=labels.filter(k=>['review','validated'].includes(item(work.id).steps[k])).length;}const pct=total?Math.round(done*100/total):0;return '<div class="bk-spread-progress"><div class="bk-track"><i style="width:'+pct+'%"></i></div><strong>'+pct+' %</strong></div>';}
 function railUnplaced(rows){const placed=new Set(b.physical_pages.flatMap(p=>p.blocks.filter(z=>z.slot!=='text'||item(z.id).kind==='text').map(z=>z.id))),ids=[...new Set(orderedPages(rows).flatMap(x=>elements(x.k)))].filter(id=>!placed.has(id)&&Object.keys(tasks(id)).length);if(!ids.length)return '';return '<div class="bk-rail-category">Éléments sans emplacement</div><div class="bk-rail-unplaced">'+ids.map(id=>{const a=item(id),url=picture(id);return '<div class="bk-rail-loose-row"><button type="button" class="button bk-rail-loose" data-bk-recap-locate="'+esc(id)+'" data-bk-recap-slot="asset">'+(url?'<img src="'+esc(url)+'" alt="">':'<span class="dashicons dashicons-format-image" aria-hidden="true"></span>')+'<span><strong>'+esc(elementTitle(id))+'</strong><small>'+(a.outside?'Masqué · sans emplacement':'À placer dans le livre')+'</small></span></button>'+((/^e\d+$/.test(id)||id.includes('-a'))?'<button type="button" class="button bk-rail-trash" data-bk-rail-trash="'+esc(id)+'" title="Supprimer cet élément" aria-label="Supprimer '+esc(elementTitle(id))+'"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>':'')+'</div>';}).join('')+'</div>';}
 function railHidden(g){const ids=[...new Set(g.flatMap(p=>p.physical.blocks.filter(z=>z.slot!=='text'&&b.items[z.id]&&item(z.id).outside).map(z=>z.id)))];return ids.length?'<div class="bk-rail-hidden">'+ids.map(id=>'<span><span class="dashicons dashicons-hidden" aria-hidden="true"></span> '+esc(elementTitle(id))+'</span>').join('')+'</div>':'';}
 function rail(rows){let groups=bookSpreads(rows),sel=selectedSpread(rows);return '<div class="bk-white-panel bk-compose-rail bk-vertical"><h3>Chemin de fer</h3><div class="bk-rail-tools"><button type="button" class="button button-primary" data-bk-physical-new>+ Ajouter une double page</button><button type="button" class="button" data-bk-viewer>▣ Visionneuse</button></div><div class="bk-compose-strip">'+groups.map((g,i)=>(i===0?'<div class="bk-rail-category">Couverture</div>':i===groups.length-1?'<div class="bk-rail-category">Quatrième de couverture</div>':g[0].physical.story_start?'<div class="bk-rail-category bk-story-divider">Début de l’histoire</div>':i===1?'<div class="bk-rail-category">Pages intérieures</div>':'')+'<div class="bk-compose-tile bk-real-spread '+(g[0].pageNo===sel[0].pageNo?'has-selection':'')+'" data-bk-rail-select="'+esc(g[0].k)+'" '+(g.every(p=>!['front','back'].includes(p.k))?'draggable="true" data-bk-drag="'+g.map(p=>p.k).join(',')+'"':'')+'>'+(g.length===2&&g.every(p=>!['front','back'].includes(p.k))&&!spreadScenes(g,rows).length?'<div class="bk-spread-actions"><button type="button" class="button" data-bk-spread-copy="'+g.map(p=>p.k).join(',')+'" title="Dupliquer la double page" aria-label="Dupliquer la double page"><span class="dashicons dashicons-admin-page"></span></button><button type="button" class="button bk-spread-delete" data-bk-spread-delete="'+g.map(p=>p.k).join(',')+'" title="Supprimer la double page" aria-label="Supprimer la double page"><span class="dashicons dashicons-trash"></span></button></div>':'')+'<div class="bk-spread-title" data-bk-spread-label="'+g[0].k+'" '+(spreadTitles(g,rows).length?'':'hidden')+'>'+spreadTitleMarkup(g,rows)+'</div><div class="bk-compose-pair'+panoramaClass(g,rows)+'">'+g.map(p=>'<div class="bk-rail-page"><button type="button" '+pageAction(g[0])+'>'+paper(p)+'<small>P. '+p.pageNo+'</small></button></div>').join('')+'</div><div class="bk-real-spread-label">'+esc(spreadLabel(g))+'</div>'+railHidden(g)+spreadProgress(g,rows)+'</div>').join('')+railUnplaced(rows)+'</div></div>';}
 function sceneList(rows,selected){return orderedPages(rows).map(x=>'<button type="button" class="bk-compose-entry '+(x.k===selected?'selected':'')+'" data-bk-open="'+x.k+'"><strong>'+esc(titleFor(x))+'</strong><small>'+Number(item(x.k).format||1)+' p. · '+elements(x.k).length+' élém. <span>'+pagePct(x.k)+' %</span></small><div class="bk-track"><i style="width:'+pagePct(x.k)+'%"></i></div></button>').join('');}


 function fabricationSummary(rows,all,t,extra){const groups=bookSpreads(rows),blocks=groups.flatMap(g=>g.flatMap(p=>freeBlocks(p,rows))),placedText=new Set(blocks.filter(z=>z.slot==='text').map(z=>z.id)),placedArt=new Set(blocks.filter(z=>z.slot!=='text').map(z=>z.id)),placedScenes=new Set(groups.flatMap(g=>g.flatMap(p=>freeBlocks(p,rows).map(z=>blockScene(z,rows,g)?.k).filter(Boolean)))),artIds=[...new Set(all.flatMap(x=>elements(x.k)).filter(id=>!item(id).outside&&!['blank','text'].includes(item(id).kind)))],textDone=rows.filter(x=>item(x.k).steps.scene_read==='validated'&&item(x.k).steps.scene_validate==='validated').length,readDone=rows.filter(x=>item(x.k).steps.scene_read==='validated').length,artDone=artIds.filter(id=>item(id).image&&item(id).steps.final==='validated').length,artReady=artIds.filter(id=>item(id).image).length,blank=b.physical_pages.filter(p=>!freeBlocks({physical:p},rows).length).length;const metric=(title,value,detail)=>'<div class="bk-summary-metric"><small>'+esc(title)+'</small><strong>'+esc(value)+'</strong><span>'+esc(detail)+'</span></div>';return '<div class="bk-summary-grid">'+'<div class="bk-summary-metric"><small>Mise en page</small><strong class="bk-print-page-count">'+b.physical_pages.length+' pages <span class="bk-print-multiple '+(b.physical_pages.length>0&&b.physical_pages.length%4===0?'is-ok':'is-warn')+'" role="img" aria-label="'+(b.physical_pages.length>0&&b.physical_pages.length%4===0?'Nombre de pages conforme pour l’impression':'Nombre de pages non conforme pour l’impression')+'">'+(b.physical_pages.length>0&&b.physical_pages.length%4===0?'✓':'✕')+'</span></strong><span>Couvertures incluses</span>'+(b.physical_pages.length>0&&b.physical_pages.length%4===0?'':'<span class="bk-print-multiple is-warn">Il manque '+(4-b.physical_pages.length%4)+' page'+(4-b.physical_pages.length%4>1?'s':'')+' pour l’impression</span>')+'</div>'+metric('Scènes placées',placedScenes.size+' / '+rows.length,(rows.length-placedScenes.size)+' non placées · '+rows.filter(x=>placedText.has(x.k)).length+' textes placés')+metric('Illustrations finales',artDone+' / '+artIds.length+' validées',artReady+' fichiers finaux importés · '+(artIds.length-artReady)+' sans fichier final')+metric('Textes des scènes',textDone+' / '+rows.length+' validés',readDone+' relus · '+(rows.length-textDone)+' restent à valider')+'</div><details class="bk-summary-detail"><summary>Voir le détail des étapes de fabrication</summary><p>'+t.done+' étapes validées sur '+t.count+' · '+t.review+' réalisées mais à vérifier · '+(t.count-t.done-t.review)+' autres étapes (à faire, en cours, à corriger ou en pause).</p><p class="bk-muted">Le pourcentage général inclut les étapes validées et celles à vérifier : paramètres, création des illustrations, coloriages et relecture des scènes. Il ne correspond pas au nombre de pages terminées.</p><p class="bk-muted">Créations complémentaires hors livre : '+(extra.count?extra.pct+' %':'aucune')+'</p></details>';}
 function bookEstimateEntries(rows){const entries=[];const add=(states,labels,map={})=>Object.keys(labels).forEach(k=>entries.push({key:map[k]||k,state:states[k]||'todo'}));const seen=new Set();for(const x of orderedPages(rows)){for(const id of elements(x.k)){if(seen.has(id)||item(id).outside)continue;seen.add(id);const labels={...tasks(id)};if(id!=='front')delete labels.coloring;add(item(id).steps,labels,{corrections:'proof',composition:'review',motif:'ai',raccord:'review'});}if(x.number)add(item(x.k).steps,sceneWriting,{scene_read:'proof',scene_validate:'approve'});}add(b.steps,writing);add(b.steps,finishing,{audio_record:'summary_record',audio:'summary_audio'});add(b.steps,publication);entries.push({key:'final_check',state:b.steps.publish==='validated'?'validated':'todo'});return entries;}
 function fabrication(rows){let g=selectedSpread(rows),all=orderedPages(rows),t=totals(all,false,true),extra=totals(all,true),work=spreadWork(g,rows);
 return '<div class="bk-fabrication bk-compose"><div class="bk-white-panel"><div class="draft-pub-heading"><h3>Avancement général de la fabrication</h3><strong>'+t.pct+' %</strong></div><div class="bk-fabrication-count"><strong>'+(t.done+t.review)+' / '+t.count+' étapes réalisées</strong><span>'+t.done+' validées · '+t.review+' à vérifier · '+(t.count-t.done-t.review)+' restantes</span></div><div class="bk-track"><i style="width:'+t.pct+'%"></i></div>'+fabricationSummary(rows,all,t,extra)+'</div><div class="bk-compose-grid bk-vertical-grid">'+rail(rows)+'<div class="bk-white-panel bk-compose-center"><div class="bk-spread-heading"><h3>'+esc(spreadLabel(g))+'</h3>'+(spreadScenes(g,rows).length?'<div class="bk-spread-scene-names">'+spreadScenes(g,rows).map(x=>'<label class="bk-scene-title-edit"><span>Scène '+x.number+' ·</span><input type="text" data-bk-title="'+x.k+'" value="'+esc(item(x.k).title||'')+'" placeholder="Titre de la scène" aria-label="Titre de la scène '+x.number+'"></label>').join('')+'</div>':'<input type="text" data-bk-spread-title="'+g[0].k+'" value="'+esc(String(g[0].physical.spread_title||''))+'" placeholder="Titre facultatif de la double page" aria-label="Titre de la double page">')+'</div>'+(!['front','back'].includes(g[0].k)?'<label class="bk-story-start-control"><input type="checkbox" data-bk-story-start="'+g[0].k+'" '+(g[0].physical.story_start?'checked':'')+'> Début de l’histoire ici</label>':'')+preview(g[0])+'<p class="bk-muted">Clique sur un élément pour le sélectionner dans le livre. Glisse les lignes pour modifier les calques : premier plan en haut, arrière-plan en bas.</p>'+g.map(p=>'<div class="bk-compose-section"><div class="bk-page-list-head"><strong>Page '+p.pageNo+'</strong>'+contentButtons(p.k)+'<button type="button" class="button" data-bk-physical-clear="'+esc(p.k)+'" '+(p.physical.blocks.length?'':'disabled')+'>Vider la page</button>'+(!['front','back'].includes(p.k)?'<button type="button" class="button" data-bk-physical-remove="'+p.k+'">Retirer la page</button>':'')+'</div><div class="bk-compose-fields">'+(layers(p).slice().reverse().filter(z=>b.items[z.id]).map(z=>'<div class="bk-compose-element '+(selectedLayer===z.uid?'bk-layer-selected':'')+'" data-bk-layer="'+esc(z.uid)+'" data-bk-layer-page="'+esc(p.k)+'" tabindex="0" role="option" aria-selected="'+(selectedLayer===z.uid)+'" draggable="true"><div class="bk-compose-thumb" title="Glisser pour déplacer le calque">'+(z.slot==='text'?'<span class="dashicons dashicons-text"></span>':picture(z.id)?'<img src="'+esc(picture(z.id))+'" alt="">':abstractArt(z.id))+'</div><div class="bk-compose-copy"><small>'+ esc(blockCaption(z,rows,g))+'</small><strong>'+esc(blockName(z,rows,g))+'</strong>'+(item(z.id).outside&&z.slot!=='text'?'<small class="bk-muted">Masqué dans le livre</small>':'')+'</div><div class="bk-element-options">'+activityToggle(z)+'</div><div class="bk-compose-actions"><button type="button" class="button" data-bk-physical-settings="'+z.uid+'">⚙ Réglages</button><button type="button" class="button bk-element-trash" data-bk-unplace="'+z.uid+'" aria-label="Retirer cet élément de la page" title="Retirer cet élément de la page"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button></div></div>').join('')||'<p class="bk-muted">Aucun élément placé</p>')+'</div></div>').join('')+'</div><div class="bk-white-panel bk-compose-right"><h3>Étapes de création</h3><p class="bk-muted">'+esc(spreadLabel(g))+'</p>'+work.map(({id,key,labels,title,type})=>{let a=item(id);return '<details class="bk-compose-section bk-step-type-'+type+'" data-bk-element-steps="'+esc(key)+'" '+(openElementSteps.has(key)||openElementSteps.has(id)?'open':'')+'><summary><span><span class="dashicons dashicons-'+(type==='text'?'text':type==='deco'?'art':'format-image')+'" aria-hidden="true"></span> '+esc(title.replace(/^(?:Illustration(?: complémentaire)?|Décoration|Motif|Texte)(?: de la scène)?\s*/i,'' ).replace(/^([0-9]+)/,'Scène $1').replace(/^·\s*/,''))+'</span><strong>'+percent(a.steps,labels)+' %</strong></summary><div class="bk-compose-fields">'+progress(a.steps,labels)+stepList(a.steps,labels,id)+'</div></details>';}).join('')+'</div></div></div>';}
 function richTextSettings(id,uid){const o=item(id),d=composeDialog('Réglages — Texte','<div class="bk-compose-fields"><label>Texte</label><div><div class="bk-rich-toolbar">'+[['bold','editor-bold','Gras'],['italic','editor-italic','Italique'],['justifyLeft','editor-alignleft','Gauche'],['justifyCenter','editor-aligncenter','Centrer'],['justifyRight','editor-alignright','Droite'],['justifyFull','editor-justify','Justifier']].map(([cmd,icon,label])=>'<button type="button" class="button" data-rich-command="'+cmd+'" title="'+label+'" aria-label="'+label+'"><span class="dashicons dashicons-'+icon+'"></span></button>').join('')+'</div><div class="bk-rich-editor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Texte">'+formattedBlock(id,parse())+'</div></div><button type="button" class="button" data-bk-unplace="'+esc(uid)+'">Retirer de la page</button><button type="button" class="button button-primary" data-bk-dialog-close>Fermer</button></div>');const editor=d.querySelector('.bk-rich-editor');function save(){o.text_html=editor.innerHTML;o.text=editor.innerText;sync();const el=root.querySelector('.bk-compose-preview');if(el)el.outerHTML=preview();}editor.addEventListener('input',save);editor.addEventListener('paste',e=>{e.preventDefault();document.execCommand('insertText',false,e.clipboardData.getData('text/plain'));});d.querySelectorAll('[data-rich-command]').forEach(btn=>{btn.addEventListener('mousedown',e=>e.preventDefault());btn.addEventListener('click',()=>{editor.focus();document.execCommand(btn.dataset.richCommand,false,null);save();});});}
 function composeDialog(title,html){let d=form.querySelector('.bk-compose-dialog');if(!d){d=document.createElement('dialog');d.className='bk-compose-dialog';form.append(d);}d.classList.remove('bk-view-dialog');d.onkeydown=null;d.innerHTML='<header><h3>'+esc(title)+'</h3><button type="button" class="button" data-bk-dialog-close>×</button></header>'+html;if(!d.open)d.showModal();return d;}

 function pageSettings(id){let a=item(id),row=parse().find(x=>x.k===id)||{k:id};composeDialog('Mise en page — '+titleFor(row),'<div class="bk-compose-fields"><label>Titre<input type="text" data-bk-title="'+id+'" value="'+esc(a.title)+'"></label>'+(!['front','back'].includes(id)?'<label>Composition</label>'+layoutCards(id,layoutOf(id)):'')+'<label>Notes de composition<textarea data-bk-page-note="'+id+'">'+esc(a.page_notes??a.notes)+'</textarea></label>'+(/^e\d+$/.test(id)&&['text','mixed','separate','reverse','panorama'].includes(layoutOf(id))?'<label>Texte de la page<textarea data-bk-extra="'+id+'">'+esc(a.text)+'</textarea></label>':'')+(/^e\d+$/.test(id)?'<button type="button" class="button" data-bk-remove-extra="'+id+'">Retirer la page</button> ':'')+'<button type="button" class="button button-primary" data-bk-dialog-close>Enregistrer et fermer</button></div>');}
 function settings(id){let o=item(id),additional=id.includes('-a')||/^e/.test(id),owner=id.split('-a')[0],row=parse().find(x=>x.k===owner)||{k:owner};composeDialog('Réglages — '+elementTitle(id),'<div class="bk-compose-fields">'+(additional?'<label>Nom<input type="text" data-bk-asset-title="'+id+'" value="'+esc(elementTitle(id))+'"></label><label>Type<select data-bk-asset-type="'+id+'">'+Object.entries(types).filter(([v])=>v!=='main'||o.asset_type==='main').map(([v,l])=>'<option value="'+v+'" '+((o.asset_type||'extra')===v?'selected':'')+'>'+esc(l)+'</option>').join('')+'</select></label>':'<p class="bk-muted">'+esc(titleFor(row))+' · '+(o.kind==='motif'?'Motif':'Illustration principale')+'</p>')+'<label><input type="checkbox" data-bk-outside="'+id+'" '+(o.outside?'checked':'')+'> Ne sera pas visible dans le livre</label><label><input type="checkbox" data-bk-activity="'+id+'" '+(o.activity?'checked':'')+'> Utiliser pour les activités</label><label><input type="checkbox" data-bk-gallery="'+id+'" '+(o.gallery?'checked':'')+'> Utiliser pour la galerie photo</label><label>Consignes de création<textarea data-bk-note="'+id+'">'+esc(o.notes)+'</textarea></label><div class="bk-files">'+asset(id,'reference','Croquis / référence')+asset(id,'line','Tracé noir')+asset(id,'image','Illustration finale')+'</div>'+'<div class="bk-dialog-footer">'+(id.includes('-a')?'<button type="button" class="button" data-bk-delete-asset="'+id+'">Supprimer cet élément</button> ':'')+'<button type="button" class="button button-primary" data-bk-dialog-close>Enregistrer et fermer</button></div></div>');}

 let newAssetFiles={};
 function newAssetFileCards(){return [['reference','Croquis / référence'],['line','Tracé noir'],['image','Illustration finale']].map(([f,label])=>{let id=newAssetFiles[f],a=assets[id],url=a?.sizes?.thumbnail?.url||a?.sizes?.medium?.url||a?.url;return '<div class="bk-file"><strong>'+esc(label)+'</strong><div class="bk-thumb">'+(url?'<img src="'+esc(url)+'" alt="'+esc(label)+'">':'<span class="dashicons dashicons-format-image" aria-hidden="true"></span><small>Aucun fichier</small>')+'</div><div class="bk-file-actions"><button type="button" class="button" data-bk-new-pick="'+f+'">'+(id?'Modifier':'Choisir')+'</button>'+(id?' <button type="button" class="button" data-bk-new-remove="'+f+'">Retirer</button>':'')+'</div></div>';}).join('');}
 function newElement(k){newAssetFiles={};let previous=form.querySelector('.bk-compose-dialog');if(previous){delete previous.dataset.freeTarget;delete previous.dataset.physicalTarget;}composeDialog('Ajouter un élément graphique','<div class="bk-compose-fields"><label>Nom<input id="bk-new-name" type="text"></label><label>Type<select id="bk-new-type">'+Object.entries(types).filter(([v])=>v!=='main').map(([v,l])=>'<option value="'+v+'">'+esc(l)+'</option>').join('')+'</select></label><label><input type="checkbox" id="bk-new-outside"> Ne sera pas visible dans le livre</label><label><input type="checkbox" id="bk-new-activity"> Utiliser pour les activités</label><label><input type="checkbox" id="bk-new-gallery"> Utiliser pour la galerie photo</label><h3 style="margin-top:16px">Fichiers graphiques</h3><div class="bk-files" id="bk-new-files">'+newAssetFileCards()+'</div><button type="button" class="button button-primary" data-bk-confirm-asset="'+k+'">Ajouter</button></div>');}

 function extraContentDialog(pid){newAssetFiles={};let p=physicalPage(pid);let d=composeDialog('Ajouter un élément — Page '+(b.physical_pages.indexOf(p)+1),'<div class="bk-compose-fields"><label>Type de contenu</label><div class="bk-extra-choices">'+[['extra','format-image','Illustration','Pleine page'],['deco','art','Décoration','Petit élément'],['text','text','Texte','Bloc de texte']].map(([v,icon,title,sub])=>'<button type="button" class="button" data-bk-extra-kind="'+v+'" aria-pressed="'+(v==='extra')+'"><span class="dashicons dashicons-'+icon+'"></span><strong>'+title+'</strong><small>'+sub+'</small></button>').join('')+'</div><input type="hidden" id="bk-content-type" value="extra"><label>Titre du contenu<input type="text" id="bk-content-name"></label><div id="bk-extra-graphic"><label>Fichiers graphiques</label><div class="bk-files" id="bk-new-files">'+newAssetFileCards()+'</div><label>Consignes<textarea id="bk-content-notes"></textarea></label><label><input type="checkbox" id="bk-content-activity"> Utiliser pour les activités</label><label><input type="checkbox" id="bk-content-gallery"> Utiliser pour la galerie photo</label></div><div id="bk-extra-writing" hidden><label>Texte<textarea id="bk-content-text" rows="6"></textarea></label></div><button type="button" class="button button-primary" data-bk-content-extra="'+pid+'">Ajouter l’élément</button></div>');d.querySelectorAll('[data-bk-extra-kind]').forEach(btn=>btn.onclick=()=>{let kind=btn.dataset.bkExtraKind;d.querySelector('#bk-content-type').value=kind;d.querySelectorAll('[data-bk-extra-kind]').forEach(x=>x.setAttribute('aria-pressed',String(x===btn)));d.querySelector('#bk-extra-graphic').hidden=kind==='text';d.querySelector('#bk-extra-writing').hidden=kind!=='text';});}
 function contentDialog(pid,mode='scene'){physicalSelected=pid;if(mode==='extra'){extraContentDialog(pid);return;}let rows=parse(),p=physicalPage(pid);const placed=new Set(bookSpreads(rows).flatMap(g=>g.flatMap(page=>freeBlocks(page,rows).map(z=>blockScene(z,rows,g)?.k).filter(Boolean))));const next=rows.find(x=>!placed.has(x.k));let d=composeDialog((mode==='extra'?'Ajouter un élément':'Ajouter une scène')+' — Page '+(b.physical_pages.indexOf(p)+1),'<div class="bk-content-tabs" role="tablist" aria-label="Type de contenu"><button type="button" class="button" role="tab" id="bk-tab-scenes" aria-controls="bk-panel-scenes" aria-selected="true">1 – Les scènes</button><button type="button" class="button" role="tab" id="bk-tab-extra" aria-controls="bk-panel-extra" aria-selected="false">2 – Autre élément</button></div><div class="bk-compose-fields" id="bk-panel-scenes" role="tabpanel" aria-labelledby="bk-tab-scenes"><label>Scène de l’histoire<select id="bk-content-scene">'+(!next?'<option value="" selected>Choisir une scène déjà placée</option>':'')+rows.map(x=>'<option value="'+x.k+'" '+(x.k===next?.k?'selected':'')+'>'+esc(titleFor(x))+' — '+esc('Illustration '+(placementsOf(x.k,'art').join(', ')||'non ajoutée')+' / Texte '+(placementsOf(x.k,'text').join(', ')||'non ajouté'))+'</option>').join('')+'</select></label><p class="bk-muted">Prochaine scène : '+esc(next?titleFor(next):'Toutes les scènes sont déjà placées — sélection manuelle possible')+'</p><input type="hidden" id="bk-extra-layout" value="mixed">'+layoutCards('new','mixed')+'<button type="button" class="button button-primary" data-bk-content-confirm="'+pid+'">Ajouter au livre</button></div><div class="bk-compose-fields" id="bk-panel-extra" role="tabpanel" aria-labelledby="bk-tab-extra" hidden><label>Type<select id="bk-content-type"><option value="new">Illustration ou décoration</option><option value="existing">Illustration existante</option><option value="text">Texte libre</option></select></label><label>Illustration existante<select id="bk-content-existing">'+orderedPages(rows).flatMap(x=>elements(x.k)).map(id=>'<option value="'+id+'">'+esc(elementTitle(id))+'</option>').join('')+'</select></label><label>Nom<input type="text" id="bk-content-name"></label><label>Texte libre<textarea id="bk-content-text"></textarea></label><button type="button" class="button" data-bk-content-extra="'+pid+'">Ajouter l’élément</button></div>');d.querySelectorAll('[data-bk-layout-choice]').forEach(el=>{if(!['single','mixed','separate','reverse','panorama','text'].includes(el.dataset.bkLayoutChoice))el.remove();});d.querySelector('.bk-content-tabs')?.remove();const scenePanel=d.querySelector('#bk-panel-scenes'),extraPanel=d.querySelector('#bk-panel-extra');if(mode==='extra'){scenePanel.remove();extraPanel.hidden=false;extraPanel.removeAttribute('role');extraPanel.removeAttribute('aria-labelledby');let type=extraPanel.querySelector('#bk-content-type');function fields(){extraPanel.querySelector('#bk-content-existing').closest('label').hidden=type.value!=='existing';extraPanel.querySelector('#bk-content-name').closest('label').hidden=type.value!=='text';extraPanel.querySelector('#bk-content-text').closest('label').hidden=type.value!=='text';}type.addEventListener('change',fields);fields();}else{extraPanel.remove();scenePanel.removeAttribute('role');scenePanel.removeAttribute('aria-labelledby');}}
 function newPage(){composeDialog('Ajouter au livre','<div class="bk-compose-fields"><label>Type<select id="bk-insert-scene"><option value="">Page hors scène</option>'+parse().map(x=>'<option value="'+x.k+'">'+esc(titleFor(x))+'</option>').join('')+'</select></label><label>Nom (page hors scène)<input type="text" id="bk-extra-name"></label><label>Composition</label><input type="hidden" id="bk-extra-layout" value="single">'+layoutCards('new','single')+'<label>Emplacement<select id="bk-extra-position"><option value="before">Avant la double page sélectionnée</option><option value="here" selected>Après la double page sélectionnée</option><option value="after">Après l’histoire</option><option value="left">Sur la page gauche existante</option><option value="right">Sur la page droite existante</option></select></label><button type="button" class="button button-primary" data-bk-confirm-page>Ajouter la page</button></div>');}
 function setLayout(k,l){let o=item(k);o.layout=l;o.format=['separate','reverse','panorama','pattern_double','blank_double'].includes(l)?2:1;o.kind=({text:'text',blank:'blank',blank_double:'blank',pattern:'motif',pattern_double:'motif',mixed:'mixed'}[l]||'drawing');}
 function viewer(){let groups=bookSpreads(parse());let idx=0,busy=false,d=composeDialog('Visionneuse — aperçu du livre','<div class="bk-view-stage"></div><div class="draft-pub-heading"><button type="button" class="button bk-view-prev">‹ Précédent</button><span class="bk-view-count"></span><button type="button" class="button bk-view-next">Suivant ›</button></div>');d.classList.add('bk-view-dialog');const stage=d.querySelector('.bk-view-stage'),prev=d.querySelector('.bk-view-prev'),next=d.querySelector('.bk-view-next');function show(){stage.innerHTML='<div class="bk-view-spread'+panoramaClass(groups[idx])+'">'+groups[idx].map(p=>paper(p,true)).join('')+'</div>';d.querySelector('.bk-view-count').textContent=spreadLabel(groups[idx])+(spreadTitle(groups[idx])?' · '+spreadTitle(groups[idx]):'');prev.disabled=idx===0;next.disabled=idx===groups.length-1;}function turn(dir){if(busy||idx+dir<0||idx+dir>=groups.length)return;let old=groups[idx],leaf=document.createElement('div');leaf.className='bk-view-leaf '+(dir<0?'back':'');leaf.innerHTML=paper(dir>0?old.at(-1):old[0],true);idx+=dir;show();if(matchMedia('(prefers-reduced-motion: reduce)').matches)return;busy=true;stage.firstChild.append(leaf);leaf.animate([{transform:'rotateY(0deg)'},{transform:'rotateY('+(dir>0?-180:180)+'deg)'}],{duration:650,easing:'ease-in-out'}).finished.catch(()=>{}).finally(()=>{leaf.remove();busy=false;});}prev.onclick=()=>turn(-1);next.onclick=()=>turn(1);stage.onclick=e=>turn(e.clientX<stage.getBoundingClientRect().left+stage.clientWidth/2?-1:1);d.onkeydown=e=>{if(e.key==='ArrowRight')turn(1);if(e.key==='ArrowLeft')turn(-1);};d.bkRefresh=()=>{if(!busy&&d.classList.contains('bk-view-dialog'))show();};show();}
 root.addEventListener('toggle',e=>{let ds=e.target.dataset;if(ds.bkElementSteps)e.target.open?openElementSteps.add(ds.bkElementSteps):openElementSteps.delete(ds.bkElementSteps);if(ds.bkComposition!==undefined){let k=[...opened][0];e.target.open?openPageSettings.add(k):openPageSettings.delete(k);}},true);
 let decoDrag=null;
 root.addEventListener('pointerdown',e=>{const el=e.target.closest('.bk-compose-deco.editable');if(!el||e.button!==0)return;const page=el.closest('.bk-compose-paper'),r=page.getBoundingClientRect(),er=el.getBoundingClientRect();decoDrag={el,page,id:el.dataset.bkDeco,part:page.dataset.bkPaperPart,pointer:e.pointerId,dx:e.clientX-er.left,dy:e.clientY-er.top,x:parseFloat(el.style.left),y:parseFloat(el.style.top),size:parseFloat(el.style.width)||18,startSize:parseFloat(el.style.width)||18,startX:e.clientX,startY:e.clientY,resize:!!e.target.closest('.bk-deco-resize')};el.setPointerCapture(e.pointerId);el.classList.add('moving');if(decoDrag.resize)el.classList.add('resizing');e.preventDefault();});
 root.addEventListener('pointermove',e=>{let d=decoDrag;if(!d||e.pointerId!==d.pointer)return;const r=d.page.getBoundingClientRect(),er=d.el.getBoundingClientRect();if(d.resize){const delta=((e.clientX-d.startX)/r.width+(e.clientY-d.startY)/r.height)*50;d.size=Math.max(3,Math.min(100-d.x,100-d.y,d.startSize+delta));d.el.style.width=d.size+'%';d.el.style.height=d.size+'%';return;}d.x=Math.max(0,Math.min(100*(r.width-er.width)/r.width,100*(e.clientX-r.left-d.dx)/r.width));d.y=Math.max(0,Math.min(100*(r.height-er.height)/r.height,100*(e.clientY-r.top-d.dy)/r.height));d.el.style.left=d.x+'%';d.el.style.top=d.y+'%';});
 function finishDeco(e){let d=decoDrag;if(!d||e.pointerId!==d.pointer)return;decoDrag=null;d.el.classList.remove('moving','resizing');let o=item(d.id);o.deco_positions??={};o.deco_positions[d.part]={x:Math.round(d.x*100)/100,y:Math.round(d.y*100)/100,size:Math.round(d.size*100)/100};sync();render();}
 root.addEventListener('pointerup',finishDeco);root.addEventListener('pointercancel',finishDeco);
 const fittedText=new WeakMap();
 function fitBookText(el){const block=el.parentElement,page=el.closest('.bk-free-paper');if(!block||!page||!block.clientWidth||!page.clientWidth)return;const nominal=page.clientWidth*0.019,min=Math.min(nominal,Math.max(7,page.clientWidth*0.014));let low=min,high=nominal;const size=v=>el.style.setProperty('--bk-copy-size',v+'px');size(high);const cs=getComputedStyle(block),availableH=Math.max(0,block.clientHeight-parseFloat(cs.paddingTop)-parseFloat(cs.paddingBottom)),availableW=block.clientWidth-parseFloat(cs.paddingLeft)-parseFloat(cs.paddingRight);const fits=()=>Math.max(el.scrollHeight,el.offsetHeight)<=availableH+1&&el.scrollWidth<=availableW+1;if(!fits()){size(low);if(fits()){for(let i=0;i<15;i++){let mid=(low+high)/2;size(mid);if(fits())low=mid;else high=mid;}size(low);}}el.toggleAttribute('data-bk-overflow',!fits());block.style.setProperty('--bk-text-half',(el.offsetHeight/2)+'px');}
 const textResize=new ResizeObserver(entries=>{for(const entry of entries){const el=entry.target.querySelector(':scope > .bk-free-copy');if(el)fitBookText(el);}});
 function refreshBookText(){form.querySelectorAll('.bk-free-copy').forEach(el=>{const block=el.parentElement;if(!fittedText.has(block)){fittedText.set(block,true);textResize.observe(block);}fitBookText(el);});}
 const textChanges=new MutationObserver(records=>{for(const record of records){for(const node of record.removedNodes){if(node.nodeType!==1)continue;if(fittedText.has(node))textResize.unobserve(node);node.querySelectorAll('.bk-free-block.text').forEach(block=>textResize.unobserve(block));}}refreshBookText();});
 textChanges.observe(form,{childList:true,subtree:true,characterData:true});
 document.fonts?.ready.then(refreshBookText);
 let freeDrag=null;
 root.addEventListener('pointerdown',e=>{let el=e.target.closest('.bk-free-block.editable');if(!el||e.button!==0||e.target.closest('.bk-free-settings,.bk-art-visibility'))return;selectLayer(el.dataset.bkUid);let page=el.closest('.bk-free-paper'),r=page.getBoundingClientRect();freeDrag={el,page,id:el.dataset.bkFreeId,slot:el.dataset.bkFreeSlot,uid:el.dataset.bkUid,sx:e.clientX,sy:e.clientY,x:parseFloat(el.style.left),y:parseFloat(el.style.top),w:parseFloat(el.style.width),h:parseFloat(el.style.height),resize:!!e.target.closest('.bk-free-handle'),heightOnly:!!e.target.closest('.bk-height-handle'),pointer:e.pointerId,round:el.classList.contains('round')};if(el.classList.contains('pan')){const pair=panoramaPairs(selectedSpread(parse())).find(pair=>pair.some(z=>z.uid===freeDrag.uid));if(pair)freeDrag.panPair=pair.map(z=>z.uid);}el.setPointerCapture(e.pointerId);e.preventDefault();});
 root.addEventListener('pointermove',e=>{let d=freeDrag;if(!d||d.pointer!==e.pointerId)return;let r=d.page.getBoundingClientRect(),dx=(e.clientX-d.sx)*100/r.width,dy=(e.clientY-d.sy)*100/r.height;if(d.panPair){const h=d.resize?Math.max(3,Math.min(100-d.y,d.h+dy)):d.h,y=d.resize?d.y:Math.max(0,Math.min(100-h,d.y+dy));root.querySelectorAll('.bk-open-preview [data-bk-uid]').forEach(el=>{if(d.panPair.includes(el.dataset.bkUid)){el.style.left='0%';el.style.width='100%';el.style.top=y+'%';el.style.height=h+'%';}});return;}if(d.resize&&d.heightOnly){d.el.style.height=Math.max(3,Math.min(100-d.y,d.h+dy))+'%';return;}if(d.resize){let w=Math.max(3,Math.min(100-d.x,d.w+dx)),h=d.slot==='text'?Math.max(3,Math.min(100-d.y,d.h+dy)):w*d.h/d.w;if(h>100-d.y){h=100-d.y;if(d.slot!=='text')w=h*d.w/d.h;}d.el.style.width=w+'%';d.el.style.height=h+'%';}else{if(d.slot==='text'&&!d.textCompacted&&!d.el.querySelector('.bk-free-copy[data-bk-overflow]')&&Math.abs(e.clientX-d.sx)+Math.abs(e.clientY-d.sy)>=2){const copy=d.el.querySelector('.bk-free-copy'),cs=getComputedStyle(d.el);if(copy&&r.height){const actual=Math.max(3,Math.min(d.h,(copy.offsetHeight+parseFloat(cs.paddingTop)+parseFloat(cs.paddingBottom)+2)*100/r.height));d.y+=(d.h-actual)/2;d.h=actual;d.el.style.height=actual+'%';}d.textCompacted=true;}d.el.style.left=Math.max(0,Math.min(100-d.w,d.x+dx))+'%';d.el.style.top=Math.max(0,Math.min(100-d.h,d.y+dy))+'%';}});
 function finishFree(e){let d=freeDrag;if(!d||d.pointer!==e.pointerId)return;freeDrag=null;let target=d.page,w=parseFloat(d.el.style.width),h=parseFloat(d.el.style.height),x=parseFloat(d.el.style.left),y=parseFloat(d.el.style.top);if(d.panPair){if(e.type==='pointercancel'){render();return;}if(Math.abs(e.clientX-d.sx)+Math.abs(e.clientY-d.sy)<2)return;for(const p of b.physical_pages)for(const z of p.blocks)if(d.panPair.includes(z.uid))Object.assign(z,{x:0,w:100,y,h});sync();render();return;}if(!d.resize&&e.type==='pointerup'){let other=[...root.querySelectorAll('.bk-open-preview .bk-free-paper')].find(p=>{let r=p.getBoundingClientRect();return e.clientX>=r.left&&e.clientX<=r.right&&e.clientY>=r.top&&e.clientY<=r.bottom;});if(other&&other!==target){target=other;let r=other.getBoundingClientRect();x=Math.max(0,Math.min(100-w,(e.clientX-r.left)*100/r.width-w/2));y=Math.max(0,Math.min(100-h,(e.clientY-r.top)*100/r.height-h/2));}}if(Math.abs(e.clientX-d.sx)+Math.abs(e.clientY-d.sy)<2)return;let from=physicalPage(d.page.dataset.bkPageRef),dest=physicalPage(target.dataset.bkPageRef),z=from?.blocks.find(z=>z.uid===d.uid);if(z&&dest){Object.assign(z,{x,y,w,h,round:d.round});if(dest!==from){from.blocks=from.blocks.filter(v=>v!==z);dest.blocks.push(z);}physicalSelected=dest.id;sync();render();}}
 root.addEventListener('pointerup',finishFree);root.addEventListener('pointercancel',finishFree);
 root.addEventListener('click',e=>{const row=e.target.closest('[data-bk-layer]');if(row&&!e.target.closest('button,input,select,label,textarea,a'))selectLayer(row.dataset.bkLayer);});
 root.addEventListener('keydown',e=>{const row=e.target.closest('[data-bk-layer]');if(!row||e.target!==row)return;if(e.key==='Enter'||e.key===' '){e.preventDefault();selectLayer(row.dataset.bkLayer);}});
 function clearLayerDrag(){dragLayer=null;root.querySelectorAll('.bk-layer-dragging,.bk-layer-drop-top,.bk-layer-drop-bottom').forEach(el=>el.classList.remove('bk-layer-dragging','bk-layer-drop-top','bk-layer-drop-bottom'));}
 root.addEventListener('dragstart',e=>{const row=e.target.closest('[data-bk-layer]');if(!row)return;if(e.target.closest('button,input,select,label')){e.preventDefault();return;}dragLayer={uid:row.dataset.bkLayer,page:row.dataset.bkLayerPage};selectLayer(dragLayer.uid);row.classList.add('bk-layer-dragging');e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain',dragLayer.uid);});
 root.addEventListener('dragover',e=>{const row=e.target.closest('[data-bk-layer]');if(!dragLayer||!row||row.dataset.bkLayerPage!==dragLayer.page||row.dataset.bkLayer===dragLayer.uid)return;e.preventDefault();root.querySelectorAll('.bk-layer-drop-top,.bk-layer-drop-bottom').forEach(el=>el.classList.remove('bk-layer-drop-top','bk-layer-drop-bottom'));const rect=row.getBoundingClientRect();row.classList.add(e.clientY<rect.top+rect.height/2?'bk-layer-drop-top':'bk-layer-drop-bottom');});
 root.addEventListener('drop',e=>{const row=e.target.closest('[data-bk-layer]');if(!dragLayer||!row||row.dataset.bkLayerPage!==dragLayer.page||row.dataset.bkLayer===dragLayer.uid)return;e.preventDefault();const p=physicalPage(dragLayer.page),order=layers({physical:p}).slice().reverse(),from=order.findIndex(z=>z.uid===dragLayer.uid);if(from<0){clearLayerDrag();return;}const moving=order.splice(from,1)[0],to=order.findIndex(z=>z.uid===row.dataset.bkLayer),rect=row.getBoundingClientRect();if(to<0){clearLayerDrag();return;}order.splice(to+(e.clientY>=rect.top+rect.height/2?1:0),0,moving);p.blocks=order.reverse();p.layer_order=true;clearLayerDrag();sync();render();});
 root.addEventListener('dragend',clearLayerDrag);
 root.addEventListener('dragstart',e=>{let el=e.target.closest('[data-bk-drag]');if(!el)return;dragged=el.dataset.bkDrag;e.dataTransfer.setData('text/plain',dragged);e.dataTransfer.effectAllowed='move';el.classList.add('dragging');});
 root.addEventListener('dragover',e=>{let el=e.target.closest('[data-bk-drag]');if(dragged&&el&&el.dataset.bkDrag!==dragged){e.preventDefault();el.classList.add('drop-target');}});
 root.addEventListener('dragleave',e=>e.target.closest('[data-bk-drag]')?.classList.remove('drop-target'));
 root.addEventListener('dragend',()=>{dragged=null;root.querySelectorAll('.dragging,.drop-target').forEach(el=>el.classList.remove('dragging','drop-target'));});
 root.addEventListener('drop',e=>{let el=e.target.closest('[data-bk-drag]');if(!el||!dragged)return;e.preventDefault();let order=b.physical_pages,ids=dragged.split(','),destIds=el.dataset.bkDrag.split(','),moving=order.filter(p=>ids.includes(p.id)),dest=order.filter(p=>destIds.includes(p.id));if(moving.length&&dest.length&&moving.every(p=>!['front','back'].includes(p.id))&&dest.every(p=>!['front','back'].includes(p.id))&&!ids.some(id=>destIds.includes(id))){let down=order.indexOf(moving[0])<order.indexOf(dest[0]);let remaining=order.filter(p=>!ids.includes(p.id));let at=remaining.indexOf(dest[0])+(down?dest.length:0);remaining.splice(at,0,...moving);b.physical_pages=remaining;physicalSelected=moving[0].id;sync();render();}dragged=null;});
 function fileList(kind,label){let selected=kind==='pdfs'?'pdf':'audio';return '<div class="bk-card"><h3>'+label+'</h3><button type="button" class="button" data-bk-import="'+kind+'">+ Importer un fichier</button>'+b[kind].map(id=>{let a=assets[id]||{};return '<div class="bk-card"><strong>'+esc(a.title||('Fichier '+id))+'</strong> '+(a.url?'<a href="'+esc(a.url)+'" target="_blank" rel="noopener">'+(kind==='pdfs'?'Voir le PDF':'Ouvrir le fichier')+'</a>':'')+(kind==='audios'&&a.url?'<audio controls preload="none" src="'+esc(a.url)+'"></audio>':'')+'<label><input type="checkbox" data-bk-valid="'+selected+':'+id+'" '+(Number(b[selected])===Number(id)?'checked':'')+'> Version validée</label><button type="button" class="button" data-bk-delete="'+kind+':'+id+'">Retirer</button></div>';}).join('')+'</div>';}
 function bookPointsPreview(){return '<div class="bk-points-paper"><span class="bk-points-pin" aria-hidden="true">📌</span><div class="bk-points-heading"><strong>Dans ce livre...</strong><span aria-hidden="true">♡</span></div><div class="bk-points-list">'+b.points.filter(p=>String(p).trim()).map(p=>'<div><span aria-hidden="true">✓</span><span>'+esc(p)+'</span></div>').join('')+'</div></div>';}
 function refreshBookPointsPreview(){const preview=root.querySelector('.bk-points-preview');if(preview)preview.innerHTML=bookPointsPreview();}

 function publicationFile(id,label,kind,target){const a=assets[id]||{},valid=Number(id)>0&&b.steps[kind]==='validated',filename=a.filename||a.title||(valid?'Fichier '+id:'Aucune version validée');return '<div class="draft-pub-content-item"><span class="draft-pub-tile dashicons dashicons-'+(kind==='audio'?'format-audio':'media-document')+'"></span><div class="draft-pub-content-copy"><strong>'+esc(label)+'</strong><small class="'+(valid?'':'bk-print-multiple is-warn')+'">'+esc(filename)+'</small>'+(valid?'<span class="draft-pub-linked">✓ Version sélectionnée</span>':'<small class="bk-print-multiple is-warn">✕ Version non validée</small>')+(kind==='audio'&&a.url?'<audio controls preload="none" style="max-width:100%" src="'+esc(a.url)+'"></audio>':'')+'</div>'+(a.url&&kind==='pdf'?'<button type="button" class="button" data-bk-pdf-preview="'+id+'">Aperçu visionneuse</button>':'')+'<button type="button" class="button" data-bk-goto="'+target+'">Modifier</button></div>';}
 function bookLinkedPublication(rows){const placed=new Set(bookSpreads(rows).flatMap(g=>g.flatMap(p=>freeBlocks(p,rows).filter(z=>z.slot!=='text').map(z=>z.id))));const keys=Object.keys(b.items).filter(k=>k!=='front'&&placed.has(k)&&item(k).activity&&!item(k).outside&&!['text','blank'].includes(item(k).kind));const gallery=Object.keys(b.items).filter(k=>item(k).gallery&&!['text','blank'].includes(item(k).kind));const ready=(k,photo=false)=>!!item(k).image&&(photo||!!item(k).line)&&(photo?['ai','line','flat','shade','final']:['ai','line','flat','shade','final','coloring']).every(step=>item(k).steps[step]==='validated');const name=k=>elementTitle(k);function group(title,ids,photo){const selected=ids.filter(k=>b.plans[(photo?'gallery-':'')+k]?.mode==='with_book');return '<div class="draft-pub-card"><div class="draft-pub-heading"><h3>'+title+'</h3><button type="button" class="button" data-bk-associate="'+(photo?'gallery':'activity')+'">Associer '+(photo?'une illustration':'une activité')+'</button></div><p class="bk-muted">'+selected.length+' associé(s) · '+selected.filter(k=>!ready(k,photo)).length+' en préparation</p>'+selected.map(k=>'<div class="draft-pub-content-item"><span class="draft-pub-tile dashicons dashicons-'+(photo?'format-image':'art')+'"></span><div class="draft-pub-content-copy"><strong>'+esc(name(k))+'</strong><small class="'+(ready(k,photo)?'bk-print-multiple is-ok':'bk-print-multiple is-warn')+'">'+(ready(k,photo)?'Prêt à publier':'En préparation · ne sera pas publié')+'</small></div><button type="button" class="button" data-bk-disassociate="'+(photo?'gallery-':'')+esc(k)+'">Dissocier</button></div>').join('')+'</div>';}const front=item('front');return '<div class="draft-pub-card"><h3>4 - Activités</h3><h4>Activité par défaut</h4><div class="draft-pub-content-item"><span class="draft-pub-tile dashicons dashicons-art"></span><div class="draft-pub-content-copy"><strong>Coloriage de la couverture</strong><small class="bk-print-multiple '+(front.image&&front.line?'is-ok':'is-warn')+'">'+(front.image&&front.line?'Publication obligatoire avec le livre':'Pièce manquante · publication bloquée')+'</small></div></div></div>'+group('5 - Activités supplémentaires',keys,false)+group('6 - Illustrations de la galerie',gallery,true);}
 function bookAssociateDialog(photo){const rows=parse(),placed=new Set(bookSpreads(rows).flatMap(g=>g.flatMap(p=>freeBlocks(p,rows).filter(z=>z.slot!=='text').map(z=>z.id))));const keys=Object.keys(b.items).filter(k=>!['text','blank'].includes(item(k).kind)&&(photo?item(k).gallery:k!=='front'&&placed.has(k)&&item(k).activity&&!item(k).outside));const prefix=photo?'gallery-':'';let d=composeDialog(photo?'Associer une illustration':'Associer une activité','<div class="bk-compose-fields">'+(keys.map(k=>'<label><input type="checkbox" data-bk-association-key="'+esc(prefix+k)+'" '+(b.plans[prefix+k]?.mode==='with_book'?'checked':'')+'> '+esc(elementTitle(k))+' <small>— '+(item(k).image&&(photo||item(k).line)?'Fichiers disponibles':'En préparation')+'</small></label>').join('')||'<p>Aucun élément disponible.</p>')+'<button type="button" class="button button-primary" data-bk-association-save>Enregistrer</button></div>');}
 function bookPublicInfo(){const title=document.getElementById('cel-draft-title')?.value||form.elements.namedItem('title')?.value||'',summary=form.querySelector('#draft-common-summary')?.value||'',classification=form.querySelector('#cel-book-writing .draft-writing-tags')?.innerHTML||'',front=item('front'),coverId=[front.image,front.reference,front.line].find(id=>assets[id]?.url)||0,a=assets[coverId]||{},pdfAsset=assets[b.pdf]||{},thumb=a.sizes?.medium?.url||a.url||pdfAsset.sizes?.large?.url||pdfAsset.sizes?.medium?.url||pdfAsset.sizes?.thumbnail?.url;
 return '<section class="draft-pub-card"><div class="draft-pub-heading"><h3>1 - Contenu du livre</h3><span class="draft-pub-linked">↔ Lié à l’histoire</span></div><label>Titre public<input class="draft-pub-title-preview" readonly value="'+esc(title)+'"></label><label>Résumé affiché sur le site</label><div class="draft-pub-summary-preview" style="white-space:pre-wrap;overflow-wrap:anywhere">'+esc(summary||'Non renseigné')+'</div><div class="draft-pub-content-item draft-pub-classification-box"><div class="draft-pub-classification-head"><strong>Classement de l’histoire</strong><span class="draft-pub-linked">✓ Lié</span></div><div class="draft-pub-tax-chips">'+classification+'</div></div><button type="button" class="button" data-bk-goto="text">Modifier les informations</button></section><section class="draft-pub-card"><h3>2 - Présentation du livre sur le site</h3><div class="draft-pub-content-item">'+(thumb?'<button type="button" class="button" data-bk-preview="'+(coverId||b.pdf)+'" title="Agrandir la couverture" style="padding:0;height:auto"><img src="'+esc(thumb)+'" alt="Première de couverture" style="display:block;width:85px;height:85px;object-fit:contain"></button>':'<span class="draft-pub-tile dashicons dashicons-format-image"></span>')+'<div class="draft-pub-content-copy"><strong>Première de couverture</strong><small>'+esc(front.image?'Illustration finale sélectionnée':coverId===front.reference&&coverId?'Couverture de référence · provisoire':coverId?'Tracé noir · provisoire':thumb?'Couverture du PDF · provisoire':'Illustration finale à ajouter')+'</small></div><button type="button" class="button" data-bk-goto="artwork">Modifier</button></div><div class="draft-pub-content-item"><div class="draft-pub-content-copy"><strong>Nombre de pages</strong><small>'+esc(b.pages||b.detected||'Non renseigné')+'</small></div><button type="button" class="button" data-bk-goto="final">Modifier</button></div><div class="bk-points-preview">'+bookPointsPreview()+'</div><button type="button" class="button" data-bk-goto="final">Modifier « Dans ce livre… »</button></section><section class="draft-pub-card"><h3>3 - Lecture et écoute</h3>'+publicationFile(b.pdf,'PDF de la visionneuse','pdf','final')+publicationFile(b.audio,'Résumé audio','audio','final')+'</section>';}
 let recapShowAll=false;
 function fabricationRecap(rows){const openRecap=new Set([...root.querySelectorAll('.bk-recap-item[open]')].map(e=>e.dataset.recapKey));const all=orderedPages(rows),groups=bookSpreads(rows),pages=groups.flat(),entries=[],seen=new Set();function add(id,labels,title,slot){const key=id+':'+slot;if(seen.has(key)||!Object.keys(labels).length)return;seen.add(key);const placed=pages.filter(p=>(p.physical?.blocks||[]).some(z=>z.id===id&&(slot==='scene-text'?z.slot==='text':item(id).kind==='text'?z.slot==='text':z.slot!=='text'))),states=item(id).steps,keys=Object.keys(labels),done=keys.filter(k=>states[k]==='validated').length;const generic=v=>!v||['Page ajoutée','Titre à définir','Élément graphique'].includes(String(v).trim());const actual=String(item(id).asset_title||'').trim();const group=groups.find(g=>g.some(p=>placed.some(q=>q.k===p.k)));const spreadTitle=String(group?.[0]?.physical?.spread_title||'').trim();const block=group?.flatMap(p=>p.physical.blocks).find(z=>z.id===id&&(slot==='scene-text'?z.slot==='text':z.slot!=='text'));const blockTitle=block?blockName(block,rows,group):'';if(slot!=='scene-text'){if(!generic(actual))title=actual;else if(generic(title)){title=!generic(blockTitle)?blockTitle:spreadTitle|| (placed.length?'Élément · Page '+placed[0].pageNo:elementTitle(id));}}entries.push({id,title,labels,slot,placed,done,total:keys.length,masked:slot!=='scene-text'&&!!item(id).outside});}for(const x of all){for(const id of elements(x.k)){add(id,tasks(id),id===x.k&&x.number?titleFor(x):elementTitle(id),'asset');}if(x.number)add(x.k,sceneWriting,'Texte · '+titleFor(x),'scene-text');}
 const t=totals(all,false,true),placedScenes=new Set(groups.flatMap(g=>spreadScenes(g,rows).map(x=>x.k))),missingScenes=rows.filter(x=>!placedScenes.has(x.k)),missingText=rows.filter(x=>!pages.some(p=>freeBlocks(p,rows).some(z=>z.id===x.k&&z.slot==='text'))),unplaced=entries.filter(x=>!x.masked&&!x.placed.length),n=b.physical_pages.length,valid=n>0&&n%4===0,pending=entries.filter(x=>!x.masked&&(x.done<x.total||!x.placed.length)),ordered=[...entries].sort((a,c)=>(a.placed[0]?.pageNo||9999)-(c.placed[0]?.pageNo||9999));const metric=(label,value)=>'<div class="bk-summary-metric"><small>'+esc(label)+'</small><strong>'+esc(value)+'</strong></div>';const issue=(label,ok)=>'<div class="bk-recap-check"><span class="bk-print-multiple '+(ok?'is-ok':'is-warn')+'">'+(ok?'✓':'✕')+'</span><span>'+esc(label)+'</span></div>';
 return '<div class="bk-white-panel bk-recap"><div class="draft-pub-heading"><h3>Contrôle avant le rendu final</h3><strong>'+t.done+' / '+t.count+' étapes validées</strong></div>'+progressSummary()+'<div class="bk-summary-grid">'+metric('À vérifier',t.review)+metric('Autres étapes restantes',t.count-t.done-t.review)+metric('Éléments à contrôler',pending.length)+metric('Pages du livre',n)+'</div><div class="bk-recap-checks">'+issue(valid?n+' pages : multiple de 4':n+' pages : il manque '+(4-n%4)+' page(s) pour l’impression',valid)+issue(missingScenes.length?missingScenes.length+' scène(s) non placée(s)':'Toutes les scènes sont placées',!missingScenes.length)+issue(missingText.length?missingText.length+' texte(s) de scène non placé(s)':'Tous les textes des scènes sont placés',!missingText.length)+issue(unplaced.length?unplaced.length+' élément(s) de travail non placé(s)':'Tous les éléments de travail sont placés',!unplaced.length)+'</div><div class="draft-pub-heading"><h3>Liste de contrôle de fabrication</h3><label><input type="checkbox" data-bk-recap-all '+(recapShowAll?'checked':'')+'> Afficher aussi les éléments terminés</label></div><div class="bk-recap-list">'+(recapCards(ordered)||'<p class="bk-print-multiple is-ok">✓ Toutes les étapes de fabrication sont validées.</p>')+'</div><button type="button" class="button button-primary" data-bk-goto="final">Passer au rendu final</button></div>';
 function recapCards(ordered){const buckets=new Map();for(const x of ordered){const page=x.placed[0],spread=page?groups.find(s=>s.some(p=>p.k===page.k)):null,key=spread?spread[0].k:'unplaced';if(!buckets.has(key))buckets.set(key,{page:spread?.[0],spread,entries:[]});buckets.get(key).entries.push(x);}return [...buckets.values()].sort((a,c)=>(a.page?.pageNo||9999)-(c.page?.pageNo||9999)).filter(g=>recapShowAll||g.entries.some(x=>x.masked||x.done<x.total||!x.placed.length)).map(g=>{const done=g.entries.reduce((n,x)=>n+(x.masked?0:x.done),0),total=g.entries.reduce((n,x)=>n+(x.masked?0:x.total),0),ok=!!g.page&&done===total;const pageNumbers=[...new Set(g.entries.flatMap(x=>x.placed.map(p=>p.pageNo)))].sort((a,b)=>a-b);return '<article class="bk-recap-item bk-recap-readonly"><header><strong>'+esc(g.spread?spreadLabel(g.spread):'Non placé dans le livre')+'</strong><span class="bk-print-multiple '+(ok?'is-ok':'is-warn')+'">'+done+' / '+total+'</span></header><div class="bk-recap-body">'+g.entries.map(x=>{const a=item(x.id),steps=Object.entries(x.labels);return '<section class="bk-recap-check-group"><strong>'+esc(x.title)+'</strong>'+(x.placed.length?'<small class="bk-muted">Page(s) '+esc(x.placed.map(p=>p.pageNo).join(', '))+'</small>':'')+'<button type="button" class="button button-small" style="display:block;margin:6px 0" data-bk-recap-locate="'+esc(x.id)+'" data-bk-recap-slot="'+esc(x.slot)+'">Localiser l’élément</button>'+(x.masked?'<small class="bk-muted">Masqué dans le livre · hors des étapes obligatoires</small>':'')+steps.map(([k,label])=>{const state=a.steps[k]||'todo',valid=state==='validated';return '<div class="bk-recap-checkline '+(valid?'is-ok':state==='review'?'is-review':'is-warn')+'"><span aria-hidden="true">'+(valid?'✓':state==='review'?'◷':'✕')+'</span><span>'+esc(label)+'</span>'+(state==='review'?'<small>À vérifier</small>':'')+'</div>';}).join('')+'</section>';}).join('')+(g.page?'<button type="button" class="button" data-bk-recap-page="'+esc(g.page.k)+'">Ouvrir la double page</button>':'<button type="button" class="button" data-bk-goto="files">Aller à la fabrication</button>')+'</div></article>';}).join('');}
 function progressSummary(){return '<div class="bk-track"><i style="width:'+(t.count?Math.round(t.done/t.count*100):100)+'%"></i></div><p class="bk-muted">'+(t.done+t.review)+' étapes réalisées · '+t.done+' validées · '+(t.count-t.done)+' restent à valider</p>';}
 }
 function render(){printPageCheck();let rows=parse();if(section==='publish'&&!bookPublicationReady())b.steps.publish='todo';root.hidden=section==='text';const estimate=form.querySelector('[data-book-estimate]');if(estimate)estimate.hidden=section!=='files';const w=document.getElementById('cel-book-writing-steps');if(w)w.innerHTML='<div class="bk-card"><h3>Étapes d’adaptation du texte</h3>'+progress(b.steps,writing)+stepList(b.steps,writing,'global')+'</div>';
 if(section==='files'){let scroll=root.querySelector('.bk-compose-list')?.scrollTop||0,railScroll=root.querySelector('.bk-compose-strip')?.scrollTop??bookView.scroll??0;root.innerHTML=fabrication(rows);const refreshEstimate=()=>window.CelProjectEstimate?.update(estimate,bookEstimateEntries(parse()));if(window.CelProjectEstimate)refreshEstimate();else document.addEventListener('DOMContentLoaded',()=>{if(section==='files')refreshEstimate();},{once:true});let list=root.querySelector('.bk-compose-list'),strip=root.querySelector('.bk-compose-strip');if(list)list.scrollTop=scroll;if(strip)strip.scrollTop=railScroll;rememberBookView();}
 if(section==='recap')root.innerHTML=fabricationRecap(rows);
 if(section==='artwork')root.innerHTML=rail(rows);
 if(section==='final')root.innerHTML='<div class="bk-grid"><div>'+fileList('pdfs','Fichier PDF final du livre')+'<div class="bk-card"><label for="bk-page-total">Nombre de pages</label><input id="bk-page-total" type="number" min="1" step="1" data-bk-field="pages" value="'+esc(b.pages||b.detected||'')+'"><div data-bk-print-notice>'+printPageNotice()+'</div></div><div class="bk-card"><h3>Dans ce livre…</h3>'+b.points.map((p,i)=>'<div class="bk-step"><input type="text" data-bk-point="'+i+'" value="'+esc(p)+'"><button type="button" class="button" data-bk-point-remove="'+i+'">×</button></div>').join('')+'<button type="button" class="button" data-bk-add="point">+ Ajouter un élément</button><div class="bk-points-preview-label">Aperçu sur le site</div><div class="bk-points-preview">'+bookPointsPreview()+'</div></div>'+fileList('audios','Résumé audio du livre')+'</div><div class="bk-card bk-final-sticky"><h3>Étapes de finalisation</h3>'+progress(b.steps,finishing)+stepList(b.steps,finishing,'global')+'</div></div>';
 if(section==='publish')root.innerHTML='<div class="draft-publish-layout"><div class="draft-publish-main">'+bookPublicInfo()+bookLinkedPublication(rows)+'</div><div class="draft-publish-side"><div class="draft-pub-card"><h3>Étapes de mise en ligne</h3>'+progress(b.steps,publication)+stepList(b.steps,publication,'global')+'</div><div class="draft-pub-card"><h3>Publication du livre</h3>'+bookPublicationChecklist(rows)+'<label>Publication<select data-bk-field="mode" '+(!bookPublicationReady()?'disabled':'')+'><option value="now">Publier immédiatement</option><option value="schedule" '+(b.mode==='schedule'?'selected':'')+'>Programmer</option></select></label>'+(b.mode==='schedule'?'<label>Date et heure<input type="datetime-local" data-bk-field="date" value="'+esc(b.date||'')+'"></label>':'')+(bookTestMode()?'<p class="bk-muted">Livre de test : les contrôles restent visibles, mais ne bloquent pas la mise en ligne immédiate.</p><button type="submit" class="button button-primary" name="operation" value="publish_test_book">Publier / mettre à jour le livre test</button>':'<p class="bk-muted">La programmation est enregistrée en préparation. La publication effective du livre sera activée après vérification de cette version.</p>')+'</div></div></div>';
 }
 function refreshPreviewImages(){let rows=parse(),g=selectedSpread(rows),previewEl=root.querySelector('.bk-open-preview'),strip=root.querySelector('.bk-compose-strip');if(previewEl&&g.length&&!freeDrag)previewEl.outerHTML=preview(g[0]);if(strip){let top=strip.scrollTop,temp=document.createElement('div');temp.innerHTML=rail(rows);let fresh=temp.querySelector('.bk-compose-strip');if(fresh){strip.innerHTML=fresh.innerHTML;strip.scrollTop=top;}}}
 form.addEventListener('error',e=>{let img=e.target;if(img.matches?.('img[data-bk-fallback]')){let id=img.dataset.bkFallback,o=item(id),failed=img.src;let urls=[o.image,o.reference,o.line].map(id=>{let a=assets[id];return a?.sizes?.large?.url||a?.url||a?.sizes?.medium?.url||a?.sizes?.thumbnail?.url;}).filter(Boolean);let tried=(img.dataset.bkTried||'').split('|');tried.push(failed);let next=urls.find(u=>!tried.includes(u)&&u!==failed);if(next){img.dataset.bkTried=tried.join('|');img.src=next;}else img.outerHTML=abstractArt(id);}},true);
 function loadAsset(id){if(!id||assets[id]||!window.wp?.media)return;let a=wp.media.attachment(id);a.fetch().done(()=>{assets[id]=a.toJSON();if(section!=='text'){if(!root.contains(document.activeElement))render();else refreshPreviewImages();}let dialog=form.querySelector('.bk-view-dialog[open]');if(dialog&&typeof dialog.bkRefresh==='function')dialog.bkRefresh();});}
 Object.values(b.items).forEach(o=>['reference','line','image'].forEach(f=>loadAsset(o[f])));[...b.pdfs,...b.audios].forEach(loadAsset);
 async function countPdf(id){b.detected=0;if(!id)return;try{if(!window.pdfjsLib){await new Promise((ok,no)=>{let script=document.createElement('script');script.src='https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';script.onload=ok;script.onerror=no;document.head.append(script);});}let a=assets[id];if(!a){let obj=wp.media.attachment(id);await obj.fetch();a=assets[id]=obj.toJSON();}pdfjsLib.GlobalWorkerOptions.workerSrc='https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';let task=pdfjsLib.getDocument({url:a.url,isEvalSupported:false});let doc=await task.promise;if(Number(b.pdf)===Number(id)){b.detected=doc.numPages;b.pages=doc.numPages;sync();render();}await task.destroy();}catch(e){if(Number(b.pdf)===Number(id)){sync();render();}}}
 root.addEventListener('click',e=>{const tile=e.target.closest('[data-bk-rail-select]');if(!tile||e.target.closest('[data-bk-spread-copy],[data-bk-spread-delete]')||dragged)return;const id=tile.dataset.bkRailSelect;if(!physicalPage(id))return;e.preventDefault();e.stopPropagation();physicalSelected=id;selectedLayer='';rememberBookView();render();});
 form.addEventListener('click',e=>{let t=e.target.closest('button');if(!t)return;let ds=t.dataset;
 if(ds.bkSceneList!==undefined){const rows=parse();const dialog=composeDialog('Liste des scènes · '+rows.length,'<p class="bk-muted">Glisse les titres avec la poignée pour les décaler. Les numéros, textes et illustrations restent à leur place.</p><div class="bk-scene-list">'+(rows.map((x,i)=>'<label data-bk-title-row="'+i+'"><button type="button" class="bk-title-grip" draggable="true" aria-label="Déplacer le titre de la scène '+x.number+'" title="Glisser le titre ou utiliser les flèches haut et bas"><span class="dashicons dashicons-menu" aria-hidden="true"></span></button><span>Scène '+x.number+'</span><input type="text" data-bk-title="'+esc(x.k)+'" value="'+esc(item(x.k).title||'')+'" placeholder="Titre à définir" aria-label="Titre de la scène '+x.number+'"></label>').join('')||'<p class="bk-muted">Ajoute d’abord des débuts de scène dans le texte.</p>')+'</div><div class="bk-scene-list-footer"><button type="button" class="button button-primary" data-bk-dialog-close>Enregistrer et fermer</button></div>');const list=dialog.querySelector('.bk-scene-list');let dragged=null;const clearDrag=()=>{dragged=null;list.querySelectorAll('.bk-title-dragging,.bk-title-drop').forEach(el=>el.classList.remove('bk-title-dragging','bk-title-drop'));};function moveTitle(from,to){if(!Number.isInteger(from)||!Number.isInteger(to)||from===to||from<0||to<0||from>=rows.length||to>=rows.length)return;const titles=rows.map(x=>item(x.k).title||'');const moved=titles.splice(from,1)[0];titles.splice(to,0,moved);rows.forEach((x,i)=>{item(x.k).title=titles[i];list.querySelector('[data-bk-title-row="'+i+'"] input').value=titles[i];});sync();}list.addEventListener('dragstart',e=>{const grip=e.target.closest('.bk-title-grip');if(!grip)return;dragged=Number(grip.closest('[data-bk-title-row]').dataset.bkTitleRow);e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain',String(dragged));grip.closest('[data-bk-title-row]').classList.add('bk-title-dragging');});list.addEventListener('dragover',e=>{const row=e.target.closest('[data-bk-title-row]');if(dragged===null||!row)return;e.preventDefault();e.dataTransfer.dropEffect='move';list.querySelectorAll('.bk-title-drop').forEach(el=>el.classList.remove('bk-title-drop'));row.classList.add('bk-title-drop');});list.addEventListener('drop',e=>{const row=e.target.closest('[data-bk-title-row]');if(dragged===null||!row)return;e.preventDefault();moveTitle(dragged,Number(row.dataset.bkTitleRow));clearDrag();});list.addEventListener('dragend',clearDrag);list.addEventListener('keydown',e=>{const grip=e.target.closest('.bk-title-grip');if(!grip||!['ArrowUp','ArrowDown'].includes(e.key))return;e.preventDefault();const from=Number(grip.closest('[data-bk-title-row]').dataset.bkTitleRow),to=from+(e.key==='ArrowUp'?-1:1);if(to<0||to>=rows.length)return;moveTitle(from,to);list.querySelector('[data-bk-title-row="'+to+'"] .bk-title-grip')?.focus();});return;}
 if(ds.bkDialogClose!==undefined){let d=t.closest('dialog');d.close();d.classList.remove('bk-view-dialog');d.onkeydown=null;render();return;}
 if(ds.bkLayoutChoice){if(ds.bkLayoutTarget==='new'){const d=t.closest('dialog');d.querySelector('#bk-extra-layout').value=ds.bkLayoutChoice;d.querySelectorAll('[data-bk-layout-choice]').forEach(el=>el.setAttribute('aria-pressed',String(el===t)));}else{openPageSettings.add(ds.bkLayoutTarget);setLayout(ds.bkLayoutTarget,ds.bkLayoutChoice);sync();render();if(t.closest('dialog'))pageSettings(ds.bkLayoutTarget);}return;}
 if(ds.bkRecapLocate){const id=ds.bkRecapLocate,slot=ds.bkRecapSlot,rows=parse(),a=item(id),pages=bookSpreads(rows).flat(),isText=slot==='scene-text'||a.kind==='text',owner=id.split('-a')[0],matches=(z)=>z.id===id&&(isText?z.slot==='text':z.slot!=='text'),page=pages.find(p=>p.physical.blocks.some(matches)),related=pages.find(p=>p.physical.blocks.some(z=>z.id.split('-a')[0]===owner));const spread=related?bookSpreads(rows).find(g=>g.some(p=>p.k===related.k)):null,suggested=spread?.find(p=>!p.physical.blocks.length)||spread?.find(p=>p.k!==related.k&&!p.physical.blocks.some(z=>z.slot!=='text'))||related;if(page||related)physicalSelected=(page||related).k;openElementSteps.add(id);form.querySelector('.draft-subtab[data-section="files"]')?.click();if(page){const z=page.physical.blocks.find(matches);const btn=[...root.querySelectorAll('[data-bk-physical-settings]')].find(el=>el.dataset.bkPhysicalSettings===z.uid);if(btn){btn.scrollIntoView({block:'center'});btn.click();return;}}const labels=slot==='scene-text'?sceneWriting:tasks(id),title=slot==='scene-text'?'Texte · '+elementTitle(id):elementTitle(id);let d=composeDialog('Localiser — '+title,'<div class="bk-compose-fields"><p class="bk-muted">Cet élément existe dans les données du livre mais n’est pas placé sur une page.'+(related?' La scène associée se trouve sur la page '+related.pageNo+'. Page proposée : '+suggested.pageNo+'.':' Aucun emplacement associé retrouvé : choisis la page dans la liste.')+'</p><p><strong>Identifiant :</strong> '+esc(id)+'</p>'+(!isText?'<button type="button" class="button" data-bk-edit-asset="'+esc(id)+'">Voir les fichiers et réglages</button>':'')+progress(a.steps,labels)+stepList(a.steps,labels,id)+'<label>Placer cet élément sur une page<select data-bk-locate-target>'+pages.map(p=>'<option value="'+esc(p.k)+'" '+(p.k===(suggested?.k||physicalSelected)?'selected':'')+'>Page '+p.pageNo+' — '+esc(spreadLabel(bookSpreads(rows).find(g=>g.some(q=>q.k===p.k))))+(p.k===suggested?.k?' (proposée)':'')+'</option>').join('')+'</select></label><button type="button" class="button button-primary" data-bk-locate-place="'+esc(id)+'" data-bk-locate-slot="'+(isText?'text':'art')+'">Placer sur la page choisie</button><button type="button" class="button" data-bk-dialog-close>Fermer</button></div>');return;}
 if(ds.bkLocatePlace){const d=t.closest('dialog'),id=ds.bkLocatePlace,p=physicalPage(d?.querySelector('[data-bk-locate-target]')?.value),slot=ds.bkLocateSlot;if(!p||!b.items[id]||!['text','art'].includes(slot))return;if(b.physical_pages.some(q=>q.blocks.some(z=>z.id===id&&(slot==='text'?z.slot==='text':z.slot!=='text')))){alert('Cet élément est déjà placé.');return;}/* A hidden asset may retain a physical placement without appearing in the book. */if(p.blocks.length&&!confirm('Cette page contient déjà des éléments. Ajouter celui-ci sans retirer les autres ?'))return;const small=item(id).asset_type==='deco';addBlock(p,id,slot,slot==='text'||small?10:0,slot==='text'||small?10:0,slot==='text'?80:small?35:100,slot==='text'?80:small?35:100);physicalSelected=p.id;openElementSteps.add(id);d.close();sync();render();return;}
 if(ds.bkRecapPage){physicalSelected=ds.bkRecapPage;form.querySelector('.draft-subtab[data-section="files"]')?.click();return;}
 if(ds.bkAssociate){bookAssociateDialog(ds.bkAssociate==='gallery');return;}if(ds.bkDisassociate){b.plans[ds.bkDisassociate]={mode:'draft',date:''};sync();render();return;}if(ds.bkAssociationSave!==undefined){const d=t.closest('dialog');d.querySelectorAll('[data-bk-association-key]').forEach(x=>{b.plans[x.dataset.bkAssociationKey]={mode:x.checked?'with_book':'draft',date:''};});d.close();sync();render();return;}
 if(ds.bkPdfPreview){const a=assets[ds.bkPdfPreview];if(a?.url)composeDialog('Aperçu du PDF','<iframe title="Visionneuse PDF" style="width:min(85vw,1000px);height:75vh;border:0" src="'+esc(a.url)+'"></iframe>');return;}
 if(ds.bkPhysicalSelect){physicalSelected=ds.bkPhysicalSelect;rememberBookView();render();return;}

 if(ds.bkSpreadCopy||ds.bkSpreadDelete){const ids=(ds.bkSpreadCopy||ds.bkSpreadDelete).split(','),pages=ids.map(physicalPage),idx=b.physical_pages.indexOf(pages[0]);if(ids.length!==2||idx<1||idx+1>=b.physical_pages.length-1||pages[1]!==b.physical_pages[idx+1]||ids.some(id=>['front','back'].includes(id)))return;const group=bookSpreads(parse()).find(g=>g.length===2&&g.every((p,i)=>p.k===ids[i]));if(!group||spreadScenes(group,parse()).length)return;if(ds.bkSpreadDelete){if(!confirm('Supprimer les deux pages '+(idx+1)+' et '+(idx+2)+' ? Les textes, illustrations et étapes de création seront conservés.'))return;b.physical_pages.splice(idx,2);physicalSelected=b.physical_pages[Math.max(0,idx-1)].id;}else{const copies=pages.map(p=>({...JSON.parse(JSON.stringify(p)),id:physicalId(),story_start:false,blocks:p.blocks.map(z=>({...JSON.parse(JSON.stringify(z)),uid:physicalId('z')}))}));b.physical_pages.splice(idx+2,0,...copies);physicalSelected=copies[0].id;}sync();render();return;}
 if(ds.bkPhysicalNew!==undefined){let g=selectedSpread(parse()),idx=Math.max(1,Math.min(b.physical_pages.length-1,b.physical_pages.findIndex(p=>p.id===g.at(-1).k)+1)),added=Array.from({length:2},()=>({id:physicalId(),blocks:[]}));b.physical_pages.splice(idx,0,...added);physicalSelected=added[0].id;sync();render();return;}
 if(ds.bkPhysicalClear){const p=physicalPage(ds.bkPhysicalClear);if(!p||!p.blocks.length)return;if(!confirm('Vider cette page ? Tous les éléments seront retirés de la mise en page, mais les textes, images et étapes de création seront conservés.'))return;p.blocks=[];physicalSelected=p.id;sync();render();return;}
 if(ds.bkPhysicalRemove){if(confirm('Retirer cette page ? Les fichiers et étapes de création seront conservés.')){let i=b.physical_pages.findIndex(p=>p.id===ds.bkPhysicalRemove);if(i>0&&i<b.physical_pages.length-1){b.physical_pages.splice(i,1);physicalSelected=b.physical_pages[Math.max(0,i-1)].id;sync();render();}}return;}
 if(ds.bkContent){contentDialog(ds.bkContent,ds.bkContentMode||'scene');return;}
 if(ds.bkContentConfirm){let d=t.closest('dialog'),p=physicalPage(ds.bkContentConfirm),id=d.querySelector('#bk-content-scene').value,l=d.querySelector('#bk-extra-layout').value,g=selectedSpread(parse());if(!p||!id)return;if(['separate','reverse','panorama'].includes(l)&&g.length!==2){alert('Sélectionne une double page intérieure.');return;}if(l==='mixed'){addBlock(p,id,'art',0,0,100,65);addBlock(p,id,'text',8,69,84,27);}else if(l==='single')addBlock(p,id,'art',0,0,100,100);else if(l==='text')addBlock(p,id,'text',10,10,80,80);else if(l==='panorama'){addBlock(physicalPage(g[0].k),id,'art',0,0,100,100,true);addBlock(physicalPage(g[1].k),id,'art2',0,0,100,100,true);addBlock(physicalPage(g[0].k),id,'text',8,8,75,30);}else{addBlock(physicalPage(g[l==='reverse'?0:1].k),id,'art',0,0,100,100);addBlock(physicalPage(g[l==='reverse'?1:0].k),id,'text',10,10,80,80);}physicalSelected=p.id;d.close();sync();render();return;}
 if(ds.bkContentExtra){let d=t.closest('dialog'),p=physicalPage(ds.bkContentExtra),kind=d.querySelector('#bk-content-type').value;if(!p||!['extra','deco','text'].includes(kind))return;let name=d.querySelector('#bk-content-name').value.trim(),input=d.querySelector('#bk-content-name');if(!name){input.required=true;input.reportValidity();return;}let id='e'+Date.now(),a=item(id,name);a.title=name;a.kind=kind==='text'?'text':'drawing';a.asset_type=kind==='text'?'main':kind;a.steps.parameters='validated';b.page_order.push(id);if(kind==='text'){a.text=d.querySelector('#bk-content-text').value;if(a.text.trim())a.steps.write='review';addBlock(p,id,'text',10,10,80,80);}else{a.notes=d.querySelector('#bk-content-notes').value;a.activity=d.querySelector('#bk-content-activity').checked;a.gallery=d.querySelector('#bk-content-gallery').checked;Object.assign(a,newAssetFiles);for(const [f,key] of [['reference','ai'],['line','line'],['image','final']])if(a[f])a.steps[key]='review';let small=kind==='deco';addBlock(p,id,'art',small?10:0,small?10:0,small?35:100,small?35:100);}newAssetFiles={};openElementSteps.add(id);d.close();sync();render();return;}
 if(ds.bkFindBlock){const el=[...root.querySelectorAll('.bk-compose-preview [data-bk-uid]')].find(v=>v.dataset.bkUid===ds.bkFindBlock);if(!el){alert('Cet élément est masqué dans le livre. Vérifie ses réglages.');return;}root.querySelectorAll('.bk-free-block.bk-located').forEach(v=>v.classList.remove('bk-located'));el.classList.add('bk-located');el.scrollIntoView({block:'center',behavior:'smooth'});return;}
 if(ds.bkArtVisibility){const o=item(ds.bkArtVisibility);o.outside=!o.outside;sync();render();return;}
 if(ds.bkPhysicalSettings){let p=b.physical_pages.find(p=>p.blocks.some(z=>z.uid===ds.bkPhysicalSettings)),z=p?.blocks.find(z=>z.uid===ds.bkPhysicalSettings);if(!z)return;if(z.slot==='text'){if(/^e/.test(z.id)){richTextSettings(z.id,z.uid);return;}composeDialog('Réglages — Texte','<div class="bk-compose-fields"><p>'+esc(blockText(z.id,parse()))+'</p>'+(/^e/.test(z.id)?'<label>Texte<textarea data-bk-extra="'+z.id+'">'+esc(item(z.id).text)+'</textarea></label>':'<p class="bk-muted">Texte repris de l’onglet 1. Les étapes de relecture et de validation sont propres à cette scène.</p><div>'+progress(item(z.id).steps,sceneWriting)+stepList(item(z.id).steps,sceneWriting,z.id)+'</div>')+'<button type="button" class="button" data-bk-unplace="'+z.uid+'">Retirer de la page</button></div>');}else{settings(z.id);let d=form.querySelector('.bk-compose-dialog');d.querySelector('.bk-compose-fields').insertAdjacentHTML('afterbegin',cropControls(z));d.querySelector('.bk-dialog-footer').insertAdjacentHTML('afterbegin','<button type="button" class="button" data-bk-unplace="'+z.uid+'">Retirer de la page</button>');}return;}
 if(ds.bkUnplace){if(!confirm('Retirer cet élément de la page ? Les fichiers et étapes de création seront conservés.'))return;for(const p of b.physical_pages)p.blocks=p.blocks.filter(z=>z.uid!==ds.bkUnplace);t.closest('dialog')?.close();sync();render();return;}
 if(ds.bkPageSettings){pageSettings(ds.bkPageSettings);return;}
 if(ds.bkViewer!==undefined){viewer();return;}
 if(ds.bkRailToggle!==undefined){railVisible=!railVisible;render();return;}
 if(ds.bkNewPage!==undefined){newPage();return;}
 if(ds.bkFreeAdd!==undefined){let g=selectedSpread(parse());composeDialog('Ajouter un élément à la double page','<div class="bk-compose-fields"><label>Scène ou page associée<select id="bk-free-owner">'+orderedPages(parse()).map(x=>'<option value="'+x.k+'">'+esc(titleFor(x))+'</option>').join('')+'</select></label><label>Type<select id="bk-free-kind"><option value="new">Nouvelle illustration ou décoration</option><option value="text">Texte de la scène</option><option value="existing">Illustration existante</option></select></label><label>Illustration existante<select id="bk-free-existing">'+orderedPages(parse()).flatMap(x=>elements(x.k)).map(id=>'<option value="'+id+'">'+esc(elementTitle(id))+'</option>').join('')+'</select></label><label>Page<select id="bk-free-target">'+g.filter(p=>p.k).map(p=>'<option value="'+pageRef(p)+'">Page '+p.pageNo+'</option>').join('')+'</select></label><button type="button" class="button button-primary" data-bk-free-confirm>Continuer</button></div>');return;}
 if(ds.bkFreeConfirm!==undefined){let d=t.closest('dialog'),id=d.querySelector('#bk-free-owner').value,kind=d.querySelector('#bk-free-kind').value,target=d.querySelector('#bk-free-target').value;if(!target)return;if(kind==='new'){newElement(id);let dialog=form.querySelector('.bk-compose-dialog');dialog.dataset.freeTarget=target;return;}if(kind==='existing')id=d.querySelector('#bk-free-existing').value;if(!id)return;let a=item(id),slot=kind==='text'?'text':'art';if(a.outside&&kind!=='text'){alert('Cet élément est marqué hors du livre. Modifie ses réglages avant de le placer.');return;}a.placements??={};a.placements[slot]={target,x:10,y:10,w:kind==='text'?80:35,h:kind==='text'?30:35};d.close();sync();render();return;}
 if(ds.bkNewAsset){newElement(ds.bkNewAsset);return;}
 if(ds.bkEditAsset){settings(ds.bkEditAsset);return;}
 if(ds.bkNewPick){if(!window.wp?.media)return;const d=t.closest('dialog'),f=ds.bkNewPick;if(!['reference','line','image'].includes(f))return;d.close();const picker=wp.media({title:'Choisir — '+({reference:'Croquis / référence',line:'Tracé noir',image:'Illustration finale'}[f])+' · Nouvel élément',library:{type:'image'},multiple:false});picker.on('select',()=>{const a=picker.state().get('selection').first()?.toJSON();if(a){assets[a.id]=a;newAssetFiles[f]=a.id;d.querySelector('#bk-new-files').innerHTML=newAssetFileCards();}});picker.on('close',()=>{if(!d.open)d.showModal();});picker.open();return;}
 if(ds.bkNewRemove){delete newAssetFiles[ds.bkNewRemove];t.closest('dialog').querySelector('#bk-new-files').innerHTML=newAssetFileCards();return;}
 if(ds.bkConfirmAsset){let k=ds.bkConfirmAsset+'-a'+Date.now(),d=t.closest('dialog');b.items[k]={...make(d.querySelector('#bk-new-name').value||'Nouvel élément'),asset_type:d.querySelector('#bk-new-type').value,location:'full',outside:d.querySelector('#bk-new-outside').checked,activity:d.querySelector('#bk-new-activity').checked,gallery:d.querySelector('#bk-new-gallery').checked,...newAssetFiles};for(const [f,s] of [['reference','ai'],['line','line'],['image','final']])if(newAssetFiles[f])b.items[k].steps[s]='review';if(d.dataset.freeTarget&&!b.items[k].outside){b.items[k].placements={art:{target:d.dataset.freeTarget,x:10,y:10,w:35,h:35}};}delete d.dataset.freeTarget;if(d.dataset.physicalTarget&&!b.items[k].outside){let p=physicalPage(d.dataset.physicalTarget);if(p){let small=b.items[k].asset_type==='deco';addBlock(p,k,'art',small?10:0,small?10:0,small?35:100,small?35:100);}}delete d.dataset.physicalTarget;newAssetFiles={};openElementSteps.add(k);d.close();sync();render();return;}
 if(ds.bkRailTrash){const id=ds.bkRailTrash;if(!b.items[id]||!(/^e\d+$/.test(id)||id.includes('-a')))return;const ids=Object.keys(b.items).filter(k=>k===id||k.startsWith(id+'-a'));if(b.physical_pages.some(p=>p.blocks.some(z=>ids.includes(z.id)))){alert('Cet élément ou un élément associé est encore placé dans le livre. Retire-le de sa page avant de le supprimer.');return;}if(!confirm('Supprimer « '+elementTitle(id)+' » et ses éventuels éléments associés ? Les fichiers resteront dans la médiathèque.'))return;for(const k of ids){delete b.items[k];opened.delete(k);}b.page_order=b.page_order.filter(k=>!ids.includes(k));if(Array.isArray(b.composition_order))b.composition_order=b.composition_order.filter(k=>!ids.includes(k));sync();render();return;}
 if(ds.bkDeleteAsset){if(confirm('Supprimer cet élément ? Les fichiers resteront dans la médiathèque.')){delete b.items[ds.bkDeleteAsset];t.closest('dialog').close();sync();render();}return;}
 if(ds.bkConfirmPage!==undefined){let d=t.closest('dialog'),rows=parse(),g=selectedSpread(rows),scene=d.querySelector('#bk-insert-scene').value,k=scene||'e'+Date.now(),pos=d.querySelector('#bk-extra-position').value,l=d.querySelector('#bk-extra-layout').value,order=orderedPages(rows).map(x=>x.k).filter(id=>!['front','back',k].includes(id));if(['left','right'].includes(pos)){let p=g[pos==='left'?0:1];if(!scene||!p?.k||p.k===scene||['front','back'].includes(p.k)){alert('Choisis une scène et une page intérieure existante.');return;}if(!confirm('Placer cette scène sur la page existante ? Ses illustrations et validations sont conservées.'))return;let a=item(scene);a.shared=true;let target=pageRef(p);a.placements={...(a.placements||{}),art:{target,x:25,y:45,w:50,h:50},text:{target,x:8,y:8,w:84,h:32}};opened.clear();opened.add(p.k);}else{let a=item(k,d.querySelector('#bk-extra-name').value||'Nouvelle page');a.shared=false;setLayout(k,l);if(scene){for(const id of elements(k))item(id).placements={};a.placements={};}else{a.position='before';b.page_order.push(k);}let keys=g.map(p=>p.k).filter(id=>order.includes(id)),at=pos==='after'?order.length:pos==='before'?(keys.length?order.indexOf(keys[0]):0):(keys.length?order.indexOf(keys.at(-1))+1:g[0].k==='back'?order.length:0);order.splice(at,0,k);b.composition_order=order;opened.clear();opened.add(k);}d.close();sync();render();return;}
 if(t.matches('.draft-subtab')){if(section==='text'&&t.dataset.section!=='text'){renumberScenes();sync();}section=t.dataset.section;render();return;}
 if(ds.bkGroup){openGroups.has(ds.bkGroup)?openGroups.delete(ds.bkGroup):openGroups.add(ds.bkGroup);render();return;}
 if(ds.bkSettings){const k=ds.bkSettings;openPageSettings.has(k)?openPageSettings.delete(k):openPageSettings.add(k);render();return;}
 if(ds.bkOpen){opened.clear();opened.add(ds.bkOpen);render();return;}
 if(ds.bkMaterialize){let rows=parse(),order=orderedPages(rows).map(x=>x.k).filter(k=>!['front','back'].includes(k)),k='e'+Date.now(),before=ds.bkMaterialize;item(k,'Page ajoutée').position=before==='back'?'after':'before';setLayout(k,'blank');b.page_order.push(k);let at=order.indexOf(before);order.splice(at<0?order.length:at,0,k);b.composition_order=order;opened.clear();opened.add(k);openPageSettings.add(k);sync();render();return;}
 if(ds.bkRail){const k=ds.bkRail;opened.clear();opened.add(k);const group=orderedGroups(parse()).find(g=>g[2].some(x=>x.k===k));if(group)openGroups.add(group[0]);if(section==='files')render();else form.querySelector('.draft-subtab[data-section="files"]')?.click();return;}
 if(ds.bkMove){const [k,d]=ds.bkMove.split(':');let peers=b.page_order.filter(x=>b.items[x]&&item(x).position===item(k).position),i=peers.indexOf(k),other=peers[i+Number(d)];if(other){let a=b.page_order.indexOf(k),z=b.page_order.indexOf(other);[b.page_order[a],b.page_order[z]]=[b.page_order[z],b.page_order[a]];sync();render();}return;}
 if(ds.bkMark){let html=content(),all=markers(html),id=Math.max(Number(b.scene_serial)||0,...all.map(m=>Number(m.id)),...Object.keys(b.items).filter(k=>k.startsWith('s')).map(k=>Number(k.slice(1))))+1,n=all.filter(m=>m.type==='DÉBUT').length+1,marker=styledMarker(n,id),editor=ed();if(editor&&!editor.isHidden()){editor.selection.collapse(true);editor.insertContent(marker);editor.save();}else{let el=area();el.setRangeText(marker,el.selectionStart,el.selectionStart,'end');}renumberScenes();parse();b.steps.scenes='review';sync();render();}
 if(ds.bkGoto){if(ds.bkGoto==='artwork'){openGroups.add('front');opened.clear();opened.add('front');}form.querySelector('.draft-subtab[data-section="'+(ds.bkGoto==='artwork'?'files':ds.bkGoto)+'"]')?.click();return;}
 if(ds.bkPreview){const a=assets[ds.bkPreview];if(!a?.url)return;let dialog=form.querySelector('.bk-image-dialog');if(!dialog){dialog=document.createElement('dialog');dialog.className='bk-image-dialog';dialog.setAttribute('aria-label','Aperçu de l’illustration');dialog.innerHTML='<header><strong>Aperçu de l’illustration</strong><span class="bk-preview-download"></span><button type="button" class="button" aria-label="Fermer">×</button></header><img alt="Illustration agrandie">';dialog.querySelector('button').addEventListener('click',()=>dialog.close());dialog.addEventListener('click',ev=>{if(ev.target===dialog){const rect=dialog.getBoundingClientRect();if(ev.clientX<rect.left||ev.clientX>rect.right||ev.clientY<rect.top||ev.clientY>rect.bottom)dialog.close();}});form.append(dialog);}dialog.querySelector('img').src=a.url;dialog.querySelector('.bk-preview-download').innerHTML=downloadIllustration(a);dialog.showModal();return;}
 if(ds.bkPick||ds.bkImport){if(!window.wp?.media)return;let [k,f]=(ds.bkPick||'').split(':'),kind=ds.bkImport;let settingsDialog=k?form.querySelector('.bk-compose-dialog[open]'):null;if(settingsDialog)settingsDialog.close();let picker=wp.media({title:kind==='pdfs'?'Choisir le PDF final du livre':kind==='audios'?'Choisir le résumé audio du livre':'Choisir — '+({reference:'Croquis / référence',line:'Tracé noir',image:'Illustration finale'}[f]||'Image')+' · '+elementTitle(k),library:{type:kind==='pdfs'?'application/pdf':kind==='audios'?'audio':'image'},multiple:false});if(settingsDialog)picker.on('close',()=>settings(k));picker.on('select',()=>{let a=picker.state().get('selection').first().toJSON();assets[a.id]=a;if(kind){if(!b[kind].includes(a.id))b[kind].push(a.id);b.steps[kind==='pdfs'?'pdf':'audio']='review';}else{item(k)[f]=a.id;item(k).steps[f==='reference'?'ai':f==='line'?'line':'final']='review';}sync();render();if(settingsDialog)settings(k);});picker.open();}
 if(ds.bkRemove){let [k,f]=ds.bkRemove.split(':');item(k)[f]=0;item(k).steps[f==='reference'?'ai':f==='line'?'line':'final']='todo';sync();render();if(form.querySelector('.bk-compose-dialog[open]'))settings(k);}
 if(ds.bkDelete){let [k,id]=ds.bkDelete.split(':');b[k]=b[k].filter(x=>Number(x)!==Number(id));let f=k==='pdfs'?'pdf':'audio';if(Number(b[f])===Number(id)){b[f]=0;b.steps[f]='todo';if(f==='pdf')b.detected=0;}sync();render();}
 if(ds.bkRemoveExtra){let k=ds.bkRemoveExtra;if(/^e\d+$/.test(k)&&b.items[k]&&window.confirm('Retirer cette page supplémentaire ? Les fichiers resteront dans la médiathèque.')){delete b.items[k];Object.keys(b.items).filter(id=>id.startsWith(k+'-a')).forEach(id=>delete b.items[id]);b.page_order=b.page_order.filter(x=>x!==k);opened.delete(k);t.closest('dialog')?.close();sync();render();}return;}
 if(ds.bkAdd==='point'){b.points.push('');sync();render();}if(ds.bkAdd==='extra'){let k='e'+Date.now();item(k,'Nouvelle page').position=ds.bkAddPosition==='after'?'after':'before';b.page_order.push(k);openPageSettings.add(k);opened.clear();opened.add(k);openGroups.add(item(k).position);sync();render();}
 if(ds.bkPointRemove!==undefined){b.points.splice(Number(ds.bkPointRemove),1);b.steps.points='review';sync();render();}
 });
 form.addEventListener('input',e=>{let t=e.target,ds=t.dataset;if(ds.bkImageRound){const z=b.physical_pages.flatMap(p=>p.blocks).find(z=>z.uid===ds.bkImageRound);if(!z)return;z.round=t.checked;if(z.round){z.rect_geometry={x:z.x,y:z.y,w:z.w,h:z.h};const size=Math.min(z.w,z.h);z.x+=(z.w-size)/2;z.y+=(z.h-size)/2;z.w=size;z.h=size;}else if(z.rect_geometry){const old=z.rect_geometry;z.x=old.x;z.y=old.y;z.w=old.w;z.h=old.h;delete z.rect_geometry;}const preview=t.closest('.bk-crop-control')?.querySelector('.bk-crop-preview');if(preview){preview.classList.toggle('bk-round',z.round);preview.style.aspectRatio=z.w+' / '+z.h;preview.style.setProperty('--bk-preview-width',Math.min(180,150*z.w/z.h)+'px');}sync();render();return;}if(ds.bkImageFit&&t.checked){const z=b.physical_pages.flatMap(p=>p.blocks).find(z=>z.uid===ds.bkImageFit);if(!z)return;z.fit=t.value==='contain'?'contain':'cover';const control=t.closest('.bk-crop-control');if(control){const fields=control.querySelector('[data-bk-crop-fields]');if(fields)fields.hidden=z.fit==='contain';const preview=control.querySelector('.bk-crop-preview');if(preview){preview.classList.remove('bk-fit-cover','bk-fit-contain');preview.classList.add('bk-fit-'+z.fit);}}root.querySelectorAll('[data-bk-uid]').forEach(el=>{if(el.dataset.bkUid===z.uid){el.classList.remove('bk-fit-cover','bk-fit-contain');el.classList.add('bk-fit-'+z.fit);}});sync();return;}if(ds.bkCropY){const z=b.physical_pages.flatMap(p=>p.blocks).find(z=>z.uid===ds.bkCropY);if(!z)return;z.crop_y=Math.max(0,Math.min(100,Number(t.value)));const control=t.closest('.bk-crop-control');if(control){control.querySelector('output').textContent=z.crop_y+' %';control.querySelector('.bk-crop-preview')?.style.setProperty('--bk-crop-y',z.crop_y+'%');}root.querySelectorAll('[data-bk-uid]').forEach(el=>{if(el.dataset.bkUid===z.uid)el.style.setProperty('--bk-crop-y',z.crop_y+'%');});sync();return;}if(ds.bkSpreadTitle){let p=physicalPage(ds.bkSpreadTitle);if(!p)return;p.spread_title=t.value;let label=root.querySelector('[data-bk-spread-label="'+ds.bkSpreadTitle+'"]');if(label){label.textContent=t.value.trim();label.hidden=!t.value.trim();}sync();return;}if(ds.bkStoryStart){let p=physicalPage(ds.bkStoryStart);if(!p)return;for(const q of b.physical_pages)q.story_start=false;p.story_start=t.checked;sync();render();return;}if(ds.bkAssetTitle)item(ds.bkAssetTitle).asset_title=t.value;else if(ds.bkTitle)item(ds.bkTitle).title=t.value;else if(ds.bkPageNote)item(ds.bkPageNote).page_notes=t.value;else if(ds.bkNote)item(ds.bkNote).notes=t.value;else if(ds.bkExtra){item(ds.bkExtra).text=t.value;delete item(ds.bkExtra).text_html;const x=orderedPages(parse()).find(x=>x.k===ds.bkExtra),el=root.querySelector('.bk-compose-preview');if(x&&el)el.outerHTML=preview(x);}else if(ds.bkPoint!==undefined){b.points[Number(ds.bkPoint)]=t.value;b.steps.points='review';refreshBookPointsPreview();}else if(ds.bkField)b[ds.bkField]=t.value;else if(ds.bkPlanDate){b.plans[ds.bkPlanDate]??={mode:'schedule'};b.plans[ds.bkPlanDate].date=t.value;}else if(ds.bkScene){let scene=parse().find(x=>x.k===ds.bkScene);if(scene){let html=content();setContent(html.slice(0,scene.start)+esc(t.value).replace(/\n/g,'<br>')+html.slice(scene.end));b.steps.approve='review';}}else return;sync();});
 form.addEventListener('change',e=>{let t=e.target,ds=t.dataset;if(ds.bkRecapAll!==undefined){recapShowAll=t.checked;render();return;}if(ds.bkSelectScene!==undefined){opened.clear();opened.add(t.value);render();return;}if(ds.bkLayout){setLayout(ds.bkLayout,t.value);sync();render();return;}if(ds.bkAssetType||ds.bkLocation||ds.bkOutside||ds.bkActivity||ds.bkGallery){let k=ds.bkAssetType||ds.bkLocation||ds.bkOutside||ds.bkActivity||ds.bkGallery,o=item(k);if(ds.bkGallery)o.gallery=t.checked;if(ds.bkAssetType)o.asset_type=t.value;if(ds.bkLocation)o.location=t.value;if(ds.bkOutside)o.outside=t.checked;if(ds.bkActivity)o.activity=t.checked;sync();render();return;}if(ds.bkFormat||ds.bkKind||ds.bkPosition){let k=ds.bkFormat||ds.bkKind||ds.bkPosition,o=item(k);if(ds.bkFormat)o.format=Number(t.value);if(ds.bkKind)o.kind=t.value;if(ds.bkPosition){o.position=t.value;openGroups.add(o.position);}sync();render();return;}if(ds.bkStep){let [k,f]=ds.bkStep.split(':');const states=k==='global'?b.steps:item(k).steps;states[f]=t.value;if(k!=='global'&&['validated','todo'].includes(t.value)){const sequence=Object.keys(Object.prototype.hasOwnProperty.call(sceneWriting,f)?sceneWriting:tasks(k));const index=sequence.indexOf(f);if(index>=0){if(t.value==='validated')sequence.slice(0,index).forEach(step=>states[step]='validated');else sequence.slice(index+1).forEach(step=>states[step]='todo');}}sync();render();if(['scene_read','scene_validate'].includes(f)&&t.closest('.bk-compose-dialog[open]')){const group=t.closest('.bk-step')?.parentElement;if(group)group.innerHTML=progress(item(k).steps,sceneWriting)+stepList(item(k).steps,sceneWriting,k);}}if(ds.bkValid){let [k,id]=ds.bkValid.split(':');b[k]=t.checked?Number(id):0;b.steps[k]=t.checked?'validated':'review';if(k==='pdf'){b.pages=0;void countPdf(b.pdf);}sync();render();}if(ds.bkPlan){b.plans[ds.bkPlan]={...(b.plans[ds.bkPlan]||{}),mode:t.value};sync();render();}if(ds.bkTitle||ds.bkField==='mode'||ds.bkField==='pages')render();});
 form.addEventListener('cel:restore-subtab',e=>{if(['text','files','final','publish'].includes(e.detail)){section=e.detail;render();}});
 section=form.querySelector('[name="draft_subsection"]')?.value||form.querySelector('.draft-subtab[aria-selected=true]')?.dataset.section||'text';const savedSceneOrder=Array.isArray(b.scene_order)?b.scene_order.slice():[];const initialMarkers=markers(content()).filter(m=>m.type==='DÉBUT');if(savedSceneOrder.length===initialMarkers.length&&initialMarkers.length){let html=content();for(let i=initialMarkers.length-1;i>=0;i--){const m=initialMarkers[i];if(!/\b(?:data-scene-id|id)\s*=/.test(m.raw)&&!/\|\d+\]/.test(m.raw)){html=html.slice(0,m.index)+styledMarker(i+1,savedSceneOrder[i])+html.slice(m.end);}}if(html!==content())setContent(html);}styleSceneMarkers();render();sync();
 let sceneRefreshTimer,refreshingScenes=false,boundSceneEditor=null;
 function refreshSceneCount(){const seen=parse();const badge=form.querySelector('.draft-scene-count');if(badge)badge.textContent=seen.length+' scène'+(seen.length>1?'s':'');return seen;}
 function queueSceneRefresh(){if(refreshingScenes)return;refreshSceneCount();clearTimeout(sceneRefreshTimer);sceneRefreshTimer=setTimeout(()=>{if(section!=='text'||refreshingScenes)return;refreshingScenes=true;try{const editor=ed(),visual=editor&&editor.initialized&&!editor.isHidden();const before=content();const found=markers(before),seen=new Set();let ordinal=0;const needsUpdate=found.some(m=>{if(m.type!=='DÉBUT')return true;ordinal++;const invalid=seen.has(m.id)||m.num!==String(ordinal)||!m.raw.includes('cel-book-scene-marker')||m.raw.match(/\bdata-scene-id=["'](\d+)["']/i)?.[1]!==m.id||/\|\d+\]/.test(m.raw);seen.add(m.id);return invalid;});if(needsUpdate){const x=window.scrollX,y=window.scrollY,bookmark=visual?editor.selection.getBookmark(2,true):null,position=!visual&&area()?[area().selectionStart,area().selectionEnd]:null;if(renumberScenes()){if(visual&&bookmark){try{editor.selection.moveToBookmark(bookmark);}catch(e){}}else if(position&&area()){area().setSelectionRange(Math.min(position[0],area().value.length),Math.min(position[1],area().value.length));}window.scrollTo(x,y);b.steps.scenes='review';}}refreshSceneCount();sync();}finally{refreshingScenes=false;}},400);}
 function bindSceneEditor(){const editor=ed();if(editor&&editor!==boundSceneEditor){boundSceneEditor=editor;editor.on('input change Undo Redo Paste Cut',queueSceneRefresh);editor.on('init',()=>{refreshSceneCount();queueSceneRefresh();});} }
 area()?.addEventListener('input',queueSceneRefresh);
 bindSceneEditor();const bindTimer=setInterval(()=>{bindSceneEditor();if(boundSceneEditor?.initialized)clearInterval(bindTimer);},250);setTimeout(()=>clearInterval(bindTimer),15000);refreshSceneCount();
 });
 </script>
<?php }
 }
 static function quick_audio($d){
  $url='';$fallback='';$files=array_reverse(array_filter((array)($d['audio_files']??[]),static fn($file)=>empty($file['archived'])));usort($files,static fn($a,$b)=>(int)in_array($b['status']??'',['done','validated'],true)<=>(int)in_array($a['status']??'',['done','validated'],true));foreach($files as $file){
   $mid=self::media($file['id']??0,'audio');if(!$mid)continue;$src=wp_get_attachment_url($mid);if(!$src)continue;
   $note=remove_accents(mb_strtolower((string)($file['note']??'')));
   if(self::audio_role($file)==='summary'||strpos($note,'resume')!==false||strpos($note,'extrait')!==false)continue;
   if(!$fallback)$fallback=$src;if(self::audio_role($file)==='full'){ $url=$src;break; }
  }
  $url=$url?:$fallback;
  echo '<button type="button" class="draft-quick-play" aria-label="Écouter l’histoire" title="Écouter l’histoire" aria-pressed="false"'.($url?'':' hidden').'><span class="dashicons dashicons-controls-play" aria-hidden="true"></span></button><audio class="draft-quick-player" preload="none"'.($url?' src="'.esc_url($url).'"':'').' hidden></audio>';
 }
 static function publication_relation_ids($raw,$type){
  return array_values(array_filter(array_unique(array_map('absint',(array)$raw)),static fn($id)=>$id&&get_post_type($id)===$type&&get_post_status($id)!=='trash'&&current_user_can('read_post',$id)));
 }
 static function publication_story_id($d){
  $id=absint($d['source_story_id']??0);return $id&&get_post_type($id)==='cel_histoire'&&get_post_status($id)!=='trash'?$id:0;
 }
 static function publication_linked_ids($d,$type){
  $id=self::publication_story_id($d);if(!$id)return [];
  $rel=(array)get_post_meta($id,'_cel_relations',true);$ids=(array)($rel[$type]??[]);
  foreach(get_posts(['post_type'=>$type,'post_status'=>['publish','draft','pending','private','future'],'numberposts'=>-1,'fields'=>'ids']) as $candidate){
   $back=(array)get_post_meta($candidate,'_cel_relations',true);
   if(in_array($id,array_map('intval',(array)($back['cel_histoire']??[])),true))$ids[]=$candidate;
  }
  return self::publication_relation_ids($ids,$type);
 }
 static function publication_picker($d,$type,$name,$title,$chosen){
  echo '<details class="draft-pub-picker draft-pub-character-picker" open><summary>'.esc_html($title).'</summary><input type="search" class="draft-pub-search" placeholder="Rechercher un personnage…" aria-label="Rechercher un personnage"><div class="draft-pub-pick-list">';
  foreach(get_posts(['post_type'=>$type,'post_status'=>['publish','draft','pending','private','future'],'numberposts'=>-1,'orderby'=>'title','order'=>'ASC']) as $post){
   if(!current_user_can('read_post',$post->ID))continue;
   $image=absint(get_post_meta($post->ID,'_cel_section_image_identite',true))?:get_post_thumbnail_id($post->ID);
   $selected=in_array((int)$post->ID,$chosen,true);$statusLabels=['publish'=>'Publié','draft'=>'En préparation','pending'=>'À valider','private'=>'Privé','future'=>'Programmé'];
   echo '<label class="draft-pub-pick draft-pub-character"><span class="draft-pub-character-thumb">'.($image?wp_get_attachment_image($image,'thumbnail',false,['loading'=>'lazy']):'<span class="dashicons dashicons-admin-users" aria-hidden="true"></span>').'</span><span class="draft-pub-character-copy"><strong>'.esc_html($post->post_title?:'Personnage sans nom').'</strong><small>'.esc_html($statusLabels[$post->post_status]??'En préparation').'</small></span><input type="checkbox" name="'.esc_attr($name).'[]" value="'.esc_attr($post->ID).'" '.checked($selected,true,false).' aria-label="'.esc_attr('Associer '.$post->post_title).'"></label>';
  }
  echo '</div><a target="_blank" rel="noopener" href="'.esc_url(admin_url('post-new.php?post_type='.$type)).'">+ Créer un personnage</a><small>Les nouveaux personnages apparaissent après actualisation de cette histoire.</small></details>';
 }
 static function published_activity_picker($chosen,$excluded=[],$currentStory=0){
  $rows=self::activity_catalog();usort($rows,static fn($a,$b)=>strnatcasecmp($a['title'],$b['title']));$available=[];$already=[];
  foreach($rows as $row){
   $pid=absint($row['pid']);$owner=absint($row['owner']??0);
   if(!empty($row['automatic'])||($owner&&!current_user_can('edit_post',$owner))||($pid&&(!current_user_can('read_post',$pid)||get_post_status($pid)==='trash'||self::is_cover_activity_post($pid))))continue;
   if(($owner&&$owner===$currentStory)||($pid&&in_array($pid,$excluded,true))){$already[]=$row;continue;}
   if(!$pid&&!$owner)continue;$available[]=$row;
  }
  echo '<dialog class="draft-file-dialog draft-existing-dialog" aria-label="Associer une activité"><div class="draft-file-dialog-head"><h3>Associer une activité</h3><button type="button" class="button draft-existing-cancel" aria-label="Fermer">×</button></div><section class="draft-pub-card draft-pub-picker draft-existing-activities"><div class="draft-existing-heading"><h3>Mes activités</h3><span class="draft-existing-count" aria-live="polite"></span></div><p class="description">Toutes les activités supplémentaires de l’atelier, y compris les brouillons. Le coloriage automatique de la pochette est exclu.</p><input type="search" class="draft-pub-search" placeholder="Rechercher une activité…" aria-label="Rechercher une activité"><div class="draft-existing-filters" aria-label="Filtrer les activités"><button type="button" class="button" data-activity-filter="all" aria-pressed="true">Toutes</button><button type="button" class="button" data-activity-filter="linked" aria-pressed="false">Associées</button></div><div class="draft-pub-pick-list draft-existing-list">';
  foreach($available as $row)self::existing_activity_card($row,$chosen);
  echo '</div><p class="draft-existing-empty" hidden>Aucune autre activité à associer.</p>';
  if($already){echo '<div class="draft-existing-own"><strong>Déjà liées directement à cette histoire</strong>';foreach($already as $row)echo '<div><span>'.esc_html($row['title']).'</span><small>'.esc_html($row['label'].' · '.$row['done'].' / '.$row['total'].' étapes · '.$row['pct'].'%').' · ✓ Associée</small></div>';echo '</div>';}
  echo '</section><div class="draft-dialog-actions"><button type="button" class="button draft-existing-cancel">Annuler</button><button type="button" class="button button-primary draft-existing-confirm">Appliquer les associations</button></div></dialog>';
 }
 static function existing_activity_card($row,$chosen){
  $pid=absint($row['pid']);$owner=absint($row['owner']??0);$key=$row['activity_key']??'';
  $value=$pid?(string)$pid:'legacy:'.$owner.':'.$key;
  $checked=$pid&&in_array($pid,$chosen,true);$image=absint($row['thumbnail']??0);
  $snapshot=$pid?self::associated_activity_snapshot($pid):null;$steps=$snapshot['steps']??[];
  if(!$steps&&$owner){$d=(array)get_post_meta($owner,self::META,true);$group=str_starts_with($key,'activity-')?'act-'.$key:'ill-'.$key;foreach(self::activity_drawing_steps($row['type']) as $step=>$label)$steps[]=['key'=>$step,'label'=>$label,'state'=>self::workflow_state($d,$group,$step),'editable'=>false];}
  $typeObject=get_post_type_object('cel_coloriage');$canPublish=$snapshot&&$typeObject&&current_user_can($typeObject->cap->publish_posts)&&current_user_can('edit_post',$pid)&&(!$owner||current_user_can('edit_post',$owner))&&!in_array(get_post_status($pid),['publish','future','trash'],true);$hasFiles=$snapshot&&trim($snapshot['activity']['title'])!==''&&($snapshot['activity']['image']||$snapshot['activity']['pdf']);
  echo '<label class="draft-pub-pick draft-existing-activity" data-activity-publish="'.($canPublish?'true':'false').'" data-activity-files="'.($hasFiles?'true':'false').'" data-activity-ready="'.(!empty($snapshot['state']['ready'])?'true':'false').'" data-activity-steps="'.esc_attr(wp_json_encode($steps)).'" data-activity-url="'.esc_url($row['url']).'" data-linked="'.($checked?'true':'false').'"><span class="draft-existing-thumb">'.($image?wp_get_attachment_image($image,'thumbnail',false,['loading'=>'lazy']):'<span class="dashicons dashicons-format-image" aria-hidden="true"></span>').'</span><span class="draft-existing-copy"><strong>'.esc_html($row['title']).'</strong><small>'.esc_html($row['type'].' · '.$row['label'].' · '.$row['done'].' / '.$row['total'].' étapes · '.$row['pct'].'%').'</small></span><span class="draft-existing-select"><input type="checkbox" class="draft-existing-choice" value="'.esc_attr($value).'" '.checked($checked,true,false).'><span class="draft-existing-select-text">'.($checked?'Associée':'Associer').'</span></span></label>';
 }
 static function book_activity_recap_steps($d,$id){
  if(!self::adaptation_enabled($d,'book'))return;
  $workspace=$d['book_workspace']??[];$placed=self::book_activity_placements($workspace);$labels=self::cover_default_steps();$entries=[];
  foreach((array)($workspace['items']??[]) as $key=>$item){if($key==='front'||!isset($placed[$key])||empty($item['activity'])||!empty($item['outside'])||in_array($item['kind']??'',['text','blank'],true))continue;$done=count(array_filter(array_keys($labels),static fn($k)=>($item['steps'][$k]??'')==='validated'));$entries[]=['key'=>$key,'item'=>$item,'done'=>$done];}
  usort($entries,static fn($a,$b)=>$a['done']<=>$b['done']);
  if(!$entries)return;
  echo '<div class="draft-book-step-recap"><h4>Activités issues du livre</h4>';
  foreach($entries as $entry){$key=$entry['key'];$item=$entry['item'];$done=$entry['done'];$total=count($labels);$pct=(int)round(100*$done/$total);echo '<details class="draft-book-step-fold" data-complete="'.($done===$total?'true':'false').'"><summary><strong>'.esc_html(self::book_activity_name($workspace,$key,$item)).'</strong><small>'.$done.' / '.$total.' étapes</small><strong>'.$pct.'%</strong><span class="dashicons dashicons-arrow-down-alt2"></span></summary><div class="draft-book-step-content">';foreach($labels as $step=>$label){$state=$item['steps'][$step]??'todo';echo '<div class="draft-book-step-line"><span>'.esc_html($label).'</span><small data-state="'.esc_attr($state).'">'.esc_html(($state==='validated'?'✓ ':'').(self::editorial_statuses()[$state]??'À faire')).'</small></div>';}echo '<a class="button" href="'.esc_url(self::url(['id'=>$id,'tab'=>'book','section'=>'files'])).'">Modifier dans la fabrication</a></div></details>';}
  echo '</div>';
 }
 static function audio_activities_panel($d,$id){
  $cover=$d['covers']['audio_cover']??'';
  echo '<input type="hidden" name="shared_activities_present" value="1">';
  $mandatoryCount=0;$mandatoryDone=0;
  if(self::adaptation_enabled($d,'audio')){$mandatoryCount++;$mandatoryDone+=(int)!empty($d['illustrations'][$cover]['image'])+(int)!empty($d['activities'][$cover]['image']);}
  if(self::adaptation_enabled($d,'book')){$mandatoryCount++;$mandatoryDone+=(int)!empty($d['book_workspace']['items']['front']['image'])+(int)!empty($d['book_workspace']['items']['front']['line']);}
  if($mandatoryCount)echo '<details open class="draft-pub-card draft-linked-white draft-activity-fold"><summary><h3>Activités obligatoires avec les adaptations <small>('.$mandatoryCount.')</small></h3><strong>'.round(100*$mandatoryDone/(2*$mandatoryCount)).' %</strong><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></summary>';
  if(self::adaptation_enabled($d,'audio')){
   $final=absint($d['illustrations'][$cover]['image']??0);$line=absint($d['activities'][$cover]['image']??0);$ready=self::cover_activity_ready($d);
   echo '<section class="draft-pub-card draft-story-cover-activity"><div class="draft-pub-heading"><h3>Coloriage de la pochette audio</h3><span class="draft-cover-activity-status" data-ready="'.($ready?'true':'false').'">'.($ready?'✓ Fichiers disponibles':'En préparation').'</span></div><small class="draft-row-activity-progress">'.esc_html(((int)(bool)$final+(int)(bool)$line).' / 2 étapes · '.(50*((int)(bool)$final+(int)(bool)$line)).'%').'</small><div class="draft-story-cover-files">';
   foreach(['Illustration en couleurs'=>$final,'Tracé noir'=>$line] as $label=>$image)echo '<div class="draft-story-cover-file"><div>'.($image?wp_get_attachment_image($image,'medium',false,['loading'=>'lazy']):'<span class="dashicons dashicons-format-image" aria-hidden="true"></span>').'</div><strong>'.esc_html($label).'</strong><small>'.($image?'✓ Disponible':'Non importé').'</small></div>';
   echo '</div><div class="draft-story-cover-footer"><small>Activité automatique · publiée avec la mini-histoire audio.</small><a class="button" href="'.esc_url(self::url(['id'=>$id,'tab'=>'audio','section'=>'artwork'])).'">Onglet 3 · Pochette audio</a></div></section>';
  }
  if(self::adaptation_enabled($d,'book')){ $front=$d['book_workspace']['items']['front']??[];$final=absint($front['image']??0);$line=absint($front['line']??0);$n=(int)(bool)$final+(int)(bool)$line;echo '<div class="draft-pub-card draft-story-cover-activity"><h3>Coloriage de la couverture du livre</h3><small>Publication obligatoire avec le livre · '.$n.' / 2 étapes · '.($n*50).'%</small><div class="draft-story-cover-files">';foreach(['Illustration en couleurs'=>$final,'Tracé noir'=>$line] as $label=>$image)echo '<div class="draft-story-cover-file"><div>'.($image?wp_get_attachment_image($image,'thumbnail'):'<span class="dashicons dashicons-format-image"></span>').'</div><strong>'.esc_html($label).'</strong><small class="'.($image?'':'draft-book-missing').'">'.($image?'✓ Disponible':'Pièce manquante').'</small></div>';echo '</div><div class="draft-story-cover-footer"><small class="'.($n===2?'':'draft-book-missing').'">'.($n===2?'✓ Fichiers disponibles':'Publication du livre bloquée').'</small><a class="button" href="'.esc_url(self::url(['id'=>$id,'tab'=>'book','section'=>'files'])).'">Ouvrir la couverture</a></div></div>';}
  if(self::adaptation_enabled($d,'audio')||self::adaptation_enabled($d,'book'))echo '</details>';
  if(self::adaptation_enabled($d,'book')){$placed=self::book_activity_placements($d['book_workspace']??[]);$eligible=[];$readyCount=0;$validatedSteps=0;$activitySteps=['ai','line','flat','shade','final','coloring'];foreach((array)($d['book_workspace']['items']??[]) as $bk=>$item){if($bk==='front'||!isset($placed[$bk])||empty($item['activity'])||!empty($item['outside'])||in_array($item['kind']??'',['text','blank'],true))continue;$eligible[$bk]=$item;$validated=count(array_filter($activitySteps,static fn($k)=>($item['steps'][$k]??'')==='validated'));$validatedSteps+=$validated;if($validated===count($activitySteps)&&!empty($item['line'])&&!empty($item['image']))$readyCount++;}$activityCount=count($eligible);$totalSteps=$activityCount*count($activitySteps);$pct=$totalSteps?(int)round(100*$validatedSteps/$totalSteps):0;echo '<details open class="draft-pub-card draft-linked-white draft-activity-fold"><summary><h3>Activités issues du livre <small>('.$activityCount.')</small></h3><strong>'.$pct.' %</strong><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></summary><div class="draft-book-activity-summary"><div class="draft-book-activity-track" role="progressbar" aria-label="Avancement des étapes des activités du livre" aria-valuemin="0" aria-valuemax="100" aria-valuenow="'.$pct.'"><span style="width:'.$pct.'%"></span></div><div class="draft-book-activity-counts"><span>'.$validatedSteps.' / '.$totalSteps.' étapes validées</span><span class="draft-book-published">✓ '.$readyCount.' prête'.($readyCount>1?'s':'').'</span><span class="draft-book-missing">'.($activityCount-$readyCount).' non prête'.($activityCount-$readyCount>1?'s':'').'</span></div></div>';foreach($eligible as $bk=>$item){$key='book-'.$bk;$state=self::publication_activity_state($d,$key);$a=self::activity_defaults($d,$key);$pid=absint($a['post_id']);$steps=['ai','line','flat','shade','final','coloring'];$done=count(array_filter($steps,static fn($k)=>($item['steps'][$k]??'')==='validated'));$ready=$done===count($steps)&&!empty($item['line'])&&!empty($item['image']);$changed=$pid&&get_post_status($pid)==='publish'&&((int)get_post_meta($pid,'_cel_section_image_principal',true)!==(int)($item['line']??0)||(int)get_post_meta($pid,'_cel_section_image_modele_colore',true)!==(int)($item['image']??0)||get_the_title($pid)!==$a['title']||get_post_field('post_excerpt',$pid)!==$a['resume']);echo '<div class="draft-book-activity-entry"><div class="draft-ill-summary"><div class="draft-ill-thumb">'.(($preview=self::activity_preview_id($d,$key,$a))?wp_get_attachment_image($preview,'thumbnail'):'<span class="dashicons dashicons-format-image"></span>').'</div><div class="draft-ill-copy"><strong>'.esc_html($a['title']).'</strong><small>'.$done.' / '.count($steps).' étapes · '.round(100*$done/count($steps)).'%</small>';if(empty($item['line'])||empty($item['image']))echo '<small class="draft-book-missing">Pièce manquante : '.esc_html(implode(' et ',array_filter([empty($item['line'])?'tracé noir':'',empty($item['image'])?'illustration couleur':'']))).'</small>';echo '</div></div><div class="draft-book-activity-buttons"><a class="button draft-activity-editor-open" href="'.esc_url(self::activities_url(['story'=>$id,'activity_key'=>$key])).'">Ouvrir</a>';if($state['post_status']==='publish'&&!$changed)echo '<span class="draft-book-published">✓ Publié</span>';elseif($state['post_status']==='future')echo '<span>Programmé</span>';else{echo '<button type="submit" class="button button-primary" name="operation" value="'.esc_attr('publish_activity_'.$key).'" '.disabled(!$ready,true,false).'>'.($changed?'Mettre à jour':'Publier').'</button>';if(!$changed)echo '<label class="draft-book-schedule"><input aria-label="Date de programmation" type="datetime-local" name="book_activity_schedule['.esc_attr($key).']" '.disabled(!$ready,true,false).'></label><button type="submit" class="button" name="operation" value="'.esc_attr('schedule_activity_'.$key).'" '.disabled(!$ready,true,false).'>Programmer</button>';}echo '<button type="button" class="button draft-owned-detach" data-item="'.esc_attr($id).'" data-key="'.esc_attr($key).'" data-nonce="'.esc_attr(wp_create_nonce('cel_workshop_remove_owned_'.$id.'_'.$key.'_detach')).'">Dissocier</button></div></div>';}echo '</details>';}
  echo '<details open class="draft-pub-card draft-story-extra-activities draft-linked-white draft-activity-fold"><summary><h3>Activités complémentaires</h3><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></summary><div class="cel-estimate" data-extra-activity-estimate></div><div id="cel-activity-rows">';
  $keys=array_unique(array_merge(array_keys((array)($d['illustrations']??[])),array_keys((array)($d['activities']??[]))));
  foreach($keys as $key)if($key!==$cover&&!str_starts_with($key,'book-')&&empty($d['detached_activity_keys'][$key])&&(!isset($d['illustrations'][$key])||!array_key_exists('activity',$d['illustrations'][$key])||!empty($d['illustrations'][$key]['activity']))){
   self::activity_row($d,$key,true,self::activities_url(['story'=>$id,'activity_key'=>$key]));
   if(!empty($d['activities'][$key]['title'])){ $state=self::publication_activity_state($d,$key);echo '<div class="draft-owned-detach-wrap">';if($state['ready']&&$state['pct']===100&&!in_array($state['post_status'],['publish','future'],true))echo '<button type="submit" class="button button-primary draft-linked-publish" name="operation" value="'.esc_attr('publish_activity_'.$key).'">Publier</button>';echo '<button type="button" class="button draft-owned-detach" data-item="'.esc_attr($id).'" data-key="'.esc_attr($key).'" data-nonce="'.esc_attr(wp_create_nonce('cel_workshop_remove_owned_'.$id.'_'.$key.'_detach')).'">Dissocier</button></div>';}
  }
  echo '</div><div class="draft-linked-activity-list"></div><dialog class="draft-file-dialog draft-activity-quick-create" aria-label="Nouvelle activité"><div class="draft-file-dialog-head"><h3>Nouvelle activité</h3><button type="button" class="button draft-quick-activity-cancel" aria-label="Fermer">×</button></div><label>Titre de l’activité<input type="text" class="draft-quick-activity-title" placeholder="Ex. Fabriquer un masque de renard"></label><label>Type d’activité<select class="draft-quick-activity-type"></select></label><label>Consigne / idée (facultatif)<textarea class="draft-quick-activity-note" rows="3" placeholder="Ce que l’enfant devra faire…"></textarea></label><div class="draft-quick-media-grid"><div class="draft-quick-media" data-quick-media="image"><strong class="draft-quick-media-label">Fichier de l’activité</strong><div class="draft-quick-media-preview">Aucun fichier sélectionné</div><div class="draft-quick-media-buttons"><button type="button" class="button draft-quick-media-pick">Choisir un fichier</button><button type="button" class="button draft-quick-media-remove" hidden>Retirer</button></div></div><div class="draft-quick-media" data-quick-media="model"><strong class="draft-quick-media-label">Réponse / solution</strong><div class="draft-quick-media-preview">Aucun fichier sélectionné</div><div class="draft-quick-media-buttons"><button type="button" class="button draft-quick-media-pick">Choisir un fichier</button><button type="button" class="button draft-quick-media-remove" hidden>Retirer</button></div></div></div><small>Classement et lien avec l’histoire automatiques. Les fichiers restent facultatifs.</small><div class="draft-dialog-actions"><button type="button" class="button draft-quick-activity-cancel">Annuler</button><button type="button" class="button button-primary draft-quick-activity-confirm">Créer le brouillon</button></div></dialog><template id="cel-activity-template">';self::activity_row($d,'activity-placeholder',true);echo '</template>';
  $chosen=self::associated_activity_ids($d);
  $owned=[];foreach((array)($d['activities']??[]) as $a)if(!empty($a['post_id']))$owned[]=absint($a['post_id']);
  $chosen=array_values(array_diff($chosen,$owned));
  echo '<div class="draft-linked-activity-values" hidden>';
  foreach($chosen as $linkedId)echo '<input type="hidden" name="audio_publish_activities[]" value="'.esc_attr($linkedId).'">';
  echo '</div><p class="description">Les activités non prêtes restent privées.</p></details>';
  self::published_activity_picker($chosen,$owned,$id);
  echo '<dialog class="draft-file-dialog draft-activity-editor-dialog" aria-label="Fiche activité"><div class="draft-file-dialog-head"><h3>Fiche activité</h3><button type="button" class="button draft-activity-editor-close" aria-label="Fermer">×</button></div><iframe title="Éditeur de l’activité" class="draft-activity-editor-frame" src="about:blank"></iframe><div class="draft-dialog-actions"><button type="button" class="button button-primary draft-activity-editor-close">Revenir à l’histoire</button></div></dialog>';
 }
 static function publication_activity_state($d,$key){
  $a=self::activity_defaults($d,$key);$pid=absint($a['post_id']??0);
  $postStatus=$pid&&get_post_type($pid)==='cel_coloriage'?get_post_status($pid):'';
  $groups=self::workflow_groups($d);
  $group=isset($groups['act-'.$key])?'act-'.$key:(isset($groups['ill-'.$key])?'ill-'.$key:'');
  $stats=$group?self::workflow_stats($d,[$group=>$groups[$group]]):self::workflow_stats($d,['act-'.$key=>[self::activity_drawing_title($a),self::activity_drawing_steps($a['type'])]]);
  $valid=in_array($a['status'],['ready','published'],true)&&trim($a['title'])!==''&&($a['image']||$a['pdf']);
  $ready=$valid&&(!$stats['total']||$stats['done']===$stats['total'])&&$postStatus!=='trash';
  $pct=$stats['total']?$stats['pct']:($valid?100:0);
  $label=self::statuses()[$a['status']]??'En préparation';
  if($postStatus==='publish'){$pct=100;$label='Publié';}
  elseif($postStatus==='future'){$pct=100;$label='Programmé';}
  elseif($ready)$label='Prêt à publier';
  elseif($valid)$label='Étapes à valider';
  elseif($pct===100)$label='Fichier ou validation finale manquante';
  return ['ready'=>$ready,'pct'=>$pct,'label'=>$label,'post_status'=>$postStatus,'done'=>in_array($postStatus,['publish','future'],true)?$stats['total']:$stats['done'],'total'=>$stats['total']];
 }


 static function characters_url($args=[]){return add_query_arg(array_merge(['page'=>self::CHARACTER_SLUG],$args),admin_url('admin.php'));}
 static function story_character_ids($d){
  if(array_key_exists('story_characters',$d))return self::publication_relation_ids($d['story_characters'],'cel_personnage');
  return self::publication_relation_ids(array_merge((array)($d['audio_publication']['characters']??[]),self::publication_linked_ids($d,'cel_personnage')),'cel_personnage');
 }
 static function story_character_picker($d){
  $chosen=self::story_character_ids($d);
  echo '<section class="draft-story-character-picker draft-pub-picker"><input type="hidden" name="story_characters_present" value="1"><h3>Personnages de l’histoire</h3><input type="search" class="draft-pub-search" placeholder="Rechercher un personnage…" aria-label="Rechercher un personnage"><div class="draft-pub-pick-list">';
  foreach(get_posts(['post_type'=>'cel_personnage','post_status'=>['publish','draft','pending','private','future'],'numberposts'=>-1,'orderby'=>'title','order'=>'ASC']) as $p){
   if(!current_user_can('read_post',$p->ID))continue;$image=absint(get_post_meta($p->ID,'_cel_section_image_identite',true))?:get_post_thumbnail_id($p->ID);
   echo '<label class="draft-pub-pick draft-pub-character"><span class="draft-pub-character-thumb">'.($image?wp_get_attachment_image($image,'thumbnail',false,['loading'=>'lazy']):'<span class="dashicons dashicons-admin-users"></span>').'</span><span class="draft-pub-character-copy"><strong>'.esc_html($p->post_title?:'Personnage sans nom').'</strong><small>'.esc_html($p->post_status==='publish'?'Publié':'En préparation').'</small></span><input type="checkbox" name="story_characters[]" value="'.esc_attr($p->ID).'" '.checked(in_array($p->ID,$chosen,true),true,false).'></label>';
  }
  echo '</div><a class="button" href="'.esc_url(self::characters_url(['new'=>1])).'" target="_blank" rel="noopener">+ Créer un personnage</a></section>';
 }
 static function character_editor_groups(){
  $groups=Celestin_Fields::DEFINITIONS['cel_personnage'];
  $groups['univers']=['Description'=>reset($groups['univers'])];
  unset($groups['physique']['Portrait physique']['particularite']);
  $groups['caractere']['Particularités (facultatif)']=['particularite'=>'Signes distinctifs'];
  return $groups;
 }
 static function character_step_groups(){
  $groups=[];
  foreach(self::character_editor_groups() as $slug=>$sections){
   $title=array_key_first($sections);$steps=[];
   foreach($sections as $fields)foreach($fields as $key=>$label)$steps['field_'.$key]=$label.($key==='particularite'?' (facultatif)':'');
   $groups[$slug]=[$title,$steps];
  }

  $groups['caractere'][1]['extras_review']='Vérifier les particularités personnalisées (facultatif)';
  $groups['album']=['Album photo',[]];
  $groups['family']=['Famille et relations',['family_review'=>'Vérifier les liens familiaux et amicaux']];
  $groups['relations']=['Associations',['relation_places'=>'Vérifier les lieux associés','relation_books'=>'Vérifier les livres associés','relation_stories'=>'Vérifier les mini-histoires associées']];
  $groups['publication']=['Mise en ligne',['check'=>'Vérifier la fiche avant publication']];
  return $groups;
 }
 static function character_steps(){
  $steps=[];foreach(self::character_step_groups() as $group)$steps+=$group[1];return $steps;
 }
 static function character_states($p){
  $raw=$p?(array)get_post_meta($p->ID,'_cel_character_workflow',true):[];$states=[];
  // Only saved workflow statuses count. Field contents never validate a step.
  foreach(self::character_steps() as $key=>$label)$states[$key]=isset(self::editorial_statuses()[$raw[$key]??''])?$raw[$key]:'todo';
  return $states;
 }
 static function character_album_stats($id){
  $rows=$id?Celestin_Town::album_draft($id):[];foreach(Celestin_Town::shared_album($id,true) as $entry)$rows[]=$entry['row'];
  $done=0;$total=count($rows)*count(Celestin_Town::album_steps());foreach($rows as $row)$done+=count(array_filter(Celestin_Town::album_workflow($row),static fn($state)=>$state==='validated'));
  return ['done'=>$done,'total'=>$total,'pct'=>$total?(int)round(100*$done/$total):0];
 }
 static function character_workflow_panel($states,$stats){
  echo '<section class="draft-pub-card draft-character-workflow"><div class="draft-activity-workflow-heading"><h3 class="draft-character-workflow-title">Étapes de création</h3><strong class="draft-character-workflow-percent">'.esc_html($stats['pct']).'%</strong></div><div class="draft-workflow-meter"><span style="width:'.esc_attr($stats['pct']).'%"></span></div><p class="draft-character-count">'.esc_html($stats['done'].' / '.$stats['total'].' étapes validées').'</p>';
  foreach(self::character_step_groups() as $slug=>$info){
   $done=count(array_filter(array_intersect_key($states,$info[1]),static fn($state)=>$state==='validated'));
   echo '<section class="draft-character-workflow-group" data-character-group="'.esc_attr($slug).'"'.(in_array($slug,['identite','univers'],true)?'':' hidden').'><div class="draft-character-group-head"><strong>'.esc_html($info[0]).'</strong><small>'.esc_html($done.' / '.count($info[1])).'</small></div>';
   if($slug==='album')echo '<div class="draft-character-album-workflows"></div><p class="draft-character-album-workflow-empty">Aucune illustration à préparer.</p>';
   foreach($info[1] as $step=>$label){
    $state=$states[$step]??'todo';
    echo '<label class="draft-workflow-row draft-character-step"><span>'.esc_html($label).'</span><select class="draft-editorial-status draft-workflow-state" name="'.esc_attr('workflow[act-character]['.$step.']').'" data-status="'.esc_attr($state).'" aria-label="'.esc_attr($label).'">';
    foreach(self::editorial_statuses() as $value=>$name)echo '<option value="'.esc_attr($value).'" '.selected($state,$value,false).'>'.esc_html($value==='review'?'À vérifier':$name).'</option>';
    echo '</select></label>';
   }
   echo '</section>';
  }
  echo '</section>';
 }
 static function character_stats($p){$states=self::character_states($p);$private=$p&&$p->ID?(array)get_post_meta($p->ID,'_cel_character_private',true):[];$part=$private['_cel_f_particularite']??($p&&$p->ID?get_post_meta($p->ID,'_cel_f_particularite',true):'');if(trim((string)$part)==='')unset($states['field_particularite']);$extras=$private['_cel_f_extras']??($p&&$p->ID?get_post_meta($p->ID,'_cel_f_extras',true):[]);if(!array_filter((array)$extras,static fn($row)=>is_array($row)&&trim((string)($row['label']??''))!==''))unset($states['extras_review']);$done=count(array_filter($states,static fn($v)=>$v==='validated'));return ['done'=>$done,'total'=>count($states),'pct'=>(int)round(100*$done/count($states))];}
 static function character_workspace(){
  $id=absint($_GET['character']??0);
  if($id||isset($_GET['new'])){self::character_editor($id);return;}
  $posts=get_posts(['post_type'=>'cel_personnage','post_status'=>['publish','draft','pending','private','future'],'numberposts'=>-1,'orderby'=>'modified','order'=>'DESC']);
  $q=sanitize_text_field(wp_unslash($_GET['q']??''));$filter=sanitize_key($_GET['status']??'');if(!in_array($filter,['','draft','publish'],true))$filter='';$counts=[''=>0,'draft'=>0,'publish'=>0];foreach($posts as $candidate){if(!current_user_can('edit_post',$candidate->ID)||($q!==''&&mb_stripos($candidate->post_title,$q)===false))continue;$counts['']++;$counts[$candidate->post_status==='publish'?'publish':'draft']++;}
  echo '<div class="draft-list-tools"><a class="button button-primary" href="'.esc_url(self::characters_url(['new'=>1])).'">+ Nouveau personnage</a><form method="get" class="draft-filters"><input type="hidden" name="page" value="'.esc_attr(self::CHARACTER_SLUG).'"><label class="draft-filter-field">Recherche<input type="search" name="q" value="'.esc_attr($q).'" placeholder="Nom du personnage"></label><input type="hidden" name="status" value="'.esc_attr($filter).'"><button class="button">Filtrer</button></form>';self::workspace_view_switch('characters');echo '</div><style>.cel-drafts .draft-character-status-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 16px;padding:5px 0;border-bottom:1px solid #ded5c9}.cel-drafts nav.draft-character-status-tabs>a{display:inline-flex;align-items:center;gap:8px;padding:7px 12px;border-radius:8px;text-decoration:none;color:#786354;font-size:13px;font-weight:500!important}.cel-drafts nav.draft-character-status-tabs>a.is-active{background:#eadbc6;color:#75421f;font-weight:500!important}.cel-drafts .draft-character-status-tabs small{font-size:11px;font-weight:500;background:#fff8ee;border-radius:12px;padding:2px 6px}</style><nav class="draft-character-status-tabs" aria-label="Statut des personnages">';foreach([''=>'Tous','draft'=>'En cours','publish'=>'Publiés'] as $key=>$label){$args=array_filter(['q'=>$q,'status'=>$key]);echo '<a class="'.($filter===$key?'is-active':'').'" href="'.esc_url(self::characters_url($args)).'"'.($filter===$key?' aria-current="page"':'').'>'.esc_html($label).' <small>'.(int)$counts[$key].'</small></a>';}echo '</nav><div class="draft-grid draft-workspace-grid draft-character-grid" data-workspace="characters">';
  $stories=get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>-1]);$links=[];
  foreach($stories as $story){$d=(array)get_post_meta($story->ID,self::META,true);foreach(self::story_character_ids($d) as $cid)$links[$cid][]=$story->post_title;}
  $count=0;foreach($posts as $p){if(!current_user_can('edit_post',$p->ID)||($q!==''&&mb_stripos($p->post_title,$q)===false)||($filter==='publish'&&$p->post_status!=='publish')||($filter==='draft'&&$p->post_status==='publish'))continue;$count++;
   $stats=self::character_stats($p);$pct=$stats['pct'];$published=$p->post_status==='publish';$stage=$published?'published':($pct===100?'ready':'production');$label=$published?'Publié':($pct===100?'Prêt à publier':($pct?'En préparation':'Brouillon'));$thumb=absint(get_post_meta($p->ID,'_cel_section_image_identite',true))?:get_post_thumbnail_id($p->ID);$url=self::characters_url(['character'=>$p->ID]);$species=Celestin_Fields::value($p->ID,'espece');
   echo '<article class="draft-panel draft-fold-card draft-story-card draft-character-card"><a class="draft-card-link draft-fold-main" href="'.esc_url($url).'"><div class="draft-story-card-heading"><div class="draft-story-card-title"><div class="draft-activity-card-title-copy"><h2>'.esc_html($p->post_title?:'Personnage sans nom').'</h2>'.($species?'<span class="draft-activity-card-subtitle">'.esc_html($species).'</span>':'').'</div>'.($thumb?'<span class="draft-story-card-thumb">'.wp_get_attachment_image($thumb,'thumbnail',false,['loading'=>'lazy']).'</span>':'').'</div><div class="draft-story-card-stages"><span class="draft-status" data-status="'.esc_attr($stage).'">'.esc_html($label).'</span></div></div><div class="draft-story-card-progress"><div class="draft-story-progress-line" data-complete="'.($pct===100?'true':'false').'"><span class="dashicons dashicons-admin-users"></span><span class="draft-story-progress-label">Création</span><span class="draft-story-progress-track"><span style="width:'.esc_attr($pct).'%"></span></span><strong>'.esc_html($pct).'%</strong></div></div><div class="draft-activity-card-origin"><span class="dashicons dashicons-book-alt"></span><div><small>'.count($links[$p->ID]??[]).' histoire(s) associée(s)</small></div></div></a><a class="draft-date" href="'.esc_url($url).'"><span>'.esc_html(get_the_modified_date('d/m/Y H:i',$p)).'</span></a>'.(current_user_can('delete_post',$p->ID)?self::workshop_trash_button('character',$p->ID):'').'</article>';
  }if(!$count)echo '<p>Aucun personnage trouvé.</p>';echo '</div>';self::workshop_trash_panel('character');
 }
 static function character_publication_panel($p,$stats){
  $published=$p->post_status==='publish';$id=$p->ID;
  echo '<section class="cel-form-panel draft-pub-card draft-character-publication" data-panel="publication" hidden><h3>Mise en ligne</h3><div class="draft-character-pub-status"><strong class="draft-pub-status" data-status="'.esc_attr($p->post_status).'">'.($published?'Publié sur le site':'Non publié').'</strong><span class="draft-character-percent">'.esc_html($stats['pct']).'%</span></div>';
  if($published)echo '<p><a class="button" target="_blank" rel="noopener" href="'.esc_url(get_permalink($id)).'">Voir la fiche publiée</a></p>';
  echo '<div class="draft-character-recap"><h3>Récapitulatif de la fiche</h3>';
  foreach(self::character_editor_groups() as $slug=>$sections){
   foreach($sections as $title=>$fields){
    echo '<details class="draft-character-recap-group"'.($slug==='identite'?' open':'').'><summary>'.esc_html($title).'</summary><dl>';
    foreach($fields as $key=>$label)echo '<div><dt>'.esc_html($label).'</dt><dd data-recap-field="'.esc_attr($key).'">'.esc_html(Celestin_Fields::value((int)$id,$key)?:'Non renseigné').'</dd></div>';
    echo '</dl></details>';
   }
  }
  echo '<details class="draft-character-recap-group"><summary>Particularités et relations</summary><dl><div><dt>Particularités personnalisées</dt><dd data-recap-count="extras">—</dd></div><div><dt>Relations manuelles</dt><dd data-recap-count="family">—</dd></div><div><dt>Contenus associés</dt><dd data-recap-count="relations">—</dd></div></dl></details>';
  echo '<div class="draft-character-recap-group draft-character-album-recap"><strong>Album photo</strong><p><span data-recap-count="album">'.(count(Celestin_Town::album_draft($id))+count(Celestin_Town::shared_album($id,true))).'</span> photo(s) dans l’atelier · <span data-recap-public-album>'.(count(Celestin_Town::album($id))+count(Celestin_Town::shared_album($id))).'</span> publiée(s)</p><button type="button" class="button draft-character-open-album">Gérer l’album</button><small>La mise en ligne de l’album est indépendante de la fiche.</small></div></div>';
  echo '<div class="draft-character-pub-actions"><h3>Publication de la fiche</h3><p class="draft-character-pub-check"></p><button type="submit" class="button button-primary draft-character-publish" name="operation" value="publish">'.($published?'Mettre à jour la fiche sur le site':'Publier le personnage').'</button></div></section>';
 }
 static function character_private_data($v,$id){
  $meta=[];foreach(Celestin_Fields::DEFINITIONS['cel_personnage'] as $sections)foreach($sections as $fields)foreach($fields as $key=>$label){$value=$v['cel_f'][$key]??'';$meta['_cel_f_'.$key]=is_string($value)?($key==='audio'?esc_url_raw($value):sanitize_textarea_field($value)):'';}
  foreach(array_keys(Celestin_Fields::DEFINITIONS['cel_personnage']) as $section){$image=absint($v['cel_section_images'][$section]??0);$meta['_cel_section_image_'.$section]=$image&&wp_attachment_is_image($image)?$image:0;}
  $meta['_thumbnail_id']=$meta['_cel_section_image_identite'];
  $extras=[];foreach((array)($v['cel_extra_label']??[]) as $i=>$label){$label=sanitize_text_field($label);if(!$label)continue;$category=$v['cel_extra_category'][$i]??'univers';$extras[]=['category'=>in_array($category,['identite','physique','caractere','univers'],true)?$category:'univers','label'=>$label,'value'=>sanitize_textarea_field($v['cel_extra_value'][$i]??'')];if(count($extras)>=150)break;}
  $meta['_cel_f_extras']=$extras;
  $links=[];foreach((array)($v['cel_family_cards']??[]) as $other=>$kinds){$other=absint($other);if(!$other||$other===$id||get_post_type($other)!=='cel_personnage'||!current_user_can('edit_post',$other))continue;foreach((array)$kinds as $kind)if(is_string($kind)&&isset(Celestin_Fields::KINDS[$kind]))$links[$kind.':'.$other]=['kind'=>$kind,'id'=>$other];}
  foreach((array)get_post_meta($id,'_cel_family_links',true) as $old){$other=absint($old['id']??0);$kind=$old['kind']??'';if($other&&!current_user_can('edit_post',$other)&&isset(Celestin_Fields::KINDS[$kind]))$links[$kind.':'.$other]=$old;}
  $meta['_cel_family_links']=array_values($links);
  $relations=[];foreach(['cel_lieu','cel_livre','cel_histoire','cel_coloriage'] as $type){$ids=array_slice(array_unique(array_filter(array_map('absint',(array)($v['cel_relation'][$type]??[])))),0,100);$relations[$type]=array_values(array_filter($ids,static fn($related)=>$related!==$id&&get_post_type($related)===$type));}
  $previous=(array)get_post_meta($id,'_cel_relations',true);$relations['cel_personnage']=$previous['cel_personnage']??[];$meta['_cel_relations']=$relations;
  return $meta;
 }
 static function character_editor($id){
  $p=$id?get_post($id):new WP_Post((object)['ID'=>0,'post_type'=>'cel_personnage','post_title'=>'','post_status'=>'draft']);
  if(!$p||$p->post_type!=='cel_personnage'||($id&&(!current_user_can('edit_post',$id)||$p->post_status==='trash')))wp_die('Personnage introuvable.');
  $published=$p->post_status==='publish';$stats=self::character_stats($p);$states=self::character_states($p);$albumStats=self::character_album_stats($id);
  $private=$id?(array)get_post_meta($id,'_cel_character_private',true):[];
  $overlay=static function($value,$objectId,$key,$single)use($id,$private){return (int)$objectId===(int)$id&&array_key_exists($key,$private)?[$private[$key]]:$value;};
  if($private){add_filter('get_post_metadata',$overlay,10,4);$p=clone $p;$p->post_title=trim(($private['_cel_f_prenom']??'').' '.($private['_cel_f_nom']??''))?:$p->post_title;}
  wp_enqueue_media();wp_enqueue_style('cel-workshop-character-fields',plugins_url('../assets/fields.css',__FILE__),[],(string)filemtime(__DIR__.'/../assets/fields.css'));wp_enqueue_script('cel-workshop-character-fields',plugins_url('../assets/fields.js',__FILE__),['jquery'],(string)filemtime(__DIR__.'/../assets/fields.js'),true);
  echo '<p class="draft-story-back draft-story-back-button"><a class="draft-back button" href="'.esc_url(self::characters_url()).'">← Tous mes personnages</a></p>';
  if(isset($_GET['saved']))echo '<div class="notice notice-success inline"><p>Fiche enregistrée.</p></div>';if(isset($_GET['error']))echo '<div class="notice notice-warning inline"><p>Valide toutes les étapes, le nom et le portrait avant de publier.</p></div>';
  echo '<form method="post" class="draft-character-form inside" action="'.esc_url(admin_url('admin-post.php')).'" data-live="'.($published?'true':'false').'">';
  wp_nonce_field('cel_workshop_character_save');wp_nonce_field('cel_fields_save','cel_fields_nonce');
  echo '<div class="draft-story-title-card draft-character-title-card"><div class="draft-character-portrait">';Celestin_Fields::section_image($p,'identite','Identité');echo '</div><h2 class="cel-person-live-name">'.esc_html($p->post_title?:'Nouveau personnage').'</h2><div class="draft-story-top-progress draft-character-top-progress"><span class="draft-format-icon" title="Avancement de la fiche personnage" aria-label="Fiche personnage"><span class="dashicons dashicons-admin-users" aria-hidden="true"></span><small class="draft-character-percent">'.esc_html($stats['pct']).'%</small></span><span class="draft-format-icon" title="Avancement de l’album photo" aria-label="Album photo"><span class="dashicons dashicons-format-gallery" aria-hidden="true"></span><small class="draft-character-album-percent" data-done="'.esc_attr($albumStats['done']).'" data-total="'.esc_attr($albumStats['total']).'">'.esc_html($albumStats['pct']).'%</small></span></div></div>';
  echo '<input type="hidden" name="action" value="cel_workshop_character_save"><input type="hidden" name="character_id" value="'.esc_attr($id).'"><div class="cel-form-tabs draft-main-nav" role="tablist">';
  $groups=self::character_editor_groups();$tabs=[];foreach($groups as $slug=>$group)if($slug!=='univers')$tabs[$slug]=array_key_first($group);$tabs+=['album'=>'Album photo','family'=>'Famille et relations','relations'=>'Associations','publication'=>'Mise en ligne'];
  foreach($tabs as $slug=>$label)echo '<button type="button" role="tab" data-tab="'.esc_attr($slug).'" class="cel-form-tab'.($slug==='identite'?' active':'').'" aria-selected="'.($slug==='identite'?'true':'false').'">'.esc_html($label).'</button>';
  echo '</div><div class="draft-panel draft-character-editor"><div class="draft-shared-activities-layout"><div class="draft-character-main">';
  foreach($groups as $slug=>$group){if($slug==='univers')continue;echo '<section class="cel-form-panel draft-pub-card" data-panel="'.esc_attr($slug).'"'.($slug==='identite'?'':' hidden').'>';if($slug==='caractere')echo '<div class="draft-character-subtabs" role="tablist" aria-label="Personnalité"><button type="button" class="active" role="tab" data-character-subtab="personality" aria-selected="true">1. Personnalité</button><button type="button" role="tab" data-character-subtab="particularities" aria-selected="false">2. Particularités <small>Facultatif</small></button></div>';foreach($group as $title=>$fields){$sub=$slug==='caractere';$optional=isset($fields['particularite']);if($sub)echo '<div data-character-subpanel="'.($optional?'particularities':'personality').'"'.($optional?' hidden':'').'>';echo '<h3>'.esc_html($title).'</h3><div class="cel-field-grid">';foreach($fields as $key=>$label)Celestin_Fields::field($p,$key,$label);echo '</div>';if($slug!=='identite'&&!$optional)Celestin_Fields::section_image($p,$slug,$title);if($optional){ob_start();Celestin_Fields::extras($p);$extrasHtml=ob_get_clean();echo str_replace('<section class="cel-form-panel" data-panel="extras" hidden>','<section class="draft-character-custom-particularities">',$extrasHtml);}if($sub)echo '</div>';}if($slug==='identite'){echo '</section><section class="cel-form-panel draft-pub-card draft-character-universe-block" data-panel="identite">';foreach($groups['univers'] as $title=>$fields){echo '<h3>'.esc_html($title).'</h3><div class="cel-field-grid">';foreach($fields as $key=>$label)Celestin_Fields::field($p,$key,$label);echo '</div>';Celestin_Fields::section_image($p,'univers',$title);}}echo '</section>';}
  echo '<section class="cel-form-panel draft-pub-card" data-panel="album" hidden><h3>Album photo</h3>';Celestin_Town::album_box($p,true);echo '</section>';Celestin_Fields::family_panel($p);Celestin_Fields::relations($p);
  self::character_publication_panel($p,$stats);echo '</div><aside class="draft-character-side">';self::character_workflow_panel($states,$stats);echo '</aside></div><div class="draft-savebar"><div class="draft-save-actions"><span class="draft-character-save-state draft-autosave-indicator" role="status" aria-live="polite">'.($private?'Modifications enregistrées · non publiées':($id?'Enregistrement automatique':'Nouveau brouillon')).'</span><button type="submit" class="button button-primary" name="operation" value="save">Enregistrer les modifications</button>' .'</div></div></div></form>';
  echo '<script>document.addEventListener("DOMContentLoaded",()=>{const f=document.querySelector(".draft-character-form");if(!f)return;const state=f.querySelector(".draft-character-save-state"),fields=[...f.querySelectorAll(".draft-workflow-state")],id=f.elements.character_id,live=f.dataset.live==="true";const snap=()=>{const p=new URLSearchParams(new FormData(f));p.sort();return p;};let saved=snap().toString(),busy=null,leaving=false;f.addEventListener("cel:album-saved",e=>{const previous=new URLSearchParams(saved);for(const key of [...new Set(previous.keys())])if(key.startsWith("cel_album["))previous.delete(key);for(const [key,value] of e.detail.snapshot)previous.append(key,value);previous.sort();saved=previous.toString();const count=f.querySelector("[data-recap-public-album]");if(count)count.textContent=e.detail.public_count;});f.querySelector(".draft-character-open-album")?.addEventListener("click",()=>f.querySelector("[data-tab=album]").click());function syncCharacterSteps(){const active=f.querySelector(".cel-form-tab[aria-selected=true]")?.dataset.tab||"identite";f.querySelectorAll(".draft-character-workflow-group").forEach(group=>group.hidden=group.dataset.characterGroup!==active&&!(active==="identite"&&group.dataset.characterGroup==="univers"));}f.addEventListener("click",e=>{if(e.target.closest(".cel-form-tab"))syncCharacterSteps();});function refresh(){syncCharacterSteps();const name=[f.querySelector("#cel_f_prenom").value,f.querySelector("#cel_f_nom").value].map(v=>v.trim()).filter(Boolean).join(" ");document.querySelector(".cel-person-live-name").textContent=name||"Nouveau personnage";fields.forEach(el=>el.dataset.status=el.value);const hasExtras=[...f.querySelectorAll("input[name=\"cel_extra_label[]\"]")].some(el=>el.value.trim());const counted=fields.filter(el=>el.name==="workflow[act-character][extras_review]"?hasExtras:el.name!=="workflow[act-character][field_particularite]"||String(f.elements.namedItem("cel_f[particularite]")?.value||"").trim());const done=counted.filter(el=>el.value==="validated").length,pct=Math.round(100*done/counted.length);f.querySelectorAll(".draft-character-percent").forEach(el=>el.textContent=pct+"%");const album=f.querySelector("[data-tab=album]").getAttribute("aria-selected")==="true",albumBadge=f.querySelector(".draft-character-album-percent"),panelDone=album?Number(albumBadge.dataset.done||0):done,panelTotal=album?Number(albumBadge.dataset.total||0):counted.length,panelPct=panelTotal?Math.round(100*panelDone/panelTotal):0;f.querySelector(".draft-character-workflow-title").textContent=album?"Étapes de création · Album":"Étapes de création";f.querySelector(".draft-character-workflow-percent").textContent=panelPct+"%";f.querySelector(".draft-workflow-meter span").style.width=panelPct+"%";f.querySelector(".draft-character-count").textContent=panelDone+" / "+panelTotal+" étapes validées";f.querySelectorAll(".draft-character-workflow-group").forEach(group=>{if(group.dataset.characterGroup==="album")return;const steps=[...group.querySelectorAll(".draft-workflow-state")];const sub=f.querySelector("[data-character-subtab][aria-selected=true]")?.dataset.characterSubtab;steps.forEach(el=>{if(group.dataset.characterGroup==="caractere")el.closest(".draft-workflow-row").hidden=(sub==="particularities")!==(["workflow[act-character][field_particularite]","workflow[act-character][extras_review]"].includes(el.name));});const visibleSteps=steps.filter(el=>!el.closest(".draft-workflow-row").hidden&&counted.includes(el));group.querySelector(".draft-character-group-head small").textContent=visibleSteps.filter(el=>el.value==="validated").length+" / "+visibleSteps.length;let unlocked=true;steps.forEach(el=>{el.closest(".draft-workflow-row").dataset.future=String(!unlocked&&el.value!=="validated");if(el.value!=="validated")unlocked=false;});});const button=f.querySelector(".draft-character-publish"),hasPortrait=!!Number(f.elements.namedItem("cel_section_images[identite]").value);if(button)button.disabled=pct!==100||!name||!hasPortrait;const check=f.querySelector(".draft-character-pub-check");if(check)check.textContent=pct===100&&name&&hasPortrait?"Fiche prête pour la mise en ligne.":"Valide les étapes et renseigne le nom et le portrait avant de publier.";if(f.querySelector("[data-tab=publication]").getAttribute("aria-selected")==="true"){f.querySelectorAll("[data-recap-field]").forEach(el=>{const value=f.elements.namedItem("cel_f["+el.dataset.recapField+"]")?.value||"";el.textContent=value.trim()?(el.dataset.recapField==="audio"?"Fichier audio sélectionné":value):"Non renseigné";});const counts={extras:[...f.querySelectorAll(".cel-extra-row")].filter(el=>el.querySelector("input")?.value.trim()).length,family:[...f.querySelectorAll(".cel-family-selects select")].filter(el=>el.value).length,relations:f.querySelectorAll("[data-panel=relations] input[type=checkbox]:checked").length,album:f.querySelectorAll("#cel-album-rows .cel-album-row").length+f.querySelectorAll(".cel-album-shared-card").length};f.querySelectorAll("[data-recap-count]").forEach(el=>el.textContent=counts[el.dataset.recapCount]??0);}}f.addEventListener("click",e=>{const tab=e.target.closest("[data-character-subtab]");if(!tab)return;f.querySelectorAll("[data-character-subtab]").forEach(b=>{b.classList.toggle("active",b===tab);b.setAttribute("aria-selected",String(b===tab));});f.querySelectorAll("[data-character-subpanel]").forEach(p=>p.hidden=p.dataset.characterSubpanel!==tab.dataset.characterSubtab);refresh();});const characterFieldSteps=fields.filter(el=>el.name.startsWith("workflow[act-character][field_")).map(el=>({step:el,field:f.elements.namedItem("cel_f["+el.name.slice("workflow[act-character][field_".length,-1)+"]")})).filter(item=>item.field);const fieldValue=field=>String(field.value??"").trim();const previousValues=new Map();function checkFilledCharacterFields(initial=false){for(const {step,field} of characterFieldSteps){const value=fieldValue(field),previous=previousValues.get(field);if(initial){if(value&&["todo","working"].includes(step.value))step.value="review";}else if(value!==previous){if(value&&["todo","working"].includes(step.value))step.value="review";else if(!value&&step.value==="review")step.value="todo";}previousValues.set(field,value);}}const extrasStep=fields.find(el=>el.name==="workflow[act-character][extras_review]");let lastExtras=null;function checkExtras(){const rows=[...f.querySelectorAll(".cel-extra-row")].map(row=>[row.querySelector("select")?.value||"",...Array.from(row.querySelectorAll("input"),el=>el.value.trim())]).filter(row=>row[1]);const current=JSON.stringify(rows);if(extrasStep&&current!==lastExtras){if(rows.length&&rows.every(row=>row[2])&&["todo","working"].includes(extrasStep.value))extrasStep.value="review";else if(!rows.length&&extrasStep.value==="review")extrasStep.value="todo";lastExtras=current;}}checkFilledCharacterFields(true);checkExtras();const refreshCharacterFields=()=>{checkFilledCharacterFields();checkExtras();refresh();};f.addEventListener("input",refreshCharacterFields);f.addEventListener("change",refreshCharacterFields);async function flush(){if(busy){await busy;return flush();}const data=snap(),key=data.toString();if(key===saved)return true;state.textContent="Enregistrement…";busy=(async()=>{try{const res=await fetch(ajaxurl,{method:"POST",credentials:"same-origin",body:data}),j=await res.json();if(!j.success)throw Error();if(!Number(id.value)&&j.data?.id){id.value=j.data.id;const url=new URL(location.href);url.searchParams.delete("new");url.searchParams.set("character",id.value);history.replaceState(null,"",url);f.querySelectorAll(".cel-album-save").forEach(b=>b.disabled=false);}saved=snap().toString()===key?key:(()=>{const p=new URLSearchParams(key);p.set("character_id",id.value);p.sort();return p.toString();})();state.textContent=snap().toString()!==saved?"Modifications à enregistrer…":live&&j.data?.pending?"✓ Enregistré automatiquement · modifications privées":"✓ Enregistré automatiquement";return true;}catch(e){state.textContent="Enregistrement impossible";return false;}})();try{return await busy;}finally{busy=null;}}f.celFlushCharacter=flush;f.celWaitCharacter=()=>busy||Promise.resolve(true);setInterval(()=>{refreshCharacterFields();if(!leaving&&!busy&&f.dataset.albumBusy!=="true")void flush();},1800);f.addEventListener("submit",async e=>{if(leaving)return;e.preventDefault();const button=e.submitter;if(button?.value!=="publish"){if(busy)await busy;await flush();return;}if(!confirm("Confirmer la mise en ligne ou la mise à jour de la fiche ?"))return;leaving=true;if(busy)await busy;f.requestSubmit(button);});window.addEventListener("beforeunload",e=>{if(!leaving&&(busy||snap().toString()!==saved)){e.preventDefault();e.returnValue="";}});refresh();});</script>';
  if($private)remove_filter('get_post_metadata',$overlay,10);
 }
 static function save_character(){
  $auto=wp_doing_ajax();if(!current_user_can('manage_options'))wp_die('Accès refusé.');check_admin_referer('cel_workshop_character_save');$v=wp_unslash($_POST);$id=absint($v['character_id']??0);$p=$id?get_post($id):null;$type=get_post_type_object('cel_personnage');
  if(!$type||!current_user_can($type->cap->edit_posts)||($id&&(!$p||$p->post_type!=='cel_personnage'||$p->post_status==='trash'||!current_user_can('edit_post',$id)))||(!$id&&!current_user_can($type->cap->create_posts)))wp_die('Accès refusé.');
  $live=$p&&$p->post_status==='publish';$publish=!$auto&&($v['operation']??'')==='publish';
  if(!isset($v['cel_fields_nonce'])||!wp_verify_nonce($v['cel_fields_nonce'],'cel_fields_save'))wp_die('Session expirée.');
  $name=trim(sanitize_text_field($v['cel_f']['prenom']??'').' '.sanitize_text_field($v['cel_f']['nom']??''));$states=[];foreach(self::character_steps() as $k=>$label){$state=sanitize_key($v['workflow']['act-character'][$k]??'todo');$states[$k]=isset(self::editorial_statuses()[$state])?$state:'todo';}
  $required=$states;if(trim((string)($v['cel_f']['particularite']??''))==='')unset($required['field_particularite']);if(!array_filter((array)($v['cel_extra_label']??[]),static fn($label)=>is_string($label)&&trim($label)!==''))unset($required['extras_review']);$complete=$name!==''&&self::media($v['cel_section_images']['identite']??0,'image')&&!in_array(false,array_map(static fn($v)=>$v==='validated',$required),true);
  if($publish&&!current_user_can($type->cap->publish_posts))wp_die('Accès refusé.');
  if($live&&(!$publish||!$complete)){
   $private=self::character_private_data($v,$id);$different=false;foreach($private as $key=>$value){$old=get_post_meta($id,$key,true);if($key==='_thumbnail_id'||str_starts_with($key,'_cel_section_image_'))$old=absint($old);if(is_array($value))$old=(array)$old;if($value!==$old){$different=true;break;}}if($different)update_post_meta($id,'_cel_character_private',wp_slash($private));else delete_post_meta($id,'_cel_character_private');update_post_meta($id,'_cel_character_workflow',$states);
   if(isset($v['cel_album_workshop'])&&wp_verify_nonce($v['cel_album_nonce']??'','cel_album_save'))update_post_meta($id,'_cel_character_album_draft',wp_slash(Celestin_Town::clean_album($v['cel_album']??[],true)));
   if($auto)wp_send_json_success(['id'=>$id,'pending'=>$different]);
   wp_safe_redirect(self::characters_url(['character'=>$id,'saved'=>1]+($publish?['error'=>1]:[])));exit;
  }
  $post=['post_type'=>'cel_personnage','post_title'=>$name?:($p?$p->post_title:'Personnage sans nom'),'post_status'=>$publish&&$complete?'publish':($p?$p->post_status:'draft')];if($id)$post['ID']=$id;
  $saved=wp_insert_post(wp_slash($post),true);if(is_wp_error($saved)||!$saved){if($auto)wp_send_json_error();wp_die('Enregistrement impossible.');}
  update_post_meta($saved,'_cel_character_workflow',$states);
  if($publish&&$complete)delete_post_meta($saved,'_cel_character_private');
  if($auto)wp_send_json_success(['id'=>$saved]);wp_safe_redirect(self::characters_url(['character'=>$saved,'saved'=>1]+($publish&&!$complete?['error'=>1]:[])));exit;
 }
 static function activities_url($args=[]){return add_query_arg(array_merge(['page'=>self::ACTIVITY_SLUG],$args),admin_url('admin.php'));}
 static function independent_activity_data($post,$editor=false){
  $id=$post?(int)$post->ID:0;
  $a=['title'=>$post?$post->post_title:'','resume'=>$post?(string)(get_post_meta($id,'_cel_f_resume',true)?:$post->post_excerpt):'','type'=>$id?(get_post_meta($id,'_cel_f_type',true)?:'Coloriage'):'Coloriage','image'=>$id?(absint(get_post_meta($id,'_cel_section_image_principal',true))?:get_post_thumbnail_id($id)):0,'model'=>$id?absint(get_post_meta($id,'_cel_section_image_modele_colore',true)):0,'presentation'=>$id?absint(get_post_meta($id,'_cel_activity_presentation',true)):0,'pdf'=>$id?(string)(get_post_meta($id,'_cel_pdf_url',true)?:get_post_meta($id,'_cel_f_pdf',true)):'','model_pdf'=>$id?(string)get_post_meta($id,'_cel_activity_solution_pdf',true):'','status'=>$id?(get_post_meta($id,'_cel_independent_activity_status',true)?:'idea'):'idea','terms'=>[],'relations'=>$id?(array)get_post_meta($id,'_cel_relations',true):[],'post_id'=>$id];
  if($post&&$post->post_status==='publish')$a['status']='published';
  if(!isset(self::statuses()[$a['status']]))$a['status']='idea';
  foreach(self::taxonomies() as $tax=>$label){$terms=$id&&is_object_in_taxonomy('cel_coloriage',$tax)?wp_get_object_terms($id,$tax,['fields'=>'ids']):[];$a['terms'][$tax]=is_wp_error($terms)?[]:array_map('intval',$terms);}
  $workflow=$id?(array)get_post_meta($id,'_cel_independent_activity_workflow',true):[];
  if($editor&&$id&&$post->post_status==='publish'){
   $private=get_post_meta($id,'_cel_independent_activity_private',true);
   if(is_array($private)&&isset($private['activity'],$private['workflow'])){$a=array_replace($a,(array)$private['activity']);$workflow=(array)$private['workflow'];}
  }
  return ['activities'=>['activity-independent'=>$a],'workflow'=>['act-activity-independent'=>$workflow]];
 }
 static function cover_activity_title($d,$fallback){
  $key=$d['covers']['audio_cover']??'';$title=trim((string)($d['illustrations'][$key]['title']??''));
  if($title!==''&&!in_array(mb_strtolower($title),['pochette audio','illustration principale'],true))return $title;
  return $fallback?:'Illustration sans titre';
 }

 static function is_cover_activity_post($pid){
  $owner=absint(get_post_meta($pid,'_cel_draft_source',true));$key=(string)get_post_meta($pid,'_cel_draft_activity_key',true);
  if(!$owner||!$key)return false;$source=(array)get_post_meta($owner,self::META,true);return $key==='book-front'||$key===($source['covers']['audio_cover']??'')||str_starts_with($key,'audio-cover-');
 }

 static function resolve_activity_associations($raw,$currentStory){
  $ids=[];foreach((array)$raw as $value){
   if(!is_scalar($value))continue;$value=(string)$value;
   if(preg_match('/^legacy:([0-9]+):([a-z0-9_-]+)$/D',$value,$m)){
    $owner=absint($m[1]);$key=sanitize_key($m[2]);
    if($owner===$currentStory)continue;
    $pid=self::materialize_activity_reference($owner,$key);
    if($pid)$ids[]=$pid;
   }elseif(ctype_digit($value))$ids[]=absint($value);
  }
  return array_values(array_filter(self::publication_relation_ids($ids,'cel_coloriage'),static fn($pid)=>!self::is_cover_activity_post($pid)&&(int)get_post_meta($pid,'_cel_draft_source',true)!==(int)$currentStory));
 }
 static function materialize_activity_reference($owner,$key){
  $story=self::get($owner);$typeObject=get_post_type_object('cel_coloriage');
  if(!$story||!current_user_can('edit_post',$owner)||!$typeObject||!current_user_can($typeObject->cap->edit_posts))return 0;
  $stored=(array)get_post_meta($owner,self::META,true);$d=self::shared_illustrations($stored);
  if(!isset($d['activities'][$key])||$key===($d['covers']['audio_cover']??'')||str_starts_with($key,'audio-cover-'))return 0;
  $a=self::activity_defaults($d,$key);if(!trim($a['title']))return 0;
  $pid=absint($a['post_id']??0);
  $valid=$pid&&get_post_type($pid)==='cel_coloriage'&&(int)get_post_meta($pid,'_cel_draft_source',true)===$owner&&get_post_meta($pid,'_cel_draft_activity_key',true)===$key;
  if(!$valid){
   $existing=get_posts(['post_type'=>'cel_coloriage','post_status'=>['draft','pending','private','publish','future','trash'],'numberposts'=>1,'fields'=>'ids','meta_query'=>[['key'=>'_cel_draft_source','value'=>$owner],['key'=>'_cel_draft_activity_key','value'=>$key]]]);
   $pid=$existing?absint($existing[0]):0;
  }
  if($pid){if(get_post_status($pid)==='trash'||!current_user_can('read_post',$pid))return 0;}
  else{
   $pid=wp_insert_post(wp_slash(['post_type'=>'cel_coloriage','post_status'=>'draft','post_title'=>$a['title'],'post_excerpt'=>$a['resume'],'meta_input'=>['_cel_draft_source'=>$owner,'_cel_draft_activity_key'=>$key]]),true);
   if(is_wp_error($pid)||!$pid)return 0;$pid=(int)$pid;
   foreach(['resume','type','pdf'] as $field)update_post_meta($pid,'_cel_f_'.$field,wp_slash($a[$field]??''));
   update_post_meta($pid,'_cel_pdf_url',$a['pdf']??'');update_post_meta($pid,'_cel_activity_solution_pdf',$a['model_pdf']??'');
   if($a['image']){update_post_meta($pid,'_cel_section_image_principal',$a['image']);set_post_thumbnail($pid,$a['image']);}
   if($a['model'])update_post_meta($pid,'_cel_section_image_modele_colore',$a['model']);
   $terms=!empty($a['custom_terms'])?$a['terms']:($d['terms']??[]);
   foreach($terms as $tax=>$termsIds)if(isset(self::taxonomies()[$tax])&&is_object_in_taxonomy('cel_coloriage',$tax))wp_set_object_terms($pid,array_map('intval',(array)$termsIds),$tax);
   update_post_meta($pid,'_cel_relations',(array)$a['relations']);
  }
  // The original activity remains authoritative: the draft post is its stable reference, not a second activity.
  if(empty($stored['activities'][$key]))$stored['activities'][$key]=$d['activities'][$key];
  $stored['activities'][$key]['post_id']=$pid;update_post_meta($owner,self::META,wp_slash($stored));return $pid;
 }
 static function associated_activity_ids($d){
  $ids=(array)($d['audio_publication']['activities']??[]);
  if(empty($d['shared_activity_associations_saved']))$ids=array_merge($ids,self::publication_linked_ids($d,'cel_coloriage'));
  $owned=[];foreach((array)($d['activities']??[]) as $a)if(!empty($a['post_id']))$owned[]=absint($a['post_id']);
  return array_values(array_filter(array_diff(self::publication_relation_ids($ids,'cel_coloriage'),$owned),static fn($pid)=>!self::is_cover_activity_post($pid)));
 }
 static function associated_activity_snapshot($pid){
  $post=get_post($pid);if(!$post||$post->post_type!=='cel_coloriage'||!current_user_can('read_post',$pid)||self::is_cover_activity_post($pid))return null;
  $owner=absint(get_post_meta($pid,'_cel_draft_source',true));$key=sanitize_key(get_post_meta($pid,'_cel_draft_activity_key',true));
  if($owner&&$key&&self::get($owner)){
   $d=(array)get_post_meta($owner,self::META,true);$a=self::activity_defaults($d,$key);$group=str_starts_with($key,'activity-')?'act-'.$key:'ill-'.$key;
  }else{$d=self::independent_activity_data($post);$key='activity-independent';$a=$d['activities'][$key];$group='act-'.$key;}
  $editable=current_user_can('edit_post',$pid)&&!in_array($post->post_status,['publish','future','trash'],true)&&(!$owner||current_user_can('edit_post',$owner));
   $steps=[];foreach(self::activity_drawing_steps($a['type']) as $step=>$label)$steps[]=['key'=>$step,'label'=>$label,'state'=>in_array($post->post_status,['publish','future'],true)?'validated':self::workflow_state($d,$group,$step),'editable'=>$editable&&!(str_starts_with($group,'ill-')&&$step==='coloring')];
  return ['activity'=>$a,'state'=>self::publication_activity_state($d,$key),'steps'=>$steps,'url'=>self::activities_url(['activity'=>$pid])];
 }
 static function save_associated_activity_workflows($currentStory,$d,$changes){
  $allowed=self::associated_activity_ids($d);
  foreach((array)$changes as $rawId=>$requested){
   $pid=absint($rawId);if(!in_array($pid,$allowed,true)||!is_array($requested)||!current_user_can('edit_post',$pid))continue;
   $post=get_post($pid);if(!$post||$post->post_type!=='cel_coloriage'||in_array($post->post_status,['publish','future','trash'],true)||self::is_cover_activity_post($pid))continue;
   $owner=absint(get_post_meta($pid,'_cel_draft_source',true));$key=sanitize_key(get_post_meta($pid,'_cel_draft_activity_key',true));
   if($owner){
    if($owner===$currentStory||!$key||!self::get($owner)||!current_user_can('edit_post',$owner))continue;
    $source=(array)get_post_meta($owner,self::META,true);if(!isset($source['activities'][$key])&&!isset($source['illustrations'][$key]))continue;
    $a=self::activity_defaults($source,$key);$group=str_starts_with($key,'activity-')?'act-'.$key:'ill-'.$key;
   }else{$source=self::independent_activity_data($post);$key='activity-independent';$group='act-'.$key;$a=$source['activities'][$key];}
   $states=[];$changed=false;
   foreach(self::activity_drawing_steps($a['type']) as $step=>$label){
    $before=self::workflow_state($source,$group,$step);$state=$before;
    if(isset($requested[$step])&&is_string($requested[$step])&&!(str_starts_with($group,'ill-')&&$step==='coloring')){
     $candidate=sanitize_key($requested[$step]);if(isset(self::editorial_statuses()[$candidate]))$state=$candidate;
    }
    $states[$step]=$state;if($state!==$before)$changed=true;
   }
   if(!$changed)continue;
   $complete=!in_array(false,array_map(static fn($state)=>$state==='validated',$states),true)&&trim($a['title'])!==''&&($a['image']||$a['pdf']);
   $status=$complete?'ready':(count(array_filter($states,static fn($state)=>$state!=='todo'))?'production':'idea');
   if($owner){
    $source['workflow'][$group]=array_replace((array)($source['workflow'][$group]??[]),$states);
    $a['status']=$status;$source['activities'][$key]=$a;update_post_meta($owner,self::META,wp_slash($source));
   }else{
    update_post_meta($pid,'_cel_independent_activity_workflow',$states);update_post_meta($pid,'_cel_independent_activity_status',$status);
   }
  }
 }
 static function estimate_assets(){ ?>
<style>
 .cel-drafts #cel-adaptation-fields>.bk-estimate-top{position:static!important;top:auto!important;margin:0 0 12px!important;width:100%;box-sizing:border-box;display:flex}.cel-drafts #cel-adaptation-fields>.bk-estimate-top[hidden]{display:none!important}.cel-drafts .cel-estimate{background:#f5e1cb!important;border:1px solid #e8c9a8!important;border-radius:8px;padding:10px 14px;box-sizing:border-box}.cel-estimate{margin:12px 0 4px;padding-top:10px;border-top:1px solid #e8dfd3;display:flex;align-items:center;gap:8px 20px;flex-wrap:wrap;color:#624a34}.cel-estimate>div{flex:1 1 125px}.cel-drafts [data-project-estimate]{background:#faf4eb;border:2px solid #e6d9c9;border-radius:8px;padding:10px 14px;margin:12px 20px 14px;box-shadow:none}.cel-drafts [data-project-estimate] .cel-estimate-actions{justify-content:flex-end}.cel-estimate[data-writing-estimate],.cel-estimate[data-activity-estimate],.draft-audio-header>[data-audio-estimate]{margin:12px 0;padding:12px 16px;border:1px solid #e8dfd3;border-radius:10px;background:#fff;box-shadow:0 2px 6px rgba(80,52,30,.075)}.draft-audio-header.is-publish-section>[data-audio-estimate]{display:none}.cel-task-time{display:inline!important;font-size:10px;font-weight:400;opacity:.7;margin-left:6px;white-space:nowrap}.cel-estimate small{display:block;color:#80664c;font-size:12px}.cel-estimate strong{font-size:15px}.cel-estimate .cel-estimate-actions{display:flex;gap:5px;flex:0 1 auto;flex-wrap:wrap}.cel-estimate .button{color:#75421f;border-color:#d8cbb9;background:#faf7f1}.cel-estimate-dialog{width:min(620px,92vw);max-height:85vh;overflow:auto;border:1px solid #ded2c3;border-radius:12px;padding:20px;color:#624a34;background:white}.cel-estimate-dialog-wide{width:min(900px,94vw);max-width:94vw;max-height:90vh;box-sizing:border-box}.cel-estimate-grid{display:flex;flex-direction:column;gap:12px;align-items:stretch;margin-top:16px}.cel-estimate-section{border:1px solid #e8dfd3;border-radius:9px;padding:12px;background:#fff;box-shadow:0 2px 6px #70533610;min-width:0}.cel-estimate-section h4{margin:0 0 12px;padding:8px 10px;background:#f8f4ed;border-radius:5px;font-size:14px;color:#75421f}.cel-estimate-section input[data-duration]{width:100px;flex-shrink:0}.cel-estimate-section .cel-estimate-result{font-size:12px}.cel-estimate-status{margin-top:14px;display:flex;flex-direction:column;gap:4px}.cel-estimate-status h4,.cel-estimate-status .cel-estimate-result{grid-column:1/-1}.cel-estimate-status label{border-bottom:1px solid #eee7df;padding-bottom:5px}.cel-estimate-dialog-wide footer{position:sticky;bottom:-20px;background:#fff;padding:12px 0;border-top:1px solid #e8dfd3}@media(max-width:1050px){.cel-estimate-grid,.cel-estimate-status{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:650px){.cel-estimate-grid,.cel-estimate-status{grid-template-columns:1fr}}.cel-estimate-dialog::backdrop{background:#30282066}.cel-estimate-dialog header{display:flex;justify-content:space-between;align-items:center;gap:8px}.cel-estimate-dialog h3{margin:0 0 10px;color:#75421f}.cel-estimate-dialog label{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:6px 0}.cel-estimate-dialog input{width:125px;max-width:45%}.cel-estimate-dialog details{border:1px solid #e8dfd3;padding:10px;border-radius:7px;margin:8px 0}.cel-estimate-dialog summary{cursor:pointer;background:#faf7f1;padding:5px}.cel-estimate-dialog footer{display:flex;justify-content:flex-end;gap:8px;margin-top:12px}.cel-estimate-dialog .cel-estimate-result{background:#faf7f1;padding:12px;border-radius:7px;margin-top:12px}.cel-estimate-dialog p{color:#80664c}
.cel-drafts .draft-activity-fold>summary{display:flex;align-items:center;gap:12px;cursor:pointer;list-style:none;color:#75421f}.cel-drafts .draft-activity-fold>summary::-webkit-details-marker{display:none}.cel-drafts .draft-activity-fold>summary h3{margin:0;flex:1}.cel-drafts .draft-activity-fold>summary>.dashicons{color:#75421f!important;flex:none;transition:transform .15s}.cel-drafts .draft-activity-fold:not([open])>summary>.dashicons{transform:rotate(-90deg)}.cel-drafts .draft-activity-fold[open]>summary{margin-bottom:14px}.cel-drafts .draft-activity-fold>summary:focus-visible{outline:2px solid #b39a75;outline-offset:3px}
</style>
<script>
(()=>{const defs=[
['Rédaction',[['idea','Recherche d’idées','1 à 2 j'],['write','Écriture de l’histoire','1 à 3 j'],['story_summary','Rédaction du résumé de l’histoire','< 1 h'],['story_reader','Lecture par un proche et retours','1 h'],['proof','Relecture et correction','1 j'],['approve','Validation du texte','1 j'],['adapt','Adaptation du texte','1 j'],['scenes','Délimiter les scènes','1 j']]],
['Dessin / Illustration',[['ai','Croquis / Recherche de référence','1 à 2 j'],['line','Tracé noir','3 à 4 j'],['flat','Couleurs en aplat','1 j'],['shade','Ombres et lumières','1 j'],['final','Finalisation','1 j'],['coloring','Export coloriage','< 1 min']]],
['Résumé audio',[['audio_text','Rédaction du résumé audio','< 1 h'],['summary_record','Enregistrement du résumé audio','< 1 h'],['summary_audio','Écoute et validation du résumé audio','< 1 h']]],
['Narration audio complète',[['audio_record','Enregistrement de la narration complète','1 à 2 j'],['audio','Écoute et validation de la narration complète','1 à 2 j']]],
['Activités',[['game_simple','Jeu simple','1 à 3 h'],['game_complex','Jeu complexe','1 à 2 j'],['activity_manual','Activité manuelle ou éducative','2 à 4 h']]],
['Mise en page du livre',[['rail','Construction du chemin de fer','1 à 3 j'],['parameters','Enregistrement des paramètres','1 h'],['design','Mise en page InDesign','1 à 2 j'],['review','Vérification de la mise en page','2 h']]],
['Rendu final',[['page_check','Vérification du nombre de pages',''],['pdf','Export et validation du PDF','1 h'],['points','Dans ce livre…','< 1 h'],['bat','Vérification du BAT','< 1 h']]],
['Mise en ligne',[['information','Vérification des informations','1 à 2 h'],['viewer','Vérification de la visionneuse','1 à 2 h'],['preview','Aperçu avant publication','1 à 2 h'],['publish','Validation de la mise en ligne','< 5 min']]]];
const defaults=Object.fromEntries(defs.flatMap(g=>g[1].map(t=>[t[0],t[2]]))),key='celestin-estimate-v1',num=x=>Math.max(0,Number(x)||0),fmt=x=>Number(x.toFixed(1)).toLocaleString('fr-FR'),esc=x=>String(x??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let settings={day:8,mid:30,eve:90,sat:0,sun:0,durations:{...defaults}};try{const s=JSON.parse(localStorage.getItem(key)||'{}');settings={...settings,...s,durations:{...defaults,...s.durations}};}catch(e){}
function save(){try{localStorage.setItem(key,JSON.stringify(settings));return true;}catch(e){return false;}}
function hours(value){const s=String(value??'').trim().toLowerCase().replace(/,/g,'.');if(!s)return null;const m=s.match(/^(<|moins de\s*)?\s*(\d+(?:\.\d+)?)\s*(?:[jh]\s*)?(?:à\s*(\d+(?:\.\d+)?)\s*)?(j(?:ours?)?|h(?:eures?)?|min(?:utes?)?)$/);if(!m)return null;let n=Number(m[2]);if(m[3])n=(n+Number(m[3]))/2;return n*(m[4][0]==='j'?num(settings.day):m[4][0]==='h'?1:1/60);}
function provisionalEntries(entries){const groups=new Map(),rest=[];for(const e of entries){const id=(e.id||'').split('/')[0],kind=e.provisionalKind||(id.startsWith('ill-')?'illustration':id.startsWith('act-')?'activity':'');if(!kind){rest.push(e);continue;}const group=id||kind;if(!groups.has(group))groups.set(group,{kind,entries:[]});groups.get(group).entries.push(e);}for(const {kind,entries:items} of groups.values()){if(items.every(e=>['todo','working','paused'].includes(e.state||'todo')))rest.push({key:'provisional_'+kind,state:'todo'});else rest.push(...items);}return rest;}
function measure(entries){entries=provisionalEntries(entries);let total=0,left=0,unknown=0,missing=[];for(const e of entries){const base=e.key==='provisional_book'?180*num(settings.day):e.key==='provisional_audio'?15*num(settings.day):['provisional_illustration','provisional_activity'].includes(e.key)?7*num(settings.day):e.key==='final_check'?1.5:hours(settings.durations[e.key]),h=base===null?null:base*(e.weight??1);if(h!==null)total+=h;if(e.state==='validated')continue;if(e.key==='final_check'){left+=1.5;continue;}if(e.state==='review'){left+=1;continue;}if(e.state==='correction'){left+=num(settings.day);continue;}if(h===null){unknown++;missing.push(e.label||defs.flatMap(g=>g[1]).find(t=>t[0]===e.key)?.[1]||e.id||e.key);continue;}left+=h;}return {total,left,unknown,missing};}
function date(left,personal=false){let d=new Date();d.setHours(12,0,0,0);if(left<=0)return d;const weekday=personal?(num(settings.mid)+num(settings.eve))/60:8,sat=personal?num(settings.sat)/60:8,sun=personal?num(settings.sun)/60:8;if(!weekday&&!sat&&!sun)return null;for(let i=0;i<36500;i++){left-=d.getDay()===0?sun:d.getDay()===6?sat:weekday;if(left<=1e-8)return d;d.setDate(d.getDate()+1);}return null;}
function dateText(d){return d?new Intl.DateTimeFormat('fr-FR',{day:'numeric',month:'long',year:'numeric'}).format(d).replace(/^1 /,'1er '):'Non calculable';}
const duration=h=>{const day=Math.max(.1,num(settings.day)),dm=Math.round(day*60);if(h<=0)return '0 heure';if(h<1/60)return 'Moins de 1 minute';const units=[[360*dm,'an','ans'],[30*dm,'mois','mois'],[7*dm,'semaine','semaines'],[dm,'jour','jours'],[60,'heure','heures'],[1,'minute','minutes']];let minutes=Math.round(h*60);let i=units.findIndex(u=>minutes>=u[0]);if(i<0)i=units.length-1;const next=units[Math.min(i+1,units.length-1)][0];let major=Math.floor(minutes/units[i][0]),minor=Math.round((minutes-major*units[i][0])/next);if(i<units.length-1&&minor*next>=units[i][0]){major++;minor=0;}if(i>0&&major*units[i][0]>=units[i-1][0]){i--;major=1;minor=0;}const label=(n,u)=>n+' '+u[n===1?1:2];return label(major,units[i])+(minor&&i<units.length-1?' '+label(minor,units[i+1]):'');};
function taskHint(key,state){const h=state==='validated'?0:state==='review'?1:state==='correction'?num(settings.day):hours(settings.durations[key]);if(h===null)return '';const day=Math.max(.1,num(settings.day)),fmtShort=n=>Number(n.toFixed(1)).toLocaleString('fr-FR');return '('+(h===0?'0 h':h>=day?fmtShort(h/day)+' j':h>=1?fmtShort(h)+' h':Math.max(1,Math.round(h*60))+' min')+')';}
function annotateWriting(){document.querySelectorAll('#draft-writing-inline .draft-workflow-row[data-key]').forEach(row=>{const key=row.dataset.key.split('/').pop(),label=row.querySelector('span'),field=row.querySelector('select');if(!label||!field)return;let hint=label.querySelector('.cel-task-time');if(!hint){hint=document.createElement('small');hint.className='cel-task-time';label.append(hint);}hint.textContent=taskHint(({summary:'story_summary',reader:'story_reader'})[key]||key,field.value);});}
const mounted=new Map();
function update(el,entries){if(!el)return;annotateWriting();mounted.set(el,entries);const m=measure(entries);const provisional=provisionalEntries(entries);if(el.hasAttribute('data-project-estimate')&&['audio','book'].includes(el.dataset.estimateScope)&&!entries.length){el.innerHTML='<div><small>Estimation</small><strong>Adaptation non activée</strong></div><div class="cel-estimate-actions"><button type="button" class="button" data-estimate-action="settings"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>Réglages</button></div>';return;}el.innerHTML=(m.total===m.left?'<div><small>Durée estimée restante</small><strong>'+duration(m.left)+'</strong></div>':'<div><small>Durée totale estimée</small><strong>'+duration(m.total)+'</strong></div><div><small>Temps restant estimé</small><strong>'+duration(m.left)+'</strong></div>')+'<div><small>'+(el.hasAttribute('data-extra-activity-estimate')?'Fin théorique si démarrées aujourd’hui':'Fin théorique à temps plein')+'</small><strong>'+dateText(date(m.left))+'</strong>'+((el.hasAttribute('data-independent-estimate')||el.hasAttribute('data-project-estimate'))?'</div><div><small>Selon mes disponibilités</small><strong>'+dateText(date(m.left,true))+'</strong>':'')+'</div><div class="cel-estimate-actions"><button type="button" class="button" data-estimate-action="settings"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>Réglages</button></div>'+(el.hasAttribute('data-activity-estimate')?'<small style="flex:1 0 100%">Dessins communs à la fabrication du livre : '+duration(measure(entries.filter(e=>e.shared)).left)+' restant (déjà inclus dans le livre) · Export des coloriages facultatifs : '+duration(measure(entries.filter(e=>!e.shared)).left)+' restant</small>':'')+(provisional.some(e=>e.key.startsWith('provisional_'))?'<small class="cel-estimate-provisional">Estimation provisoire : '+[provisional.some(e=>e.key==='provisional_book')?'livre (6 mois)':'',provisional.some(e=>e.key==='provisional_audio')?'audio (15 jours)':'',provisional.some(e=>e.key==='provisional_illustration')?'7 jours / illustration':'',provisional.some(e=>e.key==='provisional_activity')?'7 jours / activité':''].filter(Boolean).join(' · ')+'</small>':'')+(m.unknown?'<small style="flex:1 0 100%">Durée à renseigner : '+esc([...new Set(m.missing)].join(' · '))+'.</small>':'');}
function redraw(){for(const [el,entries] of mounted){if(el.isConnected)update(el,entries);else mounted.delete(el);}}
function dialog(mode,entries){let d=document.createElement('dialog');d.className='cel-estimate-dialog cel-estimate-dialog-wide';document.body.append(d);const close=()=>d.close();d.addEventListener('close',()=>d.remove(),{once:true});const header='<header><h3>Réglages des estimations</h3><button type="button" class="button" data-close>×</button></header>';const field=(label,k,v)=>'<label>'+label+'<input type="number" min="0" max="1440" step="1" data-setting="'+k+'" value="'+esc(v)+'"></label>';d.innerHTML=header+'<nav class="cel-estimate-tabs" role="tablist" aria-label="Réglages"><button type="button" role="tab" data-estimate-tab="durations"><span class="dashicons dashicons-clock" aria-hidden="true"></span> Délais moyens</button><button type="button" role="tab" data-estimate-tab="availability"><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span> Mes disponibilités</button></nav><section data-estimate-panel="durations">'+'<p>Références communes au livre et à l’audio, indépendantes de ton rythme personnel. La date théorique suppose 8 heures de travail par jour, 7 jours sur 7. Les fourchettes sont moyennées et les durées indiquées comme inférieures à une valeur sont comptées à leur maximum. Les règles de calcul par statut figurent en bas de cette fenêtre.</p>'+field('Heures par journée de référence','day',settings.day)+'<div class="cel-estimate-grid">'+defs.map((g,i)=>'<section class="cel-estimate-section"><h4>'+esc(g[0])+'</h4>'+g[1].map(t=>'<label>'+esc(t[1])+'<input data-duration="'+t[0]+'" value="'+esc(settings.durations[t[0]])+'" placeholder="À définir"></label>').join('')+(g[0]==='Dessin / Illustration'?'<div class="cel-estimate-result"><strong>Temps pour la création d’une illustration : </strong><strong data-illustration-total></strong></div>':'')+(g[0]==='Activités'?'<div class="cel-estimate-result"><label>Coloriage inédit <strong data-coloring-full></strong></label><label>Export coloriage du livre <strong data-coloring-export></strong></label><small>La création du dessin du livre est déjà comptée dans sa fabrication.</small></div>':g[0]==='Dessin / Illustration'?'':'<div class="cel-estimate-result"><strong>Total '+esc(g[0].toLowerCase())+' : </strong><strong data-group-total="'+i+'"></strong></div>')+'</section>').join('')+'</div><section class="cel-estimate-section cel-estimate-status"><h4>Délais selon le statut</h4><label>À faire <strong>Durée initiale</strong></label><label>En cours <strong>Durée initiale</strong></label><label>En pause <strong>Durée initiale</strong></label><label>À vérifier <strong>1 heure</strong></label><label>À corriger <strong>1 journée de référence</strong></label><label>Validé <strong>0 heure</strong></label><div class="cel-estimate-result">Vérification finale avant mise en ligne : <strong>1 h 30 par adaptation</strong></div></section></section><section data-estimate-panel="availability"><p>Rythme approximatif, sans engagement quotidien.</p><strong>Du lundi au vendredi</strong>'+field('Le midi (min)','mid',settings.mid)+field('Le soir (min)','eve',settings.eve)+'<strong>Le week-end (0 = repos)</strong>'+field('Samedi (min)','sat',settings.sat)+field('Dimanche (min)','sun',settings.sun)+'<div class="cel-estimate-result" data-result></div></section>'+'<p data-error role="status"></p><footer><button type="button" class="button" data-close>Fermer</button><button type="button" class="button button-primary" data-save>Enregistrer</button></footer>';
function switchTab(tab){d.querySelectorAll('[data-estimate-tab]').forEach(b=>b.setAttribute('aria-selected',String(b.dataset.estimateTab===tab)));d.querySelectorAll('[data-estimate-panel]').forEach(p=>p.hidden=p.dataset.estimatePanel!==tab);}
d.querySelectorAll('[data-estimate-tab]').forEach(b=>b.onclick=()=>switchTab(b.dataset.estimateTab));switchTab(mode==='availability'?'availability':'durations');
function preview(){const old=settings;settings={...settings,durations:{...settings.durations}};d.querySelectorAll('[data-setting]').forEach(x=>settings[x.dataset.setting]=num(x.value));d.querySelectorAll('[data-duration]').forEach(x=>settings.durations[x.dataset.duration]=x.value.trim());d.querySelectorAll('[data-group-total]').forEach(el=>{const group=defs[Number(el.dataset.groupTotal)];const values=group[1].map(t=>hours(d.querySelector('[data-duration="'+t[0]+'"]')?.value));el.innerHTML=duration(values.reduce((sum,h)=>sum+(h??0),0))+(values.some(h=>h===null)?' (estimation partielle)':'');});const full=d.querySelector('[data-coloring-full]'),exportEl=d.querySelector('[data-coloring-export]');if(full){const values=['ai','line','flat','shade','final','coloring'].map(k=>hours(d.querySelector('[data-duration="'+k+'"]')?.value));full.innerHTML=duration(values.reduce((sum,h)=>sum+(h??0),0))+(values.some(h=>h===null)?' (estimation partielle)':'');}if(exportEl)exportEl.textContent=d.querySelector('[data-duration="coloring"]')?.value||'À définir';const totalEl=d.querySelector('[data-illustration-total]');if(totalEl){const values=['ai','line','flat','shade','final','coloring'].map(k=>hours(d.querySelector('[data-duration="'+k+'"]')?.value));const total=values.reduce((sum,h)=>sum+(h??0),0);totalEl.innerHTML=duration(total)+(values.some(h=>h===null)?' (estimation partielle)':'');}const el=d.querySelector('[data-result]'),m=measure(entries),weekly=((num(settings.mid)+num(settings.eve))*5+num(settings.sat)+num(settings.sun))/60;if(el)el.innerHTML='<small>Disponibilité hebdomadaire</small><br><strong>'+fmt(weekly)+' h / semaine</strong><p>Charge restante : '+duration(m.left)+'</p><small>Fin prévisionnelle selon mon rythme</small><br><strong>'+dateText(date(m.left,true))+'</strong><p>Projection indicative, pas une échéance.</p>';settings=old;}
d.addEventListener('input',preview);d.querySelectorAll('[data-close]').forEach(x=>x.onclick=close);d.querySelector('[data-save]').onclick=()=>{const old=settings;settings={...settings,durations:{...settings.durations}};d.querySelectorAll('[data-setting]').forEach(x=>settings[x.dataset.setting]=num(x.value));d.querySelectorAll('[data-duration]').forEach(x=>settings.durations[x.dataset.duration]=x.value.trim());if(settings.day<.1||settings.day>24||Object.values(settings.durations).some(v=>v&&hours(v)===null)){settings=old;d.querySelector('[data-error]').textContent='Vérifie les durées : exemple 1 à 2 j, 1 h ou < 5 min.';return;}if(!save()){settings=old;d.querySelector('[data-error]').textContent='Enregistrement local indisponible.';return;}redraw();close();};preview();d.showModal();}
document.addEventListener('click',e=>{const btn=e.target.closest('[data-estimate-action]');if(!btn)return;const el=btn.closest('.cel-estimate'),entries=mounted.get(el)||[];if(btn.dataset.estimateAction==='calculate')update(el,entries);else dialog(btn.dataset.estimateAction,entries);});
window.CelProjectEstimate={update};
document.addEventListener('DOMContentLoaded',()=>{const el=document.querySelector('[data-project-estimate]');if(!el)return;let entries=[];try{entries=JSON.parse(el.dataset.entries||'[]');}catch(e){return;}const f=document.querySelector('#cel-story-edit-form');document.querySelector('.draft-story-top-progress')?.append(el);function refresh(){try{entries=JSON.parse(el.dataset.entries||'[]');}catch(e){}const live=new Map();f?.querySelectorAll('.draft-workflow-row[data-key]').forEach(row=>{const field=row.querySelector('select');if(field&&!field.disabled)live.set(row.dataset.key,field.value);});update(el,entries.map(e=>({...e,state:live.get(e.id)??e.state})));}f?.addEventListener('change',()=>queueMicrotask(refresh));refresh();});
})();
</script>
<?php }
 static function activity_story_picker($pid,$preselect=0,$owner=0,$private=false){
  $staged=$private&&$pid?get_post_meta($pid,'_cel_independent_activity_private',true):null;
  $wanted=is_array($staged)&&array_key_exists('story_links',$staged)?(array)$staged['story_links']:null;
  echo '<details class="draft-activity-details" open><summary>Histoires associées</summary><input type="hidden" name="activity_story_links_present" value="1"><div class="draft-story-picker"><button type="button" class="button draft-story-toggle" aria-expanded="false">＋ Associer une histoire ▾</button><div class="draft-story-menu" hidden><input type="search" class="draft-story-search" placeholder="Rechercher une histoire…" aria-label="Rechercher une histoire"><div class="draft-tax-choices">';
  foreach(get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>-1,'orderby'=>'title','order'=>'ASC']) as $story){if(!current_user_can('edit_post',$story->ID))continue;$data=(array)get_post_meta($story->ID,self::META,true);$automatic=(int)$owner===(int)$story->ID;$checked=$automatic||($wanted!==null?in_array((int)$story->ID,$wanted,true):(($pid&&in_array($pid,self::associated_activity_ids($data),true))||(!$pid&&$preselect===$story->ID)));echo '<label data-title="'.esc_attr($story->post_title).'" data-url="'.esc_url(self::url(['id'=>$story->ID,'tab'=>'activities'])).'"><input type="checkbox" name="activity_story_links[]" value="'.esc_attr($story->ID).'" '.checked($checked,true,false).' '.disabled($automatic,true,false).'>'.(self::story_card_thumbnail(self::shared_illustrations($data))?:'<span class="draft-story-card-thumb draft-story-thumb-placeholder"><span class="dashicons dashicons-book-alt" aria-hidden="true"></span></span>').'<span class="draft-story-picker-title">'.esc_html($story->post_title).'</span></label>';}
  echo '</div><button type="button" class="button draft-story-close">Terminer</button></div><div class="draft-story-selected" aria-live="polite"></div></div></details>';
 }
 static function save_activity_story_links($pid,$v){
  if(empty($v['activity_story_links_present'])||!$pid||self::is_cover_activity_post($pid))return;
  $owner=absint(get_post_meta($pid,'_cel_draft_source',true));
  $wanted=array_map('absint',(array)($v['activity_story_links']??[]));
  foreach(get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>-1,'fields'=>'ids']) as $sid){
   if((int)$sid===$owner||!current_user_can('edit_post',$sid))continue;$d=(array)get_post_meta($sid,self::META,true);$old=self::associated_activity_ids($d);$new=in_array((int)$sid,$wanted,true)?array_values(array_unique(array_merge($old,[$pid]))):array_values(array_diff($old,[$pid]));
   if($new===$old)continue;$d['audio_publication']['activities']=$new;$d['shared_activity_associations_saved']=true;update_post_meta($sid,self::META,wp_slash($d));
  }
 }
 static function activity_preview_id($d,$key,$a){$item=str_starts_with($key,'book-')?($d['book_workspace']['items'][substr($key,5)]??[]):[];$ill=$d['illustrations'][$key]??[];foreach([$a['presentation']??0,$item['image']??0,$a['model']??0,$ill['image']??0,$a['image']??0,$item['line']??0,$item['reference']??0,$ill['reference']??0] as $id)if($id=self::media($id,'image'))return $id;return 0;}
 static function activity_catalog(){
  $rows=[];$owned=[];$associations=[];$associationIds=[];$publicStories=[];$publicDrafts=[];
  foreach(get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>-1,'orderby'=>'modified','order'=>'DESC']) as $story){
   $d=self::shared_illustrations((array)get_post_meta($story->ID,self::META,true));$sid=self::publication_story_id($d);if($sid){$publicStories[$sid]=$story->post_title;$publicDrafts[$sid]=$story->ID;}
   foreach(self::associated_activity_ids($d) as $pid){$associations[$pid][]=$story->post_title;$associationIds[$pid][]=$story->ID;}
   $cover=$d['covers']['audio_cover']??'';$keys=array_keys((array)($d['activities']??[]));if(self::adaptation_enabled($d,'audio')&&$cover!=='')$keys[]=$cover;
   foreach(array_unique($keys) as $key){
    if(str_starts_with($key,'book-')&&!self::book_activity_active($d,substr($key,5))){$stale=absint($d['activities'][$key]['post_id']??0);if($stale&&get_post_status($stale)!=='publish'&&get_post_status($stale)!=='future')$owned[$stale]=true;continue;}
    if(!empty($d['detached_activity_keys'][$key]))continue;
    $a=self::activity_defaults($d,$key);$isCover=$cover!==''&&$key===$cover;if(!$isCover&&trim($a['title'])==='')continue;
    $pid=absint($a['post_id']);if($pid&&get_post_type($pid)==='cel_coloriage')$owned[$pid]=true;
    $state=self::publication_activity_state($d,$key);
    if($isCover){$state['ready']=self::cover_activity_ready($d);$state['done']=(int)!empty($a['image'])+(int)!empty($d['illustrations'][$key]['image']);$state['total']=2;$state['pct']=50*$state['done'];$state['label']=$state['ready']?'Prêt à publier':'En préparation';$a['type']='Coloriage';}
    $status=$state['post_status']==='publish'?'published':($state['ready']?'ready':(in_array($a['status'],['ready','published'],true)?'production':$a['status']));
    if($state['post_status']==='publish'){$state['pct']=100;$state['label']='Publié';}elseif($state['post_status']==='future')$state['label']='Programmé';
    $rows[]=['pid'=>$pid,'owner'=>$story->ID,'activity_key'=>$key,'thumbnail'=>self::activity_preview_id($d,$key,$a),'pile_cover'=>self::media($d['book_workspace']['items']['front']['image']??0,'image')?:self::media($d['book_workspace']['items']['front']['line']??0,'image')?:self::media($d['book_workspace']['items']['front']['reference']??0,'image'),'title'=>$isCover?self::cover_activity_title($d,$story->post_title):$a['title'],'type'=>$a['type'],'resume'=>$a['resume'],'status'=>$status,'label'=>$state['label'],'pct'=>$state['pct'],'done'=>$state['done'],'total'=>$state['total'],'stories'=>[$story->post_title],'story_ids'=>[$story->ID],'terms'=>!empty($a['custom_terms'])?$a['terms']:($d['terms']??[]),'automatic'=>$isCover,'url'=>self::activities_url(['story'=>$story->ID,'activity_key'=>$isCover?'__cover':$key]),'modified'=>$story->post_modified,'date'=>get_the_modified_date('d/m/Y H:i',$story)];
   }

  }
  foreach($rows as &$row)if($row['pid']&&!empty($associations[$row['pid']])){$row['stories']=array_values(array_unique(array_merge($row['stories'],$associations[$row['pid']])));$row['story_ids']=array_values(array_unique(array_merge($row['story_ids'],$associationIds[$row['pid']]??[])));}unset($row);
  foreach(get_posts(['post_type'=>'cel_coloriage','post_status'=>['draft','pending','private','publish','future'],'numberposts'=>-1,'orderby'=>'modified','order'=>'DESC']) as $post){
   if(isset($owned[$post->ID])||!current_user_can('read_post',$post->ID)||self::is_cover_activity_post($post->ID))continue;
   $d=self::independent_activity_data($post);$a=$d['activities']['activity-independent'];$state=self::publication_activity_state($d,'activity-independent');$names=$associations[$post->ID]??[];$storyIds=$associationIds[$post->ID]??[];
   foreach((array)($a['relations']['cel_histoire']??[]) as $sid)if(get_post_type($sid)==='cel_histoire'&&!isset($publicDrafts[$sid]))$names[]=get_the_title($sid);
   $status=$post->post_status==='publish'?'published':($state['ready']?'ready':(in_array($a['status'],['ready','published'],true)?'production':$a['status']));
   $rows[]=['pid'=>$post->ID,'owner'=>0,'activity_key'=>'','thumbnail'=>self::activity_preview_id($d,'activity-independent',$a),'title'=>$post->post_title?:'Activité sans titre','type'=>$a['type'],'resume'=>$a['resume'],'status'=>$status,'label'=>$state['label'],'pct'=>$state['pct'],'done'=>$state['done'],'total'=>$state['total'],'stories'=>array_values(array_unique(array_filter($names))),'story_ids'=>array_values(array_unique($storyIds)),'terms'=>$a['terms'],'automatic'=>false,'url'=>self::activities_url(['activity'=>$post->ID]),'modified'=>$post->post_modified,'date'=>get_the_modified_date('d/m/Y H:i',$post)];
  }
  usort($rows,static fn($a,$b)=>strcmp($b['modified'],$a['modified']));return $rows;
 }


 static function workspace_view_switch($kind){
  echo '<div class="draft-view-switch" role="group" aria-label="Mode d’affichage"><button type="button" class="button" data-workspace-view="cards" aria-pressed="true" title="Afficher en cartes"><span class="dashicons dashicons-grid-view" aria-hidden="true"></span> Cartes</button><button type="button" class="button" data-workspace-view="list" aria-pressed="false" title="Afficher en lignes"><span class="dashicons dashicons-list-view" aria-hidden="true"></span> Liste</button></div>';
  echo '<script>document.addEventListener("DOMContentLoaded",()=>{const grid=document.querySelector(".draft-workspace-grid"),buttons=[...document.querySelectorAll(".draft-view-switch button")];if(!grid)return;const key="celestin-workspace-view-"+grid.dataset.workspace;let mode="cards";try{mode=localStorage.getItem(key)==="list"?"list":"cards";}catch(e){}const slots=[".draft-card-top-terms",".draft-story-card-title",".draft-story-card-stages",".draft-story-card-progress",".draft-activity-card-origin"];let scheduled=false;function align(){scheduled=false;const cards=[...grid.querySelectorAll(".draft-fold-card")].filter(card=>card.getClientRects().length);slots.forEach(selector=>cards.forEach(card=>{const el=card.querySelector(selector);if(el)el.style.minHeight="";}));if(grid.classList.contains("is-list")||!["activities","characters"].includes(grid.dataset.workspace)||!cards.length)return;const rows=new Map();cards.forEach(card=>{const top=card.offsetTop;if(!rows.has(top))rows.set(top,[]);rows.get(top).push(card);});rows.forEach(row=>{slots.forEach(selector=>{const els=row.map(card=>card.querySelector(selector)).filter(Boolean);if(!els.length)return;const h=Math.max(...els.map(el=>el.getBoundingClientRect().height));els.forEach(el=>{el.style.minHeight=Math.ceil(h)+"px";});});});}function schedule(){if(!scheduled){scheduled=true;requestAnimationFrame(align);}}function setView(value){mode=value;grid.classList.toggle("is-list",value==="list");buttons.forEach(b=>b.setAttribute("aria-pressed",String(b.dataset.workspaceView===value)));try{localStorage.setItem(key,value);}catch(e){}schedule();}buttons.forEach(b=>b.addEventListener("click",()=>setView(b.dataset.workspaceView)));window.addEventListener("resize",schedule);if(window.ResizeObserver){let w=0;new ResizeObserver(entries=>{const next=entries[0].contentRect.width;if(Math.abs(next-w)>1){w=next;schedule();}}).observe(grid);}if(document.fonts?.ready)document.fonts.ready.then(schedule);setView(mode);});</script>';
 }
 static function card_top_terms($terms,$lookup){
  $html='';foreach(['season'=>'cel_book_season','month'=>'cel_book_month','event'=>'cel_book_event'] as $kind=>$tax){$names=array_intersect_key($lookup[$tax]??[],array_flip(array_map('intval',(array)($terms[$tax]??[]))));foreach($names as $name){if(in_array(mb_strtolower(trim($name)),['aucun','(aucun)'],true))continue;$html.='<span data-kind="'.esc_attr($kind).'">'.self::category_chip($name,$tax).'</span>';}}
  return '<div class="draft-card-top-terms"'.($html?'':' aria-hidden="true"').'>'.$html.'</div>';
 }
 static function card_extra_terms($terms,$lookup){
  $html='';foreach(['cel_collection'=>'Thèmes','cel_book_event'=>'Événements','cel_book_season'=>'Saisons','cel_book_month'=>'Mois'] as $tax=>$label){$names=array_intersect_key($lookup[$tax]??[],array_flip(array_map('intval',(array)($terms[$tax]??[]))));$html.='<div class="draft-card-tax"><span class="draft-tax-label">'.esc_html($label).'</span><span class="draft-tax-values">';if($names)foreach($names as $name)$html.=self::category_chip($name,$tax);else $html.='<span class="draft-tax-empty">Non renseigné</span>';$html.='</span></div>';}return $html;
 }
 static function activity_workspace(){
  if(isset($_GET['new'])||isset($_GET['activity'])||isset($_GET['story'])){self::independent_activity_editor();return;}
  $origin=sanitize_key($_GET['origin']??(!empty($_GET['pile'])?'linked':'independent'));if(!in_array($origin,['linked','independent'],true))$origin='independent';if(!empty($_GET['pile']))$origin='linked';
  $type=sanitize_text_field(wp_unslash($_GET['type']??''));$status=sanitize_key($_GET['progress']??'');$q=trim(sanitize_text_field(wp_unslash($_GET['q']??'')));$pile=absint($_GET['pile']??0);$rows=self::activity_catalog();$season=absint($_GET['season']??0);$advanced=['month'=>'cel_book_month','theme'=>'cel_collection','event'=>'cel_book_event','collection'=>'cel_book_collection','age'=>'cel_book_age'];$selectedTerms=[];foreach($advanced as $param=>$tax)$selectedTerms[$param]=absint($_GET[$param]??0);$navigation=array_filter(['origin'=>$origin,'type'=>$type,'progress'=>$status,'q'=>$q,'season'=>$season]+$selectedTerms);
  if($pile){$rows=array_values(array_filter($rows,static fn($r)=>in_array($pile,array_map('intval',$r['story_ids']??[]),true)));echo '<div class="draft-pile-toolbar"><a class="button" href="'.esc_url(self::activities_url($navigation)).'">← Retour à la bibliothèque</a><h2>'.esc_html(get_the_title($pile)?:'Activités du livre').'</h2><a class="button" href="'.esc_url(self::url(['id'=>$pile,'tab'=>'book','section'=>'files'])).'">Aller à l’histoire</a></div>';}
  $types=array_values(array_unique(array_column($rows,'type')));sort($types,SORT_NATURAL|SORT_FLAG_CASE);$termsByTax=[];
  foreach(array_unique(array_merge(['cel_book_season'],array_values($advanced))) as $tax){$terms=get_terms(['taxonomy'=>$tax,'hide_empty'=>false]);$termsByTax[$tax]=[];if(!is_wp_error($terms))foreach($terms as $t)$termsByTax[$tax][(int)$t->term_id]=$t->name;}
  echo '<div class="draft-library-toolbar"><h2>'.($pile?'Activités du livre':'Bibliothèque des activités').'</h2></div>';
  if(!$pile){echo '<nav class="draft-activity-origin-tabs" aria-label="Origine">';foreach(['independent'=>'Activités indépendantes','linked'=>'Activités liées'] as $k=>$label){$args=$navigation;unset($args['origin']);if($k!=='')$args['origin']=$k;$n=count(array_filter($rows,static fn($r)=>$k===''||($k==='linked'?!empty($r['stories']):empty($r['stories']))));echo '<a class="'.($origin===$k?'is-active':'').'" href="'.esc_url(self::activities_url($args)).'"'.($origin===$k?' aria-current="page"':'').'>'.esc_html($label).' <small>'.$n.'</small></a>';}echo '</nav>';}
  echo '<form class="draft-library-search draft-activity-commandbar" method="get"><a class="button button-primary draft-activity-create" href="'.esc_url(self::activities_url($pile?['new'=>1,'from_story'=>$pile]:['new'=>1])).'">+ Nouvelle activité</a><input type="hidden" name="page" value="'.esc_attr(self::ACTIVITY_SLUG).'"><input type="hidden" name="origin" value="'.esc_attr($origin).'">'.($pile?'<input type="hidden" name="pile" value="'.$pile.'">':'').'<select name="type" aria-label="Type d’activité"><option value="">Tous les types</option>';foreach($types as $t)echo '<option value="'.esc_attr($t).'" '.selected($type,$t,false).'>'.esc_html($t).'</option>';echo '</select>';
  foreach(['theme'=>'Tous les thèmes','season'=>'Toutes les saisons','event'=>'Tous les événements','month'=>'Tous les mois'] as $param=>$label){$tax=$param==='season'?'cel_book_season':$advanced[$param];$value=$param==='season'?$season:$selectedTerms[$param];echo '<select name="'.esc_attr($param).'" aria-label="'.esc_attr($label).'"><option value="0">'.esc_html($label).'</option>';foreach($termsByTax[$tax]??[] as $tid=>$name)echo '<option value="'.esc_attr($tid).'" '.selected($value,$tid,false).'>'.esc_html($name).'</option>';echo '</select>';}
  echo '<button class="button">Filtrer</button>'.($q||$type||$status||$season||array_filter($selectedTerms)?'<a class="button" href="'.esc_url(self::activities_url(array_filter(['origin'=>$origin,'pile'=>$pile]))).'">Effacer</a>':'');
    echo '</form>';
  $groups=[];$count=0;$needle=mb_strtolower(remove_accents($q));foreach($rows as $row){$linked=!!$row['stories'];if(($origin==='linked'&&!$linked)||($origin==='independent'&&$linked)||($type&&$type!==$row['type'])||($status&&$status!==$row['status']))continue;if($season&&!in_array($season,array_map('intval',(array)($row['terms']['cel_book_season']??[])),true))continue;foreach($advanced as $param=>$tax)if($selectedTerms[$param]&&!in_array($selectedTerms[$param],array_map('intval',(array)($row['terms'][$tax]??[])),true))continue 2;$hay=[$row['title'],$row['type'],implode(' ',$row['stories']),$row['resume']];foreach($termsByTax as $tax=>$lookup)foreach((array)($row['terms'][$tax]??[]) as $tid)if(isset($lookup[$tid]))$hay[]=$lookup[$tid];if($needle!==''&&mb_strpos(mb_strtolower(remove_accents(implode(' ',$hay))),$needle)===false)continue;$count++;$row['pile_owner']=$row['owner']?:((count($row['story_ids']??[])===1)?(int)$row['story_ids'][0]:0);if($row['pile_owner']&&!isset($row['pile_cover'])){$source=(array)get_post_meta($row['pile_owner'],self::META,true);$front=$source['book_workspace']['items']['front']??[];$row['pile_cover']=self::media($front['image']??0,'image')?:self::media($front['line']??0,'image')?:self::media($front['reference']??0,'image');}$groupKey=(!$q&&!$status&&$row['pile_owner'])?'story-'.$row['pile_owner']:'single-'.$count;$groups[$groupKey][]=$row;}
  echo '<style>.cel-drafts .draft-activity-origin-tabs{display:flex;flex-wrap:wrap;gap:6px;border-bottom:1px solid #ded5c9;margin:0 0 18px}.cel-drafts .draft-activity-origin-tabs a{display:inline-flex;align-items:center;gap:8px;padding:12px 16px;color:#786354;text-decoration:none;border:1px solid transparent;border-radius:9px 9px 0 0;margin-bottom:-1px;font-weight:600}.cel-drafts .draft-activity-origin-tabs a.is-active{background:#fffaf3;border-color:#ded5c9;border-bottom-color:#fffaf3;color:#75421f}.cel-drafts .draft-activity-origin-tabs a:hover{background:#f5eee4}.cel-drafts .draft-activity-origin-tabs small{background:#eee5d9;border-radius:12px;padding:2px 7px;font-size:11px}.cel-drafts .draft-activity-type-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 18px}.cel-drafts .draft-pile-toolbar{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin:0 0 16px}.cel-drafts .draft-pile-toolbar h2{margin:0;color:#75421f}.cel-drafts .draft-activity-stack{display:block;min-width:0;align-self:start;padding:14px 14px 17px;text-decoration:none;color:#75421f;border-radius:12px;background:transparent}.cel-drafts .draft-activity-stack:hover,.cel-drafts .draft-activity-stack:focus-visible{color:#75421f}.cel-drafts .draft-stack-sheets{position:relative;isolation:isolate;width:100%;aspect-ratio:1.28;margin:0 auto 15px;max-width:290px}.cel-drafts .draft-stack-sheet{position:absolute;inset:10% 12%;border:5px solid #fff;border-radius:5px;background:#fff;box-shadow:0 2px 7px #44321f35;overflow:hidden;display:flex;align-items:center;justify-content:center}.cel-drafts .draft-stack-sheet:nth-child(1){transform:translate(8%,-6%) rotate(9deg);z-index:1}.cel-drafts .draft-stack-sheet:nth-child(2){transform:translate(-7%,-3%) rotate(-7deg);z-index:2}.cel-drafts .draft-stack-sheet:nth-child(3){transform:translate(0,4%) rotate(0);z-index:3}.cel-drafts .draft-stack-sheet img{width:100%;height:100%;object-fit:contain;display:block}.cel-drafts .draft-stack-sheet .dashicons{color:#b7a58f;font-size:34px;width:34px;height:34px}.cel-drafts .draft-stack-label{text-align:center;display:grid;gap:4px;margin-bottom:12px}.cel-drafts .draft-stack-label strong{font-size:16px;overflow-wrap:anywhere}.cel-drafts .draft-stack-label small{color:#796c5c}.cel-drafts .draft-activity-stack .draft-story-progress-line{display:flex;gap:8px;align-items:center}.cel-drafts .draft-activity-stack .draft-story-progress-track{flex:1}.cel-drafts .draft-library-grid .draft-activity-stack{position:relative;isolation:isolate;box-sizing:border-box;margin:12px 10px 16px;padding:15px 14px 16px;background:#fff;border:1px solid #ded2c3;border-radius:10px;box-shadow:0 2px 6px #44321f12;overflow:visible}.cel-drafts .draft-library-grid .draft-activity-stack::before,.cel-drafts .draft-library-grid .draft-activity-stack::after{content:"";position:absolute;inset:0;pointer-events:none;border:1px solid #cdbfae;border-radius:10px;background:#fff;z-index:-1;box-shadow:0 2px 5px #44321f12;transform-origin:50% 50%}.cel-drafts .draft-library-grid .draft-activity-stack::before{transform:translate(5px,-5px) rotate(3deg)}.cel-drafts .draft-library-grid .draft-activity-stack::after{transform:translate(-5px,-3px) rotate(-3deg)}.cel-drafts .draft-library-grid .draft-activity-stack>.draft-stack-sheets,.cel-drafts .draft-library-grid .draft-activity-stack>.draft-stack-label,.cel-drafts .draft-library-grid .draft-activity-stack>.draft-story-progress-line{position:relative;z-index:1}.cel-drafts .draft-library-grid .draft-activity-stack>.draft-stack-sheets{aspect-ratio:1.28;margin:0 auto 12px;max-width:none;isolation:isolate}.cel-drafts .draft-library-grid .draft-stack-sheet:nth-child(1),.cel-drafts .draft-library-grid .draft-stack-sheet:nth-child(2){display:none}.cel-drafts .draft-library-grid .draft-stack-sheet:nth-child(3){inset:0;transform:none;border:0;border-radius:6px;box-shadow:none;background:#f8f4ed}.cel-drafts .draft-library-grid .draft-activity-stack:hover,.cel-drafts .draft-library-grid .draft-activity-stack:focus-visible{background:transparent}.cel-drafts .draft-library-grid .draft-activity-stack>.draft-stack-label,.cel-drafts .draft-library-grid .draft-activity-stack>.draft-story-progress-line{background:inherit}.cel-drafts .draft-library-grid .draft-activity-stack::before,.cel-drafts .draft-library-grid .draft-activity-stack::after{inset:-1px;z-index:-2}.cel-drafts .draft-library-grid .draft-activity-stack{background:transparent;border:0;box-shadow:none}.cel-drafts .draft-library-grid .draft-activity-stack>.draft-stack-sheets::before{content:none}.cel-drafts .draft-library-grid .draft-activity-stack::after{transform:translate(-5px,-4px) rotate(-3deg)}.cel-drafts .draft-library-grid .draft-activity-stack::before{transform:translate(5px,-5px) rotate(3deg)}.cel-drafts .draft-library-grid .draft-activity-stack .draft-stack-front{position:absolute;inset:0;background:#fff;border:1px solid #cdbfae;box-shadow:0 3px 10px #44321f12;border-radius:10px;z-index:-1;pointer-events:none}.cel-drafts .draft-library-grid .draft-activity-stack .draft-stack-front{transition:box-shadow 240ms ease}.cel-drafts .draft-library-grid .draft-activity-stack::before,.cel-drafts .draft-library-grid .draft-activity-stack::after{transition:transform 240ms ease,box-shadow 240ms ease;transform-origin:50% 85%}.cel-drafts .draft-library-grid .draft-activity-stack:is(:hover,:focus-visible)::before{transform:translate(10px,-7px) rotate(6deg)}.cel-drafts .draft-library-grid .draft-activity-stack:is(:hover,:focus-visible)::after{transform:translate(-10px,-6px) rotate(-6deg)}.cel-drafts .draft-library-grid .draft-activity-stack:is(:hover,:focus-visible) .draft-stack-front{box-shadow:0 10px 24px #44321f24}.cel-drafts .draft-workspace-grid.is-list .draft-activity-stack{display:grid;grid-template-columns:110px 1fr;align-items:center;gap:12px}.cel-drafts .draft-workspace-grid.is-list .draft-stack-sheets{margin:0;grid-row:span 2}.cel-drafts .draft-workspace-grid.is-list .draft-stack-label{text-align:left;margin:0}</style>';
  echo '<style>.cel-drafts .draft-library-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:12px 0}.cel-drafts .draft-library-toolbar h2{margin:0;color:#75421f}.cel-drafts .draft-library-search{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0 0 22px}.cel-drafts .draft-library-search>select{min-width:145px;padding-right:30px}.cel-drafts .draft-library-refinements{flex:1 0 100%;min-width:0;display:grid;gap:8px}.cel-drafts .draft-library-seasons{display:flex;flex-wrap:wrap;gap:6px;align-items:center}.cel-drafts .draft-library-seasons a{padding:7px 12px;border:1px solid #e3d8c8;border-radius:20px;background:#fff;color:#79573a;text-decoration:none}.cel-drafts .draft-library-seasons a.is-active{background:#eadbc6;border-color:#c5a27c;color:#75421f;font-weight:600}.cel-drafts .draft-library-advanced{border:1px solid #e4d9ca;border-radius:8px;background:#faf7f2;padding:8px 12px}.cel-drafts .draft-library-advanced summary{cursor:pointer;color:#79573a;font-weight:600;display:flex;align-items:center;gap:6px}.cel-drafts .draft-library-advanced summary:after{content:"▾";margin-left:auto}.cel-drafts .draft-library-advanced[open] summary:after{content:"▴"}.cel-drafts .draft-library-advanced-grid{display:flex;align-items:end;flex-wrap:wrap;gap:10px;padding-top:12px}.cel-drafts .draft-library-advanced-grid label{display:grid;gap:4px;flex:1 1 125px;color:#79573a;font-size:12px}.cel-drafts .draft-library-advanced-grid select{width:100%;max-width:none}.cel-drafts .draft-library-query{display:flex;align-items:center;gap:8px;background:#fff;border:1px solid #ded5c9;border-radius:8px;padding:4px 10px;flex:1 1 260px}.cel-drafts .draft-library-query input{border:0!important;box-shadow:none!important;background:transparent;width:100%;min-width:0}.cel-drafts .draft-library-section{margin:20px 0 28px}.cel-drafts .draft-library-section h3{color:#75421f;margin:0 0 12px}.cel-drafts .draft-library-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,205px),1fr));gap:15px;align-items:start}.cel-drafts .draft-library-card{position:relative;background:#fff;border:1px solid #cdbfae;box-shadow:0 3px 10px #44321f12;border-radius:12px;overflow:hidden;padding:0;min-width:0}.cel-drafts .draft-library-card>a{display:block;color:#75421f;text-decoration:none}.cel-drafts .draft-library-art{aspect-ratio:4/3;background:#f6f1e8;display:flex;align-items:center;justify-content:center;overflow:hidden}.cel-drafts .draft-library-art img{width:100%;height:100%;object-fit:contain;display:block}.cel-drafts .draft-library-art .dashicons{color:#baa98f;font-size:36px;width:36px;height:36px}.cel-drafts .draft-library-info{padding:12px 12px 15px;display:grid;gap:7px}.cel-drafts .draft-library-info strong{font-size:14px;overflow-wrap:anywhere}.cel-drafts .draft-library-info small{color:#88745f}.cel-drafts .draft-library-card .draft-story-progress-line{display:flex;align-items:center;gap:6px}.cel-drafts .draft-library-card .draft-story-progress-track{flex:1}.cel-drafts .draft-library-card .draft-status{justify-self:start}.cel-drafts .draft-library-card-footer{display:flex;justify-content:flex-end;padding:0 10px 8px}.cel-drafts .draft-library-card{transition:box-shadow 240ms ease}.cel-drafts .draft-library-card:is(:hover,:focus-within){box-shadow:0 10px 24px #44321f24}@media(prefers-reduced-motion:reduce){.cel-drafts .draft-library-card,.cel-drafts .draft-library-grid .draft-activity-stack .draft-stack-front,.cel-drafts .draft-library-grid .draft-activity-stack::before,.cel-drafts .draft-library-grid .draft-activity-stack::after{transition:none!important}}</style>';
  echo '<style>.cel-drafts .draft-library-grid{grid-template-columns:repeat(auto-fill,minmax(min(100%,235px),1fr));gap:10px}.cel-drafts .draft-library-info{padding:10px;gap:7px}.cel-drafts .draft-library-card-heading{display:flex;align-items:center;gap:9px;min-width:0}.cel-drafts .draft-library-card-heading .draft-library-art{flex:0 0 56px;width:56px;height:56px;aspect-ratio:1;border-radius:6px}.cel-drafts .draft-library-card-heading .draft-library-art .dashicons{font-size:23px;width:23px;height:23px}.cel-drafts .draft-library-title{min-width:0;display:grid;gap:3px;flex:1}.cel-drafts .draft-library-title strong{line-height:1.3}.cel-drafts .draft-library-tags{display:flex;align-items:center;flex-wrap:wrap;gap:4px}.cel-drafts .draft-library-tag{display:inline-flex;font-size:11px;line-height:1.2}.cel-drafts .draft-library-tag[data-tax=cel_book_month]{background:#f2eee7;border-radius:12px;padding:2px 6px}.cel-drafts .draft-library-card-footer{padding:0 8px 5px}.cel-drafts .draft-library-grid{align-items:stretch;gap:44px;padding:14px 14px 20px}.cel-drafts .draft-library-grid>.draft-activity-stack{align-self:stretch;margin:0;display:flex;flex-direction:column}.cel-drafts .draft-library-grid>.draft-activity-stack>.draft-story-progress-line{margin-top:auto}.cel-drafts .draft-library-grid>.draft-library-card{display:flex;flex-direction:column;align-self:stretch}.cel-drafts .draft-library-grid>.draft-library-card>a{display:flex;flex:1;flex-direction:column}.cel-drafts .draft-library-grid>.draft-library-card>a>.draft-library-info{display:flex;flex:1;flex-direction:column}.cel-drafts .draft-library-grid>.draft-library-card .draft-story-progress-line{margin-top:auto}.cel-drafts .draft-library-grid>.draft-library-card .draft-status{align-self:flex-start}.cel-drafts .draft-library-grid:not(:has(>.draft-activity-stack)){grid-template-columns:repeat(auto-fill,minmax(min(100%,235px),270px));gap:22px;align-items:stretch}.cel-drafts .draft-library-grid>.draft-library-card{min-height:0}.cel-drafts .draft-library-grid>.draft-library-card>a>.draft-library-info{padding:14px;gap:8px}.cel-drafts .draft-library-card-heading .draft-library-art{flex-basis:60px;width:60px;height:60px}.cel-drafts .draft-library-card .draft-library-tags{display:flex;flex-wrap:wrap;gap:5px}.cel-drafts .draft-library-card-footer{padding:0 12px 8px;align-items:center}.cel-drafts .draft-library-card-footer .button{min-height:25px;height:25px;line-height:23px;padding:0 5px}.cel-drafts .draft-library-grid:not(:has(>.draft-activity-stack)) .draft-library-card .draft-story-progress-line{margin-top:5px}.cel-drafts .draft-library-grid:not(:has(>.draft-activity-stack)) .draft-library-card>a{min-height:0}</style>';
  echo '<style>.cel-drafts .draft-activity-commandbar{display:flex;align-items:center;justify-content:flex-end;gap:6px;margin:8px 0 12px}.cel-drafts .draft-activity-commandbar>.draft-activity-create{order:-2;margin-right:auto;flex:none;white-space:nowrap}.cel-drafts .draft-activity-commandbar>.draft-library-query{flex:0 1 270px;min-width:135px}.cel-drafts .draft-activity-commandbar>select{flex:0 1 155px;min-width:100px!important}.cel-drafts .draft-activity-commandbar>.draft-library-refinements{flex:1 0 100%;display:flex;align-items:center;flex-wrap:wrap;gap:6px!important}.cel-drafts .draft-activity-commandbar .draft-library-seasons{flex:1 1 auto}.cel-drafts .draft-activity-commandbar .draft-library-advanced{flex:0 0 auto}.cel-drafts .draft-activity-commandbar .draft-library-advanced[open]{flex:1 0 100%}.cel-drafts .draft-library-toolbar{justify-content:flex-start}.cel-drafts .draft-activity-origin-tabs{margin-top:5px}@media(max-width:850px){.cel-drafts .draft-activity-commandbar{justify-content:flex-start}.cel-drafts .draft-activity-commandbar>.draft-activity-create{margin-right:0}.cel-drafts .draft-activity-commandbar>.draft-library-query{flex:1 1 180px}.cel-drafts .draft-activity-commandbar>select{flex:1 1 110px}}</style>';
  $sections=[];foreach($groups as $group){$section=$pile?'Activités du livre':($q?'Résultats de recherche':($group[0]['pile_owner']?'Histoires et livres':(!empty($group[0]['stories'])?'Autres activités liées':'Créations indépendantes')));$sections[$section][]=$group;}
  foreach(['Histoires et livres','Autres activités liées','Créations indépendantes','Activités du livre','Résultats de recherche'] as $section){if(empty($sections[$section]))continue;echo '<section class="draft-library-section">'.(in_array($section,['Créations indépendantes','Histoires et livres'],true)?'':'<h3>'.esc_html($section).'</h3>').'<div class="draft-library-grid">';$groups=$sections[$section];
  foreach($groups as $group){$stack=count($group)>1&&!$pile&&!$q&&!$status&&$group[0]['pile_owner'];if($stack){$done=array_sum(array_column($group,'done'));$total=array_sum(array_column($group,'total'));$pct=$total?(int)round(100*$done/$total):0;$thumbs=array_values(array_filter($group,static fn($r)=>!empty($r['thumbnail'])));$title=get_the_title($group[0]['pile_owner'])?:($group[0]['stories'][0]??'Histoire');echo '<a class="draft-activity-stack" href="'.esc_url(self::activities_url(array_merge($navigation,['pile'=>$group[0]['pile_owner']]))).'" aria-label="'.esc_attr('Ouvrir la pile '.$title).'"><span class="draft-stack-front" aria-hidden="true"></span><div class="draft-stack-sheets" aria-hidden="true">';for($i=0;$i<3;$i++){$entry=$i===2&&!empty($group[0]['pile_cover'])?['thumbnail'=>$group[0]['pile_cover']]:($thumbs[2-$i]??($i===2?($thumbs[0]??null):null));echo '<div class="draft-stack-sheet">'.($entry?wp_get_attachment_image($entry['thumbnail'],'medium',false,['loading'=>'lazy','alt'=>'']):'<span class="dashicons dashicons-format-image"></span>').'</div>';}echo '</div><div class="draft-stack-label"><strong>'.esc_html($title).'</strong><small>'.count($group).' activités</small></div><div class="draft-story-progress-line"><span>'.esc_html($done.' / '.$total.' étapes').'</span><span class="draft-story-progress-track"><span style="width:'.$pct.'%"></span></span><strong>'.$pct.'%</strong></div></a>';continue;}
  foreach($group as $row){$pct=max(0,min(100,(int)$row['pct']));$thumb=empty($row['thumbnail'])?'':wp_get_attachment_image($row['thumbnail'],'thumbnail',false,['loading'=>'lazy','alt'=>'']);$tags='';foreach(['cel_book_season','cel_book_month'] as $tax){foreach(array_intersect_key($termsByTax[$tax]??[],array_flip(array_map('intval',(array)($row['terms'][$tax]??[])))) as $name){if(in_array(mb_strtolower(trim($name)),['aucun','(aucun)'],true))continue;$tags.='<span class="draft-library-tag" data-tax="'.esc_attr($tax).'">'.self::category_chip($name,$tax).'</span>';}}$url=$row['url'];if($pile)$url=add_query_arg(['return_pile'=>$pile],$url);echo '<article class="draft-library-card"><a href="'.esc_url($url).'"><div class="draft-library-info"><div class="draft-library-card-heading"><div class="draft-library-art">'.($thumb?:'<span class="dashicons dashicons-format-image" aria-hidden="true"></span>').'</div><div class="draft-library-title"><strong>'.esc_html($row['title']).'</strong><small>'.esc_html($row['type']).'</small>'.(!$pile&&!empty($row['stories'])&&mb_strtolower(trim(implode(' · ',$row['stories'])))!==mb_strtolower(trim($row['title']))?'<small>'.esc_html(implode(' · ',$row['stories'])).'</small>':'').'</div></div>'.($tags?'<div class="draft-library-tags">'.$tags.'</div>':'').'<span class="draft-status" data-status="'.esc_attr($row['status']).'">'.esc_html($row['label']).'</span><div class="draft-story-progress-line" data-complete="'.($pct===100?'true':'false').'"><span>'.esc_html($row['done'].' / '.$row['total']).'</span><span class="draft-story-progress-track"><span style="width:'.$pct.'%"></span></span><strong>'.$pct.'%</strong></div></div></a>'.(!$row['automatic']?'<div class="draft-library-card-footer">'.self::workshop_trash_button($row['owner']?'owned':'activity',$row['owner']?:$row['pid'],$row['activity_key']).'</div>':'').'</article>';}
  }echo '</div></section>';}
  if(!$count)echo '<div class="draft-empty"><strong>Aucune activité trouvée.</strong><p>Essaie une autre recherche ou un autre onglet.</p></div>';self::workshop_trash_panel('activity');
 }
 static function independent_activity_editor(){
  $id=absint($_GET['activity']??0);$post=$id?get_post($id):null;
  if($id&&(!$post||$post->post_type!=='cel_coloriage'||!current_user_can('edit_post',$id)||$post->post_status==='trash'))wp_die('Activité introuvable.');
  $storyId=absint($_GET['story']??0);$key=sanitize_key($_GET['activity_key']??'');
  if($id&&($owner=absint(get_post_meta($id,'_cel_draft_source',true)))&&self::get($owner)){$storyId=$owner;$key=sanitize_key(get_post_meta($id,'_cel_draft_activity_key',true));}
  $story=$storyId?self::get($storyId):null;if($storyId&&(!$story||!current_user_can('edit_post',$storyId)))wp_die('Histoire introuvable.');
  $cover=false;
  if($story){
   $source=self::shared_illustrations((array)get_post_meta($storyId,self::META,true));$coverKey=$source['covers']['audio_cover']??'';
   $cover=$key==='__cover'||($coverKey!==''&&$key===$coverKey);
   if($cover){
    if(!self::adaptation_enabled($source,'audio'))wp_die('Coloriage automatique indisponible.');
    $key='__cover';$a=self::activity_defaults($source,$coverKey);$a['title']=self::cover_activity_title($source,$story->post_title);$a['type']='Coloriage';$a['model']=absint($source['illustrations'][$coverKey]['image']??0);$a['status']=self::cover_activity_ready($source)?'ready':'idea';
    $steps=['model'=>'Illustration finale disponible','image'=>'Tracé noir disponible'];$states=['model'=>$a['model']?'validated':'todo','image'=>$a['image']?'validated':'todo'];
   }else{
    if(isset($source['detached_activity_keys'][$key])||(!isset($source['activities'][$key])&&!isset($source['illustrations'][$key])))wp_die('Activité introuvable.');
    $a=self::activity_defaults($source,$key);$group=str_starts_with($key,'activity-')?'act-'.$key:'ill-'.$key;$steps=self::activity_drawing_steps($a['type']);$states=[];foreach($steps as $step=>$label)$states[$step]=self::workflow_state($source,$group,$step);
   }
   if(empty($a['custom_terms']))$a['terms']=$source['terms']??[];
   $d=['activities'=>['activity-independent'=>$a],'workflow'=>['act-activity-independent'=>$states],'terms'=>$source['terms']??[],'linked_editor'=>true];
  }else{
   $d=self::independent_activity_data($post,true);
   // New activities opened from a story start with its classification; existing activities keep their own terms.
   $fromStory=absint($_GET['from_story']??0);
   if(!$id&&$fromStory&&self::get($fromStory)&&current_user_can('edit_post',$fromStory)){
    $source=(array)get_post_meta($fromStory,self::META,true);
    $d['activities']['activity-independent']['terms']=self::activity_clean_terms($source['terms']??[]);
   }
   $a=$d['activities']['activity-independent'];$steps=self::activity_drawing_steps($a['type']);
  }
  $info=[self::activity_drawing_title($a),$steps];$stats=self::workflow_stats($d,['act-activity-independent'=>$info]);
  echo '<p class="draft-story-back"><a class="draft-back" href="'.esc_url(self::activities_url(!empty($_GET['return_pile'])&&absint($_GET['return_pile'])===$storyId?['pile'=>$storyId]:[])).'">← Retour aux activités</a></p><div class="draft-compact-activity-head"><h2 class="draft-current-story">'.esc_html($a['title']?:'Nouvelle activité').'</h2>';$activityPreview=self::activity_preview_id($story?$source:$d,$story?($cover?$coverKey:$key):'activity-independent',$a);if($activityPreview)echo '<div class="draft-activity-top-preview" style="margin:0 0 12px">'.wp_get_attachment_image($activityPreview,'thumbnail',false,['style'=>'width:80px;height:80px;object-fit:contain;border-radius:6px']).'</div>';
  if($story)echo '<div class="draft-pile-toolbar"><small>'.esc_html(str_starts_with($key,'book-')?'Livre :':'Histoire :').'</small><strong>'.esc_html($story->post_title).'</strong><a class="button" href="'.esc_url(self::url(str_starts_with($key,'book-')?['id'=>$storyId,'tab'=>'book','section'=>'files']:['id'=>$storyId,'tab'=>'activities'])).'">Aller à l’histoire</a></div>';
  echo '<div class="draft-compact-head-progress"><span class="dashicons dashicons-art" aria-hidden="true"></span><strong>'.esc_html($stats['pct']).'%</strong><small>'.esc_html($stats['done'].' / '.$stats['total'].' étapes').'</small></div></div>';
  if(isset($_GET['saved']))echo '<div class="notice notice-success inline"><p>Activité enregistrée.</p></div>';
  if($story&&($notice=get_transient('cel_draft_publish_notice_'.get_current_user_id()))){delete_transient('cel_draft_publish_notice_'.get_current_user_id());echo '<div class="notice notice-'.($notice[0]==='error'?'error':'success').' inline"><p>'.esc_html($notice[1]).'</p></div>';}
  if(isset($_GET['error']))echo '<div class="notice notice-warning inline"><p>Pour publier, valide toutes les étapes et ajoute le fichier principal et le titre.</p></div>';
  echo '<div class="draft-compact-activity-shell"><form class="draft-independent-form" data-cover="'.($cover?'true':'false').'" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
  wp_nonce_field('cel_independent_activity_save');echo '<input type="hidden" name="activity_creation_token" value="'.esc_attr(wp_generate_uuid4()).'"><input type="hidden" name="activity_modal" value="'.(!empty($_GET['activity_modal'])?'1':'0').'"><input type="hidden" name="action" value="cel_independent_activity_save"><input type="hidden" name="activity_id" value="'.esc_attr($id).'"><input type="hidden" name="linked_story" value="'.esc_attr($storyId).'"><input type="hidden" name="linked_key" value="'.esc_attr($key).'"><div class="cel-estimate" data-independent-estimate></div><div class="draft-shared-activities-layout"><div class="draft-shared-activities-main"><section class="draft-pub-card draft-activity-tab-card"><nav class="draft-activity-editor-tabs" aria-label="Fiche activité" role="tablist">';foreach(['info'=>'Informations','category'=>'Catégories','stories'=>'Histoires associées','files'=>'Fichiers'] as $tab=>$label)echo '<button type="button" role="tab" data-activity-editor-tab="'.$tab.'" aria-selected="'.($tab==='info'?'true':'false').'">'.esc_html($label).'</button>';echo '</nav>';
  self::activity_row($d,'activity-independent',false);
  if(!$story)self::activity_story_picker($id,absint($_GET['from_story']??0),0,true);elseif(!$cover&&$key!=='book-front')self::activity_story_picker(absint($a['post_id']??0),0,$storyId);else echo '<div class="draft-activity-owner-note"><strong>'.esc_html($story->post_title).'</strong> <a class="button" href="'.esc_url(self::url(['id'=>$storyId,'tab'=>'activities'])).'">Aller à l’histoire</a></div>';
  if($cover)echo '<p class="description">Les fichiers sont partagés avec la pochette audio. Une modification des images crée une version à valider dans la pochette. Le coloriage est publié avec l’audio.</p>';
  echo '</section></div><div class="draft-shared-activities-workflow"><section class="draft-pub-card"><h3>Atelier créatif</h3><div class="draft-workflow">';
  echo '<div class="draft-activity-drawing-list">';self::activity_drawing_block($d,'act-activity-independent',$info);
  echo '</div><template class="draft-activity-drawing-template">';self::activity_drawing_block([],'act-activity-placeholder',['Création de l’activité',self::activity_drawing_steps('Coloriage')]);echo '</template></div></section><section class="draft-pub-card"><h3>Mise en ligne</h3>';if(!$cover){echo '<p class="description">Illustration de présentation : moitié illustration colorée, moitié tracé noir pour un coloriage.</p>';self::activity_file_picker('activities[activity-independent]','presentation',$a['presentation']??0,'','Illustration de présentation');}echo ($cover?'<p>Publication obligatoire avec la mini-histoire audio.</p>':'<button type="submit" class="button button-primary draft-independent-publish" name="operation" value="publish">'.(($post&&$post->post_status==='publish')||($story&&get_post_status(absint($a['post_id']??0))==='publish')?'Mettre à jour le site':'Publier l’activité').'</button>').'</section></div></div><div class="draft-savebar"><div class="draft-save-actions"><span class="draft-independent-save-state" role="status">'.(($post&&$post->post_status==='publish'&&!$story)?'Enregistrement automatique · modifications privées':((!$post||$story||$post->post_status==='draft')?'Enregistrement automatique':'Modifications à publier explicitement')).'</span><button class="button button-primary" name="operation" value="save">Enregistrer les modifications</button></div></div></form></div>';
  echo '<style>.cel-drafts .draft-compact-activity-head{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:0 0 12px}.cel-drafts .draft-compact-activity-head .draft-current-story{margin:0;order:1;font-size:20px}.cel-drafts .draft-compact-activity-head .draft-activity-top-preview{order:0;margin:0!important}.cel-drafts .draft-compact-activity-head .draft-activity-top-preview img{width:58px!important;height:58px!important}.cel-drafts .draft-compact-activity-head .draft-pile-toolbar{order:2;display:flex;align-items:center;gap:6px;margin:0}.cel-drafts .draft-compact-head-progress{order:3;margin-left:12px;display:grid;grid-template-columns:20px auto;align-items:center;column-gap:5px;text-align:left;color:#75421f;background:#eadbc6;border-radius:7px;padding:5px 9px}.cel-drafts .draft-compact-head-progress>.dashicons{grid-column:1;grid-row:1/3;align-self:center;font-size:18px;width:18px;height:18px}.cel-drafts .draft-compact-head-progress>strong,.cel-drafts .draft-compact-head-progress>small{grid-column:2}.cel-drafts .draft-compact-head-progress>small{font-size:11px;line-height:1.2}.cel-drafts .draft-compact-head-progress>strong{font-size:16px!important;line-height:1.2}.cel-drafts .draft-compact-head-progress strong{font-size:20px}.cel-drafts .draft-compact-activity-shell .draft-shared-activities-layout{gap:12px;margin:0;grid-template-columns:minmax(0,1.8fr) minmax(0,1fr)}.cel-drafts .draft-compact-activity-shell .draft-pub-card{padding:12px;margin:0 0 10px;background:#fff}.cel-drafts .draft-activity-editor-tabs{display:flex;flex-wrap:wrap;gap:4px;border-bottom:1px solid #e8dfd3;margin:0 0 12px}.cel-drafts .draft-activity-editor-tabs button{flex:1;background:none;border:0;border-bottom:3px solid transparent;color:#94795e;padding:9px 6px;font-weight:600;cursor:pointer}.cel-drafts .draft-activity-editor-tabs button[aria-selected=true]{border-bottom-color:#b6814b;color:#75421f;background:#faf7f1}.cel-drafts .draft-compact-activity-shell [data-activity-editor-panel][hidden]{display:none!important}.cel-drafts .draft-compact-activity-shell .draft-activity-details{margin:0;border:0;padding:0}.cel-drafts .draft-compact-activity-shell [data-activity-editor-panel]>summary{display:none}.cel-drafts .draft-compact-activity-shell .draft-activity-grid{gap:0}.cel-drafts .draft-compact-activity-shell .draft-asset-fields{gap:9px}.cel-drafts .draft-compact-activity-shell .draft-act-description-input{min-height:75px}.cel-drafts .draft-compact-activity-shell .draft-act-close,.cel-drafts .draft-compact-activity-shell .draft-act-settings,.cel-drafts .draft-compact-activity-shell .draft-standalone-activity .draft-ill-summary{display:none!important}.cel-drafts .draft-compact-activity-shell .draft-shared-activities-workflow{position:sticky;top:44px;align-self:start}.cel-drafts .draft-compact-activity-shell .draft-workflow-row{padding:3px 6px;min-height:30px;font-size:12px}.cel-drafts .draft-compact-activity-shell .draft-workflow-row select{min-height:28px;font-size:12px}.cel-drafts .draft-compact-activity-shell .draft-activity-drawing-heading strong{font-size:12px}.cel-drafts .draft-compact-activity-shell .draft-type-picker{position:relative;min-width:0}.cel-drafts .draft-type-picker>button{width:100%;text-align:left;display:flex;justify-content:space-between;align-items:center}.cel-drafts .draft-type-pop{position:absolute;top:100%;left:0;right:0;z-index:25;background:#fff;border:1px solid #ded5c9;border-radius:7px;padding:8px;box-shadow:0 4px 14px #49351e20}.cel-drafts .draft-type-pop[hidden]{display:none}.cel-drafts .draft-type-options{max-height:180px;overflow:auto;display:grid;gap:3px}.cel-drafts .draft-type-options button{background:#faf7f1;border:0;text-align:left;padding:7px;color:#75421f;cursor:pointer}.cel-drafts .draft-type-options button:hover{background:#eadbc6}.cel-drafts .draft-type-pop .draft-add-type{margin-top:5px;width:100%}.cel-drafts .draft-compact-activity-shell .draft-custom-type{display:block}.cel-drafts .draft-compact-activity-shell .draft-custom-type-name{width:100%}@media(max-width:850px){.cel-drafts .draft-compact-activity-shell .draft-shared-activities-layout{grid-template-columns:1fr}.cel-drafts .draft-compact-activity-shell .draft-shared-activities-workflow{position:static}}</style>';
  echo '<style>.draft-activity-classification-mode{display:flex!important;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px}.draft-activity-classification-mode select{width:auto!important;max-width:100%;min-height:32px!important;padding:3px 28px 3px 8px!important;font-size:13px}.draft-story-toggle{width:100%;text-align:left}.draft-story-menu{border:1px solid #e1d7c9;border-radius:6px;padding:8px;margin-top:5px}.draft-story-menu[hidden],.draft-story-menu label[hidden],.draft-file-warning[hidden]{display:none!important}.draft-story-search{width:100%;margin-bottom:6px}.draft-story-menu .draft-tax-choices{display:grid;max-height:200px;overflow:auto;gap:4px}.draft-story-menu .draft-tax-choices>label{display:flex;align-items:center;gap:8px;padding:4px 8px;min-height:36px}.draft-story-menu .draft-story-card-thumb,.draft-story-selected .draft-story-card-thumb{flex:0 0 30px;width:30px;height:30px;border-radius:5px;overflow:hidden;background:#f1e7d8}.draft-story-menu .draft-story-card-thumb img,.draft-story-selected .draft-story-card-thumb img{width:100%;height:100%;object-fit:contain;display:block}.draft-story-thumb-placeholder{display:grid;place-items:center;color:#ab9176}.draft-story-picker-title{flex:1;min-width:0}.draft-story-selected{display:grid;gap:5px;margin-top:8px}.draft-story-selected>div{display:flex;align-items:center;gap:8px;padding:5px 8px;background:#faf7f1;border-radius:5px;font-size:13px}.draft-story-selected strong{flex:1}.draft-file-warning{display:flex;align-items:center;gap:5px;background:#fff8e6;color:#946000;border-radius:4px;padding:5px 7px;font-size:12px}</style>';
  echo '<script>document.addEventListener("DOMContentLoaded",()=>{const f=document.querySelector(".draft-independent-form");if(!f)return;const picker=f.querySelector(".draft-story-picker");if(picker){const menu=picker.querySelector(".draft-story-menu"),toggle=picker.querySelector(".draft-story-toggle"),search=picker.querySelector(".draft-story-search"),selected=picker.querySelector(".draft-story-selected"),rows=[...menu.querySelectorAll("label[data-title]")];function show(open){menu.hidden=!open;toggle.setAttribute("aria-expanded",String(open));if(open)search.focus();}function render(){selected.replaceChildren();rows.forEach(row=>{const check=row.querySelector("input");if(!check.checked)return;const item=document.createElement("div"),name=document.createElement("strong"),link=document.createElement("a");name.textContent=row.dataset.title;link.href=row.dataset.url;link.textContent="Ouvrir";const thumb=row.querySelector(".draft-story-card-thumb");if(thumb)item.append(thumb.cloneNode(true));item.append(name,link);if(check.disabled){const note=document.createElement("small");note.textContent="Origine";item.append(note);}else{const remove=document.createElement("button");remove.type="button";remove.className="button";remove.textContent="×";remove.setAttribute("aria-label","Dissocier "+row.dataset.title);remove.onclick=()=>{check.checked=false;check.dispatchEvent(new Event("change",{bubbles:true}));};item.append(remove);}selected.append(item);});if(!selected.children.length)selected.textContent="Aucune histoire associée";}toggle.onclick=()=>show(menu.hidden);picker.querySelector(".draft-story-close").onclick=()=>show(false);search.oninput=()=>rows.forEach(row=>row.hidden=!row.dataset.title.toLocaleLowerCase().includes(search.value.trim().toLocaleLowerCase()));picker.addEventListener("change",render);document.addEventListener("click",e=>{if(!picker.contains(e.target))show(false);});render();}function warnings(){const has=kind=>{const slot=f.querySelector("[data-activity-file="+kind+"]");return !!(Number(slot?.querySelector(".media-id")?.value)||slot?.querySelector(".draft-activity-pdf-value")?.value);};const labels={solution:["model","Aucun fichier solution importé."],coloring:["image","Aucun fichier à colorier importé."],final:["model","Aucun fichier final importé."],layout:["image","Aucun fichier principal importé."]};f.querySelectorAll(".draft-activity-drawing-step").forEach(row=>{const config=labels[row.dataset.key?.split("/").pop()];if(!config)return;let warning=row.nextElementSibling;if(!warning?.classList.contains("draft-file-warning")){warning=document.createElement("div");warning.className="draft-file-warning";warning.setAttribute("role","status");const icon=document.createElement("span");icon.className="dashicons dashicons-warning";icon.setAttribute("aria-hidden","true");warning.append(icon,document.createTextNode(config[1]));row.after(warning);}warning.hidden=row.querySelector("select")?.value!=="validated"||has(config[0]);});}f.addEventListener("input",()=>queueMicrotask(warnings));f.addEventListener("change",()=>queueMicrotask(warnings));new MutationObserver(records=>{if(records.some(r=>r.type==="attributes"||[...r.addedNodes].some(n=>n.nodeType===1&&(n.matches?.(".draft-activity-drawing-step")||n.querySelector?.(".draft-activity-drawing-step")))))warnings();}).observe(f,{childList:true,subtree:true,attributes:true,attributeFilter:["value"]});warnings();});</script>';
  self::estimate_assets();
  ?>
  <style>.cel-drafts [data-independent-estimate]{background:#faf4eb;border:1px solid #e8dfd3;border-radius:8px;padding:10px 14px;margin:0 0 14px}.cel-drafts [data-independent-estimate] .cel-estimate-actions{justify-content:flex-end}</style>
  <script>
  document.addEventListener('DOMContentLoaded',()=>{const f=document.querySelector('.draft-independent-form'),el=f?.querySelector('[data-independent-estimate]');if(!el)return;const head=document.querySelector('.draft-compact-activity-head');if(head){const stack=document.createElement('div');stack.className='draft-activity-estimate-stack';const progress=head.querySelector('.draft-compact-head-progress');if(progress)stack.append(progress);stack.append(el);head.append(stack);}function refresh(){const fields=[...f.querySelectorAll('.draft-activity-drawing-list .draft-workflow-row select')];const keys=fields.map(x=>x.closest('[data-key]')?.dataset.key.split('/').pop()||'');const type=(f.querySelector('.draft-activity-type')?.value||'').toLowerCase();const group=/manuel|éducati|bricolage|cuisine/.test(type)?'activity_manual':/complexe/.test(type)?'game_complex':'game_simple';const entries=keys.includes('line')?fields.map((x,i)=>({key:keys[i],state:x.value})):fields.map(x=>({key:group,state:x.value,weight:1/Math.max(1,fields.length)}));window.CelProjectEstimate?.update(el,(entries.length?entries:[{key:group,state:'todo'}]).map(e=>({...e,provisionalKind:'activity'})));}f.addEventListener('change',()=>queueMicrotask(refresh));const list=f.querySelector('.draft-activity-drawing-list');if(list)new MutationObserver(()=>refresh()).observe(list,{childList:true,subtree:true});refresh();});
  </script>
  <?php
  wp_enqueue_media();self::script();
  echo '<script>document.addEventListener("DOMContentLoaded",()=>{const f=document.querySelector(".draft-independent-form");if(!f)return;const main=f.querySelector(".draft-shared-activities-main"),row=main.querySelector(".draft-activity-row"),edit=row.querySelector(".draft-act-edit"),info=edit.querySelector(".draft-asset-fields"),files=edit.querySelector(".draft-activity-images"),cat=edit.querySelector(".draft-activity-classification");function panel(el,key){if(!el)return;el.dataset.activityEditorPanel=key;if(el.tagName==="DETAILS")el.open=true;}panel(info,"info");panel(files,"files");panel(cat,"category");edit.querySelectorAll(".draft-activity-details:not(.draft-activity-classification),.draft-activity-inherited").forEach(el=>panel(el,"stories"));main.querySelectorAll(":scope>.draft-pub-card>details,.draft-activity-owner-note").forEach(el=>panel(el,"stories"));const storyPanel=[...main.querySelectorAll("details")].find(el=>el.querySelector("[name=activity_story_links_present]"));panel(storyPanel,"stories");const grid=edit.querySelector(".draft-activity-grid");function tab(key){main.querySelectorAll("[data-activity-editor-panel]").forEach(el=>el.hidden=el.dataset.activityEditorPanel!==key);if(grid)grid.hidden=!["info","files"].includes(key);document.querySelectorAll(".draft-activity-editor-tabs [data-activity-editor-tab]").forEach(b=>b.setAttribute("aria-selected",String(b.dataset.activityEditorTab===key)));}main.querySelectorAll("[data-activity-editor-tab]").forEach(b=>b.addEventListener("click",()=>tab(b.dataset.activityEditorTab)));tab("info");const select=info.querySelector(".draft-activity-type"),custom=info.querySelector(".draft-custom-type"),old=custom?.closest("details");if(select&&custom&&!select.disabled){const wrap=document.createElement("div");wrap.className="draft-type-picker";const toggle=document.createElement("button");toggle.type="button";toggle.className="button";toggle.setAttribute("aria-expanded","false");const pop=document.createElement("div");pop.className="draft-type-pop";pop.hidden=true;const options=document.createElement("div");options.className="draft-type-options";const field=custom.querySelector("input"),add=custom.querySelector(".draft-add-type");field.placeholder="Rechercher ou créer un type…";select.after(wrap);wrap.append(toggle,pop);pop.append(custom);field.after(options);if(old)old.remove();select.hidden=true;function close(){pop.hidden=true;toggle.setAttribute("aria-expanded","false");}function draw(){toggle.textContent=select.value+" ▾";options.replaceChildren();const q=field.value.trim().toLocaleLowerCase();[...select.options].filter(o=>o.text.toLocaleLowerCase().includes(q)).forEach(o=>{const b=document.createElement("button");b.type="button";b.textContent=(o.value===select.value?"✓ ":"")+o.text;b.onclick=()=>{select.value=o.value;select.dispatchEvent(new Event("change",{bubbles:true}));field.value="";close();};options.append(b);});add.disabled=!q||[...select.options].some(o=>o.text.toLocaleLowerCase()===q);add.textContent=q?"＋ Créer « "+field.value.trim()+" »":"＋ Créer un nouveau type";}toggle.onclick=()=>{pop.hidden=!pop.hidden;toggle.setAttribute("aria-expanded",String(!pop.hidden));if(!pop.hidden){draw();field.focus();}};field.addEventListener("input",draw);field.addEventListener("keydown",e=>{if(e.key==="Enter"){e.preventDefault();if(!add.disabled)add.click();else options.querySelector("button")?.click();}if(e.key==="Escape")close();});select.addEventListener("change",()=>{draw();close();});document.addEventListener("click",e=>{if(!wrap.contains(e.target))close();});draw();}function progress(){const h=document.querySelector(".draft-compact-head-progress"),v=f.querySelector(".draft-activity-drawing-percent"),c=f.querySelector(".draft-activity-drawing-count");if(h&&v)h.querySelector("strong").textContent=v.textContent;if(h&&c)h.querySelector("small").textContent=c.textContent;}f.addEventListener("change",()=>queueMicrotask(progress));progress();});</script>';
  echo '<script>document.addEventListener("DOMContentLoaded",()=>{const f=document.querySelector(".draft-independent-form");if(!f)return;const fields=()=>[...f.querySelectorAll(".draft-workflow-state")],button=f.querySelector(".draft-independent-publish"),title=f.querySelector(".draft-act-title-input"),primary=f.querySelector("[data-activity-file=image]"),status=f.querySelector(".draft-independent-save-state");function refresh(){const cover=f.dataset.cover==="true";if(cover){const model=f.querySelector("[data-activity-file=model]");for(const [key,slot] of [["model",model],["image",primary]]){const field=fields().find(el=>el.name.endsWith("["+key+"]"));if(field){field.value=Number(slot?.querySelector(".media-id")?.value)>0?"validated":"todo";field.dataset.status=field.value;field.disabled=true;}}}const all=fields(),done=all.filter(x=>x.value==="validated").length,pct=all.length?Math.round(done*100/all.length):0;const head=document.querySelector(".draft-current-story");if(head)head.textContent=title.value.trim()||"Nouvelle activité";const derived=f.querySelector(".draft-activity-status");if(derived&&!cover&&derived.value!=="published"){derived.value=done===all.length&&title.value.trim()&&(Number(primary.querySelector(".media-id").value)||primary.querySelector(".draft-activity-pdf-value").value)?"ready":all.some(x=>x.value!=="todo")?"production":"idea";derived.dataset.status=derived.value;} f.querySelector(".draft-activity-drawing-count").textContent=done+" / "+all.length+" étapes";const progress=f.querySelector(".draft-activity-drawing-percent");if(progress)progress.textContent=pct+"%";if(button)button.disabled=!all.length||done!==all.length||!title.value.trim()||!(Number(primary.querySelector(".media-id").value)||primary.querySelector(".draft-activity-pdf-value").value);if(cover){title.readOnly=true;f.querySelector(".draft-activity-type").disabled=true;f.querySelector(".draft-activity-status").disabled=true;}}refresh();f.addEventListener("input",refresh);f.addEventListener("change",e=>{if(f.dataset.cover!=="true"&&e.target.matches(".draft-workflow-state")&&e.target.value==="todo"){const sequence=fields(),index=sequence.indexOf(e.target);if(index>=0)sequence.slice(index+1).forEach(field=>{if(!field.disabled){field.value="todo";field.dataset.status="todo";}});}refresh();});f.querySelector(".draft-workflow").addEventListener("change",refresh);'.((!$post||$story||in_array($post->post_status,['draft','publish'],true))?'const canAuto=true;':'const canAuto=false;').'const snapshot=()=>new URLSearchParams(new FormData(f)),isEmbedded=f.elements.activity_modal.value==="1";let saved=snapshot().toString(),busy=null,leaving=false,submitting=false;async function flushActivity(){if(busy){await busy;return flushActivity();}const data=snapshot(),key=data.toString();if(key===saved)return true;if(!canAuto)return false;status.textContent="Enregistrement…";busy=(async()=>{try{const result=await fetch(ajaxurl,{method:"POST",credentials:"same-origin",body:data});const j=await result.json();if(!result.ok||!j.success)throw Error(j.data?.message||"Enregistrement impossible");if(!Number(f.elements.activity_id.value)&&!Number(f.elements.linked_story.value)&&j.data?.id){f.elements.activity_id.value=j.data.id;const url=new URL(location.href);url.searchParams.delete("new");url.searchParams.set("activity",j.data.id);history.replaceState(null,"",url);const accepted=new URLSearchParams(key);accepted.set("activity_id",String(j.data.id));saved=accepted.toString();}else saved=key;status.textContent=snapshot().toString()===saved?(j.data?.pending?"✓ Enregistré automatiquement · modifications privées":"✓ Enregistré automatiquement"):"Modifications à enregistrer…";return true;}catch(e){status.textContent="Enregistrement impossible — réessaie";return false;}})();try{return await busy;}finally{busy=null;}}if(canAuto)setInterval(()=>{if(!leaving&&!busy)void flushActivity();},1800);f.addEventListener("submit",async e=>{if(submitting)return;if(busy){e.preventDefault();const submitter=e.submitter;leaving=true;await busy;submitting=true;f.requestSubmit(submitter||undefined);}else leaving=true;});window.addEventListener("beforeunload",e=>{if(!leaving&&(busy||snapshot().toString()!==saved)){e.preventDefault();e.returnValue="";}});if(isEmbedded){window.celestinCloseActivity=async()=>{if(leaving)return false;if(snapshot().toString()===saved&&!busy)return true;if(canAuto){leaving=true;const ok=await flushActivity();leaving=false;if(ok&&snapshot().toString()===saved)return true;return false;}const discard=window.confirm("Des modifications ne sont pas enregistrées. Fermer sans enregistrer ?");if(discard)leaving=true;return discard;};} });</script>';
 }

 static function save_linked_activity($v,$auto){
  $sid=absint($v['linked_story']??0);$key=sanitize_key($v['linked_key']??'');$story=self::get($sid);if(!$story||!current_user_can('edit_post',$sid))wp_die('Histoire introuvable.');
  $d=self::shared_illustrations((array)get_post_meta($sid,self::META,true));$row=(array)($v['activities']['activity-independent']??[]);$coverKey=$d['covers']['audio_cover']??'';
  $cover=$key==='__cover'||($coverKey!==''&&$key===$coverKey);$publish=!$auto&&($v['operation']??'')==='publish';$error=false;
  if($cover){
   if(!self::adaptation_enabled($d,'audio')||$publish)wp_die('Ce coloriage est publié avec l’audio.');
   $versions=self::audio_cover_versions($d);$approved=self::audio_cover_approved($d);$active=$approved?:array_key_last($versions);$current=$versions[$active]??[];
   $image=self::media($row['image']??0,'image');$model=self::media($row['model']??0,'image');
   if(!empty($row['pdf'])||!empty($row['model_pdf'])){if($auto)wp_send_json_error(['message'=>'La pochette utilise des images, pas des PDF.']);wp_safe_redirect(self::activities_url(['story'=>$sid,'activity_key'=>'__cover','error'=>1]));exit;}
   if($image!==absint($current['coloring_image']??0)||$model!==absint($current['image']??0)){
    if($approved){$active='version-'.wp_generate_uuid4();$versions[$active]=$current;}
    $versions[$active]=array_replace($current,['image'=>$model,'coloring_image'=>$image,'status'=>'review']);
    $d=self::save_audio_cover_versions(['cover_versions'=>$versions,'audio_cover_approved'=>''],$d);
   }
   $coverKey=$d['covers']['audio_cover']??'';
   if($coverKey!==''){$a=self::activity_defaults($d,$coverKey);$a['resume']=sanitize_textarea_field($row['resume']??'');$a['custom_terms']=($row['classification_mode']??'inherit')==='custom';$a['inherit_story_terms']=!$a['custom_terms'];$a['terms']=$a['custom_terms']?self::activity_clean_terms($row['terms']??[]):($d['terms']??[]);$d['activities'][$coverKey]=$a;}
   $key='__cover';
  }else{
   if(isset($d['detached_activity_keys'][$key])||(!isset($d['activities'][$key])&&!isset($d['illustrations'][$key])))wp_die('Activité introuvable.');
   $old=self::activity_defaults($d,$key);$type=sanitize_text_field($row['type']??'Coloriage')?:'Coloriage';$group=str_starts_with($key,'activity-')?'act-'.$key:'ill-'.$key;
   $states=[];foreach(self::activity_drawing_steps($type) as $step=>$label){$state=sanitize_key($v['workflow']['act-activity-independent'][$step]??'todo');$states[$step]=isset(self::editorial_statuses()[$state])?$state:'todo';}
   $d['workflow'][$group]=array_replace((array)($d['workflow'][$group]??[]),$states);
   $row['relations']=$old['relations'];$row['inherit_story_terms']=1;
   $complete=!in_array(false,array_map(static fn($state)=>$state==='validated',$states),true)&&trim(sanitize_text_field($row['title']??''))!==''&&(self::media($row['image']??0,'image')||esc_url_raw($row['pdf']??''));
   $row['status']=$complete?'ready':(count(array_filter($states,static fn($state)=>$state!=='todo'))?'production':'idea');
   $d=self::save_activities($sid,['activities'=>[$key=>$row]],$d,true);
   if($publish){if($complete)$d=self::publish_one_activity($sid,$d,$key);else $error=true;}
  }
  update_post_meta($sid,self::META,wp_slash($d));
  if(!$cover&&$key!=='book-front'&&!empty($v['activity_story_links_present'])){
   $pid=absint($d['activities'][$key]['post_id']??0);
   if(!$pid&&!empty($v['activity_story_links']))$pid=self::materialize_activity_reference($sid,$key);
   if($pid)self::save_activity_story_links($pid,$v);
  }
  if($auto)wp_send_json_success(['id'=>$sid]);
  wp_safe_redirect(self::activities_url(['story'=>$sid,'activity_key'=>$key,'saved'=>1]+(!empty($v['activity_modal'])?['activity_modal'=>1]:[])+($error?['error'=>1]:[])));exit;
 }
 static function activity_clean_terms($input){
  $out=[];foreach(self::taxonomies() as $tax=>$label){$out[$tax]=[];foreach((array)($input[$tax]??[]) as $tid){$tid=absint($tid);if($tid&&term_exists($tid,$tax))$out[$tax][]=$tid;}}return $out;
 }
 static function save_independent_activity(){
  $auto=wp_doing_ajax();if(!current_user_can('manage_options'))wp_die('Accès refusé.');
  check_admin_referer('cel_independent_activity_save');$v=wp_unslash($_POST);if(!empty($v['linked_story'])){self::save_linked_activity($v,$auto);return;}$id=absint($v['activity_id']??0);$post=$id?get_post($id):null;
  $creationToken=sanitize_key($v['activity_creation_token']??'');
  if(!$id&&$creationToken){$existing=get_posts(['post_type'=>'cel_coloriage','post_status'=>'draft','numberposts'=>1,'fields'=>'ids','meta_key'=>'_cel_activity_creation_token','meta_value'=>$creationToken]);if($existing){$id=(int)$existing[0];$post=get_post($id);}}
  if($id&&(!$post||$post->post_type!=='cel_coloriage'||!current_user_can('edit_post',$id)||get_post_meta($id,'_cel_draft_source',true)||$post->post_status==='trash'))wp_die('Activité introuvable.');
  if($auto&&$post&&!in_array($post->post_status,['draft','publish'],true))wp_send_json_error(['message'=>'Ce statut nécessite une action explicite.'],409);
  $typeObject=get_post_type_object('cel_coloriage');if(!$typeObject||!current_user_can($typeObject->cap->edit_posts)||(!$id&&!current_user_can($typeObject->cap->create_posts)))wp_die('Accès refusé.');
  $row=(array)($v['activities']['activity-independent']??[]);$title=trim(sanitize_text_field($row['title']??''));$type=sanitize_text_field($row['type']??'Coloriage')?:'Coloriage';$resume=sanitize_textarea_field($row['resume']??'');
  $image=self::media($row['image']??0,'image');$model=self::media($row['model']??0,'image');$pdf=esc_url_raw($row['pdf']??'');$modelPdf=esc_url_raw($row['model_pdf']??'');
  $state=sanitize_key($row['status']??'idea');if(!isset(self::statuses()[$state]))$state='idea';if($state==='published'&&(!$post||$post->post_status!=='publish'))$state='ready';
  $workflow=[];foreach(self::activity_drawing_steps($type) as $key=>$label){$step=sanitize_key($v['workflow']['act-activity-independent'][$key]??'todo');$workflow[$key]=isset(self::editorial_statuses()[$step])?$step:'todo';}
  $complete=!in_array(false,array_map(static fn($step)=>$step==='validated',$workflow),true)&&$title!==''&&($image||$pdf);$publish=!$auto&&($v['operation']??'')==='publish';
  if($publish&&!current_user_can($typeObject->cap->publish_posts))wp_die('Permission de publication manquante.');
  $state=$complete?'ready':(count(array_filter($workflow,static fn($step)=>$step!=='todo'))?'production':'idea');
  if($post&&$post->post_status==='publish'&&!$publish){
   $relations=[];foreach(['cel_livre','cel_histoire','cel_personnage'] as $kind)$relations[$kind]=self::publication_relation_ids($row['relations'][$kind]??[],$kind);
   $private=['activity'=>['title'=>$title,'resume'=>$resume,'type'=>$type,'image'=>$image,'model'=>$model,'presentation'=>self::media($row['presentation']??0,'image'),'pdf'=>$pdf,'model_pdf'=>$modelPdf,'status'=>'published','terms'=>self::activity_clean_terms($row['terms']??[]),'relations'=>$relations],'workflow'=>$workflow];
   if(!empty($v['activity_story_links_present']))$private['story_links']=array_values(array_unique(array_filter(array_map('absint',(array)($v['activity_story_links']??[])),static fn($sid)=>self::get($sid)&&current_user_can('edit_post',$sid))));
   update_post_meta($id,'_cel_independent_activity_private',wp_slash($private));
   if($auto){if(get_post_meta($id,'_cel_independent_activity_private',true)!=$private)wp_send_json_error(['message'=>'Enregistrement incomplet.'],500);wp_send_json_success(['id'=>$id,'pending'=>true]);}
   wp_safe_redirect(self::activities_url(['activity'=>$id,'saved'=>1]+(!empty($v['activity_modal'])?['activity_modal'=>1]:[])));exit;
  }
  if($post&&$post->post_status==='publish'&&!$complete){wp_safe_redirect(self::activities_url(['activity'=>$id,'error'=>1]+(!empty($v['activity_modal'])?['activity_modal'=>1]:[])));exit;}
  $data=['post_type'=>'cel_coloriage','post_title'=>$title?:'Activité sans titre','post_excerpt'=>$resume,'post_status'=>$post?$post->post_status:'draft'];if($id)$data['ID']=$id;
  $saved=wp_insert_post(wp_slash($data),true);if(is_wp_error($saved)||!$saved){if($auto)wp_send_json_error();wp_die('Enregistrement impossible.');}$id=(int)$saved;
  if($creationToken&&!$post)update_post_meta($id,'_cel_activity_creation_token',$creationToken);
  update_post_meta($id,'_cel_independent_activity_status',$state);update_post_meta($id,'_cel_independent_activity_workflow',$workflow);
  foreach(['resume'=>$resume,'type'=>$type,'pdf'=>$pdf] as $key=>$val)update_post_meta($id,'_cel_f_'.$key,wp_slash($val));
  update_post_meta($id,'_cel_pdf_url',$pdf);update_post_meta($id,'_cel_activity_solution_pdf',$modelPdf);update_post_meta($id,'_cel_activity_presentation',self::media($row['presentation']??0,'image'));
  if($image){update_post_meta($id,'_cel_section_image_principal',$image);set_post_thumbnail($id,$image);}else{delete_post_meta($id,'_cel_section_image_principal');delete_post_thumbnail($id);}
  if($model)update_post_meta($id,'_cel_section_image_modele_colore',$model);else delete_post_meta($id,'_cel_section_image_modele_colore');
  foreach(self::taxonomies() as $tax=>$label)if(is_object_in_taxonomy('cel_coloriage',$tax))wp_set_object_terms($id,array_values(array_filter(array_map('absint',(array)($row['terms'][$tax]??[])),static fn($tid)=>term_exists($tid,$tax))),$tax);
  $relations=(array)get_post_meta($id,'_cel_relations',true);foreach(['cel_livre','cel_histoire','cel_personnage'] as $kind)$relations[$kind]=self::publication_relation_ids($row['relations'][$kind]??[],$kind);update_post_meta($id,'_cel_relations',$relations);
  self::save_activity_story_links($id,$v);
  if($publish&&$complete){$result=wp_update_post(['ID'=>$id,'post_status'=>'publish'],true);if(is_wp_error($result))wp_die('Publication impossible.');update_post_meta($id,'_cel_independent_activity_status','published');delete_post_meta($id,'_cel_independent_activity_private');}
  if($auto)wp_send_json_success(['id'=>$id]);
  wp_safe_redirect(self::activities_url(['activity'=>$id,'saved'=>1]+(!empty($v['activity_modal'])?['activity_modal'=>1]:[])+($publish&&!$complete?['error'=>1]:[])));exit;
 }
 static function publication_text($body){
  return sanitize_textarea_field(html_entity_decode(wp_strip_all_tags(str_replace(['</p>','</div>','<br>','<br/>','<br />'],["</p>\n","</div>\n","\n","\n","\n"],$body)),ENT_QUOTES,'UTF-8'));
 }
 static function publication_changes($d,$title,$body){
  $id=self::publication_story_id($d);if(!$id||get_post_status($id)!=='publish')return [];
  $cfg=(array)($d['audio_publication']??[]);$cover=$d['covers']['audio_cover']??'';
  $changes=[];
  if(get_the_title($id)!==$title||get_post_meta($id,'_cel_f_resume',true)!==($d['summary']??''))$changes[]='Informations de l’histoire';
  if((string)get_post_meta($id,'_cel_f_texte',true)!==(!empty($cfg['read_text'])?self::publication_text($body):''))$changes[]='Texte intégral';
  foreach(['narration'=>['full','audio','Narration'],'teaser'=>['summary','resume_audio','Résumé audio']] as $key=>$info)if((string)get_post_meta($id,'_cel_f_'.$info[1],true)!==self::publication_audio_url($d,$info[0],absint($cfg[$key]??0),true))$changes[]=$info[2];
  if((int)get_post_thumbnail_id($id)!==(int)($d['illustrations'][$cover]['image']??0))$changes[]='Pochette audio';
  $pid=absint($d['activities'][$cover]['post_id']??0);
  if(!$pid||get_post_status($pid)!=='publish'||(int)get_post_meta($pid,'_cel_section_image_principal',true)!==(int)($d['activities'][$cover]['image']??0)||(int)get_post_meta($pid,'_cel_section_image_modele_colore',true)!==(int)($d['illustrations'][$cover]['image']??0))$changes[]='Coloriage obligatoire';
  foreach(self::taxonomies() as $tax=>$label){
   if(!is_object_in_taxonomy('cel_histoire',$tax))continue;
   $old=wp_get_object_terms($id,$tax,['fields'=>'ids']);if(is_wp_error($old))continue;
   $old=array_map('intval',$old);$new=array_map('intval',(array)($d['terms'][$tax]??[]));sort($old);sort($new);
   if($old!==$new){$changes[]='Classement';break;}
  }
  $rel=(array)get_post_meta($id,'_cel_relations',true);
  foreach((array)($cfg['selected_activity_keys']??[]) as $key){if(!isset($d['activities'][$key])||!self::activity_destination($d,$key,'audio'))continue;$state=self::publication_activity_state($d,$key);if($state['ready']&&!in_array($state['post_status'],['publish','future'],true)){$changes[]='Activités supplémentaires';break;}}
  foreach(self::associated_activity_ids($d) as $pid){$snapshot=self::associated_activity_snapshot($pid);if(!$snapshot)continue;if((get_post_status($pid)==='publish'&&!in_array($pid,array_map('intval',(array)($rel['cel_coloriage']??[])),true))||($snapshot['state']['ready']&&in_array($pid,(array)($cfg['selected_activity_ids']??[]),true)&&!in_array(get_post_status($pid),['publish','future'],true))){$changes[]='Activités supplémentaires';break;}}
  $managed=(array)get_post_meta($id,'_cel_draft_managed_relations',true);
  $expectedCharacters=self::story_character_ids($d);
  if(array_diff($expectedCharacters,array_map('intval',(array)($rel['cel_personnage']??[])))||array_diff(array_map('intval',(array)($managed['cel_personnage']??[])),$expectedCharacters))$changes[]='Personnages associés';
  $expectedActivities=array_values(array_filter(self::associated_activity_ids($d),static fn($pid)=>in_array(get_post_status($pid),['publish','future'],true)));
  foreach((array)($d['activities']??[]) as $key=>$a){$pid=absint($a['post_id']??0);if($pid&&($key===$cover||self::activity_destination($d,$key,'audio'))&&in_array(get_post_status($pid),['publish','future'],true))$expectedActivities[]=$pid;}
  if(array_diff($expectedActivities,array_map('intval',(array)($rel['cel_coloriage']??[])))||array_diff(array_map('intval',(array)($managed['cel_coloriage']??[])),$expectedActivities))$changes[]='Activités supplémentaires';
  return array_values(array_unique($changes));
 }
 static function audio_publication_panel($d,$p){
  $id=self::publication_story_id($d);$status=$id?get_post_status($id):'';$settings=(array)($d['audio_publication']??[]);
  $title=$p?$p->post_title:'';$body=$p?$p->post_content:'';$publicationChanges=self::publication_changes($d,$title,$body);
  $notice=get_transient('cel_draft_publish_notice_'.get_current_user_id());if($notice){delete_transient('cel_draft_publish_notice_'.get_current_user_id());echo '<div class="notice notice-'.($notice[0]==='error'?'error':'success').' inline"><p>'.esc_html($notice[1]).'</p></div>';}
  echo '<input type="hidden" name="audio_publication_present" value="1"><div class="draft-publish-layout"><div class="draft-publish-main">';
  echo '<section class="draft-pub-card"><div class="draft-pub-heading"><h3>Contenu de la mini-histoire</h3><span class="draft-pub-linked">↔ Lié à l’histoire</span></div><label>Titre public<input class="draft-pub-title-preview" type="text" readonly value="'.esc_attr($title).'"></label><label>Résumé affiché sur le site<textarea class="draft-pub-summary-preview" rows="4" readonly>'.esc_textarea($d['summary']??'').'</textarea></label><div class="draft-pub-content-item draft-pub-classification-box"><div class="draft-pub-classification-head"><strong>Classement de l’histoire</strong><span class="draft-pub-linked">✓ Lié</span></div><div class="draft-pub-tax-chips">';
  foreach(self::taxonomies() as $tax=>$label){
   echo '<div class="draft-tag-group" data-tax="'.esc_attr($tax).'"><strong>'.esc_html($label).'</strong><div class="draft-tag-values">';$filled=false;
   foreach((array)($d['terms'][$tax]??[]) as $tid){$term=get_term((int)$tid,$tax);if(!$term||is_wp_error($term))continue;if($tax==='cel_book_event'&&in_array(mb_strtolower(trim($term->name)),['aucun','(aucun)'],true))continue;echo self::category_chip($term->name,$tax);$filled=true;}
   if(!$filled)echo '<span class="draft-tag-empty">'.($tax==='cel_book_event'?'Aucun':'Non renseigné').'</span>';echo '</div></div>';
  }
  echo '<div class="draft-tag-group" data-tax="characters"><strong>Personnages</strong><div class="draft-tag-values">';$characters=self::story_character_ids($d);foreach($characters as $cid){$image=absint(get_post_meta($cid,'_cel_section_image_identite',true))?:get_post_thumbnail_id($cid);echo '<span class="draft-classification-chip draft-character-chip">'.($image?wp_get_attachment_image($image,'thumbnail',false,['loading'=>'lazy','alt'=>'']):'').esc_html(get_the_title($cid)).'</span>';}if(!$characters)echo '<span class="draft-tag-empty">Aucun personnage associé</span>';echo '</div></div>';
  echo '</div></div><button type="button" class="button" data-pub-section="text">Modifier les informations</button></section>';
  echo '<section class="draft-pub-card"><div class="draft-pub-heading"><h3>Production audio</h3></div>';
  foreach(['narration'=>'Narration complète','teaser'=>'Résumé audio / teaser'] as $key=>$label){
   $role=$key==='narration'?'full':'summary';
   $url=self::publication_audio_url($d,$role,0,true);
   $filename=$url?rawurldecode(wp_basename((string)wp_parse_url($url,PHP_URL_PATH))):'';
   echo '<div class="draft-pub-content-item draft-pub-audio-item" data-role="'.esc_attr($role).'"><span class="draft-pub-tile dashicons dashicons-format-audio"></span><div class="draft-pub-content-copy"><strong>'.esc_html($label).'</strong><div class="draft-pub-audio-file"><span class="draft-pub-audio-filename">'.esc_html($filename?:'Aucune version validée').'</span><span class="draft-pub-audio-valid"'.($url?'':' hidden').'><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> Version validée</span></div><input type="hidden" name="audio_publish_'.esc_attr($key).'" value="0"><audio class="draft-pub-audio-player" controls preload="none" aria-label="'.esc_attr('Écouter : '.$label).'"'.($url?' src="'.esc_url($url).'"':' hidden').'></audio></div></div>';
  }
  echo '<div class="draft-pub-content-item"><span class="draft-pub-tile dashicons dashicons-format-image"></span><div class="draft-pub-content-copy"><strong>Pochette audio</strong><small class="draft-pub-cover-state">Onglet 4</small></div><button type="button" class="button" data-pub-section="artwork">Voir</button></div></section><section class="draft-pub-card"><h3>Texte intégral</h3><div class="draft-pub-content-item"><span class="draft-pub-tile dashicons dashicons-edit-page"></span><div class="draft-pub-content-copy"><strong>Lecture du texte intégral</strong><small>Récupéré depuis le texte original</small></div><div class="draft-pub-text-actions"><label><input type="checkbox" name="audio_publish_read_text" value="1" '.checked($settings['read_text']??true,true,false).'> Afficher</label><button type="button" class="button draft-pub-text-open" aria-haspopup="dialog">Voir le texte</button></div></div></section>';
  echo '<dialog class="draft-file-dialog draft-pub-text-dialog" aria-labelledby="draft-pub-text-heading"><div class="draft-file-dialog-head"><h3 id="draft-pub-text-heading">Texte intégral</h3><button type="button" class="button draft-pub-text-close" aria-label="Fermer">×</button></div><h4 class="draft-pub-text-story">'.esc_html($title).'</h4><div class="draft-pub-text-body">'.esc_html(self::publication_text($body)?:'Aucun texte original enregistré.').'</div><div class="draft-dialog-actions"><button type="button" class="button button-primary draft-pub-text-close">Fermer</button></div></dialog>';
  echo '<dialog class="draft-file-dialog draft-pub-coloring-dialog" aria-labelledby="draft-pub-coloring-heading"><div class="draft-file-dialog-head"><h3 id="draft-pub-coloring-heading">Coloriage de la pochette</h3><button type="button" class="button draft-pub-coloring-close" aria-label="Fermer">×</button></div><div class="draft-pub-coloring-dialog-grid"><div class="draft-pub-cover-file"><strong>Fichier à colorier</strong><div class="draft-pub-coloring-preview"></div></div><div class="draft-pub-cover-file"><strong>Exemple colorié / solution</strong><div class="draft-pub-colored-preview"></div></div></div><div class="draft-dialog-actions"><button type="button" class="button button-primary draft-pub-coloring-close">Fermer</button></div></dialog>';
  echo '<section class="draft-pub-card"><h3>Personnages de l’histoire</h3>';
  echo '<div class="draft-publication-character-summary">';foreach(self::story_character_ids($d) as $cid)echo '<span class="draft-classification-chip">'.esc_html(get_the_title($cid)).'</span>';if(!self::story_character_ids($d))echo '<span class="draft-tag-empty">Aucun personnage associé</span>';echo '</div><button type="button" class="button draft-publication-character-edit">Modifier dans le classement</button>';
  echo '<p class="description">Seules les fiches publiques apparaissent sur le site.</p></section>';
  echo '<section class="draft-pub-card"><div class="draft-pub-heading"><h3>Activités</h3><a class="button" href="'.esc_url(self::url(['id'=>$p?$p->ID:0,'tab'=>'activities'])).'">Gérer</a></div><h4 class="draft-pub-activity-heading">Activité par défaut</h4><div class="draft-pub-content-item"><span class="draft-pub-tile dashicons dashicons-art"></span><div class="draft-pub-content-copy"><strong>Coloriage de la pochette</strong><small>Publication obligatoire avec l’audio</small></div><button type="button" class="button draft-pub-coloring-open" aria-haspopup="dialog">Voir</button></div><div class="draft-pub-heading"><h4 class="draft-pub-activity-heading">Activités supplémentaires</h4><button type="button" class="button draft-pub-activities-open">Associer une activité</button></div><div class="draft-pub-activities-summary" aria-live="polite"></div><dialog class="draft-file-dialog draft-pub-activities-dialog" aria-label="Associer une activité"><div class="draft-file-dialog-head"><h3>Associer une activité</h3><button type="button" class="button draft-pub-activities-cancel" aria-label="Fermer">×</button></div><input type="search" class="draft-pub-activities-search" placeholder="Rechercher une activité…" aria-label="Rechercher une activité"><select class="draft-pub-activities-filter" aria-label="Filtrer par statut"><option value="">Tous les statuts</option><option value="ready">Prêtes à publier</option><option value="pending">En préparation</option><option value="published">Publiées / programmées</option></select><div class="draft-pub-activities-list">';
  $cover=$d['covers']['audio_cover']??'';$hasActivities=false;
  foreach((array)($d['activities']??[]) as $key=>$a){
   if($key===$cover||empty($a['title'])||!self::activity_destination($d,$key,'audio'))continue;$hasActivities=true;
   $pid=absint($a['post_id']??0);$state=self::publication_activity_state($d,$key);
   $published=$state['post_status']==='publish';$scheduled=$state['post_status']==='future';$ready=$state['ready'];
   echo '<div class="draft-pub-content-item draft-pub-activity-option" data-state="'.($published||$scheduled?'published':($ready?'ready':'pending')).'"><span class="draft-pub-tile dashicons dashicons-art"></span><div class="draft-pub-content-copy"><strong>'.esc_html($a['title']).'</strong><small>'.esc_html($a['type']??'Activité').' · '.esc_html($state['label']).' · '.esc_html($state['pct']).'%</small>';
   if($published)echo '<a href="'.esc_url(get_permalink($pid)).'" target="_blank" rel="noopener">Voir la fiche publique</a>';
   echo '</div>';
   if($published||$scheduled)echo '<span class="draft-pub-linked">'.($published?'✓ Publiée':'✓ Programmée').'</span>';
   else echo '<label class="draft-pub-activity-choice"><input type="checkbox" name="audio_publish_activity_keys[]" value="'.esc_attr($key).'" '.checked($ready&&in_array($key,(array)($settings['selected_activity_keys']??[]),true),true,false).' '.disabled(!$ready,true,false).'> '.($ready?'Publier avec l’audio':'Non disponible').'</label>';
   echo '</div>';
  }
  foreach(self::associated_activity_ids($d) as $linkedId){
   $snapshot=self::associated_activity_snapshot($linkedId);if(!$snapshot)continue;$hasActivities=true;
   $state=$snapshot['state'];$a=$snapshot['activity'];$published=$state['post_status']==='publish';$scheduled=$state['post_status']==='future';$ready=$state['ready'];
   echo '<div class="draft-pub-content-item draft-pub-activity-option" data-state="'.($published||$scheduled?'published':($ready?'ready':'pending')).'"><span class="draft-pub-tile dashicons dashicons-admin-links"></span><div class="draft-pub-content-copy"><strong>'.esc_html($a['title']).'</strong><small>'.esc_html($a['type'].' · '.$state['label'].' · '.$state['pct'].'%').'</small></div>';
   if($published||$scheduled)echo '<span class="draft-pub-linked">'.($published?'✓ Publiée':'✓ Programmée').'</span>';
   else echo '<label class="draft-pub-activity-choice"><input type="checkbox" name="audio_publish_associated_ids[]" value="'.esc_attr($linkedId).'" '.checked($ready&&in_array($linkedId,(array)($settings['selected_activity_ids']??[]),true),true,false).' '.disabled(!$ready,true,false).'> '.($ready?'Publier avec l’audio':'Non disponible').'</label>';
   echo '</div>';
  }
  if(!$hasActivities)echo '<small>Aucune activité supplémentaire pour le moment.</small>';
  echo '</div><p class="draft-pub-activities-empty" hidden>Aucune activité ne correspond à la recherche.</p><div class="draft-dialog-actions"><button type="button" class="button draft-pub-activities-cancel">Annuler</button><button type="button" class="button button-primary draft-pub-activities-confirm">Appliquer la sélection</button></div></dialog></section></div><div class="draft-publish-side">';
  echo '<section class="draft-pub-card"><h3>Mise en ligne</h3><div class="draft-pub-status" role="status" data-status="'.esc_attr($status).'" data-changed="'.($publicationChanges?'true':'false').'">'.esc_html($status==='publish'?($publicationChanges?'Publié · Mise à jour nécessaire':'Publié · À jour'):($status==='future'?'Publication programmée':'Non publié')).'</div>'.($status==='publish'?'<a class="draft-public-version-link" href="'.esc_url(get_permalink($id)).'" target="_blank" rel="noopener">Voir la version actuellement en ligne <span class="dashicons dashicons-external" aria-hidden="true"></span></a>':'').'<div class="draft-pub-changes" aria-live="polite"></div><div class="draft-pub-checklist" aria-live="polite"></div><label class="draft-pub-check draft-pub-information-review" data-ready="'.(($settings['information_review']??'review')==='approved'?'true':'false').'"><span>Vérifier les informations</span><select name="audio_publish_information_review" aria-label="Statut de la vérification des informations"><option value="review" '.selected($settings['information_review']??'review','review',false).'>En vérification</option><option value="approved" '.selected($settings['information_review']??'review','approved',false).'>Tout est bon</option></select></label><div class="draft-pub-progress"><span></span></div></section>';
  echo '<section class="draft-pub-card draft-publication-settings"><h3>Paramètres de publication</h3>';
  if($status==='publish'){
   echo '<input type="hidden" name="audio_publish_mode" value="now"><input type="hidden" name="audio_publish_date" value=""><p class="draft-publication-hint">Les modifications restent privées jusqu’à la mise à jour.</p>';
  }else{
   echo '<label class="draft-publication-mode">Publication<select name="audio_publish_mode"><option value="now" '.selected($settings['mode']??'now','now',false).'>Publier maintenant</option><option value="schedule" '.selected($settings['mode']??'now','schedule',false).'>Programmer</option></select></label><label class="draft-pub-date"'.(($settings['mode']??'now')==='schedule'?'':' hidden').'>Date et heure (heure du site)<input type="datetime-local" name="audio_publish_date" value="'.esc_attr($settings['date']??'').'"></label>';
  }
  echo '<button type="submit" class="button button-primary draft-publication-primary" name="operation" value="publish_audio">'.($status==='publish'?'Mettre à jour le site':(($settings['mode']??'now')==='schedule'?'Programmer la publication':'Publier sur le site')).'</button>';
  echo '<details class="draft-publication-preview"'.($status==='publish'?'':' open').'><summary>Aperçu avant publication</summary><div class="draft-publication-preview-actions"><button type="submit" class="button" name="operation" value="preview_audio">Préparer l’aperçu</button>';
  $preview=absint($d['audio_preview_id']??0);
  if($preview&&get_post_type($preview)==='cel_histoire'&&get_post_status($preview)==='draft'&&current_user_can('edit_post',$preview))echo '<a class="button" target="_blank" rel="noopener" href="'.esc_url(get_preview_post_link($preview)).'">Voir l’aperçu <span class="dashicons dashicons-external" aria-hidden="true"></span></a>';
  echo '</div></details>';
  if(in_array($status,['publish','future'],true))echo '<div class="draft-publication-withdraw"><button type="submit" class="button" name="operation" value="unpublish_audio">'.($status==='future'?'Annuler la programmation':'Retirer de la publication').'</button></div>';
  if($status!=='publish')echo '<small class="draft-publication-hint">La sauvegarde automatique reste privée.</small>';
  echo '</section></div></div>';
  echo '<input type="hidden" class="draft-pub-initial-changes" value="'.esc_attr(wp_json_encode(self::publication_changes($d,$title,$body))).'">';
 }
 static function publication_audio_url($d,$role,$selected=0,$validated=true){
  foreach(array_reverse((array)($d['audio_files']??[])) as $file){
   if(self::audio_role($file)!==$role||($selected&&(int)($file['id']??0)!==$selected))continue;
   if($validated&&!in_array($file['status']??'todo',['validated','done'],true))continue;
   $mid=self::media($file['id']??0,'audio');if($mid&&($url=wp_get_attachment_url($mid)))return esc_url_raw($url);
  }
  return '';
 }
 static function publication_notice($d,$kind,$message){
  set_transient('cel_draft_publish_notice_'.get_current_user_id(),[$kind,$message],120);return $d;
 }
 static function publish_associated_activity($draftId,$d,$pid){
  $pid=absint($pid);$type=get_post_type_object('cel_coloriage');
  if(!$pid||!in_array($pid,self::associated_activity_ids($d),true)||!$type||!current_user_can($type->cap->publish_posts)||!current_user_can('edit_post',$pid))return self::publication_notice($d,'error','Activité non associée ou permission de publication manquante.');
  $snapshot=self::associated_activity_snapshot($pid);
  if(!$snapshot||!$snapshot['state']['ready']||$snapshot['state']['pct']!==100||in_array(get_post_status($pid),['trash','future'],true))return self::publication_notice($d,'error','Valide toutes les étapes et ajoute le fichier principal avant de publier.');
  $story=self::publication_story_id($d);
  if($story&&!current_user_can('edit_post',$story))return self::publication_notice($d,'error','Permission de modification de l’histoire manquante.');
  $owner=absint(get_post_meta($pid,'_cel_draft_source',true));$key=sanitize_key(get_post_meta($pid,'_cel_draft_activity_key',true));
  if($owner){
   if($owner===$draftId||!self::get($owner)||!$key||!current_user_can('edit_post',$owner))return self::publication_notice($d,'error','Impossible de modifier la fiche d’origine.');
   $source=(array)get_post_meta($owner,self::META,true);
   if(absint($source['activities'][$key]['post_id']??0)!==$pid||!self::publication_activity_state($source,$key)['ready'])return self::publication_notice($d,'error','La fiche d’origine n’est pas prête.');
   $source=self::publish_one_activity($owner,$source,$key);update_post_meta($owner,self::META,wp_slash($source));
  }else{
   if(get_post_status($pid)!=='publish'){
    $result=wp_update_post(['ID'=>$pid,'post_status'=>'publish','post_date'=>current_time('mysql'),'post_date_gmt'=>current_time('mysql',true)],true);
    if(is_wp_error($result)||get_post_status($pid)!=='publish')return self::publication_notice($d,'error','Publication impossible.');
   }
   update_post_meta($pid,'_cel_independent_activity_status','published');
  }
  if(get_post_status($pid)!=='publish')return self::publication_notice($d,'error','Publication impossible.');
  if($story&&get_post_status($story)==='publish'){
   $relations=(array)get_post_meta($story,'_cel_relations',true);
   $relations['cel_coloriage']=array_values(array_unique(array_merge(array_map('intval',(array)($relations['cel_coloriage']??[])),[$pid])));
   update_post_meta($story,'_cel_relations',$relations);
   $managed=(array)get_post_meta($story,'_cel_draft_managed_relations',true);
   $managed['cel_coloriage']=array_values(array_unique(array_merge(array_map('intval',(array)($managed['cel_coloriage']??[])),[$pid])));
   update_post_meta($story,'_cel_draft_managed_relations',$managed);
  }
  return self::publication_notice($d,'success','Activité publiée. Le texte et l’audio de l’histoire restent inchangés.');
 }
 static function publish_one_activity($draftId,$d,$key){
  if($key==='book-front'||$key===($d['covers']['audio_cover']??'')||!isset($d['activities'][$key]))return self::publication_notice($d,'error','Activité introuvable ou coloriage réservé à la publication audio.');
  $a=self::activity_defaults($d,$key);$type=get_post_type_object('cel_coloriage');
  if(!$type||!current_user_can($type->cap->publish_posts)||!in_array($a['status'],['ready','published'],true)||!$a['title']||(!$a['image']&&!$a['pdf']))return self::publication_notice($d,'error','L’activité doit être prête, avec un titre et un fichier principal.');
  $story=self::publication_story_id($d);if($story&&!current_user_can('edit_post',$story))return self::publication_notice($d,'error','Permission de modification de l’histoire manquante.');
  $pid=absint($a['post_id']??0);
  if($pid&&get_post_type($pid)==='cel_coloriage'){
   $existing=(array)get_post_meta($pid,'_cel_relations',true);
   foreach(['cel_livre','cel_histoire','cel_personnage'] as $kind)$a['relations'][$kind]=array_values(array_unique(array_merge((array)($a['relations'][$kind]??[]),(array)($existing[$kind]??[]))));
  }
  if($story){
   $links=array_map('intval',(array)($a['relations']['cel_histoire']??[]));
   $a['relations']['cel_histoire']=array_values(self::activity_destination($d,$key,'audio')?array_unique(array_merge($links,[$story])):array_diff($links,[$story]));
  }
  if(empty($a['custom_terms'])){$a['terms']=$d['terms']??[];$a['inherit_story_terms']=1;}else $a['inherit_story_terms']=false;
  $d=self::save_activities($draftId,['activities'=>[$key=>$a]],$d,false);
  $pid=absint($d['activities'][$key]['post_id']??0);
  if(!$pid||get_post_type($pid)!=='cel_coloriage'||!current_user_can('edit_post',$pid)||(int)get_post_meta($pid,'_cel_draft_source',true)!==$draftId||get_post_meta($pid,'_cel_draft_activity_key',true)!==$key||get_post_status($pid)==='trash')return self::publication_notice($d,'error','Impossible de publier cette activité.');
  if(get_post_status($pid)!=='publish'){
   $result=wp_update_post(['ID'=>$pid,'post_status'=>'publish','post_date'=>current_time('mysql'),'post_date_gmt'=>current_time('mysql',true)],true);
   if(is_wp_error($result)||get_post_status($pid)!=='publish')return self::publication_notice($d,'error','Échec de la publication de l’activité.');
  }
  $d['activities'][$key]['status']='published';
  if($story){
   $rel=(array)get_post_meta($story,'_cel_relations',true);$links=array_map('intval',(array)($rel['cel_coloriage']??[]));
   $rel['cel_coloriage']=array_values(self::activity_destination($d,$key,'audio')?array_unique(array_merge($links,[$pid])):array_diff($links,[$pid]));
   update_post_meta($story,'_cel_relations',$rel);
  }
  return self::publication_notice($d,'success','Activité publiée dans sa propre rubrique. Les contenus audio et texte de l’histoire restent inchangés.');
 }
 static function apply_audio_publication($draftId,$d,$title,$body,$action){
  $id=self::publication_story_id($d);$preview=$action==='preview_audio';$cfg=(array)($d['audio_publication']??[]);
  if(!post_type_exists('cel_histoire'))return self::publication_notice($d,'error','Le type de contenu mini-histoire est indisponible.');
  if($id&&!current_user_can('edit_post',$id))return self::publication_notice($d,'error','Tu ne peux pas modifier cette fiche.');
  if(!$id&&!empty($d['source_story_id']))return self::publication_notice($d,'error','La fiche liée est introuvable ou dans la corbeille. Restaure-la avant de publier.');
  if($action==='unpublish_audio'){
   if(!$id)return self::publication_notice($d,'error','Aucune mini-histoire publiée.');
   $result=wp_update_post(['ID'=>$id,'post_status'=>'draft'],true);
   return self::publication_notice($d,is_wp_error($result)?'error':'success',is_wp_error($result)?$result->get_error_message():'Mini-histoire retirée de la publication. Les activités et personnages restent indépendants.');
  }
  $coverKey=$d['covers']['audio_cover']??'';$cover=self::media($d['illustrations'][$coverKey]['image']??0,'image');
  $audio=self::publication_audio_url($d,'full',absint($cfg['narration']??0),!$preview);
  $teaser=self::publication_audio_url($d,'summary',absint($cfg['teaser']??0),!$preview);
  $text=sanitize_textarea_field(html_entity_decode(wp_strip_all_tags(str_replace(['</p>','</div>','<br>','<br/>','<br />'],["</p>\n","</div>\n","\n","\n","\n"],$body)),ENT_QUOTES,'UTF-8'));
  if(!$preview){
   if(($cfg['information_review']??'review')!=='approved')return self::publication_notice($d,'error','Vérifie les informations dans Mise en ligne et sélectionne « Tout est bon » avant de publier.');
   $audioScope=self::workflow_scope($d,'audio');$stats=self::workflow_stats($d,array_intersect_key($audioScope,['audio'=>true]));
   if(!self::audio_cover_approved($d))return self::publication_notice($d,'error','Sélectionne la version validée de la pochette audio avant publication.');
   if(!self::cover_activity_ready($d))return self::publication_notice($d,'error','Le coloriage de la pochette est obligatoire : importe le tracé noir et l’illustration finale dans l’onglet 3.');
   $activityType=get_post_type_object('cel_coloriage');if(!$activityType||!current_user_can($activityType->cap->publish_posts))return self::publication_notice($d,'error','Permission de publication du coloriage manquante.');
   if($stats['done']!==$stats['total']||!$audio||!$teaser||!$cover||!trim($d['summary']??'')||!trim($text)||$title==='Sans titre')return self::publication_notice($d,'error','Termine les étapes et sélectionne les fichiers validés, le résumé écrit, le texte original et l’illustration finale avant publication.');
   $type=get_post_type_object('cel_histoire');if(!$type||!current_user_can($type->cap->publish_posts))return self::publication_notice($d,'error','Permission de publication manquante.');
  }
  $status=$preview?'draft':'publish';$date='';
  if(!$preview&&($cfg['mode']??'now')==='schedule'){
   if($id&&get_post_status($id)==='publish')return self::publication_notice($d,'error','Cette histoire est déjà publiée. Choisis « Publier maintenant » pour mettre à jour sa page sans la retirer du site.');
   $raw=(string)($cfg['date']??'');$dt=DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i',$raw,wp_timezone());
   if(!$dt||$dt->format('Y-m-d\\TH:i')!==$raw||$dt->getTimestamp()<=time()+60)return self::publication_notice($d,'error','Choisis une date et une heure futures.');
   $status='future';$date=$dt->format('Y-m-d H:i:s');
  }
  // Preview uses a separate draft: it cannot overwrite an existing published version.
  $previewId=absint($d['audio_preview_id']??0);
  $validPreview=$previewId&&$previewId!==$id&&get_post_type($previewId)==='cel_histoire'&&get_post_status($previewId)==='draft'&&(int)get_post_meta($previewId,'_cel_audio_preview_source',true)===$draftId;
  $target=$preview?($validPreview?$previewId:0):($id?:($validPreview?$previewId:0));
  if($target&&!current_user_can('edit_post',$target))return self::publication_notice($d,'error','Permission de modification manquante.');
  $post=['post_type'=>'cel_histoire','post_title'=>$title,'post_excerpt'=>$d['summary']??'','post_status'=>$target?get_post_status($target):'draft'];
  if($target)$post['ID']=$target;else $post['post_content']='';
  $result=wp_insert_post(wp_slash($post),true);
  if(is_wp_error($result)||!$result)return self::publication_notice($d,'error',is_wp_error($result)?$result->get_error_message():'Impossible de créer la mini-histoire.');
  $target=(int)$result;
  if($preview){$d['audio_preview_id']=$target;update_post_meta($target,'_cel_audio_preview_source',$draftId);}
  else{$d['source_story_id']=$target;update_post_meta($draftId,'_cel_imported_story',$target);update_post_meta($target,'_cel_draft_source',$draftId);if($target===$previewId){unset($d['audio_preview_id']);delete_post_meta($target,'_cel_audio_preview_source');}}
  $oldAudio=(string)get_post_meta($target,'_cel_f_audio',true);
  foreach(['resume'=>$d['summary']??'','audio'=>$audio,'resume_audio'=>$teaser,'texte'=>!empty($cfg['read_text'])?$text:''] as $key=>$value)update_post_meta($target,'_cel_f_'.$key,wp_slash($value));
  update_post_meta($target,'_cel_story_mp3',$audio);
  if($oldAudio!==$audio)delete_post_meta($target,'_cel_f_synchronisation');
  if($cover){set_post_thumbnail($target,$cover);update_post_meta($target,'_cel_section_image_principal',$cover);}elseif($preview){delete_post_thumbnail($target);delete_post_meta($target,'_cel_section_image_principal');}
  foreach(self::taxonomies() as $tax=>$label)if(is_object_in_taxonomy('cel_histoire',$tax))wp_set_object_terms($target,array_map('intval',(array)($d['terms'][$tax]??[])),$tax);
  $characters=self::story_character_ids($d);
  $associatedIds=self::associated_activity_ids($d);$activities=array_values(array_filter($associatedIds,static fn($pid)=>in_array(get_post_status($pid),['publish','future'],true)));
  $activityKeys=[];$selectedKeys=(array)($cfg['selected_activity_keys']??[]);
  foreach((array)($d['activities']??[]) as $key=>$a){
   if($key===$coverKey||!self::activity_destination($d,$key,'audio'))continue;
   $pid=absint($a['post_id']??0);
   if($pid&&get_post_type($pid)==='cel_coloriage'&&in_array(get_post_status($pid),['publish','future'],true)){$activities[]=$pid;continue;}
   if(in_array($key,$selectedKeys,true)&&self::publication_activity_state($d,$key)['ready'])$activityKeys[]=$key;
  }
  if($coverKey!==''&&!empty($d['activities'][$coverKey]['image']))array_unshift($activityKeys,$coverKey);
  $coverPublished=false;
  foreach(array_unique($activityKeys) as $key){
   $a=self::activity_defaults($d,$key);$isCover=$key===$coverKey;
   if(!$isCover&&!$preview&&!$coverPublished)continue;
   if($isCover&&!empty($a['image'])){$a['title']=$a['title']&&$a['title']!=='Pochette audio'?$a['title']:'Coloriage – '.$title;$a['status']='ready';$a['model']=self::media($d['illustrations'][$coverKey]['image']??0,'image');}
   if(empty($a['custom_terms'])){$a['terms']=$d['terms']??[];$a['inherit_story_terms']=1;}else $a['inherit_story_terms']=false;
   if(!in_array($a['status'],['ready','published'],true)||(!$a['image']&&empty($a['pdf']))||!$a['title'])continue;
   $pid=absint($a['post_id']??0);
   if($preview){if($pid&&get_post_type($pid)==='cel_coloriage')$activities[]=$pid;continue;}
   // Keep previously published optional activities independent of audio updates.
   if($pid&&get_post_type($pid)==='cel_coloriage'&&(int)get_post_meta($pid,'_cel_draft_source',true)===$draftId&&get_post_meta($pid,'_cel_draft_activity_key',true)===$key){
    $existing=(array)get_post_meta($pid,'_cel_relations',true);
    foreach(['cel_livre','cel_histoire','cel_personnage'] as $kind)$a['relations'][$kind]=array_values(array_unique(array_merge((array)($a['relations'][$kind]??[]),(array)($existing[$kind]??[]))));
    if(!$isCover&&get_post_status($pid)==='publish'){
     $activities[]=$pid;continue;
    }
   }
   // Reuse the normal activity publisher and its per-draft identity checks.
   $a['relations']['cel_histoire']=array_values(array_unique(array_merge((array)($a['relations']['cel_histoire']??[]),[$target])));
   $d=self::save_activities($draftId,['activities'=>[$key=>$a]],$d,false);
   $pid=absint($d['activities'][$key]['post_id']??0);
   if(!$pid||get_post_type($pid)!=='cel_coloriage'||!current_user_can('edit_post',$pid)||(int)get_post_meta($pid,'_cel_draft_source',true)!==$draftId||get_post_meta($pid,'_cel_draft_activity_key',true)!==$key||get_post_status($pid)==='trash')continue;
   $ptype=get_post_type_object('cel_coloriage');
   if(get_post_status($pid)!=='publish'&&$ptype&&current_user_can($ptype->cap->publish_posts)){
    $activityPost=['ID'=>$pid,'post_status'=>$status];
    if($date){$activityPost['post_date']=$date;$activityPost['post_date_gmt']=get_gmt_from_date($date);}
    else{$activityPost['post_date']=current_time('mysql');$activityPost['post_date_gmt']=current_time('mysql',true);}
    $saved=wp_update_post(wp_slash($activityPost),true);
    if(is_wp_error($saved))continue;
   }
   if(in_array(get_post_status($pid),['publish','future'],true)){$activities[]=$pid;$d['activities'][$key]['status']=get_post_status($pid)==='publish'?'published':'ready';if($isCover&&(get_post_status($pid)==='publish'||($status==='future'&&get_post_status($pid)==='future')))$coverPublished=true;}
  }
  if(!$preview&&!$coverPublished)return self::publication_notice($d,'error','Le coloriage obligatoire n’a pas pu être publié. Vérifie sa fiche avant de relancer la mise en ligne.');
  $associatedMissing=[];
  if(!$preview&&$coverPublished){
   foreach(array_intersect($associatedIds,array_map('absint',(array)($cfg['selected_activity_ids']??[]))) as $pid){
    if(in_array($pid,$activities,true))continue;
    $snapshot=self::associated_activity_snapshot($pid);$ptype=get_post_type_object('cel_coloriage');
    if(!$snapshot||!$snapshot['state']['ready']||!$ptype||!current_user_can($ptype->cap->publish_posts)||!current_user_can('edit_post',$pid)){$associatedMissing[]=get_the_title($pid);continue;}
    $activityPost=['ID'=>$pid,'post_status'=>$status,'post_date'=>$date?:current_time('mysql'),'post_date_gmt'=>$date?get_gmt_from_date($date):current_time('mysql',true)];
    $savedActivity=wp_update_post(wp_slash($activityPost),true);
    if(is_wp_error($savedActivity)||!in_array(get_post_status($pid),['publish','future'],true)){$associatedMissing[]=get_the_title($pid);continue;}
    $activities[]=$pid;
    if(!get_post_meta($pid,'_cel_draft_source',true))update_post_meta($pid,'_cel_independent_activity_status',$status==='publish'?'published':'ready');
   }
  }
  $relations=(array)get_post_meta($target,'_cel_relations',true);
  $managed=(array)get_post_meta($target,'_cel_draft_managed_relations',true);
  foreach(['cel_personnage'=>$characters,'cel_coloriage'=>$activities] as $type=>$ids){
   $relations[$type]=array_values(array_unique(array_merge(array_diff(array_map('intval',(array)($relations[$type]??[])),array_map('intval',(array)($managed[$type]??[]))),array_map('intval',$ids))));
   $managed[$type]=array_values(array_unique(array_map('intval',$ids)));
  }
  update_post_meta($target,'_cel_relations',$relations);update_post_meta($target,'_cel_draft_managed_relations',$managed);
  if($preview)return self::publication_notice($d,'success','Aperçu préparé. Ouvre « Voir l’aperçu ». Les activités encore privées ne sont pas affichées dans cet aperçu.');
  $update=['ID'=>$target,'post_status'=>$status];
  if($date){$update['post_date']=$date;$update['post_date_gmt']=get_gmt_from_date($date);}
  elseif(get_post_status($target)!=='publish'){$update['post_date']=current_time('mysql');$update['post_date_gmt']=current_time('mysql',true);}
  $saved=wp_update_post(wp_slash($update),true);
  if(is_wp_error($saved))return self::publication_notice($d,'error',$saved->get_error_message());
  $missing=$associatedMissing;
  foreach($activityKeys as $key){if($key===$coverKey)continue;$pid=absint($d['activities'][$key]['post_id']??0);if(!$pid||!in_array(get_post_status($pid),['publish','future'],true))$missing[]=$d['activities'][$key]['title']??$key;}
  $message=$status==='future'?'Mini-histoire programmée.':'Mini-histoire publiée / mise à jour.';
  return self::publication_notice($d,$missing?'error':'success',$message.($missing?' Activités non publiées : '.implode(', ',$missing).'.':''));
 }
 static function audio_panel($d){
  echo '<style>.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-summary{grid-template-columns:24px minmax(0,1fr) auto!important;gap:8px;align-items:center}.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-row-actions{display:flex;align-items:center;justify-content:flex-end;gap:5px;grid-column:3;grid-row:1;flex-wrap:wrap}.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-summary .draft-audio-open-montage{display:inline-flex!important;align-items:center;justify-content:center;gap:4px;width:auto!important;min-width:0;height:28px;padding:0 9px!important;white-space:nowrap;line-height:26px;font-size:12px}.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-summary .draft-audio-open-montage[hidden]{display:none!important}.cel-drafts .draft-audio-library .draft-audio-open-montage .dashicons{font-size:14px;width:14px;height:14px}.cel-drafts .draft-audio-library .draft-audio-version-meta{font-size:11px;color:#786352;white-space:nowrap}.cel-drafts .draft-audio-library .draft-audio-version-meta[hidden],.cel-drafts .draft-audio-origin[hidden],.cel-drafts .draft-audio-origin-empty[hidden]{display:none!important}.cel-drafts .draft-audio-origin{min-width:0}.cel-drafts .draft-audio-origin h4{margin:7px 0;color:#75421f;font-size:12px;font-weight:600}.cel-drafts .draft-audio-origin[data-origin=import]{margin-top:8px;padding-top:8px;border-top:1px solid #e6ddd3}.cel-drafts .draft-audio-origin-rows{display:grid;gap:6px;min-width:0}.cel-drafts .draft-audio-origin-empty{font-size:12px;color:#82766b;margin:4px 0}.cel-drafts .draft-audio-compact[data-audio-origin=studio] .media-name{display:none!important}@media(max-width:700px){.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-summary{grid-template-columns:24px minmax(0,1fr)!important}.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-row-actions{grid-column:1/-1;grid-row:3;justify-content:flex-end}}
.cel-drafts .draft-audio-library #cel-audio-rows{gap:20px!important}
.cel-drafts .draft-audio-library #cel-audio-rows>.draft-audio-role-group{padding:0!important;overflow:hidden;background:#fff!important;border:1px solid #dac9b8!important;border-radius:10px;box-shadow:0 2px 6px #5137270a}
.cel-drafts .draft-audio-library #cel-audio-rows>.draft-audio-role-group>.draft-audio-role-head{margin:0!important;padding:10px 14px;background:#f5e1cb!important;color:#75421f!important;border:0;min-height:32px}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-role-head>strong,.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-role-head>strong .dashicons{color:#75421f!important}

.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-role-head strong{display:flex;align-items:center;gap:8px;font-size:15px;color:inherit!important;font-weight:700}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-role-head strong .dashicons{font-size:18px;width:18px;height:18px;color:inherit!important}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-role-head .draft-audio-add-role{background:#fffaf4!important;color:#513727!important;border:1px solid #e6d9cd!important;border-radius:6px;min-height:28px}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-role-rows{padding:10px 14px;gap:10px}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-origin{margin:0!important;padding:0!important;border:0!important;border-radius:0;background:transparent!important;box-shadow:none!important;min-width:0}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-origin[data-origin=import]{border-top:1px solid #eee5db!important;padding-top:10px!important}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-origin-rows,.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-archive-rows{gap:0}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-compact{background:transparent!important;border:0!important;border-radius:0!important;box-shadow:none!important;margin:0!important;padding:7px 0!important;min-width:0}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-compact[data-version-expanded=false]{padding:7px 0!important}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-compact+.draft-audio-compact{border-top:1px solid #eee5db!important}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-origin h4{display:flex;align-items:center;gap:6px;margin:0 0 3px!important;color:#786352!important;font-size:12px;font-weight:600}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-origin h4 .dashicons{width:16px;height:16px;font-size:16px;color:#94623e!important}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-origin[data-origin=import] h4 .dashicons{color:#786352!important}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-role-group[data-audio-role=summary]>.draft-audio-role-head{background:#f5e1cb!important}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-role-group[data-audio-role=other]>.draft-audio-role-head{background:#f5e1cb!important}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-archive:not([hidden]){margin:0 14px;padding:9px 0 12px;border:0;border-top:1px solid #eee5db;border-radius:0;background:transparent;box-shadow:none}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-archive>summary{color:#786352;font-size:12px;font-weight:600;cursor:pointer;padding:2px 0}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-archive-rows{display:grid;gap:0;margin-top:6px}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-archive:not([open])>.draft-audio-archive-rows{display:none!important}
.cel-drafts .draft-audio-library #cel-audio-rows .draft-audio-open-montage .dashicons{color:#94623e!important}
</style>';
  $files=(array)($d['audio_files']??[]);
  echo '<div class="draft-audio-library"><h3>Exports audio et versions validées</h3><p>Les fichiers générés dans le montage apparaissent ici. Écoute puis coche la version à utiliser. Les anciens fichiers restent disponibles.</p><div id="cel-audio-rows">';
  foreach(['full'=>'Histoire complète','summary'=>'Résumé audio','other'=>'Autres fichiers audio'] as $role=>$label){
   $icon=['full'=>'book-alt','summary'=>'media-audio','other'=>'portfolio'][$role];
   $group=array_filter($files,static function($file)use($role){return self::audio_role($file)===$role;});
   echo '<section class="draft-audio-role-group" data-audio-role="'.esc_attr($role).'"'.($role==='other'&&!$group?' hidden':'').'><div class="draft-audio-role-head"><strong><span class="dashicons dashicons-'.esc_attr($icon).'" aria-hidden="true"></span>'.esc_html($label).'</strong><button type="button" class="button draft-audio-add-role" data-role="'.esc_attr($role).'">+ Ajouter</button></div><div class="draft-audio-role-rows">';
   echo '<div class="draft-audio-origin" data-origin="studio"><h4><span class="dashicons dashicons-format-audio" aria-hidden="true"></span>Montages réalisés dans le studio</h4><div class="draft-audio-origin-rows"></div><p class="draft-audio-origin-empty">Aucun montage exporté.</p></div><div class="draft-audio-origin" data-origin="import"><h4><span class="dashicons dashicons-upload" aria-hidden="true"></span>'.($role==='other'?'Fichiers importés':'Montages importés').'</h4><div class="draft-audio-origin-rows"></div></div>';
   foreach($group as $i=>$a)self::audio_row($i,$a);
   echo '</div><details class="draft-audio-archive" hidden><summary>Archives</summary><div class="draft-audio-archive-rows"></div></details><p class="draft-audio-role-empty"'.($group?' hidden':'').'>Aucun fichier audio pour le moment.</p></section>';
  }
  echo '</div><button type="button" class="button" id="cel-add-audio">+ Ajouter un autre fichier audio</button><template id="cel-audio-template">';self::audio_row('audio-placeholder',['id'=>0,'note'=>'']);echo '</template></div>';
 }
 static function audio_annotations($i,$a){
  $n='audio_files['.$i.'][annotations]';
  $pending=count(array_filter((array)($a['annotations']??[]),static fn($item)=>empty($item['done'])&&trim((string)($item['comment']??''))!==''));
  echo '<div class="draft-audio-annotations" data-prefix="'.esc_attr($n).'"><div class="draft-audio-note-actions"><button type="button" class="button draft-annotation-open"><span class="dashicons dashicons-admin-comments" aria-hidden="true"></span> Annotations <span class="draft-annotation-count">'.esc_html($pending.' à corriger').'</span></button><button type="button" class="button draft-annotation-add">+ Annoter à <span class="draft-audio-time">00:00</span></button></div><dialog class="draft-annotation-dialog draft-file-dialog" aria-label="Annotations audio"><div class="draft-annotation-pinned-player"><div class="draft-file-dialog-head"><h3>Annotations audio</h3><button type="button" class="button draft-file-dialog-close" aria-label="Fermer">×</button></div><p class="draft-dialog-file-name"></p><div class="draft-dialog-audio-controls"><button type="button" class="button draft-annotation-play">▶ Écouter</button><span class="draft-audio-time">00:00</span><input type="range" class="draft-annotation-position" min="0" max="0" step="0.1" value="0" aria-label="Position de lecture"><button type="button" class="button draft-annotation-add">+ Annoter à cet instant</button></div></div><p class="draft-annotation-remaining">'.esc_html($pending.' correction(s) restante(s)').'</p><div class="draft-annotation-list">';
  foreach((array)($a['annotations']??[]) as $j=>$item){
   $key=$n.'['.$j.']';$time=max(0,(float)($item['time']??0));$display=sprintf('%02d:%02d',floor($time/60),floor($time)%60);
   echo '<div class="draft-annotation"><input type="hidden" name="'.esc_attr($key.'[time]').'" value="'.esc_attr($time).'"><button type="button" class="button draft-annotation-seek" data-time="'.esc_attr($time).'" title="Réécouter 8 secondes avant cette annotation">'.esc_html($display).'</button><textarea rows="2" name="'.esc_attr($key.'[comment]').'" placeholder="Correction à apporter…">'.esc_textarea($item['comment']??'').'</textarea><label class="draft-annotation-done"><input type="checkbox" name="'.esc_attr($key.'[done]').'" value="1" '.checked(!empty($item['done']),true,false).'> Corrigé</label><button type="button" class="button draft-annotation-remove" aria-label="Supprimer l’annotation">×</button></div>';
  }
  echo '</div><p class="draft-annotation-empty"'.(!empty($a['annotations'])?' hidden':'').'>Aucune annotation pour le moment.</p><p class="draft-annotation-save-state" role="status" aria-live="polite"></p><div class="draft-dialog-actions"><button type="button" class="button button-primary draft-file-dialog-close">Enregistrer et fermer</button></div></dialog></div>';
 }
 static function audio_row($i,$a){
  $n='audio_files['.$i.']';$url=!empty($a['id'])?wp_get_attachment_url($a['id']):'';
  $validated=in_array($a['status']??'todo',['done','validated'],true);$info=Celestin_Audio_Studio::export_info($a['id']??0);$title=$info['internal']?$info['title']:($a['note']?:($info['title']?:'Fichier audio'));$metadata=implode(' · ',array_filter([$info['version'],$info['date']]));
  echo '<div class="page-row draft-audio-compact" data-version-expanded="true" data-audio-origin="'.($info['internal']?'studio':'import').'" data-audio-date="'.esc_attr($info['timestamp']).'"><input type="hidden" class="draft-audio-archived" name="'.esc_attr($n.'[archived]').'" value="'.(!empty($a['archived'])?'1':'0').'"><input type="hidden" class="draft-audio-approval-previous" name="'.esc_attr($n.'[approval_previous_status]').'" value="'.esc_attr($a['approval_previous_status']??'').'"><input type="hidden" class="media-id" name="'.esc_attr($n.'[id]').'" value="'.esc_attr($a['id']??0).'"><div class="draft-audio-summary"><span class="dashicons dashicons-format-audio draft-audio-symbol" aria-hidden="true"></span><div class="draft-audio-title"><div class="draft-audio-title-line"><button type="button" class="draft-audio-version-toggle" aria-expanded="true" title="Replier ou déplier la version"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span><strong class="draft-audio-label">'.esc_html($title).'</strong></button><span class="draft-audio-version-meta"'.($metadata?'':' hidden').'>'.esc_html($metadata).'</span><label class="draft-audio-version-approved"><input type="checkbox" class="draft-audio-version-check" '.checked($validated,true,false).($url?'':' disabled').'> <span>Version validée</span></label><span class="draft-audio-archive-label"'.(!empty($a['archived'])?'':' hidden').'>Archivée</span></div><span class="media-name">'.esc_html(!empty($a['id'])?get_the_title($a['id']):'Aucun fichier sélectionné').'</span></div><audio class="draft-file-player" controls preload="metadata"'.($url?' src="'.esc_url($url).'"':' hidden').'></audio><div class="draft-audio-row-actions"><button type="button" class="button draft-audio-open-montage"'.($info['internal']?'':' hidden').'><span class="dashicons dashicons-controls-play" aria-hidden="true"></span> Ouvrir le montage</button><a class="button draft-audio-download" href="'.esc_url($url?:'#').'" download title="Télécharger l’audio" aria-label="Télécharger l’audio"'.($url?'':' hidden').'><span class="dashicons dashicons-download" aria-hidden="true"></span></a><button type="button" class="button draft-audio-gear" title="Modifier le fichier audio" aria-label="Modifier le fichier audio" aria-expanded="false"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span></button></div></div>';
  echo '<dialog class="draft-audio-edit draft-file-dialog" aria-label="Paramètres du fichier audio"><div class="draft-file-dialog-head"><h3>Paramètres du fichier</h3><button type="button" class="button draft-audio-close" aria-label="Fermer">×</button></div><div class="draft-audio-meta"><label>Type <select name="'.esc_attr($n.'[role]').'">';
  foreach(['full'=>'Audio monté complet','summary'=>'Résumé audio','other'=>'Autre version'] as $role=>$label)echo '<option value="'.esc_attr($role).'" '.selected(self::audio_role($a),$role,false).'>'.esc_html($label).'</option>';
  echo '</select></label>';self::editorial_select($n.'[status]',$a['status']??'todo','Statut du fichier');echo '</div>';
  echo '<div class="draft-audio-checks"'.(in_array(self::audio_role($a),['full','summary'],true)?'':' hidden').'>';
  foreach(['listen'=>'Écouter et corriger','listener'=>'Faire écouter à un proche et corriger'] as $step=>$label){
   $value=$a['checks'][$step]??'todo';
   self::editorial_select($n.'[checks]['.$step.']',$value,$label);
  }
  echo '</div>';
  echo '<label>Nom / notes du fichier<textarea class="draft-audio-note" name="'.esc_attr($n.'[note]').'" placeholder="Commentaires, corrections, version…">'.esc_textarea($a['note']??'').'</textarea></label><button type="button" class="button '.($url?'draft-audio-new-version':'cel-media').'" data-kind="audio">'.($url?'+ Ajouter une nouvelle version audio':'Choisir le fichier audio').'</button><div class="draft-dialog-actions"><button type="button" class="button cel-remove">Retirer le fichier</button><button type="button" class="button button-primary draft-audio-close">Fermer</button></div></dialog>';
  self::audio_annotations($i,$a);echo '</div>';
 }
 static function page_row($i,$r){$n='pages['.$i.']';echo '<div class="page-row"><strong class="page-label">Section '.esc_html($i+1).'</strong> <select class="page-layout" name="'.esc_attr($n.'[layout]').'"><option value="single" '.selected($r['layout'],'single',false).'>Page simple</option><option value="double" '.selected($r['layout'],'double',false).'>Double page</option></select><textarea class="page-text" name="'.esc_attr($n.'[text]').'" placeholder="Passage du texte">'.esc_textarea(wp_strip_all_tags($r['text'])).'</textarea><input type="hidden" class="media-id" name="'.esc_attr($n.'[image]').'" value="'.esc_attr($r['image']).'"><button type="button" class="button cel-media" data-kind="image">Associer une illustration</button><textarea name="'.esc_attr($n.'[note]').'" placeholder="Consignes illustration">'.esc_textarea($r['note']).'</textarea><div class="spread '.($r['layout']==='single'?'single':'').'"><div class="page-preview">'.esc_html(wp_strip_all_tags($r['text'])).'</div><div class="media-preview">'.($r['image']?wp_get_attachment_image($r['image'],'medium'):'Illustration à ajouter').'</div></div><button type="button" class="button cel-remove">Retirer</button> <button type="button" class="button cel-up">↑</button> <button type="button" class="button cel-down">↓</button></div>';}
 static function script(){?>
 <style>
 body:has(.cel-drafts) .media-modal{inset: max(42px,8vh) max(24px,12vw) max(24px,8vh);border-radius:14px;overflow:hidden;box-shadow:0 18px 70px #30282044}
 body:has(.cel-drafts) .media-modal-content{border-radius:14px;background:#fffdfa}
 body:has(.cel-drafts) .media-modal-backdrop{background:#302820;opacity:.55}
 body:has(.cel-drafts) .media-frame-title{background:#f5efe6;border-bottom:1px solid #e8dfd3}
 body:has(.cel-drafts) .media-frame-title h1{font-size:17px;color:#75421f;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;padding-right:45px}
 body:has(.cel-drafts) .media-frame-content,body:has(.cel-drafts) .media-frame-toolbar .media-toolbar{background:#fffdfa}
 body:has(.cel-drafts) .media-frame .attachments-browser .media-toolbar{background:#faf7f1}
 body:has(.cel-drafts) .media-frame .attachment .attachment-preview{border-radius:6px;overflow:hidden;box-shadow:0 0 0 1px #e4d9cb}
 body:has(.cel-drafts) .media-frame .attachment.selected{box-shadow:inset 0 0 0 2px #a88c69}
 body:has(.cel-drafts) .media-frame .attachment.details{box-shadow:inset 0 0 0 2px #80664c}
 body:has(.cel-drafts) .media-frame .attachment .check{background:#80664c;box-shadow:0 0 0 1px #80664c}
 body:has(.cel-drafts) .media-frame .media-sidebar{background:#f5efe6;border-color:#e4d9cb}
 body:has(.cel-drafts) .media-frame .button-primary{background:#80664c;border-color:#80664c;color:white}
 body:has(.cel-drafts) .media-frame .button-primary:hover{background:#674e39;border-color:#674e39}
 body:has(.cel-drafts) .media-frame input:focus,body:has(.cel-drafts) .media-frame select:focus{border-color:#a88c69;box-shadow:0 0 0 1px #a88c69}
 @media(max-width:900px){body:has(.cel-drafts) .media-modal{inset:42px 12px 12px}}
 .cel-drafts .draft-savebar:not([hidden]){right:20px;bottom:12px;width:max-content;max-width:calc(100vw - 32px);margin:0!important;align-self:flex-end}
 .cel-drafts .draft-independent-form .draft-savebar:not([hidden]){position:fixed;right:20px;bottom:12px}
 .cel-drafts form:has(.draft-savebar){padding-bottom:74px}
 @media(max-width:782px){.cel-drafts .draft-savebar:not([hidden]),.cel-drafts .draft-independent-form .draft-savebar:not([hidden]){right:10px;bottom:8px;max-width:calc(100vw - 20px)}}
 .cel-drafts .draft-writing-fullscreen-toggle{display:inline-flex!important;align-items:center;justify-content:center;min-width:32px}
 .cel-drafts .draft-writing-fullscreen-toggle .dashicons{font-size:19px;width:19px;height:19px}
 body.cel-writing-fullscreen-open{overflow:hidden!important}
 html body.wp-admin .cel-drafts .draft-writing-workspace.draft-writing-fullscreen{position:fixed!important;inset:0!important;z-index:100000!important;box-sizing:border-box!important;width:100%!important;max-width:none!important;height:100dvh!important;max-height:none!important;margin:0!important;padding:8px 18px 24px!important;border:0!important;border-radius:0!important;box-shadow:none!important;background:#ebe5de!important;overflow:auto!important;--draft-admin-offset:0px!important}
 .cel-drafts .draft-writing-fullscreen .draft-page-tools{max-width:none!important;width:100%!important;background:#fffdfa!important;border-radius:8px;margin:0 auto 6px!important}
 .cel-drafts .draft-writing-fullscreen .wp-editor-wrap{width:100%!important;max-width:none!important;margin:0 auto!important}
 .cel-drafts .draft-writing-fullscreen .cel-editor-bar-pinned{z-index:100010!important}
 .cel-drafts .draft-writing-fullscreen .draft-writing-fullscreen-toggle{background:#E89550!important;color:white!important}
 body.cel-writing-fullscreen-open .mce-floatpanel{z-index:100100!important}
 @media(max-width:782px){html body.wp-admin .cel-drafts .draft-writing-workspace.draft-writing-fullscreen{padding:5px!important}}
 </style>

 <script>
 document.addEventListener('DOMContentLoaded',()=>{
 const root=document.querySelector('.cel-drafts');if(!root)return;
 const currentStory=root.querySelector('.draft-current-story'),currentStoryInput=root.querySelector('#cel-draft-title');
  const storyHead=root.querySelector('.draft-story-topline.draft-story-title-card');
  if(storyHead){
   const sentinel=document.createElement('div');sentinel.style.cssText='height:1px;margin-bottom:-1px;pointer-events:none';storyHead.before(sentinel);
   const crumb=document.createElement('nav');crumb.className='draft-story-breadcrumb';crumb.setAttribute('aria-label','Fil d’Ariane');storyHead.append(crumb);
   function updateStoryCrumb(){
    const back=root.querySelector('.draft-story-back .draft-back'),active=root.querySelector('.draft-main-nav .nav-tab-active'),sub=root.querySelector('.draft-subtab[aria-selected="true"]');
    crumb.replaceChildren();
    function add(label,href,current=false){if(crumb.childNodes.length){const sep=document.createElement('span');sep.textContent='›';sep.setAttribute('aria-hidden','true');crumb.append(sep);}const node=document.createElement(href?'a':'span');node.textContent=label;if(href)node.href=href;if(current)node.setAttribute('aria-current','location');crumb.append(node);}
    if(back)add(back.textContent.includes('activités')?'Mes activités':'Mes histoires',back.href);
    if(active)add(active.textContent.trim(),null,!sub);
    if(sub)add(sub.textContent.trim(),null,true);
   }
   function syncStoryHead(){
    const top=parseFloat(getComputedStyle(storyHead).top)||0,pinned=sentinel.getBoundingClientRect().top<top-1;
    storyHead.classList.toggle('is-pinned',pinned);root.classList.toggle('has-pinned-story',pinned);
    root.style.setProperty('--cel-story-sticky-bottom',Math.ceil(storyHead.getBoundingClientRect().bottom+8)+'px');
   }
   updateStoryCrumb();syncStoryHead();
   let frame=0;window.addEventListener('scroll',()=>{cancelAnimationFrame(frame);frame=requestAnimationFrame(syncStoryHead);},{passive:true});
   window.addEventListener('resize',syncStoryHead);if(window.ResizeObserver)new ResizeObserver(syncStoryHead).observe(storyHead);
   const subnav=root.querySelector('.draft-adaptation-nav');if(subnav)new MutationObserver(updateStoryCrumb).observe(subnav,{subtree:true,attributes:true,attributeFilter:['aria-selected']});
  }

 const summaryArea=root.querySelector('#draft-common-summary');
 if(summaryArea){
  function resizeSummary(){
   if(!summaryArea.getClientRects().length||!summaryArea.clientWidth)return;
   summaryArea.style.height='auto';
   const style=getComputedStyle(summaryArea),borders=(parseFloat(style.borderTopWidth)||0)+(parseFloat(style.borderBottomWidth)||0);
   summaryArea.style.height=Math.ceil(summaryArea.scrollHeight+borders+1)+'px';
   summaryArea.scrollTop=0;
  }
  summaryArea.addEventListener('input',resizeSummary);
  if(window.ResizeObserver){let width=-1;new ResizeObserver(()=>{const w=summaryArea.clientWidth;if(w!==width){width=w;resizeSummary();}}).observe(summaryArea);}
  window.addEventListener('resize',resizeSummary);
  document.fonts?.ready.then(resizeSummary);requestAnimationFrame(resizeSummary);
 }
 if(currentStory&&currentStoryInput)currentStoryInput.addEventListener('input',()=>{currentStory.textContent=currentStoryInput.value.trim()||'Sans titre';});
 if(currentStoryInput){
  const resizeTitle=()=>{if(!currentStoryInput.getClientRects().length)return;currentStoryInput.style.height='auto';currentStoryInput.style.height=Math.ceil(currentStoryInput.scrollHeight+2)+'px';};
  currentStoryInput.addEventListener('input',resizeTitle);
  currentStoryInput.addEventListener('keydown',e=>{if(e.key==='Enter'&&!e.isComposing)e.preventDefault();});
  currentStoryInput.addEventListener('input',()=>{if(/[\r\n]/.test(currentStoryInput.value)){const pos=currentStoryInput.selectionStart;currentStoryInput.value=currentStoryInput.value.replace(/[\r\n]+/g,' ');currentStoryInput.setSelectionRange(pos,pos);resizeTitle();}});
  if(window.ResizeObserver){let width=-1;new ResizeObserver(()=>{const w=currentStoryInput.clientWidth;if(w!==width){width=w;resizeTitle();}}).observe(currentStoryInput);}
  window.addEventListener('resize',resizeTitle);document.fonts?.ready.then(resizeTitle);requestAnimationFrame(resizeTitle);
 }
 const statusPalette={
 idea:['○','#f3f3f3','#6b6b6b','#d8d8d8'],todo:['○','#f3f3f3','#6b6b6b','#d8d8d8'],
 writing:['✎','#fff1e3','#a85722','#edc39d'],working:['✎','#fff1e3','#a85722','#edc39d'],production:['⚙','#fff1e3','#a85722','#edc39d'],
 waiting:['◉','#eaf3ff','#356a9a','#bdd6f2'],review:['◷','#f3ecff','#7a57a8','#d4c1f0'],correction:['⚠','#fdecec','#b34a4a','#e7b5b5'],
 done:['✓','#e7f4ea','#2f6a3b','#b8d8c0'],validated:['✓','#e7f4ea','#2f6a3b','#b8d8c0'],adaptation_ready:['★','#E7D9C9','#75421F','#CDB49B'],ready:['✓','#e7f4ea','#2f6a3b','#b8d8c0'],published:['●','#d5eddb','#245e31','#a8d0b1'],paused:['Ⅱ','#efe8e1','#7a685a','#d7c8bc'],
 sketch:['✦','#eaf3ff','#356a9a','#bdd6f2'],line:['✎','#fff1e3','#a85722','#edc39d'],line_done:['✓','#e7f4ea','#2f6a3b','#b8d8c0'],color:['◈','#fce9f3','#9e4274','#eac0d7'],finish:['☀','#fff6d8','#886516','#e5d28e']
 };
 const statusSelector='select.draft-editorial-status,select.draft-progress-select,select.draft-illustration-status,select.draft-activity-status';
 function decorateStatus(el){
  [...el.options].forEach(option=>{
   const p=statusPalette[option.value];if(!p)return;
   if(!option.dataset.originalLabel)option.dataset.originalLabel=option.textContent;
   const label=p[0]+' '+option.dataset.originalLabel;if(option.textContent!==label)option.textContent=label;option.style.backgroundColor=p[1];option.style.color=p[2];
  });
  const p=statusPalette[el.value];if(p){el.style.setProperty('background-color',p[1],'important');el.style.setProperty('color',p[2],'important');el.style.setProperty('border-color',p[3],'important');}
 }
 function decorateStatuses(node=root){if(node.matches?.(statusSelector))decorateStatus(node);node.querySelectorAll?.(statusSelector).forEach(decorateStatus);}
 decorateStatuses();
 root.addEventListener('change',e=>{if(e.target.matches(statusSelector))decorateStatus(e.target);});
 new MutationObserver(records=>{records.forEach(record=>{if(record.type==='attributes'&&record.target.matches(statusSelector))decorateStatus(record.target);else if(record.type==='childList')record.addedNodes.forEach(node=>{if(node.nodeType===1)decorateStatuses(node);});});}).observe(root,{subtree:true,childList:true,attributes:true,attributeFilter:['data-status']});

 root.querySelectorAll('[data-export-format]').forEach(button=>button.addEventListener('click',async()=>{
  const group=button.closest('[data-export-tab]');
  const tab=group.dataset.exportTab, format=button.dataset.exportFormat;
  const editor=window.tinymce&&tinymce.get('cel_draft_'+tab);
  const area=document.getElementById('cel_draft_'+tab);
  const content=editor&&!editor.isHidden()?editor.getContent():area?.value||'';
  const endpoint=group.dataset.exportUrl||ajaxurl;
  const draftForm=button.closest('form')||root.querySelector('.draft-panel>form');
  const payload={action:'cel_draft_export',_wpnonce:group.dataset.exportNonce,id:draftForm?.querySelector('input[name="id"]')?.value||'0',title:document.getElementById('cel-draft-title')?.value||'',tab,format,content};
  const summaryField=draftForm?.querySelector('[name="summary"]');if(summaryField)payload.summary=summaryField.value;
  if(format==='print'){
   const form=document.createElement('form');form.method='POST';form.action=endpoint;form.target='_blank';
   Object.entries(payload).forEach(([name,value])=>{const input=document.createElement('input');input.type='hidden';input.name=name;input.value=value;form.append(input);});
   document.body.append(form);form.submit();setTimeout(()=>form.remove(),1000);return;
  }
  const old=button.innerHTML;button.disabled=true;button.textContent='Export…';
  try{
   const response=await fetch(endpoint,{method:'POST',credentials:'same-origin',cache:'no-store',body:new URLSearchParams(payload)});
   const type=response.headers.get('content-type')||'';
   if(!response.ok){
    let message='Export impossible (HTTP '+response.status+').';
    if(type.includes('application/json')){const error=await response.json();if(error?.data?.message)message=error.data.message;}
    else if(response.status===403)message+=' Vérifie ta connexion à WordPress.';
    throw Error(message);
   }
   const bytes=await response.arrayBuffer();
   const signature=new TextDecoder().decode(bytes.slice(0,5));
   if(format==='pdf'&&signature!=='%PDF-'){
    if(type.includes('application/json')){try{const error=JSON.parse(new TextDecoder().decode(bytes));if(error?.data?.message)throw Error(error.data.message);}catch(error){if(!(error instanceof SyntaxError))throw error;}}
    throw Error('Le serveur n’a pas renvoyé un PDF valide (HTTP '+response.status+').');
   }
   if(format==='docx'&&signature.slice(0,2)!=='PK')throw Error('Le serveur n’a pas renvoyé un document Word valide.');
   const blob=new Blob([bytes],{type:format==='pdf'?'application/pdf':'application/vnd.openxmlformats-officedocument.wordprocessingml.document'});const url=URL.createObjectURL(blob);
   const name=response.headers.get('content-disposition')?.match(/filename="([^"]+)"/)?.[1]||('ebauche.'+format);
   const a=document.createElement('a');a.href=url;a.download=name;document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),60000);
  }catch(error){alert(error.message);}finally{button.disabled=false;button.innerHTML=old;}
 }));
 document.getElementById('cel-add-illustration')?.addEventListener('click',()=>{
  const template=document.getElementById('cel-illustration-template');const target=document.getElementById('cel-illustration-rows');
  const key='ill-'+Date.now()+'-'+Math.random().toString(36).slice(2,8);
  const fragment=template.content.cloneNode(true);fragment.querySelectorAll('[name]').forEach(el=>el.name=el.name.replace('[placeholder]','['+key+']'));target.append(fragment);
 });
 root.addEventListener('click',e=>{
  const clear=e.target.closest('.cel-clear-media');if(clear){const slot=clear.closest('.draft-media-slot');slot.querySelector('.media-id').value='0';slot.querySelector('.media-preview').textContent='Aucune image sélectionnée';const row=slot.closest('.draft-illustration-compact');if(row)updateIllustrationSummary(row);const activity=slot.closest('.draft-activity-compact');if(activity)updateActivitySummary(activity);return;}
  const pdf=e.target.closest('.cel-pdf-media');if(pdf&&window.wp?.media){const picker=wp.media({title:'Choisir un PDF',library:{type:'application/pdf'},multiple:false});picker.on('select',()=>{pdf.closest('.draft-pdf-slot').querySelector('.draft-pdf-url').value=picker.state().get('selection').first().toJSON().url;});picker.open();}
 });
 root.addEventListener('change',e=>{if(e.target.matches('.draft-illustration-status'))e.target.dataset.status=e.target.value;});
 function createDraftActivity(title='',type='',quick=false,note='',media={}){
  const template=document.getElementById('cel-activity-template');const target=document.getElementById('cel-activity-rows');
  if(!template||!target)return;
  const key='activity-'+Date.now()+'-'+Math.random().toString(36).slice(2,8);
  const fragment=template.content.cloneNode(true);fragment.querySelectorAll('[name]').forEach(el=>el.name=el.name.replace('[activity-placeholder]','['+key+']'));target.append(fragment);
  const row=target.lastElementChild;
  if(quick){
   row.querySelector('.draft-act-title-input').value=title;
   row.querySelector('.draft-activity-type').value=type;
   row.querySelector('.draft-act-description-input').value=note;
   for(const kind of ['image','model']){
    const file=media[kind],slot=row.querySelector('[data-activity-file="'+kind+'"]');
    if(file&&slot)setActivityFile(slot,file);
   }
   row.querySelectorAll('.draft-activity-destinations input').forEach(input=>input.checked=true);
   row.querySelectorAll('button[value^="publish_activity_"]').forEach(button=>button.value='publish_activity_'+key);
   activityLabels(row);updateActivitySummary(row);
   row.querySelector('.draft-act-title-input').dispatchEvent(new Event('change',{bubbles:true}));
  }else{
   row.querySelector('.draft-act-settings')?.click();row.querySelector('.draft-act-title-input')?.focus();
  }
  return row;
 }
 const quickActivity=root.querySelector('.draft-activity-quick-create'),addActivity=document.getElementById('cel-add-activity');
 function activityMediaFile(file){
  if(!file?.url||!(file.mime==='application/pdf'||file.type==='image'))return null;
  return {id:file.id,url:file.url,pdf:file.mime==='application/pdf',preview:file.sizes?.medium?.url||file.sizes?.thumbnail?.url||file.url,name:file.filename||file.title||'Fichier'};
 }
 function renderActivityFilePreview(preview,file){
  preview.replaceChildren();
  if(!file){preview.textContent='Aucun fichier sélectionné';return;}
  if(file.pdf){const name=document.createElement('span');name.className='draft-activity-pdf-name';const icon=document.createElement('span');icon.className='dashicons dashicons-pdf';name.append(icon,document.createTextNode(' '+file.name));preview.append(name);}
  else{const img=document.createElement('img');img.src=file.preview||file.url;img.alt=file.name||'';preview.append(img);}
 }
 function setActivityFile(slot,file){
  slot.querySelector('.media-id').value=file&&!file.pdf?String(file.id):'0';
  slot.querySelector('.draft-activity-pdf-value').value=file?.pdf?file.url:'';
  renderActivityFilePreview(slot.querySelector('.media-preview'),file);
 }
 function chooseActivityFile(onSelect,onClose){
  if(!window.wp?.media){alert('La médiathèque est indisponible.');return false;}
  const frame=wp.media({title:'Choisir ou importer un fichier (image ou PDF)',library:{type:['image','application/pdf']},multiple:false,button:{text:'Utiliser ce fichier'}});
  frame.on('select',()=>{const file=activityMediaFile(frame.state().get('selection').first()?.toJSON());if(!file){alert('Choisis une image ou un PDF.');return;}onSelect(file);});
  if(onClose)frame.on('close',onClose);
  frame.open();return true;
 }
 root.addEventListener('click',e=>{
  const button=e.target.closest('.draft-activity-file-pick,.draft-activity-file-clear');if(!button)return;
  const slot=button.closest('.draft-activity-file-slot'),row=slot.closest('.draft-activity-compact');
  const apply=file=>{if(slot.dataset.activityFile==='presentation'&&file?.pdf){alert('Choisis une image pour la présentation.');return;}setActivityFile(slot,file);if(row)updateActivitySummary(row);slot.querySelector('.media-id').dispatchEvent(new Event('change',{bubbles:true}));};
  if(button.matches('.draft-activity-file-clear'))apply(null);else chooseActivityFile(apply);
 });
 let quickMedia={};
 function closeQuickActivity(){if(quickActivity?.open)quickActivity.close();}
 function renderQuickMedia(){
  if(!quickActivity)return;
  const coloring=quickActivity.querySelector('.draft-quick-activity-type').value.toLowerCase()==='coloriage';
  quickActivity.querySelector('[data-quick-media="image"] .draft-quick-media-label').textContent=coloring?'Fichier à colorier':'Fichier de l’activité';
  quickActivity.querySelector('[data-quick-media="model"] .draft-quick-media-label').textContent=coloring?'Exemple colorié':'Réponse / solution';
  quickActivity.querySelectorAll('[data-quick-media]').forEach(slot=>{
   const kind=slot.dataset.quickMedia,file=quickMedia[kind],preview=slot.querySelector('.draft-quick-media-preview');
   renderActivityFilePreview(preview,file);
   slot.querySelector('.draft-quick-media-remove').hidden=!file;
   slot.querySelector('.draft-quick-media-pick').textContent=file?'Remplacer':'Choisir un fichier';
  });
 }
 quickActivity?.querySelector('.draft-quick-activity-type').addEventListener('change',renderQuickMedia);
 quickActivity?.addEventListener('click',e=>{
  const button=e.target.closest('.draft-quick-media-pick,.draft-quick-media-remove');if(!button)return;
  const kind=button.closest('[data-quick-media]').dataset.quickMedia;
  if(button.matches('.draft-quick-media-remove')){delete quickMedia[kind];renderQuickMedia();return;}
  if(!window.wp?.media){alert('La médiathèque est indisponible.');return;}
  quickActivity.close();
  chooseActivityFile(file=>{quickMedia[kind]=file;renderQuickMedia();},()=>{if(!quickActivity.open)quickActivity.showModal();button.focus();});
 });
 addActivity?.addEventListener('click',()=>{
  if(!quickActivity){createDraftActivity();return;}
  const select=quickActivity.querySelector('.draft-quick-activity-type'),source=document.getElementById('cel-activity-template').content.querySelector('.draft-activity-type');
  select.replaceChildren(new Option('Choisir un type…',''),...Array.from(source.options).map(option=>new Option(option.textContent,option.value)));
  quickActivity.querySelector('.draft-quick-activity-title').value='';quickActivity.querySelector('.draft-quick-activity-note').value='';quickMedia={};renderQuickMedia();
  if(!quickActivity.open)quickActivity.showModal();quickActivity.querySelector('.draft-quick-activity-title').focus();
 });
 quickActivity?.querySelectorAll('.draft-quick-activity-cancel').forEach(button=>button.addEventListener('click',closeQuickActivity));
 function confirmQuickActivity(){
  const title=quickActivity.querySelector('.draft-quick-activity-title'),type=quickActivity.querySelector('.draft-quick-activity-type');
  if(!title.value.trim()){title.focus();return;}if(!type.value){type.focus();return;}
  createDraftActivity(title.value.trim(),type.value,true,quickActivity.querySelector('.draft-quick-activity-note').value.trim(),quickMedia);closeQuickActivity();addActivity.focus();
 }
 quickActivity?.querySelector('.draft-quick-activity-confirm').addEventListener('click',confirmQuickActivity);
 quickActivity?.addEventListener('keydown',e=>{if(e.key==='Enter'&&e.target.matches('input,select')){e.preventDefault();confirmQuickActivity();}if(e.key==='Escape'){e.preventDefault();closeQuickActivity();addActivity.focus();}});
 function activityLabels(row){
  const type=row.querySelector('.draft-activity-type');const slots=row.querySelectorAll('.draft-activity-images .draft-media-slot strong');
  const coloring=type?.value.toLowerCase()==='coloriage';
  if(slots.length===2){slots[0].textContent=coloring?'Fichier à colorier':'Fichier de l’activité';slots[1].textContent=coloring?'Exemple colorié':'Réponse / solution';}const rule=row.querySelector('.draft-act-rule-label');if(rule)rule.textContent=['coloriage','illustration'].includes(type?.value.trim().toLowerCase())?'Description / consigne':'Règle du jeu / consigne de l’activité';
 }
 root.addEventListener('change',e=>{
  if(e.target.matches('.draft-activity-status'))e.target.dataset.status=e.target.value;
  if(e.target.matches('.draft-activity-type'))activityLabels(e.target.closest('.draft-activity-row'));
 });
 root.addEventListener('click',async e=>{
  const button=e.target.closest('.draft-add-type');if(!button)return;
  const group=button.closest('.draft-custom-type'),field=group.querySelector('.draft-custom-type-name'),msg=group.querySelector('.draft-type-message');
  const name=field.value.trim();if(!name){field.focus();return;}
  button.disabled=true;msg.textContent='Création…';
  try{
   const res=await fetch(ajaxurl,{method:'POST',credentials:'same-origin',body:new URLSearchParams({action:'cel_activity_type_add',nonce:group.dataset.nonce,name})});
   const result=await res.json();if(!result.success)throw Error(typeof result.data==='string'?result.data:'Création impossible');
   const value=result.data.name;
   const selects=[...root.querySelectorAll('.draft-activity-type'),...(document.getElementById('cel-activity-template')?.content.querySelectorAll('.draft-activity-type')||[])];
   selects.forEach(select=>{if(!Array.from(select.options).some(o=>o.value===value))select.add(new Option(value,value));});
   const row=group.closest('.draft-activity-row');row.querySelector('.draft-activity-type').value=value;row.querySelector('.draft-activity-type').dispatchEvent(new Event('change',{bubbles:true}));field.value='';msg.textContent='Type ajouté.';
  }catch(err){msg.textContent=err.message;}finally{button.disabled=false;}
 });
 const quickPlay=root.querySelector('.draft-quick-play'),quickPlayer=root.querySelector('.draft-quick-player');
 if(quickPlay&&quickPlayer){
  function reflectAudio(){const playing=!quickPlayer.paused&&!quickPlayer.ended;quickPlay.setAttribute('aria-pressed',String(playing));quickPlay.setAttribute('aria-label',playing?'Mettre en pause':'Écouter l’histoire');quickPlay.title=playing?'Mettre en pause':'Écouter l’histoire';quickPlay.querySelector('.dashicons').className='dashicons dashicons-controls-'+(playing?'pause':'play');}
  quickPlay.addEventListener('click',()=>{if(!quickPlayer.getAttribute('src'))return;if(quickPlayer.paused){root.querySelectorAll('audio').forEach(a=>{if(a!==quickPlayer)a.pause();});quickPlayer.play().catch(()=>alert('Impossible de lire ce fichier audio.'));}else quickPlayer.pause();});
  ['play','pause','ended'].forEach(event=>quickPlayer.addEventListener(event,reflectAudio));
  root.addEventListener('play',e=>{if(e.target instanceof HTMLAudioElement&&e.target!==quickPlayer)quickPlayer.pause();},true);
  const library=root.querySelector('#cel-audio-rows');
  if(library){
   const refreshQuickAudio=()=>{
    const choices=[...library.querySelectorAll('.draft-audio-compact')].reverse().map(row=>({
     role:row.querySelector('select[name$="[role]"]')?.value,
     note:(row.querySelector('.draft-audio-note')?.value||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase(),
     status:row.querySelector('select[name$="[status]"]')?.value,
     url:Number(row.querySelector('.media-id')?.value)>0?row.querySelector('.draft-file-player')?.getAttribute('src'):''
    })).filter(f=>f.url&&f.role!=='summary'&&!/resume|extrait/.test(f.note));
    choices.sort((a,b)=>Number(b.status==='validated'||b.status==='done')-Number(a.status==='validated'||a.status==='done'));
    const url=(choices.find(f=>f.role==='full')||choices[0])?.url||'';
    if((quickPlayer.getAttribute('src')||'')!==url){quickPlayer.pause();if(url)quickPlayer.setAttribute('src',url);else quickPlayer.removeAttribute('src');quickPlayer.load();reflectAudio();}
    quickPlay.hidden=!url;
   };
   library.addEventListener('change',refreshQuickAudio);library.addEventListener('input',refreshQuickAudio);
   new MutationObserver(refreshQuickAudio).observe(library,{subtree:true,childList:true,attributes:true,attributeFilter:['src','value']});
   refreshQuickAudio();
  }
  quickPlayer.addEventListener('error',()=>{quickPlay.hidden=true;});
 }
 function formatAudioTime(t){t=Math.max(0,Math.floor(t||0));return String(Math.floor(t/60)).padStart(2,'0')+':'+String(t%60).padStart(2,'0');}
 function refreshAnnotationCount(panel){
  const items=[...panel.querySelectorAll('.draft-annotation')],pending=items.filter(item=>item.querySelector('textarea').value.trim()&&!item.querySelector('.draft-annotation-done input').checked).length;
  panel.querySelector('.draft-annotation-count').textContent=pending+' à corriger';
  panel.querySelector('.draft-annotation-remaining').textContent=pending+' correction(s) restante(s)';
  panel.querySelector('.draft-annotation-empty').hidden=items.length>0;
 }
 function syncAnnotationPlayer(row){
  const player=row?.querySelector('.draft-file-player'),panel=row?.querySelector('.draft-audio-annotations');if(!player||!panel)return;
  panel.querySelectorAll('.draft-audio-time').forEach(el=>{el.textContent=formatAudioTime(player.currentTime);});
  const position=panel.querySelector('.draft-annotation-position'),duration=Number.isFinite(player.duration)?player.duration:0;
  position.max=duration;position.value=Math.min(duration,player.currentTime||0);position.disabled=!duration;
  panel.querySelector('.draft-annotation-play').textContent=player.paused?'▶ Écouter':'Ⅱ Pause';
 }
 for(const event of ['timeupdate','loadedmetadata','play','pause','ended'])root.addEventListener(event,e=>{if(e.target.matches?.('.draft-file-player'))syncAnnotationPlayer(e.target.closest('.page-row'));},true);
 root.addEventListener('input',e=>{
  const panel=e.target.closest('.draft-audio-annotations');if(!panel)return;
  if(e.target.matches('.draft-annotation-position')){const player=panel.closest('.page-row').querySelector('.draft-file-player');if(player.readyState>=1)player.currentTime=Number(e.target.value);}
  if(e.target.matches('.draft-annotation textarea'))refreshAnnotationCount(panel);
 });
 root.addEventListener('change',e=>{const panel=e.target.closest('.draft-audio-annotations');if(panel&&e.target.matches('.draft-annotation-done input'))refreshAnnotationCount(panel);});
 root.addEventListener('click',e=>{
  const button=e.target.closest('.draft-annotation-open,.draft-annotation-add,.draft-annotation-seek,.draft-annotation-remove,.draft-annotation-play,.draft-file-dialog-close');if(!button)return;
  const row=button.closest('.draft-audio-compact'),player=row?.querySelector('.draft-file-player'),panel=button.closest('.draft-audio-annotations');if(!panel||!player)return;
  const dialog=panel.querySelector('dialog');
  if(button.matches('.draft-file-dialog-close')){panel.dispatchEvent(new CustomEvent('cel:annotation-save-close',{bubbles:true}));return;}
  if(button.matches('.draft-annotation-remove')){button.closest('.draft-annotation').remove();refreshAnnotationCount(panel);panel.dispatchEvent(new Event('change',{bubbles:true}));return;}
  if(button.matches('.draft-annotation-open,.draft-annotation-add')){
   if(button.matches('.draft-annotation-add')&&!player.getAttribute('src')){alert('Choisis d’abord un fichier audio.');return;}
   dialog.querySelector('.draft-dialog-file-name').textContent=row.querySelector('.draft-audio-label').textContent+' · '+row.querySelector('.media-name').textContent;
   if(!dialog.open){dialog.showModal();panel.dispatchEvent(new CustomEvent('cel:annotation-open',{bubbles:true}));}syncAnnotationPlayer(row);refreshAnnotationCount(panel);
   if(button.matches('.draft-annotation-open'))return;
  }
  if(!player.getAttribute('src')){alert('Choisis d’abord un fichier audio.');return;}
  if(button.matches('.draft-annotation-play')){if(player.paused){root.querySelectorAll('audio').forEach(a=>{if(a!==player)a.pause();});player.play().catch(()=>{});}else player.pause();return;}
  if(button.matches('.draft-annotation-seek')){
   const time=Number(button.dataset.time)||0;
   const seek=()=>{const start=Math.max(0,time-8);player.currentTime=Math.min(start,Number.isFinite(player.duration)?player.duration:start);root.querySelectorAll('audio').forEach(a=>{if(a!==player)a.pause();});player.play().catch(()=>{});};
   if(player.readyState>=1)seek();else{player.addEventListener('loadedmetadata',seek,{once:true});player.load();}return;
  }
  const time=player.currentTime||0;player.pause();
  const key=panel.dataset.prefix+'['+Date.now()+'-'+Math.random().toString(36).slice(2,7)+']';
  const item=document.createElement('div');item.className='draft-annotation';
  const hidden=document.createElement('input');hidden.type='hidden';hidden.name=key+'[time]';hidden.value=time;
  const seek=document.createElement('button');seek.type='button';seek.className='button draft-annotation-seek';seek.dataset.time=time;seek.title='Réécouter 8 secondes avant cette annotation';seek.textContent=formatAudioTime(time);
  const comment=document.createElement('textarea');comment.name=key+'[comment]';comment.rows=3;comment.placeholder='Correction à apporter…';
  const label=document.createElement('label');label.className='draft-annotation-done';const check=document.createElement('input');check.type='checkbox';check.name=key+'[done]';check.value='1';label.append(check,' Corrigé');
  const remove=document.createElement('button');remove.type='button';remove.className='button draft-annotation-remove';remove.textContent='×';remove.setAttribute('aria-label','Supprimer l’annotation');
  item.append(hidden,seek,comment,label,remove);
  const list=panel.querySelector('.draft-annotation-list'),after=[...list.children].find(el=>Number(el.querySelector('input[type="hidden"]').value)>time);list.insertBefore(item,after||null);refreshAnnotationCount(panel);comment.focus();
 });
 function syncActivityDrawing(row){
  if(row.closest('.draft-independent-form[data-cover="true"]'))return;
  const list=root.querySelector('.draft-activity-drawing-list'),template=root.querySelector('.draft-activity-drawing-template');
  if(!list||!template)return;
  const titleField=row.querySelector('.draft-act-title-input'),type=row.querySelector('.draft-activity-type')?.value||'Activité';
  const match=titleField?.name.match(/^activities\[(activity-[a-z0-9-]+)\]\[title\]$/);
  if(!match)return;
  const group='act-'+match[1],title=titleField.value.trim();
  let block=[...list.children].find(el=>el.dataset.activityGroup===group);
  if(!title&&!block)return;
  if(!block){
   block=template.content.firstElementChild.cloneNode(true);block.dataset.activityGroup=group;
   block.querySelectorAll('.draft-workflow-row').forEach(el=>{el.dataset.key=el.dataset.key.replace('act-activity-placeholder',group);const select=el.querySelector('select');select.name=select.name.replace('act-activity-placeholder',group);decorateStatus(select);});
   list.append(block);
  }
  block.querySelector('.draft-activity-drawing-heading strong').textContent='Création de l’activité : '+(title||'Activité sans titre')+' ('+type+')';
  const drawingSteps={"coloriage":{"ai":"Création du croquis / Trouver la référence","line":"Tracé noir","flat":"Couleurs en aplat","shade":"Ombres et lumières","final":"Finalisation","coloring":"Export coloriage"},"other":{"ai":"Création du croquis / Trouver la référence","rule":"Création de la règle","design":"Dessin / création","layout":"Finalisation / mise en page","solution":"Création du fichier solution"}};
  const desired=Object.entries(['coloriage','illustration'].includes(type.trim().toLowerCase())?drawingSteps.coloriage:drawingSteps.other);
  const existing=[...block.querySelectorAll('.draft-workflow-row')];
  if(existing.map(el=>el.dataset.key.split('/').pop()).join(',')!==desired.map(([key])=>key).join(',')){
   const saved=Object.fromEntries(existing.map(el=>[el.dataset.key.split('/').pop(),el.querySelector('select').value]));
   const sample=template.content.querySelector('.draft-workflow-row');
   existing.forEach(el=>el.remove());
   desired.forEach(([key,label])=>{const el=sample.cloneNode(true),select=el.querySelector('select');el.dataset.key=group+'/'+key;el.dataset.label=label;el.querySelector('span').textContent=label;select.name='workflow['+group+']['+key+']';select.setAttribute('aria-label',label);select.value=saved[key]||'todo';select.dataset.status=select.value;decorateStatus(select);block.append(el);});
  }
  const fields=[...block.querySelectorAll('.draft-workflow-state')];const done=fields.filter(field=>field.value==='validated').length;block.querySelector('.draft-activity-drawing-count').textContent=done+' / '+fields.length;const progress=block.querySelector('.draft-activity-drawing-percent');if(progress)progress.textContent=(fields.length?Math.round(done*100/fields.length):0)+'%';
  list.closest('.draft-workflow')?.dispatchEvent(new Event('change'));
 }
 function updateActivitySummary(row){
  row.querySelector('.draft-act-title').textContent=row.querySelector('.draft-act-title-input').value.trim()||'Nouvelle activité';
  row.querySelector('.draft-act-description').textContent=row.querySelector('.draft-act-description-input').value.trim()||'Aucune consigne';
  row.querySelector('.draft-act-type').textContent=row.querySelector('.draft-activity-type').value;
  syncActivityDrawing(row);
  const publish=row.querySelector('.draft-activity-publish'),status=row.querySelector('.draft-activity-status')?.value;
  if(publish){const primary=row.querySelector('[data-activity-file="image"]');publish.disabled=!['ready','published'].includes(status)||!row.querySelector('.draft-act-title-input').value.trim()||!(Number(primary?.querySelector('.media-id')?.value)||primary?.querySelector('.draft-activity-pdf-value')?.value);}
  const thumb=row.querySelector('.draft-act-thumb'),image=row.querySelector('.draft-activity-images .media-preview img');
  if(image)thumb.replaceChildren(image.cloneNode(true));else{const icon=document.createElement('span');icon.className='dashicons '+([...row.querySelectorAll('.draft-activity-pdf-value')].some(field=>field.value)?'dashicons-pdf':'dashicons-format-image');thumb.replaceChildren(icon);}
 }
 root.addEventListener('click',e=>{
  const button=e.target.closest('.draft-act-settings,.draft-act-close');if(!button)return;
  const row=button.closest('.draft-activity-compact'),edit=row.querySelector('.draft-act-edit'),gear=row.querySelector('.draft-act-settings');
  edit.hidden=button.matches('.draft-act-close')||!edit.hidden;gear.setAttribute('aria-expanded',String(!edit.hidden));updateActivitySummary(row);
 });
 ['input','change'].forEach(event=>root.addEventListener(event,e=>{const row=e.target.closest('.draft-activity-compact');if(row)updateActivitySummary(row);}));
 function updateIllustrationSummary(row){
  row.querySelector('.draft-ill-title').textContent=row.querySelector('.draft-ill-title-input').value.trim()||'Nouvelle illustration';
  row.querySelector('.draft-ill-description').textContent=row.querySelector('.draft-ill-description-input').value.trim()||'Aucune description';
  const thumb=row.querySelector('.draft-ill-thumb'),image=row.querySelector('.media-preview img');
  if(image){thumb.replaceChildren(image.cloneNode(true));}else{const icon=document.createElement('span');icon.className='dashicons dashicons-format-image';thumb.replaceChildren(icon);}
 }
 root.addEventListener('click',e=>{
  const button=e.target.closest('.draft-ill-settings,.draft-ill-close');if(!button)return;
  const row=button.closest('.draft-illustration-compact'),edit=row.querySelector('.draft-ill-edit'),gear=row.querySelector('.draft-ill-settings');
  edit.hidden=button.matches('.draft-ill-close')||!edit.hidden;gear.setAttribute('aria-expanded',String(!edit.hidden));updateIllustrationSummary(row);
 });
 root.addEventListener('input',e=>{const row=e.target.closest('.draft-illustration-compact');if(row)updateIllustrationSummary(row);});
  const focusedActivity=new URLSearchParams(location.search).get('focus_activity');
  if(focusedActivity){const field=[...root.querySelectorAll('.draft-act-title-input')].find(el=>el.name==='activities['+focusedActivity+'][title]');const row=field?.closest('.draft-activity-compact');if(row){row.querySelector('.draft-act-settings')?.click();row.scrollIntoView({block:'nearest'});}}
  function refreshActivityClassification(box){const mode=box.querySelector('select[name$="[classification_mode]"]');if(mode){const terms=box.querySelector('.draft-activity-tax');terms.hidden=mode.value==='inherit';}}
  root.querySelectorAll('.draft-activity-classification').forEach(refreshActivityClassification);
  root.addEventListener('change',e=>{if(e.target.matches('.draft-activity-classification select'))refreshActivityClassification(e.target.closest('.draft-activity-classification'));});

 const adaptationToggle=root.querySelector('#cel-adaptation-enabled'),adaptationFields=root.querySelector('#cel-adaptation-fields'),adaptationStatus=root.querySelector('#cel-adaptation-status');
 if(adaptationToggle&&adaptationFields){
  const activationPanel=adaptationToggle.closest('.draft-audio-panel'),activationBar=adaptationToggle.closest('.draft-adaptation-toggle');const isBook=activationPanel?.classList.contains('draft-book-panel'),formatLabel=isBook?'livre':'audio';const gate=document.createElement('div');gate.className='cel-adaptation-gate';gate.innerHTML='<div class="cel-adaptation-gate-card"><span class="dashicons dashicons-lock" aria-hidden="true"></span><h2>Adaptation '+formatLabel+'</h2><p>Cette adaptation n’est pas encore démarrée.</p><button type="button" class="button button-primary">Démarrer une adaptation '+formatLabel+'</button></div>';activationPanel?.append(gate);const stop=document.createElement('button');stop.type='button';stop.className='button cel-adaptation-stop';stop.innerHTML='<span class="dashicons dashicons-lock" aria-hidden="true"></span> Désactiver l’adaptation';(activationPanel?.querySelector('.draft-adaptation-nav')||activationBar)?.append(stop);gate.querySelector('button').onclick=()=>{adaptationToggle.checked=true;adaptationToggle.dispatchEvent(new Event('change',{bubbles:true}));};stop.onclick=()=>{if(!window.confirm('Désactiver cette adaptation ? Les fichiers et le travail réalisé seront conservés.'))return;adaptationToggle.checked=false;adaptationToggle.dispatchEvent(new Event('change',{bubbles:true}));};
  const refreshAdaptation=()=>{
   const enabled=adaptationToggle.checked;gate.hidden=enabled;stop.hidden=!enabled;const panel=adaptationToggle.closest('.draft-audio-panel');if(panel){panel.classList.toggle('cel-adaptation-inactive',!enabled);const areas=panel.matches('.draft-book-panel')?[adaptationFields]:[panel.querySelector('.draft-audio-header'),adaptationFields];areas.filter(Boolean).forEach(area=>{area.inert=!enabled;});}adaptationFields.disabled=!enabled;const audioProgress=root.querySelector('#cel-audio-progress-fields');if(audioProgress)audioProgress.disabled=!enabled;const audioLibrary=root.querySelector('.draft-audio-library-fields');if(audioLibrary)audioLibrary.disabled=!enabled;const artworkFields=root.querySelector('.draft-audio-artwork-fields');if(artworkFields)artworkFields.disabled=!enabled;root.querySelectorAll('.draft-audio-extra-fields').forEach(field=>field.disabled=!enabled);root.querySelectorAll('.draft-audio-header .draft-activity-action-bar button').forEach(button=>button.disabled=!enabled);
   const editor=window.tinymce&&tinymce.get(root.querySelector('.cel-wordcount')?.dataset.editor);
   if(editor&&editor.getBody()){if(editor.setMode)editor.setMode(enabled?'design':'readonly');else if(editor.mode?.set)editor.mode.set(enabled?'design':'readonly');}
   root.querySelector('.draft-adaptation-hint').textContent=enabled?'Adaptation activée':'Non prévue · les données existantes sont conservées';
   adaptationStatus.dataset.status=adaptationStatus.value;
  };
  adaptationToggle.addEventListener('change',()=>{
   const beforeY=window.scrollY,beforeX=window.scrollX;refreshAdaptation();const f=adaptationToggle.form;const estimate=document.querySelector('[data-project-estimate]');if(estimate){let entries=JSON.parse(estimate.dataset.entries||'[]');if(!adaptationToggle.checked)entries=entries.filter(e=>!e.id?.startsWith(formatLabel==='livre'?'book/':'audio/'));else if(!entries.some(e=>e.id?.startsWith(isBook?'book/':'audio/')))entries.push({id:(isBook?'book':'audio')+'/provisional',key:isBook?'provisional_book':'provisional_audio',state:'todo'});estimate.dataset.entries=JSON.stringify(entries);window.CelProjectEstimate?.update(estimate,entries);}
   window.scrollTo({top:beforeY,left:beforeX,behavior:'instant'});
  });adaptationStatus.addEventListener('change',refreshAdaptation);

  refreshAdaptation();
  const marker=root.querySelector('.cel-wordcount');
  const attach=()=>{const editor=marker&&window.tinymce&&tinymce.get(marker.dataset.editor);if(editor){editor.on('init',refreshAdaptation);refreshAdaptation();return true;}return false;};
  if(!attach()){const timer=setInterval(()=>{if(attach())clearInterval(timer);},250);setTimeout(()=>clearInterval(timer),15000);}
 }
 root.querySelectorAll('.draft-progress-checklist').forEach(panel=>{
  const update=()=>{const checks=[...panel.querySelectorAll('input[type="checkbox"]')];const pct=Math.round(100*checks.filter(c=>c.checked).length/Math.max(1,checks.length));panel.querySelector('.draft-step-percent').textContent=pct+'%';panel.querySelector('.draft-step-meter>span').style.width=pct+'%';panel.dataset.complete=String(pct===100);};
  panel.addEventListener('change',update);update();
 });
 const subTabs=[...root.querySelectorAll('.draft-subtab')];
 if(subTabs.length){
  const subsectionField=root.querySelector('input[name="draft_subsection"]');
  const viewKey=()=> 'celestin-draft-position-'+(root.querySelector('[name="id"]')?.value||'new')+'-'+(root.querySelector('[name="tab"]')?.value||'');
  let savedView={};try{savedView=JSON.parse(localStorage.getItem(viewKey())||'{}')||{};}catch(e){}
  let restoringView=true,viewFrame=0;
  if('scrollRestoration' in history)history.scrollRestoration='manual';
  function saveView(){if(restoringView)return;const active=subTabs.find(b=>b.getAttribute('aria-selected')==='true');try{localStorage.setItem(viewKey(),JSON.stringify({section:active?.dataset.section||subsectionField?.value||'text',y:window.scrollY,x:window.scrollX}));}catch(e){}}
  window.addEventListener('scroll',()=>{if(restoringView)return;cancelAnimationFrame(viewFrame);viewFrame=requestAnimationFrame(saveView);},{passive:true});
  window.addEventListener('pagehide',saveView);
  function showSubtab(section){
   if(!subTabs.some(b=>b.dataset.section===section))return;
   if(subsectionField)subsectionField.value=section;
   const writing=root.querySelector('#draft-writing-inline'),identity=root.querySelector('.draft-writing-identity'),tracking=root.querySelector('.draft-stable-header .draft-title-tracking');
   if(writing){writing.hidden=section!=='text';if(identity)identity.hidden=section!=='text';if(tracking)tracking.hidden=section==='text';const header=writing.closest('.draft-stable-header');if(header)header.classList.toggle('is-writing',section==='text');}
   subTabs.forEach(b=>b.setAttribute('aria-selected',String(b.dataset.section===section)));
   root.querySelectorAll('.draft-subpanel').forEach(p=>p.hidden=p.id!=='draft-section-'+section);
   const panel=root.querySelector('#draft-section-'+section);
   const library=root.querySelector('.draft-audio-library-fields'),artworkFields=root.querySelector('.draft-audio-artwork-fields');if(library){const files=section==='files';library.hidden=!files;library.classList.toggle('is-files-section',files);if(identity)identity.hidden=section!=='text';}
   if(artworkFields)artworkFields.hidden=section!=='artwork';
   const audioHeader=root.querySelector('.draft-audio-header'),activityActions=audioHeader?.querySelector('.draft-activity-action-bar'),titleLine=audioHeader?.querySelector('.draft-title-with-play');
   if(audioHeader){audioHeader.classList.toggle('is-publish-section',section==='publish');audioHeader.classList.toggle('is-artwork-section',section==='artwork');audioHeader.classList.toggle('is-montage-section',section==='montage');}
   if(audioHeader&&activityActions&&titleLine){
    audioHeader.classList.toggle('is-activities-section',section==='activities');
    if(activityActions.parentElement!==titleLine)titleLine.insertBefore(activityActions,titleLine.querySelector('.draft-format-icons'));
    activityActions.querySelectorAll('button').forEach(button=>button.disabled=!root.querySelector('#cel-adaptation-enabled')?.checked);
   }
   const production=root.querySelector('[data-audio-workflow-section="production"]'),drawing=root.querySelector('[data-audio-workflow-section="drawing"]');
   if(production&&drawing){production.open=['text','montage','files'].includes(section);drawing.open=['artwork','activities'].includes(section);}
   if(section==='activities'||section==='publish')root.dispatchEvent(new Event('cel-publication-refresh'));
   if(section==='progress'||section==='files'||section==='classification')panel?.querySelectorAll('details').forEach(d=>{d.open=!d.matches('.draft-audio-archive')&&!d.closest('.draft-audio-archive');});
   if(section==='text')requestAnimationFrame(()=>scheduleDraftResize());
  }
  subTabs.forEach(b=>b.addEventListener('click',()=>{showSubtab(b.dataset.section);restoringView=false;try{const url=new URL(location.href);url.searchParams.set('section',b.dataset.section);history.replaceState(history.state,'',url);}catch(e){}saveView();}));
  const initialSection=subsectionField?.value||savedView.section;
  const initialTab=subTabs.find(b=>b.dataset.section===initialSection)||subTabs.find(b=>b.getAttribute('aria-selected')==='true')||subTabs[0];
  if(initialTab){showSubtab(initialTab.dataset.section);root.dispatchEvent(new CustomEvent('cel:restore-subtab',{detail:initialTab.dataset.section,bubbles:true}));}
  const restorePosition=()=>{if(!restoringView)return;if(savedView.section===initialTab?.dataset.section)window.scrollTo({top:Number(savedView.y)||0,left:Number(savedView.x)||0,behavior:'instant'});};
  requestAnimationFrame(()=>requestAnimationFrame(restorePosition));
  if(document.readyState!=='complete')window.addEventListener('load',restorePosition,{once:true});
  setTimeout(()=>{restorePosition();restoringView=false;saveView();},700);
  for(const name of ['wheel','touchstart','pointerdown','keydown'])window.addEventListener(name,()=>{restoringView=false;},{passive:true});
 }
 root.addEventListener('click',e=>{
  const b=e.target.closest('.draft-audio-gear,.draft-audio-close');if(!b)return;
  const row=b.closest('.draft-audio-compact'),edit=row.querySelector('.draft-audio-edit'),gear=row.querySelector('.draft-audio-gear');
  if(b.matches('.draft-audio-close')){if(edit.open)edit.close();}else if(!edit.open)edit.showModal();gear.setAttribute('aria-expanded',String(edit.open));
 });
 root.addEventListener('close',e=>{if(e.target.matches('.draft-audio-edit'))e.target.closest('.draft-audio-compact')?.querySelector('.draft-audio-gear')?.setAttribute('aria-expanded','false');},true);
 root.addEventListener('input',e=>{if(e.target.matches('.draft-audio-note')){const row=e.target.closest('.draft-audio-compact');if(row.dataset.audioOrigin!=='studio')row.querySelector('.draft-audio-label').textContent=e.target.value.trim()||row.querySelector('.media-name').textContent||'Fichier audio';}});
 root.addEventListener('change',e=>{if(e.target.matches('.draft-editorial-status'))e.target.dataset.status=e.target.value;});
 function refreshCoverChoices(){
  const rows=[...root.querySelectorAll('#cel-illustration-rows .draft-illustration-row')];
  root.querySelectorAll('.draft-cover-select').forEach(select=>{
   const previous=select.value;select.replaceChildren(new Option('Choisir une illustration…',''));
   rows.forEach(row=>{const title=row.querySelector('.draft-ill-title-input'),key=title?.name.match(/^illustrations\[([^\]]+)\]/)?.[1];if(key)select.add(new Option(title.value.trim()||'Illustration sans titre',key));});
   select.value=previous;
   const row=rows.find(r=>r.querySelector('.draft-ill-title-input')?.name==='illustrations['+select.value+'][title]');
   const img=row?.querySelector('.media-preview img'),preview=select.closest('.draft-cover-choice').querySelector('.draft-cover-preview');
   if(img)preview.replaceChildren(img.cloneNode(true));else preview.textContent='Aucune image sélectionnée';
  });
 }
 root.querySelectorAll('.draft-cover-compact .draft-cover-select').forEach(select=>select.addEventListener('change',()=>{
  const preview=select.closest('.draft-cover-choice').querySelector('.draft-cover-preview'),url=select.selectedOptions[0]?.dataset.image;
  if(url){const img=document.createElement('img');img.src=url;img.alt=select.selectedOptions[0].textContent;preview.replaceChildren(img);}else preview.textContent='Aucune image';
 }));
 const library=root.querySelector('#cel-illustration-rows');
 if(library&&root.querySelector('.draft-cover-select')){
  new MutationObserver(refreshCoverChoices).observe(library,{childList:true,subtree:true});
  library.addEventListener('input',refreshCoverChoices);
  root.querySelectorAll('.draft-cover-select').forEach(select=>select.addEventListener('change',refreshCoverChoices));
 }
 root.addEventListener('click',e=>{
  const button=e.target.closest('.draft-coloring-import');if(!button)return;
  const row=button.closest('.draft-illustration-row'),input=row.querySelector('input[name$="[coloring_image]"]');
  input?.closest('.draft-media-slot')?.querySelector('.cel-media')?.click();
 });
 function refreshColoringIndicator(row){
  const input=row.querySelector('input[name$="[coloring_image]"]'),indicator=row.querySelector('.draft-coloring-indicator');if(!input||!indicator)return;
  const ready=Number(input.value)>0;indicator.dataset.ready=ready?'1':'0';const label=ready?'✓ Tracé noir importé':'○ Tracé noir à exporter / importer';if(indicator.textContent!==label)indicator.textContent=label;
 }
 const coloringLibrary=root.querySelector('#cel-illustration-rows');
 if(coloringLibrary){new MutationObserver(()=>coloringLibrary.querySelectorAll('.draft-illustration-row').forEach(refreshColoringIndicator)).observe(coloringLibrary,{childList:true,subtree:true,attributes:true,attributeFilter:['value']});}
 function activeCoverRow(){
  const approved=root.querySelector('[name="audio_cover_approved"]')?.value;
  const rows=[...root.querySelectorAll('.draft-cover-version-list .draft-cover-version')];
  return rows.find(row=>row.dataset.coverKey===approved)||rows[rows.length-1]||null;
 }
 const coverVersionList=root.querySelector('.draft-cover-version-list'),coverApproval=root.querySelector('[name="audio_cover_approved"]');
 function expandCoverVersion(row,expanded){
  row.dataset.versionExpanded=String(expanded);row.querySelector('.draft-cover-version-body').hidden=!expanded;row.querySelector('.draft-cover-version-toggle').setAttribute('aria-expanded',String(expanded));
 }
 function refreshCoverVersions(){
  if(!coverVersionList||!coverApproval)return;
  const rows=[...coverVersionList.querySelectorAll('.draft-cover-version')];
  const ready=row=>!!(Number(row.querySelector('input[name$="[image]"]')?.value)&&Number(row.querySelector('input[name$="[coloring_image]"]')?.value));
  const approved=rows.find(row=>row.dataset.coverKey===coverApproval.value);
  if(approved&&!ready(approved))coverApproval.value='';
  rows.forEach(row=>{const check=row.querySelector('.draft-cover-version-check');check.checked=row.dataset.coverKey===coverApproval.value;check.disabled=!ready(row);row.dataset.versionApproved=String(check.checked);});
 }
 if(coverVersionList){
  root.addEventListener('click',e=>{
   const toggle=e.target.closest('.draft-cover-version-toggle');
   if(toggle){const row=toggle.closest('.draft-cover-version');expandCoverVersion(row,row.dataset.versionExpanded!=='true');return;}
   if(!e.target.closest('.draft-cover-add-version'))return;
   const template=root.querySelector('.draft-cover-version-template'),row=template.content.firstElementChild.cloneNode(true),key='version-'+Date.now()+'-'+Math.random().toString(36).slice(2,7);
   row.dataset.coverKey=key;row.querySelectorAll('[name]').forEach(field=>field.name=field.name.replace('version-placeholder',key));
   row.querySelector('.draft-cover-version-toggle strong').textContent='Pochette audio · Version '+(coverVersionList.children.length+1);
   [...coverVersionList.children].forEach(old=>expandCoverVersion(old,false));coverVersionList.append(row);expandCoverVersion(row,true);refreshCoverVersions();coverApproval.dispatchEvent(new Event('change',{bubbles:true}));
  });
  root.addEventListener('change',e=>{
   const row=e.target.closest('.draft-cover-version');if(!row)return;
   if(e.target.matches('.draft-cover-version-check')){
    const checked=e.target.checked;coverApproval.value=checked?row.dataset.coverKey:'';
    if(checked)row.querySelector('.draft-cover-drawing-status').value='done';
    else if(row.querySelector('.draft-cover-drawing-status').value==='done')row.querySelector('.draft-cover-drawing-status').value='review';
    refreshCoverVersions();coverApproval.dispatchEvent(new Event('change',{bubbles:true}));
   }else refreshCoverVersions();
  });
  new MutationObserver(records=>{if(records.some(r=>r.target.matches?.('.media-id'))){refreshCoverVersions();coverApproval.dispatchEvent(new Event('change',{bubbles:true}));}}).observe(coverVersionList,{subtree:true,attributes:true,attributeFilter:['value']});
  refreshCoverVersions();
 }
 function refreshIllustrationMilestones(row){
  const host=row.querySelector('.draft-ill-milestones'),select=row.querySelector('.draft-illustration-status');if(!host||!select)return;
  const levels={idea:0,sketch:1,line:1,line_done:2,color:2,finish:3,review:4,done:5},level=levels[select.value]??0;
  host.replaceChildren();['Création du croquis / Trouver la référence','Tracé noir','Couleurs en aplat','Ombres et lumières','Finalisation','Export coloriage'].forEach((label,i)=>{
   if(i>level)return;const el=document.createElement('span');el.textContent=(i<level?'✓ ':'')+label;el.dataset.done=String(i<level);el.dataset.current=String(i===level);host.append(el);
  });
 }
 root.querySelectorAll('.draft-illustration-row').forEach(refreshIllustrationMilestones);
 const illRows=root.querySelector('#cel-illustration-rows');if(illRows)new MutationObserver(records=>{records.forEach(record=>record.addedNodes.forEach(node=>{if(node.nodeType===1&&node.matches('.draft-illustration-row'))refreshIllustrationMilestones(node);}));}).observe(illRows,{childList:true});
 root.addEventListener('change',e=>{if(e.target.matches('.draft-illustration-status'))refreshIllustrationMilestones(e.target.closest('.draft-illustration-row'));});
 const textSelect=root.querySelector('[name="adaptation_text_status"]'),textNext=root.querySelector('.draft-text-next');
 if(textNext&&(textSelect||root.querySelector('#cel-audio-progress-fields'))){
  const refresh=()=>{
   const format=root.querySelector('[name="tab"]').value,group=format==='audio'?'audio':'book';
   const complete=v=>['done','validated'].includes(v);
   const full=[...root.querySelectorAll('.draft-audio-compact')].some(row=>row.querySelector('select[name$="[role]"]')?.value==='full'&&Number(row.querySelector('.media-id')?.value)>0&&complete(row.querySelector('select[name$="[status]"]')?.value));
   const summary=[...root.querySelectorAll('.draft-audio-compact')].some(row=>row.querySelector('select[name$="[role]"]')?.value==='summary'&&Number(row.querySelector('.media-id')?.value)>0&&complete(row.querySelector('select[name$="[status]"]')?.value));
   const coverRow=activeCoverRow();const cover=!!Number(coverRow?.querySelector('input[name$="[image]"]')?.value)&&coverRow?.querySelector('.draft-cover-drawing-status')?.value==='done';
   const rows=[...root.querySelectorAll('.draft-workflow-row')].filter(row=>row.dataset.key.startsWith(group+'/'));
   rows.forEach(row=>{const step=row.dataset.key.split('/')[1],select=row.querySelector('select');if(row.dataset.manual==='1')return;let value=null;
    if(step==='adapt'&&textSelect)value=complete(textSelect.value)?'validated':textSelect.value;
    if(format==='audio'){
     if(['record','listen','listener'].includes(step)&&full)value='validated';
     if(step==='edit'||step==='summary'){
      const role=step==='edit'?'full':'summary',files=[...root.querySelectorAll('.draft-audio-compact')].filter(r=>r.querySelector('select[name$="[role]"]')?.value===role&&Number(r.querySelector('.media-id')?.value)>0);
      value=(step==='edit'?full:summary)?'validated':(files[files.length-1]?.querySelector('select[name$="[status]"]')?.value||'todo');
     }
     if(['summary_record','summary_listen','summary_listener'].includes(step)){
      const candidates=[...root.querySelectorAll('.draft-audio-compact')].filter(r=>r.querySelector('select[name$="[role]"]')?.value==='summary'&&Number(r.querySelector('.media-id')?.value)>0);
      const latest=candidates[candidates.length-1];
      value=summary?'validated':step==='summary_record'?(latest?'validated':'todo'):(latest?.querySelector('select[name$="[checks]['+step.slice(8)+']"]')?.value||'todo');
      if(complete(value))value='validated';
     }
     if(step==='cover')return;
    }
    if(value!==null&&[...select.options].some(o=>o.value===value)){select.value=value;select.dataset.status=value;}
   });
   if(format==='audio'){
    const files=[...root.querySelectorAll('.draft-audio-compact')].filter(row=>row.querySelector('select[name$="[role]"]')?.value==='full'&&Number(row.querySelector('.media-id')?.value)>0);
    const latest=files[files.length-1];
    rows.forEach(row=>{const step=row.dataset.key.split('/')[1];if(row.dataset.manual==='1'||!['record','listen','listener'].includes(step))return;const field=row.querySelector('select');let value=full?'validated':step==='record'?(latest?'validated':'todo'):(latest?.querySelector('select[name$="[checks]['+step+']"]')?.value||'todo');if(complete(value))value='validated';field.value=value;field.dataset.status=value;});
   }
   const next=rows.find(row=>row.querySelector('select').value!=='validated');
   textNext.textContent=next?'Étape suivante : '+next.dataset.label:'Toutes les étapes de cette phase sont validées.';
   root.querySelector('.draft-workflow')?.dispatchEvent(new Event('change'));
  };
  root.addEventListener('change',e=>{if(e.target===textSelect||e.target.matches('.draft-audio-compact select,.draft-audio-compact .media-id,.draft-cover-select,.draft-cover-drawing-status,.draft-cover-workspace input,[name="audio_cover_status"]'))refresh();});refresh();
 }
 function refreshAudioChecks(row){
  const role=row.querySelector('select[name$="[role]"]'),checks=row.querySelector('.draft-audio-checks');if(!checks)return;
  checks.hidden=!['full','summary'].includes(role.value);
  // Approval is derived in workflow_state/refresh, never written into the underlying review checks.
 }
 root.querySelectorAll('.draft-audio-compact').forEach(refreshAudioChecks);
 root.addEventListener('change',e=>{const row=e.target.closest('.draft-audio-compact');if(row)refreshAudioChecks(row);});
 const workflow=root.querySelector('.draft-workflow');
 function audioStepChains(ids){
  const narration=new Set(['adapt','record','listen','listener','edit']);
  const summary=new Set(['summary_record','summary_listen','summary_listener','summary']);
  let chain='narration';
  return ids.map(id=>{
   if(id==='cover')return 'drawing';
   if(narration.has(id))chain='narration';
   else if(summary.has(id))chain='summary';
   return chain;
  });
 }
 function audioWorkflowPriority(steps){
  const adapted=!steps.some(step=>step.id==='adapt')||steps.some(step=>step.id==='adapt'&&step.state==='validated');
  const chains=audioStepChains(steps.map(step=>step.id)),unlocked={narration:true,summary:true};
  return steps.map((step,i)=>{
   const done=step.state==='validated',chain=chains[i];
   const future=!done&&!(chain==='drawing'?adapted:unlocked[chain]);
   if(chain!=='drawing'&&!done)unlocked[chain]=false;
   return future;
  });
 }
 function audioGroupAlerts(steps){
  const adapted=!steps.some(step=>step.id==='adapt')||steps.some(step=>step.id==='adapt'&&step.state==='validated');
  return {production:steps.some(step=>step.id!=='cover'&&step.state!=='validated'),drawing:adapted&&steps.some(step=>step.id==='cover'&&step.state!=='validated')};
 }
 if(workflow){
  const refresh=()=>{
   const coverTask=workflow.querySelector('.draft-cover-task');
   if(coverTask){
    const children=[...coverTask.querySelectorAll('.draft-cover-substate')],states=children.map(el=>el.value),done=states.filter(v=>v==='validated').length;
    const value=done===states.length?'validated':(['correction','review','working','paused'].find(v=>states.includes(v))||(done?'working':'todo'));
    const parent=coverTask.querySelector('.draft-workflow-row select');parent.value=value;parent.dataset.status=value;decorateStatus(parent);
    coverTask.querySelector('.draft-cover-task-count').textContent=done+' / '+states.length;
   }
   const rows=[...workflow.querySelectorAll('.draft-workflow-row')];
   const summaryField=root.querySelector('#draft-common-summary'),summaryRow=rows.find(r=>r.dataset.key==='writing/summary');
   // Writing statuses are editable and must not be overwritten by the summary contents.
   const audioRows=rows.filter(row=>row.dataset.key.startsWith('audio/'));
   if(audioRows.length){
    const steps=audioRows.map(row=>({id:row.dataset.key.split('/')[1],state:row.querySelector('select').value}));
    const priorities=audioWorkflowPriority(steps),alerts=audioGroupAlerts(steps);
    for(const [section,alert] of Object.entries(alerts)){
     const block=workflow.querySelector('[data-audio-workflow-section="'+section+'"]');
     if(block)block.dataset.actionable=String(alert);
    }
    audioRows.forEach((row,i)=>{const select=row.querySelector('select');row.hidden=false;row.dataset.future=String(priorities[i]);select.dataset.status=select.value;});
    if(coverTask){
     let unlocked=!steps.some(step=>step.id==='adapt')||steps.some(step=>step.id==='adapt'&&step.state==='validated');
     coverTask.querySelectorAll('.draft-cover-subtask').forEach(sub=>{
      const select=sub.querySelector('select'),done=select.value==='validated';
      sub.dataset.future=String(!unlocked&&!done);select.dataset.status=select.value;
      if(!done)unlocked=false;
     });
    }
   }
   const activityGroups=new Map();
   rows.filter(row=>row.dataset.key.startsWith('act-')).forEach(row=>{const key=row.dataset.key.split('/')[0];if(!activityGroups.has(key))activityGroups.set(key,[]);activityGroups.get(key).push(row);});
   let activityPending=false;
   for(const chain of activityGroups.values()){
    let unlocked=true,done=0;
    chain.forEach(row=>{const field=row.querySelector('select'),valid=field.value==='validated';row.dataset.future=String(!unlocked&&!valid);field.dataset.status=field.value;if(valid)done++;else{unlocked=false;activityPending=true;}});
    const counter=chain[0].closest('.draft-activity-drawing')?.querySelector('.draft-activity-drawing-count');if(counter)counter.textContent=done+' / '+chain.length;const progress=chain[0].closest('.draft-activity-drawing')?.querySelector('.draft-activity-drawing-percent');if(progress)progress.textContent=Math.round(done*100/chain.length)+'%';
   }
   if(activityPending){const drawing=workflow.querySelector('[data-audio-workflow-section="drawing"]');if(drawing)drawing.dataset.actionable='true';}
   if(workflow.closest('#cel-activity-progress-fields'))refreshActivityProgressIcon();
   if(!workflow.closest('.draft-audio-progress')&&workflow.closest('.draft-local-workflow')){
    let unlocked=true;rows.forEach(row=>{const state=row.querySelector('select').value;row.hidden=!unlocked&&state==='todo';if(state!=='validated')unlocked=false;});
   }
   function countableWorkflowRows(rows){
    const hasCover=rows.some(row=>row.dataset.key==='audio/cover'),coverIllustration=workflow.dataset.coverIllustration;
    return rows.flatMap(row=>{
     if(hasCover&&coverIllustration&&row.dataset.key.startsWith(coverIllustration+'/'))return [];
     if(row.dataset.key==='audio/cover')return [...row.closest('.draft-cover-task').querySelectorAll('.draft-cover-subtask')].map(sub=>({state:sub.querySelector('select').value,label:sub.querySelector('span').textContent,key:'audio/cover/'+sub.dataset.step}));
     return [{state:row.querySelector('select').value,label:row.dataset.label,key:row.dataset.key}];
    });
   }
   function workflowProgress(entries){
    const done=entries.filter(entry=>entry.state==='validated'),total=entries.length;
    return {done,total,pending:entries.find(entry=>entry.state!=='validated'),pct:total?(done.length===total?100:Math.min(99,Math.round(100*done.length/total))):0};
   }
   function updateStats(rows,pctEl,meter,count,next,doneList){
    const {done,total,pending,pct}=workflowProgress(countableWorkflowRows(rows));
    if(pctEl)pctEl.textContent=pct+'%';if(meter){meter.style.width=pct+'%';meter.style.background=pct===100?'#42965b':'#e98932';}if(count)count.textContent=done.length+' / '+total+' étapes validées';if(next)next.textContent=pending?pending.label:'Toutes les étapes sont validées';
    if(doneList){doneList.replaceChildren();done.forEach(entry=>{const li=document.createElement('li');li.textContent=entry.label;doneList.append(li);});if(!done.length){const li=document.createElement('li');li.textContent='Aucune étape validée';doneList.append(li);}}
   }
   const audioHeader=workflow.closest('#cel-audio-progress-fields');
   if(audioHeader){
    let estimate=root.querySelector('[data-audio-estimate]');if(!estimate){estimate=document.createElement('div');estimate.className='cel-estimate';estimate.dataset.audioEstimate='1';const heading=audioHeader.closest('.draft-heading');heading?.before(estimate);}const aliases={record:'audio_record',listen:'audio',listener:'audio',edit:'audio_record',summary_record:'summary_record',summary_listen:'summary_audio',summary_listener:'summary_audio',summary:'summary_audio'};const audioEntries=countableWorkflowRows(rows.filter(row=>row.dataset.key.startsWith('audio/'))).map(e=>{const k=e.key.split('/').pop();return {key:aliases[k]||k,state:e.state};});const audioPublished=root.querySelector('.draft-pub-status')?.dataset.status==='publish';if(audioEntries.length)audioEntries.push({key:'final_check',state:audioPublished?'validated':'todo'});window.CelProjectEstimate?.update(estimate,audioEntries);
    const {done,total,pct}=workflowProgress(countableWorkflowRows(rows.filter(row=>row.dataset.key.startsWith('audio/'))));
    const icon=root.querySelector('.draft-story-top-progress .draft-format-icon[data-format="audio"]');if(icon){icon.querySelector('small').textContent=pct+'%';icon.title='Audio : '+done.length+' / '+total+' étapes validées · '+pct+' %';icon.setAttribute('aria-label',icon.title);}
    refreshActivityProgressIcon();

   }
   const writingHeader=workflow.closest('#draft-writing-inline');
   if(writingHeader){const done=rows.filter(r=>r.querySelector('select').value==='validated').length,pct=Math.floor(100*done/Math.max(1,rows.length));writingHeader.querySelector('.draft-writing-next-actions').hidden=pct!==100;const icon=root.querySelector('.draft-story-top-progress .draft-format-icon[data-format="original"]');if(icon){icon.querySelector('small').textContent=pct+'%';icon.title='Texte original : '+(pct===100?'Prêt pour adaptation · ':'')+pct+' %';icon.setAttribute('aria-label',icon.title);}}
   const pending=workflowProgress(countableWorkflowRows(rows)).pending,phase=workflow.querySelector('.draft-phase-label');if(phase){const group=pending?.key.split('/')[0];phase.textContent=!pending?'Validé':group==='writing'?'En écriture / relecture':group==='audio'?(pending.key.startsWith('audio/cover/')?'En dessin · pochette':'En production audio'):group==='book'?'En préparation du livre':group==='book_finish'?'En finalisation du livre':'En dessin / illustrations';phase.dataset.done=String(!pending);}
   updateStats(audioHeader?rows.filter(row=>row.dataset.key.startsWith('audio/')):rows,workflow.querySelector('.draft-workflow-percent'),workflow.querySelector('.draft-workflow-meter span'),workflow.querySelector('.draft-workflow-count'),workflow.querySelector('.draft-workflow-next-label'));
   workflow.querySelectorAll('.draft-workflow-group').forEach(g=>updateStats([...g.querySelectorAll('.draft-workflow-row')],null,g.querySelector('.draft-group-meter span'),g.querySelector('.draft-group-count')));
   workflow.querySelectorAll('.draft-overview-card[data-enabled="1"]').forEach(card=>{const keys=JSON.parse(card.dataset.keys);updateStats(rows.filter(r=>keys.includes(r.dataset.key)),card.querySelector('.draft-overview-percent'),card.querySelector('.draft-overview-meter span'),card.querySelector('.draft-overview-count'),card.querySelector('.draft-overview-next'),card.querySelector('.draft-overview-done'));});
  };
  function precedingSteps(sequence,current,state){
   const index=sequence.indexOf(current);
   return index>0&&['working','review','correction','validated'].includes(state)?sequence.slice(0,index):[];
  }
  function markStepValidated(row,flagSelector,state='validated'){
   const field=row.querySelector('select');if(!field||field.disabled)return;
   field.value=state;field.dataset.status=state;decorateStatus(field);
   const flag=row.querySelector(flagSelector);if(flag){row.dataset.manual='1';flag.value='1';}
  }
  workflow.addEventListener('change',e=>{
   const sub=e.target.closest?.('.draft-cover-subtask');
   if(sub&&e.target.matches('.draft-cover-substate')){
    sub.dataset.manual='1';const flag=sub.querySelector('input[type="hidden"]');if(flag)flag.value='1';
    if(workflow.closest('#cel-audio-progress-fields')&&!e.target.disabled){
     const sequence=[...sub.closest('.draft-cover-task-children').querySelectorAll('.draft-cover-subtask')];
     precedingSteps(sequence,sub,e.target.value).forEach(item=>markStepValidated(item,'input[type="hidden"]'));
     if(e.target.value==='todo')sequence.slice(sequence.indexOf(sub)+1).forEach(item=>markStepValidated(item,'input[type="hidden"]','todo'));
    }
   }
   const activityRow=e.target.closest?.('.draft-workflow-row[data-key^="act-"]');
   if(activityRow&&e.target.matches('select.draft-workflow-state')&&!e.target.disabled){
    const group=activityRow.dataset.key.split('/')[0],sequence=[...workflow.querySelectorAll('.draft-workflow-row')].filter(item=>item.dataset.key.startsWith(group+'/'));
    precedingSteps(sequence,activityRow,e.target.value).forEach(item=>markStepValidated(item,'.draft-activity-unused-flag'));
     if(e.target.value==='todo')sequence.slice(sequence.indexOf(activityRow)+1).forEach(item=>markStepValidated(item,'.draft-activity-unused-flag','todo'));
   }
   const row=e.target.closest?.('.draft-workflow-row[data-key^="audio/"]'),flag=row?.querySelector('.draft-audio-manual-flag');
   if(flag&&e.target.matches('select.draft-workflow-state')){
    row.dataset.manual='1';flag.value='1';
    if(workflow.closest('#cel-audio-progress-fields')&&e.isTrusted){
     const all=[...workflow.querySelectorAll('.draft-workflow-row[data-key^="audio/"]')];
     const chains=audioStepChains(all.map(item=>item.dataset.key.split('/')[1])),chain=chains[all.indexOf(row)];
     const sequence=all.filter((item,i)=>chains[i]===chain&&chain!=='drawing');
     precedingSteps(sequence,row,e.target.value).forEach(item=>markStepValidated(item,'.draft-audio-manual-flag'));
     if(e.target.value==='todo')sequence.slice(sequence.indexOf(row)+1).forEach(item=>markStepValidated(item,'.draft-audio-manual-flag','todo'));
    }
   }
   const generic=e.target.closest?.('.draft-workflow-row');
   if(generic&&e.target.matches('select.draft-workflow-state')&&!e.target.disabled&&!activityRow&&!row){
    const group=generic.dataset.key?.split('/')[0];
    if(group==='writing'||group?.startsWith('ill-')){
     const sequence=[...workflow.querySelectorAll('.draft-workflow-row')].filter(item=>item.dataset.key?.split('/')[0]===group);
     if(group==='writing')precedingSteps(sequence,generic,e.target.value).forEach(item=>markStepValidated(item,'.draft-activity-unused-flag'));
     if(e.target.value==='todo'||(group==='writing'&&e.target.value!=='validated'))sequence.slice(sequence.indexOf(generic)+1).forEach(item=>markStepValidated(item,'.draft-activity-unused-flag','todo'));
    }
   }
   refresh();
  });root.querySelector('#draft-common-summary')?.addEventListener('input',refresh);
  function refreshCoverSubtasks(){
   const selected=activeCoverRow(),task=workflow.querySelector('.draft-cover-task');
   if(!task||!root.querySelector('[name="audio_cover_approved"]'))return;
   const levels={idea:0,sketch:1,line:1,line_done:2,color:2,finish:3,review:4,done:5},level=levels[selected?.querySelector('.draft-cover-drawing-status')?.value]??0;
   task.querySelectorAll('.draft-cover-subtask[data-manual="0"]').forEach(sub=>{
    const i=['ai','line','flat','shade','final','coloring'].indexOf(sub.dataset.step);if(i<0)return;
    const field=sub.querySelector('select');const value=sub.dataset.step==='coloring'?(Number(selected?.querySelector('input[name$="[coloring_image]"]')?.value)>0?'validated':'todo'):(i<level?'validated':i===level&&level>0?'working':'todo');
    field.value=value;field.dataset.status=value;decorateStatus(field);
   });refresh();
  }
  root.addEventListener('change',e=>{if(e.target.matches('[name="audio_cover_approved"],.draft-cover-drawing-status,.draft-cover-workspace input[name$="[coloring_image]"]'))refreshCoverSubtasks();});
  const coverWorkspaces=root.querySelector('.draft-cover-workspaces');
  if(coverWorkspaces)new MutationObserver(records=>{if(records.some(r=>r.target.matches?.('input[name$="[coloring_image]"]')))refreshCoverSubtasks();}).observe(coverWorkspaces,{subtree:true,attributes:true,attributeFilter:['value']});
  refresh();
 }
 const stepsDialog=root.querySelector('.draft-audio-steps-dialog'),stepsConfig=root.querySelector('[name="audio_steps_config"]');
 if(stepsDialog&&stepsConfig&&workflow){
  const list=stepsDialog.querySelector('.draft-audio-steps-list'),coverList=stepsDialog.querySelector('.draft-cover-steps-list'),coverConfig=root.querySelector('[name="audio_cover_steps_config"]'),group=workflow.querySelector('[data-audio-workflow-section="production"]')||workflow.querySelector('.draft-workflow-group'),addButton=stepsDialog.querySelector('.draft-audio-steps-add'),coverAdd=stepsDialog.querySelector('.draft-cover-steps-add');
  let dragging=null;
  const getItems=(target=list)=>[...target.querySelectorAll('.draft-audio-step-edit')];
  function renumberSteps(target=list){const items=getItems(target);items.forEach((item,i)=>{item.querySelector('.draft-step-position').textContent=(i+1)+'.';item.querySelector('.draft-step-up').disabled=i===0;item.querySelector('.draft-step-down').disabled=i===items.length-1;});(target===coverList?coverAdd:addButton).disabled=items.length>=(target===coverList?60:59);}
  function addStepItem(id,title,target=list){
   const item=document.createElement('div');item.className='draft-audio-step-edit';item.dataset.id=id;
   const handle=document.createElement('span');handle.className='dashicons dashicons-menu draft-audio-step-handle';handle.draggable=true;handle.title='Glisser pour déplacer';handle.setAttribute('aria-hidden','true');
   const number=document.createElement('span');number.className='draft-step-position';
   const input=document.createElement('input');input.type='text';input.value=title;input.maxLength=180;input.placeholder='Titre de la nouvelle étape';input.setAttribute('aria-label','Titre de l’étape');
   const up=document.createElement('button'),down=document.createElement('button');
   for(const [button,cls,symbol,label] of [[up,'draft-step-up','↑','Monter'],[down,'draft-step-down','↓','Descendre']]){button.type='button';button.className='button '+cls;button.textContent=symbol;button.setAttribute('aria-label',label);}
   up.addEventListener('click',()=>{if(item.previousElementSibling)target.insertBefore(item,item.previousElementSibling);renumberSteps(target);});
   down.addEventListener('click',()=>{if(item.nextElementSibling)target.insertBefore(item.nextElementSibling,item);renumberSteps(target);});
   handle.addEventListener('dragstart',e=>{dragging=item;item.classList.add('is-dragging');e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain',id);});
   handle.addEventListener('dragend',()=>{item.classList.remove('is-dragging');dragging=null;renumberSteps(target);});
   item.addEventListener('dragover',e=>{if(!dragging||dragging===item||dragging.parentNode!==target)return;e.preventDefault();const rect=item.getBoundingClientRect();target.insertBefore(dragging,e.clientY<rect.top+rect.height/2?item:item.nextElementSibling);renumberSteps(target);});
   item.addEventListener('drop',e=>{if(dragging?.parentNode!==target)return;e.preventDefault();renumberSteps(target);});
   const remove=document.createElement('button');remove.type='button';remove.className='button draft-step-remove';remove.title='Supprimer cette étape';remove.setAttribute('aria-label','Supprimer cette étape');
   const trash=document.createElement('span');trash.className='dashicons dashicons-trash';trash.setAttribute('aria-hidden','true');remove.append(trash);
   remove.addEventListener('click',()=>{item.remove();renumberSteps(target);});
   item.append(handle,number,input,up,down,remove);target.append(item);renumberSteps(target);return input;
  }
  root.querySelector('.draft-audio-steps-open')?.addEventListener('click',e=>{e.preventDefault();e.stopPropagation();list.replaceChildren();coverList.replaceChildren();JSON.parse(stepsConfig.value).filter(item=>item.id!=='cover').forEach(item=>addStepItem(item.id,item.title));JSON.parse(coverConfig.value).forEach(item=>addStepItem(item.id,item.title,coverList));stepsDialog.showModal();});
  stepsDialog.querySelectorAll('.draft-audio-steps-cancel').forEach(button=>button.addEventListener('click',()=>stepsDialog.close()));
  addButton.addEventListener('click',()=>{if(getItems().length>=59)return;const id='custom_'+Date.now().toString(36)+'_'+Math.random().toString(36).slice(2,10);addStepItem(id,'').focus();});
  coverAdd.addEventListener('click',()=>{if(getItems(coverList).length>=60)return;const id='custom_'+Date.now().toString(36)+'_'+Math.random().toString(36).slice(2,10);addStepItem(id,'',coverList).focus();});
  stepsDialog.addEventListener('keydown',e=>{if(e.key==='Enter'&&e.target.matches('input[type="text"]'))e.preventDefault();});
  stepsDialog.querySelector('.draft-audio-steps-apply').addEventListener('click',()=>{
   const readConfig=target=>{const config=[];for(const item of getItems(target)){const input=item.querySelector('input'),title=input.value.trim();if(!title){input.setCustomValidity('Indique le titre de cette étape.');input.reportValidity();input.addEventListener('input',()=>input.setCustomValidity(''),{once:true});return null;}config.push({id:item.dataset.id,title});}return config;};
   const config=readConfig(list);if(!config)return;
   const drawingConfig=readConfig(coverList);if(!drawingConfig)return;
   const existing=new Map([...group.querySelectorAll('.draft-workflow-row')].map(row=>[row.dataset.key.split('/')[1],row]));
   const keep=new Set(config.map(step=>step.id));
   for(const [id,row] of existing)if(!keep.has(id)&&id!=='cover')row.remove();
   for(const step of config){
    let row=existing.get(step.id);
    if(!row){
     row=document.createElement('label');row.className='draft-workflow-row';row.dataset.key='audio/'+step.id;
     const span=document.createElement('span'),select=document.createElement('select'),flag=document.createElement('input');
     select.className='draft-editorial-status draft-workflow-state';select.name='workflow[audio]['+step.id+']';select.dataset.status='todo';
     for(const [value,title] of [['todo','À faire'],['working','En cours'],['review','À valider'],['correction','À corriger'],['validated','Validé'],['paused','En pause']])select.add(new Option(title,value));
     flag.type='hidden';flag.className='draft-audio-manual-flag';flag.name='audio_manual_changed['+step.id+']';flag.value='0';
     row.append(span,select,flag);decorateStatus(select);
    }
    row.dataset.label=step.title;row.querySelector('span').textContent=step.title;group.append(row.closest('.draft-cover-task')||row);
   }
   const cover=JSON.parse(stepsConfig.value).find(item=>item.id==='cover');if(cover)config.push(cover);
   const coverRows=workflow.querySelector('.draft-cover-task-children');
   if(coverRows){
    const existingCover=new Map([...coverRows.querySelectorAll('.draft-cover-subtask')].map(row=>[row.dataset.step,row]));
    const keepDrawing=new Set(drawingConfig.map(step=>step.id));
    for(const [id,row] of existingCover)if(!keepDrawing.has(id))row.remove();
    for(const step of drawingConfig){
     let row=existingCover.get(step.id);
     if(!row){
      row=document.createElement('label');row.className='draft-cover-subtask';row.dataset.step=step.id;row.dataset.manual='0';
      const span=document.createElement('span'),select=document.createElement('select'),flag=document.createElement('input');
      select.className='draft-editorial-status draft-cover-substate';select.name='audio_cover_steps['+step.id+']';select.dataset.status='todo';
      for(const [value,title] of [['todo','À faire'],['working','En cours'],['review','À valider'],['correction','À corriger'],['validated','Validé'],['paused','En pause']])select.add(new Option(title,value));
      flag.type='hidden';flag.name='audio_cover_changed['+step.id+']';flag.value='0';
      row.append(span,select,flag);decorateStatus(select);
     }
     row.querySelector('span').textContent=step.title;row.querySelector('select').setAttribute('aria-label',step.title);coverRows.append(row);
    }
   }
   coverConfig.value=JSON.stringify(drawingConfig);
   stepsConfig.value=JSON.stringify(config);stepsDialog.close();workflow.dispatchEvent(new Event('change'));
  });
 }
 function ed(){return window.tinymce&&tinymce.activeEditor}
 function count(){root.querySelectorAll('.cel-wordcount').forEach(el=>{
  const e=window.tinymce&&tinymce.get(el.dataset.editor),area=document.getElementById(el.dataset.editor),visual=e&&!e.isHidden();
  const raw=visual?e.getContent({format:'text'}):(area?.value||'');
  const doc=visual?null:new DOMParser().parseFromString(raw,'text/html');
  const plain=visual?raw:(doc.body.innerText||doc.body.textContent||'');
  const book=el.dataset.editor==='cel_draft_book',markerPattern=/\[(?:DÉBUT|FIN) SCÈNE \d+(?:\|\d+)?\]/g;
  const clean=(book?plain.replace(markerPattern,''):plain).trim(),words=clean?clean.split(/\s+/).length:0;
  if(book){const seen=new Set();for(const m of plain.matchAll(/\[DÉBUT SCÈNE (\d+)(?:\|(\d+))?\]/g))seen.add(m[1]);const sceneCount=el.parentElement.querySelector('.draft-scene-count');if(sceneCount)sceneCount.textContent=seen.size+' scène'+(seen.size>1?'s':'');}
  let lines=clean?clean.split(/\r?\n/).filter(line=>line.trim()).length:0;
  const body=visual?e.getBody():null;
  if(body&&body.getBoundingClientRect().width&&clean){
   const walker=body.ownerDocument.createTreeWalker(body,4),positions=new Set();
   let node;while((node=walker.nextNode())){
    if(!node.textContent.trim()||(book&&(node.parentElement?.closest('.cel-book-scene-marker')||/^\s*\[(?:DÉBUT|FIN) SCÈNE \d+(?:\|\d+)?\]\s*$/.test(node.textContent))))continue;
    const range=body.ownerDocument.createRange();range.selectNodeContents(node);
    for(const rect of range.getClientRects()){if(rect.width>0&&rect.height>0)positions.add(Math.round(rect.top/3));}
   }
   if(positions.size)lines=positions.size;
  }
  el.textContent=words+' mot'+(words>1?'s':'');
  const lineCount=el.parentElement.querySelector('.draft-line-count');if(lineCount)lineCount.textContent=lines+' ligne'+(lines>1?'s':'');
 });}
 function refreshClassification(){
  const groups=[...root.querySelectorAll('.draft-classification .draft-tax-picker')];const count=root.querySelector('.draft-classification-count');
  if(count)count.textContent=groups.filter(g=>g.dataset.tax==='cel_book_event'||g.querySelector('.draft-tax-token')).length+' / '+groups.length+' rubriques renseignées';
  const tags=root.querySelector('.draft-writing-tags');if(tags){
   tags.replaceChildren();groups.forEach(g=>{const item=document.createElement('div'),heading=document.createElement('strong'),chips=document.createElement('div');item.className='draft-tag-group';item.dataset.tax=g.dataset.tax;heading.textContent=g.dataset.label;chips.className='draft-tag-values';
    g.querySelectorAll('.draft-tax-token>span').forEach(label=>{const copy=label.cloneNode(true);const plain=copy.cloneNode(true);plain.querySelectorAll('.draft-tax-emoji').forEach(icon=>icon.remove());const name=plain.textContent.trim();if(g.dataset.tax==='cel_book_event'&&/^\(?aucun\)?$/i.test(name))return;const chip=document.createElement('span');chip.className='draft-classification-chip';if(g.dataset.tax==='cel_book_event'||g.dataset.tax==='cel_book_season'){chip.dataset.tone=themeTone(name,g.dataset.tax);chip.append(copy);}else chip.textContent=name;chips.append(chip);});
    if(!chips.children.length){const empty=document.createElement('span');empty.className='draft-tag-empty';empty.textContent=g.dataset.tax==='cel_book_event'?'Aucun':'Non renseigné';chips.append(empty);}
    item.append(heading,chips);tags.append(item);
   });
   const picker=root.querySelector('.draft-story-character-picker');if(picker){const item=document.createElement('div'),heading=document.createElement('strong'),chips=document.createElement('div');item.className='draft-tag-group';item.dataset.tax='characters';heading.textContent='Personnages';chips.className='draft-tag-values';picker.querySelectorAll('input[type="checkbox"]:checked').forEach(input=>{const row=input.closest('label'),chip=document.createElement('span');chip.className='draft-classification-chip draft-character-chip';const image=row.querySelector('img');if(image)chip.append(image.cloneNode(true));chip.append(document.createTextNode(row.querySelector('strong').textContent));chips.append(chip);});if(!chips.children.length){const empty=document.createElement('span');empty.className='draft-tag-empty';empty.textContent='Aucun personnage associé';chips.append(empty);}item.append(heading,chips);tags.append(item);const pub=root.querySelector('.draft-publication-character-summary');if(pub)pub.replaceChildren(...[...chips.children].map(c=>c.cloneNode(true)));}
  }
 }
 const normalize=s=>s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase().trim();
  const emojiMaps={
   cel_book_event:[[/carnaval/,'🎭'],[/chandeleur/,'🥞'],[/epiphanie/,'👑'],[/fete de la musique/,'🎵'],[/fete des meres/,'🌷'],[/fete des peres/,'👔'],[/grands.meres/,'💐'],[/grands.peres/,'👴'],[/halloween/,'🎃'],[/noel/,'🎄'],[/nouvel an|saint.sylvestre/,'🎆'],[/paques/,'🐣'],[/rentree/,'🎒'],[/saint.nicolas/,'🎁'],[/vacances.*hiver/,'❄️'],[/vacances.*ete/,'☀️'],[/vacances.*printemps/,'🌸'],[/vacances.*automne|toussaint/,'🍂'],[/1er mai|premier mai|muguet/,'🌼'],[/fontaine/,'⛲'],[/anniversaire/,'🎂'],[/saint.valentin/,'💌'],[/14 juillet/,'🎇'],[/vacances/,'🧳']],
   cel_book_season:[[/printemps/,'🌸'],[/ete/,'☀️'],[/automne/,'🍂'],[/hiver/,'❄️']],
   cel_book_month:[[/janvier/,'⛄'],[/fevrier/,'🥞'],[/mars/,'🌱'],[/avril/,'🐣'],[/mai/,'🌼'],[/juin/,'🍒'],[/juillet/,'🏖️'],[/aout/,'☀️'],[/septembre/,'🎒'],[/octobre/,'🎃'],[/novembre/,'🍂'],[/decembre/,'🎄']],
   cel_book_age:[[/^0\s*[-–—àa]\s*3\b/,'👶'],[/^3\s*[-–—àa]\s*6\b/,'🧸'],[/^6\s*[-–—àa]\s*8\b/,'🎒'],[/^8\s*[-–—àa]\s*12\b/,'📚'],[/^0\s*[-–—àa]\s*6\b/,'🧸']],
   cel_collection:[[/crepes?/,'🥞'],[/patisserie|gateau/,'🧁'],[/cuisine|recette/,'🍳'],[/amitie/,'🤝'],[/famille/,'🏡'],[/emotion/,'💛'],[/aventure/,'🧭'],[/nature|environnement/,'🌿'],[/animaux/,'🐾'],[/ecole/,'🎒'],[/peur/,'😨'],[/joie/,'😊'],[/tristesse/,'💧'],[/colere/,'😠'],[/entraide|solidarite/,'🤝'],[/decouverte/,'🔎'],[/humour/,'😄'],[/tradition/,'🎉'],[/difference/,'🌈'],[/quotidien/,'🏠'],[/courage/,'💪'],[/partage/,'🤲']]
  };
  function decorateTerm(name,tax){
   const rules=emojiMaps[tax];if(!rules||/^\p{Extended_Pictographic}/u.test(name))return name;
   const hit=rules.find(([pattern])=>pattern.test(normalize(name)));
   return (hit?.[1]||(tax==='cel_book_event'?'🎉':tax==='cel_collection'?'🏷️':tax==='cel_book_month'?'📅':tax==='cel_book_age'?'📖':'🍃'))+' '+name;
  }
  function renderTerm(target,name,tax){
   const decorated=decorateTerm(name,tax),match=decorated.match(/^(\p{Extended_Pictographic}\uFE0F?(?:\u200D\p{Extended_Pictographic}\uFE0F?)*)\s+(.*)$/u);
   if(!match){target.textContent=decorated;return;}
   const emoji=document.createElement('span');emoji.className='draft-tax-emoji';emoji.textContent=match[1];emoji.setAttribute('aria-hidden','true');
   target.replaceChildren(emoji,document.createTextNode(match[2]));
  }

 function themeTone(name,tax){
  const n=normalize(name);
  if(/noel|hiver|neige|glace|janvier/.test(n))return 'winter';
  if(/halloween|automne|octobre|citrouille/.test(n))return 'autumn';
  if(/printemps/.test(n))return 'family';
  if(/nature|jardin|muguet|paques|animaux/.test(n))return 'nature';
  if(/famille|amitie|meres|peres|amour|emotion/.test(n))return 'family';
  if(/crepe|cuisine|patisserie|chandeleur|gateau|ete|soleil/.test(n))return 'sun';
  return tax==='cel_book_event'?'sun':tax==='cel_book_season'?'nature':'theme';
 }
 root.querySelectorAll('.draft-tax-chip[data-tax]').forEach(chip=>{const name=chip.textContent;chip.dataset.tone=themeTone(name,chip.dataset.tax);renderTerm(chip,name,chip.dataset.tax);});
 function initTaxPicker(group){if(group.dataset.taxInitialized)return;group.dataset.taxInitialized='1';
  const query=group.querySelector('.draft-tax-query'),results=group.querySelector('.draft-tax-results'),selected=group.querySelector('.draft-tax-selected'),message=group.querySelector('.draft-tax-message');
  const options=JSON.parse(group.dataset.options||'[]');
  selected.querySelectorAll('.draft-tax-token').forEach(chip=>{const label=chip.querySelector('span');if(label)renderTerm(label,label.textContent,group.dataset.tax);});
  const chosen=()=>new Set([...selected.querySelectorAll('input')].map(i=>Number(i.value)));
  function choose(term,focus=true){
   if(!chosen().has(Number(term.id))){
    const chip=document.createElement('span');chip.className='draft-tax-token';
    const input=document.createElement('input');input.type='hidden';input.name=group.querySelector('.draft-tax-field')?.name||'terms['+group.dataset.tax+'][]';input.value=term.id;
    const label=document.createElement('span');renderTerm(label,term.name,group.dataset.tax);
    const remove=document.createElement('button');remove.type='button';remove.className='draft-tax-remove';remove.textContent='×';remove.setAttribute('aria-label','Retirer '+term.name);
    chip.append(input,label,remove);selected.append(chip);
   }
   group.classList.remove('is-missing');query.value='';results.hidden=true;refreshClassification();if(focus)query.focus();results.hidden=true;group.dispatchEvent(new Event('change',{bubbles:true}));
  }
  group.addEventListener('cel:classify-choose',e=>{const term=options.find(t=>Number(t.id)===Number(e.detail));if(term)choose(term,false);});
  function suggestion(text,action,termName){
   const b=document.createElement('button');b.type='button';if(termName!==undefined)renderTerm(b,termName,group.dataset.tax);else b.textContent=text;b.addEventListener('mousedown',e=>e.preventDefault());b.addEventListener('click',action);results.append(b);
  }
  async function create(){
   const name=query.value.trim();if(!name)return;query.disabled=true;message.textContent='Création…';
   try{
    const response=await fetch(ajaxurl,{method:'POST',credentials:'same-origin',body:new URLSearchParams({action:'cel_draft_term',nonce:group.dataset.nonce,taxonomy:group.dataset.tax,name})});
    const json=await response.json();if(!json.success)throw Error(typeof json.data==='string'?json.data:'Création impossible');
    const term=json.data;if(!options.some(o=>Number(o.id)===Number(term.id)))options.push(term);
    query.disabled=false;choose(term);message.textContent='';
   }catch(e){message.textContent=e.message;}finally{query.disabled=false;}
  }
  function show(){
   const q=normalize(query.value);results.replaceChildren();
   if(group.dataset.tax==='cel_book_event'&&!q)suggestion('➖ Aucun',()=>{selected.querySelectorAll('.draft-tax-token').forEach(t=>t.remove());query.value='';query.placeholder='Aucun';results.hidden=true;refreshClassification();});
   const ids=chosen();const matches=options.filter(t=>!ids.has(Number(t.id))&&(!q||normalize(t.name).includes(q))).sort((a,b)=>a.name.localeCompare(b.name,'fr'));
   matches.forEach(t=>suggestion(t.name,()=>choose(t),t.name));
   if(q&&!options.some(t=>normalize(t.name)===q))suggestion('+ Ajouter « '+query.value.trim()+' »',create);
   if(!results.children.length){const empty=document.createElement('div');empty.className='draft-tax-no-results';empty.textContent=q?'Déjà sélectionné ou aucun résultat.':'Aucune autre catégorie. Saisis un nom pour en ajouter une.';results.append(empty);}
   results.hidden=false;
  }
  query.addEventListener('input',show);query.addEventListener('focus',show);query.addEventListener('click',show);
  query.addEventListener('keydown',e=>{if(e.key==='Escape'){results.hidden=true;}if(e.key==='Enter'){e.preventDefault();results.querySelector('button')?.click();}if(e.key==='ArrowDown'){e.preventDefault();results.querySelector('button')?.focus();}});
  group.addEventListener('focusout',e=>{if(!group.contains(e.relatedTarget))results.hidden=true;});
  selected.addEventListener('click',e=>{const b=e.target.closest('.draft-tax-remove');if(b){b.closest('.draft-tax-token').remove();refreshClassification();group.dispatchEvent(new Event('change',{bubbles:true}));}});
 }
 root.querySelectorAll('.draft-tax-picker').forEach(initTaxPicker);root.addEventListener('focusin',e=>{const group=e.target.closest('.draft-tax-picker');if(group&&!group.dataset.taxInitialized){initTaxPicker(group);if(e.target.matches('.draft-tax-query'))e.target.dispatchEvent(new Event('focus'));}});
 refreshClassification();
 const identityDialog=root.querySelector('.draft-identity-dialog');
 if(identityDialog){
  root.querySelector('.draft-identity-open')?.addEventListener('click',()=>identityDialog.showModal());
  root.querySelector('.draft-publication-character-edit')?.addEventListener('click',()=>{identityDialog.showModal();identityDialog.querySelector('.draft-story-character-picker')?.scrollIntoView({block:'nearest'});});
  identityDialog.querySelector('.draft-story-character-picker')?.addEventListener('change',refreshClassification);
  identityDialog.querySelectorAll('.draft-identity-close').forEach(b=>b.addEventListener('click',()=>{refreshClassification();identityDialog.close();}));
  identityDialog.addEventListener('close',refreshClassification);
 }

 root.querySelectorAll('.draft-summary-ai').forEach(button=>button.addEventListener('click',async()=>{
  const field=root.querySelector('#draft-common-summary'),status=button.closest('.draft-summary-head')?.parentElement.querySelector('.draft-summary-status');
  if(!field||!status)return;
  const original=root.querySelector('#cel_draft_original');
  const readStory=()=>{const editor=original?window.tinymce?.get(original.id):null;return original?(editor&&!editor.isHidden()?editor.getContent({format:'text'}):original.value):null;};
  const story=readStory(),initial=field.value,id=root.querySelector('#cel-story-edit-form input[name=id]')?.value||'0';
  const unchanged=()=>field.value===initial&&readStory()===story;
  status.hidden=false;
  if((story!==null&&!story.trim())||(story===null&&!Number(id))){status.textContent='Renseigne le texte original de l’histoire avant de générer son résumé.';return;}
  button.disabled=true;status.textContent='Chaty rédige le résumé…';
  try{
   const body=new URLSearchParams({action:'cel_draft_summarize',nonce:button.dataset.nonce,id});if(story!==null)body.set('story',story);
   const response=await fetch(ajaxurl,{method:'POST',credentials:'same-origin',body});
   const data=await response.json();if(!response.ok||!data.success||typeof data.data?.summary!=='string')throw Error(typeof data.data==='string'?data.data:'Résumé indisponible.');
   if(!unchanged()){status.textContent='Le texte ou le résumé a changé. Relance la génération.';return;}
   const applySummary=()=>{
    if(!unchanged()){status.textContent='Le texte ou le résumé a changé. Relance la génération.';return;}
    field.value=data.data.summary;field.dispatchEvent(new Event('input',{bubbles:true}));field.dispatchEvent(new Event('change',{bubbles:true}));
    status.textContent='Résumé ajouté. Tu peux encore le modifier.';
   };
   if(!initial.trim()){applySummary();return;}
   status.textContent=data.data.summary;
   const actions=document.createElement('div');actions.className='draft-summary-actions';
   const accept=document.createElement('button');accept.type='button';accept.className='button button-primary';accept.textContent='Remplacer le résumé';accept.addEventListener('click',applySummary);
   const cancel=document.createElement('button');cancel.type='button';cancel.className='button';cancel.textContent='Conserver mon résumé';cancel.addEventListener('click',()=>{status.replaceChildren();status.hidden=true;});
   actions.append(accept,cancel);status.append(actions);
  }catch(e){status.textContent=e.message;}finally{button.disabled=false;}
 }));
 root.querySelectorAll('.draft-classify-ai').forEach(button=>button.addEventListener('click',async()=>{
  const box=button.closest('.draft-identity-classification-box'),status=box.querySelector('.draft-classify-status'),field=root.querySelector('#draft-common-summary');
  const original=root.querySelector('#cel_draft_original'),editor=original?window.tinymce?.get(original.id):null;
  const readStory=()=>original?(editor&&!editor.isHidden()?editor.getContent({format:'text'}):original.value):null;
  const summary=field?.value.trim()||'',story=readStory(),id=root.querySelector('#cel-story-edit-form input[name=id]')?.value||'0';
  const unchanged=()=>((field?.value.trim()||'')===summary&&readStory()===story);
  status.hidden=false;
  if(!summary&&!story&&!Number(id)){status.textContent='Renseigne le résumé ou le texte de l’histoire avant de lancer le classement.';return;}
  button.disabled=true;status.textContent='Chaty analyse le résumé et le texte de l’histoire…';
  try{
   const body=new URLSearchParams({action:'cel_draft_classify',nonce:button.dataset.nonce,summary,id});if(story!==null)body.set('story',story);
   const response=await fetch(ajaxurl,{method:'POST',credentials:'same-origin',body});
   const data=await response.json();if(!response.ok||!data.success)throw Error(typeof data.data==='string'?data.data:'Classement indisponible.');
   if(!unchanged()){status.textContent='Le texte ou le résumé a changé. Relance le classement.';return;}
   const proposed=[];
   for(const tax of ['cel_collection','cel_book_season','cel_book_event','cel_book_month','cel_book_age']){
    const group=root.querySelector('.draft-classification .draft-tax-picker[data-tax="'+tax+'"]');if(!group)continue;
    const selected=new Set([...group.querySelectorAll('.draft-tax-token input')].map(i=>Number(i.value)));
    if(tax!=='cel_collection'&&selected.size)continue;
    const ids=data.data.suggestions[tax]||[],options=JSON.parse(group.dataset.options||'[]');
    for(const id of ids){const term=options.find(t=>Number(t.id)===Number(id));if(term&&!selected.has(Number(id)))proposed.push({group,term,label:group.dataset.label});}
   }
   // Infer an unambiguous season from the selected or proposed month.
   // Equinox/solstice months remain dependent on the story's context.
   const monthGroup=root.querySelector('.draft-classification .draft-tax-picker[data-tax="cel_book_month"]');
   const seasonGroup=root.querySelector('.draft-classification .draft-tax-picker[data-tax="cel_book_season"]');
   const seasonByMonth={janvier:'hiver',fevrier:'hiver',avril:'printemps',mai:'printemps',juillet:'ete',aout:'ete',octobre:'automne',novembre:'automne'};
   const monthOptions=monthGroup?JSON.parse(monthGroup.dataset.options||'[]'):[];
   const currentMonth=()=>monthOptions.find(t=>Number(t.id)===Number(monthGroup?.querySelector('.draft-tax-token input')?.value));
   if(seasonGroup&&!seasonGroup.querySelector('.draft-tax-token')&&!proposed.some(p=>p.group===seasonGroup)){
    const month=currentMonth()||proposed.find(p=>p.group===monthGroup)?.term;
    const inferred=month?seasonByMonth[normalize(month.name)]:null;
    const term=inferred?JSON.parse(seasonGroup.dataset.options||'[]').find(t=>normalize(t.name)===inferred):null;
    if(term)proposed.push({group:seasonGroup,term,label:seasonGroup.dataset.label,derivedMonthId:month.id});
   }
   const picker=root.querySelector('.draft-story-character-picker');
   if(picker)for(const id of data.data.suggestions.characters||[]){const input=[...picker.querySelectorAll('input[name="story_characters[]"]')].find(i=>Number(i.value)===Number(id));if(input&&!input.checked)proposed.push({input,term:{name:input.closest('label').querySelector('strong').textContent},label:'Personnage'});}
   status.replaceChildren();
   if(!proposed.length){status.textContent='Aucune nouvelle catégorie ou personnage à proposer.';return;}
   const label=document.createElement('span');label.textContent='Suggestions : ';status.append(label);
   const checks=[];
   for(const item of proposed){
    const l=document.createElement('label'),check=document.createElement('input');check.type='checkbox';check.checked=true;l.append(check,document.createTextNode(' '+item.label+' : '+item.term.name));status.append(l);checks.push({...item,check});
   }
   const apply=document.createElement('button');apply.type='button';apply.className='button';apply.textContent='Appliquer les suggestions';status.append(apply);
   apply.addEventListener('click',()=>{
    if(!unchanged()){status.textContent='Le texte ou le résumé a changé. Relance le classement.';return;}
    let n=0;
    for(const {group,term,check,input,derivedMonthId} of checks){if(!check.checked)continue;if(derivedMonthId&&Number(currentMonth()?.id)!==Number(derivedMonthId))continue;if(input){if(!input.checked){input.checked=true;input.dispatchEvent(new Event('change',{bubbles:true}));n++;}continue;}if(group.dataset.tax!=='cel_collection'&&group.querySelector('.draft-tax-token'))continue;if([...group.querySelectorAll('.draft-tax-token input')].some(i=>Number(i.value)===Number(term.id)))continue;group.dispatchEvent(new CustomEvent('cel:classify-choose',{detail:term.id}));n++;}
    refreshClassification();status.textContent=n?n+' suggestion(s) ajoutée(s).':'Aucune suggestion ajoutée.';
   });
  }catch(e){status.textContent=e.message;}finally{button.disabled=false;}
 }));
 const classification=root.querySelector('.draft-classification'),dialog=root.querySelector('.draft-classification-dialog'),saveForm=classification?.closest('form');
 if(saveForm&&dialog){
  if(identityDialog&&identityDialog.contains(dialog))saveForm.append(dialog);
  let skipReminder=false,pendingSubmitter=null;
  saveForm.addEventListener('submit',e=>{
   if(skipReminder){skipReminder=false;return;}
   if(e.submitter&&e.submitter.value!=='save')return;
   const missing=[...classification.querySelectorAll('.draft-tax-picker')].filter(g=>['cel_collection'].includes(g.dataset.tax)&&!g.querySelector('.draft-tax-token'));
   if(!missing.length)return;
   e.preventDefault();pendingSubmitter=e.submitter;
   dialog.querySelector('.draft-missing-labels').textContent=missing.map(g=>g.dataset.label).join(', ');
   if(typeof dialog.showModal==='function'){dialog.showModal();}else if(window.confirm('Classement incomplet. Enregistrer quand même ?')){skipReminder=true;saveForm.requestSubmit(pendingSubmitter||undefined);}else{if(identityDialog&&!identityDialog.open)identityDialog.showModal();classification.open=true;missing[0].querySelector('input[type="search"]').focus();}
  });
  dialog.querySelector('.draft-save-anyway').addEventListener('click',()=>{dialog.close();skipReminder=true;saveForm.requestSubmit(pendingSubmitter||undefined);});
  dialog.querySelector('.draft-complete-classification').addEventListener('click',()=>{
   dialog.close();if(identityDialog&&!identityDialog.open)identityDialog.showModal();classification.open=true;
   const missing=[...classification.querySelectorAll('.draft-tax-picker')].filter(g=>['cel_collection'].includes(g.dataset.tax)&&!g.querySelector('.draft-tax-token'));
   missing.forEach(g=>g.classList.add('is-missing'));missing[0]?.querySelector('.draft-tax-query')?.focus();
  });
 }
 // Ajuster les éditeurs au contenu : aucune barre de défilement dans le texte.
 const fontSelect=root.querySelector('#cel-draft-font');
 const fontFamilies={default:'',agenda:'Agenda, "Trebuchet MS", sans-serif',arial:'Arial, Helvetica, sans-serif'};
 let fontChoice='default';
 try{const saved=localStorage.getItem('celestin-draft-font');if(Object.prototype.hasOwnProperty.call(fontFamilies,saved))fontChoice=saved;}catch(e){}
 if(fontSelect)fontSelect.value=fontChoice;
 function applyDraftFont(){
  const family=fontFamilies[fontChoice];
  root.querySelectorAll('.cel-wordcount').forEach(marker=>{
   const editor=window.tinymce&&tinymce.get(marker.dataset.editor);
   const body=editor&&editor.getBody();
   if(body&&body.style.fontFamily!==family)body.style.fontFamily=family;
  });
 }
 fontSelect?.addEventListener('change',()=>{
  fontChoice=fontSelect.value;
  try{localStorage.setItem('celestin-draft-font',fontChoice);}catch(e){}
  applyDraftFont();scheduleDraftResize();
 });
 const spellToggle=root.querySelector('#cel-draft-spell');
 let spellEnabled=true;
 try{spellEnabled=localStorage.getItem('celestin-draft-spell')!=='off';}catch(e){}
 if(spellToggle)spellToggle.checked=spellEnabled;
 function applyDraftSpell(){
  root.querySelectorAll('.cel-wordcount').forEach(marker=>{
   const area=document.getElementById(marker.dataset.editor);
   if(area){area.setAttribute('lang','fr-FR');area.spellcheck=spellEnabled;}
   const editor=window.tinymce&&tinymce.get(marker.dataset.editor);
   const body=editor&&editor.getBody();
   if(body){body.setAttribute('lang','fr-FR');body.spellcheck=spellEnabled;}
   const doc=editor&&editor.getDoc();
   if(doc&&doc.documentElement)doc.documentElement.setAttribute('lang','fr-FR');
  });
 }
 spellToggle?.addEventListener('change',()=>{
  spellEnabled=spellToggle.checked;
  try{localStorage.setItem('celestin-draft-spell',spellEnabled?'on':'off');}catch(e){}
  applyDraftSpell();
 });
 applyDraftSpell();
 const zoomControl=root.querySelector('.draft-editor-zoom');
 let zoomMode='fit',zoomPercent=100;
 try{const saved=localStorage.getItem('celestin-editor-zoom');if(saved==='fit')zoomMode='fit';else if(saved&&Number(saved)>=25&&Number(saved)<=150){zoomMode='manual';zoomPercent=Number(saved);}}catch(e){}
 function renderZoomControls(){
  if(!zoomControl)return;
  zoomControl.querySelector('.draft-zoom-range').value=zoomPercent;
  zoomControl.querySelector('.draft-zoom-reset').textContent=zoomPercent+' %';
  zoomControl.querySelector('.draft-zoom-fit').setAttribute('aria-pressed',String(zoomMode==='fit'));
  zoomControl.querySelector('.draft-zoom-out').disabled=zoomPercent<=25;
  zoomControl.querySelector('.draft-zoom-in').disabled=zoomPercent>=150;
 }
 function zoomFrame(frame){
  const area=frame.closest('.mce-edit-area')||frame.parentElement;
  const available=area.clientWidth;if(!available)return;
  if(zoomMode==='fit')zoomPercent=Math.min(100,Math.max(25,Math.floor(available/818*20)*5));
  const scale=zoomPercent/100;
  const width=Math.max(818,Math.floor(available/scale));
  area.classList.add('draft-zoom-viewport');
  frame.style.setProperty('zoom',String(scale));
  frame.style.setProperty('width',width+'px','important');
  frame.style.setProperty('max-width','none','important');
  renderZoomControls();
 }
 function actualFrameScale(frame){return frame.offsetWidth?frame.getBoundingClientRect().width/frame.offsetWidth:1;}
 function setDraftZoom(value){
  const marker=root.querySelector('.cel-wordcount'),editor=marker&&window.tinymce&&tinymce.get(marker.dataset.editor),frame=editor&&!editor.isHidden()&&(editor.iframeElement||editor.getContainer()?.querySelector('iframe'));
  const anchor=writingFullscreen?editorScrollOffset():145;let logical=null;
  if(frame){const rect=frame.getBoundingClientRect();if(rect.top<anchor&&rect.bottom>anchor)logical=(anchor-rect.top)/actualFrameScale(frame);}
  zoomMode=value==='fit'?'fit':'manual';if(zoomMode==='manual')zoomPercent=Math.max(25,Math.min(150,Math.round(Number(value)/5)*5));
  try{localStorage.setItem('celestin-editor-zoom',zoomMode==='fit'?'fit':String(zoomPercent));}catch(e){}
  resizeDraftEditors();renderZoomControls();
  if(frame&&logical!==null)scrollWritingBy(frame.getBoundingClientRect().top+logical*actualFrameScale(frame)-anchor);
 }
 if(zoomControl){
  zoomControl.querySelector('.draft-zoom-range').addEventListener('input',e=>setDraftZoom(e.target.value));
  zoomControl.querySelector('.draft-zoom-out').addEventListener('click',()=>setDraftZoom(zoomPercent-5));
  zoomControl.querySelector('.draft-zoom-in').addEventListener('click',()=>setDraftZoom(zoomPercent+5));
  zoomControl.querySelector('.draft-zoom-reset').addEventListener('click',()=>setDraftZoom(100));
  zoomControl.querySelector('.draft-zoom-fit').addEventListener('click',()=>setDraftZoom('fit'));
  renderZoomControls();
 }
 window.addEventListener('resize',()=>scheduleDraftResize());
 const resizeBoundEditors=new WeakSet();
 const pageTools=root.querySelector('.draft-page-tools');
 const writingWorkspace=pageTools?.closest('.draft-writing-workspace');
 let writingFullscreen=false,writingPreviousScroll=0,writingCurrentPage=1;
 function scrollWritingBy(delta,behavior='auto'){if(writingFullscreen&&writingWorkspace)writingWorkspace.scrollBy({top:delta,behavior});else window.scrollBy({top:delta,behavior});}
 function toggleWritingFullscreen(){
  if(!writingWorkspace)return;
  const toggle=writingWorkspace.querySelector('.draft-writing-fullscreen-toggle'),number=pageTools.querySelector('.draft-page-number'),page=Number(number?.value)||1;
  if(window.tinymce)tinymce.triggerSave();
  writingFullscreen=!writingFullscreen;
  writingWorkspace.classList.toggle('draft-writing-fullscreen',writingFullscreen);
  document.body.classList.toggle('cel-writing-fullscreen-open',writingFullscreen);
  if(writingFullscreen){
   writingPreviousScroll=window.scrollY;writingCurrentPage=page;
   writingWorkspace.setAttribute('role','dialog');writingWorkspace.setAttribute('aria-label','Rédaction plein écran');
  }else{
   writingWorkspace.removeAttribute('role');writingWorkspace.removeAttribute('aria-label');
   window.scrollTo({top:writingPreviousScroll,behavior:'auto'});
  }
  if(toggle){toggle.setAttribute('aria-pressed',String(writingFullscreen));toggle.setAttribute('aria-label',writingFullscreen?'Quitter le plein écran':'Rédiger en plein écran');toggle.title=toggle.getAttribute('aria-label');toggle.innerHTML='<span class="dashicons dashicons-'+(writingFullscreen?'fullscreen-exit-alt':'fullscreen-alt')+'" aria-hidden="true"></span>';}
  for(const [el,slot] of pinSlots)releaseEditorBar(el,slot);
  scheduleDraftResize();scheduleEditorPin();
  requestAnimationFrame(()=>{resizeDraftEditors();scheduleEditorPin();requestAnimationFrame(()=>{if(writingFullscreen){writingWorkspace.scrollTop=0;goPage(writingCurrentPage,'auto');}else goPage(page,'auto');});});
 }
 writingWorkspace?.querySelector('.draft-writing-fullscreen-toggle')?.addEventListener('click',toggleWritingFullscreen);
 document.addEventListener('keydown',e=>{if(e.key==='Escape'&&writingFullscreen&&!e.defaultPrevented&&!document.querySelector('.mce-window,.media-modal,dialog[open]')){e.preventDefault();toggleWritingFullscreen();}});
 let pageLayout=null;
 // Visual page boundaries are decorations in the iframe, never part of the saved text.
 function layoutPages(editor,frame,body,doc){
  const width=body.getBoundingClientRect().width;if(!width)return 0;
  const pageHeight=Math.round(width*297/210),gap=22,step=pageHeight+gap;
  const pad=parseFloat(doc.defaultView.getComputedStyle(body).paddingTop)||24;
  let sheet=doc.getElementById('cel-a4-pagination-css');
  if(!sheet){sheet=doc.createElement('style');sheet.id='cel-a4-pagination-css';doc.head.appendChild(sheet);}
  let overlay=doc.getElementById('cel-a4-guides');
  if(!overlay){overlay=doc.createElement('div');overlay.id='cel-a4-guides';overlay.setAttribute('aria-hidden','true');overlay.setAttribute('contenteditable','false');overlay.style.cssText='position:absolute;inset:0;pointer-events:none;z-index:2;';doc.documentElement.appendChild(overlay);}
  // Layout-only CSS: no page break, wrapper or spacing is inserted into the story HTML.
  sheet.textContent='';
  const children=[...body.children],origin=body.getBoundingClientRect().top;
  const blocks=children.map((el,i)=>{const r=el.getBoundingClientRect(),cs=doc.defaultView.getComputedStyle(el);return {i:i+1,top:r.top-origin,bottom:r.bottom-origin,margin:parseFloat(cs.marginTop)||0};}).filter(r=>r.bottom>r.top);
  const naturalHeight=body.getBoundingClientRect().height;
  const starts=[0],ends=[],rules=[];let offset=0,pageStart=0,pageEnd=pageHeight,hasBlock=false;
  // Move complete paragraphs to the next sheet, leaving both bottom and top margins.
  for(const block of blocks){
   let top=block.top+offset,bottom=block.bottom+offset;
   if(hasBlock&&bottom>pageEnd-pad){
    const previousEnd=pageEnd;
    ends.push(previousEnd);pageStart=previousEnd+gap;starts.push(pageStart);
    const extra=Math.max(0,pageStart+pad-top);
    if(extra){rules.push('body#tinymce > :nth-child('+block.i+'){margin-top:'+(block.margin+extra)+'px !important;}');offset+=extra;top+=extra;bottom+=extra;}
    pageEnd=pageStart+pageHeight;hasBlock=false;
   }
   // An unusually long indivisible block gets an extended sheet rather than a line through it.
   if(bottom>pageEnd-pad)pageEnd=Math.ceil(bottom+pad);
   hasBlock=true;
  }
  pageEnd=Math.max(pageEnd,Math.ceil(naturalHeight+offset));ends.push(pageEnd);
  const stops=[];
  starts.forEach((start,i)=>{const end=ends[i];stops.push('#fff '+start+'px','#fff '+Math.max(start,end-1)+'px','#d2c7ba '+Math.max(start,end-1)+'px','#d2c7ba '+end+'px');if(i+1<starts.length)stops.push('#ebe5de '+end+'px','#ebe5de '+starts[i+1]+'px');});
  sheet.textContent=rules.join('\n')+'\nbody#tinymce{min-height:'+pageEnd+'px!important;background-image:linear-gradient(to bottom,'+stops.join(',')+')!important;}';
  body.style.backgroundImage='';
  overlay.replaceChildren();
  ends.forEach((end,i)=>{const guide=doc.createElement('div');guide.style.cssText='position:absolute;left:50%;transform:translateX(-50%);width:'+width+'px;top:'+(end-25)+'px;text-align:right;padding-right:14px;box-sizing:border-box;color:#a49a90;font:11px Arial;pointer-events:none;';guide.textContent='Page '+(i+1);overlay.appendChild(guide);});
  const pages=starts.length;pageLayout={frame,step,pages,starts};
  if(pageTools){pageTools.querySelector('.draft-page-count').textContent=pages+' page'+(pages>1?'s':'');pageTools.querySelector('.draft-page-number').max=pages;}
  return Math.max(pageEnd,body.getBoundingClientRect().height);
 }
 function goPage(n,behavior='smooth'){if(!pageLayout)return;const {frame,step,pages}=pageLayout;n=Math.max(1,Math.min(pages,Number(n)||1));pageTools.querySelector('.draft-page-number').value=n;scrollWritingBy(frame.getBoundingClientRect().top+(pageLayout.starts?.[n-1]??(n-1)*step)*actualFrameScale(frame)-editorScrollOffset(),behavior);}
 if(pageTools){
  const number=pageTools.querySelector('.draft-page-number');
  pageTools.querySelector('.draft-page-go').addEventListener('click',()=>goPage(number.value));
  pageTools.querySelector('.draft-page-prev').addEventListener('click',()=>goPage(Number(number.value)-1));
  pageTools.querySelector('.draft-page-next').addEventListener('click',()=>goPage(Number(number.value)+1));
  number.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();goPage(number.value);}});
  const updateWritingPage=()=>{if(!pageLayout||document.activeElement===number)return;const {frame,pages}=pageLayout;number.value=Math.max(1,Math.min(pages,(pageLayout.starts||[]).filter(start=>start*actualFrameScale(frame)<=editorScrollOffset()-frame.getBoundingClientRect().top).length||1));};window.addEventListener('scroll',updateWritingPage,{passive:true});writingWorkspace?.addEventListener('scroll',updateWritingPage,{passive:true});
  const findButton=pageTools.querySelector('.draft-find');
  const search=document.createElement('input');search.type='search';search.placeholder='Mot ou expression…';search.setAttribute('aria-label','Rechercher dans le texte');search.hidden=true;search.style.cssText='width:180px;max-width:100%';
  const feedback=document.createElement('span');feedback.style.fontSize='12px';pageTools.append(search,feedback);
  let lastQuery='',matchIndex=-1;
  function findNext(){
   const q=search.value.trim().toLocaleLowerCase();if(!q){feedback.textContent='';return;}
   if(q!==lastQuery){lastQuery=q;matchIndex=-1;}
   const marker=root.querySelector('.cel-wordcount');const editor=marker&&window.tinymce&&tinymce.get(marker.dataset.editor);
   if(editor&&!editor.isHidden()&&editor.getBody()){
    const doc=editor.getDoc(),body=editor.getBody(),walker=doc.createTreeWalker(body,4);
    const matches=[];let node;
    while((node=walker.nextNode())){const value=node.nodeValue.toLocaleLowerCase();let start=0,pos;while((pos=value.indexOf(q,start))!==-1){matches.push({node,pos});start=pos+q.length;}}
    if(!matches.length){feedback.textContent='Aucun résultat';matchIndex=-1;return;}
    matchIndex=(matchIndex+1)%matches.length;const hit=matches[matchIndex];const range=doc.createRange();range.setStart(hit.node,hit.pos);range.setEnd(hit.node,hit.pos+q.length);
    editor.focus();editor.selection.setRng(range);const frame=editor.iframeElement||editor.getContainer().querySelector('iframe');
    if(frame){const top=frame.getBoundingClientRect().top+range.getBoundingClientRect().top*actualFrameScale(frame);scrollWritingBy(top-editorScrollOffset(),'smooth');}
    feedback.textContent=(matchIndex+1)+' / '+matches.length;
   }else{
    const area=marker&&document.getElementById(marker.dataset.editor);if(!area)return;
    const value=area.value.toLocaleLowerCase(),matches=[];let start=0,pos;while((pos=value.indexOf(q,start))!==-1){matches.push(pos);start=pos+q.length;}
    if(!matches.length){feedback.textContent='Aucun résultat';matchIndex=-1;return;}
    matchIndex=(matchIndex+1)%matches.length;area.focus();area.setSelectionRange(matches[matchIndex],matches[matchIndex]+q.length);feedback.textContent=(matchIndex+1)+' / '+matches.length;
   }
  }
  findButton.addEventListener('click',()=>{if(search.hidden){search.hidden=false;search.focus();findButton.textContent='Suivant';}else findNext();});
  search.addEventListener('input',()=>{matchIndex=-1;lastQuery='';feedback.textContent='';});
  search.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();findNext();}if(e.key==='Escape'){search.hidden=true;feedback.textContent='';findButton.textContent='Rechercher dans le texte';}});
 }
 function resizeDraftEditors(){
  applyDraftFont();
  applyDraftSpell();
  root.querySelectorAll('.cel-wordcount').forEach(marker=>{
   const id=marker.dataset.editor;
   const textarea=document.getElementById(id);
   // L'onglet « Code » utilise une zone de texte native.
   if(textarea&&textarea.offsetParent!==null){
    textarea.style.height='auto';
    textarea.style.height=Math.max(420,textarea.scrollHeight+8)+'px';
   }
   const editor=window.tinymce&&tinymce.get(id);
   if(!editor||editor.isHidden())return;
   const frame=editor.iframeElement||editor.getContainer()?.querySelector('iframe');
   const body=editor.getBody(), doc=editor.getDoc();
   if(!frame||!body||!doc)return;
   zoomFrame(frame);
   // Ne pas se baser sur documentElement.scrollHeight : il peut suivre
   // la hauteur de l'iframe et l'agrandir indéfiniment.
   body.style.height='auto';
   body.style.minHeight='0';
   body.style.overflowY='hidden';
   doc.documentElement.style.overflowY='hidden';
   const desired=layoutPages(editor,frame,body,doc)||Math.max(420,Math.ceil(body.scrollHeight)+24);
   if(Math.abs(frame.offsetHeight-desired)>3)frame.style.height=desired+'px';
  });
 }
 let resizePending=false;
 function scheduleDraftResize(){
  if(resizePending)return;
  resizePending=true;
  requestAnimationFrame(()=>{resizePending=false;resizeDraftEditors();});
 }
  function integrateDraftToolbar(){
  const controls=root.querySelector('.cel-draft-font-control'),workspace=controls?.closest('.draft-writing-workspace');
  if(!workspace)return;
  const font=workspace.querySelector('#cel-draft-font'),label=workspace.querySelector('label[for="cel-draft-font"]'),spell=workspace.querySelector('.draft-spell-control'),exports=workspace.querySelector('.draft-export-actions'),page=workspace.querySelector('.draft-page-tools');
  const toolbar=workspace.querySelector('.mce-toolbar-grp'),zoom=workspace.querySelector('.draft-editor-zoom');
  if(exports&&page&&exports.parentElement!==page)page.append(exports);
  if(toolbar&&font&&spell&&!toolbar.contains(font)&&!workspace.querySelector('.wp-editor-wrap')?.classList.contains('html-active')){
   let dock=toolbar.querySelector('.draft-inline-editor-options');
   if(!dock){dock=document.createElement('div');dock.className='draft-inline-editor-options';}
   const rows=toolbar.querySelectorAll('.mce-toolbar>.mce-container-body'),lastRow=rows[rows.length-1]||toolbar;
   if(dock.parentElement!==lastRow)lastRow.append(dock);const sceneTools=root.querySelector('#cel-book-scene-toolbar');if(sceneTools)dock.before(sceneTools);
   font.setAttribute('aria-label','Police de rédaction');font.title='Police de rédaction';
   if(label)label.classList.add('screen-reader-text');
   if(label)dock.append(label);dock.append(font,spell);if(zoom)dock.append(zoom);controls.hidden=true;
  }
  if(font&&spell&&workspace.querySelector('.wp-editor-wrap')?.classList.contains('html-active')){
   if(font.parentElement!==controls){if(label)controls.append(label);controls.append(font,spell);}if(zoom&&zoom.parentElement!==controls)controls.append(zoom);const sceneTools=root.querySelector('#cel-book-scene-toolbar');if(sceneTools)controls.prepend(sceneTools);controls.hidden=false;
  }
 }
 // Use a paint-only CSS highlight; the saved HTML and copied script never contain color markup.
 const audioTagEditors=new WeakSet();
 function bindAudioTags(editor){
  if(editor.id!=='cel_draft_audio'||audioTagEditors.has(editor))return;
  audioTagEditors.add(editor);
  let frame=0,paintedDoc=null;
  const paint=()=>{
   frame=0;
   if(!editor.initialized||editor.isHidden())return;
   const body=editor.getBody(),doc=editor.getDoc(),win=doc?.defaultView;
   if(!body||!win?.CSS?.highlights||!win.Highlight)return;
   if(paintedDoc!==doc){
    const sheet=doc.createElement('style');sheet.textContent='::highlight(cel-audio-tags){color:#2563b8;text-shadow:-0.35px 0 currentColor,0.35px 0 currentColor,0 0.25px currentColor}';
    doc.head.append(sheet);paintedDoc=doc;
   }
   const ranges=[],walker=doc.createTreeWalker(body,win.NodeFilter.SHOW_TEXT);
   let nodes=[],block=null;
   const flush=()=>{
    if(!nodes.length)return;
    const value=nodes.map(n=>n.data).join('');
    for(const match of value.matchAll(/\[[^\[\]\r\n]+\]/g)){
     const start=match.index,end=start+match[0].length;
     let cursor=0,first=null,last=null;
     for(const n of nodes){
      const next=cursor+n.length;
      if(!first&&start<next)first=[n,start-cursor];
      if(end<=next){last=[n,end-cursor];break;}
      cursor=next;
     }
     if(first&&last){const range=doc.createRange();range.setStart(...first);range.setEnd(...last);ranges.push(range);}
    }
    nodes=[];
   };
   for(let node=walker.nextNode();node;node=walker.nextNode()){
    const parent=node.parentElement;if(!parent||parent.closest('script,style,[data-mce-bogus]'))continue;
    const nextBlock=parent.closest('p,div,li,blockquote,h1,h2,h3,h4,h5,h6,td,th,pre')||body;
    if(nextBlock!==block){flush();block=nextBlock;}
    nodes.push(node);
   }
   flush();
   win.CSS.highlights.set('cel-audio-tags',new win.Highlight(...ranges));
  };
  const schedule=()=>{if(!frame)frame=requestAnimationFrame(paint);};
  editor.on('init SetContent change input keyup Paste Undo Redo NodeChange Show',schedule);
  editor.on('remove',()=>{if(frame)cancelAnimationFrame(frame);paintedDoc?.defaultView?.CSS?.highlights?.delete('cel-audio-tags');});
  schedule();
 }
 const audioTagButton=root.querySelector('.draft-audio-tag-ai');
 if(audioTagButton){
  const status=root.querySelector('.draft-audio-tag-status');
  const getAudioEditor=()=>window.tinymce?.get('cel_draft_audio');
  let savedRange=null,savedText='',savedContent='',savedRangeText='';
  const capture=()=>{
   const editor=getAudioEditor();
   savedRange=null;savedText='';savedContent='';savedRangeText='';
   if(!editor||editor.isHidden()||!editor.initialized)return;
   const range=editor.selection.getRng();
   if(range.collapsed)return;
   const text=editor.selection.getContent({format:'text'}).trim();
   if(!text)return;
   savedRange=range.cloneRange();savedText=text;savedContent=editor.getContent();savedRangeText=range.toString();
  };
  audioTagButton.addEventListener('mousedown',e=>{capture();e.preventDefault();});
  audioTagButton.addEventListener('click',async()=>{
   const editor=getAudioEditor();
   if(!editor||editor.isHidden()||!editor.initialized){status.textContent='Passe en mode Visuel pour ajouter une balise.';return;}
   if(!savedRange)capture();
   const range=savedRange,text=savedText,content=savedContent,rangeText=savedRangeText;
   savedRange=null;savedText='';savedContent='';
   if(!range||!text){status.textContent='Sélectionne d’abord une phrase ou un passage dans le texte audio.';return;}
   if(text.length>6000){status.textContent='Sélectionne un passage plus court (6 000 caractères maximum).';return;}
   audioTagButton.disabled=true;status.textContent='Chaty recherche la balise adaptée…';
   try{
    const id=root.querySelector('#cel-story-edit-form input[name=id]')?.value||'0';
    const response=await fetch(ajaxurl,{method:'POST',credentials:'same-origin',body:new URLSearchParams({action:'cel_draft_audio_tag',nonce:audioTagButton.dataset.nonce,id,text})});
    const data=await response.json();
    if(!response.ok||!data.success)throw Error(typeof data.data==='string'?data.data:'Balise indisponible.');
    const {tag,placement}=data.data;
    if(!/^\[[a-zA-Z][a-zA-Z0-9 ,'-]{0,78}\]$/.test(tag)||!['before','after'].includes(placement))throw Error('Balise invalide.');
    if(editor!==getAudioEditor()||editor.isHidden()||editor.getContent()!==content||!editor.getBody().contains(range.startContainer)||!editor.getBody().contains(range.endContainer)||range.toString()!==rangeText)throw Error('Le texte a changé. Sélectionne à nouveau le passage.');
    if(text.includes(tag)){status.textContent='Cette balise est déjà présente dans le passage.';return;}
    editor.focus();
    editor.undoManager.transact(()=>{
     range.collapse(placement==='before');
     editor.selection.setRng(range);
     editor.insertContent(placement==='before'?tag+' ': ' '+tag);
    });
    editor.nodeChanged();editor.fire('change');editor.save();
    status.textContent='Balise ajoutée : '+tag+' · Annulable avec Ctrl+Z ou Cmd+Z.';
   }catch(e){status.textContent=e.message;}finally{audioTagButton.disabled=false;}
  });
 }
 // Pin the real editor controls beneath the unified header and adaptation tabs.
 // Keep their original DOM parents and listeners; placeholders preserve the document flow.
 const pinWorkspace=root.querySelector('.draft-writing-workspace');
 const pinSlots=new Map();
 let pinFrame=0;
 const pinObserver=window.ResizeObserver?new ResizeObserver(scheduleEditorPin):null;
 function editorHeaderBottom(){
  if(writingFullscreen)return 0;
  const header=root.querySelector('.cel-page-header')||document.querySelector('#wpbody-content .cel-page-header');
  const admin=document.getElementById('wpadminbar'),story=root.querySelector('.draft-story-topline');
  const tabs=root.querySelector('.draft-adaptation-nav.cel-adaptation-pinned');
  return Math.max(0,...[admin,header,header?null:story,tabs].filter(el=>el&&el.getClientRects().length).map(el=>el.getBoundingClientRect().bottom));
 }
 function activeEditorBars(){
  if(!pinWorkspace)return [];
  const wrap=pinWorkspace.querySelector('.wp-editor-wrap');
  const code=wrap?.classList.contains('html-active');
  return [code?pinWorkspace.querySelector('.cel-draft-font-control'):null,pinWorkspace.querySelector('.draft-page-tools'),wrap?.querySelector('.wp-editor-tools'),code?wrap?.querySelector('.quicktags-toolbar'):wrap?.querySelector('.mce-tinymce:not(.mce-fullscreen)>.mce-container-body>.mce-top-part')].filter(el=>el&&el.getClientRects().length&&el.getBoundingClientRect().height>0);
 }
 function editorScrollOffset(){
  return Math.max(130,editorHeaderBottom()+activeEditorBars().reduce((sum,el)=>sum+el.getBoundingClientRect().height,0)+12);
 }
 function releaseEditorBar(el,slot){
  el.classList.remove('cel-editor-bar-pinned');
  slot.classList.remove('is-pinned');
 }
 function updateEditorPin(){
  pinFrame=0;
  if(!pinWorkspace)return;
  pinWorkspace.classList.add('cel-editor-pin-ready');
  const bars=activeEditorBars(),enabled=pinWorkspace.getClientRects().length&&!pinWorkspace.closest('[inert],.cel-adaptation-inactive')&&!pinWorkspace.querySelector('.mce-fullscreen')&&!document.body.classList.contains('mce-fullscreen');
  for(const [el,slot] of pinSlots){
   if(!el.isConnected||!slot.isConnected){pinObserver?.unobserve(el);slot.remove();pinSlots.delete(el);continue;}
   if(!enabled||!bars.includes(el))releaseEditorBar(el,slot);
  }
  if(!enabled)return;
  let top=editorHeaderBottom();
  const total=bars.reduce((sum,el)=>sum+el.getBoundingClientRect().height,0);
  const enough=pinWorkspace.getBoundingClientRect().bottom>top+total+24&&top+total<window.innerHeight-64;
  for(const el of bars){
   let slot=pinSlots.get(el);
   if(!slot){slot=document.createElement('div');slot.className='cel-editor-pin-slot';slot.setAttribute('aria-hidden','true');el.before(slot);pinSlots.set(el,slot);pinObserver?.observe(el);}
   const pinned=el.classList.contains('cel-editor-bar-pinned'),rect=(pinned?slot:el).getBoundingClientRect();
   if(!enough||rect.top>top+1||!rect.width){releaseEditorBar(el,slot);continue;}
   if(!pinned){
    const css=getComputedStyle(el);
    slot.style.setProperty('--cel-editor-slot-height',rect.height+'px');
    slot.style.setProperty('--cel-editor-slot-margin',el.matches('.draft-page-tools')?css.marginTop+' auto '+css.marginBottom:css.marginTop+' '+css.marginRight+' '+css.marginBottom+' '+css.marginLeft);
    slot.style.width='100%';
    slot.style.maxWidth=el.matches('.draft-page-tools')?'1000px':'100%';
    slot.classList.add('is-pinned');
   }
   const pos=slot.getBoundingClientRect();
   el.style.setProperty('--cel-editor-pin-top',top+'px');
   el.style.setProperty('--cel-editor-pin-left',pos.left+'px');
   el.style.setProperty('--cel-editor-pin-width',pos.width+'px');
   el.classList.add('cel-editor-bar-pinned');
   const height=el.getBoundingClientRect().height;
   if(slot.style.getPropertyValue('--cel-editor-slot-height')!==height+'px')slot.style.setProperty('--cel-editor-slot-height',height+'px');
   top+=height;
  }
 }
 function scheduleEditorPin(){if(pinWorkspace&&!pinFrame)pinFrame=requestAnimationFrame(updateEditorPin);}
 if(pinWorkspace){
  window.addEventListener('scroll',scheduleEditorPin,{passive:true,capture:true});
  window.addEventListener('resize',scheduleEditorPin,{passive:true});
  pinObserver?.observe(pinWorkspace);
  const header=root.querySelector('.cel-page-header')||document.querySelector('#wpbody-content .cel-page-header');
  const tabs=root.querySelector('.draft-adaptation-nav');
  if(header)pinObserver?.observe(header);
  if(tabs){pinObserver?.observe(tabs);new MutationObserver(scheduleEditorPin).observe(tabs,{attributes:true,attributeFilter:['class']});}
  scheduleEditorPin();
 }
 function bindDraftEditors(){
  integrateDraftToolbar();scheduleEditorPin();
  if(!window.tinymce)return;
  root.querySelectorAll('.cel-wordcount').forEach(marker=>{
   const editor=tinymce.get(marker.dataset.editor);
   if(editor)bindAudioTags(editor);
   if(!editor||resizeBoundEditors.has(editor))return;
   resizeBoundEditors.add(editor);
   editor.on('init SetContent change input keyup Paste Undo Redo NodeChange',scheduleDraftResize);
   editor.on('init',applyDraftSpell);
   editor.on('keydown',e=>{if(e.key==='Escape'&&writingFullscreen&&!e.defaultPrevented&&!document.querySelector('.mce-window,.media-modal,dialog[open]')){e.preventDefault();toggleWritingFullscreen();}});
   scheduleDraftResize();
  });
 }
 root.addEventListener('input',()=>{count();scheduleDraftResize();});
 root.addEventListener('click',e=>{
  if(e.target.closest('.wp-switch-editor'))setTimeout(scheduleDraftResize,50);
 });
 setInterval(()=>{count();bindDraftEditors();resizeDraftEditors();},1200);
 count();bindDraftEditors();scheduleDraftResize();
 let next=Date.now();
 function add(target,html){target.insertAdjacentHTML('beforeend',html);return target.lastElementChild;}
 const audio=document.getElementById('cel-audio-rows'), pages=document.getElementById('cel-page-rows');
 function appendAudioVersion(role='other',note=''){
  const fragment=document.getElementById('cel-audio-template').content.cloneNode(true),key=String(next++);
  fragment.querySelectorAll('[name]').forEach(el=>el.name=el.name.replace('[audio-placeholder]','['+key+']'));
  fragment.querySelectorAll('[data-prefix]').forEach(el=>el.dataset.prefix=el.dataset.prefix.replace('[audio-placeholder]','['+key+']'));
  const row=fragment.querySelector('.draft-audio-compact');row.querySelector('select[name$="[role]"]').value=role;row.querySelector('.draft-audio-note').value=note;row.querySelector('.draft-audio-label').textContent=note||'Fichier audio';
  const group=audio.querySelector('[data-audio-role="'+role+'"] .draft-audio-role-rows');(group||audio).append(fragment);refreshAudioRoleGroups();refreshAudioChecks(row);return row;
 }
 function setAudioVersionExpanded(row,expanded){
  row.dataset.versionExpanded=String(expanded);
  const toggle=row.querySelector('.draft-audio-version-toggle');
  toggle.setAttribute('aria-expanded',String(expanded));
  toggle.title=expanded?'Replier la version':'Déplier la version';
  if(!expanded)row.querySelector('.draft-file-player')?.pause();
 }
 const latestVersions=new WeakMap();
 function versionApprovalTransition(checked,status,previous,checks){
  const validPrevious=['todo','working','review','correction','paused'].includes(previous);
  if(checked)return {status:'validated',previous:['done','validated'].includes(status)?previous:status,checks:[...checks]};
  // Older releases stored the automatic validation directly in the checks.
  // With no saved pre-approval state, undo those legacy marks on explicit unapproval.
  return {status:validPrevious?previous:'todo',previous:'',checks:validPrevious?[...checks]:checks.map(value=>['done','validated'].includes(value)?'todo':value)};
 }
 function refreshAudioVersionApproval(row){
  const check=row.querySelector('.draft-audio-version-check'),status=row.querySelector('select[name$="[status]"]');if(!check||!status)return;
  check.checked=['done','validated'].includes(status.value);
  check.disabled=!Number(row.querySelector('.media-id')?.value);
  row.dataset.versionApproved=String(check.checked);const archived=row.querySelector('.draft-audio-archived');if(check.checked&&archived)archived.value='0';row.dataset.archived=String(archived?.value==='1');const badge=row.querySelector('.draft-audio-archive-label');if(badge)badge.hidden=row.dataset.archived!=='true';
 }
 function refreshAudioRoleGroups(){
  if(!audio)return;
  const sortRows=(a,b)=>Number(b.dataset.audioDate||0)-Number(a.dataset.audioDate||0)||Number(b.querySelector('.media-id')?.value||0)-Number(a.querySelector('.media-id')?.value||0);
  const place=(dest,rows)=>{if(!dest)return;rows.forEach((row,i)=>{if(dest.children[i]!==row)dest.insertBefore(row,dest.children[i]||null);});};
  audio.querySelectorAll('.draft-audio-role-group').forEach(group=>{
   const rows=[...group.querySelectorAll('.draft-audio-compact')],active=group.querySelector('.draft-audio-role-rows'),archive=group.querySelector('.draft-audio-archive'),archivedRows=archive?.querySelector('.draft-audio-archive-rows'),studio=active.querySelector('[data-origin=studio]'),imports=active.querySelector('[data-origin=import]');
   group.hidden=group.dataset.audioRole==='other'&&!rows.length;
   group.querySelector('.draft-audio-role-empty').hidden=true;
   rows.forEach(refreshAudioVersionApproval);
   const live=rows.filter(row=>row.dataset.archived!=='true'),inside=live.filter(row=>row.dataset.audioOrigin==='studio').sort(sortRows),outside=live.filter(row=>row.dataset.audioOrigin!=='studio').sort(sortRows),archived=rows.filter(row=>row.dataset.archived==='true').sort((a,b)=>Number(b.dataset.audioOrigin==='studio')-Number(a.dataset.audioOrigin==='studio')||sortRows(a,b));
   place(studio.querySelector('.draft-audio-origin-rows'),inside);place(imports.querySelector('.draft-audio-origin-rows'),outside);place(archivedRows,archived);
   studio.hidden=group.dataset.audioRole==='other'&&!inside.length;studio.querySelector('.draft-audio-origin-empty').hidden=!!inside.length;
   imports.hidden=!outside.length;
   if(archive){archive.hidden=!archived.length;const title='Archives ('+archived.length+')';if(archive.querySelector('summary').textContent!==title)archive.querySelector('summary').textContent=title;}
   const current=[...inside,...outside],latest=current.find(row=>row.dataset.versionApproved==='true')||current[0];
   if(latestVersions.get(group)!==latest||rows.some(row=>!row.dataset.versionInitialized)){
    rows.forEach(row=>{setAudioVersionExpanded(row,row===latest);row.dataset.versionInitialized='1';});latestVersions.set(group,latest);
   }
  });
  document.dispatchEvent(new Event('cel:studio-versions-changed'));
 }
 function applyAudioExportInfo(row,info){
  if(!info)return;row.dataset.audioOrigin=info.internal?'studio':'import';row.dataset.audioDate=String(info.timestamp||0);
  const meta=row.querySelector('.draft-audio-version-meta'),label=row.querySelector('.draft-audio-label');meta.textContent=[info.version,info.date].filter(Boolean).join(' · ');meta.hidden=!meta.textContent;
  if(info.internal||!row.querySelector('.draft-audio-note').value.trim())label.textContent=info.title||'Fichier audio';
  row.querySelector('.draft-audio-open-montage').hidden=!info.internal;
 }
 function archiveOtherAudioVersions(row){
  const role=row.querySelector('select[name$="[role]"]').value;if(!['full','summary'].includes(role))return;
  const archive=row.closest('.draft-audio-role-group')?.querySelector('.draft-audio-archive');
  if(archive)archive.open=false;
  row.querySelector('.draft-audio-archived').value='0';
  for(const other of audio.querySelectorAll('.draft-audio-compact')){
   if(other===row||other.querySelector('select[name$="[role]"]').value!==role||!Number(other.querySelector('.media-id')?.value))continue;
   other.querySelector('.draft-audio-archived').value='1';
   const os=other.querySelector('select[name$="[status]"]'),op=other.querySelector('.draft-audio-approval-previous');
   if(['done','validated'].includes(os.value)){const oc=[...other.querySelectorAll('.draft-audio-checks select')],or=versionApprovalTransition(false,os.value,op.value,oc.map(f=>f.value));os.value=or.status;os.dataset.status=os.value;op.value=or.previous;oc.forEach((f,i)=>{f.value=or.checks[i];f.dataset.status=f.value;decorateStatus(f);});decorateStatus(os);}
   refreshAudioVersionApproval(other);
  }
 }

 if(audio){
  document.addEventListener('cel:studio-export',e=>{const a=e.detail;if(!a?.id||!['full','summary'].includes(a.role))return;const row=appendAudioVersion(a.role,'');const field=row.querySelector('.media-id'),player=row.querySelector('.draft-file-player'),link=row.querySelector('.draft-audio-download');field.value=a.id;applyAudioExportInfo(row,a.exportInfo);row.querySelector('.media-name').textContent=a.name;player.src=a.url;player.hidden=false;link.href=a.url;link.hidden=false;const pick=row.querySelector('.cel-media');if(pick){pick.classList.remove('cel-media');pick.classList.add('draft-audio-new-version');pick.textContent='+ Ajouter une nouvelle version audio';}field.dispatchEvent(new Event('change',{bubbles:true}));refreshAudioRoleGroups();root.dispatchEvent(new Event('cel-publication-refresh'));});
   audio.addEventListener('click',e=>{
   const open=e.target.closest('.draft-audio-open-montage');if(open){const id=Number(open.closest('.draft-audio-compact').querySelector('.media-id')?.value);document.dispatchEvent(new CustomEvent('cel:studio-open-version',{detail:{id}}));return;}
   const toggle=e.target.closest('.draft-audio-version-toggle');if(!toggle)return;
   const row=toggle.closest('.draft-audio-compact');setAudioVersionExpanded(row,row.dataset.versionExpanded!=='true');
  });
  audio.addEventListener('change',e=>{
   const row=e.target.closest('.draft-audio-compact');if(!row)return;
   if(e.target.matches('.draft-audio-version-check')){
    const status=row.querySelector('select[name$="[status]"]'),previous=row.querySelector('.draft-audio-approval-previous'),checks=[...row.querySelectorAll('.draft-audio-checks select')];
    const result=versionApprovalTransition(e.target.checked,status.value,previous.value,checks.map(field=>field.value));
    if(e.target.checked)archiveOtherAudioVersions(row);
     previous.value=result.previous;
    checks.forEach((field,i)=>{field.value=result.checks[i];field.dataset.status=field.value;decorateStatus(field);});
    status.value=result.status;status.dataset.status=status.value;decorateStatus(status);status.dispatchEvent(new Event('change',{bubbles:true}));
   }
   if(e.target.matches('select[name$="[status]"]')&&['done','validated'].includes(e.target.value))archiveOtherAudioVersions(row);
   if(e.target.matches('.draft-audio-version-check,select[name$="[status]"],.media-id'))refreshAudioRoleGroups();
  });
  audio.querySelectorAll('.draft-audio-add-role').forEach(button=>button.addEventListener('click',()=>{
   const row=appendAudioVersion(button.dataset.role);row.querySelector('.cel-media')?.click();
  }));
  audio.addEventListener('change',e=>{
   if(!e.target.matches('select[name$="[role]"]'))return;
   const row=e.target.closest('.draft-audio-compact'),group=audio.querySelector('[data-audio-role="'+e.target.value+'"] .draft-audio-role-rows');
   if(row&&group&&row.parentNode!==group)group.append(row);refreshAudioRoleGroups();
  });
  new MutationObserver(records=>{if(records.some(record=>[...record.addedNodes,...record.removedNodes].some(node=>node.nodeType===1&&node.matches('.draft-audio-compact'))))refreshAudioRoleGroups();}).observe(audio,{childList:true,subtree:true});refreshAudioRoleGroups();
 }
 document.getElementById('cel-add-audio')?.addEventListener('click',()=>{const row=appendAudioVersion();row.querySelector('.cel-media')?.click();});
 root.addEventListener('click',e=>{
  const button=e.target.closest('.draft-audio-new-version');if(!button)return;
  const source=button.closest('.draft-audio-compact'),role=source.querySelector('select[name$="[role]"]').value;const settings=source.querySelector('.draft-audio-edit');if(settings.open)settings.close();
  const count=[...audio.querySelectorAll('.draft-audio-compact')].filter(row=>row.querySelector('select[name$="[role]"]').value===role).length;
  const title=role==='full'?'Narration audio':role==='summary'?'Résumé audio':'Audio';
  const row=appendAudioVersion(role,title+' — V'+(count+1));row.querySelector('.cel-media').click();
 });
 document.getElementById('cel-add-page')?.addEventListener('mousedown',e=>e.preventDefault());
 document.getElementById('cel-add-page')?.addEventListener('click',()=>{let n=next++;let editor=ed();let area=document.getElementById('cel_draft_book');let selected=editor&&!editor.isHidden()?editor.selection.getContent({format:'text'}):area.value.substring(area.selectionStart,area.selectionEnd);let row=add(pages,'<div class="page-row"><strong>Nouvelle section</strong> <select class="page-layout" name="pages['+n+'][layout]"><option value="single">Page simple</option><option value="double">Double page</option></select><textarea class="page-text" name="pages['+n+'][text]" placeholder="Passage du texte"></textarea><input type="hidden" class="media-id" name="pages['+n+'][image]"><button type="button" class="button cel-media" data-kind="image">Associer une illustration</button><textarea name="pages['+n+'][note]" placeholder="Consignes illustration"></textarea><div class="spread single"><div class="page-preview"></div><div class="media-preview">Illustration à ajouter</div></div><button type="button" class="button cel-remove">Retirer</button> <button type="button" class="button cel-up">↑</button> <button type="button" class="button cel-down">↓</button></div>');row.querySelector('.page-text').value=selected;row.querySelector('.page-preview').textContent=selected;});
 document.getElementById('cel-copy-script')?.addEventListener('click',async e=>{let editor=window.tinymce&&tinymce.get('cel_draft_audio');let val=editor&&!editor.isHidden()?editor.getContent({format:'text'}):document.getElementById('cel_draft_audio').value;try{await navigator.clipboard.writeText(val);e.target.textContent='Copié !'}catch(err){alert('Copie indisponible : sélectionne le texte manuellement.')}});
 root.addEventListener('click',e=>{let b=e.target.closest('button');if(!b)return;let row=b.closest('.page-row');if(!row)return;
 if(b.classList.contains('cel-remove')){row.remove();return}
 if(b.classList.contains('cel-up')&&row.previousElementSibling)row.parentNode.insertBefore(row,row.previousElementSibling);
 if(b.classList.contains('cel-down')&&row.nextElementSibling)row.parentNode.insertBefore(row.nextElementSibling,row);
 if(b.classList.contains('cel-media')){if(!window.wp?.media)return;let kind=b.dataset.kind;if(kind==='audio'){const settings=row.querySelector('.draft-audio-edit');if(settings?.open)settings.close();}let slot=b.closest('.draft-media-slot')||row;let f=wp.media({title:'Choisir — '+(kind==='audio'?'Fichier audio':slot.querySelector('input[name$="[reference]"]')?'Croquis / référence':slot.querySelector('input[name$="[line]"]')?'Tracé noir':slot.querySelector('input[name$="[image]"]')?'Illustration':slot.querySelector('strong,label')?.textContent?.trim()||'Fichier') ,library:{type:kind},multiple:false});f.on('select',()=>{let a=f.state().get('selection').first().toJSON();slot.querySelector('.media-id').value=a.id;let preview=slot.querySelector('.media-preview');if(preview){let img=document.createElement('img');img.src=a.url;preview.replaceChildren(img)}let name=row.querySelector('.media-name');if(name)name.textContent=a.title;if(row.matches('.draft-illustration-compact'))updateIllustrationSummary(row);if(row.matches('.draft-activity-compact'))updateActivitySummary(row);if(kind==='image'&&slot.querySelector('input[name$="[reference]"]')){const link=slot.parentElement.querySelector('.draft-reference-download');if(link){link.href=a.url;link.hidden=false;}}if(kind==='audio'){const date=a.date?new Date(a.date):null;applyAudioExportInfo(row,a.celestinExport||{internal:false,title:a.title||a.filename,version:'',date:date&&!Number.isNaN(date.getTime())?date.toLocaleString('fr-FR'):'',timestamp:date&&!Number.isNaN(date.getTime())?Math.floor(date.getTime()/1000):0});const link=row.querySelector('.draft-audio-download'),player=row.querySelector('.draft-file-player');if(link){link.href=a.url;link.hidden=false;}if(player){player.pause();player.src=a.url;player.hidden=false;}b.classList.remove('cel-media');b.classList.add('draft-audio-new-version');b.textContent='+ Ajouter une nouvelle version audio';slot.querySelector('.media-id').dispatchEvent(new Event('change',{bubbles:true}));}});f.open();}
 });
 root.addEventListener('input',e=>{let row=e.target.closest('.page-row');if(!row)return;if(e.target.matches('.page-text'))row.querySelector('.page-preview').textContent=e.target.value;if(e.target.matches('.page-layout'))row.querySelector('.spread').classList.toggle('single',e.target.value==='single');});
 function activityProgressFromChains(chains,coverReady,coverPlanned=true){
  const states=chains.flat(),total=states.length+(coverPlanned?1:0),done=states.filter(state=>state==='validated').length+(coverPlanned&&coverReady?1:0);
  return {pct:total?(done===total?100:Math.min(99,Math.round(100*done/total))):0,created:(coverPlanned&&coverReady?1:0)+chains.filter(chain=>chain.length&&chain.every(state=>state==='validated')).length,count:chains.length+(coverPlanned?1:0)};
 }
 function arrangeActivityDrawings(progress){
  const list=progress?.querySelector('.draft-activity-drawing-list');if(!list)return;
  const blocks=[...list.children].filter(block=>block.matches('.draft-activity-drawing'));
  for(const block of blocks){
   const fields=[...block.querySelectorAll('.draft-workflow-row select')];
   const complete=fields.length>0&&fields.every(field=>field.value==='validated');
   const previous=block.dataset.activityComplete;
   block.dataset.activityComplete=String(complete);
   if(previous!==String(complete))block.dataset.activityCollapsed=String(complete);
   const heading=block.querySelector('.draft-activity-drawing-heading');if(!heading)continue;
   let toggle=heading.querySelector('.draft-activity-fold-toggle');
   if(!toggle){
    toggle=document.createElement('button');toggle.type='button';toggle.className='button draft-activity-fold-toggle';
    const icon=document.createElement('span');icon.className='dashicons';icon.setAttribute('aria-hidden','true');toggle.append(icon);heading.append(toggle);
    toggle.addEventListener('click',()=>{block.dataset.activityCollapsed=String(block.dataset.activityCollapsed!=='true');refreshToggle();});
   }
   function refreshToggle(){
    const collapsed=block.dataset.activityCollapsed==='true';
    toggle.hidden=block.dataset.activityComplete!=='true';toggle.setAttribute('aria-expanded',String(!collapsed));
    const label=collapsed?'Déplier les étapes':'Replier les étapes';toggle.setAttribute('aria-label',label);toggle.title=label;
    toggle.firstElementChild.className='dashicons dashicons-arrow-'+(collapsed?'down':'up')+'-alt2';
   }
   refreshToggle();
  }
  const ordered=[...blocks.filter(block=>block.dataset.activityComplete!=='true'),...blocks.filter(block=>block.dataset.activityComplete==='true')];
  ordered.forEach((block,index)=>{if(list.children[index]!==block)list.insertBefore(block,list.children[index]||null);});
 }
 function refreshActivityProgressIcon(){
  const icon=root.querySelector('.draft-story-top-progress .draft-format-icon[data-format="activities"]'),progress=root.querySelector('#cel-activity-progress-fields');
  if(!progress)return;
  arrangeActivityDrawings(progress);
  if(!icon)return;
  const shared=JSON.parse(progress.dataset.sharedChains||'[]');const extra=[...progress.querySelectorAll('.draft-activity-drawing')].map(group=>[...group.querySelectorAll('.draft-workflow-row select')].map(field=>field.value));const chains=[...shared.map(x=>Object.values(x)),...extra];
  const {pct,created,count}=activityProgressFromChains(chains,false,false);
  let estimate=root.querySelector('[data-activity-estimate]');if(!estimate){estimate=document.createElement('div');estimate.className='cel-estimate';estimate.dataset.activityEstimate='1';estimate.setAttribute('aria-label','Estimation des activités issues du livre');const layout=progress.closest('.draft-shared-activities-layout');layout?.before(estimate);}window.CelProjectEstimate?.update(estimate,[...JSON.parse(progress.dataset.optionalChains||'[]').flatMap(x=>Object.entries(x).map(([key,state])=>({key,state,shared:key!=='coloring',optional:true})))]);window.CelProjectEstimate?.update(root.querySelector('[data-extra-activity-estimate]'),[...progress.querySelectorAll('.draft-activity-drawing')].flatMap(group=>{const fields=[...group.querySelectorAll('.draft-workflow-row select')],keys=fields.map(f=>f.closest('[data-key]').dataset.key.split('/').pop());if(keys.includes('line'))return fields.map((f,i)=>({key:keys[i],state:f.value}));const type=(group.querySelector('.draft-activity-drawing-heading strong')?.textContent||'').split('(').pop().toLowerCase();const key=/manuel|éducati|bricolage|cuisine/.test(type)?'activity_manual':/complexe/.test(type)?'game_complex':'game_simple';return fields.map(f=>({key,state:f.value,weight:1/Math.max(1,fields.length)}));}));
  icon.querySelector('small').textContent=pct+'%';icon.querySelector('.draft-activity-icon-count').textContent=created+' / '+count;
  icon.title='Activités : '+pct+' % · '+created+' / '+count+' activités créées';icon.setAttribute('aria-label',icon.title);
 }
 function refreshPublication(){
  if(!root.querySelector('[name="audio_publication_present"]'))return;
  const workspace=activeCoverRow();
  const cover=Number(workspace?.querySelector('input[name$="[image]"]')?.value)||0,coloring=Number(workspace?.querySelector('input[name$="[coloring_image]"]')?.value)||0;
  function syncCoverActivityFile(field,previewSelector,stateSelector,available,alt,empty){
   const preview=root.querySelector(previewSelector),state=root.querySelector(stateSelector);
   if(state){state.textContent=available?'✓ Récupéré automatiquement':'✕ '+empty;state.classList.toggle('draft-pub-missing',!available);}
   if(!preview)return;
   const source=workspace?.querySelector('input[name$="['+field+']"]')?.closest('.draft-media-slot')?.querySelector('.media-preview img');
   const src=available?source?.getAttribute('src')||'':'';
   if(preview.dataset.src!==src||!preview.childNodes.length){
    preview.dataset.src=src;preview.replaceChildren();
    if(src){const img=document.createElement('img');img.src=src;img.alt=alt;preview.append(img);}
    else preview.textContent=available?'Fichier disponible':'Aucun fichier sélectionné';
   }
  }
  syncCoverActivityFile('coloring_image','.draft-pub-coloring-preview','.draft-pub-coloring-state',coloring,'Tracé noir de la pochette','Tracé noir à importer');
  syncCoverActivityFile('image','.draft-pub-colored-preview','.draft-pub-colored-state',cover,'Illustration finale en couleurs','Illustration finale à importer');
  const coverState=root.querySelector('.draft-pub-cover-state');if(coverState){coverState.textContent=cover?'✓ Illustration finale disponible':'✕ Illustration manquante';coverState.classList.toggle('draft-pub-missing',!cover);}
  const summaryPreview=root.querySelector('.draft-pub-summary-preview');if(summaryPreview){summaryPreview.value=root.querySelector('#draft-common-summary')?.value||'';summaryPreview.placeholder='✕ Résumé manquant';summaryPreview.classList.toggle('draft-pub-missing',!summaryPreview.value.trim());}
  const titlePreview=root.querySelector('.draft-pub-title-preview');if(titlePreview){titlePreview.value=root.querySelector('#cel-draft-title')?.value||'';titlePreview.placeholder='✕ Titre manquant';titlePreview.classList.toggle('draft-pub-missing',!titlePreview.value.trim());}
  const chips=root.querySelector('.draft-pub-tax-chips'),source=root.querySelector('.draft-writing-tags');
  if(chips&&source&&source.children.length){const html=source.innerHTML;if(chips.innerHTML!==html)chips.innerHTML=html;}
  const results={};
  root.querySelectorAll('.draft-pub-audio-item').forEach(item=>{
   const role=item.dataset.role;
   const files=[...root.querySelectorAll('.draft-audio-compact')].filter(row=>row.querySelector('select[name$="[role]"]')?.value===role&&['validated','done'].includes(row.querySelector('select[name$="[status]"]')?.value)&&Number(row.querySelector('.media-id')?.value)>0&&row.querySelector('.draft-file-player')?.getAttribute('src'));
   const file=files[files.length-1],url=file?.querySelector('.draft-file-player')?.getAttribute('src')||'';
   let filename='Aucune version validée';
   if(url){try{filename=decodeURIComponent(new URL(url,window.location.href).pathname.split('/').pop())||'Fichier audio';}catch(e){filename=file.querySelector('.media-name')?.textContent||'Fichier audio';}}
   const name=item.querySelector('.draft-pub-audio-filename');name.textContent=url?filename:'✕ '+filename;name.classList.toggle('draft-pub-missing',!url);
   item.querySelector('.draft-pub-audio-valid').hidden=!url;
   const player=item.querySelector('.draft-pub-audio-player');
   if((player.getAttribute('src')||'')!==url){player.pause();if(url)player.setAttribute('src',url);else player.removeAttribute('src');player.load();}
   player.hidden=!url;results[role]=!!url;
  });
  const steps=[...root.querySelectorAll('#cel-audio-progress-fields select.draft-workflow-state,#cel-audio-progress-fields select.draft-cover-substate')].filter(field=>!field.closest('.draft-cover-task-heading,.draft-activity-drawing'));
  const completed=steps.every(field=>field.value==='validated');
  const checks=[['Étapes de production et dessin validées',completed],['Résumé écrit renseigné',!!root.querySelector('#draft-common-summary')?.value.trim()],['Narration validée',results.full],['Teaser validé',results.summary],['Version de la pochette validée',!!root.querySelector('[name="audio_cover_approved"]')?.value&&!!cover],['Coloriage obligatoire prêt',!!cover&&!!coloring]];
  const checklist=root.querySelector('.draft-pub-checklist');
  if(checklist){const signature=JSON.stringify(checks);if(checklist.dataset.signature!==signature){checklist.dataset.signature=signature;checklist.replaceChildren();checks.forEach(([label,ok])=>{const line=document.createElement('div');line.className='draft-pub-check';line.dataset.ready=String(!!ok);line.textContent=(ok?'✓ ':'✕ ')+label;checklist.append(line);});}}
  const review=root.querySelector('[name="audio_publish_information_review"]');
  const reviewApproved=review?.value==='approved';
  if(review)review.closest('.draft-pub-information-review').dataset.ready=String(reviewApproved);
  const meter=root.querySelector('.draft-pub-progress span');if(meter)meter.style.width=Math.round(100*(checks.filter(check=>!!check[1]).length+Number(reviewApproved))/(checks.length+1))+'%';
  const mode=root.querySelector('[name="audio_publish_mode"]');const date=root.querySelector('.draft-pub-date');if(date)date.hidden=mode?.value!=='schedule';
  const publish=root.querySelector('button[value="publish_audio"]');if(publish){publish.disabled=!reviewApproved||!checks.every(check=>!!check[1]);if(mode?.tagName==='SELECT')publish.textContent=mode.value==='schedule'?'Programmer la publication':'Publier sur le site';}
  refreshActivityProgressIcon();
 }
 function renderPublicationChanges(changes){
  const box=root.querySelector('.draft-pub-changes'),status=root.querySelector('.draft-pub-status');if(!box||status?.dataset.status!=='publish')return;
  box.replaceChildren();status.dataset.changed=String(changes.length>0);status.textContent=changes.length?'Publié · Mise à jour nécessaire':'Publié · À jour';
  if(!changes.length){box.dataset.changed='false';return;}
  box.dataset.changed='true';const title=document.createElement('strong');title.textContent='Modifications non visibles sur le site';box.append(title);
  const list=document.createElement('ul');changes.forEach(change=>{const li=document.createElement('li');li.textContent=change;list.append(li);});box.append(list);
 }
 const initialPublicationChanges=root.querySelector('.draft-pub-initial-changes');if(initialPublicationChanges){try{renderPublicationChanges(JSON.parse(initialPublicationChanges.value));}catch(e){}}
 function refreshExistingActivities(){
  const panel=root.querySelector('.draft-existing-activities');if(!panel)return;
  const filter=panel.querySelector('[data-activity-filter][aria-pressed="true"]')?.dataset.activityFilter||'all';
  const term=(panel.querySelector('.draft-pub-search')?.value||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase('fr').trim();
  let selected=0,visible=0;
  panel.querySelectorAll('.draft-existing-activity').forEach(row=>{
   const linked=row.querySelector('input[type="checkbox"]').checked;row.dataset.linked=String(linked);if(linked)selected++;
   row.querySelector('.draft-existing-select-text').textContent=linked?'Associée':'Associer';
   const match=row.querySelector('.draft-existing-copy').textContent.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase('fr').includes(term);
   row.hidden=!match||(filter==='linked'&&!linked);
   if(!row.hidden){visible++;if(term||filter==='linked')row.closest('.draft-existing-private')?.setAttribute('open','');}
  });
  panel.querySelector('.draft-existing-count').textContent=selected+' associée'+(selected>1?'s':'');
  panel.querySelector('.draft-existing-empty').hidden=visible!==0;
 }
 root.addEventListener('click',e=>{const b=e.target.closest('[data-activity-filter]');if(!b)return;const panel=b.closest('.draft-existing-activities');panel.querySelectorAll('[data-activity-filter]').forEach(x=>x.setAttribute('aria-pressed',String(x===b)));refreshExistingActivities();});
 root.addEventListener('change',e=>{if(e.target.closest('.draft-existing-activities'))refreshExistingActivities();});
 root.addEventListener('input',e=>{if(e.target.matches('.draft-existing-activities .draft-pub-search'))refreshExistingActivities();});
 const existingDialog=root.querySelector('.draft-existing-dialog'),linkedValues=root.querySelector('.draft-linked-activity-values'),linkedList=root.querySelector('.draft-linked-activity-list');
 function selectedActivityIds(){return new Set([...linkedValues?.querySelectorAll('input')||[]].map(el=>el.value));}
 function renderLinkedActivities(){
  if(!existingDialog||!linkedList)return;
  const ids=selectedActivityIds();linkedList.replaceChildren();const workflow=root.querySelector('#cel-activity-progress-fields .draft-activity-drawing-list');if(workflow)workflow.querySelectorAll('.draft-associated-workflow').forEach(block=>block.remove());
  existingDialog.querySelectorAll('.draft-existing-activity').forEach(source=>{
   const id=source.querySelector('.draft-existing-choice').value;if(!ids.has(id))return;
   const card=document.createElement('div');card.className='draft-existing-activity draft-linked-activity';card.dataset.linked='true';
   card.append(source.querySelector('.draft-existing-thumb').cloneNode(true),source.querySelector('.draft-existing-copy').cloneNode(true));const edit=document.createElement('a');edit.className='button draft-activity-editor-open';edit.href=source.dataset.activityUrl;edit.textContent='Ouvrir';card.append(edit);
   let publishButton=null;
   if(source.dataset.activityPublish==='true'&&/^\d+$/.test(id)){
    publishButton=document.createElement('button');publishButton.type='submit';publishButton.name='operation';publishButton.value='publish_associated_'+id;publishButton.className='button button-primary draft-linked-publish';publishButton.textContent='Publier';publishButton.hidden=source.dataset.activityReady!=='true';card.append(publishButton);
   }
   if(workflow){
    const block=document.createElement('div');block.className='draft-associated-workflow draft-activity-drawing';block.dataset.associatedId=id;
    const heading=document.createElement('div');heading.className='draft-activity-drawing-heading';const title=document.createElement('strong');title.textContent=source.querySelector('strong').textContent;
    const count=document.createElement('small');count.className='draft-activity-drawing-count';const percent=document.createElement('strong');percent.className='draft-activity-drawing-percent';heading.append(title,count,percent);block.append(heading);
    const steps=JSON.parse(source.dataset.activitySteps||'[]');
    const options={todo:'À faire',working:'En cours',review:'À valider',correction:'À corriger',validated:'Validé',paused:'En pause'};
    function updateBlock(){
     let unlocked=true;const rows=[...block.querySelectorAll('.draft-associated-step')];
     rows.forEach(row=>{const select=row.querySelector('select');row.dataset.state=select.value;select.dataset.status=select.value;row.dataset.future=String(!unlocked&&select.value!=='validated');if(select.value!=='validated')unlocked=false;});
     const done=rows.filter(row=>row.dataset.state==='validated').length,pct=rows.length?Math.round(done*100/rows.length):0;
     count.textContent=done+' / '+rows.length+' étapes';percent.textContent=pct+'%';
     if(publishButton){const ready=pct===100&&source.dataset.activityFiles==='true'&&(source.dataset.activityReady==='true'||steps.some(step=>step.dirty));publishButton.hidden=!ready;}
     for(const copy of [source.querySelector('.draft-existing-copy small'),card.querySelector('.draft-existing-copy small')])if(copy)copy.textContent=copy.textContent.replace(/\d+ \/ \d+ étapes · \d+%$/,done+' / '+rows.length+' étapes · '+pct+'%');
     refreshActivityProgressIcon();
    }
    steps.forEach(step=>{
     const row=document.createElement('label');row.className='draft-workflow-row draft-associated-step';row.dataset.key='associated-'+id+'/'+step.key;row.dataset.label=step.label;
     const label=document.createElement('span');label.textContent=step.label;const select=document.createElement('select');select.className='draft-editorial-status draft-associated-status';select.setAttribute('aria-label',step.label);select.disabled=!step.editable||!/^\d+$/.test(id);
     Object.entries(options).forEach(([value,text])=>{const option=document.createElement('option');option.value=value;option.textContent=text;select.append(option);});
     select.value=step.state;const fieldName='associated_activity_workflow['+id+']['+step.key+']';if(step.dirty&&!select.disabled)select.name=fieldName;
     select.addEventListener('change',()=>{step.state=select.value;step.dirty=true;select.name=fieldName;if(select.value==='todo'){const index=steps.indexOf(step);const fields=[...block.querySelectorAll('.draft-associated-step select')];steps.slice(index+1).forEach((next,i)=>{const field=fields[index+1+i];if(field&&!field.disabled){next.state='todo';next.dirty=true;field.value='todo';field.name='associated_activity_workflow['+id+']['+next.key+']';}});}source.dataset.activitySteps=JSON.stringify(steps);updateBlock();});
     decorateStatus(select);row.append(label,select);block.append(row);
    });
    workflow.append(block);updateBlock();
   }
   const remove=document.createElement('button');remove.type='button';remove.className='button draft-linked-remove';remove.title='Dissocier cette activité';remove.setAttribute('aria-label','Dissocier '+source.querySelector('strong').textContent);remove.dataset.removeActivity=id;remove.textContent='Dissocier';card.append(remove);linkedList.append(card);
  });
 }
 function commitLinkedActivities(ids){
  if(!linkedValues)return;linkedValues.replaceChildren();
  for(const id of ids){const input=document.createElement('input');input.type='hidden';input.name='audio_publish_activities[]';input.value=id;linkedValues.append(input);}
  renderLinkedActivities();refreshActivityProgressIcon();linkedValues.dispatchEvent(new Event('change',{bubbles:true}));
 }
 if(existingDialog){
  root.querySelector('.draft-existing-open')?.addEventListener('click',()=>{
   const ids=selectedActivityIds();existingDialog.querySelectorAll('.draft-existing-choice').forEach(input=>input.checked=ids.has(input.value));
   existingDialog.querySelector('.draft-pub-search').value='';
   existingDialog.querySelectorAll('[data-activity-filter]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.activityFilter==='all')));
   refreshExistingActivities();if(!existingDialog.open)existingDialog.showModal();existingDialog.querySelector('.draft-pub-search').focus();
  });
  existingDialog.querySelectorAll('.draft-existing-cancel').forEach(button=>button.addEventListener('click',()=>existingDialog.close()));
  existingDialog.querySelector('.draft-existing-confirm').addEventListener('click',()=>{
   commitLinkedActivities(new Set([...existingDialog.querySelectorAll('.draft-existing-choice:checked')].map(input=>input.value)));existingDialog.close();
  });
  linkedList?.addEventListener('click',e=>{const b=e.target.closest('[data-remove-activity]');if(!b||!window.confirm('Dissocier cette activité de l’histoire ? Elle reste disponible dans Mes activités.'))return;const ids=selectedActivityIds();ids.delete(b.dataset.removeActivity);commitLinkedActivities(ids);});
  renderLinkedActivities();refreshActivityProgressIcon();
 }
 refreshExistingActivities();
 root.addEventListener('play',e=>{if(e.target.matches?.('.draft-pub-audio-player'))root.querySelectorAll('audio').forEach(player=>{if(player!==e.target)player.pause();});},true);
 root.addEventListener('click',e=>{
  const button=e.target.closest('.draft-pub-text-open,.draft-pub-text-close');if(!button)return;
  const dialog=root.querySelector('.draft-pub-text-dialog');if(!dialog)return;
  if(button.matches('.draft-pub-text-close')){dialog.close();return;}
  dialog.querySelector('.draft-pub-text-story').textContent=root.querySelector('#cel-draft-title')?.value.trim()||'Sans titre';
  if(!dialog.open)dialog.showModal();
 });
 root.addEventListener('click',e=>{
  const button=e.target.closest('.draft-pub-coloring-open,.draft-pub-coloring-close');if(!button)return;
  const dialog=root.querySelector('.draft-pub-coloring-dialog');if(!dialog)return;
  if(button.matches('.draft-pub-coloring-close')){dialog.close();return;}
  refreshPublication();if(!dialog.open)dialog.showModal();
 });
 const publicationActivities=root.querySelector('.draft-pub-activities-dialog');
 if(publicationActivities){
  const rows=[...publicationActivities.querySelectorAll('.draft-pub-activity-option')],choices=[...publicationActivities.querySelectorAll('input[type="checkbox"]')],search=publicationActivities.querySelector('.draft-pub-activities-search'),filter=publicationActivities.querySelector('.draft-pub-activities-filter'),summary=root.querySelector('.draft-pub-activities-summary');let previous=[];
  const normalize=v=>v.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase('fr');
  function renderSelection(){const selected=rows.filter(row=>row.dataset.state==='published'||row.querySelector('input:checked'));summary.replaceChildren();const count=document.createElement('small');count.textContent=selected.length+' activité(s) associée(s) · '+rows.filter(row=>row.dataset.state==='pending').length+' en préparation';summary.append(count);selected.slice(0,5).forEach(row=>{const line=document.createElement('div');line.className='draft-pub-content-item';const copy=row.querySelector('.draft-pub-content-copy');if(copy)line.append(copy.cloneNode(true));summary.append(line);});if(selected.length>5){const more=document.createElement('small');more.textContent='+'+(selected.length-5)+' autres activités — voir la sélection';summary.append(more);}}
  function filterSelection(){let visible=0;rows.forEach(row=>{row.hidden=!!(search.value&&!normalize(row.textContent).includes(normalize(search.value)))||!!(filter.value&&row.dataset.state!==filter.value);if(!row.hidden)visible++;});publicationActivities.querySelector('.draft-pub-activities-empty').hidden=visible>0||rows.length===0;}
  function cancelSelection(){choices.forEach((c,i)=>c.checked=previous[i]);publicationActivities.close();}
  root.querySelector('.draft-pub-activities-open')?.addEventListener('click',()=>{previous=choices.map(c=>c.checked);search.value='';filter.value='';filterSelection();publicationActivities.showModal();search.focus();});
  search.addEventListener('input',filterSelection);filter.addEventListener('change',filterSelection);
  publicationActivities.querySelectorAll('.draft-pub-activities-cancel').forEach(b=>b.addEventListener('click',cancelSelection));publicationActivities.addEventListener('cancel',e=>{e.preventDefault();cancelSelection();});
  publicationActivities.querySelector('.draft-pub-activities-confirm').addEventListener('click',()=>{publicationActivities.close();renderSelection();});
  renderSelection();
 }
 root.addEventListener('cel-publication-refresh',refreshPublication);
 root.addEventListener('change',()=>refreshPublication());
 root.addEventListener('input',e=>{if(e.target.matches('.draft-pub-search')&&!e.target.closest('.draft-existing-activities')){const term=e.target.value.toLocaleLowerCase('fr');e.target.closest('.draft-pub-picker').querySelectorAll('.draft-pub-pick').forEach(label=>label.hidden=!label.textContent.toLocaleLowerCase('fr').includes(term));}else if(e.target.matches('#cel-draft-title,#draft-common-summary,.draft-audio-note'))refreshPublication();});
 root.addEventListener('click',e=>{const button=e.target.closest('[data-pub-section]');if(button)root.querySelector('.draft-subtab[data-section="'+button.dataset.pubSection+'"]')?.click();});
 refreshPublication();
 const autoForm=root.querySelector('.draft-panel>form'),autoIndicator=root.querySelector('.draft-autosave-indicator');
 if(autoForm&&autoIndicator){
  let saved=null,observed=null,changedAt=0,inFlight=null,leaving=false,nativeSubmit=false,lastError=0;
  const endpoint=autoForm.dataset.autosaveUrl||window.ajaxurl||'admin-ajax.php';
  const idField=autoForm.querySelector('[name="id"]');
  function snapshot(){
   if(window.tinymce){const marker=autoForm.querySelector('.cel-wordcount');const ed=marker&&tinymce.get(marker.dataset.editor);if(ed&&!ed.isHidden()&&ed.initialized)ed.save();}
   const payload=new URLSearchParams(new FormData(autoForm));
   payload.set('action','cel_draft_autosave');payload.set('operation','save');
   payload.delete('_wp_http_referer');payload.set('autosave_complete','1');
   const stable=new URLSearchParams(payload);
   ['_wpnonce','id','draft_subsection','action','operation','autosave_complete','draft_creation_token','audio_cover_creation_token'].forEach(k=>stable.delete(k));
   return {payload,key:stable.toString()};
  }
  function show(state,message){
   autoIndicator.dataset.state=state;autoIndicator.textContent=message;
   root.querySelectorAll('dialog[open] .draft-annotation-save-state,dialog[open] .draft-local-save-state').forEach(el=>{el.dataset.state=state;el.textContent=message;});
  }
  function syncLocalDialogStatus(){
   root.querySelectorAll('dialog[open]:not(.draft-activity-editor-dialog)').forEach(dialog=>{
    if(dialog.querySelector('.draft-annotation-save-state,.draft-local-save-state')||!dialog.querySelector('input[name],textarea[name],select[name]')||!autoForm.contains(dialog))return;
    const state=document.createElement('p');state.className='draft-local-save-state draft-annotation-save-state';state.setAttribute('role','status');state.dataset.state=autoIndicator.dataset.state||'';state.textContent=autoIndicator.textContent||'Enregistrement automatique actif';dialog.append(state);
   });
  }
  const blockingDialog=()=>!!root.querySelector('.draft-activity-editor-dialog[open]');
  root.addEventListener('cel:annotation-open',e=>{
   const state=e.target.querySelector('.draft-annotation-save-state');if(state){state.dataset.state=autoIndicator.dataset.state||'';state.textContent=autoIndicator.textContent||'Enregistrement automatique actif.';}
  });
  const closingAnnotations=new WeakSet();
  async function saveAnnotationAndClose(dialog){
   if(!dialog?.open||closingAnnotations.has(dialog))return;
   closingAnnotations.add(dialog);
   const buttons=[...dialog.querySelectorAll('.draft-file-dialog-close')];
   buttons.forEach(b=>b.disabled=true);
   try{
    show('saving','Enregistrement des annotations…');
    if(!await flushAll()){show('error','Annotations non enregistrées. Réessaie avant de fermer.');return;}
    show('saved','✓ Annotations enregistrées');
    dialog.close();
   }catch(error){show('error',error.message||'Annotations non enregistrées. Réessaie.');}
   finally{closingAnnotations.delete(dialog);buttons.forEach(b=>b.disabled=false);}
  }
  root.addEventListener('cel:annotation-save-close',e=>{void saveAnnotationAndClose(e.target.querySelector('.draft-annotation-dialog'));});
  root.addEventListener('cancel',e=>{if(e.target.matches?.('.draft-annotation-dialog')){e.preventDefault();void saveAnnotationAndClose(e.target);}},true);
  function observe(){
   if(leaving)return;
   syncLocalDialogStatus();
   const now=snapshot();
   if(saved===null){saved=now.key;observed=now.key;return;}
   if(now.key!==observed){observed=now.key;changedAt=Date.now();if(now.key!==saved&&!inFlight)show('pending','Modifications à enregistrer…');}
   if(now.key===saved&&!inFlight)return;
   if(!inFlight&&Date.now()-changedAt>=1200&&Date.now()-lastError>=8000&&!blockingDialog())void flush();
  }
  async function flush(manualVersion=false){
   if(inFlight){await inFlight;return flush(manualVersion);}
   const data=snapshot();if(saved===null)saved=data.key;
   if(!manualVersion&&data.key===saved&&idField?.value&&idField.value!=='0')return true;
   if(manualVersion)data.payload.set('manual_version','1');
   show('saving','Enregistrement…');
   inFlight=(async()=>{
    try{
     const response=await fetch(endpoint,{method:'POST',credentials:'same-origin',cache:'no-store',body:data.payload});
     const result=await response.json();if(!response.ok||!result.success)throw Error(result?.data?.message||'Enregistrement impossible.');
     if(idField&&(!idField.value||idField.value==='0')){idField.value=String(result.data.id);if(result.data.url)history.replaceState(null,'',result.data.url);root.querySelectorAll('.draft-main-nav a[data-story-tab]').forEach(link=>{const url=new URL(link.href,location.href);url.searchParams.set('id',idField.value);link.href=url.href;});}
     saved=data.key;lastError=0;
     const latest=snapshot();
     if(latest.key===saved){
      const icons=root.querySelector('.draft-story-top-progress .draft-format-icons');
      if(icons&&result.data.icons){const template=document.createElement('template');template.innerHTML=result.data.icons.trim();if(template.content.firstElementChild)icons.replaceWith(template.content.firstElementChild);}
      if(Array.isArray(result.data.publication_changes))renderPublicationChanges(result.data.publication_changes);
      show('saved','✓ Enregistré à '+new Date().toLocaleTimeString('fr-FR',{hour:'2-digit',minute:'2-digit'}));
     }else show('pending','Modifications à enregistrer…');
     return result.data;
    }catch(error){lastError=Date.now();show('error',error.message||'Non enregistré · réessai automatique');return false;}
   })();
   try{return await inFlight;}finally{inFlight=null;}
  }
  async function flushAll(){for(let i=0;i<8;i++){if(!(await flush()))return false;if(snapshot().key===saved)return true;}return false;}
  autoForm.celReviewFlush=flushAll;
  autoForm.celReviewVersion=async()=>{if(!await flushAll())return false;return !!(await flush(true));};
  root.addEventListener('click',async e=>{
   const button=e.target.closest('.draft-owned-detach');if(!button)return;
   if(!window.confirm('Dissocier cette activité ? Elle sera conservée dans Mes activités avec ses fichiers et son avancement.'))return;
   button.disabled=true;try{if(!await flushAll())return;const form=document.createElement('form');form.method='post';form.action=autoForm.action;Object.entries({action:'cel_workshop_remove',kind:'owned',item:button.dataset.item,key:button.dataset.key,operation:'detach',_wpnonce:button.dataset.nonce}).forEach(([name,value])=>{const input=document.createElement('input');input.type='hidden';input.name=name;input.value=value;form.append(input);});document.body.append(form);leaving=true;form.submit();}finally{button.disabled=false;}
  });
  const activityDialog=root.querySelector('.draft-activity-editor-dialog');
  if(activityDialog){
   const frame=activityDialog.querySelector('iframe'),closeButtons=[...activityDialog.querySelectorAll('.draft-activity-editor-close')];let opening=false,closing=false,loaded=false;
   root.addEventListener('click',async e=>{
    const link=e.target.closest('a.draft-activity-editor-open');if(!link||e.button!==0||e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;
    e.preventDefault();e.stopImmediatePropagation();if(opening||activityDialog.open)return;opening=true;
    try{if(!await flushAll())return;const url=new URL(link.href,location.href);url.searchParams.set('activity_modal','1');loaded=false;closeButtons.forEach(b=>b.disabled=true);activityDialog.querySelector('h3').textContent=link.dataset.create==='true'?'Nouvelle activité':'Fiche activité';frame.src=url.href;activityDialog.showModal();}finally{opening=false;}
   },true);
   frame.addEventListener('load',()=>{if(!activityDialog.open||frame.getAttribute('src')==='about:blank')return;loaded=true;closeButtons.forEach(b=>b.disabled=false);});
   async function closeActivity(){if(closing||!loaded)return;closing=true;closeButtons.forEach(b=>b.disabled=true);try{const check=frame.contentWindow?.celestinCloseActivity;if(typeof check==='function'&&!await check())return;if(typeof check!=='function'&&!window.confirm('Fermer la fiche activité ?'))return;activityDialog.close();frame.src='about:blank';try{sessionStorage.setItem('celestin-activity-return-scroll',String(window.scrollY));}catch(e){}window.location.reload();}finally{closing=false;closeButtons.forEach(b=>b.disabled=false);}}
   closeButtons.forEach(b=>b.addEventListener('click',closeActivity));activityDialog.addEventListener('cancel',e=>{e.preventDefault();void closeActivity();});
   try{const pos=sessionStorage.getItem('celestin-activity-return-scroll');if(pos!==null){sessionStorage.removeItem('celestin-activity-return-scroll');requestAnimationFrame(()=>window.scrollTo(0,Number(pos)));}}catch(e){}
  }
  // Establish the baseline after initial synchronous editor/workflow setup.
  const baseline=snapshot();saved=observed=baseline.key;
  const editorMarker=autoForm.querySelector('.cel-wordcount');
  const readyEditor=editorMarker&&window.tinymce&&tinymce.get(editorMarker.dataset.editor);
  if(readyEditor&&!readyEditor.initialized)readyEditor.on('init',()=>{if(!changedAt){const initial=snapshot();saved=observed=initial.key;}});
  setInterval(observe,500);
  autoForm.addEventListener('input',e=>{changedAt=Date.now();if(e.target.closest('.draft-annotation-dialog'))show('pending','Annotations à enregistrer…');});
  currentStoryInput?.addEventListener('input',()=>{changedAt=Date.now();});
  autoForm.addEventListener('change',()=>{changedAt=Date.now();if(!blockingDialog())setTimeout(observe,0);});
  autoForm.addEventListener('submit',async e=>{
   if(nativeSubmit||e.defaultPrevented)return;
   const submitter=e.submitter;
   e.preventDefault();if(leaving)return;
   if(['publish_audio','unpublish_audio'].includes(submitter?.value)&&!window.confirm(submitter.value==='publish_audio'?'Confirmer la mise en ligne ou la mise à jour de la mini-histoire ?':'Retirer cette mini-histoire du site ?'))return;
   if((submitter?.value?.startsWith('publish_activity_')||submitter?.value?.startsWith('publish_associated_'))&&!window.confirm('Publier ou mettre à jour uniquement cette activité ?'))return;
   leaving=true;
   if((submitter?.value||'save')==='save'){
    const result=await flush(true);
    leaving=false;
    if(result&&snapshot().key===saved)show('saved',result.version_created?'✓ Modifications enregistrées · Version créée':'✓ Modifications enregistrées');
    return;
   }
   if(!await flushAll()){leaving=false;return;}
   nativeSubmit=true;autoForm.requestSubmit(submitter||undefined);
  });
  root.addEventListener('click',async e=>{
   const link=e.target.closest('.draft-main-nav a,.draft-back,.draft-pub-card a.button,.draft-pub-cover-activity a');
   if(!link||e.defaultPrevented||e.button!==0||e.ctrlKey||e.metaKey||e.shiftKey||e.altKey||link.target==='_blank')return;
   const needsId=link.matches('[data-story-tab]')&&(!idField?.value||idField.value==='0');
   if(!needsId&&snapshot().key===saved&&!inFlight)return;
   e.preventDefault();if(leaving)return;leaving=true;
   if(await flushAll())window.location.assign(link.href);else leaving=false;
  });
  window.addEventListener('beforeunload',e=>{if(!nativeSubmit&&(snapshot().key!==saved||inFlight)){e.preventDefault();e.returnValue='';}});
 }
 });
 </script>
 <?php }
}
require_once __DIR__.'/audio-studio.php';
Celestin_Drafts::init();
