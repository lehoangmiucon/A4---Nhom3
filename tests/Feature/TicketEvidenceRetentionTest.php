<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TicketEvidenceRetentionTest extends TestCase
{
    use RefreshDatabase;

    private function ticket(string $status = 'closed', int $days = 181): Ticket
    {
        $reporter = User::factory()->create(['role' => 'student']);

        return Ticket::create([
            'ticket_number' => 'RET-'.uniqid(), 'reporter_id' => $reporter->id,
            'reporter_name' => $reporter->name, 'reporter_email' => $reporter->email,
            'title' => 'Projector', 'description' => 'No picture', 'priority' => 'normal',
            'status' => $status, 'closed_at' => now()->subDays($days),
        ]);
    }

    private function image(Ticket $ticket, string $type = 'report', ?string $path = null): TicketAttachment
    {
        $path ??= 'ticket-attachments/'.($type === 'repair' ? 'repairs' : 'reports').'/'.$ticket->id.'.png';
        Storage::disk($type === 'repair' ? 'repair-evidence' : 'public')->put($path, 'image bytes');
        $image = TicketAttachment::create([
            'ticket_id' => $ticket->id, 'attachment_type' => $type,
            'path' => $path, 'original_name' => 'evidence.png',
        ]);
        $image->forceFill(['created_at' => now()->subDays(181)])->save();

        return $image;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('repair-evidence');
        config(['ticket_evidence.retention_days' => 180, 'ticket_evidence.hold_ticket_ids' => []]);
        $this->freezeTime();
    }

    public function test_deletes_real_files_on_both_disks_but_preserves_ticket_and_audit(): void
    {
        $ticket = $this->ticket();
        $report = $this->image($ticket);
        $repair = $this->image($ticket, 'repair');
        Storage::disk('public')->put($repair->path, 'legacy repair copy');
        Storage::disk('public')->put('avatars/keep.png', 'avatar');
        $this->artisan('tickets:purge-evidence')->assertSuccessful();
        Storage::disk('public')->assertMissing($report->path);
        Storage::disk('public')->assertMissing($repair->path);
        Storage::disk('repair-evidence')->assertMissing($repair->path);
        Storage::disk('public')->assertExists('avatars/keep.png');
        $this->assertDatabaseCount('ticket_attachments', 0);
        $this->assertSame('closed', $ticket->fresh()->status);
        $this->assertSame('No picture', $ticket->fresh()->description);
        $this->assertNotNull($ticket->fresh()->evidence_purged_at);
        $this->assertDatabaseCount('ticket_logs', 1);
        $this->artisan('tickets:purge-evidence')->assertSuccessful();
        $this->assertDatabaseCount('ticket_logs', 1);
    }

    public function test_preserves_recent_open_resolved_reopened_held_and_newly_uploaded_images(): void
    {
        $tickets = [$this->ticket('closed', 179), $this->ticket('resolved'), $this->ticket('reopened'), $this->ticket('in_progress')];
        $held = $this->ticket();
        $tickets[] = $held;
        config(['ticket_evidence.hold_ticket_ids' => [$held->id]]);
        $images = array_map(fn ($ticket) => $this->image($ticket), $tickets);
        $recent = $this->image($this->ticket());
        $recent->forceFill(['created_at' => now()])->save();
        $images[] = $recent;
        $this->artisan('tickets:purge-evidence')->assertSuccessful();
        foreach ($images as $image) {
            Storage::disk('public')->assertExists($image->path);
            $this->assertModelExists($image);
        }
    }

    public function test_dry_run_preserves_files_and_database(): void
    {
        $image = $this->image($this->ticket());
        $this->artisan('tickets:purge-evidence', ['--dry-run' => true])->assertSuccessful();
        Storage::disk('public')->assertExists($image->path);
        $this->assertModelExists($image);
        $this->assertNull($image->ticket->evidence_purged_at);
        $this->assertDatabaseCount('ticket_logs', 0);
    }

    public function test_failed_delete_keeps_reference_for_retry(): void
    {
        $image = $this->image($this->ticket());
        $disk = Storage::disk('public');
        $mock = \Mockery::mock($disk)->makePartial();
        $mock->shouldReceive('delete')->with($image->path)->andReturn(false);
        Storage::set('public', $mock);
        $this->artisan('tickets:purge-evidence')->assertFailed();
        $this->assertModelExists($image);
        $this->assertNull($image->ticket->evidence_purged_at);
    }

    public function test_shared_or_unsafe_paths_are_never_deleted(): void
    {
        $old = $this->image($this->ticket());
        $this->image($this->ticket('in_progress'), 'report', $old->path);
        $bad = $this->image($this->ticket(), 'report', 'avatars/private.png');
        $this->artisan('tickets:purge-evidence')->assertFailed();
        Storage::disk('public')->assertExists($old->path);
        Storage::disk('public')->assertExists($bad->path);
        $this->assertModelExists($old);
        $this->assertModelExists($bad);
    }

    public function test_reclosed_ticket_gets_a_new_retention_window(): void
    {
        $ticket = $this->ticket();
        $image = $this->image($ticket);
        $ticket->update(['closed_at' => now()]);
        $this->artisan('tickets:purge-evidence')->assertSuccessful();
        Storage::disk('public')->assertExists($image->path);
    }

    public function test_ticket_api_and_web_explain_removed_evidence_without_dead_image_links(): void
    {
        $ticket = $this->ticket();
        $image = $this->image($ticket);
        $this->artisan('tickets:purge-evidence')->assertSuccessful();
        $this->actingAs($ticket->reporter)->getJson('/api/tickets/'.$ticket->id)
            ->assertOk()->assertJsonCount(0, 'data.attachments')
            ->assertJsonPath('data.evidence_purged_at', fn ($value) => is_string($value))
            ->assertDontSee($image->path);
        $this->get('/customer/ticket-detail?ticket='.$ticket->id)->assertOk()
            ->assertSee('ảnh minh chứng đã hết thời hạn lưu trữ')->assertDontSee($image->path);
    }
}
