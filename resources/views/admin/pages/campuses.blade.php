@extends('admin.layouts.app')

@section('title', 'Quản lý cơ sở · Helpdesk trường học')

@section('content')
<section class="campus-page-heading">
    <div><p class="eyebrow">QUẢN LÝ HỆ THỐNG</p><h1>Quản lý cơ sở</h1><p>Tổ chức địa điểm, tòa nhà và phạm vi làm việc của từng tài khoản.</p></div>
    @if($currentUser->canAccessPermission('campus.add'))
    <button class="button button-primary" type="button" data-new-campus><i class="fa-solid fa-plus" aria-hidden="true"></i> Thêm cơ sở</button>
    @endif
</section>
@if(session('campus_created') || session('campus_updated') || session('campus_error'))
    <p class="api-feedback" @if(session('campus_error')) data-state="error" @endif role="{{ session('campus_error') ? 'alert' : 'status' }}">{{ session('campus_error') ?? session('campus_created') ?? session('campus_updated') }}</p>
@endif
@if($errors->any())<div class="api-feedback" role="alert" data-state="error">{{ $errors->first() }}</div>@endif
<section class="campus-summary" aria-label="Tổng quan cơ sở">
    <article class="panel campus-summary-card"><span class="campus-summary-icon"><i class="fa-solid fa-city" aria-hidden="true"></i></span><div><small>Cơ sở được cấp</small><strong>{{ $managedCampuses->count() }}</strong></div></article>
    <article class="panel campus-summary-card"><span class="campus-summary-icon"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span><div><small>Đang hoạt động</small><strong>{{ $managedCampuses->where('is_active', true)->count() }}</strong></div></article>
    <article class="panel campus-summary-card"><span class="campus-summary-icon"><i class="fa-solid fa-building" aria-hidden="true"></i></span><div><small>Tòa nhà</small><strong>{{ $managedCampuses->sum('buildings_count') }}</strong></div></article>
</section>
<div class="campus-admin-grid">
    <section class="panel campus-list-panel">
        <div class="panel-heading"><div><p class="eyebrow">DANH SÁCH</p><h2 class="section-heading">Các cơ sở bạn quản lý</h2></div><span class="device-tag">{{ $managedCampuses->count() }} cơ sở</span></div>
        <div class="campus-card-list">
            @forelse($managedCampuses as $campus)
                <article class="campus-card {{ $campus->is_active ? '' : 'is-inactive' }}">
                    <div class="campus-card-mark"><i class="fa-solid fa-location-dot" aria-hidden="true"></i></div>
                    <div class="campus-card-main">
                        <div class="campus-card-title"><h3>{{ $campus->name }}</h3><span class="campus-status {{ $campus->is_active ? 'is-active' : '' }}">{{ $campus->is_active ? 'Đang hoạt động' : 'Đã tạm dừng' }}</span></div>
                        <p>{{ $campus->description ?: 'Chưa có địa chỉ hoặc mô tả.' }}</p>
                        <div class="campus-card-meta"><span><i class="fa-solid fa-hashtag" aria-hidden="true"></i> {{ $campus->code }}</span><span><i class="fa-solid fa-building" aria-hidden="true"></i> {{ $campus->buildings_count }} tòa nhà</span><span><i class="fa-solid fa-users" aria-hidden="true"></i> {{ $campus->users_count }} thành viên</span></div>
                    </div>
                    @if($currentUser->canAccessPermission('campus.edit') || $currentUser->canAccessPermission('campus.status') || $currentUser->canAccessPermission('campus.delete'))
                    <div class="campus-card-actions">
                        @if($currentUser->canAccessPermission('campus.edit'))<button class="button button-secondary" type="button" data-edit-campus data-id="{{ $campus->id }}" data-code="{{ $campus->code }}" data-name="{{ $campus->name }}" data-description="{{ $campus->description }}"><i class="fa-solid fa-pen" aria-hidden="true"></i> Sửa</button>@endif
                        @if($currentUser->canAccessPermission('campus.status'))<form method="post" action="{{ route('admin.campuses.status', $campus) }}">@csrf @method('PATCH')<input type="hidden" name="is_active" value="{{ $campus->is_active ? 0 : 1 }}"><button class="button {{ $campus->is_active ? 'button-danger' : 'button-secondary' }}" type="submit">{{ $campus->is_active ? 'Tạm dừng' : 'Kích hoạt' }}</button></form>@endif
                        @if($currentUser->canAccessPermission('campus.delete') && $managedCampuses->count() > 1 && !$campus->buildings_count && $campus->users_count === 1 && $campus->users()->where('users.id', $currentUser->id)->exists())
                        <button class="button button-danger" type="button" data-delete-campus data-id="{{ $campus->id }}" data-name="{{ $campus->name }}"><i class="fa-solid fa-trash" aria-hidden="true"></i> Xóa</button>
                        @endif
                    </div>
                    @endif
                </article>
            @empty
                <div class="campus-empty"><i class="fa-solid fa-map-location-dot" aria-hidden="true"></i><strong>Chưa có cơ sở được cấp</strong><span>Liên hệ quản trị viên để được phân quyền cơ sở.</span></div>
            @endforelse
        </div>
    </section>
    </div>
    @if($currentUser->canAccessPermission('campus.add') || $currentUser->canAccessPermission('campus.edit'))
    <dialog class="campus-dialog" id="campus-dialog" @if($errors->hasAny(['code', 'name', 'description'])) data-auto-open="true" @endif>
    <section class="campus-form-panel" id="campus-form-panel">
        <button class="campus-dialog-close" type="button" data-close-campus-dialog aria-label="Đóng biểu mẫu"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        <div class="campus-form-icon"><i class="fa-solid fa-city" aria-hidden="true"></i></div>
        <p class="eyebrow" data-campus-form-eyebrow>THÊM ĐỊA ĐIỂM</p><h2 class="section-heading" data-campus-form-title>Tạo cơ sở mới</h2>
        <p class="campus-form-help">Mỗi cơ sở có danh sách tòa nhà, phòng và nhóm nhân sự riêng.</p>
        <form class="role-form" id="campus-form" action="{{ route('admin.campuses.store') }}" method="post">
            @csrf <input type="hidden" name="_method" value="POST" data-campus-method>
            <label class="form-item"><span>Mã cơ sở <b>*</b></span><input name="code" maxlength="40" required placeholder="Ví dụ: CS02" value="{{ old('code') }}"></label>
            <label class="form-item"><span>Tên cơ sở <b>*</b></span><input name="name" maxlength="120" required placeholder="Ví dụ: Cơ sở Quận 7" value="{{ old('name') }}"></label>
            <label class="form-item"><span>Địa chỉ hoặc mô tả</span><textarea name="description" maxlength="1000" rows="4" placeholder="Địa chỉ, khu vực hoặc thông tin nhận biết">{{ old('description') }}</textarea></label>
            <div class="campus-form-actions"><button class="button button-primary" type="submit"><i class="fa-solid fa-check" aria-hidden="true"></i> <span data-campus-submit>Thêm cơ sở</span></button><button class="button button-secondary" type="button" data-cancel-campus>Hủy</button></div>
        </form>
    </section>
    </dialog>
    @endif
@endsection

@section('scripts')
<script src="../assets/js/campuses.js?v=20261203-access-roles1"></script>
@endsection
