<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private array $permissions = [
        'maintenance.view' => ['Xem lịch sử và chi tiết bảo trì phòng', ['schedule.view']],
        'maintenance.create' => ['Tạo và phân công ca bảo trì phòng', ['schedule.view', 'ticket.assign']],
        'maintenance.cancel' => ['Hủy ca bảo trì phòng', ['schedule.view', 'schedule.cancel']],
    ];

    public function up(): void
    {
        foreach ($this->permissions as $slug => [$name]) {
            DB::table('access_permissions')->insert([
                'slug' => $slug,
                'name' => $name,
                'module' => 'Bảo trì phòng',
                'audience' => 'admin',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach ($this->permissions as $slug => [, $requiredSourceSlugs]) {
            $targetId = DB::table('access_permissions')->where('slug', $slug)->value('id');
            $sourceIds = DB::table('access_permissions')->whereIn('slug', $requiredSourceSlugs)->pluck('id');
            $roleGrants = DB::table('access_role_permission')->whereIn('access_permission_id', $sourceIds)
                ->get(['access_role_id', 'access_permission_id'])->groupBy('access_role_id');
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
    }

    public function down(): void
    {
        $ids = DB::table('access_permissions')->whereIn('slug', array_keys($this->permissions))->pluck('id');
        DB::table('access_role_permission')->whereIn('access_permission_id', $ids)->delete();
        DB::table('access_permissions')->whereIn('id', $ids)->delete();
    }
};
