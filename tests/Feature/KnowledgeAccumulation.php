<?php

namespace Tests\Feature;

use App\Models\KnowledgeAttempt;
use App\Models\KnowledgeGuide;
use App\Models\Ticket;
use App\Services\Knowledge\GuideSource;
use App\Services\Knowledge\KnowledgeCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;

trait KnowledgeAccumulation
{
    private function publication(array $changes = []): array
    {
        return $changes + [
            'action' => 'publish', 'safe' => 1, 'title' => 'Máy chiếu không nhận HDMI',
            'conditions' => 'Có nút Source', 'steps' => "Nhấn nút Source\nChọn HDMI 1",
            'verification' => 'Đã thấy hình ảnh',
        ];
    }

    private function publishSource(int $source, array $changes = []): KnowledgeGuide
    {
        $guide = $this->guide('in_review', $source);
        $this->actingAs($this->admin)->postJson('/knowledge/guides/'.$guide->id, $this->publication($changes))->assertRedirect();

        return $guide->refresh();
    }

    private function replaceGuide(KnowledgeGuide $guide, array $changes): KnowledgeGuide
    {
        $this->actingAs($this->admin)->postJson('/knowledge/guides/'.$guide->id, ['action' => 'revise'])->assertRedirect();
        $revision = KnowledgeGuide::where('source_id', $guide->source_id)->where('status', 'draft')->sole();
        $url = '/knowledge/guides/'.$revision->id;
        $this->postJson($url, ['action' => 'submit'] + $this->publication($changes))->assertRedirect();
        $this->postJson($url, $this->publication($changes))->assertRedirect();

        return $revision->refresh();
    }

    public function test_same_method_keeps_links_aliases_and_completed_evidence_across_versions(): void
    {
        $first = $this->publishSource(42);
        $second = $this->publishSource(43, ['title' => 'Màn hình đen']);
        $this->assertSame('merged', $second->status);
        KnowledgeAttempt::create([
            'guide_id' => $first->id, 'user_id' => $this->student->id, 'equipment_id' => $this->device->id,
            'room_id' => $this->room->id, 'snapshot' => ['version' => 1], 'result' => 'success',
        ]);
        $new = $this->replaceGuide($first, ['title' => 'Máy chiếu chưa nhận tín hiệu']);
        $this->assertEquals($new->id, $second->refresh()->merged_into);
        $this->assertEquals($first->id, KnowledgeAttempt::sole()->guide_id);
        $this->get('/admin/pages/knowledge?state=published')->assertOk()
            ->assertSee('<strong>1</strong> thành công', false);
        $this->actingAs($this->student)->get($this->url().'&guide='.$second->merged_into)
            ->assertOk()->assertSee($new->title)->assertDontSee('Hướng dẫn không còn hiệu lực');
        foreach ([$this->url(), '/customer/knowledge?room_id='.$this->room->id] as $url) {
            $this->get($url.'&q='.urlencode('Màn hình đen'))->assertOk()->assertSee($new->title)
                ->assertSee('3 lần thành công')->assertDontSee('Dữ liệu riêng');
        }
        $this->assertEquals($new->id, app(KnowledgeCatalog::class)->search($this->device, 'Màn hình đen')->sole()->id);
    }

    public function test_withdrawal_or_changed_method_returns_attached_cases_for_review(): void
    {
        $first = $this->publishSource(42);
        $case = $this->publishSource(43);
        $new = $this->replaceGuide($first, ['steps' => 'Chọn chế độ trình chiếu']);
        $this->assertSame('in_review', $case->refresh()->status);
        $this->assertNull($case->merged_into);
        $this->assertNull($case->reviewer_id);
        $linked = $this->publishSource(44, ['steps' => 'Chọn chế độ trình chiếu']);
        $this->assertSame('merged', $linked->status);
        $this->postJson('/knowledge/guides/'.$new->id, ['action' => 'withdraw', 'reason' => 'Đổi cấu hình'])->assertRedirect();
        $this->assertSame('in_review', $linked->refresh()->status);
        $this->assertNull($linked->merged_into);
        $this->assertCount(0, KnowledgeGuide::available()->get());
    }

    public function test_punctuation_and_spacing_merge_but_scope_overlap_has_one_result_per_machine(): void
    {
        $first = $this->publishSource(42);
        $same = $this->publishSource(43, ['steps' => "NHẤN   nút Source.\nChọn HDMI 1."]);
        $this->assertSame('merged', $same->status);
        $this->assertEquals($first->id, $same->merged_into);
        $shared = $this->publishSource(44, ['compatible' => 1, 'decision' => 'separate']);
        $this->assertSame('published', $shared->status);
        $this->actingAs($this->student)->get($this->url())->assertOk()->assertSee('1 hướng dẫn')->assertSee('3 lần thành công');
        $other = $this->room->equipment()->create(['name' => 'Máy khác', 'category_id' => $this->device->category_id, 'status' => 'active']);
        $catalog = app(KnowledgeCatalog::class);
        $this->assertEquals($shared->id, $catalog->search($other, 'HDMI')->sole()->id);
        $this->assertEquals($first->id, $catalog->search($this->device, 'HDMI')->sole()->id);
        $this->get('/customer/knowledge?room_id='.$this->room->id)->assertSee('1 hướng dẫn')->assertSee('3 lần thành công');
    }

    public function test_admin_must_choose_for_near_matches_and_can_merge_or_keep_distinct(): void
    {
        $first = $this->publishSource(42);
        $draft = $this->guide('in_review', 43);
        $url = '/knowledge/guides/'.$draft->id;
        $fields = $this->publication(['steps' => "Bấm nút Source\nChọn HDMI 1", 'title' => 'Không thấy màn hình']);
        $this->get('/admin/pages/knowledge?review='.$draft->id)->assertOk()->assertSee('Đối chiếu hướng dẫn')
            ->assertSee('Gộp vào bài')->assertSee('So sánh bằng Gemini');
        $this->postJson($url, $fields)->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->assertSame('in_review', $draft->refresh()->status);
        $this->postJson($url, ['decision' => $first->id, 'safe' => false] + $fields)->assertUnprocessable();
        $this->actingAs($this->staff)->postJson($url, ['decision' => $first->id] + $fields)->assertForbidden();
        $this->actingAs($this->admin)->postJson($url, ['decision' => $first->id] + $fields)->assertRedirect();
        $this->assertEquals($first->id, $draft->refresh()->merged_into);
        $this->assertSame('merged', $draft->status);
        $this->assertSame('Nhấn nút Source', $first->refresh()->steps[0]);
        $this->postJson($url, ['decision' => $first->id] + $fields)->assertConflict();
        $different = $this->publishSource(44, ['steps' => "Bấm nút Source\nChọn HDMI 2", 'decision' => 'separate']);
        $this->assertSame('published', $different->status);
        $this->assertCount(2, KnowledgeGuide::available()->get());
    }

    public function test_merge_rejects_wrong_device_self_and_stale_target(): void
    {
        $first = $this->publishSource(42);
        $draft = $this->guide('in_review', 43);
        $url = '/knowledge/guides/'.$draft->id;
        $fields = $this->publication(['steps' => "Bấm nút Source\nChọn HDMI 1"]);
        $other = $this->room->equipment()->create(['name' => 'Máy khác', 'category_id' => $this->device->category_id, 'status' => 'active']);
        $first->update(['equipment_id' => $other->id]);
        foreach ([$draft->id, $first->id, 9999] as $target) {
            $this->postJson($url, ['decision' => $target] + $fields)->assertConflict();
        }
        $first->update(['equipment_id' => $this->device->id, 'status' => 'withdrawn', 'fingerprint' => null]);
        $this->postJson($url, ['decision' => $first->id] + $fields)->assertConflict();
        $this->assertSame('in_review', $draft->refresh()->status);
    }

    public function test_admin_can_audit_and_reverse_a_merge_without_withdrawing_the_main_article(): void
    {
        $main = $this->publishSource(42);
        $case = $this->publishSource(43, ['title' => 'Màn hình đen']);
        $this->get('/admin/pages/knowledge?review='.$main->id)->assertOk()
            ->assertSee('Lịch sử tích lũy')->assertSee($case->title);
        $this->get('/admin/pages/knowledge?review='.$case->id)->assertOk()->assertSee('Tách ca để duyệt lại');
        $url = '/knowledge/guides/'.$case->id;
        $this->postJson($url, ['action' => 'unmerge'])->assertUnprocessable();
        $data = ['action' => 'unmerge', 'reason' => 'Khác cách kết nối'];
        $this->actingAs($this->student)->postJson($url, $data)->assertForbidden();
        $this->actingAs($this->admin)->postJson($url, $data)->assertRedirect();
        $this->postJson($url, $data)->assertConflict();
        $this->assertNull($case->refresh()->merged_into);
        $this->assertNull($case->reviewer_id);
        $this->assertSame('in_review', $case->status);
        $this->assertSame('published', $main->refresh()->status);
        $this->assertCount(0, app(KnowledgeCatalog::class)->search($this->device, 'Màn hình đen'));
    }

    public function test_unrelated_guide_cannot_be_forced_and_ai_suggestion_requires_matching_input(): void
    {
        $first = $this->publishSource(42);
        $draft = $this->guide('in_review', 43);
        $url = '/knowledge/guides/'.$draft->id;
        $data = $this->publication(['title' => 'Tín hiệu bị mất', 'steps' => 'Dùng phím đầu vào rồi chọn cổng thứ nhất']);
        $merge = ['decision' => $first->id] + $data;
        $this->postJson($url, $merge)->assertConflict();
        config(['services.gemini.key' => 'fake']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode(['matches' => [$first->id]])]]]]],
        ])]);
        $page = '/admin/pages/knowledge?review='.$draft->id;
        $this->from($page)->post($url.'/compare', $data)->assertRedirect($page);
        $this->get($page)->assertSee('Gemini đề xuất');
        $this->postJson($url, ['steps' => 'Giảm độ sáng của đèn'] + $merge)->assertConflict();
        $this->postJson($url, $merge)->assertRedirect();
        $this->assertEquals($first->id, $draft->refresh()->merged_into);
        Http::assertSentCount(1);
    }

    public function test_retiring_shared_device_returns_other_devices_to_review_and_hides_their_aliases(): void
    {
        $first = $this->publishSource(42, ['compatible' => 1]);
        $other = $this->room->equipment()->create(['name' => 'Máy khác', 'category_id' => $this->device->category_id, 'status' => 'active']);
        $case = $this->guide('in_review', 43);
        $case->update(['equipment_id' => $other->id]);
        $this->postJson('/knowledge/guides/'.$case->id, $this->publication(['compatible' => 1]))->assertRedirect();
        $this->assertEquals($first->id, $case->refresh()->merged_into);
        $this->postJson('/knowledge/devices/'.$first->equipment_id.'/retire')->assertRedirect();
        $this->assertSame('withdrawn', $first->refresh()->status);
        $this->assertSame('in_review', $case->refresh()->status);
        $this->assertNull($case->merged_into);
        $this->assertCount(0, app(KnowledgeCatalog::class)->search($other, 'HDMI'));
    }

    public function test_local_recheck_preserves_form_input_and_does_not_contact_gemini(): void
    {
        $this->publishSource(42);
        $draft = $this->guide('in_review', 43);
        $page = '/admin/pages/knowledge?review='.$draft->id;
        $url = '/knowledge/guides/'.$draft->id;
        $this->from($page)->post($url.'/compare', ['mode' => 'local', 'title' => 'Chưa thấy màn hình', 'compatible' => '1'])
            ->assertRedirect($page);
        $this->get($page)->assertSee('Chưa thấy màn hình')->assertSee('Cùng cách sửa, khác phạm vi');
        Http::assertNothingSent();
        $this->assertSame('Máy chiếu không nhận HDMI', $draft->refresh()->title);
        $this->postJson($url, $this->publication(['decision' => 'separate']))->assertUnprocessable();
        $this->assertSame('in_review', $draft->refresh()->status);
    }

    public function test_ticket_reopening_detaches_merged_sources_from_their_targets(): void
    {
        $first = $this->publishSource(42);
        $case = $this->publishSource(43, ['title' => 'Màn hình đen']);
        $case->update(['source' => 'ticket']);
        $ticket = new Ticket;
        $ticket->id = 43;
        GuideSource::ticketChanged($ticket, true);
        $this->assertNull($case->refresh()->merged_into);
        $this->assertSame('withdrawn', $case->status);
        $this->assertSame('published', $first->refresh()->status);
        $this->assertCount(0, app(KnowledgeCatalog::class)->search($this->device, 'Màn hình đen'));
    }

    public static function detachedSources(): array
    {
        return [['unmerge'], ['reopen'], ['retire']];
    }

    #[DataProvider('detachedSources')]
    public function test_detaching_a_merged_revision_also_stops_using_its_earlier_titles(string $action): void
    {
        $old = $this->guide('in_review', 42);
        $old->update(['source' => 'ticket']);
        $this->actingAs($this->admin)->postJson('/knowledge/guides/'.$old->id,
            $this->publication(['title' => 'Màn hình xanh']))->assertRedirect();
        $other = $this->room->equipment()->create(['name' => 'Máy khác', 'category_id' => $this->device->category_id, 'status' => 'active']);
        $target = $this->guide('in_review', 43);
        $target->update(['equipment_id' => $other->id]);
        $this->postJson('/knowledge/guides/'.$target->id, $this->publication(['compatible' => 1]))->assertRedirect();
        $revision = $this->replaceGuide($old->refresh(), ['compatible' => 1, 'decision' => $target->id]);
        $this->assertSame('merged', $revision->status);
        $this->assertSame('withdrawn', $old->refresh()->status);
        $this->assertEquals($target->id, $old->merged_into);
        $catalog = app(KnowledgeCatalog::class);
        $this->assertEquals($target->id, $catalog->search($this->device, 'Màn hình xanh')->sole()->id);

        if ($action === 'retire') {
            $this->postJson('/knowledge/devices/'.$this->device->id.'/retire')->assertRedirect();
        } elseif ($action === 'unmerge') {
            $this->postJson('/knowledge/guides/'.$revision->id, ['action' => 'unmerge', 'reason' => 'Gộp nhầm ca'])->assertRedirect();
        } else {
            $ticket = new Ticket;
            $ticket->id = $old->source_id;
            GuideSource::ticketChanged($ticket, true);
        }
        $this->assertSame('published', $target->refresh()->status);
        $this->assertNull($revision->refresh()->merged_into);
        $this->assertCount(0, $catalog->search($other, 'Màn hình xanh'));
        $this->assertNull($old->refresh()->merged_into);
        $this->assertSame('withdrawn', $old->status);
    }

    public function test_changed_form_cannot_silently_merge_when_no_candidate_was_shown(): void
    {
        $main = $this->publishSource(42);
        $draft = $this->guide('in_review', 43);
        $draft->update(['title' => 'Đèn quá sáng', 'steps' => ['Chỉnh độ sáng']]);
        $this->get('/admin/pages/knowledge?review='.$draft->id)->assertSee('name="decision" value="check"', false);
        $url = '/knowledge/guides/'.$draft->id;
        $this->postJson($url, $this->publication(['decision' => 'check']))->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->assertSame('in_review', $draft->refresh()->status);
        $this->postJson($url, $this->publication(['decision' => $main->id]))->assertRedirect();
        $this->assertSame('merged', $draft->refresh()->status);
    }

    public function test_narrowing_a_shared_article_does_not_carry_cases_from_another_device(): void
    {
        $main = $this->publishSource(42, ['compatible' => 1]);
        $case = $this->guide('in_review', 43);
        $other = $this->room->equipment()->create(['name' => 'Máy khác', 'category_id' => $this->device->category_id, 'status' => 'active']);
        $case->update(['equipment_id' => $other->id]);
        $this->postJson('/knowledge/guides/'.$case->id, $this->publication(['compatible' => 1]))->assertRedirect();
        $this->assertEquals($main->id, $case->refresh()->merged_into);
        $this->replaceGuide($main, ['compatible' => 0]);
        $this->assertSame('in_review', $case->refresh()->status);
        $this->assertNull($case->merged_into);
        $this->assertCount(0, app(KnowledgeCatalog::class)->search($other, 'HDMI'));
    }

    public function test_external_cable_reconnection_is_recognized_without_suppressing_other_risks(): void
    {
        foreach ([
            'Tháo dây mạng ra cắm lại',
            'Tháo cáp HDMI rồi cắm lại',
            'Tháo và cắm lại đầu dây mạng',
            'Tháo dây HDMI ra, sau đó cắm lại vào máy chiếu.',
            'Thao tac: thao cap LAN va cam lai',
            'Dây mạng, tháo ra cắm lại.',
            'Kiểm tra đầu dây mạng và đầu dây HDMI.',
            'Tháo đầu cáp Ethernet rồi cắm lại.',
        ] as $text) {
            $this->assertFalse(GuideSource::unsafe($text), $text);
        }
        foreach ([
            'Đấu dây mạng', 'Đấu dây HDMI', 'Tháo và cắm lại dây mạng bên trong máy',
            'Tháo dây HDMI rồi cắm lại, tháo linh kiện', 'Tháo và cắm lại dây mạng trong tủ điện',
            'Tháo vỏ máy tính', 'Tháo bộ nguồn', 'Tháo linh kiện bên trong',
            'Tháo switch rồi cắm lại', 'Tháo dây điện ra cắm lại', 'Tháo ra cắm lại',
            'Tháo dây mạng ra cắm lại, có mùi khét', 'Tháo dây HDMI rồi cắm lại và tháo vỏ máy',
            "Dây mạng\nTháo ra cắm lại", 'Tháo dây mạng bên trong máy rồi cắm lại',
            'Tháo dây mạng ra cắm lại rồi mở vỏ', 'Tháo dây mạng ra cắm lại, đấu dây',
            'Tháo cáp HDMI rồi cắm lại, chập điện', 'Đặt lại mật khẩu', 'xoa du lieu',
        ] as $text) {
            $this->assertTrue(GuideSource::unsafe($text), $text);
        }
    }

    public function test_network_repair_note_can_be_rewritten_but_ambiguous_steps_need_clarification_before_publication(): void
    {
        $guide = $this->guide('in_review', 41);
        $note = 'kiểm tra mạng , dây mạng , swith , tháo ra cắm lại';
        $guide->update(['original' => $note."\nhiện wifi", 'steps' => [$note]]);
        $url = '/knowledge/guides/'.$guide->id;
        $safe = 'Tháo dây mạng rồi cắm lại.';
        config(['services.gemini.key' => 'fake']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode(['steps' => [$safe]])]]]]],
        ])]);
        $this->actingAs($this->admin)->postJson($url, ['action' => 'rewrite'])->assertRedirect();
        $this->assertSame([$safe], $guide->refresh()->steps);
        $this->assertSame($note."\nhiện wifi", $guide->original);
        Http::assertSentCount(1);
        $fields = ['title' => 'Máy tính mất mạng', 'conditions' => 'Dùng cổng LAN', 'verification' => 'Đã vào được mạng'];
        $this->postJson($url, $this->publication(['steps' => $note] + $fields))
            ->assertUnprocessable()->assertJsonValidationErrors('steps')->assertJsonPath('message', fn ($message) => str_contains($message, 'tháo ra cắm lại'));
        $this->postJson($url, $this->publication(['steps' => $safe] + $fields))->assertRedirect();
        $this->assertSame('published', $guide->refresh()->status);
    }

    public function test_dangerous_rewrite_and_comparison_name_the_trigger_without_exposing_source(): void
    {
        $guide = $this->guide('in_review', 41);
        $guide->update(['original' => 'Tháo vỏ máy tính, dữ liệu nội bộ']);
        $url = '/knowledge/guides/'.$guide->id;
        $this->actingAs($this->admin)->postJson($url, ['action' => 'rewrite'])->assertUnprocessable()
            ->assertJsonValidationErrors('steps')->assertJsonPath('message', fn ($message) => str_contains($message, 'tháo vỏ máy') && ! str_contains($message, 'dữ liệu nội bộ'));
        $this->postJson($url.'/compare', ['steps' => 'Tháo bộ nguồn để kiểm tra'])
            ->assertUnprocessable()->assertJsonValidationErrors('compare')->assertJsonPath('message', fn ($message) => str_contains($message, 'tháo bộ nguồn'));
        Http::assertNothingSent();
    }

    public function test_dangerous_model_response_does_not_overwrite_saved_steps(): void
    {
        $guide = $this->guide('in_review', 45);
        $before = $guide->steps;
        config(['services.gemini.key' => 'fake']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode(['steps' => [
                'Tháo dây HDMI rồi cắm lại', 'Tháo bộ nguồn',
            ]])]]]]],
        ])]);
        $this->actingAs($this->admin)->postJson('/knowledge/guides/'.$guide->id, ['action' => 'rewrite'])
            ->assertUnprocessable()->assertJsonValidationErrors('steps')->assertJsonPath('message', fn ($message) => str_contains($message, 'tháo bộ nguồn'));
        $this->assertSame($before, $guide->refresh()->steps);
    }

    public function test_rewrite_discards_an_answer_when_a_reviewer_has_saved_new_steps(): void
    {
        $guide = $this->guide('draft');
        $edited = ['Chọn cổng HDMI 2'];
        config(['services.gemini.key' => 'fake']);
        Http::fake(function () use ($guide, $edited) {
            $guide->update(['steps' => $edited, 'status' => 'in_review']);

            return Http::response(['candidates' => [['content' => ['parts' => [[
                'text' => json_encode(['steps' => ['Bấm Source', 'Chọn HDMI 1']]),
            ]]]]]]);
        });
        $this->actingAs($this->admin)->postJson('/knowledge/guides/'.$guide->id, ['action' => 'rewrite'])->assertConflict();
        $this->assertSame('in_review', $guide->refresh()->status);
        $this->assertSame($edited, $guide->steps);
        Http::assertSentCount(1);
    }

    public function test_rewrite_rejects_two_lines_in_one_step_without_overwriting_the_draft(): void
    {
        $guide = $this->guide('in_review');
        $original = $guide->steps;
        config(['services.gemini.key' => 'fake']);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [[
            'text' => json_encode(['steps' => ["Bấm Source\nBấm Menu", 'Chọn HDMI 1']]),
        ]]]]]])]);
        $this->actingAs($this->admin)->postJson('/knowledge/guides/'.$guide->id, ['action' => 'rewrite'])
            ->assertUnprocessable()->assertJsonValidationErrors('steps.0');
        $this->assertSame($original, $guide->refresh()->steps);
    }

    public function test_assistant_does_not_repeat_an_unsuccessful_method_after_equivalent_revision(): void
    {
        $guide = $this->publishSource(42);
        $fields = ['equipment_id' => $this->device->id, 'q' => 'Mất tín hiệu HDMI'];
        $this->actingAs($this->student)->post('/knowledge/attempts', $fields + ['confirmed' => 1, 'guide_id' => $guide->id])->assertRedirect();
        $this->post('/knowledge/attempts/'.KnowledgeAttempt::sole()->id, ['step' => 1, 'result' => 'failed'])->assertRedirect();
        $revision = $this->replaceGuide($guide, ['title' => 'Mất tín hiệu HDMI']);
        config(['services.gemini.key' => 'fake']);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [[
            'text' => json_encode(['guide_id' => $revision->id]),
        ]]]]]])]);
        $this->actingAs($this->student)->post('/knowledge/assist', $fields)->assertSessionMissing('recommendation');
        Http::assertNothingSent();
        $this->travel(121)->minutes();
        $this->post('/knowledge/assist', $fields)->assertSessionHas('recommendation', $revision->id);
        Http::assertSentCount(1);
    }

    public function test_assistant_rechecks_a_shared_recommendation_if_target_device_is_retired_during_request(): void
    {
        $guide = $this->publishSource(42, ['compatible' => 1]);
        $other = $this->room->equipment()->create(['name' => 'Máy khác', 'category_id' => $this->device->category_id, 'status' => 'active']);
        config(['services.gemini.key' => 'fake']);
        Http::fake(function () use ($guide, $other) {
            $other->update(['status' => 'retired']);

            return Http::response(['candidates' => [['content' => ['parts' => [[
                'text' => json_encode(['guide_id' => $guide->id]),
            ]]]]]]);
        });
        $this->actingAs($this->student)->post('/knowledge/assist', ['equipment_id' => $other->id, 'q' => 'không nhận HDMI'])
            ->assertSessionMissing('recommendation')->assertSessionMissing('kb_recommendation');
        Http::assertSentCount(1);
    }

    public function test_assistant_discards_a_method_skipped_while_the_provider_was_responding(): void
    {
        $guide = $this->publishSource(42);
        $fields = ['equipment_id' => $this->device->id, 'q' => 'Không nhận HDMI'];
        $this->actingAs($this->student)->post('/knowledge/attempts', $fields + ['confirmed' => 1, 'guide_id' => $guide->id])->assertRedirect();
        $attempt = KnowledgeAttempt::sole();
        config(['services.gemini.key' => 'fake']);
        Http::fake(function () use ($guide, $attempt) {
            $attempt->update(['result' => 'skip']);

            return Http::response(['candidates' => [['content' => ['parts' => [[
                'text' => json_encode(['guide_id' => $guide->id]),
            ]]]]]]);
        });
        $this->post('/knowledge/assist', $fields)->assertSessionHas('notice')
            ->assertSessionMissing('recommendation')->assertSessionMissing('kb_recommendation');
        Http::assertSentCount(1);
    }

    public function test_a_reviewer_who_used_to_handle_the_ticket_cannot_supply_missing_repair_steps(): void
    {
        $ticket = $this->unlistedPrinter();
        $this->closeLegacyPrinter($ticket);
        $source = KnowledgeGuide::sole();
        $printer = $ticket->room->equipment()->create(['name' => 'Máy in số 1', 'category_id' => $ticket->category_id]);
        $url = '/knowledge/guides/'.$source->id.'/details';
        $this->staff->update(['role' => 'admin']);
        $this->actingAs($this->staff->fresh(), 'web')->postJson($url, ['knowledge_steps' => 'Chọn lại mạng Wi-Fi'])->assertForbidden();
        $this->assertSame([], $source->refresh()->steps);
        $this->postJson($url, ['equipment_id' => $printer->id])->assertRedirect();
        $this->assertSame($printer->id, $source->refresh()->equipment_id);
        $this->assertSame('needs_details', $source->status);
    }

    public function test_legacy_details_require_real_steps_and_verification_even_when_added_separately(): void
    {
        $ticket = $this->unlistedPrinter();
        $this->closeLegacyPrinter($ticket);
        $source = KnowledgeGuide::sole();
        $url = '/knowledge/guides/'.$source->id.'/details';
        $this->actingAs($this->staff, 'web')->postJson($url, ['knowledge_steps' => 'Đã xong'])
            ->assertUnprocessable()->assertJsonValidationErrors('knowledge_steps');
        $this->postJson($url, ['knowledge_steps' => 'Chọn lại mạng Wi-Fi'])->assertRedirect();
        $this->postJson($url, ['knowledge_check' => 'xong rồi'])->assertUnprocessable()->assertJsonValidationErrors('knowledge_check');
        $this->assertSame('needs_details', $source->refresh()->status);
        $this->assertSame('', $source->verification);
        $this->postJson($url, ['knowledge_check' => 'In được trang thử'])->assertRedirect();
        $this->assertTrue($source->refresh()->waitingForDevice());
    }

    public function test_completion_respects_an_explicitly_unknown_device_and_rejects_a_retired_default(): void
    {
        $ticket = $this->unlistedPrinter();
        $printer = $ticket->room->equipment()->create(['name' => 'Máy in số 1', 'category_id' => $ticket->category_id, 'status' => 'retired']);
        $ticket->update(['equipment_id' => $printer->id]);
        $url = "/api/staff/tickets/$ticket->id/status";
        Sanctum::actingAs($this->staff);
        $fields = ['status' => 'resolved', 'knowledge_steps' => 'Chọn lại mạng Wi-Fi', 'knowledge_check' => 'In được trang thử',
            'attachments' => [UploadedFile::fake()->image('printer.png')]];
        $this->postJson($url, $fields)->assertUnprocessable()->assertJsonValidationErrors('equipment_id');
        $this->assertSame('in_progress', $ticket->refresh()->status);
        $this->assertDatabaseCount('knowledge_guides', 0);
        $this->postJson($url, ['equipment_id' => null] + $fields)->assertOk();
        $this->assertNull($ticket->refresh()->equipment_id);
        $this->assertNull(KnowledgeGuide::sole()->equipment_id);
    }

    public function test_gemini_compares_only_filtered_content_and_cannot_merge_or_supply_arbitrary_ids(): void
    {
        $first = $this->publishSource(42);
        $draft = $this->guide('in_review', 43);
        $url = '/knowledge/guides/'.$draft->id.'/compare';
        config(['services.gemini.key' => 'fake', 'services.gemini.model' => 'test-model']);
        $reply = fn ($ids) => ['candidates' => [['content' => ['parts' => [['text' => json_encode(['matches' => $ids])]]]]]];
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push($reply([$first->id]))->push($reply([9999]))->pushStatus(503)]);
        $this->actingAs($this->staff)->postJson($url)->assertForbidden();
        $this->actingAs($this->admin)->postJson($url, ['steps' => 'Liên hệ test@example.com'])->assertUnprocessable();
        Http::assertNothingSent();
        $page = '/admin/pages/knowledge?review='.$draft->id;
        $this->from($page)->post($url, ['title' => 'Tín hiệu bị mất'])->assertRedirect($page);
        $this->get($page)->assertOk()->assertSee('Gemini đề xuất')->assertSee('Tín hiệu bị mất');
        Http::assertSent(function ($r) use ($first) {
            $data = json_decode($r['contents'][0]['parts'][0]['text'], true);

            return $r->hasHeader('x-goog-api-key', 'fake') && str_contains($r->url(), 'test-model')
                && array_column($data['candidates'], 'id') === [$first->id]
                && ! str_contains($r->body(), 'Dữ liệu riêng') && ! isset($data['draft']['source_id']);
        });
        foreach ([1, 2] as $attempt) {
            $this->post($url)->assertRedirect()->assertSessionHasErrors('compare');
        }
        $this->assertSame('in_review', $draft->refresh()->status);
        $this->assertSame('Máy chiếu không nhận HDMI', $draft->title);
        $this->assertNull($draft->merged_into);
    }
}
