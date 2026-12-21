<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use App\Notifications\ChatActivity;
use App\Notifications\TicketActivity;
use App\Services\FcmPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatNoticeSeparationTest extends TestCase
{
    use RefreshDatabase;

    public function test_chat_push_and_unread_count_are_separate_from_activity_notifications(): void
    {
        $sender = User::factory()->create(['name' => 'Người gửi', 'role' => 'staff']);
        $recipient = User::factory()->create(['role' => 'student']);
        $conversation = Conversation::create(['type' => 'direct', 'created_by_id' => $sender->id]);
        $conversation->participants()->attach([$sender->id, $recipient->id]);
        $chatRoute = '/api/chat/conversations/'.$conversation->id.'/messages';

        $legacyChat = $recipient->notifications()->create([
            'id' => (string) Str::uuid(), 'type' => ChatActivity::class,
            'data' => ['type' => 'chat', 'title' => 'Tin nhắn cũ'],
        ]);
        $ticketNotice = $recipient->notifications()->create([
            'id' => (string) Str::uuid(), 'type' => TicketActivity::class,
            'data' => ['type' => 'ticket', 'title' => 'Cập nhật phiếu'],
        ]);
        $this->mock(FcmPush::class)->shouldReceive('sendToUser')->once()->with(
            $recipient->id, 'Tin nhắn từ Người gửi', 'Đã kiểm tra xong.',
            ['type' => 'chat', 'conversation_id' => (string) $conversation->id],
        );

        Sanctum::actingAs($sender);
        $this->postJson($chatRoute, ['body' => 'Đã kiểm tra xong.'])->assertCreated();
        $this->assertDatabaseCount('notifications', 2);

        Sanctum::actingAs($recipient);
        $this->getJson('/api/notifications')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ticketNotice->id)->assertJsonPath('unread_count', 1);
        $this->patchJson('/api/notifications/'.$legacyChat->id.'/read')->assertNotFound();
        $this->patchJson('/api/notifications/read-all')->assertOk()->assertJsonPath('updated', 1);
        $this->assertNull($legacyChat->fresh()->read_at);

        $this->getJson('/api/chat/conversations')->assertOk()->assertJsonPath('data.0.unread_count', 1);
        $this->getJson($chatRoute)->assertOk()->assertJsonPath('data.0.body', 'Đã kiểm tra xong.');
        $this->getJson('/api/chat/conversations')->assertOk()->assertJsonPath('data.0.unread_count', 0);
    }

    public function test_opening_a_chat_notice_redirects_to_the_requested_conversation(): void
    {
        $recipient = User::factory()->create(['role' => 'student']);

        $this->actingAs($recipient)->get('/messages?conversation_id=42')
            ->assertRedirect('/customer/index?open_chat=1&conversation_id=42');
    }
}
