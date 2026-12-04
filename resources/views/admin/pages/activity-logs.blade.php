@extends('admin.layouts.app')
@section('title', 'Nhật ký thao tác · Helpdesk')
@push('styles')
<style>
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
<section class="panel" style="overflow:auto">
    <table class="data-table" style="width:100%;border-collapse:collapse">
        <thead><tr><th>Thời gian</th><th>Người thực hiện</th><th>Thao tác</th><th>Nội dung</th><th>Địa chỉ IP</th></tr></thead>
        <tbody>
        @forelse($activityLogs as $log)
            <tr>
                <td>{{ $log->created_at?->format('d/m/Y H:i:s') }}</td>
                <td>{{ $log->user?->name ?? 'Tài khoản đã xóa' }}<br><small>{{ $log->user?->email }}</small></td>
                <td>{{ $log->action }}</td>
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
        @empty<tr><td colspan="5">Chưa có thao tác được ghi lại.</td></tr>@endforelse
        </tbody>
    </table>
    @if($activityLogs->total() > 0)
    <div class="activity-log-pagination">
        <span>Hiển thị {{ $activityLogs->firstItem() }}–{{ $activityLogs->lastItem() }} / {{ $activityLogs->total() }} bản ghi</span>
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
