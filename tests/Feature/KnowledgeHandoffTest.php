<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Equipment;
use App\Models\KnowledgeAttempt;
use App\Models\KnowledgeGuide;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class KnowledgeHandoffTest extends TestCase
{
    use RefreshDatabase;

    private Equipment $device;
    private KnowledgeGuide $guide;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Http::fake();
        $campus = Campus::firstOrFail();
        $building = Building::create(['code' => 'H', 'name' => 'Dãy H', 'campus_id' => $campus->id]);
        $room = $building->rooms()->create(['code' => 'H302', 'name' => 'Phòng H302']);
        $category = Category::create(['name' => 'Máy chiếu', 'color' => '#225599']);
        $this->device = $room->equipment()->create(['category_id' => $category->id, 'name' => 'Epson số 01', 'status' => 'active']);
        $this->owner = User::factory()->create(['role' => 'student']);
        $this->guide = KnowledgeGuide::create([
            'campus_id' => $campus->id, 'room_id' => $room->id,
            'equipment_id' => $this->device->id, 'category_id' => $category->id,
            'source' => 'chat', 'source_id' => 42, 'author_id' => $this->owner->id,
            'original' => 'PRIVATE_SOURCE', 'title' => 'Máy chiếu không nhận HDMI',
            'conditions' => 'Có nút Source', 'steps' => ['Nhấn nút Source', 'Chọn HDMI 1'],
            'verification' => 'Đã thấy hình ảnh', 'status' => 'published',
            'reviewer_id' => User::factory()->create(['role' => 'admin'])->id, 'published_at' => now(),
        ]);
        $this->actingAs($this->owner);
    }

    private function finishAttempt(string $result, int $step): array
    {
        $this->post('/knowledge/attempts', [
            'equipment_id' => $this->device->id, 'guide_id' => $this->guide->id, 'confirmed' => 1,
        ])->assertRedirect();
        $attempt = KnowledgeAttempt::where('result', 'ongoing')->sole();
        $path = '/knowledge/attempts/'.$attempt->id;
        if ($step === 2) {
            $this->post($path, ['step' => 1, 'result' => 'next'])->assertRedirect();
        }
        $response = $this->post($path, compact('step', 'result'))->assertRedirect();
        if ($result !== 'success') {
            $response->assertSessionHas('handoff', $attempt->id);
        }

        return [$response->headers->get('Location'), $attempt->id];
    }

    private function actions(string $url): array
    {
        $page = $this->get($url)->assertOk()->assertDontSee('PRIVATE_SOURCE')->assertDontSee('Bắt đầu hướng dẫn');
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">'.$page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);

        return [
            $xpath->evaluate('string(//header[contains(@class, "kb-hero")]//a/@href)'),
            $xpath->evaluate('string(//button/@data-kb-chat)'),
        ];
    }

    public static function incompleteResults(): array
    {
        return [['skip', 1, 0], ['skip', 2, 1], ['failed', 2, 2]];
    }

    #[DataProvider('incompleteResults')]
    public function test_report_and_chat_retain_only_confirmed_steps_even_after_reload(string $result, int $step, int $tried): void
    {
        [$url, $id] = $this->finishAttempt($result, $step);
        $first = $this->actions($url);
        [$report, $chat] = $this->actions($url);
        $this->assertSame($first, [$report, $chat]);
        $this->assertSame(url('/customer/portal').'?knowledge_attempt='.$id, $report);
        $this->assertStringContainsString($this->guide->title, $chat);
        $this->assertStringContainsString($this->device->name, $chat);
        $draft = $this->get($report)->assertOk()->assertSee($this->guide->title);
        foreach ($this->guide->steps as $index => $text) {
            $this->assertSame($index < $tried, str_contains($chat, $text));
            $this->assertSame($index < $tried, str_contains($draft->getContent(), $text));
        }
        $this->assertDatabaseCount('tickets', 0);
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_handoff_is_scoped_to_the_current_device_owner_and_latest_result(): void
    {
        [$url, $id] = $this->finishAttempt('failed', 2);
        $room = $this->device->room;
        $otherRoom = $room->building->rooms()->create(['code' => 'H303', 'name' => 'Phòng H303']);
        foreach ([$room, $otherRoom] as $target) {
            $other = $target->equipment()->create(['category_id' => $this->device->category_id, 'name' => 'Epson số 02', 'status' => 'active']);
            $this->assertNoHandoff("/customer/knowledge?room_id=$target->id&equipment_id=$other->id&handoff=$id");
        }
        $this->actingAs(User::factory()->create(['role' => 'teacher']));
        $this->assertNoHandoff($url);
        $this->actingAs($this->owner);
        $this->assertStringContainsString('knowledge_attempt='.$id, $this->actions($url)[0]);
        [$success] = $this->finishAttempt('success', 1);
        $this->assertNoHandoff($success);
        $this->assertNoHandoff($url);
    }

    public function test_legacy_redirect_uses_the_flash_once_without_leaking_progress_into_later_searches(): void
    {
        [, $id] = $this->finishAttempt('skip', 2);
        $url = '/customer/knowledge?room_id='.$this->device->room_id.'&equipment_id='.$this->device->id;
        [$report, $chat] = $this->actions($url);
        $this->assertSame(url('/customer/portal').'?knowledge_attempt='.$id, $report);
        $this->assertStringContainsString('Nhấn nút Source', $chat);
        $this->assertNoHandoff($url);
        $this->assertNoHandoff($url.'&handoff='.$id.'&q=VGA');
    }

    private function assertNoHandoff(string $url): void
    {
        [$report, $chat] = $this->actions($url);
        $this->assertStringNotContainsString('knowledge_attempt=', $report);
        $this->assertStringNotContainsString('Nhấn nút Source', $chat);
    }
}
