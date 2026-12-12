@extends('admin.layouts.app')
@section('title', 'Nhật ký thao tác · Helpdesk')
@push('styles')
<style>
.activity-log-filters { margin-bottom: 16px; }
.activity-log-filter-fields { display: grid; grid-template-columns: repeat(2, minmax(130px, .8fr)) repeat(2, minmax(0, 1.2fr)); gap: 12px; }
.activity-log-field { display: grid; gap: 6px; align-content: start; min-width: 0; }
.activity-log-field label { color: #365677; font-size: 12px; font-weight: 700; }
.activity-log-field :is(input, select) { width: 100%; min-width: 0; min-height: 42px; padding: 8px 11px; border: 1px solid #d6e3f0; border-radius: 9px; background: #fff; color: #294761; font: inherit; }
.activity-log-field :is(input, select):focus { outline: 0; border-color: #4aa1dc; box-shadow: 0 0 0 3px #1683cf1c; }
.activity-log-filter-footer { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; margin-top: 12px; }
.activity-log-filter-footer small { color: #596f86; }
.activity-log-filter-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-inline-start: auto; }
.activity-log-filter-actions .button-secondary:is(:hover, :focus-visible) { color: #1268a3; background: #eaf5ff; border-color: #9dc9ec; }
.activity-log-filter-error { margin: 10px 0 0; color: #a33131; font-size: 13px; }
.activity-log-empty { text-align: center; }
.activity-log-table { width: 100%; min-width: 680px; border-collapse: collapse; }
@media(max-width: 850px) { .activity-log-filter-fields { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media(max-width: 420px) { .activity-log-filter-fields { grid-template-columns: minmax(0, 1fr); } }
.activity-log-pagination{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-top:16px;padding:14px 2px;border-top:1px solid #edf1f5;color:#718096;font-size:12px}
.activity-log-pagination-links{display:flex;align-items:center;gap:5px}
.activity-log-pagination-links a,.activity-log-pagination-links>span{display:grid;min-width:32px;height:32px;place-items:center;padding:0 8px;border:1px solid #e7edf3;border-radius:8px;background:#fff;color:#294761;font-size:13px;font-weight:600;text-decoration:none}
.activity-log-pagination-links .current{border-color:#1686df;background:#1686df;color:#fff}
.activity-log-pagination-links [aria-disabled="true"]{opacity:.45}
.activity-log-pagination-links .ellipsis{min-width:18px;border-color:transparent;background:transparent;cursor:default}
@media(max-width:560px){.activity-log-pagination{align-items:flex-start;flex-direction:column}.activity-log-pagination-links{flex-wrap:wrap}}
</style>
@endpush
@section('content')
<section class="page-title-row"><div><p class="eyebrow">QUẢN TRỊ HỆ THỐNG</p><h1>Nhật ký thao tác</h1><p>Lịch sử phân công và thay đổi do người dùng thực hiện trên web hoặc ứng dụng.</p></div></section>
@php
    $selectedActor = (string) old('user_id', $activityFilters['user_id'] ?? '');
    $selectedAction = old('action_code', $activityFilters['action_code'] ?? '');
    $actorRoles = ['admin' => 'Quản trị viên', 'staff' => 'Kỹ thuật viên', 'student' => 'Sinh viên', 'teacher' => 'Giảng viên'];
@endphp
<form class="panel activity-log-filters" action="{{ url('/admin/pages/activity-logs') }}" method="get" aria-label="Lọc nhật ký thao tác">
    <div class="activity-log-filter-fields">
        <div class="activity-log-field">
            <label for="activity-log-from">Từ ngày</label>
            <input type="date" id="activity-log-from" name="from_date" value="{{ old('from_date', $activityFilters['from_date'] ?? '') }}">
        </div>
        <div class="activity-log-field">
            <label for="activity-log-to">Đến ngày</label>
            <input type="date" id="activity-log-to" name="to_date" value="{{ old('to_date', $activityFilters['to_date'] ?? '') }}">
        </div>
        <div class="activity-log-field">
            <label for="activity-log-user">Người thực hiện</label>
            <select id="activity-log-user" name="user_id">
                <option value="">Tất cả người thực hiện</option>
                @if($selectedActor !== '' && !$activityFilterOptions['actors']->contains('id', $selectedActor))
                    <option value="{{ $selectedActor }}" selected>Tài khoản #{{ $selectedActor }}</option>
                @endif
                @foreach($activityFilterOptions['actors'] as $actor)
                    <option value="{{ $actor->id }}" @selected($selectedActor === (string) $actor->id)>{{ $actor->name }} · {{ $actorRoles[$actor->role] ?? $actor->role }} · {{ $actor->email }}</option>
                @endforeach
            </select>
        </div>
        <div class="activity-log-field">
            <label for="activity-log-action">Loại thao tác</label>
            <select id="activity-log-action" name="action_code">
                <option value="">Tất cả thao tác</option>
                @if($selectedAction !== '' && !$activityFilterOptions['actions']->contains('code', $selectedAction))
                    <option value="{{ $selectedAction }}" selected>{{ trans('activity.other', [], 'vi') }}</option>
                @endif
                @foreach($activityFilterOptions['actions'] as $action)
                    <option value="{{ $action['code'] }}" @selected($selectedAction === $action['code'])>{{ $action['label'] }}</option>
                @endforeach
            </select>
        </div>
    </div>
    @if($errors->any())
        <p class="activity-log-filter-error" role="alert">{{ $errors->first() }}</p>
    @endif
    <div class="activity-log-filter-footer">
        <small>Ngày và giờ theo giờ Việt Nam (UTC+7)</small>
        <div class="activity-log-filter-actions">
            <a class="button button-secondary" href="{{ url('/admin/pages/activity-logs') }}">Xóa lọc</a>
            <button class="button button-primary" type="submit"><i class="fa-solid fa-filter" aria-hidden="true"></i> Lọc nhật ký</button>
        </div>
    </div>
</form>
<section class="panel" style="overflow:auto">
    <table class="data-table activity-log-table">
        <thead><tr><th>Thời gian</th><th>Người thực hiện</th><th>Thao tác</th><th>Nội dung</th><th>Địa chỉ IP</th></tr></thead>
        <tbody>
        @forelse($activityLogs as $log)
            <tr>
                <td>{{ $log->created_at?->setTimezone(\App\Support\VietnamTime::ZONE)->format('d/m/Y H:i:s') }}</td>
                <td>{{ $log->user?->name ?? 'Hệ thống / tài khoản đã xóa' }}<br><small>{{ $log->user?->email }}</small></td>
                <td>{{ $log->actionLabel() }}</td>
                <td>{{ $log->description }}
                    @if($log->properties)
                        @php
                            $oldValues = $log->properties['old_values'] ?? [];
                            $newValues = $log->properties['new_values'] ?? [];
                            $changeFields = array_unique(array_merge(array_keys($oldValues), array_keys($newValues)));
                            $fieldLabels = [
                                'name' => 'Tên', 'email' => 'Email', 'phone' => 'Số điện thoại', 'role' => 'Vai trò',
                                'is_deleted' => 'Tài khoản bị khóa', 'password_changed' => 'Mật khẩu',
                                'ticket_number' => 'Mã phiếu', 'reporter_id' => 'Người báo', 'room_id' => 'Phòng',
                                'room_label' => 'Tên phòng', 'building_label' => 'Tòa nhà', 'category_id' => 'Danh mục',
                                'assigned_to_id' => 'Nhân viên được giao', 'title' => 'Tiêu đề', 'priority' => 'Ưu tiên',
                                'rejection_reason' => 'Lý do từ chối', 'rejection_note' => 'Ghi chú từ chối',
                                'status' => 'Trạng thái', 'resolved_at' => 'Thời gian hoàn tất', 'closed_at' => 'Thời gian đóng',
                                'staff_id' => 'Nhân viên', 'starts_at' => 'Bắt đầu', 'ends_at' => 'Kết thúc',
                                'acknowledged_at' => 'Thời gian xác nhận', 'cancelled_at' => 'Thời gian hủy',
                                'code' => 'Mã', 'color' => 'Màu', 'floor' => 'Tầng', 'description' => 'Mô tả',
                                'files' => 'Tệp đính kèm', 'file_count' => 'Số tệp', 'category_ids' => 'Danh mục chuyên môn',
                            ];
                        @endphp
                        <details>
                            <summary>Chi tiết thay đổi</summary>
                            @if($changeFields)
                                <div style="margin-top:8px;min-width:280px">
                                    @foreach($changeFields as $field)
                                        @php
                                            $oldValue = $oldValues[$field] ?? null;
                                            $newValue = $newValues[$field] ?? null;
                                            $formatValue = static function ($field, $value) {
                                                if (is_array($value)) {
                                                    return implode(', ', array_map(fn ($item) => is_numeric($item) ? '#'.$item : (string) $item, $value));
                                                }
                                                if (is_bool($value)) return $value ? 'Có' : 'Không';
                                                if ($value === null || $value === '') return '—';
                                                if (str_ends_with($field, '_id') && is_numeric($value)) return '#'.$value;
                                                return match ($field) {
                                                    'role' => ['admin' => 'Quản trị viên', 'staff' => 'Nhân viên', 'student' => 'Sinh viên', 'teacher' => 'Giảng viên'][$value] ?? (string) $value,
                                                    'status' => ['new' => 'Chờ tiếp nhận', 'assigned' => 'Đã phân công', 'in_progress' => 'Đang xử lý', 'resolved' => 'Chờ xác nhận', 'closed' => 'Đã đóng', 'reopened' => 'Mở lại', 'rejected' => 'Bị từ chối', 'scheduled' => 'Đã lên lịch', 'acknowledged' => 'Đã xác nhận', 'cancelled' => 'Đã hủy'][$value] ?? (string) $value,
                                                    'rejection_reason' => ['spam' => 'Spam/quảng cáo', 'false_report' => 'Thông tin không có thật', 'duplicate' => 'Báo cáo trùng lặp', 'other' => 'Lý do khác'][$value] ?? (string) $value,
                                                    'is_deleted' => (bool) $value ? 'Đã khóa' : 'Đang hoạt động',
                                                    default => (string) $value,
                                                };
                                            };
                                        @endphp
                                        <div style="display:grid;grid-template-columns:minmax(100px,1fr) minmax(90px,1fr) 20px minmax(90px,1fr);gap:8px;padding:5px 0;border-top:1px solid #edf1f5">
                                            <strong>{{ $fieldLabels[$field] ?? str($field)->replace('_', ' ')->title() }}</strong>
                                            <span>{{ array_key_exists($field, $oldValues) ? $formatValue($field, $oldValue) : '—' }}</span>
                                            <span aria-hidden="true">→</span>
                                            <span>{{ array_key_exists($field, $newValues) ? $formatValue($field, $newValue) : '—' }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <pre style="white-space:pre-wrap">{{ json_encode($log->properties, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre>
                            @endif
                        </details>
                    @endif
                </td>
                <td>{{ $log->ip_address }}</td>
            </tr>
        @empty
            <tr><td class="activity-log-empty" colspan="5">{{ array_filter($activityFilters) ? 'Không có thao tác phù hợp với bộ lọc.' : 'Chưa có thao tác được ghi lại.' }}</td></tr>
        @endforelse
        </tbody>
    </table>
    @if($activityLogs->hasPages() || $activityLogs->isNotEmpty())
    <div class="activity-log-pagination">
        <span>{{ $activityLogs->isNotEmpty() ? 'Hiển thị '.$activityLogs->firstItem().'–'.$activityLogs->lastItem().' / ' : '' }}{{ $activityLogs->total() }} bản ghi</span>
        @if($activityLogs->hasPages())
            <nav class="activity-log-pagination-links" aria-label="Phân trang nhật ký">
                @if($activityLogs->onFirstPage())
                    <span aria-disabled="true" aria-label="Trang trước">&lsaquo;</span>
                @else
                    <a href="{{ $activityLogs->previousPageUrl() }}" rel="prev" aria-label="Trang trước">&lsaquo;</a>
                @endif
                @include('shared.pagination-pages', ['paginator' => $activityLogs])
                @if($activityLogs->hasMorePages())
                    <a href="{{ $activityLogs->nextPageUrl() }}" rel="next" aria-label="Trang sau">&rsaquo;</a>
                @else
                    <span aria-disabled="true" aria-label="Trang sau">&rsaquo;</span>
                @endif
            </nav>
        @endif
    </div>
@endif
</section>
@endsection
