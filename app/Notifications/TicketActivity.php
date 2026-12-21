<?php

namespace App\Notifications;

use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TicketActivity extends Notification
{
    use Queueable;

    public function __construct(private readonly array $payload) {}

    public function via(object $notifiable): array
    {
        return ['database', FcmChannel::class];
    }
    public function toArray(object $notifiable): array
    {
        return ['type' => 'ticket', ...$this->payload];
    }

    public static function displayPayload(array $data): array
    {
        if (($data['type'] ?? null) !== 'ticket' || ($data['status'] ?? null) !== 'new') {
            return $data;
        }

        // Older report notices added a prefix even when it was already part of the campus name.
        if (is_string($data['notification_title'] ?? null)) {
            $data['notification_title'] = preg_replace('/^Cơ sở\s+(?=Cơ sở(?:\s|$))/iu', '', $data['notification_title']);
        }
        if (is_string($data['message'] ?? null)) {
            $data['message'] = preg_replace('/^((?:Báo cáo mới|Báo cáo ưu tiên cao) tại)\s+cơ sở\s+(?=cơ sở(?:\s|$))/iu', '$1 ', $data['message']);
        }

        return $data;
    }
}
