<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buildings', function (Blueprint $table): void {
            $table->dropUnique('buildings_code_unique');
            $table->unique(['campus_id', 'code'], 'buildings_campus_code_unique');
        });
    }

    public function down(): void
    {
        Schema::table('buildings', function (Blueprint $table): void {
            $table->dropUnique('buildings_campus_code_unique');
            $table->unique('code', 'buildings_code_unique');
        });
    }
};