<?php

namespace App\Services\Knowledge;

use App\Models\Category;
use App\Models\Conversation;
use App\Models\KnowledgeGuide;
use App\Models\Room;
use App\Services\AssistantLocation;
use App\Services\IncidentCategory;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class KnowledgeChat
{
    public function __construct(private KnowledgeCatalog $catalog) {}

    public function context(array $context, string $body): array
    {
        $roomId = $context['location']['room_id'] ?? null;
        if (! $roomId || ! empty($context['lookup']) || GuideSource::unsafe($body)) {
            return [];
        }
        $room = Room::with('building')->whereHas('building.campus', fn ($q) => $q->where('is_active', true))->find($roomId);
        if (! $room) {
            return [];
        }
        $devices = $room->equipment()->whereNotNull('category_id')->where('status', 'active')->orderBy('name')->get();
        if ($devices->isEmpty()) {
            $categories = Category::orderBy('name')->get(['id', 'name'])->map->only(['id', 'name'])->all();

            return $categories ? ['room_id' => $room->id, 'devices' => [], 'categories' => $categories] : [];
        }
        $options = ['room_id' => $room->id, 'devices' => $devices->map->only(['id', 'name'])->all()];
        if (mb_strlen($body) < 5) {
            return $options;
        }
        $selected = $devices;
        if ($devices->count() > 1) {
            $text = Str::ascii(Str::lower($body), 'vi');
            $categories = Category::whereKey($devices->pluck('category_id')->unique()->all())->pluck('name', 'id')->all();
            $selected = $devices->filter(function ($device) use ($text, $categories) {
                $name = Str::ascii(Str::lower(Str::squish($device->name)), 'vi');
                $type = Str::ascii(Str::lower(Str::squish($categories[$device->category_id] ?? '')), 'vi');
                // A generic label such as "Máy in" does not identify a particular unit.
                return $name !== '' && $name !== $type && preg_match('/(?<!\w)'.preg_quote($name, '/').'(?!\w)/', $text);
            });
            if ($selected->isEmpty()) {
                $category = IncidentCategory::resolve(['title' => $body], $categories);
                $selected = $devices->where('category_id', $category);
            }
        }
        // Resolve a physical device before looking up guides. A single published guide cannot disambiguate two machines.
        if ($selected->count() !== 1) {
            return $options;
        }
        $device = $selected->first();
        $device->setRelation('room', $room);
        $guide = $this->catalog->search($device, mb_substr($body, 0, 160))->first();
        if (! $guide) {
            return $options;
        }

        return $options + [
            'guide_id' => $guide->id, 'equipment_id' => $device->id,
            'reference' => ['title' => $guide->title, 'conditions' => $guide->conditions, 'device' => $device->name,
                'scope' => $guide->local_count ? 'Đã khắc phục tại phòng' : 'Thiết bị tương tự'],
        ];
    }

    public function metadata(array $context, string $reply): array
    {
        if (! $context || GuideSource::unsafe($reply)) {
            return [];
        }
        unset($context['reference']);
        if (isset($context['guide_id']) && ! KnowledgeGuide::available()->whereKey($context['guide_id'])->exists()) {
            unset($context['guide_id'], $context['equipment_id']);
        }
        $lines = GuideSource::lines($reply);
        $context['lines'] = array_keys(array_filter($lines, fn ($s) => mb_strlen($s) >= 6 && mb_strlen($s) <= 300
            && ! str_contains($s, '?') && GuideSource::clean($s) === $s));

        return ['knowledge' => $context];
    }

    /** Called only on explicit confirmation, under the active conversation lock. */
    public function resolved(Conversation $chat, array $data): void
    {
        $message = $chat->messages()->latest('id')->first();
        $meta = $message?->metadata['knowledge'] ?? [];
        $roomId = AssistantLocation::place($chat)['location']['room_id'] ?? null;
        $line = (int) $data['knowledge_line'];
        $id = (int) ($data['knowledge_device'] ?? 0);
        $categoryId = (int) ($data['knowledge_category'] ?? 0);
        if (! $message || $message->sender_type !== 'assistant' || $message->id != $data['knowledge_message']
            || ! $roomId || ($meta['room_id'] ?? null) != $roomId
            || ! in_array($line, $meta['lines'] ?? [], true)
            || ($id ? ! in_array($id, array_column($meta['devices'] ?? [], 'id'), true)
                : ! in_array($categoryId, array_column($meta['categories'] ?? [], 'id'), true))) {
            throw ValidationException::withMessages(['knowledge_message' => 'Câu trả lời hoặc thiết bị đã thay đổi. Hãy kiểm tra lại.']);
        }
        $step = GuideSource::lines($message->body)[$line];
        if (! $id) {
            $room = Room::with('building')->whereHas('building.campus', fn ($q) => $q->where('is_active', true))->findOrFail($roomId);
            $category = Category::findOrFail($categoryId);
            GuideSource::chat($chat, $room, $categoryId, null, $category->name.' · Cần xác minh triệu chứng', $step);

            return;
        }
        $device = $this->catalog->device($id, true);
        abort_unless($device->room_id == $roomId, 409);
        $guide = isset($meta['guide_id']) && $meta['equipment_id'] == $id
            ? $this->catalog->eligible($device)->lockForUpdate()->find($meta['guide_id']) : null;
        GuideSource::chat($chat, $device->room, $device->category_id, $device->id,
            $guide?->title ?? $device->name.' · Cần xác minh triệu chứng', $step);
    }
}
