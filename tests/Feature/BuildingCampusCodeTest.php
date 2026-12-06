<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Campus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class BuildingCampusCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_building_codes_are_unique_per_effective_campus(): void
    {
        $first = Campus::firstOrFail();
        $second = Campus::create(['code' => 'CS2', 'name' => 'Cơ sở 2', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $admin->campuses()->sync([$first->id, $second->id]);
        $this->actingAs($admin);

        $building = Building::create(['campus_id' => $first->id, 'code' => 'A', 'name' => 'Khu A']);
        $secondBuilding = $this->postJson('/api/admin/buildings', ['campus_id' => $second->id, 'code' => 'A', 'name' => 'Khu A'])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/admin/buildings', ['campus_id' => $second->id, 'code' => 'A', 'name' => 'Trùng'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->patchJson('/api/admin/buildings/'.$building->id, ['name' => 'Khu A mới'])
            ->assertOk();
        $this->patchJson('/api/admin/buildings/'.$secondBuilding, ['code' => 'B'])->assertOk();
        $this->postJson('/api/admin/buildings', ['campus_id' => $second->id, 'code' => 'A', 'name' => 'Khu A mới'])
            ->assertCreated();
        $this->patchJson('/api/admin/buildings/'.$secondBuilding, ['code' => 'A'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_database_rejects_duplicate_codes_within_a_campus(): void
    {
        $campus = Campus::firstOrFail();
        Building::create(['campus_id' => $campus->id, 'code' => 'A', 'name' => 'Khu A']);
        $this->expectException(QueryException::class);
        Building::create(['campus_id' => $campus->id, 'code' => 'A', 'name' => 'Trùng']);
    }
}
