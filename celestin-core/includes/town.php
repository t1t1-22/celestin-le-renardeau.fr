<?php
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/town-vector.php';
final class Celestin_Town {
 static function init(){
  add_action('add_meta_boxes', [__CLASS__,'boxes']);
  add_action('save_post',[__CLASS__,'save'],30,2);
  add_action('admin_menu',[__CLASS__,'menu'],20);
  add_action('admin_enqueue_scripts',static function($hook){if(isset($_GET['page'])&&$_GET['page']==='cel-town')wp_enqueue_media();});
  add_action('admin_post_cel_town_settings',[__CLASS__,'save_settings']);
  add_action('wp_ajax_cel_town_settings',[__CLASS__,'save_settings']);
  add_action('wp_ajax_cel_character_album_save',[__CLASS__,'save_album_ajax']);
 }
 static function menu(){add_submenu_page('celestin-core','Fleuriville','Fleuriville','manage_options','cel-town',[__CLASS__,'settings']);}
 static function settings(){
  if(!current_user_can('manage_options'))return;
  $o=get_option('cel_town',[]);
  ?><div class="wrap cel-town-admin"><style>
  .cel-town-admin{color:#633619;max-width:1250px}.cel-town-admin h1{font-size:30px;font-weight:800;color:#633619}.cel-town-admin .town-panel{background:#fffdfa;border:1px solid #ead5bb;border-radius:16px;padding:24px;margin:16px 0}.cel-town-admin .town-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}.cel-town-admin label{font-weight:700;display:block;margin-bottom:10px}.cel-town-admin textarea,.cel-town-admin input{border:1px solid #dec3a7;border-radius:8px;padding:10px}.cel-town-admin .town-preview{width:100%;height:220px;object-fit:contain;background:#fff4e6;border-radius:10px;display:block;margin:10px 0}.cel-town-admin .town-preview[hidden]{display:none}.cel-town-admin .button-primary{background:#e98932;border-color:#d47b29;border-radius:20px;color:white;padding:4px 18px}.cel-town-admin .button{margin:5px 5px 5px 0}@media(max-width:780px){.cel-town-admin .town-grid{grid-template-columns:1fr}}
  </style><h1>Fleuriville</h1><p>Personnalise la présentation de la ville et son plan illustré.</p>
  <?php if(isset($_GET['updated'])): ?><div class="notice notice-success inline"><p>Modifications enregistrées.</p></div><?php endif; ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="cel_town_settings"><?php wp_nonce_field('cel_town_settings'); ?>
  <div class="town-panel"><h2>Bienvenue à Fleuriville</h2><label for="cel-town-intro">Texte de présentation</label><textarea id="cel-town-intro" name="intro" rows="5" class="large-text"><?php echo esc_textarea($o['intro']??''); ?></textarea></div>
  <div class="town-grid"><?php foreach(['hero'=>'Illustration panoramique de la ville','map'=>'Plan illustré de Fleuriville'] as $key=>$label): ?><div class="town-panel town-media"><h2><?php echo esc_html($label); ?></h2><img class="town-preview" alt="" src="<?php echo esc_url($o[$key]??''); ?>" <?php if(empty($o[$key]))echo 'hidden'; ?>><label for="cel-town-<?php echo esc_attr($key); ?>">Image</label><input id="cel-town-<?php echo esc_attr($key); ?>" type="url" name="<?php echo esc_attr($key); ?>" class="large-text" value="<?php echo esc_attr($o[$key]??''); ?>"><button type="button" class="button town-pick">Choisir une illustration</button><button type="button" class="button town-remove">Retirer</button></div><?php endforeach; ?></div>
  <div class="town-panel"><h2>Les lieux de Fleuriville</h2><p>Ajoute les lieux et positionne-les directement sur le plan depuis leurs fiches.</p><a class="button" href="<?php echo esc_url(admin_url('edit.php?post_type=cel_lieu')); ?>">Gérer les lieux</a><a class="button" href="<?php echo esc_url(admin_url('post-new.php?post_type=cel_lieu')); ?>">Ajouter un lieu</a></div><?php submit_button('Enregistrer les modifications'); ?></form></div>
  <script>document.addEventListener("DOMContentLoaded",()=>{document.querySelectorAll(".town-media").forEach(box=>{const input=box.querySelector("input"),img=box.querySelector("img");function sync(){img.src=input.value;img.hidden=!input.value}input.addEventListener("change",sync);box.querySelector(".town-remove").onclick=()=>{input.value="";sync()};box.querySelector(".town-pick").onclick=()=>{const picker=wp.media({title:"Choisir une illustration",library:{type:"image"},multiple:false});picker.on("select",()=>{input.value=picker.state().get("selection").first().toJSON().url;sync()});picker.open()}})});</script><?php
 }
 static function save_settings(){
  if(!current_user_can('manage_options'))wp_die('Accès refusé');
  check_admin_referer('cel_town_settings');
        if(wp_doing_ajax()&&($_POST['cel_settings_complete']??'')!=='1')wp_send_json_error(['message'=>'Données incomplètes. Aucun changement enregistré.'],400);
  update_option('cel_town',['intro'=>sanitize_textarea_field(wp_unslash($_POST['intro']??'')),'hero'=>esc_url_raw(wp_unslash($_POST['hero']??'')),'map'=>esc_url_raw(wp_unslash($_POST['map']??''))]);
        if(wp_doing_ajax())wp_send_json_success(['saved'=>true]);
  wp_safe_redirect(admin_url('admin.php?page=cel-town&updated=1'));exit;
 }
 static function boxes(){

  add_meta_box('cel_place_position','Position sur la carte de Fleuriville',[__CLASS__,'position_box'],'cel_lieu','normal','default');
 }
 static function album_keys($rows,$reference=[]){
  $out=[];$used=[];
  foreach(array_values((array)$rows) as $i=>$row){
   if(!is_array($row))continue;$key=sanitize_key($row['key']??'');
   if(!$key)foreach($reference as $previous){$candidate=$previous['key']??'';if($candidate&&!isset($used[$candidate])&&(int)($previous['image']??0)===(int)($row['image']??0)){$key=$candidate;break;}}
   if(!$key)$key='legacy-'.$i.'-'.absint($row['image']??0);
   if(isset($used[$key]))$key=wp_generate_uuid4();
   $used[$key]=true;$row['key']=$key;$out[]=$row;
  }return $out;
 }
 static function album($id){return self::album_keys(get_post_meta($id,'_cel_character_album',true));}
 static function album_draft($id){
  if($id&&metadata_exists('post',$id,'_cel_character_album_draft'))return self::album_keys(get_post_meta($id,'_cel_character_album_draft',true),self::album($id));
  return self::album($id);
 }
 static function album_steps(){return ['idea'=>'Idée / référence','sketch'=>'Croquis','line'=>'Tracé noir','color'=>'Couleurs en aplat','shade'=>'Ombres et lumières','final'=>'Illustration finale'];}
 static function album_statuses(){return ['todo'=>'À faire','working'=>'En cours','review'=>'À valider','correction'=>'À corriger','validated'=>'Validé','paused'=>'En pause'];}
 static function album_workflow($row){
  $states=[];foreach(self::album_steps() as $key=>$label){$state=$row['workflow'][$key]??'todo';$states[$key]=isset(self::album_statuses()[$state])?$state:'todo';}return $states;
 }
 static function album_ready($row){return !empty($row['image'])&&trim($row['title']??'')!==''&&!in_array(false,array_map(static fn($v)=>$v==='validated',self::album_workflow($row)),true);}
 static function shared_album($id,$private=false){
  if(!$id)return [];
  $out=[];foreach(get_posts(['post_type'=>'cel_personnage','post_status'=>$private?['publish','draft','private','pending','future']:['publish'],'numberposts'=>-1,'fields'=>'ids','post__not_in'=>[(int)$id]]) as $owner){
   if($private&&!current_user_can('edit_post',$owner))continue;
   foreach($private?self::album_draft($owner):self::album($owner) as $row){
    if(in_array((int)$id,array_map('intval',(array)($row['characters']??[])),true))$out[]=['owner'=>$owner,'row'=>$row];
   }
  }return $out;
 }
 static function clean_album($rows,$allow_empty=false){
  $out=[];foreach((array)$rows as $a){
   if(!is_array($a))continue;$im=absint($a['image']??0);if($im&&!wp_attachment_is_image($im))$im=0;if(!$im&&!$allow_empty)continue;
   $row=['key'=>sanitize_key($a['key']??'')?:wp_generate_uuid4(),'image'=>$im,'title'=>sanitize_text_field($a['title']??''),'description'=>sanitize_textarea_field($a['description']??'')];
   foreach(['categorie','saison','mois','evenement'] as $key)$row[$key]=array_values(array_unique(array_filter(array_map('absint',(array)($a[$key]??[])),fn($tid)=>$tid&&term_exists($tid,Celestin_Library::TAX[$key]))));
   $row['workflow']=self::album_workflow($a);
   $row['characters']=array_values(array_filter(array_unique(array_map('absint',(array)($a['characters']??[]))),static fn($id)=>$id&&get_post_type($id)==='cel_personnage'&&get_post_status($id)!=='trash'));
   $out[]=$row;
  }return $out;
 }
 static function save_album_ajax(){
  check_ajax_referer('cel_album_save','cel_album_nonce');
  $id=absint($_POST['character_id']??0);$p=get_post($id);
  if(!$id||!$p||$p->post_type!=='cel_personnage'||$p->post_status==='trash'||!current_user_can('edit_post',$id))wp_send_json_error('Enregistre d’abord la fiche personnage.',403);
  $mode=sanitize_key($_POST['album_mode']??'save');
  if(!in_array($mode,['save','publish_photo','unpublish_photo'],true))wp_send_json_error('Action invalide.',400);
  $type=get_post_type_object('cel_personnage');
  if($mode!=='save'&&($p->post_status!=='publish'||!$type||!current_user_can($type->cap->publish_posts)))wp_send_json_error('Le personnage doit être publié avant de mettre son album en ligne.',400);
  $raw=json_decode(wp_unslash($_POST['album_json']??''),true);
  if(!is_array($raw))wp_send_json_error('Album invalide.',400);
  $album=self::clean_album($raw,true);$public=self::album($id);
  if($mode==='save')update_post_meta($id,'_cel_character_album_draft',wp_slash($album));
  else{
   $key=sanitize_key($_POST['photo_key']??'');if(!$key)wp_send_json_error('Photo introuvable.',400);
   $target=null;foreach($album as $row)if($row['key']===$key){$target=$row;break;}
   if($mode==='publish_photo'){
    if(!$target||!self::album_ready($target))wp_send_json_error('Renseigne le titre, ajoute une image et valide manuellement toutes les étapes avant de publier.',400);
    $found=false;foreach($public as &$row)if($row['key']===$key){$row=$target;$found=true;break;}unset($row);if(!$found)$public[]=$target;
   }else $public=array_values(array_filter($public,static fn($row)=>$row['key']!==$key));
   update_post_meta($id,'_cel_character_album_draft',wp_slash($album));update_post_meta($id,'_cel_character_album',wp_slash($public));clean_post_cache($id);
  }
  wp_send_json_success(['draft_count'=>count($album),'public_count'=>count($public)+count(self::shared_album($id)),'public_rows'=>$public,'changed'=>$album!==$public]);
 }
 static function album_box($p,$workshop=false){
  wp_enqueue_media();wp_nonce_field('cel_album_save','cel_album_nonce');
  $portrait=absint(get_post_meta($p->ID,'_cel_section_image_identite',true))?:($p->ID?get_post_thumbnail_id($p->ID):0);
  $portraitUrl=$portrait?wp_get_attachment_image_url($portrait,'medium_large'):'';
  echo '<div class="cel-album-main-portrait"'.(!$portraitUrl?' hidden':'').'><button type="button" class="cel-album-zoom" title="Voir en grand"><img class="cel-album-main-preview" src="'.esc_url($portraitUrl?:'').'" alt="Agrandir le portrait de référence"></button><div><strong>Portrait de référence</strong><small>Image principale · ajoutée automatiquement</small><button type="button" class="button cel-album-zoom-link">Voir en grand</button></div></div><dialog class="cel-album-zoom-dialog" aria-label="Portrait de référence"><div class="cel-album-zoom-head"><strong>Portrait de référence</strong><button type="button" class="button cel-album-zoom-close" aria-label="Fermer">×</button></div><img alt="Portrait de référence"></dialog>';
  echo '<div class="cel-album-list-head"><div><h3>Mes illustrations</h3><small class="cel-album-count"></small></div><button type="button" class="button button-primary" id="cel-album-add">+ Ajouter une illustration</button></div><div id="cel-album-rows" data-term-nonce="'.esc_attr(wp_create_nonce('cel_draft_term')).'" data-owner="'.esc_attr($p->ID).'">';
  $photos=$workshop?self::album_draft($p->ID):self::album($p->ID);
  $publicPhotos=self::album($p->ID);$publicByKey=array_column($publicPhotos,null,'key');
  foreach($photos as $i=>$a)self::album_row($i,$a,$workshop,$publicByKey[$a['key']]??null,$p->post_status==='publish');
  if($workshop){$draftKeys=array_column($photos,'key');foreach($publicPhotos as $i=>$a)if(!in_array($a['key'],$draftKeys,true))self::album_row('public-'.$i,$a,true,$a,$p->post_status==='publish');}
  echo '</div>';
  if($workshop&&($shared=self::shared_album($p->ID,true))){
   echo '<section class="cel-album-shared"><h3>Illustrations associées</h3>';
   foreach($shared as $index=>$entry){$row=$entry['row'];$owner=$entry['owner'];$url=admin_url('admin.php?page=cel-organisation-characters&character='.$owner.'&album_photo='.rawurlencode($row['key']));$label=$row['title']?:'Illustration sans titre';$public=false;foreach(self::album($owner) as $published)if($published['key']===$row['key']&&in_array((int)$p->ID,array_map('intval',(array)($published['characters']??[])),true)){$public=true;break;}
    echo '<article class="cel-album-shared-card" data-shared-key="'.esc_attr($owner.'-'.$row['key']).'" data-shared-title="'.esc_attr($label).'" data-shared-workflow="'.esc_attr(wp_json_encode(self::album_workflow($row))).'"><div class="cel-album-card-thumb">'.(!empty($row['image'])?wp_get_attachment_image($row['image'],'thumbnail'):'<span class="dashicons dashicons-format-image"></span>').'</div><div><strong>'.esc_html($label).'</strong><small>Création de '.esc_html(get_the_title($owner)).' · '.($public?'Publiée':'Privée').'</small></div><button type="button" class="button cel-album-shared-open">Ouvrir</button><dialog class="cel-album-shared-dialog"><div class="cel-album-dialog-head"><strong>'.esc_html($label).'</strong><button type="button" class="button cel-album-shared-close" aria-label="Fermer">×</button></div>'.(!empty($row['image'])?wp_get_attachment_image($row['image'],'large'):'').'<p>'.esc_html($row['description']??'').'</p><a class="button button-primary" href="'.esc_url($url).'">Modifier la création d’origine</a></dialog></article>';
   }echo '</section>';
  }
  if($workshop){
   echo '<input type="hidden" name="cel_album_workshop" value="1"><div class="cel-album-savebar"><span class="cel-album-save-state" role="status">'.($photos!==self::album($p->ID)?'Album enregistré · modifications privées':'Album photo').'</span><button type="button" class="button cel-album-save"'.(!$p->ID?' disabled':'').'>Enregistrer l’album</button>';

   if(!$p->ID)echo '<small>Enregistre d’abord le nouveau personnage.</small>';
   echo '</div>';
  }
  echo '<template id="cel-album-template">';
  self::album_row('INDEX',[],$workshop,null,$p->post_status==='publish');echo '</template>';
  ?><style>
  .cel-album-main-portrait{display:flex;align-items:center;gap:14px;padding:12px;border:1px solid #e8dfd3;border-radius:8px;background:#fffdfa;margin-bottom:12px;color:#75421f}
  .cel-album-main-portrait[hidden]{display:none!important}
  .cel-album-main-portrait .cel-album-zoom{width:96px;height:96px;flex:0 0 96px;border:1px solid #e8dfd3;border-radius:7px;background:#fff;padding:0;cursor:zoom-in;overflow:hidden}
  .cel-album-main-portrait .cel-album-main-preview{display:block;width:100%;height:100%;aspect-ratio:1/1;object-fit:contain}
  .cel-album-zoom-link{margin-top:7px!important;color:#75421f!important;border-color:#e4d9ca!important}
  .cel-album-zoom-dialog{width:min(760px,92vw);max-height:90vh;padding:14px;border:1px solid #e8dfd3;border-radius:12px;background:#fffdfa;color:#75421f;box-sizing:border-box}
  .cel-album-zoom-dialog::backdrop{background:#291b12a6}
  .cel-album-zoom-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px}
  .cel-album-zoom-dialog img{display:block;max-width:100%;max-height:75vh;width:auto;height:auto;object-fit:contain;margin:0 auto}
  .cel-album-zoom-close{font-size:20px!important;color:#75421f!important}
  .cel-album-main-portrait small{display:block;color:#786354;margin-top:4px}
  .cel-album-main-portrait p{margin:5px 0 0;font-size:12px;color:#786354}
  @media(max-width:600px){.cel-album-main-portrait{gap:9px;padding:8px}.cel-album-main-portrait .cel-album-zoom{width:80px;height:80px;flex-basis:80px}}
  .cel-album-savebar{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:15px 0;padding:10px;border-top:1px solid #e8dfd3}
  .cel-album-save-state{flex:1;min-width:120px;color:#786354;font-size:12px}
  .cel-album-photo-actions{display:flex;align-items:center;gap:7px;flex-wrap:wrap;margin-top:8px}.cel-album-photo-status{color:#786354;flex:1;min-width:100px}.cel-album-photo-actions [hidden]{display:none!important}.cel-album-photo-publish{background:#75421f!important;color:#fff!important;border-color:#75421f!important}
  .cel-album-list-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:18px 0 10px;flex-wrap:wrap}
  .cel-album-list-head h3{margin:0 0 4px!important;color:#75421f}.cel-album-list-head small{color:#786354}
  #cel-album-rows{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(280px,100%),1fr));gap:10px}
  .cel-album-card,.cel-album-shared-card{background:#fff;border:1px solid #e8dfd3;border-radius:10px;padding:12px;box-shadow:0 2px 6px #56381909;min-width:0}
  .cel-album-card-top,.cel-album-shared-card{display:flex;align-items:center;gap:10px}
  .cel-album-card-thumb{width:64px;height:64px;flex:0 0 64px;border-radius:6px;background:#f4ede3;display:grid;place-items:center;overflow:hidden;color:#a1876b}
  .cel-album-card-thumb img{width:100%;height:100%;object-fit:contain}
  .cel-album-card-thumb .dashicons{font-size:25px;width:25px;height:25px}
  .cel-album-card-copy,.cel-album-shared-card>div:nth-child(2){flex:1;min-width:0;overflow-wrap:anywhere}
  .cel-album-card-copy strong,.cel-album-shared-card strong{display:block;color:#75421f;font-size:14px}
  .cel-album-card-copy small,.cel-album-shared-card small{display:block;margin-top:3px;color:#786354;font-size:11px}
  .cel-album-card[data-status=published] .cel-album-card-status,.cel-album-card[data-status=ready] .cel-album-card-status{color:#427348}
  .cel-album-card-progress{display:flex;align-items:center;gap:8px;margin-top:10px;padding-top:9px;border-top:1px solid #eee6dc;color:#75421f;font-size:12px}
  .cel-album-meter{display:block;flex:1;height:6px;min-width:20px;border-radius:8px;background:#eee5da;overflow:hidden}
  .cel-album-meter i{display:block;background:#a85722;height:100%;width:0;border-radius:8px}
  .cel-album-card-actions{display:flex;justify-content:flex-end;align-items:center;gap:6px;margin-top:7px}
  .cel-album-card-actions .button{font-size:12px;min-height:28px}
  .cel-album-card-delete{color:#9b7564!important;background:transparent!important;border:0!important;box-shadow:none!important}
  .cel-album-card-delete .dashicons{font-size:16px;width:16px;height:16px}
  #cel-album-rows [hidden],.cel-album-shared [hidden]{display:none!important}
  .cel-album-editor-dialog,.cel-album-shared-dialog{width:min(1080px,94vw);max-height:90vh;overflow:auto;box-sizing:border-box;padding:18px;border:1px solid #e8dfd3;border-radius:14px;background:#fffdfa;color:#75421f}
  .cel-album-editor-dialog:not([open]),.cel-album-shared-dialog:not([open]){display:none!important}
  .cel-album-editor-dialog::backdrop,.cel-album-shared-dialog::backdrop{background:#30282088}
  .cel-album-dialog-head{display:flex;justify-content:space-between;align-items:center;gap:10px;padding-bottom:12px;margin-bottom:14px;border-bottom:1px solid #e8dfd3;font-size:17px}
  .cel-album-editor-grid{display:grid;grid-template-columns:minmax(0,130px) minmax(0,1.8fr) minmax(210px,1fr);gap:14px;align-items:start}
  .cel-album-editor-grid>div,.cel-album-editor-grid>aside{min-width:0}
  .cel-album-editor-media img{border:1px solid #e8dfd3;border-radius:7px;background:#fff}
  .cel-album-editor-media .button{width:100%;white-space:normal;margin-top:6px}
  .cel-album-editor-workflow{border:1px solid #e8dfd3;border-radius:9px;background:#fff;padding:10px}
  .cel-album-editor-workflow h3{margin:0 0 6px!important}
  .cel-album-editor-pct{display:block;font-size:21px;margin-bottom:7px}
  .cel-album-editor-count{font-size:12px;margin:6px 0 10px;color:#786354}
  .cel-album-workflow-row{display:flex;align-items:center;justify-content:space-between;gap:5px;border:1px solid #e8dfd3;border-radius:6px;padding:7px 5px;margin:5px 0;background:#f2f0ed;font-size:12px}
  .cel-album-workflow-row[data-state=validated]{background:#e8f2e6;border-color:#dbe7d8;color:#427348}
  .cel-album-workflow-row[data-state=working],.cel-album-workflow-row[data-next=true]{background:#fff1e2;border-color:#e7c4a4}
  .cel-album-workflow-row select{flex:0 0 95px;max-width:48%;min-width:0;font-size:11px;margin:0;color:#75421f}
  .cel-album-photo-actions{position:sticky;bottom:-18px;background:#fffdfa;padding:12px 0;border-top:1px solid #e8dfd3;z-index:2}
  .cel-album-dialog-error{flex-basis:100%;color:#a5483e}.cel-album-dialog-error:empty{display:none}
  .cel-album-shared{margin-top:16px;display:grid;gap:8px}
  .cel-album-shared-dialog{width:min(700px,94vw)}.cel-album-shared-dialog img{display:block;max-width:100%;max-height:62vh;object-fit:contain;margin:auto}
  @media(max-width:900px){.cel-album-editor-grid{grid-template-columns:minmax(0,1fr) minmax(0,2fr)}.cel-album-editor-workflow{grid-column:1/-1}}
  @media(max-width:520px){.cel-album-editor-grid{grid-template-columns:1fr}.cel-album-editor-media img{max-width:140px}.cel-album-editor-media .button{width:auto}.cel-album-editor-workflow{grid-column:auto}}
  #cel-album-rows .cel-album-row>div{min-width:0}
  #cel-album-rows .cel-album-row input.widefat,#cel-album-rows .cel-album-row textarea.widefat{display:block;width:100%;max-width:100%;box-sizing:border-box;border:1px solid #dfd5c9;border-radius:6px;padding:7px 9px;min-height:34px;margin-top:4px}
  #cel-album-rows .cel-album-row input.widefat:focus,#cel-album-rows .cel-album-row textarea.widefat:focus{border-color:#a87750;box-shadow:0 0 0 1px #a87750;outline:none}
  #cel-album-rows .cel-album-tax-group{border:1px solid #e8dfd3;border-radius:7px;background:#fffdfa;padding:8px 10px}
  #cel-album-rows .cel-album-tax-group summary{cursor:pointer;color:#75421f}
  #cel-album-rows .cel-album-fixed-title{display:block;color:#75421f}
  #cel-album-rows .cel-album-term-choices label{font-size:12px}
  #cel-album-rows .cel-album-term-choices{display:flex;gap:6px;flex-wrap:wrap;padding:9px 0}
  #cel-album-rows .cel-album-term-choices label{display:inline-flex;align-items:center;gap:3px;padding:4px 7px;border:1px solid #e8dfd3;border-radius:6px;background:#fff;color:#543b2b}
  #cel-album-rows .cel-album-term-choices input{margin:0;accent-color:#75421f}
  #cel-album-rows .cel-album-term-create{display:flex;flex-wrap:wrap;gap:6px;align-items:center;border-top:1px solid #eee6dc;padding:8px 0 0}
  #cel-album-rows .cel-album-term-create input{flex:1;min-width:120px;border:1px solid #dfd5c9;border-radius:6px}
  #cel-album-rows .cel-album-term-create input:focus{border-color:#75421f;box-shadow:0 0 0 1px #75421f}
  #cel-album-rows .cel-album-term-add{background:#75421f;color:#fff;border-color:#75421f;border-radius:6px}
  #cel-album-rows .cel-album-term-message{flex-basis:100%;color:#75421f}
  #cel-album-rows .cel-album-term-message:empty{display:none}
  </style><script>
  (()=>{
   const rows=document.getElementById('cel-album-rows'),template=document.getElementById('cel-album-template');
   let i=Date.now();
   const mainCard=rows.parentElement.querySelector('.cel-album-main-portrait'),mainPreview=mainCard?.querySelector('img');
   const editor=rows.closest('form')||document;
   const sourceInput=editor.querySelector('input[name="cel_section_images[identite]"]');
   const sourceImage=sourceInput?.closest('.cel-section-image')?.querySelector('.cel-section-image-preview');
   const zoomDialog=rows.parentElement.querySelector('.cel-album-zoom-dialog');
   const initialPortraitId=Number(sourceInput?.value||0),initialFullUrl=<?php echo wp_json_encode($portrait?wp_get_attachment_image_url($portrait,'full'):'',JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
   if(mainCard&&zoomDialog){
    const show=async()=>{const id=Number(sourceInput?.value||0);let url=id===initialPortraitId?initialFullUrl:mainPreview.getAttribute('src');if(id&&id!==initialPortraitId&&window.wp?.media?.attachment){try{const attachment=wp.media.attachment(id);await attachment.fetch();url=attachment.get('url')||url;}catch(e){}}if(!url)return;zoomDialog.querySelector('img').src=url;if(!zoomDialog.open)zoomDialog.showModal();};
    mainCard.querySelector('.cel-album-zoom').addEventListener('click',show);
    mainCard.querySelector('.cel-album-zoom-link').addEventListener('click',show);
    zoomDialog.querySelector('.cel-album-zoom-close').addEventListener('click',()=>zoomDialog.close());
    zoomDialog.addEventListener('click',e=>{if(e.target===zoomDialog)zoomDialog.close();});
   }
   if(mainCard&&mainPreview&&sourceInput&&sourceImage){
    function syncPortrait(){
     const url=sourceImage.getAttribute('src')||'';
     const visible=Number(sourceInput.value)>0&&!!url;
     if(visible&&mainPreview.dataset.sourceUrl!==url){if(mainPreview.dataset.sourceUrl||!mainPreview.getAttribute('src'))mainPreview.setAttribute('src',url);mainPreview.dataset.sourceUrl=url;}
     if(!visible){mainPreview.removeAttribute('src');delete mainPreview.dataset.sourceUrl;}
     mainCard.hidden=!visible;
    }
    const observer=new MutationObserver(syncPortrait);
    observer.observe(sourceInput,{attributes:true,attributeFilter:['value']});
    observer.observe(sourceImage,{attributes:true,attributeFilter:['src','style']});
    sourceInput.addEventListener('change',syncPortrait);syncPortrait();
   }
   const bar=rows.parentElement.querySelector('.cel-album-savebar');
   const addButton=document.getElementById('cel-album-add');
   if(bar){
    const status=bar.querySelector('.cel-album-save-state');let busy=false;
    const stepKeys=<?php echo wp_json_encode(array_keys(self::album_steps())); ?>;
    let publicRows=<?php echo wp_json_encode($publicPhotos,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
    const fieldKeys=['categorie','saison','mois','evenement','characters'];
    const ownId=()=>Number(editor.querySelector('[name=character_id]')?.value||0);
    const read=row=>{
     const image=Number(row.querySelector('input[type=hidden]').value||0),title=row.querySelector('input.widefat').value,description=row.querySelector('textarea').value;
     const item={key:row.dataset.photoKey,image,title,description,workflow:{}};
     for(const key of fieldKeys)item[key]=[...row.querySelectorAll('input[type=checkbox]:checked')].filter(el=>el.name.endsWith('['+key+'][]')).map(el=>Number(el.value)).sort((a,b)=>a-b);
     for(const key of stepKeys)item.workflow[key]=row.querySelector('[data-album-step='+key+']').value;
     return item;
    };
    const collect=()=>[...rows.querySelectorAll('.cel-album-row')].map(read);
    const comparable=a=>JSON.stringify([Number(a.image),a.title||'',a.description||'',...fieldKeys.map(key=>[...(a[key]||[])].map(Number).sort((a,b)=>a-b)),...stepKeys.map(key=>a.workflow?.[key]||'todo')]);
    const setText=(el,value)=>{if(el&&el.textContent!==value)el.textContent=value;};
    const stepLabels=<?php echo wp_json_encode(self::album_steps(),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
    const stepStatuses=<?php echo wp_json_encode(self::album_statuses(),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
    function syncSidebar(){
     const host=editor.querySelector('.draft-character-album-workflows');if(!host)return;
     const own=[...rows.querySelectorAll('.cel-album-row')].map(row=>({key:row.dataset.photoKey,row,data:read(row),shared:false}));
     const shared=[...editor.querySelectorAll('.cel-album-shared-card')].map(row=>({key:'shared-'+row.dataset.sharedKey,row,data:{title:row.dataset.sharedTitle,workflow:JSON.parse(row.dataset.sharedWorkflow||'{}')},shared:true}));
     const entries=[...own,...shared],keys=new Set(entries.map(entry=>entry.key));
     let complete=0,validated=0;
     for(const details of [...host.children])if(!keys.has(details.dataset.key))details.remove();
     for(const entry of entries){
      const {key,row,data,shared}=entry;let details=[...host.children].find(el=>el.dataset.key===key);
      if(!details){
       details=document.createElement('details');details.dataset.key=key;
       const summary=document.createElement('summary'),title=document.createElement('span'),count=document.createElement('small');title.className='cel-side-album-name';count.className='cel-side-album-summary-count';summary.append(title,count);details.append(summary);
       const body=document.createElement('div');body.className='cel-side-album-body';
       const progress=document.createElement('div'),meter=document.createElement('span'),fill=document.createElement('i'),pct=document.createElement('strong');progress.className='cel-side-album-progress';meter.className='cel-side-album-meter';pct.className='cel-side-album-pct';meter.append(fill);progress.append(meter,pct);body.append(progress);
       for(const step of stepKeys){
        const label=document.createElement('label'),name=document.createElement('span'),select=document.createElement('select');label.className='cel-side-album-step';name.textContent=stepLabels[step];select.dataset.sideStep=step;select.setAttribute('aria-label',stepLabels[step]);select.disabled=shared;
        for(const [value,text] of Object.entries(stepStatuses)){const option=document.createElement('option');option.value=value;option.textContent=text;select.append(option);}
        if(!shared)select.addEventListener('change',()=>{const source=row.querySelector('[data-album-step='+step+']');if(source){source.value=select.value;source.dispatchEvent(new Event('change',{bubbles:true}));}});
        label.append(name,select);body.append(label);
       }
       const open=document.createElement('button');open.type='button';open.className='button cel-side-album-open';open.textContent=shared?'Consulter la création associée':'Ouvrir l’illustration';open.addEventListener('click',()=>shared?row.querySelector('.cel-album-shared-open')?.click():openRow(row));body.append(open);details.append(body);host.append(details);
      }
      const done=stepKeys.filter(step=>data.workflow[step]==='validated').length,pct=Math.round(100*done/stepKeys.length);if(done===stepKeys.length)complete++;validated+=done;
      details.dataset.complete=String(done===stepKeys.length);
      setText(details.querySelector('.cel-side-album-name'),data.title?.trim()||'Illustration sans titre');setText(details.querySelector('.cel-side-album-summary-count'),done+'/'+stepKeys.length+' · '+pct+' %');setText(details.querySelector('.cel-side-album-pct'),pct+' %');details.querySelector('.cel-side-album-meter i').style.width=pct+'%';
      let next=true;for(const select of details.querySelectorAll('[data-side-step]')){const state=data.workflow[select.dataset.sideStep]||'todo';if(select.value!==state)select.value=state;const label=select.closest('label');label.dataset.state=state;label.dataset.next=String(next&&state!=='validated');if(state!=='validated')next=false;}
     }
     const group=host.closest('[data-character-group=album]');setText(group.querySelector('.draft-character-group-head small'),complete+' / '+entries.length);group.querySelector('.draft-character-album-workflow-empty').hidden=!!entries.length;
     const total=entries.length*stepKeys.length,pct=total?Math.round(100*validated/total):0;
     const badge=editor.querySelector('.draft-character-album-percent');
     if(badge){badge.dataset.done=String(validated);badge.dataset.total=String(total);setText(badge,pct+'%');}
     if(editor.querySelector('[data-tab=album]')?.getAttribute('aria-selected')==='true'){
      setText(editor.querySelector('.draft-character-workflow-title'),'Étapes de création · Album');
      setText(editor.querySelector('.draft-character-workflow-percent'),pct+'%');
      setText(editor.querySelector('.draft-character-count'),validated+' / '+total+' étapes validées');
      const meter=editor.querySelector('.draft-character-workflow .draft-workflow-meter span');if(meter)meter.style.width=pct+'%';
     }
    }
    function syncRows(){
     const data=collect();
     for(const row of rows.querySelectorAll('.cel-album-row')){
      const a=read(row),p=publicRows.find(x=>x.key===a.key),same=p&&comparable(p)===comparable(a),done=stepKeys.filter(k=>a.workflow[k]==='validated').length,pct=Math.round(100*done/stepKeys.length),ready=done===stepKeys.length&&!!a.image&&!!a.title.trim();
      const state=p?(same?'published':'pending'):ready?'ready':stepKeys.every(k=>a.workflow[k]==='todo')?'idea':'working';
      const text={published:'Publiée',pending:'Mise à jour nécessaire',ready:'Prête à publier',idea:'Idée / à développer',working:'En cours de création'}[state];
      const card=row.querySelector('.cel-album-card');card.dataset.status=state;
      setText(row.querySelector('.cel-album-card-title'),a.title.trim()||'Illustration sans titre');setText(row.querySelector('.cel-album-dialog-title'),a.title.trim()||'Nouvelle illustration');
      setText(row.querySelector('.cel-album-card-status'),text);setText(row.querySelector('.cel-album-photo-status'),text);
      setText(row.querySelector('.cel-album-card-count'),done+' / '+stepKeys.length+' étapes');setText(row.querySelector('.cel-album-card-pct'),pct+' %');setText(row.querySelector('.cel-album-editor-pct'),pct+' %');setText(row.querySelector('.cel-album-editor-count'),done+' / '+stepKeys.length+' étapes validées');
      row.querySelectorAll('.cel-album-meter i').forEach(el=>{el.style.width=pct+'%';el.style.background=ready?'#62946a':'#a85722';});
      const preview=row.querySelector('.cel-album-editor-media img'),thumb=row.querySelector('.cel-album-card-thumb img');if(thumb.getAttribute('src')!==preview.getAttribute('src'))thumb.setAttribute('src',preview.getAttribute('src')||'');thumb.hidden=!a.image;row.querySelector('.cel-album-card-thumb .dashicons').hidden=!!a.image;
      let next=true;row.querySelectorAll('[data-album-step]').forEach(el=>{const label=el.closest('.cel-album-workflow-row');label.dataset.state=el.value;label.dataset.next=String(next&&el.value!=='validated');if(el.value!=='validated')next=false;});
      for(const btn of row.querySelectorAll('.cel-album-photo-publish,.cel-album-card-publish')){btn.hidden=!ready||!!same||!row.querySelector('.cel-album-photo-publish');btn.disabled=busy;setText(btn,p?'Mettre à jour':'Publier');}
      const withdraw=row.querySelector('.cel-album-photo-unpublish');if(withdraw){withdraw.hidden=!p;withdraw.disabled=busy;}
      row.querySelector('.cel-album-card-delete').disabled=busy||!!p;
      row.querySelector('.cel-album-dialog-save').disabled=busy;
      for(const option of row.querySelectorAll('.cel-album-character-option')){const own=Number(option.dataset.characterId)===ownId();option.hidden=own;if(own)option.querySelector('input').checked=false;}
     }
     setText(rows.parentElement.querySelector('.cel-album-count'),data.length+' création(s) · '+publicRows.length+' publiée(s)');
     syncSidebar();
    }
    function openRow(row){syncRows();const dialog=row.querySelector('.cel-album-editor-dialog');if(!dialog.open)dialog.showModal();}
    addButton.onclick=()=>{rows.insertAdjacentHTML('beforeend',template.innerHTML.replaceAll('INDEX',String(i++)));openRow(rows.lastElementChild);};
    async function saveAlbum(mode,key='',close=null){
     if(busy)return false;
     if(mode==='publish_photo'&&!confirm('Mettre en ligne uniquement cette illustration ?'))return false;
     if(mode==='unpublish_photo'&&!confirm('Retirer uniquement cette illustration du site ? Elle reste dans l’atelier.'))return false;
     busy=true;editor.dataset.albumBusy='true';syncRows();status.textContent='Enregistrement…';const errorBox=rows.querySelector('dialog[open] .cel-album-dialog-error');if(errorBox)errorBox.textContent='';
     try{
      if(editor.celWaitCharacter)await editor.celWaitCharacter();
      if(!ownId()&&editor.celFlushCharacter)await editor.celFlushCharacter();
      const id=ownId();if(!id)throw Error('Enregistre d’abord la fiche personnage.');
      const album=collect(),snapshot=new URLSearchParams(new FormData(editor));
      const body=new URLSearchParams({action:'cel_character_album_save',character_id:String(id),cel_album_nonce:editor.querySelector('[name=cel_album_nonce]').value,album_mode:mode,photo_key:key,album_json:JSON.stringify(album)});
      const response=await fetch(ajaxurl,{method:'POST',credentials:'same-origin',body}),result=await response.json();if(!response.ok||!result.success)throw Error(typeof result.data==='string'?result.data:'Enregistrement impossible.');
      publicRows=result.data.public_rows;
      status.textContent=mode==='publish_photo'?'Illustration publiée':mode==='unpublish_photo'?'Illustration retirée du site':'Modifications enregistrées en privé';
      editor.dispatchEvent(new CustomEvent('cel:album-saved',{detail:{snapshot:[...snapshot].filter(([key])=>key.startsWith('cel_album[')),...result.data}}));
      if(close?.open)close.close();return true;
     }catch(error){status.textContent=error.message;if(errorBox)errorBox.textContent=error.message;return false;}finally{busy=false;delete editor.dataset.albumBusy;syncRows();}
    }
    bar.querySelector('.cel-album-save')?.addEventListener('click',()=>saveAlbum('save'));
    rows.addEventListener('click',async e=>{
     const row=e.target.closest('.cel-album-row');if(!row)return;
     const dialog=row.querySelector('.cel-album-editor-dialog');
     if(e.target.closest('.cel-album-open,.cel-album-card-publish')){openRow(row);return;}
     if(e.target.closest('.cel-album-close')){dialog.close();return;}
     if(e.target.closest('.cel-album-dialog-save')){await saveAlbum('save',row.dataset.photoKey,dialog);return;}
     if(e.target.closest('.cel-album-photo-publish,.cel-album-photo-unpublish')){await saveAlbum(e.target.closest('.cel-album-photo-publish')?'publish_photo':'unpublish_photo',row.dataset.photoKey,dialog);return;}
     if(e.target.closest('.cel-album-card-delete')){if(!confirm('Supprimer cette illustration privée ?'))return;const next=row.nextSibling;row.remove();if(!await saveAlbum('save'))rows.insertBefore(row,next);syncRows();}
    });
    rows.addEventListener('input',syncRows);rows.addEventListener('change',syncRows);
    new MutationObserver(syncRows).observe(rows,{subtree:true,childList:true,attributes:true,attributeFilter:['value','src']});
    rows.parentElement.querySelectorAll('.cel-album-shared-open').forEach(btn=>{const dialog=btn.parentElement.querySelector('dialog');btn.addEventListener('click',()=>dialog.showModal());dialog.querySelector('.cel-album-shared-close').addEventListener('click',()=>dialog.close());});
    const requested=new URLSearchParams(location.search).get('album_photo');if(requested)document.addEventListener('DOMContentLoaded',()=>{editor.querySelector('[data-tab=album]')?.click();const row=[...rows.querySelectorAll('.cel-album-row')].find(row=>row.dataset.photoKey===requested);if(row)openRow(row);});
    document.addEventListener('DOMContentLoaded',syncSidebar);
    syncRows();
   }else addButton.onclick=()=>{rows.insertAdjacentHTML('beforeend',template.innerHTML.replaceAll('INDEX',String(i++)))};
   async function addTerm(box){
    const input=box.querySelector('.cel-album-term-name'),button=box.querySelector('.cel-album-term-add'),message=box.querySelector('.cel-album-term-message'),name=input.value.trim();
    if(button.disabled)return;
    if(!name){message.textContent='Indique un nom.';input.focus();return;}
    button.disabled=true;message.textContent='Création…';
    try{
     const body=new URLSearchParams({action:'cel_draft_term',nonce:rows.dataset.termNonce,taxonomy:box.dataset.taxonomy,name});
     const response=await fetch(ajaxurl,{method:'POST',credentials:'same-origin',body});const result=await response.json();
     if(!response.ok||!result.success)throw Error(typeof result.data==='string'?result.data:'Création impossible.');
     const term=result.data;if(!Number(term.id)||!term.name)throw Error('Création impossible.');
     for(const container of [rows,template.content]){
      container.querySelectorAll('.cel-album-tax-group').forEach(group=>{
       if(group.dataset.taxonomy!==box.dataset.taxonomy)return;
       const list=group.querySelector('.cel-album-term-choices');let choice=[...list.querySelectorAll('input[type=checkbox]')].find(el=>el.value===String(term.id));
       if(!choice){
        const label=document.createElement('label');choice=document.createElement('input');choice.type='checkbox';choice.name=group.dataset.fieldName;choice.value=String(term.id);label.append(choice,document.createTextNode(' '+term.name));list.append(label);
       }
       if(group===box.closest('.cel-album-tax-group')){choice.checked=true;choice.dispatchEvent(new Event('change',{bubbles:true}));}
      });
     }
     input.value='';message.textContent='✓ Ajouté et sélectionné';
    }catch(error){message.textContent=error.message||'Création impossible.';}finally{button.disabled=false;}
   }
   rows.addEventListener('keydown',e=>{if(e.key==='Enter'&&e.target.matches('.cel-album-term-name')){e.preventDefault();void addTerm(e.target.closest('.cel-album-term-create'));}else if(e.key==='Enter'&&e.target.matches('input:not([type=checkbox])')&&e.target.closest('.cel-album-editor-dialog'))e.preventDefault();});
   rows.addEventListener('click',e=>{
    const row=e.target.closest('.cel-album-row');if(!row)return;
    if(e.target.closest('.cel-album-term-add')){void addTerm(e.target.closest('.cel-album-term-create'));return;}
    if(e.target.matches('.cel-album-remove'))row.remove();
    if(e.target.matches('.cel-album-pick')){const dialog=row.querySelector('.cel-album-editor-dialog');if(dialog?.open)dialog.close();const media=wp.media({title:'Choisir une illustration',library:{type:'image'},multiple:false});media.on('select',()=>{const a=media.state().get('selection').first().toJSON();const input=row.querySelector('input[type=hidden]');input.value=a.id;const im=row.querySelector('.cel-album-editor-media img');im.src=a.url;im.hidden=false;input.dispatchEvent(new Event('change',{bubbles:true}));});if(dialog)media.on('close',()=>{if(!dialog.open)dialog.showModal();});media.open()}
   });
  })();
  </script><?php
 }
 static function album_row($i,$a,$workshop=false,$public=null,$canPublish=false){
  $id=absint($a['image']??0);$n='cel_album['.$i.']';$key=$a['key']??'photo-INDEX';
  ?><div class="cel-album-row" data-photo-key="<?php echo esc_attr($key); ?>"><?php if($workshop): ?><article class="cel-album-card"><div class="cel-album-card-top"><div class="cel-album-card-thumb"><img alt="" hidden><span class="dashicons dashicons-format-image"></span></div><div class="cel-album-card-copy"><strong class="cel-album-card-title"></strong><small class="cel-album-card-status"></small></div><button type="button" class="button cel-album-open">Ouvrir</button></div><div class="cel-album-card-progress"><span class="cel-album-card-count"></span><span class="cel-album-meter"><i></i></span><strong class="cel-album-card-pct"></strong></div><div class="cel-album-card-actions"><button type="button" class="button button-primary cel-album-card-publish" hidden>Publier</button><button type="button" class="button cel-album-card-delete" title="Supprimer" aria-label="Supprimer"><span class="dashicons dashicons-trash"></span></button></div></article><dialog class="cel-album-editor-dialog" aria-label="Fiche illustration"><div class="cel-album-dialog-head"><strong class="cel-album-dialog-title">Illustration</strong><button type="button" class="button cel-album-close" aria-label="Fermer">×</button></div><?php endif; ?><div class="cel-album-editor-grid"><div class="cel-album-editor-media"><img style="width:100%;aspect-ratio:1;object-fit:contain" src="<?php echo esc_url($id?wp_get_attachment_image_url($id,'thumbnail'):''); ?>" <?php if(!$id)echo 'hidden'; ?>><input type="hidden" name="<?php echo esc_attr($n.'[image]'); ?>" value="<?php echo $id; ?>"><input type="hidden" name="<?php echo esc_attr($n.'[key]'); ?>" value="<?php echo esc_attr($key); ?>"><button type="button" class="button cel-album-pick">Choisir l’image</button></div><div class="cel-album-editor-fields"><label>Nom de l’illustration<input class="widefat" name="<?php echo esc_attr($n.'[title]'); ?>" value="<?php echo esc_attr($a['title']??''); ?>"></label><p><label>Description<textarea class="widefat" rows="3" name="<?php echo esc_attr($n.'[description]'); ?>"><?php echo esc_textarea($a['description']??''); ?></textarea></label></p><?php foreach(['categorie'=>'Thèmes','saison'=>'Saisons','mois'=>'Mois','evenement'=>'Événements'] as $key=>$label):
    $terms=get_terms(['taxonomy'=>Celestin_Library::TAX[$key],'hide_empty'=>false]);$selected=array_map('absint',(array)($a[$key]??[]));
    $taxonomy=Celestin_Library::TAX[$key];$fieldName=$n.'['.$key.'][]';$object=get_taxonomy($taxonomy);
    $fixed=in_array($key,['saison','mois'],true);$tag=$fixed?'div':'details';
    echo '<'.$tag.' class="cel-album-tax-group" data-taxonomy="'.esc_attr($taxonomy).'" data-field-name="'.esc_attr($fieldName).'" style="margin:8px 0">'.($fixed?'<strong class="cel-album-fixed-title">'.esc_html($label).'</strong>':'<summary><strong>'.esc_html($label).'</strong></summary>').'<div class="cel-album-term-choices">';
    if(!is_wp_error($terms))foreach($terms as $term)echo '<label><input type="checkbox" name="'.esc_attr($n.'['.$key.'][]').'" value="'.(int)$term->term_id.'"'.checked(in_array((int)$term->term_id,$selected,true),true,false).'> '.esc_html($term->name).'</label>';
    echo '</div>';
    if(!$fixed&&$object&&current_user_can('manage_options')&&current_user_can($object->cap->manage_terms)){
     $singular=['categorie'=>'thème','saison'=>'saison','mois'=>'mois','evenement'=>'événement'][$key];
     echo '<div class="cel-album-term-create" data-taxonomy="'.esc_attr($taxonomy).'"><input type="text" class="cel-album-term-name" maxlength="150" placeholder="'.esc_attr('Ajouter : '.$singular).'" aria-label="'.esc_attr('Nom du nouveau terme : '.$singular).'"><button type="button" class="button cel-album-term-add">+ Ajouter</button><small class="cel-album-term-message" role="status" aria-live="polite"></small></div>';
    }
    echo '</'.$tag.'>';
  endforeach; if($workshop): ?><details class="cel-album-tax-group cel-album-characters"><summary><strong>Personnages associés</strong></summary><div class="cel-album-term-choices"><?php foreach(get_posts(['post_type'=>'cel_personnage','post_status'=>['publish','draft','private','pending','future'],'numberposts'=>-1,'orderby'=>'title','order'=>'ASC']) as $person){if(!current_user_can('edit_post',$person->ID))continue;echo '<label class="cel-album-character-option" data-character-id="'.esc_attr($person->ID).'"><input type="checkbox" name="'.esc_attr($n.'[characters][]').'" value="'.esc_attr($person->ID).'"'.checked(in_array((int)$person->ID,array_map('intval',(array)($a['characters']??[])),true),true,false).'> '.esc_html($person->post_title?:'Sans titre').'</label>';} ?></div><small>L’illustration publiée apparaîtra aussi dans les albums des personnages sélectionnés.</small></details><?php endif; ?></div><?php if($workshop): ?><aside class="cel-album-editor-workflow"><h3>Étapes de création</h3><strong class="cel-album-editor-pct">0 %</strong><div class="cel-album-meter"><i></i></div><p class="cel-album-editor-count">0 / 6 étapes validées</p><?php foreach(self::album_steps() as $step=>$label): ?><label class="cel-album-workflow-row"><span><?php echo esc_html($label); ?></span><select name="<?php echo esc_attr($n.'[workflow]['.$step.']'); ?>" data-album-step="<?php echo esc_attr($step); ?>"><?php foreach(self::album_statuses() as $value=>$text)echo '<option value="'.esc_attr($value).'"'.selected(self::album_workflow($a)[$step],$value,false).'>'.esc_html($text).'</option>'; ?></select></label><?php endforeach; ?><small>Validation manuelle uniquement.</small></aside><?php endif; ?></div><?php if($workshop): ?><div class="cel-album-photo-actions"><small class="cel-album-photo-status"><?php echo $public?($public===$a?'Publiée':'Modifications privées'):'Brouillon'; ?></small><?php if($canPublish): ?><button type="button" class="button button-primary cel-album-photo-publish"><?php echo $public?'Mettre à jour cette photo':'Publier cette photo'; ?></button><button type="button" class="button cel-album-photo-unpublish" <?php if(!$public)echo 'hidden'; ?>>Retirer du site</button><?php endif; ?><button type="button" class="button button-primary cel-album-dialog-save">Enregistrer les modifications</button><small class="cel-album-dialog-error" role="alert"></small></div></dialog><?php else: ?><button type="button" class="button cel-album-remove">Retirer</button><?php endif; ?></div><?php
 }
 static function position_box($p){
  wp_nonce_field('cel_position_save','cel_position_nonce');
  $o=get_option('cel_town',[]);
  echo '<p>Coordonnées en pourcentage depuis le bord gauche et le bord supérieur. Clique sur le plan pour placer le lieu.</p>';
  echo '<div style="max-width:950px;cursor:crosshair">'.Celestin_Town_Vector::render('cel-map-picker').'</div>';
  foreach(['x'=>'Horizontal (%)','y'=>'Vertical (%)'] as $k=>$label)echo '<p><label>'.esc_html($label).' <input id="cel-pos-'.$k.'" name="cel_pos_'.$k.'" type="number" min="0" max="100" step="0.1" value="'.esc_attr(get_post_meta($p->ID,'_cel_map_'.$k,true)).'"></label></p>';
  echo '<script>document.getElementById("cel-map-picker")?.addEventListener("click",e=>{const r=e.currentTarget.getBoundingClientRect();document.getElementById("cel-pos-x").value=((e.clientX-r.left)/r.width*100).toFixed(1);document.getElementById("cel-pos-y").value=((e.clientY-r.top)/r.height*100).toFixed(1)})</script>';
 }
 static function save($id,$p){
  if(wp_is_post_revision($id)||wp_is_post_autosave($id)||!current_user_can('edit_post',$id))return;
  if($p->post_type==='cel_personnage'&&isset($_POST['cel_album_nonce'])&&wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['cel_album_nonce'])),'cel_album_save')){
   $out=self::clean_album(wp_unslash($_POST['cel_album']??[]),!empty($_POST['cel_album_workshop']));
   if(!empty($_POST['cel_album_workshop']))update_post_meta($id,'_cel_character_album_draft',wp_slash($out));
   else update_post_meta($id,'_cel_character_album',wp_slash($out));
  }
  if($p->post_type==='cel_lieu'&&isset($_POST['cel_position_nonce'])&&wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['cel_position_nonce'])),'cel_position_save'))foreach(['x','y'] as $k){$v=$_POST['cel_pos_'.$k]??'';if(is_numeric($v))update_post_meta($id,'_cel_map_'.$k,max(0,min(100,(float)$v)));else delete_post_meta($id,'_cel_map_'.$k);}
 }
 static function photos($id,$filters=[],$include_shared=true){
  $rows=self::album($id);if($include_shared)foreach(self::shared_album($id) as $entry)$rows[]=$entry['row'];
  foreach($rows as $a){
   foreach($filters as $key=>$term)if($term&&!in_array($term,array_map('absint',(array)($a[$key]??[])),true))continue 2;
   $url=wp_get_attachment_image_url($a['image'],'full');if(!$url)continue;
   echo '<figure class="cel-town-photo"><a href="'.esc_url($url).'" target="_blank" rel="noopener">'.wp_get_attachment_image($a['image'],'medium_large',false,['loading'=>'lazy']).'</a><figcaption><strong>'.esc_html($a['title']).'</strong><p>'.nl2br(esc_html($a['description'])).'</p>'.self::photo_tags($a).'<a href="'.esc_url(get_permalink($id)).'">'.esc_html(get_the_title($id)).'</a></figcaption></figure>';
  }
 }
 static function character_album($id){if(!self::album($id)&&!self::shared_album($id))return;echo '<section class="cel-detail-section"><h2>Mon album photo</h2><div class="cel-town-gallery">';self::photos($id);echo '</div></section>';}
 static function photo_tags($a){
  $html='';foreach(['categorie','saison','mois','evenement'] as $key)foreach((array)($a[$key]??[]) as $tid){$term=get_term((int)$tid,Celestin_Library::TAX[$key]);if($term&&!is_wp_error($term))$html.='<span style="display:inline-block;background:#fff0df;color:#633619;border-radius:16px;padding:4px 9px;font-size:12px;margin:2px">'.esc_html($term->name).'</span>';}
  return $html?'<div style="margin:6px 0">'.$html.'</div>':'';
 }
 static function gallery(){
  $filters=[];echo '<h1>La galerie photo de Fleuriville</h1><p>Les petits et grands souvenirs de nos habitants.</p><form method="get" style="display:flex;flex-wrap:wrap;gap:12px;align-items:end;margin:18px 0"><input type="hidden" name="vue" value="galerie">';
  foreach(['categorie'=>'Thème','saison'=>'Saison','mois'=>'Mois','evenement'=>'Événement'] as $key=>$label){
   $filters[$key]=absint($_GET['photo_'.$key]??0);$terms=get_terms(['taxonomy'=>Celestin_Library::TAX[$key],'hide_empty'=>false]);echo '<label>'.esc_html($label).' <select name="photo_'.esc_attr($key).'"><option value="0">Tous</option>';
   if(!is_wp_error($terms))foreach($terms as $term)echo '<option value="'.(int)$term->term_id.'"'.selected($filters[$key],$term->term_id,false).'>'.esc_html($term->name).'</option>';echo '</select></label>';
  }
  echo '<button type="submit">Filtrer</button></form><div class="cel-town-gallery">';
  foreach(get_posts(['post_type'=>'cel_personnage','post_status'=>'publish','numberposts'=>-1]) as $p)self::photos($p->ID,$filters,false);
  echo '</div>';
 }
 static function town(){
  $o=get_option('cel_town',[]);$places=get_posts(['post_type'=>'cel_lieu','post_status'=>'publish','numberposts'=>-1,'orderby'=>'title','order'=>'ASC']);
  echo '<div class="cel-town-hero"><span aria-hidden="true">✿ ❀ ✿</span><h1>Bienvenue à Fleuriville !</h1><p>'.nl2br(esc_html(($o['intro']??'')?:'Découvre le petit monde de Célestin, ses habitants et les lieux de ses aventures.')).'</p>';
  if(!empty($o['hero']))echo '<img src="'.esc_url($o['hero']).'" alt="Fleuriville">';echo '</div><h2>Explore Fleuriville</h2>';
  {
   echo '<div class="cel-vector-tools" style="display:flex;gap:8px;align-items:center;margin:12px 0"><button type="button" data-zoom="in" aria-label="Agrandir le plan">+</button><button type="button" data-zoom="out" aria-label="Réduire le plan">−</button><button type="button" data-zoom="reset">Vue entière</button><span>Explore la carte et clique sur les lieux.</span></div><div id="cel-vector-viewport" style="overflow:auto;border-radius:18px;max-height:75vh;overscroll-behavior:contain"><div class="cel-town-map" id="cel-vector-stage" style="width:100%;max-width:none;margin:0;border:0;box-shadow:none;border-radius:0">'.Celestin_Town_Vector::render();
   foreach($places as $p){$x=get_post_meta($p->ID,'_cel_map_x',true);$y=get_post_meta($p->ID,'_cel_map_y',true);if($x===''||$y==='')continue;echo '<button class="cel-town-pin" type="button" style="left:'.esc_attr($x).'%;top:'.esc_attr($y).'%;" data-place="'.esc_attr($p->ID).'" aria-label="'.esc_attr(get_the_title($p)).'">✿</button>';}
   echo '</div></div><style>.cel-vector-tools button{border:1px solid #e0b58b;border-radius:20px;background:#fff8ed;color:#633619;padding:7px 15px;cursor:pointer;font-weight:700}.cel-vector-tools button:hover{background:#e98932;color:white}.cel-vector-tools span{font-size:13px;color:#80532b}@media(prefers-reduced-motion:reduce){#cel-town-vector animate{display:none}}</style><script>(()=>{const stage=document.getElementById("cel-vector-stage"),viewport=document.getElementById("cel-vector-viewport");let z=1;document.querySelectorAll(".cel-vector-tools [data-zoom]").forEach(b=>b.addEventListener("click",()=>{const old=z;z=b.dataset.zoom==="reset"?1:Math.max(1,Math.min(3,z+(b.dataset.zoom==="in"?.35:-.35)));const x=(viewport.scrollLeft+viewport.clientWidth/2)/old,y=(viewport.scrollTop+viewport.clientHeight/2)/old;stage.style.width=(100*z)+"%";viewport.scrollLeft=z===1?0:x*z-viewport.clientWidth/2;viewport.scrollTop=z===1?0:y*z-viewport.clientHeight/2}))})();</script>';
  }
  echo '<div class="cel-town-place-list">';
  foreach($places as $p){echo '<article class="cel-town-place" id="cel-place-'.absint($p->ID).'">'.Celestin_Public::illustration($p->ID,'medium').'<div><h3>'.esc_html(get_the_title($p)).'</h3><p>'.esc_html(wp_trim_words(Celestin_Fields::value($p->ID,'resume')?:Celestin_Fields::value($p->ID,'histoire'),40)).'</p><a href="'.esc_url(get_permalink($p)).'">Découvrir ce lieu →</a></div></article>';}
  echo '</div><script>document.querySelectorAll(".cel-town-pin").forEach(b=>b.addEventListener("click",()=>{const a=document.getElementById("cel-place-"+b.dataset.place);document.querySelectorAll(".cel-town-place").forEach(p=>p.classList.remove("is-selected"));a?.classList.add("is-selected");a?.scrollIntoView({behavior:"smooth",block:"center"})}))</script>';
 }
}
Celestin_Town::init();
