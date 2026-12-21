<?php
if (!defined('ABSPATH')) exit;
final class Celestin_Review_Tasks {
 const TYPE='cel_review_task';
 const META='_cel_review_task';
 const LABELS=['original'=>'Texte original','adapt_audio'=>'Texte adapté audio','adapt_book'=>'Texte adapté livre','full'=>'Histoire audio','summary'=>'Résumé écrit','summary_audio'=>'Résumé audio','book'=>'Livre illustré','book_summary'=>'Résumé du livre','book_audio'=>'Résumé audio du livre','categories'=>'Catégories et classement'];
 const STATES=['todo'=>'À faire','working'=>'En cours','done'=>'Terminée','cancelled'=>'Annulée'];
 const GRADES=['À reprendre entièrement','Très insuffisant','Insuffisant','Nombreuses corrections','À retravailler','Moyen','Assez bien','Bien','Très bien','Presque parfait','Excellent — rien à revoir'];
 static function init(): void {
  add_action('init',[self::class,'register'],-1);
  add_action('wp_ajax_cel_review_send',[self::class,'send']);
  add_action('admin_footer',[self::class,'admin_editor']);
  add_action('cel_review_reminders',[self::class,'remind']);
  add_action('init',static function(){if(!wp_next_scheduled('cel_review_reminders'))wp_schedule_event(time()+60,'hourly','cel_review_reminders');},20);
 }
 static function register(): void {
  register_post_type(self::TYPE,['public'=>false,'publicly_queryable'=>false,'show_ui'=>false,'show_in_rest'=>false,'rewrite'=>false,'query_var'=>false,'supports'=>['title'],'capabilities'=>['edit_post'=>'manage_options','read_post'=>'manage_options','delete_post'=>'manage_options'],'map_meta_cap'=>false]);
 }
 static function get($id,$person=''): array {
  if(get_post_type($id)!==self::TYPE||get_post_status($id)!=='private')return [];
  $t=get_post_meta($id,self::META,true);
  if(!is_array($t)||!isset($t['person'],$t['kind'],$t['state'])||($person&&($t['person']!==$person||$t['state']==='cancelled')))return [];
  $t['id']=(int)$id;return $t;
 }
 static function list($person=''): array {
  $ids=get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>-1,'fields'=>'ids','orderby'=>'date','order'=>'DESC','suppress_filters'=>true]);
  $out=[];foreach($ids as $id){$t=self::get($id,$person);if($t)$out[]=$t;}return $out;
 }
 static function store($id,$old,$new): bool {
  unset($old['id'],$new['id']);
  return (bool)update_post_meta($id,self::META,wp_slash($new),$old);
 }
 static function plain($s): string {
  $s=preg_replace('~<span\b[^>]*class=["\'][^"\']*cel-book-scene-marker[^"\']*["\'][^>]*>.*?</span>~is','',$s);
  $s=preg_replace('~<br\s*/?>|</(?:p|div|li|h[1-6]|blockquote)>~i',"\n",$s);
  $s=html_entity_decode(wp_strip_all_tags($s),ENT_QUOTES|ENT_HTML5,'UTF-8');
  return trim(preg_replace("/\n{3,}/","\n\n",str_replace(["\r\n","\r"],"\n",$s)));
 }
 static function media($id,$mime): array {
  $id=absint($id);$actual=(string)get_post_mime_type($id);
  if(get_post_type($id)!=='attachment'||($mime==='audio/'?!str_starts_with($actual,$mime):$actual!==$mime))return [];
  $path=get_attached_file($id);$root=realpath(wp_get_upload_dir()['basedir']);$real=$path?realpath($path):false;
  if(!$root||!$real||!str_starts_with($real,$root.DIRECTORY_SEPARATOR)||!is_file($real)||!is_readable($real))return [];
  return ['id'=>$id,'mime'=>$actual,'hash'=>hash_file('sha256',$real),'bytes'=>filesize($real),'name'=>sanitize_file_name(basename($real))];
 }
 static function audio_choices($d,$kind): array {
  $out=[];
  if($kind==='book_audio'){
   foreach((array)($d['book_workspace']['audios']??[]) as $id){$id=absint($id);if($id&&str_starts_with((string)get_post_mime_type($id),'audio/'))$out[$id]=get_the_title($id);}
  }else{
   foreach(array_reverse((array)($d['audio_files']??[])) as $a){$id=absint($a['id']??0);if($id&&Celestin_Drafts::audio_role($a)===($kind==='full'?'full':'summary')){$info=Celestin_Audio_Studio::export_info($id);$out[$id]=implode(' · ',array_filter([get_the_title($id),$info['version']??'',$info['date']??'']));}}
  }
  return $out;
 }
 static function deadline($raw): int {
  if(!is_string($raw)||$raw==='')return 0;
  $dt=DateTimeImmutable::createFromFormat('!Y-m-d',$raw,new DateTimeZone('Europe/Paris'));
  if(!$dt||$dt->format('Y-m-d')!==$raw)return -1;
  return $dt->setTime(23,59,59)->getTimestamp();
 }
 static function remaining($deadline): string {
  if(!$deadline)return '';
  $diff=$deadline-time();
  if($diff<=0)return 'Échéance dépassée';
  $h=(int)ceil($diff/3600);
  if($h>=48)return 'J-'.(int)ceil($diff/86400);
  if($h>=24)return 'Encore 1 j '.($h-24).' h';
  return 'Encore '.$h.' h';
 }
 static function snapshot($story,$d,$kind,$selected): array {
  $b=(array)($d['book_workspace']??[]);$text='';$media=[];$pages=0;$categories=[];
  switch($kind){
   case 'original':$text=self::plain($story->post_content);break;
   case 'adapt_audio':$text=self::plain($d['audio']??'');break;
   case 'adapt_book':$text=self::plain($d['book']??'');break;
   case 'summary':$text=self::plain($d['summary']??'');break;
   case 'book_summary':$text=self::plain($b['backtext']??'');break;
   case 'categories':
    foreach((array)($d['terms']??[]) as $tax=>$ids){$obj=get_taxonomy($tax);if(!$obj)continue;$names=[];foreach((array)$ids as $id){$term=get_term(absint($id),$tax);if($term&&!is_wp_error($term))$names[]=$term->name;}if($names)$categories[]=($obj->labels->singular_name??$tax).' : '.implode(', ',$names);}
    $text=implode("\n",$categories);break;
   case 'full':case 'summary_audio':case 'book_audio':
    $choices=self::audio_choices($d,$kind);if(!$selected||!isset($choices[$selected]))return [];
    $media=self::media($selected,'audio/');
    $text=self::plain($kind==='full'?($d['audio']??''):($kind==='book_audio'?($b['backtext']??''):($d['summary']??'')));
    if(!$media)return [];break;
   case 'book':
    $allowed=array_map('absint',(array)($b['pdfs']??[]));if(!$selected||!in_array($selected,$allowed,true))return [];
    $media=self::media($selected,'application/pdf');if(!$media)return [];
    $pages=max(1,min(1000,absint($b['detected']??0)?:absint($b['pages']??0)?:count((array)($b['physical_pages']??[]))));break;
  }
  if($text===''&&!$media)return [];
  return ['text'=>$text,'media'=>$media,'pages'=>$pages];
 }
 static function send(): void {
  check_ajax_referer('cel_review_send','nonce');
  if(!current_user_can('manage_options'))wp_send_json_error(['message'=>'Accès refusé.'],403);
  $id=absint($_POST['story']??0);$story=Celestin_Drafts::get($id);
  $kind=sanitize_key($_POST['kind']??'');$person=sanitize_key($_POST['person']??'');
  if(!$story||!current_user_can('edit_post',$id)||!isset(self::LABELS[$kind],Celestin_Review_App::PEOPLE[$person])||Celestin_Review_App::disabled($person))wp_send_json_error(['message'=>'Histoire, contenu ou profil indisponible.'],400);
  $deadline=self::deadline(wp_unslash($_POST['deadline']??''));
  if($deadline<0||($deadline&&$deadline<time()))wp_send_json_error(['message'=>'Choisis une échéance à venir.'],400);
  $d=(array)get_post_meta($id,Celestin_Drafts::META,true);
  $snapshot=self::snapshot($story,$d,$kind,absint($_POST['media']??0));
  if(!$snapshot)wp_send_json_error(['message'=>'Enregistre le texte ou choisis un fichier exporté disponible avant l’envoi.'],400);
  $version=hash('sha256',wp_json_encode($snapshot));
  foreach(self::list($person) as $existing){
   if((int)$existing['story']===$id&&$existing['kind']===$kind&&$existing['version']===$version&&in_array($existing['state'],['todo','working'],true))wp_send_json_error(['message'=>'Cette version est déjà en cours de relecture pour ce profil.'],409);
  }
  $task=['story'=>$id,'title'=>$story->post_title,'person'=>$person,'kind'=>$kind,'state'=>'todo','created'=>time(),'deadline'=>$deadline,'version'=>$version,'snapshot'=>$snapshot,'comments'=>[],'grade'=>null,'verdict'=>'','general'=>'','finished'=>0];
  $tid=wp_insert_post(wp_slash(['post_type'=>self::TYPE,'post_status'=>'private','post_title'=>$story->post_title.' — '.self::LABELS[$kind]]),true);
  if(is_wp_error($tid)||!$tid)wp_send_json_error(['message'=>'Création impossible.'],500);
  if(!add_post_meta($tid,self::META,wp_slash($task),true)){wp_delete_post($tid,true);wp_send_json_error(['message'=>'Enregistrement impossible.'],500);}
  $message='Une nouvelle relecture t’attend'.($deadline?' · '.self::remaining($deadline):'').'.';
  $result=Celestin_Review_Push::send($person,$message,(int)$tid);
  wp_send_json_success(['id'=>$tid,'message'=>'Envoyé à '.Celestin_Review_App::PEOPLE[$person].'. '.($result[0]?'Notification envoyée.':'Demande enregistrée ; notification non confirmée.')]);
 }
 static function reminder_message($tasks): string {
  $count=count($tasks);$deadlines=array_values(array_filter(array_column($tasks,'deadline')));$deadline=$deadlines?min($deadlines):0;
  return $count.' relecture'.($count>1?'s':'').' à terminer'.($deadline?' · '.self::remaining($deadline):'').'.';
 }
 static function remind(): void {
  $local=new DateTimeImmutable('now',new DateTimeZone('Europe/Paris'));
  if((int)$local->format('G')<9)return;
  $day=$local->format('Y-m-d');
  foreach(Celestin_Review_App::PEOPLE as $person=>$name){
   if(!Celestin_Review_Push::record($person))continue;
   $key=Celestin_Review_App::key('reminder_day',$person);$old=get_option($key,'');
   if($old===$day)continue;
   $tasks=array_values(array_filter(self::list($person),static fn($t)=>in_array($t['state'],['todo','working'],true)));
   if(!$tasks)continue;
   // Atomic per-day claim; at most one reminder attempt per profile and date.
   if($old===''){if(!add_option($key,$day,'',false))continue;}elseif(!Celestin_Review_App::replace_record($key,$old,$day))continue;
   Celestin_Review_Push::send($person,self::reminder_message($tasks),count($tasks)===1?$tasks[0]['id']:0);
  }
 }
 static function client_task($t): array {
  if(!empty($t['snapshot']['media']))$t['snapshot']['media']=array_intersect_key($t['snapshot']['media'],array_flip(['mime','name']));
  unset($t['version'],$t['person'],$t['story']);
  return $t;
 }
 static function api($person): void {
  if(!$person||!Celestin_Review_App::account($person)||($_SERVER['REQUEST_METHOD']??'')!=='POST'||!Celestin_Review_App::origin_ok())wp_send_json_error(['message'=>'Connexion requise.'],403);
  $id=absint($_POST['id']??0);$t=self::get($id,$person);
  if(!$t)wp_send_json_error(['message'=>'Relecture introuvable.'],404);
  $action=sanitize_key($_POST['op']??'');$new=$t;
  if($action==='start'&&$t['state']==='todo')$new['state']='working';
  elseif($t['state']==='done')wp_send_json_error(['message'=>'Cette relecture est terminée.'],409);
  elseif($action==='comment'){
   $comment=sanitize_textarea_field(wp_unslash($_POST['comment']??''));$kind=sanitize_key($_POST['anchor']??'general');
   if(trim($comment)===''||mb_strlen($comment)>4000||count($t['comments'])>=500)wp_send_json_error(['message'=>'Commentaire vide ou trop long.'],400);
   $entry=['id'=>wp_generate_uuid4(),'kind'=>$kind,'comment'=>$comment,'date'=>time()];
   if($kind==='text'){
    $start=absint($_POST['start']??0);$end=absint($_POST['end']??0);
    $utf=mb_convert_encoding($t['snapshot']['text'],'UTF-16LE','UTF-8');
    if($end<=$start||$end*2>strlen($utf))wp_send_json_error(['message'=>'Sélection invalide.'],400);
    $quote=mb_convert_encoding(substr($utf,$start*2,($end-$start)*2),'UTF-8','UTF-16LE');
    if($quote!==wp_unslash($_POST['quote']??''))wp_send_json_error(['message'=>'Sélection modifiée. Surligne de nouveau.'],400);
    $entry+=['start'=>$start,'end'=>$end,'quote'=>$quote];
   }elseif($kind==='time'){
    if(!str_starts_with($t['snapshot']['media']['mime']??'','audio/'))wp_send_json_error(['message'=>'Audio indisponible.'],400);
    $entry['time']=round(max(0,min(86400,(float)($_POST['time']??0))),3);
   }elseif($kind==='page'){
    $page=absint($_POST['page']??0);
    if($page<1||$page>$t['snapshot']['pages'])wp_send_json_error(['message'=>'Page invalide.'],400);
    $entry['page']=$page;
   }elseif($kind!=='general')wp_send_json_error(['message'=>'Type de commentaire invalide.'],400);
   $new['comments'][]=$entry;$new['state']='working';
  }elseif($action==='finish'){
   $grade=filter_var($_POST['grade']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10]]);
   $verdict=sanitize_key($_POST['verdict']??'');
   if($grade===false||$grade===null||!in_array($verdict,['approved','correction'],true))wp_send_json_error(['message'=>'Choisis une note et un avis final.'],400);
   $new['grade']=$grade;$new['verdict']=$verdict;$new['general']=mb_substr(sanitize_textarea_field(wp_unslash($_POST['general']??'')),0,4000);$new['state']='done';$new['finished']=time();
  }elseif($action!=='start')wp_send_json_error(['message'=>'Action invalide.'],400);
  if($new!==$t&&!self::store($id,$t,$new))wp_send_json_error(['message'=>'La relecture a changé. Recharge la page.'],409);
  wp_send_json_success(['task'=>self::client_task($new)]);
 }
 static function media_route($person): void {
  $id=absint($_GET['task']??0);$t=$person&&Celestin_Review_App::account($person)?self::get($id,$person):[];
  if(!$t||empty($t['snapshot']['media'])){status_header(404);exit;}
  $m=$t['snapshot']['media'];$now=self::media($m['id'],str_starts_with($m['mime'],'audio/')?'audio/':$m['mime']);
  if(!$now||!hash_equals($m['hash'],$now['hash'])){status_header(410);exit;}
  $file=get_attached_file($m['id']);$size=(int)$m['bytes'];$from=0;$to=$size-1;
  $range=$_SERVER['HTTP_RANGE']??'';
  if($range){
   if(!preg_match('/^bytes=(\d*)-(\d*)$/D',$range,$match)||($match[1]===''&&$match[2]==='')){status_header(416);header('Content-Range: bytes */'.$size);exit;}
   if($match[1]==='')$from=max(0,$size-(int)$match[2]);else{$from=(int)$match[1];if($match[2]!=='')$to=min($to,(int)$match[2]);}
   if($from>$to||$from>=$size){status_header(416);header('Content-Range: bytes */'.$size);exit;}
   status_header(206);header('Content-Range: bytes '.$from.'-'.$to.'/'.$size);
  }
  header('Content-Type: '.$m['mime']);header('Accept-Ranges: bytes');header('Content-Length: '.($to-$from+1));header('Content-Disposition: inline; filename="'.str_replace('"','',$m['name']).'"');
  if(($_SERVER['REQUEST_METHOD']??'')==='HEAD')exit;
  while(ob_get_level()>0)ob_end_clean();
  $fp=fopen($file,'rb');if(!$fp)exit;fseek($fp,$from);$left=$to-$from+1;
  while($left>0&&!feof($fp)&&!connection_aborted()){$buf=fread($fp,min(65536,$left));if($buf===false||$buf==='')break;echo $buf;$left-=strlen($buf);}
  fclose($fp);exit;
 }
 static function admin_editor(): void {
  if(!current_user_can('manage_options')||($_GET['page']??'')!==Celestin_Drafts::SLUG)return;
  $id=absint($_GET['id']??0);$story=Celestin_Drafts::get($id);if(!$story)return;
  $d=(array)get_post_meta($id,Celestin_Drafts::META,true);
  $choices=[];foreach(['full','summary_audio','book_audio'] as $k)$choices[$k]=self::audio_choices($d,$k);
  $choices['book']=[];foreach((array)($d['book_workspace']['pdfs']??[]) as $mid)if(get_post_mime_type($mid)==='application/pdf')$choices['book'][$mid]=get_the_title($mid);
  $people=[];foreach(Celestin_Review_App::PEOPLE as $key=>$name)if(!Celestin_Review_App::disabled($key))$people[]=['id'=>$key,'name'=>$name,'avatar'=>wp_get_attachment_image_url(absint(Celestin_Review_App::profiles()[$key]??0),'thumbnail')?:''];
  $tasks=array_values(array_filter(self::list(),static fn($t)=>(int)$t['story']===$id&&$t['state']!=='cancelled'));
  $recent=[];foreach($tasks as $t)if(!isset($recent[$t['kind']]))$recent[$t['kind']]=['name'=>Celestin_Review_App::PEOPLE[$t['person']],'status'=>self::STATES[$t['state']],'grade'=>$t['grade'],'deadline'=>self::remaining($t['deadline'])];
  $cfg=['id'=>$id,'people'=>$people,'choices'=>$choices,'labels'=>self::LABELS,'recent'=>$recent,'nonce'=>wp_create_nonce('cel_review_send'),'url'=>admin_url('admin-ajax.php','relative'),'history'=>admin_url('admin.php?page=cel-review-tasks&story='.$id)];
  ?>
<style>.cel-review-send{grid-column:1/-1;display:flex;align-items:center;gap:7px;flex-wrap:wrap;padding:9px 10px;margin:4px 0 8px;border:1px solid #e8dfd3;border-radius:8px;background:#fffdfa;color:#75421f;font-size:12px}.cel-review-send strong{flex-basis:100%}.cel-review-send select,.cel-review-send input{max-width:100%;font-size:12px!important}.cel-review-send img{height:28px;width:28px;object-fit:cover;border-radius:50%}.cel-review-send small{flex-basis:100%;color:#786354}.cel-review-send .button{white-space:nowrap}.cel-review-send label{display:flex;gap:4px;align-items:center}.cel-review-send[hidden]{display:none!important}</style>
<script>
(()=>{const cfg=<?php echo wp_json_encode($cfg,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>,form=document.getElementById('cel-story-edit-form');if(!form)return;const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function mount(row,kinds){if(!row||row.nextElementSibling?.classList.contains('cel-review-send'))return;const box=document.createElement('div');box.className='cel-review-send';box.dataset.reviewFor=kinds.join(',');
box.innerHTML='<strong>Envoyer pour vérification à</strong><select class="cr-person" aria-label="Relecteur">'+cfg.people.map(p=>'<option value="'+esc(p.id)+'">'+esc(p.name)+'</option>').join('')+'</select><img class="cr-avatar" alt="" hidden><select class="cr-kind" aria-label="Contenu">'+kinds.map(k=>'<option value="'+k+'">'+esc(cfg.labels[k])+'</option>').join('')+'</select><select class="cr-media" aria-label="Version du fichier" hidden></select><label>Avant le <input class="cr-date" type="date" aria-label="Échéance facultative"></label><button class="button button-primary cr-send" type="button">Envoyer</button><small class="cr-result" role="status"></small><a target="_blank" rel="noopener" href="'+esc(cfg.history)+'">Voir les retours</a>';
row.after(box);const who=box.querySelector('.cr-person'),kind=box.querySelector('.cr-kind'),media=box.querySelector('.cr-media'),avatar=box.querySelector('.cr-avatar'),status=box.querySelector('.cr-result'),send=box.querySelector('.cr-send');
function refresh(){const p=cfg.people.find(p=>p.id===who.value);avatar.hidden=!p?.avatar;if(p?.avatar)avatar.src=p.avatar;const files=cfg.choices[kind.value];media.hidden=!files;media.innerHTML=files?'<option value="">Choisir une version enregistrée</option>'+Object.entries(files).map(([id,title])=>'<option value="'+id+'">'+esc(title)+'</option>').join(''):'';const r=cfg.recent[kind.value];status.textContent=r?r.name+' · '+r.status+(r.grade!==null?' · '+r.grade+'/10':'')+(r.deadline?' · '+r.deadline:''):'';}
who.addEventListener('change',refresh);kind.addEventListener('change',refresh);refresh();
send.addEventListener('click',async()=>{if(!who.value)return;send.disabled=true;status.textContent='Enregistrement de la version…';try{if(typeof form.celReviewFlush!=='function'||!await form.celReviewFlush())throw Error('Enregistre l’histoire avant l’envoi.');if(!media.hidden&&!media.value)throw Error('Choisis le fichier à vérifier. Si tu viens de créer un export, recharge cette page.');const data=new URLSearchParams({action:'cel_review_send',nonce:cfg.nonce,story:String(cfg.id),kind:kind.value,person:who.value,media:media.value||'0',deadline:box.querySelector('.cr-date').value});const r=await fetch(cfg.url,{method:'POST',credentials:'same-origin',body:data});const j=await r.json();if(!r.ok||!j.success)throw Error(j.data?.message||'Envoi impossible.');status.textContent=j.data.message;}catch(e){status.textContent=e.message;}finally{send.disabled=false;}});
}
function scan(){const tab=form.querySelector('[name=tab]')?.value;
if(tab==='original'){mount(form.querySelector('[data-key="writing/reader"]'),['original','summary','categories']);}
if(tab==='audio'){mount(form.querySelector('[data-key="audio/listener"]'),['full','adapt_audio','categories']);mount(form.querySelector('[data-key="audio/summary_listener"]'),['summary_audio','summary']);}
if(tab==='book'){const row=form.querySelector('[data-bk-step="global:review"]')?.closest('.bk-step')||form.querySelector('[data-key="book_finish/review"]');mount(row,['book','adapt_book','book_summary','book_audio','categories']);const proof=form.querySelector('[data-bk-step="global:proof"]')?.closest('.bk-step');mount(proof,['adapt_book','book_summary','categories']);}
}
let scheduled=false;const queue=()=>{if(scheduled)return;scheduled=true;requestAnimationFrame(()=>{scheduled=false;scan();});};new MutationObserver(queue).observe(form,{childList:true,subtree:true});scan();
})();
</script>
<?php
 }
 static function admin(): void {
  if(!current_user_can('manage_options'))return;
  $notice='';
  if(($_SERVER['REQUEST_METHOD']??'')==='POST'&&isset($_POST['cancel_review'])){
   check_admin_referer('cel_review_cancel');$id=absint($_POST['cancel_review']);$t=self::get($id);
   if($t&&in_array($t['state'],['todo','working'],true)){$new=$t;$new['state']='cancelled';$notice=self::store($id,$t,$new)?'Demande annulée.':'La demande a changé.';}
  }
  $story=absint($_GET['story']??0);$tasks=self::list();if($story)$tasks=array_filter($tasks,static fn($t)=>(int)$t['story']===$story);
  echo '<div class="wrap"><h1>Demandes et retours</h1><p>Les retours portent sur la version envoyée. La validation éditoriale et la publication restent manuelles.</p>';
  if($notice)echo '<p>'.esc_html($notice).'</p>';
  if(!$tasks)echo '<p>Aucune demande pour le moment.</p>';
  foreach($tasks as $t){
   $tab=in_array($t['kind'],['book','adapt_book','book_summary','book_audio'],true)?'book':(in_array($t['kind'],['full','adapt_audio','summary_audio'],true)?'audio':'original');
   echo '<details style="background:white;border:1px solid #e8dfd3;border-radius:9px;padding:14px;margin:10px 0;max-width:1000px"><summary style="cursor:pointer"><strong>'.esc_html($t['title']).'</strong> · '.esc_html(self::LABELS[$t['kind']]).' · '.esc_html(Celestin_Review_App::PEOPLE[$t['person']]).' · '.esc_html(self::STATES[$t['state']]).($t['grade']!==null?' · '.esc_html($t['grade'].'/10'):'').($t['deadline']?' · '.esc_html(self::remaining($t['deadline'])):'').'</summary><p>Envoyé le '.esc_html(wp_date('d/m/Y H:i',$t['created'])).' · <a href="'.esc_url(Celestin_Drafts::url(['id'=>$t['story'],'tab'=>$tab])).'">Ouvrir dans l’atelier</a></p>';
   if($t['grade']!==null)echo '<p><strong>'.esc_html($t['grade'].'/10 — '.self::GRADES[$t['grade']]).'</strong> · '.($t['verdict']==='approved'?'Validé par le relecteur':'Corrections demandées').'</p><p>'.nl2br(esc_html($t['general'])).'</p>';
   foreach($t['comments'] as $c){$anchor=$c['kind']==='text'?'« '.$c['quote'].' »':($c['kind']==='time'?gmdate('i:s',(int)$c['time']):($c['kind']==='page'?'Page '.$c['page']:'Commentaire général'));echo '<div style="border-top:1px solid #eee;padding:8px 0"><strong>'.esc_html($anchor).'</strong><p>'.nl2br(esc_html($c['comment'])).'</p></div>';}
   if(in_array($t['state'],['todo','working'],true))echo '<form method="post">'.wp_nonce_field('cel_review_cancel','_wpnonce',true,false).'<button class="button" name="cancel_review" value="'.(int)$t['id'].'">Annuler la demande</button></form>';
   echo '</details>';
  }
  echo '</div>';
 }
 static function nav_icon($key): string {
  $paths=['home'=>'<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path d="M9 21v-7h6v7"/>','reviews'=>'<path d="m14 5 5 5M4 20l5-1 12-12a2.1 2.1 0 0 0-5-5L4 14z"/>','history'=>'<path d="M3 12a9 9 0 1 0 2.7-6.4L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>'];
  return '<svg width="25" height="25" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($paths[$key]??'').'</svg>';
 }
 static function screen($person): void {
  $tasks=self::list($person);$taskId=absint($_GET['task']??0);$task=$taskId?self::get($taskId,$person):[];
  $view=sanitize_key($_GET['view']??'home');if(!in_array($view,['home','reviews','history','profile','notifications','avatar'],true))$view='home';
  $url=Celestin_Review_App::url();$counts=['todo'=>0,'working'=>0,'done'=>0];foreach($tasks as $t)if(isset($counts[$t['state']]))$counts[$t['state']]++;
  ?>
<style>
body{--paper:#f6f5ee;--card:#fffefa;--ink:#29352d;--green:#57735e;--muted:#758174;--edge:#e5e5dc;--soft:#e7eddf;--mark:#f3d9a1;background:var(--paper);color:var(--ink)}body[data-theme=dark]{--paper:#25221f;--card:#302c28;--ink:#f4e8d7;--green:#a4bea5;--muted:#c5b9ab;--edge:#4c453e;--soft:#343e32;--mark:#79582c}body[data-theme=sepia]{--paper:#f4e7d0;--card:#fff2db;--ink:#4e3929;--green:#647258;--muted:#84715e;--edge:#e3d3b6;--soft:#ece3c8;--mark:#e8c17a}main{max-width:640px;padding-bottom:calc(105px + env(safe-area-inset-bottom))}main>header{margin-bottom:20px}h1,h2,h3,.empty b{color:var(--ink)}.sub{color:var(--muted)}.panel{background:var(--card);border-color:var(--edge);color:var(--ink)}button{background:var(--green);border-color:var(--green);color:white}body[data-theme=dark] button{color:#222}button[hidden],section[hidden],div[hidden]{display:none!important}.secondary{color:var(--green);background:transparent}input,textarea,select{background:var(--card);color:var(--ink);border:1px solid var(--edge);border-radius:8px;padding:10px;font:inherit;width:100%;box-sizing:border-box}textarea{min-height:88px}a{color:var(--green)}.rv-top{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:15px}.rv-top button,.rv-top a,.rv-tools button{width:auto;margin:0;padding:8px 12px;border:1px solid var(--edge);border-radius:9px;background:var(--card);color:var(--ink);text-decoration:none}.rv-hero{background:var(--soft);border:0}.rv-hero h2{font-size:27px}.rv-counts{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}.rv-counts a{padding:12px;background:var(--card);border:1px solid var(--edge);border-radius:13px;text-decoration:none;color:var(--ink);font-size:12px}.rv-counts b{display:block;font-size:28px}.rv-list{display:grid;gap:10px}.rv-item{display:flex;align-items:center;gap:12px;text-decoration:none;background:var(--card);border:1px solid var(--edge);border-radius:14px;padding:14px;color:var(--ink)}.rv-item>div{flex:1;min-width:0}.rv-item b{display:block}.rv-item small{display:block;color:var(--muted)}.rv-open{background:var(--green);color:white;padding:8px;border-radius:9px;font-size:13px}.rv-urgent{color:#b85436!important;font-weight:650}.rv-nav{position:fixed;bottom:0;left:0;right:0;background:var(--card);border-top:1px solid var(--edge);display:flex;justify-content:center;z-index:20;padding:8px 4px calc(9px + env(safe-area-inset-bottom))}.rv-nav a{flex:1;max-width:150px;text-decoration:none;text-align:center;color:var(--muted);font-size:12px;padding:4px}.rv-nav a span{display:block;font-size:22px;line-height:1.2}.rv-nav a span img,.rv-nav a span svg,.rv-nav a span .review-avatar{vertical-align:middle}.rv-nav a span{min-height:28px;display:grid;place-items:center;margin-bottom:3px}.rv-nav a span .review-avatar{font-size:13px!important}.rv-nav a[aria-current=page]{color:var(--green);font-weight:700}.rv-tools{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-bottom:14px}.rv-tools select{width:auto}.rv-reader{white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.8;font-family:Georgia,serif;font-size:22px;user-select:text;-webkit-user-select:text}.rv-reader mark{background:var(--mark);color:var(--ink);border-radius:3px}.rv-comments article{border-top:1px solid var(--edge);padding:10px 0}.rv-comments article p{margin:5px 0;white-space:pre-wrap}.rv-comments small{color:var(--muted)}.rv-comments button{width:auto;margin:4px 0}.rv-compose{scroll-margin-top:16px}.rv-compose[hidden]{display:none}.rv-audio{width:100%}.rv-pdf{width:100%;height:65vh;border:0;background:white}.rv-grade{display:grid;grid-template-columns:repeat(6,1fr);gap:5px}.rv-grade button{margin:0;padding:8px 0;color:var(--ink);background:var(--card);border-color:var(--edge)}.rv-grade button[aria-pressed=true]{background:var(--green);color:white}.rv-section-title{display:flex;justify-content:space-between;align-items:center}.rv-section-title a{font-size:14px}#review-push-status{color:var(--muted)}.rv-reader-full{position:fixed;inset:0;z-index:30;background:var(--paper);padding:calc(16px + env(safe-area-inset-top)) 18px calc(16px + env(safe-area-inset-bottom));overflow:auto}.rv-reader-full .rv-reader{font-size:22px}body:has(.rv-reader-full){overflow:hidden}
</style>
<script>try{document.body.dataset.theme=localStorage.getItem('cel-review-theme')||'light';}catch(e){}</script>
<div class="rv-top"><span class="sub">MON ESPACE PERSONNEL</span><div style="display:flex;gap:7px"><button type="button" id="rv-theme" aria-label="Changer le thème">☾</button><a aria-label="Notifications" href="<?php echo esc_url(add_query_arg('view','notifications',$url)); ?>"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg></a><a href="<?php echo esc_url(add_query_arg('view','profile',$url)); ?>" style="padding:3px"><?php echo Celestin_Review_App::avatar($person,34); ?></a></div></div>
<?php if($taskId): if(!$task): ?>
<section class="panel">Cette relecture est indisponible.</section><a href="<?php echo esc_url($url); ?>">Retour à l’accueil</a>
<?php else:self::detail($task);endif;elseif($view==='avatar'): Celestin_Review_App::avatar_page($person); elseif($view==='profile'||$view==='notifications'): ?>
<section class="panel rv-hero"><div class="profile"><?php echo Celestin_Review_App::avatar($person); ?><div><h2><?php echo esc_html(Celestin_Review_App::PEOPLE[$person]); ?></h2><p class="sub"><?php echo esc_html(Celestin_Review_App::account($person)['email']); ?></p></div></div></section>
<?php if($view==='profile'): ?><a class="rv-item" href="<?php echo esc_url(add_query_arg('view','avatar',$url)); ?>"><span><?php echo Celestin_Review_App::avatar($person,44); ?></span><div><b>Avatar</b><small>Changer mon personnage</small></div><span>›</span></a><?php endif; ?>
<?php else:if($view==='home'): ?>
<section class="panel rv-hero"><h2>Bonjour <?php echo esc_html(Celestin_Review_App::PEOPLE[$person]); ?> !</h2><p>Voici ton espace personnel. Retrouve toutes les histoires à vérifier et aide Célestin à grandir.</p></section>
<div class="rv-counts"><?php foreach(['todo'=>'À faire','working'=>'En cours','done'=>'Terminées'] as $k=>$label): ?><a href="<?php echo esc_url(add_query_arg(['view'=>$k==='done'?'history':'reviews','state'=>$k],$url)); ?>"><?php echo esc_html($label); ?><b><?php echo $counts[$k]; ?></b></a><?php endforeach; ?></div>
<?php endif;
$state=sanitize_key($_GET['state']??'');$filtered=array_values(array_filter($tasks,static fn($t)=>$view==='history'?$t['state']==='done':(in_array($t['state'],['todo','working'],true)&&(!in_array($state,['todo','working'],true)||$t['state']===$state))));
usort($filtered,static fn($a,$b)=>($a['deadline']?:PHP_INT_MAX)<=>($b['deadline']?:PHP_INT_MAX)?:$b['created']<=>$a['created']);
?>
<div class="rv-section-title"><h2 style="margin-top:24px"><?php echo $view==='history'?'Historique':($view==='home'?'Mes tâches à effectuer':'Mes relectures'); ?></h2><?php if($view==='home'): ?><a href="<?php echo esc_url(add_query_arg('view','reviews',$url)); ?>">Tout voir →</a><?php endif; ?></div>
<?php if(!$filtered): ?><section class="panel empty"><b><?php echo $view==='history'?'Aucune relecture terminée':'Aucune vérification pour le moment'; ?></b></section><?php endif; ?>
<div class="rv-list"><?php foreach($view==='home'?array_slice($filtered,0,5):$filtered as $t): ?><a class="rv-item" href="<?php echo esc_url(add_query_arg('task',$t['id'],$url)); ?>"><span aria-hidden="true" style="font-size:24px"><?php echo in_array($t['kind'],['full','summary_audio','book_audio'],true)?'♫':'▤'; ?></span><div><small><?php echo esc_html(self::STATES[$t['state']]); ?></small><b><?php echo esc_html($t['title']); ?></b><small><?php echo esc_html(self::LABELS[$t['kind']]); ?></small><?php if($t['deadline']&&$t['state']!=='done'): ?><small class="rv-urgent"><?php echo esc_html('Avant le '.wp_date('d/m/Y',$t['deadline'],new DateTimeZone('Europe/Paris')).' · '.self::remaining($t['deadline'])); ?></small><?php endif; ?><?php if($t['grade']!==null): ?><small><?php echo esc_html($t['grade'].'/10'); ?></small><?php endif; ?></div><span class="rv-open"><?php echo $t['state']==='working'?'Reprendre':'Ouvrir'; ?></span></a><?php endforeach; ?></div>
<?php endif; ?>
<nav class="rv-nav" aria-label="Navigation"><?php foreach(['home'=>['▦','Accueil'],'reviews'=>['☷','Relectures'],'history'=>['◷','Historique'],'profile'=>['♙','Profil']] as $k=>$v): ?><a <?php if(!$taskId&&($view===$k||($k==='profile'&&$view==='avatar')))echo 'aria-current="page"'; ?> href="<?php echo esc_url(add_query_arg('view',$k,$url)); ?>"><span><?php if($k==='profile')echo Celestin_Review_App::avatar($person,26);else echo self::nav_icon($k); ?></span><?php echo esc_html($v[1]); ?></a><?php endforeach; ?></nav>
<script>document.getElementById('rv-theme').addEventListener('click',()=>{const t=document.body.dataset.theme==='dark'?'light':'dark';document.body.dataset.theme=t;try{localStorage.setItem('cel-review-theme',t);}catch(e){}});</script>
<?php
 }
 static function detail($t): void {
  $s=$t['snapshot'];$id=$t['id'];$done=$t['state']==='done';$media=$s['media'];$url=add_query_arg('task',$id,Celestin_Review_App::url('media'));
  ?>
<a href="<?php echo esc_url(add_query_arg('view','reviews',Celestin_Review_App::url())); ?>">← Mes relectures</a>
<h2><?php echo esc_html($t['title']); ?></h2><p class="sub"><?php echo esc_html(self::LABELS[$t['kind']].' · '.self::STATES[$t['state']]); ?></p>
<?php if($t['deadline']): ?><p class="rv-urgent"><?php echo esc_html('À faire avant le '.wp_date('d/m/Y',$t['deadline'],new DateTimeZone('Europe/Paris')).' · '.self::remaining($t['deadline'])); ?></p><?php endif; ?>
<?php if($media&&str_starts_with($media['mime'],'audio/')): ?><section class="panel"><h2>Écoute</h2><audio id="rv-audio" class="rv-audio" controls preload="metadata" src="<?php echo esc_url($url); ?>"></audio><?php if(!$done): ?><button type="button" id="rv-time">Annoter à cet instant</button><?php endif; ?></section><?php endif; ?>
<?php if($media&&$media['mime']==='application/pdf'): ?><section class="panel"><h2>Le livre</h2><iframe title="Visionneuse PDF du livre" class="rv-pdf" id="rv-pdf" src="<?php echo esc_url($url); ?>"></iframe><p><a target="_blank" rel="noopener" href="<?php echo esc_url($url); ?>">Ouvrir le PDF en plein écran</a></p><?php if(!$done): ?><label for="rv-page">Page à commenter</label><input id="rv-page" type="number" min="1" max="<?php echo (int)$s['pages']; ?>" value="1"><button type="button" id="rv-page-note">Commenter cette page</button><?php endif; ?></section><?php endif; ?>
<?php if($s['text']!==''): ?><section class="panel" id="rv-reading"><div class="rv-tools"><button type="button" id="rv-full">Mode lecture</button><select id="rv-font" aria-label="Police"><option value="serif">Classique</option><option value="sans-serif">Sans sérif</option></select><button type="button" id="rv-minus">A−</button><button type="button" id="rv-plus">A+</button><?php foreach(['light'=>'○','sepia'=>'◉','dark'=>'●'] as $k=>$symbol): ?><button type="button" data-rv-theme="<?php echo esc_attr($k); ?>" aria-label="<?php echo esc_attr($k); ?>"><?php echo $symbol; ?></button><?php endforeach; ?></div><div class="rv-reader" id="rv-text"><?php echo esc_html($s['text']); ?></div><?php if(!$done): ?><button type="button" id="rv-selection">Commenter le passage surligné</button><?php endif; ?></section><?php endif; ?>
<section class="panel rv-compose" id="rv-compose" hidden><h3 id="rv-anchor">Commentaire</h3><textarea id="rv-comment" maxlength="4000" placeholder="Ton commentaire…"></textarea><button type="button" id="rv-save-note">Enregistrer le commentaire</button><button type="button" class="secondary" id="rv-cancel-note">Annuler</button></section>
<section class="panel rv-comments"><h2>Commentaires</h2><div id="rv-comments"></div><?php if(!$done): ?><button type="button" class="secondary" id="rv-general">Ajouter un commentaire général</button><?php endif; ?></section>
<?php if(!$done): ?><section class="panel"><h2>Ton avis final</h2><p>Attribue une note de 0 à 10.</p><div class="rv-grade" id="rv-grade"><?php for($i=0;$i<=10;$i++): ?><button type="button" data-grade="<?php echo $i; ?>" aria-pressed="false"><?php echo $i; ?></button><?php endfor; ?></div><p id="rv-grade-label" class="sub">Choisis une note.</p><label for="rv-verdict">Décision</label><select id="rv-verdict"><option value="">Choisir</option><option value="approved">Validé</option><option value="correction">À corriger</option></select><label for="rv-final">Commentaire final (facultatif)</label><textarea id="rv-final" maxlength="4000"></textarea><button type="button" id="rv-finish">Terminer et envoyer mes retours</button></section><?php else: ?><section class="panel"><h2><?php echo esc_html($t['grade'].'/10 — '.self::GRADES[$t['grade']]); ?></h2><p><?php echo $t['verdict']==='approved'?'Validé':'À corriger'; ?></p><p><?php echo nl2br(esc_html($t['general'])); ?></p></section><?php endif; ?>
<p id="rv-status" role="status"></p>
<script>
(()=>{let task=<?php echo wp_json_encode(self::client_task($t),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;const labels=<?php echo wp_json_encode(self::GRADES,JSON_HEX_TAG); ?>,apiUrl=<?php echo wp_json_encode(Celestin_Review_App::url('task')); ?>;const $=id=>document.getElementById(id),text=$('rv-text'),audio=$('rv-audio'),status=$('rv-status'),compose=$('rv-compose');let anchor=null,selection=null,grade=null,busy=false;
async function api(op,args={}){const r=await fetch(apiUrl,{method:'POST',credentials:'same-origin',cache:'no-store',body:new URLSearchParams({id:String(task.id),op,...args})});const j=await r.json();if(!r.ok||!j.success)throw Error(j.data?.message||'Enregistrement impossible.');task=j.data.task;return task;}
function msg(s){status.textContent=s;}
function clock(s){const n=Math.floor(s);return Math.floor(n/60)+':'+String(n%60).padStart(2,'0');}
function render(){const root=$('rv-comments');root.replaceChildren();if(!task.comments.length){const p=document.createElement('p');p.className='sub';p.textContent='Aucun commentaire.';root.append(p);}
for(const c of task.comments){const a=document.createElement('article'),h=document.createElement('small'),p=document.createElement('p');h.textContent=c.kind==='text'?'« '+c.quote+' »':c.kind==='time'?clock(c.time):c.kind==='page'?'Page '+c.page:'Commentaire général';p.textContent=c.comment;a.append(h,p);if(c.kind==='time'&&audio){const b=document.createElement('button');b.type='button';b.className='secondary';b.textContent='Réécouter';b.onclick=()=>{audio.currentTime=Math.max(0,c.time-2);audio.play().catch(()=>{});};a.append(b);}root.append(a);}
if(text){const raw=task.snapshot.text,notes=task.comments.filter(c=>c.kind==='text'),bounds=[...new Set([0,raw.length,...notes.flatMap(c=>[c.start,c.end])])].sort((a,b)=>a-b);text.replaceChildren();for(let i=0;i<bounds.length-1;i++){const a=bounds[i],b=bounds[i+1],piece=raw.slice(a,b);if(notes.some(c=>c.start<b&&c.end>a)){const mark=document.createElement('mark');mark.textContent=piece;text.append(mark);}else text.append(document.createTextNode(piece));}}}
function pick(){if(!text)return;const sel=window.getSelection();if(!sel||!sel.rangeCount||sel.isCollapsed)return;const r=sel.getRangeAt(0);if(!text.contains(r.startContainer)||!text.contains(r.endContainer))return;const pre=document.createRange();pre.selectNodeContents(text);pre.setEnd(r.startContainer,r.startOffset);const start=pre.toString().length,quote=r.toString();if(quote)selection={anchor:'text',start,end:start+quote.length,quote};}
document.addEventListener('selectionchange',pick);
function open(a,label){anchor=a;compose.hidden=false;$('rv-anchor').textContent=label;$('rv-comment').value='';$('rv-reading')?.classList.remove('rv-reader-full');if($('rv-full'))$('rv-full').textContent='Mode lecture';compose.scrollIntoView({block:'start',behavior:'smooth'});$('rv-comment').focus();}
$('rv-selection')?.addEventListener('pointerdown',pick);$('rv-selection')?.addEventListener('click',()=>{pick();if(!selection){if($('rv-reading')?.classList.contains('rv-reader-full'))alert('Surligne d’abord une phrase ou un passage.');else msg('Surligne d’abord une phrase ou un passage.');return;}open(selection,'Passage : « '+selection.quote+' »');selection=null;window.getSelection()?.removeAllRanges();});
$('rv-time')?.addEventListener('click',()=>{audio.pause();open({anchor:'time',time:String(audio.currentTime)},'À '+clock(audio.currentTime));});
$('rv-page')?.addEventListener('change',()=>{const p=Number($('rv-page').value),frame=$('rv-pdf');if(frame&&Number.isInteger(p)&&p>=1&&p<=task.snapshot.pages)frame.src=frame.src.split('#')[0]+'#page='+p;});
$('rv-page-note')?.addEventListener('click',()=>{const p=Number($('rv-page').value);if(!Number.isInteger(p)||p<1||p>task.snapshot.pages){msg('Choisis une page valide.');return;}open({anchor:'page',page:String(p)},'Page '+p);});
$('rv-general')?.addEventListener('click',()=>open({anchor:'general'},'Commentaire général'));
$('rv-cancel-note').onclick=()=>{compose.hidden=true;anchor=null;};
$('rv-save-note').onclick=async()=>{if(busy||!anchor)return;busy=true;try{await api('comment',{...anchor,comment:$('rv-comment').value});compose.hidden=true;anchor=null;render();msg('Commentaire enregistré.');}catch(e){msg(e.message);}finally{busy=false;}};
let size=22;try{size=Number(localStorage.getItem('cel-review-font-size'))||22;}catch(e){}size=Math.min(36,Math.max(14,size));function font(){if(text){text.style.fontSize=size+'px';text.style.fontFamily=$('rv-font').value==='serif'?'Georgia, serif':'-apple-system, sans-serif';}try{localStorage.setItem('cel-review-font-size',String(size));}catch(e){}}
$('rv-minus')?.addEventListener('click',()=>{size=Math.max(14,size-2);font();});$('rv-plus')?.addEventListener('click',()=>{size=Math.min(36,size+2);font();});$('rv-font')?.addEventListener('change',font);font();
$('rv-full')?.addEventListener('click',()=>{const full=$('rv-reading').classList.toggle('rv-reader-full');$('rv-full').textContent=full?'Fermer ×':'Mode lecture';});
document.querySelectorAll('[data-rv-theme]').forEach(b=>b.onclick=()=>{document.body.dataset.theme=b.dataset.rvTheme;try{localStorage.setItem('cel-review-theme',b.dataset.rvTheme);}catch(e){}});
document.querySelectorAll('[data-grade]').forEach(b=>b.onclick=()=>{grade=Number(b.dataset.grade);document.querySelectorAll('[data-grade]').forEach(x=>x.setAttribute('aria-pressed',String(x===b)));$('rv-grade-label').textContent=grade+'/10 — '+labels[grade];});
$('rv-finish')?.addEventListener('click',async()=>{if(busy)return;if(grade===null||!$('rv-verdict').value){msg('Choisis une note et une décision.');return;}if(!confirm('Terminer la relecture et envoyer tes retours ?'))return;busy=true;try{await api('finish',{grade:String(grade),verdict:$('rv-verdict').value,general:$('rv-final').value});location.reload();}catch(e){msg(e.message);}finally{busy=false;}});
render();if(task.state==='todo')api('start').catch(e=>msg(e.message));
})();
</script>
<?php
 }
}
Celestin_Review_Tasks::init();
