<?php

namespace Tests\Feature;

use App\Models\AccessRole;
use App\Models\Building;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Room;
use App\Models\SupportSession;
use App\Models\User;
use App\Services\TicketCreationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentReportEvidenceTest extends TestCase
{
    use RefreshDatabase;

    private function report(string $role = 'student'): array
    {
        Notification::fake();
        Storage::fake('public');
        $actor = User::factory()->create(['role' => $role, 'email_verified_at' => now(), 'is_deleted' => false]);
        if (in_array($role, ['admin', 'staff'], true)) {
            $actor->accessRoles()->attach(AccessRole::where('name', $role === 'admin' ? 'Quản lý' : 'Nhân viên kỹ thuật')->firstOrFail());
            $actor->campuses()->attach(Campus::firstOrFail());
        }
        $building = Building::create(['code' => 'PHOTO', 'name' => 'Tòa kiểm thử', 'campus_id' => Campus::firstOrFail()->id]);
        $room = Room::create(['building_id' => $building->id, 'code' => 'P101', 'name' => 'Phòng 101', 'qr_code' => 'PHOTO-P101']);
        $category = Category::create(['name' => 'Máy chiếu kiểm thử', 'color' => '#123456']);
        return [$actor, $room, $category, ['room_code' => $room->code, 'room_id' => $room->id,
            'category_id' => $category->id, 'title' => 'Máy chiếu mất hình', 'description' => 'Đã bật nguồn nhưng màn chiếu không có hình.']];
    }

    public static function missingPhotos(): array
    {
        return [['absent'], ['empty'], ['null']];
    }

    #[DataProvider('missingPhotos')]
    public function test_student_cannot_submit_without_a_photo(string $kind): void
    {
        [$actor, , , $payload] = $this->report();
        if ($kind !== 'absent') $payload['attachments'] = $kind === 'empty' ? [] : null;
        $this->actingAs($actor, 'sanctum')->postJson('/api/tickets', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('attachments');
        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('ticket_attachments', 0);
        $this->assertDatabaseCount('ticket_logs', 0);
        Notification::assertNothingSent();
    }

    public function test_complete_student_report_accepts_a_real_image_from_web_or_mobile_api(): void
    {
        [$actor, , , $payload] = $this->report();
        $result = $this->actingAs($actor, 'sanctum')->postJson('/api/tickets', $payload + [
            'attachments' => [UploadedFile::fake()->image('projector.jpg')],
        ])->assertCreated()->assertJsonPath('data.reporter_id', $actor->id);
        $this->assertDatabaseHas('ticket_attachments', ['ticket_id' => $result->json('data.id'), 'attachment_type' => 'report']);
        $this->assertDatabaseCount('tickets', 1);
    }

    public static function requiredFields(): array
    {
        return [['room_code'], ['category_id'], ['title'], ['description']];
    }

    #[DataProvider('requiredFields')]
    public function test_photo_does_not_allow_missing_required_report_fields(string $field): void
    {
        [$actor, , , $payload] = $this->report();
        unset($payload[$field]);
        $payload['attachments'] = [UploadedFile::fake()->image('projector.png')];
        $this->actingAs($actor, 'sanctum')->postJson('/api/tickets', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('tickets', 0);
        Notification::assertNothingSent();
    }

    public function test_student_cannot_upload_a_fake_image_or_too_many_or_oversized_photos(): void
    {
        [$actor, , , $payload] = $this->report();
        $this->actingAs($actor, 'sanctum');
        foreach ([
            [[UploadedFile::fake()->createWithContent('fake.jpg', 'This is not an image')], 'attachments.0'],
            [array_map(fn () => UploadedFile::fake()->image('photo.jpg'), range(1, 6)), 'attachments'],
            [[UploadedFile::fake()->image('large.jpg')->size(5121)], 'attachments.0'],
        ] as [$files, $error]) {
            $this->postJson('/api/tickets', $payload + ['attachments' => $files])
                ->assertUnprocessable()->assertJsonValidationErrors($error);
        }
        $this->assertDatabaseCount('tickets', 0);
        Notification::assertNothingSent();
    }

    public static function otherRoles(): array
    {
        return [['teacher'], ['staff'], ['admin']];
    }

    #[DataProvider('otherRoles')]
    public function test_other_reporter_roles_keep_their_existing_photo_policy(string $role): void
    {
        [$actor, , , $payload] = $this->report($role);
        $this->actingAs($actor, 'sanctum')->postJson('/api/tickets', $payload)->assertCreated();
    }

    public function test_student_legacy_ai_handoff_requests_a_photo_instead_of_creating_an_incomplete_ticket(): void
    {
        [$actor, $room, $category] = $this->report();
        $this->actingAs($actor, 'sanctum');
        $start = $this->postJson('/api/support-conversations', ['content' => 'Máy chiếu mất hình',
            'room_id' => $room->id, 'category_id' => $category->id], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $id = $start->json('data.session.id');
        $request = ['expected_version' => SupportSession::findOrFail($id)->version];
        $key = (string) Str::uuid();
        $response = $this->postJson("/api/support-sessions/$id/escalations", $request, ['Idempotency-Key' => $key])
            ->assertOk()->assertJsonPath('data.report', null)->assertJsonPath('data.session.status', 'collecting');
        $this->assertStringContainsString('ảnh minh chứng', collect($response->json('data.messages'))->last()['content_text']);
        $this->postJson("/api/support-sessions/$id/escalations", $request, ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('data.messages', $response->json('data.messages'));
        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('support_reports', 0);
        Notification::assertNothingSent();
    }

    public function test_shared_ticket_creation_service_cannot_bypass_student_evidence_requirement(): void
    {
        [$actor, $room, $category, $payload] = $this->report();
        try {
            app(TicketCreationService::class)->create($actor, $room, $category, $payload);
            $this->fail('Student ticket creation without evidence must fail');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('attachments', $error->errors());
        }
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_student_form_marks_photos_required_and_other_roles_keep_optional_upload(): void
    {
        [$student] = $this->report();
        $html = $this->actingAs($student, 'web')->get('/customer/portal')->assertOk()->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $this->assertTrue($dom->getElementById('attachment')->hasAttribute('required'));
        $this->assertStringNotContainsString('không bắt buộc, tối đa 5 ảnh', $html);
        $student->update(['role' => 'teacher']);
        $html = $this->get('/customer/portal')->assertOk()->getContent();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $this->assertFalse($dom->getElementById('attachment')->hasAttribute('required'));
    }
}
