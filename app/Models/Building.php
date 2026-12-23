<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use App\Models\Concerns\ScopesToAccessibleCampuses;

class Building extends Model
{
    use ScopesToAccessibleCampuses;

    protected $fillable = ['campus_id', 'code', 'name', 'description'];
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    public function openTickets(): HasManyThrough
    {
        return $this->hasManyThrough(Ticket::class, Room::class)
            ->whereNotIn('tickets.status', ['closed', 'rejected']);
    }
}
