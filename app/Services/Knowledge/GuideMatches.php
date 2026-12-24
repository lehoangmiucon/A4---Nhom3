<?php

namespace App\Services\Knowledge;

use App\Models\KnowledgeGuide;
use App\Services\HelpdeskAiService;
use Illuminate\Database\Eloquent\Collection as ModelCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GuideMatches
{
    // Preserve accents, numbers, step boundaries and order. Only ignore sentence-ending periods.
    private static function sentence(string $value): string
    {
        return preg_replace('/(?<!\.)\.$/u', '', Str::lower(Str::squish($value)));
    }

    public static function method(KnowledgeGuide $guide): array
    {
        return [
            self::sentence((string) $guide->conditions),
            array_map(self::sentence(...), $guide->steps),
            self::sentence($guide->verification),
        ];
    }

    public static function fingerprint(KnowledgeGuide $guide): string
    {
        return hash('sha256', json_encode([
            (int) $guide->campus_id, (int) $guide->category_id,
            $guide->compatible ? 'shared' : (int) $guide->equipment_id, ...self::method($guide),
        ], JSON_THROW_ON_ERROR));
    }

    private function words(string $text): array
    {
        return array_unique(preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($text)), -1, PREG_SPLIT_NO_EMPTY));
    }

    private function overlap(array $a, array $b): float
    {
        return 2 * count(array_intersect($a, $b)) / max(1, count($a) + count($b));
    }

    /** The candidate must already be usable on the source device. Never widen its scope. */
    private function candidates(KnowledgeGuide $draft, bool $lock = false): Collection
    {
        $method = self::method($draft);
        $steps = $this->words(implode(' ', $draft->steps));
        $title = $this->words($draft->title);
        $query = KnowledgeGuide::available()
            ->where('campus_id', $draft->campus_id)->where('category_id', $draft->category_id)
            ->where(fn ($q) => $q->where('equipment_id', $draft->equipment_id)->orWhere('compatible', true))
            ->where(fn ($q) => $q->where('source', '!=', $draft->source)->orWhere('source_id', '!=', $draft->source_id))
            ->select(['id', 'source', 'source_id', 'equipment_id', 'room_id', 'compatible',
                'title', 'conditions', 'steps', 'verification', 'version', 'published_at'])
            ->orderByDesc('id');
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get()->map(function ($guide) use ($draft, $steps, $title, $method) {
            $same = self::method($guide) === $method;
            $stepScore = $this->overlap($steps, $this->words(implode(' ', $guide->steps)));
            $titleScore = $this->overlap($title, $this->words($guide->title));
            $exact = $same && (bool) $guide->compatible === (bool) $draft->compatible;

            return [
                'guide' => $guide, 'exact' => $exact, 'same' => $same,
                'similar' => $same || $stepScore >= .65 || ($stepScore >= .35 && $titleScore >= .6),
                'score' => $exact ? 3 : ($same ? 2 : .75 * $stepScore + .25 * $titleScore),
            ];
        })->sortByDesc(fn ($item) => $item['score'] + (int) $item['similar'])->values();
    }

    /** Preview user edits without writing to the source or marking anything reviewed. */
    public function preview(KnowledgeGuide $draft, array $input): KnowledgeGuide
    {
        $copy = clone $draft;
        foreach (['title', 'conditions', 'verification', 'steps'] as $field) {
            if (array_key_exists($field, $input) && (is_string($input[$field]) || is_null($input[$field]))) {
                $copy->$field = $field === 'steps' ? GuideSource::lines((string) $input[$field]) : (string) $input[$field];
            }
        }
        if (array_key_exists('compatible', $input)) {
            $copy->compatible = (bool) $input['compatible'];
        }

        return $copy;
    }

    private function signature(KnowledgeGuide $guide): string
    {
        return hash('sha256', json_encode([
            $guide->id, $guide->equipment_id, $guide->title, $guide->conditions ?? '', $guide->steps,
            $guide->verification, (bool) $guide->compatible,
        ], JSON_THROW_ON_ERROR));
    }

    public function remember(Request $request, KnowledgeGuide $preview, array $ids): void
    {
        $request->session()->put('kb_matches', [
            'actor' => $request->user()->id, 'input' => $this->signature($preview),
            'expires' => now()->addMinutes(15)->timestamp, 'ids' => $ids,
        ]);
    }

    public function recommendations(Request $request, KnowledgeGuide $guide): array
    {
        $data = $request->session()->get('kb_matches');

        return ($data['actor'] ?? null) === $request->user()->id && ($data['expires'] ?? 0) > now()->timestamp
            && ($data['input'] ?? '') === $this->signature($guide) ? $data['ids'] : [];
    }

    public function suggestions(KnowledgeGuide $draft, array $ids): Collection
    {
        $matches = $this->candidates($draft)->take(8)
            ->map(function ($item) use ($ids) {
                $item['ai'] = in_array($item['guide']->id, $ids, true);

                return $item;
            })->filter(fn ($item) => $item['similar'] || $item['ai'])
            ->sortByDesc(fn ($item) => ($item['exact'] ? 4 : 0) + ($item['ai'] ? 2 : 0) + $item['score'])
            ->take(5)->values();
        if ($matches->isNotEmpty()) {
            (new ModelCollection($matches->pluck('guide')))->load(['device:id,name', 'room:id,code']);
        }

        return $matches;
    }

    private function content(KnowledgeGuide $guide): array
    {
        $data = $guide->only(['title', 'conditions', 'steps', 'verification']);
        $text = trim(implode("\n", [$guide->title, $guide->conditions, ...$guide->steps, $guide->verification]));
        GuideSafety::check($text, 'compare');
        if (GuideSource::clean($text) !== $text || str_contains($text, '[đã ẩn]')) {
            throw ValidationException::withMessages(['compare' => 'Hãy kiểm tra dữ liệu riêng tư và thao tác rủi ro trước khi gửi cho Gemini.']);
        }

        return $data;
    }

    public function compare(KnowledgeGuide $draft): ?array
    {
        $content = $this->content($draft);
        $choices = $this->candidates($draft)->take(8)
            ->map(fn ($item) => ['id' => $item['guide']->id] + $this->content($item['guide']))->values();
        if ($choices->isEmpty()) {
            return null;
        }
        $answer = app(HelpdeskAiService::class)->compareKnowledge($content, $choices->all());
        $ids = $answer['matches'] ?? null;
        if (! is_array($ids) || ! array_is_list($ids) || count($ids) > $choices->count()
            || count(array_unique($ids, SORT_REGULAR)) !== count($ids)
            || ! collect($ids)->every(fn ($id) => is_int($id) && $choices->pluck('id')->containsStrict($id))) {
            throw ValidationException::withMessages(['compare' => 'Gemini chưa trả về kết quả hợp lệ. Bạn vẫn có thể đối chiếu thủ công.']);
        }

        return $ids;
    }

    public function target(Request $request, KnowledgeGuide $draft): ?KnowledgeGuide
    {
        $decision = $request->input('decision');
        $suggested = $this->recommendations($request, $draft);
        $options = $this->candidates($draft, true);
        $exact = $options->firstWhere('exact', true);
        if ($decision === 'check') {
            if ($exact) {
                throw ValidationException::withMessages(['decision' => 'Nội dung vừa nhập đã có trong kho. Hãy đối chiếu trước khi gộp.']);
            }
            $decision = null;
        }
        if ($decision !== null && $decision !== 'separate') {
            $match = $options->first(fn ($entry) => (string) $entry['guide']->id === (string) $decision);
            abort_unless($match && ($match['similar'] || in_array($match['guide']->id, $suggested, true)), 409, 'Bài đích không còn phù hợp. Hãy tải lại để đối chiếu.');
            if ($exact && ! $match['exact']) {
                throw ValidationException::withMessages(['decision' => 'Đã có bài trùng hoàn toàn. Hãy chọn bài đó.']);
            }

            return $match['guide'];
        }
        if ($exact) {
            if ($decision === 'separate') {
                throw ValidationException::withMessages(['decision' => 'Cách sửa đã có trong cùng phạm vi. Hãy gộp hoặc chỉnh lại nội dung.']);
            }

            return $exact['guide'];
        }
        if ($decision === null && ($options->contains('similar', true) || $options->contains(fn ($item) => in_array($item['guide']->id, $suggested, true)))) {
            throw ValidationException::withMessages(['decision' => 'Có hướng dẫn tương tự. Hãy chọn gộp hoặc xác nhận đây là cách sửa riêng.']);
        }

        return null;
    }
}
