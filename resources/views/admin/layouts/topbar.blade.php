<header class="topbar">
    <label class="mobile-menu" for="nav-toggle" aria-label="Mở menu"><span></span><span></span><span></span></label>
    <div class="breadcrumb"><strong>{{ ($pagePath ?? '') === 'pages/knowledge' ? 'Kho tri thức' : 'Tổng quan' }}</strong></div>
    <div class="top-actions">
        <span class="today-label"><i class="fa-regular fa-calendar" aria-hidden="true"></i>{{ \App\Support\VietnamTime::now()->format('d/m/Y') }}</span>
        <div class="notification-menu" data-notification-menu>
        <button type="button" class="icon-button notification-trigger" aria-label="Thông báo" aria-expanded="false" aria-controls="notification-popover" data-notification-trigger>
            <i class="fa-solid fa-bell icon-fa" aria-hidden="true"></i>
            @if(($unreadNotificationCount ?? 0) > 0)
                <span class="notification-count">{{ min($unreadNotificationCount, 99) }}</span>
            @endif
        </button>
        <section class="notification-popover" id="notification-popover" aria-label="Thông báo gần đây" data-notification-popover hidden>
            <header class="notification-popover-header"><div><strong>Thông báo</strong><small>{{ $unreadNotificationCount ?? 0 }} chưa đọc</small></div><a href="{{ url('/admin/pages/notifications') }}">Xem tất cả</a></header>
            <div class="notification-popover-list">
                @forelse(($notificationPreviewGroups ?? collect()) as $group)
                    @php($notification = $group['latest'])
                    @php($notice = $group['notice'])
                    @php($ticketId = $group['ticket_id'])
                    <a class="notification-popover-item {{ $group['unread_count'] ? 'is-unread' : '' }}" href="{{ ($notice['type'] ?? '') === 'maintenance' && $currentUser->canAccessPermission('maintenance.view') ? url('/admin/pages/maintenance-detail?visit='.($notice['maintenance_visit_id'] ?? '')) : ($ticketId ? url('/admin/pages/ticket-detail?ticket='.$ticketId) : url('/admin/pages/notifications')) }}" data-notification-read-url="{{ $group['read_url'] }}" data-notification-unread="{{ $group['unread_count'] }}">
                        <span class="notification-popover-icon"><i class="fa-solid fa-bell" aria-hidden="true"></i></span>
                        <span class="notification-popover-copy"><strong>{{ $notice['notification_title'] ?? $notice['title'] ?? 'Cập nhật Helpdesk' }}</strong><small>{{ $notice['message'] ?? '' }}</small><time>{{ $notification->created_at->setTimezone(\App\Support\VietnamTime::ZONE)->format('d/m/Y H:i') }} · {{ $group['count_label'] }}</time></span>
                    </a>
                @empty
                    <p class="notification-popover-empty">Chưa có thông báo.</p>
                @endforelse
            </div>
            <a class="notification-popover-footer" href="{{ url('/admin/pages/notifications') }}">Mở trang thông báo <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
        </section>
        </div>
        <a class="top-user top-user-profile" href="{{ url('/admin/pages/account') }}" aria-label="Xem thông tin cá nhân và cài đặt tài khoản">
            @if($currentUser->avatar_path ?? null)
                <img class="user-avatar" style="object-fit:cover" src="{{ url('/storage/'.$currentUser->avatar_path) }}" alt="">
            @else
                <span class="user-avatar">{{ mb_strtoupper(mb_substr($currentUser->name ?? 'AD', 0, 2)) }}</span>
            @endif
            <span class="user-ident"><strong>{{ $currentUser->name ?? 'Quản trị viên' }}</strong><small>Quản trị viên</small></span>
        </a>
        <form class="topbar-logout-form" action="{{ url('/logout') }}" method="post" data-logout-form>
            @csrf
            <button class="topbar-logout" type="submit" aria-label="Đăng xuất" title="Đăng xuất">
                <i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i>
                <span>Đăng xuất</span>
            </button>
        </form>
    </div>
</header>
<script src="{{ url('/shared/js/logout.js?v=20261106-csrf1') }}" defer></script>
<script src="{{ url('/shared/js/live-notifications.js?v=20261210-chat-notices') }}" data-api="{{ url('/api/notifications') }}" data-notifications-page="{{ url('/admin/pages/notifications') }}" defer></script>
<script src="{{ url('/shared/js/page-feedback.js?v=20261222-fix') }}" defer></script>
