@extends('admin.layouts.app')

@section('title', 'Chi tiết ca bảo trì · Helpdesk')

@push('styles')
<style>
.maintenance-detail-page{max-width:1120px;margin:0 auto}.maintenance-detail-page .page-title-row{align-items:center}.maintenance-detail-page .eyebrow{color:#72869b;font-size:11px;font-weight:700;letter-spacing:.06em}.maintenance-detail-page h1{margin:5px 0;color:#173b60;font-size:26px}.maintenance-detail-subtitle{margin:4px 0 0;color:#67809a;font-size:13px;line-height:1.6}.maintenance-detail-status{display:inline-flex;align-items:center;padding:6px 10px;border-radius:99px;background:#e7f3ff;color:#1374bc;font-size:12px;font-weight:700}.maintenance-detail-status.in_progress{background:#fff1d9;color:#9b6400}.maintenance-detail-status.completed{background:#e5f7ed;color:#1b8051}.maintenance-detail-status.cancelled{background:#f3f4f6;color:#6b7280}.maintenance-detail-layout{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(280px,.65fr);gap:16px;align-items:start}.maintenance-detail-panel{padding:22px;background:#fff;border:1px solid #dce8f4;border-radius:14px;box-shadow:0 8px 24px #16375a09}.maintenance-detail-panel h2{margin:0 0 14px;color:#173b60;font-size:17px}.maintenance-detail-facts{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-bottom:20px}.maintenance-detail-fact{padding:12px;border:1px solid #e3edf6;border-radius:10px;background:#f9fcff}.maintenance-detail-fact small,.maintenance-detail-fact strong{display:block}.maintenance-detail-fact small{margin-bottom:5px;color:#7c90a4;font-size:11px}.maintenance-detail-fact strong{color:#365677;font-size:13px;line-height:1.5}.maintenance-detail-room-list{display:grid;gap:8px}.maintenance-detail-room{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px;border:1px solid #e1eaf3;border-radius:10px;background:#fff}.maintenance-detail-room.current{border-color:#81bfe4;background:#f4faff}.maintenance-detail-room strong,.maintenance-detail-room small{display:block}.maintenance-detail-room strong{color:#294b6b;font-size:13px}.maintenance-detail-room small{margin-top:3px;color:#70869d;font-size:11px}.maintenance-detail-block{margin-top:18px;padding-top:16px;border-top:1px solid #edf1f5}.maintenance-detail-block h3{margin:0 0 7px;color:#365677;font-size:13px}.maintenance-detail-block p{margin:0;color:#627d96;font-size:13px;line-height:1.7;white-space:pre-wrap}.maintenance-detail-staff{display:flex;flex-wrap:wrap;gap:7px}.maintenance-detail-staff span{padding:7px 10px;border:1px solid #dce8f4;border-radius:99px;background:#f8fbfe;color:#365677;font-size:12px}.maintenance-detail-timeline{display:grid;gap:12px}.maintenance-detail-timeline div{padding-left:13px;border-left:2px solid #dce8f4}.maintenance-detail-timeline small,.maintenance-detail-timeline strong{display:block}.maintenance-detail-timeline small{color:#8295a8;font-size:11px}.maintenance-detail-timeline strong{margin-top:3px;color:#3f5d7a;font-size:12px}.maintenance-detail-note{margin:14px 0 0;padding:11px 12px;border:1px solid #d8eaf7;border-radius:9px;background:#f5faff;color:#54738f;font-size:12px;line-height:1.6}.maintenance-detail-back{display:inline-flex;align-items:center;gap:7px}.maintenance-progress-panel{margin-top:20px;padding:16px;border:1px solid #cfe4f4;border-radius:12px;background:#f7fbff}.maintenance-progress-panel h2{margin:0 0 8px;color:#173b60;font-size:16px}.maintenance-progress-panel p{margin:0 0 12px;color:#627d96;font-size:13px;line-height:1.6}.maintenance-progress-panel label{display:block;margin-bottom:7px;color:#365677;font-size:12px;font-weight:700}.maintenance-progress-panel textarea{width:100%;min-height:92px;padding:10px 12px;border:1px solid #cddded;border-radius:9px;font:inherit;resize:vertical}.maintenance-progress-actions{display:flex;justify-content:flex-end;margin-top:10px}.maintenance-progress-feedback{margin-top:10px!important;padding:10px;border-radius:8px;background:#fff3f2;color:#a33a30!important}.maintenance-progress-hint{display:block;margin-top:8px;color:#8192a3;font-size:12px}
.maintenance-detail-status.pending_review{background:#f1eaff;color:#7041a3}.maintenance-proof-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:10px;margin-top:10px}.maintenance-proof-grid a{display:block;overflow:hidden;border:1px solid #dce8f4;border-radius:10px}.maintenance-proof-grid a.js-image-preview{cursor:zoom-in}.maintenance-proof-grid img{display:block;width:100%;height:110px;object-fit:cover}.maintenance-review-actions{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;margin-top:10px}.maintenance-review-note{width:100%;min-height:72px;padding:10px;border:1px solid #cddded;border-radius:9px;font:inherit;resize:vertical}.maintenance-review-feedback{margin-top:10px!important;padding:10px;border-radius:8px;background:#fff3f2;color:#a33a30!important}
.maintenance-cancel-button{border-color:#f3c8c3!important;background:#fff!important;color:#b8443a!important}.maintenance-cancel-button:hover{border-color:#e9a8a0!important;background:#fff5f3!important}.maintenance-cancel-button:disabled{opacity:.65;cursor:wait}.maintenance-cancel-feedback{margin:10px 0 0!important;padding:10px;border-radius:8px;background:#fff3f2;color:#a33a30;font-size:12px;line-height:1.5}.maintenance-cancel-feedback[hidden]{display:none}
.maintenance-image-dialog{max-width:min(94vw,1400px);max-height:92vh;padding:48px 12px 12px;border:0;border-radius:12px;background:#14253a;overscroll-behavior:contain}.maintenance-image-dialog::backdrop{background:rgba(9,24,43,.86);overflow:hidden;overscroll-behavior:contain}.maintenance-image-dialog img{display:block;max-width:100%;max-height:calc(92vh - 60px);object-fit:contain;margin:auto}.maintenance-image-dialog button{position:absolute;top:8px;right:10px;width:36px;height:36px;border:0;border-radius:50%;background:#fff;color:#183653;font-size:25px;cursor:pointer}
@media(max-width:800px){.maintenance-detail-layout{grid-template-columns:1fr}.maintenance-detail-facts{grid-template-columns:1fr}.maintenance-detail-page .page-title-row{align-items:flex-start;flex-direction:column;gap:12px}.maintenance-detail-page h1{font-size:22px}}
</style>
@endpush

@section('content')
@php
$visit = $maintenanceVisit;
$statusLabels = ['scheduled' => 'Đã lên lịch', 'in_progress' => 'Đang thực hiện', 'pending_review' => 'Chờ quản lý xác nhận', 'completed' => 'Đã xác nhận hoàn thành', 'cancelled' => 'Đã hủy'];
$allDay = $visit->starts_at->format('H:i:s') === '00:00:00' && $visit->ends_at->format('H:i:s') >= '23:59:59';
$canUpdateMaintenance = $currentUser->canAccessPermission('maintenance.update');
@endphp
<section class="maintenance-detail-page">
    <section class="page-title-row">
        <div>
            <p class="eyebrow">BẢO TRÌ PHÒNG · CHI TIẾT CA</p>
            <h1>{{ $visit->title }}</h1>
            <p class="maintenance-detail-subtitle">{{ $visit->locationLabel() }}</p>
        </div>
        <div class="title-actions"><a class="button button-secondary maintenance-detail-back" href="{{ url('/admin/pages/maintenance#maintenance-'.$visit->id) }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Quay lại lịch bảo trì</a></div>
    </section>

    <div class="maintenance-detail-layout">
        <section class="maintenance-detail-panel">
            <h2>Thông tin ca bảo trì chung</h2>
            <div class="maintenance-detail-facts">
                <div class="maintenance-detail-fact"><small>Trạng thái ca</small><strong><span class="maintenance-detail-status {{ $visit->status }}">{{ $statusLabels[$visit->status] ?? $visit->status }}</span></strong></div>
                <div class="maintenance-detail-fact"><small>Thời gian</small><strong>@if($allDay){{ $visit->starts_at->format('d/m/Y') }} · Cả ngày @else{{ $visit->starts_at->format('d/m/Y H:i') }} – {{ $visit->ends_at->format('H:i') }}@endif</strong></div>
                <div class="maintenance-detail-fact"><small>Số phòng trong đợt</small><strong>{{ $maintenanceBatchVisits->count() }} phòng</strong></div>
            </div>

            <h2>Phòng thuộc ca này</h2>
            <div class="maintenance-detail-room-list">
                @foreach($maintenanceBatchVisits as $batchVisit)
                <a class="maintenance-detail-room {{ $batchVisit->id === $visit->id ? 'current' : '' }}" href="{{ url('/admin/pages/maintenance-detail?visit='.$batchVisit->id) }}" style="text-decoration:none">
                    <div><strong>{{ $batchVisit->building_name }}@if($batchVisit->room) · {{ $batchVisit->room->floorLabel() }}@endif · {{ $batchVisit->room_name }}</strong><small>{{ $batchVisit->title }}</small></div>
                    <span class="maintenance-detail-status {{ $batchVisit->status }}">{{ $statusLabels[$batchVisit->status] ?? $batchVisit->status }}</span>
                </a>
                @endforeach
            </div>

            <div class="maintenance-detail-block"><h3>Nhân viên phụ trách</h3><div class="maintenance-detail-staff">
                @forelse($visit->staffMembers as $member)<span>{{ $member->name }}</span>@empty
                    @if($visit->staff)<span>{{ $visit->staff->name }}</span>@else<span>Chưa có nhân viên</span>@endif
                @endforelse
            </div></div>
            <div class="maintenance-detail-block"><h3>Hướng dẫn / hạng mục kiểm tra</h3><p>{{ $visit->instructions ?: 'Chưa có hướng dẫn được ghi.' }}</p></div>
            <div class="maintenance-detail-block"><h3>Kết quả nhân viên gửi</h3><p>{{ $visit->result ?: 'Nhân viên chưa gửi kết quả.' }}</p>
                @if($visit->attachments->isNotEmpty())<div class="maintenance-proof-grid">@foreach($visit->attachments as $attachment)<a class="js-image-preview" href="{{ $attachment->url }}" title="{{ $attachment->uploader?->name }} · {{ $attachment->created_at?->setTimezone(\App\Support\VietnamTime::ZONE)->format('d/m/Y H:i') }}"><img src="{{ $attachment->url }}" alt="Ảnh minh chứng bảo trì: {{ $attachment->original_name }}"></a>@endforeach</div>@endif
            </div>
            @if($visit->review_note)<div class="maintenance-detail-block"><h3>Yêu cầu kiểm tra lại</h3><p>{{ $visit->review_note }}</p></div>@endif
            @if($canUpdateMaintenance && $visit->status === 'pending_review')
            <section class="maintenance-progress-panel">
                <h2>Quản lý xác nhận kết quả</h2>
                <p>Kiểm tra nội dung và ảnh minh chứng. Chỉ xác nhận hoàn thành khi công việc đạt yêu cầu.</p>
                <form data-maintenance-review data-visit-id="{{ $visit->id }}">
                    <label for="maintenance-review-note">Ghi chú nếu cần nhân viên kiểm tra lại</label>
                    <textarea class="maintenance-review-note" id="maintenance-review-note" name="review_note" maxlength="2000" placeholder="Nêu rõ phần cần bổ sung hoặc sửa lại..."></textarea>
                    <div class="maintenance-review-actions">
                        <button class="button button-secondary" type="button" data-review-action="in_progress">Yêu cầu làm lại</button>
                        <button class="button button-primary" type="button" data-review-action="completed">Hoàn thành</button>
                        @if($currentUser->canAccessPermission('maintenance.cancel'))<button class="button maintenance-cancel-button" type="button" data-maintenance-cancel data-visit-id="{{ $visit->id }}">Hủy lịch</button>@endif
                    </div>
                    <p class="maintenance-review-feedback" data-review-feedback role="alert" hidden></p>
                    @if($currentUser->canAccessPermission('maintenance.cancel'))<p class="maintenance-cancel-feedback" data-maintenance-cancel-feedback role="alert" hidden></p>@endif
                </form>
            </section>
            @elseif($canUpdateMaintenance && in_array($visit->status, ['scheduled', 'in_progress'], true))
            <section class="maintenance-progress-panel"><h2>Tiến độ</h2><p>Nhân viên phụ trách có thể bắt đầu sớm nếu đã sẵn sàng, sau đó gửi kết quả bảo trì tại lịch công việc của mình.</p>
                @if($currentUser->canAccessPermission('maintenance.cancel'))<div class="maintenance-review-actions"><button class="button maintenance-cancel-button" type="button" data-maintenance-cancel data-visit-id="{{ $visit->id }}">Hủy lịch</button></div><p class="maintenance-cancel-feedback" data-maintenance-cancel-feedback role="alert" hidden></p>@endif
            </section>
            @endif
            <p class="maintenance-detail-note">Mỗi phòng có tiến độ, kết quả và bước xác nhận riêng. Các phòng được tạo cùng đợt vẫn có thể hoàn thành vào những thời điểm khác nhau.</p>
        </section>

        <aside class="maintenance-detail-panel">
            <h2>Lịch sử thực hiện</h2>
            <div class="maintenance-detail-timeline">
                <div><small>Lên lịch</small><strong>{{ $visit->created_at?->setTimezone(\App\Support\VietnamTime::ZONE)->format('d/m/Y H:i') ?? '—' }}</strong></div>
                <div><small>Bắt đầu</small><strong>{{ $visit->started_at?->setTimezone(\App\Support\VietnamTime::ZONE)->format('d/m/Y H:i') ?? 'Chưa bắt đầu' }}</strong></div>
                <div><small>Nhân viên gửi kết quả</small><strong>{{ $visit->submitted_at?->setTimezone(\App\Support\VietnamTime::ZONE)->format('d/m/Y H:i') ?? 'Chưa gửi' }}</strong></div>
                <div><small>Quản lý duyệt kết quả</small><strong>{{ $visit->reviewed_at?->setTimezone(\App\Support\VietnamTime::ZONE)->format('d/m/Y H:i') ? $visit->reviewed_at->setTimezone(\App\Support\VietnamTime::ZONE)->format('d/m/Y H:i').' · '.($visit->reviewer?->name ?? 'Quản lý').($visit->status === 'completed' ? ' · Đã xác nhận' : ' · Yêu cầu kiểm tra lại') : 'Chưa duyệt' }}</strong></div>
                @if($visit->cancelled_at)<div><small>Đã hủy</small><strong>{{ $visit->cancelled_at->setTimezone(\App\Support\VietnamTime::ZONE)->format('d/m/Y H:i') }}</strong></div>@endif
            </div>
        </aside>
    </div>
</section>
<dialog class="maintenance-image-dialog" id="maintenance-image-dialog" aria-label="Xem ảnh minh chứng bảo trì">
    <form method="dialog"><button type="submit" aria-label="Đóng ảnh" autofocus>×</button></form>
    <img alt="">
</dialog>
@endsection

@section('scripts')
<script>
(() => {
    const dialog = document.querySelector('#maintenance-image-dialog');
    const image = dialog.querySelector('img');
    document.querySelectorAll('[data-maintenance-image]').forEach(link => link.addEventListener('click', event => {
        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || typeof dialog.showModal !== 'function') return;
        event.preventDefault();
        image.src = link.href;
        image.alt = link.querySelector('img')?.alt || 'Ảnh minh chứng bảo trì';
        dialog.showModal();
    }));
    dialog.addEventListener('close', () => image.removeAttribute('src'));
})();
</script>
@if($canUpdateMaintenance)
<script>
(() => {
    const form = document.querySelector('[data-maintenance-review]');
    const appUrl = window.HELPDESK_CONFIG?.appUrl || '/';
    const base = new URL(appUrl, location.origin).pathname.replace(/\/+$/, '');
    if (form) {
        const feedback = form.querySelector('[data-review-feedback]');
        form.querySelectorAll('[data-review-action]').forEach(button => button.addEventListener('click', async () => {
        const status = button.dataset.reviewAction;
        const note = form.elements.review_note.value.trim();
        if (status === 'in_progress' && !note) { feedback.textContent = 'Ghi nội dung cần kiểm tra lại trước khi yêu cầu làm lại.'; feedback.hidden = false; return; }
        form.querySelectorAll('button').forEach(item => item.disabled = true);
        feedback.hidden = true;
        try {
            const response = await fetch(`${base}/api/admin/maintenance/${encodeURIComponent(form.dataset.visitId)}/status`, {
                method: 'PATCH', credentials: 'same-origin',
                headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''},
                body: JSON.stringify({status, review_note: note})
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Không thể cập nhật kết quả.');
            location.reload();
        } catch (error) {
            feedback.textContent = error.message;
            feedback.hidden = false;
            form.querySelectorAll('button').forEach(item => item.disabled = false);
        }
        }));
    }
    document.querySelectorAll('[data-maintenance-cancel]').forEach(button => button.addEventListener('click', async () => {
        if (!window.confirm('Bạn có chắc muốn hủy lịch bảo trì này?')) return;
        const feedback = button.closest('form, .maintenance-progress-panel')?.querySelector('[data-maintenance-cancel-feedback]');
        button.disabled = true;
        if (feedback) feedback.hidden = true;
        try {
            const response = await fetch(`${base}/api/admin/maintenance/${encodeURIComponent(button.dataset.visitId)}/cancel`, {
                method: 'POST', credentials: 'same-origin',
                headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''}
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.message || 'Không thể hủy lịch bảo trì.');
            location.reload();
        } catch (error) {
            if (feedback) { feedback.textContent = error.message; feedback.hidden = false; }
            button.disabled = false;
        }
    }));
})();
</script>
@endif
@endsection
