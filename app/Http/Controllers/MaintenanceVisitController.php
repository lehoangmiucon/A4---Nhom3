<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceVisit;
use App\Models\Room;
use App\Models\User;
use App\Notifications\TicketActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MaintenanceVisitController extends Controller
{
    public function options(Request $request): JsonResponse
    {
        $campusIds = $request->user()->accessibleCampusIds();
        $selected = $request->input('campus_id');
        if ($selected && ! $campusIds->contains((int) $selected)) abort(403);
        $rooms = Room::with('building.campus')->whereHas('building', fn ($query) =>
            $query->whereIn('campus_id', $campusIds)
                ->when($selected, fn ($buildings) => $buildings->where('campus_id', $selected)))
            ->orderBy('name')->get()->map(fn (Room $room) => [
                'id' => $room->id, 'name' => $room->name, 'campus_id' => $room->building->campus_id,
                'maintenance_interval_days' => (int) $room->maintenance_interval_days,
                'label' => $room->building->campus?->name.' · '.$room->building->name.' · '.$room->name,
            ]);
        $staff = User::with('campuses:id,name')->where('role', 'staff')->where('is_deleted', false)
            ->whereHas('campuses', fn ($query) => $query->whereIn('campuses.id', $campusIds))
            ->orderBy('name')->get()->filter(fn (User $member) => $member->canAccessPermission('work.schedule.view'))
            ->map(fn (User $member) => [
                'id' => $member->id, 'name' => $member->name,
                'campus_ids' => $member->campuses->pluck('id')->values(),
            ])->values();
        return response()->json(['data' => ['rooms' => $rooms, 'staff' => $staff]]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = MaintenanceVisit::with(['campus:id,name', 'staff:id,name', 'staffMembers:id,name']);
        if ($request->user()->role === 'staff') {
            $query->where(fn ($q) => $q->where('staff_id', $request->user()->id)
                ->orWhereHas('staffMembers', fn ($members) => $members->where('users.id', $request->user()->id)));
        }
        if (! empty($filters['from'])) $query->whereDate('starts_at', '>=', $filters['from']);
        if (! empty($filters['to'])) $query->whereDate('starts_at', '<=', $filters['to']);
        return response()->json($query->orderBy('starts_at')->paginate($filters['per_page'] ?? 50));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'room_id' => ['nullable', 'required_without:room_ids', 'integer', 'exists:rooms,id'],
            'room_ids' => ['nullable', 'required_without:room_id', 'array', 'min:1'],
            'room_ids.*' => ['integer', 'distinct', 'exists:rooms,id'],
            'staff_id' => ['nullable', 'required_without:staff_ids', 'integer', 'exists:users,id'],
            'staff_ids' => ['nullable', 'required_without:staff_id', 'array', 'min:1'],
            'staff_ids.*' => ['integer', 'distinct', 'exists:users,id'],
            'maintenance_interval_days' => ['nullable', 'integer', 'min:30', 'max:3650'],
            'starts_on' => ['nullable', 'required_without:starts_at', 'date_format:Y-m-d', 'after_or_equal:today'],
            'starts_at' => ['nullable', 'required_without:starts_on', 'date', 'after_or_equal:now'],
            'duration_minutes' => ['nullable', 'required_without:starts_on', 'integer', 'min:15', 'max:480', 'multiple_of:15'],
            'title' => ['required', 'string', 'max:160'], 'instructions' => ['nullable', 'string', 'max:3000'],
        ]);
        $roomIds = collect($data['room_ids'] ?? [$data['room_id']])->map(fn ($id) => (int) $id)->unique()->values();
        $staffIds = collect($data['staff_ids'] ?? [$data['staff_id']])->map(fn ($id) => (int) $id)->unique()->values();
        $rooms = Room::with('building.campus')->whereIn('id', $roomIds)->get()->keyBy('id');
        abort_unless($rooms->count() === $roomIds->count(), 403);
        $campusId = (int) $rooms->first()->building?->campus_id;
        abort_unless($campusId && $request->user()->accessibleCampusIds()->contains($campusId), 403);
        foreach ($rooms as $room) {
            if ((int) $room->building?->campus_id !== $campusId) {
                throw ValidationException::withMessages(['room_ids' => 'Các phòng trong cùng một lần bảo trì phải thuộc cùng cơ sở.']);
            }
            abort_unless($room->building->campus?->is_active, 422, 'Cơ sở đã tạm dừng.');
        }
        $selected = $request->input('campus_id');
        if (! $selected && $request->hasSession()) $selected = $request->session()->get('admin_campus_id');
        if ($selected && (int) $selected !== $campusId) {
            throw ValidationException::withMessages(['room_ids' => 'Các phòng phải thuộc cơ sở đang chọn.']);
        }
        $staffMembers = User::whereIn('id', $staffIds)->where('role', 'staff')->where('is_deleted', false)->get()->keyBy('id');
        foreach ($staffIds as $staffId) {
            $member = $staffMembers->get($staffId);
            if (! $member || ! $member->campuses()->whereKey($campusId)->exists() || ! $member->canAccessPermission('work.schedule.view')) {
                throw ValidationException::withMessages(['staff_ids' => 'Tất cả nhân viên phải đang hoạt động tại cơ sở và có quyền xem lịch.']);
            }
        }
        if (! empty($data['starts_on'])) {
            $start = Carbon::parse($data['starts_on'])->startOfDay();
            $end = $start->copy()->endOfDay();
        } else {
            $start = Carbon::parse($data['starts_at']);
            $end = $start->copy()->addMinutes((int) $data['duration_minutes']);
        }
        $batchId = (string) Str::uuid();
        $visits = DB::transaction(function () use ($request, $data, $rooms, $roomIds, $staffIds, $campusId, $start, $end, $batchId) {
            Room::whereIn('id', $roomIds)->orderBy('id')->lockForUpdate()->get();
            $created = collect();
            foreach ($roomIds as $roomId) {
                $room = $rooms[$roomId];
                if (isset($data['maintenance_interval_days'])) {
                    $room->maintenance_interval_days = (int) $data['maintenance_interval_days'];
                    $room->save();
                }
                $visit = MaintenanceVisit::create([
                    'batch_id' => $batchId, 'campus_id' => $campusId, 'room_id' => $room->id, 'room_name' => $room->name,
                    'building_name' => $room->building->name, 'staff_id' => $staffIds->first(),
                    'created_by_id' => $request->user()->id, 'title' => $data['title'],
                    'instructions' => $data['instructions'] ?? null, 'starts_at' => $start,
                    'ends_at' => $end, 'status' => 'scheduled',
                ]);
                $visit->staffMembers()->sync($staffIds->all());
                $created->push($visit);
            }
            return $created;
        });
        foreach ($visits as $visit) {
            $room = $rooms[$visit->room_id];
            foreach ($staffMembers as $member) {
                $member->notify(new TicketActivity([
                    'type' => 'maintenance', 'message' => 'Bạn được phân công bảo trì '.$room->building->name.' · '.$room->name.' ngày '.$start->format('d/m/Y').'.',
                    'notification_title' => 'Lịch bảo trì phòng mới', 'maintenance_visit_id' => $visit->id, 'maintenance_date' => $visit->starts_at->toDateString(), 'campus_id' => $campusId,
                ]));
            }
        }
        $loaded = $visits->map(fn (MaintenanceVisit $visit) => $visit->load(['staff:id,name', 'staffMembers:id,name', 'campus:id,name']))->values();
        return response()->json([
            'message' => $visits->count() === 1 ? 'Đã tạo lịch bảo trì cho 1 phòng.' : 'Đã tạo lịch bảo trì cho '.$visits->count().' phòng.',
            'data' => $loaded->count() === 1 ? $loaded->first() : $loaded,
        ], 201);
    }

    public function cancel(Request $request, MaintenanceVisit $visit): JsonResponse
    {
        abort_unless($request->user()->accessibleCampusIds()->contains((int) $visit->campus_id), 403);
        abort_unless($visit->status === 'scheduled', 422, 'Chỉ có thể hủy ca chưa bắt đầu.');
        $changed = MaintenanceVisit::whereKey($visit->id)->where('status', 'scheduled')
            ->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        abort_unless($changed === 1, 422, 'Ca bảo trì đã được cập nhật ở nơi khác.');
        $visit->refresh();
        $visit->loadMissing('staffMembers');
        $recipients = $visit->staffMembers->isNotEmpty() ? $visit->staffMembers : collect([$visit->staff])->filter();
        $recipients->each(fn (User $member) => $member->notify(new TicketActivity([
            'type' => 'maintenance',
            'message' => 'Lịch bảo trì '.$visit->room_name.' ngày '.$visit->starts_at->format('d/m').' đã bị hủy.',
            'notification_title' => 'Lịch bảo trì đã hủy', 'maintenance_visit_id' => $visit->id, 'maintenance_date' => $visit->starts_at->toDateString(),
            'campus_id' => $visit->campus_id,
        ])));
        return response()->json(['message' => 'Đã hủy lịch bảo trì.', 'data' => $visit->fresh()]);
    }

    public function updateStatus(Request $request, MaintenanceVisit $visit): JsonResponse
    {
        $isManager = $request->user()->role === 'admin'
            && $request->user()->canAccessPermission('maintenance.update')
            && $request->user()->accessibleCampusIds()->contains((int) $visit->campus_id);
        $isAssignedStaff = (int) $visit->staff_id === (int) $request->user()->id
            || $visit->staffMembers()->whereKey($request->user()->id)->exists();
        abort_unless($isManager || $isAssignedStaff, 403);
        $data = $request->validate([
            'status' => ['required', 'in:in_progress,completed'],
            'result' => ['nullable', 'string', 'max:3000'],
        ]);
        if ($data['status'] === 'completed' && blank($data['result'] ?? null)) {
            throw ValidationException::withMessages(['result' => 'Vui lòng ghi kết quả bảo trì.']);
        }
        abort_unless($visit->status === ($data['status'] === 'in_progress' ? 'scheduled' : 'in_progress'), 422,
            $data['status'] === 'in_progress' ? 'Ca bảo trì không thể bắt đầu.' : 'Hãy bắt đầu ca trước khi hoàn thành.');
        $batchIds = $visit->batch_id
            ? MaintenanceVisit::where('batch_id', $visit->batch_id)->pluck('id')
            : collect([$visit->id]);
        $batchVisits = DB::transaction(function () use ($data, $visit, $batchIds) {
            $lockedVisits = MaintenanceVisit::whereIn('id', $batchIds)->orderBy('id')->lockForUpdate()->get();
            $activeVisits = $lockedVisits->where('status', '!=', 'cancelled')->values();
            abort_unless($activeVisits->isNotEmpty(), 404);
            if ($data['status'] === 'in_progress') {
                abort_unless($activeVisits->every(fn (MaintenanceVisit $item) => $item->status === 'scheduled'), 422, 'Ca chung đã được cập nhật ở nơi khác.');
                $allDay = $visit->starts_at->format('H:i:s') === '00:00:00' && $visit->ends_at->format('H:i:s') >= '23:59:59';
                abort_unless($allDay ? $visit->starts_at->lte(now()) : $visit->starts_at->lte(now()->addMinutes(30)), 422, 'Ca bảo trì chưa đến ngày bắt đầu.');
                $changed = MaintenanceVisit::whereIn('id', $activeVisits->pluck('id'))->where('status', 'scheduled')
                    ->update(['status' => 'in_progress', 'started_at' => now()]);
            } else {
                abort_unless($activeVisits->every(fn (MaintenanceVisit $item) => $item->status === 'in_progress'), 422, 'Ca chung chưa được bắt đầu hoặc đã được cập nhật ở nơi khác.');
                $changed = MaintenanceVisit::whereIn('id', $activeVisits->pluck('id'))->where('status', 'in_progress')
                    ->update(['status' => 'completed', 'completed_at' => now(), 'result' => trim($data['result'])]);
            }
            abort_unless($changed === $activeVisits->count(), 422, 'Không thể cập nhật toàn bộ ca chung. Vui lòng tải lại trang.');
            return MaintenanceVisit::whereIn('id', $batchIds)->orderBy('id')->get();
        });
        $visit->refresh();
        $activeBatchVisits = $batchVisits->where('status', '!=', 'cancelled')->values();
        $roomSummary = $activeBatchVisits->map(fn (MaintenanceVisit $item) => $item->building_name.' · '.$item->room_name)->unique()->implode(', ');
        User::where('role', 'admin')->where('is_deleted', false)
            ->where(fn ($query) => $query->whereHas('campuses', fn ($campuses) => $campuses->whereKey($visit->campus_id))
                ->orWhereDoesntHave('campuses'))
            ->get()->each(fn (User $manager) => $manager->notify(new TicketActivity([
                'type' => 'maintenance',
                'message' => $request->user()->name.' đã '.($visit->status === 'completed' ? 'hoàn thành' : 'bắt đầu').' ca bảo trì chung ('.$activeBatchVisits->count().' phòng): '.$roomSummary.'.',
                'notification_title' => 'Cập nhật bảo trì phòng', 'maintenance_visit_id' => $visit->id, 'maintenance_date' => $visit->starts_at->toDateString(),
                'campus_id' => $visit->campus_id,
            ])));
        return response()->json(['message' => 'Đã cập nhật trạng thái cho ca bảo trì chung gồm '.$activeBatchVisits->count().' phòng.', 'data' => $visit->fresh()]);
    }
}
