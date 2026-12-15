<?php
/**
 * Atelier — mode édition : sert la vraie page, annotée (blocs, images, liens)
 * et augmentée de la barre d'édition, du sélecteur de photos et de l'éditeur
 * de liens. L'annotation est recalculée à l'identique par save.php.
 */
require __DIR__ . '/common.php';
atelier_boot();
require_login();

$page = (string)($_GET['p'] ?? '/');
$file = resolve_page($page);
if ($file === null) { http_response_code(404); exit('Page inconnue.'); }

$doc = load_dom((string)file_get_contents($file));
foreach (editable_nodes($doc) as $i => $n) { $n->setAttribute('data-atelier-id', (string)$i); }
foreach (image_nodes($doc)    as $i => $n) { $n->setAttribute('data-atelier-img', (string)$i); }
foreach (link_nodes($doc)     as $i => $n) { $n->setAttribute('data-atelier-link', (string)$i); }
foreach (video_nodes($doc)    as $i => $n) { $n->setAttribute('data-atelier-vid', (string)$i); }
foreach (section_nodes($doc)  as $i => $n) {
    $n->setAttribute('data-atelier-sec', (string)$i);
    if (is_shared_block($n)) { $n->setAttribute('data-atelier-shared', '1'); }
    foreach (item_nodes($n) as $j => $item) { $item->setAttribute('data-atelier-item', "$i:$j"); }
}

if ($doc->head) {
    // La page HPV utilise des chemins relatifs (assets/img/…) : servie depuis
    // /atelier/edit.php, elle a besoin d'une base pointant sur son propre dossier.
    // Non enregistrée : save.php repart du fichier original.
    $b = $doc->createElement('base');
    $b->setAttribute('href', '/' . trim($page, '/') . ($page === '/' || trim($page, '/') === '' ? '' : '/'));
    $doc->head->insertBefore($b, $doc->head->firstChild);
    $m = $doc->createElement('meta');
    $m->setAttribute('name', 'robots'); $m->setAttribute('content', 'noindex, nofollow');
    $doc->head->appendChild($m);
}

$csrf  = csrf_token();
$pagej = json_encode('/' . trim($page, '/') . ($page === '/' ? '' : '/'), JSON_UNESCAPED_SLASHES);
$ui = <<<HTML
<style id="atelier-css">
[data-atelier-id]:hover{outline:1.5px dashed rgba(138,106,51,.55);outline-offset:3px;cursor:text}
[data-atelier-id][contenteditable="true"]{outline:2px solid #8a6a33;outline-offset:3px;background:rgba(216,189,138,.08)}
[data-atelier-img]:hover{outline:2px dashed rgba(138,106,51,.8);outline-offset:2px;cursor:pointer}
.atelier-dirty{outline:2px solid #8a6a33 !important;outline-offset:3px}
#atelier-bar{position:fixed;left:0;right:0;bottom:0;z-index:99999;display:flex;gap:10px;align-items:center;
padding:12px 16px calc(12px + env(safe-area-inset-bottom));background:#142a24;color:#faf7f2;
font-family:Jost,-apple-system,sans-serif;font-size:15px;box-shadow:0 -4px 18px rgba(0,0,0,.25)}
#atelier-bar .st{flex:1;opacity:.85}
#atelier-bar button{border:0;border-radius:8px;padding:10px 16px;font-size:15px;cursor:pointer}
#atelier-save{background:#8a6a33;color:#faf7f2}
#atelier-save:disabled{opacity:.4;cursor:default}
#atelier-back,#atelier-media,#atelier-blocks,#atelier-undo,#atelier-hist{background:transparent;color:#d8bd8a;border:1px solid rgba(216,189,138,.4)}
#atelier-blocks.on{background:#8a6a33;color:#faf7f2;border-color:#8a6a33}
body.atelier-blockmode [data-atelier-sec]{outline:2px dashed rgba(138,106,51,.6);outline-offset:-2px;position:relative}
.atelier-chip{position:absolute;top:8px;right:8px;z-index:99998;display:flex;gap:6px;background:#142a24;
border-radius:10px;padding:6px;box-shadow:0 3px 12px rgba(0,0,0,.3)}
.atelier-chip button{border:0;background:transparent;color:#d8bd8a;font-size:17px;padding:5px 8px;cursor:pointer;border-radius:6px;line-height:1}
.atelier-chip button:active{background:#8a6a33;color:#faf7f2}
body.atelier-blockmode [data-atelier-item]{outline:1px dotted rgba(94,122,113,.55);outline-offset:-1px;cursor:pointer}
[data-atelier-item].atelier-sel{outline:2px solid #1e3d34 !important;outline-offset:-2px;position:relative}
.atelier-ichip{position:fixed;z-index:99998;display:flex;gap:4px;background:#1e3d34;
border-radius:9px;padding:4px;box-shadow:0 3px 10px rgba(0,0,0,.3)}
.atelier-ichip button{border:0;background:transparent;color:#d8bd8a;font-size:15px;padding:4px 7px;cursor:pointer;border-radius:5px;line-height:1}
.atelier-ichip button:active{background:#8a6a33;color:#faf7f2}
#atelier-toast{position:fixed;top:16px;left:50%;transform:translateX(-50%);z-index:100001;background:#1e3d34;
color:#d8bd8a;padding:10px 22px;border-radius:24px;font-family:Jost,sans-serif;font-size:14px;opacity:0;transition:opacity .3s;pointer-events:none}
body{padding-bottom:80px !important}
.atelier-modal{position:fixed;inset:0;z-index:100000;background:rgba(20,42,36,.75);display:flex;align-items:flex-end;justify-content:center}
.atelier-sheet{background:#faf7f2;color:#26302c;font-family:Jost,sans-serif;width:100%;max-width:640px;max-height:82svh;
border-radius:16px 16px 0 0;padding:18px;overflow:auto}
.atelier-sheet h3{font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;color:#1e3d34;margin-bottom:12px}
.atelier-sheet .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:10px}
.atelier-sheet .grid img{width:100%;aspect-ratio:1;object-fit:cover;border-radius:9px;cursor:pointer;border:3px solid transparent;background:#f5f0e8}
.atelier-sheet .grid img:active{border-color:#8a6a33}
.atelier-sheet label{display:block;font-size:.82rem;color:#5d6a64;margin:10px 0 4px}
.atelier-sheet input{width:100%;padding:11px 12px;border:1px solid #ddd6c8;border-radius:8px;font:inherit}
.atelier-sheet .acts{display:flex;gap:10px;margin-top:16px}
.atelier-sheet .acts button{flex:1;border:0;border-radius:8px;padding:12px;font-size:.95rem;cursor:pointer}
.atelier-sheet .ok{background:#8a6a33;color:#faf7f2}
.atelier-sheet .alt2{background:#f5f0e8;color:#26302c;border:1px solid #ddd6c8 !important}
</style>
<div id="atelier-bar">
  <button id="atelier-back">Voir le site</button>
  <button id="atelier-media">Photos</button>
  <button id="atelier-blocks">Blocs</button>
  <button id="atelier-hist">Versions</button>
  <span class="st" id="atelier-status">Touchez un texte, une image ou un lien</span>
  <button id="atelier-undo" style="display:none">Annuler</button>
  <button id="atelier-save" disabled>Enregistrer</button>
</div>
<div id="atelier-toast"></div>
<script id="atelier-js">
(function(){
const PAGE={$pagej}, CSRF="{$csrf}";
// Pages in sub-folders (/rs01/…) reach the shared assets/ folder through ../
const REL='../'.repeat(PAGE.split('/').filter(Boolean).length);
const dTxt=new Map(), dImg=new Map(), dLnk=new Map(), dVid=new Map(), orig=new Map();
const bar=document.getElementById('atelier-status'),
      save=document.getElementById('atelier-save'),
      toastEl=document.getElementById('atelier-toast');
function toast(t){toastEl.textContent=t;toastEl.style.opacity=1;setTimeout(()=>toastEl.style.opacity=0,2400);}
function nDirty(){return dTxt.size+dImg.size+dLnk.size+dVid.size;}
function refresh(){const n=nDirty();bar.textContent=n?n+' modification'+(n>1?'s':''):'Touchez un texte, une image ou un lien';save.disabled=!n;}
function esc(s){const d=document.createElement('div');d.textContent=s||'';return d.innerHTML;}
function sheet(html){const m=document.createElement('div');m.className='atelier-modal';
  m.innerHTML='<div class="atelier-sheet">'+html+'</div>';
  m.addEventListener('click',e=>{if(e.target===m)m.remove();});
  document.body.appendChild(m);return m;}

let blockMode=false;   // déclaré tôt : les gestes de contenu sont coupés en mode Blocs

// --- textes ---
document.querySelectorAll('[data-atelier-id]').forEach(el=>{
  el.addEventListener('click',e=>{
    if(blockMode)return;
    if(el.isContentEditable)return;
    if(e.target.closest('a[data-atelier-link]'))return; // le lien a priorité
    e.preventDefault();e.stopPropagation();
    if(!orig.has(el))orig.set(el,el.innerHTML);
    el.contentEditable='true';el.focus();
  });
  el.addEventListener('blur',()=>{
    el.contentEditable='false';
    const id=el.dataset.atelierId;
    if(el.innerHTML!==orig.get(el)){dTxt.set(id,el.innerHTML);el.classList.add('atelier-dirty');}
    else{dTxt.delete(id);el.classList.remove('atelier-dirty');}
    refresh();
  });
});

// --- images : sélecteur de photos ---
async function mediaList(){const r=await fetch('/atelier/media_api.php?a=list');return r.json();}
async function openImgPicker(img,mode){   // mode: 'main' | 'mobile'
    mode=mode||'main';
    const j=await mediaList();
    const items=j.media.filter(m=>m.type!=='video').map(m=>{
      const th=(REL+j.base)+'/'+(m.variants.find(v=>v.includes('-480w'))||m.path);
      const full=m.variants.find(v=>v.includes('-1600w'))?(REL+j.base)+'/'+m.variants.find(v=>v.includes('-1600w')):(REL+j.base)+'/'+m.path;
      return '<img src="'+th+'" data-src="'+full+'" data-alt="'+esc(m.alt)+'" title="'+esc(m.alt)+'">';
    }).join('');
    const title=mode==='mobile'?'Variante mobile (portrait) de cette image':'Remplacer cette image';
    const m=sheet('<h3>'+title+'</h3>'
      +(mode==='main'?'<button class="alt2" id="img-mob" style="width:100%;margin-bottom:12px;padding:11px;border-radius:8px;cursor:pointer;font:inherit">📱 Définir plutôt la variante mobile (portrait)</button>':'')
      +(items?'<div class="grid">'+items+'</div>':'<p style="color:#5d6a64">Bibliothèque vide — ajoutez des photos via le bouton Photos.</p>')
      +'<div class="acts"><button class="alt2">Annuler</button></div>');
    const mob=m.querySelector('#img-mob');
    if(mob)mob.onclick=()=>{m.remove();openImgPicker(img,'mobile');};
    m.querySelectorAll('.grid img').forEach(t=>t.addEventListener('click',()=>{
      const id=img.dataset.atelierImg;
      const cur=dImg.get(id)||{};
      if(mode==='mobile'){
        cur.mobile=t.dataset.src;
        toast('Variante mobile définie — visible sur téléphone après Enregistrer');
      }else{
        img.src=t.dataset.src;img.removeAttribute('srcset');
        if(t.dataset.alt)img.alt=t.dataset.alt;
        cur.src=t.dataset.src;cur.alt=img.alt||'';
      }
      dImg.set(id,cur);
      img.classList.add('atelier-dirty');refresh();m.remove();
    }));
    m.querySelectorAll('.acts .alt2').forEach(b=>b.onclick=()=>m.remove());
}

// --- vidéos : remplacer / poster / reel mobile ---
async function openVidPicker(vid){
    const j=await mediaList();
    const cur=dVid.get(vid.dataset.atelierVid)||{};
    const state=(k,def)=>cur[k]?cur[k].split('/').pop():def;
    const m=sheet('<h3>Vidéo</h3>'
      +'<button class="alt2 vrow" data-k="src"    style="width:100%;margin-bottom:8px;padding:12px;border-radius:8px;cursor:pointer;font:inherit;text-align:left">🎬 Remplacer la vidéo <small style="color:#5d6a64">'+state('src','(actuelle conservée)')+'</small></button>'
      +'<button class="alt2 vrow" data-k="poster" style="width:100%;margin-bottom:8px;padding:12px;border-radius:8px;cursor:pointer;font:inherit;text-align:left">🖼 Choisir le poster (image d\'attente) <small style="color:#5d6a64">'+state('poster','')+'</small></button>'
      +'<button class="alt2 vrow" data-k="mobile" style="width:100%;margin-bottom:8px;padding:12px;border-radius:8px;cursor:pointer;font:inherit;text-align:left">📱 Reel vertical pour mobile <small style="color:#5d6a64">'+state('mobile','(desktop partout)')+'</small></button>'
      +'<div class="acts"><button class="alt2">Fermer</button></div>');
    m.querySelectorAll('.vrow').forEach(b=>b.onclick=()=>{
      const k=b.dataset.k;
      const wantVideo=(k!=='poster');
      const list=j.media.filter(x=>wantVideo?x.type==='video':x.type!=='video');
      if(!list.length){toast(wantVideo?'Aucune vidéo dans la bibliothèque — ajoutez un MP4 via Photos':'Aucune image dans la bibliothèque');return;}
      const items=list.map(x=>{
        const url=(REL+j.base)+'/'+x.path;
        const th=wantVideo
          ?'<video preload="metadata" muted src="'+url+'" style="width:100%;aspect-ratio:1;object-fit:cover;border-radius:9px;background:#142a24" data-pick="'+url+'"></video>'
          :'<img src="'+(REL+j.base)+'/'+(x.variants.find(v=>v.includes('-480w'))||x.path)+'" data-pick="'+(x.variants.find(v=>v.includes('-1600w'))?(REL+j.base)+'/'+x.variants.find(v=>v.includes('-1600w')):url)+'" title="'+esc(x.alt)+'">';
        return th;
      }).join('');
      const m2=sheet('<h3>'+b.textContent.trim().split('  ')[0]+'</h3><div class="grid">'+items+'</div><div class="acts"><button class="alt2">Annuler</button></div>');
      m2.querySelectorAll('[data-pick]').forEach(t=>t.addEventListener('click',()=>{
        cur[k]=t.dataset.pick;
        dVid.set(vid.dataset.atelierVid,cur);
        if(k==='poster')vid.setAttribute('poster',t.dataset.pick);
        if(k==='src'){vid.src=t.dataset.pick;vid.querySelectorAll('source').forEach(s=>s.remove());vid.load();vid.play&&vid.play().catch(()=>{});}
        vid.classList.add('atelier-dirty');refresh();
        m2.remove();m.remove();
        toast('À valider avec Enregistrer');
      }));
      m2.querySelector('.alt2').onclick=()=>m2.remove();
    });
    m.querySelector('.acts .alt2').onclick=()=>m.remove();
}
document.querySelectorAll('img[data-atelier-img]').forEach(img=>{
  img.addEventListener('click',e=>{
    if(blockMode)return;
    e.preventDefault();e.stopPropagation();
    openImgPicker(img);
  });
});
// images d'arrière-plan (recouvertes par un calque) : badge d'accès flottant
const bgBadges=[];
document.querySelectorAll('img[data-atelier-img]').forEach(img=>{
  const cs=getComputedStyle(img);
  if(cs.position!=='absolute'&&!img.classList.contains('bg'))return;
  const b=document.createElement('button');
  b.textContent='🖼 Image de fond';
  b.style.cssText='position:fixed;z-index:99997;background:#142a24;color:#d8bd8a;border:1px solid rgba(216,189,138,.4);'
    +'border-radius:8px;padding:7px 12px;font:14px Jost,sans-serif;cursor:pointer;display:none';
  b.onclick=e=>{e.stopPropagation();openImgPicker(img);};
  document.body.appendChild(b);
  bgBadges.push([img,b]);
});
document.querySelectorAll('video[data-atelier-vid]').forEach(vid=>{
  const b=document.createElement('button');
  b.textContent='🎬 Vidéo';
  b.style.cssText='position:fixed;z-index:99997;background:#142a24;color:#d8bd8a;border:1px solid rgba(216,189,138,.4);'
    +'border-radius:8px;padding:7px 12px;font:14px Jost,sans-serif;cursor:pointer;display:none';
  b.onclick=e=>{e.stopPropagation();openVidPicker(vid);};
  document.body.appendChild(b);
  bgBadges.push([vid,b]);
});
function placeBadges(){
  bgBadges.forEach(([img,b])=>{
    if(blockMode){b.style.display='none';return;}
    const r=img.getBoundingClientRect();
    const visible=r.bottom>60&&r.top<innerHeight-80&&r.width>120;
    b.style.display=visible?'':'none';
    if(visible){b.style.top=Math.max(60,r.top+10)+'px';b.style.right='14px';b.style.left='auto';}
  });
}
addEventListener('scroll',placeBadges,{passive:true});
addEventListener('resize',placeBadges);
setTimeout(placeBadges,300);

// --- liens : petite feuille d'édition ---
document.querySelectorAll('a[data-atelier-link]').forEach(a=>{
  a.addEventListener('click',e=>{
    if(blockMode)return;
    e.preventDefault();e.stopPropagation();
    const id=a.dataset.atelierLink;
    const m=sheet('<h3>Modifier le lien</h3>'
      +'<label>Texte du lien</label><input id="lk-t" value="'+esc(a.textContent.trim())+'">'
      +'<label>Destination (URL)</label><input id="lk-h" value="'+esc(a.getAttribute("href"))+'">'
      +'<div class="acts"><button class="alt2" id="lk-go">Aller à la page</button>'
      +'<button class="ok" id="lk-ok">Appliquer</button></div>');
    m.querySelector('#lk-ok').onclick=()=>{
      const t=m.querySelector('#lk-t').value.trim(), h=m.querySelector('#lk-h').value.trim();
      if(!h){toast('URL vide');return;}
      if(t&&t!==a.textContent.trim())a.textContent=t;
      a.setAttribute('href',h);
      dLnk.set(id,{href:h,text:a.textContent.trim()});
      a.classList.add('atelier-dirty');refresh();m.remove();
    };
    m.querySelector('#lk-go').onclick=()=>{
      if(nDirty()&&!confirm('Modifications non enregistrées — quitter quand même ?'))return;
      const u=new URL(a.getAttribute('href'),location.href);
      location.href=u.origin===location.origin?'/atelier/edit.php?p='+encodeURIComponent(u.pathname):u.href;
    };
  });
});

document.getElementById('atelier-back').onclick=()=>{
  if(nDirty()&&!confirm('Modifications non enregistrées — quitter quand même ?'))return;
  location.href=PAGE;};
document.getElementById('atelier-media').onclick=()=>{
  if(nDirty()&&!confirm('Modifications non enregistrées — quitter quand même ?'))return;
  location.href='/atelier/media.php?back='+encodeURIComponent(PAGE);};

save.onclick=async()=>{
  save.disabled=true;bar.textContent='Enregistrement…';
  try{
    const r=await fetch('/atelier/save.php',{method:'POST',headers:{'Content-Type':'application/json'},
      body:JSON.stringify({page:PAGE,csrf:CSRF,
        edits:Object.fromEntries(dTxt),imgs:Object.fromEntries(dImg),links:Object.fromEntries(dLnk),vids:Object.fromEntries(dVid)})});
    const j=await r.json();
    if(!j.ok)throw new Error(j.error||'échec');
    document.querySelectorAll('.atelier-dirty').forEach(el=>el.classList.remove('atelier-dirty'));
    dTxt.forEach((v,id)=>{const el=document.querySelector('[data-atelier-id="'+id+'"]');el&&orig.set(el,el.innerHTML);});
    dTxt.clear();dImg.clear();dLnk.clear();dVid.clear();refresh();
    toast('Enregistré ✓ — la page est en ligne');
  }catch(err){toast('Erreur : '+err.message);save.disabled=false;}
};
window.addEventListener('beforeunload',e=>{if(nDirty()){e.preventDefault();}});

// --- mode Blocs : structure de la page (une opération = un enregistrement) ---
const blocksBtn=document.getElementById('atelier-blocks'),
      undoBtn=document.getElementById('atelier-undo'),
      histBtn=document.getElementById('atelier-hist');
async function blockOp(body){
  const r=await fetch('/atelier/blocks_api.php',{method:'POST',headers:{'Content-Type':'application/json'},
    body:JSON.stringify(Object.assign({page:PAGE,csrf:CSRF},body))});
  const j=await r.json();
  if(!j.ok){toast('Erreur : '+j.error);return null;}
  return j;
}
function chip(sec){
  const c=document.createElement('div');c.className='atelier-chip';
  const shared=sec.dataset.atelierShared==='1';
  c.innerHTML='<button title="Monter">↑</button><button title="Descendre">↓</button>'
    +'<button title="Dupliquer">⧉</button><button title="Ajouter un bloc après">＋</button>'
    +'<button title="Garder dans la bibliothèque">♥</button>'
    +(shared?'<button title="Appliquer ce bloc à toutes les pages de cette langue">🌐</button>':'')
    +'<button title="Supprimer">✕</button>';
  const id=sec.dataset.atelierSec;
  const btns=c.querySelectorAll('button');
  const [up,down,dup,add,lib]=btns;
  const prop=shared?btns[5]:null, del=btns[shared?6:5];
  if(prop)prop.onclick=async()=>{
    if(!confirm('Appliquer ce bloc, tel qu\'il est sur CETTE page, à toutes les pages de la même langue ? (le footer FR reste FR — chaque page garde sa version précédente dans Versions)'))return;
    bar.textContent='Propagation en cours…';
    const j=await blockOp({op:'propagate',sec:id});
    if(j){toast('Appliqué à '+j.applied+' pages '+j.lang+(j.skipped?' ('+j.skipped+' sans ce bloc)':''));bar.textContent='Mode Blocs';}
  };
  const apply=async(body,confirmMsg)=>{
    if(confirmMsg&&!confirm(confirmMsg))return;
    const j=await blockOp(body);
    if(j)reloadKeep();
  };
  up.onclick  =()=>apply({op:'up',  sec:id});
  down.onclick=()=>apply({op:'down',sec:id});
  dup.onclick =()=>apply({op:'dup', sec:id});
  del.onclick =()=>apply({op:'del', sec:id},'Supprimer ce bloc ? (annulable via Annuler)');
  lib.onclick =async()=>{
    const label=prompt('Nom du bloc dans la bibliothèque :');
    if(label===null)return;
    const j=await blockOp({op:'savelib',sec:id,label});
    if(j)toast('Bloc gardé dans la bibliothèque ♥');
  };
  add.onclick =async()=>{
    const r=await fetch('/atelier/blocks_api.php?a=lib');const j=await r.json();
    if(!j.blocks.length){toast('Bibliothèque vide — gardez d\'abord un bloc avec ♥');return;}
    const items=j.blocks.map(b=>'<a href="#" data-lib="'+b.id+'" style="display:block;padding:12px 14px;border:1px solid #ddd6c8;border-radius:9px;margin-bottom:8px;text-decoration:none;color:#26302c"><strong style="color:#1e3d34">'+b.label+'</strong><br><small style="color:#5d6a64">'+b.excerpt+'</small></a>').join('');
    const m=sheet('<h3>Ajouter un bloc après celui-ci</h3>'+items+'<div class="acts"><button class="alt2">Annuler</button></div>');
    m.querySelectorAll('[data-lib]').forEach(a=>a.addEventListener('click',async e=>{
      e.preventDefault();
      const jj=await blockOp({op:'insert',sec:id,lib:a.dataset.lib});
      if(jj)reloadKeep();
    }));
    m.querySelector('.alt2').onclick=()=>m.remove();
  };
  return c;
}
// --- items : frères de même nature à l'intérieur d'un bloc ---
let selItem=null,selChip=null;
function placeChip(){
  if(!selItem||!selChip)return;
  const r=selItem.getBoundingClientRect();
  selChip.style.top=Math.max(8,r.top+6)+'px';
  selChip.style.left=Math.max(8,r.left+6)+'px';
}
function deselectItem(){
  if(selChip){selChip.remove();selChip=null;}
  if(selItem){selItem.classList.remove('atelier-sel');selItem=null;}
}
function selectItem(it){
  deselectItem();
  selItem=it;
  it.classList.add('atelier-sel');
  const [sec,item]=it.dataset.atelierItem.split(':');
  const c=document.createElement('div');c.className='atelier-ichip';
  c.innerHTML='<button title="Avancer">↑</button><button title="Reculer">↓</button>'
    +'<button title="Dupliquer">⧉</button><button title="Supprimer">✕</button>';
  const [iu,idn,idp,idl]=c.querySelectorAll('button');
  const go=async(op,msg)=>{
    if(msg&&!confirm(msg))return;
    const j=await blockOp({op,sec,item});
    if(j)reloadKeep();
  };
  iu.onclick =e=>{e.stopPropagation();go('iup');};
  idn.onclick=e=>{e.stopPropagation();go('idown');};
  idp.onclick=e=>{e.stopPropagation();go('idup');};
  idl.onclick=e=>{e.stopPropagation();go('idel','Supprimer cet élément ? (annulable via Annuler)');};
  selChip=c;document.body.appendChild(c);placeChip();
}
addEventListener('scroll',placeChip,{passive:true});
addEventListener('resize',placeChip);
document.addEventListener('click',e=>{
  if(!blockMode)return;
  if(e.target.closest('.atelier-chip,.atelier-ichip,#atelier-bar,.atelier-modal'))return;
  const it=e.target.closest('[data-atelier-item]');
  if(it){e.preventDefault();e.stopPropagation();
    if(it===selItem)deselectItem();else selectItem(it);}
  else deselectItem();
},true);

function setBlockMode(on){
  blockMode=on;
  blocksBtn.classList.toggle('on',on);
  undoBtn.style.display=on?'':'none';
  document.body.classList.toggle('atelier-blockmode',on);
  if(on){
    bar.textContent='Mode Blocs : réordonnez, dupliquez, insérez';
    document.querySelectorAll('[data-atelier-sec]').forEach(s=>{
      if(getComputedStyle(s).position==='static')s.style.position='relative';
      s.appendChild(chip(s));
    });
  }else{
    deselectItem();
    document.querySelectorAll('.atelier-chip').forEach(c=>c.remove());
    refresh();
  }
  try{sessionStorage.setItem('atelierBM',on?'1':'');}catch(e){}
  placeBadges();
}
// une opération recharge la page : on mémorise le mode + la position de lecture
function reloadKeep(){try{sessionStorage.setItem('atelierY',String(scrollY));}catch(e){}location.reload();}
blocksBtn.onclick=()=>{
  if(!blockMode&&nDirty()){
    if(confirm('Des modifications ne sont pas enregistrées. Les ABANDONNER et passer en mode Blocs ? (Annuler pour rester et les enregistrer)')){
      try{sessionStorage.setItem('atelierBM','1');sessionStorage.setItem('atelierMsg','Modifications abandonnées — rien n\'a été enregistré');}catch(e){}
      dTxt.clear();dImg.clear();dLnk.clear();dVid.clear();
      reloadKeep();
    }
    return;
  }
  setBlockMode(!blockMode);
};
undoBtn.onclick=async()=>{
  if(!confirm('Revenir à la version précédente de cette page ?'))return;
  const j=await blockOp({op:'undo'});
  if(j){toast('Version précédente restaurée');reloadKeep();}
};
histBtn.onclick=async()=>{
  if(nDirty()){toast('Enregistrez ou annulez vos modifications d\'abord');return;}
  const r=await fetch('/atelier/blocks_api.php?a=history&p='+encodeURIComponent(PAGE));
  const j=await r.json();
  if(!j.ok){toast('Erreur : '+j.error);return;}
  const row=(v,pin,inTrash)=>'<div style="display:flex;gap:8px;align-items:stretch;margin-bottom:8px">'
    +'<a href="#" data-vf="'+v.file+'" data-in-trash="'+(inTrash?1:0)+'" style="flex:1;display:block;padding:12px 14px;border:1px solid '
    +(pin?'#8a6a33':'#ddd6c8')+';border-radius:9px;text-decoration:none;color:#26302c'
    +(pin?';background:#f5f0e8':'')+'"><strong style="color:#1e3d34">'+v.label+'</strong><br><small style="color:#5d6a64">'+v.date+'</small></a>'
    +(pin?'':(inTrash
      ?'<button data-vr="'+v.file+'" title="Remettre dans l\'historique" style="border:1px solid #ddd6c8;background:#f5f0e8;border-radius:9px;padding:0 14px;cursor:pointer">↩</button>'
      :'<button data-vt="'+v.file+'" title="Mettre à la corbeille" style="border:1px solid #ddd6c8;background:#fff;border-radius:9px;padding:0 14px;cursor:pointer">🗑</button>'))
    +'</div>';
  let html='<h3>Versions de cette page</h3>';
  if(j.origin)html+=row(j.origin,true,false);
  if(j.versions.length)html+=j.versions.map(v=>row(v,false,false)).join('');
  if(!j.origin&&!j.versions.length)html+='<p style="color:#5d6a64">Aucune modification enregistrée pour l\'instant.</p>';
  if(j.trash&&j.trash.length){
    html+='<h3 style="margin-top:18px">Corbeille — '+j.trash.length+'</h3>'
      +j.trash.map(v=>row(v,false,true)).join('')
      +'<button id="v-empty" style="border:1px solid #d9a9a0;background:#fff;color:#a33;border-radius:9px;padding:10px 14px;cursor:pointer;font:inherit;width:100%">Vider la corbeille définitivement</button>';
  }
  html+='<div class="acts"><button class="alt2">Fermer</button></div>';
  const m=sheet(html);
  const reopen=()=>{m.remove();histBtn.onclick();};
  m.querySelectorAll('a[data-vf]').forEach(a=>a.addEventListener('click',async e=>{
    e.preventDefault();
    if(a.dataset.inTrash==='1'){toast('Version à la corbeille — remettez-la dans l\'historique (↩) pour la restaurer');return;}
    if(!confirm('Revenir à cette version ? Elle sera immédiatement ENREGISTRÉE comme état de la page (l\'état actuel reste récupérable dans Versions).'))return;
    const jj=await blockOp({op:'restore',file:a.dataset.vf});
    if(jj){try{sessionStorage.setItem('atelierMsg','Version restaurée et enregistrée ✓ — c\'est l\'état en ligne de la page');}catch(e){}reloadKeep();}
  }));
  m.querySelectorAll('button[data-vt]').forEach(b=>b.addEventListener('click',async()=>{
    const jj=await blockOp({op:'vtrash',file:b.dataset.vt});
    if(jj){toast('Version mise à la corbeille');reopen();}
  }));
  m.querySelectorAll('button[data-vr]').forEach(b=>b.addEventListener('click',async()=>{
    const jj=await blockOp({op:'vrestore',file:b.dataset.vr});
    if(jj){toast('Version remise dans l\'historique');reopen();}
  }));
  const ve=m.querySelector('#v-empty');
  if(ve)ve.onclick=async()=>{
    if(!confirm('Vider la corbeille ? Ces versions seront définitivement supprimées.'))return;
    const jj=await blockOp({op:'vempty'});
    if(jj){toast(jj.emptied+' version(s) supprimée(s) définitivement');reopen();}
  };
  m.querySelector('.alt2').onclick=()=>m.remove();
};
// après un rechargement : restaurer le mode Blocs et la position de lecture
try{
  if(sessionStorage.getItem('atelierBM')==='1')setBlockMode(true);
  const y=sessionStorage.getItem('atelierY');
  if(y){scrollTo(0,parseInt(y,10));sessionStorage.removeItem('atelierY');}
  const msg=sessionStorage.getItem('atelierMsg');
  if(msg){toast(msg);sessionStorage.removeItem('atelierMsg');}
}catch(e){}
})();
</script>
HTML;

$html = $doc->saveHtml();
$html = str_replace('</body>', $ui . '</body>', $html);
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
echo $html;
