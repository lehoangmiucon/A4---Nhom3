<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Kho tri thức sự cố · Helpdesk</title>
    @include('shared.favicon')
    <script>window.HELPDESK_CONFIG={apiEnabled:true,appUrl:@json(url('/')),apiBase:"/api"};</script>
    <link rel="stylesheet" href="{{ url('/'.$area.'/assets/css/'.$area.'.css') }}">
    @if($area === 'customer')<link rel="stylesheet" href="{{ url('/customer/assets/css/account.css') }}">@endif
    <link rel="stylesheet" href="{{ url('/admin/assets/css/role-refresh.css?v=20261224-staff-nav') }}">
    <link rel="stylesheet" href="{{ url('/shared/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ url('/shared/css/knowledge.css?v=20261224-guide-link') }}">
    <script src="{{ url('/shared/js/knowledge.js') }}" defer></script>
</head>
<body class="{{ $area }}-role-page role-page kb-page">
<div class="role-shell">
    @include($area.'.partials.topbar')
    @php
        $context = ['room_id' => $room?->id, 'ticket' => $ticket?->id];
        $link = fn ($params = []) => url()->current().'?'.http_build_query($params + $context);
        $progress = $attempt ?? $handoff;
        $report = url('/customer/portal').'?'.http_build_query($progress ? ['knowledge_attempt' => $progress->id] : ['room_id' => $room?->id, 'knowledge_device' => $device?->id, 'symptom' => $q ?: ($guide?->title ?? '')]);
        $assistantPlace = implode('. ', array_filter([$room ? 'Phòng '.$room->code.' tại '.$room->building->campus->name : null, $device?->name]));
        $assistantContext = implode('. ', array_filter([$assistantPlace, $q ?: ($guide?->title ?? $handoff?->snapshot['title'] ?? null),
            $progress?->tried ? 'Đã thử nhưng chưa được: '.implode(', ', $progress->triedSteps()) : null]));
    @endphp
    <main class="kb">
        <header class="kb-hero">
            <div>
                <span class="kb-kicker">{{ $area === 'staff' ? 'Hỗ trợ kỹ thuật viên' : 'Hỗ trợ tại phòng học' }}</span>
                <h1>Kho tri thức sự cố</h1>
                <p>{{ $ticket ? 'Tra cứu khi xử lý phiếu '.$ticket->ticket_number : 'Chọn phòng để xem những cách khắc phục đã có hiệu quả tại đây.' }}</p>
            </div>
            <svg class="kb-art" viewBox="0 0 300 150" role="img" aria-label="Minh họa khuôn viên trường">
                <path d="M24 132h250" stroke="#9fcdf2" stroke-width="5" stroke-linecap="round"/>
                <path d="M63 132V62l54-28 54 28v70" fill="#dcefff" stroke="#8fc5f2" stroke-width="3"/>
                <path d="M157 132V24h83v108" fill="#c8e5ff" stroke="#7fb8eb" stroke-width="3"/>
                <path d="M48 62h138M147 24h103" stroke="#8fc5f2" stroke-width="5"/>
                <path d="M81 78h18v18H81zm46 0h18v18h-18zm38 0h18v18h-18zm18-38h18v18h-18zm31 0h18v18h-18zm-49 46h18v18h-18zm31 0h18v18h-18z" fill="#79b9f1"/>
                <path d="M101 132V105a16 16 0 0 1 32 0v27" fill="#fff" stroke="#8fc5f2" stroke-width="3"/>
                <path d="M34 132V96m-13 6c0-12 7-19 13-19s13 7 13 19m-22 1c-7 0-10-5-10-10 0-6 4-10 10-10m22 20c7 0 10-5 10-10 0-6-4-10-10-10" fill="#79cb88" stroke="#55b66d" stroke-width="3" stroke-linecap="round"/>
                <path d="M268 132V94m-12 7c0-11 6-18 12-18s12 7 12 18m-20 0c-6 0-9-4-9-9 0-5 4-9 9-9m17 18c6 0 9-4 9-9 0-5-4-9-9-9" fill="#79cb88" stroke="#55b66d" stroke-width="3" stroke-linecap="round"/>
            </svg>
            @if($ticket)
                <a class="kb-btn primary" href="{{ url('/staff/ticket-detail').'?ticket='.$ticket->id }}">Quay lại phiếu →</a>
            @else
                <a class="kb-btn primary" href="{{ $report }}"><i class="fa-solid fa-ticket" aria-hidden="true"></i>Báo sự cố</a>
            @endif
        </header>
        @include('knowledge.filters')
        @include('knowledge.case-history')
        <div class="kb-grid">
            <aside class="kb-panel kb-devices">
                <h2>Thiết bị {{ $room ? 'phòng '.$room->code : 'trong phòng' }}</h2>
                @if($devices->count() > 1)
                    <a href="{{ $link() }}" class="{{ !$device ? 'chosen' : '' }}"><i class="fa-solid fa-layer-group"></i>Tất cả thiết bị</a>
                @endif
                @forelse($devices as $item)
                    @php
                        $name = Str::lower(Str::ascii($item->name));
                        $icon = match(true) {
                            str_contains($name, 'may in') => 'print', str_contains($name, 'loa') => 'volume-high',
                            str_contains($name, 'wifi') => 'wifi', str_contains($name, 'chieu') => 'display',
                            str_contains($name, 'dieu hoa') => 'snowflake', default => 'desktop',
                        };
                    @endphp
                    <a href="{{ $link(['equipment_id' => $item->id]) }}" class="{{ $device?->is($item) ? 'chosen' : '' }}">
                        <i class="fa-solid fa-{{ $icon }}" aria-hidden="true"></i>
                        <span>{{ $item->name }}<small>Thiết bị #{{ $item->id }}</small></span>
                        <span aria-hidden="true">›</span>
                    </a>
                @empty
                    <p>{{ $room ? 'Chưa có thiết bị đang hoạt động trong danh mục phòng.' : 'Chọn cơ sở và phòng ở trên để xem danh sách thiết bị.' }}</p>
                @endforelse
            </aside>
            <section class="kb-panel" id="kb-results">
                @if($danger)
                    <div class="kb-note warn" role="alert">Dừng tự xử lý. Nếu có nguy hiểm, hãy tránh xa thiết bị và báo ngay cho nhân viên nhà trường.</div>
                    <a class="kb-btn primary" href="{{ $report }}">Báo sự cố</a>
                @elseif($unavailable)
                    <h2>Hướng dẫn không còn hiệu lực</h2>
                    <p>Hãy dừng thực hiện. Bạn có thể chọn hướng dẫn khác hoặc chuyển các bước đã thử cho kỹ thuật viên.</p>
                    <div class="kb-actions">
                        <a class="kb-btn" href="{{ $link(['equipment_id' => $device->id]) }}">Xem cách khác</a>
                        <a class="kb-btn primary" href="{{ $report }}">Mở phiếu nháp</a>
                    </div>
                @elseif($guide)
                    @include('knowledge.steps')
                @elseif(!$room)
                    <div class="kb-empty"><i class="fa-solid fa-location-dot"></i><h2>Bạn đang ở phòng nào?</h2>
                        <p>Tra cứu bằng mã phòng hoặc quét mã QR tại phòng rồi mở Kho tri thức.</p>
                    </div>
                @else
                    <div class="kb-between">
                        <h2>{{ $device?->name ?? 'Tất cả thiết bị' }} · {{ $room->code }}</h2>
                        <span class="kb-tag">{{ $matches->count() }} hướng dẫn</span>
                    </div>
                    @foreach([true, false] as $local)
                        @php($group = $matches->filter(fn ($g) => (bool) $g->local_count === $local))
                        @if($local || $group->isNotEmpty())
                            <h3>{{ $local ? 'Đã khắc phục tại phòng này' : 'Tham khảo từ thiết bị tương tự' }}</h3>
                            @forelse($group as $row)
                                <article class="kb-line kb-guide-row">
                                    <span class="kb-num">{{ sprintf('%02d', $loop->iteration) }}</span>
                                    <span><strong>{{ $row->title }}</strong><small>{{ $row->target->name }} · {{ $local ? $row->local_count.' lần thành công' : 'Cần kiểm tra điều kiện áp dụng' }}</small></span>
                                    <a class="kb-guide-link" href="{{ $link(['equipment_id' => $row->target->id, 'guide' => $row->id]) }}"><b>Xem hướng dẫn ›</b></a>
                                </article>
                            @empty
                                <p>Chưa có hướng dẫn đã duyệt phù hợp tại phòng này. {{ $device || $devices->isEmpty() ? 'Bạn có thể hỏi trợ lý hoặc gửi phiếu.' : 'Chọn thiết bị để tìm thêm hướng dẫn tương thích.' }}</p>
                            @endforelse
                        @endif
                    @endforeach
                @endif
            </section>
        </div>
        @if(!$danger && !$unavailable)
            <section class="kb-panel kb-assist">
                <i class="fa-solid fa-robot" aria-hidden="true"></i>
                <div>
                    <h2>{{ $attempt ? 'Cần giải thích thêm?' : 'Chưa tìm được cách khắc phục?' }}</h2>
                    <p>{{ $attempt ? 'Tin nhắn nháp sẽ kèm các bước bạn đã thử.' : 'Hỏi trợ lý hoặc mô tả triệu chứng để AI tìm trong các hướng dẫn đã duyệt.' }}</p>
                    @if($device && !$attempt)
                        <form method="post" action="{{ url('/knowledge/assist') }}" class="kb-actions">
                            @csrf
                            <input type="hidden" name="equipment_id" value="{{ $device->id }}">
                            @if($ticket)<input type="hidden" name="ticket" value="{{ $ticket->id }}">@endif
                            <input name="q" aria-label="Triệu chứng để AI tìm hướng dẫn" required minlength="3" maxlength="160" value="{{ $q }}" placeholder="Bạn thấy lỗi gì trên thiết bị?">
                            <button class="kb-btn">Tìm bằng AI</button>
                        </form>
                    @endif
                </div>
                <button class="kb-btn" type="button" data-kb-chat="{{ $assistantContext }}" data-kb-place="{{ $progress ? $assistantContext : $assistantPlace }}">Hỏi trợ lý AI</button>
            </section>
        @endif
    </main>
</div>
</body>
</html>
