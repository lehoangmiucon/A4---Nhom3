<?php

namespace App\Support;

use App\Models\Campus;
use App\Models\MaintenanceVisit;
use App\Models\TicketSchedule;
use App\Models\User;
use Illuminate\Support\Collection;

class ScheduleDelayAlerts
{
    public static function forManager(User $manager, ?int $selectedCampusId = null, bool $includeMaintenance = true): Collection
    {
        $campusIds = $manager->accessibleCampusIds()->map(fn ($id) => (int) $id);
        if ($selectedCampusId !== null) {
            if (! $campusIds->contains($selectedCampusId)) return collect();
            $campusIds = collect([$selectedCampusId]);
        }
        if ($campusIds->isEmpty()) return collect();

        $campusNames = Campus::whereIn('id', $campusIds)->pluck('name', 'id');
        $ticketAlerts = TicketSchedule::withoutGlobalScope('accessible_campuses')
            ->with([
                'ticket' => fn ($query) => $query->withoutGlobalScope('accessible_campuses')
                    ->select('id', 'ticket_number', 'title', 'status', 'campus_id'),
                'staff:id,name',
            ])
            ->where('status', '!=', 'cancelled')
            ->whereHas('ticket', fn ($query) => $query->withoutGlobalScope('accessible_campuses')
                ->where('status', 'in_progress')->whereIn('campus_id', $campusIds))
            ->orderByDesc('starts_at')->orderByDesc('id')->get()
            ->unique('ticket_id')
            ->filter(fn (TicketSchedule $schedule) =>
                ($schedule->ends_at ?? $schedule->starts_at->copy()->addHour())->lt(now())
                && $schedule->ticket !== null)
            ->map(function (TicketSchedule $schedule) use ($campusNames): array {
                $end = $schedule->ends_at ?? $schedule->starts_at->copy()->addHour();
                return [
                    'kind' => 'ticket',
                    'id' => $schedule->ticket_id,
                    'title' => $schedule->ticket->ticket_number.' · '.$schedule->ticket->title,
                    'staff' => $schedule->staff?->name ?? 'Chưa xác định',
                    'campus' => $campusNames[$schedule->ticket->campus_id] ?? 'Cơ sở',
                    'ends_at' => $end,
                    'url' => url('/admin/pages/ticket-detail?ticket='.$schedule->ticket_id),
                ];
            });

        $maintenanceAlerts = $includeMaintenance ? MaintenanceVisit::withoutGlobalScope('accessible_campuses')
            ->with(['staff:id,name', 'staffMembers:id,name'])
            ->whereIn('campus_id', $campusIds)
            ->where('status', 'in_progress')->where('ends_at', '<', VietnamTime::now())
            ->get()->map(function (MaintenanceVisit $visit) use ($campusNames): array {
                return [
                    'kind' => 'maintenance',
                    'id' => $visit->id,
                    'title' => $visit->title.' · '.$visit->building_name.' / '.$visit->room_name,
                    'staff' => $visit->staffMembers->pluck('name')->join(', ') ?: ($visit->staff?->name ?? 'Chưa xác định'),
                    'campus' => $campusNames[$visit->campus_id] ?? 'Cơ sở',
                    'ends_at' => $visit->ends_at,
                    'url' => url('/admin/pages/maintenance-detail?visit='.$visit->id),
                ];
            }) : collect();

        return $ticketAlerts->concat($maintenanceAlerts)
            ->sortBy(fn (array $alert) => $alert['ends_at']->timestamp)->values();
    }
}
