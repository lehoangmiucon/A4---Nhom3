<?php

namespace Tests\Feature;

use App\Models\AccessPermission;
use App\Models\AccessRole;
use App\Models\Campus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SystemManagerDelegationTest extends TestCase
{
    use RefreshDatabase;

    private function accounts(): array
    {
        $owner = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $manager = User::factory()->create(['role' => 'admin', 'is_system_admin' => false]);
        $campus = Campus::where('is_active', true)->firstOrFail();
        $owner->campuses()->sync([$campus->id]);
        $manager->campuses()->sync([$campus->id]);
        $manager->accessRoles()->sync([AccessRole::where('name', 'Quản lý')->value('id')]);

        return [$owner, $manager];
    }

    public function test_system_role_grants_equal_authority_and_access_to_future_campuses(): void
    {
        [$owner, $manager] = $this->accounts();
        $role = AccessRole::where('name', 'Quản trị hệ thống')->firstOrFail();
        $this->actingAs($owner)->getJson('/api/admin/access-roles')->assertOk()->assertJsonFragment(['id' => $role->id, 'name' => $role->name]);
        $this->patchJson('/api/admin/team/'.$manager->id.'/access-roles', ['role_ids' => [$role->id]])->assertOk();
        $manager = $manager->fresh();
        $this->assertTrue($manager->is_system_admin);
        $this->assertTrue($manager->canAccessPermission('access.manage'));
        $this->assertTrue($manager->canAccessPermission('manager.delete'));
        $future = Campus::create(['code' => 'CS4', 'name' => 'Future campus']);
        $this->assertContains($future->id, $manager->accessibleCampusIds()->all());
        $this->actingAs($manager)->post('/admin/access-roles', ['name' => 'New role', 'permission_ids' => []])->assertRedirect();
        $this->actingAs($owner)->patchJson('/api/admin/team/'.$manager->id.'/access-roles', [
            'role_ids' => [AccessRole::where('name', 'Quản lý')->value('id')],
        ])->assertOk();
        $this->assertFalse($manager->fresh()->is_system_admin);
    }

    public function test_ordinary_delegator_cannot_grant_system_role_or_manage_system_admin(): void
    {
        [$owner, $manager] = $this->accounts();
        $target = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $target->campuses()->sync($manager->campuses()->pluck('campuses.id'));
        $manager->accessRoles()->attach(AccessRole::where('name', 'Quản lý được ủy quyền cấp vai trò')->value('id'));
        $role = AccessRole::where('name', 'Quản trị hệ thống')->firstOrFail();
        $this->actingAs($manager->fresh())->patchJson('/api/admin/team/'.$target->id.'/access-roles', ['role_ids' => [$role->id]])->assertForbidden();
        $this->patchJson('/api/admin/team/'.$target->id.'/permissions', [
            'is_system_admin' => true, 'can_manage_campuses' => false,
            'can_manage_locations' => false, 'can_manage_manager_accounts' => false,
        ])->assertForbidden();
    }

    public function test_explicit_permission_allows_delete_but_lock_permission_alone_does_not(): void
    {
        [$owner, $actor] = $this->accounts();
        $target = User::factory()->create(['role' => 'admin']);
        $target->campuses()->sync($actor->campuses()->pluck('campuses.id'));
        $role = AccessRole::create(['name' => 'Delete managers', 'audience' => 'admin']);
        $role->permissions()->sync([AccessPermission::where('slug', 'manager.status')->firstOrFail()->id]);
        $actor->accessRoles()->sync([$role->id]);
        $this->actingAs($actor->fresh())->deleteJson('/api/admin/team/'.$target->id)->assertForbidden();
        $permission = AccessPermission::where('slug', 'manager.delete')->first();
        $this->assertNotNull($permission);
        $role->permissions()->attach($permission->id);
        $this->actingAs($actor->fresh())->deleteJson('/api/admin/team/'.$target->id)->assertOk();
        $this->assertSoftDeleted('users', ['id' => $target->id]);
    }

    public function test_system_admin_can_delete_peer_while_preserving_history_and_revoking_login(): void
    {
        [$owner, $target] = $this->accounts();
        $target->update(['is_system_admin' => true]);
        $target->createToken('phone');
        DB::table('sessions')->insert(['id' => 'peer-session', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);
        $ticket = Ticket::create(['ticket_number' => 'PEER-01', 'reporter_id' => $target->id,
            'reporter_name' => $target->name, 'reporter_email' => $target->email, 'title' => 'History',
            'description' => 'Must remain', 'status' => 'closed', 'priority' => 'normal']);
        $this->actingAs($owner)->deleteJson('/api/admin/team/'.$target->id)->assertOk();
        $this->assertSoftDeleted('users', ['id' => $target->id]);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'reporter_id' => $target->id]);
        $this->assertSame($target->id, $ticket->fresh()->reporter->id);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $target->id]);
        $this->assertDatabaseMissing('sessions', ['id' => 'peer-session']);
        $this->getJson('/api/admin/team')->assertOk()->assertJsonMissing(['id' => $target->id, 'email' => $target->email]);
    }

    public function test_protected_owner_self_and_outside_scope_are_rejected(): void
    {
        [$owner, $manager] = $this->accounts();
        $manager->update(['is_system_admin' => true]);
        $this->actingAs($manager->fresh())->deleteJson('/api/admin/team/1')->assertForbidden();
        $this->deleteJson('/api/admin/team/'.$manager->id)->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => 1, 'deleted_at' => null]);
        $this->assertModelExists($manager);
        $other = User::factory()->create(['role' => 'admin']);
        $other->campuses()->sync([Campus::create(['code' => 'OUT', 'name' => 'Elsewhere'])->id]);
        $manager->update(['is_system_admin' => false]);
        $role = AccessRole::create(['name' => 'Scoped deletion', 'audience' => 'admin']);
        $role->permissions()->attach(AccessPermission::where('slug', 'manager.delete')->value('id'));
        $manager->accessRoles()->sync([$role->id]);
        $this->actingAs($manager->fresh())->deleteJson('/api/admin/team/'.$other->id)->assertNotFound();
    }

    public function test_permissions_endpoint_can_grant_system_authority_but_cannot_change_owner(): void
    {
        [$owner, $manager] = $this->accounts();
        $payload = ['is_system_admin' => true, 'can_manage_campuses' => false,
            'can_manage_locations' => false, 'can_manage_manager_accounts' => false];
        $this->actingAs($owner)->patchJson('/api/admin/team/'.$manager->id.'/permissions', $payload)->assertOk();
        $this->assertTrue($manager->fresh()->is_system_admin);
        $this->patchJson('/api/admin/team/1/permissions', [...$payload, 'is_system_admin' => false])->assertForbidden();
    }

    public function test_new_manager_can_be_created_with_system_role_by_existing_system_admin(): void
    {
        [$owner] = $this->accounts();
        $role = AccessRole::where('name', 'Quản trị hệ thống')->firstOrFail();
        $this->actingAs($owner)->postJson('/api/admin/team', [
            'name' => 'Peer admin', 'email' => 'peer@example.test', 'password' => 'TestPass123!',
            'role' => 'admin', 'campus_ids' => $owner->accessibleCampusIds()->all(), 'access_role_ids' => [$role->id],
        ])->assertCreated();
        $this->assertTrue(User::where('email', 'peer@example.test')->firstOrFail()->is_system_admin);
    }

    public function test_regular_manager_cannot_reset_system_admin_password_lock_or_change_its_type(): void
    {
        [$owner, $actor] = $this->accounts();
        $peer = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $peer->campuses()->sync($actor->campuses()->pluck('campuses.id'));
        $role = AccessRole::create(['name' => 'Account operations', 'audience' => 'admin']);
        $role->permissions()->sync(AccessPermission::whereIn('slug', ['manager.edit', 'manager.status', 'manager.delete'])->pluck('id'));
        $actor->accessRoles()->sync([$role->id]);
        $this->actingAs($actor->fresh())->putJson('/api/admin/team/'.$peer->id, [])->assertForbidden();
        $this->patchJson('/api/admin/users/'.$peer->id.'/status', ['is_deleted' => true])->assertForbidden();
        $this->patchJson('/api/admin/users/'.$peer->id.'/role', ['role' => 'student'])->assertForbidden();
        $this->deleteJson('/api/admin/team/'.$peer->id)->assertForbidden();
    }

    public function test_web_exposes_delete_only_for_allowed_target_and_system_role_is_available(): void
    {
        [$owner, $manager] = $this->accounts();
        $this->actingAs($owner)->get('/admin/pages/team')->assertOk()
            ->assertSee('data-delete-manager', false)->assertSee('Quản trị hệ thống');
        $manager->accessRoles()->detach();
        $this->actingAs($manager->fresh())->get('/admin/pages/team')->assertForbidden();
    }

    public function test_regular_manager_without_campus_assignments_does_not_gain_global_scope(): void
    {
        [$owner, $manager] = $this->accounts();
        $manager->campuses()->detach();
        $this->assertSame([], $manager->fresh()->accessibleCampusIds()->all());
        $this->actingAs($manager->fresh())->getJson('/api/campuses')->assertOk()->assertJsonCount(0, 'data');
    }
}
