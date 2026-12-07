<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buildings', function (Blueprint $table): void {
            $table->dropUnique('buildings_code_unique');
            $table->unique(['campus_id', 'code']);
        });
    }

    public function down(): void
    {
        if (DB::table('buildings')->select('code')->groupBy('code')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Cannot restore global building code uniqueness while duplicate codes exist across campuses.');
        }

        Schema::table('buildings', function (Blueprint $table): void {
            $table->dropUnique(['campus_id', 'code']);
            $table->unique('code');
        });
    }
};
