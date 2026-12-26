<?php

namespace App\Console\Commands;

use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketLog;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class PurgeTicketEvidence extends Command implements Isolatable
{
    protected $signature = 'tickets:purge-evidence {--dry-run : Count eligible files without deleting anything}';

    protected $description = 'Delete report/repair image files after the closed-ticket retention period; preserve tickets and audit';

    public function handle(): int
    {
        $days = max(1, (int) config('ticket_evidence.retention_days', 180));
        $cutoff = now()->subDays($days);
        $holds = config('ticket_evidence.hold_ticket_ids', []);
        $dryRun = (bool) $this->option('dry-run');
        $count = $failed = 0;
        Ticket::withoutGlobalScopes()->where('status', 'closed')->whereNotNull('closed_at')
            ->where('closed_at', '<=', $cutoff)->whereNotIn('id', $holds)
            ->whereHas('attachments', fn ($q) => $q->whereIn('attachment_type', ['report', 'repair'])->where('created_at', '<=', $cutoff))
            ->select('id')->chunkById(100, function ($tickets) use ($cutoff, $holds, $dryRun, &$count, &$failed) {
                foreach ($tickets as $candidate) {
                    try {
                        // Same ticket lock as close/reopen: recheck eligibility before touching files.
                        DB::transaction(function () use ($candidate, $cutoff, $holds, $dryRun, &$count, &$failed) {
                            $ticket = Ticket::withoutGlobalScopes()->whereKey($candidate->id)->lockForUpdate()->first();
                            if (! $ticket || $ticket->status !== 'closed' || ! $ticket->closed_at
                                || $ticket->closed_at->gt($cutoff) || in_array($ticket->id, $holds)) {
                                return;
                            }
                            $removed = 0;
                            $images = $ticket->attachments()->whereIn('attachment_type', ['report', 'repair'])
                                ->where('created_at', '<=', $cutoff)->lockForUpdate()->get();
                            foreach ($images as $image) {
                                try {
                                    $path = $image->path;
                                    // Never delete outside upload folders or a path referenced by another ticket.
                                    if (! preg_match('~\A(?:ticket-attachments|tickets)/[A-Za-z0-9_./-]+\z~D', $path)
                                        || preg_match('~(?:\A|/)(?:\.|\.\.)(?:/|\z)|//~', $path)
                                        || TicketAttachment::where('path', $path)->where('ticket_id', '!=', $ticket->id)->exists()) {
                                        throw new RuntimeException('Unsafe or shared attachment path; preserved.');
                                    }
                                    if ($dryRun) {
                                        $count++;

                                        continue;
                                    }
                                    $disks = $image->attachment_type === 'repair' ? ['repair-evidence', 'public'] : ['public'];
                                    foreach ($disks as $name) {
                                        $disk = Storage::disk($name);
                                        if ($disk->exists($path) && (! $disk->delete($path) || $disk->exists($path))) {
                                            throw new RuntimeException('File deletion failed; reference preserved for retry.');
                                        }
                                    }
                                    $image->delete();
                                    $removed++;
                                    $count++;
                                } catch (Throwable $exception) {
                                    $failed++;
                                    $this->error('Attachment '.$image->id.': '.$exception->getMessage());
                                }
                            }
                            if ($removed > 0) {
                                $ticket->forceFill(['evidence_purged_at' => now()])->save();
                                TicketLog::create([
                                    'ticket_id' => $ticket->id, 'user_id' => null,
                                    'from_status' => $ticket->status, 'to_status' => $ticket->status,
                                    'note' => 'Đã tự động xóa '.$removed.' ảnh hết thời hạn lưu trữ; giữ nguyên phiếu và nội dung xử lý.',
                                ]);
                            }
                        });
                    } catch (Throwable $exception) {
                        $failed++;
                        $this->error('Ticket '.$candidate->id.': '.$exception->getMessage());
                    }
                }
            });
        $this->info(($dryRun ? 'Eligible' : 'Removed').' attachments: '.$count.'; failures: '.$failed.'; retention days: '.$days.'.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
