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
  update_option('cel_town',['intro'=>sanitize_textarea_field(wp_unslash($_POST['intro']??'')),'hero'=>esc_url_raw(wp_unslash($_POST['hero']??'')),'map'=>esc_url_raw(wp_unslash($_POST['map']??''))]);
  wp_safe_redirect(admin_url('admin.php?page=cel-town&updated=1'));exit;
 }
 static function boxes(){

  add_meta_box('cel_place_position','Position sur la carte de Fleuriville',[__CLASS__,'position_box'],'cel_lieu','normal','default');
 }
 static function album($id){$a=get_post_meta($id,'_cel_character_album',true);return is_array($a)?$a:[];}
 static function album_draft($id){
  if($id&&metadata_exists('post',$id,'_cel_character_album_draft'))return (array)get_post_meta($id,'_cel_character_album_draft',true);
  return self::album($id);
 }
 static function clean_album($rows){
  $out=[];foreach((array)$rows as $a){
   if(!is_array($a))continue;$im=absint($a['image']??0);if(!$im||!wp_attachment_is_image($im))continue;
   $row=['image'=>$im,'title'=>sanitize_text_field($a['title']??''),'description'=>sanitize_textarea_field($a['description']??'')];
   foreach(['categorie','saison','mois','evenement'] as $key)$row[$key]=array_values(array_unique(array_filter(array_map('absint',(array)($a[$key]??[])),fn($tid)=>$tid&&term_exists($tid,Celestin_Library::TAX[$key]))));
   $out[]=$row;
  }return $out;
 }
 static function save_album_ajax(){
  check_ajax_referer('cel_album_save','cel_album_nonce');
  $id=absint($_POST['character_id']??0);$p=get_post($id);
  if(!$id||!$p||$p->post_type!=='cel_personnage'||$p->post_status==='trash'||!current_user_can('edit_post',$id))wp_send_json_error('Enregistre d’abord la fiche personnage.',403);
  $mode=sanitize_key($_POST['album_mode']??'save');
  if(!in_array($mode,['save','publish'],true))wp_send_json_error('Action invalide.',400);
  $type=get_post_type_object('cel_personnage');
  if($mode==='publish'&&($p->post_status!=='publish'||!$type||!current_user_can($type->cap->publish_posts)))wp_send_json_error('Le personnage doit être publié avant de mettre son album en ligne.',400);
  $raw=json_decode(wp_unslash($_POST['album_json']??''),true);
  if(!is_array($raw))wp_send_json_error('Album invalide.',400);
  $album=self::clean_album($raw);
  update_post_meta($id,'_cel_character_album_draft',wp_slash($album));
  if($mode==='publish'){update_post_meta($id,'_cel_character_album',wp_slash($album));clean_post_cache($id);}
  wp_send_json_success(['draft_count'=>count($album),'public_count'=>count(self::album($id)),'changed'=>$album!==self::album($id)]);
 }
 static function album_box($p,$workshop=false){
  wp_enqueue_media();wp_nonce_field('cel_album_save','cel_album_nonce');
  $portrait=absint(get_post_meta($p->ID,'_cel_section_image_identite',true))?:($p->ID?get_post_thumbnail_id($p->ID):0);
  $portraitUrl=$portrait?wp_get_attachment_image_url($portrait,'medium_large'):'';
  echo '<div class="cel-album-main-portrait"'.(!$portraitUrl?' hidden':'').'><button type="button" class="cel-album-zoom" title="Voir en grand"><img class="cel-album-main-preview" src="'.esc_url($portraitUrl?:'').'" alt="Agrandir le portrait de référence"></button><div><strong>Portrait de référence</strong><small>Image principale · ajoutée automatiquement</small><button type="button" class="button cel-album-zoom-link">Voir en grand</button></div></div><dialog class="cel-album-zoom-dialog" aria-label="Portrait de référence"><div class="cel-album-zoom-head"><strong>Portrait de référence</strong><button type="button" class="button cel-album-zoom-close" aria-label="Fermer">×</button></div><img alt="Portrait de référence"></dialog>';
  echo '<p>Ajoute autant de photos que tu le souhaites, avec un titre, une description, des thèmes et des événements. Les photos apparaissent aussi dans la galerie de Fleuriville.</p><div id="cel-album-rows" data-term-nonce="'.esc_attr(wp_create_nonce('cel_draft_term')).'">';
  $photos=$workshop?self::album_draft($p->ID):self::album($p->ID);
  foreach($photos as $i=>$a)self::album_row($i,$a);
  echo '</div><button type="button" class="button button-primary" id="cel-album-add">+ Ajouter une photo</button>';
  if($workshop){
   echo '<input type="hidden" name="cel_album_workshop" value="1"><div class="cel-album-savebar"><span class="cel-album-save-state" role="status">'.($photos!==self::album($p->ID)?'Album enregistré · modifications privées':'Album photo').'</span><button type="button" class="button cel-album-save"'.(!$p->ID?' disabled':'').'>Enregistrer l’album</button>';
   if($p->post_status==='publish')echo '<button type="button" class="button button-primary cel-album-publish">Publier uniquement l’album</button>';
   if(!$p->ID)echo '<small>Enregistre d’abord le nouveau personnage.</small>';
   echo '</div>';
  }
  echo '<template id="cel-album-template">';
  self::album_row('INDEX',[]);echo '</template>';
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
  .cel-album-savebar .cel-album-publish{background:#75421f!important;color:#fff!important;border-color:#75421f!important}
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
   document.getElementById('cel-album-add').onclick=()=>{rows.insertAdjacentHTML('beforeend',template.innerHTML.replaceAll('INDEX',String(i++)))};
   const bar=rows.parentElement.querySelector('.cel-album-savebar');
   if(bar){
    const status=bar.querySelector('.cel-album-save-state'),buttons=[...bar.querySelectorAll('button')];let busy=false;
    const collect=()=>[...rows.querySelectorAll('.cel-album-row')].map(row=>{
     const image=Number(row.querySelector('input[type=hidden]').value||0),title=row.querySelector('input.widefat').value,description=row.querySelector('textarea').value;
     const item={image,title,description};for(const key of ['categorie','saison','mois','evenement'])item[key]=[...row.querySelectorAll('input[type=checkbox]:checked')].filter(el=>el.name.endsWith('['+key+'][]')).map(el=>Number(el.value));return item;
    });
    async function saveAlbum(mode){
     if(busy)return;const id=Number(editor.querySelector('[name=character_id]')?.value||0);if(!id)return;
     const album=collect();if(album.some(a=>!a.image&&(a.title.trim()||a.description.trim()))){status.textContent='Choisis une image pour chaque photo renseignée.';return;}
     if(mode==='publish'&&!confirm('Mettre en ligne uniquement les photos de cet album ? Le reste de la fiche ne sera pas modifié.'))return;
     const snapshot=new URLSearchParams(new FormData(editor));busy=true;buttons.forEach(b=>b.disabled=true);status.textContent='Enregistrement…';
     try{
      const body=new URLSearchParams({action:'cel_character_album_save',character_id:String(id),cel_album_nonce:editor.querySelector('[name=cel_album_nonce]').value,album_mode:mode,album_json:JSON.stringify(album)});
      const response=await fetch(ajaxurl,{method:'POST',credentials:'same-origin',body}),result=await response.json();if(!response.ok||!result.success)throw Error(typeof result.data==='string'?result.data:'Enregistrement impossible.');
      status.textContent=mode==='publish'?'Album publié':(result.data.changed?'Album enregistré · modifications privées':'Album enregistré');
      editor.dispatchEvent(new CustomEvent('cel:album-saved',{detail:{snapshot:[...snapshot].filter(([key])=>key.startsWith('cel_album[')),...result.data}}));
     }catch(error){status.textContent=error.message;}finally{busy=false;buttons.forEach(b=>b.disabled=false);}
    }
    bar.querySelector('.cel-album-save')?.addEventListener('click',()=>saveAlbum('save'));
    bar.querySelector('.cel-album-publish')?.addEventListener('click',()=>saveAlbum('publish'));
   }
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
   rows.addEventListener('keydown',e=>{if(e.key==='Enter'&&e.target.matches('.cel-album-term-name')){e.preventDefault();void addTerm(e.target.closest('.cel-album-term-create'));}});
   rows.addEventListener('click',e=>{
    const row=e.target.closest('.cel-album-row');if(!row)return;
    if(e.target.closest('.cel-album-term-add')){void addTerm(e.target.closest('.cel-album-term-create'));return;}
    if(e.target.matches('.cel-album-remove'))row.remove();
    if(e.target.matches('.cel-album-pick')){const media=wp.media({title:'Choisir une illustration',library:{type:'image'},multiple:false});media.on('select',()=>{const a=media.state().get('selection').first().toJSON();row.querySelector('input[type=hidden]').value=a.id;const im=row.querySelector('img');im.src=a.url;im.hidden=false});media.open()}
   });
  })();
  </script><?php
 }
 static function album_row($i,$a){
  $id=absint($a['image']??0);$n='cel_album['.$i.']';
  ?><div class="cel-album-row" style="display:grid;grid-template-columns:120px 1fr;gap:15px;padding:14px;border:1px solid #ead5bb;border-radius:10px;margin-bottom:12px;background:#fffaf4"><div><img style="width:100%;aspect-ratio:1;object-fit:contain" src="<?php echo esc_url($id?wp_get_attachment_image_url($id,'thumbnail'):''); ?>" <?php if(!$id)echo 'hidden'; ?>><input type="hidden" name="<?php echo esc_attr($n.'[image]'); ?>" value="<?php echo $id; ?>"><button type="button" class="button cel-album-pick">Choisir l’image</button></div><div><label>Nom de la photo<input class="widefat" name="<?php echo esc_attr($n.'[title]'); ?>" value="<?php echo esc_attr($a['title']??''); ?>"></label><p><label>Description<textarea class="widefat" rows="3" name="<?php echo esc_attr($n.'[description]'); ?>"><?php echo esc_textarea($a['description']??''); ?></textarea></label></p><?php foreach(['categorie'=>'Thèmes','saison'=>'Saisons','mois'=>'Mois','evenement'=>'Événements'] as $key=>$label):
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
  endforeach; ?><button type="button" class="button cel-album-remove">Retirer</button></div></div><?php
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
   $out=self::clean_album(wp_unslash($_POST['cel_album']??[]));
   if(!empty($_POST['cel_album_workshop']))update_post_meta($id,'_cel_character_album_draft',wp_slash($out));
   else update_post_meta($id,'_cel_character_album',wp_slash($out));
  }
  if($p->post_type==='cel_lieu'&&isset($_POST['cel_position_nonce'])&&wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['cel_position_nonce'])),'cel_position_save'))foreach(['x','y'] as $k){$v=$_POST['cel_pos_'.$k]??'';if(is_numeric($v))update_post_meta($id,'_cel_map_'.$k,max(0,min(100,(float)$v)));else delete_post_meta($id,'_cel_map_'.$k);}
 }
 static function photos($id,$filters=[]){
  foreach(self::album($id) as $a){
   foreach($filters as $key=>$term)if($term&&!in_array($term,array_map('absint',(array)($a[$key]??[])),true))continue 2;
   $url=wp_get_attachment_image_url($a['image'],'full');if(!$url)continue;
   echo '<figure class="cel-town-photo"><a href="'.esc_url($url).'" target="_blank" rel="noopener">'.wp_get_attachment_image($a['image'],'medium_large',false,['loading'=>'lazy']).'</a><figcaption><strong>'.esc_html($a['title']).'</strong><p>'.nl2br(esc_html($a['description'])).'</p>'.self::photo_tags($a).'<a href="'.esc_url(get_permalink($id)).'">'.esc_html(get_the_title($id)).'</a></figcaption></figure>';
  }
 }
 static function character_album($id){if(!self::album($id))return;echo '<section class="cel-detail-section"><h2>Mon album photo</h2><div class="cel-town-gallery">';self::photos($id);echo '</div></section>';}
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
  foreach(get_posts(['post_type'=>'cel_personnage','post_status'=>'publish','numberposts'=>-1]) as $p)self::photos($p->ID,$filters);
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
