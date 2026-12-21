<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Support\ActivityLogListing;
use App\Support\VietnamTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = ActivityLogListing::validator($request)->validate();
        $perPage = min(max($request->integer('per_page', 25), 1), 100);
        $actionSearch = mb_substr($request->string('action')->toString(), 0, 80);
        $logs = ActivityLogListing::paginate($filters, $perPage, $actionSearch)->withQueryString();
        $logs->through(fn (ActivityLog $log) => $log->toArray() + [
            'local_time' => $log->created_at?->setTimezone(VietnamTime::ZONE)->format('d/m/Y H:i:s'),
            'action_label' => $log->actionLabel(),
        ]);

        $result = $logs->toArray();
        if ($request->boolean('include_filters')) {
            $result['filter_options'] = ActivityLogListing::options();
        }

        return response()->json($result);
    }
}
