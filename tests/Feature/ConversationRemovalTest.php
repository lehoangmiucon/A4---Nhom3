<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConversationRemovalTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'student'): User
    {
        return User::create(['name' => 'Test', 'email' => uniqid().'@example.test', 'password' => 'Password123!', 'role' => $role, 'email_verified_at' => now()]);
    }

    private function conversation(User $user, User $other, string $type = 'direct'): Conversation
    {
        $conversation = Conversation::create(['type' => $type, 'created_by_id' => $user->id]);
        $conversation->participants()->attach([$user->id, $other->id]);
        ChatMessage::create(['conversation_id' => $conversation->id, 'user_id' => $other->id, 'sender_type' => 'user', 'body' => 'Tin cũ']);
        return $conversation;
    }

    public function test_removal_hides_only_for_requester_and_preserves_history(): void
    {
        $user = $this->user(); $other = $this->user('staff');
        $conversation = $this->conversation($user, $other);
        Sanctum::actingAs($user);
        $this->deleteJson('/api/chat/conversations/'.$conversation->id)->assertOk();
        $this->getJson('/api/chat/conversations')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('chat_messages', 1);
        $this->assertDatabaseCount('conversation_user', 2);
        Sanctum::actingAs($other);
        $this->getJson('/api/chat/conversations')->assertOk()->assertJsonPath('data.0.id', $conversation->id);
        $this->getJson('/api/chat/conversations/'.$conversation->id.'/messages')->assertOk()->assertJsonPath('data.0.body', 'Tin cũ');
    }

    public function test_new_message_restores_thread_and_counts_only_new_unread_messages(): void
    {
        $user = $this->user(); $other = $this->user('staff');
        $conversation = $this->conversation($user, $other);
        Sanctum::actingAs($user);
        $this->deleteJson('/api/chat/conversations/'.$conversation->id)->assertOk();
        ChatMessage::create(['conversation_id' => $conversation->id, 'user_id' => $other->id, 'sender_type' => 'user', 'body' => 'Tin mới']);
        $this->getJson('/api/chat/conversations')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.unread_count', 1);
    }

    public function test_nonparticipant_cannot_remove_another_users_conversation(): void
    {
        $user = $this->user(); $other = $this->user('staff');
        $conversation = $this->conversation($user, $other);
        Sanctum::actingAs($this->user('admin'));
        $this->deleteJson('/api/chat/conversations/'.$conversation->id)->assertForbidden();
        $this->assertDatabaseHas('conversation_user', ['conversation_id' => $conversation->id, 'user_id' => $user->id, 'hidden_through_message_id' => null]);
    }

    public function test_explicitly_reopening_direct_support_and_ai_threads_restores_the_same_thread(): void
    {
        foreach (['direct', 'support', 'assistant'] as $type) {
            $user = $this->user($type === 'direct' ? 'staff' : 'student');
            $other = $this->user('admin');
            $conversation = $this->conversation($user, $other, $type);
            Sanctum::actingAs($user);
            $this->deleteJson('/api/chat/conversations/'.$conversation->id)->assertOk();
            $url = $type === 'direct' ? '/api/chat/conversations' : '/api/chat/'.$type;
            $this->postJson($url, $type === 'direct' ? ['user_id' => $other->id] : [])
                ->assertSuccessful()->assertJsonPath('data.id', $conversation->id);
            $this->getJson('/api/chat/conversations')->assertOk()->assertJsonPath('data.0.id', $conversation->id);
        }
    }

    public function test_empty_thread_stays_hidden_until_a_message_arrives(): void
    {
        $user = $this->user();
        $conversation = Conversation::create(['type' => 'assistant', 'created_by_id' => $user->id]);
        $conversation->participants()->attach($user->id);
        Sanctum::actingAs($user);
        $this->deleteJson('/api/chat/conversations/'.$conversation->id)->assertOk();
        $this->getJson('/api/chat/conversations')->assertOk()->assertJsonCount(0, 'data');
        ChatMessage::create(['conversation_id' => $conversation->id, 'sender_type' => 'assistant', 'body' => 'Xin chào']);
        $this->getJson('/api/chat/conversations')->assertOk()->assertJsonCount(1, 'data');
    }
}
