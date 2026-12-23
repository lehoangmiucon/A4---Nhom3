<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Conversation extends Model
{
    protected $fillable = ['type', 'ticket_id', 'created_by_id'];

    protected $casts = ['last_activity_at' => 'datetime', 'closed_at' => 'datetime'];

    public function scopeAssistantOf(Builder $query, int $owner): Builder
    {
        return $query->where('type', 'assistant')->where('created_by_id', $owner)
            ->whereHas('participants', fn ($q) => $q->whereKey($owner));
    }

    public function scopeInbox(Builder $query): Builder
    {
        return $query->whereNull('ticket_id')->where(fn (Builder $types) => $types
            ->where('type', 'assistant')
            ->orWhere(fn (Builder $direct) => $direct->where('type', 'direct')->has('participants', '=', 2))
            ->orWhere(fn (Builder $legacy) => $legacy->legacyPairs()));
    }

    public function scopeLegacyPairs(Builder $query): Builder
    {
        return $query->where('type', 'support')->whereNull('ticket_id')->has('participants', '=', 2)
            ->whereDoesntHave('messages', fn (Builder $messages) => $messages->where('sender_type', 'user')
                ->whereNotExists(fn ($membership) => $membership->selectRaw('1')->from('conversation_user')
                    ->whereColumn('conversation_user.conversation_id', 'chat_messages.conversation_id')
                    ->whereColumn('conversation_user.user_id', 'chat_messages.user_id')))
            ->whereDoesntHave('messages', fn (Builder $messages) => $messages->where('sender_type', 'system')
                ->whereIn('metadata->event', ['ticket_assigned', 'ticket_auto_assigned'])
                ->whereNotExists(fn ($membership) => $membership->selectRaw('1')->from('conversation_user')
                    ->whereColumn('conversation_user.conversation_id', 'chat_messages.conversation_id')
                    ->whereColumn('conversation_user.user_id', 'chat_messages.metadata->staff_id')));
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('last_read_at', 'hidden_through_message_id')
            ->withTimestamps();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    public function lastMessage(): HasOne
    {
        return $this->hasOne(ChatMessage::class)->latestOfMany();
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
