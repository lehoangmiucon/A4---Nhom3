<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class ActivityLogService
{
    /** Only business fields are stored. Credentials and session data are never copied to the audit log. */
    private const FIELDS = [
        'users' => ['name', 'email', 'phone', 'avatar_path', 'role', 'is_deleted', 'email_verified_at'],
        'categories' => ['name', 'color'],
        'buildings' => ['code', 'name', 'description'],
        'rooms' => ['building_id', 'code', 'name', 'floor', 'qr_code'],
        'equipment' => ['room_id', 'category_id', 'name', 'status'],
        'tickets' => [
            'ticket_number', 'reporter_id',
            'room_id', 'room_label', 'building_label', 'equipment_id', 'equipment_label',
            'category_id', 'assigned_to_id', 'title', 'priority', 'status', 'resolved_at', 'closed_at',
            'rejection_reason', 'rejection_note',
        ],
        'ticket_schedules' => [
            'ticket_id', 'staff_id', 'created_by_id', 'starts_at', 'ends_at', 'note',
            'status', 'acknowledged_at', 'cancelled_at', 'cancellation_note',
        ],
        'ticket_ai_reviews' => ['ticket_id', 'outcome', 'confidence', 'reason', 'assigned_staff_id', 'reviewed_at'],
    ];

    public function created(Model $model): void
    {
        $this->write($model, 'created', null, $this->visible($model, $model->getAttributes()));
    }

    public function updated(Model $model): void
    {
        $changes = $model->getChanges();
        $fields = self::FIELDS[$model->getTable()] ?? [];
        $old = $this->visible($model, array_intersect_key($model->getPrevious(), $changes));
        $new = $this->visible($model, $changes);

        if (array_key_exists('password', $changes)) {
            $new['password_changed'] = true;
        }

        foreach ($changes as $field => $_value) {
            if (in_array($field, $fields, true)) continue;
            if (in_array($field, ['created_at', 'updated_at', 'password', 'remember_token'], true)) continue;
            $new[$field.'_changed'] = true;
        }

        if ($new !== []) {
            $this->write($model, 'updated', $old ?: null, $new);
        }
    }

    public function deleted(Model $model): void
    {
        $this->write($model, 'deleted', $this->visible($model, $model->getAttributes()), null);
    }

    private function visible(Model $model, array $values): array
    {
        return array_intersect_key($values, array_flip(self::FIELDS[$model->getTable()] ?? []));
    }

    private function write(Model $model, string $action, ?array $old, ?array $new): void
    {
        if (! auth()->check() || ! Schema::hasTable('activity_logs')) return;

        $request = request();
        $table = $model->getTable();
        $prefix = match ($table) {
            'users' => 'user',
            'categories' => 'category',
            'tickets' => 'ticket',
            'buildings' => 'building',
            'rooms' => 'room',
            'equipment' => 'equipment',
            'ticket_schedules' => 'schedule',
            'ticket_ai_reviews' => 'ticket_ai_review',
            default => rtrim($table, 's'),
        };
        $event = $action;
        if ($table === 'tickets' && $action === 'updated') {
            if ($model->status === 'rejected' && array_key_exists('status', $model->getChanges())) {
                $event = 'rejected';
            } elseif (array_key_exists('assigned_to_id', $model->getChanges())) {
                $event = 'assigned';
            } elseif (array_key_exists('status', $model->getChanges())) {
                $event = 'status_updated';
            }
        }
        if ($table === 'ticket_schedules' && $action === 'updated') {
            $event = match ($model->status) {
                'acknowledged' => 'acknowledged',
                'cancelled' => 'cancelled',
                default => 'updated',
            };
        }

        ActivityLog::create([
            'user_id' => auth()->id(),
            'action' => $prefix.'.'.$event,
            'subject_type' => $model::class,
            'subject_id' => $model->getKey(),
            'description' => $this->description($prefix, $event),
            'properties' => array_filter([
                'old_values' => $old,
                'new_values' => $new,
            ], fn ($value) => $value !== null),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }

    private function description(string $prefix, string $event): string
    {
        $subjects = [
            'user' => 'tài khoản', 'category' => 'danh mục sự cố', 'building' => 'tòa nhà',
            'room' => 'phòng học', 'equipment' => 'thiết bị', 'ticket' => 'phiếu sự cố',
            'schedule' => 'lịch xử lý', 'ticket_ai_review' => 'đánh giá AI',
        ];
        $verbs = [
            'rejected' => 'từ chối',
            'created' => 'thêm', 'updated' => 'sửa', 'deleted' => 'xóa',
            'assigned' => 'phân công', 'status_updated' => 'cập nhật trạng thái',
            'acknowledged' => 'xác nhận lịch', 'cancelled' => 'hủy lịch',
        ];

        return 'Đã '.($verbs[$event] ?? $event).' '.($subjects[$prefix] ?? $prefix).'.';
    }
}
