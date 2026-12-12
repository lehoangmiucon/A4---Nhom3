<?php

namespace Tests\Feature;

use App\Models\MaintenanceVisit;
use App\Models\Campus;
use App\Models\Ticket;
use App\Models\TicketSchedule;
use App\Models\User;
use App\Support\PeriodRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VietnamTimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_web_header_and_reporting_day_roll_over_at_vietnam_midnight(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10T17:30:00Z'));
        $admin = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);

        $this->actingAs($admin)->get('/admin/pages/activity-logs')->assertOk()->assertSeeText('11/12/2026');

        [$start, $end] = PeriodRange::bounds('day');
        $this->assertSame('2026-12-10 17:00:00', $start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-11 16:59:59', $end->format('Y-m-d H:i:s'));
    }

    public function test_schedule_fields_keep_existing_vietnam_clock_times_and_serialize_with_an_offset(): void
    {
        foreach ([new TicketSchedule, new MaintenanceVisit] as $schedule) {
            $schedule->setRawAttributes(['starts_at' => '2026-12-11 08:30:00']);
            $this->assertSame('08:30', $schedule->starts_at->format('H:i'));
            $this->assertSame('2026-12-11T01:30:00.000000Z', $schedule->toArray()['starts_at']);

            $schedule->starts_at = Carbon::parse('2026-12-10T17:30:00Z');
            $this->assertSame('2026-12-11 00:30:00', $schedule->getAttributes()['starts_at']);
            $this->assertSame('2026-12-10T17:30:00.000000Z', $schedule->toArray()['starts_at']);
        }
    }

    public function test_assignment_and_availability_use_the_same_vietnam_clock(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10T17:30:00Z'));
        $campus = Campus::firstOrFail();
        $admin = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $technician = User::factory()->create(['role' => 'staff', 'is_system_admin' => true]);
        $technician->campuses()->attach($campus);
        $reporter = User::factory()->create(['role' => 'student']);
        $ticket = Ticket::create([
            'ticket_number' => 'HD-TEST-TIME', 'campus_id' => $campus->id,
            'reporter_id' => $reporter->id, 'reporter_name' => $reporter->name,
            'title' => 'Test schedule', 'description' => 'Check schedule time', 'status' => 'new',
        ]);

        Sanctum::actingAs($admin);
        $assignment = ['staff_id' => $technician->id, 'note' => 'Kiểm tra thiết bị'];
        $path = '/api/admin/tickets/'.$ticket->id.'/assign';
        $this->postJson($path, $assignment + ['scheduled_at' => '2026-12-11T00:20'])
            ->assertUnprocessable()->assertJsonValidationErrors('scheduled_at');
        $this->postJson($path, $assignment + ['scheduled_at' => '2026-12-11T00:45'])->assertOk();
        $this->assertDatabaseHas('ticket_schedules', ['ticket_id' => $ticket->id, 'starts_at' => '2026-12-11 00:45:00']);
        $this->getJson('/api/admin/schedule-availability?date=2026-12-11&staff_id='.$technician->id)
            ->assertOk()->assertJsonPath('data.0.starts_at', '2026-12-11T00:45:00+07:00');
    }
}
