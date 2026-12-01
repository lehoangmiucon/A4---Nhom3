<?php

namespace App\Http\Controllers;

use App\Services\ImageStorage;
use App\Support\PasswordPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function profile(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->load('categories:id,name,color', 'accessRoles:id,name'), 'management_permissions' => $request->user()->managementPermissionSlugs()]);
    }

    public function updateProfile(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'avatar' => ['nullable', 'image', 'max:5120'],
        ]);

        $user = $request->user();
        if (array_key_exists('name', $data)) {
            $user->name = trim($data['name']);
        }
        $oldAvatarPath = $user->avatar_path;
        if ($request->hasFile('avatar')) {
            $user->avatar_path = ImageStorage::avatar($request->file('avatar'), $user);
        }
        $user->save();
        if ($oldAvatarPath && $oldAvatarPath !== $user->avatar_path) {
            Storage::disk('public')->delete($oldAvatarPath);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'message' => 'Đã cập nhật thông tin cá nhân.',
                'data' => $user->fresh()->load('categories:id,name,color'),
            ]);
        }

        return back()->with('status', 'Đã cập nhật thông tin cá nhân.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Mật khẩu hiện tại không chính xác.',
            ]);
        }

        PasswordPolicy::ensureDifferent($data['password'], $user->password);
        $user->password = $data['password'];
        $user->save();
        $user->tokens()->delete();
        if (config('session.driver') === 'database' && Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        }

        return back()->with('status', 'Đã đổi mật khẩu. Các phiên đăng nhập ứng dụng khác đã bị đăng xuất.');
    }
}
