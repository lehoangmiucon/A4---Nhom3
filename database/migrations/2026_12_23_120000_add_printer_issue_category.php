<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('categories')->whereIn('name', ['Máy in', 'Printer'])->exists()) {
            DB::table('categories')->insert([
                'name' => 'Máy in',
                'color' => '#0F766E',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // The category may predate this migration or already have staff and tickets.
    }
};
