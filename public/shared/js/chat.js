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
    let lastMessageDay = null;
    let lastMessageAt = null;
    let pollTimer = null;
    let conversationPollTimer = null;
    let launcherPollTimer = null;
    let searchTimer = null;
    let conversationRevision = 0;
    let latestInboxMessageId = null;
    let lastUserMessageBody = '';
    let imagePreviewUrl = null;
    let sendingMessage = false;
    let startingAssistantConversation = false;
    let voice;
    const voiceModule = new URL('./voice/index.js', document.currentScript?.src || location.href);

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
            throw new Error(message);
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

    const renderConversationHeader = () => {
        const isSupport = current.type === 'support';
        const participants = current.participants || [];
        const roles = participants.map((person) => roleLabel(person.role));
        const details = current.type === 'direct' ? ['Tin nhắn riêng', ...roles] : roles;
        title.textContent = conversationName(current);
        renderConversationAvatar(avatar, current);
        subtitle.textContent = current.type === 'assistant'
            ? 'Hỏi về quy trình và cách sử dụng Helpdesk'
            : isSupport
                ? `Nhóm hỗ trợ · ${participants.length + 1} thành viên`
                : details.join(' · ');
        input.placeholder = isSupport ? 'Nhắn cho nhóm hỗ trợ…' : 'Nhập tin nhắn...';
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
        if (message.sender_type === 'user' && Number(message.user_id) === currentUserId) {
            lastUserMessageBody = message.body || '';
        }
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
        const fallbackReply = message.sender_type === 'assistant'
            && /chưa được cấu hình|chưa phản hồi|hết ngân sách|chưa có credit/i.test(message.body || '');
        const draft = metadata.ticket_draft || (fallbackReply && ['student', 'teacher', 'staff'].includes(currentUserRole)
            ? {
                title: 'Yêu cầu hỗ trợ từ Trợ lý Helpdesk',
                description: lastUserMessageBody || 'Người dùng gửi ảnh cần nhân viên Helpdesk kiểm tra.',
                category_id: null,
            }
            : null);
        if (draft && ['student', 'teacher', 'staff'].includes(currentUserRole)) {
            const draftLink = document.createElement('a');
            const params = new URLSearchParams({
                ai_title: draft.title || '',
                ai_description: draft.description || '',
                ai_category_id: draft.category_id || '',
            });
            if (draft.room_code) params.set('room_code', draft.room_code);
            draftLink.className = 'chat-ticket-draft-link';
            draftLink.href = `${appRoot}/customer/portal?${params.toString()}`;
            draftLink.textContent = 'Tạo phiếu nhanh · điền sẵn nội dung';
            draftLink.target = '_blank';
            draftLink.rel = 'noopener';
            item.append(draftLink);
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

    const refreshMessages = async (initial = false) => {
        if (!current) return;
        const conversationId = current.id;
        let cursor = initial ? 0 : lastId;
        do {
            const query = cursor ? `?after_id=${cursor}` : '';
            const payload = await request(`/conversations/${conversationId}/messages${query}`);
            if (current?.id !== conversationId) return;
            const rows = payload.data || [];
            rows.forEach(renderMessage);
            if (initial || rows.length) messages.scrollTop = messages.scrollHeight;
            if (current.type !== 'assistant' || rows.length < 100 || rows.at(-1).id <= cursor) break;
            cursor = rows.at(-1).id;
        } while (true);
    };

    const openConversation = async (conversation, fromVoice = false) => {
        if (!fromVoice) voice?.leave();
        current = conversation;
        lastId = 0;
        lastMessageDay = null;
        lastMessageAt = null;
        lastUserMessageBody = '';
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
            pollTimer = window.setInterval(() => refreshMessages().catch(() => {}), 2000);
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
        renderConversations();
        if (current) {
            current = conversations.find((item) => item.id === current.id) || current;
            renderConversationHeader();
            renderConversations();
        }
    };

    const openWidget = async () => {
        if (!widget) return;
        voice?.leave();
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

    document.getElementById('chat-ai').addEventListener('click', async () => {
        try {
            const payload = await request('/assistant', { method: 'POST' });
            await refreshConversations();
            await openConversation(payload.data);
        } catch (error) { showNotice(error.message); }
    });
    document.getElementById('chat-support')?.addEventListener('click', async () => {
        try {
            const payload = await request('/support', { method: 'POST' });
            await refreshConversations();
            await openConversation(payload.data);
        } catch (error) { showNotice(error.message); }
    });
    document.getElementById('chat-refresh').addEventListener('click', () => refreshConversations().catch((error) => showNotice(error.message)));
    document.getElementById('chat-mobile-back').addEventListener('click', () => {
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
        if (document.querySelector('.chat-image-viewer[open], .chat-remove-dialog[open]')) return;
        if (event.key === 'Escape' && widget && !widget.hidden) closeWidget();
    });

    const postMessage = async (body, image = null) => {
        const conversationId = current.id;
        if (current.type === 'assistant' && voice?.pending()) await voice.pending();
        let options;
        if (image) {
            const form = new FormData();
            form.append('body', body);
            form.append('image', image);
            options = { method: 'POST', body: form };
        } else {
            options = { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ body }) };
        }
        const payload = await request(`/conversations/${conversationId}/messages`, options);
        if (current?.id !== conversationId) return;
        renderMessage(payload.data);
        if (payload.assistant) renderMessage(payload.assistant);
        messages.scrollTop = messages.scrollHeight;
        await refreshConversations().catch(() => {});
    };

    emptyComposer?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (startingAssistantConversation) return;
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
            await postMessage(body);
            emptyInput.value = '';
            input.focus();
        } catch (error) {
            showNotice(error.message);
        } finally {
            startingAssistantConversation = false;
            emptySend.disabled = false;
            if (emptySendLabel) emptySendLabel.textContent = 'Gửi';
        }
    });

    composer.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (sendingMessage || voice?.active()) return;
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
            input.value = '';
            clearImagePreview();
        } catch (error) {
            showNotice(error.message);
        } finally {
            sendingMessage = false;
            send.disabled = false;
            if (imageInput) imageInput.disabled = false;
            if (imageRemove) imageRemove.disabled = false;
            if (sendLabel) sendLabel.textContent = 'Gửi';
            input.focus();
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

    import(voiceModule.href).then(({ mountVoice }) => {
        voice = mountVoice({
            request, root: appRoot, notice: showNotice,
            canReport: ['student', 'teacher', 'staff'].includes(currentUserRole),
            busy: () => sendingMessage || startingAssistantConversation,
            isAssistant: () => current?.type === 'assistant',
            prepare(fromEmpty) {
                if (fromEmpty) {
                    empty.hidden = true;
                    active.hidden = false;
                    frame.classList.add('thread-open');
                    title.textContent = 'Trợ lý Helpdesk';
                }
                subtitle.textContent = 'Cuộc gọi thoại với AI';
            },
            async conversation(fromEmpty, valid) {
                if (fromEmpty) {
                    const payload = await request('/assistant', { method: 'POST' });
                    if (!valid()) return;
                    openConversation(payload.data, true);
                }
                return current.id;
            },
            restore() {
                if (current) {
                    renderConversationHeader();
                    requestAnimationFrame(() => { messages.scrollTop = messages.scrollHeight; });
                }
                else {
                    active.hidden = true;
                    empty.hidden = false;
                }
            },
            refresh: () => current?.type === 'assistant' ? refreshMessages() : Promise.resolve(),
            close: () => widget ? closeWidget() : frame.classList.remove('thread-open'),
        });
    }).catch(() => showNotice('Không tải được chức năng gọi. Bạn vẫn có thể nhắn tin.'));

    const queryParams = new URLSearchParams(window.location.search);
    const requestedConversationId = queryParams.get('conversation_id');
    if (requestedConversationId) {
        const nextUrl = new URL(window.location.href);
        nextUrl.searchParams.delete('conversation_id');
        nextUrl.searchParams.delete('open_chat');
        window.history.replaceState({}, '', nextUrl);
        (widget ? openWidget() : refreshConversations()).then(() => {
            const conversation = conversations.find((item) => String(item.id) === requestedConversationId);
            if (conversation) return openConversation(conversation);
            showNotice('Không tìm thấy cuộc trò chuyện được thông báo.');
        }).catch((error) => showNotice(error.message));
    } else if (queryParams.get('open_chat') === '1') {
        openWidget();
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
