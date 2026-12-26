<?php

use App\Http\Controllers\SupportConversationController;
use App\Http\Controllers\SupportSessionController;

use App\Http\Controllers\NotificationController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\UiController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\ApiDashboardController;
use App\Http\Controllers\ApiDirectoryController;
use App\Http\Controllers\ApiScheduleController;
use App\Http\Controllers\MaintenanceVisitController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\VoiceController;
use App\Http\Controllers\PushDeviceController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\CampusController;
use App\Http\Controllers\AccessRoleController;
use Illuminate\Support\Facades\Route;

// Sanctum accepts stateful website sessions and Bearer tokens from mobile clients.
Route::post('/auth/login', [AuthController::class, 'tokenLogin'])->middleware('throttle:10,1');
Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/auth/email/verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1');
Route::post('/auth/email/resend-otp', [AuthController::class, 'resendOtp'])->middleware('throttle:3,1');
Route::post('/auth/logout', [AuthController::class, 'tokenLogout'])->middleware('auth:sanctum');
Route::post('/auth/password/forgot', [AuthController::class, 'sendPasswordResetOtp'])->middleware('throttle:5,1');
Route::post('/auth/password/reset', [AuthController::class, 'resetPasswordWithOtp'])->middleware('throttle:10,1');
Route::get('/rooms', [TicketController::class, 'rooms']);
Route::get('/rooms/{code}', [TicketController::class, 'room']);
Route::get('/categories', [CategoryController::class, 'options']);
Route::post('/tickets', [TicketController::class, 'store'])->middleware(['auth:sanctum', 'account.active']);

Route::middleware(['auth:sanctum', 'account.active'])->group(function () {
    Route::middleware('role:admin,staff,teacher,student')->prefix('knowledge')->name('api.knowledge.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ApiKnowledgeController::class, 'index'])->name('index');
        Route::get('/draft', [\App\Http\Controllers\ApiKnowledgeController::class, 'draft'])->name('draft');
        Route::post('/attempts', [\App\Http\Controllers\KnowledgeController::class, 'start'])->middleware('throttle:30,1,kb-start')->name('start');
        Route::post('/attempts/{id}', [\App\Http\Controllers\KnowledgeController::class, 'result'])->whereNumber('id')->name('result');
    });
    // Existing clients use the versioned support-session workflow. The Chat/Voice
    // widget keeps its own conversation IDs and never posts to these routes.
    Route::middleware('role:student,teacher')->group(function () {
        Route::post('/support-conversations', [SupportConversationController::class, 'store'])
            ->middleware('throttle:30,1,support-write');
        Route::prefix('support-sessions')->group(function () {
            Route::get('/', [SupportSessionController::class, 'index']);
            Route::post('/', [SupportSessionController::class, 'store'])->middleware('throttle:30,1,support-write');
            Route::prefix('{supportSession}')->whereNumber('supportSession')->group(function () {
                Route::get('/', [SupportSessionController::class, 'show']);
                Route::delete('/', [SupportSessionController::class, 'destroy'])->withTrashed();
                Route::get('/messages', [SupportSessionController::class, 'messages']);
                Route::get('/conversation', [SupportConversationController::class, 'show']);
                Route::get('/commands/{command}', [SupportConversationController::class, 'command'])->whereUuid('command');
                Route::post('/messages', [SupportConversationController::class, 'message'])->middleware('throttle:30,1,support-write');
                Route::post('/escalations', [SupportConversationController::class, 'escalate'])->middleware('throttle:30,1,support-write');
            });
        });
    });
    Route::get('/tickets/{ticket}/attachments/{attachment}', [\App\Http\Controllers\RepairEvidenceController::class, 'show'])
        ->whereNumber(['ticket', 'attachment'])->name('tickets.repair-evidence');
    Route::post('/push/devices', [PushDeviceController::class, 'store'])->middleware('throttle:20,1');
    Route::delete('/push/devices', [PushDeviceController::class, 'destroy'])->middleware('throttle:20,1');
    Route::get('/chat/conversations', [ChatController::class, 'index']);
    Route::delete('/chat/conversations/{conversation}', [ChatController::class, 'destroy'])->whereNumber('conversation')->middleware('throttle:30,1');
    Route::post('/chat/support', [ChatController::class, 'startSupport'])->middleware('throttle:30,1');
    Route::get('/chat/contacts', [ChatController::class, 'contacts'])->middleware('throttle:60,1');
    Route::post('/chat/conversations', [ChatController::class, 'startDirect'])->middleware('throttle:30,1');
    Route::get('/chat/assistant/draft', [ChatController::class, 'draft']);
    Route::get('/chat/assistant', [ChatController::class, 'history']);
    Route::post('/chat/conversations/{conversation}/close', [ChatController::class, 'close'])->whereNumber('conversation');
    Route::post('/chat/conversations/{conversation}/voice/{session}/end', [VoiceController::class, 'end'])
        ->whereNumber('conversation')->whereUuid('session');
    Route::post('/chat/assistant', [ChatController::class, 'startAssistant'])->middleware('throttle:30,1');
    Route::post('/chat/conversations/{conversation}/voice', [VoiceController::class, 'start'])
        ->whereNumber('conversation')->middleware('throttle:5,1,voice-start');
    Route::post('/chat/conversations/{conversation}/voice/{session}/rooms', [VoiceController::class, 'rooms'])
        ->whereNumber('conversation')->whereUuid('session')->middleware('throttle:30,1,voice-rooms');
    Route::post('/chat/conversations/{conversation}/voice/{session}/turns', [VoiceController::class, 'store'])
        ->whereNumber('conversation')->whereUuid('session')->middleware('throttle:90,1,voice-turn');
    Route::get('/chat/conversations/{conversation}/messages', [ChatController::class, 'messages'])->whereNumber('conversation');
    Route::get('/chat/messages/{message}/image', [ChatController::class, 'messageImage'])->whereNumber('message');
    Route::post('/chat/conversations/{conversation}/messages', [ChatController::class, 'sendMessage'])->whereNumber('conversation')->middleware('throttle:30,1');

    Route::get('/me', [AccountController::class, 'profile']);
    Route::get('/account/profile', [AccountController::class, 'profile']);
    Route::patch('/account/profile', [AccountController::class, 'updateProfile']);
    Route::post('/account/profile', [AccountController::class, 'updateProfile']);
    Route::get('/campuses', [CampusController::class, 'options']);
    Route::get('/buildings', [ApiDirectoryController::class, 'buildingOptions']);
    Route::post('/account/password', [AuthController::class, 'changePassword'])->middleware('throttle:account-password');
    Route::get('/tickets', [TicketController::class, 'index']);
    Route::patch('/tickets/{ticket}', [TicketController::class, 'updateReport']);
    Route::post('/tickets/{ticket}', [TicketController::class, 'updateReport']);
    Route::get('/tickets/{ticket}/logs', [TicketController::class, 'logs']);
    Route::get('/tickets/{ticket}', [TicketController::class, 'show']);
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::patch('/notifications/read-all', [NotificationController::class, 'readAll']);
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'read']);
    Route::patch('/notifications/tickets/{ticketId}/read', [NotificationController::class, 'readTicket']);

    Route::prefix('admin')->middleware('role:admin')->group(function () {
        Route::get('/activity-logs', [ActivityLogController::class, 'index'])->middleware('access:activity.view');
        Route::get('/dashboard', [ApiDashboardController::class, 'admin'])->middleware('access:dashboard.view');
        Route::get('/schedule-delay-alerts', [ApiScheduleController::class, 'alerts']);
        Route::get('/schedules', [ApiScheduleController::class, 'index'])->middleware('access:schedule.view');
        Route::get('/schedules/{schedule}', [ApiScheduleController::class, 'show'])->whereNumber('schedule')->middleware('access:schedule.view');
        Route::get('/team', [ApiDirectoryController::class, 'team'])->middleware('access:team.view');
        Route::get('/team/summary', [ApiDirectoryController::class, 'teamSummary'])->middleware('access:team.view');
        Route::get('/users/summary', [ApiDirectoryController::class, 'userSummary'])->middleware('access:user.view');
        Route::get('/team/{user}', [ApiDirectoryController::class, 'teamMember'])->whereNumber('user')->middleware('access:team.view');
        Route::get('/team/{user}/tickets', [ApiDirectoryController::class, 'assignedTickets'])->middleware('access:team.view');
        Route::get('/users/{user}', [ApiDirectoryController::class, 'user'])->whereNumber('user')->middleware('access:user.view');
        Route::get('/users/{user}/tickets', [ApiDirectoryController::class, 'reportedTickets'])->middleware('access:user.view');
        Route::get('/locations/summary', [ApiDirectoryController::class, 'locationsSummary'])->middleware('access:location.view');
        Route::get('/buildings/{building}', [ApiDirectoryController::class, 'building'])->middleware('access:location.view');
        Route::get('/rooms/{room}', [ApiDirectoryController::class, 'room'])->middleware('access:location.view');
        Route::get('/reports/summary', [UiController::class, 'reportSummary'])->middleware('access:report.view');
        Route::get('/team/filter', [UserController::class, 'filterTeam'])->middleware('access:team.view');
        Route::get('/schedules/filter', [TicketController::class, 'filterSchedules'])->middleware('access:schedule.view');
        Route::get('/users', [UserController::class, 'index'])->middleware('access:user.view');
        Route::post('/team', [UserController::class, 'createTeamAccount']);
        Route::put('/team/{user}', [UserController::class, 'updateTeamAccount']);
        Route::delete('/team/{user}', [UserController::class, 'destroyManager'])->whereNumber('user')->middleware('throttle:10,1');
        Route::post('/staff', [UserController::class, 'createStaff']);
        Route::put('/staff/{user}', [UserController::class, 'updateStaff']);
        Route::get('/staff', [UserController::class, 'staff'])->middleware('access:team.view');
        Route::get('/categories', [CategoryController::class, 'index'])->middleware('access:category.view');
        Route::post('/categories', [CategoryController::class, 'store'])->middleware('access:category.add');
        Route::put('/categories/{category}', [CategoryController::class, 'update'])->middleware('access:category.edit');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->middleware('access:category.delete');
        Route::patch('/users/{user}/role', [UserController::class, 'updateRole']);
        Route::patch('/users/{user}/status', [UserController::class, 'updateStatus']);
        Route::patch('/team/{user}/permissions', [UserController::class, 'updatePermissions']);
        Route::patch('/team/{user}/access-roles', [UserController::class, 'updateAccessRoles']);
        Route::get('/access-roles', [AccessRoleController::class, 'indexJson']);
        Route::get('/campuses', [CampusController::class, 'index'])->middleware('access:campus.view');
        Route::post('/campuses', [CampusController::class, 'store']);
        Route::put('/campuses/{campus}', [CampusController::class, 'update']);
        Route::patch('/campuses/{campus}', [CampusController::class, 'update']);
        Route::delete('/campuses/{campus}', [CampusController::class, 'destroy']);
        Route::get('/buildings', [LocationController::class, 'buildings'])->middleware('access:location.view');
        Route::post('/buildings', [LocationController::class, 'createBuilding']);
        Route::put('/buildings/{building}', [LocationController::class, 'updateBuilding']);
        Route::patch('/buildings/{building}', [LocationController::class, 'updateBuilding']);
        Route::delete('/buildings/{building}', [LocationController::class, 'deleteBuilding']);
        Route::post('/buildings/{building}/rooms', [LocationController::class, 'createRoom']);
        Route::put('/rooms/{room}', [LocationController::class, 'updateRoom']);
        Route::patch('/rooms/{room}', [LocationController::class, 'updateRoom']);
        Route::delete('/rooms/{room}', [LocationController::class, 'deleteRoom']);
        Route::get('/tickets/filter', [TicketController::class, 'filterIncidents'])->middleware('access:ticket.view');
        Route::get('/tickets', [TicketController::class, 'index'])->middleware('access:ticket.view');
        Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->middleware('access:ticket.view');
        Route::get('/schedule-availability', [ApiScheduleController::class, 'availability'])->middleware('access:ticket.assign');
        Route::get('/maintenance/options', [MaintenanceVisitController::class, 'options'])->middleware('access:maintenance.create');
        Route::get('/maintenance', [MaintenanceVisitController::class, 'index'])->middleware('access:maintenance.view');
        Route::post('/maintenance', [MaintenanceVisitController::class, 'store'])->middleware('access:maintenance.create');
        Route::post('/maintenance/{visit}/cancel', [MaintenanceVisitController::class, 'cancel'])->middleware('access:maintenance.cancel');
        Route::patch('/maintenance/{visit}/status', [MaintenanceVisitController::class, 'updateStatus'])->middleware('access:maintenance.update');
        Route::post('/tickets/{ticket}/assign', [TicketController::class, 'assign'])->middleware('access:ticket.assign');
        Route::post('/schedules/{schedule}/cancel', [TicketController::class, 'cancelSchedule'])->middleware('access:schedule.cancel');
        Route::post('/tickets/{ticket}/close', [TicketController::class, 'close'])->middleware('access:ticket.close');
        Route::post('/tickets/{ticket}/reject', [TicketController::class, 'reject'])->middleware('access:ticket.reject');
        Route::post('/tickets/{ticket}/reopen', [TicketController::class, 'reopen'])->middleware('access:ticket.reopen');
    });

    Route::prefix('staff')->middleware('role:admin,staff')->group(function () {
        Route::get('/dashboard', [ApiDashboardController::class, 'staff'])->middleware('access:work.dashboard.view');
        Route::get('/tickets/filter', [TicketController::class, 'filterStaffTickets'])->middleware('access:work.ticket.view');
        Route::get('/tickets', [TicketController::class, 'index'])->middleware('access:work.ticket.view');
        Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->middleware('access:work.ticket.view');
        Route::get('/schedules', [ApiScheduleController::class, 'index'])->middleware('access:work.schedule.view');
        Route::get('/schedules/{schedule}', [ApiScheduleController::class, 'show'])->middleware('access:work.schedule.view');
        Route::get('/maintenance', [MaintenanceVisitController::class, 'index'])->middleware('access:work.schedule.view');
        Route::patch('/maintenance/{visit}/status', [MaintenanceVisitController::class, 'updateStatus'])->middleware('access:work.schedule.acknowledge');
        Route::post('/maintenance/{visit}/status', [MaintenanceVisitController::class, 'updateStatus'])->middleware('access:work.schedule.acknowledge');
        Route::post('/schedules/{schedule}/acknowledge', [TicketController::class, 'acknowledgeSchedule'])->middleware('access:work.schedule.acknowledge');
        Route::patch('/tickets/{ticket}/status', [TicketController::class, 'staffUpdate']);
        Route::post('/tickets/{ticket}/status', [TicketController::class, 'staffUpdate']);
    });

    Route::prefix('customer')->middleware('role:admin,staff,student,teacher')->group(function () {
        Route::get('/dashboard', [ApiDashboardController::class, 'customer']);
        Route::get('/tickets', [TicketController::class, 'reportedByMe']);
    });
});
