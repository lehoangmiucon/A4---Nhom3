<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class Room extends Model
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
            $query->whereHas('building', function (Builder $building) use ($ids, $requested): void {
                $building->whereIn('campus_id', $ids);
                if (is_numeric($requested) && $ids->contains((int) $requested)) $building->where('campus_id', (int) $requested);
            });
        });
    }

    protected $fillable = ['building_id', 'code', 'name', 'floor', 'qr_code', 'maintenance_interval_days'];

    protected function casts(): array { return ['floor' => 'integer', 'maintenance_interval_days' => 'integer']; }

    public function floorLabel(): string
    {
        return match ($this->floor) {
            null => 'Chưa khai báo tầng',
            0 => 'Tầng trệt',
            default => 'Tầng '.$this->floor,
        };
    }

    public function locationLabel(): string
    {
        return implode(' · ', array_filter([
            $this->building?->campus?->name,
            $this->building?->name,
            $this->floorLabel(),
        ], fn ($part) => filled($part)));
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function equipment(): HasMany
    {
        return $this->hasMany(Equipment::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }
}
