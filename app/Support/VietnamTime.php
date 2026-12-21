<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class VietnamTime
{
    public const ZONE = 'Asia/Ho_Chi_Minh';

    public static function now(): Carbon
    {
        return now(self::ZONE);
    }

    public static function today(): Carbon
    {
        return self::now()->startOfDay();
    }

    public static function schedule(string $value): Carbon
    {
        return Carbon::parse($value, self::ZONE)->setTimezone(self::ZONE);
    }
}
