<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Campus;
use App\Models\Room;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;

class LocationController extends Controller
{
    public function buildings(Request $request): JsonResponse
    {
        $filters = $request->validate(['campus_id' => ['nullable', 'integer', 'exists:campuses,id']]);
        $query = Building::with(['campus:id,code,name', 'rooms' => fn ($rooms) =>
            $rooms->withCount('tickets')
        ])->withCount('rooms');
        if (!empty($filters['campus_id'])) $query->where('campus_id', $filters['campus_id']);
        return response()->json(['data' => $query->orderBy('code')->get()]);
    }

    public function createBuilding(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAccessPermission('location.add'), 403);
        $selectedCampusId = $request->session()->get('admin_campus_id');
        $uniqueCampusId = $selectedCampusId ?: $request->input('campus_id') ?: $request->user()->accessibleCampusIds()->first();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120', Rule::unique('buildings', 'name')->where('campus_id', $uniqueCampusId)],
            'description' => ['nullable', 'string', 'max:500'],
            'campus_id' => ['nullable', 'integer', Rule::exists('campuses', 'id')->where('is_active', true)],
        ]);
        $selectedCampusId = $request->hasSession() ? $request->session()->get('admin_campus_id') : null;
        if ($selectedCampusId) {
            abort_unless($request->user()->accessibleCampusIds()->contains((int) $selectedCampusId), 403);
            abort_if(isset($data['campus_id']) && (int) $data['campus_id'] !== (int) $selectedCampusId, 422, 'Cơ sở gửi lên không khớp với cơ sở đang chọn.');
            $data['campus_id'] = (int) $selectedCampusId;
        } else {
            $data['campus_id'] = $data['campus_id'] ?? $request->user()->accessibleCampusIds()->first();
        }
        abort_unless($data['campus_id'] && $request->user()->accessibleCampusIds()->contains((int) $data['campus_id']), 403);
        Validator::make($data, [
            'code' => [Rule::unique('buildings', 'code')],
        ], ['code.unique' => 'Mã khu nhà đã được sử dụng. Mỗi khu nhà cần có mã riêng trên toàn hệ thống.'])->validate();
        $building = Building::create($data);
        return response()->json(['message' => 'Đã tạo tòa nhà.', 'data' => $building->load('campus')], 201);
    }

    public function updateBuilding(Request $request, Building $building): JsonResponse
    {
        abort_unless($request->user()->canAccessPermission('location.edit'), 403);
        $data = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:40'],
            'name' => ['sometimes', 'required', 'string', 'max:120', Rule::unique('buildings', 'name')->where('campus_id', $request->input('campus_id', $building->campus_id))->ignore($building->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'campus_id' => ['sometimes', 'required', 'integer', Rule::exists('campuses', 'id')->where('is_active', true)],
        ]);
        if (isset($data['campus_id'])) {
            abort_unless($request->user()->accessibleCampusIds()->contains((int) $data['campus_id']), 403);
            if ((int) $data['campus_id'] !== (int) $building->campus_id && $building->rooms()
                ->withoutGlobalScope('accessible_campuses')
                ->whereHas('tickets', fn ($tickets) => $tickets->withoutGlobalScope('accessible_campuses'))->exists()) {
                abort(422, 'Không thể chuyển cơ sở cho tòa nhà đã có phiếu sự cố; hãy giữ nguyên lịch sử xử lý.');
            }
        }
        Validator::make(['code' => $data['code'] ?? $building->code], [
            'code' => [Rule::unique('buildings', 'code')
                ->ignore($building->id)],
        ], ['code.unique' => 'Mã khu nhà đã được sử dụng. Mỗi khu nhà cần có mã riêng trên toàn hệ thống.'])->validate();
        $building->update($data);
        return response()->json(['message' => 'Đã cập nhật tòa nhà.', 'data' => $building->load('campus')]);
    }

    public function deleteBuilding(Request $request, Building $building): JsonResponse
    {
        abort_unless($request->user()->canAccessPermission('location.delete'), 403);
        $building->delete();
        return response()->json(['message' => 'Đã xóa tòa nhà và các phòng thuộc tòa nhà.']);
    }

    public function createRoom(Request $request, Building $building): JsonResponse
    {
        abort_unless($request->user()->canAccessPermission('location.add'), 403);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('rooms', 'code')->where(fn ($query) => $query->whereIn('building_id', Building::query()->select('id')->where('campus_id', $building->campus_id)))],
            'name' => ['required', 'string', 'max:120', Rule::unique('rooms', 'name')->where(fn ($query) => $query->whereIn('building_id', Building::query()->select('id')->where('campus_id', $building->campus_id)))],
            'floor' => ['nullable', 'integer', 'min:0', 'max:99'],
        ]);
        $room = $building->rooms()->create([
            'code' => $data['code'],
            'name' => $data['name'],
            'floor' => $data['floor'] ?? $this->floorFromRoomCode($data['code']),
            'qr_code' => (string) Str::uuid(),
        ]);
        return response()->json(['message' => 'Đã tạo phòng và mã QR riêng.', 'data' => $room->load('building.campus')], 201);
    }

    public function updateRoom(Request $request, Room $room): JsonResponse
    {
        abort_unless($request->user()->canAccessPermission('location.edit'), 403);
        $data = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:40', Rule::unique('rooms', 'code')->where(fn ($query) => $query->whereIn('building_id', Building::query()->select('id')->where('campus_id', $room->building->campus_id)))->ignore($room->id)],
            'name' => ['sometimes', 'required', 'string', 'max:120', Rule::unique('rooms', 'name')->where(fn ($query) => $query->whereIn('building_id', Building::query()->select('id')->where('campus_id', $room->building->campus_id)))->ignore($room->id)],
            'floor' => ['nullable', 'integer', 'min:0', 'max:99'],
        ]);
        $room->update($data);
        return response()->json(['message' => 'Đã cập nhật phòng.', 'data' => $room->load('building.campus')]);
    }

    private function floorFromRoomCode(string $code): ?int
    {
        if (!preg_match('/(\d{3,4})$/', trim($code), $matches)) {
            return null;
        }

        $floorDigits = substr($matches[1], 0, -2);

        return $floorDigits === '' ? null : (int) $floorDigits;
    }

    public function deleteRoom(Request $request, Room $room): JsonResponse
    {
        abort_unless($request->user()->canAccessPermission('location.delete'), 403);
        $room->delete();
        return response()->json(['message' => 'Đã xóa phòng.']);
    }
}
