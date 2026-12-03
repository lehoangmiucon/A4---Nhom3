@extends('admin.layouts.app')

@section('title', 'Lịch bảo trì phòng · Helpdesk')

@push('styles')
<style>
.maintenance-layout{display:grid;grid-template-columns:minmax(340px,460px) minmax(0,1fr);gap:18px;align-items:start}
.maintenance-panel{background:#fff;border:1px solid #dce8f4;border-radius:16px;padding:22px;box-shadow:0 8px 24px #16375a09}
.maintenance-panel h2{font-size:19px;margin:0 0 5px;color:#173b60}.maintenance-panel>p{color:#65809d;margin:0 0 18px}
.maintenance-form{display:grid;grid-template-columns:1fr 1fr;gap:14px}.maintenance-form label{display:flex;flex-direction:column;gap:6px;color:#365677;font-weight:700;font-size:13px}
.maintenance-form label.wide,.maintenance-form .wide{grid-column:1/-1}.maintenance-form input,.maintenance-form select,.maintenance-form textarea{width:100%;min-height:44px;border:1px solid #d2e1ef;border-radius:9px;padding:10px 12px;color:#183b5d;background:#fff;font:inherit}
.maintenance-form textarea{min-height:82px;resize:vertical}.maintenance-staff-list{border:1px solid #d2e1ef;border-radius:9px;padding:8px 10px;max-height:150px;overflow:auto;display:grid;gap:4px}.maintenance-staff-option{display:flex!important;flex-direction:row!important;align-items:center;gap:9px!important;font-weight:500!important;padding:6px}.maintenance-staff-option input{width:16px!important;min-width:16px!important;min-height:16px!important;padding:0!important}.maintenance-due-panel{background:#fff8e9;border:1px solid #f3c778;border-radius:14px;padding:0;margin:0 0 14px;color:#794a00;overflow:hidden}.maintenance-due-heading{min-height:54px;box-sizing:border-box;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 16px;cursor:pointer;list-style:none}.maintenance-due-heading::-webkit-details-marker{display:none}.maintenance-due-heading::marker{content:""}.maintenance-due-heading strong{display:block;margin:0;font-size:13px}.maintenance-due-heading small{display:block;margin-top:3px;color:#8c671e;font-size:11px}.maintenance-due-toggle{width:9px;height:9px;flex:none;margin:0 3px 4px;border-right:2px solid #9c6c20;border-bottom:2px solid #9c6c20;transform:rotate(45deg);transition:transform .15s}.maintenance-due-panel[open] .maintenance-due-toggle{margin-bottom:-4px;transform:rotate(225deg)}.maintenance-due-panel strong{display:block;margin-bottom:8px}.maintenance-due-list{display:flex;gap:8px;flex-wrap:wrap;margin:0 12px 12px;padding:10px 0 0;border-top:1px solid #f2dfbd;max-height:190px;overflow-y:auto;overscroll-behavior:contain}.maintenance-due-list a{display:block;background:#fff;border:1px solid #ecc16c;border-radius:9px;padding:8px 11px;color:#714400;text-decoration:none}.maintenance-due-list small{display:block;color:#8c671e;margin-top:2px}.maintenance-room-list{border:1px solid #d2e1ef;border-radius:9px;padding:8px 10px;max-height:170px;overflow:auto;display:grid;gap:3px}.maintenance-room-option{display:flex!important;flex-direction:row!important;align-items:center;gap:9px!important;padding:6px}.maintenance-room-option[hidden]{display:none!important}.maintenance-room-option input{width:16px!important;min-width:16px!important;min-height:16px!important;padding:0!important}.maintenance-room-health{border:1px solid #d9e7f4;background:#f7fbff;border-radius:10px;padding:12px;color:#355675;grid-column:1/-1}.maintenance-room-health.due{background:#fff8e9;border-color:#f3c778;color:#794a00}.maintenance-form input:focus,.maintenance-form select:focus,.maintenance-form textarea:focus{outline:2px solid #99cdf7;border-color:#1683cf}
.maintenance-building-list{display:grid;gap:3px;max-height:170px;overflow:auto;border:1px solid #d2e1ef;border-radius:9px;padding:8px 10px}.maintenance-building-option{display:flex!important;flex-direction:row!important;align-items:center;gap:9px!important;padding:7px}.maintenance-building-option input{width:16px!important;min-width:16px!important;min-height:16px!important;padding:0!important}.maintenance-field-hint{color:#7b8fa4;font-size:11px;font-weight:400}
.maintenance-feedback{color:#a52626;font-weight:700;margin:10px 0}.maintenance-item{border:1px solid #e1eaf3;border-radius:12px;padding:15px;margin-top:10px;display:grid;grid-template-columns:1fr auto;gap:8px}
.maintenance-item strong{color:#15395a}.maintenance-item small{color:#66819b;display:block;margin-top:5px}.maintenance-status{display:inline-block;padding:5px 9px;border-radius:99px;background:#e7f3ff;color:#1374bc;font-weight:700;font-size:12px}.maintenance-status.in_progress{background:#fff1d9;color:#9b6400}.maintenance-status.completed{background:#e5f7ed;color:#1b8051}.maintenance-status.cancelled{background:#f3f4f6;color:#6b7280}
.maintenance-item-actions{display:flex;align-items:flex-start;gap:8px}.maintenance-item-details{grid-column:1/-1}.maintenance-item-details summary{display:inline-flex;align-items:center;gap:6px;padding:7px 10px;border:1px solid #dce8f4;border-radius:8px;background:#f8fbfe;color:#286d9e;font-size:12px;font-weight:700;cursor:pointer;list-style:none}.maintenance-item-details summary::-webkit-details-marker{display:none}.maintenance-item-details[open] summary{background:#edf7ff}.maintenance-detail-body{display:grid;gap:9px;margin-top:10px;padding:12px;border:1px solid #e3edf6;border-radius:9px;background:#fbfdff}.maintenance-detail-body strong{display:block;margin-bottom:3px;color:#365677;font-size:11px}.maintenance-detail-body p{margin:0;color:#66819b;font-size:12px;line-height:1.6}.maintenance-result{margin:0!important;color:#365677!important}
.maintenance-result{margin-top:8px;color:#35516d;white-space:pre-wrap}.maintenance-cancel{border:1px solid #f1c4c4;background:#fff;color:#b83232;border-radius:8px;padding:7px 10px;cursor:pointer;margin-top:8px}.maintenance-empty{padding:26px;color:#69839c;text-align:center}.maintenance-room-filter{display:flex;flex-wrap:wrap;align-items:end;gap:10px;margin:0 0 14px}.maintenance-room-filter label{display:grid;gap:6px;flex:1 1 240px;color:#365677;font-size:13px;font-weight:700}.maintenance-room-filter select{min-height:42px;max-width:100%;padding:8px 11px;border:1px solid #d2e1ef;border-radius:9px;background:#fff;color:#183b5d;font:inherit}.maintenance-room-filter .button{min-height:42px}.maintenance-pagination{display:flex;justify-content:space-between;gap:10px;align-items:center;margin-top:18px;color:#68809a;font-size:13px}.maintenance-pagination a{color:#147fc5;font-weight:700;text-decoration:none}.maintenance-pagination strong{color:#274869}
@media(max-width:960px){.maintenance-layout{grid-template-columns:1fr}}@media(max-width:600px){.maintenance-form{grid-template-columns:1fr}.maintenance-panel{padding:16px}}
</style>
@endpush

@section('content')
<section class="page-title-row"><div><p class="eyebrow">KẾ HOẠCH PHÒNG HỌC</p><h1>Lịch bảo trì phòng</h1><p>Đặt ca kiểm tra định kỳ cho từng phòng và theo dõi kết quả của nhân viên.</p></div><a class="button button-secondary" href="{{ url('/admin/pages/schedule') }}">← Lịch phân công</a></section>
<div data-schedule-delay-alerts data-url="{{ url('/api/admin/schedule-delay-alerts') }}">
    @include('admin.partials.schedule-delay-alerts')
</div>
@php($roomsDue = $maintenanceRooms->where('maintenance_due', true))
@if($roomsDue->isNotEmpty())
<details class="maintenance-due-panel" aria-label="Phòng đến hạn bảo trì">
    <summary class="maintenance-due-heading"><span><strong>{{ $roomsDue->count() }} phòng đang đến hạn hoặc cần bảo trì</strong><small>Nhấn để xem lịch bảo trì từng phòng.</small></span><i class="maintenance-due-toggle" aria-hidden="true"></i></summary>
    <div class="maintenance-due-list">@foreach($roomsDue as $room)<a href="{{ url('/admin/pages/maintenance') }}?room_id={{ $room->id }}">{{ $room->building->name }} · {{ $room->name }}<small>{{ $room->days_since_maintenance === null ? 'Chưa có lần bảo trì hoàn tất' : $room->days_since_maintenance.' ngày từ lần gần nhất' }} · chu kỳ {{ $room->maintenance_interval_days }} ngày</small></a>@endforeach</div>
</details>
@endif
<div class="maintenance-layout">
    @if($currentUser->canAccessPermission('ticket.assign'))
    <section class="maintenance-panel"><h2>Tạo ca bảo trì</h2><p>Chọn một hoặc nhiều dãy trong cùng cơ sở, nhiều phòng, nhân viên và ngày. Mỗi phòng có lịch sử riêng; một nhân viên cập nhật sẽ đồng bộ trạng thái cả đợt.</p>
        <form class="maintenance-form" id="maintenance-form">
            <div class="wide"><label>Dãy / tòa nhà *</label><div class="maintenance-building-list" data-maintenance-buildings>@foreach($maintenanceBuildings as $building)<label class="maintenance-building-option" data-campus="{{ $building->campus_id }}"><input type="checkbox" value="{{ $building->id }}" data-maintenance-building>{{ $building->campus?->name }} · {{ $building->name }}</label>@endforeach</div><small class="maintenance-field-hint">Có thể chọn nhiều dãy cùng một cơ sở. Bỏ chọn các dãy cũ trước khi chuyển cơ sở.</small></div>
            <div class="wide maintenance-room-field"><label>Phòng cần bảo trì *</label><div class="maintenance-room-list" data-maintenance-rooms>@foreach($maintenanceRooms as $room)<label class="maintenance-room-option" data-building="{{ $room->building_id }}" data-campus="{{ $room->building->campus_id }}"><input type="checkbox" name="room_ids[]" value="{{ $room->id }}" data-interval="{{ $room->maintenance_interval_days }}">{{ $room->code ?: $room->name }} · {{ $room->name }}</label>@endforeach</div></div>
            <div class="wide maintenance-staff-field"><label>Nhân viên phụ trách *</label><div class="maintenance-staff-list">@foreach($maintenanceStaff as $member)<label class="maintenance-staff-option"><input type="checkbox" name="staff_ids[]" value="{{ $member->id }}" data-campuses="{{ $member->campuses->pluck('id')->implode(',') }}">{{ $member->name }}</label>@endforeach</div></div>
            <label>Chu kỳ bảo trì (ngày) *<input name="maintenance_interval_days" type="number" min="30" max="3650" value="365" required></label>
            <label>Ngày bảo trì *<input name="starts_on" type="date" required></label>
            <div class="maintenance-room-health wide" id="maintenance-room-health" hidden></div>
            <label class="wide">Nội dung bảo trì *<input name="title" maxlength="160" placeholder="Ví dụ: Kiểm tra máy chiếu và âm thanh" required></label>
            <label class="wide">Hướng dẫn / hạng mục kiểm tra<textarea name="instructions" maxlength="3000" placeholder="Các thiết bị cần kiểm tra, lưu ý khi bảo trì..."></textarea></label>
            <p class="maintenance-feedback wide" id="maintenance-feedback" role="alert" hidden></p>
            <button class="button button-primary wide" type="submit">＋ Tạo ca bảo trì</button>
        </form>
    </section>
    @endif
    <section class="maintenance-panel"><h2>Lịch sử bảo trì theo phòng</h2><p>Lọc theo phòng để xem các lần bảo trì và kết quả đã ghi nhận.</p>
        <form method="get" class="maintenance-room-filter">
            <label>Phòng
                <select name="room_id">
                    <option value="">Tất cả phòng</option>
                    @foreach($maintenanceRooms as $room)
                        <option value="{{ $room->id }}" @selected((string) $maintenanceRoomFilter === (string) $room->id)>{{ $room->building->campus?->name }} · {{ $room->building->name }} · {{ $room->name }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button button-secondary" type="submit">Xem lịch sử</button>
            @if($maintenanceRoomFilter)<a class="button button-secondary" href="{{ url('/admin/pages/maintenance') }}">Bỏ lọc</a>@endif
        </form>
        <p>{{ $maintenanceVisits->total() }} lần bảo trì{{ $maintenanceRoomFilter ? ' trong phòng đã chọn' : ' trong các phòng' }}.</p>
        @forelse($maintenanceVisits as $visit)
        <article class="maintenance-item" id="maintenance-{{ $visit->id }}">
            <div><strong>{{ $visit->title }}</strong> <span class="maintenance-status {{ $visit->status }}">{{ ['scheduled' => 'Đã lên lịch', 'in_progress' => 'Đang thực hiện', 'completed' => 'Đã hoàn thành', 'cancelled' => 'Đã hủy'][$visit->status] ?? $visit->status }}</span>
                <small>{{ $visit->campus?->name }} · {{ $visit->building_name }} · {{ $visit->room_name }}</small>
                <small>@if($visit->starts_at->format('H:i:s') === '00:00:00' && $visit->ends_at->format('H:i:s') >= '23:59:59'){{ $visit->starts_at->format('d/m/Y') }} · Cả ngày @else{{ $visit->starts_at->format('d/m/Y H:i') }} – {{ $visit->ends_at->format('H:i') }} @endif · {{ $visit->staffMembers->pluck('name')->join(', ') ?: $visit->staff?->name }}</small>
            </div>
            <div class="maintenance-item-actions">@if($visit->status === 'scheduled' && $currentUser->canAccessPermission('schedule.cancel'))<button type="button" class="maintenance-cancel" data-cancel-maintenance="{{ $visit->id }}">Hủy ca</button>@endif</div>
            <details class="maintenance-item-details">
                <summary><i class="fa-regular fa-eye" aria-hidden="true"></i> Xem chi tiết ca</summary>
                <div class="maintenance-detail-body">
                    <div><strong>Hướng dẫn / hạng mục kiểm tra</strong><p>{{ $visit->instructions ?: 'Chưa có hướng dẫn được ghi.' }}</p></div>
                    @if($visit->started_at)<div><strong>Bắt đầu thực hiện</strong><p>{{ $visit->started_at->format('d/m/Y H:i') }}</p></div>@endif
                    @if($visit->completed_at)<div><strong>Hoàn thành</strong><p>{{ $visit->completed_at->format('d/m/Y H:i') }}</p></div>@endif
                    <div><strong>Kết quả bảo trì</strong><p>{{ $visit->result ?: 'Chưa có kết quả được ghi nhận.' }}</p></div>
                </div>
            </details>
        </article>
        @empty<p class="maintenance-empty">Chưa có ca bảo trì nào trong phạm vi này.</p>@endforelse
        @if($maintenanceVisits->hasPages())
        <nav class="maintenance-pagination" aria-label="Trang lịch bảo trì">
            @if($maintenanceVisits->onFirstPage())<span>Trang trước</span>@else<a href="{{ $maintenanceVisits->previousPageUrl() }}">← Trang trước</a>@endif
            <strong>Trang {{ $maintenanceVisits->currentPage() }} / {{ $maintenanceVisits->lastPage() }}</strong>
            @if($maintenanceVisits->hasMorePages())<a href="{{ $maintenanceVisits->nextPageUrl() }}">Trang sau →</a>@else<span>Trang sau</span>@endif
        </nav>
        @endif
    </section>
</div>
@endsection

@section('scripts')
<script>window.HELPDESK_MAINTENANCE_ROOMS = @json($maintenanceRooms->mapWithKeys(fn ($room) => [(string) $room->id => ['days' => $room->days_since_maintenance, 'due' => $room->maintenance_due, 'last' => $room->last_maintenance_at?->format('d/m/Y')]]));</script>
<style>.maintenance-staff-list{border:1px solid #d2e1ef;border-radius:9px;padding:8px 10px;max-height:150px;overflow:auto;display:grid;gap:4px}.maintenance-staff-option{display:flex!important;flex-direction:row!important;align-items:center;gap:9px!important;font-weight:500!important;padding:6px}.maintenance-staff-option input{width:16px!important;min-width:16px!important;min-height:16px!important;padding:0!important}</style>
<script src="{{ url('/admin/assets/js/maintenance.js?v=20261203-multi-building1') }}"></script>
@endsection
