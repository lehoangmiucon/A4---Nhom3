<?php

namespace App\Http\Controllers;

use App\Models\AccessPermission;
use App\Models\AccessRole;
use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccessRoleController extends Controller
{
    public function indexJson(Request $request): JsonResponse
    {
        abort_unless($request->user()->is_system_admin || $request->user()->canAccessPermission('access.assign'), 403);
        $audience = $request->validate(['audience' => ['nullable', Rule::in(['admin', 'staff'])]])['audience'] ?? 'admin';
        abort_if($audience === 'staff' && ! $request->user()->is_system_admin, 403);
        $roles = AccessRole::with('permissions:id,slug,name')->where('audience', $audience)->orderBy('name')
            ->whereDoesntHave('permissions', fn ($permissions) => $permissions->where('slug', 'access.manage'));
        if (! $request->user()->is_system_admin) {
            $roles->whereDoesntHave('permissions', fn ($permissions) => $permissions->whereIn('slug', ['access.manage', 'access.assign']));
        }
        return response()->json(['data' => $roles->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->is_system_admin, 403);
        $data = $this->validated($request);
        $role = DB::transaction(function () use ($data): AccessRole {
            $role = AccessRole::create(['name' => $data['name'], 'description' => $data['description'] ?? null, 'audience' => $data['audience']]);
            $role->permissions()->sync($data['permission_ids'] ?? []);
            return $role;
        });
        ActivityLog::record($request, 'access_role.created', $role, 'Created access role.', ['permission_ids' => $data['permission_ids'] ?? []]);
        return redirect(url('/admin/pages/access-roles'))->with('access_success', 'Đã tạo vai trò.');
    }

    public function update(Request $request, AccessRole $role): RedirectResponse
    {
        abort_unless($request->user()->is_system_admin, 403);
        $data = $this->validated($request, $role);
        abort_if($role->audience !== $data['audience'], 422, 'Không thể đổi loại tài khoản của vai trò đã tạo.');
        abort_if($role->is_protected && $data['name'] !== $role->name, 422, 'Không thể đổi tên vai trò mặc định.');
        if ($role->name === 'Quản trị hệ thống') {
            $controlId = AccessPermission::where('slug', 'access.manage')->value('id');
            abort_unless(in_array($controlId, $data['permission_ids'] ?? [], false), 422, 'Vai trò quản trị hệ thống phải giữ quyền phân quyền.');
        }
        if ($role->audience === 'staff' &&
            $role->users()->whereHas('assignedTickets',
                fn ($tickets) => $tickets->whereNotIn('status', ['closed', 'rejected']))->exists()) {
            $newSlugs = AccessPermission::whereIn('id', $data['permission_ids'] ?? [])->pluck('slug');
            foreach (['work.ticket.view', 'work.ticket.update', 'work.schedule.view', 'work.schedule.acknowledge'] as $required) {
                abort_unless($newSlugs->contains($required), 422,
                    'Vai trò đang được nhân viên có phiếu mở sử dụng. Hãy chuyển phiếu trước khi gỡ quyền công việc.');
            }
        }
        $previous = $role->permissions()->pluck('access_permissions.id')->all();
        DB::transaction(function () use ($role, $data): void {
            $role->update(['name' => $data['name'], 'description' => $data['description'] ?? null]);
            $role->permissions()->sync($data['permission_ids'] ?? []);
        });
        ActivityLog::record($request, 'access_role.updated', $role, 'Updated access role.', ['old_values' => ['permission_ids' => $previous], 'new_values' => ['permission_ids' => $data['permission_ids'] ?? []]]);
        return redirect(url('/admin/pages/access-roles'))->with('access_success', 'Đã cập nhật vai trò.');
    }

    public function destroy(Request $request, AccessRole $role): RedirectResponse
    {
        abort_unless($request->user()->is_system_admin, 403);
        abort_if($role->is_protected, 422, 'Không thể xóa vai trò mặc định.');
        abort_if($role->users()->exists(), 422, 'Hãy chuyển tài khoản sang vai trò khác trước khi xóa.');
        $role->delete();
        return redirect(url('/admin/pages/access-roles'))->with('access_success', 'Đã xóa vai trò.');
    }

    private function validated(Request $request, ?AccessRole $role = null): array
    {
        $data = $request->validate([
            'audience' => ['required', Rule::in(['admin', 'staff'])],
            'name' => ['required', 'string', 'max:100', Rule::unique('access_roles', 'name')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'distinct', 'exists:access_permissions,id'],
        ]);
        if (($role?->name ?? '') !== 'Quản trị hệ thống' &&
            AccessPermission::whereIn('id', $data['permission_ids'] ?? [])->where('slug', 'access.manage')->exists()) {
            throw ValidationException::withMessages(['permission_ids' => 'Quyền sửa vai trò chỉ dành cho tài khoản Huy.']);
        }
        if ($data['audience'] === 'staff') {
            $selectedSlugs = AccessPermission::whereIn('id', $data['permission_ids'] ?? [])->pluck('slug');
            if (($selectedSlugs->contains('work.ticket.update') && ! $selectedSlugs->contains('work.ticket.view'))
                || ($selectedSlugs->contains('work.schedule.acknowledge') && ! $selectedSlugs->contains('work.schedule.view'))) {
                throw ValidationException::withMessages([
                    'permission_ids' => 'Quyền xử lý cần kèm quyền xem phiếu; quyền xác nhận lịch cần kèm quyền xem lịch.',
                ]);
            }
        }
        if (AccessPermission::whereIn('id', $data['permission_ids'] ?? [])->where('audience', '!=', $data['audience'])->exists()) {
            throw ValidationException::withMessages(['permission_ids' => 'Quyền không phù hợp với loại tài khoản đã chọn.']);
        }
        return $data;
    }
}
