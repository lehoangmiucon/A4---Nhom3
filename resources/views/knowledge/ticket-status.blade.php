@if(isset($knowledgeSource))
    @php
        $entry = $knowledgeSource;
        $missing = array_filter([
            !$entry->equipment_id ? 'thiết bị cụ thể' : null,
            !$entry->steps ? 'các bước khắc phục' : null,
            !$entry->verification ? 'kết quả kiểm tra' : null,
        ]);
        $context = ['room_id' => $ticket->room_id];
        if (in_array($entry->status, ['published', 'merged'])) {
            $context += ['equipment_id' => $entry->equipment_id, 'guide' => $entry->merged_into ?? $entry->id];
        }
    @endphp
    <section id="knowledge-status" class="role-card kb-ticket">
        <strong>Kho tri thức sự cố</strong>
        <span class="kb-badge">{{ $entry->statusLabel() }}</span>
        @if($entry->waitingForDevice())
            <p>Đã lưu cách khắc phục và kết quả kiểm tra. Quản trị viên sẽ xác nhận thiết bị trước khi duyệt hướng dẫn.</p>
        @elseif($entry->status === 'needs_details')
            <p>Đã lưu ca xử lý. Còn thiếu {{ implode(', ', $missing) }}. Hướng dẫn chỉ hiển thị sau khi được kiểm duyệt.</p>
        @elseif(in_array($entry->status, ['published', 'merged']))
            <p>Cách khắc phục đã được duyệt và liên kết với thiết bị.</p>
        @elseif($entry->status === 'withdrawn')
            <p>Hướng dẫn từ ca này đã ngừng sử dụng.</p>
        @else
            <p>Kết quả đã được lưu. Bộ phận phụ trách đang kiểm tra hướng dẫn trước khi công bố.</p>
        @endif
        @if($sectionRole === 'staff' && $entry->status === 'needs_details' && !$entry->waitingForDevice() && $ticket->room && $ticket->assigned_to_id == $currentUser->id && $currentUser->canAccessPermission('work.ticket.update'))
            <h3>Bổ sung cách khắc phục</h3>
            @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
            <form method="post" action="{{ url('/knowledge/guides/'.$entry->id.'/details') }}">
                @csrf
                @include('knowledge.repair-fields')
                <button class="role-button" type="submit">Lưu bổ sung</button>
            </form>
        @endif
        @if(session('notice'))<p role="status">{{ session('notice') }}</p>@endif
        <a href="{{ url('/'.$sectionRole.'/knowledge').'?'.http_build_query($context) }}">Xem trong Kho tri thức →</a>
    </section>
@endif
