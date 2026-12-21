<?php

namespace App\Console\Commands;

use App\Support\VietnamTime;
use App\Models\TicketSchedule;
use App\Models\MaintenanceVisit;
use App\Models\User;
use App\Notifications\TicketActivity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class WarnDelayedSchedules extends Command
{
    protected $signature = 'schedules:warn-delay';

    protected $description = 'Notify campus managers when an active repair is close to or beyond its estimated end.';

    public function handle(): int
    {
        TicketSchedule::with(['ticket:id,ticket_number,campus_id,title,status', 'staff:id,name'])
            ->where('status', '!=', 'cancelled')
            ->whereBetween('ends_at', [VietnamTime::now()->subDays(7), VietnamTime::now()->addMinutes(15)])
            ->whereHas('ticket', fn ($query) => $query->where('status', 'in_progress'))
            ->chunkById(100, function ($schedules): void {
                foreach ($schedules as $schedule) {
                    $ticket = $schedule->ticket;
                    if (! $ticket) continue;
                    $next = TicketSchedule::where('staff_id', $schedule->staff_id)
                        ->where('ticket_id', '!=', $ticket->id)
                        ->where('status', '!=', 'cancelled')
                        ->whereBetween('starts_at', [VietnamTime::now(), VietnamTime::now()->addHours(2)])
                        ->orderBy('starts_at')->first();
                    $managers = User::where('role', 'admin')->where('is_deleted', false)
                        ->where(fn ($query) => $query->whereHas('campuses', fn ($campuses) => $campuses->whereKey($ticket->campus_id))
                            ->orWhereDoesntHave('campuses'))->get();
                    $alertKey = 'schedule_delay_'.$schedule->id;
                    foreach ($managers as $manager) {
                        $notified = DB::table('notifications')
                            ->where('notifiable_type', User::class)->where('notifiable_id', $manager->id)
                            ->where('data->alert_key', $alertKey)->exists();
                        if ($notified) continue;
                        Notification::send($manager, new TicketActivity([
                            'ticket_id' => $ticket->id,
                            'ticket_number' => $ticket->ticket_number,
                            'campus_id' => $ticket->campus_id,
                            'schedule_id' => $schedule->id,
                            'alert_key' => $alertKey,
                            'status' => 'in_progress',
                            'notification_title' => 'Lịch xử lý có nguy cơ trễ',
                            'title' => $ticket->title,
                            'message' => ($schedule->staff?->name ?? 'Nhân viên').' | '.$ticket->ticket_number.' còn 15 phút hoặc đã quá giờ dự kiến. '.($next ? 'Nhân viên có lịch tiếp theo sắp đến; vui lòng kiểm tra và điều chỉnh nếu cần.' : 'Vui lòng kiểm tra tiến độ xử lý.'),
                        ]));
                    }
                }
            });
        MaintenanceVisit::withoutGlobalScope('accessible_campuses')
            ->with('staff:id,name')->where('status', 'in_progress')
            ->whereBetween('ends_at', [VietnamTime::now()->subDays(7), VietnamTime::now()->addMinutes(15)])
            ->chunkById(100, function ($visits): void {
                foreach ($visits as $visit) {
                    $hasNextTicket = TicketSchedule::withoutGlobalScope('accessible_campuses')
                        ->where('staff_id', $visit->staff_id)->where('status', '!=', 'cancelled')
                        ->whereBetween('starts_at', [VietnamTime::now(), VietnamTime::now()->addHours(2)])->exists();
                    $hasNextMaintenance = MaintenanceVisit::withoutGlobalScope('accessible_campuses')
                        ->where('staff_id', $visit->staff_id)->where('id', '!=', $visit->id)
                        ->where('status', 'scheduled')->whereBetween('starts_at', [VietnamTime::now(), VietnamTime::now()->addHours(2)])->exists();
                    $alertKey = 'maintenance_delay_'.$visit->id;
                    $managers = User::where('role', 'admin')->where('is_deleted', false)
                        ->where(fn ($query) => $query->whereHas('campuses', fn ($campuses) => $campuses->whereKey($visit->campus_id))
                            ->orWhereDoesntHave('campuses'))->get();
                    foreach ($managers as $manager) {
                        if (DB::table('notifications')->where('notifiable_type', User::class)
                            ->where('notifiable_id', $manager->id)->where('data->alert_key', $alertKey)->exists()) continue;
                        Notification::send($manager, new TicketActivity([
                            'type' => 'maintenance', 'maintenance_visit_id' => $visit->id,
                            'maintenance_date' => $visit->starts_at->toDateString(), 'campus_id' => $visit->campus_id, 'alert_key' => $alertKey,
                            'notification_title' => 'Ca bảo trì có nguy cơ trễ',
                            'message' => ($visit->staff?->name ?? 'Nhân viên').' bảo trì '.$visit->room_name.' còn 15 phút hoặc đã quá giờ dự kiến.'
                                .($hasNextTicket || $hasNextMaintenance ? ' Nhân viên có ca tiếp theo sắp đến.' : ''),
                        ]));
                    }
                }
            });
        return self::SUCCESS;
    }
}
