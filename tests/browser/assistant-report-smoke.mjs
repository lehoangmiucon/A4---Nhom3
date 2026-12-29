// Real report form and custom dropdowns, offline. Stop submission before any network request.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {mkdtempSync, writeFileSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join, resolve} from 'node:path';
import {pathToFileURL} from 'node:url';

const chrome = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const dir = mkdtempSync(join(tmpdir(), 'helpdesk-report-'));
const render = String.raw`<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:'
    || config('database.connections.sqlite.url')) throw new LogicException('Unsafe database');
Illuminate\Support\Facades\Http::preventStrayRequests();
$currentUser = new App\Models\User(['name' => 'Report test', 'role' => 'student']);
$currentUser->id = 73;
auth()->setUser($currentUser);
$categories = [(object)['id' => 81, 'name' => 'Máy in'], (object)['id' => 52, 'name' => 'Máy tính']];
echo view('customer.portal', compact('currentUser', 'categories'))->render();
`;
const template = execFileSync('php', [], {
    input: render, encoding: 'utf8', windowsHide: true,
    env: {...process.env, APP_ENV: 'testing', APP_CONFIG_CACHE: join(dir, 'no-cache.php'),
        DB_CONNECTION: 'sqlite', DB_DATABASE: ':memory:', DB_URL: '', APP_URL: 'https://helpdesk.invalid',
        SESSION_DRIVER: 'array', CACHE_STORE: 'array', MAIL_MAILER: 'array'},
}).replace(/<script\b[^>]*\bsrc=[^>]*>[\s\S]*?<\/script>/gi, tag =>
    /\/(native-selects|portal-qr)\.js/.test(tag) ? tag : '')
    .replaceAll('https://helpdesk.invalid/', pathToFileURL(resolve('public') + '/').href);

function simulate(scenario) {
    const get = id => document.getElementById(id);
    const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
    const check = (ok, reason) => { if (!ok) throw new Error(reason); };
    const errors = [], submissions = [];
    const room = {id: 22, code: 'H301', floor: 3, building: {id: 7, code: 'H', campus_id: 1, campus: {name: 'A'}}};
    const draft = {ai_title: 'Lỗi máy in', ai_description: 'Thiết bị: Máy in\nSự cố: Không kết nối máy tính',
        ai_summary: 'Máy in không kết nối với máy tính.', ai_category_id: 81, room_code: 'H301', voice_room_id: 22};
    if (scenario === 'unknown') Object.assign(draft, {ai_category_id: null, ai_summary: null,
        ai_title: 'Thiết bị bị lỗi', ai_description: 'Chưa xác định được thiết bị.'});
    window.addEventListener('error', event => errors.push(event.message));
    window.addEventListener('unhandledrejection', event => errors.push(String(event.reason)));
    document.addEventListener('submit', event => {
        event.preventDefault();
        submissions.push(new FormData(event.target));
    });
    let releaseDraft;
    const loaded = new Promise(resolve => { releaseDraft = resolve; });
    window.fetch = async url => {
        const path = new URL(url).pathname;
        if (path.endsWith('/api/rooms')) return Response.json({data: [room]});
        if (path.endsWith('/api/chat/assistant/draft')) {
            await loaded;
            return Response.json(draft);
        }
        errors.push(path);
        return new Response('', {status: 404});
    };
    window.addEventListener('load', async () => {
        const result = get('result');
        try {
            const category = get('category_id');
            const trigger = category.nextElementSibling;
            const submit = document.querySelector('.report-submit');
            const preview = get('incident-preview');
            const evidence = new DataTransfer();
            evidence.items.add(new File(['browser fixture'], 'evidence.png', {type: 'image/png'}));
            get('attachment').files = evidence.files;
            const change = () => {
                trigger.click();
                [...category.parentElement.querySelectorAll('[role=option]')].find(x => x.textContent.includes('Máy tính')).click();
            };
            if (scenario === 'manual') {
                check(document.querySelector('.report-consent input')?.required, 'Manual confirmation missing');
                check(!category.value, 'Unexpected category');
            } else {
                if (scenario === 'edit') change();
                releaseDraft();
                await pause(100);
                check(!submit.disabled && get('room-id').value === '22', 'Draft did not load');
                check(submissions.length === 0, 'Premature submission');
                if (scenario === 'unknown') {
                    check(!category.value && !get('category-hint').hidden, 'Missing clarification');
                    submit.click();
                    check(submissions.length === 0, 'Submitted without a category');
                    change();
                    check(get('category-hint').hidden, 'Clarification still visible');
                } else if (scenario === 'unsaved') {
                    check(category.value === '52' && trigger.textContent.trim() === 'Máy tính', 'Reused an older category');
                    check(get('title').value.includes('Máy tính') && preview.hidden, 'Missing local title or stale summary');
                } else if (scenario === 'edit') {
                    check(category.value === '52' && preview.hidden, 'Overwrote a manual selection');
                } else {
                    check(category.value === '81', 'Wrong category ID');
                    check(trigger.textContent.trim() === 'Máy in', 'Stale dropdown label');
                    check(!preview.hidden, 'Missing summary');
                    submit.click();
                    check(submissions.length === 1 && submissions[0].get('category_id') === '81'
                        && submissions[0].get('incident_summary') === draft.ai_summary, 'One-click review and submission failed');
                    change();
                    check(preview.hidden && !new FormData(category.form).has('incident_summary'), 'Stale summary after category edit');
                }
            }
            check(!errors.length, errors.join(', '));
            result.textContent = 'OK';
        } catch (error) { result.textContent = String(error) + ' ' + errors.join(', '); }
    });
}

const cases = {
    chat: 'ai_conversation_id=71',
    voice: 'voice_session=123&expected_room_id=22&ai_category_id=&ai_title=Lỗi máy in&ai_description='
        + encodeURIComponent('Thiết bị: Máy in\nSự cố: Không kết nối máy tính'),
    unsaved: 'voice_session=123&expected_room_id=22&ai_category_id=&ai_title=&ai_description='
        + encodeURIComponent('Thiết bị: Máy tính\nSự cố: Không lên nguồn'),
    unknown: 'ai_conversation_id=71',
    edit: 'ai_conversation_id=71',
    manual: '',
};
for (const [scenario, hash] of Object.entries(cases)) {
    const file = join(dir, scenario + '.html');
    writeFileSync(file, template.replace('<head>', '<head><meta charset="utf-8">'
        + '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; script-src \'unsafe-inline\' file:; style-src \'unsafe-inline\' file:; img-src data: file:">'
        + '<script>(' + simulate.toString() + ')(' + JSON.stringify(scenario) + ');</script>')
        .replace('</body>', '<output id="result">INCOMPLETE</output></body>'));
    const width = scenario === 'voice' ? 390 : 1440;
    const dom = execFileSync(chrome, ['--headless', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
        '--disable-background-networking', '--disable-sync', '--host-resolver-rules=MAP * ~NOTFOUND',
        '--user-data-dir=' + join(dir, 'profile'), '--window-size=' + width + ',900', '--virtual-time-budget=4000',
        '--dump-dom', pathToFileURL(file).href + '#' + hash],
    {encoding: 'utf8', windowsHide: true, timeout: 25000, maxBuffer: 2000000, stdio: ['ignore', 'pipe', 'pipe']});
    const status = dom.match(/<output id="result">([^<]*)<\/output>/)?.[1];
    assert.equal(status, 'OK', scenario + ' ' + status);
    console.log('OK report', scenario, width + 'px');
}
