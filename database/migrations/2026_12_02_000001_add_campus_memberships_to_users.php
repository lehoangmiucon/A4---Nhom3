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
            $table->foreignId('primary_campus_id')->nullable()->after('role')->constrained('campuses')->nullOnDelete();
        });

        Schema::create('campus_user', function (Blueprint $table): void {
            $table->foreignId('campus_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['campus_id', 'user_id']);
            $table->index(['user_id', 'campus_id']);
        });

        $campusIds = DB::table('campuses')->pluck('id');
        $mainCampusId = DB::table('campuses')->where('code', 'MAIN')->value('id') ?? $campusIds->first();
        if ($mainCampusId === null) return;

        DB::table('users')->whereIn('role', ['admin', 'staff'])->update(['primary_campus_id' => $mainCampusId]);
        $now = now();
        foreach (DB::table('users')->where('role', 'admin')->pluck('id') as $userId) {
            foreach ($campusIds as $campusId) {
                DB::table('campus_user')->insertOrIgnore([
                    'campus_id' => $campusId,
                    'user_id' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
        foreach (DB::table('users')->where('role', 'staff')->pluck('id') as $userId) {
            DB::table('campus_user')->insertOrIgnore([
                'campus_id' => $mainCampusId,
                'user_id' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('campus_user');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('primary_campus_id');
        });
    }
};
