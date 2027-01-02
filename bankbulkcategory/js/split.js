// SPDX-License-Identifier: GPL-3.0-or-later
(() => {
'use strict'
const url = document.currentScript.dataset.url
const toolbar = document.querySelector('#bcb-toolbar')
const form = document.querySelector('#bcb-uc-form')
const rows = new Map()
const buttons = new Map()
let labels, token
const panel = document.createElement('dialog')
panel.id = 'bcb-dialog'
panel.setAttribute('aria-labelledby','bcb-title')
panel.innerHTML = `<header><h1 id="bcb-title">Ventiler l’écriture</h1><select id="bcb-mode" aria-label="Mode de saisie"><option value="ttc">Saisie TTC</option><option value="ht">Saisie HT</option></select><button class="icon" aria-label="Fermer">×</button></header>
<main><div class="line"><div><b></b><small></small></div><strong></strong></div>
<div class="notice" hidden></div><div id="bcb-classic"><div class="grid head"><span>Catégorie</span><span style="text-align:right">Montant</span></div>
<div id="bcb-rows" class="grid"></div>
<div class="tools"><button id="bcb-add">＋ Ajouter une catégorie</button><button id="bcb-equal">Répartir à parts égales</button></div>
</div>
<div id="bcb-detail" hidden>
<div class="vscroll"><div class="vsheet">
<div class="vgrid head"><span>Catégorie</span><span>Montant HT</span><span>Taux de TVA</span><span>TVA répartie</span><span>Total TTC</span></div>
<div class="vgrid" id="bcb-vrows"></div>
<div class="tools"><button id="bcb-vadd">＋ Ajouter une ligne</button></div>
<div class="vgrid vtotal"><span>Total</span><span id="bcb-net"></span><span></span><span id="bcb-tax"></span><span id="bcb-gross"></span></div>
</div></div>
<div id="bcb-vatbox"><b>TVA par taux</b><small>La TVA se répartit au prorata du HT pour chaque taux. Ajustez les arrondis si nécessaire.</small>
<div class="vrates"><div class="vrates" id="bcb-rates"></div><button id="bcb-recalc">Recalculer la TVA</button></div></div>
</div>
<div class="sum" id="bcb-summary" aria-live="polite"></div><div id="bcb-hint" hidden></div><div class="fail" role="alert"></div></main>
<footer><button>Annuler</button><button id="bcb-save">Enregistrer</button></footer>`
document.body.append(panel)
const $ = id => panel.querySelector('#bcb-'+id)
const error = panel.querySelector('.fail')
let row, data, currency, busy = false
const fmt = n => (n/100).toFixed(2).replace('.',',')
const sum = () => data.reduce((s,r)=>s+r[1],0)
const money = n => fmt(n)+' '+currency

async function request(path,body) {
    const response = await fetch(url+path,{method:body?'POST':'GET',body,cache:'no-store',credentials:'same-origin'})
    if (!response.headers.get('Content-Type')?.includes('application/json')) throw Error('Session expirée. Actualisez la page.')
    const result = await response.json()
    if (!response.ok || result.error) throw Error(result.error||'Lecture impossible.')
    token = result.token
    if (toolbar) toolbar.dataset.token = token
    if (form) form.elements.token.value = token
    return result
}
function open(id) {
    if (busy || panel.open) return
    const pending = form && [...form.querySelectorAll('.bcb-uc-select')].some(s=>s.value!=='0')
    row = rows.get(id)
    currency = row.currency==='EUR'?'€':row.currency
    panel.querySelector('.line b').textContent = row.label || 'Écriture '+id
    panel.querySelector('small').textContent = row.date+' · Écriture n° '+id
    panel.querySelector('strong').textContent = (row.total<0?'−':'+')+money(Math.abs(row.total))
    const notice = panel.querySelector('.notice')
    notice.hidden = !row.invalid
    notice.textContent = 'Ventilation incohérente. Vérifiez les montants et les catégories actuelles avant de remplacer la répartition.\nCatégories actuelles · '+(row.native.map(c=>labels[c]).join(', ')||'Aucune')
    const available=row.native.filter(k=>Object.hasOwn(labels,k))
    if(row.missing?.length){
        notice.hidden=false
        notice.textContent='Référence de catégorie introuvable ('+row.missing.join(', ')+'). Le lien sera retiré uniquement après confirmation.'+(row.invalid?' Vérifiez aussi les montants de la ventilation.':'')
    }
    const readonly = row.blocked || pending
    for(const node of [$('mode'),$('classic'),$('detail'),$('hint'),$('summary'),$('save')])node.hidden=!!readonly
    panel.querySelector('footer button').textContent=readonly?'Fermer':'Annuler'
    error.textContent = ''
    if(readonly){
        notice.hidden=false
        const reason=row.blocked
            ? (row.restricted?'Lecture seule. Une catégorie existe mais ne fait pas partie des catégories bancaires autorisées.':'Lecture seule. Montant non ventilable ou aucune catégorie bancaire disponible.')
            : 'Lecture seule. Validez ou annulez les choix en attente sur la page avant de modifier cette ventilation.'
        const lines=row.native.map(k=>{
            if(row.missing?.includes(k))return 'Référence introuvable ('+k+')'
            if(!labels[k])return 'Catégorie inaccessible'
            return labels[k]+(row.parts[k] ? ' · '+money(row.parts[k]) : '')
        })
        notice.textContent=reason+'\n'+(lines.join('\n')||'Aucune catégorie')
        $('save').disabled=true
        panel.showModal()
        return
    }
    data = Object.entries(row.parts).map(([k,v])=>[Number(k),v])
    if (!data.length) {
        data = (available.length?available:[null]).map(k=>[k,0])
        equal()
    } else render()
    startMode()
    panel.showModal()
}
// In HT mode each entry is [category, net cents, rate in hundredths of a percent].
const rates=[0,210,550,1000,2000]
const rateLabel=r=>String(r/100).replace('.',',')+' %'
let detailMode, entries, overrides, targets, changed, grossItems
function parseCents(value){
    const m=/^(\d{1,8})(?:[.,](\d{0,2}))?$/.exec(value.trim())
    return m ? Number(m[1])*100+Number((m[2]||'').padEnd(2,'0')) : null
}
function groups(){
    return [...new Set(entries.map(v=>v[2]).filter(r=>r!==null))].sort((a,b)=>a-b)
}
function allocate(rate){
    const group=[]
    entries.forEach((v,i)=>{if(v[2]===rate)group.push({i,n:v[1]||0})})
    const base=group.reduce((a,v)=>a+v.n,0)
    const expected=Math.floor((base*rate+5000)/10000)
    const tax=overrides.has(rate)?overrides.get(rate):expected
    let left=tax||0
    for(const v of group){
        const product=BigInt(v.n)*BigInt(tax||0), divisor=BigInt(base||1)
        v.tax=Number(product/divisor)
        v.rem=Number(product%divisor)
        left-=v.tax
    }
    group.sort((a,b)=>b.rem-a.rem||a.i-b.i)
    for(const v of group)if(left>0&&base){v.tax++;left--}
    return {base,tax,expected,group}
}
function switchMode(ht){
    detailMode=ht
    panel.classList.toggle('bcb-ht',ht)
    $('mode').value=ht?'ht':'ttc'
    $('classic').hidden=ht
    $('detail').hidden=!ht
    if(ht)renderVat()
    else render()
}
function startMode(){
    const saved=row.vat
    overrides=new Map(Object.entries(saved?.overrides||{}).map(([k,v])=>[+k,v]))
    entries=saved?saved.lines.map(v=>v.slice()):data.map(([cat])=>[cat,null,null])
    targets=new Map()
    if(saved)for(const r of groups())targets.set(r,allocate(r).base)
    changed=false
    switchMode(!!saved)
}
$('mode').onchange=()=>{
    if(detailMode){
        if(!grossItems){
            if(!confirm('Revenir aux montants TTC précédents et abandonner la saisie HT incomplète ?')){
                $('mode').value='ht'
                return
            }
            entries=data.map(([c])=>[c,null,null])
            overrides.clear()
            targets.clear()
        }else data=grossItems.map(v=>v.slice())
        changed=false
        switchMode(false)
    }else{
        if(changed){
            entries=data.map(([c])=>[c,null,null])
            overrides.clear()
            targets.clear()
        }
        switchMode(true)
    }
}
function selectField(options,current,title,handler){
    const field=document.createElement('select')
    field.setAttribute('aria-label',title)
    for(const [id,name] of options)field.add(new Option(name,id,false,id===current))
    field.onchange=()=>handler(field.value===''?null:+field.value)
    return field
}
function amountField(n,title,handler){
    const label=document.createElement('label')
    const field=document.createElement('input')
    field.inputMode='decimal'
    field.setAttribute('aria-label',title)
    field.value=n==null?'':fmt(n)
    field.oninput=()=>handler(parseCents(field.value),field.value==='')
    field.onblur=()=>{const v=parseCents(field.value);if(v!==null)field.value=fmt(v)}
    const unit=document.createElement('span')
    unit.textContent=currency
    label.append(field,unit)
    return label
}
function renderVat(){
    const box=$('vrows')
    box.replaceChildren()
    const options=Object.entries(labels).sort((a,b)=>String(a[1]??'').localeCompare(String(b[1]??''),'fr')).map(([k,v])=>[+k,v])
    entries.forEach((v,i)=>{
        const cat=selectField([['','Choisir une catégorie'],...options],v[0]||'','Catégorie '+(i+1),c=>{v[0]=c;updateVat()})
        const net=amountField(v[1],'Montant HT '+(i+1),n=>{v[1]=n;delete v.suggested;updateVat()})
        const rate=selectField([['','Taux…'],...rates.map(r=>[r,rateLabel(r)])],v[2]??'','Taux '+(i+1),r=>{
            v[2]=r
            if(v.suggested)v[1]=null
            if(r!==null && v[1]===null){
                const prior=data.find(([cat])=>cat===v[0])
                const unique=entries.filter(a=>a[0]===v[0]).length===1
                v[1]=prior && unique && prior[1] ? Math.round(prior[1]*10000/(10000+r)) : remainingNet(i,r)
                v.suggested=true
            }
            renderVat()
        })
        const remove=document.createElement('button')
        remove.className='icon'
        remove.textContent='×'
        remove.setAttribute('aria-label','Retirer la ligne '+(i+1))
        remove.disabled=entries.length===1
        remove.onclick=()=>{entries.splice(i,1);renderVat()}
        const tax=document.createElement('span'),gross=document.createElement('b')
        tax.id='bcb-tax'+i
        gross.id='bcb-gross'+i
        box.append(cat,net,rate,tax,gross,remove)
    })
    $('vadd').disabled=entries.length>=250
    const active=groups().filter(Boolean)
    for(const r of overrides.keys())if(!active.includes(r))overrides.delete(r)
    $('rates').replaceChildren()
    $('vatbox').hidden=!active.length
    for(const r of active){
        const label=amountField(overrides.get(r),'TVA à '+rateLabel(r),(n,empty)=>{
            if(empty)overrides.delete(r)
            else overrides.set(r,n)
            updateVat()
        })
        label.prepend(rateLabel(r))
        label.querySelector('input').id='bcb-rate'+r
        $('rates').append(label)
    }
    updateVat()
}
function remainingNet(i,rate){
    if(rate===null)return null
    const others=entries.filter((v,j)=>j!==i)
    const known=targets.get(rate)
    if(known && entries[i][1]===null){
        const remainder=known-others.reduce((a,v)=>a+(v[2]===rate?v[1]||0:0),0)
        if(remainder>0)return remainder
    }
    if(others.some(v=>!v[1]||v[2]===null))return null
    let gross=Math.abs(row.total)
    for(const r of groups())if(r!==rate){
        const a=allocate(r)
        gross-=a.base+a.tax
    }
    const base=others.reduce((a,v)=>a+(v[2]===rate?v[1]:0),0)
    const net=overrides.has(rate)?gross-overrides.get(rate):Math.round(gross*10000/(10000+rate))
    return net>base?net-base:null
}
$('vadd').onclick=()=>{
    const r=entries[entries.length-1][2]
    entries.push([null,null,r])
    entries[entries.length-1][1]=remainingNet(entries.length-1,r)
    entries[entries.length-1].suggested=true
    renderVat()
    $('vrows').children[(entries.length-1)*6].focus()
}
$('recalc').onclick=()=>{overrides.clear();renderVat()}
function updateVat(){
    const taxes=entries.map(()=>0)
    let invalidTax=false
    for(const rate of groups()){
        const {group,expected,tax}=allocate(rate)
        if(rate)$('rate'+rate).placeholder=fmt(expected)
        if(tax===null || Math.abs(tax-expected)>group.length)invalidTax=true
        for(const v of group)taxes[v.i]=v.tax
    }
    const byCat=new Map(), seen=new Set()
    let duplicate=false,incomplete=false,net=0,vat=0
    entries.forEach(([cat,n,r],i)=>{
        const key=cat+'/'+r
        if(!cat||!n||r===null)incomplete=true
        else if(seen.has(key))duplicate=true
        seen.add(key)
        const gross=(n||0)+taxes[i]
        byCat.set(cat,(byCat.get(cat)||0)+gross)
        net+=n||0
        vat+=taxes[i]
        $('tax'+i).textContent=r===null||!n?'—':money(taxes[i])
        $('gross'+i).textContent=r===null||!n?'—':money(gross)
    })
    const t=net+vat, gap=Math.abs(row.total)-t
    $('net').textContent=money(net)
    $('tax').textContent=money(vat)
    $('gross').textContent=money(t)
    const problem=duplicate?'Regroupez les lignes de même catégorie et même taux.':invalidTax?'Vérifiez la TVA par taux.':incomplete?'Complétez la catégorie, le HT et le taux.':net>5000000000?'Montant hors limite pour la saisie HT.':''
    grossItems=problem||gap?null:[...byCat]
    $('save').disabled=busy||!grossItems
    $('summary').classList.toggle('bad',!grossItems)
    $('summary').innerHTML='<span>TVA non récupérable · Total TTC <b></b></span><span></span>'
    $('summary').querySelector('b').textContent=money(t)
    $('summary').lastChild.textContent=problem||((gap<0?'Excédent':(gap?'':'✓ ')+'Reste à affecter')+' '+money(Math.abs(gap)))
    const hint=$('hint')
    hint.replaceChildren()
    hint.hidden=true
    const i=entries.length-1,last=entries[i],amount=remainingNet(i,last[2])
    if(gap && amount && amount!==last[1] && !invalidTax){
        const button=document.createElement('button')
        button.textContent='Ajuster la dernière ligne à '+money(amount)+' HT'
        button.onclick=()=>{last[1]=amount;delete last.suggested;renderVat()}
        hint.append(button)
        hint.hidden=false
    }
}

function equal(){
    changed=true
    const n = Math.abs(row.total)
    data.forEach((v,i)=>v[1]=Math.floor(n/data.length)+(i<n%data.length?1:0))
    render()
}
function render(){
    const box = $('rows')
    box.replaceChildren()
    const used = new Set(data.map(v=>v[0]))
    data.forEach(([cat,n],i)=>{
        const select = document.createElement('select')
        select.setAttribute('aria-label','Catégorie '+(i+1))
        if(!cat)select.add(new Option('Choisir une catégorie','',true,true))
        for (const [k,name] of Object.entries(labels).sort((a,b)=>String(a[1]??'').localeCompare(String(b[1]??''),'fr'))) {
            const option = new Option(name,k,false,+k===cat)
            option.disabled = +k!==cat && used.has(+k)
            select.add(option)
        }
        select.onchange=()=>{changed=true;data[i][0]=+select.value||null;render()}
        const label=document.createElement('label')
        const amount=document.createElement('input')
        amount.inputMode='decimal'
        amount.setAttribute('aria-label','Montant '+(i+1))
        amount.value=n===null?'':fmt(n)
        amount.oninput=()=>{
            changed=true
            const match=/^(\d{1,12})(?:[.,](\d{0,2}))?$/.exec(amount.value.trim())
            data[i][1]=match?Number(match[1])*100+Number((match[2]||'').padEnd(2,'0')):null
            update()
        }
        amount.onblur=()=>{if(data[i][1]!==null)amount.value=fmt(data[i][1])}
        const unit=document.createElement('span')
        unit.textContent=currency
        label.append(amount,unit)
        const remove=document.createElement('button')
        remove.className='icon'
        remove.textContent='×'
        remove.setAttribute('aria-label','Retirer '+labels[cat])
        remove.disabled=data.length===1
        remove.onclick=()=>{changed=true;data.splice(i,1);render()}
        box.append(select,label,remove)
    })
    update()
}
function update(){
    const t=sum(), r=Math.abs(row.total)-t, invalid=data.some(v=>!v[0]||!v[1])
    $('save').disabled=busy || r!==0 || invalid
    $('add').disabled=data.length===Object.keys(labels).length
    $('summary').classList.toggle('bad',invalid || r!==0)
    $('summary').innerHTML='<span>Total affecté <b></b></span><span>'+(invalid||r?'':'<svg width="18" height="18" viewBox="0 0 20 20"><circle cx="10" cy="10" r="10" fill="#087666"/><path d="M5 10l3 3 7-7" fill="none" stroke="white" stroke-width="2"/></svg>')+(r<0?'Excédent':'Reste à affecter')+' <b></b></span>'
    const amounts=$('summary').querySelectorAll('b')
    amounts[0].textContent=money(t)
    amounts[1].textContent=money(Math.abs(r))
    const hint=$('hint')
    hint.hidden=!r&&!invalid
    hint.textContent=data.some(v=>!v[0])?'Choisissez une catégorie. ':invalid?'Saisissez un montant positif avec deux décimales au maximum. ':''
    const last=data[data.length-1]
    if(r && last[1]+r>0){
        const adjust=document.createElement('button')
        adjust.textContent='Ajuster la dernière ligne à '+money(last[1]+r)
        adjust.onclick=()=>{changed=true;last[1]+=r;render()}
        hint.append(adjust)
    }
}
$('add').onclick=()=>{
    const cat=null
    changed=true
    data.push([cat,Math.max(0,Math.abs(row.total)-sum())])
    render()
    $('rows').querySelectorAll('select')[data.length-1].focus()
}
$('equal').onclick=equal
panel.querySelector('header button').onclick=panel.querySelector('footer button').onclick=()=>panel.close()
panel.oncancel=e=>{if(busy)e.preventDefault()}
$('save').onclick=async()=>{
    if(busy || $('save').disabled)return
    const items=detailMode?grossItems:data
    const replace=row.invalid || row.native.some(k=>!items.some(v=>v[0]===k)) || (!detailMode && (row.vat || (row.saved && items.length===1)))
    if(row.missing?.length && !confirm('Retirer les liens vers les catégories inexistantes ('+row.missing.join(', ')+') de l’écriture '+row.id+' et enregistrer les affectations affichées ?'))return
    if(replace && (!row.missing?.length || row.invalid || row.vat || row.native.some(k=>!row.missing.includes(k)&&!items.some(v=>v[0]===k))) && !confirm(!detailMode && row.vat?'Supprimer le détail HT et TVA et enregistrer uniquement les montants TTC ?':'Remplacer les affectations existantes par les seules catégories et les montants affichés ?'))return
    busy=true
    panel.inert=true
    try {
        await request('',new URLSearchParams({action:'savesplit',token,line:row.id,version:row.version,items:JSON.stringify(items),
            ...(detailMode?{vat:JSON.stringify({lines:entries,overrides:Object.fromEntries(overrides)})}:{}),confirmed:replace?'1':'0'}))
        panel.close()
        location.reload()
    } catch(e) {
        error.textContent=e.message
        busy=false
        panel.inert=false
    }
}
// A list filter or a table redraw can replace the original button node.
document.addEventListener('click',event=>{
    const button=event.target.closest('button.bcb-open[data-split-id]')
    if(!button || button.disabled)return
    event.preventDefault()
    event.stopPropagation()
    const id=Number(button.dataset.splitId)
    try{
        if(!rows.has(id))throw Error('Écriture indisponible. Actualisez la liste.')
        open(id)
    }catch(e){
        console.error('BankBulkCategory',e)
        alert('Ouverture impossible pour l’écriture '+id+' · '+e.message)
    }
},true)
async function load(){
    if(toolbar) for(const tr of document.querySelectorAll('table.tagtable.liste tr.oddeven')){
        const link=[...tr.querySelectorAll('a[href]')].find(a=>a.pathname.endsWith('/compta/bank/line.php') && /^[1-9]\d*$/.test(new URL(a.href).searchParams.get('rowid')))
        if(!link)continue
        const button=document.createElement('button')
        button.type='button'
        button.className='bcb-open'
        button.dataset.splitId=new URL(link.href).searchParams.get('rowid')
        link.closest('td')?.append(button)
    }
    for(const button of document.querySelectorAll('button[data-split-id]')){
        const id=+button.dataset.splitId
        button.disabled=true
        button.textContent='…'
        if(!buttons.has(id))buttons.set(id,[])
        buttons.get(id).push(button)
    }
    const ids=[...buttons.keys()]
    while(ids.length){
        const page=ids.splice(0,100)
        try{
            const result=await request('?lines='+page.join(','))
            labels=result.labels
            for(const item of Object.values(result.rows)){
                rows.set(item.id,item)
                const linked=buttons.get(item.id)
                if(!linked)continue
                for(const b of linked){
                    const count=item.native.length-(item.missing?.length||0)
                    b.textContent=item.invalid||item.missing?.length?'⚠ Vérifier':count?count+(count>1?' catégories':' catégorie'):'Ventiler…'
                    if(item.invalid||item.missing?.length)b.dataset.bad='1'
                    b.title=item.missing?.length?'Référence de catégorie introuvable · Vérifier':item.blocked?'Montant non ventilable ou affectations inaccessibles':Object.entries(item.parts).map(([k,v])=>labels[k]+' · '+fmt(v)+' '+item.currency).join('\n') || item.native.map(k=>labels[k]).join(' · ') || 'Ventiler cette écriture'
                    b.disabled=false
                }
            }
        }catch(e){
            for(const id of page)for(const button of buttons.get(id)){
                button.textContent='Indisponible'
                button.title=e.message
            }
        }
    }
}
load()
})()
