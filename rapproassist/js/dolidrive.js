import {prepare} from './progressive.js?v=0202'
// The connector owns the dialog, authentication and download. Only File objects enter the queue.
export function setupConnector(form,selection,status){
 const source=form.querySelector('#raSource')
 if(!source?.children.length)return
 const review=document.querySelector('#raChoices')
 let batch=null,receiving=false
 let active=false, replay=false, returning=false
 function sync(token){
  if(token)document.querySelectorAll('#raImport,#raChoices,#raDraftActions form').forEach(f=>f.elements.token.value=token)
 }
 function release(added=false){
  batch?.finish(null)
  batch=null
  receiving=false
  active=false
  if(review)review.inert=false
  form.removeAttribute('aria-busy')
  selection.resume(added)
 }
 function lock(){
  if(active||document.querySelector('#raSimulation'))return false
  if(!selection.ready()){
   status.textContent='Attendez la fin du traitement avant de sélectionner des fichiers.'
   return false
  }
  active=true
  receiving=true
  selection.pause()
  form.setAttribute('aria-busy','true')
  if(review)review.inert=true
  return true
 }
 async function reserve(){
  if(!lock())return false
  try{
   if(!review||await review.flushDraft?.())return true
  }catch{}
  status.textContent='Vérifiez la sauvegarde du relevé.'
  release()
  return false
 }
 function bind(){
  const button=source.querySelector('[data-ddc-v1]')
  if(!button)return
  // Dolibarr themes can force white lettering on .butAction.
  button.classList.remove('butAction')
  if(!button.textContent.trim()||button.textContent.trim()==='DdcFromDrive'){
   button.textContent='Importer depuis Google Drive'
  }
  const emitsOpen=!!button.closest('[data-ra-open-event]')
  if(emitsOpen){
   // The connector checks defaultPrevented synchronously. A veto produces no result.
   button.addEventListener('dolidriveconnect:open',event=>{
    if(event.defaultPrevented||event.detail?.version!==1||(!replay&&!lock())){
     event.preventDefault()
     return
    }
    const context=button.closest('[data-ra-progressive]')?prepare(selection,status,JSON.parse(form.dataset.limits)):null
    batch=context
    queueMicrotask(()=>{if(event.defaultPrevented&&batch===context)release()})
   })
   button.addEventListener('dolidriveconnect:file',({detail})=>{
    if(receiving&&detail?.version===1)batch?.receive(detail)
   })
  }
  // Keep the original user click for 0.8 unless pending edits must first be saved.
  // 0.7 has no open event, so reserve the queue before handing off its click.
  button.addEventListener('click',async e=>{
   if(replay||emitsOpen&&(!review||review.hasPendingChanges?.()===false))return
   e.stopImmediatePropagation()
   e.preventDefault()
   if(!await reserve())return
   if(button.disabled||!button.isConnected){release();return}
   replay=true
   try{button.click()}finally{replay=false}
  },true)
  button.addEventListener('dolidriveconnect:result',async({detail})=>{
   if(!active||!receiving)return
   receiving=false
   let added=false
   try{
    sync(form.elements.token.value)
    if(detail?.version!==1)throw Error('Version du sélecteur incompatible.')
    if(detail.status==='cancel'){status.textContent='';return}
    if(detail.status!=='ok'){
     status.textContent=detail.error||'Sélection indisponible.'
     retry()
     return
    }
    const files=detail.files
    if(!Array.isArray(files)||!files.length||!files.every(f=>f instanceof File&&/\.(pdf|jpg|jpeg|png)$/i.test(f.name)&&f.size))throw Error('Lot de justificatifs invalide.')
    added=await selection.addDrive(files)
    if(added&&batch){
     const retained=new Set(selection.receipts())
     batch.finish(files.filter(file=>retained.has(file)))
    }
   }catch(e){status.textContent=e.message}
   finally{release(added)}
  })
 }
 function retry(){
  if(source.querySelector('[data-refresh]'))return
  const b=document.createElement('button')
  b.type='button';b.dataset.refresh='';b.textContent='Actualiser la connexion'
  b.onclick=refresh
  source.append(b)
 }
 // Obtain a new session-bound button without reloading the form or losing selected files.
 async function refresh(){
  if(!await reserve())return
  try{
   const res=await fetch('index.php?refreshSource=1',{headers:{'X-RA-Refresh':'1'},cache:'no-store',redirect:'error'})
   const data=await res.json()
   sync(data.token)
   const template=document.createElement('template')
   template.innerHTML=data.html
   const script=template.content.querySelector('script[type=module]')
   const url=script&&new URL(script.getAttribute('src'),location.href)
   script?.remove()
   source.replaceChildren(template.content)
   if(url){
    if(url.origin!==location.origin||!url.pathname.endsWith('/dolidriveconnect/js/api.js'))throw Error()
    url.searchParams.set('ra',Date.now())
    await import(url.href)
    bind()
   }
   status.textContent=''
  }catch{
   status.textContent='Connexion indisponible. Vérifiez votre session. Vos fichiers restent sélectionnés.'
   retry()
  }finally{release()}
 }
 source.addEventListener('click',e=>{
  if(e.target.closest('.ra-connect')){
   selection.stopTimer()
   returning=true
   retry()
  }
 })
 window.addEventListener('focus',()=>{if(returning){returning=false;refresh()}})
 bind()
}
