<?php
if (!defined('ABSPATH')) exit;
final class Celestin_Organisation {
    const SLUG='cel-organisation';
    const CAP='manage_options';
    const OPTION='celestin_organisation_v1';
    const TABS=['dashboard'=>'Tableau de bord','planning'=>'Mon planning','characters'=>'Fiches personnages','activities'=>'Activités','editorial'=>'Calendrier éditorial','stats'=>'Mes statistiques','ideas'=>'Ma boîte à idées'];
    static function init(): void {
        add_action('admin_menu',[self::class,'menu'],90);
        add_filter('login_redirect',[self::class,'login_destination'],20,3);
        add_action('load-index.php',[self::class,'default_admin_destination']);
        add_action('admin_footer',[self::class,'wordpress_dashboard_link']);

        add_action('admin_post_cel_org_save',[self::class,'save']);
        add_action('wp_ajax_cel_org_save',[self::class,'save']);
    }
    static function login_destination($redirect,$requested,$user) {
        if(!($user instanceof WP_User)||!user_can($user,self::CAP))return $redirect;
        if(!empty($requested)){
            $target=untrailingslashit((string)$requested);
            if(!in_array($target,[untrailingslashit(admin_url()),admin_url('index.php')],true))return $redirect;
        }
        return self::url('dashboard');
    }
    static function default_admin_destination(): void {
        if(!current_user_can(self::CAP)||is_network_admin()||is_user_admin()||!empty($_GET))return;
        wp_safe_redirect(self::url('dashboard'));exit;
    }
    static function wordpress_dashboard_link(): void {
        if(!current_user_can(self::CAP)||is_network_admin()||is_user_admin())return;
        ?>
        <script>
        document.querySelectorAll('#menu-dashboard a').forEach(function(a){
            const u=new URL(a.href,location.href);
            if(u.pathname.endsWith('/wp-admin/index.php')&&!u.search){u.searchParams.set('wp_dashboard','1');a.href=u.href;}
        });
        </script>
        <?php
    }
    static function menu(): void {
        add_menu_page('Mon atelier créatif','Mon atelier créatif',self::CAP,self::SLUG,[self::class,'dashboard'],'dashicons-calendar-alt',3.5);
        // WordPress creates a parent duplicate when the first child has a distinct slug.
        // Keep the actual drafts page registered by Celestin_Drafts and remove only that duplicate.
        add_submenu_page(self::SLUG,'Tableau de bord','Tableau de bord',self::CAP,self::SLUG,[self::class,'dashboard']);
        add_filter('parent_file',static function($parent){
            if(in_array($_GET['page']??'',[Celestin_Drafts::SLUG,Celestin_Drafts::ACTIVITY_SLUG,Celestin_Drafts::CHARACTER_SLUG],true))return self::SLUG;
            return $parent;
        });
        add_filter('submenu_file',static function($submenu,$parent){
            if($parent===self::SLUG){
                $page=sanitize_key($_GET['page']??'');
                if($page===self::SLUG)return self::SLUG;
                if($page===Celestin_Drafts::CHARACTER_SLUG)return Celestin_Drafts::CHARACTER_SLUG;
                if($page===Celestin_Drafts::ACTIVITY_SLUG||!empty($_GET['focus_activity']))return Celestin_Drafts::ACTIVITY_SLUG;
                if(in_array($submenu,[Celestin_Drafts::CHARACTER_SLUG,Celestin_Drafts::ACTIVITY_SLUG],true)&&$page!==Celestin_Drafts::SLUG)return $submenu;
                return Celestin_Drafts::SLUG;
            }
            return $submenu;
        },10,2);
    }

    static function dashboard_book_entries($d): array {
        $b=(array)($d['book_workspace']??[]);$items=(array)($b['items']??[]);
        $scenes=array_map(static fn($v)=>'s'.(int)$v,(array)($b['scene_order']??[]));
        if(!$scenes)$scenes=array_values(array_filter(array_keys($items),static fn($k)=>preg_match('/^s[0-9]+$/D',$k)));
        $extras=array_values(array_filter((array)($b['page_order']??[]),static fn($k)=>isset($items[$k])));
        $base=array_merge(array_filter($extras,static fn($k)=>($items[$k]['position']??'before')!=='after'),$scenes,array_filter($extras,static fn($k)=>($items[$k]['position']??'before')==='after'));
        $order=array_values(array_unique(array_merge(array_intersect((array)($b['composition_order']??[]),$base),$base)));
        $order=array_merge(['front'],$order,['back']);$out=[];
        $draw=['ai'=>'Croquis / référence','line'=>'Tracé noir','flat'=>'Couleurs en aplat','shade'=>'Ombres et lumières','final'=>'Finalisation','coloring'=>'Export coloriage'];
        $add=static function($states,$labels,$where,$aliases=[])use(&$out){foreach($labels as $key=>$label)$out[]=['key'=>$aliases[$key]??$key,'state'=>$states[$key]??'todo','label'=>$label,'where'=>$where];};
        $add($b['steps']??[],['adapt'=>'Adapter le texte','scenes'=>'Délimiter les scènes','proof'=>'Vérifier et corriger le texte','approve'=>'Valider le texte adapté'],'Adaptation du texte');
        foreach($order as $owner){
            $o=$items[$owner]??[];$n=array_search($owner,$scenes,true);
            $title=$owner==='front'?'Première de couverture':($owner==='back'?'Quatrième de couverture':($n!==false?'Scène '.($n+1):'Page complémentaire'));
            if(!empty($o['title']))$title.=' · '.$o['title'];
            foreach(array_merge([$owner],array_filter(array_keys($items),static fn($k)=>str_starts_with($k,$owner.'-a'))) as $id){
                $i=$items[$id]??[];if(!empty($i['outside']))continue;
                $kind=$i['kind']??'drawing';$labels=$id!==$owner||in_array($kind,['drawing','mixed'],true)?$draw:($kind==='text'?['write'=>'Rédaction','proof'=>'Relecture','corrections'=>'Corrections','approve'=>'Validation finale']:($kind==='motif'?['motif'=>'Créer le motif','raccord'=>'Vérifier le raccord','approve'=>'Valider le motif']:[]));
                if(!$labels)continue;if($id!=='front')unset($labels['coloring']);
                $where=$title;if($id!==$owner)$where.=' · '.($i['asset_title']??$i['title']??'Élément graphique');
                $pages=[];foreach((array)($b['physical_pages']??[]) as $pIndex=>$p)foreach((array)($p['blocks']??[]) as $block)if(($block['id']??'')===$id)$pages[]=$pIndex+1;
                if($pages)$where.=' · Page '.implode(', ',array_unique($pages));
                $add($i['steps']??[],['parameters'=>'Enregistrement des paramètres']+$labels,$where,['corrections'=>'proof','motif'=>'ai','raccord'=>'review']);
            }
            if($n!==false)$add($o['steps']??[],['scene_read'=>'Relire','scene_validate'=>'Valider le texte de la scène'],$title,['scene_read'=>'proof','scene_validate'=>'approve']);
        }
        $add($b['steps']??[],['page_check'=>'Vérifier le nombre de pages','design'=>'Mise en page InDesign','review'=>'Vérifier la mise en page','pdf'=>'Valider le PDF final','points'=>'Dans ce livre…','audio_text'=>'Préparer le résumé audio','audio_record'=>'Enregistrer le résumé audio','audio'=>'Écouter et valider le résumé audio','information'=>'Vérifier les informations','viewer'=>'Vérifier la visionneuse','publish'=>'Valider la mise en ligne'],'Finalisation',['audio_record'=>'summary_record','audio'=>'summary_audio']);
        $out[]=['key'=>'final_check','state'=>($b['steps']['publish']??'')==='validated'?'validated':'todo','label'=>'Contrôle final','where'=>'Publication'];
        return $out;
    }
    static function dashboard(): void {
        if(!current_user_can(self::CAP))return;
        $books=[];$audios=[];$writing=[];
        foreach(get_posts(['post_type'=>Celestin_Drafts::TYPE,'post_status'=>'private','numberposts'=>-1,'orderby'=>'modified','order'=>'DESC']) as $row){
            $d=Celestin_Drafts::shared_illustrations((array)get_post_meta($row->ID,Celestin_Drafts::META,true));
            $stages=Celestin_Drafts::story_stage_keys($d,$row->post_title,$row->post_content);
            foreach(['book','audio','original'] as $format){
                if($format!=='original'&&!Celestin_Drafts::adaptation_enabled($d,$format))continue;
                if($format==='book'&&in_array('book_finished',$stages,true))continue;
                if($format==='audio'&&array_intersect($stages,['audio_published','audio_update']))continue;
                if($format==='book')$entries=self::dashboard_book_entries($d);
                else{
                    $entries=[];$groups=Celestin_Drafts::workflow_scope($d,$format);
                    foreach($groups as $g=>$info)foreach($info[1] as $k=>$label){
                        if($g==='audio'&&$k==='cover'){foreach(Celestin_Drafts::cover_steps($d) as $sub=>$name)$entries[]=['key'=>$sub,'state'=>Celestin_Drafts::cover_step_state($d,$sub),'label'=>$name,'where'=>'Pochette audio'];continue;}
                        $entries[]=['key'=>['summary'=>'story_summary','reader'=>'story_reader','record'=>'audio_record','listen'=>'audio','listener'=>'audio','edit'=>'audio_record','summary_listen'=>'summary_audio','summary_listener'=>'summary_audio'][$k]??$k,'state'=>Celestin_Drafts::workflow_state($d,$g,$k),'label'=>$label,'where'=>$info[0]];
                    }
                }
                $pending=array_values(array_filter($entries,static fn($x)=>$x['state']!=='validated'));if(!$pending)continue;
                $season='';foreach((array)($d['terms']['cel_book_season']??[]) as $tid){$term=get_term((int)$tid,'cel_book_season');if($term&&!is_wp_error($term)){$season=$term->name;break;}}
                $card=['season'=>$season,'title'=>$row->post_title,'url'=>Celestin_Drafts::url(['id'=>$row->ID,'tab'=>$format]),'entries'=>$entries,'next'=>$pending[0],'done'=>count($entries)-count($pending)];
                if($format==='book')$books[]=$card;elseif($format==='audio')$audios[]=$card;else $writing[]=$card;
            }
        }

        $tasks=array_merge($writing,$audios);
        echo '<div class="wrap cel-dashboard"><h1>Tableau de bord</h1>';
        $quickActions=[
            [Celestin_Drafts::url(['new'=>1]),'Ajouter une histoire'],
            [Celestin_Drafts::activities_url(['new'=>1]),'Ajouter une activité'],
            [Celestin_Drafts::characters_url(['new'=>1]),'Ajouter un personnage'],
        ];
        foreach($quickActions as [$url,$label]){
            echo '<a class="page-title-action cd-quick-action" href="'.esc_url($url).'"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>'.esc_html($label).'</a>';
        }
        echo '<style>
        #wpbody-content .cel-dashboard .cd-quick-action{display:inline-flex;align-items:center;justify-content:center;gap:5px;padding:5px 10px;min-height:32px;box-sizing:border-box;font-size:12px;font-weight:600;line-height:1.4;white-space:nowrap;background:var(--cel-side-bg,#F5B35E);border-color:var(--cel-side-bg,#F5B35E);color:var(--cel-tab-on,#352117);text-decoration:none;border-radius:8px}#wpbody-content .cel-dashboard .cd-quick-action:hover{filter:brightness(.92)}#wpbody-content .cel-dashboard .cd-quick-action:focus-visible{outline:2px solid var(--cel-brown,#713b24);outline-offset:3px}#wpbody-content .cel-dashboard .cd-quick-action .dashicons{font-size:15px;width:15px;height:15px}#wpbody-content .cel-dashboard .cel-header-title-row h1{margin-bottom:0!important}#wpbody-content .cel-dashboard .cel-header-title-row{padding-bottom:4px}@media(max-width:782px){#wpbody-content .cel-dashboard .cel-header-title-row h1{flex-basis:100%}#wpbody-content .cel-dashboard .cd-quick-action{flex:0 1 auto;white-space:normal}}
        .cel-dashboard{color:#62594f}.cel-dashboard h1{color:#75421f}.cd-grid{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:14px;align-items:stretch;margin-top:12px}.cd-panel{background:#fff;border:1px solid #ded5c7;border-radius:16px;padding:20px;min-width:0;box-shadow:0 2px 6px #50341e08}.cd-panel h2{margin:0 0 16px;color:#75421f;font-size:18px;font-weight:600;display:flex;gap:8px;align-items:center}.cd-panel h2 .dashicons{color:#ad8655}.cd-entry{padding:10px 0;border-top:1px solid #eee5db}.cd-entry:first-of-type{border-top:0}.cd-title{font-size:21px;font-weight:650;color:#75421f;overflow-wrap:anywhere;margin-bottom:12px}.cd-metrics{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:12px 0 20px}.cd-metrics strong{display:block;color:#75421f;font-size:29px;line-height:1.3;margin-top:5px}.cd-line{display:flex;justify-content:space-between;align-items:center;gap:8px}.cd-line strong{color:#75421f}.cd-meter{display:flex;height:8px;border-radius:8px;background:#eee7dd;margin:9px 0;overflow:hidden}.cd-meter i{display:block;height:100%;background:#609477}.cd-meter i.cd-review{background:#d1ae6b}.cd-legend{display:flex;gap:12px;flex-wrap:wrap;font-size:12px;margin-bottom:16px}.cd-legend .valid{color:#609477}.cd-legend .review{color:#b18b43}.cd-next{display:flex;align-items:center;gap:10px;background:#f5f0e5;padding:12px;border-radius:10px;color:#75421f}.cd-next div{flex:1;min-width:0;overflow-wrap:anywhere}.cd-next small{display:block;color:#776b5e;margin-bottom:3px}.cd-next a{flex:none;color:#a85722;text-decoration:none}.cd-season{margin-left:auto;font-size:13px;font-weight:500;color:#934d70;background:#f9e5ee;padding:4px 8px;border-radius:12px}.cd-task{display:flex;align-items:center;gap:9px;border-top:1px solid #e8dfd3;padding:16px 0}.cd-task div{flex:1;min-width:0;overflow-wrap:anywhere}.cd-task strong{display:block;color:#75421f;font-size:14px}.cd-task small{display:block;margin-top:4px}.cd-task a{color:#a85722;text-decoration:none}.cd-task .dashicons{color:#ad8655}.cd-all{border-top:1px solid #e8dfd3;text-align:center;padding-top:12px}.cd-all a{color:#a85722;text-decoration:none}.cd-audio{margin-top:14px}.cd-audio-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.cd-audio .cd-title{font-size:15px;margin-bottom:5px}.cd-audio .cd-metrics{margin:6px 0 10px}.cd-audio .cd-metrics strong{font-size:16px}.cd-audio .cd-entry{border:1px solid #eee5db;border-radius:9px;padding:10px}.cd-audio .cd-next{padding:7px}.cd-audio .cd-legend{margin-bottom:8px}@media(max-width:850px){.cd-grid,.cd-audio-grid{grid-template-columns:1fr}}
        </style><div class="cd-grid"><section class="cd-panel cd-book"><h2><span class="dashicons dashicons-book-alt"></span>Mon livre en production';
        if(!empty($books[0]['season']))echo '<span class="cd-season">'.esc_html((remove_accents(mb_strtolower($books[0]['season']))==='printemps'?'🌸 ':'').$books[0]['season']).'</span>';
        echo '</h2>';
        $render=static function($c){$total=count($c['entries']);$review=count(array_filter($c['entries'],static fn($e)=>$e['state']==='review'));$done=$c['done'];$real=$done+$review;$pct=$total?100*$real/$total:0;$validPct=$total?100*$done/$total:0;$reviewPct=$total?100*$review/$total:0;
        echo '<article class="cd-entry" data-estimate="'.esc_attr(wp_json_encode($c['entries'])).'"><div class="cd-title">'.esc_html($c['title']).'</div><div class="cd-metrics"><div>Fin théorique à temps plein<strong class="cd-date">—</strong><small class="cd-personal" style="display:block;font-size:12px;color:#80664c;margin-top:3px">Selon mes disponibilités : <span class="cd-personal-date">—</span></small></div><div>Étapes validées<strong>'.$done.' / '.$total.'</strong></div></div><div class="cd-line"><span>'.$real.' / '.$total.' étapes réalisées</span><strong>'.esc_html(number_format_i18n($pct,1)).' %</strong></div><div class="cd-meter"><i style="width:'.esc_attr($validPct).'%"></i><i class="cd-review" style="width:'.esc_attr($reviewPct).'%"></i></div><div class="cd-legend"><span class="valid">● '.$done.' validées</span><span class="review">● '.$review.' à vérifier</span><span>'.($total-$real).' à réaliser</span></div><div class="cd-next"><span class="dashicons dashicons-arrow-right-alt"></span><div><small>Prochaine étape · '.esc_html($c['next']['where']).'</small><strong>'.esc_html($c['next']['label']).'</strong></div><a href="'.esc_url($c['url']).'" aria-label="Voir la prochaine étape" title="Voir la prochaine étape"><span class="dashicons dashicons-search"></span></a></div></article>';};
        foreach($books as $c)$render($c);if(!$books)echo '<p>Aucun livre en production.</p>';
        echo '</section><section class="cd-panel"><h2><span class="dashicons dashicons-yes-alt"></span>À faire</h2>';
        $shown=0;$seen=[];foreach($tasks as $c){if(isset($seen[$c['title']]))continue;$seen[$c['title']]=true;if($shown++>=3)break;echo '<div class="cd-task"><span class="dashicons dashicons-edit"></span><div><strong>'.esc_html($c['next']['label']).'</strong><small>'.esc_html($c['title'].' · '.$c['next']['where']).'</small></div><a href="'.esc_url($c['url']).'" aria-label="Voir la tâche"><span class="dashicons dashicons-search"></span></a></div>';}
        if(!$shown)echo '<p>Aucune tâche en attente.</p>';
        echo '<div class="cd-all"><a href="'.esc_url(Celestin_Drafts::url()).'">Toutes les histoires →</a></div></section></div><section class="cd-panel cd-audio"><h2><span class="dashicons dashicons-format-audio"></span>Audios en production</h2><div class="cd-audio-grid">';
        foreach($audios as $c)$render($c);if(!$audios)echo '<p>Aucun audio en production.</p>';echo '</div></section></div>';
        ?>
        <script>
        (()=>{const defaults={write:'1 à 3 j',story_summary:'< 1 h',story_reader:'1 h',proof:'1 j',approve:'1 j',adapt:'1 j',scenes:'1 j',ai:'1 à 2 j',line:'3 à 4 j',flat:'1 j',shade:'1 j',final:'1 j',coloring:'< 1 min',audio_text:'< 1 h',summary_record:'< 1 h',summary_audio:'< 1 h',audio_record:'1 à 2 j',audio:'1 à 2 j',parameters:'1 h',design:'1 à 2 j',review:'2 h',pdf:'1 h',points:'< 1 h',information:'1 à 2 h',viewer:'1 à 2 h',publish:'< 5 min',final_check:'1.5 h'};let cfg={day:8,mid:30,eve:90,sat:0,sun:0,durations:{}};try{cfg={...cfg,...JSON.parse(localStorage.getItem('celestin-estimate-v1')||'{}')}}catch(e){}const durations={...defaults,...cfg.durations};function hours(v){const m=String(v||'').trim().toLowerCase().replace(/,/g,'.').match(/^(?:<|moins de\s*)?\s*(\d+(?:\.\d+)?)\s*(?:[jh]\s*)?(?:à\s*(\d+(?:\.\d+)?)\s*)?(j(?:ours?)?|h(?:eures?)?|min(?:utes?)?)$/i);return m?(Number(m[1])+(m[2]?Number(m[2]):Number(m[1])))/2*(m[3][0]==='j'?Number(cfg.day):m[3][0]==='h'?1:1/60):null;}document.querySelectorAll('.cd-entry[data-estimate]').forEach(el=>{let left=0,unknown=0;for(const e of JSON.parse(el.dataset.estimate)){if(e.state==='validated')continue;if(e.key==='final_check'){left+=1.5;continue;}if(e.state==='review'){left++;continue;}if(e.state==='correction'){left+=Number(cfg.day);continue;}const h=e.key==='final_check'?1.5:hours(durations[e.key]);if(h===null){unknown++;continue;}left+=h;}const personalLeft=left;const d=new Date();d.setHours(12,0,0,0);let found=false;for(let i=0;i<36500;i++){left-=8;if(left<=0){found=true;break;}d.setDate(d.getDate()+1);}el.querySelector('.cd-date').textContent=found?new Intl.DateTimeFormat('fr-FR',{day:'numeric',month:'long',year:'numeric'}).format(d)+(unknown?' *':''):'Non calculable';if(unknown)el.querySelector('.cd-date').title='Estimation partielle : '+unknown+' étape(s) sans durée';const p=new Date();p.setHours(12,0,0,0);let remaining=personalLeft,personalFound=remaining<=0;const weekday=Math.max(0,Number(cfg.mid)||0)+Math.max(0,Number(cfg.eve)||0),sat=Math.max(0,Number(cfg.sat)||0),sun=Math.max(0,Number(cfg.sun)||0);if(weekday||sat||sun){for(let i=0;i<36500&&!personalFound;i++){remaining-=(p.getDay()===0?sun:p.getDay()===6?sat:weekday)/60;if(remaining<=1e-8){personalFound=true;break;}p.setDate(p.getDate()+1);}}const personal=el.querySelector('.cd-personal-date');personal.textContent=personalFound?new Intl.DateTimeFormat('fr-FR',{day:'numeric',month:'long',year:'numeric'}).format(p)+(unknown?' *':''):'Non calculable';if(unknown)personal.title='Estimation partielle : '+unknown+' étape(s) sans durée';});})();
        </script>
        <?php
    }
    static function defaults(): array {
        $groups=[
        'launch'=>['Valider les textes du livre','Terminer la mise en page','Demander des devis imprimeurs','Valider un exemplaire test','Recevoir les livres','Vérifier le site sur mobile','Préparer la communication du lancement'],
        'planning'=>['N°6 – Mise en couleur','N°6 – Ombres et finitions','Motard et plongeur – Mise en couleur'],
        'books'=>['N°1 – Première de couverture','N°2 – Quatrième de couverture','N°3 – Motif décoratif','N°4 – Maison des renards','N°5 – Papa se bloque le dos','N°6 – Célestin aide papa','N°7 – Maman au téléphone','N°8 – Papa allongé sur le canapé','N°9 – Maman ouvre la porte au docteur','N°10 – Le docteur ausculte papa','N°11 – Papa rassure Célestin','N°12 – Célestin n’est pas content','N°13 – Célestin monte le stand','N°14 – Célestin assis par terre','N°15 – Le docteur et son équipe','N°16 – Les parents regardent par la fenêtre','N°17 – Maman gère les bouquets','N°18 – Le stand vient d’ouvrir','N°19 – Le chien renifle le stand','N°20 – Les parents félicitent Célestin','N°21 – Célestin offre un bouquet','N°22 – Célestin et son muguet','N°23 – La famille Renard'],
        'audio'=>['Qui creuse dans le jardin ?','Un week-end plein de rebondissements','La mascotte de la classe','Réserve audio 1','Réserve audio 2','Réserve audio 3'],
        'gallery'=>['Noël – Retouches','Nouvel An – Retouches','Galette des rois – Retouches','Chandeleur – Retouches','Célestin et ses amis','Motard et plongeur'],
        'characters'=>['Célestin','Papa Renard','Maman Renard','Hugo','Juliette','Augustin'],
        'activities'=>['Coloriages','Cherche et trouve','Compte et relie'],
        'editorial'=>['Lancement du site et du livre','Publication audio mensuelle'],
        'ideas'=>['Livre spécial Noël','Collection hiver – trois histoires']];
        $out=[]; foreach($groups as $g=>$items) foreach($items as $i=>$name) $out[$g][]=['id'=>$g.'-'.$i,'name'=>$name,'done'=>$g==='books'&&$i===4,'date'=>'','minutes'=>0,'notes'=>$g==='books'&&$i===5?'Tracé noir terminé.':''];
        return $out;
    }
    static function data(): array { $d=get_option(self::OPTION,false); return is_array($d)?$d:self::defaults(); }
    static function tab(): string { $page=sanitize_key($_GET['page']??self::SLUG); $key=$page===self::SLUG?'dashboard':substr($page,strlen(self::SLUG)+1); return isset(self::TABS[$key])?$key:'dashboard'; }
    static function url($key): string {return admin_url('admin.php?page='.self::SLUG.($key==='dashboard'?'':'-'.$key));}
    static function save(): void {
        if(!current_user_can(self::CAP))wp_die('Accès refusé.');
        check_admin_referer('cel_org_save');
        if(wp_doing_ajax()&&($_POST['cel_settings_complete']??'')!=='1')wp_send_json_error(['message'=>'Données incomplètes. Aucun changement enregistré.'],400);
        $tab=sanitize_key($_POST['tab']??'');
        if(!isset(self::TABS[$tab])||in_array($tab,['dashboard','stats'],true))wp_die('Rubrique invalide.');
        $data=self::data(); $rows=$data[$tab]??[]; $input=wp_unslash($_POST['rows']??[]);
        foreach($rows as &$r){$v=$input[$r['id']]??null; if(!is_array($v))continue;
            $r['done']=!empty($v['done']);
            $r['name']=sanitize_text_field($v['name']??$r['name']);
            $date=sanitize_text_field($v['date']??''); $r['date']=preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)?$date:'';
            $r['minutes']=max(0,min(100000,(int)($v['minutes']??0)));
            $r['notes']=sanitize_textarea_field($v['notes']??'');
        }unset($r);
        $name=wp_doing_ajax()?'':sanitize_text_field(wp_unslash($_POST['new_task']??''));
        if($name!=='')$rows[]=['id'=>wp_generate_uuid4(),'name'=>$name,'done'=>false,'date'=>'','minutes'=>0,'notes'=>''];
        $data[$tab]=$rows; update_option(self::OPTION,$data,false);
        if(wp_doing_ajax())wp_send_json_success(['saved'=>true]);
        wp_safe_redirect(add_query_arg('saved','1',self::url($tab)));exit;
    }
    static function progress(array $rows): array {return [count(array_filter($rows,static fn($r)=>!empty($r['done']))),count($rows)];}
    static function render(): void {
        if(!current_user_can(self::CAP))return;
        $tab=self::tab();$data=self::data();
        echo '<div class="wrap cel-org"><style>.cel-org{max-width:1250px}.cel-org h1{color:#8e4a20;font-size:28px}.cel-org .org-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:16px;margin:20px 0}.cel-org .org-card{background:white;border:1px solid #e6ddd3;border-radius:12px;padding:20px}.cel-org .org-card h2{margin-top:0}.cel-org .org-number{font-size:30px;font-weight:700;color:#e98932;margin:14px 0}.cel-org .org-bar{height:9px;background:#eee6de;border-radius:8px;overflow:hidden}.cel-org .org-bar span{display:block;background:#e98932;height:100%}.cel-org .org-row{display:grid;grid-template-columns:30px minmax(180px,2fr) minmax(125px,1fr) 90px minmax(150px,2fr);gap:10px;align-items:center;padding:12px 0;border-bottom:1px solid #eee}.cel-org .org-row input:not([type=checkbox]),.cel-org textarea{width:100%;min-width:0}.cel-org .org-row textarea{min-height:44px}.cel-org .org-row.is-done{background:#f3f8f2}.cel-org .button-primary{background:#a85722;border-color:#a85722}.cel-org .org-add{display:flex;gap:12px;flex-wrap:wrap;margin:20px 0}.cel-org .org-add input{flex:1;min-width:160px}@media(max-width:782px){.cel-org .org-row{grid-template-columns:30px 1fr}.cel-org .org-row label{grid-column:2}.cel-org .org-head{display:none}}</style>';
        echo '<h1>'.esc_html(self::TABS[$tab]).'</h1><p>Mon atelier créatif · Célestin le renardeau</p>';
        if(isset($_GET['saved']))echo '<div class="notice notice-success is-dismissible"><p>Organisation enregistrée.</p></div>';
        if($tab==='dashboard'||$tab==='stats'){
            echo '<div class="org-grid">';
            if(class_exists('Celestin_Drafts')){
                $drafts=get_posts(['post_type'=>Celestin_Drafts::TYPE,'post_status'=>'private','numberposts'=>-1]);
                $ready=0;foreach($drafts as $draft){$meta=(array)get_post_meta($draft->ID,Celestin_Drafts::META,true);if(in_array(Celestin_Drafts::status($meta),['ready','published'],true))$ready++;}
                $total=count($drafts);$pct=$total?round(100*$ready/$total):0;
                echo '<section class="org-card"><h2><a href="'.esc_url(Celestin_Drafts::url()).'">Mes histoires</a></h2><div class="org-number">'.esc_html($ready.' / '.$total).'</div><div class="org-bar"><span style="width:'.esc_attr($pct).'%"></span></div><p>Histoires prêtes à publier ou publiées</p></section>';
            }
            foreach($data as $key=>$rows){if(!isset(self::TABS[$key]))continue;[$done,$total]=self::progress($rows);$pct=$total?round(100*$done/$total):0;
            echo '<section class="org-card"><h2><a href="'.esc_url(self::url($key)).'">'.esc_html(self::TABS[$key]).'</a></h2><div class="org-number">'.esc_html($done.' / '.$total).'</div><div class="org-bar"><span style="width:'.esc_attr($pct).'%"></span></div><p>'.esc_html($pct).'% terminé · '.esc_html(array_sum(array_column($rows,'minutes'))).' min enregistrées</p></section>';
            }echo '</div></div>';return;
        }
        $rows=$data[$tab]??[];[$done,$total]=self::progress($rows);
        echo '<div class="org-card"><h2>'.esc_html($done.' / '.$total).' tâches terminées</h2><div class="org-bar"><span style="width:'.esc_attr($total?round(100*$done/$total):0).'%"></span></div><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('cel_org_save');echo '<input type="hidden" name="action" value="cel_org_save"><input type="hidden" name="tab" value="'.esc_attr($tab).'"><div class="org-row org-head"><strong>✓</strong><strong>Tâche</strong><strong>Échéance</strong><strong>Minutes</strong><strong>Notes / étapes</strong></div>';
        foreach($rows as $r){$p='rows['.$r['id'].']';echo '<div class="org-row '.(!empty($r['done'])?'is-done':'').'"><input aria-label="Terminée" type="checkbox" name="'.esc_attr($p.'[done]').'" value="1" '.checked(!empty($r['done']),true,false).'><input aria-label="Tâche" type="text" name="'.esc_attr($p.'[name]').'" value="'.esc_attr($r['name']).'"><input aria-label="Échéance" type="date" name="'.esc_attr($p.'[date]').'" value="'.esc_attr($r['date']).'"><input aria-label="Minutes travaillées" type="number" min="0" name="'.esc_attr($p.'[minutes]').'" value="'.esc_attr($r['minutes']).'"><textarea aria-label="Notes" name="'.esc_attr($p.'[notes]').'">'.esc_textarea($r['notes']).'</textarea></div>';}
        echo '<div class="org-add"><input name="new_task" placeholder="Ajouter une nouvelle tâche" aria-label="Nouvelle tâche"><button class="button button-primary">Enregistrer les modifications</button></div></form></div></div>';
    }
}
Celestin_Organisation::init();
