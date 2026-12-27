import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {mkdtempSync, writeFileSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join, resolve} from 'node:path';
import {pathToFileURL} from 'node:url';

const dir = mkdtempSync(join(tmpdir(), 'helpdesk-voice-image-'));
const assets = pathToFileURL(resolve('public/shared') + '/').href;
const php = `<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') throw new RuntimeException('In-memory fixture only.');
$user = new App\\Models\\User(['name' => 'Image fixture', 'role' => 'student']); $user->id = 99; auth()->setUser($user);
echo view('chat.index', ['mobileVoice' => true, 'voiceConversationId' => null])->render();
`;
let page = execFileSync('php', [], {input: php, encoding: 'utf8', windowsHide: true, env: {
    ...process.env, APP_ENV: 'testing', DB_CONNECTION: 'sqlite', DB_DATABASE: ':memory:', DB_URL: '',
    APP_CONFIG_CACHE: join(dir, 'no-config.php'), APP_URL: 'https://helpdesk.invalid', SESSION_DRIVER: 'array', CACHE_STORE: 'array', MAIL_MAILER: 'array',
}}).replaceAll('https://helpdesk.invalid/shared/', assets)
    .replace(/<script src="[^"]*\/js\/chat\.js[^\"]*" defer><\/script>/, '')
    .replace('<head>', `<head><meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src 'unsafe-inline' file:; style-src 'unsafe-inline' file:; img-src data: blob: file:; connect-src file:">`);

async function scenario(LiveCall, assets) {
    const packets = [], uploads = [];
    const conversation = {id: 71, type: 'assistant', status: 'ACTIVE', channel: 'voice', title: 'Photo test'};
    const session = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    const check = (value, text) => { if (!value) throw new Error(text); };
    const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
    const get = id => document.getElementById(id);
    window.fetch = async (url, options = {}) => {
        const path = new URL(url).pathname;
        let result = {data: []};
        if (path.endsWith('/assistant') && options.method === 'POST') result = {data: conversation};
        else if (path.endsWith('/messages') && options.method === 'POST') {
            check(options.body instanceof FormData, 'Image request is not multipart');
            check(options.body.get('voice_session') === session, 'Image is not bound to this call');
            check(/^[a-f0-9-]{36}$/.test(options.body.get('client_id')), 'Missing retry key');
            const file = options.body.get('image');
            check(file.type === 'image/jpeg' && file.size <= 512 * 1024, 'Image was not bounded/re-encoded');
            uploads.push(file);
            result = {data: {id: 77, conversation_id: 71, sender_type: 'user', body: 'Đã gửi ảnh.',
                metadata: {image_url: 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'}}, analysis_mode: 'voice'};
        } else if (path.endsWith('/messages')) result = {data: [], session: conversation};
        return new Response(JSON.stringify(result), {headers: {'Content-Type': 'application/json'}});
    };
    LiveCall.prototype.start = async function () {
        this.id = await this.ui.conversation(this.abort.signal);
        this.session = session;
        this.started = Date.now();
        this.socket = {readyState: 1, bufferedAmount: 0, send: value => packets.push(JSON.parse(value))};
        this.audio = {ctx: {state: 'running'}, track: {muted: false}, muted: false, silent: false,
            sources: new Set(), playing: false, volume: () => 0, close() {}};
        this.location = {id: null, savedId: null, cancel() {}};
        this.tick = this.endSpeech = this.cutPlayback = () => {};
        this.ui.ready();
    };
    const script = document.createElement('script');
    script.src = assets + 'js/chat.js?v=20261227-images';
    document.body.append(script);
    try {
        for (let i = 0; i < 90 && get('voice-image').disabled; i++) await pause(75);
        check(!get('voice-call').hidden && !get('voice-image').disabled, 'Call photo control did not become ready');
        const canvas = document.createElement('canvas'); canvas.width = 120; canvas.height = 80;
        const ctx = canvas.getContext('2d'); ctx.fillStyle = 'blue'; ctx.fillRect(0, 0, 120, 80);
        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
        const transfer = new DataTransfer();
        transfer.items.add(new File([blob], 'error.png', {type: 'image/png', lastModified: 123}));
        get('voice-image-input').files = transfer.files;
        get('voice-image-input').dispatchEvent(new Event('change'));
        check(!get('voice-image-form').hidden && get('voice-image-preview').src.startsWith('blob:'), 'Image preview is missing');
        const preview = get('voice-image-form').getBoundingClientRect();
        check(preview.height >= 52 && preview.bottom <= innerHeight, 'Image preview is clipped');
        check(get('voice-captions').getBoundingClientRect().height >= 40, 'Image preview hides the voice captions');
        check(get('voice-end').getBoundingClientRect().bottom <= innerHeight, 'Image preview hides the end-call button');
        get('voice-image-send').click();
        for (let i = 0; i < 100 && !get('voice-image-form').hidden; i++) await pause(75);
        check(uploads.length === 1 && packets.length === 1, 'Image upload or Live frame was missing/duplicated');
        const bytes = new Uint8Array(await uploads[0].arrayBuffer());
        check(packets[0].realtimeInput.video.data === btoa(String.fromCharCode(...bytes)), 'Stored and analysed image bytes differ');
        check(packets[0].realtimeInput.video.mimeType === 'image/jpeg', 'Live image MIME is wrong');
        check(!get('voice-call').hidden, 'Sending an image ended the voice call');
        check(get('voice-image-form').hidden && get('voice-captions').querySelector('.voice-sent-image'), 'Successful image was not shown in call history');
        check(get('voice-image-status').textContent.includes('Đã gửi ảnh'), 'No success feedback');
        get('result').textContent = 'OK';
    } catch (error) {
        get('result').textContent = String(error) + ' ' + get('voice-image-status').textContent;
    }
}

page = page.replace(/<body[^>]*>/, match => match + '<output id="result" hidden>INCOMPLETE</output>' +
    `<script type="module">import {LiveCall} from ${JSON.stringify(assets + 'js/voice/live.js?v=20261227-images')}; (${scenario.toString()})(LiveCall, ${JSON.stringify(assets)});</script>`);
const html = join(dir, 'image.html'); writeFileSync(html, page);
const url = new URL(pathToFileURL(html)); url.searchParams.set('start_call', '1');
const dom = execFileSync(process.env.CHROME_PATH ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe', [
    '--headless', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--disable-background-networking', '--disable-sync',
    '--host-resolver-rules=MAP * ~NOTFOUND', '--allow-file-access-from-files', '--autoplay-policy=no-user-gesture-required',
    '--user-data-dir=' + join(dir, 'profile'), '--window-size=360,740', '--virtual-time-budget=15000', '--dump-dom', url.href,
], {encoding: 'utf8', windowsHide: true, timeout: 30000, maxBuffer: 2000000, stdio: ['ignore', 'pipe', 'pipe']});
const result = dom.match(/<output id="result" hidden="">([^<]*)<\/output>/)?.[1];
assert.equal(result, 'OK', result);
console.log('OK Voice picture preview, private session-bound upload and identical JPEG frame to Live without ending the call.');
