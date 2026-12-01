<?php

namespace Tests\Feature;

use App\Models\AccessPermission;
use App\Models\AccessRole;
use App\Models\Campus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_grant_allows_only_the_selected_campus_action(): void
    {
        $manager = User::factory()->create(['role' => 'admin', 'is_system_admin' => false]);
        $manager->campuses()->sync([Campus::firstOrFail()->id]);
        $this->actingAs($manager)->postJson('/api/admin/campuses', ['code' => 'CSX', 'name' => 'Cơ sở X'])->assertForbidden();

        $role = AccessRole::create(['name' => 'Tạo cơ sở']);
        $role->permissions()->sync([AccessPermission::where('slug', 'campus.add')->firstOrFail()->id]);
        $manager->accessRoles()->sync([$role->id]);

        $this->actingAs($manager->fresh())->postJson('/api/admin/campuses', ['code' => 'CSX', 'name' => 'Cơ sở X'])->assertCreated();
        $this->actingAs($manager->fresh())->deleteJson('/api/admin/campuses/'.Campus::where('code', 'CSX')->value('id'))->assertForbidden();
    }

    public function test_role_pages_and_role_creation_are_restricted_to_access_managers(): void
    {
        $owner = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $manager = User::factory()->create(['role' => 'admin', 'is_system_admin' => false]);
        $owner->campuses()->sync([Campus::firstOrFail()->id]);
        $manager->campuses()->sync([Campus::firstOrFail()->id]);

        $this->actingAs($manager)->get('/admin/pages/access-roles')->assertForbidden();
        $this->actingAs($owner)->get('/admin/pages/access-roles')->assertOk()->assertSee('Vai trò &amp; phân quyền', false);
        $this->get('/admin/pages/access-role-form')->assertOk();
        $this->post('/admin/access-roles', [
            'name' => 'Quản lý địa điểm',
            'permission_ids' => [AccessPermission::where('slug', 'location.add')->firstOrFail()->id],
        ])->assertRedirect('/admin/pages/access-roles');
        $this->assertDatabaseHas('access_roles', ['name' => 'Quản lý địa điểm']);
    }

    public function test_only_access_managers_can_assign_roles(): void
    {
        $owner = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $manager = User::factory()->create(['role' => 'admin', 'is_system_admin' => false]);
        $campus = Campus::firstOrFail();
        $owner->campuses()->sync([$campus->id]);
        $manager->campuses()->sync([$campus->id]);
        $roleId = AccessRole::where('name', 'Quản lý')->firstOrFail()->id;

        $this->actingAs($manager)->patchJson('/api/admin/team/'.$owner->id.'/access-roles', ['role_ids' => [$roleId]])->assertForbidden();
        $this->actingAs($owner)->patchJson('/api/admin/team/'.$manager->id.'/access-roles', ['role_ids' => [$roleId]])->assertOk();
    }
}
