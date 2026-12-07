@extends('admin.layouts.app')
@section('title', ($accessRole->exists ? 'Sửa' : 'Tạo').' vai trò · Helpdesk')
@section('content')
<section class="page-title-row"><div><p class="eyebrow">PHÂN QUYỀN HỆ THỐNG</p><h1>{{ $accessRole->exists ? 'Chỉnh sửa vai trò' : 'Tạo vai trò mới' }}</h1><p>Tạo quyền truy cập dành cho tài khoản quản lý.</p></div><a class="button button-secondary" href="{{ url('/admin/pages/access-roles') }}"><i class="fa-solid fa-arrow-left"></i> Danh sách vai trò</a></section>
@if($errors->any())<p class="api-feedback" role="alert">{{ $errors->first() }}</p>@endif
<form class="access-role-form" method="post" action="{{ $accessRole->exists ? url('/admin/access-roles/'.$accessRole->id) : url('/admin/access-roles') }}">@csrf @if($accessRole->exists) @method('PUT') @endif
<section class="panel access-role-section"><div class="access-section-title"><span>01</span><div><h2>Thông tin vai trò</h2><p>Tạo quyền truy cập dành cho tài khoản quản lý.</p></div></div><div class="access-role-fields"><label>Áp dụng cho<strong>Quản lý</strong></label><label>Tên vai trò<input name="name" maxlength="100" required value="{{ old('name', $accessRole->name) }}" @readonly($accessRole->is_protected)></label><label>Mô tả<textarea name="description" maxlength="1000" rows="2">{{ old('description', $accessRole->description) }}</textarea></label></div></section>
<section class="panel access-role-section"><div class="access-section-title"><span>02</span><div><h2>Quyền truy cập</h2><p>Quyền thay đổi sẽ áp dụng cho mọi tài khoản đang dùng vai trò này.</p></div></div>
@php($selectedPermissions = old('permission_ids', $accessRole->exists ? $accessRole->permissions->pluck('id')->all() : []))
<div class="access-matrix-toolbar"><label><input type="checkbox" data-all-permissions> Chọn tất cả</label><small data-all-permissions-count>{{ $accessPermissions->flatten()->count() }} thao tác</small></div>
<div class="access-matrix">@foreach($accessPermissions as $module => $items)
<section class="access-matrix-group"><label class="access-group-heading"><input type="checkbox" data-group-toggle="{{ $module }}"><strong>{{ $module }}</strong><small>{{ $items->count() }} quyền</small></label><div class="access-permission-list">@foreach($items as $permission)@if($permission->slug === 'access.manage' && (!$accessRole->exists || $accessRole->name !== 'Quản trị hệ thống')) @continue @endif<label><input type="checkbox" name="permission_ids[]" value="{{ $permission->id }}" data-permission-checkbox data-module="{{ $module }}" @checked(in_array($permission->id, $selectedPermissions))><span>{{ $permission->name }}</span></label>@endforeach</div></section>
@endforeach</div></section>
<div class="access-role-footer"><a class="button button-secondary" href="{{ url('/admin/pages/access-roles') }}">Hủy</a><button class="button button-primary" type="submit"><i class="fa-solid fa-check"></i> Lưu vai trò</button></div></form>
@endsection
@push('styles')<link rel="stylesheet" href="{{ url('/admin/assets/css/access-roles.css?v=20261201-system-permissions1') }}">@endpush
@section('scripts')<script src="{{ url('/admin/assets/js/access-roles.js?v=20261202-manager-only1') }}"></script>@endsection
