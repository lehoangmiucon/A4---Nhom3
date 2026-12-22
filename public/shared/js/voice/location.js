const directories = { campuses: 'cơ sở', buildings: 'tòa nhà', floors: 'tầng', list: 'phòng' };
const numbers = ['trệt', 'một', 'hai', 'ba', 'bốn', 'năm', 'sáu', 'bảy', 'tám', 'chín'];

// Only extract explicit filters. The server resolves and authorizes all results.
function spokenRequest(text) {
    const line = text.toLowerCase().normalize('NFC');
    if (/^(?:dạ[ ,]+)?(?:(?:đọc|xem|kể|nói) )?(?:tiếp(?: theo| đi| nữa)?|trang sau|trang tiếp theo)[.!? ]*$/u.test(line.trim())) {
        return { action: 'next' };
    }
    const campus = /(?:cơ\s*sở|campus|\bcs)\s*(?:số\s*)?(\d+|một|hai|ba|bốn|năm|sáu|bảy|tám|chín)(?![\p{L}\d])/u.exec(line)?.[1];
    const floor = /tầng\s*(\d+|trệt|một|hai|ba|bốn|năm|sáu|bảy|tám|chín)(?![\p{L}\d])/u.exec(line)?.[1];
    const building = /(?:tòa(?: nhà)?|dãy|khu)\s+([a-z])(?![\p{L}\d])/u.exec(line)?.[1];
    const filters = { campus, building, floor: floor ? (numbers.includes(floor) ? numbers.indexOf(floor) : Number(floor)) : undefined };
    const remaining = line
        .replace(/(?:không phải|nhầm|sai) (?:là )?(?:phòng )?[a-z]{1,2}[ .-]?\d{3,4}[a-z]?(?![\p{L}\d])/gu, ' ')
        .replace(/(?:phòng )?[a-z]{1,2}[ .-]?\d{3,4}[a-z]?\s+(?:không đúng|bị nhầm|là sai)/gu, ' ');
    const rejected = remaining !== line || /nhầm phòng|sai phòng|không phải (?:là )?phòng/u.test(line);
    const codes = [...remaining.matchAll(/(?:^|[^\p{L}\d])([a-z]{1,2}[. -]?\d{3,4}[a-z]?)(?![\p{L}\d])/gu)];
    if (rejected && codes.length !== 1) return { action: 'clear' };
    const page = /trang\s+(\d+)(?![\p{L}\d])/u.exec(line)?.[1];
    const asksForList = /danh sách|liệt kê|(?:bao nhiêu|những|các|mấy) (?:phòng|tầng|tòa|dãy|khu|cơ sở)|(?:phòng|tầng|tòa|dãy|khu|cơ sở) (?:học )?(?:nào|gì)/u.test(line);
    if (!codes.length && asksForList && !/trang\s+\p{L}/u.test(line)) {
        if (campus && !/tầng\s+(?:mười|thứ)|(?:dãy|tòa|khu)\s+\d/u.test(line)) {
            if (line.includes('phòng')) return { action: 'list', ...filters, page };
            if (line.includes('tầng')) return { action: 'floors', campus, building, page };
            if (/tòa|dãy|khu/u.test(line)) return { action: 'buildings', campus, page };
        }
        if (!campus && /cơ sở (?:nào|gì)|(?:bao nhiêu|mấy|các|những|danh sách) cơ sở/u.test(line)
            && !/phòng|tòa|dãy|tầng/u.test(line)) return { action: 'campuses', page };
    }
    if (codes.length !== 1) return null;
    const room_code = codes[0][1].replace(/[. -]/g, '').toUpperCase();
    const inquiry = /ở đâu|nằm đâu|thông tin (?:về )?phòng|(?:cơ sở|tòa|dãy|tầng) (?:nào|mấy)|có phòng [^.!?]{1,20}không|[a-z]{1,2}[ .-]?\d{3,4}[a-z]?\s+có (?!cần |nên |thể )[^.!?,]{1,100} không(?: ạ| vậy)?[?. ]*$/u.test(line);
    if (!campus && !inquiry && !rejected && !line.includes('phòng') && line.trim().length > 12) return null;
    if (!campus && !inquiry && /cơ\s*sở|campus/.test(line)) return null;
    return { action: inquiry ? 'find' : 'lookup', room_code, ...filters };
}

export class CallLocation {
    speech = 0;
    candidate = null;
    confirmed = null;

    constructor(ui, path, location) {
        this.ui = ui;
        this.path = path;
        this.confirmed = location?.room_id ? location : null;
        this.savedId = this.id;
        this.render();
    }

    get id() {
        return this.confirmed?.room_id ?? null;
    }

    render() {
        const room = this.confirmed || this.candidate;
        const prefix = this.confirmed ? 'Đã xác nhận' : 'Chờ xác nhận';
        this.ui.location(room ? prefix + ' · ' + room.label : '', Boolean(this.candidate));
    }

    beginSpeech() {
        this.speech++;
        this.previousPage = this.directory;
        this.directory = null;
        this.lastToolId = null;
        this.spoken = '';
        this.observed = null;
        this.heard = null;
        this.cancel();
    }

    observe(delta, finished, onResult, speaking = false) {
        if (!this.speech) return;
        if (delta) this.spoken = (this.spoken + delta).slice(0, 5000);
        if (!this.spoken || this.spoken.includes('Kết quả danh mục phòng Helpdesk')) return;
        clearTimeout(this.timer);
        this.heard = spokenRequest(this.spoken);
        // Late ASR must not replace an in-flight or completed Live tool call.
        if (this.lastToolId != null && this.lastToolId !== this.localId) return;
        if (speaking && !finished) return;
        if (this.candidate && this.speech > this.proposedAt &&
            /^(?:dạ[ ,]+)?(?:đúng|chính xác) (?:là )?(?:phòng|vị trí|địa điểm)(?: này| đó)?(?: rồi)?[.! ]*$/iu.test(this.spoken.trim())) {
            this.timer = setTimeout(() => {
                if (this.candidate) onResult(this.confirm());
            }, finished ? 0 : 300);
            return;
        }
        if (!this.heard || (this.heard.action === 'next' && !this.previousPage)) return;
        const request = this.heard;
        const key = JSON.stringify(request);
        if (this.observed?.key === key) return;
        const speech = this.speech;
        this.timer = setTimeout(async () => {
            if (speech !== this.speech || this.observed?.key === key) return;
            const id = this.localId = Symbol('spoken room');
            const result = await this.resolve(id, request);
            if (speech !== this.speech || this.lastToolId !== id || !result) return;
            onResult(result);
        }, finished ? 0 : 220);
    }

    confirm() {
        if (!this.candidate) return null;
        this.cancel();
        this.ui.directory('');
        this.directory = null;
        this.spoken = '';
        this.heard = null;
        this.observed = null;
        this.lastToolId = null;
        this.confirmed = this.candidate;
        this.candidate = null;
        this.render();
        return { status: 'confirmed', location: this.confirmed.label };
    }

    cancel() {
        clearTimeout(this.timer);
        if (this.lookup) this.ui.directory('');
        this.lookup?.abort();
        this.lookup = null;
        this.lookupId = null;
    }

    revoke(id) {
        if (id === this.lookupId) this.cancel();
        if (id !== this.lastToolId) return;
        this.observed = null;
        if (this.readOnly) {
            this.directory = this.previousPage;
            this.ui.directory('');
            this.render();
            return;
        }
        this.confirmed = this.candidate = null;
        this.render();
    }

    handle(id, args) {
        if (args.action === 'confirm' && this.heard?.action === 'lookup'
            && this.heard.room_code === this.candidate?.room_code && !this.heard.campus && !this.heard.building
            && this.heard.floor === undefined) return this.query(id, args);
        if (this.heard && (this.heard.action !== 'next' || this.previousPage)) args = this.heard;
        if (['clear', 'confirm'].includes(args.action)) return this.query(id, args);
        return this.resolve(id, args);
    }

    resolve(id, args) {
        const key = JSON.stringify(args);
        if (key === this.observed?.key) {
            // A Live function call owns the answer once it joins a local lookup.
            this.lastToolId = id;
            this.lookupId = id;
            return this.observed.promise;
        }
        const promise = this.query(id, args);
        this.observed = { key, promise };
        return promise;
    }

    async query(id, args) {
        this.cancel();
        this.ui.directory('');
        this.lastToolId = id;
        this.readOnly = true;
        const advancing = args.action === 'next';
        if (advancing) {
            this.directory = this.previousPage;
            if (!this.previousPage?.more) {
                this.ui.directory('Không có trang kế tiếp.');
                return { status: 'no_next_page', instruction: 'Không có trang kế tiếp.' };
            }
            args = { ...this.previousPage.filters, page: this.previousPage.page + 1 };
        }
        const mode = args.action === 'lookup' && args.campus && !args.room_code ? 'list' : args.action;
        const listing = Object.hasOwn(directories, mode);
        if (!advancing) this.directory = null;
        if (args.action === 'confirm') {
            if (this.confirmed) return { status: 'confirmed', location: this.confirmed.label };
            if (!this.candidate || this.speech <= this.proposedAt) {
                return { status: 'unconfirmed', instruction: 'Tra phòng, đọc lại vị trí rồi chờ người dùng xác nhận.' };
            }
            return this.confirm();
        }
        if (listing || mode === 'find') {
            if (mode === 'find' && !args.room_code) return { status: 'missing_room' };
            if (listing && mode !== 'campuses' && !args.campus) return { status: 'missing_campus', instruction: 'Hỏi tên hoặc số cơ sở.' };
        } else {
            if (!['lookup', 'clear'].includes(args.action)) return { error: 'Hành động không hợp lệ.' };
            if (args.action === 'lookup' && !args.room_code) return { status: 'missing_room', instruction: 'Hỏi mã phòng hoặc tên phòng.' };
            this.readOnly = false;
            this.confirmed = this.candidate = null;
            this.render();
            if (args.action === 'clear') return { status: 'cleared' };
        }

        const controller = this.lookup = new AbortController();
        this.ui.directory('Đang tra cứu…');
        this.lookupId = id;
        const timer = setTimeout(() => controller.abort(), 4500);
        const room_code = listing ? undefined : args.room_code?.toString().trim();
        const building = ['campuses', 'buildings'].includes(mode) ? undefined : args.building?.toString().trim();
        const campus = mode === 'campuses' ? undefined : args.campus?.toString().trim();
        const floor = listing && mode !== 'list' ? undefined : args.floor;
        try {
            const { rooms, items, more, total, page } = await this.ui.request(this.path + '/rooms', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ mode: listing ? mode : 'lookup', room_code, building, campus, floor, page: listing ? args.page : undefined }),
                signal: controller.signal,
            });
            if (this.lookup !== controller) return null;
            this.ui.directory('');
            if (listing) {
                const entries = mode === 'list' ? rooms.map(room => room.label) : items;
                this.directory = { filters: { action: mode, campus, building, floor }, page, more };
                const labels = mode === 'list' ? rooms.map(room => room.room_code) : items;
                this.ui.directory(entries.length
                    ? total + ' ' + directories[mode] + ' · Trang ' + page + ' · ' + labels.join(', ')
                        + (more ? ' · Nói “tiếp” để nghe thêm.' : '')
                    : total ? 'Trang này trống. Hãy thử trang 1.' : 'Không tìm thấy ' + directories[mode] + ' phù hợp.');
                return {
                    status: 'directory', type: directories[mode], campus, building, floor, entries, total, page, more,
                    instruction: entries.length ? 'Nêu tổng số và đọc các kết quả được hỏi. Nếu còn, mời nghe tiếp.'
                        : 'Không có kết quả trên trang này. Kiểm tra bộ lọc hoặc số trang.',
                };
            }
            if (mode === 'find') {
                const choices = rooms.map(room => room.label);
                this.ui.directory(choices.join(' · ') || 'Không tìm thấy phòng phù hợp.');
                return { status: choices.length ? 'found' : 'not_found', choices, instruction: 'Chỉ trả lời thông tin, chưa chọn phòng sửa chữa.' };
            }
            if (!rooms.length) {
                this.ui.location('Không tìm thấy phòng khớp với vị trí vừa nghe.');
                return { status: 'not_found', instruction: 'Hỏi lại mã phòng và cơ sở.' };
            }
            if (rooms.length > 1) {
                this.ui.location('Có nhiều phòng trùng mã. Bạn cho biết thêm cơ sở hoặc tòa nhà nhé.');
                return { status: 'ambiguous', choices: rooms.map(room => room.label), instruction: 'Hỏi thêm cơ sở hoặc tòa rồi tra lại.' };
            }
            this.candidate = rooms[0];
            this.proposedAt = this.speech;
            this.render();
            return { status: 'pending', location: this.candidate.label, instruction: 'Đọc lại vị trí và chờ câu trả lời xác nhận.' };
        } catch (error) {
            if (this.lookup !== controller) return null;
            const reason = error.status === 422 ? 'Chưa đọc được mã phòng hoặc cơ sở. Bạn vui lòng nói lại.'
                : error.status === 429 ? 'Tra cứu quá nhanh. Hãy thử lại sau ít phút.'
                : [401, 403, 419].includes(error.status) ? 'Phiên tra cứu hết hạn. Hãy mở lại cuộc gọi.'
                : 'Chưa kết nối được danh mục phòng. Bạn có thể thử lại.';
            this.ui.directory(reason, true);
            return { status: 'unavailable', instruction: reason };
        } finally {
            clearTimeout(timer);
            if (this.lookup === controller) {
                this.lookup = null;
                this.lookupId = null;
            }
        }
    }
}
