<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\UiController;
use App\Http\Controllers\KnowledgeController;
use App\Models\Room;
use App\Models\Category;
use App\Models\Campus;
use Illuminate\Validation\Rule;

Route::withoutMiddleware([
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
])->group(function () {
    Route::get('/api', [\App\Http\Controllers\ApiDocumentationController::class, 'index'])->name('api.docs');
});

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/email/verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1');
Route::post('/email/resend-otp', [AuthController::class, 'resendOtp'])->middleware('throttle:3,1');
Route::post('/password/forgot', [AuthController::class, 'sendPasswordResetOtp'])->middleware('throttle:5,1');
Route::post('/password/reset', [AuthController::class, 'resetPasswordWithOtp'])->middleware('throttle:10,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::get('/login', fn () => redirect(url('/auth/login')))->name('login');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth');
Route::post('/customer/portal/chat', \App\Http\Controllers\HelpdeskChatController::class)
    ->middleware(['auth', 'account.active', 'role:student,teacher', 'throttle:10,1,helpdesk-chat'])
    ->name('customer.chat');
Route::post('/mobile/voice-session', [\App\Http\Controllers\MobileVoiceSessionController::class, 'store'])
    ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
    ->middleware(['auth:sanctum', 'account.active', 'throttle:15,1,mobile-voice-session'])
    ->name('mobile.voice-session');

Route::middleware(['auth', 'account.active'])->group(function () {
    Route::prefix('knowledge')->middleware('role:admin,staff,teacher,student')->group(function () {
        Route::post('devices', [KnowledgeController::class, 'register']);
        Route::post('devices/{id}/retire', [KnowledgeController::class, 'retire'])->whereNumber('id');
        Route::post('guides/{id}', [KnowledgeController::class, 'review'])->whereNumber('id')->middleware('throttle:20,1,kb-review');
        Route::post('guides/{id}/compare', [KnowledgeController::class, 'compare'])->whereNumber('id')->middleware('throttle:8,1,kb-compare');
        Route::post('guides/{id}/details', [KnowledgeController::class, 'details'])->whereNumber('id');
        Route::post('attempts', [KnowledgeController::class, 'start'])->middleware('throttle:30,1,kb-start');
        Route::post('attempts/{id}', [KnowledgeController::class, 'result'])->whereNumber('id');
        Route::post('assist', [KnowledgeController::class, 'assist'])->middleware('throttle:8,1,kb-assist');
    });
    Route::get('/mobile/voice', [\App\Http\Controllers\MobileVoiceSessionController::class, 'show'])
        ->name('mobile.voice');
    Route::get('/messages', function (Request $request) {
        $dashboard = match ($request->user()->role) {
            'admin' => '/admin/index',
            'staff' => '/staff/index',
            default => '/customer/index',
        };
        $conversationId = $request->integer('conversation_id');

        return redirect(url($dashboard).'?'.http_build_query([
            'open_chat' => 1,
            'conversation_id' => $conversationId > 0 ? $conversationId : null,
        ]));
    })->name('messages');
    Route::post('/account/profile', [AccountController::class, 'updateProfile'])->name('account.profile.update');
    Route::post('/account/password', [AccountController::class, 'updatePassword'])
        ->middleware('throttle:account-password')->name('account.password.update');
    Route::post('/admin/campus/select', function (Request $request) {
        abort_unless($request->user()?->role === 'admin', 403);
        $data = $request->validate(['campus_id' => ['nullable', 'integer', 'exists:campuses,id']]);
        abort_if(isset($data['campus_id']) && ! $request->user()->accessibleCampusIds()->contains((int) $data['campus_id']), 403);
        $request->session()->put('admin_campus_id', $data['campus_id'] ?? null);
        $returnTo = $request->input('return_to');
        $basePath = rtrim((string) parse_url(url('/'), PHP_URL_PATH), '/');
        if (is_string($returnTo) && $basePath !== '' && str_starts_with($returnTo, $basePath.'/')) {
            $returnTo = substr($returnTo, strlen($basePath));
        }
        if (! is_string($returnTo) || ! str_starts_with($returnTo, '/') || str_starts_with($returnTo, '//')) {
            $returnTo = '/admin/index';
        }
        return redirect()->to($returnTo);
    })->name('admin.campus.select');
    Route::post('/admin/campuses', function (Request $request) {
        abort_unless($request->user()?->canAccessPermission('campus.add'), 403);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', 'unique:campuses,code'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
        $data['code'] = strtoupper($data['code']);
        $campus = Campus::create($data);
        $campus->users()->syncWithoutDetaching([$request->user()->id]);
        $request->session()->put('admin_campus_id', $campus->id);
        return redirect(url('/admin/pages/campuses'))->with('campus_created', 'Đã tạo cơ sở mới.');
    })->name('admin.campuses.store');
    Route::put('/admin/campuses/{campus}', function (Request $request, Campus $campus) {
        abort_unless($request->user()?->canAccessPermission('campus.edit'), 403);
        abort_unless($request->user()->accessibleCampusIds()->contains($campus->id), 403);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', Rule::unique('campuses', 'code')->ignore($campus->id)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
        $data['code'] = strtoupper($data['code']);
        $campus->update($data);
        return redirect(url('/admin/pages/campuses'))->with('campus_updated', 'Đã cập nhật cơ sở.');
    })->name('admin.campuses.update');
    Route::patch('/admin/campuses/{campus}/status', function (Request $request, Campus $campus) {
        abort_unless($request->user()?->canAccessPermission('campus.status'), 403);
        abort_unless($request->user()->accessibleCampusIds()->contains($campus->id), 403);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        if (! $data['is_active'] && $campus->users()->whereIn('role', ['admin', 'staff'])->exists()) {
            return redirect(url('/admin/pages/campuses'))->with('campus_error', 'Hãy chuyển thành viên sang cơ sở khác trước khi tạm dừng cơ sở này.');
        }
        $campus->update(['is_active' => $data['is_active']]);
        return redirect(url('/admin/pages/campuses'))->with('campus_updated', 'Đã cập nhật trạng thái cơ sở.');
    })->name('admin.campuses.status');
    Route::delete('/admin/campuses/{campus}', [\App\Http\Controllers\CampusController::class, 'destroy']);
    Route::post('/admin/access-roles', [\App\Http\Controllers\AccessRoleController::class, 'store']);
    Route::put('/admin/access-roles/{role}', [\App\Http\Controllers\AccessRoleController::class, 'update']);
    Route::delete('/admin/access-roles/{role}', [\App\Http\Controllers\AccessRoleController::class, 'destroy']);
});

Route::get('/', function (Request $request) {
    if (! Auth::check()) {
        return redirect(url('/auth/login'));
    }
    $target = match ($request->user()->role) {
        'admin' => '/admin/index',
        'staff' => '/staff/index',
        default => '/customer/index',
    };
    return redirect(url($target));
});
Route::get('/index.html', fn () => redirect(url('/auth/login')));
Route::get('/auth/{page}', function (string $page) {
    abort_unless(in_array($page, ['login', 'register', 'verify-otp', 'forgot-password'], true), 404);
    return response()->view("auth.{$page}");
})->where('page', 'login|register|verify-otp|forgot-password');
Route::get('/auth', fn () => redirect(url('/auth/login')));
Route::get('/auth/{page}.html', fn (string $page) => redirect(url('/auth/'.$page), 301))
    ->where('page', 'login|register|verify-otp|forgot-password');
Route::get('/r/{code}', function (Request $request, string $code) {
    $room = Room::with(['building:id,code,name,campus_id', 'building.campus:id,code,name'])->where('qr_code', $code)->first();
    if (! $room) {
        $matches = Room::with(['building:id,code,name,campus_id', 'building.campus:id,code,name'])->where('code', $code)->limit(2)->get();
        abort_if($matches->count() > 1, 409, 'Mã phòng cũ bị trùng. Vui lòng quét lại mã QR mới của phòng.');
        $room = $matches->first();
    }
    abort_if(! $room, 404);
    $portalPath = in_array($request->user()?->role, ['staff', 'student', 'teacher'], true) || !$request->user() ? '/customer/portal' : '/admin/portal';
    $target = $portalPath.'?'.http_build_query([
        'room_code' => $room->qr_code ?: $room->code,
        'room_id' => $room->id,
        'room_name' => $room->name,
        'building_code' => $room->building?->code,
        'building_name' => $room->building?->name,
        'campus_id' => $room->building?->campus_id,
        'campus_code' => $room->building?->campus?->code,
        'campus_name' => $room->building?->campus?->name,
    ]);
    if (!Auth::check()) {
        $request->session()->put('url.intended', url($target));
        return redirect(url('/auth/login'));
    }
    abort_unless(in_array($request->user()->role, ['admin', 'staff', 'student', 'teacher'], true), 403);
    abort_if($request->user()->is_deleted, 403, 'Tai khoan da bi khoa.');
    return redirect(url($target));
});
Route::get('/report/{code}', function (Request $request, string $code) {
    $room = Room::with(['building:id,code,name,campus_id', 'building.campus:id,code,name'])->where('qr_code', $code)->first();
    if (! $room) {
        $matches = Room::with(['building:id,code,name,campus_id', 'building.campus:id,code,name'])->where('code', $code)->limit(2)->get();
        abort_if($matches->count() > 1, 409, 'Mã phòng cũ bị trùng. Vui lòng quét lại mã QR mới của phòng.');
        $room = $matches->first();
    }
    abort_if(! $room, 404);
    $portalPath = in_array($request->user()?->role, ['staff', 'student', 'teacher'], true) || !$request->user() ? '/customer/portal' : '/admin/portal';
    $target = $portalPath.'?'.http_build_query([
        'room_code' => $room->qr_code ?: $room->code,
        'room_id' => $room->id,
        'room_name' => $room->name,
        'building_code' => $room->building?->code,
        'building_name' => $room->building?->name,
        'campus_id' => $room->building?->campus_id,
        'campus_code' => $room->building?->campus?->code,
        'campus_name' => $room->building?->campus?->name,
    ]);
    if (!Auth::check()) {
        $request->session()->put('url.intended', url($target));
        return redirect(url('/auth/login'));
    }
    abort_unless(in_array($request->user()->role, ['admin', 'staff', 'student', 'teacher'], true), 403);
    abort_if($request->user()->is_deleted, 403, 'Tai khoan da bi khoa.');
    return redirect(url($target));
});
Route::get('/admin/{path?}', function (Request $request, ?string $path = null) {
    if (!$path) return redirect(url('/admin/index'), 301);
    $path = trim($path ?? '', '/');
    if (in_array($path, ['portal', 'portal/index.html', 'portal/index'], true)) {
        if (!$request->user()) return redirect(url('/auth/login'));
        abort_if($request->user()->is_deleted, 403, 'Tai khoan da bi khoa.');
        abort_unless(in_array($request->user()->role, ['admin', 'staff', 'student', 'teacher'], true), 403);
        if (in_array($request->user()->role, ['staff', 'student', 'teacher'], true)) return redirect(url('/customer/portal').($request->getQueryString() ? '?'.$request->getQueryString() : ''));
        return redirect(url('/admin/pages/incidents'));
    }
    return app(UiController::class)->page($request, 'admin', $path);
})->where('path', '.*');
Route::get('/staff/{path?}', function (Request $request, ?string $path = null) {
    if (!$path) return redirect(url('/staff/index'), 301);
    return app(UiController::class)->page($request, 'staff', $path);
})->where('path', '.*');
Route::get('/customer/{path?}', function (Request $request, ?string $path = null) {
    if (!$path) return redirect(url('/customer/index'), 301);
    $path = trim($path, '/');
    if (in_array($path, ['portal/index.html', 'portal/index'], true)) {
        return redirect(url('/customer/portal').($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301);
    }
    if ($path === 'portal') {
        if (!$request->user()) {
            $request->session()->put('url.intended', url('/customer/portal').($request->getQueryString() ? '?'.$request->getQueryString() : ''));
            return redirect(url('/auth/login'));
        }
        abort_if($request->user()->is_deleted, 403, 'Tai khoan da bi khoa.');
        if (! in_array($request->user()->role, ['staff', 'student', 'teacher'], true)) {
            return redirect(url($request->user()->role === 'staff' ? '/staff/index' : '/admin/index'));
        }
        return response()->view('customer.portal', [
            'knowledgeDraft' => app(\App\Services\Knowledge\KnowledgeCatalog::class)->draft($request),
            'categories' => Category::orderBy('name')->get(),
            'currentUser' => $request->user(),
            'pagePath' => 'portal',
            'unreadNotificationCount' => $request->user()->unreadActivityNotifications()->count(),
        ]);
    }
    return app(UiController::class)->page($request, 'customer', $path);
})->where('path', '.*');
