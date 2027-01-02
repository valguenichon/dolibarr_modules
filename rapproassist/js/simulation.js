function node(parent,tag,text='',cls=''){
 const e=document.createElement(tag)
 e.textContent=text
 if(cls)e.className=cls
 parent.append(e)
 return e
}
function action(parent,text,handler){
 const b=node(parent,'button',text)
 b.type='button'
 b.onclick=handler
 return b
}
export async function preview(form,entries,filter,search,refresh){
 const modal=node(document.body,'dialog')
 modal.id='raSimulation'
 modal.setAttribute('aria-labelledby','raSimulationTitle')
 const head=node(modal,'header')
 node(head,'h2','Simulation de la validation bancaire').id='raSimulationTitle'
 action(head,'Fermer ×',()=>modal.close())
 const body=node(modal,'section','Vérification du brouillon et des écritures Dolibarr…')
 modal.onclose=()=>modal.remove()
 modal.showModal()
 const controller=new AbortController()
 const timeout=setTimeout(()=>controller.abort(),45000)
 try{
  if(!await form.flushDraft()){
   body.textContent='Sauvegarde incomplète. Fermez cet aperçu et vérifiez le brouillon.'
   return
  }
  if(!modal.open)return
  const data=new FormData(form)
  data.delete('verified')
  data.set('simulate','1')
  const response=await fetch('index.php',{method:'POST',body:data,signal:controller.signal,redirect:'error'})
  const result=await response.json()
  if(result.token)document.querySelectorAll('#raChoices, #raImport, #raDraftActions form').forEach(f=>f.elements.token.value=result.token)
  if(!modal.open)return
  if(result.error){body.textContent=result.error;return}
  if(!response.ok||!result.preview)throw Error()
  const p=result.preview
  body.replaceChildren()
  node(body,'h3',p.account+' · '+p.month+' · Relevé '+(p.number||'à nommer'))
  node(body,'p','Aucune écriture créée ou rapprochée. Aucun fichier copié.')
  const blocked=p.issues.length||p.invalid
  const box=node(body,'div','',blocked||p.continuity?.ack?'ra-warn':'ra-good')
  node(box,'strong',blocked?'Validation bloquée'+(p.invalid?' · '+p.invalid+(p.invalid===1?' ligne à corriger':' lignes à corriger'):''):p.continuity?.ack?'Le rapprochement de ce mois reste possible après confirmation de l’écart.':'Contrôles bloquants de la simulation réussis')
  for(const reason of p.issues)node(box,'div',reason)
  if(p.continuity){
   const report=node(body,'details','','ra-balance')
   report.dataset.state=p.continuity.state
   report.open=p.continuity.ack
   node(report,'summary',p.continuity.title)
   const list=node(report,'ul')
   for(const line of p.continuity.lines)node(list,'li',line)
  }
  const stats=node(body,'div','','ra-stats')
  for(const [caption,value] of [['Créations prévues',p.create],['Rapprochements prévus',p.match],['Déjà rapprochées',p.done],['Variation liée aux créations',p.delta]]){
   const item=node(stats,'div',caption)
   node(item,'strong',value)
  }
  if(blocked)node(body,'small','Ces chiffres décrivent les décisions demandées, y compris les lignes à corriger.')
  node(body,'p','Nouvelles écritures · Débits '+p.debit+' · Crédits '+p.credit)
  if(p.balances){
   const [start,debit,credit,end]=p.balances
   node(body,'p','Relevé bancaire · '+start+' − '+debit+' + '+credit+' = '+end)
  }
  for(const note of p.notes)node(body,'p',note,'ra-warn')
  if(p.original){
   const states={ready:'À joindre après rapprochement',present:'Déjà joint',absent:'Relevé original manquant · Déposez le PDF dans la zone de dépôt',unavailable:'Indisponible',conflict:'Conflit de nom'}
   node(body,'h3','Relevé PDF original')
   node(body,'div',[p.original.name,states[p.original.state]].filter(Boolean).join(' · '),p.original.state==='absent'?'ra-warn':'')
  }
  node(body,'h3','Justificatifs · '+p.docs.length+' fichier'+(p.docs.length===1?'':'s')+' distinct'+(p.docs.length===1?'':'s'))
  node(body,'div',p.missing+' pièce(s) manquante(s) · '+p.pending+' à examiner · '+p.exempt+' non requise(s)',p.missing||p.pending?'ra-warn':'')
  if(p.docs.length){
   const present=p.docs.filter(d=>d.present).length
   const available=p.docs.filter(d=>d.ok&&!d.present).length
   node(body,'p',present+' déjà sur le relevé · '+available+' à joindre après rapprochement')
   node(body,'p','Après validation et rapprochement intégral, les pièces sélectionnées seront jointes automatiquement. Une pièce partagée ne sera copiée qu’une fois.')

   const files=node(body,'details')
   node(files,'summary','Voir les fichiers sélectionnés')
   for(const d of p.docs)node(files,'div',d.name+' · ligne(s) '+d.rows.join(', ')+(d.present?' · Déjà joint':d.ok?' · À joindre':' · Fichier à vérifier'),d.ok?'':'ra-warn')
  }
  if(p.docs.length||p.original)for(const issue of p.attachments)node(body,'p',issue,'ra-warn')
  node(body,'h3','Détail des '+p.lines.length+' opérations')
  const table=node(body,'table')
  const titles=node(node(table,'thead'),'tr')
  for(const name of ['Date et montant','Libellé et mode','Catégorie et pièce','Décision et contrôles'])node(titles,'th',name)
  const tbody=node(table,'tbody')
  p.lines.forEach((l,i)=>{
   const row=node(tbody,'tr','',l.errors.length?'ra-issue':'')
   const date=node(row,'td',l.date+' · L'+(i+1))
   node(date,'strong',l.amount)
   node(node(row,'td',l.label),'small',l.mode)
   node(node(row,'td',l.category||'Sans catégorie'),'small',l.piece)
   const result=node(row,'td',l.action)
   if(l.errors.length){
    node(result,'div',l.errors.join(' · '),'ra-reason')
    action(result,'Corriger la ligne '+(i+1),()=>{
     modal.close()
     filter.value=search.value=''
     refresh()
     const entry=entries[i]
     entry.row.scrollIntoView({block:'center'})
     const target=entry.category.value==='0'?entry.category:!entry.action?.value?entry.action:!entry.row.querySelector('[data-pay]').value?entry.row.querySelector('[data-pay]'):entry.field
     ;(target||entry.field).focus({preventScroll:true})
    })
   }
  })
  if(p.ticket)confirmation(modal,body,p,data,result.token)
  action(body,'Retour au brouillon',()=>modal.close())
 }catch{
  body.textContent='Simulation interrompue. Vérifiez la connexion et la session Dolibarr, puis réessayez.'
 }finally{clearTimeout(timeout)}
}

function confirmation(modal,body,p,data,token){
 const panel=node(body,'div','','ra-confirm')
 node(panel,'strong','Validation réelle dans Dolibarr')
 let gap
 if(p.continuity?.ack){
  const warning=node(panel,'label','','ra-gap-confirm')
  gap=node(warning,'input')
  gap.type='checkbox'
  gap.autocomplete='off'
  warning.append(' J’ai vérifié les écarts de solde signalés et je souhaite poursuivre sans correction automatique.')
 }
 const choice=node(panel,'label')
 const check=node(choice,'input')
 check.type='checkbox'
 check.autocomplete='off'
 const full=p.match+p.done===p.lines.length
 const items=[]
 if(p.original?.state==='ready')items.push('du PDF original')
 if(p.docs.some(d=>!d.present))items.push('des justificatifs sélectionnés')
 const files=full&&items.length?' et la copie '+items.join(' et '):''
 choice.append(' Je confirme le compte '+p.account+', la période '+p.month+', les montants, les catégories et l’absence de doublons. J’autorise '+p.create+' création(s), '+p.match+' rapprochement(s) sur le relevé '+p.number+files+'.')
 if(!full)node(panel,'small','Le mois restera en attente jusqu’au rapprochement complet.')
 if(p.missing||p.pending)node(panel,'small','Certaines pièces manquent ou restent à examiner. Elles ne seront pas jointes.')
 let sent=false
 const send=action(panel,'Valider définitivement en banque',async()=>{
  if(sent||!check.checked||(gap&&!gap.checked))return
  if(gap)data.set('acceptGap','yes')
  sent=true
  modal.oncancel=e=>e.preventDefault()
  const close=modal.querySelector('header button')
  close.disabled=true
  const title=modal.querySelector('h2')
  title.textContent='Validation bancaire'
  body.replaceChildren()
  node(body,'p','Validation en cours… Gardez cette fenêtre ouverte.')
  data.delete('simulate')
  data.set('token',token)
  data.set('confirmBank','yes')
  data.set('ticket',p.ticket)
  const reopen=()=>{
   const url=new URL('index.php',location.href)
   url.searchParams.set('draft',data.get('draft'))
   location.replace(url.href)
  }
  try{
   const response=await fetch('index.php',{method:'POST',body:data,redirect:'error'})
   const result=await response.json()
   body.replaceChildren()
   if(result.error)node(body,'p',result.error,'ra-warn')
   else{
    const r=result.receipt
    node(body,'h3',p.account+' · '+p.month+' · '+p.number)
    node(body,'p','Validation enregistrée · '+r.created+' création(s) · '+r.matched+' rapprochement(s)','ra-good')
    node(body,'p','Écritures Dolibarr · '+r.ids.map(n=>'#'+n).join(', '))
    node(body,'p',r.complete?'Relevé terminé':'Rapprochement incomplet · mois en attente')
    if(r.original)node(body,'p','Relevé PDF original joint · '+p.original.name)
    if(r.files)node(body,'p',r.files+' justificatif(s) présent(s) sur le relevé.')
    for(const warning of r.warnings)node(body,'p',warning,'ra-warn')
   }
  }catch{
   body.replaceChildren()
   node(body,'p','Résultat inconnu. Vérifiez le relevé dans Dolibarr avant toute nouvelle validation.','ra-warn')
  }
  close.disabled=false
  close.onclick=reopen
  modal.oncancel=e=>{e.preventDefault();reopen()}
  action(body,'Ouvrir le relevé actualisé',reopen)
 })
 send.disabled=true
 const ready=()=>{send.disabled=!check.checked||!!(gap&&!gap.checked)}
 check.onchange=ready
 if(gap)gap.onchange=ready
}
