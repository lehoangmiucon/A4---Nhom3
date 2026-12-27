<section id="voice-call" data-auto-dismiss="false" data-state="connecting" aria-label="Cuộc gọi với trợ lý AI" hidden>
    <div class="voice-visual">
        <div id="voice-orb" aria-hidden="true"></div>
        <div class="voice-status" aria-live="polite" aria-atomic="true">
            <strong id="voice-state"></strong>
            <span id="voice-hint"></span>
        </div>
        <span id="voice-location" aria-live="polite" hidden></span>
        <button type="button" id="voice-confirm-room" hidden>Đúng vị trí này</button>
        <span id="voice-directory" role="status" aria-atomic="true" tabindex="0" hidden></span>
        <button type="button" id="voice-draft" hidden>Kết thúc để xem phiếu nháp</button>
    </div>
    <div id="voice-captions" role="log" tabindex="0" aria-label="Phụ đề cuộc gọi" aria-relevant="additions text"></div>
    <form id="voice-image-form" class="voice-image-form" hidden>
        <img id="voice-image-preview" alt="Ảnh sắp gửi cho trợ lý">
        <span><strong>Ảnh đính kèm</strong><small id="voice-image-name"></small></span>
        <button type="submit" id="voice-image-send">Gửi ảnh</button>
        <button type="button" id="voice-image-remove" aria-label="Bỏ ảnh đã chọn">×</button>
    </form>
    <p id="voice-image-status" role="status" aria-live="polite"></p>
    <input id="voice-image-input" type="file" accept="image/jpeg,image/png,image/webp" hidden>
    <div class="voice-controls" role="group" aria-label="Điều khiển cuộc gọi">
        <button type="button" id="voice-text"><svg viewBox="0 0 24 24"><rect x="1" y="5" width="22" height="14" rx="2"/><path d="M5 10h1m3 0h1m3 0h1m3 0h1M8 15h8"/></svg>Nhắn tin</button>
        <button type="button" id="voice-image" aria-label="Gửi ảnh cho trợ lý AI" title="Gửi ảnh cho trợ lý AI" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8" cy="9" r="2"/><path d="m3 17 5-5 4 4 3-3 6 6"/></svg></button>
        <button type="button" id="voice-mic" aria-label="Tắt mic" aria-pressed="false"><svg viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="13" rx="3"/><path d="M4 11a8 8 0 0 0 16 0M12 19v3"/></svg></button>
        <button type="button" id="voice-speaker" aria-label="Tắt loa" aria-pressed="false"><svg viewBox="0 0 24 24"><path d="M2 9h4l6-5v16l-6-5H2zM16 8q4 4 0 8m3-11q7 7 0 14"/></svg></button>
        <button type="button" id="voice-end" aria-label="Kết thúc cuộc gọi"><svg viewBox="0 0 24 24"><path fill="currentColor" stroke="none" d="M0 13Q12 1 24 13l-3 5-5-3v-3q-4-2-8 0v3l-5 3z"/></svg></button>
    </div>
</section>
<section id="voice-outcome" hidden>
    <strong @if($mobileVoice ?? false) role="status" @else tabindex="-1" @endif>Sự cố của bạn đã được giải quyết chưa?</strong>
    <span id="voice-sync" aria-live="polite"></span>
    <button type="button" data-choice="retry" hidden>Gọi lại</button>
    <button type="button" data-choice="report">Chưa giải quyết, cần nhân viên hỗ trợ</button>
    <button type="button" data-choice="resolved">Đã giải quyết</button>
    <button type="button" data-choice="continue">Hỏi bước tiếp theo</button>
    <button type="button" data-choice="new">Cuộc trò chuyện mới</button>
    <button type="button" data-choice="text">Tiếp tục nhắn tin</button>
    <button type="button" data-choice="close">Đóng</button>
</section>
<template id="voice-button">
    <button type="button" class="voice-start" aria-label="Gọi trợ lý AI" title="Gọi trợ lý AI">
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="2" width="6" height="13" rx="3"/><path d="M4 11a8 8 0 0 0 16 0M12 19v3"/></svg>
    </button>
</template>
