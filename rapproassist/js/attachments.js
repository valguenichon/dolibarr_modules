// Additional choices travel in one form field to avoid increasing max_input_vars per row.
export function setupReceipts(form,entries){
 const hidden=form.elements.additional
 const extra=JSON.parse(hidden.value)
 const input=form.elements.draft
 const dialog=document.createElement('dialog')
 dialog.className='ra-receipts'
 document.body.append(dialog)
 const make=(tag,text,parent)=>{
  const el=document.createElement(tag)
  if(text!==undefined)el.textContent=text
  parent.append(el)
  return el
 }
 const button=(parent,text,title,action)=>{
  const b=make('button',text,parent)
  b.type='button'; b.title=title; b.setAttribute('aria-label',title)
  b.onclick=action
  return b
 }
 let objectUrl,request
 function clear(){
  request?.abort()
  if(objectUrl)URL.revokeObjectURL(objectUrl)
  objectUrl=null
  dialog.replaceChildren()
 }
 dialog.onclose=()=>{if(!dialog.open)clear()}
 function open(title){
  clear()
  const head=make('div',undefined,dialog)
  head.className='ra-dialog-head'
  make('strong',title,head)
  button(head,'×','Fermer',()=>dialog.close())
  if(!dialog.open)dialog.showModal()
 }
 async function preview(id,name,back){
  open(name)
  if(back)button(dialog,'← Retour','Retour aux justificatifs',back)
  const status=make('p','Ouverture…',dialog)
  const controller=request=new AbortController()
  try{
   if(!await form.flushDraft()||controller.signal.aborted)throw Error()
   const response=await fetch('index.php?draft='+encodeURIComponent(input.value)+'&receipt='+(id==='statement'?id:id.slice(3)),{
    headers:{'X-RA-Draft':form.elements.nonce.value},signal:controller.signal,cache:'no-store',redirect:'error'
   })
   const mime=response.headers.get('Content-Type')?.split(';')[0]
   if(!response.ok||!['application/pdf','image/jpeg','image/png'].includes(mime))throw Error()
   const blob=await response.blob()
   if(controller.signal.aborted)return
   objectUrl=URL.createObjectURL(blob)
   status.remove()
   const view=make(mime==='application/pdf'?'iframe':'img',undefined,dialog)
   view.title=name;view.src=objectUrl
   const link=make('a','Télécharger',dialog)
   link.href=objectUrl;link.download=name
  }catch{if(!controller.signal.aborted)status.textContent='Aperçu indisponible. Vérifiez la sauvegarde et la présence du fichier.'}
 }
 for(const trigger of document.querySelectorAll('#raAnalyzed [data-preview]')){
  trigger.onclick=()=>preview(trigger.dataset.preview,trigger.closest('li').querySelector('span').firstChild.textContent)
 }
 const docs=new Map(Array.from(entries[0]?.piece.options||[]).filter(o=>o.value.startsWith('doc')).map(o=>[o.value,o.text]))
 const ids=i=>[entries[i].piece.value,...(extra[i]||[])].filter(v=>v.startsWith('doc'))
 function lineMap(){
  const map=new Map()
  entries.forEach((entry,i)=>ids(i).forEach(id=>{
   if(!map.has(id))map.set(id,[])
   map.get(id).push(i+1)
  }))
  return map
 }
 function update(i){
  const {row,piece}=entries[i]
  const list=ids(i)
  row.querySelector('[data-view]').hidden=!list.length
  const action=piece.querySelector('[data-multiple]')
  if(action)action.textContent=list.length>1?'Gérer les '+list.length+' pièces…':'Gérer les pièces…'
  row.querySelector('[data-view]').textContent=list.length>1?'Voir · '+list.length:'Voir'
  const selected=new Set(extra[i]||[])
  for(const opt of piece.options)opt.disabled=selected.has(opt.value)
  hidden.value=JSON.stringify(extra)
 }
 function manage(i){
  const {piece}=entries[i]
  const usage=lineMap()
  const lines=id=>usage.get(id)||[]
  open('Justificatifs · ligne '+(i+1))
  const list=ids(i)
  const change=values=>{
   if(values.length>1)extra[i]=values.slice(1)
   else delete extra[i]
   piece.value=values[0]||'missing'
   update(i)
   piece.dispatchEvent(new Event('change',{bubbles:true}))
   manage(i)
  }
  for(const id of list){
   const line=make('div',undefined,dialog)
   line.className='ra-file-row'
   const block=make('div',undefined,line)
   make('strong',docs.get(id),block)
   make('small',(list[0]===id?'Principale · ':'')+'Ligne(s) '+lines(id).join(', '),block)
   button(line,'Voir','Prévisualiser '+docs.get(id),()=>preview(id,docs.get(id),()=>manage(i)))
   button(line,'Retirer','Retirer de cette ligne',()=>change(list.filter(v=>v!==id)))
  }
  if(list.length<docs.size){
   const bar=make('div',undefined,dialog)
   bar.className='ra-file-row'
   const select=make('select',undefined,bar)
   select.setAttribute('aria-label','Justificatif à ajouter')
   select.add(new Option('Choisir une pièce…',''))
   for(const [id,name] of docs)if(!list.includes(id)){
    const used=lines(id)
    select.add(new Option(name+(used.length?' · ligne(s) '+used.join(', '):''),id))
   }
   button(bar,'Voir','Prévisualiser avant ajout',()=>{if(select.value)preview(select.value,docs.get(select.value),()=>manage(i))})
   button(bar,'Ajouter','Ajouter à la ligne',()=>{if(select.value)change([...list,select.value])})
  }
  make('small','Importez les nouveaux fichiers dans la zone de dépôt. Retirer une affectation conserve les fichiers déjà joints dans Dolibarr.',dialog)
 }
 entries.forEach(({piece,row},i)=>{
  const bar=make('div',undefined,piece.parentElement)
  bar.className='ra-doc-tools'
  button(bar,'Voir','Prévisualiser la pièce principale',()=>preview(piece.value,docs.get(piece.value))).dataset.view=''
  if(docs.size>1){
   const action=new Option('Gérer les pièces…','manage')
   action.dataset.multiple=''
   piece.add(action,piece.options[3])
  }
  let last=piece.value
  piece.addEventListener('change',event=>{
   if(piece.value==='manage'){
    event.stopImmediatePropagation()
    piece.value=last
    manage(i)
    return
   }
   if(!piece.value.startsWith('doc')&&extra[i]?.length){
    if(!confirm('Retirer toutes les affectations de cette ligne ?'))piece.value=last
    else delete extra[i]
   }
   last=piece.value
   update(i)
  },true)
  update(i)
 })
 return ids
}
