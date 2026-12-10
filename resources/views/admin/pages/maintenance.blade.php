@extends('admin.layouts.app')

@section('title', 'Lịch bảo trì phòng · Helpdesk')

@push('styles')
<style>
.maintenance-layout{display:grid;grid-template-columns:minmax(340px,460px) minmax(0,1fr);gap:18px;align-items:start}
.maintenance-panel{background:#fff;border:1px solid #dce8f4;border-radius:16px;padding:22px;box-shadow:0 8px 24px #16375a09}
.maintenance-panel h2{font-size:19px;margin:0 0 5px;color:#173b60}.maintenance-panel>p{color:#65809d;margin:0 0 18px}
.maintenance-form{display:grid;grid-template-columns:1fr 1fr;gap:14px}.maintenance-form label{display:flex;flex-direction:column;gap:6px;color:#365677;font-weight:700;font-size:13px}
.maintenance-form label.wide,.maintenance-form .wide{grid-column:1/-1}.maintenance-form input,.maintenance-form select,.maintenance-form textarea{width:100%;min-height:44px;border:1px solid #d2e1ef;border-radius:9px;padding:10px 12px;color:#183b5d;background:#fff;font:inherit}
.maintenance-form textarea{min-height:82px;resize:vertical}.maintenance-staff-list{border:1px solid #d2e1ef;border-radius:9px;padding:8px 10px;max-height:150px;overflow:auto;display:grid;gap:4px}.maintenance-staff-option{display:flex!important;flex-direction:row!important;align-items:center;gap:9px!important;font-weight:500!important;padding:6px}.maintenance-staff-option input{width:16px!important;min-width:16px!important;min-height:16px!important;padding:0!important}.maintenance-due-panel{background:#fff8e9;border:1px solid #f3c778;border-radius:14px;padding:0;margin:0 0 14px;color:#794a00;overflow:hidden}.maintenance-due-heading{min-height:54px;box-sizing:border-box;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 16px;cursor:pointer;list-style:none}.maintenance-due-heading::-webkit-details-marker{display:none}.maintenance-due-heading::marker{content:""}.maintenance-due-heading strong{display:block;margin:0;font-size:13px}.maintenance-due-heading small{display:block;margin-top:3px;color:#8c671e;font-size:11px}.maintenance-due-toggle{width:9px;height:9px;flex:none;margin:0 3px 4px;border-right:2px solid #9c6c20;border-bottom:2px solid #9c6c20;transform:rotate(45deg);transition:transform .15s}.maintenance-due-panel[open] .maintenance-due-toggle{margin-bottom:-4px;transform:rotate(225deg)}.maintenance-due-panel strong{display:block;margin-bottom:8px}.maintenance-due-list{display:flex;gap:8px;flex-wrap:wrap;margin:0 12px 12px;padding:10px 0 0;border-top:1px solid #f2dfbd;max-height:190px;overflow-y:auto;overscroll-behavior:contain}.maintenance-due-list a{display:block;background:#fff;border:1px solid #ecc16c;border-radius:9px;padding:8px 11px;color:#714400;text-decoration:none}.maintenance-due-list small{display:block;color:#8c671e;margin-top:2px}.maintenance-room-list{border:1px solid #d2e1ef;border-radius:9px;padding:8px 10px;max-height:170px;overflow:auto;display:grid;gap:3px}.maintenance-room-option{display:flex!important;flex-direction:row!important;align-items:center;gap:9px!important;padding:6px}.maintenance-room-option[hidden]{display:none!important}.maintenance-room-option input{width:16px!important;min-width:16px!important;min-height:16px!important;padding:0!important}.maintenance-room-health{border:1px solid #d9e7f4;background:#f7fbff;border-radius:10px;padding:12px;color:#355675;grid-column:1/-1}.maintenance-form input:focus,.maintenance-form select:focus,.maintenance-form textarea:focus{outline:2px solid #99cdf7;border-color:#1683cf}
.maintenance-building-list{display:grid;gap:3px;max-height:170px;overflow:auto;border:1px solid #d2e1ef;border-radius:9px;padding:8px 10px}.maintenance-building-option{display:flex!important;flex-direction:row!important;align-items:center;gap:9px!important;padding:7px}.maintenance-building-option input{width:16px!important;min-width:16px!important;min-height:16px!important;padding:0!important}
.maintenance-feedback{color:#a52626;font-weight:700;margin:10px 0}.maintenance-item{border:1px solid #e1eaf3;border-radius:12px;padding:15px;margin-top:10px;display:grid;grid-template-columns:1fr auto;gap:8px}
.maintenance-item strong{color:#15395a}.maintenance-item-title{color:inherit;text-decoration:none}.maintenance-item-title:hover{text-decoration:underline;text-underline-offset:3px}.maintenance-item small{color:#66819b;display:block;margin-top:5px}.maintenance-status{display:inline-block;padding:5px 9px;border-radius:99px;background:#e7f3ff;color:#1374bc;font-weight:700;font-size:12px}.maintenance-status.in_progress{background:#fff1d9;color:#9b6400}.maintenance-status.pending_review{background:#f1eaff;color:#7041a3}.maintenance-status.completed{background:#e5f7ed;color:#1b8051}.maintenance-status.cancelled{background:#f3f4f6;color:#6b7280}
.maintenance-item-actions{display:flex;align-items:flex-start;gap:8px}.maintenance-detail-link{display:inline-flex;align-items:center;gap:6px;padding:7px 10px;border:1px solid #dce8f4;border-radius:8px;background:#f8fbfe;color:#286d9e;font-size:12px;font-weight:700;text-decoration:none;white-space:nowrap}.maintenance-detail-link:hover{background:#edf7ff;border-color:#b6d7ef}
.maintenance-result{margin-top:8px;color:#35516d;white-space:pre-wrap}.maintenance-cancel{border:1px solid #f1c4c4;background:#fff;color:#b83232;border-radius:8px;padding:7px 10px;cursor:pointer;margin-top:8px}.maintenance-empty{padding:26px;color:#69839c;text-align:center}.maintenance-room-filter{display:flex;flex-wrap:wrap;align-items:end;gap:10px;margin:0 0 14px}.maintenance-room-filter label{display:grid;gap:6px;flex:1 1 240px;color:#365677;font-size:13px;font-weight:700}.maintenance-room-filter select{min-height:42px;max-width:100%;padding:8px 11px;border:1px solid #d2e1ef;border-radius:9px;background:#fff;color:#183b5d;font:inherit}.maintenance-room-filter .button{min-height:42px}.maintenance-pagination{display:flex;justify-content:space-between;gap:10px;align-items:center;margin-top:18px;color:#68809a;font-size:13px}.maintenance-pagination a{color:#147fc5;font-weight:700;text-decoration:none}.maintenance-pagination strong{color:#274869}
.maintenance-layout{grid-template-columns:minmax(330px,.72fr) minmax(0,1.48fr);gap:20px}.maintenance-panel{min-width:0;padding:24px;background:linear-gradient(180deg,#fff 0%,#fcfdff 100%);border-radius:18px;box-shadow:0 12px 32px #14395d0b}.maintenance-panel h2{font-size:18px;letter-spacing:-.01em}.maintenance-panel>p{font-size:13px;line-height:1.65}.maintenance-form{gap:16px}.maintenance-form label{font-size:12px;letter-spacing:.01em}.maintenance-form input,.maintenance-form select,.maintenance-form textarea,.maintenance-room-filter select{border-color:#d6e3f0;border-radius:11px;transition:border-color .15s,box-shadow .15s}.maintenance-form input:focus,.maintenance-form select:focus,.maintenance-form textarea:focus,.maintenance-room-filter select:focus{outline:0;border-color:#4aa1dc;box-shadow:0 0 0 3px #1683cf1c}.maintenance-building-list,.maintenance-room-list,.maintenance-staff-list{border-color:#dce7f2;border-radius:11px;background:#fbfdff}.maintenance-building-option,.maintenance-room-option,.maintenance-staff-option{border-radius:8px;transition:background .12s}.maintenance-building-option:hover,.maintenance-room-option:hover,.maintenance-staff-option:hover{background:#edf6fd}.maintenance-room-option[hidden]{display:none!important}.maintenance-room-health{border-radius:11px;line-height:1.6}.maintenance-form>.button{min-height:48px;border-radius:12px;box-shadow:0 5px 14px #1683cf20}.maintenance-room-filter{padding:12px;border:1px solid #e8eff6;border-radius:12px;background:#f8fbfe}.maintenance-item{position:relative;grid-template-columns:minmax(0,1fr) auto;gap:12px;margin-top:12px;padding:17px 18px;background:#fff;border-color:#e3ebf4;border-radius:14px;box-shadow:0 4px 14px #153b5a06;transition:transform .15s,border-color .15s,box-shadow .15s}.maintenance-item:hover{transform:translateY(-1px);border-color:#b9d9ef;box-shadow:0 9px 22px #153b5a0b}.maintenance-item>div:first-child>strong{display:inline-flex;align-items:center;flex-wrap:wrap;gap:8px;font-size:14px}.maintenance-item-title{font-weight:750}.maintenance-item small{font-size:12px;line-height:1.55}.maintenance-status{white-space:nowrap}.maintenance-item-actions{align-items:center;justify-content:flex-end;flex-wrap:wrap}.maintenance-detail-link{padding:8px 11px;border-radius:9px;background:#f7fbff}.maintenance-cancel{margin:0;padding:8px 11px;border-radius:9px;font-weight:700}.maintenance-empty{border:1px dashed #cfdeeb;border-radius:12px;background:#f8fbfe}
@media(max-width:960px){.maintenance-layout{grid-template-columns:1fr}}@media(max-width:600px){.maintenance-form{grid-template-columns:1fr}.maintenance-panel{padding:16px}}
.maintenance-filter-grid{display:grid;grid-template-columns:repeat(3,minmax(140px,1fr));gap:11px}.maintenance-filter-grid label{display:grid;min-width:0;gap:6px;color:#365677;font-size:11px;font-weight:700}.maintenance-filter-grid select,.maintenance-filter-grid input{width:100%;min-width:0;min-height:40px;padding:8px 10px;border:1px solid #d6e3f0;border-radius:9px;background:#fff;color:#294761;font:inherit}.maintenance-filter-grid select:focus,.maintenance-filter-grid input:focus{outline:0;border-color:#4aa1dc;box-shadow:0 0 0 3px #1683cf1c}.maintenance-filter-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}.maintenance-filter-actions .button{min-height:39px}.maintenance-room-filter{display:block}.maintenance-room-filter .maintenance-filter-grid label{flex:initial}@media(max-width:720px){.maintenance-filter-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:460px){.maintenance-filter-grid{grid-template-columns:1fr}}
.maintenance-pagination-links{display:flex;align-items:center;gap:5px}.maintenance-pagination-links a,.maintenance-pagination-links>span{display:grid;min-width:32px;height:32px;place-items:center;padding:0 8px;border:1px solid #dce6ef;border-radius:8px;background:#fff;color:#294761;font-size:12px;font-weight:600;text-decoration:none}.maintenance-pagination-links .current{border-color:#147fc5;background:#147fc5;color:#fff}.maintenance-pagination-links .ellipsis{min-width:18px;border-color:transparent;background:transparent}.maintenance-pagination-links [aria-disabled="true"]{opacity:.45}@media(max-width:620px){.maintenance-pagination{align-items:flex-start;flex-direction:column}.maintenance-pagination-links{max-width:100%;flex-wrap:wrap}}</style>
<style>
.maintenance-form :is(.maintenance-choice-group, .maintenance-room-field) { min-width: 0; }
.maintenance-choice-group { margin: 0; padding: 0; border: 0; }
.maintenance-field-label { display: block; margin-bottom: 6px; padding: 0; color: #365677; font-size: 12px; font-weight: 700; }
.maintenance-form label[for="maintenance-create-campus"] { margin-bottom: 6px; }
.maintenance-building-option[hidden], .maintenance-staff-option[hidden] { display: none !important; }
.maintenance-list-hint { padding: 5px 6px; color: #61788f; font-size: 12px; }
.maintenance-form :is(.maintenance-building-option, .maintenance-room-option, .maintenance-staff-option):has(input:checked) {
    background: #e8f4fe;
    color: #164875;
}
.maintenance-form input[type="checkbox"] { accent-color: #127cc5; }
.maintenance-floor-options, .maintenance-picker-actions { display: flex; gap: 6px; }
.maintenance-floor-options { flex-wrap: wrap; margin-bottom: 7px; }
.maintenance-picker-actions { flex-wrap: wrap; margin: -2px 0 2px; }
.maintenance-room-field .maintenance-field-label { margin-bottom: 0; }
.maintenance-floor-options button, .maintenance-picker-actions button {
    min-height: 36px;
    padding: 5px 10px;
    border: 1px solid #caddee;
    border-radius: 8px;
    background: #fff;
    color: #24618e;
    font-size: 12px;
    font-weight: 650;
    cursor: pointer;
}
.maintenance-floor-options button:hover:not(:disabled), .maintenance-picker-actions button:hover:not(:disabled) { background: #edf7ff; border-color: #85bce5; }
.maintenance-floor-options button[aria-pressed="true"], .maintenance-floor-options button[aria-pressed="true"]:hover:not(:disabled) {
    background: #146ea9;
    border-color: #146ea9;
    color: #fff;
}
.maintenance-floor-options button:disabled, .maintenance-picker-actions button:disabled { opacity: .55; cursor: default; }
.maintenance-floor-options button:focus-visible, .maintenance-picker-actions button:focus-visible { outline: 2px solid #147fc5; outline-offset: 2px; }
.maintenance-room-health { padding: 0; overflow: hidden; }
.maintenance-summary-header {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 4px 8px;
    padding: 10px 12px;
    background: #ecf6ff;
    color: #254f73;
}
.maintenance-summary-header h3 { margin: 0; font-size: 13px; color: #173b60; }
.maintenance-summary-header span { font-size: 11px; font-weight: 650; }
.maintenance-summary-rooms { display: grid; max-height: 198px; margin: 0; padding: 0 12px; overflow-y: auto; list-style: none; }
.maintenance-summary-rooms li { display: grid; gap: 2px; padding: 9px 0; font-size: 12px; overflow-wrap: anywhere; }
.maintenance-summary-rooms li + li { border-top: 1px solid #dce8f3; }
.maintenance-summary-room-heading { display: flex; align-items: center; flex-wrap: wrap; gap: 3px 8px; }
.maintenance-summary-room-heading strong { color: #173b60; }
.maintenance-summary-rooms small { color: #526e89; font-size: 11px; }
.maintenance-summary-due { padding: 1px 6px; border-radius: 6px; background: #ffedcb; color: #714300; font-size: 10px; font-weight: 700; }
</style>
@endpush

@php
$maintenanceRoomClientData = [];
$maintenanceCreateCampuses = $maintenanceBuildings->pluck('campus')->filter()->unique('id')->sortBy('name', SORT_NATURAL)->values();
foreach ($maintenanceRooms as $room) {
    $maintenanceRoomClientData[(string) $room->id] = [
        'days' => $room->days_since_maintenance,
        'overdue' => $room->days_overdue,
        'due' => $room->maintenance_due,
        'last' => $room->last_maintenance_at?->format('d/m/Y'),
    ];
}
@endphp

@section('content')
<section class="page-title-row"><div><p class="eyebrow">KẾ HOẠCH PHÒNG HỌC</p><h1>Lịch bảo trì phòng</h1><p>Đặt ca kiểm tra định kỳ cho từng phòng và theo dõi kết quả của nhân viên.</p></div><a class="button button-secondary" href="{{ url('/admin/pages/schedule') }}">← Lịch phân công</a></section>
<div data-schedule-delay-alerts data-url="{{ url('/api/admin/schedule-delay-alerts') }}">
    @include('admin.partials.schedule-delay-alerts')
</div>
@php($roomsDue = $maintenanceRooms->where('maintenance_due', true))
@if($roomsDue->isNotEmpty())
<details class="maintenance-due-panel" aria-label="Phòng đến hạn bảo trì">
    <summary class="maintenance-due-heading"><span><strong>{{ $roomsDue->count() }} phòng đang đến hạn hoặc cần bảo trì</strong><small>Nhấn để xem lịch bảo trì từng phòng.</small></span><i class="maintenance-due-toggle" aria-hidden="true"></i></summary>
    <div class="maintenance-due-list">@foreach($roomsDue as $room)<a href="{{ url('/admin/pages/maintenance') }}?room_id={{ $room->id }}">{{ $room->locationLabel() }} · {{ $room->name }}<small>{{ $room->days_since_maintenance === null ? 'Chưa có lần bảo trì hoàn tất' : $room->days_since_maintenance.' ngày từ lần gần nhất'.($room->days_overdue > 0 ? ' · quá hạn '. $room->days_overdue . ' ngày' : ($room->maintenance_due ? ' · đến hạn hôm nay' : '')) }} · chu kỳ {{ $room->maintenance_interval_days }} ngày</small></a>@endforeach</div>
</details>
@endif
<div class="maintenance-layout">
    @if($currentUser->canAccessPermission('maintenance.create'))
    <section class="maintenance-panel"><h2>Tạo ca bảo trì</h2><p>Chọn các phòng trong cùng một cơ sở, sau đó phân công nhân viên và đặt lịch.</p>
        <form class="maintenance-form" id="maintenance-form">
            <div class="wide">
                <label for="maintenance-create-campus">Cơ sở *</label>
                <select id="maintenance-create-campus" name="campus_id" data-maintenance-create-campus required @disabled($maintenanceCreateCampuses->isEmpty())>
                    @if($selectedCampusId === null || $maintenanceCreateCampuses->isEmpty())
                        <option value="">{{ $maintenanceCreateCampuses->isEmpty() ? 'Chưa có cơ sở có phòng' : 'Chọn cơ sở' }}</option>
                    @endif
                    @foreach($maintenanceCreateCampuses as $campus)
                        <option value="{{ $campus->id }}" @selected($selectedCampusId === $campus->id)>{{ $campus->name }}</option>
                    @endforeach
                </select>
            </div>
            <fieldset class="wide maintenance-choice-group">
                <legend class="maintenance-field-label">Dãy / tòa nhà *</legend>
                <div class="maintenance-building-list">
                    @foreach($maintenanceBuildings as $building)
                        <label class="maintenance-building-option" data-campus="{{ $building->campus_id }}" hidden>
                            <input type="checkbox" value="{{ $building->id }}" data-maintenance-building disabled>{{ $building->name }}
                        </label>
                    @endforeach
                    <span class="maintenance-list-hint" data-maintenance-building-empty>Chọn cơ sở để xem tòa nhà.</span>
                </div>
            </fieldset>
            <div class="wide maintenance-room-field">
                @include('admin.partials.maintenance-room-picker', ['floorControlId' => 'maintenance-create-floor', 'quickSelection' => true])
            </div>
            <fieldset class="wide maintenance-choice-group maintenance-staff-field">
                <legend class="maintenance-field-label">Nhân viên phụ trách *</legend>
                <div class="maintenance-staff-list">
                    @foreach($maintenanceStaff as $member)
                        <label class="maintenance-staff-option" hidden>
                            <input type="checkbox" name="staff_ids[]" value="{{ $member->id }}" data-campuses="{{ $member->campuses->pluck('id')->implode(',') }}" disabled>{{ $member->name }}
                        </label>
                    @endforeach
                    <span class="maintenance-list-hint" data-maintenance-staff-empty>Chọn cơ sở để xem nhân viên.</span>
                </div>
            </fieldset>
            <label>Chu kỳ bảo trì (ngày) *<input name="maintenance_interval_days" type="number" min="30" max="3650" value="365" required></label>
            <label>Ngày bảo trì *<input name="starts_on" type="date" required></label>
            <section class="maintenance-room-health wide" id="maintenance-room-health" aria-labelledby="maintenance-summary-title" hidden>
                <div class="maintenance-summary-header">
                    <h3 id="maintenance-summary-title" data-maintenance-summary-count>Phòng đã chọn</h3>
                    <span data-maintenance-summary-interval></span>
                </div>
                <ul class="maintenance-summary-rooms" data-maintenance-summary-rooms></ul>
            </section>
            <label class="wide">Nội dung bảo trì *<input name="title" maxlength="160" placeholder="Ví dụ: Kiểm tra máy chiếu và âm thanh" required></label>
            <label class="wide">Hướng dẫn / hạng mục kiểm tra<textarea name="instructions" maxlength="3000" placeholder="Các thiết bị cần kiểm tra, lưu ý khi bảo trì..."></textarea></label>
            <p class="maintenance-feedback wide" id="maintenance-feedback" role="alert" hidden></p>
            <button class="button button-primary wide" type="submit">＋ Tạo ca bảo trì</button>
        </form>
    </section>
    @endif
    <section class="maintenance-panel"><h2>Lịch sử bảo trì theo phòng</h2><p>Lọc theo phòng để xem các lần bảo trì và kết quả đã ghi nhận.</p>
        <form method="get" class="maintenance-room-filter">
            <div class="maintenance-filter-grid">
                <label>Từ ngày<input type="date" name="date_from" value="{{ $maintenanceFilters['date_from'] ?? '' }}"></label>
                <label>Đến ngày<input type="date" name="date_to" value="{{ $maintenanceFilters['date_to'] ?? '' }}"></label>
                @if($selectedCampusId === null)
                    <label>Cơ sở
                        <select name="history_campus_id">
                            <option value="">Tất cả cơ sở</option>
                            @foreach($campuses as $campus)
                                <option value="{{ $campus->id }}" @selected((string) ($maintenanceFilters['history_campus_id'] ?? '') === (string) $campus->id)>{{ $campus->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <label>Tòa nhà
                    <select name="building_id">
                        <option value="">Tất cả tòa nhà</option>
                        @foreach($maintenanceFilterBuildings as $building)
                            <option value="{{ $building->id }}" data-campus="{{ $building->campus_id }}" @selected((string) ($maintenanceFilters['building_id'] ?? '') === (string) $building->id)>{{ $building->campus?->name }} · {{ $building->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Tầng
                    <select name="floor">
                        <option value="">Tất cả tầng</option>
                        @foreach($maintenanceRooms->whereNotNull('floor')->unique('floor')->sortBy('floor') as $room)
                            <option value="{{ $room->floor }}" @selected((string) ($maintenanceFilters['floor'] ?? '') === (string) $room->floor)>{{ $room->floorLabel() }}</option>
                        @endforeach
                        @if($maintenanceRooms->contains(fn ($room) => $room->floor === null) || ($maintenanceFilters['floor'] ?? null) === 'unknown')
                            <option value="unknown" @selected(($maintenanceFilters['floor'] ?? null) === 'unknown')>Chưa khai báo tầng</option>
                        @endif
                    </select>
                </label>
                <label>Phòng
                    <select name="room_id">
                        <option value="">Tất cả phòng</option>
                        @foreach($maintenanceRooms as $room)
                            <option value="{{ $room->id }}" data-campus="{{ $room->building->campus_id }}" data-building="{{ $room->building_id }}" data-floor="{{ $room->floor ?? 'unknown' }}" @selected((string) ($maintenanceFilters['room_id'] ?? '') === (string) $room->id)>{{ $room->locationLabel() }} · {{ $room->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Nhân viên
                    <select name="staff_id">
                        <option value="">Tất cả nhân viên</option>
                        @foreach($maintenanceFilterStaff as $member)
                            <option value="{{ $member->id }}" @selected((string) ($maintenanceFilters['staff_id'] ?? '') === (string) $member->id)>{{ $member->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Trạng thái
                    <select name="status">
                        <option value="">Tất cả trạng thái</option>
                        @foreach(['scheduled' => 'Đã lên lịch', 'in_progress' => 'Đang thực hiện', 'pending_review' => 'Chờ xác nhận', 'completed' => 'Đã hoàn thành', 'cancelled' => 'Đã hủy'] as $value => $label)
                            <option value="{{ $value }}" @selected(($maintenanceFilters['status'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="maintenance-filter-actions">
                <button class="button button-primary" type="submit"><i class="fa-solid fa-filter" aria-hidden="true"></i> Lọc lịch</button>
                @if(collect($maintenanceFilters)->filter(fn ($value) => $value !== null)->isNotEmpty())<a class="button button-secondary" href="{{ url('/admin/pages/maintenance') }}">Xóa bộ lọc</a>@endif
            </div>
        </form>
        <p>{{ $maintenanceVisits->total() }} lần bảo trì phù hợp bộ lọc.</p>
        @forelse($maintenanceVisits as $visit)
        <article class="maintenance-item" id="maintenance-{{ $visit->id }}">
            <div><strong><a class="maintenance-item-title" href="{{ url('/admin/pages/maintenance-detail?visit='.$visit->id) }}">{{ $visit->title }}</a></strong> <span class="maintenance-status {{ $visit->status }}">{{ ['scheduled' => 'Đã lên lịch', 'in_progress' => 'Đang thực hiện', 'pending_review' => 'Chờ xác nhận', 'completed' => 'Đã xác nhận hoàn thành', 'cancelled' => 'Đã hủy'][$visit->status] ?? $visit->status }}</span>
                <small>{{ $visit->locationLabel() }}</small>
                <small>@if($visit->starts_at->format('H:i:s') === '00:00:00' && $visit->ends_at->format('H:i:s') >= '23:59:59'){{ $visit->starts_at->format('d/m/Y') }} · Cả ngày @else{{ $visit->starts_at->format('d/m/Y H:i') }} – {{ $visit->ends_at->format('H:i') }} @endif · {{ $visit->staffMembers->pluck('name')->join(', ') ?: $visit->staff?->name }}</small>
            </div>
            <div class="maintenance-item-actions"><a class="maintenance-detail-link" href="{{ url('/admin/pages/maintenance-detail?visit='.$visit->id) }}"><i class="fa-regular fa-eye" aria-hidden="true"></i> Xem chi tiết</a>@if($visit->status === 'scheduled' && $currentUser->canAccessPermission('maintenance.cancel'))<button type="button" class="maintenance-cancel" data-cancel-maintenance="{{ $visit->id }}">Hủy ca</button>@endif</div>
        </article>
        @empty<p class="maintenance-empty">Chưa có ca bảo trì nào trong phạm vi này.</p>@endforelse
        @if($maintenanceVisits->hasPages())
        <nav class="maintenance-pagination" aria-label="Trang lịch bảo trì">
            <span>Hiển thị {{ $maintenanceVisits->firstItem() }}–{{ $maintenanceVisits->lastItem() }} / {{ $maintenanceVisits->total() }} ca bảo trì</span>
            <div class="maintenance-pagination-links">
                @if($maintenanceVisits->onFirstPage())<span aria-disabled="true" aria-label="Trang trước">&lsaquo;</span>@else<a href="{{ $maintenanceVisits->previousPageUrl() }}" rel="prev" aria-label="Trang trước">&lsaquo;</a>@endif
                @include('shared.pagination-pages', ['paginator' => $maintenanceVisits])
                @if($maintenanceVisits->hasMorePages())<a href="{{ $maintenanceVisits->nextPageUrl() }}" rel="next" aria-label="Trang sau">&rsaquo;</a>@else<span aria-disabled="true" aria-label="Trang sau">&rsaquo;</span>@endif
            </div>
        </nav>
        @endif
    </section>
</div>
@endsection

@section('scripts')

<script>window.HELPDESK_MAINTENANCE_ROOMS = @json($maintenanceRoomClientData);</script>
<script src="{{ url('/admin/assets/js/maintenance-room-picker.js?v=20261210-quick-select') }}"></script>
<script src="{{ url('/admin/assets/js/maintenance.js?v=20261210-staff-campus') }}"></script>
@endsection
