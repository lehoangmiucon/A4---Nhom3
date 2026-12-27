import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

const browser = process.env.CHROME_PATH ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const dir = mkdtempSync(join(tmpdir(), 'helpdesk-mobile-voice-'));
const php = String.raw`<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
    throw new RuntimeException('The browser fixture requires SQLite :memory:.');
}
$user = new App\Models\User(['name' => 'Voice UI test', 'role' => 'student']);
$user->id = 99;
auth()->setUser($user);
echo view('chat.index', ['mobileVoice' => true, 'voiceConversationId' => null])->render();
`;
const localAssets = pathToFileURL(resolve('public/shared') + '/').href;
const page = execFileSync('php', [], {
    input: php, encoding: 'utf8', windowsHide: true,
    env: {...process.env, APP_ENV: 'testing', APP_CONFIG_CACHE: join(dir, 'no-cache.php'),
        DB_CONNECTION: 'sqlite', DB_DATABASE: ':memory:', DB_URL: '', APP_URL: 'https://helpdesk.invalid',
        SESSION_DRIVER: 'array', CACHE_STORE: 'array', MAIL_MAILER: 'array'},
}).replaceAll('https://helpdesk.invalid/shared/', localAssets)
    .replace('<head>', '<head><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; script-src \'unsafe-inline\' file:; style-src \'unsafe-inline\' file:; img-src data: file:; connect-src file:">');

function simulate() {
    const session = {id: 71, type: 'assistant', status: 'ACTIVE', channel: 'chat',
        title: 'Trợ lý Helpdesk', last_activity_at: '2026-12-23T09:00:00Z'};
    const calls = [];
    let requestedMic = false;
    Object.defineProperty(navigator, 'mediaDevices', {
        value: {getUserMedia() { requestedMic = true; return new Promise(() => {}); }},
    });
    window.fetch = async (url, options) => {
        const path = new URL(url).pathname;
        calls.push([path, options?.method]);
        const result = path.endsWith('/assistant') ? {data: session}
            : path.endsWith('/messages') ? {data: [], session}
            : {data: []};
        return new Response(JSON.stringify(result), {headers: {'Content-Type': 'application/json'}});
    };

    window.addEventListener('load', async () => {
        const get = id => document.getElementById(id);
        const result = get('result');
        const check = (value, label) => { if (!value) throw new Error(label); };
        try {
            for (let attempt = 0; attempt < 70 && !requestedMic; attempt++) {
                await new Promise(resolve => setTimeout(resolve, 75));
            }
            check(requestedMic && !get('voice-call').hidden, 'Call did not enter connecting state after navigation');
            const voice = get('voice-call');
            const orb = get('voice-orb').getBoundingClientRect();
            const captions = get('voice-captions').getBoundingClientRect();
            check(orb.width > 0 && Math.abs(orb.width - orb.height) < 1, 'Voice orb is not round');
            check(captions.top >= orb.bottom && captions.height > 0, 'No space for live captions under the orb');
            check(getComputedStyle(voice).backgroundColor === 'rgb(255, 255, 255)', 'Light call background differs from web');
            document.body.dataset.voiceTheme = 'dark';
            check(getComputedStyle(voice).backgroundColor !== 'rgb(255, 255, 255)', 'Dark setting did not update call theme');
            document.body.dataset.voiceTheme = 'light';
            const header = document.querySelector('.chat-thread-header');
            check(header.querySelectorAll('a, button').length === 1
                && header.querySelector('a[href="helpdesk-mobile://back"]'), 'Duplicate mobile header actions');
            check(!new URL(location.href).searchParams.has('start_call'), 'Reload would restart the call');
            check(calls.filter(([path, method]) => path.endsWith('/assistant') && method === 'POST').length === 1, 'Duplicate conversation');
            for (const id of ['voice-mic', 'voice-speaker', 'voice-text', 'voice-image', 'voice-end']) {
                const rect = get(id).getBoundingClientRect();
                check(rect.width >= 44 && rect.height >= 44 && rect.left >= 0
                    && rect.right <= innerWidth && rect.bottom <= innerHeight, 'Clipped control: ' + id);
            }
            check(get('voice-image').disabled, 'Image sending is enabled before the Live session is ready');
            check(get('voice-image-input').accept === 'image/jpeg,image/png,image/webp', 'Voice image chooser has the wrong file types');
            get('voice-text').click();
            check(get('voice-call').hidden && document.body.dataset.voiceMode === 'text', 'Text handoff failed');
            check(getComputedStyle(get('chat-composer')).display !== 'none', 'Composer is hidden');
            const outcome = get('voice-outcome');
            outcome.hidden = false;
            const heading = outcome.querySelector('strong');
            check(!heading.hasAttribute('tabindex') && heading.getAttribute('role') === 'status',
                'Outcome title is focusable instead of announced as status');
            const action = outcome.querySelector('[data-choice="report"]');
            action.focus();
            check(getComputedStyle(action).outlineStyle !== 'none', 'Outcome action lost visible keyboard focus');
            result.textContent = 'OK';
        } catch (error) {
            result.textContent = String(error) + ' ' + (get('chat-notice').textContent || get('chat-empty-notice').textContent);
        }
    });
}

const html = join(dir, 'voice.html');
writeFileSync(html, page.replace(/\<body[^>]*>/, match => match +
    '<output id="result" hidden>INCOMPLETE</output><script>(' + simulate.toString() + ')();</script>'));
const url = new URL(pathToFileURL(html));
url.searchParams.set('start_call', '1');
const dom = execFileSync(browser, ['--headless', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
    '--disable-background-networking', '--disable-sync', '--host-resolver-rules=MAP * ~NOTFOUND',
    '--allow-file-access-from-files', '--autoplay-policy=no-user-gesture-required',
    '--user-data-dir=' + join(dir, 'profile'), '--window-size=360,740',
    '--virtual-time-budget=8500', '--dump-dom', url.href],
    {encoding: 'utf8', windowsHide: true, timeout: 25000, maxBuffer: 2000000, stdio: ['ignore', 'pipe', 'pipe']});
const status = dom.match(/<output id="result" hidden="">([^<]*)<\/output>/)?.[1];
assert.equal(status, 'OK', status);
console.log('OK mobile Voice starts once, touch controls fit, and switching to text restores the composer.');
