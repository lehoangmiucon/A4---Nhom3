<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Keep this migration entry for existing installs. Preserve private threads on upgrades.
    }

    public function down(): void
    {
        throw new LogicException('Merged chat histories cannot be automatically separated.');
    }
};
