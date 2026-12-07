(()=>{
'use strict';
const cfg=window.ivConfig, inputs=[...document.querySelectorAll('.iv-count')];if(!cfg||!inputs.length)return;
// Per-page token, including on HTTP in local XAMPP.
const bytes=new Uint8Array(16);crypto.getRandomValues(bytes);const token=Array.from(bytes,x=>x.toString(16).padStart(2,'0')).join('');
const rows=new Map(inputs.map(i=>[String(i.dataset.id),{input:i,tr:i.closest('tr'),base:null,rev:0,mine:false,owner:null,who:null,dirty:false,edit:0}]));
const $=id=>document.getElementById(id),status=$('ivStatus');let version=cfg.version,closed=false,ready=false,busy=false,queued=Promise.resolve(),timer,active=null,finalizing=false,lastRenew=0;
const valid=v=>/^\d{1,10}$/.test(v);const value=i=>i.value.trim()===''?null:i.value.trim();
function report(t){status.textContent=t;}
function update(){let filled=0,eq=0,plus=0,minus=0,saved=0;const team=new Map();for(const r of rows.values()){
 const v=r.input.value.trim(),ok=valid(v),out=r.tr.querySelector('.iv-diff'),btn=r.tr.querySelector('.iv-claim');r.input.setAttribute('aria-invalid',String(v!==''&&!ok));out.className='iv-diff';
 if(ok){filled++;const d=Number(v)-Number(r.tr.dataset.stock);out.textContent=(d>0?'+':'')+d;out.classList.add(d>0?'iv-positive':d<0?'iv-negative':'iv-equal');if(d>0)plus++;else if(d<0)minus++;else eq++;}else out.textContent=v===''?'—':'Inválido';
 if(r.base!==null){saved++;const who=r.who||'Capturas anteriores';team.set(who,(team.get(who)||0)+1);}
 r.input.readOnly=closed||finalizing||!r.mine;btn.disabled=!ready||closed||(!!r.owner&&!r.mine)||finalizing;btn.textContent=r.mine?'Guardar y liberar':r.owner?'En conteo':r.base!==null?'Corregir':'Tomar';
 r.tr.querySelector('.iv-owner').textContent=r.mine?'En tu dispositivo':r.owner?'Contando: '+r.owner:r.base!==null?'Contado por: '+(r.who||'Registro anterior'):'Pendiente';
 r.tr.style.display=$('ivPendingOnly').checked&&r.base!==null&&!r.mine&&!r.dirty?'none':'';
 }
 $('ivProgress').textContent=filled+' / '+rows.size;$('ivEqual').textContent=eq;$('ivPlus').textContent=plus;$('ivMinus').textContent=minus;$('ivSharedProgress').value=saved;$('ivTeam').textContent=saved+' de '+rows.size+' guardados · '+(rows.size-saved)+' pendientes'+(team.size?' · '+[...team].map(([n,c])=>n+': '+c).join(' | '):'');
 for(const id of ['ivSave','ivFinish','ivCancel','ivRefresh','ivNext','ivNextBottom'])$(id).disabled=!ready||closed||finalizing;
}
async function api(accion,extra={}){
 const body=new URLSearchParams({csrf:cfg.csrf,accion,id:String(cfg.id),version:String(version),token,cantidades:'{}',...extra});
 const res=await fetch('inventarios_virtual.php',{method:'POST',body,credentials:'same-origin',cache:'no-store'});const data=await res.json();if(!res.ok||!data.ok)throw Error(data.error||'No se confirmó la operación.');return data;
}
function apply(data,sent=new Map()){
 version=data.version;closed=data.estado!=='EN_PROCESO';ready=true;
 if(Number(data.jornada_id)!==cfg.jornada){cfg.jornada=Number(data.jornada_id);report('El conteo fue reunido en otra jornada. Recarga cuando termines de guardar.');}
 for(const f of data.filas){const r=rows.get(String(f.id));if(!r)continue;const ack=sent.get(String(f.id));
  if(ack&&r.edit===ack.edit){r.dirty=false;} // Do not overwrite keystrokes made while a request was in flight.
  if(r.dirty&&r.rev!==f.revision&&!ack){if(r.mine&&f.mio){const local=value(r.input);if((local===null&&f.fisico===null)||(local!==null&&f.fisico!==null&&valid(local)&&Number(local)===Number(f.fisico)))r.dirty=false;}else r.conflict=true;}
  r.base=f.fisico;r.rev=f.revision;r.mine=f.mio;r.owner=f.ocupado;r.who=f.capturado_por;
  if(!r.dirty){r.input.value=f.fisico??'';r.conflict=false;}
  const old=r.tr.dataset.stock;r.tr.dataset.stock=f.existencia;r.tr.querySelector('.iv-stock-value').textContent=Number(f.existencia).toLocaleString('en-US');
  if(old!==f.existencia)r.tr.querySelector('.iv-stock-change').textContent='Cambió: '+old+' → '+f.existencia+' · Verificar';
 }
 if(closed){report('Conteo cerrado. '+([...rows.values()].some(r=>r.dirty)?'Hay cambios locales no guardados; copia tus cantidades.':'Recarga para consultar.'));}
 update();
}
function enqueue(task){const work=queued.then(async()=>{busy=true;try{await task();}catch(e){report(e.message+' · Los cambios locales permanecen en pantalla.');}finally{busy=false;update();}});queued=work;return work;}
async function save(action='guardar'){
 if(closed)throw Error('Conteo cerrado.');const sent=new Map(),counts={};
 if(action!=='cancelar')for(const [id,r] of rows){if(!r.dirty)continue;if(r.conflict)throw Error('La cantidad de '+id+' cambió en otro dispositivo. Revisa y vuelve a tomar el producto.');if(!r.mine)throw Error('La reserva de un producto venció. Vuelve a tomarlo.');const v=value(r.input);if(v!==null&&!valid(v))throw Error('Corrige la cantidad inválida.');counts[id]={valor:v,revision:r.rev};sent.set(id,{edit:r.edit});}
 if(action==='guardar'&&!sent.size)return;
 report(action==='actualizar'?'Actualizando existencias…':'Guardando cambios…');
 const data=await api(action,{cantidades:JSON.stringify(counts)});apply(data,sent);
 if(!closed)report('Avance compartido guardado.');if(action==='actualizar')$('ivRefreshStatus').textContent='Actualización '+data.actualizado+' · '+data.cambiados+' cambio(s). Verifica físicamente las piezas modificadas.';
}
function schedule(){clearTimeout(timer);timer=setTimeout(()=>enqueue(()=>save()),900);}
for(const [id,r] of rows){
 r.input.addEventListener('input',()=>{if(!r.mine||closed)return;r.edit++;r.dirty=true;update();report('Cambios pendientes');schedule();});
 r.tr.querySelector('.iv-claim').onclick=()=>enqueue(async()=>{
  if(closed)return;
  if(r.mine){await save();if(r.dirty)throw Error('Hay cambios pendientes.');apply(await api('liberar',{detalle:id}));if(active===id)active=null;return;}
  if(r.conflict){if(!confirm('El producto tiene un cambio de otro usuario. ¿Conservar tu captura local para corregirlo tras verificar físicamente?'))return;r.conflict=false;}
  else if(r.base!==null&&!r.dirty&&!confirm('Este producto ya fue contado. ¿Deseas verificar y corregir la cantidad?'))return;
  // Flush and release previous row, without requiring the entire sheet to be saved.
  if(active&&active!==id){const prev=rows.get(active);if(prev.mine){await save();if(prev.dirty)throw Error('Termina la captura anterior.');apply(await api('liberar',{detalle:active}));}}
  apply(await api('reservar',{detalle:id}));active=id;lastRenew=Date.now();if(r.dirty){r.conflict=false;schedule();}r.input.focus();report('Producto reservado. Captura la cantidad y continúa.');
 });
 r.input.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();enqueue(async()=>{await takeNext();});}});
}
$('ivPendingOnly').onchange=update;
async function takeNext(){if(closed)return;await save();if(active&&rows.get(active).mine){if(rows.get(active).dirty)throw Error('Termina la captura anterior.');apply(await api('liberar',{detalle:active}));active=null;}const data=await api('siguiente');apply(data);active=String(data.seleccionado);lastRenew=Date.now();const r=rows.get(active);if(r){r.tr.scrollIntoView({block:'center',behavior:'smooth'});r.input.focus();}report('Siguiente producto reservado.');}
$('ivNext').onclick=$('ivNextBottom').onclick=()=>enqueue(takeNext);
$('ivSave').onclick=()=>enqueue(()=>save());$('ivRefresh').onclick=()=>enqueue(()=>save('actualizar'));
$('ivFinish').onclick=()=>{if(!confirm('¿Finalizar el conteo compartido? Ambos deben haber terminado.'))return;finalizing=true;update();enqueue(async()=>{try{await save('finalizar');if(closed&&!Array.from(rows.values()).some(r=>r.dirty))location.reload();}finally{finalizing=false;}});};
$('ivCancel').onclick=()=>{if([...rows.values()].some(r=>r.dirty)){report('Guarda o conserva tus cambios antes de cancelar.');return;}if(confirm('¿Cancelar el conteo compartido para todos?'))enqueue(async()=>{await save('cancelar');if(closed)location.reload();});};
function poll(){if(!busy&&!finalizing&&!closed)enqueue(async()=>{const renew=!document.hidden&&Date.now()-lastRenew>=60000&&[...rows.values()].some(r=>r.mine);apply(await api(renew?'renovar':'estado'));if(renew)lastRenew=Date.now();});}
window.addEventListener('beforeunload',e=>{if([...rows.values()].some(r=>r.dirty)||(busy&&!closed)){e.preventDefault();e.returnValue='';}});
update();poll();setInterval(poll,4000);
})();
