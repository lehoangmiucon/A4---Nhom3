<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KnowledgeAttempt extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['snapshot' => 'array', 'assisted' => 'boolean'];

    public function guide(): BelongsTo
    {
        return $this->belongsTo(KnowledgeGuide::class, 'guide_id');
    }

    public function triedSteps(): array
    {
        return array_slice($this->snapshot['steps'], 0, $this->tried);
    }
}
