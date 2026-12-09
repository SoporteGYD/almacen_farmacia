(()=>{
'use strict';
const cfg=window.ivConfig, inputs=[...document.querySelectorAll('.iv-count')];if(!cfg)return;
// Per-page token, including on HTTP in local XAMPP.
const bytes=new Uint8Array(16);crypto.getRandomValues(bytes);const token=Array.from(bytes,x=>x.toString(16).padStart(2,'0')).join('');
const rows=new Map(inputs.map(i=>[String(i.dataset.id),{input:i,tr:i.closest('tr'),base:null,rev:0,mine:false,owner:null,who:null,dirty:false,edit:0}]));
const $=id=>document.getElementById(id),status=$('ivStatus');let version=cfg.version,closed=false,ready=false,busy=false,queued=Promise.resolve(),timer,active=null,finalizing=false,lastRenew=0;let foundPreview=null,foundProduct=null;
const valid=v=>/^\d{1,10}$/.test(v);const value=i=>i.value.trim()===''?null:i.value.trim();
function report(t){status.textContent=t;}
function update(){let filled=0,eq=0,plus=0,minus=0,saved=0;const team=new Map();for(const r of rows.values()){
 const v=r.input.value.trim(),ok=valid(v),out=r.tr.querySelector('.iv-diff'),btn=r.tr.querySelector('.iv-claim');r.input.setAttribute('aria-invalid',String(v!==''&&!ok));out.className='iv-diff';
 if(ok){filled++;const d=r.dirty?Number(v)-Number(r.tr.dataset.stock):(r.conc?.diferencia??null);if(d===null||(!r.dirty&&r.reverify)){out.textContent='Por verificar';}else{out.textContent=(d>0?'+':'')+d;out.classList.add(d>0?'iv-positive':d<0?'iv-negative':'iv-equal');if(d>0)plus++;else if(d<0)minus++;else eq++;}}else out.textContent=v===''?'—':'Inválido';
 if(r.base!==null&&!r.reverify){saved++;const who=r.who||'Capturas anteriores';team.set(who,(team.get(who)||0)+1);}
 r.input.readOnly=closed||finalizing||!r.mine;btn.disabled=!ready||closed||(!!r.owner&&!r.mine)||finalizing;btn.textContent=r.mine?'Guardar y liberar':r.owner?'En conteo':r.reverify?'Reverificar':r.base!==null?'Corregir':'Tomar';
 r.tr.querySelector('.iv-owner').textContent=r.mine?'En tu dispositivo':r.owner?'Contando: '+r.owner:r.base!==null?'Contado por: '+(r.who||'Registro anterior'):'Pendiente';
 const info=r.tr.querySelector('.iv-stock-change');info.replaceChildren();
 const msg=(r.found?'Producto encontrado físicamente. ':'')+(r.reverify?(r.conc?.revision||'Reverificación obligatoria.'):'');if(msg)info.append(document.createTextNode(msg));
 if(r.resetNotice){const t=document.createElement('div');t.style.color='#a33b12';t.textContent=r.resetNotice;info.append(t);}
 if(r.contado){const t=document.createElement('div');t.textContent='Captura: '+r.contado;info.append(t);}
 for(const m of r.conc?.movimientos||[]){const line=document.createElement('div');line.style.cssText='margin-top:5px;padding:5px;border-radius:5px;background:#fff3db;color:#805000;overflow-wrap:anywhere';line.textContent=m.tipo+' de '+m.cantidad+' piezas · '+(m.tipo_documento||'Documento no identificado')+' · Registro: '+m.fecha+' · Folio: '+m.folio+(m.delta===null?' (por verificar)':'');info.append(line);}
 if(!r.dirty&&!r.reverify&&r.conc?.movimientos?.length){const t=document.createElement('div');t.style.color='#137047';t.textContent='Físico conciliado: '+r.conc.fisico_conciliado;info.append(t);}
 if(r.locateBtn){r.locateBtn.hidden=!(r.base!==null&&!r.dirty&&!r.reverify&&r.conc?.diferencia<0);r.locateBtn.disabled=!ready||closed||finalizing||!!(r.owner&&!r.mine);}
 if(r.pendingBtn){r.pendingBtn.hidden=!(r.base!==null&&!r.dirty&&(r.conc?.diferencia!==0||r.reverify));r.pendingBtn.disabled=!ready||closed||!!r.owner||r.mine||finalizing||['PENDIENTE','RECONTEO'].includes(r.pendiente);r.pendingBtn.textContent=['PENDIENTE','RECONTEO'].includes(r.pendiente)?'En pendientes de revisión':'Enviar a pendientes de localización';}
 if(r.deleteBtn){r.deleteBtn.hidden=!r.found||Number(r.tr.dataset.stock)!==0;r.deleteBtn.disabled=!ready||closed||finalizing||!!r.owner||r.mine||r.dirty;}
 if(r.resetBtn){r.resetBtn.hidden=r.base===null&&!r.owner&&!r.mine;r.resetBtn.disabled=!ready||closed||finalizing||resetBusy;}
 if(r.absentBtn){r.absentBtn.hidden=!(r.base===null&&!r.dirty&&Number(r.tr.dataset.stock)>0);r.absentBtn.disabled=!ready||closed||finalizing||!!(r.owner&&!r.mine)||absentBusy;}
 r.tr.style.display=$('ivPendingOnly').checked&&r.base!==null&&!r.reverify&&!r.mine&&!r.dirty?'none':'';
 }
 $('ivProgress').textContent=filled+' / '+rows.size+' · '+[...rows.values()].filter(r=>r.reverify).length+' por reverificar';$('ivEqual').textContent=eq;$('ivPlus').textContent=plus;$('ivMinus').textContent=minus;$('ivSharedProgress').max=Math.max(1,rows.size);$('ivSharedProgress').value=saved;$('ivTeam').textContent=saved+' de '+rows.size+' guardados · '+(rows.size-saved)+' pendientes'+(team.size?' · '+[...team].map(([n,c])=>n+': '+c).join(' | '):'');
 for(const id of ['ivSave','ivFinish','ivCancel','ivRefresh','ivNext','ivNextBottom','ivLookup'])$(id).disabled=!ready||closed||finalizing;
 $('ivFound').disabled=!ready||closed||finalizing||!foundPreview||!foundPreview.destino||foundPreview.duplicado||!$('ivFoundConfirm').checked;
}
async function api(accion,extra={}){
 const body=new URLSearchParams({csrf:cfg.csrf,accion,id:String(cfg.id),version:String(version),token,cantidades:'{}',...extra});
 const res=await fetch('inventarios_virtual.php',{method:'POST',body,credentials:'same-origin',cache:'no-store'});const data=await res.json();if(!res.ok||!data.ok)throw Error(data.error||'No se confirmó la operación.');return data;
}
function apply(data,sent=new Map()){
 version=data.version;closed=data.estado!=='EN_PROCESO';ready=true;
 if(Number(data.jornada_id)!==cfg.jornada){cfg.jornada=Number(data.jornada_id);report('El conteo fue reunido en otra jornada. Recarga cuando termines de guardar.');}
 const present=new Set(data.filas.map(f=>String(f.id)));for(const [id,r] of rows){if(!present.has(id)){if(r.dirty)report('Se retiró una ubicación. Cantidad local no guardada: '+r.input.value+' · '+r.tr.querySelector('.iv-code').textContent);r.tr.remove();rows.delete(id);if(active===id)active=null;}}
 for(const f of data.filas){const r=rows.get(String(f.id))||addRow(f);const ack=sent.get(String(f.id));
  if(ack&&r.edit===ack.edit){r.dirty=false;}
  // A revoked reservation with a new revision and empty physical count must not be replayed.
  if(!ack&&ready&&r.rev!==f.revision&&!f.mio&&f.fisico===null&&(r.mine||r.dirty)){const draft=r.input.value.trim();r.resetNotice='La captura fue reiniciada o invalidada. '+(draft?'Cantidad anterior en pantalla: '+draft+' (no guardada como nuevo conteo). ':'')+'Pulsa Tomar y vuelve a contar.';r.dirty=false;r.conflict=false;r.edit++;if(active===String(f.id))active=null;report(r.resetNotice);}
  if(f.mio)r.resetNotice=null; // Do not overwrite keystrokes made while a request was in flight.
  if(r.dirty&&r.rev!==f.revision&&(!ack||f.reverificar||Number(r.tr.dataset.stock)!==Number(f.existencia))){r.conflict=true;}
  r.base=f.fisico;r.rev=f.revision;r.mine=f.mio;r.owner=f.ocupado;r.who=f.capturado_por;r.reverify=!!f.reverificar;r.found=!!f.encontrado;r.conc=f.conciliacion;r.contado=f.contado_en;r.pendiente=f.pendiente;
  if(!r.dirty){r.input.value=f.fisico??'';r.conflict=false;}
  r.tr.dataset.stock=f.existencia;r.tr.querySelector('.iv-stock-value').textContent=Number(f.existencia).toLocaleString('en-US');
  
 }
 if(closed){report('Conteo cerrado. '+([...rows.values()].some(r=>r.dirty)?'Hay cambios locales no guardados; copia tus cantidades.':'Recarga para consultar.'));}
 update();
}
function enqueue(task){const work=queued.then(async()=>{busy=true;try{await task();}catch(e){report(e.message+' · Los cambios locales permanecen en pantalla.');if($('ivFoundStatus'))$('ivFoundStatus').textContent=e.message;}finally{busy=false;update();}});queued=work;return work;}
async function save(action='guardar'){
 if(closed)throw Error('Conteo cerrado.');const sent=new Map(),counts={};
 if(action!=='cancelar')for(const [id,r] of rows){if(!r.dirty)continue;if(r.conflict)throw Error('La cantidad de '+id+' cambió en otro dispositivo. Revisa y vuelve a tomar el producto.');if(!r.mine)throw Error('La reserva de un producto venció. Vuelve a tomarlo.');const v=value(r.input);if(v===null&&r.base!==null)throw Error('Para reiniciar una captura guardada solicita al administrador. Para corregir, escribe la cantidad real.');if(v!==null&&!valid(v))throw Error('Corrige la cantidad inválida.');counts[id]={valor:v,revision:r.rev};sent.set(id,{edit:r.edit});}
 if(action==='guardar'&&!sent.size)return;
 report(action==='actualizar'?'Actualizando existencias…':'Guardando cambios…');
 const data=await api(action,{cantidades:JSON.stringify(counts)});apply(data,sent);
 if(!closed)report('Avance compartido guardado.');if(action==='actualizar')$('ivRefreshStatus').textContent='Actualización '+data.actualizado+' · '+data.cambiados+' cambio(s), '+data.agregados+' fila(s) nueva(s), '+data.otros_conteos+' en otros conteos. Movimientos posteriores visibles en cada renglón. Reverifica los casos señalados.';
}
function schedule(){clearTimeout(timer);timer=setTimeout(()=>enqueue(()=>save()),900);}
function addRow(f){
 const tr=document.createElement('tr');tr.dataset.stock=f.existencia;
 const cell=(cls,label,content)=>{const td=document.createElement('td');td.className=cls;td.dataset.label=label;if(content!==undefined)td.textContent=content;tr.append(td);return td;};
 cell('iv-code','Código',f.codigo);cell('iv-desc','Descripción',f.descripcion);cell('iv-rack','Rack',f.rack);cell('iv-level','Nivel',f.nivel);cell('iv-zone','Zona',String(f.zona).padStart(2,'0'));
 const sys=cell('iv-system','Existencia sistema');const stock=document.createElement('span');stock.className='iv-stock-value';sys.append(stock);const msg=document.createElement('small');msg.className='iv-stock-change';msg.style.cssText='font-size:12px;color:#805000;display:block';sys.append(msg);
 const phys=cell('iv-physical','Existencia física');const input=document.createElement('input');input.className='iv-count';input.dataset.id=String(f.id);input.type='text';input.inputMode='numeric';input.enterKeyHint='next';input.maxLength=10;input.autocomplete='off';input.readOnly=true;input.placeholder='—';input.setAttribute('aria-label','Conteo de '+f.descripcion);phys.append(input);
 const nav=document.createElement('div');nav.className='iv-nav';nav.style.margin='4px 0';const btn=document.createElement('button');btn.type='button';btn.className='iv-claim';btn.style.cssText='font-size:12px;padding:7px 10px';nav.append(btn);phys.append(nav);const owner=document.createElement('small');owner.className='iv-owner';owner.style.display='block';phys.append(owner);
 const out=document.createElement('output');out.className='iv-diff';cell('iv-difference','Diferencia').append(out);
 const tbody=document.querySelector('.iv-table tbody');const before=[...tbody.rows].find(t=>Number(t.querySelector('.iv-zone').textContent)>Number(f.zona)||(Number(t.querySelector('.iv-zone').textContent)===Number(f.zona)&&t.querySelector('.iv-code').textContent.localeCompare(f.codigo,undefined,{numeric:true})>0));tbody.insertBefore(tr,before||null);
 const r={input,tr,base:null,rev:0,mine:false,owner:null,who:null,dirty:false,edit:0};rows.set(String(f.id),r);bindRow(String(f.id),r);return r;
}
const locateDialog=$('ivLocateDialog');let locateId=null,locatePreview=null,locateBusy=false,locateEpoch=0;
const locationText=k=>{const [r,n,z]=k.split(':');return `R${r}N${n}Z${String(z).padStart(2,'0')}`;};
function locateControls(){const r=rows.get(locateId),v=$('ivLocateQty').value.trim(),ok=valid(v)&&Number(v)>0;const missing=locatePreview?.origen.faltante??(r?.conc?.diferencia<0?-r.conc.diferencia:null);$('ivLocateOriginal').textContent=missing===null?'—':missing+' piezas';const extra=ok&&locatePreview?Number(v)-Number(locatePreview.destino.sistema):null;const balance=extra===null||missing===null?null:extra-missing;$('ivLocateFound').textContent=extra===null?'—':(extra>0?'+':'')+extra;$('ivLocateBalance').textContent=balance===null?'—':(balance>0?'+':'')+balance;$('ivLocateBalance').className=balance===null?'':balance===0?'iv-locate-green':'iv-locate-red';$('ivLocateSave').disabled=locateBusy||closed||!locatePreview||!!locatePreview.bloqueo||!ok||!$('ivLocateConfirm').checked;$('ivLocateCheck').disabled=locateBusy||closed||!$('ivLocateRack').value||!$('ivLocateLevel').value||!$('ivLocateZone').value;for(const id of ['ivLocateRack','ivLocateLevel','ivLocateZone','ivLocateQty','ivLocateConfirm','ivLocateClose'])$(id).disabled=locateBusy;}
function clearLocate(){locateEpoch++;locatePreview=null;$('ivLocateConfirm').checked=false;$('ivLocatePreview').replaceChildren();$('ivLocateStatus').textContent='Consulta el destino antes de registrar.';locateControls();}
function locateZones(){const rack=Number($('ivLocateRack').value),level=Number($('ivLocateLevel').value),max=[0,22,20,20,16,15,22,1,1,1];for(const opt of $('ivLocateLevel').options)opt.disabled=rack>=7&&Number(opt.value)>1;if($('ivLocateLevel').selectedOptions[0]?.disabled)$('ivLocateLevel').value='';const n=Number($('ivLocateLevel').value),min=n===3&&(rack===4||rack===5)?10:1;const z=$('ivLocateZone'),prev=z.value;z.replaceChildren(new Option('Seleccionar',''));if(rack&&n)for(let i=min;i<=max[rack];i++)z.append(new Option(String(i).padStart(2,'0'),String(i)));if([...z.options].some(o=>o.value===prev))z.value=prev;clearLocate();}
function locateArgs(){return {detalle:locateId,dest_rack:$('ivLocateRack').value,dest_nivel:$('ivLocateLevel').value,dest_zona:$('ivLocateZone').value};}
function openLocate(id){const r=rows.get(id);if(!r||r.dirty||r.reverify||!(r.conc?.diferencia<0))return;locateId=id;$('ivLocateProduct').textContent=r.tr.querySelector('.iv-desc').textContent;$('ivLocateCode').textContent=r.tr.querySelector('.iv-code').textContent;$('ivLocateOrigin').textContent='R'+r.tr.querySelector('.iv-rack').textContent+'N'+r.tr.querySelector('.iv-level').textContent+'Z'+r.tr.querySelector('.iv-zone').textContent;$('ivLocateMissing').textContent=-r.conc.diferencia;$('ivLocateRack').value='';$('ivLocateLevel').value='';$('ivLocateQty').value='';locateZones();locateDialog.showModal();}
function renderLocate(data){const root=$('ivLocatePreview');root.replaceChildren();const title=document.createElement('strong');title.textContent='Ubicaciones registradas y conteos de la jornada';root.append(title);const wrap=document.createElement('div');wrap.className='iv-locate-locations';root.append(wrap);for(const f of data.filas){const box=document.createElement('div');box.className='iv-locate-location';const t=document.createElement('strong');t.textContent=locationText(f.ubicacion);box.append(t,document.createTextNode('Sistema: '+f.sistema+' · Físico: '+(f.captura?.fisico??'Pendiente')));if(f.captura){const line=document.createElement('div');line.textContent=f.captura.ocupado?'En conteo: '+f.captura.ocupado:'Contado por: '+(f.captura.capturado_por||'—');box.append(line);}wrap.append(box);}const alert=document.createElement('p');alert.className='iv-locate-alert';alert.style.marginTop='10px';alert.textContent='Destino '+locationText(data.destino.ubicacion)+' · Sistema: '+data.destino.sistema+' piezas. '+(data.bloqueo||'Registra el total físico de esta ubicación, no una suma a una captura anterior.');root.append(alert);if(data.destino.conteo_id){const link=document.createElement('a');link.href='inventarios_virtual.php?id='+data.destino.conteo_id;link.target='_blank';link.rel='noopener';link.textContent='Consultar conteo destino #'+data.destino.conteo_id;root.append(link);} $('ivLocateMissing').textContent=data.origen.faltante;}
$('ivLocateRack').onchange=locateZones;$('ivLocateLevel').onchange=locateZones;$('ivLocateZone').onchange=clearLocate;$('ivLocateQty').oninput=()=>{$('ivLocateConfirm').checked=false;locateControls();};$('ivLocateConfirm').onchange=locateControls;
$('ivLocateClose').onclick=()=>{if(!locateBusy)locateDialog.close();};locateDialog.addEventListener('cancel',e=>{if(locateBusy)e.preventDefault();});
$('ivLocateCheck').onclick=()=>{locateBusy=true;locateControls();const epoch=++locateEpoch;enqueue(async()=>{try{await save();const data=(await api('localizar_consulta',locateArgs())).resultado;if(epoch!==locateEpoch)return;locatePreview=data;$('ivLocateConfirm').checked=false;renderLocate(data);$('ivLocateStatus').textContent=data.bloqueo||'Consulta lista. Verifica físicamente y confirma la cantidad.';}catch(e){locatePreview=null;$('ivLocateStatus').textContent=e.message;}finally{locateBusy=false;locateControls();}});};
$('ivLocateSave').onclick=()=>{if(!locatePreview||locateBusy||!$('ivLocateConfirm').checked)return;const args={...locateArgs(),cantidad:$('ivLocateQty').value.trim(),confirmado:'1',huella:locatePreview.huella};locateBusy=true;locateControls();enqueue(async()=>{try{await save();const data=(await api('localizar_guardar',args)).resultado;locatePreview=null;$('ivLocateConfirm').checked=false;$('ivLocatePreview').replaceChildren();const message=document.createElement('p');message.className='iv-locate-green';message.textContent='Mercancía registrada: '+data.cantidad+' piezas en '+locationText(data.ubicacion)+'. El conteo original se conserva.';const link=document.createElement('a');link.href='inventarios_virtual.php?id='+data.destino_conteo;link.target='_blank';link.rel='noopener';link.textContent='Abrir conteo destino #'+data.destino_conteo;$('ivLocatePreview').append(message,link);$('ivLocateStatus').textContent='Guardado correctamente. Continúa con el inventario; la conciliación general integra ambas ubicaciones.';$('ivLocateQty').value='';try{apply(await api('estado'));}catch(e){$('ivLocateStatus').textContent+=' No se pudo refrescar la pantalla; usa Actualizar.';}}catch(e){locatePreview=null;$('ivLocateConfirm').checked=false;$('ivLocateStatus').textContent=e.message+' Consulta nuevamente antes de intentar registrar.';}finally{locateBusy=false;locateControls();}});};
function addLocateButton(id,r){const btn=document.createElement('button');btn.type='button';btn.className='iv-locate-row-btn';btn.textContent='⌕ Localizar diferencia';btn.hidden=true;btn.onclick=()=>openLocate(id);r.tr.querySelector('.iv-physical').append(btn);r.locateBtn=btn;}
// Absence is a normal audited zero capture, never a stock transfer.
const absentDialog=$('ivAbsentDialog');let absentId=null,absentRevision=null,absentStock=null,absentBusy=false;
function absentControls(){ $('ivAbsentSave').disabled=absentBusy||closed||!$('ivAbsentConfirm').checked; $('ivAbsentClose').disabled=absentBusy; $('ivAbsentConfirm').disabled=absentBusy; for(const opt of absentDialog.querySelectorAll('input[type=radio]'))opt.disabled=absentBusy; }
function openAbsent(id){const r=rows.get(id);if(!ready||closed||!r||r.base!==null||r.dirty||(r.owner&&!r.mine)||Number(r.tr.dataset.stock)<=0)return;absentId=id;absentRevision=r.rev;absentStock=Number(r.tr.dataset.stock);$('ivAbsentProduct').textContent=r.tr.querySelector('.iv-desc').textContent;$('ivAbsentCode').textContent=r.tr.querySelector('.iv-code').textContent;$('ivAbsentOrigin').textContent='R'+r.tr.querySelector('.iv-rack').textContent+'N'+r.tr.querySelector('.iv-level').textContent+'Z'+r.tr.querySelector('.iv-zone').textContent;$('ivAbsentStock').textContent=absentStock.toLocaleString('en-US')+' piezas';$('ivAbsentConfirm').checked=false;absentDialog.querySelector('input[value=known]').checked=true;$('ivAbsentStatus').textContent='';absentControls();absentDialog.showModal();}
$('ivAbsentConfirm').onchange=absentControls;$('ivAbsentClose').onclick=()=>{if(!absentBusy)absentDialog.close();};absentDialog.addEventListener('cancel',e=>{if(absentBusy)e.preventDefault();});
$('ivAbsentSave').onclick=()=>{if(absentBusy||!$('ivAbsentConfirm').checked)return;const id=absentId,rev=absentRevision,stock=absentStock,known=absentDialog.querySelector('input[value=known]').checked;absentBusy=true;absentControls();enqueue(async()=>{let acquired=false,saved=false;try{
 await save();
 if(active&&active!==id&&rows.get(active)?.mine){const prev=rows.get(active);if(prev.dirty)throw Error('Termina la captura anterior.');apply(await api('liberar',{detalle:active}));active=null;}
 apply(await api('reservar',{detalle:id}));acquired=true;active=id;lastRenew=Date.now();const r=rows.get(id);
 if(closed||!r.mine||r.base!==null||r.dirty||r.rev!==rev||Number(r.tr.dataset.stock)!==stock)throw Error('El renglón cambió desde la consulta. Revisa nuevamente; no se reemplazó ninguna captura.');
 // Send only this row, using the existing server-side reservation and revision checks.
 const data=await api('guardar',{cantidades:JSON.stringify({[id]:{valor:'0',revision:rev}})});apply(data);saved=true;
 apply(await api('liberar',{detalle:id}));acquired=false;if(active===id)active=null;
 absentDialog.close();report('Ubicación verificada sin mercancía: 0 piezas guardadas.');
 if(known){if(!r.reverify&&r.conc?.diferencia<0)openLocate(id);else report('Cero guardado. Actualiza y reverifica antes de localizar la diferencia.');}
 else {apply(await api('enviar_pendiente',{detalle:id,revision:String(r.rev),motivo:'Ubicación verificada sin mercancía; pendiente de localizar'}));report('Cero guardado y enviado a pendientes.');}
 }catch(e){if(acquired){try{apply(await api('liberar',{detalle:id}));if(active===id)active=null;}catch(_) { /* reservation expires normally */ }}$('ivAbsentStatus').textContent=(saved?'El cero ya quedó guardado. ':'')+e.message+' Consulta el renglón antes de reintentar.';if(saved){$('ivAbsentConfirm').checked=false;}}finally{absentBusy=false;absentControls();}});};
function addAbsentButton(id,r){const btn=document.createElement('button');btn.type='button';btn.className='iv-absent-row-btn';btn.textContent='No se encuentra en esta ubicación';btn.hidden=true;btn.onclick=()=>openAbsent(id);r.tr.querySelector('.iv-physical').append(btn);r.absentBtn=btn;}
const resetDialog=$('ivResetDialog');let resetBusy=false,resetId=null,resetRevision=null;
function resetControls(){if(!resetDialog)return;$('ivResetSave').disabled=resetBusy||closed||!$('ivResetConfirm').checked||!$('ivResetReason').value.trim();$('ivResetClose').disabled=resetBusy;$('ivResetReason').disabled=resetBusy;$('ivResetConfirm').disabled=resetBusy;}
function openReset(id){const r=rows.get(id);if(!cfg.admin||!resetDialog||!ready||closed||!r||(r.base===null&&!r.owner&&!r.mine))return;resetId=id;resetRevision=r.rev;$('ivResetProduct').textContent=r.tr.querySelector('.iv-desc').textContent;$('ivResetCode').textContent=r.tr.querySelector('.iv-code').textContent;$('ivResetLocation').textContent='R'+r.tr.querySelector('.iv-rack').textContent+'N'+r.tr.querySelector('.iv-level').textContent+'Z'+r.tr.querySelector('.iv-zone').textContent;$('ivResetPhysical').textContent=r.base??'Sin captura guardada';$('ivResetReservation').textContent=r.owner?'Reserva activa de '+r.owner+'. Se liberará este producto; cualquier captura sin guardar deberá repetirse.':'No hay reserva activa.';$('ivResetReason').value='';$('ivResetConfirm').checked=false;$('ivResetStatus').textContent='';resetControls();resetDialog.showModal();}
if(cfg.admin&&resetDialog){$('ivResetReason').oninput=resetControls;$('ivResetConfirm').onchange=resetControls;$('ivResetClose').onclick=()=>{if(!resetBusy)resetDialog.close();};resetDialog.addEventListener('cancel',e=>{if(resetBusy)e.preventDefault();});$('ivResetSave').onclick=()=>{if(resetBusy||!$('ivResetConfirm').checked||!$('ivResetReason').value.trim())return;const id=resetId,rev=resetRevision,motivo=$('ivResetReason').value.trim();resetBusy=true;resetControls();update();enqueue(async()=>{try{const r=rows.get(id);if(!r||r.rev!==rev)throw Error('La captura cambió. Cierra y vuelve a consultar.');apply(await api('reiniciar_fila',{detalle:id,revision:String(rev),motivo}));if(active===id)active=null;resetDialog.close();report('Producto reiniciado. Pulsa Tomar para volver a contar.');}catch(e){$('ivResetStatus').textContent=e.message;try{apply(await api('estado'));}catch(_){} }finally{resetBusy=false;resetControls();}});};}
function addResetButton(id,r){if(!cfg.admin||!resetDialog)return;const btn=document.createElement('button');btn.type='button';btn.className='iv-reset-row-btn';btn.textContent='↶ Reiniciar conteo de este producto';btn.hidden=true;btn.onclick=()=>openReset(id);r.tr.querySelector('.iv-physical').append(btn);r.resetBtn=btn;}
function bindRow(id,r){
 addLocateButton(id,r);addAbsentButton(id,r);addResetButton(id,r);
 if(cfg.admin){const b=document.createElement('button');b.type='button';b.className='iv-reset-row-btn';b.textContent='Eliminar ubicación errónea';b.hidden=true;r.tr.querySelector('.iv-physical').append(b);r.deleteBtn=b;b.onclick=()=>enqueue(async()=>{const motivo=prompt('Motivo para eliminar la ubicación creada por error:');if(!motivo?.trim()||!confirm('¿Eliminar solo este renglón? La captura quedará en auditoría.'))return;await api('eliminar_ubicacion_erronea',{detalle:id,revision:String(r.rev),motivo:motivo.trim()});apply(await api('estado'));report('Ubicación errónea retirada.');});}

 const pb=document.createElement('button');pb.type='button';pb.className='iv-reset-row-btn';pb.textContent='Enviar a pendientes de localización';pb.hidden=true;r.tr.querySelector('.iv-physical').append(pb);r.pendingBtn=pb;pb.onclick=()=>enqueue(async()=>{const motivo=prompt('Motivo para enviar a pendientes:','Mercancía por localizar o verificar');if(!motivo?.trim())return;await save();apply(await api('enviar_pendiente',{detalle:id,revision:String(r.rev),motivo:motivo.trim()}));report('Producto enviado a pendientes.');});
 r.input.addEventListener('input',()=>{if(!r.mine||closed)return;r.edit++;r.dirty=true;update();report(r.conflict?'Referencia modificada. Vuelve a verificar y confirma con Guardar y liberar.':'Cambios pendientes');if(!r.conflict)schedule();});
 r.tr.querySelector('.iv-claim').onclick=()=>enqueue(async()=>{
  if(closed)return;
  if(r.mine){if(r.conflict){if(!confirm('Cambió la referencia durante tu captura. Confirma solo después de volver a contar físicamente el producto; si no, cancela y verifica.'))return;r.conflict=false;}if(r.reverify&&!r.dirty){if(!valid(r.input.value.trim())||!confirm('¿Confirmas que volviste a contar físicamente esta cantidad?'))return;r.edit++;r.dirty=true;}await save();if(r.dirty)throw Error('Hay cambios pendientes.');apply(await api('liberar',{detalle:id}));if(active===id)active=null;return;}
  if(r.conflict){if(!confirm('El producto tiene un cambio de otro usuario. ¿Conservar tu captura local para corregirlo tras verificar físicamente?'))return;r.conflict=false;}
  else if(r.base!==null&&!r.dirty&&!confirm('Este producto ya fue contado. ¿Deseas verificar y corregir la cantidad?'))return;
  // Flush and release previous row, without requiring the entire sheet to be saved.
  if(active&&active!==id){const prev=rows.get(active);if(prev.mine){await save();if(prev.dirty)throw Error('Termina la captura anterior.');apply(await api('liberar',{detalle:active}));}}
  apply(await api('reservar',{detalle:id}));active=id;lastRenew=Date.now();if(r.dirty){r.conflict=false;schedule();}r.input.focus();report('Producto reservado. Captura la cantidad y continúa.');
 });
 r.input.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();enqueue(async()=>{await takeNext();});}});
}
for(const [id,r] of rows)bindRow(id,r);
function clearPreview(){foundPreview=null;$('ivFoundConfirm').checked=false;$('ivFoundPreview').replaceChildren();update();}
function paragraph(parent,text){const p=document.createElement('p');p.textContent=text;parent.append(p);return p;}
function locationName(k){const [r,n,z]=k.split(':');return `R${r}N${n}Z${String(z).padStart(2,'0')}`;}
async function previewProduct(pid){
 clearPreview();const zone=$('ivFoundZone').value.trim();$('ivFoundStatus').textContent='Consultando ubicaciones…';
 const data=(await api('consultar_encontrado',{producto_id:String(pid),zona_real:zone})).resultado;
 if(String(foundProduct)!==String(pid)||$('ivFoundZone').value.trim()!==zone)return;
 foundPreview=data;const root=$('ivFoundPreview');paragraph(root,data.producto.codigo+' · '+data.producto.descripcion).className='iv-found-title';
 const metrics=document.createElement('div');metrics.className='iv-found-metrics';root.append(metrics);
 for(const [label,num] of [['Existencia general',data.producto.existencia_bodega],['Total en ubicaciones',data.total_ubicaciones],['Físico acumulado',data.fisico_acumulado],['Ubicaciones registradas o contadas',data.filas.length]]){const card=document.createElement('div');card.className='iv-found-metric';card.append(document.createTextNode(label));const strong=document.createElement('strong');strong.textContent=Number(num).toLocaleString('es-MX');card.append(strong);metrics.append(card);}
 if(Number(data.producto.existencia_bodega)!==Number(data.total_ubicaciones)||Number(data.sin_ubicacion)!==0)paragraph(root,'Revisar diferencia entre catálogo y ubicaciones o mercancía sin ubicación válida.').className='iv-found-alert';
 if(data.duplicado)paragraph(root,'Hay registros duplicados en la misma ronda: solicita revisión al administrador.').className='iv-found-alert';
 if(data.existente)paragraph(root,'Esta ubicación ya figura en el conteo #'+data.existente.conteo_id+'. No se añadirá otra fila.').className='iv-found-alert';
 paragraph(root,'Ubicaciones registradas y conteos de la jornada').style.fontWeight='bold';
 const wrap=document.createElement('div');wrap.className='iv-found-locations';root.append(wrap);
 for(const f of data.filas){const box=document.createElement('div');box.className='iv-found-location';wrap.append(box);const c=f.captura;const title=document.createElement('strong');title.textContent=locationName(f.ubicacion)+(f.ubicacion===data.destino?' · Ubicación elegida':'');box.append(title);paragraph(box,'Sistema: '+f.sistema+' · Físico: '+(c?.fisico??'Pendiente'));if(c){paragraph(box,'Conteo #'+c.conteo_id+' · Ronda '+c.ronda+' · '+c.estado);paragraph(box,c.ocupado?'Contando: '+c.ocupado:c.fisico!==null?'Contado por: '+(c.capturado_por||'Sin autor individual')+' · '+(c.contado_en||'Sin fecha'):'Pendiente');if(c.reverificar)paragraph(box,'Reverificación requerida').className='iv-found-alert';}}
 if(!data.filas.length)paragraph(root,'No hay ubicaciones registradas ni capturas de este producto en la jornada.');
 paragraph(root,data.destino?'Cuenta solamente las piezas presentes en '+locationName(data.destino)+'. Si otra ubicación ya fue contada y hubo traslado, verifica nuevamente esa ubicación.':'Consulta lista. Indica la zona física encontrada para habilitar el registro.').className='iv-found-alert';
 $('ivFoundStatus').textContent=data.destino?'Revisa las ubicaciones y confirma antes de agregar.':'Ubicaciones consultadas. Selecciona la zona real.';update();
}
let searchEpoch=0;
$('ivLookup').onclick=()=>enqueue(async()=>{const epoch=++searchEpoch;await save();clearPreview();foundProduct=null;const root=$('ivFoundResults');root.replaceChildren();const q=$('ivFoundCode').value.trim();if(q.length<2)throw Error('Escribe al menos dos caracteres.');$('ivFoundStatus').textContent='Buscando en catálogo…';const list=(await api('buscar_catalogo',{texto:q})).resultado;if(epoch!==searchEpoch)return;if(!list.length){paragraph(root,'No se encontró el producto en el catálogo. Informa al administrador.');$('ivFoundStatus').textContent='Sin resultados';return;}const choose=async(p,b)=>{foundProduct=p.id;for(const item of root.querySelectorAll('button'))item.setAttribute('aria-pressed',String(item===b));await save();await previewProduct(p.id);};for(const p of list){const b=document.createElement('button');b.type='button';b.textContent=p.codigo+' · '+p.descripcion;b.setAttribute('aria-pressed','false');b.onclick=()=>enqueue(()=>choose(p,b));root.append(b);}if(list.length===1)await choose(list[0],root.querySelector('button'));else $('ivFoundStatus').textContent='Selecciona el producto correcto.';});
$('ivFoundCode').addEventListener('input',()=>{searchEpoch++;foundProduct=null;clearPreview();$('ivFoundResults').replaceChildren();$('ivFoundStatus').textContent='';});
$('ivFoundCode').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();$('ivLookup').click();}});
$('ivFoundZone').addEventListener('input',()=>{clearPreview();$('ivFoundStatus').textContent='Confirma la zona para actualizar la consulta.';});
$('ivFoundZone').addEventListener('change',()=>{if(foundProduct)enqueue(()=>previewProduct(foundProduct));});
$('ivFoundConfirm').onchange=update;
$('ivFound').onclick=()=>enqueue(async()=>{await save();if(!foundPreview||!$('ivFoundConfirm').checked)throw Error('Consulta y confirma las ubicaciones primero.');const p=foundPreview;try{const data=await api('encontrado',{producto_id:String(p.producto.id),zona_real:$('ivFoundZone').value,huella:p.huella});apply(data);const r=rows.get(String(data.seleccionado));clearPreview();$('ivFoundStatus').textContent='Producto localizado en la tabla. Pulsa Tomar o Corregir para contar.';if(r){$('ivPendingOnly').checked=false;update();r.tr.scrollIntoView({block:'center',behavior:'smooth'});}}catch(e){clearPreview();throw e;}});
$('ivPendingOnly').onchange=update;
async function takeNext(){
 if(closed)return;
 try{
  await save();
  const prev=active?rows.get(active):null;
  if(prev?.mine){if(prev.dirty)throw Error('Termina la captura anterior.');if(prev.base===null||prev.reverify){prev.input.focus();throw Error('Guarda una cantidad verificada antes de pasar al siguiente producto.');}apply(await api('liberar',{detalle:active}));}
  active=null;
  const data=await api('siguiente');apply(data);active=String(data.seleccionado);lastRenew=Date.now();const r=rows.get(active);
  if(!r||!r.mine){active=null;throw Error('No se confirmó la reserva del siguiente producto. Vuelve a intentar.');}
  r.tr.scrollIntoView({block:'center',behavior:'smooth'});r.input.focus();report('Siguiente producto reservado.');
 }catch(e){try{apply(await api('estado'));}catch(_){}throw e;}
}
$('ivNext').onclick=$('ivNextBottom').onclick=()=>enqueue(takeNext);
$('ivSave').onclick=()=>enqueue(()=>save());$('ivRefresh').onclick=()=>enqueue(()=>save('actualizar'));
$('ivFinish').onclick=()=>{if(!confirm('¿Finalizar el conteo compartido? Ambos deben haber terminado.'))return;finalizing=true;update();enqueue(async()=>{try{await save('actualizar');if([...rows.values()].some(r=>r.base===null||r.reverify)||!rows.size)throw Error('Existen productos pendientes o por reverificar. Completa el conteo.');await save('finalizar');if(closed&&!Array.from(rows.values()).some(r=>r.dirty))location.reload();}finally{finalizing=false;}});};
$('ivCancel').onclick=()=>{if([...rows.values()].some(r=>r.dirty)){report('Guarda o conserva tus cambios antes de cancelar.');return;}if(confirm('¿Cancelar el conteo compartido para todos?'))enqueue(async()=>{await save('cancelar');if(closed)location.reload();});};
function poll(){if(!busy&&!finalizing&&!closed)enqueue(async()=>{const renew=!document.hidden&&Date.now()-lastRenew>=60000&&[...rows.values()].some(r=>r.mine);apply(await api(renew?'renovar':'estado'));if(renew)lastRenew=Date.now();});}
window.addEventListener('beforeunload',e=>{if([...rows.values()].some(r=>r.dirty)||(busy&&!closed)){e.preventDefault();e.returnValue='';}});
update();poll();setInterval(poll,4000);
})();
