<link rel="stylesheet" href="{{ url('/shared/css/ai-history.css?v=20261222-context') }}">
<script src="{{ url('/shared/js/ai-history.js?v=20261224-voice') }}" defer></script>
<section id="ai-history" data-auto-dismiss="false" hidden aria-label="Lịch sử hỗ trợ">
    <header>
        <button type="button" id="ai-back" aria-label="Quay lại hộp thư">←</button>
        <div><strong>Trợ lý Helpdesk</strong><small>Lịch sử hỗ trợ của bạn</small></div>
    </header>
    <button type="button" class="ai-new" id="ai-new">＋ Cuộc trò chuyện mới</button>
    <input type="search" id="ai-query" maxlength="120" placeholder="Tìm sự cố hoặc mã phiếu" aria-label="Tìm sự cố hoặc mã phiếu">
    <div id="ai-results">
        <p id="ai-knowledge-result" role="status" hidden></p>
        <div id="ai-list"></div>
        <p role="status" id="ai-hint"></p>
        <button type="button" id="ai-more" hidden>Tải thêm</button>
    </div>
    <footer>Lịch sử tự xóa sau {{ config('ai_chat.retention') }} ngày kể từ khi đóng phiên.</footer>
</section>
