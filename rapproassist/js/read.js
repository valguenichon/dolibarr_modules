import {read,cents} from './statement.js?v=0202'
const form=document.querySelector('#raImport'), input=form.elements.statement
const status=form.querySelector('output'), append=form.dataset.append==='1'
// Display work measured within each stage. The server does not expose a percentage.
const panel=document.createElement('div')
panel.hidden=true
panel.style.cssText='max-width:680px;margin:14px 0;padding:14px 16px;border:1px solid #b7d6d3;border-radius:8px;background:#f1faf8;color:#16403d;overflow-wrap:anywhere'
const stageName=document.createElement('strong')
stageName.setAttribute('role','status')
const elapsed=document.createElement('span')
elapsed.style.cssText='float:right;font-variant-numeric:tabular-nums;margin-left:12px'
const bar=document.createElement('progress')
bar.style.cssText='display:block;width:100%;height:14px;accent-color:#087668;margin:8px 0'
const detail=document.createElement('div')
panel.append(elapsed,stageName,bar,detail)
form.append(panel,status)
status.setAttribute('role','status')
let busy=false,timer,started,lockedFields=[]
const submitButton=form.querySelector('button[type=submit]')||form.querySelector('button')
import {setupFiles,looksBank} from './files.js?v=0200'
const selection=setupFiles(form,input,submitButton,status,append,()=>busy,reset,setManual)
const buttonText=submitButton.textContent
import {setupConnector} from './dolidrive.js?v=0202'
setupConnector(form,selection,status)
function stage(title,info,fraction){
 if(!busy)return
 stageName.textContent=title
 detail.textContent=info
 bar.setAttribute('aria-label',title)
 if(fraction==null)bar.removeAttribute('value')
 else bar.value=Math.max(0,Math.min(1,fraction))
}
function finish(){
 clearInterval(timer)
 busy=false
 panel.hidden=true
 submitButton.textContent=buttonText
 lockedFields.forEach(f=>f.disabled=false)
 form.removeAttribute('aria-busy')
 selection.update()
}
window.addEventListener('pageshow',event=>{if(event.persisted)finish()})
const preview=document.createElement('section')
if(form.dataset.local)form.after(preview)
const report=document.createElement('pre')
report.style.cssText='white-space:pre-wrap;line-height:1.55;font:14px/1.6 monospace'
status.after(report)
const manual=document.createElement('div')
report.after(manual)
function reset(){
 preview.replaceChildren()
 manual.replaceChildren()
 report.textContent=status.textContent=form.elements.pdfdata.value=''
}
function missingBalance(field,title){
 let box=manual.querySelector('#'+field)
 if(!box){
  const label=document.createElement('label')
  label.textContent=title+' sur le PDF (€) '
  box=document.createElement('input')
  box.id=field; box.placeholder='Ex. 123,45'
  label.append(box)
  manual.append(label,document.createElement('br'))
 }
 return box.value.trim()?cents(box.value.trim().replace(/−/g,'-')):undefined
}
form.addEventListener('submit',async e=>{
 e.preventDefault()
 if(busy||submitButton.disabled)return
 const problem=selection.capacity()
 if(problem){status.textContent=problem;return}
 const pieces=form.querySelector('#pieces')
 const legacy=form.querySelector('#raOriginal')
 const incoming=selection.receipts()
 const local=incoming.filter(f=>selection.origin(f)!=='Drive')
 const match=legacy?local.filter(f=>f.name===legacy.dataset.name&&/\.pdf$/i.test(f.name)):[]
 if(legacy&&!match.length){
  busy=true
  try{
   for(const f of local)if(await looksBank(f))match.push(f)
  }finally{busy=false;selection.update()}
 }
 if(match.length>1){status.textContent='Plusieurs relevés possibles. Gardez uniquement le bon PDF.';return}
 const selected=append?match[0]:input.files[0]
 const hasPdf=/\.pdf$/i.test(selected?.name||'')
 if(!append&&!selected){
  status.textContent='Sélectionnez un relevé avant de lancer l’analyse.'
  return
 }
 if(!append&&!hasPdf&&!form.elements.month.value){
  status.textContent='Choisissez le mois de l’export.'
  return
 }
 const files=incoming.filter(f=>f!==selected)
 if(append&&!selected&&!files.length){
  status.textContent='Ajoutez au moins un justificatif.'
  return
 }
 const maxFiles=Number(form.dataset.maxFiles)-(selected?1:0)
 if(files.length>maxFiles){
  status.textContent='Limite PHP de '+maxFiles+' pièces pour cet envoi. Retirez les fichiers en trop puis ajoutez-les au relevé en plusieurs fois.'
  return
 }
 const steps=Number(hasPdf)+Number(files.length>0)+Number(!form.dataset.local)
 const step=(n,text)=>'Étape '+n+' sur '+steps+' · '+text
 preview.replaceChildren()
 lockedFields=[input,form.elements.month,submitButton,pieces,form.elements.account,...form.querySelectorAll('#raFileList button')].filter(Boolean)
 lockedFields.forEach(f=>f.disabled=true)
 busy=true
 form.setAttribute('aria-busy','true')
 submitButton.textContent='Analyse en cours…'
 status.textContent=report.textContent=''
 started=performance.now()
 elapsed.textContent='0 s'
 timer=setInterval(()=>{elapsed.textContent=Math.floor((performance.now()-started)/1000)+' s'},1000)
 panel.hidden=false
 stage(step(1,hasPdf?'Relevé bancaire':files.length?'Justificatifs':'Dolibarr'),'Préparation de l’analyse…')
 let sending=false
 try{
  const result=hasPdf?await read(selected,legacy?.dataset.month||form.elements.month.value,{
   missingBalance:legacy?key=>Number(key==='raOpening'?legacy.dataset.opening:legacy.dataset.closing):missingBalance,diagnostic:t=>report.textContent=t,
   progress:(page,total)=>stage(step(1,'Relevé bancaire'),page>total?'Contrôle des soldes et des totaux':'Lecture de la page '+page+' sur '+total,(page-1)/total)
  }):null
  if(form.dataset.local){
   showStatement(result)
   status.textContent='Soldes concordants · '+result.operations.length+' opération(s). Vérifiez les lignes sur le relevé.'
   return
  }
  if(pieces){
   const onDocument=(done,total,page,pages,phase,part)=>{
    const title=step(hasPdf?2:1,'Justificatif '+(done+1)+' sur '+total)
    stage(title,files[done].name+' · page '+page+' sur '+pages+' · '+phase,(done+(page-1+part)/pages)/total)
   }
   if(files.length)onDocument(0,files.length,1,1,'Chargement du lecteur',0)
   const docs=files.length?await (await import('./progressive.js?v=0202')).documents(files,onDocument):[]
   form.elements.docdata.value=JSON.stringify(docs)
   form.elements.account.disabled=false
  }
  form.elements.month.disabled=false
  form.elements.pdfdata.value=''
  if(result){
  form.elements.month.value=result.month
  form.elements.pdfdata.value=statementData(result)
  }
  input.disabled=append&&!selected
  if(append&&selected){
   const pdf=new DataTransfer()
   pdf.items.add(selected)
   input.files=pdf.files
  }
  if(!append){
   let filename=form.querySelector('[name=statementFile]')
   if(!filename){
    filename=document.createElement('input')
    filename.type='hidden';filename.name='statementFile';form.append(filename)
   }
   filename.value=selected.name
  }

  form.elements.sources.value=JSON.stringify(files.map(selection.origin))
  const transfer=new DataTransfer()
  files.forEach(file=>transfer.items.add(file))
  pieces.files=transfer.files
  pieces.name='receipts[]'
  pieces.disabled=!files.length
  if(append){
   const review=document.getElementById('raChoices')
   if(!review)throw Error('Rouvrez le relevé pour ajouter les pièces.')
   review.inert=true
   if(!review.flushDraft || !await review.flushDraft())throw Error('Vérifiez la sauvegarde du brouillon avant de continuer.')
   form.querySelectorAll('[data-copy]').forEach(node=>node.remove())
   for(const [name,value] of new FormData(review)){
    if(['draft','token','verified'].includes(name))continue
    const copy=document.createElement('input')
    copy.type='hidden';copy.name=name;copy.value=value;copy.dataset.copy='1'
    form.append(copy)
   }
  }
  const tooLarge=selection.capacity(undefined,new FormData(form))
  if(tooLarge)throw Error(tooLarge)
  stage(step(steps,'Dolibarr'),'Envoi de l’analyse et recherche des écritures du compte…')
  await new Promise(resolve=>setTimeout(resolve,30))
  HTMLFormElement.prototype.submit.call(form)
  sending=true
 }catch(err){
  status.textContent='Lecture impossible. '+err.message
  if(err.code==='MONTH'&&monthBox)monthBox.hidden=false

 }finally{
  if(!sending){
   const review=document.getElementById('raChoices')
   if(review)review.inert=false
   finish()
  }
 }
})
const monthBox=form.querySelector('#raMonth')
function setManual(show){
 if(!monthBox)return
 monthBox.hidden=!show
 form.elements.month.value=''
}
form.elements.month.onchange=reset
function showStatement(result){
 const money=v=>(v/100).toLocaleString('fr-FR',{style:'currency',currency:'EUR'})
 function node(parent,tag,text){
  const element=document.createElement(tag)
  if(text!==undefined)element.textContent=text
  parent.append(element)
  return element
 }
 const {operations,checks,opening,closing,month,accountSuffix,reference,warnings}=result
 node(preview,'h2',[month,reference&&'Relevé n° '+reference,accountSuffix&&'Compte •••• '+accountSuffix].filter(Boolean).join(' · '))
 const strip=node(preview,'div')
 strip.className='cards'
 for(const [title,amount] of [['Solde initial',opening],['Variation',closing-opening],['Solde final',closing]]){
  const card=node(strip,'div')
  node(card,'small',title)
  node(card,'strong',money(amount))
 }
 function table(head){
  const wrap=node(preview,'div')
  wrap.className='wrap'
  const t=node(wrap,'table')
  const h=node(node(t,'thead'),'tr')
  head.forEach(label=>node(h,'th',label))
  return node(t,'tbody')
 }
 const summary=table(['Sens','Lignes','Calculé','Lu sur le PDF','Contrôle'])
 for(const check of checks){
  const row=node(summary,'tr')
  const known=check.printed!==null
  for(const v of [check.side,check.count,money(check.computed),known?money(check.printed):'Non identifié',known?'Concordant':check.inferred?'Zéro déduit des soldes':'À vérifier'])node(row,'td',v)
 }
 if(warnings.length)node(preview,'aside',warnings.join(' · ')+'. Vérifiez les lignes et les totaux sur le relevé original.')
 const filter=node(preview,'select')
 filter.setAttribute('aria-label','Filtrer les opérations')
 for(const name of ['Toutes les opérations','Débits','Crédits'])node(filter,'option',name)
 const body=table(['Page','Date','Libellé extrait','Débit','Crédit','Sens identifié par'])
 function display(){
  body.replaceChildren()
  for(const op of operations){
   const debit=op.amountCents<0
   if(filter.selectedIndex&&filter.selectedIndex!==(debit?1:2))continue
   const row=node(body,'tr')
   for(const v of [op.page,op.date.split('-').reverse().join('/'),op.label,debit?money(-op.amountCents):'',debit?'':money(op.amountCents),op.source])node(row,'td',v)
  }
 }
 filter.onchange=display
 display()
 const clear=node(preview,'button','Effacer les résultats')
 clear.onclick=()=>{form.reset();reset()}
}

function statementData({operations,opening,closing,totals,unclear,supplied,reference,statementDate}){
 const rows=operations.map(o=>[o.date,o.label,o.amountCents])
 return JSON.stringify({rows,opening,closing,totals,unclear,supplied,reference,statementDate})
}

// Review only unused PDFs. The server checks every operation and both balances
// before changing the role of an existing file under the draft lock.
const original=form.querySelector('#raOriginal')
if(original)window.addEventListener('DOMContentLoaded',recoverOriginal,{once:true})
async function recoverOriginal(){
 const candidates=Object.entries(JSON.parse(original.dataset.candidates))
 if(!candidates.length||!selection.ready()||selection.receipts().length)return
 const review=document.getElementById('raChoices')
 if(!review?.flushDraft)return
 const expected=original.dataset.name
 candidates.sort((a,b)=>Number(b[1]===expected)-Number(a[1]===expected))
 busy=true
 review.inert=form.inert=true
 original.textContent='Vérification du relevé…'
 try{
  if(!await review.flushDraft())throw Error('Sauvegarde du brouillon à vérifier.')
  for(const [hash,name] of candidates){
   const res=await fetch('index.php?candidatePdf=1&draft='+encodeURIComponent(review.elements.draft.value),{
    headers:{'X-RA-Draft':review.elements.nonce.value,'X-RA-File':hash},redirect:'error',cache:'no-store'
   })
   if(!res.ok||!res.headers.get('content-type')?.startsWith('application/octet-stream'))continue
   const file=new File([await res.blob()],name,{type:'application/pdf'})
   if(name!==expected&&!await looksBank(file))continue
   let result
   try{
    result=await read(file,original.dataset.month,{
     missingBalance:key=>Number(key==='raOpening'?original.dataset.opening:original.dataset.closing)
    })
   }catch{continue}
   const body=new FormData()
   for(const key of ['token','nonce','draft'])body.set(key,review.elements[key].value)
   body.set('storedHash',hash)
   body.set('restorePdf','1')
   body.set('pdfdata',statementData(result))
   const response=await fetch('index.php',{method:'POST',body,redirect:'error'})
   const data=await response.json()
   if(data.token)document.querySelectorAll('#raChoices, #raImport, #raDraftActions form').forEach(f=>f.elements.token.value=data.token)
   if(data.mismatch)continue
   if(!data.restored)throw Error(data.error||'PDF non enregistré.')
   location.replace('index.php?draft='+encodeURIComponent(body.get('draft')))
   return
  }
  original.textContent='Relevé original manquant'
 }catch(e){
  original.textContent='Vérification du relevé impossible. '+e.message
 }
 review.inert=form.inert=false
 busy=false
 selection.update()
}
