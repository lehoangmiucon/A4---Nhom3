<?php

namespace App\Models;

use App\Casts\VietnamScheduleDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class TicketSchedule extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('accessible_campuses', function (Builder $query): void {
            $user = Auth::user();
            if (! $user || ! in_array($user->role, ['admin', 'staff'], true)) return;
            $ids = $user->accessibleCampusIds();
            if ($ids->isEmpty()) {
                $query->whereRaw('1 = 0');
                return;
            }
            $requested = request()->input('campus_id');
            if ($requested === null && $user->role === 'admin') $requested = request()->hasSession() ? request()->session()->get('admin_campus_id') : null;
            $query->whereHas('ticket', function (Builder $ticket) use ($ids, $requested): void {
                $ticket->whereIn('campus_id', $ids);
                if (is_numeric($requested) && $ids->contains((int) $requested)) $ticket->where('campus_id', (int) $requested);
            });
        });
    }

    protected $fillable = ['ticket_id', 'staff_id', 'created_by_id', 'starts_at', 'ends_at', 'note', 'status', 'acknowledged_at', 'cancelled_at', 'cancellation_note'];
    protected function casts(): array
    {
        return ['starts_at' => VietnamScheduleDate::class, 'ends_at' => VietnamScheduleDate::class,
            'acknowledged_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }
}
