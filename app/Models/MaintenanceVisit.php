<?php

namespace App\Models;

use App\Casts\VietnamScheduleDate;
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
        'completed_at', 'cancelled_at', 'result', 'submitted_at', 'reviewed_at',
        'reviewed_by_id', 'review_note',
    ];

    protected function casts(): array
    {
        return ['starts_at' => VietnamScheduleDate::class, 'ends_at' => VietnamScheduleDate::class, 'started_at' => 'datetime',
            'completed_at' => 'datetime', 'cancelled_at' => 'datetime',
            'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function campus(): BelongsTo { return $this->belongsTo(Campus::class); }
    public function room(): BelongsTo { return $this->belongsTo(Room::class); }
    public function staff(): BelongsTo { return $this->belongsTo(User::class, 'staff_id'); }
    public function staffMembers(): BelongsToMany { return $this->belongsToMany(User::class, 'maintenance_visit_user')->withTimestamps(); }
    public function attachments(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(MaintenanceVisitAttachment::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by_id'); }

    public function locationLabel(): string
    {
        return implode(' · ', array_filter([
            $this->campus?->name,
            $this->building_name,
            $this->room?->floorLabel(),
            $this->room_name,
        ], fn ($part) => filled($part)));
    }
}
