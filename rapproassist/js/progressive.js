import {reader} from './documents.js?v=0202'

// A single queue across openings and final analysis keeps OCR memory bounded.
let idle=Promise.resolve()
function enqueue(run){
 const job=idle.then(run)
 idle=job.catch(()=>{})
 return job
}
const accepted=new WeakMap()

export function prepare(selection,status,limits){
 const controller=new AbortController()
 const {signal}=controller
 const engine=reader(signal)
 const known=selection.seen(), byHash=new Map(), jobs=new Map(), slots=new Map()
 let total=0,done=0,bytes=0,closed=false
 // The connector uses a modal dialog. A non-interactive manual popover
 // stays visible over it without touching its iframe or intercepting clicks.
 const panel=document.createElement('div')
 panel.popover='manual'
 panel.setAttribute('role','status')
 panel.style.cssText='position:fixed;inset:auto 0 7vh;margin:auto;width:min(380px,88vw);box-sizing:border-box;padding:12px 16px;border:1px solid #b7d6d3;border-radius:12px;background:white;color:#163b50;box-shadow:0 4px 24px #142c4d30;pointer-events:none;font:14px/1.5 sans-serif'
 const counts=document.createElement('strong'),phase=document.createElement('div')
 const bar=document.createElement('progress')
 bar.setAttribute('aria-label','Analyse des justificatifs Drive')
 bar.style.cssText='display:block;width:100%;height:10px;accent-color:#087668;margin:6px 0'
 panel.append(counts,bar,phase)
 function show(label,part=0){
  if(closed)return
  counts.textContent='Drive · '+slots.size+'/'+total+' reçus · '+done+'/'+total+' traités'
  if(label!==undefined){
   phase.textContent=label
   bar.max=total
   bar.value=Math.min(total,done+part)
  }
  status.textContent=counts.textContent+' · '+phase.textContent
  if(!panel.isConnected&&panel.showPopover){
   document.body.append(panel)
   try{panel.showPopover()}catch{panel.remove()}
  }
 }
 function receive({file,index,total:count}){
  if(closed||!Number.isInteger(count)||count<1||count>Math.min(100,limits.count)||
    (total&&count!==total)||!Number.isInteger(index)||index<0||index>=count||
    slots.has(index)||jobs.has(file)||!(file instanceof File)||!file.size||
    !/\.(pdf|jpe?g|png)$/i.test(file.name)||file.size>Math.min(limits.file,25000000)||
    bytes+file.size>Math.min(104857600,limits.post?limits.post-65536:104857600))return
  total=count
  bytes+=file.size
  slots.set(index,file)
  show(slots.size===1?'Vérification du fichier':undefined)
  const task={report:null}
  task.promise=enqueue(async()=>{
   signal.throwIfAborted()
   show('Vérification du fichier')
   const hash=await selection.digest(file)
   signal.throwIfAborted()
   if(hash&&known.has(hash))return null
   // Equal content can arrive out of order. Preserve the final selection's name.
   const key=hash&&(/\.pdf$/i.test(file.name)?'pdf:':'image:')+hash
   if(key&&byHash.has(key))return [file.name,...byHash.get(key)]
   const result=await engine.read(file,(page,pages,label,part)=>{
    show(label+(pages>1?' · page '+page+'/'+pages:''),(page-1+part)/pages)
    task.report?.(page,pages,label,part)
   })
   if(key)byHash.set(key,result.slice(1))
   return result
  }).catch(()=>null).then(result=>{done++
   show(done<total?'En attente du fichier suivant':'Vérification du lot')
   return result})
  jobs.set(file,task)
 }
 function finish(files){
  if(closed)return
  closed=true
  panel.remove()
  if(!files)controller.abort()
  else for(const file of files){
   if(jobs.has(file))accepted.set(file,jobs.get(file))
  }
  slots.clear()
  jobs.clear()
  enqueue(()=>engine.close()).finally(()=>byHash.clear()).catch(()=>{})
 }
 return {receive,finish}
}

export async function documents(files,progress){
 const engine=reader()
 const docs=[]
 try{
  for(const file of files){
   const report=(...args)=>progress(docs.length,files.length,...args)
   const job=accepted.get(file)
   if(job){
    report(1,1,'Analyse Drive',0)
    job.report=report
   }
   const result=await job?.promise
   if(job)job.report=null
   docs.push(result||await enqueue(()=>engine.read(file,report)))
   if(result)progress(docs.length-1,files.length,1,1,'Analyse Drive terminée',1)
  }
  return docs
 }finally{await engine.close()}
}
