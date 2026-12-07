<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('access_permissions')->insert([
            'slug' => 'maintenance.update',
            'name' => 'Cập nhật tiến độ và kết quả bảo trì',
            'module' => 'Bảo trì phòng',
            'audience' => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sourceIds = DB::table('access_permissions')->whereIn('slug', ['schedule.view', 'ticket.assign'])->pluck('id');
        $roleGrants = DB::table('access_role_permission')->whereIn('access_permission_id', $sourceIds)
            ->get(['access_role_id', 'access_permission_id'])->groupBy('access_role_id');
        $targetId = DB::table('access_permissions')->where('slug', 'maintenance.update')->value('id');
        foreach ($roleGrants as $roleId => $grants) {
            if ($grants->pluck('access_permission_id')->unique()->count() !== $sourceIds->count()) {
                continue;
            }
            DB::table('access_role_permission')->insertOrIgnore([
                'access_role_id' => $roleId,
                'access_permission_id' => $targetId,
            ]);
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('access_permissions')->where('slug', 'maintenance.update')->value('id');
        if ($permissionId) {
            DB::table('access_role_permission')->where('access_permission_id', $permissionId)->delete();
            DB::table('access_permissions')->where('id', $permissionId)->delete();
        }
    }
};