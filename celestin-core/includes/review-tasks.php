<?php
if (!defined('ABSPATH')) exit;
final class Celestin_Review_Tasks {
 const TYPE='cel_review_task';
 const META='_cel_review_task';
 const LABELS=['original'=>'Texte original','adapt_audio'=>'Texte adapté audio','adapt_book'=>'Texte adapté livre','full'=>'Histoire audio','summary'=>'Résumé écrit','summary_audio'=>'Résumé audio','book'=>'Livre illustré','book_summary'=>'Résumé du livre','book_audio'=>'Résumé audio du livre','categories'=>'Catégories et classement','cover'=>'Pochette audio','social'=>'Publication réseaux sociaux','illustration'=>'Illustration','activity'=>'Fiche d’activité','book_cover'=>'Couverture du livre','book_illustration'=>'Illustration du livre'];
 const STATES=['todo'=>'À faire','working'=>'En cours','done'=>'Terminée','cancelled'=>'Annulée'];
 const GRADES=['À reprendre entièrement','Très insuffisant','Insuffisant','Nombreuses corrections','À retravailler','Moyen','Assez bien','Bien','Très bien','Presque parfait','Excellent — rien à revoir'];
 static function init(): void {
  add_action('init',[self::class,'register'],-1);
  add_action('init',[self::class,'remove_dec21_test_requests'],1);
  add_action('wp_ajax_cel_review_send',[self::class,'send']);
  add_action('wp_ajax_cel_review_batch',[self::class,'send_batch']);
  add_action('wp_ajax_cel_review_preview',[self::class,'preview_api']);
  add_action('wp_ajax_cel_review_rows',[self::class,'rows_api']);
  add_action('wp_ajax_cel_review_workshop_pending',[self::class,'workshop_pending_api']);
  add_action('wp_ajax_cel_review_feedback',[self::class,'feedback']);
  add_action('wp_ajax_cel_review_versions',[self::class,'versions']);
  add_action('wp_ajax_cel_review_options',[self::class,'options']);
  add_action('wp_ajax_cel_review_correct_text',[self::class,'correct_text']);
  add_action('wp_ajax_cel_review_apply_workspace',[self::class,'apply_workspace']);
  add_action('wp_ajax_cel_review_sync_adaptation',[self::class,'sync_adaptation']);
  add_action('admin_footer',[self::class,'admin_editor']);
  add_action('cel_review_reminders',[self::class,'remind']);
  add_action('init',static function(){if(!wp_next_scheduled('cel_review_reminders'))wp_schedule_event(time()+60,'hourly','cel_review_reminders');},20);
 }
 static function register(): void {
  register_post_type(self::TYPE,['public'=>false,'publicly_queryable'=>false,'show_ui'=>false,'show_in_rest'=>false,'rewrite'=>false,'query_var'=>false,'supports'=>['title'],'capabilities'=>['edit_post'=>'manage_options','read_post'=>'manage_options','delete_post'=>'manage_options'],'map_meta_cap'=>false]);
 }
 static function remove_dec21_test_requests(): void {
  if(get_option('cel_review_cleanup_tests_20261221_v1'))return;
  $expected=[214=>'original',215=>'summary',216=>'categories',217=>'full',218=>'adapt_audio'];$ok=true;
  foreach($expected as $id=>$kind){$t=self::get($id);
   if(!$t||$t['kind']!==$kind||$t['person']!=='elyse'||!empty($t['request']))continue;
   if(defined('EMPTY_TRASH_DAYS')&&!EMPTY_TRASH_DAYS){update_post_meta($id,'_wp_trash_meta_status','private');update_post_meta($id,'_wp_trash_meta_time',time());wp_update_post(['ID'=>$id,'post_status'=>'trash'],true);}else wp_trash_post($id);
   if(get_post_status($id)!=='trash')$ok=false;
  }
  if($ok)update_option('cel_review_cleanup_tests_20261221_v1',1,false);
 }
 static function get($id,$person=''): array {
  if(get_post_type($id)!==self::TYPE||get_post_status($id)!=='private')return [];
  $t=get_post_meta($id,self::META,true);
  if(!is_array($t)||!empty($t['deleted_at'])||!isset($t['person'],$t['kind'],$t['state'])||($person&&($t['person']!==$person||$t['state']==='cancelled')))return [];
  $t['id']=(int)$id;return $t;
 }
 static function list($person=''): array {
  $ids=get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>-1,'fields'=>'ids','orderby'=>'date','order'=>'DESC','suppress_filters'=>true]);
  $out=[];foreach($ids as $id){$t=self::get($id,$person);if($t)$out[]=$t;}return $out;
 }
 static function workshop_pending($story,$d): array {
  static $byStory=null;
  if($byStory===null){$byStory=[];foreach(self::list() as $task)$byStory[(int)($task['story']??0)][]=$task;}
  $counts=array_fill_keys(['original','audio','book','illustrations','activities'],0);
  $tabs=['original'=>'original','summary'=>'original','categories'=>'original','adapt_audio'=>'audio','full'=>'audio','summary_audio'=>'audio','cover'=>'audio','adapt_book'=>'book','book'=>'book','book_summary'=>'book','book_audio'=>'book','book_cover'=>'book','book_illustration'=>'book','illustration'=>'illustrations','activity'=>'activities'];
  $notes=[];$studio=(array)($d['audio_studio']??[]);
  foreach(['full','summary'] as $kind){
   $projects=array_values((array)($studio['history'][$kind]??[]));$projects[]=$studio[$kind]??[];
   foreach($projects as $p){$v=(int)($p['version']??0);foreach((array)($p['annotations']??[]) as $note){$key=$note['key']??'';if(!str_starts_with($key,'review-'))continue;if(!isset($notes[$key])||$v>=$notes[$key]['version'])$notes[$key]=['version'=>$v,'done'=>!empty($note['done'])];}}
  }
  foreach($byStory[(int)$story]??[] as $task){
   $tab=$tabs[$task['kind']]??'';if(!$tab||$task['state']!=='done'||empty($task['admin_validated_at'])||empty($task['admin_transfer_hash']))continue;
   foreach((array)($task['comments']??[]) as $c){
    if(!in_array($c['admin_action']??'',['accepted','workspace'],true))continue;
    if(in_array($task['kind'],['full','summary_audio'],true)&&($c['kind']??'')==='time'){
     $key='review-'.(int)$task['id'].'-'.sanitize_key($c['id']??'');
     if(!empty($notes[$key]['done']))continue;
    }
    $counts[$tab]++;
   }
  }
  return $counts;
 }
 static function workshop_pending_api(): void {
  check_ajax_referer('cel_review_send','nonce');
  $id=absint($_POST['story']??0);
  if(!Celestin_Review_App::can_manage()||!Celestin_Review_App::can_story($id)||!Celestin_Drafts::get($id))wp_send_json_error(['message'=>'Accès refusé.'],403);
  wp_send_json_success(self::workshop_pending($id,(array)get_post_meta($id,Celestin_Drafts::META,true)));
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
 // Review eligibility depends on the saved audio file, never its editorial approval.
 static function audio_review_eligible($file,$role,$kind): bool {
  if(empty($file['id'])||!empty($file['archived']))return false;
  return $kind==='summary_audio'?$role==='summary':($kind==='full'&&in_array($role,['full','other'],true));
 }
 static function audio_review_status($status): string {
  return ['done'=>'Validé','validated'=>'Validé','review'=>'À valider','working'=>'En cours','correction'=>'À corriger','paused'=>'En pause','todo'=>'À faire'][$status]??'Non validé';
 }
 static function audio_choices($d,$kind): array {
  $out=[];
  if($kind==='book_audio'){
   foreach((array)($d['book_workspace']['audios']??[]) as $id){$id=absint($id);if($id&&str_starts_with((string)get_post_mime_type($id),'audio/'))$out[$id]=get_the_title($id);}
  }else{
   foreach(array_reverse((array)($d['audio_files']??[])) as $a){
    $id=absint($a['id']??0);$role=Celestin_Drafts::audio_role($a);
    if(!$id||!self::audio_review_eligible($a,$role,$kind)||get_post_type($id)!=='attachment'||!str_starts_with((string)get_post_mime_type($id),'audio/'))continue;
    $info=Celestin_Audio_Studio::export_info($id);
    $out[$id]=implode(' · ',array_filter([get_the_title($id),$info['version']??'',$info['date']??'',$role==='other'?'Autre version':'',self::audio_review_status($a['status']??'')]));
   }
  }
  return $out;
 }
 static function deadline($raw): int {
  if(!is_string($raw)||$raw==='')return 0;
  if(preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D',$raw)){
   $dt=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,new DateTimeZone('Europe/Paris'));
   return $dt&&$dt->format('Y-m-d\TH:i')===$raw?$dt->getTimestamp():-1;
  }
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
  if($diff<3600)return 'Encore '.max(1,(int)ceil($diff/60)).' min';
  return 'Encore '.$h.' h';
 }
 static function deadline_countdown($deadline,$now=null): array {
  if(!$deadline)return ['label'=>'','urgent'=>false];
  $now=$now??time();$tz=new DateTimeZone('Europe/Paris');
  if($deadline<=$now)return ['label'=>'Échue','urgent'=>true];
  $today=(new DateTimeImmutable('@'.$now))->setTimezone($tz)->setTime(0,0);
  $end=(new DateTimeImmutable('@'.$deadline))->setTimezone($tz)->setTime(0,0);
  $days=(int)$today->diff($end)->format('%r%a');
  return ['label'=>$days===0?'Aujourd’hui':'J-'.$days,'urgent'=>$days<=3];
 }
 static function deadline_html($deadline): string {
  if(!$deadline)return '';
  $d=self::deadline_countdown($deadline);
  return '<div class="rv-deadline"><span>À rendre le <strong>'.esc_html(wp_date('d/m/Y',$deadline,new DateTimeZone('Europe/Paris'))).'</strong></span><strong class="rv-deadline-count'.($d['urgent']?' rv-urgent':'').'">'.esc_html($d['label']).'</strong></div>';
 }
 static function cover_choices($d): array {
  $approved=Celestin_Drafts::audio_cover_approved($d);$out=[];$n=0;foreach(Celestin_Drafts::audio_cover_versions($d) as $key=>$v){$n++;$id=absint($v['image']??0);if($id&&wp_attachment_is_image($id))$out[$id]='Pochette · V'.$n.($key===$approved?' · Validée':'');}return $out;
 }
 static function social_choices($story,$d): array {
  $ids=array_filter(array_map('absint',[$story->ID,$d['source_story_id']??0,$d['audio_preview_id']??0,$d['source_book_id']??0,$d['book_post_id']??0]));
  $out=[];
  foreach(get_user_meta(get_current_user_id()) as $key=>$values){
   if(!preg_match('/^_cel_social_workspace_v1_([a-f0-9]{64})$/D',$key,$m))continue;
   $r=maybe_unserialize($values[0]??null);$st=$r['state']??[];
   if(!is_array($st)||!empty($r['trashed'])||(int)($st['step']??0)!==2)continue;
   $source=absint($st['pubSource']??0);
   if(!$source){foreach((array)($st['pages']??[]) as $page){foreach((array)($page['layers']??[]) as $layer){if($source=absint($layer['source']??0))break 2;}}}
   if(!in_array($source,$ids,true))continue;
   $preview=$r['preview']??'';
   if(!is_string($preview)||strlen($preview)>150000||!preg_match('~^data:image/jpeg;base64,[A-Za-z0-9+/=]+$~D',$preview))continue;
   $out[$m[1]]=['label'=>sanitize_text_field($st['postTitle']??'Publication'),'text'=>sanitize_textarea_field($st['caption']??''),'preview'=>$preview];
  }
  return $out;
 }
 static function visual_choices($d,$kind): array {
  $out=[];$add=static function($id,$name)use(&$out){$id=absint($id);if($id&&in_array(get_post_mime_type($id),['image/jpeg','image/png','image/webp','image/gif'],true))$out[$id]=sanitize_text_field($name?:get_the_title($id));};
  if($kind==='book_cover'){$a=$d['book_workspace']['items']['front']??[];$add($a['image']??0,'Couverture du livre');}
  elseif($kind==='illustration'){foreach((array)($d['illustrations']??[]) as $key=>$a){if(str_starts_with((string)$key,'book-')||str_starts_with((string)$key,'audio-cover-')||in_array($key,(array)($d['covers']??[]),true))continue;$add($a['image']??0,$a['title']??'');}}
  elseif($kind==='book_illustration'){foreach((array)($d['book_workspace']['items']??[]) as $key=>$a){if($key==='front')continue;$add($a['image']??0,$a['title']??'');}}
  elseif($kind==='activity'){foreach((array)($d['activities']??[]) as $a)$add($a['image']??0,$a['title']??'');}
  return $out;
 }
 static function book_summary($d): string {
  $summary=self::plain($d['summary']??'');return $summary!==''?$summary:self::plain($d['book_workspace']['backtext']??'');
 }
 static function request_title($t): string {return trim((string)($t['request_title']??''))!==''?$t['request_title']:($t['title']??'Demande de relecture');}
 static function activity_context($d,$selected): array {
  $matches=[];
  foreach((array)($d['activities']??[]) as $key=>$saved){
   if((int)($saved['image']??0)!==(int)$selected)continue;
   $activity=Celestin_Drafts::activity_defaults($d,$key);
   $model=absint($activity['model']??0);$media=[];
   if($model&&$model!==(int)$selected&&in_array(get_post_mime_type($model),['image/jpeg','image/png','image/webp','image/gif'],true))$media=self::media($model,(string)get_post_mime_type($model));
   $matches[]=['title'=>sanitize_text_field($activity['title']??''),'type'=>sanitize_text_field($activity['type']??''),'rule'=>sanitize_textarea_field($activity['resume']??''),'model'=>$media];
  }
  return count($matches)===1?$matches[0]:[];
 }
 static function activity_review_context($t): array {
  if(($t['kind']??'')!=='activity')return [];
  if(array_key_exists('activity',$t['snapshot']))return (array)$t['snapshot']['activity'];
  // Older reviews did not record the rule or model. Only use an unambiguous linked activity and identify the fallback.
  if(!Celestin_Review_App::can_manage()||!Celestin_Review_App::can_story($t['story']))return [];
  $d=(array)get_post_meta($t['story'],Celestin_Drafts::META,true);$context=self::activity_context($d,absint($t['snapshot']['media']['id']??0));
  if($context)$context['current_fallback']=true;
  return $context;
 }
 static function activity_model_url($t,$context): string {
  return empty($context['model'])?'':add_query_arg(['task'=>$t['id'],'variant'=>'activity-model','hash'=>$context['model']['hash']],Celestin_Review_App::url('media'));
 }
 static function snapshot($story,$d,$kind,$selected): array {
  $b=(array)($d['book_workspace']??[]);$text='';$media=[];$pages=0;$categories=[];
  switch($kind){
   case 'illustration':case 'activity':case 'book_cover':case 'book_illustration':
    if(!isset(self::visual_choices($d,$kind)[$selected]))return [];
    $media=self::media((int)$selected,(string)get_post_mime_type((int)$selected));if(!$media)return [];break;
   case 'cover':
    if(!isset(self::cover_choices($d)[$selected]))return [];
    $mime=(string)get_post_mime_type((int)$selected);if(!in_array($mime,['image/png','image/jpeg','image/webp','image/gif'],true))return [];
    $media=self::media((int)$selected,$mime);if(!$media)return [];break;
   case 'social':
    $r=self::social_choices($story,$d)[$selected]??null;if(!$r)return [];
    return ['text'=>$r['text'],'media'=>[],'pages'=>0,'preview'=>$r['preview'],'publication_title'=>$r['label']];
   case 'original':case 'summary':
    $vs=self::version_list($story,$d,$kind);$v=$selected?($vs[(int)$selected-1]??null):end($vs);if(!$v)return [];
    $text=self::plain($v['content']);$versionLabel='V'.$v['number'].' · '.$v['date'];$sourceVersion=$v['id'];$sourceHash=hash('sha256',$v['content']);break;
   case 'adapt_audio':$text=self::plain($d['audio']??'');break;
   case 'adapt_book':$text=self::plain($d['book']??'');break;
   case 'book_summary':$text=self::book_summary($d);break;
   case 'categories':
    foreach((array)($d['terms']??[]) as $tax=>$ids){$obj=get_taxonomy($tax);if(!$obj)continue;$names=[];foreach((array)$ids as $id){$term=get_term(absint($id),$tax);if($term&&!is_wp_error($term))$names[]=$term->name;}if($names)$categories[]=($obj->labels->singular_name??$tax).' : '.implode(', ',$names);}
    $text=implode("\n",$categories);break;
   case 'full':case 'summary_audio':case 'book_audio':
    $choices=self::audio_choices($d,$kind);if(!$selected||!isset($choices[$selected]))return [];
    $media=self::media($selected,'audio/');
    $text=self::plain($kind==='full'?($d['audio']??''):($kind==='book_audio'?self::book_summary($d):($d['summary']??'')));
    if(!$media)return [];break;
   case 'book':
    $allowed=array_map('absint',(array)($b['pdfs']??[]));if(!$selected||!in_array($selected,$allowed,true))return [];
    $media=self::media($selected,'application/pdf');if(!$media)return [];
    $pages=self::pdf_pages($selected,absint($b['detected']??0)?:absint($b['pages']??0)?:count((array)($b['physical_pages']??[])));break;
  }
  if($text===''&&!$media)return [];
  $result=['text'=>$text,'media'=>$media,'pages'=>$pages];if($kind==='activity')$result['activity']=self::activity_context($d,(int)$selected);if(isset($versionLabel)){$result['version_label']=$versionLabel;$result['source_version']=$sourceVersion;$result['source_hash']=$sourceHash;}if($kind==='book'&&absint($b['pdf']??0)===(int)$selected&&count((array)($b['physical_pages']??[]))===$pages)$result['page_refs']=array_values(array_map(static fn($p)=>sanitize_key($p['id']??''),(array)$b['physical_pages']));return $result;
 }
 static function request_key($t): string {
  $stored=(string)($t['request']??'');$legacy=$stored!==''?$stored:'legacy-'.($t['id']??0);
  $base=!empty($t['story'])&&!empty($t['person'])?'story-'.(int)$t['story'].'-'.$t['person']:$legacy;
  if(str_starts_with($stored,'cycle-'))return (($t['state']??'')==='cancelled'?'cancelled-':'').$stored;
  if(($t['state']??'')==='cancelled')return 'cancelled-'.$legacy;
  if(($t['state']??'')==='done'){
   $date=(int)($t['request_feedback']['date']??0);
   return $base.'-round-'.($date>0?$date:'legacy');
  }
  return $base.'-pending';
 }
 // A new reading cycle has its own identity. Old mixed groups are separated using saved submission dates.
 static function next_request_key($story,$person,$existing): string {
  foreach($existing as $p)if((int)($p['story']??0)===(int)$story&&($p['person']??'')===$person&&in_array($p['state'],['todo','working'],true)){
   $stored=(string)($p['request']??'');return str_starts_with($stored,'cycle-')?$stored:'story-'.(int)$story.'-'.$person;
  }
  return 'cycle-'.wp_generate_uuid4();
 }
 static function reading_label($n): string {
  return [1=>'Première relecture',2=>'Deuxième relecture',3=>'Troisième relecture',4=>'Quatrième relecture',5=>'Cinquième relecture',6=>'Sixième relecture',7=>'Septième relecture',8=>'Huitième relecture',9=>'Neuvième relecture',10=>'Dixième relecture'][$n]??($n.'e relecture');
 }
 static function reading_current($parts): int {
  if(!$parts)return 1;$first=reset($parts);$key=self::request_key($first);$all=self::list($first['person']);$groups=[];
  foreach($all as $p)if((int)$p['story']===(int)$first['story']&&$p['state']!=='cancelled'){
   $k=self::request_key($p);$groups[$k]=min($groups[$k]??PHP_INT_MAX,(int)$p['id']);
  }
  asort($groups,SORT_NUMERIC);$index=array_search($key,array_keys($groups),true);
  return $index===false?1:$index+1;
 }
 static function progress_segments($parts): string {
  $html='<div class="rv-flow-segments" aria-hidden="true">';
  foreach($parts as $p)$html.='<i class="'.(self::step_done($p)?'is-done':'').'"></i>';
  return $html.'<i class="'.(self::request_sent($parts)?'is-done':'').'"></i></div>';
 }
 static function phase($t): string {
  $k=$t['kind']??'';
  if(in_array($k,['original','summary','categories'],true))return 'Rédaction';
  if(in_array($k,['adapt_audio','full','summary_audio','cover'],true))return 'Adaptation audio';
  if(in_array($k,['adapt_book','book','book_summary','book_audio','book_cover','book_illustration'],true))return 'Adaptation livre';
  return 'Contenus complémentaires';
 }
 static function format_key($part): string {
  if(($part['kind']??'')==='social')return 'social';
  return ['Rédaction'=>'reviews','Adaptation audio'=>'audio','Adaptation livre'=>'stories','Contenus complémentaires'=>'activities'][self::phase($part)]??'activities';
 }
 static function format_labels(): array {return ['reviews'=>'Texte original','audio'=>'Audio','stories'=>'Livre','activities'=>'Activités et illustrations','social'=>'Publications réseaux sociaux'];}
 static function review_format_icons($parts): string {
  $found=[];foreach($parts as $part)if(($part['state']??'')!=='cancelled')$found[self::format_key($part)]=true;
  $html='<span class="cel-review-formats" style="display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap">';
  foreach(self::format_labels() as $key=>$label)if(isset($found[$key]))$html.='<span style="display:inline-flex;align-items:center" role="img" aria-label="'.esc_attr($label).'" title="'.esc_attr($label).'">'.self::nav_icon($key).'</span>';
  return $html.'</span>';
 }
 static function grade_tone($grade): string {return $grade>=7?'good':($grade>=5?'medium':'poor');}
 static function grade_display($grade): string {$g=(int)$grade;return '<strong class="cel-grade" data-tone="'.self::grade_tone($g).'">'.esc_html($g.'/10 — '.(self::GRADES[$g]??'')).'</strong>';}
 static function pending_deadline($parts): int {
  $due=[];foreach($parts as $p)if(in_array($p['state'],['todo','working'],true)&&!empty($p['deadline']))$due[]=(int)$p['deadline'];return $due?min($due):0;
 }
 static function request_archived($parts): bool {
  return !empty($parts)&&!array_filter($parts,static fn($p)=>($p['state']??'')!=='done'||empty($p['admin_archived']));
 }
 static function pending_returns($tasks): array {
  $closed=[];foreach(self::groups($tasks) as $group)if(self::request_archived($group['parts']))$closed[$group['request']]=true;
  return array_values(array_filter($tasks,static fn($t)=>!isset($closed[self::request_key($t)])&&$t['state']==='done'&&(($t['admin_decision']??'')!=='approved'||count(array_filter($t['comments'],static fn($c)=>empty($c['admin_action'])||$c['admin_action']==='pending')))));
 }
 static function groups($tasks): array {
  $groups=[];foreach($tasks as $t)$groups[self::request_key($t)][]=$t;
  $out=[];foreach($groups as $items){
   usort($items,static fn($a,$b)=>$a['id']<=>$b['id']);
   $r=$items[0];$r['parts']=$items;$r['number']=$r['id'];$r['request']=self::request_key($r);
   $active=array_values(array_filter($items,static fn($t)=>$t['state']!=='cancelled'));
   $r['deadline']=self::pending_deadline($active);$r['state']=!$active?'cancelled':(count(array_filter($active,static fn($t)=>$t['state']==='done'))===count($active)?'done':(count(array_filter($active,static fn($t)=>$t['state']!=='todo'))?'working':'todo'));
   $grades=array_filter(array_column($active,'grade'),static fn($v)=>$v!==null);
   $r['grade']=$r['state']==='done'&&$grades?round(array_sum($grades)/count($grades),1):null;
   $r['label']=implode(' · ',array_unique(array_map(static fn($t)=>self::LABELS[$t['kind']]??$t['kind'],$items)));$out[]=$r;
  }return $out;
 }
 static function preview_api(): void {
  check_ajax_referer('cel_review_send','nonce');$id=absint($_POST['story']??0);$story=Celestin_Drafts::get($id);
  if(!$story||!Celestin_Review_App::can_manage()||!Celestin_Review_App::can_story($id))wp_send_json_error(['message'=>'Accès refusé.'],403);
  $d=(array)get_post_meta($id,Celestin_Drafts::META,true);$kind=sanitize_key($_POST['kind']??'');
  $s=self::snapshot($story,$d,$kind,$kind==='social'?sanitize_key($_POST['media']??''):absint($_POST['media']??0));
  if(!$s)wp_send_json_error(['message'=>'Contenu indisponible.'],404);
  if(!empty($s['media']))$s['media']['url']=wp_get_attachment_url($s['media']['id']);if(!empty($s['activity']['model']))$s['activity']['model']['url']=wp_get_attachment_url($s['activity']['model']['id']);
  wp_send_json_success($s);
 }
 static function prepared_key($story): string {return 'cel_review_prepared_'.(int)$story;}
 static function prepared_request($story): array {
  if(!Celestin_Review_App::can_story((int)$story))return [];
  $r=get_option(self::prepared_key($story),[]);return is_array($r)&&($r['state']??'')==='pending'?$r:[];
 }
 static function prepared_requests(): array {
  if(!Celestin_Review_App::can_manage())return [];
  $out=[];foreach(get_posts(['post_type'=>Celestin_Drafts::TYPE,'post_status'=>['private','draft','publish','pending','future'],'numberposts'=>-1,'fields'=>'ids','suppress_filters'=>true]) as $id){$r=self::prepared_request($id);if($r)$out[(int)$id]=$r;}
  uasort($out,static fn($a,$b)=>$b['date']<=>$a['date']);return $out;
 }
 static function discard_prepared($story,$id): bool {
  if(!Celestin_Review_App::can_manage()||!Celestin_Review_App::can_story($story))return false;
  $r=self::prepared_request($story);if(!$r||!hash_equals($r['id'],(string)$id))return false;
  $next=$r;$next['state']='discarded';$next['handled']=time();return Celestin_Review_App::replace_record(self::prepared_key($story),$r,$next);
 }
 static function send_batch(): void {
  check_ajax_referer('cel_review_send','nonce');$id=absint($_POST['story']??0);$story=Celestin_Drafts::get($id);
  if(!$story||!Celestin_Review_App::can_manage()||!Celestin_Review_App::can_story($id))wp_send_json_error(['message'=>'Accès refusé.'],403);
  $input=$_POST;$approval=sanitize_text_field(wp_unslash($_POST['prepared_id']??''));$saved=[];$prepare=($_POST['prepare']??'')==='1';
  if($approval!==''){
   $saved=self::prepared_request($id);if(!$saved||!hash_equals($saved['id'],$approval))wp_send_json_error(['message'=>'Cette demande n’est plus en attente.'],409);
   $input=wp_slash($saved['payload']);$prepare=false;
  }
  if($prepare&&!current_user_can('manage_options'))wp_send_json_error(['message'=>'Préparation réservée à l’atelier.'],403);
  $people=json_decode(wp_unslash($input['people']??''),true);$items=json_decode(wp_unslash($input['items']??''),true);
  if(!is_array($people)||!is_array($items)||!$people||!$items||count($people)>50||count($items)>50)wp_send_json_error(['message'=>'Sélection invalide.'],400);
  $people=array_values(array_unique(array_filter($people,'is_string')));if(!$people)wp_send_json_error(['message'=>'Profil manquant.'],400);
  foreach($people as $person)if(!isset(Celestin_Review_App::people()[$person])||Celestin_Review_App::disabled($person))wp_send_json_error(['message'=>'Profil indisponible.'],400);
  $deadline=self::deadline(wp_unslash($input['deadline']??''));if($deadline<0||($deadline&&$deadline<time()))wp_send_json_error(['message'=>'Choisis une échéance à venir.'],400);
  $deadlines=json_decode(wp_unslash($input['deadlines']??'{}'),true);$perPerson=[];foreach($people as $person){$due=self::deadline((string)($deadlines[$person]??wp_unslash($input['deadline']??'')));if($due<0||($due&&$due<time()))wp_send_json_error(['message'=>'Choisis une échéance à venir.'],400);$perPerson[$person]=$due;}
  $d=(array)get_post_meta($id,Celestin_Drafts::META,true);$snapshots=[];$seen=[];$normalized=[];$labels=[];$classification=self::snapshot($story,$d,'categories',0)['text']??'';
  foreach($items as $item){if(!is_array($item))wp_send_json_error(['message'=>'Contenu invalide.'],400);
   $kind=sanitize_key($item['kind']??'');$selected=$kind==='social'?sanitize_key($item['media']??''):absint($item['media']??0);
   if(in_array($kind,['categories','adapt_audio','book_summary'],true)||!isset(self::LABELS[$kind])||($kind==='adapt_book'&&!Celestin_Drafts::adaptation_enabled($d,'book')))wp_send_json_error(['message'=>'Contenu invalide.'],400);
   $key=$kind.':'.$selected;if(isset($seen[$key]))continue;$seen[$key]=true;$snapshot=self::snapshot($story,$d,$kind,$selected);if(!$snapshot)wp_send_json_error(['message'=>self::LABELS[$kind].' indisponible.'],400);
   $snapshot['classification']=$classification;if(in_array($kind,['original','adapt_audio','adapt_book'],true)){$vs=self::version_list($story,$d,['original'=>'original','adapt_audio'=>'audio','adapt_book'=>'book'][$kind]);$v=end($vs);$snapshot['version_label']=$snapshot['version_label']??('V'.$v['number'].' · '.$v['date']);}elseif(in_array($kind,['full','summary_audio','book_audio'],true)){$info=Celestin_Audio_Studio::export_info((int)$selected);$snapshot['version_label']=implode(' · ',array_filter([$info['version']??'',$info['date']??'']));}$snapshots[]=['kind'=>$kind,'snapshot'=>$snapshot,'version'=>hash('sha256',wp_json_encode($snapshot))];$normalized[]=['kind'=>$kind,'media'=>$selected];$label=self::LABELS[$kind]??$kind;$detail=$snapshot['publication_title']??(!empty($snapshot['media']['id'])?get_the_title($snapshot['media']['id']):($snapshot['version_label']??''));$labels[]=$label.($detail?' · '.$detail:'');
  }
  $created=[];$requests=[];$message=mb_substr(sanitize_textarea_field(wp_unslash($input['message']??'')),0,4000);$requestTitle=mb_substr(sanitize_text_field(wp_unslash($input['request_title']??'')),0,150);if($requestTitle==='')$requestTitle=$story->post_title;
  $versions=array_column($snapshots,'version');
  if($prepare){
   $key=self::prepared_key($id);$old=get_option($key,null);
   if(is_array($old)&&in_array($old['state']??'',['pending','sending'],true))wp_send_json_error(['message'=>'Une demande est déjà en attente de validation pour cette histoire. Ouvre l’application pour la traiter.'],409);
   $payload=['people'=>wp_json_encode($people),'items'=>wp_json_encode($normalized),'deadline'=>(string)wp_unslash($input['deadline']??''),'deadlines'=>(string)wp_unslash($input['deadlines']??'{}'),'reminder'=>($input['reminder']??'')==='1'?'1':'0','message'=>$message,'request_title'=>$requestTitle];
   $record=['id'=>wp_generate_uuid4(),'state'=>'pending','date'=>time(),'creator'=>get_current_user_id(),'title'=>$requestTitle,'people'=>$people,'labels'=>$labels,'deadline_by_person'=>$perPerson,'versions'=>$versions,'payload'=>$payload];
   $ok=$old===null?add_option($key,$record,'',false):Celestin_Review_App::replace_record($key,$old,$record);
   if(!$ok)wp_send_json_error(['message'=>'La demande a changé. Actualise la page.'],409);
   Celestin_Review_Push::send('admin','« '.$requestTitle.' » est prête à être validée avant son envoi aux relecteurs.',0,'Une demande de relecture de l’atelier en attente','prepared',(string)$id);
   wp_send_json_success(['prepared'=>true,'id'=>$record['id']]);
  }
  $sending=[];
  if($saved){
   if($versions!==$saved['versions'])wp_send_json_error(['message'=>'Un contenu a changé depuis la préparation. Annule cette demande et prépare-la à nouveau dans l’atelier.'],409);
   $key=self::prepared_key($id);$sending=$saved;$sending['state']='sending';
   if(!Celestin_Review_App::replace_record($key,$saved,$sending))wp_send_json_error(['message'=>'Cette demande est déjà en cours de traitement.'],409);
   register_shutdown_function(static function()use($key,$sending,$saved){Celestin_Review_App::replace_record($key,$sending,$saved);});
  }
  foreach($people as $person){$deadline=$perPerson[$person];$ids=[];$existing=self::list($person);$request=self::next_request_key($id,$person,$existing);foreach($snapshots as $part){
   foreach($existing as $old)if((int)$old['story']===$id&&$old['kind']===$part['kind']&&in_array($old['state'],['todo','working'],true)&&($old['snapshot']['media']['hash']??'')===($part['snapshot']['media']['hash']??'')&&($old['snapshot']['text']??'')===($part['snapshot']['text']??'')){foreach($created as $createdId)wp_delete_post($createdId,true);wp_send_json_error(['message'=>'Un contenu sélectionné est déjà en cours pour '.Celestin_Review_App::full_name($person).'.'],409);}

   $task=$part+['story'=>$id,'title'=>$story->post_title,'person'=>$person,'request'=>$request,'request_title'=>$requestTitle,'message'=>$message,'state'=>'todo','created'=>time(),'deadline'=>$deadline,'reminder'=>isset($input['reminder'])?($input['reminder']==='1'):true,'comments'=>[],'grade'=>null,'verdict'=>'','general'=>'','finished'=>0];
   $tid=wp_insert_post(wp_slash(['post_type'=>self::TYPE,'post_status'=>'private','post_title'=>$story->post_title.' — '.self::LABELS[$part['kind']]]),true);
   if(is_wp_error($tid)||!$tid||!add_post_meta($tid,self::META,wp_slash($task),true)){if(!is_wp_error($tid)&&$tid)wp_delete_post($tid,true);foreach($created as $old)wp_delete_post($old,true);wp_send_json_error(['message'=>'Envoi non enregistré.'],500);}
   $ids[]=(int)$tid;$created[]=(int)$tid;
  }$requests[]=['person'=>$person,'id'=>$ids[0],'count'=>count($ids),'deadline'=>$deadline];}
  if($saved){$sent=$sending;$sent['state']='sent';$sent['handled']=time();if(!Celestin_Review_App::replace_record(self::prepared_key($id),$sending,$sent)){foreach($created as $tid)wp_delete_post($tid,true);wp_send_json_error(['message'=>'Validation non enregistrée. Réessaie.'],500);}}
  foreach($requests as &$r){$res=Celestin_Review_Push::send($r['person'],$requestTitle.' · '.$r['count'].' contenu(s) à vérifier.'.($r['deadline']?' ⏳ '.self::remaining($r['deadline']):''),$r['id'],'📖 Une nouvelle relecture !','new');$r['notified']=!empty($res[0]);self::notify_request_sent($requestTitle,$r['person'],$r['id'],$r['count'],$r['notified']);}unset($r);
  wp_send_json_success($requests);
 }
 static function request_sent_message($title,$name,$count,$pushAccepted): string {
  $count=max(1,(int)$count);
  return 'Votre demande de relecture « '.$title.' » a bien été envoyée à '.$name.'. '.$count.' contenu'.($count>1?'s':'').' à vérifier.'.($pushAccepted?'':' La demande est disponible dans son espace ; sa notification push n’a pas été confirmée.');
 }
 static function notify_request_sent($title,$person,$task,$count,$pushAccepted): void {
  $uid=get_current_user_id();if(!$uid)return;
  // Confirmation is independent of push delivery: do not fail an already saved request.
  try{Celestin_Review_Push::send('admin',self::request_sent_message($title,Celestin_Review_App::full_name($person),$count,$pushAccepted),$task,'✅ Demande de relecture envoyée','request_sent','',$uid);}
  catch(Throwable $e){error_log('Célestin : notification de confirmation de relecture indisponible.');}
 }
 static function send(): void {
  check_ajax_referer('cel_review_send','nonce');
  if(!Celestin_Review_App::can_manage())wp_send_json_error(['message'=>'Accès refusé.'],403);
  $id=absint($_POST['story']??0);$story=Celestin_Drafts::get($id);
  $kind=sanitize_key($_POST['kind']??'');$person=sanitize_key($_POST['person']??'');
  if(!$story||!Celestin_Review_App::can_story($id)||!isset(self::LABELS[$kind],Celestin_Review_App::people()[$person])||Celestin_Review_App::disabled($person))wp_send_json_error(['message'=>'Histoire, contenu ou profil indisponible.'],400);
  $deadline=self::deadline(wp_unslash($_POST['deadline']??''));
  if($deadline<0||($deadline&&$deadline<time()))wp_send_json_error(['message'=>'Choisis une échéance à venir.'],400);
  $d=(array)get_post_meta($id,Celestin_Drafts::META,true);
  $selected=$kind==='social'?sanitize_key($_POST['media']??''):absint($_POST['media']??0);
  $snapshot=self::snapshot($story,$d,$kind,$selected);
  if(!$snapshot)wp_send_json_error(['message'=>'Enregistre le texte ou choisis un fichier exporté disponible avant l’envoi.'],400);
  $version=hash('sha256',wp_json_encode($snapshot));
  foreach(self::list($person) as $existing){
   if((int)$existing['story']===$id&&$existing['kind']===$kind&&$existing['version']===$version&&in_array($existing['state'],['todo','working'],true))wp_send_json_error(['message'=>'Cette version est déjà en cours de relecture pour ce profil.'],409);
  }
  $task=['story'=>$id,'title'=>$story->post_title,'person'=>$person,'request'=>self::next_request_key($id,$person,self::list($person)),'kind'=>$kind,'state'=>'todo','created'=>time(),'deadline'=>$deadline,'version'=>$version,'snapshot'=>$snapshot,'comments'=>[],'grade'=>null,'verdict'=>'','general'=>'','finished'=>0];
  $tid=wp_insert_post(wp_slash(['post_type'=>self::TYPE,'post_status'=>'private','post_title'=>$story->post_title.' — '.self::LABELS[$kind]]),true);
  if(is_wp_error($tid)||!$tid)wp_send_json_error(['message'=>'Création impossible.'],500);
  if(!add_post_meta($tid,self::META,wp_slash($task),true)){wp_delete_post($tid,true);wp_send_json_error(['message'=>'Enregistrement impossible.'],500);}
  $message='Une nouvelle aventure t’attend ! Prêt à donner ton avis ?'.($deadline?' ⏳ '.self::remaining($deadline).'.':'');
  $result=Celestin_Review_Push::send($person,$message,(int)$tid,'📖 Une nouvelle relecture !','new');
  self::notify_request_sent($story->post_title,$person,(int)$tid,1,!empty($result[0]));
  wp_send_json_success(['id'=>$tid,'message'=>'Envoyé à '.Celestin_Review_App::full_name($person).'. '.($result[0]?'Notification envoyée.':'Demande enregistrée ; notification non confirmée.')]);
 }
 static function reminder_message($tasks): string {
  $count=count(self::groups($tasks));$deadlines=array_values(array_filter(array_column($tasks,'deadline')));$deadline=$deadlines?min($deadlines):0;
  return 'Il te reste '.$count.' relecture'.($count>1?'s':'').' à terminer. Célestin compte sur toi !'.($deadline?' ⏳ '.self::remaining($deadline).'.':'');
 }
 static function remind(): void {
  $local=new DateTimeImmutable('now',new DateTimeZone('Europe/Paris'));
  if((int)$local->format('G')<9)return;
  $day=$local->format('Y-m-d');
  foreach(Celestin_Review_App::people() as $person=>$name){
   if(!Celestin_Review_Push::record($person))continue;
   $key=Celestin_Review_App::key('reminder_day',$person);$old=get_option($key,'');
   if($old===$day)continue;
   $tasks=array_values(array_filter(self::list($person),static fn($t)=>in_array($t['state'],['todo','working'],true)&&(!array_key_exists('reminder',$t)||(!empty($t['reminder'])&&!empty($t['deadline'])&&$t['deadline']<=time()+86400&&empty($t['reminded_at'])))));
   if(!$tasks)continue;
   // Atomic per-day claim; at most one reminder attempt per profile and date.
   if($old===''){if(!add_option($key,$day,'',false))continue;}elseif(!Celestin_Review_App::replace_record($key,$old,$day))continue;
   $sent=Celestin_Review_Push::send($person,self::reminder_message($tasks),count(self::groups($tasks))===1?$tasks[0]['id']:0,'🌿 Un petit rappel de Célestin','reminder');if(!empty($sent[0]))foreach($tasks as $task)if(array_key_exists('reminder',$task)){$updated=$task;$updated['reminded_at']=time();self::store($task['id'],$task,$updated);}
  }
 }
 static function public_comments($t): array {
  $comments=$t['comments'];foreach($comments as &$c){$files=[];foreach((array)($c['attachments']??[]) as $i=>$a)$files[]=['name'=>$a['name'],'mime'=>$a['mime'],'url'=>add_query_arg(['task'=>$t['id'],'comment'=>$c['id'],'file'=>$i],Celestin_Review_App::url('attachment'))];$c['attachments']=$files;}unset($c);return $comments;
 }
 static function attachment_bytes($comments): int { $total=0;foreach($comments as $c)foreach((array)($c['attachments']??[]) as $a)$total+=strlen($a['data']??'');return $total;}
 static function attachments(): array {
  $f=$_FILES['files']??[];if(!$f)return [];
  if(!is_array($f['name']??null)||count($f['name'])>3)wp_send_json_error(['message'=>'Trois pièces jointes maximum.'],400);
  $files=[];$total=0;$allowed=['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp','application/pdf'=>'pdf','text/plain'=>'txt'];
  foreach($f['name'] as $i=>$name){$error=$f['error'][$i]??UPLOAD_ERR_NO_FILE;if($error===UPLOAD_ERR_NO_FILE)continue;$path=$f['tmp_name'][$i]??'';
   if($error!==UPLOAD_ERR_OK||!is_uploaded_file($path)||filesize($path)>2097152)wp_send_json_error(['message'=>'Chaque fichier doit faire au maximum 2 Mo.'],400);
   $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);if(!isset($allowed[$mime]))wp_send_json_error(['message'=>'Format non accepté. Images, PDF et TXT uniquement.'],400);
   $bytes=file_get_contents($path);if($bytes===false)wp_send_json_error(['message'=>'Lecture du fichier impossible.'],400);
   $total+=strlen($bytes);if($total>4194304)wp_send_json_error(['message'=>'4 Mo maximum par commentaire.'],400);
   $safe=sanitize_file_name(pathinfo($name,PATHINFO_FILENAME));$files[]=['name'=>($safe?:'piece-jointe').'.'.$allowed[$mime],'mime'=>$mime,'data'=>base64_encode($bytes)];
  }return $files;
 }
 static function authorized_task($id,$person): array {
  if(Celestin_Review_App::can_manage()){$t=self::get($id);if($t&&Celestin_Review_App::can_story($t['story']))return $t;}
  return $person&&Celestin_Review_App::account($person)?self::get($id,$person):[];
 }
 static function attachment_route($person): void {
  $t=self::authorized_task(absint($_GET['task']??0),$person);$cid=sanitize_text_field(wp_unslash($_GET['comment']??''));$index=absint($_GET['file']??0);
  if($t&&($t['state']==='done'||$person===$t['person']))foreach($t['comments'] as $c)if($c['id']===$cid&&isset($c['attachments'][$index])){$a=$c['attachments'][$index];$data=base64_decode($a['data'],true);if($data===false)break;header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="'.sanitize_file_name($a['name']).'"');header('Content-Length: '.strlen($data));echo $data;exit;}
  status_header(404);exit;
 }
 static function pdf_pages($id,$fallback): int {
  $file=get_attached_file($id);if($file&&is_file($file)&&function_exists('shell_exec')){$out=@shell_exec('timeout 8s pdfinfo '.escapeshellarg($file).' 2>/dev/null');if(is_string($out)&&preg_match('/^Pages:\s+(\d+)/m',$out,$m))return max(1,min(1000,(int)$m[1]));}return max(1,min(1000,(int)$fallback));
 }
 static function page_route($person): void {
  $t=self::authorized_task(absint($_GET['task']??0),$person);$page=absint($_GET['page']??0);$m=$t['snapshot']['media']??[];
  if(!$t||($m['mime']??'')!=='application/pdf'||$page<1||$page>($t['snapshot']['pages']??0)){status_header(404);exit;}
  $now=self::media($m['id'],'application/pdf');if(!$now||!hash_equals($m['hash'],$now['hash'])){status_header(410);exit;}
  if(!function_exists('shell_exec')){status_header(503);exit;}
  $png=@shell_exec('timeout 15s pdftoppm -f '.$page.' -l '.$page.' -scale-to 1400 -singlefile -png '.escapeshellarg(get_attached_file($m['id'])).' 2>/dev/null');
  if(!is_string($png)||!str_starts_with($png,"\x89PNG\r\n\x1a\n")){status_header(503);exit;}
  header('Content-Type: image/png');header('Content-Length: '.strlen($png));echo $png;exit;
 }
 static function step_done($t): bool {return $t['state']==='done'||!empty($t['reviewed_at']);}
 static function request_parts($t,$person): array {
  $parts=array_values(array_filter(self::list($person),static fn($p)=>self::request_key($p)===self::request_key($t)&&(int)$p['story']===(int)$t['story']));
  $order=array_flip(['original','summary','adapt_audio','summary_audio','full','cover','adapt_book','book_summary','book_audio','book','book_cover','book_illustration','illustration','activity','social','categories']);
   $phases=array_flip(['Rédaction','Adaptation audio','Adaptation livre','Contenus complémentaires']);usort($parts,static fn($a,$b)=>$phases[self::phase($a)]<=>$phases[self::phase($b)]?:($order[$a['kind']]??99)<=>($order[$b['kind']]??99)?:$a['id']<=>$b['id']);return $parts;
 }
 static function request_feedback($parts): array {$latest=[];foreach($parts as $p)if(!empty($p['request_feedback'])&&($p['request_feedback']['date']??0)>=($latest['date']??0))$latest=$p['request_feedback'];return $latest;}
 static function request_url($parts,$stage='tasks'): string {return add_query_arg(['task'=>min(array_column($parts,'id')),'stage'=>$stage],Celestin_Review_App::url());}
 static function step_url($t): string {return add_query_arg(['task'=>$t['id'],'stage'=>'step'],Celestin_Review_App::url());}
 static function step_label($kind): string {
  return ['original'=>'Relire le texte original','summary'=>'Relire le résumé écrit','adapt_audio'=>'Relire le texte adapté','summary_audio'=>'Écouter le résumé audio','full'=>'Écouter l’histoire audio','book_audio'=>'Écouter le résumé du livre','book'=>'Feuilleter le livre','adapt_book'=>'Relire le texte du livre','book_summary'=>'Relire le résumé du livre','cover'=>'Vérifier la pochette audio','book_cover'=>'Vérifier la couverture','book_illustration'=>'Vérifier l’illustration du livre','illustration'=>'Vérifier l’illustration','activity'=>'Vérifier l’activité','social'=>'Vérifier la publication','categories'=>'Consulter le classement'][$kind]??'Vérifier le contenu';
 }
 static function all_steps_done($parts): bool {return !empty($parts)&&!array_filter($parts,static fn($p)=>!self::step_done($p));}
 static function request_sent($parts): bool {return !empty($parts)&&!array_filter($parts,static fn($p)=>$p['state']!=='done');}
 static function complete_request($t,$person): void {
  global $wpdb;
  $parts=self::request_parts($t,$person);
  if(self::request_sent($parts))wp_send_json_success(['url'=>self::request_url($parts)]);
  if(!self::all_steps_done($parts))wp_send_json_error(['message'=>'Termine toutes les tâches avant d’envoyer tes retours.'],409);
  $grade=filter_var($_POST['grade']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10]]);
  if($grade===false||$grade===null)wp_send_json_error(['message'=>'Choisis une note de 0 à 10.'],400);
  $general=mb_substr(sanitize_textarea_field(wp_unslash($_POST['general']??'')),0,4000);
  $pending=array_values(array_filter($parts,static fn($p)=>$p['state']!=='done'));$leader=min(array_column($pending,'id'));$now=time();$feedback=['grade'=>$grade,'general'=>$general,'date'=>$now];
  if($wpdb->query('START TRANSACTION')===false)wp_send_json_error(['message'=>'Enregistrement indisponible. Réessaie.'],503);
  $ok=true;foreach($parts as $part){
   if($part['state']==='done')continue;
   $next=$part;$next['state']='done';$next['finished']=$now;$next['request_feedback']=$feedback;
   $next['grade']=$part['id']===$leader?$grade:null;$next['general']=$part['id']===$leader?$general:'';$next['verdict']='';
   if(!self::store($part['id'],$part,$next)){$ok=false;break;}
  }
  if($ok)$ok=$wpdb->query('COMMIT')!==false;if(!$ok)$wpdb->query('ROLLBACK');
  foreach($parts as $part)wp_cache_delete($part['id'],'post_meta');
  if(!$ok)wp_send_json_error(['message'=>'La relecture a changé. Recharge la page et réessaie.'],409);
  Celestin_Review_Push::send('admin',Celestin_Review_App::full_name($person).' a terminé « '.self::request_title($t).' ». Ses annotations et son avis sont disponibles.',$leader,'✨ Une relecture est terminée !','finished');
  wp_send_json_success(['url'=>self::request_url($parts)]);
 }
 static function client_task($t): array {
  $t['comments']=self::public_comments($t);
  if(str_starts_with($t['snapshot']['media']['mime']??'','audio/'))$t['snapshot']['text']='';
  if(!empty($t['snapshot']['media']))$t['snapshot']['media']=array_intersect_key($t['snapshot']['media'],array_flip(['mime','name']));
  unset($t['version'],$t['person'],$t['story']);
  return $t;
 }
 static function api($person): void {
  if(!$person||!Celestin_Review_App::account($person)||($_SERVER['REQUEST_METHOD']??'')!=='POST'||!Celestin_Review_App::origin_ok())wp_send_json_error(['message'=>'Connexion requise.'],403);
  $id=absint($_POST['id']??0);$t=self::get($id,$person);
  if(!$t)wp_send_json_error(['message'=>'Relecture introuvable.'],404);
  $action=sanitize_key($_POST['op']??'');$new=$t;
  if($action==='finish_request')self::complete_request($t,$person);
  if($action==='chaty_status'){
   $availability=Celestin_Drafts::chaty_availability();
   if($t['state']==='done')$availability=['available'=>false,'reason'=>'Relecture terminée'];
   elseif((int)get_transient('cel_review_ai_'.$person.'_'.wp_date('Ymd'))>=15)$availability=['available'=>false,'reason'=>'Chaty indisponible — limite de reformulations atteinte'];
   wp_send_json_success($availability);
  }
  if($action==='chaty'){
   $availability=Celestin_Drafts::chaty_availability();if(!$availability['available'])wp_send_json_error($availability['reason'],503);
   $quote=trim(wp_unslash($_POST['quote']??''));if($t['state']==='done'||$quote===''||mb_strlen($quote)>1500||!str_contains($t['snapshot']['text'],$quote))wp_send_json_error(['message'=>'Sélectionne un passage de 1 500 caractères maximum.'],400);
   $key='cel_review_ai_'.$person.'_'.wp_date('Ymd');$n=(int)get_transient($key);if($n>=15)wp_send_json_error(['message'=>'Limite quotidienne de reformulations atteinte.'],429);set_transient($key,$n+1,DAY_IN_SECONDS);Celestin_Drafts::proofread_text_response($quote,true);
  }elseif($action==='reply'){
   if($t['state']!=='done')wp_send_json_error(['message'=>'Envoie d’abord tes retours.'],409);
   $comment=sanitize_textarea_field(wp_unslash($_POST['comment']??''));$cid=sanitize_text_field(wp_unslash($_POST['comment_id']??''));
   $found=false;foreach($new['comments'] as &$c){if($c['id']!==$cid)continue;$found=true;if(trim($comment)===''||mb_strlen($comment)>4000||count($c['thread']??[])>=50)wp_send_json_error(['message'=>'Réponse vide ou trop longue.'],400);$c['thread'][]=['by'=>'reviewer','text'=>$comment,'date'=>time()];break;}unset($c);
   if(!$found)wp_send_json_error(['message'=>'Commentaire introuvable.'],404);
  }elseif($action==='start'&&$t['state']==='todo')$new['state']='working';
  elseif($t['state']==='done')wp_send_json_error(['message'=>'Cette relecture est terminée.'],409);
  elseif($action==='complete_step'){$new['reviewed_at']=time();$new['state']='working';}
  elseif(in_array($action,['edit_comment','duplicate_comment','delete_comment'],true)){
   $cid=sanitize_text_field(wp_unslash($_POST['comment_id']??''));$index=null;foreach($new['comments'] as $i=>$c)if($c['id']===$cid){$index=$i;break;}if($index===null)wp_send_json_error(['message'=>'Commentaire introuvable.'],404);
   $old=$new['comments'][$index];if(!empty($old['admin_action'])&&$old['admin_action']!=='pending')wp_send_json_error(['message'=>'Ce retour a déjà été traité. Ajoute un nouveau commentaire.'],409);
   if($action==='delete_comment'){array_splice($new['comments'],$index,1);}
   elseif($action==='duplicate_comment'){if(count($new['comments'])>=500)wp_send_json_error(['message'=>'Limite de commentaires atteinte.'],400);$c=$old;$c['id']=wp_generate_uuid4();$c['date']=time();unset($c['thread'],$c['admin_action'],$c['admin_validated']);$new['comments'][]=$c;}
   else{$comment=mb_substr(sanitize_textarea_field(wp_unslash($_POST['comment']??'')),0,4000);$suggestion=mb_substr(sanitize_textarea_field(wp_unslash($_POST['suggestion']??'')),0,4000);$files=self::attachments();$style=sanitize_key($_POST['style']??($old['style']??'comment'));if(!in_array($style,['comment','highlight','strike','dim'],true)||($old['kind']!=='text'&&$style!=='comment'))wp_send_json_error(['message'=>'Outil de correction invalide.'],400);if($style==='comment'&&$comment===''&&$suggestion===''&&!$files&&empty($old['attachments']))wp_send_json_error(['message'=>'Commentaire vide.'],400);
    $new['comments'][$index]['style']=$style;$new['comments'][$index]['comment']=$comment;$new['comments'][$index]['suggestion']=$suggestion;if($files)$new['comments'][$index]['attachments']=$files;
   }
  }elseif($action==='comment'){
   $comment=sanitize_textarea_field(wp_unslash($_POST['comment']??''));$kind=sanitize_key($_POST['anchor']??'general');
   $files=self::attachments();$suggestion=mb_substr(sanitize_textarea_field(wp_unslash($_POST['suggestion']??'')),0,4000);
   $style=sanitize_key($_POST['style']??'comment');if(!in_array($style,['comment','highlight','strike','dim'],true)||($kind!=='text'&&$style!=='comment'))wp_send_json_error(['message'=>'Outil de correction invalide.'],400);
   if(($style==='comment'&&trim($comment)===''&&$suggestion===''&&!$files)||mb_strlen($comment)>4000||count($t['comments'])>=500)wp_send_json_error(['message'=>'Commentaire vide ou trop long.'],400);
   $entry=['id'=>wp_generate_uuid4(),'kind'=>$kind,'style'=>$style,'comment'=>$comment,'suggestion'=>$suggestion,'attachments'=>$files,'date'=>time()];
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
  }elseif($action!=='start')wp_send_json_error(['message'=>'Action invalide.'],400);
  if(self::attachment_bytes($new['comments'])>12000000)wp_send_json_error(['message'=>'Limite de pièces jointes atteinte pour ce contenu.'],400);
  if($new!==$t&&!self::store($id,$t,$new))wp_send_json_error(['message'=>'La relecture a changé. Recharge la page.'],409);
  if($action==='reply')Celestin_Review_Push::send('admin',$action==='finish'?Celestin_Review_App::full_name($person).' a terminé une relecture. Découvre ses retours !':Celestin_Review_App::full_name($person).' a répondu à ton commentaire.',0,$action==='finish'?'✨ Une relecture est terminée !':'💬 Un nouveau message !',$action==='finish'?'finished':'reply');
  wp_send_json_success(['task'=>self::client_task($new)]);
 }
 static function media_route($person): void {
  $id=absint($_GET['task']??0);$t=self::authorized_task($id,$person);
  if(!$t||empty($t['snapshot']['media'])){status_header(404);exit;}
  $m=$t['snapshot']['media'];
  if(($_GET['variant']??'')==='activity-model'){
   $activity=self::activity_review_context($t);$m=$activity['model']??[];
   if(!$m||!hash_equals($m['hash'],(string)($_GET['hash']??''))){status_header(404);exit;}
  }
  $now=self::media($m['id'],str_starts_with($m['mime'],'audio/')?'audio/':$m['mime']);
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
 static function row_data($t): array {
  $published=$t['state']==='done';$snapshot=$t['snapshot'];if(!empty($snapshot['media']))$snapshot['media']['url']=add_query_arg('task',$t['id'],Celestin_Review_App::url('media'));if($t['kind']==='activity'){$snapshot['activity']=self::activity_review_context($t);if(!empty($snapshot['activity']['model']))$snapshot['activity']['model']['url']=self::activity_model_url($t,$snapshot['activity']);}
  return ['request'=>self::request_key($t),'phase'=>self::phase($t),'person_id'=>$t['person'],'request_title'=>self::request_title($t),'person_full_name'=>Celestin_Review_App::full_name($t['person']),'person_avatar'=>Celestin_Review_App::avatar_url(absint(Celestin_Review_App::profiles()[$t['person']]??0)),'snapshot'=>$snapshot,'message'=>$t['message']??'','id'=>$t['id'],'kind'=>$t['kind'],'label'=>self::LABELS[$t['kind']]??$t['kind'],'person'=>Celestin_Review_App::full_name($t['person']),'state'=>$t['state'],'status'=>self::STATES[$t['state']],'grade'=>$published?$t['grade']:null,'verdict'=>$published?$t['verdict']:'','general'=>$published?$t['general']:'','request_feedback'=>$published?($t['request_feedback']??[]):[],'reviewed'=>self::step_done($t),'reviewed_at'=>(int)($t['reviewed_at']??0),'reviewed_date'=>!empty($t['reviewed_at'])?wp_date('d/m/Y à H:i',(int)$t['reviewed_at'],new DateTimeZone('Europe/Paris')):'','submitted_at'=>$published?(int)($t['finished']??0):0,'submitted_date'=>$published&&!empty($t['finished'])?wp_date('d/m/Y à H:i',(int)$t['finished'],new DateTimeZone('Europe/Paris')):'','admin_archived'=>!empty($t['admin_archived']),'comments'=>$published?self::public_comments($t):[],'decision'=>$t['admin_decision']??'','validation_version'=>$t['admin_validation_version']??'','validated_at'=>(int)($t['admin_validated_at']??0),'transfer_notice'=>$t['admin_transfer_notice']??'','audio_transferred'=>!empty($t['admin_audio_version']),'transfer_date'=>!empty($t['admin_transfer_hash'])&&!empty($t['admin_validated_at'])?wp_date('d/m/Y à H:i',(int)$t['admin_validated_at'],new DateTimeZone('Europe/Paris')):'','audio_needs_montage'=>$published&&in_array($t['kind'],['full','summary_audio'],true)&&empty($t['admin_audio_version'])&&!empty(array_filter((array)($t['comments']??[]),static fn($c)=>($c['kind']??'')==='time'&&in_array($c['admin_action']??'',['accepted','workspace'],true)))&&!Celestin_Audio_Studio::review_source($t),'transferred'=>!empty($t['admin_transfer_hash']),'deadline'=>$t['deadline']?wp_date('d/m/Y H:i',$t['deadline'],new DateTimeZone('Europe/Paris')):'','remaining'=>self::remaining($t['deadline']),'deadline_at'=>(int)$t['deadline'],'deadline_date'=>$t['deadline']?wp_date('d/m/Y',$t['deadline'],new DateTimeZone('Europe/Paris')):'','deadline_countdown'=>self::deadline_countdown($t['deadline']),'sent'=>wp_date('d/m/Y H:i',$t['created']),'file'=>$t['snapshot']['media']['name']??$t['snapshot']['publication_title']??''];
 }
 static function rows_api(): void {
  check_ajax_referer('cel_review_send','nonce');
  $id=absint($_POST['story']??0);
  if(!Celestin_Review_App::can_manage()||!Celestin_Review_App::can_story($id)||!Celestin_Drafts::get($id))wp_send_json_error(['message'=>'Accès refusé.'],403);
  wp_send_json_success(array_values(array_map([self::class,'row_data'],array_filter(self::list(),static fn($t)=>(int)$t['story']===$id))));
 }
 static function version_list($story,$d,$tab): array {
  $versions=[];
  foreach((array)($d['history']??[]) as $h){
   if(($h['tab']??'')!==$tab||!is_string($h['content']??null))continue;
   if($versions&&end($versions)['content']===$h['content']&&empty($h['review_validated']))continue;
   $versions[]=['date'=>$h['date'],'content'=>$h['content'],'current'=>false,'id'=>$h['id']??''];
  }
  $current=$tab==='original'?$story->post_content:($d[$tab]??'');
  if($versions&&end($versions)['content']===$current){$i=count($versions)-1;$versions[$i]['current']=true;}
  else $versions[]=['date'=>$story->post_modified,'content'=>$current,'current'=>true,'id'=>'current'];
  foreach($versions as $i=>&$v)$v['number']=$i+1;unset($v);
  return $versions;
 }
 // Explicit ordering avoids JavaScript's ascending enumeration of numeric attachment IDs.
 static function audio_version_order($items): array {
  usort($items,static fn($a,$b)=>(int)($b['timestamp']??0)<=>(int)($a['timestamp']??0)?: (int)$b['id']<=>(int)$a['id']);
  return array_map(static fn($v)=>(string)$v['id'],$items);
 }
 static function options(): void {
  check_ajax_referer('cel_review_send','nonce');
  $id=absint($_POST['story']??0);$story=Celestin_Drafts::get($id);
  if(!$story||!Celestin_Review_App::can_manage()||!Celestin_Review_App::can_story($id))wp_send_json_error(['message'=>'Accès refusé.'],403);
  $d=(array)get_post_meta($id,Celestin_Drafts::META,true);$choices=[];$previews=[];$versions=[];
  $audioOrder=[];$audioLatest=[];$fullRoles=[];
  foreach((array)($d['audio_files']??[]) as $file)$fullRoles[absint($file['id']??0)]=Celestin_Drafts::audio_role($file);
  foreach(['full','summary_audio','book_audio'] as $k){
   $choices[$k]=self::audio_choices($d,$k);$items=[];
   foreach($choices[$k] as $mid=>$label)$items[]=['id'=>$mid,'timestamp'=>(int)get_post_time('U',true,$mid)];
   $audioOrder[$k]=self::audio_version_order($items);
   $audioLatest[$k]=$audioOrder[$k][0]??'';
   // An auxiliary recording must not displace the newest complete story.
   if($k==='full')foreach($audioOrder[$k] as $mid)if(($fullRoles[(int)$mid]??'')==='full'){$audioLatest[$k]=$mid;break;}
  }
  $choices['book']=[];foreach((array)($d['book_workspace']['pdfs']??[]) as $mid)if(get_post_mime_type($mid)==='application/pdf')$choices['book'][$mid]=get_the_title($mid);
  $choices['cover']=self::cover_choices($d);$choices['social']=array_map(static fn($r)=>$r['label'].' · aperçu + légende',self::social_choices($story,$d));foreach(['illustration','activity','book_cover','book_illustration'] as $k)$choices[$k]=self::visual_choices($d,$k);
  foreach(['original'=>'original','adapt_audio'=>'audio','adapt_book'=>'book'] as $kind=>$format){$vs=self::version_list($story,$d,$format);$v=end($vs);$versions[$kind]='V'.$v['number'].' · '.$v['date'];$previews[$kind]=self::plain($v['content']);}
  $previews['summary']=self::plain($d['summary']??'');$previews['book_summary']=self::book_summary($d);
  if(!Celestin_Drafts::adaptation_enabled($d,'audio'))$choices['cover']=[];
  if(!Celestin_Drafts::adaptation_enabled($d,'book')){foreach(['book','book_cover','book_illustration'] as $k)$choices[$k]=[];$previews['adapt_book']='';}
  foreach(['original','summary'] as $kind){$textVersions=[];foreach(self::version_list($story,$d,$kind) as $v)if(self::plain($v['content'])!=='')$textVersions[$v['number']]='V'.$v['number'].' · '.$v['date'].($v['current']?' · Actuelle':' · Archivée');$choices[$kind]=$textVersions;}
  wp_send_json_success(['choices'=>$choices,'previews'=>$previews,'versions'=>$versions,'audio_order'=>$audioOrder,'audio_latest'=>$audioLatest]);
 }
 static function review_tokens($text): array {return preg_split('~(\s+|[^\p{L}\p{N}\p{M}\s])~u',(string)$text,-1,PREG_SPLIT_DELIM_CAPTURE|PREG_SPLIT_NO_EMPTY)?:[];}
 static function version_diff_html($old,$new): string {
  $a=self::review_tokens(self::plain($old));$b=self::review_tokens(self::plain($new));$i=0;$na=count($a);$nb=count($b);
  while($i<$na&&$i<$nb&&$a[$i]===$b[$i])$i++;
  $prefix=implode('',array_slice($a,0,$i));$tail=[];
  while($na>$i&&$nb>$i&&$a[$na-1]===$b[$nb-1]){$tail[]=$a[--$na];--$nb;}
  $a=array_slice($a,$i,$na-$i);$b=array_slice($b,$i,$nb-$i);$n=count($a);$m=count($b);$out=[];$add=static function($op,$text)use(&$out){if($text==='')return;$last=count($out)-1;if($last>=0&&$out[$last][0]===$op)$out[$last][1].=$text;else $out[]=[$op,$text];};
  $add('same',$prefix);
  if(!$n||!$m||$n*$m>180000){$add('del',implode('',$a));$add('ins',implode('',$b));}
  else{
   $dp=array_fill(0,$n+1,[]);$dp[$n]=array_fill(0,$m+1,0);
   for($x=$n-1;$x>=0;$x--){$row=array_fill(0,$m+1,0);for($y=$m-1;$y>=0;$y--)$row[$y]=$a[$x]===$b[$y]?1+$dp[$x+1][$y+1]:max($dp[$x+1][$y],$row[$y+1]);$dp[$x]=$row;}
   $x=0;$y=0;while($x<$n||$y<$m){if($x<$n&&$y<$m&&$a[$x]===$b[$y]){$add('same',$a[$x++]);$y++;}elseif($x<$n&&($y===$m||$dp[$x+1][$y]>=$dp[$x][$y+1]))$add('del',$a[$x++]);else $add('ins',$b[$y++]);}
  }
  $add('same',implode('',array_reverse($tail)));$html='';foreach($out as [$op,$text]){$s=esc_html($text);$html.=$op==='del'?'<del style="color:#a1262d;text-decoration:line-through">'.$s.'</del>':($op==='ins'?'<ins style="background:#dcefdc;color:#245a31;text-decoration:none">'.$s.'</ins>':$s);}return $html;
 }
 static function versions(): void {
  check_ajax_referer('cel_review_send','nonce');
  $id=absint($_POST['story']??0);$tab=sanitize_key($_POST['tab']??'');$story=Celestin_Drafts::get($id);
  if(!$story||!Celestin_Review_App::can_manage()||!Celestin_Review_App::can_story($id)||!in_array($tab,['original','audio','book'],true))wp_send_json_error(['message'=>'Accès refusé.'],403);
  $d=(array)get_post_meta($id,Celestin_Drafts::META,true);
  $versions=self::version_list($story,$d,$tab);$prev=null;foreach($versions as &$v){$content=$v['content'];$v['diff_html']=$prev===null?esc_html(self::plain($content)):self::version_diff_html($prev,$content);$v['content']=self::plain($content);$prev=$content;}unset($v);wp_send_json_success($versions);
 }
 // A review can validate the original, its summary, or the shared book adaptation.
 static function review_text_field($kind): string {
  return ['original'=>'original','summary'=>'summary','adapt_audio'=>'audio','adapt_book'=>'book','book'=>'book'][$kind]??'';
 }
 static function unprocessed_comments($t): array {
  return array_filter((array)($t['comments']??[]),static fn($c)=>!in_array($c['admin_action']??'pending',['accepted','integrated','workspace','dismissed'],true));
 }
 static function review_decisions($t): array {
  return array_values(array_map(static function($c){return array_intersect_key($c,array_flip(['id','kind','start','end','page','time','style','quote','comment','suggestion','admin_action','admin_validated']));},(array)($t['comments']??[])));
 }
 static function book_scene_markers($html): array {
  preg_match_all('~<span\b[^>]*class=["\'][^"\']*\bcel-book-scene-marker\b[^"\']*["\'][^>]*>\s*\[(DÉBUT|FIN) SCÈNE (\d+)(?:\|(\d+))?\]\s*</span>|\[(DÉBUT|FIN) SCÈNE (\d+)(?:\|(\d+))?\]~iu',(string)$html,$matches,PREG_SET_ORDER|PREG_UNMATCHED_AS_NULL);
  return array_map(static function($m){$type=$m[1]??$m[4];$num=$m[2]??$m[5];$id=$m[3]??$m[6]??null;if(!$id&&preg_match('~\bdata-scene-id=["\'](\d+)["\']~i',$m[0],$a))$id=$a[1];if(!$id&&preg_match('~\bid=["\']cel-scene-(\d+)["\']~i',$m[0],$a))$id=$a[1];return [mb_strtoupper($type,'UTF-8'),$num,$id?:$num];},$matches);
 }
 static function correct_text(): void {
  check_ajax_referer('cel_review_send','nonce');
  $t=self::get(absint($_POST['id']??0));$id=absint($_POST['story']??0);$story=Celestin_Drafts::get($id);
  $kind=self::review_text_field($t['kind']??'');
  if(!$t||!$story||(int)$t['story']!==$id||$t['state']!=='done'||!$kind||!Celestin_Review_App::can_manage()||!Celestin_Review_App::can_story($id))wp_send_json_error(['message'=>'Accès refusé ou texte non disponible.'],403);
  $d=(array)get_post_meta($id,Celestin_Drafts::META,true);
  $format=static function($story,$d,$kind,$t){$vs=self::version_list($story,$d,$kind);$v=end($vs);return ['kind'=>$kind,'content'=>$kind==='summary'?$v['content']:Celestin_Drafts::clean($v['content']),'hash'=>hash('sha256',$v['content']),'version'=>'V'.$v['number'].' · '.$v['date'],'different'=>($t['kind']??'')==='book'||self::plain($v['content'])!==($t['snapshot']['text']??''),'review_hash'=>hash('sha256',wp_json_encode($t['comments']??[]))];};
  $mode=$_POST['mode']??'';
  if($mode==='load')wp_send_json_success($format($story,$d,$kind,$t));
  $validate=$mode==='validate';if($validate||!current_user_can('manage_options'))wp_send_json_error(['message'=>'Les corrections sont appliquées depuis l’atelier uniquement.'],403);
  if((!$validate&&$mode!=='save')||!is_string($_POST['content']??null)||strlen($_POST['content'])>2000000)wp_send_json_error(['message'=>'Contenu invalide.'],400);
  $raw=wp_unslash($_POST['content']);$nextText=$kind==='summary'?sanitize_textarea_field($raw):Celestin_Drafts::clean($raw);
  if(self::plain($nextText)==='')wp_send_json_error(['message'=>'Le texte ne peut pas être vide.'],400);
  global $wpdb;
  if($wpdb->query('START TRANSACTION')===false)wp_send_json_error(['message'=>'Enregistrement indisponible.'],500);
  $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE",$id));
  $wpdb->get_var($wpdb->prepare("SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s FOR UPDATE",$id,Celestin_Drafts::META));
  clean_post_cache($id);wp_cache_delete($id,'post_meta');$story=Celestin_Drafts::get($id);$d=(array)get_post_meta($id,Celestin_Drafts::META,true);
  if(!$story){$wpdb->query('ROLLBACK');wp_send_json_error(['message'=>'Histoire introuvable.'],404);}
  $current=$kind==='original'?$story->post_content:(string)($d[$kind]??'');
  if(!hash_equals(hash('sha256',$current),(string)($_POST['hash']??''))){$wpdb->query('ROLLBACK');wp_send_json_error(['message'=>'La version de l’atelier a changé. Recharge le texte avant de corriger.'],409);}
  if($kind==='book'&&self::book_scene_markers($current)!==self::book_scene_markers($nextText)){$wpdb->query('ROLLBACK');wp_send_json_error(['message'=>'Les repères de scène ont changé. Conserve leurs identifiants et leur ordre pour protéger le chemin de fer.'],409);}
  if($validate){
   $wpdb->get_var($wpdb->prepare("SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s FOR UPDATE",$t['id'],self::META));
   wp_cache_delete($t['id'],'post_meta');$t=self::get($t['id']);
   if(!$t||(int)$t['story']!==$id||$t['state']!=='done'||self::review_text_field($t['kind'])!==$kind||!hash_equals(hash('sha256',wp_json_encode($t['comments']??[])),(string)($_POST['review_hash']??''))||self::unprocessed_comments($t)||!empty($t['admin_validated_at'])){$wpdb->query('ROLLBACK');wp_send_json_error(['message'=>'Les retours ont changé, sont déjà validés ou restent à traiter. Actualise la vérification.'],409);}
  }
  if(!$validate&&$nextText===$current){$wpdb->query('ROLLBACK');wp_send_json_success($format($story,$d,$kind,$t));}
  $next=$d;$now=current_time('mysql');
  $next['history'][]=['id'=>wp_generate_uuid4(),'date'=>$now,'tab'=>$kind,'content'=>$current,'review_source'=>$t['id']];
  $versionId=wp_generate_uuid4();
  $entry=['id'=>$versionId,'date'=>$now,'tab'=>$kind,'content'=>$nextText,'manual'=>true,'review_source'=>$t['id']];
  if($validate){$entry['review_validated']=true;$entry['review_decisions']=self::review_decisions($t);}
  $next['history'][]=$entry;$next['history']=array_slice($next['history'],-100);$next['last_auto_version'][$kind]=time();
  if($kind!=='original')$next[$kind]=$nextText;
  // The book layout derives its scene text from $next['book']; keep every placement and asset unchanged.
  $ok=true;if($kind==='original'&&$nextText!==$current){$result=wp_update_post(wp_slash(['ID'=>$id,'post_content'=>$nextText]),true);$ok=!is_wp_error($result)&&$result===$id;}
  if($ok)$ok=(bool)update_post_meta($id,Celestin_Drafts::META,wp_slash($next),$d);
  $updated=$t;
  if($ok&&$validate){
   $vs=self::version_list($kind==='original'?Celestin_Drafts::get($id):$story,$next,$kind);$v=end($vs);
   $updated['admin_decision']='approved';$updated['admin_validated_at']=time();$updated['admin_validation_version']='V'.$v['number'].' · '.$v['date'];$updated['admin_validation_version_id']=$versionId;
   $ok=self::store($t['id'],$t,$updated);
  }
  if($ok)$ok=$wpdb->query('COMMIT')!==false;
  if(!$ok){$wpdb->query('ROLLBACK');clean_post_cache($id);wp_cache_delete($id,'post_meta');wp_cache_delete($t['id'],'post_meta');wp_send_json_error(['message'=>'Impossible d’enregistrer la validation. Le texte précédent a été conservé.'],500);}
  clean_post_cache($id);wp_cache_delete($id,'post_meta');wp_cache_delete($t['id'],'post_meta');
  $result=$format(Celestin_Drafts::get($id),$next,$kind,$updated);if($validate)$result['row']=self::row_data($updated);
  wp_send_json_success($result);
 }

 static function acquire_story_lock($id): bool {
  global $wpdb;$name='cel-review-'.get_current_blog_id().'-'.absint($id);
  if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)',$name))!==1)return false;
  register_shutdown_function(static function()use($wpdb,$name){$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$name));});return true;
 }
 static function transfer_review($task,$selection='',$selectionHash=''): array {
  global $wpdb;$id=(int)$task['story'];$tid=(int)$task['id'];
  if(!self::acquire_story_lock($id))return ['error'=>'L’atelier enregistre actuellement cette histoire. Réessaie.'];
  if($wpdb->query('START TRANSACTION')===false)return ['error'=>'Enregistrement indisponible.'];
  $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE",$id));
  $wpdb->get_var($wpdb->prepare("SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s FOR UPDATE",$id,Celestin_Drafts::META));
  $wpdb->get_var($wpdb->prepare("SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s FOR UPDATE",$tid,self::META));
  clean_post_cache($id);wp_cache_delete($id,'post_meta');wp_cache_delete($tid,'post_meta');$story=Celestin_Drafts::get($id);$task=self::get($tid);
  if(!$story||!$task||(int)$task['story']!==$id||$task['state']!=='done'||self::unprocessed_comments($task)){$wpdb->query('ROLLBACK');return ['error'=>'Les retours ont changé ou restent à traiter. Actualise la vérification.'];}
  $old=(array)get_post_meta($id,Celestin_Drafts::META,true);$next=$old;$new=$task;
  $retained=array_values(array_filter(self::review_decisions($task),static fn($c)=>in_array($c['admin_action']??'',['accepted','workspace'],true)));
  $signature=hash('sha256',wp_json_encode($retained));$version='';$notice='Retours disponibles dans l’atelier. Contenu inchangé.';
  if(($task['admin_transfer_hash']??'')===$signature&&!empty($task['admin_transfer_hash'])&&($selection===''||!empty($task['admin_audio_version']))){
   $version=$task['admin_transfer_version']??'';$notice=$task['admin_transfer_notice']??$notice;
  }elseif(!$retained){$notice='Vérification validée. Aucun commentaire à transférer, aucune nouvelle version créée.';}
  elseif(in_array($task['kind'],['full','summary_audio'],true)){
   $result=Celestin_Audio_Studio::import_review($next,$task,$selection,$selectionHash);
   if(!empty($result['error'])){$wpdb->query('ROLLBACK');return $result;}
   $version=$result['version']??'';$notice=$result['notice']??$notice;if($version)$new['admin_audio_version']=$version;
  }else{
   $kind=self::review_text_field($task['kind']);
   if($kind){
    $content=$kind==='original'?$story->post_content:(string)($next[$kind]??'');
    $entry=['id'=>wp_generate_uuid4(),'date'=>current_time('mysql'),'tab'=>$kind,'content'=>$content,'manual'=>true,'review_validated'=>true,'review_source'=>$tid,'review_decisions'=>$retained,'review_source_version'=>$task['snapshot']['version_label']??''];
    if($task['kind']==='book'){$entry['review_pdf']=absint($task['snapshot']['media']['id']??0);$entry['review_layout']=$next['book_workspace']??[];$entry['review_page_refs']=$task['snapshot']['page_refs']??[];}
    // Ensure the pre-transfer text has its own entry, even if it had not been manually versioned.
    $vs=self::version_list($story,$next,$kind);$last=end($vs);
    if(($last['id']??'')==='current')$next['history'][]=['id'=>wp_generate_uuid4(),'date'=>$last['date'],'tab'=>$kind,'content'=>$content];
    $next['history'][]=$entry;$next['history']=array_slice($next['history'],-100);
    $vs=self::version_list($story,$next,$kind);$last=end($vs);$version='V'.$last['number'];
    $notice=$task['kind']==='book'?'Version de travail du livre créée. Les remarques sont associées aux pages relues. PDF inchangé.':'Version de travail créée avec les remarques retenues. Texte inchangé.';
   }
  }
  $new['admin_decision']='approved';$new['admin_validated_at']=time();$new['admin_transfer_hash']=$signature;$new['admin_transfer_version']=$version;$new['admin_transfer_notice']=$notice;$new['admin_validation_version']=$version;
  if($next!==$old)$next['review_transfer_generation']=wp_generate_uuid4();
  $ok=$next===$old||(bool)update_post_meta($id,Celestin_Drafts::META,wp_slash($next),$old);
  if($ok&&$new!==$task)$ok=self::store($tid,$task,$new);
  if($ok)$ok=$wpdb->query('COMMIT')!==false;
  if(!$ok){$wpdb->query('ROLLBACK');wp_cache_delete($id,'post_meta');wp_cache_delete($tid,'post_meta');return ['error'=>'Le transfert a échoué. Les versions précédentes ont été conservées.'];}
  wp_cache_delete($id,'post_meta');wp_cache_delete($tid,'post_meta');return ['task'=>$new];
 }
 static function feedback(): void {
  check_ajax_referer('cel_review_send','nonce');
  $id=absint($_POST['id']??0);$t=self::get($id);
  if(!Celestin_Review_App::can_manage()||!$t||!Celestin_Review_App::can_story($t['story']))wp_send_json_error(['message'=>'Accès refusé.'],403);
  $new=$t;$op=sanitize_key($_POST['op']??'');$cid=sanitize_text_field(wp_unslash($_POST['comment_id']??''));
  if(in_array($op,['archive_request','reopen_request'],true)){
   global $wpdb;
   $group=self::request_key($t);
   if((int)($_POST['story']??0)!==(int)$t['story']||!hash_equals($group,(string)wp_unslash($_POST['request']??'')))wp_send_json_error(['message'=>'La demande a changé. Recharge la page.'],409);
   $parts=array_values(array_filter(self::list(),static fn($part)=>(int)$part['story']===(int)$t['story']&&$part['person']===$t['person']&&self::request_key($part)===$group));
   if(!$parts||array_filter($parts,static fn($part)=>$part['state']!=='done'))wp_send_json_error(['message'=>'Tous les retours doivent être transmis avant de terminer cette relecture.'],409);
   if($wpdb->query('START TRANSACTION')===false)wp_send_json_error(['message'=>'Action indisponible.'],503);
   $ok=true;$archive=$op==='archive_request';$now=time();
   foreach($parts as $part){
    if(!empty($part['admin_archived'])===$archive)continue;
    $updated=$part;if($archive)$updated['admin_archived']=$now;else unset($updated['admin_archived']);
    if(!self::store($part['id'],$part,$updated)){$ok=false;break;}
   }
   if($ok)$ok=$wpdb->query('COMMIT')!==false;
   if(!$ok)$wpdb->query('ROLLBACK');
   foreach($parts as $part)wp_cache_delete($part['id'],'post_meta');
   if(!$ok)wp_send_json_error(['message'=>'La demande a changé. Actualise la page.'],409);
   $visible=array_values(array_filter(self::list(),static fn($part)=>Celestin_Review_App::can_story($part['story'])));
   $pending=self::pending_returns($visible);
   $count=count(array_unique(array_map(static fn($r)=>self::request_key($r).'|'.(int)($r['request_feedback']['date']??0),$pending)));
   wp_send_json_success(['archived'=>$archive,'return_count'=>$count]);
  }elseif($op==='delete_request'){
   global $wpdb;
   $group=self::request_key($t);
   if((int)($_POST['story']??0)!==(int)$t['story']||!hash_equals($group,(string)wp_unslash($_POST['request']??'')))wp_send_json_error(['message'=>'La demande a changé. Recharge la page.'],409);
   $parts=array_values(array_filter(self::list(),static fn($part)=>(int)$part['story']===(int)$t['story']&&$part['person']===$t['person']&&self::request_key($part)===$group));
   if(!$parts)wp_send_json_error(['message'=>'Demande introuvable.'],404);
   if($wpdb->query('START TRANSACTION')===false)wp_send_json_error(['message'=>'Suppression indisponible.'],503);
   $ok=true;foreach($parts as $part){$removed=$part;$removed['deleted_at']=time();if(!self::store($part['id'],$part,$removed)){$ok=false;break;}}
   if($ok)$ok=$wpdb->query('COMMIT')!==false;
   if(!$ok)$wpdb->query('ROLLBACK');
   foreach($parts as $part)wp_cache_delete($part['id'],'post_meta');
   if(!$ok)wp_send_json_error(['message'=>'La demande a changé. Recharge la page avant de réessayer.'],409);
   wp_send_json_success(['removed'=>count($parts)]);
  }elseif($op==='cancel_request'){
   $group=self::request_key($t);foreach(self::list($t['person']) as $part){if(self::request_key($part)!==$group||(int)$part['story']!==(int)$t['story']||!in_array($part['state'],['todo','working'],true))continue;$cancelled=$part;$cancelled['state']='cancelled';self::store($part['id'],$part,$cancelled);}wp_send_json_success(self::row_data(self::get($id)));
  }elseif($op==='cancel'){
   if(!in_array($t['state'],['todo','working'],true))wp_send_json_error(['message'=>'Cette demande ne peut plus être annulée.'],409);
   $new['state']='cancelled';
  }elseif(in_array($op,['audio_montages','attach_audio'],true)){
   if($t['state']!=='done'||self::unprocessed_comments($t)||!in_array($t['kind'],['full','summary_audio'],true))wp_send_json_error(['message'=>'Cette relecture audio n’est pas prête pour le transfert.'],409);
   if($op==='audio_montages'){
    if(!empty($t['admin_audio_version']))wp_send_json_error(['message'=>'Les annotations ont déjà été transférées.'],409);
    if(Celestin_Audio_Studio::review_source($t))wp_send_json_error(['message'=>'Le MP3 possède un montage source. Utilise le transfert automatique.'],409);
    $d=(array)get_post_meta($t['story'],Celestin_Drafts::META,true);$meta=wp_get_attachment_metadata(absint($t['snapshot']['media']['id']??0));$last=0;
    foreach((array)$t['comments'] as $c)if(($c['kind']??'')==='time'&&in_array($c['admin_action']??'',['accepted','workspace'],true))$last=max($last,(float)$c['time']);
    wp_send_json_success(['montages'=>Celestin_Audio_Studio::review_montages($d,$t),'duration'=>(float)($meta['length']??0),'last'=>$last]);
   }
   $key=sanitize_key(wp_unslash($_POST['montage']??''));$hash=sanitize_text_field(wp_unslash($_POST['montage_hash']??''));
   if($key===''||!preg_match('/^[a-f0-9]{64}$/D',$hash)||($_POST['confirmed']??'')!=='1')wp_send_json_error(['message'=>'Confirme le montage et la correspondance des repères temporels.'],400);
   $result=self::transfer_review($t,$key,$hash);
   if(!empty($result['error']))wp_send_json_error(['message'=>$result['error']],409);
   wp_send_json_success(self::row_data($result['task']));
  }elseif($op==='validate'){
   if($t['state']!=='done'||self::unprocessed_comments($t))wp_send_json_error(['message'=>'Traite tous les commentaires avant de les envoyer à l’atelier.'],409);
   $result=self::transfer_review($t);if(!empty($result['error']))wp_send_json_error(['message'=>$result['error']],409);
   wp_send_json_success(self::row_data($result['task']));
  }elseif(in_array($op,['workspace_discard','workspace_resolve'],true)){
   if(!current_user_can('manage_options')||$t['state']!=='done')wp_send_json_error(['message'=>'Accès refusé.'],403);
   $found=false;foreach($new['comments'] as &$c)if($c['id']===$cid&&in_array($c['admin_action']??'',['accepted','workspace'],true)){$c['admin_action']=$op==='workspace_resolve'?'integrated':'dismissed';$c['admin_validated']=$op==='workspace_resolve';$found=true;break;}unset($c);if(!$found)wp_send_json_error(['message'=>'Commentaire déjà traité.'],409);
  }elseif($op==='decision'){
   if($t['state']!=='done')wp_send_json_error(['message'=>'Les retours ne sont pas encore envoyés.'],409);
   $value=sanitize_key($_POST['value']??'');if(!in_array($value,['approved','correction','pending'],true))wp_send_json_error(['message'=>'Décision invalide.'],400);
   $new['admin_decision']=$value;
  }else{
   if($t['state']!=='done')wp_send_json_error(['message'=>'Les retours ne sont pas encore envoyés.'],409);
   $found=false;foreach($new['comments'] as &$c){if($c['id']!==$cid)continue;$found=true;
    if($op==='check')$c['admin_validated']=empty($c['admin_validated']);
    elseif($op==='disposition'){
     $value=sanitize_key($_POST['value']??'');
     if(!in_array($value,['dismissed','workspace','integrated','accepted','pending'],true))wp_send_json_error(['message'=>'Action invalide.'],400);
     if(($c['admin_action']??'pending')!==$value&& !empty($new['admin_validated_at'])){$new['admin_decision']='pending';unset($new['admin_validated_at'],$new['admin_validation_version'],$new['admin_validation_version_id']);}
     $c['admin_action']=$value;$c['admin_validated']=in_array($value,['accepted','integrated'],true);
    }
    elseif($op==='reply'){$message=sanitize_textarea_field(wp_unslash($_POST['message']??''));if(trim($message)===''||mb_strlen($message)>4000||count($c['thread']??[])>=50)wp_send_json_error(['message'=>'Réponse vide ou trop longue.'],400);$c['thread'][]=['by'=>'admin','text'=>$message,'date'=>time()];}
    else wp_send_json_error(['message'=>'Action invalide.'],400);break;
   }unset($c);if(!$found)wp_send_json_error(['message'=>'Commentaire introuvable.'],404);
  }
  if($new!==$t&&!self::store($id,$t,$new))wp_send_json_error(['message'=>'Le retour a changé. Actualise la page.'],409);
  if($op==='reply'){foreach($new['comments'] as $c)if($c['id']===$cid){$where=$c['kind']==='page'?'Page '.$c['page']:($c['kind']==='time'?gmdate('i:s',(int)$c['time']):($c['kind']==='text'?'Passage du texte':'Commentaire général'));Celestin_Review_Push::send($t['person'],$where.' · « '.mb_substr($c['comment'],0,100).' » — Elyse t’a répondu.',(int)$id,'💬 Un petit mot d’Elyse','reply',$cid);break;}}
  wp_send_json_success(self::row_data($new));
 }

 // Apply one explicit text change, without consuming existing markup or voice/scene instructions.
 static function replace_review_passage($html,$quote,$replacement,$kind): ?string {
  if($quote===''||str_contains($quote,"\n")||preg_match('~\[[^\]]+\]~u',$quote)||preg_match('~\[[^\]]+\]~u',$replacement))return null;
  if($kind==='summary')return substr_count($html,$quote)===1?str_replace($quote,$replacement,$html):null;
  if(substr_count(self::plain($html),$quote)!==1)return null;
  $parts=preg_split('~(<[^>]+>)~s',$html,-1,PREG_SPLIT_DELIM_CAPTURE);$hits=[];$scene=false;
  foreach($parts as $i=>$piece){
   if($i%2){if(preg_match('~<span\b[^>]*cel-book-scene-marker~i',$piece))$scene=true;if($scene&&preg_match('~</span\s*>~i',$piece))$scene=false;continue;}
   if($scene)continue;$plain=html_entity_decode($piece,ENT_QUOTES|ENT_HTML5,'UTF-8');
   if(substr_count($plain,$quote)!==0)$hits[]=[$i,$plain];
  }
  if(count($hits)!==1||substr_count($hits[0][1],$quote)!==1)return null;
  [$i,$plain]=$hits[0];$offset=strpos($plain,$quote);$end=$offset+strlen($quote);
  preg_match_all('~\[[^\]]+\]~u',$plain,$tags,PREG_OFFSET_CAPTURE);
  foreach($tags[0] as [$tag,$at])if($at<$end&&$at+strlen($tag)>$offset)return null;
  $parts[$i]=esc_html(substr($plain,0,$offset).$replacement.substr($plain,$end));return implode('',$parts);
 }
 static function review_version_entry(&$d,$kind,$before,$after,$source,$extra=[]): void {
  $now=current_time('mysql');
  $d['history'][]=['id'=>wp_generate_uuid4(),'date'=>$now,'tab'=>$kind,'content'=>$before,'review_source'=>$source];
  $d['history'][]=array_merge(['id'=>wp_generate_uuid4(),'date'=>$now,'tab'=>$kind,'content'=>$after,'manual'=>true,'review_source'=>$source],$extra);
  $d['history']=array_slice($d['history'],-100);$d['last_auto_version'][$kind]=time();
 }
 static function adaptation_pending($d,$kind): array {
  return array_values(array_filter((array)($d['review_adaptation_pending'][$kind]??[]),static fn($r)=>is_array($r)&&!empty($r['id'])));
 }
 static function queue_original_change(&$d,$before,$after,$source=0,$comment='',$quote=null,$replacement=null): void {
  if($before===$after)return;
  if($quote===null){
   $before=self::plain($before);$after=self::plain($after);if($before===$after)return;
   $a=self::review_tokens($before);$b=self::review_tokens($after);$i=0;$n=count($a);$m=count($b);
   while($i<$n&&$i<$m&&$a[$i]===$b[$i])$i++;
   while($n>$i&&$m>$i&&$a[$n-1]===$b[$m-1]){$n--;$m--;}
   if($n===$i){if($i>0)$i--;elseif($n<count($a)){$n++;$m++;}}
   $quote=implode('',array_slice($a,$i,$n-$i));$replacement=implode('',array_slice($b,$i,$m-$i));
  }
  foreach(['audio','book'] as $adapt)if(Celestin_Drafts::adaptation_enabled($d,$adapt)&&!empty($d[$adapt])){
   $d['review_adaptation_pending'][$adapt][]=['id'=>wp_generate_uuid4(),'source'=>$source,'comment'=>$comment,'quote'=>$quote,'replacement'=>$replacement,'date'=>time()];
  }
 }
 static function apply_workspace(): void {
  check_ajax_referer('cel_review_send','nonce');
  $id=absint($_POST['story']??0);$tid=absint($_POST['id']??0);$cid=sanitize_text_field(wp_unslash($_POST['comment_id']??''));
  if(!current_user_can('manage_options')||!Celestin_Review_App::can_story($id))wp_send_json_error(['message'=>'Accès refusé.'],403);
  $t=self::get($tid);$kind=self::review_text_field($t['kind']??'');
  if(!$t||(int)$t['story']!==$id||$t['state']!=='done'||!$kind)wp_send_json_error(['message'=>'Retour indisponible.'],400);
  if(!is_string($_POST['replacement']??null)||!is_string($_POST['quote']??null)||strlen($_POST['replacement'])>20000||strlen($_POST['quote'])>20000)wp_send_json_error(['message'=>'Correction invalide.'],400);
  $replacement=sanitize_textarea_field(wp_unslash($_POST['replacement']));$quote=sanitize_textarea_field(wp_unslash($_POST['quote']));
  global $wpdb;if($wpdb->query('START TRANSACTION')===false)wp_send_json_error(['message'=>'Enregistrement indisponible.'],503);
  $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE",$id));
  $wpdb->get_var($wpdb->prepare("SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s FOR UPDATE",$id,Celestin_Drafts::META));
  $wpdb->get_var($wpdb->prepare("SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s FOR UPDATE",$tid,self::META));
  clean_post_cache($id);wp_cache_delete($id,'post_meta');wp_cache_delete($tid,'post_meta');
  $story=Celestin_Drafts::get($id);$t=self::get($tid);$d=(array)get_post_meta($id,Celestin_Drafts::META,true);$updated=$t;
  $index=null;foreach((array)($t['comments']??[]) as $i=>$comment)if($comment['id']===$cid){$index=$i;break;}
  $comment=$index===null?[]:$t['comments'][$index];
  if(!$story||!$t||(int)$t['story']!==$id||$t['state']!=='done'||self::review_text_field($t['kind'])!==$kind||!in_array($comment['admin_action']??'',['accepted','workspace'],true)){
   $wpdb->query('ROLLBACK');wp_send_json_error(['message'=>'Ce commentaire n’est plus disponible pour correction.'],409);
  }
  $before=$kind==='original'?$story->post_content:(string)($d[$kind]??'');
  $after=self::replace_review_passage($before,$quote,$replacement,$kind);
  if($after===null||self::plain($after)===''||($kind==='book'&&self::book_scene_markers($before)!==self::book_scene_markers($after))){
   $wpdb->query('ROLLBACK');wp_send_json_error(['message'=>'Passage introuvable, multiple, réparti entre plusieurs éléments ou balisé. Précise le passage actuel, ou corrige-le manuellement dans l’éditeur.'],409);
  }
  if($after===$before){$wpdb->query('ROLLBACK');wp_send_json_error(['message'=>'La correction est identique au texte existant.'],400);}
  $next=$d;self::review_version_entry($next,$kind,$before,$after,$tid,['review_comment'=>$cid]);
  if($kind!=='original')$next[$kind]=$after;
  else self::queue_original_change($next,$before,$after,$tid,$cid,$quote,$replacement);
  $updated['comments'][$index]['admin_action']='integrated';$updated['comments'][$index]['admin_validated']=true;$updated['comments'][$index]['integrated_at']=time();
  $ok=true;if($kind==='original'){$res=wp_update_post(wp_slash(['ID'=>$id,'post_content'=>$after]),true);$ok=!is_wp_error($res)&&$res===$id;}
  if($ok)$ok=(bool)update_post_meta($id,Celestin_Drafts::META,wp_slash($next),$d);
  if($ok)$ok=self::store($tid,$t,$updated);
  if($ok)$ok=$wpdb->query('COMMIT')!==false;
  if(!$ok){$wpdb->query('ROLLBACK');clean_post_cache($id);wp_cache_delete($id,'post_meta');wp_cache_delete($tid,'post_meta');wp_send_json_error(['message'=>'La correction n’a pas été enregistrée.'],409);}
  clean_post_cache($id);wp_cache_delete($id,'post_meta');wp_cache_delete($tid,'post_meta');
  wp_send_json_success(['row'=>self::row_data($updated),'kind'=>$kind]);
 }
 static function sync_adaptation(): void {
  check_ajax_referer('cel_review_send','nonce');$id=absint($_POST['story']??0);$kind=sanitize_key($_POST['kind']??'');$change=sanitize_text_field(wp_unslash($_POST['change']??''));$choice=sanitize_key($_POST['choice']??'');
  if(!current_user_can('manage_options')||!Celestin_Review_App::can_story($id)||!in_array($kind,['audio','book'],true)||!in_array($choice,['apply','keep'],true))wp_send_json_error(['message'=>'Accès refusé.'],403);
  global $wpdb;if($wpdb->query('START TRANSACTION')===false)wp_send_json_error(['message'=>'Enregistrement indisponible.'],503);
  $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE",$id));$wpdb->get_var($wpdb->prepare("SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s FOR UPDATE",$id,Celestin_Drafts::META));wp_cache_delete($id,'post_meta');
  $d=(array)get_post_meta($id,Celestin_Drafts::META,true);$pending=self::adaptation_pending($d,$kind);
  $selected=array_values(array_filter($pending,static fn($entry)=>$change==='all'||$entry['id']===$change));
  if(!$selected){$wpdb->query('ROLLBACK');wp_send_json_error(['message'=>'Ce changement a déjà été traité.'],409);}
  $next=$d;$before=(string)($d[$kind]??'');$after=$before;
  foreach($selected as $entry){
   if($choice==='apply'){
    $result=self::replace_review_passage($after,(string)$entry['quote'],(string)$entry['replacement'],$kind);
    if($result===null||self::plain($result)===''||($kind==='book'&&self::book_scene_markers($after)!==self::book_scene_markers($result))){$wpdb->query('ROLLBACK');wp_send_json_error(['message'=>'Un passage diffère dans cette adaptation. Reprends les corrections séparément ou adapte-le manuellement, puis choisis Conserver mon adaptation. Les balises ne sont pas écrasées.'],409);}
    $after=$result;
   }
   $next['review_adaptation_decisions'][]=['kind'=>$kind,'change'=>$entry['id'],'choice'=>$choice,'date'=>time()];
  }
  if($after!==$before){self::review_version_entry($next,$kind,$before,$after,$selected[0]['source'],['review_comment'=>$selected[0]['comment']]);$next[$kind]=$after;}
  $ids=array_column($selected,'id');$next['review_adaptation_pending'][$kind]=array_values(array_filter($pending,static fn($entry)=>!in_array($entry['id'],$ids,true)));
  $next['review_adaptation_decisions']=array_slice($next['review_adaptation_decisions'],-100);
  $ok=(bool)update_post_meta($id,Celestin_Drafts::META,wp_slash($next),$d);if($ok)$ok=$wpdb->query('COMMIT')!==false;
  if(!$ok){$wpdb->query('ROLLBACK');wp_cache_delete($id,'post_meta');wp_send_json_error(['message'=>'Le changement n’a pas été enregistré.'],409);}
  wp_cache_delete($id,'post_meta');wp_send_json_success(['pending'=>$next['review_adaptation_pending'][$kind]]);
 }
 static function admin_editor(): void {
  if(!current_user_can('manage_options')||($_GET['page']??'')!==Celestin_Drafts::SLUG)return;
  $id=absint($_GET['id']??0);$story=Celestin_Drafts::get($id);if(!$story)return;
  $d=(array)get_post_meta($id,Celestin_Drafts::META,true);
  $choices=[];foreach(['full','summary_audio','book_audio'] as $k)$choices[$k]=self::audio_choices($d,$k);
  $choices['book']=[];foreach((array)($d['book_workspace']['pdfs']??[]) as $mid)if(get_post_mime_type($mid)==='application/pdf')$choices['book'][$mid]=get_the_title($mid);
  $choices['cover']=self::cover_choices($d);$choices['social']=array_map(static fn($r)=>$r['label'].' · aperçu + légende',self::social_choices($story,$d));foreach(['illustration','activity','book_cover','book_illustration'] as $k)$choices[$k]=self::visual_choices($d,$k);
  $people=[];foreach(Celestin_Review_App::people() as $key=>$name)if(!Celestin_Review_App::disabled($key))$people[]=['id'=>$key,'name'=>$name,'avatar'=>Celestin_Review_App::avatar_url(absint(Celestin_Review_App::profiles()[$key]??0))];
  $tasks=array_values(array_filter(self::list(),static fn($t)=>(int)$t['story']===$id));
  $recent=[];foreach($tasks as $t)if(!isset($recent[$t['kind']]))$recent[$t['kind']]=['name'=>Celestin_Review_App::full_name($t['person']),'status'=>self::STATES[$t['state']],'grade'=>$t['grade'],'deadline'=>self::remaining($t['deadline'])];
  $previews=['original'=>self::plain($story->post_content),'summary'=>self::plain($d['summary']??''),'adapt_audio'=>self::plain($d['audio']??''),'adapt_book'=>self::plain($d['book']??''),'book_summary'=>self::book_summary($d)];
  $versionLabels=[];foreach(['original'=>'original','adapt_audio'=>'audio','adapt_book'=>'book'] as $kind=>$format){$vs=self::version_list($story,$d,$format);$v=end($vs);$versionLabels[$kind]='V'.$v['number'].' · '.$v['date'];}
  $cfg=['bookPdf'=>absint($d['book_workspace']['pdf']??0),'bookPageCount'=>count((array)($d['book_workspace']['physical_pages']??[])),'adaptationPending'=>['audio'=>self::adaptation_pending($d,'audio'),'book'=>self::adaptation_pending($d,'book')],'versions'=>$versionLabels,'previews'=>$previews,'id'=>$id,'people'=>$people,'choices'=>$choices,'labels'=>self::LABELS,'recent'=>$recent,'rows'=>array_map([self::class,'row_data'],$tasks),'nonce'=>wp_create_nonce('cel_review_send'),'url'=>admin_url('admin-ajax.php','relative'),'history'=>admin_url('admin.php?page=cel-review-tasks&story='.$id)];
  ?>
<style>
.cel-drafts .cr-prepare-block{display:flex;flex-direction:column;gap:8px;margin:12px 0;padding:13px;border:1px solid #e8dfd3;border-radius:9px;background:#fffdfa;color:#292929}.cel-drafts .cr-prepare-block small{display:block;color:#666;font-size:12px;margin-top:3px;line-height:1.4}.cel-drafts .cr-prepare-block .button{width:100%;height:auto;white-space:normal;line-height:1.4;padding:9px;background:#e98932;border-color:#e98932;color:#292929}.cel-drafts .cr-trigger.button{margin:0 4px 0 auto!important;flex:0 0 auto;white-space:nowrap;display:inline-flex;align-items:center;justify-content:center;gap:4px;font-size:12px!important;min-height:28px!important;padding:0 7px!important;line-height:1.2!important}.cr-trigger .dashicons{font-size:15px;width:15px;height:15px}.cel-drafts .draft-workflow-row:has(>.cr-trigger)>select{margin-left:0!important}.cel-drafts .cr-trigger span{flex:none!important}@media(max-width:650px){.cel-drafts .cr-trigger.button{padding:0 6px!important}.cr-trigger span:not(.dashicons){display:none}.cel-drafts .cr-trigger.button{width:30px}}.cr-modal{border:1px solid #e8dfd3;border-radius:13px;width:min(650px,92vw);max-height:88vh;overflow:auto;padding:20px;box-sizing:border-box;color:#e98932;background:#fffdfa}.cr-modal::backdrop{background:#30282088}.cr-modal h2{margin:0}.cr-modal h3{margin:16px 0 7px;font-size:14px}.cr-head{display:flex;justify-content:space-between;align-items:center}.cr-persons{display:flex;gap:8px;flex-wrap:wrap}.cr-persons label,.cr-content label{display:flex;gap:8px;align-items:center;padding:8px;border:1px solid #e8dfd3;border-radius:8px;cursor:pointer}.cr-persons img{width:34px;height:34px;object-fit:cover;border-radius:50%}.cr-content{display:grid;gap:5px}.cr-content label:has(input:disabled){opacity:.55}.cr-content small{margin-left:auto;color:#666666}.cr-modal footer{display:flex;gap:8px;justify-content:flex-end;margin-top:18px}.cr-return{grid-column:1/-1;width:100%;box-sizing:border-box;margin:12px 0;color:#e98932;background:#fff;border:1px solid #e8dfd3;border-radius:9px;padding:12px}.cr-return h3{margin:0 0 8px;font-size:14px}.cr-return details{border-top:1px solid #eee;padding:8px 0}.cr-return summary{display:flex;align-items:center;gap:10px;cursor:pointer;flex-wrap:wrap}.cr-return summary b{flex:1}.cr-return textarea{width:100%;min-height:55px}.cr-return .cr-comment{padding:9px 0;border-top:1px solid #eee}.cr-modal [hidden]{display:none!important}.cr-return .cr-muted{color:#666666}.cr-thread{padding-left:12px;border-left:2px solid #e8dfd3}

.cr-modal{color:#292929;background:#fffcf7;border:1px solid #e1d4c3;box-shadow:0 12px 50px #33281e33}.cr-modal h2{color:#292929;font-size:22px;line-height:1.3}.cr-modal .cr-eyebrow{letter-spacing:1.5px;font-size:10px;font-weight:700;color:#e98932}.cr-modal .cr-muted{color:#666666}.cr-modal .button,.cr-return .button{color:#e98932!important;border-color:#d8c6b3!important;background:#fffaf2!important;border-radius:8px!important;box-shadow:none!important}.cr-modal .button-primary{color:white!important;background:#e98932!important;border-color:#e98932!important}.cr-modal :is(input,textarea,select):focus,.cr-modal button:focus-visible{outline:2px solid #e98932!important;outline-offset:2px;box-shadow:none!important}.cr-modal input[type=checkbox]{accent-color:#e98932;border-color:#baa58f}.cr-modal input[type=checkbox]{appearance:none!important;-webkit-appearance:none!important;width:18px!important;height:18px!important;flex:0 0 18px;display:inline-grid!important;place-items:center;margin:0!important;border:1px solid #baa58f!important;border-radius:4px;background:#fff!important;box-shadow:none!important}.cr-modal input[type=checkbox]:checked{background:#e98932!important;border-color:#e98932!important}.cr-modal input[type=checkbox]:checked:before{content:'✓'!important;display:block!important;float:none!important;width:auto!important;height:auto!important;margin:0!important;color:#fff!important;font-size:13px;font-weight:bold;line-height:1!important;filter:none;background:none!important}.cr-modal .cr-persons label:has(input:checked),.cr-content-item:has(input:checked){background:#fae8d5;border-color:#e98932}.cr-content-item{border:1px solid #e8dfd3;border-radius:9px;overflow:hidden}.cr-content-item>label{border:none}.cr-preview{padding:0 12px 9px 33px}.cr-preview summary,.cr-modal details summary{color:#e98932;cursor:pointer}.cr-preview>div{max-height:220px;overflow:auto;white-space:pre-wrap;background:#f7f1e7;border-radius:6px;padding:10px;margin-top:8px}.cr-modal .cr-actions{display:flex;gap:6px;flex-wrap:wrap}.cr-task-detail{padding:10px 0;border-top:1px solid #e6ddd3}.cr-task-detail h3{margin:8px 0}.cr-modal .cr-danger{color:#a74438!important}.cr-return{margin:8px 0 0;padding:10px;min-width:0;max-width:100%;height:auto;align-self:start;grid-column:auto}.cr-return[hidden]{display:none!important}.cr-review-line{display:flex;gap:8px;align-items:center;padding:8px 0;border-top:1px solid #eee4da}.cr-review-line>div{flex:1;min-width:0}.cr-review-line small{display:block;color:#666666}.cr-review-line strong{font-size:13px}.cr-modal .cr-comment textarea{width:100%;min-height:60px}.cr-modal .cr-comment small{color:#666666}.cr-replace[hidden],.cr-workspace[hidden]{display:none!important}.cr-replace textarea{width:100%;margin:7px 0}.cr-workspace{grid-area:reviewnotes;min-width:0;background:#fcf8f3;border:1px solid #e6ddd3;border-radius:12px;padding:12px;max-height:70vh;overflow:auto}.cr-workspace>.cr-whead{display:flex;justify-content:space-between;align-items:center;gap:6px}.cr-workspace .cr-comment{border-top:1px solid #e6ddd3;padding:10px 0}.cr-workspace textarea{width:100%;min-height:60px}.cr-workspace .cr-actions{display:flex;flex-wrap:wrap;gap:5px}.draft-proofread-layout.cr-workspace-open{grid-template-columns:minmax(0,1fr) clamp(220px,25%,320px);grid-template-areas:"editor reviewnotes"}.draft-proofread.is-reviewing .draft-proofread-layout.cr-workspace-open{grid-template-areas:"editor comments" "editor reviewnotes"}.cr-version{border-top:1px solid #e6ddd3;padding:10px 0}.cr-version-text{white-space:pre-wrap;max-height:50vh;overflow:auto;padding:12px;background:#fff}.cr-workspace .button{color:#e98932;border-color:#d8c6b3}@media(max-width:1000px){.draft-proofread-layout.cr-workspace-open,.draft-proofread.is-reviewing .draft-proofread-layout.cr-workspace-open{grid-template-columns:minmax(0,1fr);grid-template-areas:"reviewnotes" "editor"}.draft-proofread.is-reviewing .draft-proofread-layout.cr-workspace-open{grid-template-areas:"comments" "reviewnotes" "editor"}}
.cel-drafts .cr-editor-actions{display:inline-flex;align-items:center;gap:4px;flex:0 0 auto;max-width:100%;margin-left:auto;vertical-align:middle}.cel-drafts .cr-editor-actions .cr-editor-action.button{display:inline-flex!important;align-items:center;justify-content:center;gap:6px;min-height:32px!important;height:auto!important;line-height:1.25!important;margin:0!important;padding:5px 8px!important;background:transparent!important;color:#75421f!important;border:1px solid transparent!important;box-shadow:none!important;border-radius:6px!important;font-size:12px!important;font-weight:600;white-space:nowrap}.cel-drafts .cr-editor-actions .cr-editor-action .dashicons{font-size:17px;width:17px;height:17px;color:#a76129!important;flex:none}.cel-drafts .cr-editor-actions .cr-editor-action:hover,.cel-drafts .cr-editor-actions .cr-editor-action[aria-expanded=true]{background:#fae8d5!important;border-color:#ecd2b7!important}.cel-drafts .cr-editor-actions .cr-editor-action:focus-visible{outline:2px solid #e98932;outline-offset:2px}.cel-drafts .cr-editor-actions .cr-comment-count{display:inline-grid;place-items:center;min-width:19px;height:19px;padding:0 4px;box-sizing:border-box;font-size:11px;font-weight:700;color:#786354;background:#eee7dd;border-radius:10px;font-variant-numeric:tabular-nums}.cel-drafts .cr-editor-actions .has-comments .cr-comment-count{background:#e98932;color:#292929}.cel-drafts .cr-editor-actions .cr-versions-action{border-left:1px solid #e8dfd3!important}@media(max-width:600px){.cel-drafts .cr-editor-actions{margin-left:0}.cel-drafts .cr-editor-actions .cr-editor-action.button{min-height:40px!important;padding:5px 7px!important}}
.cel-drafts .cr-editor-actions .cr-bubble.has-comments{background:#fff0ee!important;border:1px solid #ba3038!important;color:#a6262d!important;font-size:14px!important;font-weight:750!important;min-height:40px!important;padding:7px 12px!important}.cel-drafts .cr-editor-actions .cr-bubble.has-comments .dashicons{color:#a6262d!important;font-size:20px;width:20px;height:20px}.cel-drafts .cr-editor-actions .has-comments .cr-comment-count{background:#b92f36;color:white;min-width:24px;height:24px;font-size:13px}.cr-work-replacement{display:block;font-weight:600;margin:8px 0}.cr-work-replacement textarea{display:block;width:100%;margin-top:5px;font-weight:400}.cr-workspace .cr-apply{color:#306641!important;border-color:#94b399!important;white-space:normal;height:auto}.cr-workspace .cr-discard{color:#a6262d!important;margin-top:8px}.cr-work-state{font-weight:650}.cr-adaptation-notice{margin:0 0 14px;padding:12px 14px;background:#fff2df;border-left:4px solid #d38a35;color:#68441f;border-radius:6px}.cr-adaptation-notice[hidden]{display:none!important}.cr-adaptation-notice strong{font-size:15px}.cr-adaptation-notice details{margin:7px 0}.cr-adaptation-notice summary{cursor:pointer;overflow-wrap:anywhere}.cr-adaptation-notice .cr-actions{display:flex;flex-wrap:wrap;gap:7px;margin:6px 0}.cr-adapt-status:empty{display:none}.cr-remarks-count{color:#a6262d;font-size:15px!important;font-weight:750}.bk-rail-page{position:relative}.bk-rail-page>.cr-imported-badge{position:absolute;top:3px;right:3px;z-index:8;min-height:24px!important;border-radius:20px!important}.cr-page-notes .cr-actions{display:flex;gap:6px;flex-wrap:wrap}
#draft-section-text.cr-workspace-open:not([hidden]){display:grid;grid-template-columns:minmax(0,1fr) clamp(230px,26%,340px);column-gap:14px;align-items:start}#draft-section-text.cr-workspace-open> *{grid-column:1/-1}#draft-section-text.cr-workspace-open>.draft-writing-workspace{grid-column:1;min-width:0}#draft-section-text.cr-workspace-open>.cr-workspace{grid-area:auto;grid-column:2;position:sticky;top:24px;min-width:0}@media(max-width:1000px){#draft-section-text.cr-workspace-open:not([hidden]){grid-template-columns:minmax(0,1fr)}#draft-section-text.cr-workspace-open>.cr-workspace{grid-column:1;position:static}}

/* Review annotations share the document scroll; only the cards, not the editor HTML, are positioned. */
.cel-drafts .draft-writing-workspace.cr-anchored-writing{display:grid!important;grid-template-columns:minmax(0,1fr);align-items:start;gap:8px 14px;min-width:0}
.cel-drafts .draft-writing-workspace.cr-anchored-writing>*{grid-column:1/-1;min-width:0}
.cel-drafts .draft-writing-workspace.cr-anchored-writing.cr-anchored-wide{grid-template-columns:minmax(0,1fr) clamp(220px,25%,300px)}
.cel-drafts .draft-writing-workspace.cr-anchored-wide{row-gap:0;grid-template-rows:auto auto auto}
.cel-drafts .draft-writing-workspace.cr-anchored-wide>.wp-editor-wrap{grid-column:1;grid-row:3;width:100%;max-width:1000px;justify-self:center;box-sizing:border-box}
.cel-drafts .draft-writing-workspace.cr-anchored-wide>.cr-workspace{grid-column:2;grid-row:3}
.cel-drafts .draft-writing-workspace.cr-anchored-wide>.cel-draft-font-control,.cel-drafts .draft-writing-workspace.cr-anchored-wide>.cel-editor-pin-slot[data-editor-bar="font"]{grid-column:1;grid-row:1;width:100%;max-width:1000px;justify-self:center;box-sizing:border-box}
.cel-drafts .draft-writing-workspace.cr-anchored-wide>.draft-page-tools,.cel-drafts .draft-writing-workspace.cr-anchored-wide>.cel-editor-pin-slot[data-editor-bar="page"]{grid-column:1;grid-row:2;width:100%;max-width:1000px;justify-self:center;box-sizing:border-box}
.cel-drafts .draft-writing-workspace.cr-anchored-writing>.cr-workspace{position:relative;inset:auto;align-self:start;max-height:none;overflow:visible;background:transparent;border:0;border-radius:0;padding:0;box-shadow:none;min-width:0;width:100%}
.cel-drafts .cr-workspace>.cr-whead{display:flex;align-items:center;justify-content:space-between;gap:6px;position:relative;inset:auto;box-sizing:border-box;width:100%;min-width:0;min-height:28px;padding:0 4px 6px;font-size:12px;line-height:1.3;color:#786354}
.cel-drafts .cr-workspace>.cr-whead>strong{display:block;flex:1;min-width:0;margin:0;font-size:inherit;line-height:1.3;white-space:normal;overflow-wrap:anywhere}
.cel-drafts .cr-workspace>.cr-whead>.cr-wclose{flex:0 0 27px;align-self:center}
.cel-drafts .cr-workspace .cr-wcount{font-weight:400}
.cel-drafts .cr-workspace .cr-wstatus{margin:0 0 4px;font-size:12px;overflow-wrap:anywhere}
.cel-drafts .cr-workspace .cr-wstatus:empty,.cel-drafts .cr-float-status:empty{display:none}
.cel-drafts .cr-wlist{position:relative;display:grid;gap:8px;min-width:0}
.cel-drafts .cr-wlist.cr-wlist-anchored{display:block}
.cel-drafts .cr-wlist-anchored>.cr-float-note{position:absolute;left:var(--cr-note-shift,0px);right:auto;width:var(--cr-note-width,100%);top:0;box-sizing:border-box;pointer-events:auto}
.cel-drafts .draft-writing-workspace.cr-anchored-wide>.cr-workspace{z-index:5;pointer-events:none}
.cel-drafts .draft-writing-workspace.cr-anchored-wide>.cr-workspace>.cr-whead,.cel-drafts .draft-writing-workspace.cr-anchored-wide>.cr-workspace>.cr-wstatus{pointer-events:auto}
.cel-drafts .draft-writing-workspace.cr-anchored-wide>.cr-workspace>.cr-whead,.cel-drafts .draft-writing-workspace.cr-anchored-wide>.cr-workspace>.cr-wstatus{position:relative;left:var(--cr-head-shift,0px);width:var(--cr-head-width,100%);max-width:275px;min-width:0;box-sizing:border-box;transform:none}
.cel-drafts .draft-writing-workspace.cr-anchored-wide>.cr-workspace .cr-empty-notes{pointer-events:auto}
.cel-drafts .draft-writing-workspace.cr-anchored-wide>.draft-page-tools:not(.cel-editor-bar-pinned),.cel-drafts .draft-writing-workspace.cr-anchored-wide>.cel-editor-pin-slot[data-editor-bar="page"]{max-width:1000px;margin-left:auto;margin-right:auto}
.cel-drafts .draft-page-tools .cr-editor-actions{display:inline-flex!important;align-items:center;gap:4px;flex:0 0 auto;margin-left:0}
.cel-drafts .draft-page-tools .cr-editor-actions .cr-bubble{white-space:nowrap;min-width:0}
.cel-drafts .draft-page-tools .cr-editor-actions .cr-comment-count{display:inline-flex!important;align-items:center;justify-content:center;min-width:24px;width:auto;flex:0 0 auto;height:24px;line-height:1!important;box-sizing:border-box;padding:0 6px;font-size:12px!important;font-weight:750!important;font-variant-numeric:tabular-nums;white-space:nowrap}
.cel-drafts .draft-page-tools .cr-editor-actions .has-comments .cr-comment-count{background:#a6262d!important;color:#fff!important}
.cel-drafts .draft-page-tools .cr-editor-actions .cr-bubble.has-comments{min-height:32px!important;padding:4px 7px!important;font-size:12px!important}
.cel-drafts .draft-page-tools .draft-editor-stats{white-space:nowrap;flex-shrink:0;font-variant-numeric:tabular-nums}
.cel-drafts .draft-page-tools .draft-page-number{font-variant-numeric:tabular-nums;min-width:55px;box-sizing:border-box}
@media(max-width:600px){.cel-drafts .draft-page-tools .draft-editor-stats{white-space:normal}.cel-drafts .draft-page-tools .cr-editor-actions .cr-bubble.has-comments{min-height:36px!important}}
.cel-drafts .cr-float-note{position:relative;margin:0;padding:0;border:1px solid #e6ddd3;border-left:3px solid #478358;border-radius:9px;background:#fffdfa;box-shadow:0 2px 7px #5038200b;min-width:0}
.cel-drafts .cr-float-note[data-tone=maybe]{border-left-color:#d38a35}
.cel-drafts .cr-wlist-anchored>.cr-float-note:before{content:'';position:absolute;top:16px;left:-9px;width:8px;border-top:1px solid #aebfae}
.cel-drafts .cr-workspace .cr-float-note .cr-comment{padding:8px 9px;margin:0;border:0;min-width:0}
.cel-drafts .cr-float-head{display:flex;align-items:center;gap:6px;min-width:0}
.cel-drafts .cr-float-avatar{display:grid;place-items:center;flex:0 0 23px;width:23px;height:23px;overflow:hidden;border-radius:50%;background:#f2e3d1;color:#75421f;font-size:11px;font-weight:700}
.cel-drafts .cr-float-avatar img{display:block;width:100%;height:100%;object-fit:cover}
.cel-drafts .cr-float-head .cr-work-state{font-size:10px;font-weight:600;color:#478358;line-height:1.25}
.cel-drafts .cr-float-note[data-tone=maybe] .cr-work-state{color:#a46b28}
.cel-drafts .cr-float-actions{display:flex;align-items:center;gap:2px;margin-left:auto;flex:none}
.cel-drafts .cr-workspace :is(.cr-float-actions .button,.cr-wclose){display:inline-flex!important;align-items:center;justify-content:center;min-height:27px!important;height:27px!important;width:27px!important;min-width:27px!important;padding:0!important;margin:0!important;border:0!important;border-radius:5px!important;background:transparent!important;box-shadow:none!important;color:#856549!important}
.cel-drafts .cr-workspace :is(.cr-float-actions .button,.cr-wclose):hover{background:#f4eadf!important}
.cel-drafts .cr-workspace :is(.cr-float-actions .button,.cr-wclose) .dashicons{font-size:15px!important;line-height:1!important;width:15px!important;height:15px!important;color:inherit!important}
.cel-drafts .cr-workspace .cr-float-actions .cr-discard{color:#a6262d!important}
.cel-drafts .cr-float-quote{display:block;margin:5px 0 0;color:#786b5d;font-size:11px;line-height:1.35;overflow-wrap:anywhere;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.cel-drafts .cr-float-copy,.cel-drafts .cr-float-suggestion{font-size:13px!important;line-height:1.4!important;margin:5px 0 0!important;white-space:pre-wrap;overflow-wrap:anywhere}
.cel-drafts .cr-float-unlocated:not([hidden]){display:block;font-size:11px;color:#a6262d;margin-top:5px}
.cel-drafts .cr-float-correction{margin-top:7px;border-top:1px solid #e6ddd3;padding-top:5px}
.cel-drafts .cr-float-correction[hidden]{display:none!important}
.cel-drafts .cr-float-correction label{font-size:11px;margin:5px 0}
.cel-drafts .cr-float-correction textarea{font-size:12px;min-height:42px}
.cel-drafts .cr-float-correction .cr-apply{font-size:11px!important;min-height:30px!important;padding:4px 6px!important}
.cel-drafts .cr-float-status{font-size:11px;color:#a6262d;margin:6px 0 0;overflow-wrap:anywhere}
body[data-theme=dark] .cel-drafts .cr-float-note{background:#302c28;border-color:#55483e;border-left-color:#80a887;color:#f4e8d7}
body[data-theme=dark] .cel-drafts .cr-float-note[data-tone=maybe]{border-left-color:#e1ae6d}
body[data-theme=dark] .cel-drafts .cr-float-note :is(.cr-float-quote,.cr-work-state),body[data-theme=dark] .cel-drafts .cr-workspace>.cr-whead{color:#d6c6b5}
body[data-theme=dark] .cel-drafts .cr-workspace :is(.cr-float-actions .button,.cr-wclose){color:#e8cdb1!important}
body[data-theme=dark] .cel-drafts .cr-workspace .cr-float-actions .cr-discard{color:#ffb5ab!important}
</style>
<script>
(()=>{const cfg=<?php echo wp_json_encode($cfg,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>,form=document.getElementById('cel-story-edit-form');if(!form)return;const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const tab=form.querySelector('[name=tab]')?.value;if(!['original','audio','book','illustrations','activities'].includes(tab))return;let rows=cfg.rows||[],busy=false;
const retained=c=>['accepted','workspace'].includes(c.admin_action);const transferred=r=>!!r.validated_at;
function shareWorkspace(){window.celReviewWorkspace={story:cfg.id,rows:rows.filter(transferred).map(r=>({...r,comments:r.comments.filter(retained)})).filter(r=>r.comments.length)};document.dispatchEvent(new CustomEvent('cel:review-annotations'));}
shareWorkspace();
function goReview(){const u=new URL(location.href);u.searchParams.set('tab','progress');u.searchParams.delete('review_new');location.href=u.href;}

const modal=document.createElement('dialog');modal.className='cr-modal cr-send-modal';modal.innerHTML='<div class="cr-head"><div><small class="cr-eyebrow">ESPACE RELECTURE</small><h2>Envoyer pour relecture</h2><p class="cr-muted">Sélectionne les personnes et les contenus à vérifier.</p></div><button class="button cr-close" type="button" aria-label="Fermer">×</button></div><h3>1 · À qui envoyer ?</h3><div class="cr-persons"></div><h3>2 · Contenus à vérifier</h3><div class="cr-content"></div><h3>3 · Échéance facultative</h3><label><input type="checkbox" class="cr-deadline-on"> Ajouter un délai</label><div class="cr-deadline" hidden><label>Date et heure (Paris) <input type="datetime-local" class="cr-date"></label></div><p class="cr-status" role="status"></p><footer><button class="button cr-close" type="button">Annuler</button><button class="button button-primary cr-send" type="button">Envoyer</button></footer>';document.body.append(modal);
const people=modal.querySelector('.cr-persons'),contents=modal.querySelector('.cr-content'),status=modal.querySelector('.cr-status');
const kinds={original:['original','summary'],audio:['full','summary_audio','cover'],book:['book','book_audio','book_cover','book_illustration'],illustrations:['illustration'],activities:['activity']};
async function open(){if(busy)return;busy=true;status.textContent='Enregistrement et chargement des versions…';contents.replaceChildren();const send=modal.querySelector('.cr-send');send.disabled=true;modal.showModal();try{if(!await form.celReviewFlush())throw Error('Enregistre l’histoire avant l’envoi.');Object.assign(cfg,await req({action:'cel_review_options',story:String(cfg.id)}));status.textContent='';people.innerHTML=cfg.people.map(p=>'<label><input type="checkbox" value="'+esc(p.id)+'">'+(p.avatar?'<img alt="" src="'+esc(p.avatar)+'">':'')+esc(p.name)+'</label>').join('');contents.innerHTML=kinds[tab].map(k=>{const files=cfg.choices[k];if(files){const entries=Object.entries(files);return entries.length?entries.map(([id,n])=>'<label><input type="checkbox" data-kind="'+k+'" value="'+esc(id)+'"><span>'+esc(cfg.labels[k])+' · '+esc(n)+'</span><small>'+(['full','summary_audio','cover'].includes(k)?'Validé':k==='social'?'Aperçu prêt':'Enregistré')+'</small></label>').join(''):'<label><input type="checkbox" disabled><span>'+esc(cfg.labels[k])+'</span><small>Aucune version disponible</small></label>';}const pv=cfg.previews[k];return '<div class="cr-content-item"><label><input type="checkbox" data-kind="'+k+'" value="0" '+(pv===''?'disabled':'')+'><span>'+esc(cfg.labels[k])+'</span><small>'+(pv===''?'Vide':esc(cfg.versions[k]||'Version enregistrée'))+'</small></label>'+(pv?'<details class="cr-preview"><summary>Voir '+(k.includes('summary')?'le résumé':'le texte')+'</summary><div>'+esc(pv)+'</div></details>':'')+'</div>';}).join('');modal.querySelector('.cr-deadline-on').checked=false;modal.querySelector('.cr-date').value='';modal.querySelector('.cr-deadline').hidden=true;send.disabled=false;}catch(e){status.textContent=e.message;}finally{busy=false;}}
modal.querySelector('.cr-deadline-on').onchange=e=>modal.querySelector('.cr-deadline').hidden=!e.target.checked;
modal.querySelectorAll('.cr-close').forEach(b=>b.onclick=()=>{if(!busy)modal.close();});modal.addEventListener('cancel',e=>{if(busy)e.preventDefault();});
async function req(data){const r=await fetch(cfg.url,{method:'POST',credentials:'same-origin',body:new URLSearchParams({nonce:cfg.nonce,...data})});const j=await r.json();if(!r.ok||!j.success)throw Error(j.data?.message||'Action impossible.');return j.data;}
modal.querySelector('.cr-send').onclick=async()=>{if(busy)return;const selected=[...people.querySelectorAll(':checked')].map(e=>e.value),items=[...contents.querySelectorAll('input:checked')];const deadline=modal.querySelector('.cr-deadline-on').checked?modal.querySelector('.cr-date').value:'';if(!selected.length||!items.length){status.textContent='Choisis au moins un relecteur et un contenu.';return;}if(modal.querySelector('.cr-deadline-on').checked&&!deadline){status.textContent='Renseigne la date et l’heure.';return;}busy=true;const button=modal.querySelector('.cr-send');button.disabled=true;status.textContent='Enregistrement de la version…';let ok=0,errors=[];try{if(typeof form.celReviewFlush!=='function'||!await form.celReviewFlush())throw Error('Enregistre l’histoire avant l’envoi.');for(const item of items)for(const person of selected){status.textContent='Envoi '+(ok+errors.length+1)+' / '+(items.length*selected.length)+'…';try{await req({action:'cel_review_send',story:String(cfg.id),kind:item.dataset.kind,person,media:item.value,deadline});ok++;}catch(e){errors.push(cfg.labels[item.dataset.kind]+' / '+person+' : '+e.message);}}rows=await req({action:'cel_review_rows',story:String(cfg.id)});renderRows();status.textContent=ok+' demande(s) envoyée(s). '+errors.join(' · ');if(!errors.length)modal.close();}catch(e){status.textContent=e.message;}finally{busy=false;button.disabled=false;}};
function addTrigger(row){if(!row||row.querySelector(':scope > .cr-trigger'))return;const trigger=document.createElement('button');trigger.type='button';trigger.setAttribute('aria-label','Envoyer pour relecture');trigger.title='Envoyer pour relecture';trigger.className='button cr-trigger';trigger.innerHTML='<span class="dashicons dashicons-email-alt" aria-hidden="true"></span>';trigger.onclick=async e=>{e.preventDefault();e.stopPropagation();if(typeof form.celReviewFlush==='function'&&!await form.celReviewFlush()){alert('Enregistre l’histoire avant de continuer.');return;}const u=new URL(location.href);u.searchParams.set('tab','progress');u.searchParams.set('review_new','1');location.href=u.href;};const state=row.querySelector(':scope > select');if(state)row.insertBefore(trigger,state);else row.append(trigger);}
const block=document.createElement('section');block.className='cr-return';block.innerHTML='<h3>Retours des relecteurs</h3><div class="cr-return-list"></div>';let lastSection='';
function section(){return form.querySelector('.draft-subtab[aria-selected="true"]')?.dataset.section||'text';}
function allowed(){if(tab==='original')return ['original','summary'];if(tab==='illustrations')return ['illustration'];if(tab==='activities')return ['activity'];const k=section();if(tab==='audio')return ({text:['original','summary'],files:['full','summary_audio'],montage:['full','summary_audio'],artwork:['cover']})[k]||[];return ({text:['original','summary'],files:['book'],recap:['book_cover','book_illustration'],final:['book','book_audio','book_cover','book_illustration']})[k]||[];}
function anchor(c){return c.kind==='text'?'« '+c.quote+' »':c.kind==='time'?Math.floor(c.time/60)+':'+String(Math.floor(c.time%60)).padStart(2,'0'):c.kind==='page'?'Page '+c.page:'Commentaire général';}

const feedbackDialog=document.createElement('dialog');feedbackDialog.className='cr-modal cr-feedback-modal';feedbackDialog.innerHTML='<div class="cr-head"><h2>Retours du relecteur</h2><button class="button cr-fclose" type="button" aria-label="Fermer">×</button></div><div class="cr-fbody"></div><p class="cr-fstatus" role="status"></p>';document.body.append(feedbackDialog);
const fbody=feedbackDialog.querySelector('.cr-fbody'),fstatus=feedbackDialog.querySelector('.cr-fstatus');let activePerson='',feedbackBusy=false;
feedbackDialog.querySelector('.cr-fclose').onclick=()=>{if(!feedbackBusy)feedbackDialog.close();};feedbackDialog.addEventListener('cancel',e=>{if(feedbackBusy)e.preventDefault();});
const filteredRows=()=>rows.filter(r=>allowed().includes(r.kind));
const textKind=r=>tab==='original'?r.kind==='original':tab==='audio'?r.kind==='adapt_audio':tab==='book'?r.kind==='adapt_book':false;
const editor=()=>window.tinymce?.get('cel_draft_'+tab);
function rangeFor(quote){const ed=editor();if(!ed||!ed.initialized||ed.isHidden()||!quote||/[\r\n]/.test(quote))return null;const doc=ed.getDoc(),root=ed.getBody(),walker=doc.createTreeWalker(root,4);let node,all='',parts=[];while(node=walker.nextNode()){const start=all.length;all+=node.nodeValue;parts.push({node,start,end:all.length});}const first=all.indexOf(quote);if(first<0||all.indexOf(quote,first+1)>=0)return null;const last=first+quote.length,from=parts.find(p=>p.start<=first&&p.end>first),to=parts.find(p=>p.start<last&&p.end>=last);if(!from||!to)return null;const parent=n=>n.parentElement.closest('p,div,li,h1,h2,h3,h4,h5,h6,blockquote')||root;if(parent(from.node)!==parent(to.node))return null;const range=doc.createRange();range.setStart(from.node,first-from.start);range.setEnd(to.node,last-to.start);return range;}


function commentCard(r,c){const state=c.admin_action||'pending';return '<div class="cr-comment" data-cid="'+esc(c.id)+'"><small>'+esc(anchor(c))+'</small><p>'+esc(c.comment||({highlight:'Passage surligné',strike:'Passage barré',dim:'Passage masqué (atténué)'})[c.style]||'')+'</p>'+(c.suggestion?'<p><b>Proposition :</b> '+esc(c.suggestion)+'</p>':'')+'<div class="cr-actions"><button title="Valider — transférer uniquement le commentaire" aria-label="Valider" type="button" class="button cr-action" style="color:#478358!important" data-op="disposition" data-value="accepted"><span class="dashicons dashicons-yes-alt"></span></button><button title="À réfléchir" aria-label="À réfléchir" type="button" class="button cr-action" style="color:#c48a38!important" data-op="disposition" data-value="workspace"><span class="dashicons dashicons-editor-help"></span></button><button title="Ignorer" aria-label="Ignorer" type="button" class="button cr-action" style="color:#bd5147!important" data-op="disposition" data-value="dismissed"><span class="dashicons dashicons-trash"></span></button></div><small>'+esc(({accepted:'Retenu',integrated:'Retenu',workspace:'À réfléchir',dismissed:'Ignoré'})[state]||'À traiter')+'</small><div class="cr-thread">'+(c.thread||[]).map(x=>'<p><strong>'+esc(x.by==='admin'?'Moi':r.person)+' : </strong>'+esc(x.text)+'</p>').join('')+'</div><details><summary>💬 Répondre</summary><textarea class="cr-reply-text" placeholder="Ton message…"></textarea><button type="button" class="button cr-action" data-op="reply">Envoyer</button></details></div>';}
function detailRow(r){return '<section class="cr-task-detail" data-id="'+r.id+'"><h3>'+esc(r.label)+(r.file?' · '+esc(r.file):'')+'</h3><p class="cr-muted">'+esc(r.status)+' · '+(r.grade===null?'Pas encore de note':r.grade+'/10')+(r.deadline?' · Avant le '+esc(r.deadline):'')+'</p><p>'+esc(r.verdict==='approved'?'Validé par le relecteur':r.verdict==='correction'?'Corrections demandées':'')+' '+esc(r.general||'')+'</p>'+r.comments.map(c=>commentCard(r,c)).join('')+'<div class="cr-actions">'+(['todo','working'].includes(r.state)?'<button type="button" class="button cr-action cr-danger" data-op="cancel">Annuler la demande</button>':'')+(r.state==='done'?'<button type="button" class="button cr-action" data-op="validate" '+(r.comments.some(c=>!['accepted','workspace','dismissed','integrated'].includes(c.admin_action))?'disabled':'')+'>'+ (r.comments.some(c=>['accepted','workspace'].includes(c.admin_action))?'Valider et envoyer à l’atelier':'Valider la vérification')+'</button>':'')+'</div></section>';}
function renderFeedback(){feedbackDialog.querySelector('h2').textContent='Retours de '+activePerson;fbody.innerHTML=filteredRows().filter(r=>r.person===activePerson).map(detailRow).join('');}
function renderRows(){shareWorkspace();const list=block.querySelector('.cr-return-list'),groups={};for(const r of filteredRows())(groups[r.person]??=[]).push(r);list.innerHTML=Object.entries(groups).map(([name,rs])=>'<div class="cr-review-line"><div><strong>Retours de '+esc(name)+'</strong><small>'+rs.length+' demande(s) · '+rs.reduce((n,r)=>n+r.comments.filter(c=>!['dismissed','integrated'].includes(c.admin_action)).length,0)+' commentaire(s)</small><small>'+esc([...new Set(rs.map(r=>r.status))].join(' · '))+'</small></div><button type="button" class="button cr-view" data-person="'+esc(name)+'">Voir</button></div>').join('')||'<p class="cr-muted">Aucun retour pour le moment.</p>';renderWorkspace();}
block.addEventListener('click',e=>{const b=e.target.closest('.cr-view');if(!b)return;activePerson=b.dataset.person;fstatus.textContent='';renderFeedback();feedbackDialog.showModal();});

const workspace=document.createElement('aside');workspace.className='cr-workspace';workspace.hidden=true;workspace.innerHTML='<div class="cr-whead"><strong>Commentaires <span class="cr-wcount"></span></strong><button type="button" class="button cr-wclose" aria-label="Fermer les commentaires" title="Fermer les commentaires"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button></div><p class="cr-wstatus" role="status"></p><div class="cr-wlist"></div>';
const workspaceStatus=workspace.querySelector('.cr-wstatus');let workspaceOpen=false;const reopenKey='cel-review-reopen-'+cfg.id+'-'+tab;try{workspaceOpen=sessionStorage.getItem(reopenKey)==='1';sessionStorage.removeItem(reopenKey);}catch(e){}const bubble=document.createElement('button');bubble.type='button';bubble.className='button cr-editor-action cr-bubble';bubble.title='Commentaires des relecteurs';bubble.setAttribute('aria-label','Commentaires des relecteurs');bubble.innerHTML='<span class="dashicons dashicons-admin-comments" aria-hidden="true"></span><span class="cr-action-label">Commentaires</span><span class="cr-comment-count">0</span>';
bubble.onclick=()=>{workspaceOpen=!workspaceOpen;renderWorkspace();};workspace.querySelector('.cr-wclose').onclick=()=>{workspaceOpen=false;renderWorkspace();};
function refreshHighlights(pinned){const ed=editor();if(!ed?.initialized||ed.isHidden())return;const doc=ed.getDoc(),win=doc.defaultView;if(!win?.CSS?.highlights||!win.Highlight)return;
let style=doc.getElementById('cel-review-highlight-style');if(!style){style=doc.createElement('style');style.id='cel-review-highlight-style';style.textContent='::highlight(cel-review-accepted){background:#dcebcf;color:inherit}::highlight(cel-review-maybe){background:#f9e3be;color:inherit}::highlight(cel-review-strike){text-decoration:line-through}::highlight(cel-review-dim){color:#999}';doc.head.append(style);}
const accepted=[],maybe=[],strike=[],dim=[];for(const {c} of pinned){if(c.kind!=='text')continue;const range=rangeFor(c.quote);if(range){(c.admin_action==='workspace'?maybe:accepted).push(range);if(c.style==='strike')strike.push(range);if(c.style==='dim')dim.push(range);}}
win.CSS.highlights.set('cel-review-accepted',new win.Highlight(...accepted));win.CSS.highlights.set('cel-review-maybe',new win.Highlight(...maybe));win.CSS.highlights.set('cel-review-strike',new win.Highlight(...strike));win.CSS.highlights.set('cel-review-dim',new win.Highlight(...dim));}
function workspaceCard(r,c){const text=['original','adapt_audio','adapt_book','book','summary'].includes(r.kind);const name=r.person_full_name||r.person||'Relecteur',avatar=r.person_avatar;return '<div class="cr-comment" data-cid="'+esc(c.id)+'"><div class="cr-float-head"><span class="cr-float-avatar" role="img" aria-label="'+esc(name)+'" title="'+esc(name)+'">'+(avatar?'<img src="'+esc(avatar)+'" alt="">':esc(name.charAt(0).toUpperCase()))+'</span><span class="cr-work-state">'+(c.admin_action==='workspace'?'À réfléchir':'Retenu')+'</span><div class="cr-float-actions">'+(c.kind==='text'?'<button type="button" class="button cr-locate" data-quote="'+esc(c.quote)+'" aria-label="Localiser le passage" title="Localiser le passage"><span class="dashicons dashicons-location" aria-hidden="true"></span></button>':'')+(text?'<button type="button" class="button cr-toggle-correction" aria-label="Corriger le texte" title="Corriger le texte" aria-expanded="false"><span class="dashicons dashicons-edit" aria-hidden="true"></span></button>':'')+'<button type="button" class="button cr-action cr-discard" data-op="workspace_discard" aria-label="Ignorer" title="Ignorer"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button></div></div><small class="cr-float-quote">'+esc(anchor(c))+'</small><p class="cr-float-copy">'+esc(c.comment||'Passage annoté')+'</p>'+(c.suggestion?'<p class="cr-float-suggestion"><b>Proposition :</b> '+esc(c.suggestion)+'</p>':'')+'<small class="cr-float-unlocated" hidden>Passage à relocaliser</small>'+(text?'<div class="cr-float-correction" hidden><label class="cr-work-replacement">Passage actuel<textarea class="cr-quote" rows="2">'+esc(c.quote||'')+'</textarea></label><label class="cr-work-replacement">Nouvelle formulation<textarea class="cr-replacement" rows="3">'+esc(c.suggestion||c.quote||'')+'</textarea></label><button type="button" class="button cr-action cr-apply" data-op="apply-workspace"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> Appliquer et créer une version</button></div>':'')+'<p class="cr-float-status" role="status"></p></div>';}
const noteList=workspace.querySelector('.cr-wlist');let noteFrame=0,noteWriting=null,noteEditorFrame=null,noteDoc=null,noteBody=null,noteCardsObserver=null,observedEditor=null;
const scheduleNoteLayout=()=>{if(!noteFrame)noteFrame=requestAnimationFrame(()=>{noteFrame=0;layoutNotes();});};
const noteResize=typeof ResizeObserver==='function'?new ResizeObserver(scheduleNoteLayout):null;
const frameStyleObserver=new MutationObserver(scheduleNoteLayout);
function setNoteWriting(writing){if(noteWriting===writing)return;if(noteWriting){noteWriting.classList.remove('cr-anchored-writing','cr-anchored-wide');noteResize?.unobserve(noteWriting);}noteWriting=writing;if(writing)noteResize?.observe(writing);}
function mountNoteLane(){const ed=editor(),wrap=ed?.getContainer()?.closest('.wp-editor-wrap')||form.querySelector('#wp-cel_draft_'+tab+'-wrap');const writing=wrap?.closest('.draft-writing-workspace');if(!wrap||!writing)return false;setNoteWriting(writing);if(workspace.parentNode!==writing||workspace.nextElementSibling!==wrap)writing.insertBefore(workspace,wrap);writing.classList.toggle('cr-anchored-writing',workspaceOpen);if(!workspaceOpen)writing.classList.remove('cr-anchored-wide');scheduleNoteLayout();return true;}
function getNoteFrame(ed){return ed?.iframeElement||ed?.getContainer()?.querySelector('iframe')||null;}
function observeNoteFrame(ed){const frame=getNoteFrame(ed),doc=ed?.initialized?ed.getDoc():null,body=ed?.initialized?ed.getBody():null;if(frame===noteEditorFrame&&doc===noteDoc&&body===noteBody)return;if(noteEditorFrame)noteResize?.unobserve(noteEditorFrame);if(noteBody)noteResize?.unobserve(noteBody);if(noteDoc)noteDoc.removeEventListener('scroll',scheduleNoteLayout,true);frameStyleObserver.disconnect();noteEditorFrame=frame;noteDoc=doc;noteBody=body;if(frame){noteResize?.observe(frame);frameStyleObserver.observe(frame,{attributes:true,attributeFilter:['style','class']});}if(body)noteResize?.observe(body);if(doc){doc.addEventListener('scroll',scheduleNoteLayout,true);doc.fonts?.ready?.then(scheduleNoteLayout);}}
function layoutNotes(){if(!noteWriting||workspace.hidden){noteList.classList.remove('cr-wlist-anchored');noteList.style.height='';return;}const ed=editor(),frame=getNoteFrame(ed);const wide=noteWriting.clientWidth>=820;noteWriting.classList.toggle('cr-anchored-wide',wide);const anchored=wide&&ed?.initialized&&!ed.isHidden()&&frame&&frame.offsetWidth>0&&frame.getBoundingClientRect().width>0;
const cards=[...noteList.querySelectorAll(':scope > .cr-float-note')];noteList.classList.toggle('cr-wlist-anchored',!!anchored);
if(!anchored){noteList.style.height='';workspace.style.removeProperty('--cr-head-shift');workspace.style.removeProperty('--cr-head-width');noteList.style.removeProperty('--cr-note-shift');noteList.style.removeProperty('--cr-note-width');for(const card of cards){card.style.top='';const label=card.querySelector('.cr-float-unlocated');if(label)label.hidden=true;}return;}
const frameRect=frame.getBoundingClientRect(),listRect=noteList.getBoundingClientRect(),scale=frameRect.width/frame.offsetWidth,offset=frameRect.top-listRect.top+frame.clientTop*scale;
const pageRect=ed.getBody()?.getBoundingClientRect(),writingRect=noteWriting.getBoundingClientRect(),viewportRect=(frame.closest('.draft-zoom-viewport')||frame.parentElement).getBoundingClientRect();
// The white sheet is centered inside the gray TinyMCE canvas and changes width with zoom.
// Keep notes 12 px from its visible right edge, using the reserved rail only when the page fills the canvas.
const pageRight=pageRect?frameRect.left+(pageRect.right+frame.clientLeft)*scale:viewportRect.right;
const visibleRight=Math.min(pageRight,viewportRect.right);
const railWidth=Math.min(275,Math.max(200,noteList.clientWidth));
const latestLeft=Math.max(writingRect.left,writingRect.right-railWidth-8);
const left=Math.max(writingRect.left,Math.min(visibleRight+12,latestLeft));
const shift=Math.round(left-listRect.left),headShift=Math.round(left-workspace.getBoundingClientRect().left);if(workspace.style.getPropertyValue('--cr-head-shift')!==headShift+'px')workspace.style.setProperty('--cr-head-shift',headShift+'px');if(workspace.style.getPropertyValue('--cr-head-width')!==railWidth+'px')workspace.style.setProperty('--cr-head-width',railWidth+'px');
if(noteList.style.getPropertyValue('--cr-note-shift')!==shift+'px')noteList.style.setProperty('--cr-note-shift',shift+'px');
if(noteList.style.getPropertyValue('--cr-note-width')!==railWidth+'px')noteList.style.setProperty('--cr-note-width',railWidth+'px');
const positions=cards.map((card,index)=>{const locate=card.querySelector('.cr-locate'),range=locate?rangeFor(locate.dataset.quote):null,rect=range?.getClientRects()[0]||range?.getBoundingClientRect();const y=rect&&rect.height>0?Math.max(0,offset+rect.top*scale):null;const label=card.querySelector('.cr-float-unlocated');if(label)label.hidden=!locate||y!==null;return {card,index,y};}).sort((a,b)=>(a.y??Infinity)-(b.y??Infinity)||a.index-b.index);
let bottom=0;for(const {card,y} of positions){const top=Math.round(Math.max(y??bottom,bottom));const px=top+'px';if(card.style.top!==px)card.style.top=px;bottom=top+card.offsetHeight+10;}const height=Math.max(0,bottom-10)+'px';if(noteList.style.height!==height)noteList.style.height=height;}
window.addEventListener('resize',scheduleNoteLayout);document.addEventListener('scroll',scheduleNoteLayout,{capture:true,passive:true});
noteList.addEventListener('toggle',scheduleNoteLayout,true);
workspace.addEventListener('click',e=>{const b=e.target.closest('.cr-toggle-correction');if(!b)return;const panel=b.closest('.cr-comment')?.querySelector('.cr-float-correction');if(!panel)return;panel.hidden=!panel.hidden;b.setAttribute('aria-expanded',String(!panel.hidden));scheduleNoteLayout();});
function renderWorkspace(){const pinned=rows.flatMap(r=>transferred(r)&&textKind(r)?r.comments.filter(retained).map(c=>({r,c})):[]);bubble.querySelector('.cr-comment-count').textContent=String(pinned.length);bubble.classList.toggle('has-comments',pinned.length>0);bubble.setAttribute('aria-label','Commentaires des relecteurs ('+pinned.length+')');bubble.setAttribute('aria-expanded',String(workspaceOpen));workspace.hidden=!workspaceOpen;workspace.querySelector('.cr-wcount').textContent='('+pinned.length+')';mountNoteLane();noteCardsObserver?.disconnect();noteList.innerHTML=pinned.map(({r,c})=>'<section class="cr-float-note" data-id="'+r.id+'" data-tone="'+(c.admin_action==='workspace'?'maybe':'accepted')+'">'+workspaceCard(r,c)+'</section>').join('')||'<p class="cr-empty-notes">Aucun commentaire à traiter.</p>';if(typeof ResizeObserver==='function'){noteCardsObserver=new ResizeObserver(scheduleNoteLayout);noteList.querySelectorAll('.cr-float-note').forEach(card=>noteCardsObserver.observe(card));}refreshHighlights(workspaceOpen?pinned:[]);scheduleNoteLayout();}
function watchEditor(){const ed=editor();if(!ed)return;if(ed!==observedEditor){observedEditor=ed;const refresh=()=>{observeNoteFrame(ed);refreshHighlights(workspaceOpen?rows.flatMap(r=>transferred(r)&&textKind(r)?r.comments.filter(retained).map(c=>({r,c})):[]):[]);scheduleNoteLayout();};ed.on('init SetContent change undo redo input',refresh);if(ed.initialized)refresh();}else observeNoteFrame(ed);}
workspace.addEventListener('click',e=>{const b=e.target.closest('.cr-locate');if(!b)return;const status=b.closest('.cr-comment')?.querySelector('.cr-float-status')||workspaceStatus;const range=rangeFor(b.dataset.quote);if(!range){status.textContent='Le passage a changé ou apparaît plusieurs fois. Le commentaire est conservé.';return;}status.textContent='';const ed=editor();ed.focus();ed.selection.setRng(range);const frame=getNoteFrame(ed);if(frame&&frame.offsetWidth){const top=frame.getBoundingClientRect().top+range.getBoundingClientRect().top*(frame.getBoundingClientRect().width/frame.offsetWidth),delta=top-Math.max(110,window.innerHeight*.35);const fullscreen=frame.closest('.draft-writing-fullscreen');(fullscreen||window).scrollBy({top:delta,behavior:'smooth'});}scheduleNoteLayout();});
function showAssetNotes(entries,title){const dialog=document.createElement('dialog');dialog.className='cr-modal';dialog.innerHTML='<div class="cr-head"><h2>'+esc(title)+'</h2><button type="button" class="button">×</button></div><div class="cr-page-notes">'+entries.map(({r,c})=>'<section data-review-id="'+r.id+'" data-comment-id="'+esc(c.id)+'" style="border-left:3px solid '+(c.admin_action==='workspace'?'#d38a35':'#478358')+';padding-left:12px;margin:14px 0"><b>'+esc(r.person)+' · '+esc(anchor(c))+'</b><p style="white-space:pre-wrap">'+esc(c.comment)+'</p>'+(c.suggestion?'<p>'+esc(c.suggestion)+'</p>':'')+(c.attachments||[]).map(a=>'<p><a target="_blank" rel="noopener" href="'+esc(a.url)+'">'+esc(a.name)+'</a></p>').join('')+'<div class="cr-actions"><button type="button" class="button" data-asset-op="workspace_resolve" style="color:#306641!important"><span class="dashicons dashicons-yes-alt"></span> Corrigé</button><button type="button" class="button" data-asset-op="workspace_discard" style="color:#a6262d!important"><span class="dashicons dashicons-trash"></span> Ignorer</button></div></section>').join('')+'</div><p class="cr-page-status" role="status"></p><button type="button" class="button cr-open-review">Voir la demande de relecture</button>';document.body.append(dialog);dialog.querySelector('.cr-head button').onclick=()=>dialog.close();dialog.querySelector('.cr-open-review').onclick=goReview;dialog.addEventListener('close',()=>dialog.remove(),{once:true});dialog.addEventListener('click',async e=>{const b=e.target.closest('[data-asset-op]');if(!b||feedbackBusy)return;const box=b.closest('[data-review-id]');feedbackBusy=true;b.disabled=true;try{const result=await req({action:'cel_review_feedback',id:box.dataset.reviewId,comment_id:box.dataset.commentId,op:b.dataset.assetOp});rows=rows.map(r=>r.id===result.id?result:r);box.remove();renderRows();mountAssetNotes();if(!dialog.querySelector('[data-review-id]'))dialog.close();}catch(err){dialog.querySelector('.cr-page-status').textContent=err.message;b.disabled=false;}finally{feedbackBusy=false;}});dialog.showModal();}
function badge(target,entries,title,after=null){if(!target)return;const signature=entries.map(({r,c})=>r.id+':'+c.id+':'+c.admin_action).join('|');let b=target.querySelector(':scope > .cr-imported-badge');if(!signature){b?.remove();return;}if(b?.dataset.signature===signature)return;b?.remove();b=document.createElement('button');b.type='button';b.className='button cr-imported-badge';b.dataset.signature=signature;b.style.cssText='color:#a6262d!important;background:#fff0ee!important;border-color:#c44248!important;font-weight:750;padding:2px 7px;min-height:26px';b.textContent='! '+entries.length;b.title=title+' — '+entries.length+' remarque(s)';b.setAttribute('aria-label',b.title);b.onclick=e=>{e.preventDefault();e.stopPropagation();showAssetNotes(entries,title);};if(after)after.after(b);else target.append(b);}
function mountAssetNotes(){
 const retainedRows=rows.filter(r=>transferred(r)&&r.comments.some(retained)),entries=(test)=>retainedRows.flatMap(r=>r.comments.filter(c=>retained(c)&&test(r,c)).map(c=>({r,c})));
 if(tab==='book'){const matchesPage=(r,c,pid,n)=>{if(r.kind!=='book'||c.kind!=='page')return false;const ref=r.snapshot?.page_refs?.[c.page-1];if(ref)return ref===pid;return Number(r.snapshot?.media?.id)===Number(cfg.bookPdf)&&Number(r.snapshot?.pages)===Number(cfg.bookPageCount)&&Number(c.page)===n;};
 const mapped=new Set();const put=(target,pid,n,after=null)=>{const list=entries((r,c)=>matchesPage(r,c,pid,n));for(const {r,c} of list)mapped.add(r.id+':'+c.id);badge(target,list,'Commentaires · Page '+n,after);};
 form.querySelectorAll('.bk-page-tools').forEach(bar=>{const page=bar.querySelector('[data-bk-physical-select]');if(page)put(bar,page.dataset.bkPhysicalSelect,Number(page.textContent.match(/\d+/)?.[0]),page);});
 form.querySelectorAll('.bk-rail-page[data-bk-review-page]').forEach(tile=>put(tile,tile.dataset.bkReviewPage,Number(tile.dataset.bkReviewNumber)));
 const rail=form.querySelector('.bk-rail-tools');if(rail){const unmatched=entries((r,c)=>r.kind==='book'&&c.kind==='page'&&!mapped.has(r.id+':'+c.id));badge(rail,unmatched,'Pages du PDF relu à localiser');}
 }
 if(tab==='illustrations'||tab==='activities'){const selector=tab==='illustrations'?'.draft-illustration-row':'.draft-activity-row',kind=tab==='illustrations'?'illustration':'activity';form.querySelectorAll(selector).forEach(row=>{const ids=[...row.querySelectorAll('input[type=hidden]')].map(e=>Number(e.value)).filter(Boolean);badge(row.querySelector('.draft-ill-summary'),entries((r,c)=>(r.kind===kind||kind==='illustration'&&['book_illustration','book_cover'].includes(r.kind))&&ids.includes(Number(r.snapshot?.media?.id))),'Commentaires du visuel');});}
 if(tab==='original'||tab==='audio'){const summary=form.querySelector('#draft-common-summary');if(summary)badge(summary.parentElement,entries((r,c)=>r.kind==='summary'),'Commentaires du résumé');}
}

const versionsButton=document.createElement('button');versionsButton.type='button';versionsButton.className='button cr-editor-action cr-versions-action';versionsButton.title='Versions du texte';versionsButton.setAttribute('aria-label','Versions du texte');versionsButton.innerHTML='<span class="dashicons dashicons-backup" aria-hidden="true"></span><span class="cr-action-label">Historique</span>';
const editorActions=document.createElement('div');editorActions.className='cr-editor-actions';editorActions.append(bubble,versionsButton);
const versionsDialog=document.createElement('dialog');versionsDialog.className='cr-modal';versionsDialog.innerHTML='<div class="cr-head"><h2>Versions du texte</h2><button type="button" class="button cr-vclose" aria-label="Fermer">×</button></div><div class="cr-vlist"></div>';document.body.append(versionsDialog);versionsDialog.querySelector('.cr-vclose').onclick=()=>versionsDialog.close();
versionsButton.onclick=async()=>{const list=versionsDialog.querySelector('.cr-vlist');list.textContent='Chargement…';versionsDialog.showModal();try{if(!await form.celReviewFlush())throw Error('Enregistre le texte avant de consulter les versions.');const vs=await req({action:'cel_review_versions',story:String(cfg.id),tab});list.innerHTML='<p><ins style="background:#dcefdc;color:#245a31;text-decoration:none">Ajout</ins> · <del style="color:#a1262d">Suppression</del> · Comparaison avec la version précédente</p>'+vs.slice().reverse().map(v=>'<details class="cr-version"><summary><strong>V'+v.number+'</strong> · '+esc(v.date)+(v.current?' · Version actuelle':' · Archivée')+'</summary><div class="cr-version-text">'+v.diff_html+'</div></details>').join('')+'<p><a href="'+esc(new URL(cfg.history,location.href).href.replace(/page=cel-review-tasks&story=/,'page=cel-drafts&id=')+'&tab=history')+'" hidden>Historique</a></p>';}catch(e){list.textContent=e.message;}};
async function handleAction(e,root){const show=e.target.closest('.cr-integrate');if(show){show.closest('.cr-comment').querySelector('.cr-replace').hidden=false;return;}const b=e.target.closest('.cr-action');if(!b||feedbackBusy)return;const row=b.closest('[data-id]'),box=b.closest('[data-cid]'),r=rows.find(x=>x.id===Number(row?.dataset.id)),c=r?.comments.find(x=>x.id===box?.dataset.cid);if(!r)return;const output=root===fbody?fstatus:(box?.querySelector('.cr-float-status')||workspaceStatus);if(b.dataset.op==='cancel'&&!confirm('Annuler cette demande ? Les commentaires déjà reçus seront conservés.'))return;feedbackBusy=true;b.disabled=true;try{let op=b.dataset.op,value=b.dataset.value||'';if(op==='validate'&&!await form.celReviewFlush())throw Error('Enregistre tes modifications avant le transfert.');if(op==='apply-workspace'){const replacement=box.querySelector('.cr-replacement').value,quote=box.querySelector('.cr-quote').value;if(!quote.trim())throw Error('Indique le passage actuel à corriger.');if(!await form.celReviewFlush())throw Error('Enregistre tes modifications avant de continuer.');await req({action:'cel_review_apply_workspace',story:String(cfg.id),id:String(r.id),comment_id:c.id,quote,replacement});try{sessionStorage.setItem(reopenKey,'1');}catch(e){}location.reload();return;}const result=await req({action:'cel_review_feedback',id:String(r.id),op,value,comment_id:c?.id||'',message:box?.querySelector('.cr-reply-text')?.value||''});rows=rows.map(x=>x.id===result.id?result:x);if(value==='workspace'||value==='accepted')workspaceOpen=true;renderRows();if(feedbackDialog.open)renderFeedback();output.textContent=op==='validate'?(result.transfer_notice||'Retours envoyés à l’atelier.')+(result.validation_version?' · '+result.validation_version:''):op==='cancel'?'Demande annulée.':value==='integrated'?'Correction intégrée et versions conservées.':'Enregistré.';if(op==='validate'&&result.validation_version){location.reload();return;}}catch(e){output.textContent=e.message;}finally{feedbackBusy=false;b.disabled=false;}}
fbody.addEventListener('click',e=>handleAction(e,fbody));workspace.addEventListener('click',e=>handleAction(e,workspace));
const requestBlock=document.createElement('section');requestBlock.className='cr-prepare-block';requestBlock.innerHTML='<div><strong>Demande de relecture</strong><small>Prépare les contenus à vérifier, puis valide l’envoi dans ton application administratrice.</small></div><button type="button" class="button button-primary">Ouvrir une demande de relecture</button>';requestBlock.querySelector('button').onclick=async()=>{const btn=requestBlock.querySelector('button');if(btn.disabled)return;btn.disabled=true;try{if(typeof form.celReviewFlush==='function'&&!await form.celReviewFlush())throw Error('Enregistre l’histoire avant de continuer.');const u=new URL(location.href);u.searchParams.set('tab','progress');u.searchParams.set('review_new','1');location.href=u.href;}catch(e){let label=requestBlock.querySelector('small');label.textContent=e.message;btn.disabled=false;}};
const adaptNotice=document.createElement('section');adaptNotice.className='cr-adaptation-notice';
function renderAdaptNotice(){const pending=cfg.adaptationPending?.[tab]||[];adaptNotice.hidden=!pending.length;if(!pending.length)return;adaptNotice.innerHTML='<strong><span class="dashicons dashicons-warning"></span> Cette adaptation n’est pas à jour avec le texte original</strong><p>Dernière version : '+esc(cfg.versions.original||'')+' · '+pending.length+' correction(s) à examiner. Tes balises et tes scènes sont conservées.</p><div class="cr-actions"><button type="button" class="button button-primary" data-sync="apply" data-change="all">Reprendre la dernière version</button><button type="button" class="button" data-sync="keep" data-change="all">Conserver mon adaptation</button></div>'+pending.map(x=>'<details><summary>'+esc(x.quote||'Passage ajouté')+'</summary><p><b>Nouvelle formulation :</b> '+esc(x.replacement)+'</p><div class="cr-actions"><button type="button" class="button button-primary" data-sync="apply" data-change="'+esc(x.id)+'">Reprendre la correction</button><button type="button" class="button" data-sync="keep" data-change="'+esc(x.id)+'">Conserver ce passage</button></div></details>').join('')+'<p class="cr-adapt-status" role="status"></p>';}
renderAdaptNotice();adaptNotice.addEventListener('click',async e=>{const b=e.target.closest('[data-sync]');if(!b||feedbackBusy)return;feedbackBusy=true;b.disabled=true;try{if(!await form.celReviewFlush())throw Error('Enregistre tes modifications avant de continuer.');await req({action:'cel_review_sync_adaptation',story:String(cfg.id),kind:tab,change:b.dataset.change,choice:b.dataset.sync});location.reload();}catch(err){adaptNotice.querySelector('.cr-adapt-status').textContent=err.message;feedbackBusy=false;b.disabled=false;}});
function mount(){const key=section();const textSection=form.querySelector('#draft-section-text');if(['audio','book'].includes(tab)&&textSection&&adaptNotice.parentNode!==textSection)textSection.prepend(adaptNotice);mountAssetNotes();watchEditor();const toolbar=form.querySelector('#draft-section-text .draft-page-tools')||form.querySelector('.draft-proofread-toolbar');if(toolbar&&editorActions.parentNode!==toolbar){toolbar.append(editorActions);}if(workspace.parentNode===null&&toolbar)renderWorkspace();else if(workspace.parentNode)mountNoteLane();const target=tab==='original'?form.querySelector('#draft-writing-inline'):tab==='audio'?form.querySelector('#cel-audio-progress-fields'):(key==='text'?form.querySelector('#cel-book-writing-steps'):form.querySelector('#cel-book-interface .bk-grid > div:last-child')||form.querySelector('#cel-book-interface .draft-publish-side'));const stepPanel=tab==='original'?form.querySelector('#draft-writing-inline .draft-workflow'):tab==='audio'?form.querySelector('#cel-audio-progress-fields .draft-workflow'):tab==='book'?form.querySelector('.bk-fabrication .bk-white-panel')||form.querySelector('#cel-book-writing-steps'):null;const anchor=stepPanel||target||form.querySelector('.draft-workflow');if(anchor&&requestBlock.previousElementSibling!==anchor)anchor.after(requestBlock);else if(!anchor&&requestBlock.parentNode!==form)form.prepend(requestBlock);if(target&&block.parentNode!==target)target.append(block);if(lastSection!==key||!block.querySelector('.cr-return-list').hasChildNodes()){lastSection=key;renderRows();}block.hidden=true;}
let scheduled=false;const queue=()=>{if(scheduled)return;scheduled=true;requestAnimationFrame(()=>{scheduled=false;mount();});};new MutationObserver(queue).observe(form,{childList:true,subtree:true,attributes:true,attributeFilter:['aria-selected']});mount();
})();
</script>
<?php
 }
 static function admin(): void {
  if(!current_user_can('manage_options'))return;
  echo '<p><a class="button button-primary" href="'.esc_url(Celestin_Review_App::url('gestion')).'">Ouvrir mon application de gestion des relectures</a></p>';
  $story=absint($_GET['story']??0);$tasks=array_values(array_filter(self::list(),static fn($t)=>(!$story||(int)$t['story']===$story)&&current_user_can('edit_post',$t['story'])));
  $groups=self::groups($tasks);$cancelled=count(array_filter($groups,static fn($r)=>$r['state']==='cancelled'));
  $filter=($_GET['review_filter']??'')==='cancelled'?'cancelled':'sent';
  $visible=array_values(array_filter($groups,static fn($r)=>($r['state']==='cancelled')===($filter==='cancelled')));
  echo '<div class="wrap"><h1>Espace relecture</h1><p>Toutes les demandes, regroupées par envoi.</p><nav aria-label="Statut des demandes" style="display:flex;gap:8px;margin:12px 0 16px">';
  foreach(['sent'=>'Envoyées ('.(count($groups)-$cancelled).')','cancelled'=>'Annulées ('.$cancelled.')'] as $key=>$label){echo '<a class="button" '.($filter===$key?'aria-current="page" style="background:#fbe5cf;color:#292929;border-color:#e98932"':'style="color:#e98932;background:#fffdfa;border-color:#ddcbbb"').' href="'.esc_url(add_query_arg('review_filter',$key)).'">'.esc_html($label).'</a>';}
  echo '</nav><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(300px,100%),1fr));gap:12px">';
  foreach($visible as $r){$count=count(array_filter($r['parts'],static fn($p)=>$p['state']==='done'));$url=Celestin_Drafts::url(['id'=>$r['story'],'tab'=>'progress','review_request'=>$r['request']]);echo '<article style="border:1px solid #e8dfd3;border-radius:12px;background:#fffdfa;padding:16px"><small>'.esc_html(self::reading_label(self::reading_current($r['parts']))).' · '.esc_html(wp_date('d/m/Y H:i',$r['created'])).'</small><h2>'.esc_html(self::request_title($r)).'</h2><p>'.esc_html(Celestin_Review_App::full_name($r['person'])).' · '.esc_html(self::STATES[$r['state']]).'</p><p>'.esc_html($r['label']).'</p><p>'.(int)$count.'/'.count($r['parts']).' contenus vérifiés'.($r['deadline']?' · '.esc_html(self::remaining($r['deadline'])):'').'</p><a class="button" href="'.esc_url($url).'">Voir la demande</a></article>';}
  if(!$visible)echo '<p>'.($filter==='cancelled'?'Aucune demande annulée.':'Aucune demande envoyée pour le moment.').'</p>';echo '</div></div>';
 }
 static function nav_icon($key): string {
  // Use the original workshop pictograms for the same story formats.
  $workshop=['reviews'=>'edit-page','stories'=>'book','activities'=>'art'];
  if(isset($workshop[$key]))return '<span class="dashicons dashicons-'.$workshop[$key].' cel-workshop-icon" style="display:inline-block;font-size:inherit;width:1em;height:1em;line-height:1;flex:none;vertical-align:middle" aria-hidden="true"></span>';
  if($key==='audio')return '<svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 14v-3a9 9 0 0 1 18 0v3"/><rect x="3" y="12" width="5" height="8" rx="2"/><rect x="16" y="12" width="5" height="8" rx="2"/></svg>';
  $paths=['audio'=>'<path d="M3 14v-3a9 9 0 0 1 18 0v3"/><rect x="3" y="12" width="5" height="8" rx="2"/><rect x="16" y="12" width="5" height="8" rx="2"/>','activities'=>'<path d="M12 3a9 9 0 1 0 0 18h1.5a1.8 1.8 0 0 0 1.4-3c-.9-1 .1-2.5 1.4-2.5H18a3 3 0 0 0 3-3A9 9 0 0 0 12 3z"/><circle cx="7.5" cy="11" r=".7"/><circle cx="10" cy="7.5" r=".7"/><circle cx="14.5" cy="7.5" r=".7"/><circle cx="17.5" cy="11" r=".7"/>','social'=>'<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 10.5 6.8-4M8.6 13.5l6.8 4"/>','plus'=>'<path d="M12 5v14M5 12h14"/>','avatar'=>'<rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="9" cy="9" r="2"/><path d="m4 18 5-5 3 3 4-5 4 5"/>','lock'=>'<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/>','phone'=>'<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/>','stories'=>'<path d="M12 7c-3-3-6-3-10-2v15c4-1 7-1 10 2 3-3 6-3 10-2V5c-4-1-7-1-10 2zM12 7v15"/>','returns'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>','readers'=>'<circle cx="9" cy="8" r="3"/><path d="M2 21v-2a7 7 0 0 1 14 0v2M17 5a3 3 0 0 1 0 6m5 10v-2a6 6 0 0 0-4-5"/>','appearance'=>'<circle cx="12" cy="12" r="5"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1 1m12 12 1 1M5 19l1-1M18 6l1-1"/>','bell'=>'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>','profile'=>'<circle cx="12" cy="8" r="3.5"/><path d="M5 21v-2a7 7 0 0 1 14 0v2"/>','home'=>'<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path d="M9 21v-7h6v7"/>','reviews'=>'<path d="m14 5 5 5M4 20l5-1 12-12a2.1 2.1 0 0 0-5-5L4 14z"/>','history'=>'<path d="M3 12a9 9 0 1 0 2.7-6.4L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>'];
  return '<svg width="25" height="25" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($paths[$key]??'').'</svg>';
 }
 static function screen($person): void {
  $allTasks=self::list($person);$tasks=self::groups($allTasks);$taskId=absint($_GET['task']??0);$task=$taskId?self::get($taskId,$person):[];
  $view=sanitize_key($_GET['view']??'home');if(!in_array($view,['home','reviews','history','profile','notifications','avatar'],true))$view='home';
  $url=Celestin_Review_App::url();$counts=['todo'=>0,'working'=>0,'done'=>0];foreach($tasks as $t)if(isset($counts[$t['state']]))$counts[$t['state']]++;
  $unread=count(Celestin_Review_Push::alerts($person));$reviewCount=$counts['todo']+$counts['working'];
  ?>
<style>
.rv-bell,.rv-nav a>span{position:relative}.rv-nav a>span{width:36px;margin-left:auto;margin-right:auto}.rv-badge{position:absolute;top:-5px;right:-7px;min-width:19px;height:19px;display:grid;place-items:center;padding:0 4px;font:700 10px/1 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;font-style:normal;background:#b92f36;color:#fff;border:2px solid #fffdfa;border-radius:20px;z-index:2}.rv-nav .rv-badge{border-color:#e98932}
body{--paper:#f6f5ee;--card:#fffefa;--ink:#292929;--green:#e98932;--muted:#666666;--edge:#e5e5dc;--soft:#fae8d5;--mark:#f3d9a1;background:var(--paper);color:var(--ink)}body[data-theme=dark]{--paper:#25221f;--card:#302c28;--ink:#f4e8d7;--green:#ffb875;--muted:#c5b9ab;--edge:#4c453e;--soft:#38312b;--mark:#79582c}body[data-theme=sepia]{--paper:#f4e7d0;--card:#fff2db;--ink:#292929;--green:#e98932;--muted:#666666;--edge:#e3d3b6;--soft:#f5ddbc;--mark:#e8c17a}main{max-width:1100px;padding-bottom:calc(105px + env(safe-area-inset-bottom))}main>header{margin-bottom:20px}h1,h2,h3,.empty b{color:var(--ink)}.sub{color:var(--muted)}.panel{background:var(--card);border-color:var(--edge);color:var(--ink)}button{background:var(--green);border-color:var(--green);color:#292929}body[data-theme=dark] button{color:#222}button[hidden],section[hidden],div[hidden]{display:none!important}.secondary{color:var(--green);background:transparent}input,textarea,select{background:var(--card);color:var(--ink);border:1px solid var(--edge);border-radius:8px;padding:10px;font:inherit;width:100%;box-sizing:border-box}textarea{min-height:88px}a{color:var(--green)}.rv-top{--rv-header-bg:#f9ddbd;display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:20px;padding:calc(16px + env(safe-area-inset-top)) 0 16px;background:var(--rv-header-bg);box-shadow:0 0 0 100vmax var(--rv-header-bg);clip-path:inset(0 -100vmax);margin-top:calc(-30px - env(safe-area-inset-top))}body[data-theme=dark] .rv-top{--rv-header-bg:#493a2e}body[data-theme=sepia] .rv-top{--rv-header-bg:#f1d2aa}.rv-top:not(:first-of-type){margin-top:0}.rv-top .rv-identity small{background:var(--card);color:var(--ink)}.rv-top .rv-identity .review-avatar{background:var(--card)!important}.rv-top button,.rv-top a,.rv-tools button{width:auto;margin:0;padding:8px 12px;border:1px solid var(--edge);border-radius:9px;background:var(--card);color:var(--ink);text-decoration:none}.rv-hero{background:var(--soft);border:0}.rv-hero h2{font-size:27px}.rv-counts{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}.rv-counts a{padding:12px;background:var(--card);border:1px solid var(--edge);border-radius:13px;text-decoration:none;color:var(--ink);font-size:12px}.rv-counts b{display:block;font-size:28px}.rv-list{display:grid;gap:10px}.rv-item{display:flex;align-items:center;gap:12px;text-decoration:none;background:var(--card);border:1px solid var(--edge);border-radius:14px;padding:14px;color:var(--ink)}.rv-item>div{flex:1;min-width:0}.rv-item b{display:block;white-space:normal;overflow-wrap:anywhere;line-height:1.35}.rv-item>svg.cel-chevron,.rv-flow-row>svg.cel-chevron{flex:none;opacity:.65}.rv-crumb>svg.cel-chevron{width:12px;height:12px;flex:none;opacity:.65}@media(max-width:600px){.rv-item b,.rv-flow-name b{font-size:15px;line-height:1.35;overflow-wrap:anywhere}.rv-top a{padding:8px}.rv-item{gap:9px}}.rv-item small{display:block;color:var(--muted)}.rv-open{background:var(--green);color:#292929;padding:8px;border-radius:9px;font-size:13px}.rv-urgent{color:#b92f36!important;font-weight:700}.rv-deadline{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin:8px 0;padding:8px 0;border-top:1px solid var(--edge);font-size:14px}.rv-deadline span{color:var(--ink)}.rv-deadline-count{font-size:16px;font-variant-numeric:tabular-nums;color:var(--ink)}.rv-nav{position:fixed;bottom:0;left:0;right:0;background:var(--card);border-top:1px solid var(--edge);display:flex;justify-content:center;z-index:20;padding:8px 4px calc(9px + env(safe-area-inset-bottom))}.rv-nav a{flex:1;max-width:150px;text-decoration:none;text-align:center;color:var(--muted);font-size:12px;padding:4px}.rv-nav a span{display:block;font-size:22px;line-height:1.2}.rv-nav a span img,.rv-nav a span svg,.rv-nav a span .review-avatar{vertical-align:middle}.rv-nav a span{min-height:28px;display:grid;place-items:center;margin-bottom:3px}.rv-nav a span .review-avatar{font-size:13px!important}.rv-nav a[aria-current=page]{color:var(--green);font-weight:700}.rv-tools{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-bottom:14px}.rv-tools select{width:auto}.rv-reader{white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.8;font-family:Georgia,serif;font-size:22px;user-select:text;-webkit-user-select:text}.rv-reader mark{background:var(--mark);color:var(--ink);border-radius:3px}.rv-comments article{border-top:1px solid var(--edge);padding:10px 0}.rv-comments article p{margin:5px 0;white-space:pre-wrap}.rv-comments small{color:var(--muted)}.rv-comments button{width:auto;margin:4px 0}.rv-compose{scroll-margin-top:16px}.rv-compose[hidden]{display:none}.rv-audio{width:100%}.rv-pdf{width:100%;height:65vh;border:0;background:white}.rv-grade{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:5px;max-width:440px;margin:12px auto}.rv-grade button[aria-pressed=true]{background:#e98932}.cel-grade{text-align:center}.cel-grade[data-tone]{display:block;font-weight:750;font-size:clamp(22px,6vw,30px);line-height:1.3;margin:14px auto;overflow-wrap:anywhere;font-variant-numeric:tabular-nums}.cel-grade[data-tone=good]{color:#26723c!important}.cel-grade[data-tone=medium]{color:#a65108!important}.cel-grade[data-tone=poor]{color:#b52f35!important}body[data-theme=dark] .cel-grade[data-tone=good]{color:#9fe0ad!important}body[data-theme=dark] .cel-grade[data-tone=medium]{color:#ffb875!important}body[data-theme=dark] .cel-grade[data-tone=poor]{color:#ffabae!important}.cel-review-formats svg,.cel-review-formats .cel-workshop-icon{width:18px;height:18px;color:var(--green,#e98932)}.cel-review-formats .cel-workshop-icon{font-size:18px!important}.rv-phase{display:flex;align-items:center;gap:7px}.rv-phase svg,.rv-phase .cel-workshop-icon{width:20px;height:20px;color:var(--green,#e98932)}.rv-phase .cel-workshop-icon{font-size:20px!important}.rv-nav a>span>.cel-workshop-icon{font-size:25px!important;min-height:0;margin:0}.rv-item .cel-review-formats{margin:6px 0}.rv-grade button{margin:0;padding:8px 0;color:var(--ink);background:var(--card);border-color:var(--edge)}.rv-grade button[aria-pressed=true]{background:var(--green);color:#292929}.rv-section-title{display:flex;justify-content:space-between;align-items:center}.rv-section-title a{font-size:14px}#review-push-status{color:var(--muted)}.rv-reader-full{position:fixed;inset:0;z-index:30;background:var(--paper);padding:calc(16px + env(safe-area-inset-top)) 18px calc(16px + env(safe-area-inset-bottom));overflow:auto}.rv-reader-full .rv-reader{font-size:22px}body:has(.rv-reader-full){overflow:hidden}
 .rv-review-split{display:grid;grid-template-columns:minmax(0,1.8fr) minmax(0,1fr);gap:14px;align-items:start}.rv-review-split .panel{min-width:0}.rv-review-split .rv-reader{white-space:pre-wrap;overflow-wrap:anywhere;background:var(--card);padding:16px;border:1px solid var(--edge);border-radius:8px}.rv-comments article{border:1px solid var(--edge);border-left:3px solid #e98932;padding:10px;margin:9px 0;border-radius:8px}.rv-tools button{font-size:12px}.rv-rail{height:36px;position:relative;background:var(--soft);border:1px solid var(--edge);border-radius:6px;cursor:crosshair}.rv-wave{width:100%;height:62px;background:#edb879;border-radius:6px}.rv-pages{display:flex;gap:7px;align-items:center;justify-content:center;flex-wrap:wrap}.rv-pages button{width:auto;margin:0;padding:7px}.rv-pdf-image{display:block;width:100%;object-fit:contain;max-height:70vh;background:white}.rv-note-flags{display:flex;gap:5px;flex-wrap:wrap}.rv-note-flags button{width:auto!important;padding:5px 8px;margin:4px 0;color:#a64d3e;background:var(--card);border-color:#d8aa98}.rv-attachment{display:block;padding:5px 0;font-size:13px}@media(max-width:700px){.rv-review-split{grid-template-columns:minmax(0,1fr)}}

.rv-detail-flat main>.panel,.rv-detail-flat .rv-review-split .panel{border:0;box-shadow:none;background:transparent;padding:12px 0;margin:0 0 12px;border-radius:0}.rv-detail-flat .rv-review-split{gap:24px}.rv-detail-flat #rv-reading .rv-reader{border:0;border-radius:0;background:transparent;padding:4px 0 12px;line-height:1.75}.rv-detail-flat .rv-comments article{border:0;border-bottom:1px solid var(--edge);border-radius:0;background:transparent;padding:12px 0;margin:0}.rv-detail-flat #rv-reading.rv-reader-full{background:var(--paper);padding:calc(16px + env(safe-area-inset-top)) 18px calc(125px + env(safe-area-inset-bottom));margin:0}.rv-detail-flat .rv-tools{gap:5px}.rv-detail-flat .rv-tools button,.rv-detail-flat .rv-tools select{border:0;background:transparent;padding:8px;color:var(--ink)}.rv-detail-flat #rv-reading .rv-reading-toolbar{display:flex;align-items:center;justify-content:space-between;gap:4px;padding:8px 10px;margin:0 0 16px;border:1px solid var(--edge);border-radius:12px;background:var(--soft)}.rv-detail-flat #rv-reading .rv-reading-toolbar button,.rv-detail-flat #rv-reading .rv-reading-toolbar select{border:0;background:transparent;color:var(--ink);border-radius:7px;min-height:36px;padding:6px 8px;margin:0;width:auto;font-size:13px}.rv-detail-flat #rv-reading .rv-reading-toolbar button:hover,.rv-detail-flat #rv-reading .rv-reading-toolbar select:hover{background:var(--card)}.rv-detail-flat #rv-reading .rv-reading-toolbar button:focus-visible,.rv-detail-flat #rv-reading .rv-reading-toolbar select:focus-visible{outline:2px solid var(--green);outline-offset:1px}.rv-detail-flat #rv-reading .rv-reading-toolbar button[data-rv-theme][aria-pressed=true]{background:var(--card);box-shadow:inset 0 0 0 1px var(--green)}@media(max-width:420px){.rv-detail-flat #rv-reading .rv-reading-toolbar{justify-content:flex-start;gap:2px;padding:6px}.rv-detail-flat #rv-reading .rv-reading-toolbar button,.rv-detail-flat #rv-reading .rv-reading-toolbar select{padding:5px 6px;font-size:12px;min-height:34px}}.rv-detail-flat .rv-kind{display:block;color:var(--green);font-weight:650}.rv-mark{border-radius:2px;cursor:pointer}.rv-mark-highlight,.rv-mark-comment{background:var(--mark)}.rv-mark-strike{text-decoration:line-through;text-decoration-thickness:1.5px;text-decoration-color:currentColor}.rv-mark-dim{opacity:.42}.rv-correct-tools{position:fixed;z-index:45;bottom:calc(78px + env(safe-area-inset-bottom));left:50%;transform:translateX(-50%);width:min(520px,calc(100% - 24px));box-sizing:border-box;background:var(--card);border:1px solid var(--edge);border-radius:13px;box-shadow:0 5px 25px #30281f26;padding:9px 10px;user-select:none;-webkit-user-select:none}.rv-correct-tools[hidden]{display:none!important}.rv-correct-head{display:flex;align-items:center;gap:8px;color:var(--muted);font-size:12px;margin-bottom:5px}.rv-correct-head span{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.rv-correct-head button{width:34px!important;min-height:30px;padding:0!important;margin:0!important;background:transparent;color:var(--ink);border:0;font-size:21px}.rv-correct-actions{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:3px}.rv-correct-actions button{width:100%;margin:0;padding:7px 2px;min-height:54px;background:transparent;color:var(--ink);border:0;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;font-size:11px;font-weight:600;white-space:nowrap}.rv-correct-actions button svg{width:22px;height:22px;color:var(--green)}.rv-correct-actions button[data-style=highlight] svg{color:#e98932}.rv-correct-actions button:active{background:var(--soft)}#rv-correct-status:empty,#rv-compose-status:empty{display:none}#rv-correct-status{font-size:12px;margin:6px 0 0}.rv-correcting main{padding-bottom:calc(225px + env(safe-area-inset-bottom))}body:has(.rv-reader-full) .rv-correct-tools{bottom:calc(12px + env(safe-area-inset-bottom))}.rv-compose{width:min(580px,calc(100% - 24px));max-height:85dvh;overflow:auto;box-sizing:border-box;border:1px solid var(--edge);border-radius:14px;background:var(--card);color:var(--ink);padding:18px;margin:auto}.rv-compose:not([open]){display:none}.rv-compose::backdrop{background:#29282070}.rv-compose-head{display:flex;gap:10px;align-items:flex-start;margin-bottom:14px}.rv-compose-head h3{flex:1;min-width:0;overflow-wrap:anywhere;max-height:110px;overflow:auto;font-size:16px}.rv-compose-head button{width:36px;margin:0;padding:5px}.rv-compose label{display:block;margin:10px 0 5px;font-size:13px}.rv-compose textarea{font-size:16px}.rv-compose #rv-compose-status{color:var(--muted);font-size:13px}.rv-compose-head h3{font-weight:500;max-height:none;overflow:visible}.rv-quote-context{line-height:1.65;font-size:15px;font-weight:400;white-space:pre-wrap;overflow-wrap:anywhere;max-height:180px;overflow:auto;margin:0 0 14px;padding:4px 0;color:var(--ink)}.rv-quote-context[hidden]{display:none}.rv-custom-player[hidden],.rv-audio[hidden]{display:none!important}.rv-custom-player input[type=range]{width:100%;margin:8px 0;accent-color:#e98932}.rv-audio-skip{display:flex;align-items:center;justify-content:center;gap:clamp(2px,2vw,12px);margin:8px 0;flex-wrap:nowrap}.rv-audio-skip button,.rv-audio-context .rv-audio-skip button{display:inline-grid;place-items:center;flex:0 1 44px;width:44px;height:44px;min-width:36px;min-height:44px;margin:0;padding:4px;border:0;border-radius:50%;background:transparent;color:var(--ink)}.rv-audio-skip button svg{width:32px;height:32px;display:block}.rv-audio-skip button.audio-play-control,.rv-audio-context .rv-audio-skip button.audio-play-control{flex:0 0 52px;width:52px;height:52px;background:#e98932;color:#292929}.rv-audio-skip button.audio-play-control svg{width:27px;height:27px}.rv-audio-skip button:focus-visible{outline:2px solid #e98932;outline-offset:2px}.rv-audio-context{margin:0 0 14px;padding:10px 0;border-bottom:1px solid var(--edge)}.rv-audio-context[hidden]{display:none!important}.rv-audio-context-times{display:flex;align-items:center;justify-content:space-between;gap:6px;font-size:12px;color:var(--muted);font-variant-numeric:tabular-nums}.rv-audio-context-times strong{color:var(--ink)}.rv-audio-context input[type=range]{width:100%;margin:8px 0;accent-color:#e98932}.rv-audio-context .rv-audio-skip button{white-space:nowrap}.rv-quote-context .rv-context-muted{opacity:.48}.rv-quote-context mark{background:#ffe27a;color:#292929;font-weight:400;border-radius:2px;box-decoration-break:clone;-webkit-box-decoration-break:clone}.rv-detail-flat .rv-audio-note-row{box-shadow:none}.rv-compose #rv-chaty:disabled{opacity:.42;filter:blur(.35px) grayscale(1);cursor:not-allowed;pointer-events:none}.rv-compose #rv-chaty-state{display:block;color:var(--muted);font-size:12px;margin:3px 0}.rv-compose #rv-chaty-state:empty{display:none}.rv-note-actions{display:flex;align-items:center;justify-content:flex-end;gap:8px;margin-top:12px}.rv-note-actions button{width:auto;margin:0;min-height:42px;padding:8px 12px;display:inline-flex;align-items:center;justify-content:center;gap:6px}.rv-note-actions button[hidden]{display:none!important}.rv-note-actions svg{width:21px;height:21px;flex:none}.rv-edit-note #rv-cancel-note{display:none}.rv-edit-note #rv-save-note span{display:none}.rv-edit-note #rv-save-note{min-width:44px;background:var(--green);color:#292929}.rv-edit-note #rv-trash-note{min-width:44px;color:#b24c40;border-color:var(--edge);background:transparent}#rv-existing-files a{display:block;font-size:13px;overflow-wrap:anywhere}.rv-compose.rv-edit-note{width:min(410px,calc(100% - 24px));max-width:410px;border-radius:14px;margin:auto;padding:16px}.rv-compose.rv-edit-note #rv-comment{min-height:100px}.rv-compose.rv-edit-note #rv-files-wrap{margin-top:8px}.rv-compose.rv-edit-note #rv-files-wrap input{font-size:12px}@media(max-width:700px){.rv-detail-flat .rv-review-split{gap:12px}.rv-detail-flat #rv-reading .rv-reader{padding:0 2px 10px}.rv-compose{width:100%;max-width:100%;margin:auto 0 0;border-radius:16px 16px 0 0;padding:16px 18px calc(16px + env(safe-area-inset-bottom));max-height:83dvh}.rv-compose#rv-compose,.rv-compose#rv-compose.rv-edit-note{position:fixed;inset:0;width:100%;height:100%;height:100dvh;max-width:none;max-height:none;margin:0;border:0;border-radius:0;padding:calc(16px + env(safe-area-inset-top)) 18px calc(16px + env(safe-area-inset-bottom));overflow-y:auto;overscroll-behavior:contain}.rv-compose#rv-compose .rv-compose-head{position:sticky;top:0;background:var(--card);z-index:2;padding:4px 0 10px}.rv-compose#rv-compose .rv-quote-context{max-height:none}.rv-compose#rv-compose textarea{min-height:110px}.rv-compose#rv-compose .rv-note-actions{position:sticky;bottom:0;background:var(--card);padding:10px 0;z-index:2}}

.rv-audio-detail #rv-audio-station{position:sticky;top:env(safe-area-inset-top,0px);z-index:5;background:var(--paper);padding:8px 0 10px;margin-bottom:8px;border-bottom:1px solid var(--edge);overflow-anchor:none}.rv-audio-detail #rv-audio-station h2{margin:0 0 4px;font-size:16px}.rv-audio-detail #rv-audio-station #rv-time{margin:6px 0 0;min-height:44px;padding:8px 10px}.rv-audio-detail #rv-audio-station .rv-wave{height:42px}.rv-audio-detail #rv-audio-station .rv-rail{height:32px}.rv-audio-detail #rv-comments{max-height:clamp(112px,27vh,320px);max-height:clamp(112px,27dvh,320px);overflow-y:auto;overscroll-behavior-y:contain;overflow-anchor:none;scrollbar-width:thin;-webkit-overflow-scrolling:touch}.rv-audio-detail #rv-comments:focus-visible{outline:2px solid var(--green);outline-offset:2px}.rv-audio-detail .rv-comments{padding-top:0!important}.rv-audio-detail .rv-comments h2{display:flex;align-items:center;gap:6px;margin-bottom:8px}.rv-audio-detail .rv-comments h2 small{font-size:13px;font-weight:400}.rv-detail-flat .rv-audio-note-row{display:flex;align-items:center;gap:12px;width:100%;margin:0;padding:13px 2px;background:transparent;color:var(--ink);border:0;border-bottom:1px solid var(--edge);border-radius:0;text-align:left;min-height:48px}.rv-detail-flat .rv-audio-note-time{flex:0 0 58px;color:var(--green);font-weight:700;font-variant-numeric:tabular-nums;font-size:13px}.rv-detail-flat .rv-audio-note-summary{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:14px;font-weight:400}.rv-detail-flat .rv-audio-note-more{font-size:23px;line-height:1;color:var(--muted);padding:0 5px}.rv-audio-detail .rv-audio-note-dialog article{border:0;border-bottom:1px solid var(--edge);padding:10px 0;overflow-wrap:anywhere}.rv-audio-detail .rv-audio-note-dialog article:last-child{border-bottom:0}.rv-audio-detail .rv-audio-note-dialog article p{white-space:pre-wrap;margin:8px 0}.rv-audio-detail .rv-audio-note-dialog .rv-tools{margin:12px 0;gap:6px}.rv-audio-detail .rv-audio-note-dialog .rv-tools button{border:1px solid var(--edge);border-radius:7px;min-height:40px;padding:8px 10px}.rv-audio-detail .rv-audio-note-dialog article>button{width:auto;margin:8px 6px 0 0}.rv-audio-detail .rv-audio-note-dialog small{color:var(--muted)}.rv-detail-flat .rv-audio-note-row:focus-visible{outline:2px solid var(--green);outline-offset:2px}

.rv-crumb{display:flex;flex-wrap:wrap;align-items:center;gap:7px;font-size:13px;color:var(--muted);margin:8px 0 15px}.rv-crumb a{text-decoration:none;font-weight:600}.rv-flow-title{margin:8px 0;font-size:23px;line-height:1.25}.rv-flow-id{font-size:13px;margin:6px 0}.rv-flow-progress{margin:14px 0 24px;font-size:13px;color:var(--muted)}.rv-flow-progress>.rv-flow-segments{height:7px;display:flex;gap:4px;background:transparent;margin-top:7px}.rv-flow-segments i{flex:1;min-width:0;height:100%;display:block;background:var(--edge);border-radius:4px}.rv-flow-segments i.is-done{background:#e98932}.rv-flow-list{margin:12px 0 20px}.rv-flow-row{display:flex;align-items:center;gap:12px;padding:14px 0;border-bottom:1px solid var(--edge);text-decoration:none;color:var(--ink)}.rv-flow-check{flex:0 0 30px;height:30px;border:1px solid var(--edge);border-radius:50%;display:grid;place-items:center;font-size:13px;color:var(--muted)}.rv-flow-check.is-done{background:var(--soft);color:var(--green);border-color:var(--green);font-weight:700}.rv-flow-name{min-width:0;flex:1;display:grid;gap:3px}.rv-flow-name b{font-size:15px}.rv-flow-name small{font-size:12px;color:var(--muted)}.rv-flow-row.is-locked{opacity:.55}.rv-flow-primary{display:block;background:var(--green);color:#292929;text-decoration:none;padding:12px 16px;text-align:center;border-radius:9px;font-weight:650;margin:10px 0}.rv-flow-actions{display:flex;align-items:center;gap:12px;justify-content:space-between;margin:20px 0 10px}.rv-flow-actions button,.rv-flow-actions .rv-flow-primary{width:auto;margin:0;min-width:120px}.rv-flow-actions a:not(.rv-flow-primary){text-decoration:none;font-size:14px}.rv-flow-success{color:#43865a;font-weight:650}.rv-flow-check.is-done{background:#e5f1e5;color:#39774a;border-color:#80a887}.rv-phase{font-size:15px;margin:20px 0 2px;color:var(--ink)}.rv-top .rv-identity{display:flex;align-items:center;gap:10px;border:0;background:transparent;padding:0;min-width:0}.rv-identity b{display:block;font-size:19px}.rv-identity small{display:inline-block;background:var(--soft);color:var(--green);border-radius:8px;padding:2px 7px;font-size:11px}.rv-identity img{flex:none}.rv-flow-info{margin-top:20px;font-size:13px;color:var(--muted)}.rv-flow-info summary{cursor:pointer}.rv-flow-info p{line-height:1.6}#rv-request-grade{display:flex;flex-wrap:wrap;gap:5px;margin:12px 0}#rv-request-grade button{flex:0 0 34px;width:34px;padding:7px 3px;margin:0}#rv-request-grade button[aria-pressed=true]{background:var(--green);color:#292929}.rv-flow-primary:focus-visible,.rv-flow-row:focus-visible{outline:2px solid var(--green);outline-offset:3px}

body[data-theme=dark]{color-scheme:dark;--paper:#202020;--card:#2c2c2c;--ink:#f4f4f4;--muted:#c4c4c4;--edge:#565656;--soft:#383838;--green:#ffb875;--mark:#79582c}body[data-theme=dark] .rv-top{--rv-header-bg:#363636}body[data-theme=dark] :is(.rv-item,.rv-flow-row,.rv-flow-name,.rv-comments,.rv-compose,.rv-top .rv-identity){color:var(--ink)}body[data-theme=dark] :is(.sub,.rv-flow-name small,.rv-comments small,.rv-flow-progress,.rv-audio-note-more){color:var(--muted)}body[data-theme=dark] :is(input,textarea,select){background:var(--card);color:var(--ink);border-color:var(--edge)}body[data-theme=dark] :is(input,textarea)::placeholder{color:#bdbdbd;opacity:1}body[data-theme=dark] button.secondary{background:transparent;color:var(--ink);border-color:var(--edge)}body[data-theme=dark] .rv-flow-success,body[data-theme=dark] .success{color:#a7dcb2}body[data-theme=dark] :is(.error,.rv-urgent){color:#ffb5ab!important}body[data-theme=dark] .rv-quote-context .rv-context-muted{opacity:.72}body[data-theme=dark] .rv-note-flags button{color:#ffb5ab}body[data-theme=dark] .rv-top .rv-identity small{color:var(--ink)}body[data-theme=dark] #rv-trash-note{color:#ffb5ab}body[data-theme=dark] .rv-grade button:not([aria-pressed=true]),body[data-theme=dark] .rv-tools button{color:var(--ink)}body[data-theme=dark] #review-push-status{color:var(--muted)}body[data-theme=dark] .panel summary{color:#ffb875}body[data-theme=dark] .cel-appearance summary{color:var(--ink)}body[data-theme=dark] .rv-flow-check.is-done{color:#39774a}
body[data-theme=dark] #rv-correct-tools .rv-correct-actions button,body[data-theme=dark] #rv-correct-tools .rv-correct-head button{color:#fff;-webkit-text-fill-color:#fff;background:transparent}body[data-theme=dark] #rv-correct-tools .rv-correct-actions button:is(:hover,:active,:focus-visible){background:var(--soft);color:#fff;-webkit-text-fill-color:#fff}body[data-theme=dark] .rv-reader .rv-mark{color:#fff;-webkit-text-fill-color:#fff}body[data-theme=dark] .rv-reader .rv-mark-dim{opacity:.68}body[data-theme=dark] .rv-reader :is(.rv-mark-highlight,.rv-mark-comment){background:#79582c;color:#fff}
</style>
<script>try{document.body.dataset.theme=localStorage.getItem('cel-review-theme')||'light';}catch(e){}</script>
<div class="rv-top"><?php Celestin_Review_App::account_menu($person); ?><div style="display:flex;gap:7px"><button type="button" id="rv-theme" hidden aria-label="Changer le thème">☾</button><a aria-label="Ouvrir le site internet" title="Ouvrir le site internet" href="<?php echo esc_url(home_url('/','https')); ?>" target="_blank" rel="noopener"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/></svg></a><a class="rv-bell" aria-label="Notifications<?php if($unread)echo ' · '.(int)$unread .' dans la liste'; ?>" href="<?php echo esc_url(add_query_arg('view','notifications',$url)); ?>"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg><?php if($unread): ?><i class="rv-badge"><?php echo $unread>99?'99+':(int)$unread; ?></i><?php endif; ?></a> </div></div>
<?php if($taskId): if(!$task): ?>
<section class="panel">Cette relecture est indisponible.</section><a href="<?php echo esc_url($url); ?>">Retour à l’accueil</a>
<?php else: $siblings=self::request_parts($task,$person);$stage=sanitize_key($_GET['stage']??'tasks');if(!empty($_GET['note']))$stage='step';if($stage==='step')self::detail($task,$siblings);else self::request_screen($task,$siblings,$stage);endif;elseif($view==='avatar'): $_GET['settings']='avatar';Celestin_Review_App::settings_page($person); elseif($view==='profile'): Celestin_Review_App::settings_page($person); elseif($view==='notifications'): ?><h2>Notifications</h2><?php Celestin_Review_Push::inbox($person); ?>
<?php else:if($view==='home'): ?>
<div class="rv-counts"><?php foreach(['todo'=>'À faire','working'=>'En cours','done'=>'Terminées'] as $k=>$label): ?><a href="<?php echo esc_url(add_query_arg(['view'=>$k==='done'?'history':'reviews','state'=>$k],$url)); ?>"><?php echo esc_html($label); ?><b><?php echo $counts[$k]; ?></b></a><?php endforeach; ?></div>
<?php endif;
$state=sanitize_key($_GET['state']??'');$filtered=array_values(array_filter($tasks,static fn($t)=>$view==='history'?$t['state']==='done':(in_array($t['state'],['todo','working'],true)&&(!in_array($state,['todo','working'],true)||$t['state']===$state))));
usort($filtered,static fn($a,$b)=>($a['deadline']?:PHP_INT_MAX)<=>($b['deadline']?:PHP_INT_MAX)?:$b['created']<=>$a['created']);
?>
<div class="rv-section-title"><h2 style="margin-top:24px"><?php echo $view==='history'?'Historique':($view==='home'?'Mes tâches à effectuer':'Mes relectures'); ?></h2><?php if($view==='home'): ?><a href="<?php echo esc_url(add_query_arg('view','reviews',$url)); ?>">Tout voir →</a><?php endif; ?></div>
<?php if(!$filtered): ?><section class="panel empty"><b><?php echo $view==='history'?'Aucune relecture terminée':'Aucune vérification pour le moment'; ?></b></section><?php endif; ?>
<div class="rv-list"><?php foreach($view==='home'?array_slice($filtered,0,5):$filtered as $t): $parts=array_values(array_filter($t['parts'],static fn($p)=>$p['state']!=='cancelled'));if(!$parts)continue;$done=count(array_filter($parts,[self::class,'step_done']))+(self::request_sent($parts)?1:0);$total=count($parts)+1;$kind=in_array($t['kind'],['full','summary_audio','book_audio'],true)?'audio':(in_array($t['kind'],['book','book_cover','book_illustration'],true)?'stories':'reviews'); ?><a class="rv-item" href="<?php echo esc_url(add_query_arg('task',(int)(array_values(array_filter($parts,static fn($p)=>in_array($p['state'],['todo','working'],true)))[0]['id']??$t['id']),$url)); ?>"><div><b><?php echo esc_html(self::request_title($t)); ?></b><?php echo self::review_format_icons($parts); ?><small><?php echo $done.'/'.$total; ?> étapes terminées</small><?php if($t['state']!=='done')echo self::deadline_html($t['deadline']); ?><div class="rv-flow-progress" style="margin:6px 0 0"><?php echo self::progress_segments($parts); ?></div></div><svg class="cel-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg></a><?php endforeach; ?></div>
<?php if($view==='home'): ?><div style="display:flex;align-items:center;gap:12px;padding:22px 4px 8px;color:var(--muted);font-size:14px"><span aria-hidden="true" style="font-size:29px">🌿</span><p style="margin:0">Merci de faire partie de cette belle aventure. Chaque relecture aide les histoires de Célestin à grandir.</p></div><?php endif; ?>
<?php endif; ?>
<?php Celestin_Review_Push::badge_script($person); ?>
<nav class="rv-nav" aria-label="Navigation"><?php foreach(['home'=>['▦','Accueil'],'reviews'=>['☷','Relectures'],'history'=>['◷','Historique'],'profile'=>['♙','Profil']] as $k=>$v): ?><a <?php if(!$taskId&&($view===$k||($k==='profile'&&$view==='avatar')))echo 'aria-current="page"'; ?> href="<?php echo esc_url(add_query_arg('view',$k,$url)); ?>"><span><?php echo self::nav_icon($k); ?><?php if($k==='reviews'&&$reviewCount): ?><i class="rv-badge" aria-label="<?php echo (int)$reviewCount; ?> relectures à effectuer"><?php echo $reviewCount>99?'99+':(int)$reviewCount; ?></i><?php endif; ?></span><?php echo esc_html($v[1]); ?></a><?php endforeach; ?></nav>
<script>document.getElementById('rv-theme').addEventListener('click',()=>{const t=document.body.dataset.theme==='dark'?'light':'dark';document.body.dataset.theme=t;try{localStorage.setItem('cel-review-theme',t);}catch(e){}});</script>
<?php
 }
 static function request_screen($t,$parts,$stage): void {
  $sent=self::request_sent($parts);$all=self::all_steps_done($parts);$total=count($parts)+1;$done=count(array_filter($parts,[self::class,'step_done']));
  $overview=self::request_url($parts);$noteUrl=self::request_url($parts,'note');$feedback=self::request_feedback($parts);$deadline=self::pending_deadline($parts);$pending=array_values(array_filter($parts,static fn($p)=>$p['state']!=='done'));$messages=array_unique(array_filter(array_column($pending,'message')));
  if($stage==='note'&&(!$all||$sent))$stage='tasks';
  ?>
 <nav class="rv-crumb" aria-label="Fil d’Ariane"><a href="<?php echo esc_url(add_query_arg('view','reviews',Celestin_Review_App::url())); ?>">Relectures</a><svg class="cel-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg><?php if($stage==='note'): ?><a href="<?php echo esc_url($overview); ?>">Tâches</a><svg class="cel-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg><span>Mon avis</span><?php else: ?><span>Mes tâches</span><?php endif; ?></nav>
 <h2 class="rv-flow-title"><?php echo esc_html(self::request_title($t)); ?></h2><?php echo self::review_format_icons($parts); ?>
 <p class="sub rv-flow-id"><?php echo esc_html(self::reading_label(self::reading_current($parts))); ?> · <?php echo $sent?'Retours envoyés':($stage==='note'?'Dernière étape':'Ma relecture'); ?></p>
 <div class="rv-flow-progress"><span><?php echo $sent?$total:$done; ?> / <?php echo $total; ?> étapes terminées</span><?php echo self::progress_segments($parts); ?></div>
 <?php if($stage==='note'): ?>
 <h3>Mon avis sur l’histoire</h3><p class="sub">Donne une note et, si tu le souhaites, un commentaire général.</p>
 <div class="rv-grade" id="rv-request-grade"><?php for($i=0;$i<=10;$i++): ?><button type="button" data-request-grade="<?php echo $i; ?>" aria-pressed="false"><?php echo $i; ?></button><?php endfor; ?></div><p id="rv-request-grade-label" class="sub cel-grade" aria-live="polite">Choisis une note.</p>
 <label for="rv-request-general">Mon commentaire général (facultatif)</label><textarea id="rv-request-general" maxlength="4000" placeholder="Ce que j’ai aimé, ce qui pourrait être amélioré…"></textarea>
 <h3 style="margin-top:24px">Récapitulatif de mes retours</h3>
 <?php else: ?>
 <?php if($sent): ?><p class="rv-flow-success">✓ Tes retours ont bien été envoyés.</p><?php elseif($messages): foreach($messages as $message): ?><p><?php echo nl2br(esc_html($message)); ?></p><?php endforeach; ?><?php endif; ?>
 <?php if(!$sent&&$deadline)echo self::deadline_html($deadline); ?>
 <h3>Mes tâches</h3>
 <?php endif; ?>
 <div class="rv-flow-list"><?php $lastPhase='';foreach($parts as $i=>$p): $checked=self::step_done($p);$phase=self::phase($p);if($phase!==$lastPhase): $lastPhase=$phase; ?><h3 class="rv-phase"><?php echo self::nav_icon(self::format_key($p)); ?> <?php echo esc_html($phase); ?></h3><?php endif; ?>
 <a class="rv-flow-row" href="<?php echo esc_url(self::step_url($p)); ?>"><span class="rv-flow-check <?php echo $checked?'is-done':''; ?>"><?php echo $checked?'✓':($i+1); ?></span><span class="rv-flow-name"><b><?php echo esc_html(self::step_label($p['kind'])); ?></b><small><?php echo $checked?'Terminée':($p['state']==='working'?'En cours':'À faire'); ?> · <?php echo count($p['comments']); ?> annotation(s)<?php if(!empty($p['snapshot']['version_label']))echo ' · '.esc_html($p['snapshot']['version_label']);elseif(!empty($p['snapshot']['media']['name']))echo ' · '.esc_html($p['snapshot']['media']['name']); ?><?php if(!$checked&&$p['deadline'])echo ' · Avant le '.esc_html(wp_date('d/m/Y H:i',$p['deadline'])); ?></small><?php if($checked&&!empty($p['reviewed_at'])): ?><small class="rv-verified-date">Vérifié le <?php echo esc_html(wp_date('d/m/Y à H:i',(int)$p['reviewed_at'],new DateTimeZone('Europe/Paris'))); ?></small><?php elseif($p['state']==='done'&&!empty($p['finished'])): ?><small class="rv-verified-date">Retours transmis le <?php echo esc_html(wp_date('d/m/Y à H:i',(int)$p['finished'],new DateTimeZone('Europe/Paris'))); ?></small><?php endif; ?></span><svg class="cel-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg></a>
 <?php endforeach; ?>
 <?php if($stage!=='note'): ?><a class="rv-flow-row<?php echo !$all?' is-locked':''; ?>" <?php if($all&&!$sent)echo 'href="'.esc_url($noteUrl).'"'; ?>><span class="rv-flow-check <?php echo $sent?'is-done':''; ?>"><?php echo $sent?'✓':$total; ?></span><span class="rv-flow-name"><b>Donner une note et un avis général</b><small><?php echo $sent?'Envoyé':($all?'À compléter':'Verrouillée jusqu’à la validation de toutes les étapes'); ?></small></span><svg class="cel-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg></a><?php endif; ?>
 </div>
 <?php if($stage==='note'): ?><p class="sub">Tes annotations seront transmises ensemble, seulement après cet envoi.</p><button id="rv-send-request" type="button">Envoyer mes retours</button><p id="rv-send-status" role="status"></p>
 <script>(()=>{let grade=null,busy=false;const send=document.getElementById('rv-send-request'),status=document.getElementById('rv-send-status');const labels=<?php echo wp_json_encode(self::GRADES,JSON_HEX_TAG); ?>;document.querySelectorAll('[data-request-grade]').forEach(b=>b.onclick=()=>{grade=Number(b.dataset.requestGrade);document.querySelectorAll('[data-request-grade]').forEach(x=>x.setAttribute('aria-pressed',String(x===b)));const label=document.getElementById('rv-request-grade-label');label.textContent=grade+'/10 — '+labels[grade];label.dataset.tone=grade>=7?'good':grade>=5?'medium':'poor';});send.onclick=async()=>{if(busy)return;if(grade===null){status.textContent='Choisis une note.';return;}if(!confirm('Envoyer toutes tes annotations et ton avis à Elyse ?'))return;busy=true;send.disabled=true;try{const r=await fetch(<?php echo wp_json_encode(Celestin_Review_App::url('task')); ?>,{method:'POST',credentials:'same-origin',body:new URLSearchParams({id:<?php echo (int)$t['id']; ?>,op:'finish_request',grade:String(grade),general:document.getElementById('rv-request-general').value})});const j=await r.json();if(!r.ok||!j.success)throw Error(j.data?.message||'Envoi impossible.');location.href=j.data.url;}catch(e){status.textContent=e.message;busy=false;send.disabled=false;}};})();</script>
 <?php elseif($sent): if($feedback): ?><h3>Mon avis envoyé</h3><?php echo self::grade_display($feedback['grade']); ?><p><?php echo nl2br(esc_html($feedback['general'])); ?></p><?php endif; ?>
 <?php else: ?><?php if($all): ?><a class="rv-flow-primary" href="<?php echo esc_url($noteUrl); ?>">Donner mon avis et terminer →</a><?php else: ?><p class="sub">Choisis librement une étape dans la liste. La note finale se débloque lorsque toutes les étapes sont validées.</p><?php endif; ?><p class="sub">Tes retours restent en brouillon jusqu’à l’envoi final.</p>
 <?php if(!empty($t['snapshot']['classification'])): ?><details class="rv-flow-info"><summary>Informations sur l’histoire</summary><p><?php echo nl2br(esc_html($t['snapshot']['classification'])); ?></p></details><?php endif; endif; ?>
 <?php
 }
 static function detail($t,$parts): void {
  $s=$t['snapshot'];$id=$t['id'];$done=$t['state']==='done';$index=array_search($id,array_column($parts,'id'),true);$index=$index===false?0:$index;$overviewUrl=self::request_url($parts);$media=$s['media'];$is_audio=$media&&str_starts_with($media['mime'],'audio/');$url=add_query_arg('task',$id,Celestin_Review_App::url('media'));
  ?>
<nav class="rv-crumb" aria-label="Fil d’Ariane"><a href="<?php echo esc_url(add_query_arg('view','reviews',Celestin_Review_App::url())); ?>">Relectures</a><svg class="cel-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg><a href="<?php echo esc_url(self::request_url($parts)); ?>">Tâches</a><svg class="cel-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg><span><?php echo esc_html(self::LABELS[$t['kind']]); ?></span></nav>
<p class="sub rv-flow-id"><?php echo esc_html(self::request_title($t)); ?></p><h2 class="rv-flow-title"><?php echo esc_html(self::step_label($t['kind'])); ?></h2>
<div class="rv-flow-progress"><span>Étape <?php echo $index+1; ?> sur <?php echo count($parts)+1; ?><?php echo self::step_done($t)?' · ✓ Terminée':''; ?></span><?php echo self::progress_segments($parts); ?></div>
<?php if(!empty($s['preview'])): ?><section class="panel"><h2><?php echo esc_html($s['publication_title']??'Publication'); ?></h2><img alt="Aperçu de la publication" style="width:100%;height:auto" src="<?php echo esc_attr($s['preview']); ?>"><p class="sub">Aperçu enregistré et légende.</p></section><?php endif; ?>
<?php if($media&&str_starts_with($media['mime'],'image/')): ?><section class="panel"><h2><?php echo esc_html(self::LABELS[$t['kind']]); ?></h2>
<?php $activity=self::activity_review_context($t);$model=self::activity_model_url($t,$activity);$coloring=mb_strtolower($activity['type']??'')==='coloriage';if($t['kind']==='activity'): ?>
<h3><?php echo esc_html($activity['title']??''); ?></h3><strong><?php echo $coloring?'Consigne de coloriage':'Règle de l’activité'; ?></strong><p style="white-space:pre-wrap"><?php echo esc_html(($activity['rule']??'')?:'Aucune consigne enregistrée.'); ?></p>
<?php if(!empty($activity['current_fallback'])): ?><small class="sub">Informations actuelles de l’atelier (non archivées lors de l’envoi).</small><?php endif; ?>
<?php endif; ?>
<div style="position:relative;overflow:hidden"><img alt="Visuel à vérifier" style="display:block;width:100%;height:auto" src="<?php echo esc_url($url); ?>">
<?php if($model&&$coloring): ?><img alt="Modèle colorié" style="position:absolute;inset:0;width:100%;height:100%;object-fit:contain;clip-path:polygon(0 0,100% 0,0 100%)" src="<?php echo esc_url($model); ?>"><?php endif; ?></div>
<?php if($model&&$coloring): ?><p class="sub">Aperçu : exemple colorié / tracé noir · <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener">Tracé complet</a> · <a href="<?php echo esc_url($model); ?>" target="_blank" rel="noopener">Couleur complète</a></p><?php elseif($model): ?><h3>Réponse / solution</h3><img alt="Solution de l’activité" style="width:100%;height:auto" src="<?php echo esc_url($model); ?>"><?php endif; ?>
</section><?php endif; ?>
<?php if($media&&str_starts_with($media['mime'],'audio/')): ?><section class="panel" id="rv-audio-station"><h2>Écoute</h2><audio id="rv-audio" class="rv-audio" controls preload="metadata" src="<?php echo esc_url($url); ?>"></audio><div id="rv-main-player" class="rv-custom-player" hidden><input type="range" id="rv-main-seek" min="0" max="0" step="0.1" value="0" aria-label="Position de lecture"><div class="rv-audio-context-times"><span id="rv-main-current">0:00</span><span id="rv-main-duration">0:00</span></div><div class="rv-audio-skip" role="group" aria-label="Commandes de lecture"><button type="button" class="secondary audio-skip-control" id="rv-main-back-10" aria-label="Reculer de 10 secondes"><svg viewBox="0 0 32 32" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><g><path d="M6 9a12 12 0 1 1-2 12M6 3v7h7"/></g><text x="16" y="21" fill="currentColor" stroke="none" text-anchor="middle" font-size="12" font-weight="650">10</text></svg></button><button type="button" class="secondary audio-skip-control" id="rv-main-back-5" aria-label="Reculer de 5 secondes"><svg viewBox="0 0 32 32" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><g><path d="M6 9a12 12 0 1 1-2 12M6 3v7h7"/></g><text x="16" y="21" fill="currentColor" stroke="none" text-anchor="middle" font-size="12" font-weight="650">5</text></svg></button><button type="button" class="audio-play-control" id="rv-main-play" aria-label="Lire"><svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M8 5v14l12-7z"/></svg></button><button type="button" class="secondary audio-skip-control" id="rv-main-forward-5" aria-label="Avancer de 5 secondes"><svg viewBox="0 0 32 32" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><g transform="translate(32 0) scale(-1 1)"><path d="M6 9a12 12 0 1 1-2 12M6 3v7h7"/></g><text x="16" y="21" fill="currentColor" stroke="none" text-anchor="middle" font-size="12" font-weight="650">5</text></svg></button><button type="button" class="secondary audio-skip-control" id="rv-main-forward-10" aria-label="Avancer de 10 secondes"><svg viewBox="0 0 32 32" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><g transform="translate(32 0) scale(-1 1)"><path d="M6 9a12 12 0 1 1-2 12M6 3v7h7"/></g><text x="16" y="21" fill="currentColor" stroke="none" text-anchor="middle" font-size="12" font-weight="650">10</text></svg></button></div></div><div id="rv-wake-settings" style="display:none;align-items:center;gap:8px;flex-wrap:wrap;margin:8px 0;font-size:12px"><label style="display:inline-flex;align-items:center;gap:6px;margin:0;font-weight:400"><input type="checkbox" id="rv-keep-awake" checked style="width:auto;margin:0;accent-color:#e98932"> Garder l’écran allumé</label><span id="rv-wake-status" role="status" class="sub" style="font-size:12px"></span></div><div style="font-size:12px;margin:8px 0">Annotations · MP3 final</div><div id="rv-review-rail" class="rv-rail"></div><canvas id="rv-wave" class="rv-wave" width="600" height="62" aria-label="Forme d’onde du MP3"></canvas><?php if(!$done): ?><button type="button" id="rv-time">Annoter à cet instant</button><?php endif; ?></section><?php endif; ?>
<?php if($media&&$media['mime']==='application/pdf'): ?><section class="panel"><h2>Visionneuse du livre</h2><div class="rv-pages"><button type="button" class="secondary" id="rv-prev">‹</button><span>Page <input id="rv-page" type="number" min="1" max="<?php echo (int)$s['pages']; ?>" value="1" style="width:64px"> / <?php echo (int)$s['pages']; ?></span><button type="button" class="secondary" id="rv-next">›</button></div><img id="rv-pdf-image" class="rv-pdf-image" alt="Page du livre" src="<?php echo esc_url(add_query_arg(['task'=>$id,'page'=>1],Celestin_Review_App::url('page-image'))); ?>"><div id="rv-page-flags" class="rv-note-flags"></div><p><a target="_blank" rel="noopener" href="<?php echo esc_url($url); ?>">Ouvrir le PDF en plein écran</a></p><?php if(!$done): ?><button type="button" id="rv-page-note">+ Ajouter un commentaire à cette page</button><?php endif; ?></section><?php endif; ?>
<?php if(!$is_audio&&$s['text']!==''): ?><section class="panel" id="rv-reading"><div class="rv-tools rv-reading-toolbar" role="group" aria-label="Outils de lecture"><button type="button" id="rv-full">Mode lecture</button><select id="rv-font" aria-label="Police"><option value="serif">Classique</option><option value="sans-serif">Sans sérif</option></select><button type="button" id="rv-minus">A−</button><button type="button" id="rv-plus">A+</button><?php foreach(['light'=>'○','sepia'=>'◉','dark'=>'●'] as $k=>$symbol): ?><button type="button" data-rv-theme="<?php echo esc_attr($k); ?>" aria-label="<?php echo esc_attr($k); ?>"><?php echo $symbol; ?></button><?php endforeach; ?></div><div class="rv-reader" id="rv-text"><?php echo esc_html($s['text']); ?></div><?php if(!$done): ?><div id="rv-correct-tools" class="rv-correct-tools" hidden role="group" aria-label="Outils de correction"><div class="rv-correct-head"><span id="rv-selected-label">Passage sélectionné</span><button type="button" id="rv-clear-selection" aria-label="Annuler la sélection">×</button></div><div class="rv-correct-actions"><button type="button" id="rv-selection" data-style="comment"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 11a9 9 0 0 1-9 9H3l2-5A9 9 0 1 1 21 11Z"/></svg>Commenter</button><button type="button" data-style="highlight"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m9 15 9-9 3 3-9 9-3-3ZM9 15l-4 4 5 1 2-2M3 22h18"/></svg>Surligner</button><button type="button" data-style="strike"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 12h16M8 8c0-5 10-5 10 0M6 17c0 5 12 5 12 0 0-2-2-3-5-4"/></svg>Barrer</button><button type="button" data-style="dim"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 3l18 18M10 10a3 3 0 0 0 4 4M9 5a12 12 0 0 1 3-.4C19 4.6 22 12 22 12a19 19 0 0 1-3 4M6 6a20 20 0 0 0-4 6s4 7 10 7a10 10 0 0 0 5-1"/></svg>Masquer</button></div><p id="rv-correct-status" role="status"></p></div><?php endif; ?></section><?php endif; ?>
<dialog class="rv-compose" id="rv-compose"><div class="rv-compose-head"><h3 id="rv-anchor">Commentaire</h3><button type="button" class="secondary" id="rv-compose-close" aria-label="Fermer">×</button></div><div id="rv-quote-context" class="rv-quote-context" hidden></div><div id="rv-audio-context" class="rv-audio-context" hidden><div class="rv-audio-context-times"><span id="rv-clip-start"></span><strong id="rv-clip-anchor"></strong><span id="rv-clip-end"></span></div><input id="rv-clip-seek" type="range" min="0" max="0" step="0.1" value="0" aria-label="Position dans le passage audio"><div class="rv-audio-context-times"><small>Passage à réécouter</small><small id="rv-clip-position"></small></div><div class="rv-audio-skip" role="group" aria-label="Commandes de lecture"><button type="button" class="secondary audio-skip-control" id="rv-clip-back-10" aria-label="Reculer de 10 secondes"><svg viewBox="0 0 32 32" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><g><path d="M6 9a12 12 0 1 1-2 12M6 3v7h7"/></g><text x="16" y="21" fill="currentColor" stroke="none" text-anchor="middle" font-size="12" font-weight="650">10</text></svg></button><button type="button" class="secondary audio-skip-control" id="rv-clip-back-5" aria-label="Reculer de 5 secondes"><svg viewBox="0 0 32 32" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><g><path d="M6 9a12 12 0 1 1-2 12M6 3v7h7"/></g><text x="16" y="21" fill="currentColor" stroke="none" text-anchor="middle" font-size="12" font-weight="650">5</text></svg></button><button type="button" class="audio-play-control" id="rv-clip-play" aria-label="Lire"><svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M8 5v14l12-7z"/></svg></button><button type="button" class="secondary audio-skip-control" id="rv-clip-forward-5" aria-label="Avancer de 5 secondes"><svg viewBox="0 0 32 32" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><g transform="translate(32 0) scale(-1 1)"><path d="M6 9a12 12 0 1 1-2 12M6 3v7h7"/></g><text x="16" y="21" fill="currentColor" stroke="none" text-anchor="middle" font-size="12" font-weight="650">5</text></svg></button><button type="button" class="secondary audio-skip-control" id="rv-clip-forward-10" aria-label="Avancer de 10 secondes"><svg viewBox="0 0 32 32" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><g transform="translate(32 0) scale(-1 1)"><path d="M6 9a12 12 0 1 1-2 12M6 3v7h7"/></g><text x="16" y="21" fill="currentColor" stroke="none" text-anchor="middle" font-size="12" font-weight="650">10</text></svg></button></div></div><textarea id="rv-comment" maxlength="4000" placeholder="Ton commentaire…"></textarea><div id="rv-suggestion-wrap"><label for="rv-suggestion">Reformulation proposée (facultative)</label><textarea id="rv-suggestion" maxlength="4000"></textarea><button type="button" class="secondary" id="rv-chaty" disabled>✨ Reformuler avec Chaty</button><small id="rv-chaty-state" role="status"></small></div><div id="rv-files-wrap"><label for="rv-files">Joindre une image ou un fichier (PDF, TXT · 2 Mo chacun)</label><input id="rv-files" type="file" multiple accept="image/jpeg,image/png,image/webp,image/gif,application/pdf,text/plain"></div><div class="rv-note-actions"><button type="button" id="rv-save-note" title="Enregistrer" aria-label="Enregistrer le commentaire"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg><span>Enregistrer</span></button><button type="button" class="secondary" id="rv-trash-note" title="Supprimer" aria-label="Supprimer le commentaire" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V3h8v3M5 6l1 15h12l1-15M10 10v7m4-7v7"/></svg></button><button type="button" class="secondary" id="rv-cancel-note">Annuler</button></div><div id="rv-existing-files" hidden></div><p id="rv-compose-status" role="status"></p></dialog>
<section class="panel rv-comments"><h2><?php echo $is_audio?'Annotations':'Commentaires'; ?> <small id="rv-comment-count"></small></h2><div id="rv-comments"<?php if($is_audio): ?> tabindex="0" role="region" aria-label="Liste des annotations audio"<?php endif; ?>></div><?php if(!$done): ?><button type="button" class="secondary" id="rv-general">Ajouter un commentaire général</button><?php endif; ?></section>
<dialog class="rv-compose rv-audio-note-dialog" id="rv-audio-note-dialog"><div class="rv-compose-head"><h3 id="rv-audio-note-title">Annotation</h3><button type="button" class="secondary" id="rv-audio-note-close" aria-label="Fermer">×</button></div><div id="rv-audio-note-body"></div></dialog>
<div class="rv-flow-actions"><a href="<?php echo esc_url($overviewUrl); ?>">← Retour aux étapes</a><?php if(!$done): ?><button type="button" id="rv-validate-step">✓ Valider l’étape</button><?php endif; ?></div>
<?php if(!$done): ?><p class="sub">Tes annotations sont enregistrées en brouillon. Rien n’est envoyé pour le moment.</p><?php endif; ?>
<p id="rv-status" role="status"></p>
<script>
(()=>{let task=<?php echo wp_json_encode(self::client_task($t),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;const labels=<?php echo wp_json_encode(self::GRADES,JSON_HEX_TAG); ?>,apiUrl=<?php echo wp_json_encode(Celestin_Review_App::url('task')); ?>;const $=id=>document.getElementById(id),text=$('rv-text'),audio=$('rv-audio'),status=$('rv-status'),compose=$('rv-compose');let anchor=null,selection=null,grade=null,busy=false;const noteDialog=$('rv-audio-note-dialog'),audioArticles=new Map();
if(audio&&$('rv-keep-awake')){
 const toggle=$('rv-keep-awake'),wakeStatus=$('rv-wake-status'),settings=$('rv-wake-settings');
 settings.style.display='flex';
 let lock=null,requesting=false,leaving=false,attempt=0;
 const supported=!!navigator.wakeLock?.request;
 const wanted=()=>!leaving&&toggle.checked&&document.visibilityState==='visible'&&((!audio.paused&&!audio.ended)||compose?.open||noteDialog?.open);
 function release(){const old=lock;lock=null;if(old&&!old.released)old.release().catch(()=>{});}
 async function syncWake(){
  if(!supported){wakeStatus.textContent='Non disponible sur cet appareil';return;}
  if(!wanted()){attempt++;release();wakeStatus.textContent='';return;}
  if(lock&&!lock.released){wakeStatus.textContent='Écran maintenu allumé';return;}
  if(requesting)return;
  requesting=true;const stamp=attempt;
  try{
   const next=await navigator.wakeLock.request('screen');
   if(stamp!==attempt||!wanted()){await next.release().catch(()=>{});return;}
   lock=next;wakeStatus.textContent='Écran maintenu allumé';
   next.addEventListener('release',()=>{if(lock===next){lock=null;wakeStatus.textContent=wanted()?'Maintien interrompu par l’appareil':'';}});
  }catch(e){if(wanted())wakeStatus.textContent='Maintien indisponible actuellement';}
  finally{requesting=false;if(stamp!==attempt&&wanted())syncWake();}
 }
 if(!supported){toggle.disabled=true;toggle.checked=false;wakeStatus.textContent='Non disponible sur cet appareil';}
 else{
  for(const event of ['play','playing','pause','ended','emptied','error'])audio.addEventListener(event,syncWake);
  toggle.addEventListener('change',syncWake);
  document.addEventListener('visibilitychange',syncWake);
  const observer=new MutationObserver(syncWake);
  for(const dialog of [compose,noteDialog])if(dialog)observer.observe(dialog,{attributes:true,attributeFilter:['open']});
  window.addEventListener('pagehide',()=>{leaving=true;syncWake();});
  window.addEventListener('pageshow',()=>{leaving=false;syncWake();});
  syncWake();
 }
}
async function api(op,args={},files=[]){const body=new FormData();for(const [k,v] of Object.entries({id:String(task.id),op,...args}))if(v!==undefined&&v!==null)body.append(k,v);for(const file of files)body.append('files[]',file);const r=await fetch(apiUrl,{method:'POST',credentials:'same-origin',cache:'no-store',body});const j=await r.json();if(!r.ok||!j.success)throw Error(j.data?.message||(typeof j.data==='string'?j.data:'Enregistrement impossible.'));if(j.data.task)task=j.data.task;return j.data;}
function msg(s){status.textContent=s;if(compose.open)$('rv-compose-status').textContent=s;const st=$('rv-correct-status');if(st)st.textContent=s;}
let chatyLoading=false;
async function refreshChaty(){const b=$('rv-chaty'),note=$('rv-chaty-state');if(!b||chatyLoading)return;chatyLoading=true;b.disabled=true;try{const data=await api('chaty_status');b.disabled=!data.available;note.textContent=data.available?'':data.reason;}catch(e){b.disabled=true;note.textContent='Chaty temporairement indisponible';}finally{chatyLoading=false;}}
function clock(s){const n=Math.floor(s);return Math.floor(n/60)+':'+String(n%60).padStart(2,'0');}
let audioClip=null;
const clampAudio=(value,lo,hi)=>Math.max(lo,Math.min(hi,value));
function skipAudio(delta){if(!audio||!Number.isFinite(audio.duration))return;const lo=audioClip?audioClip.start:0,hi=audioClip?audioClip.end:audio.duration;audio.currentTime=clampAudio(audio.currentTime+delta,lo,hi);syncClip();}
function syncClip(){if(!audioClip||!audio)return;const seek=$('rv-clip-seek');seek.value=String(clampAudio(audio.currentTime,audioClip.start,audioClip.end));$('rv-clip-position').textContent=clock(audio.currentTime);syncPlayButton($('rv-clip-play'));}
function setupAudioClip(a){const box=$('rv-audio-context');audioClip=null;box.hidden=true;if(!audio||a.anchor!=='time'||a.reply)return;const at=Number(a.time);if(!Number.isFinite(at))return;const start=Math.max(0,at-10),end=Math.min(Number.isFinite(audio.duration)?audio.duration:at+10,at+10);audioClip={at,start,end,returnTime:audio.currentTime};const seek=$('rv-clip-seek');seek.min=String(start);seek.max=String(Math.max(start,end));$('rv-clip-start').textContent=clock(start);$('rv-clip-anchor').textContent='Annotation : '+clock(at);$('rv-clip-end').textContent=clock(end);box.hidden=false;if(audio.readyState)audio.currentTime=start;syncClip();}
function stopAudioClip(){if(!audioClip)return;const restore=audioClip.returnTime;audioClip=null;audio.pause();audio.currentTime=restore;$('rv-audio-context').hidden=true;}
function syncPlayButton(b){if(!b||!audio)return;const paused=audio.paused||audio.ended;b.innerHTML=paused?"<svg viewBox=\"0 0 24 24\" aria-hidden=\"true\" fill=\"currentColor\"><path d=\"M8 5v14l12-7z\"/></svg>":"<svg viewBox=\"0 0 24 24\" aria-hidden=\"true\" fill=\"currentColor\"><path d=\"M7 5h4v14H7zM14 5h4v14h-4z\"/></svg>";b.setAttribute('aria-label',paused?'Lire':'Mettre en pause');}
function syncMainAudio(){if(!audio||!$('rv-main-seek'))return;const seek=$('rv-main-seek'),known=Number.isFinite(audio.duration)&&audio.duration>0;seek.max=String(known?audio.duration:0);seek.disabled=!known;seek.value=String(audio.currentTime||0);$('rv-main-current').textContent=clock(audio.currentTime||0);$('rv-main-duration').textContent=clock(known?audio.duration:0);syncPlayButton($('rv-main-play'));}
for(const prefix of ['rv-main','rv-clip'])for(const n of [5,10]){$(prefix+'-back-'+n)?.addEventListener('click',()=>skipAudio(-n));$(prefix+'-forward-'+n)?.addEventListener('click',()=>skipAudio(n));}
$('rv-main-play')?.addEventListener('click',()=>{if(!audio||audioClip)return;if(audio.paused||audio.ended)audio.play().catch(()=>msg('Lecture impossible. Réessaie.'));else audio.pause();});
$('rv-main-seek')?.addEventListener('input',e=>{if(audio&&!audioClip&&Number.isFinite(audio.duration))audio.currentTime=clampAudio(Number(e.target.value),0,audio.duration);});
if(audio&&$('rv-main-player')){for(const event of ['loadedmetadata','durationchange','timeupdate','play','pause','ended','seeked'])audio.addEventListener(event,syncMainAudio);syncMainAudio();$('rv-main-player').hidden=false;audio.controls=false;audio.hidden=true;}
$('rv-clip-seek')?.addEventListener('input',e=>{if(audioClip){audio.currentTime=clampAudio(Number(e.target.value),audioClip.start,audioClip.end);syncClip();}});
$('rv-clip-play')?.addEventListener('click',()=>{if(!audioClip)return;if(!audio.paused){audio.pause();return;}if(audio.currentTime<audioClip.start||audio.currentTime>=audioClip.end-.05)audio.currentTime=audioClip.start;audio.play().catch(()=>msg('Lecture impossible. Réessaie.'));});
audio?.addEventListener('loadedmetadata',()=>{if(!audioClip)return;audioClip.end=Math.min(audio.duration,audioClip.at+10);$('rv-clip-seek').max=String(audioClip.end);$('rv-clip-end').textContent=clock(audioClip.end);audio.currentTime=audioClip.start;syncClip();});
audio?.addEventListener('timeupdate',()=>{if(!audioClip)return;if(audio.currentTime>=audioClip.end){audio.pause();if(audio.currentTime>audioClip.end)audio.currentTime=audioClip.end;}syncClip();});
for(const event of ['play','pause','ended','seeked'])audio?.addEventListener(event,syncClip);
function render(){const root=$('rv-comments'),oldScroll=root.scrollTop,previous=new Set(audio?[...root.querySelectorAll('.rv-audio-note-row')].map(n=>n.id):[]);if(noteDialog?.open)noteDialog.close();audioArticles.clear();$('rv-audio-note-body')?.replaceChildren();root.replaceChildren();$('rv-comment-count').textContent='('+task.comments.length+')';if(!task.comments.length){const p=document.createElement('p');p.className='sub';p.textContent='Aucun commentaire.';root.append(p);}
for(const c of (audio?[...task.comments].sort((a,b)=>(a.kind==='time'?Number(a.time):Infinity)-(b.kind==='time'?Number(b.time):Infinity)):task.comments)){const a=document.createElement('article'),h=document.createElement('small'),p=document.createElement('p');h.textContent=c.kind==='text'?'« '+c.quote+' »':c.kind==='time'?clock(c.time):c.kind==='page'?'Page '+c.page:'Commentaire général';p.textContent=c.comment||({highlight:'Passage surligné',strike:'Passage barré',dim:'Passage masqué (atténué)'})[c.style]||'';a.id='rv-note-'+c.id;a.append(h,p);if(c.style&&c.style!=='comment'){const label=document.createElement('small');label.className='rv-kind';label.textContent=({highlight:'Surlignage',strike:'Barré',dim:'Masqué'})[c.style]||'';a.prepend(label);}if(c.suggestion){const suggestion=document.createElement('p');suggestion.textContent='Proposition : '+c.suggestion;a.append(suggestion);}for(const file of c.attachments||[]){const link=document.createElement('a');link.className='rv-attachment';link.href=file.url;link.textContent='📎 '+file.name;link.download=file.name;a.append(link);}if(task.state!=='done'&&(!c.admin_action||c.admin_action==='pending')){const actions=document.createElement('div');actions.className='rv-tools';for(const [op,label] of [['edit_comment','Modifier'],['duplicate_comment','Dupliquer'],['delete_comment','Supprimer'],['same','+ Commentaire ici']]){const b=document.createElement('button');b.type='button';b.textContent=label;b.onclick=async()=>{if(busy)return;if(op==='edit_comment'||op==='same'){open({anchor:c.kind,start:c.start,end:c.end,quote:c.quote,time:c.time,page:c.page,style:op==='edit_comment'?(c.style||'comment'):'comment',edit:op==='edit_comment'?c.id:''},h.textContent);if(op==='edit_comment'){$('rv-comment').value=c.comment;$('rv-suggestion').value=c.suggestion||'';}return;}if(op==='delete_comment'&&!confirm('Supprimer ce commentaire ?'))return;busy=true;try{await api(op,{comment_id:c.id});render();}catch(e){msg(e.message);}finally{busy=false}};actions.append(b);}a.append(actions);}if(c.admin_validated){const v=document.createElement('small');v.textContent='✓ Validé par Elyse';a.append(v);}for(const reply of c.thread||[]){const r=document.createElement('p');r.textContent=(reply.by==='admin'?'Elyse : ':'Moi : ')+reply.text;a.append(r);}if((c.thread||[]).some(x=>x.by==='admin')){const b=document.createElement('button');b.type='button';b.className='secondary';b.textContent='Répondre';b.onclick=()=>{open({reply:c.id},'Répondre au commentaire');};a.append(b);}if(c.kind==='time'&&audio){const b=document.createElement('button');b.type='button';b.className='secondary';b.textContent='Réécouter';b.onclick=()=>{if(noteDialog?.open)noteDialog.close();audio.currentTime=Math.max(0,c.time-2);audio.play().catch(()=>{});};a.append(b);}if(noteDialog){audioArticles.set(c.id,a);a.removeAttribute('id');const row=document.createElement('button');row.type='button';row.className='rv-audio-note-row';row.id='rv-note-'+c.id;const time=document.createElement('span');time.className='rv-audio-note-time';time.textContent=c.kind==='time'?clock(c.time):c.kind==='text'?'Texte':c.kind==='page'?'Page '+c.page:'Général';const summary=document.createElement('span');summary.className='rv-audio-note-summary';summary.textContent=c.comment||c.suggestion||(c.attachments?.length?'Pièce jointe':({highlight:'Passage surligné',strike:'Passage barré',dim:'Passage masqué'})[c.style]||'Annotation');const more=document.createElement('span');more.className='rv-audio-note-more';more.textContent='›';more.setAttribute('aria-hidden','true');row.append(time,summary,more);row.addEventListener('click',()=>openAudioNotes([c.id],false));root.append(row);}else root.append(a);}
if(audio){root.scrollTop=oldScroll;const added=previous.size||oldScroll?[...root.querySelectorAll('.rv-audio-note-row')].find(n=>!previous.has(n.id)):null;if(added){const r=root.getBoundingClientRect(),n=added.getBoundingClientRect();if(n.top<r.top)root.scrollTop+=n.top-r.top;else if(n.bottom>r.bottom)root.scrollTop+=n.bottom-r.bottom;}}renderMarkers();if(text){const raw=task.snapshot.text,notes=task.comments.filter(c=>c.kind==='text'),bounds=[...new Set([0,raw.length,...notes.flatMap(c=>[c.start,c.end])])].sort((a,b)=>a-b);text.replaceChildren();for(let i=0;i<bounds.length-1;i++){const a=bounds[i],b=bounds[i+1],piece=raw.slice(a,b),matches=notes.filter(c=>c.start<b&&c.end>a);if(matches.length){const mark=document.createElement('span');mark.className='rv-mark '+[...new Set(matches.map(c=>'rv-mark-'+(c.style||'comment')))].join(' ');mark.textContent=piece;mark.onclick=()=>{if(window.getSelection()?.toString())return;openAudioNotes(matches.map(c=>c.id),false);};text.append(mark);}else text.append(document.createTextNode(piece));}}}
const tools=$('rv-correct-tools');if(tools){document.body.append(tools);document.body.classList.add('rv-has-corrector');}document.body.classList.add('rv-detail-flat');if(audio)document.body.classList.add('rv-audio-detail');document.body.append(compose);if(noteDialog)document.body.append(noteDialog);
function pick(){if(!text||task.state==='done')return null;const sel=window.getSelection();if(!sel||!sel.rangeCount||sel.isCollapsed)return null;const r=sel.getRangeAt(0);if(!text.contains(r.startContainer)||!text.contains(r.endContainer))return null;const pre=document.createRange();pre.selectNodeContents(text);pre.setEnd(r.startContainer,r.startOffset);const start=pre.toString().length,quote=r.toString();return quote?{anchor:'text',start,end:start+quote.length,quote}:null;}
function showSelection(){const next=pick();if(!next||!tools)return;selection=next;$('rv-selected-label').textContent='« '+next.quote.replace(/\s+/g,' ').slice(0,62)+(next.quote.length>62?'…':'')+' »';$('rv-correct-status').textContent='';tools.hidden=false;document.body.classList.add('rv-correcting');}
function clearSelection(){selection=null;window.getSelection()?.removeAllRanges();if(tools)tools.hidden=true;document.body.classList.remove('rv-correcting');}
document.addEventListener('selectionchange',showSelection);text?.addEventListener('pointerdown',()=>{if(selection&&!pick())clearSelection();});tools?.addEventListener('pointerdown',e=>{const next=pick();if(next)selection=next;if(e.target.closest('button'))e.preventDefault();});
$('rv-clear-selection')?.addEventListener('click',clearSelection);
tools?.querySelectorAll('[data-style]').forEach(button=>button.addEventListener('click',async()=>{if(busy)return;const chosen=pick()||selection;if(!chosen)return;const style=button.dataset.style;if(style==='comment'||style==='strike'){clearSelection();open({...chosen,style},(style==='strike'?'Passage barré : « ':'Passage : « ')+chosen.quote+' »');return;}busy=true;try{await api('comment',{...chosen,style,comment:''});clearSelection();render();msg(({highlight:'Surlignage',strike:'Texte barré',dim:'Texte atténué'})[style]+' enregistré.');}catch(e){msg(e.message);}finally{busy=false;}}));

function openAudioNotes(ids,seek=true){if(!noteDialog)return;if(!noteDialog.open&&!compose.open)rememberAudioViewport();const cs=task.comments.filter(c=>ids.includes(c.id));if(!cs.length)return;audio?.pause();const timed=cs.find(c=>c.kind==='time');if(audio&&timed&&seek){const at=()=>{audio.currentTime=Math.max(0,Math.min(Number(timed.time)||0,Number.isFinite(audio.duration)?audio.duration:Number(timed.time)||0));};if(audio.readyState)at();else audio.addEventListener('loadedmetadata',at,{once:true});}if(cs.length===1&&task.state!=='done'&&(!cs[0].admin_action||cs[0].admin_action==='pending')){const c=cs[0];open({anchor:c.kind,start:c.start,end:c.end,quote:c.quote,time:c.time,page:c.page,style:c.style||'comment',edit:c.id},c.kind==='time'?'Annotation · '+clock(c.time):c.kind==='page'?'Page '+c.page:'Commentaire');return;}$('rv-audio-note-title').textContent=timed?'Annotation'+(cs.length>1?'s':'')+' · '+clock(timed.time):'Commentaire';const body=$('rv-audio-note-body');body.replaceChildren(...ids.map(id=>audioArticles.get(id)).filter(Boolean));if(!noteDialog.open)noteDialog.showModal();}
$('rv-audio-note-close')?.addEventListener('click',()=>noteDialog.close());noteDialog?.addEventListener('close',()=>{if(!compose.open)restoreAudioViewport();});
function renderMarkers(){const rail=$('rv-review-rail');if(audio&&rail){rail.replaceChildren();if(Number.isFinite(audio.duration)&&audio.duration>0){const groups=new Map();for(const c of task.comments.filter(c=>c.kind==='time')){const k=Math.round(c.time*10)/10;if(!groups.has(k))groups.set(k,[]);groups.get(k).push(c);}for(const [time,cs] of groups){const b=document.createElement('button');b.type='button';b.textContent=cs.length>1?cs.length:'!';b.title=clock(time);b.style.cssText='position:absolute;width:25px;height:26px;margin:0;padding:0;top:3px;transform:translateX(-50%);background:#edb46e;color:#e98932;border-color:#e98932;left:'+Math.max(3,Math.min(97,time/audio.duration*100))+'%';b.onclick=e=>{e.stopPropagation();openAudioNotes(cs.map(c=>c.id));};rail.append(b);}}}const flags=$('rv-page-flags');if(flags){flags.replaceChildren();const groups=new Map();for(const c of task.comments.filter(c=>c.kind==='page')){if(!groups.has(c.page))groups.set(c.page,[]);groups.get(c.page).push(c);}for(const [page,cs] of groups){const b=document.createElement('button');b.type='button';b.textContent='! Page '+page+' ('+cs.length+')';b.onclick=()=>{showPage(page);openAudioNotes(cs.map(c=>c.id),false);};flags.append(b);}}}
function showPage(p){const field=$('rv-page'),img=$('rv-pdf-image');if(!field||!img)return;p=Math.max(1,Math.min(task.snapshot.pages,Number(p)||1));field.value=p;const url=new URL(img.src);url.searchParams.set('page',String(p));img.src=url.href;}
$('rv-prev')?.addEventListener('click',()=>showPage(Number($('rv-page').value)-1));$('rv-next')?.addEventListener('click',()=>showPage(Number($('rv-page').value)+1));
$('rv-pdf-image')?.addEventListener('error',()=>msg('Aperçu de la page indisponible. Utilise le lien PDF.'));
audio?.addEventListener('loadedmetadata',renderMarkers);$('rv-review-rail')?.addEventListener('click',e=>{const r=e.currentTarget.getBoundingClientRect();if(Number.isFinite(audio.duration))audio.currentTime=Math.max(0,Math.min(audio.duration,(e.clientX-r.left)/r.width*audio.duration));});
async function drawWave(){const canvas=$('rv-wave');if(!canvas||!audio)return;try{const res=await fetch(audio.src,{credentials:'same-origin'});if(!res.ok)throw Error();const bytes=await res.arrayBuffer();if(bytes.byteLength>60000000)return;const C=window.AudioContext||window.webkitAudioContext;if(!C)return;const ctx=new C();try{const buffer=await ctx.decodeAudioData(bytes),d=buffer.getChannelData(0),step=Math.max(1,Math.floor(d.length/300)),c=canvas.getContext('2d');c.fillStyle='#e98932';for(let i=0;i<300;i++){let max=0;for(let j=i*step;j<Math.min(d.length,(i+1)*step);j+=Math.max(1,Math.floor(step/100)))max=Math.max(max,Math.abs(d[j]));let h=Math.max(2,max*56);c.fillRect(i*2,31-h/2,1.5,h)}}finally{ctx.close()}}catch(e){canvas.title='Forme d’onde indisponible';}}drawWave();

function renderQuoteContext(a,label){
 const el=$('rv-quote-context'),title=$('rv-anchor');el.replaceChildren();el.hidden=true;title.textContent=label;
 if(a.anchor!=='text'||!a.quote||a.reply)return;
 title.textContent=({strike:'Passage barré',highlight:'Passage surligné',dim:'Passage masqué',comment:'Commentaire'})[a.style||'comment']||'Commentaire';
 const raw=String(task.snapshot?.text||''),quote=String(a.quote);let start=Number(a.start),end=Number(a.end);
 if(!Number.isInteger(start)||!Number.isInteger(end)||raw.slice(start,end)!==quote){start=raw.indexOf(quote);end=start+quote.length;}
 const add=(value,selected)=>{if(!value)return;const node=document.createElement(selected?'mark':'span');if(!selected)node.className='rv-context-muted';node.textContent=value;el.append(node);};
 if(start>=0){let left=Math.max(0,start-115),right=Math.min(raw.length,end+115);if(left>0){const space=raw.indexOf(' ',left);if(space>=0&&space<start)left=space+1;}if(right<raw.length){const space=raw.lastIndexOf(' ',right);if(space>end)right=space;}add((left?'… ':'')+raw.slice(left,start),false);add(quote,true);add(raw.slice(end,right)+(right<raw.length?' …':''),false);}else add(quote,true);
 el.hidden=false;
}
let audioPageScroll=null,audioFocus=null;
function rememberAudioViewport(){if(!audio)return;audioPageScroll=window.scrollY;audioFocus=document.activeElement;}
function restoreAudioViewport(){if(!audio||audioPageScroll===null)return;const y=audioPageScroll,focus=audioFocus;audioPageScroll=null;audioFocus=null;if(focus?.isConnected)focus.focus({preventScroll:true});else $('rv-time')?.focus({preventScroll:true});window.scrollTo(0,y);requestAnimationFrame(()=>{if(!compose.open&&!noteDialog?.open)window.scrollTo(0,y);});}
function open(a,label){if(!compose.open&&!noteDialog?.open)rememberAudioViewport();audio?.pause();if(noteDialog?.open)noteDialog.close();anchor=a;clearSelection();$('rv-compose-status').textContent='';renderQuoteContext(a,label);setupAudioClip(a);$('rv-comment').placeholder=a.style==='strike'?'Pourquoi barrer ce passage ? (facultatif)':'Ton commentaire…';$('rv-comment').value='';$('rv-suggestion').value='';$('rv-files').value='';$('rv-suggestion-wrap').hidden=!a.quote||!!a.reply;$('rv-files-wrap').hidden=!!a.reply;const existing=a.edit?task.comments.find(c=>c.id===a.edit):null;$('rv-trash-note').hidden=!existing;compose.classList.toggle('rv-edit-note',!!existing);$('rv-save-note').querySelector('span').textContent=existing?'Valider':a.style==='strike'?'Barrer le passage':'Enregistrer';const files=$('rv-existing-files');files.replaceChildren();files.hidden=!existing?.attachments?.length;if(existing){$('rv-comment').value=existing.comment||'';$('rv-suggestion').value=existing.suggestion||'';for(const f of existing.attachments||[]){const link=document.createElement('a');link.href=f.url;link.textContent=f.name;link.download=f.name;files.append(link);}}if(!compose.open)compose.showModal();if(a.quote&&!a.reply)refreshChaty();if(audioClip)$('rv-clip-play').focus({preventScroll:true});else if(existing)$('rv-compose-close').focus({preventScroll:true});else $('rv-comment').focus({preventScroll:true});}

$('rv-time')?.addEventListener('click',()=>{audio.pause();open({anchor:'time',time:String(audio.currentTime)},'À '+clock(audio.currentTime));});
$('rv-page')?.addEventListener('change',()=>showPage(Number($('rv-page').value)));
$('rv-page-note')?.addEventListener('click',()=>{const p=Number($('rv-page').value);if(!Number.isInteger(p)||p<1||p>task.snapshot.pages){msg('Choisis une page valide.');return;}open({anchor:'page',page:String(p)},'Page '+p);});
$('rv-general')?.addEventListener('click',()=>open({anchor:'general'},'Commentaire général'));
$('rv-trash-note').onclick=async()=>{if(busy||!anchor?.edit||!confirm('Supprimer ce commentaire ?'))return;busy=true;try{await api('delete_comment',{comment_id:anchor.edit});compose.close();anchor=null;render();msg('Commentaire supprimé.');}catch(e){msg(e.message);}finally{busy=false;}};$('rv-cancel-note').onclick=$('rv-compose-close').onclick=()=>compose.close();compose.addEventListener('close',()=>{stopAudioClip();anchor=null;restoreAudioViewport();});
$('rv-save-note').onclick=async()=>{if(busy||!anchor)return;busy=true;try{await api(anchor.reply?'reply':anchor.edit?'edit_comment':'comment',{...anchor,comment_id:anchor.reply||anchor.edit||'',comment:$('rv-comment').value,suggestion:$('rv-suggestion').value,style:anchor.anchor==='text'?(anchor.style||'comment'):'comment'},anchor.reply?[]:[...$('rv-files').files]);compose.close();anchor=null;render();msg('');}catch(e){msg(e.message);}finally{busy=false;}};
$('rv-chaty')?.addEventListener('click',async()=>{if(busy||!anchor?.quote||$('rv-chaty').disabled)return;busy=true;$('rv-chaty').disabled=true;const source=anchor;try{const result=await api('chaty',{quote:anchor.quote});const proposal=result.corrections?.[0]?.replacement;if(anchor===source&&compose.open){if(proposal)$('rv-suggestion').value=proposal;else msg('Aucune reformulation proposée.');}}catch(e){$('rv-chaty-state').textContent=e.message;}finally{busy=false;refreshChaty()}});
let size=22;try{size=Number(localStorage.getItem('cel-review-font-size'))||22;}catch(e){}size=Math.min(36,Math.max(14,size));function font(){if(text){text.style.fontSize=size+'px';text.style.fontFamily=$('rv-font').value==='serif'?'Georgia, serif':'-apple-system, sans-serif';}try{localStorage.setItem('cel-review-font-size',String(size));}catch(e){}}
$('rv-minus')?.addEventListener('click',()=>{size=Math.max(14,size-2);font();});$('rv-plus')?.addEventListener('click',()=>{size=Math.min(36,size+2);font();});$('rv-font')?.addEventListener('change',font);font();
$('rv-full')?.addEventListener('click',()=>{const full=$('rv-reading').classList.toggle('rv-reader-full');$('rv-full').textContent=full?'Fermer ×':'Mode lecture';});
const themeButtons=document.querySelectorAll('[data-rv-theme]');function syncReadingTheme(){themeButtons.forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.rvTheme===(document.body.dataset.theme||'light'))));}themeButtons.forEach(b=>b.onclick=()=>{document.body.dataset.theme=b.dataset.rvTheme;syncReadingTheme();try{localStorage.setItem('cel-review-theme',b.dataset.rvTheme);}catch(e){}});syncReadingTheme();
document.querySelectorAll('[data-grade]').forEach(b=>b.onclick=()=>{grade=Number(b.dataset.grade);document.querySelectorAll('[data-grade]').forEach(x=>x.setAttribute('aria-pressed',String(x===b)));const label=$('rv-grade-label');label.textContent=grade+'/10 — '+labels[grade];label.classList.add('cel-grade');label.dataset.tone=grade>=7?'good':grade>=5?'medium':'poor';});
$('rv-validate-step')?.addEventListener('click',async()=>{if(busy)return;busy=true;const b=$('rv-validate-step');b.disabled=true;audio?.pause();try{await api('complete_step');location.href=<?php echo wp_json_encode($overviewUrl,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;}catch(e){msg(e.message);busy=false;b.disabled=false;}});
if(text){const reading=$('rv-reading'),comments=document.querySelector('.rv-comments'),composer=$('rv-compose');const layout=document.createElement('div');layout.className='rv-review-split';reading.before(layout);const col=document.createElement('div');col.append(comments);layout.append(reading,col);}render();const deep=new URL(location.href).searchParams.get('note');if(deep){const n=task.comments.find(c=>c.id===deep);if(n){if(n.kind==='page')showPage(n.page);if(n.kind==='time'&&audio)audio.addEventListener('loadedmetadata',()=>{audio.currentTime=n.time},{once:true});requestAnimationFrame(()=>{openAudioNotes([n.id]);});}}if(task.state==='todo'){busy=true;api('start').catch(e=>msg(e.message)).finally(()=>{busy=false;});}
})();
</script>
<?php
 }
}
Celestin_Review_Tasks::init();
require_once __DIR__.'/review-center.php';
