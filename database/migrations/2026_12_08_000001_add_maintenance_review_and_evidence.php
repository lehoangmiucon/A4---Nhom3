<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_visits', function (Blueprint $table): void {
            if (! Schema::hasColumn('maintenance_visits', 'submitted_at')) {
                $table->timestamp('submitted_at')->nullable()->after('started_at');
            }
            if (! Schema::hasColumn('maintenance_visits', 'reviewed_at')) {
                $table->timestamp('reviewed_at')->nullable()->after('completed_at');
            }
            if (! Schema::hasColumn('maintenance_visits', 'reviewed_by_id')) {
                $table->foreignId('reviewed_by_id')->nullable()->after('staff_id')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('maintenance_visits', 'review_note')) {
                $table->text('review_note')->nullable()->after('result');
            }
        });

        if (! Schema::hasTable('maintenance_visit_attachments')) {
            Schema::create('maintenance_visit_attachments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('maintenance_visit_id')->constrained()->cascadeOnDelete();
                $table->foreignId('uploaded_by_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('path');
                $table->string('original_name');
                $table->timestamps();
                $table->index(['maintenance_visit_id', 'created_at'], 'mva_visit_created_idx');
            });
        } elseif (! collect(Schema::getIndexes('maintenance_visit_attachments'))->contains(fn (array $index): bool => $index['name'] === 'mva_visit_created_idx')) {
            Schema::table('maintenance_visit_attachments', function (Blueprint $table): void {
                $table->index(['maintenance_visit_id', 'created_at'], 'mva_visit_created_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_visit_attachments');
        Schema::table('maintenance_visits', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reviewed_by_id');
            $table->dropColumn(['submitted_at', 'reviewed_at', 'review_note']);
        });
    }
};
