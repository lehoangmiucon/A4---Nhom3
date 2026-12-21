<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('buildings', 'buildings_campus_id_code_unique', 'unique')) {
            Schema::table('buildings', fn (Blueprint $table) => $table->unique(['campus_id', 'code']));
        }
        foreach (['buildings_code_unique', 'buildings_campus_code_unique'] as $index) {
            if (Schema::hasIndex('buildings', $index, 'unique')) {
                Schema::table('buildings', fn (Blueprint $table) => $table->dropUnique($index));
            }
        }
    }

    public function down(): void
    {
        if (DB::table('buildings')->select('code')->groupBy('code')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Cannot restore global building code uniqueness while duplicate codes exist across campuses.');
        }

        Schema::table('buildings', fn (Blueprint $table) => $table->unique('code'));
        if (! Schema::hasIndex('buildings', ['campus_id'])) {
            Schema::table('buildings', fn (Blueprint $table) => $table->index('campus_id'));
        }
        Schema::table('buildings', fn (Blueprint $table) => $table->dropUnique(['campus_id', 'code']));
    }
};
