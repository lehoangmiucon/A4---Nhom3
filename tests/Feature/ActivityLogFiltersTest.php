<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ActivityLogFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_and_api_filter_by_vietnam_date_actor_and_exact_action(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $technician = User::factory()->create(['role' => 'staff']);
        $this->record($technician, 'ticket.assigned', '2026-12-09 16:59:59', 'Before Vietnam day');
        $this->record($technician, 'ticket.assigned', '2026-12-10 17:00:00', 'After Vietnam day');
        $this->record($admin, 'ticket.assigned', '2026-12-10 03:00:00', 'Another actor');
        $this->record($technician, 'ticket.assigned_automatically', '2026-12-10 03:00:00', 'Another action');
        $first = $this->record($technician, 'ticket.assigned', '2026-12-09 17:00:00', 'Start of Vietnam day');
        $last = $this->record($technician, 'ticket.assigned', '2026-12-10 16:59:59', 'End of Vietnam day');

        $filters = http_build_query([
            'from_date' => '2026-12-10', 'to_date' => '2026-12-10',
            'user_id' => $technician->id, 'action_code' => 'ticket.assigned',
        ]);

        $view = $this->actingAs($admin)->get('/admin/pages/activity-logs?'.$filters)->assertOk()
            ->assertSee('Lọc nhật ký')->assertSee('Xóa lọc')->assertSee('10/12/2026 23:59:59')
            ->assertSee('<td>Phân công phiếu sự cố</td>', false)->assertDontSeeText('ticket.assigned')
            ->assertSee($first->description)->assertSee($last->description);
        $this->assertSame([$last->id, $first->id], $view->viewData('activityLogs')->pluck('id')->all());

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/activity-logs?'.$filters.'&per_page=1&include_filters=1')->assertOk()
            ->assertJsonPath('total', 2)->assertJsonPath('data.0.id', $last->id)
            ->assertJsonPath('data.0.local_time', '10/12/2026 23:59:59')
            ->assertJsonPath('data.0.action', 'ticket.assigned')
            ->assertJsonPath('data.0.action_label', 'Phân công phiếu sự cố')
            ->assertJsonFragment(['code' => 'ticket.assigned', 'label' => 'Phân công phiếu sự cố'])
            ->assertJsonCount(2, 'filter_options.actors')
            ->assertJsonPath('next_page_url', fn ($url) => str_contains($url, $filters)
                && str_contains($url, 'per_page=1') && str_contains($url, 'page=2'))
            ->assertJsonFragment(['id' => $technician->id, 'name' => $technician->name, 'role' => 'staff']);
        $this->getJson('/api/admin/activity-logs?'.$filters.'&per_page=1&page=2')->assertOk()
            ->assertJsonPath('data.0.id', $first->id);
        $this->getJson('/api/admin/activity-logs?action=assigned_automatically')->assertOk()
            ->assertJsonPath('total', 1);

        Sanctum::actingAs($technician);
        $this->getJson('/api/admin/activity-logs?include_filters=1')->assertForbidden();
    }

    public function test_date_bounds_can_be_used_alone_and_reversed_dates_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $this->record($admin, 'ticket.assigned', '2026-12-09 16:59:59', 'Before Vietnam day');
        $this->record($admin, 'ticket.assigned', '2026-12-10 16:59:59', 'End of Vietnam day');
        $this->record($admin, 'ticket.assigned', '2026-12-10 17:00:00', 'After Vietnam day');

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/activity-logs?to_date=2026-12-09')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/admin/activity-logs?from_date=2026-12-10')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/admin/activity-logs?from_date=2026-12-11&to_date=2026-12-10')
            ->assertUnprocessable()->assertJsonValidationErrors('to_date');
    }

    private function record(User $actor, string $action, string $time, string $description): ActivityLog
    {
        return ActivityLog::forceCreate([
            'user_id' => $actor->id, 'action' => $action, 'description' => $description,
            'created_at' => $time, 'updated_at' => $time,
        ]);
    }
}
