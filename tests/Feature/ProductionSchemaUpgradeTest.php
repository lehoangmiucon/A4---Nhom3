<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductionSchemaUpgradeTest extends TestCase
{
    public function test_upgrade_from_hosting_ledger_preserves_records_and_adds_missing_schema(): void
    {
        // Hosting has the pre-10/12 migrations except these support migrations
        // and the deliberately empty 03/12 building-code compatibility entry.
        $notApplied = [
            '2026_11_19_000001_create_support_session_tables.php',
            '2026_11_19_120000_add_support_conversation_workflow.php',
            '2026_11_20_090000_add_handoff_brief_to_support_messages.php',
            '2026_11_20_150000_add_soft_deletes_to_support_sessions.php',
            '2026_12_03_000005_scope_building_codes_to_campus.php',
        ];
        $baseline = array_values(array_filter(glob(database_path('migrations/*.php')), static fn ($file) =>
            basename($file) <= '2026_12_09_000001_restore_global_building_code_uniqueness.php'
            && ! in_array(basename($file), $notApplied, true)));
        $this->assertCount(50, $baseline);
        $this->artisan('migrate', ['--path' => $baseline, '--realpath' => true, '--force' => true])->assertSuccessful();
        $this->assertDatabaseCount('migrations', 50);
        $this->assertFalse(Schema::hasTable('support_sessions'));
        $this->assertFalse(Schema::hasTable('voice_sessions'));
        $this->assertFalse(Schema::hasTable('knowledge_guides'));
        $this->assertFalse(Schema::hasColumn('users', 'deleted_at'));

        $now = '2026-12-20 12:00:00';
        $user = DB::table('users')->insertGetId([
            'name' => 'Legacy Student', 'email' => 'legacy-upgrade@example.test',
            'password' => Hash::make('fixture-password'), 'role' => 'student',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $ticket = DB::table('tickets')->insertGetId([
            'ticket_number' => 'UPGRADE-LEGACY-001', 'reporter_id' => $user,
            'reporter_name' => 'Legacy Student', 'title' => 'Legacy incident',
            'description' => 'Preserve this report.', 'status' => 'new',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $conversation = DB::table('conversations')->insertGetId([
            'type' => 'assistant', 'created_by_id' => $user,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $message = DB::table('chat_messages')->insertGetId([
            'conversation_id' => $conversation, 'user_id' => $user,
            'sender_type' => 'user', 'body' => 'Projector does not start',
            'metadata' => json_encode(['source' => 'voice']),
            'created_at' => $now, 'updated_at' => $now,
        ]);

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->assertDatabaseCount('migrations', count(glob(database_path('migrations/*.php'))));
        foreach (['support_sessions', 'support_messages', 'support_idempotency_keys', 'support_commands', 'support_reports', 'voice_sessions', 'knowledge_guides', 'knowledge_attempts'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
        foreach (['support_sessions' => ['category_id', 'report_requested', 'deleted_at'], 'support_messages' => ['handoff_brief'], 'conversations' => ['title', 'status', 'channel', 'closed_at', 'last_activity_at'], 'tickets' => ['incident_summary', 'evidence_purged_at'], 'users' => ['deleted_at']] as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertTrue(Schema::hasColumn($table, $column), $table.'.'.$column);
            }
        }
        $this->assertDatabaseHas('users', ['id' => $user, 'email' => 'legacy-upgrade@example.test', 'deleted_at' => null]);
        $this->assertDatabaseHas('tickets', ['id' => $ticket, 'ticket_number' => 'UPGRADE-LEGACY-001', 'description' => 'Preserve this report.', 'evidence_purged_at' => null]);
        $this->assertDatabaseHas('chat_messages', ['id' => $message, 'body' => 'Projector does not start']);
        $this->assertDatabaseHas('conversations', ['id' => $conversation, 'status' => 'ACTIVE', 'channel' => 'voice', 'title' => 'Projector does not start']);
        $this->assertTrue(Schema::hasIndex('buildings', 'buildings_code_unique', 'unique'));
        $this->assertDatabaseHas('access_permissions', ['slug' => 'knowledge.review']);
        $this->assertDatabaseHas('access_permissions', ['slug' => 'manager.delete']);
    }
}
