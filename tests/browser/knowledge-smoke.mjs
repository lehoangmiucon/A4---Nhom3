// Render real authenticated Blade responses in SQLite :memory:. Only local static assets are served.
import {execFileSync, spawn} from 'node:child_process'
import {mkdtempSync, readFileSync, writeFileSync} from 'node:fs'
import {join, resolve, sep} from 'node:path'
import {tmpdir} from 'node:os'
import {createServer} from 'node:http'
import assert from 'node:assert/strict'

const dir = mkdtempSync(join(tmpdir(), 'helpdesk-kb-'))
const profile = join(dir, 'chrome')
execFileSync('php', ['vendor/bin/phpunit', '--filter', 'test_room_picker_and_handoff_render_each_role'], {
    windowsHide: true, env: {...process.env, KB_BROWSER_FIXTURES: dir},
})
const root = resolve('public')
const fixtures = ['finish', 'history', 'closed', 'complete', 'incomplete', 'user', 'step', 'staff', 'admin', 'review', 'portal']
let closed
const server = createServer((req, res) => {
    const path = new URL(req.url, 'http://localhost').pathname
    const name = path.split('/').pop()
    if (fixtures.includes(name)) {
        const html = readFileSync(join(dir, name+'.html'), 'utf8').replaceAll('http://localhost/', '/')
            .replaceAll('http:\\/\\/localhost',url).replace(/<link[^>]+https:\/\/[^>]+>/g, '')
            .replaceAll('href="assets/', 'href="/'+(['finish','complete'].includes(name)?'staff':'customer')+'/assets/')
            .replaceAll('src="assets/', 'src="/'+(['finish','complete'].includes(name)?'staff':'customer')+'/assets/')
            .replace('<head>', '<head><meta http-equiv="Content-Security-Policy" content="default-src \'self\' data: blob: \'unsafe-inline\';connect-src \'self\'">')
        res.setHeader('Content-Type', 'text/html; charset=utf-8')
        return res.end(html)
    }
    if (path.startsWith('/api/')) {
        if (path.match(/^\/api\/tickets\/\d+\/attachments\/\d+$/)) {
            res.setHeader('Content-Type', 'image/png')
            return res.end(readFileSync(join(root,'shared/images/helpdesk-logo.png')))
        }
        res.setHeader('Content-Type', 'application/json')
        if (req.method === 'POST' && path.endsWith('/77/messages')) {
            return res.end(JSON.stringify({data:{id:101,sender_type:'user',body:'Thử nghiệm'},
                assistant:{id:102, sender_type:'assistant', body:'Chọn HDMI 1', metadata:{knowledge:{
                    lines:[0], devices:[{id:1,name:'Epson'}], room_id:1, guide_id:1, equipment_id:1,
                }}}}))
        }
        if (req.method === 'POST' && path.endsWith('/77/close')) {
            let body = ''
            req.on('data', chunk => body+=chunk)
            req.on('end',()=>{closed=JSON.parse(body);res.end('{"status":"RESOLVED"}')})
            return
        }
        const data = path.includes('/rooms') ? [{id:1, code:'H302', name:'H302', building:{id:1,code:'H',name:'Dãy H',campus_id:1,campus:{name:'Cơ sở 1'}}}] :
            path.endsWith('/chat/assistant') && req.method === 'POST' ? {id:77,type:'assistant',status:'ACTIVE',name:'Trợ lý'} : []
        return res.end(JSON.stringify({data, session: {id:77,type:'assistant',status:'ACTIVE',name:'Trợ lý'}}))
    }
    const file = resolve(root, '.'+path)
    const mime = {js:'text/javascript',css:'text/css',png:'image/png',woff2:'font/woff2',svg:'image/svg+xml',ico:'image/x-icon'}[path.split('.').pop()]
    if (mime && file.startsWith(root+sep)) {
        try { const data=readFileSync(file); res.setHeader('Content-Type',mime); return res.end(data) } catch {}
    }
    res.writeHead(404).end()
})
await new Promise(ok => server.listen(0,'127.0.0.1',ok))
const url = 'http://127.0.0.1:'+server.address().port
const chrome=spawn(process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless=new','--no-first-run','--disable-extensions','--disable-background-networking','--disable-gpu','--remote-debugging-pipe','--user-data-dir='+profile,'--hide-scrollbars','about:blank'],{stdio:['ignore','ignore','pipe','pipe','pipe'],windowsHide:true})
let seq=0,buffer='',sessionId,pending={},logs=''
chrome.stderr.on('data',c=>logs+=c)
chrome.on('exit',()=>{if(Object.keys(pending).length){console.error(logs.slice(-500));server.closeAllConnections();server.close();process.exitCode=1}})
chrome.stdio[4].setEncoding('utf8')
chrome.stdio[4].on('data',c=>{buffer+=c;while(buffer.includes('\0')){let i=buffer.indexOf('\0'),v=JSON.parse(buffer.slice(0,i));buffer=buffer.slice(i+1);if(pending[v.id]){pending[v.id](v);delete pending[v.id]}}})
const send=(method,params={})=>new Promise((ok,no)=>{let id=++seq;pending[id]=v=>v.error?no(Error(JSON.stringify(v.error))):ok(v.result);chrome.stdio[3].write(JSON.stringify({id,method,params,sessionId})+'\0')})
const evaluate=async expression=>{let v=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(v.exceptionDetails)throw Error(v.exceptionDetails.exception?.description||v.exceptionDetails.text);return v.result.value}
const resize=(width,height)=>send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:false})
const wait=ms=>new Promise(r=>setTimeout(r,ms))

try {
    const {targetId} = await send('Target.createTarget',{url:'about:blank'})
    sessionId = (await send('Target.attachToTarget',{targetId,flatten:true})).sessionId
    await send('Page.enable')
    await send('Page.addScriptToEvaluateOnNewDocument',{source:
        'window.errors=[];window.addEventListener("error",e=>errors.push(e.message));window.addEventListener("unhandledrejection",e=>errors.push(String(e.reason)))'})
    for (const width of [1440,390]) {
        await resize(width, width === 390 ? 844 : 990)
        for (const name of fixtures) {
            await send('Page.navigate',{url:url+'/test/'+name+(name==='finish'?'?ticket=1':'')})
            for (let i=0;i<60;i++) {
                await wait(50)
                if (await evaluate("location.pathname==='/test/"+name+"' && document.readyState==='complete'")) break
            }
            await evaluate('document.fonts.ready.then(()=>true)')
            await wait(180)
            const stats = await evaluate("({width:document.documentElement.scrollWidth,errors:window.errors,title:document.querySelector('h1')?.textContent})")
            console.log(name,width,stats)
            const shot = await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true})
            writeFileSync(join(dir,name+'-'+width+'.png'),Buffer.from(shot.data,'base64'))
            assert(stats.title)
            assert.deepEqual(stats.errors, [])
            assert(stats.width <= width+1)
            if (name==='finish') {
                const result = await evaluate(`(async () => {
                    const calls = []
                    let reloads = 0
                    window.HelpdeskFeedback.reload = () => {reloads++}
                    window.fetch = async (url, opts) => {
                        calls.push([url.pathname, opts.body.get('status'), [...opts.body.keys()].sort()])
                        if (opts.body.get('status')==='in_progress') return Response.json({data:{status:'in_progress'}})
                        return Response.json({message: 'Kiểm tra lại'}, {status:422})
                    }
                    const steps = document.querySelector('[name=knowledge_steps]')
                    const check = document.querySelector('[name=knowledge_check]')
                    const photo = document.querySelector('#evidence')
                    const form = steps.form
                    form.requestSubmit()
                    const mandatory = [steps,check,photo].every(field=>field.required && field.form===form)
                    steps.value = 'Chọn lại mạng Wi-Fi'
                    check.value = 'In được trang thử'
                    for (const field of [steps,check]) field.dispatchEvent(new Event('input',{bubbles:true}))
                    form.requestSubmit()
                    const transfer = new DataTransfer()
                    transfer.items.add(new File(['sample'], 'photo.png', {type:'image/png'}))
                    photo.files = transfer.files
                    photo.dispatchEvent(new Event('change'))
                    form.requestSubmit()
                    const note = document.querySelector('#progress')
                    note.closest('details').open = true
                    note.value = 'Đang kiểm tra'
                    note.form.requestSubmit()
                    await new Promise(resolve=>setTimeout(resolve,120))
                    return {mandatory,calls,reloads,retained:steps.value,feedback:form.querySelector('[data-api-feedback]').textContent}
                })()`)
                assert.deepEqual(result, {mandatory:true,reloads:0,retained:'Chọn lại mạng Wi-Fi',feedback:'Kiểm tra lại',calls:[
                    ['/api/staff/tickets/1/status','resolved',['attachments[]','knowledge_check','knowledge_steps','status']],
                    ['/api/staff/tickets/1/status','in_progress',['note','status']],
                ]})
                assert.deepEqual(await evaluate('window.errors'),[])
            }
            if (name==='complete') {
                assert.equal(await evaluate("document.querySelector('[name=knowledge_steps]').form.method"), 'post')
                assert.equal(await evaluate("document.querySelector('[name=knowledge_steps]').form.hasAttribute('data-api-endpoint')"), false)
            }
            if (name==='history') {
                assert.match(await evaluate("document.querySelector('.kb-cases a').href"), /customer\/ticket-detail\?ticket=\d+#knowledge-status/)
                assert.equal(await evaluate("document.body.innerText.includes('ddaqx xong')"), false)
            }
            if (name==='user') {
                await evaluate("document.querySelector('[data-kb-chat]').click()")
                await wait(450)
                assert.match(await evaluate("document.querySelector('#chat-message-input').value"),/H302/)
                closed = null
                await evaluate("document.querySelector('#chat-composer').requestSubmit()")
                await wait(350)
                assert.match(await evaluate("document.querySelector('.chat-ticket-link')?.href || ''"),/knowledge.*guide=1/)
                await evaluate("document.querySelector('[data-ai=RESOLVED]').click()")
                await evaluate("document.querySelector('.kb-solution-dialog select').value='1'; document.querySelector('.kb-solution-dialog input').click(); document.querySelector('.kb-solution-dialog button').click()")
                await wait(320)
                assert.equal(closed?.knowledge_message,102)
                assert.equal(closed?.knowledge_line,'0')
                assert.deepEqual(await evaluate("window.errors"),[])
            }
            if (name==='portal') {
                assert.equal(await evaluate("document.querySelector('#room-id').value"),'1')
                assert.match(await evaluate("document.querySelector('#description').value"),/Source/)
            }
        }
    }
} finally {
    console.log('Screenshots',dir)
    chrome.kill()
    server.closeAllConnections()
    server.close()
}
