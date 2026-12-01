<?php
if (!defined('ABSPATH')) exit;
final class Celestin_Organisation {
    const SLUG='cel-organisation';
    const CAP='manage_options';
    const OPTION='celestin_organisation_v1';
    const TABS=['dashboard'=>'Tableau de bord','planning'=>'Mon planning','characters'=>'Fiches personnages','activities'=>'Activités','editorial'=>'Calendrier éditorial','stats'=>'Mes statistiques','ideas'=>'Ma boîte à idées'];
    static function init(): void {
        add_action('admin_menu',[self::class,'menu'],90);
        add_action('admin_post_cel_org_save',[self::class,'save']);
    }
    static function menu(): void {
        add_menu_page('Mon atelier créatif','Mon atelier créatif',self::CAP,self::SLUG,[Celestin_Drafts::class,'render'],'dashicons-calendar-alt',3.5);
        // WordPress creates a parent duplicate when the first child has a distinct slug.
        // Keep the actual drafts page registered by Celestin_Drafts and remove only that duplicate.
        add_action('admin_menu',static function(){remove_submenu_page(self::SLUG,self::SLUG);},100);
        add_filter('parent_file',static function($parent){
            if(in_array($_GET['page']??'',[Celestin_Drafts::SLUG,Celestin_Drafts::ACTIVITY_SLUG,Celestin_Drafts::CHARACTER_SLUG],true))return self::SLUG;
            return $parent;
        });
        add_filter('submenu_file',static function($submenu,$parent){
            if($parent===self::SLUG){
                $page=sanitize_key($_GET['page']??'');
                if($page===Celestin_Drafts::CHARACTER_SLUG)return Celestin_Drafts::CHARACTER_SLUG;
                if($page===Celestin_Drafts::ACTIVITY_SLUG||!empty($_GET['focus_activity']))return Celestin_Drafts::ACTIVITY_SLUG;
                if(in_array($submenu,[Celestin_Drafts::CHARACTER_SLUG,Celestin_Drafts::ACTIVITY_SLUG],true)&&$page!==Celestin_Drafts::SLUG)return $submenu;
                return Celestin_Drafts::SLUG;
            }
            return $submenu;
        },10,2);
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
        $tab=sanitize_key($_POST['tab']??'');
        if(!isset(self::TABS[$tab])||in_array($tab,['dashboard','stats'],true))wp_die('Rubrique invalide.');
        $data=self::data(); $rows=$data[$tab]??[]; $input=wp_unslash($_POST['rows']??[]);
        foreach($rows as &$r){$v=$input[$r['id']]??[]; if(!is_array($v))continue;
            $r['done']=!empty($v['done']);
            $r['name']=sanitize_text_field($v['name']??$r['name']);
            $date=sanitize_text_field($v['date']??''); $r['date']=preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)?$date:'';
            $r['minutes']=max(0,min(100000,(int)($v['minutes']??0)));
            $r['notes']=sanitize_textarea_field($v['notes']??'');
        }unset($r);
        $name=sanitize_text_field(wp_unslash($_POST['new_task']??''));
        if($name!=='')$rows[]=['id'=>wp_generate_uuid4(),'name'=>$name,'done'=>false,'date'=>'','minutes'=>0,'notes'=>''];
        $data[$tab]=$rows; update_option(self::OPTION,$data,false);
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
