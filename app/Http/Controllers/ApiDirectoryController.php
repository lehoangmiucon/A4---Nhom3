<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Room;
use App\Models\Ticket;
use App\Models\TicketSchedule;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ApiDirectoryController extends Controller
{
    private function pageSize(Request $request): int
    {
        return $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']])['per_page'] ?? 15;
    }

    public function team(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'role' => ['nullable', Rule::in(['admin', 'staff'])],
            'status' => ['nullable', Rule::in(['active', 'unverified', 'locked'])],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);
        $query = User::whereIn('role', ['admin', 'staff'])
            ->with(['categories:id,name,color', 'campuses:id,code,name', 'accessRoles:id,name', 'accessRoles.permissions:id,slug'])
            ->whereHas('campuses', fn ($campuses) => $campuses->whereIn('campuses.id', $request->user()->accessibleCampusIds()))
            ->whereDoesntHave('campuses', fn ($campuses) => $campuses->whereNotIn('campuses.id', $request->user()->accessibleCampusIds()))
            ->withCount('assignedTickets');
        if ($request->filled('campus_id')) $query->whereHas('campuses', fn ($campuses) => $campuses->whereKey($request->integer('campus_id')));
        if (!empty($filters['role'])) $query->where('role', $filters['role']);
        if (!empty($filters['search'])) {
            $search = '%'.$filters['search'].'%';
            $query->where(fn ($users) => $users->where('name', 'like', $search)
                ->orWhere('email', 'like', $search)->orWhere('phone', 'like', $search));
        }
        if (!empty($filters['category_id'])) {
            $query->whereHas('categories', fn ($categories) => $categories->whereKey($filters['category_id']));
        }
        if (!empty($filters['status'])) {
            match ($filters['status']) {
                'locked' => $query->where('is_deleted', true),
                'unverified' => $query->where('is_deleted', false)->whereNull('email_verified_at'),
                'active' => $query->where('is_deleted', false)->whereNotNull('email_verified_at'),
            };
        }
        $page = $query->orderBy('name')->paginate($this->pageSize($request))->withQueryString();
        $actor = $request->user();
        $canAssign = $actor->is_system_admin || $actor->canAccessPermission('access.assign');
        $page->getCollection()->each(function (User $member) use ($actor, $canAssign): void {
            $targetHasHighRole = $member->accessRoles->contains(
                fn ($role) => $role->permissions->contains(
                    fn ($permission) => in_array($permission->slug, ['access.manage', 'access.assign'], true)
                )
            );
            $member->setAttribute('can_assign_roles', $canAssign && $member->role === 'admin'
                && ! $member->isProtectedSystemAccount() && ! $member->is($actor)
                && ($actor->is_system_admin || (! $member->is_system_admin && ! $targetHasHighRole
                    && ! $member->can_manage_campuses && ! $member->can_manage_locations
                    && ! $member->can_manage_manager_accounts)));
            $member->setAttribute('can_delete_manager', $actor->canDeleteManager($member));
        });
        return response()->json($page);
    }

    public function userSummary(): JsonResponse
    {
        $users = User::whereIn('role', ['student', 'teacher']);
        return response()->json(['data' => [
            'total' => (clone $users)->count(),
            'students' => (clone $users)->where('role', 'student')->count(),
            'teachers' => (clone $users)->where('role', 'teacher')->count(),
            'locked' => (clone $users)->where('is_deleted', true)->count(),
            'verified' => (clone $users)->whereNotNull('email_verified_at')->count(),
            'monthly_tickets' => Ticket::whereBetween('created_at', \App\Support\PeriodRange::bounds('month'))
                ->whereHas('reporter', fn ($reporter) => $reporter->whereIn('role', ['student', 'teacher']))->count(),
        ]]);
    }

    public function teamSummary(Request $request): JsonResponse
    {
        $users = User::whereIn('role', ['admin', 'staff'])
            ->whereHas('campuses', fn ($campuses) => $campuses->whereIn('campuses.id', $request->user()->accessibleCampusIds()))
            ->whereDoesntHave('campuses', fn ($campuses) => $campuses->whereNotIn('campuses.id', $request->user()->accessibleCampusIds()));
        if ($request->filled('campus_id')) $users->whereHas('campuses', fn ($campuses) => $campuses->whereKey($request->integer('campus_id')));
        return response()->json(['data' => [
            'total' => (clone $users)->count(),
            'admins' => (clone $users)->where('role', 'admin')->count(),
            'staff' => (clone $users)->where('role', 'staff')->count(),
            'verified' => (clone $users)->whereNotNull('email_verified_at')->count(),
            'locked' => (clone $users)->where('is_deleted', true)->count(),
        ]]);
    }

    public function user(User $user): JsonResponse
    {
        if (in_array($user->role, ['admin', 'staff'], true)) {
            abort_unless(request()->user()->canManageCampusMember($user), 404);
        }
        $user->loadCount(['reportedTickets', 'assignedTickets'])->load('categories:id,name,color');
        return response()->json(['data' => [
            'user' => $user,
            'reported_counts' => $user->reportedTickets()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'assigned_counts' => $user->assignedTickets()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'schedules_count' => TicketSchedule::where('staff_id', $user->id)->count(),
        ]]);
    }

    public function teamMember(User $user): JsonResponse
    {
        abort_unless(in_array($user->role, ['admin', 'staff'], true), 404);
        abort_unless(request()->user()->canManageCampusMember($user), 404);
        return $this->user($user);
    }

    public function reportedTickets(Request $request, User $user): JsonResponse
    {
        return response()->json($user->reportedTickets()->with(['room.building', 'category', 'assignee:id,name'])
            ->latest()->paginate($this->pageSize($request))->withQueryString());
    }

    public function assignedTickets(Request $request, User $user): JsonResponse
    {
        abort_unless(in_array($user->role, ['admin', 'staff'], true), 404);
        abort_unless($request->user()->canManageCampusMember($user), 404);
        return response()->json($user->assignedTickets()->with(['room.building', 'category', 'assignee:id,name'])
            ->latest()->paginate($this->pageSize($request))->withQueryString());
    }

    public function buildingOptions(Request $request): JsonResponse
    {
        $filters = $request->validate(['campus_id' => ['nullable', 'integer', 'exists:campuses,id']]);
        $query = Building::with(['campus:id,code,name', 'rooms'])->orderBy('code');
        if (!empty($filters['campus_id'])) $query->where('campus_id', $filters['campus_id']);
        return response()->json(['data' => $query->get()]);
    }

    public function locationsSummary(Request $request): JsonResponse
    {
        $filters = $request->validate(['campus_id' => ['nullable', 'integer', 'exists:campuses,id']]);
        $buildings = Building::query()->when($filters['campus_id'] ?? null, fn ($query, $id) => $query->where('campus_id', $id));
        $rooms = Room::query()->whereHas('building', fn ($building) => $building->when($filters['campus_id'] ?? null, fn ($query, $id) => $query->where('campus_id', $id)));
        return response()->json(['data' => ['buildings_count' => $buildings->count(), 'rooms_count' => $rooms->count()]]);
    }

    public function building(Building $building): JsonResponse
    {
        return response()->json(['data' => $building->load(['rooms' => fn ($rooms) =>
            $rooms->with('equipment')->withCount('tickets')->orderBy('code')
        ])->loadCount('rooms')]);
    }

    public function room(Request $request, Room $room): JsonResponse
    {
        return response()->json(['data' => [
            'room' => $room->load(['building.campus', 'equipment'])->loadCount('tickets'),
            'tickets' => Ticket::with(['category', 'assignee:id,name'])->where('room_id', $room->id)
                ->latest()->paginate($this->pageSize($request))->withQueryString(),
            'report_url' => url('/r/'.rawurlencode($room->qr_code ?: $room->code)),
        ]]);
    }
}
