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
        $records = $this->eligible($device)->select(['id', 'equipment_id', 'title', 'conditions', 'verification', 'published_at', 'version'])
            ->withCount([
                'attempts as successes' => fn ($q) => $q->where('equipment_id', $device->id)->where('room_id', $device->room_id)->where('result', 'success'),
                'duplicates as repeats' => fn ($q) => $q->where('status', 'merged')->where('room_id', $device->room_id)->where('equipment_id', $device->id),
            ])->latest('published_at')->get();
        foreach ($records as $row) {
            $row->target = $device;
            $row->local_count = (int) ($row->equipment_id === $device->id) + $row->successes + $row->repeats;
        }

        return $this->rank($records, $query, $strict);
    }

    /** Aggregate evidence once per room, even for computer labs with many identical devices. */
    private function roomMatches(Room $room, Collection $devices, string $query): Collection
    {
        $targets = $devices->keyBy('id');
        $counts = [];
        $evidence = KnowledgeAttempt::where('room_id', $room->id)->where('result', 'success')
            ->selectRaw('guide_id, equipment_id, COUNT(*) as hits')->groupBy('guide_id', 'equipment_id')->get();
        foreach ($evidence as $row) {
            $counts[$row->guide_id][$row->equipment_id] = $row->hits;
        }
        $merged = KnowledgeGuide::where('room_id', $room->id)->where('status', 'merged')
            ->selectRaw('merged_into, equipment_id, COUNT(*) as hits')->groupBy('merged_into', 'equipment_id')->get();
        foreach ($merged as $row) {
            $counts[$row->merged_into][$row->equipment_id] = ($counts[$row->merged_into][$row->equipment_id] ?? 0) + $row->hits;
        }
        $guides = KnowledgeGuide::available()->where('campus_id', $room->building->campus_id)
            ->where(fn ($q) => $q->where('room_id', $room->id)->orWhereIn('id', array_keys($counts)))
            ->latest('published_at')->get(['id', 'room_id', 'category_id', 'equipment_id', 'compatible', 'title', 'conditions']);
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

        return $records->map(function ($item) use ($needle, $terms, $strict) {
            $title = $this->normalize($item->title);
            $words = explode(' ', $title.' '.$this->normalize($item->conditions));
            $matches = $terms->intersect($words)->count();
            if ($strict && $needle !== '' && ! str_contains($title, $needle) && $matches < max(1, ceil($terms->count() * .55))) {
                return null;
            }
            $item->rank = ($item->local_count ? 1000 : 0) + (str_contains($title, $needle) ? 100 : 0) + $matches;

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
                ->when($room, fn ($b) => $b->where('room_id', $room->id))
                ->when($q !== '', fn ($b) => $b->where('title', 'like', '%'.$q.'%'));
            $counts = (clone $all)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            if (! $request->filled('state') && ! $counts->get('in_review') && $counts->get('needs_details')) {
                $state = 'needs_details';
            }
            $review = $request->filled('review') ? (clone $all)->with(['device', 'room.building.campus', 'category'])->findOrFail($request->integer('review')) : null;
            $reviewDevices = $review?->status === 'needs_details' && $review->room
                ? $review->room->equipment()->where('status', 'active')->where('category_id', $review->category_id)->orderBy('name')->get()
                : collect();
            $guides = $all->where('status', $state)->with(['device', 'room'])->withCount([
                'attempts as successes' => fn ($b) => $b->where('result', 'success'),
                'attempts as failures' => fn ($b) => $b->where('result', 'failed'),
            ])->latest('updated_at')->paginate(12)->withQueryString();
            $categories = Category::orderBy('name')->get();

            return $base + compact('state', 'counts', 'review', 'guides', 'categories', 'reviewDevices');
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

        return $base + compact('device', 'matches', 'danger', 'guide', 'attempt', 'unavailable', 'personalCases', 'staffView');
    }

    public function draft(Request $request): ?array
    {
        if ($request->filled('knowledge_attempt')) {
            $attempt = KnowledgeAttempt::where('user_id', $request->user()->id)->findOrFail($request->integer('knowledge_attempt'));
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
