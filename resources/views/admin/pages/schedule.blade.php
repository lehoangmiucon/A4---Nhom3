@extends('admin.layouts.app')

@section('title')
Lịch phân công · Helpdesk trường học
@endsection

@push('styles')
<style>.maintenance-room-list{border:1px solid #d2e1ef;border-radius:9px;padding:7px;max-height:130px;overflow:auto;display:grid;gap:2px}.maintenance-room-option{display:flex!important;align-items:center;gap:7px!important;padding:4px;font-weight:500!important}.maintenance-room-option[hidden]{display:none!important}.maintenance-room-option input{width:15px!important;min-width:15px!important;min-height:15px!important;padding:0!important}.maintenance-staff-list{border:1px solid #d2e1ef;border-radius:9px;padding:8px 10px;max-height:130px;overflow:auto;display:grid;gap:4px}.maintenance-staff-option{display:flex!important;flex-direction:row!important;align-items:center;gap:8px!important;font-weight:500!important;padding:4px}.maintenance-staff-option input{width:16px!important;min-width:16px!important;min-height:16px!important;padding:0!important}</style>
<link rel="stylesheet" href="{{ url('/admin/assets/css/calendar-overflow.css?v=20261202-status1') }}">
<link rel="stylesheet" href="{{ url('/admin/assets/css/schedule-availability.css?v=20261202-availability1') }}">
<link rel="stylesheet" href="{{ url('/admin/assets/css/maintenance-modal.css?v=20261221-calendar-form1') }}">
<link rel="stylesheet" href="{{ url('/admin/assets/css/maintenance-room-picker.css?v=20261211-multi-floor') }}">
@endpush

@section('content')
<section class="page-title-row">
                    <div>
                        <p class="eyebrow">ĐIỀU PHỐI CÔNG VIỆC</p>
                        <h1>Lịch phân công kỹ thuật</h1>
                        <p>Sắp xếp thời gian xử lý và phân công phiếu cho nhân viên kỹ thuật.</p>
                    </div>@if($currentUser->canAccessPermission('maintenance.view'))<a class="button button-secondary" href="{{ url('/admin/pages/maintenance') }}">Lịch bảo trì phòng</a>@endif @if($currentUser->canAccessPermission('ticket.assign'))<button class="button button-primary" type="button" data-open-assignment>＋ Phân công phiếu</button>@endif
                </section>
                <div data-schedule-delay-alerts data-url="{{ url('/api/admin/schedule-delay-alerts') }}">
                    @include('admin.partials.schedule-delay-alerts')
                </div>
                <section class="summary-strip">
                    <div class="summary-tile"><span>Lịch hôm nay</span><strong>{{ $scheduleCounts['today'] }}</strong></div>
                    <div class="summary-tile"><span>Chưa phân công</span><strong style="color:#bd821e">{{ $scheduleCounts['unassigned'] }}</strong></div>
                    <div class="summary-tile"><span>Nhân viên kỹ thuật</span><strong>{{ $scheduleCounts['staff'] }}</strong></div>
                    <div class="summary-tile"><span>Đã hoàn thành hôm nay</span><strong style="color:#26946c">{{ $scheduleCounts['completed_today'] }}</strong></div>
                </section>
                <section class="panel calendar-panel">
                    <div class="calendar-toolbar schedule-toolbar">
                        <div class="calendar-navigation"><button class="calendar-arrow" type="button" data-calendar-prev aria-label="Th&#225;ng tr&#432;&#7899;c">‹</button><button class="button button-secondary today-button" type="button">H&#244;m nay</button><button class="calendar-arrow" type="button" data-calendar-next aria-label="Th&#225;ng sau">›</button></div>
                        <h2 class="section-heading calendar-month-title">Tháng {{ \App\Support\VietnamTime::now()->month }} năm {{ \App\Support\VietnamTime::now()->year }}</h2>
                        <div class="calendar-tools"><div class="staff-filter" data-staff-filter><i class="fa-solid fa-user" aria-hidden="true"></i><select aria-label="Lọc theo nhân viên">
                                    <option value="">Tất cả nhân viên</option>@foreach($staffMembers as $staffMember)<option value="{{ $staffMember->name }}">{{ $staffMember->name }}</option>@endforeach
                                </select></div>
                            <div class="staff-filter category-filter" data-category-filter><i class="fa-solid fa-tag" aria-hidden="true"></i><select aria-label="Lọc theo danh mục báo cáo">
                                    <option value="">Tất cả danh mục lỗi</option>@foreach($categories as $category)<option value="{{ $category->id }}" data-color="{{ $category->color }}">{{ $category->name }}</option>@endforeach
                                </select></div>
                            <div class="staff-filter status-filter" data-status-filter><i class="fa-solid fa-list-check" aria-hidden="true"></i><select aria-label="Lọc theo trạng thái phiếu">
                                    <option value="">Tất cả trạng thái</option>@foreach($statusLabels as $statusValue => $statusLabel)<option value="{{ $statusValue }}">{{ $statusLabel }}</option>@endforeach
                                </select></div>
                            <div class="calendar-tabs"><input type="radio" name="calendar-view" id="view-month" checked><label for="view-month">Th&#225;ng</label><input type="radio" name="calendar-view" id="view-week"><label for="view-week">Tu&#7847;n</label><input type="radio" name="calendar-view" id="view-day"><label for="view-day">Ng&#224;y</label></div>
                        </div>
                    </div>
                    <div class="month-scroll-viewport"><div class="month-grid month-head"><span>T2</span><span>T3</span><span>T4</span><span>T5</span><span>T6</span><span>T7</span><span>CN</span></div>@php($monthStart = \App\Support\VietnamTime::now()->startOfMonth())
                    @php($calendarStart = $monthStart->copy()->startOfWeek(1))
                    <div class="month-grid month-days" data-time-zone="{{ \App\Support\VietnamTime::ZONE }}">
                        @for($dayOffset = 0; $dayOffset < 42; $dayOffset++)
                            @php($calendarDate=$calendarStart->copy()->addDays($dayOffset))
                            <div class="day-cell {{ $calendarDate->month !== $monthStart->month ? 'muted-day' : '' }} {{ $calendarDate->isToday() ? 'today-cell' : '' }}" data-date="{{ $calendarDate->toDateString() }}"><span class="day-number {{ $calendarDate->isToday() ? 'today-number' : '' }}">{{ $calendarDate->day }}</span>@if($calendarDate->gte(\App\Support\VietnamTime::today()) && $currentUser->canAccessPermission('ticket.assign'))<button class="day-schedule-add" type="button" data-day-add>＋ Xếp lịch</button>@endif
                                @foreach($schedules->filter(fn ($item) => $item->starts_at->isSameDay($calendarDate)) as $schedule)
                                <div class="cal-event category-event" style="--category-color: {{ $schedule->ticket->category?->color ?? '#64748B' }}" data-category-color="{{ $schedule->ticket->category?->color ?? '#64748B' }}" data-category-id="{{ $schedule->ticket->category_id ?? '' }}" data-ticket-status="{{ $schedule->ticket->status }}" data-ticket-id="{{ $schedule->ticket_id }}" data-schedule-id="{{ $schedule->id }}" data-duration-minutes="{{ $schedule->ends_at ? (int) $schedule->starts_at->diffInMinutes($schedule->ends_at) : 60 }}" data-schedule-status="{{ $schedule->status }}" data-staff-id="{{ $schedule->staff_id }}" data-staff-name="{{ $schedule->staff->name }}" data-category-name="{{ $schedule->ticket->category?->name ?? 'Chưa phân loại' }}"><time class="event-time">{{ $schedule->starts_at->format('H:i') }}</time><strong class="event-title">{{ $schedule->ticket->ticket_number }} · {{ $schedule->ticket->room?->code }}</strong><small class="event-meta">{{ $schedule->ticket->category?->name ?? 'Chưa phân loại' }} · {{ $schedule->staff->name }}</small></div>
                                @endforeach
                            </div>
                            @endfor
                    </div>
                    </div>
                    <script type="application/json" id="schedule-event-data">@json($scheduleEvents)</script>
                    <script type="application/json" id="maintenance-event-data">@json($maintenanceCalendarEvents)</script>
                    <div class="calendar-legend" aria-label="Màu theo danh mục lỗi">@forelse($categories as $category)<span><i class="legend-color" style="background:{{ $category->color ?? '#64748B' }}"></i>{{ $category->name }}</span>@empty<span>Chưa có danh mục lỗi.</span>@endforelse</div>
                    <dialog class="calendar-modal" id="calendar-modal" aria-labelledby="calendar-modal-date" data-can-assign="{{ $currentUser->canAccessPermission('ticket.assign') ? '1' : '0' }}" data-can-cancel="{{ $currentUser->canAccessPermission('schedule.cancel') ? '1' : '0' }}" data-can-maintenance-create="{{ $currentUser->canAccessPermission('maintenance.create') ? '1' : '0' }}">
                        <header class="modal-head"><span class="modal-calendar-icon"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i></span>
                            <form method="dialog"><button class="modal-close" aria-label="&#272;&#243;ng">×</button></form>
                        </header>
                        <h2 id="calendar-modal-date" data-modal-date>Ch&#7885;n m&#7897;t ng&#224;y</h2>
                        <div class="modal-event-list" data-modal-events></div>
                        <p class="modal-empty" data-modal-empty hidden>Ng&#224;y n&#224;y ch&#432;a c&#243; l&#7883;ch x&#7917; l&#253;. B&#7841;n c&#243; th&#7875; x&#7871;p l&#7883;ch m&#7899;i.</p>
                        <section class="modal-assignment" data-modal-assignment hidden>
                            <div class="modal-assignment-heading"><span><i class="fa-solid fa-users-gear" aria-hidden="true"></i></span>
                                <div>
                                    <h3>Ph&#226;n c&#244;ng nh&#226;n vi&#234;n k&#7929; thu&#7853;t</h3>
                                    <p>Ch&#7885;n phi&#7871;u, ng&#432;&#7901;i ph&#7909; tr&#225;ch v&#224; th&#7901;i gian d&#7921; ki&#7871;n.</p>
                                </div>
                            </div>
                            <div class="modal-assignment-grid"><label class="form-item"><span>Phi&#7871;u s&#7921; c&#7889; <b>*</b></span><select id="modal-ticket" required>
                                        <option value="">Ch&#7885;n phi&#7871;u s&#7921; c&#7889;</option>
                                        @foreach($tickets as $ticketOption)
                                            @php($ticketRoomName = $ticketOption->room?->name ?: ($ticketOption->room_label ?: ($ticketOption->room?->code ?: 'Chưa xác định phòng')))
                                            <option value="{{ $ticketOption->id }}" data-campus-id="{{ $ticketOption->campus_id }}" data-category-id="{{ $ticketOption->category_id }}" data-ticket-number="{{ $ticketOption->ticket_number }}" data-ticket-title="{{ $ticketOption->title }}" data-room-name="{{ $ticketRoomName }}" data-category-name="{{ $ticketOption->category?->name }}" data-category-color="{{ $ticketOption->category?->color }}">{{ $ticketOption->ticket_number }} &#183; {{ $ticketOption->title }} &#8212; {{ $ticketOption->category?->name }} &#183; {{ $ticketRoomName }}</option>
                                        @endforeach
                                    </select></label><label class="form-item"><span>Nh&#226;n vi&#234;n k&#7929; thu&#7853;t <b>*</b></span><select id="modal-technician" required disabled>
                                        <option value="">Vui l&#242;ng ch&#7885;n phi&#7871;u tr&#432;&#7899;c</option>@foreach($staffMembers as $staffOption)<option value="{{ $staffOption->id }}" data-category-ids='@json($staffOption->categories->pluck("id"))' data-campus-ids='@json($staffOption->campuses->pluck("id"))'>{{ $staffOption->name }}</option>@endforeach
                                    </select></label><label class="form-item modal-note-field"><span>Gi&#7901; b&#7855;t &#273;&#7847;u <b>*</b></span><input id="modal-assignment-time" type="time" required></label><label class="form-item modal-note-field"><span>Thời lượng dự kiến <b>*</b></span><select id="modal-assignment-duration" required>@for($minutes = 15; $minutes <= 480; $minutes += 15)<option value="{{ $minutes }}" @selected($minutes === 60)>{{ $minutes }} phút</option>@endfor</select></label><label class="form-item modal-note-field"><span>Ghi ch&#250; ph&#226;n c&#244;ng <b>*</b></span><input id="modal-assignment-note" maxlength="2000" required placeholder="N&#7897;i dung c&#7847;n chu&#7849;n b&#7883; tr&#432;&#7899;c khi ki&#7875;m tra"></label></div>
                            <div class="staff-availability" data-calendar-availability role="status" aria-live="polite"></div>
                            <p class="modal-assignment-feedback" data-modal-feedback role="alert" hidden></p>
                        </section>
                        <section class="modal-assignment" data-modal-maintenance hidden>
                            <div class="modal-assignment-heading"><span><i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i></span><div><h3>Phân công bảo trì phòng</h3><p>Chọn tòa nhà, phòng và người phụ trách. Lịch áp dụng cho cả ngày đã chọn.</p></div></div>
                            <form id="calendar-maintenance-form"><div class="modal-assignment-grid">
                                <label class="form-item maintenance-building-field"><span>Dãy / tòa nhà *</span><select data-maintenance-building required><option value="">Chọn dãy / tòa nhà</option>@foreach($maintenanceBuildings as $building)<option value="{{ $building->id }}">{{ $building->campus?->name }} · {{ $building->name }}</option>@endforeach</select></label>
                                <div class="form-item maintenance-room-field">
                                    @include('admin.partials.maintenance-room-picker', ['floorControlId' => 'calendar-maintenance-floor', 'showCampus' => true])
                                </div>
                                <div class="form-item maintenance-staff-field"><span>Nhân viên kỹ thuật *</span><div class="maintenance-staff-list">@foreach($maintenanceStaff as $member)<label class="maintenance-staff-option"><input type="checkbox" name="staff_ids[]" value="{{ $member->id }}" data-campuses="{{ $member->campuses->pluck('id')->implode(',') }}">{{ $member->name }}</label>@endforeach<p class="maintenance-staff-empty" data-maintenance-staff-empty>Chọn phòng để xem nhân viên phù hợp.</p></div></div>
                                <label class="form-item"><span>Chu kỳ bảo trì (ngày) *</span><input name="maintenance_interval_days" type="number" min="30" max="3650" value="365" required></label>
                                <label class="form-item modal-note-field"><span>Nội dung bảo trì *</span><input name="title" maxlength="160" required placeholder="Ví dụ: Kiểm tra máy chiếu và âm thanh"></label>
                                <label class="form-item modal-note-field"><span>Hướng dẫn / hạng mục kiểm tra</span><textarea name="instructions" maxlength="3000" rows="3" placeholder="Các thiết bị cần kiểm tra..."></textarea></label>
                            </div><p class="modal-assignment-feedback" data-maintenance-feedback role="alert" hidden></p></form>
                        </section>
                        <footer class="calendar-modal-footer" data-modal-details-actions>
                            <form method="dialog"><button class="button button-secondary">&#272;&#243;ng</button></form><button class="button button-primary" type="button" data-modal-add @if(! $currentUser->canAccessPermission('ticket.assign')) hidden @endif>＋ Phân công phiếu</button><button class="button button-secondary" type="button" data-modal-open-maintenance @if(! $currentUser->canAccessPermission('maintenance.create')) hidden @endif>＋ Bảo trì phòng</button>
                        </footer>
                        <footer class="calendar-modal-footer" data-modal-maintenance-actions hidden><button class="button button-secondary" type="button" data-maintenance-back>Quay lại</button><button class="button button-secondary" type="button" data-maintenance-switch-assignment>Chuyển sang phân công phiếu</button><button class="button button-primary" type="submit" form="calendar-maintenance-form" @if(! $currentUser->canAccessPermission('maintenance.create')) hidden @endif>Lưu lịch bảo trì</button></footer>
                        <footer class="calendar-modal-footer" data-modal-assignment-actions hidden><button class="button button-danger" type="button" data-modal-cancel-schedule hidden>H&#7911;y l&#7883;ch</button><button class="button button-secondary" type="button" data-modal-cancel>Quay l&#7841;i</button><button class="button button-secondary" type="button" data-modal-switch-maintenance @if(! $currentUser->canAccessPermission('maintenance.create')) hidden @endif>Chuyển sang bảo trì</button><button class="button button-primary" type="button" data-modal-save disabled @if(! $currentUser->canAccessPermission('ticket.assign')) hidden @endif>L&#432;u ph&#226;n c&#244;ng</button></footer>
                    </dialog>
@endsection

@section('scripts')
<script src="{{ url('/admin/assets/js/schedule-availability.js?v=20261211-vn-time') }}"></script>
<script src="{{ url('/admin/assets/js/calendar-modal.js?v=20261221-assignment-action1') }}"></script>
<script src="{{ url('/admin/assets/js/maintenance-room-picker.js?v=20261211-multi-floor') }}"></script>
<script src="{{ url('/admin/assets/js/calendar-maintenance.js?v=20261221-staff-empty1') }}"></script>
@endsection
