<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('module');
            $table->timestamps();
        });
        Schema::create('access_roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_protected')->default(false);
            $table->timestamps();
        });
        Schema::create('access_role_permission', function (Blueprint $table): void {
            $table->foreignId('access_role_id')->constrained('access_roles')->cascadeOnDelete();
            $table->foreignId('access_permission_id')->constrained('access_permissions')->cascadeOnDelete();
            $table->primary(['access_role_id', 'access_permission_id']);
        });
        Schema::create('access_role_user', function (Blueprint $table): void {
            $table->foreignId('access_role_id')->constrained('access_roles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['access_role_id', 'user_id']);
            $table->index('user_id');
        });
        $catalogue = [
            'campus.add' => ['Cơ sở', 'Thêm cơ sở'],
            'campus.edit' => ['Cơ sở', 'Sửa cơ sở'],
            'campus.status' => ['Cơ sở', 'Tạm dừng hoặc kích hoạt cơ sở'],
            'campus.delete' => ['Cơ sở', 'Xóa cơ sở trống'],
            'location.add' => ['Tòa nhà & phòng', 'Thêm tòa nhà hoặc phòng'],
            'location.edit' => ['Tòa nhà & phòng', 'Sửa tòa nhà hoặc phòng'],
            'location.delete' => ['Tòa nhà & phòng', 'Xóa tòa nhà hoặc phòng'],
            'manager.edit' => ['Tài khoản quản lý', 'Sửa quản lý và phạm vi cơ sở'],
            'manager.status' => ['Tài khoản quản lý', 'Khóa hoặc mở khóa quản lý'],
            'access.manage' => ['Phân quyền', 'Tạo vai trò và cấp quyền'],
        ];
        foreach ($catalogue as $slug => [$module, $name]) {
            DB::table('access_permissions')->insert(['slug' => $slug, 'module' => $module, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }
        $systemRoleId = DB::table('access_roles')->insertGetId(['name' => 'Quản trị hệ thống', 'description' => 'Toàn quyền quản trị và cấp vai trò.', 'is_protected' => true, 'created_at' => now(), 'updated_at' => now()]);
        $managerRoleId = DB::table('access_roles')->insertGetId(['name' => 'Quản lý', 'description' => 'Vận hành và xử lý công việc tại các cơ sở được cấp.', 'is_protected' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach (DB::table('access_permissions')->pluck('id') as $permissionId) {
            DB::table('access_role_permission')->insert(['access_role_id' => $systemRoleId, 'access_permission_id' => $permissionId]);
        }
        foreach (DB::table('users')->where('role', 'admin')->select('id', 'is_system_admin')->get() as $user) {
            DB::table('access_role_user')->insert(['user_id' => $user->id, 'access_role_id' => $user->is_system_admin ? $systemRoleId : $managerRoleId]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('access_role_user');
        Schema::dropIfExists('access_role_permission');
        Schema::dropIfExists('access_roles');
        Schema::dropIfExists('access_permissions');
    }
};
