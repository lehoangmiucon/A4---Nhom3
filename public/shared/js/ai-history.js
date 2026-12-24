window.createAiHistory = ({ request, open, back, ticketUrl }) => {
    const get = id => document.getElementById(id);
    const panel = get('ai-history');
    const query = get('ai-query');
    const list = get('ai-list');
    const hint = get('ai-hint');
    const more = get('ai-more');
    const status = {
        ACTIVE: 'Tiếp tục', RESOLVED: 'Đã giải quyết', ESCALATED: 'Đã gửi phiếu',
        CANCELLED: 'Đã hủy', EXPIRED: 'Hết hạn',
    };
    const node = (tag, text, className = '') => {
        const el = document.createElement(tag);
        el.className = className;
        el.textContent = text;
        return el;
    };
    const vnDay = date => Math.floor((date.getTime() + 7 * 3600000) / 86400000);
    const format = (date, today) => date.toLocaleString('vi-VN', {
        timeZone: 'Asia/Ho_Chi_Minh',
        ...(today ? { hour:'2-digit', minute:'2-digit' } : { day:'2-digit', month:'2-digit' }),
    });
    let version = 0, page = 0, debounce, previous;
    const seen = new Set();
    let pending;
    function invalidate() {
        version++;
        clearTimeout(debounce);
        pending?.abort();
        pending = null;
        more.hidden = true;
        list.removeAttribute('aria-busy');
    }
    function append(chat) {
        if (seen.has(chat.id)) return;
        seen.add(chat.id);
        const date = new Date(chat.last_activity_at);
        const days = vnDay(new Date()) - vnDay(date);
        const group = days <= 0 ? 'Hôm nay' : days === 1 ? 'Hôm qua' :
            days <= 7 ? '7 ngày qua' : days <= 30 ? '30 ngày qua' : 'Trước đó';
        if (previous !== group) list.append(node('h3', group));
        previous = group;
        const row = node('div', '', 'ai-row ' + chat.status);
        const select = node('button', '', 'ai-select');
        const voice = chat.channel === 'voice';
        select.classList.toggle('voice', voice);
        select.append(node('strong', chat.title), node('time', format(date, days <= 0)),
            node('span', status[chat.status]), node('small', (voice ? 'Có thoại' : 'Chat') + ' #' + chat.id));
        select.onclick = () => open(chat);
        const remove = node('button', '×', 'ai-delete');
        remove.title = 'Xóa cuộc trò chuyện';
        remove.setAttribute('aria-label', 'Xóa ' + chat.title);
        remove.onclick = async () => {
            if (!confirm('Xóa vĩnh viễn “' + chat.title + '” và ảnh trong phiên? Phiếu hỗ trợ vẫn được giữ.')) return;
            remove.disabled = true;
            try {
                await request('/conversations/' + chat.id, { method:'DELETE' });
                if (!panel.hidden) await load();
            } catch (error) {
                remove.disabled = false;
                alert(error.message);
            }
        };
        row.append(select, remove);
        if (chat.ticket) {
            const link = node('a', chat.ticket.ticket_number + ' · Xem phiếu ›');
            link.href = ticketUrl(chat.ticket.id);
            row.append(link);
        }
        list.append(row);
    }
    async function load(next = 1) {
        invalidate();
        const token = version;
        const controller = pending = new AbortController();
        list.setAttribute('aria-busy', 'true');
        const timeout = setTimeout(() => controller.abort(), 15000);
        if (next === 1) {
            previous = null;
            seen.clear();
            list.replaceChildren();
            get('ai-results').scrollTop = 0;
        }
        hint.textContent = 'Đang tải…';
        try {
            const result = await request('/assistant?' + new URLSearchParams({ q: query.value.trim(), page: next }),
                { signal: controller.signal });
            if (token !== version) return;
            if (!Array.isArray(result?.data)) throw new Error('Không đọc được lịch sử. Hãy thử lại.');
            result.data.forEach(append);
            page = next;
            more.hidden = !result.more;
            more.textContent = 'Tải thêm';
            hint.textContent = seen.size ? '' : query.value.trim() ? 'Không tìm thấy cuộc trò chuyện.' : 'Bạn chưa có lịch sử hỗ trợ.';
        } catch (error) {
            if (token !== version) return;
            hint.textContent = controller.signal.aborted ? 'Tải lịch sử quá lâu. Hãy thử lại.' : error.message;
            page = next - 1;
            more.hidden = false;
            more.textContent = 'Thử lại';
        } finally {
            clearTimeout(timeout);
            if (token === version) {
                pending = null;
                list.removeAttribute('aria-busy');
            }
        }
    }
    query.oninput = () => {
        invalidate();
        list.replaceChildren();
        hint.textContent = 'Đang tìm…';
        debounce = setTimeout(() => load(), 250);
    };
    more.onclick = () => load(page + 1);
    get('ai-back').onclick = back;
    return {
        show() {
            panel.hidden = false;
            query.value = '';
            get('ai-new').focus();
            load();
        },
        hide() {
            invalidate();
            panel.hidden = true;
        },
    };
};
