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

    public function test_building_codes_are_unique_across_all_campuses(): void
    {
        $first = Campus::firstOrFail();
        $second = Campus::create(['code' => 'CS2', 'name' => 'Cơ sở 2', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $admin->campuses()->sync([$first->id, $second->id]);
        $this->actingAs($admin);

        $building = Building::create(['campus_id' => $first->id, 'code' => 'A', 'name' => 'Khu A']);
        $this->postJson('/api/admin/buildings', ['campus_id' => $second->id, 'code' => 'A', 'name' => 'Khu A'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $secondBuilding = $this->postJson('/api/admin/buildings', ['campus_id' => $second->id, 'code' => 'A-CS2', 'name' => 'Khu A'])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/admin/buildings', ['campus_id' => $second->id, 'code' => 'A', 'name' => 'Trùng'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->patchJson('/api/admin/buildings/'.$building->id, ['name' => 'Khu A mới'])
            ->assertOk();
        $this->patchJson('/api/admin/buildings/'.$secondBuilding, ['code' => 'B'])->assertOk();
        $this->patchJson('/api/admin/buildings/'.$secondBuilding, ['code' => 'A'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_database_rejects_duplicate_codes_across_campuses(): void
    {
        $campus = Campus::firstOrFail();
        $second = Campus::create(['code' => 'CS2', 'name' => 'Cơ sở 2', 'is_active' => true]);
        Building::create(['campus_id' => $campus->id, 'code' => 'A', 'name' => 'Khu A']);
        $this->expectException(QueryException::class);
        Building::create(['campus_id' => $second->id, 'code' => 'A', 'name' => 'Trùng']);
    }

    public function test_moving_buildings_checks_source_access_destination_and_duplicate_codes(): void
    {
        $first = Campus::firstOrFail();
        $second = Campus::create(['code' => 'CS2', 'name' => 'Cơ sở 2', 'is_active' => true]);
        $third = Campus::create(['code' => 'CS3', 'name' => 'Cơ sở 3', 'is_active' => true]);
        // A campus-scoped location manager, not the now-global system administrator.
        $admin = User::factory()->create(['role' => 'admin', 'is_system_admin' => false, 'can_manage_locations' => true]);
        $admin->campuses()->sync([$first->id, $second->id]);
        $source = Building::create(['campus_id' => $first->id, 'code' => 'A', 'name' => 'Khu A']);
        Building::create(['campus_id' => $second->id, 'code' => 'B', 'name' => 'Khu B']);
        $inaccessible = Building::create(['campus_id' => $third->id, 'code' => 'Z', 'name' => 'Khu Z']);
        $this->actingAs($admin);

        $this->patchJson('/api/admin/buildings/'.$source->id, ['campus_id' => $second->id, 'code' => 'B'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->patchJson('/api/admin/buildings/'.$source->id, ['campus_id' => $third->id])
            ->assertForbidden();
        $this->patchJson('/api/admin/buildings/'.$inaccessible->id, ['campus_id' => $second->id])
            ->assertNotFound();
        $this->patchJson('/api/admin/buildings/'.$source->id, ['campus_id' => $second->id])
            ->assertOk()->assertJsonPath('data.campus_id', $second->id);
        $this->assertDatabaseHas('buildings', ['id' => $source->id, 'campus_id' => $second->id, 'code' => 'A']);
    }

    public function test_building_with_ticket_history_cannot_be_moved(): void
    {
        $first = Campus::firstOrFail();
        $second = Campus::create(['code' => 'CS2', 'name' => 'Cơ sở 2', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $admin->campuses()->sync([$first->id, $second->id]);
        $building = Building::create(['campus_id' => $first->id, 'code' => 'A', 'name' => 'Khu A']);
        $room = $building->rooms()->create(['code' => 'A101', 'name' => 'Phòng A101']);
        \App\Models\Ticket::create([
            'ticket_number' => 'TEST-HISTORY', 'campus_id' => $first->id,
            'room_id' => $room->id, 'reporter_name' => 'Người báo',
            'title' => 'Sự cố', 'description' => 'Cần kiểm tra',
        ]);

        $this->actingAs($admin)->patchJson('/api/admin/buildings/'.$building->id, ['campus_id' => $second->id])
            ->assertUnprocessable()->assertJsonPath('message', 'Không thể chuyển cơ sở cho tòa nhà đã có phiếu sự cố; hãy giữ nguyên lịch sử xử lý.');
        $this->assertDatabaseHas('buildings', ['id' => $building->id, 'campus_id' => $first->id]);
    }

    public function test_migration_requires_duplicate_codes_to_be_resolved_first(): void
    {
        $migration = require database_path('migrations/2026_12_09_000001_restore_global_building_code_uniqueness.php');
        $migration->down();
        $first = Campus::firstOrFail();
        $second = Campus::create(['code' => 'CS2', 'name' => 'Cơ sở 2', 'is_active' => true]);
        Building::create(['campus_id' => $first->id, 'code' => 'A', 'name' => 'Khu A']);
        Building::create(['campus_id' => $second->id, 'code' => 'A', 'name' => 'Khu A khác']);
        try {
            $migration->up();
            $this->fail('Migration must stop when duplicate building codes exist.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('A', $error->getMessage());
        }
        $this->assertDatabaseCount('buildings', 2);
    }
}
