// SPDX-License-Identifier: GPL-3.0-or-later
import {test} from 'node:test';
import assert from 'node:assert/strict';
import {setTimeout as delay} from 'node:timers/promises';
import {downloadBatch,downloadFile} from '../dolidriveconnect/js/drive.js';

const batch = Array.from({length:9}, (_,i) => ({id:String(i),name:i+'.pdf',mimeType:'application/pdf',
    size:'5',version:'1',status:'CheckedFile',capabilities:{canDownload:true}}));
const original = fetch;
function simulate(t, media, expired=false) {
    t.after(()=>{globalThis.fetch=original});
    globalThis.fetch=async (url, options)=>{
        const id=Number(url.pathname.split('/').pop());
        if (expired && options.headers.Authorization==='Bearer old') return Response.json({}, {status:401});
        if (url.searchParams.has('alt')) return new Response(await media(id));
        return Response.json(batch[id]);
    };
}
test('three concurrent transfers, ordered delivery, progress after verification',async t=>{
    let active=0,peak=0;
    const finished=[],progress=[];
    simulate(t,async i=>{
        peak=Math.max(peak,++active);
        await delay([180,160,140][i%3]);
        active--;
        finished.push(i);
        return '%PDF-';
    });
    let start=performance.now();
    for(const item of batch) await downloadFile(item,'token',10);
    const serial=performance.now()-start;
    finished.length=0;
    start=performance.now();
    const files=await downloadBatch(batch,async()=>({access:'token'}),10,n=>progress.push(n));
    const parallel=performance.now()-start;
    console.log({serial,parallel,peak});
    assert.equal(peak,3);
    assert.notEqual(finished[0],0);
    assert.deepEqual(files.map(f=>f.name),batch.map(i=>i.name));
    assert.deepEqual(progress,[0,1,2,3,4,5,6,7,8,9]);
});
test('simultaneous 401s share a refresh',async t=>{
    let count=0;
    simulate(t,async()=>'%PDF-',true);
    const files=await downloadBatch(batch,async renew=>{
        if(renew){count++;await delay(15)}
        return {access:renew?'new':'old'};
    },10,()=>{});
    assert.equal(count,1);
    assert.equal(files.length,9);
});
test('invalid content stops queue and reports the failing item only',async t=>{
    let failed,active=0;
    const started=[];
    simulate(t,async i=>{
        started.push(i);
        active++;
        await delay(i===1?1:40);
        active--;
        return i===1?'xxxxx':'%PDF-';
    });
    await assert.rejects(downloadBatch(batch,async()=>({access:'token'}),10,()=>{},i=>{failed=i}),/Mismatch/);
    assert.equal(active,0);
    assert.equal(failed,batch[1]);
    assert.deepEqual(started.sort(),[0,1,2]);
});
