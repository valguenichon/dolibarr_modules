import {getDocument} from './pdf.min.js'
const isPDF=f=>/\.pdf$/i.test(f.name)
const isExport=f=>/\.(csv|ofx)$/i.test(f.name)
export async function looksBank(file){
 if(isExport(file))return true
 if(!isPDF(file))return false
 const normalize=s=>s.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase()
 let task
 try{
  task=getDocument({data:await file.arrayBuffer(),isEvalSupported:false})
  const pdf=await task.promise
  // Check independent clues across pages, without relying on filename or coordinates.
  const chunks=[]
  for(const n of new Set([1,Math.min(2,pdf.numPages),pdf.numPages])){
   const page=await pdf.getPage(n)
   const items=(await page.getTextContent()).items
   chunks.push(items.map(i=>i.str).join(' '))
  }
  const text=normalize(chunks.join(' ')).replace(/\s+/g,' ')
  const title=/\breleve (?:bancaire|de (?:votre |mon )?(?:compte|ccp)|du (?:compte|ccp))\b|\b(?:bank|account) statement\b/.test(text)
  const opening=/\b(?:ancien solde|solde (?:initial|precedent|anterieur|d.ouverture|de depart)|opening balance|previous balance)\b/.test(text)
  const closing=/\b(?:nouveau solde|solde (?:final|de cloture|de fin)|closing balance|ending balance)\b/.test(text)
  const columns=/\bdebits?\b/.test(text)&&/\bcredits?\b/.test(text)
  const balance=/\b(?:solde|balance)\b/.test(text)
  const dates=/\b(?:\d{1,2}[/.-]\d{1,2}|20\d\d-\d\d-\d\d)\b/.test(text)
  const money=/\d[.,]\d{2}\b/.test(text)
  return money&&((opening&&closing)||(columns&&balance)||(title&&dates&&(balance||columns)))
 }catch{return false}
 finally{if(task)await task.destroy().catch(()=>{})}
}

export function setupFiles(form,input,submit,status,append,busy,reset,setManual){
 const drop=form.querySelector('#raDrop'), picker=form.querySelector('#pieces')
 const list=form.querySelector('#raFileList'), message=form.querySelector('#raFileError')
 const hint=form.querySelector('#raStatementName'),account=form.elements.account
 const files=[], bank=new Set(), sources=new WeakMap()
 const origin=file=>sources.get(file)||'Local'
 const known=new Set(JSON.parse(form.dataset.hashes||'[]'))
 const limits=JSON.parse(form.dataset.limits||'null')
 const hashes=new WeakMap()
 let paused=false
 async function digest(file){
  if(!globalThis.crypto?.subtle)return null
  const bytes=await crypto.subtle.digest('SHA-256',await file.arrayBuffer())
  return Array.from(new Uint8Array(bytes),b=>b.toString(16).padStart(2,'0')).join('')
 }
 function capacity(batch=files,fields=null){
  if(!limits)return ''
  if(append&&Number(form.querySelector('#raTotal')?.dataset.count||0)+batch.length-Number(!!form.querySelector('#raOriginal')&&batch.some(f=>origin(f)!=='Drive'&&f.name===form.querySelector('#raOriginal').dataset.name))>500)return 'Limite de 500 justificatifs par relevé.'
  if(batch.some(f=>f.size>limits.file))return 'Un fichier dépasse la limite de '+(limits.file/1048576).toFixed(1)+' Mio.'
  if(batch.length>limits.count)return 'Limite de '+limits.count+' fichiers par envoi, relevé compris. Fractionnez le lot.'
  let bytes=batch.reduce((n,f)=>n+f.size,65536)
  if(fields)for(const [key,value] of fields)if(typeof value==='string')bytes+=new Blob([key,value]).size+180
  if(limits.post&&bytes>limits.post)return 'Envoi trop volumineux. Limite de '+(limits.post/1048576).toFixed(1)+' Mio, formulaire compris. Fractionnez le lot.'
  return ''
 }
 let selected=null, explicit=false, pending=0, queue=Promise.resolve()
 function receipts(){return files.filter(f=>f!==selected&&!isExport(f))}
 function unresolved(){return files.some(f=>f!==selected&&isExport(f))}
 // Wait for the full import, including queued drops and ZIP extraction.
 let launchTimer, additions=false
 function scheduleAnalysis(){
  clearTimeout(launchTimer)
  if(paused||form.dataset.local||capacity()||submit.disabled||!receipts().length)return
  launchTimer=setTimeout(()=>{
   if(submit.disabled||busy()||pending||!receipts().length)return
   if(!append&&(!selected||unresolved()))return
   if(!append&&!form.querySelector('#raMonth').hidden&&!form.elements.month.value)return
   if(paused)return
   form.requestSubmit(submit)
  },400)
 }
 form.addEventListener('submit',()=>clearTimeout(launchTimer))
 form.elements.month.addEventListener('change',scheduleAnalysis)
 function confirmStatement(file){
  explicit=true
  // Only the designated statement is withheld from the PDF receipts.
  for(const candidate of bank)if(isPDF(candidate))bank.delete(candidate)
  bank.add(file)
  choose(file)
 }
 function update(){
  form.querySelector('#raWhy').textContent=busy()||pending?'':!account.value?(account.options?.length?'Sélectionnez le compte bancaire.':'Aucun compte disponible.'):''
  submit.disabled=paused||busy()||pending>0||!account.value||(append?!files.length:!selected||unresolved())
 }
 function choose(file){
  if(selected===file)return
  selected=file
  const transfer=new DataTransfer()
  if(file)transfer.items.add(file)
  input.files=transfer.files
  reset()
  setManual(!!file&&isExport(file))
 }
 function auto(){
  if(!append&&!explicit)choose(bank.size===1?[...bank][0]:null)
 }
 function render(){
  list.replaceChildren()
  list.classList.toggle('ra-many',!append&&files.length>5)
  const total=form.querySelector('#raTotal')
  total.textContent=append?total.dataset.count+' justificatif'+(total.dataset.count==='1'?' analysé':'s analysés')+' · '+files.length+' à analyser':files.length?'('+files.length+')':''
  hint.textContent=append?'':
   selected&&unresolved()?'Retirez les autres exports CSV ou OFX avant l’analyse.':
   selected?'1 relevé · '+receipts().length+' justificatif'+(receipts().length>1?'s':''):
   bank.size>1?'Plusieurs relevés possibles. Choisissez-en un.':
   files.some(isPDF)?'Désignez le PDF du relevé ou ajoutez-le.':'En attente du relevé bancaire'
  for(const file of files){
   const item=document.createElement('li'),name=document.createElement('span')
   const current=selected===file
   if(current)item.className='ra-selected'
   name.textContent=(current?(explicit?'Relevé choisi · ':'Relevé détecté · '):bank.has(file)?'Relevé possible · ':'')+file.name
   const badge=document.createElement('i')
   badge.textContent=origin(file)
   badge.className='ra-source ra-'+origin(file)
   item.append(name,badge)
   function action(text,fn){
    const button=document.createElement('button')
    button.type='button'
    button.textContent=text
    button.setAttribute('aria-label',text+' '+file.name)
    button.onclick=()=>{if(!paused&&!busy()&&!pending){fn();render();scheduleAnalysis()}}
    item.append(button)
    return button
   }
   if(!append&&!current&&origin(file)!=='Drive'&&(isPDF(file)||isExport(file))){
    const pick=action('Choisir comme relevé',()=>confirmStatement(file))
    pick.dataset.choose=''
    pick.title='Choisir comme relevé'
    if(isPDF(file)&&bank.has(file))action('Utiliser comme justificatif',()=>{bank.delete(file);auto()})
   }
   const remove=action('Retirer',()=>{
    files.splice(files.indexOf(file),1)
    bank.delete(file)
    if(current)explicit=false
    auto()
    message.textContent=''
   })
   remove.textContent='×';remove.title='Retirer'
   if(append){
    const tag=document.createElement('i')
    tag.textContent='À analyser'
    item.append(tag)
   }
   list.append(item)
  }
  update()
 }
 function add(source,from="Local"){
  if(busy()||(paused&&from!=='Drive'))return
  const incoming=Array.from(source)
  if(!incoming.length)return
  clearTimeout(launchTimer)
  pending++;update()
  return queue=queue.then(async()=>{
   const notes=[]
   const seen=new Set([...known,...files.map(f=>hashes.get(f)).filter(Boolean)])
   const staged=[]
   let duplicates=0
   async function include(file,kind=from){
    const allowed=/\.(pdf|jpe?g|png)$/i.test(file.name)||(!append&&isExport(file))
    if(!allowed||!file.size||file.size>(isExport(file)?2000000:25000000)){notes.push(file.name+' · format ou taille non accepté');return}
    const hash=await digest(file)
    if(hash){
     hashes.set(file,hash)
     if(seen.has(hash)){
      const previous=files.find(f=>hashes.get(f)===hash)
      // A local statement must remain selectable if its twin arrived via Drive first.
      if(previous&&origin(previous)==='Drive'&&kind!=='Drive'&&!append){
       files.splice(files.indexOf(previous),1)
      }else{duplicates++;return}
     }
     seen.add(hash)
    }
    if(files.length+staged.length>=(append?500:501)){notes.push('Limite de fichiers atteinte');return}
    sources.set(file,kind)
    if(!append&&kind!=='Drive'){
     status.textContent='Identification · '+file.name
     if(isExport(file)||(!explicit&&await looksBank(file)))bank.add(file)
    }
    if(kind==='Drive')staged.push(file)
    else{files.push(file);additions=true}
   }
   for(const file of incoming){
    if(!/\.zip$/i.test(file.name)){await include(file);continue}
    try{
     status.textContent='Ouverture de '+file.name+'…'
     const {unpack}=await import('./archives.js?v=092')
     const archive=await unpack(file,500-receipts().length,(name,n)=>status.textContent='Extraction · '+n+' · '+name)
     for(const doc of archive.files)await include(doc,"ZIP")
     if(archive.skipped)notes.push(file.name+' · '+archive.skipped+' fichier(s) ignoré(s)')
    }catch(error){
     notes.push(file.name+' · '+(/^(ZIP |Plus de |Trop de |Aucun )/.test(error.message)?error.message:'Archive illisible ou non compatible. Vérifiez le ZIP.'))
    }
   }
   if(from==='Drive'){
    const combined=[...files,...staged]
    const problem=(!append&&!selected&&combined.length>=limits.count?'Réservez une place pour le relevé. Sélectionnez moins de justificatifs.':capacity(combined))
    if(problem||notes.length)throw Error(problem||notes.join(' • '))
    files.push(...staged)
   }
   if(duplicates)notes.push(duplicates+' doublon(s) ignoré(s)')
   const issue=capacity()
   if(issue)notes.push(issue)
   message.textContent=notes.join(' • ')
   return staged.length>0
  }).catch(err=>{message.textContent=from==='Drive'?err.message:'Ajout incomplet. Vérifiez la liste.';return false}).finally(()=>{
   pending--;status.textContent='';auto();render()
   if(!pending&&additions){additions=false;scheduleAnalysis()}
  })
 }
 picker.onchange=()=>{add(picker.files);picker.value=''}
 drop.ondragover=e=>{e.preventDefault();if(!busy())drop.classList.add('over')}
 drop.ondragleave=()=>drop.classList.remove('over')
 drop.ondrop=e=>{e.preventDefault();drop.classList.remove('over');add(e.dataTransfer.files)}
 account.addEventListener('change',update)
 render()
 function stopTimer(){clearTimeout(launchTimer)}
 function pause(){stopTimer();paused=true;picker.disabled=true;update()}
 function resume(added){paused=false;picker.disabled=false;update();if(added)scheduleAnalysis()}
 return {digest,seen:()=>new Set([...known,...files.map(f=>hashes.get(f)).filter(Boolean)]),update,receipts,origin,capacity,pause,resume,stopTimer,addDrive:docs=>add(docs,'Drive'),ready:()=>!paused&&!busy()&&!pending}
}
