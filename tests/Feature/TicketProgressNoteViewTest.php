<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Campus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketProgressNoteViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_sees_progress_and_repair_notes_where_they_review_the_ticket(): void
    {
        Storage::fake('public');
        Notification::fake();
        $campus = Campus::firstOrFail();
        $building = Building::create(['campus_id' => $campus->id, 'code' => 'NOTE', 'name' => 'Tòa An']);
        $room = $building->rooms()->create(['code' => 'A101', 'name' => 'Phòng An']);
        $staff = User::factory()->create(['role' => 'staff', 'is_system_admin' => true]);
        $staff->campuses()->attach($campus);
        $manager = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $manager->campuses()->attach($campus);
        $ticket = Ticket::create([
            'ticket_number' => 'TEST-STAFF-NOTE', 'campus_id' => $campus->id, 'room_id' => $room->id,
            'assigned_to_id' => $staff->id, 'reporter_name' => 'Sinh viên An',
            'title' => 'Máy chiếu mất tín hiệu', 'description' => 'Màn hình không nhận máy tính', 'status' => 'in_progress',
        ]);
        $ticket->schedules()->create([
            'staff_id' => $staff->id, 'created_by_id' => $manager->id, 'status' => 'acknowledged',
            'starts_at' => now(), 'ends_at' => now()->addHour(), 'acknowledged_at' => now(),
        ]);
        $detail = '/admin/pages/ticket-detail?ticket='.$ticket->id;
        $review = '/admin/pages/ticket-review?ticket='.$ticket->id;
        $update = '/api/staff/tickets/'.$ticket->id.'/status';

        Sanctum::actingAs($staff);
        $this->postJson($update, ['status' => 'in_progress', 'note' => 'Đang kiểm tra cổng HDMI.'])
            ->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->actingAs($manager, 'web')->get($detail)->assertOk()
            ->assertSeeInOrder(['class="ticket-staff-note"', 'Ghi chú tiến độ của nhân viên', 'Đang kiểm tra cổng HDMI.'], false);

        $result = "Đã thay dây <HDMI>.\nKiểm tra hình ảnh ổn định.";
        Sanctum::actingAs($staff);
        $this->postJson($update, [
            'status' => 'in_progress', 'knowledge_steps' => 'Đã thay dây <HDMI>.',
            'knowledge_check' => 'Kiểm tra hình ảnh ổn định.',
            'attachments' => [UploadedFile::fake()->image('repair.png')],
        ])->assertOk()->assertJsonPath('data.status', 'resolved')->assertJsonPath('data.resolution_note', $result);

        $this->actingAs($manager, 'web')->get($detail)->assertOk()
            ->assertSeeInOrder(['class="ticket-staff-note"', 'Ghi chú kết quả của nhân viên', e($result), 'Xác nhận hoàn thành'], false);
        $this->get($review)->assertOk()
            ->assertSeeInOrder(['class="ticket-staff-note"', e($result), 'Xác nhận hoàn thành'], false);

        Sanctum::actingAs($manager);
        $this->postJson('/api/admin/tickets/'.$ticket->id.'/reopen', ['note' => 'Kiểm tra lại đường tín hiệu.'])->assertOk();
        $this->actingAs($manager, 'web')->get($detail)->assertOk()->assertDontSee('class="ticket-staff-note"', false);
        $this->get($review)->assertOk()->assertSee('Nhân viên chưa gửi ghi chú kết quả.')->assertDontSee($result);
    }
}
