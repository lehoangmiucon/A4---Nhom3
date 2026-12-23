@php
    $pagePath = $pagePath ?? 'index';
    $isCurrent = fn (array $paths): bool => in_array($pagePath, $paths, true);
    $teamOpen = str_starts_with($pagePath, 'pages/team');
    $systemOpen = in_array($pagePath, ['pages/account', 'pages/access-roles', 'pages/access-role-form'], true);
@endphp
<aside class="sidebar">
    <a class="brand" href="{{ url(auth()->user()?->canAccessPermission('dashboard.view') ? '/admin/index' : '/admin/pages/account') }}" aria-label="Helpdesk - Trang tổng quan">
        <img class="brand-logo" src="{{ url('/shared/images/helpdesk-logo.png') }}" alt="Helpdesk">
    </a>
    <div class="school-chip">
        <span class="school-avatar">TH</span>
        <span class="school-chip-copy">
            <strong>{{ $selectedCampus['name'] ?? 'Tất cả cơ sở' }}</strong>
            <details class="campus-switcher">
                <summary><span>Chuyển cơ sở</span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>
                <div class="campus-switch-menu">
                    <form action="{{ route('admin.campus.select') }}" method="post">
                @csrf
                <input type="hidden" name="return_to" value="{{ request()->getPathInfo() }}{{ request()->getQueryString() ? '?'.request()->getQueryString() : '' }}">
                        <button type="submit" name="campus_id" value="" @if(empty($selectedCampusId)) aria-current="true" @endif>
                            <span class="campus-option-icon"><i class="fa-solid fa-layer-group" aria-hidden="true"></i></span>
                            <span>Tất cả cơ sở</span>
                            @if(empty($selectedCampusId))<i class="fa-solid fa-check campus-option-check" aria-hidden="true"></i>@endif
                        </button>
                    @foreach(($campuses ?? collect()) as $campus)
                        <button type="submit" name="campus_id" value="{{ $campus->id }}" @if((string) $selectedCampusId === (string) $campus->id) aria-current="true" @endif>
                            <span class="campus-option-icon"><i class="fa-solid fa-location-dot" aria-hidden="true"></i></span>
                            <span>{{ $campus->name }}</span>
                            @if((string) $selectedCampusId === (string) $campus->id)<i class="fa-solid fa-check campus-option-check" aria-hidden="true"></i>@endif
                        </button>
                    @endforeach
                    </form>
                </div>
            </details>
        </span>
        @if(auth()->user()?->canAccessPermission('campus.view'))
        <a class="campus-add-link" href="{{ url('/admin/pages/campuses') }}" aria-label="Tạo và quản lý cơ sở" title="Tạo và quản lý cơ sở"><i class="fa-solid fa-plus" aria-hidden="true"></i></a>
        @endif
    </div>
    <nav class="side-nav" aria-label="Điều hướng chính">
        <span class="nav-caption">MENU CHÍNH</span>
        @if(auth()->user()?->canAccessPermission('dashboard.view'))
        <a class="nav-link {{ $isCurrent(['index']) ? 'active' : '' }}" href="{{ url('/admin/index') }}">
            <i class="fa-solid fa-table-cells-large nav-icon-fa" aria-hidden="true"></i><span>Tổng quan</span>
        </a>
        @endif
        @if(auth()->user()?->canAccessPermission('ticket.view'))
        <a class="nav-link {{ $isCurrent(['pages/incidents', 'pages/ticket-detail', 'pages/ticket-review']) ? 'active' : '' }}" href="{{ url('/admin/pages/incidents') }}?status=pending_assignment&amp;period=all" aria-label="Phiếu sự cố, {{ $pendingTicketCount ?? 0 }} phiếu chờ tiếp nhận hoặc phân công">
            <i class="fa-solid fa-triangle-exclamation nav-icon-fa" aria-hidden="true"></i><span>Phiếu sự cố</span>
            @if(($pendingTicketCount ?? 0) > 0)<span class="nav-count" title="{{ $pendingTicketCount }} phiếu chờ tiếp nhận hoặc phân công">{{ $pendingTicketCount }}</span>@endif
        </a>
        @endif
        @if(auth()->user()?->canAccessPermission('schedule.view'))
        <a class="nav-link {{ $isCurrent(['pages/schedule']) ? 'active' : '' }}" href="{{ url('/admin/pages/schedule') }}">
            <i class="fa-solid fa-calendar-days nav-icon-fa" aria-hidden="true"></i><span>Lịch phân công</span>
            <span class="nav-count" data-delay-count @if($scheduleDelayAlerts->isEmpty()) hidden @endif title="Công việc quá giờ dự kiến">{{ $scheduleDelayAlerts->count() > 99 ? '99+' : $scheduleDelayAlerts->count() }}</span>
        </a>
        @endif
        @if(auth()->user()?->canAccessPermission('maintenance.view'))
        <a class="nav-link {{ $isCurrent(['pages/maintenance', 'pages/maintenance-detail']) ? 'active' : '' }}" href="{{ url('/admin/pages/maintenance') }}">
            <i class="fa-solid fa-screwdriver-wrench nav-icon-fa" aria-hidden="true"></i><span>Bảo trì phòng</span>
        </a>
        @endif
        @if(auth()->user()?->canAccessPermission('knowledge.review'))
        <a class="nav-link {{ $isCurrent(['pages/knowledge']) ? 'active' : '' }}" href="{{ url('/admin/pages/knowledge') }}">
            <i class="fa-solid fa-book-open icon-fa" aria-hidden="true"></i> Kho tri thức
        </a>
        @endif
        @if(auth()->user()?->canAccessPermission('location.view'))
        <a class="nav-link {{ $isCurrent(['pages/locations', 'pages/building-detail', 'pages/room-detail']) ? 'active' : '' }}" href="{{ url('/admin/pages/locations') }}">
            <i class="fa-solid fa-building nav-icon-fa" aria-hidden="true"></i><span>Địa điểm &amp; thiết bị</span>
        </a>
        @endif
        @if(auth()->user()?->canAccessPermission('campus.view'))
        <a class="nav-link {{ $isCurrent(['pages/campuses']) ? 'active' : '' }}" href="{{ url('/admin/pages/campuses') }}">
            <i class="fa-solid fa-city nav-icon-fa" aria-hidden="true"></i><span>Quản lý cơ sở</span>
        </a>
        @endif
        @if(auth()->user()?->canAccessPermission('user.view'))
        <a class="nav-link {{ $isCurrent(['pages/users']) ? 'active' : '' }}" href="{{ url('/admin/pages/users') }}">
            <i class="fa-solid fa-users nav-icon-fa" aria-hidden="true"></i><span>Danh sách người dùng</span>
        </a>
        @endif
        @if(auth()->user()?->canAccessPermission('team.view'))
        <details class="nav-group" {{ $teamOpen ? 'open' : '' }}>
            <summary class="nav-link group-link">
                <i class="fa-solid fa-users nav-icon-fa" aria-hidden="true"></i><span>Đội ngũ</span>
                <i class="fa-solid fa-chevron-down nav-chevron" aria-hidden="true"></i>
            </summary>
            <div class="nav-submenu">
                <a href="{{ url('/admin/pages/team#management') }}">
                    <i class="fa-solid fa-user-gear submenu-icon-fa" aria-hidden="true"></i>Quản lý
                </a>
                <a href="{{ url('/admin/pages/team#technicians') }}">
                    <i class="fa-solid fa-screwdriver-wrench submenu-icon-fa" aria-hidden="true"></i>Nhân viên
                </a>
            </div>
        </details>
        @endif
        @if(auth()->user()?->canAccessPermission('category.view'))
        <a class="nav-link {{ $isCurrent(['pages/categories']) ? 'active' : '' }}" href="{{ url('/admin/pages/categories') }}">
            <i class="fa-solid fa-tags nav-icon-fa" aria-hidden="true"></i><span>Danh mục lỗi</span>
        </a>
        @endif
        @if(auth()->user()?->canAccessPermission('report.view'))
        <a class="nav-link {{ $isCurrent(['pages/reports']) ? 'active' : '' }}" href="{{ url('/admin/pages/reports') }}">
            <i class="fa-solid fa-chart-line nav-icon-fa" aria-hidden="true"></i><span>Báo cáo</span>
        </a>
        @endif
        <a class="nav-link {{ request()->is('messages') ? 'active' : '' }}" href="#chat-widget-window" data-open-chat-widget aria-controls="chat-widget-window">
            <i class="fa-solid fa-comments nav-icon-fa" aria-hidden="true"></i><span>Tin nhắn</span><span class="chat-nav-unread" data-chat-unread hidden></span>
        </a>
        <a class="nav-link {{ $isCurrent(['pages/notifications']) ? 'active' : '' }}" href="{{ url('/admin/pages/notifications') }}">
            <i class="fa-solid fa-bell nav-icon-fa" aria-hidden="true"></i><span>Thông báo</span>
        </a>
        @if(auth()->user()?->canAccessPermission('activity.view'))
        <a class="nav-link {{ $isCurrent(['pages/activity-logs']) ? 'active' : '' }}" href="{{ url('/admin/pages/activity-logs') }}">
            <i class="fa-solid fa-clock-rotate-left nav-icon-fa" aria-hidden="true"></i><span>Nhật ký thao tác</span>
        </a>
        @endif
        <details class="nav-group system-group" {{ $systemOpen ? 'open' : '' }}>
            <summary class="nav-link group-link">
                <i class="fa-solid fa-gear nav-icon-fa" aria-hidden="true"></i><span>Hệ thống</span>
                <i class="fa-solid fa-chevron-down nav-chevron" aria-hidden="true"></i>
            </summary>
            <div class="nav-submenu">
                @if(auth()->user()?->is_system_admin)<a class="{{ $isCurrent(['pages/access-roles', 'pages/access-role-form']) ? 'active' : '' }}" href="{{ url('/admin/pages/access-roles') }}">Vai trò &amp; phân quyền</a>@endif
                <a class="{{ $isCurrent(['pages/account']) ? 'active' : '' }}" href="{{ url('/admin/pages/account') }}">Thông tin tài khoản</a>
            </div>
        </details>
    </nav>
    <div class="sidebar-bottom">
        <div class="sidebar-foot">HELPDESK · TRƯỜNG HỌC</div>
    </div>
</aside>
