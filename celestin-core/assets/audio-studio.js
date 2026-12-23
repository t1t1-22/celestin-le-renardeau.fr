(()=>{'use strict';
// A backdrop click dismisses native dialogs in the audio atelier, using their normal cancel handlers.
let outsideDialog=null;
function onDialogBackdrop(e){const d=e.target;if(!(d instanceof HTMLDialogElement)||!d.open||!d.closest('#cel-audio-studio,#cel-audio-library-page,.cel-drafts'))return null;const r=d.getBoundingClientRect();return e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom?d:null;}
document.addEventListener('pointerdown',e=>{outsideDialog=onDialogBackdrop(e);},true);
document.addEventListener('click',e=>{const d=onDialogBackdrop(e),started=outsideDialog;outsideDialog=null;if(!d||started!==d)return;e.preventDefault();e.stopPropagation();if(d.dispatchEvent(new Event('cancel',{cancelable:true})))d.close();},true);

function soundPreview(){
 let ac,node,amp,serial=0,activeButton;
 function stop(){serial++;if(node){try{node.stop();}catch(e){}try{node.disconnect();amp.disconnect();}catch(e){}}node=null;if(activeButton){activeButton.textContent='Écouter';activeButton=null;}}
 async function play(item,btn,report){
  if(activeButton===btn){stop();return;}stop();const token=serial;activeButton=btn;btn.textContent='Chargement…';
  try{const A=window.AudioContext||window.webkitAudioContext;if(!A||!item.asset?.url)throw Error('Source audio indisponible.');ac=ac||new A();await ac.resume();const r=await fetch(item.asset.url,{credentials:'same-origin'});if(!r.ok)throw Error('Lecture impossible.');const b=await ac.decodeAudioData(await r.arrayBuffer());if(token!==serial)return;const c=item.clip,offset=c.loop?c.offset%b.duration:c.offset,len=c.loop?c.length:Math.min(c.length,b.duration-offset);if(!(len>0))throw Error('Extrait vide.');const at=ac.currentTime+.02,level=t=>c.gain*(c.fadeIn>0?Math.max(0,Math.min(1,t/c.fadeIn)):1)*(c.fadeOut>0?Math.max(0,Math.min(1,(c.length-t)/c.fadeOut)):1);node=ac.createBufferSource();amp=ac.createGain();node.buffer=b;node.loop=!!c.loop;node.connect(amp);amp.connect(ac.destination);amp.gain.setValueAtTime(level(0),at);for(const t of [c.fadeIn,c.length-c.fadeOut,len].filter(t=>t>0&&t<=len).sort((a,b)=>a-b))amp.gain.linearRampToValueAtTime(level(t),at+t);node.onended=()=>{if(token===serial)stop();};node.start(at,offset);node.stop(at+len);btn.textContent='Arrêter';}catch(e){if(token===serial){stop();report(e.message);}}
 }return {play,stop};
}
// Add the workshop's audio library to the standard WordPress media router.
function attachAudioLibrary(frame,onPick,{nonce='',presets=false}={}){
 if(!frame||!window.wp?.media?.View||typeof onPick!=='function')return;
 if(!nonce){try{nonce=JSON.parse(document.getElementById('cel-audio-studio')?.dataset.config||'{}').nonce||window.celestinAudioLibraryNonce||'';}catch(e){nonce=window.celestinAudioLibraryNonce||'';}}
 if(!nonce)return;
 const mode='celestin-audio-library',preview=soundPreview();
 let serial=0,active=false;
 const el=(tag,cls,text)=>{const node=document.createElement(tag);if(cls)node.className=cls;if(text!==undefined)node.textContent=text;return node;};
 const btn=(text,fn,cls='button')=>{const node=el('button',cls,text);node.type='button';node.onclick=fn;return node;};
 if(!document.getElementById('cel-audio-media-tab-style')){
  const css=el('style');css.id='cel-audio-media-tab-style';css.textContent='.media-frame.cel-audio-library-active .media-frame-toolbar{display:none}.media-frame.cel-audio-library-active .media-frame-content{bottom:0}.cel-audio-media-panel{height:100%;overflow:auto;box-sizing:border-box;padding:16px;background:#fff}.cel-audio-media-tools{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:12px}.cel-audio-media-tools input{flex:1;min-width:160px}.cel-audio-media-row{display:flex;gap:9px;align-items:center;border-bottom:1px solid #e5e0d8;padding:11px 0}.cel-audio-media-info{flex:1;min-width:0;overflow-wrap:anywhere}.cel-audio-media-info small{display:block;color:#646970;margin-top:3px}.cel-audio-media-row .button{flex:none}.cel-audio-media-status{color:#646970}.cel-audio-media-status[role=alert]{color:#a1262d}@media(max-width:600px){.cel-audio-media-panel{padding:10px}.cel-audio-media-row{gap:5px;flex-wrap:wrap}.cel-audio-media-info{flex-basis:100%}}';document.head.append(css);
 }
 function leave(){active=false;serial++;preview.stop();frame.$el?.removeClass('cel-audio-library-active');}
 frame.on('router:render:browse',router=>{router.set(mode,{text:'Bibliothèque audio',priority:60});});
 frame.on('content:render:'+mode,()=>{
  active=true;const token=++serial;frame.$el?.addClass('cel-audio-library-active');
  const panel=el('div','cel-audio-media-panel'),tools=el('div','cel-audio-media-tools'),search=el('input'),list=el('div'),msg=el('p','cel-audio-media-status','Chargement de la bibliothèque…');
  search.type='search';search.placeholder='Rechercher un audio ou une catégorie…';search.setAttribute('aria-label','Rechercher un audio');msg.setAttribute('role','status');
  let rows=[],favorites=false,choosing=false;
  const filter=btn('☆ Favoris',()=>{favorites=!favorites;filter.textContent=(favorites?'★':'☆')+' Favoris';filter.setAttribute('aria-pressed',String(favorites));draw();});filter.setAttribute('aria-pressed','false');
  tools.append(search,filter);panel.append(tools);
  if(!presets)panel.append(el('p','description','La sélection utilise le fichier audio complet. Les réglages d’extrait restent réservés au montage audio.'));
  panel.append(msg,list);
  function draw(){
   preview.stop();list.replaceChildren();const q=search.value.trim().toLocaleLowerCase();
   const visible=rows.filter(x=>(!favorites||x.favorite)&&(x.name+' '+(x.category||'')).toLocaleLowerCase().includes(q)).sort((a,b)=>Number(b.favorite)-Number(a.favorite)||a.name.localeCompare(b.name,'fr'));
   for(const item of visible){
    const row=el('div','cel-audio-media-row'),info=el('div','cel-audio-media-info');info.append(el('strong','',(item.favorite?'★ ':'')+item.name),el('small','',(item.category||'Sans catégorie')+' · '+Number(item.clip?.length||0).toLocaleString('fr-FR',{maximumFractionDigits:2})+' s'));
    const listen=btn('Écouter',()=>preview.play(item,listen,t=>{msg.textContent=t;msg.setAttribute('role','alert');}));
    const choose=btn('Choisir',async()=>{if(choosing||!item.asset)return;choosing=true;choose.disabled=true;preview.stop();try{await onPick(item);frame.close();}catch(e){msg.textContent=e.message||String(e);msg.setAttribute('role','alert');choosing=false;choose.disabled=false;}},'button button-primary');
    listen.disabled=choose.disabled=!item.asset?.url;row.append(info,listen,choose);list.append(row);
   }
   if(!visible.length)list.append(el('p','','Aucun audio trouvé.'));
  }
  search.oninput=draw;frame.content.set(new wp.media.View({controller:frame,el:panel}));
  const body=new URLSearchParams({action:'cel_studio_library',nonce});
  fetch(window.ajaxurl,{method:'POST',credentials:'same-origin',body}).then(r=>r.json()).then(j=>{if(!active||token!==serial)return;if(!j.success)throw Error(j.data?.message||'Bibliothèque indisponible.');rows=Array.isArray(j.data)?j.data:[];msg.textContent='';draw();}).catch(e=>{if(active&&token===serial){msg.textContent=e.message;msg.setAttribute('role','alert');}});
 });
 frame.on('content:deactivate:'+mode,leave);
 frame.on('content:render:browse',leave);frame.on('content:render:upload',leave);frame.on('close',leave);
}
window.celestinAttachAudioLibrary=attachAudioLibrary;
function initLibraryPage(){
 const root=document.getElementById('cel-audio-library-page');if(!root)return;
 const list=root.querySelector('.cel-sound-list'),search=root.querySelector('.cel-sound-search'),msg=root.querySelector('.cel-sound-status'),preview=soundPreview();let rows=[],onlyFavorites=false;
 const report=t=>{msg.textContent=t;};const el=(tag,cls,t)=>{const e=document.createElement(tag);if(cls)e.className=cls;if(t!==undefined)e.textContent=t;return e;};
 const btn=(t,fn)=>{const e=el('button','button',t);e.type='button';e.onclick=fn;return e;};
 async function api(action,data={}){const f=new FormData();f.append('action',action);f.append('nonce',root.dataset.nonce);Object.entries(data).forEach(([k,v])=>f.append(k,v));const r=await fetch(window.ajaxurl,{method:'POST',credentials:'same-origin',body:f});const j=await r.json();if(!j.success)throw Error(j.data?.message||'Erreur serveur.');return j.data;}
 function draw(){preview.stop();list.replaceChildren();const q=search.value.trim().toLocaleLowerCase(),visible=rows.filter(x=>(!onlyFavorites||x.favorite)&&(x.name+' '+x.category).toLocaleLowerCase().includes(q));root.querySelector('.cel-sound-count').textContent=visible.length+' audio(s)';for(const [origin,title] of [['sound','Bruitages / sons générés'],['montage','Extraits de montages']]){const section=el('section','cel-sound-section'),items=visible.filter(x=>(x.origin||'montage')===origin).sort((a,b)=>Number(b.favorite)-Number(a.favorite)||a.name.localeCompare(b.name,'fr'));section.append(el('h2','',title+' ('+items.length+')'));for(const item of items){const row=el('div','cel-sound-row'),info=el('div','cel-sound-info');info.append(el('strong','',item.name),el('small','',[(item.category||'Sans catégorie'),Number(item.clip.length).toLocaleString('fr-FR',{maximumFractionDigits:2})+' s',item.asset?.name||'Source introuvable'].join(' · ')));const star=btn(item.favorite?'★':'☆',async()=>{star.disabled=true;try{const result=await api('cel_studio_library_favorite',{id:item.key,favorite:item.favorite?'0':'1'});item.favorite=result.favorite;draw();}catch(e){report(e.message);star.disabled=false;}});star.classList.add('cel-sound-star');star.setAttribute('aria-pressed',String(item.favorite));star.setAttribute('aria-label',item.favorite?'Retirer des favoris':'Ajouter aux favoris');star.title=star.getAttribute('aria-label');const play=btn('Écouter',()=>preview.play(item,play,report));play.disabled=!item.asset;const remove=btn('Retirer',async()=>{if(!confirm('Retirer cet audio de la bibliothèque ? Les montages et les fichiers sources restent intacts.'))return;try{await api('cel_studio_library_remove',{id:item.key});rows=rows.filter(x=>x.key!==item.key);draw();report('Audio retiré.');}catch(e){report(e.message);}});row.append(star,info,play,remove);section.append(row);}if(!items.length)section.append(el('p','',q||onlyFavorites?'Aucun résultat.':'Aucun audio enregistré pour le moment.'));list.append(section);}}
 const favoriteFilter=root.querySelector('.cel-sound-favorites');favoriteFilter.onclick=()=>{onlyFavorites=!onlyFavorites;favoriteFilter.setAttribute('aria-pressed',String(onlyFavorites));favoriteFilter.textContent=(onlyFavorites?'★':'☆')+' Favoris';draw();};
 const dialog=root.querySelector('.cel-sound-upload-dialog'),form=dialog.querySelector('form'),file=form.elements.audio,fields=dialog.querySelector('.cel-sound-upload-fields'),uploadStatus=dialog.querySelector('.cel-sound-upload-status'),submit=form.querySelector('[type=submit]'),cancel=form.querySelector('.cel-sound-cancel');let pending=[],uploading=false;
 function resetUpload(){form.reset();fields.replaceChildren();pending=[];uploadStatus.textContent='';submit.disabled=false;}
 root.querySelector('.cel-sound-upload').onclick=()=>{resetUpload();dialog.showModal();};cancel.onclick=()=>{if(!uploading)dialog.close();};dialog.addEventListener('cancel',e=>{if(uploading)e.preventDefault();});
 file.onchange=()=>{fields.replaceChildren();pending=[];for(const f of file.files){const group=el('div',''),nameLabel=el('label','','Nom'),name=el('input',''),categoryLabel=el('label','','Catégorie'),category=el('input','');name.value=f.name.replace(/\.[^.]+$/,'').replace(/_/g,' ');name.required=true;name.maxLength=150;category.value='Bruitage';category.maxLength=80;nameLabel.append(name);categoryLabel.append(category);group.append(el('small','',f.name),nameLabel,categoryLabel);fields.append(group);pending.push({f,name,category,group});}};
 form.onsubmit=async e=>{e.preventDefault();if(uploading||!pending.length)return;uploading=true;submit.disabled=cancel.disabled=file.disabled=true;let done=0;const total=pending.length,errors=[];for(const item of [...pending]){uploadStatus.textContent='Import '+(done+1)+' / '+total+'…';try{const saved=await api('cel_studio_library_upload',{audio:item.f,name:item.name.value,category:item.category.value});rows.push(saved);pending=pending.filter(x=>x!==item);item.group.remove();done++;}catch(err){errors.push(item.f.name+' : '+err.message);}}uploading=false;submit.disabled=cancel.disabled=file.disabled=false;search.value='';onlyFavorites=false;favoriteFilter.setAttribute('aria-pressed','false');favoriteFilter.textContent='☆ Favoris';draw();if(errors.length){uploadStatus.textContent=done+' importé(s). '+errors.join(' ; ');}else{dialog.close();report(done+' bruitage(s) importé(s).');}};

 search.oninput=draw;api('cel_studio_library').then(data=>{rows=data;draw();report('');}).catch(e=>report(e.message));window.addEventListener('pagehide',preview.stop);
}
function init(){
 initLibraryPage();
 const root=document.getElementById('cel-audio-studio');if(!root||root.dataset.ready)return;root.dataset.ready='1';
 const cfg=JSON.parse(root.dataset.config),app=root.querySelector('.cs-app'),hidden=root.querySelector('[name=audio_studio_json]'),form=root.closest('form');
 const setup=document.createElement('div');setup.id='cel-audio-setup';
 const setupColumn=root.closest('.draft-audio-header')?.querySelector('.draft-heading > .draft-title-field');
 function placeSetup(){if(document.fullscreenElement===root||!setupColumn)root.insertBefore(setup,app);else setupColumn.append(setup);}
 placeSetup();document.addEventListener('fullscreenchange',()=>{placeSetup();refreshWaves();});
 const clone=x=>JSON.parse(JSON.stringify(x)),clamp=(n,a,b)=>Math.max(a,Math.min(b,n)),round=n=>Math.round(n*1000)/1000,uid=()=>globalThis.crypto?.randomUUID?.()||Date.now().toString(36)+Math.random().toString(36).slice(2);
 const names={intro:'Introduction',title:'Célestin présente… / titre',voice:'Narration',outro:'Outro',music:'Musique de fond',effect:'Bruitage'};
 const order=['intro','title','voice','outro'];const assets={...cfg.assets},buffers=new Map(),lengths=new Map();let defaults=cfg.defaults||{};
 Object.values(defaults).filter(Boolean).forEach(a=>assets[a.id]=a);
 const fresh=()=>({version:0,title:'',description:'',created:'',modified:'',initialized:false,sources:[],clips:[],muted:[],tracks:2,annotations:[],annotationTracks:{},trackNames:{}});
 const projects={full:{...fresh(),...(cfg.projects.full||{})},summary:{...fresh(),...(cfg.projects.summary||{})}};
 const history={full:{...(cfg.projects.history?.full||{})},summary:{...(cfg.projects.history?.summary||{})}},active={full:cfg.projects.active?.full||uid(),summary:cfg.projects.active?.summary||uid()};
 function validVersion(n){return Number.isSafeInteger(Number(n))&&Number(n)>0&&Number(n)<=1000000?Number(n):0;}
 function assignVersion(p,n){p.version=n;p.title='Version '+n;return p;}
 function normalizeVersions(entries){
  const used=new Set(),pending=[];
  for(const p of entries){const old=String(p.title||'').trim(),match=old.match(/^(?:version\s*|v\s*)(\d+)$/i),n=validVersion(p.version)||validVersion(match?.[1]);
   if(old&&old!=='Montage initial'&&!match&&old!=='Montage restauré'){p.description=[p.description,'Ancien titre : '+old].filter(Boolean).join('\n').slice(0,3000);}
   if(n&&!used.has(n)){used.add(n);assignVersion(p,n);}else pending.push(p);
  }
  let n=1;for(const p of pending){while(used.has(n))n++;assignVersion(p,n);used.add(n);}
 }
 for(const k of ['full','summary'])normalizeVersions([...Object.values(history[k]),projects[k]]);
 function nextVersion(k){return Math.max(0,validVersion(projects[k].version),...Object.values(history[k]).map(p=>validVersion(p.version)))+1;}
 const baseZoom=8;let kind='full',selected='',selectedKeys=new Set(),multiMode=false,position=0,zoom=baseZoom,waveGain=1,playing=false,ctx=null,nodes=[],started=0,origin=0,frame=0,token=0,busy=false;
 const undo={full:[],summary:[]},redo={full:[],summary:[]};const exportStates=new Map(),savedExports=new Map(Object.entries(cfg.exports||{}).map(([id,e])=>[Number(id),e]));let message='',notePopup=null,noteMarker=null,notePinned=false;const sourceView={full:{open:false,missing:null},summary:{open:false,missing:null}};
 const project=()=>projects[kind],voice=c=>order.includes(c.role),track=c=>c.lane||(c.role==='effect'?'effect'+c.track:c.role==='music'?'music':'voice');
 function assignLane(c,key){c.lane=key;if(c.role==='effect'&&key.startsWith('effect'))c.track=Number(key.slice(6));}
 function tracks(p,count=p.tracks){
  const effects=Array.from({length:count},(_,i)=>['effect'+(i+1),'Bruitages '+(i+1)]);
  return [['voice','Voix'],...effects,['music','Musique']].map(([key,label])=>[key,p.trackNames?.[key]||label]);
 }
 function fillTrackSelect(select,entries){
  for(const [key,name] of entries){const option=elem('option','',name);option.value=key;select.append(option);}
 }
 const duration=p=>Math.max(0,...p.clips.filter(c=>c.role!=='music').map(c=>c.start+c.length),...p.clips.filter(c=>c.role==='music').map(c=>c.start+c.length));
 const voiceEnd=p=>Math.max(0,...p.clips.filter(voice).map(c=>c.start+c.length));
 function selectOnly(key=''){selected=key;selectedKeys=new Set(key?[key]:[]);}
 function selectedClips(){return project().clips.filter(c=>selectedKeys.has(c.key));}
 function pruneSelection(){const keys=new Set(project().clips.map(c=>c.key));selectedKeys=new Set([...selectedKeys].filter(k=>keys.has(k)));if(!selectedKeys.has(selected))selected=[...selectedKeys].at(-1)||'';}
 function toggleSelection(key){if(selectedKeys.has(key)){selectedKeys.delete(key);if(selected===key)selected=[...selectedKeys].at(-1)||'';}else{selectedKeys.add(key);selected=key;}}
 const selectedClip=()=>project().clips.find(c=>c.key===selected);
 function groupDelta(clips,delta){return round(clamp(delta,-Math.min(...clips.map(c=>c.start)),Math.max(0,1200-Math.max(...clips.map(c=>c.start+c.length)))));}
 function linkedClips(clips,p=project()){const groups=new Set(clips.map(c=>c.linkGroup).filter(Boolean)),keys=new Set(clips.map(c=>c.key));return p.clips.filter(c=>keys.has(c.key)||(c.linkGroup&&groups.has(c.linkGroup)));}
 function cleanLinks(p){const counts=new Map();for(const c of p.clips)if(c.linkGroup)counts.set(c.linkGroup,(counts.get(c.linkGroup)||0)+1);for(const c of p.clips)if(c.linkGroup&&counts.get(c.linkGroup)<2)delete c.linkGroup;}
 function linkSelection(){const clips=linkedClips(selectedClips());if(clips.length<2||busy)return;mutate(()=>{const group=uid();for(const c of clips)c.linkGroup=group;selectedKeys=new Set(clips.map(c=>c.key));selected=clips.at(-1).key;});status('Extraits liés : leurs décalages resteront synchronisés.');}
 function unlinkSelection(){const clips=linkedClips(selectedClips());if(!clips.some(c=>c.linkGroup)||busy)return;mutate(()=>{for(const c of clips)delete c.linkGroup;});status('Liaison supprimée. Les extraits restent à leur position.');}
 function moveLinked(c,start){const clips=linkedClips([c]),delta=groupDelta(clips,start-c.start);for(const item of clips){item.start=round(item.start+delta);item.common=false;}}
 function dragGroup(e,c,clip){
  const clips=linkedClips(selectedClips()),old=clips.map(clone),body=clip.closest('.cs-timeline'),sc=body.closest('.cs-scroll'),x=e.clientX,scale=zoom,scrollStart=sc.scrollLeft;
  const elements=clips.map(c=>[...body.querySelectorAll('.cs-clip')].find(el=>el.dataset.clipKey===c.key));
  let delta=0,changed=false;
  clip.setPointerCapture(e.pointerId);
  function moving(ev){const pixels=ev.clientX-x+sc.scrollLeft-scrollStart;if(!changed&&Math.abs(pixels)<3)return;changed=true;delta=groupDelta(old,pixels/scale);
   if(!ev.shiftKey){let best=7;for(const src of old){for(const other of project().clips){if(old.some(item=>item.key===other.key)||track(src)!==track(other))continue;for(const target of [other.start+other.length-src.start,other.start-src.start-src.length]){const d=Math.abs(target-delta)*scale;if(d<best&&Math.abs(groupDelta(old,target)-target)<.001){best=d;delta=round(target);}}}}}
   elements.forEach((el,i)=>{if(el){el.classList.add('cs-dragging');el.style.left=112+(old[i].start+delta)*scale+'px';}});
  }
  function end(ev){clip.removeEventListener('pointermove',moving);clip.removeEventListener('pointerup',end);clip.removeEventListener('pointercancel',end);clip.removeEventListener('lostpointercapture',end);
   if(ev.type==='pointerup'&&changed&&Math.abs(delta)>=.001){checkpoint();clips.forEach((item,i)=>{item.start=round(old[i].start+delta);item.common=false;});persist();}
   else if(ev.type==='pointerup'&&!changed){seek(clamp((ev.clientX-body.getBoundingClientRect().left-112)/zoom,c.start,c.start+c.length));}
   render();root.focus({preventScroll:true});
  }
  clip.addEventListener('pointermove',moving);clip.addEventListener('pointerup',end);clip.addEventListener('pointercancel',end);clip.addEventListener('lostpointercapture',end);
 }
 function persist(touch=true){if(touch){const p=project(),now=new Date().toISOString();p.modified=now;const dates=setup.querySelector('.cs-project-dates');if(dates)dates.textContent=dateSummary(p);const option=setup.querySelector('.cs-project-bar select option:checked');if(option)option.textContent=versionLabel(p);}hidden.value=JSON.stringify({...projects,history,active});hidden.dispatchEvent(new Event('change',{bubbles:true}));refreshExportFreshness();}
 function checkpoint(){undo[kind].push(clone(project()));if(undo[kind].length>40)undo[kind].shift();redo[kind]=[];}
 function audioSignature(p){
  const n=v=>Math.round((Number(v)||0)*1000000)/1000000;
  const muted=new Set(p.muted||[]);
  return JSON.stringify((p.clips||[]).map(c=>[Number(c.id),n(c.start),n(c.offset),n(c.length),n(c.gain),n(c.fadeIn),n(c.fadeOut),!!c.loop,!!c.mute||muted.has(track(c))]).sort((a,b)=>JSON.stringify(a).localeCompare(JSON.stringify(b))));
 }
 function currentExport(){
  const p=project(),ids=new Set([...form.querySelectorAll('.draft-audio-compact .media-id')].map(e=>Number(e.value)));
  const matches=[...savedExports].filter(([id,e])=>ids.has(id)&&e.kind===kind&&Number(e.project.version)===Number(p.version)).sort((a,b)=>Number(b[1].timestamp||0)-Number(a[1].timestamp||0)||b[0]-a[0]);
  return matches.length&&audioSignature(matches[0][1].project)===audioSignature(p);
 }
 function refreshExportFreshness(){const el=app.querySelector('.cs-export-freshness');if(!el)return;const ok=!!currentExport();el.dataset.current=String(ok);el.textContent=ok?'✓ Export à jour':'Export non à jour';}
 function drawExportState(el,state){if(!el)return;el.replaceChildren();el.dataset.tone=state?.tone||'';el.hidden=!state?.t;if(!state?.t)return;el.append(elem('span','',state.t));if(Number.isFinite(state.progress)){const bar=elem('progress','cs-export-progress');bar.max=100;bar.value=state.progress;bar.setAttribute('aria-label',state.t);el.append(bar);}}
 function exportState(t,tone,progress){const key=kind+':'+active[kind],state={t,tone,progress};exportStates.set(key,state);drawExportState(app.querySelector('.cs-export-status'),state);}
 function exportProgress(label,done,total,start){const p=clamp(done/total,0,1),seconds=(performance.now()-start)/1000,remaining=p>0&&seconds>=.5?Math.ceil(seconds*(1-p)/p):null;const eta=remaining===null?'Calcul du temps restant…':remaining>60?Math.floor(remaining/60)+' min '+String(remaining%60).padStart(2,'0')+' s':remaining+' s';exportState(label+' · '+Math.floor(p*100)+' % · '+(remaining===null?eta:'Reste ~ '+eta),'pending',p*100);}
 async function runExport(){if(busy)return;exportState('Préparation…','pending');await task(async()=>{try{await exportAudio();}catch(e){exportState(e.message||String(e),'red');}});}
 function status(t){message=t;const s=app.querySelector('.cs-status');if(s)s.textContent=t;}
 function mutate(fn){stop();checkpoint();fn(project());cleanLinks(project());persist();render();}
 function button(label,fn,disabled=false){const b=document.createElement('button');b.type='button';b.className='button';b.textContent=label;b.disabled=disabled||busy;b.onclick=fn;return b;}
 function elem(tag,cls,text){const e=document.createElement(tag);if(cls)e.className=cls;if(text!==undefined)e.textContent=text;return e;}
 function fmt(n){const sec=Math.max(0,n);return String(Math.floor(sec/60)).padStart(2,'0')+':'+String(Math.floor(sec%60)).padStart(2,'0')+'.'+String(Math.floor(sec%1*10));}
 function context(){if(!ctx){const A=window.AudioContext||window.webkitAudioContext;if(!A)throw Error('Navigateur audio incompatible.');ctx=new A();}return ctx;}
 async function buffer(id){if(!buffers.has(id)){const a=assets[id];if(!a?.url)throw Error('Fichier source introuvable ('+id+').');buffers.set(id,(async()=>{const r=await fetch(a.url,{credentials:'same-origin'});if(!r.ok)throw Error('Lecture impossible : '+a.name);const b=await context().decodeAudioData(await r.arrayBuffer());lengths.set(id,b.duration);return b;})().catch(e=>{buffers.delete(id);throw e;}));}return buffers.get(id);}
 function mediaPick(){return new Promise(resolve=>{if(!window.wp?.media){status('Médiathèque WordPress indisponible.');resolve(null);return;}const f=wp.media({title:'Choisir un fichier audio',library:{type:'audio'},multiple:false});let done=false;function finish(a,preset=null){if(done||!a?.id||!a.url)return;done=true;const out={id:Number(a.id),url:a.url,name:a.name||a.title||a.filename};assets[out.id]=out;resolve({...out,preset});}f.on('select',()=>{const a=f.state().get('selection').first()?.toJSON();finish(a);});attachAudioLibrary(f,item=>finish(item.asset,item),{nonce:cfg.nonce,presets:true});f.on('close',()=>{if(!done)setTimeout(()=>{if(!done){done=true;resolve(null);}},0);});f.open();});}
 async function request(action,data){const f=new FormData();f.append('action',action);f.append('nonce',cfg.nonce);Object.entries(data).forEach(([k,v])=>f.append(k,v));const r=await fetch(window.ajaxurl,{method:'POST',credentials:'same-origin',body:f});let j;try{j=await r.json();}catch(e){throw Error(r.status===413?'Le serveur a refusé la taille de l’envoi (HTTP 413).':'Réponse serveur invalide (HTTP '+r.status+').');}if(!j.success)throw Error(j.data?.message||'Erreur serveur.');return j.data;}
 async function task(fn){if(busy)return;busy=true;render();try{await fn();}catch(e){status(e.message||String(e));}finally{busy=false;render();}}
 function make(a,role,length,common=false,layer=1){return {key:uid(),id:a.id,role,track:role==='effect'?layer:0,start:0,offset:0,length:round(Math.min(length,1200)),gain:role==='music'?.15:1,fadeIn:0,fadeOut:0,mute:false,loop:role==='music',common};}
 function fitMusic(p){const end=voiceEnd(p);p.clips.filter(c=>c.role==='music'&&c.loop).forEach(c=>{c.length=round(Math.max(.01,end-c.start));});}
 const narrationStart=p=>{const starts=p.clips.filter(c=>c.role==='voice').map(c=>c.start);return starts.length?Math.min(...starts):null;};
 const musicLeadStart=p=>Math.max(0,round((narrationStart(p)??0)-2));
 function arrange(p,k,previousLead=musicLeadStart(p)){let cursor=0;for(const r of order){const cs=p.clips.filter(c=>c.role===r).sort((a,b)=>a.start-b.start);for(const c of cs){c.start=round(cursor);cursor+=c.length;}}if(k==='full'&&narrationStart(p)!==null){const music=p.clips.filter(c=>c.role==='music'&&c.loop);if(music.length===1&&Math.abs(music[0].start-previousLead)<.011)music[0].start=musicLeadStart(p);}fitMusic(p);}
 function applySourcePreset(c,preset,duration){
  if(!preset)return c;const v=preset.clip||{},offset=clamp(Number(v.offset)||0,0,Math.max(0,duration-.001)),loop=!!v.loop&&['music','effect'].includes(c.role);
  const length=Math.min(1200,Number(v.length)||0,loop?1200:duration-offset);
  if(length<=0)throw Error('Extrait audio vide.');
  c.offset=round(offset);c.length=round(length);c.loop=loop;c.label=preset.name;
  c.gain=clamp(Number.isFinite(Number(v.gain))?Number(v.gain):c.gain,0,2);
  c.fadeIn=round(clamp(Number(v.fadeIn)||0,0,c.length));c.fadeOut=round(clamp(Number(v.fadeOut)||0,0,c.length));
  return c;
 }
 async function setSource(role,a,common=false){const p=project();if(p.clips.filter(c=>c.role===role).length>1&&!confirm('Remplacer tous les extraits de cette source ? Le fichier original reste intact.'))return;if(!a){mutate(p=>{const lead=musicLeadStart(p);p.clips=p.clips.filter(c=>c.role!==role);if(voice({role}))arrange(p,kind,lead);});return;}assets[a.id]={id:a.id,url:a.url,name:a.name};const b=await buffer(a.id),c=applySourcePreset(make(a,role,b.duration,common),a.preset,b.duration);mutate(p=>{const lead=musicLeadStart(p),old=p.clips.filter(c=>c.role===role);p.clips=p.clips.filter(c=>c.role!==role);p.clips.push(c);p.initialized=true;if(voice(c))arrange(p,kind,lead);else{c.start=old[0]?.start??(kind==='full'&&role==='music'?musicLeadStart(p):0);fitMusic(p);}selectOnly(c.key);});}
 async function chooseExtraSource(source){
  const p=project(),existing=p.clips.filter(c=>c.sourceRow===source.key);
  if(p.clips.length>=200&&!existing.length)throw Error('Limite de 200 extraits atteinte.');
  if(existing.length>1&&!confirm('Remplacer tous les extraits de cette source audio ?'))return;
  const a=await mediaPick();if(!a)return;
  const b=await buffer(a.id),old=existing[0],clip=applySourcePreset(make(a,'effect',b.duration),a.preset,b.duration);
  if(clip.length<=0)throw Error('Fichier audio vide.');
  clip.sourceRow=source.key;clip.label=a.preset?.name||a.name;
  clip.start=round(clamp(old?.start??position,0,1200-clip.length));
  assignLane(clip,old?track(old):'effect1');
  mutate(p=>{
   if(!p.tracks&&track(clip)==='effect1')p.tracks=1;
   p.clips=p.clips.filter(c=>c.sourceRow!==source.key);
   p.clips.push(clip);selectOnly(clip.key);
  });
 }
 let sourceAudio=null,sourcePlayButton=null;
 function stopSourcePreview(){
  const audio=sourceAudio,btn=sourcePlayButton;
  sourceAudio=null;sourcePlayButton=null;
  if(audio){audio.pause();audio.removeAttribute('src');audio.load();}
  if(btn){setIcon(btn,'play','Écouter la source');btn.closest('.cs-source-tool').dataset.tip='Écouter la source';btn.setAttribute('aria-pressed','false');btn.removeAttribute('title');}
 }
 function sourceTool(icon,label,fn,disabled=false){
  const wrap=elem('span','cs-source-tool'),b=iconButton(icon,label,fn,disabled);
  wrap.dataset.tip=label;b.removeAttribute('title');wrap.append(b);return wrap;
 }
 function chooseSourceClip(clips,title,action){
  if(clips.length===1){action(clips[0]);return;}
  if(!clips.length)return;
  const d=soundDialog(title),label=elem('label','','Choisir un extrait'),select=elem('select','');
  clips.forEach((c,i)=>{const o=elem('option','',(assets[c.id]?.name||c.label||'Audio')+' · '+clock(c.start)+' · '+Number(c.length).toLocaleString('fr-FR',{maximumFractionDigits:2})+' s');o.value=String(i);select.append(o);});
  label.append(select);d.append(label,button('Annuler',()=>d.close()),button('Continuer',()=>{const c=clips[Number(select.value)];d.close();if(c)action(c);}));d.showModal();select.focus();
 }
 function sourcePlay(clips){
  const wrap=sourceTool('play','Écouter la source',()=>{
   if(sourcePlayButton===b){stopSourcePreview();return;}
   const playClip=c=>{
    stop();libraryPreview.stop();
    const audio=new Audio(assets[c.id].url);sourceAudio=audio;sourcePlayButton=b;
    setIcon(b,'pause','Arrêter la lecture');b.removeAttribute('title');wrap.dataset.tip='Arrêter la lecture';b.setAttribute('aria-pressed','true');
    const fail=()=>{if(sourceAudio===audio){stopSourcePreview();status('Impossible de lire cette source audio.');}};
    audio.addEventListener('ended',()=>{if(sourceAudio===audio)stopSourcePreview();},{once:true});
    audio.addEventListener('error',fail,{once:true});audio.play().catch(fail);
   };
   const unique=[...new Map(clips.map(c=>[c.id,c])).values()];
   chooseSourceClip(unique,'Écouter un fichier source',playClip);
  },!clips.length),b=wrap.firstElementChild;
  b.setAttribute('aria-pressed','false');return wrap;
 }
 function sourceSave(clips){
  return sourceTool('library','Enregistrer une variante dans la bibliothèque audio',()=>chooseSourceClip(clips,'Choisir la variante à enregistrer',saveSound),!clips.length);
 }
 window.addEventListener('pagehide',stopSourcePreview);
 function extraSourceRow(p,source){
  const clips=p.clips.filter(c=>c.sourceRow===source.key),ready=clips.filter(sourceReady),hasFile=ready.length>0;
  const row=elem('div','cs-source cs-extra-source'),name=elem('input','cs-source-name');
  name.type='text';name.maxLength=80;name.value=source.name;name.placeholder='Nom de la source';
  name.id='cs-source-name-'+source.key;name.setAttribute('aria-label','Nom de la source audio');
  name.disabled=busy;
  let editing=false;
  name.oninput=()=>{if(!editing){checkpoint();editing=true;}source.name=name.value;persist();};
  name.onblur=()=>{editing=false;};
  if(hasFile)row.dataset.missing='false';
  const state=elem('span',hasFile?'cs-source-state':'cs-source-state cs-source-state-empty',hasFile?'✓':'');
  if(!hasFile)state.setAttribute('aria-hidden','true');
  row.append(sourcePlay(ready),name,state);
  row.append(
   elem('span','cs-source-filename',hasFile?(ready[0].label||assets[ready[0].id]?.name||'Source')+(ready.length>1?' · '+ready.length+' extraits':''):'À importer'),
   sourceTool(hasFile?'redo':'soundplus',hasFile?'Remplacer le fichier audio':'Choisir un fichier audio',()=>task(()=>chooseExtraSource(source))),
   sourceSave(ready),
   sourceTool('trash','Supprimer la source audio',()=>{
    if(clips.length&&!confirm('Supprimer cette source audio et ses extraits du montage ?'))return;
    mutate(p=>{
     p.sources=p.sources.filter(s=>s.key!==source.key);
     p.clips=p.clips.filter(c=>c.sourceRow!==source.key);
    });
   })
  );
  return row;
 }
 async function initialize(k){const p=projects[k];if(p.initialized)return;const roles=k==='full'?['intro','outro','music']:['music'];const clips=[];for(const r of roles){const a=defaults[r];if(!a)continue;try{const b=await buffer(a.id);clips.push(make(a,r,b.duration,true));}catch(e){status(e.message);}}if(p.initialized)return;p.clips.push(...clips);p.initialized=true;if(!p.created)p.created=new Date().toISOString();arrange(p,k);persist();}
 function stop(){stopSourcePreview();token++;if(playing&&ctx)position=clamp(origin+ctx.currentTime-started,0,duration(project()));playing=false;cancelAnimationFrame(frame);for(const n of nodes){try{n.stop();}catch(e){}try{n.disconnect();}catch(e){}}nodes=[];paintHead();}
 function gainAt(c,t){let g=c.gain;if(c.fadeIn>0)g*=clamp(t/c.fadeIn,0,1);if(c.fadeOut>0)g*=clamp((c.length-t)/c.fadeOut,0,1);return g;}
 async function schedule(ac,p,from,base){const list=[];try{for(const c of p.clips){if(c.mute||p.muted.includes(track(c))||c.gain<=0||c.length<=0||c.start+c.length<=from)continue;const b=await buffer(c.id),skip=Math.max(0,from-c.start),length=c.length-skip;if(!c.loop&&c.offset+skip>=b.duration)continue;const actual=c.loop?length:Math.min(length,b.duration-c.offset-skip);if(actual<=0)continue;const source=ac.createBufferSource(),g=ac.createGain();source.buffer=b;source.loop=!!c.loop;source.connect(g);g.connect(ac.destination);const at=base+Math.max(0,c.start-from);const offset=c.loop?(c.offset+skip)%b.duration:c.offset+skip;g.gain.setValueAtTime(gainAt(c,skip),at);const times=[c.fadeIn,c.length-c.fadeOut,skip+actual].filter(t=>t>skip&&t<=skip+actual).sort((a,b)=>a-b);for(const t of times)g.gain.linearRampToValueAtTime(gainAt(c,t),at+t-skip);source.start(at,offset);source.stop(at+actual);list.push(source);}return list;}catch(e){list.forEach(n=>{try{n.stop();}catch(e){}});throw e;}}
 function clock(n){return fmt(n).split('.')[0];}
 function preciseTime(n,digits=3){const ms=Math.round(Math.max(0,n)*1000),sec=Math.floor(ms/1000);return String(Math.floor(sec/60)).padStart(2,'0')+':'+String(sec%60).padStart(2,'0')+(digits?'.'+String(ms%1000).padStart(3,'0').slice(0,digits):'');}
 const iconPaths={multi:'<rect x="3" y="3" width="13" height="13" rx="2"/><path d="m6 9 2 2 4-5M9 19v2h12V9h-2"/>',link:'<path d="M10 13a4 4 0 0 0 6 .5l4-4a4 4 0 0 0-5.7-5.7l-2.2 2.2M14 11a4 4 0 0 0-6-.5l-4 4a4 4 0 0 0 5.7 5.7l2.2-2.2"/>',unlink:'<path d="M8 16l-2 2a4 4 0 0 1-5.5-5.5l4-4a4 4 0 0 1 4-.8M16 8l2-2a4 4 0 0 1 5.5 5.5l-4 4a4 4 0 0 1-4 .8M8 3l2 4M3 8l4 2M16 21l-2-4M21 16l-4-2"/>',
 library:'<path d="M4 5h4v14H4zM10 5h4v14h-4zM16 5l3-1 4 14-3 1z"/>',
 soundplus:'<path d="M9 17V5l10-2v8M9 9l10-2M16 17h6M19 14v6"/><ellipse cx="6" cy="17" rx="3" ry="2"/>',
 trackplus:'<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M3 13h9M3 17h9M3 21h9M15 17h6M18 14v6"/>',
 check:'<path d="m5 12 4 4L19 6"/>',
 pencil:'<path d="m14 5 5 5M4 20l5-1L21 7a2 2 0 0 0-5-5L4 14z"/>',
 play:'<path d="M8 5v14l11-7z" fill="currentColor" stroke="none"/>',
 pause:'<path d="M9 5v14M15 5v14" stroke-width="4"/>',
 start:'<path d="M5 5v14M19 5l-11 7 11 7z"/>',
 scissors:'<circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="m8 8 12 12M8 16 20 4M14 14l-2-2"/>',
 annotation:'<path d="M20 15a2 2 0 0 1-2 2h-7l-5 4v-4H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h13a2 2 0 0 1 2 2zM12 6v8M8 10h8"/>',
 copy:'<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 5V4H4v12h1"/>',
 trash:'<path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/>',
 undo:'<path d="M9 14 4 9l5-5M4 9h10a6 6 0 0 1 0 12"/>',
 redo:'<path d="m15 14 5-5-5-5M20 9H10a6 6 0 0 0 0 12"/>',
 zoomout:'<circle cx="10" cy="10" r="6"/><path d="m15 15 6 6M7 10h6"/>',
 zoomin:'<circle cx="10" cy="10" r="6"/><path d="m15 15 6 6M7 10h6M10 7v6"/>',
 fit:'<path d="M3 9V3h6M15 3h6v6M21 15v6h-6M9 21H3v-6M7 12h10M10 9l-3 3 3 3M14 9l3 3-3 3"/>',
 left:'<path d="m14 6-6 6 6 6"/>',right:'<path d="m10 6 6 6-6 6"/>',
 wave:'<path d="M3 12h2l2-6 4 12 3-14 3 8h4"/>'
 };
 function setIcon(b,name,label,suffix=''){if(b.dataset.icon===name&&b.dataset.suffix===suffix)return;b.dataset.icon=name;b.dataset.suffix=suffix;b.title=label;b.setAttribute('aria-label',label);b.innerHTML='<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'+iconPaths[name]+'</svg>';if(suffix)b.append(document.createTextNode(suffix));}
 function iconButton(name,label,fn,disabled=false,suffix=''){const b=button(label,fn,disabled);b.classList.add('cs-icon-button');setIcon(b,name,label,suffix);return b;}
 function labeledTool(control,icon,label){
  setIcon(control,icon,label,label);
  control.removeAttribute('title');
  control.classList.add('cs-labeled-tool');
  return control;
 }
 function mediaMenu(){
  const menu=elem('details','cs-media-menu'),actions=elem('div','cs-media-actions');
  const trigger=labeledTool(elem('summary','button'),'soundplus','Ajouter un média');
  if(busy){
   trigger.setAttribute('aria-disabled','true');
   trigger.onclick=e=>e.preventDefault();
  }
  actions.append(
   labeledTool(button('Bibliothèque audio',()=>{
    menu.open=false;openSoundLibrary();
   }),'library','Bibliothèque audio'),
   labeledTool(button('Importer un fichier audio',()=>{
    menu.open=false;task(importAudio);
   },project().clips.length>=200),'soundplus','Importer un fichier audio')
  );
  menu.onkeydown=e=>{
   if(e.key==='Escape'&&menu.open){e.preventDefault();e.stopPropagation();menu.open=false;trigger.focus();}
  };
  menu.append(trigger,actions);
  return menu;
 }
 async function importAudio(){
  if(project().clips.length>=200)throw Error('Limite de 200 extraits atteinte.');
  const a=await mediaPick();if(!a)return;const b=await buffer(a.id);
  mutate(p=>{
   if(!p.tracks)p.tracks=1;
   const clip=selectedClip(),lane=clip?track(clip):'';
   const effectIndex=lane.startsWith('effect')?clamp(Number(lane.slice(6)),1,p.tracks):1;
   const c=applySourcePreset(make(a,'effect',b.duration,false,effectIndex),a.preset,b.duration);
   c.start=round(clamp(position,0,1200-c.length));p.clips.push(c);selectOnly(c.key);
  });
 }
 function parseTime(value){
  const v=String(value).trim().replace(',','.');
  if(/^\d+(?:\.\d{1,3})?$/.test(v))return Number(v);
  if(/^\d+:\d{1,2}(?:\.\d{1,3})?$/.test(v)){const [m,s]=v.split(':').map(Number);if(s<60)return m*60+s;}
  return NaN;
 }
 function timeCounter(p){
  const counter=elem('div','cs-time'),current=button(clock(position),()=>{}),total=elem('span','cs-time-total',' / '+clock(duration(p)));
  current.classList.add('cs-time-current');current.title='Cliquer pour modifier le repère';current.setAttribute('aria-label','Modifier le temps de lecture');
  current.onclick=()=>{
   if(busy||counter.querySelector('input'))return;stop();
   const field=document.createElement('input');field.type='text';field.className='cs-time-edit';field.value=preciseTime(position).replace('.',',');field.setAttribute('aria-label','Temps de lecture, minutes et secondes');field.autocomplete='off';field.spellcheck=false;field.title='Ex. : 02:17,643 ou 137,643. Entrée pour valider, Échap pour annuler.';
   let finished=false;
   const finish=commit=>{if(finished)return;const next=parseTime(field.value);if(commit&&!Number.isFinite(next)){field.setAttribute('aria-invalid','true');field.title='Saisir un temps valide, par exemple 02:17,643';return;}finished=true;field.replaceWith(current);if(commit){seek(next);revealCursor();}paintHead();};
   field.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key==='Escape'){e.preventDefault();e.stopPropagation();finish(e.key==='Enter');if(finished)current.focus({preventScroll:true});}});
   field.addEventListener('input',()=>field.removeAttribute('aria-invalid'));
   field.addEventListener('blur',()=>{if(Number.isFinite(parseTime(field.value)))finish(true);else finish(false);});
   current.replaceWith(field);field.focus();field.select();
  };
  counter.append(current,total);return counter;
 }
 function paintHead(){const h=app.querySelector('.cs-playhead');if(h){h.style.left=(112+position*zoom)+'px';h.title=preciseTime(position);}const current=app.querySelector('.cs-time-current'),total=app.querySelector('.cs-time-total');if(current){const label=clock(position);if(current.textContent!==label)current.textContent=label;}if(total){const label=' / '+clock(duration(project()));if(total.textContent!==label)total.textContent=label;}const b=app.querySelector('.cs-play');if(b)setIcon(b,playing?'pause':'play',playing?'Pause':'Lecture');}
 async function play(){stopSourcePreview();libraryPreview.stop();if(playing){stop();return;}if(missingSources(project(),kind).length||!project().clips.length)return;try{const my=++token,p=clone(project()),ac=context();await ac.resume();await Promise.all(p.clips.map(c=>buffer(c.id)));if(my!==token)return;if(position>=duration(p))position=0;origin=position;started=ac.currentTime+.08;const scheduled=await schedule(ac,p,origin,started);if(my!==token){scheduled.forEach(n=>{try{n.stop();}catch(e){}});return;}nodes=scheduled;playing=true;const tick=()=>{if(!playing)return;position=clamp(origin+Math.max(0,ac.currentTime-started),0,duration(p));paintHead();if(position>=duration(p)){stop();return;}frame=requestAnimationFrame(tick);};tick();}catch(e){stop();status(e.message);}}
 function seek(n){stop();position=round(clamp(n,0,duration(project())));paintHead();}
 function revealCursor(){const sc=app.querySelector('.cs-scroll');if(!sc)return;const x=112+position*zoom;if(x<sc.scrollLeft+112||x>sc.scrollLeft+sc.clientWidth-24)sc.scrollLeft=Math.max(0,position*zoom-(sc.clientWidth-112)/2);}
 function changeZoom(next,time=position,anchor=null){
  const sc=app.querySelector('.cs-scroll');if(!sc)return;const usable=Math.max(1,sc.clientWidth-112),screenX=112+time*zoom-sc.scrollLeft;
  const x=anchor??(screenX>=112&&screenX<=sc.clientWidth?screenX:112+usable/2);const z=clamp(next,.5,2000);if(z===zoom)return;zoom=z;render();
  const after=app.querySelector('.cs-scroll');after.scrollLeft=Math.max(0,112+time*zoom-x);refreshWaves();
 }
 function stepCursor(delta){seek(position+delta);revealCursor();}
 function fitTimeline(){const sc=app.querySelector('.cs-scroll');if(sc)changeZoom((sc.clientWidth-142)/Math.max(duration(project()),1),0,112);}

 function historyStep(back){const src=back?undo[kind]:redo[kind],dst=back?redo[kind]:undo[kind];if(!src.length)return;stop();dst.push(clone(project()));const meta=project();projects[kind]={...src.pop(),version:meta.version,title:meta.title,description:meta.description,created:meta.created};selectOnly();persist();render();}
 function split(){if(selectedKeys.size!==1)return;stop();const c=selectedClip(),at=round(position);if(!c||at-c.start<.001||c.start+c.length-at<.001)return;mutate(p=>{const left=round(at-c.start),right={...c,key:uid(),start:at,offset:round(c.offset+left),length:round(c.length-left),fadeIn:0,common:false};c.length=left;c.fadeIn=Math.min(c.fadeIn,left);c.fadeOut=0;right.fadeOut=Math.min(right.fadeOut,right.length);c.common=false;p.clips.push(right);selectOnly(right.key);});}
 function remove(){if(busy||!selectedKeys.size)return;if(selectedKeys.size>1&&!confirm('Supprimer les '+selectedKeys.size+' extraits sélectionnés ?'))return;mutate(p=>{p.clips=p.clips.filter(c=>!selectedKeys.has(c.key));selectOnly();});}
 const waveCache=new WeakMap(),waveItems=new WeakMap();
 function peakData(b){
  if(waveCache.has(b))return waveCache.get(b);
  const channels=Array.from({length:b.numberOfChannels},(_,i)=>b.getChannelData(i)),block=128,bins=new Float32Array(Math.ceil(b.length/block));let max=0;
  for(const ch of channels){for(let i=0;i<ch.length;i++){const value=Math.abs(ch[i]),j=i>>7;if(value>bins[j])bins[j]=value;if(value>max)max=value;}}
  const out={channels,bins,block,max};waveCache.set(b,out);return out;
 }
 function peakRange(b,data,from,to){
  let a=Math.max(0,Math.floor(from*b.sampleRate)),z=Math.min(b.length,Math.max(a+1,Math.ceil(to*b.sampleRate)));if(a>=z)return 0;let peak=0;
  if(z-a<data.block*2){for(const ch of data.channels)for(let i=a;i<z;i++)peak=Math.max(peak,Math.abs(ch[i]));return peak;}
  const first=Math.ceil(a/data.block),last=Math.floor(z/data.block);
  for(const ch of data.channels){for(let i=a;i<first*data.block;i++)peak=Math.max(peak,Math.abs(ch[i]));for(let i=last*data.block;i<z;i++)peak=Math.max(peak,Math.abs(ch[i]));}
  for(let i=first;i<last;i++)peak=Math.max(peak,data.bins[i]);return peak;
 }
 function wavePeak(b,data,a,z,loop){
  if(!loop)return peakRange(b,data,a,z);
  if(z-a>=b.duration)return data.max;
  const from=((a%b.duration)+b.duration)%b.duration,to=from+(z-a);
  return to<=b.duration?peakRange(b,data,from,to):Math.max(peakRange(b,data,from,b.duration),peakRange(b,data,0,to-b.duration));
 }
 function drawWave(canvas){
  const item=waveItems.get(canvas),clip=canvas.parentElement,sc=canvas.closest('.cs-scroll');if(!item?.b||!clip||!sc||!canvas.isConnected||!sc.clientWidth)return;
  const {c,b}=item,rect=clip.getBoundingClientRect(),view=sc.getBoundingClientRect(),full=Math.max(.001,c.length*zoom),left=rect.left;
  const start=Math.max(0,Math.floor((view.left+112-left-16)/2)*2),end=Math.min(full,Math.ceil((view.right-left+16)/2)*2);
  if(end<=start){canvas.hidden=true;return;}canvas.hidden=false;
  const cssWidth=Math.max(1,end-start),cssHeight=24,dpr=Math.min(3,window.devicePixelRatio||1),w=Math.ceil(cssWidth*dpr),h=Math.ceil(cssHeight*dpr);
  const signature=[start,end,full,dpr,c.offset,c.length,c.loop,waveGain,zoom].join(':');if(item.signature===signature)return;item.signature=signature;
  canvas.style.left=(start-1)+'px';canvas.style.width=cssWidth+'px';canvas.width=w;canvas.height=h;
  const g=canvas.getContext('2d');g.setTransform(w/cssWidth,0,0,h/cssHeight,0,0);
  const data=peakData(b),scale=(cssHeight-2)/2/Math.max(.03,data.max)*waveGain;g.fillStyle='rgba(75,42,19,.9)';
  const stride=zoom>=100?1:2;for(let x=0;x<cssWidth;x+=stride){const a=c.offset+(start+x)/zoom,z=c.offset+Math.min(full,start+x+stride)/zoom;const peak=wavePeak(b,data,a,z,c.loop),bar=Math.min(cssHeight-2,Math.max(1,peak*scale*2));g.fillRect(x,(cssHeight-bar)/2,stride===1?1:1.5,bar);}
 }
 let waveFrame=0;
 function refreshWaves(){cancelAnimationFrame(waveFrame);waveFrame=requestAnimationFrame(()=>{app.querySelector('.cs-scroll')?.drawTicks?.();app.querySelectorAll('.cs-wave').forEach(drawWave);});}
 function wave(c,canvas){const item={c,b:null,signature:''};waveItems.set(canvas,item);buffer(c.id).then(b=>{if(!canvas.isConnected)return;item.b=b;refreshWaves();}).catch(()=>{});}
 window.addEventListener('resize',refreshWaves);
 if(window.ResizeObserver)new ResizeObserver(refreshWaves).observe(root);

 function number(label,value,min,max,step,onchange){const l=elem('label','',label),i=document.createElement('input');i.type='number';i.step='any';i.value=round(value);i.inputMode=step===1?'numeric':'decimal';i.onchange=()=>{const n=i.valueAsNumber;if(!Number.isFinite(n)){i.value=round(value);return;}const v=clamp(step===1?Math.round(n):n,min,Math.max(min,max));i.value=round(v);if(v!==value)onchange(v);};l.append(i);return l;}
 function checkbox(label,value,onchange){const l=elem('label'),i=document.createElement('input');i.type='checkbox';i.checked=value;i.onchange=()=>onchange(i.checked);l.append(i,document.createTextNode(label));return l;}
 function edit(c,k,v){if(k==='start'){mutate(()=>moveLinked(c,v));return;}mutate(()=>{const max=lengths.get(c.id)||1200;if(k==='offset'&&!c.loop)v=clamp(v,0,Math.max(0,max-.02));if(k==='length'&&!c.loop)v=Math.min(v,Math.max(.02,max-c.offset));if(k==='track')v=Math.round(v);c[k]=v;if(k==='offset'&&!c.loop)c.length=Math.min(c.length,Math.max(.02,max-v));if(k==='loop'&&v)fitMusic(project());if(k==='loop'&&!v)c.length=Math.min(c.length,Math.max(.02,max-c.offset));c.fadeIn=Math.min(c.fadeIn,c.length);c.fadeOut=Math.min(c.fadeOut,c.length);});}
 function drag(e,c,clip){
  if(e.button!==0||busy)return;e.preventDefault();stop();
  if(e.shiftKey||e.metaKey||e.ctrlKey||multiMode){e.stopPropagation();clip.setPointerCapture(e.pointerId);const finish=ev=>{clip.removeEventListener('pointerup',finish);clip.removeEventListener('pointercancel',finish);if(ev.type!=='pointerup')return;ev.stopPropagation();toggleSelection(c.key);setTimeout(()=>{render();root.focus({preventScroll:true});},0);};clip.addEventListener('pointerup',finish);clip.addEventListener('pointercancel',finish);return;}
  if(!selectedKeys.has(c.key))selectOnly(c.key);
  if(linkedClips(selectedClips()).length>1&&!e.target.dataset.edge){dragGroup(e,c,clip);return;}
  selectOnly(c.key);
  const mode=e.target.dataset.edge||'move',x=e.clientX,y=e.clientY,old=clone(c),scale=zoom,original=clip.parentElement,body=clip.closest('.cs-timeline'),sc=body.closest('.cs-scroll'),scrollStart=sc.scrollLeft;
  let changed=false,destination=original;
  clip.setPointerCapture(e.pointerId);
  function highlight(row){
   if(destination!==row)destination.classList.remove('cs-drop-target');
   destination=row;destination.classList.add('cs-drop-target');
   clip.style.transform='translateY('+(destination.offsetTop-original.offsetTop)+'px)';
   clip.dataset.muted=String(c.mute||project().muted.includes(track(c)));
  }
  function moving(ev){
   const pixels=ev.clientX-x+sc.scrollLeft-scrollStart,dx=pixels/scale;
   if(!changed&&Math.abs(pixels)<3&&Math.abs(ev.clientY-y)<3)return;
   changed=true;clip.classList.add('cs-dragging');
   if(mode==='move'){
    const view=sc.getBoundingClientRect();
    const row=ev.clientX>=view.left&&ev.clientX<=view.right?[...body.querySelectorAll('.cs-track[data-track]')].find(row=>{const r=row.getBoundingClientRect();return ev.clientY>=r.top&&ev.clientY<r.bottom;}):null;
    const dest=row||destination;
    assignLane(c,dest.dataset.track);
    let n=clamp(old.start+(Math.abs(pixels)<3?0:dx),0,Math.max(0,1200-old.length));
    if(Math.abs(pixels)>=3&&!ev.shiftKey){
     const targets=[0,...project().clips.filter(o=>o.key!==c.key&&track(o)===track(c)).flatMap(o=>[o.start+o.length,o.start-old.length])];
     let best=7;for(const t of targets){const d=Math.abs(t-n)*scale;if(t>=0&&t+old.length<=1200&&d<best){best=d;n=t;}}
    }
    c.start=round(n);highlight(dest);
   }else if(mode==='left'){
    const delta=clamp(dx,-Math.min(old.offset,old.start),Math.max(0,old.length-.02));
    c.start=round(old.start+delta);c.offset=round(old.offset+delta);c.length=round(old.length-delta);
   }else{
    c.length=round(clamp(old.length+dx,Math.min(.02,old.length),Math.max(old.length,Math.min(1200-old.start,c.loop?1200:(lengths.get(c.id)||old.offset+old.length)-old.offset))));
   }
   clip.style.left=(112+c.start*scale)+'px';clip.style.width=Math.max(2,c.length*scale)+'px';refreshWaves();
  }
  function end(ev){
   clip.removeEventListener('pointermove',moving);clip.removeEventListener('pointerup',end);clip.removeEventListener('pointercancel',end);clip.removeEventListener('lostpointercapture',end);
   destination.classList.remove('cs-drop-target');clip.classList.remove('cs-dragging');clip.style.transform='';
   if(changed){
    const next=clone(c);delete c.lane;Object.assign(c,old);
    if(ev.type==='pointerup'){
     const diff=next.start!==old.start||next.offset!==old.offset||next.length!==old.length||track(next)!==track(old);
     if(diff){checkpoint();Object.assign(c,next);c.common=false;c.fadeIn=Math.min(c.fadeIn,c.length);c.fadeOut=Math.min(c.fadeOut,c.length);persist();}
    }
   }else if(ev.type==='pointerup'&&mode==='move'){seek(clamp((ev.clientX-body.getBoundingClientRect().left-112)/zoom,c.start,c.start+c.length));}
   render();root.focus({preventScroll:true});
  }
  clip.addEventListener('pointermove',moving);clip.addEventListener('pointerup',end);clip.addEventListener('pointercancel',end);clip.addEventListener('lostpointercapture',end);
 }
 function jumpNote(time){
  seek(time);const sc=app.querySelector('.cs-scroll');if(sc){const x=112+position*zoom;if(x<sc.scrollLeft+112||x>sc.scrollLeft+sc.clientWidth-24)sc.scrollLeft=Math.max(0,x-sc.clientWidth/2);}
 }
 const libraryPreview=soundPreview();let clipMenu=null,libraryDialog=null;
 function closeClipMenu(){clipMenu?.remove();clipMenu=null;}
 function showClipMenu(e,c,clip){if(busy)return;e.preventDefault();e.stopPropagation();closeClipMenu();closeNotePopup();const menu=elem('div','cs-context-menu');menu.setAttribute('role','menu');const save=button('Enregistrer cet audio dans la bibliothèque',()=>{closeClipMenu();saveSound(c);});save.setAttribute('role','menuitem');menu.append(save);root.append(menu);clipMenu=menu;const r=clip.getBoundingClientRect();menu.style.left=Math.max(8,Math.min(e.clientX||r.left,window.innerWidth-menu.offsetWidth-8))+'px';menu.style.top=Math.max(8,Math.min(e.clientY||r.bottom,window.innerHeight-menu.offsetHeight-8))+'px';save.focus({preventScroll:true});}
 function soundDialog(title){stop();closeClipMenu();closeNotePopup();if(libraryDialog?.open)libraryDialog.close();const d=elem('dialog','cs-rename-dialog cs-library-dialog');d.append(elem('h3','',title));root.append(d);libraryDialog=d;d.addEventListener('close',()=>{libraryPreview.stop();d.remove();if(libraryDialog===d)libraryDialog=null;});return d;}
 function saveSound(c){
  if(busy)return;
  const saved=clone(c),d=soundDialog('Enregistrer un audio'),nameLabel=elem('label','','Nom de l’audio *'),input=document.createElement('input'),catLabel=elem('label','','Catégorie (facultative)'),cat=document.createElement('select'),newLabel=elem('label','','Nouvelle catégorie'),newCat=document.createElement('input'),msg=elem('p','cs-library-message','Chargement des catégories…');
  input.type='text';input.maxLength=150;input.value=c.label||assets[c.id]?.name||names[c.role];newCat.type='text';newCat.maxLength=80;newCat.placeholder='Ex. : Animaux, Nature, Maison…';newLabel.append(newCat);newLabel.hidden=true;
  const addOption=(value,label)=>{const o=elem('option','',label);o.value=value;cat.append(o);};
  addOption('','Sans catégorie');addOption('__new__','+ Créer une catégorie');nameLabel.append(input);catLabel.append(cat);
  let loading=true,saving=false;
  const category=()=>cat.value==='__new__'?newCat.value.trim():cat.value;
  const update=()=>{newLabel.hidden=cat.value!=='__new__';save.disabled=loading||saving||!input.value.trim()||(cat.value==='__new__'&&!newCat.value.trim());};
  const actions=elem('div','cs-row'),save=button('Enregistrer',async()=>{if(save.disabled)return;const name=input.value.trim();saving=true;update();input.disabled=true;cat.disabled=true;newCat.disabled=true;msg.textContent='Enregistrement…';try{await request('cel_studio_library_save',{name,category:category(),clip:JSON.stringify(saved)});d.close();status('Audio « '+name+' » enregistré dans la bibliothèque.');}catch(e){msg.textContent=e.message;saving=false;input.disabled=false;cat.disabled=false;newCat.disabled=false;update();}});
  save.classList.add('button-primary');input.oninput=update;newCat.oninput=update;cat.onchange=()=>{update();if(!newLabel.hidden)newCat.focus();};d.addEventListener('keydown',e=>{if(e.key==='Enter'&&(e.target===input||e.target===newCat)){e.preventDefault();if(!save.disabled)save.click();}});
  actions.append(button('Annuler',()=>d.close()),save);d.append(nameLabel,catLabel,newLabel,elem('p','','Durée : '+Number(saved.length).toLocaleString('fr-FR',{maximumFractionDigits:2})+' s'),msg,actions);cat.disabled=true;update();d.showModal();input.focus();input.select();
  request('cel_studio_library',{}).then(rows=>{if(!d.open)return;const unique=new Map();for(const item of rows){const v=String(item.category||'').trim();if(v&&!unique.has(v.toLocaleLowerCase('fr-FR')))unique.set(v.toLocaleLowerCase('fr-FR'),v);}cat.replaceChildren();addOption('','Sans catégorie');for(const v of [...unique.values()].sort((a,b)=>a.localeCompare(b,'fr')))addOption(v,v);addOption('__new__','+ Créer une catégorie');msg.textContent='';}).catch(e=>{if(d.open)msg.textContent='Catégories indisponibles : '+e.message;}).finally(()=>{if(d.open){loading=false;cat.disabled=false;update();}});
 }
 function openSoundLibrary(){
  if(busy)return;const d=soundDialog('Bibliothèque audio');d.classList.add('cs-library-picker');const search=document.createElement('input'),list=elem('div','cs-library-list'),msg=elem('p','cs-library-message','Chargement…'),destination=elem('label','','Piste de destination'),lane=document.createElement('select');search.type='search';search.placeholder='Rechercher un audio ou une catégorie…';search.setAttribute('aria-label','Rechercher un audio');let rows=[],onlyFavorites=false;const favoriteFilter=button('☆ Favoris',()=>{onlyFavorites=!onlyFavorites;favoriteFilter.textContent=(onlyFavorites?'★':'☆')+' Favoris';favoriteFilter.setAttribute('aria-pressed',String(onlyFavorites));draw();});favoriteFilter.setAttribute('aria-pressed','false');
  fillTrackSelect(lane,tracks(project(),Math.max(1,project().tracks)));lane.value='effect1';destination.append(lane);
  function draw(){libraryPreview.stop();list.replaceChildren();const q=search.value.trim().toLocaleLowerCase(),visible=rows.filter(x=>(!onlyFavorites||x.favorite)&&(x.name+' '+x.category).toLocaleLowerCase().includes(q)).sort((a,b)=>Number(b.favorite)-Number(a.favorite)||a.name.localeCompare(b.name,'fr'));for(const item of visible){const line=elem('div','cs-library-item'),info=elem('div','cs-library-info');info.append(elem('strong','',item.name),elem('small','',(item.category||'Sans catégorie')+' · '+Number(item.clip.length).toLocaleString('fr-FR',{maximumFractionDigits:2})+' s'));const listen=button('Écouter',()=>libraryPreview.play(item,listen,t=>msg.textContent=t),!item.asset);const add=button('+ Ajouter',()=>{if(project().clips.length>=200){msg.textContent='Limite de 200 extraits atteinte.';return;}const target=lane.value;if(!item.asset)return;assets[item.asset.id]=item.asset;const source=clone(item.clip);d.close();mutate(p=>{if(target.startsWith('effect')&&!p.tracks)p.tracks=1;const role=kind==='full'||target.startsWith('effect')?'effect':target;const c={...source,key:uid(),id:item.asset.id,role,label:item.name,start:round(clamp(position,0,Math.max(0,1200-source.length))),common:false,mute:false,loop:!!source.loop&&(role==='effect'||role==='music')};assignLane(c,target);p.clips.push(c);selectOnly(c.key);});status('Audio « '+item.name+' » ajouté au montage.');},!item.asset);const star=button(item.favorite?'★':'☆',async()=>{star.disabled=true;try{const result=await request('cel_studio_library_favorite',{id:item.key,favorite:item.favorite?'0':'1'});item.favorite=result.favorite;draw();}catch(e){msg.textContent=e.message;star.disabled=false;}});star.setAttribute('aria-pressed',String(item.favorite));star.setAttribute('aria-label',item.favorite?'Retirer des favoris':'Ajouter aux favoris');star.title=star.getAttribute('aria-label');add.classList.add('button-primary','cs-library-add');line.append(star,info,listen,add);list.append(line);}if(!visible.length)list.append(elem('p','','Aucun audio trouvé.'));}
  search.oninput=draw;d.append(search,favoriteFilter,destination,msg,list,button('Fermer',()=>d.close()));d.showModal();request('cel_studio_library',{}).then(data=>{if(!d.open)return;rows=data;msg.textContent='';draw();}).catch(e=>{msg.textContent=e.message;});search.focus();
 }
 function closeNotePopup(){
  if(noteMarker)noteMarker.setAttribute('aria-expanded','false');
  notePopup?.remove();notePopup=null;noteMarker=null;notePinned=false;
 }
 function toggleNote(note){closeNotePopup();mutate(p=>{const a=p.annotations.find(a=>a.key===note.key);if(a)a.done=!a.done;});}
 function deleteNote(note){if(!confirm('Supprimer cette annotation ?'))return;closeNotePopup();mutate(p=>{p.annotations=p.annotations.filter(a=>a.key!==note.key);});}
 function noteActions(note){
  const actions=elem('div','cs-note-actions');
  const edit=iconButton('pencil','Modifier le commentaire',()=>openNote(note));
  const resolve=iconButton(note.done?'undo':'check',note.done?'Marquer à corriger':'Valider la correction',()=>toggleNote(note));resolve.classList.add('cs-note-resolve');resolve.dataset.done=String(note.done);
  const del=iconButton('trash','Supprimer l’annotation',()=>deleteNote(note));actions.append(edit,resolve,del);return actions;
 }
 function showNotePopup(note,marker,pinned=false){
  if(busy||(!pinned&&notePinned))return;
  closeNotePopup();noteMarker=marker;notePinned=pinned;
  const pop=elem('div','cs-note-popover');pop.dataset.pinned=String(pinned);pop.setAttribute('role',pinned?'dialog':'tooltip');pop.setAttribute('aria-label','Annotation à '+clock(note.time));
  const head=elem('div','cs-note-popover-head');head.append(elem('strong','',clock(note.time)),elem('span',note.done?'cs-note-done':'cs-note-pending',note.done?'Corrigée':'À corriger'));
  pop.append(head,elem('div','cs-note-comment',note.comment));if(pinned)pop.append(noteActions(note));
  else pop.append(elem('small','cs-note-hint','Cliquer pour modifier ou valider'));
  app.append(pop);notePopup=pop;marker.setAttribute('aria-expanded',String(pinned));
  const rect=marker.getBoundingClientRect(),width=pop.offsetWidth,height=pop.offsetHeight;
  pop.style.left=Math.max(8,Math.min(window.innerWidth-width-8,rect.left+rect.width/2-width/2))+'px';
  const below=rect.bottom+7,above=rect.top-height-7;
  pop.style.top=Math.max(8,Math.min(window.innerHeight-height-8,below+height<=window.innerHeight-8?below:above))+'px';
  if(pinned&&marker.matches(':focus-visible'))pop.querySelector('button')?.focus({preventScroll:true});
 }
 function annotationTracks(p){
  const lanes={admin:{name:'Annotations admin',archived:false},...(p.annotationTracks||{})};
  for(const a of p.annotations){const m=/^review-(\d+)-/.exec(a.key);a.track=a.track||(m?'review-'+m[1]:'admin');if(!lanes[a.track])lanes[a.track]={name:m?'Annotations de '+(a.comment.split(' · ')[0]||'relecteur'):'Annotations',archived:false};}
  for(const [id,lane] of Object.entries(lanes))if(lane.archived&&p.annotations.some(a=>a.track===id&&!a.done))lane.archived=false;
  p.annotationTracks=lanes;return Object.entries(lanes);
 }
 function annotationHistory(){
  const p=project(),dialog=elem('dialog','cs-rename-dialog cs-annotation-history');dialog.append(elem('h3','','Annotations archivées'));
  const close=()=>dialog.close();let count=0;
  for(const [id,lane] of annotationTracks(p).filter(([,l])=>l.archived)){count++;const notes=p.annotations.filter(a=>a.track===id);const section=elem('section','cs-annotation-archive-group');section.append(elem('strong','',lane.name+' · '+notes.filter(a=>a.done).length+'/'+notes.length));for(const a of notes){const line=elem('div','cs-archive-note');line.append(elem('b','',clock(a.time)+' · ✓'),elem('p','',a.comment));section.append(line);}section.append(button('Restaurer la piste',()=>{close();mutate(p=>{p.annotationTracks[id].archived=false;});}));dialog.append(section);}
  if(!count)dialog.append(elem('p','','Aucune piste archivée dans ce montage.'));
  dialog.append(button('Fermer',close));root.append(dialog);dialog.addEventListener('close',()=>dialog.remove(),{once:true});dialog.showModal();
 }
 function annotationTrackName(id=null){
  if(busy)return;const p=project();annotationTracks(p);const dialog=elem('dialog','cs-rename-dialog cs-annotation-name-dialog'),label=elem('label','','Nom de la piste'),input=document.createElement('input');input.maxLength=80;input.value=id?p.annotationTracks[id].name:'';input.placeholder='Ex. : Annotations de Pierre';label.append(input);dialog.append(elem('h3','',id?'Renommer la piste':'Nouvelle piste d’annotations'),label);
  const close=()=>dialog.close(),save=()=>{const name=input.value.trim();if(!name)return;close();mutate(p=>{annotationTracks(p);if(id)p.annotationTracks[id].name=name;else p.annotationTracks[uid()]={name,archived:false};});};
  const actions=elem('div','cs-row');actions.append(button('Annuler',close),button('Enregistrer',save));dialog.append(actions);input.onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();save();}};root.append(dialog);dialog.addEventListener('close',()=>dialog.remove(),{once:true});dialog.showModal();input.focus();
 }
 function annotationMenu(id){
  const p=project(),lane=p.annotationTracks[id],notes=p.annotations.filter(a=>a.track===id),dialog=elem('dialog','cs-rename-dialog cs-annotation-menu');dialog.append(elem('h3','',lane.name),elem('p','cs-annotation-menu-progress',notes.filter(a=>a.done).length+'/'+notes.length+' validées'));
  const close=()=>dialog.close(),actions=elem('div','cs-annotation-menu-actions');actions.append(button('Ajouter une annotation',()=>{close();openNote(null,id);}),button('Renommer',()=>{close();annotationTrackName(id);}),button('Archiver la piste',()=>{close();mutate(p=>{if(p.annotations.filter(a=>a.track===id).length&&p.annotations.filter(a=>a.track===id).every(a=>a.done))p.annotationTracks[id].archived=true;});},!notes.length||notes.some(a=>!a.done)),button('Voir les annotations précédentes',()=>{close();annotationHistory();}));const footer=elem('div','cs-annotation-menu-footer');footer.append(button('Fermer',close));dialog.append(actions,footer);root.append(dialog);dialog.addEventListener('close',()=>dialog.remove(),{once:true});dialog.showModal();
 }
 function openNote(note=null,trackId=null){
  if(busy||(!note&&project().annotations.length>=300))return;closeNotePopup();stop();if(note)jumpNote(note.time);
  const lanes=annotationTracks(project()).filter(([,l])=>!l.archived);const draft=note?{...note}:{key:uid(),time:round(position),comment:'',done:false,track:trackId||lanes[0]?.[0]||'admin'},activeKind=kind;
  const dialog=elem('dialog','cs-rename-dialog cs-note-dialog'),heading=elem('h3','',(note?'Modifier l’annotation':'Nouvelle annotation')+' · '+clock(draft.time)),label=elem('label','','Commentaire'),area=document.createElement('textarea');
  area.value=draft.comment;area.maxLength=9000;area.rows=4;area.placeholder='Ex. : baisser la musique, ajouter un bruitage…';label.append(area);const trackLabel=elem('label','','Piste d’annotations'),pick=document.createElement('select');for(const [id,lane] of lanes){const o=elem('option','',lane.name);o.value=id;pick.append(o);}pick.value=draft.track;pick.onchange=()=>draft.track=pick.value;trackLabel.append(pick);dialog.append(heading,trackLabel,label);
  const close=()=>{dialog.close();dialog.remove();root.focus({preventScroll:true});};
  const save=()=>{const comment=area.value.trim();if(!comment||kind!==activeKind)return;const value={...draft,comment};close();mutate(p=>{const i=p.annotations.findIndex(a=>a.key===value.key);if(i>=0)p.annotations[i]=value;else if(p.annotations.length<300)p.annotations.push(value);p.annotations.sort((a,b)=>a.time-b.time);});};
  const actions=elem('div','cs-row'),ok=button('Enregistrer',save,!area.value.trim());ok.classList.add('button-primary');area.oninput=()=>{ok.disabled=!area.value.trim()||busy;};actions.append(button('Annuler',close),ok);dialog.append(actions);
  dialog.addEventListener('cancel',e=>{e.preventDefault();close();});dialog.addEventListener('keydown',e=>{if(e.key==='Enter'&&(e.ctrlKey||e.metaKey)){e.preventDefault();save();}});root.append(dialog);dialog.showModal();area.focus();
 }
 function renameTrack(key,name){
  if(busy)return;stop();
  const dialog=elem('dialog','cs-rename-dialog'),heading=elem('h3','','Renommer la piste'),label=elem('label','','Nom de la piste'),input=document.createElement('input');
  input.type='text';input.maxLength=80;input.value=name;label.append(input);dialog.append(heading,label);
  const close=()=>{dialog.close();dialog.remove();root.focus({preventScroll:true});};
  const save=()=>{const value=input.value.trim();if(!value){input.focus();return;}const names={...project().trackNames};names[key]=value;close();mutate(p=>{p.trackNames=names;});};
  const actions=elem('div','cs-row');const ok=button('Renommer',save);ok.classList.add('button-primary');actions.append(button('Annuler',close),ok);dialog.append(actions);
  dialog.addEventListener('keydown',e=>{if(e.key==='Enter'&&e.target===input){e.preventDefault();e.stopPropagation();save();}});
  dialog.addEventListener('cancel',e=>{e.preventDefault();close();});root.append(dialog);dialog.showModal();input.focus();input.select();
 }
 function removeTrack(key){
  if(busy||!/^effect[1-8]$/.test(key))return;
  const n=Number(key.slice(6)),p=project();if(n>p.tracks)return;
  const count=p.clips.filter(c=>c.role==='effect'&&track(c)===key).length,protectedCount=p.clips.filter(c=>c.role!=='effect'&&track(c)===key).length;
  if((count||protectedCount)&&!confirm('Supprimer cette piste ? '+(count?count+' bruitage(s) seront retirés du montage. ':'')+(protectedCount?'Les autres extraits seront replacés sur leur piste d’origine. ':'')+'Les fichiers originaux restent disponibles.'))return;
  mutate(p=>{
   p.clips=p.clips.filter(c=>c.role!=='effect'||track(c)!==key);
   p.clips.forEach(c=>{const lane=track(c);if(lane===key)assignLane(c,c.role==='music'?'music':'voice');else if(/^effect[1-8]$/.test(lane)&&Number(lane.slice(6))>n)assignLane(c,'effect'+(Number(lane.slice(6))-1));});
   p.muted=p.muted.filter(k=>k!==key).map(k=>/^effect[1-8]$/.test(k)&&Number(k.slice(6))>n?'effect'+(Number(k.slice(6))-1):k);
   const renamed={};for(const [k,v] of Object.entries(p.trackNames||{})){if(k===key)continue;const dest=/^effect[1-8]$/.test(k)&&Number(k.slice(6))>n?'effect'+(Number(k.slice(6))-1):k;renamed[dest]=v;}p.trackNames=renamed;
   p.tracks--;pruneSelection();
   position=Math.min(position,duration(p));
  });
 }
 function timeline(p){const imported=(window.celReviewWorkspace?.rows||[]).filter(r=>!r.audio_transferred&&r.kind===(kind==='full'?'full':'summary_audio')).flatMap(r=>r.comments.filter(c=>c.kind==='time').map(c=>({r,c})));const matching=imported.filter(({r})=>{const e=savedExports.get(Number(r.snapshot?.media?.id));return e&&e.kind===kind&&audioSignature(e.project)===audioSignature(p)});const scroll=elem('div','cs-scroll'),body=elem('div','cs-timeline');const total=Math.max(duration(p),20,...p.annotations.map(a=>a.time),...matching.map(x=>x.c.time)),width=112+total*zoom+30;body.style.width=width+'px';const step=[.025,.05,.1,.2,.5,1,2,5,10,15,30,60,120].find(t=>t*zoom>=64)||120;body.style.setProperty('--tick',step*zoom+'px');
  const ruler=elem('div','cs-ruler');ruler.append(elem('div','cs-label','Temps'));body.append(ruler);
  let previousTicks='';
  function drawTicks(){
   const start=Math.max(0,Math.floor(scroll.scrollLeft/zoom/step)-1),end=Math.min(Math.floor(total/step),Math.ceil((scroll.scrollLeft+Math.max(1,scroll.clientWidth-112))/zoom/step)+1),sig=start+':'+end;
   if(previousTicks===sig)return;previousTicks=sig;ruler.querySelectorAll('.cs-tick').forEach(t=>t.remove());
   for(let i=start;i<=end;i++){const t=round(i*step),tick=elem('span','cs-tick',preciseTime(t,step<.1?3:step<1?1:0));tick.style.left=(112+t*zoom)+'px';ruler.append(tick);}
  }
  function dragCursor(e){
   if(busy||e.button!==0||e.target.closest('.cs-label'))return;e.preventDefault();e.stopPropagation();root.focus({preventScroll:true});const target=e.currentTarget;
   const move=ev=>seek((ev.clientX-body.getBoundingClientRect().left-112)/zoom);
   const end=ev=>{target.removeEventListener('pointermove',move);target.removeEventListener('pointerup',end);target.removeEventListener('pointercancel',end);if(ev.type==='pointerup')move(ev);};
   target.setPointerCapture(e.pointerId);move(e);target.addEventListener('pointermove',move);target.addEventListener('pointerup',end);target.addEventListener('pointercancel',end);
  }
  ruler.onpointerdown=dragCursor;
  const lanes=annotationTracks(p).filter(([,l])=>!l.archived);
  for(const [id,lane] of lanes){const notes=elem('div','cs-track cs-notes-track'),items=p.annotations.filter(a=>a.track===id),done=items.filter(a=>a.done).length,label=elem('div','cs-label cs-annotation-label'),name=elem('span','cs-annotation-name',lane.name),counter=elem('span','cs-annotation-count',done+'/'+items.length);counter.dataset.complete=String(items.length>0&&done===items.length);name.title=lane.name;const menu=button('⋯',()=>annotationMenu(id));menu.setAttribute('aria-label','Options de '+lane.name);label.append(name,counter,menu);label.oncontextmenu=e=>{e.preventDefault();annotationMenu(id);};notes.oncontextmenu=e=>{if(!e.target.closest('.cs-note-marker')){e.preventDefault();annotationMenu(id);}};notes.append(label);
  notes.onclick=e=>{if(e.target===notes)seek((e.clientX-body.getBoundingClientRect().left-112)/zoom);};
  for(const a of items){const marker=elem('button','cs-note-marker',a.done?'✓':'!');marker.type='button';marker.style.left=(112+a.time*zoom)+'px';marker.dataset.done=String(a.done);marker.setAttribute('aria-label','Annotation '+clock(a.time)+' — '+a.comment);marker.setAttribute('aria-haspopup','dialog');marker.setAttribute('aria-expanded','false');
   marker.onpointerenter=()=>showNotePopup(a,marker);marker.onpointerleave=()=>{if(noteMarker===marker&&!notePinned)closeNotePopup();};marker.onfocus=()=>showNotePopup(a,marker);marker.onblur=()=>{if(noteMarker===marker&&!notePinned)closeNotePopup();};
   marker.onclick=e=>{e.stopPropagation();if(noteMarker===marker&&notePinned){closeNotePopup();return;}seek(a.time);showNotePopup(a,marker,true);};notes.append(marker);}body.append(notes);}
  function reviewDialog(items){const dialog=elem('dialog','cs-rename-dialog');dialog.append(elem('h3','','Retours des relecteurs'));for(const {r,c} of items){dialog.append(elem('strong','',r.person+' · '+clock(c.time)),elem('p','',c.comment));if(c.suggestion)dialog.append(elem('p','',c.suggestion));}const go=button('Ouvrir les demandes',()=>{const u=new URL(location.href);u.searchParams.set('tab','progress');location.href=u.href;});dialog.append(go,button('Fermer',()=>dialog.close()));document.body.append(dialog);dialog.addEventListener('close',()=>dialog.remove(),{once:true});dialog.showModal();}
  if(imported.length){const notes=elem('div','cs-track cs-notes-track');notes.append(elem('div','cs-label','Retours à transférer'));
  for(const {r,c} of matching){const marker=elem('button','cs-note-marker',c.admin_action==='workspace'?'?':'✓');marker.type='button';marker.style.left=(112+c.time*zoom)+'px';marker.style.background=c.admin_action==='workspace'?'#f7d8a6':'#dcebcf';marker.style.color=c.admin_action==='workspace'?'#9b6829':'#386b40';marker.style.borderColor=marker.style.color;marker.title=r.person+' · '+clock(c.time)+' — '+c.comment;marker.setAttribute('aria-label',marker.title);marker.onclick=e=>{e.stopPropagation();seek(c.time);reviewDialog(matching.filter(x=>Math.abs(x.c.time-c.time)<0.1));};notes.append(marker);}
  if(imported.length!==matching.length){const other=button('Retours d’un autre export ('+(imported.length-matching.length)+')',()=>reviewDialog(imported.filter(x=>!matching.includes(x))));other.style.cssText='position:absolute;left:120px;top:3px;z-index:5';notes.append(other);}
  body.append(notes);}
  for(const [key,name] of tracks(p)){const row=elem('div','cs-track');row.dataset.track=key;const label=elem('div','cs-label cs-track-label'),trackName=elem('span','cs-track-name',name),actions=elem('div','cs-track-actions'),mute=button(p.muted.includes(key)?'🔇':'♪',()=>mutate(p=>{p.muted=p.muted.includes(key)?p.muted.filter(x=>x!==key):[...p.muted,key];}));mute.title='Activer / couper la piste';mute.setAttribute('aria-label',mute.title+' '+name);mute.classList.add('cs-track-action');trackName.title=name;const pencil=iconButton('pencil','Renommer la piste '+name,()=>renameTrack(key,name));pencil.classList.add('cs-track-action');actions.append(mute,pencil);const count=p.clips.filter(c=>track(c)===key).length,heading=elem('div','cs-track-heading'),counter=elem('span','cs-track-count',String(count));counter.title=count+' extrait'+(count===1?'':'s')+' audio';counter.setAttribute('aria-label',counter.title);heading.append(trackName,counter);label.append(heading,actions);if(key.startsWith('effect')){const del=button('×',()=>removeTrack(key));del.classList.add('cs-track-action','cs-track-remove');del.title='Supprimer la piste '+name;del.setAttribute('aria-label',del.title);actions.append(del);}row.append(label);
   row.onclick=e=>{if(e.target===row){selectOnly();seek((e.clientX-body.getBoundingClientRect().left-112)/zoom);render();root.focus({preventScroll:true});}};
   for(const c of p.clips.filter(c=>track(c)===key)){const clip=elem('button','cs-clip');clip.type='button';clip.dataset.role=c.role;clip.dataset.muted=String(c.mute||p.muted.includes(key));clip.dataset.clipKey=c.key;clip.dataset.linked=String(!!c.linkGroup);clip.setAttribute('aria-selected',String(selectedKeys.has(c.key)));clip.dataset.linkHighlight=String(!!c.linkGroup&&linkedClips(selectedClips()).some(item=>item.key===c.key));clip.style.left=112+c.start*zoom+'px';clip.style.width=Math.max(2,c.length*zoom)+'px';clip.title=(assets[c.id]?.name||names[c.role])+' — '+fmt(c.start)+' · '+fmt(c.length);const left=elem('span','cs-edge');left.dataset.edge='left';const right=elem('span','cs-edge');right.dataset.edge='right';const canvas=elem('canvas','cs-wave');clip.append(left,elem('span','cs-clip-name',c.label||names[c.role]+(c.role==='effect'?' : '+(assets[c.id]?.name||''):'')),canvas,right);if(c.linkGroup){const badge=elem('span','cs-link-badge');badge.innerHTML='<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">'+iconPaths.link+'</svg>';clip.append(badge);clip.title+=' · Extrait lié ('+linkedClips([c]).length+' extraits)';}clip.onpointerdown=e=>drag(e,c,clip);clip.oncontextmenu=e=>showClipMenu(e,c,clip);clip.onclick=e=>{if(e.detail!==0)return;if(e.shiftKey||e.metaKey||e.ctrlKey||multiMode)toggleSelection(c.key);else selectOnly(c.key);seek(c.start);render();root.focus({preventScroll:true});};row.append(clip);wave(c,canvas);}body.append(row);}
  const head=elem('div','cs-playhead'),handle=elem('span','cs-playhead-handle');head.append(handle);handle.onpointerdown=dragCursor;body.append(head);scroll.append(body);
  scroll.addEventListener('scroll',()=>{closeNotePopup();refreshWaves();drawTicks();},{passive:true});
  scroll.addEventListener('wheel',e=>{if(!e.ctrlKey&&!e.metaKey)return;e.preventDefault();const x=clamp(e.clientX-scroll.getBoundingClientRect().left,112,scroll.clientWidth),time=clamp((scroll.scrollLeft+x-112)/zoom,0,total);changeZoom(zoom*(e.deltaY<0?1.35:1/1.35),time,x);},{passive:false});
  scroll.drawTicks=drawTicks;requestAnimationFrame(drawTicks);return scroll;
 }
 function wav(b){const channels=b.numberOfChannels,frames=b.length,size=frames*channels*2,raw=new ArrayBuffer(44+size),v=new DataView(raw);const str=(i,s)=>{for(let k=0;k<s.length;k++)v.setUint8(i+k,s.charCodeAt(k));};str(0,'RIFF');v.setUint32(4,size+36,true);str(8,'WAVE');str(12,'fmt ');v.setUint32(16,16,true);v.setUint16(20,1,true);v.setUint16(22,channels,true);v.setUint32(24,b.sampleRate,true);v.setUint32(28,b.sampleRate*channels*2,true);v.setUint16(32,channels*2,true);v.setUint16(34,16,true);str(36,'data');v.setUint32(40,size,true);const data=Array.from({length:channels},(_,i)=>b.getChannelData(i));let peak=1;for(const d of data)for(let i=0;i<frames;i++)peak=Math.max(peak,Math.abs(d[i]));let off=44;for(let i=0;i<frames;i++)for(let ch=0;ch<channels;ch++){const s=clamp(data[ch][i]/peak,-1,1);v.setInt16(off,s<0?s*32768:s*32767,true);off+=2;}return new Blob([raw],{type:'audio/wav'});}
 async function exportAudio(){
  stop();const story=Number(form.querySelector('[name=id]')?.value);if(!story)throw Error('Enregistre l’histoire avant de générer un export.');
  const p=clone(project()),k=kind,missing=missingSources(p,k);if(missing.length)throw Error('Ajoute les sources obligatoires : '+missing.map(r=>names[r]).join(', ')+'.');
  const len=duration(p);if(!len||len>1200)throw Error('Montage limité à 20 minutes.');const rate=44100,frames=Math.ceil(len*rate);
  if(!p.clips.some(c=>voice(c)&&!c.mute&&!p.muted.includes(track(c))&&c.gain>0&&c.length>0))throw Error('La piste de voix est muette.');
  exportState('Préparation et mixage…','pending');await Promise.all(p.clips.map(c=>buffer(c.id)));
  const Offline=window.OfflineAudioContext||window.webkitOfflineAudioContext;if(!Offline)throw Error('Export audio non disponible sur ce navigateur.');
  const offline=new Offline(2,frames,rate);await schedule(offline,p,0,0);const audio=wav(await offline.startRendering());
  const job=Array.from(crypto.getRandomValues(new Uint8Array(16)),n=>n.toString(16).padStart(2,'0')).join(''),total=audio.size,chunkSize=Math.min(4*1048576,Math.max(1,Number(cfg.maxUpload)-65536));
  let timer=null,polling=false,finished=false;
  try{
   const uploadStart=performance.now();exportProgress('Envoi du mixage',0,total,uploadStart);
   for(let offset=0;offset<total;offset+=chunkSize){
    const chunk=audio.slice(offset,Math.min(offset+chunkSize,total));
    const reply=await request('cel_studio_export_chunk',{story,job,offset,total,audio:chunk});
    if(Number(reply.received)!==offset+chunk.size)throw Error('Envoi incomplet. Relance l’export.');
    exportProgress('Envoi du mixage',reply.received,total,uploadStart);
   }
   const conversionStart=performance.now();exportProgress('Conversion MP3',0,len,conversionStart);
   const poll=async()=>{if(polling||finished)return;polling=true;try{const info=await request('cel_studio_export_progress',{job});if(!finished){const seconds=Math.max(0,Number(info.seconds)||0);if(seconds>=len-.05)exportState('Conversion MP3 · 100 % · Enregistrement…','pending',100);else exportProgress('Conversion MP3',seconds,len,conversionStart);}}catch(e){/* The main export response is authoritative. */}finally{polling=false;}};
   timer=setInterval(poll,750);
   const a=await request('cel_studio_export',{story,kind:k,job,total,montage:JSON.stringify(p)});
   finished=true;
   savedExports.set(Number(a.id),{kind:k,project:clone(p),timestamp:a.exportInfo?.timestamp||Math.floor(Date.now()/1000)});
   document.dispatchEvent(new CustomEvent('cel:studio-export',{detail:{...a,role:k,projectTitle:p.title||'',projectDescription:p.description||''}}));
   exportState('100 % · MP3 créé · À valider après écoute dans Fichiers audio.','green');
  }catch(e){finished=true;try{await request('cel_studio_export_discard',{job});}catch(ignore){}throw e;}finally{finished=true;if(timer!==null)clearInterval(timer);}
 }
 function requiredSources(k){return k==='full'?['intro','title','voice','outro','music']:['voice','music'];}
 function sourceReady(c){return c.length>0&&!!assets[c.id]?.url;}
 function missingSources(p,k){return requiredSources(k).filter(role=>!p.clips.some(c=>c.role===role&&sourceReady(c)));}
 async function restoreVersion(id){
  if(busy||!id)return;
  
  document.querySelector('.draft-subtab[data-section=montage]')?.click();
  await task(async()=>{
   const saved=await request('cel_studio_open_version',{story:Number(form.querySelector('[name=id]')?.value),id});
   if(!saved||!['full','summary'].includes(saved.kind)||!saved.project)throw Error('Montage introuvable.');
   for(const a of Object.values(saved.assets||{}))assets[a.id]=a;
   stop();closeNotePopup();kind=saved.kind;if(Object.keys(history[kind]).length>=100)throw Error('Limite de 101 montages atteinte. Le montage actuel est conservé.');const n=nextVersion(kind);saveCurrent();active[kind]=uid();undo[kind]=[];redo[kind]=[];const now=new Date().toISOString();projects[kind]=assignVersion({...fresh(),...clone(saved.project),created:now,modified:now},n);selectOnly();position=0;persist(false);
   status('Montage de la version ouvert. Un nouvel export créera un nouveau MP3.');
  });
 }
 function renderVersions(){
  const target=app.querySelector('.cs-export-history');if(!target)return;
  const rows=[...form.querySelectorAll('.draft-audio-compact')].filter(row=>row.querySelector('select[name$="[role]"]')?.value===kind&&Number(row.querySelector('.media-id')?.value)>0&&row.dataset.audioOrigin==='studio');
  if(!target.firstElementChild)target.append(elem('summary','button cs-export-count'));
  const summary=target.firstElementChild;
  summary.textContent=rows.length+' MP3 exporté'+(rows.length!==1?'s':'');
  const list=elem('div','cs-export-list');
  target.querySelector('.cs-export-list')?.remove();
  target.append(list);
  for(const row of rows.sort((a,b)=>Number(b.dataset.audioDate||0)-Number(a.dataset.audioDate||0))){
   const id=Number(row.querySelector('.media-id').value),line=elem('div','cs-export-version'),label=elem('span','',row.querySelector('.draft-audio-label')?.textContent||'Fichier audio');
   const meta=row.querySelector('.draft-audio-version-meta')?.textContent;if(meta)label.append(elem('small','',' · '+meta));const archived=row.querySelector('.draft-audio-archived')?.value==='1',approved=row.querySelector('.draft-audio-version-check')?.checked;
   line.append(label,elem('small','',archived?'Archivée':approved?'Validée':'À valider'));
   const url=row.querySelector('.draft-file-player')?.getAttribute('src');if(url){const listen=elem('a','button','Écouter le MP3');listen.href=url;listen.target='_blank';listen.rel='noopener';line.append(listen);}
   if(row.querySelector('.draft-audio-open-montage')&&!row.querySelector('.draft-audio-open-montage').hidden)line.append(button('Ouvrir le montage',()=>restoreVersion(id)));
   list.append(line);
  }
  if(!rows.length)list.append(elem('p','','Aucun export pour le moment.'));
 }
 document.addEventListener('cel:studio-open-version',e=>restoreVersion(Number(e.detail?.id)));
 document.addEventListener('cel:studio-versions-changed',()=>{renderVersions();refreshExportFreshness();});
 function saveCurrent(){
  history[kind][active[kind]]=clone(project());
 }
 function switchMontage(id){
  if(busy||id===active[kind]||!Object.hasOwn(history[kind],id))return;
  stop();saveCurrent();projects[kind]={...fresh(),...clone(history[kind][id])};delete history[kind][id];active[kind]=id;undo[kind]=[];redo[kind]=[];selectOnly();position=0;persist(false);render();
 }
 function newMontage(){
  if(busy)return;if(Object.keys(history[kind]).length>=100){status('Limite de 101 montages atteinte. Aucun montage supprimé.');return;}
  stop();closeNotePopup();const n=nextVersion(kind),copy=clone(project()),now=new Date().toISOString();saveCurrent();active[kind]=uid();projects[kind]=assignVersion({...fresh(),...copy,created:now,modified:now,initialized:copy.initialized},n);undo[kind]=[];redo[kind]=[];selectOnly();position=0;persist();render();status('Version '+n+' créée à partir du montage précédent. Les sources et la timeline sont conservées.');
 }
 function displayDate(value){if(!value)return 'Non renseignée';const date=new Date(value);return Number.isNaN(date.getTime())?'Non renseignée':date.toLocaleString('fr-FR',{dateStyle:'short',timeStyle:'short'});}
 function dateSummary(p){return 'Création : '+displayDate(p.created)+'  ·  Dernière modification : '+displayDate(p.modified);}
 function versionLabel(p){return (p.title?.trim()||'Sans titre')+(p.modified?' — '+displayDate(p.modified):'');}
 function projectBar(){
  const p=project(),bar=elem('div','cs-project-bar cs-project-compact');
  const header=elem('div','cs-project-header'),create=button('+ Nouveau montage',newMontage);
  create.classList.add('button-primary','cs-new-montage');header.append(elem('h3','cs-montage-heading','Montage audio'),create);
  const main=elem('div','cs-project-main'),nameLabel=elem('div','cs-project-number'),currentLine=elem('div','cs-project-current');
  currentLine.append(elem('strong','cs-project-title',p.title),elem('span','cs-project-active','Actif'));
  nameLabel.append(currentLine,elem('div','cs-project-dates',dateSummary(p)));
  const select=elem('select','cs-project-selector');select.disabled=busy;select.setAttribute('aria-label','Historique des montages');select.title='Historique des montages';
  const current=elem('option','',versionLabel(p));current.value=active[kind];select.append(current);
  for(const [id,item] of Object.entries(history[kind]).sort((a,b)=>b[1].version-a[1].version)){const o=elem('option','',versionLabel(item));o.title=item.description||'';o.value=id;select.append(o);}
  select.value=active[kind];select.onchange=()=>switchMontage(select.value);main.append(nameLabel,select);
  const desc=elem('div','cs-project-description'),line=elem('div','cs-project-description-line'),preview=elem('span','cs-project-description-text');
  function refreshDescription(){preview.textContent=p.description?.trim()||'Aucune description';preview.classList.toggle('is-empty',!p.description?.trim());}
  refreshDescription();
  const editor=elem('div','cs-project-editor');editor.hidden=true;editor.id='cs-project-description-editor';
  const area=elem('textarea','');area.rows=2;area.maxLength=3000;area.placeholder='Ex. : musique réduite, nouveau bruitage, narration corrigée…';area.setAttribute('aria-label','Description de la version');area.disabled=busy;
  const edit=button('Modifier la description',()=>{if(editor.hidden){area.value=p.description||'';editor.hidden=false;edit.setAttribute('aria-expanded','true');area.focus();}else closeEditor();});
  edit.classList.add('cs-project-edit');edit.setAttribute('aria-label','Modifier la description');edit.setAttribute('aria-controls',editor.id);edit.setAttribute('aria-expanded','false');
  const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');svg.setAttribute('viewBox','0 0 24 24');svg.setAttribute('aria-hidden','true');const path=document.createElementNS('http://www.w3.org/2000/svg','path');path.setAttribute('d','M12 20H4v-8L15 1l8 8-11 11z M13 3l8 8');svg.append(path);edit.replaceChildren(svg);
  function closeEditor(){editor.hidden=true;edit.setAttribute('aria-expanded','false');edit.focus();}
  const actions=elem('div','cs-project-editor-actions'),cancel=button('Annuler',closeEditor),save=button('Enregistrer',()=>{if(busy)return;if((p.description||'')!==area.value){p.description=area.value;persist();refreshDescription();}closeEditor();});save.classList.add('button-primary');
  actions.append(cancel,save);editor.append(area,actions);line.append(preview,edit);desc.append(line,editor);bar.append(header,main,desc);return bar;
 }
 document.addEventListener('cel:review-annotations',()=>{if(!playing&&!busy)render();});
 function render(){stopSourcePreview();pruneSelection();const p=project(),oldScroll=app.querySelector('.cs-scroll')?.scrollLeft||0;closeClipMenu();closeNotePopup();app.replaceChildren();setup.replaceChildren();
  const top=elem('div','cs-row cs-montage-tabs');top.setAttribute('aria-label','Type de montage');top.append(...['full','summary'].map(k=>{const b=button(k==='full'?'Histoire complète':'Résumé',()=>{stop();closeNotePopup();kind=k;selectOnly();multiMode=false;position=0;task(()=>initialize(k));});b.setAttribute('aria-pressed',String(k===kind));if(k===kind)b.classList.add('cs-active');return b;}));setup.append(projectBar());
  const missing=missingSources(p,kind),view=sourceView[kind];
  if(view.missing===null||Boolean(view.missing)!==Boolean(missing.length))view.open=missing.length>0;
  view.missing=missing.length;
  const sourceCard=elem('div','cs-card cs-sources'),header=elem('div','cs-sources-header'),sources=elem('div','cs-sources-list');
  sources.id='cs-sources-list';
  const summary=elem('button','cs-sources-summary');summary.type='button';summary.setAttribute('aria-controls',sources.id);
  function openSources(open){view.open=open;sources.hidden=!open;summary.setAttribute('aria-expanded',String(open));}
  summary.onclick=()=>openSources(!view.open);
  summary.append(elem('strong','','Sources audio'),elem('span',missing.length?'cs-sources-warning':'cs-sources-valid',
   missing.length?missing.length+' audio'+(missing.length>1?'s manquants':' manquant'):'✓ Sources complètes'));
  const add=button('+ Ajouter une source audio',()=>{
   const source={key:uid(),name:''};
   view.open=true;
   mutate(p=>p.sources.push(source));
   document.getElementById('cs-source-name-'+source.key)?.focus();
  },p.sources.length>=200);
  add.classList.add('cs-add-source');
  header.append(summary,add);sourceCard.append(header,sources);
  openSources(view.open);
  for(const role of requiredSources(kind)){
   const cs=p.clips.filter(c=>c.role===role&&sourceReady(c)),row=elem('div','cs-source'),label=role==='voice'&&kind==='summary'?'Narration du résumé':names[role];row.dataset.missing=String(!cs.length);
   const filenames=cs.map(c=>c.label||assets[c.id]?.name||'Source');
   const filename=elem('span','cs-source-filename',cs.length?filenames[0]+(cs.length>1?' · '+cs.length+' extraits':'')+(cs.every(c=>c.common)?' · Commun':''):'À importer');
   if(cs.length>1)filename.title=[...new Set(filenames)].join(' · ');
   row.append(sourcePlay(cs),elem('strong','',label),elem('span','cs-source-state',cs.length?'✓':'!'),filename,sourceTool(cs.length?'redo':'soundplus',cs.length?'Remplacer le fichier audio':'Choisir un fichier audio',()=>task(async()=>{const a=await mediaPick();if(a)await setSource(role,a);})),sourceSave(cs));
   if(['intro','outro','music'].includes(role)&&defaults[role])row.append(sourceTool('undo','Revenir au fichier commun',()=>task(()=>setSource(role,defaults[role],true))));
   sources.append(row);
  }
  for(const source of p.sources)sources.append(extraSourceRow(p,source));
  setup.append(sourceCard);
  if(missing.length){
   const blocked=elem('div','cs-card cs-sources-blocked');blocked.append(elem('strong','','Montage indisponible'),elem('p','','Ajoute les sources manquantes pour accéder au montage : '+missing.map(role=>role==='voice'&&kind==='summary'?'Narration du résumé':names[role]).join(', ')+'.'));
   const actions=elem('div','cs-row');actions.append(button('Afficher les sources',()=>{openSources(true);sourceCard.scrollIntoView({block:'nearest'});}),iconButton('undo','Annuler la dernière modification',()=>historyStep(true),!undo[kind].length),iconButton('redo','Rétablir',()=>historyStep(false),!redo[kind].length));blocked.append(actions,elem('p','cs-status',message));actions.append(elem('details','cs-export-history'));app.append(blocked);renderVersions();return;
  }
  const card=elem('div','cs-card'),toolbar=elem('div','cs-toolbar'),controls=elem('div','cs-row cs-toolbar-controls'),c=selectedClip(),playButton=iconButton(playing?'pause':'play',playing?'Pause':'Lecture',play,!p.clips.length);playButton.classList.add('cs-play');controls.append(playButton,iconButton('start','Retour au début',()=>seek(0)),timeCounter(p),iconButton('scissors','Scinder au repère',split,!c||selectedKeys.size!==1),iconButton('annotation','Ajouter une annotation',()=>openNote(),!p.clips.length||p.annotations.length>=300),iconButton('copy','Dupliquer l’extrait',()=>mutate(p=>{const copy={...c,key:uid(),start:round(clamp(c.start+c.length,0,1200-c.length)),common:false};delete copy.linkGroup;p.clips.push(copy);selectOnly(copy.key);}),!c||selectedKeys.size!==1),iconButton('trash','Supprimer la sélection',remove,!c),iconButton('link','Lier les extraits sélectionnés',linkSelection,selectedKeys.size<2),iconButton('unlink','Délier les extraits',unlinkSelection,!linkedClips(selectedClips()).some(item=>item.linkGroup)),iconButton('undo','Annuler',()=>historyStep(true),!undo[kind].length),iconButton('redo','Rétablir',()=>historyStep(false),!redo[kind].length),iconButton('zoomout','Zoom arrière',()=>changeZoom(zoom/1.5),zoom<=.5),iconButton('zoomin','Zoom avant',()=>changeZoom(zoom*1.5),zoom>=2000),iconButton('fit','Vue globale',fitTimeline));const exp=button('Exporter MP3',runExport);exp.classList.add('button-primary','cs-export');exp.dataset.tone='primary';exp.title='Générer le fichier MP3';const exportBox=elem('div','cs-export-box'),es=exportStates.get(kind+':'+active[kind]),feedback=elem('span','cs-export-status',es?.t||'');drawExportState(feedback,es);feedback.setAttribute('role','status');const exportStack=elem('div','cs-export-stack'),freshness=elem('span','cs-export-freshness');freshness.setAttribute('role','status');exportStack.append(exp,freshness);exportBox.append(feedback,exportStack,elem('details','cs-export-history'));const leftTools=elem('div','cs-toolbar-left');toolbar.append(leftTools,controls,exportBox);card.append(top,toolbar);
  const multiButton=iconButton('multi',multiMode?'Quitter la sélection multiple':'Sélection multiple · Maj ou Cmd + clic',()=>{multiMode=!multiMode;render();});multiButton.setAttribute('aria-pressed',String(multiMode));multiButton.classList.toggle('cs-active',multiMode);controls.insertBefore(multiButton,controls.children[3]);const selectionCount=elem('span','cs-selection-count',selectedKeys.size?selectedKeys.size+' sélectionné'+(selectedKeys.size>1?'s':''):'');selectionCount.hidden=!selectedKeys.size;controls.append(selectionCount);const zoomLabel=elem('span','cs-zoom-hint','Zoom '+Math.round(zoom/baseZoom*100)+' %');zoomLabel.title='100 % = zoom initial. Ctrl + molette pour zoomer sur la timeline.';zoomLabel.dataset.zoomed=String(Math.abs(zoom-baseZoom)>.001);controls.append(zoomLabel);
  const sc=timeline(p);card.append(sc);
  leftTools.append(mediaMenu(),labeledTool(
   button('Ajouter une piste vide',()=>mutate(p=>p.tracks++),p.tracks>=8),'trackplus','Ajouter une piste vide'
  ),labeledTool(button('Ajouter une piste d’annotations',()=>annotationTrackName()),'annotation','Ajouter une piste d’annotations'),button('Annotations archivées',annotationHistory));
  if(selectedKeys.size>1){const panel=elem('div','cs-inspector');panel.append(elem('strong','',selectedKeys.size+' extraits sélectionnés'),elem('span','','Maj/Cmd + clic pour ajouter ou retirer. Quitte le mode multiple pour déplacer.'),button('Lier les extraits',linkSelection),button('Délier',unlinkSelection,!linkedClips(selectedClips()).some(item=>item.linkGroup)),button('Désélectionner',()=>{selectOnly();render();}));card.append(panel);}else if(c){const panel=elem('div','cs-inspector');panel.append(elem('strong','',names[c.role]),number('Début (s)',c.start,0,1200-c.length,.01,v=>edit(c,'start',v)),number('Source (s)',c.offset,0,1200,.01,v=>edit(c,'offset',v)),number('Durée (s)',c.length,.02,1200-c.start,.01,v=>edit(c,'length',v)),number('Volume %',c.gain*100,0,150,1,v=>edit(c,'gain',v/100)),number('Fondu entrée (s)',c.fadeIn,0,c.length,.01,v=>edit(c,'fadeIn',v)),number('Fondu sortie (s)',c.fadeOut,0,c.length,.01,v=>edit(c,'fadeOut',v)),checkbox('Muet',c.mute,v=>edit(c,'mute',v)));if(c.role==='music')panel.append(checkbox('Boucle',c.loop,v=>edit(c,'loop',v)));const laneLabel=elem('label','','Piste'),laneSelect=document.createElement('select');fillTrackSelect(laneSelect,tracks(p));laneSelect.value=track(c);laneSelect.onchange=()=>mutate(()=>assignLane(c,laneSelect.value));laneLabel.append(laneSelect);panel.append(laneLabel);if(c.linkGroup)panel.append(elem('span','','Lié à '+(linkedClips([c]).length-1)+' autre(s) extrait(s)'),button('Délier',unlinkSelection));card.append(panel);}else card.append(elem('p','','Maj/Cmd + clic ou bouton de sélection multiple.'));const end=elem('div','cs-row');end.append(button('Voir les fichiers audio',()=>document.querySelector('.draft-subtab[data-section=files]')?.click()));card.append(end,elem('p','cs-status',message));app.append(card);renderVersions();refreshExportFreshness();sc.scrollLeft=oldScroll;paintHead();refreshWaves();}
 root.addEventListener('keydown',e=>{if(root.closest('[hidden]')||e.target.matches('input,textarea,select,button,summary')||e.target.isContentEditable)return;if(missingSources(project(),kind).length){if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='z'&&!busy){e.preventDefault();historyStep(!e.shiftKey);}return;}if(e.key==='ArrowLeft'||e.key==='ArrowRight'){e.preventDefault();stepCursor((e.key==='ArrowLeft'?-1:1)*(e.shiftKey?.1:.01));}else if(e.code==='Space'){e.preventDefault();play();}else if(e.key.toLowerCase()==='m'&&!e.ctrlKey&&!e.metaKey&&!busy&&project().clips.length&&project().annotations.length<300){e.preventDefault();openNote();}else if(e.key==='Escape'&&(selectedKeys.size||multiMode)){e.preventDefault();selectOnly();multiMode=false;render();}else if(e.key==='Delete'){e.preventDefault();remove();}else if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='z'){e.preventDefault();historyStep(!e.shiftKey);}});
 root.tabIndex=0;
 document.addEventListener('pointerdown',e=>{
  for(const menu of app.querySelectorAll('.cs-media-menu[open],.cs-export-history[open]')){
   if(!menu.contains(e.target))menu.open=false;
  }
  if(clipMenu&&!clipMenu.contains(e.target))closeClipMenu();if(notePopup&&!notePopup.contains(e.target)&&!noteMarker?.contains(e.target))closeNotePopup();});
 document.addEventListener('keydown',e=>{
  if(e.key!=='Escape')return;
  closeClipMenu();
  const versions=app.querySelector('.cs-export-history[open]');
  if(versions){versions.open=false;if(versions.contains(e.target))versions.querySelector('summary')?.focus();}
  if(notePopup){const marker=noteMarker;closeNotePopup();marker?.focus({preventScroll:true});closeNotePopup();}
 });
 window.addEventListener('resize',closeNotePopup);window.addEventListener('scroll',closeNotePopup,{passive:true});
 document.addEventListener('click',e=>{const tab=e.target.closest('.draft-subtab');if(tab&&tab.dataset.section!=='montage'){closeNotePopup();stop();}});
 render();const openStudio=()=>{if(!root.closest('[hidden]')&&!project().initialized)task(()=>initialize(kind));};document.addEventListener('click',e=>{if(e.target.closest('.draft-subtab[data-section=montage]'))requestAnimationFrame(()=>{openStudio();refreshWaves();});});requestAnimationFrame(openStudio); 
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
