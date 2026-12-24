<?php

namespace App\Services\Knowledge;

use App\Models\KnowledgeGuide;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class GuideLinks
{
    /** A merged revision may have brought earlier titles and reports to the same target. */
    public static function detachHistory(KnowledgeGuide $guide): void
    {
        if ($guide->status === 'merged' && $guide->merged_into) {
            KnowledgeGuide::where('source', $guide->source)->where('source_id', $guide->source_id)
                ->where('status', 'withdrawn')->where('merged_into', $guide->merged_into)
                ->update(['merged_into' => null]);
        }
    }

    /**
     * Keep completed attempts on their actual revision. A withdrawn revision may
     * point to the equivalent active version for counting evidence only.
     */
    public static function retire(KnowledgeGuide $old, string $reason, ?KnowledgeGuide $replacement = null): void
    {
        self::detachHistory($old);
        $same = $replacement && GuideMatches::method($old) === GuideMatches::method($replacement);
        $links = KnowledgeGuide::where('merged_into', $old->id)->whereIn('status', ['merged', 'withdrawn']);
        if ($same) {
            (clone $links)->when(! $replacement->compatible, fn ($q) => $q->where('equipment_id', $replacement->equipment_id))
                ->update(['merged_into' => $replacement->id]);
        }
        // Any remaining links are incompatible. Do not re-activate withdrawn versions.
        (clone $links)->where('status', 'merged')->update([
            'status' => 'in_review', 'merged_into' => null, 'reviewer_id' => null,
            'reason' => 'Cần đối chiếu lại vì hướng dẫn #'.$old->id.' đã thay đổi hoặc ngừng sử dụng.',
        ]);
        $links->where('status', 'withdrawn')->update(['merged_into' => null]);
        $old->update(['status' => 'withdrawn', 'fingerprint' => null, 'reason' => $reason,
            'merged_into' => $same ? $replacement->id : null]);
    }

    /** Admin statistics count only user reports, not the source cases themselves. */
    public static function addReportCounts(Collection $guides): void
    {
        if ($guides->isEmpty()) {
            return;
        }
        $ids = $guides->pluck('id');
        $reports = DB::table('knowledge_attempts as a')->join('knowledge_guides as v', 'v.id', '=', 'a.guide_id')
            ->where(fn ($q) => $q->whereIn('v.id', $ids)->orWhereIn('v.merged_into', $ids))
            ->whereIn('a.result', ['success', 'failed'])
            ->selectRaw("COALESCE(v.merged_into, v.id) as current_id,
                SUM(CASE WHEN a.result = 'success' THEN 1 ELSE 0 END) as successes,
                SUM(CASE WHEN a.result = 'failed' THEN 1 ELSE 0 END) as failures")
            ->groupByRaw('COALESCE(v.merged_into, v.id)')->get()->keyBy('current_id');
        foreach ($guides as $guide) {
            $guide->successes = (int) ($reports->get($guide->id)->successes ?? 0);
            $guide->failures = (int) ($reports->get($guide->id)->failures ?? 0);
        }
    }

    public static function hits(int $room, ?int $device = null): Collection
    {
        $cases = KnowledgeGuide::where('room_id', $room)->where('status', 'merged')
            ->when($device, fn ($q) => $q->where('equipment_id', $device))
            ->selectRaw('merged_into as current_id, equipment_id, COUNT(*) as hits')->groupBy('merged_into', 'equipment_id');
        $attempts = DB::table('knowledge_attempts as a')->join('knowledge_guides as v', 'v.id', '=', 'a.guide_id')
            ->where('a.room_id', $room)->where('a.result', 'success')
            ->when($device, fn ($q) => $q->where('a.equipment_id', $device))
            ->selectRaw('COALESCE(v.merged_into, v.id) as current_id, a.equipment_id, COUNT(*) as hits')
            ->groupByRaw('COALESCE(v.merged_into, v.id), a.equipment_id');

        return DB::query()->fromSub($attempts->unionAll($cases->toBase()), 'evidence')
            ->selectRaw('current_id, equipment_id, SUM(hits) as hits')->groupBy('current_id', 'equipment_id')->get();
    }
}
