<?php
if (!defined('ABSPATH')) exit;
final class Celestin_Drafts {
 const TYPE='cel_ebauche';
 const SLUG='cel-organisation-drafts';
 const META='_cel_draft_workspace';
 static function init(){
  add_action('init',[self::class,'register'],35);
  add_action('admin_menu',[self::class,'menu'],95);
  add_action('admin_post_cel_draft_save',[self::class,'save']);
  add_action('wp_ajax_cel_draft_term',[self::class,'create_term']);
 }
 static function register(){
  register_post_type(self::TYPE,['label'=>'Ébauches','public'=>false,'publicly_queryable'=>false,'show_ui'=>false,'show_in_rest'=>false,'rewrite'=>false,'supports'=>['title','editor','revisions'],'capabilities'=>['edit_post'=>'manage_options','read_post'=>'manage_options','delete_post'=>'manage_options'],'map_meta_cap'=>false]);
 }
 static function menu(){add_submenu_page('cel-organisation','Mes ébauches','Mes ébauches','manage_options',self::SLUG,[self::class,'render']);}
 static function url($args=[]){return add_query_arg(array_merge(['page'=>self::SLUG],$args),admin_url('admin.php'));}
 static function get($id){$p=get_post($id);return $p&&$p->post_type===self::TYPE?$p:null;}
 static function statuses(){return ['idea'=>'Idée / à développer','writing'=>'En rédaction','production'=>'En production','review'=>'À relire / à valider','ready'=>'Prêt à publier','published'=>'Publié','paused'=>'En pause'];}
 static function status($d){$key=$d['progress_status']??'idea';return isset(self::statuses()[$key])?$key:'idea';}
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
 static function clean($v){return wp_kses_post((string)$v);}
 static function media($id,$kind){$id=absint($id);$p=get_post($id);return $p&&$p->post_type==='attachment'&&str_starts_with((string)get_post_mime_type($id),$kind.'/')?$id:0;}
 static function save(){
  if(!current_user_can('manage_options'))wp_die('Accès refusé.');
  check_admin_referer('cel_draft_save');
  $v=wp_unslash($_POST);$id=absint($v['id']??0);$p=$id?self::get($id):null;
  if($id&&!$p)wp_die('Ébauche introuvable.');
  $d=$id?(array)get_post_meta($id,self::META,true):[];
  $tab=sanitize_key($v['tab']??'original');$action=sanitize_key($v['operation']??'save');
  if($action==='restore'){
   $key=sanitize_key($v['version']??'');$history=$d['history']??[];
   foreach($history as $h)if($h['id']===$key){
    $d['history'][]=['id'=>wp_generate_uuid4(),'date'=>current_time('mysql'),'tab'=>$h['tab'],'content'=>$h['tab']==='original'?$p->post_content:($d[$h['tab']]??'')];
    if($h['tab']==='original')wp_update_post(wp_slash(['ID'=>$id,'post_content'=>$h['content']]),true);
    else $d[$h['tab']]=$h['content'];
    break;
   }
   update_post_meta($id,self::META,wp_slash($d));wp_safe_redirect(self::url(['id'=>$id,'tab'=>$tab]));exit;
  }
  $title=sanitize_text_field($v['title']??($p?$p->post_title:'Nouvelle ébauche'));
  if($title==='')$title='Sans titre';
  $old=$p?$p->post_content:'';
  $body=$tab==='original'?self::clean($v['original']??''):$old;
  $post=['post_type'=>self::TYPE,'post_status'=>'private','post_title'=>$title,'post_content'=>$body];
  if($id)$post['ID']=$id;
  $id=wp_insert_post(wp_slash($post),true);if(is_wp_error($id))wp_die(esc_html($id->get_error_message()));
  if($tab==='original'&&$old!==$body)$d['history'][]=['id'=>wp_generate_uuid4(),'date'=>current_time('mysql'),'tab'=>'original','content'=>$old];
  if(in_array($tab,['audio','book'],true)){
   $before=$d[$tab]??'';
   if($action==='copy'&&!empty($d[$tab]))wp_die('Une adaptation existe déjà. Elle ne sera pas écrasée.');
   $after=$action==='copy'?$body:self::clean($v[$tab]??'');
   if($before!==$after)$d['history'][]=['id'=>wp_generate_uuid4(),'date'=>current_time('mysql'),'tab'=>$tab,'content'=>$before];
   $d[$tab]=$after;
   $d[$tab.'_notes']=sanitize_textarea_field($v['notes']??'');
   if($tab==='audio'){
    $files=[];foreach((array)($v['audio_files']??[]) as $i=>$a){$a=(array)$a;$mid=self::media($a['id']??0,'audio');if($mid)$files[]=['id'=>$mid,'note'=>sanitize_textarea_field($a['note']??'')];}
    $d['audio_files']=$files;
   }else{
    $pages=[];foreach((array)($v['pages']??[]) as $row){$row=(array)$row;$txt=self::clean($row['text']??'');$img=self::media($row['image']??0,'image');$note=sanitize_textarea_field($row['note']??'');if($txt!==''||$img||$note!=='')$pages[]=['text'=>$txt,'image'=>$img,'note'=>$note,'layout'=>($row['layout']??'')==='double'?'double':'single'];}
    $d['pages']=$pages;
   }
  }
  if($tab==='info'){
   foreach(['summary','idea','characters','setting','audience'] as $k)$d[$k]=sanitize_textarea_field($v[$k]??'');
   foreach(self::taxonomies() as $tax=>$label){$ids=[];foreach((array)($v['terms'][$tax]??[]) as $t){$t=absint($t);if(term_exists($t,$tax))$ids[]=$t;}$d['terms'][$tax]=$ids;}
  }
  if(isset($v['progress_status'])&&isset(self::statuses()[sanitize_key($v['progress_status'])]))$d['progress_status']=sanitize_key($v['progress_status']);
  $d['history']=array_slice($d['history']??[],-100);
  update_post_meta($id,self::META,wp_slash($d));
  wp_safe_redirect(self::url(['id'=>$id,'tab'=>$tab,'saved'=>1]));exit;
 }
 static function editor($value,$key){echo '<div class="cel-draft-font-control" style="display:flex;align-items:center;gap:8px;margin:14px 0 6px"><label for="cel-draft-font">Police de rédaction</label><select id="cel-draft-font"><option value="default">Police actuelle</option><option value="agenda">Agenda</option><option value="arial">Arial</option></select></div>';wp_editor($value,'cel_draft_'.$key,['textarea_name'=>$key,'media_buttons'=>false,'textarea_rows'=>18,'teeny'=>false,'quicktags'=>true]);echo '<p class="cel-wordcount" data-editor="cel_draft_'.esc_attr($key).'"></p>';}
 static function render(){
  if(!current_user_can('manage_options'))return;
  $id=absint($_GET['id']??0);$p=$id?self::get($id):null;
  $tabs=['original'=>'Texte original','audio'=>'Adaptation audio','book'=>'Adaptation livre','info'=>'Informations','history'=>'Versions'];
  $tab=sanitize_key($_GET['tab']??'original');if(!isset($tabs[$tab]))$tab='original';
  echo '<div class="wrap cel-drafts"><h1>Mes ébauches</h1><style>.cel-drafts{max-width:1280px}.cel-drafts h1{color:#8e4a20}.cel-drafts .draft-panel{background:white;border:1px solid #e6ddd3;border-radius:12px;padding:20px;margin-top:18px}.cel-drafts .draft-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px}.cel-drafts .draft-panel textarea:not(.wp-editor-area){width:100%;min-height:80px}.cel-drafts .draft-panel input[type=text]{width:100%}.cel-drafts .page-row{border:1px solid #e6ddd3;padding:12px;border-radius:8px;margin:12px 0}.cel-drafts .spread{display:grid;grid-template-columns:1fr 1fr;gap:2px;background:#d9d3ca;padding:8px;margin-top:8px}.cel-drafts .spread>div{background:white;padding:14px;min-height:150px;overflow-wrap:anywhere;white-space:pre-wrap}.cel-drafts .spread img{max-width:100%;height:auto}.cel-drafts .single{grid-template-columns:1fr}.cel-drafts .button-primary{background:#a85722;border-color:#a85722}@media(max-width:782px){.cel-drafts .spread{grid-template-columns:1fr}}</style>';
  if(!$p&&!isset($_GET['new'])){
   echo '<p><a class="button button-primary" href="'.esc_url(self::url(['new'=>1])).'">+ Nouvelle ébauche</a></p>';
   $status_filter=sanitize_key($_GET['progress']??'');
   $filter=absint($_GET['theme']??0);$terms=[];foreach(self::taxonomies() as $tax=>$label){$ts=get_terms(['taxonomy'=>$tax,'hide_empty'=>false]);if(!is_wp_error($ts))foreach($ts as $t)$terms[$t->term_id]=$t->name;}
   echo '<form method="get"><input type="hidden" name="page" value="'.esc_attr(self::SLUG).'"><select name="theme"><option value="0">Tous les thèmes et événements</option>';foreach($terms as $tid=>$name)echo '<option value="'.esc_attr($tid).'" '.selected($filter,$tid,false).'>'.esc_html($name).'</option>';echo '</select> <select name="progress" aria-label="Statut d’avancement"><option value="">Tous les statuts</option>';foreach(self::statuses() as $key=>$label)echo '<option value="'.esc_attr($key).'" '.selected($status_filter,$key,false).'>'.esc_html($label).'</option>';echo '</select> <button class="button">Filtrer</button></form><div class="draft-grid">';
   foreach(get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>-1,'orderby'=>'modified','order'=>'DESC']) as $row){
    $d=(array)get_post_meta($row->ID,self::META,true);$ids=[];foreach(($d['terms']??[]) as $a)$ids=array_merge($ids,(array)$a);if($filter&&!in_array($filter,$ids,true))continue;if(isset(self::statuses()[$status_filter])&&self::status($d)!==$status_filter)continue;
    echo '<article class="draft-panel"><h2><a href="'.esc_url(self::url(['id'=>$row->ID])).'">'.esc_html($row->post_title).'</a></h2><p><strong>Avancement : </strong>'.esc_html(self::statuses()[self::status($d)]).'</p><p>'.esc_html(wp_trim_words($d['summary']??$row->post_content,30)).'</p><p>'.esc_html(implode(' · ',array_intersect_key($terms,array_flip($ids)))).'</p><p>Modifié le '.esc_html(get_the_modified_date('d/m/Y H:i',$row)).'</p></article>';
   }echo '</div>';
   // Les anciennes listes restent consultables sans recréer des rubriques de production.
   if(class_exists('Celestin_Organisation')){
    $legacy=Celestin_Organisation::data();
    echo '<details class="draft-panel"><summary>Archives des anciennes tâches de production</summary><p>Anciennes listes conservées en lecture seule. La production se poursuit désormais dans les ébauches.</p>';
    foreach(['books'=>'Livres','audio'=>'Audios','gallery'=>'Illustrations annexes'] as $group=>$label){
     $rows=$legacy[$group]??[];if(!$rows)continue;
     echo '<h3>'.esc_html($label).'</h3><table class="widefat striped"><thead><tr><th>Tâche</th><th>Avancement</th><th>Échéance</th><th>Minutes</th><th>Notes</th></tr></thead><tbody>';
     foreach($rows as $r)echo '<tr><td>'.esc_html($r['name']??'').'</td><td>'.(!empty($r['done'])?'Terminée':'À faire').'</td><td>'.esc_html($r['date']??'').'</td><td>'.esc_html($r['minutes']??0).'</td><td>'.esc_html($r['notes']??'').'</td></tr>';
     echo '</tbody></table>';
    }
    echo '</details>';
   }
   echo '</div>';return;
  }
  $d=$p?(array)get_post_meta($id,self::META,true):[];if(!$p)$tab='original';
  echo '<p><a href="'.esc_url(self::url()).'">← Toutes mes ébauches</a></p>';
  if(isset($_GET['saved']))echo '<div class="notice notice-success"><p>Ébauche enregistrée.</p></div>';
  if($p){echo '<nav class="nav-tab-wrapper">';foreach($tabs as $k=>$label)echo '<a class="nav-tab '.($tab===$k?'nav-tab-active':'').'" href="'.esc_url(self::url(['id'=>$id,'tab'=>$k])).'">'.esc_html($label).'</a>';echo '</nav>';}
  echo '<div class="draft-panel"><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
  wp_nonce_field('cel_draft_save');echo '<input type="hidden" name="action" value="cel_draft_save"><input type="hidden" name="id" value="'.esc_attr($id).'"><input type="hidden" name="tab" value="'.esc_attr($tab).'"><label>Titre <input type="text" name="title" value="'.esc_attr($p?$p->post_title:'').'"></label>';
  if($tab!=='history'){
   echo '<p><label for="cel-draft-progress"><strong>Statut d’avancement</strong></label> <select id="cel-draft-progress" name="progress_status">';
   foreach(self::statuses() as $key=>$label)echo '<option value="'.esc_attr($key).'" '.selected(self::status($d),$key,false).'>'.esc_html($label).'</option>';
   echo '</select></p>';
  }
  if($tab==='original')self::editor($p?$p->post_content:'','original');
  if($tab==='audio'||$tab==='book'){
   echo '<p>Cette adaptation est indépendante du texte original.</p>';
   if(empty($d[$tab]))echo '<button name="operation" value="copy" class="button">Dupliquer le texte original</button>';
   self::editor($d[$tab]??'',$tab);
   echo '<label>Annotations et commentaires<textarea name="notes">'.esc_textarea($d[$tab.'_notes']??'').'</textarea></label>';
   if($tab==='audio'){
    echo '<p>Balises de narration : [pause], [whispers], [laughs] – à adapter au modèle ElevenLabs utilisé.</p><button type="button" class="button" id="cel-copy-script">Copier le texte audio</button><h2>Fichiers audio et notes</h2><div id="cel-audio-rows">';
    foreach(array_merge($d['audio_files']??[],[['id'=>0,'note'=>'']]) as $i=>$a)self::audio_row($i,$a);
    echo '</div><button type="button" class="button" id="cel-add-audio">+ Fichier audio</button>';
   }else{
    echo '<h2>Chemin de fer</h2><p>Sélectionne un passage dans le texte, puis ajoute-le comme page ou double page. Les blocs sont indépendants du texte principal.</p><button type="button" class="button" id="cel-add-page">+ Section / illustration</button><div id="cel-page-rows">';
    foreach($d['pages']??[] as $i=>$row)self::page_row($i,$row);
    echo '</div>';
   }
  }
  if($tab==='info'){
   echo '<style>.cel-drafts .info-grid{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);gap:20px;margin-top:20px;align-items:start}.cel-drafts .info-card{border:1px solid #e8dfd6;border-radius:12px;padding:18px;background:#fff}.cel-drafts .info-card h2{margin:0 0 6px;color:#8e4a20;font-size:17px}.cel-drafts .info-card .hint{color:#746b63;margin:0 0 16px}.cel-drafts .info-field{display:block;margin:0 0 14px;font-weight:600}.cel-drafts .info-field textarea{display:block;margin-top:5px;font-weight:400;min-height:44px!important;border-color:#d8d0c7;border-radius:7px}.cel-drafts .info-card .long textarea{min-height:100px!important}.cel-drafts .tax-group{padding:13px 0;border-bottom:1px solid #eee6de}.cel-drafts .tax-group:last-child{border:0}.cel-drafts .tax-group legend{font-weight:600;color:#514236}.cel-drafts .tax-chips{display:flex;flex-wrap:wrap;gap:6px;margin:9px 0}.cel-drafts .tax-chip{display:inline-flex;align-items:center;gap:4px;padding:6px 10px;border:1px solid #ded5cb;border-radius:20px;background:#faf8f5;cursor:pointer}.cel-drafts .tax-chip:has(input:checked){background:#fff0df;border-color:#e98932;color:#8e4a20}.cel-drafts .tax-chip input{margin:0;width:14px;height:14px}.cel-drafts .tax-add{display:flex;gap:6px;align-items:center}.cel-drafts .tax-add input{flex:1;min-width:0}.cel-drafts .tax-message{display:block;color:#8e4a20;font-size:12px;margin-top:5px}.cel-drafts .tax-search{margin:5px 0}.cel-drafts .tax-chip[hidden]{display:none}@media(max-width:900px){.cel-drafts .info-grid{grid-template-columns:1fr}}</style>';
   echo '<div class="info-grid"><section class="info-card"><h2>À propos de l’histoire</h2><p class="hint">Les informations de travail et le futur résumé du site.</p>';
   foreach(['summary'=>'Résumé','idea'=>'Idée / scénario','characters'=>'Personnages','setting'=>'Lieux','audience'=>'Public / âge'] as $k=>$label)echo '<label class="info-field '.(in_array($k,['summary','idea'],true)?'long':'').'">'.esc_html($label).'<textarea rows="'.(in_array($k,['summary','idea'],true)?4:2).'" name="'.esc_attr($k).'">'.esc_textarea($d[$k]??'').'</textarea></label>';
   echo '</section><section class="info-card"><h2>Classement de l’histoire</h2><p class="hint">Les catégories sont partagées avec les contenus du site.</p>';
   foreach(self::taxonomies() as $tax=>$label){
    echo '<fieldset class="tax-group" data-tax="'.esc_attr($tax).'" data-nonce="'.esc_attr(wp_create_nonce('cel_draft_term')).'"><legend>'.esc_html($label).'</legend><input class="tax-search" type="search" placeholder="Rechercher…" aria-label="'.esc_attr('Rechercher : '.$label).'"><div class="tax-chips">';
    $ts=get_terms(['taxonomy'=>$tax,'hide_empty'=>false]);if(!is_wp_error($ts))foreach($ts as $t)echo '<label class="tax-chip"><input type="checkbox" name="terms['.esc_attr($tax).'][]" value="'.esc_attr($t->term_id).'" '.checked(in_array((int)$t->term_id,array_map('intval',$d['terms'][$tax]??[]),true),true,false).'><span>'.esc_html($t->name).'</span></label>';
    echo '</div><div class="tax-add"><input class="tax-new" type="text" placeholder="Nouveau nom…" maxlength="150" aria-label="'.esc_attr('Ajouter : '.$label).'"><button type="button" class="button tax-create">+ Ajouter</button></div><span class="tax-message" role="status"></span></fieldset>';
   }echo '</section></div>';
  }
  if($tab==='history'){
   echo '<h2>Versions datées</h2>';foreach(array_reverse($d['history']??[]) as $h)echo '<details><summary>'.esc_html($h['date'].' · '.($tabs[$h['tab']]??$h['tab'])).'</summary><div>'.wp_kses_post($h['content']).'</div><button type="submit" class="button" name="version" value="'.esc_attr($h['id']).'" onclick="this.form.operation.value=\'restore\'">Restaurer cette version</button></details>';
   echo '<input type="hidden" name="operation" value="restore">';
  }else echo '<p><button class="button button-primary" name="operation" value="save">Enregistrer</button></p>';
  echo '</form></div></div>';
  if(in_array($tab,['audio','book'],true))wp_enqueue_media();
  self::script();
 }
 static function audio_row($i,$a){echo '<div class="page-row"><input type="hidden" class="media-id" name="audio_files['.esc_attr($i).'][id]" value="'.esc_attr($a['id']).'"><button type="button" class="button cel-media" data-kind="audio">Choisir un fichier audio</button><span class="media-name">'.esc_html($a['id']?get_the_title($a['id']):'').'</span>';if($a['id'])echo wp_audio_shortcode(['src'=>wp_get_attachment_url($a['id'])]);echo '<textarea name="audio_files['.esc_attr($i).'][note]" placeholder="Commentaires, corrections, version…">'.esc_textarea($a['note']).'</textarea><button type="button" class="button cel-remove">Retirer</button></div>';}
 static function page_row($i,$r){$n='pages['.$i.']';echo '<div class="page-row"><strong class="page-label">Section '.esc_html($i+1).'</strong> <select class="page-layout" name="'.esc_attr($n.'[layout]').'"><option value="single" '.selected($r['layout'],'single',false).'>Page simple</option><option value="double" '.selected($r['layout'],'double',false).'>Double page</option></select><textarea class="page-text" name="'.esc_attr($n.'[text]').'" placeholder="Passage du texte">'.esc_textarea(wp_strip_all_tags($r['text'])).'</textarea><input type="hidden" class="media-id" name="'.esc_attr($n.'[image]').'" value="'.esc_attr($r['image']).'"><button type="button" class="button cel-media" data-kind="image">Associer une illustration</button><textarea name="'.esc_attr($n.'[note]').'" placeholder="Consignes illustration">'.esc_textarea($r['note']).'</textarea><div class="spread '.($r['layout']==='single'?'single':'').'"><div class="page-preview">'.esc_html(wp_strip_all_tags($r['text'])).'</div><div class="media-preview">'.($r['image']?wp_get_attachment_image($r['image'],'medium'):'Illustration à ajouter').'</div></div><button type="button" class="button cel-remove">Retirer</button> <button type="button" class="button cel-up">↑</button> <button type="button" class="button cel-down">↓</button></div>';}
 static function script(){?>
 <script>
 document.addEventListener('DOMContentLoaded',()=>{
 const root=document.querySelector('.cel-drafts');if(!root)return;
 function ed(){return window.tinymce&&tinymce.activeEditor}
 function count(){root.querySelectorAll('.cel-wordcount').forEach(el=>{const e=window.tinymce&&tinymce.get(el.dataset.editor);const raw=e&&!e.isHidden()?e.getContent({format:'text'}):document.getElementById(el.dataset.editor).value;const doc=new DOMParser().parseFromString(raw,'text/html');const s=(doc.body.textContent||'').trim();el.textContent=(s?s.split(/\s+/).length:0)+' mots';});}
 root.querySelectorAll('.tax-group').forEach(group=>{
 const search=group.querySelector('.tax-search'), chips=group.querySelector('.tax-chips'), field=group.querySelector('.tax-new'), button=group.querySelector('.tax-create'), msg=group.querySelector('.tax-message');
 search.addEventListener('input',()=>{let q=search.value.toLocaleLowerCase();chips.querySelectorAll('.tax-chip').forEach(c=>c.hidden=!c.textContent.toLocaleLowerCase().includes(q));});
 async function create(){let name=field.value.trim();if(!name){field.focus();return;}button.disabled=true;msg.textContent='Création…';try{
 const body=new URLSearchParams({action:'cel_draft_term',nonce:group.dataset.nonce,taxonomy:group.dataset.tax,name});
 const res=await fetch(ajaxurl,{method:'POST',credentials:'same-origin',body});const json=await res.json();if(!json.success)throw new Error(typeof json.data==='string'?json.data:'Création impossible');
 const t=json.data;let existing=Array.from(chips.querySelectorAll('input')).find(x=>x.value===String(t.id));
 if(existing)existing.checked=true;else{let label=document.createElement('label');label.className='tax-chip';let input=document.createElement('input');input.type='checkbox';input.name='terms['+group.dataset.tax+'][]';input.value=t.id;input.checked=true;let span=document.createElement('span');span.textContent=t.name;label.append(input,span);chips.append(label);}
 field.value='';search.value='';search.dispatchEvent(new Event('input'));msg.textContent='Catégorie créée et sélectionnée. Enregistre l’ébauche pour conserver la sélection.';
 }catch(e){msg.textContent=e.message;}finally{button.disabled=false;}}
 button.addEventListener('click',create);field.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();create();}});
 });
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
 const resizeBoundEditors=new WeakSet();
 function resizeDraftEditors(){
  applyDraftFont();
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
   // Ne pas se baser sur documentElement.scrollHeight : il peut suivre
   // la hauteur de l'iframe et l'agrandir indéfiniment.
   body.style.height='auto';
   body.style.minHeight='0';
   body.style.overflowY='hidden';
   doc.documentElement.style.overflowY='hidden';
   const desired=Math.max(420,Math.ceil(body.scrollHeight)+24);
   if(Math.abs(frame.offsetHeight-desired)>3)frame.style.height=desired+'px';
  });
 }
 let resizePending=false;
 function scheduleDraftResize(){
  if(resizePending)return;
  resizePending=true;
  requestAnimationFrame(()=>{resizePending=false;resizeDraftEditors();});
 }
 function bindDraftEditors(){
  if(!window.tinymce)return;
  root.querySelectorAll('.cel-wordcount').forEach(marker=>{
   const editor=tinymce.get(marker.dataset.editor);
   if(!editor||resizeBoundEditors.has(editor))return;
   resizeBoundEditors.add(editor);
   editor.on('init SetContent change input keyup Paste Undo Redo NodeChange',scheduleDraftResize);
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
 document.getElementById('cel-add-audio')?.addEventListener('click',()=>{let n=next++;add(audio,'<div class="page-row"><input type="hidden" class="media-id" name="audio_files['+n+'][id]"><button type="button" class="button cel-media" data-kind="audio">Choisir un fichier audio</button><span class="media-name"></span><textarea name="audio_files['+n+'][note]" placeholder="Commentaires"></textarea><button type="button" class="button cel-remove">Retirer</button></div>');});
 document.getElementById('cel-add-page')?.addEventListener('mousedown',e=>e.preventDefault());
 document.getElementById('cel-add-page')?.addEventListener('click',()=>{let n=next++;let editor=ed();let area=document.getElementById('cel_draft_book');let selected=editor&&!editor.isHidden()?editor.selection.getContent({format:'text'}):area.value.substring(area.selectionStart,area.selectionEnd);let row=add(pages,'<div class="page-row"><strong>Nouvelle section</strong> <select class="page-layout" name="pages['+n+'][layout]"><option value="single">Page simple</option><option value="double">Double page</option></select><textarea class="page-text" name="pages['+n+'][text]" placeholder="Passage du texte"></textarea><input type="hidden" class="media-id" name="pages['+n+'][image]"><button type="button" class="button cel-media" data-kind="image">Associer une illustration</button><textarea name="pages['+n+'][note]" placeholder="Consignes illustration"></textarea><div class="spread single"><div class="page-preview"></div><div class="media-preview">Illustration à ajouter</div></div><button type="button" class="button cel-remove">Retirer</button> <button type="button" class="button cel-up">↑</button> <button type="button" class="button cel-down">↓</button></div>');row.querySelector('.page-text').value=selected;row.querySelector('.page-preview').textContent=selected;});
 document.getElementById('cel-copy-script')?.addEventListener('click',async e=>{let editor=window.tinymce&&tinymce.get('cel_draft_audio');let val=editor&&!editor.isHidden()?editor.getContent({format:'text'}):document.getElementById('cel_draft_audio').value;try{await navigator.clipboard.writeText(val);e.target.textContent='Copié !'}catch(err){alert('Copie indisponible : sélectionne le texte manuellement.')}});
 root.addEventListener('click',e=>{let b=e.target.closest('button');if(!b)return;let row=b.closest('.page-row');if(!row)return;
 if(b.classList.contains('cel-remove')){row.remove();return}
 if(b.classList.contains('cel-up')&&row.previousElementSibling)row.parentNode.insertBefore(row,row.previousElementSibling);
 if(b.classList.contains('cel-down')&&row.nextElementSibling)row.parentNode.insertBefore(row.nextElementSibling,row);
 if(b.classList.contains('cel-media')){if(!window.wp?.media)return;let kind=b.dataset.kind;let f=wp.media({title:'Choisir un fichier',library:{type:kind},multiple:false});f.on('select',()=>{let a=f.state().get('selection').first().toJSON();row.querySelector('.media-id').value=a.id;let preview=row.querySelector('.media-preview');if(preview){let img=document.createElement('img');img.src=a.url;preview.replaceChildren(img)}let name=row.querySelector('.media-name');if(name)name.textContent=a.title;});f.open();}
 });
 root.addEventListener('input',e=>{let row=e.target.closest('.page-row');if(!row)return;if(e.target.matches('.page-text'))row.querySelector('.page-preview').textContent=e.target.value;if(e.target.matches('.page-layout'))row.querySelector('.spread').classList.toggle('single',e.target.value==='single');});
 });
 </script>
 <?php }
}
Celestin_Drafts::init();
