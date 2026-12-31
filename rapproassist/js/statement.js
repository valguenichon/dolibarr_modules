import {period} from './period.js?v=080'
import {getDocument,GlobalWorkerOptions} from './pdf.min.js'
GlobalWorkerOptions.workerSrc=new URL('./pdf.worker.min.js',import.meta.url).href
function fail(msg){throw Error(msg)}
export function cents(s){
 const v=s.replace(/[\s€]/g,'').replace(',','.')
 if(!/^[+-]?\d{1,11}\.\d\d$/.test(v))fail('Montant illisible')
 return Math.round(Number(v)*100)
}
function align(lines,scale){
 // Merge only isolated monetary fragments and a nearby balance or total caption.
 for(const row of lines){
  const label=row.items.map(i=>i.s).join(' ')
  if(!/\b(?:solde|total|totaux)\b/i.test(label)||/\d[,.]\d{2}\b/.test(label))continue
  const nearby=lines.filter(other=>other!==row&&Math.abs(other.y-row.y)<=scale*.72&&
   other.items.length&&other.items.every(i=>/^[\d\s.,€+\-−]+$/.test(i.s))&&
   /\d[,.]\d{2}\b/.test(other.items.map(i=>i.s).join(' ')))
  if(nearby.length===1){
   row.items.push(...nearby[0].items)
   nearby[0].items=[]
  }
 }
}
export async function read(file,month,{missingBalance=()=>undefined,diagnostic=()=>{},progress=()=>{}}={}){
 if(month&&!/^\d{4}-(0[1-9]|1[012])$/.test(month))fail('Mois invalide')
 const pdf=await getDocument({data:await file.arrayBuffer(),isEvalSupported:false,stopAtErrors:true}).promise
 const rows=[], stats=[], supplied=[]
 const operations=[],identifiers=new Set(),references=new Set()

 const totals=[null,null], unclear=new Set()
 let announced,opening,closing,debit,credit
 function record(side,value,page){
  if(totals[side]!==null&&totals[side]!==value)fail('Totaux contradictoires page '+page)
  totals[side]=value
 }
 const pages=[]
 try{
 for(let p=1;p<=pdf.numPages;p++){
  progress(p,pdf.numPages)
  const page=await pdf.getPage(p), text=await page.getTextContent()
  const sizes=text.items.map(i=>i.height).filter(h=>h>0).sort((a,b)=>a-b)
  const scale=sizes[Math.floor(sizes.length/2)]||10
  const lines=[]
  for(const item of text.items.filter(i=>i.str?.trim()).sort((a,b)=>b.transform[5]-a.transform[5])){
   const y=item.transform[5]
   if(!lines.length||Math.abs(lines.at(-1).y-y)>scale*.25)lines.push({y,items:[]})
   lines.at(-1).items.push({s:item.str.trim(),x:item.transform[4],end:item.transform[4]+item.width})
  }
  if(!lines.length)fail('Page sans texte '+p)
  align(lines,scale)
  for(const {items} of lines)items.sort((a,b)=>a.x-b.x)
  pages.push({lines,scale})
 }
 const detected=period(pages.flatMap(({lines})=>lines.map(({items})=>items.map(i=>i.s).join(' '))),month)
 month=detected.month
 for(const [index,{lines,scale}] of pages.entries()){
  const p=index+1
  const info={dates:0,ops:0,balances:0,columns:false}
  stats.push(info)
  for(const [idx,{items,y}] of lines.entries()){
   const line=items.map(i=>i.s).join(' ').normalize('NFKC').replace(/−/g,'-').replace(/\s+/g,' ').replace(/(\d)\s*,\s*(\d{2})\b/g,'$1,$2').replace(/^(\d\d)\s*\/\s*(\d\d)/,'$1/$2')
   if(/\bsolde\b/i.test(line))info.balances++
   if(/^\d{2,4}[\/.-]\d\d/.test(line))info.dates++
   const key=line.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase()
   const ref=key.match(/^releve\b.{0,45}?\bn[°ºo]\s*([0-9][0-9/-]*)\b/)
   if(ref)references.add(ref[1])
   const account=key.match(/^(?:situation du )?(?:compte|ccp|iban)\s*(?:n[°ºo])?\s*:?\s*([a-z0-9 ]{6,42})$/)
   if(account&&/\d{2}/.test(account[1]))identifiers.add(account[1].replace(/\s/g,'').slice(-4).toUpperCase())
   const normalize=s=>s.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase()
   const column=re=>items.find(i=>re.test(normalize(i.s)))?.end
   const d=column(/^(debits?|sorties?|depenses?|retraits?)\b/)
   const c=column(/^(credits?|entrees?|recettes?|versements?)\b/)
   if(d&&c&&!/^\d/.test(key)){
    debit=d; credit=c; info.columns=true
    continue
   }
   if(/\bdate\b/.test(key)&&/montant|amount/.test(key)){
    debit=credit=undefined
    continue
   }
   const amounts=line.replace(/\b\d{2}\.\d{2}\.\d{2,4}\b/g,'').match(/[+-]?\s*(?:\d{1,3}(?:[ \u00a0\u202f]\d{3})+|\d+)[,.]\d{2}\b/g)||[]
   if(/ancien solde|solde (?:initial|precedent|anterieur|de depart|d.ouverture)|nouveau solde|solde (?:final|de cloture|au |crediteur|debiteur)/.test(key)&&amounts.length){
    if(amounts.length!==1)fail('Solde ambigu')
    let value=cents(amounts[0])
    if(key.includes('debiteur'))value=-Math.abs(value)
    if(/nouveau solde|solde (?:final|de cloture)/.test(key)&&!rows.length){
     if(announced!==undefined&&announced!==value)fail('Soldes contradictoires')
     announced=value
     const end=key.match(/au (\d\d)\/(\d\d)\/(\d{4})/)
     if(end&&end[3]+'-'+end[2]!==month)fail('Mois différent du relevé')
    }
    else if(opening===undefined&&!rows.length)opening=value
    else if(closing===undefined&&rows.length)closing=value
    else fail('Plusieurs soldes possibles')
    continue
   }
   const total=key.match(/^(?:total|totaux)\s+(?:des?\s+)?(operations?|mouvements?|debits?|credits?)\b/)
   if(total){
    const values=amounts.map(a=>Math.abs(cents(a)))
    if(values.length===2){
     const reverse=/credits?.*debits?/.test(key)||(!/debits?.*credits?/.test(key)&&debit>credit)
     if(reverse)values.reverse()
     values.forEach((value,i)=>record(i,value,p))
    }else if(values.length===1){
     let side=null
     if(/\bdebits?\b/.test(key)!==/\bcredits?\b/.test(key))side=/\bdebits?\b/.test(key)?0:1
     else if(debit&&credit){
      const x=items.filter(i=>/\d/.test(i.s)).at(-1).end
      const distances=[Math.abs(x-debit),Math.abs(x-credit)]
      if(Math.min(...distances)<Math.abs(credit-debit)*.43)side=distances[0]<distances[1]?0:1
     }
     if(side===null)unclear.add(p)
     else record(side,values[0],p)
    }else unclear.add(p)
    continue
   }
   const date=line.match(/^(?:(\d{4})-(\d\d)-(\d\d)|(\d\d)[/.-](\d\d)(?:[/.-](\d{4}|\d\d))?)\s+/)
   if(!date)continue
   if(closing!==undefined)fail('Ligne après clôture page '+p)
   const iso=date[1]?date[0].trim():month.slice(0,4)+'-'+date[5]+'-'+date[4]
   if(!iso.startsWith(month)||date[6]&&!month.slice(0,4).endsWith(date[6]))fail('Date hors mois')
   const body=line.slice(date[0].length).replace(/−/g,'-')
   const match=body.match(/(?:^|\s)([+-]?\s*(?:\d{1,3}(?:[ \u00a0\u202f]\d{3})+|\d+)[,.]\d{2})\s*([+-]?)\s*(?:€|EUR)?$/i)
   if(!match)fail('Montant non identifié page '+p)
   const amount=match[1].trim()
   let label=body.slice(0,match.index).trim()
   // Extend incomplete transfers only when the next line aligns with the description.
   if(/^(?:VIR|VIREMENT)(?:\s+INSTANTAN[ÉE])?\s+(?:POUR|[AÀ]|DE)$/iu.test(label)){
    const next=lines[idx+1]
    const anchor=items.find(i=>i.s.toUpperCase().startsWith('VIR'))
    if(next?.items.length&&anchor&&y-next.y<scale*1.9){
     const parts=[...next.items].sort((a,b)=>a.x-b.x)
     const name=parts.map(i=>i.s).join(' ').normalize('NFKC')
      .split(/\b(?:COMPTE|IBAN|BIC|RIB|REFERENCE|RÉFÉRENCE|[A-Z]{2}\s*\d{2})\b|\d/iu)[0].trim()
     if(Math.abs(parts[0].x-anchor.x)<scale*1.5&&/^\p{L}[\p{L}\p{M} .’'&-]{1,79}$/u.test(name)&&
        !/^(?:TOTAL|SOLDE|PAGE|NOUVEAU|DATE|ANCIEN|REPORT|CARTE|MOTIF|REF)\b/i.test(name)&&
        !parts.some(i=>/\d[,.]\d{2}\b/.test(i.s)))label+=' '+name
    }
   }
   if(/[,.]\d{2}\s*(€|EUR)?$/i.test(label)&&!/(?:^|\s)\d\d\.\d\d\.\d{2,4}$/.test(label))fail('Plusieurs montants possibles')
   const explicit=amount.match(/^[+-]/)?.[0]||match[2]
   let sign=explicit==='-'?-1:explicit==='+'?1:0
   if(debit&&credit){
    const x=items.filter(i=>/\d/.test(i.s)).at(-1).end
    const gap=Math.abs(credit-debit)
    if(Math.min(Math.abs(x-credit),Math.abs(x-debit))>gap*.43)fail('Colonne incertaine')
    const inferred=Math.abs(x-credit)<Math.abs(x-debit)?1:-1
    if(sign&&sign!==inferred)fail('Sens incohérent')
    sign=inferred
   }
   if(!sign)fail('Sens non déterminé le '+iso)
   if(!label)fail('Libellé absent')
   if(new Date(iso+'T00:00:00Z').toISOString().slice(0,10)!==iso)fail('Date invalide page '+p)
   const amountCents=sign*Math.abs(cents(amount))
   if(!amountCents)fail('Montant nul page '+p)
   const source=explicit?(debit&&credit?'Signe et colonne':'Signe'):'Colonne'
   operations.push({date:iso,label,amountCents,page:p,source})
   info.ops++
   rows.push([iso,label,amountCents])
  }
 }
 if(announced!==undefined&&closing!==undefined&&announced!==closing)fail('Soldes contradictoires')
 closing??=announced
 if(!rows.length)fail('Aucune opération reconnue. Vérifiez le diagnostic par page.')
 if(opening===undefined){
  supplied.push('initial')
  opening=missingBalance('raOpening','Solde initial')
 }
 if(closing===undefined){
  supplied.push('final')
  closing=missingBalance('raClosing','Solde final')
 }
 if(opening===undefined||closing===undefined)fail('Recopiez le ou les soldes manquants depuis le relevé, puis relancez l’analyse.')

 progress(pdf.numPages+1,pdf.numPages)
 const delta=opening+rows.reduce((sum,row)=>sum+row[2],0)-closing
 if(delta)fail(rows.length+' opération(s) lue(s), écart de solde de '+(delta/100).toFixed(2)+' €')
 const checks=[]
 for(const [side,printed] of totals.entries()){
  const sum=rows.reduce((v,r)=>v+Math.max(0,side?r[2]:-r[2]),0)
  checks.push({side:side?'Crédits':'Débits',printed,computed:sum,count:rows.filter(r=>side?r[2]>0:r[2]<0).length})
  if(printed!==null&&printed!==sum)fail('Total des '+(side?'crédits':'débits')+' incohérent.')
 }
 if(identifiers.size>1)fail('Plusieurs comptes possibles dans ce PDF')
 for(const [i,c] of checks.entries())c.inferred=c.printed===null&&c.count===0&&checks[1-i].printed!==null&&!supplied.length&&!unclear.size
 const warnings=checks.filter(c=>c.printed===null&&!c.inferred).map(c=>c.side+' sans total imprimé reconnu')
 if(unclear.size)warnings.push('Totaux ambigus page '+[...unclear].join(', '))
 if(supplied.length)warnings.push('Solde saisi manuellement')
 if(references.size>1)warnings.push('Numéro de relevé à vérifier')
 return {month,statementDate:detected.statementDate,currency:'EUR',accountSuffix:[...identifiers][0]??null,reference:references.size===1?[...references][0]:null,
  opening,closing,operations,checks,warnings,delta,totals,unclear:[...unclear],supplied}

 }finally{
  const state=(value,kind)=>value===undefined?'absent':supplied.includes(kind)?'saisi':'lu'
  diagnostic(['Diagnostic 0.20.2 · '+pdf.numPages+' page(s)',
   ...stats.map((s,i)=>'Page '+(i+1)+' · dates en début de ligne '+s.dates+' · opérations '+s.ops+' · mentions de solde '+s.balances+' · en-tête débit/crédit '+(s.columns?'oui':'non')),
   'Solde initial '+state(opening,'initial')+' · solde final '+state(closing??announced,'final'),
   'Totaux lus '+totals.filter(t=>t!==null).length+'/2'].join('\n'))
  await pdf.destroy()
 }
}
