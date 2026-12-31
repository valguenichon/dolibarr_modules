# SPDX-License-Identifier: GPL-3.0-or-later
# Offline browser integration. Requires PHP CLI, Chromium and Python Playwright.
from playwright.sync_api import sync_playwright
from pathlib import Path
from urllib.parse import urlparse
import json,html,subprocess,os,shutil
os.chdir(Path(__file__).resolve().parents[1] / 'dolidriveconnect')
source=Path('picker/index.php').read_text()
template="""<?php
$embedded=true;$request='abc';$trial='';$locale='fr';
$rules=json_decode('RULES',true);
$esc=fn($v)=>htmlspecialchars($v,ENT_QUOTES);
$tr=fn($k)=>$k;
$langs=new class{function transnoentitiesnoconv($k){return $k;}};
function getNonce(){return 'test';}
function getDolGlobalInt($x){return 1;}
function newToken(){return 'csrf';}
function dol_buildpath($s,$n){return $s;}
"""+source[source.index('$messages = [];'):source.rindex('<?php')]
mock="""const realFetch=window.fetch;
window.fetch=async (url,options)=>{
 if (parent.streaming && String(url).includes('/files/a?') && String(url).includes('alt=media')) {
   await new Promise(resolve=>setTimeout(resolve,300));
   parent.slowStarted=true;
 }
 return realFetch(url,options);
};
class Builder{
setAppId(){return this}setDeveloperKey(){return this}setOAuthToken(){return this}
setOrigin(){return this}setLocale(){return this}setTitle(){return this}
addView(){return this}enableFeature(){return this}setMaxItems(n){this.limit=n;return this}
setCallback(f){this.cb=f;return this}build(){return this}dispose(){}
setVisible(){parent.limit=this.limit;parent.hiddenReview=!document.querySelector('#selection').offsetWidth;
const d=parent.document.querySelector('dialog'), f=d.querySelector('iframe');
parent.clean=d.childElementCount===1 && f.offsetWidth===parent.innerWidth && f.offsetHeight===parent.innerHeight
 && [d,f,document.body,document.documentElement].every(e=>getComputedStyle(e).backgroundColor==='rgba(0, 0, 0, 0)')
 && document.querySelector('#direct-progress')?.hidden && !document.querySelector('header').offsetHeight;
this.cb({action:'loaded'});setTimeout(()=>this.cb(RESPONSE),20)}}
window.gapi={load:(n,o)=>o.callback()};window.google={picker:{DocsView:class{setIncludeFolders(){return this}setSelectFolderEnabled(){return this}setMode(){return this}},PickerBuilder:Builder,ViewId:{},Feature:{},DocsViewMode:{},Action:{CANCEL:'cancel',PICKED:'picked'}}};"""
def route(r):
 u=urlparse(r.request.url)
 path=u.path
 if path=='/':
  return r.fulfill(content_type='text/html',body="""<form><input type=hidden name=token><button disabled type=button data-ddc-v1=abc data-ddc-error=fail data-ddc-close=close data-ddc-page=/picker/index.php data-ddc-policy='"""+html.escape(json.dumps(policy))+"""'>Drive</button></form>
<script type=module src="/js/api.js"></script><script>
window.events=[];window.cache=[];window.log=[];let b=document.querySelector('button');
b.addEventListener('dolidriveconnect:open',e=>{log.push('open'); if(window.veto)e.preventDefault()});
b.addEventListener('dolidriveconnect:file',e=>{
 const d=e.detail;
 cache[d.index]=d.file;
 events.push([d.version,d.index,d.total,d.file.name,!!window.slowStarted,Object.keys(d).sort()]);
 if(window.stopEarly)document.querySelector('iframe').contentDocument.getElementById('direct-cancel').click();
});
b.addEventListener('dolidriveconnect:result',e=>{let d=e.detail;
window.same=d.files.every((f,i)=>cache[i]===f);log.push([d.status,d.files.map(f=>f.name),Object.keys(d).sort(),d.version])})
</script>""")
 if path=='/picker/index.php':return r.fulfill(content_type='text/html',body=frame)
 if path.endswith('/session.php'):return r.fulfill(json={'csrf':'new','key':'k','access':'mock','appId':'123'})
 if u.netloc=='apis.google.com':return r.fulfill(content_type='application/javascript',body=mock.replace('RESPONSE',json.dumps(result)))
 if u.netloc.endswith('googleapis.com'):
  headers={'Access-Control-Allow-Origin':'*','Access-Control-Allow-Headers':'authorization','Access-Control-Allow-Methods':'GET, OPTIONS'}
  if r.request.method=='OPTIONS':return r.fulfill(headers=headers)
  i=path.split('/')[-1]
  if 'alt=media' in u.query:
   downloaded.append(i)
   return r.fulfill(headers=headers,body='xxxxx' if (case=='bad' and i=='b') or (case in ['streamBad','reviewBad'] and i=='a') else '%PDF-')
  return r.fulfill(headers=headers,json={'id':i,'name':i+('.exe' if case=='ext' else '.pdf'),'version':'1','mimeType':'application/pdf','size':'5','capabilities':{'canDownload':True}})
 if path.endswith(('.js','.css')):return r.fulfill(path=path.replace('/dolidriveconnect','').lstrip('/'))
 return r.abort()
with sync_playwright() as pw:
 browser=pw.chromium.launch(executable_path=shutil.which('chromium'))
 page=browser.new_page()
 page.on('pageerror',lambda e: print('error',e))
 page.on('console',lambda m:print(m.text[:160]))
 page.route('**/*',route)
 for case in ['veto','pickerError','ok','cancel','bad','ext','total','duplicate','invalid','count','classic','absent','stream','reviewStream','streamBad','reviewBad','streamCancel','streamTotal']:
  page.set_viewport_size(dict(width=390,height=844) if case in ['cancel','ext'] else dict(width=1440,height=900))
  streaming=case.startswith(('stream','review'))
  downloaded=[]
  policy=dict(label='RA',accept=['pdf'],maxFiles=2,maxFileBytes=20,maxTotalBytes=9 if case in ('total','streamTotal') else 20,directPicker=case!='classic' and not case.startswith('review'))
  if streaming:policy['progressive']=True
  if case=='absent':del policy['directPicker']
  frame=subprocess.check_output([os.getenv('PHP_BIN','php')],input=template.replace('RULES',json.dumps(policy)).encode())
  result=dict(action={'cancel':'cancel','pickerError':'error'}.get(case,'picked'),docs=[{'id':i} for i in {'duplicate':['a','a'],'invalid':['a','!'],'count':['a','b','c']}.get(case,['a','b'])])
  page.goto('https://ddc.test/')
  page.evaluate('window.streaming='+json.dumps(streaming))
  page.evaluate('window.stopEarly='+json.dumps(case=='streamCancel'))
  page.evaluate('window.veto='+json.dumps(case=='veto'))
  page.locator('button').click(timeout=3000)
  if case=='veto':
   assert page.evaluate('log')==['open'] and not page.locator('dialog').count()
   continue
  if not policy.get('directPicker'):
   f=page.frame_locator('iframe')
   f.locator('#browse').click(timeout=3000)
   f.locator('#deliver').click(timeout=3000)
  page.wait_for_function('log.length===2',timeout=4000)
  status='ok' if case in ['ok','classic','absent','stream','reviewStream'] else 'cancel' if case in ('cancel','streamCancel') else 'error'
  if case=='streamCancel':page.wait_for_timeout(400)
  events=page.evaluate('events')
  print(case,status,events)
  expected=[]
  keys=['file','index','total','version']
  if streaming and case!='streamTotal':
   expected.append([1,1,2,'b.pdf',False,keys])
   if status=='ok':
    expected.append([1,0,2,'a.pdf',True,keys])
    assert page.evaluate('same')
  assert events==expected
  assert page.evaluate('log')==['open',[status,['a.pdf','b.pdf'] if status=='ok' else [],['error','files','status','version'],1]]
  assert bool(page.evaluate('clean'))==bool(policy.get('directPicker'))
  assert page.evaluate('hiddenReview')==bool(policy.get('directPicker'))
  assert page.evaluate('limit')==(2 if policy.get('directPicker') else 100)
  assert not page.locator('dialog').count() and page.locator('input').input_value()=='new'
  if case=='bad':assert downloaded==['a','b']
 browser.close()
