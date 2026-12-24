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
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class KnowledgeReviewFilterTest extends TestCase
{
    use RefreshDatabase;

    private KnowledgeGuide $guide;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Http::fake();
        $campus = Campus::firstOrFail();
        $building = Building::create(['code' => 'H', 'name' => 'Dãy H', 'campus_id' => $campus->id]);
        $room = $building->rooms()->create(['code' => 'H302', 'name' => 'Phòng H302']);
        $category = Category::where('name', 'Máy in')->sole();
        $device = $room->equipment()->create(['category_id' => $category->id, 'name' => 'Canon', 'status' => 'active']);
        $this->guide = KnowledgeGuide::create([
            'source' => 'chat', 'source_id' => 31, 'version' => 1,
            'author_id' => User::factory()->create(['role' => 'student'])->id,
            'campus_id' => $campus->id, 'room_id' => $room->id,
            'category_id' => $category->id, 'equipment_id' => $device->id,
            'status' => 'in_review', 'title' => 'Canon · Cần xác minh triệu chứng',
            'original' => 'Chọn hàng đợi in.', 'steps' => ['Chọn hàng đợi in.'], 'verification' => '',
        ]);
        $this->admin = User::factory()->create(['role' => 'admin', 'is_system_admin' => true]);
        $this->admin->campuses()->attach($campus);
        $this->actingAs($this->admin);
    }

    public static function titleChanges(): array
    {
        return [
            'submit draft' => ['draft', 'submit', 'in_review'],
            'publish' => ['in_review', 'publish', 'published'],
            'merge' => ['in_review', 'publish', 'merged'],
        ];
    }

    #[DataProvider('titleChanges')]
    public function test_renaming_from_filtered_list_keeps_detail_open_and_list_filtered(string $before, string $action, string $after): void
    {
        $this->guide->update(['status' => $before]);
        $fields = [
            'title' => 'Máy in không nhận lệnh', 'conditions' => 'Máy đã kết nối',
            'steps' => 'Chọn hàng đợi in.', 'verification' => 'Đã in được trang thử',
        ];
        $decision = 'check';
        if ($after === 'merged') {
            $target = $this->guide->replicate();
            $target->fill([
                'source_id' => 32, 'status' => 'published', 'reviewer_id' => $this->admin->id, 'published_at' => now(),
                'title' => 'Không in được', 'steps' => [$fields['steps']],
            ] + $fields)->save();
            $decision = (string) $target->id;
        }
        $list = '/admin/pages/knowledge?'.http_build_query(['room_id' => $this->guide->room_id, 'q' => 'Canon']);
        $detail = $list.'&state='.$before.'&review='.$this->guide->id;
        $this->get($detail)->assertOk()->assertSee($this->guide->title);
        $saved = $this->from($detail)->post('/knowledge/guides/'.$this->guide->id, [
            'action' => $action, 'safe' => 1, 'decision' => $decision,
        ] + $fields)->assertRedirect($detail)->assertSessionHasNoErrors();
        $this->assertSame($after, $this->guide->refresh()->status);
        $this->assertSame($fields['title'], $this->guide->title);
        $this->get($saved->headers->get('Location'))->assertOk()->assertSee($fields['title']);
        $this->get($list.'&state='.$after)->assertOk()->assertDontSee($fields['title'])
            ->assertSee('Chưa có hướng dẫn trong mục này');
        $this->get('/admin/pages/knowledge?state='.$after)->assertOk()->assertSee($fields['title']);
        Http::assertNothingSent();
    }

    public function test_detail_still_requires_matching_room_accessible_campus_and_visible_source(): void
    {
        $url = '/admin/pages/knowledge?review='.$this->guide->id.'&q=Canon';
        $other = $this->guide->room->building->rooms()->create(['code' => 'H303', 'name' => 'Phòng H303']);
        $this->get($url.'&room_id='.$other->id)->assertNotFound();
        $this->guide->update(['status' => 'pending_ticket']);
        $this->get($url)->assertNotFound();
        $this->guide->update(['status' => 'in_review']);
        $this->admin->campuses()->sync([Campus::create(['code' => 'OTHER', 'name' => 'Cơ sở khác'])->id]);
        $this->get($url)->assertNotFound();
    }

    public static function campusForms(): array
    {
        return [
            'return to draft' => ['.//button[@value="return"]', ['action' => 'return', 'reason' => 'Bổ sung triệu chứng']],
            'confirm equipment' => ['.//select[@name="equipment_id"]', []],
            'add equipment' => ['.//input[@name="name"]', ['name' => 'Canon số 2']],
            'retire equipment' => ['@data-kb-retire', []],
            'compare locally' => ['.//button[@value="local"]', ['mode' => 'local']],
        ];
    }

    public function test_merged_source_and_main_article_stay_in_the_selected_campus(): void
    {
        $other = Campus::create(['code' => 'ALT', 'name' => 'Cơ sở khác']);
        $this->admin->campuses()->attach($other);
        $target = $this->guide->replicate();
        $target->fill(['title' => 'Máy in lỗi hàng đợi', 'status' => 'published', 'source_id' => 37,
            'published_at' => now(), 'reviewer_id' => $this->admin->id])->save();
        $this->guide->update(['status' => 'merged', 'merged_into' => $target->id, 'reviewer_id' => $this->admin->id]);
        $this->withSession(['admin_campus_id' => $other->id]);
        $url = '/admin/pages/knowledge?campus_id='.$this->guide->campus_id.'&review='.$this->guide->id;
        foreach ([$target, $this->guide] as $dest) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame(1, preg_match('~href="([^"]*/admin/pages/knowledge\?[^"]*\breview='.$dest->id.'(?:&[^"]*)?)"~', $html, $links));
            $url = html_entity_decode($links[1]);
            $this->get($url)->assertOk()->assertSee($dest->title);
        }
    }

    #[DataProvider('campusForms')]
    public function test_form_uses_the_campus_chosen_in_knowledge_when_sidebar_differs(string $selector, array $data): void
    {
        $other = Campus::create(['code' => 'OTHER', 'name' => 'Cơ sở khác']);
        $this->admin->campuses()->attach($other);
        $this->withSession(['admin_campus_id' => $other->id]);
        $url = '/admin/pages/knowledge?campus_id='.$this->guide->campus_id.'&room_id='.$this->guide->room_id;
        if (str_contains($selector, 'equipment_id')) {
            $data['equipment_id'] = $this->guide->equipment_id;
            $this->guide->update(['status' => 'needs_details', 'equipment_id' => null]);
        }
        if (isset($data['name'])) {
            $data['category_id'] = $this->guide->category_id;
        } elseif ($selector !== '@data-kb-retire') {
            $url .= '&review='.$this->guide->id;
        }
        $html = $this->get($url)->assertOk()->getContent();
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $form = $xpath->query('//form['.$selector.']')->item(0);
        $this->assertNotNull($form);
        foreach ($xpath->query('.//input[@type="hidden"]', $form) as $input) {
            $data[$input->getAttribute('name')] = $input->getAttribute('value');
        }
        $action = isset($data['mode']) ? $xpath->evaluate('string(.//button[@value="local"]/@formaction)', $form) : $form->getAttribute('action');
        $this->from($url)->post($action, $data)->assertRedirect($url)->assertSessionHasNoErrors()->assertSessionHas('notice');
        $this->assertSame($other->id, session('admin_campus_id'));
        $this->get($url)->assertOk();
        Http::assertNothingSent();
    }
}
