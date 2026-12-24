@extends('admin.layouts.app')
@section('title', 'Kho tri thức sự cố · Helpdesk')
@push('styles')
<link rel="stylesheet" href="{{ url('/shared/css/knowledge.css?v=20261224-published-stats') }}">
<link rel="stylesheet" href="{{ url('/shared/fontawesome/css/all.min.css') }}">
@endpush
@section('content')
@php
    $states = ['in_review' => 'Chờ duyệt', 'needs_details' => 'Cần bổ sung', 'draft' => 'Bản nháp', 'published' => 'Đã xuất bản', 'withdrawn' => 'Đã thu hồi', 'merged' => 'Đã gộp'];
    $back = request()->except(['review', 'page']);
    $path = fn ($params) => url()->current().'?'.http_build_query($params + $back);
@endphp
<div class="kb kb-review">
    <header class="kb-between">
        <div><span class="kb-kicker">Quản lý hướng dẫn</span>
            <h1>Kho tri thức sự cố</h1>
            <p>Kiểm tra các cách khắc phục từ phiếu đã đóng và phiên trợ lý thành công.</p>
        </div>
        @if($review)<a class="kb-btn" href="{{ $path([]) }}">← Danh sách</a>@endif
    </header>
    @include('knowledge.filters')
    @if($review)
        @php
            $action = url('/knowledge/guides/'.$review->id);
            $editable = in_array($review->status, ['draft', 'in_review']);
        @endphp
        <div class="kb-grid compare">
            <section class="kb-panel">
                <div class="kb-between"><h2>Đối chiếu nguồn</h2><span class="kb-tag">{{ $states[$review->status] }}</span></div>
                <p>{{ $review->source === 'ticket' ? 'Kỹ thuật viên · Phiếu' : 'Phiên trợ lý AI' }} #{{ $review->source_id }} · Bản {{ $review->version }}</p>
                <h3>Vị trí và thiết bị</h3>
                <p>{{ $review->room?->building?->campus?->name }} · {{ $review->room?->name }} · {{ $review->category?->name }}</p>
                <p>{{ $review->device ? $review->device->name.' #'.$review->equipment_id : 'Chưa xác định thiết bị cụ thể' }}</p>
                @if($review->source === 'ticket' && $currentUser->canAccessPermission('ticket.view'))
                    <a href="{{ url('/admin/pages/ticket-detail').'?ticket='.$review->source_id }}">Mở phiếu nguồn →</a>
                @endif
                <h3>Thao tác và kết quả đã ghi nhận</h3>
                <div class="kb-note kb-pre">{{ $review->original }}</div>
                @if($review->reason)<p>{{ $review->reason }}</p>@endif
                @if($review->merged_into)<p>Đã liên kết với bài #{{ $review->merged_into }}</p>@endif
                @if($editable)
                    <p>AI chỉ viết lại các bước đã lưu. Hãy kiểm tra thông tin riêng tư trước khi dùng AI. Thay đổi chưa lưu ở biểu mẫu sẽ bị thay thế.</p>
                    <form method="post" action="{{ $action }}">@csrf
                        <button class="kb-btn" name="action" value="rewrite"><i class="fa-solid fa-robot"></i> Viết lại bằng AI</button>
                    </form>
                @endif
                @if($review->status === 'published')
                    <form method="post" action="{{ $action }}">@csrf
                        <button class="kb-btn" name="action" value="revise">Tạo phiên bản mới</button>
                    </form>
                @endif
                @if(in_array($review->status, ['in_review','published']))
                    <form method="post" action="{{ $action }}" class="kb-form kb-section">@csrf
                        <label>Lý do {{ $editable ? 'trả lại' : 'thu hồi' }}<textarea name="reason" required minlength="5" maxlength="240"></textarea></label>
                        <button class="kb-btn danger" name="action" value="{{ $editable ? 'return' : 'withdraw' }}">{{ $editable ? 'Trả về bản nháp' : 'Thu hồi hướng dẫn' }}</button>
                    </form>
                @endif
            </section>
            <section class="kb-panel">
                @if($review->status === 'needs_details')
                    <h2>{{ $review->title }}</h2>
                    <p>Ca đã được lưu nội bộ. Chỉ chuyển sang Chờ duyệt sau khi xác định được thiết bị, bước sửa thực tế và kết quả kiểm tra.</p>
                    @if($review->source === 'ticket' && (!$review->steps || !$review->verification))
                        <div class="kb-note warn">Kỹ thuật viên phụ trách cần mở phiếu đã đóng và chọn <strong>Bổ sung cách khắc phục</strong> để ghi {{ !$review->steps && !$review->verification ? 'thao tác và kết quả kiểm tra' : (!$review->steps ? 'thao tác' : 'kết quả kiểm tra') }}.</div>
                    @endif
                    @if(!$review->equipment_id)
                        @if($reviewDevices->isNotEmpty())
                            <form class="kb-form kb-section" method="post" action="{{ $action.'/details' }}">@csrf
                                <label>Thiết bị thực sự đã được sửa
                                    <select name="equipment_id" required data-native-select>
                                        <option value="">Chọn sau khi đối chiếu với kỹ thuật viên</option>
                                        @foreach($reviewDevices as $machine)
                                            <option value="{{ $machine->id }}">{{ $machine->name }} · #{{ $machine->id }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <button class="kb-btn primary">Xác nhận thiết bị</button>
                            </form>
                        @else
                            <p>Phòng chưa đăng ký thiết bị thuộc danh mục này. Chỉ thêm thiết bị đã xác minh với kỹ thuật viên.</p>
                        @endif
                        @if($currentUser->canAccessPermission('location.edit') && $review->room)
                            <details class="kb-section" @if($reviewDevices->isEmpty()) open @endif>
                                <summary>Đăng ký thiết bị cho phòng {{ $review->room->code }}</summary>
                                <form class="kb-form kb-section" action="{{ url('/knowledge/devices') }}" method="post">@csrf
                                    <input type="hidden" name="room_id" value="{{ $review->room_id }}">
                                    <input type="hidden" name="category_id" value="{{ $review->category_id }}">
                                    <label>Tên phân biệt thiết bị · {{ $review->category?->name }}<input name="name" required maxlength="100"></label>
                                    <button class="kb-btn">Thêm vào danh mục phòng</button>
                                </form>
                            </details>
                        @endif
                    @endif
                @elseif($editable)
                    <h2>Nội dung dành cho người dùng</h2>
                    <form method="post" action="{{ $action }}" class="kb-form kb-section">@csrf
                        <label>Triệu chứng<input required name="title" maxlength="180" value="{{ old('title', $review->title) }}"></label>
                        <label>Điều kiện áp dụng<input required name="conditions" maxlength="240" value="{{ old('conditions', $review->conditions) }}" placeholder="Thiết bị, cổng kết nối hoặc cấu hình cần có"></label>
                        <label>Cách thực hiện · Mỗi dòng một bước<textarea required name="steps" rows="6" maxlength="3000">{{ old('steps', implode("\n", $review->steps)) }}</textarea></label>
                        <label>Cách kiểm tra kết quả<input required name="verification" maxlength="240" value="{{ old('verification', $review->verification) }}"></label>
                        <label class="kb-check"><input type="checkbox" name="compatible" value="1" @checked(old('compatible', $review->compatible))> Có thể tham khảo trên mọi thiết bị cùng loại trong cơ sở nếu đủ điều kiện trên.</label>
                        @if($review->status === 'in_review')
                            <label class="kb-check"><input type="checkbox" required name="safe" value="1"> Tôi đã đối chiếu nguồn, loại dữ liệu riêng tư và xác nhận người dùng có thể tự thực hiện an toàn.</label>
                            <button class="kb-btn primary" name="action" value="publish">Duyệt và xuất bản</button>
                        @else
                            <button class="kb-btn primary" name="action" value="submit">Lưu và gửi lại để duyệt</button>
                        @endif
                    </form>
                @else
                    <h3>{{ $review->title }}</h3><p>{{ $review->conditions }}</p>
                    <ol>@foreach($review->steps as $step)<li>{{ $step }}</li>@endforeach</ol>
                    <p>{{ $review->verification }}</p>
                @endif
            </section>
        </div>
    @else
        <section class="kb-panel">
            <nav class="kb-tabs" aria-label="Trạng thái hướng dẫn">
                @foreach($states as $key => $label)
                    <a class="{{ $state === $key ? 'chosen' : '' }}" href="{{ $path(['state' => $key]) }}">{{ $label }} <b>{{ $counts[$key] ?? 0 }}</b></a>
                @endforeach
            </nav>
            @forelse($guides as $item)
                @if($state === 'published')
                <article class="kb-line kb-published-row">
                    <span class="kb-num"><i class="fa-solid {{ $item->source === 'ticket' ? 'fa-screwdriver-wrench' : 'fa-robot' }}"></i></span>
                    <span><strong>{{ $item->title }}</strong>
                        <small>{{ $item->source === 'ticket' ? 'Kỹ thuật viên' : 'Trợ lý AI' }} · {{ $item->room?->code }} · {{ $item->device?->name ?? 'Chưa xác định thiết bị' }} · {{ $item->updated_at->format('d/m/Y') }}</small>
                    </span>
                    <div class="kb-published-stats" role="group" aria-label="Kết quả người dùng đã báo">
                        <span class="kb-published-stat is-success"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><strong>{{ $item->successes }}</strong> thành công</span>
                        <span class="kb-published-stat is-unresolved"><i class="fa-solid fa-circle-minus" aria-hidden="true"></i><strong>{{ $item->failures }}</strong> chưa được</span>
                    </div>
                    <a class="kb-published-detail-link" href="{{ $path(['review' => $item->id]) }}" aria-label="Xem chi tiết {{ $item->title }}"><b>Xem chi tiết ›</b></a>
                </article>
                @else
                <a class="kb-line" href="{{ $path(['review' => $item->id]) }}">
                    <span class="kb-num"><i class="fa-solid {{ $item->source === 'ticket' ? 'fa-screwdriver-wrench' : 'fa-robot' }}"></i></span>
                    <span><strong>{{ $item->title }}</strong>
                        <small>{{ $item->source === 'ticket' ? 'Kỹ thuật viên' : 'Trợ lý AI' }} · {{ $item->room?->code }} · {{ $item->device?->name ?? 'Chưa xác định thiết bị' }} · {{ $item->updated_at->format('d/m/Y') }}</small>
                    </span>
                    @if($state === 'published')<small>{{ $item->successes }} thành công · {{ $item->failures }} chưa được</small>@endif
                    <b>{{ $state === 'in_review' ? 'Kiểm duyệt' : 'Xem chi tiết' }} ›</b>
                </a>
                @endif
            @empty
                <div class="kb-empty"><i class="fa-solid fa-book-open"></i><h2>Chưa có hướng dẫn trong mục này</h2><p>Ca có đủ bước xử lý và kết quả kiểm tra sẽ xuất hiện trong mục Chờ duyệt.</p></div>
            @endforelse
            @if($guides->hasPages())<div class="kb-between">
                @if($guides->previousPageUrl())<a href="{{ $guides->previousPageUrl() }}">← Trang trước</a>@endif
                <p>Trang {{ $guides->currentPage() }} / {{ $guides->lastPage() }}</p>
                @if($guides->nextPageUrl())<a href="{{ $guides->nextPageUrl() }}">Trang sau →</a>@endif
            </div>@endif
        </section>
        @if($currentUser->canAccessPermission('location.edit'))
            @include('knowledge.inventory')
        @endif
    @endif
</div>
@endsection
@section('scripts')
<script src="{{ url('/shared/js/knowledge.js') }}" defer></script>
@endsection
