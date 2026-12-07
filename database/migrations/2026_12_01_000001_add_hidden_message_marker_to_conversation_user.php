<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversation_user', function (Blueprint $table): void {
            $table->unsignedBigInteger('hidden_through_message_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('conversation_user', fn (Blueprint $table) => $table->dropColumn('hidden_through_message_id'));
    }
};
