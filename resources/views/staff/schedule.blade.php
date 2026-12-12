<!doctype html>
<html lang="vi">
<head>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>window.HELPDESK_CONFIG={apiEnabled:true,appUrl:@json(url('/')),apiBase:"/api"};</script>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Lịch làm việc · Helpdesk</title>
    @include('shared.favicon')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css" crossorigin="anonymous">
    <link rel="stylesheet" href="assets/css/staff.css?v=20261106-cleanup1">
    <link rel="stylesheet" href="../admin/assets/css/ticket-status.css?v=20261104-status1">
    <link rel="stylesheet" href="../admin/assets/css/role-refresh.css?v=20261209-staff-nav-contrast">
    <link rel="stylesheet" href="assets/css/schedule-week.css?v=20261203-maintenance-photos1">
</head>
<body class="staff-role-page role-page staff-week-page">
<div class="role-shell">
    @include('staff.partials.topbar')
    <main class="role-main staff-schedule">
        <section class="role-welcome staff-week-hero">
            <div>
                <span class="role-kicker">KẾ HOẠCH CÁ NHÂN</span>
                <h1>Lịch làm việc</h1>
                <p>Xem các phiếu được phân công theo từng ngày trong tuần.</p>
            </div>
            <a class="role-button secondary" href="index"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Công việc của tôi</a>
        </section>

        <section class="role-card staff-week-card">
            <div class="staff-week-heading">
                <div>
                    <span class="role-kicker">LỊCH PHÂN CÔNG</span>
                    <h2>Tuần {{ $weekStart->format('d/m') }} – {{ $weekEnd->format('d/m/Y') }}</h2>
                    <p>{{ $schedules->count() }} lịch trong tuần này</p>
                </div>
                <a class="staff-week-today" href="{{ url('/staff/schedule') }}?week={{ \App\Support\VietnamTime::today()->format('Y-m-d') }}"><i class="fa-solid fa-calendar-day" aria-hidden="true"></i> Tuần này</a>
            </div>

            <nav class="staff-week-nav" aria-label="Chuyển tuần">
                <a href="{{ url('/staff/schedule') }}?week={{ $weekDate->copy()->subWeek()->format('Y-m-d') }}" aria-label="Tuần trước"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i><span>Tuần trước</span></a>
                <strong><i class="fa-regular fa-calendar" aria-hidden="true"></i> {{ $weekStart->format('d/m') }} – {{ $weekEnd->format('d/m/Y') }}</strong>
                <a href="{{ url('/staff/schedule') }}?week={{ $weekDate->copy()->addWeek()->format('Y-m-d') }}" aria-label="Tuần sau"><span>Tuần sau</span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
            </nav>

            <p class="api-feedback" id="schedule-load-error" role="status" aria-live="polite" hidden></p>
            <div class="staff-week-grid">
                @php($weekDayNames = ['Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy', 'Chủ Nhật'])
                @foreach($weekDays as $index => $weekDay)
                    @php($date = $weekDay['date'])
                    <section class="staff-week-day {{ $weekDay['is_today'] ? 'is-today' : '' }}" aria-label="{{ $weekDayNames[$index] }} {{ $date->format('d/m/Y') }}">
                        <header class="staff-week-day-heading">
                            <div><strong>{{ $weekDayNames[$index] }}</strong><span>{{ $date->format('d/m') }}</span></div>
                            @if($weekDay['is_today'])<span class="staff-week-today-label">Hôm nay</span>@endif
                        </header>
                        <div class="staff-week-day-events">
                            @forelse($weekDay['schedules'] as $schedule)
                                <a class="staff-week-event" href="ticket-detail?ticket={{ $schedule->ticket_id }}">
                                    <time><i class="fa-regular fa-clock" aria-hidden="true"></i> {{ $schedule->starts_at->format('H:i') }}</time>
                                    <strong>{{ $schedule->ticket->title }}</strong>
                                    <small>{{ $schedule->ticket->ticket_number }}</small>
                                    <small><i class="fa-solid fa-location-dot" aria-hidden="true"></i> {{ $schedule->ticket->room?->building?->name }} · {{ $schedule->ticket->room?->name }}</small>
                                    @if($schedule->note)<small class="staff-week-note">{{ $schedule->note }}</small>@endif
                                    <span class="role-badge ticket-status ticket-status-{{ str_replace('_', '-', $schedule->ticket->status) }}">{{ $statusLabels[$schedule->ticket->status] ?? $schedule->ticket->status }}</span>
                                </a>
                            @empty
                                <p class="staff-week-empty"><i class="fa-regular fa-calendar-check" aria-hidden="true"></i> Chưa có lịch</p>
                            @endforelse
                        </div>
                    </section>
                @endforeach
            </div>
        </section>
        <section class="role-card staff-week-card staff-maintenance-card">
            <div class="staff-week-heading"><div><span class="role-kicker">BẢO TRÌ PHÒNG</span><h2>Ca bảo trì trong tuần</h2><p>{{ $maintenanceWeekVisits->count() }} phòng được giao · Mỗi phòng có tiến độ và kết quả riêng.</p></div></div>
            @forelse($maintenanceWeekVisits as $visit)
                <article class="staff-maintenance-event" id="maintenance-{{ $visit->id }}">
                    <header class="staff-maintenance-event-header">
                        <div class="staff-maintenance-event-main">
                            <span class="staff-maintenance-date"><i class="fa-regular fa-clock" aria-hidden="true"></i> @if($visit->starts_at->format('H:i:s') === '00:00:00' && $visit->ends_at->format('H:i:s') >= '23:59:59'){{ $visit->starts_at->format('d/m/Y') }} · Cả ngày @else{{ $visit->starts_at->format('d/m H:i') }} – {{ $visit->ends_at->format('H:i') }}@endif</span>
                            <h3>{{ $visit->title }}</h3>
                            <p>{{ $visit->campus?->name }} · {{ $visit->building_name }} · {{ $visit->room_name }}</p>
                        </div>
                        <span class="staff-maintenance-status status-{{ $visit->status }}">{{ ['scheduled' => 'Đã lên lịch', 'in_progress' => 'Đang thực hiện', 'pending_review' => 'Chờ quản lý xác nhận', 'completed' => 'Đã xác nhận hoàn thành'][$visit->status] ?? $visit->status }}</span>
                    </header>
                    @if($visit->instructions)<p class="staff-maintenance-copy"><strong>Hướng dẫn</strong>{{ $visit->instructions }}</p>@endif
                    @if($visit->result)<p class="staff-maintenance-copy"><strong>Kết quả đã gửi</strong>{{ $visit->result }}</p>@endif
                    @if($visit->review_note)<p class="staff-maintenance-review-note"><strong>Quản lý yêu cầu làm lại</strong>{{ $visit->review_note }}</p>@endif
                    @if($currentUser->canAccessPermission('work.schedule.acknowledge') && in_array($visit->status, ['scheduled', 'in_progress'], true))
                        <div class="staff-maintenance-form">
                        @if($visit->status === 'in_progress')
                            <label class="staff-maintenance-field">Kết quả bảo trì<textarea data-maintenance-result rows="4" maxlength="3000" required placeholder="Mô tả công việc đã thực hiện và tình trạng sau bảo trì">{{ $visit->result }}</textarea></label>
                            <div class="staff-maintenance-field staff-maintenance-photo-field">
                                <span>Ảnh minh chứng <small>Chọn ít nhất 1, tối đa 5 ảnh</small></span>
                                <input data-maintenance-files type="file" accept="image/*" multiple hidden>
                                <div class="staff-maintenance-upload-controls">
                                    <button class="staff-maintenance-add-photo" type="button" data-maintenance-add>＋ Thêm ảnh</button>
                                    <span data-maintenance-file-count>0/5 ảnh</span>
                                </div>
                                <p class="staff-maintenance-file-feedback" data-maintenance-file-feedback role="status" hidden></p>
                                <div class="staff-maintenance-preview" data-maintenance-preview aria-live="polite" hidden></div>
                            </div>
                        @endif
                        <button class="role-button staff-maintenance-submit" type="button" data-maintenance-status="{{ $visit->status === 'scheduled' ? 'in_progress' : 'pending_review' }}" data-maintenance-id="{{ $visit->id }}">{{ $visit->status === 'scheduled' ? 'Bắt đầu bảo trì' : 'Gửi kết quả cho quản lý xác nhận' }}</button>
                        </div>
                    @endif
                </article>
            @empty
                <p class="staff-week-empty">Chưa có ca bảo trì trong tuần này.</p>
            @endforelse
        </section>
        <footer class="role-footer">Lịch cá nhân · Các thay đổi lịch sẽ được thông báo</footer>
    </main>
</div>
<script>
const maintenanceFilesByInput = new WeakMap();
document.querySelectorAll('[data-maintenance-status]').forEach(button => button.addEventListener('click', async () => {
    const card = button.closest('.staff-maintenance-event');
    const result = card.querySelector('[data-maintenance-result]')?.value.trim() || '';
    const fileInput = card.querySelector('[data-maintenance-files]');
    const files = fileInput ? (maintenanceFilesByInput.get(fileInput) || []) : [];
    if (button.dataset.maintenanceStatus === 'pending_review' && (!result || files.length < 1 || files.length > 5)) {
        alert('Nhập kết quả và chọn ít nhất 1, tối đa 5 ảnh minh chứng.'); return;
    }
    button.disabled = true;
    try {
        const base = new URL(window.HELPDESK_CONFIG.appUrl, location.origin).pathname.replace(/\/+$/, '');
        const body = new FormData();
        body.append('status', button.dataset.maintenanceStatus);
        if (button.dataset.maintenanceStatus === 'pending_review') {
            body.append('result', result);
            files.forEach(file => body.append('attachments[]', file));
        }
        const response = await fetch(base + '/api/staff/maintenance/' + button.dataset.maintenanceId + '/status', {
            method: 'POST', credentials: 'same-origin',
            headers: {'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''},
            body,
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Không thể cập nhật.');
        location.reload();
    } catch (error) { alert(error.message); button.disabled = false; }
}));
document.querySelectorAll('[data-maintenance-files]').forEach(input => {
    const form = input.closest('.staff-maintenance-form');
    const preview = form?.querySelector('[data-maintenance-preview]');
    const addButton = form?.querySelector('[data-maintenance-add]');
    const count = form?.querySelector('[data-maintenance-file-count]');
    const feedback = form?.querySelector('[data-maintenance-file-feedback]');
    if (!preview || !addButton) return;
    let selectedFiles = [];
    maintenanceFilesByInput.set(input, selectedFiles);
    const showFeedback = message => {
        feedback.textContent = message;
        feedback.hidden = !message;
    };
    const renderFiles = () => {
        preview.querySelectorAll('img').forEach(image => URL.revokeObjectURL(image.src));
        preview.replaceChildren();
        preview.hidden = selectedFiles.length === 0;
        count.textContent = selectedFiles.length + '/5 ảnh';
        addButton.disabled = selectedFiles.length >= 5;
        selectedFiles.forEach((file, index) => {
            const item = document.createElement('figure');
            item.className = 'staff-maintenance-preview-item';
            const image = document.createElement('img');
            image.src = URL.createObjectURL(file);
            image.alt = file.name;
            const caption = document.createElement('figcaption');
            caption.textContent = file.name;
            const remove = document.createElement('button');
            remove.className = 'staff-maintenance-remove-photo';
            remove.type = 'button';
            remove.textContent = 'Xóa ảnh';
            remove.setAttribute('aria-label', 'Xóa ảnh ' + file.name);
            remove.addEventListener('click', () => {
                URL.revokeObjectURL(image.src);
                selectedFiles.splice(index, 1);
                maintenanceFilesByInput.set(input, selectedFiles);
                showFeedback('');
                renderFiles();
            });
            item.append(image, caption, remove);
            preview.append(item);
        });
    };
    addButton.addEventListener('click', () => input.click());
    input.addEventListener('change', () => {
        const incoming = Array.from(input.files || []);
        input.value = '';
        let added = 0;
        let rejectedType = false;
        incoming.forEach(file => {
            if (!file.type.startsWith('image/')) {
                rejectedType = true;
                return;
            }
            const duplicate = selectedFiles.some(existing =>
                existing.name === file.name && existing.size === file.size && existing.lastModified === file.lastModified
            );
            if (duplicate || selectedFiles.length >= 5) return;
            selectedFiles.push(file);
            added += 1;
        });
        maintenanceFilesByInput.set(input, selectedFiles);
        if (rejectedType) showFeedback('Chỉ có thể thêm tệp hình ảnh.');
        else if (incoming.length > added && selectedFiles.length === 5) showFeedback('Đã đạt giới hạn 5 ảnh.');
        else showFeedback('');
        renderFiles();
    });
    renderFiles();
});
</script>
<script src="assets/js/staff.js?v=20261106-cleanup1"></script>
</body>
</html>
