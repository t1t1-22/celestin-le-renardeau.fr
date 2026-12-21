<?php
/**
 * Plugin Name: Célestin Core
 * Description: Gestion des contenus de l'univers Célestin le renardeau.
 * Version: 0.4.86
 * Requires PHP: 8.0
 * Text Domain: celestin-core
 */
if (!defined('ABSPATH')) exit;

final class Celestin_Core {
    const TYPES = [
        'cel_coloriage' => ['Mes petites activités', 'Activité', 'dashicons-art', 'activites'],
        'cel_livre' => ['Les livres', 'Livre', 'dashicons-book', 'livres'],
        'cel_histoire' => ['Mini-histoires audio', 'Mini-histoire', 'dashicons-controls-volumeon', 'mini-histoires'],
        'cel_personnage' => ['Fiches personnages', 'Personnage', 'dashicons-groups', 'personnages'],
        'cel_lieu' => ['Lieux de Fleuriville', 'Lieu', 'dashicons-location', 'lieux'],
    ];

    static function init(): void {
        add_action('init', [__CLASS__, 'register']);
        // GD handles ordinary PNG/JPEG/WebP uploads without ImageMagick resource-policy failures.
        add_filter('wp_image_editors', static function ($editors) {
            if (!extension_loaded('gd')) return $editors;
            return array_values(array_unique(array_merge(['WP_Image_Editor_GD'], $editors)));
        });
        add_filter('image_memory_limit', static function ($limit) {
            return wp_convert_hr_to_bytes($limit) >= 512 * MB_IN_BYTES || $limit === '-1' ? $limit : '512M';
        });
        // Keep full resolution originals; avoid the extra large-image resize pass.
        add_filter('big_image_size_threshold', static function ($threshold, $imagesize, $file, $attachment_id) {
            return in_array(get_post_mime_type($attachment_id), ['image/png','image/jpeg','image/webp'], true) ? false : $threshold;
        }, 99, 4);
        // Keep the original artwork, but limit expensive synchronous thumbnail generation.
        // WordPress still generates the core sizes used by the media picker and public site.
        add_filter('intermediate_image_sizes_advanced', static function ($sizes, $metadata, $attachment_id) {
            if (!in_array(get_post_mime_type($attachment_id), ['image/png','image/jpeg','image/webp'], true)) return $sizes;
            return array_intersect_key($sizes, array_flip(['thumbnail','medium','medium_large','large']));
        }, 99, 3);
        // Record the actual failure in the container error log, without exposing it publicly.
        add_action('wp_ajax_upload-attachment', static function () {
            if (!current_user_can('upload_files')) return;
            $started = microtime(true);
            register_shutdown_function(static function () use ($started) {
                $error = error_get_last();
                $fatal = $error && in_array($error['type'], [E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR], true);
                error_log('[Celestin upload] HTTP '.http_response_code().' duration='.round(microtime(true)-$started,2).'s peak='.memory_get_peak_usage(true).($fatal?' fatal='.$error['message']:''));
            });
        }, 0);
        add_action('admin_head-edit.php', [__CLASS__, 'story_cards_style']);
        add_filter('manage_cel_histoire_posts_columns', [__CLASS__, 'story_columns']);
        add_filter('manage_cel_coloriage_posts_columns', [__CLASS__, 'activity_columns']);
        add_action('manage_cel_coloriage_posts_custom_column', [__CLASS__, 'activity_column'], 10, 2);
        add_action('manage_cel_histoire_posts_custom_column', [__CLASS__, 'story_column'], 10, 2);
        foreach(['cel_lieu','cel_personnage','cel_livre'] as $type){
            add_filter('manage_'.$type.'_posts_columns',[__CLASS__,'universe_columns']);
            add_action('manage_'.$type.'_posts_custom_column',[__CLASS__,'universe_column'],10,2);
        }
        add_filter('post_row_actions', [__CLASS__, 'story_actions'], 10, 2);
        add_action('admin_post_cel_duplicate_story', [__CLASS__, 'duplicate_story']);
        add_action('add_meta_boxes', [__CLASS__, 'meta_boxes']);
        add_action('save_post', [__CLASS__, 'save'], 10, 2);
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_menu', [__CLASS__, 'organize_menu'], 99);
        add_filter('custom_menu_order',[__CLASS__,'custom_menu_order']);
        add_filter('menu_order',[__CLASS__,'daily_menu_order']);
        add_action('admin_head',[__CLASS__,'sidebar_style']);
        add_action('admin_enqueue_scripts',[__CLASS__,'native_admin_style']);
        add_action('admin_footer',[__CLASS__,'sidebar_toggle']);
        add_action('admin_footer',[__CLASS__,'modern_admin_theme'],99);
        add_filter('parent_file',[__CLASS__,'universe_parent']);
        add_filter('submenu_file',[__CLASS__,'universe_submenu']);
        add_shortcode('celestin_nouveautes', [__CLASS__, 'news']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'styles']);
    }
    static function activity_columns($columns): array {
        return ['cb'=>$columns['cb']??'<input type="checkbox">','cel_story_cover'=>'Illustration','title'=>'Activité','cel_story_info'=>'Informations','date'=>'Date'];
    }
    static function activity_column($column,$id): void {
        if($column==='cel_story_cover'){self::story_column($column,$id);return;}
        if($column!=='cel_story_info')return;
        $type=Celestin_Fields::value($id,'type');
        if($type)echo '<span class="cel-list-tag">'.esc_html($type).'</span> ';
        foreach(['categorie','saison','age_lecture'] as $key){
            $value=Celestin_Fields::value($id,$key);
            if($value)echo '<span class="cel-list-tag">'.esc_html($value).'</span> ';
        }
        echo '<p>'.(Celestin_Fields::value($id,'pdf')?'✓ Fichier à imprimer':'Fichier à ajouter').'</p>';
        echo '<p>'.(get_post_meta($id,'_cel_section_image_modele_colore',true)?'✓ Modèle colorié':'Modèle colorié à ajouter').'</p>';
    }
    static function universe_columns($columns): array {
        $screen=get_current_screen();
        $type=$screen?$screen->post_type:'';
        $labels=['cel_lieu'=>'Lieu','cel_personnage'=>'Personnage','cel_livre'=>'Livre'];
        return ['cb'=>$columns['cb']??'<input type="checkbox">','cel_story_cover'=>'Illustration','title'=>$labels[$type]??'Titre','cel_story_info'=>'Informations','date'=>'Date'];
    }
    static function universe_column($column,$id): void {
        if($column==='cel_story_cover'){self::story_column($column,$id);return;}
        if($column!=='cel_story_info')return;
        $type=get_post_type($id);
        $fields=$type==='cel_livre'?['collection'=>'Collection','nombre_pages'=>'Pages','mois'=>'Sortie','saison'=>'Saison']:($type==='cel_personnage'?['espece'=>'Espèce','age'=>'Âge','role'=>'Rôle']:['adresse'=>'Emplacement']);
        foreach($fields as $key=>$label){
            $value=Celestin_Fields::value($id,$key);
            if($value!=='')echo '<p><strong>'.esc_html($label).' :</strong> '.esc_html($value).'</p>';
        }
        if($type==='cel_livre'){
            echo '<p>'.(Celestin_Fields::value($id,'pdf')?'✓ PDF du livre':'PDF à ajouter').'</p>';
            if(get_post_meta($id,'_cel_en_nouveaute',true)==='1')echo '<span class="cel-list-tag">Nouveauté</span>';
        }
        if($type==='cel_lieu'){
            $position=get_post_meta($id,'_cel_map_x',true)!==''&&get_post_meta($id,'_cel_map_y',true)!=='';
            echo '<p>'.($position?'✓ Position sur la carte':'Position à définir').'</p>';
        }
    }
    static function story_columns($columns): array {
        return ['cb'=>$columns['cb']??'<input type="checkbox">','cel_story_cover'=>'Illustration','title'=>'Mini-histoire','cel_story_info'=>'Informations','date'=>'Date'];
    }
    static function story_column($column,$id): void {
        if($column==='cel_story_cover'){echo '<div class="cel-list-cover">'.(has_post_thumbnail($id)?get_the_post_thumbnail($id,'medium_large',['loading'=>'lazy']):'<span>Illustration à venir</span>').'</div>';return;}
        if($column!=='cel_story_info')return;
        $terms=wp_get_post_terms($id,'cel_collection',['fields'=>'names']);
        if(!is_wp_error($terms))foreach($terms as $term)echo '<span class="cel-list-tag">'.esc_html($term).'</span> ';
        echo '<p>'.(Celestin_Fields::value($id,'audio')?'✓ Narration audio':'Narration à ajouter').'</p>';
        echo '<p>'.(Celestin_Fields::value($id,'resume_audio')?'✓ Résumé audio':'Résumé audio à ajouter').'</p>';
    }
    static function story_actions($actions,$post): array {
        if($post->post_type!=='cel_histoire')return $actions;
        if(current_user_can('edit_post',$post->ID)){
            $url=wp_nonce_url(admin_url('admin-post.php?action=cel_duplicate_story&post='.$post->ID),'cel_duplicate_story_'.$post->ID);
            $actions['cel_duplicate']='<a href="'.esc_url($url).'">Dupliquer</a>';
        }
        return $actions;
    }
    static function duplicate_story(): void {
        $id=absint($_GET['post']??0);$p=get_post($id);
        if(!$p||$p->post_type!=='cel_histoire'||!current_user_can('edit_post',$id)||!current_user_can(get_post_type_object('cel_histoire')->cap->create_posts))wp_die('Accès refusé.');
        check_admin_referer('cel_duplicate_story_'.$id);
        $copy=wp_insert_post(wp_slash(['post_type'=>'cel_histoire','post_status'=>'draft','post_title'=>$p->post_title.' (copie)','post_content'=>$p->post_content,'post_excerpt'=>$p->post_excerpt,'post_author'=>get_current_user_id()]),true);
        if(is_wp_error($copy)||!$copy)wp_die('Impossible de dupliquer la fiche.');
        foreach(get_post_meta($id) as $key=>$values){
            if(!str_starts_with($key,'_cel_f_')&&!str_starts_with($key,'_cel_section_image_')&&!in_array($key,['_thumbnail_id','_cel_relations','_cel_story_mp3'],true))continue;
            foreach($values as $value)add_post_meta($copy,$key,wp_slash(maybe_unserialize($value)));
        }
        foreach(get_object_taxonomies('cel_histoire') as $tax){
            $ids=wp_get_object_terms($id,$tax,['fields'=>'ids']);
            if(!is_wp_error($ids))wp_set_object_terms($copy,array_map('intval',$ids),$tax);
        }
        wp_safe_redirect(admin_url('post.php?post='.$copy.'&action=edit'));exit;
    }
    static function story_cards_style(): void {
        $screen=get_current_screen();if(!$screen||!in_array($screen->post_type,['cel_histoire','cel_coloriage','cel_lieu','cel_personnage','cel_livre'],true))return;
        echo '<style>
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) #wpbody-content .wrap{color:#633619}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table{display:block;background:transparent;border:0;box-shadow:none}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table thead,body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table tfoot{display:none}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table tbody{display:grid;grid-template-columns:repeat(auto-fill,minmax(235px,1fr));gap:20px;padding:16px 0}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table tbody tr{display:flex;flex-direction:column;position:relative;background:#fffdfa;border:1px solid #ead5bb;border-radius:15px;padding:14px;box-shadow:0 3px 12px #6336190c}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table tbody td,body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table tbody th{display:block;width:auto!important;padding:5px 0;border:0}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .check-column{position:absolute;top:20px;left:20px;z-index:2;padding:0}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .check-column input{margin:0}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .row-title{font-size:17px;color:#633619}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .row-actions{position:static;display:flex;flex-wrap:wrap;gap:5px;padding:8px 0}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .row-actions a{display:inline-block;border:1px solid #ead5bb;border-radius:6px;padding:4px 8px;color:#633619;text-decoration:none;background:#fff7eb}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .row-actions .cel_duplicate a{background:#e98932;color:#fff;border-color:#e98932}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .cel-list-cover{width:100%;aspect-ratio:1;object-fit:contain;background:#f6e0d3;border-radius:10px;margin-bottom:10px}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .cel-list-tag{display:inline-block;background:#f6e0d3;padding:3px 8px;border-radius:20px;margin:2px}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .column-cel_story_info p{margin:4px 0;font-size:12px}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .column-date{font-size:12px;color:#80532b}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .toggle-row{display:none}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) #wpbody-content .wrap h1.wp-heading-inline{font-size:26px;font-weight:700;color:#633619}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) #wpbody-content .wrap .page-title-action{background:#e98932;color:#fff;border:1px solid #e98932;border-radius:8px;padding:7px 13px;font-weight:600}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .tablenav .button,body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .search-box .button{border-color:#d6b18c;color:#87481e;background:#fff8ef;border-radius:7px}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .tablenav select{border-color:#d6c2ac;border-radius:7px;color:#633619;background-color:#fffdfa}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .subsubsub a{color:#a95b26}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table tbody{grid-template-columns:repeat(auto-fill,minmax(225px,270px));align-items:start}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table tbody tr{min-height:0;padding:12px;box-sizing:border-box}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table td.column-cel_story_cover{width:100%!important;max-width:100%;padding:0!important;flex:none;min-height:0}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .cel-list-cover{display:block;position:relative;width:100%!important;height:auto!important;aspect-ratio:1/1;max-height:246px;overflow:hidden;padding:0;margin:0 0 8px;box-sizing:border-box}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .cel-list-cover img{display:block;position:absolute;inset:0;width:100%!important;height:100%!important;max-height:100%!important;object-fit:contain;margin:0!important}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .row-title{font-size:17px;line-height:1.35;font-weight:700;color:#633619!important}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .row-actions{left:auto!important;position:static!important;visibility:visible!important;font-size:0;gap:5px}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .row-actions span{font-size:0}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .row-actions a,body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .row-actions button{display:inline-block;font-size:12px;line-height:1.4;padding:5px 8px;border:1px solid #ead5bb;border-radius:6px;background:#fff7eb;color:#633619;text-decoration:none}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .row-actions .cel_duplicate a{background:#e98932;color:#fff;border-color:#e98932}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .row-actions .trash a{color:#a63b32;background:#fff4ef}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .row-actions .inline{display:none}
        body:is(.post-type-cel_histoire,.post-type-cel_coloriage,.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .row-actions a:hover{border-color:#e98932}
        
        body:is(.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) #wpcontent{background:#eee5d7}
        body:is(.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) #screen-meta-links{display:none}
        body:is(.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .tablenav.bottom .bulkactions{display:none}
        body:is(.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table tbody tr.no-items{grid-column:1/-1}
        body:is(.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .row-actions .edit a{background:#e98932;color:#fff;border-color:#e98932}
        body:is(.post-type-cel_lieu,.post-type-cel_personnage,.post-type-cel_livre) .wp-list-table .check-column input{background:white}
        </style>';
    }
    static function register(): void {
        foreach (self::TYPES as $type => $config) {
            [$plural, $singular, $icon, $slug] = $config;
            register_post_type($type, [
                'labels' => [
                    'name' => $plural, 'singular_name' => $singular,
                    'add_new_item' => 'Ajouter : ' . $singular,
                    'edit_item' => 'Modifier : ' . $singular,
                    'all_items' => 'Tous les éléments',
                ],
                'public' => true, 'show_in_rest' => true,
                'menu_icon' => $icon, 'has_archive' => true,
                'rewrite' => ['slug' => $slug],
                'supports' => ['title', 'editor', 'thumbnail', 'excerpt', 'revisions'],
            ]);
        }
        foreach (['cel_coloriage', 'cel_histoire'] as $type) {
            register_taxonomy('cel_theme_' . $type, $type, [
                'labels' => ['name' => 'Catégories', 'singular_name' => 'Catégorie'],
                'hierarchical' => true, 'show_ui' => true, 'show_admin_column' => true,
                'show_in_rest' => true, 'rewrite' => false,
            ]);
            register_taxonomy('cel_tags_' . $type, $type, [
                'labels' => ['name' => 'Étiquettes', 'singular_name' => 'Étiquette'],
                'hierarchical' => false, 'show_ui' => true, 'show_admin_column' => true,
                'show_in_rest' => true, 'rewrite' => false,
            ]);
        }
        register_taxonomy('cel_collection', 'cel_livre', [
            'labels' => ['name' => 'Catégories', 'singular_name' => 'Catégorie'],
            'hierarchical' => true, 'show_ui' => true, 'show_in_rest' => true,
        ]);
        register_taxonomy('cel_book_tags', 'cel_livre', [
            'labels' => ['name' => 'Étiquettes', 'singular_name' => 'Étiquette'],
            'hierarchical' => false, 'show_ui' => true, 'show_in_rest' => true,
        ]);
    }
    static function meta_boxes(): void {
        foreach (array_keys(self::TYPES) as $type) {
        }
        // Champs détaillés regroupés dans le formulaire de fiche (Celestin_Fields).
    }
    static function news_box(WP_Post $post): void {
        wp_nonce_field('cel_core_save', 'cel_core_nonce');
        echo '<label><input type="checkbox" name="cel_en_nouveaute" value="1" ' .
          checked(get_post_meta($post->ID, '_cel_en_nouveaute', true), '1', false) .
          '> <strong>Afficher sur l’accueil dans « Les nouveautés »</strong></label>';
        echo '<p class="description">La fiche apparaîtra automatiquement avec son titre, son image mise en avant et son lien, dès sa publication. Décochez pour la retirer.</p>';
    }
    static function home_box(WP_Post $post): void {
        wp_nonce_field('cel_core_save', 'cel_core_nonce');
        echo '<label><input type="checkbox" name="cel_feature_home" value="1" ' .
            checked(get_post_meta($post->ID, '_cel_feature_home', true), '1', false) .
            '> <strong>Afficher cette fiche sur la page d’accueil</strong></label>';
        echo '<p class="description">Cette option alimente la rubrique correspondante : Livres, Mini-histoires, Personnages, Activités ou Fleuriville. Elle est indépendante des « Nouveautés ».</p>';
        echo '<p class="description">Tu peux sélectionner plusieurs fiches. La plus récemment publiée apparaît en premier.</p>';
    }
    static function file_field(WP_Post $post, string $meta_key, string $name, string $description): void {
        wp_nonce_field('cel_core_save', 'cel_core_nonce');
        echo '<p><label for="' . esc_attr($name) . '">' . esc_html($description) . '</label></p>';
        echo '<input class="widefat" type="url" name="' . esc_attr($name) . '" id="' . esc_attr($name) .
          '" value="' . esc_attr(get_post_meta($post->ID, $meta_key, true)) . '" placeholder="https://...">';
        echo '<p class="description">Importer le fichier dans Médias, puis coller son URL ici.</p>';
    }
    static function activity_box(WP_Post $post): void {
        self::file_field($post, '_cel_pdf_url', 'cel_pdf_url', 'PDF imprimable');
    }
    static function book_box(WP_Post $post): void {
        self::file_field($post, '_cel_book_pdf', 'cel_book_pdf', 'PDF complet du livre carré');
    }
    static function audio_box(WP_Post $post): void {
        self::file_field($post, '_cel_story_mp3', 'cel_story_mp3', 'Narration MP3 (une illustration principale)');
    }
    static function save(int $id, WP_Post $post): void {
        if (!isset(self::TYPES[$post->post_type])) return;
        if (!isset($_POST['cel_core_nonce']) ||
          !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['cel_core_nonce'])), 'cel_core_save')) return;
        if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($id)) return;
        if (!current_user_can('edit_post', $id)) return;
        $fields = ['cel_pdf_url' => '_cel_pdf_url', 'cel_book_pdf' => '_cel_book_pdf', 'cel_story_mp3' => '_cel_story_mp3'];
        foreach ($fields as $field => $key) {
            if (isset($_POST[$field])) update_post_meta($id, $key, esc_url_raw(wp_unslash($_POST[$field])));
        }
    }
    static function menu(): void {
        $hook=add_menu_page('Célestin Core', 'Tableau de bord', 'manage_options',
          'celestin-core', [__CLASS__, 'dashboard'], 'dashicons-admin-home', 2);
        if($hook)add_action('load-'.$hook,static function(){wp_safe_redirect(admin_url('admin.php?page=cel-organisation-drafts'));exit;});
    }
    static function organize_menu(): void {
        Celestin_Social_Studio::menu();
        add_menu_page('Gestion du site','Gestion du site','manage_options','cel-site-appearance',[__CLASS__,'appearance_dashboard'],'dashicons-art',5);
        add_submenu_page('cel-site-appearance','Page d’accueil','Page d’accueil','manage_options','celestin-design',['Celestin_Home','settings']);
        add_submenu_page('cel-site-appearance','Navigation','Navigation','edit_theme_options','nav-menus.php');
        if(class_exists('Celestin_Audio_Studio'))add_submenu_page('cel-site-appearance','Bibliothèque audio','Bibliothèque audio','manage_options','cel-audio',['Celestin_Audio_Studio','library_page']);
        foreach(['celestin-design','cel-town','celestin-news'] as $slug)remove_submenu_page('celestin-core',$slug);

        $universeLabel='Les contenus publiés';
        $universeHook=add_menu_page($universeLabel,$universeLabel,'edit_posts','cel-universe',[__CLASS__,'universe_dashboard'],'dashicons-book-alt',3);
        if(current_user_can('manage_options')&&$universeHook)add_action('load-'.$universeHook,static function(){wp_safe_redirect(admin_url('admin.php?page=cel-organisation-drafts'));exit;});
        foreach(['cel_livre','cel_histoire','cel_coloriage','cel_personnage','cel_lieu'] as $type){
            $object=get_post_type_object($type);
            if(!$object)continue;
            if($type==='cel_lieu'){
                add_submenu_page('cel-universe','Fleuriville','Fleuriville','manage_options','cel-town',['Celestin_Town','settings']);
                add_submenu_page('cel-universe','Lieux de Fleuriville','↳ Les lieux',$object->cap->edit_posts,'edit.php?post_type='.$type);
            }elseif($type!=='cel_personnage'&&(!current_user_can('manage_options')||!in_array($type,['cel_histoire','cel_coloriage'],true)))add_submenu_page('cel-universe',self::TYPES[$type][0],self::TYPES[$type][0],$object->cap->edit_posts,'edit.php?post_type='.$type);
            remove_menu_page('edit.php?post_type='.$type);
        }
        add_menu_page('Catégories et classement','Catégories et classement','manage_categories','cel-classification',[__CLASS__,'classification_dashboard'],'dashicons-tag',4);
        foreach(Celestin_Library::TAX as $key=>$taxonomy){
            $object=get_taxonomy($taxonomy);
            if(!$object)continue;
            add_submenu_page('cel-classification',Celestin_Library::LABELS[$key],Celestin_Library::LABELS[$key],$object->cap->manage_terms,'edit-tags.php?taxonomy='.$taxonomy.'&post_type=cel_livre');
        }
    }
    static function appearance_dashboard(): void {
        if(!current_user_can('manage_options'))return;
        echo '<div class="wrap"><h1 style="color:#633619;font-weight:800">Apparence du site</h1><p>Personnalise la présentation du site et les contenus mis en avant.</p><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:18px;max-width:1000px;margin-top:24px">';
        foreach(['celestin-design'=>['Apparence de la page d’accueil','Identité, accueil, contenus mis en avant et nouveautés']] as $slug=>$item){
            echo '<section style="background:#fffdfa;border:1px solid #ead5bb;border-radius:16px;padding:22px;color:#633619"><h2>'.esc_html($item[0]).'</h2><p>'.esc_html($item[1]).'</p><a class="button" href="'.esc_url(admin_url('admin.php?page='.$slug)).'">Gérer</a></section>';
        }
        echo '</div></div>';
    }
    static function custom_menu_order($enabled){return true;}
    static function daily_menu_order($order){
        if(!is_array($order))return $order;
        $daily=['celestin-core','cel-organisation','cel-review-app','cel-site-appearance','cel-social','cel-classification','upload.php','edit.php?post_type=page'];
        $first=array_values(array_intersect($daily,$order));
        $rest=array_values(array_diff($order,$first));
        $rest=array_values(array_filter($rest,static fn($slug)=>$slug!=='separator1'));
        if(in_array('separator1',$order,true))$first[]='separator1';
        return array_merge($first,$rest);
    }
    static function native_admin_style($hook): void {
        $screen=get_current_screen();
        $pages=$hook==='edit.php'&&($screen->post_type??'')==='page';
        $classification=in_array($hook,['edit-tags.php','term.php'],true)&&in_array($screen->taxonomy??'',array_values(Celestin_Library::TAX),true);
        if(!$pages&&!$classification&&!in_array($hook,['upload.php','media-new.php','nav-menus.php'],true))return;
        if($pages||$classification)add_filter('admin_body_class',static function($classes)use($pages){return $classes.($pages?' cel-native-pages':' cel-native-classification');});
        wp_enqueue_style('celestin-native-admin',plugins_url('assets/admin.css',__FILE__),[],(string)filemtime(__DIR__.'/assets/admin.css'));
    }
    static function sidebar_style(): void {
        echo '<style>
        body.wp-admin,#wpwrap,#wpcontent,#wpbody,#wpbody-content{background-color:#eee5d7}
        #adminmenuback,#adminmenuwrap,#adminmenu{background:#e8dbc8!important}
        #screen-meta-links{display:none!important}
        #screen-meta{margin-top:0}
        #wpadminbar{background:transparent!important;border:0!important;box-shadow:none!important;pointer-events:none}
        #wpadminbar #wp-admin-bar-root-default>li{display:none!important}
        #wpadminbar #wp-admin-bar-top-secondary>li:not(#wp-admin-bar-my-account){display:none!important}
        #wpadminbar #wp-admin-bar-my-account,#wpadminbar #wp-admin-bar-my-account .ab-sub-wrapper{pointer-events:auto}
        #wpadminbar #wp-admin-bar-my-account>.ab-item{background:#fbf8f2!important;border-radius:0 0 0 8px;padding:0 12px}
        @media(max-width:782px){#wpadminbar #wp-admin-bar-root-default>#wp-admin-bar-menu-toggle{display:block!important;pointer-events:auto}#wpadminbar #wp-admin-bar-menu-toggle>.ab-item{background:#fbf8f2!important}}
        
        #wpadminbar .ab-item,#wpadminbar a.ab-item,#wpadminbar .ab-label,#wpadminbar #wp-admin-bar-my-account .display-name{color:#765d45!important;text-shadow:none!important}
        #wpadminbar .ab-icon:before,#wpadminbar .ab-item:before,#wpadminbar .ab-item .ab-icon:before{color:#ae7948!important}
        #wpadminbar:not(.mobile) .ab-top-menu>li:hover>.ab-item,#wpadminbar:not(.mobile) .ab-top-menu>li>.ab-item:focus,#wpadminbar .ab-top-menu>li.hover>.ab-item,#wpadminbar .ab-top-menu>li.menupop.hover>.ab-item{background:#edddc5!important;color:#754522!important}
        #wpadminbar .ab-sub-wrapper,#wpadminbar .ab-submenu,#wpadminbar .ab-sub-secondary,#wpadminbar .quicklinks .menupop ul.ab-sub-secondary{background:#fbf8f2!important;box-shadow:none}
        #wpadminbar .ab-sub-wrapper{border:1px solid #e4dacb;border-radius:0 0 7px 7px;box-shadow:0 4px 12px #75452212}
        #wpadminbar .ab-submenu .ab-item:hover,#wpadminbar .ab-submenu .ab-item:focus{background:#f1e7d8!important;color:#754522!important}
        #wpadminbar #adminbarsearch:before{color:#ae7948!important}
        #wpadminbar #adminbarsearch .adminbar-input:focus{background:#fff!important;color:#754522!important;border-color:#e4dacb!important}
        #wpadminbar #wp-admin-bar-my-account .avatar{border:1px solid #e4dacb;border-radius:50%}
        #wpadminbar .ab-top-menu>li>.ab-item{font-weight:500}

        #adminmenuback{border-right:1px solid #dfd1bd;box-shadow:4px 0 14px rgba(89,65,41,.13)}
        #adminmenu{margin-top:12px}
        #adminmenu>li{background:transparent!important}
        #adminmenu a,#adminmenu .wp-menu-name{color:#765d45!important}
        #adminmenu .wp-menu-image:before{color:#ae7948!important}
        #adminmenu>li>a{background:transparent!important;box-shadow:none!important;border-radius:7px}
        #adminmenu>li>a:hover,#adminmenu>li>a:focus,#adminmenu .wp-submenu a:hover,#adminmenu .wp-submenu a:focus{background:#f1e7d8!important;color:#754522!important}
        #adminmenu .wp-submenu{background:#e8dbc8!important;box-shadow:none!important}
        #adminmenu .wp-submenu a{color:#776b5e!important;font-size:12px;line-height:1.35}
        #adminmenu .cel-site-classification-toggle{display:flex;align-items:center;gap:6px;width:100%;border:0;background:transparent;color:#776b5e;text-align:left;padding:6px 6px 6px 12px;font-size:12px;cursor:pointer;line-height:1.35}
        #adminmenu .cel-site-classification-toggle:hover{background:#f1e7d8;border-radius:6px}
        #adminmenu .cel-site-classification-toggle>span:nth-child(2){flex:1}
        #adminmenu .cel-site-classification-arrow{font-size:11px;width:11px;height:11px}
        #adminmenu .cel-site-classification-toggle[aria-expanded=false] .cel-site-classification-arrow{transform:rotate(-90deg)}
        #adminmenu .cel-site-classification-list{padding-left:12px!important;margin:0!important}
        #adminmenu .cel-site-classification-list[hidden]{display:none!important}
        #adminmenu .cel-site-classification-list li a{font-size:11px!important}

        /* Keep the native Media and Pages shortcuts in the sidebar, without a flyout over the workspace. */
        body:not(.folded) #adminmenu :is(#menu-media,#menu-pages)>a{margin:2px 6px}
        @media(min-width:961px){
        body:not(.folded) #adminmenu :is(#menu-media,#menu-pages)>.wp-submenu{display:none!important;visibility:hidden!important}
        }
        @media(max-width:960px){body:not(.folded):not(.auto-fold) #adminmenu :is(#menu-media,#menu-pages)>.wp-submenu{display:none!important;visibility:hidden!important}}

        #adminmenu li.current>a,#adminmenu .wp-submenu li.current>a,#adminmenu>li.wp-has-current-submenu:not(.cel-nav-group)>a{background:#edddc5!important;color:#754522!important;font-weight:600;box-shadow:inset 3px 0 #c78c50!important;border:0!important;border-radius:6px}
        #adminmenu>li>a:after,#adminmenu .wp-menu-arrow{display:none!important}
        /* Remove the native WordPress current-item pointer, keeping our own chevrons. */
        #adminmenu li.wp-has-current-submenu:after,#adminmenu li.current:after,#adminmenu li.wp-has-current-submenu>a:after,#adminmenu li.current>a:after,#adminmenu li.opensub:after,#adminmenu li.opensub>a:after,#adminmenu .wp-menu-arrow:before,#adminmenu .wp-menu-arrow:after{display:none!important;content:none!important;border:0!important}
        #adminmenu .cel-nav-chevron,#adminmenu .cel-site-classification-arrow{background:transparent!important;box-shadow:none!important}

        #adminmenu li.wp-menu-separator{display:none!important;height:0!important;margin:0!important;padding:0!important;border:0!important}
        #adminmenu #collapse-button,#adminmenu #collapse-button .collapse-button-icon:after{color:#92795f!important}
        #adminmenu #toplevel_page_celestin-core{display:none!important}
        #adminmenu #toplevel_page_cel-universe{display:none!important}
        #adminmenu .cel-sidebar-brand{display:block;margin:0 6px 8px;padding:8px 10px 12px;border-bottom:1px solid #e7ddcf}
        #adminmenu .cel-sidebar-brand img{display:block;width:100%;height:auto;max-height:80px;object-fit:contain}
        #adminmenu .cel-sidebar-brand{position:relative;padding-top:22px}
        #adminmenu .cel-sidebar-brand .cel-brand-toggle{position:absolute;top:2px;right:5px;border:0;background:transparent;color:#9b8064;cursor:pointer;width:24px;height:24px;display:grid;place-items:center;padding:0;border-radius:4px}
        #adminmenu .cel-sidebar-brand .cel-brand-toggle:hover,#adminmenu .cel-sidebar-brand .cel-brand-toggle:focus-visible{background:#eee3d4;color:#75421f}
        #adminmenu .cel-sidebar-brand.cel-brand-hidden{padding:0 6px 3px;min-height:25px;margin-bottom:3px}
        #adminmenu .cel-sidebar-brand.cel-brand-hidden>a{display:none!important}
        #adminmenu .cel-sidebar-brand.cel-brand-hidden .cel-brand-toggle{position:static;margin-left:auto}

        #adminmenu .cel-sidebar-brand a{display:block;text-align:center;padding:0!important;background:transparent!important;color:#805a38!important;font-weight:700}
        #adminmenu .cel-sidebar-brand a.cel-sidebar-visit{display:flex;align-items:center;justify-content:center;gap:6px;margin:9px auto 0;padding:6px 10px!important;border:1px solid #e6d8c6;border-radius:6px;background:#f3e8d8!important;color:#805a38!important;font-size:12px;line-height:1.35;font-weight:500;max-width:145px}
        #adminmenu .cel-sidebar-brand a.cel-sidebar-visit:hover,#adminmenu .cel-sidebar-brand a.cel-sidebar-visit:focus{background:#edddc5!important;color:#754522!important}
        #adminmenu .cel-sidebar-visit .dashicons{font-size:14px;width:14px;height:14px;line-height:1}
        body.folded #adminmenu .cel-sidebar-brand{display:none!important}
        @media(max-width:960px){body.auto-fold #adminmenu .cel-sidebar-brand{display:none!important}}
        @media(min-width:783px){
        body:not(.folded) #adminmenu #toplevel_page_celestin-core,body:not(.folded) #adminmenu .cel-nav-group{margin:2px 6px}
        body:not(.folded) #adminmenu .cel-nav-group .wp-submenu{position:static!important;left:auto!important;top:auto!important;width:auto!important;min-width:0!important;visibility:visible!important;display:block!important;background:transparent!important;box-shadow:none!important;padding:2px 0 5px}
        body:not(.folded) #adminmenu .cel-nav-group.cel-nav-closed .wp-submenu{display:none!important}
        body:not(.folded) #adminmenu .cel-nav-group .wp-submenu-head,body:not(.folded) #adminmenu #toplevel_page_cel-classification .wp-first-item,body:not(.folded) #adminmenu #toplevel_page_cel-site-appearance .wp-first-item{display:none!important}
        body:not(.folded) #adminmenu .cel-nav-group>a .wp-menu-name{color:#805a38!important;font-weight:600}
        body:not(.folded) #adminmenu .cel-nav-group>a{background:transparent!important;box-shadow:none!important}
        body:not(.folded) #adminmenu .cel-nav-group .wp-submenu a{margin:2px 0;border-radius:6px}
        }
        @media(min-width:961px){body:not(.folded) #adminmenuback,body:not(.folded) #adminmenuwrap,body:not(.folded) #adminmenu{width:218px}body:not(.folded) #wpcontent,body:not(.folded) #wpfooter{margin-left:218px}body:not(.folded) #adminmenu .wp-submenu{left:218px}}
        </style>';
    }
    static function sidebar_toggle(): void {
        ?>
        <style>
        #adminmenu #cel-wp-section-toggle{display:block;height:auto;border-top:1px solid #e7ddcf;margin:12px 10px 4px;padding:0}
        #adminmenu #cel-wp-section-toggle button{display:flex;align-items:center;justify-content:space-between;width:100%;border:0;background:transparent;color:#92795f;padding:10px 2px;text-align:left;font-size:11px;font-weight:700;letter-spacing:.06em;cursor:pointer}
        #adminmenu #cel-wp-section-toggle button:focus-visible{outline:2px solid #e98932}
        #adminmenu #cel-wp-section-toggle .dashicons{transition:transform .18s}
        #adminmenu #cel-wp-section-toggle button[aria-expanded="true"] .dashicons{transform:rotate(180deg)}
        #adminmenu.cel-wp-collapsed>li.cel-wp-technical{display:none!important}
        html body.wp-admin.folded #adminmenu>li.cel-wp-technical{display:none!important}
        html body.wp-admin.folded #adminmenu #cel-wp-section-toggle{display:block!important;margin:8px 0!important;padding:0!important}
        html body.wp-admin.folded #adminmenu #cel-wp-section-toggle button{justify-content:center;padding:8px 0!important}
        html body.wp-admin.folded #adminmenu .cel-admin-settings-label{display:none!important}
        html body.wp-admin.folded #adminmenu .cel-nav-group .wp-submenu .cel-nav-subicon{display:inline-block!important;width:16px;height:16px;font-size:16px;flex:0 0 16px}
        html body.wp-admin.folded #adminmenu .cel-nav-group .wp-submenu a{display:flex;align-items:center;gap:7px}
        html body.wp-admin.folded #adminmenu .cel-nav-group .wp-menu-image{width:36px}
        @media(min-width:783px) and (max-width:960px){html body.wp-admin.auto-fold #adminmenu>li.cel-wp-technical{display:none!important}html body.wp-admin.auto-fold #adminmenu .cel-admin-settings-label{display:none!important}html body.wp-admin.auto-fold #adminmenu #cel-wp-section-toggle button{justify-content:center}}

        #adminmenu #cel-wp-section-toggle:after{content:none!important}
        @media(min-width:783px){
        body:not(.folded) #adminmenu .cel-nav-group{margin:4px 5px 8px;border-bottom:1px solid #e7ddcf;padding-bottom:5px}
        body:not(.folded) #adminmenu .cel-nav-group>a{display:flex;align-items:center;min-height:35px;padding:0 3px}
        body:not(.folded) #adminmenu .cel-nav-group>a .wp-menu-image{flex:0 0 29px;width:29px}
        body:not(.folded) #adminmenu .cel-nav-group>a .wp-menu-name{flex:1;min-width:0;padding:7px 2px;font-size:12px;line-height:1.35}
        body:not(.folded) #adminmenu .cel-nav-group .cel-nav-chevron{flex:0 0 12px;width:12px;height:12px;font-size:12px;color:#a48c73;margin-right:3px;transition:transform .15s}
        body:not(.folded) #adminmenu .cel-nav-group.cel-nav-closed .cel-nav-chevron{transform:rotate(-90deg)}
        body:not(.folded) #adminmenu .cel-nav-group.cel-nav-closed .wp-submenu{display:none!important}
        body:not(.folded) #adminmenu .cel-nav-group .wp-submenu{background:transparent!important;padding:2px 0 3px}
        body:not(.folded) #adminmenu .cel-nav-group .wp-submenu a{display:flex;align-items:center;gap:6px;padding:6px 6px 6px 12px!important;font-size:12px;line-height:1.35;margin:2px 1px}
        body:not(.folded) #adminmenu .cel-nav-subicon{flex:0 0 15px;font-size:15px;width:15px;height:15px;color:#a6927d}
        body:not(.folded) #adminmenu .cel-nav-group li.current .cel-nav-subicon{color:#a85722}
        }
        body.folded #adminmenu .cel-nav-chevron,body.folded #adminmenu .cel-nav-subicon{display:none}
        @media(max-width:782px){#adminmenu .cel-nav-chevron{display:none}}
        @media(max-width:782px){#adminmenu #cel-wp-section-toggle button{padding:12px 2px}}
        </style>
        <script>
        (()=>{const menu=document.getElementById("adminmenu");if(!menu)return;
        const brand=document.createElement("li");brand.className="cel-sidebar-brand";const brandLink=document.createElement("a");brandLink.href=<?php echo wp_json_encode(home_url('/'),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;brandLink.target="_blank";brandLink.rel="noopener noreferrer";brandLink.title="Voir le site";brandLink.setAttribute("aria-label","Voir le site Célestin le renardeau");const logo=<?php echo wp_json_encode(Celestin_Home::image('logo','full')?:get_site_icon_url(192),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;if(logo){const img=document.createElement("img");img.src=logo;img.alt="Célestin le renardeau";brandLink.append(img);}else brandLink.textContent="Célestin";brand.append(brandLink);const brandToggle=document.createElement("button");brandToggle.type="button";brandToggle.className="cel-brand-toggle";const brandIcon=document.createElement("span");brandIcon.setAttribute("aria-hidden","true");brandToggle.append(brandIcon);brand.append(brandToggle);let brandHidden=false;try{brandHidden=localStorage.getItem("cel-sidebar-brand-hidden")==="1";}catch(e){}function renderBrand(){brand.classList.toggle("cel-brand-hidden",brandHidden);brandIcon.className="dashicons "+(brandHidden?"dashicons-visibility":"dashicons-hidden");const label=brandHidden?"Afficher le logo":"Masquer le logo";brandToggle.title=label;brandToggle.setAttribute("aria-label",label);brandToggle.setAttribute("aria-expanded",String(!brandHidden));}brandToggle.addEventListener("click",()=>{brandHidden=!brandHidden;renderBrand();try{localStorage.setItem("cel-sidebar-brand-hidden",brandHidden?"1":"0");}catch(e){}});renderBrand();const dashboard=menu.querySelector("#toplevel_page_celestin-core");if(dashboard)menu.insertBefore(brand,dashboard);
        const daily=new Set(["toplevel_page_celestin-core","toplevel_page_cel-organisation","toplevel_page_cel-review-app","toplevel_page_cel-classification","toplevel_page_cel-site-appearance","toplevel_page_cel-social","menu-media","menu-pages"]);
        const groups=["cel-organisation","cel-review-app","cel-site-appearance","cel-classification","cel-social"];
        const icons={"cel-review-app":"dashicons-admin-users","cel-review-install":"dashicons-smartphone","cel-review-notifications":"dashicons-bell","cel-review-tasks":"dashicons-clipboard","cel-social":"dashicons-dashboard","cel-social-planning":"dashicons-calendar-alt","cel-social-publications":"dashicons-edit","cel-social-reels":"dashicons-video-alt3","cel-social-music":"dashicons-format-audio","cel-social-hashtags":"dashicons-tag","cel-social-ads":"dashicons-megaphone","cel-social-stats":"dashicons-chart-bar","cel-social-settings":"dashicons-admin-links","cel-audio":"dashicons-playlist-audio","cel-organisation":"dashicons-screenoptions","cel-organisation-drafts":"dashicons-book-alt","cel-organisation-activities":"dashicons-art","cel-organisation-characters":"dashicons-groups","celestin-design":"dashicons-admin-home","nav-menus.php":"dashicons-menu","cel_book_season":"dashicons-palmtree","cel_book_month":"dashicons-calendar-alt","cel_book_event":"dashicons-tickets-alt","cel_collection":"dashicons-tag","cel_book_collection":"dashicons-portfolio","cel_book_age":"dashicons-groups"};
        groups.forEach(id=>{const group=document.getElementById("toplevel_page_"+id),link=group?.querySelector(":scope>a"),sub=group?.querySelector(".wp-submenu");if(!link||!sub)return;group.classList.add("cel-nav-group");const key="cel-nav-light-open-"+id;let open=id!=="cel-classification"&&id!=="cel-social"&&id!=="cel-review-app";try{const saved=localStorage.getItem(key);if(saved!==null)open=saved==="1";}catch(e){}if(sub.querySelector("li.current")||(id==="cel-site-appearance"&&["menu-media","menu-pages","toplevel_page_cel-classification"].some(key=>{const el=document.getElementById(key);return el?.classList.contains("current")||el?.classList.contains("wp-has-current-submenu");})))open=true;const arrow=document.createElement("span");arrow.className="dashicons dashicons-arrow-down-alt2 cel-nav-chevron";arrow.setAttribute("aria-hidden","true");link.append(arrow);function render(){group.classList.toggle("cel-nav-closed",!open);link.setAttribute("aria-expanded",String(open));}link.addEventListener("click",e=>{if(document.body.classList.contains("folded")||window.innerWidth<=782)return;e.preventDefault();e.stopImmediatePropagation();open=!open;render();try{localStorage.setItem(key,open?"1":"0")}catch(e){}},true);sub.querySelectorAll("li a").forEach(a=>{const url=new URL(a.href,location.href),key=url.searchParams.get("page")||url.searchParams.get("taxonomy")||url.pathname.split("/").pop(),icon=icons[key];if(icon){const span=document.createElement("span");span.className="dashicons "+icon+" cel-nav-subicon";span.setAttribute("aria-hidden","true");a.prepend(span);}});render();});
        const siteGroup=document.getElementById("toplevel_page_cel-site-appearance"),siteSub=siteGroup?.querySelector(".wp-submenu");
        if(siteSub){
         for(const [id,label,icon] of [["menu-media","Médiathèque","dashicons-admin-media"],["menu-pages","Pages","dashicons-admin-page"]]){
          const original=document.getElementById(id),source=original?.querySelector(":scope>a");if(!source)continue;
          const item=document.createElement("li"),a=document.createElement("a"),symbol=document.createElement("span");a.href=source.href;symbol.className="dashicons "+icon+" cel-nav-subicon";symbol.setAttribute("aria-hidden","true");a.append(symbol,document.createTextNode(label));item.append(a);siteSub.append(item);
          if(original.classList.contains("current")||original.classList.contains("wp-has-current-submenu")){item.classList.add("current");a.setAttribute("aria-current","page");siteGroup.classList.remove("cel-nav-closed");siteGroup.querySelector(":scope>a")?.setAttribute("aria-expanded","true");}
          original.hidden=true;original.style.setProperty("display","none","important");
         }
         const classification=document.getElementById("toplevel_page_cel-classification"),classSub=classification?.querySelector(".wp-submenu");
         if(classSub){
          const item=document.createElement("li");item.className="cel-site-classification";const button=document.createElement("button");button.type="button";button.className="cel-site-classification-toggle";button.innerHTML='<span class="dashicons dashicons-tag cel-nav-subicon" aria-hidden="true"></span><span>Catégories et classement</span><span class="dashicons dashicons-arrow-down-alt2 cel-site-classification-arrow" aria-hidden="true"></span>';const nested=document.createElement("ul");nested.className="cel-site-classification-list";
          classSub.querySelectorAll(":scope>li:not(.wp-submenu-head):not(.wp-first-item)").forEach(li=>nested.append(li.cloneNode(true)));
          let open=!!nested.querySelector("li.current");function renderClass(){nested.hidden=!open;button.setAttribute("aria-expanded",String(open));}button.addEventListener("click",()=>{open=!open;renderClass();});item.append(button,nested);siteSub.append(item);renderClass();
          if(open){siteGroup.classList.remove("cel-nav-closed");siteGroup.querySelector(":scope>a")?.setAttribute("aria-expanded","true");}
          classification.hidden=true;classification.style.setProperty("display","none","important");
         }
        }
        const nodes=Array.from(menu.children);const technical=nodes.filter(li=>li.tagName==="LI"&&!li.classList.contains("cel-sidebar-brand")&&li.id!=="toplevel_page_cel-universe"&&!daily.has(li.id)&&!li.classList.contains("wp-menu-separator")&&li.id!=="collapse-menu");
        if(!technical.length)return;
        const first=technical[0];const prior=first.previousElementSibling;
        const section=document.createElement("li");section.id="cel-wp-section-toggle";section.innerHTML='<button type="button" aria-expanded="false"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><span class="cel-admin-settings-label">Réglages admin</span></button>';
        if(prior&&prior.classList.contains("wp-menu-separator"))prior.replaceWith(section);else menu.insertBefore(section,first);
        technical.forEach(li=>li.classList.add("cel-wp-technical"));
        let expanded=false;try{expanded=localStorage.getItem("cel-wp-expanded")==="1"}catch(e){}
        expanded=false;
        const collapse=menu.querySelector("#collapse-menu");if(collapse){menu.insertBefore(section,collapse);technical.forEach(li=>menu.insertBefore(li,collapse));}

        const button=section.querySelector("button");
        function render(){menu.classList.toggle("cel-wp-collapsed",!expanded);button.setAttribute("aria-expanded",String(expanded));}
        button.title="Réglages admin";button.setAttribute("aria-label","Réglages admin");button.addEventListener("click",()=>{if(document.body.classList.contains("folded")){document.getElementById("collapse-button")?.click();expanded=true;}else if(document.body.classList.contains("auto-fold")&&window.innerWidth>782&&window.innerWidth<=960){document.getElementById("collapse-button")?.click();expanded=true;}else expanded=!expanded;render();try{localStorage.setItem("cel-wp-expanded",expanded?"1":"0")}catch(e){}});
        render();})();
        </script>
        <?php
    }

    static function modern_admin_theme(): void {
        if(!current_user_can('manage_options'))return;
        ?>
        <style>
        body.wp-admin{--cel-brown:#713b24;--cel-orange:#d87936;--cel-cream:#f5ece0;--cel-ink:#493126;--cel-border:#e6d5c3;--cel-muted:#987b63}
        body.wp-admin,#wpwrap,#wpcontent,#wpbody,#wpbody-content{background-color:#fff!important}
        #adminmenuback,#adminmenuwrap,#adminmenu,#adminmenu .wp-submenu{background:var(--cel-brown)!important}
        #adminmenuback{border-right:0;box-shadow:5px 0 16px #47210c25}
        #adminmenu a,#adminmenu .wp-menu-name,#adminmenu .wp-submenu a,#adminmenu .wp-menu-image:before,#adminmenu .cel-nav-subicon,#adminmenu .cel-site-classification-toggle,#adminmenu .cel-nav-chevron,#adminmenu .cel-site-classification-arrow,#adminmenu #collapse-button,#adminmenu #collapse-button .collapse-button-icon:after{color:#fff3e5!important}
        #adminmenu .cel-nav-group>a .wp-menu-name,#adminmenu #cel-wp-section-toggle button{color:#eacbb3!important}
        #adminmenu .cel-nav-group>a .wp-menu-name{text-transform:uppercase;letter-spacing:.055em;font-size:11px!important}
        #adminmenu .cel-nav-group>a .wp-menu-image{opacity:.8}
        body:not(.folded) #adminmenu .cel-nav-group>a .wp-menu-name{color:#f5ddc8!important;opacity:1;font-weight:650}
        body:not(.folded) #adminmenu .cel-nav-group>a:hover .wp-menu-name,body:not(.folded) #adminmenu .cel-nav-group>a:focus .wp-menu-name{color:#fff!important}
        #adminmenu #cel-wp-section-toggle button{color:#f5ddc8!important}

        #adminmenu .cel-nav-group .wp-submenu a{font-size:13px!important;padding:9px 8px!important;gap:8px!important;border-radius:8px!important}
        #adminmenu .cel-nav-group,#adminmenu .cel-sidebar-brand,#adminmenu li.wp-menu-separator,#adminmenu #cel-wp-section-toggle{border-color:#ffffff20!important}
        #adminmenu>li>a:hover,#adminmenu>li>a:focus,#adminmenu .wp-submenu a:hover,#adminmenu .wp-submenu a:focus,#adminmenu .cel-site-classification-toggle:hover{background:#ffffff18!important;color:#fff!important}
        #adminmenu li.current>a,#adminmenu .wp-submenu li.current>a,#adminmenu>li.wp-has-current-submenu:not(.cel-nav-group)>a{background:var(--cel-orange)!important;color:#291509!important;box-shadow:0 3px 8px #2c130b20!important;border-radius:8px!important}
        #adminmenu li.current>a .cel-nav-subicon,#adminmenu li.current>a .wp-menu-image:before{color:#291509!important}
        body.wp-admin #adminmenu li.current>a,body.wp-admin #adminmenu .wp-submenu li.current>a,body.wp-admin #adminmenu>li.wp-has-current-submenu:not(.cel-nav-group)>a{background:#ead5bf!important;color:#63341f!important;box-shadow:none!important}
        body.wp-admin #adminmenu li.current>a .cel-nav-subicon,body.wp-admin #adminmenu li.current>a .wp-menu-image:before,body.wp-admin #adminmenu>li.wp-has-current-submenu:not(.cel-nav-group)>a .wp-menu-image:before,body.wp-admin #adminmenu>li.wp-has-current-submenu:not(.cel-nav-group)>a .wp-menu-name{color:#63341f!important}

        #adminmenu .cel-sidebar-brand a,#adminmenu .cel-sidebar-brand .cel-brand-toggle{color:#fff3e5!important}
        #adminmenu .cel-sidebar-brand img{filter:brightness(0) invert(94%) sepia(10%) saturate(450%) hue-rotate(326deg)}
        #adminmenu .cel-sidebar-brand .cel-brand-toggle:hover{background:#ffffff18;color:white}
        #wpbody-content .wrap>h1,#wpbody-content .wrap .wp-heading-inline{font-size:28px;line-height:1.3;font-weight:700;letter-spacing:-.65px;color:var(--cel-ink)}
        #adminmenu .cel-theme-picker{padding:10px 8px;margin:6px 6px 0;border-top:1px solid #ffffff30;color:#f5ddc8}
        @media(min-width:783px){
        body:not(.folded) #adminmenuwrap{min-height:calc(100vh - var(--wp-admin--admin-bar--height,32px))}
        body:not(.folded) #adminmenu{display:flex;flex-direction:column;min-height:calc(100vh - var(--wp-admin--admin-bar--height,32px) - 12px);box-sizing:border-box}
        body:not(.folded) #adminmenu>li{flex-shrink:0}
        body:not(.folded) #adminmenu>#collapse-menu{margin-top:auto!important}
        }
        @media(min-width:961px){
        body:not(.folded) #adminmenuback{display:none!important}
        body:not(.folded) #adminmenuwrap{position:fixed!important;top:0;bottom:0;left:0;width:218px!important;min-height:0!important;height:auto!important;border-radius:0;box-shadow:none;overflow-y:auto;overflow-x:hidden;scrollbar-width:thin;scrollbar-color:#b88a69 transparent;z-index:100}
        body:not(.folded) #adminmenu{width:100%!important;min-height:100%!important;margin:0!important;padding:8px 0 10px;box-sizing:border-box;border-radius:0;float:none!important}
        body:not(.folded) #wpcontent,body:not(.folded) #wpfooter{margin-left:218px!important}
        body:not(.folded) #adminmenu .wp-submenu{left:auto}
        body:not(.folded) #adminmenu>li:not(.cel-nav-group)>.wp-submenu{position:static!important;width:auto!important;min-width:0!important;margin:0 6px;padding:4px 8px;display:none}
        body:not(.folded) #adminmenu>li:not(.cel-nav-group):is(.opensub,.wp-has-current-submenu,.wp-menu-open,:focus-within,:hover)>.wp-submenu{display:block!important;visibility:visible!important}
        body:not(.folded) #adminmenu .cel-sidebar-brand.cel-brand-hidden{min-height:25px;padding-top:0!important}
        }
        #adminmenu .cel-theme-picker-label{font-size:10px;font-weight:650;letter-spacing:.06em;text-transform:uppercase;margin-bottom:8px}
        #adminmenu .cel-theme-options{display:flex;gap:8px;align-items:center}
        #adminmenu .cel-theme-option{width:35px;height:24px;padding:0;border:1px solid #ffffff70;border-radius:6px;overflow:hidden;cursor:pointer;display:flex;background:transparent}
        #adminmenu .cel-theme-option span{width:50%;height:100%}
        #adminmenu .cel-theme-option[aria-pressed=true]{outline:2px solid currentColor;outline-offset:3px}
        #adminmenu .cel-theme-option:focus-visible{outline:2px solid #d87936;outline-offset:3px}
        body.folded #adminmenu .cel-theme-picker{display:none!important}
        @media(max-width:960px){body.auto-fold #adminmenu .cel-theme-picker{display:none!important}}
        
        
        @media(min-width:783px){
        html:has(body.wp-admin){margin-top:0!important;--wp-admin--admin-bar--height:0px}
        body.wp-admin{padding-top:0!important;--wp-admin--admin-bar--height:0px}
        body.wp-admin #wpadminbar{display:none!important}
        body.wp-admin #wpwrap{padding-top:0!important;background:#fff!important}
        body.wp-admin #adminmenuwrap,body.wp-admin #adminmenuback{top:0!important}
        body.wp-admin:has(.cel-story-list-header) .cel-story-list-header{top:0!important}
        }
        body:not(.folded) #adminmenu .cel-sidebar-brand.cel-brand-hidden{display:block!important;position:relative;min-height:32px!important;padding:4px 8px!important;box-sizing:border-box}
        body:not(.folded) #adminmenu .cel-sidebar-brand .cel-brand-toggle{display:grid!important;visibility:visible!important;opacity:1!important;z-index:2}
        body:not(.folded) #adminmenu .cel-sidebar-brand.cel-brand-hidden .cel-brand-toggle{position:relative!important;top:auto;right:auto;margin-left:auto}
        body:not(.folded) #adminmenu .cel-sidebar-brand .cel-brand-toggle .dashicons{display:inline-block!important;font-size:20px;width:20px;height:20px;line-height:1}
        #adminmenu .cel-account-links{padding:4px 10px;display:none}
        @media(min-width:783px){body:not(.folded) #adminmenu .cel-account-links{display:block}#adminmenu .cel-account-links a{font-size:11px;padding:3px 5px}}
        #adminmenu #cel-wp-section-toggle{margin-top:auto!important}
        #adminmenu #cel-wp-section-toggle button{justify-content:flex-start;gap:8px;letter-spacing:0;font-size:12px;font-weight:500}
        #adminmenu #cel-wp-section-toggle button .dashicons{transform:none!important}
        #adminmenu #cel-wp-section-toggle button[aria-expanded=true]{background:#ffffff18;border-radius:6px}
        #adminmenu #cel-wp-section-toggle~#collapse-menu{margin-top:0!important}
        @media(min-width:783px){
        body.cel-unified-header #wpcontent{padding-left:0!important}
        body.cel-unified-header #wpbody-content{padding-top:0!important}
        body.cel-unified-header #wpbody-content>.wrap{margin-top:0!important}
        #wpbody-content .cel-page-header{position:sticky;top:0;z-index:90;background:var(--cel-cream);padding:12px 20px 10px;margin:0 -20px 16px;border:0;border-bottom:1px solid #e6d5c3;box-shadow:0 4px 12px #47210c12;box-sizing:border-box}
        #wpbody-content .cel-page-header.cel-header-nested{margin-left:0;margin-right:0}
        @media(min-width:783px){
        body.cel-unified-header #wpbody-content>.wrap:has(>.cel-page-header){margin:0!important;padding:0!important;max-width:none!important}
        body.cel-unified-header #wpbody-content .cel-page-header{margin:0 0 16px!important;width:100%;max-width:100%;padding:12px 20px 10px!important;top:0!important}
        body.cel-unified-header #wpbody-content>.wrap:has(>.cel-page-header)>:not(.cel-page-header):not(style):not(script):not(link){margin-left:20px;margin-right:20px}
        body.wp-admin #wpbody-content{padding-top:0!important}
        }
        @media(min-width:961px){
        body.wp-admin:not(.folded) #wpcontent,body.wp-admin:not(.folded) #wpfooter{margin-left:218px!important;min-width:0}
        body.wp-admin:not(.folded) #adminmenuwrap{width:218px!important;left:0!important;top:0!important}
        }

        #wpbody-content .cel-page-header h1,#wpbody-content .cel-page-header .wp-heading-inline{margin:0 0 8px!important;padding:0!important;background:transparent!important;border:0!important;box-shadow:none!important;font-size:26px!important;line-height:1.3!important;font-weight:700!important;letter-spacing:-.65px;color:var(--cel-ink)!important}
        #wpbody-content .cel-page-header .cel-admin-crumb{margin:0;padding:0 0 5px}
        #wpbody-content .cel-page-header :is(.draft-story-title-card,.draft-story-back,.draft-library-toolbar,.draft-list-tools,.draft-library-search,.draft-pile-toolbar,.cel-admin-intro){margin:5px 0!important;box-shadow:none}
        #wpbody-content .cel-page-header .draft-story-title-card{background:transparent!important;border:0!important;padding:0!important}
        #wpbody-content .cel-page-header .draft-library-toolbar h2{font-size:14px;margin:0}
        #wpbody-content .cel-page-header .draft-list-tools .draft-filters{display:flex;align-items:flex-end!important;gap:8px;flex-wrap:wrap}
        #wpbody-content .cel-page-header .draft-list-tools .draft-filters .draft-filter-field{display:flex;flex-direction:column;justify-content:flex-end;gap:4px;margin:0!important}
        #wpbody-content .cel-page-header .draft-list-tools .draft-filters :is(input[type=search],select,button.button){box-sizing:border-box;height:34px!important;min-height:34px!important;margin:0!important;line-height:normal}
        #wpbody-content .cel-page-header .draft-list-tools .draft-filters>button.button{align-self:flex-end!important}

        #wpbody-content .cel-page-header:has(.draft-activity-commandbar){display:flex;flex-direction:column}
        #wpbody-content .cel-page-header:has(.draft-activity-commandbar) .cel-admin-crumb{order:0}
        #wpbody-content .cel-page-header:has(.draft-activity-commandbar) h1{order:1}
        #wpbody-content .cel-page-header:has(.draft-activity-commandbar) .draft-library-toolbar{display:none}
        #wpbody-content .cel-page-header .draft-activity-commandbar{order:2;margin:6px 0!important;gap:6px!important}
        #wpbody-content .cel-page-header .draft-activity-origin-tabs{order:3;margin:8px 0 0!important;padding:5px 0 0!important;border-top:1px solid #e6d5c3!important}
        #wpbody-content .cel-page-header:has(.draft-activity-commandbar) .draft-trash-corner{order:4;align-self:flex-end;margin:0!important}
        #wpbody-content .cel-page-header .draft-activity-commandbar .draft-library-refinements{margin-top:4px}

        #wpbody-content .cel-page-header .draft-trash-corner{margin:0!important}
        #wpbody-content .cel-page-header .cel-header-title-row{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
        #wpbody-content .cel-page-header .cel-header-title-row h1{margin-right:auto!important}
        #wpbody-content .cel-page-header .cel-header-title-row .page-title-action{margin:0!important;top:auto!important}
        }
        #wpbody-content :is(.cel-design-tabs,.draft-activity-origin-tabs,.draft-activity-editor-tabs,.draft-character-subtabs,.cel-form-tabs,.subsubsub,.nav-tab-wrapper){background:transparent!important;border:0!important;box-shadow:none!important;gap:5px!important;padding:4px 0!important}
        #wpbody-content :is(.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.cel-form-tab,.subsubsub a){background:transparent!important;color:#806b59!important;border:0!important;border-radius:7px!important;box-shadow:none!important;margin:0!important;padding:8px 11px!important;line-height:1.4!important;font-weight:500!important}
        #wpbody-content :is(.cel-design-tab.is-active,.draft-activity-origin-tabs a.is-active,.draft-activity-editor-tabs button[aria-selected=true],.draft-character-subtabs button[aria-selected=true],.cel-form-tab[aria-selected=true],.subsubsub a.current){background:#ead5bf!important;color:#713b24!important;font-weight:500!important}
        #wpbody-content .subsubsub{float:none;display:flex;flex-wrap:wrap;align-items:center}
        #wpbody-content .cel-page-header .draft-main-nav{margin:5px 0 0!important}
        #wpbody-content .cel-page-header .draft-compact-activity-head{margin:8px 0!important;box-shadow:none;background:transparent}
        #wpbody-content .cel-page-header .draft-current-story{font-size:26px!important;font-weight:700;color:var(--cel-ink)}
        #wpbody-content .cel-page-header .draft-activity-editor-tabs{display:flex;justify-content:flex-start;flex-wrap:wrap;margin:5px 0 0!important}
        #wpbody-content .cel-page-header .draft-activity-editor-tabs button{flex:0 0 auto!important;display:inline-flex;align-items:center;gap:6px}
        #wpbody-content .cel-page-header .draft-activity-editor-tabs .dashicons{font-size:16px;width:16px;height:16px}
        #wpbody-content .draft-compact-activity-shell .draft-shared-activities-workflow{top:calc(var(--cel-activity-header-height,0px) + 12px)}

        @media(min-width:783px){#wpbody-content .cel-sticky-inner-tabs{position:sticky;top:var(--cel-header-height,80px);z-index:89;background:var(--cel-cream)!important}}
        #wpbody-content :is(.nav-tab-wrapper,.draft-story-phase-tabs,.draft-story-format-tabs,.draft-adaptation-nav,.cel-design-tabs,.draft-activity-origin-tabs,.draft-activity-editor-tabs,.draft-character-subtabs,.cel-form-tabs,.subsubsub,[role=tablist]){display:flex!important;align-items:center;justify-content:flex-start!important;flex-wrap:wrap;gap:5px!important;background:transparent!important;border:0!important;box-shadow:none!important;padding:4px 0!important}
        #wpbody-content :is(.nav-tab,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.cel-form-tab,.subsubsub a,[role=tablist]>[role=tab]){display:inline-flex!important;align-items:center;justify-content:center;gap:6px;flex:0 0 auto!important;width:auto!important;min-width:0!important;background:transparent!important;color:#806b59!important;border:0!important;border-radius:8px!important;box-shadow:none!important;margin:0!important;padding:8px 11px!important;line-height:1.4!important;font-size:13px!important;font-weight:500!important;text-decoration:none}
        #wpbody-content :is(.nav-tab-active,.draft-story-phase-tabs a.is-active,.draft-story-format-tabs a.is-active,.draft-subtab[aria-selected=true],.cel-design-tab.is-active,.draft-activity-origin-tabs a.is-active,.draft-activity-editor-tabs button[aria-selected=true],.draft-character-subtabs button[aria-selected=true],.cel-form-tab[aria-selected=true],.subsubsub a.current,[role=tablist]>[role=tab][aria-selected=true]){background:#ead5bf!important;color:#713b24!important;font-weight:650!important}
        #wpbody-content :is(.nav-tab,.draft-subtab,.cel-design-tab,.cel-form-tab,[role=tablist]>[role=tab]):hover{background:#f0dfcc!important;color:#713b24!important}
        #wpbody-content :is(.nav-tab,.draft-subtab,.cel-design-tab,.cel-form-tab,[role=tablist]>[role=tab]) .dashicons{width:16px;height:16px;font-size:16px;color:inherit}
        #wpbody-content input[type=checkbox],.media-modal input[type=checkbox]{accent-color:#b9602a}
        #wpbody-content input[type=checkbox]:not(.screen-reader-text),.media-modal input[type=checkbox]:not(.screen-reader-text){border:1px solid #b89472!important;border-radius:4px!important;box-shadow:none!important;background-color:#fffdf9}
        #wpbody-content input[type=checkbox]:checked,.media-modal input[type=checkbox]:checked{background-color:#b9602a!important;border-color:#9a4d21!important}
        #wpbody-content input[type=checkbox]:checked::before,.media-modal input[type=checkbox]:checked::before{content:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20'%3E%3Cpath d='m4 10 4 4 8-8' fill='none' stroke='white' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E")!important;width:1.15em;height:1.15em;margin:-.15em 0 0 -.15em}
        #wpbody-content input[type=checkbox]:focus-visible,.media-modal input[type=checkbox]:focus-visible{outline:2px solid #b9602a!important;outline-offset:2px}
        #wpbody-content input[type=checkbox]:disabled{opacity:.5;cursor:not-allowed}
        #wpbody-content .draft-tax-choices label{display:inline-flex;align-items:center;gap:7px;padding:5px 9px;min-height:28px;box-sizing:border-box}
        #wpbody-content .draft-activity-tax fieldset legend{margin-bottom:8px;padding:0}
        #wpbody-content .draft-tax-choices input[type=checkbox]{appearance:none!important;-webkit-appearance:none!important;display:inline-grid!important;place-items:center;position:relative;flex:0 0 16px;width:16px!important;height:16px!important;min-width:16px!important;margin:0!important;padding:0!important;vertical-align:middle;float:none!important}
        #wpbody-content .draft-tax-choices input[type=checkbox]:checked::before{content:""!important;display:block;position:absolute;left:50%;top:46%;width:4px;height:8px;margin:0!important;border:solid white;border-width:0 2px 2px 0;transform:translate(-50%,-55%) rotate(45deg);box-sizing:content-box}
        #wpbody-content .draft-compact-activity-shell .draft-pub-card{box-shadow:none!important;border:2px solid #e6d9c9!important}
        #wpbody-content .draft-independent-form [data-independent-estimate]{box-shadow:none!important;border:2px solid #e6d9c9!important}
        #wpbody-content .draft-compact-activity-shell .draft-pub-card :is(.draft-activity-details,.draft-asset-fields,.draft-activity-images,.draft-workflow){box-shadow:none!important}
        #wpbody-content .cel-page-header:has(.draft-compact-activity-head){display:flex;flex-direction:column;align-items:stretch}
        #wpbody-content .cel-page-header:has(.draft-compact-activity-head) .cel-admin-crumb{order:0}
        #wpbody-content .cel-page-header:has(.draft-compact-activity-head) .draft-story-back{order:1;align-self:flex-start;margin:5px 0 8px!important}
        #wpbody-content .cel-page-header:has(.draft-compact-activity-head) .draft-story-back .draft-back{display:inline-flex;align-items:center;padding:7px 12px;background:#fffdfa;border:1px solid #dfcdb9;border-radius:8px;color:#75421f;text-decoration:none;font-size:13px;font-weight:600;line-height:1.4}
        #wpbody-content .cel-page-header:has(.draft-compact-activity-head) .draft-story-back .draft-back:hover{background:#f0dfcc}
        #wpbody-content .cel-page-header:has(.draft-compact-activity-head) .draft-compact-activity-head{order:2}
        #wpbody-content .cel-page-header:has(.draft-compact-activity-head) .draft-activity-editor-tabs{order:3}
        #wpbody-content .cel-page-header .cel-editable-title{flex:1;min-width:120px;width:100%;font-size:26px!important;line-height:1.35!important;font-weight:600!important;color:var(--cel-ink)!important;background:transparent!important;border:1px solid transparent!important;box-shadow:none!important;padding:3px 4px!important;margin:0!important}
        #wpbody-content .cel-page-header .cel-editable-title:focus{border-color:#c5a27c!important;background:#fffdfa!important}
        #wpbody-content .cel-page-header .cel-detail-title-row{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:8px 0!important;background:transparent!important;box-shadow:none!important;border:0!important;padding:0!important;position:static!important}
        #wpbody-content .cel-page-header .cel-detail-title-row .draft-story-top-progress{margin-left:auto}
        #wpbody-content .cel-page-header .cel-detail-title-row .draft-compact-head-progress{margin-left:0}
        #wpbody-content .cel-page-header .cel-detail-title-row .cel-title-fields{display:flex;flex:1;min-width:160px;gap:8px}
        #wpbody-content .cel-page-header .cel-title-fields .cel-editable-title{width:0}
        #wpbody-content .cel-page-header .cel-detail-tabs{display:flex!important;justify-content:flex-start!important;flex-wrap:wrap;gap:5px!important;background:transparent!important;border:0!important;box-shadow:none!important;padding:4px 0!important;margin:5px 0 0!important}
        #wpbody-content .cel-page-header .cel-detail-tabs button{flex:0 0 auto!important;display:inline-flex!important;align-items:center;gap:6px}
        #wpbody-content .cel-page-header .cel-detail-tabs button.active{background:#ead5bf!important;color:#713b24!important}
        #wpbody-content .cel-page-header .draft-story-back .draft-back{display:inline-flex;align-items:center;padding:7px 12px;background:#fffdfa;border:1px solid #dfcdb9;border-radius:8px;color:#75421f;text-decoration:none;font-size:13px;font-weight:600;line-height:1.4}
        #wpbody-content .cel-page-header:has(.draft-character-title-card){display:flex;flex-direction:column;align-items:stretch}
        #wpbody-content .cel-page-header:has(.draft-character-title-card) .draft-story-back{align-self:flex-start;margin:5px 0 8px!important}
        #wpbody-content .cel-page-header .cel-title-mirror[hidden]{display:none!important}
        #wpbody-content .cel-page-header :is(.cel-editable-title,#cel-draft-title){font-size:clamp(18px,2vw,24px)!important;font-weight:600!important;line-height:1.35!important;min-height:36px!important;box-sizing:border-box!important;padding:5px 3px!important;border:0!important;border-bottom:1px solid #e9ded3!important;border-radius:0!important;background:transparent!important;box-shadow:none!important;color:#493327!important;margin:0!important}
        #wpbody-content .cel-page-header :is(.cel-editable-title,#cel-draft-title):focus{border-bottom-color:#b86c32!important;box-shadow:0 1px 0 #b86c32!important;outline:none!important}
        #wpbody-content .cel-page-header .cel-detail-title-row{gap:9px!important;margin:8px 0!important;flex-wrap:nowrap}
        #wpbody-content .cel-page-header .cel-detail-title-row .cel-title-fields{flex:1 1 320px;min-width:0;gap:8px;order:1}
        #wpbody-content .cel-page-header .cel-detail-title-row .cel-editable-title{flex:1 1 0;min-width:0;width:0}
        #wpbody-content .cel-page-header .cel-detail-title-row .draft-compact-head-progress{margin-left:auto!important;display:flex;align-items:center;gap:4px;padding:4px 7px;background:transparent;flex:none;order:3;white-space:nowrap}
        #wpbody-content .cel-page-header .cel-detail-title-row .draft-compact-head-progress strong{font-size:13px!important;font-weight:600}
        #wpbody-content .cel-page-header .cel-detail-title-row .draft-compact-head-progress small{font-size:11px;border-left:1px solid #d8cbb9;padding-left:6px;margin-left:2px}
        #wpbody-content .cel-page-header .cel-detail-title-row .draft-compact-head-progress .dashicons{width:16px;height:16px;font-size:16px}
        #wpbody-content .cel-page-header .cel-detail-title-row .draft-character-top-progress{order:3;flex:none}
        #wpbody-content .cel-page-header .cel-detail-title-row .draft-pile-toolbar{order:2;flex:none}
        @media(max-width:782px){#wpbody-content .cel-page-header .cel-detail-title-row{flex-wrap:wrap}}
        @media(min-width:783px){
        body.cel-unified-header #wpbody-content .cel-drafts>.draft-library-section{margin:18px clamp(24px,2.4vw,48px) 24px!important;min-width:0;box-sizing:border-box}
        body.cel-unified-header #wpbody-content .cel-drafts>.draft-library-section .draft-library-grid{gap:20px!important}
        }
        @media(max-width:782px){#wpbody-content .cel-drafts>.draft-library-section{margin:12px 12px 18px!important}}
        #wpbody-content .cel-page-header:has(.draft-activity-commandbar) .cel-activity-tabs-row{order:3;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;border-top:1px solid #e6d5c3;margin:8px 0 0;padding:5px 0 0}
        #wpbody-content .cel-page-header .cel-activity-tabs-row .draft-activity-origin-tabs{border:0!important;margin:0!important;padding:0!important}
        #wpbody-content .cel-page-header .cel-activity-tabs-row .draft-trash-corner{margin:0 0 0 auto!important;align-self:center!important;order:0}
        #wpbody-content .cel-page-header .draft-activity-commandbar>.draft-library-refinements{justify-content:flex-end}
        #wpbody-content .cel-workshop-tabs-row{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;border-top:1px solid #e6d5c3;padding:6px 0 0;margin:6px 0 0;order:3}
        #wpbody-content .cel-workshop-tabs-row :is(.cel-story-navigation,.draft-activity-origin-tabs){flex:1;min-width:0;margin:0!important;padding:0!important;border:0!important}
        #wpbody-content .cel-workshop-tabs-row .draft-trash-corner{flex:none;margin:0 0 0 auto!important;align-self:center!important;order:4;position:relative}
        #wpbody-content .cel-workshop-tabs-row .draft-workshop-trash[open]{position:absolute!important;right:0;top:0;width:min(420px,80vw)!important;max-width:none!important;z-index:110}
        #wpbody-content .cel-page-header .draft-activity-commandbar{display:flex;align-items:center;justify-content:flex-end;flex-wrap:wrap;gap:5px!important;margin:6px 0!important}
        #wpbody-content .cel-page-header .draft-activity-commandbar>.draft-activity-create{margin-right:auto!important}
        #wpbody-content .cel-page-header .draft-activity-commandbar>:is(select,.draft-library-query){min-width:0!important;flex:0 1 175px;max-width:175px}
        #wpbody-content .cel-page-header .draft-activity-commandbar :is(select,input[type=search],.button),#wpbody-content .cel-page-header .draft-list-tools :is(select,input[type=search],.button){height:30px!important;min-height:30px!important;font-size:12px!important;line-height:28px!important;border-radius:6px!important;box-sizing:border-box}
        #wpbody-content .cel-page-header .draft-activity-commandbar .draft-library-query{height:30px!important;display:flex;align-items:center}
        #wpbody-content .cel-page-header .draft-list-tools .draft-filters{align-items:center!important}
        #wpbody-content .cel-page-header .draft-list-tools .draft-filter-field{font-size:0!important;gap:0!important}
        #wpbody-content .cel-page-header .draft-list-tools .draft-filter-field :is(input,select){font-size:12px!important}
        #wpbody-content .cel-page-header .draft-library-seasons{display:none!important}
        #wpbody-content .cel-page-header .draft-library-toolbar{display:none!important}
        #wpbody-content .cel-drafts .draft-library-section{margin:18px clamp(24px,2.4vw,48px) 24px!important}
        .cel-admin-crumb{display:flex;align-items:center;gap:6px;flex-wrap:wrap;font-size:12px;color:var(--cel-muted);padding:4px 0 6px;margin:0 0 5px}
        .cel-admin-crumb a{color:#805b42;text-decoration:none}.cel-admin-crumb a:hover{text-decoration:underline}
        .cel-admin-crumb [aria-current=page]{color:var(--cel-ink)}
        #wpbody-content :is(.nav-tab-wrapper,.draft-story-phase-tabs,.draft-story-format-tabs,.draft-adaptation-nav){background:transparent!important;border:0!important;padding:4px 0!important;gap:5px!important;box-shadow:none!important}
        #wpbody-content :is(.nav-tab,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab){background:transparent!important;color:#806b59!important;border:0!important;border-radius:8px!important;box-shadow:none!important;font-weight:500!important}
        #wpbody-content :is(.nav-tab-active,.draft-story-phase-tabs a.is-active,.draft-story-format-tabs a.is-active,.draft-subtab[aria-selected=true]){background:#ead5bf!important;color:#713b24!important;font-weight:650!important}
        #wpbody-content :is(.nav-tab,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab):hover{background:#f0dfcc!important;color:#713b24!important}
        @media(min-width:961px){
        #wpbody-content .cel-story-list-header{position:sticky;top:0;z-index:90;background:var(--cel-cream);padding:12px 20px 10px;border:0;border-bottom:1px solid #eee4d8;border-radius:0;box-shadow:0 5px 12px #47210c12;margin:0 0 14px;box-sizing:border-box}
        body.wp-admin:has(.cel-story-list-header) #wpbody-content .wrap{margin:0!important;padding:0!important;max-width:none!important}
        body.wp-admin:has(.cel-story-list-header) #wpcontent{padding-left:0!important}
        body.wp-admin:has(.cel-story-list-header) #wpbody-content{padding-top:0!important}
        #wpbody-content .cel-story-list-header~.draft-workspace-grid{margin:12px clamp(24px,2.4vw,48px) 36px}
        #wpbody-content .cel-story-list-header~.draft-workspace-grid:not(.is-list)[data-workspace=stories]{gap:20px!important;grid-template-columns:repeat(auto-fill,minmax(min(240px,100%),270px))!important;align-items:start}
        #wpbody-content .cel-story-list-header~.draft-workspace-grid:not(.is-list)[data-workspace=stories] .draft-story-card{padding:18px!important;gap:12px!important}
        #wpbody-content .cel-story-list-header~.draft-workspace-grid:not(.is-list)[data-workspace=stories] .draft-story-card-heading{gap:9px}
        #wpbody-content .cel-story-list-header~.draft-workspace-grid:not(.is-list)[data-workspace=stories] .draft-story-section-heading{margin:10px 0 0;padding:9px 0}
        #wpbody-content .cel-page-header~.draft-workspace-grid{margin:18px clamp(16px,1.4vw,28px) 30px}
        #wpbody-content .cel-page-header~.draft-workspace-grid:not(.is-list){gap:20px!important}

        #wpbody-content .cel-story-list-header~.draft-workspace-grid.is-list[data-workspace=stories]{gap:0!important}
        #wpbody-content .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card{background:transparent!important;border:0!important;border-bottom:1px solid #eae2d8!important;border-radius:0!important;box-shadow:none!important;margin:0!important}
        #wpbody-content .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-card:hover{background:#fcf8f3!important}
        #wpbody-content .draft-workspace-grid.is-list[data-workspace=stories] .draft-story-section-heading{margin:12px 0 0;padding:7px 10px;background:#f8f2ea;border-bottom:1px solid #eae2d8;border-radius:0}
                body.wp-admin:has(.cel-story-list-header) #wpwrap{background:linear-gradient(to bottom,var(--cel-cream) 0,var(--cel-cream) var(--wp-admin--admin-bar--height,32px),#fff var(--wp-admin--admin-bar--height,32px))!important}
        body.wp-admin:has(.cel-story-list-header) #wpadminbar{background:var(--cel-cream)!important}
        body.wp-admin:has(.cel-story-list-header) #wpadminbar #wp-admin-bar-my-account>.ab-item{background:var(--cel-cream)!important}
        body.wp-admin:has(.cel-story-list-header) .cel-story-list-header{top:var(--wp-admin--admin-bar--height,32px)!important}
        #wpbody-content .cel-story-list-header h1{margin:0 0 8px;padding:0;font-size:26px;line-height:1.3;color:var(--cel-ink);font-weight:700;letter-spacing:-.65px}
        #wpbody-content .cel-story-list-header .cel-admin-crumb{margin:0;padding:0 0 5px}
        #wpbody-content .cel-story-list-header .draft-story-list-tools{margin:6px 0!important}
        #wpbody-content .cel-story-list-header .cel-story-navigation{margin:8px 0 0!important;background:transparent;border:0;border-top:1px solid #eadbca;border-radius:0;box-shadow:none;padding:5px 0 0}
        }
        #wpbody-content .cel-story-navigation{background:#fffdfa;border:1px solid var(--cel-border);border-radius:11px;box-shadow:0 2px 8px #9a55200a;padding:5px 10px;margin:10px 0 14px}
        #wpbody-content .cel-story-navigation .draft-story-phase-tabs{margin:0!important;padding:5px 0!important;gap:6px!important}
        #wpbody-content .cel-story-navigation .draft-story-phase-tabs a,#wpbody-content .cel-story-navigation .draft-story-phase-tabs a.is-active{padding:9px 12px!important;font-size:13px;font-weight:500!important}
        #wpbody-content .cel-story-navigation .draft-story-phase-tabs a.is-active{background:#ead5bf!important;color:#713b24!important}
        #wpbody-content .cel-page-header .draft-activity-origin-tabs a,#wpbody-content .cel-page-header .draft-activity-origin-tabs a.is-active{font-weight:600!important;padding:9px 12px!important;font-size:13px!important}
        #wpbody-content .cel-page-header .draft-activity-origin-tabs a small{font-weight:600!important}

        #wpbody-content .cel-story-navigation .cel-story-format-row{display:flex;align-items:center;gap:12px;flex-wrap:wrap;border-top:1px solid #eee4d8;padding:4px 2px}
        #wpbody-content .cel-story-navigation .cel-story-format-label{font-size:11px;font-weight:600;color:#987b63}
        #wpbody-content .cel-story-navigation .draft-story-format-tabs{margin:0!important;padding:3px 0!important;gap:3px!important;flex:1}
        #wpbody-content .cel-story-navigation .draft-story-format-tabs a{padding:5px 9px!important;font-size:12px}
        #wpbody-content .cel-story-navigation .draft-story-format-tabs a.is-active{background:#f5ece0!important;color:#874b2b!important}
        #wpbody-content .cel-story-navigation .draft-story-format-tabs small{background:#eee3d5!important;color:#805b42!important}

        #wpbody-content :is(.button,.page-title-action),.media-modal .button{border-radius:8px;border-color:#dcc7b0;color:#874b2b;background:#fffdfa;box-shadow:none}
        #wpbody-content .button-primary,.media-modal .button-primary{background:#b95c25!important;border-color:#b95c25!important;color:#fff!important;text-shadow:none!important}
        #wpbody-content .button-primary:hover,.media-modal .button-primary:hover{background:#99481c!important;border-color:#99481c!important}
        #wpbody-content .cel-drafts :is(.draft-list-tools,.draft-library-toolbar,.draft-library-search)>.button-primary{background:var(--cel-brown)!important;border-color:var(--cel-brown)!important;color:#fff!important} 
        #wpbody-content .cel-drafts :is(.draft-list-tools,.draft-library-toolbar,.draft-library-search)>.button-primary:hover{filter:brightness(.92)}
        #wpbody-content .cel-page-header .draft-character-status-tabs{margin:8px 0 0!important;padding:5px 0 0!important;border:0!important;border-top:1px solid #eadbca!important;flex:1}
        #wpbody-content .cel-page-header .draft-character-status-tabs a{padding:9px 12px!important;font-size:13px!important;font-weight:500!important}
        #wpbody-content .cel-page-header .draft-character-status-tabs a.is-active{background:#ead5bf!important;color:#713b24!important;font-weight:500!important}
        #wpbody-content :is(input[type=text],input[type=search],input[type=email],input[type=url],input[type=number],select,textarea),.media-modal :is(input[type=text],input[type=search],select,textarea){border-color:#decbb7;border-radius:7px;box-shadow:none}
        #wpbody-content :is(input,textarea,select):focus,.media-modal :is(input,textarea,select):focus{outline:2px solid #d8793666;outline-offset:1px}
        #wpbody-content :is(.postbox,.stuffbox,.card,.draft-panel,.cd-panel),.media-modal-content{border-radius:12px;border-color:var(--cel-border);box-shadow:0 3px 12px #9a55200d}
        #wpbody-content :is(.widefat,.wp-list-table):not(.fixed){border-color:var(--cel-border)}
        #wpbody-content .widefat thead th,#wpbody-content .widefat tfoot th{background:#f8eee2;color:#874b2b}
        #wpbody-content .widefat tbody tr{background:#fff}#wpbody-content .widefat.striped tbody tr:nth-child(odd){background:#fffaf5}
        .media-modal-content{background:#fffdfa}.media-frame-title,.media-frame-router,.media-frame-toolbar{background:#fffdfa}
        .media-router .media-menu-item.active{color:#713b24;border-color:#d87936}
        .media-modal .attachment.details{box-shadow:inset 0 0 0 3px #d87936}
        #wpbody-content .cel-drafts{--accent:#b95c25;--ink:#493126;--line:#e6d5c3}
        @media(max-width:782px){.cel-admin-crumb{font-size:11px}#wpbody-content .wrap>h1{font-size:23px}}
        </style>
        <script>
        (()=>{const menu=document.getElementById('adminmenu');if(!menu)return;delete document.body.dataset.celTheme;document.body.dataset.celSidebar='orange-gradient';try{localStorage.setItem('cel-sidebar-theme','orange-gradient');}catch(e){}const item=document.createElement('li');item.className='cel-sidebar-fox-footer';item.setAttribute('aria-hidden','true');item.innerHTML='<svg viewBox="0 0 1532 476" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none"><defs><linearGradient id="cel-fox-footer-gradient" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#F5C06A"/><stop offset="100%" stop-color="#F4A552"/></linearGradient></defs><path fill="url(#cel-fox-footer-gradient)" d="M0 390 Q48 372 86 345 C40 260 27 72 67 48 Q82 36 123 58 C245 104 369 179 483 250 L529 238 Q453 177 532 197 L606 219 Q527 132 600 169 L697 208 Q634 99 695 142 C757 178 810 217 866 238 C960 146 1094 73 1214 46 Q1252 35 1270 65 C1328 171 1297 282 1248 345 Q1313 393 1388 410 L1532 410 V476 H0Z"/></svg>';menu.append(item);})();
        (()=>{const phase=document.querySelector('#wpbody-content .draft-story-phase-tabs');if(!phase||phase.closest('.cel-story-navigation'))return;const format=phase.nextElementSibling?.matches('.draft-story-format-tabs')?phase.nextElementSibling:document.querySelector('#wpbody-content .draft-story-format-tabs');const group=document.createElement('div');group.className='cel-story-navigation';phase.before(group);group.append(phase);if(format){const row=document.createElement('div');row.className='cel-story-format-row';const label=document.createElement('span');label.className='cel-story-format-label';label.textContent='Format :';row.append(label,format);group.append(row);}})();
        (()=>{const menu=document.getElementById('adminmenu'),account=document.querySelector('#wp-admin-bar-my-account');if(!menu||!account)return;const links=Array.from(account.querySelectorAll('a')).filter(a=>/profile\.php|action=logout/.test(a.href));if(!links.length)return;const item=document.createElement('li');item.className='cel-account-links';for(const a of links){const link=document.createElement('a');link.href=a.href;link.textContent=a.href.includes('action=logout')?'Se déconnecter':'Mon profil';if(!Array.from(item.children).some(x=>x.href===link.href))item.append(link);}const picker=menu.querySelector('.cel-sidebar-fox-footer');if(picker)picker.before(item);else menu.append(item);})();
        (()=>{const body=document.getElementById('wpbody-content');if(!body||body.querySelector('.cel-admin-crumb'))return;
        const wrap=body.querySelector('.wrap');if(!wrap)return;
        const menu=document.getElementById('adminmenu'),url=new URL(location.href),page=url.searchParams.get('page')||'',id=url.searchParams.get('id');
        const clean=x=>{const clone=x?.cloneNode(true);if(!clone)return '';clone.querySelectorAll('.dashicons,.awaiting-mod,.update-plugins,.wp-menu-image,.screen-reader-text').forEach(n=>n.remove());return clone.textContent.trim();};
        const nav=document.createElement('nav');nav.className='cel-admin-crumb';nav.setAttribute('aria-label','Fil d’Ariane');
        const add=(name,href,last=false)=>{if(!name)return;if(nav.children.length){const sep=document.createElement('span');sep.textContent='›';sep.setAttribute('aria-hidden','true');nav.append(sep);}const el=document.createElement(href&&!last?'a':'span');el.textContent=name;if(href&&!last)el.href=href;if(last)el.setAttribute('aria-current','page');nav.append(el);};
        const atelier=<?php echo wp_json_encode(admin_url('admin.php?page=cel-organisation'),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
        const routes={'cel-organisation':'Tableau de bord','cel-organisation-drafts':'Mes histoires','cel-organisation-activities':'Mes activités','cel-organisation-characters':'Mes personnages'};
        const activityHead=page==='cel-organisation-activities'?wrap.querySelector('.draft-compact-activity-head .draft-current-story'):null;
        const characterHead=page==='cel-organisation-characters'?wrap.querySelector('.draft-character-title-card .cel-person-live-name'):null;
        const detailHead=activityHead||characterHead;
        if(routes[page]){add('Mon atelier créatif',atelier);const detail=id||url.searchParams.has('new')||!!detailHead;const parent=new URL(atelier);parent.searchParams.set('page',page);add(routes[page],parent.href,!detail);if(detail){const storyField=page==='cel-organisation-drafts'?wrap.querySelector('#cel-draft-title'):null;const title=page==='cel-organisation-drafts'?(storyField?.value.trim()||'Nouvelle histoire'):(detailHead?.textContent.trim()||clean(wrap.querySelector('h1'))||'Détail');add(title,null,true);if(storyField){const sync=()=>{nav.querySelector('[aria-current=page]').textContent=storyField.value.trim()||'Nouvelle histoire';};storyField.addEventListener('input',sync);storyField.addEventListener('change',sync);}}}
        else{const current=menu?.querySelector('li.current>a'),group=current?.closest('li.wp-has-submenu'),groupLink=group?.querySelector(':scope>a');const heading=clean(wrap.querySelector('h1'))||clean(current)||document.title.split('‹')[0].trim();add('Espace de travail',atelier);if(groupLink&&clean(groupLink)!==heading)add(clean(groupLink),groupLink.href);add(heading,null,true);}
        if(detailHead){const heading=wrap.querySelector(':scope > h1');if(heading&&clean(heading)===routes[page])heading.remove();const current=nav.querySelector('[aria-current=page]');if(current)new MutationObserver(()=>{current.textContent=detailHead.textContent.trim()||routes[page];}).observe(detailHead,{childList:true,characterData:true,subtree:true});}
        const title=wrap.querySelector('h1');if(title&&title.parentNode===wrap)wrap.insertBefore(nav,title);else wrap.prepend(nav);
        if(routes[page]&&!detailHead&&!id&&!url.searchParams.has('new')&&!wrap.querySelector('h1')){const h=document.createElement('h1');h.textContent=routes[page];nav.after(h);}
        if(page==='cel-organisation-drafts'&&!id&&!url.searchParams.has('new')){
          const tools=wrap.querySelector('.draft-story-list-tools'),tabs=wrap.querySelector('.cel-story-navigation'),heading=wrap.querySelector('h1');
          if(tools&&tabs&&heading&&tools.parentNode===(tabs.closest('.cel-workshop-tabs-row')||tabs).parentNode&&heading.parentNode===tools.parentNode&&nav.parentNode===tools.parentNode){
            const header=document.createElement('div');header.className='cel-story-list-header';nav.before(header);header.append(nav,heading,tools,tabs.closest('.cel-workshop-tabs-row')||tabs);
          }
        }

        // Preserve the real form controls and their listeners while pinning the second menu.
        if(page==='cel-organisation-drafts'){
          const setupAdaptationPin=()=>{
            const panel=wrap.querySelector('.draft-audio-panel'),header=wrap.querySelector('.cel-page-header'),tabs=panel?.querySelector('.draft-adaptation-nav');
            if(!panel||!header||!tabs||tabs.dataset.celPinReady)return;
            tabs.dataset.celPinReady='1';
            const spacer=document.createElement('div');spacer.className='cel-adaptation-nav-spacer';spacer.setAttribute('aria-hidden','true');tabs.before(spacer);
            let pinned=false,frame=0;
            const update=()=>{
              frame=0;
              const h=header.getBoundingClientRect(),r=(pinned?spacer:tabs).getBoundingClientRect();
              const enabled=!panel.classList.contains('cel-adaptation-inactive')&&!tabs.closest('[inert]');
              const shouldPin=enabled&&r.width>0&&r.top<h.bottom-2;
              if(!shouldPin){if(pinned){tabs.classList.remove('cel-adaptation-pinned');spacer.classList.remove('is-pinned');pinned=false;}return;}
              if(!pinned){spacer.style.setProperty('--cel-adaptation-height',r.height+'px');spacer.classList.add('is-pinned');pinned=true;}
              const slot=spacer.getBoundingClientRect();
              tabs.style.setProperty('--cel-adaptation-top',Math.max(0,h.bottom)+'px');
              tabs.style.setProperty('--cel-adaptation-left',slot.left+'px');
              tabs.style.setProperty('--cel-adaptation-width',slot.width+'px');
              tabs.classList.add('cel-adaptation-pinned');
              const height=tabs.getBoundingClientRect().height+'px';if(spacer.style.getPropertyValue('--cel-adaptation-height')!==height)spacer.style.setProperty('--cel-adaptation-height',height);
            };
            const schedule=()=>{if(!frame)frame=requestAnimationFrame(update);};
            window.addEventListener('scroll',schedule,{passive:true});window.addEventListener('resize',schedule,{passive:true});
            if(window.ResizeObserver){const ro=new ResizeObserver(schedule);ro.observe(header);ro.observe(tabs);ro.observe(panel);}
            new MutationObserver(schedule).observe(panel,{attributes:true,attributeFilter:['class']});
            schedule();
          };
          if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',setupAdaptationPin,{once:true});else requestAnimationFrame(setupAdaptationPin);
        }
        if(!wrap.querySelector('.cel-story-list-header')){
          const head=wrap.querySelector('h1'),file=url.pathname.split('/').pop();
          const direct=sel=>Array.from(wrap.children).filter(el=>el.matches(sel));
          const parts=direct('.cel-admin-crumb,h1,.page-title-action,.draft-story-back,.draft-story-topline,.draft-main-nav,.draft-compact-activity-head,.draft-list-tools,.draft-library-toolbar,.draft-activity-origin-tabs,.draft-character-status-tabs,.draft-library-search,.draft-pile-toolbar,.draft-trash-corner,.cel-workshop-tabs-row,.cel-admin-intro,.subsubsub,.nav-tab-wrapper,.wp-header-end');
          if(parts.length>1){
            const header=document.createElement('div');header.className='cel-page-header';parts[0].before(header);parts.forEach(el=>header.append(el));document.body.classList.add('cel-unified-header');
            const title=header.querySelector('h1'),actions=Array.from(header.children).filter(el=>el.matches('.page-title-action'));
            if(title&&actions.length){const row=document.createElement('div');row.className='cel-header-title-row';title.before(row);row.append(title,...actions);}
            if(page==='cel-organisation-activities'){
              const originTabs=header.querySelector('.draft-activity-origin-tabs'),trash=header.querySelector('.draft-trash-corner');
              if(originTabs&&trash){const row=document.createElement('div');row.className='cel-activity-tabs-row';originTabs.before(row);row.append(originTabs,trash);}

              const tabs=wrap.querySelector('.draft-activity-editor-tabs'),form=tabs?.closest('form');
              if(tabs&&form){
                const relocate=()=>{if(header.contains(tabs))return;const icons={info:'info-outline',category:'tag',stories:'book-alt',files:'media-default'};tabs.querySelectorAll('button').forEach(b=>{const icon=document.createElement('span');icon.className='dashicons dashicons-'+(icons[b.dataset.activityEditorTab]||'admin-page');icon.setAttribute('aria-hidden','true');b.prepend(icon);});header.append(tabs);const sync=()=>wrap.style.setProperty('--cel-activity-header-height',header.offsetHeight+'px');sync();if(window.ResizeObserver)new ResizeObserver(sync).observe(header);};
                if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',relocate,{once:true});else relocate();
              }
            }
            if(detailHead){
              const setup=()=>{
                const character=!!characterHead,form=wrap.querySelector(character?'.draft-character-form':'.draft-independent-form');if(!form)return;
                const titleRow=detailHead.parentElement;
                titleRow.classList.add('cel-detail-title-row');
                if(character&&!header.contains(titleRow)){
                  // Keep the original portrait controls and form ownership intact.
                  if(!form.id)form.id='cel-character-edit-form';
                  titleRow.querySelectorAll('input,button,select,textarea').forEach(el=>el.setAttribute('form',form.id));
                  header.append(titleRow);
                }
                const source=character?[form.querySelector('#cel_f_prenom'),form.querySelector('#cel_f_nom')]:[form.querySelector('.draft-act-title-input')];
                if(source.every(Boolean)){
                  const holder=document.createElement('div');holder.className='cel-title-fields';detailHead.before(holder);detailHead.hidden=true;detailHead.classList.add('cel-title-mirror');
                  source.forEach((field,i)=>{const input=document.createElement('input');input.type='text';input.className='cel-editable-title';input.value=field.value;input.placeholder=character?(i?'Nom':'Prénom'):'Nom de l’activité';input.setAttribute('aria-label',input.placeholder);input.readOnly=field.readOnly||field.disabled;holder.append(input);
                    input.addEventListener('input',()=>{field.value=input.value;field.dispatchEvent(new Event('input',{bubbles:true}));});
                    input.addEventListener('change',()=>field.dispatchEvent(new Event('change',{bubbles:true})));
                    field.addEventListener('input',()=>{if(input.value!==field.value)input.value=field.value;});
                    const label=field.closest('label')||field.closest('.cel-field');if(label){label.hidden=true;label.style.setProperty('display','none','important');}else field.style.setProperty('display','none','important');
                  });
                }
                if(character){
                  const tabs=form.querySelector('.cel-form-tabs');if(tabs){
                    const icons={identite:'admin-users',caractere:'heart',album:'format-gallery',family:'groups',relations:'admin-links',publication:'admin-site',description:'edit-page',physique:'visibility'};
                    tabs.querySelectorAll('[role=tab]').forEach(b=>{if(!b.querySelector('.dashicons')){const icon=document.createElement('span');icon.className='dashicons dashicons-'+(icons[b.dataset.tab]||'admin-page');icon.setAttribute('aria-hidden','true');b.prepend(icon);}});
                    // Keep original buttons in the form for delegated handlers; header buttons forward clicks.
                    const copy=tabs.cloneNode(true);copy.classList.add('cel-detail-tabs');copy.querySelectorAll('button').forEach(b=>{b.removeAttribute('id');b.onclick=()=>tabs.querySelector('[data-tab="'+b.dataset.tab+'"]')?.click();});header.append(copy);
                    const sync=()=>copy.querySelectorAll('[data-tab]').forEach(b=>{const original=tabs.querySelector('[data-tab="'+b.dataset.tab+'"]');b.setAttribute('aria-selected',original?.getAttribute('aria-selected')||'false');b.classList.toggle('active',!!original?.classList.contains('active'));});
                    new MutationObserver(sync).observe(tabs,{subtree:true,attributes:true,attributeFilter:['aria-selected','class']});sync();tabs.style.setProperty('display','none','important');
                  }
                }
              };
              if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',setup,{once:true});else setup();
            }
            if(page==='celestin-design'){
              const tabs=wrap.querySelector('.cel-design-tabs'),form=tabs?.closest('form');
              if(tabs&&form){const sync=()=>tabs.style.setProperty('--cel-header-height',header.offsetHeight+'px');sync();if(window.ResizeObserver)new ResizeObserver(sync).observe(header);tabs.classList.add('cel-sticky-inner-tabs');}
            }
          }
        }
        })();
        </script>
        <?php
    }
    static function universe_parent($parent){
        if(in_array($_GET['page']??'',['cel-organisation-drafts','cel-organisation-activities','cel-organisation-characters'],true))return 'cel-organisation';
        if((get_current_screen()->post_type??'')==='cel_personnage')return 'cel-organisation';
        if(current_user_can('manage_options')&&empty(get_current_screen()->taxonomy)&&in_array(get_current_screen()->post_type??'',['cel_histoire','cel_coloriage'],true))return 'cel-organisation';
        if(($_GET['page']??'')==='cel-town')return 'cel-universe';
        if(in_array($_GET['page']??'',['celestin-design','celestin-news'],true))return 'cel-site-appearance';
        $screen=get_current_screen();
        if(!$screen)return $parent;
        if(in_array($screen->taxonomy??'',array_values(Celestin_Library::TAX),true))return 'cel-classification';
        if(isset(self::TYPES[$screen->post_type??'']))return 'cel-universe';
        return $parent;
    }
    static function universe_submenu($submenu){
        if(in_array($_GET['page']??'',['cel-organisation-drafts','cel-organisation-activities','cel-organisation-characters'],true))return sanitize_key($_GET['page']);
        if((get_current_screen()->post_type??'')==='cel_personnage')return 'cel-organisation-characters';
        if(current_user_can('manage_options')&&empty(get_current_screen()->taxonomy)){if((get_current_screen()->post_type??'')==='cel_histoire')return 'cel-organisation-drafts';if((get_current_screen()->post_type??'')==='cel_coloriage')return 'cel-organisation-activities';}
        if(in_array($_GET['page']??'',['celestin-design','cel-town','celestin-news'],true))return sanitize_key($_GET['page']);
        $screen=get_current_screen();
        if(!$screen)return $submenu;
        if(in_array($screen->taxonomy??'',array_values(Celestin_Library::TAX),true))return 'edit-tags.php?taxonomy='.$screen->taxonomy.'&post_type=cel_livre';
        if(isset(self::TYPES[$screen->post_type??'']))return 'edit.php?post_type='.$screen->post_type;
        return $submenu;
    }
    static function universe_dashboard(): void {
        echo '<div class="wrap"><h1 style="color:#633619;font-weight:800">L’univers de Célestin</h1><p>Retrouve et organise tous les contenus de ton univers.</p><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:18px;max-width:1200px;margin-top:24px">';
        foreach(['cel_livre','cel_histoire','cel_coloriage','cel_personnage','cel_lieu'] as $type){
            $object=get_post_type_object($type);if(!$object||!current_user_can($object->cap->edit_posts))continue;
            $count=wp_count_posts($type);
            if($type==='cel_personnage'||(current_user_can('manage_options')&&in_array($type,['cel_histoire','cel_coloriage'],true)))continue;
            if($type==='cel_lieu'&&current_user_can('manage_options'))echo '<section style="background:#fffdfa;border:1px solid #ead5bb;border-radius:16px;padding:22px;color:#633619"><h2>Fleuriville</h2><p>Présentation et carte de la ville</p><a class="button" href="'.esc_url(admin_url('admin.php?page=cel-town')).'">Gérer la carte</a> <a class="button" href="'.esc_url(admin_url('edit.php?post_type=cel_lieu')).'">Les lieux</a></section>';
            echo '<section style="background:#fffdfa;border:1px solid #ead5bb;border-radius:16px;padding:22px;color:#633619"><span class="dashicons '.esc_attr(self::TYPES[$type][2]).'" style="color:#e98932;font-size:28px;width:28px;height:28px"></span><h2>'.esc_html(self::TYPES[$type][0]).'</h2><p>'.absint($count->publish??0).' publié(s)</p><a class="button" href="'.esc_url(admin_url('edit.php?post_type='.$type)).'">Gérer</a> <a class="button" href="'.esc_url(admin_url('post-new.php?post_type='.$type)).'">Ajouter</a></section>';
        }
        echo '</div></div>';
    }
    static function classification_dashboard(): void {
        echo '<div class="wrap"><h1 style="color:#633619;font-weight:800">Catégories et classement</h1><p>Gère les classifications communes aux contenus depuis un seul endroit.</p><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:16px;max-width:1200px;margin-top:24px">';
        foreach(Celestin_Library::TAX as $key=>$taxonomy){
            $object=get_taxonomy($taxonomy);if(!$object||!current_user_can($object->cap->manage_terms))continue;
            echo '<section style="background:#fffdfa;border:1px solid #ead5bb;border-radius:16px;padding:22px;color:#633619"><h2>'.esc_html(Celestin_Library::LABELS[$key]).'</h2><a class="button" href="'.esc_url(admin_url('edit-tags.php?taxonomy='.$taxonomy.'&post_type=cel_livre')).'">Gérer</a></section>';
        }
        echo '</div></div>';
    }
    static function dashboard(): void {
        if (!current_user_can('manage_options')) return;
        echo '<div class="wrap"><h1>Célestin Core</h1><p>Gère les activités, livres, mini-histoires audio, personnages et lieux dans les menus WordPress.</p>';
        echo '<p>Pour sélectionner les contenus à afficher sur l’accueil, ouvre <a href="'.esc_url(admin_url('admin.php?page=celestin-news')).'">Nouveautés</a>.</p>';
        echo '<p>Version initiale : les visionneuses, le feuilletage, les relations entre contenus et la synchronisation audio/texte seront développés ultérieurement.</p></div>';
    }
    static function news($atts=[]): string {
        $atts = shortcode_atts(['nombre'=>3], (array) $atts, 'celestin_nouveautes');
        $n = max(1, min(12, (int)$atts['nombre']));
        $q = new WP_Query([
            'post_type'=>array_keys(self::TYPES), 'post_status'=>'publish',
            'posts_per_page'=>$n, 'meta_query'=>[['key'=>'_cel_en_nouveaute', 'value'=>'1']],
            'orderby'=>'date', 'order'=>'DESC'
        ]);
        ob_start();
        echo '<section class="celestin-news"><h2>Les nouveautés</h2><div class="celestin-news-grid">';
        while ($q->have_posts()) {
            $q->the_post();
            echo '<article class="celestin-news-card"><a href="' . esc_url(get_permalink()) . '">';
            if (has_post_thumbnail()) echo get_the_post_thumbnail(get_the_ID(), 'medium_large');
            echo '<h3>' . esc_html(get_the_title()) . '</h3><p>' .
                 esc_html(wp_trim_words(get_the_excerpt(), 17)) . '</p></a></article>';
        }
        if (!$q->post_count) echo '<p>Les prochaines nouveautés arrivent bientôt !</p>';
        echo '</div></section>';
        wp_reset_postdata();
        return (string)ob_get_clean();
    }
    static function styles(): void {
        wp_register_style('celestin-core', false, [], '0.4.3');
        wp_enqueue_style('celestin-core');
        wp_add_inline_style('celestin-core', '.celestin-news{max-width:1140px;margin:3rem auto;padding:0 1rem}.celestin-news-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1.5rem}.celestin-news-card{overflow:hidden;border-radius:18px;background:white;box-shadow:0 8px 24px #54371816}.celestin-news-card img{width:100%;aspect-ratio:4/3;object-fit:contain}.celestin-news-card h3,.celestin-news-card p{padding:0 1rem}.celestin-news-card a{color:inherit;text-decoration:none}@media(max-width:700px){.celestin-news-grid{grid-template-columns:1fr}}');
    }
    static function activate(): void { self::register(); flush_rewrite_rules(); }
    static function deactivate(): void { flush_rewrite_rules(); }
}
require_once __DIR__ . '/includes/home.php';
require_once __DIR__ . '/includes/news.php';
require_once __DIR__ . '/includes/library.php';
require_once __DIR__ . '/includes/fields.php';
require_once __DIR__ . '/includes/public.php';
require_once __DIR__ . '/includes/town.php';
require_once __DIR__ . '/includes/organisation.php';
require_once __DIR__ . '/includes/drafts.php';
require_once __DIR__ . '/includes/social-studio.php';
require_once __DIR__ . '/includes/review-app.php';
Celestin_Review_App::init();

/* Autosave only explicitly supported admin settings forms; never autosubmit publication or deletion. */
add_action('admin_footer',static function(){
 if(!current_user_can('manage_options'))return;
 echo <<<'HTML'
<script id="cel-settings-autosave">

document.addEventListener('DOMContentLoaded',()=>{
 const allowed=new Set(['celestin_save_design','cel_town_settings','cel_org_save']);
 for(const form of document.querySelectorAll('form')){
  const action=form.querySelector('input[name="action"]')?.value;
  if(!allowed.has(action))continue;
  const indicator=document.createElement('span');indicator.className='cel-settings-autosave';indicator.setAttribute('role','status');indicator.setAttribute('aria-live','polite');indicator.style.cssText='display:inline-block;margin:8px 12px;color:#75421f;font-size:12px';
  const button=form.querySelector('input[type="submit"],button[type="submit"],.button-primary');if(button)button.after(indicator);else form.append(indicator);
  const snapshot=()=>{const p=new URLSearchParams(new FormData(form));p.delete('new_task');p.delete('cel_active_tab');p.delete('_wp_http_referer');p.sort();return p;};
  let saved=snapshot().toString(),observed=saved,lastChange=0,lastError=0,busy=null,leaving=false,nativeSubmit=false;
  const show=(state,msg)=>{indicator.dataset.state=state;indicator.textContent=msg;indicator.style.color=state==='error'?'#b42328':state==='saved'?'#326b45':'#75421f';};
  show('ready',action==='cel_org_save'?'Enregistrement automatique des tâches existantes':'Enregistrement automatique · paramètres du site');
  async function flush(){
   if(busy){await busy;return flush();}
   const data=snapshot(),key=data.toString();if(key===saved)return true;
   data.set('cel_settings_complete','1');
   show('saving','Enregistrement…');
   busy=(async()=>{try{
    const response=await fetch(ajaxurl,{method:'POST',credentials:'same-origin',cache:'no-store',body:data});
    const result=await response.json();if(!response.ok||!result.success)throw Error(result.data?.message||'Enregistrement impossible');
    saved=key;lastError=0;show(saved===snapshot().toString()?'saved':'pending',saved===snapshot().toString()?'✓ Enregistré à '+new Date().toLocaleTimeString('fr-FR',{hour:'2-digit',minute:'2-digit'}):'Modifications à enregistrer…');return true;
   }catch(error){lastError=Date.now();show('error',error.message||'Enregistrement impossible');return false;}})();
   try{return await busy;}finally{busy=null;}
  }
  async function flushAll(){for(let i=0;i<8;i++){if(!await flush())return false;if(snapshot().toString()===saved)return true;}return false;}
  function observe(){if(leaving)return;const key=snapshot().toString();if(key!==observed){observed=key;lastChange=Date.now();if(key!==saved)show('pending','Modifications à enregistrer…');}if(key!==saved&&!busy&&Date.now()-lastChange>=1400&&Date.now()-lastError>=8000)void flush();}
  setInterval(observe,500);
  form.addEventListener('input',observe);form.addEventListener('change',observe);
  const hasNewTask=()=>!!form.querySelector('[name="new_task"]')?.value.trim();
  form.addEventListener('submit',async e=>{if(nativeSubmit)return;e.preventDefault();if(leaving)return;leaving=true;const submitter=e.submitter;try{
   if(!await flushAll())return;
   if(action==='cel_org_save'&&hasNewTask()){nativeSubmit=true;form.requestSubmit(submitter||undefined);}
  }finally{if(!nativeSubmit)leaving=false;}});
  window.addEventListener('beforeunload',e=>{if(!nativeSubmit&&(busy||snapshot().toString()!==saved||hasNewTask())){e.preventDefault();e.returnValue='';}});
 }
});

</script>
HTML;
});

Celestin_Core::init();
register_activation_hook(__FILE__, ['Celestin_Core','activate']);
register_deactivation_hook(__FILE__, ['Celestin_Core','deactivate']);


// Subtle orange accents, preserving the original admin themes and layout.
add_action('admin_footer', static function () {
    echo '<style id="celestin-admin-orange-accents">
    html body.wp-admin #wpbody-content .button.button-primary,
    html body.wp-admin #wpbody-content .cel-create-button,
    html body.wp-admin #wpbody-content .cel-drafts :is(.draft-list-tools,.draft-library-toolbar,.draft-library-search)>.button-primary {
        background:#E98932!important;border-color:#E98932!important;color:#fff!important;
    }
    html body.wp-admin #wpbody-content .button.button-primary:hover{background:#D57928!important;border-color:#D57928!important}
    html body.wp-admin #wpbody-content :is(.nav-tab-active,.draft-story-phase-tabs a.is-active,.draft-story-format-tabs a.is-active,.draft-subtab[aria-selected=true],.cel-design-tab.is-active,.draft-activity-origin-tabs a.is-active,.draft-activity-editor-tabs button[aria-selected=true],.draft-character-subtabs button[aria-selected=true],.draft-character-status-tabs a.is-active,.cel-form-tab[aria-selected=true],.cel-detail-tabs button.active,.subsubsub a.current,[role=tablist]>[role=tab][aria-selected=true]){
        background:#F6E1C9!important;color:#633619!important;
    }
    html body.wp-admin #wpbody-content :is(.nav-tab,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(:hover,:focus-visible){
        background:#978575!important;color:#FFFFFF!important;
    }
    html body.wp-admin #wpbody-content .draft-workspace-grid:not(.is-list) .draft-story-card:hover{
        border-color:#E98932!important;box-shadow:0 4px 14px rgba(233,137,50,.12)!important;
    }
    html body.wp-admin #wpbody-content :is(.cd-panel,.org-card):hover{border-color:#E98932!important}
    html body.wp-admin #wpbody-content :is(.draft-story-section-heading,.cd-panel>h2,.section-title) .dashicons{color:#E98932!important}

    /* Warm beige header surfaces, slightly darker than the workspace. */
    html body.wp-admin #wpbody-content :is(.cel-page-header,.cel-story-list-header,.cel-sticky-inner-tabs){
        background:#F7F4F2!important;
        border-bottom-color:#DED1CA!important;
    }
    
    html body.wp-admin #wpbody-content :is(.nav-tab,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(:hover,:focus-visible) :is(.dashicons,svg,small,span){color:#FFFFFF!important}

    /* Keep tab counters readable on taupe hover. */
    html body.wp-admin #wpbody-content :is(.nav-tab,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(:hover,:focus-visible) :is(small,.count,.draft-tab-count){
        background:#FFFFFF!important;color:#583219!important;
    }

    /* Warm near-white workspace background; keep existing cards and headers unchanged. */
    html body.wp-admin,html body.wp-admin #wpwrap,html body.wp-admin #wpcontent,
    html body.wp-admin #wpbody,html body.wp-admin #wpbody-content{background-color:#F4F0EC!important}

    /* Sidebar-only palettes. Never change workspace variables or page colors. */
    body.wp-admin{--cel-side-bg:#583219;--cel-side-ink:#FFF8EE;--cel-side-hover:#F1D9BF;--cel-side-hover-ink:#583219;--cel-side-line:#FFFFFF26;--cel-side-logo:brightness(0) invert(96%) sepia(9%) saturate(320%)}
    body.wp-admin[data-cel-sidebar=orange]{--cel-side-bg:#A85722;--cel-side-ink:#FFFFFF;--cel-side-hover:#FFF0E3;--cel-side-hover-ink:#A85722;--cel-side-line:#FFFFFF26;--cel-side-logo:brightness(0) invert(1)}
    body.wp-admin[data-cel-sidebar=beige]{--cel-side-bg:#D0AF8B;--cel-side-ink:#4A2917;--cel-side-hover:#F5E5D2;--cel-side-hover-ink:#79502C;--cel-side-line:#58321926;--cel-side-logo:brightness(0) saturate(100%) invert(16%) sepia(50%) saturate(1210%) hue-rotate(354deg)}
    html body.wp-admin #adminmenuback,html body.wp-admin #adminmenuwrap,html body.wp-admin #adminmenuwrap #adminmenu,html body.wp-admin #adminmenuwrap #adminmenu .wp-submenu{background:var(--cel-side-bg)!important}
    html body.wp-admin:not(.folded) #adminmenuwrap #adminmenu .cel-nav-group .wp-submenu{background:transparent!important}
    html body.wp-admin #adminmenuwrap #adminmenu,
    html body.wp-admin #adminmenuwrap #adminmenu :is(a,button,span,.wp-menu-name,.wp-menu-image,.wp-submenu-head,.dashicons,.cel-theme-picker),
    html body.wp-admin #adminmenuwrap #adminmenu .wp-menu-image:before,
    html body.wp-admin #adminmenuwrap #adminmenu .dashicons:before,
    html body.wp-admin #adminmenuwrap #adminmenu .collapse-button-icon:after{color:var(--cel-side-ink)!important}
    html body.wp-admin #adminmenuwrap #adminmenu .cel-sidebar-brand img{filter:var(--cel-side-logo)!important}
    html body.wp-admin #adminmenuwrap #adminmenu .cel-nav-group>a .wp-menu-image{opacity:1}
    html body.wp-admin #adminmenuwrap #adminmenu :is(li.current>a,li.wp-has-current-submenu:not(.cel-nav-group)>a,li>a:hover,li>a:focus-visible,.cel-site-classification-toggle:hover,.cel-site-classification-toggle:focus-visible,#collapse-button:hover,#cel-wp-section-toggle button:hover){
        background:var(--cel-side-hover)!important;color:var(--cel-side-hover-ink)!important;box-shadow:none!important;border-radius:8px;
    }
    html body.wp-admin #adminmenuwrap #adminmenu :is(li.current>a,li.wp-has-current-submenu:not(.cel-nav-group)>a,li>a:hover,li>a:focus-visible,.cel-site-classification-toggle:hover,.cel-site-classification-toggle:focus-visible,#collapse-button:hover,#cel-wp-section-toggle button:hover) :is(span,.wp-menu-name,.dashicons,.wp-menu-image),
    html body.wp-admin #adminmenuwrap #adminmenu :is(li.current>a,li.wp-has-current-submenu:not(.cel-nav-group)>a,li>a:hover,li>a:focus-visible,.cel-site-classification-toggle:hover,.cel-site-classification-toggle:focus-visible,#collapse-button:hover,#cel-wp-section-toggle button:hover) :is(.wp-menu-image,.dashicons):before,
    html body.wp-admin #adminmenuwrap #adminmenu #collapse-button:hover .collapse-button-icon:after{color:var(--cel-side-hover-ink)!important}
    html body.wp-admin #adminmenuwrap #adminmenu :is(.cel-nav-group,.cel-sidebar-brand,#cel-wp-section-toggle,.cel-theme-picker){border-color:var(--cel-side-line)!important}
    html body.wp-admin #adminmenuwrap #adminmenu .cel-theme-option{border:1px solid var(--cel-side-line)!important;box-shadow:inset 0 0 0 1px #58321920}
    html body.wp-admin #adminmenuwrap #adminmenu .cel-theme-option[aria-pressed=true]{outline:2px solid var(--cel-side-ink)!important;outline-offset:3px}

    /* Logo remains a link to the public site, without a hover background. */
    html body.wp-admin #adminmenuwrap #adminmenu .cel-sidebar-brand>a:is(:hover,:focus,:focus-visible,:active){
        background:transparent!important;box-shadow:none!important;color:var(--cel-side-ink)!important;
    }
    html body.wp-admin #adminmenuwrap #adminmenu .cel-sidebar-brand>a:is(:hover,:focus,:focus-visible,:active) img{
        filter:var(--cel-side-logo)!important;opacity:1!important;transform:none!important;
    }

    /* Navigation tab accents follow the selected sidebar hue without changing page surfaces. */
    body.wp-admin{--cel-tab-ink:#583219;--cel-tab-on:#FFFFFF}
    body.wp-admin[data-cel-sidebar=orange]{--cel-tab-ink:#88451B;--cel-tab-on:#FFFFFF}
    body.wp-admin[data-cel-sidebar=beige]{--cel-tab-ink:#79502C;--cel-tab-on:#4A2917}
    html body.wp-admin #wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]),
    html body.wp-admin #wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]) :is(.dashicons,svg,span,small){color:var(--cel-tab-ink)!important}
    html body.wp-admin #wpbody-content :is(.nav-tab-active,.draft-main-nav a.is-active,.draft-main-nav button.active,.draft-story-phase-tabs a.is-active,.draft-story-format-tabs a.is-active,.draft-subtab[aria-selected=true],.cel-design-tab.is-active,.draft-activity-origin-tabs a.is-active,.draft-activity-editor-tabs button[aria-selected=true],.draft-character-subtabs button[aria-selected=true],.draft-character-status-tabs a.is-active,.cel-form-tab[aria-selected=true],.cel-detail-tabs button.active,.subsubsub a.current,[role=tablist]>[role=tab][aria-selected=true]){background:var(--cel-side-bg)!important;color:var(--cel-tab-on)!important}
    html body.wp-admin #wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(:hover,:focus-visible){background:var(--cel-side-bg)!important;color:var(--cel-tab-on)!important}
    html body.wp-admin #wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(:hover,:focus-visible) :is(.dashicons,svg,span,small){color:var(--cel-tab-on)!important}
    html body.wp-admin #wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(:hover,:focus-visible) :is(small,.count,.draft-tab-count){background:var(--cel-side-hover)!important;color:var(--cel-tab-ink)!important}
    
    html body.wp-admin #wpbody-content :is(.nav-tab-active,.draft-main-nav a.is-active,.draft-main-nav button.active,.draft-story-phase-tabs a.is-active,.draft-story-format-tabs a.is-active,.draft-subtab[aria-selected=true],.cel-design-tab.is-active,.draft-activity-origin-tabs a.is-active,.draft-activity-editor-tabs button[aria-selected=true],.draft-character-subtabs button[aria-selected=true],.draft-character-status-tabs a.is-active,.cel-form-tab[aria-selected=true],.cel-detail-tabs button.active,.subsubsub a.current,[role=tablist]>[role=tab][aria-selected=true]) :is(.dashicons,svg,span,small){color:var(--cel-tab-on)!important}
    html body.wp-admin #wpbody-content :is(.nav-tab-active,.draft-main-nav a.is-active,.draft-main-nav button.active,.draft-story-phase-tabs a.is-active,.draft-story-format-tabs a.is-active,.draft-subtab[aria-selected=true],.cel-design-tab.is-active,.draft-activity-origin-tabs a.is-active,.draft-activity-editor-tabs button[aria-selected=true],.draft-character-subtabs button[aria-selected=true],.draft-character-status-tabs a.is-active,.cel-form-tab[aria-selected=true],.cel-detail-tabs button.active,.subsubsub a.current,[role=tablist]>[role=tab][aria-selected=true]) :is(small,.count,.draft-tab-count){background:var(--cel-side-hover)!important;color:var(--cel-tab-ink)!important}

    /* Editable header titles and audio playback follow the selected sidebar palette. */
    html body.wp-admin #wpbody-content .cel-page-header :is(.cel-editable-title,#cel-draft-title){
        border-bottom:1px solid #79502C!important;
        box-shadow:none!important;
    }
    html body.wp-admin #wpbody-content .cel-page-header :is(.cel-editable-title,#cel-draft-title):is(:hover,:focus,:focus-visible){
        border-bottom-color:#79502C!important;
        box-shadow:0 1px 0 #79502C!important;
    }
    html body.wp-admin #wpbody-content .cel-page-header .draft-quick-play{
        background:var(--cel-side-bg)!important;color:var(--cel-tab-on)!important;
    }
    html body.wp-admin #wpbody-content .cel-page-header .draft-quick-play .dashicons{color:inherit!important}
    html body.wp-admin #wpbody-content .cel-page-header .draft-quick-play:hover{
        background:var(--cel-side-hover)!important;color:var(--cel-side-hover-ink)!important;
    }
    html body.wp-admin #wpbody-content .cel-page-header .draft-quick-play:focus-visible{
        outline:2px solid var(--cel-side-bg)!important;outline-offset:3px;
    }

    /* Header progress chips and secondary controls share the sidebar accent.
       Keep semantic validation/error colors and the existing compact layout. */
    html body.wp-admin #wpbody-content .cel-page-header :is(.draft-format-icon,.draft-compact-head-progress){
        box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--cel-side-bg) 35%,transparent)!important;
    }
    html body.wp-admin #wpbody-content .cel-page-header :is(.draft-format-icon:not([data-tone]),.draft-format-icon[data-tone=neutral],.draft-format-icon[data-tone=gray],.draft-format-icon[data-tone=orange],.draft-compact-head-progress){
        color:var(--cel-tab-ink)!important;
        background:color-mix(in srgb,var(--cel-side-bg) 9%,#fff)!important;
    }
    html body.wp-admin #wpbody-content .cel-page-header .button:not(.button-primary):not(.button-link-delete):not(.draft-quick-play){
        border-width:2px!important;border-color:color-mix(in srgb,var(--cel-side-bg) 55%,#E7D9C9)!important;color:var(--cel-tab-ink)!important;
    }
    html body.wp-admin #wpbody-content .cel-page-header .button:not(.button-primary):not(.button-link-delete):not(.draft-quick-play) .dashicons{color:inherit!important}
    html body.wp-admin #wpbody-content .cel-page-header .button:not(.button-primary):not(.button-link-delete):not(.draft-quick-play):is(:hover,:focus-visible){
        background:var(--cel-side-bg)!important;border-color:var(--cel-side-bg)!important;color:var(--cel-tab-on)!important;
    }

    /* Terracotta theme: align the remaining interactive orange accents without changing other themes or the public site. */
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content .button.button-primary,
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content .cel-create-button,
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content .cel-drafts :is(.draft-list-tools,.draft-library-toolbar,.draft-library-search)>.button-primary{
        background:var(--cel-side-bg)!important;border-color:var(--cel-side-bg)!important;color:#fff!important;
    }
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content .button.button-primary:hover{background:#89451A!important;border-color:#89451A!important}
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content :is(.draft-story-section-heading,.cd-panel>h2,.section-title) .dashicons{color:var(--cel-tab-ink)!important}
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content .draft-workspace-grid:not(.is-list) .draft-story-card:hover{border-color:var(--cel-side-bg)!important;box-shadow:0 4px 14px #A857221F!important}
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content :is(.cd-panel,.org-card):hover{border-color:var(--cel-side-bg)!important}

    /* Save bar: match all three sidebar themes and reinforce the existing outline. */
    html body.wp-admin #wpbody-content .cel-drafts .draft-savebar{
        border-width:2px!important;
        border-color:color-mix(in srgb,var(--cel-side-bg) 35%,#E6DDD3)!important;
    }
    html body.wp-admin #wpbody-content .cel-drafts .draft-savebar .draft-save-actions .button.button-primary{
        background:var(--cel-side-bg)!important;
        border:2px solid var(--cel-side-bg)!important;
        color:var(--cel-tab-on)!important;
        text-shadow:none!important;
    }
    html body.wp-admin #wpbody-content .cel-drafts .draft-savebar .draft-save-actions .button.button-primary:is(:hover,:focus-visible){
        background:var(--cel-side-hover)!important;
        border-color:var(--cel-side-bg)!important;
        color:var(--cel-side-hover-ink)!important;
    }

    /* Soft right-facing shadow on the visible sidebar, for all three themes. */
    html body.wp-admin #adminmenuback{box-shadow:none!important}
    html body.wp-admin #adminmenuwrap{z-index:300!important;box-shadow:5px 0 10px -2px rgba(88,50,25,.32),2px 0 4px rgba(88,50,25,.15)!important}

    /* Adaptation navigation is a separate card, not part of the editing surface. */
    html body.wp-admin #wpbody-content .cel-drafts .draft-book-panel #cel-adaptation-fields,
    html body.wp-admin #wpbody-content .cel-drafts .draft-audio-panel:not(.draft-book-panel) .draft-stable-header.draft-audio-header{
        background:transparent!important;border:0!important;box-shadow:none!important;padding:0!important;
    }
    html body.wp-admin #wpbody-content .cel-drafts .draft-audio-panel .draft-adaptation-nav{
        display:flex!important;align-items:center!important;flex-wrap:wrap;
        background:#fff!important;border:1px solid #E6DDD3!important;border-top:0!important;border-radius:0 0 12px 12px!important;
        box-shadow:0 3px 5px -2px rgba(80,52,30,.075)!important;
        padding:10px 12px!important;margin:-1px 0 14px!important;box-sizing:border-box;
    }
    html body.wp-admin #wpbody-content .cel-drafts .draft-audio-panel .draft-adaptation-nav>.cel-adaptation-stop{
        margin-left:auto!important;
    }
    html body.wp-admin #wpbody-content .cel-drafts .draft-book-panel #cel-adaptation-fields>.draft-subpanel:not([hidden]),
    html body.wp-admin #wpbody-content .cel-drafts .draft-book-panel #cel-adaptation-fields>.draft-book-workspace,
    html body.wp-admin #wpbody-content .cel-drafts .draft-audio-panel:not(.draft-book-panel) .draft-audio-header>.draft-heading{
        background:#fff;border:1px solid #E6DDD3;border-radius:12px;box-sizing:border-box;padding:16px;
    }
    html body.wp-admin #wpbody-content .cel-drafts .draft-book-panel #cel-adaptation-fields>.draft-book-workspace:not(:has(#cel-book-interface>*)){
        padding:0;border:0;background:transparent;
    }

    /* Shared interior hover: exactly the same light surface and ink as the sidebar.
       The selected state stays solid when not hovered; semantic statuses stay intact. */
    html body.wp-admin #wpbody-content#wpbody-content :is(button:not([disabled]),.button:not(.disabled):not([disabled]),input[type=button]:not([disabled]),input[type=submit]:not([disabled]),[role=button]:not([aria-disabled=true]),.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible){
        background:var(--cel-side-hover)!important;
        color:var(--cel-side-hover-ink)!important;
        border-color:var(--cel-side-hover-ink)!important;
        text-shadow:none!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content :is(button:not([disabled]),.button:not(.disabled):not([disabled]),input[type=button]:not([disabled]),input[type=submit]:not([disabled]),[role=button]:not([aria-disabled=true]),.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible) :is(.dashicons,svg,span,small){color:inherit!important}
    html body.wp-admin #wpbody-content#wpbody-content :is(button:not([disabled]),.button:not(.disabled):not([disabled]),input[type=button]:not([disabled]),input[type=submit]:not([disabled]),[role=button]:not([aria-disabled=true]),.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible) :is(small,.count,.draft-tab-count){
        background:var(--cel-side-bg)!important;color:var(--cel-tab-on)!important;
    }
    /* Use one medium weight for labels in all tab states, with no hover layout shift. */
    html body.wp-admin #wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]),
    html body.wp-admin #wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]) :is(span:not(.dashicons),strong,b,small){
        font-weight:500!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content :is(.button,input[type=button],input[type=submit],.cel-create-button){
        font-weight:500!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content :is(.cel-page-header h1,.cel-story-list-header h1,.wrap>h1,.wp-heading-inline){
        font-weight:600!important;
    }
    /* Dialog buttons use the same hover as the surrounding admin pages. */
    html body.wp-admin dialog :is(button,.button,input[type=submit]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible){
        background:var(--cel-side-hover)!important;color:var(--cel-side-hover-ink)!important;border-color:var(--cel-side-hover-ink)!important;
    }
    html body.wp-admin dialog :is(button,.button,input[type=submit]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible) .dashicons{color:inherit!important}

    /* Fourth sidebar palette: muted terracotta. Shared interactive states use these variables. */
    body.wp-admin[data-cel-sidebar=apricot]{
        --cel-side-bg:#B67C5D;--cel-side-ink:#352117;
        --cel-side-hover:#E4C9B9;--cel-side-hover-ink:#583219;
        --cel-side-line:#58321926;
        --cel-side-logo:brightness(0) saturate(100%) invert(16%) sepia(50%) saturate(1210%) hue-rotate(354deg);
        --cel-tab-ink:#79502C;--cel-tab-on:#352117;
    }
    html body.wp-admin #adminmenuwrap #adminmenu .cel-theme-options{flex-wrap:wrap}
    html body.wp-admin[data-cel-sidebar=apricot] #wpbody-content .button.button-primary,
    html body.wp-admin[data-cel-sidebar=apricot] #wpbody-content .cel-create-button,
    html body.wp-admin[data-cel-sidebar=apricot] #wpbody-content .cel-drafts :is(.draft-list-tools,.draft-library-toolbar,.draft-library-search)>.button-primary{
        background:var(--cel-side-bg)!important;border-color:var(--cel-side-bg)!important;color:var(--cel-tab-on)!important;
    }
    html body.wp-admin[data-cel-sidebar=apricot] #wpbody-content .button.button-primary:is(:hover,:focus-visible),
    html body.wp-admin[data-cel-sidebar=apricot] #wpbody-content .cel-create-button:is(:hover,:focus-visible){
        background:var(--cel-side-hover)!important;border-color:var(--cel-side-hover-ink)!important;color:var(--cel-side-hover-ink)!important;
    }
    html body.wp-admin[data-cel-sidebar=apricot] #wpbody-content :is(.draft-story-section-heading,.cd-panel>h2,.section-title) .dashicons{color:var(--cel-tab-ink)!important}
    html body.wp-admin[data-cel-sidebar=apricot] #wpbody-content .draft-workspace-grid:not(.is-list) .draft-story-card:hover{border-color:var(--cel-side-bg)!important;box-shadow:0 4px 14px #B67C5D1F!important}
    html body.wp-admin[data-cel-sidebar=apricot] #wpbody-content :is(.cd-panel,.org-card):hover{border-color:var(--cel-side-bg)!important}

    /* Keep hover subtle, with no heavy outline or font-weight jump.
       Selected tabs remain visually distinct while hovered. */
    html body.wp-admin #wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):not(:is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page])):not(:disabled):not([aria-disabled=true]):hover{
        background:var(--cel-side-hover)!important;color:var(--cel-side-hover-ink)!important;
        border-color:transparent!important;box-shadow:none!important;font-weight:500!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):not(:is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page])):not(:disabled):not([aria-disabled=true]):hover :is(.dashicons,svg,span){color:inherit!important}
    html body.wp-admin #wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page]):not(:disabled):hover{
        background:var(--cel-side-bg)!important;color:var(--cel-tab-on)!important;
        border-color:transparent!important;box-shadow:none!important;font-weight:500!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page]):not(:disabled):hover :is(.dashicons,svg,span){color:inherit!important}
    html body.wp-admin #wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page]):not(:disabled):hover :is(small,.count,.draft-tab-count){background:var(--cel-side-hover)!important;color:var(--cel-side-hover-ink)!important}


    /* Sidebar-specific muted terracotta states: local variable prevents older high-specificity
       navigation rules from reusing the brown interior hover. */
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu{
        --cel-side-hover:#D5AA92;
        --cel-side-hover-ink:#583219;
    }
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu#adminmenu :is(li>a:hover,li>a:focus-visible,.cel-site-classification-toggle:hover,.cel-site-classification-toggle:focus-visible,#collapse-button:hover,#cel-wp-section-toggle button:hover){
        background:#D5AA92!important;color:#583219!important;box-shadow:none!important;
    }
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu#adminmenu :is(li.current>a,li.wp-has-current-submenu:not(.cel-nav-group)>a){
        background:#F0DBCE!important;color:#583219!important;box-shadow:none!important;
    }
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu#adminmenu :is(li.current>a,li.wp-has-current-submenu:not(.cel-nav-group)>a):is(:hover,:focus-visible){
        background:#F0DBCE!important;color:#583219!important;box-shadow:none!important;
    }
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu#adminmenu .cel-sidebar-brand>a:is(:hover,:focus,:focus-visible,:active){
        background:transparent!important;box-shadow:none!important;
    }

    /* Outlined audio play control: fixed brown ink, no fill; shadow only on hover. */
    html body.wp-admin #wpbody-content#wpbody-content#wpbody-content .cel-drafts .draft-quick-play:not(:disabled){
        background:transparent!important;color:#79502C!important;border:1px solid #79502C!important;
        box-shadow:none!important;border-radius:50%!important;box-sizing:border-box;
    }
    html body.wp-admin #wpbody-content#wpbody-content#wpbody-content .cel-drafts .draft-quick-play:not(:disabled):is(:hover,:focus-visible){
        background:transparent!important;color:#79502C!important;border-color:#79502C!important;
        box-shadow:0 2px 6px rgba(88,50,25,.24)!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content#wpbody-content .cel-drafts .draft-quick-play:not(:disabled) .dashicons{
        color:#79502C!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content#wpbody-content .cel-drafts .draft-quick-play:focus-visible{
        outline:2px solid #79502C!important;outline-offset:3px;
    }

    /* Logo remains transparent in every interaction state and all sidebar themes. */
    html body.wp-admin #adminmenuwrap #adminmenu#adminmenu#adminmenu .cel-sidebar-brand>a,
    html body.wp-admin #adminmenuwrap #adminmenu#adminmenu#adminmenu .cel-sidebar-brand>a:is(:hover,:focus,:focus-visible,:active),
    html body.wp-admin #adminmenuwrap #adminmenu#adminmenu#adminmenu .cel-sidebar-brand .cel-brand-toggle:is(:hover,:active){
        background:transparent!important;background-image:none!important;box-shadow:none!important;
        opacity:1!important;transform:none!important;
    }
    html body.wp-admin #adminmenuwrap #adminmenu#adminmenu#adminmenu .cel-sidebar-brand>a:focus-visible{
        outline:2px solid var(--cel-side-ink)!important;outline-offset:3px;
    }
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu .cel-sidebar-brand{
        --cel-side-logo:url(#cel-logo-powder-ink);
        --cel-side-ink:#352117;
        --cel-side-hover-ink:#352117;
    }
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu#adminmenu#adminmenu .cel-sidebar-brand>a img,
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu#adminmenu#adminmenu .cel-sidebar-brand>a:is(:hover,:focus,:focus-visible,:active) img{
        filter:url(#cel-logo-powder-ink)!important;opacity:1!important;transform:none!important;
    }

    /* Continuous workspace surface: sticky header with only a fine divider. */
    html body.wp-admin #wpbody-content#wpbody-content :is(.cel-page-header,.cel-story-list-header,.cel-sticky-inner-tabs){
        background:#E6DDD6!important;
        border-bottom:1px solid #D8CCC3!important;
        box-shadow:none!important;
        border-radius:0!important;
        margin-bottom:0!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content :is(.cel-page-header,.cel-story-list-header)~.draft-workspace-grid{
        margin-top:8px!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content :is(.cel-page-header,.cel-story-list-header)+:is(form,.draft-workspace-grid,.draft-editor,.draft-story-form,.draft-form,.cd-panel,.cel-drafts){
        margin-top:6px!important;
    }

    /* Join the sticky header to the editor card, not merely its surrounding canvas. */
    html body.wp-admin #wpbody-content#wpbody-content .cel-drafts>.cel-page-header{
        margin-bottom:0!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content .cel-drafts>.cel-page-header~.draft-panel{
        margin-top:0!important;
        border-top:0!important;
        border-top-left-radius:0!important;
        border-top-right-radius:0!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content .cel-drafts>.cel-page-header~.draft-panel>form#cel-story-edit-form{
        margin-top:0!important;
        padding-top:0!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content .cel-drafts>.cel-page-header~.draft-panel>form#cel-story-edit-form>.draft-stable-header.is-writing:not(.draft-audio-header){
        margin-top:0!important;border-top:0!important;
        border-top-left-radius:0!important;border-top-right-radius:0!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content .cel-drafts>.cel-page-header~.draft-panel>form#cel-story-edit-form>.draft-heading:first-of-type{
        margin-top:0!important;
    }

    /* Powdered theme: identical terracotta fill and off-white ink for selected and hovered interior controls. */
    body.wp-admin[data-cel-sidebar=apricot]{
        --cel-side-hover:#B67C5D;
        --cel-side-hover-ink:#F7EFE8;
        --cel-tab-on:#F7EFE8;
    }
    html body.wp-admin[data-cel-sidebar=apricot] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab],.button:not(.disabled),button:not([disabled]),input[type=button],input[type=submit],[role=button]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not(.draft-quick-play):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible),
    html body.wp-admin[data-cel-sidebar=apricot] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page]){
        background:#B67C5D!important;color:#F7EFE8!important;
        border-color:transparent!important;box-shadow:none!important;text-shadow:none!important;
        font-weight:500!important;
    }
    html body.wp-admin[data-cel-sidebar=apricot] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab],.button:not(.disabled),button:not([disabled]),input[type=button],input[type=submit],[role=button]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not(.draft-quick-play):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible) :is(.dashicons,svg,span,small),
    html body.wp-admin[data-cel-sidebar=apricot] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page]) :is(.dashicons,svg,span,small){
        color:#F7EFE8!important;
    }
    html body.wp-admin[data-cel-sidebar=apricot] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab],.button:not(.disabled),button:not([disabled]),input[type=button],input[type=submit],[role=button]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not(.draft-quick-play):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible) :is(.count,.draft-tab-count,small),
    html body.wp-admin[data-cel-sidebar=apricot] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page]) :is(.count,.draft-tab-count,small){
        background:#F7EFE8!important;color:#352117!important;
    }
    /* Preserve outlined play button and independent sidebar palette. */
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu{
        --cel-side-hover:#D5AA92;--cel-side-hover-ink:#583219;
    }

    /* Header estimate settings: fine outline and transparent resting surface. */
    html body.wp-admin #wpbody-content#wpbody-content .cel-page-header .cel-estimate .button:not(.button-primary){
        background:transparent!important;
        border-width:1px!important;
        border-style:solid!important;
        border-color:color-mix(in srgb,var(--cel-side-bg) 55%,#DED1CA)!important;
        box-shadow:none!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content#wpbody-content#wpbody-content .cel-page-header .cel-estimate .button:not(.button-primary):is(:hover,:focus-visible){
        background:var(--cel-side-bg)!important;
        border-width:1px!important;border-color:var(--cel-side-bg)!important;
        color:var(--cel-tab-on)!important;box-shadow:none!important;
    }

    /* Stronger section dividers, without adding borders around navigation items. */
    html body.wp-admin #adminmenuwrap #adminmenu :is(.cel-nav-group,.cel-sidebar-brand){
        border-bottom-width:2px!important;
        border-bottom-style:solid!important;
        border-bottom-color:color-mix(in srgb,var(--cel-side-ink) 24%,transparent)!important;
    }
    html body.wp-admin #adminmenuwrap #adminmenu :is(#cel-wp-section-toggle,.cel-theme-picker){
        border-top-width:2px!important;
        border-top-style:solid!important;
        border-top-color:color-mix(in srgb,var(--cel-side-ink) 24%,transparent)!important;
    }


    /* Two-tone powdered sidebar: retain the original terracotta for the brand,
       while the navigation uses a lighter clay surface. Interior accents stay unchanged. */
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuback,
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap,
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu,
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu .wp-submenu{
        background:#DAB7A3!important;
    }
    html body.wp-admin[data-cel-sidebar=apricot]:not(.folded) #adminmenuwrap #adminmenu .cel-nav-group .wp-submenu{
        background:transparent!important;
    }
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu .cel-sidebar-brand{
        background:#B67C5D!important;
        margin-left:0!important;margin-right:0!important;
        padding-left:16px;padding-right:16px;
        border-bottom-color:color-mix(in srgb,#352117 24%,transparent)!important;
    }
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu{
        --cel-side-hover:#E8CFC0;--cel-side-hover-ink:#352117;
    }
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu#adminmenu :is(li>a:hover,li>a:focus-visible,.cel-site-classification-toggle:hover,.cel-site-classification-toggle:focus-visible,#collapse-button:hover,#cel-wp-section-toggle button:hover){
        background:#E8CFC0!important;color:#352117!important;
    }
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu#adminmenu :is(li.current>a,li.wp-has-current-submenu:not(.cel-nav-group)>a),
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu#adminmenu :is(li.current>a,li.wp-has-current-submenu:not(.cel-nav-group)>a):is(:hover,:focus-visible){
        background:#F5E7DE!important;color:#352117!important;
    }

    /* Flush brand header: remove the pale strip above the darker logo panel. */
    html body.wp-admin[data-cel-sidebar=apricot]:not(.folded) #adminmenuwrap #adminmenu:has(>.cel-sidebar-brand){
        padding-top:0!important;
        margin-top:0!important;
    }
    html body.wp-admin[data-cel-sidebar=apricot] #adminmenuwrap #adminmenu>.cel-sidebar-brand{
        margin-top:0!important;
        border-top:0!important;
    }
    html body.wp-admin[data-cel-sidebar=apricot]:not(.folded) #adminmenuwrap:has(#adminmenu>.cel-sidebar-brand){
        padding-top:0!important;
        border-top:0!important;
    }

    /* Golden orange palette: dark ink for readable text on the light accent. */
    body.wp-admin[data-cel-sidebar=orange]{
        --cel-side-bg:#F5C06A;--cel-side-ink:#352117;
        --cel-side-line:#35211726;--cel-side-logo:url(#cel-logo-powder-ink);
        --cel-tab-ink:#79502C;--cel-tab-on:#352117;
    }
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content .button.button-primary,
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content .cel-create-button,
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content .cel-drafts :is(.draft-list-tools,.draft-library-toolbar,.draft-library-search)>.button-primary{
        background:#F5C06A!important;border-color:#F5C06A!important;color:#352117!important;
    }
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content .draft-workspace-grid:not(.is-list) .draft-story-card:hover{
        border-color:#F5C06A!important;box-shadow:0 4px 14px #F5C06A1F!important;
    }
    html body.wp-admin[data-cel-sidebar=orange] #adminmenuwrap #adminmenu#adminmenu#adminmenu .cel-sidebar-brand>a img,
    html body.wp-admin[data-cel-sidebar=orange] #adminmenuwrap #adminmenu#adminmenu#adminmenu .cel-sidebar-brand>a:is(:hover,:focus,:focus-visible,:active) img{
        filter:url(#cel-logo-powder-ink)!important;
    }
    /* Golden theme: identical golden fill and dark brown ink for selected and hovered interior controls. */
    body.wp-admin[data-cel-sidebar=orange]{
        --cel-side-hover:#F5C06A;
        --cel-side-hover-ink:#352117;
        --cel-tab-on:#352117;
    }
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab],.button:not(.disabled),button:not([disabled]),input[type=button],input[type=submit],[role=button]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not(.draft-quick-play):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible),
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page]){
        background:#F5C06A!important;color:#352117!important;
        border-color:transparent!important;box-shadow:none!important;text-shadow:none!important;
        font-weight:500!important;
    }
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab],.button:not(.disabled),button:not([disabled]),input[type=button],input[type=submit],[role=button]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not(.draft-quick-play):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible) :is(.dashicons,svg,span,small),
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page]) :is(.dashicons,svg,span,small){
        color:#352117!important;
    }
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab],.button:not(.disabled),button:not([disabled]),input[type=button],input[type=submit],[role=button]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not(.draft-quick-play):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible) :is(.count,.draft-tab-count,small),
    html body.wp-admin[data-cel-sidebar=orange] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page]) :is(.count,.draft-tab-count,small){
        background:#FFF3DB!important;color:#352117!important;
    }
    /* Two-tone golden sidebar: retain the golden orange for the brand,
       while the navigation uses a lighter clay surface. Interior accents stay unchanged. */
    html body.wp-admin[data-cel-sidebar=orange] #adminmenuback,
    html body.wp-admin[data-cel-sidebar=orange] #adminmenuwrap,
    html body.wp-admin[data-cel-sidebar=orange] #adminmenuwrap #adminmenu,
    html body.wp-admin[data-cel-sidebar=orange] #adminmenuwrap #adminmenu .wp-submenu{
        background:#F9DEAF!important;
    }
    html body.wp-admin[data-cel-sidebar=orange]:not(.folded) #adminmenuwrap #adminmenu .cel-nav-group .wp-submenu{
        background:transparent!important;
    }
    html body.wp-admin[data-cel-sidebar=orange] #adminmenuwrap #adminmenu .cel-sidebar-brand{
        background:#F5C06A!important;
        margin-left:0!important;margin-right:0!important;
        padding-left:16px;padding-right:16px;
        border-bottom-color:color-mix(in srgb,#352117 24%,transparent)!important;
    }
    html body.wp-admin[data-cel-sidebar=orange] #adminmenuwrap #adminmenu{
        --cel-side-hover:#FCE8C7;--cel-side-hover-ink:#352117;
    }
    html body.wp-admin[data-cel-sidebar=orange] #adminmenuwrap #adminmenu#adminmenu :is(li>a:hover,li>a:focus-visible,.cel-site-classification-toggle:hover,.cel-site-classification-toggle:focus-visible,#collapse-button:hover,#cel-wp-section-toggle button:hover){
        background:#FCE8C7!important;color:#352117!important;
    }
    html body.wp-admin[data-cel-sidebar=orange] #adminmenuwrap #adminmenu#adminmenu :is(li.current>a,li.wp-has-current-submenu:not(.cel-nav-group)>a),
    html body.wp-admin[data-cel-sidebar=orange] #adminmenuwrap #adminmenu#adminmenu :is(li.current>a,li.wp-has-current-submenu:not(.cel-nav-group)>a):is(:hover,:focus-visible){
        background:#FFF3DB!important;color:#352117!important;
    }

    /* Flush brand header: remove the pale strip above the darker logo panel. */
    html body.wp-admin[data-cel-sidebar=orange]:not(.folded) #adminmenuwrap #adminmenu:has(>.cel-sidebar-brand){
        padding-top:0!important;
        margin-top:0!important;
    }
    html body.wp-admin[data-cel-sidebar=orange] #adminmenuwrap #adminmenu>.cel-sidebar-brand{
        margin-top:0!important;
        border-top:0!important;
    }
    html body.wp-admin[data-cel-sidebar=orange]:not(.folded) #adminmenuwrap:has(#adminmenu>.cel-sidebar-brand){
        padding-top:0!important;
        border-top:0!important;
    }

    /* Fox orange palette: dark ink for readable text on the light accent. */
    body.wp-admin[data-cel-sidebar=fox-orange]{
        --cel-side-bg:#F4A552;--cel-side-ink:#352117;
        --cel-side-line:#35211726;--cel-side-logo:url(#cel-logo-powder-ink);
        --cel-tab-ink:#79502C;--cel-tab-on:#352117;
    }
    html body.wp-admin[data-cel-sidebar=fox-orange] #wpbody-content .button.button-primary,
    html body.wp-admin[data-cel-sidebar=fox-orange] #wpbody-content .cel-create-button,
    html body.wp-admin[data-cel-sidebar=fox-orange] #wpbody-content .cel-drafts :is(.draft-list-tools,.draft-library-toolbar,.draft-library-search)>.button-primary{
        background:#F4A552!important;border-color:#F4A552!important;color:#352117!important;
    }
    html body.wp-admin[data-cel-sidebar=fox-orange] #wpbody-content .draft-workspace-grid:not(.is-list) .draft-story-card:hover{
        border-color:#F4A552!important;box-shadow:0 4px 14px #F4A5521F!important;
    }
    html body.wp-admin[data-cel-sidebar=fox-orange] #adminmenuwrap #adminmenu#adminmenu#adminmenu .cel-sidebar-brand>a img,
    html body.wp-admin[data-cel-sidebar=fox-orange] #adminmenuwrap #adminmenu#adminmenu#adminmenu .cel-sidebar-brand>a:is(:hover,:focus,:focus-visible,:active) img{
        filter:url(#cel-logo-powder-ink)!important;
    }
    /* Fox orange theme: identical orange fill and dark brown ink for selected and hovered interior controls. */
    body.wp-admin[data-cel-sidebar=fox-orange]{
        --cel-side-hover:#F4A552;
        --cel-side-hover-ink:#352117;
        --cel-tab-on:#352117;
    }
    html body.wp-admin[data-cel-sidebar=fox-orange] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab],.button:not(.disabled),button:not([disabled]),input[type=button],input[type=submit],[role=button]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not(.draft-quick-play):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible),
    html body.wp-admin[data-cel-sidebar=fox-orange] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page]){
        background:#F4A552!important;color:#352117!important;
        border-color:transparent!important;box-shadow:none!important;text-shadow:none!important;
        font-weight:500!important;
    }
    html body.wp-admin[data-cel-sidebar=fox-orange] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab],.button:not(.disabled),button:not([disabled]),input[type=button],input[type=submit],[role=button]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not(.draft-quick-play):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible) :is(.dashicons,svg,span,small),
    html body.wp-admin[data-cel-sidebar=fox-orange] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page]) :is(.dashicons,svg,span,small){
        color:#352117!important;
    }
    html body.wp-admin[data-cel-sidebar=fox-orange] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab],.button:not(.disabled),button:not([disabled]),input[type=button],input[type=submit],[role=button]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not(.draft-quick-play):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible) :is(.count,.draft-tab-count,small),
    html body.wp-admin[data-cel-sidebar=fox-orange] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page]) :is(.count,.draft-tab-count,small){
        background:#FFF0E1!important;color:#352117!important;
    }
    /* Two-tone fox orange sidebar: retain the fox orange for the brand,
       while the navigation uses a lighter clay surface. Interior accents stay unchanged. */
    html body.wp-admin[data-cel-sidebar=fox-orange] #adminmenuback,
    html body.wp-admin[data-cel-sidebar=fox-orange] #adminmenuwrap,
    html body.wp-admin[data-cel-sidebar=fox-orange] #adminmenuwrap #adminmenu,
    html body.wp-admin[data-cel-sidebar=fox-orange] #adminmenuwrap #adminmenu .wp-submenu{
        background:#F8CDA0!important;
    }
    html body.wp-admin[data-cel-sidebar=fox-orange]:not(.folded) #adminmenuwrap #adminmenu .cel-nav-group .wp-submenu{
        background:transparent!important;
    }
    html body.wp-admin[data-cel-sidebar=fox-orange] #adminmenuwrap #adminmenu .cel-sidebar-brand{
        background:#F4A552!important;
        margin-left:0!important;margin-right:0!important;
        padding-left:16px;padding-right:16px;
        border-bottom-color:color-mix(in srgb,#352117 24%,transparent)!important;
    }
    html body.wp-admin[data-cel-sidebar=fox-orange] #adminmenuwrap #adminmenu{
        --cel-side-hover:#FBE0C3;--cel-side-hover-ink:#352117;
    }
    html body.wp-admin[data-cel-sidebar=fox-orange] #adminmenuwrap #adminmenu#adminmenu :is(li>a:hover,li>a:focus-visible,.cel-site-classification-toggle:hover,.cel-site-classification-toggle:focus-visible,#collapse-button:hover,#cel-wp-section-toggle button:hover){
        background:#FBE0C3!important;color:#352117!important;
    }
    html body.wp-admin[data-cel-sidebar=fox-orange] #adminmenuwrap #adminmenu#adminmenu :is(li.current>a,li.wp-has-current-submenu:not(.cel-nav-group)>a),
    html body.wp-admin[data-cel-sidebar=fox-orange] #adminmenuwrap #adminmenu#adminmenu :is(li.current>a,li.wp-has-current-submenu:not(.cel-nav-group)>a):is(:hover,:focus-visible){
        background:#FFF0E1!important;color:#352117!important;
    }

    /* Flush brand header: remove the pale strip above the darker logo panel. */
    html body.wp-admin[data-cel-sidebar=fox-orange]:not(.folded) #adminmenuwrap #adminmenu:has(>.cel-sidebar-brand){
        padding-top:0!important;
        margin-top:0!important;
    }
    html body.wp-admin[data-cel-sidebar=fox-orange] #adminmenuwrap #adminmenu>.cel-sidebar-brand{
        margin-top:0!important;
        border-top:0!important;
    }
    html body.wp-admin[data-cel-sidebar=fox-orange]:not(.folded) #adminmenuwrap:has(#adminmenu>.cel-sidebar-brand){
        padding-top:0!important;
        border-top:0!important;
    }

    /* Gradient orange palette: dark ink for readable text on the light accent. */
    body.wp-admin[data-cel-sidebar=orange-gradient]{
        --cel-side-bg:#F5B35E;--cel-side-ink:#352117;
        --cel-side-line:#35211726;--cel-side-logo:url(#cel-logo-powder-ink);
        --cel-tab-ink:#79502C;--cel-tab-on:#352117;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient] #wpbody-content .button.button-primary,
    html body.wp-admin[data-cel-sidebar=orange-gradient] #wpbody-content .cel-create-button,
    html body.wp-admin[data-cel-sidebar=orange-gradient] #wpbody-content .cel-drafts :is(.draft-list-tools,.draft-library-toolbar,.draft-library-search)>.button-primary{
        background:#F5B35E!important;border-color:#F5B35E!important;color:#352117!important;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient] #wpbody-content .draft-workspace-grid:not(.is-list) .draft-story-card:hover{
        border-color:#F5B35E!important;box-shadow:0 4px 14px #F5B35E1F!important;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient] #adminmenuwrap #adminmenu#adminmenu#adminmenu .cel-sidebar-brand>a img,
    html body.wp-admin[data-cel-sidebar=orange-gradient] #adminmenuwrap #adminmenu#adminmenu#adminmenu .cel-sidebar-brand>a:is(:hover,:focus,:focus-visible,:active) img{
        filter:url(#cel-logo-powder-ink)!important;
    }
    /* Gradient orange theme: identical solid orange fill and dark brown ink for selected and hovered interior controls. */
    body.wp-admin[data-cel-sidebar=orange-gradient]{
        --cel-side-hover:#F5B35E;
        --cel-side-hover-ink:#352117;
        --cel-tab-on:#352117;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab],.button:not(.disabled),button:not([disabled]),input[type=button],input[type=submit],[role=button]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not(.draft-quick-play):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible),
    html body.wp-admin[data-cel-sidebar=orange-gradient] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page]){
        background:#F5B35E!important;color:#352117!important;
        border-color:transparent!important;box-shadow:none!important;text-shadow:none!important;
        font-weight:500!important;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab],.button:not(.disabled),button:not([disabled]),input[type=button],input[type=submit],[role=button]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not(.draft-quick-play):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible) :is(.dashicons,svg,span,small),
    html body.wp-admin[data-cel-sidebar=orange-gradient] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page]) :is(.dashicons,svg,span,small){
        color:#352117!important;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab],.button:not(.disabled),button:not([disabled]),input[type=button],input[type=submit],[role=button]):not(.button-link-delete):not(.submitdelete):not(.is-destructive):not(.button-danger):not(.draft-delete):not(.draft-quick-play):not([data-tone=red]):not([data-tone=green]):not([data-status]):not([aria-disabled=true]):not(:disabled):is(:hover,:focus-visible) :is(.count,.draft-tab-count,small),
    html body.wp-admin[data-cel-sidebar=orange-gradient] #wpbody-content#wpbody-content#wpbody-content#wpbody-content :is(.nav-tab,.draft-main-nav a,.draft-main-nav button,.draft-story-phase-tabs a,.draft-story-format-tabs a,.draft-subtab,.cel-design-tab,.draft-activity-origin-tabs a,.draft-activity-editor-tabs button,.draft-character-subtabs button,.draft-character-status-tabs a,.cel-form-tab,.cel-detail-tabs button,.subsubsub a,[role=tablist]>[role=tab]):is(.nav-tab-active,.is-active,.active,.current,[aria-selected=true],[aria-current=page]) :is(.count,.draft-tab-count,small){
        background:#FFF2DE!important;color:#352117!important;
    }
    /* Two-tone gradient sidebar: use golden and fox orange for the brand,
       while the navigation uses a lighter clay surface. Interior accents stay unchanged. */
    html body.wp-admin[data-cel-sidebar=orange-gradient] #adminmenuback,
    html body.wp-admin[data-cel-sidebar=orange-gradient] #adminmenuwrap,
    html body.wp-admin[data-cel-sidebar=orange-gradient] #adminmenuwrap #adminmenu,
    html body.wp-admin[data-cel-sidebar=orange-gradient] #adminmenuwrap #adminmenu .wp-submenu{
        background:linear-gradient(180deg,#F9DEAF 0%,#F8CDA0 100%)!important;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient]:not(.folded) #adminmenuwrap #adminmenu .cel-nav-group .wp-submenu{
        background:transparent!important;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient] #adminmenuwrap #adminmenu .cel-sidebar-brand{
        background:linear-gradient(135deg,#F5C06A 0%,#F4A552 100%)!important;
        margin-left:0!important;margin-right:0!important;
        padding-left:16px;padding-right:16px;
        border-bottom-color:color-mix(in srgb,#352117 24%,transparent)!important;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient] #adminmenuwrap #adminmenu{
        --cel-side-hover:#FBE0C3;--cel-side-hover-ink:#352117;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient] #adminmenuwrap #adminmenu#adminmenu :is(li>a:hover,li>a:focus-visible,.cel-site-classification-toggle:hover,.cel-site-classification-toggle:focus-visible,#collapse-button:hover,#cel-wp-section-toggle button:hover){
        background:#FBE4C6!important;color:#352117!important;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient] #adminmenuwrap #adminmenu#adminmenu :is(li.current>a,li.wp-has-current-submenu:not(.cel-nav-group)>a),
    html body.wp-admin[data-cel-sidebar=orange-gradient] #adminmenuwrap #adminmenu#adminmenu :is(li.current>a,li.wp-has-current-submenu:not(.cel-nav-group)>a):is(:hover,:focus-visible){
        background:#FFF2DE!important;color:#352117!important;
    }

    /* Flush brand header: remove the pale strip above the darker logo panel. */
    html body.wp-admin[data-cel-sidebar=orange-gradient]:not(.folded) #adminmenuwrap #adminmenu:has(>.cel-sidebar-brand){
        padding-top:0!important;
        margin-top:0!important;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient] #adminmenuwrap #adminmenu>.cel-sidebar-brand{
        margin-top:0!important;
        border-top:0!important;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient]:not(.folded) #adminmenuwrap:has(#adminmenu>.cel-sidebar-brand){
        padding-top:0!important;
        border-top:0!important;
    }


    html body.wp-admin[data-cel-sidebar=orange-gradient] #adminmenuwrap #adminmenu{
        --cel-side-hover:#FBE4C6;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient] #adminmenuwrap #adminmenu .wp-submenu{
        background:#F8D6A7!important;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient]:not(.folded) #adminmenuwrap #adminmenu .cel-nav-group .wp-submenu{
        background:transparent!important;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient] #wpbody-content#wpbody-content#wpbody-content#wpbody-content .cel-page-header .cel-estimate .button:not(.button-primary):is(:hover,:focus-visible){
        background:#F5B35E!important;
        border-color:#F5B35E!important;color:#352117!important;
    }
    /* Subtle lower shadow to distinguish the sticky top header from the workspace. */
    html body.wp-admin #wpbody-content#wpbody-content :is(.cel-page-header,.cel-story-list-header){
        box-shadow:0 3px 6px -2px rgba(53,33,23,.18)!important;
    }

    /* Brand logo is a static visual link: no hover fill, shadow, or movement in any theme. */
    html body.wp-admin #adminmenuwrap #adminmenu#adminmenu#adminmenu#adminmenu>.cel-sidebar-brand>a,
    html body.wp-admin #adminmenuwrap #adminmenu#adminmenu#adminmenu#adminmenu>.cel-sidebar-brand>a:is(:hover,:focus,:active,:focus-visible){
        background:transparent!important;background-image:none!important;
        box-shadow:none!important;border-color:transparent!important;
        transform:none!important;opacity:1!important;transition:none!important;
    }
    html body.wp-admin #adminmenuwrap #adminmenu#adminmenu#adminmenu#adminmenu>.cel-sidebar-brand>a img,
    html body.wp-admin #adminmenuwrap #adminmenu#adminmenu#adminmenu#adminmenu>.cel-sidebar-brand>a:is(:hover,:focus,:active,:focus-visible) img{
        filter:url(#cel-logo-powder-ink)!important;
        transform:none!important;opacity:1!important;transition:none!important;
        background:transparent!important;box-shadow:none!important;
    }
    html body.wp-admin #adminmenuwrap #adminmenu#adminmenu#adminmenu#adminmenu>.cel-sidebar-brand>a:focus-visible{
        outline:2px solid #352117!important;outline-offset:3px;
    }

    /* Shared greige top banner, regardless of selected navigation palette. */
    html body.wp-admin #wpbody-content#wpbody-content :is(.cel-page-header,.cel-story-list-header,.cel-sticky-inner-tabs){
        background:#E6DDD6!important;
        border-bottom-color:#D8CCC3!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content :is(.cel-page-header,.cel-story-list-header){
        box-shadow:0 3px 6px -2px rgba(53,33,23,.18)!important;
    }
    /* Short lower shadow at the junction between the logo and navigation surfaces. */
    html body.wp-admin #adminmenuwrap #adminmenu>.cel-sidebar-brand{
        position:relative;
        z-index:2;
        box-shadow:0 3px 5px -2px rgba(53,33,23,.22)!important;
    }

    /* Warm workspace palette exclusively for the orange gradient theme. */
    html body.wp-admin[data-cel-sidebar=orange-gradient] #wpbody,
    html body.wp-admin[data-cel-sidebar=orange-gradient] #wpbody-content{
        background-color:#F8F1E8!important;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient] #wpbody-content#wpbody-content :is(.cel-page-header,.cel-story-list-header,.cel-sticky-inner-tabs){
        background:#F5D9B3!important;
        border-bottom-color:#E4C8A4!important;
    }
    html body.wp-admin[data-cel-sidebar=orange-gradient] #wpbody-content#wpbody-content :is(.draft-story-card,.cd-panel,.org-card,.draft-stable-header:not(.draft-audio-header),.draft-subpanel:not([hidden])){
        background-color:#FFFDF9!important;
        border-color:#DCC5AE!important;
    }

    /* Audio files: share the active workspace palette and keep validation green. */
    html body.wp-admin #wpbody-content#wpbody-content .cel-drafts .draft-audio-library{
        color:var(--cel-tab-ink,#79502C);
    }
    html body.wp-admin #wpbody-content#wpbody-content .draft-audio-library :is(h3,.draft-audio-role-head,.draft-audio-title strong,.draft-audio-version-toggle,.draft-file-dialog-head h3){
        color:var(--cel-tab-on,#352117)!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content .draft-audio-library :is(.media-name,.draft-audio-role-empty,.draft-dialog-file-name,.draft-annotation-remaining,.draft-audio-version-approved){
        color:var(--cel-tab-ink,#79502C)!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content .draft-audio-library :is(.draft-audio-symbol,.draft-annotation-open .dashicons){
        color:var(--cel-side-bg,#F5B35E)!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content .draft-audio-library .draft-annotation-open .dashicons::before{color:inherit!important;}
    html body.wp-admin #wpbody-content#wpbody-content .draft-audio-library :is(.draft-audio-note-actions .button,.draft-audio-add-role,#cel-add-audio,.draft-audio-download,.draft-audio-gear){
        color:var(--cel-tab-ink,#79502C)!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content .draft-audio-library .draft-annotation-count{
        background:color-mix(in srgb,var(--cel-side-bg,#F5B35E) 22%,#fff)!important;
        color:var(--cel-tab-on,#352117)!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content .draft-audio-library .draft-audio-version-approved{
        display:inline-flex;align-items:center;gap:6px;min-height:24px;
        padding:3px 8px;box-sizing:border-box;border:1px solid #DCC5AE;border-radius:999px;
        background:#FFFDF9;font-size:11px;font-weight:500;line-height:1.25;
        cursor:pointer;transition:background .15s ease,border-color .15s ease;
    }
    html body.wp-admin #wpbody-content#wpbody-content .draft-audio-library .draft-audio-version-approved:has(.draft-audio-version-check:checked){
        color:#326B45!important;background:#EAF3E9;border-color:#D5E6D3;font-weight:600;
    }
    html body.wp-admin #wpbody-content#wpbody-content .draft-audio-library .draft-audio-version-approved .draft-audio-version-check{
        appearance:none!important;-webkit-appearance:none!important;
        display:inline-grid!important;place-items:center;position:relative;
        width:14px!important;height:14px!important;min-width:14px!important;flex:0 0 14px;
        margin:0!important;padding:0!important;float:none!important;
        border:1px solid #BCA68E!important;border-radius:50%!important;background:#fff!important;
        box-shadow:none!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content .draft-audio-library .draft-audio-version-approved .draft-audio-version-check:checked{
        background:#438454!important;border-color:#438454!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content .draft-audio-library .draft-audio-version-approved .draft-audio-version-check:checked::before{
        content:""!important;display:block;position:absolute;left:50%;top:46%;
        width:3px;height:6px;margin:0!important;border:solid #fff;border-width:0 1.6px 1.6px 0;
        transform:translate(-50%,-55%) rotate(45deg);box-sizing:content-box;filter:none!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content .draft-audio-library .draft-audio-version-approved .draft-audio-version-check:focus-visible{
        outline:2px solid var(--cel-side-bg,#F5B35E)!important;outline-offset:3px;
    }
    html body.wp-admin #wpbody-content#wpbody-content .draft-audio-library .draft-audio-version-approved:has(.draft-audio-version-check:disabled){
        opacity:.6;cursor:not-allowed;
    }
    html body.wp-admin #wpbody-content#wpbody-content .draft-audio-library .draft-audio-version-toggle .dashicons-arrow-down-alt2{
        display:none!important;
    }

    /* Compact header estimates: settings in the upper corner, aligned label/value rows. */
    html body.wp-admin #wpbody-content#wpbody-content .cel-page-header :is(.draft-story-top-progress,.draft-activity-estimate-stack)>.cel-estimate{
        display:grid!important;grid-template-columns:minmax(0,max-content) auto!important;
        width:fit-content!important;justify-content:start!important;flex:0 1 auto!important;
        align-items:start!important;column-gap:8px!important;row-gap:3px!important;
        padding:4px 0 4px 12px!important;min-width:0;max-width:100%;
        box-sizing:border-box;
    }
    html body.wp-admin #wpbody-content#wpbody-content .cel-page-header :is(.draft-story-top-progress,.draft-activity-estimate-stack)>.cel-estimate>div:not(.cel-estimate-actions){
        display:grid!important;grid-template-columns:minmax(0,1fr) auto!important;
        grid-column:1!important;align-items:baseline!important;gap:3px 9px!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content .cel-page-header :is(.draft-story-top-progress,.draft-activity-estimate-stack)>.cel-estimate>div>strong{
        font-weight:500!important;white-space:normal!important;text-align:right;overflow-wrap:normal;
    }
    html body.wp-admin #wpbody-content#wpbody-content .cel-page-header :is(.draft-story-top-progress,.draft-activity-estimate-stack)>.cel-estimate>.cel-estimate-actions{
        grid-column:2!important;grid-row:1/span 4!important;
        align-self:start!important;justify-content:flex-start!important;
        align-items:flex-end!important;margin:0!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content .cel-page-header .cel-estimate-actions [data-estimate-action=settings]{
        width:30px!important;min-width:30px!important;height:30px!important;min-height:30px!important;
        padding:0!important;gap:0!important;font-size:0!important;line-height:1!important;
        justify-content:center!important;align-items:center!important;
    }
    html body.wp-admin #wpbody-content#wpbody-content .cel-page-header .cel-estimate-actions [data-estimate-action=settings] .dashicons{
        width:17px!important;height:17px!important;font-size:17px!important;line-height:1!important;color:inherit!important;
    }
    @media(max-width:1500px){
        html body.wp-admin #wpbody-content#wpbody-content .cel-page-header :is(.draft-story-top-progress,.draft-activity-estimate-stack){
            flex-wrap:wrap!important;gap:6px 10px!important;
        }
        html body.wp-admin #wpbody-content#wpbody-content .cel-page-header :is(.draft-story-top-progress,.draft-activity-estimate-stack)>.cel-estimate{
            flex:0 1 auto!important;row-gap:2px!important;padding-left:9px!important;
        }
        html body.wp-admin #wpbody-content#wpbody-content .cel-page-header .cel-estimate>div>small:first-child{
            font-size:11px!important;line-height:1.35!important;
        }
        html body.wp-admin #wpbody-content#wpbody-content .cel-page-header .cel-estimate>div>strong{
            font-size:12px!important;line-height:1.35!important;
        }
    }
    @media(max-width:782px){
        html body.wp-admin #wpbody-content#wpbody-content .cel-page-header :is(.draft-story-top-progress,.draft-activity-estimate-stack)>.cel-estimate{
            flex-basis:100%;margin-left:0!important;border-left:0!important;padding-left:0!important;
        }
    }

    /* Match both classification actions to the same compact button dimensions. */
    html body.wp-admin #wpbody-content#wpbody-content .cel-drafts .draft-identity-actions{
        display:flex!important;align-items:center!important;gap:6px!important;flex-wrap:wrap;
    }
    html body.wp-admin #wpbody-content#wpbody-content .cel-drafts .draft-identity-actions :is(.draft-classify-ai,.draft-identity-open).button{
        display:inline-flex!important;align-items:center!important;justify-content:center!important;
        box-sizing:border-box!important;height:30px!important;min-height:30px!important;max-height:30px!important;
        padding:0 10px!important;margin:0!important;gap:6px!important;
        font-size:12px!important;font-weight:500!important;line-height:1.2!important;
        border-width:1px!important;border-radius:7px!important;white-space:nowrap;
    }
    html body.wp-admin #wpbody-content#wpbody-content .cel-drafts .draft-identity-actions .dashicons{
        width:16px!important;height:16px!important;font-size:16px!important;line-height:1!important;flex:none;
    }

    /* Decorative fox silhouette replaces the theme selector. */
    html body.wp-admin:not(.folded) #adminmenuwrap #adminmenu>.cel-sidebar-fox-footer{display:block!important;float:none!important;clear:both;width:100%!important;margin:16px 0 0!important;padding:0!important;line-height:0;border:0!important;pointer-events:none}
    html body.wp-admin #adminmenuwrap #adminmenu>.cel-sidebar-fox-footer svg{display:block;width:100%;height:auto}
    html body.wp-admin.folded #adminmenuwrap #adminmenu>.cel-sidebar-fox-footer{display:none!important}
    @media(max-width:960px){html body.wp-admin.auto-fold #adminmenuwrap #adminmenu>.cel-sidebar-fox-footer{display:none!important}}
    html body.wp-admin[data-cel-sidebar=orange-gradient] #adminmenuwrap #adminmenu>.cel-sidebar-brand{border-radius:0!important;border-bottom:0!important;box-shadow:none!important;padding-bottom:24px!important;margin-bottom:12px!important;clip-path:polygon(0 0,100% 0,100% 91%,96% 95%,90% 97%,81% 98%,69% 97%,56% 94%,43% 92%,30% 93%,17% 97%,8% 100%,0 99%);clip-path:shape(from 0 0,line to 100% 0,line to 100% 91%,curve to 56% 94% with 95% 105% / 77% 98%,curve to 0 99% with 30% 86% / 16% 103%,close)}
    html body.wp-admin[data-cel-sidebar=orange-gradient] #adminmenuwrap #adminmenu>.cel-sidebar-brand.cel-brand-hidden{clip-path:none;padding-bottom:4px!important;margin-bottom:3px!important}
    /* The main sticky banner overlays the scrolling editor; cards never cover its edge. */
    html body.wp-admin #wpbody-content#wpbody-content :is(.cel-page-header,.cel-story-list-header){
        position:sticky!important;top:0!important;z-index:200!important;
        isolation:isolate;
    }
    html body.wp-admin #wpbody-content#wpbody-content .cel-drafts>.cel-page-header~.draft-panel{
        position:relative;z-index:0!important;isolation:isolate;
    }
    html body.wp-admin #wpbody-content#wpbody-content .cel-drafts .draft-audio-panel .draft-adaptation-nav{
        position:relative!important;top:auto!important;z-index:0!important;
    }
    /* Keep the adaptation menu just below the main sticky banner for the full editor. */
    html body.wp-admin #wpbody-content#wpbody-content .cel-drafts .cel-adaptation-nav-spacer{
        display:none;box-sizing:border-box;margin:-1px 0 14px;min-width:0;
    }
    html body.wp-admin #wpbody-content#wpbody-content .cel-drafts .cel-adaptation-nav-spacer.is-pinned{
        display:block;height:var(--cel-adaptation-height);
    }
    html body.wp-admin #wpbody-content#wpbody-content .cel-drafts .draft-audio-panel .draft-adaptation-nav.cel-adaptation-pinned{
        position:fixed!important;top:var(--cel-adaptation-top)!important;
        left:var(--cel-adaptation-left)!important;width:var(--cel-adaptation-width)!important;
        max-width:none!important;margin:0!important;z-index:190!important;
        background:#fff!important;box-shadow:0 3px 6px -2px rgba(53,33,23,.18)!important;
    }
    </style><svg xmlns="http://www.w3.org/2000/svg" width="0" height="0" aria-hidden="true" focusable="false" style="position:absolute;pointer-events:none"><defs><filter id="cel-logo-powder-ink" color-interpolation-filters="sRGB"><feColorMatrix type="matrix" values="0 0 0 0 0.2078431373  0 0 0 0 0.1294117647  0 0 0 0 0.0901960784  0 0 0 1 0"/></filter></defs></svg>';
}, PHP_INT_MAX);


/* Use a consistent custom popup for standard single-choice admin selects.
 * Keep the original select in the form, including its validation and event handlers.
 */
add_action('admin_footer', static function () {
    echo <<<'HTML'
<style id="cel-native-select-style">
html body.wp-admin .cel-native-select-popover{
    position:fixed;inset:auto;margin:0;padding:6px;box-sizing:border-box;
    background:#FFFDF9;color:#352117;border:1px solid #DCCFC3;border-radius:10px;
    box-shadow:0 6px 16px rgba(53,33,23,.19),0 1px 3px rgba(53,33,23,.08);
    z-index:1000000;display:flex;flex-direction:column;gap:5px;
    min-width:0;overflow:hidden;font:inherit;line-height:1.4;
    --cel-select-accent:var(--cel-side-bg,#F5B35E);
    --cel-select-on:var(--cel-tab-on,#352117);
    --cel-select-soft:#F4E9DE;
}
html body.wp-admin[data-cel-sidebar=apricot] .cel-native-select-popover{--cel-select-soft:#F0E3DA}
html body.wp-admin[data-cel-sidebar=orange] .cel-native-select-popover{--cel-select-soft:#FFF0D5}
html body.wp-admin[data-cel-sidebar=fox-orange] .cel-native-select-popover{--cel-select-soft:#FCE6CE}
html body.wp-admin[data-cel-sidebar=orange-gradient] .cel-native-select-popover{--cel-select-soft:#FCE9D0}
html body.wp-admin .cel-native-select-popover .cel-select-search{
    display:block;flex:none;width:100%;min-width:0;max-width:none;box-sizing:border-box;
    padding:6px 9px;margin:0;color:#352117;background:#fff;
    border:1px solid #DCCFC3;border-radius:6px;font:inherit;line-height:1.5;
}
html body.wp-admin .cel-native-select-popover .cel-select-list{
    overflow:auto;min-height:0;overscroll-behavior:contain;outline:none;
    scrollbar-width:thin;scrollbar-color:#CBB7A5 transparent;
}
html body.wp-admin .cel-native-select-popover .cel-select-option{
    display:flex;align-items:center;justify-content:space-between;gap:12px;
    padding:7px 9px;border-radius:6px;cursor:pointer;min-height:29px;
    box-sizing:border-box;color:#352117;font-weight:400;line-height:1.4;outline:none;
}
html body.wp-admin .cel-native-select-popover .cel-select-option:hover,
html body.wp-admin .cel-native-select-popover .cel-select-option:focus{
    background:var(--cel-select-soft);color:#352117;
}
html body.wp-admin .cel-native-select-popover .cel-select-option[aria-selected=true]{
    background:var(--cel-select-accent);color:var(--cel-select-on);font-weight:500;
}
html body.wp-admin .cel-native-select-popover .cel-select-option[aria-disabled=true]{
    opacity:.45;cursor:default;background:transparent;
}
html body.wp-admin .cel-native-select-popover .cel-select-group,
html body.wp-admin .cel-native-select-popover .cel-select-empty{
    padding:7px 9px;color:#795B46;font-size:12px;
}
html body.wp-admin .cel-native-select-popover .cel-select-group{font-weight:600}
html body.wp-admin .cel-native-select-popover .cel-select-check{flex:none}
</style>
<script>
(()=>{
    if(window.celNativeSelectInstalled)return;
    window.celNativeSelectInstalled=true;
    let active=null, serial=0;
    const selector='#wpbody-content select, #wpfooter select, dialog select';
    const eligible=s=>s instanceof HTMLSelectElement&&s.matches(selector)&&!s.multiple&&s.size<=1&&!s.matches(':disabled')&&s.options.length>0&&s.getClientRects().length>0&&getComputedStyle(s).visibility!=='hidden'&&getComputedStyle(s).display!=='none'&&!s.matches('.select2-hidden-accessible,.selectWoo-hidden-accessible,.chosen-select,[data-cel-native-select]')&&!s.closest('.select2-container,.chosen-container,.selectize-control');
    const normalize=v=>String(v).normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase().trim();
    const make=(tag,cls)=>{const n=document.createElement(tag);if(cls)n.className=cls;return n;};
    function close(refocus=false){
        if(!active)return;
        const a=active;active=null;
        a.select.setAttribute('aria-expanded','false');
        if(a.oldControls===null)a.select.removeAttribute('aria-controls');else a.select.setAttribute('aria-controls',a.oldControls);
        if(a.oldExpanded===null)a.select.removeAttribute('aria-expanded');else a.select.setAttribute('aria-expanded',a.oldExpanded);
        a.observer.disconnect();
        if(a.panel.matches(':popover-open'))try{a.panel.hidePopover();}catch(e){}
        a.panel.remove();
        if(refocus&&a.select.isConnected&&!a.select.disabled)a.select.focus({preventScroll:true});
    }
    function position(){
        const a=active;if(!a)return;
        const rect=a.select.getBoundingClientRect();
        if(!a.select.isConnected||!eligible(a.select)||rect.bottom<0||rect.top>innerHeight){close();return;}
        const margin=8,gap=5;
        const width=Math.min(Math.max(rect.width,190,a.contentWidth||0),Math.max(1,innerWidth-margin*2),360);
        const below=innerHeight-rect.bottom-gap-margin,above=rect.top-gap-margin;
        const maxWanted=Math.min(360,a.list.scrollHeight+(a.search?a.search.offsetHeight+5:0)+14);
        const down=below>=Math.min(maxWanted,180)||below>=above;
        const maxHeight=Math.max(42,Math.min(360,down?below:above));
        a.panel.style.width=width+'px';
        a.panel.style.maxHeight=maxHeight+'px';
        a.panel.style.left=Math.max(margin,Math.min(rect.left,innerWidth-width-margin))+'px';
        const height=a.panel.offsetHeight;
        a.panel.style.top=Math.max(margin,down?rect.bottom+gap:rect.top-gap-height)+'px';
    }
    function rows(){return active?Array.from(active.list.querySelectorAll('.cel-select-option:not([aria-disabled=true])')):[];}
    function focusRow(which){
        const items=rows();if(!items.length)return;
        const i=which==='last'?items.length-1:which==='selected'?Math.max(0,items.findIndex(n=>n.getAttribute('aria-selected')==='true')):Math.max(0,Math.min(items.length-1,Number(which)||0));
        items[i].focus({preventScroll:true});items[i].scrollIntoView({block:'nearest'});
    }
    function choose(index){
        if(!active)return;
        const s=active.select,o=s.options[index];
        if(!o||o.disabled||o.parentElement?.disabled)return;
        const changed=s.selectedIndex!==index;
        s.selectedIndex=index;close(true);
        if(changed){s.dispatchEvent(new Event('input',{bubbles:true}));s.dispatchEvent(new Event('change',{bubbles:true}));}
    }
    function render(){
        const a=active;if(!a)return;
        const query=normalize(a.search?.value||'');
        a.list.replaceChildren();let group=null,count=0;
        for(const [index,o] of Array.from(a.select.options).entries()){
            if(o.hidden||o.parentElement?.hidden||!normalize(o.label).includes(query))continue;
            const parent=o.parentElement;
            if(parent?.tagName==='OPTGROUP'&&parent!==group){
                group=parent;const heading=make('div','cel-select-group');heading.textContent=group.label;heading.setAttribute('role','presentation');a.list.append(heading);
            }else if(parent?.tagName!=='OPTGROUP')group=null;
            const row=make('div','cel-select-option');row.tabIndex=-1;row.setAttribute('role','option');
            row.dataset.index=String(index);row.setAttribute('aria-selected',String(index===a.select.selectedIndex));
            if(o.disabled||parent?.disabled)row.setAttribute('aria-disabled','true');
            const label=make('span');label.textContent=o.label;row.append(label);
            if(index===a.select.selectedIndex){const check=make('span','cel-select-check');check.textContent='✓';check.setAttribute('aria-hidden','true');row.append(check);}
            row.addEventListener('click',()=>choose(index));a.list.append(row);count++;
        }
        if(!count){const empty=make('div','cel-select-empty');empty.textContent='Aucun résultat';empty.setAttribute('role','status');a.list.append(empty);}
        position();
    }
    function open(s){
        if(!eligible(s))return;
        if(active?.select===s){close(true);return;}
        close();s.focus({preventScroll:true});
        const panel=make('div','cel-native-select-popover');
        const list=make('div','cel-select-list');list.id='cel-native-list-'+(++serial);
        list.setAttribute('role','listbox');list.setAttribute('aria-label',s.getAttribute('aria-label')||s.labels?.[0]?.textContent?.trim()||'Options');
        let search=null;
        if(s.options.length>=8){
            search=make('input','cel-select-search');search.type='search';search.placeholder='Rechercher…';search.setAttribute('aria-label','Rechercher une option');
            search.autocomplete='off';search.addEventListener('input',render);panel.append(search);
        }
        panel.append(list);
        const observer=new MutationObserver(()=>{if(active?.select===s){if(!eligible(s))close();else render();}});
        active={select:s,panel,list,search,observer,oldControls:s.getAttribute('aria-controls'),oldExpanded:s.getAttribute('aria-expanded')};
        s.setAttribute('aria-controls',list.id);s.setAttribute('aria-expanded','true');
        (s.closest('dialog[open]')||document.body).append(panel);
        if(typeof panel.showPopover==='function'){
            panel.setAttribute('popover','manual');
            try{panel.showPopover();}catch(e){panel.removeAttribute('popover');}
        }
        const longest=Math.max(0,...Array.from(s.options).map(o=>o.label.length));
        active.contentWidth=Math.min(360,longest*7.5+50);
        observer.observe(s,{childList:true,subtree:true,attributes:true,attributeFilter:['disabled','label','selected','hidden']});
        render();
        if(!active)return;
        if(search)search.focus({preventScroll:true});else focusRow('selected');
        panel.addEventListener('keydown',e=>{
            if(!active)return;
            const items=rows(),i=items.indexOf(document.activeElement);
            if(e.key==='Escape'){e.preventDefault();e.stopPropagation();close(true);return;}
            if(e.key==='Tab'){close(true);return;}
            if(e.key==='ArrowDown'||e.key==='ArrowUp'){
                e.preventDefault();focusRow(i<0?(e.key==='ArrowUp'?'last':0):i+(e.key==='ArrowDown'?1:-1));return;
            }
            if(e.key==='Home'||e.key==='End'){if(e.target===search)return;e.preventDefault();focusRow(e.key==='Home'?0:'last');return;}
            if(e.key==='Enter'||(e.key===' '&&i>=0)){
                e.preventDefault();const row=items[i>=0?i:0];if(row)choose(Number(row.dataset.index));return;
            }
            if(search&&e.target!==search&&e.key.length===1&&!e.ctrlKey&&!e.metaKey&&!e.altKey){
                e.preventDefault();search.value+=e.key;search.focus();render();
            }else if(!search&&e.key.length===1&&!e.ctrlKey&&!e.metaKey&&!e.altKey){
                const next=items.find(n=>normalize(n.textContent).startsWith(normalize(e.key)));if(next){e.preventDefault();next.focus();}
            }
        });
    }
    document.addEventListener('pointerdown',e=>{
        if(e.button!==0)return;
        if(active&&(active.panel.contains(e.target)))return;
        const s=e.target.closest?.('select');
        if(eligible(s)){e.preventDefault();open(s);}
        else if(active)close();
    },true);
    document.addEventListener('mousedown',e=>{if(eligible(e.target.closest?.('select')))e.preventDefault();},true);
    document.addEventListener('click',e=>{
        const s=e.target.closest?.('select');if(!eligible(s))return;
        e.preventDefault();if(e.detail===0&&!active)open(s);
    },true);
    document.addEventListener('keydown',e=>{
        if(!eligible(e.target)||e.altKey||e.ctrlKey||e.metaKey)return;
        if(['Enter',' ','ArrowDown','ArrowUp'].includes(e.key)){e.preventDefault();open(e.target);}
    },true);
    document.addEventListener('focusin',e=>{if(active&&e.target!==active.select&&!active.panel.contains(e.target))close();});
    document.addEventListener('change',e=>{if(active?.select===e.target)render();});
    document.addEventListener('scroll',e=>{if(active&&!active.panel.contains(e.target))position();},true);
    window.addEventListener('resize',position);
    window.addEventListener('blur',()=>close());
})();
</script>
HTML;
}, PHP_INT_MAX);
