<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Room;
use App\Models\Ticket;
use App\Models\User;
use App\Services\IncidentBrief;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AssistantContinuityTest extends TestCase
{
    use RefreshDatabase;

    private int $id;
    private string $path;
    private Room $room;
    private array $responses = [];
    private array $prompts = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        config([
            'services.chat_assistant' => 'gemini',
            'services.gemini.key' => 'test-only',
            'services.openai.key' => 'test-only',
        ]);
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/auth_tokens')) {
                return Http::response(['name' => 'auth_tokens/test']);
            }
            $openai = str_ends_with($request->url(), '/chat/completions');
            if (! $openai && ! str_ends_with($request->url(), ':generateContent')) {
                throw new \LogicException('Unexpected provider request');
            }
            $this->prompts[] = json_encode($request[$openai ? 'messages' : 'contents'], JSON_UNESCAPED_UNICODE);
            $answer = array_shift($this->responses) ?? ['reply' => 'Bạn thấy đèn báo nào?'];
            if (is_int($answer)) {
                return Http::response([], $answer);
            }
            if (isset($answer['candidates']) || isset($answer['choices'])) {
                return Http::response($answer);
            }
            $json = json_encode($answer, JSON_UNESCAPED_UNICODE);
            return Http::response($openai
                ? ['choices' => [['message' => ['content' => $json]]]]
                : ['candidates' => [['content' => ['parts' => [['text' => $json]]]]]]);
        });
        Sanctum::actingAs(User::factory()->create(['role' => 'student']));
        $building = Building::create(['campus_id' => Campus::firstOrFail()->id, 'code' => 'H', 'name' => 'Dãy H']);
        $this->room = $building->rooms()->create(['code' => 'H301', 'name' => 'Phòng học H301', 'floor' => 3]);
        $building->rooms()->create(['code' => 'H303', 'name' => 'Phòng học H303', 'floor' => 3]);
        $this->start();
    }

    private function start(): void
    {
        $this->id = $this->postJson('/api/chat/assistant')->assertSuccessful()->json('data.id');
        $this->path = '/api/chat/conversations/'.$this->id;
    }

    private function send(string $text, array $extra = []): array
    {
        return $this->postJson($this->path.'/messages', ['body' => $text, ...$extra])
            ->assertCreated()->json();
    }

    private function draft(): array
    {
        return $this->getJson('/api/chat/assistant/draft?ai_conversation_id='.$this->id)->assertOk()->json();
    }

    private function confirm(): void
    {
        $candidate = $this->send('Máy chiếu phòng H301 không lên nguồn.')['confirm_room'];
        $this->assertSame('H301', $candidate['code']);
        $this->send('Xác nhận phòng H301.', ['confirm_label' => $candidate['label']]);
        $this->assertSame($this->room->id, $this->draft()['voice_room_id']);
    }

    public function test_chat_to_voice_to_chat_preserves_confirmed_location_and_failed_step(): void
    {
        $this->confirm();
        $voice = $this->postJson($this->path.'/voice')->assertOk()
            ->assertJsonPath('location.room_id', $this->room->id)->json();
        $this->assertSame('Máy chiếu phòng H301 không lên nguồn.', $voice['history'][0]['text']);
        $call = $this->path.'/voice/'.$voice['session'];
        $turn = ['turn' => 1, 'input' => 'Mình đã kiểm tra dây nguồn, vẫn không được.', 'output' => 'Cần nhân viên hỗ trợ.',
            'brief' => ['title' => 'Máy chiếu mất nguồn', 'description' => 'Đã kiểm tra dây nguồn tại H301.']];
        $this->postJson($call.'/turns', $turn)->assertOk();
        $this->postJson($call.'/turns', $turn)->assertOk();
        $this->postJson($call.'/end')->assertOk();
        $this->assertDatabaseCount('chat_messages', 6);
        $this->send('Bước tiếp theo là gì?');
        $prompt = end($this->prompts);
        $this->assertStringContainsString($turn['input'], $prompt);
        $this->assertStringContainsString($turn['brief']['description'], $prompt);
        $this->assertStringContainsString('Dãy H', $prompt);
        $this->assertDatabaseCount('tickets', 0);
        Notification::assertNothingSent();
    }

    public function test_inquiry_does_not_move_report_and_correction_invalidates_old_confirmation(): void
    {
        $this->confirm();
        $this->send('Phòng H303 ở đâu?');
        $this->assertSame('H301', $this->draft()['room_code']);
        $changed = $this->send('Không phải phòng H301 mà là H303.');
        $this->assertSame('H303', $changed['confirm_room']['code']);
        $this->assertNull($this->draft()['voice_room_id'] ?? null);
        $this->assertSame('H303', $this->draft()['room_code']);
        $this->assertStringNotContainsString('H301', $this->draft()['ai_title']);
        $this->assertStringNotContainsString('H301', $this->draft()['ai_description']);
        $this->assertStringContainsString('không lên nguồn', $this->draft()['ai_description']);
    }

    public function test_negating_the_previous_room_does_not_reoffer_it(): void
    {
        $this->confirm();
        $result = $this->send('Phòng H301 không đúng, mình chưa biết phòng nào.');
        $this->assertNull($result['confirm_room']);
        $this->assertNull($this->draft()['room_code']);
        $this->assertStringNotContainsString('H301', $this->draft()['ai_description']);
        $this->assertStringNotContainsString('không đúng', $this->draft()['ai_description']);
        $this->assertStringContainsString('không lên nguồn', $this->draft()['ai_description']);
    }

    public function test_read_only_question_about_equipment_in_another_room_does_not_change_location(): void
    {
        $this->confirm();
        $this->send('Phòng H303 có máy chiếu không?');
        $this->assertSame($this->room->id, $this->draft()['voice_room_id'] ?? null);
        $this->assertStringNotContainsString('có máy chiếu không', $this->draft()['ai_description']);
    }

    public function test_diagnostic_question_does_not_suppress_the_reported_location(): void
    {
        $this->send('Máy chiếu phòng H301 mất nguồn. Có cần báo kỹ thuật không?');
        $this->assertSame('H301', $this->draft()['room_code']);
        $this->assertStringContainsString('mất nguồn', $this->draft()['ai_description']);
    }

    public function test_stale_room_confirmation_from_second_tab_is_rejected(): void
    {
        $old = $this->send('Phòng H301')['confirm_room'];
        $this->send('Đổi sang H303.');
        $this->postJson($this->path.'/messages', ['body' => 'Xác nhận phòng H301.', 'confirm_label' => $old['label']])
            ->assertConflict();
        $this->assertSame('H303', $this->draft()['room_code']);
        $this->assertCount(2, $this->prompts);
    }

    public function test_starting_another_incident_discards_previous_location_and_suggestions(): void
    {
        $this->confirm();
        $this->send('Bắt đầu sự cố mới. Máy tính bị mất mạng.');
        $this->assertStringNotContainsString('H301', end($this->prompts));
        $draft = $this->draft();
        $this->assertNull($draft['room_code']);
        $this->assertStringNotContainsString('Máy chiếu', $draft['ai_description']);
        $this->assertStringContainsString('mất mạng', $draft['ai_description']);
    }

    public function test_a_wrong_room_in_model_output_is_not_copied_to_the_report(): void
    {
        $this->confirm();
        $this->responses[] = [
            'reply' => 'Bạn kiểm tra lại thông tin nhé.', 'needs_ticket' => true,
            'ticket_draft' => [
                'title' => 'Máy chiếu H303 bị hỏng',
                'description' => 'Máy chiếu H303 không lên nguồn.',
                'room_code' => 'H301',
            ],
        ];
        $this->send('Đèn vẫn tắt.');
        $draft = $this->draft();
        $this->assertSame('H301', $draft['room_code']);
        $this->assertStringNotContainsString('H303', $draft['ai_title']);
        $this->assertStringNotContainsString('H303', $draft['ai_description']);
        $this->assertStringContainsString('Đèn vẫn tắt', $draft['ai_description']);
    }

    public function test_after_rejecting_a_room_only_the_valid_symptom_is_kept(): void
    {
        $this->confirm();
        $this->send('H301 không đúng, có mùi khét ở máy chiếu.');
        $draft = $this->draft();
        $this->assertNull($draft['room_code']);
        $this->assertStringNotContainsString('H301', $draft['ai_description']);
        $this->assertStringContainsString('có mùi khét', $draft['ai_description']);
    }

    public function test_correcting_the_location_drops_the_original_room_even_when_reported_without_the_word_room(): void
    {
        $this->send('Máy chiếu ở H301 không lên nguồn.');
        $this->send('Không phải phòng H301 mà là H303.');
        $draft = $this->draft();
        $this->assertSame('H303', $draft['room_code']);
        $this->assertStringNotContainsString('H301', $draft['ai_title']);
        $this->assertStringNotContainsString('H301', $draft['ai_description']);
        $this->assertStringContainsString('Máy chiếu không lên nguồn', $draft['ai_description']);
    }

    public function test_restart_restricts_draft_and_both_providers_to_the_new_issue(): void
    {
        $this->confirm();
        $this->send('Sự cố khác: wifi không đăng nhập được.');
        $this->assertStringNotContainsString('H301', end($this->prompts));
        config(['services.chat_assistant' => 'openai']);
        $this->send('Vẫn lỗi.');
        $this->assertStringContainsString('wifi', end($this->prompts));
        $this->assertStringNotContainsString('Máy chiếu', end($this->prompts));
        $this->assertNull($this->draft()['room_code']);
        $voice = $this->postJson($this->path.'/voice')->assertOk()->json();
        $this->assertStringNotContainsString('H301', json_encode($voice['history']));
        $this->assertEmpty($voice['brief']);
    }

    public function test_retry_replays_both_messages_once_and_rejects_payload_change(): void
    {
        $key = (string) Str::uuid();
        $original = $this->send('Không vào được mạng', ['client_id' => $key]);
        $retry = $this->postJson($this->path.'/messages', ['body' => 'Không vào được mạng', 'client_id' => $key])->assertOk();
        $retry->assertJsonPath('data.id', $original['data']['id'])->assertJsonPath('assistant.id', $original['assistant']['id']);
        $this->postJson($this->path.'/messages', ['body' => 'Sự cố khác', 'client_id' => $key])->assertConflict();
        $this->assertDatabaseCount('chat_messages', 2);
        $this->assertCount(1, $this->prompts);
        $this->getJson($this->path.'/messages')->assertOk()->assertDontSee('request_digest')->assertDontSee('reply_to');
    }

    public function test_voice_retry_with_changed_transcript_must_not_return_a_false_saved_ack(): void
    {
        $session = $this->postJson($this->path.'/voice')->assertOk()->json('session');
        $url = $this->path.'/voice/'.$session.'/turns';
        $this->postJson($url, ['turn' => 1, 'input' => 'Mất mạng'])->assertOk();
        $this->postJson($url, ['turn' => 1, 'input' => 'Có khói'])->assertConflict();
        $this->assertDatabaseCount('chat_messages', 1);
    }

    public function test_partial_voice_note_cannot_hide_the_report_or_break_the_next_chat_draft(): void
    {
        $session = $this->postJson($this->path.'/voice')->assertOk()->json('session');
        $this->postJson($this->path.'/voice/'.$session.'/turns', [
            'turn' => 1, 'input' => 'Máy chiếu mất hình.',
            'brief' => ['title' => 'Máy chiếu'],
        ])->assertOk();
        $this->send('Đèn báo vẫn sáng.');
        $draft = $this->draft();
        $this->assertStringContainsString('Máy chiếu mất hình.', $draft['ai_description']);
        $this->assertStringContainsString('Đèn báo vẫn sáng.', $draft['ai_description']);
        $this->assertNull($draft['ai_summary']);
    }

    public function test_reordered_voice_fields_are_a_retry_but_rewriting_the_brief_is_a_conflict(): void
    {
        $session = $this->postJson($this->path.'/voice')->assertOk()->json('session');
        $url = $this->path.'/voice/'.$session.'/turns';
        $brief = ['title' => 'Mất mạng', 'description' => 'Máy tính không nhận dây mạng'];
        $turn = ['turn' => 1, 'input' => $brief['description'], 'brief' => $brief];
        $this->postJson($url, $turn)->assertOk();
        $turn['brief'] = array_reverse($brief, true);
        $this->postJson($url, array_reverse($turn, true))->assertOk();
        $turn['brief']['description'] = 'Đã khắc phục';
        $this->postJson($url, $turn)->assertConflict();
        $this->assertSame($brief['description'], $this->draft()['ai_description']);
        $this->assertDatabaseCount('chat_messages', 1);
    }

    public function test_printer_handoff_uses_the_device_not_the_computer_or_network_checked_by_the_reporter(): void
    {
        Category::create(['name' => 'Máy tính']);
        Category::create(['name' => 'Mạng / Wi-Fi']);
        $this->send('Máy in phòng H301 không kết nối với máy tính văn phòng.');
        $this->responses[] = [
            'reply' => 'Bạn kiểm tra bản nháp nhé.', 'needs_ticket' => true,
            'ticket_draft' => [
                'title' => 'Lỗi máy in không kết nối máy tính văn phòng - H301',
                'description' => "Thiết bị: Máy in\nSự cố: Không kết nối với máy tính văn phòng\nĐã thử và kết quả: Kiểm tra cáp mạng/Wi-Fi nhưng vẫn không in được.",
                'summary' => 'Máy in tại H301 vẫn không kết nối với máy tính sau khi kiểm tra cáp mạng.',
                'room_code' => 'H301', 'category_id' => null,
            ],
        ];
        $this->send('Đã kiểm tra cáp mạng/Wi-Fi nhưng vẫn không in được, nhờ kỹ thuật viên xử lý.');
        $form = $this->draft();
        $this->assertNotNull($form['ai_category_id']);
        $this->assertSame('Máy in', Category::findOrFail($form['ai_category_id'])->name);
        $this->assertSame('H301', $form['room_code']);
        $this->assertNotNull($form['ai_summary']);
        $this->assertDatabaseCount('tickets', 0);
        $this->postJson('/api/tickets', [
            'ai_conversation_id' => $this->id, 'room_code' => $form['room_code'],
            'category_id' => $form['ai_category_id'], 'title' => $form['ai_title'],
            'description' => $form['ai_description'], 'incident_summary' => $form['ai_summary'],
        ])->assertCreated();
        $ticket = Ticket::sole();
        $this->assertSame('Máy in', $ticket->equipment_label);
        $this->assertSame($form['ai_summary'], $ticket->incident_summary);
        $this->assertSame($this->room->id, $ticket->room_id);
    }

    public function test_voice_draft_rechecks_category_against_the_current_catalog_and_respects_manual_edits(): void
    {
        $printer = Category::firstOrCreate(['name' => 'Máy in']);
        $computer = Category::create(['name' => 'Máy tính']);
        $session = $this->postJson($this->path.'/voice')->assertOk()->json('session');
        $brief = [
            'title' => 'Máy in không kết nối máy tính',
            'description' => "Thiết bị: Máy in\nSự cố: Không kết nối với máy tính",
            'summary' => 'Máy in chưa thể kết nối với máy tính.',
            'category_id' => $computer->id,
        ];
        $this->postJson($this->path.'/voice/'.$session.'/turns', [
            'turn' => 1, 'input' => 'Máy in không kết nối với máy tính', 'brief' => $brief,
        ])->assertOk();
        $form = $this->getJson('/api/chat/assistant/draft?voice_session='.$session)->assertOk()->json();
        $this->assertSame($printer->id, $form['ai_category_id']);
        $this->assertSame($form, $this->draft());
        $this->assertNotNull($form['ai_summary']);
        $this->postJson('/api/tickets', [
            'voice_session' => $session, 'room_code' => 'H301', 'category_id' => $computer->id,
            'title' => $form['ai_title'], 'description' => $form['ai_description'],
            'incident_summary' => $form['ai_summary'],
        ])->assertCreated();
        $this->assertSame($computer->id, Ticket::sole()->category_id);
        $this->assertNull(Ticket::sole()->incident_summary);
    }

    public function test_voice_draft_does_not_return_a_deleted_category_or_reuse_it_for_an_unknown_device(): void
    {
        $old = Category::create(['name' => 'Máy tính']);
        $session = $this->postJson($this->path.'/voice')->assertOk()->json('session');
        $this->postJson($this->path.'/voice/'.$session.'/turns', [
            'turn' => 1, 'input' => 'Máy quét không hoạt động',
            'brief' => ['title' => 'Lỗi máy quét', 'description' => 'Thiết bị: Máy quét', 'category_id' => $old->id],
        ])->assertOk();
        $old->delete();
        $this->assertNull($this->draft()['ai_category_id']);
        $new = Category::create(['name' => 'Máy quét']);
        $this->assertSame($new->id, $this->draft()['ai_category_id']);
    }

    public function test_without_model_notes_only_an_unambiguous_current_issue_prefills_the_category(): void
    {
        $projector = Category::create(['name' => 'Máy chiếu']);
        $network = Category::create(['name' => 'Mạng / Wi-Fi']);
        $this->send('May chieu phong H301 khong len hinh');
        $this->assertSame($projector->id, $this->draft()['ai_category_id']);
        $this->send('Sự cố mới. Wifi cả phòng không truy cập được.');
        $this->assertSame($network->id, $this->draft()['ai_category_id']);
        $this->send('Sự cố mới. Máy chiếu và máy in đều không hoạt động.');
        $this->assertNull($this->draft()['ai_category_id']);
        $this->send('Sự cố mới. Chưa rõ thiết bị nào bị lỗi.');
        $this->assertNull($this->draft()['ai_category_id']);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_an_unsolved_connection_problem_prefills_the_subject_even_without_a_model_draft(): void
    {
        Category::create(['name' => 'Máy tính']);
        Category::create(['name' => 'Mạng / Wi-Fi']);
        $this->send('Máy in phòng H301 không kết nối được với máy tính văn phòng.');
        $this->send('Đã kiểm tra Wi-Fi mà vẫn không in được.');
        $this->assertSame(Category::where('name', 'Máy in')->sole()->id, $this->draft()['ai_category_id']);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_a_device_correction_takes_precedence_over_the_first_report(): void
    {
        $computer = Category::create(['name' => 'Máy tính']);
        $this->send('Máy in ở H301 không lên nguồn.');
        $this->send('Đính chính, không phải máy in mà là máy tính không lên nguồn.');
        $form = $this->draft();
        $this->assertSame($computer->id, $form['ai_category_id']);
        $this->assertStringContainsString('máy tính', $form['ai_title']);
        $this->assertStringNotContainsString('máy in', mb_strtolower($form['ai_title']));
        $this->assertNull($form['ai_summary']);
    }

    public function test_a_correction_after_a_saved_draft_does_not_keep_the_first_category(): void
    {
        $computer = Category::create(['name' => 'Máy tính']);
        $this->responses[] = [
            'reply' => 'Mời bạn kiểm tra.', 'needs_ticket' => true,
            'ticket_draft' => ['title' => 'Máy in hỏng', 'description' => 'Thiết bị: Máy in'],
        ];
        $this->send('Máy in không lên nguồn. Nhờ IT xử lý.');
        $this->assertSame(Category::where('name', 'Máy in')->sole()->id, $this->draft()['ai_category_id']);
        $this->send('Không phải máy in mà là máy tính bị mất nguồn.');
        $this->assertSame($computer->id, $this->draft()['ai_category_id']);
    }

    private function networkReport(): array
    {
        $category = Category::create(['name' => 'Máy tính', 'color' => '#008689']);
        $this->confirm();
        $this->send('Bắt đầu sự cố mới. Máy tính phòng H301 mất mạng.');
        $draft = [
            'title' => 'Máy tính phòng H301 mất mạng',
            'description' => 'Máy tính mất mạng. Đã cắm lại dây mạng nhưng vẫn không có tín hiệu mạng.',
            'summary' => 'Máy tính mất mạng sau khi đã cắm lại dây mạng.',
            'room_code' => 'H301', 'category_id' => $category->id,
        ];
        $this->responses[] = ['reply' => 'Bạn có thể kiểm tra bản nháp.', 'needs_ticket' => true, 'ticket_draft' => $draft];
        $this->send('Đã cắm lại dây mạng nhưng vẫn không có tín hiệu mạng.');
        $form = $this->draft();
        $this->assertSame($draft['summary'], $form['ai_summary']);
        $this->assertSame($category->id, $form['ai_category_id']);
        $this->assertDatabaseCount('tickets', 0);
        return [
            'ai_conversation_id' => $this->id, 'room_code' => $form['room_code'], 'room_id' => $this->room->id,
            'category_id' => $form['ai_category_id'], 'title' => $form['ai_title'],
            'description' => $form['ai_description'], 'incident_summary' => $form['ai_summary'],
        ];
    }

    public function test_report_persists_reviewed_summary_and_renders_preparation_for_wired_network(): void
    {
        $payload = $this->networkReport();
        $this->postJson('/api/tickets', $payload)->assertCreated();
        $ticket = Ticket::sole();
        $this->assertSame($payload['incident_summary'], $ticket->incident_summary);
        $this->assertSame($payload['description'], $ticket->description);
        $this->assertSame('ESCALATED', Conversation::findOrFail($this->id)->status);
        $this->getJson('/api/tickets/'.$ticket->id)->assertOk()
            ->assertJsonPath('data.incident_brief.summary', $ticket->incident_summary)
            ->assertJsonPath('data.incident_brief.ai', true)
            ->assertJsonPath('data.incident_brief.tools', ['Cáp mạng dự phòng', 'máy kiểm tra cáp mạng'])
            ->assertJsonPath('data.description', $ticket->description);
        $this->view('shared.incident-brief', compact('ticket'))
            ->assertSeeText($ticket->incident_summary)->assertSeeText('Cáp mạng dự phòng')
            ->assertSeeText('máy kiểm tra cáp mạng')->assertSeeText($ticket->description);
    }

    public function test_edited_incident_cannot_keep_the_old_summary_or_wired_tools(): void
    {
        $payload = $this->networkReport();
        $payload['description'] = 'Máy tính chỉ mất kết nối Wi-Fi.';
        $this->postJson('/api/tickets', $payload)->assertCreated();
        $ticket = Ticket::sole();
        $this->assertNull($ticket->incident_summary);
        $this->assertSame($payload['description'], $ticket->description);
        $this->assertSame([], IncidentBrief::forTicket($ticket)['tools']);
    }

    public function test_a_directory_question_in_the_same_message_cannot_hide_a_new_hazard(): void
    {
        $this->networkReport();
        $this->send('Phòng H303 ở đâu? Máy tính đang có mùi khét.');
        $form = $this->draft();
        $this->assertSame('H301', $form['room_code']);
        $this->assertNull($form['ai_summary']);
        $this->assertStringContainsString('mùi khét', $form['ai_description']);
        $this->assertStringNotContainsString('H303', $form['ai_description']);
    }

    public function test_older_tab_cannot_submit_a_summary_after_new_symptoms(): void
    {
        $payload = $this->networkReport();
        $this->send('Bây giờ còn có mùi khét.');
        $form = $this->draft();
        $this->assertNull($form['ai_summary']);
        $this->assertStringContainsString('mùi khét', $form['ai_description']);
        $this->postJson('/api/tickets', $payload)->assertCreated();
        $this->assertNull(Ticket::sole()->incident_summary);
    }

    public function test_short_hazard_update_invalidates_the_earlier_draft_summary_and_tool_recommendations(): void
    {
        $payload = $this->networkReport();
        $this->send('Ổ điện đang cháy.');
        $draft = $this->draft();
        $this->assertStringContainsString('Ổ điện đang cháy.', $draft['ai_description']);
        $this->assertNull($draft['ai_summary']);
        $this->postJson('/api/tickets', $payload)->assertCreated();
        $this->assertNull(Ticket::sole()->incident_summary);
        $this->assertSame([], IncidentBrief::forTicket(new Ticket([
            'title' => $draft['ai_title'], 'description' => $draft['ai_description'],
        ]))['tools']);
    }

    public function test_a_new_generated_draft_cannot_erase_a_hazard_in_the_current_incident(): void
    {
        $this->send('Máy chiếu có khói.');
        $this->responses[] = [
            'reply' => 'Bạn kiểm tra thông tin trên biểu mẫu.', 'needs_ticket' => true,
            'ticket_draft' => [
                'title' => 'Máy chiếu mất hình', 'description' => 'Màn hình không hiển thị.',
                'summary' => 'Máy chiếu không hiển thị hình ảnh.',
            ],
        ];
        $this->send('Màn hình không hiển thị. Nhờ nhân viên xử lý.');
        $draft = $this->draft();
        $this->assertStringContainsString('Máy chiếu có khói.', $draft['ai_description']);
        $this->assertNull($draft['ai_summary']);
        $this->send('Sự cố khác: máy tính mất mạng.');
        $this->assertStringNotContainsString('có khói', $this->draft()['ai_description']);
    }

    public function test_projector_power_light_is_distinct_from_video_signal_and_hazards_stay_visible(): void
    {
        $ticket = new Ticket(['equipment_label' => 'Máy chiếu', 'title' => 'Máy chiếu phòng H301 không lên nguồn',
            'description' => 'Đã kiểm tra dây nguồn nhưng máy không có tín hiệu đèn báo.']);
        $this->assertSame(['Đồng hồ đo điện', 'dây nguồn tương thích'], IncidentBrief::forTicket($ticket)['tools']);
        $ticket->description .= ' Có mùi khét.';
        $this->assertSame(['summary' => null, 'ai' => false, 'tools' => []], IncidentBrief::forTicket($ticket));
        $this->view('shared.incident-brief', compact('ticket'))->assertSeeText('mùi khét')->assertDontSeeText('Dụng cụ gợi ý');
    }

    public function test_history_pins_the_instruction_together_with_a_short_result_after_many_messages(): void
    {
        $this->responses[] = ['reply' => 'Bạn kiểm tra đầu cắm HDMI được không?'];
        $this->send('Màn hình máy chiếu báo No Signal.');
        $this->send('Thử rồi, vẫn vậy.');
        $chat = Conversation::findOrFail($this->id);
        for ($i = 0; $i < 22; $i++) {
            $chat->messages()->create(['sender_type' => $i % 2 === 0 ? 'user' : 'assistant', 'body' => "Tin tiếp theo $i"]);
        }
        $this->send('Nhắc lại giúp mình bước đã thực hiện.');
        $prompt = end($this->prompts);
        $this->assertStringContainsString('đầu cắm HDMI', $prompt);
        $this->assertStringContainsString('Thử rồi, vẫn vậy.', $prompt);
        $this->assertSame(1, substr_count($prompt, 'No Signal'));
    }

    public function test_chat_provider_retains_all_configured_limits(): void
    {
        $this->assertSame((int) env('OPENAI_CHAT_TIMEOUT', 25), config('services.openai.timeout'));
        $this->assertSame((int) env('OPENAI_CHAT_MAX_OUTPUT_TOKENS', 500), config('services.openai.max_output_tokens'));
        $this->assertSame((float) env('OPENAI_CHAT_MONTHLY_BUDGET_USD', 7), config('services.openai.monthly_budget_usd'));
        $this->assertSame(env('OPENAI_CHAT_MODEL', env('OPENAI_MODEL', 'gpt-4.1-mini')), config('services.openai.model'));
    }

    public function test_provider_outage_preserves_draft_and_is_excluded_from_the_next_prompt(): void
    {
        $this->responses = [['needs_ticket' => true, 'reply' => 'Bạn kiểm tra bản nháp nhé.',
            'ticket_draft' => ['title' => 'Máy chiếu mất hình', 'description' => 'Máy chiếu báo No Signal.']], 503];
        $this->send('Máy chiếu báo No Signal. Nhờ nhân viên hỗ trợ.');
        $error = $this->send('Tiếp')['assistant'];
        $this->assertTrue($error['metadata']['unavailable']);
        $this->assertSame('Máy chiếu mất hình', $this->draft()['ai_title']);
        $this->send('Có ai hỗ trợ không?');
        $this->assertStringNotContainsString($error['body'], end($this->prompts));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('blockedResponses')]
    public function test_blocked_provider_content_cannot_become_a_reply_or_ticket_draft(string $provider, array $response): void
    {
        config(['services.chat_assistant' => $provider]);
        $this->responses[] = $response;
        $answer = $this->send('Máy tính mất mạng.')['assistant'];
        $this->assertTrue($answer['metadata']['unavailable'] ?? false);
        $this->assertArrayNotHasKey('ticket_draft', $answer['metadata']);
        $this->assertSame('Máy tính mất mạng.', $this->draft()['ai_description']);
        $this->getJson($this->path.'/messages')->assertOk()->assertDontSee('BLOCKED_CONTENT');
        $this->assertDatabaseCount('tickets', 0);
    }

    public static function blockedResponses(): array
    {
        $text = json_encode([
            'reply' => 'BLOCKED_CONTENT', 'needs_ticket' => true,
            'ticket_draft' => ['title' => 'BLOCKED_CONTENT', 'description' => 'BLOCKED_CONTENT'],
        ]);
        return [
            'Gemini' => ['gemini', ['candidates' => [[
                'finishReason' => 'SAFETY', 'content' => ['parts' => [['text' => $text]]],
            ]]]],
            'Gemini prompt blocked' => ['gemini', [
                'promptFeedback' => ['blockReason' => 'SAFETY'],
                'candidates' => [['content' => ['parts' => [['text' => $text]]]]],
            ]],
            'OpenAI' => ['openai', ['choices' => [[
                'finish_reason' => 'content_filter', 'message' => ['content' => $text],
            ]]]],
            'OpenAI refusal' => ['openai', ['choices' => [[
                'finish_reason' => 'stop', 'message' => ['refusal' => 'refused', 'content' => $text],
            ]]]],
        ];
    }

    public function test_chat_does_not_announce_or_promise_submission_while_offering_a_draft(): void
    {
        $messages = [
            'Dạ, em gửi phiếu yêu cầu hỗ trợ, Thầy kiểm tra lại thông tin giúp em nhé.',
            'Mình sẽ gửi phiếu cho kỹ thuật viên.',
            'Bạn kiểm tra thông tin rồi bấm Gửi phiếu để xác nhận.',
        ];
        foreach ($messages as $reply) {
            $text = json_encode(['reply' => $reply, 'needs_ticket' => true,
                'ticket_draft' => ['title' => 'Mất hình', 'description' => 'Máy chiếu không có hình.']]);
            $this->responses[] = ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => $text]]]]]];
        }
        foreach ($messages as $i => $reply) {
            $this->start();
            $answer = $this->send('Máy chiếu không có hình. Nhờ kỹ thuật hỗ trợ.')['assistant'];
            if ($i < 2) {
                $this->assertStringContainsString('chưa gửi phiếu', $answer['body']);
            } else {
                $this->assertSame($reply, $answer['body']);
            }
            $this->assertTrue($answer['metadata']['offer_draft']);
            $this->assertDatabaseCount('tickets', 0);
        }
    }

    public function test_completed_chat_responses_offer_a_draft_and_never_send_it_for_the_user(): void
    {
        $text = json_encode([
            'reply' => 'Mình đã gửi phiếu.', 'needs_ticket' => true,
            'ticket_draft' => ['title' => 'Mất hình', 'description' => 'Máy chiếu không có hình.'],
        ]);
        $this->responses = [
            ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => $text]]]]]],
            ['choices' => [['finish_reason' => 'stop', 'message' => ['refusal' => null, 'content' => $text]]]],
        ];
        foreach (['gemini', 'openai'] as $provider) {
            config(['services.chat_assistant' => $provider]);
            $this->start();
            $answer = $this->send('Máy chiếu không có hình. Nhờ kỹ thuật hỗ trợ.')['assistant'];
            $this->assertStringNotContainsString('đã gửi phiếu', $answer['body']);
            $this->assertTrue($answer['metadata']['offer_draft']);
            $this->assertSame('Mất hình', $this->draft()['ai_title']);
            $this->assertDatabaseCount('tickets', 0);
        }
        Notification::assertNothingSent();
    }

    public function test_other_accounts_cannot_read_or_modify_conversation_or_voice(): void
    {
        $this->send('Thông tin chỉ có trong phiên của tôi');
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->getJson($this->path.'/messages')->assertForbidden();
        $this->postJson($this->path.'/messages', ['body' => 'Xin chào'])->assertForbidden();
        $this->postJson($this->path.'/voice')->assertForbidden();
        $this->getJson('/api/chat/assistant/draft?ai_conversation_id='.$this->id)->assertNotFound();
        $this->start();
        $this->send('Trợ lý ơi');
        $this->assertStringNotContainsString('Thông tin chỉ có', end($this->prompts));
    }
}
