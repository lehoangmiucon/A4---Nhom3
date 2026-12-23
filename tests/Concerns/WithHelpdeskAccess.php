<?php

namespace Tests\Concerns;

use App\Models\AccessRole;
use App\Models\Campus;
use App\Models\User;

trait WithHelpdeskAccess
{
    /** Use the roles installed by the migrations, including their real permissions. */
    private function assignCampusRole(User $user): User
    {
        $permission = $user->role === 'admin' ? 'staff.edit' : 'work.ticket.update';
        $role = AccessRole::where('audience', $user->role)
            ->whereHas('permissions', fn ($q) => $q->where('slug', $permission))->firstOrFail();
        $user->accessRoles()->attach($role);
        $user->campuses()->attach(Campus::where('is_active', true)->firstOrFail());

        return $user->fresh();
    }

    private function campusAdmin(): User
    {
        return $this->assignCampusRole(User::factory()->create(['role' => 'admin']));
    }
}
