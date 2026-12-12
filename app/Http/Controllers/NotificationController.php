<?php

namespace App\Http\Controllers;

use App\Notifications\TicketActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $page = $request->user()->activityNotifications()->latest()->paginate(20);
        $page->getCollection()->transform(function ($notification): array {
            $data = TicketActivity::displayPayload($notification->data);

            return [
                'id' => $notification->id,
                'ticket_id' => $data['ticket_id'] ?? null,
                'title' => $data['notification_title'] ?? $data['title'] ?? 'Cập nhật Helpdesk',
                'body' => $data['message'] ?? '',
                'status' => $data['status'] ?? null,
                'payload' => $data,
                'created_at' => $notification->created_at,
                'read_at' => $notification->read_at,
            ];
        });
        return response()->json(array_merge($page->toArray(), [
            'unread_count' => $request->user()->unreadActivityNotifications()->count(),
        ]));
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $notification = $request->user()->activityNotifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();
        return response()->json(['message' => 'Đã đánh dấu thông báo đã đọc.']);
    }

    public function readTicket(Request $request, int $ticketId): JsonResponse
    {
        $updated = $request->user()->activityNotifications()
            ->where('data->ticket_id', $ticketId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'message' => 'Đã đánh dấu các cập nhật của phiếu là đã đọc.',
            'updated' => $updated,
        ]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $updated = $request->user()->unreadActivityNotifications()->update(['read_at' => now()]);

        return response()->json([
            'message' => 'Đã đánh dấu tất cả thông báo là đã đọc.',
            'updated' => $updated,
        ]);
    }
}
