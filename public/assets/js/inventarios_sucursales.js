'use strict';
(() => {
 const all=document.getElementById('sucSelectAll');if(all)all.addEventListener('change',()=>document.querySelectorAll('.suc-select').forEach(x=>x.checked=all.checked));
 const dialog=document.getElementById('sucMasterDialog'),term=document.getElementById('sucMasterTerm'),results=document.getElementById('sucMasterResults');
 const decision=document.getElementById('sucDecisionDialog'),reason=document.getElementById('sucDecisionReason'),qty=document.getElementById('sucDecisionQty'),qtyLabel=document.getElementById('sucDecisionQtyLabel');let target=null,action='',chosen=null,request=0;
 function ask(form,kind,product=null){target=form;action=kind;chosen=product;const d=form.dataset;document.getElementById('sucDecisionTitle').textContent=({vincular:'Confirmar coincidencia',exclusivo:'Conservar producto de sucursal',excluir:'Descartar del inventario',mantener:'Corregir existencia'})[kind];document.getElementById('sucDecisionProduct').textContent=`${d.code} · ${d.description}`;let hint='',mot='';
 if(kind==='vincular'){hint=`Producto maestro seleccionado: ${product.codigo} · ${product.descripcion}. Confirma que sea la misma presentación.`;mot='Identidad y presentación comprobadas contra catálogo maestro.';}
 if(kind==='exclusivo'){hint='Se conserva la existencia de WinCaja y no se crea un producto en Hidalgo.';mot='Producto comprobado como propio del catálogo de sucursal.';}
 if(kind==='excluir'){hint='Se excluye del conteo sin borrar la fila original. '+(d.ref!==''&&Number(d.ref)>0?'ATENCIÓN: tiene '+d.ref+' piezas de referencia. Justifica por qué se excluyen.':'Confirma que no corresponde al alcance del inventario.');mot=d.ref==='0'?'Artículo sin existencia, comprobado fuera del alcance.':'';}
 if(kind==='mantener'){hint='Verifica la cantidad en WinCaja. Una existencia vacía no significa cero. Esta acción no resuelve una identidad pendiente.';mot='';}
 document.getElementById('sucDecisionHint').textContent=hint;reason.value=mot;const show=kind==='mantener'||(kind!=='excluir'&&d.ref==='');qtyLabel.hidden=!show;qty.disabled=!show;qty.required=show;qty.value=kind==='mantener'?d.ref:'';decision.showModal();if(show)qty.focus();else reason.focus();}
 async function search(){const seq=++request;results.textContent='Consultando...';try{const u=new URL('inventarios_sucursales.php',location.href);u.searchParams.set('maestro',term.value);const res=await fetch(u,{credentials:'same-origin',cache:'no-store'});if(!res.ok)throw Error();const rows=await res.json();if(seq!==request)return;results.replaceChildren();if(!rows.length){results.textContent='No se encontraron coincidencias. Prueba otra descripción o conserva como exclusivo si corresponde.';return;}for(const p of rows){const item=document.createElement('div');item.className='suc-master-choice';const label=document.createElement('span');label.textContent=`${p.codigo} · ${p.descripcion} (${p.codigo_barras??''})`;const b=document.createElement('button');b.type='button';b.className='suc-btn';b.textContent='Coincide';b.addEventListener('click',()=>{const form=target;dialog.close();ask(form,'vincular',p);});item.append(label,b);results.append(item);}}catch(e){if(seq===request)results.textContent='No se pudo consultar el catálogo.';}}
 document.addEventListener('click',e=>{const b=e.target.closest('.suc-quick button[data-action]');if(!b||busy)return;const form=b.closest('form');if(b.dataset.action==='vincular'){target=form;term.value=form.dataset.code;results.replaceChildren();dialog.showModal();term.focus();if(term.value.length>=2)search();}else ask(form,b.dataset.action);});
 document.getElementById('sucMasterClose')?.addEventListener('click',()=>{request++;dialog.close();});
 document.getElementById('sucMasterSearch')?.addEventListener('submit',e=>{e.preventDefault();search();});
 document.getElementById('sucDecisionCancel')?.addEventListener('click',()=>decision.close());
 document.getElementById('sucDecisionForm')?.addEventListener('submit',e=>{e.preventDefault();if(!target)return;target.elements.identidad.value=action;target.elements.producto_id.value=chosen?.id??'';target.elements.referencia.value=qty.disabled?'':qty.value;target.elements.motivo.value=reason.value.trim();if(target.elements.motivo.value.length<8){reason.setCustomValidity('Escribe al menos 8 caracteres.');reason.reportValidity();return;}const form=target;const position=window.scrollY;decision.close();window.scrollTo(0,position);save(form,false,position);});

 let busy=false;
 let toastTimer;function feedback(message,error=false){const el=document.getElementById('sucFeedback');if(el){el.textContent=message;el.className=error?'suc-warning':'suc-ok';}let toast=document.getElementById('sucToast');if(!toast){toast=document.createElement('div');toast.id='sucToast';toast.setAttribute('role','status');Object.assign(toast.style,{position:'fixed',bottom:'18px',right:'18px',maxWidth:'min(420px,90vw)',padding:'12px 18px',borderRadius:'8px',zIndex:'9999',boxShadow:'0 3px 15px #0003',color:'#fff'});document.body.append(toast);}toast.style.background=error?'#9c2525':'#176b43';toast.textContent=message;toast.hidden=false;clearTimeout(toastTimer);if(message!=='Guardando...')toastTimer=setTimeout(()=>{toast.hidden=true;},5000);}
 function sync(doc,rowId,bulk){
   const old=document.getElementById('sucRows'),fresh=doc.getElementById('sucRows');
   if(!old||!fresh)throw Error('No se recibió la tabla de conciliación.');
   if(bulk){old.replaceChildren(...Array.from(fresh.children));}
   else{
     const wanted=new Set(Array.from(fresh.children,r=>r.id));
     for(const r of Array.from(old.children))if(!wanted.has(r.id))r.remove();
     for(const r of Array.from(fresh.children)){
       const existing=document.getElementById(r.id);
       if(!existing)old.append(r);else if(r.id===rowId)existing.replaceWith(r);
     }
     const changed=document.getElementById(rowId);if(changed){changed.style.outline='2px solid #16834e';setTimeout(()=>{changed.style.outline='';},1800);}
   }
   for(const id of ['sucValidation','sucRecordCount','sucPagination','sucQuickFilters']){const a=document.getElementById(id),b=doc.getElementById(id);if(a&&b)a.replaceWith(b);}
   const a=document.getElementById('sucApproval'),b=doc.getElementById('sucApproval');if(a&&b){a.querySelector('button').disabled=b.querySelector('button').disabled;const w=a.querySelector('#sucApprovalWarning'),nw=b.querySelector('#sucApprovalWarning');if(w&&!nw)w.remove();else if(!w&&nw)a.querySelector('form').before(nw);}
   const h=document.getElementById('sucHistory'),nh=doc.getElementById('sucHistory');if(h&&nh){const opened=h.querySelector('details')?.open;h.replaceWith(nh);if(opened)nh.querySelector('details').open=true;}
   if(all)all.checked=false;
 }
 async function save(form,bulk,position=window.scrollY){
   if(busy)return;busy=true;const rowId=form.closest('tr')?.id;const body=new FormData(form);const buttons=Array.from(document.querySelectorAll('.suc-quick button,.suc-ajax-bulk button'));buttons.forEach(b=>b.disabled=true);feedback('Guardando...');
   try{const response=await fetch(location.href,{method:'POST',body,credentials:'same-origin',headers:{'X-Suc-Ajax':'1'}});const doc=new DOMParser().parseFromString(await response.text(),'text/html');if(response.headers.get('X-Suc-Saved')!=='1'){throw Error(doc.querySelector('.suc-warning[role="alert"]')?.textContent||'No se pudo guardar. Comprueba la sesión y vuelve a intentar.');}
     if(!doc.getElementById('sucRows'))throw Error('La operación se guardó, pero no se pudo actualizar la vista. Actualiza manualmente antes de repetirla.');
     sync(doc,rowId,bulk);feedback(doc.getElementById('sucFeedback')?.textContent.trim()||'Cambios guardados correctamente.');
   }catch(e){feedback(e.message||'Error de conexión. Comprueba el estado antes de repetir la operación.',true);const el=document.getElementById('sucFeedback');if(rowId){const row=document.getElementById(rowId);if(row){const msg=document.createElement('small');msg.className='suc-block suc-red';msg.textContent=e.message;row.lastElementChild.append(msg);}}}finally{buttons.forEach(b=>b.disabled=false);busy=false;window.scrollTo(0,position);}
 }
 document.addEventListener('submit',e=>{if(e.target.matches('.suc-ajax-bulk,.suc-quick')){e.preventDefault();save(e.target,!e.target.matches('.suc-quick'));}});
 reason?.addEventListener('input',()=>reason.setCustomValidity(''));
 document.addEventListener('keydown',e=>{if(e.ctrlKey&&e.key.toLowerCase()==='b'&&document.getElementById('sucQuery')){e.preventDefault();document.getElementById('sucQuery').focus();document.getElementById('sucQuery').select();}});
})();
