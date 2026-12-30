import zip from './zip-native.min.js'
zip.configure({useWebWorkers:false})
const limit=100000000
const mime={pdf:'application/pdf',png:'image/png',jpg:'image/jpeg',jpeg:'image/jpeg'}
export async function unpack(file,available,report){
 if(file.size>limit)throw Error('ZIP supérieur à 100 Mo')
 const reader=new zip.ZipReader(new zip.BlobReader(file))
 const files=[],names=new Set()
 let entries=0,skipped=0,total=0
 try{
  for await(const entry of reader.getEntriesGenerator()){
   if(++entries>2000)throw Error('ZIP trop volumineux (2 000 entrées maximum)')
   if(entry.directory)continue
   const path=entry.filename.replaceAll('\\','/')
   const parts=path.split('/')
   const name=parts.at(-1)
   const ext=name.split('.').pop().toLowerCase()
   if(!/\.(pdf|png|jpe?g)$/i.test(name)||parts.some(p=>!p||p.startsWith('.')||p==='__MACOSX')||
      /[\x00-\x1f\x7f:]/.test(path)||entry.symlink||
      !entry.uncompressedSize||entry.uncompressedSize>25000000){skipped++;continue}
   if(entry.encrypted)throw Error('ZIP protégé par mot de passe')
   if(files.length>=available)throw Error('Trop de justificatifs dans la sélection')
   if((total+=entry.uncompressedSize)>limit)throw Error('Plus de 100 Mo de justificatifs décompressés')
   report(name,files.length+1)
   const chunks=[]
   let size=0
   const output=new WritableStream({write(chunk){
    size+=chunk.byteLength
    if(size>entry.uncompressedSize)throw Error('Taille décompressée incorrecte')
    chunks.push(chunk)
   }})
   await entry.getData(output,{checkSignature:true})
   if(size!==entry.uncompressedSize)throw Error('Justificatif incomplet')
   let label=name,n=1
   while(names.has(label))label=name.replace(/(\.[^.]+)$/, ' ('+(++n)+')$1')
   names.add(label)
   files.push(new File(chunks,label,{type:mime[ext],lastModified:entry.lastModDate?.getTime()||file.lastModified}))
  }
  if(!files.length)throw Error('Aucun PDF, JPEG ou PNG exploitable')
  return {files,skipped}
 }finally{await reader.close()}
}
