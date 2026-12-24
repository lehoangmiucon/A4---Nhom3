<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\KnowledgeGuide;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class VoiceKnowledgeSessionTest extends TestCase
{
    use RefreshDatabase;

    private const STEP = 'Chọn đúng hàng đợi in.';
    private Room $room;
    private int $category;
    private Conversation $chat;
    private string $path;
    private string $call;
    private User $owner;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Http::preventStrayRequests();
        Http::fake(['*/auth_tokens' => Http::response(['name' => 'auth_tokens/test'])]);
        config(['services.gemini.key' => 'test-only', 'services.chat_assistant' => 'gemini']);
        $campus = Campus::firstOrFail();
        $building = Building::create(['code' => 'H', 'name' => 'Dãy H', 'campus_id' => $campus->id]);
        $this->room = $building->rooms()->create(['code' => 'H302', 'name' => 'Phòng H302']);
        $this->category = Category::where('name', 'Máy in')->sole()->id;
        $this->admin = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $this->admin->campuses()->attach($campus);
        $this->owner = User::factory()->create(['role' => 'student']);
        $id = $this->actingAs($this->owner)->postJson('/api/chat/assistant')->assertCreated()->json('data.id');
        $this->chat = Conversation::findOrFail($id);
        $this->path = "/api/chat/conversations/$id";
        $session = $this->postJson("$this->path/voice")->assertOk()->json('session');
        $this->call = "$this->path/voice/$session";
    }

    private function finishCall(): array
    {
        $this->postJson("$this->call/turns", [
            'turn' => 1, 'input' => 'Máy in không nhận lệnh. PRIVATE_INPUT',
            'output' => "Bạn đã chọn máy in chưa?\n".self::STEP."\nLiên hệ private@example.test",
            'confirmed_room_id' => $this->room->id,
        ])->assertOk();
        $message = $this->chat->messages()->where('sender_type', 'assistant')->sole();
        $this->postJson("$this->call/turns", [
            'turn' => 2, 'input' => 'Đã in được rồi.', 'output' => 'Bạn còn cần trợ giúp gì không?',
        ])->assertOk();
        $this->postJson("$this->call/end")->assertOk();

        return ['knowledge_message' => $message->id, 'knowledge_line' => 1];
    }

    private function assertAdminSeesStep(string $state): void
    {
        $guide = KnowledgeGuide::sole();
        $this->assertSame($state, $guide->status);
        $this->assertSame('chat', $guide->source);
        $this->assertSame($this->chat->id, $guide->source_id);
        $this->assertSame($this->owner->id, $guide->author_id);
        $this->assertSame($this->room->id, $guide->room_id);
        $this->assertSame($this->category, $guide->category_id);
        $this->assertSame([self::STEP], $guide->steps);
        $url = "/admin/pages/knowledge?state=$state";
        $this->actingAs($this->admin, 'web')->get($url)->assertOk()->assertSee($guide->title)
            ->assertSee('Trợ lý AI #'.$this->chat->id);
        $this->get($url.'&review='.$guide->id)->assertOk()->assertSee(self::STEP)
            ->assertDontSee('PRIVATE_INPUT')->assertDontSee('private@example.test')->assertDontSee('Bạn còn cần trợ giúp');
        Http::assertSentCount(1);
        Notification::assertNothingSent();
    }

    public function test_owner_can_submit_a_previous_voice_step_after_resolving_without_registered_equipment(): void
    {
        $choice = $this->finishCall() + ['knowledge_category' => $this->category];
        $this->postJson("$this->path/close", ['status' => 'RESOLVED'])->assertOk();
        $closed = $this->chat->refresh()->closed_at;
        $this->assertDatabaseCount('knowledge_guides', 0);
        $url = "$this->path/knowledge";
        $this->getJson("$this->path/messages")->assertOk()->assertJsonPath('session.knowledge_submitted', false);
        $this->getJson($url)->assertOk()->assertJsonPath('submitted', false)
            ->assertJsonPath('data.room_id', $this->room->id)->assertJsonPath('data.devices', [])
            ->assertJsonFragment(['id' => $this->category, 'name' => 'Máy in'])
            ->assertJsonPath('data.steps', [['message_id' => $choice['knowledge_message'], 'line' => 1, 'text' => self::STEP]]);
        $this->travel(5)->minutes();
        $result = $this->postJson($url, $choice)->assertOk()->assertJsonPath('submitted', true);
        $this->assertStringContainsString('Cần bổ sung', $result->json('message'));
        $this->getJson($url)->assertOk()->assertJsonPath('submitted', true)->assertJsonPath('data', null);
        $this->getJson("$this->path/messages")->assertOk()->assertJsonPath('session.knowledge_submitted', true);
        $this->postJson($url, $choice)->assertConflict();
        $this->assertEquals($closed, $this->chat->refresh()->closed_at);
        $this->assertSame('RESOLVED', $this->chat->status);
        $this->assertNull(KnowledgeGuide::sole()->equipment_id);
        $this->assertAdminSeesStep('needs_details');
    }

    public function test_active_voice_confirmation_with_device_reaches_admin_review(): void
    {
        $device = $this->room->equipment()->create(['name' => 'Canon', 'category_id' => $this->category, 'status' => 'active']);
        $choice = $this->finishCall() + ['knowledge_device' => $device->id];
        $this->getJson("$this->path/knowledge")->assertOk()->assertJsonPath('data.devices.0.id', $device->id)
            ->assertJsonPath('data.steps.0.text', self::STEP);
        $this->postJson("$this->path/knowledge", $choice)->assertConflict();
        $this->postJson("$this->path/close", $choice + ['status' => 'RESOLVED'])->assertOk()->assertJsonPath('submitted', true);
        $this->assertSame('RESOLVED', $this->chat->refresh()->status);
        $this->assertSame($device->id, KnowledgeGuide::sole()->equipment_id);
        $this->assertAdminSeesStep('in_review');
    }

    public function test_voice_can_report_a_missing_printer_in_a_room_with_only_a_projector(): void
    {
        $projector = Category::create(['name' => 'Máy chiếu', 'color' => '#112233']);
        $device = $this->room->equipment()->create(['name' => 'Epson', 'category_id' => $projector->id, 'status' => 'active']);
        $choice = $this->finishCall();
        $this->postJson("$this->path/close", ['status' => 'RESOLVED'])->assertOk();
        $url = "$this->path/knowledge";
        $options = $this->getJson($url)->assertOk()->assertJsonPath('data.devices.0.id', $device->id);
        $categories = array_column($options->json('data.categories'), 'id');
        $this->assertContains($this->category, $categories);
        $this->assertNotContains($projector->id, $categories);
        $this->postJson($url, $choice + ['knowledge_category' => $projector->id])->assertUnprocessable();
        $this->postJson($url, $choice + ['knowledge_category' => $this->category])->assertOk()->assertJsonPath('submitted', true);
        $this->assertNull(KnowledgeGuide::sole()->equipment_id);
        $this->assertAdminSeesStep('needs_details');
    }

    public function test_adding_printer_after_opening_the_step_picker_requires_selecting_the_new_machine(): void
    {
        $choice = $this->finishCall() + ['status' => 'RESOLVED'];
        $this->getJson("$this->path/knowledge")->assertOk()->assertJsonFragment(['name' => 'Máy in']);
        $device = $this->room->equipment()->create(['name' => 'Canon', 'category_id' => $this->category, 'status' => 'active']);
        $this->postJson("$this->path/close", $choice + ['knowledge_category' => $this->category])->assertUnprocessable();
        $this->assertSame('ACTIVE', $this->chat->refresh()->status);
        $this->assertDatabaseCount('knowledge_guides', 0);
        $this->postJson("$this->path/close", $choice + ['knowledge_device' => $device->id])->assertOk();
        $this->assertSame($device->id, KnowledgeGuide::sole()->equipment_id);
    }

    public function test_voice_cannot_save_the_ticket_handoff_as_the_successful_step(): void
    {
        $this->postJson("$this->call/turns", [
            'turn' => 1, 'input' => 'Máy in không nhận lệnh.', 'confirmed_room_id' => $this->room->id,
            'output' => self::STEP."\nBạn có thể mở phiếu nháp để yêu cầu hỗ trợ.",
        ])->assertOk();
        $this->postJson("$this->call/end")->assertOk();
        $message = $this->chat->messages()->where('sender_type', 'assistant')->sole();
        $this->getJson("$this->path/knowledge")->assertOk()->assertJsonPath('data.steps', [
            ['message_id' => $message->id, 'line' => 0, 'text' => self::STEP],
        ]);
        $this->postJson("$this->path/close", ['status' => 'RESOLVED', 'knowledge_message' => $message->id,
            'knowledge_line' => 1, 'knowledge_category' => $this->category])->assertUnprocessable();
        $this->assertDatabaseCount('knowledge_guides', 0);
    }

    public function test_voice_selection_is_bound_to_owner_status_and_stored_safe_line(): void
    {
        $choice = $this->finishCall() + ['knowledge_category' => $this->category];
        $url = "$this->path/knowledge";
        $this->postJson("$this->path/close", ['status' => 'RESOLVED'])->assertOk();
        // A new browser session must resolve Sanctum from the new web user.
        Auth::forgetGuards();
        $other = User::factory()->create(['role' => 'student']);
        $this->actingAs($other, 'web')->getJson("$this->path/messages")->assertForbidden();
        $this->assertAuthenticatedAs($other, 'sanctum');
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, $choice)->assertNotFound();
        Auth::forgetGuards();
        $this->actingAs($this->owner, 'web');
        foreach ([['knowledge_line' => 0], ['knowledge_line' => 2], ['knowledge_message' => $this->chat->messages()->min('id')],
            ['knowledge_message' => 99999], ['knowledge_device' => 1], ['knowledge_category' => 99999]] as $bad) {
            $this->postJson($url, $bad + $choice)->assertUnprocessable();
        }
        $this->postJson($url, [])->assertUnprocessable();
        $this->assertDatabaseCount('knowledge_guides', 0);
    }

    public function test_closing_voice_with_confirmed_step_and_category_creates_a_draft(): void
    {
        $choice = $this->finishCall() + ['knowledge_category' => $this->category, 'status' => 'RESOLVED'];
        $this->postJson("$this->path/close", $choice)->assertOk();
        $this->assertAdminSeesStep('needs_details');
    }

    public function test_voice_step_from_previous_room_cannot_be_submitted_and_invalid_close_is_atomic(): void
    {
        $other = $this->room->building->rooms()->create(['code' => 'H303', 'name' => 'Phòng H303']);
        foreach ([$this->room, $other] as $index => $room) {
            $this->postJson("$this->call/turns", ['turn' => $index + 1, 'input' => 'Máy không in được.',
                'output' => $index ? 'Bạn cần hỗ trợ gì?' : self::STEP, 'confirmed_room_id' => $room->id])->assertOk();
        }
        $this->postJson("$this->call/end")->assertOk();
        $choice = ['knowledge_message' => $this->chat->messages()->where('sender_type', 'assistant')->min('id'),
            'knowledge_line' => 0, 'knowledge_category' => $this->category];
        $this->getJson("$this->path/knowledge")->assertOk()->assertJsonPath('data', null)->assertJsonPath('submitted', false);
        $this->postJson("$this->path/close", ['status' => 'RESOLVED'] + $choice)->assertUnprocessable();
        $this->postJson("$this->path/close", ['status' => 'RESOLVED', 'knowledge_line' => 0])->assertUnprocessable();
        $this->assertSame('ACTIVE', $this->chat->refresh()->status);
        $this->postJson("$this->path/close", ['status' => 'CANCELLED'])->assertOk();
        $this->postJson("$this->path/knowledge", $choice)->assertConflict();
        $this->assertDatabaseCount('knowledge_guides', 0);
    }

    public function test_no_room_or_only_unsafe_content_does_not_offer_a_step(): void
    {
        $this->postJson("$this->call/turns", ['turn' => 1, 'output' => self::STEP])->assertOk();
        $this->getJson("$this->path/knowledge")->assertOk()->assertJsonPath('data', null);
        $this->postJson("$this->call/turns", ['turn' => 2, 'input' => 'Máy có mùi khét.',
            'output' => self::STEP, 'confirmed_room_id' => $this->room->id])->assertOk();
        $this->postJson("$this->call/turns", ['turn' => 3, 'input' => 'Vẫn chưa được.',
            'output' => 'Mở vỏ máy để kiểm tra.'])->assertOk();
        $this->postJson("$this->call/turns", ['turn' => 4, 'output' => 'Cảm ơn bạn!'])->assertOk();
        $this->postJson("$this->call/end")->assertOk();
        $this->getJson("$this->path/knowledge")->assertOk()->assertJsonPath('data', null);
        $this->postJson("$this->path/close", ['status' => 'RESOLVED'])->assertOk()->assertJsonPath('submitted', false);
        $this->assertDatabaseCount('knowledge_guides', 0);
    }

    public function test_device_change_between_selection_and_confirmation_keeps_the_session_open(): void
    {
        $device = $this->room->equipment()->create(['category_id' => $this->category, 'name' => 'Máy in A', 'status' => 'active']);
        $choice = $this->finishCall() + ['status' => 'RESOLVED', 'knowledge_device' => $device->id];
        $this->getJson("$this->path/knowledge")->assertOk()->assertJsonPath('data.devices.0.id', $device->id);
        $other = $this->room->building->rooms()->create(['code' => 'H303', 'name' => 'Phòng H303']);
        $device->update(['room_id' => $other->id]);
        $this->postJson("$this->path/close", $choice)->assertUnprocessable();
        $this->assertSame('ACTIVE', $this->chat->refresh()->status);
        $this->assertDatabaseCount('knowledge_guides', 0);
    }
}
