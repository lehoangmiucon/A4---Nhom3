<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use App\Services\IncidentBrief;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\WithHelpdeskAccess;
use Tests\TestCase;

class PrinterIncidentToolsTest extends TestCase
{
    use RefreshDatabase, WithHelpdeskAccess;

    private const KIT = ['Laptop có Wi-Fi', 'cáp USB tương thích nếu máy in hỗ trợ'];

    public function test_admin_sees_printer_tools_before_assignment_and_technician_sees_them_afterwards(): void
    {
        Notification::fake();
        Http::fake();
        $campus = Campus::where('is_active', true)->firstOrFail();
        $building = Building::create(['campus_id' => $campus->id, 'code' => 'H', 'name' => 'Dãy H']);
        $room = $building->rooms()->create(['code' => 'H302', 'name' => 'Phòng học H302']);
        $category = Category::where('name', 'Máy in')->sole();
        $manager = $this->campusAdmin();
        $student = User::factory()->create(['role' => 'student']);
        $ticket = Ticket::create([
            'ticket_number' => 'TEST-PRINTER-WIFI', 'reporter_id' => $student->id, 'reporter_name' => $student->name,
            'room_id' => $room->id, 'campus_id' => $campus->id, 'status' => 'new',
            'category_id' => $category->id, 'equipment_label' => $category->name,
            'title' => 'Máy in mất kết nối Wi-Fi phòng H302',
            'description' => "Thiết bị: Máy in\r\nSự cố: Không kết nối được Wi-Fi\r\nTriệu chứng: Không kết nối được Wi-Fi\r\n"
                .'Đã thử và kết quả: Người dùng đã kiểm tra mạng Wi-Fi và được hướng dẫn khởi động lại.',
            'incident_summary' => 'Máy in tại phòng H302 lỗi không kết nối được Wi-Fi dù mạng hoạt động bình thường.',
        ]);

        $this->actingAs($manager, 'web')->get('/admin/pages/ticket-detail?ticket='.$ticket->id)
            ->assertOk()->assertSeeTextInOrder([$ticket->incident_summary, 'Dụng cụ gợi ý', ...self::KIT, 'Xem báo cáo gốc'])
            ->assertDontSeeText('máy kiểm tra cáp mạng');
        Sanctum::actingAs($manager);
        $this->getJson('/api/tickets/'.$ticket->id)->assertOk()
            ->assertJsonPath('data.incident_brief.tools', self::KIT);
        $this->assertNull($ticket->fresh()->assigned_to_id);

        $staff = $this->assignCampusRole(User::factory()->create(['role' => 'staff']));
        $staff->categories()->attach($category);
        $ticket->update(['assigned_to_id' => $staff->id, 'status' => 'assigned']);
        $this->actingAs($staff, 'web')->get('/staff/ticket-detail?ticket='.$ticket->id)
            ->assertOk()->assertSeeTextInOrder(['Dụng cụ gợi ý', ...self::KIT]);
        Sanctum::actingAs($this->assignCampusRole(User::factory()->create(['role' => 'staff'])));
        $this->getJson('/api/tickets/'.$ticket->id)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_printer_connection_can_be_reported_without_an_ai_summary(): void
    {
        foreach ([
            'Không kết nối được với mạng wifi',
            'Mất kết nối Wi‑Fi',
            'Không kết nối với máy tính văn phòng',
            "Đã thử và kết quả: Đã khởi động lại.\nCập nhật của người báo\nKhông kết nối được Wi-Fi.",
        ] as $issue) {
            $ticket = new Ticket(['equipment_label' => 'Máy in', 'title' => 'Lỗi thiết bị', 'description' => $issue]);
            $this->assertSame(self::KIT, IncidentBrief::forTicket($ticket)['tools'], $issue);
        }
    }

    public function test_do_not_suggest_printer_tools_from_checks_alone_or_for_an_unsafe_or_resolved_report(): void
    {
        foreach ([
            ['Máy in', "Sự cố: Kẹt giấy\nĐã thử và kết quả: Đã kiểm tra Wi-Fi."],
            ['Máy in', "Sự cố: Kẹt giấy\nĐã thử và kết quả: Máy tính không kết nối được Wi-Fi."],
            ['Máy in', "Sự cố: Kẹt giấy\r\nĐã thử và kết quả:\r\nMáy tính không kết nối được Wi-Fi."],
            ['Máy tính', "Sự cố: Không kết nối được Wi-Fi\nĐã thử và kết quả: Máy in vẫn hoạt động."],
            ['Máy in', 'Không kết nối được Wi-Fi, có mùi khét.'],
            ['Máy in', "Sự cố: Không kết nối được Wi-Fi\nĐã thử và kết quả: Đã in được."],
            ['Máy in', 'Không kết nối được Wi-Fi nhưng đã khắc phục.'],
            ['Máy in', 'Chưa xác định được lỗi.'],
        ] as [$device, $description]) {
            $ticket = new Ticket(['equipment_label' => $device, 'title' => 'Lỗi thiết bị', 'description' => $description]);
            $this->assertSame([], IncidentBrief::forTicket($ticket)['tools'], $description);
        }
    }
}
