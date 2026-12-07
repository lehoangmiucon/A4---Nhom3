<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('access_roles', fn (Blueprint $table) => $table->string('audience', 20)->default('admin'));
        Schema::table('access_permissions', fn (Blueprint $table) => $table->string('audience', 20)->default('admin'));

        $admin = [
            'dashboard.view' => ['Tổng quan', 'Xem tổng quan'],
            'ticket.view' => ['Phiếu sự cố', 'Xem phiếu của cơ sở'],
            'ticket.assign' => ['Phiếu sự cố', 'Phân công nhân viên xử lý'],
            'ticket.close' => ['Phiếu sự cố', 'Xác nhận hoàn thành phiếu'],
            'ticket.reject' => ['Phiếu sự cố', 'Từ chối phiếu'],
            'ticket.reopen' => ['Phiếu sự cố', 'Mở lại phiếu'],
            'schedule.view' => ['Lịch phân công', 'Xem lịch phân công'],
            'schedule.cancel' => ['Lịch phân công', 'Hủy lịch phân công'],
            'location.view' => ['Tòa nhà & phòng', 'Xem tòa nhà và phòng'],
            'campus.view' => ['Cơ sở', 'Xem danh sách cơ sở'],
            'team.view' => ['Đội ngũ', 'Xem quản lý và nhân viên'],
            'staff.add' => ['Đội ngũ', 'Thêm nhân viên kỹ thuật'],
            'staff.edit' => ['Đội ngũ', 'Sửa thông tin nhân viên'],
            'staff.status' => ['Đội ngũ', 'Khóa hoặc mở khóa nhân viên'],
            'user.view' => ['Người dùng', 'Xem danh sách người dùng'],
            'user.edit' => ['Người dùng', 'Sửa vai trò người dùng'],
            'user.status' => ['Người dùng', 'Khóa hoặc mở khóa người dùng'],
            'category.view' => ['Danh mục lỗi', 'Xem danh mục lỗi'],
            'category.add' => ['Danh mục lỗi', 'Thêm danh mục lỗi'],
            'category.edit' => ['Danh mục lỗi', 'Sửa danh mục lỗi'],
            'category.delete' => ['Danh mục lỗi', 'Xóa danh mục lỗi'],
            'report.view' => ['Báo cáo', 'Xem báo cáo'],
            'activity.view' => ['Nhật ký', 'Xem nhật ký thao tác'],
        ];
        $staff = [
            'work.dashboard.view' => ['Nhân viên · Tổng quan', 'Xem tổng quan công việc'],
            'work.ticket.view' => ['Nhân viên · Phiếu', 'Xem phiếu được phân công'],
            'work.ticket.update' => ['Nhân viên · Phiếu', 'Bắt đầu xử lý và gửi kết quả'],
            'work.schedule.view' => ['Nhân viên · Lịch', 'Xem lịch làm việc'],
            'work.schedule.acknowledge' => ['Nhân viên · Lịch', 'Xác nhận lịch được giao'],
        ];
        foreach (['admin' => $admin, 'staff' => $staff] as $audience => $catalogue) {
            foreach ($catalogue as $slug => [$module, $name]) {
                DB::table('access_permissions')->insert([
                    'slug' => $slug, 'name' => $name, 'module' => $module, 'audience' => $audience,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        $adminRoleIds = DB::table('access_roles')->where('audience', 'admin')
            ->where('name', '!=', 'Quản lý được ủy quyền cấp vai trò')->pluck('id');
        $adminPermissionIds = DB::table('access_permissions')->whereIn('slug', array_keys($admin))->pluck('id');
        foreach ($adminRoleIds as $roleId) {
            foreach ($adminPermissionIds as $permissionId) {
                DB::table('access_role_permission')->updateOrInsert(
                    ['access_role_id' => $roleId, 'access_permission_id' => $permissionId], []
                );
            }
        }
        $staffRoleId = DB::table('access_roles')->insertGetId([
            'name' => 'Nhân viên kỹ thuật', 'description' => 'Quyền mặc định để xem và xử lý công việc được giao.',
            'audience' => 'staff', 'is_protected' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (DB::table('access_permissions')->where('audience', 'staff')->pluck('id') as $permissionId) {
            DB::table('access_role_permission')->insert([
                'access_role_id' => $staffRoleId, 'access_permission_id' => $permissionId,
            ]);
        }
        foreach (DB::table('users')->where('role', 'staff')->pluck('id') as $userId) {
            DB::table('access_role_user')->updateOrInsert(
                ['user_id' => $userId, 'access_role_id' => $staffRoleId], []
            );
        }
    }

    public function down(): void
    {
        DB::table('access_roles')->where('name', 'Nhân viên kỹ thuật')->delete();
        DB::table('access_permissions')->whereIn('slug', [
            'dashboard.view','ticket.view','ticket.assign','ticket.close','ticket.reject','ticket.reopen',
            'schedule.view','schedule.cancel','location.view','campus.view','team.view','staff.add',
            'staff.edit','staff.status','user.view','user.edit','user.status','category.view',
            'category.add','category.edit','category.delete','report.view','activity.view',
            'work.dashboard.view','work.ticket.view','work.ticket.update','work.schedule.view',
            'work.schedule.acknowledge',
        ])->delete();
        Schema::table('access_permissions', fn (Blueprint $table) => $table->dropColumn('audience'));
        Schema::table('access_roles', fn (Blueprint $table) => $table->dropColumn('audience'));
    }
};
