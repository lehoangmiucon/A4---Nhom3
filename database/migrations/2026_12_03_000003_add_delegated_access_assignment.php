<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissionId = DB::table('access_permissions')->insertGetId([
            'slug' => 'access.assign',
            'name' => 'Gán vai trò thông thường cho quản lý khác',
            'module' => 'Phân quyền',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $roleId = DB::table('access_roles')->insertGetId([
            'name' => 'Quản lý được ủy quyền cấp vai trò',
            'description' => 'Được gán vai trò thông thường cho quản lý trong phạm vi cơ sở phụ trách.',
            'is_protected' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('access_role_permission')->insert([
            'access_role_id' => $roleId,
            'access_permission_id' => $permissionId,
        ]);
        $systemRoleId = DB::table('access_roles')->where('name', 'Quản trị hệ thống')->value('id');
        if ($systemRoleId) DB::table('access_role_permission')->insert([
            'access_role_id' => $systemRoleId,
            'access_permission_id' => $permissionId,
        ]);
    }

    public function down(): void
    {
        DB::table('access_roles')->where('name', 'Quản lý được ủy quyền cấp vai trò')->delete();
        DB::table('access_permissions')->where('slug', 'access.assign')->delete();
    }
};
