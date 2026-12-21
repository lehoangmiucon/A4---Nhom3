<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceVisit;
use App\Models\Room;
use App\Models\User;
use App\Notifications\TicketActivity;
use App\Support\VietnamTime;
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
        $selected = $request->validate(['campus_id' => ['nullable', 'integer', 'min:1']])['campus_id'] ?? null;
        if ($selected && ! $campusIds->contains((int) $selected)) abort(403);
        $roomModels = Room::with('building.campus')->whereHas('building', fn ($query) =>
            $query->whereIn('campus_id', $campusIds)
                ->when($selected, fn ($buildings) => $buildings->where('campus_id', $selected)))
            ->orderBy('name')->get();
        $roomIds = $roomModels->pluck('id');
        $lastMaintenances = MaintenanceVisit::whereIn('room_id', $roomIds)
            ->where('status', 'completed')->whereNotNull('completed_at')
            ->selectRaw('room_id, MAX(completed_at) as last_completed_at')
            ->groupBy('room_id')->get()->keyBy('room_id');
        $activeRoomIds = MaintenanceVisit::whereIn('room_id', $roomIds)
            ->whereIn('status', ['scheduled', 'in_progress', 'pending_review'])
            ->pluck('room_id')->unique();
        $rooms = $roomModels->map(function (Room $room) use ($lastMaintenances, $activeRoomIds): array {
            $last = $lastMaintenances->get($room->id)?->last_completed_at;
            $lastAt = $last ? Carbon::parse($last)->setTimezone(VietnamTime::ZONE) : null;
            $daysSince = $lastAt ? (int) $lastAt->startOfDay()->diffInDays(VietnamTime::today()) : null;
            $interval = (int) $room->maintenance_interval_days;
            $maintenanceDue = ! $activeRoomIds->contains($room->id)
                && ($daysSince === null || $daysSince >= $interval);
            return [
                'id' => $room->id, 'name' => $room->name, 'campus_id' => $room->building->campus_id,
                'campus_name' => $room->building->campus?->name,
                'building_id' => $room->building_id, 'building_name' => $room->building->name,
                'floor' => $room->floor, 'floor_label' => $room->floorLabel(),
                'location_label' => $room->locationLabel().' · '.$room->name,
                'maintenance_interval_days' => $interval,
                'last_maintenance_at' => $lastAt?->format('Y-m-d'),
                'days_since_maintenance' => $daysSince,
                'days_overdue' => $daysSince === null ? null : max(0, $daysSince - $interval),
                'maintenance_due' => $maintenanceDue,
                'label' => $room->building->campus?->name.' · '.$room->building->name.' · '.$room->name,
            ];
        })->values();
        $staff = User::with('campuses:id,name')->where('role', 'staff')->where('is_deleted', false)
            ->whereHas('campuses', fn ($query) => $query->whereIn('campuses.id', $campusIds)
                ->when($selected, fn ($campuses) => $campuses->whereKey((int) $selected)))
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
        $query = MaintenanceVisit::with(['campus:id,name', 'room:id,floor', 'staff:id,name', 'staffMembers:id,name', 'attachments.uploader:id,name', 'reviewer:id,name']);
        if ($request->user()->role === 'staff') {
            $query->where(fn ($q) => $q->where('staff_id', $request->user()->id)
                ->orWhereHas('staffMembers', fn ($members) => $members->where('users.id', $request->user()->id)));
        }
        if (! empty($filters['from'])) $query->whereDate('starts_at', '>=', $filters['from']);
        if (! empty($filters['to'])) $query->whereDate('starts_at', '<=', $filters['to']);
        $visits = $query->orderBy('starts_at')->paginate($filters['per_page'] ?? 50)
            ->through(fn (MaintenanceVisit $visit) => $visit->setAttribute('location_label', $visit->locationLabel()));
        return response()->json($visits);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'campus_id' => ['nullable', 'integer', 'min:1'],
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
        $selected = $data['campus_id'] ?? null;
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
            $start = VietnamTime::schedule($data['starts_on'])->startOfDay();
            $end = $start->copy()->endOfDay();
        } else {
            $start = VietnamTime::schedule($data['starts_at']);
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
        $firstVisit = $visits->first();
        $firstRoom = $rooms[$firstVisit->room_id];
        $roomCount = $visits->count();
        $message = $roomCount === 1
            ? 'Bạn được phân công bảo trì '.$firstRoom->building->name.' · '.$firstRoom->name.' ngày '.$start->format('d/m/Y').'.'
            : 'Bạn được phân công bảo trì '.$roomCount.' phòng tại '.$firstRoom->building->campus?->name.' ngày '.$start->format('d/m/Y').'.';
        foreach ($staffMembers as $member) {
            $member->notify(new TicketActivity([
                'type' => 'maintenance', 'message' => $message,
                'notification_title' => $roomCount === 1 ? 'Lịch bảo trì phòng mới' : 'Lịch bảo trì nhiều phòng mới',
                'maintenance_visit_id' => $firstVisit->id, 'maintenance_date' => $firstVisit->starts_at->toDateString(), 'campus_id' => $campusId,
            ]));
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
        $activeStatuses = ['scheduled', 'in_progress', 'pending_review'];
        abort_unless(in_array($visit->status, $activeStatuses, true), 422, 'Chỉ có thể hủy lịch đang hoạt động.');
        $changed = MaintenanceVisit::whereKey($visit->id)->whereIn('status', $activeStatuses)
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
            'status' => ['required', 'in:in_progress,pending_review,completed'],
            'result' => ['nullable', 'string', 'max:3000'],
            'review_note' => ['nullable', 'string', 'max:2000'],
            'attachments' => ['required_if:status,pending_review', 'array', 'min:1', 'max:5'],
            'attachments.*' => ['image', 'max:5120'],
        ]);

        if ($isManager) {
            abort_unless(in_array($data['status'], ['completed', 'in_progress'], true), 403);
            abort_unless($visit->status === 'pending_review', 422, 'Chỉ có thể duyệt kết quả nhân viên đã gửi.');
            if ($data['status'] === 'in_progress' && blank($data['review_note'] ?? null)) {
                throw ValidationException::withMessages(['review_note' => 'Vui lòng ghi nội dung cần nhân viên kiểm tra lại.']);
            }
            $visit->update([
                'status' => $data['status'],
                'reviewed_by_id' => $request->user()->id,
                'reviewed_at' => now(),
                'completed_at' => $data['status'] === 'completed' ? now() : null,
                'review_note' => $data['status'] === 'in_progress' ? trim($data['review_note']) : null,
            ]);
            $staff = $visit->staffMembers->isNotEmpty() ? $visit->staffMembers : collect([$visit->staff])->filter();
            $message = $data['status'] === 'completed'
                ? 'Quản lý đã xác nhận hoàn thành bảo trì phòng '.$visit->room_name.'.'
                : 'Quản lý yêu cầu kiểm tra lại phòng '.$visit->room_name.': '.trim($data['review_note']);
            $staff->each(fn (User $member) => $member->notify(new TicketActivity([
                'type' => 'maintenance', 'message' => $message, 'notification_title' => 'Cập nhật duyệt bảo trì',
                'maintenance_visit_id' => $visit->id, 'maintenance_date' => $visit->starts_at->toDateString(), 'campus_id' => $visit->campus_id,
            ])));
            return response()->json(['message' => $data['status'] === 'completed' ? 'Đã xác nhận hoàn thành bảo trì.' : 'Đã gửi yêu cầu kiểm tra lại.', 'data' => $visit->fresh(['attachments', 'reviewer'])]);
        }

        if ($data['status'] === 'in_progress') {
            abort_unless($visit->status === 'scheduled', 422, 'Ca bảo trì không thể bắt đầu.');
            $visit->update(['status' => 'in_progress', 'started_at' => now(), 'review_note' => null]);
            return response()->json(['message' => 'Đã bắt đầu bảo trì phòng.', 'data' => $visit->fresh()]);
        }

        abort_unless($data['status'] === 'pending_review' && $visit->status === 'in_progress', 422, 'Chỉ có thể gửi kết quả khi ca đang được thực hiện.');
        if (blank($data['result'] ?? null)) throw ValidationException::withMessages(['result' => 'Vui lòng ghi kết quả bảo trì.']);
        DB::transaction(function () use ($request, $visit, $data): void {
            $visit->update([
                'status' => 'pending_review', 'result' => trim($data['result']), 'submitted_at' => now(),
                'reviewed_by_id' => null, 'reviewed_at' => null, 'completed_at' => null, 'review_note' => null,
            ]);
            foreach ($request->file('attachments', []) as $file) {
                $path = $file->store('maintenance/'.$visit->id, 'public');
                $visit->attachments()->create([
                    'uploaded_by_id' => $request->user()->id,
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                ]);
            }
        });
        User::where('role', 'admin')->where('is_deleted', false)
            ->where(fn ($query) => $query->whereHas('campuses', fn ($campuses) => $campuses->whereKey($visit->campus_id))->orWhereDoesntHave('campuses'))
            ->get()->each(fn (User $manager) => $manager->notify(new TicketActivity([
                'type' => 'maintenance', 'message' => $request->user()->name.' đã gửi kết quả và ảnh minh chứng cho '.$visit->building_name.' · '.$visit->room_name.'.',
                'notification_title' => 'Bảo trì cần quản lý xác nhận', 'maintenance_visit_id' => $visit->id,
                'maintenance_date' => $visit->starts_at->toDateString(), 'campus_id' => $visit->campus_id,
            ])));
        return response()->json(['message' => 'Đã gửi kết quả và ảnh minh chứng, đang chờ quản lý xác nhận.', 'data' => $visit->fresh(['attachments', 'reviewer'])]);
    }
}
