<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Equipment;
use App\Models\KnowledgeAttempt;
use App\Models\KnowledgeGuide;
use App\Models\Room;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Knowledge\KnowledgeChat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class KnowledgeTest extends TestCase
{
    use RefreshDatabase;
    use KnowledgeAccumulation;

    private User $student;

    private User $staff;

    private User $admin;

    private Room $room;

    private Equipment $device;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('repair-evidence');
        $campus = Campus::firstOrFail();
        $building = Building::create(['code' => 'H', 'name' => 'Dãy H', 'campus_id' => $campus->id]);
        $this->room = $building->rooms()->create(['code' => 'H302', 'name' => 'Phòng H302']);
        $category = Category::create(['name' => 'Máy chiếu', 'color' => '#225599']);
        $this->device = $this->room->equipment()->create(['category_id' => $category->id, 'name' => 'Epson số 01', 'status' => 'active']);
        $this->student = User::factory()->create(['role' => 'student']);
        $this->staff = User::factory()->create(['role' => 'staff', 'is_system_admin' => true]);
        $this->admin = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $this->staff->campuses()->attach($campus);
        $this->admin->campuses()->attach($campus);
    }

    private function guide(string $status = 'published', int $source = 42): KnowledgeGuide
    {
        return KnowledgeGuide::create([
            'campus_id' => $this->room->building->campus_id, 'room_id' => $this->room->id,
            'equipment_id' => $this->device->id, 'category_id' => $this->device->category_id,
            'source' => 'chat', 'source_id' => $source, 'author_id' => $this->student->id,
            'original' => 'Dữ liệu riêng', 'title' => 'Máy chiếu không nhận HDMI',
            'conditions' => 'Có nút Source', 'steps' => ['Nhấn nút Source', 'Chọn HDMI 1'],
            'verification' => 'Đã thấy hình ảnh', 'status' => $status,
            'reviewer_id' => $status === 'published' ? $this->admin->id : null,
            'published_at' => $status === 'published' ? now() : null,
        ]);
    }

    private function url(): string
    {
        return '/customer/knowledge?room_id='.$this->room->id.'&equipment_id='.$this->device->id;
    }

    public function test_inventory_access_and_campus_boundaries(): void
    {
        $this->actingAs($this->student)->get($this->url())->assertOk()->assertSee('Epson số 01');
        $this->get('/admin/pages/knowledge')->assertForbidden();
        $fields = ['room_id' => $this->room->id, 'category_id' => $this->device->category_id, 'name' => 'Epson số 02'];
        $this->post('/knowledge/devices', $fields)->assertForbidden();
        $this->actingAs($this->staff)->get('/staff/knowledge?room_id='.$this->room->id)->assertOk()->assertSee('Epson số 01');
        $this->get('/admin/pages/knowledge')->assertForbidden();
        $this->actingAs($this->admin)->post('/knowledge/devices', $fields)->assertRedirect();
        $this->assertDatabaseHas('equipment', $fields);
        $this->post('/knowledge/devices/'.$this->device->id.'/retire')->assertRedirect();
        $this->assertDatabaseHas('equipment', ['id' => $this->device->id, 'status' => 'retired']);
        $this->actingAs($this->student)->get('/customer/knowledge?room_id='.$this->room->id)->assertDontSee('Epson số 01');
        $this->admin->campuses()->sync([Campus::create(['code' => 'OTHER', 'name' => 'Khác'])->id]);
        $this->actingAs($this->admin)->post('/knowledge/devices', $fields)->assertNotFound();
    }

    public function test_review_privacy_retrieval_and_revocation(): void
    {
        $guide = $this->guide('in_review');
        $post = "/knowledge/guides/$guide->id";
        $fields = ['action' => 'publish', 'safe' => '1', 'title' => $guide->title, 'conditions' => $guide->conditions,
            'steps' => implode("\n", $guide->steps), 'verification' => $guide->verification, 'compatible' => '1'];
        $this->actingAs($this->student)->get($this->url())->assertDontSee($guide->title);
        $this->post($post, $fields)->assertForbidden();
        $this->actingAs($this->staff)->post($post, $fields)->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/pages/knowledge?review='.$guide->id)->assertOk()->assertSee('Dữ liệu riêng');
        $this->postJson($post, ['steps' => 'Tháo vỏ máy và sửa nguồn'] + $fields)->assertUnprocessable();
        $this->postJson($post, ['title' => 'Liên hệ x@example.com'] + $fields)->assertUnprocessable();
        $this->post($post, $fields)->assertRedirect();
        $this->postJson($post, $fields)->assertConflict();
        $this->actingAs($this->student)->get($this->url().'&q=may+chieu')->assertSee($guide->title)->assertDontSee('Dữ liệu riêng');
        $this->get($this->url().'&q=loa')->assertDontSee($guide->title);
        $other = $this->room->equipment()->create(['name' => 'Epson số 02', 'category_id' => $this->device->category_id]);
        $this->get('/customer/knowledge?room_id='.$this->room->id.'&equipment_id='.$other->id)
            ->assertSee('Tham khảo từ thiết bị tương tự')->assertSee($guide->title);
        $this->actingAs($this->admin)->post($post, ['action' => 'withdraw', 'reason' => 'Thiết bị đổi cấu hình'])->assertRedirect();
        $this->actingAs($this->student)->get($this->url())->assertDontSee($guide->title);
        $this->postJson('/knowledge/attempts', ['equipment_id' => $this->device->id, 'guide_id' => $guide->id, 'confirmed' => 1])->assertNotFound();
    }

    public function test_one_step_at_a_time_private_progress_and_explicit_result(): void
    {
        $guide = $this->guide();
        $fields = ['equipment_id' => $this->device->id, 'guide_id' => $guide->id];
        $this->actingAs($this->student)->postJson('/knowledge/attempts', $fields)->assertUnprocessable();
        $this->post('/knowledge/attempts', $fields + ['confirmed' => 1])->assertRedirect();
        $id = \DB::table('knowledge_attempts')->value('id');
        $post = '/knowledge/attempts/'.$id;
        $this->get($this->url().'&attempt='.$id)->assertSee('Nhấn nút Source')->assertDontSee('Chọn HDMI 1');
        $this->postJson($post, ['step' => 2, 'result' => 'success'])->assertConflict();
        $this->post($post, ['step' => 1, 'result' => 'next'])->assertRedirect();
        $this->get($this->url().'&attempt='.$id)->assertSee('Chọn HDMI 1');
        $draft = '/customer/portal?knowledge_attempt='.$id;
        $this->get($draft)->assertSee('Nhấn nút Source')->assertDontSee('Chọn HDMI 1');
        $this->actingAs(User::factory()->create(['role' => 'teacher']))->get($draft)->assertNotFound();
        $this->postJson($post, ['step' => 2, 'result' => 'success'])->assertNotFound();
        $this->actingAs($this->student)->post($post, ['step' => 2, 'result' => 'success'])->assertRedirect();
        $this->postJson($post, ['step' => 2, 'result' => 'success'])->assertConflict();
        $this->assertDatabaseCount('knowledge_guides', 1);
        $this->assertDatabaseHas('knowledge_attempts', ['result' => 'success', 'tried' => 2]);
    }

    public function test_resolved_attempt_cannot_prefill_a_failed_repair_report(): void
    {
        $guide = $this->guide();
        $this->actingAs($this->student)->post('/knowledge/attempts', [
            'equipment_id' => $this->device->id, 'guide_id' => $guide->id, 'confirmed' => 1,
        ])->assertRedirect();
        $attempt = KnowledgeAttempt::sole();
        $this->post('/knowledge/attempts/'.$attempt->id, ['step' => 1, 'result' => 'success'])
            ->assertRedirect()->assertSessionMissing('handoff');
        $this->get('/customer/portal?knowledge_attempt='.$attempt->id)->assertNotFound();
        $this->assertDatabaseCount('tickets', 0);
    }

    private function unlistedPrinter(): Ticket
    {
        $room = $this->room->building->rooms()->create(['code' => 'H304', 'name' => 'Phòng H304']);
        $ticket = Ticket::create([
            'ticket_number' => 'KB-PRINTER', 'campus_id' => $room->building->campus_id, 'room_id' => $room->id,
            'category_id' => Category::where('name', 'Máy in')->sole()->id,
            'assigned_to_id' => $this->staff->id, 'reporter_id' => $this->student->id, 'reporter_name' => 'Tester',
            'status' => 'in_progress', 'title' => 'Máy in mất kết nối Wi-Fi', 'description' => 'Báo cáo cá nhân',
        ]);
        $ticket->schedules()->create(['staff_id' => $this->staff->id, 'created_by_id' => $this->admin->id,
            'status' => 'acknowledged', 'starts_at' => now(), 'ends_at' => now()->addHour(), 'acknowledged_at' => now()]);

        return $ticket;
    }

    private function closeLegacyPrinter(Ticket $ticket): void
    {
        // Already resolved before structured completion became mandatory.
        $ticket->update(['status' => 'resolved', 'resolution_note' => 'ddaqx xong', 'resolved_at' => now()]);
        $ticket->logs()->create(['from_status' => 'in_progress', 'to_status' => 'resolved', 'user_id' => $this->staff->id]);
        $ticket->repairAttachments()->create(['attachment_type' => 'repair', 'path' => 'test.png',
            'original_name' => 'test.png', 'uploaded_by_id' => $this->staff->id]);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/admin/tickets/$ticket->id/close")->assertOk();
    }

    public function test_completion_requires_real_steps_check_and_photo_even_when_progress_has_an_image(): void
    {
        $ticket = $this->unlistedPrinter();
        $route = "/api/staff/tickets/$ticket->id/status";
        Sanctum::actingAs($this->staff);
        $this->postJson($route, ['status' => 'in_progress'])->assertJsonValidationErrors('note');
        $this->postJson($route, ['status' => 'in_progress', 'note' => 'Đang kiểm tra Wi-Fi'])
            ->assertOk()->assertJsonPath('data.status', 'in_progress');
        $photo = ['attachments' => [UploadedFile::fake()->image('photo.png')]];
        foreach (['resolved', 'in_progress'] as $status) {
            $this->postJson($route, ['status' => $status, 'note' => 'ddaqx xong'] + $photo)
                ->assertUnprocessable()->assertJsonValidationErrors(['knowledge_steps', 'knowledge_check']);
        }
        $result = ['status' => 'resolved', 'knowledge_steps' => 'Chọn lại mạng cho máy in', 'knowledge_check' => 'In được trang thử'];
        $this->postJson($route, $result)->assertJsonValidationErrors('attachments');
        foreach (['ddaqx xong', 'Đã xử lý xong!', '     ', '......'] as $empty) {
            $this->postJson($route, ['knowledge_steps' => $empty] + $result + $photo)
                ->assertJsonValidationErrors('knowledge_steps');
        }
        $this->postJson($route, ['knowledge_check' => 'Đã xong'] + $result + $photo)
            ->assertJsonValidationErrors('knowledge_check');
        $this->assertSame('in_progress', $ticket->refresh()->status);
        $this->assertNull($ticket->resolution_note);
        $this->assertSame(1, $ticket->logs()->count());
        $this->assertFalse($ticket->repairAttachments()->exists());
        $this->assertDatabaseCount('knowledge_guides', 0);
    }

    public function test_legacy_note_only_closure_in_empty_room_is_saved_and_can_be_completed_afterwards(): void
    {
        $ticket = $this->unlistedPrinter();
        $this->closeLegacyPrinter($ticket);
        $guide = KnowledgeGuide::where('source', 'ticket')->where('source_id', $ticket->id)->sole();
        $this->assertSame('needs_details', $guide->status);
        $this->assertNull($guide->equipment_id);
        $this->assertSame([], $guide->steps);
        $this->assertStringContainsString('ddaqx xong', $guide->original);
        $room = '/customer/knowledge?room_id='.$ticket->room_id;
        $this->actingAs($this->student, 'web')->get($room)->assertOk()->assertSee($ticket->title)
            ->assertSee('Cần bổ sung')->assertDontSee('ddaqx xong')->assertDontSee('Báo cáo cá nhân');
        $this->get('/customer/knowledge')->assertOk()->assertSee($ticket->ticket_number);
        $this->get($room.'&q=may+in+wifi')->assertOk()->assertSee($ticket->ticket_number);
        $this->get('/customer/ticket-detail?ticket='.$ticket->id)->assertOk()->assertSee('Cần bổ sung');
        $this->actingAs(User::factory()->create(['role' => 'teacher']))->get($room)
            ->assertOk()->assertDontSee($ticket->title)->assertDontSee('ddaqx xong');
        $this->actingAs($this->admin)->get('/admin/pages/knowledge?state=needs_details')->assertOk()->assertSee($ticket->title);
        $this->get('/admin/pages/knowledge?review='.$guide->id)->assertOk()->assertSee('ddaqx xong');
        $this->postJson('/knowledge/guides/'.$guide->id, ['action' => 'publish'])->assertConflict();
        $url = '/knowledge/guides/'.$guide->id.'/details';
        $steps = ['knowledge_steps' => "Chọn Wi-Fi\nChọn mạng", 'knowledge_check' => 'In trang thử thành công'];
        $this->actingAs($this->student)->postJson($url, $steps)->assertForbidden();
        $other = User::factory()->create(['role' => 'staff', 'is_system_admin' => true]);
        $other->campuses()->attach($ticket->campus_id);
        $this->actingAs($other)->postJson($url, $steps)->assertForbidden();
        $this->get('/staff/knowledge?room_id='.$ticket->room_id)->assertOk()->assertDontSee($ticket->ticket_number);
        $this->actingAs($this->staff)->get('/staff/ticket-detail?ticket='.$ticket->id)->assertOk()->assertSee('Bổ sung cách khắc phục');
        $this->postJson($url, ['equipment_id' => $this->device->id] + $steps)->assertUnprocessable();
        $this->post($url, $steps)->assertRedirect();
        $this->assertSame('needs_details', $guide->refresh()->status);
        $this->assertCount(2, $guide->steps);
        $this->actingAs($this->admin)->post('/knowledge/devices', [
            'room_id' => $ticket->room_id, 'category_id' => $ticket->category_id, 'name' => 'Máy in 01',
        ])->assertRedirect();
        $machine = $ticket->room->equipment()->sole();
        $this->assertNull($guide->refresh()->equipment_id);
        $this->post($url, ['equipment_id' => $machine->id])->assertRedirect();
        $this->assertSame('in_review', $guide->refresh()->status);
        $this->assertSame('closed', $ticket->refresh()->status);
        $this->assertSame('ddaqx xong', $ticket->resolution_note);
        $this->postJson($url, $steps)->assertConflict();
        $this->post('/knowledge/guides/'.$guide->id, [
            'action' => 'publish', 'safe' => 1, 'title' => 'Máy in mất Wi-Fi', 'conditions' => 'Có màn hình chọn mạng',
            'steps' => "Chọn Wi-Fi\nChọn mạng", 'verification' => 'In được trang thử',
        ])->assertRedirect();
        $this->actingAs($this->student)->get($room)->assertSee('Máy in mất Wi-Fi')->assertDontSee('Cần bổ sung');
        $this->assertDatabaseCount('knowledge_guides', 1);
    }

    public function test_steps_are_retained_before_device_registration_and_reopening_cancels_them(): void
    {
        $ticket = $this->unlistedPrinter();
        $this->actingAs($this->staff)->get('/staff/ticket-detail?ticket='.$ticket->id)
            ->assertOk()->assertSee('name="knowledge_steps"', false)->assertSee('Gửi kết quả hoàn thành')->assertSee('Lưu tiến độ');
        Sanctum::actingAs($this->staff);
        $this->postJson("/api/staff/tickets/$ticket->id/status", [
            'status' => 'resolved', 'knowledge_steps' => 'Kiểm tra hàng đợi in', 'knowledge_check' => 'Đã in được',
            'attachments' => [UploadedFile::fake()->image('photo.png')],
        ])->assertOk()->assertJsonPath('data.resolution_note', "Kiểm tra hàng đợi in\nĐã in được");
        $this->assertSame('pending_ticket', KnowledgeGuide::sole()->status);
        $this->assertSame("Kiểm tra hàng đợi in\nĐã in được", KnowledgeGuide::sole()->original);
        $this->actingAs($this->staff, 'web')->get('/staff/ticket-detail?ticket='.$ticket->id)
            ->assertOk()->assertSee('Kiểm tra hàng đợi in')->assertSee('Đã in được')->assertDontSee('Gửi kết quả hoàn thành');
        $this->getJson("/api/tickets/$ticket->id")->assertOk()->assertJsonPath('data.resolution_note', "Kiểm tra hàng đợi in\nĐã in được");
        Sanctum::actingAs($this->student);
        foreach (['/api/tickets', '/api/customer/tickets', '/api/customer/dashboard', "/api/tickets/$ticket->id", "/api/tickets/$ticket->id/logs"] as $url) {
            $this->assertStringNotContainsString('Kiểm tra hàng đợi in', json_encode($this->getJson($url)->assertOk()->json(), JSON_UNESCAPED_UNICODE), $url);
        }
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/admin/tickets/$ticket->id/close")->assertOk();
        $source = KnowledgeGuide::sole();
        $this->assertSame('needs_details', $source->status);
        $this->assertSame(['Kiểm tra hàng đợi in'], $source->steps);
        $this->actingAs($this->staff, 'web')->get('/staff/ticket-detail?ticket='.$ticket->id)
            ->assertOk()->assertSee('Chờ xác nhận thiết bị')->assertSee('Kiểm tra hàng đợi in')->assertDontSee('Bổ sung cách khắc phục');
        $this->actingAs($this->staff, 'web')->postJson('/knowledge/guides/'.$source->id.'/details', [
            'knowledge_steps' => 'Thay đổi thao tác sau khi đóng',
        ])->assertConflict();
        $this->get('/staff/knowledge?room_id='.$ticket->room_id)->assertOk()
            ->assertSee('Chờ xác nhận thiết bị')->assertDontSee('Bổ sung cách sửa');
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/admin/tickets/$ticket->id/reopen", ['note' => 'Lỗi tái diễn'])->assertOk();
        $this->assertSame('withdrawn', $source->refresh()->status);
        $this->artisan('knowledge:sync-closed')->assertSuccessful();
        $this->assertDatabaseCount('knowledge_guides', 1);
    }

    public function test_printer_repair_flows_from_one_staff_submission_to_room_search_and_chat_until_reopened(): void
    {
        $ticket = $this->unlistedPrinter();
        $ticket->update(['room_id' => $this->room->id, 'status' => 'assigned']);
        $route = "/api/staff/tickets/$ticket->id/status";
        $roomUrl = '/customer/knowledge?room_id='.$ticket->room_id.'&q=may+in+wifi';
        $reader = User::factory()->create(['role' => 'teacher']);
        $steps = "Mở danh sách mạng trên máy in\nChọn lại mạng Wi-Fi của phòng";
        $check = 'Máy in đã in được trang thử';
        $title = 'Máy in mất kết nối Wi-Fi trong phòng học';

        Sanctum::actingAs($this->staff);
        $this->postJson($route, ['status' => 'in_progress', 'note' => 'Đang kiểm tra máy in'])->assertOk();
        $this->assertDatabaseCount('knowledge_guides', 0);
        $result = ['status' => 'resolved', 'knowledge_steps' => $steps, 'knowledge_check' => $check];
        $this->post($route, $result + ['attachments' => [UploadedFile::fake()->image('printer.png')]],
            ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->postJson($route, $result + ['attachments' => [UploadedFile::fake()->image('duplicate.png')]])
            ->assertUnprocessable();
        $this->assertSame(1, $ticket->repairAttachments()->count());
        $source = KnowledgeGuide::sole();
        $this->assertSame('pending_ticket', $source->status);
        $this->assertSame(explode("\n", $steps), $source->steps);
        $this->assertSame($check, $source->verification);
        $this->assertNull($source->equipment_id);

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/admin/tickets/$ticket->id/close")->assertOk();
        $this->assertTrue($source->refresh()->waitingForDevice());
        $this->actingAs($this->admin, 'web')->post('/knowledge/devices', [
            'room_id' => $ticket->room_id, 'category_id' => $ticket->category_id, 'name' => 'Máy in H302',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $printer = $ticket->room->equipment()->where('category_id', $ticket->category_id)->sole();
        $review = '/knowledge/guides/'.$source->id;
        $this->post($review.'/details', ['equipment_id' => $printer->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('in_review', $source->refresh()->status);
        $this->actingAs($reader, 'web')->get($roomUrl)->assertOk()->assertDontSee($ticket->title)->assertDontSee($check);
        $this->actingAs($this->admin, 'web')->post($review, [
            'action' => 'publish', 'safe' => '1', 'title' => $title, 'conditions' => 'Máy in có màn hình chọn mạng',
            'steps' => implode("\n", $source->steps), 'verification' => $source->verification,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('published', $source->refresh()->status);
        $this->actingAs($reader, 'web')->get($roomUrl)->assertOk()->assertSee($title)->assertDontSee($ticket->ticket_number);
        $this->get($roomUrl.'&equipment_id='.$printer->id)->assertOk()->assertSee($title);
        $this->get($this->url())->assertOk()->assertDontSee($title);
        $this->post('/knowledge/attempts', ['guide_id' => $source->id, 'equipment_id' => $printer->id, 'confirmed' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();
        $attempt = KnowledgeAttempt::sole();
        $viewer = $roomUrl.'&equipment_id='.$printer->id.'&attempt='.$attempt->id;
        $this->get($viewer)->assertOk()->assertSee($source->steps[0])->assertDontSee($source->steps[1]);
        $this->post('/knowledge/attempts/'.$attempt->id, ['step' => 1, 'result' => 'next'])->assertRedirect();
        $this->get($viewer)->assertOk()->assertSee($source->steps[1])->assertSee($check);

        config(['services.chat_assistant' => 'gemini', 'services.gemini.key' => 'test-only']);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [
            ['text' => json_encode(['reply' => 'Hãy mở hướng dẫn cho máy in có màn hình chọn mạng.'])],
        ]]]]])]);
        Sanctum::actingAs($reader);
        $chat = $this->postJson('/api/chat/assistant')->assertSuccessful()->json('data.id');
        $messages = "/api/chat/conversations/$chat/messages";
        $this->postJson($messages, ['body' => 'Xác nhận phòng H302.'])->assertCreated();
        $this->postJson($messages, ['body' => 'Máy in mất kết nối Wi-Fi'])->assertCreated()
            ->assertJsonPath('assistant.metadata.knowledge.guide_id', $source->id)
            ->assertJsonPath('assistant.metadata.knowledge.equipment_id', $printer->id);
        Http::assertSent(fn ($r) => str_contains(json_encode($r['contents'], JSON_UNESCAPED_UNICODE), $source->conditions));
        Http::assertNotSent(fn ($r) => str_contains(json_encode($r['contents'], JSON_UNESCAPED_UNICODE), $source->steps[0]));

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/admin/tickets/$ticket->id/reopen", ['note' => 'Lỗi máy in tái diễn'])->assertOk();
        $this->assertSame('withdrawn', $source->refresh()->status);
        $this->actingAs($reader, 'web')->get($roomUrl)->assertOk()->assertDontSee($title);
        $this->get($viewer)->assertDontSee($source->steps[1]);
        $this->assertArrayNotHasKey('guide_id', app(KnowledgeChat::class)->context(
            ['location' => ['room_id' => $ticket->room_id]], 'Máy in mất kết nối Wi-Fi'
        ));
        $this->assertDatabaseCount('knowledge_guides', 1);
    }

    public function test_chat_does_not_assume_a_single_room_device_for_another_or_unclear_category(): void
    {
        $guide = $this->guide();
        $chat = app(KnowledgeChat::class);
        $location = ['location' => ['room_id' => $this->room->id]];
        foreach (['Máy in không nhận HDMI', 'Không nhận HDMI', '...!!!', 'Không phải máy chiếu không nhận HDMI'] as $body) {
            $options = $chat->context($location, $body);
            $this->assertArrayNotHasKey('guide_id', $options, $body);
            $this->assertSame($this->device->id, $options['devices'][0]['id']);
        }
        $this->assertSame($guide->id, $chat->context($location, 'May chieu khong nhan HDMI')['guide_id'] ?? null);
        $this->assertSame($guide->id, $chat->context($location, 'Epson số 01 không nhận HDMI')['guide_id'] ?? null);
    }

    public function test_chat_does_not_recommend_on_a_negated_device_or_just_a_category_match(): void
    {
        $this->guide();
        $chat = app(KnowledgeChat::class);
        $location = ['location' => ['room_id' => $this->room->id]];
        foreach (['Không phải Epson số 01, máy in không nhận HDMI.', 'Máy chiếu', 'Máy chiếu không lên nguồn'] as $body) {
            $this->assertArrayNotHasKey('guide_id', $chat->context($location, $body), $body);
        }
    }

    public function test_intermittent_network_or_picture_is_not_a_short_circuit_but_other_warnings_still_apply(): void
    {
        $guide = $this->guide();
        $guide->update(['title' => 'Tín hiệu HDMI chập chờn']);
        $this->actingAs($this->student)->get($this->url().'&q='.urlencode('HDMI chập chờn'))
            ->assertOk()->assertSee($guide->title)->assertDontSee('Dừng tự xử lý');
        $this->get($this->url().'&q='.urlencode('Mạng chập chờn'))->assertOk()->assertDontSee('Dừng tự xử lý');
        foreach (['HDMI chập chờn, có mùi khét', 'Mạng chập chờn, nghi chập điện', 'Điện chập chờn', 'HDMI bị chập'] as $query) {
            $this->get($this->url().'&q='.urlencode($query))->assertOk()->assertSee('Dừng tự xử lý')->assertDontSee($guide->title);
        }
    }

    public function test_rewrite_keeps_the_device_button_label_and_connector_in_their_original_steps(): void
    {
        $draft = $this->guide('in_review');
        $original = ['bấm source trên remote máy chiếu', 'chọn hdmi 1'];
        $draft->update(['steps' => $original]);
        config(['services.gemini.key' => 'test-only']);
        $sequence = Http::sequence();
        $valid = ['Nhấn nút Source trên điều khiển máy chiếu.', 'Chọn cổng HDMI 1.'];
        foreach ([
            ['Bấm nút Nguồn trên điều khiển máy chiếu.', 'Chọn cổng HDMI 1.'],
            ['Nhấn nút Source.', 'Chọn cổng VGA 1.'],
            ['Nhấn nút Power.', 'Chọn cổng HDMI 1.'],
            $valid,
        ] as $steps) {
            $sequence->push(['candidates' => [['content' => ['parts' => [['text' => json_encode(['steps' => $steps])]]]]]]);
        }
        Http::fake(['generativelanguage.googleapis.com/*' => $sequence]);
        $url = '/knowledge/guides/'.$draft->id;
        $this->actingAs($this->admin);
        for ($i = 0; $i < 3; $i++) {
            $this->postJson($url, ['action' => 'rewrite'])->assertUnprocessable()->assertJsonValidationErrors('steps');
            $this->assertSame($original, $draft->refresh()->steps);
        }
        $this->postJson($url, ['action' => 'rewrite'])->assertRedirect();
        $this->assertSame($valid, $draft->refresh()->steps);
        $this->assertSame('in_review', $draft->status);
    }

    public function test_ai_rewrite_keeps_switch_order_and_direct_negation_even_if_port_numbers_match(): void
    {
        $draft = $this->guide('in_review');
        $original = ['tắt rồi bật lại Wi-Fi', 'không bấm nút Power', 'chọn HDMI 1'];
        $draft->update(['steps' => $original]);
        $accepted = ['Tắt Wi-Fi rồi bật lại.', 'Không nhấn nút Power.', 'Chọn cổng HDMI 1.'];
        $sequence = Http::sequence();
        foreach ([
            ['Bật rồi tắt Wi-Fi.', $accepted[1], $accepted[2]],
            [$accepted[0], 'Nhấn nút Power.', $accepted[2]],
            [$accepted[0], $accepted[1], 'Không chọn cổng HDMI 1.'],
            $accepted,
        ] as $steps) {
            $sequence->push(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [
                ['text' => json_encode(['steps' => $steps])],
            ]]]]]);
        }
        config(['services.gemini.key' => 'test-only']);
        Http::fake(['generativelanguage.googleapis.com/*' => $sequence]);
        $this->actingAs($this->admin);
        $url = '/knowledge/guides/'.$draft->id;
        for ($i = 0; $i < 3; $i++) {
            $response = $this->postJson($url, ['action' => 'rewrite']);
            $this->assertSame($original, $draft->refresh()->steps);
            $response->assertUnprocessable()->assertJsonValidationErrors('steps');
        }
        $this->postJson($url, ['action' => 'rewrite'])->assertRedirect();
        $this->assertSame($accepted, $draft->refresh()->steps);
        $this->assertSame('in_review', $draft->status);
        Http::assertSentCount(4);
    }

    public function test_rewrite_reports_unchanged_text_honestly_and_rejects_changed_port_numbers(): void
    {
        $draft = $this->guide('in_review');
        $original = ['bấm source trên remote máy chiếu', 'chọn hdmi 1'];
        $draft->update(['steps' => $original]);
        config(['services.gemini.key' => 'test-only']);
        $sequence = Http::sequence();
        foreach ([$original, ['Nhấn nút Source.', 'Chọn HDMI 2.'], ['Nhấn nút Source.', 'Chọn HDMI 1.']] as $steps) {
            $sequence->push(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [
                ['text' => json_encode(['steps' => $steps])],
            ]]]]]);
        }
        Http::fake(['generativelanguage.googleapis.com/*' => $sequence]);
        $url = '/knowledge/guides/'.$draft->id;
        $this->actingAs($this->admin)->post($url, ['action' => 'rewrite'])->assertRedirect()
            ->assertSessionHas('notice', fn ($notice) => str_contains($notice, 'không thay đổi'));
        $this->assertSame($original, $draft->refresh()->steps);
        $this->postJson($url, ['action' => 'rewrite'])->assertUnprocessable()->assertJsonValidationErrors('steps');
        $this->assertSame($original, $draft->refresh()->steps);
        $this->post($url, ['action' => 'rewrite'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['Nhấn nút Source.', 'Chọn HDMI 1.'], $draft->refresh()->steps);
        $this->assertSame('in_review', $draft->status);
    }

    public function test_rewrite_rejects_an_object_in_place_of_an_array_even_with_numbered_keys(): void
    {
        $guide = $this->guide('draft');
        $original = $guide->steps;
        config(['services.gemini.key' => 'test-only']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [
            ['text' => '{"steps":{"0":"Bấm Source","1":"Chọn HDMI 1"}}'],
        ]]]]])]);
        $this->actingAs($this->admin)->postJson('/knowledge/guides/'.$guide->id, ['action' => 'rewrite'])
            ->assertUnprocessable()->assertJsonValidationErrors('steps');
        $this->assertSame($original, $guide->refresh()->steps);
    }

    public function test_chat_rechecks_the_target_device_before_linking_a_shared_guide_after_ai_returns(): void
    {
        $guide = $this->guide();
        $guide->update(['compatible' => true]);
        $room = $this->room->building->rooms()->create(['code' => 'H303', 'name' => 'Phòng H303']);
        $target = $room->equipment()->create(['name' => 'Epson 2', 'category_id' => $this->device->category_id]);
        $chat = app(KnowledgeChat::class);
        $context = $chat->context(['location' => ['room_id' => $room->id]], 'Máy chiếu không nhận HDMI');
        $this->assertSame($guide->id, $context['guide_id']);
        $this->assertSame($target->id, $context['equipment_id']);
        $target->update(['status' => 'retired']);
        $meta = $chat->metadata($context, 'Kiểm tra đầu vào.');
        $this->assertArrayNotHasKey('guide_id', $meta['knowledge'] ?? []);
        $this->assertArrayNotHasKey('equipment_id', $meta['knowledge'] ?? []);
        $this->assertEmpty($meta['knowledge']['devices'] ?? []);
    }

    public function test_chat_disambiguates_room_devices_without_guessing_between_two_projectors(): void
    {
        $guide = $this->guide();
        $chat = app(KnowledgeChat::class);
        $location = ['location' => ['room_id' => $this->room->id]];
        $this->room->equipment()->create(['name' => 'Canon', 'category_id' => Category::where('name', 'Máy in')->sole()->id]);
        $this->assertSame($guide->id, $chat->context($location, 'May chieu khong nhan HDMI')['guide_id'] ?? null);
        $this->assertArrayNotHasKey('guide_id', $chat->context($location, 'Không nhận HDMI'));
        $this->room->equipment()->create(['name' => 'Epson số 010', 'category_id' => $this->device->category_id]);
        $this->assertArrayNotHasKey('guide_id', $chat->context($location, 'Máy chiếu không nhận HDMI'));
        $this->assertArrayNotHasKey('guide_id', $chat->context($location, 'Máy chiếu không nhận HDMI Epson số 011'));
        $this->assertSame($guide->id, $chat->context($location, 'Máy chiếu không nhận HDMI Epson số 01')['guide_id'] ?? null);
        $this->device->update(['name' => 'Máy chiếu']);
        $this->assertArrayNotHasKey('guide_id', $chat->context($location, 'Máy chiếu không nhận HDMI'));
    }

    public function test_repair_import_is_idempotent_and_skips_overdue_closures(): void
    {
        $ticket = $this->unlistedPrinter();
        $ticket->update(['status' => 'closed', 'resolution_note' => 'ddaqx xong', 'resolved_at' => now(), 'closed_at' => now()]);
        $ticket->logs()->create(['from_status' => 'in_progress', 'to_status' => 'closed', 'user_id' => $this->admin->id]);
        $this->artisan('knowledge:sync-closed')->assertSuccessful();
        $this->assertDatabaseCount('knowledge_guides', 0);
        $ticket->logs()->create(['from_status' => 'in_progress', 'to_status' => 'resolved', 'user_id' => $this->staff->id]);
        $ticket->logs()->create(['from_status' => 'resolved', 'to_status' => 'closed', 'user_id' => $this->admin->id]);
        $ticket->repairAttachments()->create(['attachment_type' => 'repair', 'path' => 'test.png',
            'original_name' => 'test.png', 'uploaded_by_id' => $this->staff->id]);
        $this->artisan('knowledge:sync-closed --ticket=KB-PRINTER')->assertSuccessful();
        $this->artisan('knowledge:sync-closed')->assertSuccessful();
        $this->assertDatabaseCount('knowledge_guides', 1);
        $this->assertDatabaseHas('knowledge_guides', ['author_id' => $this->staff->id, 'status' => 'needs_details', 'source_id' => $ticket->id]);
    }

    public function test_ticket_needs_staff_evidence_and_manager_close_before_review(): void
    {
        $ticket = Ticket::create(['ticket_number' => 'TEST-KB', 'campus_id' => $this->room->building->campus_id,
            'room_id' => $this->room->id, 'category_id' => $this->device->category_id,
            'assigned_to_id' => $this->staff->id, 'reporter_name' => 'Thử nghiệm', 'status' => 'in_progress',
            'title' => 'Máy chiếu không nhận HDMI', 'description' => 'Nội dung riêng']);
        $ticket->schedules()->create(['staff_id' => $this->staff->id, 'created_by_id' => $this->admin->id,
            'status' => 'acknowledged', 'starts_at' => now(), 'ends_at' => now()->addHour(), 'acknowledged_at' => now()]);
        $this->actingAs($this->staff)->get('/staff/ticket-detail?ticket='.$ticket->id)->assertSee('Epson số 01');
        Sanctum::actingAs($this->staff);
        $fields = ['status' => 'resolved', 'note' => 'Đã kiểm tra', 'equipment_id' => $this->device->id,
            'knowledge_steps' => "Nhấn nút Source\nChọn HDMI 1", 'knowledge_check' => 'Hình ảnh ổn định',
            'attachments' => [UploadedFile::fake()->createWithContent('test.png', file_get_contents(public_path('shared/images/helpdesk-logo.png')))]];
        $route = "/api/staff/tickets/$ticket->id/status";
        $this->postJson($route, ['equipment_id' => 99999] + $fields)->assertUnprocessable();
        $this->postJson($route, $fields)->assertOk();
        $this->assertDatabaseMissing('knowledge_guides', ['status' => 'in_review']);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/admin/tickets/$ticket->id/close")->assertOk();
        $this->assertDatabaseHas('knowledge_guides', ['status' => 'in_review', 'source_id' => $ticket->id, 'source' => 'ticket']);
        $this->postJson("/api/admin/tickets/$ticket->id/reopen", ['note' => 'Lỗi tái diễn'])->assertOk();
        $this->assertDatabaseMissing('knowledge_guides', ['status' => 'in_review']);
    }

    public function test_confirmed_chat_can_save_an_identified_step_without_inventing_equipment(): void
    {
        $ticket = $this->unlistedPrinter();
        config(['services.chat_assistant' => 'gemini', 'services.gemini.key' => 'fake']);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [
            ['text' => json_encode(['reply' => 'Chọn đúng hàng đợi in.'])],
        ]]]]])]);
        Sanctum::actingAs($this->student);
        $id = $this->postJson('/api/chat/assistant')->assertSuccessful()->json('data.id');
        $path = '/api/chat/conversations/'.$id;
        $this->postJson($path.'/messages', ['body' => 'Xác nhận phòng H304.'])->assertCreated();
        $answer = $this->postJson($path.'/messages', ['body' => 'Máy in không nhận lệnh'])->assertCreated()
            ->assertJsonPath('assistant.metadata.knowledge.room_id', $ticket->room_id);
        $data = ['status' => 'RESOLVED', 'knowledge_message' => $answer->json('assistant.id'),
            'knowledge_category' => $ticket->category_id, 'knowledge_line' => 0];
        $this->postJson($path.'/close', ['knowledge_category' => 99999] + $data)->assertUnprocessable();
        $this->postJson($path.'/close', $data)->assertOk();
        $guide = KnowledgeGuide::sole();
        $this->assertSame('needs_details', $guide->status);
        $this->assertNull($guide->equipment_id);
        $this->assertSame(['Chọn đúng hàng đợi in.'], $guide->steps);
        $device = $ticket->room->equipment()->create(['name' => 'Máy in số 1', 'category_id' => $ticket->category_id]);
        $this->actingAs($this->admin, 'web')->post('/knowledge/guides/'.$guide->id.'/details', ['equipment_id' => $device->id])->assertRedirect();
        $this->assertSame('in_review', $guide->refresh()->status);
    }

    public function test_chat_with_partial_inventory_keeps_the_real_step_and_excludes_the_ticket_receipt_correction(): void
    {
        config(['services.chat_assistant' => 'gemini', 'services.gemini.key' => 'test-only']);
        $answer = fn (string $reply) => ['candidates' => [['content' => ['parts' => [
            ['text' => json_encode(['reply' => $reply])],
        ]]]]];
        Http::fake(['*' => Http::sequence()->push($answer('Bạn gặp sự cố gì?'))
            ->push($answer('Chọn đúng hàng đợi in.'))->push($answer('Tôi đã tạo phiếu cho bạn.'))]);
        $printer = Category::where('name', 'Máy in')->sole();
        $id = $this->actingAs($this->student)->postJson('/api/chat/assistant')->assertCreated()->json('data.id');
        $path = "/api/chat/conversations/$id";
        $this->postJson("$path/messages", ['body' => 'Xác nhận phòng H302.'])->assertCreated();
        $help = $this->postJson("$path/messages", ['body' => 'Máy in không nhận lệnh.'])->assertCreated()->json('assistant.id');
        $reply = $this->postJson("$path/messages", ['body' => 'Có cần tạo phiếu không?'])->assertCreated();
        $this->assertStringContainsString('chưa gửi phiếu', $reply->json('assistant.body'));
        $this->getJson("$path/knowledge")->assertOk()->assertJsonPath('data.steps', [
            ['message_id' => $help, 'line' => 0, 'text' => 'Chọn đúng hàng đợi in.'],
        ])->assertJsonFragment(['id' => $printer->id, 'name' => 'Máy in']);
        $this->postJson("$path/close", ['status' => 'RESOLVED', 'knowledge_message' => $help,
            'knowledge_line' => 0, 'knowledge_category' => $printer->id])->assertOk();
        $guide = KnowledgeGuide::sole();
        $this->assertSame('needs_details', $guide->status);
        $this->assertSame($printer->id, $guide->category_id);
        $this->assertNull($guide->equipment_id);
        $this->assertSame(['Chọn đúng hàng đợi in.'], $guide->steps);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_confirmed_chat_retrieves_approved_context_and_only_selected_success_creates_a_draft(): void
    {
        $guide = $this->guide();
        config(['services.chat_assistant' => 'gemini', 'services.gemini.key' => 'test-only']);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [
            ['text' => json_encode(['reply' => 'Chọn chế độ trình chiếu trên máy tính.'])],
        ]]]]])]);
        Sanctum::actingAs($this->student);
        $chat = $this->postJson('/api/chat/assistant')->assertSuccessful()->json('data.id');
        $path = '/api/chat/conversations/'.$chat;
        $this->postJson($path.'/messages', ['body' => 'Xác nhận phòng H302.'])->assertCreated();
        $response = $this->postJson($path.'/messages', ['body' => 'Máy chiếu không nhận HDMI'])->assertCreated()
            ->assertJsonPath('assistant.metadata.knowledge.guide_id', $guide->id);
        Http::assertSent(fn ($r) => str_contains(json_encode($r['contents'], JSON_UNESCAPED_UNICODE), 'Có nút Source'));
        $fields = ['status' => 'RESOLVED', 'knowledge_message' => $response->json('assistant.id'),
            'knowledge_device' => $this->device->id, 'knowledge_line' => 0];
        $this->postJson($path.'/close', ['knowledge_message' => 99999] + $fields)->assertUnprocessable();
        $this->postJson($path.'/close', $fields)->assertOk();
        $this->assertDatabaseHas('knowledge_guides', ['status' => 'in_review', 'source' => 'chat', 'source_id' => $chat]);
        $this->assertDatabaseCount('knowledge_guides', 2);
    }

    public function test_room_picker_and_handoff_render_each_role_and_bind_equipment(): void
    {
        $guide = $this->guide();
        $draft = $this->guide('in_review', 44);
        $this->room->equipment()->create(['name' => 'Máy chiếu Epson 02', 'category_id' => $this->device->category_id]);
        $this->room->equipment()->create(['name' => 'Máy tính giảng viên', 'category_id' => Category::create(['name' => 'Máy tính', 'color' => '#334455'])->id]);
        $this->actingAs($this->student)->post('/knowledge/attempts', ['guide_id' => $guide->id, 'equipment_id' => $this->device->id, 'confirmed' => 1]);
        $attempt = KnowledgeAttempt::firstOrFail();
        $this->post('/knowledge/attempts/'.$attempt->id, ['step' => 1, 'result' => 'next'])->assertRedirect();
        foreach (['success', 'failed', 'skip'] as $result) {
            KnowledgeAttempt::create([
                'guide_id' => $guide->id, 'user_id' => $this->student->id,
                'room_id' => $this->room->id, 'equipment_id' => $this->device->id,
                'snapshot' => ['title' => $guide->title, 'steps' => $guide->steps],
                'tried' => 1, 'result' => $result,
            ]);
        }
        $this->assertDatabaseCount('tickets', 0);
        $printer = $this->unlistedPrinter();
        $finish = $this->actingAs($this->staff, 'web')->get('/staff/ticket-detail?ticket='.$printer->id)->assertOk();
        if ($dir = getenv('KB_BROWSER_FIXTURES')) {
            file_put_contents($dir.'/finish.html', $finish->getContent());
        }
        $this->closeLegacyPrinter($printer);
        $incomplete = $printer->knowledgeSources()->sole();
        $pages = [
            'history' => [$this->student, '/customer/knowledge?room_id='.$printer->room_id, 'Cần bổ sung'],
            'closed' => [$this->student, '/customer/ticket-detail?ticket='.$printer->id, 'Cần bổ sung'],
            'complete' => [$this->staff, '/staff/ticket-detail?ticket='.$printer->id, 'Bổ sung cách khắc phục'],
            'incomplete' => [$this->admin, '/admin/pages/knowledge?review='.$incomplete->id, 'Đăng ký thiết bị'],
            'user' => [$this->student, $this->url(), 'Đã khắc phục tại phòng này'],
            'step' => [$this->student, $this->url().'&attempt='.$attempt->id, 'Chọn HDMI 1'],
            'staff' => [$this->staff, '/staff/knowledge?room_id='.$this->room->id, $guide->title],
            'admin' => [$this->admin, '/admin/pages/knowledge?room_id='.$this->room->id, 'Thêm thiết bị'],
            'review' => [$this->admin, '/admin/pages/knowledge?review='.$draft->id, 'Đối chiếu nguồn'],
            'published-list' => [$this->admin, '/admin/pages/knowledge?state=published', $guide->title],
            'published-detail' => [$this->admin, '/admin/pages/knowledge?state=published&review='.$guide->id, 'Đối chiếu nguồn'],
            'portal' => [$this->student, '/customer/portal?knowledge_attempt='.$attempt->id, 'Nhấn nút Source'],
            'staff-portal' => [$this->staff, '/customer/portal', 'Báo cáo sự cố'],
            'staff-notifications' => [$this->staff, '/customer/notifications', 'Thông báo của tôi'],
            'staff-index' => [$this->staff, '/staff/index', 'Công việc'],
            'staff-schedule' => [$this->staff, '/staff/schedule', 'Lịch làm việc'],
            'staff-inbox' => [$this->staff, '/staff/notifications', 'Thông báo'],
            'staff-reports' => [$this->staff, '/customer/tickets', 'Phiếu sự cố của tôi'],
            'staff-customer-index' => [$this->staff, '/customer/index', 'Tổng phiếu đã gửi'],
        ];
        foreach ($pages as $name => [$user, $url, $label]) {
            $response = $this->actingAs($user, 'web')->get($url)->assertOk()->assertSee($label);
            if ($dir = getenv('KB_BROWSER_FIXTURES')) {
                file_put_contents($dir.'/'.$name.'.html', $response->getContent());
            }
        }
        $this->assertDatabaseCount('tickets', 1);
        Sanctum::actingAs($this->student);
        $fields = ['title' => $guide->title, 'description' => 'Đã thử nút Source', 'room_id' => $this->room->id,
            'room_code' => $this->room->code, 'category_id' => $this->device->category_id, 'equipment_id' => $this->device->id];
        $this->postJson('/api/tickets', ['equipment_id' => 8888] + $fields)->assertUnprocessable();
        $this->postJson('/api/tickets', $fields)->assertSuccessful();
        $this->assertDatabaseHas('tickets', ['equipment_id' => $this->device->id, 'reporter_id' => $this->student->id]);
    }

    public function test_room_overview_lists_only_local_evidence_in_bounded_queries(): void
    {
        $guide = $this->guide();
        $guide->update(['compatible' => true]);
        for ($i = 0; $i < 18; $i++) {
            $this->room->equipment()->create(['name' => 'Máy chiếu '.$i, 'category_id' => $this->device->category_id]);
        }
        $this->actingAs($this->student);
        \DB::enableQueryLog();
        $page = $this->get('/customer/knowledge?room_id='.$this->room->id)->assertOk();
        $queries = collect(\DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'knowledge_guides'));
        \DB::disableQueryLog();
        $this->assertSame(1, substr_count($page->getContent(), $guide->title));
        $this->assertLessThanOrEqual(3, $queries->count());
        $this->get('/admin/pages/room-detail?room='.$this->room->id)->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/pages/room-detail?room='.$this->room->id)->assertOk()->assertSee('Thêm thiết bị');
    }

    public function test_matching_solutions_merge_and_replacement_requires_fresh_approval(): void
    {
        $first = $this->guide('in_review');
        $second = $this->guide('in_review', 43);
        $fields = ['action' => 'publish', 'safe' => 1, 'title' => $first->title, 'steps' => implode("\n", $first->steps),
            'conditions' => $first->conditions, 'verification' => $first->verification];
        $this->actingAs($this->admin)->post('/knowledge/guides/'.$first->id, $fields)->assertRedirect();
        $this->post('/knowledge/guides/'.$second->id, $fields)->assertRedirect();
        $this->assertSame('merged', $second->refresh()->status);
        $this->assertEquals($first->id, $second->merged_into);
        $this->postJson('/knowledge/guides/'.$first->id, ['action' => 'revise'])->assertRedirect();
        $new = KnowledgeGuide::where('version', 2)->sole();
        $this->assertSame('draft', $new->status);
        $this->assertSame('published', $first->refresh()->status);
        $url = '/knowledge/guides/'.$new->id;
        $edited = ['title' => 'Máy chiếu không chạy trình chiếu'] + $fields;
        $this->postJson($url, ['action' => 'submit'] + $edited)->assertRedirect();
        $this->postJson($url, $edited)->assertRedirect();
        $this->assertSame('withdrawn', $first->refresh()->status);
        $this->assertSame('published', $new->refresh()->status);
        $this->assertNotSame($first->title, $new->title);
    }

    public function test_risk_stop_and_out_of_scope_admin_cannot_read_or_approve(): void
    {
        $published = $this->guide();
        $this->actingAs($this->student)->get($this->url().'&q='.urlencode('khói và mùi khét'))->assertSee('Dừng tự xử lý')->assertDontSee($published->title);
        $this->post('/knowledge/assist', ['equipment_id' => $this->device->id, 'q' => 'thiết bị bốc khói'])->assertRedirect();
        Http::assertNothingSent();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_system_admin' => false]))->get('/admin/pages/knowledge')->assertForbidden();
        $this->admin->campuses()->sync([Campus::create(['code' => 'OTHER', 'name' => 'Khác'])->id]);
        $this->actingAs($this->admin)->get('/admin/pages/knowledge?review='.$published->id)->assertNotFound();
        $this->postJson('/knowledge/guides/'.$published->id, ['action' => 'withdraw', 'reason' => 'Phòng khác'])->assertNotFound();
    }

    public function test_unavailable_ai_and_retired_guidance_leave_an_accurate_handoff(): void
    {
        $guide = $this->guide();
        config(['services.gemini.key' => null]);
        Http::fake();
        $this->actingAs($this->student)->post('/knowledge/assist', ['equipment_id' => $this->device->id, 'q' => 'không có HDMI'])
            ->assertSessionHas('notice');
        Http::assertNothingSent();
        $this->post('/knowledge/attempts', ['equipment_id' => $this->device->id, 'guide_id' => $guide->id, 'confirmed' => 1]);
        $attempt = KnowledgeAttempt::firstOrFail();
        $this->post('/knowledge/attempts/'.$attempt->id, ['step' => 1, 'result' => 'next'])->assertRedirect();
        $guide->update(['status' => 'withdrawn']);
        $this->get($this->url().'&attempt='.$attempt->id)->assertOk()->assertSee('Hướng dẫn không còn hiệu lực')
            ->assertDontSee('Chọn HDMI 1')->assertSee('knowledge_attempt='.$attempt->id);
        $this->postJson('/knowledge/attempts/'.$attempt->id, ['step' => 2, 'result' => 'success'])->assertNotFound();
        $this->assertSame('ongoing', $attempt->refresh()->result);
    }

    public function test_knowledge_search_does_not_use_a_blocked_or_unfinished_gemini_result(): void
    {
        $guide = $this->guide();
        config(['services.gemini.key' => 'test-only']);
        $sequence = Http::sequence();
        foreach (['SAFETY', 'MAX_TOKENS', 'STOP'] as $reason) {
            $sequence->push(['candidates' => [['finishReason' => $reason, 'content' => ['parts' => [
                ['text' => json_encode(['guide_id' => $guide->id])],
            ]]]]]);
        }
        Http::fake(['generativelanguage.googleapis.com/*' => $sequence]);
        $fields = ['equipment_id' => $this->device->id, 'q' => 'không nhận HDMI'];
        $this->actingAs($this->student);
        foreach (['SAFETY', 'MAX_TOKENS'] as $reason) {
            $this->post('/knowledge/assist', $fields)->assertSessionHas('notice')
                ->assertSessionMissing('recommendation')->assertSessionMissing('kb_recommendation');
        }
        $this->post('/knowledge/assist', $fields)->assertSessionHas('recommendation', $guide->id);
    }

    public function test_manual_start_after_new_unsuccessful_ai_search_does_not_count_as_ai_assisted(): void
    {
        $guide = $this->guide();
        config(['services.gemini.key' => 'test-only']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode(['guide_id' => $guide->id])]]]]]])
            ->push(['error' => ['message' => 'unavailable']], 503)]);
        $fields = ['equipment_id' => $this->device->id, 'q' => 'không nhận HDMI'];
        $first = $this->actingAs($this->student)->post('/knowledge/assist', $fields)->assertRedirect()
            ->assertSessionHas('recommendation', $guide->id);
        $this->get($first->headers->get('Location'))->assertOk()->assertSee('Trợ lý đề xuất từ kho đã duyệt');
        $second = $this->post('/knowledge/assist', $fields)->assertRedirect()->assertSessionHas('notice');
        $this->get($second->headers->get('Location'))->assertOk()->assertSee('Xem hướng dẫn');
        $this->get($this->url().'&guide='.$guide->id)->assertOk()->assertDontSee('Trợ lý đề xuất từ kho đã duyệt');
        $this->post('/knowledge/attempts', ['equipment_id' => $this->device->id, 'guide_id' => $guide->id, 'confirmed' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse(KnowledgeAttempt::sole()->assisted);
        Http::assertSentCount(2);
    }

    public function test_past_chat_can_submit_the_printer_registered_after_a_category_only_answer(): void
    {
        $room = $this->room->building->rooms()->create(['code' => 'H303', 'name' => 'Phòng H303']);
        $printer = Category::where('name', 'Máy in')->sole();
        config(['services.chat_assistant' => 'gemini', 'services.gemini.key' => 'test-only']);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [
            ['text' => json_encode(['reply' => 'Chọn đúng hàng đợi in.'])],
        ]]]]])]);
        $id = $this->actingAs($this->student)->postJson('/api/chat/assistant')->assertCreated()->json('data.id');
        $url = "/api/chat/conversations/$id";
        $this->postJson("$url/messages", ['body' => 'Xác nhận phòng H303.'])->assertCreated();
        $answer = $this->postJson("$url/messages", ['body' => 'Máy in không nhận lệnh.'])->assertCreated()
            ->assertJsonPath('assistant.metadata.knowledge.devices', [])->json('assistant.id');
        $this->postJson("$url/close", ['status' => 'RESOLVED'])->assertOk()->assertJsonPath('submitted', false);
        $device = $room->equipment()->create(['name' => 'Canon', 'category_id' => $printer->id, 'status' => 'active']);
        $this->getJson("$url/knowledge")->assertOk()->assertJsonPath('data.devices.0.id', $device->id);
        $choice = ['knowledge_message' => $answer, 'knowledge_line' => 0];
        $this->postJson("$url/knowledge", $choice + ['knowledge_category' => $printer->id])->assertUnprocessable();
        $this->postJson("$url/knowledge", $choice + ['knowledge_device' => $device->id])->assertOk()->assertJsonPath('submitted', true);
        $this->assertSame($device->id, KnowledgeGuide::sole()->equipment_id);
        $this->assertSame('in_review', KnowledgeGuide::sole()->status);
    }

    public function test_knowledge_search_uses_gemini_and_rejects_unapproved_ids_and_provider_errors(): void
    {
        $guide = $this->guide();
        $draft = $this->guide('in_review', 43);
        config(['services.gemini.key' => 'fake-gemini-key', 'services.gemini.model' => 'test-model']);
        $reply = fn ($data) => ['candidates' => [['content' => ['parts' => [['text' => json_encode($data)]]]]]];
        Http::preventStrayRequests();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push($reply(['guide_id' => $draft->id]))
            ->push($reply(['guide_id' => $guide->id]))
            ->push(['error' => ['message' => 'unavailable']], 503)
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'not json']]]]]])]);
        $fields = ['equipment_id' => $this->device->id, 'q' => 'không nhận HDMI'];
        $this->actingAs($this->student)->post('/knowledge/assist', $fields)->assertSessionHas('notice')->assertSessionMissing('recommendation');
        $this->post('/knowledge/assist', $fields)->assertSessionHas('recommendation', $guide->id);
        $this->post('/knowledge/assist', $fields)->assertSessionHas('notice')->assertSessionMissing('recommendation');
        $this->post('/knowledge/assist', $fields)->assertSessionHas('notice')->assertSessionMissing('recommendation');
        Http::assertSent(function ($request) use ($guide, $draft) {
            $data = json_decode($request['contents'][0]['parts'][0]['text'], true);
            return str_contains($request->url(), '/models/test-model:generateContent')
                && $request->hasHeader('x-goog-api-key', 'fake-gemini-key')
                && $request['generationConfig']['responseMimeType'] === 'application/json'
                && $data['choices'][0]['id'] === $guide->id
                && ! str_contains(json_encode($data), 'Dữ liệu riêng')
                && ! in_array($draft->id, array_column($data['choices'], 'id'), true);
        });
    }

    public function test_ai_selects_only_eligible_ids_and_edits_never_auto_publish(): void
    {
        $guide = $this->guide();
        $draft = $this->guide('in_review', 43);
        config(['services.openai.key' => null, 'services.gemini.key' => 'fake', 'services.helpdesk_ai.provider' => 'ollama']);
        Http::preventStrayRequests();
        $geminiReply = fn ($data) => ['candidates' => [['content' => ['parts' => [['text' => json_encode($data)]]]]]];
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push($geminiReply(['guide_id' => $draft->id]))
                ->push($geminiReply(['guide_id' => $guide->id]))
                ->push($geminiReply(['steps' => ['Bấm Source', 'Chọn HDMI 1']]))
                ->push($geminiReply(['steps' => ['Thiếu bước']]))
                ->pushStatus(503),
        ]);
        $fields = ['equipment_id' => $this->device->id, 'q' => 'không nhận HDMI'];
        $this->actingAs($this->student)->post('/knowledge/assist', $fields)->assertSessionHas('notice');
        $this->post('/knowledge/assist', $fields)->assertSessionHas('recommendation', $guide->id);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'generativelanguage.googleapis.com')
            && ! str_contains($r['contents'][0]['parts'][0]['text'], 'Dữ liệu riêng') && str_contains($r['contents'][0]['parts'][0]['text'], 'HDMI'));
        $originalSteps = $draft->steps;
        $this->actingAs($this->admin)->post('/knowledge/guides/'.$draft->id, ['action' => 'rewrite'])->assertRedirect();
        $this->assertSame('Bấm Source', $draft->refresh()->steps[0]);
        $this->assertSame('in_review', $draft->status);
        Http::assertSent(fn ($r) => $r->hasHeader('x-goog-api-key', 'fake')
            && json_decode($r['contents'][0]['parts'][0]['text'], true) === ['steps' => $originalSteps]);
        foreach ([1, 2] as $attempt) {
            $this->post('/knowledge/guides/'.$draft->id, ['action' => 'rewrite'])->assertSessionHasErrors('steps');
            $this->assertSame(['Bấm Source', 'Chọn HDMI 1'], $draft->refresh()->steps);
        }
        Http::assertSentCount(5);
    }

    public function test_staff_completion_can_clear_a_retired_device_without_a_replacement(): void
    {
        $ticket = $this->unlistedPrinter();
        $device = $ticket->room->equipment()->create([
            'category_id' => $ticket->category_id, 'name' => 'Máy in cũ', 'status' => 'retired',
        ]);
        $ticket->update(['equipment_id' => $device->id]);
        $response = $this->actingAs($this->staff, 'web')->get('/staff/ticket-detail?ticket='.$ticket->id)->assertOk();
        $response->assertSee('name="equipment_id"', false);
        if ($dir = getenv('KB_BROWSER_FIXTURES')) {
            file_put_contents($dir.'/retired.html', $response->getContent());
        }
    }

    public function test_knowledge_report_without_device_preserves_search_symptom(): void
    {
        $this->device->update(['status' => 'retired']);
        $symptom = 'Máy chiếu hiện "No Signal"';
        $query = http_build_query(['room_id' => $this->room->id, 'symptom' => $symptom]);
        $this->actingAs($this->student)->get('/customer/knowledge?room_id='.$this->room->id.'&q='.urlencode($symptom))
            ->assertOk()->assertSee('/customer/portal?'.$query);
        $response = $this->get('/customer/portal?'.$query)->assertOk()
            ->assertSee('value="'.e($symptom).'"', false)->assertDontSee('name="equipment_id"', false);
        if ($dir = getenv('KB_BROWSER_FIXTURES')) {
            file_put_contents($dir.'/portal-room.html', $response->getContent());
        }
    }
}
