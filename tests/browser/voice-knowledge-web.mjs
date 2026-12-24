// Real browser, Laravel HTTP kernel and SQLite :memory:. Substitute only the
// external Voice connection and microphone with two deterministic turns.
import assert from 'node:assert/strict'
import {spawn} from 'node:child_process'
import {mkdtempSync,readFileSync,writeFileSync} from 'node:fs'
import {createServer} from 'node:http'
import {tmpdir} from 'node:os'
import {join,resolve,sep} from 'node:path'
import {createInterface} from 'node:readline'
import {setTimeout as delay} from 'node:timers/promises'

const dir = mkdtempSync(join(tmpdir(),'kb-voice-web-'))
const root = resolve('public')
const requests = []
const replies = []
const server = createServer(async (req,res) => {
    if (req.headers.host !== host || (req.headers.origin && req.headers.origin !== url)) return res.writeHead(403).end()
    const path = new URL(req.url,url).pathname
    const mime = {js:'text/javascript',css:'text/css',png:'image/png',woff2:'font/woff2',svg:'image/svg+xml',ico:'image/x-icon'}[path.split('.').pop()]
    const file = resolve(root,'.'+path)
    if (mime && file.startsWith(root+sep)) {
        try {const content=readFileSync(file);return res.writeHead(200,{'Content-Type':mime}).end(content)} catch {}
    }
    if (!/^\/(auth\/login|login|logout|customer\/knowledge|admin\/pages\/knowledge|api\/chat\/(assistant|conversations(\/\d+\/(messages|knowledge|close|voice(\/[\w-]+\/(turns|end|rooms))?))?))$/.test(path)) {
        return res.writeHead(404).end()
    }
    let body = ''
    req.setEncoding('utf8')
    for await (const chunk of req) body += chunk
    const result = await new Promise(ok => {
        replies.push(ok)
        php.stdin.write(JSON.stringify({url:req.url, method:req.method, headers:req.headers, body})+'\n')
    })
    requests.push([req.method,path.replace(/\/voice\/[\w-]+\//,'/voice/*/'),result.status])
    res.writeHead(result.status,{'Content-Type':result.contentType || 'text/plain','Set-Cookie':result.cookies,
        'Content-Security-Policy':"default-src 'self' data: 'unsafe-inline'; connect-src 'self'"})
    res.end(Buffer.from(result.body,'base64'))
})
await new Promise(ok => server.listen(0,'127.0.0.1',ok))
const host='127.0.0.1:'+server.address().port
const url='http://'+host
const php=spawn('php',['tests/browser/voice-knowledge-web.php'],{windowsHide:true,stdio:['pipe','pipe','inherit'],
    env:{...process.env,APP_ENV:'testing',APP_URL:url,APP_KEY:'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
        APP_CONFIG_CACHE:join(dir,'config.php'),APP_ROUTES_CACHE:join(dir,'routes.php'),APP_DEBUG:'false',
        DB_CONNECTION:'sqlite',DB_DATABASE:':memory:',DB_URL:'',CACHE_STORE:'array',SESSION_DRIVER:'array',SESSION_DOMAIN:'null',
        SESSION_SECURE_COOKIE:'false',SANCTUM_STATEFUL_DOMAINS:host,MAIL_MAILER:'array',BROADCAST_CONNECTION:'null',BCRYPT_ROUNDS:'4'}})
createInterface({input:php.stdout}).on('line',line=>replies.shift()(JSON.parse(line)))
const chrome=spawn(process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe',
    ['--headless=new','--no-first-run','--disable-extensions','--disable-background-networking','--disable-gpu',
        '--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE 127.0.0.1','--remote-debugging-pipe','--user-data-dir='+join(dir,'profile'),'about:blank'],
    {stdio:['ignore','ignore','ignore','pipe','pipe'],windowsHide:true})
let id=0,buffer='',sessionId
const callbacks=new Map()
chrome.stdio[4].setEncoding('utf8')
chrome.stdio[4].on('data',chunk=>{
    buffer+=chunk
    while(buffer.includes('\0')) {
        const end=buffer.indexOf('\0')
        const msg=JSON.parse(buffer.slice(0,end))
        buffer=buffer.slice(end+1)
        callbacks.get(msg.id)?.(msg)
        callbacks.delete(msg.id)
    }
})
const send=(method,params={})=>new Promise((ok,no)=>{
    const n=++id
    const timer=setTimeout(()=>no(Error('Timeout '+method)),15000)
    callbacks.set(n,v=>{clearTimeout(timer);v.error?no(Error(v.error.message)):ok(v.result)})
    chrome.stdio[3].write(JSON.stringify({id:n,method,params,sessionId})+'\0')
})
async function evaluate(expression) {
    const v = await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true})
    if(v.exceptionDetails) throw Error(v.exceptionDetails.exception?.description||v.exceptionDetails.text)
    return v.result.value
}
async function waitFor(expression) {
    for(let i=0;i<100;i++) {
        if(await evaluate(expression)) return
        await delay(60)
    }
    throw Error('Timeout '+expression+' '+await evaluate('document.querySelector("#chat-notice")?.innerText || document.title'))
}
async function visit(path) {
    await send('Page.navigate',{url:url+path})
    await waitFor('location.pathname === '+JSON.stringify(path.split('?')[0])+' && document.readyState === "complete"')
}
async function login(role) {
    await send('Network.clearBrowserCookies')
    await visit('/auth/login')
    const login = await evaluate('('+ (async role=>{
        const response = await fetch('/login',{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json',
            'X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},
            body:JSON.stringify({email:role+'@example.test',password:'password'})})
        return (await response.json()).user?.role
    }).toString()+')("'+role+'")')
    assert.equal(login,role)
}
async function screenshot(name) {
    writeFileSync(join(dir,name+'.png'),Buffer.from((await send('Page.captureScreenshot')).data,'base64'))
}
async function sampleCall() {
    const live = performance.getEntriesByType('resource').find(e=>e.name.includes('/voice/live.js'))
    const {LiveCall} = await import(live.name)
    LiveCall.prototype.start = async function() {
        this.id = await this.ui.conversation(this.abort.signal)
        this.path = '/conversations/'+this.id+'/voice'
        this.session = (await this.ui.request(this.path,{method:'POST'})).session
        const {rooms} = await this.ui.request(this.path+'/'+this.session+'/rooms',{method:'POST',
            headers:{'Content-Type':'application/json'},body:JSON.stringify({room_code:'H302'})})
        this.location = {confirmed:rooms[0],id:rooms[0].room_id,cancel(){}}
        this.started = true
        this.save('Máy in lỗi. PRIVATE_INPUT','Bạn kiểm tra máy chưa?\nChọn đúng hàng đợi in.\nLiên hệ private@example.test')
        this.save('Đã in được rồi.', 'Bạn còn cần hỗ trợ gì không?')
        window.turnsQueued = true
    }
    document.querySelector('#chat-composer .voice-start').click()
}
try {
    const {targetId} = await send('Target.createTarget',{url:'about:blank'})
    sessionId = (await send('Target.attachToTarget',{targetId,flatten:true})).sessionId
    await send('Page.enable')
    await send('Emulation.setDeviceMetricsOverride',{width:1280,height:850,deviceScaleFactor:1,mobile:false})
    await login('student')
    await visit('/customer/knowledge?open_chat=history')
    await waitFor('document.querySelector("#ai-new")?.getClientRects().length')
    await evaluate('document.querySelector("#ai-new").click()')
    await waitFor('document.querySelector("#chat-composer .voice-start:enabled")?.getClientRects().length')
    await evaluate('('+sampleCall.toString()+')()')
    await waitFor('window.turnsQueued')
    await evaluate('document.querySelector("#voice-end").click();document.querySelector("[data-choice=resolved]").click()')
    await waitFor('document.querySelector(".kb-solution-dialog[open]")')
    await evaluate('document.querySelector(".kb-solution-dialog [value=skip]").click()')
    await waitFor('document.querySelector("#ai-knowledge-result").innerText.includes("Chưa gửi")')
    await visit('/customer/knowledge?open_chat=history')
    await waitFor('document.querySelector(".ai-select.voice")?.getClientRects().length')
    const source = (await evaluate('document.querySelector(".ai-select.voice").innerText')).match(/#\d+/)?.[0]
    assert.ok(source, 'History must identify the Voice session')
    await evaluate('document.querySelector(".ai-select.voice").click()')
    await waitFor('document.querySelector("[data-ai=knowledge]")?.getClientRects().length')
    await evaluate('document.querySelector("[data-ai=knowledge]").click()')
    await waitFor('document.querySelector(".kb-solution-dialog[open]")')
    const options = await evaluate('[...document.querySelector(".kb-solution-dialog select").options].map(o=>o.text)')
    assert.ok(options.includes('Máy in'), 'Missing printer type must be available alongside existing devices')
    if (process.env.KB_PARTIAL_INVENTORY === '1') {
        assert.ok(options.some(item=>item.includes('Epson H302')))
        assert.ok(!options.includes('Máy chiếu'))
    }
    await evaluate('('+ (()=>{
        const dialog = document.querySelector('.kb-solution-dialog')
        const select = dialog.querySelector('select')
        select.value = [...select.options].find(o=>o.text==='Máy in').value
        dialog.querySelector('input').click()
    }).toString()+')()')
    assert.deepEqual(await evaluate('[...document.querySelectorAll(".kb-steps label")].map(l=>l.innerText.trim())'),['Chọn đúng hàng đợi in.'])
    await screenshot('selection')
    await evaluate('document.querySelector(".kb-solution-dialog [value=ok]").click()')
    await waitFor('document.querySelector("#ai-closed").innerText.includes("Cần bổ sung")')
    await screenshot('submitted')
    await login('admin')
    await visit('/admin/pages/knowledge')
    await waitFor('document.querySelector(".kb-tabs .chosen")?.innerText.includes("Cần bổ sung")')
    const row = await evaluate('document.querySelector("a.kb-line")?.innerText')
    assert.match(row,/Máy in/)
    assert.match(row,/H302/)
    assert.ok(row.includes('Trợ lý AI '+source))
    await screenshot('admin-list')
    await evaluate('document.querySelector("a.kb-line").click()')
    await waitFor('document.querySelector(".kb-pre")')
    const detail = await evaluate('document.body.innerText')
    assert.ok(detail.includes('Phiên trợ lý AI '+source))
    assert.match(detail,/Chọn đúng hàng đợi in\./)
    assert.doesNotMatch(detail,/PRIVATE_INPUT|private@example|Bạn còn cần hỗ trợ/)
    await screenshot('admin-detail')
    assert.equal(requests.filter(([method,path,status])=>method==='POST' && path.endsWith('/turns') && status===200).length,2)
    assert.equal(requests.filter(([method,path,status])=>method==='POST' && path.endsWith('/knowledge') && status===200).length,1)
    assert.deepEqual(requests.filter(([, ,status])=>status>=400),[])
    console.log('OK Chrome, Laravel web sessions, Voice to history to Admin. Screenshots',dir)
} finally {
    console.log(requests)
    chrome.kill()
    php.kill()
    server.closeAllConnections()
    server.close()
}
