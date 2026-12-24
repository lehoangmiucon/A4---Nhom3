@if($currentUser->canAccessPermission('work.dashboard.view'))<a class="{{ request()->is('staff/index', 'staff/ticket-detail') ? 'current' : '' }}" href="{{ url('/staff/index') }}">Công việc</a>@endif
@if($currentUser->canAccessPermission('work.schedule.view'))<a class="{{ request()->is('staff/schedule') ? 'current' : '' }}" href="{{ url('/staff/schedule') }}">Lịch của tôi</a>@endif
<a class="{{ request()->is('customer/tickets', 'customer/ticket-detail') ? 'current' : '' }}" href="{{ url('/customer/tickets') }}">Phiếu đã gửi</a>
<a class="{{ request()->is('staff/knowledge', 'customer/knowledge') ? 'current' : '' }}" href="{{ url('/staff/knowledge') }}">Kho tri thức</a>
<a class="{{ request()->is('messages') ? 'current' : '' }}" href="#chat-widget-window" data-open-chat-widget aria-controls="chat-widget-window">Tin nhắn<span class="chat-nav-unread" data-chat-unread hidden></span></a>
<a class="{{ request()->is('customer/portal') ? 'current' : '' }}" href="{{ url('/customer/portal') }}">Gửi sự cố</a>
<a class="{{ request()->is('staff/notifications', 'customer/notifications') ? 'current' : '' }}" href="{{ url('/staff/notifications') }}">Thông báo
    @if(($unreadNotificationCount ?? 0) > 0)<span class="role-nav-notification-badge" aria-label="{{ $unreadNotificationCount }} unread notifications">{{ min($unreadNotificationCount, 99) }}{{ $unreadNotificationCount > 99 ? '+' : '' }}</span>@endif
</a>
