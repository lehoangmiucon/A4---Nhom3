<?php

namespace App\Http\Controllers;

use App\Support\PasswordPolicy;

use App\Models\User;
use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function filterTeam(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'role' => ['nullable', Rule::in(['admin', 'staff'])],
            'status' => ['nullable', Rule::in(['active', 'unverified', 'locked'])],
            'category' => ['nullable', 'integer', 'exists:categories,id'],
        ]);
        $query = User::query()->whereIn('role', ['admin', 'staff'])
            ->whereHas('campuses', fn ($campuses) => $campuses->whereIn('campuses.id', $request->user()->accessibleCampusIds()))
            ->whereDoesntHave('campuses', fn ($campuses) => $campuses->whereNotIn('campuses.id', $request->user()->accessibleCampusIds()));
        if (!empty($filters['role'])) $query->where('role', $filters['role']);
        if (!empty($filters['status'])) {
            match ($filters['status']) {
                'locked' => $query->where('is_deleted', true),
                'unverified' => $query->where('is_deleted', false)->whereNull('email_verified_at'),
                'active' => $query->where('is_deleted', false)->whereNotNull('email_verified_at'),
            };
        }
        if (!empty($filters['category'])) {
            $query->whereHas('categories', fn($categories) => $categories->whereKey($filters['category']));
        }
        if (!empty($filters['search'])) {
            $search = trim($filters['search']);
            $digits = preg_replace('/\D+/', '', $search);
            $query->where(fn($users) => $users
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->when($digits !== '', fn($users) => $users->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', '') LIKE ?", ["%{$digits}%"])));
        }
        $ids = $query->orderBy('name')->pluck('id');
        return response()->json(['data' => ['ids' => $ids, 'count' => $ids->count()]]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'role' => ['nullable', Rule::in(['student', 'teacher', 'staff', 'admin'])],
            'search' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', Rule::in(['active', 'unverified', 'locked'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = User::query()->select('id', 'name', 'email', 'phone', 'avatar_path', 'role', 'is_deleted', 'email_verified_at', 'created_at')
            ->withCount(['reportedTickets', 'assignedTickets'])
            ->when($request->filled('role'), fn($query) => $query->where('role', $request->string('role')))
            ->when($request->filled('search'), fn($query) => $query->where(fn($q) => $q
                ->where('name', 'like', '%' . $request->string('search') . '%')
                ->orWhere('email', 'like', '%' . $request->string('search') . '%')
                ->orWhere('phone', 'like', '%' . $request->string('search') . '%')));
        if ($request->filled('role') && in_array((string) $request->string('role'), ['admin', 'staff'], true)) {
            $query->whereHas('campuses', fn ($campuses) => $campuses->whereIn('campuses.id', $request->user()->accessibleCampusIds()))
                ->whereDoesntHave('campuses', fn ($campuses) => $campuses->whereNotIn('campuses.id', $request->user()->accessibleCampusIds()));
        } elseif (! $request->filled('role')) {
            $query->where(function ($users) use ($request): void {
                $ids = $request->user()->accessibleCampusIds();
                $users->whereNotIn('role', ['admin', 'staff'])
                    ->orWhere(function ($team) use ($ids): void {
                        $team->whereIn('role', ['admin', 'staff'])
                            ->whereHas('campuses', fn ($campuses) => $campuses->whereIn('campuses.id', $ids))
                            ->whereDoesntHave('campuses', fn ($campuses) => $campuses->whereNotIn('campuses.id', $ids));
                    });
            });
        }
        if (!empty($filters['status'])) {
            match ($filters['status']) {
                'locked' => $query->where('is_deleted', true),
                'unverified' => $query->where('is_deleted', false)->whereNull('email_verified_at'),
                'active' => $query->where('is_deleted', false)->whereNotNull('email_verified_at'),
            };
        }
        return response()->json($query->orderBy('name')->paginate($filters['per_page'] ?? 25)->withQueryString());
    }

    public function staff(Request $request): JsonResponse
    {
        $query = User::with(['categories:id,name,color', 'campuses:id,name'])->where('role', 'staff')->where('is_deleted', false)
            ->whereHas('accessRoles.permissions', fn ($permissions) => $permissions->where('slug', 'work.ticket.view'))
            ->whereHas('accessRoles.permissions', fn ($permissions) => $permissions->where('slug', 'work.ticket.update'))
            ->whereHas('accessRoles.permissions', fn ($permissions) => $permissions->where('slug', 'work.schedule.view'))
            ->whereHas('accessRoles.permissions', fn ($permissions) => $permissions->where('slug', 'work.schedule.acknowledge'))
            ->whereHas('campuses', fn ($campuses) => $campuses->whereIn('campuses.id', $request->user()->accessibleCampusIds()))
            ->whereDoesntHave('campuses', fn ($campuses) => $campuses->whereNotIn('campuses.id', $request->user()->accessibleCampusIds()));
        if ($request->filled('campus_id')) $query->whereHas('campuses', fn ($campuses) => $campuses->whereKey($request->integer('campus_id')));
        return response()->json(['data' => $query->orderBy('name')->get(['id', 'name', 'email', 'phone', 'avatar_path'])]);
    }

    public function createStaff(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAccessPermission('staff.add'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['required', 'string', 'min:8'],
            'category_ids' => ['required', 'array', 'min:1'],
            'category_ids.*' => ['required', 'integer', 'distinct', 'exists:categories,id'],
            'campus_ids' => ['sometimes', 'array', 'min:1'],
            'campus_ids.*' => ['required', 'integer', 'distinct', 'exists:campuses,id'],
        ]);
        $campusIds = collect($data['campus_ids'] ?? [$request->input('campus_id') ?? $request->user()->accessibleCampusIds()->first()])
            ->filter()->map(fn ($id) => (int) $id)->unique()->values();
        abort_if($campusIds->isEmpty() || $campusIds->diff($request->user()->accessibleCampusIds())->isNotEmpty(), 403);
        $user = User::create([
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'password' => Hash::make($data['password']),
            'role' => 'staff',
            'email_verified_at' => now(),
        ]);
        $user->campuses()->sync($campusIds->all());
        $user->categories()->sync($data['category_ids']);
        $user->accessRoles()->sync([\App\Models\AccessRole::where('name', 'Nhân viên kỹ thuật')->value('id')]);
        return response()->json(['message' => 'Đã tạo tài khoản nhân viên.', 'data' => $user->only('id', 'name', 'email', 'role')], 201);
    }

    public function createTeamAccount(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(['admin', 'staff'])],
            'category_ids' => ['required_if:role,staff', 'array', 'min:1'],
            'category_ids.*' => ['required', 'integer', 'distinct', 'exists:categories,id'],
            'campus_ids' => ['sometimes', 'required', 'array', 'min:1'],
            'campus_ids.*' => ['required', 'integer', 'distinct', Rule::exists('campuses', 'id')->where('is_active', true)],
            'access_role_ids' => ['sometimes', 'array', 'min:1'],
            'access_role_ids.*' => ['integer', 'distinct', 'exists:access_roles,id'],
        ]);
        $campusIds = collect($data['campus_ids'] ?? [$request->input('campus_id') ?? $request->user()->accessibleCampusIds()->first()])
            ->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $allowedCampusIds = $request->user()->accessibleCampusIds();
        if ($campusIds->isEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'campus_ids' => 'Chọn ít nhất một cơ sở được cấp quyền.',
            ]);
        }
        if ($campusIds->diff($allowedCampusIds)->isNotEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'campus_ids' => 'Bạn chỉ có thể cấp quyền tại các cơ sở mình quản lý.',
            ]);
        }
        if ($data['role'] === 'admin') abort_unless($request->user()->canAccessPermission('manager.edit'), 403);
        if ($data['role'] === 'staff') abort_unless($request->user()->canAccessPermission('staff.add'), 403);
        if (isset($data['access_role_ids'])) {
            abort_if($data['role'] !== 'admin', 422);
            abort_unless($request->user()->is_system_admin, 403);
            abort_if(\App\Models\AccessRole::whereIn('id', $data['access_role_ids'])
                ->where('audience', '!=', $data['role'])->exists(), 422);
        }
        if ($data['role'] === 'staff' && empty($data['category_ids'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'category_ids' => 'Chọn ít nhất một danh mục sự cố cho nhân viên.',
            ]);
        }

        $user = User::create([
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
            'email_verified_at' => now(),
        ]);
        $user->campuses()->sync($campusIds->all());
        if ($user->role === 'admin') {
            $user->accessRoles()->sync($data['access_role_ids'] ?? [\App\Models\AccessRole::where('name', 'Quản lý')->where('audience', 'admin')->value('id')]);
            $user->update(['is_system_admin' => $user->accessRoles()->whereHas('permissions', fn ($q) => $q->where('slug', 'access.manage'))->exists()]);
        }
        if ($user->role === 'staff') {
            $user->accessRoles()->sync([\App\Models\AccessRole::where('name', 'Nhân viên kỹ thuật')->where('audience', 'staff')->value('id')]);
            $user->categories()->sync($data['category_ids']);
        }
        return response()->json([
            'message' => $data['role'] === 'admin' ? 'Đã tạo tài khoản quản lý.' : 'Đã tạo tài khoản nhân viên.',
            'data' => $user->load('campuses:id,code,name')->only('id', 'name', 'email', 'role', 'campuses'),
        ], 201);
    }

    public function updateTeamAccount(Request $request, User $user): JsonResponse
    {
        abort_unless(in_array($user->role, ['admin', 'staff'], true), 404);
        abort_if($user->isProtectedSystemAccount(), 403, 'Không thể chỉnh sửa thông tin tài khoản quản trị hệ thống.');
        abort_if($user->is_system_admin && ! $request->user()->is_system_admin, 403);
        abort_unless($request->user()->canManageCampusMember($user), 404);
        if ($user->role === 'staff') abort_unless($request->user()->canAccessPermission('staff.edit'), 403);
        if ($user->role === 'admin') {
            abort_unless($request->user()->canAccessPermission('manager.edit'), 403);
        }
        abort_if($user->is($request->user()), 422, 'Không thể tự thay đổi phạm vi cơ sở của tài khoản đang đăng nhập.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['nullable', 'string', 'min:8'],
            'category_ids' => [$user->role === 'staff' ? 'required' : 'nullable', 'array', ...($user->role === 'staff' ? ['min:1'] : [])],
            'category_ids.*' => ['required', 'integer', 'distinct', 'exists:categories,id'],
            'campus_ids' => ['required', 'array', 'min:1'],
            'campus_ids.*' => ['required', 'integer', 'distinct', Rule::exists('campuses', 'id')->where('is_active', true)],
        ]);
        if ($user->role === 'staff' && empty($data['category_ids'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'category_ids' => 'Chọn ít nhất một danh mục sự cố cho nhân viên.',
            ]);
        }
        $campusIds = collect($data['campus_ids'])->map(fn ($id) => (int) $id)->unique()->values();
        if ($campusIds->diff($request->user()->accessibleCampusIds())->isNotEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'campus_ids' => 'Bạn chỉ có thể cấp quyền tại các cơ sở mình quản lý.',
            ]);
        }

        if ($user->role === 'staff') {
            $openTickets = $user->assignedTickets()->whereNotIn('status', ['closed', 'rejected']);
            abort_if((clone $openTickets)->whereNotIn('campus_id', $campusIds->all())->exists(), 422,
                'Nhân viên còn phiếu mở ở cơ sở bị bỏ chọn. Hãy chuyển phiếu trước.');
            abort_if((clone $openTickets)->whereNotIn('category_id', $data['category_ids'])->exists(), 422,
                'Nhân viên còn phiếu mở thuộc danh mục bị bỏ chọn. Hãy chuyển phiếu trước.');
        }
        DB::transaction(function () use ($request, $user, $data, $campusIds): void {
            $this->saveTeamProfile($user, $data);
            $user->campuses()->sync($campusIds->all());
            if ($user->role === 'staff') $user->categories()->sync($data['category_ids'] ?? []);
            ActivityLog::record($request, 'team.campuses_updated', $user, 'Updated team campus access.', [
                'campus_ids' => $campusIds->all(),
            ]);
        });

        return response()->json([
            'message' => 'Đã cập nhật thông tin và phạm vi cơ sở.',
            'data' => $user->fresh()->load('campuses:id,code,name', 'categories:id,name,color'),
        ]);
    }

    public function updateStaff(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()->canAccessPermission('staff.edit'), 403);
        abort_unless($user->role === 'staff', 404);
        abort_if($user->isProtectedSystemAccount(), 403, 'Không thể chỉnh sửa tài khoản quản trị hệ thống.');
        abort_unless($request->user()->canManageCampusMember($user), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['nullable', 'string', 'min:8'],
            'category_ids' => ['required', 'array', 'min:1'],
            'category_ids.*' => ['required', 'integer', 'distinct', 'exists:categories,id'],
        ]);

        abort_if($user->assignedTickets()->whereNotIn('status', ['closed', 'rejected'])
            ->whereNotIn('category_id', $data['category_ids'])->exists(), 422,
            'Nhân viên còn phiếu mở thuộc danh mục bị bỏ chọn. Hãy chuyển phiếu trước.');
        DB::transaction(function () use ($request, $user, $data): void {
            $this->saveTeamProfile($user, $data);
            $previousCategoryIds = $user->categories()->pluck('categories.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $user->categories()->sync($data['category_ids']);
            $newCategoryIds = array_map('intval', $data['category_ids']);
            sort($newCategoryIds);
            if ($previousCategoryIds !== $newCategoryIds) {
                ActivityLog::record($request, 'staff.categories_updated', $user, 'Updated staff issue categories.', [
                    'old_values' => ['category_ids' => $previousCategoryIds],
                    'new_values' => ['category_ids' => $newCategoryIds],
                ]);
            }
        });

        return response()->json([
            'message' => ! empty($data['password'])
                ? 'Đã đổi mật khẩu và đăng xuất nhân viên khỏi các thiết bị.'
                : 'Đã cập nhật thông tin và danh mục xử lý của nhân viên.',
            'data' => $user->fresh()->load('categories:id,name,color')->only('id', 'name', 'email', 'role', 'is_deleted', 'categories'),
        ]);
    }

    // Both staff editors call this inside the same transaction as role/category updates.
    private function saveTeamProfile(User $user, array $data): void
    {
        $user->fill(['name' => $data['name'], 'phone' => $data['phone'] ?? null]);
        if (empty($data['password'])) {
            $user->save();
            return;
        }

        PasswordPolicy::ensureDifferent($data['password'], $user->password);
        $user->password = Hash::make($data['password']);
        $user->setRememberToken(Str::random(60));
        $user->save();
        $user->tokens()->delete();
        if (config('session.driver') === 'database' && Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
    }

    public function updateRole(Request $request, User $user): JsonResponse
    {
        if (in_array($user->role, ['admin', 'staff'], true)) {
            abort_unless($request->user()->canManageCampusMember($user), 404);
        }
        abort_if($user->isProtectedSystemAccount(), 403, 'Không thể thay đổi vai trò tài khoản quản trị hệ thống.');
        abort_if($user->is_system_admin && ! $request->user()->is_system_admin, 403);
        abort_if($user->is($request->user()), 422, 'Không thể tự đổi vai trò tài khoản đang đăng nhập.');
        $data = $request->validate(['role' => ['required', Rule::in(['admin', 'staff', 'student', 'teacher'])]]);
        if ($user->role === 'admin' || $data['role'] === 'admin') abort_unless($request->user()->canAccessPermission('manager.edit'), 403);
        else abort_unless($request->user()->canAccessPermission('user.edit'), 403);
        if (in_array($data['role'], ['admin', 'staff'], true) && ! in_array($user->role, ['admin', 'staff'], true)) {
            $campusId = $request->user()->accessibleCampusIds()->first();
            abort_if(! $campusId, 422, 'Tài khoản quản lý hiện tại chưa có cơ sở để cấp cho thành viên mới.');
            $user->campuses()->sync([$campusId]);
        }
        $wasAdmin = $user->role === 'admin';
        $wasStaff = $user->role === 'staff';
        abort_if($wasStaff && $data['role'] !== 'staff' && $user->assignedTickets()
            ->whereNotIn('status', ['closed', 'rejected'])->exists(), 422,
            'Nhân viên còn phiếu đang xử lý. Hãy chuyển phiếu trước khi đổi loại tài khoản.');
        DB::transaction(function () use ($user, $data, $wasAdmin, $wasStaff): void {
            $user->update(['role' => $data['role']]);
            if ($data['role'] !== 'admin' && $user->is_system_admin) {
                $user->update(['is_system_admin' => false]);
                $this->revokeManagerLogin($user);
            }
            if ($data['role'] === 'admin' && ! $wasAdmin) {
                $user->accessRoles()->sync([\App\Models\AccessRole::where('name', 'Quản lý')->value('id')]);
            } elseif ($data['role'] === 'staff' && $wasAdmin) {
                $user->accessRoles()->sync([\App\Models\AccessRole::where('name', 'Nhân viên kỹ thuật')->value('id')]);
            } elseif ($data['role'] === 'staff' && $user->accessRoles()->where('audience', 'staff')->doesntExist()) {
                $user->accessRoles()->sync([\App\Models\AccessRole::where('name', 'Nhân viên kỹ thuật')->value('id')]);
            } elseif ($data['role'] !== 'admin' && $data['role'] !== 'staff' && ($wasAdmin || $wasStaff)) {
                $user->accessRoles()->detach();
                $user->update(['can_manage_campuses' => false, 'can_manage_locations' => false, 'can_manage_manager_accounts' => false]);
            }

            if ($data['role'] === 'teacher') {
                $user->reportedTickets()
                    ->whereIn('priority', ['low', 'normal'])
                    ->get()
                    ->each(fn ($ticket) => $ticket->update(['priority' => 'high']));
            }
        });
        return response()->json(['message' => 'Đã cập nhật vai trò.', 'data' => $user->only('id', 'name', 'email', 'role')]);
    }

    public function updateAccessRoles(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->is_system_admin || $actor->canAccessPermission('access.assign'), 403);
        abort_unless($user->role === 'admin' && $actor->canManageCampusMember($user), 404);
        abort_if($user->isProtectedSystemAccount() || $user->is($actor), 403);
        $data = $request->validate([
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer', 'distinct', 'exists:access_roles,id'],
        ]);
        $roles = \App\Models\AccessRole::with('permissions:id,slug')->whereIn('id', $data['role_ids'])->get();
        abort_unless($roles->count() === count($data['role_ids']) &&
            $roles->every(fn ($role) => $role->audience === $user->role), 422, 'Vai trò không phù hợp với loại tài khoản.');
        $system = $roles->contains(fn ($role) => $role->permissions->contains('slug', 'access.manage'));
        abort_if(($system || $user->is_system_admin) && ! $actor->is_system_admin, 403);
        if (! $actor->is_system_admin) {
            abort_if($user->can_manage_campuses || $user->can_manage_locations || $user->can_manage_manager_accounts, 403);
            abort_if($user->accessRoles()->whereHas('permissions',
                fn ($permissions) => $permissions->whereIn('slug', ['access.manage', 'access.assign']))->exists(), 403);
            abort_if($roles->contains(fn ($role) => $role->permissions->contains('slug', 'access.assign')), 403);
            abort_if($roles->contains(fn ($role) => $role->permissions->contains('slug', 'manager.delete'))
                && ! $actor->canAccessPermission('manager.delete'), 403);
        }
        $previous = $user->accessRoles()->pluck('access_roles.id')->all();
        DB::transaction(function () use ($user, $roles, $system) {
            $user->accessRoles()->sync($roles->modelKeys());
            $changed = (bool) $user->is_system_admin !== $system;
            $user->update(['is_system_admin' => $system]);
            if ($changed) $this->revokeManagerLogin($user);
        });
        ActivityLog::record($request, 'team.roles_updated', $user, 'Updated team access roles.', [
            'old_values' => ['role_ids' => $previous], 'new_values' => ['role_ids' => $roles->modelKeys()],
        ]);
        return response()->json(['message' => 'Đã cập nhật vai trò.', 'data' => $user->load('accessRoles:id,name,audience')]);
    }

    public function updatePermissions(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()->is_system_admin, 403);
        abort_unless($user->role === 'admin' && $request->user()->canManageCampusMember($user), 404);
        abort_if($user->isProtectedSystemAccount(), 403);
        $data = $request->validate([
            'is_system_admin' => ['required', 'boolean'],
            'can_manage_campuses' => ['required', 'boolean'],
            'can_manage_locations' => ['required', 'boolean'],
            'can_manage_manager_accounts' => ['required', 'boolean'],
        ]);
        if ($user->is($request->user()) && ! $data['is_system_admin']) {
            abort(422, 'Không thể tự gỡ quyền quản trị hệ thống.');
        }
        $previous = $user->only(array_keys($data));
        DB::transaction(function () use ($user, $data): void {
            $changed = (bool) $data['is_system_admin'] !== (bool) $user->is_system_admin;
            $user->update($data);
            $systemRoles = \App\Models\AccessRole::whereHas('permissions', fn ($q) => $q->where('slug', 'access.manage'))->pluck('id');
            if ($data['is_system_admin']) $user->accessRoles()->syncWithoutDetaching($systemRoles);
            else $user->accessRoles()->detach($systemRoles);
            if ($changed) $this->revokeManagerLogin($user);
        });
        ActivityLog::record($request, 'manager.permissions_updated', $user, 'Updated manager permissions.', [
            'old_values' => $previous, 'new_values' => $data,
        ]);
        return response()->json(['message' => 'Đã cập nhật quyền quản lý.', 'data' => $user->only('id', 'name', ...array_keys($data))]);
    }

    public function updateStatus(Request $request, User $user): JsonResponse
    {
        if (in_array($user->role, ['admin', 'staff'], true)) {
            abort_unless($request->user()->canManageCampusMember($user), 404);
        }
        if ($user->role === 'staff') abort_unless($request->user()->canAccessPermission('staff.status'), 403);
        if (! in_array($user->role, ['admin', 'staff'], true)) abort_unless($request->user()->canAccessPermission('user.status'), 403);
        if ($user->role === 'admin') {
            abort_unless($request->user()->canAccessPermission('manager.status'), 403);
            abort_if($user->is_system_admin && ! $request->user()->is_system_admin, 403);
            abort_if($user->isProtectedSystemAccount(), 403, 'Không thể khóa tài khoản quản trị hệ thống.');
        }
        abort_if($user->role === 'super_admin', 403, 'Tai khoan quan ly toi cao khong the bi khoa.');
        abort_if($user->is($request->user()), 422, 'Khong the tu khoa tai khoan dang dang nhap.');

        $data = $request->validate(['is_deleted' => ['required', 'boolean']]);
        abort_if($user->role === 'staff' && (bool) $data['is_deleted'] &&
            $user->assignedTickets()->whereNotIn('status', ['closed', 'rejected'])->exists(), 422,
            'Nhân viên còn phiếu mở. Hãy chuyển phiếu trước khi khóa tài khoản.');
        $wasLocked = (bool) $user->is_deleted;
        $user->update(['is_deleted' => (bool) $data['is_deleted']]);

        if (!$wasLocked && $user->is_deleted) {
            $user->forceFill(['remember_token' => Str::random(60)])->save();
            $user->tokens()->delete();
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
        }

        return response()->json([
            'message' => $user->is_deleted ? 'Da khoa tai khoan.' : 'Da mo khoa tai khoan.',
            'data' => $user->only('id', 'name', 'email', 'role', 'is_deleted'),
        ]);
    }

    private function revokeManagerLogin(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();
        $user->tokens()->delete();
        if (Schema::hasTable('sessions')) DB::table('sessions')->where('user_id', $user->id)->delete();
    }

    public function destroyManager(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->canAccessPermission('manager.delete'), 403);
        DB::transaction(function () use ($request, $actor, $user): void {
            $target = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($target->role === 'admin', 404);
            abort_if($target->isProtectedSystemAccount() || $target->is($actor), 403, 'Không thể xóa tài khoản ID 1 hoặc tài khoản đang đăng nhập.');
            abort_unless($actor->canManageCampusMember($target), 404);
            abort_unless($actor->canDeleteManager($target), 403);
            $target->update(['is_deleted' => true]);
            $this->revokeManagerLogin($target);
            $target->delete();
            ActivityLog::record($request, 'manager.deleted', $target, 'Đã xóa tài khoản quản lý; giữ lịch sử phiếu.');
        });

        return response()->json(['message' => 'Đã xóa tài khoản quản lý và thu hồi đăng nhập. Lịch sử phiếu vẫn được giữ.']);
    }
}
