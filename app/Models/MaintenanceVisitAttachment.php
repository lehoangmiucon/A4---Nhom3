<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaintenanceVisitAttachment extends Model
{
    protected $fillable = ['maintenance_visit_id', 'uploaded_by_id', 'path', 'original_name'];

    protected $appends = ['url'];

    public function getUrlAttribute(): string
    {
        return url('/storage/'.$this->path);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(MaintenanceVisit::class, 'maintenance_visit_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_id');
    }
}
