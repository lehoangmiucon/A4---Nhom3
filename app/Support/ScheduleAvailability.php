<?php

namespace App\Support;

use App\Models\TicketSchedule;
use Illuminate\Support\Carbon;

class ScheduleAvailability
{
    public const BUFFER_MINUTES = 15;

    public static function findConflict(int $staffId, Carbon $start, Carbon $end, int $exceptTicketId): ?TicketSchedule
    {
        if ($start->lessThanOrEqualTo(now()->addHours(4))) {
            $ongoing = TicketSchedule::withoutGlobalScope('accessible_campuses')
                ->with(['ticket' => fn ($query) => $query->withoutGlobalScope('accessible_campuses')->select('id', 'ticket_number')])
                ->where('staff_id', $staffId)
                ->where('ticket_id', '!=', $exceptTicketId)
                ->where('status', '!=', 'cancelled')
                ->whereHas('ticket', fn ($query) => $query->withoutGlobalScope('accessible_campuses')->where('status', 'in_progress'))
                ->orderByDesc('starts_at')->first();
            if ($ongoing) return $ongoing;
        }

        return TicketSchedule::withoutGlobalScope('accessible_campuses')
            ->with(['ticket' => fn ($query) => $query->withoutGlobalScope('accessible_campuses')->select('id', 'ticket_number')])
            ->where('staff_id', $staffId)
            ->where('ticket_id', '!=', $exceptTicketId)
            ->where('status', '!=', 'cancelled')
            ->where('starts_at', '<', $end->copy()->addMinutes(self::BUFFER_MINUTES))
            ->where('starts_at', '>=', $start->copy()->subDay())
            ->whereHas('ticket', fn ($query) => $query->withoutGlobalScope('accessible_campuses')
                ->whereNotIn('status', ['resolved', 'closed', 'rejected']))
            ->get()->first(function (TicketSchedule $other) use ($start, $end): bool {
                $otherEnd = $other->ends_at ?? $other->starts_at->copy()->addHour();
                return $start->lt($otherEnd->copy()->addMinutes(self::BUFFER_MINUTES))
                    && $end->copy()->addMinutes(self::BUFFER_MINUTES)->gt($other->starts_at);
            });
    }
}
