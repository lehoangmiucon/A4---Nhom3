@php
    $brief = \App\Services\IncidentBrief::forTicket($ticket);
@endphp
<link rel="stylesheet" href="{{ url('/shared/css/incident-brief.css?v=1') }}">
<div class="incident-brief">
    <p class="incident-text">{{ $brief['summary'] ?: $ticket->description }}</p>
    @if ($brief['tools'])
        <div class="incident-kit">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M14 6l4 4 3.4-3.4a6 6 0 0 1-7.8 7.8L6 22a2.8 2.8 0 0 1-4-4l7.6-7.6a6 6 0 0 1 7.8-7.8z"/>
            </svg>
            <div><strong>Dụng cụ gợi ý</strong> {{ implode(', ', $brief['tools']) }}.</div>
        </div>
    @endif
    @if ($brief['summary'])
        <details class="incident-source">
            <summary>
                <span>{{ $brief['ai'] ? '✦ AI tổng hợp' : 'Tóm tắt báo cáo' }}</span>
                <span class="incident-expand">Xem báo cáo gốc</span>
                <span class="incident-collapse">Thu gọn báo cáo</span>
            </summary>
            <p class="incident-text">{{ $ticket->description }}</p>
        </details>
    @endif
</div>
