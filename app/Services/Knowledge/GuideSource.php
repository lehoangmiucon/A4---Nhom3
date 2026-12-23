<?php

namespace App\Services\Knowledge;

use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\Equipment;
use App\Models\KnowledgeGuide;
use App\Models\Room;
use App\Models\Ticket;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GuideSource
{
    public static function clean(string $text): string
    {
        return trim(preg_replace([
            '~(?:https?://|www\.)\S+|[\w.+-]+@[\w.-]+|\bHD-[\w-]+~iu',
            '~(?:\d[ .-]?){8,}|\b(?:\d{1,3}\.){3}\d{1,3}\b~u',
            '~(?:mật khẩu|password|token|api key|OTP|wifi key|tài khoản|liên hệ)\b[^\n]*~iu',
        ], '[đã ẩn]', $text));
    }

    public static function unsafe(string $text): bool
    {
        $plain = Str::squish(Str::ascii(str_replace(['chạy', 'thao tác'], ['van hanh', 'buoc'], Str::lower($text))));

        return (bool) preg_match('/\b(khoi boc|boc khoi|co khoi|mui khet|chay|tia lua|dien giat|ro dien|chap dien|nuoc do|ngap nuoc|thao|mo vo|dau day|o dien|cau dao|sua nguon|nguon dien|day dien|mat khau|password|otp|reset may|xoa du lieu|thay linh kien)\b/', $plain)
            || (bool) preg_match('/\b(khói|khét|chập|tia lửa|rò điện)\b/iu', $text);
    }

    public static function lines(string $text): array
    {
        return collect(preg_split('/\R/u', trim($text)))->map(fn ($line) => trim($line))
            ->filter(fn ($line) => $line !== '')->values()->all();
    }

    public static function validateRepair(string $steps, string $check): void
    {
        $errors = [];
        foreach (['knowledge_steps' => $steps, 'knowledge_check' => $check] as $field => $value) {
            $visible = str_replace('[đã ẩn]', '', self::clean($value));
            $words = Str::squish(preg_replace('/[^a-z0-9]+/', ' ', Str::ascii(Str::lower($visible))));
            if (! preg_match('/\p{L}/u', $visible)
                || preg_match('/^(?:\w+ xong|(?:da )?(?:sua|xu ly|khac phuc|kiem tra|hoan thanh|xong|ok|done)(?: xong)?)(?: roi)?$/', $words)) {
                $errors[$field] = $field === 'knowledge_steps'
                    ? 'Ghi cụ thể thao tác đã thực hiện, ví dụ chọn lại mạng Wi-Fi cho máy in.'
                    : 'Ghi dấu hiệu xác nhận lỗi đã hết, ví dụ in được trang thử.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    public static function capture(Ticket $ticket, array $data, int $actor): void
    {
        $steps = self::clean($data['knowledge_steps'] ?? '');
        $check = self::clean($data['knowledge_check'] ?? '');
        if (! $ticket->campus_id || ! $ticket->room_id || ! $ticket->category_id) {
            if ($steps !== '' || $check !== '') {
                throw ValidationException::withMessages(['knowledge_steps' => 'Phiếu cần có cơ sở, phòng và danh mục.']);
            }

            return;
        }
        if (($steps !== '' || $check !== '') && $actor !== (int) $ticket->assigned_to_id) {
            throw ValidationException::withMessages(['knowledge_steps' => 'Chỉ người phụ trách được ghi cách sửa.']);
        }
        // A room and a category never prove which physical unit was repaired.
        $deviceId = array_key_exists('equipment_id', $data) ? $data['equipment_id'] : $ticket->equipment_id;
        $device = $deviceId ? self::matchingDevice($ticket, $deviceId) : null;
        if (isset($data['equipment_id']) && ! $device) {
            throw ValidationException::withMessages(['equipment_id' => 'Thiết bị không khớp với phòng hoặc danh mục của phiếu.']);
        }
        if ($device) {
            $ticket->equipment_id = $device->id;
        }
        $note = self::clean($data['note'] ?? '');
        $ticket->knowledgeSources()->create([
            'source' => 'ticket', 'version' => $ticket->knowledgeSources()->max('version') + 1,
            'author_id' => $actor, 'campus_id' => $ticket->campus_id, 'room_id' => $ticket->room_id,
            'category_id' => $ticket->category_id, 'equipment_id' => $device?->id,
            'title' => mb_substr(self::clean($ticket->title), 0, 180), 'steps' => self::lines($steps),
            'verification' => $check, 'original' => trim($note."\n".$steps."\n".$check), 'status' => 'pending_ticket',
        ]);
    }

    public static function matchingDevice(Ticket $ticket, int $id): ?Equipment
    {
        return Equipment::where('room_id', $ticket->room_id)->where('category_id', $ticket->category_id)
            ->where('status', 'active')->lockForUpdate()->find($id);
    }

    public static function chat(Conversation $chat, Room $room, int $categoryId, ?int $deviceId, string $title, string $step): KnowledgeGuide
    {
        $step = self::clean($step);

        return KnowledgeGuide::create([
            'source' => 'chat', 'source_id' => $chat->id, 'author_id' => $chat->created_by_id, 'version' => 1,
            'campus_id' => $room->building->campus_id, 'room_id' => $room->id,
            'equipment_id' => $deviceId, 'category_id' => $categoryId,
            'title' => mb_substr(self::clean($title), 0, 180), 'steps' => [$step],
            'verification' => '', 'original' => $step."\nNgười dùng đã xác nhận hết lỗi trong phiên trợ lý",
            'status' => $deviceId ? 'in_review' : 'needs_details',
        ]);
    }

    public static function ticketChanged(Ticket $ticket, bool $reopened): void
    {
        $query = KnowledgeGuide::where('source', 'ticket')->where('source_id', $ticket->id);
        if (! $reopened) {
            // A technician may have submitted a resolution before this feature was installed.
            if (! (clone $query)->exists()) {
                $resolution = $ticket->logs()->where('to_status', 'resolved')->reorder('id', 'desc')->first();
                if ($resolution?->user_id) {
                    self::capture($ticket, ['note' => $ticket->resolution_note ?: $resolution->note], $resolution->user_id);
                }
            }
            foreach ($query->where('status', 'pending_ticket')->lockForUpdate()->get() as $guide) {
                $guide->update(['status' => $guide->readyForReview() ? 'in_review' : 'needs_details']);
            }

            return;
        }
        foreach ($query->where('status', '!=', 'withdrawn')->lockForUpdate()->get() as $guide) {
            $guide->update(['status' => 'withdrawn', 'reason' => 'Phiếu nguồn đã mở lại', 'fingerprint' => null]);
            ActivityLog::record(request(), 'knowledge.withdraw', $guide, $guide->reason);
        }
    }
}
