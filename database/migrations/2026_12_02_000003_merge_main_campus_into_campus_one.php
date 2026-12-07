<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('campuses')) {
            return;
        }

        $source = DB::table('campuses')->where('code', 'MAIN')->first();
        if (! $source) {
            return;
        }

        $target = DB::table('campuses')->where('code', 'CAMPUS1')->first();
        if (! $target) {
            DB::table('campuses')->where('id', $source->id)->update([
                'code' => 'CAMPUS1',
                'name' => 'Cơ sở 1',
                'description' => 'Cơ sở thứ nhất',
                'updated_at' => now(),
            ]);

            return;
        }

        if ((int) $source->id === (int) $target->id) {
            return;
        }

        DB::transaction(function () use ($source, $target): void {
            if (Schema::hasTable('campus_user')) {
                $now = now();
                foreach (DB::table('campus_user')->where('campus_id', $source->id)->pluck('user_id') as $userId) {
                    DB::table('campus_user')->insertOrIgnore([
                        'campus_id' => $target->id,
                        'user_id' => $userId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
                DB::table('campus_user')->where('campus_id', $source->id)->delete();
            }

            DB::table('buildings')->where('campus_id', $source->id)->update([
                'campus_id' => $target->id,
            ]);
            DB::table('tickets')->where('campus_id', $source->id)->update([
                'campus_id' => $target->id,
            ]);

            DB::table('campuses')->where('id', $source->id)->delete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Campus data consolidation cannot be automatically reversed.');
    }
};
