<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeAttempt;
use App\Services\Knowledge\KnowledgeCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiKnowledgeController extends Controller
{
    public function index(Request $request, KnowledgeCatalog $catalog): JsonResponse
    {
        $page = $catalog->page($request, $request->user()->role === 'staff' ? 'staff' : 'customer');
        abort_if($page['unavailable'], 404, 'Hướng dẫn không còn khả dụng.');
        $guide = $page['guide'];
        $matches = $page['matches']->map(fn ($row) => $row->only(['id', 'title', 'conditions', 'verification', 'version', 'local_count']) + [
            'equipment_id' => $row->target->id, 'equipment_name' => $row->target->name,
        ])->values();

        return response()->json(['data' => [
            'campuses' => $page['sites']->map->only(['id', 'name'])->values(),
            'campus_id' => $page['site'],
            'rooms' => $page['rooms']->map(fn ($room) => $room->only(['id', 'code', 'name']) + ['building_name' => $room->building->name])->values(),
            'room_id' => $page['room']?->id,
            'devices' => $page['devices']->map->only(['id', 'name', 'category_id'])->values(),
            'equipment_id' => $page['device']?->id,
            'danger' => $page['danger'], 'guides' => $matches,
            'guide' => $guide?->only(['id', 'title', 'conditions', 'verification', 'version', 'steps']),
            'attempt' => $page['attempt']?->only(['id', 'guide_id', 'equipment_id', 'tried', 'result', 'snapshot']),
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function draft(Request $request, KnowledgeCatalog $catalog): JsonResponse
    {
        $request->validate([
            'knowledge_attempt' => 'required_without:knowledge_device|integer|min:1',
            'knowledge_device' => 'required_without:knowledge_attempt|integer|min:1',
            'symptom' => 'nullable|string|max:160',
        ]);
        if ($request->filled('knowledge_attempt')) {
            $attempt = KnowledgeAttempt::where('user_id', $request->user()->id)->findOrFail($request->integer('knowledge_attempt'));
            abort_unless(in_array($attempt->result, ['failed', 'skip']), 409, 'Hãy ghi nhận kết quả trước khi tạo phiếu.');
        }
        $draft = $catalog->draft($request);
        $device = $draft['device'];
        $campus = $device->room->building->campus_id;
        if (in_array($request->user()->role, ['admin', 'staff'])) {
            abort_unless($request->user()->accessibleCampusIds()->contains($campus), 404);
        }

        return response()->json(['data' => [
            'room_id' => $device->room_id, 'equipment_id' => $device->id,
            'category_id' => $device->category_id, 'title' => $draft['title'], 'description' => $draft['description'],
        ]])->header('Cache-Control', 'private, no-store');
    }
}
