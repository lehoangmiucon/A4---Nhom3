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

        if (! Schema::hasIndex('buildings', 'buildings_code_unique', 'unique')) {
            Schema::table('buildings', fn (Blueprint $table) => $table->unique('code'));
        }
        // InnoDB may have discarded the implicit FK index in favor of the composite one.
        if (! Schema::hasIndex('buildings', ['campus_id'])) {
            Schema::table('buildings', fn (Blueprint $table) => $table->index('campus_id'));
        }
        foreach (['buildings_campus_code_unique', 'buildings_campus_id_code_unique'] as $index) {
            if (Schema::hasIndex('buildings', $index, 'unique')) {
                Schema::table('buildings', fn (Blueprint $table) => $table->dropUnique($index));
            }
        }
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
