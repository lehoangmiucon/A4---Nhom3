<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Tin nhắn · Helpdesk</title>
    @include('shared.favicon')
    <link rel="stylesheet" href="{{ url('/shared/css/chat.css?v=20261223-mobile-voice2') }}">
    <link rel="stylesheet" href="{{ url('/shared/css/chat-two-tone.css?v=20261128-two-tone1') }}">
    <link rel="stylesheet" href="{{ url('/shared/css/chat-actions.css?v=20261201-remove1') }}">
</head>
<body @class(["mobile-voice" => $mobileVoice ?? false]) @if($mobileVoice ?? false) data-voice-theme="{{ $voiceTheme ?? 'light' }}" @endif>
    <header class="chat-topbar">
        <a class="chat-brand" href="{{ url(auth()->user()->role === 'admin' ? '/admin/index' : (auth()->user()->role === 'staff' ? '/staff/index' : '/customer/index')) }}">
            <span class="chat-brand-mark">H</span><strong>Helpdesk</strong>
        </a>
        <div class="chat-topbar-right">
            <span>{{ auth()->user()->name }}</span>
            <a class="chat-back-link" href="{{ url(auth()->user()->role === 'admin' ? '/admin/index' : (auth()->user()->role === 'staff' ? '/staff/index' : '/customer/index')) }}">Quay lại</a>
        </div>
    </header>
    <main class="chat-page">
        <section @class(["chat-frame", "thread-open" => $mobileVoice ?? false]) aria-label="Tin nhắn Helpdesk">
            <aside class="chat-sidebar" id="chat-sidebar">
                <div class="chat-sidebar-heading">
                    <div><p class="chat-eyebrow">HELPDESK</p><h1>Tin nhắn</h1></div>
                    <span class="chat-count" id="conversation-count">0</span>
                </div>
                <button class="chat-ai-button" id="chat-ai" type="button">
                    <span class="chat-ai-icon">✦</span>
                    <span><strong>Hỏi Trợ lý Helpdesk</strong><small>Hỏi về cách sử dụng hệ thống</small></span>
                    <span aria-hidden="true">›</span>
                </button>
                @if(!in_array(auth()->user()->role, ['admin', 'staff'], true))
                    <button class="chat-ai-button chat-support-button" id="chat-support" type="button">
                        <span class="chat-ai-icon" aria-hidden="true">?</span>
                        <span><strong>Nhắn nhân viên xử lý</strong><small>Chat riêng theo phiếu đã phân công</small></span>
                        <span aria-hidden="true">›</span>
                    </button>
                @endif
                <label class="chat-search-label" for="chat-search">Tìm người theo email hoặc số điện thoại</label>
                <div class="chat-search-wrap">
                    <span aria-hidden="true">⌕</span>
                    <input id="chat-search" type="search" autocomplete="off" placeholder="Nhập email hoặc số điện thoại">
                </div>
                <div class="chat-contact-results" id="chat-contact-results" hidden></div>
                <div class="chat-conversation-heading"><span>Cuộc trò chuyện</span><button type="button" id="chat-refresh" aria-label="Tải lại">↻</button></div>
                <div class="chat-conversation-list" id="chat-conversation-list" aria-live="polite"></div>
            </aside>
            <section class="chat-thread" id="chat-thread">
                @include('shared.ai-history')
                <div class="chat-empty" id="chat-empty">
                    @if($mobileVoice ?? false)
                        <h2>Trợ lý Helpdesk</h2>
                        <p role="status" id="chat-empty-notice">Đang mở hội thoại AI…</p>
                    @else
                        <div class="chat-empty-icon">✉</div>
                        <h2>Trao đổi công việc</h2>
                        <p>Chọn một cuộc trò chuyện hoặc tìm người theo email, số điện thoại để nhắn tin.</p>
                    @endif
                </div>
                <div class="chat-active" id="chat-active" hidden>
                    <header class="chat-thread-header">
                        @if($mobileVoice ?? false)
                            <a class="mobile-voice-back" href="helpdesk-mobile://back" aria-label="Về tin nhắn">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5m7-7-7 7 7 7"/></svg>
                            </a>
                        @else
                            <button type="button" class="chat-mobile-back" id="chat-mobile-back" aria-label="Danh sách">‹</button>
                        @endif
                        <div class="chat-avatar" id="chat-avatar">H</div>
                        <div class="chat-thread-title"><strong id="chat-title"></strong><small id="chat-subtitle"></small></div>
                        <span id="voice-clock" hidden>00:00</span>
                        <span class="chat-live-dot" aria-label="Trò chuyện trực tuyến"></span>
                    </header>

                    @if($mobileVoice ?? false)
                        <section class="mobile-voice-ready" id="mobile-voice-ready" aria-labelledby="mobile-voice-heading">
                            <div class="mobile-voice-emblem" aria-hidden="true"></div>
                            <h1 id="mobile-voice-heading">Trò chuyện với AI</h1>
                            <p>Nói vấn đề bạn gặp. Trợ lý sẽ nghe và hướng dẫn từng bước.</p>
                            <div id="voice-start-slot"></div>
                        </section>
                    @endif
                    <div id="ai-ticket" hidden></div>
                    <div class="chat-messages" id="chat-messages" aria-live="polite"></div>
                    @include('shared.voice')
                    @include('shared.ai-actions')
                    <form class="chat-composer" id="chat-composer">
                        <div class="chat-image-preview" id="chat-image-preview" hidden>
                            <img id="chat-image-preview-thumbnail" alt="Ảnh xem trước">
                            <span class="chat-image-preview-copy"><strong>Ảnh đính kèm</strong><small id="chat-image-preview-name"></small></span>
                            <button type="button" class="chat-image-preview-remove" id="chat-image-remove" aria-label="Bỏ ảnh đã chọn">×</button>
                        </div>
                        <label class="chat-attach-button" title="Đính kèm ảnh">＋<input id="chat-image-input" type="file" accept="image/jpeg,image/png,image/webp" hidden></label>
                        <textarea id="chat-message-input" rows="1" maxlength="5000" placeholder="Nhập tin nhắn..." aria-label="Tin nhắn"></textarea>
                        <button type="submit" id="chat-send" aria-label="Gửi tin nhắn"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i><span>Gửi</span></button>
                    </form>
                    <p class="chat-notice" id="chat-notice" role="status" data-auto-dismiss="false" hidden></p>
                </div>
            </section>
        </section>
    </main>
    <script>
        window.HELPDESK_CHAT_CONFIG = {
            apiBase: @json(url('/api/chat')),
            currentUserId: @json(auth()->id()),
            currentUserName: @json(auth()->user()->name),
            currentUserRole: @json(auth()->user()->role),
            mobileVoice: @json($mobileVoice ?? false),
            voiceConversationId: @json($voiceConversationId ?? null)
        };
    </script>
    <link rel="stylesheet" href="{{ url('/shared/css/chat-image-viewer.css?v=20261201-viewer3') }}">
    <script src="{{ url('/shared/js/chat-image-viewer.js?v=20261201-viewer3') }}" defer></script>
    <link rel="stylesheet" href="{{ url('/shared/css/voice.css?v=20261222-brief') }}">
    @if($mobileVoice ?? false)
        <link rel="stylesheet" href="{{ url('/shared/css/mobile-voice.css?v=20261223-call4') }}">
    @endif
    <link rel="stylesheet" href="{{ url('/shared/css/knowledge-dialog.css?v=20261224-voice') }}">
    <script src="{{ url('/shared/js/chat.js?v=20261224-kb08') }}" defer></script>
</body>
</html>
