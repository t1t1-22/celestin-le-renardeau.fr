<?php
if (!defined('ABSPATH')) exit;
final class Celestin_Review_Library {
 static function image($ids): int {
  foreach((array)$ids as $id){$id=absint($id);if($id&&wp_attachment_is_image($id))return $id;}return 0;
 }
 static function asset_url($story,$id): string {
  return add_query_arg(['library_asset'=>(int)$id,'library_story'=>(int)$story],Celestin_Review_App::url('gestion/'));
 }
 static function data($d): array {
  $audio=[];$roles=[];
  foreach((array)($d['audio_files']??[]) as $a){$id=absint($a['id']??0);if(!$id||!empty($a['archived'])||get_post_type($id)!=='attachment'||get_post_mime_type($id)!=='audio/mpeg')continue;
   $role=Celestin_Drafts::audio_role($a);$info=Celestin_Audio_Studio::export_info($id);
   $audio[$id]=['id'=>$id,'role'=>$role,'name'=>get_the_title($id),'version'=>$info['version']??'','date'=>$info['date']??'','timestamp'=>$info['timestamp']??0,'status'=>Celestin_Review_Tasks::audio_review_status($a['status']??'')];
  }
  $order=Celestin_Review_Tasks::audio_version_order(array_values($audio));foreach($order as $id)$roles[$audio[$id]['role']][]=$audio[$id];
  $b=(array)($d['book_workspace']??[]);$pages=array_values(array_filter((array)($b['physical_pages']??[]),'is_array'));
  // An empty, automatically initialized scaffold is not a created layout.
  $hasLayout=!empty($b['structure_initialized'])&&count($pages)>0;
  if(!$hasLayout)foreach($pages as $page)if(!empty($page['blocks'])){$hasLayout=true;break;}
  if(!$hasLayout)$pages=[];
  $activities=[];
  foreach((array)($d['activities']??[]) as $key=>$saved){if(!is_array($saved)||!empty($d['detached_activity_keys'][$key]))continue;$a=Celestin_Drafts::activity_defaults($d,$key);
   $a['image']=self::image([$a['image']??0]);$a['model']=self::image([$a['model']??0]);$a['presentation']=self::image([$a['presentation']??0]);
   if(!$a['image']&&empty($a['pdf']))continue;$activities[$key]=$a;
  }
  $covers=Celestin_Drafts::audio_cover_versions($d);$cover=isset($covers[Celestin_Drafts::audio_cover_approved($d)])?$covers[Celestin_Drafts::audio_cover_approved($d)]:(end($covers)?:[]);
  $front=$b['items']['front']??[];
  $pdfs=[];foreach((array)($b['pdfs']??[]) as $id){$id=absint($id);if($id&&get_post_mime_type($id)==='application/pdf')$pdfs[$id]=(int)get_post_time('U',true,$id);}arsort($pdfs);
  return ['audio'=>$roles,'audio_cover'=>self::image([$cover['image']??0,$cover['reference']??0]),'book_cover'=>self::image([$front['image']??0,$front['line']??0,$front['reference']??0]),'pages'=>$pages,'book'=>$b,'pdfs'=>array_keys($pdfs),'activities'=>$activities];
 }
 static function allowed_assets($data): array {
  $ids=[$data['audio_cover'],$data['book_cover']];
  foreach($data['audio'] as $versions)foreach($versions as $v)$ids[]=$v['id'];
  foreach($data['pdfs'] as $id)$ids[]=$id;
  foreach($data['pages'] as $page)foreach((array)($page['blocks']??[]) as $block){$item=$data['book']['items'][$block['id']??'']??[];foreach(['image','reference','line'] as $k)$ids[]=$item[$k]??0;}
  foreach($data['activities'] as $a)foreach(['image','model','presentation'] as $k)$ids[]=$a[$k]??0;
  return array_values(array_unique(array_filter(array_map('intval',$ids))));
 }
 static function serve(): void {
  $story=absint($_GET['library_story']??0);$id=absint($_GET['library_asset']??0);
  if(!Celestin_Review_App::can_manage()||!Celestin_Review_App::can_story($story)){status_header(403);exit;}
  $d=(array)get_post_meta($story,Celestin_Drafts::META,true);$data=self::data($d);
  if(!in_array($id,self::allowed_assets($data),true)){status_header(404);exit;}
  $mime=(string)get_post_mime_type($id);$path=get_attached_file($id);$root=realpath(wp_get_upload_dir()['basedir']);$file=$path?realpath($path):false;
  if(get_post_type($id)!=='attachment'||!in_array($mime,['audio/mpeg','image/jpeg','image/png','image/webp','image/gif','application/pdf'],true)||!$root||!$file||!str_starts_with($file,$root.DIRECTORY_SEPARATOR)||!is_file($file)||!is_readable($file)){status_header(404);exit;}
  $size=filesize($file);if(!$size){status_header(404);exit;}$from=0;$to=$size-1;$range=$_SERVER['HTTP_RANGE']??'';
  if($range){if(!preg_match('/^bytes=(\d*)-(\d*)$/D',$range,$m)||($m[1]===''&&($m[2]===''||(int)$m[2]===0))){status_header(416);header('Content-Range: bytes */'.$size);exit;}
   if($m[1]==='')$from=max(0,$size-(int)$m[2]);else{$from=(int)$m[1];if($m[2]!=='')$to=min($to,(int)$m[2]);}
   if($from>$to||$from>=$size){status_header(416);header('Content-Range: bytes */'.$size);exit;}status_header(206);header('Content-Range: bytes '.$from.'-'.$to.'/'.$size);
  }
  nocache_headers();header('X-Content-Type-Options: nosniff');header('Content-Type: '.$mime);header('Accept-Ranges: bytes');header('Content-Length: '.($to-$from+1));header('Content-Disposition: inline');
  if(($_SERVER['REQUEST_METHOD']??'')==='HEAD')exit;while(ob_get_level()>0)ob_end_clean();$fp=fopen($file,'rb');if(!$fp)exit;fseek($fp,$from);$left=$to-$from+1;
  while($left>0&&!feof($fp)&&!connection_aborted()){$buf=fread($fp,min(65536,$left));if($buf===false||$buf==='')break;echo $buf;$left-=strlen($buf);}fclose($fp);exit;
 }
 static function cover($story,$id,$kind): string {
  return '<div class="rml-cover" data-kind="'.esc_attr($kind).'">'.($id?'<img loading="lazy" src="'.esc_url(self::asset_url($story,$id)).'" alt="">':'<span class="dashicons dashicons-'.(['audio'=>'format-audio','book'=>'book-alt','activity'=>'art'][$kind]).'" aria-hidden="true"></span>').'</div>';
 }
 static function review_link($story,$kind='',$media=0): string {
  $args=['story'=>$story,'review_new'=>1];if($kind&&$media){$args['library_kind']=$kind;$args['library_media']=$media;}
  return add_query_arg($args,Celestin_Review_App::url('gestion/'));
 }
 static function scene_text($d): array {
  $raw=(string)($d['book']??'');$out=[];
  preg_match_all('~<span\b[^>]*class=["\'][^"\']*\bcel-book-scene-marker\b[^"\']*["\'][^>]*>\s*\[DÉBUT SCÈNE \d+(?:\|\d+)?\]\s*</span>|\[DÉBUT SCÈNE \d+(?:\|\d+)?\]~iu',$raw,$m,PREG_OFFSET_CAPTURE);
  foreach($m[0] as $i=>$match){$markers=Celestin_Review_Tasks::book_scene_markers($match[0]);if(!$markers)continue;$start=$match[1]+strlen($match[0]);$end=$m[0][$i+1][1]??strlen($raw);$out['s'.$markers[0][2]]=Celestin_Review_Tasks::plain(substr($raw,$start,$end-$start));}
  return $out;
 }
 static function page($story,$page,$data,$texts,$number): string {
  $html='<div class="rml-page-canvas">';$items=$data['book']['items']??[];$blocks=(array)($page['blocks']??[]);
  foreach($blocks as $z){if(!is_array($z))continue;$id=$z['id']??'';$item=$items[$id]??[];$slot=$z['slot']??'art';$isText=$slot==='text';
   $x=max(0,min(100,(float)($z['x']??0)));$y=max(0,min(100,(float)($z['y']??0)));$w=max(3,min(100,(float)($z['w']??100)));$h=max(3,min(100,(float)($z['h']??100)));
   $style='left:'.$x.'%;top:'.$y.'%;width:'.$w.'%;height:'.$h.'%;';
   $img=self::image([$item['image']??0,$item['reference']??0,$item['line']??0]);$text=$texts[$id]??($id==='back'?($data['book']['backtext']??''):($item['text']??''));
   $fit=($z['fit']??'')==='contain'||!empty($z['round'])?'contain':'cover';$crop=max(0,min(100,(float)($z['crop_y']??50)));
   $html.='<div class="rml-page-block'.($isText?' rml-page-text':'').(!empty($z['round'])&&!$isText?' rml-round':'').'" style="'.esc_attr($style).'">'.($isText?esc_html(Celestin_Review_Tasks::plain($text)):($img?'<img loading="lazy" src="'.esc_url(self::asset_url($story,$img)).'" style="object-fit:'.$fit.';object-position:50% '.$crop.'%" alt="">':'<span>Illustration à venir</span>')).'</div>';
  }
  if(!$blocks){$cover=($page['id']??'')==='front'?$data['book_cover']:0;if($cover)$html.='<img class="rml-page-full" src="'.esc_url(self::asset_url($story,$cover)).'" loading="lazy" alt="">';else $html.='<span class="rml-page-empty">Page vide</span>';}
  return $html.'</div><small>Page '.(int)$number.(!empty($page['spread_title'])?' · '.esc_html($page['spread_title']):'').'</small>';
 }
 static function render($base): void {
  if(!Celestin_Review_App::can_manage())return;
  $kind=sanitize_key($_GET['library_type']??'audio');$labels=['audio'=>'Audios','book'=>'Livres','activity'=>'Activités'];if(!isset($labels[$kind]))$kind='audio';
  $story=absint($_GET['library_story']??0);$catalog=add_query_arg(['view'=>'library','library_type'=>$kind],$base);
  echo '<a class="rm-back" href="'.esc_url($story?$catalog:$base).'">← '.($story?'Bibliothèque':'Accueil').'</a><h1>Ma bibliothèque</h1><p class="rm-sub">Contenus de l’atelier · accès administrateur uniquement</p>';
  $assetBase=plugins_url('assets/',dirname(__DIR__).'/celestin-core.php');echo '<link rel="stylesheet" href="'.esc_url($assetBase.'review-library.css?v='.filemtime(dirname(__DIR__).'/assets/review-library.css')).'">';
  if($story){
   if(!Celestin_Review_App::can_story($story)){echo '<p>Contenu indisponible.</p>';return;}
   $d=(array)get_post_meta($story,Celestin_Drafts::META,true);$data=self::data($d);$title=get_the_title($story);
   echo '<section class="rml-detail"><h2>'.esc_html($title).'</h2>';
   if($kind==='audio'){
    if(!$data['audio'])echo '<p>Aucun MP3 disponible.</p>';
    else echo self::cover($story,$data['audio_cover'],'audio');
    foreach(['full'=>'Histoire audio','summary'=>'Résumé audio','other'=>'Autres audios'] as $role=>$label){$versions=$data['audio'][$role]??[];if(!$versions)continue;$v=$versions[0];$reviewKind=$role==='summary'?'summary_audio':'full';
     echo '<section class="rml-audio"><h3>'.esc_html($label).'</h3><div class="rml-version"><div><b>'.esc_html($v['version']?:$v['name']).'</b><small>'.esc_html($v['date'].' · '.$v['status']).'</small></div><span class="rml-latest">Dernière version</span></div><audio controls preload="none" src="'.esc_url(self::asset_url($story,$v['id'])).'"></audio><a class="rml-review" href="'.esc_url(self::review_link($story,$reviewKind,$v['id'])).'">+ Demander une relecture</a>';
     if(count($versions)>1){echo '<details class="rml-old"><summary>Autres versions ('.(count($versions)-1).')</summary>';foreach(array_slice($versions,1) as $old)echo '<div class="rml-version-old"><b>'.esc_html($old['version']?:$old['name']).'</b><small>'.esc_html($old['date'].' · '.$old['status']).'</small><audio controls preload="none" src="'.esc_url(self::asset_url($story,$old['id'])).'"></audio><a class="rml-review" href="'.esc_url(self::review_link($story,$reviewKind,$old['id'])).'">Demander une relecture</a></div>';echo '</details>';}echo '</section>';
    }
   }elseif($kind==='book'){
    if($data['book_cover'])echo self::cover($story,$data['book_cover'],'book');
    echo '<h3>Chemin de fer · '.count($data['pages']).' pages</h3><p class="rm-sub">Aperçu de travail, non contractuel. Les illustrations manquantes sont signalées.</p>';
    if($data['pages']){$texts=self::scene_text($d);echo '<div class="rml-pages">';foreach($data['pages'] as $i=>$page)echo '<button type="button" class="rml-page" data-rml-page="'.($i+1).'">'.self::page($story,$page,$data,$texts,$i+1).'</button>';echo '</div><dialog class="rml-dialog"><button type="button" class="rml-close" aria-label="Fermer">×</button><div class="rml-dialog-page"></div><div class="rml-page-nav"><button type="button" data-rml-step="-1">← Précédente</button><button type="button" data-rml-step="1">Suivante →</button></div></dialog>';}
    if($data['pdfs']){$pdf=$data['pdfs'][0];echo '<p><a class="rml-review" target="_blank" rel="noopener" href="'.esc_url(self::asset_url($story,$pdf)).'">Consulter le dernier PDF</a></p><a class="rml-review" href="'.esc_url(self::review_link($story,'book',$pdf)).'">+ Demander une relecture du PDF</a>';}else echo '<p class="rm-sub">Le PDF final n’est pas encore exporté. Le chemin de fer peut être consulté ici.</p><a class="rml-review" href="'.esc_url(self::review_link($story)).'">+ Demander une relecture des contenus disponibles</a>';
   }else{
    foreach($data['activities'] as $a){echo '<section class="rml-activity"><h3>'.esc_html($a['title']?:'Activité').'</h3><small>'.esc_html($a['type']).'</small>';if($a['resume'])echo '<p>'.nl2br(esc_html($a['resume'])).'</p>';if($a['image'])echo '<img loading="lazy" src="'.esc_url(self::asset_url($story,$a['image'])).'" alt="Fiche activité">';if($a['model'])echo '<details><summary>Voir le modèle / la solution</summary><img loading="lazy" src="'.esc_url(self::asset_url($story,$a['model'])).'" alt="Modèle"></details>';if(!empty($a['pdf']))echo '<p><a href="'.esc_url($a['pdf']).'" target="_blank" rel="noopener">Ouvrir le PDF de l’activité</a></p>';echo '<a class="rml-review" href="'.esc_url(self::review_link($story,$a['image']?'activity':'',$a['image'])).'">+ Demander une relecture</a></section>';}
   }
   echo '</section>';
  }else{
   echo '<nav class="rml-tabs" aria-label="Types de contenus">';foreach($labels as $key=>$label)echo '<a '.($key===$kind?'aria-current="page"':'').' href="'.esc_url(add_query_arg(['view'=>'library','library_type'=>$key],$base)).'"><span class="dashicons dashicons-'.(['audio'=>'format-audio','book'=>'book-alt','activity'=>'art'][$key]).'"></span> '.esc_html($label).'</a>';echo '</nav><input type="search" class="rml-search" placeholder="Rechercher une histoire…" aria-label="Rechercher une histoire"><p class="rm-sub rml-count" role="status"></p><div class="rml-grid">';
   $ids=get_posts(['post_type'=>Celestin_Drafts::TYPE,'post_status'=>['private','draft','publish','pending','future'],'numberposts'=>-1,'fields'=>'ids','orderby'=>'modified','order'=>'DESC','suppress_filters'=>true]);
   foreach($ids as $id){if(!Celestin_Review_App::can_story($id))continue;$data=self::data((array)get_post_meta($id,Celestin_Drafts::META,true));$title=get_the_title($id);$cover=0;$meta='';
    if($kind==='audio'){if(!$data['audio'])continue;$versions=$data['audio']['full']??$data['audio']['summary']??$data['audio']['other'];$v=$versions[0];$cover=$data['audio_cover'];$meta=($v['version']?:'MP3 disponible').' · '.$v['status'];}
    elseif($kind==='book'){if(!$data['pages'])continue;$cover=$data['book_cover'];$meta=count($data['pages']).' pages · Chemin de fer';}
    else{if(!$data['activities'])continue;$a=reset($data['activities']);$cover=$a['presentation']?:$a['image'];$meta=count($data['activities']).' activité(s) disponible(s)';}
    echo '<a class="rml-card" data-rml-title="'.esc_attr($title).'" href="'.esc_url(add_query_arg(['library_story'=>$id],$catalog)).'">'.self::cover($id,$cover,$kind).'<div class="rml-card-copy"><b>'.esc_html($title).'</b><small>'.esc_html($meta).'</small><span>Consulter ›</span></div></a>';
   }echo '</div><p class="rm-sub rml-empty" hidden>Aucun contenu correspondant.</p>';
  }
  echo <<<'HTML'
<script>(()=>{const search=document.querySelector('.rml-search'),cards=[...document.querySelectorAll('.rml-card')];if(search){const norm=s=>s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();const filter=()=>{let n=0;for(const c of cards){c.hidden=!norm(c.dataset.rmlTitle).includes(norm(search.value.trim()));if(!c.hidden)n++;}document.querySelector('.rml-count').textContent=n+' contenu'+(n>1?'s':'');document.querySelector('.rml-empty').hidden=!!n;};search.addEventListener('input',filter);filter();}const d=document.querySelector('.rml-dialog'),pages=[...document.querySelectorAll('[data-rml-page]')];if(d){let index=0;const show=i=>{index=Math.max(0,Math.min(pages.length-1,i));d.querySelector('.rml-dialog-page').replaceChildren(...Array.from(pages[index].children).map(n=>n.cloneNode(true)));d.querySelector('[data-rml-step="-1"]').disabled=index===0;d.querySelector('[data-rml-step="1"]').disabled=index===pages.length-1;};pages.forEach((p,i)=>p.addEventListener('click',()=>{show(i);d.showModal();}));d.querySelector('.rml-close').onclick=()=>d.close();d.querySelectorAll('[data-rml-step]').forEach(b=>b.onclick=()=>show(index+Number(b.dataset.rmlStep)));}document.querySelectorAll('.rml-detail audio').forEach(a=>a.addEventListener('play',()=>document.querySelectorAll('.rml-detail audio').forEach(b=>{if(a!==b)b.pause();})));})();</script>
HTML;
 }
}
