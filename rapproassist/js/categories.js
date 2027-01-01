// Propose only a single unambiguous category from this entity's bank categories.
const normalize=text=>text.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,' ').trim()
const rules=[
 [/\b(loyers?|bail|location (?:de |du |d un )?(?:box|local|bureau|entrepot)|charges locatives)\b/, /\b(loyers?|locations? (?:de |des )?(?:box|locaux|local|bureaux?)|charges locatives|locations? immobilieres?)\b/],
 [/\b(telephone|telephonie|telecoms?|internet|orange(?: sa)?|sfr|free mobile|freebox|bouygues telecom|sosh|fibre)\b/, /\b(telephone|telephonie|telecoms?|telecommunications?|internet)\b/],
 [/\b(carburants?|gazole|diesel|essence|station service)\b/, /\b(carburants?|essence)\b/],
 [/\b(repas|restaurants?|restauration|dejeuner|subway|traiteur)\b/, /\b(repas|restaurants?|restauration)\b/],
 [/\b(frais km|kilometriques?|indemnites km|frais de deplacement|peages?)\b/, /\b(kilometriques?|deplacements?|frais km)\b/],
 [/\b(frais bancaires|agios|tenue de compte|commission bancaire)\b/, /\b(bancaires?|agios)\b/],
 [/\b(assurances?|assureur)\b/, /\bassurances?\b/],
 [/\b(imprimerie|impressions?|photocopies?|flyers?|affiches?)\b/, /\b(imprimerie|impressions?|photocopies?)\b/],
 [/\b(adhesions?|cotisations?)\b/, /\b(cotisations?|adhesions?)\b/],
 [/\b(dons?|mecenat)\b/, /\b(dons?|mecenat)\b/],
 [/\b(fournitures?|papeterie|petit equipement)\b/, /\b(fournitures?|petit equipement)\b/],
 [/\bfrais de representation\b/, /\brepresentation\b/],
 [/\blocation (?:de |du |d un )?(?:materiel|camion|vehicule|utilitaire|mobilier)\b/, /\blocation (?:de |du )?(?:materiel|vehicules?|utilitaires?)\b/],
 [/\b(jeux? videos?|consoles? de jeux?|manettes?|playstation|nintendo switch)\b/, /\bjeux? videos?\b/],
 [/\bprestations?\b/, /\bprestations?\b/],
 [/\brevenus? divers\b/, /\brevenus? divers\b/],
 [/\b(frais de reception|cocktail|vin d honneur|buffet)\b/, /\breceptions?\b/],
 [/\bregul(?:arisations?)? (?:des? |sur )?exercices? anterieurs?\b/, /\bexercices? anterieurs?\b/],
 [/\bsubventions?\b/, /\bsubventions?\b/]
]
export function setupCategory(row,field){
 const select=row.querySelector('[data-category]'),button=row.querySelector('[data-suggest]')
 const options=Array.from(select.options).slice(1).map(o=>({id:o.value,label:o.text,name:normalize(o.text)}))
 const history=row.querySelector('[data-history]')
 function suggest(initial=false){
  button.hidden=true
  if(select.value!=='0')return
  const label=normalize(field.value)
  if(!label)return
  const matches=rules.filter(([pattern])=>pattern.test(label))
  const candidates=options.filter(({name})=>matches.some(([,pattern])=>pattern.test(name))||
   (name.length>=4&&(' '+label+' ').includes(' '+name+' ')))
  const candidate=candidates.length===1?candidates[0]:null
  if(initial && history){
   const proposal=JSON.parse(history.dataset.history)
   const recurring=row.dataset.recurring==='1'&&!candidates.length&&select.dataset.cleared!=='1'
   if(proposal.category&&(recurring||(row.dataset.recurring==='1'&&String(proposal.category)===candidate?.id))){
    if(select.dataset.cleared!=='1'){
     select.value=String(proposal.category)
     select.dataset.autoCategory='1'
    }
    // Preserve independent suggestions for the wording or payment mode.
    delete proposal.category
    const titles=JSON.parse(history.dataset.titles)
    delete titles.category
    if(!Object.keys(proposal).length)history.remove()
    else{
     history.dataset.history=JSON.stringify(proposal)
     history.textContent='Historique · '+Object.values(titles).join(' · ')+' — Appliquer'
    }
    if(select.value!=='0')return
   }
  }
  if(!candidate)return
  if(history?.isConnected&&!history.hidden&&String(JSON.parse(history.dataset.history).category)===candidate.id)return
  button.textContent='Proposition · '+candidate.label
  button.title='Appliquer cette catégorie'
  button.onclick=()=>{
   select.value=candidate.id
   select.dispatchEvent(new Event('change',{bubbles:true}))
  }
  button.hidden=false
 }
 field.addEventListener('input',()=>suggest())
 select.addEventListener('change',()=>{
  // Keep a deliberate reset even when it happens before the first autosave.
  if(select.value==='0'&&!row.querySelector('[data-reset-category]')){
   const reset=document.createElement('input')
   reset.type='hidden'
   reset.name=select.name.replace('category[','clearedCategory[')
   reset.dataset.resetCategory='1'
   reset.value='1'
   select.after(reset)
  }
  suggest()
 })
 suggest(true)
 return select
}
