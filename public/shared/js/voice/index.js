import { LiveCall } from './live.js?v=20261222-fix';
import { openDraft } from './draft.js?v=20261223-native-report';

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
    const locationLabel = get('voice-location');
    const directory = get('voice-directory');
    const confirmRoom = get('voice-confirm-room');
    const start = get('voice-button').content.firstElementChild.cloneNode(true);
    const emptyStart = start.cloneNode(true);
    if (chat.startSlot) {
        const label = document.createElement('span');
        label.textContent = 'Gọi AI';
        start.append(label);
        chat.startSlot.append(start);
    } else {
        get('chat-send').before(start);
    }
    get('chat-empty-send')?.before(emptyStart);
    const orb = get('voice-orb');
    const hint = get('voice-hint');
    const report = outcome.querySelector('[data-choice=report]');
    const retry = outcome.querySelector('[data-choice=retry]');
    const sync = get('voice-sync');
    let call, last, timer, lines, saving;
    let amplitude = 0;
    const format = value => String(value).padStart(2, '0');
    const toggle = (button, off, label) => {
        button.setAttribute('aria-pressed', String(off));
        button.title = (off ? 'Bật ' : 'Tắt ') + label;
        button.setAttribute('aria-label', button.title);
    };

    function display(mode, text, detail = '') {
        if (panel.dataset.state !== mode) panel.dataset.state = mode;
        if (state.textContent !== text) state.textContent = text;
        if (hint.textContent !== detail) hint.textContent = detail;
    }

    function renderState(now) {
        const { audio, reconnecting, waiting, answering, gate, resumed } = call;
        if (reconnecting) return display('connecting', 'Đang kết nối lại…', 'Tạm dừng thu âm');
        if (audio.ctx.state !== 'running') return display('muted', 'Âm thanh tạm dừng', 'Chạm vào màn hình để tiếp tục');
        if (audio.track.muted && !audio.muted) return display('muted', 'Micro bị gián đoạn', 'Kiểm tra thiết bị thu âm');
        const micHint = audio.muted ? 'Mic đang tắt' : 'Bạn có thể nói để ngắt lời';
        const playing = audio.playing;
        if (playing) {
            if (!call.playing) call.trace('playback-start');
            call.lastPlayed = now;
        }
        call.playing = playing;
        if (playing || (answering && now - call.lastPlayed < 240)) {
            return display('speaking', audio.silent ? 'Đang hiện phụ đề' : 'Trợ lý đang nói', micHint);
        }
        const hearing = gate.active && gate.voiced >= 5 && gate.quiet < 15 && !answering
            && (call.userTurn && call.awaitingInput || !waiting && gate.duration < 150);
        if (!audio.muted && (call.serverSpeaking || hearing)) {
            return display('listening', 'Đang nghe bạn nói', audio.silent ? 'Loa đang tắt' : '');
        }
        if (call.location.lookup) return display('processing', 'Đang tra cứu phòng…', 'Kiểm tra danh mục của trường');
        if (audio.sources.size) return display('speaking', audio.silent ? 'Đang hiện phụ đề' : 'Trợ lý đang nói', micHint);
        if (answering) return display('processing', 'Đang nhận âm thanh…', micHint);
        if (waiting) {
            const detail = now - waiting > 4000 ? 'Phản hồi lâu hơn dự kiến' : 'Bạn vẫn có thể nói thêm';
            return display('processing', call.waitingForToolReply ? 'Đang nhận kết quả…' : 'Đang chờ trả lời…',
                audio.muted ? 'Mic đang tắt' : detail);
        }
        if (audio.muted) return display('muted', 'Đã tắt mic', 'Bật mic để tiếp tục nói');
        if (now - call.audioGap < 3500) return display('listening', 'Chưa nghe rõ', 'Bạn có thể nhắc lại ý vừa nói');
        if (now - resumed < 5000) return display('listening', 'Đã kết nối lại', 'Bạn có thể nhắc lại ý vừa nói');
        const remaining = Math.ceil((call.deadline - now) / 1000);
        const detail = remaining <= 30 ? 'Còn ' + remaining + ' giây' : '';
        display('listening', 'Đang lắng nghe', audio.silent ? 'Loa đang tắt' : detail);
    }

    function tick() {
        const now = Date.now();
        call.tick(now);
        if (!call) return;
        const elapsed = Math.floor((now - call.started) / 1000);
        const time = format(Math.floor(elapsed / 60)) + ':' + format(elapsed % 60);
        if (clock.textContent !== time) clock.textContent = time;
        renderState(now);
        if (document.hidden) return;
        const { audio, gate, level } = call;
        const volume = audio.playing ? audio.volume() : gate.active ? level : 0;
        const target = Math.min(1, Math.sqrt(volume * 4));
        amplitude += (target - amplitude) * (target > amplitude ? 0.72 : 0.28);
        const scale = (1 + amplitude * 0.19).toFixed(3);
        if (orb.style.getPropertyValue('--level') !== scale) orb.style.setProperty('--level', scale);
    }

    function caption(field, text) {
        const follow = captions.scrollHeight - captions.scrollTop - captions.clientHeight < 44;
        if (!lines[field]) {
            const line = lines[field] = document.createElement('p');
            line.className = field === 'input' ? 'user' : 'assistant';
            line.setAttribute('aria-label', field === 'input' ? 'Bạn' : 'Trợ lý');
            captions.append(line);
            if (captions.childElementCount > 80) captions.firstElementChild.remove();
        }
        lines[field].textContent = text;
        if (follow) captions.scrollTop = captions.scrollHeight;
    }

    function finish(error = '', mode = 'end') {
        if (!call) return;
        const ended = call;
        call = null;
        clearInterval(timer);
        const writes = ended.stop(!error && mode !== 'leave');
        panel.hidden = clock.hidden = true;
        active.classList.remove('calling');
        chat.restore(mode);
        captions.replaceChildren();
        lines = {};
        const ask = ended.started && ['end', 'limit'].includes(mode);
        outcome.hidden = !ask;
        if (ask) {
            last = ended;
            const agreed = ended.status === 'handoff' && chat.canReport;
            const title = outcome.querySelector('strong');
            title.textContent = agreed ? 'Kiểm tra phiếu trước khi gửi' : 'Sự cố đã được giải quyết chưa?';
            if (error) title.textContent = 'Cuộc gọi bị gián đoạn';
            if (mode === 'limit') title.textContent = 'Đã hết thời gian gọi';
            retry.hidden = !error && mode !== 'limit';
            report.textContent = agreed ? 'Mở phiếu nháp' : 'Yêu cầu nhân viên IT hỗ trợ';
            if (!chat.canReport) report.textContent = 'Mở danh sách phiếu';
            report.disabled = retry.disabled = true;
            sync.textContent = 'Đang lưu nội dung cuộc gọi…';
            if (!chat.startSlot) title.focus();
        } else if (mode !== 'leave' && (!chat.startSlot || mode === 'text')) {
            const input = chat.currentId() ? get('chat-message-input') : get('chat-empty-message-input');
            input?.focus();
        }
        if (error) chat.notice(error);
        if (mode === 'text' && ended.id) chat.progress(ended.id, 'Đang lưu cuộc gọi để tiếp tục nhắn tin…');
        saving = writes.catch(() => { ended.unsaved = true; }).then(async () => {
            if (last === ended) {
                report.disabled = false;
                sync.textContent = ended.endFailed || ended.unsaved ? '' : ended.location?.confirmed?.label || '';
                const { session, brief, statements, savedBrief, unsaved } = ended;
                last = { session, brief, statements, savedBrief, unsaved, roomId: ended.location.id };
            }
            if (mode === 'leave' || !ended.id || ended.id !== chat.currentId()) return;
            if (ended.unsaved) chat.notice('Một phần phụ đề chưa lưu được. Hãy kiểm tra nội dung khi tiếp tục.');
            else if (ended.endFailed) chat.notice('Máy chủ chưa xác nhận kết thúc cuộc gọi.');
            try { await chat.refresh(ended.id); }
            catch {
                if (ended.id === chat.currentId()) chat.notice('Chưa cập nhật được lịch sử cuộc gọi.');
            }
        }).finally(() => {
            if (mode === 'text' && ended.id) chat.progress(ended.id, '');
            retry.disabled = false;
            saving = null;
        });
    }

    function begin(fromEmpty) {
        if (call || (!fromEmpty && !chat.isAssistant())) return;
        if (saving || chat.busy()) return chat.notice('Đang đồng bộ hội thoại. Vui lòng thử lại sau giây lát.');
        last = null;
        lines = {};
        amplitude = 0;
        orb.style.setProperty('--level', '1');
        chat.notice('');
        chat.prepare(fromEmpty);
        active.classList.add('calling');
        outcome.hidden = draft.hidden = true;
        directory.hidden = locationLabel.hidden = confirmRoom.hidden = true;
        panel.hidden = clock.hidden = false;
        clock.textContent = '00:00';
        display('connecting', 'Đang kết nối…', 'Cho phép dùng mic nếu được hỏi');
        mic.disabled = speaker.disabled = true;
        toggle(mic, false, 'mic');
        toggle(speaker, false, 'loa');
        get('voice-end').focus();
        const session = call = new LiveCall({
            request: chat.request,
            conversation: signal => chat.conversation(fromEmpty, () => call === session, signal),
            caption: (...args) => { if (call === session) caption(...args); },
            next: () => { if (call === session) lines = {}; },
            offer: visible => { draft.hidden = !visible || !chat.canReport; },
            directory(text, error = false) {
                if (call !== session) return;
                directory.textContent = text;
                directory.toggleAttribute('data-error', error);
                directory.hidden = !text;
                directory.scrollTop = 0;
            },
            location(text, pending = false) {
                if (call !== session) return;
                locationLabel.textContent = text;
                locationLabel.hidden = !text;
                confirmRoom.hidden = !pending;
            },
            ready() {
                mic.disabled = speaker.disabled = false;
                timer = setInterval(tick, 60);
                tick();
            },
            finish: (...args) => { if (call === session) finish(...args); },
        });
        session.start();
    }

    start.onclick = () => begin(false);
    emptyStart.onclick = () => begin(true);
    get('voice-text').onclick = () => finish('', 'text');
    get('voice-end').onclick = draft.onclick = () => finish();
    confirmRoom.onclick = () => {
        if (!call?.location?.candidate) return;
        call.locationResult(call.location.confirm());
        mic.focus();
    };
    mic.onclick = () => {
        const muted = call.toggleMicrophone();
        toggle(mic, muted, 'mic');
    };
    speaker.onclick = () => {
        const audio = call.audio;
        audio.speaker(!audio.silent);
        toggle(speaker, audio.silent, 'loa');
    };
    outcome.onclick = event => {
        const choice = event.target.dataset.choice;
        if (!choice || !last) return;
        if (choice === 'retry') return begin(false);
        if (choice === 'report') {
            if (saving || report.disabled) return;
            if (chat.canReport) openDraft(chat.root, last, chat.openReport);
            else window.open(chat.root + '/admin/pages/incidents', '_blank', 'noopener');
            return;
        }
        outcome.hidden = true;
        last = null;
        if (choice === 'resolved') return chat.sessionAction('RESOLVED');
        if (choice === 'continue' || choice === 'new') return chat.sessionAction(choice);
        if (choice === 'close') chat.close();
        else {
            chat.showText?.();
            get('chat-message-input').focus();
        }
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
        start.disabled = chat.starting();
        get('chat-messages').classList.toggle('voice-intro', !start.hidden);
        if (call) get('chat-subtitle').textContent = 'Cuộc gọi thoại với AI';
    }
    header();
    return { leave, header, start: () => begin(false), pending:() => saving, active:() => Boolean(call) };
}
