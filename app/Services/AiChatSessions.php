<?php

namespace App\Services;

use App\Models\Conversation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AiChatSessions
{
    // Call inside the transaction that records the turn or creates the ticket.
    public static function lockActive(int $id, int $owner): Conversation
    {
        $chat = Conversation::assistantOf($owner)->lockForUpdate()->findOrFail($id);
        abort_unless($chat->status === 'ACTIVE', 409, 'Phiên đã đóng. Vui lòng mở lịch sử.');
        return $chat;
    }

    public static function record(Conversation $chat, string $body, bool $voice = false): void
    {
        if (! $chat->title && trim($body) !== '') {
            $chat->title = Str::limit(Str::squish($body), 68);
        }
        if ($voice) {
            $chat->channel = 'voice';
        }
        $chat->last_activity_at = now();
        $chat->save();
    }

    public static function close(Conversation $chat, string $status, ?int $ticket = null): void
    {
        $chat->forceFill(['status' => $status, 'closed_at' => now(), 'ticket_id' => $ticket])->save();
        DB::table('voice_sessions')->where('conversation_id', $chat->id)
            ->where('expires_at', '>', now())->update(['expires_at' => now()]);
    }

    public static function expire(): void
    {
        $cutoff = now()->subMinutes(config('ai_chat.timeout'));
        $due = Conversation::where('type', 'assistant')->where('status', 'ACTIVE')
            ->where('last_activity_at', '<=', $cutoff);
        $due->chunkById(100, function ($rows) use ($due) {
            foreach ($rows as $row) {
                DB::transaction(function () use ($row, $due) {
                    $chat = (clone $due)->lockForUpdate()->find($row->id);
                    if ($chat && ! DB::table('voice_sessions')->where('conversation_id', $chat->id)
                        ->where('expires_at', '>', now())->exists()) {
                        self::close($chat, 'EXPIRED');
                    }
                });
            }
        });
    }

    public static function purge(): void
    {
        Conversation::where('type', 'assistant')->where('status', '!=', 'ACTIVE')
            ->where('closed_at', '<=', now()->subDays(config('ai_chat.retention')))
            ->eachById(fn ($chat) => self::remove($chat->id));
    }

    public static function remove(int $id, ?int $owner = null): void
    {
        DB::transaction(function () use ($id, $owner) {
            $query = Conversation::where('type', 'assistant');
            if ($owner !== null) {
                $query->assistantOf($owner);
            }
            $chat = $query->lockForUpdate()->find($id);
            if (! $chat) {
                abort_if($owner !== null, 404);
                return;
            }
            abort_if($owner === null && $chat->status === 'ACTIVE', 409);
            $disk = Storage::disk('local');
            $folder = 'chat/'.$chat->id;
            if ($disk->directoryExists($folder) && ! $disk->deleteDirectory($folder)) {
                throw new \RuntimeException('Không thể xóa ảnh của phiên.');
            }
            $chat->delete();
        });
    }
}
