<?php

namespace App\Models;

use App\Models\Concerns\ScopesToAccessibleCampuses;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MaintenanceVisit extends Model
{
    use ScopesToAccessibleCampuses;

    protected $fillable = [
        'batch_id', 'campus_id', 'room_id', 'room_name', 'building_name', 'staff_id', 'created_by_id',
        'title', 'instructions', 'starts_at', 'ends_at', 'status', 'started_at',
        'completed_at', 'cancelled_at', 'result',
    ];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'started_at' => 'datetime',
            'completed_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function campus(): BelongsTo { return $this->belongsTo(Campus::class); }
    public function room(): BelongsTo { return $this->belongsTo(Room::class); }
    public function staff(): BelongsTo { return $this->belongsTo(User::class, 'staff_id'); }
    public function staffMembers(): BelongsToMany { return $this->belongsToMany(User::class, 'maintenance_visit_user')->withTimestamps(); }
}
