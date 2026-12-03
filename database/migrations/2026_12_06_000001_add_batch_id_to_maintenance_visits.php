<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('maintenance_visits', function (Blueprint $table): void {
            $table->uuid('batch_id')->nullable()->index();
        });

        $groups = DB::table('maintenance_visits')->orderBy('id')->get([
            'id', 'campus_id', 'created_by_id', 'title', 'instructions', 'starts_at', 'ends_at', 'created_at',
        ])->groupBy(fn (object $visit): string => json_encode([
            $visit->campus_id,
            $visit->created_by_id,
            $visit->title,
            $visit->instructions,
            $visit->starts_at,
            $visit->ends_at,
            $visit->created_at,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        foreach ($groups as $visits) {
            DB::table('maintenance_visits')->whereIn('id', $visits->pluck('id'))
                ->update(['batch_id' => (string) Str::uuid()]);
        }
    }

    public function down(): void
    {
        Schema::table('maintenance_visits', function (Blueprint $table): void {
            $table->dropIndex('maintenance_visits_batch_id_index');
            $table->dropColumn('batch_id');
        });
    }
};
