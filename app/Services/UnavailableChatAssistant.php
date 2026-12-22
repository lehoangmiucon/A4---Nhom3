<?php

namespace App\Services;

use App\Contracts\ChatAssistant;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Http\UploadedFile;

class UnavailableChatAssistant implements ChatAssistant
{
    public function reply(User $user, Conversation $conversation, string $message, array $context = [], ?UploadedFile $image = null): array
    {
        return AssistantReply::unavailable($user, 'Trợ lý tạm thời chưa sẵn sàng.');
    }
}
