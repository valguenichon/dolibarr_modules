import {getDocument} from './pdf.min.js'
const asset=file=>new URL('./ocr/'+file,import.meta.url).href
function amounts(text){
 const normalized=text.normalize('NFKC').replace(/(\d)\s*([,.])\s*(\d{2})\b/g,'$1$2$3')
 const result=new Set()
 for(const m of normalized.matchAll(/(?<![\d.,/])(?:\d{1,3}(?: \d{3})+|\d{1,10})(?:[,.]\d{2}(?![\d.,/])|(?=\s*(?:€|euros?\b|EUR\b)))/gi)){
  const value=Math.round(Number(m[0].replaceAll(' ','').replace(',','.'))*100)
  if(value>0&&Number.isSafeInteger(value))result.add(value)
 }
 // Some forms print a whole number after the caption without a currency.
 for(const m of normalized.matchAll(/\b(?:montant [aà] rembourser|net [aà] payer|total ttc|somme de)\s*[:=]?\s*(\d{1,7})(?![\d.,/:-]|\s+\d{3}\b)/gi)){
  if(Number(m[1]))result.add(Number(m[1])*100)
 }
 return [...result]
}
function timed(task){
 let timer
 const timeout=new Promise((_,reject)=>{timer=setTimeout(()=>reject(Error('timeout')),45000)})
 return Promise.race([task,timeout]).finally(()=>clearTimeout(timer))
}
export async function documents(files,progress=()=>{}){
 const docs=[]
 let worker,broken=false,pageNo=1,pages=1
 function update(stage,fraction=0){
  progress(docs.length,files.length,pageNo,pages,stage,fraction)
 }
 function logger(event){
  if(!broken&&event.status==='recognizing text'&&Number.isFinite(event.progress)){
   const part=Math.max(0,Math.min(1,event.progress))
   update('Reconnaissance OCR · '+Math.floor(part*100)+' %',part)
  }
 }
 async function ocr(image){
  update(worker?'Reconnaissance OCR':'Initialisation de l’OCR')
  if(broken)throw Error('ocr')
  try{
   if(!worker){
    const {default:T}=await import('./ocr/tesseract.esm.min.js')
    worker=await timed(T.createWorker('fra',1,{workerPath:asset('worker.min.js'),workerBlobURL:false,corePath:asset('tesseract-core-lstm.wasm.js'),langPath:asset('').replace(/\/$/,''),cacheMethod:'none',logger,errorHandler:()=>{}}))
   }
   return (await timed(worker.recognize(image))).data.text
  }catch{broken=true;throw Error('ocr')}
 }
 try{
  for(const file of files){
   const found=new Set(), modes=new Set()
   const report=text=>{for(const n of amounts(text))found.add(n)}
   let pdf
   pageNo=pages=1
   update('Ouverture du fichier')
   try{
    if(file.size>25000000)throw Error('size')
    if(/\.pdf$/i.test(file.name)){
     pdf=await getDocument({data:await file.arrayBuffer(),isEvalSupported:false}).promise
     for(let i=1;i<=pdf.numPages;i++){
      pageNo=i;pages=pdf.numPages
      update("Lecture du texte")
      const page=await pdf.getPage(i)
      const text=(await page.getTextContent()).items.map(t=>t.str).join(' ')
      if(amounts(text).length){
       report(text);modes.add('PDF')
      }else{
       update("Préparation de l’image")
       const size=page.getViewport({scale:1})
       const viewport=page.getViewport({scale:2200/Math.max(size.width,size.height)})
       const canvas=document.createElement('canvas')
       canvas.width=viewport.width;canvas.height=viewport.height
       await page.render({canvasContext:canvas.getContext('2d'),viewport}).promise
       report(await ocr(canvas));modes.add('OCR')
       canvas.width=0
      }
      page.cleanup()
     }
    }else if(/\.(png|jpe?g)$/i.test(file.name)){
     report(await ocr(file)); modes.add('OCR')
    }else modes.add('Format non pris en charge')
   }catch(e){
    modes.add(e.message==='ocr'?'OCR indisponible':e.message==='size'?'Plus de 25 Mo':e.name==='PasswordException'?'PDF protégé':'Lecture incomplète')
   }finally{if(pdf)await pdf.destroy()}
   update(found.size?"Montants détectés":"Pièce à vérifier",1)
   docs.push([file.name,[...found],Array.from(modes).join(' + ')])
  }
 }finally{if(worker)await worker.terminate()}
 return docs
}
