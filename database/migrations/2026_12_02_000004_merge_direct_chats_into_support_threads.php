<?php

use App\Models\User;
use App\Services\ChatConversationService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('conversations')) {
            return;
        }

        $creatorIds = DB::table('conversations')
            ->where('type', 'support')
            ->whereNull('ticket_id')
            ->whereNotNull('created_by_id')
            ->distinct()
            ->pluck('created_by_id');

        foreach ($creatorIds as $creatorId) {
            $user = User::query()->find($creatorId);
            if ($user) {
                app(ChatConversationService::class)->supportForStudent($user);
            }
        }
    }

    public function down(): void
    {
        throw new LogicException('Merged chat histories cannot be automatically separated.');
    }
};
