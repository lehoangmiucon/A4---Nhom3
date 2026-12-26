<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Campus;
use App\Models\Category;
use App\Models\KnowledgeGuide;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileKnowledgeTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = User::factory()->create(['role' => 'student']);
        Sanctum::actingAs($user);
        $building = Building::create(['code' => 'KB', 'name' => 'KB', 'campus_id' => Campus::firstOrFail()->id]);
        $room = $building->rooms()->create(['code' => 'KB101', 'name' => 'KB101']);
        $category = Category::create(['name' => 'Projector', 'color' => '#225599']);
        $device = $room->equipment()->create(['name' => 'Projector 1', 'category_id' => $category->id, 'status' => 'active']);
        $guide = KnowledgeGuide::create([
            'campus_id' => $building->campus_id, 'room_id' => $room->id, 'equipment_id' => $device->id,
            'category_id' => $category->id, 'source' => 'chat', 'source_id' => 123,
            'author_id' => $user->id, 'original' => 'PRIVATE SOURCE', 'title' => 'No signal',
            'conditions' => 'Power on', 'steps' => ['Select Source', 'Select HDMI'],
            'verification' => 'Picture is visible', 'status' => 'published',
            'reviewer_id' => User::factory()->create()->id, 'published_at' => now(),
        ]);

        return compact('user', 'room', 'device', 'guide');
    }

    public function test_catalog_only_returns_eligible_published_guides_and_public_fields(): void
    {
        extract($this->fixture());
        $url = '/api/knowledge?room_id='.$room->id.'&equipment_id='.$device->id;
        $this->getJson($url)->assertOk()->assertJsonPath('data.guides.0.id', $guide->id)
            ->assertDontSee('PRIVATE SOURCE')->assertJsonMissingPath('data.guides.0.source_id');
        $guide->update(['status' => 'withdrawn']);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.guides');
        $this->getJson($url.'&guide='.$guide->id)->assertNotFound();
    }

    public function test_steps_results_and_draft_reuse_the_web_attempt_and_preserve_privacy(): void
    {
        extract($this->fixture());
        $payload = ['equipment_id' => $device->id, 'guide_id' => $guide->id, 'confirmed' => true];
        $id = $this->postJson('/api/knowledge/attempts', $payload)->assertSuccessful()->json('data.id');
        $this->postJson('/api/knowledge/attempts', $payload)->assertSuccessful()->assertJsonPath('data.id', $id);
        $this->postJson('/api/knowledge/attempts/'.$id, ['step' => 2, 'result' => 'failed'])->assertConflict();
        $this->postJson('/api/knowledge/attempts/'.$id, ['step' => 1, 'result' => 'next'])
            ->assertOk()->assertJsonPath('data.tried', 1);
        $this->postJson('/api/knowledge/attempts/'.$id, ['step' => 2, 'result' => 'failed'])
            ->assertOk()->assertJsonPath('data.result', 'failed');
        $this->getJson('/api/knowledge/draft?knowledge_attempt='.$id)->assertOk()
            ->assertJsonPath('data.room_id', $room->id)->assertJsonPath('data.equipment_id', $device->id)
            ->assertJsonPath('data.category_id', $device->category_id)->assertSee('Select Source')->assertSee('Select HDMI');
        $this->postJson('/api/knowledge/attempts/'.$id, ['step' => 2, 'result' => 'success'])->assertConflict();
        Sanctum::actingAs(User::factory()->create(['role' => 'student']));
        $this->getJson('/api/knowledge/draft?knowledge_attempt='.$id)->assertNotFound();
        $this->postJson('/api/knowledge/attempts/'.$id, ['step' => 1, 'result' => 'success'])->assertNotFound();
    }

    public function test_revoked_guide_cannot_start_or_accept_a_new_result(): void
    {
        extract($this->fixture());
        $id = $this->postJson('/api/knowledge/attempts', ['equipment_id' => $device->id, 'guide_id' => $guide->id, 'confirmed' => true])
            ->assertSuccessful()->json('data.id');
        $guide->update(['status' => 'withdrawn']);
        $this->postJson('/api/knowledge/attempts/'.$id, ['step' => 1, 'result' => 'success'])->assertNotFound();
        $this->assertDatabaseHas('knowledge_attempts', ['id' => $id, 'tried' => 0, 'result' => 'ongoing']);
    }

    public function test_staff_cannot_read_another_campus_or_try_its_device(): void
    {
        extract($this->fixture());
        $staff = User::factory()->create(['role' => 'staff']);
        $staff->campuses()->attach(Campus::create(['code' => 'ELSE', 'name' => 'Elsewhere'])->id);
        Sanctum::actingAs($staff);
        $this->getJson('/api/knowledge?room_id='.$room->id)->assertNotFound();
        $this->postJson('/api/knowledge/attempts', ['equipment_id' => $device->id, 'guide_id' => $guide->id, 'confirmed' => true])->assertNotFound();
    }

    public function test_anonymous_catalog_is_rejected(): void
    {
        $this->getJson('/api/knowledge')->assertUnauthorized();
    }
}
