@extends('admin.layouts.app')

@section('title', 'Chi tiết ca bảo trì · Helpdesk')

@push('styles')
<style>
.maintenance-detail-page{max-width:1120px;margin:0 auto}.maintenance-detail-page .page-title-row{align-items:center}.maintenance-detail-page .eyebrow{color:#72869b;font-size:11px;font-weight:700;letter-spacing:.06em}.maintenance-detail-page h1{margin:5px 0;color:#173b60;font-size:26px}.maintenance-detail-subtitle{margin:4px 0 0;color:#67809a;font-size:13px;line-height:1.6}.maintenance-detail-status{display:inline-flex;align-items:center;padding:6px 10px;border-radius:99px;background:#e7f3ff;color:#1374bc;font-size:12px;font-weight:700}.maintenance-detail-status.in_progress{background:#fff1d9;color:#9b6400}.maintenance-detail-status.completed{background:#e5f7ed;color:#1b8051}.maintenance-detail-status.cancelled{background:#f3f4f6;color:#6b7280}.maintenance-detail-layout{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(280px,.65fr);gap:16px;align-items:start}.maintenance-detail-panel{padding:22px;background:#fff;border:1px solid #dce8f4;border-radius:14px;box-shadow:0 8px 24px #16375a09}.maintenance-detail-panel h2{margin:0 0 14px;color:#173b60;font-size:17px}.maintenance-detail-facts{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-bottom:20px}.maintenance-detail-fact{padding:12px;border:1px solid #e3edf6;border-radius:10px;background:#f9fcff}.maintenance-detail-fact small,.maintenance-detail-fact strong{display:block}.maintenance-detail-fact small{margin-bottom:5px;color:#7c90a4;font-size:11px}.maintenance-detail-fact strong{color:#365677;font-size:13px;line-height:1.5}.maintenance-detail-room-list{display:grid;gap:8px}.maintenance-detail-room{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px;border:1px solid #e1eaf3;border-radius:10px;background:#fff}.maintenance-detail-room.current{border-color:#81bfe4;background:#f4faff}.maintenance-detail-room strong,.maintenance-detail-room small{display:block}.maintenance-detail-room strong{color:#294b6b;font-size:13px}.maintenance-detail-room small{margin-top:3px;color:#70869d;font-size:11px}.maintenance-detail-block{margin-top:18px;padding-top:16px;border-top:1px solid #edf1f5}.maintenance-detail-block h3{margin:0 0 7px;color:#365677;font-size:13px}.maintenance-detail-block p{margin:0;color:#627d96;font-size:13px;line-height:1.7;white-space:pre-wrap}.maintenance-detail-staff{display:flex;flex-wrap:wrap;gap:7px}.maintenance-detail-staff span{padding:7px 10px;border:1px solid #dce8f4;border-radius:99px;background:#f8fbfe;color:#365677;font-size:12px}.maintenance-detail-timeline{display:grid;gap:12px}.maintenance-detail-timeline div{padding-left:13px;border-left:2px solid #dce8f4}.maintenance-detail-timeline small,.maintenance-detail-timeline strong{display:block}.maintenance-detail-timeline small{color:#8295a8;font-size:11px}.maintenance-detail-timeline strong{margin-top:3px;color:#3f5d7a;font-size:12px}.maintenance-detail-note{margin:14px 0 0;padding:11px 12px;border:1px solid #d8eaf7;border-radius:9px;background:#f5faff;color:#54738f;font-size:12px;line-height:1.6}.maintenance-detail-back{display:inline-flex;align-items:center;gap:7px}.maintenance-progress-panel{margin-top:20px;padding:16px;border:1px solid #cfe4f4;border-radius:12px;background:#f7fbff}.maintenance-progress-panel h2{margin:0 0 8px;color:#173b60;font-size:16px}.maintenance-progress-panel p{margin:0 0 12px;color:#627d96;font-size:13px;line-height:1.6}.maintenance-progress-panel label{display:block;margin-bottom:7px;color:#365677;font-size:12px;font-weight:700}.maintenance-progress-panel textarea{width:100%;min-height:92px;padding:10px 12px;border:1px solid #cddded;border-radius:9px;font:inherit;resize:vertical}.maintenance-progress-actions{display:flex;justify-content:flex-end;margin-top:10px}.maintenance-progress-feedback{margin-top:10px!important;padding:10px;border-radius:8px;background:#fff3f2;color:#a33a30!important}.maintenance-progress-hint{display:block;margin-top:8px;color:#8192a3;font-size:12px}
@media(max-width:800px){.maintenance-detail-layout{grid-template-columns:1fr}.maintenance-detail-facts{grid-template-columns:1fr}.maintenance-detail-page .page-title-row{align-items:flex-start;flex-direction:column;gap:12px}.maintenance-detail-page h1{font-size:22px}}
</style>
@endpush

@section('content')
@php
$visit = $maintenanceVisit;
$statusLabels = ['scheduled' => 'Đã lên lịch', 'in_progress' => 'Đang thực hiện', 'completed' => 'Đã hoàn thành', 'cancelled' => 'Đã hủy'];
$allDay = $visit->starts_at->format('H:i:s') === '00:00:00' && $visit->ends_at->format('H:i:s') >= '23:59:59';
$canUpdateMaintenance = $currentUser->canAccessPermission('maintenance.update');
$canStartMaintenance = $allDay ? $visit->starts_at->lte(now()) : $visit->starts_at->lte(now()->addMinutes(30));
@endphp
<section class="maintenance-detail-page">
    <section class="page-title-row">
        <div>
            <p class="eyebrow">BẢO TRÌ PHÒNG · CHI TIẾT CA</p>
            <h1>{{ $visit->title }}</h1>
            <p class="maintenance-detail-subtitle">{{ $visit->campus?->name }} · {{ $visit->building_name }} · {{ $visit->room_name }}</p>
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
                <div class="maintenance-detail-room {{ $batchVisit->id === $visit->id ? 'current' : '' }}">
                    <div><strong>{{ $batchVisit->building_name }} · {{ $batchVisit->room_name }}</strong><small>{{ $batchVisit->title }}</small></div>
                    <span class="maintenance-detail-status {{ $batchVisit->status }}">{{ $statusLabels[$batchVisit->status] ?? $batchVisit->status }}</span>
                </div>
                @endforeach
            </div>

            <div class="maintenance-detail-block"><h3>Nhân viên phụ trách</h3><div class="maintenance-detail-staff">
                @forelse($visit->staffMembers as $member)<span>{{ $member->name }}</span>@empty
                    @if($visit->staff)<span>{{ $visit->staff->name }}</span>@else<span>Chưa có nhân viên</span>@endif
                @endforelse
            </div></div>
            <div class="maintenance-detail-block"><h3>Hướng dẫn / hạng mục kiểm tra</h3><p>{{ $visit->instructions ?: 'Chưa có hướng dẫn được ghi.' }}</p></div>
            <div class="maintenance-detail-block"><h3>Kết quả bảo trì</h3><p>{{ $visit->result ?: 'Chưa có kết quả được ghi nhận.' }}</p></div>
            @if($canUpdateMaintenance && in_array($visit->status, ['scheduled', 'in_progress'], true))
            <section class="maintenance-progress-panel">
                <h2>Cập nhật tiến độ</h2>
                <p>Cập nhật một lần sẽ đổi trạng thái cho tất cả phòng còn hoạt động trong đợt bảo trì chung.</p>
                <form data-maintenance-progress data-visit-id="{{ $visit->id }}" data-next-status="{{ $visit->status === 'scheduled' ? 'in_progress' : 'completed' }}">
                    @if($visit->status === 'in_progress')
                        <label for="maintenance-result">Kết quả bảo trì *</label>
                        <textarea id="maintenance-result" name="result" required maxlength="3000" placeholder="Ghi kết quả kiểm tra và các hạng mục đã xử lý...">{{ $visit->result }}</textarea>
                    @endif
                    <div class="maintenance-progress-actions">
                        <button class="button button-primary" type="submit" @if($visit->status === 'scheduled' && ! $canStartMaintenance) disabled @endif>
                            {{ $visit->status === 'scheduled' ? 'Bắt đầu bảo trì' : 'Hoàn thành cả đợt' }}
                        </button>
                    </div>
                    @if($visit->status === 'scheduled' && ! $canStartMaintenance)
                        <small class="maintenance-progress-hint">Nút bắt đầu sẽ khả dụng khi ca đến ngày bảo trì.</small>
                    @endif
                    <p class="maintenance-progress-feedback" data-progress-feedback role="alert" hidden></p>
                </form>
            </section>
            @endif
            <p class="maintenance-detail-note">Đây là ca chung cho các phòng trong danh sách. Một nhân viên cập nhật trạng thái sẽ cập nhật toàn bộ các phòng còn hoạt động trong ca.</p>
        </section>

        <aside class="maintenance-detail-panel">
            <h2>Lịch sử thực hiện</h2>
            <div class="maintenance-detail-timeline">
                <div><small>Lên lịch</small><strong>{{ $visit->created_at?->format('d/m/Y H:i') ?? '—' }}</strong></div>
                <div><small>Bắt đầu</small><strong>{{ $visit->started_at?->format('d/m/Y H:i') ?? 'Chưa bắt đầu' }}</strong></div>
                <div><small>Hoàn thành</small><strong>{{ $visit->completed_at?->format('d/m/Y H:i') ?? 'Chưa hoàn thành' }}</strong></div>
                @if($visit->cancelled_at)<div><small>Đã hủy</small><strong>{{ $visit->cancelled_at->format('d/m/Y H:i') }}</strong></div>@endif
            </div>
        </aside>
    </div>
</section>
@section('scripts')
@if($canUpdateMaintenance)
<script>
(() => {
    const form = document.querySelector('[data-maintenance-progress]');
    if (!form) return;
    const button = form.querySelector('[type="submit"]');
    const feedback = form.querySelector('[data-progress-feedback]');
    const appUrl = window.HELPDESK_CONFIG?.appUrl || '/';
    const base = new URL(appUrl, location.origin).pathname.replace(/\/+$/, '');
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        button.disabled = true;
        feedback.hidden = true;
        const body = {status: form.dataset.nextStatus};
        if (body.status === 'completed') body.result = form.elements.result.value.trim();
        try {
            const response = await fetch(`${base}/api/admin/maintenance/${encodeURIComponent(form.dataset.visitId)}/status`, {
                method: 'PATCH', credentials: 'same-origin',
                headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''},
                body: JSON.stringify(body)
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Không thể cập nhật tiến độ.');
            location.reload();
        } catch (error) {
            feedback.textContent = error.message;
            feedback.hidden = false;
            button.disabled = false;
        }
    });
})();
</script>
@endif
@endsection
