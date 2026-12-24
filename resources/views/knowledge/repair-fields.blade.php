@php
    $forCompletion = $forCompletion ?? false;
    $availableDevices = ($ticket->room?->equipment ?? collect())->where('category_id', $ticket->category_id)->where('status', 'active');
    $source = $knowledgeSource ?? null;
@endphp
<div class="kb-repair">
    @if(!$ticket->room_id || !$ticket->campus_id || !$ticket->category_id)
        <p class="staff-ticket-help">Phiếu thiếu thông tin vị trí hoặc danh mục. Kết quả chỉ được lưu trong lịch sử phiếu.</p>
    @elseif($availableDevices->isNotEmpty())
        <label for="kb-equipment">Thiết bị đã sửa (nếu xác định được)</label>
        <select id="kb-equipment" name="equipment_id" data-native-select>
            <option value="">Chưa xác định thiết bị</option>
            @foreach($availableDevices as $item)
                <option value="{{ $item->id }}" @selected(old('equipment_id', $source?->equipment_id ?? $ticket->equipment_id) == $item->id)>{{ $item->name }} · #{{ $item->id }}</option>
            @endforeach
        </select>
    @else
        @if($forCompletion && $ticket->equipment_id)
            <input type="hidden" name="equipment_id" value="">
        @endif
        <p class="staff-ticket-help">Phòng chưa đăng ký thiết bị thuộc danh mục này. Bạn vẫn có thể lưu cách sửa. Quản trị viên sẽ xác nhận thiết bị trước khi duyệt.</p>
    @endif
    <label for="kb-steps">Cách khắc phục @if($forCompletion)<span aria-hidden="true">*</span>@endif</label>
    <textarea id="kb-steps" name="knowledge_steps" @required($forCompletion) maxlength="2000" minlength="6" rows="4" aria-describedby="kb-step-help" placeholder="Bạn đã làm gì để khắc phục sự cố?">{{ old('knowledge_steps', implode("\n", $source?->steps ?? [])) }}</textarea>
    <small id="kb-step-help" class="staff-ticket-help">Ghi mỗi bước một dòng. Bỏ qua thông tin cá nhân và mật khẩu.</small>
    <label for="kb-check">Kết quả kiểm tra sau khi sửa @if($forCompletion)<span aria-hidden="true">*</span>@endif</label>
    <input id="kb-check" name="knowledge_check" @required($forCompletion) minlength="5" maxlength="240" value="{{ old('knowledge_check', $source?->verification) }}" placeholder="Dấu hiệu nào cho thấy lỗi đã hết?">
</div>
