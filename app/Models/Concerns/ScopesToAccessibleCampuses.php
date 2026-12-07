<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use App\Models\Building;

trait ScopesToAccessibleCampuses
{
    protected static function bootScopesToAccessibleCampuses(): void
    {
        static::addGlobalScope('accessible_campuses', function (Builder $query): void {
            $user = Auth::user();
            if (! $user || ! in_array($user->role, ['admin', 'staff'], true)) return;

            $campusIds = $user->accessibleCampusIds();
            $model = $query->getModel();
            $column = $model->qualifyColumn('campus_id');
            if ($campusIds->isEmpty()) {
                $query->whereRaw('1 = 0');
                return;
            }

            $query->whereIn($column, $campusIds);
            // The submitted campus is the destination when updating a building,
            // not a filter for locating the existing building.
            $movingBuilding = $model instanceof Building
                && request()->route()?->getActionMethod() === 'updateBuilding';
            $requestedCampusId = $movingBuilding ? null : request()->input('campus_id');
            if ($requestedCampusId === null && $user->role === 'admin') {
                $requestedCampusId = request()->hasSession() ? request()->session()->get('admin_campus_id') : null;
            }
            if (is_numeric($requestedCampusId) && $campusIds->contains((int) $requestedCampusId)) {
                $query->where($column, (int) $requestedCampusId);
            }
        });
    }
}
