<?php

namespace App\Services\Knowledge;

use App\Models\Category;
use App\Models\Conversation;
use App\Models\Equipment;
use App\Models\KnowledgeGuide;
use App\Models\Room;
use App\Services\IncidentCategory;
use App\Services\VoiceLocation;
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
        // A room may have a projector but no printer. Only absent types can
        // be submitted without identifying a specific registered machine.
        $types = Category::orderBy('name')->get(['id', 'name']);
        if ($types->isEmpty()) {
            return [];
        }
        $options = [
            'room_id' => $room->id,
            'devices' => $devices->map->only(['id', 'name'])->all(),
            'categories' => $types->whereNotIn('id', $devices->pluck('category_id'))->values()->toArray(),
        ];
        if ($devices->isEmpty() || mb_strlen($body) < 5) {
            return $options;
        }
        $text = Str::ascii(Str::lower(Str::squish($body)), 'vi');
        if (preg_match('/\b(khong phai|khong chac|chua ro co phai)\b/', $text)) {
            return $options;
        }
        $categories = $types->pluck('name', 'id')->all();
        $selected = $devices->filter(function ($device) use ($text, $categories) {
            $name = Str::ascii(Str::lower(Str::squish($device->name)), 'vi');
            $type = Str::ascii(Str::lower(Str::squish($categories[$device->category_id] ?? '')), 'vi');
            // A generic label such as "Máy in" does not identify a particular unit.
            return $name !== '' && $name !== $type && preg_match('/(?<!\w)'.preg_quote($name, '/').'(?!\w)/', $text);
        });
        if ($selected->isEmpty()) {
            // Even the only registered machine may be unrelated to the incident.
            $category = IncidentCategory::resolve(['title' => $body], $categories);
            $selected = $devices->where('category_id', $category);
        } elseif ($selected->count() === 1) {
            $name = Str::ascii(Str::lower(Str::squish($selected->first()->name)), 'vi');
            $text = preg_replace('/(?<!\w)'.preg_quote($name, '/').'(?!\w)/', ' ', $text);
        }
        // Resolve a physical device before looking up guides. A single published guide cannot disambiguate two machines.
        if ($selected->count() !== 1) {
            return $options;
        }
        $device = $selected->first();
        // The category identifies hardware. It is not evidence that the symptom matches.
        $type = Str::ascii(Str::lower(Str::squish($categories[$device->category_id])), 'vi');
        $symptom = preg_replace('/(?<!\w)'.preg_quote($type, '/').'(?!\w)/', ' ', $text);
        if (! preg_match('/[a-z0-9]/', $symptom)) {
            return $options;
        }
        $device->setRelation('room', $room);
        $guide = $this->catalog->recommendations($device, mb_substr(trim($symptom), 0, 160))->first();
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
        if (! empty($context['devices'])) {
            // Inventory can change while waiting for the model, especially for shared guides.
            $devices = Equipment::with('room.building')->where('room_id', $context['room_id'])
                ->whereKey(array_column($context['devices'], 'id'))->where('status', 'active')
                ->whereNotNull('category_id')->whereHas('room.building.campus', fn ($q) => $q->where('is_active', true))
                ->orderBy('name')->get();
            if ($devices->isEmpty()) {
                return [];
            }
            $context['devices'] = $devices->map->only(['id', 'name'])->all();
            if (isset($context['guide_id'])) {
                $target = $devices->find($context['equipment_id']);
                if (! $target || ! $this->catalog->stillRecommended($target, $context['guide_id'])) {
                    unset($context['guide_id'], $context['equipment_id']);
                }
            }
        }
        $context['lines'] = array_keys($this->safeLines($reply));

        return ['knowledge' => $context];
    }

    private function safeLines(string $reply): array
    {
        return array_filter(GuideSource::lines($reply), fn ($s) => mb_strlen($s) >= 6 && mb_strlen($s) <= 300
            && ! str_contains($s, '?') && GuideSource::clean($s) === $s
            && ! preg_match('/\b(?:phiếu nháp|(?:mở|gửi|tạo|chuyển|lập|danh sách)\s+(?:phiếu|ticket)|mở biểu mẫu|báo sự cố)\b/iu', $s)
            && ! preg_match('/^(?:cảm ơn(?: bạn)?|không có gì|rất vui được hỗ trợ bạn|chào bạn|tạm biệt|đã xong)[.!\s]*$/iu', $s));
    }

    /** Only called after verifying ownership. A campus change must not allow resubmission. */
    public function submitted(Conversation $chat): bool
    {
        return KnowledgeGuide::withoutGlobalScopes()->where('source', 'chat')->where('source_id', $chat->id)->exists();
    }

    public function choices(Conversation $chat): array
    {
        if ($this->submitted($chat)) {
            return ['submitted' => true, 'data' => null, 'message' => 'Bạn đã gửi một bước từ phiên này vào Kho tri thức.'];
        }
        $empty = ['submitted' => false, 'data' => null];
        $location = VoiceLocation::state($chat)['location'];
        if (empty($location['room_id'])) {
            return $empty + ['message' => 'Chưa có phòng được xác nhận hợp lệ để gửi bước vào Kho tri thức.'];
        }
        // An empty symptom gets the live inventory without performing a recommendation.
        $options = $this->context(['location' => $location], '');
        if (! $options) {
            return $empty + ['message' => 'Phòng chưa có thiết bị hoặc loại thiết bị phù hợp để ghi nhận.'];
        }
        $steps = $this->steps($chat, $location);
        if (! $steps) {
            return $empty + ['message' => 'Không có dòng hướng dẫn phù hợp sau khi xác nhận phòng cho sự cố này.'];
        }

        return ['submitted' => false, 'message' => '', 'data' => $options + [
            'room_label' => $location['label'], 'steps' => $steps,
        ]];
    }

    private function steps(Conversation $chat, array $location): array
    {
        $inRoom = false;
        $unsafeInput = false;
        $steps = [];
        // Room confirmation can be on either side of a stored Voice turn. Read in order
        // so a later confirmation cannot retroactively assign steps to the wrong room.
        foreach ($chat->messages()->select('id', 'metadata', 'sender_type', 'body')->lazyById(100) as $message) {
            $meta = $message->metadata ?? [];
            if (in_array($meta['context_event'] ?? null, ['restart', 'correction'], true)) {
                $steps = [];
            }
            if (isset($meta['voice_location']) || isset($meta['reported_room'])) {
                $inRoom = ($meta['voice_location'] ?? null) == $location;
                if (! $inRoom) {
                    $steps = [];
                }
            }
            if ($message->sender_type === 'user') {
                $unsafeInput = GuideSource::unsafe((string) $message->body);
            }
            if (! $inRoom || $message->sender_type !== 'assistant' || blank($message->body)) {
                continue;
            }
            $voice = ($meta['source'] ?? null) === 'voice' && isset($meta['voice_session'], $meta['turn']);
            $kb = $meta['knowledge'] ?? [];
            if (($voice ? $unsafeInput : ($kb['room_id'] ?? null) != $location['room_id']) || GuideSource::unsafe($message->body)) {
                continue;
            }
            foreach ($this->safeLines($message->body) as $line => $text) {
                if (! $voice && ! in_array($line, $kb['lines'] ?? [], true)) {
                    continue;
                }
                $steps[] = ['message_id' => $message->id, 'line' => $line, 'text' => $text];
            }
        }

        return $steps;
    }

    /** Rebuild all choices under the conversation lock. Never accept step text from the client. */
    public function resolved(Conversation $chat, array $data): KnowledgeGuide
    {
        $choices = $this->choices($chat);
        abort_if($choices['submitted'], 409, $choices['message']);
        $options = $choices['data'];
        $line = (int) $data['knowledge_line'];
        $messageId = (int) $data['knowledge_message'];
        $selected = collect($options['steps'] ?? [])->first(fn ($step) => $step['message_id'] === $messageId && $step['line'] === $line);
        $id = (int) ($data['knowledge_device'] ?? 0);
        $categoryId = (int) ($data['knowledge_category'] ?? 0);
        $field = $id ? 'devices' : 'categories';
        $target = $id ?: $categoryId;
        $changed = ['knowledge_message' => 'Câu trả lời hoặc thiết bị đã thay đổi. Hãy kiểm tra lại.'];
        if (! $selected || ! in_array($target, array_column($options[$field], 'id'), true)) {
            throw ValidationException::withMessages($changed);
        }
        $meta = $chat->messages()->findOrFail($messageId)->metadata['knowledge'] ?? null;
        // A device registered after the reply can be selected explicitly if
        // its type was offered then. Legacy turns may only have a device list.
        $device = $id ? $this->catalog->device($id, true) : null;
        $originalType = in_array($device?->category_id ?? $categoryId, array_column($meta['categories'] ?? [], 'id'), true);
        $originalDevice = $id && in_array($id, array_column($meta['devices'] ?? [], 'id'), true);
        $legacyType = ! $id && ! isset($meta['categories']) && ! empty($meta['devices']);
        if ($meta && ! $originalDevice && ! $originalType && ! $legacyType) {
            throw ValidationException::withMessages($changed);
        }
        $step = $selected['text'];
        $roomId = $options['room_id'];
        if (! $device) {
            $room = Room::with('building')->whereHas('building.campus', fn ($q) => $q->where('is_active', true))->findOrFail($roomId);
            $category = Category::findOrFail($categoryId);

            return GuideSource::chat($chat, $room, $categoryId, null, $category->name.' · Cần xác minh triệu chứng', $step);
        }
        abort_unless($device->room_id == $roomId, 409);
        $guide = isset($meta['guide_id']) && $meta['equipment_id'] == $id
            ? $this->catalog->eligible($device)->lockForUpdate()->find($meta['guide_id']) : null;
        return GuideSource::chat($chat, $device->room, $device->category_id, $device->id,
            $guide?->title ?? $device->name.' · Cần xác minh triệu chứng', $step);
    }
}
