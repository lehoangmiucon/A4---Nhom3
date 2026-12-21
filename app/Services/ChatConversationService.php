<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ChatConversationService
{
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
                ->has('participants', '=', 2)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $conversation = $matches->first();

            if ($conversation) {
                foreach ($matches->skip(1) as $duplicate) {
                    $this->mergeConversationInto($duplicate, $conversation);
                }
            } else {
                $conversation = Conversation::legacyPairs()
                    ->whereHas('participants', fn ($query) => $query->whereKey($first->id))
                    ->whereHas('participants', fn ($query) => $query->whereKey($second->id))
                    ->latest('updated_at')->latest('id')->lockForUpdate()->first();
            }

            if (! $conversation) {
                $conversation = Conversation::create([
                    'type' => 'direct',
                    'created_by_id' => $first->id,
                ]);
                $conversation->participants()->attach([$first->id, $second->id]);
            }

            return $conversation->fresh();
        }, 3);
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

    public function syncTicketAssignment(Ticket $ticket, User $staff): ?Conversation
    {
        return DB::transaction(function () use ($ticket, $staff): ?Conversation {
            $current = Ticket::query()->whereKey($ticket->id)->lockForUpdate()->first();
            if (! $current || (int) $current->assigned_to_id !== (int) $staff->id) {
                return null;
            }

            $reporter = User::query()->find($current->reporter_id);
            if (! $reporter || $reporter->is($staff)) {
                return null;
            }

            $conversation = $this->directBetween($reporter, $staff);
            $hasTicket = $conversation->messages()
                ->where('sender_type', 'system')
                ->where('metadata->event', 'ticket_assigned')
                ->where('metadata->ticket_id', $current->id)
                ->exists();

            if (! $hasTicket) {
                $conversation->messages()->create([
                    'sender_type' => 'system',
                    'body' => "Phiếu {$current->ticket_number} đã được phân công cho {$staff->name}.",
                    'metadata' => [
                        'event' => 'ticket_assigned',
                        'ticket_id' => $current->id,
                        'ticket_number' => $current->ticket_number,
                        'ticket_title' => $current->title,
                        'staff_id' => $staff->id,
                        'staff_name' => $staff->name,
                    ],
                ]);
                $conversation->touch();
            }

            return $conversation;
        }, 3);
    }
}
