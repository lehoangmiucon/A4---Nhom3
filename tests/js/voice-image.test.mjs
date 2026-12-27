import test from 'node:test';
import assert from 'node:assert/strict';
import { LiveCall } from '../../public/shared/js/voice/live.js';
import { validateVoiceImage } from '../../public/shared/js/voice/image.js';

function live() {
    const packets = [], events = [];
    const call = new LiveCall({});
    call.started = Date.now();
    call.session = 'test-session';
    call.socket = { readyState: 1, bufferedAmount: 0, send: raw => packets.push(JSON.parse(raw)) };
    call.cutPlayback = () => events.push('cut');
    call.endSpeech = () => events.push('end');
    call.writes = Promise.resolve().then(() => events.push('saved-transcript'));
    const image = {file: new File(['image'], 'error.jpg', {type: 'image/jpeg'}), data: 'aW1hZ2U=', mimeType: 'image/jpeg'};
    return {call, packets, events, image};
}

test('a voice image is persisted before one multimodal Live input triggers spoken analysis', async () => {
    const {call, packets, events, image} = live();
    const saved = {id: 42, metadata: {image_url: '/api/chat/messages/42/image'}};
    const result = await call.sendImage(image, async (file, session) => {
        assert.equal(file, image.file);
        assert.equal(session, 'test-session');
        events.push('upload');
        return saved;
    });
    assert.equal(result, saved);
    assert.ok(events.indexOf('saved-transcript') < events.indexOf('upload'));
    assert.equal(packets.length, 1);
    assert.deepEqual(packets[0].realtimeInput.video, {data: image.data, mimeType: 'image/jpeg'});
    assert.match(packets[0].realtimeInput.text, /ảnh/);
    assert.equal(call.imageTransfer, false);
});

test('closed or reconnecting calls cannot upload or send an image', async () => {
    for (const field of ['stopping', 'reconnecting']) {
        const {call, packets, image} = live();
        call[field] = true;
        await assert.rejects(() => call.sendImage(image, assert.fail), /cuộc gọi|kết nối/);
        assert.equal(packets.length, 0);
    }
});

test('ending a call while upload is pending never leaks the image to another socket', async () => {
    const {call, packets, image} = live();
    await assert.rejects(() => call.sendImage(image, async () => {
        call.stopping = true;
        call.socket = {readyState: 1, send: assert.fail};
        return {id: 42};
    }), /cuộc gọi|kết nối/);
    assert.equal(packets.length, 0);
    assert.equal(call.imageTransfer, false);
});

test('normal microphone capture waits while the larger image packet drains', async () => {
    const {call, packets, image} = live();
    call.audio.track = {muted: false};
    call.reconnect = () => assert.fail('Image backpressure must not reconnect the call');
    call.socket.send = raw => {
        packets.push(JSON.parse(raw));
        call.socket.bufferedAmount = 75000;
        call.record({level: 1, pcm: new ArrayBuffer(4)});
        setTimeout(() => { call.socket.bufferedAmount = 0; }, 15);
    };
    await call.sendImage(image, async () => ({id: 42}));
    assert.equal(packets.length, 1);
    assert.equal(call.imageTransfer, false);
});

test('opening the image chooser pauses outgoing microphone frames without expiring the call', () => {
    const {call, packets} = live();
    call.audio.track = {muted: false};
    call.deadline = Date.now() + 60000;
    call.ui.finish = () => assert.fail('Choosing an image must not end the call');
    call.beginImagePicker();
    call.record({level: 1, pcm: new ArrayBuffer(4)});
    call.tick(Date.now() + 20000);
    assert.equal(packets.length, 0);
    assert.equal(call.readyForImage(), false);
    call.endImagePicker();
    assert.equal(call.readyForImage(), true);
    assert.ok(call.lastFrame > 0);
});

test('failed upload never sends pixels to Live and releases the microphone pause', async () => {
    const {call, packets, image} = live();
    await assert.rejects(() => call.sendImage(image, async () => { throw new Error('Upload failed'); }), /Upload failed/);
    assert.equal(packets.length, 0);
    assert.equal(call.imageTransfer, false);
});

test('voice chooser accepts only bounded JPEG PNG and WebP files', () => {
    assert.throws(() => validateVoiceImage(new File(['<svg/>'], 'fake.svg', {type: 'image/svg+xml'})), /JPG|PNG/);
    assert.throws(() => validateVoiceImage({type: 'image/png', size: 5 * 1024 * 1024 + 1}), /5 MB/);
    assert.doesNotThrow(() => validateVoiceImage(new File(['image'], 'error.webp', {type: 'image/webp'})));
});
