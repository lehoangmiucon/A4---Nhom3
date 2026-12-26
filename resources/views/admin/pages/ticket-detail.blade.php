@extends('admin.layouts.app')

@section('title', 'Chi tiết phiếu · Helpdesk')
@section('content_class', 'ticket-detail-page')

@push('styles')
<link rel="stylesheet" href="{{ url('/admin/assets/css/schedule-availability.css?v=20261202-availability1') }}">
@endpush

@section('content')
@include('shared.partials.evidence-retention')
@php
$workflowEvents = $ticket->logs->sortBy([['created_at', 'asc'], ['id', 'asc']])->values();
if ($workflowEvents->isEmpty() || $workflowEvents->last()->to_status !== $ticket->status) {
$workflowEvents->push((object) [
'id' => 'current-'.$ticket->id,
'to_status' => $ticket->status,
'created_at' => $ticket->updated_at,
'user' => null,
'note' => null,
]);
}
$workflowStatusClasses = ['new' => 'wait', 'assigned' => 'received', 'in_progress' => 'progress', 'resolved' => 'review', 'closed' => 'done', 'reopened' => 'reopened', 'rejected' => 'rejected'];
$workflowSteps = [
['status' => 'new', 'title' => 'Gửi sự cố', 'description' => 'Báo cáo được tạo', 'icon' => 'fa-inbox'],
['status' => 'assigned', 'title' => 'Tiếp nhận & phân công', 'description' => 'Quản lý giao nhân viên', 'icon' => 'fa-user-check'],
['status' => 'in_progress', 'title' => 'Đang xử lý', 'description' => 'Nhân viên kiểm tra, sửa chữa', 'icon' => 'fa-screwdriver-wrench'],
['status' => 'resolved', 'title' => 'Chờ xác nhận', 'description' => 'Quản lý kiểm tra kết quả', 'icon' => 'fa-clipboard-check'],
['status' => 'closed', 'title' => 'Đã đóng', 'description' => 'Hoàn tất phiếu sự cố', 'icon' => 'fa-circle-check'],
];
$workflowPosition = match ($ticket->status) {
'assigned', 'reopened' => 1,
'in_progress' => 2,
'resolved' => 3,
'closed' => 4,
default => 0,
};
$workflowCurrentLabel = $ticket->status === 'reopened'
? 'Đang xử lý lại'
: ($statusLabels[$ticket->status] ?? $ticket->status);
$workflowCurrentClass = $workflowStatusClasses[$ticket->status] ?? 'wait';
@endphp

@php
$currentSchedule = $ticket->schedules
    ->where('status', '!=', 'cancelled')
    ->whereNull('cancelled_at')
    ->sortByDesc('starts_at')
    ->first();
$overdueInProgress = $ticket->status === 'in_progress'
    && $currentSchedule?->ends_at
    && $currentSchedule->ends_at->isPast();
$canCloseOverdue = $ticket->status === 'in_progress'
    && $currentSchedule?->status === 'acknowledged'
    && $currentSchedule->ends_at?->isPast();
$currentScheduleDuration = $currentSchedule?->starts_at && $currentSchedule?->ends_at
    && $currentSchedule->ends_at->gt($currentSchedule->starts_at)
        ? (int) $currentSchedule->starts_at->diffInMinutes($currentSchedule->ends_at)
        : 60;
$assignmentScheduledAt = $overdueInProgress
    ? \App\Support\VietnamTime::now()->addHour()->format('Y-m-d\\TH:i')
    : $currentSchedule?->starts_at?->format('Y-m-d\\TH:i');
@endphp

<section class="page-title-row">
    <div>
        <p class="eyebrow">PHIẾU SỰ CỐ · {{ $ticket->created_at->setTimezone(\App\Support\VietnamTime::ZONE)->format('d/m/Y H:i') }}</p>
        <h1>{{ $ticket->title }}</h1>
        <p><a class="ticket-code" href="incidents">{{ $ticket->ticket_number }}</a> <span class="status-badge ticket-status ticket-status-{{ str_replace('_', '-', $ticket->status) }}">{{ $statusLabels[$ticket->status] ?? $ticket->status }}</span></p>
    </div>
    <div class="title-actions">
        @if(isset($knowledgeSource) && $currentUser->canAccessPermission('knowledge.review'))
            <a class="button button-secondary" href="{{ url('/admin/pages/knowledge').'?review='.$knowledgeSource->id }}">Kho tri thức · {{ $knowledgeSource->statusLabel() }} →</a>
        @endif
        <a class="button button-secondary" href="incidents"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Danh sách phiếu</a>
        @if(in_array($ticket->status, ['new', 'reopened', 'assigned'], true))
        <a class="button button-danger" href="#reject-ticket-panel"><i class="fa-solid fa-ban" aria-hidden="true"></i> Từ chối phiếu</a>
        @endif
        @if($ticket->status === 'rejected')
        <a class="button button-primary" href="#reopen-rejected-ticket"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Khôi phục phiếu</a>
        @endif
        @if(in_array($ticket->status, ['new', 'reopened', 'assigned'], true))
        <a class="button button-primary" href="schedule"><i class="fa-solid fa-calendar-plus" aria-hidden="true"></i> Tiếp nhận &amp; phân công</a>
        @elseif($ticket->status === 'resolved')
        @if($ticket->repairAttachments->isEmpty())
        <a class="button button-primary" href="ticket-review?ticket={{ $ticket->id }}"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i> Kiểm tra kết quả</a>
        @endif
        @endif
    </div>
</section>

<p class="api-feedback" id="admin-ticket-error" role="status" aria-live="polite" hidden></p>

        @if($ticket->assignee || in_array($ticket->status, ['new', 'reopened', 'assigned'], true))
        <article class="panel detail-panel assignment-panel assignment-panel-top">
            <p class="eyebrow">PHÂN CÔNG</p>
            <h2 class="section-heading">{{ $ticket->assignee ? 'Thông tin nhân viên xử lý' : 'Phân công nhân viên' }}</h2>

            @if($ticket->assignee)
            <div class="assignment-current">
                <span class="assignment-avatar">{{ mb_strtoupper(mb_substr($ticket->assignee->name, 0, 2)) }}</span>
                <div class="assignment-person"><strong>{{ $ticket->assignee->name }}</strong><span>Nhân viên kỹ thuật được phân công</span><span>{{ $ticket->assignee->email }}</span></div>
                <span class="assignment-status ticket-status ticket-status-{{ str_replace('_', '-', $ticket->status) }}">{{ $ticket->status === 'resolved' ? 'Chờ xác nhận' : ($ticket->status === 'closed' ? 'Đã hoàn thành' : ($ticket->status === 'in_progress' ? 'Đang xử lý' : ($currentSchedule ? 'Đã phân công' : 'Chờ xếp lịch'))) }}</span>
                <div class="assignment-schedule"><i class="fa-regular fa-calendar" aria-hidden="true"></i><span><small>Lịch xử lý</small><strong>{{ $currentSchedule?->starts_at?->format('d/m/Y · H:i') ?? 'Chưa xếp lịch' }}</strong></span></div>
                @if($currentSchedule?->note)<p class="assignment-note">{{ $currentSchedule->note }}</p>@endif
            </div>
            @endif

            @if((in_array($ticket->status, ['new', 'reopened', 'assigned'], true) || $overdueInProgress) && $currentUser->canAccessPermission('ticket.assign'))
            <form class="role-form assignment-form" action="#" method="post" data-api-endpoint="/api/admin/tickets/{id}/assign" data-require-complete-assignment data-current-staff-id="{{ $ticket->assigned_to_id ?? '' }}" data-current-staff-name="{{ $ticket->assignee?->name ?? '' }}" data-ticket-number="{{ $ticket->ticket_number }}">
                <input type="hidden" name="schedule_id" value="{{ $currentSchedule?->id }}">
                <p class="assignment-form-title">{{ $overdueInProgress ? 'Đổi nhân viên hoặc xếp lại lịch quá giờ' : ($ticket->assignee ? 'Cập nhật phân công hoặc lịch xử lý' : 'Chọn nhân viên và lịch xử lý') }}</p>
                @if($overdueInProgress)<p class="assignment-help">Phiếu vẫn đang xử lý nhưng lịch cũ đã quá giờ. Lưu thay đổi sẽ tạo lịch mới và giữ lịch cũ trong lịch sử.</p>@endif
                <label class="form-item assignment-staff-field"><span><i class="fa-solid fa-user-gear" aria-hidden="true"></i> Nhân viên kỹ thuật <b>*</b></span><select name="staff_id" required>
                        <option value="">Chọn nhân viên</option>
                        @foreach($staffMembers as $staffMember)
                        <option value="{{ $staffMember->id }}" @selected($ticket->assigned_to_id === $staffMember->id)>{{ $staffMember->name }}</option>
                        @endforeach
                    </select></label>
                @if($staffMembers->isEmpty())
                <p class="assignment-no-staff">Chưa có nhân viên nào được gán danh mục <strong>{{ $ticket->category?->name ?? $ticket->equipment_label }}</strong>. <a href="team#technicians">Cập nhật chuyên môn nhân viên</a></p>
                @endif
                <label class="form-item assignment-date-field"><span><i class="fa-regular fa-calendar" aria-hidden="true"></i> Thời gian xử lý <b>*</b></span><input id="assignment-scheduled-at" type="datetime-local" name="scheduled_at" value="{{ $assignmentScheduledAt }}" required><small class="assignment-help">Vui lòng chọn đầy đủ ngày và giờ xử lý.</small></label>
                <label class="form-item"><span>Thời lượng dự kiến <b>*</b></span><select name="duration_minutes" required>
                    @for($minutes = 15; $minutes <= 480; $minutes += 15)
                    <option value="{{ $minutes }}" @selected($currentScheduleDuration === $minutes)>{{ $minutes }} phút</option>
                    @endfor
                </select><small class="assignment-help">Hệ thống chừa thêm 15 phút giữa hai lịch.</small></label>
                <div class="staff-availability" data-assignment-availability role="status" aria-live="polite"></div>
                <label class="form-item assignment-note-field"><span><i class="fa-regular fa-pen-to-square" aria-hidden="true"></i> Ghi chú phân công <b>*</b></span><textarea name="note" maxlength="2000" required placeholder="Nội dung cần chuẩn bị trước khi xử lý">{{ $currentSchedule?->note }}</textarea></label>
                <div class="assignment-form-actions">
                    <small><i class="fa-regular fa-bell" aria-hidden="true"></i> Nhân viên sẽ nhận thông báo khi cập nhật phân công.</small>
                    <button class="button button-primary" type="submit" disabled><i class="fa-regular fa-floppy-disk" aria-hidden="true"></i> {{ $ticket->assignee ? 'Lưu thay đổi phân công' : 'Tiếp nhận và phân công' }}</button>
                </div>
                <p class="api-feedback" data-api-feedback role="status" aria-live="polite" hidden></p>
            </form>
            @endif
            @if($canCloseOverdue && $currentUser->canAccessPermission('ticket.close'))
            <form class="role-form ticket-overdue-close-form" action="#" method="post" data-api-endpoint="/api/admin/tickets/{id}/close" data-confirm="Đóng phiếu đang xử lý quá hạn này? Nhân viên và người báo sự cố sẽ nhận được thông báo." data-success-message="Đã đóng phiếu quá hạn và lưu lý do vào lịch sử." data-reload-on-success="true">
                <p class="assignment-form-title">Đóng phiếu quá hạn</p>
                <p class="assignment-help">Quản lý có thể đóng trực tiếp phiếu quá hạn. Ghi rõ lý do để lưu vào lịch sử và thông báo cho nhân viên cùng người báo sự cố.</p>
                <label class="form-item"><span>Lý do đóng phiếu <b>*</b></span><textarea name="note" maxlength="2000" required placeholder="Ghi rõ kết quả xác minh hoặc lý do đóng phiếu"></textarea></label>
                <button class="button button-danger full-button" type="submit"><i class="fa-solid fa-lock" aria-hidden="true"></i> Đóng phiếu quá hạn</button>
                <p class="api-feedback" data-api-feedback role="status" aria-live="polite" hidden></p>
            </form>
            @endif
        </article>
        @endif

<section class="workflow-panel" aria-label="Tiến trình xử lý phiếu">
    <div class="workflow-panel-heading">

        <span class="workflow-current workflow-current-{{ $workflowCurrentClass }} ticket-status ticket-status-{{ str_replace('_', '-', $ticket->status) }}"><i class="fa-solid fa-circle" aria-hidden="true"></i>{{ $workflowCurrentLabel }}</span>
    </div>
    @if($ticket->status === 'rejected')
    <p class="assignment-no-staff">Phiếu này đã bị từ chối. Quản lí có thể xem lý do bên dưới hoặc khôi phục nếu từ chối nhầm.</p>
    @else
    <ol class="workflow-process-steps">
        @foreach($workflowSteps as $index => $step)
        @php
        $stepState = $index < $workflowPosition ? 'done' : ($index===$workflowPosition ? 'current' : 'pending' );
            $stepTitle=$ticket->status === 'reopened' && $index === 1 ? 'Mở lại xử lý' : $step['title'];
            $stepDescription = $ticket->status === 'reopened' && $index === 1 ? 'Cần tiếp tục xử lý sự cố' : $step['description'];
            @endphp
            <li class="workflow-process-step is-{{ $stepState }} ticket-status-{{ str_replace('_', '-', $stepState === 'current' ? $ticket->status : $step['status']) }}">
                <span class="workflow-process-marker"><i class="fa-solid {{ $step['icon'] }}" aria-hidden="true"></i></span>
                <span class="workflow-process-copy"><strong>{{ $stepTitle }}</strong><small>{{ $stepDescription }}</small></span>
                @if($stepState === 'current')<span class="workflow-process-tag">Hiện tại</span>@endif
            </li>
            @endforeach
    </ol>
    @endif
</section>

@php
[$stateIcon, $stateTitle, $stateMessage, $stateStyle] = match ($ticket->status) {
'assigned' => ['fa-circle-check', 'Phiếu đã được tiếp nhận', $ticket->assignee ? 'Đã phân công cho '.$ticket->assignee->name.' xử lý sự cố.' : 'Phiếu đang chờ phân công nhân viên kỹ thuật.', 'received'],
'in_progress' => ['fa-screwdriver-wrench', 'Phiếu đang được xử lý', 'Nút Hoàn thành hoặc Mở lại sẽ xuất hiện sau khi nhân viên gửi kết quả sửa chữa để quản lý xác nhận.', 'progress'],
'resolved' => ['fa-clipboard-check', 'Nhân viên đã gửi kết quả', 'Phiếu đang chờ quản lý kiểm tra và xác nhận hoàn thành.', 'resolved'],
'closed' => ['fa-circle-check', 'Phiếu đã hoàn tất', 'Quản lý đã xác nhận kết quả xử lý sự cố.', 'closed'],
'reopened' => ['fa-rotate-left', 'Phiếu đã được mở lại', 'Cần tiếp tục phân công nhân viên để xử lý phần chưa đạt.', 'reopened'],
default => ['fa-clock', 'Phiếu đang chờ tiếp nhận', 'Quản lý cần tiếp nhận và phân công nhân viên kỹ thuật.', 'new'],
};
if ($ticket->status === 'rejected') {
$stateIcon = 'fa-ban';
$stateTitle = 'Phiếu đã bị từ chối';
$reasonLabel = ['spam' => 'Spam/quảng cáo', 'false_report' => 'Thông tin không có thật', 'duplicate' => 'Báo cáo trùng lặp', 'other' => 'Lý do khác'][$ticket->rejection_reason] ?? 'Không xác định';
$stateMessage = 'Lý do: '.$reasonLabel.'. '.($ticket->rejection_note ?? '');
$stateStyle = 'rejected';
}
if ($ticket->status === 'assigned') {
$stateTitle = $ticket->assignee
? ($currentSchedule ? 'Đã tiếp nhận và xếp lịch' : 'Đã tiếp nhận · Chưa xếp lịch')
: 'Đã tiếp nhận · Chưa phân công';
$stateMessage = $ticket->assignee
? 'Nhân viên phụ trách: '.$ticket->assignee->name.($currentSchedule ? ' · Lịch xử lý: '.$currentSchedule->starts_at->format('d/m/Y H:i') : ' · Cần xếp lịch xử lý.')
: 'Phiếu đã được tiếp nhận nhưng chưa có nhân viên phụ trách.';
}
@endphp
<aside class="ticket-state-notice state-{{ $stateStyle }} ticket-status-{{ str_replace('_', '-', $ticket->status) }}" role="status">
    <span class="ticket-state-icon"><i class="fa-solid {{ $stateIcon }}" aria-hidden="true"></i></span>
    <span><strong>{{ $stateTitle }}</strong><small>{{ $stateMessage }}</small></span>
</aside>

<div class="ticket-evidence-comparison" aria-label="Ảnh minh chứng sự cố">
    <article class="panel detail-panel evidence-card report-evidence-card">
        <div class="evidence-heading">
            <span class="evidence-heading-icon"><i class="fa-solid fa-camera" aria-hidden="true"></i></span>
            <div class="evidence-heading-copy">
                <p class="eyebrow">KHI GỬI BÁO CÁO</p>
                <h2 class="section-heading">Ảnh minh chứng của sinh viên</h2>
                <small>Hình ảnh ban đầu về tình trạng sự cố · {{ $ticket->reportAttachments->count() }} ảnh</small>
            </div>
        </div>
        @if($ticket->reportAttachments->isNotEmpty())
        <div class="ticket-attachments evidence-card-attachments">
            @foreach($ticket->reportAttachments as $attachment)
            <a class="js-image-preview" href="{{ $attachment->url }}" title="{{ $attachment->original_name }}"><img src="{{ $attachment->url }}" alt="Ảnh sinh viên gửi: {{ $attachment->original_name }}"><span><i class="fa-solid fa-magnifying-glass-plus" aria-hidden="true"></i> Xem ảnh</span></a>
            @endforeach
        </div>
        @else
        <p class="evidence-empty">{{ $ticket->evidence_purged_at ? 'Ảnh cũ đã hết thời hạn lưu trữ và được xóa.' : 'Sinh viên không đính kèm ảnh khi gửi báo cáo.' }}</p>
        @endif
    </article>

    <article class="panel detail-panel evidence-card repair-evidence-panel">
        <div class="evidence-heading">
            <span class="evidence-heading-icon"><i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i></span>
            <div class="evidence-heading-copy">
                <p class="eyebrow">SAU KHI XỬ LÝ</p>
                <h2 class="section-heading">Ảnh minh chứng của nhân viên</h2>
                <small>Kết quả sửa chữa gửi quản lý kiểm tra · {{ $ticket->repairAttachments->count() }} ảnh</small>
            </div>
        </div>
        @if($ticket->repairAttachments->isNotEmpty())
        <div class="ticket-attachments evidence-card-attachments repair-evidence-attachments">
            @foreach($ticket->repairAttachments as $attachment)
            <a class="js-image-preview" href="{{ $attachment->url }}" title="{{ $attachment->original_name }}"><img src="{{ $attachment->url }}" alt="Ảnh nhân viên sửa chữa: {{ $attachment->original_name }}"><span><i class="fa-solid fa-magnifying-glass-plus" aria-hidden="true"></i> Xem ảnh</span></a>
            @endforeach
        </div>
        @else
        <p class="evidence-empty">{{ $ticket->evidence_purged_at ? 'Ảnh cũ đã hết thời hạn lưu trữ và được xóa.' : 'Nhân viên chưa gửi ảnh minh chứng sửa chữa.' }}</p>
        @endif
        @if($ticket->status !== 'resolved' && $staffTicketNote)
            @include('admin.partials.ticket-staff-note')
        @endif
    </article>
</div>

<section class="two-column detail-columns">
    <div>
        <article class="panel detail-panel">
            <p class="eyebrow">THÔNG TIN SỰ CỐ</p>
            <h2 class="section-heading">Mô tả vấn đề</h2>
            @include('shared.incident-brief')
            <div class="detail-facts ticket-issue-facts">
                <div><small>Danh mục lỗi</small><strong>{{ $ticket->category?->name ?? $ticket->equipment_label }}</strong></div>
                <div><small>Địa điểm</small><strong>{{ $ticket->room?->building?->name ?? $ticket->building_label }} · {{ $ticket->room?->name ?? $ticket->room_label }}</strong></div>
                <div><small>Mức độ ưu tiên</small><strong><span class="status-badge priority-badge priority-{{ $ticket->priority }}">{{ $ticket->priority_label }}</span></strong></div>
            </div>
        </article>

        <article class="panel detail-panel">
            <p class="eyebrow">NGƯỜI BÁO</p>
            <div class="person-profile">
                <span class="mini-avatar av-blue" style="width:40px;height:40px;font-size:12px">{{ mb_strtoupper(mb_substr($ticket->reporter?->name ?? $ticket->reporter_name, 0, 2)) }}</span>
                <span><strong>{{ $ticket->reporter?->name ?? $ticket->reporter_name }}</strong><small>{{ $ticket->reporter?->role === 'teacher' ? 'Giáo viên · báo cáo ưu tiên cao' : 'Người gửi sự cố' }}</small><small>{{ $ticket->reporter?->email ?? $ticket->reporter_email }}</small></span>
            </div>
            <div class="detail-facts single-fact">
                <div><small>Số điện thoại</small><strong>{{ $ticket->reporter_phone ?: '—' }}</strong></div>
                <div><small>Kênh gửi</small><strong>Cổng người dùng</strong></div>
            </div>
        </article>
    </div>

    <div>


        @if(in_array($ticket->status, ['new', 'assigned', 'reopened'], true) && $currentUser->canAccessPermission('ticket.reject'))
        <article class="panel detail-panel ticket-review-actions" id="reject-ticket-panel">
            <p class="eyebrow">QUẢN LÍ PHIẾU KHÔNG HỢP LỆ</p>
            <h2 class="section-heading">Từ chối phiếu spam hoặc phiếu ảo</h2>
            <p>Phiếu sẽ được đóng, gỡ phân công và lưu lý do vào nhật ký. Người gửi sẽ nhận được thông báo. Chỉ từ chối khi nhân viên chưa xác nhận lịch xử lý.</p>
            <form class="role-form ticket-rework-form" action="#" method="post" data-api-endpoint="/api/admin/tickets/{{ $ticket->id }}/reject" data-confirm="Bạn có chắc muốn từ chối và đóng phiếu này? Người gửi sẽ nhận được lý do." data-success-message="Đã từ chối phiếu và lưu vào nhật ký thao tác." data-reload-on-success="true">
                <label class="form-item"><span>Lý do từ chối <b>*</b></span><select name="reason" required><option value="">Chọn lý do</option><option value="spam">Spam/quảng cáo</option><option value="false_report">Phiếu ảo / thông tin không có thật</option><option value="duplicate">Báo cáo trùng lặp</option><option value="other">Lý do khác</option></select></label>
                <label class="form-item"><span>Ghi chú gửi người báo <b>*</b></span><textarea name="note" maxlength="2000" required placeholder="Nêu ngắn gọn căn cứ từ chối để người gửi hiểu rõ"></textarea></label>
                <button class="button button-danger full-button" type="submit"><i class="fa-solid fa-ban" aria-hidden="true"></i> Từ chối và đóng phiếu</button>
                <p class="api-feedback" data-api-feedback role="status" aria-live="polite" hidden></p>
            </form>
        </article>
        @elseif($ticket->status === 'rejected' && $currentUser->canAccessPermission('ticket.reopen'))
        <article class="panel detail-panel ticket-review-actions" id="reopen-rejected-ticket">
            <p class="eyebrow">KHÔI PHỤC PHIẾU</p>
            <h2 class="section-heading">Mở lại để tiếp tục xử lý</h2>
            <p>Lý do từ chối được giữ trong nhật ký. Phiếu sẽ quay về trạng thái chờ tiếp nhận và người báo nhận được thông báo.</p>
            <form class="role-form ticket-rework-form" action="#" method="post" data-api-endpoint="/api/admin/tickets/{{ $ticket->id }}/reopen" data-confirm="Khôi phục phiếu này để tiếp tục xử lý?" data-success-message="Đã khôi phục phiếu." data-reload-on-success="true">
                <label class="form-item"><span>Lý do khôi phục <b>*</b></span><textarea name="note" maxlength="2000" required placeholder="Ví dụ: Đã xác minh đây là sự cố có thật"></textarea></label>
                <button class="button button-primary full-button" type="submit"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Khôi phục phiếu</button>
                <p class="api-feedback" data-api-feedback role="status" aria-live="polite" hidden></p>
            </form>
        </article>
        @endif

        @if($ticket->status === 'resolved')
        <article class="panel detail-panel ticket-review-actions" id="ticket-rework-panel">
            <p class="eyebrow">QUẢN LÝ XÁC NHẬN</p>
            <h2 class="section-heading">Kết quả sửa chữa</h2>
            @include('admin.partials.ticket-staff-note')
            @if($ticket->repairAttachments->isNotEmpty())
            <p>Kiểm tra ghi chú và ảnh minh chứng. Xác nhận để đóng phiếu, hoặc ghi rõ nội dung cần làm lại bên dưới.</p>
            @if($currentUser->canAccessPermission('ticket.close'))
<form class="ticket-close-inline-form" action="#" method="post" data-api-endpoint="/api/admin/tickets/{id}/close" data-success-message="Đã xác nhận hoàn thành và đóng phiếu.">
                <button class="button button-primary" type="submit"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Xác nhận hoàn thành</button>
                <p class="api-feedback" data-api-feedback role="status" aria-live="polite" hidden></p>
            </form>
            @endif
            @if($currentUser->canAccessPermission('ticket.reopen'))
<form class="role-form ticket-rework-form" action="#" method="post" data-api-endpoint="/api/admin/tickets/{id}/reopen" data-success-message="Đã yêu cầu nhân viên tiếp tục xử lý.">
                <p class="assignment-help">Ghi rõ phần chưa đạt. Lý do này sẽ lưu vào lịch sử phiếu và gửi cho nhân viên được phân công.</p>
                <label class="form-item"><span>Yêu cầu nhân viên làm lại</span><textarea name="note" maxlength="2000" placeholder="Mô tả phần chưa đạt để nhân viên tiếp tục xử lý" aria-describedby="rework-note-error"></textarea><small class="field-validation-error" id="rework-note-error" role="alert" hidden><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> Vui lòng ghi rõ lý do yêu cầu xử lý lại.</small></label>
                <button class="button button-danger full-button" type="submit"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Yêu cầu xử lý lại</button>
                <p class="api-feedback" data-api-feedback role="status" aria-live="polite" hidden></p>
            </form>
            @endif
            @else
            <p class="assignment-no-staff">Chưa thể xác nhận: nhân viên chưa gửi ảnh minh chứng sửa chữa.</p>
            @endif
        </article>
        @endif

        <article class="panel detail-panel ticket-history-panel">
            <details class="ticket-history-disclosure">
                <summary><span class="ticket-history-summary-label"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Xem l&#7883;ch s&#7917; thao t&#225;c</span><span class="ticket-history-summary-count">{{ $workflowEvents->count() }} c&#7853;p nh&#7853;t</span><i class="fa-solid fa-chevron-down ticket-history-chevron" aria-hidden="true"></i></summary>
                <div class="history-list">
                @forelse($workflowEvents as $log)
                <div class="history-item ticket-status-{{ str_replace('_', '-', $log->to_status) }}">
                    <i></i>
                    <div><strong>{{ $statusLabels[$log->to_status] ?? $log->to_status }}</strong><span>{{ $log->user?->name ?? 'Hệ thống' }}@if($log->note) · {{ $log->note }}@endif</span><small>{{ $log->created_at->setTimezone(\App\Support\VietnamTime::ZONE)->format('d/m/Y H:i') }}</small></div>
                </div>
                @empty
                <p>Chưa có lịch sử trạng thái.</p>
                @endforelse
            </div>
            </details>
        </article>
    </div>

</section>
@endsection

@section('scripts')
<script src="{{ url('/admin/assets/js/schedule-availability.js?v=20261211-vn-time') }}"></script>
<script src="{{ url('/admin/assets/js/api-client.js?v=20261222-forms') }}"></script>
<script>
    const assignmentForm = document.querySelector('.assignment-form');
    assignmentForm?.addEventListener('submit', (event) => {
        const staffSelect = assignmentForm.querySelector('[name="staff_id"]');
        const previousStaffId = assignmentForm.dataset.currentStaffId;
        if (!previousStaffId || staffSelect?.value === previousStaffId) return;

        const nextStaffName = staffSelect?.selectedOptions[0]?.textContent.trim() || 'nhân viên mới';
        const message = `Phiếu ${assignmentForm.dataset.ticketNumber} hiện đang được phân công cho ${assignmentForm.dataset.currentStaffName}. Bạn có chắc muốn chuyển phiếu này sang ${nextStaffName}?`;
        if (!window.confirm(message)) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    const reworkForm = document.querySelector('.ticket-rework-form');
    const reworkNote = reworkForm?.querySelector('[name="note"]');
    const reworkError = reworkForm?.querySelector('#rework-note-error');
    reworkForm?.addEventListener('submit', (event) => {
        if (reworkNote?.value.trim()) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        reworkNote?.classList.add('is-invalid');
        reworkNote?.setAttribute('aria-invalid', 'true');
        if (reworkError) reworkError.hidden = false;
        reworkNote?.focus();
    }, true);
    reworkNote?.addEventListener('input', () => {
        if (!reworkNote.value.trim()) return;
        reworkNote.classList.remove('is-invalid');
        reworkNote.removeAttribute('aria-invalid');
        if (reworkError) reworkError.hidden = true;
    });

    document.querySelector('#assignment-scheduled-at')?.addEventListener('click', function() {
        try {
            this.showPicker();
        } catch (_) {
            this.focus();
        }
    });
</script>
@endsection
