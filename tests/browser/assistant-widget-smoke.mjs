// Render the actual Blade widget. All HTTP responses below are local browser fixtures.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {mkdtempSync, writeFileSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join, resolve} from 'node:path';
import {pathToFileURL} from 'node:url';

const chrome = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const dir = mkdtempSync(join(tmpdir(), 'helpdesk-widget-'));
const render = String.raw`<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:'
    || config('database.connections.sqlite.url')) throw new LogicException('Unsafe database');
Illuminate\Support\Facades\Http::preventStrayRequests();
$user = new App\Models\User(['name' => 'Widget test', 'role' => 'student']);
$user->id = 73;
auth()->setUser($user);
echo view('shared.chat-widget')->render();
`;
const widget = execFileSync('php', [], {
    input: render, encoding: 'utf8', windowsHide: true,
    env: {...process.env, APP_ENV: 'testing', APP_CONFIG_CACHE: join(dir, 'no-cache.php'),
        DB_CONNECTION: 'sqlite', DB_DATABASE: ':memory:', DB_URL: '', APP_URL: 'https://helpdesk.invalid',
        SESSION_DRIVER: 'array', CACHE_STORE: 'array', MAIL_MAILER: 'array'},
}).replaceAll('https://helpdesk.invalid/shared/', pathToFileURL(resolve('public/shared') + '/').href);

function simulate() {
    const get = id => document.getElementById(id);
    const result = get('result');
    const check = (ok, reason) => { if (!ok) throw new Error(reason); };
    const usable = node => {
        const box = node.getBoundingClientRect();
        return !node.disabled && box.width > 0 && box.height > 0 && box.left >= -1 && box.right <= innerWidth + 1;
    };
    const chat = {id: 71, type: 'assistant', status: 'ACTIVE', title: 'Trợ lý Helpdesk'};
    const sent = [];
    const unexpected = [];
    const errors = [];
    let historyRequests = 0, draft;
    window.addEventListener('error', event => errors.push(event.message));
    window.addEventListener('unhandledrejection', event => errors.push(String(event.reason)));
    const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
    window.open = url => { draft = new URL(url); };
    window.fetch = async (url, options = {}) => {
        const path = new URL(url).pathname;
        const method = options.method || 'GET';
        const json = (value, status = 200) => new Response(JSON.stringify(value), {status});
        if (path === '/api/chat/conversations' && method === 'GET') return json({data: []});
        if (path === '/api/chat/assistant') {
            if (method === 'POST') return json({data: chat}, 201);
            if (++historyRequests === 1) return json({}, 503);
            return json({data: [], more: false});
        }
        if (path === '/api/chat/conversations/71/messages') {
            if (method === 'GET') return json({data: []});
            const body = JSON.parse(options.body);
            sent.push(body);
            if (sent.length === 1) return json({}, 503);
            const created_at = new Date().toISOString();
            return json({data: {id: 4, body: body.body, sender_type: 'user', user_id: 73, created_at},
                assistant: {id: 5, sender_type: 'assistant', body: 'Đèn có sáng không?', created_at}}, 201);
        }
        unexpected.push(method + ' ' + path);
        return json({}, 500);
    };
    window.addEventListener('load', async () => {
        try {
            document.querySelector('[data-open-chat-widget]').click();
            await pause(100);
            get('chat-ai').click();
            await pause(100);
            check(usable(get('ai-more')) && get('ai-more').textContent === 'Thử lại', 'Missing retry for history');
            get('ai-more').click();
            await pause(100);
            check(historyRequests === 2 && get('ai-hint').textContent.includes('chưa có'), 'History retry');
            get('ai-new').click();
            await pause(100);
            check(!get('chat-active').hidden && !get('ai-options').hidden, 'Open assistant');
            const input = get('chat-message-input');
            check(usable(input) && usable(get('chat-send')), 'Composer outside viewport');
            const text = 'Máy chiếu phòng H301 không lên nguồn';
            input.value = text;
            input.dispatchEvent(new Event('input', {bubbles: true}));
            get('chat-composer').requestSubmit();
            await pause(100);
            check(sent.length === 1 && input.value === text && !get('chat-notice').hidden, 'Keep failed message');
            get('chat-composer').requestSubmit();
            await pause(100);
            check(sent.length === 2 && sent[0].client_id && sent[0].client_id === sent[1].client_id, 'Retry identity');
            check(!input.value && get('chat-messages').textContent.includes('Đèn có sáng không?'), 'Assistant response');
            check(get('chat-messages').querySelectorAll('.chat-message').length === 2, 'Duplicate messages');
            const review = document.querySelector('[data-ai="report"]');
            check(usable(review), 'Review action outside viewport');
            review.click();
            await pause(50);
            check(draft?.pathname === '/customer/portal' && draft.hash === '#ai_conversation_id=71', 'Review link');
            check(!unexpected.length && !errors.length, 'Unexpected calls or errors');
            result.textContent = 'OK';
        } catch (error) {
            result.textContent = JSON.stringify({error: String(error), errors, unexpected, historyRequests,
                sent: sent.length, notice: get('chat-notice')?.textContent});
        }
    });
}

const html = join(dir, 'widget.html');
writeFileSync(html, `<!doctype html><html lang="vi"><meta charset="utf-8">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src 'unsafe-inline' file:; style-src 'unsafe-inline' file:; img-src data: file:">
<meta name="csrf-token" content="test"><body><output id="result">INCOMPLETE</output>
<script>(${simulate.toString()})();</script>${widget}</body></html>`);
for (const width of [390, 1440]) {
    const dom = execFileSync(chrome, ['--headless', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
        '--disable-background-networking', '--disable-sync', '--host-resolver-rules=MAP * ~NOTFOUND',
        '--user-data-dir=' + join(dir, 'profile-' + width), '--window-size=' + width + ',900',
        '--virtual-time-budget=4000', '--dump-dom', pathToFileURL(html).href],
    {encoding: 'utf8', windowsHide: true, timeout: 25000, maxBuffer: 2000000, stdio: ['ignore', 'pipe', 'pipe']});
    const status = dom.match(/<output id="result">([^<]*)<\/output>/)?.[1];
    assert.equal(status, 'OK', width + 'px ' + status);
    console.log('OK widget ' + width + 'px, history retry, send retry, draft handoff');
}
