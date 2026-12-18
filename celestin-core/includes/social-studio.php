<?php
if (!defined('ABSPATH')) exit;
require_once __DIR__ . '/social-builder.php';
final class Celestin_Social_Studio {
    const PAGES = [
        'cel-social'=>'Planning éditorial',
        'cel-social-publications'=>'Atelier publicités',
        'cel-social-hashtags'=>'Hashtags et idées',
        'cel-social-canva'=>'Connexion Canva'
    ];
    static function menu(): void {
        add_menu_page('Réseaux sociaux','Réseaux sociaux','manage_options','cel-social',[__CLASS__,'page'],'dashicons-share',6);
        foreach(self::PAGES as $slug=>$label) add_submenu_page('cel-social',$label,$label,'manage_options',$slug,[__CLASS__,'page']);
    }
    static function page(): void {
        if(!current_user_can('manage_options')) return;
        $slug=sanitize_key($_GET['page']??'cel-social');
        if(!isset(self::PAGES[$slug])) return;
        if($slug==='cel-social-publications'){Celestin_Social_Builder::page();return;}
        if($slug==='cel-social-canva'){Celestin_Canva_Connect::page();return;}
        ?>
        <div class="wrap cel-social-wrap">
        <div class="cs-notice">Planning local · les publications sont conservées dans ce navigateur. Aucune diffusion automatique sur les réseaux sociaux.</div>
        <div id="cel-social-app" data-page="<?php echo esc_attr($slug); ?>" data-user="<?php echo esc_attr(get_current_user_id()); ?>"></div></div>
        <style>
        .cel-social-wrap{--cs-accent:#E89550;--cs-ink:#352117;--cs-line:#e9dfd4;--cs-soft:#fdf0e3;color:var(--cs-ink);max-width:1600px;margin:20px auto!important;padding:0 12px 30px}
        .cel-social-wrap *{box-sizing:border-box}.cel-social-wrap h2{font-size:17px;margin:0 0 12px;color:var(--cs-ink)}.cel-social-wrap p{margin:5px 0}.cs-muted{color:#806957;font-size:12px}.cs-notice{margin:12px 0;color:#805c3c;background:#fff6e9;border:1px solid #efd6b9;border-radius:8px;padding:10px 14px}.cs-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:15px}.cs-two{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,1fr);gap:15px}.cs-card{background:white;border:1px solid var(--cs-line);border-radius:11px;padding:18px;margin-bottom:14px;min-width:0}.cs-grid .cs-card{margin:0}.cs-metric{font-size:28px;font-weight:700;margin:10px 0 3px}.cs-row{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.cs-between{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}.cel-social-wrap .cs-btn{display:inline-flex;align-items:center;justify-content:center;gap:5px;border:1px solid #e6d5c4;background:white;color:var(--cs-ink);border-radius:7px;padding:8px 13px;font:inherit;font-weight:500;cursor:pointer;text-decoration:none;min-height:34px}.cel-social-wrap .cs-btn:hover{background:#fff5e9}.cel-social-wrap .cs-btn.primary,.cel-social-wrap .cs-btn.active{background:var(--cs-accent);border-color:var(--cs-accent);color:#fff}.cs-field{display:block;font-weight:600;margin:15px 0 6px}.cel-social-wrap input:not([type=checkbox]):not([type=range]),.cel-social-wrap textarea,.cel-social-wrap select{width:100%;max-width:none;min-height:36px;border:1px solid #e1d5ca;border-radius:7px;padding:8px;background:#fff;color:var(--cs-ink)}.cel-social-wrap textarea{min-height:115px}.cs-calendar{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));border-left:1px solid var(--cs-line);border-top:1px solid var(--cs-line);margin-top:14px}.cs-week,.cs-day{border-right:1px solid var(--cs-line);border-bottom:1px solid var(--cs-line);padding:7px;min-width:0}.cs-week{text-align:center;background:#faf5ee;color:#866b55}.cs-day{min-height:105px;background:white;cursor:pointer}.cs-day:hover{background:#fffaf4}.cs-day.other{background:#faf8f5;color:#ad9d91}.cs-event{display:block;width:100%;text-align:left;border:0;border-left:3px solid #E89550;background:#fcebd9;color:#75421f;padding:5px;margin:4px 0;border-radius:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;cursor:pointer;font-size:11px}.cs-event[data-status="Brouillon"]{background:#eee7df;border-color:#96745d}.cs-event[data-status="Publié (démo)"]{background:#e8f1e7;border-color:#6f956b;color:#426b46}.cs-item{display:flex;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid #f1e9e1}.cs-item:last-child{border-bottom:0}.cs-grow{flex:1;min-width:0;overflow-wrap:anywhere}.cs-tag{display:inline-block;background:var(--cs-soft);border-radius:6px;padding:4px 8px;color:#8f592d;font-size:11px}.cs-preview{max-width:320px;margin:auto;border:1px solid var(--cs-line);border-radius:12px;overflow:hidden}.cs-art{aspect-ratio:1;display:grid;place-items:center;text-align:center;padding:15px;background:linear-gradient(145deg,#fae4c9,#edb47e);color:#6e4327;font-size:23px;font-weight:600;overflow:hidden}.cs-art img,.cs-art video{width:100%;height:100%;object-fit:contain;max-height:440px}.cs-preview-copy{padding:14px;white-space:pre-wrap;overflow-wrap:anywhere}.cs-bars{display:flex;align-items:flex-end;justify-content:space-around;height:180px;border-bottom:1px solid var(--cs-line);gap:10px}.cs-bars i{display:block;flex:1;max-width:40px;background:var(--cs-accent);border-radius:5px 5px 0 0}.cs-timeline{display:flex;gap:6px;overflow:auto;padding:12px;background:#faf5ee;border-radius:8px}.cs-clip{min-width:80px;padding:10px;background:#f6d7b6;border-radius:6px;overflow-wrap:anywhere}.cs-feedback{color:#765035;font-weight:600;margin:10px 0}.cs-empty{padding:24px;text-align:center;color:#8f7a68}.cs-check{display:inline-flex;gap:5px;align-items:center;padding:7px 10px;border:1px solid var(--cs-line);border-radius:6px}.cs-range{width:100%}.cs-network{background:#fcebd9;color:#75421f;border-radius:7px;min-width:30px;text-align:center;padding:7px;font-weight:bold}
        @media(max-width:1050px){.cs-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.cs-two{grid-template-columns:1fr}.cs-day{min-height:80px;padding:4px}.cs-event{font-size:10px}}
        </style>
        <script>
        (()=>{
        const root=document.getElementById('cel-social-app');if(!root)return;
        const page=root.dataset.page, key='cel-social-demo-v1:'+root.dataset.user, networks=['Instagram','Facebook','Pinterest'], formats=['Publication','Carrousel','Reel','Story','Épingle'];
        const today=new Date(), iso=d=>[d.getFullYear(),String(d.getMonth()+1).padStart(2,'0'),String(d.getDate()).padStart(2,'0')].join('-'), dateAt=n=>iso(new Date(today.getFullYear(),today.getMonth(),n));
        const seed=[];
        let saved={};try{saved=JSON.parse(localStorage.getItem(key)||'{}')||{}}catch(e){}
        let posts=Array.isArray(saved.posts)?saved.posts:seed,campaigns=Array.isArray(saved.campaigns)?saved.campaigns:[],tags=Array.isArray(saved.tags)?saved.tags:[],track=saved.track||'',accounts=saved.accounts||{}, year=today.getFullYear(),month=today.getMonth(),filter='Tous',view='Mois',media=[],clips=[],timer=null,feedback='';
        const persist=()=>{try{localStorage.setItem(key,JSON.stringify({posts,campaigns,tags,track,accounts}))}catch(e){feedback='Stockage local indisponible.'}};
        const esc=x=>String(x??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const newPublicationId=()=>window.crypto?.randomUUID?.()||('pub-'+Date.now().toString(36)+Math.random().toString(36).slice(2,10));
        const q=new URLSearchParams(location.search), url=(slug,params={})=>{const u=new URL(location.href);u.search='';u.searchParams.set('page',slug);Object.entries(params).forEach(([k,v])=>u.searchParams.set(k,v));return u.href;};
        const b=(t,a,cl='')=>'<button type="button" class="cs-btn '+cl+'" data-act="'+esc(a)+'">'+esc(t)+'</button>', link=(t,s,p={},cl='')=>'<a class="cs-btn '+cl+'" href="'+esc(url(s,p))+'">'+esc(t)+'</a>', card=(t,c)=>'<section class="cs-card"><h2>'+esc(t)+'</h2>'+c+'</section>', select=(name,values,value)=>'<select name="'+name+'">'+values.map(x=>'<option'+(x===value?' selected':'')+'>'+esc(x)+'</option>').join('')+'</select>', field=(t,c)=>'<label class="cs-field">'+t+'</label>'+c;
        const net=p=>'<span class="cs-tag">'+esc(p)+'</span>', fmt=d=>{const x=new Date(d+'T12:00:00');return isNaN(x)?'':x.toLocaleDateString('fr-FR',{day:'numeric',month:'short'})};
        const rows=arr=>arr.map(p=>'<div class="cs-item"><div class="cs-grow"><strong>'+esc(p.title)+'</strong><p class="cs-muted">'+fmt(p.date)+' · '+esc(p.time)+' · '+esc(p.format)+'</p><div class="cs-row">'+p.nets.map(net).join('')+'</div></div><span class="cs-tag">'+esc(p.status)+'</span>'+link('Modifier','cel-social-publications',{id:p.id})+'</div>').join('')||'<div class="cs-empty">Aucune publication</div>';
        const filtered=()=>posts.filter(p=>!p.trashed&&(filter==='Tous'||p.nets.includes(filter)||p.status===filter));
        function calendar(){const first=new Date(year,month,1),offset=(first.getDay()+6)%7,count=new Date(year,month+1,0).getDate(),weeks=Math.ceil((offset+count)/7);let cells=['Lun.','Mar.','Mer.','Jeu.','Ven.','Sam.','Dim.'].map(x=>'<div class="cs-week">'+x+'</div>').join('');for(let i=0;i<weeks*7;i++){const d=new Date(year,month,i-offset+1),day=iso(d);cells+='<div class="cs-day '+(d.getMonth()!==month?'other':'')+'" data-day="'+day+'"><strong>'+d.getDate()+'</strong>'+filtered().filter(p=>p.date===day).map(p=>'<a class="cs-event" data-status="'+esc(p.status)+'" href="'+esc(url('cel-social-publications',{id:p.id}))+'" title="'+esc(p.title)+'">'+esc(p.title)+'</a>').join('')+'</div>'}
        return '<section class="cs-card"><div class="cs-between">'+link('Créer une publication','cel-social-publications',{id:newPublicationId()},'primary')+'<div class="cs-row">'+b('‹','prev')+'<h2 style="margin:0">'+first.toLocaleDateString('fr-FR',{month:'long',year:'numeric'})+'</h2>'+b('›','next')+b('Aujourd’hui','today')+'</div><div class="cs-row">'+['Mois','Liste'].map(x=>b(x,'view:'+x,view===x?'active':'')).join('')+'</div></div><div class="cs-row" style="margin-top:14px">'+['Tous',...networks,'Brouillon','Programmé','Publié (démo)'].map(x=>b(x,'filter:'+x,filter===x?'active':'')).join('')+'</div>'+(view==='Mois'?'<div class="cs-calendar">'+cells+'</div>':rows(filtered().filter(p=>p.date.slice(0,7)===iso(first).slice(0,7)).sort((a,b)=>a.date.localeCompare(b.date))))+'</section>';}
        const metric=(t,v)=>'<section class="cs-card"><span class="cs-muted">'+esc(t)+'</span><div class="cs-metric">'+esc(v)+'</div><span class="cs-muted">Démonstration</span></section>';
        function dashboard(){return '<div class="cs-grid">'+metric('Communauté','1 248')+metric('Couverture','8,6 k')+metric('Engagement','5,8 %')+metric('À publier',posts.filter(p=>p.status==='Programmé').length)+'</div><div class="cs-between"><h2>Planning éditorial</h2>'+link('Ouvrir le planning','cel-social')+'</div>'+calendar()+'<div class="cs-two">'+card('Prochaines publications',rows(posts.filter(p=>p.status!=='Publié (démo)')))+card('Mes réseaux',networks.map(p=>'<div class="cs-item"><span class="cs-network">'+p[0]+'</span><div class="cs-grow">'+p+'<p class="cs-muted">'+(accounts[p]?'Connecté (démo)':'Non connecté')+'</p></div>'+link('Gérer','cel-social-settings')+'</div>').join(''))+'</div>';}
        let existing=posts.find(p=>p.id===q.get('id'));
        let draft=existing?{...existing,nets:[...existing.nets]}:{id:'',title:'',caption:'',date:q.get('date')||iso(today),time:'18:00',format:q.get('format')||'Publication',nets:['Instagram','Facebook'],status:'Brouillon'};
        if(!existing&&q.get('title'))draft.title=q.get('title');
        function preview(){return '<div class="cs-preview"><div class="cs-item" style="padding:10px"><span class="cs-network">C</span><strong>celestin.le.renardeau</strong></div><div class="cs-art" id="cs-art">'+(media[0]?(media[0].type.startsWith('video')?'<video controls src="'+esc(media[0].url)+'"></video>':'<img alt="Aperçu" src="'+esc(media[0].url)+'">'):'<span id="cs-preview-title">'+esc(draft.title||'Les aventures de Célestin')+'</span>')+'</div><div class="cs-preview-copy"><strong>celestin.le.renardeau</strong><p id="cs-preview-caption">'+esc(draft.caption||'Ta légende apparaîtra ici…')+'</p><p style="color:#a76b3d">'+tags.map(x=>'#'+esc(x)).join(' ')+'</p></div></div>';}
        function editor(){return '<div class="cs-two">'+card('Contenu de la publication','<form id="cs-editor">'+field('Réseaux','<div class="cs-row">'+networks.map(p=>'<label class="cs-check"><input type="checkbox" name="nets" value="'+p+'" '+(draft.nets.includes(p)?'checked':'')+'>'+p+'</label>').join('')+'</div>')+field('Format',select('format',formats,draft.format))+field('Titre interne','<input name="title" value="'+esc(draft.title)+'" required>')+field('Images et vidéos','<input type="file" id="cs-media" accept="image/*,video/*" multiple><p class="cs-muted">Aperçu local uniquement ; les fichiers ne sont pas envoyés au serveur.</p>')+field('Légende','<textarea name="caption">'+esc(draft.caption)+'</textarea>')+'<div class="cs-row">'+b('Suggestion de texte','caption')+link('Hashtags','cel-social-hashtags')+link('Musique','cel-social-music')+'</div><p class="cs-muted">'+(track?'Musique sélectionnée : '+esc(track):'Aucune musique sélectionnée')+'</p>'+field('Date','<input name="date" type="date" value="'+esc(draft.date)+'" required>')+field('Heure','<input name="time" type="time" value="'+esc(draft.time)+'" required>')+'<div class="cs-row" style="margin-top:16px">'+b('Brouillon','save:Brouillon')+b('Programmer','save:Programmé','primary')+b('Publier (démo)','save:Publié (démo)')+(existing?b('Supprimer (démo)','delete'):'')+'</div></form>')+card('Aperçu de la publication',preview())+'</div>'+(posts.length?card('Toutes les publications',rows(posts)):'');}
        const catalog=[['Un matin à Fleurville','Doux'],['Petits pas dans la forêt','Joyeux'],['La magie de l’hiver','Doux'],['Une grande aventure','Dynamique'],['Sous les étoiles','Doux'],['Un dimanche en famille','Joyeux']];
        let search='',genre='Tous',tagSearch='',tagGroup='Tous',ratio='9:16',duration=5,transition='Fondu doux',studioText='',budget=5,days=7,adName='Découvrir Célestin',adPlatform='Instagram',goal='Notoriété',audience='Parents et familles',period='30 derniers jours';
        function music(){return card('Bibliothèque musicale','<p class="cs-muted">Catalogue fictif : titres et ambiances de démonstration. Pas d’accès au catalogue Instagram ni d’extrait audio sous licence.</p><input id="cs-search" placeholder="Rechercher une musique…" value="'+esc(search)+'"><div class="cs-row" style="margin-top:12px">'+['Tous','Doux','Joyeux','Dynamique'].map(x=>b(x,'genre:'+x,genre===x?'active':'')).join('')+'</div><div id="cs-track-list">'+musicRows()+'</div>');}
        function musicRows(){return catalog.filter(t=>t.join(' ').toLowerCase().includes(search.toLowerCase())&&(genre==='Tous'||genre===t[1])).map(t=>'<div class="cs-item"><span class="cs-network">♫</span><div class="cs-grow"><strong>'+esc(t[0])+'</strong><p class="cs-muted">'+t[1]+'</p></div>'+b(track===t[0]?'Sélectionnée':'Utiliser','track:'+t[0],track===t[0]?'active':'')+'</div>').join('')||'<div class="cs-empty">Aucun résultat</div>';}
        const tagList=[['celestinlerenardeau','Marque'],['litteraturejeunesse','Livres'],['albumjeunesse','Livres'],['livreenfant','Livres'],['histoirepourenfants','Livres'],['lectureduSoir','Livres'],['livreaudioenfant','Audio'],['conteaudio','Audio'],['activiteenfant','Activités'],['activitecreative','Activités'],['parentalite','Famille'],['ideesactivites','Activités'],['illustrationjeunesse','Livres'],['noelenfamille','Saison'],['rituelducoucher','Famille'],['fleurville','Marque']];
        function tagRows(){return tagList.filter(t=>t.join(' ').toLowerCase().includes(tagSearch.toLowerCase())&&(tagGroup==='Tous'||tagGroup===t[1])).map(t=>b('#'+t[0]+(tags.includes(t[0])?' ✓':' ＋'),'tag:'+t[0],tags.includes(t[0])?'active':'')).join('')||'<p>Aucun résultat</p>';}
        function hashtags(){return card('Recherche et suggestions','<p class="cs-muted">Suggestions éditoriales, sans données de tendance en direct.</p><input id="cs-tag-search" placeholder="Rechercher un hashtag…" value="'+esc(tagSearch)+'"><div class="cs-row" style="margin:12px 0">'+['Tous','Livres','Audio','Activités','Famille','Saison','Marque'].map(x=>b(x,'tagGroup:'+x,tagGroup===x?'active':'')).join('')+'</div><div class="cs-row" id="cs-tag-list">'+tagRows()+'</div>')+card('Ma sélection ('+tags.length+')','<p>'+tags.map(t=>'#'+esc(t)).join(' ')+'</p><div class="cs-row">'+b('Copier','copy')+b('Vider','clear')+'</div>')+card('Idées de publications',[['Les coulisses de l’illustration','Carrousel'],['Un extrait d’histoire audio','Reel'],['Une activité en famille','Épingle'],['Les habitants de Fleurville','Story']].map(t=>'<div class="cs-item"><div class="cs-grow"><strong>'+t[0]+'</strong><p class="cs-muted">'+t[1]+'</p></div>'+link('Créer','cel-social-publications',{id:newPublicationId(),title:t[0],format:t[1]})+'</div>').join(''));}
        function studio(){return '<div class="cs-two">'+card('Montage vidéo',field('Format',select('ratio',['9:16','1:1','4:5'],ratio))+field('Séquences','<input type="file" id="cs-clips" multiple accept="image/*,video/*">')+'<div class="cs-timeline">'+(clips.length?clips.map((m,i)=>'<div class="cs-clip">'+esc(m.name)+' '+b('×','clip:'+i)+'</div>').join(''):'<div class="cs-clip">Intro</div><div class="cs-clip">Illustration</div><div class="cs-clip">Fin</div>')+'</div>'+field('Durée par image (secondes)','<input type="range" min="2" max="10" name="duration" value="'+duration+'"><output id="cs-duration">'+duration+'</output>')+field('Transition',select('transition',['Fondu doux','Zoom lent','Aucune'],transition))+field('Texte à l’écran','<input name="studioText" value="'+esc(studioText)+'">')+'<div class="cs-row" style="margin-top:14px">'+b('Lire l’aperçu','play','primary')+link(track||'Choisir une musique','cel-social-music')+'</div><p class="cs-muted">Aperçu local, sans export MP4 ni mixage audio.</p>')+card('Aperçu vidéo','<div class="cs-preview" style="max-width:250px"><div class="cs-art" id="cs-studio-preview" style="aspect-ratio:'+ratio.replace(':','/')+'">'+esc(studioText||'Une nouvelle aventure')+'</div></div>')+'</div>';}
        function ads(){return '<div class="cs-grid">'+metric('Budget prévu',campaigns.reduce((a,c)=>a+c.budget*c.days,0)+' €')+metric('Campagnes',campaigns.length)+metric('Impressions','—')+metric('Coût par clic','—')+'</div><div class="cs-two">'+card('Configurer une campagne',field('Nom','<input name="adName" value="'+esc(adName)+'">')+field('Plateforme',select('adPlatform',networks,adPlatform))+field('Objectif',select('goal',['Notoriété','Trafic','Engagement','Ventes'],goal))+field('Audience',select('audience',['Parents et familles','Amateurs de livres jeunesse','Activités créatives'],audience))+field('Budget quotidien : <output id="cs-budget">'+budget+'</output> €','<input class="cs-range" type="range" min="1" max="50" name="budget" value="'+budget+'">')+field('Durée : <output id="cs-days">'+days+'</output> jours','<input class="cs-range" type="range" min="1" max="30" name="days" value="'+days+'">')+'<p>Budget total : <strong id="cs-total">'+budget*days+' €</strong></p>'+b('Enregistrer la campagne','adSave','primary'))+card('Mes campagnes',campaigns.map((c,i)=>'<div class="cs-item"><div class="cs-grow"><strong>'+esc(c.name)+'</strong><p class="cs-muted">'+esc(c.platform)+' · '+esc(c.goal)+' · '+c.budget*c.days+' €</p></div>'+b(c.active?'Mettre en pause':'Activer (démo)','adToggle:'+i)+b('×','adDelete:'+i)+'</div>').join('')||'<div class="cs-empty">Aucune campagne créée</div>')+'</div>';}
        function stats(){return '<div class="cs-row" style="margin-bottom:12px">'+['7 derniers jours','30 derniers jours','90 derniers jours'].map(t=>b(t,'period:'+t,period===t?'active':'')).join('')+'</div><div class="cs-grid">'+metric('Abonnés','1 248')+metric('Impressions',period.startsWith('7')?'2,1 k':period.startsWith('90')?'24,3 k':'8,6 k')+metric('Interactions',period.startsWith('7')?'124':period.startsWith('90')?'1 458':'496')+metric('Visites du site',period.startsWith('7')?'42':period.startsWith('90')?'435':'158')+'</div>'+card('Évolution de la visibilité','<div class="cs-bars">'+[33,46,37,66,54,78,94].map(x=>'<i style="height:'+x+'%"></i>').join('')+'</div><p class="cs-muted">Données entièrement fictives.</p>')+card('Meilleurs contenus',rows(posts.slice(0,3)));}
        function settings(){return card('Comptes sociaux',networks.map(p=>'<div class="cs-item"><span class="cs-network">'+p[0]+'</span><div class="cs-grow"><strong>'+p+'</strong><p class="cs-muted">'+(accounts[p]?'Connexion simulée':'Non connecté')+'</p></div>'+b(accounts[p]?'Déconnecter':'Connecter (démo)','connect:'+p,accounts[p]?'':'primary')+'</div>').join(''))+card('Paramètres','<p>Fuseau horaire : Europe/Paris</p><p>Marque : Célestin le renardeau</p><p class="cs-muted">Les futures connexions réelles utiliseront les autorisations officielles. Aucun identifiant n’est demandé ici.</p>'+b('Réinitialiser les données de démo','reset'));}
        const pages={'cel-social':calendar,'cel-social-publications':editor,'cel-social-music':music,'cel-social-hashtags':hashtags,'cel-social-reels':studio,'cel-social-stats':stats,'cel-social-settings':settings};
        function render(){root.innerHTML=(feedback?'<div role="status" class="cs-feedback">'+esc(feedback)+'</div>':'')+(pages[page]||dashboard)();}
        function syncDraft(){const f=root.querySelector('#cs-editor');if(!f)return;const data=new FormData(f);for(const n of ['title','caption','date','time','format'])draft[n]=String(data.get(n)||'');draft.nets=data.getAll('nets');}
        root.addEventListener('click',e=>{const el=e.target.closest('[data-act]');if(!el){const day=e.target.closest('[data-day]');if(day&&!e.target.closest('a'))location.href=url('cel-social-publications',{id:newPublicationId(),date:day.dataset.day});return;}const [a,...rest]=el.dataset.act.split(':'),v=rest.join(':');feedback='';if(a==='prev'||a==='next'){const d=new Date(year,month+(a==='prev'?-1:1),1);year=d.getFullYear();month=d.getMonth();}else if(a==='today'){year=today.getFullYear();month=today.getMonth();}else if(a==='filter')filter=v;else if(a==='view')view=v;else if(a==='caption'){syncDraft();draft.caption='Une nouvelle aventure attend Célestin à Fleurville ! Un instant de douceur à partager en famille. Et vous, quel est votre rituel lecture ?';}else if(a==='save'){syncDraft();if(!root.querySelector('#cs-editor').reportValidity()||!draft.nets.length){feedback='Renseigne le titre, la date et au moins un réseau.';render();return;}draft.id=draft.id||String(Date.now());draft.status=v;posts=posts.filter(p=>p.id!==draft.id);posts.push({...draft});persist();location.href=url('cel-social');return;}else if(a==='delete'){if(!confirm('Supprimer cette publication de démonstration ?'))return;posts=posts.filter(p=>p.id!==draft.id);persist();location.href=url('cel-social');return;}else if(a==='genre')genre=v;else if(a==='track'){track=v;persist();feedback='Musique fictive sélectionnée.';}else if(a==='tagGroup')tagGroup=v;else if(a==='tag'){tags=tags.includes(v)?tags.filter(t=>t!==v):[...tags,v];persist();}else if(a==='clear'){tags=[];persist();}else if(a==='copy'){if(navigator.clipboard)navigator.clipboard.writeText(tags.map(t=>'#'+t).join(' ')).then(()=>{feedback='Hashtags copiés.';render()}).catch(()=>{feedback='Copie indisponible, sélectionne le texte.';render()});return;}else if(a==='clip'){clips.splice(+v,1);}else if(a==='play'){clearInterval(timer);let i=0;const step=()=>{const p=root.querySelector('#cs-studio-preview');if(!p){clearInterval(timer);return;}const m=clips[i];p.replaceChildren();if(m){const node=document.createElement(m.type.startsWith('video')?'video':'img');node.src=m.url;if(node.tagName==='VIDEO'){node.muted=true;node.autoplay=true;node.playsInline=true;}p.append(node);}else p.textContent=[studioText||'Une nouvelle aventure','Au cœur de Fleurville','À très bientôt !'][i%3];if(transition!=='Aucune'&&p.animate)p.animate([{opacity:.4,transform:transition==='Zoom lent'?'scale(.96)':'scale(1)'},{opacity:1,transform:'scale(1)'}],{duration:700});i++;if(i>=(clips.length||3))clearInterval(timer);};step();if(i<(clips.length||3))timer=setInterval(step,duration*1000);return;}else if(a==='adSave'){if(!adName.trim()){feedback='Renseigne un nom de campagne.';render();return;}campaigns.push({name:adName,platform:adPlatform,goal,audience,budget,days,active:false});persist();feedback='Campagne fictive enregistrée.';}else if(a==='adToggle'){campaigns[+v].active=!campaigns[+v].active;persist();}else if(a==='adDelete'){campaigns.splice(+v,1);persist();}else if(a==='period')period=v;else if(a==='connect'){accounts[v]=!accounts[v];persist();}else if(a==='reset'){if(!confirm('Réinitialiser uniquement les données de démonstration ?'))return;posts=seed.map(p=>({...p}));campaigns=[];tags=[];track='';accounts={};persist();}render();});
        root.addEventListener('input',e=>{const t=e.target;if(t.closest('#cs-editor')){syncDraft();const h=root.querySelector('#cs-preview-title'),c=root.querySelector('#cs-preview-caption');if(h)h.textContent=draft.title||'Les aventures de Célestin';if(c)c.textContent=draft.caption;}if(t.id==='cs-search'){search=t.value;root.querySelector('#cs-track-list').innerHTML=musicRows();}if(t.id==='cs-tag-search'){tagSearch=t.value;root.querySelector('#cs-tag-list').innerHTML=tagRows();}if(t.name==='budget'||t.name==='days'){if(t.name==='budget')budget=+t.value;else days=+t.value;root.querySelector('#cs-budget').textContent=budget;root.querySelector('#cs-days').textContent=days;root.querySelector('#cs-total').textContent=budget*days+' €';}if(t.name==='duration'){duration=+t.value;root.querySelector('#cs-duration').textContent=duration;}if(t.name==='studioText'){studioText=t.value;root.querySelector('#cs-studio-preview').textContent=studioText;}if(t.name==='adName')adName=t.value;});
        root.addEventListener('change',e=>{const t=e.target;if(t.id==='cs-media'||t.id==='cs-clips'){const files=Array.from(t.files).map(f=>({name:f.name,type:f.type,url:URL.createObjectURL(f)}));if(t.id==='cs-media'){syncDraft();media=files;}else clips.push(...files);render();}if(t.name==='ratio'){ratio=t.value;render();}if(t.name==='transition')transition=t.value;if(t.name==='adPlatform')adPlatform=t.value;if(t.name==='goal')goal=t.value;if(t.name==='audience')audience=t.value;if(t.closest('#cs-editor'))syncDraft();});
        render();
        })();
        </script>
        <?php
    }
}


/** Canva REST API: delegated OAuth only. Secrets never enter the editor JS. */
final class Celestin_Canva_Connect {
    const META = '_cel_canva_credentials_v1';
    const TOKENS = '_cel_canva_tokens_v1';
    const SCOPES = 'profile:read design:meta:read design:content:read design:content:write asset:read asset:write brandtemplate:meta:read brandtemplate:content:read folder:read';
    const API = 'https://api.canva.com/rest/v1/';
    static function init(): void {
        add_action('admin_post_cel_canva_save',[__CLASS__,'save']);
        add_action('admin_post_cel_canva_connect',[__CLASS__,'connect']);
        add_action('admin_post_cel_canva_disconnect',[__CLASS__,'disconnect']);
        add_action('template_redirect',[__CLASS__,'route'],0);
    }
    static function admin_url(): string {return admin_url('admin.php?page=cel-social-canva');}
    static function callback_url(): string {return home_url('/canva-callback/','https');}
    static function return_url(): string {return home_url('/canva-return/','https');}
    private static function guard(): void {
        if(!is_user_logged_in()||!current_user_can('manage_options'))wp_die('Accès réservé à l’administration.',403);
        if(!is_ssl())wp_die('Une connexion HTTPS est nécessaire.',403);
    }
    private static function input(array $source,string $key): string {
        $v=$source[$key]??'';
        return is_string($v)?trim(wp_unslash($v)):'';
    }
    private static function random(): string {return rtrim(strtr(base64_encode(random_bytes(48)),'+/','-_'),'=');}
    private static function key(): string {return hash('sha256',wp_salt('auth').'|'.wp_salt('secure_auth').'|celestin-canva-v1',true);}
    private static function encrypt(array $value): string {
        if(!function_exists('openssl_encrypt'))throw new RuntimeException('Le serveur doit activer OpenSSL.');
        $iv=random_bytes(12);$tag='';
        $ct=openssl_encrypt(wp_json_encode($value),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$iv,$tag,'celestin-canva-v1',16);
        if($ct===false||strlen($tag)!==16)throw new RuntimeException('Chiffrement indisponible.');
        return base64_encode($iv.$tag.$ct);
    }
    private static function read(string $key): array {
        $v=get_user_meta(get_current_user_id(),$key,true);
        if(!is_string($v)||$v==='')return [];
        $raw=base64_decode($v,true);
        if($raw===false||strlen($raw)<29||!function_exists('openssl_decrypt'))return [];
        $json=openssl_decrypt(substr($raw,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'celestin-canva-v1');
        $out=is_string($json)?json_decode($json,true):null;
        return is_array($out)?$out:[];
    }
    private static function write(string $key,array $value): void {
        $encrypted=self::encrypt($value);
        if(update_user_meta(get_current_user_id(),$key,$encrypted)===false)throw new RuntimeException('Enregistrement impossible.');
    }
    private static function notice(string $message,string $type='success'): void {
        set_transient('cel_canva_notice_'.get_current_user_id(),['message'=>$message,'type'=>$type],120);
    }
    private static function back(string $message='',string $type='success'): void {
        if($message!=='')self::notice($message,$type);
        wp_safe_redirect(self::admin_url(),303);exit;
    }
    private static function post_guard(string $action): void {
        self::guard();
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die('Méthode refusée.',405);
        check_admin_referer($action);
    }
    private static function oauth(array $credentials,string $action,array $fields): array {
        $response=wp_remote_post(self::API.'oauth/'.$action,[
            'timeout'=>20,'redirection'=>0,'sslverify'=>true,
            'headers'=>['Authorization'=>'Basic '.base64_encode($credentials['id'].':'.$credentials['secret']),'Content-Type'=>'application/x-www-form-urlencoded','Accept'=>'application/json'],
            'body'=>http_build_query($fields,'','&',PHP_QUERY_RFC3986),
        ]);
        if(is_wp_error($response))throw new RuntimeException('Canva est momentanément inaccessible.');
        $status=wp_remote_retrieve_response_code($response);
        $body=json_decode(wp_remote_retrieve_body($response),true);
        if($status<200||$status>=300){
            $error=is_array($body)&&is_string($body['error']??null)?sanitize_key($body['error']):'';
            if(!in_array($error,['invalid_grant','invalid_client','invalid_request','invalid_scope','unauthorized_client','access_denied','temporarily_unavailable'],true))$error='';
            throw new RuntimeException('Canva a refusé la demande (HTTP '.$status.($error?' · '.$error:'').'). Vérifie les identifiants, les autorisations ou reconnecte ton compte.');
        }
        return is_array($body)?$body:[];
    }
    private static function revoke(array $credentials,array $tokens): void {
        if(!empty($credentials['secret'])&&!empty($tokens['refresh_token']))self::oauth($credentials,'revoke',['token'=>$tokens['refresh_token']]);
    }
    static function save(): void {
        self::post_guard('cel_canva_save');
        $old=self::read(self::META);$id=self::input($_POST,'client_id');$secret=self::input($_POST,'client_secret');
        if(!preg_match('/^[A-Za-z0-9_-]{3,160}$/D',$id))self::back('Client ID invalide.','error');
        if($secret===''&&($old['id']??'')===$id)$secret=$old['secret']??'';
        if(strlen($secret)<10||strlen($secret)>4096||preg_match('/[\x00-\x20\x7f]/',$secret))self::back('Renseigne le Client Secret Canva.','error');
        try {
            if(($old['id']??'')===$id&&($old['secret']??'')===$secret)self::back('Identifiants déjà enregistrés.');
            $tokens=self::read(self::TOKENS);
            if($tokens)self::revoke($old,$tokens);
            delete_user_meta(get_current_user_id(),self::TOKENS);
            delete_transient('cel_canva_state_'.get_current_user_id());
            self::write(self::META,['id'=>$id,'secret'=>$secret]);
            self::back('Identifiants enregistrés et chiffrés. Tu peux connecter ton compte.');
        }catch(Throwable $e){self::back($e->getMessage(),'error');}
    }
    static function connect(): void {
        self::post_guard('cel_canva_connect');
        $c=self::read(self::META);
        if(empty($c['id'])||empty($c['secret']))self::back('Enregistre tes identifiants d’abord.','error');
        if(self::read(self::TOKENS))self::back('Déconnecte le compte actuel avant de le remplacer.','error');
        try {
            $state=self::random();$verifier=self::random();
            $challenge=rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'=');
            $pending=['state'=>$state,'verifier'=>$verifier,'session'=>hash('sha256',wp_get_session_token()),'client'=>$c['id']];
            set_transient('cel_canva_state_'.get_current_user_id(),self::encrypt($pending),600);
            $url='https://www.canva.com/api/oauth/authorize?'.http_build_query([
                'response_type'=>'code','client_id'=>$c['id'],'redirect_uri'=>self::callback_url(),'scope'=>self::SCOPES,'state'=>$state,'code_challenge'=>$challenge,'code_challenge_method'=>'S256',
            ],'','&',PHP_QUERY_RFC3986);
            nocache_headers();wp_redirect($url,303);exit;
        }catch(Throwable $e){self::back('Impossible de démarrer la connexion. Vérifie OpenSSL.','error');}
    }
    private static function decrypt_pending(string $value): array {
        $raw=base64_decode($value,true);
        if($raw===false||strlen($raw)<29)return [];
        $json=openssl_decrypt(substr($raw,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'celestin-canva-v1');
        $decoded=is_string($json)?json_decode($json,true):null;return is_array($decoded)?$decoded:[];
    }
    private static function store_tokens(array $body): array {
        if(!is_string($body['access_token']??null)||$body['access_token']===''||!is_string($body['refresh_token']??null)||$body['refresh_token']===''||absint($body['expires_in']??0)<1)throw new RuntimeException('Réponse de connexion Canva incomplète.');
        $tokens=['access_token'=>$body['access_token'],'refresh_token'=>$body['refresh_token'],'expires_at'=>time()+absint($body['expires_in'])];
        self::write(self::TOKENS,$tokens);return $tokens;
    }
    static function route(): void {
        $path=rtrim((string)wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH),'/');
        $callback=rtrim((string)wp_parse_url(self::callback_url(),PHP_URL_PATH),'/');
        $return=rtrim((string)wp_parse_url(self::return_url(),PHP_URL_PATH),'/');
        if($path!==$callback&&$path!==$return)return;
        nocache_headers();header('Referrer-Policy: no-referrer');self::guard();
        if($path===$return){
            // Deliberately do not trust or consume a correlation JWT until verified return workflow is implemented.
            wp_safe_redirect(admin_url('admin.php?page=cel-social-publications'),303);exit;
        }
        $key='cel_canva_state_'.get_current_user_id();
        $raw=get_transient($key);$c=self::read(self::META);
        try {
            $pending=is_string($raw)?self::decrypt_pending($raw):[];
            $state=self::input($_GET,'state');
            if(!$pending||$state===''||!hash_equals($pending['state']??'',$state)||!hash_equals($pending['session']??'',hash('sha256',wp_get_session_token()))||($pending['client']??'')!==($c['id']??''))self::back('Connexion expirée ou non valide. Relance le bouton de connexion.','error');
            delete_transient($key);
            if(self::input($_GET,'error')!=='')self::back('Connexion annulée ou refusée par Canva.','error');
            $code=self::input($_GET,'code');
            if($code===''||strlen($code)>10000)self::back('Code de connexion manquant.','error');
            self::store_tokens(self::oauth($c,'token',['grant_type'=>'authorization_code','code'=>$code,'code_verifier'=>$pending['verifier'],'redirect_uri'=>self::callback_url()]));
            self::back('Autorisation Canva reçue. Le test du compte est disponible ci-dessous.');
        }catch(Throwable $e){self::back($e->getMessage(),'error');}
    }
    public static function access_token(): string {
        $tokens=self::read(self::TOKENS);
        if(empty($tokens['refresh_token']))throw new RuntimeException('Connecte ton compte Canva.');
        if(($tokens['expires_at']??0)>time()+90&&!empty($tokens['access_token']))return $tokens['access_token'];
        $lock='cel_canva_refresh_'.get_current_user_id();
        // Atomic option lock: Canva refresh tokens are single-use.
        $now=time();$held=(int)get_option($lock,0);
        if($held&&$held<$now-90)delete_option($lock);
        if(!add_option($lock,$now,'',false))throw new RuntimeException('Renouvellement en cours. Recharge la page.');
        try {
            $tokens=self::read(self::TOKENS);
            if(($tokens['expires_at']??0)>time()+90&&!empty($tokens['access_token']))return $tokens['access_token'];
            $c=self::read(self::META);
            if(empty($c['secret'])||empty($tokens['refresh_token']))throw new RuntimeException('Reconnecte ton compte Canva.');
            $new=self::store_tokens(self::oauth($c,'token',['grant_type'=>'refresh_token','refresh_token'=>$tokens['refresh_token']]));
            return $new['access_token'];
        }finally{delete_option($lock);}
    }
    private static function get(string $path): array {
        $token=self::access_token();
        $response=wp_remote_get(self::API.$path,['timeout'=>15,'redirection'=>0,'sslverify'=>true,'headers'=>['Authorization'=>'Bearer '.$token,'Accept'=>'application/json']]);
        if(is_wp_error($response))throw new RuntimeException('Canva est momentanément inaccessible.');
        $status=wp_remote_retrieve_response_code($response);
        $body=json_decode(wp_remote_retrieve_body($response),true);
        if($status!==200||!is_array($body))throw new RuntimeException('Test Canva non réussi (HTTP '.$status.'). Vérifie les autorisations ou reconnecte ton compte.');
        return $body;
    }
    static function disconnect(): void {
        self::post_guard('cel_canva_disconnect');
        try {
            self::revoke(self::read(self::META),self::read(self::TOKENS));
            delete_user_meta(get_current_user_id(),self::TOKENS);
            delete_transient('cel_canva_state_'.get_current_user_id());
            self::back('Compte Canva déconnecté et autorisation révoquée.');
        }catch(Throwable $e){
            // Allow recovery even when the grant is already expired or revoked. Local removal is not a remote revocation.
            delete_user_meta(get_current_user_id(),self::TOKENS);
            delete_transient('cel_canva_state_'.get_current_user_id());
            self::back('Connexion supprimée de WordPress. La révocation distante n’a pas pu être confirmée ; vérifie les applications connectées dans Canva.','warning');
        }
    }
    private static function form_start(string $action): void {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.esc_attr($action).'">';
        wp_nonce_field($action);
    }
    static function page(): void {
        if(!current_user_can('manage_options'))return;
        $c=self::read(self::META);$t=self::read(self::TOKENS);
        $key='cel_canva_notice_'.get_current_user_id();$notice=get_transient($key);delete_transient($key);
        $profile=null;$designs=null;$error='';
        if($t){try{$profile=self::get('users/me/profile');$designs=self::get('designs');}catch(Throwable $e){$error=$e->getMessage();}}
        ?>
        <div class="wrap cel-canva">
          <style>
          .cel-canva{max-width:1100px;margin:20px auto!important;color:#513422;padding:0 12px}.cel-canva *{box-sizing:border-box}.cel-canva .cv-card{padding:20px;background:#fff;border:1px solid #e7dacf;border-radius:12px;margin:14px 0}.cel-canva .cv-row{display:flex;align-items:center;gap:12px;flex-wrap:wrap;justify-content:space-between}.cel-canva h2,.cel-canva h3{margin:0 0 10px;color:#513422}.cel-canva .cv-muted{color:#806957;font-size:13px}.cel-canva label{display:block;font-weight:600;margin:12px 0 5px}.cel-canva input[type=text],.cel-canva input[type=password]{width:100%;max-width:650px;border:1px solid #e7dacf;border-radius:7px;padding:8px}.cel-canva .cv-btn{display:inline-block;background:#E89550;border:1px solid #E89550;color:#fff;padding:9px 14px;border-radius:7px;cursor:pointer;text-decoration:none;font-weight:600}.cel-canva .cv-secondary{background:#fff;border-color:#e7dacf;color:#513422}.cel-canva .cv-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:10px}.cel-canva .cv-design{border:1px solid #e7dacf;border-radius:8px;padding:9px;min-width:0}.cel-canva .cv-thumb{height:120px;background:#f8f2e9;border-radius:6px;display:grid;place-items:center;margin-bottom:8px}.cel-canva .cv-thumb img{max-width:100%;max-height:120px;object-fit:contain}.cel-canva .cv-design strong{overflow-wrap:anywhere}.cel-canva .cv-route{display:block;overflow-wrap:anywhere;margin:5px 0 10px}.cel-canva .cv-card form{margin:10px 0 0}.cel-canva .cv-status{font-weight:600;color:#805c3c}.cel-canva .cv-status.ok{color:#397447}
          </style>
          <div class="cv-row"><div><h2>Connexion Canva</h2><p class="cv-muted">Ton compte Canva · API REST OAuth · Célestin le renardeau</p></div><a class="cv-btn cv-secondary" href="<?php echo esc_url(admin_url('admin.php?page=cel-social-publications')); ?>">Studio de publications</a></div>
          <?php if(is_array($notice)): ?><div class="notice notice-<?php echo esc_attr(in_array($notice['type'],['success','error','warning'],true)?$notice['type']:'info'); ?> inline"><p><?php echo esc_html($notice['message']); ?></p></div><?php endif; ?>
          <section class="cv-card"><h3>1 · Identifiants de l’application</h3><p class="cv-muted">Renseigne les identifiants de Outside Canva → Configuration. La clé secrète est chiffrée côté serveur et n’est jamais réaffichée.</p>
          <?php self::form_start('cel_canva_save'); ?>
          <label for="cv-id">Client ID</label><input id="cv-id" type="text" name="client_id" required autocomplete="off" value="<?php echo esc_attr($c['id']??''); ?>">
          <label for="cv-secret">Client Secret</label><input id="cv-secret" type="password" name="client_secret" autocomplete="new-password" placeholder="<?php echo esc_attr(!empty($c['secret'])?'Déjà enregistré · laisser vide pour conserver':'Coller le Client Secret ici'); ?>" <?php echo empty($c['secret'])?'required':''; ?>>
          <p><button class="cv-btn" type="submit">Enregistrer les identifiants</button></p></form></section>
          <section class="cv-card"><h3>2 · Connexion du compte</h3>
          <?php if($t): ?>
            <p class="cv-status <?php echo $profile?'ok':''; ?>"><?php echo $profile?'✓ Compte connecté et vérifié : '.esc_html($profile['profile']['display_name']??'Compte Canva'):'Autorisation enregistrée · test à vérifier'; ?></p>
            <?php if($error): ?><p class="cv-muted"><?php echo esc_html($error); ?></p><?php endif; ?>
            <div class="cv-row"><a class="cv-btn cv-secondary" href="<?php echo esc_url(self::admin_url()); ?>">Tester / actualiser</a><?php self::form_start('cel_canva_disconnect'); ?><button class="cv-btn cv-secondary" type="submit">Déconnecter Canva</button></form></div>
          <?php elseif(!empty($c['secret'])): self::form_start('cel_canva_connect'); ?><button class="cv-btn" type="submit">Connecter mon compte Canva</button></form><p class="cv-muted">Tu seras redirigée vers Canva pour autoriser l’application.</p>
          <?php else: ?><p class="cv-muted">Enregistre d’abord les deux identifiants.</p><?php endif; ?>
          </section>
          <?php if(is_array($designs)): ?><section class="cv-card"><h3>3 · Mes créations Canva</h3><p class="cv-muted">Première page de résultats · accès en lecture. L’import dans les publications sera intégré séparément.</p><div class="cv-grid">
            <?php foreach(array_slice((array)($designs['items']??[]),0,30) as $design):
                $thumb=$design['thumbnail']['url']??'';$edit=$design['urls']['edit_url']??'';$host=wp_parse_url($edit,PHP_URL_HOST);
                $safeEdit=is_string($host)&&($host==='canva.com'||substr($host,-10)==='.canva.com')&&wp_parse_url($edit,PHP_URL_SCHEME)==='https';
            ?><article class="cv-design"><div class="cv-thumb"><?php if($thumb): ?><img src="<?php echo esc_url($thumb); ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php else: ?>Design Canva<?php endif; ?></div><strong><?php echo esc_html($design['title']??'Création sans titre'); ?></strong><?php if($safeEdit): ?><p><a class="cv-btn cv-secondary" href="<?php echo esc_url($edit); ?>" target="_blank" rel="noopener noreferrer">Ouvrir dans Canva</a></p><?php endif; ?></article><?php endforeach; ?>
            <?php if(empty($designs['items']))echo '<p>Aucune création trouvée.</p>'; ?>
          </div></section><?php endif; ?>
          <section class="cv-card"><h3>Configuration Canva</h3><p class="cv-muted">Redirect URL (OAuth)</p><code class="cv-route"><?php echo esc_html(self::callback_url()); ?></code><p class="cv-muted">Return URL</p><code class="cv-route"><?php echo esc_html(self::return_url()); ?></code><p class="cv-muted">Le retour ramène au studio. Le transfert automatique des designs et le remplissage des modèles ne sont pas encore activés. Aucun achat de crédits API n’est déclenché.</p></section>
        </div><?php
    }
}
Celestin_Canva_Connect::init();
