<?php

namespace App\Observers;

use App\Services\ActivityLogService;
use Illuminate\Database\Eloquent\Model;

class ActivityLogObserver
{
    public function __construct(private ActivityLogService $logs) {}

    public function created(Model $model): void
    {
        $this->logs->created($model);
    }

    public function updated(Model $model): void
    {
        $this->logs->updated($model);
    }

    public function deleted(Model $model): void
    {
        $this->logs->deleted($model);
    }
}
