<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Campus;
use App\Models\Category;
use App\Models\KnowledgeGuide;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class KnowledgeRoomConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private KnowledgeGuide $guide;
    private string $messages;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['services.chat_assistant' => 'gemini', 'services.gemini.key' => 'test-only']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [[
            'finishReason' => 'STOP',
            'content' => ['parts' => [['text' => json_encode(['reply' => 'Bạn đang dùng cổng nào?'])]]],
        ]]])]);
        $user = User::factory()->create(['role' => 'student']);
        $campus = Campus::firstOrFail();
        $building = Building::create(['code' => 'H', 'name' => 'Dãy H', 'campus_id' => $campus->id]);
        $room = $building->rooms()->create(['code' => 'H302', 'name' => 'Phòng H302']);
        $building->rooms()->create(['code' => 'H303', 'name' => 'Phòng H303']);
        $category = Category::create(['name' => 'Máy chiếu', 'color' => '#225599']);
        $device = $room->equipment()->create(['category_id' => $category->id, 'name' => 'Epson số 01', 'status' => 'active']);
        $this->guide = KnowledgeGuide::create([
            'campus_id' => $campus->id, 'room_id' => $room->id, 'equipment_id' => $device->id, 'category_id' => $category->id,
            'source' => 'chat', 'source_id' => 42, 'author_id' => $user->id, 'original' => 'PRIVATE_SOURCE',
            'title' => 'Máy chiếu không nhận HDMI', 'conditions' => 'Có nút Source', 'steps' => ['Nhấn nút Source'],
            'verification' => 'Đã thấy hình ảnh', 'status' => 'published', 'published_at' => now(),
            'reviewer_id' => User::factory()->create(['role' => 'admin'])->id,
        ]);
        $id = $this->actingAs($user)->postJson('/api/chat/assistant')->assertCreated()->json('data.id');
        $this->messages = "/api/chat/conversations/$id/messages";
    }

    private function report(string $body): array
    {
        return $this->postJson($this->messages, ['body' => $body])->assertCreated()
            ->assertJsonMissingPath('assistant.metadata.knowledge.guide_id')->json('confirm_room');
    }

    private function confirm(array $candidate): TestResponse
    {
        $body = 'Xác nhận phòng '.$candidate['code'].'.';

        return $this->postJson($this->messages, ['body' => $body, 'confirm_label' => $candidate['label']])
            ->assertCreated()->assertJsonPath('data.body', $body)
            ->assertJsonPath('assistant.metadata.knowledge.room_id', $this->guide->room_id);
    }

    public function test_room_button_retrieves_the_guide_for_the_report_that_prompted_confirmation(): void
    {
        $candidate = $this->report('Máy chiếu phòng H302 không nhận HDMI.');
        $this->confirm($candidate)
            ->assertJsonPath('assistant.metadata.knowledge.guide_id', $this->guide->id)
            ->assertJsonPath('assistant.metadata.knowledge.equipment_id', $this->guide->equipment_id);
        Http::assertSentCount(2);
        $requests = Http::recorded();
        $this->assertStringNotContainsString($this->guide->conditions, json_encode($requests->first()[0]['contents'], JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString($this->guide->conditions, json_encode($requests->last()[0]['contents'], JSON_UNESCAPED_UNICODE));
        Http::assertNotSent(fn ($request) => str_contains($request->body(), 'PRIVATE_SOURCE'));
        Notification::assertNothingSent();
    }

    public function test_web_knowledge_chat_prefill_keeps_the_selected_machine_and_symptom_on_confirmation(): void
    {
        $url = '/customer/knowledge?'.http_build_query([
            'room_id' => $this->guide->room_id, 'equipment_id' => $this->guide->equipment_id, 'q' => $this->guide->title,
        ]);
        $html = $this->get($url)->assertOk()->getContent();
        $this->assertSame(1, preg_match('/data-kb-chat="([^"]+)"/u', $html, $match));
        $candidate = $this->report(html_entity_decode($match[1]).'. Nhờ trợ lý hướng dẫn bước tiếp theo.');
        $this->confirm($candidate)->assertJsonPath('assistant.metadata.knowledge.guide_id', $this->guide->id);
    }

    public function test_room_only_after_a_change_does_not_borrow_previous_device_and_symptom(): void
    {
        $this->report('Máy chiếu phòng H303 không nhận HDMI.');
        $candidate = $this->report('Nhầm phòng, phòng H302.');
        $this->confirm($candidate)->assertJsonMissingPath('assistant.metadata.knowledge.guide_id');
    }

    public function test_restart_in_same_room_does_not_revive_the_first_issue(): void
    {
        $this->report('Máy chiếu phòng H302 không nhận HDMI.');
        $candidate = $this->report('Sự cố khác ở phòng H302.');
        $this->confirm($candidate)->assertJsonMissingPath('assistant.metadata.knowledge.guide_id');
    }

    public function test_updated_symptom_before_confirmation_does_not_restore_the_earlier_match(): void
    {
        $this->report('Máy chiếu phòng H302 không nhận HDMI.');
        $candidate = $this->report('Đính chính, máy in không in được.');
        $this->confirm($candidate)->assertJsonMissingPath('assistant.metadata.knowledge.guide_id');
    }
}
