<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css" crossorigin="anonymous">
<header class="role-topbar customer-topbar {{ $currentUser->role === 'staff' ? 'staff-customer-topbar' : '' }}">
    <a class="role-brand" href="{{ url($currentUser->role === 'staff' ? '/staff/index' : '/customer/index') }}" aria-label="Helpdesk · Tổng quan">
        <img class="role-brand-image" src="{{ url('/shared/images/helpdesk-logo.png') }}" alt="Helpdesk">
        <span class="customer-brand-caption">CỔNG HỖ TRỢ TRƯỜNG HỌC</span>
    </a>

    <nav class="role-nav" aria-label="Điều hướng báo sự cố">
        @if($currentUser->role === 'staff')
            @include('staff.partials.navigation')
        @else
        <a class="{{ ($pagePath ?? '') === 'index' ? 'current' : '' }}" href="{{ url('/customer/index') }}">Tổng quan</a>
        <a class="{{ in_array($pagePath ?? '', ['tickets', 'ticket-detail'], true) ? 'current' : '' }}" href="{{ url('/customer/tickets') }}">Phiếu của tôi</a>
        <a class="{{ ($pagePath ?? '') === 'knowledge' ? 'current' : '' }}" href="{{ url('/customer/knowledge').(request()->integer('room_id') ? '?room_id='.request()->integer('room_id') : '') }}">Kho tri thức</a>
        <a class="{{ request()->is('messages') ? 'current' : '' }}" href="#chat-widget-window" data-open-chat-widget aria-controls="chat-widget-window">Tin nhắn<span class="chat-nav-unread" data-chat-unread hidden></span></a>
        <a class="{{ ($pagePath ?? '') === 'notifications' ? 'current' : '' }}" href="{{ url('/customer/notifications') }}">Thông báo
            @if(($unreadNotificationCount ?? 0) > 0)
                <span class="customer-notification-badge" aria-label="{{ $unreadNotificationCount }} unread notifications">{{ min($unreadNotificationCount, 99) }}{{ $unreadNotificationCount > 99 ? '+' : '' }}</span>
            @endif
        </a>
        <a class="{{ request()->is('customer/portal') ? 'current' : '' }}" href="{{ url('/customer/portal') }}">Gửi sự cố</a>
        @endif
    </nav>

    <div class="customer-user-menu">
        <section class="role-account" aria-label="Tài khoản đang đăng nhập">
            <a class="role-account-profile {{ ($pagePath ?? '') === 'account' ? 'is-current' : '' }}" href="{{ url($currentUser->role === 'staff' ? '/staff/account' : '/customer/account') }}" aria-label="Xem thông tin tài khoản">
                @if($currentUser->avatar_path)
                    <img class="role-account-icon" style="object-fit:cover" src="{{ url('/storage/'.$currentUser->avatar_path) }}" alt="">
                @else
                    <span class="role-account-icon" aria-hidden="true">{{ mb_strtoupper(mb_substr($currentUser->name, 0, 1)) }}</span>
                @endif
                <span class="role-account-details"><strong>{{ $currentUser->name }}</strong><small>{{ $currentUser->email }}</small></span>
            </a>
            <form action="{{ url('/logout') }}" method="post" data-logout-form>
                @csrf
                <button class="role-logout" type="submit">Đăng xuất</button>
            </form>
        </section>
    </div>
</header>
@include('shared.chat-widget')
<script src="{{ url('/shared/js/logout.js?v=20261106-csrf1') }}" defer></script>
<script src="{{ url('/shared/js/live-notifications.js?v=20261210-chat-notices') }}" data-api="{{ url('/api/notifications') }}" data-notifications-page="{{ url($currentUser->role === 'staff' ? '/staff/notifications' : '/customer/notifications') }}" defer></script>
<script src="{{ url('/shared/js/page-feedback.js?v=20261222-fix') }}" defer></script>
<script src="{{ url('/admin/assets/js/native-selects.js?v=20261209-label-trigger1') }}" defer></script>
