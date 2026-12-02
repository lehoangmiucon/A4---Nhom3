<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('rooms', function (Blueprint $table) { $table->unsignedSmallInteger('maintenance_interval_days')->default(365)->after('name'); });
        Schema::create('maintenance_visit_user', function (Blueprint $table) {
            $table->id(); $table->foreignId('maintenance_visit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); $table->timestamps();
            $table->unique(['maintenance_visit_id', 'user_id']); $table->index(['user_id', 'maintenance_visit_id']);
        });
        DB::table('maintenance_visits')->select('id', 'staff_id')->orderBy('id')->chunk(500, function ($visits) {
            $now = now(); $rows = $visits->map(fn ($visit) => ['maintenance_visit_id' => $visit->id, 'user_id' => $visit->staff_id, 'created_at' => $now, 'updated_at' => $now])->all();
            if ($rows) DB::table('maintenance_visit_user')->insertOrIgnore($rows);
        });
    }
    public function down(): void { Schema::dropIfExists('maintenance_visit_user'); Schema::table('rooms', function (Blueprint $table) { $table->dropColumn('maintenance_interval_days'); }); }
};
