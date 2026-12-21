import { CallAudio } from './audio.js';

const endpoint = 'wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1beta.GenerativeService.BidiGenerateContentConstrained';
const disconnected = 'Mất kết nối cuộc gọi. Bạn có thể gọi lại hoặc tiếp tục nhắn tin.';
const quota = 'Gemini đã hết hạn mức hoặc đang quá tải. Hãy thử lại sau.';

export class LiveCall {
    audio = new CallAudio();
    abort = new AbortController();
    turn = 0;
    input = '';
    output = '';
    draft = {};
    history = [];
    level = 0;
    writes = Promise.resolve();

    constructor(ui) {
        this.ui = ui;
    }

    async start() {
        if (!navigator.mediaDevices?.getUserMedia || !window.AudioContext || !window.AudioWorkletNode) {
            return this.ui.finish('Cần trình duyệt hỗ trợ microphone và AudioWorklet trên HTTPS hoặc localhost.');
        }
        const { signal } = this.abort;
        window.addEventListener('offline', () => this.reconnect(), { signal });
        this.timeout = setTimeout(() => this.ui.finish('Hết thời gian kết nối. Kiểm tra quyền mic và mạng rồi thử lại.'), 35000);
        try {
            const [, id] = await Promise.all([
                this.audio.open((data, level) => this.record(data, level)),
                this.ui.conversation(),
            ]);
            if (signal.aborted) return;
            this.audio.stream.getAudioTracks()[0].addEventListener('ended', () => this.ui.finish('Microphone đã ngắt kết nối.'), { signal });
            this.path = '/conversations/' + id + '/voice';
            const info = await this.ui.request(this.path, { method: 'POST', signal });
            if (signal.aborted) return;
            this.session = info.session;
            this.seconds = info.seconds;
            this.history = info.history;
            this.firstTurn = this.history.length;
            this.model = info.model;
            this.token = info.token;
            this.connect();
        } catch (error) {
            if (signal.aborted) return;
            const messages = {
                NotAllowedError: 'Bạn chưa cấp quyền microphone. Cho phép truy cập mic để gọi lại.',
                NotFoundError: 'Không tìm thấy microphone.',
                NotReadableError: 'Không mở được microphone. Hãy kiểm tra thiết bị.',
            };
            this.ui.finish(messages[error.name] || (this.path && error.name === 'Error' ? error.message : 'Không mở được âm thanh hoặc kết nối Gemini Live.'));
        }
    }

    connect() {
        const { signal } = this.abort;
        const socket = this.socket = new WebSocket(endpoint + '?access_token=' + encodeURIComponent(this.token));
        socket.binaryType = 'arraybuffer';
        socket.onopen = () => {
            if (signal.aborted || socket !== this.socket) return;
            this.send({ setup: {
                model: this.model,
                generationConfig: { responseModalities: ['AUDIO'] },
                sessionResumption: this.handle ? { handle:this.handle } : {},
            } });
        };
        socket.onmessage = ({ data }) => {
            if (signal.aborted || socket !== this.socket) return;
            try {
                this.receive(JSON.parse(typeof data === 'string' ? data : new TextDecoder().decode(data)));
            } catch {
                this.ui.finish('Không xử lý được dữ liệu từ Gemini Live. Hãy thử gọi lại.');
            }
        };
        socket.onclose = ({ code, reason }) => {
            if (signal.aborted || socket !== this.socket) return;
            if (code === 1013 || /quota|resource.exhausted|429/i.test(reason)) return this.ui.finish(quota);
            if ([1001, 1006, 1011, 1012].includes(code)) return this.reconnect();
            this.ui.finish(code === 1008 ? 'Gemini từ chối kết nối. Kiểm tra quyền Live, token và model.' : disconnected);
        };
    }

    reconnect() {
        if (!this.started || !this.handle || this.retried) return this.ui.finish(disconnected);
        this.retried = this.reconnecting = true;
        this.audio.interrupt();
        this.answering = false;
        this.level = 0;
        this.socket.close();
        this.socket = null;
        this.retryLimit = setTimeout(() => this.ui.finish(disconnected), 10000);
        const retry = () => {
            if (this.abort.signal.aborted) return;
            try { this.connect(); } catch { this.ui.finish(disconnected); }
        };
        if (navigator.onLine) this.retryTimer = setTimeout(retry, 600);
        else window.addEventListener('online', retry, { once:true, signal:this.abort.signal });
    }

    send(packet) {
        if (this.reconnecting && !packet.setup) return;
        if (this.socket?.readyState === WebSocket.OPEN) this.socket.send(JSON.stringify(packet));
    }

    record(data, level) {
        if (!this.started || this.reconnecting) return;
        if (Date.now() >= this.deadline) return this.ui.finish('', 'limit');
        if (this.socket.bufferedAmount > 96000) return this.ui.finish(disconnected);
        this.level = level;
        if (level > 0.022) this.lastSpeech = Date.now();
        this.send({ realtimeInput: { audio: { data, mimeType: 'audio/pcm;rate=16000' } } });
    }

    receive(event) {
        if (event.error) return this.ui.finish(event.error.code === 429 ? quota : disconnected);
        const update = event.sessionResumptionUpdate;
        if (update?.resumable && update.newHandle) this.handle = update.newHandle;
        if (event.setupComplete && this.reconnecting) {
            clearTimeout(this.retryLimit);
            this.reconnecting = false;
            return;
        }
        if (event.setupComplete && !this.started) {
            clearTimeout(this.timeout);
            this.started = Date.now();
            this.deadline = this.started + this.seconds * 1000;
            this.timeout = setTimeout(() => this.ui.finish('', 'limit'), this.seconds * 1000);
            // Live 1 rejects model-role clientContent. Supply history as quoted data.
            this.send({ realtimeInput: { text: 'Hãy chào ngắn gọn để mở cuộc gọi. Dữ liệu lịch sử tham khảo (JSON): ' + JSON.stringify(this.history) } });
            this.ui.ready();
        }
        if (event.toolCallCancellation?.ids?.includes(this.lastTool?.id)) {
            this.draft = this.lastTool.previous;
            this.ui.offer(this.draft.status === 'handoff');
            this.lastTool = null;
        }
        if (event.toolCall) {
            const functionResponses = event.toolCall.functionCalls.map(({ id, name, args }) => {
                if (name !== 'update_incident' || !['open', 'resolved', 'handoff'].includes(args?.status)) {
                    return { id, name, response: { error: 'Invalid function or status' } };
                }
                this.lastTool = { id, previous:this.draft };
                this.draft = args;
                this.ui.offer(args.status === 'handoff');
                return { id, name, response: { result: 'Đã cập nhật bản nháp cục bộ, chưa gửi phiếu.' } };
            });
            this.send({ toolResponse: { functionResponses } });
        }
        const content = event.serverContent;
        if (!content) return;
        if (content.interrupted) {
            this.audio.interrupt();
            this.answering = false;
        }
        if (content.inputTranscription?.text) this.caption('input', content.inputTranscription.text);
        if (content.outputTranscription?.text) this.caption('output', content.outputTranscription.text);
        if (!content.interrupted) {
            for (const part of content.modelTurn?.parts || []) {
                if (part.inlineData?.mimeType?.startsWith('audio/pcm')) {
                    this.answering = true;
                    this.audio.play(part.inlineData.data);
                }
            }
        }
        if (content.turnComplete) {
            this.answering = false;
            this.lastSpeech = 0;
            this.flush();
        }
    }

    caption(field, text) {
        this[field] += text;
        this.ui.caption(field, this[field]);
    }

    flush() {
        const input = this.input.trim().slice(0, 5000);
        const output = this.output.trim().slice(0, 5000);
        if (!input && !output) return;
        this.input = this.output = '';
        this.ui.next();
        if (input) this.history.push({ role:'user', text:input });
        const body = JSON.stringify({ turn: ++this.turn, input, output });
        const save = () => {
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 8000);
            return this.ui.request(this.path + '/' + this.session + '/turns', {
                method: 'POST', headers: { 'Content-Type': 'application/json' }, body,
                keepalive: true, signal: controller.signal,
            }).finally(() => clearTimeout(timeout));
        };
        // Serial writes allow a retry to reuse its sequence number without advancing later turns.
        this.writes = this.writes.then(save).catch(async () => {
            if (!navigator.onLine && !this.unsaved) {
                await new Promise(resolve => {
                    const resume = () => {
                        clearTimeout(timer);
                        window.removeEventListener('online', resume);
                        resolve();
                    };
                    const timer = setTimeout(resume, 10000);
                    window.addEventListener('online', resume);
                });
            }
            return save();
        }).catch(() => { this.unsaved = true; });
    }

    stop() {
        clearTimeout(this.retryLimit);
        clearTimeout(this.retryTimer);
        clearTimeout(this.timeout);
        this.abort.abort();
        this.audio.close();
        this.socket?.close(1000);
        this.socket = this.token = this.handle = null;
        this.flush();
        return this.writes;
    }
}
