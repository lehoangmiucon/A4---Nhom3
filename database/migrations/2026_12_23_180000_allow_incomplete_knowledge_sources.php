<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knowledge_guides', function (Blueprint $table) {
            $table->unsignedBigInteger('equipment_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('knowledge_guides')->whereNull('equipment_id')->exists()) {
            throw new RuntimeException('Còn nguồn chưa xác định thiết bị. Không thể bỏ hỗ trợ nguồn thiếu dữ liệu.');
        }
        Schema::table('knowledge_guides', function (Blueprint $table) {
            $table->unsignedBigInteger('equipment_id')->nullable(false)->change();
        });
    }
};
