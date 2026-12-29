<?php

namespace App\Http\Controllers;

use App\Services\Knowledge\GuideSource;

use App\Services\AiChatSessions;
use App\Support\VietnamTime;
use App\Models\Building;
use App\Models\ActivityLog;
use App\Models\Room;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketLog;
use App\Models\TicketSchedule;
use App\Support\ScheduleAvailability;
use App\Models\User;
use App\Notifications\TicketActivity;
use App\Services\ImageStorage;
use App\Services\IncidentBrief;
use App\Services\ChatConversationService;
use App\Support\PeriodRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TicketController extends Controller
{
    public function rooms(): JsonResponse
    {
        return response()->json(['data' => Room::with(['building:id,code,name,campus_id', 'building.campus:id,code,name'])->orderBy('code')->get()]);
    }

    public function room(string $code): JsonResponse
    {
        $query = Room::with(['building:id,code,name,campus_id', 'building.campus:id,code,name', 'equipment']);
        $room = (clone $query)->where('qr_code', $code)->first();
        if (! $room) {
            $matches = $query->where('code', $code)->limit(2)->get();
            abort_if($matches->count() > 1, 409, 'Mã phòng cũ bị trùng. Vui lòng quét lại mã QR mới của phòng.');
            $room = $matches->first();
        }
        abort_if(! $room, 404);
        return response()->json(['data' => $room]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'staff', 'student', 'teacher'], true), 403, 'Vui lòng đăng nhập bằng tài khoản trường để gửi sự cố.');
        $data = $request->validate([
            'reporter' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'room_code' => ['required', 'string', 'max:80'],
            'ai_conversation_id' => ['nullable', 'integer', 'min:1', 'prohibits:voice_session'],
            'equipment_id' => ['nullable', 'integer', 'min:1'],
            'incident_summary' => ['nullable', 'string', 'max:360'],
            'voice_session' => ['nullable', 'uuid'],
            'room_id' => ['nullable', 'integer', Rule::exists('rooms', 'id')],
            'building_code' => ['nullable', 'string', Rule::exists('buildings', 'code')],
            'campus_id' => ['nullable', 'integer', Rule::exists('campuses', 'id')],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:5000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'priority' => ['nullable', 'string', 'max:100'],
            'attachments' => $request->user()->role === 'student'
                ? ['required', 'array', 'min:1', 'max:5']
                : ['nullable', 'array', 'max:5'],
            'attachments.*' => ['required', 'image', 'dimensions:min_width=1,min_height=1', 'max:5120'],
        ], [
            'attachments.required' => 'Vui lòng thêm ít nhất 1 ảnh minh chứng trước khi gửi sự cố.',
            'attachments.min' => 'Vui lòng thêm ít nhất 1 ảnh minh chứng trước khi gửi sự cố.',
            'attachments.max' => 'Chỉ được gửi tối đa 5 ảnh minh chứng.',
            'attachments.*.required' => 'Vui lòng chọn tệp ảnh minh chứng hợp lệ.',
            'attachments.*.image' => 'Ảnh minh chứng phải là tệp ảnh hợp lệ.',
            'attachments.*.dimensions' => 'Ảnh minh chứng phải là tệp ảnh hợp lệ.',
            'attachments.*.max' => 'Mỗi ảnh minh chứng không được vượt quá 5 MB.',
        ]);
        $roomQuery = Room::with('building');
        if (!empty($data['room_id'])) $roomQuery->whereKey($data['room_id']);
        $roomQuery->where(fn($query) => $query->where('qr_code', $data['room_code'])->orWhere('code', $data['room_code']));
        if (!empty($data['building_code'])) {
            $roomQuery->whereHas('building', fn($query) => $query->where('code', $data['building_code']));
        }
        if (empty($data['room_id']) && isset($data['campus_id'])) {
            $roomQuery->whereHas('building', fn ($query) => $query->where('campus_id', $data['campus_id']));
        }
        $rooms = $roomQuery->limit(2)->get();
        if ($rooms->count() > 1) {
            throw ValidationException::withMessages(['room_code' => 'Mã phòng trùng ở nhiều vị trí. Vui lòng chọn đúng cơ sở, tòa và phòng.']);
        }
        $room = $rooms->first();
        if (!$room) throw ValidationException::withMessages(['room_code' => 'Mã QR không gắn với phòng học hợp lệ.']);
        if (isset($data['campus_id']) && (int) $data['campus_id'] !== (int) $room->building?->campus_id) {
            throw ValidationException::withMessages(['campus_id' => 'Cơ sở không khớp với phòng được nhận diện từ mã QR.']);
        }

        $category = \App\Models\Category::findOrFail($data['category_id']);
        $reportResult = DB::transaction(function () use ($request, $data, $room, $category) {
            $voice = null;
            $chatId = $data['ai_conversation_id'] ?? null;
            if (! empty($data['voice_session'])) {
                $chatId = DB::table('voice_sessions')->where('id', $data['voice_session'])
                    ->where('user_id', $request->user()->id)->value('conversation_id');
                abort_unless($chatId, 403);
            }
            $chat = $chatId ? AiChatSessions::lockActive($chatId, $request->user()->id) : null;
            if (! empty($data['voice_session'])) {
                $voice = DB::table('voice_sessions')->where('id', $data['voice_session'])
                    ->where('user_id', $request->user()->id)->lockForUpdate()->first();
                abort_unless($voice, 403);
                if ($voice->ticket_id) {
                    return ['duplicate' => Ticket::findOrFail($voice->ticket_id)];
                }
            }
            Room::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();
            if (isset($data['equipment_id']) && ! $room->equipment()->where('status', 'active')
                ->where('category_id', $category->id)->whereKey($data['equipment_id'])->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['equipment_id' => 'Thiết bị không khớp phòng hoặc danh mục.']);
            }
            $existingTicket = ($chat || in_array($request->user()->role, ['student', 'teacher'], true)) ? Ticket::query()
                ->where('room_id', $room->id)
                ->where('category_id', $category->id)
                ->whereIn('status', ['new', 'reopened', 'assigned', 'in_progress'])
                ->latest()
                ->lockForUpdate()
                ->first() : null;
            if ($existingTicket) {
                return ['duplicate' => $existingTicket];
            }

            $ticket = Ticket::create([
                'ticket_number' => 'HD-' . VietnamTime::now()->format('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3))),
                'reporter_id' => $request->user()->id,
                'reporter_name' => $request->user()->name,
                'reporter_email' => $request->user()->email,
                'reporter_phone' => $data['phone'] ?? null,
                'room_id' => $room->id,
                'campus_id' => $room->building?->campus_id,
                'room_label' => $room->name,
                'building_label' => $room->building?->name,
                'category_id' => $category->id,
                'equipment_label' => $category->name,
                'equipment_id' => $data['equipment_id'] ?? null,
                'title' => $data['title'],
                'description' => $data['description'],
                'incident_summary' => $chat && filled($data['incident_summary'] ?? null)
                    ? IncidentBrief::approved($chat, $data, $room) : null,
                'priority' => $request->user()->role === 'teacher'
                    ? (($data['priority'] ?? null) === 'urgent' ? 'urgent' : 'high')
                    : $this->priority($data['priority'] ?? 'normal'),
                'status' => 'new',
            ]);
            if ($voice) {
                DB::table('voice_sessions')->where('id', $voice->id)->update(['ticket_id' => $ticket->id]);
            }
            TicketLog::create(['ticket_id' => $ticket->id, 'user_id' => $request->user()->id, 'to_status' => 'new', 'note' => 'Người báo sự cố đã gửi báo cáo.']);
            foreach ($request->file('attachments', []) as $file) {
                $path = ImageStorage::attachment($file, $ticket, 'report');
                TicketAttachment::create(['ticket_id' => $ticket->id, 'uploaded_by_id' => $request->user()->id, 'path' => $path, 'original_name' => basename($path), 'attachment_type' => 'report']);
            }
            if ($chat) {
                AiChatSessions::close($chat, 'ESCALATED', $ticket->id);
            }
            return ['ticket' => $ticket];
        });
        if (isset($reportResult['duplicate'])) {
            return response()->json([
                'message' => 'Lỗi này đã có người báo cáo trước đó và chúng tôi đã tiếp nhận. Cảm ơn bạn đã gửi báo cáo cho chúng tôi.',
                'data' => ['ticket_number' => $reportResult['duplicate']->ticket_number],
            ]);
        }
        $ticket = $reportResult['ticket'];
        $campusName = trim($ticket->campus?->name ?? '');
        $campusTitle = $campusName === '' ? '' : $campusName . ' · ';
        $campusLocation = $campusName === '' ? '' : ' tại ' . $campusName;

        $payload = [
            'ticket_id' => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'campus_id' => $ticket->campus_id,
            'campus_name' => $campusName,
            'notification_title' => $campusTitle . 'Có báo cáo mới',
            'title' => $ticket->title,
            'status' => 'new',
            'message' => ($request->user()->role === 'teacher' ? 'Báo cáo ưu tiên cao' : 'Báo cáo mới') . $campusLocation . ' cần tiếp nhận · ' . $ticket->ticket_number . ' · ' . $ticket->title,
        ];
        $managers = User::managersForCampus($ticket->campus_id)->get();
        Notification::send($managers, new TicketActivity($payload));
        return response()->json([
            'message' => 'Đã gửi báo cáo. Phiếu đang chờ quản lý tiếp nhận.',
            'data' => $ticket->load(['campus:id,code,name', 'room.building.campus:id,code,name']),
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        if ($request->user()->role === 'admin') abort_unless($request->user()->canAccessPermission('ticket.view'), 403);
        if ($request->user()->role === 'staff') abort_unless($request->user()->canAccessPermission('work.ticket.view'), 403);
        $query = Ticket::with(['room.building:id,code,name', 'assignee:id,name', 'category:id,name,color'])
            ->latest('updated_at')->orderByDesc('id');
        $this->scopeTickets($query, $request->user());
        $this->filteredTickets($request, $query);
        $page = $query->paginate($request->integer('per_page', 15))->withQueryString();
        if (! in_array($request->user()->role, ['admin', 'staff'], true)) {
            $page->getCollection()->makeHidden('resolution_note');
        }
        return response()->json($page);
    }

    /** Return tickets reported by the signed-in user, including staff reports. */
    public function reportedByMe(Request $request): JsonResponse
    {
        if (! $request->filled('search') && $request->has('q')) {
            $request->merge(['search' => $request->input('q')]);
        }

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'status' => ['nullable', Rule::in(['new', 'assigned', 'in_progress', 'resolved', 'closed', 'reopened', 'rejected'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Ticket::with(['room.building:id,code,name', 'assignee:id,name', 'category:id,name,color'])
            ->where('reporter_id', $request->user()->id)
            ->when($filters['category_id'] ?? null, fn (Builder $tickets, $categoryId) => $tickets->where('category_id', $categoryId))
            ->when($filters['status'] ?? null, fn (Builder $tickets, $status) => $tickets->where('status', $status))
            ->when($filters['search'] ?? null, function (Builder $tickets, $search) {
                $tickets->where(function (Builder $matches) use ($search) {
                    $matches->where('ticket_number', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('room_label', 'like', "%{$search}%")
                        ->orWhere('building_label', 'like', "%{$search}%")
                        ->orWhere('equipment_label', 'like', "%{$search}%")
                        ->orWhereHas('room', fn (Builder $room) => $room
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%"))
                        ->orWhereHas('room.building', fn (Builder $building) => $building->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('category', fn (Builder $category) => $category->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest('updated_at')->orderByDesc('id');

        $page = $query->paginate($filters['per_page'] ?? 15)->withQueryString();
        $page->getCollection()->makeHidden('resolution_note');
        return response()->json($page);
    }

    public function filterIncidents(Request $request): JsonResponse
    {
        $ids = $this->filteredTickets($request, Ticket::query())->latest('updated_at')->orderByDesc('id')->pluck('id');
        return response()->json(['data' => ['ids' => $ids, 'count' => $ids->count()]]);
    }

    private function filteredTickets(Request $request, Builder $query): Builder
    {
        if (!$request->filled('search') && $request->has('q')) {
            $request->merge(['search' => $request->input('q')]);
        }
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', Rule::in(['new', 'assigned', 'in_progress', 'resolved', 'closed', 'reopened', 'rejected', 'pending_assignment'])],
            'category' => ['nullable', 'string', 'max:180'],
            'building' => ['nullable', 'string', Rule::exists('buildings', 'code')],
            'reporter_role' => ['nullable', Rule::in(['student', 'teacher', 'staff', 'admin'])],
            'period' => ['nullable', Rule::in(['day', 'week', 'month', 'year'])],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'campus_id' => ['nullable', 'integer', 'exists:campuses,id'],
            'priority' => ['nullable', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);
        if (!empty($filters['campus_id'])) $query->where('campus_id', $filters['campus_id']);
        foreach (['category_id', 'room_id', 'priority'] as $field) {
            if (!empty($filters[$field])) $query->where($field, $filters[$field]);
        }
        if (!empty($filters['from'])) $query->where('created_at', '>=', $filters['from'].' 00:00:00');
        if (!empty($filters['to'])) $query->where('created_at', '<=', $filters['to'].' 23:59:59');
        if (!empty($filters['status'])) {
            if ($filters['status'] === 'pending_assignment') {
                $query->pendingAssignment();
            } else {
                $query->where('status', $filters['status']);
            }
        }
        if (!empty($filters['category'])) $query->where('equipment_label', $filters['category']);
        if (!empty($filters['reporter_role'])) {
            $query->whereHas('reporter', fn($reporter) => $reporter->where('role', $filters['reporter_role']));
        }
        if (!empty($filters['period'])) {
            [$periodStart, $periodEnd] = PeriodRange::bounds($filters['period']);
            $query->whereBetween('created_at', [$periodStart, $periodEnd]);
        }
        if (!empty($filters['building'])) {
            $buildingCode = $filters['building'];
            $query->where(fn($tickets) => $tickets
                ->whereHas('room.building', fn($building) => $building->where('code', $buildingCode))
                ->orWhere('building_label', $buildingCode)
                ->orWhereHas('room.building', fn($building) => $building->where('name', Building::where('code', $buildingCode)->value('name'))));
        }
        if (!empty($filters['search'])) {
            $search = trim($filters['search']);
            $digits = preg_replace('/\D+/', '', $search);
            $query->where(fn($tickets) => $tickets
                ->where('ticket_number', 'like', "%{$search}%")
                ->orWhere('title', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhere('equipment_label', 'like', "%{$search}%")
                ->orWhere('room_label', 'like', "%{$search}%")
                ->orWhere('building_label', 'like', "%{$search}%")
                ->orWhere('reporter_name', 'like', "%{$search}%")
                ->orWhere('reporter_email', 'like', "%{$search}%")
                ->orWhere('reporter_phone', 'like', "%{$search}%")
                ->when($digits !== '', fn($tickets) => $tickets->orWhereRaw("REPLACE(REPLACE(REPLACE(reporter_phone, ' ', ''), '-', ''), '(', '') LIKE ?", ["%{$digits}%"]))
                ->orWhereHas('room', fn($rooms) => $rooms->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
                ->orWhereHas('room.building', fn($buildings) => $buildings->where('name', 'like', "%{$search}%")));
        }
        return $query;
    }

    public function filterSchedules(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'staff' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['assigned', 'in_progress', 'resolved', 'closed', 'reopened', 'new', 'rejected'])],
            'campus_id' => ['nullable', 'integer', 'exists:campuses,id'],
        ]);
        $query = TicketSchedule::query()->where('status', '!=', 'cancelled');
        if (!empty($filters['campus_id'])) {
            $query->whereHas('ticket', fn ($ticket) => $ticket->where('campus_id', $filters['campus_id']));
        }
        if (!empty($filters['staff'])) $query->whereHas('staff', fn($staff) => $staff->where('name', $filters['staff']));
        if (!empty($filters['category'])) $query->whereHas('ticket', fn($ticket) => $ticket->where('category_id', $filters['category']));
        if (!empty($filters['status'])) $query->whereHas('ticket', fn($ticket) => $ticket->where('status', $filters['status']));
        $ids = $query->pluck('id');
        return response()->json(['data' => ['ids' => $ids, 'count' => $ids->count()]]);
    }

    public function filterStaffTickets(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'filter' => ['required', Rule::in(['all', 'assigned', 'in_progress', 'completed'])],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);
        $query = Ticket::query();
        $this->scopeTickets($query, $request->user());
        if (!empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }
        match ($filters['filter']) {
            'assigned' => $query->whereIn('status', ['new', 'assigned', 'reopened']),
            'in_progress' => $query->where('status', 'in_progress'),
            'completed' => $query->whereIn('status', ['resolved', 'closed']),
            default => null,
        };

        $ids = $query->orderByDesc('updated_at')->orderByDesc('id')->pluck('id');
        return response()->json(['data' => ['ids' => $ids, 'count' => $ids->count()]]);
    }

    public function updateReport(Request $request, Ticket $ticket): JsonResponse
    {
        abort_unless(in_array($request->user()?->role, ['staff', 'student', 'teacher'], true) && (int) $ticket->reporter_id === (int) $request->user()->id, 403, 'Bạn không có quyền sửa phiếu này.');
        abort_unless($ticket->status === 'new', 422, 'Chỉ có thể sửa phiếu khi đang chờ tiếp nhận.');

        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:40'],
            'room_code' => ['required', 'string', 'max:80'],
            'room_id' => ['required', 'integer', Rule::exists('rooms', 'id')],
            'building_code' => ['required', 'string', Rule::exists('buildings', 'code')],
            'campus_id' => ['nullable', 'integer', Rule::exists('campuses', 'id')],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:5000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'priority' => ['nullable', 'string', 'max:100'],
            'remove_attachments' => ['nullable', 'boolean'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['image', 'max:5120'],
        ]);

        $room = Room::with('building')->whereKey($data['room_id'])
            ->where(fn($query) => $query->where('qr_code', $data['room_code'])->orWhere('code', $data['room_code']))
            ->whereHas('building', fn($query) => $query->where('code', $data['building_code']))
            ->first();
        if (! $room) throw ValidationException::withMessages(['room_code' => 'Phòng học không khớp với tòa nhà đã chọn.']);
        if (isset($data['campus_id']) && (int) $data['campus_id'] !== (int) $room->building?->campus_id) {
            throw ValidationException::withMessages(['campus_id' => 'Cơ sở không khớp với phòng đã chọn.']);
        }
        $category = \App\Models\Category::findOrFail($data['category_id']);

        $replacedPaths = [];
        $attachmentChanges = null;
        DB::transaction(function () use ($request, $ticket, $data, $room, $category, &$replacedPaths, &$attachmentChanges) {
            Room::whereKey($room->id)->lockForUpdate()->firstOrFail();
            $lockedTicket = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $lockedTicket->reporter_id === (int) $request->user()->id && $lockedTicket->status === 'new', 422, 'Phiếu đã được tiếp nhận nên không thể chỉnh sửa.');
            $changedLocationOrCategory = (int) $lockedTicket->room_id !== (int) $room->id
                || (int) $lockedTicket->category_id !== (int) $category->id;
            if ($changedLocationOrCategory && in_array($request->user()->role, ['student', 'teacher'], true)
                && Ticket::where('room_id', $room->id)->where('category_id', $category->id)
                    ->whereIn('status', ['new', 'reopened', 'assigned', 'in_progress'])
                    ->lockForUpdate()->first(['id'])) {
                throw ValidationException::withMessages([
                    'category_id' => 'Phòng này đã có phiếu đang xử lý cho cùng danh mục. Thay đổi chưa được lưu.',
                ]);
            }

            $lockedTicket->update([
                'incident_summary' => $changedLocationOrCategory || $lockedTicket->title !== $data['title']
                    || $lockedTicket->description !== $data['description'] ? null : $lockedTicket->incident_summary,
                'reporter_phone' => $data['phone'] ?? null,
                'room_id' => $room->id,
                'campus_id' => $room->building?->campus_id,
                'room_label' => $room->name,
                'building_label' => $room->building?->name,
                'category_id' => $category->id,
                'equipment_label' => $category->name,
                'title' => $data['title'],
                'description' => $data['description'],
                'priority' => $request->user()->role === 'teacher' ? 'high' : $this->priority($data['priority'] ?? 'normal'),
            ]);

            if ($request->hasFile('attachments') || $request->boolean('remove_attachments')) {
                $oldAttachments = $lockedTicket->reportAttachments()->get();
                $replacedPaths = $oldAttachments->pluck('path')->all();
                $oldNames = $oldAttachments->pluck('original_name')->all();
                $lockedTicket->reportAttachments()->delete();
                $newNames = [];
                foreach ($request->file('attachments', []) as $file) {
                    $path = ImageStorage::attachment($file, $lockedTicket, 'report');
                    $newNames[] = basename($path);
                    TicketAttachment::create([
                        'ticket_id' => $lockedTicket->id,
                        'uploaded_by_id' => $request->user()->id,
                        'path' => $path,
                        'original_name' => basename($path),
                        'attachment_type' => 'report',
                    ]);
                }
                $attachmentChanges = ['old_names' => $oldNames, 'new_names' => $newNames];
            }
        });

        foreach ($replacedPaths as $path) Storage::disk('public')->delete($path);
        if ($attachmentChanges !== null) {
            ActivityLog::record($request, 'ticket.attachments_updated', $ticket, 'Updated report attachments.', [
                'old_values' => ['files' => $attachmentChanges['old_names']],
                'new_values' => ['files' => $attachmentChanges['new_names']],
            ]);
        }
        return response()->json(['message' => 'Đã lưu các thay đổi của phiếu.', 'data' => $ticket->fresh()->load(['room.building', 'category', 'reportAttachments'])]);
    }

    public function show(Request $request, Ticket $ticket): JsonResponse
    {
        abort_unless($this->canView($request->user(), $ticket), 403, 'Bạn không có quyền xem phiếu này.');
        $relations = ['room.building:id,code,name', 'assignee:id,name', 'reporter:id,name,email,role,avatar_path', 'category:id,name,color', 'reportAttachments', 'logs.user:id,name'];
        $canReview = $this->canViewRepair($request->user(), $ticket);
        if ($canReview) $relations[] = 'repairAttachments';
        $ticket->load($relations);
        if (! $canReview) {
            $ticket->makeHidden('resolution_note');
            $ticket->logs->where('to_status', 'resolved')->makeHidden('note');
        }
        $data = $ticket->toArray();
        $data['incident_brief'] = IncidentBrief::forTicket($ticket);
        $data['attachments'] = ! $canReview
            ? $ticket->reportAttachments->values()->toArray()
            : $ticket->reportAttachments->concat($ticket->repairAttachments)->values()->toArray();
        $data['assigned_staff'] = $ticket->assignee;
        $data['equipment'] = ['name' => $ticket->equipment_label];
        $aiReview = $ticket->aiReview()->first(['outcome', 'confidence', 'reason', 'reviewed_at']);
        $data['ai_review'] = $aiReview ? [
            'outcome' => $aiReview->outcome,
            'reviewed_at' => $aiReview->reviewed_at,
            ...($request->user()->role === 'admin' ? [
                'confidence' => $aiReview->confidence,
                'reason' => $aiReview->reason,
            ] : []),
        ] : null;
        $data['auto_review'] = [
            'enabled' => in_array($ticket->priority, ['high', 'urgent'], true)
                && config('services.emergency_ticket_review.auto_assign', true)
                && filled(config('services.gemini.key')),
            'eligible_at' => $ticket->created_at?->copy()->addMinutes(
                max(1, (int) config('services.emergency_ticket_review.minutes', 15))
            )?->toIso8601String(),
        ];
        $schedules = $ticket->schedules()->where('status', '!=', 'cancelled')->orderBy('starts_at');
        if ($request->user()->role === 'staff') $schedules->where('staff_id', $request->user()->id);
        if (in_array($request->user()->role, ['student', 'teacher'], true)) {
            $data['schedules'] = $schedules->get(['id', 'ticket_id', 'starts_at', 'ends_at', 'status', 'acknowledged_at']);
        } else {
            $data['schedules'] = $schedules->with('staff:id,name')->get();
        }
        if ($request->user()->role === 'admin') {
            $data['eligible_staff'] = User::with('categories:id,name,color')->where('role', 'staff')->where('is_deleted', false)
                ->whereHas('campuses', fn ($campuses) => $campuses->whereKey($ticket->campus_id))
                ->whereHas('accessRoles.permissions', fn ($permissions) => $permissions->where('slug', 'work.ticket.view'))
                ->whereHas('accessRoles.permissions', fn ($permissions) => $permissions->where('slug', 'work.ticket.update'))
                ->whereHas('accessRoles.permissions', fn ($permissions) => $permissions->where('slug', 'work.schedule.view'))
                ->whereHas('accessRoles.permissions', fn ($permissions) => $permissions->where('slug', 'work.schedule.acknowledge'))
                ->when($ticket->category_id, fn ($staff) => $staff->whereHas('categories', fn ($categories) =>
                    $categories->whereKey($ticket->category_id)
                ))->orderBy('name')->get(['id', 'name', 'email', 'phone', 'avatar_path']);
        }
        return response()->json(['data' => $data]);
    }

    public function logs(Request $request, Ticket $ticket): JsonResponse
    {
        abort_unless($this->canView($request->user(), $ticket), 403, 'Bạn không có quyền xem lịch sử phiếu này.');
        $canReview = $this->canViewRepair($request->user(), $ticket);
        $logs = $ticket->logs()->with('user:id,name')->get()->map(fn($log) => [
            'actor' => $log->user,
            'created_at' => $log->created_at,
            'note' => ! $canReview && $log->to_status === 'resolved' ? null : $log->note,
        ]);
        return response()->json(['data' => $logs]);
    }

    public function staffSchedules(Request $request): JsonResponse
    {
        return app(ApiScheduleController::class)->index($request);
    }

    public function assign(Request $request, Ticket $ticket): JsonResponse
    {
        $data = $request->validate([
            'staff_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'staff')->where('is_deleted', 0)],
            'scheduled_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:480', 'multiple_of:15'],
            'note' => ['required', 'string', 'max:2000'],
            'schedule_id' => ['nullable', 'integer', Rule::exists('ticket_schedules', 'id')->where('ticket_id', $ticket->id)],
        ], [
            'staff_id.required' => 'Vui lòng chọn nhân viên kỹ thuật.',
            'scheduled_at.required' => 'Vui lòng chọn ngày và giờ xử lý.',
            'note.required' => 'Vui lòng nhập ghi chú phân công.',
        ]);
        $start = VietnamTime::schedule($data['scheduled_at']);
        if ($start->lt(VietnamTime::now())) {
            throw ValidationException::withMessages(['scheduled_at' => 'Thời gian xử lý phải từ hiện tại trở đi.']);
        }
        [$ticket, $previousStaffId, $nextStatus] = DB::transaction(function () use ($request, $ticket, $data, $start) {
            $ticket = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $assignedStaff = User::whereKey($data['staff_id'])->where('role', 'staff')
                ->where('is_deleted', false)->lockForUpdate()->firstOrFail();
            foreach (['work.ticket.view', 'work.ticket.update', 'work.schedule.view', 'work.schedule.acknowledge'] as $permission) {
                if (! $assignedStaff->canAccessPermission($permission)) {
                    throw ValidationException::withMessages([
                        'staff_id' => 'Nhân viên chưa được cấp đủ quyền xem phiếu, xử lý và xác nhận lịch.',
                    ]);
                }
            }
            if (! $assignedStaff->campuses()->whereKey($ticket->campus_id)->exists()) {
                throw ValidationException::withMessages([
                    'staff_id' => 'Nhân viên chưa được cấp quyền làm việc tại cơ sở của phiếu này.',
                ]);
            }
            if ($ticket->category_id && ! $assignedStaff->categories()->whereKey($ticket->category_id)->exists()) {
                throw ValidationException::withMessages([
                    'staff_id' => 'Nhân viên này chưa được gán danh mục sự cố phù hợp với phiếu.',
                ]);
            }
            $oldStatus = $ticket->status;
            $previousStaffId = $ticket->assigned_to_id;
            $selectedSchedule = null;
            $overdueReassignment = false;
            if (!empty($data['schedule_id'])) {
                $selectedSchedule = $ticket->schedules()->findOrFail($data['schedule_id']);
                if ($selectedSchedule->status === 'cancelled' || $selectedSchedule->cancelled_at) {
                    abort(422, 'Lịch này đã bị hủy. Hãy tạo lịch mới cho phiếu.');
                }
                if ($selectedSchedule->ends_at?->lt(now()) && $ticket->status === 'in_progress') {
                    // The old acknowledged slot remains in history; a reassignment gets a fresh slot.
                    $overdueReassignment = true;
                    $selectedSchedule = null;
                    $data['schedule_id'] = null;
                } else {
                    abort_if($selectedSchedule->starts_at?->lt(VietnamTime::today()), 422, 'Lịch của ngày đã qua chỉ được xem, không thể thay đổi phân công.');
                }
            }
            abort_unless(in_array($ticket->status, ['new', 'reopened', 'assigned'], true) || $overdueReassignment, 422, 'Chỉ có thể phân công phiếu đang chờ tiếp nhận hoặc phiếu đang xử lý đã quá giờ.');

            $staffChanged = $previousStaffId && (int) $previousStaffId !== (int) $data['staff_id'];
            $scheduleTimeChanged = filled($data['scheduled_at'] ?? null)
                && (! $selectedSchedule
                    || ! $selectedSchedule->starts_at
                    || ! $selectedSchedule->starts_at->equalTo($start));
            $durationChanged = isset($data['duration_minutes']) && $selectedSchedule?->ends_at
                && (int) $selectedSchedule->starts_at->diffInMinutes($selectedSchedule->ends_at) !== (int) $data['duration_minutes'];
            $acknowledgedScheduleIsBeingChanged = $selectedSchedule?->status === 'acknowledged'
                && ($staffChanged || (int) $selectedSchedule->staff_id !== (int) $data['staff_id'] || $scheduleTimeChanged || $durationChanged);

            if ($acknowledgedScheduleIsBeingChanged || ($staffChanged && $ticket->schedules()
                ->where('status', 'acknowledged')
                ->whereNull('cancelled_at')
                ->where(function ($query) {
                    $query->whereNull('ends_at')->orWhere('ends_at', '>=', VietnamTime::now());
                })
                ->exists())) {
                abort(422, 'Nhân viên đã xác nhận đang trên đường. Hãy hủy lịch đã xác nhận trước khi phân công lại.');
            }
            $previousDuration = $selectedSchedule?->ends_at && $selectedSchedule?->starts_at
                ? (int) $selectedSchedule->starts_at->diffInMinutes($selectedSchedule->ends_at)
                : 60;
            $duration = (int) ($data['duration_minutes'] ?? $previousDuration);
            $end = $start->copy()->addMinutes($duration);
            $nextStatus = $oldStatus === 'in_progress' ? 'in_progress' : 'assigned';
            $candidateSlots = [[$start, $end]];
            $transfer = collect();
            if ($staffChanged) {
                $transfer = $ticket->schedules()->where('status', '!=', 'cancelled')
                    ->whereNull('cancelled_at')->where('starts_at', '>=', VietnamTime::today())
                    ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', VietnamTime::now()))
                    ->get();
                $transfer
                    ->each(function (TicketSchedule $schedule) use (&$candidateSlots, $data): void {
                        if ((int) $schedule->id === (int) ($data['schedule_id'] ?? 0)) return;
                        $slotStart = $schedule->starts_at;
                        $slotEnd = $schedule->ends_at ?? $slotStart->copy()->addHour();
                        $candidateSlots[] = [$slotStart, $slotEnd];
                    });
            }
            foreach ($candidateSlots as [$slotStart, $slotEnd]) {
                $conflict = ScheduleAvailability::findConflict((int) $data['staff_id'], $slotStart, $slotEnd, $ticket->id);
                if ($conflict) {
                    throw ValidationException::withMessages(['scheduled_at' => sprintf(
                        'Nhân viên đã có lịch %s từ %s đến %s. Vui lòng chọn giờ hoặc nhân viên khác (cần cách nhau 15 phút).',
                        $conflict->ticket?->ticket_number ?? '#'.$conflict->ticket_id,
                        $conflict->starts_at->format('d/m H:i'),
                        ($conflict->ends_at ?? $conflict->starts_at->copy()->addHour())->format('H:i')
                    )]);
                }
            }
            $ticket->update(['assigned_to_id' => $data['staff_id'], 'status' => $nextStatus]);
            $transfer->each(fn (TicketSchedule $schedule) => $schedule->update(['staff_id' => $data['staff_id']]));
            if ($oldStatus !== $nextStatus || (int) $previousStaffId !== (int) $data['staff_id'] || $scheduleTimeChanged || $durationChanged) {
                TicketLog::create([
                    'ticket_id' => $ticket->id, 'user_id' => $request->user()->id,
                    'from_status' => $oldStatus, 'to_status' => $nextStatus, 'note' => $data['note'],
                ]);
            }
            $schedule = $selectedSchedule ?? new TicketSchedule([
                'ticket_id' => $ticket->id, 'created_by_id' => $request->user()->id,
            ]);
            $schedule->fill([
                'staff_id' => $data['staff_id'],
                'starts_at' => $start,
                'ends_at' => $end,
                'note' => $data['note'],
            ])->save();
            app(ChatConversationService::class)->syncTicketAssignment($ticket, $assignedStaff);
            return [$ticket, $previousStaffId, $nextStatus];
        }, 3);
        $payload = ['ticket_id' => $ticket->id, 'ticket_number' => $ticket->ticket_number, 'title' => $ticket->title, 'status' => $nextStatus, 'message' => 'Bạn được phân công xử lý phiếu.'];
        Notification::send(User::whereKey($data['staff_id'])->get(), new TicketActivity([...$payload, 'message' => empty($data['scheduled_at']) ? 'Bạn được phân công xử lý phiếu.' : 'Bạn được phân công và có lịch xử lý mới.']));
        if ($previousStaffId && (int) $previousStaffId !== (int) $data['staff_id']) {
            Notification::send(User::whereKey($previousStaffId)->get(), new TicketActivity([...$payload, 'message' => 'Lịch xử lý phiếu này đã được chuyển cho nhân viên khác.']));
        }
        Notification::send(User::whereKey($ticket->reporter_id)->get(), new TicketActivity([...$payload, 'message' => 'Quản lý đã tiếp nhận và phân công phiếu của bạn.']));
        return response()->json(['message' => 'Đã phân công nhân viên.', 'data' => $ticket->fresh()->load('assignee:id,name')]);
    }

    public function acknowledgeSchedule(Request $request, TicketSchedule $schedule): JsonResponse
    {
        abort_unless($request->user()->canAccessPermission('work.schedule.acknowledge'), 403);
        [$ticket, $schedule, $changed] = DB::transaction(function () use ($schedule, $request) {
            $ticket = Ticket::whereKey($schedule->ticket_id)->lockForUpdate()->firstOrFail();
            $schedule = $ticket->schedules()->whereKey($schedule->id)->lockForUpdate()->firstOrFail();
            abort_unless($request->user()->role === 'staff' && (int) $schedule->staff_id === (int) $request->user()->id, 403);
            abort_unless($schedule->status !== 'cancelled', 422, 'Lịch này đã bị quản lý hủy.');
            abort_unless((int) $ticket->assigned_to_id === (int) $schedule->staff_id, 403);
            abort_unless(in_array($ticket->status, ['assigned', 'reopened', 'in_progress'], true), 422, 'Phiếu không ở trạng thái có thể bắt đầu xử lý.');
            if ($schedule->status === 'acknowledged' && $ticket->status === 'in_progress') {
                return [$ticket, $schedule, false];
            }

            $previousStatus = $ticket->status;
            $schedule->update(['status' => 'acknowledged', 'acknowledged_at' => now()]);
            if (in_array($previousStatus, ['assigned', 'reopened'], true)) {
                $ticket->update(['status' => 'in_progress']);
                TicketLog::create([
                    'ticket_id' => $ticket->id,
                    'user_id' => $request->user()->id,
                    'from_status' => $previousStatus,
                    'to_status' => 'in_progress',
                    'note' => 'Nhân viên xác nhận đã đến và bắt đầu xử lý.',
                ]);
            }
            return [$ticket, $schedule, true];
        });
        if (! $changed) {
            return response()->json(['message' => 'Bạn đã xác nhận lịch này rồi.', 'data' => $schedule]);
        }
        $payload = [
            'ticket_id' => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'title' => $ticket->title,
            'status' => $ticket->status,
            'schedule_id' => $schedule->id,
            'schedule_status' => 'acknowledged',
            'message' => $request->user()->name . ' đã xác nhận có mặt và bắt đầu xử lý phiếu.',
        ];
        Notification::send(User::where('role', 'admin')->get(), new TicketActivity($payload));
        Notification::send(User::whereKey($ticket->reporter_id)->get(), new TicketActivity($payload));

        return response()->json(['message' => 'Đã xác nhận lịch. Quản lý và người báo sự cố đã được thông báo.', 'data' => $schedule->fresh()]);
    }

    public function cancelSchedule(Request $request, TicketSchedule $schedule): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        [$ticket, $schedule] = DB::transaction(function () use ($schedule, $data, $request) {
            $ticket = Ticket::whereKey($schedule->ticket_id)->lockForUpdate()->firstOrFail();
            $schedule = $ticket->schedules()->whereKey($schedule->id)->lockForUpdate()->firstOrFail();
            abort_if($schedule->starts_at?->lt(VietnamTime::today()), 422, 'Lịch của ngày đã qua chỉ được xem, không thể hủy.');
            abort_unless($schedule->status !== 'cancelled', 422, 'Lịch này đã được hủy trước đó.');
            abort_unless(in_array($ticket->status, ['assigned', 'reopened'], true), 422, 'Chỉ có thể hủy lịch của phiếu đang được phân công.');

            $schedule->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancellation_note' => $data['note'] ?? null,
            ]);

            $hasAnotherActiveSchedule = $ticket->schedules()
                ->where('id', '!=', $schedule->id)
                ->where('status', '!=', 'cancelled')
                ->exists();
            if (! $hasAnotherActiveSchedule) {
                $ticket->update([
                    'status' => $ticket->status === 'assigned' ? 'new' : 'reopened',
                    'assigned_to_id' => null,
                ]);
                if ($ticket->status === 'new') {
                    TicketLog::create([
                        'ticket_id' => $ticket->id,
                        'user_id' => $request->user()->id,
                        'from_status' => 'assigned',
                        'to_status' => 'new',
                        'note' => 'Quản lý đã hủy lịch và đưa phiếu về hàng chờ phân công.' . (($data['note'] ?? null) ? ' Lý do: ' . $data['note'] : ''),
                    ]);
                }
            }
            return [$ticket, $schedule];
        });

        $payload = [
            'ticket_id' => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'title' => $ticket->title,
            'status' => $ticket->fresh()->status,
            'schedule_id' => $schedule->id,
            'schedule_status' => 'cancelled',
            'message' => 'Lịch xử lý đã bị quản lý hủy.' . (filled($data['note'] ?? null) ? ' Lý do: ' . $data['note'] : ''),
        ];
        Notification::send(User::whereKey($schedule->staff_id)->get(), new TicketActivity($payload));
        Notification::send(User::whereKey($ticket->reporter_id)->get(), new TicketActivity($payload));

        return response()->json(['message' => 'Đã hủy lịch và thông báo cho nhân viên cùng người báo sự cố.', 'data' => $schedule->fresh()]);
    }

    public function staffUpdate(Request $request, Ticket $ticket): JsonResponse
    {
        abort_unless($request->user()->role === 'admin' || $ticket->assigned_to_id === $request->user()->id, 403);
        abort_unless($request->user()->canAccessPermission($request->user()->role === 'admin' ? 'ticket.assign' : 'work.ticket.update'), 403);
        $data = $request->validate([
            'status' => ['required', Rule::in(['in_progress', 'resolved'])],
            'equipment_id' => ['nullable', 'integer', 'min:1'],
            'knowledge_steps' => ['nullable', 'string', 'max:2000'],
            'knowledge_check' => ['nullable', 'string', 'max:240'],
            'note' => ['nullable', 'string', 'max:3000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['image', 'max:5120'],
        ]);
        [$ticket, $targetStatus] = DB::transaction(function () use ($request, $ticket, $data) {
            $ticket = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            abort_unless($request->user()->role === 'admin' || $ticket->assigned_to_id === $request->user()->id, 403);
            // Once the ticket is in progress, uploading repair evidence submits the result for manager review.
            $targetStatus = $data['status'] === 'resolved'
                || ($ticket->status === 'in_progress' && $request->hasFile('attachments'))
                ? 'resolved'
                : 'in_progress';

            if ($targetStatus === 'in_progress' && !in_array($ticket->status, ['assigned', 'reopened', 'in_progress'], true)) {
                abort(422, 'Phiếu chưa sẵn sàng để bắt đầu xử lý.');
            }
            if ($targetStatus === 'resolved' && $ticket->status !== 'in_progress') {
                abort(422, 'Nhân viên cần bắt đầu xử lý phiếu trước khi gửi kết quả hoàn thành.');
            }

            $activeAcknowledgedSchedule = $ticket->schedules()
                ->where('staff_id', $ticket->assigned_to_id)
                ->where('status', 'acknowledged')
                ->whereNull('cancelled_at')
                ->exists();
            if (!$activeAcknowledgedSchedule) {
                abort(422, 'Chưa thể cập nhật tiến độ: cần xác nhận lịch xử lý trước.');
            }
            $note = $data['note'] ?? '';
            if ($targetStatus === 'resolved') {
                // Apply the same requirements to explicit completion and older clients sending evidence with progress.
                $request->validate([
                    'knowledge_steps' => ['required', 'min:6'],
                    'knowledge_check' => ['required', 'min:5'],
                    'attachments' => ['required', 'array', 'min:1'],
                ], [
                    'knowledge_steps.required' => 'Hãy mô tả cách bạn đã khắc phục sự cố.',
                    'knowledge_steps.min' => 'Mô tả cách khắc phục bằng ít nhất 6 ký tự.',
                    'knowledge_check.required' => 'Hãy ghi kết quả kiểm tra sau khi sửa.',
                    'knowledge_check.min' => 'Ghi kết quả kiểm tra bằng ít nhất 5 ký tự.',
                    'attachments.required' => 'Vui lòng tải ảnh minh chứng sau sửa chữa trước khi gửi quản lý xác nhận.',
                ]);
                GuideSource::validateRepair($data['knowledge_steps'], $data['knowledge_check']);
                $repair = $data['knowledge_steps']."\n".$data['knowledge_check'];
                if ($note === $repair) {
                    unset($data['note']);
                }
                $note = trim($repair."\n".($data['note'] ?? ''));
                // Older uncategorized tickets still retain the complete repair record in the ticket log.
                if ($ticket->campus_id && $ticket->room_id && $ticket->category_id) {
                    GuideSource::capture($ticket, $data, $request->user()->id);
                }
            } elseif (filled($data['knowledge_steps'] ?? null) || filled($data['knowledge_check'] ?? null)) {
                throw ValidationException::withMessages(['attachments' => 'Thêm ảnh minh chứng để lưu các bước cùng kết quả hoàn thành.']);
            } elseif (blank($note)) {
                throw ValidationException::withMessages(['note' => 'Vui lòng nhập ghi chú tiến độ trước khi lưu.']);
            }

            $previous = $ticket->status;
            $ticket->update([
                'status' => $targetStatus,
                'resolution_note' => $targetStatus === 'resolved' ? $note : $ticket->resolution_note,
                'resolved_at' => $targetStatus === 'resolved' ? now() : null,
            ]);
            TicketLog::create([
                'ticket_id' => $ticket->id,
                'user_id' => $request->user()->id,
                'from_status' => $previous,
                'to_status' => $targetStatus,
                'note' => $note,
            ]);
            foreach ($request->file('attachments', []) as $file) {
                $path = ImageStorage::attachment($file, $ticket, 'repair');
                TicketAttachment::create([
                    'ticket_id' => $ticket->id,
                    'uploaded_by_id' => $request->user()->id,
                    'path' => $path,
                    'original_name' => basename($path),
                    'attachment_type' => 'repair',
                ]);
            }
            return [$ticket, $targetStatus];
        });

        $message = $targetStatus === 'resolved'
            ? 'Nhân viên đã gửi kết quả xử lý, đang chờ quản lý xác nhận.'
            : 'Nhân viên đã cập nhật tiến độ xử lý phiếu.';
        $payload = [
            'ticket_id' => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'title' => $ticket->title,
            'status' => $targetStatus,
            'message' => $message,
        ];
        Notification::send(User::where('role', 'admin')->get(), new TicketActivity($payload));
        Notification::send(User::whereKey($ticket->reporter_id)->get(), new TicketActivity($payload));
        if ($request->hasFile('attachments')) {
            ActivityLog::record($request, 'ticket.repair_attachments_added', $ticket, 'Added repair evidence to a ticket.', [
                'new_values' => ['file_count' => count($request->file('attachments'))],
            ]);
        }
        return response()->json(['message' => $message, 'data' => $ticket->fresh()]);
    }
    public function close(Request $request, Ticket $ticket): JsonResponse
    {
        [$ticket, $closingOverdueWork, $closeNote] = DB::transaction(function () use ($request, $ticket) {
            $ticket = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $currentActiveSchedule = $ticket->schedules()
                ->where('status', '!=', 'cancelled')
                ->whereNull('cancelled_at')
                ->orderByDesc('starts_at')
                ->first();
            $closingOverdueWork = $ticket->status === 'in_progress'
                && $currentActiveSchedule?->status === 'acknowledged'
                && $currentActiveSchedule->ends_at?->isPast();
            abort_unless($ticket->status === 'resolved' || $closingOverdueWork, 422, 'Chỉ có thể xác nhận phiếu đã hoàn thành hoặc đóng phiếu đang xử lý có lịch quá hạn.');
            if ($ticket->status === 'resolved') {
                abort_unless($ticket->repairAttachments()->exists(), 422, 'Phiếu chưa có ảnh minh chứng sửa chữa để quản lý kiểm tra.');
                $hasAcknowledgedSchedule = $ticket->schedules()
                    ->where('staff_id', $ticket->assigned_to_id)
                    ->where('status', 'acknowledged')
                    ->whereNull('cancelled_at')
                    ->exists();
                abort_unless($hasAcknowledgedSchedule, 422, 'Không thể xác nhận hoàn thành: phiếu chưa có lịch xử lý được nhân viên xác nhận.');
            }
            $data = $request->validate(['note' => [$closingOverdueWork ? 'required' : 'nullable', 'string', 'max:2000']]);
            $closeNote = $data['note'] ?? 'Quản lý đã xác nhận kết quả.';
            $this->transition($request, $ticket, 'closed', $closeNote);
            if (! $closingOverdueWork) {
                GuideSource::ticketChanged($ticket, false);
            }
            return [$ticket, $closingOverdueWork, $closeNote];
        });
        $message = $closingOverdueWork
            ? 'Quản lý đã đóng phiếu đang xử lý quá hạn. Lý do: '.$closeNote
            : 'Phiếu đã được quản lý xác nhận hoàn thành.';
        $this->notifyPeople($ticket, ['ticket_id' => $ticket->id, 'ticket_number' => $ticket->ticket_number, 'title' => $ticket->title, 'status' => 'closed', 'note' => $closingOverdueWork ? $closeNote : null, 'message' => $message]);
        return response()->json(['message' => 'Đã đóng phiếu.', 'data' => $ticket->fresh()]);
    }

    public function reject(Request $request, Ticket $ticket): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(['spam', 'false_report', 'duplicate', 'other'])],
            'note' => ['required', 'string', 'max:2000'],
        ]);
        $reasonLabels = [
            'spam' => 'Spam/quảng cáo',
            'false_report' => 'Thông tin không có thật',
            'duplicate' => 'Báo cáo trùng lặp',
            'other' => 'Lý do khác',
        ];
        $previousStaffId = null;
        $previousStatus = null;

        DB::transaction(function () use ($request, $ticket, $data, $reasonLabels, &$previousStaffId, &$previousStatus): void {
            $lockedTicket = Ticket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($lockedTicket->status, ['new', 'assigned', 'reopened'], true), 422, 'Chỉ có thể từ chối phiếu chưa bắt đầu xử lý.');
            abort_if(
                $lockedTicket->schedules()->where('status', 'acknowledged')->whereNull('cancelled_at')->exists(),
                422,
                'Nhân viên đã xác nhận lịch xử lý. Hãy để nhân viên hoặc quản lý cập nhật tiến độ trước khi đóng phiếu.',
            );

            $previousStatus = $lockedTicket->status;
            $previousStaffId = $lockedTicket->assigned_to_id;
            $reasonLabel = $reasonLabels[$data['reason']];
            $historyNote = "Quản lý từ chối phiếu ({$reasonLabel}): {$data['note']}";

            $lockedTicket->schedules()
                ->where('status', 'scheduled')
                ->whereNull('cancelled_at')
                ->get()
                ->each(fn (TicketSchedule $schedule) => $schedule->update([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                    'cancellation_note' => $historyNote,
                ]));

            $lockedTicket->update([
                'status' => 'rejected',
                'assigned_to_id' => null,
                'closed_at' => now(),
                'rejection_reason' => $data['reason'],
                'rejection_note' => $data['note'],
            ]);
            TicketLog::create([
                'ticket_id' => $lockedTicket->id,
                'user_id' => $request->user()->id,
                'from_status' => $previousStatus,
                'to_status' => 'rejected',
                'note' => $historyNote,
            ]);
        });

        $payload = [
            'ticket_id' => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'title' => $ticket->title,
            'status' => 'rejected',
            'rejection_reason' => $data['reason'],
            'message' => 'Phiếu đã được quản lý đóng do không hợp lệ. Lý do: '.$reasonLabels[$data['reason']].'. '.$data['note'],
        ];
        $recipientIds = array_filter([$ticket->reporter_id, $previousStaffId]);
        Notification::send(User::whereIn('id', $recipientIds)->get(), new TicketActivity($payload));

        return response()->json(['message' => 'Đã đóng phiếu không hợp lệ.', 'data' => $ticket->fresh()]);
    }

    public function reopen(Request $request, Ticket $ticket): JsonResponse
    {
        abort_unless(in_array($ticket->status, ['resolved', 'closed', 'rejected'], true), 422, 'Chỉ có thể mở lại phiếu đã hoàn thành hoặc bị từ chối.');
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        $wasRejected = false;
        $oldRepairPaths = [];
        DB::transaction(function () use ($request, $ticket, $data, &$wasRejected, &$oldRepairPaths) {
            $lockedTicket = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($lockedTicket->status, ['resolved', 'closed', 'rejected'], true), 422, 'Phiếu đã được cập nhật. Hãy tải lại trang trước khi thao tác.');

            $wasRejected = $lockedTicket->status === 'rejected';
            $oldRepairPaths = $lockedTicket->repairAttachments()->lockForUpdate()->pluck('path')->all();
            $this->transition($request, $lockedTicket, 'reopened', $data['note'], $wasRejected ? [
                'rejection_reason' => null,
                'rejection_note' => null,
            ] : []);
            $lockedTicket->repairAttachments()->delete();
            GuideSource::ticketChanged($lockedTicket, true);
        });
        if ($oldRepairPaths !== []) {
            Storage::disk('repair-evidence')->delete($oldRepairPaths);
            ActivityLog::record($request, 'ticket.repair_attachments_deleted', $ticket, 'Removed previous repair evidence after reopening a ticket.', [
                'old_values' => ['file_count' => count($oldRepairPaths)],
            ]);
        }
        if ($wasRejected) {
            Notification::send(User::whereKey($ticket->reporter_id)->get(), new TicketActivity([
                'ticket_id' => $ticket->id,
                'ticket_number' => $ticket->ticket_number,
                'title' => $ticket->title,
                'status' => 'reopened',
                'message' => 'Quản lý đã khôi phục phiếu bị từ chối. Phiếu đang chờ tiếp nhận lại.',
            ]));
        } else {
            $this->notifyPeople($ticket, ['ticket_id' => $ticket->id, 'ticket_number' => $ticket->ticket_number, 'title' => $ticket->title, 'status' => 'reopened', 'message' => 'Quản lý yêu cầu tiếp tục xử lý phiếu.']);
        }
        $message = $wasRejected
            ? 'Đã khôi phục phiếu bị từ chối và chuyển về trạng thái chờ tiếp nhận.'
            : 'Đã yêu cầu xử lý lại. Ảnh sửa chữa cũ đã được xóa để nhân viên gửi kết quả mới.';
        return response()->json(['message' => $message, 'data' => $ticket->fresh()]);
    }

    private function transition(Request $request, Ticket $ticket, string $status, ?string $note, array $extra = []): void
    {
        DB::transaction(function () use ($request, $ticket, $status, $note, $extra) {
            $old = $ticket->status;
            $ticket->update(['status' => $status, 'closed_at' => $status === 'closed' ? now() : null, ...$extra]);
            TicketLog::create(['ticket_id' => $ticket->id, 'user_id' => $request->user()->id, 'from_status' => $old, 'to_status' => $status, 'note' => $note]);
        });
    }

    private function notifyPeople(Ticket $ticket, array $payload): void
    {
        if (($payload['status'] ?? null) === 'reopened') {
            $reason = $ticket->logs()->where('to_status', 'reopened')->latest()->value('note');
            if ($reason) {
                $payload['note'] = $reason;
                $payload['message'] = 'Phiếu được quản lý mở lại. Lý do cần xử lý: ' . $reason . ' Ảnh minh chứng sửa chữa cũ đã được xóa; vui lòng gửi ảnh mới sau khi xử lý.';
            }
        }
        Notification::send(User::whereIn('id', array_filter([$ticket->reporter_id, $ticket->assigned_to_id]))->get(), new TicketActivity($payload));
    }

    private function scopeTickets(Builder $query, ?User $user): void
    {
        if ($user?->role === 'admin') return;
        if ($user?->role === 'staff') $query->where('assigned_to_id', $user->id);
        else $query->where('reporter_id', $user?->id ?? 0);
    }

    private function canViewRepair(User $user, Ticket $ticket): bool
    {
        return ($user->role === 'admin' && $user->canAccessPermission('ticket.view'))
            || ($user->role === 'staff' && $user->canAccessPermission('work.ticket.view') && $ticket->assigned_to_id === $user->id);
    }

    private function canView(?User $user, Ticket $ticket): bool
    {
        return $user && ($ticket->reporter_id === $user->id || $this->canViewRepair($user, $ticket));
    }

    private function priority(string $label): string
    {
        $label = trim(mb_strtolower($label));
        if ($label === 'low' || str_starts_with($label, 'thấp')) return 'low';
        if ($label === 'urgent' || str_starts_with($label, 'khẩn cấp') || str_contains($label, 'an toàn') || str_contains($label, 'sớm')) return 'urgent';
        if ($label === 'high' || str_starts_with($label, 'cao') || str_contains($label, 'cả lớp') || str_contains($label, 'phòng')) return 'high';
        return 'normal';
    }
}
