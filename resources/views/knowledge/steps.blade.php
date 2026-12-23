<a href="{{ $link(['equipment_id' => $device->id]) }}">← Các cách khắc phục</a>
<h2 class="kb-section">{{ $guide->title }}</h2>
<p>{{ $device->name }} · Phòng {{ $room->code }} · Hướng dẫn #{{ $guide->id }} · Bản {{ $guide->version }}</p>
@if(session('recommendation') === $guide->id)<span class="kb-tag">Trợ lý đề xuất từ kho đã duyệt</span>@endif
@if($guide->equipment_id != $device->id)<p>Hướng dẫn từ thiết bị tương tự. Kiểm tra điều kiện trước khi thử.</p>@endif
<div class="kb-note"><strong>Chỉ áp dụng khi</strong><br>{{ $guide->conditions }}</div>
@if(!$attempt)
    <form method="post" action="{{ url('/knowledge/attempts') }}">
        @csrf
        <input type="hidden" name="equipment_id" value="{{ $device->id }}">
        <input type="hidden" name="guide_id" value="{{ $guide->id }}">
        @if($ticket)<input type="hidden" name="ticket" value="{{ $ticket->id }}">@endif
        <label class="kb-check"><input type="checkbox" name="confirmed" value="1" required> Tôi đã kiểm tra đúng thiết bị, đủ điều kiện và không có dấu hiệu nguy hiểm.</label>
        <button class="kb-btn primary">Bắt đầu hướng dẫn →</button>
    </form>
@else
    @php($steps = $attempt->snapshot['steps'])
    @foreach($attempt->triedSteps() as $step)
        <p class="kb-tried">✓ Đã thử · {{ $step }}</p>
    @endforeach
    <h3>Bước {{ $attempt->tried + 1 }} / {{ count($steps) }}</h3>
    <h2>{{ $steps[$attempt->tried] }}</h2>
    <p>Kết quả cần kiểm tra · {{ $attempt->snapshot['verification'] }}</p>
    <form method="post" action="{{ url('/knowledge/attempts/'.$attempt->id) }}" class="kb-actions">
        @csrf
        @if($ticket)<input type="hidden" name="ticket" value="{{ $ticket->id }}">@endif
        <input type="hidden" name="step" value="{{ $attempt->tried + 1 }}">
        <button name="result" value="success" class="kb-btn primary">Đã khắc phục</button>
        @if($attempt->tried + 1 < count($steps))
            <button name="result" value="next" class="kb-btn">Đã thử, xem bước tiếp</button>
        @else
            <button name="result" value="failed" class="kb-btn">Đã thử, vẫn còn lỗi</button>
        @endif
        <button name="result" value="skip" class="kb-btn">Không thể thực hiện</button>
    </form>
    <p>Dừng ngay nếu thấy bất thường. <a href="{{ $report }}">Mở phiếu kèm các bước đã thử →</a></p>
@endif
