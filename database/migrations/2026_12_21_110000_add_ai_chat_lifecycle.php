<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('title', 160)->nullable();
            $table->string('status', 16)->nullable();
            $table->string('channel', 12)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->index(['type', 'status', 'last_activity_at']);
            $table->index(['created_by_id', 'type', 'last_activity_at']);
        });

        DB::table('conversations')->where('type', 'assistant')->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                $messages = DB::table('chat_messages')->where('conversation_id', $row->id);
                $first = (clone $messages)->where('sender_type', 'user')->orderBy('id')->value('body');
                DB::table('conversations')->where('id', $row->id)->update([
                    'status' => $row->ticket_id ? 'ESCALATED' : 'ACTIVE',
                    'closed_at' => $row->ticket_id ? now() : null,
                    'channel' => $messages->where('metadata->source', 'voice')->exists() ? 'voice' : 'chat',
                    'title' => $first ? Str::limit(Str::squish($first), 68) : null,
                    'last_activity_at' => $row->updated_at ?? now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropIndex(['type', 'status', 'last_activity_at']);
            $table->dropIndex(['created_by_id', 'type', 'last_activity_at']);
            $table->dropColumn(['title', 'status', 'channel', 'closed_at', 'last_activity_at']);
        });
    }
};
