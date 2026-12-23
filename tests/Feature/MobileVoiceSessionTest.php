<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class MobileVoiceSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_token_opens_its_own_web_session_and_revocation_ends_access(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        $token = $user->createToken('android');

        $start = $this->withToken($token->plainTextToken)->postJson('/mobile/voice-session');
        $start->assertNoContent()->assertCookie(config('session.cookie'));
        $cookie = $start->getCookie(config('session.cookie'), false)->getValue();

        $this->flushHeaders()->withUnencryptedCookie(config('session.cookie'), $cookie);
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->get('/messages?conversation_id=42')
            ->assertRedirect(url('/customer/index?open_chat=1&conversation_id=42'));
        $this->assertAuthenticatedAs($user, 'web');

        $token->accessToken->delete();
        Auth::forgetGuards();
        $this->get('/messages')->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    public function test_mobile_voice_page_opens_only_an_owned_assistant_conversation(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        $other = User::factory()->create(['role' => 'student']);
        $token = $user->createToken('android');
        $conversation = \App\Models\Conversation::create([
            'type' => 'assistant', 'created_by_id' => $user->id,
        ]);
        $conversation->participants()->attach($user->id);
        $foreign = \App\Models\Conversation::create([
            'type' => 'assistant', 'created_by_id' => $other->id,
        ]);
        $foreign->participants()->attach($other->id);

        $this->get('/mobile/voice')->assertRedirect(route('login'));
        $start = $this->withToken($token->plainTextToken)->postJson('/mobile/voice-session')->assertNoContent();
        $cookie = $start->getCookie(config('session.cookie'), false)->getValue();
        $this->flushHeaders()->withUnencryptedCookie(config('session.cookie'), $cookie);
        Auth::forgetGuards();
        Auth::shouldUse('web');

        $this->get('/mobile/voice')->assertOk()
            ->assertSee('mobileVoice: true', false)->assertSee('data-voice-theme="light"', false);
        $this->get('/mobile/voice?theme=dark')->assertOk()->assertSee('data-voice-theme="dark"', false);
        $this->get('/mobile/voice?conversation_id='.$conversation->id)
            ->assertOk()->assertSee('voiceConversationId: '.$conversation->id, false);
        $this->get('/mobile/voice?conversation_id='.$foreign->id)->assertNotFound();
    }

    public function test_web_cookie_cannot_open_the_mobile_session(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'student']), 'web')
            ->postJson('/mobile/voice-session')
            ->assertForbidden();
    }

    public function test_anonymous_request_cannot_open_the_mobile_session(): void
    {
        $this->postJson('/mobile/voice-session')->assertUnauthorized();
    }
}
