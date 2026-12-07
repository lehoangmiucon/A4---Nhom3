<?php

namespace App\Notifications\Channels;

use App\Services\FcmPush;
use Illuminate\Notifications\Notification;

class FcmChannel
{
    public function __construct(private FcmPush $push) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $data = $notification->toArray($notifiable);
        $notificationTitle = $data['notification_title'] ?? (($data['status'] ?? null) === 'new'
            ? 'CÃ³ phiáº¿u sá»± cá»‘ má»›i'
            : 'Cáº­p nháº­t phiáº¿u sá»± cá»‘');
        $this->push->sendToUser(
            $notifiable->id,
            $notificationTitle,
            (string) ($data['message'] ?? 'Bạn có cập nhật mới về phiếu hỗ trợ.'),
            ['type' => (string) ($data['type'] ?? 'ticket'), 'maintenance_visit_id' => (string) ($data['maintenance_visit_id'] ?? ''), 'maintenance_date' => (string) ($data['maintenance_date'] ?? ''), 'ticket_id' => (string) ($data['ticket_id'] ?? ''), 'campus_id' => (string) ($data['campus_id'] ?? ''), 'campus_name' => (string) ($data['campus_name'] ?? '')],
        );
    }
}
