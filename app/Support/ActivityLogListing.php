<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as RequestValidator;

class ActivityLogListing
{
    public static function validator(Request $request): RequestValidator
    {
        return Validator::make($request->query(), [
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from_date'), ['after_or_equal:from_date'])],
            'user_id' => ['nullable', 'integer', 'min:1'],
            'action_code' => ['nullable', 'string', 'max:255'],
        ], [
            'from_date.date_format' => 'Ngày bắt đầu không hợp lệ.',
            'to_date.date_format' => 'Ngày kết thúc không hợp lệ.',
            'to_date.after_or_equal' => 'Ngày kết thúc phải từ ngày bắt đầu trở đi.',
            'user_id.*' => 'Người thực hiện không hợp lệ.',
            'action_code.*' => 'Loại thao tác không hợp lệ.',
        ]);
    }

    public static function paginate(array $filters, int $perPage, string $actionSearch = ''): LengthAwarePaginator
    {
        $query = ActivityLog::query()->with('user:id,name,email,role')->latest('id');

        if (isset($filters['from_date'])) {
            $start = Carbon::createFromFormat('!Y-m-d', $filters['from_date'], VietnamTime::ZONE);
            $query->where('created_at', '>=', $start->setTimezone(config('app.timezone')));
        }
        if (isset($filters['to_date'])) {
            $end = Carbon::createFromFormat('!Y-m-d', $filters['to_date'], VietnamTime::ZONE)->addDay();
            $query->where('created_at', '<', $end->setTimezone(config('app.timezone')));
        }
        if (isset($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }
        if (isset($filters['action_code'])) {
            $query->where('action', $filters['action_code']);
        }
        if ($actionSearch !== '') {
            $query->where('action', 'like', '%'.$actionSearch.'%');
        }

        return $query->paginate($perPage)->appends($filters);
    }

    public static function options(): array
    {
        return [
            'actors' => User::query()->whereIn('id', ActivityLog::query()->select('user_id'))
                ->orderBy('name')->orderBy('id')->get(['id', 'name', 'email', 'role']),
            'actions' => ActivityLog::query()->select('action')->distinct()->orderBy('action')->get()
                ->map(fn (ActivityLog $log) => ['code' => $log->action, 'label' => $log->actionLabel()])
                ->sortBy('label')->values(),
        ];
    }
}
