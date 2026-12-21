<?php

namespace App\Casts;

use App\Support\VietnamTime;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

// Schedule columns store the clock time chosen in Vietnam, while activity timestamps use UTC.
class VietnamScheduleDate implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value === null ? null : VietnamTime::schedule($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) return null;

        $date = $value instanceof DateTimeInterface
            ? Carbon::instance($value)->setTimezone(VietnamTime::ZONE)
            : VietnamTime::schedule($value);

        return $date->format($model->getDateFormat());
    }
}
