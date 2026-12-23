<?php

namespace App\Models;

use App\Models\Concerns\ScopesToAccessibleCampuses;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KnowledgeGuide extends Model
{
    use ScopesToAccessibleCampuses;

    protected $guarded = ['id'];

    protected $casts = ['steps' => 'array', 'compatible' => 'boolean', 'published_at' => 'datetime'];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Equipment::class, 'equipment_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function readyForReview(): bool
    {
        return $this->equipment_id && filled($this->steps) && filled($this->verification);
    }

    public function waitingForDevice(): bool
    {
        return $this->status === 'needs_details' && ! $this->equipment_id && filled($this->steps) && filled($this->verification);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending_ticket' => 'Chờ xác nhận phiếu',
            'needs_details' => $this->waitingForDevice() ? 'Chờ xác nhận thiết bị' : 'Cần bổ sung',
            'draft' => 'Đang chỉnh sửa',
            'in_review' => 'Chờ duyệt',
            'published' => 'Đã xuất bản',
            'merged' => 'Đã gộp',
            'withdrawn' => 'Đã thu hồi',
            default => 'Đã ghi nhận',
        };
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(KnowledgeAttempt::class, 'guide_id');
    }

    public function duplicates(): HasMany
    {
        return $this->hasMany(self::class, 'merged_into');
    }

    public function scopeAvailable(Builder $query): void
    {
        $query->where('status', 'published')->whereNotNull('reviewer_id')->whereNotNull('published_at')
            ->whereHas('device', fn ($q) => $q->where('status', 'active')
                ->whereColumn('equipment.room_id', 'knowledge_guides.room_id')
                ->whereColumn('equipment.category_id', 'knowledge_guides.category_id'))
            ->whereHas('room.building.campus', fn ($q) => $q->where('is_active', true)
                ->whereColumn('campuses.id', 'knowledge_guides.campus_id'));
    }
}
