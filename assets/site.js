{
// Content is plain HTML above (editable in the Atelier). This script only adds behaviour.
const TO='info@cp3.ch';
const ENDPOINT=`https://formsubmit.co/ajax/${TO}`; // enquiries are emailed to CP Immobilier
document.addEventListener('click',e=>{
  const b=e.target.closest('.levels button');
  if(b){const im=document.getElementById('plan-'+b.dataset.apt);im.src=im.getAttribute('src').replace(/[^/]+-plan\.webp$/,b.dataset.plan+'-plan.webp');
    document.getElementById('lvl-'+b.dataset.apt).textContent=b.dataset.caption;
    b.parentNode.querySelectorAll('button').forEach(x=>x.setAttribute('aria-pressed',x==b));}
  const g=e.target.closest('[data-s]');
  if(g){const s=document.getElementById('strip-'+g.dataset.s);s.scrollBy({left:+g.dataset.d*s.querySelector('figure').offsetWidth,behavior:'smooth'});}
});
document.addEventListener('submit',async e=>{
  e.preventDefault();const f=e.target;
  if(f._honey.value)return;
  if(!f.name.value.trim()||!/^\S+@\S+\.\S+$/.test(f.email.value)){(f.name.value.trim()?f.email:f.name).focus();return;}
  const btn=f.querySelector('button[type=submit]');btn.disabled=true;btn.style.opacity=.6;
  const d=Object.fromEntries(new FormData(f));
  d._subject=`Website enquiry · ${f.dataset.apt} · Hôtel de la Poste Verbier`;d._template='table';d._replyto=d.email;delete d._honey;
  try{
    const r=await fetch(ENDPOINT,{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json'},body:JSON.stringify(d)});
    const j=await r.json().catch(()=>({}));
    if(!r.ok||j.success===false||j.success==='false')throw 0;
    f.innerHTML=`<div class="ok">Thank you. Your enquiry about ${f.dataset.apt} has been received.</div>`;
  }catch(_){
    btn.disabled=false;btn.style.opacity='';
    let m=f.querySelector('.err');if(!m){m=document.createElement('p');m.className='err';f.append(m);}
    m.innerHTML=`Your enquiry could not be sent. Please write to <a href="mailto:${TO}?subject=${encodeURIComponent('Enquiry '+f.dataset.apt)}">${TO}</a> or call +41 27 720 55 55.`;
  }
});
}
