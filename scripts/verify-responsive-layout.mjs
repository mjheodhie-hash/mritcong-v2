// Real Chromium viewport checks against a representative registration layout fixture,
// not a substitute for full running-application acceptance. No provider or DB access.
import { existsSync, readFileSync, readdirSync, mkdtempSync, rmSync } from 'node:fs';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
import { spawn } from 'node:child_process';
import { createServer } from 'node:http';
import assert from 'node:assert/strict';
const paths = [process.env.BROWSER_EXECUTABLE, '/usr/bin/chromium', '/usr/bin/google-chrome',
 ...[process.env.ProgramFiles,process.env['ProgramFiles(x86)'],process.env.LOCALAPPDATA].filter(Boolean).flatMap(p=>[join(p,'Google/Chrome/Application/chrome.exe'),join(p,'Microsoft/Edge/Application/msedge.exe')])];
const binary=paths.find(p=>p&&existsSync(p));
assert(binary,'Chrome, Edge or Chromium is required. Set BROWSER_EXECUTABLE to its local executable path.');
let css;
const source=process.argv.includes('--source-css');
if(source){
 css=readFileSync('resources/css/mritcong-public.css','utf8')+'\n'+readFileSync('resources/css/app.css','utf8').split('/* Phase 25: calm, consistent workspace surfaces')[1].replace(/^[^*]+\*\//,'');
}else{
 const assets='public/build/assets';
 assert(existsSync(assets),'Build frontend before running browser layout regression.');
 css=readdirSync(assets).filter(f=>f.endsWith('.css')).map(f=>readFileSync(join(assets,f),'utf8')).join('\n');
 assert(css.includes('.mrit-roster-preview'),'Compiled registration CSS missing.');
}
const html=readFileSync('tests/Browser/registration-layout.html','utf8').replace('<!-- APPLICATION CSS -->','<style>'+css+'</style>');
const server=createServer((req,res)=>{res.setHeader('Content-Type','text/html; charset=utf-8');res.end(html);});
await new Promise((resolve,reject)=>{server.once('error',reject);server.listen(0,'127.0.0.1',resolve);});
const profile=mkdtempSync(join(tmpdir(),'mrit-browser-'));
const args=['--headless=new','--disable-gpu','--no-first-run','--disable-extensions','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'];
if(process.platform==='linux'&&process.env.MRIT_BROWSER_NO_SANDBOX==='1')args.unshift('--no-sandbox');
let browser,ws;
try{
 browser=spawn(binary,args,{stdio:['ignore','ignore','pipe']});
 const endpoint=await new Promise((resolve,reject)=>{
  let buffer=''; const timer=setTimeout(()=>reject(Error('Browser debugging endpoint timed out.')),20000);
  browser.on('error',err=>{clearTimeout(timer);reject(err);});
  browser.on('exit',code=>{clearTimeout(timer);reject(Error('Browser exited: '+code));});
  browser.stderr.on('data',chunk=>{buffer+=chunk.toString();const m=buffer.match(/DevTools listening on ws:\/\/(127\.0\.0\.1:\d+)\//);if(m){clearTimeout(timer);resolve('http://'+m[1]);}});
 });
 const pages=await (await fetch(endpoint+'/json/list')).json();
 ws=new WebSocket(pages.find(p=>p.type==='page').webSocketDebuggerUrl);
 await new Promise((resolve,reject)=>{ws.addEventListener('open',resolve,{once:true});ws.addEventListener('error',reject,{once:true});});
 let next=0;const pending=new Map();
 ws.addEventListener('message',e=>{const msg=JSON.parse(e.data);const p=pending.get(msg.id);if(p){pending.delete(msg.id);clearTimeout(p.timer);msg.error?p.reject(Error(JSON.stringify(msg.error))):p.resolve(msg.result);}});
 const call=(method,params={})=>new Promise((resolve,reject)=>{const id=++next;const timer=setTimeout(()=>{pending.delete(id);reject(Error(method+' timeout'));},15000);pending.set(id,{resolve,reject,timer});ws.send(JSON.stringify({id,method,params}));});
 const evaluate=async expression=>{const result=await call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(result.exceptionDetails)throw Error(JSON.stringify(result.exceptionDetails));return result.result.value;};
 await call('Page.enable');
 for(const [width,height] of [[320,568],[360,800],[390,844],[430,932],[768,1024],[820,1180],[1024,768],[1440,900]]){
  await call('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:width<768});
  await call('Page.navigate',{url:'http://127.0.0.1:'+server.address().port+'/?w='+width});
  const result=await evaluate(`new Promise(resolve=>{const check=()=>{if(!document.querySelector('#consent')||!location.search.includes('w=${width}')){setTimeout(check,30);return;}requestAnimationFrame(()=>requestAnimationFrame(()=>{const filter=document.querySelector('.mrit-filter-details');filter.open=true;const status=document.querySelector('#fixture-status');status.value='pending';const pending=status.value==='pending';status.value='';const reset=status.value===''&&!status.selectedOptions[0].disabled;const bounds=[...document.querySelectorAll('.mrit-filter-details,.mrit-filter-fields,.mrit-choice-select,.mrit-record-filters,form,.mrit-public-card,.mrit-combobox-input,.mrit-roster-guide,.mrit-roster-preview,input[type=file],button[type=submit]')].map(e=>({tag:e.className||e.type,left:e.getBoundingClientRect().left,right:e.getBoundingClientRect().right}));const consent=document.querySelector('#consent'),submit=document.querySelector('button[type=submit]');const initiallyDisabled=submit.disabled;consent.click();const enabled=!submit.disabled;consent.click();const row=document.querySelector("#fixture-row-highlight tbody tr"),cells=[...row.cells];document.querySelector("#row-focus").focus({preventScroll:true});const rowColors=cells.map(c=>getComputedStyle(c).backgroundColor);const fullRow=rowColors[0]!=="rgba(0, 0, 0, 0)"&&rowColors.every(c=>c===rowColors[0]);resolve({fullRow,width:innerWidth,scroll:document.documentElement.scrollWidth,bounds,pending,reset,filterHeight:status.getBoundingClientRect().height,initiallyDisabled,enabled,disabledAgain:submit.disabled,cards:getComputedStyle(document.querySelector('.mrit-roster-preview td')).display==='grid'});}));};check();})`);
  assert.equal(result.width,width,'Wrong emulated width');
  assert(result.scroll<=width+1,JSON.stringify(result));
  assert(result.bounds.every(b=>b.left>=-1&&b.right<=width+1),JSON.stringify(result));
  assert.equal(result.cards,width<768,'Roster preview layout mismatch');
  assert(result.fullRow,'Full-row highlight, including first cell, failed');
  assert(result.pending&&result.reset&&result.filterHeight>=43.5,'Compact filter fixture failed');
  assert(result.initiallyDisabled&&result.enabled&&result.disabledAgain,'Fixture agreement interaction failed');
  console.log('PASS browser layout fixture '+width+'x'+height+' ('+(result.cards?'roster cards':'table')+')');
 }
 console.log('Eight Chromium fixture viewports passed; '+(source?'source CSS':'compiled CSS')+'. Full live React/Laravel workflow testing remains required.');
}finally{
 ws?.close();
 if(browser){browser.kill();await Promise.race([new Promise(resolve=>browser.once('exit',resolve)),new Promise(resolve=>setTimeout(resolve,1500))]);}
 server.close();
 try{rmSync(profile,{recursive:true,force:true,maxRetries:3,retryDelay:150});}catch{}
}
