<?php

namespace App\Http\Controllers;

use App\Models\TicketSchedule;
use App\Models\User;
use App\Support\ScheduleDelayAlerts;
use App\Support\VietnamTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ApiScheduleController extends Controller
{
    public function alerts(Request $request)
    {
        $canViewSchedules = $request->user()->canAccessPermission('schedule.view');
        $canViewMaintenance = $request->user()->canAccessPermission('maintenance.view');
        abort_unless($canViewSchedules || $canViewMaintenance, 403);
        $campusId = $request->input('campus_id');
        if ($campusId === null && $request->hasSession()) {
            $campusId = $request->session()->get('admin_campus_id');
        }
        abort_if($campusId !== null && (! is_scalar($campusId) || ! ctype_digit((string) $campusId)
            || ! $request->user()->accessibleCampusIds()->contains((int) $campusId)), 403);

        return response()->view('admin.partials.schedule-delay-alerts', [
            'scheduleDelayAlerts' => ScheduleDelayAlerts::forManager(
                $request->user(), $campusId !== null ? (int) $campusId : null, $canViewMaintenance
            ),
        ])->header('Cache-Control', 'no-store');
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'staff_id' => ['nullable', 'integer', 'exists:users,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'ticket_status' => ['nullable', Rule::in(['new', 'assigned', 'in_progress', 'resolved', 'closed', 'reopened', 'rejected'])],
            'status' => ['nullable', Rule::in(['scheduled', 'acknowledged', 'cancelled'])],
            'include_cancelled' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'campus_id' => ['nullable', 'integer', 'exists:campuses,id'],
        ]);
        $query = TicketSchedule::with(['ticket.room.building', 'ticket.category', 'staff:id,name']);
        if ($request->user()->role !== 'admin') {
            $query->where('staff_id', $request->user()->id);
        } elseif (!empty($filters['staff_id'])) {
            $query->where('staff_id', $filters['staff_id']);
        }
        if (!empty($filters['status'])) $query->where('status', $filters['status']);
        elseif (!$request->boolean('include_cancelled')) $query->where('status', '!=', 'cancelled');
        if (!empty($filters['from'])) $query->where('starts_at', '>=', $filters['from'].' 00:00:00');
        if (!empty($filters['to'])) $query->where('starts_at', '<=', $filters['to'].' 23:59:59');
        if (!empty($filters['campus_id'])) {
            $query->whereHas('ticket', fn ($ticket) => $ticket->where('campus_id', $filters['campus_id']));
        }
        if (!empty($filters['category_id'])) {
            $query->whereHas('ticket', fn ($ticket) => $ticket->where('category_id', $filters['category_id']));
        }
        if (!empty($filters['ticket_status'])) {
            $query->whereHas('ticket', fn ($ticket) => $ticket->where('status', $filters['ticket_status']));
        }
        return response()->json($query->orderByDesc('starts_at')->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 50)->withQueryString());
    }

    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'staff_id' => ['required', 'integer', 'exists:users,id'],
        ]);
        $staff = User::whereKey($data['staff_id'])->where('role', 'staff')->where('is_deleted', false)
            ->whereHas('campuses', fn ($campuses) => $campuses->whereIn('campuses.id', $request->user()->accessibleCampusIds()))
            ->firstOrFail();
        $dayStart = VietnamTime::schedule($data['date'])->startOfDay();
        $dayEnd = $dayStart->copy()->addDay();
        $slots = TicketSchedule::withoutGlobalScope('accessible_campuses')
            ->with(['ticket' => fn ($tickets) => $tickets->withoutGlobalScope('accessible_campuses')->select('id', 'status')])
            ->where('staff_id', $staff->id)->where('status', '!=', 'cancelled')
            ->whereBetween('starts_at', [$dayStart->copy()->subDay(), $dayEnd])
            ->orderBy('starts_at')->get()
            ->filter(function (TicketSchedule $schedule) use ($dayStart, $dayEnd): bool {
                $ends = $schedule->ends_at ?? $schedule->starts_at->copy()->addHour();
                return $schedule->starts_at->lt($dayEnd) && $ends->gt($dayStart)
                    && ! in_array($schedule->ticket?->status, ['resolved', 'closed', 'rejected'], true);
            })->map(fn (TicketSchedule $schedule) => [
                'id' => $schedule->id,
                'starts_at' => $schedule->starts_at->toIso8601String(),
                'ends_at' => ($schedule->ends_at ?? $schedule->starts_at->copy()->addHour())->toIso8601String(),
                'in_progress' => $schedule->ticket?->status === 'in_progress',
            ])->values();

        return response()->json(['data' => $slots->sortBy('starts_at')->values(), 'buffer_minutes' => 15]);
    }

    public function show(Request $request, TicketSchedule $schedule): JsonResponse
    {
        abort_unless($request->user()->role === 'admin'
            || (int) $schedule->staff_id === (int) $request->user()->id, 403);
        return response()->json(['data' => $schedule->load(['ticket.room.building', 'ticket.category', 'staff:id,name'])]);
    }
}
