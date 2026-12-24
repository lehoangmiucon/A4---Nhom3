<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Campus;
use App\Models\Category;
use App\Models\KnowledgeAttempt;
use App\Models\KnowledgeGuide;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class KnowledgeAssistantSessionTest extends TestCase
{
    use RefreshDatabase;

    private function rememberCookies(TestResponse $response): array
    {
        $cookie = config('session.cookie');
        $this->withCredentials()->withUnencryptedCookie($cookie, $response->getCookie($cookie, false)->getValue());

        return ['X-XSRF-TOKEN' => $response->getCookie('XSRF-TOKEN', false)->getValue()];
    }

    private function nextRequest(): self
    {
        // Let each request reload its user and session from the encrypted cookie.
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->app['session.store']->flush();

        return $this;
    }

    private function fakeProvider(KnowledgeGuide $guide): void
    {
        config(['services.chat_assistant' => 'gemini', 'services.gemini.key' => 'fake']);
        $response = fn (array $data) => ['candidates' => [[
            'finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($data)]]],
        ]]];
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push($response(['guide_id' => $guide->id]))
            ->push($response(['reply' => 'Bạn gặp sự cố gì?']))
            ->push($response(['reply' => 'Bạn xem hướng dẫn đính kèm nhé.']))
            ->push($response(['reply' => 'Bạn có cần hỗ trợ trực tiếp không?']))
            ->push($response([
                'reply' => 'Bạn kiểm tra thông tin trên biểu mẫu.', 'needs_ticket' => true,
                'ticket_draft' => [
                    'title' => $guide->title, 'description' => 'Máy chiếu mất hình. Đã nhấn nút Source nhưng chưa được.',
                    'room_code' => 'H302', 'category_id' => $guide->category_id,
                ],
            ])),
        ]);
    }

    public function test_web_session_carries_csrf_and_ownership_from_knowledge_to_chat_and_ticket(): void
    {
        Notification::fake();
        $student = User::factory()->create(['role' => 'student']);
        $campus = Campus::firstOrFail();
        $building = Building::create(['code' => 'H', 'name' => 'Dãy H', 'campus_id' => $campus->id]);
        $room = $building->rooms()->create(['code' => 'H302', 'name' => 'Phòng H302']);
        $category = Category::create(['name' => 'Máy chiếu', 'color' => '#225599']);
        $device = $room->equipment()->create(['category_id' => $category->id, 'name' => 'Epson số 01', 'status' => 'active']);
        $guide = KnowledgeGuide::create([
            'campus_id' => $campus->id, 'room_id' => $room->id,
            'equipment_id' => $device->id, 'category_id' => $category->id,
            'source' => 'chat', 'source_id' => 42, 'author_id' => $student->id,
            'original' => 'PRIVATE_SOURCE', 'title' => 'Máy chiếu không nhận HDMI',
            'conditions' => 'Có nút Source', 'steps' => ['Nhấn nút Source'],
            'verification' => 'Đã thấy hình ảnh', 'status' => 'published',
            'reviewer_id' => User::factory()->create(['role' => 'admin'])->id, 'published_at' => now(),
        ]);
        $this->fakeProvider($guide);

        // Keep the isolated test configuration but enable Laravel's native CSRF middleware.
        $this->app['env'] = 'integration';
        $this->assertFalse($this->app->runningUnitTests());
        $this->withHeader('Origin', 'http://localhost');
        $anonymous = $this->rememberCookies($this->get('/auth/login')->assertOk());
        $credentials = ['email' => $student->email, 'password' => 'password'];
        $this->nextRequest()->postJson('/login', $credentials)->assertStatus(419);
        $csrf = $this->rememberCookies($this->nextRequest()->postJson('/login', $credentials, $anonymous)
            ->assertOk()->assertJsonPath('user.id', $student->id));

        $url = "/customer/knowledge?room_id={$room->id}&equipment_id={$device->id}";
        $this->nextRequest()->get($url)->assertOk()->assertSee($guide->title)->assertDontSee('PRIVATE_SOURCE');
        $search = ['equipment_id' => $device->id, 'q' => 'không nhận HDMI'];
        $this->nextRequest()->post('/knowledge/assist', $search, $anonymous)->assertStatus(419);
        $this->nextRequest()->postJson('/api/chat/assistant')->assertStatus(419);
        Http::assertNothingSent();
        $this->nextRequest()->post('/knowledge/assist', $search, $csrf)
            ->assertRedirect()->assertSessionHas('recommendation', $guide->id);

        $id = $this->nextRequest()->postJson('/api/chat/assistant', [], $csrf)->assertCreated()->json('data.id');
        $messages = "/api/chat/conversations/$id/messages";
        $this->nextRequest()->postJson($messages, ['body' => 'Xác nhận phòng H302.'], $csrf)->assertCreated();
        $this->nextRequest()->postJson($messages, ['body' => $guide->title], $csrf)->assertCreated()
            ->assertJsonPath('assistant.metadata.knowledge.guide_id', $guide->id)
            ->assertJsonPath('assistant.metadata.knowledge.equipment_id', $device->id);
        $this->assertStringContainsString($guide->conditions, json_encode(Http::recorded()->last()[0]['contents'], JSON_UNESCAPED_UNICODE));
        $this->nextRequest()->post('/knowledge/attempts', [
            'equipment_id' => $device->id, 'guide_id' => $guide->id, 'confirmed' => 1,
        ], $csrf)->assertRedirect();
        $attempt = KnowledgeAttempt::sole();
        $this->assertSame($student->id, $attempt->user_id);
        $this->assertTrue((bool) $attempt->assisted);
        $this->nextRequest()->post('/knowledge/attempts/'.$attempt->id, ['step' => 1, 'result' => 'failed'], $csrf)
            ->assertRedirect()->assertSessionHas('handoff', $attempt->id);
        $this->nextRequest()->get('/customer/portal?knowledge_attempt='.$attempt->id)->assertOk()->assertSee('Nhấn nút Source');
        $this->nextRequest()->post('/knowledge/assist', $search, $csrf)
            ->assertRedirect()->assertSessionMissing('recommendation')->assertSessionHas('notice');
        $this->nextRequest()->postJson($messages, ['body' => $guide->title], $csrf)->assertCreated()
            ->assertJsonMissingPath('assistant.metadata.knowledge.guide_id');
        $this->assertStringNotContainsString($guide->conditions, json_encode(Http::recorded()->last()[0]['contents'], JSON_UNESCAPED_UNICODE));
        $this->nextRequest()->postJson($messages, ['body' => 'Đã nhấn nút Source nhưng chưa được. Nhờ kỹ thuật hỗ trợ.'], $csrf)
            ->assertCreated()->assertJsonPath('assistant.metadata.offer_draft', true);
        $draft = $this->nextRequest()->getJson('/api/chat/assistant/draft?ai_conversation_id='.$id)
            ->assertOk()->assertJsonPath('voice_room_id', $room->id)->assertJsonPath('ai_category_id', $category->id)->json();
        Http::assertSentCount(5);
        Http::assertNotSent(fn ($request) => str_contains($request->body(), 'PRIVATE_SOURCE'));
        $this->assertDatabaseCount('tickets', 0);

        $payload = [
            'ai_conversation_id' => $id, 'equipment_id' => $device->id,
            'room_id' => $draft['voice_room_id'], 'room_code' => $draft['room_code'],
            'title' => $draft['ai_title'], 'description' => $draft['ai_description'], 'category_id' => $draft['ai_category_id'],
        ];
        $this->nextRequest()->postJson('/api/tickets', $payload)->assertStatus(419);
        $this->assertDatabaseCount('tickets', 0);
        $this->nextRequest()->postJson('/api/tickets', $payload, $csrf)->assertCreated();
        $this->nextRequest()->postJson('/api/tickets', $payload, $csrf)->assertConflict();
        $ticket = Ticket::sole();
        $this->assertSame($student->id, $ticket->reporter_id);
        $this->assertSame($device->id, $ticket->equipment_id);
        $this->assertSame($draft['ai_description'], $ticket->description);
        $this->assertDatabaseHas('conversations', ['id' => $id, 'status' => 'ESCALATED', 'ticket_id' => $ticket->id]);
        $this->nextRequest()->postJson('/logout', [], $csrf)->assertOk();
        $this->nextRequest()->getJson($messages)->assertUnauthorized();
    }
}
