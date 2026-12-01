<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campuses', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        $now = now();
        $campusId = DB::table('campuses')->insertGetId([
            'code' => 'MAIN',
            'name' => 'Cơ sở chính',
            'description' => 'Cơ sở mặc định được tạo khi nâng cấp hệ thống.',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        Schema::table('buildings', function (Blueprint $table): void {
            $table->foreignId('campus_id')->nullable()->after('id')->constrained('campuses')->restrictOnDelete();
        });
        DB::table('buildings')->update(['campus_id' => $campusId]);

        Schema::table('tickets', function (Blueprint $table): void {
            $table->foreignId('campus_id')->nullable()->after('reporter_id')->constrained('campuses')->nullOnDelete();
        });
        DB::table('tickets')->update(['campus_id' => $campusId]);
        DB::table('tickets')->select(['id', 'room_id'])->whereNotNull('room_id')->orderBy('id')->chunkById(500, function ($tickets): void {
            foreach ($tickets as $ticket) {
                $campusId = DB::table('rooms')
                    ->join('buildings', 'buildings.id', '=', 'rooms.building_id')
                    ->where('rooms.id', $ticket->room_id)
                    ->value('buildings.campus_id');
                if ($campusId !== null) {
                    DB::table('tickets')->where('id', $ticket->id)->update(['campus_id' => $campusId]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('campus_id');
        });
        Schema::table('buildings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('campus_id');
        });
        Schema::dropIfExists('campuses');
    }
};