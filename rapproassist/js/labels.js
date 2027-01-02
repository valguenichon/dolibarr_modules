import {setupReceipts} from './attachments.js?v=0231'
import {setupCategory} from './categories.js?v=0220'
document.querySelectorAll('[data-ra-piece]').forEach(select=>{
 select.value=select.dataset.initial
 const row=select.closest('tr')
 const field=row.querySelector('input[type=text]')
 const use=row.querySelector('[data-ra-use]')
 if(!field){select.title=select.selectedOptions[0].text;select.onchange=()=>select.title=select.selectedOptions[0].text;return}
 const exemption=row.querySelector('[data-exemption]')
 if(exemption){
  exemption.onclick=()=>{
   select.value='exempt'
   select.dispatchEvent(new Event('change',{bubbles:true}))
  }
  select.addEventListener('change',()=>exemption.remove(),{once:true})
 }
 const learned=row.querySelector('[data-learned]')
 if(learned){
  field.addEventListener('input',()=>learned.remove(),{once:true})
  row.querySelector('[data-pay]').addEventListener('change',()=>learned.remove(),{once:true})
 }
 const proposal=()=>select.selectedOptions[0].dataset.label
 let last=proposal()
 const refresh=()=>{
  select.title=select.selectedOptions[0].text
  use.hidden=field.value===proposal()
  use.textContent='Proposition · '+proposal()+' — Appliquer'
 }
 function apply(){
  field.value=proposal()
  field.dispatchEvent(new Event('input',{bubbles:true}))
 }
 select.addEventListener('change',()=>{
  if(field.value===last)apply()
  last=proposal()
  refresh()
 })
 field.addEventListener('input',refresh)
 use.addEventListener('click',apply)
 refresh()
})

const review=document.querySelector('#raChoices')
const statementNumber=review.elements.statementNo
const indicatorBalance=review.querySelector('.ra-balance')
const balanceButton=review.querySelector('.ra-balance-trigger')
if(balanceButton&&indicatorBalance){
 balanceButton.addEventListener('click',()=>indicatorBalance.showModal())
 indicatorBalance.querySelector('button').addEventListener('click',()=>indicatorBalance.close())
}
if(statementNumber&&indicatorBalance&&balanceButton){
 const initial=statementNumber.value
 const caption=indicatorBalance.querySelector('h3')
 const label=caption.textContent
 const state=indicatorBalance.dataset.state
 statementNumber.addEventListener('input',()=>{
  const changed=initial!==statementNumber.value
  caption.textContent=changed?'Recalcul à la simulation':label
  indicatorBalance.dataset.state=changed?'check':state
  balanceButton.dataset.state=indicatorBalance.dataset.state
  balanceButton.title=caption.textContent+' — Voir le détail des contrôles'
  balanceButton.setAttribute('aria-label',balanceButton.title)
  indicatorBalance.querySelectorAll('ul,p').forEach(item=>item.hidden=changed)
 })
}
const finished=review.dataset.finished==='1'
const publish=review.querySelector('[name=publish]'),closeMonth=review.querySelector('[name=closeMonth]')
function attachmentState(pending){
 if(!finished)return
 if(publish)publish.hidden=!pending
 if(closeMonth)closeMonth.disabled=pending
 review.querySelector('#raAttachments').textContent=pending?'Documents à joindre avant la clôture':''
}
attachmentState(publish&&!publish.hidden)
const filter=review.querySelector('#raFilter'), search=review.querySelector('#raSearch')
const entries=Array.from(review.querySelectorAll('[data-entry]'),row=>{
 const piece=row.querySelector('[data-ra-piece]'),pay=row.querySelector('[data-pay]')
 if(finished)return {row,piece}
 const cheque=row.querySelector('[data-check]')
 function mode(){
  cheque.hidden=pay.value!=='CHQ'&&!cheque.querySelector('input').value
  row.querySelector('[data-vir]').hidden=pay.value!=='VIR'
 }
 pay.addEventListener('change',mode)
 mode()
 const field=row.querySelector('input[type=text]')
 return {row,piece,action:row.querySelector('[data-action]'),field,category:setupCategory(row,field)}
})
const receipts=setupReceipts(review,entries)
const cards=review.querySelectorAll('[data-check-filter]')
for(const card of cards)card.addEventListener('click',()=>{
 filter.value=filter.value===card.dataset.checkFilter?'':card.dataset.checkFilter
 refreshReview()
})
function refreshReview(){
 const counts=new Map()
 entries.forEach(({piece},i)=>{
  for(const id of piece.value.startsWith('doc')?receipts(i):[piece.value])counts.set(id,1+(counts.get(id)||0))
 })
 let visible=0, linked=0, missingCategories=0
 const normalize=s=>s.toLowerCase().replace(/\s/g,'').replace(/,/g,'.')
 const term=normalize(search.value)
 for(const [i,{row,piece,field,category}] of entries.entries()){
  const uncategorized=!finished&&!(Number(category.value)>0)
  if(uncategorized)missingCategories++
  category?.classList.toggle('ra-unset',uncategorized)
  const v=piece.value, doc=v.startsWith('doc')
  if(doc)linked++
  const shared=receipts(i).filter(id=>counts.get(id)>1)
  row.querySelector('[data-share]').textContent=shared.length?(shared.length===1?'Pièce partagée · '+counts.get(shared[0])+' lignes':shared.length+' pièces partagées'):''
  const flags={uncategorized,pending:!v,linked:doc,exempt:v==='exempt',missing:v==='missing',repeat:row.dataset.repeat==='1',match:row.dataset.match==='1',new:row.dataset.match==='0'}
  const text=finished?row.textContent:[row.cells[0],row.cells[1],row.cells[2].querySelector('small'),row.cells[5]].map(c=>c.textContent).join(' ')+field.value+' '+piece.selectedOptions[0].text
  row.hidden=!!((filter.value&&!flags[filter.value])||!normalize(text).includes(term))
  if(!row.hidden)visible++
 }
 review.querySelector('#raCount').textContent=visible+' / '+entries.length+' lignes'+(finished?' · '+linked+' avec pièce · '+(counts.get('missing')||0)+' manquante(s) · '+(counts.get('')||0)+' à examiner':'')
 document.querySelectorAll('#raAnalyzed [data-doc]').forEach(span=>span.textContent=(counts.get(span.dataset.doc)||0)+' affectation(s)')
 const totals={uncategorized:missingCategories,missing:counts.get('missing')||0,pending:counts.get('')||0,linked,exempt:counts.get('exempt')||0}
 for(const card of cards){
  const key=card.dataset.checkFilter
  const n=totals[key]
  card.querySelector('strong').textContent=n+' / '+entries.length
  card.setAttribute('aria-pressed',String(filter.value===key))
  if(['uncategorized','missing','pending'].includes(key))card.dataset.state=n?'attention':'complete'
 }
 review.querySelectorAll('[data-all],[name=publish]').forEach(button=>button.disabled=visible!==entries.length)

}
review.querySelectorAll('[data-all]').forEach(button=>button.addEventListener('click',()=>{
 for(const {action} of entries)if(action)action.value=button.dataset.all
 scheduleSave()
}))
review.addEventListener('change',refreshReview)
search.addEventListener('input',refreshReview)
review.addEventListener('submit',event=>{
 const button=event.submitter
 if(button?.name==='closeMonth'){
  if(document.querySelector('#raImport[aria-busy=true], #raFileList li')){
   event.preventDefault()
   alert('Terminez l’import ou retirez les fichiers en attente avant de clore le relevé.')
   return
  }
  const unused=Array.from(document.querySelectorAll('#raAnalyzed [data-doc]')).filter(span=>!entries.some((e,i)=>receipts(i).includes(span.dataset.doc))).length
  const warning=unused?'\n'+unused+' fichier(s) non affecté(s) ne seront pas joints.':''
  const missing=entries.filter(e=>['','missing'].includes(e.piece.value)).length
  if(!confirm('Clore le relevé '+review.elements.statementNo.value+' ?\nLe dossier et ses fichiers temporaires non partagés seront supprimés de Rapproassist. Les écritures et les fichiers joints restent dans Dolibarr.'+warning+(missing?'\n'+missing+' ligne(s) sans justificatif ou à examiner.':'')+'\nCette clôture est définitive.'))event.preventDefault()
  else review.elements.confirmClose.value=review.elements.draft.value
  return
 }
 if(button?.name==='publish'){
  if(entries.some(({row})=>row.hidden)||!confirm('Copier les documents disponibles, y compris le PDF original s’il est enregistré, sur le relevé bancaire '+review.elements.statementNo.value+' ? Les documents seront accessibles aux utilisateurs autorisés dans Dolibarr.'))event.preventDefault()
  return
 }

})
refreshReview()

// Serialize edits so each snapshot uses the version returned by the previous save.
const indicator=review.querySelector('#raSave'), retry=review.querySelector('#raRetry')
let dirty=false, saving=null, timer
function scheduleSave(){
 dirty=true
 retry.hidden=true
 indicator.dataset.state='pending'
 indicator.textContent='Enregistrement en cours…'
 clearTimeout(timer)
 timer=setTimeout(flushDraft,450)
}
async function drain(){
 while(dirty){
  dirty=false
  const body=new FormData(review)
  body.set('autosave','1')
  body.set('saveDraft','1')
  const controller=new AbortController()
  const timeout=setTimeout(()=>controller.abort(),20000)
  try{
   const response=await fetch('index.php',{method:'POST',body,signal:controller.signal,redirect:'error'})
   const result=await response.json()
   if(result.token)document.querySelectorAll('#raChoices, #raImport, #raDraftActions form').forEach(form=>form.elements.token.value=result.token)
   if(result.error||!response.ok||!result.nonce||!result.batchKey){
    indicator.textContent='Échec de l’enregistrement · '+(result.error||'Réponse invalide')
    return false
   }
   attachmentState(result.pending)
   review.elements.batchKey.value=result.batchKey
   document.querySelectorAll('#raChoices [name=nonce], #raDraftActions [name=nonce]').forEach(field=>field.value=result.nonce)
  }catch{
   indicator.textContent='Échec de l’enregistrement · Vérifiez votre connexion et votre session.'
   return false
  }finally{clearTimeout(timeout)}
 }
 return true
}
function flushDraft(){
 clearTimeout(timer)
 if(saving)return saving
 if(!dirty)return Promise.resolve(true)
 retry.hidden=true
 indicator.dataset.state='pending'
 indicator.textContent='Enregistrement en cours…'
 saving=drain().then(ok=>{
  saving=null
  if(!ok){
   dirty=true
   indicator.dataset.state='error'
   retry.hidden=false
  }else{
   indicator.dataset.state='saved'
   indicator.textContent=finished?'Relevé terminé':'✓ Brouillon enregistré à '+new Date().toLocaleTimeString('fr-FR',{hour:'2-digit',minute:'2-digit'})
  }
  return ok
 })
 return saving
}
review.flushDraft=flushDraft
review.hasPendingChanges=()=>dirty||!!saving
retry.addEventListener('click',flushDraft)
for(const type of ['input','change'])review.addEventListener(type,event=>{
 const field=event.target
 if(field.name && field.name!=='verified' && (type==='input'?field.tagName==='INPUT':field.tagName==='SELECT'))scheduleSave()
})
// One save for all matching categories after the form has been initialized.
if(review.querySelector('[data-auto-category],[data-learned]'))scheduleSave()
window.addEventListener('beforeunload',event=>{
 if(dirty||saving){event.preventDefault();event.returnValue=true}
})
document.addEventListener('visibilitychange',()=>{
 if(document.hidden&&dirty&&retry.hidden)flushDraft()
})
// Wait for pending edits before opening another month or confirming a separate action.
for(const form of document.querySelectorAll('#raMenu, #raDraftActions form, #raChoices')){
 form.addEventListener('submit',async event=>{
  if(form===review&&!event.submitter){event.preventDefault();flushDraft();return}
  if(!dirty&&!saving)return
  event.preventDefault()
  event.stopImmediatePropagation()
  if(await flushDraft()){if(!event.submitter?.disabled&&!event.submitter?.hidden)form.requestSubmit(event.submitter||undefined)}
  else indicator.scrollIntoView({block:'center'})
 },true)
}
document.querySelector('#raMenu a')?.addEventListener('click',async event=>{
 if(!dirty&&!saving)return
 event.preventDefault()
 const href=event.currentTarget.href
 if(await flushDraft())location.assign(href)
 else indicator.scrollIntoView({block:'center'})
})
review.addEventListener('keydown',event=>{
 if(event.key==='Enter'&&event.target.matches('input:not([type=checkbox])')){
  event.preventDefault()
  flushDraft()
 }
})
// Reload the stored month instead of resubmitting the original file upload.
const monthUrl=new URL(location.href)
if(monthUrl.searchParams.get('draft')!==review.elements.draft.value){
 monthUrl.searchParams.set('draft',review.elements.draft.value)
 history.replaceState(history.state,'',monthUrl)
}

document.querySelector('#raPreview')?.addEventListener('click',async event=>{
 const button=event.currentTarget
 if(document.querySelector('#raSimulation')||document.querySelector('#raImport[aria-busy=true]'))return
 button.disabled=true
 try{
  const {preview}=await import('./simulation.js?v=0242')
  await preview(review,entries,filter,search,refreshReview)
 }catch{alert('Simulation indisponible. Rechargez le brouillon enregistré.')}
 finally{button.disabled=false}
})

// Only an explicit click may change a draft. Invalidate stale proposals on editing.
for(const button of review.querySelectorAll('[data-history]')){
 const row=button.closest('tr')
 const fields={label:row.querySelector('input[type=text]'),category:row.querySelector('[data-category]'),mode:row.querySelector('[data-pay]')}
 const proposal=JSON.parse(button.dataset.history)
 const titles=JSON.parse(button.dataset.titles)
 const dismiss=()=>button.hidden=true
 function discard(key){
  delete proposal[key]
  delete titles[key]
  button.dataset.history=JSON.stringify(proposal)
  if(!Object.keys(proposal).length)dismiss()
  else button.textContent='Historique · '+Object.values(titles).join(' · ')+' — Appliquer'
 }
 for(const key of Object.keys(proposal))fields[key].addEventListener(key==='label'?'input':'change',()=>discard(key))
 row.querySelector('[data-ra-piece]').addEventListener('change',()=>discard('label'))
 button.addEventListener('click',()=>{
  if(button.hidden)return
  dismiss()
  for(const [key,value] of Object.entries(proposal)){
   fields[key].value=value
   fields[key].dispatchEvent(new Event(key==='label'?'input':'change',{bubbles:true}))
  }
 })
}
