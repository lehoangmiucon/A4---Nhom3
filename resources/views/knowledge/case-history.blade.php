@if($personalCases->isNotEmpty())
    <section class="kb-panel kb-cases" aria-label="Trạng thái lưu vào kho">
        <div class="kb-between">
            <h2>{{ $staffView ? 'Phiếu bạn đã xử lý' : ($room ? 'Sự cố bạn đã báo tại phòng này' : 'Sự cố bạn đã báo') }}</h2>
            <span class="kb-tag">Đã lưu kết quả</span>
        </div>
        <p>{{ $staffView ? 'Cách khắc phục được lưu khi bạn gửi kết quả hoàn thành. Mở phiếu để xem tình trạng kiểm duyệt.' : 'Chỉ bạn và bộ phận phụ trách xem được phiếu. Hướng dẫn sẽ hiện sau khi đủ thông tin và được duyệt.' }}</p>
        @foreach($personalCases as $case)
            @php($entry = $case->knowledgeSources->first())
            <a class="kb-line" href="{{ url($staffView ? '/staff/ticket-detail' : '/customer/ticket-detail').'?ticket='.$case->id.'#knowledge-status' }}">
                <span><strong>{{ $case->title }}</strong><small>{{ $case->ticket_number }} · {{ $case->room?->code }} · Đã đóng</small></span>
                <span class="kb-badge">{{ $entry->statusLabel() }}</span>
                <b>{{ $staffView && $entry->status === 'needs_details' && !$entry->waitingForDevice() ? 'Bổ sung cách sửa' : 'Xem phiếu' }} ›</b>
            </a>
        @endforeach
    </section>
@endif
