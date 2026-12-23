<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_guides', function (Blueprint $table) {
            $table->id();
            // Preserve the identity of a removed device without blocking inventory maintenance.
            $table->unsignedBigInteger('campus_id');
            $table->unsignedBigInteger('room_id');
            $table->unsignedBigInteger('equipment_id');
            $table->unsignedBigInteger('category_id');
            $table->string('source', 16);
            $table->unsignedBigInteger('source_id');
            $table->unsignedInteger('version')->default(1);
            $table->unique(['source', 'source_id', 'version']);
            $table->unsignedBigInteger('author_id');
            $table->text('original');
            $table->string('status', 20);
            $table->string('title');
            $table->string('conditions')->nullable();
            $table->json('steps');
            $table->string('verification');
            $table->boolean('compatible')->default(false);
            $table->unsignedBigInteger('reviewer_id')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->string('reason')->nullable();
            $table->unsignedBigInteger('merged_into')->nullable()->index();
            $table->string('fingerprint', 64)->nullable()->unique();
            $table->timestamps();
            $table->index(['campus_id', 'status', 'category_id']);
            $table->index(['equipment_id', 'status']);
        });
        Schema::create('knowledge_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guide_id')->constrained('knowledge_guides');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('room_id');
            $table->unsignedBigInteger('equipment_id');
            $table->json('snapshot');
            $table->unsignedSmallInteger('tried')->default(0);
            $table->string('result', 16)->default('ongoing');
            $table->boolean('assisted')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'equipment_id', 'result']);
            $table->index(['guide_id', 'equipment_id', 'result']);
        });
        DB::table('access_permissions')->insert([
            'slug' => 'knowledge.review', 'name' => 'Kiểm duyệt và thu hồi hướng dẫn sự cố',
            'module' => 'Kho tri thức', 'audience' => 'admin', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('access_permissions')->where('slug', 'knowledge.review')->delete();
        Schema::dropIfExists('knowledge_attempts');
        Schema::dropIfExists('knowledge_guides');
    }
};
