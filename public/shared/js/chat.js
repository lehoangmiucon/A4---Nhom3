(() => {
    const config = window.HELPDESK_CHAT_CONFIG || {};
    const apiBase = (config.apiBase || '/api/chat').replace(/\/+$/, '');
    const currentUserId = Number(config.currentUserId || 0);
    const currentUserRole = config.currentUserRole || 'student';
    const appRoot = apiBase.replace(/\/api\/chat\/?$/, '');
    const widget = document.getElementById('chat-widget-window');
    const frame = document.querySelector('.chat-frame');
    const list = document.getElementById('chat-conversation-list');
    const count = document.getElementById('conversation-count');
    const unreadBadges = document.querySelectorAll('[data-chat-unread]');
    const launcher = document.querySelector('.chat-widget-launcher');
    const search = document.getElementById('chat-search');
    const contacts = document.getElementById('chat-contact-results');
    const empty = document.getElementById('chat-empty');
    const active = document.getElementById('chat-active');
    const title = document.getElementById('chat-title');
    const subtitle = document.getElementById('chat-subtitle');
    const avatar = document.getElementById('chat-avatar');

    const messages = document.getElementById('chat-messages');
    const composer = document.getElementById('chat-composer');
    const input = document.getElementById('chat-message-input');
    const send = document.getElementById('chat-send');
    const imageInput = document.getElementById('chat-image-input');
    const imagePreview = document.getElementById('chat-image-preview');
    const imagePreviewThumbnail = document.getElementById('chat-image-preview-thumbnail');
    const imagePreviewName = document.getElementById('chat-image-preview-name');
    const imageRemove = document.getElementById('chat-image-remove');
    const notice = document.getElementById('chat-notice');
    const emptyComposer = document.getElementById('chat-empty-composer');
    const emptyInput = document.getElementById('chat-empty-message-input');
    const emptySend = document.getElementById('chat-empty-send');
    const emptyNotice = document.getElementById('chat-empty-notice');
    let conversations = [];
    let current = null;
    let lastId = 0;
    let resolving = false;
    let lastMessageDay = null;
    let lastMessageAt = null;
    let pollTimer = null;
    let conversationPollTimer = null;
    let launcherPollTimer = null;
    let searchTimer = null;
    let conversationRevision = 0;
    let latestInboxMessageId = null;
    const progress = document.getElementById('ai-progress');
    const confirmRoom = document.querySelector('[data-ai="confirm-room"]');
    const applyLocation = payload => {
        if (!('location_label' in payload)) return;
        current.location_label = payload.location_label;
        current.confirm_room = payload.confirm_room;
    };
    const showProgress = (id, text) => {
        if (current?.id !== id || current.type !== 'assistant') return;
        progress.textContent = text;
        progress.hidden = !text;
    };
    let imagePreviewUrl = null;
    let sendingMessage = false;
    let startingAssistantConversation = false;
    let voice, retryMessage;
    const voiceModule = new URL('./voice/index.js?v=20261224-voice', document.currentScript?.src || location.href);

    const clearImagePreview = () => {
        if (imagePreviewUrl) URL.revokeObjectURL(imagePreviewUrl);
        imagePreviewUrl = null;
        if (imageInput) imageInput.value = '';
        if (imagePreviewThumbnail) imagePreviewThumbnail.removeAttribute('src');
        if (imagePreviewName) imagePreviewName.textContent = '';
        if (imagePreview) imagePreview.hidden = true;
    };

    const showImagePreview = (image) => {
        if (!image || !imagePreview || !imagePreviewThumbnail) return;
        if (imagePreviewUrl) URL.revokeObjectURL(imagePreviewUrl);
        imagePreviewUrl = URL.createObjectURL(image);
        imagePreviewThumbnail.src = imagePreviewUrl;
        if (imagePreviewName) imagePreviewName.textContent = image.name;
        imagePreview.hidden = false;
    };

    const localizeError = (message, status) => {
        const normalized = String(message || '').trim().toLowerCase();
        if (normalized.includes('csrf token mismatch') || status === 419) {
            return 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang rồi thử lại.';
        }
        if (normalized.includes('unauthenticated') || status === 401) {
            return 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.';
        }
        if (normalized.includes('unauthorized') || status === 403) {
            return 'Bạn không có quyền thực hiện thao tác này.';
        }
        if (status === 404) return 'Không tìm thấy dữ liệu yêu cầu.';
        if (status === 429) return 'Bạn thao tác quá nhanh. Vui lòng chờ một lúc rồi thử lại.';
        if (status >= 500) return 'Máy chủ đang gặp sự cố. Vui lòng thử lại sau.';
        if (/[À-ỹ]/.test(message) && !/<(?:!doctype|html)/i.test(message)) return message;
        if (normalized.includes('invalid') || status === 422) {
            return 'Dữ liệu gửi lên chưa hợp lệ. Vui lòng kiểm tra lại.';
        }
        return 'Không thể thực hiện thao tác. Vui lòng kiểm tra lại và thử lại.';
    };

    const request = async (path, options = {}) => {
        let response;
        try {
            response = await fetch(`${apiBase}${path}`, {
                credentials: 'same-origin',
                ...options,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    ...(options.headers || {}),
                },
            });
        } catch (_) {
            throw new Error('Không thể kết nối máy chủ. Vui lòng kiểm tra mạng và thử lại.');
        }
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) {
            const rawMessage = payload.message || Object.values(payload.errors || {}).flat().join(' ');
            const message = localizeError(rawMessage, response.status);
            throw Object.assign(new Error(message), { status: response.status });
        }
        return payload;
    };

    const showNotice = (message) => {
        notice.textContent = message;
        notice.hidden = !message;
        if (emptyNotice) {
            emptyNotice.textContent = message;
            emptyNotice.hidden = !message;
        }
    };

    const conversationName = (conversation) => conversation.title || 'Cuộc trò chuyện';
    const confirmRemoval = conversation => new Promise(resolve => {
        if (document.querySelector('.chat-remove-dialog')) { resolve(false); return; }
        const dialog = document.createElement('dialog');
        dialog.className = 'chat-remove-dialog';
        dialog.setAttribute('aria-labelledby', 'chat-remove-title');
        const heading = document.createElement('h1'); heading.id = 'chat-remove-title';
        heading.textContent = 'Xóa cuộc trò chuyện?';
        const description = document.createElement('p');
        description.textContent = `Xóa “${conversationName(conversation)}” khỏi danh sách của bạn. Lịch sử vẫn được giữ và cuộc trò chuyện sẽ hiện lại khi có tin nhắn mới.`;
        const form = document.createElement('form'); form.method = 'dialog';
        const cancel = document.createElement('button'); cancel.type = 'submit'; cancel.value = 'cancel'; cancel.autofocus = true; cancel.textContent = 'Hủy';
        const remove = document.createElement('button'); remove.type = 'submit'; remove.value = 'remove'; remove.textContent = 'Xóa khỏi danh sách';
        form.append(cancel, remove); dialog.append(heading, description, form); document.body.append(dialog);
        dialog.addEventListener('close', () => { const accepted = dialog.returnValue === 'remove'; dialog.remove(); resolve(accepted); }, { once: true });
        dialog.showModal();
    });

    const removeConversation = async (conversation, button) => {
        try {
            if (!await confirmRemoval(conversation)) return;
            button.disabled = true;
            await request(`/conversations/${conversation.id}`, { method: 'DELETE' });
            conversationRevision++;
            conversations = conversations.filter(item => item.id !== conversation.id);
            if (current?.id === conversation.id) {
                current = null;
                if (pollTimer) window.clearInterval(pollTimer);
                pollTimer = null;
                messages.replaceChildren();
                active.hidden = true; empty.hidden = false;
                frame.classList.remove('thread-open');
            }
            showNotice('');
            renderConversations();
            (list.querySelector('.chat-conversation') || document.getElementById('chat-ai')).focus();
        } catch (error) { showNotice(error.message); }
        finally { button.disabled = false; }
    };
    const roleLabel = (role) => ({student: 'Sinh viên', teacher: 'Giảng viên', staff: 'Nhân viên kỹ thuật', admin: 'Quản lý'})[role] || 'Người dùng';

    const renderAvatar = (element, person, fallback) => {
        const source = person?.avatar_url || '';
        // Keep the existing image while polling the same profile.
        if (source && element.querySelector('img')?.getAttribute('src') === source) return;
        element.textContent = fallback;
        if (!source) return;
        const image = document.createElement('img');
        image.alt = '';
        image.width = 40;
        image.height = 40;
        image.addEventListener('error', () => {
            if (element.contains(image)) element.textContent = fallback;
        }, { once: true });
        image.src = source;
        element.replaceChildren(image);
    };

    const renderConversationAvatar = (element, conversation) => {
        const assistant = conversation.type === 'assistant';
        element.classList.toggle('assistant', assistant);
        renderAvatar(element, assistant ? null : conversation.participants?.[0],
            assistant ? '✦' : conversationName(conversation).slice(0, 1).toUpperCase());
    };

    const renderSession = () => {
        const ai = current.type === 'assistant';
        const closed = ai && current.status !== 'ACTIVE';
        active.classList.toggle('ai-thread', ai);
        composer.hidden = closed;
        document.getElementById('ai-actions').hidden = !ai;
        const resolved = closed && current.status === 'RESOLVED';
        const state = document.getElementById('ai-closed');
        state.hidden = !closed;
        state.textContent = !resolved ? 'Phiên đã đóng · Chỉ xem lại' : current.knowledge_submitted
            ? 'Đã gửi một bước vào Kho tri thức' : 'Đã giải quyết · Chưa gửi vào Kho tri thức';
        document.querySelector('[data-ai=knowledge]').hidden = !resolved || !!current.knowledge_submitted;
        document.getElementById('ai-options').hidden = closed;
        document.querySelector('[data-ai=report]').hidden = !canReport;
        const banner = document.getElementById('ai-ticket');
        banner.hidden = !ai || !current.ticket;
        banner.replaceChildren();
        if (!banner.hidden) {
            const link = document.createElement('a');
            link.href = ticketUrl(current.ticket.id);
            link.textContent = 'Phiếu ' + current.ticket.ticket_number + ' · Xem phiếu ›';
            const state = {
                new:'Chờ nhân viên tiếp nhận', assigned:'Đã phân công', reopened:'Đã mở lại',
                in_progress:'Đang xử lý', resolved:'Đã giải quyết', closed:'Đã đóng', rejected:'Đã từ chối',
            };
            banner.append(link, document.createTextNode(state[current.ticket.status] || current.ticket.status));
        }
    };

    const renderConversationHeader = () => {
        const room = current.type === 'assistant' && current.status === 'ACTIVE' && current.confirm_room;
        confirmRoom.hidden = !room;
        confirmRoom.textContent = room ? 'Xác nhận · ' + room.label : '';
        const isSupport = current.type === 'support';
        const participants = current.participants || [];
        const roles = participants.map((person) => roleLabel(person.role));
        const details = current.type === 'direct' ? ['Tin nhắn riêng', ...roles] : roles;
        title.textContent = current.type === 'assistant' && current.status === 'ACTIVE'
            ? 'Trợ lý Helpdesk' : conversationName(current);
        renderConversationAvatar(avatar, current);
        subtitle.textContent = current.type === 'assistant'
            ? current.location_label || new Date(current.last_activity_at).toLocaleString('vi-VN', {
                timeZone:'Asia/Ho_Chi_Minh', dateStyle:'short', timeStyle:'short',
            }) + (current.channel === 'voice' ? ' · Chat và thoại' : ' · Chat')
            : isSupport
                ? `Nhóm hỗ trợ · ${participants.length + 1} thành viên`
                : details.join(' · ');
        input.placeholder = isSupport ? 'Nhắn cho nhóm hỗ trợ…'
            : current.type === 'assistant' ? 'Nhắn cho Trợ lý Helpdesk…' : 'Nhập tin nhắn…';
        input.setAttribute('aria-label', isSupport ? 'Tin nhắn cho nhóm hỗ trợ' : 'Tin nhắn');
        voice?.header();
    };

    const timeZone = 'Asia/Ho_Chi_Minh';
    const calendarDate = new Intl.DateTimeFormat('en', {
        timeZone, year: 'numeric', month: 'numeric', day: 'numeric',
    });
    const calendarDay = (date) => {
        const parts = Object.fromEntries(calendarDate.formatToParts(date).map(({ type, value }) => [type, Number(value)]));
        return new Date(Date.UTC(parts.year, parts.month - 1, parts.day));
    };
    const messageTime = (date) => date.toLocaleTimeString('vi-VN', {
        timeZone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    });

    const messageDateInfo = (value) => {
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return null;
        const day = calendarDay(date);
        const key = day.toISOString().slice(0, 10);
        const dayOffset = (calendarDay(new Date()) - day) / 86400000;
        const time = messageTime(date);
        const weekdays = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
        const weekday = weekdays[(day.getUTCDay() + 6) % 7];
        const dateText = [
            String(day.getUTCDate()).padStart(2, '0'),
            String(day.getUTCMonth() + 1).padStart(2, '0'),
            day.getUTCFullYear(),
        ].join('/');
        const label = dayOffset === 0
            ? time
            : dayOffset === 1
                ? time + ' Hôm qua'
                : dayOffset < 7
                    ? time + ' ' + weekday
                    : time + ' ' + weekday + ' ' + dateText;
        return { key, label, date };
    };
    const renderConversations = () => {
        const query = !config.canSearchContacts ? (search?.value || '').trim().toLocaleLowerCase('vi') : '';
        const listedConversations = conversations.filter((conversation) => conversation.type !== 'assistant');
        const visibleConversations = query ? listedConversations.filter((conversation) => {
            const searchable = [conversation.title, conversation.last_message?.body, conversation.ticket?.title,
                conversation.ticket?.ticket_number, ...(conversation.participants || []).map((person) => `${person.name || ''} ${person.email || ''}`)]
                .filter(Boolean).join(' ').toLocaleLowerCase('vi');
            return searchable.includes(query);
        }) : listedConversations;
        const unreadTotal = listedConversations.reduce((total, conversation) => total + Number(conversation.unread_count || 0), 0);
        unreadBadges.forEach((badge) => {
            badge.textContent = unreadTotal > 99 ? '99+' : String(unreadTotal);
            badge.hidden = unreadTotal === 0;
            badge.setAttribute('aria-label', `${unreadTotal} tin nhắn chưa đọc`);
        });
        if (launcher) {
            launcher.setAttribute('aria-label', unreadTotal > 0 ? `${unreadTotal} tin nhắn chưa đọc. Mở khung tin nhắn` : 'Mở khung tin nhắn');
            launcher.title = unreadTotal > 0 ? `${unreadTotal} tin nhắn chưa đọc` : 'Tin nhắn';
        }
        count.textContent = unreadTotal > 99 ? '99+' : String(unreadTotal);
        count.hidden = unreadTotal === 0;
        count.setAttribute('aria-label', `${unreadTotal} tin nhắn chưa đọc`);
        list.replaceChildren();
        if (!visibleConversations.length) {
            const hint = document.createElement('p');
            hint.className = 'chat-empty-list';
            hint.textContent = query ? 'Không tìm thấy cuộc trò chuyện phù hợp.' : 'Chưa có tin nhắn.';
            list.append(hint);
            return;
        }
        visibleConversations.forEach((conversation) => {
            const button = document.createElement('button');
            button.type = 'button';
            const unreadCount = Number(conversation.unread_count || 0);
            button.className = `chat-conversation${current?.id === conversation.id ? ' active' : ''}${unreadCount > 0 ? ' unread' : ''}`;
            const face = document.createElement('span');
            face.className = `chat-avatar${conversation.type === 'assistant' ? ' assistant' : ''}`;
            renderConversationAvatar(face, conversation);
            const copy = document.createElement('span');
            copy.className = 'chat-conversation-copy';
            const name = document.createElement('strong');
            name.textContent = conversationName(conversation);
            const preview = document.createElement('small');
            const lastMessage = conversation.last_message?.body || conversation.ticket?.title || 'Bắt đầu trò chuyện';
            preview.textContent = conversation.type === 'support' ? `Nhóm hỗ trợ · ${lastMessage}` : lastMessage;
            copy.append(name, preview);
            button.append(face, copy);
            if (unreadCount > 0) {
                const unread = document.createElement('span');
                unread.className = 'chat-unread-count';
                unread.textContent = unreadCount > 99 ? '99+' : String(unreadCount);
                unread.setAttribute('aria-label', `${unreadCount} tin nhắn chưa đọc`);
                button.append(unread);
            }
            button.addEventListener('click', () => openConversation(conversation));
            const remove = document.createElement('button');
            remove.type = 'button'; remove.className = 'chat-conversation-remove'; remove.textContent = '×';
            remove.setAttribute('aria-label', `Xóa cuộc trò chuyện ${conversationName(conversation)} khỏi danh sách`);
            remove.title = 'Xóa khỏi danh sách của bạn';
            remove.addEventListener('click', () => removeConversation(conversation, remove));
            list.append(button, remove);
        });
    };

    const renderMessage = (message) => {
        const day = messageDateInfo(message.created_at);
        if (messages.querySelector(`[data-message-id="${message.id}"]`)) return;
        const showDateDivider = day && (
            day.key !== lastMessageDay
            || (lastMessageAt && day.date.getTime() - lastMessageAt.getTime() >= 300000)
        );
        const item = document.createElement('article');
        const isMine = message.sender_type === 'user' && Number(message.user_id) === currentUserId;
        const senderRole = message.sender?.role || (message.sender_type === 'assistant' ? 'assistant' : '');
        item.className = `chat-message${message.sender_type === 'assistant' ? ' assistant' : ''}${message.sender_type === 'system' ? ' system' : ''}${isMine ? ' mine' : ''}${senderRole ? ` sender-${senderRole}` : ''}`;
        item.dataset.messageId = message.id;
        if (message.sender_type !== 'system') {
            const author = document.createElement('span');
            author.className = 'chat-message-author';
            if (message.sender_type === 'assistant') author.textContent = 'Trợ lý Helpdesk';
            else if (isMine) author.textContent = 'Bạn';
            else {
                const senderName = message.sender?.name || 'Người gửi';
                author.textContent = `${senderName} · ${roleLabel(senderRole)}`;
            }
            item.append(author);
        }
        item.append(document.createTextNode(message.body || ''));
        const metadata = message.metadata || {};
        item.classList.toggle('unavailable', Boolean(metadata.unavailable));
        if (metadata.image_url) {
            const imageButton = document.createElement('button');
            imageButton.type = 'button';
            imageButton.className = 'chat-image-button';
            imageButton.setAttribute('aria-label', 'Mở ảnh đính kèm');
            const image = document.createElement('img');
            image.className = 'chat-message-image';
            image.src = metadata.image_url;
            image.alt = 'Ảnh đính kèm trong tin nhắn';
            image.loading = 'lazy';
            imageButton.append(image);
            item.append(imageButton);
        }
        if (current.type === 'assistant') {
            const kb = metadata.knowledge;
            if (kb?.room_id && current.status === 'ACTIVE' && currentUserRole !== 'admin') {
                const source = document.createElement('a');
                const context = new URLSearchParams({room_id: kb.room_id});
                if (kb.guide_id && kb.equipment_id) {
                    context.set('equipment_id', kb.equipment_id);
                    context.set('guide', kb.guide_id);
                }
                source.className = 'chat-ticket-link';
                source.href = appRoot + (currentUserRole === 'staff' ? '/staff' : '/customer') + '/knowledge?' + context;
                source.textContent = kb.guide_id ? 'Mở hướng dẫn đã duyệt #' + kb.guide_id : 'Xem kho tri thức tại phòng';
                item.append(source);
            }
            messages.querySelector('.chat-ticket-draft-link')?.remove();
            if ((metadata.ticket_draft || metadata.offer_draft || metadata.unavailable) && canReport && current.status === 'ACTIVE') {
                const link = document.createElement('button');
                link.type = 'button';
                link.className = 'chat-ticket-draft-link';
                link.textContent = metadata.unavailable ? 'Mở phiếu nháp' : 'Kiểm tra phiếu nháp';
                link.onclick = () => sessionAction('report');
                item.append(link);
            }
        }
        if (metadata.ticket_id) {
            const ticketLink = document.createElement('a');
            ticketLink.className = 'chat-ticket-link';
            const ticketPage = currentUserRole === 'admin'
                ? '/admin/pages/ticket-detail'
                : currentUserRole === 'staff'
                    ? '/staff/ticket-detail'
                    : '/customer/ticket-detail';
            ticketLink.href = `${appRoot}${ticketPage}?ticket=${encodeURIComponent(metadata.ticket_id)}`;
            ticketLink.textContent = `Mở phiếu ${metadata.ticket_number || metadata.ticket_id}`;
            item.append(ticketLink);
        }
        if (message.sender_type !== 'system' && message.created_at) {
            const time = document.createElement('time');
            const date = new Date(message.created_at);
            time.textContent = Number.isNaN(date.getTime()) ? '' : messageTime(date);
            if (metadata.source === 'voice') time.textContent = 'Thoại · ' + time.textContent;
            item.append(time);
        }
        if (day) {
            item.dataset.messageDay = day.key;
            if (showDateDivider) {
                const divider = document.createElement('div');
                divider.className = 'chat-date-separator';
                const label = document.createElement('span');
                label.textContent = day.label;
                divider.append(label);
                messages.append(divider);
            }
            lastMessageDay = day.key;
            lastMessageAt = day.date;
        }
        messages.append(item);
        lastId = Math.max(lastId, Number(message.id || 0));
    };

    const refreshMessages = async (initial = false, voiceSignal = null, includeLocation = false) => {
        if (!current) return;
        const conversationId = current.id;
        let cursor = initial ? 0 : lastId;
        do {
            const params = new URLSearchParams();
            if (cursor) params.set('after_id', cursor);
            if (voiceSignal || includeLocation) params.set('include_location', '1');
            const query = params.toString() ? '?' + params : '';
            let payload;
            try {
                payload = await request(`/conversations/${conversationId}/messages${query}`, { signal: voiceSignal });
            } catch (error) {
                if (current?.id === conversationId && current.type === 'assistant' && [403,404].includes(error.status)) {
                    return showHistory(voiceSignal !== null);
                }
                throw error;
            }
            if (current?.id !== conversationId) return;
            if (payload.session) {
                if (current.status === 'ACTIVE' && payload.session.status !== 'ACTIVE') {
                    return showHistory(voiceSignal !== null);
                }
                Object.assign(current, payload.session);
                if (!payload.data?.length || payload.data.at(-1).id >= lastId) applyLocation(payload);
                renderConversationHeader();
                if (initial) renderSession();
            }
            const rows = payload.data || [];
            const follow = messages.scrollHeight - messages.clientHeight - messages.scrollTop < 56;
            rows.forEach(renderMessage);
            if (initial || (rows.length && (current.type !== 'assistant' || follow || voiceSignal))) {
                messages.scrollTop = messages.scrollHeight;
            }
            if (current.type !== 'assistant' || rows.length < 100 || rows.at(-1).id <= cursor) break;
            cursor = rows.at(-1).id;
        } while (true);
    };

    const openConversation = async (conversation, fromVoice = false) => {
        if (!fromVoice) voice?.leave();
        aiHistory.hide();
        input.value = '';
        clearImagePreview();
        retryMessage = null;
        current = conversation;
        renderSession();
        lastId = 0;
        lastMessageDay = null;
        lastMessageAt = null;
        progress.hidden = true;
        progress.textContent = '';
        messages.replaceChildren();
        empty.hidden = true;
        active.hidden = false;
        frame.classList.add('thread-open');
        renderConversationHeader();
        renderConversations();
        showNotice('');
        if (pollTimer) window.clearInterval(pollTimer);
        try {
            await refreshMessages(true);
            if (current?.id !== conversation.id) return;
            if (current.type === 'assistant' && current.status !== 'ACTIVE') return;
            pollTimer = window.setInterval(() => {
                if (current?.type === 'assistant' && (voice?.active() || voice?.pending())) return;
                refreshMessages().catch(() => {});
            }, 2000);
            await refreshConversations().catch(() => {});
        } catch (error) {
            showNotice(error.message);
        }
    };

    const notifyNewMessages = (rows) => {
        const previousId = latestInboxMessageId;
        const newMessages = [];
        let newestId = previousId ?? 0;

        for (const conversation of rows) {
            if (conversation.type === 'assistant') continue;
            const message = conversation.last_message;
            const messageId = Number(message?.id || 0);
            newestId = Math.max(newestId, messageId);
            const reading = (!widget || !widget.hidden) && current?.id === conversation.id
                && frame.classList.contains('thread-open');
            if (previousId !== null && messageId > previousId && !reading && Number(conversation.unread_count) > 0
                && message.sender_type === 'user' && Number(message.user_id) !== currentUserId) {
                newMessages.push({
                    id: messageId,
                    title: `Tin nhắn từ ${message.sender?.name || conversationName(conversation)}`,
                    body: (message.body || '').slice(0, 200),
                    payload: { type: 'chat', conversation_id: conversation.id },
                });
            }
        }

        latestInboxMessageId = newestId;
        newMessages.sort((a, b) => a.id - b.id).forEach((item) => {
            window.dispatchEvent(new CustomEvent('helpdesk:chat-message', { detail: item }));
        });
    };

    const refreshConversations = async () => {
        if (document.querySelector('.chat-remove-dialog[open]')) return;
        const revision = conversationRevision;
        let payload;
        try {
            payload = await request('/conversations');
        } catch (error) {
            if (revision === conversationRevision && !conversations.some((row) => row.type !== 'assistant')) {
                const hint = document.createElement('p');
                hint.className = 'chat-empty-list';
                hint.textContent = 'Không tải được cuộc trò chuyện. Bấm nút tải lại để thử lại.';
                list.replaceChildren(hint);
            }
            throw error;
        }
        if (revision !== conversationRevision || document.querySelector('.chat-remove-dialog[open]')) return;
        conversations = payload.data || [];
        notifyNewMessages(conversations);
        if (current) {
            current = conversations.find((item) => item.id === current.id) || current;
            renderConversationHeader();
        }
        renderConversations();
    };

    const openWidget = async () => {
        if (!widget) return;
        voice?.leave();
        aiHistory.hide();
        widget.hidden = false;
        frame.classList.remove('thread-open');
        if (pollTimer) window.clearInterval(pollTimer);
        pollTimer = null;
        frame.setAttribute('aria-busy', 'true');
        try {
            await refreshConversations();
            if (conversationPollTimer) window.clearInterval(conversationPollTimer);
            conversationPollTimer = window.setInterval(() => {
                if (!widget?.hidden && !document.hidden) refreshConversations().catch(() => {});
            }, 2500);
            showNotice('');
        } catch (error) {
            showNotice(error.message);
        } finally {
            frame.removeAttribute('aria-busy');
        }
    };

    const closeWidget = () => {
        voice?.leave();
        if (widget) widget.hidden = true;
        if (pollTimer) window.clearInterval(pollTimer);
        pollTimer = null;
        if (conversationPollTimer) window.clearInterval(conversationPollTimer);
        conversationPollTimer = null;
    };

    const renderContacts = (rows) => {
        contacts.replaceChildren();
        if (!rows.length) {
            const none = document.createElement('div');
            none.className = 'chat-empty-list';
            none.textContent = 'Không tìm thấy tài khoản phù hợp.';
            contacts.append(none);
        }
        rows.forEach((person) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'chat-contact';
            const face = document.createElement('span');
            face.className = 'chat-avatar';
            renderAvatar(face, person, (person.name || '?').slice(0, 1).toUpperCase());
            const copy = document.createElement('span');
            copy.className = 'chat-contact-copy';
            const name = document.createElement('strong');
            name.textContent = person.name || 'Người dùng';
            const detail = document.createElement('small');
            detail.textContent = [person.email, person.phone].filter(Boolean).join(' · ');
            copy.append(name, detail);
            const role = document.createElement('span');
            role.className = 'chat-role';
            role.textContent = roleLabel(person.role);
            button.append(face, copy, role);
            button.addEventListener('click', async () => {
                try {
                    const payload = await request('/conversations', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ user_id: person.id }),
                    });
                    await refreshConversations();
                    await openConversation(payload.data);
                    search.value = '';
                    contacts.hidden = true;
                } catch (error) { showNotice(error.message); }
            });
            contacts.append(button);
        });
        contacts.hidden = false;
    };

    search?.addEventListener('input', () => {
        if (!config.canSearchContacts) {
            contacts?.replaceChildren();
            if (contacts) contacts.hidden = true;
            renderConversations();
            return;
        }
        window.clearTimeout(searchTimer);
        const value = search.value.trim();
        if (value.length < 2) { contacts.hidden = true; return; }
        searchTimer = window.setTimeout(async () => {
            try {
                const payload = await request(`/contacts?q=${encodeURIComponent(value)}`);
                renderContacts(payload.data || []);
            } catch (error) { showNotice(error.message); }
        }, 300);
    });

    const canReport = ['student', 'teacher', 'staff'].includes(currentUserRole);
    const openReport = url => {
        if (config.mobileVoice) window.location.assign(url);
        else window.open(url, '_blank', 'noopener');
    };
    const ticketUrl = id => appRoot + ({
        admin: '/admin/pages/ticket-detail', staff: '/staff/ticket-detail',
    }[currentUserRole] || '/customer/ticket-detail') + '?ticket=' + encodeURIComponent(id);
    const aiHistory = window.createAiHistory({
        request, ticketUrl, open: chat => openConversation(chat),
        back() {
            aiHistory.hide();
            empty.hidden = false;
            frame.classList.remove('thread-open');
            document.getElementById('chat-ai').focus();
        },
    });
    async function showHistory(afterVoiceSync = false, result = '') {
        voice?.leave();
        clearInterval(pollTimer);
        current = null;
        messages.replaceChildren();
        active.hidden = empty.hidden = true;
        frame.classList.add('thread-open');
        showNotice('');
        const feedback = document.getElementById('ai-knowledge-result');
        feedback.textContent = result;
        feedback.hidden = !result;
        // A final Voice refresh already runs inside pending().
        if (!afterVoiceSync) await voice?.pending();
        if (!current && frame.classList.contains('thread-open')) aiHistory.show();
    }
    async function newChat(focusComposer = true) {
        if (startingAssistantConversation) return;
        startingAssistantConversation = true;
        voice?.leave();
        try {
            await voice?.pending();
            const payload = await request('/assistant', { method: 'POST' });
            await openConversation(payload.data);
            if (focusComposer) input.focus();
            return payload.data.id;
        } catch (error) {
            if (!document.getElementById('ai-history').hidden) document.getElementById('ai-hint').textContent = error.message;
            else showNotice(error.message);
        } finally {
            startingAssistantConversation = false;
            voice?.header();
        }
    }
    document.querySelector('[data-kb-chat]')?.addEventListener('click', async event => {
        const {kbChat, kbPlace} = event.currentTarget.dataset;
        const field = event.currentTarget.closest('.kb-assist')?.querySelector('input[name=q]');
        const symptom = field?.value.trim();
        const text = symptom && symptom !== field.defaultValue.trim() ? [kbPlace, symptom].filter(Boolean).join('. ') : kbChat;
        await openWidget();
        const id = await newChat();
        if (!id || current?.id !== id) return;
        input.value = text ? text + '. Nhờ trợ lý hướng dẫn bước tiếp theo.' : '';
        input.dispatchEvent(new Event('input', {bubbles:true}));
        input.focus();
    });

    function confirmSolution({data:kb, message}, fromHistory) {
        const dialog = document.createElement('dialog');
        dialog.className = 'kb-solution-dialog';
        dialog.setAttribute('aria-labelledby', 'kb-step-heading');
        const form = document.createElement('form');
        form.method = 'dialog';
        const heading = document.createElement('strong');
        heading.id = 'kb-step-heading';
        heading.textContent = kb ? 'Bước nào đã giúp bạn khắc phục?' : 'Chưa thể gửi vào Kho tri thức';
        const hint = document.createElement('p');
        hint.textContent = message;
        form.append(heading, hint);
        const device = document.createElement('select');
        const categoryOnly = kb && !kb.devices.length;
        const actions = [];
        if (kb) {
            const mixed = !categoryOnly && kb.categories?.length;
            hint.textContent = kb.room_label + (categoryOnly
                ? ' · Phòng chưa có thiết bị phù hợp. Chọn loại thiết bị và một bước để gửi vào mục Cần bổ sung.'
                : mixed ? ' · Chọn đúng máy. Nếu phòng chưa đăng ký loại máy đó, chọn loại ở cuối danh sách để gửi vào mục Cần bổ sung.'
                : ' · Chỉ bước bạn chọn cùng thông tin phòng và thiết bị được gửi cho người duyệt.');
            device.setAttribute('data-native-select', '');
            const label = categoryOnly ? 'loại thiết bị' : mixed ? 'thiết bị hoặc loại chưa đăng ký' : 'thiết bị';
            device.setAttribute('aria-label', 'Chọn ' + label);
            device.required = true;
            device.add(new Option('Chọn ' + label, ''));
            kb.devices.forEach(item => device.add(new Option(item.name + ' · #' + item.id, item.id)));
            if (kb.categories?.length) {
                const group = document.createElement('optgroup');
                group.label = 'Loại chưa đăng ký trong phòng';
                kb.categories.forEach(item => group.append(new Option(item.name, categoryOnly ? item.id : 'category-' + item.id)));
                device.append(group);
            }
            const list = document.createElement('div');
            list.className = 'kb-steps';
            kb.steps.forEach(({text}, i) => {
                const label = document.createElement('label');
                const radio = document.createElement('input');
                radio.type = 'radio';
                radio.name = 'step';
                radio.value = i;
                radio.required = true;
                label.append(radio, document.createTextNode(text));
                list.append(label);
            });
            // The shared validation script may have set an error on every radio in the group.
            list.addEventListener('change', () => list.querySelectorAll('input').forEach(r => r.setCustomValidity('')));
            form.append(device, list);
            actions.push(['ok', 'Xác nhận và gửi vào Kho tri thức']);
        }
        if (!fromHistory) actions.push(['skip', 'Chỉ đóng phiên']);
        actions.push(['cancel', 'Quay lại']);
        for (const [value, label] of actions) {
            const button = document.createElement('button');
            button.value = value;
            button.formNoValidate = value !== 'ok';
            button.textContent = label;
            form.append(button);
        }
        dialog.append(form);
        document.body.append(dialog);
        return new Promise(resolve => {
            dialog.addEventListener('close', () => {
                const value = dialog.returnValue;
                dialog.remove();
                if (value !== 'ok') return resolve(value === 'skip' ? {} : null);
                const step = kb.steps[form.elements.step.value];
                const category = categoryOnly || device.value.startsWith('category-');
                resolve({knowledge_message:step.message_id, knowledge_line:String(step.line),
                    [category ? 'knowledge_category' : 'knowledge_device']:device.value.replace(/^category-/, '')});
            }, {once:true});
            dialog.showModal();
        });
    }

    function showSubmitted(chat, message) {
        chat.knowledge_submitted = true;
        renderSession();
        document.getElementById('ai-closed').textContent = message;
    }

    async function sessionAction(action) {
        if (resolving) return;
        if (sendingMessage || startingAssistantConversation) return showNotice('Hãy chờ gửi xong tin nhắn.');
        if (action === 'new') return newChat();
        const chat = current;
        const fromHistory = action === 'knowledge';
        if (chat?.status !== (fromHistory ? 'RESOLVED' : 'ACTIVE')) return;
        if (action === 'RESOLVED' && voice?.pending()) {
            await voice.pending();
            if (current !== chat || resolving) return;
        }
        if (voice?.active() || voice?.pending()) return showNotice('Hãy chờ lưu xong cuộc gọi.');
        if (action === 'CANCELLED' && !confirm('Hủy phiên hỗ trợ này? Bạn vẫn có thể xem lại.')) return;
        if (action === 'report') {
            if (!lastId) return showNotice('Hãy mô tả sự cố trước khi tạo phiếu.');
            const params = new URLSearchParams({ ai_conversation_id: chat.id });
            openReport(appRoot + '/customer/portal#' + params);
            return;
        }
        const followup = action === 'continue' || action === 'confirm-room';
        if (action === 'confirm-room' && !chat.confirm_room) return;
        voice?.leave();
        try {
            if (chat.id !== current?.id) return;
            if (followup) {
                sendingMessage = true;
                if (action === 'confirm-room') {
                    await postMessage('Xác nhận phòng ' + chat.confirm_room.code + '.', null, chat.confirm_room.label);
                } else {
                    await postMessage('Vẫn gặp sự cố. Hãy hướng dẫn bước tiếp theo.');
                }
                return;
            }
            resolving = true;
            showNotice('');
            const base = '/conversations/' + chat.id;
            let extra = {};
            if (action === 'RESOLVED' || fromHistory) {
                const choices = await request(base + '/knowledge');
                if (current !== chat) return;
                if (choices.submitted) return showSubmitted(chat, choices.message);
                if (choices.submitted !== false || (!choices.data && !choices.message)) {
                    throw new Error('Chưa tải được các bước. Hãy thử lại.');
                }
                extra = await confirmSolution(choices, fromHistory);
                if (!extra || current !== chat) return;
            }
            const result = await request(base + (fromHistory ? '/knowledge' : '/close'), {
                method:'POST', headers:{'Content-Type':'application/json'},
                body:JSON.stringify(fromHistory ? extra : {status:action, ...extra}),
            });
            if (current !== chat) return;
            if (extra.knowledge_message && result.submitted !== true) {
                throw new Error('Chưa xác nhận được việc gửi vào Kho tri thức. Hãy kiểm tra lại lịch sử.');
            }
            if (fromHistory) return showSubmitted(chat, result.message);
            await showHistory(false, action === 'RESOLVED' ? result.message : '');
        } catch (error) {
            if (chat.id !== current?.id) return;
            showNotice(error.message);
            if (action === 'confirm-room' && error.status === 409) {
                await refreshMessages(false, null, true).catch(() => {});
            }
        } finally {
            if (followup) sendingMessage = false;
            else resolving = false;
        }
    }
    document.getElementById('chat-ai').onclick = () => showHistory();
    document.getElementById('ai-new').onclick = newChat;
    document.querySelectorAll('[data-ai]').forEach(button => {
        button.onclick = () => sessionAction(button.dataset.ai);
    });
    document.getElementById('chat-support')?.addEventListener('click', async () => {
        try {
            const payload = await request('/support', { method: 'POST' });
            await refreshConversations();
            await openConversation(payload.data);
        } catch (error) { showNotice(error.message); }
    });
    document.getElementById('chat-refresh').addEventListener('click', () => refreshConversations().catch((error) => showNotice(error.message)));
    document.getElementById('chat-mobile-back')?.addEventListener('click', () => {
        if (current?.type === 'assistant') return showHistory();
        voice?.leave();
        frame.classList.remove('thread-open');
    });
    document.getElementById('chat-empty-browse')?.addEventListener('click', () => frame.classList.remove('thread-open'));
    document.querySelectorAll('[data-open-chat-widget]').forEach((button) => {
        button.addEventListener('click', (event) => {
            event.preventDefault();
            openWidget();
        });
    });
    document.querySelector('[data-close-chat-widget]')?.addEventListener('click', closeWidget);
    document.addEventListener('keydown', (event) => {
        if (document.querySelector('.chat-image-viewer[open], .chat-remove-dialog[open], .kb-solution-dialog[open]')) return;
        if (event.key === 'Escape' && widget && !widget.hidden) closeWidget();
    });

    const messageKey = () => {
        if (crypto.randomUUID) return crypto.randomUUID();
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 15) | 64;
        bytes[8] = (bytes[8] & 63) | 128;
        return Array.from(bytes, (b, i) => ([4, 6, 8, 10].includes(i) ? '-' : '') +
            b.toString(16).padStart(2, '0')).join('');
    };

    const postMessage = async (body, image = null, confirm_label = undefined) => {
        const conversationId = current.id;
        if (current.type === 'assistant' && voice?.pending()) await voice.pending();
        if (current?.id !== conversationId) return;
        let client_id;
        if (current.type === 'assistant') {
            const signature = JSON.stringify([conversationId, body, image?.name, image?.size, image?.lastModified, confirm_label]);
            if (retryMessage?.signature !== signature) retryMessage = { signature, id: messageKey() };
            client_id = retryMessage.id;
        }
        let options;
        if (image) {
            const form = new FormData();
            form.append('body', body);
            form.append('image', image);
            if (client_id) form.append('client_id', client_id);
            options = { method: 'POST', body: form };
        } else {
            options = { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ body, client_id, confirm_label }) };
        }
        const controller = new AbortController();
        const timeout = client_id ? setTimeout(() => controller.abort(), 45000) : null;
        const slow = client_id ? setTimeout(() => showProgress(conversationId, 'Phản hồi lâu hơn dự kiến…'), 6500) : null;
        if (client_id) showProgress(conversationId, 'Đang chờ trợ lý trả lời…');
        try {
            const payload = await request(`/conversations/${conversationId}/messages`, { ...options, signal: controller.signal });
            if (current?.id !== conversationId) return;
            if (!payload.data?.id) throw new Error('Chưa xác nhận được tin nhắn. Vui lòng thử gửi lại.');
            retryMessage = null;
            if ('location_label' in payload && !payload.superseded && (payload.assistant?.id || payload.data.id) >= lastId) {
                applyLocation(payload);
                renderConversationHeader();
            }
            renderMessage(payload.data);
            if (payload.assistant) renderMessage(payload.assistant);
            messages.scrollTop = messages.scrollHeight;
            if (payload.superseded) {
                showNotice('Phiên đã có lượt trao đổi mới hơn. Đang cập nhật lịch sử.');
                await refreshMessages().catch(() => showNotice('Chưa cập nhật được lịch sử. Hãy mở lại cuộc trò chuyện.'));
            }
            if (!client_id) await refreshConversations().catch(() => {});
        } catch (error) {
            if (controller.signal.aborted) throw new Error('Chờ quá lâu. Bạn có thể gửi lại cùng nội dung để kiểm tra tin đã lưu.');
            throw error;
        } finally {
            clearTimeout(timeout);
            clearTimeout(slow);
            if (client_id) showProgress(conversationId, '');
        }
    };

    emptyComposer?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (startingAssistantConversation || sendingMessage || voice?.active()) return;
        const body = emptyInput.value.trim();
        if (!body) { showNotice('Vui lòng nhập nội dung tin nhắn.'); return; }
        startingAssistantConversation = true;
        emptySend.disabled = true;
        const emptySendLabel = emptySend.querySelector('span');
        if (emptySendLabel) emptySendLabel.textContent = 'Đang gửi…';
        showNotice('');
        try {
            const payload = await request('/assistant', { method: 'POST' });
            await openConversation(payload.data);
            if (current?.id !== payload.data.id) return;
            if (emptyInput.value.trim() === body) emptyInput.value = '';
            if (!input.value) input.value = body;
            await postMessage(body);
            if (current?.id !== payload.data.id) return;
            if (input.value.trim() === body) input.value = '';
            input.focus();
        } catch (error) {
            showNotice(error.message);
        } finally {
            startingAssistantConversation = false;
            voice?.header();
            emptySend.disabled = false;
            if (emptySendLabel) emptySendLabel.textContent = 'Gửi';
        }
    });

    composer.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (sendingMessage || startingAssistantConversation || resolving || voice?.active()) return;
        const target = current?.id;
        const body = input.value.trim();
        const image = imageInput?.files?.[0] || null;
        if (!body && !image) { showNotice('Nhập tin nhắn hoặc chọn ảnh trước khi gửi.'); return; }
        if (!current) return;
        sendingMessage = true;
        send.disabled = true;
        if (imageInput) imageInput.disabled = true;
        if (imageRemove) imageRemove.disabled = true;
        const sendLabel = send.querySelector('span');
        if (sendLabel) sendLabel.textContent = 'Đang gửi…';
        showNotice('');
        try {
            await postMessage(body, image);
            if (current?.id !== target) return;
            if (input.value.trim() === body) input.value = '';
            clearImagePreview();
        } catch (error) {
            if (current?.id === target) showNotice(error.message);
        } finally {
            sendingMessage = false;
            send.disabled = false;
            if (imageInput) imageInput.disabled = false;
            if (imageRemove) imageRemove.disabled = false;
            if (sendLabel) sendLabel.textContent = 'Gửi';
            if (current?.id === target && !active.hidden) input.focus();
        }
    });

    imageInput?.addEventListener('change', () => {
        const image = imageInput.files?.[0];
        if (image && image.size > 5 * 1024 * 1024) {
            clearImagePreview();
            showNotice('Ảnh phải nhỏ hơn 5 MB.');
            return;
        }
        showNotice('');
        if (image) showImagePreview(image);
        else clearImagePreview();
    });
    imageRemove?.addEventListener('click', clearImagePreview);

    const sendOnEnter = (textarea, form) => textarea?.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || event.shiftKey || event.isComposing) return;
        event.preventDefault();
        form.requestSubmit();
    });
    sendOnEnter(emptyInput, emptyComposer);
    sendOnEnter(input, composer);

    const mobileText = (enabled) => {
        if (config.mobileVoice) document.body.dataset.voiceMode = enabled ? 'text' : 'ready';
    };
    mobileText(false);

    const voiceReady = import(voiceModule.href).then(({ mountVoice }) => {
        voice = mountVoice({
            request, root: appRoot, notice: showNotice, progress: showProgress, canReport,
            startSlot: document.getElementById('voice-start-slot'),
            busy: () => sendingMessage || startingAssistantConversation || resolving,
            starting: () => startingAssistantConversation,
            sessionAction, openReport,
            isAssistant: () => current?.type === 'assistant' && current.status === 'ACTIVE',
            prepare(fromEmpty) {
                mobileText(false);
                if (fromEmpty) {
                    active.classList.add('ai-thread');
                    empty.hidden = true;
                    active.hidden = false;
                    frame.classList.add('thread-open');
                    title.textContent = 'Trợ lý Helpdesk';
                }
                subtitle.textContent = 'Cuộc gọi thoại với AI';
            },
            currentId: () => current?.id,
            async conversation(fromEmpty, valid, signal) {
                if (fromEmpty) {
                    const payload = await request('/assistant', { method: 'POST', signal });
                    if (!valid()) return;
                    openConversation(payload.data, true);
                    input.value = emptyInput.value;
                    emptyInput.value = '';
                }
                return current.id;
            },
            restore(mode) {
                mobileText(mode === 'text');
                if (current) {
                    renderConversationHeader();
                    requestAnimationFrame(() => { messages.scrollTop = messages.scrollHeight; });
                }
                else {
                    active.hidden = true;
                    empty.hidden = false;
                }
            },
            async refresh(id) {
                if (current?.id !== id) return;
                const controller = new AbortController();
                const timeout = setTimeout(() => controller.abort(), 4500);
                try { await refreshMessages(false, controller.signal); }
                finally { clearTimeout(timeout); }
            },
            showText: () => mobileText(true),
            close: () => {
                if (config.mobileVoice) return;
                if (widget) closeWidget();
                else frame.classList.remove('thread-open');
            },
        });
    }).catch(() => showNotice('Không tải được chức năng gọi. Bạn vẫn có thể nhắn tin.'));

    const queryParams = new URLSearchParams(window.location.search);
    const requestedConversationId = queryParams.get('conversation_id');
    if (config.mobileVoice) {
        const assistantId = config.voiceConversationId;
        const startCall = queryParams.get('start_call') === '1';
        if (startCall) {
            const cleanUrl = new URL(window.location.href);
            cleanUrl.searchParams.delete('start_call');
            window.history.replaceState({}, '', cleanUrl);
        }
        const openAssistant = assistantId
            ? request('/conversations/' + encodeURIComponent(assistantId) + '/messages')
                .then(({ session }) => openConversation(session))
            : newChat(false);
        Promise.all([openAssistant, voiceReady]).then(() => {
            if (startCall && current?.status === 'ACTIVE') voice?.start();
            else if (current?.status !== 'ACTIVE' && current) mobileText(true);
        }).catch(error => showNotice(error.message));
    } else if (requestedConversationId) {
        const nextUrl = new URL(window.location.href);
        nextUrl.searchParams.delete('conversation_id');
        nextUrl.searchParams.delete('open_chat');
        window.history.replaceState({}, '', nextUrl);
        (widget ? openWidget() : refreshConversations()).then(() => {
            const conversation = conversations.find((item) => String(item.id) === requestedConversationId);
            if (conversation) return openConversation(conversation);
            showNotice('Không tìm thấy cuộc trò chuyện được thông báo.');
        }).catch((error) => showNotice(error.message));
    } else if (['1', 'history'].includes(queryParams.get('open_chat'))) {
        openWidget().then(() => {
            if (queryParams.get('open_chat') === 'history') showHistory();
        });
        const url = new URL(window.location.href);
        url.searchParams.delete('open_chat');
        window.history.replaceState({}, '', url);
    } else {
        refreshConversations().catch((error) => showNotice(error.message));
    }
    launcherPollTimer = window.setInterval(() => {
        if (widget?.hidden && !document.hidden) refreshConversations().catch(() => {});
    }, 15000);
})();
