<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Room;
use App\Models\Ticket;
use App\Models\TicketSchedule;
use App\Models\MaintenanceVisit;
use App\Models\User;
use App\Notifications\TicketActivity;
use App\Support\ActivityLogListing;
use App\Support\PeriodRange;
use App\Support\ScheduleDelayAlerts;
use App\Support\VietnamTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\Rule;

class UiController extends Controller
{
    public function page(Request $request, string $section, ?string $path)
    {
        $path = trim($path ?: 'index', '/');
        if (str_ends_with($path, '.html')) {
            $cleanPath = substr($path, 0, -5);
            return redirect(url('/' . $section . '/' . $cleanPath) . ($request->getQueryString() ? '?' . $request->getQueryString() : ''), 301);
        }
        if (!$request->user()) return redirect(url('/auth/login'));
        abort_if($request->user()->is_deleted, 403, 'Tai khoan da bi khoa.');
        $allowedRoles = match ($section) {
            'admin' => ['admin'],
            'staff' => ['admin', 'staff'],
            'customer' => ['admin', 'staff', 'student', 'teacher'],
            default => [],
        };
        abort_unless(in_array($request->user()->role, $allowedRoles, true), 403);
        if ($section === 'admin' && $path === 'index' && ! $request->user()->canAccessPermission('dashboard.view')) {
            foreach (['ticket.view' => 'pages/incidents', 'schedule.view' => 'pages/schedule',
                'team.view' => 'pages/team', 'location.view' => 'pages/locations',
                'campus.view' => 'pages/campuses', 'user.view' => 'pages/users',
                'category.view' => 'pages/categories', 'report.view' => 'pages/reports'] as $permission => $destination) {
                if ($request->user()->canAccessPermission($permission)) return redirect(url('/admin/'.$destination));
            }
            return redirect(url('/admin/pages/account'));
        }
        if ($section === 'staff' && $path === 'index' && ! $request->user()->canAccessPermission('work.dashboard.view')) {
            return redirect(url($request->user()->canAccessPermission('work.schedule.view') ? '/staff/schedule' : '/staff/account'));
        }
        return $this->show($request, $section, $path);
    }

    public function show(Request $request, string $section, ?string $path = null)
    {
        $path = trim($path ?: 'index', '/');
        abort_unless(!str_contains($path, '..'), 404);

        $pagePermissions = [
            'admin' => [
                'pages/knowledge' => 'knowledge.review',
                'index' => 'dashboard.view', 'pages/incidents' => 'ticket.view',
                'pages/ticket-detail' => 'ticket.view', 'pages/ticket-review' => 'ticket.view',
                'pages/schedule' => 'schedule.view', 'pages/maintenance' => 'maintenance.view', 'pages/maintenance-detail' => 'maintenance.view', 'pages/locations' => 'location.view',
                'pages/building-detail' => 'location.view', 'pages/room-detail' => 'location.view',
                'pages/campuses' => 'campus.view', 'pages/team' => 'team.view',
                'pages/team-detail' => 'team.view', 'pages/users' => 'user.view',
                'pages/user-detail' => 'user.view', 'pages/categories' => 'category.view',
                'pages/reports' => 'report.view', 'pages/activity-logs' => 'activity.view',
            ],
            'staff' => [
                'index' => 'work.dashboard.view', 'ticket-detail' => 'work.ticket.view',
                'schedule' => 'work.schedule.view',
            ],
        ];
        if (isset($pagePermissions[$section][$path])) {
            abort_unless($request->user()->canAccessPermission($pagePermissions[$section][$path]), 403);
        }
        $view = str_replace('/', '.', $section . '/' . $path);
        abort_unless(View::exists($view), 404);

        $accessibleCampusIds = $request->user()?->accessibleCampusIds() ?? collect();
        $selectedCampusId = $section === 'admin' ? $request->session()->get('admin_campus_id') : null;
        $selectedCampusId = $selectedCampusId && $accessibleCampusIds->contains((int) $selectedCampusId) ? (int) $selectedCampusId : null;
        if ($section === 'admin' && $request->session()->get('admin_campus_id') && ! $selectedCampusId) $request->session()->forget('admin_campus_id');
        $data = [
            'currentUser' => $request->user(),
            'pagePath' => $path,
            'campuses' => $section === 'admin' ? Campus::withCount(['buildings' => fn ($query) => $query->withoutGlobalScope('accessible_campuses'), 'users'])
                ->where('is_active', true)->whereIn('id', $accessibleCampusIds)->orderBy('name')->get() : collect(),
            'accessibleCampusIds' => $accessibleCampusIds,
            'selectedCampusId' => $selectedCampusId,
            'selectedCampus' => $selectedCampusId ? Campus::find($selectedCampusId) : null,
            'pendingTicketCount' => Ticket::pendingAssignment()
                ->when($selectedCampusId, fn ($tickets) => $tickets->where('campus_id', $selectedCampusId))
                ->count(),
            'unreadNotificationCount' => $request->user()?->unreadActivityNotifications()->count() ?? 0,
            'statusLabels' => [
                'new' => 'Chờ tiếp nhận',
                'assigned' => 'Đã tiếp nhận',
                'in_progress' => 'Đang xử lý',
                'resolved' => 'Chờ xác nhận',
                'closed' => 'Đã đóng',
                'reopened' => 'Mở lại',
                'rejected' => 'Bị từ chối',
            ],
        ];
        $canViewSchedules = $request->user()->canAccessPermission('schedule.view');
        if (in_array($section.'/'.$path, ['admin/pages/knowledge', 'customer/knowledge', 'staff/knowledge'], true)) {
            $data += app(\App\Services\Knowledge\KnowledgeCatalog::class)->page($request, $section);
        }
        $canViewMaintenance = $request->user()->canAccessPermission('maintenance.view');
        $data['scheduleDelayAlerts'] = $section === 'admin' && ($canViewSchedules || $canViewMaintenance)
            ? ScheduleDelayAlerts::forManager($request->user(), $selectedCampusId, $canViewMaintenance) : collect();
        if ($section === 'admin' && in_array($path, ['pages/access-roles', 'pages/access-role-form'], true)) {
            abort_unless($request->user()->is_system_admin, 403);
            $data['accessRoles'] = \App\Models\AccessRole::where('audience', 'admin')->withCount(['users', 'permissions'])->orderBy('name')->get();
            $data['accessPermissions'] = \App\Models\AccessPermission::where('audience', 'admin')->orderBy('id')->get()->groupBy('module');
            if ($path === 'pages/access-role-form') {
                $data['accessRole'] = $request->filled('role')
                    ? \App\Models\AccessRole::where('audience', 'admin')->with('permissions')->findOrFail($request->integer('role'))
                    : new \App\Models\AccessRole(['audience' => 'admin']);
            }
        }
        if ($section === 'admin' && $path === 'pages/campuses') {
            $data['managedCampuses'] = Campus::withCount(['buildings' => fn ($query) => $query->withoutGlobalScope('accessible_campuses'), 'users'])
                ->whereIn('id', $accessibleCampusIds)->orderBy('name')->get();
        }
        if ($section === 'customer') {
            // Keep the internal reopen state hidden from student-facing pages.
            $data['statusLabels']['assigned'] = 'Đang xử lý';
            $data['statusLabels']['reopened'] = 'Đang xử lý';
        }
        if ($section === 'admin' && $request->user()) {
            $notifications = $request->user()->activityNotifications()->latest();
            if ($path === 'pages/notifications') {
                $data['notifications'] = $notifications->get();
                $recentNotifications = $data['notifications']->take(100);
            } else {
                $recentNotifications = $notifications->limit(100)->get();
            }
            $data['notificationPreviewGroups'] = $this->groupNotifications($recentNotifications)->take(5);
        }
        if ($section === 'admin' && $path === 'pages/activity-logs') {
            $validator = ActivityLogListing::validator($request);
            if ($validator->fails()) {
                return redirect(url('/admin/pages/activity-logs'))->withErrors($validator)
                    ->withInput(array_filter($request->only(['from_date', 'to_date', 'user_id', 'action_code']), 'is_string'));
            }
            $data['activityFilters'] = $validator->validated();
            $data['activityFilterOptions'] = ActivityLogListing::options();
            $data['activityLogs'] = ActivityLogListing::paginate($data['activityFilters'], 30);
        }
        if ($section === 'admin' && $path === 'index') {
            $period = PeriodRange::normalize($request->query('period', 'month'));
            $periodOptions = PeriodRange::OPTIONS;
            [$periodStart, $periodEnd] = PeriodRange::bounds($period);

            $data['dashboardPeriod'] = $period;
            $data['dashboardPeriodOptions'] = $periodOptions;
            $data['dashboardPeriodTitle'] = PeriodRange::title($period);
            $campusId = $selectedCampusId;
            $periodTickets = Ticket::whereBetween('created_at', [$periodStart, $periodEnd])
                ->when($campusId, fn ($query) => $query->where('campus_id', $campusId));
            $data['dashboardCounts'] = (clone $periodTickets)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
            $data['dashboardTotal'] = (clone $periodTickets)->count();
            $data['dashboardTodayCount'] = $data['dashboardTotal'];
            $data['dashboardUnassignedCount'] = (clone $periodTickets)->pendingAssignment()->count();
            $data['dashboardTeacherCount'] = (clone $periodTickets)
                ->whereHas('reporter', fn($reporter) => $reporter->where('role', 'teacher'))->count();
            $data['dashboardResolvedCount'] = $data['dashboardCounts']['resolved'] ?? 0;
            $data['dashboardInProgressCount'] = $data['dashboardCounts']['in_progress'] ?? 0;
            $data['weeklyTicketCount'] = $data['dashboardTotal'];
            $data['recentTickets'] = Ticket::with(['room.building', 'campus:id,name', 'assignee', 'category'])
                ->whereBetween('created_at', [$periodStart, $periodEnd])
                ->when($campusId, fn ($query) => $query->where('campus_id', $campusId))
                ->latest()->take(6)->get();
            $data['equipmentBreakdown'] = Category::query()
                ->withCount(['tickets as tickets_count' => fn($query) => $query->whereBetween('created_at', [$periodStart, $periodEnd])->when($campusId, fn ($query) => $query->where('campus_id', $campusId))])
                ->whereHas('tickets', fn($query) => $query->whereBetween('created_at', [$periodStart, $periodEnd])->when($campusId, fn ($query) => $query->where('campus_id', $campusId)))
                ->orderByDesc('tickets_count')->take(5)->get();
            $data['dashboardBuildings'] = Building::with('campus:id,name')
                ->when($campusId, fn ($query) => $query->where('campus_id', $campusId))
                ->withCount(['rooms', 'openTickets' => fn ($q) => $q->whereBetween('tickets.created_at', [$periodStart, $periodEnd])])
                ->orderBy('code')->get();
        }
        if ($section === 'admin' && $path === 'pages/reports') {
            $period = PeriodRange::normalize($request->query('period', 'month'));
            [$periodStart, $periodEnd] = PeriodRange::bounds($period);
            $data['reportPeriod'] = $period;
            $data['reportPeriodOptions'] = PeriodRange::OPTIONS;
            $data['reportPeriodTitle'] = PeriodRange::title($period);
            $campusId = $selectedCampusId;
            $periodTickets = Ticket::whereBetween('created_at', [$periodStart, $periodEnd])
                ->when($campusId, fn ($query) => $query->where('campus_id', $campusId));
            $data['reportCounts'] = (clone $periodTickets)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
            $data['totalTickets'] = (clone $periodTickets)->count();
            $data['resolvedTickets'] = (clone $periodTickets)->whereIn('status', ['resolved', 'closed'])->count();
            $data['equipmentBreakdown'] = Category::query()
                ->withCount(['tickets as tickets_count' => fn($query) => $query->whereBetween('created_at', [$periodStart, $periodEnd])->when($campusId, fn ($query) => $query->where('campus_id', $campusId))])
                ->whereHas('tickets', fn($query) => $query->whereBetween('created_at', [$periodStart, $periodEnd])->when($campusId, fn ($query) => $query->where('campus_id', $campusId)))
                ->orderByDesc('tickets_count')->take(5)->get();
            $resolved = (clone $periodTickets)->whereNotNull('resolved_at')->get(['created_at', 'resolved_at']);
            $averageMinutes = $resolved->avg(fn($ticket) => $ticket->created_at->diffInMinutes($ticket->resolved_at));
            $data['averageResolutionHours'] = number_format(($averageMinutes ?? 0) / 60, 1, ',', '');
        }
        $this->addPageData($request, $section, $path, $data);
        if (isset($data['ticket']) && $data['ticket']->status === 'closed' && in_array($path, ['ticket-detail', 'pages/ticket-detail'], true)) {
            $data['knowledgeSource'] = $data['ticket']->knowledgeSources()->latest('version')->first();
        }

        return response()->view($view, $data);
    }

    public function reportSummary(Request $request)
    {
        abort_unless($request->user()?->canAccessPermission('report.view'), 403);

        $period = PeriodRange::normalize($request->query('period', 'month'));
        [$periodStart, $periodEnd] = PeriodRange::bounds($period);
        $campusId = $request->integer('campus_id')
            ?: ($request->hasSession() ? $request->session()->get('admin_campus_id') : null);
        $periodTickets = Ticket::whereBetween('created_at', [$periodStart, $periodEnd])
            ->when($campusId, fn ($query) => $query->where('campus_id', $campusId));
        $counts = (clone $periodTickets)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $total = (clone $periodTickets)->count();
        $teacherReports = (clone $periodTickets)
            ->whereHas('reporter', fn($reporter) => $reporter->where('role', 'teacher'))->count();
        $resolved = (clone $periodTickets)->whereNotNull('resolved_at')->get(['created_at', 'resolved_at']);
        $averageMinutes = $resolved->avg(fn($ticket) => $ticket->created_at->diffInMinutes($ticket->resolved_at));
        $categories = Category::query()
            ->withCount(['tickets as tickets_count' => fn($query) => $query->whereBetween('created_at', [$periodStart, $periodEnd])->when($campusId, fn ($query) => $query->where('campus_id', $campusId))])
            ->whereHas('tickets', fn($query) => $query->whereBetween('created_at', [$periodStart, $periodEnd])->when($campusId, fn ($query) => $query->where('campus_id', $campusId)))
            ->orderByDesc('tickets_count')->take(5)->get(['id', 'name', 'color']);

        return response()->json([
            'period' => $period,
            'period_title' => PeriodRange::title($period),
            'total' => $total,
            'teacher_reports' => $teacherReports,
            'closed' => (int) ($counts['closed'] ?? 0),
            'resolved' => (int) ($counts['resolved'] ?? 0) + (int) ($counts['closed'] ?? 0),
            'average_hours' => number_format(($averageMinutes ?? 0) / 60, 1, ',', ''),
            'counts' => $counts,
            'categories' => $categories,
            'max_category_count' => (int) ($categories->max('tickets_count') ?? 0),
        ]);
    }

    private function addPageData(Request $request, string $section, string $path, array &$data): void
    {
        $user = $request->user();
        $accessibleCampusIds = $data['accessibleCampusIds'] ?? ($user?->accessibleCampusIds() ?? collect());
        $selectedCampusId = $data['selectedCampusId'] ?? null;

        if ($section === 'admin' && $path === 'pages/incidents') {
            $period = $request->query('period', 'month');
            if (!is_string($period) || ($period !== 'all' && !array_key_exists($period, PeriodRange::OPTIONS))) {
                $period = 'month';
            }
            $data['incidentPeriod'] = $period;
            $focus = $request->query('focus');
            $focusLabels = [
                'today' => 'Phiếu được gửi hôm nay',
                'unassigned' => 'Phiếu chờ phân công',
                'assigned' => 'Phiếu đã phân công, chờ nhân viên bắt đầu',
                'in_progress' => 'Phiếu đang xử lý',
                'resolved' => 'Phiếu nhân viên đã hoàn thành, chờ quản lý xác nhận',
            ];
            if (! is_string($focus) || ! array_key_exists($focus, $focusLabels)) {
                $focus = null;
            }
            $ticketQuery = Ticket::with(['room.building', 'assignee', 'schedules', 'reporter:id,name,role', 'category'])
                ->when($selectedCampusId, fn ($query) => $query->where('campus_id', $selectedCampusId));
            if ($period !== 'all') {
                $ticketQuery->whereBetween('created_at', PeriodRange::bounds($period));
            }
            match ($focus) {
                'today' => $ticketQuery->whereBetween('created_at', PeriodRange::bounds('day')),
                'unassigned' => $ticketQuery->pendingAssignment(),
                'assigned' => $ticketQuery->where('status', 'assigned'),
                'in_progress' => $ticketQuery->where('status', 'in_progress'),
                'resolved' => $ticketQuery->where('status', 'resolved'),
                default => null,
            };
            $data['tickets'] = $ticketQuery->latest('updated_at')->orderByDesc('id')->get();
            $data['incidentFocus'] = $focus;
            $data['incidentFocusLabel'] = $focus ? $focusLabels[$focus] : null;
            $campusTickets = Ticket::query()->when($selectedCampusId, fn ($query) => $query->where('campus_id', $selectedCampusId));
            $data['incidentCounts'] = [
                'all' => (clone $campusTickets)->count(),
                'pending' => $data['pendingTicketCount'],
                'in_progress' => (clone $campusTickets)->where('status', 'in_progress')->count(),
                'rejected' => (clone $campusTickets)->where('status', 'rejected')->count(),
                'completed_month' => (clone $campusTickets)->whereIn('status', ['resolved', 'closed'])
                    ->whereBetween('resolved_at', PeriodRange::bounds('month'))->count(),
            ];
            $data['incidentEquipmentLabels'] = Ticket::query()
                ->when($selectedCampusId, fn ($query) => $query->where('campus_id', $selectedCampusId))
                ->whereNotNull('equipment_label')->distinct()->orderBy('equipment_label')->pluck('equipment_label');
            $data['incidentBuildings'] = Building::when($selectedCampusId, fn ($query) => $query->where('campus_id', $selectedCampusId))
                ->orderBy('name')->get(['code', 'name']);
        }
        if ($section === 'admin' && $path === 'pages/notifications') {
            $data['notificationGroups'] = $this->groupNotifications($data['notifications']);
            $ticketIds = $data['notifications']
                ->map(fn($notification) => $notification->data['ticket_id'] ?? null)
                ->filter()
                ->unique()
                ->values();
            $data['notificationTickets'] = Ticket::with('category:id,name,color')
                ->whereIn('id', $ticketIds)
                ->get()
                ->keyBy('id');
        }
        if ($section === 'admin' && $path === 'pages/locations') {
            $data['buildings'] = Building::with('campus')->withCount(['rooms', 'openTickets'])
                ->when($selectedCampusId, fn ($query) => $query->where('campus_id', $selectedCampusId))
                ->orderBy('code')->get();
            $data['roomCount'] = $data['buildings']->sum('rooms_count');
        }
        if ($section === 'admin' && $path === 'pages/building-detail') {
            $data['building'] = Building::with(['rooms.equipment', 'rooms.tickets'])
                ->when($selectedCampusId, fn ($query) => $query->where('campus_id', $selectedCampusId))
                ->where('code', $request->query('code', 'A'))->firstOrFail();
        }
        if ($section === 'admin' && $path === 'pages/room-detail') {
            $data['room'] = Room::with(['building.campus', 'equipment', 'tickets'])->findOrFail($request->integer('room'));
            if ($request->user()->canAccessPermission('location.edit')) {
                $data['devices'] = $data['room']->equipment->where('status', 'active');
                $data['categories'] = Category::orderBy('name')->get();
            }
        }
        if ($section === 'admin' && in_array($path, ['pages/ticket-detail', 'pages/ticket-review'], true)) {
            $data['ticket'] = Ticket::with(['room.building', 'room.equipment', 'category', 'reporter', 'assignee', 'reportAttachments', 'repairAttachments', 'logs.user', 'schedules'])
                ->findOrFail($request->integer('ticket'));
            $data['staffTicketNote'] = $this->staffTicketNote($data['ticket']);
            if ($path === 'pages/ticket-detail') {
                $staffQuery = User::where('role', 'staff')->where('is_deleted', false)
                    ->whereHas('campuses', fn ($campuses) => $campuses->whereKey($data['ticket']->campus_id));
                if ($data['ticket']->category_id) {
                    $staffQuery->whereHas('categories', fn($query) => $query->whereKey($data['ticket']->category_id));
                }
                $data['staffMembers'] = $staffQuery
                    ->whereHas('accessRoles.permissions', fn ($permissions) => $permissions->where('slug', 'work.ticket.view'))
                    ->whereHas('accessRoles.permissions', fn ($permissions) => $permissions->where('slug', 'work.ticket.update'))
                    ->whereHas('accessRoles.permissions', fn ($permissions) => $permissions->where('slug', 'work.schedule.view'))
                    ->whereHas('accessRoles.permissions', fn ($permissions) => $permissions->where('slug', 'work.schedule.acknowledge'))
                    ->orderBy('name')->get();
            }
        }
        if ($section === 'admin' && $path === 'pages/maintenance') {
            $data['maintenanceRooms'] = Room::with('building.campus')
                ->when($selectedCampusId, fn ($query) => $query->whereHas('building', fn ($buildings) => $buildings->where('campus_id', $selectedCampusId)))
                ->orderBy('name')->get();
            $lastMaintenances = MaintenanceVisit::whereIn('room_id', $data['maintenanceRooms']->pluck('id'))
                ->where('status', 'completed')->whereNotNull('completed_at')
                ->selectRaw('room_id, MAX(completed_at) as last_completed_at')->groupBy('room_id')->get()->keyBy('room_id');
            $roomsWithActiveMaintenance = MaintenanceVisit::whereIn('room_id', $data['maintenanceRooms']->pluck('id'))
                ->whereIn('status', ['scheduled', 'in_progress', 'pending_review'])
                ->pluck('room_id')->unique();
            $data['maintenanceRooms']->each(function (Room $room) use ($lastMaintenances, $roomsWithActiveMaintenance): void {
                $last = $lastMaintenances->get($room->id)?->last_completed_at;
                $lastAt = $last ? Carbon::parse($last)->setTimezone(VietnamTime::ZONE) : null;
                $days = $lastAt ? (int) $lastAt->startOfDay()->diffInDays(VietnamTime::today()) : null;
                $room->setAttribute('last_maintenance_at', $lastAt);
                $room->setAttribute('days_since_maintenance', $days);
                $room->setAttribute('days_overdue', $days === null ? null : max(0, $days - (int) $room->maintenance_interval_days));
                $room->setAttribute('maintenance_due',
                    ! $roomsWithActiveMaintenance->contains($room->id)
                    && ($days === null || $days >= (int) $room->maintenance_interval_days));
            });
            $data['maintenanceBuildings'] = $request->user()->canAccessPermission('maintenance.create')
                ? $data['maintenanceRooms']->pluck('building')->filter()->unique('id')->sortBy('name')->values() : collect();
            $filters = $request->validate([
                'history_campus_id' => ['nullable', 'integer'],
                'room_id' => ['nullable', 'integer'],
                'building_id' => ['nullable', 'integer'],
                'floor' => ['nullable', Rule::in([...range(0, 99), 'unknown'])],
                'staff_id' => ['nullable', 'integer'],
                'status' => ['nullable', 'in:scheduled,in_progress,pending_review,completed,cancelled'],
                'date_from' => ['nullable', 'date'],
                'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            ]);
            $roomFilter = $filters['room_id'] ?? null;
            $historyCampusFilter = $selectedCampusId === null ? ($filters['history_campus_id'] ?? null) : null;
            $buildingFilter = $filters['building_id'] ?? null;
            $floorFilter = $filters['floor'] ?? null;
            $staffFilter = $filters['staff_id'] ?? null;
            $statusFilter = $filters['status'] ?? null;
            abort_if($roomFilter && ! $data['maintenanceRooms']->contains('id', (int) $roomFilter), 404);
            abort_if($historyCampusFilter !== null && ! $accessibleCampusIds->contains((int) $historyCampusFilter), 404);
            abort_if($buildingFilter && ! $data['maintenanceRooms']->pluck('building.id')->contains((int) $buildingFilter), 404);
            $data['maintenanceRoomFilter'] = $roomFilter ? (int) $roomFilter : null;
            $data['maintenanceStaff'] = $request->user()->canAccessPermission('maintenance.create') ? User::with('campuses:id,name')->where('role', 'staff')
                ->where('is_deleted', false)
                ->whereHas('campuses', fn ($campuses) => $campuses->whereIn('campuses.id', $accessibleCampusIds))
                ->when($selectedCampusId, fn ($query) => $query->whereHas('campuses', fn ($campuses) => $campuses->whereKey($selectedCampusId)))
                ->orderBy('name')->get()->filter(fn (User $member) => $member->canAccessPermission('work.schedule.view')) : collect();
            $accessibleStaff = User::with('campuses:id,name')->where('role', 'staff')
                ->where('is_deleted', false)
                ->whereHas('campuses', fn ($campuses) => $campuses->whereIn('campuses.id', $accessibleCampusIds))
                ->when($selectedCampusId, fn ($query) => $query->whereHas('campuses', fn ($campuses) => $campuses->whereKey($selectedCampusId)))
                ->orderBy('name')->get()->filter(fn (User $member) => $member->canAccessPermission('work.schedule.view'))->values();
            abort_if($staffFilter && ! $accessibleStaff->contains('id', (int) $staffFilter), 404);
            $data['maintenanceFilterBuildings'] = $data['maintenanceRooms']->pluck('building')->filter()->unique('id')->sortBy('name')->values();
            $data['maintenanceFilterStaff'] = $accessibleStaff;
            $data['maintenanceFilters'] = [
                'history_campus_id' => $historyCampusFilter,
                'room_id' => $roomFilter, 'building_id' => $buildingFilter, 'staff_id' => $staffFilter,
                'floor' => $floorFilter,
                'status' => $statusFilter, 'date_from' => $filters['date_from'] ?? null, 'date_to' => $filters['date_to'] ?? null,
            ];
            $data['maintenanceVisits'] = MaintenanceVisit::with(['campus:id,name', 'room:id,floor', 'staff:id,name', 'staffMembers:id,name'])
                ->when($historyCampusFilter, fn ($query) => $query->where('campus_id', $historyCampusFilter))
                ->when($roomFilter, fn ($query) => $query->where('room_id', $roomFilter))
                ->when($buildingFilter || $floorFilter !== null, fn ($query) => $query->whereHas('room', fn ($room) => $room
                    ->when($buildingFilter, fn ($room) => $room->where('building_id', $buildingFilter))
                    ->when($floorFilter !== null, fn ($room) => $room->where('floor', $floorFilter === 'unknown' ? null : (int) $floorFilter))))
                ->when($staffFilter, fn ($query) => $query->where(fn ($assigned) => $assigned->where('staff_id', $staffFilter)
                    ->orWhereHas('staffMembers', fn ($members) => $members->where('users.id', $staffFilter))))
                ->when($statusFilter, fn ($query) => $query->where('status', $statusFilter))
                ->when($filters['date_from'] ?? null, fn ($query, $date) => $query->whereDate('starts_at', '>=', $date))
                ->when($filters['date_to'] ?? null, fn ($query, $date) => $query->whereDate('starts_at', '<=', $date))
                ->when($request->filled('visit'), fn ($query) => $query->whereKey($request->integer('visit')))
                ->orderByDesc('starts_at')->paginate(24)->withQueryString();
        }
        if ($section === 'admin' && $path === 'pages/maintenance-detail') {
            $visitId = $request->validate(['visit' => ['required', 'integer']])['visit'];
            $data['maintenanceVisit'] = MaintenanceVisit::with(['campus:id,name', 'room.building', 'staff:id,name', 'staffMembers:id,name', 'attachments.uploader:id,name', 'reviewer:id,name'])
                ->whereIn('campus_id', $accessibleCampusIds)
                ->when($selectedCampusId, fn ($query) => $query->where('campus_id', $selectedCampusId))
                ->findOrFail($visitId);
            $batchQuery = MaintenanceVisit::with(['room:id,floor', 'staff:id,name', 'staffMembers:id,name'])
                ->where('campus_id', $data['maintenanceVisit']->campus_id);
            $data['maintenanceBatchVisits'] = $data['maintenanceVisit']->batch_id
                ? $batchQuery->where('batch_id', $data['maintenanceVisit']->batch_id)->orderBy('building_name')->orderBy('room_name')->get()
                : collect([$data['maintenanceVisit']]);
        }
        if ($section === 'admin' && $path === 'pages/schedule') {
            $canViewMaintenance = $request->user()->canAccessPermission('maintenance.view');
            $canCreateMaintenance = $request->user()->canAccessPermission('maintenance.create');
            $data['maintenanceRooms'] = $canCreateMaintenance ? Room::with('building.campus')
                ->whereHas('building', fn ($buildings) => $buildings->whereIn('campus_id', $accessibleCampusIds)
                    ->when($selectedCampusId, fn ($query) => $query->where('campus_id', $selectedCampusId)))
                ->orderBy('name')->get() : collect();
            $data['maintenanceBuildings'] = $data['maintenanceRooms']->pluck('building')->filter()->unique('id')->sortBy('name')->values();
            $data['maintenanceStaff'] = $canCreateMaintenance ? User::with('campuses:id,name')->where('role', 'staff')->where('is_deleted', false)
                ->whereHas('campuses', fn ($campuses) => $campuses->whereIn('campuses.id', $accessibleCampusIds))
                ->orderBy('name')->get()->filter(fn (User $member) => $member->canAccessPermission('work.schedule.view')) : collect();
            $data['maintenanceCalendarEvents'] = $canViewMaintenance ? MaintenanceVisit::with(['campus:id,name', 'room:id,floor', 'staff:id,name', 'staffMembers:id,name'])
                ->where('starts_at', '>=', VietnamTime::now()->subMonths(6))->orderBy('starts_at')->get()
                ->map(fn (MaintenanceVisit $visit) => [
                    'id' => $visit->id, 'date' => $visit->starts_at->format('Y-m-d'),
                    'time' => ($visit->starts_at->format('H:i:s') === '00:00:00' && $visit->ends_at->format('H:i:s') >= '23:59:59') ? 'Cả ngày' : $visit->starts_at->format('H:i'), 'title' => $visit->title,
                    'room' => $visit->room_name, 'building' => $visit->building_name,
                    'location_label' => $visit->locationLabel(),
                    'staff_name' => $visit->staffMembers->pluck('name')->join(', ') ?: $visit->staff?->name, 'campus_name' => $visit->campus?->name,
                    'status' => $visit->status,
                ])->values() : collect();
            $data['schedules'] = TicketSchedule::with(['ticket.room.building', 'ticket.category', 'staff'])
                ->where('status', '!=', 'cancelled')
                ->when($selectedCampusId, fn ($query) => $query->whereHas('ticket', fn ($tickets) => $tickets->where('campus_id', $selectedCampusId)))
                ->orderBy('starts_at')->get();
            $data['scheduleEvents'] = $data['schedules']->map(fn($schedule) => [
                'id' => $schedule->id,
                'ticket_id' => $schedule->ticket_id,
                'ticket_number' => $schedule->ticket->ticket_number,
                'title' => $schedule->ticket->title,
                'room' => $schedule->ticket->room?->code,
                'room_name' => $schedule->ticket->room?->name ?: ($schedule->ticket->room_label ?: ($schedule->ticket->room?->code ?: 'Chưa xác định phòng')),
                'date' => $schedule->starts_at->format('Y-m-d'),
                'time' => $schedule->starts_at->format('H:i'),
                'duration_minutes' => $schedule->ends_at ? (int) $schedule->starts_at->diffInMinutes($schedule->ends_at) : 60,
                'staff_id' => $schedule->staff_id,
                'staff_name' => $schedule->staff->name,
                'category_id' => $schedule->ticket->category_id,
                'category_name' => $schedule->ticket->category?->name ?? 'Chưa phân loại',
                'category_color' => $schedule->ticket->category?->color ?? '#64748B',
                'ticket_status' => $schedule->ticket->status,
                'schedule_status' => $schedule->status,
                'note' => $schedule->note ?? '',
            ])->values();
            $data['staffMembers'] = User::with(['categories:id,name,color', 'campuses:id,name'])
                ->where('role', 'staff')->where('is_deleted', false)
                ->whereHas('accessRoles.permissions', fn ($permissions) => $permissions->where('slug', 'work.ticket.view'))
                ->whereHas('accessRoles.permissions', fn ($permissions) => $permissions->where('slug', 'work.ticket.update'))
                ->whereHas('accessRoles.permissions', fn ($permissions) => $permissions->where('slug', 'work.schedule.view'))
                ->whereHas('accessRoles.permissions', fn ($permissions) => $permissions->where('slug', 'work.schedule.acknowledge'))
                ->whereHas('campuses', fn ($campuses) => $campuses->whereIn('campuses.id', $request->user()->accessibleCampusIds()))
                ->when($selectedCampusId, fn ($query) => $query->whereHas('campuses', fn ($campuses) => $campuses->whereKey($selectedCampusId)))
                ->orderBy('name')->get();
            $data['tickets'] = Ticket::with(['category', 'room'])
                ->when($selectedCampusId, fn ($query) => $query->where('campus_id', $selectedCampusId))
                ->pendingAssignment()
                ->whereDoesntHave('schedules', fn($query) => $query->where('status', '!=', 'cancelled'))
                ->latest()
                ->get();
            $data['categories'] = Category::orderBy('name')->get();
            $data['scheduleCounts'] = [
                'today' => TicketSchedule::where('status', '!=', 'cancelled')
                    ->when($selectedCampusId, fn ($query) => $query->whereHas('ticket', fn ($tickets) => $tickets->where('campus_id', $selectedCampusId)))
                    ->whereDate('starts_at', VietnamTime::today())->count()
                    + MaintenanceVisit::where('status', '!=', 'cancelled')->whereDate('starts_at', VietnamTime::today())->count(),
                'unassigned' => Ticket::when($selectedCampusId, fn ($query) => $query->where('campus_id', $selectedCampusId))
                    ->pendingAssignment()
                    ->whereDoesntHave('schedules', fn($query) => $query->where('status', '!=', 'cancelled'))
                    ->count(),
                'staff' => \App\Models\User::where('role', 'staff')->where('is_deleted', false)->count(),
                'completed_today' => Ticket::whereIn('status', ['resolved', 'closed'])
                    ->when($selectedCampusId, fn ($query) => $query->where('campus_id', $selectedCampusId))
                    ->whereBetween('resolved_at', PeriodRange::bounds('day'))->count()
                    + MaintenanceVisit::where('status', 'completed')->whereBetween('completed_at', PeriodRange::bounds('day'))->count(),
            ];
        }
        if ($section === 'admin' && $path === 'pages/categories') {
            $data['categories'] = Category::orderBy('name')->get();
        }
        if ($section === 'admin' && $path === 'pages/users') {
            $data['users'] = User::whereIn('role', ['student', 'teacher'])->withCount('reportedTickets')->orderBy('name')->get();
            $data['monthlyTicketCount'] = Ticket::whereBetween('created_at', PeriodRange::bounds('month'))
                ->whereHas('reporter', fn($query) => $query->whereIn('role', ['student', 'teacher']))
                ->count();
        }
        if ($section === 'admin' && $path === 'pages/user-detail') {
            $data['student'] = User::whereIn('role', ['student', 'teacher'])
                ->withCount('reportedTickets')
                ->findOrFail($request->integer('user'));
            $data['reportedTicketPage'] = Ticket::with(['room.building', 'category', 'assignee'])
                ->where('reporter_id', $data['student']->id)->latest()->paginate(15)->withQueryString();
            $data['reportedTicketsInProgress'] = Ticket::where('reporter_id', $data['student']->id)
                ->whereIn('status', ['assigned', 'in_progress'])->count();
            $data['reportedTicketsResolved'] = Ticket::where('reporter_id', $data['student']->id)
                ->whereIn('status', ['resolved', 'closed'])->count();
            $data['reportedTicketsRejected'] = Ticket::where('reporter_id', $data['student']->id)
                ->where('status', 'rejected')->count();
        }
        if ($section === 'admin' && $path === 'pages/team-detail') {
            $data['teamMember'] = User::whereIn('role', ['admin', 'staff'])
                ->whereHas('campuses', fn ($campuses) => $campuses->whereIn('campuses.id', $accessibleCampusIds))
                ->whereDoesntHave('campuses', fn ($campuses) => $campuses->whereNotIn('campuses.id', $accessibleCampusIds))
                ->with('categories:id,name,color')
                ->withCount('assignedTickets')
                ->findOrFail($request->integer('user'));
            $data['assignedTicketPage'] = Ticket::with(['room.building', 'category', 'assignee'])
                ->where('assigned_to_id', $data['teamMember']->id)->latest()->paginate(15)->withQueryString();
            $data['teamScheduleCount'] = $data['teamMember']->role === 'staff'
                ? TicketSchedule::where('staff_id', $data['teamMember']->id)->count()
                : 0;
            $data['teamSchedules'] = $data['teamMember']->role === 'staff'
                ? TicketSchedule::with(['ticket.room.building', 'ticket.category'])
                ->where('staff_id', $data['teamMember']->id)
                ->orderByDesc('starts_at')->take(10)->get()
                : collect();
        }
        if ($section === 'admin' && $path === 'pages/team') {
            $data['teamUsers'] = User::with(['categories:id,name,color', 'campuses:id,code,name', 'accessRoles:id,name,audience'])
                ->withCount('assignedTickets')->whereIn('role', ['admin', 'staff'])
                ->whereHas('campuses', fn ($query) => $query->whereIn('campuses.id', $request->user()->accessibleCampusIds()))
                ->whereDoesntHave('campuses', fn ($query) => $query->whereNotIn('campuses.id', $request->user()->accessibleCampusIds()))
                ->when($selectedCampusId, fn ($query) => $query->whereHas('campuses', fn ($campuses) => $campuses->whereKey($selectedCampusId)))
                ->orderBy('role')->orderBy('name')->get();
            $data['managementUsers'] = $data['teamUsers']->where('role', 'admin');
            $roleQuery = \App\Models\AccessRole::where('audience', 'admin')->orderBy('name')
                ->whereDoesntHave('permissions', fn ($permissions) => $permissions->where('slug', 'access.manage'));
            if (! $request->user()->is_system_admin) {
                $roleQuery->whereDoesntHave('permissions', fn ($permissions) => $permissions->whereIn('slug', ['access.manage', 'access.assign']));
            }
            $data['accessRoles'] = $roleQuery->get();
            $data['staffUsers'] = $data['teamUsers']->where('role', 'staff');
            $data['categories'] = Category::orderBy('name')->get(['id', 'name', 'color']);
        }
        if ($section === 'customer' && $path === 'tickets') {
            $data['categories'] = Category::orderBy('name')->get(['id', 'name', 'color']);
            $selectedCategoryId = $request->query('category_id');
            $ticketQuery = Ticket::with(['room.building', 'category'])->where('reporter_id', $user->id);
            if (is_scalar($selectedCategoryId) && ctype_digit((string) $selectedCategoryId)) {
                $ticketQuery->where('category_id', (int) $selectedCategoryId);
            } else {
                $selectedCategoryId = '';
            }
            $searchInput = $request->query('q');
            $ticketSearch = is_string($searchInput) ? trim($searchInput) : '';
            if ($ticketSearch !== '') {
                $searchPattern = '%' . $ticketSearch . '%';
                $ticketQuery->where(function ($query) use ($searchPattern) {
                    $query->where('ticket_number', 'like', $searchPattern)
                        ->orWhere('title', 'like', $searchPattern)
                        ->orWhere('description', 'like', $searchPattern)
                        ->orWhere('room_label', 'like', $searchPattern)
                        ->orWhere('building_label', 'like', $searchPattern)
                        ->orWhere('equipment_label', 'like', $searchPattern)
                        ->orWhereHas('room', fn($room) => $room->where('name', 'like', $searchPattern)->orWhere('code', 'like', $searchPattern))
                        ->orWhereHas('room.building', fn($building) => $building->where('name', 'like', $searchPattern))
                        ->orWhereHas('category', fn($category) => $category->where('name', 'like', $searchPattern));
                });
            }
            $data['ticketSearch'] = $ticketSearch;
            $data['selectedCategoryId'] = (string) $selectedCategoryId;
            $data['tickets'] = $ticketQuery->latest()->paginate(15)->withQueryString();
        }
        if ($section === 'customer' && $path === 'notifications') {
            $data['notifications'] = $user->activityNotifications()->latest()->get();
            $data['notificationGroups'] = $this->groupNotifications($data['notifications']);
        }
        if ($section === 'customer' && $path === 'ticket-detail') {
            $data['ticket'] = Ticket::with(['room.building', 'category', 'assignee', 'reportAttachments', 'logs.user', 'schedules'])
                ->where('reporter_id', $user->id)->findOrFail($request->integer('ticket'));
            $data['buildings'] = Building::with('rooms')->orderBy('code')->get();
            $data['categories'] = Category::orderBy('name')->get(['id', 'name']);
        }
        if ($section === 'customer' && $path === 'index') {
            $data['ticketCounts'] = Ticket::where('reporter_id', $user->id)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
            $data['recentTickets'] = Ticket::with('room.building')->where('reporter_id', $user->id)->latest()->take(5)->get();
        }
        if ($section === 'staff' && $path === 'index') {
            $data['categories'] = Category::orderBy('name')->get(['id', 'name', 'color']);
            $scheduleQuery = fn($query) => $query->orderBy('starts_at');
            if ($user->role === 'staff') {
                $scheduleQuery = fn($query) => $query->where('staff_id', $user->id)->orderBy('starts_at');
            }
            $tickets = Ticket::with(['room.building', 'category', 'schedules' => function ($query) use ($scheduleQuery) {
                $scheduleQuery($query)->where('status', '!=', 'cancelled');
            }]);
            $ticketCounts = Ticket::query();
            $todaySchedules = TicketSchedule::where('status', '!=', 'cancelled');
            if ($user->role !== 'admin') {
                $tickets->where('assigned_to_id', $user->id);
                $ticketCounts->where('assigned_to_id', $user->id);
                $todaySchedules->where('staff_id', $user->id);
            }
            $data['tickets'] = $tickets->latest()->get();
            $data['ticketCounts'] = $ticketCounts->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
            $data['todaySchedules'] = $todaySchedules->whereDate('starts_at', VietnamTime::today())->get();

            $calendarPeriod = $request->query('period') === 'week' ? 'week' : 'month';
            $monthInput = $request->query('month');
            $calendarMonth = is_string($monthInput) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthInput)
                ? Carbon::createFromFormat('!Y-m', $monthInput, VietnamTime::ZONE)
                : VietnamTime::now()->startOfMonth();
            $calendarMonth = $calendarMonth ?: VietnamTime::now()->startOfMonth();
            $selectedDateInput = $request->query('day');
            $selectedDate = is_string($selectedDateInput) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDateInput)
                ? Carbon::createFromFormat('!Y-m-d', $selectedDateInput, VietnamTime::ZONE)
                : null;
            if (!$selectedDate) {
                $selectedDate = $calendarPeriod === 'week'
                    ? VietnamTime::today()->toImmutable()
                    : ($calendarMonth->isSameMonth(VietnamTime::today()) ? VietnamTime::today()->toImmutable() : $calendarMonth->copy());
            }
            if ($calendarPeriod === 'week') {
                $calendarStart = $selectedDate->copy()->startOfWeek(Carbon::MONDAY);
                $calendarEnd = $selectedDate->copy()->endOfWeek(Carbon::SUNDAY);
                $calendarMonth = $selectedDate->copy()->startOfMonth();
            } else {
                if ($selectedDate->format('Y-m') !== $calendarMonth->format('Y-m')) {
                    $selectedDate = $calendarMonth->isSameMonth(VietnamTime::today()) ? VietnamTime::today()->toImmutable() : $calendarMonth->copy();
                }
                $calendarStart = $calendarMonth->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
                $calendarEnd = $calendarMonth->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
            }

            $calendarSchedules = TicketSchedule::with(['ticket.room.building', 'ticket.category'])
                ->where('status', '!=', 'cancelled')
                ->whereBetween('starts_at', [$calendarStart->copy()->startOfDay(), $calendarEnd->copy()->endOfDay()]);
            if ($user->role !== 'admin') $calendarSchedules->where('staff_id', $user->id);
            $calendarSchedules = $calendarSchedules->orderBy('starts_at')->get();

            $calendarMaintenanceVisits = MaintenanceVisit::query()
                ->where(fn ($query) => $query->where('staff_id', $user->id)
                    ->orWhereHas('staffMembers', fn ($members) => $members->where('users.id', $user->id)))
                ->where('status', '!=', 'cancelled')
                ->whereBetween('starts_at', [$calendarStart->copy()->startOfDay(), $calendarEnd->copy()->endOfDay()])
                ->orderBy('starts_at')->get();

            $calendarDays = collect();
            for ($day = $calendarStart->copy(); $day->lte($calendarEnd); $day = $day->addDay()) {
                $date = $day->copy();
                $calendarDays->push([
                    'date' => $date,
                    'in_month' => $calendarPeriod === 'week' || $date->month === $calendarMonth->month,
                    'is_today' => $date->isToday(),
                    'is_selected' => $date->isSameDay($selectedDate),
                    'schedules' => $calendarSchedules->filter(fn($schedule) => $schedule->starts_at->isSameDay($date))->values(),
                    'maintenance_visits' => $calendarMaintenanceVisits->filter(fn ($visit) => $visit->starts_at->isSameDay($date))->values(),
                ]);
            }

            $data['calendarMonth'] = $calendarMonth;
            $data['calendarPeriod'] = $calendarPeriod;
            $data['calendarStart'] = $calendarStart;
            $data['calendarEnd'] = $calendarEnd;
            $data['calendarDays'] = $calendarDays;
            $data['calendarCategories'] = $calendarSchedules->pluck('ticket.category')->filter()->unique('id')->take(5)->values();
            $data['calendarMaintenanceVisits'] = $calendarMaintenanceVisits;
            $data['hasCalendarEvents'] = $calendarSchedules->isNotEmpty() || $calendarMaintenanceVisits->isNotEmpty();
            $data['selectedDate'] = $selectedDate;
            $data['selectedDaySchedules'] = $calendarSchedules
                ->filter(fn($schedule) => $schedule->starts_at->isSameDay($selectedDate))->values();
            $data['selectedDayMaintenanceVisits'] = $calendarMaintenanceVisits
                ->filter(fn ($visit) => $visit->starts_at->isSameDay($selectedDate))->values();
        }
        if ($section === 'staff' && $path === 'schedule') {
            $weekInput = $request->query('week');
            $weekDate = is_string($weekInput) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekInput)
                ? Carbon::createFromFormat('!Y-m-d', $weekInput, VietnamTime::ZONE)
                : VietnamTime::today()->toImmutable();
            $weekDate = $weekDate ?: VietnamTime::today()->toImmutable();
            $weekStart = $weekDate->copy()->startOfWeek(Carbon::MONDAY);
            $weekEnd = $weekDate->copy()->endOfWeek(Carbon::SUNDAY);

            $schedules = TicketSchedule::with('ticket.room.building', 'ticket.category')
                ->where('status', '!=', 'cancelled')
                ->whereBetween('starts_at', [$weekStart->copy()->startOfDay(), $weekEnd->copy()->endOfDay()]);
            if ($user->role !== 'admin') $schedules->where('staff_id', $user->id);
            $schedules = $schedules->orderBy('starts_at')->get();
            $weekDays = collect();
            for ($day = $weekStart->copy(); $day->lte($weekEnd); $day = $day->addDay()) {
                $date = $day->copy();
                $weekDays->push([
                    'date' => $date,
                    'is_today' => $date->isToday(),
                    'schedules' => $schedules->filter(fn($schedule) => $schedule->starts_at->isSameDay($date))->values(),
                ]);
            }
            $data['maintenanceWeekVisits'] = MaintenanceVisit::with(['campus:id,name', 'staffMembers:id,name'])
                ->where(fn ($query) => $query->where('staff_id', $request->user()->id)
                    ->orWhereHas('staffMembers', fn ($members) => $members->where('users.id', $request->user()->id)))
                ->where('status', '!=', 'cancelled')
                ->whereBetween('starts_at', [$weekStart->copy()->startOfDay(), $weekEnd->copy()->endOfDay()])
                ->orderBy('starts_at')->get();
            $data['schedules'] = $schedules;
            $data['weekDate'] = $weekDate;
            $data['weekStart'] = $weekStart;
            $data['weekEnd'] = $weekEnd;
            $data['weekDays'] = $weekDays;
        }
        if ($section === 'staff' && $path === 'notifications') {
            $data['notifications'] = $user->activityNotifications()->latest()->get();
            $data['notificationGroups'] = $this->groupNotifications($data['notifications']);
            $accessibleTickets = Ticket::whereIn('id', $data['notificationGroups']->pluck('ticket_id')->filter());
            if ($user->role !== 'admin') $accessibleTickets->where('assigned_to_id', $user->id);
            $data['accessibleTicketIds'] = $accessibleTickets->pluck('id');
        }
        if ($section === 'staff' && $path === 'ticket-detail') {
            $scheduleQuery = fn($query) => $query->orderBy('starts_at');
            if ($user->role === 'staff') {
                $scheduleQuery = fn($query) => $query->where('staff_id', $user->id)->orderBy('starts_at');
            }
            $ticket = Ticket::with(['room.building', 'room.equipment', 'reporter', 'reportAttachments', 'repairAttachments', 'logs.user', 'schedules' => function ($query) use ($scheduleQuery) {
                $scheduleQuery($query)->where('status', '!=', 'cancelled');
            }]);
            if ($user->role !== 'admin') $ticket->where('assigned_to_id', $user->id);
            $data['ticket'] = $ticket->findOrFail($request->integer('ticket'));
        }
    }

    private function staffTicketNote(Ticket $ticket): ?array
    {
        if (! in_array($ticket->status, ['in_progress', 'resolved', 'closed'], true)) {
            return null;
        }

        $logs = $ticket->logs->sortByDesc('id');
        $reopened = $logs->firstWhere('to_status', 'reopened');
        $canShowResult = in_array($ticket->status, ['resolved', 'closed'], true);
        $log = $logs->first(fn ($item) => $item->id > ($reopened?->id ?? 0) && filled($item->note)
            && (($canShowResult && $item->to_status === 'resolved')
                || ($item->from_status === 'in_progress' && $item->to_status === 'in_progress'
                    && $item->user?->role === 'staff')));

        $currentResult = $canShowResult && filled($ticket->resolution_note)
            && ($ticket->status === 'resolved' || ! $reopened || $ticket->resolved_at?->gt($reopened->created_at));
        $note = $currentResult ? $ticket->resolution_note : $log?->note;

        return filled($note) ? [
            'label' => $currentResult || $log?->to_status === 'resolved' ? 'Ghi chú kết quả của nhân viên' : 'Ghi chú tiến độ của nhân viên',
            'text' => $note,
        ] : null;
    }

    private function groupNotifications(Collection $notifications): Collection
    {
        return $notifications
            ->groupBy(function ($notification) {
                $ticketId = $notification->data['ticket_id'] ?? null;
                return $ticketId ? 'ticket:' . $ticketId : 'notification:' . $notification->id;
            })
            ->map(function (Collection $items) {
                $latest = $items->first();
                $ticketId = $latest->data['ticket_id'] ?? null;

                return [
                    'latest' => $latest,
                    'notice' => TicketActivity::displayPayload($latest->data),
                    'ticket_id' => $ticketId,
                    'count' => $items->count(),
                    'unread_count' => $items->whereNull('read_at')->count(),
                    'count_label' => $items->count() . ' cập nhật' . ($items->whereNull('read_at')->count() ? ' | ' . $items->whereNull('read_at')->count() . ' chưa đọc' : ''),
                    'read_url' => $ticketId
                        ? url('/api/notifications/tickets/' . $ticketId . '/read')
                        : url('/api/notifications/' . $latest->id . '/read'),
                ];
            })
            ->values();
    }
}
