<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PrivateTicketChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_two_person_history_is_restored_under_the_correct_contact(): void
    {
        $student = User::factory()->create(['role' => 'student', 'name' => 'Sinh viên']);
        $manager = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $outsider = User::factory()->create(['role' => 'staff']);
        $conversation = Conversation::create(['type' => 'support', 'created_by_id' => $student->id]);
        $conversation->participants()->attach([$manager->id, $student->id]);
        $message = $conversation->messages()->create([
            'user_id' => $manager->id, 'sender_type' => 'user', 'body' => 'Tin nhắn riêng cũ',
        ]);
        $inbox = '/api/chat/conversations';
        $history = $inbox.'/'.$conversation->id.'/messages';

        Sanctum::actingAs($manager);
        $this->getJson($inbox)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'direct')->assertJsonPath('data.0.title', $student->name)
            ->assertJsonPath('data.0.last_message.id', $message->id);
        $this->getJson($history)->assertOk()->assertJsonPath('data.0.body', 'Tin nhắn riêng cũ');
        $this->postJson($inbox, ['user_id' => $student->id])->assertCreated()
            ->assertJsonPath('data.id', $conversation->id);
        $this->deleteJson($inbox.'/'.$conversation->id)->assertOk();
        $this->getJson($inbox)->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($student);
        $this->getJson($inbox)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', $manager->name);
        $this->postJson($history, ['body' => 'Tin nhắn mới'])->assertCreated();

        Sanctum::actingAs($manager);
        $this->getJson($inbox)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($history)->assertOk()->assertJsonCount(2, 'data');

        Sanctum::actingAs($outsider);
        $this->getJson($inbox)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($history)->assertForbidden();
        $this->assertDatabaseCount('conversations', 1);
    }

    public function test_groups_with_a_removed_member_or_former_assignee_are_still_archived(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $manager = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $technician = User::factory()->create(['role' => 'staff']);
        $formerMember = Conversation::create(['type' => 'support', 'created_by_id' => $student->id]);
        $formerMember->participants()->attach([$manager->id, $student->id]);
        $formerMember->messages()->create([
            'user_id' => $technician->id, 'sender_type' => 'user', 'body' => 'Tin nhắn của thành viên cũ',
        ]);
        $formerAssignee = Conversation::create(['type' => 'support', 'created_by_id' => $student->id]);
        $formerAssignee->participants()->attach([$manager->id, $student->id]);
        $formerAssignee->messages()->create([
            'sender_type' => 'system', 'body' => 'Lịch sử phân công nhóm',
            'metadata' => ['event' => 'ticket_assigned', 'staff_id' => $technician->id],
        ]);

        Sanctum::actingAs($manager);
        $inbox = '/api/chat/conversations';
        $this->getJson($inbox)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($inbox.'/'.$formerMember->id.'/messages')->assertNotFound();
        $this->getJson($inbox.'/'.$formerAssignee->id.'/messages')->assertNotFound();
        $this->postJson($inbox, ['user_id' => $student->id])->assertCreated()
            ->assertJsonPath('data.type', 'direct');
        $this->assertDatabaseCount('chat_messages', 2);
    }

    public function test_assigning_the_ticket_opens_a_private_chat_for_the_reporter_and_technician(): void
    {
        Storage::fake('public');
        Notification::fake();
        $campus = Campus::firstOrFail();
        $building = Building::create(['campus_id' => $campus->id, 'code' => 'CHAT', 'name' => 'Tòa An']);
        $room = $building->rooms()->create(['code' => '101', 'name' => 'Phòng 101']);
        $category = Category::create(['name' => 'Thiết bị']);
        $student = User::factory()->create(['role' => 'student']);
        $manager = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $manager->campuses()->attach($campus);
        $technician = User::factory()->create(['role' => 'staff', 'is_system_admin' => true]);
        $technician->campuses()->attach($campus);
        $technician->categories()->attach($category);
        $replacement = User::factory()->create(['role' => 'staff', 'is_system_admin' => true]);
        $replacement->campuses()->attach($campus);
        $replacement->categories()->attach($category);

        $legacy = Conversation::create(['type' => 'support', 'created_by_id' => $student->id]);
        $legacy->participants()->attach([$student->id, $manager->id, $technician->id]);
        $archived = $legacy->messages()->create([
            'user_id' => $technician->id, 'sender_type' => 'user', 'body' => 'Tin nhắn nhóm cũ',
        ]);

        Sanctum::actingAs($student);
        $ticketId = $this->postJson('/api/tickets', [
            'room_id' => $room->id, 'room_code' => $room->code, 'category_id' => $category->id,
            'title' => 'Máy chiếu không lên hình', 'description' => 'Cần kiểm tra máy chiếu',
            'attachments' => [UploadedFile::fake()->image('incident.png')],
        ])->assertCreated()->json('data.id');
        $ticket = Ticket::findOrFail($ticketId);
        $this->getJson('/api/chat/conversations')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/chat/support')->assertUnprocessable();

        Sanctum::actingAs($manager);
        $assignment = [
            'staff_id' => $technician->id, 'scheduled_at' => now()->addDay()->toDateTimeString(),
            'note' => 'Kiểm tra máy chiếu',
        ];
        $this->postJson('/api/admin/tickets/'.$ticket->id.'/assign', $assignment)->assertOk();
        $this->getJson('/api/chat/conversations')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/chat/conversations/'.$legacy->id.'/messages')->assertNotFound();
        $this->assertDatabaseHas('chat_messages', ['id' => $archived->id, 'conversation_id' => $legacy->id]);

        Sanctum::actingAs($technician);
        $chatId = $this->getJson('/api/chat/conversations')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'direct')->assertJsonPath('data.0.participants.0.id', $student->id)
            ->json('data.0.id');
        $chatRoute = '/api/chat/conversations/'.$chatId.'/messages';
        $this->getJson($chatRoute)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.metadata.ticket_number', $ticket->ticket_number);
        $messageId = $this->postJson($chatRoute, ['body' => 'Mình đang kiểm tra'])->assertCreated()->json('data.id');

        Sanctum::actingAs($student);
        $this->postJson('/api/chat/support')->assertOk()->assertJsonPath('data.id', $chatId);
        $this->getJson($chatRoute)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.body', 'Mình đang kiểm tra');

        Sanctum::actingAs($manager);
        $managerChatId = $this->postJson('/api/chat/conversations', ['user_id' => $student->id])
            ->assertCreated()->assertJsonPath('data.type', 'direct')->json('data.id');
        $this->assertNotSame($chatId, $managerChatId);
        $managerRoute = '/api/chat/conversations/'.$managerChatId.'/messages';
        $this->getJson($managerRoute)->assertOk()->assertJsonCount(0, 'data');
        $this->postJson($managerRoute, ['body' => 'Bạn có cần hỗ trợ thêm không?'])->assertCreated();
        $this->getJson($chatRoute)->assertForbidden();
        $this->postJson($chatRoute, ['body' => 'Tin từ quản lý'])->assertForbidden();
        $this->get('/api/chat/messages/'.$messageId.'/image')->assertForbidden();

        $this->postJson('/api/admin/tickets/'.$ticket->id.'/assign', array_replace($assignment, [
            'staff_id' => $replacement->id,
        ]))->assertOk();
        Sanctum::actingAs($replacement);
        $replacementId = $this->getJson('/api/chat/conversations')->assertOk()->assertJsonCount(1, 'data')->json('data.0.id');
        $this->assertNotSame($chatId, $replacementId);
        $this->getJson('/api/chat/conversations/'.$replacementId.'/messages')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.metadata.ticket_id', $ticket->id);
        $this->getJson($chatRoute)->assertForbidden();
        $this->getJson($managerRoute)->assertForbidden();
    }
}
