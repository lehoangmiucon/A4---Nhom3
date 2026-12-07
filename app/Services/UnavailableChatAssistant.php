<?php

namespace App\Services;

use App\Contracts\ChatAssistant;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Http\UploadedFile;

class UnavailableChatAssistant implements ChatAssistant
{
    public function reply(User $user, Conversation $conversation, string $message, array $history = [], ?UploadedFile $image = null): array
    {
        return [
            'body' => 'Trợ lý AI chưa được cấu hình. Tin nhắn của bạn đã được lưu; bạn có thể nhắn bộ phận hỗ trợ hoặc tạo phiếu sự cố.',
            'metadata' => in_array($user->role, ['student', 'teacher', 'staff'], true) ? ['ticket_draft' => [
                'title' => 'Yêu cầu hỗ trợ từ Trợ lý Helpdesk',
                'description' => trim($message) !== '' ? mb_substr(trim($message), 0, 5000) : 'Người dùng gửi ảnh cần nhân viên Helpdesk kiểm tra.',
                'category_id' => null,
                'room_code' => null,
            ]] : [],
        ];
    }
}
