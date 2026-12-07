<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('buildings')->select('code')->groupBy('code')
            ->havingRaw('COUNT(*) > 1')->pluck('code');
        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException('Hãy đổi các mã khu nhà trùng trước khi cập nhật: '.$duplicates->implode(', '));
        }

        Schema::table('buildings', function (Blueprint $table): void {
            $table->unique('code');
        });
        Schema::table('buildings', function (Blueprint $table): void {
            $table->dropUnique(['campus_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::table('buildings', function (Blueprint $table): void {
            $table->unique(['campus_id', 'code']);
        });
        Schema::table('buildings', function (Blueprint $table): void {
            $table->dropUnique('buildings_code_unique');
        });
    }
};
