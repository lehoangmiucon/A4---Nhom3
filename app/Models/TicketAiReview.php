<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketAiReview extends Model
{
    protected $fillable = [
        'ticket_id',
        'outcome',
        'confidence',
        'reason',
        'assigned_staff_id',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['confidence' => 'float', 'reviewed_at' => 'datetime'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_staff_id');
    }
}
