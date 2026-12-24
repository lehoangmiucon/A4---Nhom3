<?php

namespace App\Services\Knowledge;

use App\Models\Campus;
use App\Models\Category;
use App\Models\Equipment;
use App\Models\KnowledgeAttempt;
use App\Models\KnowledgeGuide;
use App\Models\Room;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class KnowledgeCatalog
{
    public function device(int $id, bool $lock = false): Equipment
    {
        return Equipment::with('room.building')->where('status', 'active')->whereNotNull('category_id')
            ->whereHas('room.building.campus', fn ($q) => $q->where('is_active', true))
            ->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
    }

    public function eligible(Equipment $device): Builder
    {
        return KnowledgeGuide::available()->where('campus_id', $device->room->building->campus_id)
            ->where('category_id', $device->category_id)
            ->where(fn ($q) => $q->where('equipment_id', $device->id)->orWhere('compatible', true));
    }

    private function normalize(string $text): string
    {
        $text = str_replace(['wi-fi', 'wi fi', 'khong co tin hieu'], ['wifi', 'wifi', 'mat tin hieu'], Str::lower(Str::ascii($text)));

        return Str::squish(preg_replace('/[^a-z0-9]+/', ' ', $text));
    }

    public function search(Equipment $device, string $query, bool $strict = true): Collection
    {
        $hits = GuideLinks::hits($device->room_id, $device->id)->pluck('hits', 'current_id');
        $records = $this->eligible($device)->select(['id', 'equipment_id', 'title', 'conditions', 'steps', 'compatible', 'verification', 'published_at', 'version'])
            ->latest('published_at')->get();
        foreach ($records as $row) {
            $row->target = $device;
            $row->local_count = (int) ($row->equipment_id === $device->id) + $hits->get($row->id, 0);
        }

        return $this->rank($records, $query, $strict);
    }

    /** The same repair can appear under several guide IDs or versions. */
    private function recentlyTried(Equipment $device): Collection
    {
        $tried = KnowledgeAttempt::where('user_id', auth()->id())->where('equipment_id', $device->id)
            ->whereIn('result', ['failed', 'skip'])->where('updated_at', '>', now()->subHours(2))->select('guide_id');

        return KnowledgeGuide::whereIn('id', $tried)->get(['conditions', 'steps', 'verification'])
            ->map(GuideMatches::method(...));
    }

    public function recommendations(Equipment $device, string $query, bool $strict = true): Collection
    {
        $methods = $this->recentlyTried($device);

        return $this->search($device, $query, $strict)
            ->reject(fn ($guide) => $methods->containsStrict(GuideMatches::method($guide)))->values();
    }

    public function stillRecommended(Equipment $device, int $guideId): bool
    {
        $guide = $this->eligible($device)->find($guideId, ['conditions', 'steps', 'verification']);

        return $guide && ! $this->recentlyTried($device)->containsStrict(GuideMatches::method($guide));
    }

    /** Aggregate evidence once per room, even for computer labs with many identical devices. */
    private function roomMatches(Room $room, Collection $devices, string $query): Collection
    {
        $targets = $devices->keyBy('id');
        $counts = [];
        foreach (GuideLinks::hits($room->id) as $row) {
            $counts[$row->current_id][$row->equipment_id] = $row->hits;
        }
        $guides = KnowledgeGuide::available()->where('campus_id', $room->building->campus_id)
            ->where(fn ($q) => $q->where('room_id', $room->id)->orWhereIn('id', array_keys($counts)))
            ->latest('published_at')->get(['id', 'room_id', 'category_id', 'equipment_id', 'compatible', 'title', 'conditions', 'steps', 'verification']);
        $records = collect();
        foreach ($guides as $guide) {
            $hits = $counts[$guide->id] ?? [];
            if ($guide->room_id == $room->id) {
                $hits[$guide->equipment_id] = ($hits[$guide->equipment_id] ?? 0) + 1;
            }
            foreach ($hits as $id => $total) {
                $target = $targets->get($id);
                if (! $target || $target->category_id != $guide->category_id || ($guide->equipment_id != $id && ! $guide->compatible)) {
                    continue;
                }
                $row = clone $guide;
                $row->target = $target;
                $row->local_count = $total;
                $records->push($row);
            }
        }

        return $this->rank($records, $query, true);
    }

    private function rank(Collection $records, string $query, bool $strict): Collection
    {
        if (GuideSource::unsafe($query)) {
            return collect();
        }
        $needle = $this->normalize($query);
        $terms = collect(explode(' ', $needle))->filter()->unique()->take(18);

        // Look up aliases once per result set. Only reviewed titles, never original ticket text.
        $aliases = $needle === '' ? collect() : KnowledgeGuide::whereIn('merged_into', $records->pluck('id')->unique())
            ->whereIn('status', ['merged', 'withdrawn'])->whereNotNull('reviewer_id')
            ->get(['merged_into', 'title'])->groupBy('merged_into');

        return $records->groupBy(fn ($row) => json_encode([$row->target->id, GuideMatches::method($row)], JSON_THROW_ON_ERROR))
            ->map(function ($group) use ($needle, $terms, $strict, $aliases) {
                // Prefer the exact device over a compatible article with the same instructions.
                $item = $group->firstWhere('compatible', false) ?? $group->first();
                $item->local_count = $group->sum('local_count');
                $best = -1;
                foreach ($group as $record) {
                    $titles = $aliases->get($record->id, collect())->pluck('title')->prepend($record->title);
                    foreach ($titles as $label) {
                        $title = $this->normalize($label);
                        $matches = $terms->intersect(explode(' ', $title.' '.$this->normalize($record->conditions)))->count();
                        $phrase = str_contains($title, $needle);
                        if ($strict && $needle !== '' && !$phrase && $matches < max(1, ceil($terms->count() * .55))) {
                            continue;
                        }
                        $score = ($phrase ? 100 : 0) + $matches;
                        if ($score > $best) {
                            $best = $score;
                            $item->matched_title = $label;
                        }
                    }
                }
                if ($best < 0) {
                    return null;
                }
                $item->rank = ($item->local_count ? 1000 : 0) + $best;

                return $item;
            })->filter()->sortByDesc('rank')->values();
    }

    public function page(Request $request, string $section): array
    {
        $request->validate([
            'room_id' => 'nullable|integer|min:1', 'campus_id' => 'nullable|integer|min:1',
            'equipment_id' => 'nullable|integer|min:1', 'q' => 'nullable|string|max:160',
            'guide' => 'nullable|integer|min:1', 'attempt' => 'nullable|integer|min:1',
            'review' => 'nullable|integer|min:1', 'ticket' => 'nullable|integer|min:1',
            'state' => 'nullable|in:needs_details,in_review,draft,published,withdrawn,merged',
        ]);
        $actor = $request->user();
        $q = trim((string) $request->input('q'));
        $ticket = null;
        if ($section === 'staff' && $request->filled('ticket')) {
            abort_unless($actor->canAccessPermission('work.ticket.view'), 403);
            $ticket = Ticket::where('assigned_to_id', $actor->id)->findOrFail($request->integer('ticket'));
        }
        $sites = Campus::where('is_active', true)
            ->when(in_array($actor->role, ['staff', 'admin']), fn ($b) => $b->whereIn('id', $actor->accessibleCampusIds()))
            ->orderBy('name')->get();
        $roomId = $request->integer('room_id') ?: $ticket?->room_id;
        $room = $roomId ? Room::with('building.campus')->whereHas('building.campus', fn ($b) => $b->where('is_active', true))->findOrFail($roomId) : null;
        $site = $request->integer('campus_id') ?: ($room?->building->campus_id ?? ($sites->count() === 1 ? $sites->first()->id : null));
        abort_if(($site && ! $sites->contains('id', $site)) || ($room && $room->building->campus_id != $site), 404);
        $rooms = $site ? Room::with('building')->whereHas('building', fn ($b) => $b->where('campus_id', $site))->orderBy('code')->get() : collect();
        $devices = $room ? $room->equipment()->where('status', 'active')->whereNotNull('category_id')->orderBy('name')->get() : collect();
        $base = compact('sites', 'site', 'room', 'rooms', 'devices', 'q', 'ticket');
        if ($section === 'admin') {
            $state = $request->input('state') ?: 'in_review';
            $all = KnowledgeGuide::whereIn('campus_id', $sites->modelKeys())->where('status', '!=', 'pending_ticket')
                ->when($site, fn ($b) => $b->where('campus_id', $site))
                ->when($room, fn ($b) => $b->where('room_id', $room->id));
            // A saved title may no longer match the list filter retained in the return URL.
            $review = $request->filled('review') ? (clone $all)->with(['device', 'room.building.campus', 'category'])->findOrFail($request->integer('review')) : null;
            $all->when($q !== '', fn ($b) => $b->where('title', 'like', '%'.$q.'%'));
            $counts = (clone $all)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            if (! $request->filled('state') && ! $counts->get('in_review') && $counts->get('needs_details')) {
                $state = 'needs_details';
            }
            $suggestions = collect();
            $input = [];
            if ($review && in_array($review->status, ['draft', 'in_review'], true)) {
                $matches = app(GuideMatches::class);
                if ((int) $request->old('kb_review_id') === $review->id) {
                    $input = array_filter($request->old(), fn ($value) => is_scalar($value) || is_null($value));
                }
                $input += $review->only(['title', 'conditions', 'verification', 'compatible']) + ['steps' => implode("\n", $review->steps)];
                $preview = $matches->preview($review, $input);
                $suggestions = $matches->suggestions($preview, $matches->recommendations($request, $preview));
            }
            $history = $review?->status === 'published' ? $review->duplicates()
                ->whereIn('status', ['merged', 'withdrawn'])->latest('id')
                ->paginate(8, ['id', 'status', 'source', 'source_id', 'title', 'version'], 'history')->withQueryString() : null;
            $reviewDevices = $review?->status === 'needs_details' && $review->room
                ? $review->room->equipment()->where('status', 'active')->where('category_id', $review->category_id)->orderBy('name')->get()
                : collect();
            $guides = $all->where('status', $state)->with(['device', 'room'])->latest('updated_at')->paginate(12)->withQueryString();
            if ($state === 'published') {
                GuideLinks::addReportCounts($guides->getCollection());
            }
            $categories = Category::orderBy('name')->get();

            return $base + compact('state', 'counts', 'review', 'guides', 'categories', 'reviewDevices', 'suggestions', 'input', 'history');
        }

        $deviceId = $request->integer('equipment_id') ?: ($roomId == $ticket?->room_id ? $ticket?->equipment_id : null);
        $device = $devices->firstWhere('id', $deviceId);
        abort_if($request->filled('equipment_id') && ! $device, 404);
        if ($devices->count() === 1) {
            $device = $devices->first();
        }
        $danger = GuideSource::unsafe($q);
        $attempt = $guide = null;
        $matches = collect();
        if ($room && ! $danger) {
            $attempts = KnowledgeAttempt::where('user_id', $actor->id)->where('room_id', $room->id)->where('result', 'ongoing');
            if ($request->filled('attempt')) {
                $attempt = $attempts->where('equipment_id', $device?->id)->findOrFail($request->integer('attempt'));
                $guide = $this->eligible($device)->find($attempt->guide_id);
            } elseif ($request->filled('guide') && $device) {
                $guide = $this->eligible($device)->find($request->integer('guide'));
                $attempt = $attempts->where('equipment_id', $device->id)->where('guide_id', $request->integer('guide'))->latest('id')->first();
            } else {
                if ($device) {
                    $device->setRelation('room', $room);
                    $matches = $this->search($device, $q);
                } else {
                    $matches = $this->roomMatches($room, $devices, $q);
                }
            }
        }
        $unavailable = $device && ! $guide && ($request->filled('guide') || $request->filled('attempt'));
        $handoff = null;
        $handoffId = $request->integer('handoff') ?: ($request->hasSession() ? $request->session()->get('handoff') : null);
        if ($handoffId && $device && ! $guide && ! $unavailable && $q === '') {
            // Reloading a handoff must not reopen a completed attempt or reuse it after a later success.
            $latest = KnowledgeAttempt::where('user_id', $actor->id)->where('room_id', $room->id)
                ->where('equipment_id', $device->id)->whereIn('result', ['failed', 'skip', 'success'])
                ->latest('updated_at')->latest('id')->first();
            if ($latest && $latest->id == $handoffId && $latest->result !== 'success') {
                $handoff = $latest;
            }
        }
        $personalCases = collect();
        $staffView = $section === 'staff' && $actor->role === 'staff' && $actor->canAccessPermission('work.ticket.view');
        if (! $guide && ! $unavailable && ! $danger) {
            $waiting = ['needs_details', 'in_review', 'draft'];
            $terms = collect(explode(' ', $this->normalize($q)))->filter()->unique();
            $personalCases = Ticket::where($staffView ? 'assigned_to_id' : 'reporter_id', $actor->id)
                ->where('status', 'closed')
                ->whereIn('campus_id', $sites->modelKeys())
                ->when($site, fn ($b) => $b->where('campus_id', $site))
                ->when($room, fn ($b) => $b->where('room_id', $room->id))
                ->when($ticket, fn ($b) => $b->whereKey($ticket->id))
                ->whereHas('knowledgeSources', fn ($b) => $b->whereIn('status', $waiting))
                ->with(['room:id,code', 'knowledgeSources' => fn ($b) => $b->orderByDesc('version')
                    ->select(['id', 'source_id', 'version', 'status', 'equipment_id', 'steps', 'verification'])])
                ->latest('closed_at')->get(['id', 'room_id', 'title', 'ticket_number'])
                ->filter(function ($case) use ($device, $request, $terms, $waiting) {
                    $source = $case->knowledgeSources->first();
                    $text = $this->normalize($case->title.' '.$case->ticket_number.' '.$case->room?->code);

                    return $source && in_array($source->status, $waiting, true)
                        && (! $request->filled('equipment_id') || $source->equipment_id == $device?->id)
                        && $terms->every(fn ($term) => str_contains($text, $term));
                });
        }

        return $base + compact('device', 'matches', 'danger', 'guide', 'attempt', 'handoff', 'unavailable', 'personalCases', 'staffView');
    }

    public function draft(Request $request): ?array
    {
        if ($request->filled('knowledge_attempt')) {
            $attempt = KnowledgeAttempt::where('user_id', $request->user()->id)
                ->whereIn('result', ['ongoing', 'failed', 'skip'])->findOrFail($request->integer('knowledge_attempt'));
            $device = $this->device($attempt->equipment_id);
            abort_unless($device->room_id == $attempt->room_id, 404);
            $title = $attempt->snapshot['title'];
            $tried = $attempt->triedSteps();
        } elseif ($request->filled('knowledge_device')) {
            $device = $this->device($request->integer('knowledge_device'));
            $title = mb_substr($request->string('symptom')->toString(), 0, 160);
            $tried = [];
        } else {
            return null;
        }
        $description = $device->name.' (#'.$device->id.')'.($title ? ' · '.$title : '');
        if ($tried) {
            $description .= "\nĐã thử nhưng chưa khắc phục được\n- ".implode("\n- ", $tried);
        }

        return compact('device', 'title', 'description');
    }
}
