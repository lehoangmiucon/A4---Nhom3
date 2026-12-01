@extends('admin.layouts.app')
@section('title', 'Vai trò & phân quyền · Helpdesk')
@section('content')
<section class="page-title-row"><div><p class="eyebrow">QUẢN LÝ TRUY CẬP</p><h1>Vai trò &amp; phân quyền</h1><p>Tạo vai trò, chọn thao tác được phép và gán vai trò cho quản lý hoặc nhân viên trong trang Đội ngũ.</p></div><a class="button button-primary" href="{{ url('/admin/pages/access-role-form') }}"><i class="fa-solid fa-plus"></i> Tạo vai trò</a></section>
@if(session('access_success'))<p class="api-feedback" role="status">{{ session('access_success') }}</p>@endif
@if($errors->any())<p class="api-feedback" role="alert">{{ $errors->first() }}</p>@endif
<div class="access-role-grid">
@foreach($accessRoles as $role)
<article class="panel access-role-card"><div class="access-role-heading"><span class="access-role-icon"><i class="fa-solid fa-shield-halved"></i></span><div><h2>{{ $role->name }}</h2><span class="access-audience-badge">{{ $role->audience === 'staff' ? 'Nhân viên' : 'Quản lý' }}</span><p>{{ $role->description ?: 'Chưa có mô tả vai trò.' }}</p></div></div>
<div class="access-role-stats"><span><i class="fa-solid fa-users"></i> {{ $role->users_count }} {{ $role->audience === 'staff' ? 'nhân viên' : 'quản lý' }}</span><span><i class="fa-solid fa-key"></i> {{ $role->permissions_count }} quyền</span></div>
<div class="access-role-actions"><a class="button button-secondary" href="{{ url('/admin/pages/access-role-form?role='.$role->id) }}"><i class="fa-solid fa-pen"></i> Chỉnh sửa quyền</a>
@unless($role->is_protected)<form method="post" action="{{ url('/admin/access-roles/'.$role->id) }}" onsubmit="return confirm('Xóa vai trò này?')">@csrf @method('DELETE')<button class="button button-danger" type="submit" @disabled($role->users_count > 0) title="Chuyển tài khoản sang vai trò khác trước khi xóa"><i class="fa-solid fa-trash"></i> Xóa</button></form>@endunless</div></article>
@endforeach
</div>
<p class="access-role-help"><i class="fa-solid fa-circle-info"></i> Quyền từ nhiều vai trò được cộng lại. Phạm vi cơ sở của tài khoản vẫn được kiểm tra riêng.</p>
@endsection
@push('styles')<link rel="stylesheet" href="{{ url('/admin/assets/css/access-roles.css?v=20261201-system-permissions1') }}">@endpush
