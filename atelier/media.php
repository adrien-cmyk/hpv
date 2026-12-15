<?php
/** Atelier — bibliothèque de photos (upload, descriptions, usages, suppression protégée). */
require __DIR__ . '/common.php';
atelier_boot();
require_login();
$csrf = csrf_token();
$back = (string)($_GET['back'] ?? '');
$backUrl = ($back !== '' && resolve_page($back) !== null) ? 'edit.php?p=' . rawurlencode($back) : '';
?><!doctype html>
<html lang="fr"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Photos · Atelier HPV</title>
<style>
:root{--green:#1e3d34;--green-dark:#142a24;--sand:#f5f0e8;--cream:#faf7f2;--gold:#8a6a33;--gold-light:#d8bd8a;--ink:#26302c;--muted:#5d6a64}
*{box-sizing:border-box;margin:0}
body{font-family:Jost,-apple-system,'Segoe UI',sans-serif;background:var(--cream);color:var(--ink)}
header{position:sticky;top:0;background:var(--green);color:var(--cream);padding:14px 18px;display:flex;gap:14px;align-items:center;z-index:5}
header h1{font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;font-size:1.25rem;color:var(--gold-light);flex:1}
header a{color:var(--sand);opacity:.75;text-decoration:none;font-size:.85rem}
.wrap{max-width:900px;margin:0 auto;padding:18px}
.up{background:#fff;border:1.5px dashed var(--gold);border-radius:12px;padding:20px;text-align:center;margin-bottom:20px}
.up p{font-size:.85rem;color:var(--muted);margin:8px 0 14px}
.up input{display:none}
.btn{display:inline-block;border:0;border-radius:8px;padding:12px 22px;background:var(--gold);color:var(--cream);font-size:.95rem;cursor:pointer;letter-spacing:.04em}
.btn:active{background:var(--gold-light);color:var(--green-dark)}
#grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:14px}
.card{background:#fff;border:1px solid #e4dfd3;border-radius:12px;overflow:hidden;display:flex;flex-direction:column}
.card img{width:100%;aspect-ratio:4/3;object-fit:cover;background:var(--sand)}
.card .b{padding:10px 12px;display:flex;flex-direction:column;gap:8px;flex:1}
.card textarea{width:100%;border:1px solid #ddd6c8;border-radius:7px;padding:7px 9px;font:inherit;font-size:.82rem;resize:vertical;min-height:40px}
.card .meta{font-size:.72rem;color:var(--muted)}
.card .row{display:flex;gap:8px;margin-top:auto}
.card .row button{flex:1;border:1px solid #ddd6c8;background:var(--sand);border-radius:7px;padding:7px;font-size:.78rem;cursor:pointer}
.card .row button.del{color:#a33}
.badge{font-size:.72rem;color:var(--green);background:var(--sand);border-radius:6px;padding:2px 7px;align-self:flex-start}
#toast{position:fixed;top:14px;left:50%;transform:translateX(-50%);background:var(--green);color:var(--gold-light);
padding:10px 22px;border-radius:24px;font-size:14px;opacity:0;transition:.3s;pointer-events:none;z-index:99}
</style></head><body>
<header>
  <h1>Photos — bibliothèque</h1>
  <?php if ($backUrl): ?><a href="<?= htmlspecialchars($backUrl) ?>">‹ retour à la page</a><?php endif; ?>
  <a href="edit.php?p=/">éditer la page</a>
  <a href="logout.php">quitter</a>
</header>
<div class="wrap">
  <div class="up">
    <label class="btn" for="f">Ajouter des photos ou vidéos</label>
    <input id="f" type="file" accept="image/jpeg,image/png,image/webp,video/mp4" multiple>
    <p>Photos : JPG, PNG ou WebP · 12 Mo max · redimensionnées automatiquement (480 / 1024 / 1600 px, WebP).<br>Vidéos : MP4 · 256 Mo max. Boucle de hero : 10-20 s compressées. Film reçu en 2 Go ? Passez-le d'abord par HandBrake (gratuit) : préréglage « Web 1080p30 » + case <strong>Web Optimized</strong> → 60-200 Mo, et le site ne charge rien avant que l'invité n'appuie sur lecture.</p>
  </div>
  <div id="grid"></div>
</div>
<div id="toast"></div>
<script>
const CSRF=<?= json_encode($csrf) ?>, grid=document.getElementById('grid'), toastEl=document.getElementById('toast');
function toast(t){toastEl.textContent=t;toastEl.style.opacity=1;setTimeout(()=>toastEl.style.opacity=0,2600);}
async function api(fd){fd.append('csrf',CSRF);const r=await fetch('media_api.php',{method:'POST',body:fd});return r.json();}
function esc(s){const d=document.createElement('div');d.textContent=s||'';return d.innerHTML;}
function card(m,base){
  const kb=Math.round(m.bytes/1024);
  const use=m.usages===null?'usage non analysé':(m.usages.length?`utilisée sur ${m.usages.length} page(s)`:'non utilisée');
  const el=document.createElement('div');el.className='card';
  const thumb=m.type==='video'
    ?`<video preload="metadata" muted src="${base}/${m.path}" style="width:100%;aspect-ratio:4/3;object-fit:cover;background:#142a24"></video>`
    :`<img loading="lazy" src="${base}/${m.variants.find(v=>v.includes('-480w'))||m.path}">`;
  el.innerHTML=`${thumb}
    <div class="b"><span class="badge">${m.type==='video'?'🎬 vidéo · ':''}${use}</span>
    <textarea placeholder="Description / texte alternatif (SEO)">${esc(m.alt)}</textarea>
    <div class="meta">${m.w}×${m.h} · ${kb} Ko · ${m.path.split('/').pop()}</div>
    <div class="row"><button class="save">Enregistrer</button><button class="scan">Analyser</button><button class="del">Supprimer</button></div></div>`;
  el.querySelector('.save').onclick=async()=>{const fd=new FormData();fd.append('a','alt');fd.append('id',m.id);
    fd.append('alt',el.querySelector('textarea').value);const j=await api(fd);toast(j.ok?'Description enregistrée ✓':'Erreur : '+j.error);};
  el.querySelector('.scan').onclick=async()=>{const fd=new FormData();fd.append('a','scan');fd.append('id',m.id);
    const j=await api(fd);if(j.ok){m.usages=j.usages;el.querySelector('.badge').textContent=j.usages.length?`utilisée sur ${j.usages.length} page(s)`:'non utilisée';toast('Analyse faite ✓');}};
  el.querySelector('.del').onclick=async()=>{if(!confirm('Supprimer définitivement cette photo ?'))return;
    const fd=new FormData();fd.append('a','delete');fd.append('id',m.id);const j=await api(fd);
    if(j.ok){el.remove();toast('Supprimée ✓');}else toast('Refusé : '+j.error);};
  return el;
}
async function load(){const r=await fetch('media_api.php?a=list');const j=await r.json();
  grid.replaceChildren(...j.media.map(m=>card(m,"/"+j.base)));}
document.getElementById('f').addEventListener('change',async e=>{
  const fd=new FormData();fd.append('a','upload');
  for(const f of e.target.files)fd.append('files[]',f);
  toast('Envoi en cours…');const j=await api(fd);
  if(j.errors&&j.errors.length)toast(j.errors.join(' · '));
  else toast((j.added?.length||0)+' photo(s) ajoutée(s) ✓');
  e.target.value='';load();
});
load();
</script>
</body></html>
