<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            if (! Schema::hasColumn('tickets', 'rejection_reason')) {
                $table->string('rejection_reason', 32)->nullable();
            }
            if (! Schema::hasColumn('tickets', 'rejection_note')) {
                $table->text('rejection_note')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            if (Schema::hasColumn('tickets', 'rejection_note')) {
                $table->dropColumn('rejection_note');
            }
            if (Schema::hasColumn('tickets', 'rejection_reason')) {
                $table->dropColumn('rejection_reason');
            }
        });
    }
};
