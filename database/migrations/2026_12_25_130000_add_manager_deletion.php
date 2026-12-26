<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->softDeletes());
        $permission = DB::table('access_permissions')->insertGetId([
            'slug' => 'manager.delete', 'name' => 'Xóa tài khoản quản lý',
            'module' => 'Tài khoản quản lý', 'audience' => 'admin',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $role = DB::table('access_roles')->where('name', 'Quản trị hệ thống')->value('id');
        if ($role) {
            DB::table('access_role_permission')->insertOrIgnore(['access_role_id' => $role, 'access_permission_id' => $permission]);
        }
    }

    public function down(): void
    {
        DB::table('access_permissions')->where('slug', 'manager.delete')->delete();
        Schema::table('users', fn (Blueprint $table) => $table->dropSoftDeletes());
    }
};
