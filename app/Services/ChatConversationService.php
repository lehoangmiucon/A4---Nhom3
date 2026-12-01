<?php

namespace App\Services;

use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ChatConversationService
{
    /** Keep one support thread per student, regardless of how many tickets they create. */
    public function supportForStudent(User $student, array $additionalParticipants = []): Conversation
    {
        return DB::transaction(function () use ($student, $additionalParticipants): Conversation {
            User::query()->whereKey($student->id)->lockForUpdate()->first();

            $supportConversations = Conversation::query()
                ->where('type', 'support')
                ->whereNull('ticket_id')
                ->where('created_by_id', $student->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $conversation = $supportConversations->first();
            $isNew = ! $conversation;

            if ($isNew) {
                $conversation = Conversation::create([
                    'type' => 'support',
                    'created_by_id' => $student->id,
                ]);
            }

            $managerIds = User::query()
                ->where('role', 'admin')
                ->where('is_deleted', false)
                ->pluck('id')
                ->all();
            $participants = array_values(array_unique([
                (int) $student->id,
                ...array_map('intval', $managerIds),
                ...array_map('intval', $additionalParticipants),
            ]));
            $conversation->participants()->syncWithoutDetaching($participants);

            foreach ($supportConversations->skip(1) as $duplicate) {
                $this->mergeConversationInto($duplicate, $conversation);
            }
            $directConversations = Conversation::query()
                ->where('type', 'direct')
                ->whereNull('ticket_id')
                ->whereHas('participants', fn ($query) => $query->whereKey($student->id))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            foreach ($directConversations as $duplicate) {
                $this->mergeConversationInto($duplicate, $conversation);
            }

            if ($isNew) {
                ChatMessage::create([
                    'conversation_id' => $conversation->id,
                    'sender_type' => 'system',
                    'body' => 'Bạn đang trao đổi với bộ phận quản lý và nhân viên hỗ trợ.',
                    'metadata' => ['event' => 'support_started'],
                ]);
            }

            if ($isNew || $supportConversations->count() > 1 || $directConversations->isNotEmpty()) {
                $conversation->touch();
            }
            return $conversation->fresh();
        });
    }

    public function directBetween(User $first, User $second): Conversation
    {
        return DB::transaction(function () use ($first, $second): Conversation {
            $lockId = min((int) $first->id, (int) $second->id);
            User::query()->whereKey($lockId)->lockForUpdate()->first();

            $matches = Conversation::query()
                ->where('type', 'direct')
                ->whereNull('ticket_id')
                ->whereHas('participants', fn ($query) => $query->whereKey($first->id))
                ->whereHas('participants', fn ($query) => $query->whereKey($second->id))
                ->withCount('participants')
                ->having('participants_count', 2)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $conversation = $matches->first();

            if (! $conversation) {
                $conversation = Conversation::create([
                    'type' => 'direct',
                    'created_by_id' => $first->id,
                ]);
                $conversation->participants()->attach([$first->id, $second->id]);
            } else {
                foreach ($matches->skip(1) as $duplicate) {
                    $this->mergeConversationInto($duplicate, $conversation);
                }
            }

            return $conversation->fresh();
        });
    }

    private function mergeConversationInto(Conversation $source, Conversation $target): void
    {
        if ((int) $source->id === (int) $target->id) {
            return;
        }

        foreach (DB::table('conversation_user')->where('conversation_id', $source->id)->get() as $membership) {
            $existing = DB::table('conversation_user')
                ->where('conversation_id', $target->id)
                ->where('user_id', $membership->user_id)
                ->first();
            if (! $existing) {
                DB::table('conversation_user')->insert([
                    'conversation_id' => $target->id,
                    'user_id' => $membership->user_id,
                    'last_read_at' => $membership->last_read_at,
                    'created_at' => $membership->created_at,
                    'updated_at' => now(),
                ]);
                continue;
            }

            $readAt = ! $existing->last_read_at || ! $membership->last_read_at
                ? null
                : min($existing->last_read_at, $membership->last_read_at);
            DB::table('conversation_user')
                ->where('conversation_id', $target->id)
                ->where('user_id', $membership->user_id)
                ->update(['last_read_at' => $readAt, 'updated_at' => now()]);
        }

        DB::table('chat_messages')
            ->where('conversation_id', $source->id)
            ->update(['conversation_id' => $target->id]);
        DB::table('conversation_user')->where('conversation_id', $source->id)->delete();
        DB::table('conversations')->where('id', $source->id)->delete();
    }

    public function notifyTicketCreated(Ticket $ticket): void
    {
        $student = User::query()->find($ticket->reporter_id);
        if (! $student) {
            return;
        }

        $conversation = $this->supportForStudent($student);
        ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'system',
            'body' => "Phiếu mới {$ticket->ticket_number}: {$ticket->title}. Quản lý vui lòng tiếp nhận và phân công nhân viên.",
            'metadata' => [
                'event' => 'ticket_created',
                'ticket_id' => $ticket->id,
                'ticket_number' => $ticket->ticket_number,
                'ticket_title' => $ticket->title,
            ],
        ]);
        $conversation->touch();
    }

    public function syncTicketAssignment(
        Ticket $ticket,
        User $manager,
        User $staff,
        bool $assignmentChanged = true,
    ): Conversation {
        $student = User::query()->findOrFail($ticket->reporter_id);
        $conversation = $this->supportForStudent($student, [$manager->id, $staff->id]);

        if ($assignmentChanged) {
            ChatMessage::create([
                'conversation_id' => $conversation->id,
                'sender_type' => 'system',
                'body' => "Phiếu {$ticket->ticket_number} đã được phân công cho {$staff->name}.",
                'metadata' => [
                    'event' => 'ticket_assigned',
                    'ticket_id' => $ticket->id,
                    'ticket_number' => $ticket->ticket_number,
                    'ticket_title' => $ticket->title,
                    'staff_id' => $staff->id,
                    'staff_name' => $staff->name,
                ],
            ]);
            $conversation->touch();
        }

        return $conversation;
    }

    public function syncAutomaticTicketAssignment(Ticket $ticket, User $staff, int $reviewMinutes): void
    {
        $student = User::query()->find($ticket->reporter_id);
        if (! $student) return;

        $conversation = $this->supportForStudent($student, [$staff->id]);
        ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'system',
            'body' => "Phiếu khẩn cấp {$ticket->ticket_number} đã được hệ thống rà soát và phân công cho {$staff->name} sau {$reviewMinutes} phút chưa được tiếp nhận.",
            'metadata' => [
                'event' => 'ticket_auto_assigned',
                'ticket_id' => $ticket->id,
                'ticket_number' => $ticket->ticket_number,
                'ticket_title' => $ticket->title,
                'staff_id' => $staff->id,
                'staff_name' => $staff->name,
            ],
        ]);
        $conversation->touch();
    }
}
