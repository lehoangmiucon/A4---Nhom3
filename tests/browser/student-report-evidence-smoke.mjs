// Real report Blade and attachment picker; offline, with no submission to a server.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {mkdtempSync, writeFileSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join, resolve} from 'node:path';
import {pathToFileURL} from 'node:url';

const dir = mkdtempSync(join(tmpdir(), 'helpdesk-required-evidence-'));
const php = String.raw`<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:' || config('database.connections.sqlite.url')) throw new LogicException('Unsafe database');
Illuminate\Support\Facades\Http::preventStrayRequests();
$categories = [(object)['id'=>3,'name'=>'Máy chiếu']];
$result=[];
foreach (['student','teacher'] as $role) {
  $currentUser=new App\Models\User(['name'=>'Report QA','email'=>'qa@example.invalid','role'=>$role]);
  $currentUser->id=73;
  auth()->setUser($currentUser);
  $result[$role]=view('customer.portal',compact('currentUser','categories'))->render();
}
echo json_encode($result);
`;
const fixtures = JSON.parse(execFileSync('php', [], {input:php,encoding:'utf8',windowsHide:true,env:{...process.env,
  APP_ENV:'testing',APP_CONFIG_CACHE:join(dir,'no-cache.php'),DB_CONNECTION:'sqlite',DB_DATABASE:':memory:',DB_URL:'',
  APP_URL:'https://helpdesk.invalid',SESSION_DRIVER:'array',CACHE_STORE:'array',MAIL_MAILER:'array'}}));

function verify(role, fallback) {
  const NativeTransfer=window.DataTransfer;
  if (fallback) window.DataTransfer=function(){throw Error('No DataTransfer support');};
  window.addEventListener('load',()=>{
    const out=document.getElementById('qa-result');
    try {
      const input=document.getElementById('attachment'), form=input.form;
      const check=(ok,message)=>{if(!ok) throw Error(message);};
      check(input.required===(role==='student'),'Wrong role requirement');
      check(!input.disabled,'Unsupported preview disabled the required uploader');
      for (const control of form.querySelectorAll('[required]')) {
        if (control===input) continue;
        if (control.type==='checkbox') control.checked=true;
        else if (control.tagName==='SELECT') {
          control.disabled=false;control.add(new Option('QA selection','qa'));control.value='qa';
        } else control.value='QA issue description';
      }
      let submissions=0;
      form.addEventListener('submit',event=>{event.preventDefault();submissions++;});
      form.requestSubmit();
      check(submissions===(role==='student'?0:1),'Missing photo submission policy failed');
      const initial=submissions;
      const bytes=Uint8Array.from(atob('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a9uoAAAAASUVORK5CYII='),c=>c.charCodeAt(0));
      const transfer=new NativeTransfer();transfer.items.add(new File([bytes],'evidence.png',{type:'image/png'}));
      input.files=transfer.files;input.dispatchEvent(new Event('change',{bubbles:true}));
      check(input.files.length===1 && input.checkValidity(),'Valid selection lost');
      form.requestSubmit();check(submissions===initial+1,'Complete report cannot be submitted');
      check(form.querySelector('#description').value==='QA issue description','Draft was lost');
      if (!fallback) {
        document.querySelector('.attachment-preview-remove').click();
        check(input.files.length===0,'Removing photo did not clear upload');
        form.requestSubmit();
        check(submissions===initial+1+(role==='student'?0:1),'Removing last photo bypassed requirement');
        const oversized=new NativeTransfer();oversized.items.add(new File([new Uint8Array(5*1024*1024+1)],'large.png',{type:'image/png'}));
        input.files=oversized.files;input.dispatchEvent(new Event('change',{bubbles:true}));
        check(input.files.length===0,'Oversized photo kept');
        if(role==='student') check(!input.checkValidity(),'Rejected oversized image counted as evidence');
      }
      out.textContent='OK';
    } catch(error) {out.textContent=String(error);}
  });
}
for (const [role,source] of Object.entries(fixtures)) for (const width of [390,1440]) for (const fallback of [false,true]) {
  let html=source.replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi,'');
  html=html.replace('<head>','<head><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; script-src \'unsafe-inline\' file:; style-src \'unsafe-inline\' file:; img-src data: blob: file:">'
    +'<script>('+verify.toString()+')('+JSON.stringify(role)+','+fallback+');</script>');
  html=html.replace('</body>','<output id="qa-result">WAITING</output><script src="'+pathToFileURL(resolve('public/customer/assets/js/portal-attachments.js')).href+'"></script></body>');
  const file=join(dir,role+'-'+width+'-'+fallback+'.html');writeFileSync(file,html);
  const dom=execFileSync(process.env.CHROME_PATH||'C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless','--disable-gpu','--no-first-run','--disable-background-networking','--disable-sync','--host-resolver-rules=MAP * ~NOTFOUND','--user-data-dir='+join(dir,'profile'),'--window-size='+width+',900','--virtual-time-budget=1800','--dump-dom',pathToFileURL(file).href],{encoding:'utf8',windowsHide:true,timeout:25000,maxBuffer:2000000,stdio:['ignore','pipe','pipe']});
  assert.equal(dom.match(/<output id="qa-result">([^<]*)<\/output>/)?.[1],'OK',`${role} ${width}px fallback=${fallback}`);
  console.log('PASS required evidence',role,width+'px','native fallback='+fallback);
}
