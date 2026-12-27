<?php

namespace Tests\Feature;

use App\Contracts\ChatAssistant;
use App\Models\Conversation;
use App\Models\User;
use App\Services\GeminiChatAssistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VoiceImageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private int $chat;
    private string $session;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        $this->owner = User::factory()->create(['role' => 'student']);
        Sanctum::actingAs($this->owner);
        $this->chat = $this->postJson('/api/chat/assistant')->assertCreated()->json('data.id');
        $this->session = (string) Str::uuid();
        DB::table('voice_sessions')->insert([
            'id' => $this->session, 'conversation_id' => $this->chat,
            'user_id' => $this->owner->id, 'expires_at' => now()->addMinutes(5),
        ]);
        $this->mock(ChatAssistant::class)->shouldNotReceive('reply');
    }

    private function upload(array $extra = [], ?UploadedFile $image = null)
    {
        return $this->post('/api/chat/conversations/'.$this->chat.'/messages', [
            'client_id' => (string) Str::uuid(), 'voice_session' => $this->session,
            'image' => $image ?? UploadedFile::fake()->image('error.png', 16, 16),
            ...$extra,
        ], ['Accept' => 'application/json']);
    }

    public function test_voice_image_is_private_and_persisted_without_a_second_rest_ai_response(): void
    {
        $result = $this->upload()->assertCreated()->assertJsonPath('analysis_mode', 'voice')
            ->assertJsonMissingPath('assistant')->assertJsonMissingPath('data.metadata.image_path')
            ->assertJsonMissingPath('data.metadata.voice_session')->assertJsonMissingPath('data.metadata.request_digest');
        $message = $result->json('data.id');
        $this->assertCount(1, Storage::disk('local')->allFiles('chat/'.$this->chat));
        $this->getJson('/api/chat/messages/'.$message.'/image')->assertOk();
        $this->assertSame('voice', Conversation::findOrFail($this->chat)->channel);
        Http::assertNothingSent();

        Sanctum::actingAs(User::factory()->create(['role' => 'student']));
        $this->getJson('/api/chat/messages/'.$message.'/image')->assertForbidden();
    }

    public function test_retry_preserves_one_image_but_reusing_the_key_for_different_pixels_conflicts(): void
    {
        $key = ['client_id' => (string) Str::uuid()];
        $image = UploadedFile::fake()->image('error.png', 16, 16);
        $first = $this->upload($key, $image)->assertCreated()->json('data.id');
        $this->upload($key, $image)->assertOk()->assertJsonPath('data.id', $first);
        $this->upload($key, UploadedFile::fake()->image('changed.png', 22, 22))->assertConflict();
        $this->assertCount(1, Storage::disk('local')->allFiles('chat/'.$this->chat));
        $this->assertDatabaseCount('chat_messages', 1);
    }

    public function test_expired_or_another_conversations_voice_session_cannot_upload(): void
    {
        DB::table('voice_sessions')->where('id', $this->session)->update(['expires_at' => now()->subSecond()]);
        $this->upload()->assertForbidden();
        $other = $this->postJson('/api/chat/assistant')->assertCreated()->json('data.id');
        DB::table('voice_sessions')->where('id', $this->session)->update([
            'expires_at' => now()->addMinute(), 'conversation_id' => $other,
        ]);
        $this->upload()->assertForbidden();
        DB::table('voice_sessions')->where('id', $this->session)->update([
            'conversation_id' => $this->chat, 'user_id' => User::factory()->create(['role' => 'student'])->id,
        ]);
        $this->upload()->assertForbidden();
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_voice_upload_requires_a_key_and_real_image_within_five_megabytes(): void
    {
        $this->upload(['client_id' => null])->assertUnprocessable()->assertJsonValidationErrors('client_id');
        $this->upload(['image' => null, 'body' => 'Only text'])->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->upload([], UploadedFile::fake()->create('bad.jpg', 1, 'text/plain'))->assertUnprocessable();
        $this->upload([], UploadedFile::fake()->image('large.png')->size(5121))->assertUnprocessable();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_normal_chat_image_still_reaches_gemini_as_inline_data(): void
    {
        $this->app->instance(ChatAssistant::class, new GeminiChatAssistant());
        config(['services.gemini.key' => 'fake-test-only']);
        Http::fake(['*:generateContent' => Http::response(['candidates' => [['content' => [
            'parts' => [['text' => json_encode(['reply' => 'Bạn đọc mã lỗi giúp tôi nhé.'])]],
        ]]]])]);
        $image = UploadedFile::fake()->image('error.png', 16, 16);
        $this->post('/api/chat/conversations/'.$this->chat.'/messages', [
            'body' => 'Xem đèn báo lỗi trong ảnh.', 'image' => $image,
            'client_id' => (string) Str::uuid(),
        ], ['Accept' => 'application/json'])->assertCreated();
        Http::assertSent(function ($request) use ($image) {
            $content = collect($request['contents'])->last();
            $inline = collect($content['parts'])->firstWhere('inlineData');
            return ($inline['inlineData']['mimeType'] ?? null) === 'image/png'
                && ($inline['inlineData']['data'] ?? null) === base64_encode(file_get_contents($image->getRealPath()));
        });
    }

    public function test_live_token_includes_image_frames_outside_spoken_audio_activity(): void
    {
        config(['services.gemini.key' => 'fake-test-only']);
        Http::fake(['*/auth_tokens' => Http::response(['name' => 'auth_tokens/fake'])]);
        $this->postJson('/api/chat/conversations/'.$this->chat.'/voice')->assertOk();
        Http::assertSent(fn ($request) => ($request['bidiGenerateContentSetup']['realtimeInputConfig']['turnCoverage'] ?? null) === 'TURN_INCLUDES_ALL_INPUT');
    }
}
