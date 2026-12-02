<div data-current-delay-count="{{ $scheduleDelayAlerts->count() }}">
@if($scheduleDelayAlerts->isNotEmpty())
<details class="panel schedule-delay-panel" aria-label="Công việc đang quá giờ dự kiến">
    <summary class="schedule-delay-heading">
        <span class="schedule-delay-icon"><i class="fa-solid fa-clock" aria-hidden="true"></i></span>
        <span class="schedule-delay-heading-copy">
            <strong>{{ $scheduleDelayAlerts->count() }} công việc đang quá giờ dự kiến</strong>
            <span>Nhấn để xem và theo dõi các lịch đang trễ.</span>
        </span>
        <span class="schedule-delay-toggle" aria-hidden="true"></span>
    </summary>
    <div class="schedule-delay-list">
        @foreach($scheduleDelayAlerts as $alert)
        <a class="schedule-delay-item" href="{{ $alert['url'] }}">
            <span class="schedule-delay-kind">{{ $alert['kind'] === 'ticket' ? 'Phiếu sự cố' : 'Bảo trì phòng' }}</span>
            <span class="schedule-delay-copy"><strong>{{ $alert['title'] }}</strong><small>{{ $alert['campus'] }} · {{ $alert['staff'] }} · dự kiến xong {{ $alert['ends_at']->format('d/m H:i') }}</small></span>
            <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
        </a>
        @endforeach
    </div>
</details>
@endif
</div>
