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
function timed(task,signal){
 let timer
 const timeout=new Promise((_,reject)=>{timer=setTimeout(()=>reject(Error('timeout')),45000)})
 let cancel
 const stopped=new Promise((_,reject)=>{
  cancel=()=>reject(Error('cancel'))
  if(signal.aborted)cancel()
  else signal.addEventListener('abort',cancel,{once:true})
 })
 return Promise.race([task,timeout,stopped]).finally(()=>{
  clearTimeout(timer)
  signal.removeEventListener('abort',cancel)
 })
}
export function reader(signal=new AbortController().signal){
 let progress
 let worker,broken=false,pageNo=1,pages=1
 function update(stage,fraction=0){
  if(!signal.aborted)progress(pageNo,pages,stage,fraction)
 }
 function logger(event){
  if(!broken&&event.status==='recognizing text'&&Number.isFinite(event.progress)){
   const part=Math.max(0,Math.min(1,event.progress))
   update('Reconnaissance OCR · '+Math.floor(part*100)+' %',part)
  }
 }
 let starting
 function initialize(){
  if(!starting){
   update('Initialisation de l’OCR')
   starting=import('./ocr/tesseract.esm.min.js').then(async({default:T})=>{
    signal.throwIfAborted()
    const creating=T.createWorker('fra',1,{workerPath:asset('worker.min.js'),workerBlobURL:false,corePath:asset('tesseract-core-lstm.wasm.js'),langPath:asset('').replace(/\/$/,''),cacheMethod:'none',logger,errorHandler:()=>{}})
    try{worker=await timed(creating,signal)}
    catch(e){creating.then(w=>w.terminate()).catch(()=>{});throw e}
   }).catch(()=>{broken=true})
  }
  return starting
 }
 async function ocr(image){
  signal.throwIfAborted()
  await initialize()
  signal.throwIfAborted()
  if(broken)throw Error('ocr')
  update('Reconnaissance OCR')
  try{
   return (await timed(worker.recognize(image),signal)).data.text
  }catch{broken=true;throw Error('ocr')}
 }
 async function read(file,reportProgress){
   progress=reportProgress
   signal.throwIfAborted()
   const found=new Set(), modes=new Set()
   const report=text=>{for(const n of amounts(text))found.add(n)}
   let pdf,loading
   const cancelPdf=()=>loading?.destroy().catch(()=>{})
   pageNo=pages=1
   update('Ouverture du fichier')
   try{
    if(file.size>25000000)throw Error('size')
    if(/\.pdf$/i.test(file.name)){
     // PDF.js 5.4 shares PagesMapper across documents in one module instance.
     // A distinct module URL isolates sequential receipts from the bank reader.
     const {getDocument,GlobalWorkerOptions}=await import('./pdf.min.js?ra-receipts=1')
     GlobalWorkerOptions.workerSrc=new URL('./pdf.worker.min.js',import.meta.url).href
     const data=await file.arrayBuffer()
     signal.throwIfAborted()
     loading=getDocument({data,isEvalSupported:false})
     signal.addEventListener('abort',cancelPdf,{once:true})
     pdf=await loading.promise
     for(let i=1;i<=pdf.numPages;i++){
      signal.throwIfAborted()
      pageNo=i;pages=pdf.numPages
      update("Lecture du texte")
      const page=await pdf.getPage(i)
      const text=(await page.getTextContent()).items.map(t=>t.str).join(' ')
      if(amounts(text).length){
       report(text);modes.add('PDF')
      }else{
       // Initialize Tesseract while PDF.js renders the first scanned page.
       update('Préparation de l’image pour l’OCR')
       initialize()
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
   }finally{
    signal.removeEventListener('abort',cancelPdf)
    if(loading&&!signal.aborted)await loading.destroy().catch(()=>{})
   }
   update(found.size?"Montants détectés":"Pièce à vérifier",1)
   signal.throwIfAborted()
   return [file.name,[...found],Array.from(modes).join(' + ')]
 }
 return {read,close:async()=>{await starting;if(worker)await worker.terminate()}}
}
