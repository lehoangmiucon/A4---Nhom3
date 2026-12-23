<?php

namespace App\Console\Commands;

use App\Models\Ticket;
use App\Services\Knowledge\GuideSource;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncClosedKnowledge extends Command
{
    protected $signature = 'knowledge:sync-closed {--ticket= : Mã phiếu cụ thể} {--dry-run}';

    protected $description = 'Bổ sung nguồn nội bộ cho phiếu đã xác nhận sửa xong nhưng chưa có trong kho';

    public function handle(): int
    {
        $count = 0;
        $dry = $this->option('dry-run');
        $number = $this->option('ticket');
        Ticket::where('status', 'closed')->whereNotNull('resolved_at')->whereNotNull('closed_at')
            ->whereNotNull('campus_id')->whereNotNull('room_id')->whereNotNull('category_id')
            ->when($number !== null, fn ($q) => $q->where('ticket_number', $number))
            ->whereDoesntHave('knowledgeSources')->select('id')
            ->chunkById(100, function ($tickets) use (&$count, $dry) {
                foreach ($tickets as $candidate) {
                    $count += (int) DB::transaction(function () use ($candidate, $dry) {
                        $ticket = Ticket::lockForUpdate()->find($candidate->id);
                        if (! $ticket || $ticket->status !== 'closed' || $ticket->knowledgeSources()->exists()
                            || ! $ticket->repairAttachments()->exists() || $ticket->room?->building?->campus_id != $ticket->campus_id) {
                            return false;
                        }
                        $close = $ticket->logs()->reorder('id', 'desc')->where('to_status', 'closed')->first();
                        $resolved = $ticket->logs()->reorder('id', 'desc')->where('to_status', 'resolved')->first();
                        if ($close?->from_status !== 'resolved' || ! $resolved?->user_id || $resolved->id >= $close->id) {
                            return false;
                        }
                        if (! $dry) {
                            GuideSource::capture($ticket, ['note' => $ticket->resolution_note ?: $resolved->note], $resolved->user_id);
                            GuideSource::ticketChanged($ticket, false);
                        }

                        return true;
                    }, 3);
                }
            });
        $this->info(($dry ? 'Eligible' : 'Imported').': '.$count);

        return self::SUCCESS;
    }
}
