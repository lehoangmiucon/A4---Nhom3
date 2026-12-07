<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_system_admin')->default(false);
            $table->boolean('can_manage_campuses')->default(false);
            $table->boolean('can_manage_locations')->default(false);
            $table->boolean('can_manage_manager_accounts')->default(false);
        });

        // Bootstrap one existing administrator. New managers receive no sensitive rights.
        $ownerId = DB::table('users')->where('role', 'admin')->where('is_deleted', false)->orderBy('id')->value('id');
        if ($ownerId) DB::table('users')->where('id', $ownerId)->update(['is_system_admin' => true]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['is_system_admin', 'can_manage_campuses', 'can_manage_locations', 'can_manage_manager_accounts']);
        });
    }
};
