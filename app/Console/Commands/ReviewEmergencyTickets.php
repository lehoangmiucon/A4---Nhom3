<?php

namespace App\Console\Commands;

use App\Services\EmergencyTicketReviewService;
use Illuminate\Console\Command;

class ReviewEmergencyTickets extends Command
{
    protected $signature = 'tickets:review-emergency';

    protected $description = 'Rà soát và phân công phiếu khẩn cấp quá hạn tiếp nhận.';

    public function handle(EmergencyTicketReviewService $reviewer): int
    {
        $count = $reviewer->reviewOverdue();
        $this->info("Đã rà soát {$count} phiếu khẩn cấp quá hạn.");

        return self::SUCCESS;
    }
}
