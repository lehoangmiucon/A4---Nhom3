// Render real authenticated Blade responses in SQLite :memory:. Only local static assets are served.
import {execFileSync, spawn} from 'node:child_process'
import {mkdtempSync, readFileSync, writeFileSync} from 'node:fs'
import {join, resolve, sep} from 'node:path'
import {tmpdir} from 'node:os'
import {createServer} from 'node:http'
import assert from 'node:assert/strict'

const dir = mkdtempSync(join(tmpdir(), 'helpdesk-kb-'))
const profile = join(dir, 'chrome')
const fixtureTests = ['test_room_picker_and_handoff_render_each_role', 'test_staff_completion_can_clear_a_retired_device_without_a_replacement', 'test_knowledge_report_without_device_preserves_search_symptom']
execFileSync('php', ['vendor/bin/phpunit', '--filter', fixtureTests.join('|'), '--do-not-cache-result'], {
    windowsHide: true, env: {...process.env, KB_BROWSER_FIXTURES: dir},
})
const root = resolve('public')
const fixtures = ['finish', 'retired', 'history', 'closed', 'complete', 'incomplete', 'user', 'step', 'staff', 'admin', 'review', 'published-list', 'published-detail', 'portal', 'portal-room', 'staff-portal', 'staff-notifications', 'staff-index', 'staff-schedule', 'staff-inbox', 'staff-reports', 'staff-customer-index']
const queries = {finish:'?ticket=1', retired:'?ticket=1', 'portal-room':'?room_id=1&symptom='+encodeURIComponent('Máy chiếu hiện "No Signal"'), 'staff-portal':'?room_code=H302'}
let closed
let submitted
const resolvedVoice = {id:78, type:'assistant', title:'Máy in', status:'RESOLVED', channel:'voice', last_activity_at:'2026-12-24T07:45:47Z'}
let holdRooms
const server = createServer((req, res) => {
    const path = new URL(req.url, 'http://localhost').pathname
    const name = path.split('/').pop()
    if (fixtures.includes(name)) {
        const html = readFileSync(join(dir, name+'.html'), 'utf8').replaceAll('http://localhost/', '/')
            .replaceAll('http:\\/\\/localhost',url).replace(/<link[^>]+https:\/\/[^>]+>/g, '')
            .replaceAll('href="assets/', 'href="/'+(['finish','retired','complete','staff-index','staff-schedule','staff-inbox'].includes(name)?'staff':'customer')+'/assets/')
            .replaceAll('src="assets/', 'src="/'+(['finish','retired','complete','staff-index','staff-schedule','staff-inbox'].includes(name)?'staff':'customer')+'/assets/')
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
        if (path.endsWith('/78/messages')) {
            return res.end(JSON.stringify({session:resolvedVoice, data:[
                {id:110, sender_type:'assistant', body:'Chọn máy in.\nChọn hàng đợi in.', metadata:{source:'voice'}},
                {id:111, sender_type:'assistant', body:'Bạn còn câu hỏi nào không?', metadata:{source:'voice'}},
            ]}))
        }
        if (req.method === 'GET' && path.endsWith('/knowledge')) {
            const voice = path.endsWith('/78/knowledge')
            return res.end(JSON.stringify({submitted:false, data:{room_id:1,room_label:'Phòng H302',
                devices:voice ? [] : [{id:1,name:'Epson'}],categories:voice ? [{id:4,name:'Máy in'}] : [],
                steps:voice ? [{message_id:110,line:0,text:'Chọn máy in.'},{message_id:110,line:1,text:'Chọn hàng đợi in.'}]
                    : [{message_id:102,line:0,text:'Chọn HDMI 1'}]}}))
        }
        if (req.method === 'POST' && (path.endsWith('/77/close') || path.endsWith('/78/knowledge'))) {
            let body = ''
            req.on('data', chunk => body+=chunk)
            req.on('end',()=>{
                if (path.endsWith('/close')) closed = JSON.parse(body)
                else submitted = JSON.parse(body)
                res.end(JSON.stringify({status:'RESOLVED',submitted:true,message:path.endsWith('/close') ? 'Đã gửi · Chờ duyệt' : 'Đã gửi · Cần bổ sung'}))
            })
            return
        }
        if (path.endsWith('/chat/assistant') && req.method === 'GET') return res.end(JSON.stringify({data:[resolvedVoice]}))
        const data = path.includes('/rooms') ? [{id:1, code:'H302', name:'H302', building:{id:1,code:'H',name:'Dãy H',campus_id:1,campus:{name:'Cơ sở 1'}}}] :
            path.endsWith('/chat/assistant') && req.method === 'POST' ? {id:77,type:'assistant',status:'ACTIVE',name:'Trợ lý'} : []
        const reply = () => res.end(JSON.stringify({data, session: {id:77,type:'assistant',status:'ACTIVE',name:'Trợ lý'}}))
        if (path.endsWith('/rooms') && holdRooms) return holdRooms.then(reply)
        return reply()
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
    // Check the initial tap targets before scrolling brings them to a safer position.
    const covered = []
    for (const [width,height,page,selector] of [[360,740,'user','.kb-devices a.chosen'],[320,568,'review','.kb-filters .kb-btn.primary'],[390,844,'portal-room','.report-submit']]) {
        await resize(width,height)
        await send('Page.navigate',{url:url+'/test/'+page+(queries[page] || '')})
        for (let i=0;i<60;i++) {
            await wait(50)
            if (await evaluate("location.pathname==='/test/"+page+"' && document.readyState==='complete'")) break
        }
        await evaluate('document.fonts.ready.then(()=>true)')
        const tap = await evaluate(`(() => {
            const control = document.querySelector('${selector}')
            if (control.classList.contains('report-submit')) scrollTo({top:document.documentElement.scrollHeight,behavior:'instant'})
            const launcher = document.querySelector('.chat-widget-launcher')
            const rect = control.getBoundingClientRect(), button = launcher.getBoundingClientRect()
            const target = document.elementFromPoint(rect.left + rect.width/2, rect.top + rect.height/2)
            return {covered:!!target?.closest('.chat-widget'), reachable:control.contains(target),
                launcher:button.width>=44 && button.height>=44 && !!launcher.getAttribute('aria-label')}
        })()`)
        assert(tap.launcher,page+' needs an accessible chat launcher')
        if (tap.covered) covered.push(page+' '+width)
        else assert(tap.reachable,page+' needs a reachable control')
    }
    assert.deepEqual(covered,[],'Floating Chat intercepts a tap on a control')
    for (const width of [1440,390]) {
        await resize(width, width === 390 ? 844 : 990)
        // A category edit while /rooms is in flight must not submit the original device.
        let releaseRooms
        holdRooms = new Promise(resolve => { releaseRooms = resolve })
        await send('Page.navigate',{url:url+'/test/portal?knowledge_attempt=1'})
        for (let i=0;i<60;i++) {
            await wait(50)
            if (await evaluate("location.pathname==='/test/portal' && document.readyState==='complete'")) break
        }
        assert.equal(await evaluate(`(() => {
            const category = document.querySelector('#category_id')
            if (!category.form.dataset.locationLoading) return false
            const replacement = [...category.options].find(option => option.value && !option.selected)
            category.value = replacement.value
            category.dispatchEvent(new Event('change', {bubbles:true}))
            return true
        })()`),true)
        holdRooms = null
        releaseRooms()
        const handoff = await evaluate(`(async () => {
            const category = document.querySelector('#category_id'), form = category.form
            for (let i=0;i<60 && form.dataset.locationLoading;i++) await new Promise(resolve => setTimeout(resolve,50))
            const device = form.elements.namedItem('equipment_id')
            const data = new FormData(form)
            category.value = device.dataset.knowledgeCategory
            category.dispatchEvent(new Event('change', {bubbles:true}))
            const kbLink = document.querySelector('.role-nav a[href*="/knowledge"]')
            return {room:data.get('room_id'), device:data.get('equipment_id'), restored:new FormData(form).get('equipment_id'),
                qrClaim:document.querySelector('.report-location').innerText.includes('mã QR'),
                knowledgeRoom:new URL(kbLink.href).searchParams.get('room_id'), errors:window.errors}
        })()`)
        assert.deepEqual(handoff, {room:'1',device:null,restored:'1',qrClaim:false,knowledgeRoom:'1',errors:[]})
        for (const name of fixtures) {
            await send('Page.navigate',{url:url+'/test/'+name+(queries[name] || '')})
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
            if (name==='retired') {
                assert.deepEqual(await evaluate("new FormData(document.querySelector('[name=knowledge_steps]').form).getAll('equipment_id')"), [''])
            }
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
            if (['user','staff'].includes(name)) {
                const row = await evaluate(`(() => {
                    const item = document.querySelector('#kb-results .kb-line')
                    const link = item.querySelector('a.kb-guide-link')
                    const css = getComputedStyle(item)
                    const before = location.href
                    item.querySelector('strong').click()
                    return {tag:item.tagName, left:parseFloat(css.paddingLeft), right:parseFloat(css.paddingRight),
                        href:link?.href || '', target:link?.target, count:item.querySelectorAll('a').length,
                        unchanged:location.href===before}
                })()`)
                assert.equal(row.tag,'ARTICLE')
                assert(row.left>=12 && row.right>=12,name+' guidance row needs space at both edges')
                assert.match(row.href,/guide=\d+/)
                assert.equal(row.target,'')
                assert.equal(row.count,1)
                assert(row.unchanged,name+' clicking the title must not navigate')
            }
            if (name === 'review') {
                const choices = await evaluate(`(() => {
                    const comparison = document.querySelector('#kb-compare')
                    const form = comparison.closest('form')
                    const ai = comparison.querySelector('[value=gemini]')
                    const merge = comparison.querySelector('[name=decision]')
                    const separate = comparison.querySelector('[value=separate]')
                    const confirm = form.querySelector('[name=safe]')
                    const initiallyBlocked = !form.checkValidity()
                    merge.click()
                    confirm.click()
                    const selected = form.checkValidity() && merge.checked && new FormData(form).get('decision') === merge.value
                    separate.click()
                    const isolated = !merge.checked && separate.checked
                    const details = comparison.querySelector('details')
                    const visible = details.open && details.querySelector('ol').innerText.includes('Chọn HDMI 1')
                    return {initiallyBlocked, selected, isolated, visible, independent:ai.formNoValidate && ai.formAction.endsWith('/compare'),
                        fit:comparison.scrollWidth <= comparison.clientWidth + 1}
                })()`)
                assert.deepEqual(choices, {initiallyBlocked:true, selected:true, isolated:true, visible:true, independent:true, fit:true})
            }
            if (name==='published-list') {
                const published = await evaluate(`(() => {
                    const card = document.querySelector('.kb-published-row')
                    const link = card?.querySelector('a.kb-published-detail-link')
                    return {article:card?.tagName, links:card?.querySelectorAll('a').length, target:link?.target,
                        paddingLeft:parseFloat(getComputedStyle(card).paddingLeft), paddingRight:parseFloat(getComputedStyle(card).paddingRight),
                        noOuterLink:!card?.closest('a'), href:link?.getAttribute('href') || ''}
                })()`)
                assert.equal(published.article,'ARTICLE')
                assert.equal(published.links,1)
                assert.equal(published.target,'')
                assert(published.noOuterLink)
                assert(published.paddingLeft>=12 && published.paddingRight>=12,'published row needs breathing room on both sides')
                assert.match(published.href,/state=published/)
                assert.match(published.href,/review=\d+/)
                const stats = await evaluate(`(() => {
                    const card = document.querySelector('.kb-published-row')
                    return [...card.querySelectorAll('.kb-published-stat')].map(item=>item.textContent.replace(/\\s+/g,' ').trim())
                })()`)
                assert.deepEqual(stats,['1 thành công','1 chưa được'])
                assert.equal(await evaluate(`(() => {
                    const before = location.href
                    document.querySelector('.kb-published-row strong').click()
                    return location.href === before
                })()`),true,'clicking the row must not navigate')
            }
            if (name==='published-detail') {
                assert.equal(await evaluate("document.querySelector('button[value=revise]')?.form.method"),'post')
                assert.equal(await evaluate("document.querySelector('button[value=withdraw]')?.form.querySelector('[name=reason]')?.required"),true)
                assert.match(await evaluate("document.body.innerText"),/Nhấn nút Source/)
            }
            if (name==='user') {
                await evaluate("document.querySelector('.kb-assist input[name=q]').value='Máy chiếu không nhận HDMI ở cổng 2'")
                await evaluate("document.querySelector('[data-kb-chat]').click()")
                await wait(450)
                assert.match(await evaluate("document.querySelector('#chat-message-input').value"),/H302/)
                assert.match(await evaluate("document.querySelector('#chat-message-input').value"),/Máy chiếu không nhận HDMI ở cổng 2/)
                closed = null
                await evaluate("document.querySelector('#chat-composer').requestSubmit()")
                await wait(350)
                assert.match(await evaluate("document.querySelector('.chat-ticket-link')?.href || ''"),/knowledge.*guide=1/)
                await evaluate("document.querySelector('[data-ai=RESOLVED]').click()")
                await wait(200)
                await evaluate("document.querySelector('.kb-solution-dialog select').value='1'; document.querySelector('.kb-solution-dialog input').click(); document.querySelector('.kb-solution-dialog button').click()")
                await wait(320)
                assert.equal(closed?.knowledge_message,102)
                assert.equal(closed?.knowledge_line,'0')
                assert.equal(closed.knowledge_device,'1')
                submitted = null
                await evaluate("document.querySelector('#ai-history .ai-select.voice').click()")
                await wait(250)
                assert.equal(await evaluate("!!document.querySelector('[data-ai=knowledge]')?.getClientRects().length"), true, 'Resolved Voice must offer an explicit submission from history')
                await evaluate("document.querySelector('[data-ai=knowledge]').click()")
                await wait(180)
                assert.match(await evaluate("document.querySelector('.kb-solution-dialog').innerText"),/H302/)
                await evaluate(`(() => {
                    const dialog = document.querySelector('.kb-solution-dialog')
                    dialog.querySelector('select').value = '4'
                    dialog.querySelector('button[value=ok]').click()
                })()`)
                assert.equal(submitted,null)
                await evaluate("document.querySelectorAll('.kb-solution-dialog input')[1].click(); document.querySelector('.kb-solution-dialog button[value=ok]').click()")
                await wait(250)
                assert.deepEqual(submitted,{knowledge_message:110,knowledge_category:'4',knowledge_line:'1'})
                assert.match(await evaluate("document.querySelector('#ai-closed').innerText"), /Cần bổ sung/)
                assert.equal(await evaluate("document.querySelector('[data-ai=knowledge]').hidden"),true)
                assert.deepEqual(await evaluate("window.errors"),[])
            }
            if (name==='portal') {
                assert.equal(await evaluate("document.querySelector('#room-id').value"),'1')
                assert.match(await evaluate("document.querySelector('#description').value"),/Source/)
            }
            if (name==='portal-room' || name==='staff-portal') {
                assert.equal(await evaluate("document.querySelector('#room-id').value"),'1')
                assert.equal(await evaluate("document.querySelector('.report-location').innerText.includes('mã QR')"),name==='staff-portal')
                assert.equal(await evaluate("new URL(document.querySelector('.role-nav a[href*=\"/knowledge\"]').href).searchParams.get('room_id')"),'1')
                if (name==='portal-room') {
                    assert.equal(await evaluate("document.querySelector('#title').value"),'Máy chiếu hiện "No Signal"')
                    assert.equal(await evaluate("document.querySelector('#category_id').value"),'')
                    assert.equal(await evaluate("new FormData(document.querySelector('.report-form')).has('equipment_id')"),false)
                }
            }
            if (['user','staff','admin'].includes(name)) {
                const selects = await evaluate(`(async () => {
                    const form = document.querySelector('.kb-filters')
                    const campus = form.querySelector('[data-kb-campus]')
                    const room = form.querySelector('[data-kb-room]')
                    const first = campus.closest('.helpdesk-select-control')
                    const second = room.closest('.helpdesk-select-control')
                    if (!first || !second) return {enhanced:false}
                    for (let i=0;i<24;i++) room.add(new Option('Phòng kiểm thử '+i, 'test-'+i))
                    await new Promise(resolve=>setTimeout(resolve,0))
                    let submits = 0
                    form.requestSubmit = () => submits++
                    const trigger = second.querySelector('.helpdesk-select-trigger')
                    trigger.click()
                    const menu = second.querySelector('.helpdesk-select-menu')
                    const t = trigger.getBoundingClientRect(), m = menu.getBoundingClientRect()
                    const shape = {shown:!menu.hidden, below:m.top>=t.bottom, aligned:Math.abs(m.left-t.left)<2 && Math.abs(m.width-t.width)<2,
                        rounded:parseFloat(getComputedStyle(menu).borderTopLeftRadius)>=8, scrollable:menu.scrollHeight>menu.clientHeight,
                        expanded:trigger.getAttribute('aria-expanded')}
                    const before = document.activeElement
                    menu.dispatchEvent(new KeyboardEvent('keydown',{key:'ArrowDown',bubbles:true}))
                    const arrow = document.activeElement !== before && menu.contains(document.activeElement)
                    menu.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}))
                    const escape = menu.hidden && document.activeElement === trigger && trigger.getAttribute('aria-expanded')==='false'
                    trigger.click()
                    menu.querySelector('.helpdesk-select-option:last-child').click()
                    const chosen = room.value === 'test-23' && submits === 1
                    campus.add(new Option('Cơ sở kiểm thử', 'test-campus'))
                    await new Promise(resolve=>setTimeout(resolve,0))
                    const firstTrigger = first.querySelector('.helpdesk-select-trigger')
                    firstTrigger.click()
                    const firstMenu = first.querySelector('.helpdesk-select-menu')
                    const f = firstTrigger.getBoundingClientRect(), fm = firstMenu.getBoundingClientRect()
                    const campusShape = !firstMenu.hidden && fm.top>=f.bottom && Math.abs(fm.left-f.left)<2 && Math.abs(fm.width-f.width)<2 && parseFloat(getComputedStyle(firstMenu).borderTopLeftRadius)>=8
                    firstMenu.querySelector('.helpdesk-select-option:last-child').click()
                    const campusChanged = campus.value === 'test-campus' && room.value === '' && submits === 2
                    return {enhanced:true,shape,arrow,escape,chosen,campusShape,campusChanged,
                        color:getComputedStyle(second).getPropertyValue('--select-accent').trim()}
                })()`)
                assert.deepEqual({...selects,color:undefined}, {enhanced:true,shape:{shown:true,below:true,aligned:true,rounded:true,scrollable:true,expanded:'true'},arrow:true,escape:true,chosen:true,campusShape:true,campusChanged:true,color:undefined}, name+' knowledge filters')
                if (name !== 'admin') assert.equal(selects.color,'#1686df',name+' knowledge select must use blue')
                if (name === 'staff' && width === 1440) {
                    await evaluate("document.querySelector('[data-select-for=room_id] .helpdesk-select-trigger').click()")
                    const screenshot = await send('Page.captureScreenshot',{format:'png'})
                    writeFileSync(join(dir,'staff-select-blue.png'),Buffer.from(screenshot.data,'base64'))
                }
            }
        }
    }
    for (const width of [1920, 1440, 1321, 1320, 1280, 768, 390]) {
      let staffBaseline
      for (const page of ['staff-index', 'staff-schedule', 'staff-inbox', 'finish', 'staff', 'staff-portal', 'staff-notifications', 'staff-reports', 'staff-customer-index']) {
        await resize(width, 900)
        await send('Page.navigate',{url:url+'/test/'+page})
        for (let i=0;i<60;i++) {
            await wait(50)
            if (await evaluate("location.pathname==='/test/"+page+"' && document.readyState==='complete'")) break
        }
        await evaluate('document.fonts.ready.then(()=>true)')
        const result = await evaluate(`(() => {
            const nav = document.querySelector('.role-topbar .role-nav')
            const account = document.querySelector('.role-topbar .role-account')
            const notification = [...nav.querySelectorAll('a')].find(link=>link.textContent.trim().startsWith('Thông báo'))
            if (!notification.querySelector('.role-nav-notification-badge')) {
                const badge = document.createElement('span')
                badge.className = 'role-nav-notification-badge'
                badge.textContent = '3'
                notification.appendChild(badge)
            }
            const a = nav.getBoundingClientRect(), b = account.getBoundingClientRect()
            const overlap = a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1
            return {overlap, height:a.height, width:a.width, accountWidth:b.width,
                brandWidth:document.querySelector('.role-topbar .role-brand').getBoundingClientRect().width,
                font:getComputedStyle(nav.querySelector('a')).fontSize,
                tabWidths:[...nav.querySelectorAll('a')].map(link=>Math.round(link.getBoundingClientRect().width)),
                labels:[...nav.querySelectorAll('a')].map(link=>link.textContent.trim()),
                active:[...nav.querySelectorAll('a')].indexOf(nav.querySelector('a.current')),
                paths:[...nav.querySelectorAll('a')].map(link=>new URL(link.href).pathname),
                singleLine:[...nav.querySelectorAll('a')].every(link=>getComputedStyle(link).whiteSpace==='nowrap')}
        })()`)
        console.log(page,'staff navbar',width,result)
        assert.equal(result.overlap,false,`${page} navbar overlaps account at ${width}px`)
        assert(result.singleLine,`${page} navbar labels wrap at ${width}px`)
        assert.equal(result.labels[0],'Công việc',`${page} missing the staff work tab`)
        assert.equal(result.paths[0],'/staff/index',`${page} overview does not open the staff dashboard`)
        const expectedActive = {'staff-index':0,'staff-schedule':1,'staff-inbox':6,
            finish:0,staff:3,'staff-portal':5,'staff-notifications':6,
            'staff-reports':2,'staff-customer-index':-1}[page]
        assert.equal(result.active,expectedActive,`${page} highlights the wrong tab`)
        if (width >= 1321) {
            assert.equal(result.font,'13px',`${page} navbar font differs from staff dashboard`)
            assert(result.height <= 65,`${page} navbar too tall at ${width}px`)
        }
        if (!staffBaseline) staffBaseline = result
        else {
            assert(Math.abs(result.height-staffBaseline.height) < 1,`${page} navbar height changed at ${width}px`)
            assert(Math.abs(result.width-staffBaseline.width) < 1,`${page} navbar width changed at ${width}px`)
            assert.deepEqual(result.tabWidths,staffBaseline.tabWidths,`${page} tab widths changed at ${width}px`)
            assert.deepEqual(result.labels,staffBaseline.labels,`${page} navbar labels changed at ${width}px`)
            for (const index of [0,1,2,3,5,6]) assert.equal(result.paths[index],staffBaseline.paths[index],`${page} link destination changed`)
        }
      }
      for (const page of ['staff-portal', 'staff-notifications', 'portal']) {
        await resize(width, 900)
        await send('Page.navigate',{url:url+'/test/'+page})
        for (let i=0;i<60;i++) {
            await wait(50)
            if (await evaluate("location.pathname==='/test/"+page+"' && document.readyState==='complete'")) break
        }
        await evaluate('document.fonts.ready.then(()=>true)')
        const geometry = await evaluate(`(() => {
            const nav = document.querySelector('.customer-topbar .role-nav').getBoundingClientRect()
            const account = document.querySelector('.customer-user-menu').getBoundingClientRect()
            const brand = document.querySelector('.customer-topbar .role-brand').getBoundingClientRect()
            const intersects = (a,b) => a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1
            return {navAccount:intersects(nav,account), navBrand:intersects(nav,brand), width:document.documentElement.scrollWidth}
        })()`)
        console.log(page,'navbar',width,geometry)
        assert.equal(geometry.navAccount, false, `navbar overlaps account at ${width}px`)
        assert.equal(geometry.navBrand, false, `navbar overlaps brand at ${width}px`)
        assert(geometry.width <= width + 1, `page overflows at ${width}px`)
        const visible = await evaluate(`(async () => {
            const nav = document.querySelector('.customer-topbar .role-nav')
            const link = nav.querySelector('a:last-child')
            link.focus()
            await new Promise(resolve => setTimeout(resolve, 300))
            const n = nav.getBoundingClientRect(), a = link.getBoundingClientRect()
            return {focused:document.activeElement === link, left:a.left-n.left, right:n.right-a.right, scroll:nav.scrollLeft, max:nav.scrollWidth-nav.clientWidth}
        })()`)
        assert(visible.focused && visible.left >= -1 && visible.right >= -1, `last navbar link is not reachable at ${width}px: ${JSON.stringify(visible)}`)
      }
    }
} finally {
    console.log('Screenshots',dir)
    chrome.kill()
    server.closeAllConnections()
    server.close()
}
