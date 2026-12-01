<?php

namespace App\Http\Controllers;

use App\Models\Campus;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CampusController extends Controller
{
    public function options(): JsonResponse
    {
        $user = request()->user();
        $query = Campus::where('is_active', true);
        if ($user && in_array($user->role, ['admin', 'staff'], true)) {
            $query->whereIn('id', $user->accessibleCampusIds());
        }
        return response()->json(['data' => $query->orderBy('name')->get(['id', 'code', 'name'])]);
    }

    public function index(): JsonResponse
    {
        $campuses = Campus::withCount(['buildings' => fn ($query) => $query->withoutGlobalScope('accessible_campuses'), 'users'])
            ->whereIn('id', request()->user()->accessibleCampusIds())
            ->orderBy('name')->get();
        return response()->json(['data' => $campuses]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAccessPermission('campus.add'), 403);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', 'unique:campuses,code'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
        $data['code'] = strtoupper($data['code']);
        $campus = Campus::create($data);
        $campus->users()->syncWithoutDetaching([request()->user()->id]);
        return response()->json(['message' => 'Đã tạo cơ sở.', 'data' => $campus->loadCount('buildings')], 201);
    }

    public function destroy(Request $request, Campus $campus): JsonResponse
    {
        abort_unless($request->user()->canAccessPermission('campus.delete'), 403);
        abort_unless($request->user()->accessibleCampusIds()->contains($campus->id), 403);
        abort_if($request->user()->accessibleCampusIds()->count() < 2, 422, 'Cần giữ lại ít nhất một cơ sở để quản lý.');
        abort_if($campus->buildings()->exists() || DB::table('tickets')->where('campus_id', $campus->id)->exists(),
            422, 'Cơ sở đã có tòa nhà hoặc phiếu báo cáo; chỉ có thể tạm dừng để giữ lịch sử.');
        abort_if($campus->users()->where('users.id', '!=', $request->user()->id)->exists(),
            422, 'Hãy chuyển thành viên sang cơ sở khác trước khi xóa.');
        DB::transaction(function () use ($campus): void {
            $campus->users()->detach();
            $campus->delete();
        });
        return response()->json(['message' => 'Đã xóa cơ sở trống.']);
    }

    public function update(Request $request, Campus $campus): JsonResponse
    {
        abort_unless($request->user()->canAccessPermission('campus.edit'), 403);
        abort_unless($request->user()->accessibleCampusIds()->contains($campus->id), 403);
        $data = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:40', 'alpha_dash', Rule::unique('campuses', 'code')->ignore($campus->id)],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('is_active', $data) && ! $data['is_active'] && $campus->is_active) {
            abort_if($campus->users()->whereIn('role', ['admin', 'staff'])->exists(), 422, 'Hãy chuyển thành viên sang cơ sở khác trước khi tạm dừng cơ sở này.');
        }
        if (isset($data['code'])) $data['code'] = strtoupper($data['code']);
        $campus->update($data);
        return response()->json(['message' => 'Đã cập nhật cơ sở.', 'data' => $campus->fresh()->loadCount('buildings')]);
    }
}
