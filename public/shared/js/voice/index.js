import { LiveCall } from './live.js';
import { openDraft } from './draft.js';

export function mountVoice(chat) {
    const get = id => document.getElementById(id);
    const active = get('chat-active');
    const panel = get('voice-call');
    const outcome = get('voice-outcome');
    const captions = get('voice-captions');
    const clock = get('voice-clock');
    const state = get('voice-state');
    const mic = get('voice-mic');
    const speaker = get('voice-speaker');
    const draft = get('voice-draft');
    const start = get('voice-button').content.firstElementChild.cloneNode(true);
    const emptyStart = start.cloneNode(true);
    get('chat-send').before(start);
    get('chat-empty-send')?.before(emptyStart);
    let call, last, timer, lines, saving;
    const format = value => String(value).padStart(2, '0');
    const toggle = (button, off, label) => {
        button.setAttribute('aria-pressed', String(off));
        button.title = (off ? 'Bật ' : 'Tắt ') + label;
        button.setAttribute('aria-label', button.title);
    };

    function tick() {
        const { audio, started, answering, level, lastSpeech } = call;
        const now = Date.now();
        if (now >= call.deadline) return finish('', 'limit');
        const elapsed = Math.floor((now - started) / 1000);
        const time = format(Math.floor(elapsed / 60)) + ':' + format(elapsed % 60);
        if (clock.textContent !== time) clock.textContent = time;
        const speaking = answering || audio.sources.size;
        const thinking = now - lastSpeech > 500 && now - lastSpeech < 9000;
        const label = call.reconnecting ? 'Mất kết nối, đang kết nối lại…' :
            speaking ? 'Đang trả lời…' : audio.muted ? 'Đã tắt mic' :
            thinking ? 'Đang phân tích…' : 'Đang lắng nghe…';
        if (state.textContent !== label) state.textContent = label;
        const volume = Math.max(audio.volume(), audio.muted ? 0 : level);
        get('voice-orb').style.setProperty('--level', 1 + Math.min(.22, volume * 1.8));
    }

    function caption(field, text) {
        if (!lines[field]) {
            const line = lines[field] = document.createElement('p');
            line.className = field === 'input' ? 'user' : 'assistant';
            line.setAttribute('aria-label', field === 'input' ? 'Bạn' : 'Trợ lý');
            captions.append(line);
        }
        lines[field].textContent = text;
        captions.scrollTop = captions.scrollHeight;
    }

    function finish(error = '', mode = 'end') {
        if (!call) return;
        const ended = call;
        call = null;
        clearInterval(timer);
        const writes = ended.stop();
        panel.hidden = clock.hidden = true;
        active.classList.remove('calling');
        chat.restore();
        captions.replaceChildren();
        lines = {};
        const status = ended.draft.status;
        const ask = ended.started && ['end', 'limit'].includes(mode) && status !== 'resolved';
        outcome.hidden = !ask;
        if (ask) {
            last = ended;
            const agreed = status === 'handoff' && chat.canReport;
            outcome.querySelector('strong').textContent = agreed ? 'Phiếu nháp chưa gửi' : 'Sự cố của bạn đã được giải quyết chưa?';
            outcome.querySelector('[data-choice=resolved]').hidden = agreed;
            outcome.querySelector('[data-choice=report]').textContent = agreed ? 'Kiểm tra và gửi phiếu' : 'Chưa giải quyết, cần nhân viên hỗ trợ';
            if (!chat.canReport) outcome.querySelector('[data-choice=report]').textContent = 'Mở danh sách phiếu';
            outcome.querySelector('strong').focus();
        } else if (mode !== 'leave') {
            get('chat-message-input').focus();
        }
        if (error) chat.notice(error);
        else if (mode === 'limit') chat.notice('Cuộc gọi đã đạt giới hạn thời gian.');
        trackWrites(writes, ended, mode);
    }

    function trackWrites(writes, ended, mode) {
        const pending = writes.then(() => {
            if (ended.session) chat.refresh().catch(() => {});
            if (ended.unsaved && mode !== 'leave') chat.notice('Một phần phụ đề chưa lưu được. Bạn vẫn có thể nhắn tin.');
        }).finally(() => { if (saving === pending) saving = null; });
        saving = pending;
    }

    function begin(fromEmpty) {
        if (call) return;
        if (saving || chat.busy()) return chat.notice('Đang đồng bộ hội thoại. Vui lòng thử lại sau giây lát.');
        last = null;
        lines = {};
        chat.notice('');
        chat.prepare(fromEmpty);
        active.classList.add('calling');
        outcome.hidden = draft.hidden = true;
        panel.hidden = clock.hidden = false;
        clock.textContent = '00:00';
        state.textContent = 'Đang kết nối…';
        mic.disabled = speaker.disabled = true;
        toggle(mic, false, 'mic');
        toggle(speaker, false, 'loa');
        get('voice-end').focus();
        const session = call = new LiveCall({
            request:chat.request, conversation:() => chat.conversation(fromEmpty, () => call === session),
            caption, next:() => { lines = {}; }, offer:visible => { draft.hidden = !visible || !chat.canReport; },
            ready() {
                mic.disabled = speaker.disabled = false;
                tick();
                timer = setInterval(tick, 70);
            },
            finish:(...args) => { if (call === session) finish(...args); },
        });
        session.start();
    }

    start.onclick = () => begin(false);
    emptyStart.onclick = () => begin(true);
    get('voice-text').onclick = () => finish('', 'text');
    get('voice-end').onclick = () => finish();
    mic.onclick = () => {
        const muted = !call.audio.muted;
        call.audio.microphone(muted);
        if (muted) call.send({ realtimeInput:{ audioStreamEnd:true } });
        toggle(mic, muted, 'mic');
    };
    speaker.onclick = () => {
        const audio = call.audio;
        audio.silent = !audio.silent;
        if (audio.silent) audio.interrupt();
        toggle(speaker, audio.silent, 'loa');
    };
    draft.onclick = () => {
        const ended = call;
        finish();
        openDraft(chat.root, ended);
    };
    outcome.onclick = event => {
        const choice = event.target.dataset.choice;
        if (!choice) return;
        if (choice === 'report') {
            if (chat.canReport) openDraft(chat.root, last);
            else window.open(chat.root + '/admin/pages/incidents', '_blank', 'noopener');
        }
        if (choice === 'resolved') {
            const ended = last;
            ended.input = 'Đã giải quyết';
            ended.flush();
            trackWrites(ended.writes, ended);
        }
        outcome.hidden = true;
        last = null;
        if (choice === 'close') chat.close();
        else get('chat-message-input').focus();
    };
    function leave() {
        finish('', 'leave');
        outcome.hidden = true;
        last = null;
    }
    get('chat-composer').addEventListener('submit', () => {
        if (!call && get('chat-message-input').value.trim()) {
            outcome.hidden = true;
            last = null;
        }
    });
    window.addEventListener('pagehide', leave);
    function header() {
        start.hidden = !chat.isAssistant();
        get('chat-messages').classList.toggle('voice-intro', !start.hidden);
        if (call) get('chat-subtitle').textContent = 'Cuộc gọi thoại với AI';
    }
    header();
    return { leave, header, pending:() => saving, active:() => Boolean(call) };
}
