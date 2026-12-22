import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { CallLocation } from '../../public/shared/js/voice/location.js';
import { SpeechGate } from '../../public/shared/js/voice/speech.js';
import { LiveCall } from '../../public/shared/js/voice/live.js';
import { Transcript } from '../../public/shared/js/voice/transcript.js';

function hear(location, text) {
    return new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('No result for ' + text)), 1500);
        location.observe(text, true, result => {
            clearTimeout(timer);
            resolve(result.status);
        });
    });
}

function roomContext() {
    const requests = [];
    const ui = {
        directory() {}, location() {},
        async request(path, options) {
            const args = JSON.parse(options.body);
            requests.push(args);
            return { rooms: [{ room_id: 2, room_code: args.room_code, label: args.room_code }] };
        },
    };
    const location = new CallLocation(ui, '/voice', {room_id: 1, room_code: 'H301', label: 'Phòng H301'});
    location.beginSpeech();
    return {location, requests};
}

test('a room denial must clear the old selection without proposing the denied room', async () => {
    const {location, requests} = roomContext();
    assert.equal(await hear(location, 'Phòng H301 không đúng.'), 'cleared');
    assert.equal(location.id, null);
    assert.equal(location.candidate, null);
    assert.equal(requests.length, 0);
});

test('a spoken correction uses only the new code and requires a new confirmation', async () => {
    const {location, requests} = roomContext();
    assert.equal(await hear(location, 'Không phải phòng H301 mà là H303.'), 'pending');
    assert.deepEqual(requests.map(r => r.room_code), ['H303']);
    assert.equal(location.id, null);
    assert.equal(location.candidate.room_code, 'H303');
    // Lookup returns pending. A confirmation before the next turn is rejected.
    assert.equal((await location.handle('premature', {action: 'confirm'})).status, 'unconfirmed');
    assert.equal(location.id, null);
    location.beginSpeech();
    assert.equal(await hear(location, 'Đúng phòng này.'), 'confirmed');
    assert.equal(location.id, 2);
});

test('a room inquiry leaves the original selection intact even if Live joins a local request', async () => {
    const {location, requests} = roomContext();
    assert.equal(await hear(location, 'Phòng H303 ở đâu?'), 'found');
    const result = await location.handle('read', {action: 'lookup', room_code: 'H303'});
    assert.equal(requests.length, 1);
    assert.equal(result.status, 'found');
    assert.equal(location.id, 1);
});

test('a question about the need for help after a new report does not turn it into a room inquiry', async () => {
    const {location} = roomContext();
    assert.equal(await hear(location, 'Máy chiếu phòng H303 mất nguồn. Có cần báo kỹ thuật không?'), 'pending');
    assert.equal(location.id, null);
    assert.equal(location.candidate?.room_code, 'H303');
});

test('an equipment inquiry must not change the confirmed room', async () => {
    const {location, requests} = roomContext();
    assert.equal(await hear(location, 'Phòng H303 có máy chiếu không?'), 'found');
    assert.equal(requests.length, 1);
    assert.equal(location.id, 1);
});

test('a late result from a previous speech turn cannot override the latest room', async () => {
    const {location} = roomContext();
    const lookups = [];
    location.ui.request = (_, {signal}) => new Promise(resolve => lookups.push({resolve, signal}));
    const first = location.handle('old', {action: 'lookup', room_code: 'H302'});
    location.beginSpeech();
    assert.equal(lookups[0].signal.aborted, true);
    const second = location.handle('new', {action: 'lookup', room_code: 'H303'});
    lookups[1].resolve({rooms: [{room_id: 3, room_code: 'H303', label: 'H303'}]});
    assert.equal((await second).status, 'pending');
    lookups[0].resolve({rooms: [{room_id: 2, room_code: 'H302', label: 'H302'}]});
    assert.equal(await first, null);
    assert.equal(location.candidate.room_code, 'H303');
    assert.equal(location.id, null);
});

test('feedback dismisses transient messages but keeps reusable chat status nodes after they become visible', () => {
    const scheduled = [];
    let notify;
    const message = persistent => ({
        hidden: false, style: {}, removed: false,
        closest: selector => persistent && selector === '[data-auto-dismiss="false"]',
        matches: selector => selector === '[role="status"]',
        remove() { this.removed = true; },
    });
    const toast = message(false), history = message(true), voice = message(true);
    const script = readFileSync(new URL('../../public/shared/js/page-feedback.js', import.meta.url), 'utf8');
    vm.runInNewContext(script, {
        document: {readyState: 'loading', querySelectorAll: () => [toast, history], addEventListener() {}},
        window: {clearTimeout() {}, setTimeout(fn) {scheduled.push(fn);}},
        MutationObserver: class { constructor(fn) {notify = fn;} observe() {} },
    });
    notify([{type: 'attributes', target: voice}]);
    while (scheduled.length) scheduled.shift()();
    assert.equal(toast.removed, true);
    assert.equal(history.removed, false);
    assert.equal(voice.removed, false);
});

test('a sustained voiced segment does not raise its own noise threshold and disappear', () => {
    const gate = new SpeechGate();
    let starts = 0, ends = 0;
    const frames = [];
    function push(pcm, level) {
        gate.push({pcm, level}, 0, false, () => starts++, frame => frames.push(frame), () => {
            ends++;
            gate.reset();
        });
    }
    for (let i = -45; i < 0; i++) push(i, 0.001);
    for (let i = 0; i < 1100; i++) push(i, 0.035 + 0.006 * Math.sin(i / 4));
    assert.equal(starts, 1);
    assert.equal(ends, 0);
    assert.equal(frames.at(-1), 1099);
    for (let i = 1100; i < 1150; i++) push(i, 0.001);
    assert.equal(ends, 1);
});

test('speaker echo below the echo threshold must not open a local mic stream', () => {
    const gate = new SpeechGate();
    for (let i = 0; i < 60; i++) gate.push({level: 0.015}, 0.3, true, assert.fail, assert.fail, assert.fail);
    assert.equal(gate.active, false);
});

test('new local noise or a late input caption cannot discard audio already being played', () => {
    const call = new LiveCall({caption() {}});
    call.started = 1;
    call.answering = true;
    call.audio.sources.add({});
    call.cutPlayback = () => assert.fail('Unconfirmed interruption');
    call.beginSpeech();
    call.receive({serverContent: {inputTranscription: {text: 'âm cũ'}}});
    assert.equal(call.answering, true);
    assert.ok(!call.waiting);
});

test('interruption persists only captions that the playback clock has reached', () => {
    const saved = [];
    const clock = { playbackTime: 1.1, end: 3 };
    const t = new Transcript({caption() {}, next() {}}, clock, (...args) => saved.push(args));
    t.hear('Vẫn lỗi.');
    t.queue('Bước một.', 1);
    t.queue(' Chưa nghe.', 2);
    t.advance();
    t.flush();
    clock.playbackTime = 4;
    t.advance();
    assert.deepEqual(saved, [['Vẫn lỗi.', 'Bước một.']]);
});

test('a waiting-for-input event releases processing without inventing a reply', () => {
    const call = new LiveCall({});
    call.location = roomContext().location;
    call.started = call.waiting = Date.now();
    call.receive({serverContent: {waitingForInput: true}});
    assert.equal(call.waiting, 0);
    assert.equal(call.turn, 0);
});
