<?php

namespace App\Contracts;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Http\UploadedFile;

interface ChatAssistant
{
    public function reply(
        User $user,
        Conversation $conversation,
        string $message,
        array $history = [],
        ?UploadedFile $image = null,
    ): array;
}
